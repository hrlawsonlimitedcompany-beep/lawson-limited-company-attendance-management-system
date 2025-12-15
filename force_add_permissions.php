<?php
require_once 'config/database.php';

echo "<h1>Forced Permission Data Addition</h1>";

$today = date('Y-m-d');
echo "<p>Today's date: $today</p>";

// Get all employees
$employees_stmt = $pdo->query("SELECT id, name FROM employees ORDER BY name");
$employees = $employees_stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<p>Found " . count($employees) . " employees in database.</p>";

if (empty($employees)) {
    echo "<p style='color: red;'>No employees found! Cannot add permission data.</p>";
    exit;
}

// Add permission for first 3 employees
$added = 0;
$remarks = [
    'Permission - personal leave',
    'Permission - medical appointment',
    'Permit for meeting'
];

echo "<h2>Adding Permission Data...</h2>";
echo "<table border='1'><tr><th>Employee</th><th>Remark</th><th>Status</th></tr>";

foreach (array_slice($employees, 0, 3) as $i => $employee) {
    $remark = $remarks[$i % count($remarks)];

    try {
        // Delete any existing record for today for this employee
        $delete_stmt = $pdo->prepare("DELETE FROM attendance WHERE employee_id = ? AND date = ?");
        $delete_stmt->execute([$employee['id'], $today]);

        // Insert new permission record
        $insert_stmt = $pdo->prepare("INSERT INTO attendance (employee_id, date, present, remark) VALUES (?, ?, 0, ?)");
        $insert_stmt->execute([$employee['id'], $today, $remark]);

        echo "<tr><td>{$employee['name']}</td><td>$remark</td><td style='color: green;'>Added</td></tr>";
        $added++;
    } catch (PDOException $e) {
        echo "<tr><td>{$employee['name']}</td><td>$remark</td><td style='color: red;'>Error: {$e->getMessage()}</td></tr>";
    }
}

echo "</table>";
echo "<p style='color: green;'>Successfully added $added permission records.</p>";

// Verify the data was added
echo "<h2>Verification - Permission Records for Today</h2>";
$stmt = $pdo->prepare("SELECT a.date, e.name as employee_name, d.name as department_name, a.present, a.remark FROM attendance a JOIN employees e ON a.employee_id = e.id JOIN departments d ON e.department_id = d.id WHERE a.date = ? AND a.present = 0 AND (LOWER(a.remark) LIKE '%permission%' OR LOWER(a.remark) LIKE '%permit%' OR LOWER(a.remark) LIKE '%leave%' OR LOWER(a.remark) LIKE '%absent%') ORDER BY d.name, e.name");
$stmt->execute([$today]);
$today_permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($today_permissions)) {
    echo "<p style='color: red;'>❌ No permission records found for today after addition!</p>";
} else {
    echo "<p style='color: green;'>✅ Found " . count($today_permissions) . " permission records for today:</p>";
    echo "<table border='1'><tr><th>Date</th><th>Employee</th><th>Department</th><th>Present</th><th>Remark</th></tr>";
    foreach ($today_permissions as $row) {
        echo "<tr><td>{$row['date']}</td><td>{$row['employee_name']}</td><td>{$row['department_name']}</td><td>{$row['present']}</td><td>{$row['remark']}</td></tr>";
    }
    echo "</table>";
}

echo "<hr>";
echo "<p><strong>Next Steps:</strong></p>";
echo "<ol>";
echo "<li><a href='reports.php'>Go to Reports Page</a> and check the 'Today's Permissions' section</li>";
echo "<li>You should now see department cards showing employees on permission</li>";
echo "<li>Click on the cards to view detailed employee lists</li>";
echo "</ol>";

echo "<p><a href='check_permissions.php'>Check Permission Status</a></p>";
?>
