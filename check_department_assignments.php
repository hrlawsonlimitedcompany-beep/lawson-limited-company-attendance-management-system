<?php
require_once 'config/database.php';

$shiftId = 9; // The shift ID we want to unassign

echo "Departments currently assigned to shift ID $shiftId:\n\n";

// Get department assignments for this shift
$stmt = $pdo->prepare("
    SELECT ds.*, d.name as department_name, s.name as shift_name
    FROM department_shifts ds
    JOIN departments d ON ds.department_id = d.id
    JOIN shifts s ON ds.shift_id = s.id
    WHERE ds.shift_id = ?
    ORDER BY ds.week_number, d.name
");
$stmt->execute([$shiftId]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($assignments)) {
    echo "No departments are currently assigned to this shift.\n";
} else {
    foreach ($assignments as $assignment) {
        echo "Department: {$assignment['department_name']} (ID: {$assignment['department_id']})\n";
        echo "Week: {$assignment['week_number']}\n";
        echo "Shift: {$assignment['shift_name']}\n";
        echo "---\n";
    }
}
?>
