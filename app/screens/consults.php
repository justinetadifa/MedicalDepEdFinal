<?php
/**
 * Employee Pre-Consultation Check-In & Clinic Consultation Workspace Screens:
 * - 'checkin':  Short mobile-friendly employee check-in anchored to an exact traceable finding ID.
 * - 'consults': Clinic urgency-sorted triage queue (nurse/doctor) OR employee "My consultations" list.
 * - 'consult':  Split clinical detail view (triggering finding snapshot, dated prior/newer readings,
 *               check-in answers, APE context for clinic, and threaded conversation with strict
 *               internal-note separation).
 */
?>
<?php if ($page === 'checkin'): ?>
    <?php
    $cOld = ($old['form'] ?? '') === 'checkin' ? ($old['data'] ?? []) : [];
    $hadRedFlagOnFail = ($old['form'] ?? '') === 'checkin' && !empty($old['had_red_flag']);
    $selectedSyms = is_array($cOld['symptoms'] ?? null) ? $cOld['symptoms'] : [];
    $symNoneChecked = !empty($cOld['symptoms_none']);
    $selectedMoods = is_array($cOld['moods'] ?? null) ? $cOld['moods'] : [];
    $moodNoneChecked = !empty($cOld['mood_none']);
    $selectedSleep = (string)($cOld['sleep_hours'] ?? '');
    $selectedMed = (string)($cOld['med_adherence'] ?? '');
    $savedNote = (string)($cOld['employee_note'] ?? '');
    $showUrgentInitial = $hadRedFlagOnFail || ($finding['urgency'] ?? '') === 'urgent';
    ?>
    <a class="text-link" href="<?= h(url('health')) ?>">← Back to My health</a>
    <div class="page-heading">
        <div>
            <h1>Check in with the clinic</h1>
            <p>Share brief context about this finding so the DepEd RO I Clinic team can review and respond.</p>
        </div>
    </div>

    <!-- Asynchronous inbox notice (always visible, accessible with or without JS) -->
    <div class="notice warn checkin-async-notice" role="note">
        <strong>Asynchronous clinic inbox:</strong> Messages submitted here are reviewed during clinic hours and are not monitored in real time.
        If you have severe or emergency symptoms, seek in-person care immediately.
    </div>

    <!-- Immediate clinic urgent-care alert (shown live on red-flag selection via JS, plus on server fail/urgent vital, plus noscript) -->
    <div class="checkin-urgent-banner" data-redflag-banner role="alert" <?= $showUrgentInitial ? '' : 'hidden' ?>>
        <div class="checkin-urgent-head">
            <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
            <strong>Urgent medical guidance — do not wait for an online reply</strong>
        </div>
        <p><?= h($urgentPolicy['instructions']) ?></p>
        <?php if (!$urgentPolicy['approved']): ?>
            <small class="checkin-policy-note">General clinic safety notice (custom DepEd RO I urgent-escalation policy pending Clinic Physician sign-off).</small>
        <?php endif; ?>
    </div>
    <noscript>
        <div class="checkin-urgent-banner" role="alert">
            <div class="checkin-urgent-head">
                <strong>Urgent symptom notice:</strong>
            </div>
            <p><?= h($urgentPolicy['instructions']) ?></p>
        </div>
    </noscript>

    <div class="checkin-layout">
        <!-- Traceable Triggering Finding Summary -->
        <aside class="card panel checkin-finding-card" aria-label="Triggering clinical finding">
            <span class="checkin-kicker">Finding you are checking in about</span>
            <h2><?= h($finding['metric_name']) ?></h2>
            <div class="checkin-val-row">
                <strong class="numeric"><?= h($finding['value_raw']) ?></strong>
                <span><?= h($finding['unit']) ?></span>
            </div>
            <div class="checkin-badges">
                <?php finding_badge($finding); ?>
            </div>
            <dl class="checkin-meta-list">
                <div><dt>Reference range</dt><dd><?= h($finding['applicable_range'] ?: 'Not printed on report') ?></dd></div>
                <div><dt>Measured date</dt><dd><?= h($finding['measured_at'] ? display_date($finding['measured_at']) : 'Date missing') ?></dd></div>
                <?php if (!empty($finding['laboratory'])): ?>
                    <div><dt>Source lab</dt><dd><?= h($finding['laboratory']) ?></dd></div>
                <?php endif; ?>
                <div><dt>Rule version</dt><dd><code><?= h($finding['rule_version']) ?></code></dd></div>
            </dl>
            <?php if (!empty($finding['comparison_reason'])): ?>
                <p class="checkin-reason-note"><?= h($finding['comparison_reason']) ?></p>
            <?php endif; ?>
            <p class="checkin-disclaimer">This comparison checks your reading against the recorded reference range. It is not a medical diagnosis.</p>
        </aside>

        <!-- 60-Second Guided Check-In Form -->
        <section class="card panel checkin-form-card">
            <form method="post" class="stack checkin-form" data-once-form data-checkin-form>
                <?= form_action('submit_checkin', [
                    'source_kind' => $finding['source_kind'],
                    'source_record_id' => $finding['source_record_id'],
                    'source_item_key' => $finding['source_item_key'],
                    'idempotency_key' => $checkinIdemKey,
                ]) ?>

                <!-- 1. Finding-Specific Physical Symptoms (with exclusive "None of these") -->
                <fieldset class="checkin-group" data-exclusive-group>
                    <legend>1. Are you experiencing any of these symptoms right now?</legend>
                    <small>Select all that apply, choose <strong>None of these</strong> if you have none, or leave blank if you prefer not to answer.</small>
                    <div class="checkin-chip-grid">
                        <?php foreach ($checkinSymptoms as $sym): ?>
                            <label class="checkin-choice <?= $sym['red_flag'] ? 'is-redflag-choice' : '' ?>">
                                <input type="checkbox" name="symptoms[]" value="<?= h($sym['code']) ?>"
                                       <?= in_array($sym['code'], $selectedSyms, true) ? 'checked' : '' ?>
                                       <?= $sym['red_flag'] ? 'data-redflag="1"' : '' ?>
                                       data-exclusive-item>
                                <span><?= h($sym['label']) ?><?php if ($sym['red_flag']): ?> <em class="redflag-tag">Urgent sign</em><?php endif; ?></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkin-choice is-none-choice">
                            <input type="checkbox" name="symptoms_none" value="1"
                                   <?= $symNoneChecked ? 'checked' : '' ?>
                                   data-exclusive-none>
                            <span>None of these</span>
                        </label>
                    </div>
                </fieldset>

                <!-- 2. Optional Past 1-2 Weeks Stress / Emotional Context -->
                <fieldset class="checkin-group" data-exclusive-group>
                    <legend>2. How have you been feeling over the past 1–2 weeks? <span class="opt-tag">(optional)</span></legend>
                    <small>Stress, heavy workload, irritability, or poor sleep can give the nurse or doctor helpful context.</small>
                    <div class="checkin-chip-grid">
                        <?php foreach (CHECKIN_MOOD_OPTIONS as $mCode => $mLabel): ?>
                            <label class="checkin-choice">
                                <input type="checkbox" name="moods[]" value="<?= h($mCode) ?>"
                                       <?= in_array($mCode, $selectedMoods, true) ? 'checked' : '' ?>
                                       data-exclusive-item>
                                <span><?= h($mLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkin-choice is-none-choice">
                            <input type="checkbox" name="mood_none" value="1"
                                   <?= $moodNoneChecked ? 'checked' : '' ?>
                                   data-exclusive-none>
                            <span>None of these</span>
                        </label>
                    </div>
                </fieldset>

                <!-- 3. Optional Sleep & Medication Context -->
                <div class="field-grid">
                    <label>3. Usual sleep recently <span class="opt-tag">(optional)</span>
                        <select name="sleep_hours">
                            <option value="">Prefer not to answer / skip</option>
                            <?php foreach (CHECKIN_SLEEP_OPTIONS as $sCode => $sLabel): ?>
                                <option value="<?= h($sCode) ?>" <?= $selectedSleep === $sCode ? 'selected' : '' ?>><?= h($sLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>4. Maintenance medication <span class="opt-tag">(optional)</span>
                        <select name="med_adherence">
                            <option value="">Prefer not to answer / skip</option>
                            <?php foreach (CHECKIN_MED_OPTIONS as $mdCode => $mdLabel): ?>
                                <option value="<?= h($mdCode) ?>" <?= $selectedMed === $mdCode ? 'selected' : '' ?>><?= h($mdLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <!-- 4. Optional Employee Note -->
                <label>5. Short note for the clinic nurse or doctor <span class="opt-tag">(optional)</span>
                    <textarea name="employee_note" maxlength="1500" rows="3"
                              placeholder="e.g. Been stressed and irritable with deadlines this past week, or questions about this lab result."><?= h($savedNote) ?></textarea>
                </label>

                <div class="actions">
                    <button type="submit" class="button primary">Send check-in to clinic</button>
                    <a class="button secondary" href="<?= h(url('health')) ?>">Cancel</a>
                </div>
            </form>
        </section>
    </div>

<?php elseif ($page === 'consults'): ?>
    <?php if ($clinic): ?>
        <div class="page-heading">
            <div>
                <h1>Clinic consultations</h1>
                <p>Employee check-ins ordered by urgency and waiting time. Escalate to the doctor or open a prefilled SOAP visit.</p>
            </div>
            <div class="actions">
                <a class="button secondary" href="<?= h(url('export_consults', ['status' => $consultFilter])) ?>"><?php ui_icon('download'); ?><span>Export CSV</span></a>
                <?php button('clinic', 'Clinic overview'); ?>
            </div>
        </div>

        <!-- Tactile Swiss MedTech Triage KPI Strip (Obsidian + Champagne Gold + Porcelain) -->
        <div class="consult-kpi-strip" role="region" aria-label="Consultation queue summary">
            <a class="consult-kpi is-obsidian<?= $consultFilter === 'active' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'active'])) ?>">
                <span class="consult-kpi-kicker">Active queue</span>
                <strong class="numeric"><?= (int)$consultCounts['active'] ?></strong>
                <small><?= $user['role'] === 'doctor' ? (int)$consultCounts['mine'] . ' in doctor focus' : (int)$consultCounts['mine'] . ' in nurse queue' ?></small>
            </a>
            <a class="consult-kpi is-gold-card<?= $consultFilter === 'urgent' ? ' is-selected' : '' ?>" href="<?= h(url('consults', ['status' => 'urgent'])) ?>">
                <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-urgent"></i>Urgent</span>
                <strong class="numeric"><?= (int)$consultCounts['urgent'] ?></strong>
                <small>Red-flag check-ins</small>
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
                    ?>
                        <a class="consult-thread-card<?= $item['priority'] === 'urgent' ? ' is-urgent-card' : '' ?>" href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <span class="consult-thread-avatar" aria-hidden="true"><?= h($empInit) ?></span>
                            <div class="consult-thread-main">
                                <div class="consult-thread-top">
                                    <strong><?= h($item['full_name']) ?></strong>
                                    <time><?= h(date_label($item['last_activity_at'])) ?></time>
                                </div>
                                <p class="consult-thread-finding">
                                    <strong><?= h($item['trigger_metric']) ?></strong> ·
                                    <span class="numeric"><?= h(trim($item['trigger_value'] . ' ' . $item['trigger_unit'])) ?></span>
                                    <?php if ($item['trigger_range'] !== ''): ?>
                                        <span class="consult-thread-ref">(Ref <?= h($item['trigger_range']) ?>)</span>
                                    <?php endif; ?>
                                </p>
                                <div class="consult-thread-tags">
                                    <span class="consult-pill is-prio-<?= h($item['priority']) ?>"><?= h(CONSULT_PRIORITY_LABELS[$item['priority']] ?? $item['priority']) ?></span>
                                    <span class="consult-pill is-stat-<?= h($item['status']) ?>"><?= h(CONSULT_STATUS_LABELS[$item['status']] ?? $item['status']) ?></span>
                                    <span class="consult-thread-meta"><?= h($item['assigned_role'] === 'doctor' ? 'Doctor' : 'Nurse') ?><?php if ((int)$item['internal_note_count'] > 0): ?> · <?= (int)$item['internal_note_count'] ?> internal<?php endif; ?></span>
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
                    <p>No employee consultations match this filter right now. New online check-ins will appear here ordered by urgency and wait time.</p>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <div class="page-heading">
            <div>
                <h1>My consultations</h1>
                <p>Chat asynchronously with the DepEd RO I Clinic nurse or doctor about your flagged findings.</p>
            </div>
            <div class="actions"><?php button('health', 'Back to My health'); ?></div>
        </div>
        <section class="card consult-inbox-shell">
            <?php if ($myConsultations): ?>
                <div class="consult-inbox-list" role="region" aria-label="My clinic consultations">
                    <?php foreach ($myConsultations as $item):
                        $needsReply = $item['status'] !== 'resolved'
                            && ($item['status'] === 'waiting_employee' || in_array($item['last_public_sender'] ?? '', ['nurse', 'doctor'], true));
                    ?>
                        <a class="consult-thread-card<?= $needsReply ? ' is-needs-reply' : '' ?>" href="<?= h(url('consult', ['id' => $item['id']])) ?>">
                            <span class="consult-thread-avatar is-clinic-av" aria-hidden="true"><?php ui_icon('message'); ?></span>
                            <div class="consult-thread-main">
                                <div class="consult-thread-top">
                                    <strong><?= h($item['trigger_metric']) ?> · <span class="numeric"><?= h(trim($item['trigger_value'] . ' ' . $item['trigger_unit'])) ?></span></strong>
                                    <time><?= h(date_label($item['last_activity_at'])) ?></time>
                                </div>
                                <p class="consult-thread-preview">
                                    <?= h($item['last_public_preview'] ? mb_strimwidth((string)$item['last_public_preview'], 0, 110, '…') : 'Check-in submitted — awaiting clinic review') ?>
                                </p>
                                <div class="consult-thread-tags">
                                    <span class="consult-pill is-stat-<?= h($item['status']) ?>"><?= h(CONSULT_STATUS_LABELS[$item['status']] ?? $item['status']) ?></span>
                                    <?php if ($needsReply): ?>
                                        <span class="consult-reply-tag">Clinic replied</span>
                                    <?php endif; ?>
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
                    <h3>No clinic consultations yet</h3>
                    <p>When a clinic-approved laboratory result or vital sign is flagged on <strong>My health</strong>, tap <strong>Check in with clinic</strong> to start a private conversation with our nurse or doctor.</p>
                    <a class="consult-empty-cta" href="<?= h(url('health')) ?>">Go to My health →</a>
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
    $trigCompLabel = match ($consult['trigger_comparison']) {
        'above_range' => "Above this lab's range",
        'below_range' => "Below this lab's range",
        'within_range' => "Within this lab's range",
        default => 'Needs clinician review',
    };
    $trigCompCls = in_array($consult['trigger_comparison'], ['above_range', 'below_range'], true)
        ? 'is-abnormal' : ($consult['trigger_comparison'] === 'within_range' ? 'is-normal' : 'is-review');
    ?>
    <a class="text-link" href="<?= h(url('consults')) ?>">← <?= $clinic ? 'Clinic consultations' : 'My consultations' ?></a>
    <div class="page-heading">
        <div>
            <h1>Consultation #<?= (int)$consult['id'] ?> · <?= h($consult['trigger_metric']) ?></h1>
            <p><?= h($consult['full_name']) ?> · <?= h($consult['employee_no']) ?> · <?= h($consult['office']) ?></p>
        </div>
        <div class="actions">
            <span class="consult-pill is-prio-<?= h($consult['priority']) ?>"><?= h(CONSULT_PRIORITY_LABELS[$consult['priority']] ?? $consult['priority']) ?></span>
            <span class="consult-pill is-stat-<?= h($consult['status']) ?>"><?= h(CONSULT_STATUS_LABELS[$consult['status']] ?? $consult['status']) ?></span>
            <?php if ($clinic): ?>
                <?php button('chart', 'Employee chart', ['id' => $consult['employee_id']]); ?>
            <?php endif; ?>
            <?php if ($isDoctor && $canTriage && empty($consult['linked_visit_id']) && !$isResolved): ?>
                <a class="button primary" href="<?= h(url('visit_new', ['employee' => $consult['employee_id'], 'consultation' => $consult['id']])) ?>">Open prefilled SOAP visit</a>
            <?php elseif (!empty($consult['linked_visit_id']) && $clinic): ?>
                <a class="button primary" href="<?= h(url('visit', ['id' => $consult['linked_visit_id']])) ?>">Open linked visit #<?= (int)$consult['linked_visit_id'] ?></a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($consult['red_flag_triggered'] && !$isResolved): ?>
        <div class="checkin-urgent-banner" role="alert">
            <div class="checkin-urgent-head">
                <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
                <strong>Urgent red-flag symptom reported during check-in</strong>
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
        <p class="notice warn" role="status">This consultation belongs to your own employee record. Another clinic nurse or doctor must review, escalate, or record an official visit for it.</p>
    <?php endif; ?>

    <div class="consult-detail-grid">
        <!-- LEFT COLUMN: Immutable Triggering Observation + Longitudinal History + Patient Check-In + Clinic APE Context -->
        <aside class="stack consult-context-col">
            <section class="card panel">
                <span class="checkin-kicker">Triggering observation (preserved snapshot)</span>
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
                    <?php if ($consult['followup_date']): ?>
                        <div><dt>Clinic follow-up</dt><dd><strong><?= h(display_date($consult['followup_date'])) ?></strong></dd></div>
                    <?php endif; ?>
                </dl>
                <?php if ($consult['source_kind'] === 'lab_result' && !empty($consult['source_record_id'])): ?>
                    <a class="text-link" href="<?= h(url('report', ['id' => $consult['source_record_id']])) ?>">Open source lab report #<?= (int)$consult['source_record_id'] ?></a>
                <?php elseif ($clinic && in_array($consult['source_kind'], ['visit_bp', 'visit_bmi'], true) && !empty($consult['source_record_id'])): ?>
                    <a class="text-link" href="<?= h(url('visit', ['id' => $consult['source_record_id']])) ?>">Open source clinic visit #<?= (int)$consult['source_record_id'] ?></a>
                <?php endif; ?>
            </section>

            <!-- Dated Prior & Newer Readings (clearly separated from triggering snapshot) -->
            <?php if ($consultContext['newer'] || $consultContext['prior']): ?>
                <section class="card panel">
                    <span class="checkin-kicker">Historical &amp; newer measurements (clinician-verified)</span>
                    <?php if ($consultContext['newer']): ?>
                        <h3 class="consult-subhead">Newer readings after check-in</h3>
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

            <!-- Patient-Reported Check-In Answers (explicitly labeled as patient-reported) -->
            <section class="card panel">
                <span class="checkin-kicker">Patient-reported check-in (<?= h(date_label($consult['created_at'])) ?>)</span>
                <dl class="checkin-meta-list">
                    <div>
                        <dt>Symptoms</dt>
                        <dd><?= h(match ($consult['symptoms_state']) {
                            'none' => 'Denied listed symptoms (None of these)',
                            'reported' => implode(', ', $consult['symptoms']),
                            default => 'Unanswered',
                        }) ?></dd>
                    </div>
                    <div>
                        <dt>Past 1–2 wks mood/stress</dt>
                        <dd><?= h(match ($consult['mood_state']) {
                            'none' => 'None of these',
                            'reported' => implode(', ', $consult['moods']),
                            default => 'Unanswered',
                        }) ?></dd>
                    </div>
                    <div>
                        <dt>Sleep pattern</dt>
                        <dd><?= h(CHECKIN_SLEEP_OPTIONS[$consult['sleep_hours']] ?? 'Unanswered') ?></dd>
                    </div>
                    <div>
                        <dt>Maintenance meds</dt>
                        <dd><?= h(CHECKIN_MED_OPTIONS[$consult['med_adherence']] ?? 'Unanswered') ?></dd>
                    </div>
                </dl>
            </section>

            <!-- Clinic-Only APE Clinical Context -->
            <?php if ($clinic && $consultApe): ?>
                <section class="card panel">
                    <span class="checkin-kicker">Relevant APE profile context (<?= (int)$consultApe['ape_year'] ?>)</span>
                    <dl class="checkin-meta-list">
                        <div><dt>Sex / Birth date</dt><dd><?= h(($consult['sex'] ?: '—') . ' · ' . date_label($consult['birth_date'])) ?></dd></div>
                        <div><dt>Allergies</dt><dd><?= h($consultApe['allergies'] ?: 'None recorded') ?></dd></div>
                        <div><dt>Conditions</dt><dd><?= h($consultApe['conditions_reported'] ?: 'None recorded') ?></dd></div>
                        <div><dt>Medications</dt><dd><?= h($consultApe['medications'] ?: 'None recorded') ?></dd></div>
                    </dl>
                </section>
            <?php endif; ?>
        </aside>

        <!-- RIGHT COLUMN: Coach-Style Conversational Thread + Floating Pill Composer + Clinical Controls -->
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
                    ['Ask sleep & meals', 'Could you share your recent sleep and meal schedule?'],
                ];
            ?>
            <section class="card consult-chat-card" data-chat-composer-scope>
                <!-- Editorial "Coach"-style Chat Header -->
                <header class="consult-chat-head">
                    <div class="consult-chat-head-copy">
                        <span class="consult-chat-kicker">DepEd RO I Clinic · <?= h($consult['assigned_role'] === 'doctor' ? 'Clinic Doctor' : 'Clinic Nurse') ?></span>
                        <h2 class="consult-chat-title"><?= h($consult['trigger_metric']) ?></h2>
                        <p class="consult-chat-sub">
                            <?= h(trim($consult['trigger_value'] . ' ' . $consult['trigger_unit'])) ?>
                            <?= $consult['trigger_range'] !== '' ? ' · Ref ' . h($consult['trigger_range']) : '' ?>
                        </p>
                    </div>
                    <span class="consult-chat-avatar" aria-hidden="true"><?= h($clinic ? $cInitials : 'RO1') ?></span>
                </header>

                <!-- Centered Date Stamp Divider -->
                <div class="consult-day-divider">
                    <span>STARTED · <?= h(strtoupper(date('d M Y · H:i', strtotime((string)$consult['created_at'])))) ?></span>
                </div>

                <!-- Conversational Speech Bubble Stream (Incoming left white / Outgoing right obsidian) -->
                <div class="consult-chat-stream" aria-label="Consultation conversation thread">
                    <?php if ($consult['messages']): ?>
                        <?php foreach ($consult['messages'] as $msg):
                            $isInternal = (bool)$msg['is_internal_note'];
                            $isPatient = $msg['sender_role'] === 'personnel';
                            // Outgoing = messages from the viewer's own side (right-aligned obsidian bubble)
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
                                    <span>Check-in received</span>
                                </header>
                                <p><?= $clinic ? 'Employee check-in details are ready for review. Send your clinical response below.' : 'Your check-in has been received by the DepEd RO I Clinic. A nurse or doctor will reply asynchronously.' ?></p>
                            </article>
                        </div>
                    <?php endif; ?>

                    <!-- In-Stream Highlighted Champagne-Gold Action Card (Doctor SOAP visit OR Scheduled Follow-Up) -->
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

                <!-- Quick-Reply Suggestion Chips + Floating Pill Reply Composer (Image 2 signature!) -->
                <?php if (!$isResolved && (!$clinic || $canTriage)): ?>
                    <div class="consult-composer-dock">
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
                                <label class="sr-only" for="consult-reply-input">Reply message</label>
                                <textarea id="consult-reply-input"
                                          name="body"
                                          rows="1"
                                          maxlength="2000"
                                          required
                                          data-chat-input
                                          placeholder="<?= $clinic ? 'Reply to ' . h($consult['full_name']) . '…' : 'Message the clinic nurse or doctor…' ?>"></textarea>
                                <button type="submit" class="consult-send-circle" aria-label="Send message" title="Send message">→</button>
                            </div>
                            <?php if ($clinic): ?>
                                <div class="consult-composer-opts">
                                    <label class="consult-opt-date">
                                        <span>Follow-up</span>
                                        <input type="date" name="followup_date" value="<?= h($consult['followup_date'] ?? '') ?>">
                                    </label>
                                    <label class="consult-opt-check">
                                        <input type="checkbox" name="next_status" value="waiting_employee">
                                        <span>Wait for employee reply</span>
                                    </label>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endif; ?>
            </section>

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
                                        <input type="text" name="public_note" maxlength="400" placeholder="e.g. Forwarded to the clinic physician for review.">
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
                            <p class="consult-helper">Open a prefilled SOAP visit to record an official clinic examination (updates the chart, activity history, and F023/F010 printouts), or resolve without a visit.</p>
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
                                <button type="submit" class="button secondary">Resolve consultation</button>
                            </form>
                        </section>
                    <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
