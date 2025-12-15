<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->prepare('DELETE FROM shifts WHERE id = ?');
    $stmt->execute([3]);
    echo 'Shift ID 3 (Evening) removed successfully.' . PHP_EOL;
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
