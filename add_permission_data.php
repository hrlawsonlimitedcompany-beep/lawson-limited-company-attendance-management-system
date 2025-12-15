<?php
require_once 'config/database.php';

echo "<h1>Add Permission Data to Database</h1>";

// Get all employees to add permissions for
$employees_stmt = $pdo->query("SELECT id, name FROM employees ORDER BY name");
$employees = $employees_stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($employees)) {
    echo "<p style='color: red;'>No employees found in database!</p>";
    exit;
}

echo "<p>Found " . count($employees) . " employees in database.</p>";

// Sample permission remarks
$permission_remarks = [
    'Permission - personal leave',
    'Permission - medical appointment',
    'Permission - family emergency',
    'Permit for meeting',
    'Leave for doctor visit',
    'Absent with permission - urgent matter'
];

// Add permission records for today for some employees
$today = date('Y-m-d');
$permissions_added = 0;

echo "<h2>Adding Permission Records for Today ($today)</h2>";
echo "<table border='1'><tr><th>Employee</th><th>Remark</th><th>Status</th></tr>";

// Add permissions for first 3 employees
for ($i = 0; $i < min(3, count($employees)); $i++) {
    $employee = $employees[$i];
    $remark = $permission_remarks[$i % count($permission_remarks)];

    try {
        // Check if record already exists
        $check_stmt = $pdo->prepare("SELECT id FROM attendance WHERE employee_id = ? AND date = ?");
        $check_stmt->execute([$employee['id'], $today]);
        $existing = $check_stmt->fetch();

        if ($existing) {
            // Update existing record
            $update_stmt = $pdo->prepare("UPDATE attendance SET present = 0, remark = ? WHERE id = ?");
            $update_stmt->execute([$remark, $existing['id']]);
            echo "<tr><td>{$employee['name']}</td><td>$remark</td><td style='color: orange;'>Updated existing record</td></tr>";
        } else {
            // Insert new record
            $insert_stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, remark) VALUES (?, ?, 0, ?)");
            $insert_stmt->execute([$employee['id'], $today, $remark]);
            echo "<tr><td>{$employee['name']}</td><td>$remark</td><td style='color: green;'>Added new record</td></tr>";
        }
        $permissions_added++;
    } catch (PDOException $e) {
        echo "<tr><td>{$employee['name']}</td><td>$remark</td><td style='color: red;'>Error: {$e->getMessage()}</td></tr>";
    }
}

echo "</table>";

echo "<h2>Summary</h2>";
echo "<p>Added/Updated $permissions_added permission records for today.</p>";

// Show current permission records
echo "<h2>Current Permission Records for Today</h2>";
$stmt = $pdo->prepare("SELECT a.date, e.name as employee_name, d.name as department_name, a.present, a.remark FROM attendance a JOIN employees e ON a.employee_id = e.id JOIN departments d ON e.department_id = d.id WHERE a.date = ? AND a.present = 0 AND (LOWER(a.remark) LIKE '%permission%' OR LOWER(a.remark) LIKE '%permit%' OR LOWER(a.remark) LIKE '%leave%' OR LOWER(a.remark) LIKE '%absent%') ORDER BY d.name, e.name");
$stmt->execute([$today]);
$today_permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($today_permissions)) {
    echo "<p style='color: red;'>No permission records found for today!</p>";
} else {
    echo "<p>Found " . count($today_permissions) . " permission records for today:</p>";
    echo "<table border='1'><tr><th>Date</th><th>Employee</th><th>Department</th><th>Present</th><th>Remark</th></tr>";
    foreach ($today_permissions as $row) {
        echo "<tr><td>{$row['date']}</td><td>{$row['employee_name']}</td><td>{$row['department_name']}</td><td>{$row['present']}</td><td>{$row['remark']}</td></tr>";
    }
    echo "</table>";
}

echo "<hr>";
echo "<p><strong>Next Steps:</strong></p>";
echo "<ol>";
echo "<li>Go to <a href='reports.php' target='_blank'>Reports Page</a> to see the permission cards</li>";
echo "<li>Look for the 'Today's Permissions' section</li>";
echo "<li>You should now see department cards with permission counts</li>";
echo "<li>Click on the cards to view employee details</li>";
echo "</ol>";

echo "<p><a href='debug_permissions.php' target='_blank'>View Debug Information</a></p>";
?>
