<?php
require_once 'functions.php';

try {
    $conn = getDBConnection();

    // Add missing columns to users table
    $conn->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS username VARCHAR(50) NOT NULL UNIQUE AFTER id");
    $conn->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS full_name VARCHAR(100) NOT NULL AFTER role");

    // Update role enum to match login.php expectations
    $conn->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'user') NOT NULL DEFAULT 'user'");

    // Copy data from name to full_name if name exists
    $stmt = $conn->query("SHOW COLUMNS FROM users LIKE 'name'");
    if ($stmt->fetch()) {
        $conn->exec("UPDATE users SET full_name = name WHERE full_name = '' OR full_name IS NULL");
        $conn->exec("UPDATE users SET username = LOWER(REPLACE(name, ' ', '')) WHERE username = '' OR username IS NULL");
    }

    echo "Users table fixed successfully.\n";
} catch (Exception $e) {
    echo "Error fixing users table: " . $e->getMessage() . "\n";
}
?>
