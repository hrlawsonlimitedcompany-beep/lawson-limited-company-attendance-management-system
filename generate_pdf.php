<?php
// Start output buffering to prevent any output before PDF
ob_start();

session_start();
require_once 'config/database.php';
// Ensure we use the main database for shared data like departments
$pdo->exec("USE attendance_tracker");
require_once 'functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
    header('Location: login.php');
    exit();
}

require_once 'lib/tcpdf/tcpdf.php';

class PDF extends TCPDF {
    function Header() {
        $this->SetFont('helvetica', 'B', 15);
        $this->Cell(0, 10, 'Lawson Limited Company - Attendance Report', 0, 1, 'C');
        $this->Ln(5);
    }

    function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Page ' . $this->PageNo(), 0, 0, 'C');
    }
}

$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$departmentId = isset($_GET['department_id']) ? (int)$_GET['department_id'] : (isset($_GET['department']) ? (int)$_GET['department'] : null);
$departmentName = isset($_GET['department_name']) ? urldecode($_GET['department_name']) : null;
$type = isset($_GET['type']) ? $_GET['type'] : null;
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : null;
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : null;
$date = isset($_GET['date']) ? $_GET['date'] : null;

// Define start and end dates for the current period if not set
if (!$startDate || !$endDate) {
    $startDate = sprintf('%04d-%02d-01', $currentYear, $currentMonth);
    $endDate = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear));
}

// Check for raw_times type early and validate employee
$employeeNotFound = false;
if ($type === 'raw_times' && isset($_GET['employee_id']) && isset($_GET['year']) && isset($_GET['month'])) {
    $employeeId = (int)$_GET['employee_id'];
    $employee = getEmployeeById($employeeId);
    if (!$employee) {
        $employeeNotFound = true;
    }
}

if ($employeeNotFound) {
    // Redirect back to reports page with error, without any output
    header('Location: reports.php?error=employee_not_found');
    exit();
}

$pdf = new PDF();
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 12);

// Check if this is a specific report type
if ($type) {
    // Handle specific report types - only generate the specific report
    if ($type === 'weekly_absentees' && $departmentId && $startDate && $endDate) {
    // Generate weekly absentees report
    $pdf->Cell(0, 10, 'Weekly Absentees Report - Department: ' . getDepartmentById($departmentId)['name'], 0, 1);
    $pdf->Cell(0, 10, 'Period: ' . $startDate . ' to ' . $endDate, 0, 1);
    $pdf->Ln(5);

    $weekly_stmt = $pdo->prepare("
        SELECT
            WEEK(a.date, 1) as week_number,
            s.name as shift_name,
            e.name as employee_name,
            COUNT(a.id) as absent_days
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN department_shifts ds ON e.department_id = ds.department_id AND WEEK(a.date, 1) = ds.week_number
        JOIN shifts s ON ds.shift_id = s.id
        WHERE a.present = 0 AND e.department_id = ? AND a.date BETWEEN ? AND ?
        GROUP BY WEEK(a.date, 1), s.id, s.name, e.id, e.name
        ORDER BY week_number, s.name, e.name
    ");
    $weekly_stmt->execute([$departmentId, $startDate, $endDate]);
    $weekly_data = $weekly_stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<h3>Weekly Absentees by Shift</h3>';
    $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
    $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Week</th><th>Shift</th><th>Employee</th><th>Absent Days</th></tr></thead><tbody>';

    foreach ($weekly_data as $row) {
        $html .= '<tr>';
        $html .= '<td>' . $row['week_number'] . '</td>';
        $html .= '<td>' . htmlspecialchars($row['shift_name']) . '</td>';
        $html .= '<td>' . htmlspecialchars($row['employee_name']) . '</td>';
        $html .= '<td>' . $row['absent_days'] . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'weekly_absentees_' . getDepartmentById($departmentId)['name'] . '_' . $startDate . '_to_' . $endDate . '.pdf';

} elseif ($type === 'monthly_absentees' && $departmentId && $startDate && $endDate) {
    // Generate monthly absentees summary report
    $pdf->Cell(0, 10, 'Monthly Absentees Summary - Department: ' . getDepartmentById($departmentId)['name'], 0, 1);
    $pdf->Cell(0, 10, 'Period: ' . $startDate . ' to ' . $endDate, 0, 1);
    $pdf->Ln(5);

    $monthly_stmt = $pdo->prepare("
        SELECT
            e.name as employee_name,
            COUNT(a.id) as absent_days
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        WHERE a.present = 0 AND e.department_id = ? AND a.date BETWEEN ? AND ?
        GROUP BY e.id, e.name
        ORDER BY absent_days DESC, e.name
    ");
    $monthly_stmt->execute([$departmentId, $startDate, $endDate]);
    $monthly_data = $monthly_stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<h3>Monthly Absentees Summary</h3>';
    $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
    $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee</th><th>Absent Days</th></tr></thead><tbody>';

    foreach ($monthly_data as $row) {
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars($row['employee_name']) . '</td>';
        $html .= '<td>' . $row['absent_days'] . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'monthly_absentees_' . getDepartmentById($departmentId)['name'] . '_' . $startDate . '_to_' . $endDate . '.pdf';

} elseif ($type === 'daily_absentees' && $departmentId && $date) {
    // Generate daily absentees report
    $pdf->Cell(0, 10, 'Daily Absentees Report - Department: ' . getDepartmentById($departmentId)['name'], 0, 1);
    $pdf->Cell(0, 10, 'Date: ' . $date, 0, 1);
    $pdf->Ln(5);

    $daily_stmt = $pdo->prepare("
        SELECT
            e.name as employee_name,
            CASE
                WHEN a.present = 0 AND LOWER(a.remark) LIKE '%permission%' THEN 'Permission'
                WHEN a.present = 0 THEN 'Absent'
                ELSE 'Absent'
            END as status
        FROM employees e
        LEFT JOIN attendance a ON e.id = a.employee_id AND a.date = ?
        WHERE e.department_id = ? AND (a.present = 0 OR a.present IS NULL)
        ORDER BY e.name
    ");
    $daily_stmt->execute([$date, $departmentId]);
    $daily_data = $daily_stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<h3>Absent Employees</h3>';
    if (!empty($daily_data)) {
        $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
        $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee Name</th><th>Status</th></tr></thead><tbody>';

        foreach ($daily_data as $employee) {
            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars($employee['employee_name']) . '</td>';
            $html .= '<td>' . $employee['status'] . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
    } else {
        $html .= '<p>No absentees found for this date and department.</p>';
    }

    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'daily_absentees_' . getDepartmentById($departmentId)['name'] . '_' . $date . '.pdf';

} elseif ($type === 'daily_permissions' && $departmentId && $date) {
    // Generate daily permissions report
    $pdf->Cell(0, 10, 'Daily Permissions Report - Department: ' . getDepartmentById($departmentId)['name'], 0, 1);
    $pdf->Cell(0, 10, 'Date: ' . $date, 0, 1);
    $pdf->Ln(5);

    $permissions_stmt = $pdo->prepare("
        SELECT
            d.name as department_name,
            e.name as employee_name,
            a.remark as permission_reason
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        WHERE a.date = ? AND a.present = 0 AND LOWER(a.remark) LIKE '%permission%' AND e.department_id = ?
        ORDER BY d.name, e.name
    ");
    $permissions_stmt->execute([$date, $departmentId]);
    $permissions_data = $permissions_stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<h3>Employees on Permission</h3>';
    $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
    $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee Name</th><th>Permission Reason</th></tr></thead><tbody>';

    foreach ($permissions_data as $row) {
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars($row['employee_name']) . '</td>';
        $html .= '<td>' . htmlspecialchars($row['permission_reason'] ?: 'N/A') . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'daily_permissions_' . getDepartmentById($departmentId)['name'] . '_' . $date . '.pdf';

} elseif ($type === 'late_employees' && $date) {
    // Generate late employees report
    $pdf->Cell(0, 10, 'Late Employees Report', 0, 1);
    $pdf->Cell(0, 10, 'Date: ' . date('F j, Y', strtotime($date)), 0, 1);
    $pdf->Ln(5);

    $late_stmt = $pdo->prepare("
        SELECT
            d.name as department_name,
            e.name as employee_name,
            a.late_minutes,
            a.check_in as check_in_time,
            s.start_time as shift_start
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        LEFT JOIN department_shifts ds ON e.department_id = ds.department_id AND WEEK(a.date, 1) = ds.week_number
        LEFT JOIN shifts s ON ds.shift_id = s.id
        WHERE a.date = ? AND a.late_minutes > 0
        ORDER BY d.name, e.name
    ");
    $late_stmt->execute([$date]);
    $late_data = $late_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group by department
    $late_by_dept = [];
    foreach ($late_data as $row) {
        $dept = $row['department_name'];
        if (!isset($late_by_dept[$dept])) {
            $late_by_dept[$dept] = [];
        }
        $late_by_dept[$dept][] = $row;
    }

    $html = '<h3>Late Employees by Department</h3>';

    foreach ($late_by_dept as $dept_name => $employees) {
        $html .= '<h4>' . htmlspecialchars($dept_name) . ' Department (' . count($employees) . ' late employee' . (count($employees) > 1 ? 's' : '') . ')</h4>';
        $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%; margin-bottom: 20px;">';
        $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee Name</th><th>Late Minutes</th><th>Check-in Time</th><th>Shift Start Time</th></tr></thead><tbody>';

        foreach ($employees as $employee) {
            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars($employee['employee_name']) . '</td>';
            $html .= '<td>' . $employee['late_minutes'] . ' min</td>';
            $html .= '<td>' . ($employee['check_in_time'] ? date('h:i A', strtotime($employee['check_in_time'])) : 'N/A') . '</td>';
            $html .= '<td>' . ($employee['shift_start'] ? date('h:i A', strtotime($employee['shift_start'])) : 'N/A') . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
    }

    if (empty($late_by_dept)) {
        $html .= '<p>No late employees found for this date.</p>';
    }

    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'late_employees_' . date('Y-m-d', strtotime($date)) . '.pdf';

} elseif ($type === 'late_memo' && isset($_GET['employee_id']) && isset($_GET['date'])) {
    // Generate individual late memo for specific employee on specific date
    $employeeId = (int)$_GET['employee_id'];
    $date = $_GET['date'];

    $employee = getEmployeeById($employeeId);
    if (!$employee) {
        die('Employee not found');
    }

    // Get late instance for this employee on the specific date
    $late_stmt = $pdo->prepare("
        SELECT
            a.date,
            a.late_minutes,
            a.check_in as check_in_time,
            s.start_time as shift_start,
            d.name as department_name
        FROM attendance a
        JOIN departments d ON a.employee_id = ? AND d.id = ?
        LEFT JOIN department_shifts ds ON d.id = ds.department_id AND WEEK(a.date, 1) = ds.week_number
        LEFT JOIN shifts s ON ds.shift_id = s.id
        WHERE a.employee_id = ? AND a.date = ? AND a.late_minutes > 0
    ");
    $late_stmt->execute([$employeeId, $employee['department_id'], $employeeId, $date]);
    $late_instances = $late_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($late_instances)) {
        die('No late instance found for this employee on the specified date');
    }

    // Create PDF memo
    $pdf->AddPage();

    // Generate the memo content
    $html = '
    <div style="font-family: Arial, sans-serif; font-size: 12px;">
        <p style="text-align: center; font-weight: bold; font-size: 14px;">MEMO</p>
        <p style="text-align: justify;"><strong>From:</strong> Human Resource Department</p>
        <p style="text-align: justify;"><strong>Date:</strong> ' . date('j F Y') . '</p>
        <p style="text-align: justify;"><strong>To:</strong> ' . htmlspecialchars($employee['name']) . '</p>
        <p style="text-align: justify;"><strong>INFO:</strong> ' . htmlspecialchars($employee['department_name']) . ' Department</p>
        <p style="text-align: justify;"><strong>Subject:</strong> QUERY REGARDING PUNCTUALITY</p>
        <p style="text-align: justify;">This letter is to address observations regarding your punctuality in returning to your workstation after scheduled breaks. Our records indicate the following instances of late reporting:</p>
        <ul>';

    foreach ($late_instances as $instance) {
        $html .= '<li>On ' . date('l, j F, Y', strtotime($instance['date'])) . ', you returned at ' . date('H:i', strtotime($instance['check_in_time'])) . ' after your scheduled shift start at ' . date('H:i', strtotime($instance['shift_start'])) . ', indicating a ' . $instance['late_minutes'] . '-minute delay.</li>';
    }

    $html .= '</ul>
        <p>You are required to explain in writing why disciplinary action should not be taken against you for these instances of late reporting after breaks.</p>
        <p>Your response is to reach this department not later than ' . date('l, j F, Y', strtotime('+1 day')) . ', at exactly 09:00 AM.</p>
        <p>Lateness in submission will not be tolerated, and failure to respond will result in appropriate sanction.</p>
        <p>I look forward to your prompt response.</p>
        <br><br>
        <table style="border: none; width: 100%;">
            <tr>
                <td style="border: none; padding: 0 20px 0 0; text-align: left;">DRAFTER\'S NAME:</td>
                <td style="border: none; padding: 0 20px; text-align: center;">APPT:</td>
                <td style="border: none; padding: 0 0 0 20px; text-align: right;">SIGNATURE</td>
            </tr>
            <tr>
                <td style="border: none; padding: 10px 20px 0 0; text-align: left;">DANSO ARCHIBALD</td>
                <td style="border: none; padding: 10px 20px 0 20px; text-align: center;">HR MANAGER</td>
                <td style="border: none; padding: 10px 0 0 20px; text-align: right;">……………………….</td>
    </div>';

    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'late_memo_' . str_replace(' ', '_', $employee['name']) . '_' . $date . '.pdf';

} elseif ($type === 'late_letters' && isset($_GET['year']) && isset($_GET['month'])) {
    // Display list of late instances with generate buttons
    $year = (int)$_GET['year'];
    $month = (int)$_GET['month'];
    $departmentId = isset($_GET['department_id']) ? (int)$_GET['department_id'] : null;

    $query = "
        SELECT
            e.id as employee_id,
            d.name as department_name,
            e.name as employee_name,
            a.date,
            a.late_minutes,
            a.check_in as check_in_time,
            s.start_time as shift_start
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        LEFT JOIN department_shifts ds ON e.department_id = ds.department_id AND WEEK(a.date, 1) = ds.week_number
        LEFT JOIN shifts s ON ds.shift_id = s.id
        WHERE DATE_FORMAT(a.date, '%Y-%m') = ? AND a.late_minutes > 0
    ";
    $params = [sprintf('%04d-%02d', $year, $month)];

    if ($departmentId) {
        $query .= " AND e.department_id = ?";
        $params[] = $departmentId;
    }

    $query .= " ORDER BY a.date, e.name";

    $late_stmt = $pdo->prepare($query);
    $late_stmt->execute($params);
    $late_data = $late_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($late_data)) {
        echo '<div style="text-align: center; padding: 20px;">';
        echo '<h2>No Late Instances Found</h2>';
        echo '<p>No late instances found for ' . date('F Y', mktime(0, 0, 0, $month, 1, $year));
        if ($departmentId) {
            echo ' in ' . getDepartmentById($departmentId)['name'] . ' department';
        }
        echo '</p>';
        echo '<a href="reports.php" class="btn btn-primary">Back to Reports</a>';
        echo '</div>';
    } else {
        echo '<div style="padding: 20px;">';
        echo '<h2>Late Instances - ' . date('F Y', mktime(0, 0, 0, $month, 1, $year));
        if ($departmentId) {
            echo ' (' . getDepartmentById($departmentId)['name'] . ' Department)';
        }
        echo '</h2>';

        echo '<div style="margin-bottom: 20px;">';
        echo '<a href="reports.php" class="btn btn-secondary">Back to Reports</a>';
        echo '</div>';

        echo '<table border="1" cellpadding="8" cellspacing="0" style="width:100%; border-collapse: collapse;">';
        echo '<thead>';
        echo '<tr style="background-color: #f8f9fa;">';
        echo '<th>Employee Name</th>';
        echo '<th>Department</th>';
        echo '<th>Date</th>';
        echo '<th>Late Minutes</th>';
        echo '<th>Action</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';

        foreach ($late_data as $row) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars($row['employee_name']) . '</td>';
            echo '<td>' . htmlspecialchars($row['department_name']) . '</td>';
            echo '<td>' . date('Y-m-d', strtotime($row['date'])) . '</td>';
            echo '<td>' . $row['late_minutes'] . ' min</td>';
            echo '<td>';
            echo '<a href="generate_pdf.php?type=late_memo&employee_id=' . $row['employee_id'] . '&date=' . $row['date'] . '" class="btn btn-primary btn-sm" target="_blank">Generate Memo</a>';
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }

    exit(); // Exit after displaying HTML page for late_letters

} elseif ($type === 'raw_times' && isset($_GET['employee_id']) && isset($_GET['year']) && isset($_GET['month'])) {
    // Generate raw times report for specific employee
    $employeeId = (int)$_GET['employee_id'];
    $year = (int)$_GET['year'];
    $month = (int)$_GET['month'];

    $employee = getEmployeeById($employeeId);
    // Employee validation already done above, so it should exist

    $attendance = getAttendance($employeeId, $year, $month);

    $pdf->Cell(0, 10, 'Raw Times Report - ' . $employee['name'], 0, 1);
    $pdf->Cell(0, 10, 'Period: ' . date('F Y', mktime(0, 0, 0, $month, 1, $year)), 0, 1);
    $pdf->Ln(5);

    $html = '<h3>Daily Attendance Details</h3>';
    $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
    $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Date</th><th>Check In</th><th>Check Out</th><th>Productive Hours</th><th>Unproductive Hours</th><th>Remark</th></tr></thead><tbody>';

    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $dayOfWeek = date('w', strtotime($date));
        if ($dayOfWeek == 0) continue; // Skip Sundays

        $record = $attendance[$date] ?? [];
        $checkIn = $record['check_in'] ?? '-';
        $checkOut = $record['check_out'] ?? '-';
        $productiveHours = isset($record['productive_hours']) ? number_format($record['productive_hours'], 1) . 'h' : '-';
        $unproductiveHours = isset($record['unproductive_hours']) ? number_format($record['unproductive_hours'], 1) . 'h' : '-';
        $remark = $record['remark'] ?? ($checkIn === '-' ? 'Absent' : '-');

        $html .= '<tr>';
        $html .= '<td>' . $date . '</td>';
        $html .= '<td>' . $checkIn . '</td>';
        $html .= '<td>' . $checkOut . '</td>';
        $html .= '<td>' . $productiveHours . '</td>';
        $html .= '<td>' . $unproductiveHours . '</td>';
        $html .= '<td>' . htmlspecialchars($remark) . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    $filename = 'raw_times_' . str_replace(' ', '_', $employee['name']) . '_' . $year . '_' . $month . '.pdf';

} elseif ($type === 'department' && $departmentId) {
    // Generate department-specific employee attendance report
    $departments = array_filter(getDepartments(), function($d) { return $d['id'] == $departmentId; });

    $deptName = getDepartmentById($departmentId)['name'];
    $pdf->Cell(0, 10, 'Employee Attendance Report - ' . $deptName, 0, 1);
    $pdf->Cell(0, 10, 'Report Period: ' . date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)), 0, 1);
    $pdf->Ln(5);

    // Department summary
    $summaryData = [];
    $summaryData[$deptName] = calculateAbsenteeism($departmentId, $currentYear, $currentMonth);

    $html = '<h3>Department Summary</h3>';
    $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
    $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Department</th><th>Total Possible Days</th><th>Days Present</th><th>Days Absent</th><th>Absenteeism Rate</th></tr></thead><tbody>';

    foreach ($summaryData as $deptName => $data) {
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars($deptName) . '</td>';
        $html .= '<td>' . $data['totalPossible'] . '</td>';
        $html .= '<td>' . $data['totalPresent'] . '</td>';
        $html .= '<td>' . $data['totalAbsences'] . '</td>';
        $html .= '<td>' . number_format($data['percentAbsent'], 2) . '%</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    // Employee attendance details table
    $allEmployees = [];
    foreach ($departments as $dept) {
        $employees = getEmployeesByDepartment($dept['id']);
        foreach ($employees as $emp) {
            $emp['department_name'] = $dept['name'];
            $allEmployees[] = $emp;
        }
    }

    if (!empty($allEmployees)) {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
        // Calculate working days (excluding Sundays)
        $workingDays = 0;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
            if (date('w', strtotime($date)) != 0) {
                $workingDays++;
            }
        }

        $html = '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
        $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee Name</th><th>Total Days Present</th><th>Total Days Absent</th><th>Absentee Rate</th><th>Remarks</th></tr></thead><tbody>';

        foreach ($allEmployees as $employee) {
            $attendance = getAttendance($employee['id'], $currentYear, $currentMonth);
            $daysAttended = 0;

            foreach ($attendance as $date => $record) {
                if (!empty($record['check_in'])) { // Present if check_in exists
                    $daysAttended++;
                }
            }

            $daysAbsent = $workingDays - $daysAttended;
            $absenteeRate = $workingDays > 0 ? ($daysAbsent / $workingDays) * 100 : 0;

            // Generate remarks based on attendance performance
            if ($absenteeRate <= 10) {
                $remarksText = 'Excellent';
            } elseif ($absenteeRate <= 20) {
                $remarksText = 'Good';
            } else {
                $remarksText = 'Needs Improvement';
            }

            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars($employee['name']) . '</td>';
            $html .= '<td>' . $daysAttended . '</td>';
            $html .= '<td>' . $daysAbsent . '</td>';
            $html .= '<td>' . number_format($absenteeRate, 1) . '%</td>';
            $html .= '<td>' . htmlspecialchars($remarksText) . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
        $pdf->writeHTML($html, true, false, true, false, '');
    } else {
        $debug = 'Debug: departmentId = ' . $departmentId . ', departments count = ' . count($departments);
        if (!empty($departments)) {
            $debug .= ', department name = ' . $departments[0]['name'];
            $test_employees = getEmployeesByDepartment($departments[0]['id']);
            $debug .= ', employees count = ' . count($test_employees);
        }
        $message = $departmentId ? 'No employees found for the selected department.' : 'No employees found.';
        $html = '<p>' . $message . '</p><p>' . $debug . '</p>';
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    $filename = 'employee_attendance_' . str_replace(' ', '_', $deptName) . '_' . $currentYear . '_' . $currentMonth . '.pdf';

}
}
else {
    // Handle general reports (no specific type)
    if ($departmentName) {
        // Generate report for specific department by name
        $departments = array_filter(getDepartments(), function($d) { return $d['name'] == $departmentName; });
        $summaryData = [];
        foreach ($departments as $dept) {
            $summaryData[$dept['name']] = calculateAbsenteeism($dept['id'], $currentYear, $currentMonth);
        }
    } elseif ($departmentId) {
        // Generate report for specific department only
        $departments = array_filter(getDepartments(), function($d) { return $d['id'] == $departmentId; });
        $summaryData = [];
        foreach ($departments as $dept) {
            $summaryData[$dept['name']] = calculateAbsenteeism($dept['id'], $currentYear, $currentMonth);
        }
    } else {
        // Generate company-wide report
        $departments = getDepartments();
        $summaryData = [];
        foreach ($departments as $dept) {
            $summaryData[$dept['name']] = calculateAbsenteeism($dept['id'], $currentYear, $currentMonth);
        }
    }

    if ($departmentId) {
        $pdf->Cell(0, 10, 'Department Report - ' . getDepartmentById($departmentId)['name'], 0, 1);
        $pdf->Cell(0, 10, 'Report Period: ' . date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)), 0, 1);
        $html = '<h3>Department Summary</h3>';
    } else {
        $pdf->Cell(0, 10, 'Report Period: ' . date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)), 0, 1);
        $html = '<h3>Department Summaries</h3>';
    }
    $pdf->Ln(5);

    // Department summaries table
    $hasData = !empty($summaryData) && array_sum(array_column($summaryData, 'totalPossible')) > 0;
    if (!$hasData) {
        $html .= '<p>No attendance data available for the selected period.</p>';
    } else {
        $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
        $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Department</th><th>Total Possible Days</th><th>Days Present</th><th>Days Absent</th><th>Absenteeism Rate</th></tr></thead><tbody>';

        foreach ($summaryData as $deptName => $data) {
            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars($deptName) . '</td>';
            $html .= '<td>' . $data['totalPossible'] . '</td>';
            $html .= '<td>' . $data['totalPresent'] . '</td>';
            $html .= '<td>' . $data['totalAbsences'] . '</td>';
            $html .= '<td>' . number_format($data['percentAbsent'], 2) . '%</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
    }
    $pdf->writeHTML($html, true, false, true, false, '');

    // Overall summary table - only show if no specific department is selected
    if (!$departmentId && !$departmentName) {
        $totalPossible = array_sum(array_column($summaryData, 'totalPossible'));
        $totalPresent = array_sum(array_column($summaryData, 'totalPresent'));
        $totalAbsences = array_sum(array_column($summaryData, 'totalAbsences'));
        $overallPercent = $totalPossible > 0 ? ($totalAbsences / $totalPossible) * 100 : 0;

        $html = '<h3>Company-Wide Summary</h3>';
        $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
        $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Metric</th><th>Value</th></tr></thead><tbody>';
        $html .= '<tr><td>Total Possible Days</td><td>' . $totalPossible . '</td></tr>';
        $html .= '<tr><td>Total Days Present</td><td>' . $totalPresent . '</td></tr>';
        $html .= '<tr><td>Total Days Absent</td><td>' . $totalAbsences . '</td></tr>';
        $html .= '<tr><td>Overall Absenteeism Rate</td><td>' . number_format($overallPercent, 2) . '%</td></tr>';
        $html .= '</tbody></table>';
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    // Employee performance details table - grouped by department
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
    // Calculate working days (excluding Sundays)
    $workingDays = 0;
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $date = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
        if (date('w', strtotime($date)) != 0) {
            $workingDays++;
        }
    }

    $hasEmployees = false;
    foreach ($departments as $dept) {
        $employees = getEmployeesByDepartment($dept['id']);
        if (!empty($employees)) {
            $hasEmployees = true;
            // Add a new page for each department
            $pdf->AddPage();
            $html = '<h3>Employee Attendance Details - ' . htmlspecialchars($dept['name']) . ' Department</h3>';
            $html .= '<table border="1" cellpadding="4" cellspacing="0" style="width:100%;">';
            $html .= '<thead><tr style="background-color:#f0f0f0;"><th>Employee Name</th><th>Total Days Present</th><th>Total Days Absent</th><th>Absentee Rate</th><th>Remarks</th></tr></thead><tbody>';

            foreach ($employees as $employee) {
                $attendance = getAttendance($employee['id'], $currentYear, $currentMonth);
                $daysAttended = 0;

                foreach ($attendance as $date => $record) {
                    if (!empty($record['check_in'])) { // Present if check_in exists
                        $daysAttended++;
                    }
                }

                $daysAbsent = $workingDays - $daysAttended;
                $absenteeRate = $workingDays > 0 ? ($daysAbsent / $workingDays) * 100 : 0;

                // Generate remarks based on attendance performance
                if ($absenteeRate <= 10) {
                    $remarksText = 'Excellent';
                } elseif ($absenteeRate <= 20) {
                    $remarksText = 'Good';
                } else {
                    $remarksText = 'Needs Improvement';
                }

                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars($employee['name']) . '</td>';
                $html .= '<td>' . $daysAttended . '</td>';
                $html .= '<td>' . $daysAbsent . '</td>';
                $html .= '<td>' . number_format($absenteeRate, 1) . '%</td>';
                $html .= '<td>' . htmlspecialchars($remarksText) . '</td>';
                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
            $pdf->writeHTML($html, true, false, true, false, '');
        }
    }

    if (!$hasEmployees) {
        $html = '<p>No employees found for the selected departments.</p>';
        $pdf->writeHTML($html, true, false, true, false, '');
    }



    $filename = 'attendance_report_' . $currentYear . '_' . $currentMonth . '.pdf';
    if ($departmentName) {
        $filename = 'attendance_report_' . str_replace(' ', '_', $departmentName) . '_' . $currentYear . '_' . $currentMonth . '.pdf';
    } elseif ($departmentId) {
        $deptName = getDepartmentById($departmentId)['name'];
        $filename = 'department_report_' . str_replace(' ', '_', $deptName) . '_' . $currentYear . '_' . $currentMonth . '.pdf';
    }
}

ob_clean();
$pdf->Output(strtolower($filename), 'D');
?>
