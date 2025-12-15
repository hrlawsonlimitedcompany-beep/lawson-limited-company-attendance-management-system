<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->prepare('DELETE FROM shifts WHERE id = ?');
    $stmt->execute([2]);
    echo 'Shift ID 2 (Morning Shift 2) removed successfully.' . PHP_EOL;
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
