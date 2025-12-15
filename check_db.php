<?php
require_once 'config/database.php';

try {
    // Check if departments table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'departments'");
    $tableExists = $stmt->fetch();

    if ($tableExists) {
        echo "departments table exists.\n";

        // Check table structure
        $stmt = $pdo->query("DESCRIBE departments");
        $columns = $stmt->fetchAll();
        echo "Table structure:\n";
        foreach ($columns as $column) {
            echo "- " . $column['Field'] . " (" . $column['Type'] . ")\n";
        }

        // Check if there are any departments
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM departments");
        $count = $stmt->fetch()['count'];
        echo "Number of departments: " . $count . "\n";

        if ($count > 0) {
            // Show first few departments
            $stmt = $pdo->query("SELECT * FROM departments LIMIT 5");
            $departments = $stmt->fetchAll();
            echo "Sample departments:\n";
            foreach ($departments as $dept) {
                echo "- ID: " . $dept['id'] . ", Name: " . $dept['name'] . "\n";
            }
        }
    } else {
        echo "departments table does not exist.\n";
    }

} catch (PDOException $e) {
    echo "Database error: " . $e->getMessage() . "\n";
}
?>
