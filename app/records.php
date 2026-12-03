<?php
declare(strict_types=1);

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

function lab_panel(array $test): string
{
    if (!empty($test['panel'])) {
        return $test['panel'];
    }
    $name = strtolower(trim(preg_replace('/\s*\([^)]*\)$/', '', $test['test_name'])));
    return match (true) {
        (bool)preg_match('/^(urine\b|specific gravity$|pus cells$)/', $name)
            || (bool)preg_match('/\/[hl]pf$/i', $test['unit']) => 'Urinalysis',
        (bool)preg_match('/^(hemoglobin|hematocrit|wbc|rbc|platelet|hgb|hct|mcv|mch|rdw|mpv|plt|neutrophil|lymphocyte|monocyte|eosinophil|basophil|esr)/', $name) => 'Hematology',
        (bool)preg_match('/^(tsh|ft[34]|psa|afp|cea|ca 125|ca 19-9)$/', $name) => 'Endocrinology/Tumor Markers',
        (bool)preg_match('/glucose|blood sugar|cholesterol|triglycerides|creatinine|uric acid|bilirubin|^(fbs|fbg|rbs|tc|tg|bun|sgpt|sgot|alt|ast|hdl|ldl|sodium|potassium|chloride|hba1c)$/', $name) => 'Chemistry',
        default => 'Unclassified',
    };
}

function chart_readings(PDO $db, int $employee, string $search, string $from, string $to): array
{
    $groups = [];
    $results = rows($db, "SELECT r.id, r.report_no, r.report_date, r.storage_key, t.*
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

function execute(PDO $db, string $sql, array $params = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function rows(PDO $db, string $sql, array $params = []): array
{
    return execute($db, $sql, $params)->fetchAll();
}

function row(PDO $db, string $sql, array $params = []): ?array
{
    return execute($db, $sql, $params)->fetch() ?: null;
}

function record_event(PDO $db, int $actor, string $kind, int $id, string $event): void
{
    execute($db, 'INSERT INTO record_events (account_id, record_kind, record_id, event_name) VALUES (?, ?, ?, ?)',
        [$actor, $kind, $id, $event]);
}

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

function report_by_id(PDO $db, int $id): ?array
{
    $record = row($db, 'SELECT r.*, e.full_name, e.employee_no, e.office,
        COALESCE(u.display_name, r.legacy_reviewer) AS reviewer, p.display_name AS receiver
        FROM reports r JOIN employees e ON e.id = r.employee_id
        LEFT JOIN accounts u ON u.id = r.reviewed_by LEFT JOIN accounts p ON p.id = r.received_by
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

function can_retry_ocr(array $report): bool
{
    return $report['review_status'] === 'needs_review' && $report['document_type'] === 'laboratory'
        && $report['document_check'] === 'manual_review' && !empty($report['storage_key']) && !$report['results'];
}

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
            document_type, document_check) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $employeeId, $year, $fields['report_no'], $fields['report_date'], $fields['laboratory'],
            $scan['key'] ?? null, $scan['mime'] ?? null, $scan['name'] ?? null, $scan['hash'] ?? null,
            $fields['extraction_method'], $fields['extraction_note'], $fields['source_identity'], $actor, $type, $fields['document_check'],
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

function save_retried_extraction(PDO $db, int $id, int $revision, array $extraction, int $actor): void
{
    $fields = extraction_fields($extraction);
    $db->beginTransaction();
    try {
        $change = execute($db, "UPDATE reports SET report_no = COALESCE(NULLIF(report_no, ''), ?),
            report_date = COALESCE(report_date, ?), laboratory = COALESCE(NULLIF(laboratory, ''), ?),
            extraction_method = ?, extraction_note = ?, source_identity = COALESCE(NULLIF(?, ''), source_identity),
            document_check = ?, edit_version = edit_version + 1
            WHERE id = ? AND edit_version = ? AND review_status = 'needs_review'", [
            ...array_values($fields), $id, $revision,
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
        $change = execute($db, 'UPDATE reports SET ape_year = ?, report_no = ?, report_date = ?, laboratory = ?, review_message = ?,
            document_type = ?, document_check = ?, review_status = ?, reviewed_by = ?, reviewed_at = ?, edit_version = edit_version + 1
            WHERE id = ? AND review_status = ? AND edit_version = ?', [
            $details['ape_year'], $details['report_no'] ?: null, $details['report_date'] ?: null, $details['laboratory'], $approve ? '' : $details['review_message'],
            $details['document_type'], $check, $status, $approve ? $actor : null, $approve ? date('Y-m-d H:i:s') : null, $id, 'needs_review', $revision,
        ]);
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

function numeric_result(string $value): ?float
{
    return preg_match('/\A[+-]?[0-9]+(?:\.[0-9]+)?\z/', $value) ? (float)$value : null;
}

function lab_trends(PDO $db, int $employee): array
{
    $results = rows($db, "SELECT r.id, r.report_date, t.test_name, t.result_value, t.unit
        FROM reports r JOIN report_results t ON t.report_id = r.id
        WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.report_date IS NOT NULL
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
