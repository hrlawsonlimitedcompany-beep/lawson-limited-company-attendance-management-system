<?php
require_once 'config/database.php';
require_once 'functions.php';

try {
    global $pdo;

    // Check department_shifts table
    $stmt = $pdo->query('SELECT COUNT(*) as count FROM department_shifts');
    $count = $stmt->fetch()['count'];
    echo 'department_shifts records: ' . $count . PHP_EOL;

    if ($count == 0) {
        echo 'Setting up default department shifts...' . PHP_EOL;

        // Get current week number
        $currentWeek = (int)date('W');
        echo 'Current week: ' . $currentWeek . PHP_EOL;

        // Insert default shifts for all departments
        $departments = getDepartments();
        foreach ($departments as $dept) {
            // Assign morning shift (ID 1) to all departments for current week
            $stmt = $pdo->prepare('INSERT IGNORE INTO department_shifts (department_id, shift_id, week_number) VALUES (?, 1, ?)');
            $stmt->execute([$dept['id'], $currentWeek]);
            echo 'Assigned shift to department: ' . $dept['name'] . PHP_EOL;
        }

        // Check again
        $stmt = $pdo->query('SELECT COUNT(*) as count FROM department_shifts');
        $count = $stmt->fetch()['count'];
        echo 'After setup, department_shifts records: ' . $count . PHP_EOL;
    }

    // Test getEmployeeShift function
    $employeeId = 1;
    $date = date('Y-m-d');
    $shift = getEmployeeShift($employeeId, $date);
    echo 'Employee shift for employee 1: ';
    var_dump($shift);

} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
