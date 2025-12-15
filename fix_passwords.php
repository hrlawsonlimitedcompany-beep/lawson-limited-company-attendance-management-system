<?php
require_once 'functions.php';

$conn = getDBConnection();

// Update admin password
$adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
$stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
$stmt->execute([$adminPassword]);
echo "Admin password updated.<br>";

// Update user1 password
$userPassword = password_hash('user123', PASSWORD_DEFAULT);
$stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'user1'");
$stmt->execute([$userPassword]);
echo "User1 password updated.<br>";

// Update user2 password
$stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'user2'");
$stmt->execute([$userPassword]);
echo "User2 password updated.<br>";

echo "All passwords fixed successfully!";
?>
