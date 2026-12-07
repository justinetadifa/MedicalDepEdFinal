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
    <?php if ($clinic): ?>
        <div class="page-heading">
            <div>
                <h1>Clinic consultations</h1>
                <p>Employee consultation requests and check-ins ordered by urgency and wait time.</p>
            </div>
            <div class="actions">
                <a class="button secondary" href="<?= h(url('export_consults', ['status' => $consultFilter])) ?>"><?php ui_icon('download'); ?><span>Export CSV</span></a>
                <?php button('clinic', 'Clinic overview'); ?>
            </div>
        </div>

        <!-- Tactile Swiss MedTech Triage KPI Strip -->
        <div class="consult-kpi-strip" role="region" aria-label="Consultation queue summary">
            <a class="consult-kpi is-obsidian<?= $consultFilter === 'active' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'active'])) ?>">
                <span class="consult-kpi-kicker">Active queue</span>
                <strong class="numeric"><?= (int)$consultCounts['active'] ?></strong>
                <small><?= $user['role'] === 'doctor' ? (int)$consultCounts['mine'] . ' in doctor focus' : (int)$consultCounts['mine'] . ' in nurse queue' ?></small>
            </a>
            <a class="consult-kpi is-gold-card<?= $consultFilter === 'urgent' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'urgent'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-urgent"></i>Urgent</span>
                <strong class="numeric"><?= (int)$consultCounts['urgent'] ?></strong>
                <small>Red-flag requests</small>
            </a>
            <a class="consult-kpi<?= $consultFilter === 'escalated' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'escalated'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>Escalated</span>
                <strong class="numeric"><?= (int)$consultCounts['escalated'] ?></strong>
                <small>Doctor review</small>
            </a>
            <a class="consult-kpi<?= $consultFilter === 'waiting' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'waiting'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-wait"></i>Waiting</span>
                <strong class="numeric"><?= (int)$consultCounts['waiting'] ?></strong>
                <small><?= (int)$consultCounts['resolved'] ?> resolved</small>
            </a>
        </div>

        <section class="card consult-inbox-shell">
            <div class="consult-filter-bar">
                <nav class="consult-filter-pills" aria-label="Consultation queue filter">
                    <?php
                    $tabs = [
                        'active' => ['All open', $consultCounts['active']],
                        'mine' => [$user['role'] === 'doctor' ? 'Doctor focus' : 'Nurse queue', $consultCounts['mine']],
                        'urgent' => ['Urgent', $consultCounts['urgent']],
                        'escalated' => ['Escalated', $consultCounts['escalated']],
                        'waiting' => ['Waiting', $consultCounts['waiting']],
                        'resolved' => ['Resolved', $consultCounts['resolved']],
                    ];
                    foreach ($tabs as $key => [$label, $cnt]): ?>
                        <a class="consult-fpill <?= $consultFilter === $key ? 'is-active' : '' ?>" href="<?= h(url('consults', ['status' => $key])) ?>">
                            <span><?= h($label) ?></span>
                            <strong><?= $cnt ?></strong>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <?php if ($consultQueue): ?>
                <div class="consult-inbox-list" role="region" aria-label="Clinic consultation queue">
                    <?php foreach ($consultQueue as $item):
                        $nParts = preg_split('/\s+/', trim((string)$item['full_name'])) ?: ['E'];
                        $empInit = strtoupper(substr($nParts[0], 0, 1) . (count($nParts) > 1 ? substr((string)end($nParts), 0, 1) : ''));
                        $itemReason = consultation_reason_display($item);
                        $hasResult = ($item['source_kind'] ?? '') !== 'general' && trim((string)$item['trigger_value']) !== '';
                    ?>
                        <a class="consult-thread-card<?= $item['priority'] === 'urgent' ? ' is-urgent-card' : '' ?>" href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <span class="consult-thread-avatar" aria-hidden="true"><?= h($empInit) ?></span>
                            <div class="consult-thread-main">
                                <div class="consult-thread-top">
                                    <strong><?= h($item['full_name']) ?></strong>
                                    <time><?= h(date_label($item['last_activity_at'])) ?></time>
                                </div>
                                <p class="consult-thread-finding">
                                    <strong><?= h($itemReason) ?></strong>
                                    <?php if ($hasResult): ?>
                                        · <?= h($item['trigger_metric']) ?> <span class="numeric"><?= h(trim($item['trigger_value'] . ' ' . $item['trigger_unit'])) ?></span>
                                    <?php endif; ?>
                                </p>
                                <div class="consult-thread-tags">
                                    <span class="consult-pill is-prio-<?= h($item['priority']) ?>"><?= h(CONSULT_PRIORITY_LABELS[$item['priority']] ?? $item['priority']) ?></span>
                                    <span class="consult-pill is-stat-<?= h($item['status']) ?>"><?= h(CONSULT_STATUS_LABELS[$item['status']] ?? $item['status']) ?></span>
                                    <span class="consult-thread-meta"><?= h($item['assigned_role'] === 'doctor' ? 'Doctor' : 'Nurse') ?><?php if ((int)$item['internal_note_count'] > 0): ?> · <?= (int)$item['internal_note_count'] ?> internal<?php endif; ?></span>
                                    <?php if (($item['diagnosis_status'] ?? 'pending') !== 'pending' && !empty($item['diagnosis_text'])): ?>
                                        <span class="consult-diag-chip"><?= h(CONSULT_DIAGNOSIS_STATUS_LABELS[$item['diagnosis_status']] ?? 'Diagnosed') ?></span>
                                    <?php endif; ?>
                                    <?php if ($item['red_flag_triggered']): ?><span class="consult-rf-chip">Red-flag</span><?php endif; ?>
                                </div>
                            </div>
                            <span class="consult-thread-go" aria-hidden="true">→</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('message'); ?></span>
                    <h3>Queue is clear</h3>
                    <p>No employee consultations match this filter right now. New consultation requests will appear here ordered by urgency and wait time.</p>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <div class="page-heading">
            <div>
                <h1>My consultations</h1>
                <p>Send a health concern, follow-up, or result question to the DepEd RO I Clinic and read replies here.</p>
            </div>
            <div class="actions">
                <a class="button primary" href="<?= h(url('consult_new')) ?>">Request consultation</a>
            </div>
        </div>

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
                <a class="button primary" href="<?= h(url('consult', ['id' => $sentConsult['id']])) ?>">Open consultation →</a>
            </section>
        <?php endif; ?>

        <section class="card consult-inbox-shell">
            <?php if ($myConsultations): ?>
                <div class="consult-inbox-list" role="region" aria-label="My consultations">
                    <?php foreach ($myConsultations as $item):
                        $empStat = consultation_employee_status($item);
                        $needsReply = $empStat['key'] === 'replied';
                        $itemReason = consultation_reason_display($item);
                        $hasLinkedRes = ($item['source_kind'] ?? '') !== 'general' && trim((string)$item['trigger_value']) !== '';
                        $sentDateStr = date_label(substr((string)$item['created_at'], 0, 10));
                        $actDateStr = date_label(substr((string)$item['last_activity_at'], 0, 10));
                    ?>
                        <a class="consult-thread-card<?= $needsReply ? ' is-needs-reply' : '' ?>" href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <span class="consult-thread-avatar is-clinic-av" aria-hidden="true"><?php ui_icon('message'); ?></span>
                            <div class="consult-thread-main">
                                <div class="consult-thread-top">
                                    <strong><?= h($itemReason) ?></strong>
                                    <time>Sent <?= h($sentDateStr) ?></time>
                                </div>
                                <?php if ($hasLinkedRes): ?>
                                    <p class="consult-thread-finding">
                                        <?= h($item['trigger_metric']) ?> · <span class="numeric"><?= h(trim($item['trigger_value'] . ' ' . $item['trigger_unit'])) ?></span>
                                        <?php if (!empty($item['trigger_measured_at'])): ?>
                                            <span class="consult-thread-ref">· <?= h(display_date($item['trigger_measured_at'])) ?></span>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                                <p class="consult-thread-preview">
                                    <?= h($item['last_public_preview'] ? mb_strimwidth((string)$item['last_public_preview'], 0, 118, '…') : 'Request submitted — awaiting clinic review') ?>
                                </p>
                                <div class="consult-thread-tags">
                                    <span class="consult-pill <?= h($empStat['cls']) ?>"><?= h($empStat['label']) ?></span>
                                    <span class="consult-thread-meta">Latest activity <?= h($actDateStr) ?></span>
                                    <?php if ($item['followup_date']): ?>
                                        <span class="consult-thread-meta">Follow-up <?= h(display_date($item['followup_date'])) ?></span>
                                    <?php endif; ?>
                                    <span class="consult-thread-meta"><?= (int)$item['message_count'] ?> msg<?= (int)$item['message_count'] === 1 ? '' : 's' ?></span>
                                </div>
                            </div>
                            <span class="consult-thread-go" aria-hidden="true">→</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('message'); ?></span>
                    <h3>No consultations yet</h3>
                    <p>Send a health concern or question to the clinic. You can read replies here.</p>
                    <a class="consult-empty-cta" href="<?= h(url('consult_new')) ?>">Request consultation</a>
                </div>
            <?php endif; ?>
        </section>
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
    ?>
    <a class="text-link" href="<?= h(url('consults')) ?>">← <?= $clinic ? 'Clinic consultations' : 'My consultations' ?></a>
    <div class="page-heading">
        <div>
            <h1>Consultation #<?= (int)$consult['id'] ?> · <?= h($isGeneral ? $consultReasonTitle : $consult['trigger_metric']) ?></h1>
            <p><?= h($consult['full_name']) ?> · <?= h($consult['employee_no']) ?> · <?= h($consult['office']) ?><?= !empty($consult['employee_email']) ? ' · ' . h($consult['employee_email']) : '' ?></p>
        </div>
        <div class="actions">
            <?php if ($clinic): ?>
                <span class="consult-pill is-prio-<?= h($consult['priority']) ?>"><?= h(CONSULT_PRIORITY_LABELS[$consult['priority']] ?? $consult['priority']) ?></span>
                <span class="consult-pill is-stat-<?= h($consult['status']) ?>"><?= h(CONSULT_STATUS_LABELS[$consult['status']] ?? $consult['status']) ?></span>
                <?php button('chart', 'Employee chart', ['id' => $consult['employee_id']]); ?>
                <?php if ($isDoctor && $canTriage && empty($consult['linked_visit_id']) && !$isResolved): ?>
                    <a class="button primary" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open prefilled SOAP visit</a>
                <?php elseif (!empty($consult['linked_visit_id'])): ?>
                    <a class="button primary" href="<?= h(url('visit', ['id' => $consult['linked_visit_id']])) ?>">Open linked visit #<?= (int)$consult['linked_visit_id'] ?></a>
                <?php endif; ?>
            <?php else: ?>
                <span class="consult-pill <?= h($empStatusInfo['cls']) ?>"><?= h($empStatusInfo['label']) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($consult['red_flag_triggered'] && !$isResolved): ?>
        <div class="checkin-urgent-banner" role="alert">
            <div class="checkin-urgent-head">
                <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
                <strong>Urgent warning sign reported</strong>
            </div>
            <p><?= h($urgentPolicy['instructions']) ?></p>
        </div>
    <?php endif; ?>

    <?php if (!empty($consult['linked_visit_id'])): ?>
        <p class="notice" role="status">
            Official clinic visit #<?= (int)$consult['linked_visit_id'] ?> has been recorded and linked to this consultation.
            <?php if ($clinic): ?><a class="text-link" href="<?= h(url('visit', ['id' => $consult['linked_visit_id']])) ?>">View official visit &amp; print F023/F010</a><?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if ($consultSelfOwned): ?>
        <p class="notice warn" role="status">This consultation belongs to your own employee record. Another clinic nurse or doctor must review, assess, escalate, or record an official visit for it.</p>
    <?php endif; ?>

    <div class="consult-detail-grid">
        <!-- LEFT COLUMN: Request Summary + Linked Result (if any) + Relevant Health History + APE Context -->
        <aside class="stack consult-context-col">
            <!-- Employee Request Intake Summary -->
            <section class="card panel">
                <span class="checkin-kicker">Consultation request · <?= h(date_label(substr((string)$consult['created_at'], 0, 10))) ?></span>
                <dl class="checkin-meta-list">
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
            </section>

            <!-- Linked Result / Immutable Triggering Observation (when attached) -->
            <?php if (!$isGeneral): ?>
                <section class="card panel">
                    <span class="checkin-kicker">Linked result (preserved snapshot)</span>
                    <div class="checkin-val-row">
                        <strong class="numeric"><?= h($consult['trigger_value']) ?></strong>
                        <span><?= h($consult['trigger_unit']) ?></span>
                    </div>
                    <div class="checkin-badges">
                        <span class="finding-badge <?= h($trigCompCls) ?>"><?= h($trigCompLabel) ?></span>
                        <?php if ($consult['trigger_printed_flag'] !== ''): ?>
                            <span class="finding-printed-flag">Lab flag: <?= h($consult['trigger_printed_flag']) ?></span>
                        <?php endif; ?>
                    </div>
                    <dl class="checkin-meta-list">
                        <div><dt>Measurement</dt><dd><?= h($consult['trigger_metric']) ?></dd></div>
                        <div><dt>Recorded range</dt><dd><?= h($consult['trigger_range'] ?: 'Not printed') ?></dd></div>
                        <div><dt>Measured date</dt><dd><?= h($consult['trigger_measured_at'] ? display_date($consult['trigger_measured_at']) : 'Date missing') ?></dd></div>
                        <div><dt>Rule version</dt><dd><code><?= h($consult['trigger_rule_version'] ?: '—') ?></code></dd></div>
                    </dl>
                    <?php if ($consult['source_kind'] === 'lab_result' && !empty($consult['source_record_id'])): ?>
                        <a class="text-link" href="<?= h(url('report', ['id' => $consult['source_record_id']])) ?>">Open source lab report #<?= (int)$consult['source_record_id'] ?></a>
                    <?php elseif ($clinic && in_array($consult['source_kind'], ['visit_bp', 'visit_bmi'], true) && !empty($consult['source_record_id'])): ?>
                        <a class="text-link" href="<?= h(url('visit', ['id' => $consult['source_record_id']])) ?>">Open source clinic visit #<?= (int)$consult['source_record_id'] ?></a>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <!-- Dated Prior & Newer Readings -->
            <?php if ($consultContext['newer'] || $consultContext['prior']): ?>
                <section class="card panel">
                    <span class="checkin-kicker">Historical &amp; newer measurements (clinician-verified)</span>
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
                </section>
            <?php endif; ?>

            <!-- Consultation-Specific Relevant Health History (Employee-reported) -->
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
                <section class="card panel">
                    <div class="creq-sec-head">
                        <span class="checkin-kicker">Relevant health history</span>
                        <span class="emp-reported-tag">Employee-reported</span>
                    </div>
                    <?php if (!empty($hh['source_label'])): ?>
                        <small class="creq-ape-src">Profile reference: <?= h($hh['source_label']) ?><?= !empty($hh['source_date']) ? ' (' . h(display_date($hh['source_date'])) . ')' : '' ?></small>
                    <?php endif; ?>
                    <dl class="checkin-meta-list">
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
                </section>
            <?php endif; ?>

            <!-- Clinic-Only Standing APE Profile Context -->
            <?php if ($clinic && $consultApe): ?>
                <section class="card panel">
                    <span class="checkin-kicker">Standing APE profile (<?= (int)$consultApe['ape_year'] ?>)</span>
                    <dl class="checkin-meta-list">
                        <div><dt>Sex / Birth date</dt><dd><?= h(($consult['sex'] ?: '—') . ' · ' . date_label($consult['birth_date'])) ?></dd></div>
                        <div><dt>Allergies</dt><dd><?= h($consultApe['allergies'] ?: 'None recorded') ?></dd></div>
                        <div><dt>Conditions</dt><dd><?= h($consultApe['conditions_reported'] ?: 'None recorded') ?></dd></div>
                        <div><dt>Medications</dt><dd><?= h($consultApe['medications'] ?: 'None recorded') ?></dd></div>
                    </dl>
                </section>
            <?php endif; ?>
        </aside>

        <!-- RIGHT COLUMN: Conversational Thread + Clinic Assessment & Diagnosis + Workflow Controls -->
        <section class="stack consult-thread-col">
            <?php
            $cParts = preg_split('/\s+/', trim((string)$consult['full_name'])) ?: ['E'];
            $cInitials = strtoupper(substr($cParts[0], 0, 1) . (count($cParts) > 1 ? substr((string)end($cParts), 0, 1) : ''));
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
            <section class="card consult-chat-card" data-chat-composer-scope>
                <header class="consult-chat-head">
                    <div class="consult-chat-head-copy">
                        <span class="consult-chat-kicker">DepEd RO I Clinic · <?= h($consult['assigned_role'] === 'doctor' ? 'Clinic Doctor' : 'Clinic Nurse') ?></span>
                        <h2 class="consult-chat-title"><?= h($isGeneral ? $consultReasonTitle : $consult['trigger_metric']) ?></h2>
                        <p class="consult-chat-sub">
                            <?php if (!$isGeneral): ?>
                                <?= h(trim($consult['trigger_value'] . ' ' . $consult['trigger_unit'])) ?>
                                <?= $consult['trigger_range'] !== '' ? ' · Ref ' . h($consult['trigger_range']) : '' ?>
                            <?php else: ?>
                                <?= h($empStatusInfo['label']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <span class="consult-chat-avatar" aria-hidden="true"><?= h($clinic ? $cInitials : 'RO1') ?></span>
                </header>

                <div class="consult-day-divider">
                    <span>STARTED · <?= h(strtoupper(date('d M Y · H:i', strtotime((string)$consult['created_at'])))) ?></span>
                </div>

                <div class="consult-chat-stream" aria-label="Consultation conversation thread">
                    <?php if ($consult['messages']): ?>
                        <?php foreach ($consult['messages'] as $msg):
                            $isInternal = (bool)$msg['is_internal_note'];
                            $isPatient = $msg['sender_role'] === 'personnel';
                            $isOutgoing = !$isInternal && (($clinic && !$isPatient) || (!$clinic && $isPatient));
                            $roleBadge = $isPatient ? 'Employee' : ($msg['sender_role'] === 'doctor' ? 'Clinic Doctor' : 'Clinic Nurse');
                        ?>
                            <?php if ($isInternal): ?>
                                <article class="consult-bubble is-internal">
                                    <header class="consult-bubble-meta">
                                        <strong><?= h($msg['sender_name']) ?></strong>
                                        <span class="consult-internal-tag">Private clinic note · Hidden from employee</span>
                                        <time><?= h(date('d M · H:i', strtotime((string)$msg['created_at']))) ?></time>
                                    </header>
                                    <p><?= nl2br(h($msg['body'])) ?></p>
                                </article>
                            <?php else: ?>
                                <div class="consult-bubble-row <?= $isOutgoing ? 'is-out' : 'is-in' ?>">
                                    <article class="consult-bubble <?= $isOutgoing ? 'is-out' : 'is-in' ?>">
                                        <header class="consult-bubble-meta">
                                            <strong><?= h($msg['sender_name']) ?></strong>
                                            <span><?= h($roleBadge) ?></span>
                                            <time><?= h(date('H:i', strtotime((string)$msg['created_at']))) ?></time>
                                        </header>
                                        <p><?= nl2br(h($msg['body'])) ?></p>
                                    </article>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="consult-bubble-row is-in">
                            <article class="consult-bubble is-in">
                                <header class="consult-bubble-meta">
                                    <strong>DepEd RO I Clinic</strong>
                                    <span>Request received</span>
                                </header>
                                <p><?= $clinic ? 'Employee consultation details are ready for review. Save your private assessment below or send guidance to the employee.' : 'Your consultation request has been received by the DepEd RO I Clinic. A nurse or doctor will reply here.' ?></p>
                            </article>
                        </div>
                    <?php endif; ?>

                    <?php if ($isDoctor && $canTriage && empty($consult['linked_visit_id']) && !$isResolved): ?>
                        <div class="consult-action-card">
                            <div class="consult-action-copy">
                                <strong>Ready for official SOAP visit</strong>
                                <small>Opens a prefilled clinic visit form linked to this thread. Nothing is saved until you verify and submit.</small>
                            </div>
                            <a class="consult-action-btn" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open prefilled SOAP visit →</a>
                        </div>
                    <?php elseif (!empty($consult['followup_date']) && !$isResolved): ?>
                        <div class="consult-action-card">
                            <div class="consult-action-copy">
                                <strong>Scheduled clinic follow-up · <?= h(display_date($consult['followup_date'])) ?></strong>
                                <small>Bring any updated laboratory printouts or home BP logs to the DepEd RO I Clinic.</small>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Separate Public Reply / Send Guidance to Employee Composer -->
                <?php if (!$isResolved && (!$clinic || $canTriage)): ?>
                    <div class="consult-composer-dock" id="send-guidance">
                        <?php if ($clinic): ?>
                            <div class="consult-guidance-label">
                                <strong>Send guidance to employee</strong>
                                <small>Visible in the employee's conversation thread</small>
                            </div>
                        <?php endif; ?>
                        <div class="consult-quick-chips" role="group" aria-label="Quick reply suggestions">
                            <?php foreach ($quickReplies as [$qrLabel, $qrText]): ?>
                                <button type="button" class="consult-qchip" data-quick-reply="<?= h($qrText) ?>"><?= h($qrLabel) ?></button>
                            <?php endforeach; ?>
                        </div>

                        <form method="post" class="consult-composer-form" data-once-form>
                            <?= form_action('consult_action', [
                                'consultation_id' => $consult['id'],
                                'consult_op' => $clinic ? 'clinic_reply' : 'employee_reply',
                            ]) ?>
                            <div class="consult-pill-composer">
                                <label class="sr-only" for="consult-reply-input"><?= $clinic ? 'Guidance message to employee' : 'Reply message' ?></label>
                                <textarea id="consult-reply-input"
                                          name="body"
                                          rows="2"
                                          maxlength="2000"
                                          required
                                          data-chat-input
                                          placeholder="<?= $clinic ? 'Write guidance for ' . h($consult['full_name']) . '…' : 'Message the clinic nurse or doctor…' ?>"></textarea>
                                <button type="submit" class="consult-send-circle" aria-label="<?= $clinic ? 'Send guidance to employee' : 'Send message' ?>" title="<?= $clinic ? 'Send guidance to employee' : 'Send message' ?>">→</button>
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
            </section>

            <!-- CLINIC-ONLY PRIVATE ASSESSMENT & DIAGNOSIS SECTION (Strictly hidden from employees & ICT) -->
            <?php if ($clinic && $canTriage): ?>
                <section class="card panel consult-assess-card" aria-label="Assessment and diagnosis">
                    <div class="creq-sec-head">
                        <div>
                            <span class="checkin-kicker">Assessment and diagnosis</span>
                            <h3>Clinical notes &amp; clinician diagnosis</h3>
                        </div>
                        <span class="consult-internal-tag">Private to authorized clinic staff</span>
                    </div>
                    <p class="consult-helper">
                        Saved privately for clinic documentation — never shown to the employee automatically. Use <strong>Send guidance to employee</strong> above when ready to share advice.
                        <?php if (!empty($consult['assessed_at'])): ?>
                            <br>Last saved <?= h(date('d M Y · H:i', strtotime((string)$consult['assessed_at']))) ?><?= !empty($consult['assessed_by_name']) ? ' by ' . h($consult['assessed_by_name']) : '' ?>.
                        <?php endif; ?>
                    </p>

                    <?php if ($isResolved): ?>
                        <dl class="checkin-meta-list">
                            <div><dt>Clinical assessment</dt><dd><?= nl2br(h((string)($consult['clinical_assessment'] ?: 'None recorded'))) ?></dd></div>
                            <div><dt>Diagnosis</dt><dd><?= h(!empty($consult['diagnosis_text']) ? ($consult['diagnosis_text'] . ' (' . (CONSULT_DIAGNOSIS_STATUS_LABELS[$consult['diagnosis_status']] ?? $consult['diagnosis_status']) . ')') : 'Diagnosis pending') ?></dd></div>
                            <div><dt>Clinical plan / advice</dt><dd><?= nl2br(h((string)($consult['clinical_plan'] ?: 'None recorded'))) ?></dd></div>
                            <?php if (!empty($consult['clinical_prescription'])): ?>
                                <div><dt>Prescribed medicines</dt><dd><?= nl2br(h($consult['clinical_prescription'])) ?></dd></div>
                            <?php endif; ?>
                        </dl>
                    <?php else: ?>
                        <form method="post" class="stack" data-once-form data-clinic-assess-form>
                            <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'save_assessment']) ?>

                            <label>Clinical assessment
                                <textarea name="clinical_assessment" rows="3" maxlength="3000"
                                          placeholder="Document clinical impression, physical/lab synthesis, and triage reasoning (private to clinic staff)."><?= h($assTextVal) ?></textarea>
                            </label>

                            <?php if ($isDoctor): ?>
                                <fieldset class="creq-hh-group" data-diagnosis-scope>
                                    <legend>Clinician diagnosis <span class="opt-tag">(Doctor role · can save assessment while Pending)</span></legend>
                                    <div class="creq-pill-row" role="radiogroup" aria-label="Diagnosis status">
                                        <?php foreach (CONSULT_DIAGNOSIS_STATUS_LABELS as $dKey => $dLabel): ?>
                                            <label class="creq-pill-opt<?= $assDiagStatus === $dKey ? ' is-selected' : '' ?>">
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
                            <?php else: ?>
                                <div class="creq-role-lock">
                                    <strong>Diagnosis:</strong>
                                    <span><?= h(!empty($consult['diagnosis_text']) ? $consult['diagnosis_text'] . ' (' . (CONSULT_DIAGNOSIS_STATUS_LABELS[$consult['diagnosis_status']] ?? '') . ')' : 'Diagnosis pending') ?></span>
                                    <small>Entering a medical diagnosis and prescribing medicines are restricted to the Clinic Doctor. You can save nursing assessment and plan while diagnosis stays pending.</small>
                                </div>
                            <?php endif; ?>

                            <label>Plan or clinical advice
                                <textarea name="clinical_plan" rows="3" maxlength="3000" data-assess-plan
                                          placeholder="Follow-up labs, home monitoring, lifestyle counseling, or referral plan."><?= h($assPlanVal) ?></textarea>
                            </label>

                            <?php if ($isDoctor): ?>
                                <label>Prescribed medicines <span class="opt-tag">(Doctor only · optional)</span>
                                    <textarea name="clinical_prescription" rows="2" maxlength="1000"
                                              placeholder="Medication name, strength, dosage instructions (or record officially in the linked SOAP visit)."><?= h($assRxVal) ?></textarea>
                                </label>
                            <?php endif; ?>

                            <div class="field-grid">
                                <label>Optional follow-up date
                                    <input type="date" name="followup_date" value="<?= h($assFollowVal) ?>">
                                </label>
                            </div>

                            <div class="actions">
                                <button type="submit" class="button primary">Save assessment</button>
                                <button type="button" class="button secondary" data-copy-plan-to-reply>Copy plan to guidance box</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (!$isResolved && $canTriage): ?>
                <!-- Nurse Escalation with Private Internal Note -->
                <?php if ($isNurse && in_array($consult['status'], ['open', 'waiting_employee'], true)): ?>
                    <section class="card panel consult-escalate-card">
                        <h3>Escalate privately to clinic doctor</h3>
                        <p class="consult-helper">Internal triage notes are strictly private to clinic staff and are never visible to the employee.</p>
                        <form method="post" class="stack" data-once-form>
                            <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'escalate_doctor']) ?>
                            <label>Private nurse triage note for the doctor (required)
                                <textarea name="internal_note" maxlength="2000" rows="3" required placeholder="Summarize nurse triage observations, relevant history, and why doctor review is needed."></textarea>
                            </label>
                            <div class="field-grid">
                                <label>Priority
                                    <select name="priority">
                                        <option value="elevated" <?= $consult['priority'] === 'elevated' ? 'selected' : '' ?>>Elevated</option>
                                        <option value="urgent" <?= $consult['priority'] === 'urgent' ? 'selected' : '' ?>>Urgent</option>
                                        <option value="routine" <?= $consult['priority'] === 'routine' ? 'selected' : '' ?>>Routine</option>
                                    </select>
                                </label>
                                <label>Optional brief update visible to employee
                                    <input type="text" name="public_note" maxlength="400" placeholder="Optional short status update visible to employee">
                                </label>
                            </div>
                            <button type="submit" class="button secondary">Escalate to doctor</button>
                        </form>
                    </section>
                <?php endif; ?>

                <!-- Private Clinic Internal Note Form (Nurse & Doctor) -->
                <details class="card panel review-note-drawer">
                    <summary>Add private internal clinic note (not visible to employee)</summary>
                    <form method="post" class="stack section-top" data-once-form>
                        <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'internal_note']) ?>
                        <label>Internal note
                            <textarea name="body" maxlength="2000" rows="2" required placeholder="Clinical coordination note visible only to nurses and doctors."></textarea>
                        </label>
                        <button type="submit" class="button secondary">Save internal note</button>
                    </form>
                </details>

                <!-- Doctor-Only Resolution & Prefilled SOAP Visit Trigger -->
                <?php if ($isDoctor): ?>
                    <section class="card panel consult-doctor-card">
                        <h3>Doctor disposition</h3>
                        <p class="consult-helper">Open a prefilled SOAP visit to record an official clinic examination (updates the chart, activity history, and F023/F010 printouts), or close without a visit.</p>
                        <div class="actions">
                            <?php if (empty($consult['linked_visit_id'])): ?>
                                <a class="button primary" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open prefilled SOAP visit</a>
                            <?php endif; ?>
                        </div>
                        <form method="post" class="stack section-top" data-once-form>
                            <?= form_action('consult_action', ['consultation_id' => $consult['id'], 'consult_op' => 'resolve']) ?>
                            <label>Optional closing summary visible to employee
                                <textarea name="closing_note" maxlength="2000" rows="2" placeholder="Optional final advice before closing this thread."></textarea>
                            </label>
                            <button type="submit" class="button secondary">Close consultation</button>
                        </form>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
