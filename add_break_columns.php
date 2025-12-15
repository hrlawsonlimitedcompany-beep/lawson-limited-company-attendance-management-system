<?php
require_once 'config/database.php';

try {
    // Add break-related columns to attendance table if they don't exist
    $pdo->exec("ALTER TABLE attendance ADD COLUMN IF NOT EXISTS break_end TIME NULL");
    $pdo->exec("ALTER TABLE attendance ADD COLUMN IF NOT EXISTS break_duration DECIMAL(4,2) DEFAULT 0");
    $pdo->exec("ALTER TABLE attendance ADD COLUMN IF NOT EXISTS break_late_minutes INT DEFAULT 0");

    echo "Break columns added successfully to attendance table.\n";
} catch (PDOException $e) {
    echo "Error adding break columns: " . $e->getMessage() . "\n";
}
?>
