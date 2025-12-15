<?php
require_once 'config/database.php';

echo "<h1>Simple Permission Data Addition</h1>";

$today = date('Y-m-d');
echo "<p>Today's date: $today</p>";

// Get first employee
$employee_stmt = $pdo->query("SELECT id, name FROM employees ORDER BY name LIMIT 1");
$employee = $employee_stmt->fetch(PDO::FETCH_ASSOC);

if (!$employee) {
    echo "<p style='color: red;'>No employees found in database!</p>";
    exit;
}

echo "<p>Using employee: {$employee['name']} (ID: {$employee['id']})</p>";

// Delete any existing record for today for this employee
$delete_stmt = $pdo->prepare("DELETE FROM attendance WHERE employee_id = ? AND date = ?");
$delete_stmt->execute([$employee['id'], $today]);

// Add permission record
$remark = 'Permission - personal leave';
$insert_stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, remark) VALUES (?, ?, 0, ?)");
$result = $insert_stmt->execute([$employee['id'], $today, $remark]);

if ($result) {
    echo "<p style='color: green;'>✅ Successfully added permission record!</p>";
} else {
    echo "<p style='color: red;'>❌ Failed to add permission record!</p>";
}

// Verify the record was added
$check_stmt = $pdo->prepare("SELECT a.*, e.name as employee_name, d.name as department_name FROM attendance a JOIN employees e ON a.employee_id = e.id JOIN departments d ON e.department_id = d.id WHERE a.employee_id = ? AND a.date = ?");
$check_stmt->execute([$employee['id'], $today]);
$record = $check_stmt->fetch(PDO::FETCH_ASSOC);

if ($record) {
    echo "<h2>Added Record Details:</h2>";
    echo "<table border='1'>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    echo "<tr><td>Date</td><td>{$record['date']}</td></tr>";
    echo "<tr><td>Employee</td><td>{$record['employee_name']}</td></tr>";
    echo "<tr><td>Department</td><td>{$record['department_name']}</td></tr>";
    echo "<tr><td>Present</td><td>{$record['present']}</td></tr>";
    echo "<tr><td>Remark</td><td>{$record['remark']}</td></tr>";
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ Record was not found after insertion!</p>";
}

echo "<hr>";
echo "<p><strong>Next:</strong> <a href='reports.php'>Go to Reports Page</a> and check if you see a permission card for {$record['department_name']} department.</p>";
?>
