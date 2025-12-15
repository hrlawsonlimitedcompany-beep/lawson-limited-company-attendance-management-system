<?php
require_once 'config/database.php';
require_once 'functions.php';

// Get current year and month
$currentYear = date('Y');
$currentMonth = date('n');

// Get all departments
$departments = getDepartments();

echo "Checking Late and Absent Employees for Each Department - " . date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)) . "\n\n";

foreach ($departments as $dept) {
    echo "Department: " . $dept['name'] . "\n";
    echo "=====================================\n";

    // Get late employees for the department
    $late_stmt = $pdo->prepare("
        SELECT
            e.name as employee_name,
            COUNT(a.id) as late_days,
            AVG(a.late_minutes) as avg_late_minutes
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        WHERE e.department_id = ? AND a.late_minutes > 0 AND DATE_FORMAT(a.date, '%Y-%m') = ?
        GROUP BY e.id, e.name
        ORDER BY late_days DESC, avg_late_minutes DESC
    ");
    $late_stmt->execute([$dept['id'], sprintf('%04d-%02d', $currentYear, $currentMonth)]);
    $late_employees = $late_stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Late Employees:\n";
    if (!empty($late_employees)) {
        foreach ($late_employees as $emp) {
            echo "- " . $emp['employee_name'] . ": " . $emp['late_days'] . " late days, Avg " . number_format($emp['avg_late_minutes'], 1) . " min late\n";
        }
    } else {
        echo "- No late employees\n";
    }

    // Get absent employees for the department
    $absent_stmt = $pdo->prepare("
        SELECT
            e.name as employee_name,
            COUNT(a.id) as absent_days
        FROM attendance a
        JOIN employees e ON a.employee_id = e.id
        WHERE e.department_id = ? AND a.present = 0 AND DATE_FORMAT(a.date, '%Y-%m') = ?
        GROUP BY e.id, e.name
        ORDER BY absent_days DESC
    ");
    $absent_stmt->execute([$dept['id'], sprintf('%04d-%02d', $currentYear, $currentMonth)]);
    $absent_employees = $absent_stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "\nAbsent Employees:\n";
    if (!empty($absent_employees)) {
        foreach ($absent_employees as $emp) {
            echo "- " . $emp['employee_name'] . ": " . $emp['absent_days'] . " absent days\n";
        }
    } else {
        echo "- No absent employees\n";
    }

    echo "\n";
}
?>
