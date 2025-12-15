<?php
require_once 'config/database.php';

try {
    // Check if departments table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'departments'");
    $tableExists = $stmt->fetch();

    if (!$tableExists) {
        echo "Departments table does not exist!\n";
        exit;
    }

    // Check table structure
    $stmt = $pdo->query("DESCRIBE departments");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Departments table structure:\n";
    foreach ($columns as $column) {
        echo "- " . $column['Field'] . " (" . $column['Type'] . ")\n";
    }

    echo "\n";

    // Check data in departments table
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM departments");
    $count = $stmt->fetch()['count'];
    echo "Number of departments: " . $count . "\n";

    if ($count > 0) {
        $stmt = $pdo->query("SELECT * FROM departments ORDER BY name");
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo "\nDepartments:\n";
        foreach ($departments as $dept) {
            echo "- ID: " . $dept['id'] . ", Name: " . $dept['name'] . "\n";
        }
    }

    // Check employees table
    echo "\n";
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM employees");
    $empCount = $stmt->fetch()['count'];
    echo "Number of employees: " . $empCount . "\n";

    if ($empCount > 0) {
        $stmt = $pdo->query("SELECT e.*, d.name as dept_name FROM employees e LEFT JOIN departments d ON e.department_id = d.id ORDER BY d.name, e.name");
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo "\nEmployees:\n";
        foreach ($employees as $emp) {
            echo "- " . $emp['name'] . " (Department: " . ($emp['dept_name'] ?? 'None') . ")\n";
        }
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
