<?php
declare(strict_types=1);

/**
 * Employee Pre-Consultation Check-In & Clinic Consultation Workspace.
 *
 * Design guarantees:
 * - Independent priority ('routine'|'elevated'|'urgent'), status ('open'|'waiting_employee'|'escalated_doctor'|'resolved'),
 *   and assignment ('nurse'|'doctor') stored and validated server-side.
 * - Immutable triggering finding snapshot preserved even when newer lab/vital readings arrive later.
 * - Atomic idempotent creation preventing duplicates from double-click, retry, or page refresh.
 * - Strict separation of internal notes (is_internal_note = 1) at the SQL layer: never returned to personnel.
 * - Strict role enforcement: Personnel (own cases only, public replies); Nurse (reply, follow-up, escalate + internal note);
 *   Doctor (reply, internal note, resolve, initiate official prefilled SOAP visit); ICT (zero clinical access).
 * - Self-triage guard: a clinic staff member who is also a DepEd employee cannot clinically triage their own case.
 */

// --- 1. Workflow Statuses, Reasons & Structured Health History Catalogs ---

const CONSULT_STATUS_LABELS = [
    'open' => 'Open for clinic',
    'waiting_employee' => 'Waiting for employee',
    'escalated_doctor' => 'Escalated to doctor',
    'resolved' => 'Resolved',
];

const CONSULT_PRIORITY_LABELS = [
    'urgent' => 'Urgent',
    'elevated' => 'Elevated',
    'routine' => 'Routine',
];

const CONSULT_REASONS = [
    'symptoms' => 'Symptoms or a health concern',
    'discuss_result' => 'Discuss a lab result or vital sign',
    'followup' => 'Follow-up from a previous consultation',
    'medication' => 'Question about medicine or treatment',
    'ape' => 'Annual Physical Examination (APE)',
    'other' => 'Other',
];

const CONSULT_ONSET_OPTIONS = [
    'today' => 'Today',
    '1_7_days' => '1–7 days ago',
    'over_week' => 'Over a week ago',
    'not_sure' => 'Not sure',
];

// Personnel Health Profile Google Form structured health-history options.
const HH_CURRENT_CONDITIONS = [
    'hypertension' => 'Hypertension',
    'diabetes' => 'Diabetes mellitus',
    'heart_disease' => 'Heart disease',
    'bronchial_asthma' => 'Bronchial asthma',
    'copd' => 'COPD',
    'kidney_disease' => 'Kidney disease',
    'cancer' => 'Cancer',
    'tuberculosis' => 'Tuberculosis',
];

const HH_FAMILY_HISTORY = [
    'hypertension' => 'Hypertension',
    'diabetes' => 'Diabetes mellitus',
    'heart_disease' => 'Heart disease',
    'bronchial_asthma' => 'Bronchial asthma',
    'other_lung' => 'Other lung diseases',
    'kidney_disease' => 'Kidney disease',
    'cancer' => 'Cancer',
];

const HH_ALLERGY_TYPES = [
    'medicine' => 'Medicine',
    'food' => 'Food',
];

const HH_SMOKING_OPTIONS = [
    '' => 'Prefer not to say / skip',
    'never' => 'Never smoked',
    'former' => 'Former smoker',
    'current' => 'Current smoker',
];

const HH_ALCOHOL_OPTIONS = [
    '' => 'Prefer not to say / skip',
    'none' => 'Does not drink',
    'occasional' => 'Occasional / social',
    'regular' => 'Regular',
];

const HH_ALCOHOL_BEVERAGES = [
    'beer' => 'Beer',
    'wine' => 'Wine',
    'spirits' => 'Spirits / hard liquor',
];

const HH_ALCOHOL_FREQUENCIES = [
    'less_monthly' => 'Less than monthly',
    'monthly' => 'Monthly',
    'weekly' => 'Weekly',
    'daily' => 'Daily or almost daily',
];

const HH_SCREENINGS = [
    'breast_exam' => ['label' => 'Breast exam / Mammogram', 'sex' => 'female'],
    'pap_smear' => ['label' => 'Pap smear / Cervical screening', 'sex' => 'female'],
    'prostate' => ['label' => 'Prostate screening (PSA / DRE)', 'sex' => 'male'],
    'colorectal' => ['label' => 'Colorectal / Stool screening', 'sex' => 'all'],
    'chest_xray' => ['label' => 'Chest X-Ray / TB screening', 'sex' => 'all'],
];

const CONSULT_DIAGNOSIS_STATUS_LABELS = [
    'pending' => 'Diagnosis pending',
    'working' => 'Working diagnosis',
    'confirmed' => 'Confirmed diagnosis',
];

// Clinic-approved diagnosis catalog (empty until DepEd RO I Clinic Physician approves a standard list;
// clinicians enter diagnoses directly with an Other / custom option when empty).
const CLINIC_APPROVED_DIAGNOSES = [];

final class ConsultationValidationException extends DomainException
{
    /** @var array<string,string> */
    public array $fieldErrors;
    public bool $hadRedFlag;

    /** @param array<string,string> $fieldErrors */
    public function __construct(string $message, array $fieldErrors = [], bool $hadRedFlag = false)
    {
        parent::__construct($message);
        $this->fieldErrors = $fieldErrors;
        $this->hadRedFlag = $hadRedFlag;
    }
}

/** Format the human-readable reason for any consultation (including legacy finding check-ins). */
function consultation_reason_display(array $consult): string
{
    $code = trim((string)($consult['reason_code'] ?? ''));
    if ($code === 'other') {
        $other = trim((string)($consult['reason_other'] ?? ''));
        return $other !== '' ? 'Other: ' . $other : 'Other';
    }
    if ($code !== '' && isset(CONSULT_REASONS[$code])) {
        return CONSULT_REASONS[$code];
    }
    if (($consult['source_kind'] ?? '') !== '' && ($consult['source_kind'] ?? '') !== 'general') {
        return CONSULT_REASONS['discuss_result'];
    }
    return trim((string)($consult['trigger_metric'] ?? '')) ?: 'General consultation';
}

/** Map internal clinic consultation workflow state to clear employee-facing status labels. */
function consultation_employee_status(array $consult): array
{
    $status = (string)($consult['status'] ?? 'open');
    if ($status === 'resolved') {
        return ['key' => 'closed', 'label' => 'Closed', 'cls' => 'is-stat-resolved'];
    }
    $lastSender = (string)($consult['last_public_sender'] ?? '');
    if ($lastSender === '' && !empty($consult['messages']) && is_array($consult['messages'])) {
        for ($i = count($consult['messages']) - 1; $i >= 0; $i--) {
            $m = $consult['messages'][$i];
            if (empty($m['is_internal_note'])) {
                $lastSender = (string)($m['sender_role'] ?? '');
                break;
            }
        }
    }
    if ($status === 'waiting_employee' || in_array($lastSender, ['nurse', 'doctor'], true)) {
        return ['key' => 'replied', 'label' => 'Clinic replied', 'cls' => 'is-stat-replied'];
    }
    return ['key' => 'awaiting', 'label' => 'Awaiting clinic review', 'cls' => 'is-stat-open'];
}

/**
 * Return the signed-in employee's own clinic-reviewed laboratory results and clinician-recorded vitals
 * for the searchable result picker on the consultation request form.
 */
function employee_reviewable_results(PDO $db, array $employee): array
{
    $empId = (int)$employee['id'];
    $items = [];

    $labRows = rows($db, "SELECT r.id AS report_id, r.employee_id, r.report_no, r.report_date, r.laboratory,
            r.review_status, r.document_type, t.row_order, t.test_name, t.result_value, t.unit, t.panel, t.reference_range, t.remark
        FROM reports r
        JOIN report_results t ON t.report_id = r.id
        WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory'
        ORDER BY (r.report_date IS NULL) ASC, r.report_date DESC, r.id DESC, t.row_order ASC
        LIMIT 120", [$empId]);

    foreach ($labRows as $r) {
        $ev = evaluate_lab_result_row($r, [
            'id' => $r['report_id'],
            'employee_id' => $r['employee_id'],
            'report_no' => $r['report_no'],
            'report_date' => $r['report_date'],
            'laboratory' => $r['laboratory'],
            'review_status' => 'reviewed',
            'document_type' => 'laboratory',
        ], $employee);
        if (!$ev) {
            continue;
        }
        $choiceKey = 'lab_result:' . (int)$r['report_id'] . ':' . (int)$r['row_order'];
        $dateLabel = $ev['measured_at'] ? display_date($ev['measured_at']) : 'Date missing';
        $valDisplay = trim($ev['value_raw'] . ' ' . $ev['unit']);
        $sourceLabel = trim((string)($r['laboratory'] ?: ($r['report_no'] ?: 'Lab report #' . $r['report_id'])));
        $items[$choiceKey] = [
            'choice_key' => $choiceKey,
            'source_kind' => 'lab_result',
            'source_record_id' => (int)$r['report_id'],
            'source_item_key' => (string)(int)$r['row_order'],
            'metric_name' => $ev['metric_name'],
            'value_display' => $valDisplay,
            'measured_at' => $ev['measured_at'],
            'date_label' => $dateLabel,
            'panel' => $ev['panel'],
            'source_label' => $sourceLabel,
            'comparison' => $ev['comparison'],
            'comparison_label' => $ev['comparison_label'],
            'search_text' => strtolower(trim($ev['metric_name'] . ' ' . $valDisplay . ' ' . $dateLabel . ' ' . $ev['panel'] . ' ' . $sourceLabel)),
            'finding' => $ev,
        ];
    }

    $visits = rows($db, "SELECT id, employee_id, visit_date, systolic, diastolic, bmi, reason
        FROM visits
        WHERE employee_id = ? AND ((systolic IS NOT NULL AND diastolic IS NOT NULL) OR bmi IS NOT NULL)
        ORDER BY visit_date DESC, id DESC LIMIT 20", [$empId]);
    foreach ($visits as $v) {
        foreach (evaluate_visit_vitals($v, $employee) as $ev) {
            $choiceKey = $ev['source_kind'] . ':' . (int)$v['id'] . ':' . $ev['source_item_key'];
            $dateLabel = $ev['measured_at'] ? display_date($ev['measured_at']) : 'Date missing';
            $valDisplay = trim($ev['value_raw'] . ' ' . $ev['unit']);
            $items[$choiceKey] = [
                'choice_key' => $choiceKey,
                'source_kind' => $ev['source_kind'],
                'source_record_id' => (int)$v['id'],
                'source_item_key' => (string)$ev['source_item_key'],
                'metric_name' => $ev['metric_name'],
                'value_display' => $valDisplay,
                'measured_at' => $ev['measured_at'],
                'date_label' => $dateLabel,
                'panel' => 'Clinic vital sign',
                'source_label' => 'Clinic visit · ' . ($v['reason'] ?: 'Vital sign'),
                'comparison' => $ev['comparison'],
                'comparison_label' => $ev['comparison_label'],
                'search_text' => strtolower(trim($ev['metric_name'] . ' ' . $ev['metric_key'] . ' ' . $valDisplay . ' ' . $dateLabel)),
                'finding' => $ev,
            ];
        }
    }

    return array_values($items);
}

/**
 * Load the employee's latest APE health profile and derive non-destructive prefill defaults
 * + transparent source/date attribution for the expandable Relevant health history section.
 */
function prefill_health_history_from_ape(PDO $db, array $employee): array
{
    $empId = (int)$employee['id'];
    $ape = row($db, 'SELECT * FROM ape_profiles WHERE employee_id = ? ORDER BY ape_year DESC LIMIT 1', [$empId]);
    $isNeg = static fn(string $t): bool => preg_match('/\A(?:none(?:\s+(?:reported|recorded|known))?|n\/?a|nil|no\s+known(?:\s+\w+)*|[-—]+)\z/i', trim($t)) === 1;

    $result = [
        'has_ape' => (bool)$ape,
        'ape_year' => $ape ? (int)$ape['ape_year'] : null,
        'source_label' => $ape ? ((int)$ape['ape_year'] . ' APE Health Profile') : '',
        'source_date' => null,
        'assessment_date' => $ape['assessment_date'] ?? null,
        'vitals' => [
            'assessment_date' => $ape['assessment_date'] ?? null,
            'weight_kg' => isset($ape['weight_kg']) && $ape['weight_kg'] !== null ? (string)$ape['weight_kg'] : '',
            'height_m' => isset($ape['height_m']) && $ape['height_m'] !== null ? (string)$ape['height_m'] : '',
            'bmi' => '',
            'systolic' => isset($ape['systolic']) && $ape['systolic'] !== null ? (int)$ape['systolic'] : null,
            'diastolic' => isset($ape['diastolic']) && $ape['diastolic'] !== null ? (int)$ape['diastolic'] : null,
            'bp_display' => '',
            'pulse' => isset($ape['pulse']) && $ape['pulse'] !== null ? (int)$ape['pulse'] : null,
            'blood_type' => trim((string)($ape['blood_type'] ?? '')),
            'bp_eval' => null,
            'bmi_eval' => null,
        ],
        'raw_notes' => [
            'conditions_reported' => trim((string)($ape['conditions_reported'] ?? '')),
            'family_history' => trim((string)($ape['family_history'] ?? '')),
            'allergies' => trim((string)($ape['allergies'] ?? '')),
            'medications' => trim((string)($ape['medications'] ?? '')),
            'surgery_hospitalization' => trim((string)($ape['surgery_hospitalization'] ?? '')),
            'lifestyle' => trim((string)($ape['lifestyle'] ?? '')),
            'screening_history' => trim((string)($ape['screening_history'] ?? '')),
        ],
        'defaults' => [
            'conditions' => [],
            'conditions_none' => false,
            'conditions_other' => '',
            'family' => [],
            'family_none' => false,
            'family_other' => '',
            'allergies' => [],
            'allergies_none' => false,
            'allergy_medicine' => '',
            'allergy_food' => '',
            'allergy_other' => '',
            'meds_taking' => '',
            'meds' => [],
            'past_surgery' => '',
            'surgery_procedure' => '',
            'surgery_year' => '',
            'hosp_12m' => '',
            'hosp_reason' => '',
            'hosp_date' => '',
            'smoking_status' => '',
            'smoke_start_age' => '',
            'smoke_per_day' => '',
            'smoke_quit_age' => '',
            'alcohol_status' => '',
            'alcohol_beverages' => [],
            'alcohol_other' => '',
            'alcohol_freq' => '',
            'screenings' => [],
            'reproductive_note' => '',
        ],
        'missing_profile_fields' => [],
    ];

    if (trim((string)($employee['office'] ?? '')) === '') {
        $result['missing_profile_fields'][] = 'Assigned office';
    }
    if (trim((string)($employee['sex'] ?? '')) === '') {
        $result['missing_profile_fields'][] = 'Sex';
    }
    if (empty($employee['birth_date'])) {
        $result['missing_profile_fields'][] = 'Date of birth';
    }
    if (trim((string)($employee['contact_no'] ?? '')) === '') {
        $result['missing_profile_fields'][] = 'Contact number';
    }
    if (!$ape) {
        $result['missing_profile_fields'][] = date('Y') . ' APE health profile';
        return $result;
    }

    $srcDate = $ape['assessment_date'] ?: (!empty($ape['profile_received_at']) ? substr((string)$ape['profile_received_at'], 0, 10) : null);
    $result['source_date'] = $srcDate;

    // Measurements + clinic-policy-compliant evaluation (never fabricates unapproved thresholds).
    $apeBmiNum = null;
    if ($result['vitals']['weight_kg'] !== '' && $result['vitals']['height_m'] !== '' && (float)$result['vitals']['height_m'] > 0) {
        $apeBmiNum = round((float)$result['vitals']['weight_kg'] / ((float)$result['vitals']['height_m'] ** 2), 1);
        $result['vitals']['bmi'] = number_format($apeBmiNum, 1);
    }
    if ($result['vitals']['systolic'] !== null && $result['vitals']['diastolic'] !== null) {
        $result['vitals']['bp_display'] = $result['vitals']['systolic'] . '/' . $result['vitals']['diastolic'] . ' mmHg';
    }
    $apeEvalRows = evaluate_visit_vitals([
        'id' => 0,
        'employee_id' => $empId,
        'visit_date' => $srcDate,
        'systolic' => $result['vitals']['systolic'],
        'diastolic' => $result['vitals']['diastolic'],
        'bmi' => $apeBmiNum,
    ], $employee);
    foreach ($apeEvalRows as $evRow) {
        if ($evRow['source_kind'] === 'visit_bp') {
            $result['vitals']['bp_eval'] = $evRow;
        } elseif ($evRow['source_kind'] === 'visit_bmi') {
            $result['vitals']['bmi_eval'] = $evRow;
        }
    }

    // Best-effort parsing of free-text APE fields into structured defaults (non-destructive).
    $matchCheckboxText = static function (string $raw, array $patterns) use ($isNeg): array {
        $raw = trim($raw);
        if ($raw === '') {
            return [[], false, ''];
        }
        if ($isNeg($raw)) {
            return [[], true, ''];
        }
        $picked = [];
        $unmatched = [];
        $parts = array_filter(array_map('trim', preg_split('/[,;\n]+/', $raw) ?: []), static fn(string $s): bool => $s !== '');
        foreach ($parts as $part) {
            if ($isNeg($part)) {
                continue;
            }
            $hit = false;
            foreach ($patterns as $code => $regex) {
                if (preg_match($regex, $part)) {
                    $picked[$code] = true;
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                $unmatched[] = $part;
            }
        }
        $codes = array_keys($picked);
        $otherText = implode(', ', $unmatched);
        if ($otherText !== '') {
            $codes[] = 'other';
        }
        return [$codes, false, $otherText];
    };

    $condPatterns = [
        'hypertension' => '/hypertens|high\s*blood|hpn|htn/i',
        'diabetes' => '/diabet|\bdm\b/i',
        'heart_disease' => '/heart|cardiac|coronary|cad|arrhythm/i',
        'bronchial_asthma' => '/asthma/i',
        'copd' => '/copd|emphysema|chronic\s+bronchitis/i',
        'kidney_disease' => '/kidney|renal|ckd/i',
        'cancer' => '/cancer|malignan|carcinoma|tumor/i',
        'tuberculosis' => '/tuberculosis|\bptb\b|\btb\b/i',
    ];
    [$cCodes, $cNone, $cOther] = $matchCheckboxText($result['raw_notes']['conditions_reported'], $condPatterns);
    $result['defaults']['conditions'] = $cCodes;
    $result['defaults']['conditions_none'] = $cNone;
    $result['defaults']['conditions_other'] = $cOther;

    $famPatterns = [
        'hypertension' => '/hypertens|high\s*blood|hpn|htn/i',
        'diabetes' => '/diabet|\bdm\b/i',
        'heart_disease' => '/heart|cardiac|coronary|stroke/i',
        'bronchial_asthma' => '/asthma/i',
        'other_lung' => '/lung|copd|pulmon|tuberculosis|\btb\b/i',
        'kidney_disease' => '/kidney|renal|ckd/i',
        'cancer' => '/cancer|malignan|carcinoma/i',
    ];
    [$fCodes, $fNone, $fOther] = $matchCheckboxText($result['raw_notes']['family_history'], $famPatterns);
    $result['defaults']['family'] = $fCodes;
    $result['defaults']['family_none'] = $fNone;
    $result['defaults']['family_other'] = $fOther;

    // Allergies prefill
    $alRaw = $result['raw_notes']['allergies'];
    if ($alRaw !== '') {
        if ($isNeg($alRaw)) {
            $result['defaults']['allergies_none'] = true;
        } else {
            $parts = array_filter(array_map('trim', preg_split('/[,;\n]+/', $alRaw) ?: []), static fn(string $s): bool => $s !== '' && !$isNeg($s));
            $medAl = [];
            $foodAl = [];
            $otherAl = [];
            foreach ($parts as $p) {
                if (preg_match('/\b(penicillin|amoxicillin|aspirin|nsaid|ibuprofen|sulfa|antibiotic|drug|medicine|medication|paracetamol|cephalosporin)\b/i', $p)) {
                    $medAl[] = preg_replace('/^(?:medicine|drug)\s*[:\-]\s*/i', '', $p) ?: $p;
                } elseif (preg_match('/\b(shrimp|seafood|shellfish|peanut|nut|egg|milk|dairy|fish|chicken|crab|food|gluten|soy)\b/i', $p)) {
                    $foodAl[] = preg_replace('/^food\s*[:\-]\s*/i', '', $p) ?: $p;
                } else {
                    $otherAl[] = $p;
                }
            }
            if ($medAl) {
                $result['defaults']['allergies'][] = 'medicine';
                $result['defaults']['allergy_medicine'] = implode(', ', $medAl);
            }
            if ($foodAl) {
                $result['defaults']['allergies'][] = 'food';
                $result['defaults']['allergy_food'] = implode(', ', $foodAl);
            }
            if ($otherAl) {
                $result['defaults']['allergies'][] = 'other';
                $result['defaults']['allergy_other'] = implode(', ', $otherAl);
            }
        }
    }

    // Current medications prefill
    $medRaw = $result['raw_notes']['medications'];
    if ($medRaw !== '') {
        if ($isNeg($medRaw)) {
            $result['defaults']['meds_taking'] = 'no';
        } else {
            $result['defaults']['meds_taking'] = 'yes';
            $medParts = array_filter(array_map('trim', preg_split('/[;\n,]+/', $medRaw) ?: []), static fn(string $s): bool => $s !== '' && !$isNeg($s));
            foreach (array_slice($medParts, 0, 8) as $mp) {
                if (preg_match('/^([A-Za-z][A-Za-z0-9\-\/\s]{1,60}?)\s+(\d+(?:\.\d+)?\s*(?:mg|mcg|g|ml|iu|units?))\s*(.*)$/i', $mp, $mm)) {
                    $result['defaults']['meds'][] = [
                        'name' => trim($mm[1]),
                        'dose_unit' => trim($mm[2]),
                        'frequency' => trim($mm[3], " -·,"),
                    ];
                } else {
                    $result['defaults']['meds'][] = ['name' => substr($mp, 0, 80), 'dose_unit' => '', 'frequency' => ''];
                }
            }
        }
    }

    // Lifestyle (smoking / alcohol) prefill
    $lifeRaw = $result['raw_notes']['lifestyle'];
    if ($lifeRaw !== '') {
        if (preg_match('/non[\-\s]?smoker|never\s+smok/i', $lifeRaw)) {
            $result['defaults']['smoking_status'] = 'never';
        } elseif (preg_match('/former\s+smok|ex[\-\s]?smok|quit\s+smok/i', $lifeRaw)) {
            $result['defaults']['smoking_status'] = 'former';
        } elseif (preg_match('/current\s+smok|\bsmoker\b/i', $lifeRaw)) {
            $result['defaults']['smoking_status'] = 'current';
        }
        if (preg_match('/non[\-\s]?drinker|no\s+alcohol|does\s+not\s+drink/i', $lifeRaw)) {
            $result['defaults']['alcohol_status'] = 'none';
        } elseif (preg_match('/occasional|social\s+drink/i', $lifeRaw)) {
            $result['defaults']['alcohol_status'] = 'occasional';
        } elseif (preg_match('/regular\s+drink|daily\s+alcohol/i', $lifeRaw)) {
            $result['defaults']['alcohol_status'] = 'regular';
        }
    }

    return $result;
}

/**
 * Strictly validate and normalize the structured Relevant Health History section on the server.
 * Enforces exclusive None checkboxes, requires Other details when Other is selected,
 * and clears conditional/Other inputs whenever their parent selection is deselected.
 */
function validate_and_normalize_health_history(array $input, array $apeContext): array
{
    $errors = [];
    $out = [
        'source_label' => $apeContext['source_label'] ?? '',
        'source_date' => $apeContext['source_date'] ?? null,
        'ape_year' => $apeContext['ape_year'] ?? null,
        'vitals_snapshot' => [
            'assessment_date' => $apeContext['vitals']['assessment_date'] ?? null,
            'weight_kg' => $apeContext['vitals']['weight_kg'] ?? '',
            'height_m' => $apeContext['vitals']['height_m'] ?? '',
            'bmi' => $apeContext['vitals']['bmi'] ?? '',
            'bp_display' => $apeContext['vitals']['bp_display'] ?? '',
            'pulse' => $apeContext['vitals']['pulse'] ?? null,
            'blood_type' => $apeContext['vitals']['blood_type'] ?? '',
        ],
    ];

    $validateGroup = static function (string $fieldKey, string $label, array $allowedMap, array $input, string $otherField) use (&$errors): array {
        $raw = is_array($input[$fieldKey] ?? null) ? $input[$fieldKey] : [];
        $noneSelected = !empty($input[$fieldKey . '_none']) || in_array('none', $raw, true);
        $picked = [];
        $otherSelected = false;
        foreach ($raw as $code) {
            if (!is_string($code)) {
                continue;
            }
            if ($code === 'other') {
                $otherSelected = true;
            } elseif (isset($allowedMap[$code])) {
                $picked[$code] = $allowedMap[$code];
            }
        }
        if ($noneSelected && ($picked || $otherSelected)) {
            $errors[$fieldKey] = "{$label}: choose either None or specific items, not both.";
        }
        $otherText = $otherSelected ? trim((string)($input[$otherField] ?? '')) : '';
        if ($otherSelected && $otherText === '') {
            $errors[$otherField] = "Please specify the other entry for {$label}.";
        } elseif (strlen($otherText) > 200) {
            $errors[$otherField] = "Keep the {$label} specification within 200 characters.";
        }
        $codes = array_keys($picked);
        if ($otherSelected) {
            $codes[] = 'other';
        }
        return [
            'state' => $noneSelected ? 'none' : ($codes ? 'reported' : 'unanswered'),
            'codes' => $codes,
            'labels' => array_values($picked),
            'other' => $otherSelected ? $otherText : '',
        ];
    };

    $out['current_conditions'] = $validateGroup('hh_conditions', 'Current conditions', HH_CURRENT_CONDITIONS, $input, 'hh_conditions_other');
    $out['family_history'] = $validateGroup('hh_family', 'Family illness history', HH_FAMILY_HISTORY, $input, 'hh_family_other');

    // Allergies (Medicine, Food, None, Other + per-type details cleared when deselected)
    $rawAllergies = is_array($input['hh_allergies'] ?? null) ? $input['hh_allergies'] : [];
    $allergyNone = !empty($input['hh_allergies_none']) || in_array('none', $rawAllergies, true);
    $allergyPicked = [];
    $allergyOtherSel = false;
    foreach ($rawAllergies as $aCode) {
        if (!is_string($aCode)) {
            continue;
        }
        if ($aCode === 'other') {
            $allergyOtherSel = true;
        } elseif (isset(HH_ALLERGY_TYPES[$aCode])) {
            $allergyPicked[$aCode] = HH_ALLERGY_TYPES[$aCode];
        }
    }
    if ($allergyNone && ($allergyPicked || $allergyOtherSel)) {
        $errors['hh_allergies'] = 'Allergies: choose either None or specific allergy types, not both.';
    }
    $medDetail = isset($allergyPicked['medicine']) ? trim((string)($input['hh_allergy_medicine'] ?? '')) : '';
    $foodDetail = isset($allergyPicked['food']) ? trim((string)($input['hh_allergy_food'] ?? '')) : '';
    $otherAllergyDetail = $allergyOtherSel ? trim((string)($input['hh_allergy_other'] ?? '')) : '';
    if (isset($allergyPicked['medicine']) && $medDetail === '') {
        $errors['hh_allergy_medicine'] = 'Please specify the medicine allergy trigger.';
    } elseif (strlen($medDetail) > 200) {
        $errors['hh_allergy_medicine'] = 'Keep medicine allergy details within 200 characters.';
    }
    if (isset($allergyPicked['food']) && $foodDetail === '') {
        $errors['hh_allergy_food'] = 'Please specify the food allergy trigger.';
    } elseif (strlen($foodDetail) > 200) {
        $errors['hh_allergy_food'] = 'Keep food allergy details within 200 characters.';
    }
    if ($allergyOtherSel && $otherAllergyDetail === '') {
        $errors['hh_allergy_other'] = 'Please specify the other allergy trigger.';
    } elseif (strlen($otherAllergyDetail) > 200) {
        $errors['hh_allergy_other'] = 'Keep other allergy details within 200 characters.';
    }
    $alCodes = array_keys($allergyPicked);
    if ($allergyOtherSel) {
        $alCodes[] = 'other';
    }
    $out['allergies'] = [
        'state' => $allergyNone ? 'none' : ($alCodes ? 'reported' : 'unanswered'),
        'codes' => $alCodes,
        'medicine' => $medDetail,
        'food' => $foodDetail,
        'other' => $otherAllergyDetail,
    ];

    // Current medications (Yes / No + repeatable rows cleared if not Yes)
    $medsTaking = in_array($input['hh_meds_taking'] ?? '', ['yes', 'no'], true) ? (string)$input['hh_meds_taking'] : '';
    $medRows = [];
    if ($medsTaking === 'yes') {
        $names = is_array($input['hh_med_name'] ?? null) ? $input['hh_med_name'] : [];
        $doses = is_array($input['hh_med_dose'] ?? null) ? $input['hh_med_dose'] : [];
        $freqs = is_array($input['hh_med_freq'] ?? null) ? $input['hh_med_freq'] : [];
        $count = min(12, max(count($names), count($doses), count($freqs)));
        for ($i = 0; $i < $count; $i++) {
            $n = trim((string)($names[$i] ?? ''));
            $d = trim((string)($doses[$i] ?? ''));
            $f = trim((string)($freqs[$i] ?? ''));
            if ($n === '' && $d === '' && $f === '') {
                continue;
            }
            if ($n === '') {
                $errors['hh_meds'] = 'Enter the medicine name for each medication row you fill in.';
                continue;
            }
            $medRows[] = [
                'name' => substr($n, 0, 120),
                'dose_unit' => substr($d, 0, 80),
                'frequency' => substr($f, 0, 80),
            ];
        }
        if (!$medRows && !isset($errors['hh_meds'])) {
            $errors['hh_meds'] = 'Add at least one current medication row, or select No.';
        }
    }
    $out['medications'] = [
        'taking' => $medsTaking,
        'items' => $medsTaking === 'yes' ? $medRows : [],
    ];

    // Past surgery (Yes / No + procedure and year)
    $pastSurgery = in_array($input['hh_past_surgery'] ?? '', ['yes', 'no'], true) ? (string)$input['hh_past_surgery'] : '';
    $surgProc = $pastSurgery === 'yes' ? trim((string)($input['hh_surgery_procedure'] ?? '')) : '';
    $surgYear = $pastSurgery === 'yes' ? trim((string)($input['hh_surgery_year'] ?? '')) : '';
    if ($pastSurgery === 'yes') {
        if ($surgProc === '') {
            $errors['hh_surgery_procedure'] = 'Enter the past surgical procedure.';
        } elseif (strlen($surgProc) > 200) {
            $errors['hh_surgery_procedure'] = 'Keep procedure description within 200 characters.';
        }
        if ($surgYear !== '' && (!preg_match('/\A(?:19|20)\d{2}\z/', $surgYear) || (int)$surgYear > (int)date('Y') + 1)) {
            $errors['hh_surgery_year'] = 'Enter a valid 4-digit year for the surgery.';
        }
    }
    $out['past_surgery'] = [
        'answer' => $pastSurgery,
        'procedure' => $pastSurgery === 'yes' ? $surgProc : '',
        'year' => $pastSurgery === 'yes' ? $surgYear : '',
    ];

    // Hospitalization in last 12 months (Yes / No + reason and date)
    $hosp12m = in_array($input['hh_hosp_12m'] ?? '', ['yes', 'no'], true) ? (string)$input['hh_hosp_12m'] : '';
    $hospReason = $hosp12m === 'yes' ? trim((string)($input['hh_hosp_reason'] ?? '')) : '';
    $hospDate = $hosp12m === 'yes' ? trim((string)($input['hh_hosp_date'] ?? '')) : '';
    if ($hosp12m === 'yes') {
        if ($hospReason === '') {
            $errors['hh_hosp_reason'] = 'Enter the reason for hospitalization.';
        } elseif (strlen($hospReason) > 240) {
            $errors['hh_hosp_reason'] = 'Keep hospitalization reason within 240 characters.';
        }
        if ($hospDate !== '' && !valid_date($hospDate)) {
            $errors['hh_hosp_date'] = 'Enter a valid hospitalization date.';
        }
    }
    $out['hospitalization_12m'] = [
        'answer' => $hosp12m,
        'reason' => $hosp12m === 'yes' ? $hospReason : '',
        'date' => $hosp12m === 'yes' ? $hospDate : '',
    ];

    // Smoking history
    $smokeStatus = isset(HH_SMOKING_OPTIONS[$input['hh_smoking_status'] ?? '']) ? (string)($input['hh_smoking_status'] ?? '') : '';
    $smokeStart = in_array($smokeStatus, ['current', 'former'], true) ? trim((string)($input['hh_smoke_start_age'] ?? '')) : '';
    $smokePerDay = in_array($smokeStatus, ['current', 'former'], true) ? trim((string)($input['hh_smoke_per_day'] ?? '')) : '';
    $smokeQuit = $smokeStatus === 'former' ? trim((string)($input['hh_smoke_quit_age'] ?? '')) : '';
    if ($smokeStart !== '' && (!preg_match('/\A\d{1,3}\z/', $smokeStart) || (int)$smokeStart < 5 || (int)$smokeStart > 100)) {
        $errors['hh_smoke_start_age'] = 'Enter a valid age started smoking (5–100).';
    }
    if ($smokePerDay !== '' && (!preg_match('/\A\d{1,3}\z/', $smokePerDay) || (int)$smokePerDay > 200)) {
        $errors['hh_smoke_per_day'] = 'Enter a valid number of cigarettes per day (0–200).';
    }
    if ($smokeQuit !== '' && (!preg_match('/\A\d{1,3}\z/', $smokeQuit) || (int)$smokeQuit < 5 || (int)$smokeQuit > 100)) {
        $errors['hh_smoke_quit_age'] = 'Enter a valid age quit smoking (5–100).';
    }
    $out['smoking'] = [
        'status' => $smokeStatus,
        'start_age' => $smokeStart,
        'per_day' => $smokePerDay,
        'quit_age' => $smokeQuit,
    ];

    // Alcohol history (beverages + Other + frequency ONLY when alcohol use is reported)
    $alcStatus = isset(HH_ALCOHOL_OPTIONS[$input['hh_alcohol_status'] ?? '']) ? (string)($input['hh_alcohol_status'] ?? '') : '';
    $alcReported = in_array($alcStatus, ['occasional', 'regular'], true);
    $alcBevs = [];
    $alcOtherSel = false;
    $alcOtherText = '';
    $alcFreq = '';
    if ($alcReported) {
        $rawBev = is_array($input['hh_alcohol_beverages'] ?? null) ? $input['hh_alcohol_beverages'] : [];
        foreach ($rawBev as $bCode) {
            if (!is_string($bCode)) {
                continue;
            }
            if ($bCode === 'other') {
                $alcOtherSel = true;
            } elseif (isset(HH_ALCOHOL_BEVERAGES[$bCode])) {
                $alcBevs[$bCode] = HH_ALCOHOL_BEVERAGES[$bCode];
            }
        }
        if ($alcOtherSel) {
            $alcOtherText = trim((string)($input['hh_alcohol_other'] ?? ''));
            if ($alcOtherText === '') {
                $errors['hh_alcohol_other'] = 'Please specify the other alcoholic beverage.';
            } elseif (strlen($alcOtherText) > 120) {
                $errors['hh_alcohol_other'] = 'Keep beverage specification within 120 characters.';
            }
        }
        $rawFreq = (string)($input['hh_alcohol_freq'] ?? '');
        if ($rawFreq !== '' && isset(HH_ALCOHOL_FREQUENCIES[$rawFreq])) {
            $alcFreq = $rawFreq;
        }
    }
    $alcCodes = array_keys($alcBevs);
    if ($alcOtherSel) {
        $alcCodes[] = 'other';
    }
    $out['alcohol'] = [
        'status' => $alcStatus,
        'beverage_codes' => $alcReported ? $alcCodes : [],
        'beverages' => $alcReported ? array_values($alcBevs) : [],
        'other' => ($alcReported && $alcOtherSel) ? $alcOtherText : '',
        'frequency' => $alcReported ? $alcFreq : '',
    ];

    // Optional private reproductive & screening history
    $screenings = [];
    foreach (HH_SCREENINGS as $sKey => $sMeta) {
        $st = (string)($input['hh_scr_status'][$sKey] ?? '');
        if ($st === 'done') {
            $sDate = trim((string)($input['hh_scr_date'][$sKey] ?? ''));
            $sFind = trim((string)($input['hh_scr_finding'][$sKey] ?? ''));
            if ($sDate !== '' && !valid_date($sDate)) {
                $errors['hh_scr_' . $sKey] = "Enter a valid date for {$sMeta['label']}.";
            }
            $screenings[$sKey] = [
                'status' => 'done',
                'label' => $sMeta['label'],
                'date' => $sDate,
                'finding' => substr($sFind, 0, 240),
            ];
        }
    }
    $reproNote = trim((string)($input['hh_reproductive_note'] ?? ''));
    $out['screening'] = [
        'items' => $screenings,
        'reproductive_note' => substr($reproNote, 0, 400),
    ];

    return ['data' => $out, 'errors' => $errors];
}

// --- 2. Consultation Creation (General & Finding-Anchored Check-Ins) ---

/**
 * Create a new employee consultation request (supports both general requests without a flagged finding
 * and result-linked requests started from a finding or the searchable reviewed-results picker).
 * Enforces identity/office server-side, strict ownership on linked results, exclusive None / required Other,
 * red-flag urgent detection, and atomic idempotent creation.
 */
function create_consultation_request(
    PDO $db,
    array $employee,
    array $account,
    array $input,
    ?array $policies = null
): array {
    $empId = (int)$employee['id'];
    $errors = [];

    $reasonCode = trim((string)($input['reason_code'] ?? ''));
    if (!isset(CONSULT_REASONS[$reasonCode])) {
        $errors['reason_code'] = 'Choose a reason for your consultation.';
    }

    $reasonOther = $reasonCode === 'other' ? trim((string)($input['reason_other'] ?? '')) : '';
    if ($reasonCode === 'other' && $reasonOther === '') {
        $errors['reason_other'] = 'Please specify your reason for consultation.';
    } elseif (strlen($reasonOther) > 200) {
        $errors['reason_other'] = 'Keep your specified reason within 200 characters.';
    }

    $onsetWindow = '';
    if ($reasonCode === 'symptoms') {
        $rawOnset = trim((string)($input['onset_window'] ?? ''));
        if ($rawOnset !== '' && isset(CONSULT_ONSET_OPTIONS[$rawOnset])) {
            $onsetWindow = $rawOnset;
        }
    }

    // Resolve optional linked clinic-reviewed result strictly owned by $empId
    $linkedFinding = null;
    if ($reasonCode === 'discuss_result') {
        $choiceKey = trim((string)($input['linked_result_key'] ?? ''));
        if ($choiceKey === '' && !empty($input['source_kind']) && !empty($input['source_record_id'])) {
            $choiceKey = trim((string)$input['source_kind']) . ':' . (int)$input['source_record_id'] . ':' . trim((string)($input['source_item_key'] ?? ''));
        }
        if ($choiceKey !== '') {
            $parts = explode(':', $choiceKey, 3);
            if (count($parts) === 3) {
                [$sk, $srid, $sik] = $parts;
                $sridInt = (int)$srid;
                if (in_array($sk, ['lab_result', 'visit_bp', 'visit_bmi'], true) && $sridInt > 0) {
                    $linkedFinding = find_traceable_finding($db, $employee, $sk, $sridInt, $sik, $policies);
                }
            }
            if (!$linkedFinding) {
                $errors['linked_result_key'] = 'The selected result could not be verified on your record.';
            }
        }
    }

    // Validate open question ("What would you like the clinic to know?") & optional employee-reported prior diagnosis.
    $note = trim((string)($input['employee_note'] ?? ''));
    if (strlen($note) > 1500) {
        $errors['employee_note'] = 'Keep your message within 1,500 characters.';
    } elseif ($note === '' && !$linkedFinding) {
        $errors['employee_note'] = 'Tell the clinic briefly what you would like them to know.';
    }

    $reportedDiagnosis = trim((string)($input['reported_diagnosis'] ?? ''));
    if (strlen($reportedDiagnosis) > 300) {
        $errors['reported_diagnosis'] = 'Keep previously diagnosed condition within 300 characters.';
    }

    // Optional red-flag symptom awareness (when checking in from a finding or reporting urgent symptoms)
    $urgentPolicy = checkin_urgent_policy($policies);
    $redFlagCodes = $urgentPolicy['red_flag_codes'];
    $allowedSymptoms = $linkedFinding
        ? checkin_symptoms_for_finding($linkedFinding, $policies)
        : checkin_symptoms_for_finding(['metric_key' => 'general'], $policies);
    $symByCode = [];
    foreach ($allowedSymptoms as $s) {
        $symByCode[$s['code']] = $s;
    }
    $rawSyms = is_array($input['symptoms'] ?? null) ? $input['symptoms'] : [];
    $symNone = !empty($input['symptoms_none']) || in_array('none', $rawSyms, true);
    $pickedSyms = [];
    foreach ($rawSyms as $code) {
        if (is_string($code) && isset($symByCode[$code])) {
            $pickedSyms[$code] = $symByCode[$code]['label'];
        }
    }
    if ($symNone && $pickedSyms) {
        $errors['symptoms'] = 'Choose either "None of these" or specific symptoms, not both.';
    }
    $symptomsState = $symNone ? 'none' : ($pickedSyms ? 'reported' : 'unanswered');
    $symptomsList = array_values($pickedSyms);

    $redFlagTriggered = false;
    foreach (array_keys($pickedSyms) as $code) {
        if (in_array($code, $redFlagCodes, true)) {
            $redFlagTriggered = true;
            break;
        }
    }
    if ($linkedFinding && ($linkedFinding['urgency'] ?? 'none') === 'urgent') {
        $redFlagTriggered = true;
    }

    // Structured Relevant health history validation & normalization
    $apeContext = prefill_health_history_from_ape($db, $employee);
    $hhResult = validate_and_normalize_health_history($input, $apeContext);
    $errors = array_merge($errors, $hhResult['errors']);

    if ($errors) {
        throw new ConsultationValidationException(reset($errors), $errors, $redFlagTriggered);
    }

    $priority = $redFlagTriggered ? 'urgent'
        : (($symptomsState === 'reported' || ($linkedFinding && in_array($linkedFinding['comparison'], ['above_range', 'below_range'], true))) ? 'elevated' : 'routine');

    $rawKey = trim((string)($input['idempotency_key'] ?? ''));
    if ($rawKey === '' || !preg_match('/\A[a-zA-Z0-9_\-]{12,64}\z/', $rawKey)) {
        $rawKey = 'creq_' . bin2hex(random_bytes(16));
    }

    $sourceKind = $linkedFinding ? (string)$linkedFinding['source_kind'] : 'general';
    $sourceRecordId = $linkedFinding ? ((int)$linkedFinding['source_record_id'] ?: null) : null;
    $sourceItemKey = $linkedFinding ? (string)$linkedFinding['source_item_key'] : '';
    $reasonLabel = $reasonCode === 'other' ? ('Other: ' . $reasonOther) : (CONSULT_REASONS[$reasonCode] ?? 'Consultation request');
    $triggerMetric = $linkedFinding ? (string)$linkedFinding['metric_name'] : $reasonLabel;
    $triggerValue = $linkedFinding ? (string)$linkedFinding['value_raw'] : '';
    $triggerUnit = $linkedFinding ? (string)$linkedFinding['unit'] : '';
    $triggerMeasuredAt = $linkedFinding ? $linkedFinding['measured_at'] : null;
    $triggerRange = $linkedFinding ? (string)$linkedFinding['applicable_range'] : '';
    $triggerPrintedFlag = $linkedFinding ? (string)$linkedFinding['printed_flag'] : '';
    $triggerComparison = $linkedFinding ? (string)$linkedFinding['comparison'] : '';
    $triggerRuleVersion = $linkedFinding ? (string)$linkedFinding['rule_version'] : '';
    $hhJson = json_encode($hhResult['data'], JSON_THROW_ON_ERROR);

    $db->beginTransaction();
    try {
        $dupByKey = row($db, 'SELECT id, red_flag_triggered FROM consultations WHERE idempotency_key = ? FOR UPDATE', [$rawKey]);
        if ($dupByKey) {
            $db->commit();
            return ['id' => (int)$dupByKey['id'], 'created' => false, 'red_flag' => (bool)$dupByKey['red_flag_triggered']];
        }

        if ($linkedFinding && $sourceRecordId !== null) {
            $dupSource = row($db, "SELECT id, red_flag_triggered FROM consultations
                WHERE employee_id = ? AND source_kind = ? AND source_record_id = ? AND source_item_key = ?
                  AND status <> 'resolved'
                ORDER BY id DESC LIMIT 1 FOR UPDATE", [
                $empId, $sourceKind, $sourceRecordId, $sourceItemKey,
            ]);
            if ($dupSource) {
                $db->commit();
                return ['id' => (int)$dupSource['id'], 'created' => false, 'red_flag' => (bool)$dupSource['red_flag_triggered']];
            }
        }

        $now = date('Y-m-d H:i:s');
        execute($db, 'INSERT INTO consultations (
                employee_id, idempotency_key, reason_code, reason_other, onset_window,
                source_kind, source_record_id, source_item_key,
                trigger_metric, trigger_value, trigger_unit, trigger_measured_at, trigger_range,
                trigger_printed_flag, trigger_comparison, trigger_rule_version,
                priority, status, assigned_role,
                symptoms_state, symptoms_json, red_flag_triggered,
                mood_state, mood_json, sleep_hours, med_adherence,
                employee_note, reported_diagnosis, health_history_json,
                last_activity_at, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $empId,
            $rawKey,
            $reasonCode,
            substr($reasonOther, 0, 200),
            $onsetWindow,
            $sourceKind,
            $sourceRecordId,
            $sourceItemKey,
            substr($triggerMetric, 0, 120),
            substr($triggerValue, 0, 80),
            substr($triggerUnit, 0, 40),
            $triggerMeasuredAt,
            substr($triggerRange, 0, 200),
            substr($triggerPrintedFlag, 0, 60),
            substr($triggerComparison, 0, 32),
            substr($triggerRuleVersion, 0, 80),
            $priority,
            'open',
            'nurse',
            $symptomsState,
            $symptomsList ? json_encode($symptomsList, JSON_THROW_ON_ERROR) : null,
            $redFlagTriggered ? 1 : 0,
            'unanswered',
            null,
            '',
            '',
            $note,
            substr($reportedDiagnosis, 0, 300),
            $hhJson,
            $now,
            $now,
        ]);
        $consultId = (int)$db->lastInsertId();

        if ($note !== '') {
            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 0, ?)', [$consultId, (int)$account['id'], 'personnel', $note, $now]);
        }

        record_event($db, (int)$account['id'], 'consultation', $consultId, $redFlagTriggered ? 'created_urgent' : 'created');
        $db->commit();
        return ['id' => $consultId, 'created' => true, 'red_flag' => $redFlagTriggered];
    } catch (PDOException $error) {
        $db->rollBack();
        if ($error->getCode() === '23000') {
            $race = row($db, 'SELECT id, red_flag_triggered FROM consultations WHERE idempotency_key = ?', [$rawKey]);
            if ($race) {
                return ['id' => (int)$race['id'], 'created' => false, 'red_flag' => (bool)$race['red_flag_triggered']];
            }
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

const CHECKIN_MOOD_OPTIONS = [
    'calm' => 'Calm / usual',
    'stressed' => 'Stressed / heavy workload',
    'irritable_angry' => 'Irritable / angry',
    'anxious' => 'Anxious / overwhelmed',
    'poor_sleep' => 'Exhausted / poor sleep',
];

const CHECKIN_SLEEP_OPTIONS = [
    'under_5' => 'Under 5 hours/night',
    '5_to_6' => '5–6 hours/night',
    '7_plus' => '7+ hours/night',
];

const CHECKIN_MED_OPTIONS = [
    'taken_regularly' => 'Taking maintenance medicine regularly',
    'missed_doses' => 'Missed one or more recent doses',
    'not_prescribed' => 'Not on maintenance medication',
];

/** Return finding-specific symptom choices (with explicit red-flag markers) for the 60-second check-in. */
function checkin_symptoms_for_finding(array $finding, ?array $policies = null): array
{
    $catalog = $policies ?? clinical_policies();
    $redFlags = $catalog['symptom_escalation']['red_flag_codes'] ?? [
        'chest_pain', 'shortness_of_breath', 'severe_headache_vision', 'fainting_weakness',
    ];
    $key = strtolower((string)($finding['metric_key'] ?? ''));

    if ($key === 'blood_pressure' || $key === 'blood pressure') {
        $items = [
            ['code' => 'chest_pain', 'label' => 'Chest pain, pressure, or tightness'],
            ['code' => 'shortness_of_breath', 'label' => 'Shortness of breath'],
            ['code' => 'severe_headache_vision', 'label' => 'Severe headache or blurred vision'],
            ['code' => 'fainting_weakness', 'label' => 'Sudden numbness, weakness, or fainting'],
            ['code' => 'mild_headache', 'label' => 'Mild headache or nape tension'],
            ['code' => 'dizziness', 'label' => 'Mild dizziness or lightheadedness'],
        ];
    } elseif (str_contains($key, 'glucose') || str_contains($key, 'sugar') || $key === 'hba1c') {
        $items = [
            ['code' => 'chest_pain', 'label' => 'Chest pain or rapid breathing'],
            ['code' => 'fainting_weakness', 'label' => 'Confusion, severe shakiness, or fainting'],
            ['code' => 'severe_headache_vision', 'label' => 'Blurred vision or severe headache'],
            ['code' => 'excessive_thirst', 'label' => 'Excessive thirst or frequent urination'],
            ['code' => 'fatigue', 'label' => 'Unusual fatigue or drowsiness'],
            ['code' => 'did_not_fast', 'label' => 'Did not fast 8–12 hours before lab draw'],
        ];
    } elseif (str_contains($key, 'hemoglobin') || str_contains($key, 'hematocrit') || str_contains($key, 'rbc') || str_contains($key, 'platelet')) {
        $items = [
            ['code' => 'chest_pain', 'label' => 'Chest pain or racing heartbeat at rest'],
            ['code' => 'shortness_of_breath', 'label' => 'Shortness of breath'],
            ['code' => 'fainting_weakness', 'label' => 'Fainting or severe weakness'],
            ['code' => 'fatigue', 'label' => 'Persistent fatigue or pale appearance'],
            ['code' => 'dizziness', 'label' => 'Dizziness when standing up'],
            ['code' => 'easy_bruising', 'label' => 'Unusual bruising or bleeding'],
        ];
    } else {
        $items = [
            ['code' => 'chest_pain', 'label' => 'Chest pain, pressure, or tightness'],
            ['code' => 'shortness_of_breath', 'label' => 'Shortness of breath'],
            ['code' => 'severe_headache_vision', 'label' => 'Severe headache or vision changes'],
            ['code' => 'fainting_weakness', 'label' => 'Fainting, severe weakness, or numbness'],
            ['code' => 'fatigue', 'label' => 'Unusual fatigue or body weakness'],
            ['code' => 'mild_discomfort', 'label' => 'Mild discomfort related to this test'],
        ];
    }

    foreach ($items as &$item) {
        $item['red_flag'] = in_array($item['code'], $redFlags, true);
    }
    unset($item);
    return $items;
}

/** Return the clinic urgent-care instructions text + policy signoff status. */
function checkin_urgent_policy(?array $policies = null): array
{
    $catalog = $policies ?? clinical_policies();
    $pol = $catalog['symptom_escalation'] ?? [];
    return [
        'red_flag_codes' => $pol['red_flag_codes'] ?? ['chest_pain', 'shortness_of_breath', 'severe_headache_vision', 'fainting_weakness'],
        'instructions' => (string)($pol['urgent_instructions'] ?? 'Seek immediate in-person medical care for severe symptoms. This online inbox is asynchronous.'),
        'approved' => ($pol['approval_status'] ?? '') === 'approved',
        'version' => ($pol['policy_id'] ?? 'symptom_escalation') . '@' . ($pol['version'] ?? '1.0-draft'),
    ];
}

/** Find an existing non-resolved consultation for an employee + exact traceable finding source (if any). */
function existing_open_consultation_for_finding(PDO $db, int $employeeId, string $sourceKind, ?int $sourceRecordId, string $sourceItemKey): ?array
{
    if ($sourceRecordId === null || $sourceRecordId < 1) {
        return null;
    }
    return row($db, "SELECT * FROM consultations
        WHERE employee_id = ? AND source_kind = ? AND source_record_id = ? AND source_item_key = ?
          AND status <> 'resolved'
        ORDER BY id DESC LIMIT 1", [$employeeId, $sourceKind, $sourceRecordId, $sourceItemKey]);
}

/** Map active/open consultations by finding_key ('lab:{id}:{row}' or 'visit_bp:{id}') for an employee. */
function employee_open_consultations_by_finding(PDO $db, int $employeeId): array
{
    $list = rows($db, "SELECT id, source_kind, source_record_id, source_item_key, status, priority
        FROM consultations WHERE employee_id = ? AND status <> 'resolved' ORDER BY id DESC", [$employeeId]);
    $map = [];
    foreach ($list as $c) {
        $key = $c['source_kind'] === 'lab_result'
            ? 'lab:' . $c['source_record_id'] . ':' . $c['source_item_key']
            : $c['source_kind'] . ':' . $c['source_record_id'];
        if (!isset($map[$key])) {
            $map[$key] = $c;
        }
    }
    return $map;
}

/**
 * Create a new consultation + initial check-in atomically with strict idempotency.
 * Double-clicks, retries, or refreshes with the same idempotency_key or an existing open case
 * for the same finding return the existing consultation ID without creating duplicates.
 */
function create_consultation_checkin(
    PDO $db,
    array $employee,
    array $account,
    array $finding,
    array $input,
    ?array $policies = null
): array {
    $empId = (int)$employee['id'];
    if ((int)$finding['employee_id'] !== $empId) {
        throw new DomainException('That finding does not belong to your employee record.');
    }

    // Validate & normalize symptom selection (distinguishing 'unanswered' vs 'none' vs 'reported').
    $allowedSymptoms = checkin_symptoms_for_finding($finding, $policies);
    $symByCode = [];
    foreach ($allowedSymptoms as $s) {
        $symByCode[$s['code']] = $s;
    }
    $rawSyms = is_array($input['symptoms'] ?? null) ? $input['symptoms'] : [];
    $symNone = !empty($input['symptoms_none']) || in_array('none', $rawSyms, true);
    $pickedSyms = [];
    foreach ($rawSyms as $code) {
        if (is_string($code) && isset($symByCode[$code])) {
            $pickedSyms[$code] = $symByCode[$code]['label'];
        }
    }
    if ($symNone && $pickedSyms) {
        throw new DomainException('Choose either "None of these" or specific symptoms, not both.');
    }
    if ($symNone) {
        $symptomsState = 'none';
        $symptomsList = [];
    } elseif ($pickedSyms) {
        $symptomsState = 'reported';
        $symptomsList = array_values($pickedSyms);
    } else {
        $symptomsState = 'unanswered';
        $symptomsList = [];
    }

    // Re-evaluate red flags strictly on the server (independent of client-side JS!).
    $urgentPolicy = checkin_urgent_policy($policies);
    $redFlagCodes = $urgentPolicy['red_flag_codes'];
    $redFlagTriggered = false;
    foreach (array_keys($pickedSyms) as $code) {
        if (in_array($code, $redFlagCodes, true)) {
            $redFlagTriggered = true;
            break;
        }
    }
    if (($finding['urgency'] ?? 'none') === 'urgent') {
        $redFlagTriggered = true;
    }

    // Validate mood/stress selection (distinguishing 'unanswered' vs 'none' vs 'reported').
    $rawMoods = is_array($input['moods'] ?? null) ? $input['moods'] : [];
    $moodNone = !empty($input['mood_none']) || in_array('none', $rawMoods, true);
    $pickedMoods = [];
    foreach ($rawMoods as $code) {
        if (is_string($code) && isset(CHECKIN_MOOD_OPTIONS[$code])) {
            $pickedMoods[$code] = CHECKIN_MOOD_OPTIONS[$code];
        }
    }
    if ($moodNone && $pickedMoods) {
        throw new DomainException('Choose either "None of these / Prefer not to answer" or mood/stress options, not both.');
    }
    if ($moodNone) {
        $moodState = 'none';
        $moodList = [];
    } elseif ($pickedMoods) {
        $moodState = 'reported';
        $moodList = array_values($pickedMoods);
    } else {
        $moodState = 'unanswered';
        $moodList = [];
    }

    $sleep = is_string($input['sleep_hours'] ?? null) && isset(CHECKIN_SLEEP_OPTIONS[$input['sleep_hours']])
        ? $input['sleep_hours'] : '';
    $meds = is_string($input['med_adherence'] ?? null) && isset(CHECKIN_MED_OPTIONS[$input['med_adherence']])
        ? $input['med_adherence'] : '';
    $note = trim((string)($input['employee_note'] ?? ''));
    if (strlen($note) > 1500) {
        throw new DomainException('Keep your check-in note within 1,500 characters.');
    }

    // Priority is strictly independent of status and assignment.
    // Never infer 'urgent' from a high/low lab comparison alone: require red-flag symptoms or approved urgent vital policy.
    $priority = $redFlagTriggered ? 'urgent'
        : (($symptomsState === 'reported' || in_array($finding['comparison'], ['above_range', 'below_range'], true)) ? 'elevated' : 'routine');

    $rawKey = trim((string)($input['idempotency_key'] ?? ''));
    if ($rawKey === '' || !preg_match('/\A[a-zA-Z0-9_\-]{12,64}\z/', $rawKey)) {
        $rawKey = 'chk_' . bin2hex(random_bytes(16));
    }

    $db->beginTransaction();
    try {
        // 1. Exact idempotency replay check (double-click / retry / refresh).
        $dupByKey = row($db, 'SELECT id, red_flag_triggered FROM consultations WHERE idempotency_key = ? FOR UPDATE', [$rawKey]);
        if ($dupByKey) {
            $db->commit();
            return ['id' => (int)$dupByKey['id'], 'created' => false, 'red_flag' => (bool)$dupByKey['red_flag_triggered']];
        }

        // 2. Existing active consultation for the exact same employee + finding source.
        $dupSource = row($db, "SELECT id, red_flag_triggered FROM consultations
            WHERE employee_id = ? AND source_kind = ? AND source_record_id = ? AND source_item_key = ?
              AND status <> 'resolved'
            ORDER BY id DESC LIMIT 1 FOR UPDATE", [
            $empId, $finding['source_kind'], (int)$finding['source_record_id'], (string)$finding['source_item_key'],
        ]);
        if ($dupSource) {
            $db->commit();
            return ['id' => (int)$dupSource['id'], 'created' => false, 'red_flag' => (bool)$dupSource['red_flag_triggered']];
        }

        $now = date('Y-m-d H:i:s');
        execute($db, 'INSERT INTO consultations (
                employee_id, idempotency_key, source_kind, source_record_id, source_item_key,
                trigger_metric, trigger_value, trigger_unit, trigger_measured_at, trigger_range,
                trigger_printed_flag, trigger_comparison, trigger_rule_version,
                priority, status, assigned_role,
                symptoms_state, symptoms_json, red_flag_triggered,
                mood_state, mood_json, sleep_hours, med_adherence, employee_note,
                last_activity_at, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $empId,
            $rawKey,
            (string)$finding['source_kind'],
            (int)$finding['source_record_id'] ?: null,
            (string)$finding['source_item_key'],
            substr((string)$finding['metric_name'], 0, 120),
            substr((string)$finding['value_raw'], 0, 80),
            substr((string)$finding['unit'], 0, 40),
            $finding['measured_at'],
            substr((string)$finding['applicable_range'], 0, 200),
            substr((string)$finding['printed_flag'], 0, 60),
            substr((string)$finding['comparison'], 0, 32),
            substr((string)$finding['rule_version'], 0, 80),
            $priority,
            'open',
            'nurse',
            $symptomsState,
            $symptomsList ? json_encode($symptomsList, JSON_THROW_ON_ERROR) : null,
            $redFlagTriggered ? 1 : 0,
            $moodState,
            $moodList ? json_encode($moodList, JSON_THROW_ON_ERROR) : null,
            $sleep,
            $meds,
            $note,
            $now,
            $now,
        ]);
        $consultId = (int)$db->lastInsertId();

        // If employee included a note, also add it as the first visible conversation entry.
        if ($note !== '') {
            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 0, ?)', [$consultId, (int)$account['id'], 'personnel', $note, $now]);
        }

        // Audit metadata only — never copy medical note prose into record_events.
        record_event($db, (int)$account['id'], 'consultation', $consultId, $redFlagTriggered ? 'created_urgent' : 'created');
        $db->commit();
        return ['id' => $consultId, 'created' => true, 'red_flag' => $redFlagTriggered];
    } catch (PDOException $error) {
        $db->rollBack();
        // Recover cleanly from concurrent UNIQUE(idempotency_key) race.
        if ($error->getCode() === '23000') {
            $race = row($db, 'SELECT id, red_flag_triggered FROM consultations WHERE idempotency_key = ?', [$rawKey]);
            if ($race) {
                return ['id' => (int)$race['id'], 'created' => false, 'red_flag' => (bool)$race['red_flag_triggered']];
            }
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

// --- 3. Privacy-Scoped Queries, Clinic Triage Queue & Workflow Transitions ---

/**
 * Load one consultation with its employee metadata and messages.
 * Privacy boundary: when $includeInternalNotes is false (personnel), SQL explicitly excludes is_internal_note = 1
 * and strips private clinic assessment/diagnosis/plan/prescription fields so internal notes never reach employee views.
 */
function consultation_by_id(PDO $db, int $id, bool $includeInternalNotes): ?array
{
    $record = row($db, 'SELECT c.*, e.full_name, e.employee_no, e.office, e.sex, e.birth_date, e.contact_no,
            a.display_name AS assigned_name,
            ea.email AS employee_email,
            ass.display_name AS assessed_by_name
        FROM consultations c
        JOIN employees e ON e.id = c.employee_id
        LEFT JOIN accounts a ON a.id = c.assigned_account_id
        LEFT JOIN accounts ea ON ea.employee_id = e.id
        LEFT JOIN accounts ass ON ass.id = c.assessed_by
        WHERE c.id = ?', [$id]);
    if (!$record) {
        return null;
    }
    $noteSql = $includeInternalNotes ? '' : ' AND m.is_internal_note = 0';
    $record['messages'] = rows($db, "SELECT m.id, m.consultation_id, m.sender_account_id, m.sender_role, m.body,
            m.is_internal_note, m.created_at, u.display_name AS sender_name
        FROM consultation_messages m
        JOIN accounts u ON u.id = m.sender_account_id
        WHERE m.consultation_id = ?{$noteSql}
        ORDER BY m.id ASC", [$id]);
    $record['symptoms'] = $record['symptoms_json'] ? (json_decode((string)$record['symptoms_json'], true) ?: []) : [];
    $record['moods'] = $record['mood_json'] ? (json_decode((string)$record['mood_json'], true) ?: []) : [];
    $record['health_history'] = !empty($record['health_history_json']) ? (json_decode((string)$record['health_history_json'], true) ?: null) : null;

    if (!$includeInternalNotes) {
        // Strictly keep private clinic notes, diagnosis, plan, and unshared prescriptions away from employee views.
        $record['clinical_assessment'] = null;
        $record['diagnosis_status'] = 'pending';
        $record['diagnosis_code'] = '';
        $record['diagnosis_text'] = '';
        $record['clinical_plan'] = null;
        $record['clinical_prescription'] = '';
        $record['assessed_by'] = null;
        $record['assessed_at'] = null;
        $record['assessed_by_name'] = null;
    }
    return $record;
}

/**
 * List clinic consultations ordered by urgency (urgent -> elevated -> routine) and longest waiting time first.
 * Excludes any case belonging to the signed-in clinician's own linked employee record from clinic-triage actions.
 */
function clinic_consultation_queue(PDO $db, array $user, string $filter = 'active'): array
{
    $where = match ($filter) {
        'urgent' => "c.status <> 'resolved' AND c.priority = 'urgent'",
        'escalated' => "c.status = 'escalated_doctor'",
        'waiting' => "c.status = 'waiting_employee'",
        'resolved' => "c.status = 'resolved'",
        'mine' => $user['role'] === 'doctor'
            ? "c.status <> 'resolved' AND (c.assigned_role = 'doctor' OR c.status = 'escalated_doctor' OR c.priority = 'urgent')"
            : "c.status <> 'resolved' AND c.assigned_role = 'nurse'",
        default => "c.status <> 'resolved'",
    };
    $order = $filter === 'resolved'
        ? 'c.resolved_at DESC, c.id DESC'
        : "FIELD(c.priority, 'urgent', 'elevated', 'routine') ASC, FIELD(c.status, 'escalated_doctor', 'open', 'waiting_employee') ASC, c.last_activity_at ASC, c.id ASC";

    return rows($db, "SELECT c.*, e.full_name, e.employee_no, e.office,
            (SELECT COUNT(*) FROM consultation_messages m WHERE m.consultation_id = c.id AND m.is_internal_note = 0) AS public_msg_count,
            (SELECT COUNT(*) FROM consultation_messages m WHERE m.consultation_id = c.id AND m.is_internal_note = 1) AS internal_note_count
        FROM consultations c JOIN employees e ON e.id = c.employee_id
        WHERE {$where}
        ORDER BY {$order} LIMIT 100");
}

/** Role-scoped clinic queue badge counts (excludes internal notes from public counts). */
function clinic_consultation_counts(PDO $db, array $user): array
{
    $row = row($db, "SELECT
            SUM(CASE WHEN status <> 'resolved' THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN status <> 'resolved' AND priority = 'urgent' THEN 1 ELSE 0 END) AS urgent,
            SUM(CASE WHEN status = 'escalated_doctor' THEN 1 ELSE 0 END) AS escalated,
            SUM(CASE WHEN status = 'waiting_employee' THEN 1 ELSE 0 END) AS waiting,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved,
            SUM(CASE WHEN status <> 'resolved' AND (assigned_role = 'doctor' OR status = 'escalated_doctor' OR priority = 'urgent') THEN 1 ELSE 0 END) AS doctor_focus,
            SUM(CASE WHEN status <> 'resolved' AND assigned_role = 'nurse' THEN 1 ELSE 0 END) AS nurse_focus
        FROM consultations");
    return [
        'active' => (int)($row['active'] ?? 0),
        'urgent' => (int)($row['urgent'] ?? 0),
        'escalated' => (int)($row['escalated'] ?? 0),
        'waiting' => (int)($row['waiting'] ?? 0),
        'resolved' => (int)($row['resolved'] ?? 0),
        'mine' => $user['role'] === 'doctor' ? (int)($row['doctor_focus'] ?? 0) : (int)($row['nurse_focus'] ?? 0),
    ];
}

/** List consultations owned by one employee (strictly public message counts only — zero internal note leakage). */
function employee_consultations(PDO $db, int $employeeId): array
{
    return rows($db, "SELECT c.id, c.employee_id, c.reason_code, c.reason_other, c.onset_window,
            c.source_kind, c.source_record_id, c.source_item_key,
            c.trigger_metric, c.trigger_value, c.trigger_unit, c.trigger_measured_at, c.trigger_range,
            c.trigger_printed_flag, c.trigger_comparison, c.priority, c.status, c.assigned_role,
            c.reported_diagnosis, c.followup_date, c.linked_visit_id, c.last_activity_at, c.created_at, c.resolved_at,
            (SELECT COUNT(*) FROM consultation_messages m WHERE m.consultation_id = c.id AND m.is_internal_note = 0) AS message_count,
            (SELECT m.body FROM consultation_messages m WHERE m.consultation_id = c.id AND m.is_internal_note = 0 ORDER BY m.id DESC LIMIT 1) AS last_public_preview,
            (SELECT m.sender_role FROM consultation_messages m WHERE m.consultation_id = c.id AND m.is_internal_note = 0 ORDER BY m.id DESC LIMIT 1) AS last_public_sender
        FROM consultations c
        WHERE c.employee_id = ?
        ORDER BY (c.status = 'resolved') ASC, c.last_activity_at DESC, c.id DESC LIMIT 50", [$employeeId]);
}

/**
 * Count active consultations awaiting employee attention (status = 'waiting_employee' OR latest
 * public clinic reply came from a nurse/doctor). Strictly excludes internal notes at SQL level.
 */
function employee_consultation_attention_count(PDO $db, int $employeeId): int
{
    $row = row($db, "SELECT COUNT(*) AS c
        FROM consultations c
        WHERE c.employee_id = ?
          AND c.status <> 'resolved'
          AND (
              c.status = 'waiting_employee'
              OR (
                  SELECT m.sender_role
                  FROM consultation_messages m
                  WHERE m.consultation_id = c.id AND m.is_internal_note = 0
                  ORDER BY m.id DESC LIMIT 1
              ) IN ('nurse', 'doctor')
          )", [$employeeId]);
    return (int)($row['c'] ?? 0);
}

/**
 * Enforce server-side consultation workflow transitions & role permissions.
 *
 * Allowed operations:
 * - 'employee_reply'   (personnel owner only; returns 'waiting_employee' -> 'open' while keeping priority & assignment)
 * - 'clinic_reply'     (nurse or doctor; public reply; optional next_status 'open'|'waiting_employee' + optional followup_date)
 * - 'internal_note'    (nurse or doctor; private internal note, never changes public status or visible to personnel)
 * - 'escalate_doctor'  (nurse only; transitions open/waiting -> escalated_doctor, assigned_role='doctor', optional internal note + optional public notice)
 * - 'resolve'          (doctor only; transitions active case -> resolved)
 */
function perform_consultation_action(PDO $db, int $consultId, array $account, string $op, array $input, bool $actingAsClinic): void
{
    $role = (string)$account['role'];
    $actorId = (int)$account['id'];
    $actorEmpId = !empty($account['employee_id']) ? (int)$account['employee_id'] : null;

    $db->beginTransaction();
    try {
        $c = row($db, 'SELECT * FROM consultations WHERE id = ? FOR UPDATE', [$consultId]);
        if (!$c) {
            throw new DomainException('That consultation could not be found.');
        }

        // Strict permission checks on the locked row.
        if ($op === 'employee_reply') {
            if ($actorEmpId === null || (int)$c['employee_id'] !== $actorEmpId) {
                throw new RuntimeException('403:You can only reply to your own consultation.');
            }
            if ($c['status'] === 'resolved') {
                throw new DomainException('This consultation is already resolved.');
            }
            $body = trim((string)($input['body'] ?? ''));
            if ($body === '' || strlen($body) > 2000) {
                throw new DomainException('Enter a reply up to 2,000 characters.');
            }
            $now = date('Y-m-d H:i:s');
            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 0, ?)', [$consultId, $actorId, 'personnel', $body, $now]);
            // Employee reply returns a waiting case to clinic attention while retaining priority AND assignment!
            $newStatus = $c['status'] === 'waiting_employee'
                ? ($c['assigned_role'] === 'doctor' ? 'escalated_doctor' : 'open')
                : $c['status'];
            execute($db, 'UPDATE consultations SET status = ?, last_activity_at = ? WHERE id = ?', [$newStatus, $now, $consultId]);
            record_event($db, $actorId, 'consultation', $consultId, 'employee_replied');
            $db->commit();
            return;
        }

        // All remaining operations require active clinic privilege (nurse or doctor) AND forbid self-triage!
        if (!$actingAsClinic || !in_array($role, ['nurse', 'doctor'], true)) {
            throw new RuntimeException('403:Clinic authorization is required for this action.');
        }
        if ($actorEmpId !== null && (int)$c['employee_id'] === $actorEmpId) {
            throw new RuntimeException('403:Clinic staff cannot clinically triage or resolve their own personal consultation.');
        }

        $now = date('Y-m-d H:i:s');

        if ($op === 'internal_note') {
            $body = trim((string)($input['body'] ?? ''));
            if ($body === '' || strlen($body) > 2000) {
                throw new DomainException('Enter an internal clinical note up to 2,000 characters.');
            }
            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 1, ?)', [$consultId, $actorId, $role, $body, $now]);
            record_event($db, $actorId, 'consultation', $consultId, 'internal_note_added');
            $db->commit();
            return;
        }

        if ($c['status'] === 'resolved') {
            throw new DomainException('This consultation is already resolved.');
        }

        if ($op === 'save_assessment') {
            $assessment = trim((string)($input['clinical_assessment'] ?? ''));
            $plan = trim((string)($input['clinical_plan'] ?? ''));
            $followup = trim((string)($input['followup_date'] ?? ''));
            $diagStatus = (string)($input['diagnosis_status'] ?? 'pending');
            $diagCode = trim((string)($input['diagnosis_code'] ?? ''));
            $diagText = trim((string)($input['diagnosis_text'] ?? ''));
            $diagOther = trim((string)($input['diagnosis_other'] ?? ''));
            $prescription = trim((string)($input['clinical_prescription'] ?? ''));

            if (strlen($assessment) > 3000) {
                throw new DomainException('Keep clinical assessment notes within 3,000 characters.');
            }
            if (strlen($plan) > 3000) {
                throw new DomainException('Keep clinical plan or advice within 3,000 characters.');
            }
            if ($followup !== '' && (!valid_date($followup) || (int)substr($followup, 0, 4) < 1900 || (int)substr($followup, 0, 4) > 2099)) {
                throw new DomainException('Enter a valid follow-up date.');
            }

            if ($role !== 'doctor') {
                // Enforce portal clinician roles: only Clinic Doctor may enter/confirm diagnosis or prescribe.
                if ($diagStatus !== 'pending' || $diagText !== '' || $diagOther !== '' || $diagCode !== '' || $prescription !== '') {
                    throw new RuntimeException('403:Only a clinic doctor can enter a medical diagnosis or prescribe medicines.');
                }
                if ($assessment === '' && $plan === '' && $followup === '') {
                    throw new DomainException('Enter a clinical assessment, plan, or follow-up date before saving.');
                }
                execute($db, 'UPDATE consultations
                    SET clinical_assessment = ?, clinical_plan = ?, followup_date = ?,
                        assessed_by = ?, assessed_at = ?
                    WHERE id = ?', [
                    $assessment !== '' ? $assessment : null,
                    $plan !== '' ? $plan : null,
                    $followup !== '' ? $followup : null,
                    $actorId,
                    $now,
                    $consultId,
                ]);
            } else {
                if (!in_array($diagStatus, ['pending', 'working', 'confirmed'], true)) {
                    $diagStatus = 'pending';
                }
                if (strlen($prescription) > 1000) {
                    throw new DomainException('Keep prescribed medicines within 1,000 characters.');
                }
                $resolvedDiagCode = '';
                $resolvedDiagText = '';
                if ($diagStatus !== 'pending') {
                    if (CLINIC_APPROVED_DIAGNOSES && $diagCode !== '' && $diagCode !== 'other') {
                        if (!isset(CLINIC_APPROVED_DIAGNOSES[$diagCode])) {
                            throw new DomainException('Choose a diagnosis from the list or select Other.');
                        }
                        $resolvedDiagCode = $diagCode;
                        $resolvedDiagText = CLINIC_APPROVED_DIAGNOSES[$diagCode];
                    } else {
                        $resolvedDiagCode = $diagCode === 'other' ? 'other' : 'clinician_entered';
                        $resolvedDiagText = $diagCode === 'other' ? $diagOther : $diagText;
                        if ($resolvedDiagText === '' && $diagOther !== '') {
                            $resolvedDiagText = $diagOther;
                        }
                        if ($resolvedDiagText === '') {
                            throw new DomainException('Enter a clinician diagnosis, or leave Diagnosis set to Pending.');
                        }
                        if (strlen($resolvedDiagText) > 500) {
                            throw new DomainException('Keep the diagnosis within 500 characters.');
                        }
                    }
                }
                if ($assessment === '' && $plan === '' && $resolvedDiagText === '' && $prescription === '' && $followup === '') {
                    throw new DomainException('Enter an assessment, diagnosis, plan, prescription, or follow-up date before saving.');
                }
                execute($db, 'UPDATE consultations
                    SET clinical_assessment = ?, diagnosis_status = ?, diagnosis_code = ?, diagnosis_text = ?,
                        clinical_plan = ?, clinical_prescription = ?, followup_date = ?,
                        assessed_by = ?, assessed_at = ?
                    WHERE id = ?', [
                    $assessment !== '' ? $assessment : null,
                    $diagStatus,
                    substr($resolvedDiagCode, 0, 120),
                    substr($resolvedDiagText, 0, 500),
                    $plan !== '' ? $plan : null,
                    $prescription,
                    $followup !== '' ? $followup : null,
                    $actorId,
                    $now,
                    $consultId,
                ]);
            }
            record_event($db, $actorId, 'consultation', $consultId, 'assessment_saved');
            $db->commit();
            return;
        }

        if ($op === 'clinic_reply') {
            $body = trim((string)($input['body'] ?? ''));
            if ($body === '' || strlen($body) > 2000) {
                throw new DomainException('Enter a message for the employee (up to 2,000 characters).');
            }
            $wantWaiting = ($input['next_status'] ?? '') === 'waiting_employee';
            $followup = trim((string)($input['followup_date'] ?? ''));
            if ($followup !== '' && (!valid_date($followup) || (int)substr($followup, 0, 4) < 1900 || (int)substr($followup, 0, 4) > 2099)) {
                throw new DomainException('Enter a valid follow-up date.');
            }
            $newStatus = $wantWaiting ? 'waiting_employee' : $c['status'];
            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 0, ?)', [$consultId, $actorId, $role, $body, $now]);
            execute($db, 'UPDATE consultations SET status = ?, assigned_account_id = COALESCE(assigned_account_id, ?),
                followup_date = COALESCE(?, followup_date), last_activity_at = ? WHERE id = ?', [
                $newStatus, $actorId, $followup !== '' ? $followup : null, $now, $consultId,
            ]);
            record_event($db, $actorId, 'consultation', $consultId, $wantWaiting ? 'waiting_employee' : 'clinic_replied');
            $db->commit();
            return;
        }

        if ($op === 'escalate_doctor') {
            if ($role !== 'nurse') {
                throw new RuntimeException('403:Escalation to doctor is a nurse triage action.');
            }
            if (!in_array($c['status'], ['open', 'waiting_employee'], true)) {
                throw new DomainException('This consultation is already escalated or resolved.');
            }
            $internalNote = trim((string)($input['internal_note'] ?? ''));
            if ($internalNote === '' || strlen($internalNote) > 2000) {
                throw new DomainException('Add a private clinical triage note for the doctor when escalating.');
            }
            $newPriority = in_array($input['priority'] ?? '', ['routine', 'elevated', 'urgent'], true)
                ? (string)$input['priority']
                : ($c['priority'] === 'routine' ? 'elevated' : (string)$c['priority']);

            execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                VALUES (?, ?, ?, ?, 1, ?)', [$consultId, $actorId, 'nurse', $internalNote, $now]);
            $publicNote = trim((string)($input['public_note'] ?? ''));
            if ($publicNote !== '') {
                execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                    VALUES (?, ?, ?, ?, 0, ?)', [$consultId, $actorId, 'nurse', substr($publicNote, 0, 2000), $now]);
            }
            execute($db, "UPDATE consultations SET status = 'escalated_doctor', assigned_role = 'doctor',
                priority = ?, last_activity_at = ? WHERE id = ?", [$newPriority, $now, $consultId]);
            record_event($db, $actorId, 'consultation', $consultId, 'escalated_doctor');
            $db->commit();
            return;
        }

        if ($op === 'resolve') {
            if ($role !== 'doctor') {
                throw new RuntimeException('403:Only a clinic doctor can resolve a consultation.');
            }
            $closing = trim((string)($input['closing_note'] ?? ''));
            if ($closing !== '') {
                execute($db, 'INSERT INTO consultation_messages (consultation_id, sender_account_id, sender_role, body, is_internal_note, created_at)
                    VALUES (?, ?, ?, ?, 0, ?)', [$consultId, $actorId, 'doctor', substr($closing, 0, 2000), $now]);
            }
            execute($db, "UPDATE consultations SET status = 'resolved', assigned_role = 'doctor', assigned_account_id = ?,
                resolved_at = ?, last_activity_at = ? WHERE id = ?", [$actorId, $now, $now, $consultId]);
            record_event($db, $actorId, 'consultation', $consultId, 'resolved');
            $db->commit();
            return;
        }

        throw new DomainException('Unsupported consultation action.');
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/**
 * Fetch dated prior AND newer approved measurements for the same clinical metric as a consultation's trigger
 * so clinicians see full longitudinal context without overwriting the immutable triggering observation.
 */
function consultation_context_readings(PDO $db, array $consultation, array $employee): array
{
    $empId = (int)$employee['id'];
    $kind = (string)$consultation['source_kind'];
    $trigDate = $consultation['trigger_measured_at'];
    $out = ['prior' => [], 'newer' => []];

    if ($kind === 'lab_result') {
        $metricKey = lab_test_key((string)$consultation['trigger_metric']);
        $rows = rows($db, "SELECT r.id, r.report_no, r.report_date, t.row_order, t.test_name, t.result_value, t.unit, t.reference_range, t.remark
            FROM reports r JOIN report_results t ON t.report_id = r.id
            WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory'
            ORDER BY (r.report_date IS NULL) ASC, r.report_date DESC, r.id DESC", [$empId]);
        foreach ($rows as $r) {
            if (lab_test_key((string)$r['test_name']) !== $metricKey) {
                continue;
            }
            if ((int)$r['id'] === (int)$consultation['source_record_id'] && (string)$r['row_order'] === (string)$consultation['source_item_key']) {
                continue;
            }
            $item = [
                'date' => $r['report_date'],
                'value' => trim($r['result_value'] . ' ' . $r['unit']),
                'reference_range' => $r['reference_range'],
                'report_id' => (int)$r['id'],
                'report_no' => $r['report_no'] ?: 'Report #' . $r['id'],
            ];
            if ($trigDate && $r['report_date'] && $r['report_date'] > $trigDate) {
                $out['newer'][] = $item;
            } elseif ($trigDate && $r['report_date'] === $trigDate && (int)$r['id'] > (int)$consultation['source_record_id']) {
                $out['newer'][] = $item;
            } else {
                $out['prior'][] = $item;
            }
        }
    } elseif ($kind === 'visit_bp') {
        $visits = rows($db, 'SELECT id, visit_date, systolic, diastolic FROM visits
            WHERE employee_id = ? AND systolic IS NOT NULL AND diastolic IS NOT NULL
            ORDER BY visit_date DESC, id DESC LIMIT 12', [$empId]);
        foreach ($visits as $v) {
            if ((int)$v['id'] === (int)$consultation['source_record_id']) {
                continue;
            }
            $item = ['date' => $v['visit_date'], 'value' => $v['systolic'] . '/' . $v['diastolic'] . ' mmHg', 'visit_id' => (int)$v['id']];
            if ($trigDate && $v['visit_date'] > $trigDate) {
                $out['newer'][] = $item;
            } else {
                $out['prior'][] = $item;
            }
        }
    }
    $out['prior'] = array_slice($out['prior'], 0, 5);
    $out['newer'] = array_slice($out['newer'], 0, 5);
    return $out;
}

/**
 * Build read-only prefill data for ?page=visit_new when a doctor initiates an official SOAP visit
 * from a consultation. NEVER creates a visit row! Clearly separates patient-reported check-in details
 * (Subjective) from dated historical measurements (Objective), leaving clinician Assessment, Plan,
 * Treatment, Prescription, Disposition, License, and PTR blank for doctor completion.
 */
function consultation_prefill_visit(PDO $db, array $consultation, array $employee): array
{
    $isGeneral = ($consultation['source_kind'] ?? '') === 'general';
    $reasonDisplay = consultation_reason_display($consultation);
    $dateStr = $consultation['trigger_measured_at'] ? display_date($consultation['trigger_measured_at']) : 'Date missing';
    $compLabel = match ($consultation['trigger_comparison']) {
        'above_range' => "Above lab's range",
        'below_range' => "Below lab's range",
        'within_range' => "Within lab's range",
        default => 'Needs clinician review',
    };
    $trigLine = $isGeneral
        ? $reasonDisplay
        : trim($consultation['trigger_metric'] . ': ' . $consultation['trigger_value'] . ' ' . $consultation['trigger_unit'])
            . ($consultation['trigger_range'] !== '' ? " (Ref: {$consultation['trigger_range']})" : '')
            . " — {$compLabel} [{$dateStr}]";

    $symText = match ($consultation['symptoms_state']) {
        'none' => 'Denied listed symptoms',
        'reported' => implode(', ', $consultation['symptoms']),
        default => 'Not answered',
    };
    $moodText = match ($consultation['mood_state']) {
        'none' => 'None reported / declined',
        'reported' => implode(', ', $consultation['moods']),
        default => 'Not answered',
    };
    $sleepText = CHECKIN_SLEEP_OPTIONS[$consultation['sleep_hours']] ?? 'Not answered';
    $medText = CHECKIN_MED_OPTIONS[$consultation['med_adherence']] ?? 'Not answered';

    $subjectiveLines = [
        'Patient-reported online check-in (' . display_date(substr((string)$consultation['created_at'], 0, 10)) . '):',
        '- Reason: ' . $reasonDisplay . (!empty($consultation['onset_window']) && isset(CONSULT_ONSET_OPTIONS[$consultation['onset_window']]) ? ' (Onset: ' . CONSULT_ONSET_OPTIONS[$consultation['onset_window']] . ')' : ''),
        '- Symptoms reported: ' . $symText . ($consultation['red_flag_triggered'] ? ' [Red-flag symptom checked]' : ''),
    ];
    if (!$isGeneral || $consultation['mood_state'] !== 'unanswered') {
        $subjectiveLines[] = '- Past 1-2 weeks mood/stress: ' . $moodText;
        $subjectiveLines[] = '- Sleep pattern: ' . $sleepText;
        $subjectiveLines[] = '- Medication adherence: ' . $medText;
    }
    if (!empty($consultation['reported_diagnosis'])) {
        $subjectiveLines[] = '- Employee-reported previously diagnosed condition: ' . $consultation['reported_diagnosis'];
    }
    if ($consultation['employee_note'] !== '') {
        $subjectiveLines[] = '- Patient note: ' . $consultation['employee_note'];
    }

    $ctx = consultation_context_readings($db, $consultation, $employee);
    $objectiveLines = [];
    if (!$isGeneral) {
        $objectiveLines[] = 'Historical triggering record (verify clinically):';
        $objectiveLines[] = '- ' . $trigLine;
        if ($consultation['trigger_printed_flag'] !== '') {
            $objectiveLines[] = '- Printed laboratory flag: ' . $consultation['trigger_printed_flag'];
        }
        foreach ($ctx['newer'] as $nw) {
            $objectiveLines[] = '- Newer reading (' . ($nw['date'] ? display_date($nw['date']) : 'Date missing') . '): ' . $nw['value'];
        }
        foreach (array_slice($ctx['prior'], 0, 2) as $pr) {
            $objectiveLines[] = '- Prior reading (' . ($pr['date'] ? display_date($pr['date']) : 'Date missing') . '): ' . $pr['value'];
        }
    } elseif (!empty($consultation['health_history']['vitals_snapshot'])) {
        $vs = $consultation['health_history']['vitals_snapshot'];
        $vParts = [];
        if (!empty($vs['bp_display'])) $vParts[] = 'BP ' . $vs['bp_display'];
        if (!empty($vs['pulse'])) $vParts[] = 'Pulse ' . $vs['pulse'] . ' bpm';
        if (!empty($vs['bmi'])) $vParts[] = 'BMI ' . $vs['bmi'];
        if ($vParts) {
            $src = trim((string)($consultation['health_history']['source_label'] ?? 'APE profile'));
            $objectiveLines[] = "Historical {$src} measurements (verify clinically): " . implode(' · ', $vParts);
        }
    }

    $defaultReason = match ($consultation['reason_code'] ?? '') {
        'symptoms' => 'Acute illness consultation',
        'followup' => 'Follow-up checkup',
        'medication' => 'Medication refill',
        'ape' => 'Preventive care',
        default => $consultation['source_kind'] === 'visit_bp' ? 'Chronic disease monitoring' : 'Laboratory interpretation',
    };

    return [
        'employee_id' => (int)$consultation['employee_id'],
        'consultation_id' => (int)$consultation['id'],
        'visit_date' => date('Y-m-d'),
        'reason' => $defaultReason,
        'chief_complaint' => substr("Follow-up on online check-in #{$consultation['id']} — {$trigLine}", 0, 1000),
        'subjective_findings' => substr(implode("\n", $subjectiveLines), 0, 2000),
        'objective_findings' => substr(implode("\n", $objectiveLines), 0, 2000),
        // Leave clinical assessment, plan, treatment, prescription, disposition, license/PTR strictly blank for doctor verification.
        'assessment' => '',
        'plan' => '',
        'treatment' => '',
        'prescription' => '',
        'disposition' => '',
        'followup_date' => (string)($consultation['followup_date'] ?? ''),
        'share_guidance' => '',
    ];
}
