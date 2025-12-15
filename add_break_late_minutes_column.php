<?php
require_once 'config/database.php';

try {
    // Add break_late_minutes column to attendance table
    $sql = "ALTER TABLE attendance ADD COLUMN break_late_minutes INT DEFAULT 0 AFTER break_duration";
    $pdo->exec($sql);

    echo "Successfully added break_late_minutes column to attendance table.\n";

} catch (PDOException $e) {
    if ($e->getCode() == '42S21') { // Column already exists
        echo "Column break_late_minutes already exists.\n";
    } else {
        echo "Error adding column: " . $e->getMessage() . "\n";
    }
}
?>
