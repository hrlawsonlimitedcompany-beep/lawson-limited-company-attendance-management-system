<?php
require_once 'config/database.php';
require_once 'functions.php';

// This script should be run as a cron job or scheduled task
// For example, run daily at midnight: 0 0 * * * php /path/to/auto_rotate_shifts.php

// Check if auto rotation is enabled
$enabled = getSystemSetting('auto_rotate_enabled', '0');
if ($enabled !== '1') {
    echo "Auto rotation is disabled. Exiting.\n";
    exit(0);
}

// Get the rotation day setting
$rotationDay = getSystemSetting('rotation_day', 'monday');

// Check if today is the rotation day
$currentDay = strtolower(date('l')); // 'monday', 'tuesday', etc.
if ($currentDay !== $rotationDay) {
    echo "Today is not the rotation day ($rotationDay). Current day: $currentDay. Exiting.\n";
    exit(0);
}

// Check if rotation has already been done this week
$lastRotationWeek = getSystemSetting('last_rotation_week', '0');
$currentWeek = getCurrentWeekNumber();

if ($lastRotationWeek == $currentWeek) {
    echo "Rotation already performed this week (week $currentWeek). Exiting.\n";
    exit(0);
}

// Perform the rotation
echo "Performing automatic shift rotation for week $currentWeek...\n";

if (rotateDepartmentShifts()) {
    // Update the last rotation week
    setSystemSetting('last_rotation_week', $currentWeek);
    echo "Shift rotation completed successfully.\n";
} else {
    echo "Error: Shift rotation failed.\n";
    exit(1);
}

echo "Auto rotation script completed.\n";
?>
