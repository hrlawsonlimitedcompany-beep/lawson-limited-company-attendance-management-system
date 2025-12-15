<?php
require_once 'functions.php';

global $pdo;
$stmt = $pdo->query('SELECT e.*, d.name as department_name FROM employees e LEFT JOIN departments d ON e.department_id = d.id WHERE d.id IS NULL');
$orphans = $stmt->fetchAll();

echo 'Orphaned employees: ' . count($orphans) . PHP_EOL;
foreach($orphans as $emp) {
    echo '- ' . $emp['name'] . ' (dept_id: ' . $emp['department_id'] . ')' . PHP_EOL;
}
?>
