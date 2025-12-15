<?php
require_once 'config/database.php';

try {
    // Check if columns exist before dropping
    $stmt = $pdo->query("DESCRIBE departments");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

    if (in_array('is_fixed_shift', $columns)) {
        $pdo->exec("ALTER TABLE departments DROP COLUMN is_fixed_shift");
        echo "Dropped is_fixed_shift column.\n";
    } else {
        echo "is_fixed_shift column does not exist.\n";
    }

    if (in_array('fixed_shift_id', $columns)) {
        // First drop the foreign key constraint
        $stmt = $pdo->query("SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_NAME = 'departments' AND COLUMN_NAME = 'fixed_shift_id' AND REFERENCED_TABLE_NAME = 'shifts'");
        $fkExists = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fkExists) {
            $pdo->exec("ALTER TABLE departments DROP FOREIGN KEY {$fkExists['CONSTRAINT_NAME']}");
            echo "Dropped foreign key constraint for fixed_shift_id.\n";
        }

        $pdo->exec("ALTER TABLE departments DROP COLUMN fixed_shift_id");
        echo "Dropped fixed_shift_id column.\n";
    } else {
        echo "fixed_shift_id column does not exist.\n";
    }

    echo "Fixed shift columns removal completed.\n";
} catch (PDOException $e) {
    echo 'Error dropping fixed shift columns: ' . $e->getMessage() . "\n";
}
?>
