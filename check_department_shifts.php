<?php
require_once 'config/database.php';

try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'department_shifts'");
    $result = $stmt->fetch();

    if ($result) {
        echo "department_shifts table exists.\n";
    } else {
        echo "department_shifts table does not exist.\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
