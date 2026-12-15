<?php
declare(strict_types=1);

/**
 * Clinic Follow-Up & Preventive Recall Queue Engine.
 *
 * Aggregates actionable, clinic-only follow-up tasks from four traceable clinical sources:
 * 1. Scheduled Clinic Visit follow-ups (visits.followup_date) not yet superseded by a newer visit.
 * 2. Scheduled Consultation follow-ups (consultations.followup_date) not yet superseded by a newer visit.
 * 3. Preventive BP recall: latest confirmed BP >= 140/90 mmHg within 90 days without a newer normal reading.
 * 4. Preventive Flagged Lab recall: latest approved lab row outside clinician-confirmed printed reference
 *    range within 90 days without a subsequent clinic visit or open consultation.
 *
 * Strictly clinic-only (Doctor & Nurse shared workspace). Never evaluates pending OCR drafts.
 */

const RECALL_LOOKBACK_DAYS = 90;
const FOLLOWUP_SOON_DAYS = 7;

/**
 * Build the clinic follow-up & preventive recall queue with counts and optional filters.
 *
 * @param array{bucket?:string,division?:string,q?:string} $filters
 * @return array{items:array<int,array<string,mixed>>,counts:array<string,int>,today:string}
 */
function clinic_followup_queue(PDO $db, array $filters = [], ?string $todayOverride = null): array
{
    $todayStr = ($todayOverride !== null && valid_date($todayOverride)) ? $todayOverride : date('Y-m-d');
    $todayDt = new DateTimeImmutable($todayStr);
    $soonCutoff = $todayDt->modify('+' . FOLLOWUP_SOON_DAYS . ' days')->format('Y-m-d');
    $lookbackCutoff = $todayDt->modify('-' . RECALL_LOOKBACK_DAYS . ' days')->format('Y-m-d');

    // Load active employees indexed by id for O(1) joins and division grouping.
    $empRows = rows(
        $db,
        'SELECT id, employee_no, full_name, office, sex, contact_no
         FROM employees WHERE active = 1 ORDER BY full_name ASC'
    );
    $empById = [];
    foreach ($empRows as $emp) {
        $empById[(int)$emp['id']] = $emp;
    }

    // Latest clinic visit date & ID per employee (used to detect completed/superseded follow-ups).
    $latestVisitByEmp = [];
    foreach (rows($db, 'SELECT employee_id, MAX(visit_date) AS max_date, MAX(id) AS max_id FROM visits GROUP BY employee_id') as $vr) {
        $latestVisitByEmp[(int)$vr['employee_id']] = [
            'date' => (string)$vr['max_date'],
            'id' => (int)$vr['max_id'],
        ];
    }

    $items = [];
    $scheduledEmpIds = []; // Track employees who already have an active scheduled follow-up date.

    // --- 1. Scheduled Clinic Visit Follow-Ups ---
    $visitFollowups = rows(
        $db,
        'SELECT v.id, v.employee_id, v.visit_date, v.reason, v.disposition, v.followup_date,
                v.provider_name, v.provider_role, v.share_guidance
         FROM visits v
         JOIN employees e ON e.id = v.employee_id AND e.active = 1
         WHERE v.followup_date IS NOT NULL
         ORDER BY v.followup_date ASC, v.id DESC
         LIMIT 400'
    );
    // Keep only the latest scheduled visit follow-up per employee.
    $latestVisitFuByEmp = [];
    foreach ($visitFollowups as $vf) {
        $eid = (int)$vf['employee_id'];
        if (!isset($latestVisitFuByEmp[$eid]) || (string)$vf['visit_date'] > (string)$latestVisitFuByEmp[$eid]['visit_date']
            || ((string)$vf['visit_date'] === (string)$latestVisitFuByEmp[$eid]['visit_date'] && (int)$vf['id'] > (int)$latestVisitFuByEmp[$eid]['id'])) {
            $latestVisitFuByEmp[$eid] = $vf;
        }
    }
    foreach ($latestVisitFuByEmp as $eid => $vf) {
        $fuDate = (string)$vf['followup_date'];
        if (!valid_date($fuDate)) {
            continue;
        }
        $origVisitDate = (string)$vf['visit_date'];
        $origVisitId = (int)$vf['id'];
        // Automatically clear when the employee has a later visit on/after followup_date (or a newer visit after the original).
        $newerVisit = row(
            $db,
            'SELECT id FROM visits WHERE employee_id = ? AND ((visit_date >= ? AND id <> ?) OR (visit_date > ? AND id > ?)) LIMIT 1',
            [$eid, $fuDate, $origVisitId, $origVisitDate, $origVisitId]
        );
        if ($newerVisit) {
            continue;
        }

        $emp = $empById[$eid] ?? null;
        if (!$emp) {
            continue;
        }
        $bucketMeta = followup_date_bucket($fuDate, $todayDt, $soonCutoff);
        $scheduledEmpIds[$eid] = true;
        $items[] = [
            'key' => 'visit:' . $origVisitId,
            'source_kind' => 'visit_followup',
            'source_label' => 'Visit follow-up',
            'source_id' => $origVisitId,
            'employee_id' => $eid,
            'employee_no' => (string)$emp['employee_no'],
            'full_name' => (string)$emp['full_name'],
            'office' => (string)$emp['office'],
            'contact_no' => (string)$emp['contact_no'],
            'division' => office_division((string)$emp['office']),
            'due_date' => $fuDate,
            'recorded_date' => $origVisitDate,
            'bucket' => $bucketMeta['bucket'],
            'status_label' => $bucketMeta['label'],
            'tone' => $bucketMeta['tone'],
            'days_delta' => $bucketMeta['days_delta'],
            'summary' => (string)$vf['reason'] . ($vf['disposition'] ? ' · ' . (string)$vf['disposition'] : ''),
            'detail' => trim((string)$vf['share_guidance']) !== ''
                ? mb_strimwidth(trim((string)$vf['share_guidance']), 0, 110, '…')
                : ('Scheduled by ' . (string)$vf['provider_name'] . ' on ' . display_date($origVisitDate)),
            'source_url' => url('visit', ['id' => $origVisitId]),
            'source_cta' => 'Open visit',
            'record_visit_url' => url('visit_new', ['employee' => $eid]),
            'chart_url' => url('chart', ['id' => $eid]),
        ];
    }

    // --- 2. Scheduled Consultation Follow-Ups ---
    $consultFollowups = rows(
        $db,
        'SELECT c.id, c.employee_id, c.reason_code, c.reason_other, c.trigger_metric, c.trigger_value,
                c.trigger_unit, c.priority, c.status, c.followup_date, c.created_at, c.resolved_at
         FROM consultations c
         JOIN employees e ON e.id = c.employee_id AND e.active = 1
         WHERE c.followup_date IS NOT NULL
         ORDER BY c.followup_date ASC, c.id DESC
         LIMIT 400'
    );
    foreach ($consultFollowups as $cf) {
        $eid = (int)$cf['employee_id'];
        $fuDate = (string)$cf['followup_date'];
        if (!valid_date($fuDate) || !isset($empById[$eid])) {
            continue;
        }
        $createdDate = substr((string)$cf['created_at'], 0, 10);
        // Clear consultation follow-up automatically once a clinic visit has occurred on/after the scheduled date.
        $newerVisit = row(
            $db,
            'SELECT id FROM visits WHERE employee_id = ? AND visit_date >= ? LIMIT 1',
            [$eid, max($createdDate, $fuDate)]
        );
        if ($newerVisit) {
            continue;
        }
        // If already resolved AND overdue by more than 60 days without active consultation, skip stale archive.
        if ($cf['status'] === 'resolved' && $fuDate < $todayDt->modify('-60 days')->format('Y-m-d')) {
            continue;
        }

        $emp = $empById[$eid];
        $bucketMeta = followup_date_bucket($fuDate, $todayDt, $soonCutoff);
        $scheduledEmpIds[$eid] = true;
        $reasonTxt = function_exists('consultation_reason_display')
            ? consultation_reason_display($cf)
            : ((string)$cf['trigger_metric'] ?: 'Consultation follow-up');
        $items[] = [
            'key' => 'consult:' . (int)$cf['id'],
            'source_kind' => 'consult_followup',
            'source_label' => 'Consult follow-up',
            'source_id' => (int)$cf['id'],
            'employee_id' => $eid,
            'employee_no' => (string)$emp['employee_no'],
            'full_name' => (string)$emp['full_name'],
            'office' => (string)$emp['office'],
            'contact_no' => (string)$emp['contact_no'],
            'division' => office_division((string)$emp['office']),
            'due_date' => $fuDate,
            'recorded_date' => $createdDate,
            'bucket' => $bucketMeta['bucket'],
            'status_label' => $bucketMeta['label'],
            'tone' => $bucketMeta['tone'],
            'days_delta' => $bucketMeta['days_delta'],
            'summary' => $reasonTxt . ($cf['priority'] === 'urgent' ? ' · Urgent' : ''),
            'detail' => 'Consultation #' . (int)$cf['id'] . ' · ' . (CONSULT_STATUS_LABELS[$cf['status']] ?? (string)$cf['status']),
            'source_url' => url('consult', ['id' => (int)$cf['id']]),
            'source_cta' => 'Open consult',
            'record_visit_url' => url('visit_new', ['employee' => $eid]),
            'chart_url' => url('chart', ['id' => $eid]),
        ];
    }

    // --- 3. Preventive Recall: Elevated Latest Blood Pressure (>= 140/90 mmHg within 90 days) ---
    // Inspect each employee's newest confirmed BP across vital_readings and clinic visits.
    $latestBpByEmp = [];
    try {
        foreach (rows(
            $db,
            'SELECT v.id, v.employee_id, v.measured_date AS bp_date, v.systolic, v.diastolic, v.pulse, v.source_kind
             FROM vital_readings v
             JOIN employees e ON e.id = v.employee_id AND e.active = 1
             ORDER BY v.measured_date DESC, v.measured_time DESC, v.id DESC
             LIMIT 1000'
        ) as $bpRow) {
            $eid = (int)$bpRow['employee_id'];
            if (!isset($latestBpByEmp[$eid])) {
                $latestBpByEmp[$eid] = [
                    'date' => (string)$bpRow['bp_date'],
                    'sys' => (int)$bpRow['systolic'],
                    'dia' => (int)$bpRow['diastolic'],
                    'origin' => 'Daily BP Round',
                    'source_url' => url('chart', ['id' => $eid]),
                ];
            }
        }
    } catch (PDOException) {
    }
    foreach (rows(
        $db,
        'SELECT v.id, v.employee_id, v.visit_date AS bp_date, v.systolic, v.diastolic
         FROM visits v
         JOIN employees e ON e.id = v.employee_id AND e.active = 1
         WHERE v.systolic IS NOT NULL AND v.diastolic IS NOT NULL
         ORDER BY v.visit_date DESC, v.id DESC
         LIMIT 1000'
    ) as $vBp) {
        $eid = (int)$vBp['employee_id'];
        $d = (string)$vBp['bp_date'];
        if (!isset($latestBpByEmp[$eid]) || $d > $latestBpByEmp[$eid]['date']) {
            $latestBpByEmp[$eid] = [
                'date' => $d,
                'sys' => (int)$vBp['systolic'],
                'dia' => (int)$vBp['diastolic'],
                'origin' => 'Clinic Visit #' . (int)$vBp['id'],
                'source_url' => url('visit', ['id' => (int)$vBp['id']]),
            ];
        }
    }
    foreach ($latestBpByEmp as $eid => $bp) {
        if (!isset($empById[$eid]) || isset($scheduledEmpIds[$eid])) {
            continue;
        }
        if ($bp['date'] < $lookbackCutoff) {
            continue;
        }
        if ($bp['sys'] < 140 && $bp['dia'] < 90) {
            continue;
        }
        $emp = $empById[$eid];
        $isSevere = $bp['sys'] >= 160 || $bp['dia'] >= 100;
        $items[] = [
            'key' => 'bp_recall:' . $eid,
            'source_kind' => 'elevated_bp',
            'source_label' => 'Elevated BP recall',
            'source_id' => $eid,
            'employee_id' => $eid,
            'employee_no' => (string)$emp['employee_no'],
            'full_name' => (string)$emp['full_name'],
            'office' => (string)$emp['office'],
            'contact_no' => (string)$emp['contact_no'],
            'division' => office_division((string)$emp['office']),
            'due_date' => $bp['date'],
            'recorded_date' => $bp['date'],
            'bucket' => 'recall',
            'status_label' => $isSevere ? 'BP ≥ 160/100' : 'BP ≥ 140/90',
            'tone' => $isSevere ? 'danger' : 'amber',
            'days_delta' => 0,
            'summary' => 'Latest BP ' . $bp['sys'] . '/' . $bp['dia'] . ' mmHg (' . $bp['origin'] . ')',
            'detail' => 'Recorded ' . display_date($bp['date']) . ' · No scheduled clinic follow-up on file',
            'source_url' => $bp['source_url'],
            'source_cta' => 'Open chart',
            'record_visit_url' => url('visit_new', ['employee' => $eid]),
            'chart_url' => url('chart', ['id' => $eid]),
        ];
    }

    // --- 4. Preventive Recall: Flagged Approved Laboratory Results (Printed Reference Range Only, <= 90 days) ---
    $openConsultEmpIds = [];
    foreach (rows($db, "SELECT DISTINCT employee_id FROM consultations WHERE status <> 'resolved'") as $oc) {
        $openConsultEmpIds[(int)$oc['employee_id']] = true;
    }

    $recentLabRows = rows(
        $db,
        "SELECT r.id, r.employee_id, r.report_no, r.report_date, r.laboratory, r.review_status, r.document_type,
                t.report_id, t.row_order, t.test_name, t.result_value, t.unit, t.panel, t.reference_range, t.remark
         FROM reports r
         JOIN report_results t ON t.report_id = r.id
         JOIN employees e ON e.id = r.employee_id AND e.active = 1
         WHERE r.review_status = 'reviewed'
           AND r.document_type = 'laboratory'
           AND r.report_date IS NOT NULL
           AND r.report_date >= ?
         ORDER BY r.report_date DESC, r.id DESC, t.row_order ASC
         LIMIT 1200",
        [$lookbackCutoff]
    );
    $seenLabMetric = [];
    $flaggedLabByEmp = [];
    foreach ($recentLabRows as $lr) {
        $eid = (int)$lr['employee_id'];
        if (!isset($empById[$eid]) || isset($scheduledEmpIds[$eid]) || isset($openConsultEmpIds[$eid])) {
            continue;
        }
        // Only evaluate the latest approved observation per (employee, normalized test, unit).
        $mSlot = $eid . '|' . lab_test_key((string)$lr['test_name']) . '|' . canonical_unit_key((string)$lr['unit']);
        if (isset($seenLabMetric[$mSlot])) {
            continue;
        }
        $seenLabMetric[$mSlot] = true;

        $ev = evaluate_lab_result_row($lr, $lr, $empById[$eid]);
        if (!$ev || !in_array($ev['comparison'], ['above_range', 'below_range'], true)) {
            continue;
        }
        // Skip if a clinic visit has already taken place on or after the report date.
        $repDate = (string)$lr['report_date'];
        if (isset($latestVisitByEmp[$eid]) && $latestVisitByEmp[$eid]['date'] >= $repDate) {
            continue;
        }
        $flaggedLabByEmp[$eid][] = $ev;
    }
    foreach ($flaggedLabByEmp as $eid => $flags) {
        $emp = $empById[$eid];
        $first = $flags[0];
        $extraCount = count($flags) - 1;
        $valStr = trim((string)$first['value_raw'] . ' ' . (string)$first['unit']);
        $summary = (string)$first['metric_name'] . ' ' . $valStr
            . ($first['applicable_range'] !== '' ? ' (ref ' . (string)$first['applicable_range'] . ')' : '')
            . ($extraCount > 0 ? ' +' . $extraCount . ' more' : '');
        $items[] = [
            'key' => 'lab_recall:' . $eid,
            'source_kind' => 'flagged_lab',
            'source_label' => 'Flagged lab recall',
            'source_id' => (int)$first['source_record_id'],
            'employee_id' => $eid,
            'employee_no' => (string)$emp['employee_no'],
            'full_name' => (string)$emp['full_name'],
            'office' => (string)$emp['office'],
            'contact_no' => (string)$emp['contact_no'],
            'division' => office_division((string)$emp['office']),
            'due_date' => (string)$first['measured_at'],
            'recorded_date' => (string)$first['measured_at'],
            'bucket' => 'recall',
            'status_label' => $first['comparison'] === 'above_range' ? 'Above range' : 'Below range',
            'tone' => 'amber',
            'days_delta' => 0,
            'summary' => $summary,
            'detail' => 'Approved lab ' . display_date((string)$first['measured_at']) . ' · No follow-up visit recorded since',
            'source_url' => url('report', ['id' => (int)$first['source_record_id']]),
            'source_cta' => 'Open report',
            'record_visit_url' => url('visit_new', ['employee' => $eid]),
            'chart_url' => url('chart', ['id' => $eid]),
        ];
    }

    // Sort strictly by clinical priority: overdue (oldest first) -> due_soon (soonest first) -> recall (danger then newest) -> upcoming (soonest first).
    $bucketOrder = ['overdue' => 0, 'due_soon' => 1, 'recall' => 2, 'upcoming' => 3];
    usort($items, static function (array $a, array $b) use ($bucketOrder): int {
        $oa = $bucketOrder[$a['bucket']] ?? 9;
        $ob = $bucketOrder[$b['bucket']] ?? 9;
        if ($oa !== $ob) {
            return $oa <=> $ob;
        }
        if ($a['bucket'] === 'recall') {
            $ta = $a['tone'] === 'danger' ? 0 : 1;
            $tb = $b['tone'] === 'danger' ? 0 : 1;
            if ($ta !== $tb) {
                return $ta <=> $tb;
            }
            return strcmp((string)$b['recorded_date'], (string)$a['recorded_date']);
        }
        return strcmp((string)$a['due_date'], (string)$b['due_date']);
    });

    // Apply optional division & search filters BEFORE counting buckets so filter pills stay scoped cleanly.
    $divFilter = trim((string)($filters['division'] ?? ''));
    $qFilter = strtolower(trim((string)($filters['q'] ?? '')));
    $scoped = array_values(array_filter($items, static function (array $it) use ($divFilter, $qFilter): bool {
        if ($divFilter !== '' && ($it['division']['key'] ?? '') !== $divFilter) {
            return false;
        }
        if ($qFilter !== '') {
            $hay = strtolower($it['full_name'] . ' ' . $it['employee_no'] . ' ' . $it['office'] . ' ' . $it['summary'] . ' ' . $it['detail']);
            if (!str_contains($hay, $qFilter)) {
                return false;
            }
        }
        return true;
    }));

    $counts = ['all' => count($scoped), 'overdue' => 0, 'due_soon' => 0, 'recall' => 0, 'upcoming' => 0];
    foreach ($scoped as $it) {
        $b = $it['bucket'];
        if (isset($counts[$b])) {
            $counts[$b]++;
        }
    }

    $bucketFilter = trim((string)($filters['bucket'] ?? 'all'));
    if (!in_array($bucketFilter, ['all', 'overdue', 'due_soon', 'recall', 'upcoming'], true)) {
        $bucketFilter = 'all';
    }
    $filtered = $bucketFilter === 'all'
        ? $scoped
        : array_values(array_filter($scoped, static fn(array $it): bool => $it['bucket'] === $bucketFilter));

    return [
        'items' => $filtered,
        'counts' => $counts,
        'today' => $todayStr,
    ];
}

/** Classify a scheduled follow-up date relative to today into overdue / due_soon / upcoming with crisp human copy. */
function followup_date_bucket(string $dueDate, DateTimeImmutable $todayDt, string $soonCutoff): array
{
    $dueDt = new DateTimeImmutable($dueDate);
    $diffDays = (int)$todayDt->diff($dueDt)->format('%r%a');
    if ($diffDays < 0) {
        $late = abs($diffDays);
        return [
            'bucket' => 'overdue',
            'label' => $late === 1 ? '1 day overdue' : "{$late} days overdue",
            'tone' => 'danger',
            'days_delta' => $diffDays,
        ];
    }
    if ($diffDays === 0) {
        return [
            'bucket' => 'due_soon',
            'label' => 'Due today',
            'tone' => 'amber',
            'days_delta' => 0,
        ];
    }
    if ($dueDate <= $soonCutoff) {
        return [
            'bucket' => 'due_soon',
            'label' => $diffDays === 1 ? 'Due tomorrow' : "In {$diffDays} days",
            'tone' => 'blue',
            'days_delta' => $diffDays,
        ];
    }
    return [
        'bucket' => 'upcoming',
        'label' => display_date($dueDate),
        'tone' => 'neutral',
        'days_delta' => $diffDays,
    ];
}
