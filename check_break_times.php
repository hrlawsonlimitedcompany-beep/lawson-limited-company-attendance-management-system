<?php
require_once 'config/database.php';
require_once 'functions.php';

// Get current year and month
$currentYear = date('Y');
$currentMonth = date('n');

// Get all departments
$departments = getDepartments();

echo "Tracking Break Times and Late Returns for Each Department - " . date('F Y', mktime(0, 0, 0, $currentMonth, 1, $currentYear)) . "\n\n";

foreach ($departments as $dept) {
    echo "Department: " . $dept['name'] . "\n";
    echo "=====================================\n";

    // Get employees in this department
    $employees = getEmployeesByDepartment($dept['id']);

    if (empty($employees)) {
        echo "No employees found in this department.\n\n";
        continue;
    }

    // Analyze attendance patterns for break tracking
    $break_analysis = [];
    $late_returns = [];

    foreach ($employees as $employee) {
        $attendance = getAttendance($employee['id'], $currentYear, $currentMonth);

        foreach ($attendance as $date => $record) {
            if (!empty($record['check_in']) && !empty($record['check_out'])) {
                $check_out_time = strtotime($record['check_out']);
                $break_duration = $record['break_duration'] ?? 0;

                // Check if break times are recorded
                $has_break_data = !empty($record['break_start']) && !empty($record['break_end']);

                if ($has_break_data) {
                    $break_start_time = strtotime($record['break_start']);
                    $break_end_time = strtotime($record['break_end']);

                    // Calculate if employee returned late from break
                    $standard_return_time = $break_end_time; // Expected return time
                    $late_minutes = 0;

                    if ($check_out_time > $standard_return_time) {
                        $late_minutes = ($check_out_time - $standard_return_time) / 60;
                    }

                    $break_analysis[$employee['name']][$date] = [
                        'check_in' => $record['check_in'],
                        'check_out' => $record['check_out'],
                        'break_start' => $record['break_start'],
                        'break_end' => $record['break_end'],
                        'break_duration' => $break_duration,
                        'late_minutes' => $late_minutes,
                        'productive_hours' => $record['productive_hours'] ?? 0,
                        'unproductive_hours' => $record['unproductive_hours'] ?? 0,
                        'remark' => $record['remark'] ?? ''
                    ];

                    if ($late_minutes > 0) {
                        $late_returns[] = [
                            'employee' => $employee['name'],
                            'date' => $date,
                            'break_end' => $record['break_end'],
                            'check_out' => $record['check_out'],
                            'late_minutes' => $late_minutes,
                            'break_duration' => $break_duration
                        ];
                    }
                } elseif ($break_duration > 0) {
                    // Break duration recorded but no specific times
                    $break_analysis[$employee['name']][$date] = [
                        'check_in' => $record['check_in'],
                        'check_out' => $record['check_out'],
                        'break_duration' => $break_duration,
                        'late_minutes' => 0, // Cannot determine lateness without break end time
                        'productive_hours' => $record['productive_hours'] ?? 0,
                        'unproductive_hours' => $record['unproductive_hours'] ?? 0,
                        'remark' => $record['remark'] ?? ''
                    ];
                }
            }
        }
    }

    // Display break tracking results
    echo "Break Time Analysis:\n";
    $total_break_instances = 0;
    $employees_with_breaks = 0;
    $total_late_returns = 0;

    foreach ($break_analysis as $employee_name => $days) {
        $employee_breaks = count($days);
        $employee_late_returns = 0;
        $total_break_duration = 0;

        foreach ($days as $date => $data) {
            if ($data['late_minutes'] > 0) {
                $employee_late_returns++;
                $total_late_returns++;
            }
            $total_break_duration += $data['break_duration'];
        }

        if ($employee_breaks > 0) {
            $employees_with_breaks++;
            $total_break_instances += $employee_breaks;
            echo "- $employee_name: $employee_breaks days with breaks";

            if ($total_break_duration > 0) {
                echo " (Total break time: " . format_hours_to_human($total_break_duration) . ")";
            }

            if ($employee_late_returns > 0) {
                echo " ($employee_late_returns late returns)";
            }
            echo "\n";
        }
    }

    if ($employees_with_breaks == 0) {
        echo "- No break data available for this department\n";
    } else {
        echo "\nDepartment Summary: $employees_with_breaks employees took breaks, $total_break_instances total break instances\n";
    }

    // Display late returns after breaks
    echo "\nLate Returns After Breaks:\n";

    if (!empty($late_returns)) {
        foreach ($late_returns as $late) {
            echo "- " . $late['employee'] . " (" . $late['date'] . "): " . number_format($late['late_minutes'], 1) . " min late after break ending at " . $late['break_end'] . "\n";
        }
        echo "\nTotal late returns: " . count($late_returns) . " instances\n";
    } else {
        echo "- No late returns after breaks\n";
    }

    echo "\n";
}
?>
