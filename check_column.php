<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->query("DESCRIBE attendance");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $breakLateMinutesExists = false;
    foreach ($columns as $column) {
        if ($column['Field'] === 'break_late_minutes') {
            $breakLateMinutesExists = true;
            break;
        }
    }

    if ($breakLateMinutesExists) {
        echo "break_late_minutes column exists.\n";
    } else {
        echo "break_late_minutes column does not exist.\n";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
