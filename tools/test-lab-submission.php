<?php
declare(strict_types=1);

// Run with PHP CLI and the local XAMPP development database server.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
foreach (['records', 'clinical', 'scans', 'security'] as $module) {
    require_once $root . '/app/' . $module . '.php';
}
require_once $root . '/tools/migrate.php';

function check_lab(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "[PASS] $label\n";
}

$name = 'test_labs_' . bin2hex(random_bytes(6));
$db = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    foreach (['install', 'demo'] as $file) {
        $sql = file_get_contents("$root/database/$file.sql");
        $db->exec(str_replace('deped_medical_v2', $name, $sql));
    }
    check_lab($db->query('SELECT DATABASE()')->fetchColumn() === $name, 'Isolated sample database');
    run_portal_migrations($db, $root . '/database/migrations');
    $scan = ['key' => 'fixture.pdf', 'name' => 'fixture.pdf', 'mime' => 'application/pdf', 'hash' => hash('sha256', 'lab')];
    $fields = ['ape_year' => 2026, 'report_date' => '2026-11-26', 'laboratory' => 'Practice Lab', 'report_no' => 'ABC'];
    $ocr = sample_draft();
    $ocr['results'][0]['review_reasons'] = ['Uncertain characters'];
    $received = static fn() => (int)array_column(ape_list($db, 2026, ''), 'labs_received', 'id')[1];
    $before = $received();
    $id = create_report($db, 1, 2026, 3, $scan, $ocr, 'laboratory', true);
    $draft = report_by_id($db, $id, 3);
    check_lab($draft['review_status'] === 'employee_draft' && count(employee_lab_drafts($db, 1, 3)) === 1,
        'Employee scan is an unsent draft');
    check_lab(!report_by_id($db, $id) && !report_by_id($db, $id, 5) && !employee_lab_drafts($db, 2, 3)
        && !can_edit_employee_lab($draft, 2, 3) && !can_edit_employee_lab($draft, 1, 5), 'Uploader and employee must both match');
    check_lab(!in_array($id, array_column(report_list($db), 'id'))
        && !in_array($id, array_column(diagnostic_reports_by_type($db, 'laboratory', 1), 'id'))
        && $received() === $before && !clinic_lab_notifications($db, 1), 'Draft hidden from clinic, diagnostics, APE counts and notifications');
    $_POST = ['test_name' => ['Glucose'], 'result_value' => ['90'], 'unit' => ['mg/dL'],
        'original_row' => ['1'], 'review_reasons' => ['["forged"]']];
    $tests = submitted_tests($draft['results']);
    validate_report_tests($tests, false);
    check_lab($tests[0]['review_reasons'] === ['Uncertain characters', 'Employee entry'], 'Server preserves OCR flags and marks employee edits');
    save_employee_lab($db, $draft, 1, 3, 0, 'save', $fields, $tests);
    $draft = report_by_id($db, $id, 3);
    check_lab($draft['results'][0]['result_value'] === '90' && !clinic_lab_notifications($db, 1), 'Save draft stays private');
    save_employee_lab($db, $draft, 1, 3, 1, 'submit', $fields, $tests);
    $pending = report_by_id($db, $id);
    check_lab($pending['review_status'] === 'needs_review' && $received() === $before + 1
        && !employee_lab_drafts($db, 1, 3) && !empty(clinic_lab_notifications($db, 1))
        && !empty(clinic_lab_notifications($db, 2)), 'Submission enters clinic queue and notifies nurse and doctor');
    try {
        save_employee_lab($db, $draft, 1, 3, 1, 'submit', $fields, $tests);
        throw new RuntimeException('Repeated submit accepted');
    } catch (LogicException) {
        check_lab((int)report_by_id($db, $id)['edit_version'] === 2, 'Repeated submit rejected');
    }
    $tests[0]['result_value'] = '96';
    save_employee_lab($db, $pending, 1, 3, 2, 'correct', $fields, $tests);
    $pending = report_by_id($db, $id);
    $alerts = clinic_lab_notifications($db, 1);
    check_lab(count($alerts) === 1 && $alerts[0]['event_name'] === 'employee_corrected'
        && $pending['source_hash'] === $scan['hash'] && $pending['results'][0]['result_value'] === '96',
        'Corrections retain the scan and update one notification');
    $fields += ['review_message' => '', 'document_type' => 'laboratory'];
    save_report($db, $id, 3, $fields, $tests, 1, false);
    try {
        save_employee_lab($db, $pending, 1, 3, 3, 'correct', $fields, []);
        throw new RuntimeException('Stale correction accepted');
    } catch (LogicException) {
        check_lab(!can_edit_employee_lab(report_by_id($db, $id), 1, 3), 'Clinic edit prevents stale and subsequent employee edits');
    }
    save_report($db, $id, 4, $fields, $tests, 2, true);
    check_lab(!clinic_lab_notifications($db, 1) && !can_edit_employee_lab(report_by_id($db, $id), 1, 3), 'Approval clears alerts and locks readings');
    $scan['hash'] = hash('sha256', 'old');
    $legacy = create_report($db, 1, 2026, 3, $scan, $ocr, 'laboratory');
    check_lab(can_edit_employee_lab(report_by_id($db, $legacy), 1, 3) && (int)clinic_lab_notifications($db, 1)[0]['id'] === $legacy,
        'Earlier employee uploads remain pending and correctable');
    $scan['hash'] = hash('sha256', 'imaging');
    $imaging = create_report($db, 1, 2026, 3, $scan, $ocr, 'xray', true);
    check_lab(report_by_id($db, $imaging)['review_status'] === 'needs_review'
        && !can_edit_employee_lab(report_by_id($db, $imaging), 1, 3), 'Imaging still goes directly to clinic review');
} finally {
    $db->exec("DROP DATABASE `$name`");
}
