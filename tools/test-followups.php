<?php
declare(strict_types=1);

/**
 * Automated Integration & Clinical Accuracy Suite for the Clinic Follow-Up & Preventive Recall Queue.
 *
 * Usage: php tools/test-followups.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
foreach (['Database', 'security', 'crypto', 'mailer', 'records', 'audit', 'clinical', 'clinical_policy', 'clinical_flags', 'consultations', 'followups', 'auth', 'ui'] as $mod) {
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

function fu_ok(string $label, bool $cond, string $detail = ''): void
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
$alina = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0104'");
$joel = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0317'");
$nurse = row($db, "SELECT * FROM accounts WHERE email = 'nurse@example.test'");

fu_ok('Demo employees & clinic nurse fixtures exist', (bool)($mara && $nico && $alina && $joel && $nurse));
if (!$mara || !$nico || !$alina || !$joel || !$nurse) {
    exit(1);
}

$today = '2026-12-15';
$db->beginTransaction();
try {
    // Isolate test employees cleanly inside this rolled-back transaction.
    $testEmpIds = [(int)$mara['id'], (int)$nico['id'], (int)$alina['id'], (int)$joel['id']];
    $ph = implode(',', array_fill(0, count($testEmpIds), '?'));
    execute($db, "DELETE FROM consultation_messages WHERE consultation_id IN (SELECT id FROM consultations WHERE employee_id IN ($ph))", $testEmpIds);
    execute($db, "DELETE FROM consultations WHERE employee_id IN ($ph)", $testEmpIds);
    execute($db, "DELETE FROM visits WHERE employee_id IN ($ph)", $testEmpIds);
    execute($db, "DELETE FROM vital_readings WHERE employee_id IN ($ph)", $testEmpIds);
    execute($db, "DELETE FROM reports WHERE employee_id IN ($ph)", $testEmpIds);

    // 1. Mara: Overdue clinic visit follow-up (4 days overdue: 2026-12-11 vs today 2026-12-15)
    execute(
        $db,
        'INSERT INTO visits (employee_id, office, visit_date, reason, disposition, followup_date, share_guidance, created_by, provider_name, provider_role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], $mara['office'], '2026-12-01', 'Blood pressure check', 'Return for follow-up', '2026-12-11', 'Recheck morning BP.', (int)$nurse['id'], $nurse['display_name'], 'nurse']
    );

    // 2. Nico: Due-soon consultation follow-up (in 3 days: 2026-12-18)
    execute(
        $db,
        "INSERT INTO consultations (employee_id, idempotency_key, reason_code, source_kind, trigger_metric, trigger_value, priority, status, assigned_role, followup_date, created_at)
         VALUES (?, 'fu_test_nico_1', 'follow_up', 'general', 'Follow-up check', '', 'elevated', 'waiting_employee', 'nurse', '2026-12-18', '2026-12-10 09:00:00')",
        [(int)$nico['id']]
    );

    // 3. Alina: Elevated BP preventive recall (164/102 from Daily BP Round on 2026-12-12, no follow-up scheduled)
    execute(
        $db,
        "INSERT INTO vital_readings (employee_id, measured_date, measured_time, systolic, diastolic, recorded_by, source_kind)
         VALUES (?, '2026-12-12', '09:00', 164, 102, ?, 'bp_round')",
        [(int)$alina['id'], (int)$nurse['id']]
    );

    // 4. Joel: Approved flagged lab recall (FBS 148 mg/dL vs 70-100 mg/dL on 2026-12-09) + pending unapproved draft (must be ignored!)
    execute(
        $db,
        "INSERT INTO reports (employee_id, ape_year, document_type, report_no, report_date, laboratory, review_status, submitted_by, reviewed_by, reviewed_at)
         VALUES (?, 2026, 'laboratory', 'LAB-FU-1', '2026-12-09', 'RO1 Lab', 'reviewed', ?, ?, NOW())",
        [(int)$joel['id'], (int)$nurse['id'], (int)$nurse['id']]
    );
    $joelApprovedId = (int)$db->lastInsertId();
    execute(
        $db,
        "INSERT INTO report_results (report_id, row_order, test_name, result_value, unit, panel, reference_range, remark)
         VALUES (?, 1, 'Fasting Blood Sugar', '148', 'mg/dL', 'Chemistry', '70 - 100', 'H')",
        [$joelApprovedId]
    );
    execute(
        $db,
        "INSERT INTO reports (employee_id, ape_year, document_type, report_no, report_date, laboratory, review_status, submitted_by)
         VALUES (?, 2026, 'laboratory', 'LAB-FU-PENDING', '2026-12-14', 'RO1 Lab', 'needs_review', ?)",
        [(int)$joel['id'], (int)$nurse['id']]
    );
    $joelPendingId = (int)$db->lastInsertId();
    execute(
        $db,
        "INSERT INTO report_results (report_id, row_order, test_name, result_value, unit, panel, reference_range, remark)
         VALUES (?, 1, 'Total Cholesterol', '320', 'mg/dL', 'Chemistry', '< 200', 'H')",
        [$joelPendingId]
    );

    $qAll = clinic_followup_queue($db, ['q' => 'DEMO-'], $today);
    $byEmp = [];
    foreach ($qAll['items'] as $it) {
        $byEmp[$it['employee_no']] = $it;
    }

    fu_ok(
        'Overdue visit follow-up detected with exact 4-day overdue label',
        isset($byEmp['DEMO-0147']) && $byEmp['DEMO-0147']['bucket'] === 'overdue' && $byEmp['DEMO-0147']['status_label'] === '4 days overdue'
    );
    fu_ok(
        'Due-soon consultation follow-up detected (In 3 days)',
        isset($byEmp['DEMO-0221']) && $byEmp['DEMO-0221']['bucket'] === 'due_soon' && $byEmp['DEMO-0221']['status_label'] === 'In 3 days'
    );
    fu_ok(
        'Elevated BP preventive recall detected (164/102 -> danger BP >= 160/100)',
        isset($byEmp['DEMO-0104']) && $byEmp['DEMO-0104']['bucket'] === 'recall' && $byEmp['DEMO-0104']['source_kind'] === 'elevated_bp' && $byEmp['DEMO-0104']['tone'] === 'danger'
    );
    fu_ok(
        'Approved flagged lab recall detected (FBS 148 mg/dL) while pending unapproved report (320) is strictly excluded',
        isset($byEmp['DEMO-0317']) && $byEmp['DEMO-0317']['bucket'] === 'recall'
            && str_contains($byEmp['DEMO-0317']['summary'], '148')
            && !str_contains($byEmp['DEMO-0317']['summary'], '320')
    );

    // Priority ordering: overdue -> due_soon -> recall (danger before amber)
    $orderKeys = array_map(static fn(array $x): string => $x['employee_no'], $qAll['items']);
    fu_ok(
        'Queue sorts strictly by priority: overdue (Mara) -> due_soon (Nico) -> danger BP recall (Alina) -> lab recall (Joel)',
        $orderKeys === ['DEMO-0147', 'DEMO-0221', 'DEMO-0104', 'DEMO-0317'],
        implode(' -> ', $orderKeys)
    );

    // Filter test: bucket=overdue returns strictly Mara; search narrows accurately
    $qOverdue = clinic_followup_queue($db, ['bucket' => 'overdue', 'q' => 'DEMO-'], $today);
    fu_ok('Bucket filter overdue returns strictly overdue items while keeping full bucket counts', count($qOverdue['items']) === 1 && $qOverdue['counts']['recall'] === 2);

    // Auto-clear 1: Recording a subsequent clinic visit for Mara clears her overdue follow-up automatically!
    execute(
        $db,
        'INSERT INTO visits (employee_id, office, visit_date, reason, disposition, created_by, provider_name, provider_role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], $mara['office'], '2026-12-15', 'Follow-up check', 'Returned to work', (int)$nurse['id'], $nurse['display_name'], 'nurse']
    );
    $qAfterMaraVisit = clinic_followup_queue($db, ['q' => 'DEMO-0147'], $today);
    fu_ok('Recording a new clinic visit automatically clears overdue visit follow-up', count($qAfterMaraVisit['items']) === 0);

    // Auto-clear 2: Recording a newer normal BP (120/78) for Alina clears her elevated BP recall automatically!
    execute(
        $db,
        "INSERT INTO vital_readings (employee_id, measured_date, measured_time, systolic, diastolic, recorded_by, source_kind)
         VALUES (?, '2026-12-15', '10:00', 120, 78, ?, 'bp_round')",
        [(int)$alina['id'], (int)$nurse['id']]
    );
    $qAfterAlinaNorm = clinic_followup_queue($db, ['q' => 'DEMO-0104'], $today);
    fu_ok('Newer normal BP reading automatically clears elevated BP recall', count($qAfterAlinaNorm['items']) === 0);

    // Auto-clear 3: Recording a clinic visit on/after Joel's flagged lab date clears his lab recall!
    execute(
        $db,
        'INSERT INTO visits (employee_id, office, visit_date, reason, disposition, created_by, provider_name, provider_role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [(int)$joel['id'], $joel['office'], '2026-12-15', 'Lab review', 'Returned to work', (int)$nurse['id'], $nurse['display_name'], 'nurse']
    );
    $qAfterJoelVisit = clinic_followup_queue($db, ['q' => 'DEMO-0317'], $today);
    fu_ok('Subsequent clinic visit automatically clears flagged lab recall', count($qAfterJoelVisit['items']) === 0);

    // Upcoming follow-up classification (> 7 days ahead)
    execute(
        $db,
        'INSERT INTO visits (employee_id, office, visit_date, reason, disposition, followup_date, created_by, provider_name, provider_role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [(int)$mara['id'], $mara['office'], '2026-12-15', 'Annual check', 'Return for follow-up', '2027-01-10', (int)$nurse['id'], $nurse['display_name'], 'nurse']
    );
    $qUpcoming = clinic_followup_queue($db, ['bucket' => 'upcoming', 'q' => 'DEMO-0147'], $today);
    fu_ok('Scheduled follow-up > 7 days ahead classifies cleanly as upcoming', count($qUpcoming['items']) === 1 && $qUpcoming['items'][0]['due_date'] === '2027-01-10');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fu_ok('Unexpected exception during follow-up suite', false, $e->getMessage());
}

echo "\n=== FOLLOW-UP & RECALL SUITE SUMMARY ===\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
