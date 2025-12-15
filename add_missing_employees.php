<?php
require_once 'database.php';

$conn = getDBConnection();

// Security department employees
$securityEmployees = [
    'Kofi Mensah',
    'Ama Boateng',
    'Yaw Asante',
    'Akua Osei',
    'Kwame Nkrumah',
    'Efua Sutherland',
    'Kojo Asamoah',
    'Adwoa Mensah',
    'Kwadwo Nkrumah',
    'Abena Ofori'
];

// General Supervisors and Technicians
$supervisorTechEmployees = [
    'Supervisor John Doe',
    'Supervisor Jane Smith',
    'Technician Mike Johnson',
    'Technician Sarah Wilson',
    'Supervisor Bob Brown',
    'Technician Alice Davis',
    'Supervisor Charlie Miller',
    'Technician Diana Garcia',
    'Supervisor Frank Lee',
    'Technician Grace Taylor',
    'Supervisor Henry Anderson',
    'Technician Irene Thomas',
    'Supervisor Jack Jackson',
    'Technician Karen White',
    'Supervisor Larry Harris'
];

// Medicine department
$medicineEmployees = [
    'Dr. Michael Johnson',
    'Nurse Sarah Davis',
    'Dr. Robert Wilson',
    'Pharmacist Emily Brown',
    'Dr. Lisa Garcia',
    'Nurse David Miller',
    'Dr. James Anderson',
    'Nurse Jennifer Thomas'
];

// Kitchen department
$kitchenEmployees = [
    'Chef Anna Martinez',
    'Cook Robert Davis',
    'Chef Maria Rodriguez',
    'Cook James Wilson',
    'Chef Linda Thompson',
    'Cook David Garcia',
    'Chef Patricia Johnson',
    'Cook Christopher Lee'
];

// Concentrate department
$concentrateEmployees = [
    'Operator Lisa Chen',
    'Operator Mark Thompson',
    'Operator Jennifer Wu',
    'Operator David Kim',
    'Operator Sarah Patel',
    'Operator Michael Rodriguez',
    'Operator Emily Johnson'
];

// Sanitation department
$sanitationEmployees = [
    'Cleaner Thomas Brown',
    'Cleaner Mary Davis',
    'Cleaner Robert Wilson',
    'Cleaner Linda Johnson',
    'Cleaner James Miller',
    'Cleaner Patricia Garcia',
    'Cleaner Christopher Lee',
    'Cleaner Barbara Harris'
];

// Technicians department
$techniciansEmployees = [
    'Tech Paul Anderson',
    'Tech Karen White',
    'Tech Steven Martin',
    'Tech Nancy Thompson',
    'Tech Kevin Garcia',
    'Tech Donna Robinson',
    'Tech Brian Clark',
    'Tech Cynthia Lewis'
];

// Filling Line 2
$fillingLine2Employees = [
    'Filler Mary Johnson',
    'Filler Robert Davis',
    'Filler Linda Wilson',
    'Filler James Brown',
    'Filler Patricia Miller',
    'Filler Michael Garcia',
    'Filler Jennifer Lee'
];

// Filling Line 3
$fillingLine3Employees = [
    'Filling Operator Joe Smith',
    'Filling Operator Anna Davis',
    'Filling Operator Mark Wilson',
    'Filling Operator Sarah Brown',
    'Filling Operator David Miller',
    'Filling Operator Lisa Garcia'
];

// Function to insert employees for a department
function insertEmployees($conn, $departmentName, $employees) {
    $deptQuery = "SELECT id FROM departments WHERE name = ?";
    $stmt = $conn->prepare($deptQuery);
    $stmt->bind_param("s", $departmentName);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $dept = $result->fetch_assoc();
        $deptId = $dept['id'];

        $insertQuery = "INSERT IGNORE INTO employees (name, department_id) VALUES (?, ?)";
        $insertStmt = $conn->prepare($insertQuery);

        foreach ($employees as $employee) {
            $insertStmt->bind_param("si", $employee, $deptId);
            $insertStmt->execute();
        }

        $insertStmt->close();
        echo "Added " . count($employees) . " employees to $departmentName<br>";
    } else {
        echo "Department $departmentName not found<br>";
    }

    $stmt->close();
}

// Insert all employees
insertEmployees($conn, 'Security', $securityEmployees);
insertEmployees($conn, 'General Supervisors and Technicians', $supervisorTechEmployees);
insertEmployees($conn, 'Medicine', $medicineEmployees);
insertEmployees($conn, 'Kitchen', $kitchenEmployees);
insertEmployees($conn, 'Concentrate', $concentrateEmployees);
insertEmployees($conn, 'Sanitation', $sanitationEmployees);
insertEmployees($conn, 'Technicians', $techniciansEmployees);
insertEmployees($conn, 'Filling Line 2', $fillingLine2Employees);
insertEmployees($conn, 'Filling Line 3', $fillingLine3Employees);

$conn->close();

echo "<br>All missing employees have been added to the database successfully!";
echo "<br><a href='index.php'>Return to Attendance Tracker</a>";
?>
