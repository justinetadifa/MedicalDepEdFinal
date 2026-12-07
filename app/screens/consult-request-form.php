<?php
/**
 * Employee Consultation Request Form (?page=consult_new & ?page=checkin).
 * - Compact read-only "Your details" summary resolved from signed-in employee record.
 * - Single-choice Reason for consultation with conditional Other, Onset, and searchable reviewed-results picker.
 * - Open question ("What would you like the clinic to know?") + optional Employee-reported prior diagnosis.
 * - Expandable "Relevant health history" prefilled from latest APE profile with source & date attribution,
 *   exclusive None checkboxes, required/auto-cleared Other fields, repeatable medication rows, and optional
 *   private reproductive & screening history.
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
?>
<a class="text-link" href="<?= h(url($finding ? 'health' : 'consults')) ?>">← <?= $finding ? 'Back to My health' : 'Back to My consultations' ?></a>

<div class="page-heading consult-req-heading">
    <div>
        <h1>Request consultation</h1>
        <p>Send a health concern, follow-up, or result question to the DepEd RO I Clinic.</p>
    </div>
</div>

<!-- Asynchronous Clinic Inbox Safety Notice -->
<div class="notice warn checkin-async-notice" role="note">
    <strong>Asynchronous clinic inbox:</strong> Requests are reviewed during clinic hours and are not monitored in real time.
    For severe or emergency symptoms, go directly to the DepEd RO I Clinic or nearest emergency room.
</div>

<!-- Urgent Red-Flag Banner (live on red-flag selection, server retry, urgent vital, or noscript) -->
<div class="checkin-urgent-banner" data-redflag-banner role="alert" <?= $showUrgentInitial ? '' : 'hidden' ?>>
    <div class="checkin-urgent-head">
        <?php ui_icon('alert', 'checkin-urgent-ic'); ?>
        <strong>Urgent medical guidance — do not wait for an online reply</strong>
    </div>
    <p><?= h($urgentPolicy['instructions']) ?></p>
</div>
<noscript>
    <div class="checkin-urgent-banner" role="alert">
        <div class="checkin-urgent-head"><strong>Urgent symptom notice:</strong></div>
        <p><?= h($urgentPolicy['instructions']) ?></p>
    </div>
</noscript>

<form method="post" class="stack consult-req-form" data-once-form data-checkin-form data-consult-request-form novalidate>
    <?= form_action('create_consultation', [
        'idempotency_key' => $consultIdemKey,
        'return_page' => $page === 'checkin' ? 'checkin' : 'consult_new',
        'source_kind' => $finding ? (string)$finding['source_kind'] : '',
        'source_record_id' => $finding ? (string)$finding['source_record_id'] : '',
        'source_item_key' => $finding ? (string)$finding['source_item_key'] : '',
    ]) ?>

    <!-- 1. YOUR DETAILS (compact read-only summary resolved on server) -->
    <section class="card panel consult-req-card" aria-label="Your details">
        <div class="creq-sec-head">
            <span class="checkin-kicker">Step 1 · Your details</span>
            <a class="text-link creq-profile-link" href="<?= h(url('profile')) ?>">Update APE profile →</a>
        </div>
        <dl class="creq-identity-grid">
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
        <?php if (!empty($apeHistoryPrefill['missing_profile_fields'])): ?>
            <p class="creq-missing-note">
                Some profile details are still blank (<?= h(implode(', ', $apeHistoryPrefill['missing_profile_fields'])) ?>).
                You can still send this request now and update your standing record anytime via
                <a class="text-link" href="<?= h(url('profile')) ?>">APE health profile</a>.
            </p>
        <?php endif; ?>
    </section>

    <!-- 2. REASON FOR CONSULTATION + DETAILS -->
    <section class="card panel consult-req-card stack" aria-label="Consultation reason and details">
        <span class="checkin-kicker">Step 2 · Reason for consultation</span>

        <fieldset class="creq-fieldset">
            <legend>Why are you contacting the clinic? <span class="req-star" aria-hidden="true">*</span></legend>
            <?php $inlineErr('reason_code'); ?>
            <div class="creq-reason-grid" role="radiogroup" aria-label="Reason for consultation">
                <?php foreach (CONSULT_REASONS as $rCode => $rLabel): ?>
                    <label class="creq-radio-card<?= $selectedReason === $rCode ? ' is-selected' : '' ?>" data-reason-card>
                        <input type="radio" name="reason_code" value="<?= h($rCode) ?>"
                               <?= $selectedReason === $rCode ? 'checked' : '' ?>
                               data-reason-radio required>
                        <span><?= h($rLabel) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <!-- Conditional: Other -> required Please specify -->
            <div class="creq-cond-box" data-reason-panel="other" <?= $selectedReason === 'other' ? '' : 'hidden' ?>>
                <label for="reason-other-input">Please specify <span class="req-star" aria-hidden="true">*</span></label>
                <input id="reason-other-input" type="text" name="reason_other" maxlength="200"
                       value="<?= h($reasonOtherVal) ?>"
                       placeholder="Briefly state your reason for consultation"
                       data-clear-when-hidden>
                <?php $inlineErr('reason_other'); ?>
            </div>

            <!-- Conditional: Symptoms -> optional When did it start? + optional urgent symptom screen -->
            <div class="creq-cond-box stack" data-reason-panel="symptoms" <?= $selectedReason === 'symptoms' ? '' : 'hidden' ?>>
                <div>
                    <span class="creq-sublabel">When did it start? <span class="opt-tag">(optional)</span></span>
                    <div class="creq-pill-row" role="radiogroup" aria-label="When did it start?">
                        <?php foreach (CONSULT_ONSET_OPTIONS as $oCode => $oLabel): ?>
                            <label class="creq-pill-opt<?= $selectedOnset === $oCode ? ' is-selected' : '' ?>">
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
                </div>
            </div>

            <!-- Conditional: Discuss a lab result or vital sign -> Searchable Picker for Employee's Reviewed Results -->
            <div class="creq-cond-box stack" data-reason-panel="discuss_result" <?= $selectedReason === 'discuss_result' ? '' : 'hidden' ?>>
                <?php if ($finding): ?>
                    <div class="creq-attached-finding">
                        <div class="creq-attached-head">
                            <span class="checkin-kicker">Attached result from My health</span>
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
                            <div class="search-input creq-picker-search">
                                <?php ui_icon('search'); ?>
                                <input id="consult-result-search" type="search" placeholder="Search by test name, value, lab, or date…" data-result-search autocomplete="off">
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($reviewableResults): ?>
                        <div class="creq-result-list" role="radiogroup" aria-label="Your clinic-reviewed results">
                            <label class="creq-result-opt is-none<?= $selectedResultKey === '' ? ' is-selected' : '' ?>" data-result-item data-search-haystack="none general no specific result">
                                <input type="radio" name="linked_result_key" value="" <?= $selectedResultKey === '' ? 'checked' : '' ?>>
                                <span class="creq-res-copy">
                                    <strong>No specific result selected</strong>
                                    <small>Ask a general question about your labs or vitals</small>
                                </span>
                            </label>
                            <?php foreach ($reviewableResults as $res):
                                $isPicked = $selectedResultKey === $res['choice_key'];
                            ?>
                                <label class="creq-result-opt<?= $isPicked ? ' is-selected' : '' ?>"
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
        <div class="creq-field">
            <label for="consult-note-input">What would you like the clinic to know? <?= $finding ? '<span class="opt-tag">(optional)</span>' : '<span class="req-star" aria-hidden="true">*</span>' ?></label>
            <textarea id="consult-note-input" name="employee_note" rows="4" maxlength="1500"
                      placeholder="Describe your symptoms, questions, recent readings, or what kind of guidance you need from the clinic."
                      <?= $finding ? '' : 'required' ?>><?= h($savedNote) ?></textarea>
            <?php $inlineErr('employee_note'); ?>
        </div>

        <!-- Optional Previously Diagnosed Condition (explicitly labeled Employee-reported on clinic review) -->
        <div class="creq-field">
            <label for="consult-reported-diag">Previously diagnosed condition <span class="opt-tag">(optional)</span></label>
            <input id="consult-reported-diag" type="text" name="reported_diagnosis" maxlength="300"
                   value="<?= h($savedReportedDiag) ?>"
                   placeholder="e.g., Diagnosed with migraine or hypertension by an outside physician">
            <small class="creq-hint">If a doctor previously gave you a diagnosis related to this concern, enter it here. Clinic staff will see it labeled <strong>Employee-reported</strong>.</small>
            <?php $inlineErr('reported_diagnosis'); ?>
        </div>
    </section>

    <!-- 3. EXPANDABLE RELEVANT HEALTH HISTORY (from Personnel Health Profile Google Form) -->
    <details class="card consult-history-drawer" <?= $hasHistoryError ? 'open' : '' ?>>
        <summary class="consult-history-summary">
            <span class="consult-history-sum-copy">
                <strong>Relevant health history <span class="opt-tag">(optional)</span></strong>
                <small>
                    <?php if ($apeHistoryPrefill['has_ape']): ?>
                        Prefilled from <?= h($apeHistoryPrefill['source_label']) ?><?= $apeHistoryPrefill['source_date'] ? ' · ' . h(display_date($apeHistoryPrefill['source_date'])) : '' ?> — adjust details for this consultation if needed.
                    <?php else: ?>
                        Add conditions, allergies, medications, surgeries, or lifestyle context for this consultation.
                    <?php endif; ?>
                </small>
            </span>
            <span class="consult-history-pill"><?= $apeHistoryPrefill['has_ape'] ? 'APE linked' : 'Expand' ?></span>
        </summary>

        <div class="consult-history-body stack">
            <div class="creq-ape-banner">
                <span>
                    <?php if ($apeHistoryPrefill['has_ape']): ?>
                        <strong>Source:</strong> <?= h($apeHistoryPrefill['source_label']) ?><?= $apeHistoryPrefill['source_date'] ? ' (' . h(display_date($apeHistoryPrefill['source_date'])) . ')' : '' ?>.
                    <?php else: ?>
                        <strong>No APE health profile on file yet.</strong>
                    <?php endif; ?>
                    Edits below are stored with <strong>this consultation only</strong>.
                </span>
                <a class="text-link" href="<?= h(url('profile')) ?>">Edit standing APE profile →</a>
            </div>

            <!-- 3A. Current Conditions -->
            <fieldset class="creq-hh-group" data-exclusive-group>
                <legend>Current conditions</legend>
                <?php if ($apeRaw['conditions_reported'] !== ''): ?>
                    <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['conditions_reported']) ?>”</small>
                <?php endif; ?>
                <?php $inlineErr('hh_conditions'); ?>
                <div class="creq-check-grid">
                    <?php foreach (HH_CURRENT_CONDITIONS as $cKey => $cLabel): ?>
                        <label class="checkin-choice">
                            <input type="checkbox" name="hh_conditions[]" value="<?= h($cKey) ?>"
                                   <?= !$hhCondsNone && in_array($cKey, $hhConds, true) ? 'checked' : '' ?>
                                   data-exclusive-item>
                            <span><?= h($cLabel) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <label class="checkin-choice is-none-choice">
                        <input type="checkbox" name="hh_conditions_none" value="1"
                               <?= $hhCondsNone ? 'checked' : '' ?>
                               data-exclusive-none>
                        <span>None</span>
                    </label>
                    <label class="checkin-choice">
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
            <fieldset class="creq-hh-group" data-exclusive-group>
                <legend>Family illness history</legend>
                <?php if ($apeRaw['family_history'] !== ''): ?>
                    <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['family_history']) ?>”</small>
                <?php endif; ?>
                <?php $inlineErr('hh_family'); ?>
                <div class="creq-check-grid">
                    <?php foreach (HH_FAMILY_HISTORY as $fKey => $fLabel): ?>
                        <label class="checkin-choice">
                            <input type="checkbox" name="hh_family[]" value="<?= h($fKey) ?>"
                                   <?= !$hhFamNone && in_array($fKey, $hhFam, true) ? 'checked' : '' ?>
                                   data-exclusive-item>
                            <span><?= h($fLabel) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <label class="checkin-choice is-none-choice">
                        <input type="checkbox" name="hh_family_none" value="1"
                               <?= $hhFamNone ? 'checked' : '' ?>
                               data-exclusive-none>
                        <span>None</span>
                    </label>
                    <label class="checkin-choice">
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

            <!-- 3C. Allergies (Medicine, Food, None, Other + per-type detail inputs) -->
            <fieldset class="creq-hh-group" data-exclusive-group>
                <legend>Allergies</legend>
                <?php if ($apeRaw['allergies'] !== ''): ?>
                    <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['allergies']) ?>”</small>
                <?php endif; ?>
                <?php $inlineErr('hh_allergies'); ?>
                <div class="creq-check-grid is-four">
                    <label class="checkin-choice">
                        <input type="checkbox" name="hh_allergies[]" value="medicine"
                               <?= !$hhAllergiesNone && in_array('medicine', $hhAllergies, true) ? 'checked' : '' ?>
                               data-exclusive-item data-toggle-target="hh-allergy-med-wrap">
                        <span>Medicine</span>
                    </label>
                    <label class="checkin-choice">
                        <input type="checkbox" name="hh_allergies[]" value="food"
                               <?= !$hhAllergiesNone && in_array('food', $hhAllergies, true) ? 'checked' : '' ?>
                               data-exclusive-item data-toggle-target="hh-allergy-food-wrap">
                        <span>Food</span>
                    </label>
                    <label class="checkin-choice is-none-choice">
                        <input type="checkbox" name="hh_allergies_none" value="1"
                               <?= $hhAllergiesNone ? 'checked' : '' ?>
                               data-exclusive-none>
                        <span>None</span>
                    </label>
                    <label class="checkin-choice">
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

            <!-- 3D. Current Medications (Yes/No + repeatable medicine rows) -->
            <fieldset class="creq-hh-group" data-yesno-group="hh-meds-panel">
                <legend>Current medications</legend>
                <?php if ($apeRaw['medications'] !== ''): ?>
                    <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['medications']) ?>”</small>
                <?php endif; ?>
                <div class="creq-pill-row" role="radiogroup" aria-label="Taking current medications?">
                    <label class="creq-pill-opt<?= $hhMedsTaking === 'no' ? ' is-selected' : '' ?>">
                        <input type="radio" name="hh_meds_taking" value="no" <?= $hhMedsTaking === 'no' ? 'checked' : '' ?> data-yesno-radio>
                        <span>No</span>
                    </label>
                    <label class="creq-pill-opt<?= $hhMedsTaking === 'yes' ? ' is-selected' : '' ?>">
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
                    <button type="button" class="button secondary creq-add-med-btn" data-med-add>+ Add medication</button>
                </div>
            </fieldset>

            <!-- 3E. Past Surgery & Hospitalization in Last 12 Months (separate Yes/No choices) -->
            <div class="creq-two-col">
                <fieldset class="creq-hh-group" data-yesno-group="hh-surgery-panel">
                    <legend>Past surgery</legend>
                    <?php if ($apeRaw['surgery_hospitalization'] !== ''): ?>
                        <small class="creq-ape-src">From <?= h($apeHistoryPrefill['source_label']) ?>: “<?= h($apeRaw['surgery_hospitalization']) ?>”</small>
                    <?php endif; ?>
                    <div class="creq-pill-row" role="radiogroup" aria-label="Have you had past surgery?">
                        <label class="creq-pill-opt<?= $hhPastSurgery === 'no' ? ' is-selected' : '' ?>">
                            <input type="radio" name="hh_past_surgery" value="no" <?= $hhPastSurgery === 'no' ? 'checked' : '' ?> data-yesno-radio>
                            <span>No</span>
                        </label>
                        <label class="creq-pill-opt<?= $hhPastSurgery === 'yes' ? ' is-selected' : '' ?>">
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

                <fieldset class="creq-hh-group" data-yesno-group="hh-hosp-panel">
                    <legend>Hospitalization in the last 12 months</legend>
                    <div class="creq-pill-row" role="radiogroup" aria-label="Hospitalized in the last 12 months?">
                        <label class="creq-pill-opt<?= $hhHosp12m === 'no' ? ' is-selected' : '' ?>">
                            <input type="radio" name="hh_hosp_12m" value="no" <?= $hhHosp12m === 'no' ? 'checked' : '' ?> data-yesno-radio>
                            <span>No</span>
                        </label>
                        <label class="creq-pill-opt<?= $hhHosp12m === 'yes' ? ' is-selected' : '' ?>">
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
                <fieldset class="creq-hh-group" data-smoking-scope>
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

                <fieldset class="creq-hh-group" data-alcohol-scope>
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
                            <div class="creq-check-grid is-two">
                                <?php foreach (HH_ALCOHOL_BEVERAGES as $bKey => $bLabel): ?>
                                    <label class="checkin-choice">
                                        <input type="checkbox" name="hh_alcohol_beverages[]" value="<?= h($bKey) ?>"
                                               <?= in_array($bKey, $hhAlcBevs, true) ? 'checked' : '' ?>
                                               data-clear-when-hidden>
                                        <span><?= h($bLabel) ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <label class="checkin-choice">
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

            <!-- 3G. Assessment & Screening History (pulled from APE profile + optional private screening/reproductive section) -->
            <fieldset class="creq-hh-group">
                <legend>Assessment &amp; screening history</legend>
                <?php if ($apeHistoryPrefill['has_ape']): ?>
                    <small class="creq-ape-src">Measurements pulled from <?= h($apeHistoryPrefill['source_label']) ?><?= $apeVitals['assessment_date'] ? ' · Assessment date ' . h(display_date($apeVitals['assessment_date'])) : '' ?></small>
                    <dl class="creq-vitals-strip">
                        <div><dt>Assessment date</dt><dd><?= h($apeVitals['assessment_date'] ? display_date($apeVitals['assessment_date']) : '—') ?></dd></div>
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

                <details class="creq-private-drawer">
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
                                    <div class="creq-pill-row is-compact" role="radiogroup" aria-label="<?= h($scrMeta['label']) ?>">
                                        <label class="creq-pill-opt<?= $scrSt !== 'done' ? ' is-selected' : '' ?>">
                                            <input type="radio" name="hh_scr_status[<?= h($scrKey) ?>]" value="not_done" <?= $scrSt !== 'done' ? 'checked' : '' ?> data-scr-radio>
                                            <span>Not done / N/A</span>
                                        </label>
                                        <label class="creq-pill-opt<?= $scrSt === 'done' ? ' is-selected' : '' ?>">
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

    <!-- Single Clear Primary Action -->
    <div class="creq-submit-bar">
        <button type="submit" class="button primary creq-submit-btn">Send to clinic</button>
        <a class="quiet" href="<?= h(url($finding ? 'health' : 'consults')) ?>">Cancel</a>
    </div>
</form>
