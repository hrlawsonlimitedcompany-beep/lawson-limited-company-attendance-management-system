<?php
require_once 'functions.php';

try {
    $conn = getDBConnection();

    // Add columns for fixed shifts
    $conn->exec("ALTER TABLE departments ADD COLUMN IF NOT EXISTS is_fixed_shift BOOLEAN DEFAULT FALSE AFTER name");
    $conn->exec("ALTER TABLE departments ADD COLUMN IF NOT EXISTS fixed_shift_id INT NULL AFTER is_fixed_shift");
    $conn->exec("ALTER TABLE departments ADD CONSTRAINT fk_fixed_shift FOREIGN KEY (fixed_shift_id) REFERENCES shifts(id) ON DELETE SET NULL");

    echo "Departments table altered successfully to support fixed shifts.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
