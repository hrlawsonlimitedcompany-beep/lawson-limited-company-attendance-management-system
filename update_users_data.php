<?php
require_once 'functions.php';

try {
    $conn = getDBConnection();

    // Update existing users to have username and full_name
    $conn->exec("UPDATE users SET username = LOWER(REPLACE(name, ' ', '')) WHERE username IS NULL OR username = ''");
    $conn->exec("UPDATE users SET full_name = name WHERE full_name IS NULL OR full_name = ''");

    // Insert default users if they don't exist
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $userPassword = password_hash('user123', PASSWORD_DEFAULT);

    $conn->exec("INSERT IGNORE INTO users (username, name, email, password, role, full_name) VALUES
        ('admin', 'System Administrator', 'admin@company.com', '$adminPassword', 'admin', 'System Administrator')");

    $conn->exec("INSERT IGNORE INTO users (username, name, email, password, role, full_name, department_id)
        SELECT 'user1', 'Sample User 1', 'user1@company.com', '$userPassword', 'user', 'Sample User 1', id FROM departments WHERE name = 'Administration' LIMIT 1");

    $conn->exec("INSERT IGNORE INTO users (username, name, email, password, role, full_name, department_id)
        SELECT 'user2', 'Sample User 2', 'user2@company.com', '$userPassword', 'user', 'Sample User 2', id FROM departments WHERE name = 'Packaging 1' LIMIT 1");

    echo "Users data updated successfully.\n";
} catch (Exception $e) {
    echo "Error updating users data: " . $e->getMessage() . "\n";
}
