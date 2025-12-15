<?php
require_once 'config/database.php';

$shifts = [
    [1, 'Morning Shift', '06:00:00', '14:00:00'],
    [4, 'Evening Shift', '21:00:00', '05:00:00'],
    [6, 'Fixed Morning 6am-2:30pm', '06:00:00', '14:30:00'],
    [7, 'Fixed Morning 6am-5pm', '06:00:00', '17:00:00'],
    [8, 'Afternoon Shift', '14:00:00', '21:00:00']
];

foreach ($shifts as $shift) {
    $stmt = $pdo->prepare('INSERT IGNORE INTO shifts (id, name, start_time, end_time) VALUES (?, ?, ?, ?)');
    $stmt->execute($shift);
}

echo 'Shifts inserted successfully.';
?>
