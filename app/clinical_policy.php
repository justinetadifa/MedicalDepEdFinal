<?php
declare(strict_types=1);

/**
 * Versioned Clinical Policy Configuration Registry.
 *
 * GOVERNANCE RULE (Section 3):
 * - Only clinician-confirmed printed laboratory reference ranges are active by default
 *   (`approval_status = 'approved'`).
 * - Clinic-wide thresholds for Blood Pressure classification, BMI classification, fallback adult
 *   lab ranges (when a report omits a printed range), and symptom-escalation red-flag rules ship
 *   with `approval_status = 'pending_clinic_signoff'`. They are NEVER silently activated as
 *   medical policy without explicit DepEd RO I Clinic Physician sign-off.
 * - Automated tests exercise boundary operators (`<`, `<=`, `>`, `>=`) and urgent-symptom paths
 *   using `clinical_fictional_test_policies()`, which is clearly marked fictional and never loaded
 *   as runtime medical policy.
 */

/** Return the active runtime versioned policy catalog for DepEd RO I Employee Health. */
function clinical_policies(): array
{
    return [
        'printed_lab_range' => [
            'policy_id' => 'printed_lab_range',
            'version' => '1.0',
            'title' => 'Laboratory Printed Reference Range Comparison',
            'source' => 'Clinician-confirmed reference range printed on the approved laboratory report',
            'applicability' => 'Approved laboratory reports (review_status = reviewed, document_type = laboratory)',
            'units' => 'Matched strictly to printed result unit',
            'boundary_operators' => [
                'closed_interval' => ['min_op' => '>=', 'max_op' => '<='],
                'one_sided' => ['<', '<=', '>', '>='],
            ],
            'approval_status' => 'approved',
            'approved_by' => 'DepEd RO I Printed-Range Baseline Workflow',
            'approved_at' => '2026-12-02',
        ],
        'bp_classification' => [
            'policy_id' => 'bp_classification',
            'version' => '1.0-draft',
            'title' => 'Adult Blood Pressure Classification & Escalation',
            'source' => 'Pending DepEd RO I Clinic Physician sign-off (e.g. DOH / Philippine Society of Hypertension adult BP guidance)',
            'applicability' => 'Adult personnel clinician-recorded BP readings (visits / assessed APE)',
            'units' => 'mmHg',
            'boundary_operators' => [],
            'tiers' => [],
            'approval_status' => 'pending_clinic_signoff',
            'approved_by' => null,
            'approved_at' => null,
        ],
        'bmi_classification' => [
            'policy_id' => 'bmi_classification',
            'version' => '1.0-draft',
            'title' => 'Adult BMI Classification',
            'source' => 'Pending DepEd RO I Clinic Physician sign-off (WHO Asia-Pacific vs. WHO Global cutoffs)',
            'applicability' => 'Adult personnel clinician-recorded BMI',
            'units' => 'kg/m^2',
            'boundary_operators' => [],
            'tiers' => [],
            'approval_status' => 'pending_clinic_signoff',
            'approved_by' => null,
            'approved_at' => null,
        ],
        'fallback_adult_lab_ranges' => [
            'policy_id' => 'fallback_adult_lab_ranges',
            'version' => '1.0-draft',
            'title' => 'Fallback Adult Reference Ranges (When Lab Omits Printed Range)',
            'source' => 'Pending DepEd RO I Clinic Physician sign-off',
            'applicability' => 'Approved numeric laboratory rows missing a printed reference_range',
            'units' => 'Per-analyte exact unit match required',
            'ranges' => [],
            'approval_status' => 'pending_clinic_signoff',
            'approved_by' => null,
            'approved_at' => null,
        ],
        'symptom_escalation' => [
            'policy_id' => 'symptom_escalation',
            'version' => '1.0-draft',
            'title' => 'Employee Check-In Red-Flag Symptom Escalation Rules',
            'source' => 'Pending DepEd RO I Clinic Physician sign-off on official urgent-care escalation wording and symptom triggers',
            'applicability' => 'Employee online pre-consultation check-in form',
            'units' => 'N/A (symptom checklist)',
            'red_flag_codes' => [
                // Safety-net red-flag symptom codes configured for review; policy stays pending_clinic_signoff
                // until the Clinic Physician signs off on official DepEd RO I urgent-care instructions.
                'chest_pain',
                'shortness_of_breath',
                'severe_headache_vision',
                'fainting_weakness',
            ],
            'urgent_instructions' => 'If you are experiencing chest pain, shortness of breath, sudden weakness, fainting, or severe headache with vision changes, do NOT wait for an online reply. Go immediately to the DepEd RO I Clinic (during office hours) or the nearest Emergency Room / call local emergency services. This online inbox is asynchronous and is not monitored in real time.',
            'approval_status' => 'pending_clinic_signoff',
            'approved_by' => null,
            'approved_at' => null,
        ],
    ];
}

/** Return all clinical policies currently awaiting formal DepEd RO I Clinic sign-off. */
function clinical_pending_signoff_policies(?array $policies = null): array
{
    $catalog = $policies ?? clinical_policies();
    return array_values(array_filter(
        $catalog,
        static fn(array $p): bool => ($p['approval_status'] ?? '') !== 'approved'
    ));
}

/**
 * Clearly fictional test-fixture policies used ONLY in automated unit/integration tests
 * to verify exact boundary operators (<, <=, >, >=), BP/BMI tiers, fallback ranges, and red-flag logic.
 * NEVER call this function in runtime production/demo request handling.
 */
function clinical_fictional_test_policies(): array
{
    $base = clinical_policies();
    $base['bp_classification'] = [
        'policy_id' => 'bp_classification',
        'version' => 'test-fixture-1.0',
        'title' => 'FICTIONAL Test Fixture BP Policy (Tests Only)',
        'source' => 'Fictional test fixture — NOT clinical medical policy',
        'applicability' => 'Automated tests only',
        'units' => 'mmHg',
        'approval_status' => 'approved',
        'approved_by' => 'Fictional Test Harness',
        'approved_at' => '2026-12-02',
        'tiers' => [
            ['code' => 'urgent', 'label' => 'Urgent BP review (test fixture)', 'comparison' => 'above_range', 'urgency' => 'urgent', 'sbp_op' => '>=', 'sbp' => 180, 'dbp_op' => '>=', 'dbp' => 120, 'combine' => 'OR'],
            ['code' => 'high', 'label' => 'Above test BP threshold', 'comparison' => 'above_range', 'urgency' => 'review', 'sbp_op' => '>=', 'sbp' => 140, 'dbp_op' => '>=', 'dbp' => 90, 'combine' => 'OR'],
            ['code' => 'elevated', 'label' => 'Borderline BP (test fixture)', 'comparison' => 'above_range', 'urgency' => 'none', 'sbp_op' => '>=', 'sbp' => 130, 'dbp_op' => '>=', 'dbp' => 80, 'combine' => 'OR'],
            ['code' => 'normal', 'label' => 'Within test BP threshold', 'comparison' => 'within_range', 'urgency' => 'none', 'sbp_op' => '<', 'sbp' => 130, 'dbp_op' => '<', 'dbp' => 80, 'combine' => 'AND'],
        ],
    ];
    $base['bmi_classification'] = [
        'policy_id' => 'bmi_classification',
        'version' => 'test-fixture-1.0',
        'title' => 'FICTIONAL Test Fixture BMI Policy (Tests Only)',
        'source' => 'Fictional test fixture — NOT clinical medical policy',
        'applicability' => 'Automated tests only',
        'units' => 'kg/m^2',
        'approval_status' => 'approved',
        'approved_by' => 'Fictional Test Harness',
        'approved_at' => '2026-12-02',
        'min_op' => '>=',
        'min' => 18.5,
        'max_op' => '<',
        'max' => 25.0,
    ];
    $base['fallback_adult_lab_ranges'] = [
        'policy_id' => 'fallback_adult_lab_ranges',
        'version' => 'test-fixture-1.0',
        'title' => 'FICTIONAL Test Fixture Fallback Ranges (Tests Only)',
        'source' => 'Fictional test fixture — NOT clinical medical policy',
        'applicability' => 'Automated tests only',
        'units' => 'Exact unit match',
        'approval_status' => 'approved',
        'approved_by' => 'Fictional Test Harness',
        'approved_at' => '2026-12-02',
        'ranges' => [
            'fasting blood glucose|mg/dl' => '70 - 100 mg/dL',
            'total cholesterol|mg/dl' => '< 200 mg/dL',
        ],
    ];
    $base['symptom_escalation']['version'] = 'test-fixture-1.0';
    $base['symptom_escalation']['approval_status'] = 'approved';
    $base['symptom_escalation']['approved_by'] = 'Fictional Test Harness';
    $base['symptom_escalation']['approved_at'] = '2026-12-02';
    return $base;
}
