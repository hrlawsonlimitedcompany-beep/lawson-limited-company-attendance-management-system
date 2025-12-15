<?php
session_start();
require_once 'functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get current year and month
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('n');

// Get departments
$departments = getDepartments();

// Get department from GET parameters
$department_id = $_GET['department_id'] ?? null;

// If a department is selected, get break tracking data
$break_data = [];
$late_returns = [];
if ($department_id) {
    // Get employees in this department
    $employees = getEmployeesByDepartment($department_id);

    // Analyze attendance patterns for break tracking
    $break_analysis = [];
    $late_returns = [];

    foreach ($employees as $employee) {
        $attendance = getAttendance($employee['id'], $currentYear, $currentMonth);

        foreach ($attendance as $date => $record) {
            if (!empty($record['check_in']) && !empty($record['check_out'])) {
                $check_out_time = strtotime($record['check_out']);
                $break_duration = $record['break_duration'] ?? 0;

                // Check if break times are recorded
                $has_break_data = !empty($record['break_start']) && !empty($record['break_end']);

                if ($has_break_data) {
                    $break_start_time = strtotime($record['break_start']);
                    $break_end_time = strtotime($record['break_end']);

                    // Calculate if employee returned late from break
                    $standard_return_time = $break_end_time; // Expected return time
                    $late_minutes = 0;

                    if ($check_out_time > $standard_return_time) {
                        $late_minutes = ($check_out_time - $standard_return_time) / 60;
                    }

                    $break_analysis[$employee['name']][$date] = [
                        'check_in' => $record['check_in'],
                        'check_out' => $record['check_out'],
                        'break_start' => $record['break_start'],
                        'break_end' => $record['break_end'],
                        'break_duration' => $break_duration,
                        'late_minutes' => $late_minutes,
                        'productive_hours' => $record['productive_hours'] ?? 0,
                        'unproductive_hours' => $record['unproductive_hours'] ?? 0,
                        'remark' => $record['remark'] ?? ''
                    ];

                    if ($late_minutes > 0) {
                        $late_returns[] = [
                            'employee' => $employee['name'],
                            'date' => $date,
                            'break_end' => $record['break_end'],
                            'check_out' => $record['check_out'],
                            'late_minutes' => $late_minutes,
                            'break_duration' => $break_duration
                        ];
                    }
                } elseif ($break_duration > 0) {
                    // Break duration recorded but no specific times
                    $break_analysis[$employee['name']][$date] = [
                        'check_in' => $record['check_in'],
                        'check_out' => $record['check_out'],
                        'break_duration' => $break_duration,
                        'late_minutes' => 0, // Cannot determine lateness without break end time
                        'productive_hours' => $record['productive_hours'] ?? 0,
                        'unproductive_hours' => $record['unproductive_hours'] ?? 0,
                        'remark' => $record['remark'] ?? ''
                    ];
                }
            }
        }
    }

    $break_data = $break_analysis;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Break Tracking - Attendance Tracker</title>
    <link rel="stylesheet" href="assets/attan.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .department-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .department-btn {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: background-color 0.3s;
        }

        .department-btn:hover {
            background-color: #0056b3;
        }

        .department-btn.active {
            background-color: #28a745;
        }

        .department-btn.active:hover {
            background-color: #218838;
        }

        .month-selector {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .month-selector label {
            font-weight: 500;
            color: #333;
        }

        .month-selector input[type="month"] {
            padding: 8px 12px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
        }

        .month-selector button {
            background-color: #007bff;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .month-selector button:hover {
            background-color: #0056b3;
        }

        .break-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
        }

        .break-table th, .break-table td {
            padding: 16px 12px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
        }

        .break-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 14px;
        }

        .break-table tbody tr:nth-child(even) {
            background: #f8f9fa;
        }

        .break-table tbody tr:nth-child(odd) {
            background: #fff;
        }

        .break-table tr:hover {
            background: #e3f2fd;
            transform: translateY(-1px);
            transition: all 0.2s ease;
        }

        .break-table td {
            color: #495057;
            font-size: 14px;
        }

        .break-table tbody tr:last-child td {
            border-bottom: none;
        }

        .late-highlight {
            background-color: #fff3cd !important;
            border-left: 4px solid #ffc107;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .summary-card h3 {
            margin: 0 0 10px 0;
            font-size: 2em;
            font-weight: 700;
        }

        .summary-card p {
            margin: 0;
            font-size: 1.1em;
            opacity: 0.9;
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

        @media (max-width:768px){
            .department-buttons {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 2px;
                margin-bottom: 20px;
                align-items: center;
            }

            .department-btn {
                background-color: #007bff;
                color: white;
                border: none;
                padding: 5px;
                border-radius: 4px;
                cursor: pointer;
                text-decoration: none;
                display: inline-block;
                transition: background-color 0.3s;
                width: 80%;
                font-size: 10px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Break Time Tracking</h1>
            <nav>
                <a href="index.php">Attendance</a>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="shift_management.php">Shift Management</a>
                    <a href="reports.php">Reports</a>
                    <a href="absence_report.php">Absence Report</a>
                    <a href="break_tracking.php">Break Tracking</a>
                <?php endif; ?>
                <a href="logout.php">Logout</a>
            </nav>
        </header>

        <div class="reports">
            <!-- Department Selection -->
            <div class="section">
                <h2>Choose Department</h2>
                <div class="department-buttons">
                    <?php foreach ($departments as $dept): ?>
                        <a href="?department_id=<?php echo $dept['id']; ?>&year=<?php echo $currentYear; ?>&month=<?php echo $currentMonth; ?>" class="btn department-btn <?php echo ($department_id == $dept['id']) ? 'active' : ''; ?>">
                            <?php echo htmlspecialchars($dept['name']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Month Selection -->
            <div class="section">
                <h2>Select Month</h2>
                <div class="month-selector">
                    <label for="month">Select Month:</label>
                    <input type="month" id="month" value="<?php echo sprintf('%04d-%02d', $currentYear, $currentMonth); ?>" required>
                    <button id="loadMonth">Load</button>
                </div>
            </div>

            <!-- Break Tracking Report -->
            <?php if ($department_id): ?>
                <?php
                $selected_dept = array_filter($departments, fn($d) => $d['id'] == $department_id)[0] ?? null;
                ?>
                <div class="section">
                    <h2><?php echo htmlspecialchars($selected_dept['name'] ?? 'Unknown'); ?> Department Break Tracking Report</h2>
                    <p>Report for: <?php echo date('M j, Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)); ?> to <?php echo date('M j, Y', mktime(0, 0, 0, $currentMonth, cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear), $currentYear)); ?></p>

                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <h3><?php echo count($late_returns); ?></h3>
                            <p>Late Returns from Break</p>
                        </div>
                        <div class="summary-card">
                            <h3><?php echo count($break_data); ?></h3>
                            <p>Employees with Break Data</p>
                        </div>
                        <div class="summary-card">
                            <h3><?php echo array_sum(array_map(fn($emp) => count($emp), $break_data)); ?></h3>
                            <p>Total Break Instances</p>
                        </div>
                    </div>

                    <!-- Late Returns from Breaks -->
                    <?php if (!empty($late_returns)): ?>
                        <h3>Late Returns from Breaks</h3>
                        <table class="break-table">
                            <thead>
                                <tr>
                                    <th>Employee Name</th>
                                    <th>Date</th>
                                    <th>Break End Time</th>
                                    <th>Actual Return Time</th>
                                    <th>Late Minutes</th>
                                    <th>Break Duration</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($late_returns as $late): ?>
                                    <tr class="late-highlight">
                                        <td><?php echo htmlspecialchars($late['employee']); ?></td>
                                        <td><?php echo htmlspecialchars($late['date']); ?></td>
                                        <td><?php echo htmlspecialchars($late['break_end']); ?></td>
                                        <td><?php echo htmlspecialchars($late['check_out']); ?></td>
                                        <td><?php echo number_format($late['late_minutes'], 1); ?> min</td>
                                        <td><?php echo htmlspecialchars(format_hours_to_human($late['break_duration'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <!-- Detailed Break Analysis -->
                    <h3>Detailed Break Analysis</h3>
                    <?php if (empty($break_data)): ?>
                        <p>No break data available for this department and period.</p>
                    <?php else: ?>
                        <?php foreach ($break_data as $employee_name => $days): ?>
                            <h4><?php echo htmlspecialchars($employee_name); ?> (<?php echo count($days); ?> break instances)</h4>
                            <table class="break-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Check In</th>
                                        <th>Break Start</th>
                                        <th>Break End</th>
                                        <th>Check Out</th>
                                        <th>Break Duration</th>
                                        <th>Late Minutes</th>
                                        <th>Remark</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($days as $date => $data): ?>
                                        <tr class="<?php echo ($data['late_minutes'] > 0) ? 'late-highlight' : ''; ?>">
                                            <td><?php echo htmlspecialchars($date); ?></td>
                                            <td><?php echo htmlspecialchars($data['check_in']); ?></td>
                                            <td><?php echo htmlspecialchars($data['break_start'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($data['break_end'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($data['check_out']); ?></td>
                                            <td><?php echo htmlspecialchars(format_hours_to_human($data['break_duration'])); ?></td>
                                            <td><?php echo $data['late_minutes'] > 0 ? number_format($data['late_minutes'], 1) . ' min' : '-'; ?></td>
                                            <td><?php echo htmlspecialchars($data['remark']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="section">
                    <h2>Pick a department above to see the break tracking report.</h2>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.getElementById('loadMonth').addEventListener('click', () => {
            const monthValue = document.getElementById('month').value;
            const [year, month] = monthValue.split('-').map(n => parseInt(n, 10));
            const departmentId = <?php echo json_encode($department_id); ?>;
            window.location.href = `?department_id=${departmentId}&year=${year}&month=${month}`;
        });

        // Automatically load report when month is changed
        document.getElementById('month').addEventListener('change', () => {
            const monthValue = document.getElementById('month').value;
            const [year, month] = monthValue.split('-').map(n => parseInt(n, 10));
            const departmentId = <?php echo json_encode($department_id); ?>;
            if (departmentId) {
                window.location.href = `?department_id=${departmentId}&year=${year}&month=${month}`;
            }
        });
    </script>
</body>
</html>
