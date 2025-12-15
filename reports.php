    <?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get date range from GET parameters or set defaults
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$department_id = $_GET['department_id'] ?? null;

// Get selected date for daily reports (absentees, permissions)
$selected_date = $_GET['selected_date'] ?? null;

// Validate selected date is not in the future
if ($selected_date && strtotime($selected_date) > strtotime(date('Y-m-d'))) {
    $selected_date = null;
}

// Build the WHERE clause for filtering
$where_conditions = ["a.date BETWEEN ? AND ?"];
$params = [$start_date, $end_date];

if ($department_id) {
    $where_conditions[] = "e.department_id = ?";
    $params[] = $department_id;
}

$where_clause = implode(" AND ", $where_conditions);

// Get attendance summary
$summary_stmt = $pdo->prepare("
    SELECT
        COUNT(DISTINCT CASE WHEN a.present = 1 THEN a.employee_id END) as total_present,
        COUNT(DISTINCT a.employee_id) as total_employees,
        SUM(a.productive_hours) as total_productive_hours,
        SUM(a.unproductive_hours) as total_unproductive_hours,
        AVG(a.late_minutes) as avg_late_minutes
    FROM attendance a
    JOIN employees e ON a.employee_id = e.id
    WHERE $where_clause
");
$summary_stmt->execute($params);
$summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);

// Get attendance by department (always show all departments for the selected date range)
$dept_where = ["a.date BETWEEN ? AND ?"];
$dept_params = [$start_date, $end_date];
$dept_stmt = $pdo->prepare("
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
    WHERE " . implode(" AND ", $dept_where) . "
    GROUP BY d.id, d.name
    ORDER BY attendance_rate DESC
");
$dept_stmt->execute($dept_params);
$dept_data = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get top performers (most productive hours)
$top_performers_stmt = $pdo->prepare("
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
    WHERE $where_clause
    GROUP BY e.id, e.name, d.name
    ORDER BY total_productive DESC
    LIMIT 10
");
$top_performers_stmt->execute($params);
$top_performers = $top_performers_stmt->fetchAll(PDO::FETCH_ASSOC);



// Initialize arrays for department-specific reports
$weekly_absentees = [];
$monthly_absentees = [];

if ($department_id) {
    // Get weekly absentees by shift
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
    $weekly_stmt->execute([$department_id, $start_date, $end_date]);
    $weekly_absentees = $weekly_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get monthly absentees summary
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
    $monthly_stmt->execute([$department_id, $start_date, $end_date]);
    $monthly_absentees = $monthly_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get departments for filter dropdown
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Calculate attendance rate
$attendance_rate = $summary['total_employees'] > 0 ?
    round(($summary['total_present'] / $summary['total_employees']) * 100, 1) : 0;

// Function to get late employees by date
function getLateEmployeesByDate($date) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT
            d.id as department_id,
            d.name as department_name,
            e.id as employee_id,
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
    $stmt->execute([$date]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $late_by_dept = [];
    foreach ($results as $row) {
        $dept_id = $row['department_id'];
        if (!isset($late_by_dept[$dept_id])) {
            $late_by_dept[$dept_id] = [];
        }
        $late_by_dept[$dept_id][] = $row;
    }
    return $late_by_dept;
}

// Get late employees for the selected daily reports date
$late_date = $selected_date;
$late_employees = [];
$late_employees_by_dept = [];
if ($late_date) {
    $late_employees = getLateEmployeesByDate($late_date);
    if ($department_id) {
        // Filter by selected department if specified
        if (isset($late_employees[$department_id])) {
            $late_employees = [$department_id => $late_employees[$department_id]];
        } else {
            $late_employees = [];
        }
    }

    // Group late employees by department for card display
    foreach ($late_employees as $dept_id => $employees) {
        $total_late_minutes = array_sum(array_column($employees, 'late_minutes'));
        $late_employees_by_dept[$dept_id] = [
            'department_name' => $employees[0]['department_name'],
            'employee_count' => count($employees),
            'total_late_minutes' => $total_late_minutes,
            'employees' => $employees
        ];
    }
}

// Function to get break over late employees by date
function getBreakOverLateEmployeesByDate($date) {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT
            d.id as department_id,
            d.name as department_name,
            e.id as employee_id,
            e.name as employee_name,
            TIMESTAMPDIFF(MINUTE, a.break_start, a.break_end) as break_duration_minutes,
            a.break_end as break_end_time,
            s.start_time as shift_start
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        JOIN departments d ON e.department_id = d.id
        LEFT JOIN department_shifts ds ON e.department_id = ds.department_id AND WEEK(a.date, 1) = ds.week_number
        LEFT JOIN shifts s ON ds.shift_id = s.id
        WHERE a.date = ? AND TIMESTAMPDIFF(MINUTE, a.break_start, a.break_end) > 60
        ORDER BY d.name, e.name
    ");
    $stmt->execute([$date]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $break_over_late_by_dept = [];
    foreach ($results as $row) {
        $dept_id = $row['department_id'];
        if (!isset($break_over_late_by_dept[$dept_id])) {
            $break_over_late_by_dept[$dept_id] = [];
        }
        $break_over_late_by_dept[$dept_id][] = $row;
    }
    return $break_over_late_by_dept;
}

// Get break over late employees for the selected daily reports date
$break_over_late_date = $selected_date;
$break_over_late_employees = [];
$break_over_late_employees_by_dept = [];
if ($break_over_late_date) {
    $break_over_late_employees = getBreakOverLateEmployeesByDate($break_over_late_date);
    if ($department_id) {
        // Filter by selected department if specified
        if (isset($break_over_late_employees[$department_id])) {
            $break_over_late_employees = [$department_id => $break_over_late_employees[$department_id]];
        } else {
            $break_over_late_employees = [];
        }
    }

    // Group break over late employees by department for card display
    foreach ($break_over_late_employees as $dept_id => $employees) {
        $total_break_duration_minutes = array_sum(array_column($employees, 'break_duration_minutes'));
        $break_over_late_employees_by_dept[$dept_id] = [
            'department_name' => $employees[0]['department_name'],
            'employee_count' => count($employees),
            'total_break_duration_minutes' => $total_break_duration_minutes,
            'employees' => $employees
        ];
    }
}

// Define late year and month for JavaScript
$late_year = $late_date ? date('Y', strtotime($late_date)) : date('Y');
$late_month = $late_date ? date('n', strtotime($late_date)) : date('n');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Attendance Tracker</title>
    <link rel="stylesheet" href="assets/attan.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="container">
        <header>
            <h1>Attendance Reports</h1>
            <nav>
                <a href="dashboard.php">Dashboard</a>
                <a href="shift_management.php">Shift Management</a>
                <a href="reports.php">Reports</a>
                <a href="absence_report.php">Absence Report</a>
                <a href="logout.php">Logout</a>
            </nav>
        </header>

        <div class="reports">
            <!-- Filters -->
            <div class="section">
                <h2>Report Filters</h2>
                <form method="GET" class="filter-form">
                    <div class="form-group">
                        <label>Start Date:</label>
                        <input type="date" name="start_date" value="<?php echo $start_date; ?>" required>
                    </div>
                    <div class="form-group">
                        <label>End Date:</label>
                        <input type="date" name="end_date" value="<?php echo $end_date; ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Department:</label>
                        <select name="department_id">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" <?php echo ($department_id == $dept['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Daily Reports Date:</label>
                        <input type="date" name="selected_date" value="<?php echo $selected_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <button type="submit" class="btn">Generate Report</button>
                    <?php if ($department_id): ?>
                        <a href="generate_pdf.php?type=department&department_id=<?php echo $department_id; ?>&year=<?php echo $start_date ? date('Y', strtotime($start_date)) : date('Y'); ?>&month=<?php echo $start_date ? date('n', strtotime($start_date)) : date('n'); ?>" class="btn" target="_blank">Export Department PDF</a>
                    <?php else: ?>
                        <a href="generate_pdf.php?start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn" target="_blank">Export General PDF</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Summary Cards -->
            <div class="section">
                <h2>Summary Overview</h2>
                <div class="summary-cards">
                    <div class="card">
                        <h3>Attendance Rate</h3>
                        <p class="metric"><?php echo $attendance_rate; ?>%</p>
                        <p class="subtext"><?php echo $summary['total_present']; ?>/<?php echo $summary['total_employees']; ?> employees</p>
                    </div>
                    <div class="card">
                        <h3>Total Productive Hours</h3>
                        <p class="metric"><?php echo number_format($summary['total_productive_hours'] ?? 0, 1); ?> hrs</p>
                    </div>

                    <div class="card">
                        <h3>Average Late Minutes</h3>
                        <p class="metric"><?php echo number_format($summary['avg_late_minutes'] ?? 0, 1); ?> min</p>
                    </div>
                </div>
            </div>

            <!-- Department Performance -->
            <div class="section">
                <h2>Department Performance</h2>
                <div class="search-container" style="margin-bottom: 15px;">
                    <input type="text" id="deptPerfSearch" placeholder="Search by department name..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <canvas id="departmentChart" width="400" height="200"></canvas>
                <table class="report-table" id="departmentPerformanceTable">
                    <thead >
                        <tr>
                            <th>Department</th>
                            <th>Present/Total</th>
                            <th>Attendance Rate</th>
                            <th>Productive Hours</th>
                            <th>Overtime Hours</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dept_data as $dept): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($dept['department']); ?></td>
                                <td><?php echo $dept['present_count']; ?>/<?php echo $dept['total_count']; ?></td>
                                <td><?php echo $dept['attendance_rate']; ?>%</td>
                                <td><?php echo number_format($dept['productive_hours'], 1); ?> hrs</td>
                                <td><?php echo number_format($dept['overtime_hours'], 1); ?> hrs</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Top Performers -->
            <div class="section">
                <h2>Top Performers</h2>
                <div class="search-container" style="margin-bottom: 15px;">
                    <input type="text" id="topPerformersSearch" placeholder="Search by employee name or department..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <table class="report-table" id="topPerformersTable">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th>Productive Hours</th>
                            <th>Overtime Hours</th>
                            <th>Days Present</th>
                            <th>Attendance Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_performers as $performer): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($performer['employee_name']); ?></td>
                                <td><?php echo htmlspecialchars($performer['department']); ?></td>
                                <td><?php echo number_format($performer['total_productive'], 1); ?> hrs</td>
                                <td><?php echo number_format($performer['total_overtime'], 1); ?> hrs</td>
                                <td><?php echo $performer['days_present']; ?>/<?php echo $performer['total_days']; ?></td>
                                <td><?php echo $performer['total_days'] > 0 ? round(($performer['days_present'] / $performer['total_days']) * 100, 1) : 0; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>



            <!-- Daily Absentees -->
            <div class="section">
                <h2>Daily Absentees</h2>
                <?php
                // Get absentees for selected date grouped by department
                $daily_absentees_stmt = $pdo->prepare("
                    SELECT
                        d.id as department_id,
                        d.name as department_name,
                        e.name as employee_name,
                        CASE
                            WHEN a.present = 0 AND LOWER(a.remark) LIKE '%permission%' THEN 'Permission'
                            WHEN a.present = 0 THEN 'Absent'
                            WHEN a.present IS NULL THEN 'Absent'
                            ELSE 'Present'
                        END as status
                    FROM employees e
                    JOIN departments d ON e.department_id = d.id
                    LEFT JOIN attendance a ON e.id = a.employee_id AND a.date = ?
                    WHERE a.present = 0 OR a.present IS NULL
                    ORDER BY d.name, e.name
                ");
                $daily_absentees_stmt->execute([$selected_date]);
                $daily_absentees_raw = $daily_absentees_stmt->fetchAll(PDO::FETCH_ASSOC);

                // Group by department
                $daily_absentees_by_dept = [];
                foreach ($daily_absentees_raw as $row) {
                    $dept_id = $row['department_id'];
                    if (!isset($daily_absentees_by_dept[$dept_id])) {
                        $daily_absentees_by_dept[$dept_id] = [];
                    }
                    $daily_absentees_by_dept[$dept_id][] = $row;
                }
                ?>

                <?php if (empty($daily_absentees_by_dept)): ?>
                    <div style="background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>Great attendance!</strong> No absentees found for <?php echo date('F j, Y', strtotime($selected_date)); ?>.
                    </div>
                <?php else: ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <strong style="color: #dc3545; font-size: 16px;">📋 Click on any department card below to view the list of absentees for <?php echo date('F j, Y', strtotime($selected_date)); ?>:</strong>
                    </div>
                    <?php if ($department_id): ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <a href="generate_pdf.php?type=daily_absentees&department_id=<?php echo $department_id; ?>&date=<?php echo $selected_date; ?>" class="btn" target="_blank">Export Daily Absentees PDF</a>
                    </div>
                    <?php endif; ?>

                    <!-- Department Cards for Absentees -->
                    <div class="department-cards" id="absenteeDepartmentCards">
                        <?php foreach ($daily_absentees_by_dept as $dept_id => $employees): ?>
                            <div class="dept-card absentee-card clickable-card" data-dept="<?php echo htmlspecialchars($dept_id); ?>" data-dept-name="<?php echo htmlspecialchars($employees[0]['department_name']); ?>" title="Click to view absentees list">
                                <div class="dept-card-header">
                                    <h3><?php echo htmlspecialchars($employees[0]['department_name']); ?></h3>
                                    <div class="absent-count"><?php echo count($employees); ?> Absent</div>
                                </div>
                                <div class="dept-card-body">
                                    <p><?php echo count($employees); ?> employee<?php echo count($employees) > 1 ? 's' : ''; ?> absent today</p>
                                    <div class="absent-details">
                                        <?php
                                        $permission_count = count(array_filter($employees, fn($e) => $e['status'] === 'Permission'));
                                        $absent_count = count(array_filter($employees, fn($e) => $e['status'] === 'Absent'));
                                        ?>
                                        <?php if ($absent_count > 0): ?>
                                            <span class="absent-type">Absent: <?php echo $absent_count; ?></span>
                                        <?php endif; ?>
                                        <?php if ($permission_count > 0): ?>
                                            <span class="permission-type">Permission: <?php echo $permission_count; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="click-hint" style="font-size: 12px; color: #dc3545; margin-top: 8px; font-weight: 500;">
                                        👆 Click to view details
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Absentees List Display Area -->
                    <div id="absenteesListDisplay" style="display: none; margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 1px solid #dee2e6;">
                        <h3 id="absenteesListTitle" style="margin-bottom: 15px; color: #dc3545;">Absentees List</h3>
                        <div class="search-container" style="margin-bottom: 15px;">
                            <input type="text" id="absenteesListSearch" placeholder="Search by employee name..." style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
                        </div>
                        <div id="absenteesListContent">
                            <!-- Absentees list will be displayed here -->
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Daily Permissions -->
            <div class="section">
                <h2>Daily Permissions</h2>
                <?php
                // Get permissions for selected date grouped by department
                // More flexible query to catch various permission formats
                $daily_permissions_stmt = $pdo->prepare("
                    SELECT
                        d.id as department_id,
                        d.name as department_name,
                        e.name as employee_name,
                        a.remark as permission_reason,
                        a.present,
                        a.date
                    FROM attendance a
                    JOIN employees e ON a.employee_id = e.id
                    JOIN departments d ON e.department_id = d.id
                    WHERE a.date = ? AND a.present = 0 AND (
                        LOWER(a.remark) LIKE '%permission%' OR
                        LOWER(a.remark) LIKE '%permit%' OR
                        LOWER(a.remark) LIKE '%leave%' OR
                        LOWER(a.remark) LIKE '%absent%'
                    )
                    ORDER BY d.name, e.name
                ");
                $daily_permissions_stmt->execute([$selected_date]);
                $daily_permissions_raw = $daily_permissions_stmt->fetchAll(PDO::FETCH_ASSOC);

                // Debug: Check if we have permission records
                error_log("Daily permissions query for date $selected_date returned " . count($daily_permissions_raw) . " records");

                // Group by department
                $daily_permissions_by_dept = [];
                foreach ($daily_permissions_raw as $row) {
                    $dept_id = $row['department_id'];
                    if (!isset($daily_permissions_by_dept[$dept_id])) {
                        $daily_permissions_by_dept[$dept_id] = [];
                    }
                    $daily_permissions_by_dept[$dept_id][] = $row;
                }

                error_log("Grouped permissions by department: " . count($daily_permissions_by_dept) . " departments");
                ?>

                <?php if (empty($daily_permissions_by_dept)): ?>
                    <div style="background: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>All employees present!</strong> No permissions granted for <?php echo date('F j, Y', strtotime($selected_date)); ?>.
                    </div>
                <?php else: ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <strong style="color: #17a2b8; font-size: 16px;">📋 Click on any department card below to view the list of employees on permission for <?php echo date('F j, Y', strtotime($selected_date)); ?>:</strong>
                    </div>
                    <?php if ($department_id): ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <a href="generate_pdf.php?type=daily_permissions&department_id=<?php echo $department_id; ?>&date=<?php echo $selected_date; ?>" class="btn" target="_blank">Export Daily Permissions PDF</a>
                    </div>
                    <?php endif; ?>

                    <!-- Department Cards for Permissions -->
                    <div class="department-cards" id="permissionDepartmentCards">
                        <?php foreach ($daily_permissions_by_dept as $dept_id => $employees): ?>
                            <div class="dept-card permission-card clickable-card" data-dept="<?php echo htmlspecialchars($dept_id); ?>" data-dept-name="<?php echo htmlspecialchars($employees[0]['department_name']); ?>" title="Click to view permissions list">
                                <div class="dept-card-header">
                                    <h3><?php echo htmlspecialchars($employees[0]['department_name']); ?></h3>
                                    <div class="permission-count"><?php echo count($employees); ?> On Permission</div>
                                </div>
                                <div class="dept-card-body">
                                    <p><?php echo count($employees); ?> employee<?php echo count($employees) > 1 ? 's' : ''; ?> on permission today</p>
                                    <div class="click-hint" style="font-size: 12px; color: #17a2b8; margin-top: 8px; font-weight: 500;">
                                        👆 Click to view details
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Permissions List Display Area -->
                    <div id="permissionsListDisplay" style="display: none; margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 1px solid #dee2e6;">
                        <h3 id="permissionsListTitle" style="margin-bottom: 15px; color: #17a2b8;">Permissions List</h3>
                        <div class="search-container" style="margin-bottom: 15px;">
                            <input type="text" id="permissionsListSearch" placeholder="Search by employee name..." style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
                        </div>
                        <div id="permissionsListContent">
                            <!-- Permissions list will be displayed here -->
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Late Employees by Date -->
            <div class="section">
                <h2>Late Employees Report</h2>
                <?php if (!$late_date): ?>
                    <div style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>Instructions:</strong> Select a date in the "Late Employees Date" field above and click "Generate Report" to view employees who were late on that specific date.
                    </div>
                <?php elseif (empty($late_employees)): ?>
                    <div style="background: #f8f9fa; border: 1px solid #dee2e6; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>No late employees found</strong> for <?php echo date('F j, Y', strtotime($late_date)); ?>. Either no employees were late on this date, or the selected department filter excludes all late employees.
                    </div>
                <?php else: ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <strong style="color: #007bff; font-size: 16px;">📋 Click on any department card below to view the list of late employees for <?php echo date('F j, Y', strtotime($late_date)); ?>:</strong>
                    </div>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <a href="generate_pdf.php?type=late_employees&date=<?php echo $late_date; ?>" class="btn" target="_blank">Export Late Employees PDF</a>
                    </div>

                    <!-- Department Cards for Late Employees -->
                    <div class="department-cards" id="lateDepartmentCards">
                        <?php foreach ($late_employees_by_dept as $dept_id => $dept_data): ?>
                            <div class="dept-card late-card clickable-card" data-dept="<?php echo htmlspecialchars($dept_id); ?>" data-dept-name="<?php echo htmlspecialchars($dept_data['department_name']); ?>" title="Click to view late employees list">
                                <div class="dept-card-header">
                                    <h3><?php echo htmlspecialchars($dept_data['department_name']); ?></h3>
                                    <div class="late-count"><?php echo $dept_data['employee_count']; ?> Late</div>
                                </div>
                                <div class="dept-card-body">
                                    <p><?php echo $dept_data['employee_count']; ?> employee<?php echo $dept_data['employee_count'] > 1 ? 's' : ''; ?> late today</p>
                                    <div class="total-late-minutes">Total late minutes: <?php echo $dept_data['total_late_minutes']; ?> min</div>
                                    <div class="click-hint" style="font-size: 12px; color: #007bff; margin-top: 8px; font-weight: 500;">
                                        👆 Click to view details
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Late Employees List Display Area -->
                    <div id="lateEmployeesListDisplay" style="display: none; margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 1px solid #dee2e6;">
                        <h3 id="lateEmployeesListTitle" style="margin-bottom: 15px; color: #007bff;">Late Employees List</h3>
                        <div class="search-container" style="margin-bottom: 15px;">
                            <input type="text" id="lateEmployeesListSearch" placeholder="Search by employee name..." style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
                        </div>
                        <div id="lateEmployeesListContent">
                            <!-- Late employees list will be displayed here -->
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Break Over Late Employees by Date -->
            <div class="section">
                <h2>Break Over Late Employees Report</h2>
                <?php if (!$break_over_late_date): ?>
                    <div style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>Instructions:</strong> Select a date in the "Daily Reports Date" field above and click "Generate Report" to view employees who were late for break over on that specific date.
                    </div>
                <?php elseif (empty($break_over_late_employees)): ?>
                    <div style="background: #f8f9fa; border: 1px solid #dee2e6; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        <strong>No break over late employees found</strong> for <?php echo date('F j, Y', strtotime($break_over_late_date)); ?>. Either no employees were late for break over on this date, or the selected department filter excludes all late employees.
                    </div>
                <?php else: ?>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <strong style="color: #28a745; font-size: 16px;">📋 Click on any department card below to view the list of break over late employees for <?php echo date('F j, Y', strtotime($break_over_late_date)); ?>:</strong>
                    </div>
                    <div style="margin-bottom: 20px; text-align: center;">
                        <a href="generate_pdf.php?type=break_over_late_employees&date=<?php echo $break_over_late_date; ?>" class="btn" target="_blank">Export Break Over Late Employees PDF</a>
                    </div>

                    <!-- Department Cards for Break Over Late Employees -->
                    <div class="department-cards" id="breakOverLateDepartmentCards">
                        <?php foreach ($break_over_late_employees_by_dept as $dept_id => $dept_data): ?>
                            <div class="dept-card break-over-late-card clickable-card" data-dept="<?php echo htmlspecialchars($dept_id); ?>" data-dept-name="<?php echo htmlspecialchars($dept_data['department_name']); ?>" title="Click to view break over late employees list">
                                <div class="dept-card-header">
                                    <h3><?php echo htmlspecialchars($dept_data['department_name']); ?></h3>
                                    <div class="break-over-late-count"><?php echo $dept_data['employee_count']; ?> Break Over Late</div>
                                </div>
                                <div class="dept-card-body">
                                    <p><?php echo $dept_data['employee_count']; ?> employee<?php echo $dept_data['employee_count'] > 1 ? 's' : ''; ?> late for break over today</p>
                                    <div class="total-break-late-minutes">Total break late minutes: <?php echo $dept_data['total_break_duration_minutes']; ?> min</div>
                                    <div class="click-hint" style="font-size: 12px; color: #28a745; margin-top: 8px; font-weight: 500;">
                                        👆 Click to view details
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Break Over Late Employees List Display Area -->
                    <div id="breakOverLateEmployeesListDisplay" style="display: none; margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 1px solid #dee2e6;">
                        <h3 id="breakOverLateEmployeesListTitle" style="margin-bottom: 15px; color: #28a745;">Break Over Late Employees List</h3>
                        <div class="search-container" style="margin-bottom: 15px;">
                            <input type="text" id="breakOverLateEmployeesListSearch" placeholder="Search by employee name..." style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px;">
                        </div>
                        <div id="breakOverLateEmployeesListContent">
                            <!-- Break over late employees list will be displayed here -->
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($department_id): ?>
            <!-- Weekly Absentees -->
            <div class="section">
                <h2>Weekly Absentees by Shift</h2>
                <div style="margin-bottom: 15px;">
                    <a href="generate_pdf.php?type=weekly_absentees&department_id=<?php echo $department_id; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn" target="_blank">Export Weekly Absentees PDF</a>
                </div>
                <div class="search-container" style="margin-bottom: 15px;">
                    <input type="text" id="weeklyAbsenteesSearch" placeholder="Search by employee name or shift..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <table class="report-table" id="weeklyAbsenteesTable">
                    <thead>
                        <tr>
                            <th>Week</th>
                            <th>Shift</th>
                            <th>Employee</th>
                            <th>Absent Days</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($weekly_absentees as $row): ?>
                            <tr>
                                <td><?php echo $row['week_number']; ?></td>
                                <td><?php echo htmlspecialchars($row['shift_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['employee_name']); ?></td>
                                <td><?php echo $row['absent_days']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Monthly Absentees Summary -->
            <div class="section">
                <h2>Monthly Absentees Summary</h2>
                <div style="margin-bottom: 15px;">
                    <a href="generate_pdf.php?type=monthly_absentees&department_id=<?php echo $department_id; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" class="btn" target="_blank">Export Monthly Absentees PDF</a>
                </div>
                <div class="search-container" style="margin-bottom: 15px;">
                    <input type="text" id="monthlyAbsenteesSearch" placeholder="Search by employee name..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <table class="report-table" id="monthlyAbsenteesTable">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Absent Days</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly_absentees as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['employee_name']); ?></td>
                                <td><?php echo $row['absent_days']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Department Performance Chart
        const deptCtx = document.getElementById('departmentChart').getContext('2d');
        const departmentChart = new Chart(deptCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($dept_data, 'department')); ?>,
                datasets: [{
                    label: 'Attendance Rate (%)',
                    data: <?php echo json_encode(array_column($dept_data, 'attendance_rate')); ?>,
                    backgroundColor: 'rgba(54, 162, 235, 0.5)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100
                    }
                }
            }
        });

        // Search functionality for tables
        document.getElementById('deptPerfSearch').addEventListener('input', function() {
            const filter = this.value.toLowerCase();
            const rows = document.querySelectorAll('#departmentPerformanceTable tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });

        document.getElementById('topPerformersSearch').addEventListener('input', function() {
            const filter = this.value.toLowerCase();
            const rows = document.querySelectorAll('#topPerformersTable tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(filter) ? '' : 'none';
            });
        });



        // Search functionality for new tables
        const weeklySearch = document.getElementById('weeklyAbsenteesSearch');
        if (weeklySearch) {
            weeklySearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#weeklyAbsenteesTable tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }

        const monthlySearch = document.getElementById('monthlyAbsenteesSearch');
        if (monthlySearch) {
            monthlySearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#monthlyAbsenteesTable tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }





        // Absentees list display functionality
        const absenteeCards = document.querySelectorAll('.absentee-card');
        const absenteesListDisplay = document.getElementById('absenteesListDisplay');
        const absenteesListTitle = document.getElementById('absenteesListTitle');
        const absenteesListContent = document.getElementById('absenteesListContent');
        let currentOpenAbsenteeDept = null; // Track which department's list is currently open

        absenteeCards.forEach(card => {
            card.addEventListener('click', function() {
                const deptName = this.getAttribute('data-dept');
                const deptDisplayName = this.getAttribute('data-dept-name') || deptName;

                // If the same department card is clicked and list is open, close it (toggle off)
                if (currentOpenAbsenteeDept === deptName && absenteesListDisplay.style.display === 'block') {
                    absenteesListDisplay.style.display = 'none';
                    currentOpenAbsenteeDept = null;
                    return;
                }

                // Show list for this department
                absenteesListTitle.textContent = `Absentees - ${deptDisplayName} Department`;
                currentOpenAbsenteeDept = deptName;

                // Get employee data from PHP array
                const employees = <?php echo json_encode($daily_absentees_by_dept); ?>[deptName] || [];

                let html = '<table class="report-table"><thead><tr><th>Employee Name</th><th>Status</th></tr></thead><tbody>';

                employees.forEach(employee => {
                    html += `<tr>
                        <td>${employee.employee_name}</td>
                        <td>${employee.status}</td>
                    </tr>`;
                });

                html += '</tbody></table>';
                absenteesListContent.innerHTML = html;
                absenteesListDisplay.style.display = 'block';
            });
        });

        // Absentees list search functionality
        const absenteesListSearch = document.getElementById('absenteesListSearch');
        if (absenteesListSearch) {
            absenteesListSearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#absenteesListContent .report-table tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }

        // Permissions list display functionality
        const permissionCards = document.querySelectorAll('.permission-card');
        const permissionsListDisplay = document.getElementById('permissionsListDisplay');
        const permissionsListTitle = document.getElementById('permissionsListTitle');
        const permissionsListContent = document.getElementById('permissionsListContent');
        let currentOpenPermissionDept = null; // Track which department's list is currently open

        permissionCards.forEach(card => {
            card.addEventListener('click', function() {
                const deptName = this.getAttribute('data-dept');

                // If the same department card is clicked and list is open, close it (toggle off)
                if (currentOpenPermissionDept === deptName && permissionsListDisplay.style.display === 'block') {
                    permissionsListDisplay.style.display = 'none';
                    currentOpenPermissionDept = null;
                    return;
                }

                // Show list for this department
                permissionsListTitle.textContent = `Permissions - ${deptName} Department`;
                currentOpenPermissionDept = deptName;

                // Get employee data from PHP array
                const employees = <?php echo json_encode($daily_permissions_by_dept); ?>[deptName] || [];

                let html = '<table class="report-table"><thead><tr><th>Employee Name</th><th>Permission Reason</th></tr></thead><tbody>';

                employees.forEach(employee => {
                    html += `<tr>
                        <td>${employee.employee_name}</td>
                        <td>${employee.permission_reason || 'N/A'}</td>
                    </tr>`;
                });

                html += '</tbody></table>';
                permissionsListContent.innerHTML = html;
                permissionsListDisplay.style.display = 'block';
            });
        });

        // Permissions list search functionality
        const permissionsListSearch = document.getElementById('permissionsListSearch');
        if (permissionsListSearch) {
            permissionsListSearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#permissionsListContent .report-table tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }

        // Late employees list display functionality
        const lateCards = document.querySelectorAll('.late-card');
        const lateEmployeesListDisplay = document.getElementById('lateEmployeesListDisplay');
        const lateEmployeesListTitle = document.getElementById('lateEmployeesListTitle');
        const lateEmployeesListContent = document.getElementById('lateEmployeesListContent');
        let currentOpenLateDept = null; // Track which department's list is currently open

        lateCards.forEach(card => {
            card.addEventListener('click', function() {
                const deptName = this.getAttribute('data-dept');
                const deptDisplayName = this.getAttribute('data-dept-name') || deptName;

                // If the same department card is clicked and list is open, close it (toggle off)
                if (currentOpenLateDept === deptName && lateEmployeesListDisplay.style.display === 'block') {
                    lateEmployeesListDisplay.style.display = 'none';
                    currentOpenLateDept = null;
                    return;
                }

                // Show list for this department
                lateEmployeesListTitle.textContent = `Late Employees - ${deptDisplayName} Department`;
                currentOpenLateDept = deptName;

                // Get employee data from PHP array
                const employees = <?php echo json_encode($late_employees); ?>[deptName] || [];

                // Define late date variable
                const late_date = '<?php echo $late_date; ?>';

                let html = '<table class="report-table"><thead><tr><th>Employee Name</th><th>Late Minutes</th><th>Check-in Time</th><th>Shift Start Time</th><th>Action</th></tr></thead><tbody>';

                employees.forEach(employee => {
                    html += `<tr>
                        <td>${employee.employee_name}</td>
                        <td>${employee.late_minutes} min</td>
                        <td>${employee.check_in_time ? new Date('1970-01-01 ' + employee.check_in_time).toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'}) : 'N/A'}</td>
                        <td>${employee.shift_start ? new Date('1970-01-01 ' + employee.shift_start).toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'}) : 'N/A'}</td>
                        <td><a href="generate_pdf.php?type=late_memo&employee_id=${employee.employee_id}&date=${late_date}" class="btn" download="late_letter_${employee.employee_name.replace(/\s+/g, '_')}.pdf">Generate Late Letter</a></td>
                    </tr>`;
                });

                html += '</tbody></table>';
                lateEmployeesListContent.innerHTML = html;
                lateEmployeesListDisplay.style.display = 'block';
            });
        });

        // Late employees list search functionality
        const lateEmployeesListSearch = document.getElementById('lateEmployeesListSearch');
        if (lateEmployeesListSearch) {
            lateEmployeesListSearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#lateEmployeesListContent .report-table tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }

        // Break over late employees list display functionality
        const breakOverLateCards = document.querySelectorAll('.break-over-late-card');
        const breakOverLateEmployeesListDisplay = document.getElementById('breakOverLateEmployeesListDisplay');
        const breakOverLateEmployeesListTitle = document.getElementById('breakOverLateEmployeesListTitle');
        const breakOverLateEmployeesListContent = document.getElementById('breakOverLateEmployeesListContent');
        let currentOpenBreakOverLateDept = null; // Track which department's list is currently open

        breakOverLateCards.forEach(card => {
            card.addEventListener('click', function() {
                const deptName = this.getAttribute('data-dept');
                const deptDisplayName = this.getAttribute('data-dept-name') || deptName;

                // If the same department card is clicked and list is open, close it (toggle off)
                if (currentOpenBreakOverLateDept === deptName && breakOverLateEmployeesListDisplay.style.display === 'block') {
                    breakOverLateEmployeesListDisplay.style.display = 'none';
                    currentOpenBreakOverLateDept = null;
                    return;
                }

                // Show list for this department
                breakOverLateEmployeesListTitle.textContent = `Break Over Late Employees - ${deptDisplayName} Department`;
                currentOpenBreakOverLateDept = deptName;

                // Get employee data from PHP array
                const employees = <?php echo json_encode($break_over_late_employees); ?>[deptName] || [];

                // Define break over late date variable
                const break_over_late_date = '<?php echo $break_over_late_date; ?>';

                let html = '<table class="report-table"><thead><tr><th>Employee Name</th><th>Break Late Minutes</th><th>Break End Time</th><th>Shift Start Time</th><th>Action</th></tr></thead><tbody>';

                employees.forEach(employee => {
                    html += `<tr>
                        <td>${employee.employee_name}</td>
                        <td>${employee.break_duration_minutes} min</td>
                        <td>${employee.break_end_time ? new Date('1970-01-01 ' + employee.break_end_time).toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'}) : 'N/A'}</td>
                        <td>${employee.shift_start ? new Date('1970-01-01 ' + employee.shift_start).toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'}) : 'N/A'}</td>
                        <td><a href="generate_pdf.php?type=break_over_late_memo&employee_id=${employee.employee_id}&date=${break_over_late_date}" class="btn" download="break_over_late_letter_${employee.employee_name.replace(/\s+/g, '_')}.pdf">Generate Break Over Late Letter</a></td>
                    </tr>`;
                });

                html += '</tbody></table>';
                breakOverLateEmployeesListContent.innerHTML = html;
                breakOverLateEmployeesListDisplay.style.display = 'block';
            });
        });

        // Break over late employees list search functionality
        const breakOverLateEmployeesListSearch = document.getElementById('breakOverLateEmployeesListSearch');
        if (breakOverLateEmployeesListSearch) {
            breakOverLateEmployeesListSearch.addEventListener('input', function() {
                const filter = this.value.toLowerCase();
                const rows = document.querySelectorAll('#breakOverLateEmployeesListContent .report-table tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(filter) ? '' : 'none';
                });
            });
        }
    </script>

    <style>
        .filter-form {
            display: flex;
            gap: 15px;
            align-items: end;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 5px;
            font-weight: 500;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            border: 1px solid #dee2e6;
        }

        .card h3 {
            margin: 0 0 10px 0;
            color: #495057;
            font-size: 14px;
        }

        .metric {
            font-size: 28px;
            font-weight: bold;
            color: #007bff;
            margin: 10px 0;
        }

        .subtext {
            color: #6c757d;
            font-size: 12px;
            margin: 0;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .report-table th, .report-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }

        .report-table th {
            background-color: #28a745;
            color: white;
            font-weight: 600;
        }

        .btn {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background-color: #0056b3;
        }

        /* Department card styling for better clickability */
        .dept-card {
            background: #f8f9fa;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            margin: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .dept-card:hover {
            border-color: #007bff;
            background: #e3f2fd;
            box-shadow: 0 4px 8px rgba(0,123,255,0.2);
            transform: translateY(-2px);
        }

        .dept-card.clickable-card {
            border-color: #007bff;
            background: linear-gradient(135deg, #f8f9fa 0%, #e3f2fd 100%);
        }

        .dept-card.clickable-card:hover {
            background: linear-gradient(135deg, #e3f2fd 0%, #007bff 100%);
            color: white;
        }

        .dept-card.clickable-card:hover .click-hint,
        .dept-card.clickable-card:hover .total-late-minutes,
        .dept-card.clickable-card:hover p {
            color: #fff;
        }

        .dept-card.clickable-card:hover h3 {
            color: #fff;
        }

        .dept-card.clickable-card:hover .late-count {
            background: rgba(255,255,255,0.2);
            color: #fff;
        }

        .dept-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .dept-card-header h3 {
            margin: 0;
            color: #495057;
            font-size: 18px;
            font-weight: 600;
        }

        .late-count {
            background: #dc3545;
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }

        .dept-card-body p {
            margin: 8px 0;
            color: #6c757d;
            font-size: 14px;
        }

        .total-late-minutes {
            font-weight: 500;
            color: #dc3545;
            font-size: 14px;
        }

        .click-hint {
            font-size: 12px;
            color: #007bff;
            margin-top: 8px;
            font-weight: 500;
            text-align: center;
        }

        .department-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
    </style>
</body>
</html>
