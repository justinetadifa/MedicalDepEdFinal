<?php
/**
 * Clinic Follow-Up & Preventive Recall Queue (?page=followups).
 *
 * Strictly clinic-only (Doctor & Nurse shared workspace). Aggregates:
 * - Overdue & upcoming scheduled follow-ups from clinic visits and consultations
 * - Preventive recalls for latest elevated BP (>= 140/90 mmHg) and flagged approved labs
 * Recording a new clinic visit automatically clears completed/superseded items.
 */
$fuData = $clinicFollowups ?? ['items' => [], 'counts' => ['all' => 0, 'overdue' => 0, 'due_soon' => 0, 'recall' => 0, 'upcoming' => 0], 'today' => date('Y-m-d')];
$fuItems = $fuData['items'];
$fuCounts = $fuData['counts'];
$fuBucket = $fuBucket ?? 'all';
$fuDivision = $fuDivision ?? '';

$exportParams = array_filter([
    'bucket' => $fuBucket !== 'all' ? $fuBucket : '',
    'division' => $fuDivision,
    'q' => $search,
]);
?>
<div class="page-heading fu-heading">
    <div>
        <span class="diag-kicker"><?php ui_icon('clock', 'diag-kicker-icon'); ?><span>Preventive Care · Clinic Team</span></span>
        <h1>Follow-ups &amp; recall queue</h1>
        <p>Track overdue and upcoming clinic follow-ups alongside recent elevated BP and flagged lab recalls. Recording a new visit automatically clears due items.</p>
    </div>
    <div class="actions fu-head-actions exp-btn-group">
        <a class="button secondary" href="<?= h(url('export_followups', $exportParams + ['format' => 'xlsx'])) ?>"><?php ui_icon('download'); ?><span>Excel (.xlsx)</span></a>
        <a class="button secondary" href="<?= h(url('print_followups', $exportParams)) ?>"><?php ui_icon('print'); ?><span>Print / Save PDF</span></a>
        <a class="button primary" href="<?= h(url('visit_new')) ?>">Record visit</a>
    </div>
</div>

<!-- 4-Card Follow-Up KPI Strip -->
<div class="consult-kpi-strip ict-kpi-strip" role="region" aria-label="Follow-up queue summary">
    <a class="consult-kpi is-obsidian<?= $fuBucket === 'overdue' ? ' is-selected' : '' ?>" href="<?= h(url('followups', array_filter(['bucket' => 'overdue', 'division' => $fuDivision, 'q' => $search]))) ?>">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-urgent"></i>Overdue</span>
        <strong class="numeric"><?= (int)$fuCounts['overdue'] ?></strong>
        <small>Past scheduled follow-up date</small>
    </a>
    <a class="consult-kpi is-gold-card<?= $fuBucket === 'due_soon' ? ' is-selected' : '' ?>" href="<?= h(url('followups', array_filter(['bucket' => 'due_soon', 'division' => $fuDivision, 'q' => $search]))) ?>">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-wait"></i>Due Within 7 Days</span>
        <strong class="numeric"><?= (int)$fuCounts['due_soon'] ?></strong>
        <small>Scheduled today through next week</small>
    </a>
    <a class="consult-kpi<?= $fuBucket === 'recall' ? ' is-selected' : '' ?>" href="<?= h(url('followups', array_filter(['bucket' => 'recall', 'division' => $fuDivision, 'q' => $search]))) ?>">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>Preventive Recall</span>
        <strong class="numeric"><?= (int)$fuCounts['recall'] ?></strong>
        <small>Recent BP ≥140/90 or flagged labs</small>
    </a>
    <a class="consult-kpi<?= $fuBucket === 'upcoming' ? ' is-selected' : '' ?>" href="<?= h(url('followups', array_filter(['bucket' => 'upcoming', 'division' => $fuDivision, 'q' => $search]))) ?>">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>Upcoming</span>
        <strong class="numeric"><?= (int)$fuCounts['upcoming'] ?></strong>
        <small>Scheduled beyond 7 days</small>
    </a>
</div>

<section class="card panel fu-queue-card" aria-label="Follow-up and recall list">
    <div class="fu-toolbar">
        <nav class="consult-filter-pills" aria-label="Filter follow-ups by priority">
            <?php foreach ([
                'all' => ['All', (int)$fuCounts['all']],
                'overdue' => ['Overdue', (int)$fuCounts['overdue']],
                'due_soon' => ['Due 7d', (int)$fuCounts['due_soon']],
                'recall' => ['Recall', (int)$fuCounts['recall']],
                'upcoming' => ['Upcoming', (int)$fuCounts['upcoming']],
            ] as $bKey => [$bLbl, $bNum]): ?>
                <a class="consult-fpill<?= $fuBucket === $bKey ? ' is-active' : '' ?>"
                   href="<?= h(url('followups', array_filter(['bucket' => $bKey === 'all' ? '' : $bKey, 'division' => $fuDivision, 'q' => $search]))) ?>">
                    <span><?= h($bLbl) ?></span>
                    <strong class="numeric"><?= $bNum ?></strong>
                </a>
            <?php endforeach; ?>
        </nav>

        <form method="get" class="fu-search-form">
            <input type="hidden" name="page" value="followups">
            <?php if ($fuBucket !== 'all'): ?><input type="hidden" name="bucket" value="<?= h($fuBucket) ?>"><?php endif; ?>
            <select name="division" aria-label="Filter by DepEd division">
                <option value="">All divisions</option>
                <?php foreach (DEPED_DIVISIONS as $dKey => $dMeta): ?>
                    <option value="<?= h($dKey) ?>" <?= $fuDivision === $dKey ? 'selected' : '' ?>><?= h($dMeta['short']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="q" maxlength="100" value="<?= h($search) ?>" placeholder="Search employee, ID, or finding">
            <button type="submit" class="button secondary">Apply</button>
            <?php if ($fuDivision !== '' || $search !== ''): ?>
                <a class="button quiet" href="<?= h(url('followups', $fuBucket !== 'all' ? ['bucket' => $fuBucket] : [])) ?>">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (!$fuItems): ?>
        <div class="audit-empty-strip">
            <span class="audit-empty-ic" aria-hidden="true"><?php ui_icon('check'); ?></span>
            <div>
                <strong>All caught up</strong>
                <small>No pending follow-ups or preventive recalls match the current filter.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Follow-up and recall queue">
            <table>
                <thead>
                    <tr>
                        <th>Status / Due</th>
                        <th>Employee &amp; Office</th>
                        <th>Reason / Finding</th>
                        <th>Source</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fuItems as $item): ?>
                        <tr>
                            <td class="numeric">
                                <span class="fu-badge is-<?= h($item['tone']) ?>"><?= h($item['status_label']) ?></span>
                                <small><?= h(display_date((string)$item['due_date'])) ?></small>
                            </td>
                            <td>
                                <strong><?= h($item['full_name']) ?></strong>
                                <small class="numeric"><?= h($item['employee_no']) ?> · <?= h($item['office']) ?></small>
                                <?php if ($item['contact_no'] !== ''): ?>
                                    <small class="numeric">Contact: <?= h($item['contact_no']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= h($item['summary']) ?></strong>
                                <small><?= h($item['detail']) ?></small>
                            </td>
                            <td>
                                <span class="fu-src-chip"><?= h($item['source_label']) ?></span>
                            </td>
                            <td>
                                <div class="fu-row-actions">
                                    <a class="button primary fu-act-btn" href="<?= h($item['record_visit_url']) ?>">Record visit</a>
                                    <a class="table-link" href="<?= h($item['source_url']) ?>"><?= h($item['source_cta']) ?></a>
                                    <?php if ($item['source_url'] !== $item['chart_url']): ?>
                                        <a class="table-link" href="<?= h($item['chart_url']) ?>">Chart</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
