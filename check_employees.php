<?php
require_once 'functions.php';

echo "Checking employees in each department:\n\n";

$departments = getDepartments();
foreach($departments as $dept) {
    $emps = getEmployeesByDepartment($dept['id']);
    echo $dept['name'] . ': ' . count($emps) . ' employees' . PHP_EOL;
    foreach($emps as $emp) {
        echo '  - ' . $emp['name'] . PHP_EOL;
    }
    echo PHP_EOL;
}
?>
