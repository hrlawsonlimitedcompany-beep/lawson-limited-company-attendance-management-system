<?php
require_once 'db.php';
require_once 'config/database.php';

// PHPMailer setup
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once 'PHPMailer-master/src/PHPMailer.php';
require_once 'PHPMailer-master/src/SMTP.php';
require_once 'PHPMailer-master/src/Exception.php';

// Set timezone to Ghana (West Africa Time)
date_default_timezone_set('Africa/Accra');

// Caching functions
function getCache($key) {
    $cacheFile = __DIR__ . '/cache/' . md5($key) . '.cache';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 600)) { // 10 minutes cache
        return unserialize(file_get_contents($cacheFile));
    }
    return null;
}

function setCache($key, $data) {
    $cacheDir = __DIR__ . '/cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/' . md5($key) . '.cache';
    file_put_contents($cacheFile, serialize($data));
}

function clearCache($key = null) {
    $cacheDir = __DIR__ . '/cache';
    if ($key) {
        $cacheFile = $cacheDir . '/' . md5($key) . '.cache';
        if (file_exists($cacheFile)) {
            unlink($cacheFile);
        }
    } else {
        // Clear all cache
        if (is_dir($cacheDir)) {
            $files = glob($cacheDir . '/*.cache');
            foreach ($files as $file) {
                unlink($file);
            }
        }
    }
}

// Format decimal hours (e.g. 1.0333) into human readable string like "1hr 2mins"
function format_hours_to_human($hoursDecimal) {
    if ($hoursDecimal === null || $hoursDecimal === '') return '';
    $num = (float)$hoursDecimal;
    if ($num <= 0) return '0min';
    $totalMinutes = (int)round($num * 60);
    $hrs = intdiv($totalMinutes, 60);
    $mins = $totalMinutes % 60;
    $hrsPart = $hrs > 0 ? $hrs . 'hr' . ($hrs > 1 ? 's' : '') : '';
    $minsPart = $mins > 0 ? $mins . 'min' . ($mins > 1 ? 's' : '') : '';
    if ($hrsPart && $minsPart) return $hrsPart . ' ' . $minsPart;
    if ($hrsPart) return $hrsPart;
    return $minsPart;
}

// Utility functions for attendance tracker

function getDepartments() {
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM departments ORDER BY name");
    return $stmt->fetchAll();
}

function getEmployeesByDepartment($departmentId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE department_id = ? ORDER BY name");
    $stmt->execute([$departmentId]);
    return $stmt->fetchAll();
}

function getDepartmentsWithEmployees() {
    global $pdo;
    $stmt = $pdo->query("
        SELECT d.id as department_id, d.name as department_name, e.id as employee_id, e.name as employee_name
        FROM departments d
        LEFT JOIN employees e ON d.id = e.department_id
        ORDER BY d.name, e.name
    ");
    $results = $stmt->fetchAll();

    $departments = [];
    foreach ($results as $row) {
        $deptId = $row['department_id'];
        if (!isset($departments[$deptId])) {
            $departments[$deptId] = [
                'id' => $row['department_id'],
                'name' => $row['department_name'],
                'employees' => []
            ];
        }
        if ($row['employee_id']) {
            $departments[$deptId]['employees'][] = [
                'id' => $row['employee_id'],
                'name' => $row['employee_name']
            ];
        }
    }
    return array_values($departments);
}

function getDepartmentById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function addDepartment($name) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO departments (name) VALUES (?)");
        $stmt->execute([$name]);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Duplicate entry
            return false;
        }
        throw $e;
    }
}

function updateDepartment($id, $name) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("UPDATE departments SET name = ? WHERE id = ?");
        $stmt->execute([$name, $id]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Duplicate entry
            return false;
        }
        throw $e;
    }
}

function deleteDepartment($id) {
    global $pdo;
    try {
        // Check if department has employees
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM employees WHERE department_id = ?");
        $stmt->execute([$id]);
        if ($stmt->fetch()['count'] > 0) {
            return ['success' => false, 'message' => 'Cannot delete department with existing employees'];
        }

        $stmt = $pdo->prepare("DELETE FROM departments WHERE id = ?");
        $stmt->execute([$id]);
        return ['success' => $stmt->rowCount() > 0, 'message' => $stmt->rowCount() > 0 ? 'Department deleted successfully' : 'Department not found'];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => 'Error deleting department: ' . $e->getMessage()];
    }
}

function getEmployeeById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id WHERE e.id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function addEmployee($name, $departmentId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO employees (name, department_id) VALUES (?, ?)");
        $stmt->execute([$name, $departmentId]);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Duplicate entry
            return false;
        }
        throw $e;
    }
}

function removeEmployee($employeeId) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM employees WHERE id = ?");
    $stmt->execute([$employeeId]);
    return $stmt->rowCount() > 0;
}

function getAttendance($employeeId, $year, $month) {
    global $pdo;
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE employee_id = ? AND date BETWEEN ? AND ?");
    $stmt->execute([$employeeId, $startDate, $endDate]);
    $attendance = [];
    while ($row = $stmt->fetch()) {
        $attendance[$row['date']] = $row;
    }
    return $attendance;
}

function saveAttendance($employeeId, $date, $data) {
    global $pdo;

    // Calculate productive and unproductive hours
    $productiveHours = 0;
    $unproductiveHours = 0;
    $breakDuration = 0;
    $remark = $data['remark'] ?? null;

    if (!empty($data['check_in']) && !empty($data['check_out'])) {
        $checkIn = strtotime($data['check_in']);
        $checkOut = strtotime($data['check_out']);
        $workedSeconds = $checkOut - $checkIn;
        $workedHours = $workedSeconds / 3600;

        // Calculate break duration if break times are provided
        if (!empty($data['break_start']) && !empty($data['break_end'])) {
            $breakStart = strtotime($data['break_start']);
            $breakEnd = strtotime($data['break_end']);
            $breakSeconds = $breakEnd - $breakStart;
            $breakDuration = max(0, $breakSeconds / 3600); // Convert to hours
        }

        // Standard 8-hour workday
        $standardHours = 8.0;
        $productiveHours = min($workedHours - $breakDuration, $standardHours);
        $unproductiveHours = max(0, $standardHours - $productiveHours);

        // Generate automatic remarks based on performance
        if ($workedHours >= 8) {
            $remark = 'Excellent attendance - Full day completed';
        } elseif ($workedHours >= 6) {
            $remark = 'Good attendance - Most of the day worked';
        } elseif ($workedHours >= 4) {
            $remark = 'Fair attendance - Half day worked';
        } else {
            $remark = 'Poor attendance - Minimal hours worked';
        }

        // Add break information to remark if applicable
        if ($breakDuration > 0) {
            $remark .= " (Break: " . number_format($breakDuration, 1) . "h)";
        }
    }

    $stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, check_in, check_out, break_start, break_end, break_duration, productive_hours, unproductive_hours, remark)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE present = VALUES(present), check_in = VALUES(check_in),
                           check_out = VALUES(check_out), break_start = VALUES(break_start),
                           break_end = VALUES(break_end), break_duration = VALUES(break_duration),
                           productive_hours = VALUES(productive_hours), unproductive_hours = VALUES(unproductive_hours),
                           remark = VALUES(remark)");
    $stmt->execute([
        $employeeId,
        $date,
        $data['present'] ?? false,
        $data['check_in'] ?? null,
        $data['check_out'] ?? null,
        $data['break_start'] ?? null,
        $data['break_end'] ?? null,
        $breakDuration,
        $productiveHours,
        $unproductiveHours,
        $remark
    ]);
}

function checkInEmployee($employeeId, $date, $time) {
    global $pdo;

    // Check if employee is already checked in for this date
    $stmt = $pdo->prepare("SELECT check_in, late_minutes, remark FROM attendance WHERE employee_id = ? AND date = ?");
    $stmt->execute([$employeeId, $date]);
    $existingAttendance = $stmt->fetch();

    if ($existingAttendance && $existingAttendance['check_in']) {
        // Employee already checked in, but recalculate lateness and update remark
        // Continue with the rest of the function to update the remark
    }

    // Get employee's department shift for this date
    $employeeShift = getEmployeeShift($employeeId, $date);
    if (!$employeeShift) {
        // No shift assigned, allow check-in but mark as irregular
        $stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, check_in, shift_id, remark)
                               VALUES (?, ?, 1, ?, NULL, 'No shift assigned')
                               ON DUPLICATE KEY UPDATE present = 1, check_in = ?, shift_id = NULL, remark = 'No shift assigned'");
        $stmt->execute([$employeeId, $date, $time, $time]);
        return ['success' => true, 'message' => ''];
    }

    $shiftId = $employeeShift['shift_id'];
    $shiftStart = strtotime($employeeShift['start_time']);
    $shiftEnd = strtotime($employeeShift['end_time']);
    $checkInTime = strtotime($time);

    // Handle overnight shifts
    if ($shiftEnd < $shiftStart) {
        $shiftEnd += 86400; // Add 24 hours
    }

    // Check if check-in is allowed (within 30 minutes before shift start)
    if ($checkInTime < $shiftStart - 1800) { // 30 minutes = 1800 seconds
        return ['success' => false, 'message' => 'Check-in not allowed. Shift starts at ' . $employeeShift['start_time'] . '. You can check in 30 minutes before shift time.'];
    }

    // Calculate late minutes
    $lateMinutes = 0;
    if ($checkInTime > $shiftStart) {
        $lateMinutes = floor(($checkInTime - $shiftStart) / 60);
    }

    // Generate remark based on timeliness
    if ($lateMinutes > 0) {
        $remark = "Checked in at {$time}, Late by {$lateMinutes} minutes";
    } else {
        $remark = "Checked in at {$time}, on time";
    }

    $stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, check_in, shift_id, late_minutes, remark)
                           VALUES (?, ?, 1, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE present = 1, check_in = ?, shift_id = ?, late_minutes = ?, remark = ?");
    $stmt->execute([$employeeId, $date, $time, $shiftId, $lateMinutes, $remark, $time, $shiftId, $lateMinutes, $remark]);

    // Send late check-in notification if late by more than 15 minutes
    if ($lateMinutes > 15) {
        $employee = getEmployeeById($employeeId);
        $department = getDepartmentById($employee['department_id']);
        $message = "Employee {$employee['name']} from {$department['name']} checked in late by {$lateMinutes} minutes on {$date} at {$time}.";
        // Notify department managers or admins - assuming user_id is department manager
        // For now, notify all users with department_id matching
        $users = getAllUsers();
        foreach ($users as $user) {
            if ($user['department_id'] == $employee['department_id']) {
                sendNotification($user['id'], 'late_checkin', $message);
            }
        }
    }

    return ['success' => true, 'message' => '', 'late_minutes' => $lateMinutes];
}

function checkOutEmployee($employeeId, $date, $time) {
    global $pdo;

    // Get check-in time to ensure check-in exists
    $stmt = $pdo->prepare("SELECT check_in FROM attendance WHERE employee_id = ? AND date = ?");
    $stmt->execute([$employeeId, $date]);
    $attendance = $stmt->fetch();

    if (!$attendance || !$attendance['check_in']) {
        return ['success' => false, 'message' => 'Cannot check out without checking in first.'];
    }

    // Get employee's department shift for this date
    $employeeShift = getEmployeeShift($employeeId, $date);
    if (!$employeeShift) {
        // No shift assigned, but allow check-out since check-in exists
        $stmt = $pdo->prepare("UPDATE attendance SET check_out = ? WHERE employee_id = ? AND date = ?");
        $stmt->execute([$time, $employeeId, $date]);
        return ['success' => true, 'message' => 'Checked out successfully'];
    }

    $shiftId = $employeeShift['id'];
    $shiftStart = strtotime($employeeShift['start_time']);
    $shiftEnd = strtotime($employeeShift['end_time']);
    $checkOutTime = strtotime($time);

    // Handle overnight shifts
    if ($shiftEnd < $shiftStart) {
        $shiftEnd += 86400; // Add 24 hours
    }

    // Check if check-out is allowed (after shift start time)
    if ($checkOutTime < $shiftStart) {
        return ['success' => false, 'message' => 'Check-out not allowed before shift start time.'];
    }

    $checkInTime = strtotime($attendance['check_in']);

    // Handle overnight shifts properly
    if ($checkOutTime < $checkInTime) {
        $checkOutTime += 86400; // Add 24 hours if check-out is next day
    }

    $workedSeconds = $checkOutTime - $checkInTime;
    $workedHours = $workedSeconds / 3600;

    // Calculate based on shift duration (assume 8 hours if no shift)
    $shiftDuration = 8.0; // Default 8 hours
    if ($employeeShift) {
        $shiftDuration = ($shiftEnd - $shiftStart) / 3600;
    }

    $productiveHours = min($workedHours, $shiftDuration);
    $unproductiveHours = max(0, $shiftDuration - $workedHours);

    $stmt = $pdo->prepare("UPDATE attendance SET check_out = ?, shift_id = COALESCE(shift_id, ?), productive_hours = ?, unproductive_hours = ? WHERE employee_id = ? AND date = ?");
    $stmt->execute([$time, $shiftId, $productiveHours, $unproductiveHours, $employeeId, $date]);

    return ['success' => true, 'message' => 'Checked out successfully'];
}

function calculateAbsenteeism($departmentId, $year, $month) {
    global $pdo;
    $cacheKey = "absenteeism_{$departmentId}_{$year}_{$month}";
    $cached = getCache($cacheKey);
    if ($cached) return $cached;

    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

    // Get all attendance for the department in one query
    $stmt = $pdo->prepare("
        SELECT a.date, a.present, e.id as employee_id
        FROM employees e
        LEFT JOIN attendance a ON e.id = a.employee_id AND a.date BETWEEN ? AND ?
        WHERE e.department_id = ?
    ");
    $stmt->execute([$startDate, $endDate, $departmentId]);
    $attendanceRecords = $stmt->fetchAll();

    // Group attendance by employee and date
    $attendanceByEmployee = [];
    foreach ($attendanceRecords as $record) {
        $attendanceByEmployee[$record['employee_id']][$record['date']] = $record;
    }

    // Get all approved time-off dates for this department and month
    $stmt = $pdo->prepare("
        SELECT tor.start_date, tor.end_date, tor.employee_id
        FROM time_off_requests tor
        WHERE tor.employee_id IN (SELECT id FROM employees WHERE department_id = ?) AND tor.status = 'approved'
        AND ((tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date >= ? AND tor.end_date <= ?))
    ");
    $stmt->execute([$departmentId, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
    $approvedLeaves = $stmt->fetchAll();

    // Create a set of leave dates per employee
    $leaveDatesByEmployee = [];
    foreach ($approvedLeaves as $leave) {
        $leaveStart = strtotime($leave['start_date']);
        $leaveEnd = strtotime($leave['end_date']);
        for ($d = $leaveStart; $d <= $leaveEnd; $d += 86400) {
            $leaveDatesByEmployee[$leave['employee_id']][date('Y-m-d', $d)] = true;
        }
    }

    $totalPossible = 0;
    $totalPresent = 0;
    $employees = getEmployeesByDepartment($departmentId);

    foreach ($employees as $employee) {
        $empId = $employee['id'];
        $attendance = $attendanceByEmployee[$empId] ?? [];
        $leaveDates = $leaveDatesByEmployee[$empId] ?? [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $weekday = date('w', strtotime($date));
            if ($weekday == 0) continue; // Skip Sundays

            // Skip dates with approved leave
            if (isset($leaveDates[$date])) continue;

            $totalPossible++;
            if (isset($attendance[$date]) && $attendance[$date]['present']) {
                $totalPresent++;
            }
        }
    }

    $percentAbsent = $totalPossible > 0 ? (($totalPossible - $totalPresent) / $totalPossible) * 100 : 0;
    $result = [
        'totalPossible' => $totalPossible,
        'totalPresent' => $totalPresent,
        'totalAbsences' => $totalPossible - $totalPresent,
        'percentAbsent' => $percentAbsent
    ];

    setCache($cacheKey, $result);
    return $result;
}

function getDaysInMonth($year, $month) {
    return cal_days_in_month(CAL_GREGORIAN, $month, $year);
}

function isSunday($year, $month, $day) {
    return date('w', strtotime(sprintf('%04d-%02d-%02d', $year, $month, $day))) == 0;
}

function getWeekdayShort($year, $month, $day) {
    $weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    return $weekdays[date('w', strtotime(sprintf('%04d-%02d-%02d', $year, $month, $day)))];
}

function escapeHtml($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function escapeAttr($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function getDBConnection() {
    global $pdo;
    return $pdo;
}

// System settings functions
function getSystemSetting($key, $default = null) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT value FROM system_settings WHERE key_name = ?");
    $stmt->execute([$key]);
    $result = $stmt->fetch();
    return $result ? $result['value'] : $default;
}

function setSystemSetting($key, $value) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO system_settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?");
    $stmt->execute([$key, $value, $value]);
    return $stmt->rowCount() > 0;
}

// Get employee performance summary for a month
function getEmployeePerformance($employeeId, $year, $month) {
    global $pdo;
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    $stmt = $pdo->prepare("SELECT
        COUNT(*) as total_days,
        SUM(present) as days_attended,
        SUM(productive_hours) as total_productive_hours,
        SUM(unproductive_hours) as total_unproductive_hours,
        AVG(productive_hours) as avg_productive_hours
        FROM attendance
        WHERE employee_id = ? AND date BETWEEN ? AND ?");
    $stmt->execute([$employeeId, $startDate, $endDate]);
    return $stmt->fetch();
}

// Get all users for admin dashboard
function getAllUsers() {
    global $pdo;
    $stmt = $pdo->query("SELECT u.*, d.name as department_name FROM users u LEFT JOIN departments d ON u.department_id = d.id ORDER BY u.created_at DESC");
    return $stmt->fetchAll();
}

// Get department performance summary
function getDepartmentPerformance($departmentId, $year, $month) {
    global $pdo;
    $cacheKey = "dept_perf_{$departmentId}_{$year}_{$month}";
    $cached = getCache($cacheKey);
    if ($cached) return $cached;

    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    $stmt = $pdo->prepare("
        SELECT
            e.id, e.name, d.name as department_name,
            COUNT(CASE WHEN a.present = 1 THEN 1 END) as days_attended,
            SUM(a.productive_hours) as total_productive_hours,
            SUM(a.unproductive_hours) as total_unproductive_hours,
            AVG(a.productive_hours) as avg_productive_hours
        FROM employees e
        JOIN departments d ON e.department_id = d.id
        LEFT JOIN attendance a ON e.id = a.employee_id AND a.date BETWEEN ? AND ?
        WHERE e.department_id = ?
        GROUP BY e.id, e.name, d.name
    ");
    $stmt->execute([$startDate, $endDate, $departmentId]);
    $performance = $stmt->fetchAll();

    setCache($cacheKey, $performance);
    return $performance;
}

function searchEmployees($name, $departmentId = null) {
    global $pdo;
    if ($departmentId) {
        $stmt = $pdo->prepare("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id WHERE e.name LIKE ? AND e.department_id = ? ORDER BY e.name");
        $stmt->execute(['%' . $name . '%', $departmentId]);
    } else {
        $stmt = $pdo->prepare("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id WHERE e.name LIKE ? ORDER BY e.name");
        $stmt->execute(['%' . $name . '%']);
    }
    return $stmt->fetchAll();
}

function deleteUser($userId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        // Handle foreign key constraints or other errors
        return false;
    }
}

function clearAttendanceForMonth($year, $month) {
    global $pdo;
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    $stmt = $pdo->prepare("DELETE FROM attendance WHERE date BETWEEN ? AND ?");
    $stmt->execute([$startDate, $endDate]);
    return $stmt->rowCount() > 0;
}

// Shift management functions
function getShifts() {
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM shifts ORDER BY start_time");
    return $stmt->fetchAll();
}

function getShiftById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM shifts WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function addShift($name, $startTime, $endTime) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO shifts (name, start_time, end_time) VALUES (?, ?, ?)");
        $stmt->execute([$name, $startTime, $endTime]);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Duplicate entry
            return false;
        }
        throw $e;
    }
}

function deleteShift($shiftId) {
    global $pdo;
    try {
        // Delete the shift (foreign key constraints will handle related records)
        $stmt = $pdo->prepare("DELETE FROM shifts WHERE id = ?");
        $stmt->execute([$shiftId]);
        $deleted = $stmt->rowCount() > 0;
        error_log("Shift {$shiftId} deletion result: " . ($deleted ? 'success' : 'failed'));
        return $deleted;
    } catch (PDOException $e) {
        error_log("Shift deletion error for ID {$shiftId}: " . $e->getMessage());
        return false;
    }
}





function assignShiftForDate($employeeId, $date, $shiftId) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, shift_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE shift_id = ?");
    $stmt->execute([$employeeId, $date, $shiftId, $shiftId]);
    return $stmt->rowCount() > 0;
}

function calculateOvertime($checkIn, $checkOut, $shiftId) {
    global $pdo;
    $shift = getShiftById($shiftId);
    if (!$shift) return 0;

    $shiftStart = strtotime($shift['start_time']);
    $shiftEnd = strtotime($shift['end_time']);
    $checkInTime = strtotime($checkIn);
    $checkOutTime = strtotime($checkOut);

    // Handle overnight shifts
    if ($shiftEnd < $shiftStart) {
        $shiftEnd += 86400; // Add 24 hours
        if ($checkOutTime < $checkInTime) {
            $checkOutTime += 86400;
        }
    }

    $shiftDuration = ($shiftEnd - $shiftStart) / 3600; // Hours
    $workedDuration = ($checkOutTime - $checkInTime) / 3600;

    return max(0, $workedDuration - $shiftDuration);
}

function getTotalOvertimeForMonth($employeeId, $year, $month) {
    global $pdo;
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    $stmt = $pdo->prepare("SELECT SUM(overtime_hours) as total_overtime FROM attendance WHERE employee_id = ? AND date BETWEEN ? AND ?");
    $stmt->execute([$employeeId, $startDate, $endDate]);
    $result = $stmt->fetch();
    return $result['total_overtime'] ?? 0;
}

function getActiveShiftsCount() {
    global $pdo;
    $currentTime = date('H:i:s');
    $stmt = $pdo->prepare("SELECT COUNT(*) as active_shifts FROM shifts WHERE (? BETWEEN start_time AND end_time) OR (start_time > end_time AND (? >= start_time OR ? <= end_time))");
    $stmt->execute([$currentTime, $currentTime, $currentTime]);
    $result = $stmt->fetch();
    return $result['active_shifts'];
}

// Department shift management functions
function getCurrentWeekNumber() {
    return (int)date('W');
}

function assignShiftToDepartment($departmentId, $shiftId, $weekNumber = null) {
    global $pdo;
    if ($weekNumber === null) {
        $weekNumber = getCurrentWeekNumber();
    }

    $stmt = $pdo->prepare("INSERT INTO department_shifts (department_id, shift_id, week_number)
                           VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id)");
    $stmt->execute([$departmentId, $shiftId, $weekNumber]);

    // Send shift change notification
    $department = getDepartmentById($departmentId);
    $shift = getShiftById($shiftId);
    $message = "Shift change for {$department['name']}: New shift is {$shift['name']} ({$shift['start_time']} - {$shift['end_time']}) starting week {$weekNumber}.";
    // Notify all users in the department
    $users = getAllUsers();
    foreach ($users as $user) {
        if ($user['department_id'] == $departmentId) {
            sendNotification($user['id'], 'shift_change', $message);
        }
    }

    return $stmt->rowCount() > 0;
}

function getDepartmentShift($departmentId, $weekNumber = null) {
    global $pdo;
    if ($weekNumber === null) {
        $weekNumber = getCurrentWeekNumber();
    }

    $stmt = $pdo->prepare("SELECT ds.*, s.name as shift_name, s.start_time, s.end_time, d.name as department_name
                           FROM department_shifts ds
                           JOIN shifts s ON ds.shift_id = s.id
                           JOIN departments d ON ds.department_id = d.id
                           WHERE ds.department_id = ? AND ds.week_number = ?");
    $stmt->execute([$departmentId, $weekNumber]);
    return $stmt->fetch();
}

function getAllDepartmentShifts($weekNumber = null) {
    global $pdo;
    if ($weekNumber === null) {
        $weekNumber = getCurrentWeekNumber();
    }

    $stmt = $pdo->prepare("SELECT ds.*, s.name as shift_name, s.start_time, s.end_time, d.name as department_name
                           FROM department_shifts ds
                           JOIN shifts s ON ds.shift_id = s.id
                           JOIN departments d ON ds.department_id = d.id
                           WHERE ds.week_number = ?
                           ORDER BY d.name");
    $stmt->execute([$weekNumber]);
    return $stmt->fetchAll();
}

function rotateDepartmentShifts() {
    global $pdo;
    $currentWeek = getCurrentWeekNumber();
    $nextWeek = $currentWeek + 1;

    // Get all available shifts
    $shifts = getShifts();
    if (empty($shifts)) return false;

    $departments = getDepartments();

    // Define shift rotations for 3-shift, 2-shift, and 1-shift modes
    // Based on actual shift IDs: Morning (6,7,9,10), Afternoon (8), Evening (4)
    $shiftRotation3 = [
        6 => 8,   // Fixed Morning 6am-2:30pm -> Afternoon Shift
        7 => 8,   // Fixed Morning 6am-5pm -> Afternoon Shift
        9 => 8,   // Morning Shift -> Afternoon Shift
        10 => 8,  // Morning Shift 2 -> Afternoon Shift
        8 => 4,   // Afternoon Shift -> Evening Shift
        4 => 6    // Evening Shift -> Fixed Morning 6am-2:30pm
    ];

    $shiftRotation2 = [
        6 => 8,   // Fixed Morning 6am-2:30pm -> Afternoon Shift
        7 => 8,   // Fixed Morning 6am-5pm -> Afternoon Shift
        9 => 8,   // Morning Shift -> Afternoon Shift
        10 => 8,  // Morning Shift 2 -> Afternoon Shift
        8 => 6    // Afternoon Shift -> Fixed Morning 6am-2:30pm
    ];

    $shiftRotation1 = [
        6 => 6,   // Fixed Morning 6am-2:30pm -> Fixed Morning 6am-2:30pm (No rotation)
        7 => 7,   // Fixed Morning 6am-5pm -> Fixed Morning 6am-5pm (No rotation)
        9 => 9,   // Morning Shift -> Morning Shift (No rotation)
        10 => 10, // Morning Shift 2 -> Morning Shift 2 (No rotation)
        8 => 8,   // Afternoon Shift -> Afternoon Shift (No rotation)
        4 => 4    // Evening Shift -> Evening Shift (No rotation)
    ];

    foreach ($departments as $department) {
        $shiftMode = $department['shift_mode'] ?? '3';

        // Get current shift for this department
        $currentDeptShift = getDepartmentShift($department['id'], $currentWeek);

        if ($currentDeptShift) {
            $currentShiftId = $currentDeptShift['shift_id'];

            if ($shiftMode === '1') {
                $rotation = $shiftRotation1;
            } elseif ($shiftMode === '2') {
                $rotation = $shiftRotation2;
            } else {
                $rotation = $shiftRotation3;
            }

            $nextShiftId = $rotation[$currentShiftId] ?? $shifts[0]['id']; // Default to first shift if not found

            // Assign next shift for next week
            assignShiftToDepartment($department['id'], $nextShiftId, $nextWeek);
        } else {
            // No current shift, assign first shift (Morning Shift)
            $firstShiftId = $shifts[0]['id'];
            assignShiftToDepartment($department['id'], $firstShiftId, $nextWeek);
        }
    }

    return true;
}

function getEmployeeShift($employeeId, $date) {
    global $pdo;
    // Get employee's department
    $employee = getEmployeeById($employeeId);
    if (!$employee) return null;

    // Use current week number so current shift assignments affect all check-ins
    $weekNumber = getCurrentWeekNumber();

    // Get department shift for current week
    $deptShift = getDepartmentShift($employee['department_id'], $weekNumber);
    if ($deptShift) {
        return $deptShift;
    }

    // No shift assigned
    return null;
}

// Pagination helper functions
function getUsersPaginated($page = 1, $perPage = 10) {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("SELECT u.*, d.name as department_name FROM users u LEFT JOIN departments d ON u.department_id = d.id ORDER BY u.created_at DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getTotalUsers() {
    global $pdo;
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users");
    return $stmt->fetch()['total'];
}

function getEmployeesPaginated($page = 1, $perPage = 15) {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id ORDER BY d.name, e.name LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getTotalEmployees() {
    global $pdo;
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM employees");
    return $stmt->fetch()['total'];
}

function getDepartmentPerformancePaginated($year, $month, $page = 1, $perPage = 10) {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("
        SELECT
            d.name as department,
            COUNT(DISTINCT CASE WHEN a.present = 1 THEN a.employee_id END) as present_count,
            COUNT(DISTINCT a.employee_id) as total_count,
            ROUND((COUNT(DISTINCT CASE WHEN a.present = 1 THEN a.employee_id END) / COUNT(DISTINCT a.employee_id)) * 100, 1) as attendance_rate,
            SUM(a.productive_hours) as productive_hours,
            SUM(a.overtime_hours) as overtime_hours
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        WHERE a.date BETWEEN ? AND ?
        GROUP BY d.id, d.name
        ORDER BY attendance_rate DESC
        LIMIT ? OFFSET ?
    ");
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));
    $stmt->bindValue(1, $startDate);
    $stmt->bindValue(2, $endDate);
    $stmt->bindValue(3, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(4, $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getTotalDepartments() {
    global $pdo;
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM departments");
    return $stmt->fetch()['total'];
}

function getTopPerformersPaginated($startDate, $endDate, $page = 1, $perPage = 10) {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("
        SELECT
            e.name as employee_name,
            d.name as department,
            SUM(a.productive_hours) as total_productive,
            SUM(a.overtime_hours) as total_overtime,
            COUNT(CASE WHEN a.present = 1 THEN 1 END) as days_present,
            COUNT(a.id) as total_days
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        WHERE a.date BETWEEN ? AND ?
        GROUP BY e.id, e.name, d.name
        ORDER BY total_productive DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $startDate);
    $stmt->bindValue(2, $endDate);
    $stmt->bindValue(3, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(4, $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getTotalTopPerformers($startDate, $endDate) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT e.id) as total
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        WHERE a.date BETWEEN ? AND ?
    ");
    $stmt->execute([$startDate, $endDate]);
    return $stmt->fetch()['total'];
}

// Time-Off Management Functions

function submitTimeOffRequest($employeeId, $type, $startDate, $endDate, $reason = null) {
    global $pdo;

    // Validate dates
    $start = strtotime($startDate);
    $end = strtotime($endDate);
    if ($start > $end) {
        return ['success' => false, 'message' => 'Start date cannot be after end date'];
    }

    // Check for overlapping requests
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM time_off_requests
        WHERE employee_id = ? AND status IN ('pending', 'approved')
        AND (start_date <= ? AND end_date >= ?)
    ");
    $stmt->execute([$employeeId, $endDate, $startDate]);
    if ($stmt->fetch()['count'] > 0) {
        return ['success' => false, 'message' => 'You already have a time-off request for these dates'];
    }

    // Insert request
    $stmt = $pdo->prepare("
        INSERT INTO time_off_requests (employee_id, type, start_date, end_date, reason)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$employeeId, $type, $startDate, $endDate, $reason]);

    return ['success' => true, 'message' => 'Time-off request submitted successfully', 'request_id' => $pdo->lastInsertId()];
}

function getTimeOffRequests($employeeId = null, $status = null, $year = null, $month = null, $limit = null, $offset = null) {
    global $pdo;

    $where = [];
    $params = [];

    if ($employeeId) {
        $where[] = "tor.employee_id = ?";
        $params[] = $employeeId;
    }

    if ($status) {
        $where[] = "tor.status = ?";
        $params[] = $status;
    }

    if ($year && $month) {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));
        $where[] = "((tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date >= ? AND tor.end_date <= ?))";
        $params = array_merge($params, [$startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
    }

    $whereClause = $where ? "WHERE " . implode(" AND ", $where) : "";

    $limitClause = "";
    if ($limit !== null) {
        $limitClause = "LIMIT ?";
        $params[] = $limit;
        if ($offset !== null) {
            $limitClause = "LIMIT ?, ?";
            array_splice($params, -1, 0, [$offset]);
        }
    }

    $stmt = $pdo->prepare("
        SELECT tor.*, e.name as employee_name, d.name as department_name,
               u.full_name as approved_by_name
        FROM time_off_requests tor
        JOIN employees e ON tor.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        LEFT JOIN users u ON tor.approved_by = u.id
        $whereClause
        ORDER BY tor.created_at DESC
        $limitClause
    ");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function approveTimeOffRequest($requestId, $approvedBy, $status, $reason = null) {
    global $pdo;

    // Get request details
    $stmt = $pdo->prepare("SELECT * FROM time_off_requests WHERE id = ?");
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();

    if (!$request) {
        return ['success' => false, 'message' => 'Request not found'];
    }

    if ($request['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Request has already been processed'];
    }

    // Update request status
    $stmt = $pdo->prepare("
        UPDATE time_off_requests
        SET status = ?, approved_by = ?, approved_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$status, $approvedBy, $requestId]);

    // If approved, deduct from leave balances and set attendance to Permission
    if ($status === 'approved') {
        $start = strtotime($request['start_date']);
        $end = strtotime($request['end_date']);
        $daysRequested = floor(($end - $start) / (60 * 60 * 24)) + 1; // Include both start and end dates

        // Get current balances
        $balances = getLeaveBalances($request['employee_id'], date('Y', $start));

        // Determine which balance to deduct from
        $balanceField = '';
        switch ($request['type']) {
            case 'vacation':
                $balanceField = 'used_vacation';
                break;
            case 'sick':
                $balanceField = 'used_sick';
                break;
            case 'personal':
                $balanceField = 'used_personal';
                break;
            case 'maternity':
                $balanceField = 'used_maternity';
                break;
            case 'paternity':
                $balanceField = 'used_paternity';
                break;
            case 'break':
                $balanceField = 'used_break';
                break;
            default:
                $balanceField = 'used_vacation'; // Default to vacation
        }

        // Check if sufficient balance
        $availableBalance = $balances[$request['type'] . '_days'] - $balances['used_' . $request['type']];
        if ($daysRequested > $availableBalance) {
            // Revert approval if insufficient balance
            $stmt = $pdo->prepare("UPDATE time_off_requests SET status = 'pending', approved_by = NULL, approved_at = NULL WHERE id = ?");
            $stmt->execute([$requestId]);
            return ['success' => false, 'message' => 'Insufficient leave balance. Available: ' . $availableBalance . ' days'];
        }

        // Update used balance
        $stmt = $pdo->prepare("
            UPDATE leave_balances
            SET {$balanceField} = {$balanceField} + ?
            WHERE employee_id = ? AND year = ?
        ");
        $stmt->execute([$daysRequested, $request['employee_id'], date('Y', $start)]);

        // Set attendance to Permission for each day in the leave period
        $currentDate = $start;
        while ($currentDate <= $end) {
            $dateStr = date('Y-m-d', $currentDate);
            $stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, remark) VALUES (?, ?, 0, 'Permission') ON DUPLICATE KEY UPDATE present = VALUES(present), remark = VALUES(remark)");
            $stmt->execute([$request['employee_id'], $dateStr]);
            $currentDate += 86400; // Next day
        }
    }

    return ['success' => true, 'message' => 'Request ' . $status . ' successfully'];
}

function getLeaveBalances($employeeId, $year = null) {
    global $pdo;

    if ($year === null) {
        $year = date('Y');
    }

    $stmt = $pdo->prepare("
        SELECT * FROM leave_balances
        WHERE employee_id = ? AND year = ?
    ");
    $stmt->execute([$employeeId, $year]);
    $balance = $stmt->fetch();

    if (!$balance) {
        // Create default balance if not exists with default values
        $stmt = $pdo->prepare("INSERT INTO leave_balances (employee_id, year, vacation_days, sick_days, personal_days, maternity_days, paternity_days, break_days) VALUES (?, ?, 25, 10, 5, 0, 0, 10)");
        $stmt->execute([$employeeId, $year]);
        $stmt = $pdo->prepare("SELECT * FROM leave_balances WHERE employee_id = ? AND year = ?");
        $stmt->execute([$employeeId, $year]);
        $balance = $stmt->fetch();
    }

    return $balance;
}

function updateLeaveBalances($employeeId, $year, $updates) {
    global $pdo;

    $setParts = [];
    $params = [];

    foreach ($updates as $field => $value) {
        $setParts[] = "$field = ?";
        $params[] = $value;
    }

    $params[] = $employeeId;
    $params[] = $year;

    $stmt = $pdo->prepare("
        UPDATE leave_balances
        SET " . implode(", ", $setParts) . "
        WHERE employee_id = ? AND year = ?
    ");
    $stmt->execute($params);

    return $stmt->rowCount() > 0;
}

function getEmployees() {
    global $pdo;
    $stmt = $pdo->query("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id ORDER BY e.name");
    return $stmt->fetchAll();
}

function getAllEmployees() {
    global $pdo;
    $stmt = $pdo->query("SELECT e.*, d.name as department_name FROM employees e JOIN departments d ON e.department_id = d.id ORDER BY e.name");
    return $stmt->fetchAll();
}

// Notification Functions

function sendEmail($to, $subject, $body) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = getSystemSetting('smtp_host', 'smtp.gmail.com');
        $mail->SMTPAuth = true;
        $mail->Username = getSystemSetting('smtp_username');
        $mail->Password = getSystemSetting('smtp_password');
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->setFrom(getSystemSetting('smtp_from_email', 'noreply@yourcompany.com'), getSystemSetting('smtp_from_name', 'Attendance System'));
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email send failed: " . $mail->ErrorInfo);
        return false;
    }
}

function sendSMS($to, $message) {
    // Placeholder for SMS integration
    // Implement with Twilio or similar service
    error_log("SMS to $to: $message");
    return true;
}

function sendNotification($userId, $type, $message) {
    $prefs = getNotificationPreferences($userId);
    if (!$prefs[$type . '_email'] && !$prefs[$type . '_sms']) {
        return;
    }

    // Get user details - users table doesn't have email, so skip email for now
    global $pdo;
    $stmt = $pdo->prepare("SELECT username, full_name FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) return;

    // For now, log the notification since email is not available
    error_log("Notification for {$user['full_name']} ({$user['username']}): $message");

    // Placeholder for future email implementation
    // if ($prefs[$type . '_email']) {
    //     sendEmail($email, ucfirst($type) . ' Notification', $message);
    // }

    if ($prefs[$type . '_sms']) {
        // Assume phone number is stored, but for now placeholder
        sendSMS($user['phone'] ?? '', $message);
    }
}

function getNotificationPreferences($userId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM notification_preferences WHERE user_id = ?");
        $stmt->execute([$userId]);
        $prefs = $stmt->fetch();
    } catch (PDOException $e) {
        // Table might not exist, create it
        if ($e->getCode() == '42S02') { // Base table or view not found
            createNotificationPreferencesTable();
            // Retry the query
            $stmt = $pdo->prepare("SELECT * FROM notification_preferences WHERE user_id = ?");
            $stmt->execute([$userId]);
            $prefs = $stmt->fetch();
        } else {
            throw $e;
        }
    }
    if (!$prefs) {
        // Default preferences
        $prefs = [
            'late_checkin_email' => 1,
            'late_checkin_sms' => 0,
            'shift_change_email' => 1,
            'shift_change_sms' => 0,
            'absence_email' => 1,
            'absence_sms' => 0,
            'time_off_approval_email' => 1,
            'time_off_approval_sms' => 0,
        ];
        // Insert default
        $stmt = $pdo->prepare("INSERT INTO notification_preferences (user_id, late_checkin_email, late_checkin_sms, shift_change_email, shift_change_sms, absence_email, absence_sms, time_off_approval_email, time_off_approval_sms) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, 1, 0, 1, 0, 1, 0, 1, 0]);
    }
    return $prefs;
}

function createNotificationPreferencesTable() {
    global $pdo;
    $sql = "
        CREATE TABLE IF NOT EXISTS notification_preferences (
            user_id INT PRIMARY KEY,
            late_checkin_email BOOLEAN DEFAULT 1,
            late_checkin_sms BOOLEAN DEFAULT 0,
            shift_change_email BOOLEAN DEFAULT 1,
            shift_change_sms BOOLEAN DEFAULT 0,
            absence_email BOOLEAN DEFAULT 1,
            absence_sms BOOLEAN DEFAULT 0,
            time_off_approval_email BOOLEAN DEFAULT 1,
            time_off_approval_sms BOOLEAN DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    $pdo->exec($sql);
}

function updateNotificationPreferences($userId, $preferences) {
    global $pdo;
    $stmt = $pdo->prepare("UPDATE notification_preferences SET late_checkin_email = ?, late_checkin_sms = ?, shift_change_email = ?, shift_change_sms = ?, absence_email = ?, absence_sms = ?, time_off_approval_email = ?, time_off_approval_sms = ? WHERE user_id = ?");
    $stmt->execute([
        $preferences['late_checkin_email'] ?? 0,
        $preferences['late_checkin_sms'] ?? 0,
        $preferences['shift_change_email'] ?? 0,
        $preferences['shift_change_sms'] ?? 0,
        $preferences['absence_email'] ?? 0,
        $preferences['absence_sms'] ?? 0,
        $preferences['time_off_approval_email'] ?? 0,
        $preferences['time_off_approval_sms'] ?? 0,
        $userId
    ]);
    return $stmt->rowCount() > 0;
}

// Get late employees for a specific date, grouped by department
function getLateEmployeesByDate($date) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT
            d.name as department_name,
            e.name as employee_name,
            a.late_minutes,
            a.check_in,
            a.remark
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        WHERE a.date = ? AND a.late_minutes > 0
        ORDER BY d.name, a.late_minutes DESC, e.name
    ");
    $stmt->execute([$date]);
    $results = $stmt->fetchAll();

    // Group by department
    $lateByDepartment = [];
    foreach ($results as $row) {
        $dept = $row['department_name'];
        if (!isset($lateByDepartment[$dept])) {
            $lateByDepartment[$dept] = [];
        }
        $lateByDepartment[$dept][] = $row;
    }

    return $lateByDepartment;
}

// Optimized monthly summary function
function breakOver($employeeId, $date, $breakEndTime) {
    global $pdo;

    // Get current attendance record to get break_duration
    $stmt = $pdo->prepare("SELECT break_duration FROM attendance WHERE employee_id = ? AND date = ?");
    $stmt->execute([$employeeId, $date]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    // If break_duration > 1 hour, calculate late minutes as excess beyond 1 hour
    $lateMinutes = 0;
    if ($record && $record['break_duration']) {
        $breakDuration = (float)$record['break_duration'];
        if ($breakDuration > 1.0) {
            // Calculate minutes over 1 hour
            $lateMinutes = floor(($breakDuration - 1.0) * 60);
        }
    }

    // Update attendance record with break_late_minutes
    $stmt = $pdo->prepare("UPDATE attendance SET break_end = ?, break_late_minutes = ? WHERE employee_id = ? AND date = ?");
    $stmt->execute([$breakEndTime, $lateMinutes, $employeeId, $date]);

    // Get employee details for notification
    $employee = getEmployeeById($employeeId);
    $department = getDepartmentById($employee['department_id']);

    // Send notification if late
    if ($lateMinutes > 0) {
        $message = "Employee {$employee['name']} from {$department['name']} took a {$breakDuration} hour break (late by {$lateMinutes} minutes) on {$date}.";
        $users = getAllUsers();
        foreach ($users as $user) {
            if ($user['department_id'] == $employee['department_id']) {
                sendNotification($user['id'], 'break_late', $message);
            }
        }
    }

    return ['success' => true, 'message' => 'Break ended successfully', 'late_minutes' => $lateMinutes];
}

function getMonthlySummary($year, $month) {
    $cacheKey = "monthly_summary_{$year}_{$month}";
    $cached = getCache($cacheKey);
    if ($cached) return $cached;

    global $pdo;
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = sprintf('%04d-%02d-%02d', $year, $month, cal_days_in_month(CAL_GREGORIAN, $month, $year));

    // Single query to get all necessary data
    $stmt = $pdo->prepare("
        SELECT
            d.id as department_id,
            d.name as department_name,
            COUNT(DISTINCT e.id) as total_employees,
            COUNT(DISTINCT CASE WHEN a.present = 1 THEN a.employee_id END) as present_employees,
            SUM(a.productive_hours) as total_productive_hours,
            SUM(a.unproductive_hours) as total_unproductive_hours,
            SUM(a.late_minutes) as total_late_minutes,
            COUNT(CASE WHEN a.present = 1 THEN 1 END) as total_attendance_records,
            COUNT(DISTINCT CASE WHEN tor.status = 'approved' THEN tor.employee_id END) as employees_on_leave
        FROM departments d
        LEFT JOIN employees e ON d.id = e.department_id
        LEFT JOIN attendance a ON e.id = a.employee_id AND a.date BETWEEN ? AND ?
        LEFT JOIN time_off_requests tor ON e.id = tor.employee_id AND tor.status = 'approved'
            AND ((tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date <= ? AND tor.end_date >= ?) OR (tor.start_date >= ? AND tor.end_date <= ?))
        GROUP BY d.id, d.name
        ORDER BY d.name
    ");
    $stmt->execute([$startDate, $endDate, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
    $departments = $stmt->fetchAll();

    // Calculate derived metrics
    foreach ($departments as &$dept) {
        $dept['attendance_rate'] = $dept['total_employees'] > 0 ? round(($dept['present_employees'] / $dept['total_employees']) * 100, 2) : 0;
        $dept['absenteeism_rate'] = 100 - $dept['attendance_rate'];
        $dept['avg_productive_hours'] = $dept['present_employees'] > 0 ? round($dept['total_productive_hours'] / $dept['present_employees'], 2) : 0;
        $dept['avg_late_minutes'] = $dept['present_employees'] > 0 ? round($dept['total_late_minutes'] / $dept['present_employees'], 2) : 0;
    }

    // Overall summary
    $totalEmployees = array_sum(array_column($departments, 'total_employees'));
    $totalPresent = array_sum(array_column($departments, 'present_employees'));
    $overallAttendanceRate = $totalEmployees > 0 ? round(($totalPresent / $totalEmployees) * 100, 2) : 0;

    $summary = [
        'year' => $year,
        'month' => $month,
        'total_departments' => count($departments),
        'total_employees' => $totalEmployees,
        'overall_attendance_rate' => $overallAttendanceRate,
        'overall_absenteeism_rate' => 100 - $overallAttendanceRate,
        'departments' => $departments
    ];

    setCache($cacheKey, $summary);
    return $summary;
}
?>
