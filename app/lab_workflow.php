<?php
declare(strict_types=1);

/** Check transcription against the printed text only. Never infer or substitute a result. */
function lab_scan_checks(array $test): array
{
    $flags = [];
    $name = strtolower(trim((string)preg_replace('/\s*\([^)]*\)$/', '', $test['test_name'] ?? '')));
    $value = trim($test['result_value'] ?? '');
    $unit = trim($test['unit'] ?? '');
    $ref = trim($test['reference_range'] ?? '');
    foreach ($test['review_reasons'] ?? [] as $reason) {
        if ($reason === 'Employee entry') {
            continue;
        }
        $field = $reason === 'Test name matched approximately' ? 'name' : 'value';
        $flags[$field] = $reason;
    }
    if ($name === '' && $value !== '') {
        $flags['name'] = 'Check the test name';
    }
    if ($value === '' && $name !== '') {
        $flags['value'] = 'Result missing';
    }
    if (!preg_match('/\d/', $value)) {
        return $flags;
    }
    if ($unit === '' && !in_array($name, UNITLESS_EVAL_TESTS, true)) {
        $flags['unit'] = 'Check for a missing unit';
    } elseif (preg_match('/(?:[|?]|(?:mol|mg|g)\/[1I]|\/[1|])$/u', $unit) || preg_match('/^(?:m|u|µ|μ)?mol[l1]?$/iu', $unit)) {
        $flags['unit'] = 'Check the unit spelling';
    }
    // OCR sometimes attaches the printed unit directly to the upper bound.
    $range = parse_printed_reference_range((string)preg_replace('/(?<=\d)(?=[a-zA-Zµμ%])/u', ' ', $ref));
    if ($range['ok'] && $range['unit'] !== '' && $unit !== ''
        && canonical_unit_key($range['unit']) !== canonical_unit_key($unit)) {
        $flags['unit'] = 'Result and reference units differ';
    }
    if (preg_match('/\d[.,]{2,}\d|\d[.,]\d+[.,]\d|[0-9][OoIl]|[OoIl][0-9]/', $value)) {
        $flags['value'] = 'Check digits and decimal marks';
    }
    if (preg_match('/(\d+\.\d+)\s*[-–]\s*(\d+)(?![.,\d])/u', $ref, $parts)
        && (float)$parts[1] > 0 && (float)$parts[2] >= 10 * (float)$parts[1]) {
        $flags['reference'] = 'Check decimal marks in the reference range';
    }
    // Flag an integer printed on a very different scale from a decimal reference.
    // Even a correctly transcribed value can trigger this prompt.
    if ($range['ok'] && preg_match('/^\d{2,}$/', $value) && preg_match('/\d\.\d/', $ref)) {
        $scale = (float)($range['max'] ?? $range['bound']);
        if ($scale > 0 && (float)$value >= 10 * $scale) {
            $flags['value'] = 'Verify the decimal point against the scan';
        }
    }
    return $flags;
}

/** Only return a scan to the enabled employee account that uploaded it. */
function can_return_lab(array $report, array $user): bool
{
    return in_array($user['role'], ['doctor', 'nurse'], true)
        && $report['document_type'] === 'laboratory' && $report['review_status'] === 'needs_review'
        && !empty($report['storage_key']) && (int)$report['uploader_employee_id'] === (int)$report['employee_id']
        && (int)$report['employee_id'] !== (int)($user['employee_id'] ?? 0)
        && (int)$report['submitted_by'] !== (int)$user['id'];
}

/** Opening a page never changes the report. Both staff actions take an explicit, versioned POST. */
function change_lab_review(PDO $db, int $id, int $revision, array $user, string $action, string $message = ''): void
{
    $report = report_by_id($db, $id);
    if (!$report || !can_return_lab($report, $user) || !in_array($action, ['start_review', 'return_lab'], true)) {
        throw new DomainException('This report is unavailable for that review action.');
    }
    $return = $action === 'return_lab';
    $message = trim($message);
    if ($return && ($message === '' || mb_strlen($message) > 600)) {
        throw new DomainException('Tell the employee what to correct in 1 to 600 characters.');
    }
    if (!$return && lab_progress($db, $report)['stage'] !== 'submitted') {
        throw new DomainException('Review is already in progress.');
    }
    $db->beginTransaction();
    try {
        $changed = execute($db, "UPDATE reports SET review_status = ?, review_message = ?, edit_version = edit_version + 1
            WHERE id = ? AND document_type = 'laboratory' AND review_status = 'needs_review' AND edit_version = ?", [
            $return ? 'returned' : 'needs_review', $return ? $message : $report['review_message'], $id, $revision,
        ]);
        if ($changed->rowCount() !== 1) {
            throw new LogicException('This report has changed. Check the latest version before continuing.');
        }
        record_event($db, (int)$user['id'], 'report', $id, $return ? 'lab_returned' : 'review_started');
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** Dates describe the current review cycle. Earlier events remain in the audit trail. */
function lab_progress(PDO $db, array $report): array
{
    $dates = ['draft' => $report['created_at'], 'submitted' => null, 'review' => null, 'approved' => null];
    $stage = 'draft';
    if ($report['review_status'] === 'employee_draft') {
        return compact('stage', 'dates');
    }
    $stage = 'submitted';
    $dates['submitted'] = $report['created_at'];
    foreach (rows($db, "SELECT event_name, created_at FROM record_events
        WHERE record_kind = 'report' AND record_id = ? ORDER BY id", [$report['id']]) as $event) {
        $name = $event['event_name'];
        if (in_array($name, ['employee_submitted', 'employee_resubmitted'], true)) {
            $stage = 'submitted';
            $dates['submitted'] = $event['created_at'];
            $dates['review'] = null;
        } elseif (in_array($name, ['review_started', 'draft_saved', 'ocr_retried', 'interpretation_saved', 'lab_returned', 'approved'], true)) {
            $stage = 'review';
            $dates['review'] ??= $event['created_at'];
            if ($name === 'lab_returned') {
                $dates['returned'] = $event['created_at'];
            }
        }
    }
    if ($report['review_status'] === 'returned') {
        $stage = 'returned';
    } elseif ($report['review_status'] === 'reviewed') {
        $stage = 'approved';
        $dates['approved'] = $report['reviewed_at'];
    }
    return compact('stage', 'dates');
}

// Both the filter and the displayed category come from the same event mapping.
const LAB_NOTIFICATION_TYPES = [
    'submitted' => ['created', 'employee_submitted'],
    'corrections' => ['employee_corrected', 'employee_resubmitted'],
    'review' => ['review_started', 'draft_saved', 'ocr_retried', 'interpretation_saved'],
    'returned' => ['lab_returned'],
    'approved' => ['approved'],
];

/** Resolve the sender in the same query as the event. Only clinic users can request the shared queue. */
function lab_notification_rows(PDO $db, int $actor, ?int $employee, int $limit, int $read = 0, int $before = 0, string $category = 'all'): array
{
    if ($employee === null) {
        // The original upload was the submission for scans created before the draft workflow.
        $source = "FROM reports r JOIN employees e ON e.id = r.employee_id
            JOIN accounts a ON a.id = r.submitted_by AND a.employee_id = r.employee_id
            JOIN record_events ev ON ev.id = (
                SELECT MAX(x.id) FROM record_events x WHERE x.record_kind = 'report' AND x.record_id = r.id
                AND x.event_name IN ('created','employee_submitted','employee_corrected','employee_resubmitted'))
            WHERE r.review_status = 'needs_review' AND r.document_type = 'laboratory'
              AND r.storage_key IS NOT NULL AND r.submitted_by <> ?";
        $params = [$actor];
    } else {
        // Never supply another employee's identity in My Health, even on legacy events.
        $source = "FROM reports r JOIN record_events ev ON ev.id = (
                SELECT MAX(x.id) FROM record_events x WHERE x.record_kind = 'report' AND x.record_id = r.id
                AND x.event_name IN ('review_started','draft_saved','ocr_retried','interpretation_saved','lab_returned','approved','employee_resubmitted')
                AND (r.review_status <> 'reviewed' OR x.event_name = 'approved'))
            LEFT JOIN accounts a ON a.id = ev.account_id AND a.role IN ('doctor','nurse')
            LEFT JOIN employees e ON e.id = a.employee_id
            WHERE r.employee_id = ? AND r.document_type = 'laboratory'
              AND r.review_status <> 'employee_draft' AND ev.event_name <> 'employee_resubmitted'
              AND (r.review_status <> 'returned' OR r.submitted_by = ?)";
        $params = [$employee, $actor];
    }
    // Apply the cursor after choosing the latest event so an older action never duplicates a report.
    if ($before > 0) {
        $source .= ' AND ev.id < ?';
        $params[] = $before;
        if ($category === 'unread') {
            $source .= ' AND ev.id > ?';
            $params[] = $read;
        } elseif (isset(LAB_NOTIFICATION_TYPES[$category])) {
            $names = LAB_NOTIFICATION_TYPES[$category];
            $source .= ' AND ev.event_name IN (' . implode(',', array_fill(0, count($names), '?')) . ')';
            array_push($params, ...$names);
        }
    }
    // A staff member submitting their own report is acting as an employee, not as its reviewer.
    $reviewerRole = $employee === null ? 'NULL' : 'a.role';
    return rows($db, "SELECT r.id, ev.id AS event_id, ev.created_at, ev.event_name, $reviewerRole AS reviewer_role,
        COALESCE(e.full_name, a.display_name) AS full_name, e.office, a.id AS sender_id, a.avatar_key,
        COUNT(*) OVER () AS total_count, SUM(ev.id > ?) OVER () AS unread_count
        $source ORDER BY ev.id DESC LIMIT ?", [$read, ...$params, $limit]);
}

/** Preserve roster division names and map sections (e.g. Admin – Payroll) to their parent division. */
function lab_notification_item(array $ev, int $read = 0): array
{
    $office = trim((string)($ev['office'] ?? ''));
    $division = office_division($office);
    $name = trim((string)($ev['full_name'] ?? '')) ?: 'Clinic team';
    $parts = preg_split('/\s+/u', $name);
    $initials = mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    $type = 'submitted';
    foreach (LAB_NOTIFICATION_TYPES as $key => $names) {
        if (in_array($ev['event_name'], $names, true)) {
            $type = $key;
            break;
        }
    }
    [$label, $badge] = match ($ev['event_name']) {
        'employee_corrected' => ['Sent corrections', 'Corrections sent'],
        'employee_resubmitted' => ['Resubmitted a lab report', 'Resubmitted'],
        'approved' => ['Lab report approved', 'Approved'],
        'lab_returned' => ['Corrections requested', 'Correction needed'],
        'review_started', 'draft_saved', 'ocr_retried', 'interpretation_saved' => ['Clinic review in progress', 'Under review'],
        default => ['Submitted a lab report', 'Submitted'],
    };
    $timestamp = strtotime($ev['created_at']);
    return [
        'id' => (int)$ev['id'], 'event' => (int)$ev['event_id'], 'new' => (int)$ev['event_id'] > $read,
        'type' => $type, 'label' => $label, 'badge' => $badge,
        'time' => date('M j, g:i A', $timestamp), 'date' => date('c', $timestamp),
        'name' => $name,
        'reviewerRole' => match ($ev['reviewer_role'] ?? null) {
            'nurse' => 'Nurse', 'doctor' => 'Doctor', default => null,
        },
        'initials' => $initials,
        'division' => $office === '' ? (empty($ev['sender_id']) ? 'DepEd Regional Office I' : 'Division unassigned')
            : ($division['key'] === 'other' || stripos($office, 'division') !== false ? $office : $division['name']),
        'avatar' => account_avatar_url(['id' => $ev['sender_id'], 'avatar_key' => $ev['avatar_key']]),
    ];
}

/** One visible event per report. No test values, storage keys or clinic instructions in the payload. */
function lab_notification_feed(PDO $db, array $user, string $workspace, int $seenThrough = 0, int $before = 0, string $category = 'all'): array
{
    $actor = (int)$user['id'];
    $employee = (int)($user['employee_id'] ?? 0);
    if ($workspace === 'clinic' && in_array($user['role'], ['doctor', 'nurse'], true)) {
        $employee = null;
    } elseif ($workspace !== 'employee' || $employee < 1) {
        throw new DomainException('Lab notifications are unavailable here.');
    }
    $read = (int)(row($db, 'SELECT last_event_id FROM lab_notification_reads WHERE account_id = ? AND workspace = ?',
        [$actor, $workspace])['last_event_id'] ?? 0);
    $read = max($read, $seenThrough);
    $events = lab_notification_rows($db, $actor, $employee, 20, $read, $before, $category);
    $latest = (int)($events[0]['event_id'] ?? 0);
    if ($seenThrough > 0 && $latest > 0 && !$before) {
        execute($db, 'INSERT INTO lab_notification_reads (account_id, workspace, last_event_id) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE last_event_id = GREATEST(last_event_id, VALUES(last_event_id))',
            [$actor, $workspace, min($latest, $seenThrough)]);
    }
    $items = array_map(static fn(array $ev): array => lab_notification_item($ev, $read), $events);
    $total = (int)($events[0]['total_count'] ?? 0);
    $more = $total > count($items);
    if ($before) {
        return compact('items', 'more');
    }
    $unread = (int)($events[0]['unread_count'] ?? 0);
    $pending = $workspace === 'clinic'
        ? (int)row($db, "SELECT COUNT(*) AS n FROM reports WHERE review_status = 'needs_review'")['n'] : null;
    return compact('items', 'latest', 'unread', 'pending', 'total', 'more');
}
