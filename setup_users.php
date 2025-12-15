<?php
require_once 'functions.php';

try {
    $conn = getDBConnection();

    // Create users table if it doesn't exist
    $createTableSQL = "
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
        full_name VARCHAR(100) NOT NULL,
        department_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
    );
    ";

    $conn->exec($createTableSQL);
    echo "Users table created successfully.<br>";

    // Insert default admin user (password: admin123)
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $insertAdminSQL = "
    INSERT IGNORE INTO users (username, password, role, full_name) VALUES
    ('admin', ?, 'admin', 'System Administrator');
    ";

    $stmt = $conn->prepare($insertAdminSQL);
    $stmt->execute([$adminPassword]);
    echo "Admin user inserted successfully.<br>";

    // Insert sample users (password: user123 for all)
    $userPassword = password_hash('user123', PASSWORD_DEFAULT);

    // Get department IDs
    $deptQuery = $conn->query("SELECT id, name FROM departments");
    $departments = $deptQuery->fetchAll(PDO::FETCH_ASSOC);

    $sampleUsers = [
        ['user1', 'Sample User 1', 'Administration'],
        ['user2', 'Sample User 2', 'Packaging 1']
    ];

    $insertUserSQL = "
    INSERT IGNORE INTO users (username, password, role, full_name, department_id)
    SELECT ?, ?, 'user', ?, id FROM departments WHERE name = ? LIMIT 1;
    ";

    $stmt = $conn->prepare($insertUserSQL);

    foreach ($sampleUsers as $user) {
        $stmt->execute([$user[0], $userPassword, $user[1], $user[2]]);
        echo "User {$user[0]} inserted successfully.<br>";
    }

    echo "<br><strong>Setup completed successfully!</strong><br>";
    echo "<strong>Test Credentials:</strong><br>";
    echo "Admin: admin / admin123<br>";
    echo "User: user1 / user123 (Administration)<br>";
    echo "User: user2 / user123 (Packaging 1)<br><br>";
    echo "<a href='login.php'>Go to Login Page</a>";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
