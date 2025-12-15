<?php
require_once 'config/database.php';

try {
    // Drop foreign key constraint first
    $pdo->exec("ALTER TABLE employees DROP FOREIGN KEY fk_default_shift");

    // Drop the column
    $pdo->exec("ALTER TABLE employees DROP COLUMN default_shift_id");

    echo "Successfully removed default_shift_id column and its foreign key constraint from employees table.\n";
} catch (PDOException $e) {
    echo "Error removing default_shift_id column: " . $e->getMessage() . "\n";
}
?>
