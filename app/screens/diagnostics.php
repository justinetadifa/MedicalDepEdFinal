<?php
/**
 * Clinical Diagnostics and Treatment Hub (?page=diagnostics).
 *
 * Scoped to the signed-in employee in Employee mode or filterable across employees in Clinic mode:
 * - Laboratory: Approved panel results (Chemistry, Hematology, Urinalysis, Endocrinology/Tumor Markers)
 *   with keyword and date-range filters, plus clinical interpretations.
 * - ECG / X-Ray: Scanned attachments, structured viewers, and clinical interpretations.
 * - Treatment: Chronological clinic visits and employee-shared guidance.
 */

$diagCatMeta = [
    'laboratory' => [
        'title' => 'Laboratory Results',
        'short' => 'Laboratory',
        'icon' => 'flask',
        'upload_label' => $clinic ? 'Open Division Review Queue' : 'Upload Laboratory Result',
        'results_label' => 'Lab Results',
        'desc' => 'Filter longitudinal Chemistry, Hematology, Urinalysis, and Endocrinology results by test name and date.',
        'interp_desc' => 'Review clinician laboratory impressions alongside approved measurements and flagged reference comparisons.',
    ],
    'ecg' => [
        'title' => 'ECG Results',
        'short' => 'ECG',
        'icon' => 'ecg',
        'upload_label' => $clinic ? 'Open Division Review Queue' : 'Upload ECG Result',
        'results_label' => 'View ECG Results',
        'desc' => 'Inspect uploaded electrocardiogram tracings, scanned reports, and review status.',
        'interp_desc' => 'View and record formal physician/nurse ECG interpretations and rhythm impressions.',
    ],
    'xray' => [
        'title' => 'X-Ray Results',
        'short' => 'X-Ray',
        'icon' => 'xray',
        'upload_label' => $clinic ? 'Open Division Review Queue' : 'Upload X-Ray Result',
        'results_label' => 'View X-Ray Results',
        'desc' => 'Inspect uploaded Chest X-Ray films, radiology reports, and clinic approval status.',
        'interp_desc' => 'View and record formal radiology and physician Chest X-Ray interpretations.',
    ],
    'treatment' => [
        'title' => 'Treatment Record',
        'short' => 'Treatment',
        'icon' => 'visit',
        'upload_label' => $clinic ? 'Record Treatment / Visit' : 'Check Consultations',
        'results_label' => 'Treatment Record',
        'desc' => 'Chronological clinic treatments, prescribed medicines, dispositions, and follow-up schedules.',
        'interp_desc' => 'Clinical assessments, care plans, shareable clinician guidance, and follow-up instructions.',
    ],
];
$meta = $diagCatMeta[$diagCat];

$diagUrl = static function (array $overrides = []) use ($diagCat, $diagView, $diagPanel, $diagEmployeeId, $search, $diagFrom, $diagTo, $diagStatus, $clinic): string {
    $params = array_merge([
        'cat' => $diagCat,
        'view' => $diagView,
        'panel' => $diagPanel,
        'employee' => $clinic && $diagEmployeeId > 0 ? $diagEmployeeId : '',
        'q' => $search,
        'from' => $diagFrom,
        'to' => $diagTo,
        'status' => $diagStatus,
    ], $overrides);
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || ($k === 'status' && $v === 'all')) {
            continue;
        }
        $clean[$k] = $v;
    }
    return url('diagnostics', $clean);
};

$uploadHref = $clinic
    ? ($diagCat === 'treatment'
        ? url('visit_new', $diagEmployeeId > 0 ? ['employee' => $diagEmployeeId] : [])
        : url('reports', ['status' => 'needs_review']))
    : ($diagCat === 'treatment'
        ? url('consults')
        : url('intake', ['type' => $diagCat]));

$hasFilters = $search !== '' || $diagFrom !== '' || $diagTo !== '' || $diagPanel !== '' || $diagStatus !== 'all' || ($clinic && $diagEmployeeId > 0);

// Compute category KPI metrics
$diagPendingCount = 0;
$diagReviewedCount = 0;
$diagReturnedCount = 0;
$diagInterpretedCount = 0;
foreach ($diagReports as $rItem) {
    if (($rItem['review_status'] ?? '') === 'needs_review') {
        $diagPendingCount++;
    } elseif ($rItem['review_status'] === 'returned') {
        $diagReturnedCount++;
    } else {
        $diagReviewedCount++;
    }
    if (($clinic || $rItem['review_status'] === 'reviewed') && trim((string)($rItem['interpretation'] ?? '')) !== '') {
        $diagInterpretedCount++;
    }
}

$canSeeSource = static function (array $rep) use ($clinic, $user): bool {
    if (empty($rep['storage_key'])) {
        return false;
    }
    if ($clinic || ($rep['review_status'] ?? '') === 'reviewed') {
        return true;
    }
    return (int)($rep['submitted_by'] ?? 0) === (int)$user['id'];
};

$panelSlugMap = [
    'Chemistry' => 'chem',
    'Hematology' => 'hema',
    'Urinalysis' => 'urin',
    'Endocrinology/Tumor Markers' => 'endo',
    'Unclassified' => 'other',
];
$panelLabelMap = [
    'Chemistry' => 'Chemistry Result',
    'Hematology' => 'Hematology Result',
    'Urinalysis' => 'Urinalysis Result',
    'Endocrinology/Tumor Markers' => 'Endocrinology / Tumor Markers',
    'Unclassified' => 'Other Tests',
];
?>

<?php if ($clinic && $diagSelectedEmployee): ?>
    <?php require __DIR__ . '/chart-heading.php'; ?>
<?php endif; ?>

<div class="diag-shell">
    <div class="page-heading diag-heading">
        <div>
            <?php if ($clinic): ?>
                <span class="diag-kicker">
                    <?php ui_icon($meta['icon'], 'diag-kicker-icon'); ?>
                    <span><?= h($diagView === 'interpretation' ? $meta['short'] . ' · Clinical Interpretation' : ($diagView === 'trends' ? $meta['short'] . ' · Longitudinal Trends' : $meta['short'] . ' · Diagnostics Hub')) ?></span>
                </span>
            <?php endif; ?>
            <h1><?= h($diagView === 'interpretation' ? $meta['short'] . ' Interpretation' : ($diagView === 'trends' ? 'Biomarker Trends' : $meta['title'])) ?></h1>
            <p><?= h($diagView === 'interpretation' ? $meta['interp_desc'] : ($diagView === 'trends' ? 'Track longitudinal changes across clinic-approved laboratory readings, compare printed reference bands, and inspect exact report dates.' : $meta['desc'])) ?></p>
        </div>
        <div class="actions exp-btn-group">
            <?php if (!$clinic): ?>
                <a class="button secondary" href="<?= h(url('reports')) ?>">My uploads</a>
            <?php else:
                $dxExpParams = array_filter([
                    'cat' => $diagCat,
                    'panel' => $diagPanel,
                    'status' => $diagStatus === 'all' ? '' : $diagStatus,
                    'employee' => $diagEmployeeId ?: '',
                    'from' => $diagFrom,
                    'to' => $diagTo,
                    'q' => $search,
                ]);
            ?>
                <a class="button secondary" href="<?= h(url('export_diagnostics', $dxExpParams + ['format' => 'xlsx'])) ?>">
                    <?php ui_icon('download'); ?><span>Excel (.xlsx)</span>
                </a>
                <a class="button secondary" href="<?= h(url('print_diagnostics', $dxExpParams)) ?>">
                    <?php ui_icon('print'); ?><span>Print / Save PDF</span>
                </a>
            <?php endif; ?>
            <a class="button primary diag-upload-cta" href="<?= h($uploadHref) ?>">
                <?php ui_icon($clinic ? ($diagCat === 'treatment' ? 'visit' : 'overview') : ($diagCat === 'treatment' ? 'visit' : 'upload'), 'diag-btn-icon'); ?>
                <span><?= h($clinic ? ($diagCat === 'treatment' ? 'Record Treatment / Visit' : 'Division Review Queue') : ($diagCat === 'treatment' ? 'Consults' : 'Upload')) ?></span>
            </a>
        </div>
    </div>

    <!-- Category Switcher + View Mode (Results vs Interpretation) -->
    <div class="diag-nav-bar">
        <nav class="diag-cat-pills" aria-label="Diagnostic categories">
            <?php foreach ($diagCatMeta as $cKey => $cInfo): ?>
                <a class="diag-cat-pill<?= $diagCat === $cKey ? ' is-active' : '' ?>"
                   href="<?= h($diagUrl(['cat' => $cKey, 'panel' => '', 'status' => 'all'])) ?>">
                    <?php ui_icon($cInfo['icon'], 'diag-cat-icon'); ?>
                    <span><?= h($cInfo['short']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <nav class="diag-mode-switch<?= $diagCat === 'laboratory' ? ' has-trends' : '' ?>" aria-label="Display mode">
            <a class="diag-mode-btn<?= $diagView === 'results' ? ' is-active' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results'])) ?>">
                <?php ui_icon('eye', 'diag-mode-icon'); ?>
                <span><?= h($meta['results_label']) ?></span>
            </a>
            <?php if ($diagCat === 'laboratory'):
                $trendMultiCnt = (int)($diagBioTrends['summary']['multi_date'] ?? 0);
            ?>
                <a class="diag-mode-btn<?= $diagView === 'trends' ? ' is-active' : '' ?>"
                   href="<?= h($diagUrl(['view' => 'trends'])) ?>">
                    <?php ui_icon('chart', 'diag-mode-icon'); ?>
                    <span>Trends</span>
                    <?php if ($trendMultiCnt > 0): ?>
                        <strong class="diag-mode-count numeric"><?= $trendMultiCnt ?></strong>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <a class="diag-mode-btn<?= $diagView === 'interpretation' ? ' is-active' : '' ?>"
               href="<?= h($diagUrl(['view' => 'interpretation'])) ?>">
                <?php ui_icon('notes', 'diag-mode-icon'); ?>
                <span>Interpretation</span>
            </a>
        </nav>
    </div>

    <!-- 4-Card Clinic KPI Strip (clinic staff triage only — employees go straight to their results) -->
    <?php if ($clinic): ?>
    <?php if ($diagCat === 'laboratory'):
        $activePanelsCount = count(array_filter($diagPanelCounts, static fn(int $c): bool => $c > 0));
    ?>
        <div class="consult-kpi-strip" role="region" aria-label="Laboratory results summary">
            <div class="consult-kpi is-obsidian">
                <span class="consult-kpi-kicker">Approved readings</span>
                <strong class="numeric"><?= count($diagLabRowsAll) ?></strong>
                <small>Across <?= $activePanelsCount ?> lab <?= $activePanelsCount === 1 ? 'panel' : 'panels' ?></small>
            </div>
            <a class="consult-kpi is-gold-card<?= $diagView === 'results' && $diagStatus === 'needs_review' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results', 'status' => 'needs_review'])) ?>">
                <span class="consult-kpi-kicker">Pending OCR / Review</span>
                <strong class="numeric"><?= $diagPendingCount ?></strong>
                <small><?= $clinic ? 'Awaiting clinic approval' : 'Under clinic verification' ?></small>
            </a>
            <a class="consult-kpi<?= $diagView === 'results' && $diagStatus === 'reviewed' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results', 'status' => 'reviewed'])) ?>">
                <span class="consult-kpi-kicker">Approved Lab Files</span>
                <strong class="numeric"><?= $diagReviewedCount ?></strong>
                <small><?= count($diagReports) ?> total laboratory uploads</small>
            </a>
            <a class="consult-kpi<?= $diagView === 'interpretation' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'interpretation'])) ?>">
                <span class="consult-kpi-kicker">Interpretations</span>
                <strong class="numeric"><?= $diagInterpretedCount ?></strong>
                <small>With clinician impression</small>
            </a>
        </div>
    <?php elseif ($diagCat === 'ecg' || $diagCat === 'xray'): ?>
        <div class="consult-kpi-strip" role="region" aria-label="<?= h($meta['title']) ?> summary">
            <a class="consult-kpi is-obsidian<?= $diagStatus === 'all' && $diagView === 'results' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results', 'status' => 'all'])) ?>">
                <span class="consult-kpi-kicker">Uploaded <?= h($meta['short']) ?> files</span>
                <strong class="numeric"><?= count($diagReports) ?></strong>
                <small>Scanned reports &amp; images</small>
            </a>
            <a class="consult-kpi is-gold-card<?= $diagStatus === 'needs_review' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results', 'status' => 'needs_review'])) ?>">
                <span class="consult-kpi-kicker">Pending review</span>
                <strong class="numeric"><?= $diagPendingCount ?></strong>
                <small>Awaiting clinic confirmation</small>
            </a>
            <a class="consult-kpi<?= $diagStatus === 'reviewed' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'results', 'status' => 'reviewed'])) ?>">
                <span class="consult-kpi-kicker">Approved</span>
                <strong class="numeric"><?= $diagReviewedCount ?></strong>
                <small>Verified by clinic staff</small>
            </a>
            <a class="consult-kpi<?= $diagView === 'interpretation' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'interpretation'])) ?>">
                <span class="consult-kpi-kicker">Interpreted</span>
                <strong class="numeric"><?= $diagInterpretedCount ?></strong>
                <small>With doctor / nurse notes</small>
            </a>
        </div>
    <?php else:
        $rxCount = count(array_filter($diagTreatments, static fn(array $v): bool => trim((string)($v['prescription'] ?? '')) !== ''));
        $fuCount = count(array_filter($diagTreatments, static fn(array $v): bool => !empty($v['followup_date'])));
        $guideCount = count(array_filter($diagTreatments, static fn(array $v): bool => trim((string)($v['share_guidance'] ?? '')) !== '' || trim((string)($v['assessment'] ?? '')) !== ''));
    ?>
        <div class="consult-kpi-strip" role="region" aria-label="Treatment record summary">
            <div class="consult-kpi is-obsidian">
                <span class="consult-kpi-kicker">Treatment records</span>
                <strong class="numeric"><?= count($diagTreatments) ?></strong>
                <small>Official clinic visits</small>
            </div>
            <div class="consult-kpi is-gold-card">
                <span class="consult-kpi-kicker">With prescriptions</span>
                <strong class="numeric"><?= $rxCount ?></strong>
                <small>Prescribed medications logged</small>
            </div>
            <div class="consult-kpi">
                <span class="consult-kpi-kicker">Follow-ups</span>
                <strong class="numeric"><?= $fuCount ?></strong>
                <small>Scheduled return visits</small>
            </div>
            <a class="consult-kpi<?= $diagView === 'interpretation' ? ' is-selected' : '' ?>"
               href="<?= h($diagUrl(['view' => 'interpretation'])) ?>">
                <span class="consult-kpi-kicker">Assessments &amp; Guidance</span>
                <strong class="numeric"><?= $guideCount ?></strong>
                <small>Clinical interpretation notes</small>
            </a>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Streamlined Swiss Filter Console (1-Row Search + Collapsible Date Drawer + Clean Panel Pills) -->
    <?php $hasExtraFilter = $diagFrom !== '' || $diagTo !== '' || ($clinic && $diagEmployeeId > 0); ?>
    <section class="card diag-filter-card">
        <form method="get" class="diag-filter-form">
            <input type="hidden" name="page" value="diagnostics">
            <input type="hidden" name="cat" value="<?= h($diagCat) ?>">
            <input type="hidden" name="view" value="<?= h($diagView) ?>">
            <?php if ($diagPanel !== ''): ?>
                <input type="hidden" name="panel" value="<?= h($diagPanel) ?>">
            <?php endif; ?>
            <?php if ($diagStatus !== 'all'): ?>
                <input type="hidden" name="status" value="<?= h($diagStatus) ?>">
            <?php endif; ?>

            <div class="diag-filter-main-row">
                <label class="diag-filter-field diag-filter-grow">
                    <span class="sr-only"><?= $diagCat === 'laboratory' ? 'Filter by Test / Keyword' : ($diagCat === 'treatment' ? 'Filter by Reason / Treatment' : 'Filter by Facility / Report') ?></span>
                    <div class="search-input">
                        <?php ui_icon('search'); ?>
                        <input class="search-field" type="search" name="q" maxlength="100"
                               value="<?= h($search) ?>"
                               placeholder="<?= $diagCat === 'laboratory' ? 'Search test name, lab, or remark' : ($diagCat === 'treatment' ? 'Search reason, medicine, or guidance' : 'Search facility, report no., or impression') ?>">
                    </div>
                </label>

                <div class="diag-filter-btns">
                    <button type="submit" class="button primary">Apply</button>
                    <?php if ($hasFilters): ?>
                        <a class="button secondary" href="<?= h(url('diagnostics', ['cat' => $diagCat, 'view' => $diagView])) ?>">Clear</a>
                    <?php endif; ?>
                </div>
            </div>

            <details class="diag-extra-drawer" <?= $hasExtraFilter ? 'open' : '' ?>>
                <summary class="diag-extra-summary">
                    <?php ui_icon('calendar', 'diag-extra-ic'); ?>
                    <span><?= $clinic ? 'Date range & employee filter' : 'Filter by date range' ?></span>
                    <?php if ($hasExtraFilter): ?><em class="diag-extra-active">Active</em><?php endif; ?>
                </summary>
                <div class="diag-extra-grid">
                    <?php if ($clinic): ?>
                        <label class="diag-filter-field diag-filter-emp">
                            <span>Employee</span>
                            <select name="employee">
                                <option value="">All employees</option>
                                <?php foreach ($diagEmployees as $empOpt): ?>
                                    <option value="<?= (int)$empOpt['id'] ?>" <?= $diagEmployeeId === (int)$empOpt['id'] ? 'selected' : '' ?>>
                                        <?= h($empOpt['full_name'] . ' · ' . $empOpt['office']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>

                    <label class="diag-filter-field diag-filter-date">
                        <span>From date</span>
                        <input type="date" name="from" value="<?= h($diagFrom) ?>">
                    </label>

                    <label class="diag-filter-field diag-filter-date">
                        <span>To date</span>
                        <input type="date" name="to" value="<?= h($diagTo) ?>">
                    </label>
                </div>
            </details>
        </form>

        <?php if ($diagCat === 'laboratory' && in_array($diagView, ['results', 'trends'], true)): ?>
            <!-- Clean Swiss Laboratory Panel Tabs (Zero Decorative Colored Dots) -->
            <nav class="diag-panel-tabs" aria-label="Laboratory sub-categories">
                <a class="diag-panel-tab is-all<?= $diagPanel === '' ? ' is-active' : '' ?>"
                   href="<?= h($diagUrl(['panel' => ''])) ?>">
                    <span>All Panels</span>
                    <strong class="numeric"><?= count($diagLabRowsAll) ?></strong>
                </a>
                <?php foreach (['Chemistry', 'Hematology', 'Urinalysis', 'Endocrinology/Tumor Markers'] as $pName):
                    $pSlug = $panelSlugMap[$pName];
                    $pCount = (int)($diagPanelCounts[$pName] ?? 0);
                ?>
                    <a class="diag-panel-tab is-<?= h($pSlug) ?><?= $diagPanel === $pName ? ' is-active' : '' ?>"
                       href="<?= h($diagUrl(['panel' => $pName])) ?>">
                        <span><?= h($panelLabelMap[$pName]) ?></span>
                        <strong class="numeric"><?= $pCount ?></strong>
                    </a>
                <?php endforeach; ?>
                <?php if (($diagPanelCounts['Unclassified'] ?? 0) > 0): ?>
                    <a class="diag-panel-tab is-other<?= $diagPanel === 'Unclassified' ? ' is-active' : '' ?>"
                       href="<?= h($diagUrl(['panel' => 'Unclassified'])) ?>">
                        <span>Other Tests</span>
                        <strong class="numeric"><?= (int)$diagPanelCounts['Unclassified'] ?></strong>
                    </a>
                <?php endif; ?>
            </nav>
        <?php elseif ($diagCat !== 'treatment' && $diagView === 'results'): ?>
            <nav class="consult-filter-pills diag-status-pills" aria-label="Report approval status">
                <?php foreach (['all' => ['All files', count($diagReports)], 'needs_review' => ['Pending review', $diagPendingCount], 'reviewed' => ['Approved', $diagReviewedCount]] as $stKey => [$stLabel, $stCnt]): ?>
                    <a class="consult-fpill<?= $diagStatus === $stKey ? ' is-active' : '' ?>"
                       href="<?= h($diagUrl(['status' => $stKey])) ?>">
                        <span><?= h($stLabel) ?></span>
                        <strong><?= $stCnt ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </section>

    <!-- ===================== VIEW A0: LONGITUDINAL BIOMARKER TRENDS ===================== -->
    <?php if ($diagCat === 'laboratory' && $diagView === 'trends'): ?>
        <?php if ($clinic && !$diagSelectedEmployee): ?>
            <section class="card lbt-pick-emp">
                <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('users'); ?></span>
                <h3>Select an employee to view longitudinal trends</h3>
                <p>To prevent mixing readings from different individuals on the same chart, choose a single employee below.</p>
                <form method="get" class="lbt-pick-form">
                    <input type="hidden" name="page" value="diagnostics">
                    <input type="hidden" name="cat" value="laboratory">
                    <input type="hidden" name="view" value="trends">
                    <select name="employee" aria-label="Select employee" required>
                        <option value="">Choose an employee…</option>
                        <?php foreach ($diagEmployees as $empOpt): ?>
                            <option value="<?= (int)$empOpt['id'] ?>"><?= h($empOpt['full_name'] . ' · ' . $empOpt['office']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button primary">Open trends</button>
                </form>
            </section>
        <?php elseif ($diagBioTrends !== null): ?>
            <?php swiss_lab_trend_suite($diagBioTrends, $diagOpenConsultByFinding, $clinic, [
                'focus' => $diagFocus ?? '',
                'upload_href' => $uploadHref,
                'employee_name' => (string)($diagSelectedEmployee['full_name'] ?? ''),
            ]); ?>
        <?php endif; ?>

    <!-- ===================== VIEW A: LABORATORY RESULTS ===================== -->
    <?php elseif ($diagCat === 'laboratory' && $diagView === 'results'): ?>
        <?php if ($diagBioTrends !== null && !empty($diagBioTrends['series'])):
            $tCount = count($diagBioTrends['series']);
            $tFlagged = (int)($diagBioTrends['summary']['flagged'] ?? 0);
        ?>
            <a class="lbt-promo-bar" href="<?= h($diagUrl(['view' => 'trends'])) ?>">
                <span class="lbt-promo-ic" aria-hidden="true"><?php ui_icon('chart'); ?></span>
                <span class="lbt-promo-copy">
                    <strong><?= $tCount ?> longitudinal biomarker <?= $tCount === 1 ? 'trend' : 'trends' ?> available</strong>
                    <small>Compare readings across report dates with printed reference bands<?= $tFlagged > 0 ? (' · ' . $tFlagged . ' flagged') : '' ?></small>
                </span>
                <span class="lbt-promo-cta">Open trends →</span>
            </a>
        <?php endif; ?>

        <section class="card diag-table-card">
            <div class="panel-title">
                <div>
                    <h2><?= h($diagPanel !== '' ? $panelLabelMap[$diagPanel] : 'All Laboratory Results') ?></h2>
                    <small><?= count($diagLabRows) ?> approved <?= count($diagLabRows) === 1 ? 'measurement' : 'measurements' ?> · ordered by most recent result date</small>
                </div>
                <?php if ($clinic): ?>
                    <div class="actions">
                        <a class="button secondary" href="<?= h(url('reports', ['status' => 'needs_review'])) ?>">
                            <?php ui_icon('overview', 'diag-btn-icon'); ?><span>Division review queue</span>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($diagLabRows): ?>
                <div class="table-scroll" tabindex="0" role="region" aria-label="Laboratory measurements table">
                    <table class="diag-lab-table">
                        <thead>
                            <tr>
                                <th>Result date</th>
                                <?php if ($clinic && $diagEmployeeId === 0): ?><th>Employee</th><?php endif; ?>
                                <th>Panel</th>
                                <th>Test</th>
                                <th>Result</th>
                                <th>Reference</th>
                                <th>Remark / Status</th>
                                <th>Source</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($diagLabRows as $idx => $lRow):
                                $pSlug = $panelSlugMap[$lRow['resolved_panel']] ?? 'other';
                                $ev = $diagLabEvals[$idx] ?? null;
                                $valStr = $lRow['result_value'] === '' ? '—' : trim($lRow['result_value'] . ' ' . $lRow['unit']);
                            ?>
                                <tr>
                                    <td class="date numeric"><?= h(date_label($lRow['report_date'])) ?></td>
                                    <?php if ($clinic && $diagEmployeeId === 0): ?>
                                        <td>
                                            <strong><?= h($lRow['full_name']) ?></strong>
                                            <small><?= h($lRow['office']) ?></small>
                                        </td>
                                    <?php endif; ?>
                                    <td><span class="diag-panel-chip is-<?= h($pSlug) ?>"><?= h($lRow['resolved_panel'] === 'Endocrinology/Tumor Markers' ? 'Endocrinology' : $lRow['resolved_panel']) ?></span></td>
                                    <td><strong><?= h($lRow['test_name']) ?></strong></td>
                                    <td class="numeric"><strong><?= h($valStr) ?></strong></td>
                                    <td><?= h($lRow['reference_range'] ?: '—') ?></td>
                                    <td>
                                        <?php if ($ev): finding_badge($ev); endif; ?>
                                        <?php if (trim((string)$lRow['remark']) !== ''): ?>
                                            <small class="diag-remark-note"><?= h($lRow['remark']) ?></small>
                                        <?php elseif (!$ev): ?>
                                            <span class="muted-dash">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="diag-source-cell">
                                        <a class="table-link" href="<?= h(url('report', ['id' => $lRow['report_id']])) ?>">
                                            <?= h($lRow['report_no'] ?: 'Report #' . $lRow['report_id']) ?>
                                        </a>
                                        <?php if (!empty($lRow['storage_key'])): ?>
                                            <a class="diag-orig-link"
                                               href="<?= h(url('source', ['id' => $lRow['report_id'], 'inline' => '1'])) ?>"
                                               <?= scan_viewer_attrs((int)$lRow['report_id'], (string)($lRow['source_mime'] ?? 'image/jpeg'), $lRow['report_no'] ?: 'Report #' . $lRow['report_id'], trim(date_label($lRow['report_date']) . ($lRow['laboratory'] ? ' · ' . $lRow['laboratory'] : ''))) ?>>View scan</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('flask'); ?></span>
                    <h3>No approved laboratory rows match this filter</h3>
                    <p><?= $clinic ? 'Employee-submitted laboratory reports appear here once reviewed and approved, or broaden your panel and date filters.' : 'Upload scanned laboratory sheets for OCR extraction, or broaden your panel and date filters.' ?></p>
                    <a class="consult-empty-cta" href="<?= h($uploadHref) ?>"><?= h($meta['upload_label']) ?> →</a>
                </div>
            <?php endif; ?>
        </section>

        <!-- Uploaded Laboratory Files Card (Pending + Approved Scans) -->
        <section class="card diag-table-card">
            <div class="panel-title">
                <div>
                    <h2>Uploaded Laboratory Files</h2>
                    <small><?= count($diagReports) ?> uploaded <?= count($diagReports) === 1 ? 'file' : 'files' ?> (<?= $diagPendingCount ?> pending · <?= $diagReturnedCount ?> returned · <?= $diagReviewedCount ?> approved)</small>
                </div>
                <?php if ($clinic): ?>
                    <a class="text-link" href="<?= h(url('reports')) ?>">Open division review queue →</a>
                <?php endif; ?>
            </div>
            <?php if ($diagReports): ?>
                <div class="table-scroll">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <?php if ($clinic): ?><th>Employee</th><?php endif; ?>
                                <th>Report / File</th>
                                <th>Result date</th>
                                <th>Extracted rows</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($diagReports as $rep):
                                $isPending = $rep['review_status'] === 'needs_review';
                                $repLabel = $rep['report_no'] ?: ($rep['source_name'] ?: 'Report #' . $rep['id']);
                            ?>
                                <tr class="<?= $isPending ? 'is-pending-row' : '' ?>">
                                    <?php if ($clinic): ?>
                                        <td><strong><?= h($rep['full_name']) ?></strong><small><?= h($rep['office']) ?></small></td>
                                    <?php endif; ?>
                                    <td>
                                        <strong><?= h($repLabel) ?></strong>
                                        <small><?= h($rep['laboratory'] ?: ($rep['source_name'] ?: 'Uploaded scan')) ?></small>
                                    </td>
                                    <td class="date"><?= h(date_label($rep['report_date'])) ?></td>
                                    <td class="numeric"><?= (int)$rep['test_count'] ?> <?= (int)$rep['test_count'] === 1 ? 'test' : 'tests' ?></td>
                                    <td><?php status_badge($rep['review_status']); ?></td>
                                    <td>
                                        <div class="actions">
                                            <?php if ($canSeeSource($rep)): ?>
                                                <a class="diag-orig-link"
                                                   href="<?= h(url('source', ['id' => $rep['id'], 'inline' => '1'])) ?>"
                                                   <?= scan_viewer_attrs((int)$rep['id'], (string)($rep['source_mime'] ?? 'image/jpeg'), $repLabel, trim(date_label($rep['report_date']) . (!empty($rep['laboratory']) ? ' · ' . $rep['laboratory'] : ''))) ?>>View scan</a>
                                            <?php endif; ?>
                                            <a class="report-row-cta <?= $isPending && $clinic ? 'is-review' : 'is-open' ?>"
                                               href="<?= h(url($isPending && $clinic ? 'review' : 'report', ['id' => $rep['id']])) ?>">
                                                <?= $isPending && $clinic ? 'Review' : 'Open' ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty">No uploaded laboratory files yet.</p>
            <?php endif; ?>
        </section>

    <!-- ===================== VIEW B: ECG DIGITAL DASHBOARD & X-RAY GALLERY ===================== -->
    <?php elseif ($diagCat === 'ecg' && $diagView === 'results'): ?>
        <?php if ($diagReports): ?>
            <div class="ecg-gallery-stack">
                <?php foreach ($diagReports as $rep):
                    $repWithResults = $rep;
                    $repWithResults['results'] = $diagReportResultsById[(int)$rep['id']] ?? [];
                    if (!$canSeeSource($rep)) {
                        $repWithResults['storage_key'] = null;
                    }
                ?>
                    <article class="card ecg-gallery-item">
                        <?php render_digital_ecg_dashboard($repWithResults, $clinic, $diagSelectedEmployee ?? [], true); ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="card consult-inbox-shell">
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon($meta['icon']); ?></span>
                    <h3>No ECG results uploaded yet</h3>
                    <p><?= $clinic ? 'Employee-submitted 12-lead ECG tracings will appear here for clinic review and interpretation.' : 'Upload one or multiple scanned 12-lead ECG tracings (PDF, JPG, or PNG) to build your digital ECG view.' ?></p>
                    <a class="consult-empty-cta" href="<?= h($uploadHref) ?>"><?= h($meta['upload_label']) ?></a>
                </div>
            </section>
        <?php endif; ?>
    <?php elseif ($diagCat === 'xray' && $diagView === 'results'): ?>
        <?php if ($diagReports): ?>
            <div class="ecg-gallery-stack">
                <?php foreach ($diagReports as $rep):
                    $repForView = $rep;
                    if (!$canSeeSource($rep)) {
                        $repForView['storage_key'] = null;
                    }
                ?>
                    <article class="card ecg-gallery-item">
                        <?php render_digital_xray_dashboard($repForView, $clinic, true); ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="card consult-inbox-shell">
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon($meta['icon']); ?></span>
                    <h3>No X-Ray results uploaded yet</h3>
                    <p><?= $clinic ? 'Employee-submitted Chest X-Ray films and radiology reports will appear here for clinic review and interpretation.' : 'Upload one or multiple scanned Chest X-Ray films or radiology reports (PDF, JPG, or PNG) to build your visual radiology record.' ?></p>
                    <a class="consult-empty-cta" href="<?= h($uploadHref) ?>"><?= h($meta['upload_label']) ?></a>
                </div>
            </section>
        <?php endif; ?>

    <!-- ===================== VIEW C: TREATMENT RECORD ===================== -->
    <?php elseif ($diagCat === 'treatment' && $diagView === 'results'): ?>
        <section class="card diag-table-card">
            <div class="panel-title">
                <div>
                    <h2>Treatment Record</h2>
                    <small><?= count($diagTreatments) ?> recorded <?= count($diagTreatments) === 1 ? 'visit' : 'visits' ?></small>
                </div>
                <?php if ($clinic): ?>
                    <a class="button primary" href="<?= h(url('visit_new', $diagEmployeeId > 0 ? ['employee' => $diagEmployeeId] : [])) ?>">+ Record treatment / visit</a>
                <?php endif; ?>
            </div>
            <?php if ($diagTreatments): ?>
                <div class="table-scroll" tabindex="0" role="region" aria-label="Treatment records table">
                    <table class="diag-lab-table">
                        <thead>
                            <tr>
                                <th>Visit date</th>
                                <?php if ($clinic && $diagEmployeeId === 0): ?><th>Employee</th><?php endif; ?>
                                <th>Reason</th>
                                <th>Treatment &amp; Medicines</th>
                                <th>Disposition</th>
                                <th>Follow-up</th>
                                <th>Clinician</th>
                                <?php if ($clinic): ?><th></th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($diagTreatments as $tr): ?>
                                <tr>
                                    <td class="date numeric"><?= h(date_label($tr['visit_date'])) ?></td>
                                    <?php if ($clinic && $diagEmployeeId === 0): ?>
                                        <td><strong><?= h($tr['full_name']) ?></strong><small><?= h($tr['employee_office']) ?></small></td>
                                    <?php endif; ?>
                                    <td>
                                        <strong><?= h($tr['reason']) ?></strong>
                                        <?php if (trim((string)$tr['share_guidance']) !== ''): ?>
                                            <small class="diag-remark-note"><?= h(mb_strimwidth((string)$tr['share_guidance'], 0, 120, '…')) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (trim((string)$tr['treatment']) !== ''): ?>
                                            <div><?= nl2br(h($tr['treatment'])) ?></div>
                                        <?php endif; ?>
                                        <?php if (trim((string)$tr['prescription']) !== ''): ?>
                                            <small class="diag-rx-chip">Rx: <?= h($tr['prescription']) ?></small>
                                        <?php endif; ?>
                                        <?php if (trim((string)$tr['treatment']) === '' && trim((string)$tr['prescription']) === ''): ?>
                                            <span class="muted-dash">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="status reviewed"><?= h($tr['disposition']) ?></span></td>
                                    <td class="date"><?= h(date_label($tr['followup_date'])) ?></td>
                                    <td>
                                        <strong><?= h($tr['provider_name']) ?></strong>
                                        <small><?= h(ROLE_LABELS[$tr['provider_role']] ?? $tr['provider_role']) ?></small>
                                    </td>
                                    <?php if ($clinic): ?>
                                        <td><a class="table-link" href="<?= h(url('visit', ['id' => $tr['id']])) ?>">Open visit</a></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('visit'); ?></span>
                    <h3>No treatment records match this view</h3>
                    <p><?= $clinic ? 'Record a clinic visit to log treatments, prescriptions, and clinician guidance.' : 'Completed clinic visits, treatments, and follow-up instructions will appear here.' ?></p>
                </div>
            <?php endif; ?>
        </section>

    <!-- ===================== VIEW D: CLINICAL INTERPRETATION (ALL 4 CATEGORIES) ===================== -->
    <?php elseif ($diagCat === 'treatment'): ?>
        <?php if ($diagTreatments): ?>
            <div class="diag-interp-stack">
                <?php foreach ($diagTreatments as $tr): ?>
                    <article class="card diag-interp-card">
                        <div class="diag-interp-head">
                            <div>
                                <span class="diag-interp-kicker"><?= h(date_label($tr['visit_date'])) ?> · <?= h($tr['disposition']) ?></span>
                                <h3><?= h($tr['reason']) ?><?php if ($clinic): ?> — <?= h($tr['full_name']) ?><?php endif; ?></h3>
                            </div>
                            <span class="diag-interp-provider"><?= h($tr['provider_name']) ?> · <?= h(ROLE_LABELS[$tr['provider_role']] ?? $tr['provider_role']) ?></span>
                        </div>
                        <div class="diag-interp-body-grid">
                            <?php if ($clinic && trim((string)$tr['assessment']) !== ''): ?>
                                <div class="diag-interp-box">
                                    <h4>Clinical Assessment</h4>
                                    <p><?= nl2br(h($tr['assessment'])) ?></p>
                                </div>
                            <?php endif; ?>
                            <?php if ($clinic && trim((string)$tr['plan']) !== ''): ?>
                                <div class="diag-interp-box">
                                    <h4>Management Plan</h4>
                                    <p><?= nl2br(h($tr['plan'])) ?></p>
                                </div>
                            <?php endif; ?>
                            <div class="diag-interp-box is-highlight">
                                <h4>Clinician Guidance &amp; Care Instructions</h4>
                                <?php if (trim((string)$tr['share_guidance']) !== ''): ?>
                                    <p><?= nl2br(h($tr['share_guidance'])) ?></p>
                                <?php elseif (trim((string)$tr['treatment']) !== ''): ?>
                                    <p><?= nl2br(h($tr['treatment'])) ?></p>
                                <?php else: ?>
                                    <p class="diag-interp-empty">No additional guidance recorded for this visit.</p>
                                <?php endif; ?>
                                <?php if (!empty($tr['followup_date'])): ?>
                                    <small class="diag-fu-pill">Follow-up: <?= h(date_label($tr['followup_date'])) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="card consult-inbox-shell">
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('notes'); ?></span>
                    <h3>No treatment interpretations yet</h3>
                    <p>Clinician assessments, management plans, and follow-up guidance from clinic visits will appear here.</p>
                </div>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($diagReports): ?>
            <div class="diag-interp-stack">
                <?php foreach ($diagReports as $rep):
                    $isPending = $rep['review_status'] === 'needs_review';
                    $showSrc = $canSeeSource($rep);
                    $hasThumb = $showSrc && ($rep['source_mime'] !== 'application/pdf' || is_file(scan_path($config, $rep['storage_key']) . '.preview.png'));
                    $repLabel = $rep['report_no'] ?: ($rep['source_name'] ?: ucfirst($diagCat) . ' #' . $rep['id']);
                    $canSeeFindings = $clinic || $rep['review_status'] === 'reviewed';
                    $interpText = $canSeeFindings ? trim((string)($rep['interpretation'] ?? '')) : '';
                    $repResults = $diagReportResultsById[(int)$rep['id']] ?? [];
                ?>
                    <article class="card diag-interp-card" id="interp-<?= (int)$rep['id'] ?>">
                        <div class="diag-interp-head">
                            <div>
                                <span class="diag-interp-kicker">
                                    <?= h(DOCUMENT_TYPES[$rep['document_type']] ?? ucfirst($diagCat)) ?>
                                    · <?= h(date_label($rep['report_date'] ?: substr((string)$rep['created_at'], 0, 10))) ?>
                                    <?php if (!empty($rep['laboratory'])): ?> · <?= h($rep['laboratory']) ?><?php endif; ?>
                                </span>
                                <h3>
                                    <?= h($repLabel) ?>
                                    <?php if ($clinic): ?> — <span><?= h($rep['full_name']) ?></span><?php endif; ?>
                                </h3>
                            </div>
                            <div class="actions">
                                <?php status_badge($rep['review_status']); ?>
                                <?php if ($showSrc): ?>
                                    <a class="button secondary"
                                       href="<?= h(url('source', ['id' => $rep['id'], 'inline' => '1'])) ?>"
                                       <?= scan_viewer_attrs((int)$rep['id'], (string)($rep['source_mime'] ?? 'image/jpeg'), $repLabel, trim(date_label($rep['report_date'] ?: substr((string)$rep['created_at'], 0, 10)) . (!empty($rep['laboratory']) ? ' · ' . $rep['laboratory'] : ''))) ?>>View scan</a>
                                <?php endif; ?>
                                <a class="button secondary" href="<?= h(url($isPending && $clinic ? 'review' : 'report', ['id' => $rep['id']])) ?>">
                                    <?= $isPending && $clinic ? 'Review' : 'Open report' ?>
                                </a>
                            </div>
                        </div>

                        <div class="diag-interp-split">
                            <div class="diag-interp-context">
                                <?php if ($hasThumb): ?>
                                    <button type="button"
                                            class="diag-interp-thumb is-btn"
                                            <?= scan_viewer_attrs((int)$rep['id'], (string)($rep['source_mime'] ?? 'image/jpeg'), $repLabel, date_label($rep['report_date'] ?: substr((string)$rep['created_at'], 0, 10)) . (!empty($rep['laboratory']) ? ' · ' . $rep['laboratory'] : '')) ?>>
                                        <img src="<?= h(url('source', ['id' => $rep['id'], 'preview' => '1'])) ?>" alt="Preview of <?= h($repLabel) ?>" loading="lazy">
                                    </button>
                                <?php endif; ?>
                                <?php if ($diagCat === 'xray' && $interpText !== ''):
                                    $xParsed = xray_parse_report($interpText);
                                    $xAnat = array_filter(xray_anatomy_checks($xParsed['findings'], $xParsed['impression']), static fn(array $c): bool => $c['state'] !== 'empty');
                                ?>
                                    <?php if ($xParsed['exam'] !== '' || $xAnat): ?>
                                        <div class="diag-interp-chips">
                                            <?php if ($xParsed['exam'] !== ''): ?>
                                                <span class="diag-mini-reading"><strong>Exam:</strong> <span><?= h($xParsed['exam']) ?></span></span>
                                            <?php endif; ?>
                                            <?php foreach ($xAnat as $xa): ?>
                                                <span class="diag-mini-reading"><strong><?= h($xa['title']) ?>:</strong> <span><?= h($xa['badge']) ?></span></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (($diagCat === 'laboratory' || $diagCat === 'ecg') && $repResults && $canSeeFindings): ?>
                                    <div class="diag-interp-chips">
                                        <?php foreach (array_slice($repResults, 0, 8) as $rr): ?>
                                            <span class="diag-mini-reading">
                                                <strong><?= h($rr['test_name']) ?>:</strong>
                                                <span><?= h(trim($rr['result_value'] . ' ' . $rr['unit'])) ?></span>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (count($repResults) > 8): ?>
                                            <span class="diag-mini-reading is-more">+<?= count($repResults) - 8 ?> more tests</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="diag-interp-editor-col">
                                <?php if ($interpText !== ''): ?>
                                    <div class="diag-interp-box is-highlight">
                                        <div class="diag-interp-box-head">
                                            <h4>Clinician Interpretation</h4>
                                            <?php if (!empty($rep['interpreter_name'])): ?>
                                                <small>
                                                    <?= h($rep['interpreter_name']) ?>
                                                    <?php if (!empty($rep['interpreter_role'])): ?> (<?= h(ROLE_LABELS[$rep['interpreter_role']] ?? $rep['interpreter_role']) ?>)<?php endif; ?>
                                                    <?php if (!empty($rep['interpretation_at'])): ?> · <?= h(date_label(substr((string)$rep['interpretation_at'], 0, 10))) ?><?php endif; ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                        <p><?= nl2br(h($interpText)) ?></p>
                                    </div>
                                <?php else: ?>
                                    <div class="diag-interp-box">
                                        <h4>Clinician Interpretation</h4>
                                        <p class="diag-interp-empty">
                                            <?= $rep['review_status'] === 'returned'
                                                ? 'Awaiting corrections and resubmission.'
                                                : ($clinic ? 'No clinical interpretation entered yet. Add the physician or nurse impression below.'
                                                : 'Awaiting clinician interpretation from the DepEd Regional Office I Medical Unit.') ?>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <?php if ($clinic && $rep['review_status'] !== 'returned'): ?>
                                    <form method="post" class="diag-interp-form" data-once-form data-interp-group>
                                        <?= form_action('save_interpretation', [
                                            'report_id' => $rep['id'],
                                            'return_page' => 'diagnostics',
                                            'return_cat' => $diagCat,
                                            'return_employee' => $diagEmployeeId,
                                        ]) ?>
                                        <label>
                                            <span><?= $interpText !== '' ? 'Update clinical interpretation' : 'Write clinical interpretation' ?></span>
                                            <?php if ($diagCat === 'ecg' || $diagCat === 'xray'): ?>
                                                <div class="interp-chip-bar" role="group" aria-label="Standard clinical impression quick picks">
                                                    <span class="interp-chip-label">Quick insert:</span>
                                                    <?php foreach ($diagCat === 'ecg' ? ECG_QUICK_IMPRESSIONS : XRAY_ENHANCED_IMPRESSIONS as $preset): ?>
                                                        <button type="button" class="interp-chip" data-interp-chip="<?= h($preset) ?>"><?= h($preset) ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            <textarea name="interpretation" data-interp-textarea rows="3" maxlength="3000"
                                                      placeholder="Enter formal clinical impression, correlation, or recommended follow-up"><?= h($interpText) ?></textarea>
                                        </label>
                                        <div class="actions">
                                            <button type="submit" class="button primary"><?= $interpText !== '' ? 'Update interpretation' : 'Save interpretation' ?></button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="card consult-inbox-shell">
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('notes'); ?></span>
                    <h3>No <?= h($meta['short']) ?> reports available for interpretation</h3>
                    <p><?= $clinic ? 'Employee-submitted ' . h($meta['short']) . ' reports appear here once received so clinicians can document formal impressions.' : 'Upload ' . h($meta['short']) . ' results first so clinicians can review and document formal impressions.' ?></p>
                    <a class="consult-empty-cta" href="<?= h($uploadHref) ?>"><?= h($meta['upload_label']) ?> →</a>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
