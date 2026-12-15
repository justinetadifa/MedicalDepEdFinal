<?php
declare(strict_types=1);

/**
 * Standalone printable templates formatted for browser Print / Save as PDF (public/assets/print.css):
 * - 'print_result':   Approved laboratory results summary (available only after clinic review).
 * - 'print_visit':    F023-style individual clinic examination record with signature/license lines.
 * - 'print_register': F010-style daily or monthly clinic treatment register.
 * - 'print_ape':      Annual Physical Examination (APE) health profile & clinician assessment.
 */

$isRegister = $page === 'print_register';
$printTitle = match ($page) {
    'print_result' => 'Laboratory results',
    'print_visit' => 'Health examination record',
    'print_ape' => 'Annual Physical Examination Profile (' . (int)$year . ')',
    default => 'Daily treatment register',
};
$back = match ($page) {
    'print_result' => url('report', ['id' => $report['id']]),
    'print_visit' => url('visit', ['id' => $visit['id']]),
    'print_ape' => url('profile', $clinic ? ['id' => $employee['id'], 'year' => $year] : ['year' => $year]),
    default => url('visits', ['month' => substr($from, 0, 7)]),
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($printTitle) ?></title>
    <!-- Browser tab favicon (zoomed & sharpened from browserLogo.png); print letterhead uses assets/medical-logo.png -->
    <link rel="icon" type="image/png" sizes="256x256" href="<?= h(asset_url('assets/browser-icon.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= h(asset_url('assets/apple-touch-icon.png')) ?>">
    <link rel="shortcut icon" href="<?= h(asset_url('favicon.ico')) ?>">
    <link rel="stylesheet" href="assets/font.css">
    <link rel="stylesheet" href="assets/print.css">
    <script src="assets/app.js" defer></script>
</head>
<body class="<?= $isRegister ? 'register' : '' ?>">
    <nav class="print-toolbar" aria-label="Print controls">
        <a href="<?= h($back) ?>">← Back to record</a>
        <button type="button" data-print>Print / Save as PDF</button>
    </nav>
    <main class="print-sheet">
        <header class="print-header">
            <div class="print-brand">
                <img class="print-logo" src="assets/medical-logo.png" alt="DepEd Regional Office I Employee Health Portal logo">
                <div><strong>Department of Education · Regional Office I</strong><span>Employee health records</span></div>
            </div>
            <p>Confidential</p>
        </header>
        <h1><?= h($printTitle) ?></h1>
        <?php if ($page === 'print_result'): ?>
            <p class="subtitle">Clinic-reviewed report <?= h($report['report_no'] ?: '#' . $report['id']) ?></p>
            <dl class="print-details">
                <div><dt>Employee</dt><dd><?= h($report['full_name']) ?></dd></div>
                <div><dt>Employee ID</dt><dd><?= h($report['employee_no']) ?></dd></div>
                <div><dt>Office</dt><dd><?= h($report['office']) ?></dd></div>
                <div><dt>Result date</dt><dd><?= h(date_label($report['report_date'])) ?></dd></div>
                <div><dt>Laboratory</dt><dd><?= h($report['laboratory'] ?: '—') ?></dd></div>
                <div><dt>Reviewed by</dt><dd><?= h($report['reviewer'] ?: '—') ?></dd></div>
            </dl>
            <?php result_table($report['results']); ?>
            <p class="print-note">This copy contains the results reviewed by the clinic. Refer to the original laboratory document for its full findings.</p>
        <?php elseif ($page === 'print_visit'): ?>
            <p class="subtitle">F023-style clinic examination printout</p>
            <dl class="print-details">
                <div><dt>Employee</dt><dd><?= h($visit['full_name'] . ' · ' . $visit['employee_no']) ?></dd></div>
                <div><dt>Office / unit</dt><dd><?= h($visit['office']) ?></dd></div>
                <div><dt>Position</dt><dd><?= h($visit['position_title'] ?: '—') ?></dd></div>
                <div><dt>Age / sex</dt><dd><?= h(($visit['age_at_visit'] ?? '—') . ' / ' . ($visit['sex_at_visit'] ?: '—')) ?></dd></div>
                <div><dt>Date examined</dt><dd><?= h(display_date($visit['visit_date'])) ?></dd></div>
                <div><dt>Attending staff</dt><dd><?= h($visit['provider_name']) ?></dd></div>
            </dl>
            <dl class="print-notes">
                <div><dt>Vital signs</dt><dd><?= h(vitals_label($visit)) ?></dd></div>
                <?php foreach (['chief_complaint' => 'Chief complaint', 'subjective_findings' => 'Subjective findings',
                    'objective_findings' => 'Objective findings', 'assessment' => 'Assessment', 'plan' => 'Plan',
                    'treatment' => 'Treatment', 'prescription' => 'Prescribed medicines', 'disposition' => 'Disposition'] as $key => $label): ?>
                    <div><dt><?= h($label) ?></dt><dd><?= nl2br(h($visit[$key] ?: '—')) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <div class="signatures"><div>Physician name and signature</div><div>License / PTR <?= h(trim($visit['license_no'] . ' ' . $visit['ptr_no'])) ?></div></div>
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
                <div><dt>Employee name</dt><dd><?= h($employee['full_name']) ?></dd></div>
                <div><dt>Employee ID</dt><dd class="numeric"><?= h($employee['employee_no']) ?></dd></div>
                <div><dt>Office / unit</dt><dd><?= h($employee['office']) ?></dd></div>
                <div><dt>Position / status</dt><dd><?= h(trim(($employee['position_title'] ?: '') . ' · ' . ($employee['employment_status'] ?: ''), ' ·') ?: '—') ?></dd></div>
                <div><dt>Date of birth / Sex</dt><dd><?= h(($employee['birth_date'] ? display_date($employee['birth_date']) : '—') . ' / ' . ($employee['sex'] ?: '—')) ?></dd></div>
                <div><dt>Contact number</dt><dd class="numeric"><?= h($employee['contact_no'] ?: '—') ?></dd></div>
                <div><dt>Profile submitted</dt><dd><?= h(!empty($profile['profile_received_at']) ? date_label((string)$profile['profile_received_at']) : 'Not yet submitted') ?></dd></div>
                <div><dt>Cycle laboratory status</dt><dd class="numeric"><?= $labsRecv > 0 ? ($labsAppr . ' approved of ' . $labsRecv . ' received') : 'No laboratory reports for ' . (int)$year ?></dd></div>
            </dl>
            <h2 class="print-section-title">Baseline measurements</h2>
            <table class="print-vitals-table">
                <thead>
                    <tr><th>Blood pressure</th><th>Pulse</th><th>Weight</th><th>Height</th><th>Computed BMI</th><th>Blood type</th></tr>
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
            <h2 class="print-section-title">Medical &amp; health history</h2>
            <dl class="print-notes">
                <?php foreach (APE_FIELDS as $fieldKey => $fieldLabel): ?>
                    <div><dt><?= h($fieldLabel) ?></dt><dd><?= nl2br(h(trim((string)($profile[$fieldKey] ?? '')) !== '' ? (string)$profile[$fieldKey] : 'None reported')) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <h2 class="print-section-title">Clinic assessment</h2>
            <dl class="print-details">
                <div><dt>Assessment status</dt><dd><?= !empty($profile['assessed_at']) ? 'Assessed' : 'Awaiting clinician assessment' ?></dd></div>
                <div><dt>Assessment date</dt><dd><?= h(!empty($profile['assessment_date']) ? display_date((string)$profile['assessment_date']) : (!empty($profile['assessed_at']) ? date_label((string)$profile['assessed_at']) : '—')) ?></dd></div>
                <div><dt>Assessing clinician</dt><dd><?= h($assessorName) ?></dd></div>
                <div><dt>Printed on</dt><dd class="numeric"><?= h(date('M j, Y g:i A')) ?></dd></div>
            </dl>
            <dl class="print-notes">
                <div><dt>Clinician assessment notes</dt><dd><?= nl2br(h(trim((string)($profile['clinical_assessment'] ?? '')) !== '' ? (string)$profile['clinical_assessment'] : 'Pending clinic physician / nurse review.')) ?></dd></div>
            </dl>
            <div class="signatures">
                <div>Employee signature over printed name</div>
                <div>Attending clinic physician / nurse signature</div>
            </div>
            <p class="print-note">Confidential medical record protected under the Data Privacy Act of 2012 (RA 10173). Verify original signed documents with the DepEd Regional Office I Medical &amp; Dental Unit.</p>
        <?php else: ?>
            <p class="subtitle">F010-style clinic treatment printout · <?= h(date_label($from)) ?>
                <?= $registerDay && valid_date($registerDay) ? '' : ' to ' . h(date_label((new DateTimeImmutable($before))->modify('-1 day')->format('Y-m-d'))) ?></p>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Daily treatment register"><table class="register-table">
                <thead><tr><th>Date</th><th>Employee</th><th>Age / sex</th><th>Office / designation</th><th>Vital signs</th><th>Chief complaint</th><th>Assessment / treatment</th><th>Prescribed medicines</th><th>Employee signature</th><th>Attending staff / signature</th></tr></thead>
                <tbody>
                <?php foreach ($visits as $entry): ?>
                    <tr><td><?= h(date_label($entry['visit_date'])) ?></td><td><?= h($entry['full_name']) ?></td>
                        <td><?= h(($entry['age_at_visit'] ?? '—') . ' / ' . ($entry['sex_at_visit'] ?: '—')) ?></td>
                        <td><?= h($entry['office']) ?><br><?= h($entry['position_title']) ?></td>
                        <td><?= h(vitals_label($entry)) ?></td><td><?= nl2br(h($entry['chief_complaint'] ?: $entry['reason'])) ?></td>
                        <td><?= nl2br(h(implode("\n", array_filter([$entry['assessment'], $entry['treatment']])) ?: '—')) ?></td>
                        <td><?= nl2br(h($entry['prescription'] ?: '—')) ?></td><td></td><td><?= h($entry['provider_name']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$visits): ?><tr><td colspan="10">No visits in this period.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <div class="signatures"><div>Nurse on duty name and signature</div></div>
        <?php endif; ?>
    </main>
</body>
</html>
