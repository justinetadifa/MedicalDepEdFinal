<?php
declare(strict_types=1);

/**
 * Automated Integration & Regression Suite for:
 * - Daily BP Round vs. Visit BP findings superseding fix (blood_pressure metric key)
 * - ICT Security & RA 10173 Audit Console queries & lockout unlock
 * - Employee RA 10173 Record Access Log scoping
 * - Official Printable APE Health Profile access control & audit logging
 *
 * Usage: php tools/test-privacy-operations.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
foreach (['Database', 'security', 'crypto', 'mailer', 'records', 'audit', 'clinical', 'clinical_policy', 'clinical_flags', 'consultations', 'auth'] as $mod) {
    require_once $root . '/app/' . $mod . '.php';
}
$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}
date_default_timezone_set($config['timezone']);

$db = Database::getInstance($config);
$passed = 0;
$failed = 0;

function check_case(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

$mara = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0147'");
$nico = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0221'");
$maraAcc = row($db, "SELECT * FROM accounts WHERE email = 'personnel@example.test'");
$nurseAcc = row($db, "SELECT * FROM accounts WHERE email = 'nurse@example.test'");
$ictAcc = row($db, "SELECT * FROM accounts WHERE email = 'ict@example.test'");

check_case('Demo fixtures (Mara, Nico, Nurse, ICT) exist', (bool)($mara && $nico && $maraAcc && $nurseAcc && $ictAcc));
if (!$mara || !$nico || !$maraAcc || !$nurseAcc || !$ictAcc) {
    exit(1);
}

// --- 1. Daily BP Round metric_key consistency & superseding fix ---
$vEval = evaluate_visit_vitals([
    'id' => 999,
    'employee_id' => (int)$mara['id'],
    'visit_date' => '2026-01-10',
    'systolic' => 122,
    'diastolic' => 80,
], $mara);
check_case('evaluate_visit_vitals() emits canonical metric_key blood_pressure', ($vEval[0]['metric_key'] ?? '') === 'blood_pressure');

$bpSymptoms = checkin_symptoms_for_finding($vEval[0]);
$bpSymCodes = array_column($bpSymptoms, 'code');
check_case('checkin_symptoms_for_finding() loads BP-specific symptoms for blood_pressure', in_array('mild_headache', $bpSymCodes, true) && in_array('severe_headache_vision', $bpSymCodes, true));

// Test live DB superseding inside a rolled-back transaction so demo data stays spotless!
$db->beginTransaction();
try {
    // Isolate Mara's vitals/visits inside this transaction.
    execute($db, 'DELETE FROM vital_readings WHERE employee_id = ?', [(int)$mara['id']]);
    execute($db, 'DELETE FROM visits WHERE employee_id = ?', [(int)$mara['id']]);

    // Insert an older Clinic Visit BP (2026-01-10, 122/80)
    execute(
        $db,
        'INSERT INTO visits (employee_id, visit_date, reason, systolic, diastolic, created_by) VALUES (?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], '2026-01-10', 'Routine follow-up', 122, 80, (int)$nurseAcc['id']]
    );
    $olderVisitId = (int)$db->lastInsertId();

    // Insert a newer Daily BP Round reading (2026-02-15, 136/86)
    execute(
        $db,
        'INSERT INTO vital_readings (employee_id, measured_date, measured_time, systolic, diastolic, recorded_by, source_kind)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], '2026-02-15', '09:15', 136, 86, (int)$nurseAcc['id'], 'bp_round']
    );
    $newerVitalId = (int)$db->lastInsertId();

    $findings1 = employee_latest_findings($db, $mara);
    $bpMatches1 = array_values(array_filter($findings1, static fn(array $f): bool => ($f['metric_key'] ?? '') === 'blood_pressure'));
    check_case('Exactly ONE blood_pressure finding returned (no duplicate visit+vital entries)', count($bpMatches1) === 1, 'count=' . count($bpMatches1));
    check_case(
        'Newer Daily BP Round (2026-02-15, 136/86) supersedes older Visit BP (2026-01-10, 122/80)',
        ($bpMatches1[0]['source_kind'] ?? '') === 'vital_bp'
            && ($bpMatches1[0]['value_raw'] ?? '') === '136/86'
            && ($bpMatches1[0]['panel'] ?? '') === 'Daily BP Round'
    );

    // Resolve traceable vital_bp finding for Mara (allowed) and Nico (blocked)
    $resolvedMara = find_traceable_finding($db, $mara, 'vital_bp', $newerVitalId, 'bp');
    $resolvedNico = find_traceable_finding($db, $nico, 'vital_bp', $newerVitalId, 'bp');
    check_case(
        'find_traceable_finding(vital_bp) resolves owning employee Daily BP Round cleanly',
        $resolvedMara !== null && ($resolvedMara['finding_key'] ?? '') === 'vital_bp:' . $newerVitalId && ($resolvedMara['value_raw'] ?? '') === '136/86'
    );
    check_case('find_traceable_finding(vital_bp) blocks cross-employee resolution', $resolvedNico === null);

    // Now add an even newer Clinic Visit BP (2026-03-01, 118/76) -> must NOT be overridden by older Feb 15 BP round!
    execute(
        $db,
        'INSERT INTO visits (employee_id, visit_date, reason, systolic, diastolic, created_by) VALUES (?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], '2026-03-01', 'Blood pressure check', 118, 76, (int)$nurseAcc['id']]
    );
    $findings2 = employee_latest_findings($db, $mara);
    $bpMatches2 = array_values(array_filter($findings2, static fn(array $f): bool => ($f['metric_key'] ?? '') === 'blood_pressure'));
    check_case(
        'Newer Clinic Visit BP (2026-03-01, 118/76) is preserved over older Daily BP Round (2026-02-15)',
        count($bpMatches2) === 1 && ($bpMatches2[0]['source_kind'] ?? '') === 'visit_bp' && ($bpMatches2[0]['value_raw'] ?? '') === '118/76'
    );

    // --- 2. ICT Lockout detection & Unlock flow ---
    $lockEmail = 'lockout-probe@example.test';
    $now = time();
    execute(
        $db,
        'INSERT INTO login_attempts (email, ip_hash, fail_count, first_fail_at, locked_until) VALUES (?, ?, 5, ?, ?)',
        [$lockEmail, hash('sha256', '198.51.100.77'), $now - 30, $now + 840]
    );
    $locksBefore = ict_active_lockouts($db);
    $foundLock = array_values(array_filter($locksBefore, static fn(array $l): bool => $l['email'] === $lockEmail));
    check_case(
        'ict_active_lockouts() detects actively throttled email with remaining cooldown',
        count($foundLock) === 1 && (int)$foundLock[0]['total_fails'] === 5 && (int)$foundLock[0]['remaining_minutes'] >= 1
    );

    $clearedRows = ict_unlock_login_attempts($db, $lockEmail, (int)$ictAcc['id']);
    $locksAfter = array_values(array_filter(ict_active_lockouts($db), static fn(array $l): bool => $l['email'] === $lockEmail));
    $unlockEvent = row($db, "SELECT * FROM record_events WHERE account_id = ? AND event_name = 'login_lockout_cleared' ORDER BY id DESC LIMIT 1", [(int)$ictAcc['id']]);
    check_case(
        'ict_unlock_login_attempts() clears lockout immediately and logs audit event',
        $clearedRows === 1 && count($locksAfter) === 0 && $unlockEvent !== null
    );

    // --- 3. RA 10173 ICT Audit Trail & Employee Transparency Scoping ---
    record_access_audit($db, $nurseAcc, $config, 'view_chart', 'employee', (int)$mara['id'], (int)$mara['id']);
    record_access_audit($db, $nurseAcc, $config, 'view_print_ape', 'ape_profile', 2026, (int)$mara['id']);
    record_access_audit($db, $maraAcc, $config, 'view_history', 'employee', (int)$mara['id'], (int)$mara['id']); // Self-view
    record_access_audit($db, $nurseAcc, $config, 'view_chart', 'employee', (int)$nico['id'], (int)$nico['id']); // Other employee

    $ictEntries = ict_audit_log_entries($db, ['role' => 'nurse', 'category' => 'print', 'q' => 'DEMO-0147'], 20);
    check_case(
        'ict_audit_log_entries() filters by role + category + employee ID accurately',
        count($ictEntries) >= 1 && ($ictEntries[0]['action_name'] ?? '') === 'view_print_ape'
    );
    $forbiddenClinicalKeys = ['result_value', 'diagnosis', 'clinical_assessment', 'subjective_findings', 'prescription', 'body'];
    $hasLeakedKey = false;
    foreach ($forbiddenClinicalKeys as $fk) {
        if (array_key_exists($fk, $ictEntries[0] ?? [])) {
            $hasLeakedKey = true;
        }
    }
    check_case('ICT audit entries contain strictly metadata (ZERO clinical fields)', !$hasLeakedKey);

    $maraLog = employee_record_access_log($db, (int)$mara['id'], (int)$maraAcc['id'], 20);
    $hasSelfView = false;
    $hasNicoView = false;
    $hasPrintApe = false;
    foreach ($maraLog as $ml) {
        if (($ml['actor_name'] ?? '') === $maraAcc['display_name']) {
            $hasSelfView = true;
        }
        if ((int)$ml['resource_id'] === (int)$nico['id'] && ($ml['resource_kind'] ?? '') === 'employee') {
            $hasNicoView = true;
        }
        if (($ml['action_name'] ?? '') === 'view_print_ape') {
            $hasPrintApe = true;
        }
    }
    check_case('Employee RA 10173 Record Access Log shows clinic staff accesses to own record', $hasPrintApe);
    check_case('Employee Record Access Log excludes own self-views and other employees', !$hasSelfView && !$hasNicoView);

    // --- 4. Outbound Mail Outbox Metadata Ledger ---
    execute(
        $db,
        "INSERT INTO mail_outbox_log (recipient_domain, purpose, transport, status, error_summary) VALUES ('deped.gov.ph', 'report_approved', 'smtp', 'sent', '')"
    );
    $mailSent = ict_mail_outbox_entries($db, 'sent', 10);
    $kpis = ict_audit_summary_kpis($db);
    check_case('ict_mail_outbox_entries() & KPIs reflect sent email deliveries cleanly', count($mailSent) >= 1 && (int)$kpis['mail_sent_7d'] >= 1);

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    check_case('Unexpected exception during test suite', false, $e->getMessage());
}

echo "\n=== PRIVACY & OPERATIONS SUITE SUMMARY ===\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
