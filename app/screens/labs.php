<?php
/**
 * Laboratory workflow screens rendered inside app/view.php:
 * - 'reports': Searchable list of reports with All / Pending / Approved filters.
 * - 'intake':  File upload (scanner PDF/JPG/PNG) + live camera capture/preview/Retake + clinic manual entry.
 * - 'review':  Clinic side-by-side original scan & editable draft (save draft or approve).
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
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>Approved</span>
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
                        'returned' => ['Returned', (int)$reportKpis['returned']],
                        'reviewed' => ['Approved', (int)$reportKpis['reviewed']],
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
                                    <span class="div-stat-pill is-reviewed"><?= (int)$divGroup['reviewed'] ?> approved</span>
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
                    <?php foreach (['all' => 'All reports', 'needs_review' => 'Pending', 'returned' => 'Returned', 'reviewed' => 'Approved'] as $key => $name): ?>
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
    <a class="text-link intake-back-link" href="<?= h(url('diagnostics', ['cat' => $intakeBackCat, 'view' => 'results'])) ?>">← Back to <?= h(ucfirst($intakeBackCat)) ?> results</a>
    <div class="page-heading intake-page-head">
        <div>
            <?php if ($clinic): ?>
                <span class="diag-kicker"><?php ui_icon($intakeIcon, 'diag-kicker-icon'); ?><span>Multi-file Batch OCR Intake</span></span>
            <?php endif; ?>
            <h1><?= h($clinic ? $intakeTitle : 'Upload results') ?></h1>
            <p class="intake-sub"><?= h($clinic ? $intakeSubtitle : 'Scan a paper report or choose PDF, JPG, or PNG files for clinic review.') ?></p>
        </div>
        <?php if (!$clinic): ?>
            <div class="actions">
                <a class="button secondary" href="<?= h(url('reports')) ?>">My uploads</a>
            </div>
        <?php endif; ?>
    </div>
    <div class="intake-layout<?= $clinic ? '' : ' is-single' ?>">
        <section class="card panel intake-panel">
            <?php if ($clinic): ?><h2>Select category &amp; queue scanned files</h2><?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="stack intake-form" data-upload-form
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

                <label class="intake-year-field">
                    <span>APE year <small class="intake-year-hint"><?= $clinic ? '(optional for non-APE)' : '(for lab reports)' ?></small></span>
                    <input type="number" name="ape_year" min="1900" max="2099" value="<?= h($intakeYear) ?>">
                </label>

                <div class="intake-capture-actions">
                    <button type="button" class="button primary intake-cam-cta" data-camera-open><?php ui_icon('camera', 'diag-btn-icon'); ?><span>Scan with camera</span></button>
                    <button type="button" class="button secondary intake-file-cta" data-upload-trigger><?php ui_icon('upload', 'diag-btn-icon'); ?><span>Choose files</span></button>
                    <button type="button" class="quiet intake-clear-cta" data-batch-clear hidden>Clear queue</button>
                </div>

                <!-- Hidden native mobile camera input (1-tap fallback / iOS hardware autofocus) -->
                <input type="file" class="sr-only" accept="image/jpeg,image/png,image/*" capture="environment" data-native-camera-input tabindex="-1">

                <div class="batch-dropzone" data-batch-dropzone>
                    <input type="file" name="report_files[]" class="batch-file-input"
                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
                    <span class="batch-drop-orb" aria-hidden="true"><?php ui_icon('upload'); ?></span>
                    <strong>Drop scanned files here or click to browse</strong>
                    <small>PDF, JPG, or PNG · up to 8 MB each · automatic RapidOCR extraction</small>
                    <span class="file-summary" data-file-summary hidden></span>
                </div>

                <p data-camera-message class="notice" role="status" aria-live="polite" hidden></p>

                <!-- Live Multi-File Queue & Per-File OCR Progress -->
                <div class="batch-queue-wrap" data-batch-queue-wrap hidden>
                    <div class="batch-queue-head">
                        <strong data-batch-queue-count>0 files queued</strong>
                        <small>Add more pages or tap upload when ready.</small>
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

                <div class="actions intake-submit-row" data-submit-row>
                    <button class="button primary" type="submit" data-submit-report><?= $clinic ? 'Scan & extract all files' : 'Upload & extract' ?></button>
                </div>
                <?php if (!$clinic): ?>
                    <p class="emp-footnote">Lab scans are saved as drafts. Check each one and tap Submit to clinic. Other report types go straight to the clinic.</p>
                <?php endif; ?>

                <!-- Full-Screen Native-Style Camera Scanner Overlay (Zero Scrolling on Mobile) -->
                <div class="cam-modal" data-camera-panel role="dialog" aria-modal="true" aria-label="Document camera scanner" hidden>
                    <div class="cam-stage" data-camera-stage="live">
                        <div class="cam-topbar">
                            <button type="button" class="cam-circle-btn" data-camera-close aria-label="Close camera">×</button>
                            <span class="cam-pill" data-camera-status-pill>Laboratory · <?= h($intakeYear ?: (string)$year) ?></span>
                            <label class="cam-lens-wrap" aria-label="Switch camera lens">
                                <select class="cam-lens-select" data-camera-list></select>
                            </label>
                        </div>

                        <div class="cam-viewport">
                            <video class="cam-video" data-camera-view autoplay playsinline muted></video>
                            <div class="cam-guide" aria-hidden="true">
                                <span class="cam-corner tl"></span>
                                <span class="cam-corner tr"></span>
                                <span class="cam-corner bl"></span>
                                <span class="cam-corner br"></span>
                            </div>
                            <span class="cam-hint" data-camera-hint>Align full page inside the frame</span>
                            <div class="cam-flash" data-camera-flash aria-hidden="true"></div>
                            <div class="cam-error-card" data-camera-error hidden>
                                <strong data-camera-error-title>Camera unavailable</strong>
                                <p data-camera-error-copy>Allow camera permission in your browser, or use your phone’s built-in camera below.</p>
                                <div class="cam-error-acts">
                                    <button type="button" class="cam-action-primary" data-native-camera-btn>Open phone camera</button>
                                    <button type="button" class="cam-action-ghost" data-camera-files-btn>Choose files</button>
                                </div>
                            </div>
                        </div>

                        <div class="cam-controls">
                            <div class="cam-ctrl-left">
                                <button type="button" class="cam-side-btn" data-native-camera-btn data-cam-alt-native title="Use device camera">Phone cam</button>
                                <button type="button" class="cam-thumb-btn" data-camera-thumb-wrap hidden aria-label="View queued pages">
                                    <img class="cam-thumb-img" data-camera-thumb-img alt="">
                                    <span class="cam-thumb-badge" data-camera-thumb-badge>0</span>
                                </button>
                            </div>
                            <button type="button" class="cam-shutter" data-capture disabled aria-label="Capture document page">
                                <span class="cam-shutter-core" aria-hidden="true"></span>
                            </button>
                            <div class="cam-ctrl-right">
                                <button type="button" class="cam-side-btn" data-camera-files-btn data-cam-alt-files>Files</button>
                                <button type="button" class="cam-done-pill" data-camera-done-upload hidden>Upload</button>
                            </div>
                        </div>
                    </div>

                    <!-- Instant Full-Screen Shot Review (Retake / Add page / Use & Upload) -->
                    <div class="cam-stage is-review" data-camera-stage="review" hidden>
                        <div class="cam-topbar">
                            <button type="button" class="cam-circle-btn" data-shot-retake aria-label="Retake photo">‹</button>
                            <span class="cam-pill" data-camera-shot-meta>Page preview</span>
                            <button type="button" class="cam-circle-btn" data-camera-close aria-label="Close camera">×</button>
                        </div>
                        <div class="cam-viewport is-review">
                            <img class="cam-shot-img" data-camera-shot-img alt="Captured document preview">
                        </div>
                        <div class="cam-review-bar">
                            <button type="button" class="cam-rev-ghost" data-shot-retake>Retake</button>
                            <button type="button" class="cam-rev-soft" data-shot-add-more>Add page</button>
                            <button type="button" class="cam-rev-primary" data-shot-upload>Use &amp; upload</button>
                        </div>
                    </div>
                </div>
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
    $isEcg = $report['document_type'] === 'ecg';
    $isXray = $report['document_type'] === 'xray';
    $canReturn = can_return_lab($report, $user);
    ?>
    <a class="text-link back-pill-link" href="<?= h(url('reports')) ?>">← Reports</a>
    <div class="page-heading">
        <div><h1><?= $isEcg ? 'Review ECG report' : ($isXray ? 'Review X-Ray report' : ($attachment ? 'Attachment review' : 'Review laboratory report')) ?></h1><p><?= h($report['full_name']) ?> · <?= h($report['employee_no']) ?> · <?= h($report['office']) ?></p></div>
        <div class="actions"><?php status_badge($report['review_status']);
            button('chart', 'Employee chart', ['id' => $report['employee_id']]);
            button('report', 'Open details', ['id' => $report['id']]); ?></div>
    </div>
    <?php if (!$attachment): ?>
        <?php lab_tracker($labProgress); ?>
        <?php if ($canReturn && $labProgress['stage'] === 'submitted'): ?>
            <form method="post" class="lab-start" data-once-form>
                <?php form_action('start_review', ['report_id' => $report['id'], 'edit_version' => $report['edit_version']]); ?>
                <span>Start review to notify the employee and pause their edits.</span>
                <button type="submit" class="button primary">Start review</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <div class="review-layout">
        <section class="card original review-original-sticky is-studio-frame">
            <div class="panel-title review-studio-head">
                <h2><?php ui_icon('report', 'review-studio-ic'); ?><span>Original report</span></h2>
                <?php if ($report['storage_key']): ?><a class="review-orig-open-pill" href="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>" <?= scan_viewer_attrs((int)$report['id'], (string)($report['source_mime'] ?? 'image/jpeg'), ($report['report_no'] ?: 'Report #' . $report['id']) . ' · ' . $report['full_name'], DOCUMENT_TYPES[$report['document_type']] . ($report['laboratory'] ? ' · ' . $report['laboratory'] : '')) ?>>Open original ↗</a><?php endif; ?>
            </div>
            <?php
            $hasPreview = $report['storage_key'] && ($report['source_mime'] !== 'application/pdf'
                || is_file(scan_path($config, $report['storage_key']) . '.preview.png'));
            ?>
            <?php if ($hasPreview): ?>
                <div class="review-preview-wrap" data-xray-inline-stage>
                    <div class="image-preview<?= $isXray ? ' is-xray-frame' : '' ?>">
                        <img data-xray-inline-img src="<?= h(url('source', ['id' => $report['id'], 'preview' => '1'])) ?>" alt="Scan of the clinical report">
                    </div>
                    <?php if ($report['source_mime'] !== 'application/pdf'): ?>
                        <div class="review-scan-tools" role="toolbar" aria-label="Scan viewing tools">
                            <button type="button" class="review-scan-btn" data-xray-inline-toggle="invert" aria-pressed="false">Invert</button>
                            <button type="button" class="review-scan-btn" data-xray-inline-toggle="contrast" aria-pressed="false">Contrast</button>
                            <button type="button"
                                    class="review-scan-btn is-accent"
                                    data-xray-open
                                    data-xray-src="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>"
                                    data-xray-title="<?= h(($report['report_no'] ?: 'Report #' . $report['id']) . ' · ' . $report['full_name']) ?>"
                                    data-xray-meta="<?= h(DOCUMENT_TYPES[$report['document_type']] . ($report['laboratory'] ? ' · ' . $report['laboratory'] : '')) ?>">Full screen</button>
                        </div>
                    <?php endif; ?>
                </div>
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
            <?php if (in_array($report['last_report_event'], ['employee_submitted', 'employee_corrected', 'employee_resubmitted'], true)): ?>
                <p class="notice warn">The employee <?= $report['last_report_event'] === 'employee_submitted' ? 'submitted' : 'sent corrections to' ?> this report. Verify all entries against the original scan before approval.</p>
            <?php endif; ?>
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
            <form method="post" class="review-form" data-once-form data-guard-unsaved>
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

                <?php if ($isEcg): ?>
                <?php $ecgMetricMap = ecg_metrics_from_results($report['results'] ?? []); ?>
                <!-- Structured Editable ECG Measurements Grid (auto-filled by OCR when readable; blank fields stay optional) -->
                <div class="review-ecg-box" data-ecg-editor>
                    <div class="review-ecg-head">
                        <div>
                            <strong>Printed ECG parameters</strong>
                            <small>Extracted from the ECG header when legible — edit or type values from the tracing on the left.</small>
                        </div>
                        <span class="review-ecg-tag">Optional</span>
                    </div>
                    <div class="review-ecg-grid">
                        <?php foreach (ECG_PARAM_SPECS as $paramName => $spec):
                            $existingMetric = $ecgMetricMap[$spec['key']] ?? null;
                            $valStr = $existingMetric ? $existingMetric['raw'] : '';
                            $isDerivedRr = $spec['key'] === 'rr' && $existingMetric && !empty($existingMetric['derived']);
                        ?>
                            <div class="review-ecg-cell">
                                <input type="hidden" name="test_name[]" value="<?= h($paramName) ?>">
                                <input type="hidden" name="unit[]" value="<?= h($spec['unit']) ?>">
                                <input type="hidden" name="reference_range[]" value="<?= h($spec['ref']) ?>">
                                <input type="hidden" name="panel[]" value="ECG">
                                <input type="hidden" name="remark[]" value="">
                                <input type="hidden" name="review_reasons[]" value="">
                                <label>
                                    <span class="review-ecg-label"><?= h($spec['label']) ?></span>
                                    <div class="review-ecg-input-wrap">
                                        <input type="text"
                                               inputmode="decimal"
                                               name="result_value[]"
                                               value="<?= h($valStr) ?>"
                                               maxlength="16"
                                               placeholder="<?= h($spec['placeholder']) ?>"
                                               data-ecg-input="<?= h($spec['key']) ?>"
                                               <?= $isDerivedRr ? 'data-ecg-auto="1"' : '' ?>
                                               class="numeric">
                                        <span class="review-ecg-unit"><?= h($spec['unit']) ?></span>
                                    </div>
                                    <small class="review-ecg-ref"><?= h($spec['ref']) ?></small>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php elseif (!$attachment || $report['results']): ?>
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
                    $testRow = static function (array $test): void {
                        $name = (string)($test['test_name'] ?? '');
                        $val = (string)($test['result_value'] ?? '');
                        $unit = (string)($test['unit'] ?? '');
                        $ref = (string)($test['reference_range'] ?? '');
                        $remark = (string)($test['remark'] ?? '');
                        $reasons = is_array($test['review_reasons'] ?? null) ? $test['review_reasons'] : [];
                        $checks = lab_scan_checks($test);
                        $displayReasons = array_unique(array_merge($reasons, array_values($checks)));
                        $unitMissing = isset($checks['unit']);
                        $hasExtras = $remark !== '';
                        $hasNameFlag = isset($checks['name']);
                        $hasValFlag = isset($checks['value']);
                        ?>
                        <div class="result-row review-row <?= $displayReasons ? 'has-ocr-flags' : '' ?>">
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
                                       class="review-ref-input <?= isset($checks['reference']) ? 'needs-check' : '' ?>">
                                <div class="review-row-actions">
                                    <button type="button" class="review-more-btn <?= $hasExtras ? 'has-note' : '' ?>"
                                            data-toggle-extras aria-expanded="<?= $hasExtras ? 'true' : 'false' ?>"
                                            title="Panel and flag/remark">⋯</button>
                                    <button type="button" class="remove" aria-label="Remove test result" title="Remove row" data-remove-row>×</button>
                                </div>
                            </div>
                            <?php if ($displayReasons): ?>
                                <div class="review-ocr-reasons" role="note" aria-label="OCR review reasons">
                                    <?php foreach ($displayReasons as $reason): ?>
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
                    foreach ($report['results'] ?: [[]] as $test) $testRow($test);
                    ?>
                    </div>
                    <template id="result-row-template"><?php $testRow([]); ?></template>
                    <div class="review-table-foot">
                        <button type="button" class="quiet add-result" data-add-row>+ Add result row</button>
                        <small>Click <strong>⋯</strong> on any row to change its panel or add a flag/remark.</small>
                    </div>
                </div>
                <?php endif; ?>

                <div class="review-interp-field" data-interp-group>
                    <label>
                        <span>Clinical interpretation / impression <small>(optional — visible to employee once saved)</small></span>
                        <?php if ($isEcg || $isXray): ?>
                            <div class="interp-chip-bar" role="group" aria-label="Standard clinical impression quick picks">
                                <span class="interp-chip-label">Quick insert:</span>
                                <?php foreach ($isEcg ? ECG_QUICK_IMPRESSIONS : XRAY_ENHANCED_IMPRESSIONS as $preset): ?>
                                    <button type="button" class="interp-chip" data-interp-chip="<?= h($preset) ?>"><?= h($preset) ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <textarea name="interpretation" data-interp-textarea maxlength="3000" rows="<?= $attachment ? '5' : '3' ?>" placeholder="Enter physician or nurse clinical interpretation, impression, or recommended follow-up"><?= h($report['interpretation'] ?? '') ?></textarea>
                    </label>
                </div>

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
            <?php if ($canReturn): ?>
                <details class="lab-return">
                    <summary>Return for correction</summary>
                    <form method="post" data-once-form>
                        <?php form_action('return_lab', ['report_id' => $report['id'], 'edit_version' => $report['edit_version']]); ?>
                        <label>What should the employee correct?
                            <textarea rows="3" name="instructions" maxlength="600" required placeholder="Identify the test and the field to check against the original."></textarea>
                        </label>
                        <p>The employee will receive your instructions and the last saved version. Save any edits above first.</p>
                        <button type="submit" class="button secondary">Return to employee</button>
                    </form>
                </details>
            <?php endif; ?>
        </section>
    </div>
<?php elseif ($editingLab): ?>
    <?php require __DIR__ . '/lab-draft.php'; ?>
<?php else: ?>
    <?php
    $approved = $report['review_status'] === 'reviewed';
    $attachment = $report['document_type'] !== 'laboratory';
    $isEcg = $report['document_type'] === 'ecg';
    $isXray = $report['document_type'] === 'xray';
    $backHref = (!$clinic && ($isEcg || $isXray))
        ? url('diagnostics', ['cat' => $report['document_type'], 'view' => 'results'])
        : url('reports');
    $backLabel = (!$clinic && $isXray) ? '← X-Ray' : ((!$clinic && $isEcg) ? '← ECG' : '← Reports');
    $xrayMetaHead = $isXray ? xray_parse_report((string)($report['interpretation'] ?? '')) : null;
    $pageHeadingTitle = ($isXray && $xrayMetaHead && $xrayMetaHead['exam'] !== '' && ($clinic || $approved))
        ? $xrayMetaHead['exam']
        : (($clinic || $approved) && $report['report_no']
            ? $report['report_no']
            : ($isEcg ? 'ECG #' . $report['id'] : ($isXray ? 'X-Ray #' . $report['id'] : 'Report #' . $report['id'])));
    $subBits = [];
    if ($clinic) {
        $subBits[] = $report['full_name'];
    }
    if ($isXray && $xrayMetaHead && $xrayMetaHead['xray_no'] !== '' && ($clinic || $approved)) {
        $subBits[] = $xrayMetaHead['xray_no'];
    } elseif ($isXray || $isEcg) {
        if (!empty($report['laboratory'])) {
            $subBits[] = $report['laboratory'];
        }
    } else {
        $subBits[] = DOCUMENT_TYPES[$report['document_type']];
    }
    if (!empty($report['report_date'])) {
        $subBits[] = date_label($report['report_date']);
    } elseif (!$subBits) {
        $subBits[] = DOCUMENT_TYPES[$report['document_type']];
    }
    $isLab = !$attachment;
    $useCompactMob = $isEcg || $isXray || $isLab;
    ?>
    <div class="report-top-nav<?= $useCompactMob ? ' is-media-nav' : '' ?>">
        <a class="text-link back-pill-link" href="<?= h($backHref) ?>"><?= h($backLabel) ?></a>
        <?php if ($useCompactMob): ?>
            <span class="report-top-status-mob"><?php status_badge($report['review_status']); ?></span>
        <?php endif; ?>
    </div>
    <div class="page-heading report-detail-head<?= $useCompactMob ? ' is-media-report' : '' ?><?= $isLab ? ' is-lab-report' : '' ?>">
        <div>
            <h1><?= h($pageHeadingTitle) ?></h1>
            <p><?= h(implode(' · ', $subBits)) ?></p>
        </div>
        <div class="actions"><?php status_badge($report['review_status']); ?>
            <?php if ($clinic) {
                button('chart', 'Employee chart', ['id' => $report['employee_id']]);
                retry_ocr_button($report);
            } ?>
            <?php if ($approved && !$attachment) button('print_result', 'Print / Save PDF', ['id' => $report['id']], true);
            elseif ($clinic && $report['review_status'] === 'needs_review') button('review', $isEcg ? 'Review ECG' : ($isXray ? 'Review X-Ray' : ($attachment ? 'Review attachment' : 'Review report')), ['id' => $report['id']], true); ?>
        </div>
    </div>
    <?php if ($isLab) lab_tracker($labProgress); ?>
    <?php if ($clinic && $report['review_status'] === 'returned'): ?>
        <p class="notice warn">Waiting for the employee to make corrections and resubmit this report.</p>
    <?php endif; ?>
    <?php if (!$clinic && $isLab && !$approved && (int)$report['submitted_by'] === (int)$user['id']): ?>
        <section class="card panel lab-handoff">
            <div><h2><?= $labProgress['stage'] === 'review' ? 'Under clinic review' : 'Submitted to clinic' ?></h2>
                <p>These readings are pending verification by a nurse or doctor.</p>
            </div>
            <?php if ($canEditLab): ?>
                <a class="button primary" href="<?= h(url('report', ['id' => $report['id'], 'edit' => 1])) ?>">Edit readings</a>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <div class="intake-layout<?= $useCompactMob ? ' is-media-layout' : '' ?><?= $isLab ? ' is-lab-layout' : '' ?>">
        <section class="card<?= ($isEcg || $isXray) ? ' ecg-report-card' : ($isLab ? ' lab-report-card' : '') ?>">
            <div class="panel-title<?= $useCompactMob ? ' report-inner-title' : '' ?>"><h2><?= $isEcg ? 'Digital ECG summary' : ($isXray ? 'Chest X-Ray & findings' : ($attachment ? 'Clinical attachment' : ($clinic || $approved ? 'Laboratory results' : 'Digital submission'))) ?></h2></div>
            <?php if ($isEcg): ?>
                <?php render_digital_ecg_dashboard($report, $clinic, $reportEmployee ?? [], false); ?>
            <?php elseif ($isXray): ?>
                <?php render_digital_xray_dashboard($report, $clinic, false); ?>
            <?php elseif ($clinic || $approved): ?>
                <?php if (!$attachment): ?>
                    <?php if ($approved && !empty($reportFindings)): ?>
                        <div class="table-scroll lab-desk-table" tabindex="0" role="region" aria-label="Approved laboratory measurements with reference comparison">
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
                                    $isNumericRow = numeric_result(trim((string)($rRow['result_value'] ?? ''))) !== null;
                                    $rowTrendParams = ['cat' => 'laboratory', 'view' => 'trends', 'focus' => lab_test_key((string)$rRow['test_name'])];
                                    if ($clinic && !empty($report['employee_id'])) {
                                        $rowTrendParams['employee'] = (int)$report['employee_id'];
                                    }
                                ?>
                                    <tr>
                                        <td><?= h(lab_panel($rRow)) ?></td>
                                        <td>
                                            <strong><?= h($rRow['test_name']) ?></strong>
                                            <?php if ($isNumericRow): ?>
                                                <a class="report-trend-link" href="<?= h(url('diagnostics', $rowTrendParams)) ?>">Trend →</a>
                                            <?php endif; ?>
                                        </td>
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
                        <?php lab_mobile_cards($report['results'], $reportFindings, $openConsultByFinding, (int)$report['id'], $clinic); ?>
                    <?php else: ?>
                        <?php result_table($report['results']); ?>
                    <?php endif; ?>
                <?php endif; ?>
                <p class="card-foot"><?= h($report['laboratory'] ?: 'Facility name not recorded') ?>
                    <?php if ($report['reviewer']): ?> <span>Reviewed by <?= h($report['reviewer']) ?></span><?php endif; ?>
                </p>
            <?php else: ?>
                <?php if (!$attachment && !empty($report['results'])): ?>
                    <?php if ((int)$report['submitted_by'] !== (int)$user['id']): ?>
                        <p class="emp-ocr-notice" role="note">These readings are pending verification by a nurse or doctor.</p>
                    <?php endif; ?>
                    <?php result_table($report['results']); ?>
                    <?php if ($canEditLab): ?>
                        <div class="panel"><a class="button secondary" href="<?= h(url('report', ['id' => $report['id'], 'edit' => 1])) ?>">Edit readings</a></div>
                    <?php endif; ?>
                    <?php if (!empty($report['laboratory']) || !empty($report['report_date']) || !empty($report['report_no'])): ?>
                        <p class="card-foot">
                            <?= h($report['laboratory'] ?: 'Facility detected') ?>
                            <?php if (!empty($report['report_no'])): ?> · <?= h($report['report_no']) ?><?php endif; ?>
                            <?php if (!empty($report['report_date'])): ?> · <?= h(date_label($report['report_date'])) ?><?php endif; ?>
                        </p>
                    <?php endif; ?>
                <?php elseif (empty($report['interpretation'])): ?>
                    <p class="empty">The clinic is reviewing this upload. Approved results will appear here.</p>
                <?php else: ?>
                    <div class="emp-ocr-notice" role="note">
                        <?php ui_icon('calendar', 'emp-ocr-notice-ic'); ?>
                        <span>Findings read from your scan below — awaiting nurse or doctor verification.</span>
                    </div>
                    <?php if (!empty($report['laboratory']) || !empty($report['report_date']) || !empty($report['report_no'])): ?>
                        <p class="card-foot">
                            <?= h($report['laboratory'] ?: 'Facility detected') ?>
                            <?php if (!empty($report['report_no'])): ?> · <?= h($report['report_no']) ?><?php endif; ?>
                            <?php if (!empty($report['report_date'])): ?> · <?= h(date_label($report['report_date'])) ?><?php endif; ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (!$approved && $report['review_message']): ?>
                <div class="panel guidance"><strong>Message from the clinic</strong><p><?= nl2br(h($report['review_message'])) ?></p></div>
            <?php endif; ?>
            <?php if ($clinic || ($approved && !empty($report['interpretation']))): ?>
                <?php $isSignedInterp = !empty($report['interpreter_name']) || $approved; ?>
                <div class="panel report-interp-panel">
                    <div class="diag-interp-box-head">
                        <strong><?= $isSignedInterp ? 'Clinical Interpretation' : 'Extracted Findings & Impression (OCR draft)' ?></strong>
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
                    <?php if ($clinic && $report['review_status'] !== 'returned'): ?>
                        <form method="post" class="diag-interp-form" data-once-form data-interp-group>
                            <?= form_action('save_interpretation', ['report_id' => $report['id'], 'return_page' => 'report']) ?>
                            <label>
                                <span><?= !empty($report['interpretation']) ? 'Update interpretation' : 'Add interpretation' ?></span>
                                <?php if ($isEcg || $isXray): ?>
                                    <div class="interp-chip-bar" role="group" aria-label="Standard clinical impression quick picks">
                                        <span class="interp-chip-label">Quick insert:</span>
                                        <?php foreach ($isEcg ? ECG_QUICK_IMPRESSIONS : XRAY_ENHANCED_IMPRESSIONS as $preset): ?>
                                            <button type="button" class="interp-chip" data-interp-chip="<?= h($preset) ?>"><?= h($preset) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <textarea name="interpretation" data-interp-textarea rows="3" maxlength="3000" placeholder="Enter physician or nurse interpretation / impression"><?= h($report['interpretation'] ?? '') ?></textarea>
                            </label>
                            <div class="actions">
                                <button type="submit" class="button primary"><?= !empty($report['interpretation']) ? 'Update interpretation' : 'Save interpretation' ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <aside class="card panel<?= $useCompactMob ? ' report-paper-card' : '' ?>">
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
                    <a class="button secondary"
                       href="<?= h(url('source', ['id' => $report['id'], 'inline' => '1'])) ?>"
                       <?= scan_viewer_attrs((int)$report['id'], (string)($report['source_mime'] ?? 'image/jpeg'), $pageHeadingTitle, implode(' · ', $subBits)) ?>>View original</a>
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
