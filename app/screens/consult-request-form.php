<?php
/**
 * Employee Consultation Request Form (?page=consult_new & ?page=checkin).
 * Monochrome Architectural Folder-Tab UI matching ?page=consults:
 * - Compact matte-obsidian "01 · Details" notched folder card resolved from signed-in employee record.
 * - Tactile "02 · Reason" notched folder card with obsidian-on-select pill cards, conditional panels,
 *   searchable clinic-reviewed results picker, and clean message inputs.
 * - Expandable "03 · History" notched folder card prefilled from latest APE profile with source attribution,
 *   exclusive None checkboxes, repeatable medication rows, and optional private screening drawer.
 */

$hasOldForm = ($old['form'] ?? '') === 'consult_new';
$formData = $hasOldForm && is_array($old['data'] ?? null) ? $old['data'] : [];
$fieldErrors = $hasOldForm && is_array($old['errors'] ?? null) ? $old['errors'] : [];
$hadRedFlagOnFail = $hasOldForm && !empty($old['had_red_flag']);

$apeDefs = $apeHistoryPrefill['defaults'];
$apeVitals = $apeHistoryPrefill['vitals'];
$apeRaw = $apeHistoryPrefill['raw_notes'];

$valStr = static function (string $key, string $default = '') use ($hasOldForm, $formData): string {
    if ($hasOldForm) {
        return is_string($formData[$key] ?? null) ? trim($formData[$key]) : '';
    }
    return $default;
};
$valArr = static function (string $key, array $default = []) use ($hasOldForm, $formData): array {
    if ($hasOldForm) {
        return is_array($formData[$key] ?? null) ? $formData[$key] : [];
    }
    return $default;
};
$valBool = static function (string $key, bool $default = false) use ($hasOldForm, $formData): bool {
    if ($hasOldForm) {
        return !empty($formData[$key]);
    }
    return $default;
};

$selectedReason = $valStr('reason_code', $preselectedReason);
$reasonOtherVal = $valStr('reason_other');
$selectedOnset = $valStr('onset_window');
$selectedResultKey = $valStr('linked_result_key', $preselectedResultKey);
$savedNote = $valStr('employee_note');
$savedReportedDiag = $valStr('reported_diagnosis');
$selectedSyms = $valArr('symptoms');
$symNoneChecked = $valBool('symptoms_none');

// Relevant health history values (submitted retry values take priority over APE prefill defaults)
$hhConds = $valArr('hh_conditions', $apeDefs['conditions']);
$hhCondsNone = $valBool('hh_conditions_none', $apeDefs['conditions_none']) || in_array('none', $hhConds, true);
$hhCondsOther = $valStr('hh_conditions_other', $apeDefs['conditions_other']);

$hhFam = $valArr('hh_family', $apeDefs['family']);
$hhFamNone = $valBool('hh_family_none', $apeDefs['family_none']) || in_array('none', $hhFam, true);
$hhFamOther = $valStr('hh_family_other', $apeDefs['family_other']);

$hhAllergies = $valArr('hh_allergies', $apeDefs['allergies']);
$hhAllergiesNone = $valBool('hh_allergies_none', $apeDefs['allergies_none']) || in_array('none', $hhAllergies, true);
$hhAllergyMed = $valStr('hh_allergy_medicine', $apeDefs['allergy_medicine']);
$hhAllergyFood = $valStr('hh_allergy_food', $apeDefs['allergy_food']);
$hhAllergyOther = $valStr('hh_allergy_other', $apeDefs['allergy_other']);

$hhMedsTaking = $valStr('hh_meds_taking', $apeDefs['meds_taking']);
$hhMedRows = [];
if ($hasOldForm) {
    $mNames = is_array($formData['hh_med_name'] ?? null) ? $formData['hh_med_name'] : [];
    $mDoses = is_array($formData['hh_med_dose'] ?? null) ? $formData['hh_med_dose'] : [];
    $mFreqs = is_array($formData['hh_med_freq'] ?? null) ? $formData['hh_med_freq'] : [];
    $mCnt = max(count($mNames), count($mDoses), count($mFreqs));
    for ($i = 0; $i < $mCnt; $i++) {
        $hhMedRows[] = [
            'name' => trim((string)($mNames[$i] ?? '')),
            'dose_unit' => trim((string)($mDoses[$i] ?? '')),
            'frequency' => trim((string)($mFreqs[$i] ?? '')),
        ];
    }
} else {
    $hhMedRows = $apeDefs['meds'];
}
if (!$hhMedRows) {
    $hhMedRows = [['name' => '', 'dose_unit' => '', 'frequency' => '']];
}

$hhPastSurgery = $valStr('hh_past_surgery', $apeDefs['past_surgery']);
$hhSurgProc = $valStr('hh_surgery_procedure', $apeDefs['surgery_procedure']);
$hhSurgYear = $valStr('hh_surgery_year', $apeDefs['surgery_year']);

$hhHosp12m = $valStr('hh_hosp_12m', $apeDefs['hosp_12m']);
$hhHospReason = $valStr('hh_hosp_reason', $apeDefs['hosp_reason']);
$hhHospDate = $valStr('hh_hosp_date', $apeDefs['hosp_date']);

$hhSmoking = $valStr('hh_smoking_status', $apeDefs['smoking_status']);
$hhSmokeStart = $valStr('hh_smoke_start_age', $apeDefs['smoke_start_age']);
$hhSmokePerDay = $valStr('hh_smoke_per_day', $apeDefs['smoke_per_day']);
$hhSmokeQuit = $valStr('hh_smoke_quit_age', $apeDefs['smoke_quit_age']);

$hhAlcohol = $valStr('hh_alcohol_status', $apeDefs['alcohol_status']);
$hhAlcBevs = $valArr('hh_alcohol_beverages', $apeDefs['alcohol_beverages']);
$hhAlcOther = $valStr('hh_alcohol_other', $apeDefs['alcohol_other']);
$hhAlcFreq = $valStr('hh_alcohol_freq', $apeDefs['alcohol_freq']);

$hhScrStatus = $hasOldForm && is_array($formData['hh_scr_status'] ?? null) ? $formData['hh_scr_status'] : [];
$hhScrDate = $hasOldForm && is_array($formData['hh_scr_date'] ?? null) ? $formData['hh_scr_date'] : [];
$hhScrFinding = $hasOldForm && is_array($formData['hh_scr_finding'] ?? null) ? $formData['hh_scr_finding'] : [];
$hhReproNote = $valStr('hh_reproductive_note', $apeDefs['reproductive_note']);

$hasHistoryError = false;
foreach (array_keys($fieldErrors) as $ek) {
    if (str_starts_with($ek, 'hh_')) {
        $hasHistoryError = true;
        break;
    }
}
$showUrgentInitial = $hadRedFlagOnFail || ($finding && ($finding['urgency'] ?? '') === 'urgent');
$empSexKey = strtolower(trim((string)($employee['sex'] ?? '')));

$inlineErr = static function (string $key) use ($fieldErrors): void {
    if (!empty($fieldErrors[$key])) {
        ?><p class="field-error" role="alert"><?= h($fieldErrors[$key]) ?></p><?php
    }
};

$cfCurveSvg = '<svg class="cf-tab-curve" viewBox="0 0 38 48" width="38" height="48" preserveAspectRatio="none" aria-hidden="true"><path d="M0,0 C19,0 19,48 38,48 L0,48 Z"/></svg>';
$cfBackSvg = '<svg class="cf-pen-ic" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 5 7.5 10l5 5"/></svg>';
$cfUserSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="6.8" r="3.1"/><path d="M4.2 16.5c1.1-2.8 3.2-4.2 5.8-4.2s4.7 1.4 5.8 4.2"/></svg>';
$cfNoteSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h12M4 10h9M4 14h6"/></svg>';
$cfClipSvg = '<svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4.5" y="3.5" width="11" height="13" rx="2"/><path d="M7.5 7.5h5M7.5 11h5M7.5 14h3"/></svg>';
$cfClockSvg = '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M10 6.5v3.8l2.5 1.4"/></svg>';
$cfSendSvg = '<svg class="cf-pen-ic" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.2 3.2 9.2 11.2"/><path d="m17.2 3.2-5 13.6-2.9-6-6-2.9 13.9-4.7Z"/></svg>';

$empAvatar = !empty($employee['id']) ? employee_avatar_url($db, (int)$employee['id']) : null;
$nameBits = preg_split('/\s+/', trim((string)($employee['full_name'] ?? 'E'))) ?: ['E'];
$empInitials = strtoupper(substr($nameBits[0], 0, 1) . (count($nameBits) > 1 ? substr((string)end($nameBits), 0, 1) : ''));
$missingFields = $apeHistoryPrefill['missing_profile_fields'] ?? [];
?>
<div class="cf-screen cf-req-screen">
    <header class="cf-header cf-req-header">
        <div class="cf-title-col">
            <a class="cf-back-pill" href="<?= h(url($finding ? 'health' : 'consults')) ?>">
                <?= $cfBackSvg ?>
                <span><?= $finding ? 'My health' : 'Consultations' ?></span>
            </a>
            <h1 class="cf-greeting">New <strong>Consultation</strong></h1>
            <p class="cf-sub">Send a health concern, follow-up, or result question to DepEd RO I Clinic.</p>
        </div>

        <!-- Staggered Metadata Capsules (Matching Consultations List Silhouette) -->
        <div class="cf-chips-wrap" aria-label="Consultation context">
            <div class="cf-chips-row">
                <span class="cf-chip is-static">
                    <?= $cfClockSvg ?>
                    <span>Clinic hours review</span>
                </span>
                <span class="cf-chip is-static is-team">
                    <span>Care team: <strong>DepEd RO I</strong></span>
                    <span class="cf-chip-avatars" aria-hidden="true">
                        <span class="cf-mini-av">
                            <?php if ($empAvatar): ?><img src="<?= h($empAvatar) ?>" alt=""><?php else: ?><?= h($empInitials) ?><?php endif; ?>
                        </span>
                        <span class="cf-mini-av is-clinic">RO</span>
                    </span>
                </span>
            </div>
        </div>
    </header>

    <!-- Calm Architectural Clinic-Hours Safety Note (Zero Yellow Alert Box) -->
    <div class="cf-info-strip" role="note">
        <span class="cf-info-orb" aria-hidden="true"><?= $cfClockSvg ?></span>
        <p>
            <strong>Asynchronous clinic inbox.</strong>
            Requests are reviewed during clinic hours and are not monitored in real time. For severe or emergency symptoms, go directly to the DepEd RO I Clinic or nearest emergency room.
        </p>
    </div>

    <!-- Urgent Red-Flag Banner (live on red-flag selection, server retry, urgent vital, or noscript) -->
    <div class="checkin-urgent-banner cf-urgent-card" data-redflag-banner role="alert" <?= $showUrgentInitial ? '' : 'hidden' ?>>
        <div class="checkin-urgent-head">
            <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
            <strong>Urgent medical guidance — do not wait for an online reply</strong>
        </div>
        <p><?= h($urgentPolicy['instructions']) ?></p>
    </div>
    <noscript>
        <div class="checkin-urgent-banner cf-urgent-card" role="alert">
            <div class="checkin-urgent-head"><strong>Urgent symptom notice:</strong></div>
            <p><?= h($urgentPolicy['instructions']) ?></p>
        </div>
    </noscript>

    <form method="post" class="cf-form-stack consult-req-form" data-once-form data-checkin-form data-consult-request-form novalidate>
        <?= form_action('create_consultation', [
            'idempotency_key' => $consultIdemKey,
            'return_page' => $page === 'checkin' ? 'checkin' : 'consult_new',
            'source_kind' => $finding ? (string)$finding['source_kind'] : '',
            'source_record_id' => $finding ? (string)$finding['source_record_id'] : '',
            'source_item_key' => $finding ? (string)$finding['source_item_key'] : '',
        ]) ?>

        <!-- STEP 1 · YOUR DETAILS (Matte Obsidian Notched Folder-Tab Card) -->
        <section class="cf-folder-card is-dark cf-form-card" aria-label="Your details">
            <div class="cf-folder-top">
                <div class="cf-folder-tab">
                    <span class="cf-status-pill"><span>01 · Details</span></span>
                    <span class="cf-prio-orb" aria-hidden="true"><?= $cfUserSvg ?></span>
                </div>
                <?= $cfCurveSvg ?>
                <div class="cf-folder-notch">
                    <a class="cf-notch-link" href="<?= h(url('profile')) ?>">Edit APE profile</a>
                    <span class="cf-notch-av" aria-hidden="true">
                        <?php if ($empAvatar): ?><img src="<?= h($empAvatar) ?>" alt=""><?php else: ?><?= h($empInitials) ?><?php endif; ?>
                    </span>
                </div>
            </div>
            <div class="cf-form-body">
                <dl class="cf-id-grid">
                    <div>
                        <dt>Full name</dt>
                        <dd><strong><?= h($employee['full_name']) ?></strong></dd>
                    </div>
                    <div>
                        <dt>Assigned office</dt>
                        <dd><?= h($employee['office'] ?: 'Not set on profile') ?></dd>
                    </div>
                    <div>
                        <dt>DepEd email</dt>
                        <dd><?= h($user['email']) ?></dd>
                    </div>
                </dl>
                <?php if ($missingFields): ?>
                    <div class="cf-dark-foot-note">
                        <span>
                            Optional profile fields blank (<?= h(implode(', ', $missingFields)) ?>) — you can still send this request now.
                        </span>
                        <a class="cf-foot-pill" href="<?= h(url('profile')) ?>">Update</a>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- STEP 2 · REASON FOR CONSULTATION & DETAILS (Light Stone Notched Folder-Tab Card) -->
        <section class="cf-folder-card cf-form-card" aria-label="Consultation reason and details">
            <div class="cf-folder-top">
                <div class="cf-folder-tab">
                    <span class="cf-status-pill"><span>02 · Reason</span></span>
                    <span class="cf-prio-orb" aria-hidden="true"><?= $cfNoteSvg ?></span>
                </div>
                <?= $cfCurveSvg ?>
                <div class="cf-folder-notch">
                    <span class="cf-notch-meta">Step <strong>2 of 3</strong></span>
                    <span class="cf-notch-av is-ro1" aria-hidden="true">RO</span>
                </div>
            </div>

            <div class="cf-form-body stack">
                <fieldset class="creq-fieldset cf-fieldset">
                    <legend>Why are you contacting the clinic? <span class="req-star" aria-hidden="true">*</span></legend>
                    <?php $inlineErr('reason_code'); ?>
                    <div class="creq-reason-grid cf-reason-grid" role="radiogroup" aria-label="Reason for consultation">
                        <?php foreach (CONSULT_REASONS as $rCode => $rLabel): ?>
                            <label class="creq-radio-card cf-radio-tile<?= $selectedReason === $rCode ? ' is-selected' : '' ?>" data-reason-card>
                                <input type="radio" name="reason_code" value="<?= h($rCode) ?>"
                                       <?= $selectedReason === $rCode ? 'checked' : '' ?>
                                       data-reason-radio required>
                                <span class="cf-radio-dot" aria-hidden="true"></span>
                                <span class="cf-radio-text"><?= h($rLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <!-- Conditional: Other -> required Please specify -->
                    <div class="creq-cond-box cf-cond-surface" data-reason-panel="other" <?= $selectedReason === 'other' ? '' : 'hidden' ?>>
                        <label for="reason-other-input">Please specify <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="reason-other-input" type="text" name="reason_other" maxlength="200"
                               value="<?= h($reasonOtherVal) ?>"
                               placeholder="Briefly state your reason for consultation"
                               data-clear-when-hidden>
                        <?php $inlineErr('reason_other'); ?>
                    </div>

                    <!-- Conditional: Symptoms -> optional When did it start? + optional urgent symptom screen -->
                    <div class="creq-cond-box cf-cond-surface stack" data-reason-panel="symptoms" <?= $selectedReason === 'symptoms' ? '' : 'hidden' ?>>
                        <div>
                            <span class="creq-sublabel">When did it start? <span class="opt-tag">(optional)</span></span>
                            <div class="creq-pill-row cf-pill-group" role="radiogroup" aria-label="When did it start?">
                                <?php foreach (CONSULT_ONSET_OPTIONS as $oCode => $oLabel): ?>
                                    <label class="creq-pill-opt cf-pill-choice<?= $selectedOnset === $oCode ? ' is-selected' : '' ?>">
                                        <input type="radio" name="onset_window" value="<?= h($oCode) ?>"
                                               <?= $selectedOnset === $oCode ? 'checked' : '' ?>
                                               data-clear-when-hidden>
                                        <span><?= h($oLabel) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="creq-sub-group" data-exclusive-group>
                            <span class="creq-sublabel">Are you experiencing any urgent warning signs? <span class="opt-tag">(optional)</span></span>
                            <?php $inlineErr('symptoms'); ?>
                            <div class="checkin-chip-grid cf-check-pills">
                                <?php foreach ($checkinSymptoms as $sym): ?>
                                    <label class="checkin-choice cf-check-pill <?= $sym['red_flag'] ? 'is-redflag-choice' : '' ?>">
                                        <input type="checkbox" name="symptoms[]" value="<?= h($sym['code']) ?>"
                                               <?= in_array($sym['code'], $selectedSyms, true) ? 'checked' : '' ?>
                                               <?= $sym['red_flag'] ? 'data-redflag="1"' : '' ?>
                                               data-exclusive-item>
                                        <span><?= h($sym['label']) ?><?php if ($sym['red_flag']): ?> <em class="redflag-tag">Urgent</em><?php endif; ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <label class="checkin-choice cf-check-pill is-none-choice">
                                    <input type="checkbox" name="symptoms_none" value="1"
                                           <?= $symNoneChecked ? 'checked' : '' ?>
                                           data-exclusive-none>
                                    <span>None of these</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Conditional: Discuss a lab result or vital sign -> Searchable Picker -->
                    <div class="creq-cond-box cf-cond-surface stack" data-reason-panel="discuss_result" <?= $selectedReason === 'discuss_result' ? '' : 'hidden' ?>>
                        <?php if ($finding): ?>
                            <div class="creq-attached-finding cf-attached-pill-card">
                                <div class="creq-attached-head">
                                    <span class="cf-mini-kicker">Attached result from My health</span>
                                    <?php finding_badge($finding); ?>
                                </div>
                                <div class="creq-attached-body">
                                    <strong><?= h($finding['metric_name']) ?></strong>
                                    <span class="numeric"><?= h(trim($finding['value_raw'] . ' ' . $finding['unit'])) ?></span>
                                    <small><?= h($finding['measured_at'] ? display_date($finding['measured_at']) : 'Date missing') ?><?= !empty($finding['laboratory']) ? ' · ' . h($finding['laboratory']) : '' ?></small>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="creq-result-picker" data-result-picker>
                            <div class="creq-picker-top">
                                <label for="consult-result-search">Select a clinic-reviewed result <span class="opt-tag">(optional — your own reviewed results only)</span></label>
                                <?php $inlineErr('linked_result_key'); ?>
                                <?php if ($reviewableResults): ?>
                                    <div class="search-input creq-picker-search cf-search-pill">
                                        <?php ui_icon('search'); ?>
                                        <input id="consult-result-search" type="search" placeholder="Search by test name, value, lab, or date…" data-result-search autocomplete="off">
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($reviewableResults): ?>
                                <div class="creq-result-list cf-res-list" role="radiogroup" aria-label="Your clinic-reviewed results">
                                    <label class="creq-result-opt cf-res-tile is-none<?= $selectedResultKey === '' ? ' is-selected' : '' ?>" data-result-item data-search-haystack="none general no specific result">
                                        <input type="radio" name="linked_result_key" value="" <?= $selectedResultKey === '' ? 'checked' : '' ?>>
                                        <span class="creq-res-copy">
                                            <strong>No specific result selected</strong>
                                            <small>Ask a general question about your labs or vitals</small>
                                        </span>
                                    </label>
                                    <?php foreach ($reviewableResults as $res):
                                        $isPicked = $selectedResultKey === $res['choice_key'];
                                    ?>
                                        <label class="creq-result-opt cf-res-tile<?= $isPicked ? ' is-selected' : '' ?>"
                                               data-result-item
                                               data-search-haystack="<?= h($res['search_text']) ?>">
                                            <input type="radio" name="linked_result_key" value="<?= h($res['choice_key']) ?>" <?= $isPicked ? 'checked' : '' ?>>
                                            <span class="creq-res-copy">
                                                <strong><?= h($res['metric_name']) ?> · <span class="numeric"><?= h($res['value_display']) ?></span></strong>
                                                <small><?= h($res['date_label']) ?> · <?= h($res['source_label']) ?></small>
                                            </span>
                                            <span class="creq-res-panel"><?= h($res['panel']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <p class="creq-picker-empty" data-result-empty hidden>No clinic-reviewed results match that search.</p>
                            <?php else: ?>
                                <p class="creq-muted-note">You have no clinic-reviewed laboratory results or vitals recorded yet. You can still describe your question below or <a class="text-link" href="<?= h(url('intake')) ?>">upload a report</a>.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </fieldset>

                <!-- Open Question -->
                <div class="creq-field cf-field">
                    <div class="vd-field-head">
                        <label for="consult-note-input">What would you like the clinic to know? <?= $finding ? '<span class="opt-tag">(optional)</span>' : '<span class="req-star" aria-hidden="true">*</span>' ?></label>
                    </div>
                    <?php voice_dictation_toolbar('consult-note-input', 'Dictate your symptoms or message'); ?>
                    <textarea id="consult-note-input" name="employee_note" rows="4" maxlength="1500"
                              placeholder="Describe your symptoms, questions, recent readings, or what kind of guidance you need from the clinic."
                              <?= $finding ? '' : 'required' ?>><?= h($savedNote) ?></textarea>
                    <?php $inlineErr('employee_note'); ?>
                </div>

                <!-- Optional Previously Diagnosed Condition -->
                <div class="creq-field cf-field">
                    <label for="consult-reported-diag">Previously diagnosed condition <span class="opt-tag">(optional)</span></label>
                    <input id="consult-reported-diag" type="text" name="reported_diagnosis" maxlength="300"
                           value="<?= h($savedReportedDiag) ?>"
                           placeholder="e.g., Diagnosed with migraine or hypertension by an outside physician">
                    <small class="creq-hint">If an outside physician gave you a diagnosis related to this concern, enter it here. Clinic staff see it labeled <strong>Employee-reported</strong>.</small>
                    <?php $inlineErr('reported_diagnosis'); ?>
                </div>
            </div>
        </section>

        <!-- STEP 3 · EXPANDABLE RELEVANT HEALTH HISTORY (Curved Notched Folder-Tab Drawer) -->
        <details class="cf-folder-card cf-form-card cf-history-folder" <?= $hasHistoryError ? 'open' : '' ?>>
            <summary class="cf-history-summary">
                <div class="cf-folder-top">
                    <div class="cf-folder-tab">
                        <span class="cf-status-pill"><span>03 · History</span></span>
                        <span class="cf-prio-orb" aria-hidden="true"><?= $cfClipSvg ?></span>
                    </div>
                    <?= $cfCurveSvg ?>
                    <div class="cf-folder-notch">
                        <span class="cf-notch-meta"><strong><?= $apeHistoryPrefill['has_ape'] ? 'APE linked' : 'Optional' ?></strong></span>
                        <span class="cf-notch-plus" aria-hidden="true">+</span>
                    </div>
                </div>
                <div class="cf-folder-body cf-hist-head-body">
                    <span class="cf-body-orb" aria-hidden="true"><?php ui_icon('history', 'cf-body-svg'); ?></span>
                    <div class="cf-body-main">
                        <div class="cf-body-head">
                            <strong>Relevant health history</strong>
                            <span class="cf-more-dots" aria-hidden="true">•••</span>
                        </div>
                        <div class="cf-prog-track" aria-hidden="true">
                            <span class="cf-prog-fill <?= $apeHistoryPrefill['has_ape'] ? 'is-stage-2' : 'is-stage-0' ?>"></span>
                        </div>
                        <div class="cf-body-foot">
                            <span>
                                <?php if ($apeHistoryPrefill['has_ape']): ?>
                                    Prefilled from <?= h($apeHistoryPrefill['source_label']) ?><?= $apeHistoryPrefill['source_date'] ? ' · ' . h(display_date($apeHistoryPrefill['source_date'])) : '' ?> — tap to review or adjust
                                <?php else: ?>
                                    Tap to add conditions, allergies, medications, or lifestyle context
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </summary>

            <div class="cf-form-body cf-hist-drawer-body stack">
                <div class="cf-ape-strip">
                    <span>
                        <?php if ($apeHistoryPrefill['has_ape']): ?>
                            <strong>Source:</strong> <?= h($apeHistoryPrefill['source_label']) ?><?= $apeHistoryPrefill['source_date'] ? ' (' . h(display_date($apeHistoryPrefill['source_date'])) . ')' : '' ?>.
                        <?php else: ?>
                            <strong>No APE health profile on file yet.</strong>
                        <?php endif; ?>
                        Edits below are stored with <strong>this consultation only</strong>.
                    </span>
                    <a class="cf-mini-pill-link" href="<?= h(url('profile')) ?>">Edit APE</a>
                </div>

                <!-- 3A. Current Conditions -->
                <fieldset class="creq-hh-group cf-hh-card" data-exclusive-group>
                    <legend>Current conditions</legend>
                    <?php if ($apeRaw['conditions_reported'] !== ''): ?>
                        <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['conditions_reported']) ?>”</small>
                    <?php endif; ?>
                    <?php $inlineErr('hh_conditions'); ?>
                    <div class="creq-check-grid cf-check-pills">
                        <?php foreach (HH_CURRENT_CONDITIONS as $cKey => $cLabel): ?>
                            <label class="checkin-choice cf-check-pill">
                                <input type="checkbox" name="hh_conditions[]" value="<?= h($cKey) ?>"
                                       <?= !$hhCondsNone && in_array($cKey, $hhConds, true) ? 'checked' : '' ?>
                                       data-exclusive-item>
                                <span><?= h($cLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkin-choice cf-check-pill is-none-choice">
                            <input type="checkbox" name="hh_conditions_none" value="1"
                                   <?= $hhCondsNone ? 'checked' : '' ?>
                                   data-exclusive-none>
                            <span>None</span>
                        </label>
                        <label class="checkin-choice cf-check-pill">
                            <input type="checkbox" name="hh_conditions[]" value="other"
                                   <?= !$hhCondsNone && in_array('other', $hhConds, true) ? 'checked' : '' ?>
                                   data-exclusive-item data-toggle-target="hh-cond-other-wrap">
                            <span>Other</span>
                        </label>
                    </div>
                    <div class="creq-other-wrap" id="hh-cond-other-wrap" <?= (!$hhCondsNone && in_array('other', $hhConds, true)) ? '' : 'hidden' ?>>
                        <label for="hh-cond-other-input">Please specify other condition(s) <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="hh-cond-other-input" type="text" name="hh_conditions_other" maxlength="200"
                               value="<?= h($hhCondsOther) ?>" placeholder="Specify condition" data-clear-when-hidden>
                        <?php $inlineErr('hh_conditions_other'); ?>
                    </div>
                </fieldset>

                <!-- 3B. Family Illness History -->
                <fieldset class="creq-hh-group cf-hh-card" data-exclusive-group>
                    <legend>Family illness history</legend>
                    <?php if ($apeRaw['family_history'] !== ''): ?>
                        <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['family_history']) ?>”</small>
                    <?php endif; ?>
                    <?php $inlineErr('hh_family'); ?>
                    <div class="creq-check-grid cf-check-pills">
                        <?php foreach (HH_FAMILY_HISTORY as $fKey => $fLabel): ?>
                            <label class="checkin-choice cf-check-pill">
                                <input type="checkbox" name="hh_family[]" value="<?= h($fKey) ?>"
                                       <?= !$hhFamNone && in_array($fKey, $hhFam, true) ? 'checked' : '' ?>
                                       data-exclusive-item>
                                <span><?= h($fLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkin-choice cf-check-pill is-none-choice">
                            <input type="checkbox" name="hh_family_none" value="1"
                                   <?= $hhFamNone ? 'checked' : '' ?>
                                   data-exclusive-none>
                            <span>None</span>
                        </label>
                        <label class="checkin-choice cf-check-pill">
                            <input type="checkbox" name="hh_family[]" value="other"
                                   <?= !$hhFamNone && in_array('other', $hhFam, true) ? 'checked' : '' ?>
                                   data-exclusive-item data-toggle-target="hh-fam-other-wrap">
                            <span>Other</span>
                        </label>
                    </div>
                    <div class="creq-other-wrap" id="hh-fam-other-wrap" <?= (!$hhFamNone && in_array('other', $hhFam, true)) ? '' : 'hidden' ?>>
                        <label for="hh-fam-other-input">Please specify other family illness <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="hh-fam-other-input" type="text" name="hh_family_other" maxlength="200"
                               value="<?= h($hhFamOther) ?>" placeholder="Specify family illness" data-clear-when-hidden>
                        <?php $inlineErr('hh_family_other'); ?>
                    </div>
                </fieldset>

                <!-- 3C. Allergies -->
                <fieldset class="creq-hh-group cf-hh-card" data-exclusive-group>
                    <legend>Allergies</legend>
                    <?php if ($apeRaw['allergies'] !== ''): ?>
                        <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['allergies']) ?>”</small>
                    <?php endif; ?>
                    <?php $inlineErr('hh_allergies'); ?>
                    <div class="creq-check-grid is-four cf-check-pills">
                        <label class="checkin-choice cf-check-pill">
                            <input type="checkbox" name="hh_allergies[]" value="medicine"
                                   <?= !$hhAllergiesNone && in_array('medicine', $hhAllergies, true) ? 'checked' : '' ?>
                                   data-exclusive-item data-toggle-target="hh-allergy-med-wrap">
                            <span>Medicine</span>
                        </label>
                        <label class="checkin-choice cf-check-pill">
                            <input type="checkbox" name="hh_allergies[]" value="food"
                                   <?= !$hhAllergiesNone && in_array('food', $hhAllergies, true) ? 'checked' : '' ?>
                                   data-exclusive-item data-toggle-target="hh-allergy-food-wrap">
                            <span>Food</span>
                        </label>
                        <label class="checkin-choice cf-check-pill is-none-choice">
                            <input type="checkbox" name="hh_allergies_none" value="1"
                                   <?= $hhAllergiesNone ? 'checked' : '' ?>
                                   data-exclusive-none>
                            <span>None</span>
                        </label>
                        <label class="checkin-choice cf-check-pill">
                            <input type="checkbox" name="hh_allergies[]" value="other"
                                   <?= !$hhAllergiesNone && in_array('other', $hhAllergies, true) ? 'checked' : '' ?>
                                   data-exclusive-item data-toggle-target="hh-allergy-other-wrap">
                            <span>Other</span>
                        </label>
                    </div>
                    <div class="creq-other-wrap" id="hh-allergy-med-wrap" <?= (!$hhAllergiesNone && in_array('medicine', $hhAllergies, true)) ? '' : 'hidden' ?>>
                        <label for="hh-allergy-med-input">Specify medicine allergy <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="hh-allergy-med-input" type="text" name="hh_allergy_medicine" maxlength="200"
                               value="<?= h($hhAllergyMed) ?>" placeholder="e.g., Penicillin, Ibuprofen, Aspirin" data-clear-when-hidden>
                        <?php $inlineErr('hh_allergy_medicine'); ?>
                    </div>
                    <div class="creq-other-wrap" id="hh-allergy-food-wrap" <?= (!$hhAllergiesNone && in_array('food', $hhAllergies, true)) ? '' : 'hidden' ?>>
                        <label for="hh-allergy-food-input">Specify food allergy <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="hh-allergy-food-input" type="text" name="hh_allergy_food" maxlength="200"
                               value="<?= h($hhAllergyFood) ?>" placeholder="e.g., Shrimp, peanuts, shellfish" data-clear-when-hidden>
                        <?php $inlineErr('hh_allergy_food'); ?>
                    </div>
                    <div class="creq-other-wrap" id="hh-allergy-other-wrap" <?= (!$hhAllergiesNone && in_array('other', $hhAllergies, true)) ? '' : 'hidden' ?>>
                        <label for="hh-allergy-other-input">Specify other allergy trigger <span class="req-star" aria-hidden="true">*</span></label>
                        <input id="hh-allergy-other-input" type="text" name="hh_allergy_other" maxlength="200"
                               value="<?= h($hhAllergyOther) ?>" placeholder="e.g., Pollen, dust mites, latex" data-clear-when-hidden>
                        <?php $inlineErr('hh_allergy_other'); ?>
                    </div>
                </fieldset>

                <!-- 3D. Current Medications -->
                <fieldset class="creq-hh-group cf-hh-card" data-yesno-group="hh-meds-panel">
                    <legend>Current medications</legend>
                    <?php if ($apeRaw['medications'] !== ''): ?>
                        <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['medications']) ?>”</small>
                    <?php endif; ?>
                    <div class="creq-pill-row cf-pill-group" role="radiogroup" aria-label="Taking current medications?">
                        <label class="creq-pill-opt cf-pill-choice<?= $hhMedsTaking === 'no' ? ' is-selected' : '' ?>">
                            <input type="radio" name="hh_meds_taking" value="no" <?= $hhMedsTaking === 'no' ? 'checked' : '' ?> data-yesno-radio>
                            <span>No</span>
                        </label>
                        <label class="creq-pill-opt cf-pill-choice<?= $hhMedsTaking === 'yes' ? ' is-selected' : '' ?>">
                            <input type="radio" name="hh_meds_taking" value="yes" <?= $hhMedsTaking === 'yes' ? 'checked' : '' ?> data-yesno-radio>
                            <span>Yes</span>
                        </label>
                    </div>
                    <?php $inlineErr('hh_meds'); ?>
                    <div class="creq-med-panel" id="hh-meds-panel" data-med-repeater <?= $hhMedsTaking === 'yes' ? '' : 'hidden' ?>>
                        <div class="creq-med-rows" data-med-rows>
                            <?php foreach ($hhMedRows as $mr): ?>
                                <div class="creq-med-row" data-med-row>
                                    <label>Medicine name
                                        <input type="text" name="hh_med_name[]" maxlength="120" value="<?= h($mr['name']) ?>" placeholder="e.g., Losartan" data-clear-when-hidden>
                                    </label>
                                    <label>Dose and unit
                                        <input type="text" name="hh_med_dose[]" maxlength="80" value="<?= h($mr['dose_unit']) ?>" placeholder="e.g., 50 mg" data-clear-when-hidden>
                                    </label>
                                    <label>Frequency
                                        <input type="text" name="hh_med_freq[]" maxlength="80" value="<?= h($mr['frequency']) ?>" placeholder="e.g., Once daily" data-clear-when-hidden>
                                    </label>
                                    <button type="button" class="quiet creq-med-remove" data-med-remove aria-label="Remove medication row">×</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <template data-med-template>
                            <div class="creq-med-row" data-med-row>
                                <label>Medicine name
                                    <input type="text" name="hh_med_name[]" maxlength="120" placeholder="e.g., Losartan" data-clear-when-hidden>
                                </label>
                                <label>Dose and unit
                                    <input type="text" name="hh_med_dose[]" maxlength="80" placeholder="e.g., 50 mg" data-clear-when-hidden>
                                </label>
                                <label>Frequency
                                    <input type="text" name="hh_med_freq[]" maxlength="80" placeholder="e.g., Once daily" data-clear-when-hidden>
                                </label>
                                <button type="button" class="quiet creq-med-remove" data-med-remove aria-label="Remove medication row">×</button>
                            </div>
                        </template>
                        <button type="button" class="cf-outline-cta is-sm creq-add-med-btn" data-med-add>+ Add medication</button>
                    </div>
                </fieldset>

                <!-- 3E. Past Surgery & Hospitalization -->
                <div class="creq-two-col">
                    <fieldset class="creq-hh-group cf-hh-card" data-yesno-group="hh-surgery-panel">
                        <legend>Past surgery</legend>
                        <?php if ($apeRaw['surgery_hospitalization'] !== ''): ?>
                            <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['surgery_hospitalization']) ?>”</small>
                        <?php endif; ?>
                        <div class="creq-pill-row cf-pill-group" role="radiogroup" aria-label="Have you had past surgery?">
                            <label class="creq-pill-opt cf-pill-choice<?= $hhPastSurgery === 'no' ? ' is-selected' : '' ?>">
                                <input type="radio" name="hh_past_surgery" value="no" <?= $hhPastSurgery === 'no' ? 'checked' : '' ?> data-yesno-radio>
                                <span>No</span>
                            </label>
                            <label class="creq-pill-opt cf-pill-choice<?= $hhPastSurgery === 'yes' ? ' is-selected' : '' ?>">
                                <input type="radio" name="hh_past_surgery" value="yes" <?= $hhPastSurgery === 'yes' ? 'checked' : '' ?> data-yesno-radio>
                                <span>Yes</span>
                            </label>
                        </div>
                        <div class="creq-other-wrap stack" id="hh-surgery-panel" <?= $hhPastSurgery === 'yes' ? '' : 'hidden' ?>>
                            <label>Procedure <span class="req-star" aria-hidden="true">*</span>
                                <input type="text" name="hh_surgery_procedure" maxlength="200" value="<?= h($hhSurgProc) ?>" placeholder="e.g., Appendectomy" data-clear-when-hidden>
                            </label>
                            <?php $inlineErr('hh_surgery_procedure'); ?>
                            <label>Year
                                <input type="number" name="hh_surgery_year" min="1900" max="<?= (int)date('Y') ?>" value="<?= h($hhSurgYear) ?>" placeholder="e.g., 2021" data-clear-when-hidden>
                            </label>
                            <?php $inlineErr('hh_surgery_year'); ?>
                        </div>
                    </fieldset>

                    <fieldset class="creq-hh-group cf-hh-card" data-yesno-group="hh-hosp-panel">
                        <legend>Hospitalization in last 12 months</legend>
                        <div class="creq-pill-row cf-pill-group" role="radiogroup" aria-label="Hospitalized in the last 12 months?">
                            <label class="creq-pill-opt cf-pill-choice<?= $hhHosp12m === 'no' ? ' is-selected' : '' ?>">
                                <input type="radio" name="hh_hosp_12m" value="no" <?= $hhHosp12m === 'no' ? 'checked' : '' ?> data-yesno-radio>
                                <span>No</span>
                            </label>
                            <label class="creq-pill-opt cf-pill-choice<?= $hhHosp12m === 'yes' ? ' is-selected' : '' ?>">
                                <input type="radio" name="hh_hosp_12m" value="yes" <?= $hhHosp12m === 'yes' ? 'checked' : '' ?> data-yesno-radio>
                                <span>Yes</span>
                            </label>
                        </div>
                        <div class="creq-other-wrap stack" id="hh-hosp-panel" <?= $hhHosp12m === 'yes' ? '' : 'hidden' ?>>
                            <label>Reason <span class="req-star" aria-hidden="true">*</span>
                                <input type="text" name="hh_hosp_reason" maxlength="240" value="<?= h($hhHospReason) ?>" placeholder="Reason for admission" data-clear-when-hidden>
                            </label>
                            <?php $inlineErr('hh_hosp_reason'); ?>
                            <label>Date
                                <input type="date" name="hh_hosp_date" value="<?= h($hhHospDate) ?>" data-clear-when-hidden>
                            </label>
                            <?php $inlineErr('hh_hosp_date'); ?>
                        </div>
                    </fieldset>
                </div>

                <!-- 3F. Smoking & Alcohol History -->
                <div class="creq-two-col">
                    <fieldset class="creq-hh-group cf-hh-card" data-smoking-scope>
                        <legend>Smoking history</legend>
                        <?php if ($apeRaw['lifestyle'] !== ''): ?>
                            <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['lifestyle']) ?>”</small>
                        <?php endif; ?>
                        <label>Smoking status
                            <select name="hh_smoking_status" data-smoking-select>
                                <?php foreach (HH_SMOKING_OPTIONS as $sKey => $sLabel): ?>
                                    <option value="<?= h($sKey) ?>" <?= $hhSmoking === $sKey ? 'selected' : '' ?>><?= h($sLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="creq-other-wrap field-grid" data-smoking-details <?= in_array($hhSmoking, ['current', 'former'], true) ? '' : 'hidden' ?>>
                            <label>Age started
                                <input type="number" name="hh_smoke_start_age" min="5" max="100" value="<?= h($hhSmokeStart) ?>" placeholder="Age" data-clear-when-hidden>
                                <?php $inlineErr('hh_smoke_start_age'); ?>
                            </label>
                            <label>Cigarettes per day
                                <input type="number" name="hh_smoke_per_day" min="0" max="200" value="<?= h($hhSmokePerDay) ?>" placeholder="Count" data-clear-when-hidden>
                                <?php $inlineErr('hh_smoke_per_day'); ?>
                            </label>
                            <label data-smoking-quit <?= $hhSmoking === 'former' ? '' : 'hidden' ?>>Age quit
                                <input type="number" name="hh_smoke_quit_age" min="5" max="100" value="<?= h($hhSmokeQuit) ?>" placeholder="Age" data-clear-when-hidden>
                                <?php $inlineErr('hh_smoke_quit_age'); ?>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset class="creq-hh-group cf-hh-card" data-alcohol-scope>
                        <legend>Alcohol history</legend>
                        <label>Alcohol use
                            <select name="hh_alcohol_status" data-alcohol-select>
                                <?php foreach (HH_ALCOHOL_OPTIONS as $aKey => $aLabel): ?>
                                    <option value="<?= h($aKey) ?>" <?= $hhAlcohol === $aKey ? 'selected' : '' ?>><?= h($aLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="creq-other-wrap stack" data-alcohol-details <?= in_array($hhAlcohol, ['occasional', 'regular'], true) ? '' : 'hidden' ?>>
                            <div>
                                <span class="creq-sublabel">Usual beverage(s)</span>
                                <div class="creq-check-grid is-two cf-check-pills">
                                    <?php foreach (HH_ALCOHOL_BEVERAGES as $bKey => $bLabel): ?>
                                        <label class="checkin-choice cf-check-pill">
                                            <input type="checkbox" name="hh_alcohol_beverages[]" value="<?= h($bKey) ?>"
                                                   <?= in_array($bKey, $hhAlcBevs, true) ? 'checked' : '' ?>
                                                   data-clear-when-hidden>
                                            <span><?= h($bLabel) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                    <label class="checkin-choice cf-check-pill">
                                        <input type="checkbox" name="hh_alcohol_beverages[]" value="other"
                                               <?= in_array('other', $hhAlcBevs, true) ? 'checked' : '' ?>
                                               data-toggle-target="hh-alc-other-wrap" data-clear-when-hidden>
                                        <span>Other</span>
                                    </label>
                                </div>
                            </div>
                            <div class="creq-other-wrap" id="hh-alc-other-wrap" <?= in_array('other', $hhAlcBevs, true) ? '' : 'hidden' ?>>
                                <label for="hh-alc-other-input">Specify other beverage <span class="req-star" aria-hidden="true">*</span></label>
                                <input id="hh-alc-other-input" type="text" name="hh_alcohol_other" maxlength="120"
                                       value="<?= h($hhAlcOther) ?>" placeholder="e.g., Basi, lambanog, cider" data-clear-when-hidden>
                                <?php $inlineErr('hh_alcohol_other'); ?>
                            </div>
                            <label>Frequency
                                <select name="hh_alcohol_freq" data-clear-when-hidden>
                                    <option value="">Select frequency (optional)</option>
                                    <?php foreach (HH_ALCOHOL_FREQUENCIES as $frKey => $frLabel): ?>
                                        <option value="<?= h($frKey) ?>" <?= $hhAlcFreq === $frKey ? 'selected' : '' ?>><?= h($frLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                    </fieldset>
                </div>

                <!-- 3G. Assessment & Screening History -->
                <fieldset class="creq-hh-group cf-hh-card">
                    <legend>Assessment &amp; screening history</legend>
                    <?php if ($apeHistoryPrefill['has_ape']): ?>
                        <small class="creq-ape-src">Measurements pulled from <?= h($apeHistoryPrefill['source_label']) ?><?= $apeVitals['assessment_date'] ? ' · Assessment date ' . h(display_date($apeVitals['assessment_date'])) : '' ?></small>
                        <dl class="creq-vitals-strip cf-vitals-grid">
                            <div><dt>Date</dt><dd><?= h($apeVitals['assessment_date'] ? display_date($apeVitals['assessment_date']) : '—') ?></dd></div>
                            <div><dt>Blood pressure</dt><dd class="numeric"><?= h($apeVitals['bp_display'] ?: '—') ?></dd></div>
                            <div><dt>Pulse</dt><dd class="numeric"><?= $apeVitals['pulse'] !== null ? h($apeVitals['pulse'] . ' bpm') : '—' ?></dd></div>
                            <div><dt>Weight</dt><dd class="numeric"><?= $apeVitals['weight_kg'] !== '' ? h($apeVitals['weight_kg'] . ' kg') : '—' ?></dd></div>
                            <div><dt>Height</dt><dd class="numeric"><?= $apeVitals['height_m'] !== '' ? h($apeVitals['height_m'] . ' m') : '—' ?></dd></div>
                            <div><dt>BMI</dt><dd class="numeric"><?= $apeVitals['bmi'] !== '' ? h($apeVitals['bmi'] . ' kg/m²') : '—' ?></dd></div>
                            <div><dt>Blood type</dt><dd><?= h($apeVitals['blood_type'] ?: '—') ?></dd></div>
                        </dl>
                    <?php else: ?>
                        <p class="creq-muted-note">No APE measurements recorded yet. Record baseline vitals on your <a class="text-link" href="<?= h(url('profile')) ?>">APE health profile</a>.</p>
                    <?php endif; ?>

                    <details class="creq-private-drawer cf-priv-drawer">
                        <summary>Optional · Private reproductive &amp; screening history <span class="opt-tag">(clinic staff only)</span></summary>
                        <div class="creq-private-body stack">
                            <?php if ($apeRaw['screening_history'] !== ''): ?>
                                <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['screening_history']) ?>”</small>
                            <?php endif; ?>
                            <?php foreach (HH_SCREENINGS as $scrKey => $scrMeta):
                                if ($scrMeta['sex'] === 'female' && $empSexKey === 'male') continue;
                                if ($scrMeta['sex'] === 'male' && $empSexKey === 'female') continue;
                                $scrSt = (string)($hhScrStatus[$scrKey] ?? '');
                                $scrDt = (string)($hhScrDate[$scrKey] ?? '');
                                $scrFn = (string)($hhScrFinding[$scrKey] ?? '');
                            ?>
                                <div class="creq-scr-row" data-screening-row>
                                    <div class="creq-scr-head">
                                        <strong><?= h($scrMeta['label']) ?></strong>
                                        <div class="creq-pill-row is-compact cf-pill-group" role="radiogroup" aria-label="<?= h($scrMeta['label']) ?>">
                                            <label class="creq-pill-opt cf-pill-choice<?= $scrSt !== 'done' ? ' is-selected' : '' ?>">
                                                <input type="radio" name="hh_scr_status[<?= h($scrKey) ?>]" value="not_done" <?= $scrSt !== 'done' ? 'checked' : '' ?> data-scr-radio>
                                                <span>Not done / N/A</span>
                                            </label>
                                            <label class="creq-pill-opt cf-pill-choice<?= $scrSt === 'done' ? ' is-selected' : '' ?>">
                                                <input type="radio" name="hh_scr_status[<?= h($scrKey) ?>]" value="done" <?= $scrSt === 'done' ? 'checked' : '' ?> data-scr-radio>
                                                <span>Done</span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="creq-scr-fields field-grid" data-scr-fields <?= $scrSt === 'done' ? '' : 'hidden' ?>>
                                        <label>Date
                                            <input type="date" name="hh_scr_date[<?= h($scrKey) ?>]" value="<?= h($scrDt) ?>" data-clear-when-hidden>
                                        </label>
                                        <label>Findings / result
                                            <input type="text" name="hh_scr_finding[<?= h($scrKey) ?>]" maxlength="240" value="<?= h($scrFn) ?>" placeholder="e.g., Normal / findings noted" data-clear-when-hidden>
                                        </label>
                                    </div>
                                    <?php $inlineErr('hh_scr_' . $scrKey); ?>
                                </div>
                            <?php endforeach; ?>

                            <?php if ($empSexKey !== 'male'): ?>
                                <label>Optional reproductive history note <span class="opt-tag">(e.g., LMP or pregnancy status if relevant to this visit)</span>
                                    <input type="text" name="hh_reproductive_note" maxlength="400" value="<?= h($hhReproNote) ?>" placeholder="Leave blank if not applicable">
                                </label>
                            <?php endif; ?>
                        </div>
                    </details>
                </fieldset>
            </div>
        </details>

        <!-- Primary Action Bar -->
        <div class="cf-submit-bar">
            <button type="submit" class="cf-primary-cta">
                <span>Send to clinic</span>
                <?= $cfSendSvg ?>
            </button>
            <a class="cf-outline-cta" href="<?= h(url($finding ? 'health' : 'consults')) ?>">Cancel</a>
        </div>
    </form>
</div>
