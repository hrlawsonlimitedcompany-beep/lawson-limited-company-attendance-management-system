<?php
require_once 'config/database.php';

try {
    // Check if break_days column exists
    $stmt = $pdo->query("DESCRIBE leave_balances");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $existingColumns = array_column($columns, 'Field');

    $columnsToAdd = [];

    if (!in_array('break_days', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN break_days DECIMAL(5,2) DEFAULT 10.00";
    }

    if (!in_array('used_break', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN used_break DECIMAL(5,2) DEFAULT 0.00";
    }

    if (!empty($columnsToAdd)) {
        $sql = "ALTER TABLE leave_balances " . implode(", ", $columnsToAdd);
        $pdo->exec($sql);
        echo "Successfully added break_days and used_break columns to leave_balances table.\n";
    } else {
        echo "Break days columns already exist.\n";
    }

    // Update existing records with default break_days
    $updateSql = "UPDATE leave_balances SET break_days = 10.00 WHERE break_days IS NULL";
    $pdo->exec($updateSql);
    echo "Updated existing leave_balances records with default break_days.\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
