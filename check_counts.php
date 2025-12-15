<?php
require_once 'functions.php';

global $pdo;
$stmt = $pdo->query('SELECT COUNT(*) as total FROM employees');
$total = $stmt->fetch();
echo 'Total employees: ' . $total['total'] . PHP_EOL;

$stmt = $pdo->query('SELECT COUNT(*) as total FROM departments');
$total = $stmt->fetch();
echo 'Total departments: ' . $total['total'] . PHP_EOL;
?>
