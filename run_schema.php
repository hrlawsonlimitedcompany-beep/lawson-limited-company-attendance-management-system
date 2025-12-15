<?php
$host = 'localhost';
$dbname = 'attendance_tracker';
$username = 'root';
$password = '';

try {
    // First connect without specifying database
    $pdo_temp = new PDO("mysql:host=$host;charset=utf8", $username, $password);
    $pdo_temp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create database if it doesn't exist
    $pdo_temp->exec("CREATE DATABASE IF NOT EXISTS $dbname");

    // Now connect to the specific database
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Read and execute schema.sql
    $schema = file_get_contents('config/schema.sql');

    // Split into individual statements
    $statements = array_filter(array_map('trim', explode(';', $schema)));

    foreach ($statements as $statement) {
        if (!empty($statement) && !preg_match('/^--/', $statement)) { // Skip comments
            try {
                $pdo->exec($statement);
                echo "Executed: " . substr($statement, 0, 50) . "...\n";
            } catch (PDOException $e) {
                echo "Error executing statement: " . substr($statement, 0, 50) . "...\n";
                echo "Error message: " . $e->getMessage() . "\n";
                // Continue with other statements
            }
        }
    }

    echo "Database and schema setup completed successfully.";
} catch (PDOException $e) {
    die("Database setup failed: " . $e->getMessage());
}
?>
