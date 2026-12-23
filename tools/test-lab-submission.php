<?php
declare(strict_types=1);

// Run with PHP CLI and the local XAMPP development database server.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
foreach (['records', 'clinical', 'scans', 'security', 'clinical_flags', 'ui'] as $module) {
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
    $nurse = row($db, 'SELECT * FROM accounts WHERE id = 1');
    $doctor = row($db, 'SELECT * FROM accounts WHERE id = 2');
    $employee = row($db, 'SELECT * FROM accounts WHERE id = 3');
    $other = row($db, 'SELECT * FROM accounts WHERE id = 5');
    $feed = lab_notification_feed($db, $nurse, 'clinic');
    check_lab($feed['unread'] === 1 && lab_notification_feed($db, $nurse, 'clinic', $feed['latest'])['unread'] === 0
        && lab_notification_feed($db, $doctor, 'clinic')['unread'] === 1, 'Notification read status is per staff member');
    $record = report_by_id($db, $legacy);
    check_lab(!can_return_lab($record, $employee) && !can_return_lab($record, array_replace($doctor, ['employee_id' => 1])),
        'Employees and self-reviewers cannot return their own report');
    check_lab(lab_progress($db, $record)['stage'] === 'submitted', 'Opening a scan does not start review');
    change_lab_review($db, $legacy, 0, $nurse, 'start_review');
    $reviewer = lab_notification_feed($db, $employee, 'employee')['items'][0];
    check_lab($reviewer['name'] === 'Celia Navarro' && $reviewer['reviewerRole'] === 'Nurse'
        && $feed['items'][0]['reviewerRole'] === null, 'Employee alerts identify the nurse and clinic alerts omit reviewer titles');
    $record = report_by_id($db, $legacy);
    check_lab(lab_progress($db, $record)['stage'] === 'review' && !can_edit_employee_lab($record, 1, 3),
        'Explicit review starts tracking and pauses employee edits');
    foreach ([[0, 'Stale message'], [1, ' '], [1, str_repeat('a', 601)]] as [$version, $instructions]) {
        try {
            change_lab_review($db, $legacy, $version, $doctor, 'return_lab', $instructions);
            throw new RuntimeException('Invalid correction request accepted');
        } catch (LogicException) {
            check_lab(report_by_id($db, $legacy)['review_status'] === 'needs_review', 'Stale or invalid return rejected');
        }
    }
    $note = 'Check the printed decimal mark.';
    change_lab_review($db, $legacy, 1, $doctor, 'return_lab', $note);
    $returned = report_by_id($db, $legacy);
    check_lab(lab_progress($db, $returned)['stage'] === 'returned' && $returned['review_message'] === $note
        && !clinic_lab_notifications($db, 1) && !can_retry_ocr($returned) && can_edit_employee_lab($returned, 1, 3),
        'Returned report leaves pending queue and opens only for uploader corrections');
    $notice = lab_notification_feed($db, $employee, 'employee');
    check_lab($notice['items'][0]['label'] === 'Corrections requested' && !str_contains(json_encode($notice), $note)
        && !lab_notification_feed($db, $other, 'employee')['items'], 'Correction instructions stay out of the feed and other accounts');
    try {
        save_report($db, $legacy, 2, $fields, $tests, 2, true);
        throw new RuntimeException('Returned report approved before resubmission');
    } catch (LogicException) {
        check_lab(report_by_id($db, $legacy)['review_status'] === 'returned', 'Approval waits for resubmission');
    }
    save_employee_lab($db, $returned, 1, 3, 2, 'resubmit', $fields, $tests);
    $resent = report_by_id($db, $legacy);
    check_lab(can_edit_employee_lab($resent, 1, 3) && $resent['source_hash'] === $scan['hash'] && $resent['review_message'] === ''
        && lab_progress($db, $resent)['stage'] === 'submitted' && lab_notification_feed($db, $nurse, 'clinic')['unread'] === 1,
        'Resubmission retains original, resets progress and reopens one clinic notification');
    save_report($db, $legacy, 3, $fields, $tests, 2, true);
    check_lab(lab_progress($db, report_by_id($db, $legacy))['stage'] === 'approved'
        && lab_notification_feed($db, $employee, 'employee')['items'][0]['label'] === 'Lab report approved',
        'Employee receives approval update');
    save_report_interpretation($db, $legacy, 'Fixture interpretation', 2);
    check_lab(lab_notification_feed($db, $employee, 'employee')['items'][0]['label'] === 'Lab report approved',
        'An interpretation after approval does not restart review');
    $avatarKey = 'av_' . str_repeat('a', 24) . '.jpg';
    execute($db, 'UPDATE accounts SET avatar_key = ? WHERE id = 3', [$avatarKey]);
    execute($db, 'UPDATE employees SET office = ? WHERE id = 2', ['Admin – Cash Section']);
    for ($i = 0; $i < 25; $i++) {
        $scan['hash'] = hash('sha256', "notify-$i");
        $owner = $i === 23 ? 5 : 3;
        $reportId = create_report($db, $owner === 5 ? 2 : 1, 2026, $owner, $scan, $ocr, 'laboratory');
        if ($i === 1 || $i === 2) {
            record_event($db, $owner, 'report', $reportId, $i === 1 ? 'employee_corrected' : 'employee_resubmitted');
        }
    }
    $first = lab_notification_feed($db, $nurse, 'clinic');
    check_lab($first['total'] === 25 && $first['unread'] === 25 && count($first['items']) === 20 && $first['more'],
        'Unread and total counts cover the entire inbox');
    $sender = $first['items'][0];
    check_lab($sender['name'] === 'Mara Santos' && $sender['division'] === 'Curriculum Implementation Division'
        && $sender['avatar'] === '?page=avatar&id=3&v=aaaaaaaaaa' && !str_contains(json_encode($first), $avatarKey),
        'Notifications use the linked sender photo URL and omit the private storage key');
    $fallback = $first['items'][1];
    check_lab($fallback['division'] === 'Administrative Division' && $fallback['avatar'] === null
        && $fallback['initials'] === 'NF', 'Office sections use parent division and absent photos use initials');
    $cursor = $first['items'][19]['event'];
    $older = lab_notification_feed($db, $nurse, 'clinic', 0, $cursor);
    $combined = array_merge($first['items'], $older['items']);
    check_lab(!$older['more'] && count(array_unique(array_column($combined, 'id'))) === 25,
        'Loading more notifications keeps one row per report');
    $fixes = lab_notification_feed($db, $nurse, 'clinic', 0, $cursor, 'corrections');
    check_lab(array_column($fixes['items'], 'badge') === ['Resubmitted', 'Corrections sent'],
        'Correction filter also finds resubmissions on older pages');
    $oldRead = lab_notification_feed($db, $nurse, 'clinic', $first['latest']);
    check_lab($oldRead['unread'] === 0 && !lab_notification_feed($db, $nurse, 'clinic', 0, $cursor, 'unread')['items']
        && lab_notification_feed($db, $doctor, 'clinic')['unread'] === 25, 'Mark all read covers older pages for only one viewer');
    $personal = lab_notification_feed($db, $employee, 'employee');
    check_lab($personal['items'][0]['name'] === 'Adrian Mercado' && $personal['items'][0]['reviewerRole'] === 'Doctor'
        && $personal['items'][0]['type'] === 'approved'
        && !str_contains(json_encode($personal), 'Nico Flores'), 'My Health shows the reviewing clinician and omits other employees');
    $reading = ['test_name' => 'Example', 'result_value' => '265', 'unit' => 'mmol/L', 'reference_range' => '0-4.1mmolL'];
    $checks = lab_scan_checks($reading);
    check_lab(isset($checks['unit'], $checks['value']) && $reading['result_value'] === '265',
        'Possible missing decimal and differing printed units flagged without editing');
    check_lab(!lab_scan_checks(array_replace($reading, ['result_value' => '2.65', 'reference_range' => '0-4.1 mmol/L']))
        && !lab_scan_checks(['test_name' => 'pH', 'result_value' => '6'])
        && isset(lab_scan_checks(['test_name' => 'Test', 'result_value' => '5'])['unit'])
        && isset(lab_scan_checks(['test_name' => 'Test', 'result_value' => '5', 'reference_range' => '3.9-64mmol'])['reference']),
        'Unit and range prompts distinguish expected formats and suspicious intervals');
    $scan['hash'] = hash('sha256', 'imaging');
    $imaging = create_report($db, 1, 2026, 3, $scan, $ocr, 'xray', true);
    check_lab(report_by_id($db, $imaging)['review_status'] === 'needs_review'
        && !can_edit_employee_lab(report_by_id($db, $imaging), 1, 3), 'Imaging still goes directly to clinic review');
} finally {
    $db->exec("DROP DATABASE `$name`");
}
