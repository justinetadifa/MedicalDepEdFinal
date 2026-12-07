<?php
/**
 * Laboratory workflow screens rendered inside app/view.php:
 * - 'reports': Searchable list of reports with All / Pending / Submitted filters.
 * - 'intake':  File upload (scanner PDF/JPG/PNG) + live camera capture/preview/Retake + clinic manual entry.
 * - 'review':  Clinic side-by-side original scan & editable draft (save draft or approve -> Submitted).
 * - 'report':  Report details, printable view link (after approval), and separate paper-original receipt.
 */
if ($page === 'reports'): ?>
    <?php if ($clinic): ?>
        <?php
        $reportUrl = static function (array $overrides = []) use ($status, $search, $selectedDivision, $selectedOffice): string {
            $params = array_merge([
                'status' => $status,
                'q' => $search,
                'division' => $selectedDivision,
                'office' => $selectedOffice,
            ], $overrides);
            $clean = [];
            foreach ($params as $k => $v) {
                if ($v === '' || ($k === 'status' && $v === 'all')) {
                    continue;
                }
                $clean[$k] = $v;
            }
            return url('reports', $clean);
        };
        $totalAcrossDivs = array_sum(array_column($reportDivisionPills, 'total'));
        $hasActiveFilters = $selectedDivision !== '' || $selectedOffice !== '' || $search !== '';
        $paperPendingTotal = max(0, $reportKpis['paper_tracked'] - $reportKpis['paper_in']);
        ?>
        <div class="page-heading">
            <div>
                <h1>Clinical reports</h1>
                <p>Categorized by DepEd RO I division and office so clinic staff can triage queues cleanly by unit.</p>
            </div>
            <?php button('intake', 'Upload report', [], true); ?>
        </div>

        <!-- Tactile Swiss MedTech KPI Strip (4-col desktop, 2x2 mobile) -->
        <div class="consult-kpi-strip" role="region" aria-label="Clinical reports summary">
            <a class="consult-kpi is-obsidian<?= $status === 'all' ? ' is-selected' : '' ?>" href="<?= h($reportUrl(['status' => 'all'])) ?>">
                <span class="consult-kpi-kicker"><?= $selectedOffice !== '' ? 'Office reports' : ($selectedDivision !== '' ? 'Division reports' : 'Total reports') ?></span>
                <strong class="numeric"><?= (int)$reportKpis['total'] ?></strong>
                <small><?= (int)$reportKpis['divisions'] ?> <?= $reportKpis['divisions'] === 1 ? 'division' : 'divisions' ?> with records</small>
            </a>
            <a class="consult-kpi is-gold-card<?= $status === 'needs_review' ? ' is-selected' : '' ?>" href="<?= h($reportUrl(['status' => 'needs_review'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-wait"></i>Pending review</span>
                <strong class="numeric"><?= (int)$reportKpis['pending'] ?></strong>
                <small>Awaiting clinic approval</small>
            </a>
            <a class="consult-kpi<?= $status === 'reviewed' ? ' is-selected' : '' ?>" href="<?= h($reportUrl(['status' => 'reviewed'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>Submitted</span>
                <strong class="numeric"><?= (int)$reportKpis['reviewed'] ?></strong>
                <small>Clinic-approved results</small>
            </a>
            <div class="consult-kpi">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>Paper originals</span>
                <strong class="numeric"><?= (int)$reportKpis['paper_in'] ?> / <?= (int)$reportKpis['paper_tracked'] ?></strong>
                <small><?= $paperPendingTotal ?> awaiting hard copy</small>
            </div>
        </div>

        <!-- Search, Office/Unit Selector, Status Tabs, and Division Category Pills -->
        <section class="card reports-console">
            <form method="get" class="reports-search-form">
                <input type="hidden" name="page" value="reports">
                <?php if ($status !== 'all'): ?>
                    <input type="hidden" name="status" value="<?= h($status) ?>">
                <?php endif; ?>
                <div class="search-input">
                    <?php ui_icon('search'); ?>
                    <input class="search-field" type="search" aria-label="Search employee, office, report, or test" name="q"
                           maxlength="100" value="<?= h($search) ?>" placeholder="Search employee, office, report, or test">
                </div>
                <select class="reports-office-select" name="office" aria-label="Filter by office or unit">
                    <option value="">All offices &amp; divisions</option>
                    <?php foreach ($officeSelectorGroups as $dGroup): ?>
                        <optgroup label="<?= h($dGroup['name']) ?> (<?= (int)$dGroup['total'] ?>)">
                            <?php foreach ($dGroup['offices'] as $oBucket): ?>
                                <option value="<?= h($oBucket['office']) ?>" <?= $selectedOffice === $oBucket['office'] ? 'selected' : '' ?>>
                                    <?= h($oBucket['office']) ?> (<?= (int)$oBucket['total'] ?><?= $oBucket['pending'] > 0 ? ' · ' . (int)$oBucket['pending'] . ' pending' : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button secondary">Filter</button>
                <?php if ($hasActiveFilters): ?>
                    <a class="quiet reports-reset-link" href="<?= h(url('reports', $status !== 'all' ? ['status' => $status] : [])) ?>">Reset</a>
                <?php endif; ?>
            </form>

            <div class="reports-status-row">
                <nav class="consult-filter-pills" aria-label="Digital report status">
                    <?php
                    $statusTabs = [
                        'all' => ['All reports', (int)$reportKpis['total']],
                        'needs_review' => ['Pending', (int)$reportKpis['pending']],
                        'reviewed' => ['Submitted', (int)$reportKpis['reviewed']],
                    ];
                    foreach ($statusTabs as $sKey => [$sLabel, $sCount]): ?>
                        <a class="consult-fpill <?= $status === $sKey ? 'is-active' : '' ?>" href="<?= h($reportUrl(['status' => $sKey])) ?>">
                            <span><?= h($sLabel) ?></span>
                            <strong><?= $sCount ?></strong>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <?php if (count($visibleDivisionGroups) > 1): ?>
                    <button type="button" class="reports-collapse-btn" data-toggle-divisions="collapse">Collapse all</button>
                <?php endif; ?>
            </div>

            <!-- Division Category Pills Rail -->
            <div class="division-rail-wrap">
                <span class="division-rail-label">Divisions</span>
                <nav class="division-pills-rail" aria-label="Filter clinical reports by DepEd division">
                    <a class="division-pill <?= $selectedDivision === '' && $selectedOffice === '' ? 'is-active' : '' ?>"
                       href="<?= h($reportUrl(['division' => '', 'office' => ''])) ?>">
                        <span>All divisions</span>
                        <strong><?= (int)$totalAcrossDivs ?></strong>
                    </a>
                    <?php foreach ($reportDivisionPills as $dKey => $dPill): ?>
                        <a class="division-pill <?= $selectedDivision === $dKey ? 'is-active' : '' ?><?= $dPill['pending'] > 0 ? ' has-pending' : '' ?>"
                           href="<?= h($reportUrl(['division' => $dKey, 'office' => ''])) ?>">
                            <span><?= h($dPill['short']) ?></span>
                            <strong><?= (int)$dPill['total'] ?></strong>
                            <?php if ($dPill['pending'] > 0 && $status !== 'reviewed'): ?>
                                <em class="division-pill-pend" title="<?= (int)$dPill['pending'] ?> pending review"><?= (int)$dPill['pending'] ?></em>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>

            <?php if ($hasActiveFilters): ?>
                <div class="reports-active-bar">
                    <span class="reports-active-label">Showing:</span>
                    <?php if ($selectedDivision !== ''): ?>
                        <a class="reports-active-chip" href="<?= h($reportUrl(['division' => '', 'office' => ''])) ?>">
                            <span>Division: <?= h(DEPED_DIVISIONS[$selectedDivision]['name']) ?></span>
                            <strong aria-hidden="true">×</strong>
                        </a>
                    <?php endif; ?>
                    <?php if ($selectedOffice !== ''): ?>
                        <a class="reports-active-chip" href="<?= h($reportUrl(['office' => ''])) ?>">
                            <span>Office: <?= h($selectedOffice) ?></span>
                            <strong aria-hidden="true">×</strong>
                        </a>
                    <?php endif; ?>
                    <?php if ($search !== ''): ?>
                        <a class="reports-active-chip" href="<?= h($reportUrl(['q' => ''])) ?>">
                            <span>Search: “<?= h($search) ?>”</span>
                            <strong aria-hidden="true">×</strong>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Categorized Division & Office Queue Cards -->
        <?php if ($visibleDivisionGroups): ?>
            <div class="division-groups-stack" data-division-accordion-group>
                <?php foreach ($visibleDivisionGroups as $divGroup):
                    $officeCount = count($divGroup['offices']);
                    $unitPreview = implode(', ', array_slice(array_column($divGroup['offices'], 'unit'), 0, 3));
                    if ($officeCount > 3) {
                        $unitPreview .= ' +' . ($officeCount - 3) . ' more';
                    }
                    $isDivFocused = $selectedDivision === $divGroup['key'] && $selectedOffice === '';
                ?>
                    <details class="card division-group<?= $divGroup['pending'] > 0 ? ' has-pending' : '' ?>" open>
                        <summary class="division-group-head">
                            <span class="division-code-badge<?= $divGroup['pending'] > 0 ? ' is-pending' : '' ?>" aria-hidden="true"><?= h($divGroup['code']) ?></span>
                            <div class="division-head-copy">
                                <h2><?= h($divGroup['name']) ?></h2>
                                <small><?= $officeCount ?> <?= $officeCount === 1 ? 'office' : 'offices' ?> · <?= h($unitPreview) ?></small>
                            </div>
                            <div class="division-head-stats">
                                <?php if ($divGroup['pending'] > 0): ?>
                                    <span class="div-stat-pill is-pending"><?= (int)$divGroup['pending'] ?> pending</span>
                                <?php endif; ?>
                                <?php if ($divGroup['reviewed'] > 0): ?>
                                    <span class="div-stat-pill is-reviewed"><?= (int)$divGroup['reviewed'] ?> submitted</span>
                                <?php endif; ?>
                                <span class="div-stat-total"><?= (int)$divGroup['total'] ?> <?= $divGroup['total'] === 1 ? 'report' : 'reports' ?></span>
                                <span class="division-chevron" aria-hidden="true">▾</span>
                            </div>
                        </summary>

                        <div class="division-group-body">
                            <?php foreach ($divGroup['offices'] as $officeBucket):
                                $isOfficeFocused = $selectedOffice === $officeBucket['office'];
                                $showOfficeHeader = $officeCount > 1 || strcasecmp($officeBucket['office'], $divGroup['name']) !== 0;
                            ?>
                                <?php if ($showOfficeHeader): ?>
                                    <div class="office-subbar">
                                        <div class="office-subbar-copy">
                                            <span class="office-subbar-dot<?= $officeBucket['pending'] > 0 ? ' is-pending' : '' ?>" aria-hidden="true"></span>
                                            <strong><?= h($officeBucket['office']) ?></strong>
                                            <small>
                                                <?= (int)$officeBucket['total'] ?> <?= $officeBucket['total'] === 1 ? 'report' : 'reports' ?>
                                                <?php if ($officeBucket['pending'] > 0): ?> · <?= (int)$officeBucket['pending'] ?> pending<?php endif; ?>
                                            </small>
                                        </div>
                                        <?php if ($isOfficeFocused): ?>
                                            <a class="office-focus-link" href="<?= h($reportUrl(['division' => $divGroup['key'], 'office' => ''])) ?>">← All <?= h($divGroup['short']) ?></a>
                                        <?php else: ?>
                                            <a class="office-focus-link" href="<?= h($reportUrl(['division' => $divGroup['key'], 'office' => $officeBucket['office']])) ?>">Only this office →</a>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif (!$isDivFocused): ?>
                                    <div class="office-subbar is-subtle">
                                        <div class="office-subbar-copy">
                                            <span class="office-subbar-dot<?= $officeBucket['pending'] > 0 ? ' is-pending' : '' ?>" aria-hidden="true"></span>
                                            <small><?= h($officeBucket['office']) ?></small>
                                        </div>
                                        <a class="office-focus-link" href="<?= h($reportUrl(['division' => $divGroup['key'], 'office' => ''])) ?>">Focus division →</a>
                                    </div>
                                <?php endif; ?>

                                <div class="table-scroll">
                                    <table class="report-table division-report-table">
                                        <thead>
                                            <tr>
                                                <th>Employee / report</th>
                                                <th>Result date</th>
                                                <th>Digital status</th>
                                                <th>Paper original</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($officeBucket['reports'] as $report):
                                                $label = $report['report_no'] ?: 'Report #' . $report['id'];
                                                $isPendingRow = $report['review_status'] === 'needs_review';
                                            ?>
                                                <tr class="<?= $isPendingRow ? 'is-pending-row' : '' ?>">
                                                    <td>
                                                        <strong><?= h($report['full_name']) ?></strong>
                                                        <small><?= h($label) ?><?= !empty($report['laboratory']) ? ' · ' . h($report['laboratory']) : '' ?></small>
                                                    </td>
                                                    <td class="date" data-label="Result date"><?= h(date_label($report['report_date'])) ?></td>
                                                    <td data-label="Digital status">
                                                        <?php status_badge($report['review_status']); ?>
                                                        <?php if (($report['document_type'] ?? 'laboratory') !== 'laboratory'): ?>
                                                            <small><?= h(DOCUMENT_TYPES[$report['document_type']]) ?></small>
                                                            <?php if ($isPendingRow): ?><small>Attachment review</small><?php endif; ?>
                                                        <?php elseif ($isPendingRow && ($report['document_check'] ?? '') === 'manual_review'): ?>
                                                            <small>Manual review</small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td data-label="Paper original"><?= !$report['storage_key'] ? '—' : ($report['paper_received_at'] ? 'Received' : 'To submit') ?></td>
                                                    <td>
                                                        <a class="report-row-cta <?= $isPendingRow ? 'is-review' : 'is-open' ?>"
                                                           href="<?= h(url($isPendingRow ? 'review' : 'report', ['id' => $report['id']])) ?>">
                                                            <?= $isPendingRow ? 'Review' : 'Open' ?><span class="sr-only"> <?= h($label) ?></span>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="card consult-inbox-shell">
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('report'); ?></span>
                    <h3>No reports match this view</h3>
                    <p>No clinical reports match the selected division, office, or search term.</p>
                    <a class="consult-empty-cta" href="<?= h(url('reports')) ?>">Show all divisions →</a>
                </div>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <div class="page-heading">
            <div>
                <h1>My reports</h1>
                <p>Track uploads and open your clinic-reviewed results.</p>
            </div>
            <?php button('intake', 'Upload report', [], true); ?>
        </div>
        <section class="card">
            <div class="report-tools">
                <?php filter_field('reports', $search, ['status' => $status], 'Search your reports'); ?>
                <nav class="filters" aria-label="Digital report status">
                    <?php foreach (['all' => 'All reports', 'needs_review' => 'Pending', 'reviewed' => 'Submitted'] as $key => $name): ?>
                        <a class="filter <?= $status === $key ? 'selected' : '' ?>" href="<?= h(url('reports', ['status' => $key, 'q' => $search])) ?>"><?= h($name) ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <?php reports_table($reports, false); ?>
        </section>
    <?php endif; ?>
<?php elseif ($page === 'intake'): ?>
    <?php
    // Restore employee, document type, & APE year after a failed/retake upload or dropdown deep-link (?type=ecg|xray|laboratory).
    $intakeOld = ($old['form'] ?? '') === 'intake' ? ($old['data'] ?? []) : null;
    $selectedEmployee = $intakeOld !== null ? (int)($intakeOld['employee_id'] ?? 0) : (int)query('employee');
    $rawIntakeType = $intakeOld['document_type'] ?? query('type', 'laboratory');
    $intakeType = isset(DOCUMENT_TYPES[$rawIntakeType]) ? $rawIntakeType : 'laboratory';
    if ($intakeOld !== null && array_key_exists('ape_year', $intakeOld)) {
        $intakeYear = (string)$intakeOld['ape_year'];
    } elseif (isset($_GET['year'])) {
        $intakeYear = query('year');
    } else {
        $intakeYear = (string)$year;
    }
    if (!$clinic && $intakeYear === '') {
        $intakeYear = (string)$year;
    }
    $intakeCatMap = [
        'laboratory' => ['Upload Laboratory Result', 'Chemistry, Hematology, Urinalysis & Endocrinology — upload as many scanned pages as needed for automatic OCR extraction.', 'flask', 'laboratory'],
        'ecg'        => ['Upload ECG Result', 'Upload one or multiple scanned ECG tracings or cardiologist reports (PDF, JPG, or PNG).', 'ecg', 'ecg'],
        'xray'       => ['Upload X-Ray Result', 'Upload one or multiple Chest X-Ray films or radiology reports (PDF, JPG, or PNG).', 'xray', 'xray'],
        'other'      => ['Upload Clinical Report', 'Attach additional diagnostic or medical clearance scans for clinic review.', 'report', 'laboratory'],
    ];
    [$intakeTitle, $intakeSubtitle, $intakeIcon, $intakeBackCat] = $intakeCatMap[$intakeType];
    ?>
    <a class="text-link" href="<?= h(url('diagnostics', ['cat' => $intakeBackCat, 'view' => 'results'])) ?>">← Back to <?= h(ucfirst($intakeBackCat)) ?> results</a>
    <div class="page-heading">
        <div>
            <?php if ($clinic): ?>
                <span class="diag-kicker"><?php ui_icon($intakeIcon, 'diag-kicker-icon'); ?><span>Multi-file Batch OCR Intake</span></span>
            <?php endif; ?>
            <h1><?= h($clinic ? $intakeTitle : 'Upload results') ?></h1>
            <p><?= h($clinic ? $intakeSubtitle : 'Upload PDF, JPG, or PNG lab sheets, ECGs, or X-rays for clinic review.') ?></p>
        </div>
        <?php if (!$clinic): ?>
            <div class="actions">
                <a class="button secondary" href="<?= h(url('reports')) ?>">My uploads</a>
            </div>
        <?php endif; ?>
    </div>
    <div class="intake-layout<?= $clinic ? '' : ' is-single' ?>">
        <section class="card panel">
            <?php if ($clinic): ?><h2>Select category &amp; queue scanned files</h2><?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="stack" data-upload-form
                  data-batch-endpoint="<?= h(url('intake')) ?>"
                  data-csrf="<?= h(csrf_token()) ?>"
                  data-is-clinic="<?= $clinic ? '1' : '0' ?>"
                  data-results-base="<?= h(url('diagnostics', ['view' => 'results'])) ?>">
                <?= form_action('upload') ?>
                <?php if ($clinic) employee_select($employees, $selectedEmployee); ?>

                <!-- Visual 4-Category Document Type Selector -->
                <div class="batch-type-field">
                    <span class="batch-field-label">Diagnostic category</span>
                    <div class="batch-type-grid" role="radiogroup" aria-label="Diagnostic category">
                        <?php foreach ([
                            'laboratory' => ['Laboratory', 'Chemistry · Hema · Urinalysis · Endo', 'flask'],
                            'ecg'        => ['ECG', 'Tracings & heart rhythm reports', 'ecg'],
                            'xray'       => ['X-Ray', 'Chest films & radiology sheets', 'xray'],
                            'other'      => ['Other', 'Additional clinical attachments', 'report'],
                        ] as $tKey => [$tName, $tHint, $tIcon]): ?>
                            <label class="batch-type-card<?= $intakeType === $tKey ? ' is-selected' : '' ?>" data-type-card>
                                <input type="radio" name="document_type" value="<?= h($tKey) ?>" <?= $intakeType === $tKey ? 'checked' : '' ?>>
                                <span class="batch-type-icon" aria-hidden="true"><?php ui_icon($tIcon); ?></span>
                                <span class="batch-type-copy">
                                    <strong><?= h($tName) ?></strong>
                                    <small><?= h($tHint) ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <label>APE year <?= $clinic ? '(leave blank for a non-APE report)' : '(required for laboratory reports)' ?>
                    <input type="number" name="ape_year" min="1900" max="2099" value="<?= h($intakeYear) ?>">
                </label>

                <div class="actions">
                    <button type="button" class="button secondary" data-upload-trigger><?php ui_icon('upload', 'diag-btn-icon'); ?><span>Add scanned files</span></button>
                    <button type="button" class="button secondary" data-camera-open><?php ui_icon('camera', 'diag-btn-icon'); ?><span>Capture page with camera</span></button>
                    <button type="button" class="quiet" data-batch-clear hidden>Clear queue</button>
                </div>

                <div class="batch-dropzone" data-batch-dropzone>
                    <input type="file" name="report_files[]" class="batch-file-input"
                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
                    <span class="batch-drop-orb" aria-hidden="true"><?php ui_icon('upload'); ?></span>
                    <strong>Drop as many scanned files here as you need</strong>
                    <small>Select multiple PDF, JPG, or PNG scans at once (up to 8 MB each · up to 5 pages per PDF). Each file is scanned and extracted by RapidOCR automatically.</small>
                    <span class="file-summary" data-file-summary hidden></span>
                </div>

                <!-- Live Multi-File Queue & Per-File OCR Progress -->
                <div class="batch-queue-wrap" data-batch-queue-wrap hidden>
                    <div class="batch-queue-head">
                        <strong data-batch-queue-count>0 files queued</strong>
                        <small>You can keep adding files or camera pages before starting OCR extraction.</small>
                    </div>
                    <ul class="batch-queue-list" data-batch-queue></ul>
                </div>

                <div class="batch-progress-box" data-batch-progress hidden aria-live="polite">
                    <div class="batch-progress-meta">
                        <strong data-batch-progress-label>Scanning files with RapidOCR…</strong>
                        <span class="numeric" data-batch-progress-pct>0%</span>
                    </div>
                    <progress class="batch-progress-meter" max="100" value="0" data-batch-progress-bar></progress>
                </div>

                <div class="batch-summary-box" data-batch-summary hidden role="status" aria-live="polite"></div>

                <p data-camera-message class="notice" role="status" aria-live="polite" hidden></p>
                <div class="camera-box" data-camera-panel hidden>
                    <label>Camera or USB document camera<select data-camera-list></select></label>
                    <video data-camera-view autoplay playsinline muted></video>
                    <small data-camera-hint>Keep the full page flat, well-lit, and in focus. You can capture multiple pages into the batch queue.</small>
                    <div class="actions">
                        <button type="button" class="button primary" data-capture disabled>Capture &amp; add page</button>
                        <button type="button" class="quiet" data-camera-close>Close camera</button>
                    </div>
                </div>
                <div class="capture-preview" data-capture-preview hidden>
                    <div class="capture-preview-head">
                        <div>
                            <strong data-capture-title>Last captured page preview</strong>
                            <small data-capture-meta>Added to your batch queue — capture another page or start scanning.</small>
                        </div>
                        <div class="actions">
                            <button type="button" class="button secondary" data-retake>Capture another</button>
                            <button type="button" class="quiet" data-clear-capture>Hide preview</button>
                        </div>
                    </div>
                    <div class="capture-frame"><img data-capture-image alt="Preview of the captured clinical scan"></div>
                </div>
                <div class="actions">
                    <button class="button primary" type="submit" data-submit-report><?= $clinic ? 'Scan & extract all files' : 'Upload files' ?></button>
                </div>
                <?php if (!$clinic): ?>
                    <p class="emp-footnote"><span class="default-pw-mark" aria-hidden="true">*</span> Uploaded files stay pending until reviewed by the clinic. Bring paper originals on your next visit.</p>
                <?php endif; ?>
            </form>
        </section>
        <?php if ($clinic): ?>
            <aside class="stack">
                <section class="card panel">
                    <h2>Unlimited multi-page OCR</h2>
                    <p>Drop multiple lab sheets (Chemistry, Hematology, Urinalysis, Endocrinology), ECG tracings, or Chest X-Rays in one batch. Files are uploaded and extracted sequentially so large stacks never hit upload size limits.</p>
                </section>
                <section class="card panel"><h2>Enter a report manually</h2><p>Use this for a readable report with an unfamiliar layout, when OCR is unavailable, or when you already have the verified values.</p>
                    <form method="post" class="stack" data-once-form>
                        <?= form_action('new_manual') ?>
                        <?php employee_select($employees, $selectedEmployee); ?>
                        <label>APE year (optional)<input type="number" name="ape_year" min="1900" max="2099" value="<?= h($intakeYear) ?>"></label>
                        <button class="button secondary" type="submit">Open manual entry</button>
                    </form>
                </section>
                <?php if ($config['demo_mode']): ?>
                    <section class="card panel sample-panel"><h2>Try a sample report</h2><p>Use the fictional lab report for Mara Santos to test upload and review.</p>
                        <form method="post" data-once-form>
                            <?= form_action('sample', ['employee_id' => 1, 'ape_year' => 2026]) ?>
                            <button type="submit" class="button secondary">Load sample report</button>
                        </form>
                    </section>
                <?php endif; ?>
            </aside>
        <?php endif; ?>
    </div>
<?php elseif ($page === 'review'): ?>
    <?php
    // Prepare OCR warnings, extraction badge label, and an automatic source-identity vs. employee mismatch check.
    $warnings = json_decode($report['extraction_note'] ?? '[]', true) ?: [];
    $methodLabel = match ($report['extraction_method'] ?? 'manual') {
        'pdf-text' => 'Digital PDF text',
        'rapidocr' => 'Image OCR (RapidOCR)',
        'tesseract' => 'Image OCR (Tesseract)',
        'paddleocr' => 'Image OCR (PaddleOCR)',
        'sample' => 'Practice sample',
        'demo' => 'Demo record',
        default => 'Manual entry',
    };
    // Source-identity mismatch warning is hidden in demo_mode (so testing real sample scans
    // against fictional demo employees stays clean) and activates automatically when demo_mode = false.
    $identityMismatch = false;
    if (!$config['demo_mode'] && !empty($report['source_identity'])) {
        $identityLower = strtolower($report['source_identity']);
        $empNoMatch = $report['employee_no'] !== '' && str_contains($identityLower, strtolower($report['employee_no']));
        $nameTokens = array_filter(preg_split('/\s+/', strtolower($report['full_name'])) ?: [], static fn(string $t): bool => strlen($t) >= 2);
        $nameMatch = $nameTokens && count(array_filter($nameTokens, static fn(string $t): bool => str_contains($identityLower, $t))) === count($nameTokens);
        $identityMismatch = !$empNoMatch && !$nameMatch;
    }
    $flagMissing = (bool)$report['storage_key'] || (bool)$warnings;
    $attachment = $report['document_type'] !== 'laboratory';
    $unitlessTests = ['specific gravity', 'sp. gravity', 'sp gravity', 'spgravity', 'ph',
        'hematocrit', 'segmenters', 'neutrophil', 'neutrophils', 'lymphocyte', 'lymphocytes',
        'monocyte', 'monocytes', 'eosinophil', 'eosinophils', 'basophil', 'basophils'];
    ?>
    <a class="text-link" href="<?= h(url('reports')) ?>">← Reports</a>
    <div class="page-heading">
        <div><h1><?= $attachment ? 'Attachment review' : 'Review laboratory report' ?></h1><p><?= h($report['full_name']) ?> · <?= h($report['employee_no']) ?> · <?= h($report['office']) ?></p></div>
        <div class="actions"><?php status_badge($report['review_status']);
            button('chart', 'Employee chart', ['id' => $report['employee_id']]);
            button('report', 'Open details', ['id' => $report['id']]); ?></div>
    </div>
    <div class="review-layout">
        <section class="card original review-original-sticky">
            <div class="panel-title">
                <h2>Original report</h2>
                <?php if ($report['storage_key']): ?><a class="text-link" href="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>" target="_blank" rel="noopener">Open original</a><?php endif; ?>
            </div>
            <?php
            $hasPreview = $report['storage_key'] && ($report['source_mime'] !== 'application/pdf'
                || is_file(scan_path($config, $report['storage_key']) . '.preview.png'));
            ?>
            <?php if ($hasPreview): ?>
                <div class="image-preview"><img src="<?= h(url('source', ['id' => $report['id'], 'preview' => '1'])) ?>" alt="Scan of the laboratory report"></div>
                <?php if ($report['source_mime'] === 'application/pdf'): ?>
                    <p class="card-foot">Page 1 preview shown. Use <strong>Open original</strong> to inspect multi-page PDFs.</p>
                <?php endif; ?>
            <?php elseif ($report['storage_key'] && $report['source_mime'] === 'application/pdf'): ?>
                <iframe src="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>" title="Original laboratory report PDF"></iframe>
            <?php elseif ($report['storage_key']): ?>
                <p class="empty">Open the original file to compare pages and confirm the results.</p>
            <?php else: ?><p class="empty">No source file is attached. Compare your entries with the paper report.</p><?php endif; ?>
            <?php if ((!$config['demo_mode'] && $report['source_identity']) || $report['storage_key']): ?>
                <div class="card-foot">
                    <?php if (!$config['demo_mode'] && $report['source_identity']): ?><span>Read from source: <strong><?= h($report['source_identity']) ?></strong></span><?php endif; ?>
                    <?php if ($report['storage_key']): ?><span>Paper original: <strong><?= $report['paper_received_at'] ? 'Received ' . h(date_label($report['paper_received_at'])) : 'Due at clinic' ?></strong></span><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="card panel review-editor-card">
            <div class="split-title review-editor-head">
                <div>
                    <h2><?= $attachment ? 'Attachment details' : 'Extracted results' ?></h2>
                    <small class="review-editor-sub">Compare each row with the original scan on the left before approving.</small>
                </div>
                <div class="actions">
                    <?php retry_ocr_button($report); ?>
                    <span class="status neutral"><?= h($attachment ? 'Attachment review' : ($report['document_check'] === 'manual_review' ? 'Manual review' : $methodLabel)) ?></span>
                </div>
            </div>
            <?php if ($identityMismatch): ?>
                <p class="notice error">The name or ID read from the source (<?= h($report['source_identity']) ?>) does not match <?= h($report['full_name']) ?> (<?= h($report['employee_no']) ?>). Verify the employee before approving.</p>
            <?php endif; ?>
            <?php if ($warnings): ?>
                <div class="notice warn review-warning-box" role="status">
                    <strong>Check before approving:</strong>
                    <ul>
                        <?php foreach ($warnings as $warning): ?>
                            <li><?= h(str_replace(
                                'The local Python OCR service is unavailable.',
                                'The local Python OCR service was unavailable during the last extraction.',
                                $warning
                            )) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" class="review-form" data-once-form>
                <?= form_action('save_report', ['report_id' => $report['id'], 'edit_version' => $report['edit_version']]) ?>

                <!-- Compact report metadata bar (2 tidy rows instead of tall scattered inputs) -->
                <div class="review-meta-grid">
                    <label class="review-meta-wide">Laboratory or facility
                        <input type="text" name="laboratory" value="<?= h($report['laboratory'] ?? '') ?>" maxlength="120"
                               placeholder="Diagnostic laboratory or clinic name"
                               class="<?= $flagMissing && empty($report['laboratory']) ? 'needs-check' : '' ?>">
                    </label>
                    <label>Report number
                        <input type="text" name="report_no" value="<?= h($report['report_no'] ?? '') ?>" maxlength="60"
                               placeholder="Control / Lab no."
                               class="<?= $flagMissing && empty($report['report_no']) ? 'needs-check' : '' ?>">
                    </label>
                    <label>Result date
                        <input type="date" name="report_date" value="<?= h($report['report_date'] ?? '') ?>"
                               class="<?= $flagMissing && empty($report['report_date']) ? 'needs-check' : '' ?>">
                    </label>
                    <?php document_type_field($report['document_type']); ?>
                    <label><span>APE year <small>(optional)</small></span>
                        <input type="number" name="ape_year" min="1900" max="2099" value="<?= h($report['ape_year'] ?? '') ?>" placeholder="2026">
                    </label>
                </div>

                <?php if (!$attachment || $report['results']): ?>
                <!-- Compact spreadsheet-style laboratory table: 1 crisp line per test + optional expandable Panel/Remark -->
                <div class="review-table-wrap" aria-label="Laboratory measurements">
                    <div class="review-table-head" aria-hidden="true">
                        <span>Test</span>
                        <span>Result</span>
                        <span>Unit</span>
                        <span>Reference range</span>
                        <span class="sr-only">Actions</span>
                    </div>
                    <div class="review-rows" data-test-rows>
                    <?php
                    $testRow = static function (array $test, bool $highlightUnit = false) use ($unitlessTests): void {
                        $name = (string)($test['test_name'] ?? '');
                        $val = (string)($test['result_value'] ?? '');
                        $unit = (string)($test['unit'] ?? '');
                        $ref = (string)($test['reference_range'] ?? '');
                        $remark = (string)($test['remark'] ?? '');
                        $reasons = is_array($test['review_reasons'] ?? null) ? $test['review_reasons'] : [];
                        $baseName = strtolower(trim((string)preg_replace('/\s*\([^)]*\)$/', '', $name)));
                        $unitMissing = $highlightUnit && $val !== '' && preg_match('/\d/', $val) && $unit === '' && !in_array($baseName, $unitlessTests, true);
                        $hasExtras = $remark !== '';
                        $hasNameFlag = in_array('Test name matched approximately', $reasons, true);
                        $hasValFlag = in_array('Uncertain characters', $reasons, true) || in_array('Column association unclear', $reasons, true);
                        ?>
                        <div class="result-row review-row <?= $reasons ? 'has-ocr-flags' : '' ?>">
                            <input type="hidden" name="review_reasons[]" value="<?= h($reasons ? json_encode($reasons) : '') ?>">
                            <div class="review-row-main">
                                <input type="text" name="test_name[]" value="<?= h($name) ?>" maxlength="120"
                                       placeholder="Test name" aria-label="Test name"
                                       class="<?= $hasNameFlag ? 'needs-check' : '' ?>">
                                <input type="text" name="result_value[]" value="<?= h($val) ?>" maxlength="200"
                                       placeholder="Value" aria-label="Result value"
                                       class="numeric review-val-input <?= ($name !== '' && $val === '') || $hasValFlag ? 'needs-check' : '' ?>">
                                <input type="text" name="unit[]" value="<?= h($unit) ?>" maxlength="40"
                                       placeholder="—" aria-label="Unit"
                                       class="review-unit-input <?= $unitMissing ? 'needs-check' : '' ?>">
                                <input type="text" name="reference_range[]" value="<?= h($ref) ?>" maxlength="200"
                                       placeholder="—" aria-label="Printed reference range"
                                       class="review-ref-input">
                                <div class="review-row-actions">
                                    <button type="button" class="review-more-btn <?= $hasExtras ? 'has-note' : '' ?>"
                                            data-toggle-extras aria-expanded="<?= $hasExtras ? 'true' : 'false' ?>"
                                            title="Panel and flag/remark">⋯</button>
                                    <button type="button" class="remove" aria-label="Remove test result" title="Remove row" data-remove-row>×</button>
                                </div>
                            </div>
                            <?php if ($reasons): ?>
                                <div class="review-ocr-reasons" role="note" aria-label="OCR review reasons">
                                    <?php foreach ($reasons as $reason): ?>
                                        <span class="ocr-reason-chip"><?= h($reason) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="review-row-extras" data-row-extras <?= $hasExtras ? '' : 'hidden' ?>>
                                <label>Panel
                                    <select name="panel[]">
                                        <option value="">Auto panel</option>
                                        <?php foreach (LAB_PANELS as $panel): ?><option <?= $name !== '' && lab_panel($test) === $panel ? 'selected' : '' ?>><?= h($panel) ?></option><?php endforeach; ?>
                                    </select>
                                </label>
                                <label>Flag or remark
                                    <input type="text" name="remark[]" value="<?= h($remark) ?>" maxlength="200" placeholder="Flag or lab remark">
                                </label>
                            </div>
                        </div>
                        <?php
                    };
                    foreach ($report['results'] ?: [[]] as $test) $testRow($test, $flagMissing);
                    ?>
                    </div>
                    <template id="result-row-template"><?php $testRow([]); ?></template>
                    <div class="review-table-foot">
                        <button type="button" class="quiet add-result" data-add-row>+ Add result row</button>
                        <small>Click <strong>⋯</strong> on any row to change its panel or add a flag/remark.</small>
                    </div>
                </div>
                <?php endif; ?>

                <label class="review-interp-field">
                    <span>Clinical interpretation / impression <small>(optional — visible to employee once saved)</small></span>
                    <textarea name="interpretation" maxlength="3000" rows="3" placeholder="Enter physician or nurse clinical interpretation, impression, or recommended follow-up"><?= h($report['interpretation'] ?? '') ?></textarea>
                </label>

                <details class="review-note-drawer" <?= !empty($report['review_message']) ? 'open' : '' ?>>
                    <summary>Optional message to employee while Pending</summary>
                    <div class="review-note-body">
                        <textarea name="review_message" maxlength="600" rows="2" placeholder="Optional note for the employee regarding this report"><?= h($report['review_message'] ?? '') ?></textarea>
                    </div>
                </details>

                <label class="confirm"><input type="checkbox" name="confirmed" value="yes">I checked the original and confirmed the employee, document type, date, and result values.</label>
                <div class="actions">
                    <button type="submit" name="approve" value="1" class="button primary">Approve report</button>
                    <button type="submit" class="button secondary">Save draft</button>
                </div>
            </form>
        </section>
    </div>
<?php else: ?>
    <?php $approved = $report['review_status'] === 'reviewed'; $attachment = $report['document_type'] !== 'laboratory'; ?>
    <a class="text-link" href="<?= h(url('reports')) ?>">← Reports</a>
    <div class="page-heading">
        <div><h1><?= h(($clinic || $approved) && $report['report_no'] ? $report['report_no'] : 'Report #' . $report['id']) ?></h1>
            <p><?= h($report['full_name']) ?> · <?= h(DOCUMENT_TYPES[$report['document_type']]) ?><?php if ($clinic || $approved): ?> · <?= h(date_label($report['report_date'])) ?><?php endif; ?></p></div>
        <div class="actions"><?php status_badge($report['review_status']); ?>
            <?php if ($clinic) {
                button('chart', 'Employee chart', ['id' => $report['employee_id']]);
                retry_ocr_button($report);
            } ?>
            <?php if ($approved && !$attachment) button('print_result', 'Print / Save PDF', ['id' => $report['id']], true);
            elseif ($clinic && !$approved) button('review', $attachment ? 'Review attachment' : 'Review report', ['id' => $report['id']], true); ?>
        </div>
    </div>
    <div class="intake-layout">
        <section class="card">
            <div class="panel-title"><h2><?= $attachment ? 'Clinical attachment' : ($clinic || $approved ? 'Laboratory results' : 'Digital submission') ?></h2></div>
            <?php if ($clinic || $approved): ?>
                <?php if (!$attachment): ?>
                    <?php if ($approved && !empty($reportFindings)): ?>
                        <div class="table-scroll" tabindex="0" role="region" aria-label="Approved laboratory measurements with reference comparison">
                            <table class="measurements-table">
                                <thead>
                                    <tr>
                                        <th>Panel</th>
                                        <th>Test</th>
                                        <th>Result</th>
                                        <th>Reference range</th>
                                        <th>Comparison</th>
                                        <?php if (!$clinic): ?><th>Clinic check-in</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($report['results'] as $rRow):
                                    $ev = $reportFindings[(int)$rRow['row_order']] ?? null;
                                    $fKey = $ev ? $ev['finding_key'] : '';
                                    $openC = $fKey !== '' ? ($openConsultByFinding[$fKey] ?? null) : null;
                                ?>
                                    <tr>
                                        <td><?= h(lab_panel($rRow)) ?></td>
                                        <td><strong><?= h($rRow['test_name']) ?></strong></td>
                                        <td class="numeric"><?= h(trim($rRow['result_value'] . ' ' . $rRow['unit'])) ?></td>
                                        <td><?= h($rRow['reference_range'] ?: '—') ?></td>
                                        <td>
                                            <?php if ($ev): finding_badge($ev); else: ?><span>—</span><?php endif; ?>
                                            <?php if ($ev && $ev['comparison_reason'] !== ''): ?><small><?= h($ev['comparison_reason']) ?></small><?php endif; ?>
                                        </td>
                                        <?php if (!$clinic): ?>
                                            <td>
                                                <?php if ($openC): ?>
                                                    <a class="table-link" href="<?= h(url('consult', ['id' => $openC['id']])) ?>">Open consultation</a>
                                                <?php elseif ($ev && $ev['check_in_eligible']): ?>
                                                    <a class="table-link" href="<?= h(url('checkin', ['kind' => 'lab_result', 'source_id' => $report['id'], 'item' => $rRow['row_order']])) ?>">Check in with the clinic</a>
                                                <?php else: ?>
                                                    <span class="muted-dash">—</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <?php result_table($report['results']); ?>
                    <?php endif; ?>
                <?php endif; ?>
                <p class="card-foot"><?= h($report['laboratory'] ?: 'Facility name not recorded') ?>
                    <?php if ($report['reviewer']): ?> <span>Reviewed by <?= h($report['reviewer']) ?></span><?php endif; ?>
                </p>
            <?php else: ?><p class="empty">The clinic is reviewing this upload. Approved results will appear here.</p><?php endif; ?>
            <?php if (!$approved && $report['review_message']): ?>
                <div class="panel guidance"><strong>Message from the clinic</strong><p><?= nl2br(h($report['review_message'])) ?></p></div>
            <?php endif; ?>
            <?php if (!empty($report['interpretation']) || $clinic): ?>
                <div class="panel report-interp-panel">
                    <div class="diag-interp-box-head">
                        <strong>Clinical Interpretation</strong>
                        <?php if (!empty($report['interpreter_name'])): ?>
                            <small>
                                <?= h($report['interpreter_name']) ?>
                                <?php if (!empty($report['interpreter_role'])): ?> (<?= h(ROLE_LABELS[$report['interpreter_role']] ?? $report['interpreter_role']) ?>)<?php endif; ?>
                                <?php if (!empty($report['interpretation_at'])): ?> · <?= h(date_label(substr((string)$report['interpretation_at'], 0, 10))) ?><?php endif; ?>
                            </small>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($report['interpretation'])): ?>
                        <p><?= nl2br(h($report['interpretation'])) ?></p>
                    <?php else: ?>
                        <p class="diag-interp-empty">No clinical interpretation recorded yet.</p>
                    <?php endif; ?>
                    <?php if ($clinic): ?>
                        <form method="post" class="diag-interp-form" data-once-form>
                            <?= form_action('save_interpretation', ['report_id' => $report['id'], 'return_page' => 'report']) ?>
                            <label>
                                <span><?= !empty($report['interpretation']) ? 'Update interpretation' : 'Add interpretation' ?></span>
                                <textarea name="interpretation" rows="3" maxlength="3000" placeholder="Enter physician or nurse interpretation / impression"><?= h($report['interpretation'] ?? '') ?></textarea>
                            </label>
                            <div class="actions">
                                <button type="submit" class="button primary"><?= !empty($report['interpretation']) ? 'Update interpretation' : 'Save interpretation' ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <aside class="card panel">
            <h2>Paper original</h2>
            <?php if ($report['storage_key']): ?>
                <p>
                    <?php if ($report['paper_received_at']): ?>
                        Received on <?= h(date_label($report['paper_received_at'])) ?><?= $report['receiver'] ? ' (' . h($report['receiver']) . ')' : '' ?>.
                    <?php else: ?>
                        The paper original is due at the clinic.
                    <?php endif; ?>
                </p>
                <div class="actions section-top">
                    <a class="button secondary" href="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>" target="_blank" rel="noopener">Open original</a>
                    <?php if ($clinic && !$report['paper_received_at']): ?>
                        <form method="post" data-once-form><?= form_action('receive_paper', ['report_id' => $report['id']]) ?>
                            <button type="submit" class="button primary">Mark original received</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php else: ?><p>No uploaded original is attached.</p><?php endif; ?>
        </aside>
    </div>
<?php endif; ?>
