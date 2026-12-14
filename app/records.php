<?php
declare(strict_types=1);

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
 * Pending reports appear ahead of Submitted reports ordered by most recent first.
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
        } else {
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

// --- 3. Report Queries, Draft Creation, OCR Retry & Approval Workflow ---

/**
 * Query laboratory reports with optional search, review status filter, and employee scoping.
 *
 * Access rule: when $employee is set (personnel view), text search only matches
 * clinic-approved ('reviewed') reports so unverified OCR drafts are never exposed via search.
 */
function report_list(PDO $db, string $search = '', string $status = 'all', ?int $employee = null, string $office = ''): array
{
    $where = [];
    $params = [];
    if ($employee !== null) {
        $where[] = 'r.employee_id = ?';
        $params[] = $employee;
    } elseif ($office !== '') {
        $where[] = 'e.office = ?';
        $params[] = $office;
    }
    if (in_array($status, ['needs_review', 'reviewed'], true)) {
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
function report_by_id(PDO $db, int $id): ?array
{
    $record = row($db, 'SELECT r.*, e.full_name, e.employee_no, e.office,
        COALESCE(u.display_name, r.legacy_reviewer) AS reviewer, p.display_name AS receiver,
        ib.display_name AS interpreter_name, ib.role AS interpreter_role
        FROM reports r JOIN employees e ON e.id = r.employee_id
        LEFT JOIN accounts u ON u.id = r.reviewed_by LEFT JOIN accounts p ON p.id = r.received_by
        LEFT JOIN accounts ib ON ib.id = r.interpretation_by
        WHERE r.id = ?', [$id]);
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

/** Insert a new Pending ('needs_review') report, its extracted test rows, and a 'created' audit event. */
function create_report(PDO $db, int $employeeId, ?int $year, int $actor, ?array $scan, array $extraction, string $type): int
{
    $fields = extraction_fields($extraction);
    $db->beginTransaction();
    try {
        execute($db, 'INSERT INTO reports (employee_id, ape_year, report_no, report_date, laboratory,
            storage_key, source_mime, source_name, source_hash, extraction_method, extraction_note, source_identity, submitted_by,
            document_type, document_check, interpretation) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $employeeId, $year, $fields['report_no'], $fields['report_date'], $fields['laboratory'],
            $scan['key'] ?? null, $scan['mime'] ?? null, $scan['name'] ?? null, $scan['hash'] ?? null,
            $fields['extraction_method'], $fields['extraction_note'], $fields['source_identity'], $actor, $type,
            $fields['document_check'], $fields['interpretation'],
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
 * Persist clinic edits to a Pending report and optionally approve it ('reviewed' / Submitted).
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
            WHERE id = ? AND paper_received_at IS NULL', [$actor, $id]);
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
        execute($db, 'UPDATE reports
            SET interpretation = ?, interpretation_by = ?, interpretation_at = ?
            WHERE id = ?', [
            $clean !== '' ? $clean : null,
            $clean !== '' ? $actor : null,
            $clean !== '' ? date('Y-m-d H:i:s') : null,
            $reportId,
        ]);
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
    $where = ['r.document_type = ?'];
    $params = [$docType];
    if ($employeeId !== null && $employeeId > 0) {
        $where[] = 'r.employee_id = ?';
        $params[] = $employeeId;
    }
    if (in_array($status, ['needs_review', 'reviewed'], true)) {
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
    $label = preg_replace('/\s*\((?:fbs|fbg|rbs|tc|tg|hgb|hct)\)$/', '', $label);
    return match ($label) {
        'fbs', 'fbg', 'fasting glucose', 'fasting blood sugar' => 'fasting blood glucose',
        'tc' => 'total cholesterol',
        'tg' => 'triglycerides',
        'hgb' => 'hemoglobin',
        'hct' => 'hematocrit',
        default => $label,
    };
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
