<?php
require_once 'config/database.php';

$shiftId = 9; // The shift ID the user is trying to delete

echo "Checking assignments for shift ID: $shiftId\n\n";

// Check department assignments
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM department_shifts WHERE shift_id = ?");
$stmt->execute([$shiftId]);
$deptCount = $stmt->fetch()['count'];

echo "Department assignments: $deptCount\n";

// Check attendance records
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM attendance WHERE shift_id = ?");
$stmt->execute([$shiftId]);
$attendCount = $stmt->fetch()['count'];

echo "Attendance records: $attendCount\n";

if ($deptCount > 0 || $attendCount > 0) {
    echo "\nShift cannot be deleted because it is still in use.\n";
    if ($deptCount > 0) {
        echo "- Assigned to $deptCount department(s)\n";
    }
    if ($attendCount > 0) {
        echo "- Used in $attendCount attendance record(s)\n";
    }
} else {
    echo "\nShift can be safely deleted.\n";
}
?>
