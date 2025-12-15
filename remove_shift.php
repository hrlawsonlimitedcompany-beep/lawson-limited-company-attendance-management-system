<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->prepare('DELETE FROM shifts WHERE id = ?');
    $stmt->execute([5]);
    echo 'Shift ID 5 (Morning Shift 3) removed successfully.' . PHP_EOL;
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
