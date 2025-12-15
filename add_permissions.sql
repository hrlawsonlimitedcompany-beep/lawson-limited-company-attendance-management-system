-- Add permission data for testing
-- Run this in phpMyAdmin or MySQL command line

-- First, let's see what employees we have
SELECT id, name FROM employees LIMIT 5;

-- Add permission records for today
-- Replace the employee_id values with actual IDs from your database

INSERT INTO attendance (employee_id, date, present, remark) VALUES
(1, CURDATE(), 0, 'Permission - personal leave'),
(2, CURDATE(), 0, 'Permission - medical appointment'),
(3, CURDATE(), 0, 'Permit for meeting'),
(4, CURDATE(), 0, 'Leave for doctor visit'),
(5, CURDATE(), 0, 'Absent with permission - urgent matter')
ON DUPLICATE KEY UPDATE
present = VALUES(present),
remark = VALUES(remark);

-- Check what we added
SELECT
    a.date,
    e.name as employee_name,
    d.name as department_name,
    a.present,
    a.remark
FROM attendance a
JOIN employees e ON a.employee_id = e.id
JOIN departments d ON e.department_id = d.id
WHERE a.date = CURDATE()
AND a.present = 0
AND (
    LOWER(a.remark) LIKE '%permission%' OR
    LOWER(a.remark) LIKE '%permit%' OR
    LOWER(a.remark) LIKE '%leave%' OR
    LOWER(a.remark) LIKE '%absent%'
)
ORDER BY d.name, e.name;
