<?php
require_once 'config/database.php';

try {
    // Check if time_off_requests table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'time_off_requests'");
    $timeOffExists = $stmt->fetch();

    // Check if leave_balances table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'leave_balances'");
    $leaveBalancesExists = $stmt->fetch();

    if ($timeOffExists) {
        echo "time_off_requests table exists.\n";
    } else {
        echo "time_off_requests table does not exist.\n";
    }

    if ($leaveBalancesExists) {
        echo "leave_balances table exists.\n";
    } else {
        echo "leave_balances table does not exist.\n";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
