<?php
session_start();
require_once 'functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) {
    // For AJAX requests, return JSON error instead of redirect
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Session expired. Please refresh the page and log in again.']);
        exit();
    }
    header('Location: index.php');
    exit();
}

$companyName = "Lawson Limited Company";

// Get current month/year or use defaults
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('n');

// Departments and summaries will be loaded via AJAX
$departments = getDepartments();

// Handle POST requests for raw times
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        switch ($action) {
            case 'get_raw_times':
                $employeeId = (int)($_POST['employee_id'] ?? 0);
                $year = (int)($_POST['year'] ?? date('Y'));
                $month = (int)($_POST['month'] ?? date('n'));
                if ($employeeId) {
                    $attendance = getAttendance($employeeId, $year, $month);
                    $employee = getEmployeeById($employeeId);
                    echo json_encode([
                        'success' => true,
                        'employee' => $employee,
                        'attendance' => $attendance,
                        'year' => $year,
                        'month' => $month
                    ]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid employee ID']);
                }
                exit;
            case 'delete_user':
                $userId = (int)($_POST['user_id'] ?? 0);
                if ($userId && $userId !== $_SESSION['user_id']) { // Prevent self-deletion
                    $success = deleteUser($userId);
                    echo json_encode([
                        'success' => $success,
                        'message' => $success ? 'User deleted successfully' : 'Failed to delete user'
                    ]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid user ID or cannot delete yourself']);
                }
                exit;
            case 'submit_time_off':
                $employeeId = (int)($_POST['employee_id'] ?? 0);
                $type = $_POST['type'] ?? '';
                $startDate = $_POST['start_date'] ?? '';
                $endDate = $_POST['end_date'] ?? '';
                $reason = $_POST['reason'] ?? null;

                if (!$employeeId) {
                    echo json_encode(['success' => false, 'error' => 'Please select an employee']);
                    exit;
                }

                $result = submitTimeOffRequest($employeeId, $type, $startDate, $endDate, $reason);
                echo json_encode($result);
                exit;
            case 'approve_request':
                $requestId = (int)($_POST['request_id'] ?? 0);
                $result = approveTimeOffRequest($requestId, $_SESSION['user_id'], 'approved');
                echo json_encode($result);
                exit;
            case 'reject_request':
                $requestId = (int)($_POST['request_id'] ?? 0);
                $reason = $_POST['reason'] ?? null;
                $result = approveTimeOffRequest($requestId, $_SESSION['user_id'], 'rejected', $reason);
                echo json_encode($result);
                exit;
            case 'get_summaries':
                $year = (int)($_POST['year'] ?? $currentYear);
                $month = (int)($_POST['month'] ?? $currentMonth);
                // Calculate total working days in the month
                $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                $workingDaysInMonth = 0;
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $dayOfWeek = date('w', strtotime($date));
                    if ($dayOfWeek != 0) $workingDaysInMonth++; // not Sunday
                }

                $departmentsWithEmployees = getDepartmentsWithEmployees();
                $summaryData = [];
                foreach ($departmentsWithEmployees as $dept) {
                    $employees = $dept['employees'];
                    $totalPossible = count($employees) * $workingDaysInMonth;
                    $totalPresent = 0;
                    $totalAbsences = 0;
                    $deptPerf = getDepartmentPerformance($dept['id'], $year, $month);
                    $totalProductive = 0;
                    $totalUnproductive = 0;
                    foreach ($deptPerf as $perf) {
                        $totalProductive += $perf['total_productive_hours'];
                        $totalUnproductive += $perf['total_unproductive_hours'];
                    }
                    $avgProductive = count($deptPerf) > 0 ? $totalProductive / count($deptPerf) : 0;
                    foreach ($employees as $emp) {
                        $attendance = getAttendance($emp['id'], $year, $month);
                        $presentDays = 0;
                        foreach ($attendance as $date => $data) {
                            // Check for check-in time instead of present field
                            if (!empty($data['check_in'])) $presentDays++;
                        }
                        $totalPresent += $presentDays;
                        $totalAbsences += $workingDaysInMonth - $presentDays;
                    }
                    $percentAbsent = $totalPossible > 0 ? ($totalAbsences / $totalPossible) * 100 : 0;
                    $summaryData[$dept['name']] = [
                        'id' => $dept['id'],
                        'totalPossible' => $totalPossible,
                        'totalPresent' => $totalPresent,
                        'totalAbsences' => $totalAbsences,
                        'percentAbsent' => $percentAbsent,
                        'avgProductive' => $avgProductive,
                        'totalProductive' => $totalProductive,
                        'totalUnproductive' => $totalUnproductive
                    ];
                }
                // Overall
                $totalPossible = array_sum(array_map(function($dept) { return $dept['totalPossible']; }, $summaryData));
                $totalPresent = array_sum(array_map(function($dept) { return $dept['totalPresent']; }, $summaryData));
                $totalAbsences = array_sum(array_map(function($dept) { return $dept['totalAbsences']; }, $summaryData));
                $overallPercent = $totalPossible > 0 ? ($totalAbsences / $totalPossible) * 100 : 0;
                $allDeptPerf = [];
                foreach ($departments as $dept) {
                    $deptPerf = getDepartmentPerformance($dept['id'], $year, $month);
                    $allDeptPerf = array_merge($allDeptPerf, $deptPerf);
                }
                $companyTotalProductive = array_sum(array_map(function($perf) { return $perf['total_productive_hours'] ?? 0; }, $allDeptPerf));
                $companyTotalUnproductive = array_sum(array_map(function($perf) { return $perf['total_unproductive_hours'] ?? 0; }, $allDeptPerf));
                $companyAvgProductive = count($allDeptPerf) > 0 ? $companyTotalProductive / count($allDeptPerf) : 0;
                $overall = [
                    'totalPossible' => $totalPossible,
                    'totalPresent' => $totalPresent,
                    'totalAbsences' => $totalAbsences,
                    'overallPercent' => $overallPercent,
                    'companyAvgProductive' => $companyAvgProductive,
                    'companyTotalProductive' => $companyTotalProductive,
                    'companyTotalUnproductive' => $companyTotalUnproductive,
                    'title' => date('F Y', mktime(0, 0, 0, $month, 1, $year))
                ];
                echo json_encode(['summaryData' => $summaryData, 'overall' => $overall]);
                exit;
            case 'get_late_employees':
                $departmentId = (int)($_POST['department_id'] ?? 0);
                $year = (int)($_POST['year'] ?? date('Y'));
                $month = (int)($_POST['month'] ?? date('n'));
                if ($departmentId) {
                    global $pdo;
                    $stmt = $pdo->prepare("
                        SELECT DISTINCT e.name as employee_name, e.id as employee_id
                        FROM attendance a
                        JOIN employees e ON a.employee_id = e.id
                        WHERE e.department_id = ? AND DATE_FORMAT(a.date, '%Y-%m') = ? AND a.late_minutes > 0
                        ORDER BY e.name
                    ");
                    $stmt->execute([$departmentId, sprintf('%04d-%02d', $year, $month)]);
                    $late_employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    echo json_encode(['success' => true, 'late_employees' => $late_employees]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid department ID']);
                }
                exit;
            case 'get_department_employees':
                $departmentId = (int)($_POST['department_id'] ?? 0);
                $year = (int)($_POST['year'] ?? date('Y'));
                $month = (int)($_POST['month'] ?? date('n'));
                if ($departmentId) {
                    $employees = getEmployeesByDepartment($departmentId);
                    $employeeData = [];
                    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                    $workingDays = 0;
                    for ($day = 1; $day <= $daysInMonth; $day++) {
                        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                        if (date('w', strtotime($date)) != 0) {
                            $workingDays++;
                        }
                    }
                    foreach ($employees as $employee) {
                        $attendance = getAttendance($employee['id'], $year, $month);
                        $daysAttended = 0;
                        $remarks = [];
                        foreach ($attendance as $date => $record) {
                            if (!empty($record['check_in'])) {
                                $daysAttended++;
                                if (!empty($record['remark'])) {
                                    $remarks[] = date('M j', strtotime($date)) . ': ' . $record['remark'];
                                }
                            }
                        }
                        $daysAbsent = $workingDays - $daysAttended;
                        $absenteeRate = $workingDays > 0 ? ($daysAbsent / $workingDays) * 100 : 0;
                        $remarksText = !empty($remarks) ? implode('; ', $remarks) : '';
                        if (empty($remarksText)) {
                            if ($absenteeRate <= 10) {
                                $remarksText = 'Excellent';
                            } elseif ($absenteeRate <= 20) {
                                $remarksText = 'Good';
                            } else {
                                $remarksText = 'Needs Improvement';
                            }
                        }
                        $employeeData[] = [
                            'name' => $employee['name'],
                            'days_present' => $daysAttended,
                            'days_absent' => $daysAbsent,
                            'absentee_rate' => number_format($absenteeRate, 1),
                            'remarks' => $remarksText
                        ];
                    }
                    echo json_encode(['success' => true, 'employees' => $employeeData]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid department ID']);
                }
                exit;
            case 'add_department':
                $name = trim($_POST['name'] ?? '');
                if (empty($name)) {
                    echo json_encode(['success' => false, 'error' => 'Department name is required']);
                    exit;
                }
                $result = addDepartment($name);
                if ($result === false) {
                    echo json_encode(['success' => false, 'error' => 'Department name already exists']);
                } elseif ($result) {
                    echo json_encode(['success' => true, 'message' => 'Department added successfully', 'department_id' => $result]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Failed to add department']);
                }
                exit;
            case 'update_department':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                if (!$id || empty($name)) {
                    echo json_encode(['success' => false, 'error' => 'Department ID and name are required']);
                    exit;
                }
                $result = updateDepartment($id, $name);
                if ($result === false) {
                    echo json_encode(['success' => false, 'error' => 'Department name already exists']);
                } elseif ($result) {
                    echo json_encode(['success' => true, 'message' => 'Department updated successfully']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Failed to update department']);
                }
                exit;
            case 'delete_department':
                $id = (int)($_POST['id'] ?? 0);
                if (!$id) {
                    echo json_encode(['success' => false, 'error' => 'Department ID is required']);
                    exit;
                }
                $result = deleteDepartment($id);
                echo json_encode($result);
                exit;
            case 'get_departments':
                $page = (int)($_POST['page'] ?? 1);
                $perPage = 10;
                $search = trim($_POST['search'] ?? '');
                $offset = ($page - 1) * $perPage;

                global $pdo;
                $whereClause = '';
                $params = [];
                if (!empty($search)) {
                    $whereClause = 'WHERE LOWER(name) LIKE LOWER(?)';
                    $params[] = '%' . $search . '%';
                }

                // Get total count
                $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM departments $whereClause");
                $countStmt->execute($params);
                $total = $countStmt->fetch()['total'];
                $totalPages = ceil($total / $perPage);

                // Get departments with employee count
                $stmt = $pdo->prepare("
                    SELECT d.*, COUNT(e.id) as employee_count
                    FROM departments d
                    LEFT JOIN employees e ON d.id = e.department_id
                    $whereClause
                    GROUP BY d.id
                    ORDER BY d.name
                    LIMIT $perPage OFFSET $offset
                ");
                $stmt->execute($params);
                $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    'success' => true,
                    'departments' => $departments,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'currentPage' => $page
                ]);
                exit;
            case 'get_users':
                $page = (int)($_POST['page'] ?? 1);
                $perPage = 10;
                $search = trim($_POST['search'] ?? '');
                $offset = ($page - 1) * $perPage;

                global $pdo;
                $whereClause = '';
                $params = [];
                if (!empty($search)) {
                    $whereClause = 'WHERE u.username LIKE ? OR u.full_name LIKE ? OR u.role LIKE ? OR d.name LIKE ?';
                    $searchParam = '%' . $search . '%';
                    $params = [$searchParam, $searchParam, $searchParam, $searchParam];
                }

                // Get total count
                $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM users u LEFT JOIN departments d ON u.department_id = d.id $whereClause");
                $countStmt->execute($params);
                $total = $countStmt->fetch()['total'];
                $totalPages = ceil($total / $perPage);

                // Get users
                $stmt = $pdo->prepare("
                    SELECT u.*, d.name as department_name
                    FROM users u
                    LEFT JOIN departments d ON u.department_id = d.id
                    $whereClause
                    ORDER BY u.created_at DESC
                    LIMIT $perPage OFFSET $offset
                ");
                $stmt->execute($params);
                $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    'success' => true,
                    'users' => $users,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'currentPage' => $page
                ]);
                exit;
            case 'get_employees':
                $page = (int)($_POST['page'] ?? 1);
                $perPage = 15;
                $search = trim($_POST['search'] ?? '');
                $year = (int)($_POST['year'] ?? date('Y'));
                $month = (int)($_POST['month'] ?? date('n'));
                $offset = ($page - 1) * $perPage;

                global $pdo;
                $whereClause = '';
                $params = [];
                if (!empty($search)) {
                    $whereClause = 'WHERE LOWER(e.name) LIKE LOWER(?) OR LOWER(d.name) LIKE LOWER(?)';
                    $searchParam = '%' . strtolower($search) . '%';
                    $params = [$searchParam, $searchParam];
                }

                // Get total count
                $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM employees e LEFT JOIN departments d ON e.department_id = d.id $whereClause");
                $countStmt->execute($params);
                $total = $countStmt->fetch()['total'];
                $totalPages = ceil($total / $perPage);

                // Get employees
                $stmt = $pdo->prepare("
                    SELECT e.*, d.name as department_name
                    FROM employees e
                    LEFT JOIN departments d ON e.department_id = d.id
                    $whereClause
                    ORDER BY e.name
                    LIMIT $perPage OFFSET $offset
                ");
                $stmt->execute($params);
                $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

                // Calculate performance for each employee
                $employeeData = [];
                $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                $workingDays = 0;
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    if (date('w', strtotime($date)) != 0) {
                        $workingDays++;
                    }
                }
                foreach ($employees as $employee) {
                    $attendance = getAttendance($employee['id'], $year, $month);
                    $daysAttended = 0;
                    $totalProductive = 0;
                    $totalUnproductive = 0;

                    foreach ($attendance as $date => $data) {
                        if (!empty($data['check_in'])) {
                            $daysAttended++;
                            $totalProductive += $data['productive_hours'] ?? 0;
                            $totalUnproductive += $data['unproductive_hours'] ?? 0;
                        }
                    }

                    $attendanceRate = $workingDays > 0 ? number_format(($daysAttended / $workingDays) * 100, 1) : 0;

                    $remarks = 'Good';
                    if ($totalProductive < 160) {
                        $remarks = 'Needs Improvement';
                    } elseif ($totalProductive >= 200) {
                        $remarks = 'Excellent';
                    }

                    $employeeData[] = [
                        'id' => $employee['id'],
                        'name' => $employee['name'],
                        'department_name' => $employee['department_name'],
                        'daysAttended' => $daysAttended,
                        'totalProductive' => round($totalProductive, 1),
                        'totalUnproductive' => round($totalUnproductive, 1),
                        'attendanceRate' => $attendanceRate,
                        'remarks' => $remarks
                    ];
                }

                echo json_encode([
                    'success' => true,
                    'employees' => $employeeData,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'currentPage' => $page
                ]);
                exit;
            case 'break_over':
                $employeeId = (int)($_POST['employee_id'] ?? 0);
                $date = $_POST['date'] ?? '';
                if ($employeeId && $date) {
                    $time = date('H:i:s');
                    $result = breakOver($employeeId, $date, $time);
                    if ($result['success']) {
                        echo json_encode([
                            'success' => true,
                            'message' => $result['message'],
                            'late_minutes' => $result['late_minutes']
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'message' => $result['message']]);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => 'Invalid data']);
                }
                exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo escapeHtml($companyName); ?> | Attendance Dashboard</title>
  <link rel="stylesheet" href="assets/attan.css" />
  <style>
    .dashboard-container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 20px;
    }
    .dashboard-header {
      text-align: center;
      margin-bottom: 30px;
    }
    .month-selector {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 10px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }
    .summary-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }
    .department-card {
      border: 1px solid #ddd;
      border-radius: 8px;
      padding: 20px;
      background: #fff;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
      transition: background-color 0.3s ease;
    }
    .department-card:hover {
      background-color: #f8f9fa;
    }
    .absentees-list {
      margin-top: 15px;
      padding: 10px;
      background: #f9f9f9;
      border: 1px solid #eee;
      border-radius: 6px;
      display: none;
    }
    .absentees-list h4 {
      margin: 0 0 10px 0;
      color: #333;
      font-size: 1em;
    }
    .absentees-list table {
      width: 100%;
      border-collapse: collapse;
      font-size: 12px;
    }
    .absentees-list th, .absentees-list td {
      padding: 6px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }
    .absentees-list th {
      background: #f0f0f0;
      font-weight: bold;
    }
    .department-name {
      font-size: 1.2em;
      font-weight: bold;
      margin-bottom: 15px;
      color: #2e8b57;
    }
    .metric {
      display: flex;
      justify-content: space-between;
      margin-bottom: 8px;
    }
    .metric-label {
      font-weight: 500;
    }
    .metric-value {
      font-weight: bold;
    }
    .absenteeism-bar {
      margin-top: 15px;
    }
    .bar-container {
      background: #eee;
      border-radius: 10px;
      height: 20px;
      overflow: hidden;
      position: relative;
      border: 1px solid #ddd;
    }
    .bar-fill {
      height: 100%;
      background: linear-gradient(90deg, #e74c3c, #ff7b6b);
      transition: width 0.3s ease;
    }
    .bar-text {
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      text-align: center;
      line-height: 20px;
      font-size: 12px;
      color: #fff;
      font-weight: bold;
    }
    .overall-summary {
      background: #f8f9fa;
      border: 1px solid #dee2e6;
      border-radius: 8px;
      padding: 20px;
      margin-top: 30px;
    }
    .overall-title {
      font-size: 1.3em;
      font-weight: bold;
      margin-bottom: 20px;
      text-align: center;
    }
    .back-link {
      display: inline-block;
      margin-bottom: 20px;
      padding: 10px 15px;
      background: #0069d9;
      color: #fff;
      text-decoration: none;
      border-radius: 6px;
    }
    .back-link:hover {
      background: #0056b3;
    }
    .raw-times-link {
      color: white;
      background: #0069d9;
      text-decoration: none;
      font-size: 12px;
      padding:5px;
      border-radius:5px;
      width: 70px;
      outline:none;
    }
    .edit-dept-btn{
      background:#0069d9;
      outline:none;
      border-radius:7px;
      padding:5px;
      color:white;
      border:1px solid white;
      width:70px;
    }
    .delete-dept-btn{
      background:red;
      outline:none;
      border-radius:7px;
      padding:5px;
      color:white;
      border:none;
      width:70px;
    }
    .delete-user-btn{
       background:red;
      outline:none;
      border-radius:7px;
      padding:5px;
      color:white;
      border:1px solid white;
      width:70px;
    }
    .pdf-link {
      display: inline-block;
      margin-left: 10px;
      padding: 10px 15px;
      background: #28a745;
      color: #fff;
      text-decoration: none;
      border-radius: 6px;
    }
    .pdf-link:hover {
      background: #218838;
    }

/* ====== RESPONSIVE DESIGN ====== */

/* Mobile: <768px */
@media (max-width: 767px) {
  .dashboard-container {
    max-width: 100%;
    padding: 5px;
  }

  .month-selector {
    flex-direction: column;
    gap: 5px;
  }

  .month-selector label {
    margin-bottom: 2px;
    font-size: 12px;
  }

  .month-selector input, .month-selector button, .month-selector a {
    width: 100%;
    padding: 8px;
    font-size: 14px; /* Prevent zoom on iOS */
  }

  .summary-grid {
    grid-template-columns: 1fr;
    gap: 8px;
  }

  .department-card {
    padding: 8px;
    border-radius: 4px;
  }

  .department-name {
    font-size: 1em;
    margin-bottom: 8px;
  }

  .metric {
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    margin-bottom: 4px;
  }

  .metric-label {
    font-weight: bold;
    font-size: 11px;
  }

  .metric-value {
    font-size: 12px;
  }

  .absenteeism-bar {
    margin-top: 8px;
  }

  .bar-container {
    height: 16px;
  }

  .bar-text {
    line-height: 16px;
    font-size: 10px;
  }

  .overall-summary {
    padding: 8px;
    margin-top: 15px;
  }

  .overall-title {
    font-size: 1.1em;
    margin-bottom: 10px;
  }

  .back-link {
    width: auto;
    max-width: 200px;
    text-align: center;
    margin-bottom: 5px;
    padding: 6px 10px;
    font-size: 12px;
  }

  .pdf-link {
    display: block;
    text-align: center;
    margin-bottom: 5px;
    padding: 6px 10px;
    font-size: 12px;
  }

  .users-section, .employee-performance-section {
    padding: 8px;
    margin-bottom: 15px;
  }

  .users-table-container, .performance-table-container, .time-off-table-container {
    overflow-x: auto;
  }

  .users-table, .performance-table, .time-off-table {
    font-size: 10px;
  }

  .users-table th, .users-table td, .performance-table th, .performance-table td, .time-off-table th, .time-off-table td {
    padding: 4px;
  }

  .delete-user-btn, .raw-times-btn, .approve-btn, .reject-btn {
    padding: 4px 6px;
    font-size: 10px;
  }

  .time-off-section {
    margin-bottom: 15px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 10px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
  }

  .time-off-section h3 {
    margin-top: 0;
    color: #333;
    font-size: 1.1em;
  }

  .time-off-section form {
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .time-off-section label {
    font-weight: bold;
    font-size: 11px;
  }

  .time-off-section input, .time-off-section select, .time-off-section textarea {
    padding: 6px;
    border: 1px solid #ddd;
    border-radius: 3px;
    font-size: 12px;
  }

  .time-off-section textarea {
    resize: vertical;
  }

  .time-off-section button {
    padding: 8px;
    background: #28a745;
    color: #fff;
    border: none;
    border-radius: 3px;
    cursor: pointer;
    font-size: 12px;
  }

  .time-off-section button:hover {
    background: #218838;
  }

  .leave-balances-section {
    margin-bottom: 15px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 10px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
  }

  .leave-balances-section h3 {
    margin-top: 0;
    color: #333;
    font-size: 1.1em;
  }

  .balances {
    display: flex;
    gap: 10px;
  }

  .balance-item {
    display: flex;
    flex-direction: column;
  }

  .balance-label {
    font-weight: bold;
    font-size: 11px;
  }

  .balance-value {
    font-size: 1em;
    color: #2e8b57;
  }

  /* Mobile responsive for balances */
  @media (max-width: 767px) {
    .balances {
      flex-direction: column;
      gap: 5px;
    }
  }

  /* Raw times modal mobile adjustments */
  #rawTimesModal .panel {
    width: 95%;
    padding: 8px;
    max-height: 85vh;
  }
  #rawTimesModal .panel header {
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
    margin-bottom: 10px;
  }
  #rawTimesModal .panel header #rawTimesTitle {
    font-size: 11px;
    width: 100%;
    max-width: none;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    line-height: 1.1;
  }
  #rawTimesModal .panel header > div:last-child {
    display: flex;
    width: 100%;
    gap: 5px;
  }
  #rawTimesModal .panel .body {
    max-height: 70vh;
    font-size: 10px;
    padding: 4px;
  }
  #rawTimesModal .panel .body table {
    font-size: 10px;
  }
  #rawTimesModal .panel .body table th, #rawTimesModal .panel .body table td {
    padding: 2px;
  }
  #rawTimesModal .close {
    padding: 4px 8px;
    font-size: 11px;
  }
  #rawTimesModal .download-pdf-btn {
    flex: 1;
    padding: 4px 8px;
    font-size: 11px;
  }
}

/* Tablet: 768px - 1023px */
@media (min-width: 768px) and (max-width: 1023px) {
  .dashboard-container {
    max-width: 95%;
    padding: 15px;
  }

  .summary-grid {
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
  }

  .month-selector {
    gap: 10px;
  }

  .month-selector input, .month-selector button, .month-selector a {
    flex: 1;
    min-width: 150px;
  }

  .users-section, .employee-performance-section {
    padding: 18px;
  }

  .users-table, .performance-table {
    font-size: 14px;
  }
}

/* Desktop: >1024px - No changes needed, default styles apply */

    .users-section {
      margin-bottom: 30px;
      background: #fff;
      border: 1px solid #ddd;
      border-radius: 8px;
      padding: 20px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .users-section h3 {
      margin-top: 0;
      color: #333;
      font-size: 1.2em;
    }

    .users-table-container {
      overflow-x: auto;
    }

    .users-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 15px;
    }

    .users-table th, .users-table td {
      padding: 10px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }

    .users-table th {
      background: #f8f9fa;
      font-weight: 600;
      color: #333;
    }

    .users-table tr:hover {
      background: #f8f9fa;
    }

    .departments-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 15px;
    }

    .departments-table th, .departments-table td {
      padding: 10px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }

    .departments-table th {
      background: #f8f9fa;
      font-weight: 600;
      color: #333;
    }

    .departments-table tr:hover {
      background: #f8f9fa;
    }

    .time-off-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 15px;
    }

    .time-off-table th, .time-off-table td {
      padding: 10px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }

    .time-off-table th {
      background: #f8f9fa;
      font-weight: 600;
      color: #333;
    }

    .time-off-table tr:hover {
      background: #f8f9fa;
    }

    .status-approved {
      color: #28a745;
      font-weight: bold;
    }

    .status-rejected {
      color: #dc3545;
      font-weight: bold;
    }

    .status-pending {
      color: #ffc107;
      font-weight: bold;
    }

    .pagination-link {
      display: inline-block;
      padding: 8px 12px;
      margin: 0 2px;
      background: #007bff;
      color: #fff;
      text-decoration: none;
      border-radius: 4px;
    }

    .pagination-link:hover {
      background: #0056b3;
    }

    .employee-performance-section {
      margin-bottom: 30px;
      background: #fff;
      border: 1px solid #ddd;
      border-radius: 8px;
      padding: 20px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .employee-performance-section h3 {
      margin-top: 0;
      color: #333;
      font-size: 1.2em;
    }

    .performance-table-container {
      overflow-x: auto;
    }

    .performance-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 15px;
    }

    .performance-table th, .performance-table td {
      padding: 8px;
      text-align: left;
      border-bottom: 1px solid #ddd;
    }

    .performance-table th {
      background: #f8f9fa;
      font-weight: 600;
      color: #333;
    }

    .performance-table tr:hover {
      background: #f8f9fa;
    }

    .raw-times-link {
      color: white;
      text-decoration: none;
      font-size: 12px;
    }

    /* .raw-times-link:hover {
      text-decoration: underline;
    } */

    /* Raw times modal */
    #rawTimesModal {
      position: fixed;left:0;right:0;top:0;bottom:0;background:rgba(0,0,0,0.5);display:none;align-items:center;justify-content:center;z-index:9999;
    }
    #rawTimesModal .panel {
      width: 90%;
      max-width: 800px;
      max-height: 80vh;
      background: #fff;
      border-radius: 8px;
      padding: 20px;
      box-shadow: 0 4px 6px rgba(0,0,0,0.1);
      overflow: hidden;
    }
    #rawTimesModal .panel header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}
    #rawTimesModal .panel header #rawTimesTitle{flex:1;min-width:0;max-width:calc(50% - 50px);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    #rawTimesModal .panel .body{max-height:60vh;overflow:auto;font-size:13px}
    #rawTimesModal .close{background:#e53e3e;color:#fff;border:none;border-radius:6px;padding:6px 10px;cursor:pointer}
    #rawTimesModal .download-pdf-btn{background:#28a745;color:#fff;border:none;border-radius:6px;padding:6px 10px;cursor:pointer;margin-right:5px}

    /* Responsive styles for raw times modal */
    @media (max-width: 767px) {
      #rawTimesModal .panel {
        width: 98%;
        padding: 10px;
        max-height: 90vh;
      }
      #rawTimesModal .panel header {
        flex-direction: column;
        align-items: flex-start;
        gap: 3px;
        margin-bottom: 15px;
      }
      #rawTimesModal .panel header #rawTimesTitle {
        font-size: 12px;
        width: 100%;
        max-width: none;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        line-height: 1.1;
      }
      #rawTimesModal .panel .body {
        max-height: 70vh;
        font-size: 11px;
        padding: 8px;
      }
      #rawTimesModal .panel .body table {
        font-size: 11px;
      }
      #rawTimesModal .panel .body table th, #rawTimesModal .panel .body table td {
        padding: 3px;
      }
      #rawTimesModal .close {
        align-self: center;
        padding: 6px 10px;
        font-size: 12px;
        margin-top: 5px;
      }
    }
  </style>
</head>
<body>
  <header>
    <h1><?php echo escapeHtml($companyName); ?></h1>
    <h3>Attendance Dashboard</h3>
    <nav style="margin-top: 15px;">
      <a href="dashboard.php" style="margin-right: 15px; text-decoration: none; color: #007bff;">Dashboard</a>
      <a href="shift_management.php" style="margin-right: 15px; text-decoration: none; color: #007bff;">Shift Management</a>

      <a href="reports.php" style="margin-right: 15px; text-decoration: none; color: #007bff;">Reports</a>
      <a href="absence_report.php" style="margin-right: 15px; text-decoration: none; color: #007bff;">Absence Report</a>
      <a href="logout.php" style="text-decoration: none; color: #dc3545;">Logout</a>
    </nav>
  </header>

  <div class="dashboard-container">
    <a href="index.php" class="back-link">← Back to Attendance Tracker</a>

    <?php if (isset($_SESSION['message'])): ?>
      <div class="alert success">
        <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
      </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
      <div class="alert error">
        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>

    <div class="month-selector">
      <label for="month">Select Month:</label>
      <input type="month" id="month" value="<?php echo sprintf('%04d-%02d', $currentYear, $currentMonth); ?>" required>
      <button id="loadMonth">Load</button>
    </div>

    <!-- Users List Section -->
    <div class="users-section">
      <h3 id="usersSectionTitle">Registered Users</h3>
      <div class="search-container" style="margin-bottom: 15px;">
        <input type="text" id="userSearch" placeholder="Search users by username, name, role, or department..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
      </div>
      <div class="users-table-container">
        <table class="users-table">
          <thead>
            <tr>
              <th>Username</th>
              <th>Full Name</th>
              <th>Role</th>
              <th>Department</th>
              <th>Created</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="usersTableBody">
            <!-- Users will be loaded here via AJAX -->
          </tbody>
        </table>
      </div>
      <div id="usersPagination" class="pagination" style="margin-top: 15px; text-align: center;" data-type="users">
        <!-- Pagination will be loaded here -->
      </div>
    </div>

    <!-- Employee Performance Section -->
    <div class="employee-performance-section">
      <h3>Employee Performance for <?php echo date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)); ?></h3>
      <div class="search-container" style="margin-bottom: 15px;">
        <input type="text" id="employeeSearch" placeholder="Search employees by name or department..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
      </div>
      <div class="performance-table-container">
        <table class="performance-table">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Department</th>
              <th>Days Attended</th>
              <th>Productive Hours</th>
              <th>Unproductive Hours</th>
              <th>Attendance Rate (%)</th>
              <th>Remarks</th>
              <th>Raw Times</th>
            </tr>
          </thead>
          <tbody id="employeesTableBody">
            <!-- Employees will be loaded here via AJAX -->
          </tbody>
        </table>
      </div>
      <div id="employeesPagination" class="pagination" style="margin-top: 15px; text-align: center;">
        <!-- Pagination will be loaded here -->
      </div>
    </div>

    <!-- Department Management Section -->
    <div class="departments-section">
      <h3>Department Management</h3>
      <div class="search-container" style="margin-bottom: 15px;">
        <button id="addDepartmentBtn" style="background: #28a745; color: #fff; border: none; padding: 10px 15px; border-radius: 4px; cursor: pointer; font-size: 12px;">Add Department</button>
      </div>
      <div class="departments-table-container">
        <table class="departments-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Employee Count</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="departmentsTableBody">
            <!-- Departments will be loaded here via AJAX -->
          </tbody>
        </table>
      </div>
      <div id="departmentsPagination" class="pagination" style="margin-top: 15px; text-align: center;">
        <!-- Pagination will be loaded here -->
      </div>
    </div>

    <!-- Time-Off Request Section -->
    <div class="time-off-section">
      <h3>Request Time Off</h3>
      <form id="timeOffForm">
        <label for="employeeSelect">Select Employee:</label>
        <select id="employeeSelect" name="employee_id" required>
          <option value="">Select Employee</option>
          <?php
          $employees = getEmployees();
          foreach ($employees as $employee) {
            echo '<option value="' . $employee['id'] . '">' . escapeHtml($employee['name']) . ' (' . escapeHtml($employee['department_name']) . ')</option>';
          }
          ?>
        </select>

        <label for="timeOffType">Type of Leave:</label>
        <select id="timeOffType" name="type" required>
          <option value="">Select Type</option>
          <option value="vacation">Vacation</option>
          <option value="sick">Sick Leave</option>
          <option value="personal">Personal Leave</option>
          <option value="other">Other</option>
        </select>

        <label for="startDate">Start Date:</label>
        <input type="date" id="startDate" name="start_date" required>

        <label for="endDate">End Date:</label>
        <input type="date" id="endDate" name="end_date" required>

        <label for="reason">Reason (Optional):</label>
        <textarea id="reason" name="reason" rows="3" placeholder="Please provide a reason for your time-off request..."></textarea>

        <button type="submit">Submit Request</button>
      </form>
    </div>

    <!-- Leave Balances Section -->
    <div class="leave-balances-section">
      <h3>Your Leave Balances</h3>
      <?php
      $approvedCounts = [];
      $types = ['vacation', 'sick', 'personal', 'break'];
      foreach ($types as $type) {
          $stmt = $pdo->prepare("SELECT COUNT(DISTINCT employee_id) as count FROM time_off_requests WHERE status = 'approved' AND type = ?");
          $stmt->execute([$type]);
          $approvedCounts[$type] = $stmt->fetch()['count'];
      }
      ?>
      <div class="balances">
        <div class="balance-item">
          <span class="balance-label">Vacation:</span>
          <span class="balance-value"><?php echo $approvedCounts['vacation']; ?></span>
        </div>
        <div class="balance-item">
          <span class="balance-label">Sick :</span>
          <span class="balance-value"><?php echo $approvedCounts['sick']; ?></span>
        </div>
        <div class="balance-item">
          <span class="balance-label">Personal:</span>
          <span class="balance-value"><?php echo $approvedCounts['personal']; ?></span>
        </div>
        <div class="balance-item">
          <span class="balance-label">Break :</span>
          <span class="balance-value"><?php echo $approvedCounts['break']; ?></span>
        </div>
      </div>
    </div>

    <div id="summary-grid" class="summary-grid">
      <!-- Department summaries will be loaded here via AJAX -->
    </div>

    <div id="overall-summary" class="overall-summary">
      <!-- Overall summary will be loaded here via AJAX -->
    </div>

    <!-- Time-Off Requests Management Section -->
    <div class="time-off-management-section">
      <h3>Time-Off Requests Management</h3>
      <?php
      $allRequests = getTimeOffRequests(null, null, $currentYear, $currentMonth); // Get requests for current month
      if (empty($allRequests)) {
        echo '<p>No time-off requests found.</p>';
      } else {
        echo '<div class="time-off-table-container">';
        echo '<table class="time-off-table">';
        echo '<thead><tr><th>Employee</th><th>Type</th><th>Start Date</th><th>End Date</th><th>Status</th><th>Reason</th><th>Requested</th><th>Actions</th></tr></thead><tbody>';
        foreach ($allRequests as $request) {
          $statusClass = $request['status'] == 'approved' ? 'status-approved' : ($request['status'] == 'rejected' ? 'status-rejected' : 'status-pending');
          echo '<tr>';
          echo '<td>' . escapeHtml($request['employee_name']) . '</td>';
          echo '<td>' . escapeHtml($request['type']) . '</td>';
          echo '<td>' . escapeHtml($request['start_date']) . '</td>';
          echo '<td>' . escapeHtml($request['end_date']) . '</td>';
          echo '<td><span class="status ' . $statusClass . '">' . escapeHtml($request['status']) . '</span></td>';
          echo '<td>' . escapeHtml($request['reason'] ?? '') . '</td>';
          echo '<td>' . date('M d, Y', strtotime($request['created_at'])) . '</td>';
          echo '<td>';
          if ($request['status'] === 'pending') {
            echo '<button class="approve-btn" data-request-id="' . $request['id'] . '">Approve</button>';
            echo '<button class="reject-btn" data-request-id="' . $request['id'] . '">Reject</button>';
          } else {
            echo 'N/A';
          }
          echo '</td>';
          echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
      }
      ?>
    </div>

  </div>

  <footer>
    <p>© 2025 <?php echo escapeHtml($companyName); ?> | Attendance Dashboard</p>
  </footer>

  <!-- Raw times modal -->
  <div id="rawTimesModal" role="dialog" aria-hidden="true">
    <div class="panel">
      <header>
        <div id="rawTimesTitle"><strong>Raw Times</strong></div>
        <div>
          <button class="download-pdf-btn" id="downloadPdfBtn">Download PDF</button>
          <button class="close" id="rawTimesClose">Close</button>
        </div>
      </header>
      <div class="body" id="rawTimesBody"></div>
    </div>
  </div>

  <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Current search values
      let currentDepartmentSearch = '';
      let currentUserSearch = '';
      let currentEmployeeSearch = '';

      // Load Month button
      document.getElementById('loadMonth').addEventListener('click', () => {
        const monthValue = document.getElementById('month').value;
        const [year, month] = monthValue.split('-').map(n => parseInt(n, 10));
        window.location.href = `dashboard.php?year=${year}&month=${month}`;
      });

      // Load users and employees on page load
      loadUsers();
      loadEmployees();



      // Search functionality for users
      document.getElementById('userSearch').addEventListener('input', function() {
        currentUserSearch = this.value;
        loadUsers(1, this.value);
      });

      // Search functionality for employees
      document.getElementById('employeeSearch').addEventListener('input', function() {
        currentEmployeeSearch = this.value;
        loadEmployees(1, this.value);
      });

      // Event delegation for pagination and raw times links
      document.addEventListener('click', function(e) {
        if (e.target.classList.contains('pagination-link')) {
          e.preventDefault();
          const page = parseInt(e.target.getAttribute('data-page'));
          const type = e.target.getAttribute('data-type');
          if (type === 'users') {
            loadUsers(page, currentUserSearch);
          } else if (type === 'employees') {
            loadEmployees(page, currentEmployeeSearch);
          } else if (type === 'departments') {
            loadDepartments(page, currentDepartmentSearch);
          }
        } else if (e.target.classList.contains('raw-times-link')) {
          e.preventDefault();
          const employeeId = e.target.getAttribute('data-employee-id');
          const employeeName = e.target.getAttribute('data-employee-name');
          if (!employeeId || !employeeName) {
            return;
          }
          showRawTimes(employeeId, employeeName);
        }
      });

      // Delete user functionality
      document.addEventListener('click', function(e) {
        if (e.target.classList.contains('delete-user-btn')) {
          const userId = e.target.getAttribute('data-user-id');
          const username = e.target.getAttribute('data-username');
          if (confirm(`Are you sure you want to delete the user "${username}"? This action cannot be undone.`)) {
            fetch('dashboard.php', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
              },
              body: `action=delete_user&user_id=${userId}`
            })
            .then(response => response.json())
            .then(data => {
              if (data.success) {
                alert(data.message);
                location.reload(); // Reload the page to update the user list
              } else {
                alert('Error: ' + data.error);
              }
            })
            .catch(error => {
              alert('An error occurred while deleting the user.');
              console.error('Error:', error);
            });
          }
        }
      });

      // Time-off form submission
      document.getElementById('timeOffForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(this);
        formData.append('action', 'submit_time_off');

        fetch('dashboard.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          if (data.success) {
            alert('Time-off request submitted successfully!');
            this.reset(); // Clear the form
            location.reload(); // Reload to update leave balances
          } else {
            alert('Error: ' + (data.error || 'Failed to submit request'));
          }
        })
        .catch(error => {
          alert('An error occurred while submitting the request.');
          console.error('Error:', error);
        });
      });

      // Approve/Reject time-off requests
      document.addEventListener('click', function(e) {
        if (e.target.classList.contains('approve-btn') || e.target.classList.contains('reject-btn')) {
          const requestId = e.target.getAttribute('data-request-id');
          const action = e.target.classList.contains('approve-btn') ? 'approve_request' : 'reject_request';
          const actionText = action === 'approve_request' ? 'approve' : 'reject';

          let reason = null;
          if (action === 'reject_request') {
            reason = prompt('Please provide a reason for rejection (optional):');
            if (reason === null) return; // User cancelled
          }

          if (confirm(`Are you sure you want to ${actionText} this time-off request?`)) {
            fetch('dashboard.php', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
              },
              body: `action=${action}&request_id=${requestId}${reason ? '&reason=' + encodeURIComponent(reason) : ''}`
            })
            .then(response => response.json())
            .then(data => {
              if (data.success) {
                alert(`Request ${actionText}d successfully!`);
                location.reload(); // Reload to update the list
              } else {
                alert('Error: ' + (data.message || `Failed to ${actionText} request`));
              }
            })
            .catch(error => {
              alert(`An error occurred while ${actionText}ing the request.`);
              console.error('Error:', error);
            });
          }
        }
      });

      // Load summaries on page load
      const urlParams = new URLSearchParams(window.location.search);
      const year = urlParams.get('year') || <?php echo $currentYear; ?>;
      const month = urlParams.get('month') || <?php echo $currentMonth; ?>;
      loadSummaries(year, month);

      // Department management functionality
      loadDepartments();

      // Add department
      document.getElementById('addDepartmentBtn').addEventListener('click', function() {
        const name = prompt('Enter department name:');
        if (name && name.trim()) {
          fetch('dashboard.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `action=add_department&name=${encodeURIComponent(name.trim())}`
          })
          .then(response => response.json())
          .then(data => {
            if (data.success) {
              alert(data.message);
              loadDepartments();
            } else {
              alert('Error: ' + data.error);
            }
          })
          .catch(error => {
            alert('An error occurred while adding the department.');
            console.error('Error:', error);
          });
        }
      });

      // Edit and delete department event delegation
      document.addEventListener('click', function(e) {
        if (e.target.classList.contains('edit-dept-btn')) {
          const id = e.target.getAttribute('data-id');
          const currentName = e.target.getAttribute('data-name');
          const newName = prompt('Edit department name:', currentName);
          if (newName && newName.trim() && newName.trim() !== currentName) {
            fetch('dashboard.php', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
              },
              body: `action=update_department&id=${id}&name=${encodeURIComponent(newName.trim())}`
            })
            .then(response => response.json())
            .then(data => {
              if (data.success) {
                alert(data.message);
                loadDepartments();
              } else {
                alert('Error: ' + data.error);
              }
            })
            .catch(error => {
              alert('An error occurred while updating the department.');
              console.error('Error:', error);
            });
          }
        } else if (e.target.classList.contains('delete-dept-btn')) {
          const id = e.target.getAttribute('data-id');
          const name = e.target.getAttribute('data-name');
          if (confirm(`Are you sure you want to delete the department "${name}"? This action cannot be undone.`)) {
            fetch('dashboard.php', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
              },
              body: `action=delete_department&id=${id}`
            })
            .then(response => response.json())
            .then(data => {
              if (data.success) {
                alert(data.message);
                loadDepartments();
              } else {
                alert('Error: ' + data.error);
              }
            })
            .catch(error => {
              alert('An error occurred while deleting the department.');
              console.error('Error:', error);
            });
          }
        }
      });
    });

    function showRawTimes(employeeId, employeeName) {
      console.log('showRawTimes called with:', employeeId, employeeName);
      const modal = document.getElementById('rawTimesModal');
      const title = document.getElementById('rawTimesTitle');
      const body = document.getElementById('rawTimesBody');
      const closeBtn = document.getElementById('rawTimesClose');

      console.log('Modal element:', modal);
      if (!modal) {
        console.error('Modal not found!');
        return;
      }

      const monthInput = document.getElementById('month');
      const monthValue = monthInput.value;
      const [year, month] = monthValue.split('-').map(Number);

      title.innerHTML = `<strong>Raw Times for ${employeeName} - ${monthValue}</strong>`;
      body.innerHTML = '<p>Loading...</p>';
      modal.style.display = 'flex';
      console.log('Modal display set to flex');

      // Set up download PDF button
      const downloadBtn = document.getElementById('downloadPdfBtn');
      downloadBtn.onclick = function() {
        const url = `generate_pdf.php?type=raw_times&employee_id=${employeeId}&year=${year}&month=${month}`;
        window.open(url, '_blank');
      };

      // Fetch raw times data
      fetch('dashboard.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_raw_times&employee_id=${employeeId}&year=${year}&month=${month}`
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          const year = data.year;
          const month = data.month;
          const daysInMonth = new Date(year, month, 0).getDate();

          let html = '<table style="width:100%; border-collapse:collapse;">';
          html += '<thead><tr><th style="border:1px solid #ddd; padding:8px;">Date</th><th style="border:1px solid #ddd; padding:8px;">Check In</th><th style="border:1px solid #ddd; padding:8px;">Check Out</th><th style="border:1px solid #ddd; padding:8px;">Break Start</th><th style="border:1px solid #ddd; padding:8px;">Break End</th><th style="border:1px solid #ddd; padding:8px;">Break Duration</th><th style="border:1px solid #ddd; padding:8px;">Productive Hours</th><th style="border:1px solid #ddd; padding:8px;">Unproductive Hours</th><th style="border:1px solid #ddd; padding:8px;">Remark</th><th style="border:1px solid #ddd; padding:8px;">Break Over</th></tr></thead><tbody>';

          for (let day = 1; day <= daysInMonth; day++) {
            const date = `${year}-${String(month).padStart(2,'0')}-${String(day).padStart(2,'0')}`;
            const dayOfWeek = new Date(date).getDay();
            if (dayOfWeek === 0) continue; // Skip Sundays (off-days)

            const record = data.attendance[date] || {};
            const checkIn = record.check_in || '-';
            const checkOut = record.check_out || '-';
            const breakStart = record.break_start || '-';
            const breakEnd = record.break_end || '-';
            // Convert decimal hours (string/number) to human readable like "1hr 2mins"
            function jsFormatHoursToHuman(val) {
              if (val === null || val === undefined || val === '') return '-';
              const num = parseFloat(val);
              if (isNaN(num) || num <= 0) return '0min';
              const totalMinutes = Math.round(num * 60);
              const hrs = Math.floor(totalMinutes / 60);
              const mins = totalMinutes % 60;
              const hrsPart = hrs > 0 ? `${hrs}hr${hrs > 1 ? 's' : ''}` : '';
              const minsPart = mins > 0 ? `${mins}min${mins > 1 ? 's' : ''}` : '';
              if (hrsPart && minsPart) return `${hrsPart} ${minsPart}`;
              if (hrsPart) return hrsPart;
              return minsPart || '0min';
            }

            const breakDuration = record.break_duration ? jsFormatHoursToHuman(record.break_duration) : '-';
            const productiveHours = record.productive_hours ? jsFormatHoursToHuman(record.productive_hours) : '-';
            const unproductiveHours = record.unproductive_hours ? jsFormatHoursToHuman(record.unproductive_hours) : '-';
            const remark = record.remark || (checkIn === '-' ? 'Absent' : '-');
            const breakOverButton = (checkIn !== '-') ? `<button class="break-over-btn" data-date="${date}" data-employee-id="${employeeId}">Break Over</button>` : '-';
            html += `<tr><td style="border:1px solid #ddd; padding:8px;">${date}</td><td style="border:1px solid #ddd; padding:8px;">${checkIn}</td><td style="border:1px solid #ddd; padding:8px;">${checkOut}</td><td style="border:1px solid #ddd; padding:8px;">${breakStart}</td><td style="border:1px solid #ddd; padding:8px;">${breakEnd}</td><td style="border:1px solid #ddd; padding:8px;">${breakDuration}</td><td style="border:1px solid #ddd; padding:8px;">${productiveHours}</td><td style="border:1px solid #ddd; padding:8px;">${unproductiveHours}</td><td style="border:1px solid #ddd; padding:8px;">${remark}</td><td style="border:1px solid #ddd; padding:8px;">${breakOverButton}</td></tr>`;
          }

          html += '</tbody></table>';
          body.innerHTML = html;

          // Add event listeners for Break Over buttons
          document.querySelectorAll('.break-over-btn').forEach(btn => {
            btn.addEventListener('click', function() {
              const date = this.getAttribute('data-date');
              const employeeId = this.getAttribute('data-employee-id');
              if (confirm('Are you sure you want to end the break for this date?')) {
                fetch('dashboard.php', {
                  method: 'POST',
                  headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                  },
                  body: `action=break_over&employee_id=${employeeId}&date=${date}`
                })
                .then(response => response.json())
                .then(data => {
                  if (data.success) {
                    alert(data.message);
                    // Refresh the raw times modal
                    showRawTimes(employeeId, employeeName);
                  } else {
                    alert('Error: ' + data.message);
                  }
                })
                .catch(error => {
                  alert('An error occurred while ending the break.');
                  console.error('Error:', error);
                });
              }
            });
          });
        } else {
          body.innerHTML = '<p>Error loading data.</p>';
        }
      })
      .catch(error => {
        body.innerHTML = '<p>Error loading data.</p>';
        console.error('Error:', error);
      });

      closeBtn.onclick = () => {
        modal.style.display = 'none';
      };

      modal.onclick = (e) => {
        if (e.target === modal) {
          modal.style.display = 'none';
        }
      };
    }

    function loadSummaries(year, month) {
      fetch('dashboard.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_summaries&year=${year}&month=${month}`
      })
      .then(response => response.json())
      .then(data => {
        renderSummaries(data.summaryData, data.overall, year, month);
      })
      .catch(error => {
        console.error('Error loading summaries:', error);
      });
    }

    function renderSummaries(summaryData, overall, year, month) {
      const grid = document.getElementById('summary-grid');
      const overallDiv = document.getElementById('overall-summary');
      grid.innerHTML = '';
      overallDiv.innerHTML = '';

      // Render department cards
      for (const [deptName, data] of Object.entries(summaryData)) {
        const card = document.createElement('div');
        card.className = 'department-card';
        card.innerHTML = `
          <div class="department-name">${deptName}</div>
          <div class="metric">
            <span class="metric-label">Total Possible Days:</span>
            <span class="metric-value">${data.totalPossible}</span>
          </div>
          <div class="metric">
            <span class="metric-label">Days Present:</span>
            <span class="metric-value">${data.totalPresent}</span>
          </div>
          <div class="metric">
            <span class="metric-label">Days Absent:</span>
            <span class="metric-value">${data.totalAbsences}</span>
          </div>
          <div class="absenteeism-bar">
            <div class="bar-container">
              <div class="bar-fill" style="width: ${data.percentAbsent}%"></div>
              <div class="bar-text">${data.percentAbsent.toFixed(1)}%</div>
            </div>
          </div>
          <div class="absentees-list"></div>
        `;



        grid.appendChild(card);
      }

      // Render overall summary
      overallDiv.innerHTML = `
        <div class="overall-title">${overall.title} - Company-Wide Summary</div>
        <div class="metric">
          <span class="metric-label">Total Possible Days:</span>
          <span class="metric-value">${overall.totalPossible}</span>
        </div>
        <div class="metric">
          <span class="metric-label">Total Days Present:</span>
          <span class="metric-value">${overall.totalPresent}</span>
        </div>
        <div class="metric">
          <span class="metric-label">Total Days Absent:</span>
          <span class="metric-value">${overall.totalAbsences}</span>
        </div>
        <div class="metric">
          <span class="metric-label">Overall Absenteeism Rate:</span>
          <span class="metric-value">${overall.overallPercent.toFixed(1)}%</span>
        </div>
        <div class="metric">
          <span class="metric-label">Avg Productive Hours:</span>
          <span class="metric-value">${overall.companyAvgProductive.toFixed(1)}h</span>
        </div>
        <a href="generate_pdf.php?year=${year}&month=${month}" class="pdf-link">Download Company PDF</a>
      `;
    }

    function loadDepartments(page = 1, search = '') {
      fetch('dashboard.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_departments&page=${page}&search=${encodeURIComponent(search)}`
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          const tbody = document.getElementById('departmentsTableBody');
          const pagination = document.getElementById('departmentsPagination');
          tbody.innerHTML = '';
          pagination.innerHTML = '';

          data.departments.forEach(dept => {
            const row = document.createElement('tr');
            row.innerHTML = `
              <td>${dept.name}</td>
              <td>${dept.employee_count}</td>
              <td>
                <button class="edit-dept-btn" data-id="${dept.id}" data-name="${dept.name}">Edit</button>
                <button class="delete-dept-btn" data-id="${dept.id}" data-name="${dept.name}">Delete</button>
              </td>
            `;
            tbody.appendChild(row);
          });

          // Pagination
          if (data.totalPages > 1) {
            let paginationHtml = '';
            for (let i = 1; i <= data.totalPages; i++) {
              paginationHtml += `<a href="#" class="pagination-link" data-page="${i}" data-type="departments">${i}</a> `;
            }
            pagination.innerHTML = paginationHtml;
          }
        } else {
          alert('Error loading departments.');
        }
      })
      .catch(error => {
        alert('An error occurred while loading departments.');
        console.error('Error:', error);
      });
    }

    function loadUsers(page = 1, search = '') {
      fetch('dashboard.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_users&page=${page}&search=${encodeURIComponent(search)}`
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          const tbody = document.getElementById('usersTableBody');
          const pagination = document.getElementById('usersPagination');
          tbody.innerHTML = '';
          pagination.innerHTML = '';
          data.users.forEach(user => {
            const row = document.createElement('tr');
            row.innerHTML = `
              <td>${user.username}</td>
              <td>${user.full_name}</td>
              <td>${user.role}</td>
              <td>${user.department_name || 'N/A'}</td>
              <td>${new Date(user.created_at).toLocaleDateString()}</td>
              <td><button class="delete-user-btn" data-user-id="${user.id}" data-username="${user.username}">Delete</button></td>
            `;
            tbody.appendChild(row);
          });
          // Pagination
          if (data.totalPages > 1) {
            let paginationHtml = '';
            for (let i = 1; i <= data.totalPages; i++) {
              paginationHtml += `<a href="#" class="pagination-link" data-page="${i}" data-type="users">${i}</a> `;
            }
            pagination.innerHTML = paginationHtml;
          }
        } else {
          alert('Error loading users.');
        }
      })
      .catch(error => {
        alert('An error occurred while loading users.');
        console.error('Error:', error);
      });
    }

    function loadEmployees(page = 1, search = '') {
      const urlParams = new URLSearchParams(window.location.search);
      const year = urlParams.get('year') || <?php echo $currentYear; ?>;
      const month = urlParams.get('month') || <?php echo $currentMonth; ?>;
      fetch('dashboard.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=get_employees&page=${page}&search=${encodeURIComponent(search)}&year=${year}&month=${month}`
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          const tbody = document.getElementById('employeesTableBody');
          const pagination = document.getElementById('employeesPagination');
          tbody.innerHTML = '';
          pagination.innerHTML = '';
          data.employees.forEach(employee => {
            const row = document.createElement('tr');
            row.innerHTML = `
              <td>${employee.name}</td>
              <td>${employee.department_name}</td>
              <td>${employee.daysAttended}</td>
              <td>${employee.totalProductive}</td>
              <td>${employee.totalUnproductive}</td>
              <td>${employee.attendanceRate}%</td>
              <td>${employee.remarks}</td>
              <td><a href="#" class="raw-times-link" data-employee-id="${employee.id}" data-employee-name="${employee.name}">View</a></td>
            `;
            tbody.appendChild(row);
          });
          // Pagination
          if (data.totalPages > 1) {
            let paginationHtml = '';
            for (let i = 1; i <= data.totalPages; i++) {
              paginationHtml += `<a href="#" class="pagination-link" data-page="${i}" data-type="employees">${i}</a> `;
            }
            pagination.innerHTML = paginationHtml;
          }
        } else {
          alert('Error loading employees.');
        }
      })
      .catch(error => {
        alert('An error occurred while loading employees.');
        console.error('Error:', error);
      });
    }
  </script>
</body>
</html>
