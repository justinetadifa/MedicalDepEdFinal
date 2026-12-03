<?php
declare(strict_types=1);

/**
 * Employee Pre-Consultation Check-In & Clinic Consultation Workspace (Sections 4 & 5).
 *
 * Design guarantees:
 * - Independent priority ('routine'|'elevated'|'urgent'), status ('open'|'waiting_employee'|'escalated_doctor'|'resolved'),
 *   and assignment ('nurse'|'doctor') stored and validated server-side.
 * - Immutable triggering finding snapshot preserved even when newer lab/vital readings arrive later.
 * - Atomic idempotent creation preventing duplicates from double-click, retry, or page refresh.
 * - Strict separation of internal notes (is_internal_note = 1) at the SQL layer: NEVER returned to personnel.
 * - Strict role enforcement: Personnel (own cases only, public replies); Nurse (reply, follow-up, escalate + internal note);
 *   Doctor (reply, internal note, resolve, initiate official prefilled SOAP visit); ICT (zero clinical access).
 * - Self-triage guard: a clinic staff member who is also a DepEd employee cannot clinically triage their own case.
 */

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

    if ($key === 'blood pressure') {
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

/**
 * Load one consultation with its employee metadata and messages.
 * STRICT PRIVACY: When $includeInternalNotes is false (personnel), SQL explicitly excludes is_internal_note = 1
 * so private nurse-to-doctor notes never appear in queries, counts, HTML, JSON, previews, or printouts.
 */
function consultation_by_id(PDO $db, int $id, bool $includeInternalNotes): ?array
{
    $record = row($db, 'SELECT c.*, e.full_name, e.employee_no, e.office, e.sex, e.birth_date, e.contact_no,
            a.display_name AS assigned_name
        FROM consultations c
        JOIN employees e ON e.id = c.employee_id
        LEFT JOIN accounts a ON a.id = c.assigned_account_id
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
    return rows($db, "SELECT c.id, c.employee_id, c.source_kind, c.source_record_id, c.source_item_key,
            c.trigger_metric, c.trigger_value, c.trigger_unit, c.trigger_measured_at, c.trigger_range,
            c.trigger_printed_flag, c.trigger_comparison, c.priority, c.status, c.assigned_role,
            c.followup_date, c.linked_visit_id, c.last_activity_at, c.created_at, c.resolved_at,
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
    $dateStr = $consultation['trigger_measured_at'] ? display_date($consultation['trigger_measured_at']) : 'Date missing';
    $compLabel = match ($consultation['trigger_comparison']) {
        'above_range' => "Above lab's range",
        'below_range' => "Below lab's range",
        'within_range' => "Within lab's range",
        default => 'Needs clinician review',
    };
    $trigLine = trim($consultation['trigger_metric'] . ': ' . $consultation['trigger_value'] . ' ' . $consultation['trigger_unit'])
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
        '- Symptoms reported: ' . $symText . ($consultation['red_flag_triggered'] ? ' [Red-flag symptom checked]' : ''),
        '- Past 1-2 weeks mood/stress: ' . $moodText,
        '- Sleep pattern: ' . $sleepText,
        '- Medication adherence: ' . $medText,
    ];
    if ($consultation['employee_note'] !== '') {
        $subjectiveLines[] = '- Patient note: ' . $consultation['employee_note'];
    }

    $ctx = consultation_context_readings($db, $consultation, $employee);
    $objectiveLines = [
        'Historical triggering record (verify clinically):',
        '- ' . $trigLine,
    ];
    if ($consultation['trigger_printed_flag'] !== '') {
        $objectiveLines[] = '- Printed laboratory flag: ' . $consultation['trigger_printed_flag'];
    }
    foreach ($ctx['newer'] as $nw) {
        $objectiveLines[] = '- Newer reading (' . ($nw['date'] ? display_date($nw['date']) : 'Date missing') . '): ' . $nw['value'];
    }
    foreach (array_slice($ctx['prior'], 0, 2) as $pr) {
        $objectiveLines[] = '- Prior reading (' . ($pr['date'] ? display_date($pr['date']) : 'Date missing') . '): ' . $pr['value'];
    }

    return [
        'employee_id' => (int)$consultation['employee_id'],
        'consultation_id' => (int)$consultation['id'],
        'visit_date' => date('Y-m-d'),
        'reason' => $consultation['source_kind'] === 'visit_bp' ? 'Chronic disease monitoring' : 'Laboratory interpretation',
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
