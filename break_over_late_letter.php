// Output as PDF or HTML
if (isset($_GET['pdf'])) {
    // Start output buffering to prevent any output before PDF
    ob_start();

    session_start();
    require_once 'functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get parameters
$employeeId = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

if (!$employeeId || !$date) {
    die('Invalid parameters');
}

// Get employee details
$employee = getEmployeeById($employeeId);
if (!$employee) {
    die('Employee not found');
}

// Get attendance data
$year = date('Y', strtotime($date));
$month = date('n', strtotime($date));
$attendance = getAttendance($employeeId, $year, $month);
$dayData = $attendance[$date] ?? [];

if (empty($dayData['break_late_minutes']) || $dayData['break_late_minutes'] <= 0) {
    die('No break late minutes found for this date');
}

// Get department info
$department = getDepartmentById($employee['department_id']);

// Calculate return time
$breakEndTime = strtotime($dayData['break_end']);
$scheduledReturn = strtotime($dayData['break_end']); // Assuming break_end is the scheduled return time
$actualReturn = $breakEndTime;
$lateMinutes = $dayData['break_late_minutes'];

// Format dates
$currentDate = date('d F Y');
$queryDate = date('l, d F Y', strtotime($date));
$returnTime = date('H:i A', $actualReturn);
$scheduledTime = date('H:i A', $scheduledReturn);
$responseDeadline = date('l, d F Y', strtotime($date . ' +1 day'));

// Letter content template
$letterContent = "
MEMO

From: 	Human Resource Department					Date: {$currentDate}

To: 	{$employee['name']}

INFO:	Administrative Manager
	Production Manager
	General Supervisor

Subject:  QUERY

Consistent punctuality is crucial for the smooth operation of our team and the overall productivity of the company. Your late arrival disrupted workflow and impacted the tasks of your colleagues.
This note is to address your lateness to work on {$queryDate}. You are aware of reporting time and you deliberately reported to work late.
You are to explain in writing why disciplinary action shouldn’t be taken against you for deliberate reporting to work late on {$queryDate}.

Your response is to reach this department not later than {$responseDeadline} at exactly 9:00AM.
Lateness in submission will not be tolerated, and failure to respond will result in appropriate sanction

Thank you for your attention to this matter. I look forward to your prompt response.

DRAFTER'S NAME

DANSO ARCHIBALD	APPT

HR MANAGER		SIGNATURE

			…………………….
";

// Output as PDF or HTML
if (isset($_GET['pdf'])) {
    // Generate PDF
    require_once 'lib/tcpdf/tcpdf.php';

    $pdf = new TCPDF();
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 12);
    $pdf->MultiCell(0, 10, $letterContent);

    ob_clean();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="break_over_late_letter_' . $employeeId . '_' . $date . '.pdf"');
    $pdf->Output();
    exit;
} else {
    // Display as HTML
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Break Over Late Letter</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            .letter { white-space: pre-line; line-height: 1.6; }
            .header { text-align: center; margin-bottom: 20px; }
            .button { padding: 10px 20px; background-color: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; margin: 10px; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>Break Over Late Letter</h1>
            <button class="button" onclick="window.print()">Print Letter</button>
            <a href="?employee_id=<?php echo $employeeId; ?>&date=<?php echo $date; ?>&pdf=1" class="button">Download PDF</a>
        </div>
        <div class="letter"><?php echo htmlspecialchars($letterContent); ?></div>
    </body>
    </html>
    <?php
}
?>
