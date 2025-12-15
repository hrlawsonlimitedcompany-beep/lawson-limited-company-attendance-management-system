<?php
require_once 'config/database.php';

try {
    // Create notification_preferences table
    $sql = "
        CREATE TABLE IF NOT EXISTS notification_preferences (
            user_id INT PRIMARY KEY,
            late_checkin_email BOOLEAN DEFAULT 1,
            late_checkin_sms BOOLEAN DEFAULT 0,
            shift_change_email BOOLEAN DEFAULT 1,
            shift_change_sms BOOLEAN DEFAULT 0,
            absence_email BOOLEAN DEFAULT 1,
            absence_sms BOOLEAN DEFAULT 0,
            time_off_approval_email BOOLEAN DEFAULT 1,
            time_off_approval_sms BOOLEAN DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";

    $pdo->exec($sql);
    echo "notification_preferences table created successfully.\n";

} catch (PDOException $e) {
    echo "Error creating notification_preferences table: " . $e->getMessage() . "\n";
}
?>
