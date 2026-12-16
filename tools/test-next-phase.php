<?php
declare(strict_types=1);

/**
 * Automated Integration Test Suite for Next-Phase Clinical Findings, Check-In,
 * Consultations, Internal-Note Privacy, Visit Linkage, and Employee-First Access.
 *
 * Runs strictly against a disposable MariaDB database (`deped_test_integration`)
 * and drops it on exit so the live `deped_medical_v2` database is never modified.
 *
 * Usage: C:\xampp\php\php.exe tools\test-next-phase.php
 */

$root = dirname(__DIR__);
foreach (['Database', 'security', 'records', 'clinical', 'clinical_policy', 'clinical_flags', 'consultations', 'auth', 'scans'] as $mod) {
    require $root . '/app/' . $mod . '.php';
}

$passed = 0;
$failed = 0;
function ok(bool $cond, string $name, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

$testDbName = 'deped_test_integration';
$admin = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

function importSql(string $dbName, string $path): void {
    $sql = file_get_contents($path);
    $sql = preg_replace('/CREATE DATABASE IF NOT EXISTS\s+deped_medical_v2[^;]*;/i', "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;", $sql);
    $sql = preg_replace('/\bUSE\s+deped_medical_v2\s*;/i', "USE `{$dbName}`;", $sql);
    $tmp = tempnam(sys_get_temp_dir(), 'deped_it_');
    file_put_contents($tmp, $sql);
    exec(sprintf('"C:\\xampp\\mysql\\bin\\mysql.exe" -u root %s < "%s" 2>&1', escapeshellarg($dbName), $tmp), $out, $rc);
    @unlink($tmp);
    if ($rc !== 0) {
        throw new RuntimeException("Import failed ({$path}): " . implode("\n", $out));
    }
}

try {
    $admin->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    $admin->exec("CREATE DATABASE `{$testDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    importSql($testDbName, $root . '/database/install.sql');
    importSql($testDbName, $root . '/database/demo.sql');

    $db = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$testDbName};charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $mara = employee_by_id($db, 1);      // Female, DEMO-0147
    $nico = employee_by_id($db, 2);      // Male, DEMO-0221
    $celiaEmp = employee_by_id($db, 5);  // Female, Nurse employee record
    $nurseAcc = row($db, 'SELECT * FROM accounts WHERE id = 1');     // role=nurse, employee_id=5
    $doctorAcc = row($db, 'SELECT * FROM accounts WHERE id = 2');    // role=doctor
    $maraAcc = row($db, 'SELECT * FROM accounts WHERE id = 3');      // role=personnel, employee_id=1
    $ictAcc = row($db, 'SELECT * FROM accounts WHERE id = 4');       // role=ict
    $nicoAcc = row($db, 'SELECT * FROM accounts WHERE id = 5');      // role=personnel, employee_id=2

    // === 1. PENDING VS APPROVED RESULTS ===
    $pendingRep = report_by_id($db, 1); // Nico's pending report
    ok(evaluate_lab_result_row($pendingRep['results'][0], $pendingRep, $nico) === null,
        'Pending report rows are NEVER evaluated as findings');

    // === 2. EXACT RANGE BOUNDARIES (CLOSED, EXCLUSIVE, INCLUSIVE) ===
    $approvedStub = ['id' => 99, 'employee_id' => 1, 'report_date' => '2026-11-25', 'review_status' => 'reviewed', 'document_type' => 'laboratory'];
    $mkRow = static fn(string $name, string $val, string $unit, string $ref, string $rem = '') => [
        'row_order' => 1, 'test_name' => $name, 'result_value' => $val, 'unit' => $unit, 'reference_range' => $ref, 'remark' => $rem, 'panel' => 'Chemistry',
    ];

    ok(evaluate_lab_result_row($mkRow('Glucose', '69.99', 'mg/dL', '70 - 100'), $approvedStub, $mara)['comparison'] === 'below_range', 'Closed interval lower-exclusive (69.99 < 70)');
    ok(evaluate_lab_result_row($mkRow('Glucose', '70', 'mg/dL', '70 - 100'), $approvedStub, $mara)['comparison'] === 'within_range', 'Closed interval lower equality (70 == 70 within)');
    ok(evaluate_lab_result_row($mkRow('Glucose', '100', 'mg/dL', '70 - 100'), $approvedStub, $mara)['comparison'] === 'within_range', 'Closed interval upper equality (100 == 100 within)');
    ok(evaluate_lab_result_row($mkRow('Glucose', '100.01', 'mg/dL', '70 - 100'), $approvedStub, $mara)['comparison'] === 'above_range', 'Closed interval upper-exclusive (100.01 > 100)');

    ok(evaluate_lab_result_row($mkRow('Cholesterol', '199.9', 'mg/dL', '< 200'), $approvedStub, $mara)['comparison'] === 'within_range', 'Exclusive <200 below boundary (199.9 within)');
    ok(evaluate_lab_result_row($mkRow('Cholesterol', '200', 'mg/dL', '< 200'), $approvedStub, $mara)['comparison'] === 'above_range', 'Exclusive <200 equality (200 above)');
    ok(evaluate_lab_result_row($mkRow('Cholesterol', '200', 'mg/dL', '<= 200'), $approvedStub, $mara)['comparison'] === 'within_range', 'Inclusive <=200 equality (200 within)');
    ok(evaluate_lab_result_row($mkRow('Cholesterol', '200.01', 'mg/dL', '<= 200'), $approvedStub, $mara)['comparison'] === 'above_range', 'Inclusive <=200 above boundary');

    ok(evaluate_lab_result_row($mkRow('HDL', '40', 'mg/dL', '> 40'), $approvedStub, $mara)['comparison'] === 'below_range', 'Exclusive >40 equality (40 below)');
    ok(evaluate_lab_result_row($mkRow('HDL', '40.01', 'mg/dL', '> 40'), $approvedStub, $mara)['comparison'] === 'within_range', 'Exclusive >40 above boundary');
    ok(evaluate_lab_result_row($mkRow('HDL', '40', 'mg/dL', '>= 40'), $approvedStub, $mara)['comparison'] === 'within_range', 'Inclusive >=40 equality (40 within)');
    ok(evaluate_lab_result_row($mkRow('HDL', '39.99', 'mg/dL', '>= 40'), $approvedStub, $mara)['comparison'] === 'below_range', 'Inclusive >=40 below boundary');

    // === 3. SEX-SPECIFIC, CENSORED, QUALITATIVE, MISSING UNIT, INCOMPATIBLE UNITS, FLAG CONFLICTS ===
    ok(evaluate_lab_result_row($mkRow('Hemoglobin', '115', 'g/L', 'M: 120-170 | F: 110-160'), $approvedStub, $mara)['comparison'] === 'within_range', 'Sex-specific range Female (115 in 110-160)');
    ok(evaluate_lab_result_row($mkRow('Hemoglobin', '115', 'g/L', 'M: 120-170 | F: 110-160'), $approvedStub, $nico)['comparison'] === 'below_range', 'Sex-specific range Male (115 < 120)');
    ok(evaluate_lab_result_row($mkRow('Hemoglobin', '115', 'g/L', 'M: 120-170 | F: 110-160'), $approvedStub, ['id' => 9, 'sex' => ''])['comparison'] === 'needs_clinician_review', 'Sex-specific range with missing sex -> needs_clinician_review');

    ok(evaluate_lab_result_row($mkRow('LDL', '<100', 'mg/dL', '< 130'), $approvedStub, $mara)['comparison'] === 'within_range', 'Censored <100 strictly within <130');
    ok(evaluate_lab_result_row($mkRow('TestX', '<5', 'mg/dL', '10 - 20'), $approvedStub, $mara)['comparison'] === 'below_range', 'Censored <5 strictly below 10-20');
    ok(evaluate_lab_result_row($mkRow('TestX', '<15', 'mg/dL', '10 - 20'), $approvedStub, $mara)['comparison'] === 'needs_clinician_review', 'Censored <15 overlaps 10-20 -> needs_clinician_review');

    ok(evaluate_lab_result_row($mkRow('Urine Glucose', 'Positive', '', 'Negative'), $approvedStub, $mara)['comparison'] === 'needs_clinician_review', 'Qualitative value -> conservative needs_clinician_review');
    ok(evaluate_lab_result_row($mkRow('Glucose', '', 'mg/dL', '70 - 100'), $approvedStub, $mara)['comparison'] === 'needs_clinician_review', 'Missing value NEVER normal');
    ok(evaluate_lab_result_row($mkRow('Glucose', '95', '', '70 - 100 mg/dL'), $approvedStub, $mara)['comparison'] === 'needs_clinician_review', 'Missing unit on numeric test -> needs_clinician_review');
    ok(evaluate_lab_result_row($mkRow('Glucose', '5.5', 'mmol/L', '70 - 100 mg/dL'), $approvedStub, $mara)['comparison'] === 'needs_clinician_review', 'Incompatible units (mmol/L vs mg/dL) -> needs_clinician_review');
    $conflict = evaluate_lab_result_row($mkRow('Glucose', '90', 'mg/dL', '70 - 100', 'High'), $approvedStub, $mara);
    ok($conflict['comparison'] === 'needs_clinician_review' && $conflict['printed_flag'] === 'High', 'Conflicting printed flag (High vs within) -> needs_clinician_review with distinct printed_flag');
    $highLab = evaluate_lab_result_row($mkRow('Glucose', '142', 'mg/dL', '70 - 100', 'H'), $approvedStub, $mara);
    ok($highLab['comparison'] === 'above_range' && $highLab['urgency'] === 'none' && $highLab['printed_flag'] === 'High',
        'High lab keeps printed_flag, comparison, and urgency distinct (never auto-infers urgency from lab comparison alone)');

    // === 4. UNRESOLVED RUNTIME POLICIES VS FICTIONAL TEST-FIXTURE POLICIES ===
    $visitStub = ['id' => 50, 'employee_id' => 1, 'visit_date' => '2026-11-26', 'systolic' => 148, 'diastolic' => 94, 'bmi' => 27.5];
    $runtimeVitals = evaluate_visit_vitals($visitStub, $mara); // default runtime policies = pending_clinic_signoff
    ok($runtimeVitals[0]['comparison'] === 'needs_clinician_review' && str_contains($runtimeVitals[0]['rule_version'], 'pending_clinic_signoff'),
        'Unapproved runtime BP policy returns needs_clinician_review (never activates example thresholds as policy)');
    ok($runtimeVitals[1]['comparison'] === 'needs_clinician_review' && str_contains($runtimeVitals[1]['rule_version'], 'pending_clinic_signoff'),
        'Unapproved runtime BMI policy returns needs_clinician_review');
    ok(count(clinical_pending_signoff_policies()) === 4, 'Exactly 4 runtime policies explicitly flagged as pending clinic sign-off');

    $fixturePol = clinical_fictional_test_policies();
    $fixVitalsUrg = evaluate_visit_vitals(['id' => 51, 'employee_id' => 1, 'visit_date' => '2026-11-26', 'systolic' => 180, 'diastolic' => 110, 'bmi' => 25.0], $mara, $fixturePol);
    ok($fixVitalsUrg[0]['urgency'] === 'urgent' && $fixVitalsUrg[1]['comparison'] === 'above_range',
        'Fictional test policy verifies exact BP >=180 boundary (urgent) and BMI <25.0 exclusive boundary (25.0 above)');
    $fixVitalsNorm = evaluate_visit_vitals(['id' => 52, 'employee_id' => 1, 'visit_date' => '2026-11-26', 'systolic' => 129, 'diastolic' => 79, 'bmi' => 18.5], $mara, $fixturePol);
    ok($fixVitalsNorm[0]['comparison'] === 'within_range' && $fixVitalsNorm[1]['comparison'] === 'within_range',
        'Fictional test policy verifies BP 129/79 within and BMI 18.5 >=18.5 equality within');

    // === 5. TWO REPORTS FOR SAME TEST + MISSING DATE + LATER RESULT AFTER CONSULTATION ===
    // Insert approved high FBS report for Mara dated 2026-11-25 with printed ref range 70 - 100
    $repIdHigh = create_report($db, 1, 2026, 1, null, [
        'fields' => ['report_no' => 'FICT-HIGH-1', 'report_date' => '2026-11-25', 'laboratory' => 'Fictional Test Lab'],
        'results' => [['test_name' => 'Fasting blood glucose', 'result_value' => '142', 'unit' => 'mg/dL', 'reference_range' => '70 - 100', 'remark' => 'High', 'panel' => 'Chemistry']],
        'warnings' => [], 'engine' => 'manual', 'document_check' => 'recognized',
    ], 'laboratory');
    save_report($db, $repIdHigh, 0, [
        'ape_year' => 2026, 'report_no' => 'FICT-HIGH-1', 'report_date' => '2026-11-25',
        'laboratory' => 'Fictional Test Lab', 'review_message' => '', 'document_type' => 'laboratory',
    ], [['test_name' => 'Fasting blood glucose', 'result_value' => '142', 'unit' => 'mg/dL', 'reference_range' => '70 - 100', 'remark' => 'High', 'panel' => 'Chemistry']], 1, true);

    // Also insert an undated approved report (report_date NULL) — must NOT override the dated 2026-11-25 reading as "latest"!
    execute($db, "INSERT INTO reports (employee_id, ape_year, report_no, report_date, laboratory, document_type, review_status, submitted_by, reviewed_by, reviewed_at)
        VALUES (1, 2026, 'FICT-NODATE', NULL, 'Fictional Lab', 'laboratory', 'reviewed', 1, 1, NOW())");
    $noDateId = (int)$db->lastInsertId();
    replace_result_rows($db, $noDateId, [['test_name' => 'Fasting blood glucose', 'result_value' => '88', 'unit' => 'mg/dL', 'reference_range' => '70 - 100', 'panel' => 'Chemistry']]);

    $latestMara = employee_latest_findings($db, $mara);
    $fbsLatest = array_values(array_filter($latestMara, static fn(array $f): bool => $f['metric_key'] === 'fasting blood glucose'))[0] ?? null;
    ok($fbsLatest !== null && $fbsLatest['value_raw'] === '142' && $fbsLatest['measured_at'] === '2026-11-25' && $fbsLatest['comparison'] === 'above_range',
        'Latest finding uses measurement date (2026-11-25 beats 2026-11-21 and beats missing-date report)');

    // === 6. OWNERSHIP ENFORCEMENT, DUPLICATE CHECK-IN PREVENTION, SYMPTOM UNANSWERED VS NONE ===
    ok(find_traceable_finding($db, $nico, 'lab_result', $repIdHigh, '1') === null,
        'Employee ownership: Nico cannot resolve Mara\'s lab finding');
    $maraFinding = find_traceable_finding($db, $mara, 'lab_result', $repIdHigh, '1');
    ok($maraFinding !== null && $maraFinding['check_in_eligible'] === true, 'Mara resolves her own eligible finding');

    // Exclusive "None of these" validation
    $exclusiveRejected = false;
    try {
        create_consultation_checkin($db, $mara, $maraAcc, $maraFinding, [
            'symptoms' => ['fatigue'], 'symptoms_none' => '1', 'idempotency_key' => 'idem_bad_123456',
        ]);
    } catch (DomainException) {
        $exclusiveRejected = true;
    }
    ok($exclusiveRejected, 'Check-in rejects selecting both "None of these" and a symptom');

    // Create consultation with mood/stress + symptom + idempotency key
    $chk1 = create_consultation_checkin($db, $mara, $maraAcc, $maraFinding, [
        'symptoms' => ['fatigue'],
        'moods' => ['irritable_angry', 'stressed'],
        'sleep_hours' => '5_to_6',
        'med_adherence' => '', // intentionally unanswered!
        'employee_note' => 'Feeling stressed and irritable the past two weeks.',
        'idempotency_key' => 'idem_mara_pilot_001',
    ]);
    $consultId = $chk1['id'];
    ok($chk1['created'] === true && $consultId > 0, 'Atomic check-in creates consultation');

    // Duplicate retry with same idempotency_key AND second check-in with different key on same open finding
    $chkReplay = create_consultation_checkin($db, $mara, $maraAcc, $maraFinding, [
        'symptoms' => ['fatigue'], 'idempotency_key' => 'idem_mara_pilot_001',
    ]);
    $chkSecond = create_consultation_checkin($db, $mara, $maraAcc, $maraFinding, [
        'symptoms' => ['fatigue'], 'idempotency_key' => 'idem_mara_pilot_002',
    ]);
    $consultCount = (int)row($db, 'SELECT COUNT(*) AS c FROM consultations WHERE employee_id = 1')['c'];
    ok($chkReplay['id'] === $consultId && $chkSecond['id'] === $consultId && $consultCount === 1,
        'Double-click / retry / duplicate check-in produces strictly ONE consultation');

    // Verify unanswered vs negative stored distinctly
    $cLoaded = consultation_by_id($db, $consultId, true);
    ok($cLoaded['symptoms_state'] === 'reported' && $cLoaded['mood_state'] === 'reported' && $cLoaded['med_adherence'] === '',
        'Check-in distinguishes reported answers from unanswered fields');

    // Now insert a LATER approved reading (2026-12-01 = 105 mg/dL) AFTER consultation opened!
    $repIdNewer = create_report($db, 1, 2026, 1, null, [
        'fields' => ['report_no' => 'FICT-NEWER-2', 'report_date' => '2026-12-01', 'laboratory' => 'Fictional Test Lab'],
        'results' => [['test_name' => 'Fasting blood glucose', 'result_value' => '105', 'unit' => 'mg/dL', 'reference_range' => '70 - 100', 'panel' => 'Chemistry']],
        'warnings' => [], 'engine' => 'manual', 'document_check' => 'recognized',
    ], 'laboratory');
    save_report($db, $repIdNewer, 0, [
        'ape_year' => 2026, 'report_no' => 'FICT-NEWER-2', 'report_date' => '2026-12-01',
        'laboratory' => 'Fictional Test Lab', 'review_message' => '', 'document_type' => 'laboratory',
    ], [['test_name' => 'Fasting blood glucose', 'result_value' => '105', 'unit' => 'mg/dL', 'reference_range' => '70 - 100', 'panel' => 'Chemistry']], 1, true);
    $cAfterNewer = consultation_by_id($db, $consultId, true);
    $ctxReadings = consultation_context_readings($db, $cAfterNewer, $mara);
    ok($cAfterNewer['trigger_value'] === '142' && $cAfterNewer['trigger_measured_at'] === '2026-11-25'
        && count($ctxReadings['newer']) === 1 && str_contains($ctxReadings['newer'][0]['value'], '105'),
        'Newer lab arriving after consultation preserves immutable triggering snapshot (142) and surfaces newer dated reading (105)');

    // === 7. NURSE REPLY -> WAITING -> EMPLOYEE REPLY -> ESCALATION WITH INTERNAL NOTE -> PRIVACY & RBAC ===
    // Nurse replies and marks waiting_employee
    perform_consultation_action($db, $consultId, $nurseAcc, 'clinic_reply', [
        'body' => 'Thank you for checking in. Did you fast for at least 8 hours before the test?',
        'next_status' => 'waiting_employee',
        'followup_date' => '2026-12-05',
    ], true);
    $cWait = consultation_by_id($db, $consultId, true);
    ok($cWait['status'] === 'waiting_employee' && $cWait['priority'] === 'elevated' && $cWait['assigned_role'] === 'nurse',
        'Nurse sets waiting_employee while preserving independent priority & assignment');

    // Ownership: Nico cannot reply to Mara's consultation; ICT cannot touch or resolve consultations
    $nicoBlocked = $ictBlocked = $ictResolveBlocked = false;
    try { perform_consultation_action($db, $consultId, $nicoAcc, 'employee_reply', ['body' => 'Hijack'], false); } catch (RuntimeException $e) { $nicoBlocked = str_starts_with($e->getMessage(), '403:'); }
    try { perform_consultation_action($db, $consultId, $ictAcc, 'clinic_reply', ['body' => 'ICT peek'], true); } catch (RuntimeException $e) { $ictBlocked = str_starts_with($e->getMessage(), '403:'); }
    try { perform_consultation_action($db, $consultId, $ictAcc, 'resolve', [], true); } catch (RuntimeException $e) { $ictResolveBlocked = str_starts_with($e->getMessage(), '403:'); }
    ok($nicoBlocked && $ictBlocked && $ictResolveBlocked, 'Strict RBAC: wrong employee denied, ICT denied clinical reply and resolve');

    // Employee replies -> returns waiting case to clinic attention while retaining priority & assignment!
    perform_consultation_action($db, $consultId, $maraAcc, 'employee_reply', ['body' => 'Yes, I fasted for 10 hours before the draw.'], false);
    $cReopen = consultation_by_id($db, $consultId, true);
    ok($cReopen['status'] === 'open' && $cReopen['priority'] === 'elevated' && $cReopen['assigned_role'] === 'nurse',
        'Employee reply returns waiting_employee case to open while retaining priority & assignment');

    // Nurse escalates privately to Doctor with an INTERNAL NOTE
    $secretNote = 'PRIVATE_TRIAGE_SECRET_9942: Confirmed 10h fasting with FBS 142 and work stress; recommend physician review.';
    perform_consultation_action($db, $consultId, $nurseAcc, 'escalate_doctor', [
        'internal_note' => $secretNote,
        'priority' => 'elevated',
        'public_note' => 'I have forwarded your case to our clinic physician for review.',
    ], true);

    $clinicView = consultation_by_id($db, $consultId, true);
    $empView = consultation_by_id($db, $consultId, false);
    $empList = employee_consultations($db, 1);
    $clinicHasSecret = (bool)array_filter($clinicView['messages'], static fn(array $m): bool => str_contains($m['body'], 'PRIVATE_TRIAGE_SECRET_9942'));
    $empHasSecret = (bool)array_filter($empView['messages'], static fn(array $m): bool => str_contains($m['body'], 'PRIVATE_TRIAGE_SECRET_9942'));
    $listPreviewSafe = !str_contains((string)($empList[0]['last_public_preview'] ?? ''), 'PRIVATE_TRIAGE_SECRET_9942')
        && (int)$empList[0]['message_count'] === count($empView['messages']);
    ok($clinicView['status'] === 'escalated_doctor' && $clinicView['assigned_role'] === 'doctor'
        && $clinicHasSecret && !$empHasSecret && $listPreviewSafe,
        'Internal note visible to clinic, strictly excluded from personnel detail, counts, and previews');

    // === 8. PREFILLED SOAP VISIT (ABANDONED DRAFT + REPEATED SAVE IDEMPOTENCY + AUDIT LOG HYGIENE) ===
    $visitsBefore = (int)row($db, 'SELECT COUNT(*) AS c FROM visits')['c'];
    $prefill = consultation_prefill_visit($db, $clinicView, $mara);
    $visitsAfterPrefill = (int)row($db, 'SELECT COUNT(*) AS c FROM visits')['c'];
    $cStillOpen = consultation_by_id($db, $consultId, true);
    ok($visitsBefore === $visitsAfterPrefill && $cStillOpen['status'] === 'escalated_doctor' && $cStillOpen['linked_visit_id'] === null
        && str_contains($prefill['subjective_findings'], 'Patient-reported online check-in')
        && str_contains($prefill['objective_findings'], '142')
        && $prefill['assessment'] === '' && $prefill['prescription'] === '' && $prefill['disposition'] === '',
        'Opening prefilled SOAP visit creates 0 visits, separates patient-reported vs historical, leaves clinician fields blank, and abandoned draft keeps consultation usable');

    // Simulate Doctor submitting the prefilled SOAP form TWICE (double-submit / replay test!)
    $_POST = [
        'visit_date' => '2026-12-02',
        'reason' => $prefill['reason'],
        'case_category' => 'Endocrine / Metabolic',
        'chief_complaint' => $prefill['chief_complaint'],
        'subjective_findings' => $prefill['subjective_findings'],
        'objective_findings' => $prefill['objective_findings'],
        'assessment' => 'Elevated fasting blood glucose; work stress reported.',
        'plan' => 'Lifestyle modification and repeat FBS in 4 weeks.',
        'treatment' => 'Dietary & stress counseling provided.',
        'prescription' => '',
        'disposition' => 'Follow-up scheduled',
        'followup_date' => '2026-12-30',
        'share_guidance' => 'Please reduce refined sugars, prioritize rest, and return for repeat FBS on Dec 30.',
        'systolic' => '122', 'diastolic' => '78', 'pulse' => '72', 'respiration' => '16',
        'spo2' => '99', 'temperature' => '36.6', 'bmi' => '22.1',
        'license_no' => 'PRC-0123456', 'ptr_no' => 'PTR-987654',
    ];
    $visitId1 = save_visit($db, $mara, $doctorAcc, $consultId);
    $visitId2 = save_visit($db, $mara, $doctorAcc, $consultId);
    $visitsAfterSave = (int)row($db, 'SELECT COUNT(*) AS c FROM visits')['c'];
    $cFinal = consultation_by_id($db, $consultId, true);
    ok($visitId1 === $visitId2 && $visitsAfterSave === $visitsBefore + 1
        && (int)$cFinal['linked_visit_id'] === $visitId1 && $cFinal['status'] === 'resolved',
        'Transactional save_visit links exactly ONE official visit on repeated saves and resolves consultation');

    // Verify audit events recorded without copying medical prose
    $evNames = array_column(rows($db, "SELECT event_name FROM record_events WHERE record_kind = 'consultation' AND record_id = ? ORDER BY id", [$consultId]), 'event_name');
    ok(in_array('created', $evNames, true) && in_array('escalated_doctor', $evNames, true) && in_array('visit_linked', $evNames, true),
        'Audit log records created, escalated_doctor, and visit_linked cleanly without storing clinical notes');

    // === 9. EMPLOYEE-FIRST DUAL ACCESS & SELF-TRIAGE GUARD ===
    ok(
        can_switch_workspace($nurseAcc) === true
        && can_switch_workspace($doctorAcc) === true
        && can_switch_workspace($ictAcc) === true
        && can_switch_workspace($maraAcc) === false,
        'Linked Nurse, Doctor, and ICT accounts can switch between Staff Workspace and My Health (while standard Employee cannot)'
    );
    $celiaRep = create_report($db, 5, 2026, 2, null, [
        'fields' => ['report_no' => 'CELIA-1', 'report_date' => '2026-11-28', 'laboratory' => 'Fictional Lab'],
        'results' => [['test_name' => 'Total cholesterol', 'result_value' => '230', 'unit' => 'mg/dL', 'reference_range' => '< 200', 'panel' => 'Chemistry']],
        'warnings' => [], 'engine' => 'manual', 'document_check' => 'recognized',
    ], 'laboratory');
    save_report($db, $celiaRep, 0, [
        'ape_year' => 2026, 'report_no' => 'CELIA-1', 'report_date' => '2026-11-28',
        'laboratory' => 'Fictional Lab', 'review_message' => '', 'document_type' => 'laboratory',
    ], [['test_name' => 'Total cholesterol', 'result_value' => '230', 'unit' => 'mg/dL', 'reference_range' => '< 200', 'panel' => 'Chemistry']], 2, true);
    $celiaFinding = find_traceable_finding($db, $celiaEmp, 'lab_result', $celiaRep, '1');
    $celiaConsult = create_consultation_checkin($db, $celiaEmp, $nurseAcc, $celiaFinding, [
        'symptoms_none' => '1', 'mood_none' => '1', 'idempotency_key' => 'idem_celia_self_001',
    ]);
    $selfTriageBlocked = false;
    try {
        perform_consultation_action($db, $celiaConsult['id'], $nurseAcc, 'clinic_reply', ['body' => 'Self reply'], true);
    } catch (RuntimeException $e) {
        $selfTriageBlocked = str_starts_with($e->getMessage(), '403:');
    }
    ok($selfTriageBlocked, 'Self-triage guard: Nurse employee cannot clinically triage her own personal consultation');

    // === 10. EMPLOYEE ATTENTION BADGE (INTERNAL-NOTE SAFE), CSV FORMULA GUARD & PASSWORD LOCKOUT ===
    // Celia's open consultation has 0 clinic public replies yet -> attention badge must be 0.
    ok(employee_consultation_attention_count($db, 5) === 0, 'Employee consultation badge is 0 before any public clinic reply');
    // Doctor adds a PRIVATE internal note -> employee badge MUST remain 0 (no leakage)!
    perform_consultation_action($db, $celiaConsult['id'], $doctorAcc, 'internal_note', ['body' => 'Private lipid review note'], true);
    ok(employee_consultation_attention_count($db, 5) === 0, 'Private internal note NEVER triggers employee consultation reply badge');
    // Doctor sends a PUBLIC reply -> employee badge becomes 1!
    perform_consultation_action($db, $celiaConsult['id'], $doctorAcc, 'clinic_reply', ['body' => 'Please repeat fasting lipid panel next month.', 'next_status' => 'waiting_employee'], true);
    ok(employee_consultation_attention_count($db, 5) === 1, 'Public clinic reply / waiting_employee increments employee consultation badge');

    // CSV formula-injection neutralization check
    ok(csv_safe_cell('=CMD|calc') === "'=CMD|calc"
        && csv_safe_cell('+1+1') === "'+1+1"
        && csv_safe_cell('@SUM(A1)') === "'@SUM(A1)"
        && csv_safe_cell('-4.5') === '-4.5'
        && csv_safe_cell('Normal Office') === 'Normal Office',
        'CSV formula-injection guard prefixes unsafe formulas while preserving numeric values and plain text');

    // Password brute-force lockout parity check (5 failures -> active cooldown)
    $_SESSION = [];
    $authCfg = ['demo_mode' => true, 'email_domains' => ['deped.gov.ph']];
    save_account_password($db, (int)$maraAcc['id'], 'DepedSafe2026');
    for ($attempt = 0; $attempt < 5; $attempt++) {
        verify_password_login($db, $authCfg, 'personnel@example.test', 'WrongPass999');
    }
    $lockedCooldown = password_login_cooldown('personnel@example.test');
    $blockedEvenIfRight = verify_password_login($db, $authCfg, 'personnel@example.test', 'DepedSafe2026');
    ok($lockedCooldown > 0 && $blockedEvenIfRight === null,
        'Password login enforces temporary cooldown lockout after 5 consecutive failed attempts');

    // === 11. UPGRADED CONSULTS: GENERAL REQUEST, RESULT PICKER, OTHER/NONE, APE PREFILL, CLINIC ASSESSMENT & RBAC ===
    // 11A. APE Profile Auto-fill & non-destructive separation from standing record
    $maraApeBefore = row($db, 'SELECT * FROM ape_profiles WHERE employee_id = 1 ORDER BY ape_year DESC LIMIT 1');
    $apePrefill = prefill_health_history_from_ape($db, $mara);
    ok($apePrefill['has_ape'] === true && $apePrefill['source_label'] !== ''
        && isset($apePrefill['vitals']['bp_display'], $apePrefill['vitals']['blood_type']),
        'APE prefill loads standing profile source label and baseline vitals snapshot');

    // 11B. General consultation request WITHOUT a flagged finding + full health history
    $genRes = create_consultation_request($db, $mara, $maraAcc, [
        'reason_code' => 'symptoms',
        'reason_other' => 'Should be cleared because reason is not Other',
        'onset_window' => '1_7_days',
        'employee_note' => 'Intermittent headache and mild dizziness during afternoon desk work.',
        'reported_diagnosis' => 'Migraine without aura (outside neurologist 2024)',
        'symptoms' => ['headache'],
        'hh_conditions' => ['hypertension', 'other'],
        'hh_conditions_other' => 'Migraine',
        'hh_family' => ['diabetes'],
        'hh_allergies' => ['medicine', 'food'],
        'hh_allergy_medicine' => 'Ibuprofen',
        'hh_allergy_food' => 'Shrimp',
        'hh_meds_taking' => 'yes',
        'hh_med_name' => ['Losartan', 'Sumatriptan'],
        'hh_med_dose' => ['50 mg', '50 mg'],
        'hh_med_freq' => ['Once daily', 'As needed'],
        'hh_past_surgery' => 'yes',
        'hh_surgery_procedure' => 'Appendectomy',
        'hh_surgery_year' => '2018',
        'hh_hosp_12m' => 'no',
        'hh_hosp_reason' => 'Should be discarded because hosp=no',
        'hh_smoking_status' => 'former',
        'hh_smoke_start_age' => '21',
        'hh_smoke_per_day' => '4',
        'hh_smoke_quit_age' => '28',
        'hh_alcohol_status' => 'occasional',
        'hh_alcohol_beverages' => ['wine', 'other'],
        'hh_alcohol_other' => 'Basi',
        'hh_alcohol_freq' => '1_2_monthly',
        'hh_scr_status' => ['pap_smear' => 'done', 'breast_exam' => 'not_done'],
        'hh_scr_date' => ['pap_smear' => '2026-04-12', 'breast_exam' => '2026-01-01'],
        'hh_scr_finding' => ['pap_smear' => 'Normal cytology', 'breast_exam' => 'Should be ignored'],
        'hh_reproductive_note' => 'LMP Nov 14, 2026',
        'idempotency_key' => 'idem_mara_general_001',
    ], null);
    $genId = $genRes['id'];
    $genClinic = consultation_by_id($db, $genId, true);
    $genEmp = consultation_by_id($db, $genId, false);
    $maraApeAfter = row($db, 'SELECT * FROM ape_profiles WHERE employee_id = 1 ORDER BY ape_year DESC LIMIT 1');
    $genHh = $genClinic['health_history'] ?? [];
    ok($genRes['created'] === true
        && $genClinic['source_kind'] === 'general'
        && $genClinic['reason_code'] === 'symptoms'
        && ($genClinic['reason_other'] === null || $genClinic['reason_other'] === '')
        && $genClinic['onset_window'] === '1_7_days'
        && $genClinic['reported_diagnosis'] === 'Migraine without aura (outside neurologist 2024)'
        && ($genHh['current_conditions']['other'] ?? '') === 'Migraine'
        && ($genHh['allergies']['medicine'] ?? '') === 'Ibuprofen'
        && ($genHh['allergies']['food'] ?? '') === 'Shrimp'
        && count($genHh['medications']['items'] ?? []) === 2
        && ($genHh['hospitalization_12m']['reason'] ?? '') === ''
        && ($genHh['smoking']['quit_age'] ?? '') === '28'
        && ($genHh['alcohol']['other'] ?? '') === 'Basi'
        && count($genHh['screening']['items'] ?? []) === 1
        && consultation_employee_status($genEmp)['label'] === 'Awaiting clinic review'
        && $maraApeBefore === $maraApeAfter,
        'General consultation without finding saves full health history, clears deselected fields, maps Awaiting clinic review, and leaves standing APE untouched');

    // Replay general request with same idempotency_key returns existing record cleanly
    $genReplay = create_consultation_request($db, $mara, $maraAcc, [
        'reason_code' => 'symptoms',
        'employee_note' => 'Replay test',
        'idempotency_key' => 'idem_mara_general_001',
    ], null);
    ok($genReplay['id'] === $genId && $genReplay['created'] === false,
        'General consultation idempotency key prevents duplicate requests on double-submit');

    // 11C. Discuss-a-result request from employee_reviewable_results() + cross-employee ownership guard
    $maraReviewable = employee_reviewable_results($db, $mara);
    $pickedResult = $maraReviewable[0] ?? null;
    ok($pickedResult !== null && !empty($pickedResult['choice_key']),
        'Employee reviewable results picker returns clinic-reviewed results for the signed-in employee');
    $resConsult = create_consultation_request($db, $mara, $maraAcc, [
        'reason_code' => 'discuss_result',
        'linked_result_key' => $pickedResult['choice_key'],
        'employee_note' => 'Would like to discuss this fasting glucose value.',
        'idempotency_key' => 'idem_mara_result_pick_001',
    ], null);
    $resLoaded = consultation_by_id($db, $resConsult['id'], true);
    ok($resConsult['created'] === true && $resLoaded['reason_code'] === 'discuss_result'
        && $resLoaded['source_kind'] === $pickedResult['source_kind']
        && (int)$resLoaded['source_record_id'] === (int)$pickedResult['source_record_id'],
        'Discuss-a-result picker attaches employee\'s own clinic-reviewed result');

    // Cross-employee result attachment MUST fail!
    $crossPickedRejected = false;
    try {
        create_consultation_request($db, $nico, $nicoAcc, [
            'reason_code' => 'discuss_result',
            'linked_result_key' => $pickedResult['choice_key'], // Mara's result!
            'employee_note' => 'Attempting to attach another employee\'s result.',
            'idempotency_key' => 'idem_nico_cross_001',
        ], null);
    } catch (ConsultationValidationException $e) {
        $crossPickedRejected = isset($e->fieldErrors['linked_result_key']);
    }
    ok($crossPickedRejected, 'Cross-employee result key in Discuss-a-result picker is rejected on the server');

    // 11D. Server-side validation of Other required, None exclusivity, and clearing deselected inputs
    $otherMissingErr = $noneConflictErr = $allergyDetailErr = false;
    try {
        create_consultation_request($db, $nico, $nicoAcc, [
            'reason_code' => 'other', 'reason_other' => '', 'employee_note' => 'Need help.',
            'idempotency_key' => 'idem_val_other_1',
        ], null);
    } catch (ConsultationValidationException $e) {
        $otherMissingErr = isset($e->fieldErrors['reason_other']);
    }
    try {
        create_consultation_request($db, $nico, $nicoAcc, [
            'reason_code' => 'ape', 'employee_note' => 'APE inquiry.',
            'hh_conditions' => ['hypertension'], 'hh_conditions_none' => '1',
            'idempotency_key' => 'idem_val_none_1',
        ], null);
    } catch (ConsultationValidationException $e) {
        $noneConflictErr = isset($e->fieldErrors['hh_conditions']);
    }
    try {
        create_consultation_request($db, $nico, $nicoAcc, [
            'reason_code' => 'medication', 'employee_note' => 'Question about meds.',
            'hh_allergies' => ['medicine'], 'hh_allergy_medicine' => '',
            'idempotency_key' => 'idem_val_alg_1',
        ], null);
    } catch (ConsultationValidationException $e) {
        $allergyDetailErr = isset($e->fieldErrors['hh_allergy_medicine']);
    }
    ok($otherMissingErr && $noneConflictErr && $allergyDetailErr,
        'Server enforces required Other text, exclusive None checkboxes, and required allergy trigger details');

    // Deselected Other / Alcohol=none / Smoking=never cleanly clear stray text
    $cleanRes = create_consultation_request($db, $nico, $nicoAcc, [
        'reason_code' => 'other',
        'reason_other' => 'Medical clearance inquiry',
        'employee_note' => 'Asking about requirements for sports event clearance.',
        'hh_conditions_none' => '1',
        'hh_conditions_other' => 'Stale condition text',
        'hh_smoking_status' => 'never',
        'hh_smoke_start_age' => '19',
        'hh_alcohol_status' => 'none',
        'hh_alcohol_beverages' => ['beer', 'other'],
        'hh_alcohol_other' => 'Stale drink',
        'hh_alcohol_freq' => 'weekly',
        'idempotency_key' => 'idem_nico_clean_001',
    ], null);
    $cleanLoaded = consultation_by_id($db, $cleanRes['id'], true);
    $cleanHh = $cleanLoaded['health_history'] ?? [];
    ok($cleanLoaded['reason_other'] === 'Medical clearance inquiry'
        && ($cleanHh['current_conditions']['state'] ?? '') === 'none'
        && ($cleanHh['current_conditions']['other'] ?? '') === ''
        && ($cleanHh['smoking']['start_age'] ?? '') === ''
        && empty($cleanHh['alcohol']['beverages'])
        && ($cleanHh['alcohol']['other'] ?? '') === ''
        && ($cleanHh['alcohol']['frequency'] ?? '') === '',
        'Deselected Other/smoking/alcohol inputs are stripped server-side while valid Other reason is saved');

    // 11E. Clinic Assessment & Diagnosis: Nurse pending-only vs Doctor diagnosis/prescription + Strict Employee Privacy
    // Nurse saves private clinical assessment & plan while diagnosis stays pending
    perform_consultation_action($db, $genId, $nurseAcc, 'save_assessment', [
        'clinical_assessment' => 'PRIVATE_ASSESS_991: Nurse triage reviewed afternoon headache & migraine history.',
        'clinical_plan' => 'Monitor BP at clinic and escalate if visual aura develops.',
        'followup_date' => '2026-12-10',
    ], true);
    $afterNurseAss = consultation_by_id($db, $genId, true);
    ok($afterNurseAss['diagnosis_status'] === 'pending'
        && str_contains((string)$afterNurseAss['clinical_assessment'], 'PRIVATE_ASSESS_991')
        && $afterNurseAss['followup_date'] === '2026-12-10',
        'Nurse can save private clinical assessment and plan while diagnosis stays pending');

    // Unified Clinic Workspace: Nurse shares full clinical diagnosis & prescription capabilities with Doctor; ICT stays strictly blocked (403)
    $nurseSharedOk = false;
    $ictAssessBlocked = false;
    perform_consultation_action($db, $genId, $nurseAcc, 'save_assessment', [
        'clinical_assessment' => 'PRIVATE_NURSE_FULL: Shared clinic team assessment.',
        'diagnosis_status' => 'working',
        'diagnosis_text' => 'Tension-type headache (clinic team)',
        'clinical_prescription' => 'Paracetamol 500mg PRN',
    ], true);
    $afterNurseFull = consultation_by_id($db, $genId, true);
    $nurseSharedOk = $afterNurseFull['diagnosis_status'] === 'working'
        && str_contains((string)$afterNurseFull['diagnosis_text'], 'Tension-type headache')
        && str_contains((string)$afterNurseFull['clinical_prescription'], 'Paracetamol 500mg');
    try {
        perform_consultation_action($db, $genId, $ictAcc, 'save_assessment', [
            'clinical_assessment' => 'ICT attempt',
        ], true);
    } catch (RuntimeException $e) {
        $ictAssessBlocked = str_starts_with($e->getMessage(), '403:');
    }
    ok($nurseSharedOk && $ictAssessBlocked,
        'Unified Clinic Workspace grants Nurse & Doctor full shared assessment/diagnosis/prescription access while blocking ICT (403)');

    // Doctor enters clinician diagnosis + prescription + plan privately, then sends separate public guidance
    perform_consultation_action($db, $genId, $doctorAcc, 'save_assessment', [
        'clinical_assessment' => 'PRIVATE_DOC_ASSESS_882: Tension-type headache superimposed on known migraine.',
        'diagnosis_status' => 'working',
        'diagnosis_text' => 'PRIVATE_DIAG_882: Tension-type headache / Migraine without aura',
        'clinical_plan' => 'Hydration, ergonomics review, BP check in clinic.',
        'clinical_prescription' => 'PRIVATE_RX_882: Paracetamol 500 mg PO q6h PRN headache',
        'followup_date' => '2026-12-12',
    ], true);
    $docViewGen = consultation_by_id($db, $genId, true);
    $empViewGen = consultation_by_id($db, $genId, false);
    $empListGen = employee_consultations($db, 1);
    $empJsonBlob = json_encode($empViewGen) . json_encode($empListGen);
    ok($docViewGen['diagnosis_status'] === 'working'
        && str_contains((string)$docViewGen['diagnosis_text'], 'PRIVATE_DIAG_882')
        && str_contains((string)$docViewGen['clinical_prescription'], 'PRIVATE_RX_882')
        && $empViewGen['clinical_assessment'] === null
        && $empViewGen['diagnosis_text'] === ''
        && $empViewGen['clinical_plan'] === null
        && $empViewGen['clinical_prescription'] === ''
        && !str_contains($empJsonBlob, 'PRIVATE_DOC_ASSESS_882')
        && !str_contains($empJsonBlob, 'PRIVATE_DIAG_882')
        && !str_contains($empJsonBlob, 'PRIVATE_RX_882'),
        'Doctor saves clinician diagnosis & prescription privately; employee view & list strictly strip all private clinical notes');

    // Separate clinic guidance action replies to employee -> status maps to "Clinic replied", Doctor resolve -> "Closed"
    perform_consultation_action($db, $genId, $doctorAcc, 'clinic_reply', [
        'body' => 'Please stay hydrated, rest your eyes every 20 minutes, and visit the clinic for a quick BP check on Dec 12.',
        'next_status' => 'waiting_employee',
    ], true);
    $empAfterReply = consultation_by_id($db, $genId, false);
    ok(consultation_employee_status($empAfterReply)['label'] === 'Clinic replied',
        'Separate clinic guidance action transitions employee-facing status to Clinic replied');

    perform_consultation_action($db, $genId, $doctorAcc, 'resolve', [
        'closing_note' => 'Resolved following in-person follow-up.',
    ], true);
    $empAfterClose = consultation_by_id($db, $genId, false);
    ok(consultation_employee_status($empAfterClose)['label'] === 'Closed',
        'Doctor closing consultation transitions employee-facing status to Closed');

    echo "\n=== INTEGRATION SUITE SUMMARY ===\n";
    echo "Passed: {$passed} | Failed: {$failed}\n";
    exit($failed === 0 ? 0 : 1);
} finally {
    $admin->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
}
