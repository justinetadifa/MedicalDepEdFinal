<?php
declare(strict_types=1);

/**
 * RA 10173 Privacy Audit, Lockout Management & Mail Delivery Ledger Helpers.
 *
 * Enforces strict separation between ICT operational visibility and clinical privacy:
 * - ICT views metadata only (actor, role, action, resource kind/ID, hashed IP, delivery status).
 *   Zero clinical notes, laboratory measurements, diagnoses, or file contents are ever queried.
 * - Employees viewing "Record access log" on ?page=security see only clinic staff accesses
 *   scoped strictly to their own employee_id (subject_employee_id = $ownId).
 */

/** Map raw access_audit_log (action_name, resource_kind) pairs to clear human-readable labels and categories. */
function audit_action_meta(string $actionName, string $resourceKind): array
{
    $key = strtolower(trim($actionName));
    $kind = strtolower(trim($resourceKind));

    $map = [
        'view_chart' => ['label' => 'Viewed employee health chart', 'category' => 'view', 'tone' => 'neutral'],
        'view_history' => ['label' => 'Viewed past medical history', 'category' => 'view', 'tone' => 'neutral'],
        'view_report' => ['label' => 'Opened laboratory/imaging report', 'category' => 'view', 'tone' => 'neutral'],
        'view_review' => ['label' => 'Reviewed pending report draft', 'category' => 'review', 'tone' => 'blue'],
        'view_scan' => ['label' => 'Viewed original clinical scan', 'category' => 'file', 'tone' => 'blue'],
        'download_scan' => ['label' => 'Downloaded original clinical scan', 'category' => 'file', 'tone' => 'amber'],
        'view_source' => ['label' => 'Viewed original clinical scan', 'category' => 'file', 'tone' => 'blue'],
        'download_source' => ['label' => 'Downloaded original clinical scan', 'category' => 'file', 'tone' => 'amber'],
        'view_print_result' => ['label' => 'Opened printable lab report', 'category' => 'print', 'tone' => 'neutral'],
        'view_print_visit' => ['label' => 'Opened printable F023 visit record', 'category' => 'print', 'tone' => 'neutral'],
        'view_print_ape' => ['label' => 'Opened printable APE health profile', 'category' => 'print', 'tone' => 'neutral'],
        'view_consult' => ['label' => 'Opened consultation case', 'category' => 'view', 'tone' => 'neutral'],
        'view_visit' => ['label' => 'Opened official clinic visit record', 'category' => 'view', 'tone' => 'neutral'],
        'view_bp_round' => ['label' => 'Opened Daily BP Round sheet', 'category' => 'review', 'tone' => 'blue'],
        'view_bp_sheet' => ['label' => 'Viewed scanned BP round sheet', 'category' => 'file', 'tone' => 'blue'],
        'download_bp_sheet' => ['label' => 'Downloaded scanned BP round sheet', 'category' => 'file', 'tone' => 'amber'],
        'view_followups' => ['label' => 'Opened clinic follow-up & recall queue', 'category' => 'view', 'tone' => 'neutral'],
        'export_csv' => ['label' => match ($kind) {
            'export_ape' => 'Exported APE roster CSV',
            'export_summary' => 'Exported clinic summary CSV',
            'export_consults' => 'Exported consultations queue CSV',
            'export_followups' => 'Exported follow-up & recall CSV',
            'export_audit' => 'Exported RA 10173 audit log CSV',
            default => 'Exported CSV report',
        }, 'category' => 'export', 'tone' => 'amber'],
    ];

    if (isset($map[$key])) {
        return $map[$key];
    }

    return [
        'label' => ucfirst(str_replace('_', ' ', $key ?: 'Record access')),
        'category' => 'view',
        'tone' => 'neutral',
    ];
}

/** Return active password login lockouts across accounts (per-IP lock or cross-IP cap). */
function ict_active_lockouts(PDO $db): array
{
    $now = time();
    $windowStart = $now - 600;
    try {
        $rows = rows(
            $db,
            'SELECT l.email,
                    COUNT(*) AS ip_count,
                    SUM(l.fail_count) AS total_fails,
                    MAX(l.locked_until) AS max_locked_until,
                    MAX(l.updated_at) AS last_attempt_at,
                    a.id AS account_id,
                    a.display_name,
                    a.role
             FROM login_attempts l
             LEFT JOIN accounts a ON a.email = l.email
             WHERE l.locked_until > ? OR l.first_fail_at >= ?
             GROUP BY l.email, a.id, a.display_name, a.role
             HAVING MAX(l.locked_until) > ? OR SUM(l.fail_count) >= 12
             ORDER BY max_locked_until DESC, total_fails DESC
             LIMIT 100',
            [$now, $windowStart, $now]
        );
    } catch (PDOException) {
        return [];
    }

    $out = [];
    foreach ($rows as $r) {
        $lockedUntil = (int)($r['max_locked_until'] ?? 0);
        $remainingSecs = $lockedUntil > $now ? ($lockedUntil - $now) : 600;
        $out[] = [
            'email' => (string)$r['email'],
            'account_id' => (int)($r['account_id'] ?? 0),
            'display_name' => (string)($r['display_name'] ?? ''),
            'role' => (string)($r['role'] ?? ''),
            'ip_count' => (int)$r['ip_count'],
            'total_fails' => (int)$r['total_fails'],
            'remaining_minutes' => max(1, (int)ceil($remainingSecs / 60)),
            'last_attempt_at' => (string)$r['last_attempt_at'],
        ];
    }
    return $out;
}

/** Clear active login brute-force lockout rows for a specific email and record an ICT audit event. */
function ict_unlock_login_attempts(PDO $db, string $email, int $actorId): int
{
    $clean = strtolower(trim($email));
    if ($clean === '') {
        return 0;
    }
    $targetAcc = row($db, 'SELECT id FROM accounts WHERE email = ?', [$clean]);
    $stmt = execute($db, 'DELETE FROM login_attempts WHERE email = ?', [$clean]);
    $deleted = $stmt->rowCount();
    if (isset($_SESSION['pw_fail'][$clean])) {
        unset($_SESSION['pw_fail'][$clean]);
    }
    if ($deleted > 0 || $targetAcc) {
        record_event($db, $actorId, 'account', (int)($targetAcc['id'] ?? 0), 'login_lockout_cleared');
    }
    return $deleted;
}

/** Return top-level security & compliance KPIs for the ICT Security & Audit Console. */
function ict_audit_summary_kpis(PDO $db): array
{
    $kpis = [
        'active_lockouts' => count(ict_active_lockouts($db)),
        'accesses_24h' => 0,
        'accesses_7d' => 0,
        'exports_7d' => 0,
        'mail_sent_7d' => 0,
        'mail_failed_7d' => 0,
        'mail_demo_7d' => 0,
    ];
    try {
        $acc = row(
            $db,
            "SELECT
                SUM(CASE WHEN created_at >= (NOW() - INTERVAL 1 DAY) THEN 1 ELSE 0 END) AS c24,
                COUNT(*) AS c7,
                SUM(CASE WHEN action_name = 'export_csv' THEN 1 ELSE 0 END) AS exp7
             FROM access_audit_log
             WHERE created_at >= (NOW() - INTERVAL 7 DAY)"
        );
        if ($acc) {
            $kpis['accesses_24h'] = (int)($acc['c24'] ?? 0);
            $kpis['accesses_7d'] = (int)($acc['c7'] ?? 0);
            $kpis['exports_7d'] = (int)($acc['exp7'] ?? 0);
        }
    } catch (PDOException) {
    }
    try {
        $mail = row(
            $db,
            "SELECT
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_cnt,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS fail_cnt,
                SUM(CASE WHEN status = 'skipped_demo' THEN 1 ELSE 0 END) AS demo_cnt
             FROM mail_outbox_log
             WHERE created_at >= (NOW() - INTERVAL 7 DAY)"
        );
        if ($mail) {
            $kpis['mail_sent_7d'] = (int)($mail['sent_cnt'] ?? 0);
            $kpis['mail_failed_7d'] = (int)($mail['fail_cnt'] ?? 0);
            $kpis['mail_demo_7d'] = (int)($mail['demo_cnt'] ?? 0);
        }
    } catch (PDOException) {
    }
    return $kpis;
}

/**
 * Query metadata-only RA 10173 access_audit_log entries for ICT / Data Privacy Officer review.
 * Never selects clinical findings, report results, diagnoses, or consultation message bodies.
 */
function ict_audit_log_entries(PDO $db, array $filters = [], int $limit = 150): array
{
    $where = ['1 = 1'];
    $params = [];

    $role = trim((string)($filters['role'] ?? ''));
    if (in_array($role, ['personnel', 'nurse', 'doctor', 'ict'], true)) {
        $where[] = 'l.actor_role = ?';
        $params[] = $role;
    }

    $category = trim((string)($filters['category'] ?? ''));
    if ($category === 'file') {
        $where[] = "l.action_name IN ('view_scan', 'download_scan', 'view_source', 'download_source', 'view_bp_sheet', 'download_bp_sheet')";
    } elseif ($category === 'export') {
        $where[] = "l.action_name = 'export_csv'";
    } elseif ($category === 'print') {
        $where[] = "l.action_name IN ('view_print_result', 'view_print_visit', 'view_print_ape')";
    } elseif ($category === 'view') {
        $where[] = "l.action_name IN ('view_chart', 'view_history', 'view_report', 'view_review', 'view_consult', 'view_visit', 'view_bp_round', 'view_followups')";
    }

    $from = trim((string)($filters['from'] ?? ''));
    if (valid_date($from)) {
        $where[] = 'l.created_at >= ?';
        $params[] = $from . ' 00:00:00';
    }
    $to = trim((string)($filters['to'] ?? ''));
    if (valid_date($to)) {
        $where[] = 'l.created_at <= ?';
        $params[] = $to . ' 23:59:59';
    }

    $q = trim((string)($filters['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = "(a.display_name LIKE ? OR a.email LIKE ? OR COALESCE(e.employee_no, '') LIKE ? OR l.action_name LIKE ? OR l.resource_kind LIKE ?)";
        array_push($params, $like, $like, $like, $like, $like);
    }

    $lim = max(1, min(1000, $limit));
    try {
        $entries = rows(
            $db,
            'SELECT l.id, l.account_id, l.actor_role, l.action_name, l.resource_kind, l.resource_id,
                    l.subject_employee_id, l.ip_hash, l.created_at,
                    a.display_name AS actor_name, a.email AS actor_email,
                    e.employee_no AS subject_employee_no, e.office AS subject_office
             FROM access_audit_log l
             JOIN accounts a ON a.id = l.account_id
             LEFT JOIN employees e ON e.id = l.subject_employee_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY l.id DESC
             LIMIT ' . $lim,
            $params
        );
    } catch (PDOException) {
        return [];
    }

    foreach ($entries as &$entry) {
        $meta = audit_action_meta((string)$entry['action_name'], (string)$entry['resource_kind']);
        $entry['action_label'] = $meta['label'];
        $entry['action_category'] = $meta['category'];
        $entry['action_tone'] = $meta['tone'];
        $entry['ip_fingerprint'] = $entry['ip_hash'] !== '' ? substr((string)$entry['ip_hash'], 0, 12) : '—';
    }
    unset($entry);
    return $entries;
}

/** Query recent metadata-only mail_outbox_log entries for ICT delivery diagnostics. */
function ict_mail_outbox_entries(PDO $db, string $statusFilter = 'all', int $limit = 50): array
{
    $where = '1 = 1';
    $params = [];
    if (in_array($statusFilter, ['sent', 'failed', 'skipped_demo'], true)) {
        $where = 'status = ?';
        $params[] = $statusFilter;
    }
    $lim = max(1, min(200, $limit));
    try {
        return rows(
            $db,
            "SELECT id, recipient_domain, purpose, transport, status, error_summary, created_at
             FROM mail_outbox_log
             WHERE {$where}
             ORDER BY id DESC
             LIMIT {$lim}",
            $params
        );
    } catch (PDOException) {
        return [];
    }
}

/**
 * Return recent clinic staff accesses to an employee's own health records (RA 10173 Right to Be Informed).
 * Strictly scoped to subject_employee_id = $employeeId and excludes self-views by $viewerAccountId.
 */
function employee_record_access_log(PDO $db, int $employeeId, int $viewerAccountId, int $limit = 12): array
{
    if ($employeeId < 1) {
        return [];
    }
    $lim = max(1, min(50, $limit));
    try {
        $entries = rows(
            $db,
            'SELECT l.id, l.actor_role, l.action_name, l.resource_kind, l.resource_id, l.created_at,
                    a.display_name AS actor_name
             FROM access_audit_log l
             JOIN accounts a ON a.id = l.account_id
             WHERE l.subject_employee_id = ?
               AND l.account_id <> ?
             ORDER BY l.id DESC
             LIMIT ' . $lim,
            [$employeeId, $viewerAccountId]
        );
    } catch (PDOException) {
        return [];
    }

    foreach ($entries as &$entry) {
        $meta = audit_action_meta((string)$entry['action_name'], (string)$entry['resource_kind']);
        $entry['action_label'] = $meta['label'];
        $entry['action_tone'] = $meta['tone'];
        $entry['actor_role_label'] = ROLE_LABELS[$entry['actor_role']] ?? ucfirst((string)$entry['actor_role']);
    }
    unset($entry);
    return $entries;
}
