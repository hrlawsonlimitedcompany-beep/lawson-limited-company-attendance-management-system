<?php
require_once 'config/database.php';

try {
    // Check if email column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM employees LIKE 'email'");
    $exists = $stmt->fetch();

    if (!$exists) {
        // Add email column
        $pdo->exec("ALTER TABLE employees ADD COLUMN email VARCHAR(255) NULL AFTER name");
        echo "Email column added to employees table successfully.\n";
    } else {
        echo "Email column already exists.\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
