<?php
declare(strict_types=1);

require_once __DIR__ . '/lab_workflow.php';

/**
 * Database query helpers, DepEd RO I division grouping, laboratory panel inference,
 * report review/approval transactions, and longitudinal trend builders.
 */

// --- 1. Lab Panel Definitions & DepEd RO I Division Grouping ---

const LAB_PANELS = ['Chemistry', 'Hematology', 'Urinalysis', 'Endocrinology/Tumor Markers', 'Unclassified'];

/**
 * Canonical DepEd Regional Office I functional divisions used to organize clinic queues
 * cleanly instead of one flat uncategorized table.
 */
const DEPED_DIVISIONS = [
    'admin'   => ['code' => 'ADM',  'short' => 'Administrative', 'name' => 'Administrative Division'],
    'ord'     => ['code' => 'ORD',  'short' => 'ORD / OARD',     'name' => 'Office of the Regional Director (ORD)'],
    'clmd'    => ['code' => 'CLMD', 'short' => 'CLMD',           'name' => 'Curriculum & Learning Management (CLMD)'],
    'essd'    => ['code' => 'ESSD', 'short' => 'ESSD',           'name' => 'Education Support Services (ESSD)'],
    'qad'     => ['code' => 'QAD',  'short' => 'QAD',            'name' => 'Quality Assurance Division (QAD)'],
    'finance' => ['code' => 'FIN',  'short' => 'Finance',        'name' => 'Finance Division'],
    'hrdd'    => ['code' => 'HRDD', 'short' => 'HRDD',           'name' => 'Human Resources Development (HRDD)'],
    'ftad'    => ['code' => 'FTAD', 'short' => 'FTAD',           'name' => 'Field Technical Assistance (FTAD)'],
    'pprd'    => ['code' => 'PPRD', 'short' => 'PPRD',           'name' => 'Policy Planning & Research (PPRD)'],
    'other'   => ['code' => 'OTH',  'short' => 'Other offices',  'name' => 'Other / Unassigned Offices'],
];

/**
 * Map any DepEd employee office/unit string (including the 21 official DEPED_OFFICES and seeded legacy
 * office labels) to its canonical parent Division metadata plus clean section/unit label.
 */
function office_division(string $office): array
{
    $raw = trim($office);
    $norm = strtolower(preg_replace('/\s+/u', ' ', str_replace(['–', '—'], '-', $raw)) ?? '');

    $key = match (true) {
        $norm === '' => 'other',
        str_starts_with($norm, 'admin') => 'admin',
        str_starts_with($norm, 'ord')
            || str_contains($norm, 'regional director')
            || str_contains($norm, 'information and communications technology')
            || preg_match('/\bict\b/', $norm) === 1 => 'ord',
        str_starts_with($norm, 'clmd')
            || str_contains($norm, 'curriculum') => 'clmd',
        str_contains($norm, 'education support services')
            || str_contains($norm, 'essd') => 'essd',
        str_contains($norm, 'quality assurance')
            || str_contains($norm, 'qad') => 'qad',
        str_contains($norm, 'finance') => 'finance',
        str_contains($norm, 'human resources')
            || str_contains($norm, 'hrdd') => 'hrdd',
        str_contains($norm, 'field technical assistance')
            || str_contains($norm, 'ftad') => 'ftad',
        str_contains($norm, 'policy planning')
            || str_contains($norm, 'pprd') => 'pprd',
        default => 'other',
    };

    $meta = DEPED_DIVISIONS[$key];
    // Extract concise unit/section suffix when formatted as "Admin – Asset Management" or "ORD – ICT Unit".
    $unit = $raw !== '' ? $raw : 'Unassigned office';
    if (preg_match('/^(?:admin|clmd|ord)\s*[–—-]\s*(.+)$/iu', $raw, $m)) {
        $unit = trim($m[1]);
    }
    return [
        'key' => $key,
        'code' => $meta['code'],
        'short' => $meta['short'],
        'name' => $meta['name'],
        'office' => $raw !== '' ? $raw : 'Unassigned office',
        'unit' => $unit,
    ];
}

/**
 * Organize clinical reports hierarchically by Division -> Specific Office/Unit.
 * Divisions and offices with pending reviews float to the top; within each office,
 * Pending reports appear ahead of approved reports ordered by most recent first.
 */
function group_reports_by_division(array $reports): array
{
    $groups = [];
    foreach ($reports as $report) {
        $div = office_division((string)($report['office'] ?? ''));
        $dKey = $div['key'];
        $oKey = $div['office'];
        if (!isset($groups[$dKey])) {
            $groups[$dKey] = [
                'key' => $dKey,
                'code' => $div['code'],
                'short' => $div['short'],
                'name' => $div['name'],
                'total' => 0,
                'pending' => 0,
                'reviewed' => 0,
                'paper_pending' => 0,
                'offices' => [],
            ];
        }
        if (!isset($groups[$dKey]['offices'][$oKey])) {
            $groups[$dKey]['offices'][$oKey] = [
                'office' => $oKey,
                'unit' => $div['unit'],
                'total' => 0,
                'pending' => 0,
                'reviewed' => 0,
                'reports' => [],
            ];
        }
        $isPending = ($report['review_status'] ?? '') === 'needs_review';
        $needsPaper = !empty($report['storage_key']) && empty($report['paper_received_at']);

        $groups[$dKey]['total']++;
        $groups[$dKey]['offices'][$oKey]['total']++;
        if ($isPending) {
            $groups[$dKey]['pending']++;
            $groups[$dKey]['offices'][$oKey]['pending']++;
        } elseif ($report['review_status'] === 'reviewed') {
            $groups[$dKey]['reviewed']++;
            $groups[$dKey]['offices'][$oKey]['reviewed']++;
        }
        if ($needsPaper) {
            $groups[$dKey]['paper_pending']++;
        }
        $groups[$dKey]['offices'][$oKey]['reports'][] = $report;
    }

    foreach ($groups as &$group) {
        foreach ($group['offices'] as &$officeBucket) {
            usort($officeBucket['reports'], static function (array $a, array $b): int {
                $aPend = ($a['review_status'] ?? '') === 'needs_review' ? 0 : 1;
                $bPend = ($b['review_status'] ?? '') === 'needs_review' ? 0 : 1;
                if ($aPend !== $bPend) {
                    return $aPend <=> $bPend;
                }
                return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''))
                    ?: ((int)$b['id'] <=> (int)$a['id']);
            });
        }
        unset($officeBucket);

        uasort($group['offices'], static function (array $a, array $b): int {
            return ($b['pending'] <=> $a['pending'])
                ?: ($b['total'] <=> $a['total'])
                ?: strcasecmp($a['office'], $b['office']);
        });
    }
    unset($group);

    uasort($groups, static function (array $a, array $b): int {
        return ($b['pending'] <=> $a['pending'])
            ?: ($b['total'] <=> $a['total'])
            ?: strcasecmp($a['name'], $b['name']);
    });

    return $groups;
}

/**
 * Resolve a test row's clinical panel using its stored panel column first, falling back
 * to pattern matching on test name and unit for legacy or unclassified entries.
 */
function lab_panel(array $test): string
{
    if (!empty($test['panel']) && in_array($test['panel'], LAB_PANELS, true)) {
        return $test['panel'];
    }
    $name = strtolower(trim((string)preg_replace('/\s*\([^)]*\)$/', '', (string)($test['test_name'] ?? ''))));
    $unit = strtolower(trim((string)($test['unit'] ?? '')));
    return match (true) {
        (bool)preg_match('/^(urine\b|specific gravity$|sp\.?\s*gravity$|spgravity$|pus cells$|color$|colour$|appearance$|transparency$|reaction$|ph$|ketones?$|nitrite$|urobilinogen$|leukocyte|leucocyte|epithelial|bacteria$|mucus|casts?$|crystals?$|amorphous|yeast|calcium oxalate)/', $name)
            || (bool)preg_match('/\/[hl]pf$/i', $unit) => 'Urinalysis',
        (bool)preg_match('/^(hemoglobin|hematocrit|red blood cell|white blood cell|wbc|rbc|platelet|hgb|hct|mcv|mchc?|rdw|mpv|plt|neutrophil|segmenter|lymphocyte|monocyte|eosinophil|basophil|esr)/', $name) => 'Hematology',
        (bool)preg_match('/^(tsh|ft[34]|free t[34]|total t[34]|t3|t4|psa|afp|cea|ca\s*125|ca\s*19-9|ca\s*15-3|beta[- ]?hcg|cortisol|prolactin|insulin|thyroid)/', $name) => 'Endocrinology/Tumor Markers',
        (bool)preg_match('/glucose|blood sugar|cholesterol|triglyceride|creatinine|uric acid|urea nitrogen|bilirubin|albumin|globulin|total protein|alkaline phosphatase|phosphatase|^(fbs|fbg|rbs|tc|tg|bun|bua|crea|sgpt|sgot|alt|ast|alp|hdl|ldl|vldl|sodium|potassium|chloride|calcium|hba1c|protein)\b/', $name) => 'Chemistry',
        default => 'Unclassified',
    };
}

/**
 * Load approved laboratory readings for one employee grouped as [panel][normalized_test][report_id][].
 * Preserves multiple representations (such as SI and conventional rows) under the same report entry.
 */
function chart_readings(PDO $db, int $employee, string $search, string $from, string $to): array
{
    $groups = [];
    $results = rows($db, "SELECT r.id, r.report_no, r.report_date, r.storage_key, r.source_mime, r.laboratory, t.*
        FROM reports r JOIN report_results t ON t.report_id = r.id
        WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory'"
        . (valid_date($from) ? ' AND r.report_date >= ?' : '')
        . (valid_date($to) ? ' AND r.report_date <= ?' : '')
        . ' ORDER BY r.report_date DESC, r.id DESC, t.row_order',
        [$employee, ...(valid_date($from) ? [$from] : []), ...(valid_date($to) ? [$to] : [])]);
    foreach ($results as $result) {
        $name = lab_test_key($result['test_name']);
        if ($search !== '' && stripos($result['test_name'], $search) === false && stripos($name, $search) === false) {
            continue;
        }
        $groups[lab_panel($result)][$name][$result['id']][] = $result;
    }
    return $groups;
}

// --- 2. Parameterized PDO Helpers & Audit Trail ---

/** Prepare and execute a parameterized SQL statement. */
function execute(PDO $db, string $sql, array $params = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

/** Execute a parameterized SELECT query and return all matching associative rows. */
function rows(PDO $db, string $sql, array $params = []): array
{
    return execute($db, $sql, $params)->fetchAll();
}

/** Execute a parameterized SELECT query and return the first row, or null when no row matches. */
function row(PDO $db, string $sql, array $params = []): ?array
{
    return execute($db, $sql, $params)->fetch() ?: null;
}

/** Write a lightweight metadata-only audit event to record_events (never stores clinical note bodies). */
function record_event(PDO $db, int $actor, string $kind, int $id, string $event): void
{
    execute($db, 'INSERT INTO record_events (account_id, record_kind, record_id, event_name) VALUES (?, ?, ?, ?)',
        [$actor, $kind, $id, $event]);
}

/**
 * Record an RA 10173 metadata-only read-access or file-download audit entry in access_audit_log.
 * Uses a privacy-preserving IP fingerprint and never stores clinical notes, values, or file bytes.
 */
function record_access_audit(
    PDO $db,
    array $user,
    array $config,
    string $actionName,
    string $resourceKind,
    int $resourceId = 0,
    ?int $subjectEmployeeId = null
): void {
    $actorId = (int)($user['id'] ?? 0);
    if ($actorId < 1) {
        return;
    }
    $role = substr((string)($user['role'] ?? 'unknown'), 0, 20);
    $ipHash = function_exists('client_ip_hash') ? client_ip_hash($config) : '';
    try {
        execute(
            $db,
            'INSERT INTO access_audit_log (account_id, actor_role, action_name, resource_kind, resource_id, subject_employee_id, ip_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $actorId,
                $role,
                substr($actionName, 0, 40),
                substr($resourceKind, 0, 32),
                max(0, $resourceId),
                $subjectEmployeeId !== null && $subjectEmployeeId > 0 ? $subjectEmployeeId : null,
                $ipHash,
            ]
        );
    } catch (PDOException) {
        // Non-fatal fallback if running against an older unmigrated database snapshot.
    }
}

// --- 3. Report Queries, Draft Creation, OCR Retry & Approval Workflow ---

/**
 * Query laboratory reports with optional search, review status filter, and employee scoping.
 *
 * Access rule: when $employee is set (personnel view), text search only matches
 * clinic-approved ('reviewed') reports so unverified OCR drafts are never exposed via search.
 */
function report_list(PDO $db, string $search = '', string $status = 'all', ?int $employee = null, string $office = ''): array
{
    $where = ["r.review_status <> 'employee_draft'"];
    $params = [];
    if ($employee !== null) {
        $where[] = 'r.employee_id = ?';
        $params[] = $employee;
    } elseif ($office !== '') {
        $where[] = 'e.office = ?';
        $params[] = $office;
    }
    if (in_array($status, ['needs_review', 'reviewed', 'returned'], true)) {
        $where[] = 'r.review_status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $matches = "(r.report_no LIKE ? OR r.laboratory LIKE ?
            OR EXISTS (SELECT 1 FROM report_results t WHERE t.report_id = r.id
                AND (t.test_name LIKE ? OR t.result_value LIKE ? OR t.unit LIKE ?
                    OR CONCAT(t.result_value, ' ', t.unit) LIKE ?)))";
        $where[] = $employee === null ? '(e.full_name LIKE ? OR e.employee_no LIKE ? OR e.office LIKE ? OR ' . $matches . ')'
            : "(r.review_status = 'reviewed' AND {$matches})";
        $params = array_merge($params, array_fill(0, $employee === null ? 9 : 6, '%' . $search . '%'));
    }
    $filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    return rows($db, 'SELECT r.*, e.full_name, e.office, e.employee_no,
        (SELECT COUNT(*) FROM report_results t WHERE t.report_id = r.id) AS test_count
        FROM reports r JOIN employees e ON e.id = r.employee_id' . $filter .
        ' ORDER BY r.created_at DESC, r.id DESC LIMIT 300', $params);
}

/** Load a single clinical report with employee details, reviewer/interpreter metadata, and ordered result rows. */
function report_by_id(PDO $db, int $id, ?int $draftOwner = null): ?array
{
    $record = row($db, 'SELECT r.*, e.full_name, e.employee_no, e.office,
        (SELECT ev.event_name FROM record_events ev WHERE ev.record_kind = \'report\' AND ev.record_id = r.id
            ORDER BY ev.id DESC LIMIT 1) AS last_report_event,
        a.employee_id AS uploader_employee_id,
        COALESCE(u.display_name, r.legacy_reviewer) AS reviewer, p.display_name AS receiver,
        ib.display_name AS interpreter_name, ib.role AS interpreter_role
        FROM reports r JOIN employees e ON e.id = r.employee_id
        LEFT JOIN accounts u ON u.id = r.reviewed_by LEFT JOIN accounts p ON p.id = r.received_by
        LEFT JOIN accounts a ON a.id = r.submitted_by AND a.enabled = 1
        LEFT JOIN accounts ib ON ib.id = r.interpretation_by
        WHERE r.id = ? AND (r.review_status <> \'employee_draft\' OR r.submitted_by = ?)', [$id, $draftOwner]);
    if ($record) {
        $record['results'] = rows($db, 'SELECT row_order, test_name, result_value, unit, panel, reference_range, remark, review_reasons FROM report_results
            WHERE report_id = ? ORDER BY row_order', [$id]);
        foreach ($record['results'] as &$resRow) {
            $decodedReasons = !empty($resRow['review_reasons']) ? json_decode((string)$resRow['review_reasons'], true) : [];
            $resRow['review_reasons'] = is_array($decodedReasons) ? $decodedReasons : [];
        }
        unset($resRow);
    }
    return $record;
}

function employee_lab_drafts(PDO $db, int $employeeId, int $actor): array
{
    return rows($db, "SELECT id, source_name, created_at FROM reports
        WHERE employee_id = ? AND submitted_by = ? AND review_status = 'employee_draft'
        ORDER BY created_at DESC, id DESC", [$employeeId, $actor]);
}

/** Show one notification per pending report, including corrections to earlier submissions. */
function clinic_lab_notifications(PDO $db, int $actor, int $limit = 3): array
{
    return lab_notification_rows($db, $actor, null, $limit);
}

/** An employee may correct their own scan until a clinician makes changes. */
function can_edit_employee_lab(array $report, int $employeeId, int $actor): bool
{
    if ($employeeId < 1 || $actor < 1 || (int)$report['employee_id'] !== $employeeId
        || (int)$report['submitted_by'] !== $actor || $report['document_type'] !== 'laboratory'
        || empty($report['storage_key'])) {
        return false;
    }
    if ($report['review_status'] === 'returned') {
        return true;
    }
    if (!empty($report['interpretation_by']) || !empty($report['paper_received_at'])) {
        return false;
    }
    $lastEvent = $report['last_report_event'] ?? null;
    $untouched = (int)$report['edit_version'] === 0 && ($lastEvent === 'created' || $lastEvent === null);
    return $report['review_status'] === 'employee_draft'
        || ($report['review_status'] === 'needs_review' && ($untouched
            || in_array($lastEvent, ['employee_submitted', 'employee_corrected', 'employee_resubmitted'], true)));
}

/** Only transcribed fields change here. The original file and clinical decisions stay intact. */
function save_employee_lab(PDO $db, array $report, int $employeeId, int $actor, int $revision, string $intent, array $details, array $tests): void
{
    $allowed = match ($report['review_status']) {
        'employee_draft' => ['save', 'submit'], 'returned' => ['resubmit'], 'needs_review' => ['correct'], default => [],
    };
    if (!can_edit_employee_lab($report, $employeeId, $actor) || $revision !== (int)$report['edit_version']
        || !in_array($intent, $allowed, true)) {
        throw new LogicException('This report has changed or is no longer editable. Check the latest version.');
    }
    $event = match ($intent) {
        'save' => 'employee_draft_saved', 'submit' => 'employee_submitted', 'correct' => 'employee_corrected',
        'resubmit' => 'employee_resubmitted',
    };
    $id = (int)$report['id'];
    $db->beginTransaction();
    try {
        $changed = execute($db, "UPDATE reports SET ape_year = ?, report_no = ?, report_date = ?, laboratory = ?,
            review_message = CASE WHEN review_status = 'returned' THEN '' ELSE review_message END,
            review_status = ?, edit_version = edit_version + 1
            WHERE id = ? AND employee_id = ? AND submitted_by = ? AND edit_version = ? AND review_status = ?
              AND document_type = 'laboratory'
              AND (review_status = 'returned' OR (interpretation_by IS NULL AND paper_received_at IS NULL))", [
            $details['ape_year'], $details['report_no'] === '' ? null : $details['report_no'],
            $details['report_date'], $details['laboratory'], $intent === 'save' ? 'employee_draft' : 'needs_review',
            $id, $employeeId, $actor, $revision, $report['review_status'],
        ]);
        if ($changed->rowCount() !== 1) {
            throw new LogicException('Someone updated this report. Check the latest version before making changes.');
        }
        replace_result_rows($db, $id, $tests);
        record_event($db, $actor, 'report', $id, $event);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** Replace all report_results rows for a report within an active database transaction. */
function replace_result_rows(PDO $db, int $id, array $tests): void
{
    execute($db, 'DELETE FROM report_results WHERE report_id = ?', [$id]);
    $insert = $db->prepare('INSERT INTO report_results
        (report_id, row_order, test_name, result_value, unit, panel, reference_range, remark, review_reasons) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($tests) as $position => $test) {
        $reasons = $test['review_reasons'] ?? [];
        if (is_string($reasons)) {
            $reasons = json_decode($reasons, true) ?: [];
        }
        $reasonsJson = (is_array($reasons) && $reasons)
            ? json_encode(array_values($reasons), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
            : null;
        $insert->execute([$id, $position + 1, $test['test_name'], $test['result_value'], $test['unit'],
            $test['panel'] ?? '', $test['reference_range'] ?? '', $test['remark'] ?? '', $reasonsJson]);
    }
}

/** Return true when a report is still pending review and has an attached original file for OCR retry. */
function can_retry_ocr(array $report): bool
{
    return $report['review_status'] === 'needs_review' && !empty($report['storage_key']);
}

/** Map raw JSON output from ocr/server.py into bounded column values for the reports table. */
function extraction_fields(array $extraction): array
{
    $fields = $extraction['fields'];
    $resultDate = $fields['report_date'] ?? '';
    return [
        'report_no' => substr($fields['report_no'] ?? '', 0, 60) ?: null,
        'report_date' => valid_date($resultDate) ? $resultDate : null,
        'laboratory' => substr($fields['laboratory'] ?? '', 0, 120),
        'extraction_method' => substr($extraction['engine'], 0, 24),
        'extraction_note' => json_encode($extraction['warnings'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
        'source_identity' => trim(($fields['name'] ?? '') . ' ' . ($fields['employee_no'] ?? '')),
        'document_check' => $extraction['document_check'],
        'interpretation' => substr(trim((string)($fields['interpretation'] ?? '')), 0, 3000) ?: null,
    ];
}

/** Only employee laboratory scans require an explicit submission after extraction. */
function create_report(PDO $db, int $employeeId, ?int $year, int $actor, ?array $scan, array $extraction, string $type, bool $employeeUpload = false): int
{
    $fields = extraction_fields($extraction);
    $status = $employeeUpload && $type === 'laboratory' ? 'employee_draft' : 'needs_review';
    $db->beginTransaction();
    try {
        execute($db, 'INSERT INTO reports (employee_id, ape_year, report_no, report_date, laboratory,
            storage_key, source_mime, source_name, source_hash, extraction_method, extraction_note, source_identity, submitted_by,
            document_type, document_check, interpretation, review_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $employeeId, $year, $fields['report_no'], $fields['report_date'], $fields['laboratory'],
            $scan['key'] ?? null, $scan['mime'] ?? null, $scan['name'] ?? null, $scan['hash'] ?? null,
            $fields['extraction_method'], $fields['extraction_note'], $fields['source_identity'], $actor, $type,
            $fields['document_check'], $fields['interpretation'], $status,
        ]);
        $id = (int)$db->lastInsertId();
        replace_result_rows($db, $id, $extraction['results']);
        record_event($db, $actor, 'report', $id, 'created');
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/**
 * Merge a retried OCR extraction into an existing Pending draft without overwriting
 * manually entered header fields, guarded by optimistic locking on edit_version.
 */
function save_retried_extraction(PDO $db, int $id, int $revision, array $extraction, int $actor, ?string $detectedType = null): void
{
    $fields = extraction_fields($extraction);
    $db->beginTransaction();
    try {
        $change = execute($db, "UPDATE reports SET report_no = COALESCE(NULLIF(report_no, ''), ?),
            report_date = COALESCE(report_date, ?), laboratory = COALESCE(NULLIF(laboratory, ''), ?),
            extraction_method = ?, extraction_note = ?, source_identity = COALESCE(NULLIF(?, ''), source_identity),
            document_check = ?, interpretation = COALESCE(NULLIF(interpretation, ''), ?),
            document_type = COALESCE(?, document_type), edit_version = edit_version + 1
            WHERE id = ? AND edit_version = ? AND review_status = 'needs_review'", [
            $fields['report_no'], $fields['report_date'], $fields['laboratory'],
            $fields['extraction_method'], $fields['extraction_note'], $fields['source_identity'],
            $fields['document_check'], $fields['interpretation'], $detectedType, $id, $revision,
        ]);
        if ($change->rowCount() !== 1) {
            throw new LogicException('Another reviewer changed this report. Open the latest draft before retrying.');
        }
        replace_result_rows($db, $id, $extraction['results']);
        record_event($db, $actor, 'report', $id, 'ocr_retried');
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/**
 * Persist clinic edits to a pending report and optionally approve it ('reviewed').
 * Uses optimistic locking on edit_version so two reviewers cannot silently overwrite each other.
 */
function save_report(PDO $db, int $id, int $revision, array $details, array $tests, int $actor, bool $approve): void
{
    $db->beginTransaction();
    try {
        $status = $approve ? 'reviewed' : 'needs_review';
        $existing = row($db, 'SELECT document_type, document_check FROM reports WHERE id = ?', [$id]);
        $check = $details['document_type'] !== 'laboratory' ? 'attachment_review'
            : ($existing['document_type'] === 'laboratory' ? $existing['document_check'] : 'manual_review');
        $hasInterpInput = array_key_exists('interpretation', $details);
        $interpText = $hasInterpInput ? trim((string)$details['interpretation']) : null;
        $interpSql = $hasInterpInput
            ? ', interpretation = ?, interpretation_by = CASE WHEN ? <> \'\' THEN ? ELSE NULL END, interpretation_at = CASE WHEN ? <> \'\' THEN CURRENT_TIMESTAMP ELSE NULL END'
            : '';
        $params = [
            $details['ape_year'], $details['report_no'] ?: null, $details['report_date'] ?: null, $details['laboratory'], $approve ? '' : $details['review_message'],
            $details['document_type'], $check, $status, $approve ? $actor : null, $approve ? date('Y-m-d H:i:s') : null,
        ];
        if ($hasInterpInput) {
            $params[] = $interpText !== '' ? $interpText : null;
            $params[] = $interpText;
            $params[] = $actor;
            $params[] = $interpText;
        }
        $params[] = $id;
        $params[] = 'needs_review';
        $params[] = $revision;
        $change = execute($db, 'UPDATE reports SET ape_year = ?, report_no = ?, report_date = ?, laboratory = ?, review_message = ?,
            document_type = ?, document_check = ?, review_status = ?, reviewed_by = ?, reviewed_at = ?' . $interpSql . ', edit_version = edit_version + 1
            WHERE id = ? AND review_status = ? AND edit_version = ?', $params);
        if ($change->rowCount() !== 1) {
            throw new LogicException('Another reviewer changed this report. Reopen it to see the latest version.');
        }
        if ($approve) {
            foreach ($tests as &$tRow) {
                $tRow['review_reasons'] = [];
            }
            unset($tRow);
        }
        replace_result_rows($db, $id, $tests);
        record_event($db, $actor, 'report', $id, $approve ? 'approved' : 'draft_saved');
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** Record receipt of the physical paper original independently of digital review_status. */
function receive_original(PDO $db, int $id, int $actor): void
{
    $db->beginTransaction();
    try {
        $changed = execute($db, 'UPDATE reports SET paper_received_at = CURRENT_TIMESTAMP, received_by = ?
            WHERE id = ? AND review_status <> \'employee_draft\' AND paper_received_at IS NULL', [$actor, $id]);
        if ($changed->rowCount()) {
            record_event($db, $actor, 'report', $id, 'paper_received');
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

/** Save or update a formal clinic interpretation on a Laboratory, ECG, or X-Ray report. */
function save_report_interpretation(PDO $db, int $reportId, string $interpretation, int $actor): void
{
    $clean = trim($interpretation);
    $db->beginTransaction();
    try {
        $changed = execute($db, 'UPDATE reports
            SET interpretation = ?, interpretation_by = ?, interpretation_at = ?, edit_version = edit_version + 1
            WHERE id = ? AND review_status IN (\'needs_review\', \'reviewed\')', [
            $clean !== '' ? $clean : null,
            $clean !== '' ? $actor : null,
            $clean !== '' ? date('Y-m-d H:i:s') : null,
            $reportId,
        ]);
        if (!$changed->rowCount()) {
            throw new DomainException('This report is unavailable for interpretation.');
        }
        record_event($db, $actor, 'report', $reportId, 'interpretation_saved');
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

// --- 4. Longitudinal Diagnostics Queries & Lab Trends ---

/**
 * Query longitudinal approved laboratory measurement rows filtered by employee (optional for clinic),
 * panel category (Chemistry, Hematology, Urinalysis, Endocrinology/Tumor Markers), test keyword,
 * and result date range.
 */
function diagnostic_lab_rows(PDO $db, ?int $employeeId, string $testSearch = '', string $from = '', string $to = ''): array
{
    $where = ["r.document_type = 'laboratory'", "r.review_status = 'reviewed'"];
    $params = [];
    if ($employeeId !== null && $employeeId > 0) {
        $where[] = 'r.employee_id = ?';
        $params[] = $employeeId;
    }
    if (valid_date($from)) {
        $where[] = 'r.report_date >= ?';
        $params[] = $from;
    }
    if (valid_date($to)) {
        $where[] = 'r.report_date <= ?';
        $params[] = $to;
    }
    if ($testSearch !== '') {
        $where[] = '(t.test_name LIKE ? OR t.remark LIKE ? OR r.laboratory LIKE ? OR r.report_no LIKE ? OR e.full_name LIKE ?)';
        $like = '%' . $testSearch . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql = 'SELECT r.id AS report_id, r.employee_id, r.report_no, r.report_date, r.laboratory, r.storage_key, r.source_mime,
        r.review_status, r.document_type, r.interpretation, e.full_name, e.employee_no, e.office, e.sex,
        t.row_order, t.test_name, t.result_value, t.unit, t.panel, t.reference_range, t.remark
        FROM reports r
        JOIN report_results t ON t.report_id = r.id
        JOIN employees e ON e.id = r.employee_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY (r.report_date IS NULL) ASC, r.report_date DESC, r.id DESC, t.row_order ASC
        LIMIT 800';
    $list = rows($db, $sql, $params);
    foreach ($list as &$item) {
        $item['resolved_panel'] = lab_panel($item);
    }
    unset($item);
    return $list;
}

/**
 * Query reports scoped to a clinical document type ('laboratory', 'ecg', 'xray') with optional
 * employee filter, keyword search, status filter, and result date range.
 */
function diagnostic_reports_by_type(PDO $db, string $docType, ?int $employeeId, string $search = '', string $status = 'all', string $from = '', string $to = ''): array
{
    $where = ['r.document_type = ?', "r.review_status <> 'employee_draft'"];
    $params = [$docType];
    if ($employeeId !== null && $employeeId > 0) {
        $where[] = 'r.employee_id = ?';
        $params[] = $employeeId;
    }
    if (in_array($status, ['needs_review', 'reviewed', 'returned'], true)) {
        $where[] = 'r.review_status = ?';
        $params[] = $status;
    }
    if (valid_date($from)) {
        $where[] = 'COALESCE(r.report_date, DATE(r.created_at)) >= ?';
        $params[] = $from;
    }
    if (valid_date($to)) {
        $where[] = 'COALESCE(r.report_date, DATE(r.created_at)) <= ?';
        $params[] = $to;
    }
    if ($search !== '') {
        $where[] = '(r.report_no LIKE ? OR r.laboratory LIKE ? OR r.source_name LIKE ? OR COALESCE(r.interpretation, \'\') LIKE ? OR e.full_name LIKE ? OR e.office LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    return rows($db, 'SELECT r.*, e.full_name, e.employee_no, e.office,
        COALESCE(u.display_name, r.legacy_reviewer) AS reviewer,
        ib.display_name AS interpreter_name, ib.role AS interpreter_role,
        (SELECT COUNT(*) FROM report_results t WHERE t.report_id = r.id) AS test_count
        FROM reports r
        JOIN employees e ON e.id = r.employee_id
        LEFT JOIN accounts u ON u.id = r.reviewed_by
        LEFT JOIN accounts ib ON ib.id = r.interpretation_by
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY (r.review_status = \'needs_review\') DESC, COALESCE(r.report_date, DATE(r.created_at)) DESC, r.id DESC
        LIMIT 250', $params);
}

/**
 * Query treatment records (clinical visits) scoped by employee (required for personnel; optional for clinic)
 * with search and date-range filtering.
 */
function diagnostic_treatments(PDO $db, ?int $employeeId, string $search = '', string $from = '', string $to = ''): array
{
    $where = [];
    $params = [];
    if ($employeeId !== null && $employeeId > 0) {
        $where[] = 'v.employee_id = ?';
        $params[] = $employeeId;
    }
    if (valid_date($from)) {
        $where[] = 'v.visit_date >= ?';
        $params[] = $from;
    }
    if (valid_date($to)) {
        $where[] = 'v.visit_date <= ?';
        $params[] = $to;
    }
    if ($search !== '') {
        $where[] = '(v.reason LIKE ? OR v.treatment LIKE ? OR v.prescription LIKE ? OR v.assessment LIKE ? OR v.share_guidance LIKE ? OR v.disposition LIKE ? OR e.full_name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }
    $sql = 'SELECT v.*, e.full_name, e.employee_no, e.office AS employee_office
        FROM visits v
        JOIN employees e ON e.id = v.employee_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY v.visit_date DESC, v.id DESC LIMIT 200';
    return rows($db, $sql, $params);
}

/** Normalize common test name aliases into a canonical key for cross-date trend grouping. */
function lab_test_key(string $label): string
{
    $label = strtolower(trim(preg_replace('/\s+/', ' ', $label) ?? ''));
    $label = preg_replace('/\s*\((?:fbs|fbg|rbs|tc|tg|hgb|hct|bua|bun|alt|ast|crea|plt|wbc|rbc)\)$/', '', $label) ?? $label;
    return match ($label) {
        'fbs', 'fbg', 'fasting glucose', 'fasting blood sugar', 'glucose (fasting)', 'glucose, fasting' => 'fasting blood glucose',
        'rbs', 'random blood sugar', 'random glucose' => 'random blood glucose',
        'hba1c', 'hb a1c', 'glycosylated hemoglobin', 'glycated hemoglobin' => 'hba1c',
        'tc', 'cholesterol', 'cholesterol, total' => 'total cholesterol',
        'tg', 'triglyceride' => 'triglycerides',
        'hdl', 'hdl-c', 'hdl cholesterol', 'cholesterol, hdl' => 'hdl cholesterol',
        'ldl', 'ldl-c', 'ldl cholesterol', 'cholesterol, ldl' => 'ldl cholesterol',
        'vldl', 'vldl-c', 'vldl cholesterol' => 'vldl cholesterol',
        'crea', 'creatinine', 'serum creatinine' => 'creatinine',
        'bua', 'uric acid', 'blood uric acid', 'serum uric acid' => 'uric acid',
        'bun', 'urea nitrogen', 'blood urea nitrogen' => 'blood urea nitrogen',
        'sgpt', 'alt', 'sgpt/alt', 'alt/sgpt', 'sgpt (alt)', 'alt (sgpt)' => 'sgpt (alt)',
        'sgot', 'ast', 'sgot/ast', 'ast/sgot', 'sgot (ast)', 'ast (sgot)' => 'sgot (ast)',
        'hgb', 'hb', 'hemoglobin' => 'hemoglobin',
        'hct', 'hematocrit' => 'hematocrit',
        'wbc', 'wbc count', 'white blood cell', 'white blood cells' => 'wbc count',
        'rbc', 'rbc count', 'red blood cell', 'red blood cells' => 'rbc count',
        'plt', 'platelet', 'platelets', 'platelet count' => 'platelet count',
        'tsh', 'thyroid stimulating hormone' => 'tsh',
        default => $label,
    };
}

/** Format a numeric trend value or delta cleanly without floating-point noise. */
function format_trend_number(float $value, ?string $rawSample = null): string
{
    if (abs($value) < 0.00001) {
        return '0';
    }
    $decimals = 0;
    if ($rawSample !== null && preg_match('/\.(\d+)/', $rawSample, $m)) {
        $decimals = min(2, strlen(rtrim($m[1], '0')));
    }
    $rounded = round($value, max($decimals, 2));
    $formatted = number_format($rounded, 2, '.', '');
    $trimmed = rtrim(rtrim($formatted, '0'), '.');
    return $trimmed === '-0' ? '0' : $trimmed;
}

/** Return a float when a laboratory value is strictly numeric, or null for qualitative/censored text. */
function numeric_result(string $value): ?float
{
    return preg_match('/\A[+-]?[0-9]+(?:\.[0-9]+)?\z/', $value) ? (float)$value : null;
}

/**
 * Compute comparable latest-vs-prior deltas for an employee's approved numeric lab readings.
 * Only compares measurements that share the same normalized test key and exact unit string.
 */
function lab_trends(PDO $db, int $employee): array
{
    $results = rows($db, "SELECT r.id, r.report_date, t.test_name, t.result_value, t.unit
        FROM reports r JOIN report_results t ON t.report_id = r.id
        WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory' AND r.report_date IS NOT NULL
        ORDER BY r.report_date DESC, r.id DESC, t.row_order LIMIT 500", [$employee]);
    $latest = [];
    $trends = [];
    $series = [];
    foreach ($results as $result) {
        $number = numeric_result($result['result_value']);
        if ($number === null || $result['unit'] === '') {
            continue;
        }
        $key = lab_test_key($result['test_name']) . '|' . strtolower(str_replace(' ', '', $result['unit']));
        // Keep up to 6 distinct dated points per test/unit for longitudinal trend sparklines.
        if (!isset($series[$key][$result['report_date']]) && count($series[$key] ?? []) < 6) {
            $series[$key][$result['report_date']] = ['date' => $result['report_date'], 'val' => $number];
        }
        if (!isset($latest[$key])) {
            $latest[$key] = $result;
        } elseif (!isset($trends[$key]) && $result['report_date'] < $latest[$key]['report_date']) {
            $trends[$key] = [
                'name' => $latest[$key]['test_name'], 'unit' => $latest[$key]['unit'],
                'test_key' => lab_test_key($latest[$key]['test_name']),
                'current' => $latest[$key], 'prior' => $result,
                'delta' => numeric_result($latest[$key]['result_value']) - $number,
            ];
        }
    }
    foreach ($trends as $key => &$trend) {
        $points = array_values($series[$key] ?? []);
        $trend['series'] = array_reverse($points); // Oldest -> newest for left-to-right chart rendering.
    }
    unset($trend);
    return array_values(array_slice($trends, 0, 8));
}

/**
 * Build clinically safe longitudinal biomarker trend series & baselines for one employee.
 *
 * Strict clinical invariants:
 * - Only approved laboratory reports (review_status = 'reviewed', document_type = 'laboratory') are evaluated.
 * - Never converts or mixes incompatible units; series are strictly keyed by (canonical test key, canonical unit key).
 * - Never fabricates normal ranges; shaded reference bands are populated solely from valid printed ranges matching the unit.
 * - Qualitative or censored values are excluded from numeric trend polylines so curves stay mathematically truthful.
 */
function employee_biomarker_trends(PDO $db, array $employee, string $panelFilter = '', string $search = '', string $from = '', string $to = ''): array
{
    $empId = (int)($employee['id'] ?? 0);
    $empSex = (string)($employee['sex'] ?? '');
    $empty = [
        'series' => [],
        'baselines' => [],
        'summary' => [
            'tracked' => 0,
            'multi_date' => 0,
            'flagged' => 0,
            'within_range' => 0,
            'first_date' => '',
            'latest_date' => '',
            'panel_counts' => array_fill_keys(LAB_PANELS, 0),
        ],
    ];
    if ($empId < 1) {
        return $empty;
    }

    $where = [
        'r.employee_id = ?',
        "r.review_status = 'reviewed'",
        "r.document_type = 'laboratory'",
        'r.report_date IS NOT NULL',
    ];
    $params = [$empId];
    if (valid_date($from)) {
        $where[] = 'r.report_date >= ?';
        $params[] = $from;
    }
    if (valid_date($to)) {
        $where[] = 'r.report_date <= ?';
        $params[] = $to;
    }

    $rawRows = rows($db, "SELECT r.id AS report_id, r.employee_id, r.report_no, r.report_date, r.laboratory,
            r.storage_key, r.source_mime, t.row_order, t.test_name, t.result_value, t.unit, t.panel,
            t.reference_range, t.remark
        FROM reports r
        JOIN report_results t ON t.report_id = r.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY r.report_date DESC, r.id DESC, t.row_order ASC
        LIMIT 800", $params);

    if (!$rawRows) {
        return $empty;
    }

    $policies = clinical_policies();
    $buckets = [];
    $siUnits = ['mmol/l', 'umol/l'];

    foreach ($rawRows as $r) {
        $valRaw = trim((string)($r['result_value'] ?? ''));
        $parsed = parse_measured_value($valRaw);
        if ($parsed['kind'] !== 'exact') {
            continue;
        }
        $testName = trim((string)($r['test_name'] ?? ''));
        if ($testName === '') {
            continue;
        }
        $unitRaw = trim((string)($r['unit'] ?? ''));
        $cleanBase = strtolower(trim((string)preg_replace('/\s*\([^)]*\)$/', '', $testName)));
        $isUnitless = in_array($cleanBase, UNITLESS_EVAL_TESTS, true);
        if ($unitRaw === '' && !$isUnitless) {
            continue;
        }

        $panel = lab_panel($r);
        $testKey = lab_test_key($testName);
        if ($panelFilter !== '' && $panel !== $panelFilter) {
            continue;
        }
        if ($search !== '') {
            $q = strtolower(trim($search));
            $haystack = strtolower($testName . ' ' . $testKey . ' ' . $panel . ' ' . ($r['laboratory'] ?? '') . ' ' . ($r['remark'] ?? ''));
            if (!str_contains($haystack, $q)) {
                continue;
            }
        }

        $unitKey = $unitRaw !== '' ? canonical_unit_key($unitRaw) : 'unitless';
        $bucketKey = $testKey . '|' . $unitKey;
        $date = substr((string)$r['report_date'], 0, 10);

        if (!isset($buckets[$bucketKey])) {
            $buckets[$bucketKey] = [
                'test_key' => $testKey,
                'name' => lab_human_test_name($testName),
                'panel' => $panel,
                'unit' => $unitRaw,
                'unit_key' => $unitKey,
                'is_si' => in_array($unitKey, $siUnits, true),
                'by_date' => [],
                'alt_unit_note' => '',
            ];
        }

        // Deduplicate same-date entries by keeping the latest approved report_id for each calendar date.
        if (!isset($buckets[$bucketKey]['by_date'][$date]) && count($buckets[$bucketKey]['by_date']) < 12) {
            $reportStub = [
                'id' => (int)$r['report_id'],
                'employee_id' => $empId,
                'report_date' => $date,
                'review_status' => 'reviewed',
                'document_type' => 'laboratory',
            ];
            $eval = evaluate_lab_result_row($r, $reportStub, $employee, $policies);
            $buckets[$bucketKey]['by_date'][$date] = [
                'date' => $date,
                'val' => (float)$parsed['value'],
                'val_raw' => $valRaw,
                'val_display' => format_trend_number((float)$parsed['value'], $valRaw),
                'report_id' => (int)$r['report_id'],
                'row_order' => (int)$r['row_order'],
                'report_no' => (string)($r['report_no'] ?: ('Report #' . $r['report_id'])),
                'laboratory' => trim((string)($r['laboratory'] ?? '')),
                'reference_range' => trim((string)($r['reference_range'] ?? '')),
                'remark' => trim((string)($r['remark'] ?? '')),
                'storage_key' => (string)($r['storage_key'] ?? ''),
                'source_mime' => (string)($r['source_mime'] ?? 'image/jpeg'),
                'eval' => $eval,
            ];
        }
    }

    // When a Philippine lab prints both conventional (mg/dL) and SI (mmol/L) rows for the exact same dates,
    // keep conventional as the primary plotted series and tuck the SI counterpart into alt_unit_note to avoid duplicate cards.
    $byTestKey = [];
    foreach ($buckets as $bKey => $b) {
        $byTestKey[$b['test_key']][] = $bKey;
    }
    foreach ($byTestKey as $keys) {
        if (count($keys) < 2) {
            continue;
        }
        $convKeys = array_values(array_filter($keys, static fn(string $k): bool => !$buckets[$k]['is_si']));
        $siKeys = array_values(array_filter($keys, static fn(string $k): bool => $buckets[$k]['is_si']));
        if (!$convKeys || !$siKeys) {
            continue;
        }
        $primaryKey = $convKeys[0];
        $primaryDates = array_keys($buckets[$primaryKey]['by_date']);
        foreach ($siKeys as $sKey) {
            $siDates = array_keys($buckets[$sKey]['by_date']);
            // Only fold SI series when all of its dates are already represented in the conventional series.
            if (!array_diff($siDates, $primaryDates)) {
                $siLatest = reset($buckets[$sKey]['by_date']);
                if ($siLatest) {
                    $buckets[$primaryKey]['alt_unit_note'] = trim($siLatest['val_display'] . ' ' . $buckets[$sKey]['unit']);
                }
                unset($buckets[$sKey]);
            }
        }
    }

    $series = [];
    $baselines = [];
    $summary = $empty['summary'];

    foreach ($buckets as $bKey => $b) {
        $points = array_reverse(array_values($b['by_date'])); // Oldest -> newest.
        $count = count($points);
        if ($count === 0) {
            continue;
        }
        $latest = $points[$count - 1];
        $prior = $count >= 2 ? $points[$count - 2] : null;
        $first = $points[0];

        $vals = array_column($points, 'val');
        $minVal = min($vals);
        $maxVal = max($vals);

        // Parse printed reference range from the latest point (or most recent point that carried one in the same unit).
        $refBand = null;
        for ($i = $count - 1; $i >= 0; $i--) {
            $rawRef = $points[$i]['reference_range'];
            if ($rawRef === '') {
                continue;
            }
            $parsedRef = parse_printed_reference_range($rawRef, $empSex);
            if (!$parsedRef['ok']) {
                continue;
            }
            if ($parsedRef['unit'] !== '' && $b['unit'] !== '' && canonical_unit_key($parsedRef['unit']) !== $b['unit_key']) {
                continue;
            }
            $refBand = $parsedRef;
            break;
        }

        $delta = null;
        $deltaDisplay = '';
        $pctChange = null;
        $direction = 'flat';
        $spanDelta = null;
        $spanDeltaDisplay = '';
        if ($prior !== null) {
            $delta = $latest['val'] - $prior['val'];
            $direction = abs($delta) < 1e-6 ? 'flat' : ($delta > 0 ? 'up' : 'down');
            $sign = $delta > 1e-6 ? '+' : ($delta < -1e-6 ? '-' : '');
            $deltaDisplay = $direction === 'flat'
                ? 'No change'
                : ($sign . format_trend_number(abs($delta), $latest['val_raw']) . ($b['unit'] !== '' ? ' ' . $b['unit'] : ''));
            if (abs($prior['val']) > 1e-9) {
                $pctChange = round(($delta / abs($prior['val'])) * 100, 1);
            }
            $spanDelta = $latest['val'] - $first['val'];
            $spanSign = $spanDelta > 1e-6 ? '+' : ($spanDelta < -1e-6 ? '-' : '');
            $spanDeltaDisplay = abs($spanDelta) < 1e-6
                ? 'Unchanged overall'
                : ($spanSign . format_trend_number(abs($spanDelta), $latest['val_raw']) . ($b['unit'] !== '' ? ' ' . $b['unit'] : ''));
        }

        $latestEval = $latest['eval'];
        $comp = (string)($latestEval['comparison'] ?? 'needs_clinician_review');
        $isFlagged = in_array($comp, ['above_range', 'below_range'], true)
            || !empty($latestEval['printed_flag']);

        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($b['test_key'] . '--' . $b['unit_key'])), '-');
        $item = [
            'series_id' => $slug !== '' ? $slug : ('series-' . count($series) . '-' . count($baselines)),
            'test_key' => $b['test_key'],
            'name' => $b['name'],
            'panel' => $b['panel'],
            'unit' => $b['unit'],
            'unit_key' => $b['unit_key'],
            'alt_unit_note' => $b['alt_unit_note'],
            'points' => $points,
            'count' => $count,
            'latest' => $latest,
            'prior' => $prior,
            'first' => $first,
            'delta' => $delta,
            'delta_display' => $deltaDisplay,
            'pct_change' => $pctChange,
            'direction' => $direction,
            'span_delta' => $spanDelta,
            'span_delta_display' => $spanDeltaDisplay,
            'min_val' => $minVal,
            'max_val' => $maxVal,
            'ref_band' => $refBand,
            'eval' => $latestEval,
            'comparison' => $comp,
            'is_flagged' => $isFlagged,
            'finding_key' => (string)($latestEval['finding_key'] ?? ('lab_result:' . $latest['report_id'] . ':' . $latest['row_order'])),
            'source_kind' => 'lab_result',
            'source_record_id' => $latest['report_id'],
            'source_item_key' => (string)$latest['row_order'],
        ];

        $summary['tracked']++;
        $summary['panel_counts'][$b['panel']] = ($summary['panel_counts'][$b['panel']] ?? 0) + 1;
        if ($isFlagged) {
            $summary['flagged']++;
        } elseif ($comp === 'within_range') {
            $summary['within_range']++;
        }
        if ($summary['first_date'] === '' || $first['date'] < $summary['first_date']) {
            $summary['first_date'] = $first['date'];
        }
        if ($summary['latest_date'] === '' || $latest['date'] > $summary['latest_date']) {
            $summary['latest_date'] = $latest['date'];
        }

        if ($count >= 2) {
            $summary['multi_date']++;
            $series[] = $item;
        } else {
            $baselines[] = $item;
        }
    }

    $sorter = static function (array $a, array $b): int {
        return ($b['is_flagged'] <=> $a['is_flagged'])
            ?: ($b['count'] <=> $a['count'])
            ?: strcmp($b['latest']['date'], $a['latest']['date'])
            ?: strcasecmp($a['name'], $b['name']);
    };
    usort($series, $sorter);
    usort($baselines, $sorter);

    return [
        'series' => $series,
        'baselines' => $baselines,
        'summary' => $summary,
    ];
}
