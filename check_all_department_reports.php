<?php
require_once 'config/database.php';
require_once 'functions.php';

// Check reports for all departments for current month
$currentYear = date('Y');
$currentMonth = date('n');

echo "Checking Reports for All Departments - Month: $currentMonth, Year: $currentYear\n\n";

$departments = getDepartments();

foreach ($departments as $dept) {
    echo "Department: " . $dept['name'] . "\n";
    echo str_repeat("-", 50) . "\n";

    // Get employees
    $employees = getEmployeesByDepartment($dept['id']);

    if (empty($employees)) {
        echo "No employees found in this department.\n\n";
        continue;
    }

    echo "Total Employees: " . count($employees) . "\n";

    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $currentMonth, $currentYear);
    echo "Month has $daysInMonth days\n\n";

    $totalPresent = 0;
    $totalAbsent = 0;
    $totalWorkingDays = 0;

    foreach ($employees as $employee) {
        $attendance = getAttendance($employee['id'], $currentYear, $currentMonth);
        $daysAttended = 0;
        $daysAbsent = 0;
        $workingDays = 0;

        // Count working days (excluding Sundays)
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
            $dayOfWeek = date('w', strtotime($date));
            if ($dayOfWeek != 0) { // Not Sunday
                $workingDays++;
                $record = $attendance[$date] ?? null;
                if ($record && $record['present']) {
                    $daysAttended++;
                } else {
                    $daysAbsent++;
                }
            }
        }

        $totalPresent += $daysAttended;
        $totalAbsent += $daysAbsent;
        $totalWorkingDays += $workingDays;

        $attendanceRate = $workingDays > 0 ? ($daysAttended / $workingDays) * 100 : 0;

        echo "Employee: " . $employee['name'] . "\n";
        echo "  Working Days: $workingDays\n";
        echo "  Days Present: $daysAttended\n";
        echo "  Days Absent: $daysAbsent\n";
        echo "  Attendance Rate: " . number_format($attendanceRate, 1) . "%\n\n";
    }

    // Department summary
    $deptAttendanceRate = $totalWorkingDays > 0 ? ($totalPresent / $totalWorkingDays) * 100 : 0;
    echo "Department Summary:\n";
    echo "  Total Working Days: $totalWorkingDays\n";
    echo "  Total Days Present: $totalPresent\n";
    echo "  Total Days Absent: $totalAbsent\n";
    echo "  Overall Attendance Rate: " . number_format($deptAttendanceRate, 1) . "%\n\n";
}

echo "Report check completed.\n";
?>
