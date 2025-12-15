<?php
require_once 'config/database.php';

$today = date('Y-m-d');
echo "<h1>Permission Check for Today ($today)</h1>";

// Check permission records
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM attendance WHERE date = ? AND present = 0 AND (LOWER(remark) LIKE '%permission%' OR LOWER(remark) LIKE '%permit%' OR LOWER(remark) LIKE '%leave%' OR LOWER(remark) LIKE '%absent%')");
$stmt->execute([$today]);
$result = $stmt->fetch();

echo "<p><strong>Permission records found:</strong> " . $result['count'] . "</p>";

if ($result['count'] > 0) {
    echo "<p style='color: green;'>✅ Permission data exists! You should see permission cards on the reports page.</p>";
    echo "<p><a href='reports.php'>Go to Reports Page</a></p>";
} else {
    echo "<p style='color: red;'>❌ No permission data found. You need to add permission data first.</p>";
    echo "<p><a href='add_and_debug_permissions.php'>Add Permission Data</a></p>";
}

// Show all permission records
echo "<h2>All Permission Records</h2>";
$stmt = $pdo->query("SELECT a.date, e.name as employee_name, d.name as department_name, a.present, a.remark FROM attendance a JOIN employees e ON a.employee_id = e.id JOIN departments d ON e.department_id = d.id WHERE LOWER(a.remark) LIKE '%permission%' OR LOWER(a.remark) LIKE '%permit%' OR LOWER(a.remark) LIKE '%leave%' OR LOWER(a.remark) LIKE '%absent%' ORDER BY a.date DESC LIMIT 10");
$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($permissions)) {
    echo "<p>No permission records found in database.</p>";
} else {
    echo "<table border='1'><tr><th>Date</th><th>Employee</th><th>Department</th><th>Present</th><th>Remark</th></tr>";
    foreach ($permissions as $row) {
        echo "<tr><td>{$row['date']}</td><td>{$row['employee_name']}</td><td>{$row['department_name']}</td><td>{$row['present']}</td><td>{$row['remark']}</td></tr>";
    }
    echo "</table>";
}
?>
