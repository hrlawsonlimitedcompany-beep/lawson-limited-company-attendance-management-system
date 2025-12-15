<?php
require_once 'config/database.php';

try {
    // Modify the existing shift_mode column to include '1'
    $pdo->exec("ALTER TABLE departments MODIFY COLUMN shift_mode ENUM('1', '2', '3') DEFAULT '3'");
    echo "Updated shift_mode column to include '1' option.\n";
    echo "Departments table alteration completed.\n";
} catch (PDOException $e) {
    echo 'Error altering departments table: ' . $e->getMessage() . "\n";
}
?>
