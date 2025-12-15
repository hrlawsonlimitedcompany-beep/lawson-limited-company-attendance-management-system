<?php
require_once 'config/database.php';

$shiftId = 9; // The shift ID we want to unassign

echo "Unassigning shift ID $shiftId from all departments...\n\n";

// Delete all department assignments for this shift
$stmt = $pdo->prepare("DELETE FROM department_shifts WHERE shift_id = ?");
$result = $stmt->execute([$shiftId]);

if ($result) {
    $deletedCount = $stmt->rowCount();
    echo "Successfully unassigned shift from $deletedCount department(s).\n";
} else {
    echo "Error: Failed to unassign shift from departments.\n";
}

// Verify the unassignment
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM department_shifts WHERE shift_id = ?");
$stmt->execute([$shiftId]);
$remainingCount = $stmt->fetch()['count'];

echo "\nRemaining department assignments for shift ID $shiftId: $remainingCount\n";

if ($remainingCount == 0) {
    echo "Shift is now unassigned from all departments and can be deleted.\n";
}
?>
