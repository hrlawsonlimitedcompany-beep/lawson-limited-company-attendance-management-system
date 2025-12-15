<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->query('SELECT * FROM shifts');
    $shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($shifts as $shift) {
        echo $shift['id'] . ' - ' . $shift['name'] . ' (' . $shift['start_time'] . ' - ' . $shift['end_time'] . ')' . PHP_EOL;
    }
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
