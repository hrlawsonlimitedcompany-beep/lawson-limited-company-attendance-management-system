<?php
require_once 'config/database.php';

$stmt = $pdo->query('SELECT id, name, shift_mode FROM departments ORDER BY name');
$departments = $stmt->fetchAll();

echo "Current department shift modes:\n";
foreach($departments as $dept) {
    $mode = $dept['shift_mode'] ?? 'NULL (defaults to 3)';
    echo 'ID: ' . $dept['id'] . ' - ' . $dept['name'] . ' - Mode: ' . $mode . "\n";
}
?>
