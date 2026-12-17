<?php
declare(strict_types=1);

/**
 * Executive official printable / Save-as-PDF templates for DepEd Regional Office I
 * (styled by public/assets/print.css — 100% CSP-compliant, print-color-exact, B&W-safe):
 * - Individual medical records: 'print_result', 'print_visit', 'print_ape'
 * - Clinic registers & reports: 'print_register', 'print_ape_roster', 'print_summary',
 *                               'print_followups', 'print_consults', 'print_diagnostics', 'print_bp_rounds'
 * - ICT HR directory / archive: 'print_personnel' (strictly non-clinical)
 */

$isLandscape = in_array($page, [
    'print_register', 'print_ape_roster', 'print_followups',
    'print_consults', 'print_diagnostics', 'print_bp_rounds', 'print_personnel',
], true);

$isIctPrint = $page === 'print_personnel';

$docMeta = match ($page) {
    'print_result' => [
        'title' => 'Approved Laboratory Results Summary',
        'code' => 'RO1-MED-LAB',
        'unit' => 'Medical & Dental Unit · Clinical Laboratory Record',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('report', ['id' => $report['id']]),
        'xlsx' => '',
    ],
    'print_visit' => [
        'title' => 'Individual Health Examination Record',
        'code' => 'RO1-MED-F023',
        'unit' => 'Medical & Dental Unit · Official Clinic Examination',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('visit', ['id' => $visit['id']]),
        'xlsx' => '',
    ],
    'print_ape' => [
        'title' => 'Annual Physical Examination Profile (' . (int)$year . ')',
        'code' => 'RO1-MED-F010',
        'unit' => 'Medical & Dental Unit · Employee APE Record',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('profile', $clinic ? ['id' => $employee['id'], 'year' => $year] : ['year' => $year]),
        'xlsx' => '',
    ],
    'print_register' => [
        'title' => 'Clinic Daily Treatment Register',
        'code' => 'RO1-MED-REG',
        'unit' => 'Medical & Dental Unit · Treatment Logbook',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('visits', ['month' => substr($from, 0, 7)]),
        'xlsx' => '',
    ],
    'print_ape_roster' => [
        'title' => (int)$year . ' APE Roster — ' . (APE_GAP_LABELS[$apeGap ?? 'all'] ?? 'Compliance Report'),
        'code' => 'RO1-MED-APE',
        'unit' => 'Medical & Dental Unit · Annual Physical Exam Compliance',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('ape', array_filter(['year' => $year, 'gap' => ($apeGap ?? 'all') === 'all' ? '' : $apeGap, 'division' => $apeDiv ?? '', 'emp_cat' => ($apeEmpCat ?? 'all') === 'all' ? '' : $apeEmpCat, 'q' => $search])),
        'xlsx' => url('export_ape', array_filter(['format' => 'xlsx', 'year' => $year, 'gap' => ($apeGap ?? 'all') === 'all' ? '' : $apeGap, 'division' => $apeDiv ?? '', 'emp_cat' => ($apeEmpCat ?? 'all') === 'all' ? '' : $apeEmpCat, 'q' => $search])),
    ],
    'print_summary' => [
        'title' => 'Clinic Compliance & Service Summary (' . (int)$year . ')',
        'code' => 'RO1-MED-SUM',
        'unit' => 'Medical & Dental Unit · Executive Statistical Report',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('summary', ['year' => $year, 'month' => $month]),
        'xlsx' => url('export_summary', ['format' => 'xlsx', 'year' => $year, 'month' => $month]),
    ],
    'print_followups' => [
        'title' => 'Clinic Follow-Ups & Preventive Recall Queue',
        'code' => 'RO1-MED-REC',
        'unit' => 'Medical & Dental Unit · High-Risk & Scheduled Follow-Ups',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('followups', array_filter(['bucket' => ($fuBucket ?? 'all') === 'all' ? '' : $fuBucket, 'division' => $fuDivision ?? '', 'q' => $search])),
        'xlsx' => url('export_followups', array_filter(['format' => 'xlsx', 'bucket' => ($fuBucket ?? 'all') === 'all' ? '' : $fuBucket, 'division' => $fuDivision ?? '', 'q' => $search])),
    ],
    'print_consults' => [
        'title' => 'Online Consultations & Triage Ledger',
        'code' => 'RO1-MED-CON',
        'unit' => 'Medical & Dental Unit · Tele-Triage Register',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('consults', ['status' => $cFilter ?? 'active']),
        'xlsx' => url('export_consults', ['format' => 'xlsx', 'status' => $cFilter ?? 'active']),
    ],
    'print_diagnostics' => [
        'title' => ucfirst((string)($diagCat ?? 'laboratory')) . ' Clinical Register' . (!empty($diagPanel) ? ' — ' . $diagPanel : ''),
        'code' => 'RO1-MED-DX',
        'unit' => 'Medical & Dental Unit · Diagnostic Services',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('diagnostics', array_filter(['cat' => $diagCat ?? 'laboratory', 'panel' => $diagPanel ?? '', 'employee' => $diagEmpId ?? 0, 'from' => $diagFrom ?? '', 'to' => $diagTo ?? '', 'q' => $search])),
        'xlsx' => url('export_diagnostics', array_filter(['format' => 'xlsx', 'cat' => $diagCat ?? 'laboratory', 'panel' => $diagPanel ?? '', 'status' => $diagStatus ?? 'all', 'employee' => $diagEmpId ?? 0, 'from' => $diagFrom ?? '', 'to' => $diagTo ?? '', 'q' => $search])),
    ],
    'print_bp_rounds' => [
        'title' => 'Daily Blood Pressure Rounds Register',
        'code' => 'RO1-MED-BP',
        'unit' => 'Medical & Dental Unit · Vital Signs Monitoring',
        'badge' => 'CONFIDENTIAL · RA 10173',
        'back' => url('bp_rounds'),
        'xlsx' => url('export_bp_rounds', ['format' => 'xlsx']),
    ],
    'print_personnel' => [
        'title' => match ($selectedScope ?? 'active') {
            'archived' => 'Archived & Separated Personnel Roster',
            'all' => 'Complete Personnel Masterlist (Active & Archived)',
            default => 'Active DepEd RO I Personnel Directory',
        },
        'code' => 'RO1-ICT-DIR',
        'unit' => 'Office of the Regional Director · ICT Unit (Non-Clinical)',
        'badge' => 'OFFICIAL DIRECTORY',
        'back' => url('accounts', array_filter(['scope' => ($selectedScope ?? 'active') === 'active' ? '' : $selectedScope, 'emp_cat' => ($selectedEmpCat ?? 'all') === 'all' ? '' : $selectedEmpCat, 'reason' => $selectedArchReason ?? '', 'q' => $search])),
        'xlsx' => url('export_personnel', array_filter(['format' => 'xlsx', 'scope' => $selectedScope ?? 'active', 'emp_cat' => ($selectedEmpCat ?? 'all') === 'all' ? '' : $selectedEmpCat, 'reason' => $selectedArchReason ?? '', 'q' => $search])),
    ],
    default => [
        'title' => 'Official Portal Printout',
        'code' => 'RO1-DOC',
        'unit' => 'Department of Education · Regional Office I',
        'badge' => 'CONFIDENTIAL',
        'back' => url(home_page($user)),
        'xlsx' => '',
    ],
};
$printedAt = date('M j, Y · g:i A');
$preparedBy = trim((string)($user['display_name'] ?? 'Authorized Staff'));
$preparedRole = ROLE_LABELS[$user['role'] ?? ''] ?? 'Authorized Personnel';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($docMeta['title']) ?> · DepEd RO I</title>
    <link rel="icon" type="image/png" sizes="256x256" href="<?= h(asset_url('assets/browser-icon.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= h(asset_url('assets/apple-touch-icon.png')) ?>">
    <link rel="shortcut icon" href="<?= h(asset_url('favicon.ico')) ?>">
    <link rel="stylesheet" href="assets/font.css">
    <link rel="stylesheet" href="assets/print.css">
    <script src="assets/app.js" defer></script>
</head>
<body class="<?= $isLandscape ? 'register' : 'portrait' ?>">
    <nav class="print-toolbar" aria-label="Print and export controls">
        <a class="pt-back" href="<?= h($docMeta['back']) ?>">← Back to portal</a>
        <div class="pt-actions">
            <?php if ($docMeta['xlsx'] !== ''): ?>
                <a class="pt-btn is-secondary" href="<?= h($docMeta['xlsx']) ?>">Download Excel (.xlsx)</a>
            <?php endif; ?>
            <button type="button" class="pt-btn is-primary" data-print>Print / Save as PDF</button>
        </div>
    </nav>

    <main class="print-sheet">
        <div class="print-accent-bar" aria-hidden="true"></div>

        <header class="print-letterhead">
            <div class="print-lh-brand">
                <img class="print-logo" src="assets/medical-logo.png" alt="DepEd Regional Office I seal">
                <div class="print-lh-org">
                    <span class="print-lh-rep">Republic of the Philippines</span>
                    <strong>Department of Education</strong>
                    <span class="print-lh-loc">Regional Office I · Flores St., Catbangen, San Fernando City, La Union</span>
                    <span class="print-lh-unit"><?= h($docMeta['unit']) ?></span>
                </div>
            </div>
            <div class="print-doc-ctrl">
                <span class="print-conf-pill<?= $isIctPrint ? ' is-dir' : '' ?>"><?= h($docMeta['badge']) ?></span>
                <dl class="print-ctrl-meta">
                    <div><dt>Doc Code</dt><dd class="numeric"><?= h($docMeta['code']) ?></dd></div>
                    <div><dt>Generated</dt><dd class="numeric"><?= h($printedAt) ?></dd></div>
                </dl>
            </div>
        </header>

        <div class="print-title-block">
            <h1><?= h($docMeta['title']) ?></h1>
        </div>

        <?php if ($page === 'print_result'): ?>
            <p class="subtitle">Clinic-verified laboratory printout · Report <?= h($report['report_no'] ?: '#' . $report['id']) ?></p>
            <dl class="print-details">
                <div><dt>Employee Name</dt><dd><strong><?= h($report['full_name']) ?></strong></dd></div>
                <div><dt>Employee ID</dt><dd class="numeric"><?= h($report['employee_no']) ?></dd></div>
                <div><dt>Office / Unit</dt><dd><?= h($report['office']) ?></dd></div>
                <div><dt>Result Date</dt><dd class="numeric"><?= h(date_label($report['report_date'])) ?></dd></div>
                <div><dt>Laboratory Facility</dt><dd><?= h($report['laboratory'] ?: '—') ?></dd></div>
                <div><dt>Verified &amp; Approved By</dt><dd><?= h($report['reviewer'] ?: '—') ?></dd></div>
            </dl>
            <h2 class="print-section-title">Verified Laboratory Analytes</h2>
            <?php result_table($report['results']); ?>
            <?php if (!empty($report['clinic_notes'])): ?>
                <h2 class="print-section-title">Clinic Interpretation</h2>
                <div class="print-callout"><p><?= nl2br(h((string)$report['clinic_notes'])) ?></p></div>
            <?php endif; ?>
            <div class="signatures">
                <div><strong><?= h($report['reviewer'] ?: $preparedBy) ?></strong><span>Verifying Clinic Nurse / Medical Officer</span></div>
                <div><strong>Medical &amp; Dental Unit</strong><span>DepEd Regional Office I · Official Stamp</span></div>
            </div>
            <p class="print-note">This official summary reflects values confirmed by DepEd RO I clinic staff against the submitted original laboratory document. Protected under RA 10173 (Data Privacy Act of 2012).</p>

        <?php elseif ($page === 'print_visit'): ?>
            <p class="subtitle">Official DepEd RO I F023-style Health Examination &amp; Clinical Consultation Record</p>
            <dl class="print-details">
                <div><dt>Employee</dt><dd><strong><?= h($visit['full_name']) ?></strong> <span class="numeric">(<?= h($visit['employee_no']) ?>)</span></dd></div>
                <div><dt>Office / Unit</dt><dd><?= h($visit['office']) ?></dd></div>
                <div><dt>Position Title</dt><dd><?= h($visit['position_title'] ?: '—') ?></dd></div>
                <div><dt>Age / Sex</dt><dd><?= h(($visit['age_at_visit'] ?? '—') . ' / ' . ($visit['sex_at_visit'] ?: '—')) ?></dd></div>
                <div><dt>Date Examined</dt><dd class="numeric"><?= h(display_date($visit['visit_date'])) ?></dd></div>
                <div><dt>Attending Clinician</dt><dd><?= h($visit['provider_name']) ?> · <?= h(ROLE_LABELS[$visit['provider_role']] ?? $visit['provider_role']) ?></dd></div>
            </dl>
            <h2 class="print-section-title">Recorded Vital Signs</h2>
            <div class="print-kpi-strip is-compact">
                <div class="print-kpi"><span>Blood Pressure</span><strong class="numeric"><?= ($visit['systolic'] && $visit['diastolic']) ? ((int)$visit['systolic'] . '/' . (int)$visit['diastolic'] . ' mmHg') : '—' ?></strong></div>
                <div class="print-kpi"><span>Pulse Rate</span><strong class="numeric"><?= !empty($visit['pulse']) ? ((int)$visit['pulse'] . ' bpm') : '—' ?></strong></div>
                <div class="print-kpi"><span>Temperature / SpO₂</span><strong class="numeric"><?= h(trim(($visit['temperature'] ? $visit['temperature'] . ' °C' : '') . ($visit['spo2'] ? ' · ' . $visit['spo2'] . '%' : ''), ' ·') ?: '—') ?></strong></div>
                <div class="print-kpi"><span>Disposition</span><strong><?= h($visit['disposition'] ?: '—') ?></strong></div>
            </div>
            <h2 class="print-section-title">Clinical SOAP Notes &amp; Plan</h2>
            <dl class="print-notes">
                <?php foreach (['chief_complaint' => 'Chief Complaint', 'subjective_findings' => 'Subjective Findings',
                    'objective_findings' => 'Objective Findings', 'assessment' => 'Clinical Assessment', 'plan' => 'Plan',
                    'treatment' => 'Treatment Administered', 'prescription' => 'Prescribed Medicines',
                    'disposition' => 'Disposition / Outcome'] as $key => $label): ?>
                    <div><dt><?= h($label) ?></dt><dd><?= nl2br(h($visit[$key] ?: '—')) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <div class="signatures">
                <div><strong><?= h($visit['provider_name']) ?></strong><span>Attending Physician / Nurse Signature</span></div>
                <div><strong class="numeric"><?= h(trim($visit['license_no'] . ' ' . $visit['ptr_no']) ?: '—') ?></strong><span>PRC License / PTR Number</span></div>
            </div>
            <p class="print-note">Confidential medical examination record protected under the Data Privacy Act of 2012 (RA 10173).</p>

        <?php elseif ($page === 'print_ape'):
            $apeSys = $profile['systolic'] ?? null;
            $apeDia = $profile['diastolic'] ?? null;
            $apeBpTxt = ($apeSys !== null && $apeDia !== null && $apeSys !== '' && $apeDia !== '')
                ? ((int)$apeSys . '/' . (int)$apeDia . ' mmHg') : '—';
            $apePulseTxt = (!empty($profile['pulse'])) ? ((int)$profile['pulse'] . ' bpm') : '—';
            $apeW = isset($profile['weight_kg']) && is_numeric($profile['weight_kg']) && (float)$profile['weight_kg'] > 0 ? (float)$profile['weight_kg'] : null;
            $apeH = isset($profile['height_m']) && is_numeric($profile['height_m']) && (float)$profile['height_m'] > 0 ? (float)$profile['height_m'] : null;
            $apeBmiTxt = ($apeW !== null && $apeH !== null) ? number_format($apeW / ($apeH * $apeH), 1) . ' kg/m²' : '—';
            $labsRecv = (int)($labCounts['received'] ?? 0);
            $labsAppr = (int)($labCounts['approved'] ?? 0);
            $assessorName = !empty($apeAssessor['display_name']) ? (string)$apeAssessor['display_name'] : '—';
        ?>
            <p class="subtitle">Official DepEd Regional Office I Employee Health Record · APE Cycle <?= (int)$year ?></p>
            <dl class="print-details">
                <div><dt>Employee Name</dt><dd><strong><?= h($employee['full_name']) ?></strong></dd></div>
                <div><dt>Employee ID</dt><dd class="numeric"><?= h($employee['employee_no']) ?></dd></div>
                <div><dt>Office / Unit</dt><dd><?= h($employee['office']) ?></dd></div>
                <div><dt>Position / Status</dt><dd><?= h(trim(($employee['position_title'] ?: '') . ' · ' . ($employee['employment_status'] ?: ''), ' ·') ?: '—') ?></dd></div>
                <div><dt>Date of Birth / Sex</dt><dd><?= h(($employee['birth_date'] ? display_date($employee['birth_date']) : '—') . ' / ' . ($employee['sex'] ?: '—')) ?></dd></div>
                <div><dt>Contact Number</dt><dd class="numeric"><?= h($employee['contact_no'] ?: '—') ?></dd></div>
                <div><dt>Profile Submitted</dt><dd><?= h(!empty($profile['profile_received_at']) ? date_label((string)$profile['profile_received_at']) : 'Not yet submitted') ?></dd></div>
                <div><dt>Cycle Laboratory Status</dt><dd class="numeric"><?= $labsRecv > 0 ? ($labsAppr . ' approved of ' . $labsRecv . ' uploaded') : 'No laboratory reports for ' . (int)$year ?></dd></div>
            </dl>
            <h2 class="print-section-title">Baseline Measurements</h2>
            <table class="print-vitals-table">
                <thead>
                    <tr><th>Blood Pressure</th><th>Pulse</th><th>Weight</th><th>Height</th><th>Computed BMI</th><th>Blood Type</th></tr>
                </thead>
                <tbody>
                    <tr class="numeric">
                        <td><?= h($apeBpTxt) ?></td>
                        <td><?= h($apePulseTxt) ?></td>
                        <td><?= h($apeW !== null ? number_format($apeW, 1) . ' kg' : '—') ?></td>
                        <td><?= h($apeH !== null ? number_format($apeH, 2) . ' m' : '—') ?></td>
                        <td><?= h($apeBmiTxt) ?></td>
                        <td><?= h($profile['blood_type'] ?: '—') ?></td>
                    </tr>
                </tbody>
            </table>
            <h2 class="print-section-title">Medical &amp; Health History</h2>
            <dl class="print-notes">
                <?php foreach (APE_FIELDS as $fieldKey => $fieldLabel): ?>
                    <div><dt><?= h($fieldLabel) ?></dt><dd><?= nl2br(h(trim((string)($profile[$fieldKey] ?? '')) !== '' ? (string)$profile[$fieldKey] : 'None reported')) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <h2 class="print-section-title">Clinician Assessment</h2>
            <dl class="print-details">
                <div><dt>Assessment Status</dt><dd><span class="print-pill <?= !empty($profile['assessed_at']) ? 'is-ok' : 'is-warn' ?>"><?= !empty($profile['assessed_at']) ? '✓ Assessed' : '▲ Pending assessment' ?></span></dd></div>
                <div><dt>Assessment Date</dt><dd class="numeric"><?= h(!empty($profile['assessment_date']) ? display_date((string)$profile['assessment_date']) : (!empty($profile['assessed_at']) ? date_label((string)$profile['assessed_at']) : '—')) ?></dd></div>
                <div><dt>Assessing Clinician</dt><dd><?= h($assessorName) ?></dd></div>
                <div><dt>Printed On</dt><dd class="numeric"><?= h($printedAt) ?></dd></div>
            </dl>
            <div class="print-callout">
                <strong>Clinician Assessment &amp; Remarks</strong>
                <p><?= nl2br(h(trim((string)($profile['clinical_assessment'] ?? '')) !== '' ? (string)$profile['clinical_assessment'] : 'Pending DepEd RO I clinic physician / nurse review.')) ?></p>
            </div>
            <div class="signatures">
                <div><strong><?= h($employee['full_name']) ?></strong><span>Employee Signature Over Printed Name</span></div>
                <div><strong><?= h($assessorName !== '—' ? $assessorName : 'Medical Officer / Clinic Nurse') ?></strong><span>Attending Clinic Physician / Nurse Signature</span></div>
            </div>
            <p class="print-note">Confidential medical record protected under the Data Privacy Act of 2012 (RA 10173). Verify original signed documents with the DepEd Regional Office I Medical &amp; Dental Unit.</p>

        <?php elseif ($page === 'print_ape_roster'):
            $totRoster = (int)($apeGapCounts['all'] ?? count($apeRoster));
            $totAssessed = (int)($apeGapCounts['assessed'] ?? 0);
            $totIncomp = (int)($apeGapCounts['not_submitted'] ?? 0);
            $compPct = $totRoster > 0 ? (int)round(($totAssessed / $totRoster) * 100) : 0;
            $filterBits = ['Active Personnel Only (Archived Excluded)'];
            if (!empty($apeDiv) && isset($apeDivisions[$apeDiv])) {
                $filterBits[] = 'Division: ' . $apeDivisions[$apeDiv];
            }
            if (($apeEmpCat ?? 'all') !== 'all') {
                $filterBits[] = 'Classification: ' . strtoupper(str_replace('_', '-', (string)$apeEmpCat));
            }
            if ($search !== '') {
                $filterBits[] = 'Search: "' . $search . '"';
            }
        ?>
            <p class="subtitle"><?= h(implode(' · ', $filterBits)) ?></p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Active Scope Roster</span><strong class="numeric"><?= $totRoster ?></strong></div>
                <div class="print-kpi"><span>Shown in Report</span><strong class="numeric"><?= count($apeRoster) ?></strong></div>
                <div class="print-kpi"><span>Incomplete / Not Submitted</span><strong class="numeric"><?= $totIncomp ?></strong></div>
                <div class="print-kpi"><span>Assessed Compliance</span><strong class="numeric"><?= $totAssessed ?> (<?= $compPct ?>%)</strong></div>
            </div>
            <div class="table-scroll">
                <table class="register-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Employee ID</th>
                            <th>Full Name</th>
                            <th>Office / Unit</th>
                            <th>Employment</th>
                            <th>APE Profile</th>
                            <th>Lab Results</th>
                            <th>Assessment</th>
                            <th>Status / Missing</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($apeRoster as $idx => $item):
                            $pDone = $item['profile_received_at'] !== null;
                            $lCnt = (int)$item['labs_received'];
                            $aDone = $item['assessed_at'] !== null;
                        ?>
                            <tr>
                                <td class="numeric"><?= $idx + 1 ?></td>
                                <td class="numeric"><?= h($item['employee_no']) ?></td>
                                <td><strong><?= h($item['full_name']) ?></strong></td>
                                <td><?= h($item['office']) ?></td>
                                <td><?= h($item['emp_parsed']['badge'] ?? '—') ?></td>
                                <td><span class="print-pill <?= $pDone ? 'is-ok' : 'is-warn' ?>"><?= $pDone ? '✓ Received' : '◆ Missing' ?></span></td>
                                <td class="numeric"><span class="print-pill <?= $lCnt > 0 ? 'is-ok' : 'is-warn' ?>"><?= $lCnt > 0 ? ($lCnt . ' in · ' . (int)$item['labs_approved'] . ' ok') : '◆ None' ?></span></td>
                                <td><span class="print-pill <?= $aDone ? 'is-ok' : 'is-neutral' ?>"><?= $aDone ? '✓ Assessed' : '▲ Pending' ?></span></td>
                                <td><?= h($item['missing_summary']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$apeRoster): ?>
                            <tr><td colspan="9" class="print-empty">No active personnel match the selected APE filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>Medical Officer IV / Clinic Head</strong><span>Noted by · DepEd RO I Medical &amp; Dental Unit</span></div>
            </div>
            <p class="print-note">Generated from active DepEd RO I personnel records. Retired and archived staff are automatically excluded from compliance counts. Protected under RA 10173.</p>

        <?php elseif ($page === 'print_summary'):
            $officeTotals = [];
            $sumR = $sumP = $sumL = $sumA = 0;
            foreach ($apeRoster as $it) {
                $off = $it['office'];
                $officeTotals[$off] ??= ['r' => 0, 'p' => 0, 'l' => 0, 'a' => 0];
                $officeTotals[$off]['r']++;
                $pIn = $it['profile_received_at'] !== null ? 1 : 0;
                $lIn = (int)$it['labs_received'] > 0 ? 1 : 0;
                $aIn = $it['assessed_at'] !== null ? 1 : 0;
                $officeTotals[$off]['p'] += $pIn;
                $officeTotals[$off]['l'] += $lIn;
                $officeTotals[$off]['a'] += $aIn;
                $sumR++; $sumP += $pIn; $sumL += $lIn; $sumA += $aIn;
            }
            $sumPct = $sumR > 0 ? (int)round(($sumA / $sumR) * 100) : 0;
            $services = [];
            foreach ($visits as $v) {
                $services[$v['reason']] = ($services[$v['reason']] ?? 0) + 1;
            }
            arsort($services);
            $monthHeading = (new DateTimeImmutable($from))->format('F Y');
        ?>
            <p class="subtitle">APE Cycle <?= (int)$year ?> Division Compliance &amp; <?= h($monthHeading) ?> Clinic Services Overview</p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Active Roster</span><strong class="numeric"><?= $sumR ?></strong></div>
                <div class="print-kpi"><span>Profiles Received</span><strong class="numeric"><?= $sumP ?></strong></div>
                <div class="print-kpi"><span>Labs Uploaded</span><strong class="numeric"><?= $sumL ?></strong></div>
                <div class="print-kpi"><span>Assessed (<?= $sumPct ?>%)</span><strong class="numeric"><?= $sumA ?> / <?= $sumR ?></strong></div>
                <div class="print-kpi"><span><?= h($monthHeading) ?> Visits</span><strong class="numeric"><?= count($visits) ?></strong></div>
            </div>
            <h2 class="print-section-title"><?= (int)$year ?> APE Completion by Office / Unit</h2>
            <table>
                <thead>
                    <tr><th>Office / Division</th><th>Active Roster</th><th>Profiles</th><th>Labs</th><th>Assessed</th><th>Pending</th><th>Completion</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($officeTotals as $offName => $tot):
                        $pct = $tot['r'] > 0 ? (int)round(($tot['a'] / $tot['r']) * 100) : 0;
                    ?>
                        <tr>
                            <td><strong><?= h($offName) ?></strong></td>
                            <td class="numeric"><?= $tot['r'] ?></td>
                            <td class="numeric"><?= $tot['p'] ?></td>
                            <td class="numeric"><?= $tot['l'] ?></td>
                            <td class="numeric"><?= $tot['a'] ?></td>
                            <td class="numeric"><?= max(0, $tot['r'] - $tot['a']) ?></td>
                            <td class="numeric"><strong><?= $pct ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="print-total-row">
                        <td><strong>REGIONAL OFFICE TOTAL</strong></td>
                        <td class="numeric"><strong><?= $sumR ?></strong></td>
                        <td class="numeric"><strong><?= $sumP ?></strong></td>
                        <td class="numeric"><strong><?= $sumL ?></strong></td>
                        <td class="numeric"><strong><?= $sumA ?></strong></td>
                        <td class="numeric"><strong><?= max(0, $sumR - $sumA) ?></strong></td>
                        <td class="numeric"><strong><?= $sumPct ?>%</strong></td>
                    </tr>
                </tbody>
            </table>
            <h2 class="print-section-title">Monthly Clinic Services — <?= h($monthHeading) ?></h2>
            <table>
                <thead><tr><th>Service / Reason for Visit</th><th>Visits Recorded</th></tr></thead>
                <tbody>
                    <?php foreach ($services as $reason => $cnt): ?>
                        <tr><td><?= h($reason) ?></td><td class="numeric"><strong><?= $cnt ?></strong></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$services): ?>
                        <tr><td colspan="2" class="print-empty">No clinic visits recorded in <?= h($monthHeading) ?>.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>Medical Officer IV / Chief, ESSD</strong><span>Noted by · DepEd Regional Office I</span></div>
            </div>
            <p class="print-note">Official statistical summary generated by DepEd RO I Employee Health Portal. Protected under RA 10173.</p>

        <?php elseif ($page === 'print_followups'):
            $fuCounts = $clinicFollowups['counts'] ?? ['all' => 0, 'overdue' => 0, 'due_soon' => 0, 'recall' => 0, 'upcoming' => 0];
            $fuItems = $clinicFollowups['items'] ?? [];
        ?>
            <p class="subtitle">Scheduled clinic follow-ups plus employees with elevated BP (≥140/90) or flagged approved lab values</p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Total Queue</span><strong class="numeric"><?= (int)$fuCounts['all'] ?></strong></div>
                <div class="print-kpi"><span>Overdue</span><strong class="numeric"><?= (int)$fuCounts['overdue'] ?></strong></div>
                <div class="print-kpi"><span>Due ≤ 7 Days</span><strong class="numeric"><?= (int)$fuCounts['due_soon'] ?></strong></div>
                <div class="print-kpi"><span>Preventive Recall</span><strong class="numeric"><?= (int)$fuCounts['recall'] ?></strong></div>
            </div>
            <div class="table-scroll">
                <table class="register-table">
                    <thead><tr><th>Priority Status</th><th>Due / Event Date</th><th>Employee ID</th><th>Employee Name</th><th>Office</th><th>Contact</th><th>Source</th><th>Clinical Reason / Details</th></tr></thead>
                    <tbody>
                        <?php foreach ($fuItems as $it): ?>
                            <tr>
                                <td><span class="print-pill <?= $it['tone'] === 'danger' ? 'is-danger' : ($it['tone'] === 'amber' ? 'is-warn' : 'is-neutral') ?>"><?= h($it['status_label']) ?></span></td>
                                <td class="numeric"><?= h(display_date((string)$it['due_date'])) ?></td>
                                <td class="numeric"><?= h($it['employee_no']) ?></td>
                                <td><strong><?= h($it['full_name']) ?></strong></td>
                                <td><?= h($it['office']) ?></td>
                                <td class="numeric"><?= h($it['contact_no'] ?: '—') ?></td>
                                <td><?= h($it['source_label']) ?></td>
                                <td><strong><?= h($it['summary']) ?></strong><br><?= h($it['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$fuItems): ?><tr><td colspan="8" class="print-empty">No pending follow-ups or preventive recalls in this filter.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>Medical Officer / Clinic Nurse</strong><span>Follow-Up Action Verified By</span></div>
            </div>

        <?php elseif ($page === 'print_consults'):
            $cq = $consultPrintQueue ?? [];
        ?>
            <p class="subtitle">Online employee triage &amp; clinical consultation threads · Filter: <?= h(ucfirst((string)($cFilter ?? 'active'))) ?></p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Total Cases Listed</span><strong class="numeric"><?= count($cq) ?></strong></div>
                <div class="print-kpi"><span>Urgent / Red-Flag</span><strong class="numeric"><?= count(array_filter($cq, static fn(array $c): bool => !empty($c['red_flag_triggered']) || ($c['priority'] ?? '') === 'urgent')) ?></strong></div>
                <div class="print-kpi"><span>Doctor Escalated</span><strong class="numeric"><?= count(array_filter($cq, static fn(array $c): bool => ($c['assigned_role'] ?? '') === 'doctor')) ?></strong></div>
                <div class="print-kpi"><span>Filter View</span><strong><?= h(ucfirst((string)($cFilter ?? 'active'))) ?></strong></div>
            </div>
            <div class="table-scroll">
                <table class="register-table">
                    <thead><tr><th>Case</th><th>Employee</th><th>Office</th><th>Reason / Linked Metric</th><th>Priority</th><th>Status</th><th>Assigned</th><th>Last Activity</th></tr></thead>
                    <tbody>
                        <?php foreach ($cq as $it): ?>
                            <tr>
                                <td class="numeric">#<?= (int)$it['id'] ?></td>
                                <td><strong><?= h($it['full_name']) ?></strong><br><span class="numeric"><?= h($it['employee_no']) ?></span></td>
                                <td><?= h($it['office']) ?></td>
                                <td><?= h(consultation_reason_display($it)) ?><?php if ($it['source_kind'] !== 'general'): ?><br><?= h(trim($it['trigger_metric'] . ' ' . $it['trigger_value'] . ' ' . $it['trigger_unit'])) ?><?php endif; ?></td>
                                <td><span class="print-pill <?= !empty($it['red_flag_triggered']) || $it['priority'] === 'urgent' ? 'is-danger' : 'is-neutral' ?>"><?= h(CONSULT_PRIORITY_LABELS[$it['priority']] ?? $it['priority']) ?></span></td>
                                <td><?= h(CONSULT_STATUS_LABELS[$it['status']] ?? $it['status']) ?></td>
                                <td><?= $it['assigned_role'] === 'doctor' ? 'Clinic Physician' : 'Clinic Nurse' ?></td>
                                <td class="numeric"><?= h(substr((string)$it['last_activity_at'], 0, 16)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$cq): ?><tr><td colspan="8" class="print-empty">No consultation threads match this filter.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>DepEd RO I Medical &amp; Dental Unit</strong><span>Clinical Supervision</span></div>
            </div>

        <?php elseif ($page === 'print_diagnostics'):
            $dRows = $diagPrintRows ?? [];
            $dCat = (string)($diagCat ?? 'laboratory');
        ?>
            <p class="subtitle">Official DepEd RO I <?= h(ucfirst($dCat)) ?> Clinical Register · <?= count($dRows) ?> record(s)</p>
            <div class="table-scroll">
                <table class="register-table">
                    <?php if ($dCat === 'laboratory'): ?>
                        <thead><tr><th>Date</th><th>Employee</th><th>Office</th><th>Panel</th><th>Test / Analyte</th><th>Result</th><th>Reference Range</th><th>Laboratory</th><th>Remark</th></tr></thead>
                        <tbody>
                            <?php foreach ($dRows as $r): ?>
                                <tr>
                                    <td class="numeric"><?= h(date_label((string)($r['report_date'] ?: substr((string)$r['created_at'], 0, 10)))) ?></td>
                                    <td><strong><?= h($r['full_name']) ?></strong><br><span class="numeric"><?= h($r['employee_no']) ?></span></td>
                                    <td><?= h($r['office']) ?></td>
                                    <td><?= h($r['resolved_panel']) ?></td>
                                    <td><?= h($r['test_name']) ?></td>
                                    <td class="numeric"><strong><?= h(trim($r['result_value'] . ' ' . ($r['unit'] ?? ''))) ?></strong></td>
                                    <td class="numeric"><?= h($r['reference_range'] ?: '—') ?></td>
                                    <td><?= h($r['laboratory'] ?: '—') ?></td>
                                    <td><?= h($r['remark'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$dRows): ?><tr><td colspan="9" class="print-empty">No approved laboratory results match this filter.</td></tr><?php endif; ?>
                        </tbody>
                    <?php elseif ($dCat === 'ecg' || $dCat === 'xray'): ?>
                        <thead><tr><th>Date</th><th>Employee</th><th>Office</th><th>Modality</th><th>Facility</th><th>Status</th><th>Clinic Interpretation</th></tr></thead>
                        <tbody>
                            <?php foreach ($dRows as $r): ?>
                                <tr>
                                    <td class="numeric"><?= h(date_label((string)($r['report_date'] ?: substr((string)$r['created_at'], 0, 10)))) ?></td>
                                    <td><strong><?= h($r['full_name']) ?></strong><br><span class="numeric"><?= h($r['employee_no']) ?></span></td>
                                    <td><?= h($r['office']) ?></td>
                                    <td><?= h(strtoupper($dCat)) ?></td>
                                    <td><?= h($r['laboratory'] ?: '—') ?></td>
                                    <td><span class="print-pill <?= $r['review_status'] === 'reviewed' ? 'is-ok' : 'is-warn' ?>"><?= $r['review_status'] === 'reviewed' ? '✓ Approved' : '▲ Pending' ?></span></td>
                                    <td><?= nl2br(h($r['clinic_notes'] ?: '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$dRows): ?><tr><td colspan="7" class="print-empty">No <?= h(strtoupper($dCat)) ?> records match this filter.</td></tr><?php endif; ?>
                        </tbody>
                    <?php else: ?>
                        <thead><tr><th>Date</th><th>Employee</th><th>Office</th><th>Reason</th><th>Vitals</th><th>Assessment &amp; Plan</th><th>Disposition</th><th>Clinician</th></tr></thead>
                        <tbody>
                            <?php foreach ($dRows as $r): ?>
                                <tr>
                                    <td class="numeric"><?= h(date_label((string)$r['visit_date'])) ?></td>
                                    <td><strong><?= h($r['full_name']) ?></strong><br><span class="numeric"><?= h($r['employee_no']) ?></span></td>
                                    <td><?= h($r['office']) ?></td>
                                    <td><?= h($r['reason']) ?></td>
                                    <td class="numeric"><?= h(vitals_label($r)) ?></td>
                                    <td><?= nl2br(h(trim(implode("\n", array_filter([(string)($r['assessment'] ?? ''), (string)($r['plan'] ?? ''), (string)($r['treatment'] ?? '')]))) ?: '—')) ?></td>
                                    <td><?= h($r['disposition'] ?: '—') ?></td>
                                    <td><?= h($r['provider_name'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$dRows): ?><tr><td colspan="8" class="print-empty">No treatment records match this filter.</td></tr><?php endif; ?>
                        </tbody>
                    <?php endif; ?>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>Medical Officer IV</strong><span>DepEd RO I Medical &amp; Dental Unit</span></div>
            </div>

        <?php elseif ($page === 'print_bp_rounds'):
            $bpRows = $bpExportRows ?? [];
            $bpElev = count(array_filter($bpRows, static fn(array $r): bool => (int)$r['systolic'] >= 140 || (int)$r['diastolic'] >= 90));
            $bpBord = count(array_filter($bpRows, static fn(array $r): bool => !((int)$r['systolic'] >= 140 || (int)$r['diastolic'] >= 90) && ((int)$r['systolic'] >= 130 || (int)$r['diastolic'] >= 85)));
            $bpNorm = max(0, count($bpRows) - $bpElev - $bpBord);
        ?>
            <p class="subtitle">Confirmed clinic blood pressure monitoring readings saved to employee longitudinal records</p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Total Readings</span><strong class="numeric"><?= count($bpRows) ?></strong></div>
                <div class="print-kpi"><span>Elevated (≥140/90)</span><strong class="numeric"><?= $bpElev ?></strong></div>
                <div class="print-kpi"><span>Borderline (130–139 / 85–89)</span><strong class="numeric"><?= $bpBord ?></strong></div>
                <div class="print-kpi"><span>Normal Range</span><strong class="numeric"><?= $bpNorm ?></strong></div>
            </div>
            <div class="table-scroll">
                <table class="register-table">
                    <thead><tr><th>Date &amp; Time</th><th>Employee ID</th><th>Employee Name</th><th>Office / Unit</th><th>BP Reading</th><th>Pulse</th><th>Classification</th><th>Recorded By</th></tr></thead>
                    <tbody>
                        <?php foreach ($bpRows as $r):
                            $sys = (int)$r['systolic'];
                            $dia = (int)$r['diastolic'];
                            $isEl = $sys >= 140 || $dia >= 90;
                            $isBo = !$isEl && ($sys >= 130 || $dia >= 85);
                        ?>
                            <tr>
                                <td class="numeric"><?= h(display_date((string)$r['measured_date'])) ?><?= !empty($r['measured_time']) ? (' · ' . h((string)$r['measured_time'])) : '' ?></td>
                                <td class="numeric"><?= h($r['employee_no']) ?></td>
                                <td><strong><?= h($r['full_name']) ?></strong></td>
                                <td><?= h($r['office']) ?></td>
                                <td class="numeric"><strong><?= $sys ?>/<?= $dia ?> mmHg</strong></td>
                                <td class="numeric"><?= !empty($r['pulse']) ? ((int)$r['pulse'] . ' bpm') : '—' ?></td>
                                <td><span class="print-pill <?= $isEl ? 'is-danger' : ($isBo ? 'is-warn' : 'is-ok') ?>"><?= $isEl ? '◆ Elevated' : ($isBo ? '▲ Borderline' : '✓ Normal') ?></span></td>
                                <td><?= h($r['recorded_by_name'] ?: 'Clinic Staff') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$bpRows): ?><tr><td colspan="8" class="print-empty">No confirmed Daily BP Round readings recorded yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · <?= h($preparedRole) ?></span></div>
                <div><strong>Medical Officer / Nurse Supervisor</strong><span>DepEd RO I Medical &amp; Dental Unit</span></div>
            </div>

        <?php elseif ($page === 'print_personnel'):
            $pRows = $personnelRows ?? [];
            $pCounts = $personnelCounts ?? ['active' => 0, 'archived' => 0, 'all' => 0, 'permanent' => 0, 'non_plantilla' => 0];
            $pScope = (string)($selectedScope ?? 'active');
        ?>
            <p class="subtitle">Official ICT Personnel Directory — Non-Clinical HR &amp; Account Masterlist (Zero Medical Information)</p>
            <div class="print-kpi-strip">
                <div class="print-kpi"><span>Total Masterlist</span><strong class="numeric"><?= (int)$pCounts['all'] ?></strong></div>
                <div class="print-kpi"><span>Active Personnel</span><strong class="numeric"><?= (int)$pCounts['active'] ?></strong></div>
                <div class="print-kpi"><span>Archived / Separated</span><strong class="numeric"><?= (int)$pCounts['archived'] ?></strong></div>
                <div class="print-kpi"><span>Shown in Export</span><strong class="numeric"><?= count($pRows) ?></strong></div>
            </div>
            <div class="table-scroll">
                <table class="register-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Employee ID</th>
                            <th>Full Name</th>
                            <th>Office / Unit</th>
                            <th>Position</th>
                            <th>Classification</th>
                            <th>Directory Status</th>
                            <?php if ($pScope !== 'active'): ?>
                                <th>Separation Reason &amp; Date</th>
                                <th>Remarks</th>
                            <?php else: ?>
                                <th>Portal Email</th>
                                <th>Workspace Role</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pRows as $idx => $p):
                            $isAct = (int)$p['active'] === 1;
                        ?>
                            <tr>
                                <td class="numeric"><?= $idx + 1 ?></td>
                                <td class="numeric"><?= h($p['employee_no']) ?></td>
                                <td><strong><?= h($p['full_name']) ?></strong></td>
                                <td><?= h($p['office']) ?></td>
                                <td><?= h($p['position_title'] ?: '—') ?></td>
                                <td><?= h($p['emp_parsed']['badge'] ?? '—') ?></td>
                                <td><span class="print-pill <?= $isAct ? 'is-ok' : 'is-warn' ?>"><?= $isAct ? '✓ Active' : '◆ Archived' ?></span></td>
                                <?php if ($pScope !== 'active'): ?>
                                    <td><?= $isAct ? '—' : h($p['archive_reason_label'] . (!empty($p['separation_date']) ? ' · ' . display_date((string)$p['separation_date']) : '')) ?></td>
                                    <td><?= $isAct ? '—' : h($p['archive_note'] ?: '—') ?></td>
                                <?php else: ?>
                                    <td><?= h($p['email'] ?: 'Unlinked') ?></td>
                                    <td><?= !empty($p['role']) ? h(ROLE_LABELS[$p['role']] ?? (string)$p['role']) : '—' ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$pRows): ?><tr><td colspan="9" class="print-empty">No personnel records match this directory filter.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Prepared by · ICT Unit (ORD)</span></div>
                <div><strong>Head, ICT Unit / Administrative Officer V</strong><span>Verified by · DepEd Regional Office I</span></div>
            </div>
            <p class="print-note">Official non-clinical personnel directory generated by DepEd RO I ICT Unit. Archived records retain separated/retired employee identifiers while disabling portal sign-in.</p>

        <?php else: ?>
            <p class="subtitle">F010-style clinic treatment register · <?= h(date_label($from)) ?>
                <?= ($registerDay ?? '') && valid_date((string)$registerDay) ? '' : ' to ' . h(date_label((new DateTimeImmutable($before))->modify('-1 day')->format('Y-m-d'))) ?></p>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Daily treatment register"><table class="register-table">
                <thead><tr><th>Date</th><th>Employee</th><th>Age / Sex</th><th>Office / Designation</th><th>Vital Signs</th><th>Chief Complaint</th><th>Assessment / Treatment</th><th>Prescribed Medicines</th><th>Employee Signature</th><th>Attending Staff</th></tr></thead>
                <tbody>
                <?php foreach ($visits as $entry): ?>
                    <tr>
                        <td class="numeric"><?= h(date_label($entry['visit_date'])) ?></td>
                        <td><strong><?= h($entry['full_name']) ?></strong><br><span class="numeric"><?= h($entry['employee_no']) ?></span></td>
                        <td><?= h(($entry['age_at_visit'] ?? '—') . ' / ' . ($entry['sex_at_visit'] ?: '—')) ?></td>
                        <td><?= h($entry['office']) ?><br><?= h($entry['position_title']) ?></td>
                        <td class="numeric"><?= h(vitals_label($entry)) ?></td>
                        <td><?= nl2br(h($entry['chief_complaint'] ?: $entry['reason'])) ?></td>
                        <td><?= nl2br(h(implode("\n", array_filter([$entry['assessment'], $entry['treatment']])) ?: '—')) ?></td>
                        <td><?= nl2br(h($entry['prescription'] ?: '—')) ?></td>
                        <td></td>
                        <td><?= h($entry['provider_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visits): ?><tr><td colspan="10" class="print-empty">No clinic visits recorded in this period.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <div class="signatures">
                <div><strong><?= h($preparedBy) ?></strong><span>Nurse on Duty / Prepared by</span></div>
                <div><strong>Medical Officer IV</strong><span>Noted by · DepEd RO I Medical &amp; Dental Unit</span></div>
            </div>
            <p class="print-note">Official DepEd RO I F010-style Daily Treatment Register. Protected under RA 10173 (Data Privacy Act of 2012).</p>
        <?php endif; ?>

        <footer class="print-sheet-foot">
            <span>DepEd Regional Office I · Employee Health Portal</span>
            <span class="numeric"><?= h($docMeta['code']) ?> · <?= h($printedAt) ?></span>
        </footer>
    </main>
</body>
</html>
