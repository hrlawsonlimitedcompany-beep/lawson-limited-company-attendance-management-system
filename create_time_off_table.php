<?php
require_once 'config/database.php';

try {
    // Create time_off_requests table
    $sql = "CREATE TABLE IF NOT EXISTS time_off_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        type ENUM('vacation', 'sick', 'personal', 'maternity', 'paternity', 'other') NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        approved_by INT NULL,
        approved_at TIMESTAMP NULL,
        reason TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
        FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
    )";

    $pdo->exec($sql);
    echo "time_off_requests table created successfully.\n";

    // Create leave_balances table for tracking balances
    $sql2 = "CREATE TABLE IF NOT EXISTS leave_balances (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        year INT NOT NULL,
        vacation_days DECIMAL(5,2) DEFAULT 25.00,
        sick_days DECIMAL(5,2) DEFAULT 10.00,
        personal_days DECIMAL(5,2) DEFAULT 5.00,
        maternity_days DECIMAL(5,2) DEFAULT 0.00,
        paternity_days DECIMAL(5,2) DEFAULT 0.00,
        used_vacation DECIMAL(5,2) DEFAULT 0.00,
        used_sick DECIMAL(5,2) DEFAULT 0.00,
        used_personal DECIMAL(5,2) DEFAULT 0.00,
        used_maternity DECIMAL(5,2) DEFAULT 0.00,
        used_paternity DECIMAL(5,2) DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
        UNIQUE KEY unique_employee_year (employee_id, year)
    )";

    $pdo->exec($sql2);
    echo "leave_balances table created successfully.\n";

    // Insert default balances for current year for all employees
    $currentYear = date('Y');
    $stmt = $pdo->query("SELECT id FROM employees");
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($employees as $employee) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO leave_balances (employee_id, year) VALUES (?, ?)");
        $stmt->execute([$employee['id'], $currentYear]);
    }

    echo "Default leave balances inserted for all employees.\n";

} catch (PDOException $e) {
    echo "Error creating tables: " . $e->getMessage() . "\n";
}
?>
