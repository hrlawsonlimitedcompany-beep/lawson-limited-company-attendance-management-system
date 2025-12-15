<?php
// Database configuration
$host = 'localhost'; // Localhost for XAMPP
$dbname = 'attendance_tracker'; // Local database name
$username = 'root'; // Default XAMPP username
$password = ''; // Default XAMPP password (empty)

// Create PDO connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
