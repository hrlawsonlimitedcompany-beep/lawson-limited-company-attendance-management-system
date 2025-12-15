<?php
require_once 'functions.php';

echo "Checking database data...\n\n";

// Check departments
$departments = getDepartments();
echo "Departments: " . count($departments) . "\n";
foreach ($departments as $dept) {
    echo "  - {$dept['name']} (ID: {$dept['id']})\n";
}
echo "\n";

// Check employees
$employees = getEmployees();
echo "Employees: " . count($employees) . "\n";
foreach ($employees as $emp) {
    echo "  - {$emp['name']} (Dept: {$emp['department_name']})\n";
}
echo "\n";

// Check attendance for current month
$currentYear = date('Y');
$currentMonth = date('n');
echo "Checking attendance for {$currentYear}-{$currentMonth}...\n";

// Also check for previous month
$prevMonth = $currentMonth - 1;
$prevYear = $currentYear;
if ($prevMonth == 0) {
    $prevMonth = 12;
    $prevYear--;
}
echo "Also checking attendance for {$prevYear}-{$prevMonth}...\n";

foreach ($departments as $dept) {
    $employeesInDept = array_filter($employees, fn($e) => $e['department_id'] == $dept['id']);
    echo "Department: {$dept['name']} - Employees: " . count($employeesInDept) . "\n";

    foreach ($employeesInDept as $emp) {
        $attendance = getAttendance($emp['id'], $currentYear, $currentMonth);
        echo "  - {$emp['name']}: " . count($attendance) . " attendance records\n";
        if (count($attendance) > 0) {
            $presentDays = count(array_filter($attendance, fn($a) => !empty($a['present'])));
            $checkInDays = count(array_filter($attendance, fn($a) => !empty($a['check_in'])));
            echo "    Present days (present field): {$presentDays}\n";
            echo "    Check-in days (check_in field): {$checkInDays}\n";
        }
    }
    echo "\n";
}
?>
