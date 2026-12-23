<?php
/**
 * Annual Physical Examination (APE) screens:
 * - 'ape':     Clinic roster tracking profile submission, approved lab counts, and clinician sign-off by year.
 * - 'profile': Employee or clinic APE health profile form and separate clinician assessment panel.
 */
?>
<?php if ($page === 'ape'):
    $curGap = $apeGap ?? 'all';
    $curDiv = $apeDiv ?? '';
    $curCat = $apeEmpCat ?? 'all';
    $gCounts = $apeGapCounts ?? ['all' => count($apeRoster), 'not_submitted' => 0, 'missing_profile' => 0, 'missing_labs' => 0, 'awaiting_assessment' => 0, 'assessed' => 0];
    $copyData = $apeCopyPayload ?? ['count' => 0, 'grouped' => '', 'numbered' => '', 'tsv' => ''];
    $apeQueryBase = array_filter([
        'year' => $year,
        'gap' => $curGap === 'all' ? '' : $curGap,
        'division' => $curDiv,
        'emp_cat' => $curCat === 'all' ? '' : $curCat,
        'q' => $search,
    ]);
    $copyJson = json_encode($copyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
?>
    <div class="page-heading">
        <div>
            <h1>Annual physical exams</h1>
            <p>Track active personnel health profiles, lab submissions, and clinician assessments for <?= $year ?>. Retired/archived staff are automatically excluded.</p>
        </div>
        <div class="actions exp-btn-group">
            <button type="button" class="button primary" data-copy-list-open>
                <?php ui_icon('notes'); ?><span>Copy Non-Submitters (<?= (int)$copyData['count'] ?>)</span>
            </button>
            <a class="button secondary" href="<?= h(url('export_ape', $apeQueryBase + ['format' => 'xlsx'])) ?>">
                <?php ui_icon('download'); ?><span>Excel (.xlsx)</span>
            </a>
            <a class="button secondary" href="<?= h(url('print_ape_roster', $apeQueryBase)) ?>">
                <?php ui_icon('print'); ?><span>Print / Save PDF</span>
            </a>
        </div>
    </div>

    <!-- Submission Gap Quick Filter Strip -->
    <nav class="consult-filter-pills ape-gap-pills" aria-label="Filter APE roster by submission status">
        <?php foreach ([
            'all' => ['All Active', (int)$gCounts['all'], ''],
            'not_submitted' => ['Not Yet Submitted', (int)$gCounts['not_submitted'], 'is-warn'],
            'missing_profile' => ['No APE Profile', (int)$gCounts['missing_profile'], ''],
            'missing_labs' => ['No Lab Report', (int)$gCounts['missing_labs'], ''],
            'awaiting_assessment' => ['Awaiting Assessment', (int)$gCounts['awaiting_assessment'], ''],
            'assessed' => ['Assessed', (int)$gCounts['assessed'], ''],
        ] as $gKey => [$gLbl, $gNum, $gTone]): ?>
            <a class="consult-fpill <?= h($gTone) ?><?= $curGap === $gKey ? ' is-active' : '' ?>"
               href="<?= h(url('ape', array_filter(['year' => $year, 'gap' => $gKey === 'all' ? '' : $gKey, 'division' => $curDiv, 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'q' => $search]))) ?>">
                <span><?= h($gLbl) ?></span>
                <strong class="numeric"><?= $gNum ?></strong>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="card">
        <form method="get" class="directory-search search-bar ape-filter-bar">
            <input type="hidden" name="page" value="ape">
            <?php if ($curGap !== 'all'): ?><input type="hidden" name="gap" value="<?= h($curGap) ?>"><?php endif; ?>
            <label>APE year<input type="number" class="year-input" name="year" min="1900" max="2099" value="<?= $year ?>" required></label>
            <label>Division / office
                <select name="division">
                    <option value="">All divisions</option>
                    <?php foreach ($apeDivisions ?? [] as $dKey => $dLbl): ?>
                        <option value="<?= h($dKey) ?>" <?= $curDiv === $dKey ? 'selected' : '' ?>><?= h($dLbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Classification
                <select name="emp_cat">
                    <option value="all" <?= $curCat === 'all' ? 'selected' : '' ?>>All active</option>
                    <option value="permanent" <?= $curCat === 'permanent' ? 'selected' : '' ?>>Permanent</option>
                    <option value="non_plantilla" <?= $curCat === 'non_plantilla' ? 'selected' : '' ?>>Non-Plantilla</option>
                    <option value="cos" <?= $curCat === 'cos' ? 'selected' : '' ?>>COS</option>
                    <option value="jo" <?= $curCat === 'jo' ? 'selected' : '' ?>>JO</option>
                </select>
            </label>
            <label class="search-field">Find employee or office<input name="q" maxlength="100" value="<?= h($search) ?>" placeholder="Name, employee ID, or office"></label>
            <button class="button secondary align-end">Apply</button>
        </form>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Annual physical exam roster"><table><thead><tr><th>Employee</th><th>Office</th><th>Health profile</th><th>Lab results</th><th>Assessment</th><th></th></tr></thead><tbody>
        <?php foreach ($apeRoster as $item): ?>
            <tr><td><strong><?= h($item['full_name']) ?></strong><small class="numeric"><?= h($item['employee_no']) ?> · <?= h($item['emp_parsed']['badge'] ?? '') ?></small></td>
                <td><?= h($item['office']) ?></td>
                <td><?php checkpoint($item['profile_received_at'] !== null, 'Received', 'Awaiting profile'); ?></td>
                <td><?php checkpoint((int)$item['labs_received'] > 0, (int)$item['labs_received'] . ' received', 'Awaiting labs'); ?>
                    <?php if ($item['labs_received']): ?><small><?= (int)$item['labs_approved'] ?> approved</small><?php endif; ?></td>
                <td><?php checkpoint($item['assessed_at'] !== null, 'Assessed', 'Awaiting assessment'); ?></td>
                <td><a class="table-link" href="<?= h(url('profile', ['id' => $item['id'], 'year' => $year])) ?>">Open</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$apeRoster): ?><tr><td class="empty" colspan="6">No active employees match this filter.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>

    <!-- One-Click Copy & Paste Non-Submitters Modal (Chat, Memo & Excel TSV Ready) -->
    <div class="portal-modal-backdrop" data-copy-list-modal data-copy-payload="<?= h($copyJson) ?>" role="dialog" aria-modal="true" aria-labelledby="copy-list-title" hidden>
        <div class="portal-modal-card is-wide">
            <div class="portal-modal-head">
                <div>
                    <span class="diag-kicker"><?php ui_icon('notes', 'diag-kicker-icon'); ?><span><?= $year ?> APE Follow-Up List · Active Personnel Only</span></span>
                    <h2 id="copy-list-title">Copy &amp; paste non-submitters (<?= (int)$copyData['count'] ?>)</h2>
                </div>
                <button type="button" class="qj-esc-btn" data-copy-list-close aria-label="Close">Esc</button>
            </div>
            <div class="copy-fmt-tabs" role="tablist" aria-label="Choose copy format">
                <button type="button" class="copy-fmt-tab is-active" role="tab" aria-selected="true" data-copy-fmt="grouped">Grouped by Office (Chat / Viber)</button>
                <button type="button" class="copy-fmt-tab" role="tab" aria-selected="false" data-copy-fmt="numbered">Numbered List (Memo / Word)</button>
                <button type="button" class="copy-fmt-tab" role="tab" aria-selected="false" data-copy-fmt="tsv">Spreadsheet Columns (Excel / Sheets)</button>
            </div>
            <textarea class="copy-preview-area" data-copy-textarea readonly rows="12" aria-label="Formatted non-submitters list"><?= h($copyData['grouped']) ?></textarea>
            <div class="copy-feedback-toast" data-copy-toast role="status" aria-live="polite" hidden></div>
            <div class="portal-modal-actions is-split">
                <div class="exp-btn-group">
                    <a class="button secondary" href="<?= h(url('export_ape', array_filter(['format' => 'xlsx', 'year' => $year, 'gap' => $curGap === 'all' ? 'not_submitted' : $curGap, 'division' => $curDiv, 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'q' => $search]))) ?>">
                        <?php ui_icon('download'); ?><span>Excel (.xlsx)</span>
                    </a>
                    <a class="button secondary" href="<?= h(url('print_ape_roster', array_filter(['year' => $year, 'gap' => $curGap === 'all' ? 'not_submitted' : $curGap, 'division' => $curDiv, 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'q' => $search]))) ?>">
                        <?php ui_icon('print'); ?><span>Print / Save PDF</span>
                    </a>
                </div>
                <button type="button" class="button primary" data-copy-do>Copy list to clipboard</button>
            </div>
        </div>
    </div>
<?php elseif ($page === 'employees'):
    $showArch = !empty($showArchivedEmp);
    $archCnt = (int)($archivedEmpCount ?? 0);
?>
    <div class="page-heading">
        <div>
            <h1>Employees</h1>
            <p>Search the DepEd RO I roster to open employee charts, APE profiles, and clinic visit histories.</p>
        </div>
        <div class="actions exp-btn-group">
            <?php if ($archCnt > 0): ?>
                <a class="button secondary" href="<?= h(url('employees', array_filter(['q' => $search, 'archived' => $showArch ? '' : '1']))) ?>">
                    <span><?= $showArch ? 'Hide archived (' . $archCnt . ')' : 'Show archived (' . $archCnt . ')' ?></span>
                </a>
            <?php endif; ?>
            <span class="emp-ict-note" role="note">
                <?php ui_icon('shield', 'emp-ict-note-ic'); ?>
                <span>Provisioning &amp; archiving managed by <strong>ICT Unit</strong></span>
            </span>
        </div>
    </div>
    <section class="card">
        <div class="directory-search"><?php filter_field('employees', $search, $showArch ? ['archived' => '1'] : [], 'Search name, employee ID, or office'); ?></div>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Employee roster">
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Office</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $entry): ?>
                        <?php
                        $empStatus = parse_employment_status((string)($entry['employment_status'] ?? ''));
                        $isEmpActive = (int)($entry['active'] ?? 1) === 1;
                        ?>
                        <tr class="<?= $isEmpActive ? '' : 'ict-row-archived' ?>">
                            <td>
                                <strong><?= h($entry['full_name']) ?></strong>
                                <small class="numeric"><?= h($entry['employee_no']) ?></small>
                            </td>
                            <td><?= h($entry['office']) ?></td>
                            <td>
                                <span class="fu-src-chip"><?= h($empStatus['badge']) ?></span>
                                <?php if (!$isEmpActive): ?>
                                    <span class="status needs_review">Archived · <?= h(archive_reason_label((string)($entry['archive_reason'] ?? ''))) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fu-row-actions">
                                    <a class="table-link" href="<?= h(url('chart', ['id' => $entry['id']])) ?>">Open chart</a>
                                    <a class="table-link" href="<?= h(url('profile', ['id' => $entry['id']])) ?>">APE profile</a>
                                    <?php if ($isEmpActive): ?>
                                        <a class="table-link" href="<?= h(url('visit_new', ['employee' => $entry['id']])) ?>">Record visit</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$employees): ?><tr><td class="empty" colspan="4">No employees found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <?php
    if ($clinic) {
        $section = 'history';
        require __DIR__ . '/chart-heading.php';
    }
    $profCurrYear = (int)date('Y');
    $profYearTabs = [$profCurrYear, $profCurrYear - 1, $profCurrYear - 2];
    if (!in_array($year, $profYearTabs, true)) {
        $profYearTabs[2] = $year;
    }
    rsort($profYearTabs);
    $profileParams = $clinic ? ['id' => $employee['id']] : [];
    $apeMeasures = [
        'systolic' => ['Systolic BP', 'mmHg', '1', '999'],
        'diastolic' => ['Diastolic BP', 'mmHg', '1', '999'],
        'pulse' => ['Pulse', 'bpm', '1', '999'],
        'weight_kg' => ['Weight', 'kg', '0.01', '999'],
    ];
    ?>
    <div class="ape-sheet">
        <header class="ape-sheet-head">
            <div class="ape-sheet-actions">
                <?php if (!$clinic): ?>
                    <a href="<?= h(url('health', ['year' => $year])) ?>"><?php ui_icon('chevron-left'); ?> My health</a>
                <?php endif; ?>
                <a class="ape-print" aria-label="Print or save <?= $year ?> profile as PDF" href="<?= h(url('print_ape', $profileParams + ['year' => $year])) ?>">
                    <?php ui_icon('print'); ?><span><span class="ape-print-label">Print / Save </span>PDF</span>
                </a>
            </div>
            <?php if (!$clinic): ?>
                <h1>APE health profile</h1>
                <div class="ape-identity">
                    <span class="ape-photo" aria-hidden="true">
                        <?= h(mb_strtoupper(mb_substr(trim($employee['full_name']), 0, 1))) ?>
                        <?php if ($employeeAvatarUrl): ?><img src="<?= h($employeeAvatarUrl) ?>" alt=""><?php endif; ?>
                    </span>
                    <div>
                        <strong><?= h($employee['full_name']) ?></strong>
                        <span><?= h($employee['employee_no']) ?></span>
                        <small><?= h($employee['office']) ?></small>
                    </div>
                </div>
            <?php endif; ?>
            <div class="ape-cycle">
                <span>APE year</span>
                <nav class="ape-year-seg" aria-label="Switch APE year">
                    <?php foreach ($profYearTabs as $pYr): ?>
                        <a class="ape-year-pill<?= $pYr === $year ? ' is-active' : '' ?>"
                           <?= $pYr === $year ? 'aria-current="page"' : '' ?>
                           href="<?= h(url('profile', $profileParams + ['year' => $pYr])) ?>"><?= $pYr ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </header>
        <div class="ape-sheet-layout">
            <form method="post" class="ape-editor" aria-label="<?= $year ?> health profile" data-once-form>
                <?php form_action('save_profile', ['employee_id' => $employee['id'], 'ape_year' => $year]); ?>
                <section class="ape-block" aria-labelledby="ape-details">
                    <h2 id="ape-details"><?php ui_icon('account'); ?>Personal details</h2>
                    <div class="ape-fields ape-personal">
                        <label>Contact number
                            <input type="tel" name="contact_no" maxlength="40" value="<?= h($employee['contact_no']) ?>">
                        </label>
                        <?php input_field('Sex', 'sex', $employee['sex'], 'text', 30); ?>
                        <label>Date of birth
                            <input type="date" name="birth_date" min="1900-01-01" max="2099-12-31" value="<?= h($employee['birth_date'] ?? '') ?>">
                        </label>
                        <label>Assessment date
                            <input type="date" name="assessment_date" min="1900-01-01" max="2099-12-31" value="<?= h($profile['assessment_date'] ?? '') ?>">
                        </label>
                    </div>
                </section>
                <section class="ape-block" aria-labelledby="ape-measurements">
                    <h2 id="ape-measurements"><?php ui_icon('health'); ?>Measurements</h2>
                    <div class="ape-fields ape-measures">
                        <?php foreach ($apeMeasures as $key => [$label, $unit, $step, $max]): ?>
                            <label><?= h($label) ?>
                                <span class="ape-quantity">
                                    <input type="number" name="<?= h($key) ?>" min="0" max="<?= h($max) ?>" step="<?= h($step) ?>"
                                           inputmode="<?= $step === '1' ? 'numeric' : 'decimal' ?>"
                                           value="<?= h($profile[$key] ?? '') ?>">
                                    <span><?= h($unit) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <div class="ape-height">
                            <div class="ape-height-caption">
                                <label for="ape-meters">Height</label>
                                <output for="ape-meters ape-centimeters" aria-live="polite"></output>
                            </div>
                            <div class="ape-height-control">
                                <input id="ape-meters" type="number" name="height_m" aria-label="Height in meters"
                                       min="0" max="9.99" step="0.01" inputmode="decimal" value="<?= h($profile['height_m'] ?? '') ?>">
                                <span class="ape-meter-suffix" aria-hidden="true">m</span>
                                <input id="ape-centimeters" type="number" aria-label="Height in centimeters"
                                       min="0" max="999" step="1" inputmode="numeric" hidden disabled>
                                <div class="ape-height-units" role="group" aria-label="Height unit" hidden>
                                    <button type="button" data-unit="cm" aria-label="Centimeters" aria-pressed="false">cm</button>
                                    <button type="button" data-unit="m" aria-label="Meters" aria-pressed="true">m</button>
                                </div>
                            </div>
                        </div>
                        <?php input_field('Blood type', 'blood_type', $profile['blood_type'] ?? '', 'text', 12, false, true); ?>
                    </div>
                </section>
                <section class="ape-block" aria-labelledby="ape-history">
                    <h2 id="ape-history"><?php ui_icon('notes'); ?>Medical history</h2>
                    <p>Enter the details you can confirm. Leave anything you’re unsure of blank.</p>
                    <div class="ape-fields ape-notes">
                        <?php foreach (APE_FIELDS as $key => $label) textarea_field($label, $key, $profile); ?>
                    </div>
                </section>
                <div class="ape-save">
                    <button type="submit" class="button primary"><?php ui_icon('check'); ?>Save health profile</button>
                </div>
            </form>
            <aside class="ape-side stack">
                <section class="ape-block"><h2><?php ui_icon('calendar'); ?><?= $year ?> checklist</h2>
                    <dl class="check-list">
                        <div><dt>Health profile</dt><dd><?php checkpoint(!empty($profile['profile_received_at']), 'Received', 'Awaiting profile'); ?></dd></div>
                        <div><dt>Lab results</dt><dd><?php checkpoint((int)$labCounts['received'] > 0, (int)$labCounts['received'] . ' received', 'Awaiting labs'); ?></dd></div>
                        <div><dt>Clinician</dt><dd><?php checkpoint(!empty($profile['assessed_at']), 'Assessed', 'Awaiting assessment'); ?></dd></div>
                    </dl>
                    <?php if (!$clinic) button('intake', 'Upload report', ['employee' => $employee['id'], 'year' => $year]); ?>
                </section>
                <?php if ($clinic): ?>
                    <section class="ape-block">
                        <h2><?php ui_icon('history'); ?>Employee history</h2>
                        <ul class="record-links">
                            <?php foreach ($recentReports as $recent): ?>
                                <li><a class="text-link" href="<?= h(url('report', ['id' => $recent['id']])) ?>"><?= h($recent['report_no'] ?: 'Report #' . $recent['id']) ?></a>
                                    <small><?= h(date_label($recent['report_date'])) ?> · <?= $recent['review_status'] === 'reviewed' ? 'Approved' : ($recent['review_status'] === 'returned' ? 'Returned' : 'Pending') ?></small></li>
                            <?php endforeach; ?>
                            <?php foreach ($recentVisits as $recent): ?>
                                <li><a class="text-link" href="<?= h(url('visit', ['id' => $recent['id']])) ?>"><?= h($recent['reason']) ?></a>
                                    <small><?= h(date_label($recent['visit_date'])) ?></small></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (!$recentReports && !$recentVisits): ?><p>No reports or visits recorded yet.</p><?php endif; ?>
                        <?php button('visit_new', 'Record a visit', ['employee' => $employee['id']]); ?>
                    </section>
                    <section class="ape-block">
                        <h2><?php ui_icon('visit'); ?>Clinician assessment</h2>
                        <?php if (!empty($profile['assessed_at'])): ?><p>Last assessed <?= h(date_label($profile['assessed_at'])) ?>.</p><?php endif; ?>
                        <form method="post" class="stack" data-once-form data-guard-unsaved>
                            <?= form_action('assess_ape', ['employee_id' => $employee['id'], 'ape_year' => $year]) ?>
                            <label>Assessment notes<textarea required name="clinical_assessment" rows="5" maxlength="3000"><?= h($profile['clinical_assessment'] ?? '') ?></textarea></label>
                            <button type="submit" class="button primary">Record assessment</button>
                        </form>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
    </div>
<?php endif; ?>
