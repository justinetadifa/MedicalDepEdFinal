<?php
/**
 * Clinic Employee Chart (?page=chart) covering Laboratory Results (filtered by test name and date range)
 * and Treatment Record (clinic visits plus confirmed Daily BP Round vital readings).
 */
require __DIR__ . '/chart-heading.php'; ?>
<?php if ($section === 'laboratory'): ?>
    <?php
    $chartHasDates = $resultFrom !== '' || $resultTo !== '';
    $chartHasFilters = $search !== '' || $chartHasDates;
    ?>
    <section class="card panel chart-filter-card">
        <form method="get" class="chart-filter-form">
            <input type="hidden" name="page" value="chart">
            <input type="hidden" name="id" value="<?= h($employee['id']) ?>">
            <input type="hidden" name="year" value="<?= h($year) ?>">
            <div class="chart-filter-main">
                <div class="search-input chart-search-grow">
                    <?php ui_icon('search'); ?>
                    <input class="search-field" type="search" name="q" value="<?= h($search) ?>"
                           aria-label="Search test name" placeholder="Search test name (e.g. Glucose, Cholesterol, CBC)">
                </div>
                <div class="chart-filter-btns">
                    <button type="submit" class="button primary">Filter</button>
                    <?php if ($chartHasFilters): ?>
                        <a class="button secondary" href="<?= h(url('chart', ['id' => $employee['id'], 'year' => $year])) ?>">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
            <details class="diag-extra-drawer chart-date-drawer"<?= $chartHasDates ? ' open' : '' ?>>
                <summary class="diag-extra-summary">
                    <?php ui_icon('calendar', 'diag-extra-ic'); ?>
                    <span>Filter by date range</span>
                    <?php if ($chartHasDates): ?>
                        <em class="diag-extra-active">Active</em>
                    <?php endif; ?>
                </summary>
                <div class="diag-extra-grid">
                    <label>From result date<input type="date" name="from" value="<?= h($resultFrom) ?>"></label>
                    <label>Through result date<input type="date" name="to" value="<?= h($resultTo) ?>"></label>
                </div>
            </details>
        </form>
    </section>
    <?php if (!empty($chartBioTrends['series'])): ?>
        <section class="card panel section-top chart-trends-card">
            <div class="chart-panel-head">
                <div>
                    <h2>Longitudinal Biomarker Trends</h2>
                    <small><?= count($chartBioTrends['series']) ?> multi-date approved <?= count($chartBioTrends['series']) === 1 ? 'trend' : 'trends' ?> · tap any point to inspect report details</small>
                </div>
                <a class="text-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'trends', 'employee' => $employee['id']])) ?>">Full trend studio →</a>
            </div>
            <?php swiss_lab_trend_suite($chartBioTrends, [], true, [
                'compact' => true,
                'employee_name' => (string)$employee['full_name'],
                'upload_href' => url('intake', ['type' => 'laboratory', 'employee' => $employee['id']]),
            ]); ?>
        </section>
    <?php endif; ?>
    <?php if (!$readings): ?><p class="empty">No reviewed results match these filters.</p><?php endif; ?>
    <?php foreach (LAB_PANELS as $panel): if (empty($readings[$panel])) continue; ?>
        <section class="card panel section-top chart-panel-card">
            <div class="chart-panel-head">
                <h2><?= h($panel) ?></h2>
                <span class="chart-panel-count numeric"><?= count($readings[$panel]) ?> <?= count($readings[$panel]) === 1 ? 'test' : 'tests' ?></span>
            </div>
            <div class="chart-test-stack">
            <?php foreach ($readings[$panel] as $history): ?>
                <div class="chart-test-block">
                    <h3 class="chart-test-title"><?= h(reset($history)[0]['test_name']) ?></h3>
                    <div class="table-scroll"><table><thead><tr><th>Date</th><th>Result and unit</th><th>Reference</th><th>Comparison / Remarks</th><th>Source report</th></tr></thead><tbody>
                        <?php foreach ($history as $representations): $source = $representations[0]; ?>
                            <?php foreach ($representations as $index => $reading):
                                $chartEval = evaluate_lab_result_row($reading, ['id' => $source['id'], 'employee_id' => $employee['id'], 'report_date' => $source['report_date'], 'review_status' => 'reviewed', 'document_type' => 'laboratory'], $employee);
                            ?>
                                <tr>
                                    <?php if (!$index): ?><td class="date" rowspan="<?= count($representations) ?>"><?= h(date_label($source['report_date'])) ?></td><?php endif; ?>
                                    <td class="numeric"><strong><?= h($reading['result_value'] === '' ? 'Blank on review' : trim($reading['result_value'] . ' ' . $reading['unit'])) ?></strong></td>
                                    <td><?= $reading['reference_range'] !== '' ? h($reading['reference_range']) : '<span class="muted-dash">—</span>' ?></td>
                                    <td>
                                        <?php if ($chartEval): finding_badge($chartEval); endif; ?>
                                        <?php if ($reading['remark'] !== ''): ?><small><?= h($reading['remark']) ?></small><?php endif; ?>
                                        <?php if (!$chartEval && $reading['remark'] === ''): ?><span class="muted-dash">—</span><?php endif; ?>
                                    </td>
                                    <?php if (!$index): ?><td rowspan="<?= count($representations) ?>">
                                        <div class="chart-source-acts">
                                            <a class="table-link" href="<?= h(url('report', ['id' => $source['id']])) ?>"><?= h($source['report_no'] ?: 'Report #' . $source['id']) ?></a>
                                            <?php if ($source['storage_key']): ?><a class="chart-orig-link" href="<?= h(url('source', ['id' => $source['id'], 'inline' => 1])) ?>" target="_blank" rel="noopener">Original ↗</a><?php endif; ?>
                                        </div>
                                    </td><?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody></table></div>
                </div>
            <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if ($pendingReports): ?>
        <section class="card section-top"><div class="panel-title"><h2>Pending reports</h2></div><?php reports_table($pendingReports, true); ?></section>
    <?php endif; ?>
    <?php if ($attachments): ?>
        <section class="card section-top"><div class="panel-title"><h2>Reviewed attachments</h2></div><?php reports_table($attachments, true); ?></section>
    <?php endif; ?>
<?php else: ?>
    <section class="card">
        <div class="panel-title"><h2>Clinic visits</h2><?php button('visit_new', 'Record visit', ['employee' => $employee['id']], true); ?></div>
        <?php if (!$visits): ?><p class="empty">No clinic visits recorded.</p><?php else: ?>
            <div class="table-scroll"><table><thead><tr><th>Date</th><th>Reason</th><th>Treatment</th><th>Disposition</th><th>Follow-up</th><th></th></tr></thead><tbody>
                <?php foreach ($visits as $visit): ?>
                    <tr><td><?= h(date_label($visit['visit_date'])) ?></td><td><?= h($visit['reason']) ?></td>
                        <td><?= nl2br(h($visit['treatment'])) ?></td><td><?= h($visit['disposition']) ?></td>
                        <td><?= h(date_label($visit['followup_date'])) ?></td>
                        <td><a class="table-link" href="<?= h(url('visit', ['id' => $visit['id']])) ?>">Open visit</a></td></tr>
                <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>

    <section class="card section-top">
        <div class="panel-title"><h2>Daily BP Round readings</h2><?php button('bp_rounds', 'Scan BP sheet', [], false); ?></div>
        <?php if (empty($chartVitals)): ?><p class="empty">No confirmed Daily BP Round readings recorded for this employee.</p><?php else: ?>
            <div class="table-scroll"><table><thead><tr><th>Date &amp; time</th><th>Blood pressure</th><th>Pulse</th><th>Recorded by</th><th>Source</th></tr></thead><tbody>
                <?php foreach ($chartVitals as $vr): ?>
                    <tr>
                        <td class="numeric"><?= h(date_label($vr['measured_date'])) ?><?= !empty($vr['measured_time']) ? ' · ' . h($vr['measured_time']) : '' ?></td>
                        <td class="numeric"><strong><?= (int)$vr['systolic'] ?>/<?= (int)$vr['diastolic'] ?> mmHg</strong><?= !empty($vr['is_repeat']) ? ' <small>(repeat)</small>' : '' ?></td>
                        <td class="numeric"><?= $vr['pulse'] !== null ? (int)$vr['pulse'] . ' bpm' : '—' ?></td>
                        <td><?= h($vr['recorded_by_name']) ?></td>
                        <td>
                            <?php if (!empty($vr['source_round_id'])): ?>
                                <a class="table-link" href="<?= h(url('bp_round', ['id' => (int)$vr['source_round_id']])) ?>">BP Round #<?= (int)$vr['source_round_id'] ?></a>
                            <?php else: ?>
                                Daily BP Round
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
