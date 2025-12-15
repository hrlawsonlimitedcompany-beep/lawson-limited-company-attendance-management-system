<?php
require_once 'config/database.php';

try {
    // Add shift_id column to attendance table if it doesn't exist
    $pdo->exec("ALTER TABLE attendance ADD COLUMN IF NOT EXISTS shift_id INT NULL AFTER employee_id");
    $pdo->exec("ALTER TABLE attendance ADD CONSTRAINT fk_attendance_shift FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE SET NULL");

    echo "Table altered successfully.\n";
} catch (PDOException $e) {
    echo "Error altering table: " . $e->getMessage() . "\n";
}
?>
