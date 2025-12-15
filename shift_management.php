<?php
session_start();
require_once 'config/database.php';
require_once 'functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Handle department shift assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_department_shift'])) {
    $department_id = $_POST['department_id'];
    $shift_id = $_POST['shift_id'];
    $week_number = $_POST['week_number'] ?? getCurrentWeekNumber();

    if (assignShiftToDepartment($department_id, $shift_id, $week_number)) {
        $_SESSION['message'] = "Department shift assigned successfully!";
    } else {
        $_SESSION['error'] = "Failed to assign department shift.";
    }
    header('Location: shift_management.php');
    exit();
}

// Handle manual rotation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rotate_shifts'])) {
    if (rotateDepartmentShifts()) {
        $_SESSION['message'] = "Department shifts rotated successfully!";
    } else {
        $_SESSION['error'] = "Failed to rotate department shifts.";
    }
    header('Location: shift_management.php');
    exit();
}

// Handle auto rotation settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_auto_rotation'])) {
    $enabled = isset($_POST['auto_rotate_enabled']) ? '1' : '0';
    $day = $_POST['rotation_day'] ?? 'monday';

    setSystemSetting('auto_rotate_enabled', $enabled);
    setSystemSetting('rotation_day', $day);

    $_SESSION['message'] = "Auto rotation settings updated successfully!";
    header('Location: shift_management.php');
    exit();
}

// Handle shift creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_shift'])) {
    $name = trim($_POST['shift_name']);
    $startTime = $_POST['start_time'];
    $endTime = $_POST['end_time'];

    if (empty($name) || empty($startTime) || empty($endTime)) {
        $_SESSION['error'] = "All fields are required.";
    } else {
        $shiftId = addShift($name, $startTime, $endTime);
        if ($shiftId) {
            $_SESSION['message'] = "Shift created successfully!";
        } else {
            $_SESSION['error'] = "Failed to create shift. It may already exist.";
        }
    }
    header('Location: shift_management.php');
    exit();
}

// Handle shift deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_shift'])) {
    $shiftId = $_POST['shift_id'];

    // Check if shift exists
    $shift = getShiftById($shiftId);
    if (!$shift) {
        $_SESSION['error'] = "Shift not found.";
        header('Location: shift_management.php');
        exit();
    }

    if (deleteShift($shiftId)) {
        $_SESSION['message'] = "Shift deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete shift. Check error logs for details.";
    }
    header('Location: shift_management.php');
    exit();
}







// Get all employees with their current shifts
$stmt = $pdo->query("
    SELECT e.id, e.name, e.department_id, d.name as department_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY d.name, e.name
");
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all shifts
$shifts = $pdo->query("SELECT * FROM shifts ORDER BY start_time")->fetchAll(PDO::FETCH_ASSOC);

// Get current attendance status for today
$today = date('Y-m-d');
$stmt = $pdo->prepare("
    SELECT e.name, a.check_in, a.check_out, a.present, s.name as shift_name, d.name as department_name
    FROM attendance a
    JOIN employees e ON a.employee_id = e.id
    LEFT JOIN shifts s ON a.shift_id = s.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE a.date = ?
    ORDER BY a.check_in DESC
");
$stmt->execute([$today]);
$today_attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Management - Attendance Tracker</title>
    <link rel="stylesheet" href="assets/attan.css">
    <style>
        nav{

        }

    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Shift Management System</h1>
            <nav>
                <a href="dashboard.php">Dashboard</a>
                <a href="shift_management.php">Shift Management</a>
                <a href="reports.php">Reports</a>
                <a href="absence_report.php">Absence Report</a>
                <a href="logout.php">Logout</a>
            </nav>
        </header>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert success">
                <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
            </div>
        <?php endif; ?>

        <div class="shift-management">
            <div class="section">
                <h2>Shift Management</h2>
                <p>Current Week: <?php echo getCurrentWeekNumber(); ?></p>

                <!-- Create New Shift -->
                <h3>Create New Shift</h3>
                <form method="POST" class="create-shift-form">
                    <div class="form-group">
                        <label>Shift Name:</label>
                        <input type="text" name="shift_name" required placeholder="e.g., Morning Shift">
                    </div>
                    <div class="form-group">
                        <label>Start Time:</label>
                        <input type="time" name="start_time" required>
                    </div>
                    <div class="form-group">
                        <label>End Time:</label>
                        <input type="time" name="end_time" required>
                    </div>
                    <button type="submit" name="create_shift" class="btn">Create Shift</button>
                </form>

                <!-- All Shifts Table -->
                <h3>All Shifts</h3>
                <div class="search-container" style="margin-bottom: 15px;">
                    <input type="text" id="shiftSearch" placeholder="Search by shift name..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <table class="attendance-table">
                    <thead>
                        <tr>
                            <th>Shift Name</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($shifts)): ?>
                            <tr>
                                <td colspan="4">No shifts created yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($shifts as $shift): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($shift['name']); ?></td>
                                    <td><?php echo htmlspecialchars($shift['start_time']); ?></td>
                                    <td><?php echo htmlspecialchars($shift['end_time']); ?></td>
                                    <td>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this shift?');">
                                            <input type="hidden" name="shift_id" value="<?php echo $shift['id']; ?>">
                                            <button type="submit" name="delete_shift" class="btn btn-danger" style="background-color: #dc3545; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer;">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Department Shift Assignment -->
                <h3>Assign Shifts to Departments</h3>
                <form method="POST" class="department-shift-form">
                    <div class="form-group">
                        <label>Department:</label>
                        <select name="department_id" required>
                            <option value="">Select Department</option>
                            <?php
                            $departments = getDepartments();
                            foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Shift:</label>
                        <select name="shift_id" required>
                            <option value="">Select Shift</option>
                            <?php foreach ($shifts as $shift): ?>
                                <option value="<?php echo $shift['id']; ?>">
                                    <?php echo htmlspecialchars($shift['name']); ?> (<?php echo $shift['start_time']; ?> - <?php echo $shift['end_time']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Shift Mode:</label>
                        <select name="shift_mode" required>
                            <option value="3">3 Shifts</option>
                            <option value="2">2 Shifts</option>
                            <option value="1">1 Shift</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Week Number (optional):</label>
                        <input type="number" name="week_number" value="<?php echo getCurrentWeekNumber(); ?>" min="1" max="52">
                    </div>
                    <button type="submit" name="assign_department_shift" class="btn">Assign Department Shift</button>
                </form>





                <!-- Current Department Shifts Table -->
                <h3>Current Department Shifts</h3>
                <div class="search-container" style="margin-bottom: 15px;">
                  <input type="text" id="deptShiftSearch" placeholder="Search by department or shift name..." style="width: 90%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                </div>
                <table class="attendance-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Shift Name</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Week</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $deptShifts = getAllDepartmentShifts();
                        if (empty($deptShifts)): ?>
                            <tr>
                                <td colspan="5">No department shifts assigned yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($deptShifts as $deptShift): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($deptShift['department_name']); ?></td>
                                    <td><?php echo htmlspecialchars($deptShift['shift_name']); ?></td>
                                    <td><?php echo htmlspecialchars($deptShift['start_time']); ?></td>
                                    <td><?php echo htmlspecialchars($deptShift['end_time']); ?></td>
                                    <td><?php echo htmlspecialchars($deptShift['week_number']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Auto Rotation Settings -->
                <div class="rotation-controls">
                    <h4>Automatic Shift Rotation</h4>
                    <form method="POST" class="auto-rotation-form">
                        <div class="form-group">
                            <label>Enable Auto Rotation:</label>
                            <input type="checkbox" name="auto_rotate_enabled" value="1" <?php echo getSystemSetting('auto_rotate_enabled', '0') === '1' ? 'checked' : ''; ?>>
                        </div>
                        <div class="form-group">
                            <label>Rotation Day:</label>
                            <select name="rotation_day">
                                <option value="monday" <?php echo getSystemSetting('rotation_day', 'monday') === 'monday' ? 'selected' : ''; ?>>Monday</option>
                                <option value="sunday" <?php echo getSystemSetting('rotation_day', 'monday') === 'sunday' ? 'selected' : ''; ?>>Sunday</option>
                                <option value="saturday" <?php echo getSystemSetting('rotation_day', 'monday') === 'saturday' ? 'selected' : ''; ?>>Saturday</option>
                            </select>
                        </div>
                        <button type="submit" name="update_auto_rotation" class="btn">Update Settings</button>
                    </form>

                    <form method="POST" style="display: inline; margin-top: 10px;">
                        <button type="submit" name="rotate_shifts" class="btn btn-secondary">Manual Rotate Now</button>
                    </form>
                    <p class="help-text">Automatic rotation runs weekly on the selected day. Manual rotation assigns shifts for the next week immediately.</p>
                </div>
            </div>

            <div class="section">
                <h2>Today's Live Attendance Status</h2>
                <div class="live-status">
                    <div class="status-summary">
                        <div class="status-item">
                            <span class="label">Present Today:</span>
                            <span class="value"><?php echo count(array_filter($today_attendance, fn($a) => $a['present'])); ?></span>
                        </div>
                        <div class="status-item">
                            <span class="label">Total Employees:</span>
                            <span class="value"><?php echo count($employees); ?></span>
                        </div>
                    </div>
                    <div class="search-container" style="margin-bottom: 15px; display: flex; gap: 10px; align-items: center;">
                        <input type="text" id="attendanceSearch" placeholder="Search by employee name..." style="flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                        <select id="departmentFilter" style="padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 11px;">
                            <option value="">All Departments</option>
                            <?php
                            $departments = getDepartments();
                            foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept['name']); ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Shift</th>
                                <th>Check-in</th>
                                <th>Check-out</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($today_attendance as $attendance): ?>
                                <tr>
                                    <td data-dept="<?php echo htmlspecialchars($attendance['department_name'] ?? ''); ?>"><?php echo htmlspecialchars($attendance['name']); ?></td>
                                    <td><?php echo htmlspecialchars($attendance['shift_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo $attendance['check_in'] ?? '-'; ?></td>
                                    <td><?php echo $attendance['check_out'] ?? '-'; ?></td>
                                    <td class="<?php echo $attendance['present'] ? 'present' : 'absent'; ?>">
                                        <?php echo $attendance['present'] ? 'Present' : 'Absent'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>


        </div>
    </div>

    <script>
        // All Shifts Table Search
        document.getElementById('shiftSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('.section .attendance-table tbody tr');

            rows.forEach(row => {
                const shiftName = row.cells[0].textContent.toLowerCase();
                const visible = shiftName.includes(searchTerm);
                row.style.display = visible ? '' : 'none';
            });
        });

        // Department Shifts Table Search
        document.getElementById('deptShiftSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('.attendance-table tbody tr');

            rows.forEach(row => {
                const department = row.cells[0].textContent.toLowerCase();
                const shiftName = row.cells[1].textContent.toLowerCase();
                const visible = department.includes(searchTerm) || shiftName.includes(searchTerm);
                row.style.display = visible ? '' : 'none';
            });
        });

        // Attendance Table Search and Filter
        function filterAttendance() {
            const searchTerm = document.getElementById('attendanceSearch').value.toLowerCase();
            const selectedDept = document.getElementById('departmentFilter').value.toLowerCase();
            const rows = document.querySelectorAll('.live-status .attendance-table tbody tr');

            rows.forEach(row => {
                const employeeName = row.cells[0].textContent.toLowerCase();
                const dept = row.cells[0].getAttribute('data-dept') ? row.cells[0].getAttribute('data-dept').toLowerCase() : '';

                const matchesSearch = employeeName.includes(searchTerm);
                const matchesDept = selectedDept === '' || dept === selectedDept;

                const visible = matchesSearch && matchesDept;
                row.style.display = visible ? '' : 'none';
            });
        }

        document.getElementById('attendanceSearch').addEventListener('input', filterAttendance);
        document.getElementById('departmentFilter').addEventListener('change', filterAttendance);
    </script>
</body>
</html>
