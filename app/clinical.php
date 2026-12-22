<?php
declare(strict_types=1);

/**
 * Annual Physical Exam (APE) management, official clinic SOAP visit recording,
 * formula-safe CSV exports, and longitudinal Past Medical History aggregation.
 */

// --- 1. Field Catalogs & Server-Side Input Validators ---

const APE_FIELDS = [
    'allergies' => 'Allergies',
    'conditions_reported' => 'Current medical conditions (self-reported)',
    'medications' => 'Current medications',
    'family_history' => 'Family history',
    'surgery_hospitalization' => 'Surgeries and recent hospitalizations',
    'lifestyle' => 'Smoking, alcohol, and other history',
    'screening_history' => 'Screening history (optional)',
];
const VISIT_FIELDS = [
    'chief_complaint' => 'Chief complaint',
    'subjective_findings' => 'Subjective findings',
    'objective_findings' => 'Objective findings',
    'assessment' => 'Clinical assessment',
    'plan' => 'Plan',
    'treatment' => 'Treatment / medicine administered',
    'share_guidance' => 'Guidance to share with the employee',
];
const VISIT_REASONS = [
    'Acute illness consultation', 'Medical certification', 'Chronic disease monitoring',
    'Laboratory interpretation', 'Minor injury management', 'Medication refill', 'Follow-up checkup', 'Preventive care',
];
const DISPOSITIONS = ['Treated', 'Advised', 'Referred to OPD', 'Referred elsewhere', 'Follow-up scheduled', 'Other'];
const ARCHIVE_REASONS = [
    'retired' => 'Retired',
    'resigned' => 'Resigned',
    'transferred' => 'Transferred / Detailed Out',
    'end_of_contract' => 'End of Contract (COS / JO)',
    'separated' => 'Separated / Dropped from Rolls',
    'other' => 'Other',
];

/** Return a clean display label for an employee archive / separation reason code. */
function archive_reason_label(string $reason): string
{
    $key = strtolower(trim($reason));
    return ARCHIVE_REASONS[$key] ?? ($key !== '' ? ucwords(str_replace('_', ' ', $key)) : 'Archived');
}

/**
 * Query the HR Personnel Masterlist / Archive for ICT directory display and non-clinical exports.
 * Strictly returns directory and account status columns only — zero clinical data.
 *
 * @return array{rows:array<int,array<string,mixed>>,counts:array{active:int,archived:int,all:int,permanent:int,non_plantilla:int,cos:int,jo:int}}
 */
function personnel_directory_rows(PDO $db, string $scope = 'active', string $empCat = 'all', string $search = '', string $reason = ''): array
{
    $scope = in_array($scope, ['active', 'archived', 'all'], true) ? $scope : 'active';
    $empCat = in_array($empCat, ['all', 'permanent', 'non_plantilla', 'cos', 'jo'], true) ? $empCat : 'all';
    $reason = isset(ARCHIVE_REASONS[$reason]) ? $reason : '';
    $pattern = '%' . trim($search) . '%';

    $allRows = rows($db, "SELECT e.id, e.employee_no, e.full_name, e.office, e.position_title, e.employment_status,
            e.sex, e.active, e.archive_reason, e.separation_date, e.archived_at, e.archived_by, e.archive_note,
            arch.display_name AS archived_by_name,
            a.id AS account_id, a.email, a.role, a.enabled AS account_enabled
        FROM employees e
        LEFT JOIN accounts a ON a.employee_id = e.id
        LEFT JOIN accounts arch ON arch.id = e.archived_by
        WHERE e.full_name LIKE ? OR e.employee_no LIKE ? OR e.office LIKE ?
           OR e.position_title LIKE ? OR COALESCE(a.email, '') LIKE ?
        ORDER BY e.active DESC, COALESCE(e.archived_at, '1970-01-01') DESC, e.office ASC, e.full_name ASC", [
        $pattern, $pattern, $pattern, $pattern, $pattern,
    ]);

    $counts = ['active' => 0, 'archived' => 0, 'all' => 0, 'permanent' => 0, 'non_plantilla' => 0, 'cos' => 0, 'jo' => 0];
    $filtered = [];

    foreach ($allRows as $r) {
        $isActive = (int)($r['active'] ?? 1) === 1;
        $parsed = parse_employment_status((string)($r['employment_status'] ?? ''));
        $r['emp_parsed'] = $parsed;
        $r['archive_reason_label'] = $isActive ? '' : archive_reason_label((string)($r['archive_reason'] ?? ''));

        $counts['all']++;
        if ($isActive) {
            $counts['active']++;
        } else {
            $counts['archived']++;
        }

        $matchScope = match ($scope) {
            'active' => $isActive,
            'archived' => !$isActive,
            default => true,
        };
        if (!$matchScope) {
            continue;
        }
        if ($reason !== '' && ($isActive || (string)($r['archive_reason'] ?? '') !== $reason)) {
            continue;
        }

        if ($parsed['key'] === 'permanent') {
            $counts['permanent']++;
        } elseif ($parsed['key'] === 'cos') {
            $counts['non_plantilla']++;
            $counts['cos']++;
        } elseif ($parsed['key'] === 'jo') {
            $counts['non_plantilla']++;
            $counts['jo']++;
        }

        $matchCat = match ($empCat) {
            'permanent' => $parsed['key'] === 'permanent',
            'non_plantilla' => $parsed['category'] === 'non_plantilla',
            'cos' => $parsed['key'] === 'cos',
            'jo' => $parsed['key'] === 'jo',
            default => true,
        };
        if ($matchCat) {
            $filtered[] = $r;
        }
    }

    return ['rows' => $filtered, 'counts' => $counts];
}

/** Read a trimmed POST text field and enforce maximum byte length and required presence. */
function field(string $key, int $max, bool $required = false): string
{
    $value = post($key);
    if (strlen($value) > $max || ($required && $value === '')) {
        throw new DomainException('Check the length and completeness of the marked fields.');
    }
    return $value;
}

/** Validate an optional or required YYYY-MM-DD POST date field within 1900-2099. */
function date_field(string $key, bool $required = false): ?string
{
    $value = post($key);
    if ($value === '' && !$required) {
        return null;
    }
    if (!valid_date($value) || (int)substr($value, 0, 4) < 1900 || (int)substr($value, 0, 4) > 2099) {
        throw new DomainException('Enter a date between 1900 and 2099.');
    }
    return $value;
}

/** Validate a non-negative integer or decimal vital measurement POST field against an upper bound. */
function number_field(string $key, float $max, bool $integer = false): int|float|null
{
    $value = post($key);
    if ($value === '') {
        return null;
    }
    $format = $integer ? '/\A\d{1,4}\z/' : '/\A\d{1,4}(?:\.\d{1,2})?\z/';
    if (!preg_match($format, $value) || (float)$value > $max) {
        throw new DomainException('Check the measurement format and units.');
    }
    return $integer ? (int)$value : (float)$value;
}

/** Validate a 4-digit APE cycle year (1900-2099), returning null when optional and blank. */
function ape_year(string $value, bool $optional = false): ?int
{
    if ($value === '' && $optional) {
        return null;
    }
    if (!preg_match('/\A(?:19|20)\d{2}\z/', $value)) {
        throw new DomainException('Enter an APE year from 1900 to 2099.');
    }
    return (int)$value;
}

/** Read the active display year from ?year= query string, defaulting to the current calendar year. */
function view_year(): int
{
    $default = date('Y');
    $year = query('year', $default);
    return preg_match('/\A(?:19|20)\d{2}\z/', $year) ? (int)$year : (int)$default;
}

// --- 2. Employee Lookup, APE Storage & Official SOAP Visits ---

/** Fetch a single employee roster row by primary key, or null if not found. */
function employee_by_id(PDO $db, int $id): ?array
{
    return row($db, 'SELECT * FROM employees WHERE id = ?', [$id]);
}

/** Fetch an employee row required for a clinical action, throwing DomainException if missing. */
function clinical_employee(PDO $db, int $id): array
{
    $employee = employee_by_id($db, $id);
    if (!$employee) {
        throw new DomainException('Choose an employee from the directory.');
    }
    return $employee;
}

/** Return all active employees sorted alphabetically for clinic selection menus. */
function employee_choices(PDO $db): array
{
    return rows($db, 'SELECT id, full_name, employee_no, office FROM employees WHERE active = 1 ORDER BY full_name, id');
}

/**
 * Upsert an employee's Annual Physical Exam record for a given cycle year inside a transaction.
 *
 * Separates employee-editable profile/vitals updates ($assessment = false) from clinician
 * sign-off assessments ($assessment = true) so neither overwrites the other's fields.
 */
function store_ape(PDO $db, int $id, int $year, int $actor, bool $assessment): void
{
    $data = $assessment ? [
        'clinical_assessment' => field('clinical_assessment', 3000, true),
        'assessed_at' => date('Y-m-d H:i:s'),
        'assessed_by' => $actor,
    ] : [
        'assessment_date' => date_field('assessment_date'),
        'systolic' => number_field('systolic', 999, true),
        'diastolic' => number_field('diastolic', 999, true),
        'pulse' => number_field('pulse', 999, true),
        'weight_kg' => number_field('weight_kg', 999),
        'height_m' => number_field('height_m', 9.99),
        'blood_type' => field('blood_type', 12),
    ];
    if (!$assessment) {
        foreach (array_keys(APE_FIELDS) as $key) {
            $data[$key] = field($key, 1000);
        }
        $contact = field('contact_no', 40);
        $birth = date_field('birth_date');
        $sex = field('sex', 30);
    }

    $db->beginTransaction();
    try {
        if (!row($db, 'SELECT id FROM employees WHERE id = ? FOR UPDATE', [$id])) {
            throw new DomainException('Choose an employee from the directory.');
        }
        $exists = row($db, 'SELECT profile_received_at FROM ape_profiles WHERE employee_id = ? AND ape_year = ?', [$id, $year]);
        if (!$assessment) {
            $data['profile_received_at'] = $exists['profile_received_at'] ?? date('Y-m-d H:i:s');
            execute($db, 'UPDATE employees SET birth_date = ?, contact_no = ?, sex = ? WHERE id = ?', [$birth, $contact, $sex, $id]);
        }
        $columns = array_keys($data);
        $values = array_values($data);
        if ($exists) {
            $set = implode(' = ?, ', $columns) . ' = ?';
            execute($db, "UPDATE ape_profiles SET {$set} WHERE employee_id = ? AND ape_year = ?", [...$values, $id, $year]);
        } else {
            $questions = implode(', ', array_fill(0, count($columns) + 2, '?'));
            execute($db, 'INSERT INTO ape_profiles (employee_id, ape_year, ' . implode(', ', $columns) .
                ") VALUES ({$questions})", [$id, $year, ...$values]);
        }
        record_event($db, $actor, 'ape', $id, $assessment ? 'assessment_recorded' : 'profile_saved');
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** List active employees with their APE profile, laboratory submission, and clinician assessment status for $year. */
function ape_list(PDO $db, int $year, string $search): array
{
    $pattern = '%' . $search . '%';
    return rows($db, "SELECT e.id, e.full_name, e.employee_no, e.office, e.position_title, e.employment_status,
        p.profile_received_at, p.assessed_at,
        COALESCE(l.received, 0) AS labs_received, COALESCE(l.approved, 0) AS labs_approved
        FROM employees e LEFT JOIN ape_profiles p ON p.employee_id = e.id AND p.ape_year = ?
        LEFT JOIN (SELECT employee_id, COUNT(*) AS received,
                   SUM(CASE WHEN review_status = 'reviewed' THEN 1 ELSE 0 END) AS approved
                   FROM reports WHERE ape_year = ? AND document_type = 'laboratory' AND review_status <> 'employee_draft' GROUP BY employee_id) l ON l.employee_id = e.id
        WHERE e.active = 1 AND (e.full_name LIKE ? OR e.office LIKE ? OR e.employee_no LIKE ?)
        ORDER BY e.office, e.full_name, e.id", [$year, $year, $pattern, $pattern, $pattern]);
}

const APE_GAP_LABELS = [
    'all' => 'All active personnel',
    'not_submitted' => 'Not yet submitted / incomplete',
    'missing_profile' => 'No APE profile submitted',
    'missing_labs' => 'No laboratory report uploaded',
    'awaiting_assessment' => 'Awaiting clinician assessment',
    'assessed' => 'Assessed / completed',
];

/**
 * Filter active employees' APE compliance rows by submission gap, division, and employment category.
 * Automatically excludes archived/retired personnel so non-submitter counts stay exact.
 *
 * @return array{
 *   rows:array<int,array<string,mixed>>,
 *   counts:array<string,int>,
 *   divisions:array<string,string>
 * }
 */
function ape_list_filtered(PDO $db, int $year, string $search = '', string $gap = 'all', string $division = '', string $empCat = 'all'): array
{
    $gap = isset(APE_GAP_LABELS[$gap]) ? $gap : 'all';
    $empCat = in_array($empCat, ['all', 'permanent', 'non_plantilla', 'cos', 'jo'], true) ? $empCat : 'all';
    $division = trim($division);

    $raw = ape_list($db, $year, $search);
    $counts = [
        'all' => 0,
        'not_submitted' => 0,
        'missing_profile' => 0,
        'missing_labs' => 0,
        'awaiting_assessment' => 0,
        'assessed' => 0,
    ];
    $divisions = [];
    $filtered = [];

    foreach ($raw as $item) {
        $div = office_division((string)($item['office'] ?? ''));
        $parsed = parse_employment_status((string)($item['employment_status'] ?? ''));
        $hasProfile = $item['profile_received_at'] !== null;
        $hasLabs = (int)($item['labs_received'] ?? 0) > 0;
        $isAssessed = $item['assessed_at'] !== null;

        $missing = [];
        if (!$hasProfile) {
            $missing[] = 'APE profile';
        }
        if (!$hasLabs) {
            $missing[] = 'Lab report';
        }
        if ($hasProfile && $hasLabs && !$isAssessed) {
            $missing[] = 'Clinic assessment';
        }

        $item['division_key'] = $div['key'];
        $item['division_label'] = $div['name'];
        $item['emp_parsed'] = $parsed;
        $item['missing_items'] = $missing;
        $item['missing_summary'] = $isAssessed ? 'Complete' : ('Missing: ' . implode(', ', $missing));
        $item['is_incomplete'] = !$hasProfile || !$hasLabs;

        $divisions[$div['key']] = $div['name'];

        // Apply division & employment category before computing gap pill counts so counts reflect active scope.
        if ($division !== '' && $div['key'] !== $division && strcasecmp((string)$item['office'], $division) !== 0) {
            continue;
        }
        $matchCat = match ($empCat) {
            'permanent' => $parsed['key'] === 'permanent',
            'non_plantilla' => $parsed['category'] === 'non_plantilla',
            'cos' => $parsed['key'] === 'cos',
            'jo' => $parsed['key'] === 'jo',
            default => true,
        };
        if (!$matchCat) {
            continue;
        }

        $counts['all']++;
        if (!$hasProfile || !$hasLabs) {
            $counts['not_submitted']++;
        }
        if (!$hasProfile) {
            $counts['missing_profile']++;
        }
        if (!$hasLabs) {
            $counts['missing_labs']++;
        }
        if (!$isAssessed) {
            $counts['awaiting_assessment']++;
        } else {
            $counts['assessed']++;
        }

        $matchGap = match ($gap) {
            'not_submitted' => !$hasProfile || !$hasLabs,
            'missing_profile' => !$hasProfile,
            'missing_labs' => !$hasLabs,
            'awaiting_assessment' => !$isAssessed,
            'assessed' => $isAssessed,
            default => true,
        };
        if ($matchGap) {
            $filtered[] = $item;
        }
    }

    asort($divisions);
    return ['rows' => $filtered, 'counts' => $counts, 'divisions' => $divisions];
}

/**
 * Format active non-submitter / filtered APE rows into three instant clipboard-ready layouts:
 *  - 'grouped':  Grouped by Office / Division (ideal for Viber, Messenger, email follow-ups)
 *  - 'numbered': Plain numbered list (ideal for DepEd Memoranda & Word documents)
 *  - 'tsv':      Tab-separated columns (paste straight into Excel or Google Sheets)
 */
function build_nonsubmitters_copy_payload(array $rows, int $year, string $gapLabel = 'Not Yet Submitted / Incomplete', string $scopeNote = ''): array
{
    $asOf = date('M j, Y');
    $count = count($rows);
    $headerLine = "DepEd Regional Office I — {$year} APE {$gapLabel} (as of {$asOf})";
    if ($scopeNote !== '') {
        $headerLine .= " · {$scopeNote}";
    }

    if ($count === 0) {
        $empty = "{$headerLine}\nAll active personnel in this filter have submitted their requirements.";
        return ['count' => 0, 'grouped' => $empty, 'numbered' => $empty, 'tsv' => "Employee ID\tFull Name\tOffice / Unit\tEmployment Status\tMissing Requirements"];
    }

    // 1. Grouped by Office / Unit (Chat & Memo ready)
    $byOffice = [];
    foreach ($rows as $r) {
        $off = trim((string)($r['office'] ?? '')) ?: 'Unassigned Office';
        $byOffice[$off][] = $r;
    }
    ksort($byOffice);
    $groupedLines = [$headerLine, "Total: {$count} active " . ($count === 1 ? 'employee' : 'employees'), ''];
    foreach ($byOffice as $offName => $list) {
        $groupedLines[] = $offName . ' (' . count($list) . ')';
        foreach ($list as $idx => $r) {
            $miss = (string)($r['missing_summary'] ?? 'Pending');
            $groupedLines[] = ($idx + 1) . '. ' . $r['full_name'] . ' (' . $r['employee_no'] . ') — ' . $miss;
        }
        $groupedLines[] = '';
    }

    // 2. Plain Numbered List (Word / DepEd Memo)
    $numLines = [$headerLine, "Total: {$count} active " . ($count === 1 ? 'employee' : 'employees'), ''];
    foreach ($rows as $idx => $r) {
        $miss = (string)($r['missing_summary'] ?? 'Pending');
        $numLines[] = ($idx + 1) . '. ' . $r['full_name'] . ' (' . $r['employee_no'] . ') — ' . $r['office'] . ' — ' . $miss;
    }

    // 3. Tab-Separated Spreadsheet Paste (Excel / Google Sheets)
    $tsvLines = ["Employee ID\tFull Name\tOffice / Unit\tEmployment Status\tHealth Profile\tLabs Uploaded\tAssessment\tMissing Requirements"];
    foreach ($rows as $r) {
        $parsed = $r['emp_parsed'] ?? parse_employment_status((string)($r['employment_status'] ?? ''));
        $profTxt = $r['profile_received_at'] !== null ? 'Received' : 'Not submitted';
        $labTxt = (int)($r['labs_received'] ?? 0) > 0 ? ((int)$r['labs_received'] . ' uploaded') : 'None';
        $assTxt = $r['assessed_at'] !== null ? 'Assessed' : 'Pending';
        $miss = (string)($r['missing_summary'] ?? 'Pending');
        $cleanCell = static fn(string $v): string => str_replace(["\t", "\r", "\n"], ' ', $v);
        $tsvLines[] = implode("\t", array_map($cleanCell, [
            (string)$r['employee_no'],
            (string)$r['full_name'],
            (string)$r['office'],
            (string)$parsed['badge'],
            $profTxt,
            $labTxt,
            $assTxt,
            $miss,
        ]));
    }

    return [
        'count' => $count,
        'grouped' => rtrim(implode("\n", $groupedLines)),
        'numbered' => rtrim(implode("\n", $numLines)),
        'tsv' => implode("\n", $tsvLines),
    ];
}

/**
 * Record an official clinic SOAP visit inside a transaction, optionally linking and resolving
 * an online consultation (restricted strictly to clinic doctors).
 *
 * Prescription, license, and PTR fields are accepted only for the doctor role. Concurrent or
 * duplicate saves against the same consultation return the existing linked visit ID idempotently.
 */
function save_visit(PDO $db, array $employee, array $account, ?int $consultationId = null): int
{
    $visitDate = date_field('visit_date', true);
    $age = $employee['birth_date'] && $employee['birth_date'] <= $visitDate
        ? (new DateTimeImmutable($employee['birth_date']))->diff(new DateTimeImmutable($visitDate))->y : null;
    $data = [
        'employee_id' => $employee['id'],
        'office' => $employee['office'],
        'visit_date' => $visitDate,
        'age_at_visit' => $age,
        'sex_at_visit' => $employee['sex'],
        'reason' => field('reason', 120, true),
        'case_category' => field('case_category', 120),
        'disposition' => post('disposition'),
        'followup_date' => date_field('followup_date'),
        'systolic' => number_field('systolic', 999, true),
        'diastolic' => number_field('diastolic', 999, true),
        'pulse' => number_field('pulse', 999, true),
        'respiration' => number_field('respiration', 999, true),
        'temperature' => number_field('temperature', 999),
        'spo2' => number_field('spo2', 100, true),
        'bmi' => number_field('bmi', 999),
        'consultation_id' => $consultationId ?: null,
        'created_by' => $account['id'],
        'provider_name' => $account['display_name'],
        'provider_role' => $account['role'],
    ];
    if (!in_array($data['disposition'], DISPOSITIONS, true)) {
        throw new DomainException('Choose how the visit was resolved.');
    }
    if (is_clinic($account)) {
        $data['prescription'] = field('prescription', 1000);
        $data['license_no'] = field('license_no', 40);
        $data['ptr_no'] = field('ptr_no', 40);
    }
    foreach (array_keys(VISIT_FIELDS) as $key) {
        $data[$key] = field($key, in_array($key, ['chief_complaint', 'share_guidance'], true) ? 1000 : 2000);
    }

    $db->beginTransaction();
    try {
        if ($consultationId) {
            if (!is_clinic($account)) {
                throw new DomainException('Only authorized clinic staff can link an official visit to a consultation.');
            }
            $lockedConsult = row($db, 'SELECT * FROM consultations WHERE id = ? FOR UPDATE', [$consultationId]);
            if (!$lockedConsult || (int)$lockedConsult['employee_id'] !== (int)$employee['id']) {
                throw new DomainException('The linked consultation does not match this employee.');
            }
            if (!empty($account['employee_id']) && (int)$lockedConsult['employee_id'] === (int)$account['employee_id']) {
                throw new DomainException('Clinic staff cannot link an official visit to their own personal consultation.');
            }
            // Idempotent protection against repeated or concurrent submissions: never create a second linked visit!
            if (!empty($lockedConsult['linked_visit_id'])) {
                $existingVisitId = (int)$lockedConsult['linked_visit_id'];
                $db->commit();
                return $existingVisitId;
            }
        }
        $questions = implode(', ', array_fill(0, count($data), '?'));
        execute($db, 'INSERT INTO visits (' . implode(', ', array_keys($data)) . ") VALUES ({$questions})", array_values($data));
        $id = (int)$db->lastInsertId();
        record_event($db, (int)$account['id'], 'visit', $id, 'recorded');
        if ($consultationId) {
            $now = date('Y-m-d H:i:s');
            execute($db, "UPDATE consultations SET linked_visit_id = ?, status = 'resolved', assigned_role = ?,
                assigned_account_id = ?, resolved_at = COALESCE(resolved_at, ?), last_activity_at = ?
                WHERE id = ? AND linked_visit_id IS NULL", [$id, $account['role'], (int)$account['id'], $now, $now, $consultationId]);
            record_event($db, (int)$account['id'], 'consultation', $consultationId, 'visit_linked');
        }
        $db->commit();
        return $id;
    } catch (PDOException $error) {
        $db->rollBack();
        // Handle concurrent UNIQUE(consultation_id) race cleanly by returning the already-linked visit.
        if ($consultationId && $error->getCode() === '23000') {
            $existing = row($db, 'SELECT linked_visit_id FROM consultations WHERE id = ?', [$consultationId]);
            if ($existing && !empty($existing['linked_visit_id'])) {
                return (int)$existing['linked_visit_id'];
            }
        }
        throw $error;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** List clinic visits within [from, before) matching an optional employee, office, or reason search term. */
function visit_list(PDO $db, string $from, string $before, string $search = ''): array
{
    $term = '%' . $search . '%';
    return rows($db, 'SELECT v.*, e.full_name, e.employee_no, e.position_title, e.birth_date
        FROM visits v JOIN employees e ON e.id = v.employee_id
        WHERE v.visit_date >= ? AND v.visit_date < ? AND (e.full_name LIKE ? OR v.reason LIKE ? OR v.office LIKE ? OR e.employee_no LIKE ?)
        ORDER BY v.visit_date DESC, v.id DESC', [$from, $before, $term, $term, $term, $term]);
}

/** Fetch a single clinic visit joined with employee demographics. */
function visit_by_id(PDO $db, int $id): ?array
{
    return row($db, 'SELECT v.*, e.full_name, e.employee_no, e.position_title, e.birth_date
                     FROM visits v JOIN employees e ON e.id = v.employee_id WHERE v.id = ?', [$id]);
}

/** Parse ?month=YYYY-MM into [monthKey, inclusiveStartDate, exclusiveNextMonthStartDate]. */
function month_bounds(): array
{
    $month = query('month', date('Y-m'));
    if (!preg_match('/\A(?:19|20)\d{2}-(?:0[1-9]|1[0-2])\z/', $month)) {
        $month = date('Y-m');
    }
    $start = new DateTimeImmutable($month . '-01');
    return [$month, $start->format('Y-m-d'), $start->modify('+1 month')->format('Y-m-d')];
}

// --- 3. CSV Export Protection & Past Medical History Aggregation ---

/**
 * Neutralize spreadsheet formula-injection prefixes (=, +, -, @, tab, CR) on untrusted strings
 * while keeping pure signed numeric values intact.
 */
function csv_safe_cell(mixed $value): string
{
    $s = (string)($value ?? '');
    if ($s === '') {
        return '';
    }
    $first = $s[0];
    if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true) && !preg_match('/\A-?\d+(?:\.\d+)?\z/', $s)) {
        return "'" . $s;
    }
    return $s;
}

/** Stream a UTF-8 Excel-friendly CSV download with strict formula-injection protection. */
function deliver_csv(string $filename, array $headers, array $rows): never
{
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'export.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'wb');
    if ($out === false) {
        exit;
    }
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_safe_cell', $headers));
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe_cell', $row));
    }
    fclose($out);
    exit;
}

/**
 * Assemble a complete, privacy-scoped longitudinal Past Medical History dataset for an employee.
 * Combines multi-year APE profiles, clinic visits, approved lab reports, and online consultations
 * while respecting strict personnel vs. clinic note boundaries.
 */
function employee_medical_history(PDO $db, array $employee, bool $clinic, int $year): array
{
    $empId = (int)$employee['id'];

    $profiles = rows($db, 'SELECT p.*, a.display_name AS assessor
        FROM ape_profiles p LEFT JOIN accounts a ON a.id = p.assessed_by
        WHERE p.employee_id = ? ORDER BY p.ape_year DESC', [$empId]);

    $visits = rows($db, 'SELECT id, visit_date, reason, chief_complaint, case_category, assessment, treatment,
            prescription, disposition, followup_date, share_guidance, systolic, diastolic, pulse,
            respiration, temperature, spo2, bmi, provider_name, provider_role
        FROM visits WHERE employee_id = ? ORDER BY visit_date DESC, id DESC LIMIT 40', [$empId]);

    $reports = rows($db, "SELECT r.id, r.ape_year, r.report_no, r.report_date, r.laboratory, r.document_type,
            r.review_status, r.created_at,
            (SELECT COUNT(*) FROM report_results t WHERE t.report_id = r.id) AS test_count
        FROM reports r WHERE r.employee_id = ? AND r.review_status = 'reviewed'
        ORDER BY COALESCE(r.report_date, DATE(r.created_at)) DESC, r.id DESC LIMIT 40", [$empId]);

    $pendingLabs = (int)(row($db, "SELECT COUNT(*) AS c FROM reports WHERE employee_id = ? AND review_status = 'needs_review'", [$empId])['c'] ?? 0);

    $consults = rows($db, "SELECT id, trigger_metric, trigger_value, trigger_unit, status, priority, followup_date, created_at
        FROM consultations WHERE employee_id = ? ORDER BY created_at DESC, id DESC LIMIT 25", [$empId]);

    // Compute current age from birth_date when available.
    $age = null;
    if (!empty($employee['birth_date']) && valid_date((string)$employee['birth_date'])) {
        $age = (new DateTimeImmutable((string)$employee['birth_date']))->diff(new DateTimeImmutable('today'))->y;
    }

    // Aggregate latest structured medical-background values across multi-year APE profiles.
    $latestProfile = $profiles[0] ?? null;
    $currentYearProfile = null;
    foreach ($profiles as $p) {
        if ((int)$p['ape_year'] === $year) {
            $currentYearProfile = $p;
            break;
        }
    }

    $pickLatestText = static function (array $rows, string $field): array {
        $items = [];
        foreach ($rows as $row) {
            $val = trim((string)($row[$field] ?? ''));
            if ($val !== '') {
                $items[] = ['year' => (int)$row['ape_year'], 'text' => $val];
            }
        }
        return $items;
    };

    $conditionsList = $pickLatestText($profiles, 'conditions_reported');
    $allergiesList  = $pickLatestText($profiles, 'allergies');
    $medsList       = $pickLatestText($profiles, 'medications');
    $familyList     = $pickLatestText($profiles, 'family_history');
    $surgeryList    = $pickLatestText($profiles, 'surgery_hospitalization');
    $lifestyleList  = $pickLatestText($profiles, 'lifestyle');
    $screeningList  = $pickLatestText($profiles, 'screening_history');

    // Also collect distinct clinic-prescribed medicines (visible to clinic staff).
    $visitPrescriptions = [];
    if ($clinic) {
        foreach ($visits as $v) {
            $rx = trim((string)($v['prescription'] ?? ''));
            if ($rx !== '') {
                $visitPrescriptions[] = ['date' => (string)$v['visit_date'], 'text' => $rx];
            }
        }
    }

    // Latest blood type, weight, height, BMI, blood pressure, and heart rate.
    $bloodType = '';
    $weightKg = null;
    $heightM = null;
    foreach ($profiles as $p) {
        if ($bloodType === '' && trim((string)$p['blood_type']) !== '') {
            $bloodType = trim((string)$p['blood_type']);
        }
        if ($weightKg === null && $p['weight_kg'] !== null && (float)$p['weight_kg'] > 0) {
            $weightKg = (float)$p['weight_kg'];
        }
        if ($heightM === null && $p['height_m'] !== null && (float)$p['height_m'] > 0) {
            $heightM = (float)$p['height_m'];
        }
    }
    $latestBmi = ($weightKg !== null && $heightM !== null && $heightM > 0)
        ? round($weightKg / ($heightM * $heightM), 1)
        : null;
    foreach ($visits as $v) {
        if ($latestBmi === null && $v['bmi'] !== null && (float)$v['bmi'] > 0) {
            $latestBmi = (float)$v['bmi'];
            break;
        }
    }

    // Build chronological heart-rate & blood-pressure series across visits + Daily BP Rounds + APE profiles (oldest -> newest).
    $vitalReadings = function_exists('employee_vital_readings') ? employee_vital_readings($db, $empId, 100) : [];
    $vitalSeries = [];
    foreach ($visits as $v) {
        if ($v['pulse'] !== null || ($v['systolic'] !== null && $v['diastolic'] !== null)) {
            $vitalSeries[] = [
                'date' => (string)$v['visit_date'],
                'label' => display_date((string)$v['visit_date']),
                'pulse' => $v['pulse'] !== null ? (int)$v['pulse'] : null,
                'systolic' => $v['systolic'] !== null ? (int)$v['systolic'] : null,
                'diastolic' => $v['diastolic'] !== null ? (int)$v['diastolic'] : null,
                'source' => 'Visit',
            ];
        }
    }
    foreach ($vitalReadings as $vr) {
        $vitalSeries[] = [
            'date' => (string)$vr['measured_date'],
            'label' => display_date((string)$vr['measured_date']),
            'pulse' => $vr['pulse'] !== null ? (int)$vr['pulse'] : null,
            'systolic' => (int)$vr['systolic'],
            'diastolic' => (int)$vr['diastolic'],
            'source' => 'Daily BP Round',
        ];
    }
    foreach ($profiles as $p) {
        if ($p['pulse'] !== null || ($p['systolic'] !== null && $p['diastolic'] !== null)) {
            $pDate = (string)($p['assessment_date'] ?: ($p['profile_received_at'] ? substr((string)$p['profile_received_at'], 0, 10) : $p['ape_year'] . '-01-01'));
            $vitalSeries[] = [
                'date' => $pDate,
                'label' => (string)$p['ape_year'] . ' APE',
                'pulse' => $p['pulse'] !== null ? (int)$p['pulse'] : null,
                'systolic' => $p['systolic'] !== null ? (int)$p['systolic'] : null,
                'diastolic' => $p['diastolic'] !== null ? (int)$p['diastolic'] : null,
                'source' => 'APE',
            ];
        }
    }
    usort($vitalSeries, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
    $vitalSeries = array_slice($vitalSeries, -14);

    $latestPulse = null;
    $latestBp = null;
    $latestVitalDate = '';
    foreach (array_reverse($vitalSeries) as $pt) {
        if ($latestPulse === null && $pt['pulse'] !== null) {
            $latestPulse = $pt['pulse'];
            if ($latestVitalDate === '') $latestVitalDate = $pt['label'];
        }
        if ($latestBp === null && $pt['systolic'] !== null && $pt['diastolic'] !== null) {
            $latestBp = $pt['systolic'] . '/' . $pt['diastolic'];
            if ($latestVitalDate === '') $latestVitalDate = $pt['label'];
        }
    }

    // Current-year APE readiness percentage (3 steps: Profile, Approved Lab, Clinician Assessment).
    $hasYearProfile = $currentYearProfile !== null && !empty($currentYearProfile['profile_received_at']);
    $hasYearLab = false;
    foreach ($reports as $r) {
        if ((int)$r['ape_year'] === $year && $r['document_type'] === 'laboratory') {
            $hasYearLab = true;
            break;
        }
    }
    $hasYearAssessment = $currentYearProfile !== null && !empty($currentYearProfile['assessed_at']);
    $apeStepsDone = ($hasYearProfile ? 1 : 0) + ($hasYearLab ? 1 : 0) + ($hasYearAssessment ? 1 : 0);
    $apeScorePct = (int)round(($apeStepsDone / 3) * 100);

    // Most recent check-up date (latest visit or latest clinician APE assessment).
    $lastCheckupDate = '';
    if ($visits) {
        $lastCheckupDate = (string)$visits[0]['visit_date'];
    }
    foreach ($profiles as $p) {
        $ad = (string)($p['assessment_date'] ?: ($p['assessed_at'] ? substr((string)$p['assessed_at'], 0, 10) : ''));
        if ($ad !== '' && ($lastCheckupDate === '' || $ad > $lastCheckupDate)) {
            $lastCheckupDate = $ad;
        }
    }

    // Historical Documentation Coverage across 8 real clinical domains.
    $coverageDomains = [
        'Conditions' => !empty($conditionsList),
        'Allergies' => !empty($allergiesList),
        'Medications' => !empty($medsList) || !empty($visitPrescriptions),
        'Family history' => !empty($familyList),
        'Surgeries' => !empty($surgeryList),
        'Baseline vitals' => !empty($vitalSeries),
        'Approved lab' => !empty($reports),
        'Clinic visit' => !empty($visits),
    ];
    $coveredCount = count(array_filter($coverageDomains));
    $coveragePct = (int)round(($coveredCount / count($coverageDomains)) * 100);

    // Latest clinician summary/guidance banner.
    $clinicalBannerTitle = 'Annual Health Summary';
    $clinicalBannerText = 'Complete your ' . $year . ' APE profile and laboratory upload to keep your medical history current.';
    $clinicalBannerUrl = $clinic ? url('profile', ['id' => $empId, 'year' => $year]) : url('profile', ['year' => $year]);
    if ($visits && trim((string)$visits[0]['share_guidance']) !== '') {
        $clinicalBannerTitle = 'Latest Clinic Guidance · ' . display_date((string)$visits[0]['visit_date']);
        $clinicalBannerText = mb_strimwidth(trim((string)$visits[0]['share_guidance']), 0, 115, '…');
        $clinicalBannerUrl = $clinic ? url('visit', ['id' => $visits[0]['id']]) : url('health');
    } elseif ($latestProfile && trim((string)$latestProfile['clinical_assessment']) !== '') {
        $clinicalBannerTitle = (int)$latestProfile['ape_year'] . ' APE Clinician Assessment';
        $clinicalBannerText = mb_strimwidth(trim((string)$latestProfile['clinical_assessment']), 0, 115, '…');
        $clinicalBannerUrl = $clinic ? url('profile', ['id' => $empId, 'year' => (int)$latestProfile['ape_year']]) : url('profile', ['year' => (int)$latestProfile['ape_year']]);
    }

    // Unified chronological medical history timeline (visits + approved labs + APE years + consultations).
    $timeline = [];
    foreach ($visits as $v) {
        $detail = $clinic
            ? trim(($v['assessment'] ?: $v['chief_complaint'] ?: $v['treatment']) ?: $v['disposition'])
            : trim(($v['share_guidance'] ?: $v['disposition']));
        $vitalsBits = [];
        if ($v['systolic'] !== null && $v['diastolic'] !== null) $vitalsBits[] = 'BP ' . $v['systolic'] . '/' . $v['diastolic'];
        if ($v['pulse'] !== null) $vitalsBits[] = $v['pulse'] . ' bpm';
        if ($v['bmi'] !== null) $vitalsBits[] = 'BMI ' . $v['bmi'];
        $timeline[] = [
            'type' => 'visit',
            'tag' => 'Clinic visit',
            'date' => (string)$v['visit_date'],
            'date_label' => display_date((string)$v['visit_date']),
            'title' => (string)$v['reason'],
            'subtitle' => $detail !== '' ? mb_strimwidth($detail, 0, 110, '…') : (string)$v['disposition'],
            'meta' => implode(' · ', array_filter([$v['provider_name'], implode(' · ', $vitalsBits)])),
            'badge' => (string)$v['disposition'],
            'href' => $clinic ? url('visit', ['id' => $v['id']]) : '',
        ];
    }
    foreach ($vitalReadings as $vr) {
        $subParts = [];
        if (!empty($vr['measured_time'])) {
            $subParts[] = 'Time ' . $vr['measured_time'];
        }
        if ($vr['pulse'] !== null) {
            $subParts[] = 'Pulse ' . (int)$vr['pulse'] . ' bpm';
        }
        if (!empty($vr['is_repeat'])) {
            $subParts[] = 'Repeat measurement';
        }
        if (!$subParts) {
            $subParts[] = 'Confirmed clinic blood pressure check';
        }
        $metaParts = [];
        if (!empty($vr['recorded_by_name'])) {
            $metaParts[] = 'Recorded by ' . $vr['recorded_by_name'];
        }
        if (!empty($vr['office_at_reading'])) {
            $metaParts[] = (string)$vr['office_at_reading'];
        }
        // Employees see ONLY their own confirmed BP entry (never linked to the clinic-only multi-employee round sheet).
        $timeline[] = [
            'type' => 'vital',
            'tag' => 'Daily BP Round',
            'date' => (string)$vr['measured_date'],
            'date_label' => display_date((string)$vr['measured_date']),
            'title' => 'Blood Pressure ' . (int)$vr['systolic'] . '/' . (int)$vr['diastolic'] . ' mmHg',
            'subtitle' => implode(' · ', $subParts),
            'meta' => implode(' · ', $metaParts),
            'badge' => 'Confirmed',
            'href' => ($clinic && !empty($vr['source_round_id'])) ? url('bp_round', ['id' => (int)$vr['source_round_id']]) : '',
        ];
    }
    foreach ($reports as $r) {
        $rDate = (string)($r['report_date'] ?: substr((string)$r['created_at'], 0, 10));
        $docName = DOCUMENT_TYPES[$r['document_type']] ?? 'Clinical report';
        $timeline[] = [
            'type' => 'lab',
            'tag' => $r['document_type'] === 'laboratory' ? 'Lab panel' : $docName,
            'date' => $rDate,
            'date_label' => display_date($rDate),
            'title' => $r['report_no'] ? $docName . ' · ' . $r['report_no'] : $docName . ' #' . $r['id'],
            'subtitle' => trim(($r['laboratory'] ?: 'Approved clinical report') . ((int)$r['test_count'] > 0 ? ' · ' . (int)$r['test_count'] . ' verified reading' . ((int)$r['test_count'] === 1 ? '' : 's') : '')),
            'meta' => $r['ape_year'] ? (int)$r['ape_year'] . ' APE record' : 'Non-APE report',
            'badge' => 'Submitted',
            'href' => url('report', ['id' => $r['id']]),
        ];
    }
    foreach ($profiles as $p) {
        $pDate = (string)($p['assessment_date'] ?: ($p['profile_received_at'] ? substr((string)$p['profile_received_at'], 0, 10) : $p['ape_year'] . '-01-01'));
        $summaryBits = [];
        if (trim((string)$p['conditions_reported']) !== '') $summaryBits[] = 'Conditions noted';
        if (trim((string)$p['allergies']) !== '') $summaryBits[] = 'Allergies noted';
        if (!empty($p['assessed_at'])) $summaryBits[] = 'Clinician assessed';
        $timeline[] = [
            'type' => 'ape',
            'tag' => 'Annual exam',
            'date' => $pDate,
            'date_label' => (int)$p['ape_year'] . ' APE',
            'title' => (int)$p['ape_year'] . ' Annual Physical Exam Profile',
            'subtitle' => trim((string)$p['clinical_assessment']) !== ''
                ? mb_strimwidth(trim((string)$p['clinical_assessment']), 0, 110, '…')
                : ($summaryBits ? implode(' · ', $summaryBits) : 'Personal health history recorded'),
            'meta' => !empty($p['assessor']) ? 'Assessed by ' . $p['assessor'] : 'Health profile saved',
            'badge' => !empty($p['assessed_at']) ? 'Assessed' : 'Profile saved',
            'href' => $clinic ? url('profile', ['id' => $empId, 'year' => (int)$p['ape_year']]) : url('profile', ['year' => (int)$p['ape_year']]),
        ];
    }
    foreach ($consults as $c) {
        $cDate = substr((string)$c['created_at'], 0, 10);
        $timeline[] = [
            'type' => 'consult',
            'tag' => 'Consultation',
            'date' => $cDate,
            'date_label' => display_date($cDate),
            'title' => $c['trigger_metric'] . ' · ' . trim($c['trigger_value'] . ' ' . $c['trigger_unit']),
            'subtitle' => 'Online clinic check-in' . ($c['followup_date'] ? ' · Follow-up ' . display_date((string)$c['followup_date']) : ''),
            'meta' => CONSULT_PRIORITY_LABELS[$c['priority']] ?? (string)$c['priority'],
            'badge' => CONSULT_STATUS_LABELS[$c['status']] ?? (string)$c['status'],
            'href' => url('consult', ['id' => $c['id']]),
        ];
    }
    usort($timeline, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));

    return [
        'age' => $age,
        'blood_type' => $bloodType,
        'weight_kg' => $weightKg,
        'height_m' => $heightM,
        'bmi' => $latestBmi,
        'ape_score_pct' => $apeScorePct,
        'ape_steps_done' => $apeStepsDone,
        'last_checkup_date' => $lastCheckupDate,
        'latest_pulse' => $latestPulse,
        'latest_bp' => $latestBp,
        'latest_vital_date' => $latestVitalDate,
        'vital_series' => $vitalSeries,
        'coverage_pct' => $coveragePct,
        'covered_count' => $coveredCount,
        'coverage_total' => count($coverageDomains),
        'coverage_domains' => $coverageDomains,
        'banner_title' => $clinicalBannerTitle,
        'banner_text' => $clinicalBannerText,
        'banner_url' => $clinicalBannerUrl,
        'conditions' => $conditionsList,
        'allergies' => $allergiesList,
        'medications' => $medsList,
        'visit_prescriptions' => $visitPrescriptions,
        'family_history' => $familyList,
        'surgeries' => $surgeryList,
        'lifestyle' => $lifestyleList,
        'screenings' => $screeningList,
        'profiles' => $profiles,
        'visits_count' => count($visits),
        'vitals_count' => count($vitalReadings),
        'reports_count' => count($reports),
        'pending_labs' => $pendingLabs,
        'consults_count' => count($consults),
        'timeline' => $timeline,
    ];
}
