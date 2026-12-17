<?php
/**
 * Employee Consultation Request, My Consultations, Clinic Triage Queue, and Consultation Detail Screens:
 * - 'consult_new' / 'checkin': Unified Employee Consultation Request Form (general or linked to a finding/result).
 * - 'consults': Clinic urgency-sorted triage queue (nurse/doctor) OR employee "My consultations" with
 *               "Request consultation" primary action, exact empty state, status mapping, and confirmation banner.
 * - 'consult':  Split clinical detail view showing employee request, relevant health history, linked result
 *               (when applicable), private clinic Assessment & Diagnosis card (authorized staff only), and
 *               threaded conversation with separate "Send guidance to employee" action.
 */
?>
<?php if ($page === 'checkin' || $page === 'consult_new'): ?>
    <?php require __DIR__ . '/consult-request-form.php'; ?>

<?php elseif ($page === 'consults'): ?>
    <?php
    $cfCurveSvg = '<svg class="cf-tab-curve" viewBox="0 0 38 48" width="38" height="48" preserveAspectRatio="none" aria-hidden="true"><path d="M0,0 C19,0 19,48 38,48 L0,48 Z"/></svg>';
    $cfPulseSvg = '<svg class="cf-orb-pulse" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 13.5 7 9l3.2 3.2L17.5 5.5"/><path d="M13 5.5h4.5V10"/></svg>';
    $cfHourglassSvg = '<svg class="cf-pill-ic" viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 3h9M5.5 17h9M6.5 3v2.6c0 1.4 1.2 2.7 3.5 4.4-2.3 1.7-3.5 3-3.5 4.4V17M13.5 3v2.6c0 1.4-1.2 2.7-3.5 4.4 2.3 1.7 3.5 3 3.5 4.4V17"/></svg>';
    $cfPenSvg = '<svg class="cf-pen-ic" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.8 3.6a2.1 2.1 0 0 1 3 3L7.2 16.2 3.5 17l.8-3.7 9.5-9.7Z"/></svg>';
    $cfFilterSvg = '<svg viewBox="0 0 20 20" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M3.5 5.5h13M6 10h8M8.5 14.5h3"/></svg>';
    ?>
    <?php if ($clinic): ?>
        <?php
        $staffFirst = trim((string)(preg_split('/\s+/', trim((string)$user['display_name']))[0] ?? 'Clinic'));
        $roleQueueLbl = $user['role'] === 'doctor' ? 'Doctor focus' : 'Nurse queue';
        ?>
        <div class="cf-screen">
            <header class="cf-header">
                <div class="cf-title-col">
                    <h1 class="cf-greeting">Clinic <strong>Consultations</strong></h1>
                    <p class="cf-sub">Employee requests ordered by urgency and wait time.</p>
                </div>

                <!-- Staggered Capsule Filter Pills (Reference Silhouette) -->
                <div class="cf-chips-wrap" role="navigation" aria-label="Consultation queue filter">
                    <div class="cf-chips-row">
                        <a class="cf-chip<?= $consultFilter === 'active' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'active'])) ?>">
                            <span>All open (<?= (int)$consultCounts['active'] ?>)</span>
                        </a>
                        <a class="cf-chip is-accent<?= $consultFilter === 'urgent' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'urgent'])) ?>">
                            <strong>Urgent</strong>
                            <span class="numeric">(<?= (int)$consultCounts['urgent'] ?>)</span>
                            <span class="cf-chip-trend is-coral" aria-hidden="true"><?= $cfPulseSvg ?></span>
                        </a>
                    </div>
                    <div class="cf-chips-row">
                        <a class="cf-chip<?= $consultFilter === 'mine' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'mine'])) ?>">
                            <span><?= h($roleQueueLbl) ?> (<?= (int)$consultCounts['mine'] ?>)</span>
                        </a>
                        <a class="cf-chip<?= $consultFilter === 'escalated' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'escalated'])) ?>">
                            <span>Escalated (<?= (int)$consultCounts['escalated'] ?>)</span>
                        </a>
                        <a class="cf-chip<?= $consultFilter === 'waiting' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'waiting'])) ?>">
                            <span>Waiting (<?= (int)$consultCounts['waiting'] ?>)</span>
                        </a>
                        <a class="cf-chip<?= $consultFilter === 'resolved' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'resolved'])) ?>">
                            <span>Resolved (<?= (int)$consultCounts['resolved'] ?>)</span>
                        </a>
                    </div>
                </div>

                <div class="cf-toolbar">
                    <a class="cf-outline-cta" href="<?= h(url('export_consults', ['format' => 'xlsx', 'status' => $consultFilter])) ?>">
                        <?php ui_icon('download', 'cf-pen-ic'); ?>
                        <span>Excel (.xlsx)</span>
                    </a>
                    <a class="cf-outline-cta" href="<?= h(url('print_consults', ['status' => $consultFilter])) ?>">
                        <?php ui_icon('print', 'cf-pen-ic'); ?>
                        <span>PDF</span>
                    </a>
                    <a class="cf-round-btn" href="<?= h(url('clinic')) ?>" aria-label="Back to Clinic overview" title="Clinic overview">
                        <?php ui_icon('overview', 'cf-pen-ic'); ?>
                    </a>
                </div>
            </header>

            <?php if ($consultQueue): ?>
                <div class="cf-folder-grid" role="region" aria-label="Clinic consultation queue">
                    <?php foreach ($consultQueue as $item):
                        $nParts = preg_split('/\s+/', trim((string)$item['full_name'])) ?: ['E'];
                        $empInit = strtoupper(substr($nParts[0], 0, 1) . (count($nParts) > 1 ? substr((string)end($nParts), 0, 1) : ''));
                        $itemReason = consultation_reason_display($item);
                        $hasResult = ($item['source_kind'] ?? '') !== 'general' && trim((string)$item['trigger_value']) !== '';
                        $isHighAttn = $item['priority'] === 'urgent' || $item['status'] === 'escalated_doctor' || !empty($item['red_flag_triggered']);
                        $stageCls = $item['status'] === 'resolved'
                            ? 'is-stage-3'
                            : (($item['status'] === 'waiting_employee' || $item['status'] === 'escalated_doctor') ? 'is-stage-2' : 'is-stage-1');
                        $tabStatusLbl = $item['priority'] === 'urgent'
                            ? 'Urgent'
                            : match ($item['status']) {
                                'waiting_employee' => 'Waiting',
                                'escalated_doctor' => 'Escalated',
                                'resolved' => 'Resolved',
                                default => 'Open',
                            };
                        $assignedLbl = $item['assigned_role'] === 'doctor' ? 'Doctor' : 'Nurse';
                    ?>
                        <a class="cf-folder-card<?= $isHighAttn ? ' is-dark' : '' ?>" href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <div class="cf-folder-top">
                                <div class="cf-folder-tab">
                                    <span class="cf-status-pill"><?= $cfHourglassSvg ?><span><?= h($tabStatusLbl) ?></span></span>
                                    <span class="cf-prio-orb<?= $item['priority'] === 'urgent' ? ' is-urgent' : '' ?>" aria-hidden="true"><?= $cfPulseSvg ?></span>
                                </div>
                                <?= $cfCurveSvg ?>
                                <div class="cf-folder-notch">
                                    <span class="cf-notch-meta">Assigned <strong><?= h($assignedLbl) ?></strong></span>
                                    <span class="cf-notch-av" aria-hidden="true"><?= h($empInit) ?></span>
                                </div>
                            </div>
                            <div class="cf-folder-body">
                                <span class="cf-body-orb" aria-hidden="true"><?= h($empInit) ?></span>
                                <div class="cf-body-main">
                                    <div class="cf-body-head">
                                        <strong><?= h($item['full_name']) ?> · <?= h($itemReason) ?></strong>
                                        <span class="cf-more-dots" aria-hidden="true">•••</span>
                                    </div>
                                    <div class="cf-prog-track" aria-hidden="true">
                                        <span class="cf-prog-fill <?= h($stageCls) ?>"></span>
                                    </div>
                                    <div class="cf-body-foot">
                                        <span>
                                            <?php if ($hasResult): ?>
                                                <?= h($item['trigger_metric']) ?> <strong class="numeric"><?= h(trim($item['trigger_value'] . ' ' . $item['trigger_unit'])) ?></strong> ·
                                            <?php endif; ?>
                                            <?= h(date_label($item['last_activity_at'])) ?>
                                            <?php if ((int)$item['internal_note_count'] > 0): ?> · <?= (int)$item['internal_note_count'] ?> internal<?php endif; ?>
                                        </span>
                                        <?php if (!empty($item['red_flag_triggered'])): ?>
                                            <span class="cf-mini-flag">Red-flag</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="cf-folder-card cf-empty-folder">
                    <div class="cf-folder-top">
                        <div class="cf-folder-tab">
                            <span class="cf-status-pill"><?php ui_icon('check', 'cf-pill-ic'); ?><span>Clear</span></span>
                            <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                        </div>
                        <?= $cfCurveSvg ?>
                        <div class="cf-folder-notch">
                            <span class="cf-notch-meta">DepEd RO I <strong>Clinic</strong></span>
                            <span class="cf-notch-av is-ro1" aria-hidden="true">RO I</span>
                        </div>
                    </div>
                    <div class="cf-folder-body">
                        <span class="cf-body-orb" aria-hidden="true"><?php ui_icon('message', 'cf-body-svg'); ?></span>
                        <div class="cf-body-main">
                            <div class="cf-body-head">
                                <strong>Queue is clear</strong>
                                <span class="cf-more-dots" aria-hidden="true">•••</span>
                            </div>
                            <div class="cf-prog-track" aria-hidden="true"><span class="cf-prog-fill is-stage-3"></span></div>
                            <p class="cf-body-foot">No employee consultations match this filter right now.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php
        $empFirst = trim((string)(preg_split('/\s+/', trim((string)$user['display_name']))[0] ?? 'there'));
        $empFirstNice = ucfirst(strtolower($empFirst));
        $empInitial = strtoupper(substr($empFirstNice, 0, 1));
        $empAvatar = employee_avatar_url($db, (int)$ownId);
        $cntAll = count($myConsultations);
        $cntActive = 0;
        $cntReplied = 0;
        $cntClosed = 0;
        foreach ($myConsultations as $mcRow) {
            $st = consultation_employee_status($mcRow);
            if ($st['key'] === 'closed') {
                $cntClosed++;
            } else {
                $cntActive++;
                if ($st['key'] === 'replied') {
                    $cntReplied++;
                }
            }
        }
        ?>
        <div class="cf-screen" data-cf-scope>
            <header class="cf-header">
                <div class="cf-title-col">
                    <h1 class="cf-greeting">Hello, <strong><?= h($empFirstNice) ?>!</strong></h1>
                    <p class="cf-sub">Look at your clinic consultations.</p>
                </div>

                <!-- Staggered Floating Capsule Filter Chips (Reference Silhouette) -->
                <div class="cf-chips-wrap" role="tablist" aria-label="Filter consultations">
                    <div class="cf-chips-row">
                        <button type="button" class="cf-chip is-selected" role="tab" aria-selected="true" data-cf-filter="all">
                            <span>All &amp; Active (<?= $cntAll ?>)</span>
                        </button>
                        <button type="button" class="cf-chip" role="tab" aria-selected="false" data-cf-filter="replied">
                            <strong>Clinic replied</strong>
                            <?php if ($cntReplied > 0): ?><span class="numeric">(<?= $cntReplied ?>)</span><?php endif; ?>
                            <span class="cf-chip-trend is-coral" aria-hidden="true"><?= $cfPulseSvg ?></span>
                        </button>
                    </div>
                    <div class="cf-chips-row">
                        <button type="button" class="cf-chip is-team" role="tab" aria-selected="false" data-cf-filter="active">
                            <span>Care team: <strong>DepEd RO I</strong></span>
                            <span class="cf-chip-avatars" aria-hidden="true">
                                <span class="cf-mini-av">
                                    <?php if ($empAvatar): ?><img src="<?= h($empAvatar) ?>" alt=""><?php else: ?><?= h($empInitial) ?><?php endif; ?>
                                </span>
                                <span class="cf-mini-av is-clinic">RO</span>
                            </span>
                        </button>
                        <?php if ($cntClosed > 0): ?>
                            <button type="button" class="cf-chip" role="tab" aria-selected="false" data-cf-filter="closed">
                                <span>Closed (<?= $cntClosed ?>)</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cf-toolbar">
                    <a class="cf-outline-cta" href="<?= h(url('consult_new')) ?>">
                        <?= $cfPenSvg ?>
                        <span>New consultation</span>
                    </a>
                    <button type="button" class="cf-round-btn" data-cf-cycle aria-label="Cycle consultation filter" title="Cycle filter (All / Replied / Active)">
                        <?= $cfFilterSvg ?>
                    </button>
                </div>
            </header>

            <?php if (!empty($sentConsult)):
                $sentStat = consultation_employee_status($sentConsult);
            ?>
                <section class="consult-sent-banner" role="status">
                    <div class="consult-sent-copy">
                        <span class="consult-sent-icon" aria-hidden="true"><?php ui_icon('check'); ?></span>
                        <div>
                            <strong>Consultation request sent to clinic</strong>
                            <p>
                                <?= h(consultation_reason_display($sentConsult)) ?> ·
                                <span class="consult-pill <?= h($sentStat['cls']) ?>"><?= h($sentStat['label']) ?></span>
                            </p>
                        </div>
                    </div>
                    <a class="button primary" href="<?= h(url('consult', ['id' => $sentConsult['id']])) ?>">Open consultation</a>
                </section>
            <?php endif; ?>

            <?php if ($myConsultations): ?>
                <div class="cf-folder-grid" role="region" aria-label="My consultations">
                    <?php foreach ($myConsultations as $item):
                        $empStat = consultation_employee_status($item);
                        $statKey = (string)$empStat['key']; // 'awaiting' | 'replied' | 'closed'
                        $isDarkCard = $statKey === 'replied';
                        $itemReason = consultation_reason_display($item);
                        $hasLinkedRes = ($item['source_kind'] ?? '') !== 'general' && trim((string)$item['trigger_value']) !== '';
                        $actDateStr = date_label(substr((string)$item['last_activity_at'], 0, 10));
                        $tabShort = match ($statKey) {
                            'replied' => 'Replied',
                            'closed' => 'Closed',
                            default => 'Ongoing',
                        };
                        $stageCls = match ($statKey) {
                            'closed' => 'is-stage-3',
                            'replied' => 'is-stage-2',
                            default => 'is-stage-1',
                        };
                        $orbIcon = $hasLinkedRes ? 'flask' : ($statKey === 'closed' ? 'check' : 'message');
                        $careLabel = $item['assigned_role'] === 'doctor' ? 'Doctor' : 'Clinic Nurse';
                        $previewCopy = $item['last_public_preview']
                            ? mb_strimwidth((string)$item['last_public_preview'], 0, 88, '…')
                            : ($hasLinkedRes
                                ? $item['trigger_metric'] . ' · ' . trim($item['trigger_value'] . ' ' . $item['trigger_unit'])
                                : 'Awaiting DepEd RO I Clinic review');
                    ?>
                        <a class="cf-folder-card<?= $isDarkCard ? ' is-dark' : '' ?>"
                           data-cf-item
                           data-cf-state="<?= h($statKey) ?>"
                           href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <div class="cf-folder-top">
                                <div class="cf-folder-tab">
                                    <span class="cf-status-pill"><?= $cfHourglassSvg ?><span><?= h($tabShort) ?></span></span>
                                    <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                                </div>
                                <?= $cfCurveSvg ?>
                                <div class="cf-folder-notch">
                                    <span class="cf-notch-meta">With <strong><?= h($careLabel) ?></strong></span>
                                    <span class="cf-notch-av is-ro1" aria-hidden="true">RO</span>
                                    <span class="cf-notch-plus" aria-hidden="true"><?= (int)$item['message_count'] > 0 ? (int)$item['message_count'] : '+' ?></span>
                                </div>
                            </div>
                            <div class="cf-folder-body">
                                <span class="cf-body-orb" aria-hidden="true"><?php ui_icon($orbIcon, 'cf-body-svg'); ?></span>
                                <div class="cf-body-main">
                                    <div class="cf-body-head">
                                        <strong><?= h($itemReason) ?></strong>
                                        <span class="cf-more-dots" aria-hidden="true">•••</span>
                                    </div>
                                    <div class="cf-prog-track" aria-hidden="true">
                                        <span class="cf-prog-fill <?= h($stageCls) ?>"></span>
                                    </div>
                                    <div class="cf-body-foot">
                                        <span><?= h($previewCopy) ?></span>
                                        <time class="numeric"><?= h($actDateStr) ?></time>
                                    </div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p class="cf-filter-empty" data-cf-empty hidden>No consultations match this filter yet.</p>
            <?php else: ?>
                <div class="cf-folder-grid is-single">
                    <a class="cf-folder-card cf-empty-folder" href="<?= h(url('consult_new')) ?>">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><?= $cfHourglassSvg ?><span>Ready</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Care team <strong>RO I Clinic</strong></span>
                                <span class="cf-notch-av is-ro1" aria-hidden="true">RO</span>
                                <span class="cf-notch-plus" aria-hidden="true">+</span>
                            </div>
                        </div>
                        <div class="cf-folder-body">
                            <span class="cf-body-orb" aria-hidden="true"><?php ui_icon('message', 'cf-body-svg'); ?></span>
                            <div class="cf-body-main">
                                <div class="cf-body-head">
                                    <strong>No consultations yet</strong>
                                    <span class="cf-more-dots" aria-hidden="true">•••</span>
                                </div>
                                <div class="cf-prog-track" aria-hidden="true"><span class="cf-prog-fill is-stage-0"></span></div>
                                <div class="cf-body-foot">
                                    <span>Tap to message the DepEd RO I Clinic about a symptom, lab result, or follow-up.</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: /* $page === 'consult' */ ?>
    <?php
    $isResolved = $consult['status'] === 'resolved';
    $isDoctor = $clinic && $user['role'] === 'doctor';
    $isNurse = $clinic && $user['role'] === 'nurse';
    $canTriage = $clinic && !$consultSelfOwned;
    $isGeneral = ($consult['source_kind'] ?? '') === 'general';
    $consultReasonTitle = consultation_reason_display($consult);
    $empStatusInfo = consultation_employee_status($consult);
    $hh = is_array($consult['health_history'] ?? null) ? $consult['health_history'] : null;

    $trigCompLabel = match ($consult['trigger_comparison']) {
        'above_range' => "Above this lab's range",
        'below_range' => "Below this lab's range",
        'within_range' => "Within this lab's range",
        default => 'Needs clinician review',
    };
    $trigCompCls = in_array($consult['trigger_comparison'], ['above_range', 'below_range'], true)
        ? 'is-abnormal' : ($consult['trigger_comparison'] === 'within_range' ? 'is-normal' : 'is-review');

    // Preserve assessment inputs on validation retry
    $assRetry = ($old['form'] ?? '') === 'consult_assessment' && (int)($old['id'] ?? 0) === (int)$consult['id'] ? ($old['data'] ?? []) : null;
    $assTextVal = $assRetry !== null ? (string)($assRetry['clinical_assessment'] ?? '') : (string)($consult['clinical_assessment'] ?? '');
    $assPlanVal = $assRetry !== null ? (string)($assRetry['clinical_plan'] ?? '') : (string)($consult['clinical_plan'] ?? '');
    $assRxVal = $assRetry !== null ? (string)($assRetry['clinical_prescription'] ?? '') : (string)($consult['clinical_prescription'] ?? '');
    $assFollowVal = $assRetry !== null ? (string)($assRetry['followup_date'] ?? '') : (string)($consult['followup_date'] ?? '');
    $assDiagStatus = $assRetry !== null ? (string)($assRetry['diagnosis_status'] ?? 'pending') : (string)($consult['diagnosis_status'] ?? 'pending');
    $assDiagCode = $assRetry !== null ? (string)($assRetry['diagnosis_code'] ?? '') : (string)($consult['diagnosis_code'] ?? '');
    $assDiagText = $assRetry !== null ? (string)($assRetry['diagnosis_text'] ?? '') : (string)($consult['diagnosis_text'] ?? '');

    $cfCurveSvg = '<svg class="cf-tab-curve" viewBox="0 0 38 48" width="38" height="48" preserveAspectRatio="none" aria-hidden="true"><path d="M0,0 C19,0 19,48 38,48 L0,48 Z"/></svg>';
    $cfBackSvg = '<svg class="cf-pen-ic" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 5 7.5 10l5 5"/></svg>';
    $cfSendSvg = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15V5M5.5 9.5 10 5l4.5 4.5"/></svg>';
    $cfMsgSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h9A1.5 1.5 0 0 1 16 5.5v6A1.5 1.5 0 0 1 14.5 13H9l-3.5 3v-3H5.5A1.5 1.5 0 0 1 4 11.5v-6Z"/></svg>';
    $cfDocSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4.5" y="3.5" width="11" height="13" rx="2"/><path d="M7.5 7.5h5M7.5 11h5M7.5 14h3"/></svg>';
    $cfPulseSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 13.5 7 9l3.2 3.2L17.5 5.5"/><path d="M13 5.5h4.5V10"/></svg>';

    $cParts = preg_split('/\s+/', trim((string)$consult['full_name'])) ?: ['E'];
    $cInitials = strtoupper(substr($cParts[0], 0, 1) . (count($cParts) > 1 ? substr((string)end($cParts), 0, 1) : ''));
    $isDarkHero = ($clinic && ($consult['priority'] === 'urgent' || $consult['status'] === 'escalated_doctor' || !empty($consult['red_flag_triggered'])))
        || (!$clinic && ($empStatusInfo['key'] ?? '') === 'replied');
    ?>
    <div class="cf-screen cf-detail-screen">
        <header class="cf-header cf-req-header">
            <div class="cf-title-col">
                <a class="cf-back-pill" href="<?= h(url('consults')) ?>">
                    <?= $cfBackSvg ?>
                    <span><?= $clinic ? 'Clinic consultations' : 'Consultations' ?></span>
                </a>
                <h1 class="cf-greeting">Consultation <strong>#<?= (int)$consult['id'] ?></strong></h1>
                <p class="cf-sub">
                    <?= h($isGeneral ? $consultReasonTitle : $consult['trigger_metric']) ?> ·
                    <?= h($consult['full_name']) ?> · <?= h($consult['office']) ?>
                </p>
            </div>

            <div class="cf-chips-wrap">
                <div class="cf-chips-row">
                    <?php if ($clinic): ?>
                        <span class="cf-chip is-static<?= $consult['priority'] === 'urgent' ? ' is-selected' : '' ?>">
                            <strong><?= h(CONSULT_PRIORITY_LABELS[$consult['priority']] ?? $consult['priority']) ?></strong>
                        </span>
                        <span class="cf-chip is-static">
                            <span><?= h(CONSULT_STATUS_LABELS[$consult['status']] ?? $consult['status']) ?></span>
                        </span>
                    <?php else: ?>
                        <span class="cf-chip is-static<?= ($empStatusInfo['key'] ?? '') === 'replied' ? ' is-selected' : '' ?>">
                            <strong><?= h($empStatusInfo['label']) ?></strong>
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($clinic): ?>
                    <div class="cf-chips-row">
                        <a class="cf-outline-cta is-sm" href="<?= h(url('chart', ['id' => $consult['employee_id']])) ?>">Employee chart</a>
                        <?php if ($isDoctor && $canTriage && empty($consult['linked_visit_id']) && !$isResolved): ?>
                            <a class="cf-primary-cta is-sm" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Prefilled SOAP visit</a>
                        <?php elseif (!empty($consult['linked_visit_id'])): ?>
                            <a class="cf-primary-cta is-sm" href="<?= h(url('visit', ['id' => $consult['linked_visit_id']])) ?>">Visit #<?= (int)$consult['linked_visit_id'] ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($consult['red_flag_triggered'] && !$isResolved): ?>
            <div class="checkin-urgent-banner cf-urgent-card" role="alert">
                <div class="checkin-urgent-head">
                    <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
                    <strong>Urgent warning sign reported</strong>
                </div>
                <p><?= h($urgentPolicy['instructions']) ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($consult['linked_visit_id'])): ?>
            <div class="cf-info-strip" role="status">
                <span class="cf-info-orb" aria-hidden="true"><?php ui_icon('check', 'cf-pen-ic'); ?></span>
                <p>
                    <strong>Official clinic visit #<?= (int)$consult['linked_visit_id'] ?> linked.</strong>
                    <?php if ($clinic): ?>
                        <a class="text-link" href="<?= h(url('visit', ['id' => $consult['linked_visit_id']])) ?>">View visit &amp; print F023/F010</a>
                    <?php endif; ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if ($consultSelfOwned): ?>
            <div class="cf-info-strip" role="status">
                <span class="cf-info-orb" aria-hidden="true"><?php ui_icon('alert', 'cf-pen-ic'); ?></span>
                <p>This consultation belongs to your own employee record. Another clinic nurse or doctor must review, assess, escalate, or record an official visit for it.</p>
            </div>
        <?php endif; ?>

        <div class="consult-detail-grid cf-detail-grid">
            <!-- LEFT COLUMN: Curved Folder-Tab Context Cards -->
            <aside class="stack consult-context-col">
                <!-- Employee Request Summary Folder Card -->
                <section class="cf-folder-card<?= $isDarkHero ? ' is-dark' : '' ?> cf-form-card">
                    <div class="cf-folder-top">
                        <div class="cf-folder-tab">
                            <span class="cf-status-pill"><span>Request</span></span>
                            <span class="cf-prio-orb" aria-hidden="true"><?= $cfDocSvg ?></span>
                        </div>
                        <?= $cfCurveSvg ?>
                        <div class="cf-folder-notch">
                            <span class="cf-notch-meta"><?= h(date_label(substr((string)$consult['created_at'], 0, 10))) ?></span>
                            <span class="cf-notch-av" aria-hidden="true"><?= h($cInitials) ?></span>
                        </div>
                    </div>
                    <div class="cf-form-body">
                        <dl class="cf-kv-list">
                            <div><dt>Reason</dt><dd><strong><?= h($consultReasonTitle) ?></strong></dd></div>
                            <?php if (!empty($consult['onset_window']) && isset(CONSULT_ONSET_OPTIONS[$consult['onset_window']])): ?>
                                <div><dt>Started</dt><dd><?= h(CONSULT_ONSET_OPTIONS[$consult['onset_window']]) ?></dd></div>
                            <?php endif; ?>
                            <?php if (!empty($consult['reported_diagnosis'])): ?>
                                <div>
                                    <dt>Prior condition <span class="emp-reported-tag">Employee-reported</span></dt>
                                    <dd><?= h($consult['reported_diagnosis']) ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if ($consult['symptoms_state'] !== 'unanswered' || !$isGeneral): ?>
                                <div>
                                    <dt>Symptoms</dt>
                                    <dd><?= h(match ($consult['symptoms_state']) {
                                        'none' => 'Denied listed symptoms (None of these)',
                                        'reported' => implode(', ', $consult['symptoms']),
                                        default => 'Unanswered',
                                    }) ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if ($consult['mood_state'] !== 'unanswered'): ?>
                                <div>
                                    <dt>Past 1–2 wks mood/stress</dt>
                                    <dd><?= h(match ($consult['mood_state']) {
                                        'none' => 'None of these',
                                        'reported' => implode(', ', $consult['moods']),
                                        default => 'Unanswered',
                                    }) ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if ($consult['sleep_hours'] !== ''): ?>
                                <div><dt>Sleep pattern</dt><dd><?= h(CHECKIN_SLEEP_OPTIONS[$consult['sleep_hours']] ?? $consult['sleep_hours']) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($consult['med_adherence'] !== ''): ?>
                                <div><dt>Maintenance meds</dt><dd><?= h(CHECKIN_MED_OPTIONS[$consult['med_adherence']] ?? $consult['med_adherence']) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($consult['followup_date']): ?>
                                <div><dt>Clinic follow-up</dt><dd><strong><?= h(display_date($consult['followup_date'])) ?></strong></dd></div>
                            <?php endif; ?>
                        </dl>
                    </div>
                </section>

                <!-- Linked Result / Immutable Triggering Observation -->
                <?php if (!$isGeneral): ?>
                    <section class="cf-folder-card cf-form-card">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>Linked result</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Snapshot</span>
                            </div>
                        </div>
                        <div class="cf-form-body stack">
                            <div class="checkin-val-row cf-metric-hero">
                                <strong class="numeric"><?= h($consult['trigger_value']) ?></strong>
                                <span><?= h($consult['trigger_unit']) ?></span>
                            </div>
                            <div class="checkin-badges">
                                <span class="finding-badge <?= h($trigCompCls) ?>"><?= h($trigCompLabel) ?></span>
                                <?php if ($consult['trigger_printed_flag'] !== ''): ?>
                                    <span class="finding-printed-flag">Lab flag: <?= h($consult['trigger_printed_flag']) ?></span>
                                <?php endif; ?>
                            </div>
                            <dl class="cf-kv-list">
                                <div><dt>Measurement</dt><dd><?= h($consult['trigger_metric']) ?></dd></div>
                                <div><dt>Recorded range</dt><dd><?= h($consult['trigger_range'] ?: 'Not printed') ?></dd></div>
                                <div><dt>Measured date</dt><dd><?= h($consult['trigger_measured_at'] ? display_date($consult['trigger_measured_at']) : 'Date missing') ?></dd></div>
                                <div><dt>Rule version</dt><dd><code><?= h($consult['trigger_rule_version'] ?: '—') ?></code></dd></div>
                            </dl>
                            <?php if ($consult['source_kind'] === 'lab_result' && !empty($consult['source_record_id'])): ?>
                                <a class="cf-outline-cta is-sm" href="<?= h(url('report', ['id' => $consult['source_record_id']])) ?>">Open report #<?= (int)$consult['source_record_id'] ?></a>
                            <?php elseif ($clinic && in_array($consult['source_kind'], ['visit_bp', 'visit_bmi'], true) && !empty($consult['source_record_id'])): ?>
                                <a class="cf-outline-cta is-sm" href="<?= h(url('visit', ['id' => $consult['source_record_id']])) ?>">Open visit #<?= (int)$consult['source_record_id'] ?></a>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Dated Prior & Newer Readings -->
                <?php if ($consultContext['newer'] || $consultContext['prior']): ?>
                    <section class="cf-folder-card cf-form-card">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>Trend</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Verified</span>
                            </div>
                        </div>
                        <div class="cf-form-body stack">
                            <?php if ($consultContext['newer']): ?>
                                <h3 class="consult-subhead">Newer readings after request</h3>
                                <ul class="consult-hist-list">
                                    <?php foreach ($consultContext['newer'] as $nw): ?>
                                        <li>
                                            <strong><?= h($nw['value']) ?></strong>
                                            <span><?= h($nw['date'] ? display_date($nw['date']) : 'Date missing') ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($consultContext['prior']): ?>
                                <h3 class="consult-subhead">Prior readings</h3>
                                <ul class="consult-hist-list">
                                    <?php foreach ($consultContext['prior'] as $pr): ?>
                                        <li>
                                            <strong><?= h($pr['value']) ?></strong>
                                            <span><?= h($pr['date'] ? display_date($pr['date']) : 'Date missing') ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Consultation-Specific Relevant Health History -->
                <?php if ($hh):
                    $fmtGroup = static function (?array $g): string {
                        if (!$g || ($g['state'] ?? 'unanswered') === 'unanswered') return 'Not reported';
                        if ($g['state'] === 'none') return 'None';
                        $parts = is_array($g['labels'] ?? null) ? $g['labels'] : [];
                        if (!empty($g['other'])) $parts[] = 'Other: ' . $g['other'];
                        return $parts ? implode(', ', $parts) : 'None';
                    };
                    $alInfo = $hh['allergies'] ?? null;
                    $alDisplay = 'Not reported';
                    if ($alInfo && ($alInfo['state'] ?? '') === 'none') {
                        $alDisplay = 'None';
                    } elseif ($alInfo && ($alInfo['state'] ?? '') === 'reported') {
                        $alParts = [];
                        if (!empty($alInfo['medicine'])) $alParts[] = 'Medicine: ' . $alInfo['medicine'];
                        if (!empty($alInfo['food'])) $alParts[] = 'Food: ' . $alInfo['food'];
                        if (!empty($alInfo['other'])) $alParts[] = 'Other: ' . $alInfo['other'];
                        $alDisplay = $alParts ? implode(' · ', $alParts) : 'Reported';
                    }
                    $medInfo = $hh['medications'] ?? [];
                    $surgInfo = $hh['past_surgery'] ?? [];
                    $hospInfo = $hh['hospitalization_12m'] ?? [];
                    $smkInfo = $hh['smoking'] ?? [];
                    $alcInfo = $hh['alcohol'] ?? [];
                    $vs = $hh['vitals_snapshot'] ?? [];
                    $scrItems = $hh['screening']['items'] ?? [];
                    $reproTxt = trim((string)($hh['screening']['reproductive_note'] ?? ''));
                ?>
                    <section class="cf-folder-card cf-form-card">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>Health history</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfDocSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Employee-reported</span>
                            </div>
                        </div>
                        <div class="cf-form-body stack">
                            <?php if (!empty($hh['source_label'])): ?>
                                <small class="creq-ape-src">Profile reference: <?= h($hh['source_label']) ?><?= !empty($hh['source_date']) ? ' (' . h(display_date($hh['source_date'])) . ')' : '' ?></small>
                            <?php endif; ?>
                            <dl class="cf-kv-list">
                                <div><dt>Current conditions</dt><dd><?= h($fmtGroup($hh['current_conditions'] ?? null)) ?></dd></div>
                                <div><dt>Family illness history</dt><dd><?= h($fmtGroup($hh['family_history'] ?? null)) ?></dd></div>
                                <div><dt>Allergies</dt><dd><?= h($alDisplay) ?></dd></div>
                                <div>
                                    <dt>Current medications</dt>
                                    <dd>
                                        <?php if (($medInfo['taking'] ?? '') === 'yes' && !empty($medInfo['items'])): ?>
                                            <?php foreach ($medInfo['items'] as $mi): ?>
                                                <span class="creq-med-line"><?= h(trim($mi['name'] . ($mi['dose_unit'] !== '' ? ' · ' . $mi['dose_unit'] : '') . ($mi['frequency'] !== '' ? ' (' . $mi['frequency'] . ')' : ''))) ?></span>
                                            <?php endforeach; ?>
                                        <?php elseif (($medInfo['taking'] ?? '') === 'no'): ?>
                                            None
                                        <?php else: ?>
                                            Not reported
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <div>
                                    <dt>Past surgery</dt>
                                    <dd><?= h(($surgInfo['answer'] ?? '') === 'yes' ? trim(($surgInfo['procedure'] ?: 'Yes') . (!empty($surgInfo['year']) ? ' (' . $surgInfo['year'] . ')' : '')) : (($surgInfo['answer'] ?? '') === 'no' ? 'No' : 'Not reported')) ?></dd>
                                </div>
                                <div>
                                    <dt>Hospitalized (12 mos)</dt>
                                    <dd><?= h(($hospInfo['answer'] ?? '') === 'yes' ? trim(($hospInfo['reason'] ?: 'Yes') . (!empty($hospInfo['date']) ? ' · ' . display_date($hospInfo['date']) : '')) : (($hospInfo['answer'] ?? '') === 'no' ? 'No' : 'Not reported')) ?></dd>
                                </div>
                                <?php if (!empty($smkInfo['status'])):
                                    $smkTxt = HH_SMOKING_OPTIONS[$smkInfo['status']] ?? $smkInfo['status'];
                                    $smkExtra = [];
                                    if (!empty($smkInfo['start_age'])) $smkExtra[] = 'started age ' . $smkInfo['start_age'];
                                    if (!empty($smkInfo['per_day'])) $smkExtra[] = $smkInfo['per_day'] . '/day';
                                    if (!empty($smkInfo['quit_age'])) $smkExtra[] = 'quit age ' . $smkInfo['quit_age'];
                                    if ($smkExtra) $smkTxt .= ' (' . implode(', ', $smkExtra) . ')';
                                ?>
                                    <div><dt>Smoking</dt><dd><?= h($smkTxt) ?></dd></div>
                                <?php endif; ?>
                                <?php if (!empty($alcInfo['status'])):
                                    $alcTxt = HH_ALCOHOL_OPTIONS[$alcInfo['status']] ?? $alcInfo['status'];
                                    if (in_array($alcInfo['status'], ['occasional', 'regular'], true)) {
                                        $bList = is_array($alcInfo['beverages'] ?? null) ? $alcInfo['beverages'] : [];
                                        if (!empty($alcInfo['other'])) $bList[] = 'Other: ' . $alcInfo['other'];
                                        $aExtra = [];
                                        if ($bList) $aExtra[] = implode(', ', $bList);
                                        if (!empty($alcInfo['frequency']) && isset(HH_ALCOHOL_FREQUENCIES[$alcInfo['frequency']])) $aExtra[] = HH_ALCOHOL_FREQUENCIES[$alcInfo['frequency']];
                                        if ($aExtra) $alcTxt .= ' — ' . implode(' · ', $aExtra);
                                    }
                                ?>
                                    <div><dt>Alcohol</dt><dd><?= h($alcTxt) ?></dd></div>
                                <?php endif; ?>
                                <?php if (!empty($vs['bp_display']) || !empty($vs['bmi']) || !empty($vs['blood_type'])):
                                    $vBits = [];
                                    if (!empty($vs['bp_display'])) $vBits[] = 'BP ' . $vs['bp_display'];
                                    if (!empty($vs['pulse'])) $vBits[] = 'Pulse ' . $vs['pulse'];
                                    if (!empty($vs['bmi'])) $vBits[] = 'BMI ' . $vs['bmi'];
                                    if (!empty($vs['blood_type'])) $vBits[] = 'Blood ' . $vs['blood_type'];
                                ?>
                                    <div><dt>Profile vitals</dt><dd><?= h(implode(' · ', $vBits)) ?></dd></div>
                                <?php endif; ?>
                            </dl>
                            <?php if ($scrItems || $reproTxt !== ''): ?>
                                <div class="creq-priv-summary">
                                    <span class="consult-internal-tag">Private screening &amp; reproductive history</span>
                                    <?php foreach ($scrItems as $si): ?>
                                        <p><strong><?= h($si['label']) ?>:</strong> Done<?= !empty($si['date']) ? ' (' . h(display_date($si['date'])) . ')' : '' ?><?= !empty($si['finding']) ? ' — ' . h($si['finding']) : '' ?></p>
                                    <?php endforeach; ?>
                                    <?php if ($reproTxt !== ''): ?>
                                        <p><strong>Reproductive note:</strong> <?= h($reproTxt) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Clinic-Only Standing APE Profile Context -->
                <?php if ($clinic && $consultApe): ?>
                    <section class="cf-folder-card cf-form-card">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>APE <?= (int)$consultApe['ape_year'] ?></span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfDocSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Standing record</span>
                            </div>
                        </div>
                        <div class="cf-form-body">
                            <dl class="cf-kv-list">
                                <div><dt>Sex / Birth date</dt><dd><?= h(($consult['sex'] ?: '—') . ' · ' . date_label($consult['birth_date'])) ?></dd></div>
                                <div><dt>Allergies</dt><dd><?= h($consultApe['allergies'] ?: 'None recorded') ?></dd></div>
                                <div><dt>Conditions</dt><dd><?= h($consultApe['conditions_reported'] ?: 'None recorded') ?></dd></div>
                                <div><dt>Medications</dt><dd><?= h($consultApe['medications'] ?: 'None recorded') ?></dd></div>
                            </dl>
                        </div>
                    </section>
                <?php endif; ?>
            </aside>

            <!-- RIGHT COLUMN: Conversational Thread + Clinic Assessment & Workflow Controls -->
            <section class="stack consult-thread-col">
                <?php
                $quickReplies = !$clinic
                    ? [
                        ['Feeling better today', 'My symptoms have improved today.'],
                        ['Request clinic visit', 'I am still experiencing this — can I visit the clinic?'],
                        ['Taking meds regularly', 'I have been taking my maintenance medication regularly.'],
                    ]
                    : [
                        ['Repeat after resting', 'Please monitor your reading and repeat it after resting.'],
                        ['In-person recheck', 'Please drop by the DepEd RO I Clinic for an in-person recheck.'],
                        ['Hydration & rest', 'Please rest, stay hydrated, and let us know if your symptoms worsen.'],
                    ];
                ?>
                <section class="cf-folder-card cf-chat-folder" data-chat-composer-scope>
                    <div class="cf-folder-top">
                        <div class="cf-folder-tab">
                            <span class="cf-status-pill"><span>Thread</span></span>
                            <span class="cf-prio-orb" aria-hidden="true"><?= $cfMsgSvg ?></span>
                        </div>
                        <?= $cfCurveSvg ?>
                        <div class="cf-folder-notch">
                            <span class="cf-notch-meta">With <strong><?= h($clinic ? $consult['full_name'] : ($consult['assigned_role'] === 'doctor' ? 'Doctor' : 'Clinic Nurse')) ?></strong></span>
                            <span class="cf-notch-av <?= $clinic ? '' : 'is-ro1' ?>" aria-hidden="true"><?= h($clinic ? $cInitials : 'RO') ?></span>
                        </div>
                    </div>

                    <div class="cf-chat-surface">
                        <header class="cf-chat-subhead">
                            <div>
                                <h2><?= h($isGeneral ? $consultReasonTitle : $consult['trigger_metric']) ?></h2>
                                <p>
                                    <?php if (!$isGeneral): ?>
                                        <?= h(trim($consult['trigger_value'] . ' ' . $consult['trigger_unit'])) ?>
                                        <?= $consult['trigger_range'] !== '' ? ' · Ref ' . h($consult['trigger_range']) : '' ?>
                                    <?php else: ?>
                                        <?= h($empStatusInfo['label']) ?> · <?= h($consult['assigned_role'] === 'doctor' ? 'Clinic Doctor' : 'Clinic Nurse') ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="cf-chat-date-pill"><?= h(date('d M Y', strtotime((string)$consult['created_at']))) ?></span>
                        </header>

                        <div class="consult-chat-stream cf-chat-stream" aria-label="Consultation conversation thread">
                            <?php if ($consult['messages']): ?>
                                <?php foreach ($consult['messages'] as $msg):
                                    $isInternal = (bool)$msg['is_internal_note'];
                                    $isPatient = $msg['sender_role'] === 'personnel';
                                    $isOutgoing = !$isInternal && (($clinic && !$isPatient) || (!$clinic && $isPatient));
                                    $roleBadge = $isPatient ? 'Employee' : ($msg['sender_role'] === 'doctor' ? 'Clinic Doctor' : 'Clinic Nurse');
                                ?>
                                    <?php if ($isInternal): ?>
                                        <article class="consult-bubble cf-bubble is-internal">
                                            <header class="consult-bubble-meta">
                                                <strong><?= h($msg['sender_name']) ?></strong>
                                                <span class="consult-internal-tag">Private clinic note</span>
                                                <time><?= h(date('d M · H:i', strtotime((string)$msg['created_at']))) ?></time>
                                            </header>
                                            <p><?= nl2br(h($msg['body'])) ?></p>
                                        </article>
                                    <?php else: ?>
                                        <div class="consult-bubble-row <?= $isOutgoing ? 'is-out' : 'is-in' ?>">
                                            <article class="consult-bubble cf-bubble <?= $isOutgoing ? 'is-out' : 'is-in' ?>">
                                                <header class="consult-bubble-meta">
                                                    <strong><?= h($msg['sender_name']) ?></strong>
                                                    <span><?= h($roleBadge) ?></span>
                                                    <time><?= h(date('H:i', strtotime((string)$msg['created_at']))) ?></time>
                                                    <?php if (!$isPatient): ?>
                                                        <button type="button" class="tts-read-btn" data-tts-read data-tts-text="<?= h((string)$msg['body']) ?>" aria-pressed="false" title="Read clinic guidance aloud">
                                                            <?php ui_icon('volume', 'tts-ic'); ?>
                                                            <span data-tts-lbl>Listen</span>
                                                        </button>
                                                    <?php endif; ?>
                                                </header>
                                                <p><?= nl2br(h($msg['body'])) ?></p>
                                            </article>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="consult-bubble-row is-in">
                                    <article class="consult-bubble cf-bubble is-in">
                                        <header class="consult-bubble-meta">
                                            <strong>DepEd RO I Clinic</strong>
                                            <span>Request received</span>
                                        </header>
                                        <p><?= $clinic ? 'Employee consultation details are ready for review. Save your private assessment below or send guidance to the employee.' : 'Your consultation request has been received by the DepEd RO I Clinic. A nurse or doctor will reply here.' ?></p>
                                    </article>
                                </div>
                            <?php endif; ?>

                            <?php if ($isDoctor && $canTriage && empty($consult['linked_visit_id']) && !$isResolved): ?>
                                <div class="cf-thread-callout">
                                    <div>
                                        <strong>Ready for official SOAP visit</strong>
                                        <small>Opens a prefilled clinic visit form linked to this thread. Nothing is saved until you verify and submit.</small>
                                    </div>
                                    <a class="cf-primary-cta is-sm" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open SOAP visit</a>
                                </div>
                            <?php elseif (!empty($consult['followup_date']) && !$isResolved): ?>
                                <div class="cf-thread-callout">
                                    <div>
                                        <strong>Scheduled clinic follow-up · <?= h(display_date($consult['followup_date'])) ?></strong>
                                        <small>Bring any updated laboratory printouts or home BP logs to the DepEd RO I Clinic.</small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Separate Public Reply / Send Guidance Composer -->
                        <?php if (!$isResolved && (!$clinic || $canTriage)): ?>
                            <div class="consult-composer-dock cf-composer-dock" id="send-guidance">
                                <?php if ($clinic): ?>
                                    <div class="consult-guidance-label">
                                        <strong>Send guidance to employee</strong>
                                        <small>Visible in the employee's conversation thread</small>
                                    </div>
                                <?php endif; ?>
                                <div class="consult-quick-chips cf-quick-chips" role="group" aria-label="Quick reply suggestions">
                                    <?php foreach ($quickReplies as [$qrLabel, $qrText]): ?>
                                        <button type="button" class="consult-qchip cf-qchip" data-quick-reply="<?= h($qrText) ?>"><?= h($qrLabel) ?></button>
                                    <?php endforeach; ?>
                                </div>

                                <form method="post" class="consult-composer-form" data-once-form>
                                    <?= form_action('consult_action', [
                                        'consultation_id' => $consult['id'],
                                        'consult_op' => $clinic ? 'clinic_reply' : 'employee_reply',
                                    ]) ?>
                                    <?php voice_dictation_toolbar('consult-reply-input', $clinic ? 'Dictate clinic guidance' : 'Dictate reply to clinic', true); ?>
                                    <div class="consult-pill-composer cf-pill-composer">
                                        <label class="sr-only" for="consult-reply-input"><?= $clinic ? 'Guidance message to employee' : 'Reply message' ?></label>
                                        <textarea id="consult-reply-input"
                                                  name="body"
                                                  rows="2"
                                                  maxlength="2000"
                                                  required
                                                  data-chat-input
                                                  placeholder="<?= $clinic ? 'Write guidance for ' . h($consult['full_name']) . '…' : 'Message the clinic nurse or doctor…' ?>"></textarea>
                                        <button type="submit" class="consult-send-circle cf-send-orb" aria-label="<?= $clinic ? 'Send guidance to employee' : 'Send message' ?>" title="<?= $clinic ? 'Send guidance to employee' : 'Send message' ?>"><?= $cfSendSvg ?></button>
                                    </div>
                                    <?php if ($clinic): ?>
                                        <div class="consult-composer-opts">
                                            <label class="consult-opt-date">
                                                <span>Follow-up</span>
                                                <input type="date" name="followup_date" value="<?= h($consult['followup_date'] ?? '') ?>">
                                            </label>
                                            <label class="consult-opt-check">
                                                <input type="checkbox" name="next_status" value="waiting_employee" checked>
                                                <span>Mark as Clinic replied (awaiting employee)</span>
                                            </label>
                                        </div>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- CLINIC-ONLY PRIVATE ASSESSMENT & DIAGNOSIS SECTION (Strictly hidden from employees & ICT) -->
                <?php if ($clinic && $canTriage): ?>
                    <section class="cf-folder-card cf-form-card consult-assess-card" aria-label="Assessment and diagnosis">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>Assessment</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfDocSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Private · Clinic only</span>
                            </div>
                        </div>
                        <div class="cf-form-body stack">
                            <p class="consult-helper">
                                Saved privately for clinic documentation — never shown to the employee automatically. Use <strong>Send guidance to employee</strong> above when ready to share advice.
                                <?php if (!empty($consult['assessed_at'])): ?>
                                    <br>Last saved <?= h(date('d M Y · H:i', strtotime((string)$consult['assessed_at']))) ?><?= !empty($consult['assessed_by_name']) ? ' by ' . h($consult['assessed_by_name']) : '' ?>.
                                <?php endif; ?>
                            </p>

                            <?php if ($isResolved): ?>
                                <dl class="cf-kv-list">
                                    <div><dt>Clinical assessment</dt><dd><?= nl2br(h((string)($consult['clinical_assessment'] ?: 'None recorded'))) ?></dd></div>
                                    <div><dt>Diagnosis</dt><dd><?= h(!empty($consult['diagnosis_text']) ? ($consult['diagnosis_text'] . ' (' . (CONSULT_DIAGNOSIS_STATUS_LABELS[$consult['diagnosis_status']] ?? $consult['diagnosis_status']) . ')') : 'Diagnosis pending') ?></dd></div>
                                    <div><dt>Clinical plan / advice</dt><dd><?= nl2br(h((string)($consult['clinical_plan'] ?: 'None recorded'))) ?></dd></div>
                                    <?php if (!empty($consult['clinical_prescription'])): ?>
                                        <div><dt>Prescribed medicines</dt><dd><?= nl2br(h($consult['clinical_prescription'])) ?></dd></div>
                                    <?php endif; ?>
                                </dl>
                            <?php else: ?>
                                <form method="post" class="stack cf-inner-form" data-once-form data-clinic-assess-form>
                                    <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'save_assessment']) ?>

                                    <div class="cf-field">
                                        <label for="consult-assess-input">Clinical assessment</label>
                                        <?php voice_dictation_toolbar('consult-assess-input', 'Dictate clinical assessment', true); ?>
                                        <textarea id="consult-assess-input" name="clinical_assessment" rows="3" maxlength="3000"
                                                  placeholder="Document clinical impression, physical/lab synthesis, and triage reasoning (private to clinic staff)."><?= h($assTextVal) ?></textarea>
                                    </div>

                                    <fieldset class="creq-hh-group cf-hh-card" data-diagnosis-scope>
                                        <legend>Clinician diagnosis <span class="opt-tag">(Optional · can save assessment while Pending)</span></legend>
                                        <div class="creq-pill-row cf-pill-group" role="radiogroup" aria-label="Diagnosis status">
                                            <?php foreach (CONSULT_DIAGNOSIS_STATUS_LABELS as $dKey => $dLabel): ?>
                                                <label class="creq-pill-opt cf-pill-choice<?= $assDiagStatus === $dKey ? ' is-selected' : '' ?>">
                                                    <input type="radio" name="diagnosis_status" value="<?= h($dKey) ?>"
                                                           <?= $assDiagStatus === $dKey ? 'checked' : '' ?>
                                                           data-diag-status-radio>
                                                    <span><?= h($dLabel) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="creq-other-wrap stack" data-diag-entry-wrap <?= $assDiagStatus === 'pending' ? 'hidden' : '' ?>>
                                            <?php if (CLINIC_APPROVED_DIAGNOSES): ?>
                                                <label>Approved diagnosis list
                                                    <select name="diagnosis_code" data-diag-select>
                                                        <option value="">Choose a diagnosis…</option>
                                                        <?php foreach (CLINIC_APPROVED_DIAGNOSES as $dcKey => $dcLbl): ?>
                                                            <option value="<?= h($dcKey) ?>" <?= $assDiagCode === $dcKey ? 'selected' : '' ?>><?= h($dcLbl) ?></option>
                                                        <?php endforeach; ?>
                                                        <option value="other" <?= $assDiagCode === 'other' ? 'selected' : '' ?>>Other (specify)</option>
                                                    </select>
                                                </label>
                                            <?php else: ?>
                                                <small class="creq-hint">No clinic-approved diagnosis catalog is configured yet — enter clinician diagnosis directly below.</small>
                                            <?php endif; ?>
                                            <label for="clinic-diagnosis-text">Clinician-entered diagnosis <span class="req-star" aria-hidden="true">*</span></label>
                                            <input id="clinic-diagnosis-text" type="text" name="diagnosis_text" maxlength="500"
                                                   value="<?= h($assDiagText) ?>"
                                                   placeholder="e.g., Essential hypertension, Stage 1; Upper respiratory tract infection"
                                                   data-clear-when-hidden>
                                        </div>
                                    </fieldset>

                                    <div class="cf-field">
                                        <label for="consult-plan-input">Plan or clinical advice</label>
                                        <?php voice_dictation_toolbar('consult-plan-input', 'Dictate clinical plan', true); ?>
                                        <textarea id="consult-plan-input" name="clinical_plan" rows="3" maxlength="3000" data-assess-plan
                                                  placeholder="Follow-up labs, home monitoring, lifestyle counseling, or referral plan."><?= h($assPlanVal) ?></textarea>
                                    </div>

                                    <label class="cf-field">Prescribed medicines <span class="opt-tag">(Optional)</span>
                                        <textarea name="clinical_prescription" rows="2" maxlength="1000"
                                                  placeholder="Medication name, strength, dosage instructions (or record officially in the linked SOAP visit)."><?= h($assRxVal) ?></textarea>
                                    </label>

                                    <div class="field-grid">
                                        <label class="cf-field">Optional follow-up date
                                            <input type="date" name="followup_date" value="<?= h($assFollowVal) ?>">
                                        </label>
                                    </div>

                                    <div class="cf-submit-bar is-inline">
                                        <button type="submit" class="cf-primary-cta is-sm">Save assessment</button>
                                        <button type="button" class="cf-outline-cta is-sm" data-copy-plan-to-reply>Copy plan to guidance box</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if (!$isResolved && $canTriage): ?>
                    <!-- Nurse Escalation with Private Internal Note -->
                    <?php if ($isNurse && in_array($consult['status'], ['open', 'waiting_employee'], true)): ?>
                        <section class="cf-folder-card cf-form-card consult-escalate-card">
                            <div class="cf-folder-top">
                                <div class="cf-folder-tab">
                                    <span class="cf-status-pill"><span>Escalate</span></span>
                                    <span class="cf-prio-orb" aria-hidden="true"><?= $cfPulseSvg ?></span>
                                </div>
                                <?= $cfCurveSvg ?>
                                <div class="cf-folder-notch">
                                    <span class="cf-notch-meta">To <strong>Clinic Doctor</strong></span>
                                </div>
                            </div>
                            <div class="cf-form-body stack">
                                <p class="consult-helper">Internal triage notes are strictly private to clinic staff and are never visible to the employee.</p>
                                <form method="post" class="stack cf-inner-form" data-once-form>
                                    <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'escalate_doctor']) ?>
                                    <label class="cf-field">Private nurse triage note for the doctor (required)
                                        <textarea name="internal_note" maxlength="2000" rows="3" required placeholder="Summarize nurse triage observations, relevant history, and why doctor review is needed."></textarea>
                                    </label>
                                    <div class="field-grid">
                                        <label class="cf-field">Priority
                                            <select name="priority">
                                                <option value="elevated" <?= $consult['priority'] === 'elevated' ? 'selected' : '' ?>>Elevated</option>
                                                <option value="urgent" <?= $consult['priority'] === 'urgent' ? 'selected' : '' ?>>Urgent</option>
                                                <option value="routine" <?= $consult['priority'] === 'routine' ? 'selected' : '' ?>>Routine</option>
                                            </select>
                                        </label>
                                        <label class="cf-field">Optional brief update visible to employee
                                            <input type="text" name="public_note" maxlength="400" placeholder="Optional short status update visible to employee">
                                        </label>
                                    </div>
                                    <div>
                                        <button type="submit" class="cf-outline-cta is-sm">Escalate to doctor</button>
                                    </div>
                                </form>
                            </div>
                        </section>
                    <?php endif; ?>

                    <!-- Private Clinic Internal Note Form -->
                    <details class="cf-folder-card cf-form-card cf-mini-drawer">
                        <summary class="cf-mini-drawer-sum">
                            <span>Add private internal clinic note (not visible to employee)</span>
                            <span class="cf-more-dots" aria-hidden="true">+</span>
                        </summary>
                        <form method="post" class="cf-form-body stack cf-inner-form" data-once-form>
                            <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'internal_note']) ?>
                            <label class="cf-field">Internal note
                                <textarea name="body" maxlength="2000" rows="2" required placeholder="Clinical coordination note visible only to nurses and doctors."></textarea>
                            </label>
                            <div>
                                <button type="submit" class="cf-outline-cta is-sm">Save internal note</button>
                            </div>
                        </form>
                    </details>

                    <!-- Clinic Resolution & Prefilled SOAP Visit Trigger (Shared Clinic Workspace: Doctor & Nurse) -->
                    <section class="cf-folder-card cf-form-card consult-doctor-card">
                        <div class="cf-folder-top">
                            <div class="cf-folder-tab">
                                <span class="cf-status-pill"><span>Disposition</span></span>
                                <span class="cf-prio-orb" aria-hidden="true"><?= $cfDocSvg ?></span>
                            </div>
                            <?= $cfCurveSvg ?>
                            <div class="cf-folder-notch">
                                <span class="cf-notch-meta">Clinic team</span>
                            </div>
                        </div>
                        <div class="cf-form-body stack">
                            <p class="consult-helper">Open a prefilled SOAP visit to record an official clinic examination (updates the chart, activity history, and F023/F010 printouts), or close without a visit.</p>
                            <?php if (empty($consult['linked_visit_id'])): ?>
                                <div>
                                    <a class="cf-primary-cta is-sm" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open prefilled SOAP visit</a>
                                </div>
                            <?php endif; ?>
                            <form method="post" class="stack cf-inner-form" data-once-form>
                                <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'resolve']) ?>
                                <label class="cf-field">Optional closing summary visible to employee
                                    <textarea name="closing_note" maxlength="2000" rows="2" placeholder="Optional final advice before closing this thread."></textarea>
                                </label>
                                <div>
                                    <button type="submit" class="cf-outline-cta is-sm">Close consultation</button>
                                </div>
                            </form>
                        </div>
                    </section>
                <?php endif; ?>
            </section>
        </div>
    </div>
<?php endif; ?>
