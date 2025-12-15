<?php
require_once 'functions.php';

$technicians = [
    'Yawson Evans(TECHNICIAN)',
    'Nyarko Stephen Kwakye(Plumbing)',
    'Sarpong Eric(Plumbing)',
    'Amankwaa Maxwell',
    'Boadu Emmanuel'
];

$technicianDeptId = null;
$departments = getDepartments();
foreach ($departments as $dept) {
    if ($dept['name'] === 'Technicians') {
        $technicianDeptId = $dept['id'];
        break;
    }
}

if (!$technicianDeptId) {
    echo "Technicians department not found.\n";
    exit(1);
}

echo "Adding technicians to Technicians department:\n";
foreach ($technicians as $name) {
    $result = addEmployee($name, $technicianDeptId);
    if ($result) {
        echo "Added: $name\n";
    } else {
        echo "Failed to add: $name (might already exist)\n";
    }
}

echo "\nDone.\n";
?>
