<?php
require_once 'config/database.php';

try {
    // Check if columns exist before adding
    $stmt = $pdo->query("DESCRIBE departments");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

    if (!in_array('shift_mode', $columns)) {
        $pdo->exec("ALTER TABLE departments ADD COLUMN shift_mode ENUM('1', '2', '3') DEFAULT '3' AFTER name");
        echo "Added shift_mode column for 2 or 3 shift configuration.\n";
    } else {
        echo "shift_mode column already exists.\n";
    }

    echo "Departments table alteration completed.\n";
} catch (PDOException $e) {
    echo 'Error altering departments table: ' . $e->getMessage() . "\n";
}
?>
