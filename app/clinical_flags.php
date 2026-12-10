<?php
declare(strict_types=1);

/**
 * Shared Server-Side Traceable Clinical Findings Evaluator (Section 3).
 *
 * Used uniformly by:
 * - Personnel "My health" dashboard (?page=health)
 * - Report details (?page=report)
 * - Clinic Employee Chart (?page=chart)
 * - Pre-consultation Check-In & Clinic Consultation workspace (?page=checkin, ?page=consults, ?page=consult)
 *
 * Strict clinical safety principles:
 * 1. Only evaluates APPROVED laboratory reports (review_status = 'reviewed', document_type = 'laboratory')
 *    and clinician-recorded visit vitals. Pending OCR drafts are NEVER evaluated.
 * 2. Printed laboratory flag, calculated range comparison, and urgency are kept as distinct fields.
 *    Never infers a diagnosis or urgency from a high/low lab comparison alone.
 * 3. Conservative fallback: qualitative tests, censored values crossing bounds, missing units,
 *    incompatible units, sex-specific ranges without recorded sex, conflicting printed flags,
 *    or pending-signoff clinic policies ALWAYS return `needs_clinician_review`.
 *    Missing data NEVER returns `within_range`.
 */

const UNITLESS_EVAL_TESTS = [
    'specific gravity', 'sp. gravity', 'sp gravity', 'spgravity', 'ph',
    'hematocrit', 'segmenters', 'neutrophil', 'neutrophils', 'lymphocyte', 'lymphocytes',
    'monocyte', 'monocytes', 'eosinophil', 'eosinophils', 'basophil', 'basophils',
];

/** Canonicalize clinical unit strings strictly for equivalence checks (never converts values between unit systems). */
function canonical_unit_key(string $unit): string
{
    $u = strtolower(trim(preg_replace('/\s+/', '', $unit) ?? ''));
    $u = str_replace(['µ', 'μ', '×'], ['u', 'u', 'x'], $u);
    return match ($u) {
        'mg/dl' => 'mg/dl',
        'mmol/l' => 'mmol/l',
        'umol/l' => 'umol/l',
        'g/l' => 'g/l',
        'g/dl' => 'g/dl',
        'u/l', 'iu/l' => $u,
        'meq/l' => 'meq/l',
        'miu/l' => 'miu/l',
        'ng/ml' => 'ng/ml',
        'pg/ml' => 'pg/ml',
        '%' => '%',
        'fl' => 'fl',
        'pg' => 'pg',
        'x10^9/l', '10^9/l' => 'x10^9/l',
        'x10^12/l', '10^12/l' => 'x10^12/l',
        '/ul', 'cells/ul' => '/ul',
        '/hpf' => '/hpf',
        '/lpf' => '/lpf',
        'mmhg' => 'mmhg',
        'kg/m2', 'kg/m^2', 'kg/m²' => 'kg/m^2',
        default => $u,
    };
}

/** Extract any explicit printed lab flag token ('High', 'Low', 'H', 'L', 'Critical') separately from free-text remarks. */
function extract_printed_lab_flag(string $remark): string
{
    $r = trim($remark);
    if ($r === '') {
        return '';
    }
    if (preg_match('/\b(critical(?:\s+high|\s+low)?|high|low)\b/i', $r, $m)) {
        return ucwords(strtolower($m[1]));
    }
    if (preg_match('/(?:^|\s|\()([HL])(?:\)|\s|$)/', $r, $m)) {
        return $m[1] === 'H' ? 'High' : 'Low';
    }
    return '';
}

/** Parse a printed result value into an exact number or censored bound ('<', '<=', '>', '>='). */
function parse_measured_value(string $raw): array
{
    $v = trim($raw);
    if ($v === '') {
        return ['kind' => 'missing'];
    }
    $cleanNum = str_replace(',', '', $v);
    if (preg_match('/\A([+-]?\d+(?:\.\d+)?)\z/', $cleanNum, $m)) {
        return ['kind' => 'exact', 'value' => (float)$m[1], 'op' => '='];
    }
    if (preg_match('/\A(<=|>=|<|>|≤|≥)\s*([+-]?\d+(?:\.\d+)?)\z/u', $cleanNum, $m)) {
        $op = match ($m[1]) {
            '≤' => '<=',
            '≥' => '>=',
            default => $m[1],
        };
        return ['kind' => 'censored', 'value' => (float)$m[2], 'op' => $op];
    }
    return ['kind' => 'qualitative', 'raw' => $v];
}

/** Compare $value against boundary $bound using operator '<', '<=', '>', or '>='. */
function eval_bound_op(float $value, string $op, float $bound): bool
{
    return match ($op) {
        '<' => $value < $bound,
        '<=' => $value <= $bound,
        '>' => $value > $bound,
        '>=' => $value >= $bound,
        default => false,
    };
}

/**
 * Parse a printed laboratory reference range string (supports closed intervals, decimals,
 * inclusive/exclusive one-sided bounds, trailing units, and sex-specific M:/F: ranges).
 */
function parse_printed_reference_range(string $rawRange, string $employeeSex = ''): array
{
    $raw = trim($rawRange);
    if ($raw === '') {
        return ['ok' => false, 'reason' => 'No printed reference range recorded'];
    }

    // Check for sex-stratified segments (e.g., "M: 120-170 | F: 110-160" or "Male: 0.8-1.3 / Female: 0.5-0.9").
    $hasMale = (bool)preg_match('/\b(?:M|Male)\s*[:;]\s*/i', $raw);
    $hasFemale = (bool)preg_match('/\b(?:F|Female)\s*[:;]\s*/i', $raw);
    $selectedSegment = $raw;
    $sexNote = '';
    if ($hasMale || $hasFemale) {
        $sexKey = strtolower(trim($employeeSex));
        $want = match ($sexKey) {
            'm', 'male' => 'M',
            'f', 'female' => 'F',
            default => '',
        };
        if ($want === '') {
            return ['ok' => false, 'reason' => 'Sex-specific reference range requires employee sex on record'];
        }
        $parts = preg_split('/\s*(?:\||;|\r?\n|(?=\b(?:M|F|Male|Female)\s*[:;]))\s*/i', $raw) ?: [];
        $matched = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($want === 'M' && preg_match('/^(?:M|Male)\s*[:;]\s*(.+)$/i', $part, $m)) {
                $matched = trim($m[1]);
                break;
            }
            if ($want === 'F' && preg_match('/^(?:F|Female)\s*[:;]\s*(.+)$/i', $part, $m)) {
                $matched = trim($m[1]);
                break;
            }
        }
        if ($matched === '') {
            return ['ok' => false, 'reason' => 'Printed sex-specific reference range does not cover recorded sex'];
        }
        $selectedSegment = $matched;
        $sexNote = $want === 'M' ? 'Male range' : 'Female range';
    }

    $seg = trim($selectedSegment, " ()\t");
    // Closed interval: "70 - 100", "3.5-7.2 mg/dL", "0.60 – 1.20"
    if (preg_match('/\A([+-]?\d+(?:\.\d+)?)\s*(?:-|–|to)\s*([+-]?\d+(?:\.\d+)?)(?:\s+([A-Za-z0-9µμ%\/\^\-]+))?\z/u', $seg, $m)) {
        $low = (float)$m[1];
        $high = (float)$m[2];
        if ($low > $high) {
            return ['ok' => false, 'reason' => 'Printed reference interval bounds are inverted'];
        }
        return [
            'ok' => true,
            'kind' => 'interval',
            'min' => $low,
            'min_op' => '>=',
            'max' => $high,
            'max_op' => '<=',
            'unit' => trim((string)($m[3] ?? '')),
            'display' => $selectedSegment,
            'sex_note' => $sexNote,
        ];
    }

    // One-sided bound: "< 200", "<= 130 mg/dL", "> 40", ">= 1.15 mmol/L"
    if (preg_match('/\A(<=|>=|<|>|≤|≥)\s*([+-]?\d+(?:\.\d+)?)(?:\s+([A-Za-z0-9µμ%\/\^\-]+))?\z/u', $seg, $m)) {
        $op = match ($m[1]) {
            '≤' => '<=',
            '≥' => '>=',
            default => $m[1],
        };
        return [
            'ok' => true,
            'kind' => 'one_sided',
            'op' => $op,
            'bound' => (float)$m[2],
            'unit' => trim((string)($m[3] ?? '')),
            'display' => $selectedSegment,
            'sex_note' => $sexNote,
        ];
    }

    return ['ok' => false, 'reason' => 'Printed reference range requires clinician interpretation'];
}

/**
 * Evaluate one approved laboratory result row into a fully traceable finding record.
 * Returns null if the parent report is not approved or not a laboratory document.
 */
function evaluate_lab_result_row(array $row, array $report, array $employee, ?array $policies = null): ?array
{
    if (($report['review_status'] ?? '') !== 'reviewed' || ($report['document_type'] ?? 'laboratory') !== 'laboratory') {
        return null;
    }

    $catalog = $policies ?? clinical_policies();
    $printedPolicy = $catalog['printed_lab_range'] ?? ['policy_id' => 'printed_lab_range', 'version' => '1.0', 'approval_status' => 'approved'];
    $fallbackPolicy = $catalog['fallback_adult_lab_ranges'] ?? ['policy_id' => 'fallback_adult_lab_ranges', 'version' => '1.0-draft', 'approval_status' => 'pending_clinic_signoff'];

    $reportId = (int)($report['id'] ?? $row['report_id'] ?? 0);
    $rowOrder = (int)($row['row_order'] ?? 0);
    $testName = trim((string)($row['test_name'] ?? ''));
    $valueRaw = trim((string)($row['result_value'] ?? ''));
    $unitRaw = trim((string)($row['unit'] ?? ''));
    $refRaw = trim((string)($row['reference_range'] ?? ''));
    $remarkRaw = trim((string)($row['remark'] ?? ''));
    $printedFlag = extract_printed_lab_flag($remarkRaw);
    $measuredAt = valid_date((string)($report['report_date'] ?? '')) ? (string)$report['report_date'] : null;

    $base = [
        'finding_key' => "lab:{$reportId}:{$rowOrder}",
        'source_kind' => 'lab_result',
        'source_record_id' => $reportId,
        'source_item_key' => (string)$rowOrder,
        'employee_id' => (int)($employee['id'] ?? $report['employee_id'] ?? 0),
        'measured_at' => $measuredAt,
        'date_missing' => $measuredAt === null,
        'report_no' => (string)($report['report_no'] ?? ''),
        'laboratory' => (string)($report['laboratory'] ?? ''),
        'metric_name' => $testName,
        'metric_key' => lab_test_key($testName),
        'panel' => lab_panel($row),
        'value_raw' => $valueRaw,
        'value_numeric' => null,
        'unit' => $unitRaw,
        'printed_flag' => $printedFlag,
        'applicable_range' => $refRaw,
        'comparison' => 'needs_clinician_review',
        'comparison_label' => 'Needs clinician review',
        'comparison_reason' => '',
        'urgency' => 'none', // Strictly separate from comparison; never inferred as urgent from lab high/low alone.
        'rule_version' => $printedPolicy['policy_id'] . '@' . $printedPolicy['version'],
        'check_in_eligible' => false,
    ];

    $parsedVal = parse_measured_value($valueRaw);
    if ($parsedVal['kind'] === 'missing') {
        $base['comparison_reason'] = 'Measured value is blank';
        $base['check_in_eligible'] = $printedFlag !== '';
        return $base;
    }
    if ($parsedVal['kind'] === 'qualitative') {
        $base['comparison_reason'] = 'Qualitative result requires clinician review';
        // Positive / Reactive / +++ qualitative findings are eligible for check-in; still never marked normal automatically.
        $base['check_in_eligible'] = (bool)preg_match('/\b(positive|reactive|abnormal|trace|moderate|many)\b|\+/i', $valueRaw) || $printedFlag !== '';
        return $base;
    }

    $base['value_numeric'] = $parsedVal['value'];

    // Require unit on non-unitless numeric tests before performing range comparison.
    $cleanName = strtolower(trim((string)preg_replace('/\s*\([^)]*\)$/', '', $testName)));
    if ($unitRaw === '' && !in_array($cleanName, UNITLESS_EVAL_TESTS, true)) {
        $base['comparison_reason'] = 'Result unit is missing';
        $base['check_in_eligible'] = $printedFlag !== '';
        return $base;
    }

    // Resolve applicable reference range: clinician-confirmed printed range first; approved fallback only if explicitly signed off.
    $rangeSource = $refRaw;
    $usingFallback = false;
    if ($rangeSource === '') {
        $fbKey = $base['metric_key'] . '|' . canonical_unit_key($unitRaw);
        if (($fallbackPolicy['approval_status'] ?? '') === 'approved' && isset($fallbackPolicy['ranges'][$fbKey])) {
            $rangeSource = (string)$fallbackPolicy['ranges'][$fbKey];
            $usingFallback = true;
            $base['rule_version'] = $fallbackPolicy['policy_id'] . '@' . $fallbackPolicy['version'];
            $base['applicable_range'] = $rangeSource . ' (clinic policy)';
        } else {
            $base['comparison_reason'] = 'No printed reference range recorded (fallback adult ranges pending clinic sign-off)';
            $base['check_in_eligible'] = $printedFlag !== '';
            return $base;
        }
    }

    $parsedRange = parse_printed_reference_range($rangeSource, (string)($employee['sex'] ?? ''));
    if (!$parsedRange['ok']) {
        $base['comparison_reason'] = $parsedRange['reason'];
        $base['check_in_eligible'] = $printedFlag !== '';
        return $base;
    }
    $base['applicable_range'] = $usingFallback ? ($parsedRange['display'] . ' (clinic policy)') : $parsedRange['display'];

    // Check unit compatibility whenever the reference range carries an explicit unit (never convert unprinted units).
    if ($parsedRange['unit'] !== '' && $unitRaw !== '') {
        if (canonical_unit_key($parsedRange['unit']) !== canonical_unit_key($unitRaw)) {
            $base['comparison_reason'] = "Incompatible units ({$unitRaw} vs {$parsedRange['unit']})";
            $base['check_in_eligible'] = true;
            return $base;
        }
    }

    // Compute comparison for exact vs. censored measured values.
    $calc = 'needs_clinician_review';
    $calcReason = '';

    if ($parsedVal['kind'] === 'exact') {
        $num = $parsedVal['value'];
        if ($parsedRange['kind'] === 'interval') {
            if ($num < $parsedRange['min']) {
                $calc = 'below_range';
            } elseif ($num > $parsedRange['max']) {
                $calc = 'above_range';
            } else {
                $calc = 'within_range';
            }
        } else {
            // One-sided bound: check exact boundary operator (<, <=, >, >=).
            $op = $parsedRange['op'];
            $bound = $parsedRange['bound'];
            if (eval_bound_op($num, $op, $bound)) {
                $calc = 'within_range';
            } else {
                $calc = in_array($op, ['<', '<='], true) ? 'above_range' : 'below_range';
            }
        }
    } else {
        // Censored measurement (e.g. "<5", "<=10", "<100", ">200", ">=2.80") handled strictly conservatively!
        $vOp = $parsedVal['op'];
        $vNum = $parsedVal['value'];
        if ($parsedRange['kind'] === 'interval') {
            $min = $parsedRange['min'];
            $max = $parsedRange['max'];
            if (($vOp === '<' && $vNum <= $min) || ($vOp === '<=' && $vNum < $min)) {
                $calc = 'below_range';
            } elseif (($vOp === '>' && $vNum >= $max) || ($vOp === '>=' && $vNum > $max)) {
                $calc = 'above_range';
            } else {
                $calc = 'needs_clinician_review';
                $calcReason = 'Censored value overlaps or borders reference interval';
            }
        } else {
            $rOp = $parsedRange['op'];
            $b = $parsedRange['bound'];
            // Example: value "<100" vs range "< 130" is strictly within range; value "<150" vs "< 130" is uncertain.
            if (in_array($rOp, ['<', '<='], true)) {
                if (($vOp === '<' && $vNum <= $b) || ($vOp === '<=' && ($rOp === '<=' ? $vNum <= $b : $vNum < $b))) {
                    $calc = 'within_range';
                } elseif (($vOp === '>' && $vNum >= $b) || ($vOp === '>=' && ($rOp === '<' ? $vNum >= $b : $vNum > $b))) {
                    $calc = 'above_range';
                } else {
                    $calc = 'needs_clinician_review';
                    $calcReason = 'Censored value crosses upper bound';
                }
            } else {
                if (($vOp === '>' && $vNum >= $b) || ($vOp === '>=' && ($rOp === '>=' ? $vNum >= $b : $vNum > $b))) {
                    $calc = 'within_range';
                } elseif (($vOp === '<' && $vNum <= $b) || ($vOp === '<=' && ($rOp === '>' ? $vNum <= $b : $vNum < $b))) {
                    $calc = 'below_range';
                } else {
                    $calc = 'needs_clinician_review';
                    $calcReason = 'Censored value crosses lower bound';
                }
            }
        }
    }

    // Detect conflicts between printed laboratory flag and calculated comparison (conservative -> needs_clinician_review).
    if ($printedFlag !== '' && $calc !== 'needs_clinician_review') {
        $flagLow = strtolower($printedFlag);
        $isFlagHigh = str_contains($flagLow, 'high');
        $isFlagLow = str_contains($flagLow, 'low');
        $conflicts = ($isFlagHigh && $calc !== 'above_range') || ($isFlagLow && $calc !== 'below_range');
        if ($conflicts) {
            $base['comparison'] = 'needs_clinician_review';
            $base['comparison_label'] = 'Needs clinician review';
            $base['comparison_reason'] = "Printed lab flag ({$printedFlag}) conflicts with calculated range comparison";
            $base['check_in_eligible'] = true;
            return $base;
        }
    }

    $rangeOwner = $usingFallback ? 'clinic range' : "this lab's range";
    $base['comparison'] = $calc;
    $base['comparison_label'] = match ($calc) {
        'above_range' => "Above {$rangeOwner}",
        'below_range' => "Below {$rangeOwner}",
        'within_range' => "Within {$rangeOwner}",
        default => 'Needs clinician review',
    };
    $base['comparison_reason'] = $calcReason;
    // Out-of-range findings and conflicted/flagged clinician-review findings are eligible for employee check-in.
    $base['check_in_eligible'] = in_array($calc, ['above_range', 'below_range'], true)
        || ($calc === 'needs_clinician_review' && ($printedFlag !== '' || $calcReason !== ''));
    return $base;
}

/**
 * Evaluate clinician-recorded visit vitals (Blood Pressure and BMI) against versioned clinic policies.
 * When clinic policy is pending sign-off, returns `needs_clinician_review` (never displays unapproved thresholds as Normal).
 */
function evaluate_visit_vitals(array $visit, array $employee, ?array $policies = null): array
{
    $catalog = $policies ?? clinical_policies();
    $visitId = (int)($visit['id'] ?? 0);
    $visitDate = valid_date((string)($visit['visit_date'] ?? '')) ? (string)$visit['visit_date'] : null;
    $out = [];

    // 1. Blood Pressure (only when both systolic & diastolic were recorded by clinic staff)
    if (isset($visit['systolic'], $visit['diastolic']) && $visit['systolic'] !== null && $visit['diastolic'] !== null) {
        $sbp = (float)$visit['systolic'];
        $dbp = (float)$visit['diastolic'];
        $bpPol = $catalog['bp_classification'] ?? ['policy_id' => 'bp_classification', 'version' => '1.0-draft', 'approval_status' => 'pending_clinic_signoff'];
        $approved = ($bpPol['approval_status'] ?? '') === 'approved';

        $finding = [
            'finding_key' => "visit_bp:{$visitId}",
            'source_kind' => 'visit_bp',
            'source_record_id' => $visitId,
            'source_item_key' => 'bp',
            'employee_id' => (int)($employee['id'] ?? $visit['employee_id'] ?? 0),
            'measured_at' => $visitDate,
            'date_missing' => $visitDate === null,
            'metric_name' => 'Blood pressure',
            'metric_key' => 'blood pressure',
            'panel' => 'Clinic Vitals',
            'value_raw' => ((int)$sbp) . '/' . ((int)$dbp),
            'value_numeric' => $sbp,
            'unit' => 'mmHg',
            'printed_flag' => '',
            'applicable_range' => $approved ? 'Clinic BP policy' : 'Policy pending clinic sign-off',
            'comparison' => 'needs_clinician_review',
            'comparison_label' => 'Needs clinician review',
            'comparison_reason' => 'Clinic BP classification policy pending sign-off',
            'urgency' => 'none',
            'rule_version' => $bpPol['policy_id'] . '@' . $bpPol['version'] . ($approved ? '' : ' (pending_clinic_signoff)'),
            'check_in_eligible' => true,
        ];

        if ($approved && !empty($bpPol['tiers'])) {
            foreach ($bpPol['tiers'] as $tier) {
                $sOk = eval_bound_op($sbp, (string)$tier['sbp_op'], (float)$tier['sbp']);
                $dOk = eval_bound_op($dbp, (string)$tier['dbp_op'], (float)$tier['dbp']);
                $matched = ($tier['combine'] ?? 'OR') === 'AND' ? ($sOk && $dOk) : ($sOk || $dOk);
                if ($matched) {
                    $finding['comparison'] = (string)$tier['comparison'];
                    $finding['comparison_label'] = (string)$tier['label'];
                    $finding['comparison_reason'] = '';
                    $finding['urgency'] = (string)($tier['urgency'] ?? 'none');
                    $finding['check_in_eligible'] = $finding['comparison'] !== 'within_range';
                    break;
                }
            }
        }
        $out[] = $finding;
    }

    // 2. Clinician-recorded BMI
    if (isset($visit['bmi']) && $visit['bmi'] !== null && (float)$visit['bmi'] > 0) {
        $bmi = (float)$visit['bmi'];
        $bmiPol = $catalog['bmi_classification'] ?? ['policy_id' => 'bmi_classification', 'version' => '1.0-draft', 'approval_status' => 'pending_clinic_signoff'];
        $approved = ($bmiPol['approval_status'] ?? '') === 'approved';
        $finding = [
            'finding_key' => "visit_bmi:{$visitId}",
            'source_kind' => 'visit_bmi',
            'source_record_id' => $visitId,
            'source_item_key' => 'bmi',
            'employee_id' => (int)($employee['id'] ?? $visit['employee_id'] ?? 0),
            'measured_at' => $visitDate,
            'date_missing' => $visitDate === null,
            'metric_name' => 'Body mass index (BMI)',
            'metric_key' => 'bmi',
            'panel' => 'Clinic Vitals',
            'value_raw' => number_format($bmi, 1),
            'value_numeric' => $bmi,
            'unit' => 'kg/m²',
            'printed_flag' => '',
            'applicable_range' => $approved ? "{$bmiPol['min']}–{$bmiPol['max']} kg/m²" : 'Policy pending clinic sign-off',
            'comparison' => 'needs_clinician_review',
            'comparison_label' => 'Needs clinician review',
            'comparison_reason' => 'Clinic BMI classification policy pending sign-off',
            'urgency' => 'none',
            'rule_version' => $bmiPol['policy_id'] . '@' . $bmiPol['version'] . ($approved ? '' : ' (pending_clinic_signoff)'),
            'check_in_eligible' => true,
        ];
        if ($approved && isset($bmiPol['min'], $bmiPol['max'])) {
            $aboveMin = eval_bound_op($bmi, (string)($bmiPol['min_op'] ?? '>='), (float)$bmiPol['min']);
            $belowMax = eval_bound_op($bmi, (string)($bmiPol['max_op'] ?? '<'), (float)$bmiPol['max']);
            if ($aboveMin && $belowMax) {
                $finding['comparison'] = 'within_range';
                $finding['comparison_label'] = 'Within clinic BMI range';
                $finding['comparison_reason'] = '';
                $finding['check_in_eligible'] = false;
            } elseif (!$aboveMin) {
                $finding['comparison'] = 'below_range';
                $finding['comparison_label'] = 'Below clinic BMI range';
                $finding['comparison_reason'] = '';
                $finding['check_in_eligible'] = true;
            } else {
                $finding['comparison'] = 'above_range';
                $finding['comparison_label'] = 'Above clinic BMI range';
                $finding['comparison_reason'] = '';
                $finding['check_in_eligible'] = true;
            }
        }
        $out[] = $finding;
    }

    return $out;
}

/**
 * Evaluate all approved lab findings + clinician-recorded visit vitals for an employee and return
 * the latest observation per metric (ordered by measurement date DESC, dated observations ahead of missing-date).
 */
function employee_latest_findings(PDO $db, array $employee, ?array $policies = null): array
{
    $empId = (int)$employee['id'];
    $latestByMetric = [];

    // 1. Approved laboratory results ordered by measurement date DESC (dated rows prioritized over NULL report_date).
    $labRows = rows($db, "SELECT r.id, r.employee_id, r.report_no, r.report_date, r.laboratory, r.review_status, r.document_type,
            t.report_id, t.row_order, t.test_name, t.result_value, t.unit, t.panel, t.reference_range, t.remark
        FROM reports r JOIN report_results t ON t.report_id = r.id
        WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory'
        ORDER BY (r.report_date IS NULL) ASC, r.report_date DESC, r.id DESC, t.row_order ASC LIMIT 300", [$empId]);

    foreach ($labRows as $row) {
        $finding = evaluate_lab_result_row($row, $row, $employee, $policies);
        if (!$finding) {
            continue;
        }
        // Keep SI & conventional rows separate when distinct units exist on the same test.
        $slot = $finding['metric_key'] . '|' . canonical_unit_key($finding['unit']);
        if (!isset($latestByMetric[$slot])) {
            $latestByMetric[$slot] = $finding;
        }
    }

    // 2. Latest clinician-recorded visit vitals (BP & BMI) ordered by visit_date DESC.
    $latestVisit = row($db, 'SELECT * FROM visits WHERE employee_id = ? AND (systolic IS NOT NULL OR bmi IS NOT NULL)
        ORDER BY visit_date DESC, id DESC LIMIT 1', [$empId]);
    if ($latestVisit) {
        foreach (evaluate_visit_vitals($latestVisit, $employee, $policies) as $vf) {
            $slot = $vf['metric_key'];
            if (!isset($latestByMetric[$slot])) {
                $latestByMetric[$slot] = $vf;
            }
        }
    }

    // 3. Confirmed Daily BP Round readings (vital_readings): supersede blood_pressure only when newer than visit BP.
    try {
        $latestVital = row($db, 'SELECT * FROM vital_readings WHERE employee_id = ?
            ORDER BY measured_date DESC, measured_time DESC, id DESC LIMIT 1', [$empId]);
    } catch (PDOException) {
        $latestVital = null;
    }
    if ($latestVital) {
        $visitBpDate = (string)($latestByMetric['blood_pressure']['measured_at'] ?? '');
        $vitalBpDate = (string)($latestVital['measured_date'] ?? '');
        if (!isset($latestByMetric['blood_pressure']) || ($vitalBpDate !== '' && $vitalBpDate > $visitBpDate)) {
            $pseudoVisit = [
                'id' => (int)$latestVital['id'],
                'employee_id' => $empId,
                'visit_date' => $vitalBpDate,
                'systolic' => (int)$latestVital['systolic'],
                'diastolic' => (int)$latestVital['diastolic'],
            ];
            foreach (evaluate_visit_vitals($pseudoVisit, $employee, $policies) as $vf) {
                if ($vf['metric_key'] === 'blood_pressure') {
                    $vf['finding_key'] = 'vital_bp:' . (int)$latestVital['id'];
                    $vf['source_kind'] = 'vital_bp';
                    $vf['source_record_id'] = (int)$latestVital['id'];
                    $vf['panel'] = 'Daily BP Round';
                    $latestByMetric['blood_pressure'] = $vf;
                }
            }
        }
    }

    return array_values($latestByMetric);
}

/**
 * Resolve & verify one exact traceable finding by (source_kind, source_record_id, source_item_key)
 * strictly scoped to $employee. Returns null if unapproved, missing, or owned by another employee.
 */
function find_traceable_finding(PDO $db, array $employee, string $sourceKind, int $sourceRecordId, string $sourceItemKey, ?array $policies = null): ?array
{
    $empId = (int)$employee['id'];
    if ($sourceKind === 'lab_result') {
        $rowOrder = (int)$sourceItemKey;
        if ($sourceRecordId < 1 || $rowOrder < 1) {
            return null;
        }
        $row = row($db, "SELECT r.id, r.employee_id, r.report_no, r.report_date, r.laboratory, r.review_status, r.document_type,
                t.report_id, t.row_order, t.test_name, t.result_value, t.unit, t.panel, t.reference_range, t.remark
            FROM reports r JOIN report_results t ON t.report_id = r.id
            WHERE r.id = ? AND r.employee_id = ? AND r.review_status = 'reviewed'
              AND r.document_type = 'laboratory' AND t.row_order = ?", [$sourceRecordId, $empId, $rowOrder]);
        return $row ? evaluate_lab_result_row($row, $row, $employee, $policies) : null;
    }

    if (in_array($sourceKind, ['visit_bp', 'visit_bmi'], true)) {
        if ($sourceRecordId < 1) {
            return null;
        }
        $visit = row($db, 'SELECT * FROM visits WHERE id = ? AND employee_id = ?', [$sourceRecordId, $empId]);
        if (!$visit) {
            return null;
        }
        foreach (evaluate_visit_vitals($visit, $employee, $policies) as $vf) {
            if ($vf['source_kind'] === $sourceKind) {
                return $vf;
            }
        }
    }
    if ($sourceKind === 'vital_bp') {
        if ($sourceRecordId < 1) {
            return null;
        }
        $vr = row($db, 'SELECT * FROM vital_readings WHERE id = ? AND employee_id = ?', [$sourceRecordId, $empId]);
        if (!$vr) {
            return null;
        }
        $pseudoVisit = [
            'id' => (int)$vr['id'],
            'employee_id' => $empId,
            'visit_date' => (string)$vr['measured_date'],
            'systolic' => (int)$vr['systolic'],
            'diastolic' => (int)$vr['diastolic'],
        ];
        foreach (evaluate_visit_vitals($pseudoVisit, $employee, $policies) as $vf) {
            if ($vf['metric_key'] === 'blood_pressure') {
                $vf['finding_key'] = 'vital_bp:' . (int)$vr['id'];
                $vf['source_kind'] = 'vital_bp';
                $vf['source_record_id'] = (int)$vr['id'];
                $vf['panel'] = 'Daily BP Round';
                return $vf;
            }
        }
    }
    return null;
}

/** Render a concise accessible status pill for any traceable finding comparison (text + color). */
function finding_badge(array $finding): void
{
    $comp = (string)($finding['comparison'] ?? 'needs_clinician_review');
    $cls = match ($comp) {
        'above_range', 'below_range' => 'is-abnormal',
        'within_range' => 'is-normal',
        default => 'is-review',
    };
    ?><span class="finding-badge <?= h($cls) ?>" title="<?= h((string)($finding['comparison_reason'] ?: $finding['rule_version'])) ?>"><?= h($finding['comparison_label']) ?></span><?php
    if (!empty($finding['printed_flag'])) {
        ?><span class="finding-printed-flag">Lab flag: <?= h($finding['printed_flag']) ?></span><?php
    }
    if (!empty($finding['date_missing'])) {
        ?><span class="finding-date-warn">Date missing</span><?php
    }
}
