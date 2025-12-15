# Moves likely-unused project files into a timestamped trash folder
# Usage: run from project root with PowerShell

$root = Split-Path -Parent $MyInvocation.MyCommand.Definition
Set-Location $root

$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$trash = Join-Path $root "trash_removed_$timestamp"
New-Item -ItemType Directory -Path $trash -Force | Out-Null

# List of specific files (relative to project root) to move
$files = @(
    # test PHP scripts
    'test_time_off_attendance.php',
    'test_simple_pdf.php',
    'test_search.php',
    'test_raw_times.php',
    'test_query.php',
    'test_queries.php',
    'test_pdf_content.php',
    'test_overtime.php',
    'test_notification.php',
    'test_login.php',
    'test_generate_pdf.php',
    'test_full_integration.php',
    'test_fixed_shifts.php',
    'test_evening_shift.php',
    'test_department_pdf.php',
    'test_delete_shift.php',
    'test_db_connection.php',
    'test_dashboard_load.php',
    'test_dashboard_access.php',
    'test_dashboard.php',
    'test_daily_absentees.php',
    'test_connection_generate_pdf.php',
    'test_checkout.php',
    'test_checkin.php',
    'test_assign_shift.php',

    # debug scripts
    'debug_reports_permissions.php',
    'debug_permissions.php',
    'debug_generate_pdf.php',
    'debug_employees.php',
    'debug_department_html.php',
    'debug_department_3.php',

    # misc
    'test_raw_times.html',
    'test_modal.html',
    'phpmailer.zip',
    'test_output.txt',
    'temp_check.php',
    'final_debug.php'
)

foreach ($rel in $files) {
    $src = Join-Path $root $rel
    if (Test-Path $src) {
        Write-Output "Moving: $rel"
        try {
            Move-Item -Path $src -Destination $trash -Force -ErrorAction Stop
        } catch {
            $msg = $_.Exception.Message
            Write-Warning ("Failed to move {0}: {1}" -f $rel, $msg)
        }
    } else {
        Write-Output "Not found (skipping): $rel"
    }
}

# Move empty helper directories if present (docs, tests)
$dirs = @('docs','tests')
foreach ($d in $dirs) {
    $full = Join-Path $root $d
    if (Test-Path $full) {
        # If directory is empty or only contains README-like files, move it
        $children = Get-ChildItem -Path $full -Force -ErrorAction SilentlyContinue
        if ($children.Count -eq 0) {
            Write-Output "Moving empty dir: $d"
            Move-Item -Path $full -Destination $trash -Force
        } else {
            Write-Output "Directory not empty, leaving in place: $d"
        }
    }
}

Write-Output "Done. Files moved to: $trash"