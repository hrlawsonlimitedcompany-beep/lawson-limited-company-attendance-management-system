<?php
require_once 'config/database.php';

try {
    // Check if break_duration column exists
    $stmt = $pdo->query("DESCRIBE attendance");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $existingColumns = array_column($columns, 'Field');

    $columnsToAdd = [];

    if (!in_array('break_start', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN break_start TIME NULL";
    }

    if (!in_array('break_end', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN break_end TIME NULL";
    }

    if (!in_array('break_duration', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN break_duration DECIMAL(4,2) DEFAULT 0";
    }

    if (!in_array('break_late_minutes', $existingColumns)) {
        $columnsToAdd[] = "ADD COLUMN break_late_minutes INT DEFAULT 0";
    }

    if (!empty($columnsToAdd)) {
        $sql = "ALTER TABLE attendance " . implode(", ", $columnsToAdd);
        $pdo->exec($sql);
        echo "Successfully added missing break columns: " . implode(", ", array_map(function($col) {
            return str_replace(['ADD COLUMN ', ' TIME NULL', ' DECIMAL(4,2) DEFAULT 0', ' INT DEFAULT 0'], '', $col);
        }, $columnsToAdd)) . "\n";
    } else {
        echo "All break columns already exist.\n";
    }

    // Update existing records with default break_start based on shift
    if (in_array('break_start', $existingColumns) || !empty($columnsToAdd)) {
        $updateSql = "
            UPDATE attendance a
            JOIN employees e ON a.employee_id = e.id
            JOIN department_shifts ds ON e.department_id = ds.department_id AND WEEK(a.date) = ds.week_number
            JOIN shifts s ON ds.shift_id = s.id
            SET a.break_start = CASE
                WHEN s.start_time BETWEEN '06:00:00' AND '12:00:00' THEN '10:00:00'
                WHEN s.start_time BETWEEN '12:00:00' AND '18:00:00' THEN '17:00:00'
                ELSE a.break_start
            END
            WHERE a.break_start IS NULL
        ";
        $pdo->exec($updateSql);
        echo "Updated existing attendance records with default break_start based on shift.\n";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
