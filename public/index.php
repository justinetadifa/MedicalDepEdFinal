<?php
declare(strict_types=1);

/**
 * Front controller for DepEd RO I Employee Health Portal.
 *
 * Request lifecycle:
 * 1. Enforce network access policy, strict security headers/CSP, and hardened session cookies.
 * 2. Load application modules, merge config.php with config.local.php, and verify MariaDB connectivity.
 * 3. Resolve the authenticated account from the session; route unauthenticated requests to app/signin.php.
 * 4. Validate CSRF tokens on POST actions and delegate authenticated form writes to app/actions.php.
 * 5. Enforce workspace-scoped page allowlists and record-ownership checks before streaming files or rendering views.
 */

// --- 1. Network Access Guard, Security Headers & Session Initialization ---

// Restrict local XAMPP installations to loopback clients unless ALLOW_REMOTE=1 is explicitly configured.
$allowRemote = getenv('ALLOW_REMOTE') === '1';
if (!$allowRemote && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('Open this local starter with http://localhost on the computer running XAMPP.');
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Restrict device camera access to same-origin pages (required for scan capture) and disallow microphone.
header('Permissions-Policy: camera=(self), microphone=()');
// Strict CSP forbids inline scripts and inline styles; blob: is permitted solely for local camera/scan previews.
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; media-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");
session_name('deped_medical_v2');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
session_start([
    'cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true,
    'cookie_secure' => $isHttps,
]);

// --- 2. Module Loading, Configuration Overlay & Database Health Check ---

$app = dirname(__DIR__) . '/app';
foreach (['Database', 'security', 'crypto', 'mailer', 'records', 'audit', 'clinical', 'export_xlsx', 'clinical_policy', 'clinical_flags', 'consultations', 'followups', 'auth', 'scans', 'bp_rounds', 'ecg_view', 'xray_view', 'swiss_widgets', 'ui'] as $module) {
    require $app . '/' . $module . '.php';
}
$config = require $app . '/config.php';
if (is_file($app . '/config.local.php')) {
    $config = array_replace($config, require $app . '/config.local.php');
}
date_default_timezone_set($config['timezone']);

$user = null;
$labPoll = query('page') === 'lab_notifications';
$backgroundRequest = $labPoll || (query('page') === 'avatar' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET');
$message = $_SESSION['flash'] ?? null;
if (!$backgroundRequest) {
    unset($_SESSION['flash']);
}
try {
    $db = Database::getInstance($config);
    // Verify that the core schema has been imported before serving requests.
    row($db, 'SELECT id FROM accounts LIMIT 1');
} catch (PDOException $error) {
    $page = 'setup';
    http_response_code(503);
    require $app . '/view.php';
    exit;
}

// --- 3. Session Account Resolution, CSRF Verification & POST Dispatch ---

if (isset($_SESSION['account_id'])) {
    // Enforce server-side idle and absolute session expiration (protects shared clinic workstations).
    $expiredReason = session_expiry_reason($config);
    if ($expiredReason !== null) {
        reset_unauthenticated_session();
        $expMsg = $expiredReason === 'idle'
            ? 'Your session timed out after inactivity. Sign in again to protect your health records.'
            : 'Your sign-in session expired. Please sign in again.';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && in_array(post('action'), ['upload_batch_item', 'bp_scan_upload'], true)) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'status' => 'error', 'message' => $expMsg]);
            exit;
        }
        flash($expMsg, 'error');
    } else {
        // Re-check enabled status, allowed email domain, and session_version on every request
        // so disabled accounts, password changes, and remote device revocations take effect immediately.
        $user = row($db, 'SELECT * FROM accounts WHERE id = ? AND enabled = 1', [$_SESSION['account_id']]);
        if ($user && !allowed_email($config, $user['email'])) {
            $user = null;
        }
        if ($user && isset($_SESSION['session_version'])
            && (int)$_SESSION['session_version'] !== max(1, (int)($user['session_version'] ?? 1))) {
            $user = null;
            reset_unauthenticated_session();
            flash('Your session was signed out because your password or account access was updated.', 'error');
        } elseif (!$user) {
            unset($_SESSION['account_id']);
        } else {
            if (!isset($_SESSION['session_version'])) {
                $_SESSION['session_version'] = max(1, (int)($user['session_version'] ?? 1));
            }
            if (!isset($_SESSION['signed_in_at'])) {
                $_SESSION['signed_in_at'] = time();
            }
            if (!$backgroundRequest) {
                $_SESSION['last_activity'] = time();
            }
        }
    }
}

// Background polls must not extend idle sessions, consume form state or cross workspace switches.
if ($labPoll) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$user) {
        http_response_code(401);
        exit('{}');
    }
    $scope = active_workspace($user) === 'employee' ? 'employee' : (is_clinic($user) ? 'clinic' : '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!$scope || ($scope === 'employee' && empty($user['employee_id']))
        || query('scope') !== $scope || query('account') !== (string)$user['id']
        || !in_array($method, ['GET', 'POST'], true)) {
        http_response_code(403);
        exit('{}');
    }
    $seen = 0;
    if ($method === 'POST') {
        check_csrf();
        $seen = max(0, (int)post('seen'));
    }
    session_write_close();
    $before = $method === 'GET' ? max(0, (int)query('before')) : 0;
    echo json_encode(lab_notification_feed($db, $user, $scope, $seen, $before, query('category')), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$action = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? post('action') : '';
if ($action !== '') {
    check_csrf();
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // PHP empties $_POST when an upload exceeds post_max_size; report a clear 413 error instead of a generic failure.
    problem(413, 'This file exceeds the 8 MB upload limit or PHP post_max_size. Choose a smaller PDF, JPG, or PNG file.');
}
if (!$user) {
    require $app . '/signin.php';
    require $app . '/view.php';
    exit;
}

// Derive the active workspace mode: linked clinic/ICT staff can switch between staff view and personal My Health.
$workspaceMode = active_workspace($user);
$clinic = $workspaceMode === 'staff' && is_clinic($user);
// Pin employee-mode queries to the signed-in user's own employee_id so URL ?id= parameters cannot access other records.
$ownId = $workspaceMode === 'employee' ? (int)$user['employee_id'] : null;
$page = query('page', home_page($user));
$id = max(0, (int)query('id'));
$year = view_year();
$search = substr(query('q'), 0, 100);
$old = $_SESSION['form_input'] ?? null;
if (!$backgroundRequest) {
    unset($_SESSION['form_input']);
}
if ($action !== '') {
    require $app . '/actions.php';
}

// --- 4. Workspace Route Allowlist (Server-Side Role-Based Access Control) ---

// Restrict available pages per active workspace so ICT staff have zero access to clinical screens or exports.
if ($workspaceMode === 'employee') {
    $available = ['welcome', 'health', 'history', 'diagnostics', 'profile', 'reports', 'report', 'intake', 'source', 'avatar', 'print_result', 'print_ape', 'consults', 'consult', 'consult_new', 'checkin', 'security'];
} elseif ($user['role'] === 'ict') {
    $available = ['welcome', 'accounts', 'audit', 'export_audit', 'export_personnel', 'print_personnel', 'security', 'avatar'];
} else {
    $available = ['welcome', 'clinic', 'ape', 'history', 'diagnostics', 'profile', 'chart', 'reports', 'report', 'review', 'source', 'avatar', 'employees',
        'visits', 'visit', 'visit_new', 'summary', 'print_result', 'print_visit', 'print_register', 'print_ape',
        'print_ape_roster', 'print_summary', 'print_followups', 'print_consults', 'print_diagnostics', 'print_bp_rounds',
        'consults', 'consult', 'followups', 'security',
        'bp_rounds', 'bp_round', 'bp_round_source', 'employee_quick_search',
        'export_ape', 'export_summary', 'export_consults', 'export_followups', 'export_diagnostics', 'export_bp_rounds'];
}
if (!in_array($page, $available, true)) {
    problem(403, 'This page is unavailable in your workspace.');
}

// --- 5. Authenticated File Delivery & Ownership Enforcement ---

// Stream profile photos from private storage after confirming viewer authorization.
if ($page === 'avatar') {
    $targetAccId = $id > 0 ? $id : (int)$user['id'];
    $targetAcc = row($db, 'SELECT id, role, avatar_key FROM accounts WHERE id = ? AND enabled = 1', [$targetAccId]);
    if (!$targetAcc || empty($targetAcc['avatar_key'])) {
        problem(404, 'Profile photo not found.');
    }
    $allowed = $targetAccId === (int)$user['id']
        || $clinic
        || $user['role'] === 'ict'
        || in_array($targetAcc['role'], ['nurse', 'doctor'], true);
    if (!$allowed) {
        problem(403, 'You do not have access to that profile photo.');
    }
    session_write_close();
    deliver_avatar($config, (string)$targetAcc['avatar_key']);
}

// Prevent employees from accessing another employee's reports or clinic-uploaded pending source files.
if (in_array($page, ['report', 'review', 'source', 'print_result'], true)) {
    $report = report_by_id($db, $id, $ownId !== null ? (int)$user['id'] : null);
    if (!$report || ($ownId !== null && (int)$report['employee_id'] !== $ownId)) {
        problem(404, 'That report could not be found.');
    }
    // Hide pending scans uploaded by clinic staff until the report is approved.
    if (!$clinic && $report['review_status'] === 'needs_review' && (int)$report['submitted_by'] !== (int)$user['id']) {
        if ($page === 'source') {
            problem(404, 'No source file is available for this report yet.');
        }
        $report['storage_key'] = null;
    }
    if ($page === 'source') {
        record_access_audit($db, $user, $config, query('download') === '1' ? 'download_scan' : 'view_scan', 'report', (int)$report['id'], (int)$report['employee_id']);
        deliver_scan($config, $report, query('preview') === '1', query('inline') === '1', query('download') === '1');
    }
    record_access_audit($db, $user, $config, 'view_' . $page, 'report', (int)$report['id'], (int)$report['employee_id']);
    if ($page === 'review' && $report['review_status'] !== 'needs_review') {
        redirect('report', ['id' => $id]);
    }
    if ($page === 'print_result' && ($report['review_status'] !== 'reviewed' || $report['document_type'] !== 'laboratory')) {
        problem(404, 'The print copy will be available after clinic approval.');
    }
    // Restore unsaved clinic edits after a validation error only when the draft edit_version still matches.
    if ($page === 'review' && $old && $old['form'] === 'report' && $old['id'] === $id
        && $old['revision'] === (int)$report['edit_version']) {
        $report = array_replace($report, $old['data']);
    }
    $canEditLab = $page === 'report' && $ownId !== null && can_edit_employee_lab($report, $ownId, (int)$user['id']);
    $editingLab = $canEditLab && (in_array($report['review_status'], ['employee_draft', 'returned'], true) || query('edit') === '1');
    if ($report['document_type'] === 'laboratory' && in_array($page, ['review', 'report'], true)) {
        $labProgress = lab_progress($db, $report);
    }
    if ($editingLab && ($old['form'] ?? '') === 'employee_lab' && $old['id'] === $id
        && $old['revision'] === (int)$report['edit_version']) {
        $report = array_replace($report, $old['data']);
    }
}

if ($ownId && (in_array($page, ['health', 'reports', 'intake'], true)
    || ($page === 'diagnostics' && query('cat', 'laboratory') === 'laboratory')
    || ($page === 'report' && !$editingLab))) {
    $labDrafts = employee_lab_drafts($db, $ownId, (int)$user['id']);
    $returnedLabs = rows($db, "SELECT id, source_name FROM reports WHERE employee_id = ? AND submitted_by = ?
        AND review_status = 'returned' ORDER BY id DESC", [$ownId, $user['id']]);
}
if ($clinic && in_array($page, ['clinic', 'reports'], true)) {
    $labNotifications = clinic_lab_notifications($db, (int)$user['id']);
}

// --- 6. Page Data Loaders (Charts, Diagnostics, Health, Consultations, Directory & BP Rounds) ---
if ($page === 'chart') {
    $employee = employee_by_id($db, $id);
    if (!$employee) {
        problem(404, 'That employee could not be found.');
    }
    record_access_audit($db, $user, $config, 'view_chart', 'employee', (int)$employee['id'], (int)$employee['id']);
    $employeeAvatarUrl = employee_avatar_url($db, (int)$employee['id']);
    $section = query('section') === 'treatment' ? 'treatment' : 'laboratory';
    if ($section === 'laboratory') {
        $resultFrom = query('from');
        $resultTo = query('to');
        $readings = chart_readings($db, $id, $search, $resultFrom, $resultTo);
        $chartBioTrends = employee_biomarker_trends($db, $employee, '', $search, $resultFrom, $resultTo);
        $pendingReports = report_list($db, '', 'needs_review', $id);
        $attachments = rows($db, "SELECT r.*, e.full_name FROM reports r JOIN employees e ON e.id = r.employee_id
            WHERE r.employee_id = ? AND r.document_type <> 'laboratory'
            AND r.review_status = 'reviewed' ORDER BY r.report_date DESC, r.id DESC", [$id]);
    } else {
        $visits = rows($db, 'SELECT id, visit_date, reason, treatment, followup_date, disposition
            FROM visits WHERE employee_id = ? ORDER BY visit_date DESC, id DESC', [$id]);
        $chartVitals = employee_vital_readings($db, $id, 50);
    }
}
if ($page === 'history') {
    $employee = employee_by_id($db, $ownId ?? $id);
    if (!$employee) {
        problem(404, 'The account needs to be linked to an employee record.');
    }
    record_access_audit($db, $user, $config, 'view_history', 'employee', (int)$employee['id'], (int)$employee['id']);
    $employeeAvatarUrl = employee_avatar_url($db, (int)$employee['id']);
    $historyData = employee_medical_history($db, $employee, $clinic, $year);
    $section = 'pmh';
}
if ($page === 'diagnostics') {
    $rawCat = query('cat', 'laboratory');
    $diagCat = in_array($rawCat, ['laboratory', 'ecg', 'xray', 'treatment'], true) ? $rawCat : 'laboratory';
    $rawView = query('view', 'results');
    $diagView = $rawView === 'interpretation'
        ? 'interpretation'
        : ($rawView === 'trends' && $diagCat === 'laboratory' ? 'trends' : 'results');
    $diagFocus = query('focus');
    $rawPanel = query('panel');
    $diagPanel = in_array($rawPanel, LAB_PANELS, true) ? $rawPanel : '';
    $diagFrom = query('from');
    $diagTo = query('to');
    $rawDiagStatus = query('status', 'all');
    $diagStatus = in_array($rawDiagStatus, ['all', 'needs_review', 'reviewed'], true) ? $rawDiagStatus : 'all';

    $diagEmployees = $clinic ? rows($db, 'SELECT id, employee_no, full_name, office FROM employees WHERE active = 1 ORDER BY full_name') : [];
    $diagEmployeeId = $ownId !== null ? $ownId : max(0, (int)query('employee'));
    $diagSelectedEmployee = $diagEmployeeId > 0 ? employee_by_id($db, $diagEmployeeId) : null;
    if ($ownId !== null && !$diagSelectedEmployee) {
        problem(404, 'The account needs to be linked to an employee record.');
    }
    if ($clinic && $diagEmployeeId > 0 && !$diagSelectedEmployee) {
        $diagEmployeeId = 0;
    }

    $diagLabRowsAll = [];
    $diagLabRows = [];
    $diagPanelCounts = array_fill_keys(LAB_PANELS, 0);
    $diagLabEvals = [];
    $diagReports = [];
    $diagTreatments = [];
    $diagReportResultsById = [];
    $diagBioTrends = null;
    $diagOpenConsultByFinding = [];

    if ($diagCat === 'laboratory') {
        $diagLabRowsAll = diagnostic_lab_rows($db, $diagEmployeeId ?: null, $search, $diagFrom, $diagTo);
        foreach ($diagLabRowsAll as $lRow) {
            $pKey = $lRow['resolved_panel'];
            $diagPanelCounts[$pKey] = ($diagPanelCounts[$pKey] ?? 0) + 1;
        }
        $diagLabRows = $diagPanel !== ''
            ? array_values(array_filter($diagLabRowsAll, static fn(array $r): bool => $r['resolved_panel'] === $diagPanel))
            : $diagLabRowsAll;
        foreach ($diagLabRows as $idx => $lRow) {
            $diagLabEvals[$idx] = evaluate_lab_result_row(
                $lRow,
                ['id' => $lRow['report_id'], 'employee_id' => $lRow['employee_id'], 'report_date' => $lRow['report_date'], 'review_status' => 'reviewed', 'document_type' => 'laboratory'],
                ['id' => $lRow['employee_id'], 'sex' => (string)($lRow['sex'] ?? '')]
            );
        }
        if ($diagSelectedEmployee) {
            $diagBioTrends = employee_biomarker_trends($db, $diagSelectedEmployee, $diagPanel, $search, $diagFrom, $diagTo);
            if (!$clinic) {
                $diagOpenConsultByFinding = employee_open_consultations_by_finding($db, (int)$diagSelectedEmployee['id']);
            }
        }
        $diagReports = diagnostic_reports_by_type($db, 'laboratory', $diagEmployeeId ?: null, $search, $diagStatus, $diagFrom, $diagTo);
        if ($diagView === 'interpretation' && $diagReports) {
            $rIds = array_map(static fn(array $r): int => (int)$r['id'], $diagReports);
            $placeholders = implode(',', array_fill(0, count($rIds), '?'));
            $allRes = rows($db, "SELECT report_id, row_order, test_name, result_value, unit, panel, reference_range, remark
                FROM report_results WHERE report_id IN ($placeholders) ORDER BY report_id, row_order", $rIds);
            foreach ($allRes as $resRow) {
                $diagReportResultsById[(int)$resRow['report_id']][] = $resRow;
            }
        }
    } elseif ($diagCat === 'ecg' || $diagCat === 'xray') {
        $diagReports = diagnostic_reports_by_type($db, $diagCat, $diagEmployeeId ?: null, $search, $diagStatus, $diagFrom, $diagTo);
        if ($diagCat === 'ecg' && $diagReports) {
            $rIds = array_map(static fn(array $r): int => (int)$r['id'], $diagReports);
            $placeholders = implode(',', array_fill(0, count($rIds), '?'));
            $allRes = rows($db, "SELECT report_id, row_order, test_name, result_value, unit, panel, reference_range, remark
                FROM report_results WHERE report_id IN ($placeholders) ORDER BY report_id, row_order", $rIds);
            foreach ($allRes as $resRow) {
                $diagReportResultsById[(int)$resRow['report_id']][] = $resRow;
            }
        }
    } else {
        $diagTreatments = diagnostic_treatments($db, $diagEmployeeId ?: null, $search, $diagFrom, $diagTo);
    }
    if ($clinic && $diagSelectedEmployee) {
        $employee = $diagSelectedEmployee;
        $employeeAvatarUrl = employee_avatar_url($db, (int)$employee['id']);
        $section = $diagCat;
    }
}
if (in_array($page, ['health', 'profile', 'print_ape'], true)) {
    if ($page === 'print_ape' && $ownId !== null && $id > 0 && $id !== $ownId) {
        problem(403, 'You can only print your own Annual Physical Examination profile.');
    }
    $employee = employee_by_id($db, $ownId ?? $id);
    if (!$employee) {
        problem(404, 'The account needs to be linked to an employee record.');
    }
    $employeeAvatarUrl = employee_avatar_url($db, (int)$employee['id']);
    $profile = row($db, 'SELECT * FROM ape_profiles WHERE employee_id = ? AND ape_year = ?', [$employee['id'], $year]) ?? [];
    $labCounts = row($db, "SELECT COUNT(*) AS received,
        SUM(CASE WHEN review_status = 'reviewed' THEN 1 ELSE 0 END) AS approved
        FROM reports WHERE employee_id = ? AND ape_year = ? AND document_type = 'laboratory'
        AND review_status <> 'employee_draft'", [$employee['id'], $year]);
    if ($page === 'print_ape') {
        $apeAssessor = !empty($profile['assessed_by'])
            ? row($db, 'SELECT display_name, role FROM accounts WHERE id = ?', [(int)$profile['assessed_by']])
            : null;
        record_access_audit($db, $user, $config, 'view_print_ape', 'ape_profile', $year, (int)$employee['id']);
    }
    if ($page === 'profile' && $clinic) {
        $recentReports = array_slice(report_list($db, '', 'all', (int)$employee['id']), 0, 4);
        $recentVisits = rows($db, 'SELECT id, visit_date, reason FROM visits WHERE employee_id = ?
            ORDER BY visit_date DESC, id DESC LIMIT 4', [$employee['id']]);
    }
    if ($page === 'health') {
        $reports = report_list($db, '', 'all', (int)$employee['id']);
        $datedReports = rows($db, "SELECT id, report_no, report_date FROM reports WHERE employee_id = ?
            AND review_status = 'reviewed' AND document_type = 'laboratory' AND report_date IS NOT NULL
            ORDER BY report_date DESC, id DESC LIMIT 2", [(int)$employee['id']]);
        $trends = lab_trends($db, (int)$employee['id']);
        $bioTrends = employee_biomarker_trends($db, $employee);
        $lastVisit = row($db, 'SELECT visit_date, reason, share_guidance, followup_date FROM visits
            WHERE employee_id = ? ORDER BY visit_date DESC, id DESC LIMIT 1', [$employee['id']]);
        $visitHistory = rows($db, 'SELECT id, visit_date, reason, share_guidance, followup_date, systolic, diastolic, pulse, respiration, temperature, spo2, bmi
            FROM visits WHERE employee_id = ?
            ORDER BY visit_date DESC, id DESC LIMIT 120', [$employee['id']]);
        $bp = employee_unified_bp_history($db, (int)$employee['id'], 20);
        $priorBp = null;
        foreach ($bp as $reading) {
            if ($reading['visit_date'] < $bp[0]['visit_date']) {
                $priorBp = $reading;
                break;
            }
        }
        // Fetch latest clinic-approved reading per normalized lab test for the My health summary cards.
        $latestLabByKey = [];
        $approvedRows = rows($db, "SELECT r.id, r.report_date, t.test_name, t.result_value, t.unit
            FROM reports r JOIN report_results t ON t.report_id = r.id
            WHERE r.employee_id = ? AND r.review_status = 'reviewed' AND r.document_type = 'laboratory'
            ORDER BY (r.report_date IS NULL) ASC, r.report_date DESC, r.id DESC, t.row_order LIMIT 200", [(int)$employee['id']]);
        foreach ($approvedRows as $labRow) {
            $k = lab_test_key($labRow['test_name']);
            if (!isset($latestLabByKey[$k])) {
                $latestLabByKey[$k] = $labRow;
            }
        }
        // Shared server-side traceable findings + active consultations map for "Check in with the clinic" actions.
        $latestFindings = employee_latest_findings($db, $employee);
        $openConsultByFinding = employee_open_consultations_by_finding($db, (int)$employee['id']);
        $myConsultations = employee_consultations($db, (int)$employee['id']);
        $clinicCareTeam = rows($db, "SELECT id, display_name, role, email FROM accounts
            WHERE role IN ('doctor','nurse') AND enabled = 1
            ORDER BY (role = 'doctor') DESC, display_name ASC LIMIT 4");
    }
}
if ($page === 'report' && $report) {
    $reportEmployee = employee_by_id($db, (int)$report['employee_id']) ?: ['id' => (int)$report['employee_id'], 'sex' => ''];
    $reportFindings = [];
    if ($report['review_status'] === 'reviewed' && $report['document_type'] === 'laboratory') {
        foreach ($report['results'] as $rRow) {
            $ev = evaluate_lab_result_row($rRow, $report, $reportEmployee);
            if ($ev) {
                $reportFindings[(int)$rRow['row_order']] = $ev;
            }
        }
    }
    $openConsultByFinding = $ownId !== null ? employee_open_consultations_by_finding($db, $ownId) : [];
}
if ($page === 'checkin' || $page === 'consult_new') {
    $employee = employee_by_id($db, (int)$ownId);
    if (!$employee) {
        problem(404, 'The account needs to be linked to an employee record.');
    }
    $sourceKind = query('kind');
    $sourceRecordId = max(0, (int)query('source_id'));
    $sourceItemKey = query('item');
    $finding = null;
    $preselectedReason = '';
    $preselectedResultKey = '';
    if ($page === 'checkin' || ($sourceKind !== '' && $sourceRecordId > 0)) {
        $finding = find_traceable_finding($db, $employee, $sourceKind, $sourceRecordId, $sourceItemKey);
        if (!$finding) {
            problem(404, 'That clinical finding is unavailable for consultation or does not belong to your record.');
        }
        $existingConsult = existing_open_consultation_for_finding($db, (int)$employee['id'], $sourceKind, $sourceRecordId, $sourceItemKey);
        if ($existingConsult) {
            flash('You already have an active consultation for this finding. Continue your conversation here.');
            redirect('consult', ['id' => $existingConsult['id']]);
        }
        $preselectedReason = 'discuss_result';
        $preselectedResultKey = $finding['source_kind'] . ':' . $finding['source_record_id'] . ':' . $finding['source_item_key'];
    }
    $reviewableResults = employee_reviewable_results($db, $employee);
    $apeHistoryPrefill = prefill_health_history_from_ape($db, $employee);
    $checkinSymptoms = checkin_symptoms_for_finding($finding ?? ['metric_key' => 'general']);
    $urgentPolicy = checkin_urgent_policy();
    // Fresh idempotency key per request form render (preserved on validation retry so double-submits deduplicate).
    $consultIdemKey = in_array($old['form'] ?? '', ['consult_new', 'checkin'], true) && !empty($old['data']['idempotency_key'])
        ? (string)$old['data']['idempotency_key']
        : 'creq_' . bin2hex(random_bytes(16));
}
if ($page === 'consults') {
    if ($clinic) {
        $consultFilter = in_array(query('status', 'active'), ['active', 'mine', 'urgent', 'escalated', 'waiting', 'resolved'], true)
            ? query('status', 'active') : 'active';
        $consultQueue = clinic_consultation_queue($db, $user, $consultFilter);
        $consultCounts = clinic_consultation_counts($db, $user);
    } else {
        $myConsultations = employee_consultations($db, (int)$ownId);
        $sentConsultId = max(0, (int)query('sent'));
        $sentConsult = null;
        if ($sentConsultId > 0) {
            $cand = consultation_by_id($db, $sentConsultId, false);
            if ($cand && (int)$cand['employee_id'] === (int)$ownId) {
                $sentConsult = $cand;
            }
        }
    }
}
if ($page === 'consult') {
    $consult = consultation_by_id($db, $id, $clinic);
    if (!$consult) {
        problem(404, 'That consultation could not be found.');
    }
    if (!$clinic && (int)$consult['employee_id'] !== (int)$ownId) {
        problem(404, 'That consultation could not be found.');
    }
    record_access_audit($db, $user, $config, 'view_consult', 'consultation', (int)$consult['id'], (int)$consult['employee_id']);
    $consultEmployee = employee_by_id($db, (int)$consult['employee_id']) ?: [];
    $consultContext = consultation_context_readings($db, $consult, $consultEmployee);
    $consultApe = $clinic ? (row($db, 'SELECT * FROM ape_profiles WHERE employee_id = ? ORDER BY ape_year DESC LIMIT 1', [(int)$consult['employee_id']]) ?? []) : [];
    $consultSelfOwned = $clinic && !empty($user['employee_id']) && (int)$consult['employee_id'] === (int)$user['employee_id'];
    $urgentPolicy = checkin_urgent_policy();
}
if ($page === 'visit_new' && $clinic) {
    $prefillConsultId = max(0, (int)query('consultation'));
    $prefillVisit = null;
    $prefillConsult = null;
    if ($prefillConsultId > 0) {
        if (!is_clinic($user)) {
            problem(403, 'Only authorized clinic staff can initiate an official visit from a consultation.');
        }
        $prefillConsult = consultation_by_id($db, $prefillConsultId, true);
        if (!$prefillConsult) {
            problem(404, 'That consultation could not be found.');
        }
        if (!empty($user['employee_id']) && (int)$prefillConsult['employee_id'] === (int)$user['employee_id']) {
            problem(403, 'Clinic staff cannot create a linked visit for their own personal consultation.');
        }
        if (!empty($prefillConsult['linked_visit_id'])) {
            flash('An official clinic visit is already linked to this consultation.');
            redirect('visit', ['id' => (int)$prefillConsult['linked_visit_id']]);
        }
        $prefillEmp = employee_by_id($db, (int)$prefillConsult['employee_id']);
        if ($prefillEmp) {
            $prefillVisit = consultation_prefill_visit($db, $prefillConsult, $prefillEmp);
        }
    }
}
if (in_array($page, ['reports', 'clinic'], true)) {
    $rawStatus = $page === 'clinic' ? 'needs_review' : query('status', 'all');
    $status = in_array($rawStatus, ['all', 'needs_review', 'reviewed', 'returned'], true) ? $rawStatus : 'all';
    $selectedDivision = '';
    $selectedOffice = '';
    $reportDivisionPills = [];
    $visibleDivisionGroups = [];
    $officeSelectorGroups = [];
    $reportKpis = ['total' => 0, 'pending' => 0, 'returned' => 0, 'reviewed' => 0, 'paper_in' => 0, 'paper_tracked' => 0, 'divisions' => 0];

    if ($page === 'reports' && $clinic) {
        $qDiv = query('division');
        $selectedDivision = isset(DEPED_DIVISIONS[$qDiv]) ? $qDiv : '';
        $selectedOffice = trim(query('office'));
        if ($selectedOffice !== '') {
            $selectedDivision = office_division($selectedOffice)['key'];
        }

        // Load all reports matching search across statuses so KPI strip, status tabs, and division pills stay accurate.
        $allSearchReports = report_list($db, $search, 'all', null);
        $officeSelectorGroups = group_reports_by_division($allSearchReports);

        // Build status-filtered division pills (all matching divisions for active status + search).
        $statusMatchedReports = $status === 'all'
            ? $allSearchReports
            : array_values(array_filter($allSearchReports, static fn(array $r): bool => $r['review_status'] === $status));
        $reportDivisionPills = group_reports_by_division($statusMatchedReports);

        // Compute KPI & status tab counts scoped to active division/office (and search).
        $scopedAllStatus = array_values(array_filter($allSearchReports, static function (array $r) use ($selectedDivision, $selectedOffice): bool {
            $div = office_division((string)($r['office'] ?? ''));
            if ($selectedDivision !== '' && $div['key'] !== $selectedDivision) {
                return false;
            }
            if ($selectedOffice !== '' && $div['office'] !== $selectedOffice) {
                return false;
            }
            return true;
        }));
        $scopedDivKeys = [];
        foreach ($scopedAllStatus as $r) {
            $reportKpis['total']++;
            if ($r['review_status'] === 'needs_review') {
                $reportKpis['pending']++;
            } elseif ($r['review_status'] === 'returned') {
                $reportKpis['returned']++;
            } else {
                $reportKpis['reviewed']++;
            }
            if (!empty($r['storage_key'])) {
                $reportKpis['paper_tracked']++;
                if (!empty($r['paper_received_at'])) {
                    $reportKpis['paper_in']++;
                }
            }
            $scopedDivKeys[office_division((string)($r['office'] ?? ''))['key']] = true;
        }
        $reportKpis['divisions'] = count($scopedDivKeys);

        // Final visible reports & hierarchical Division -> Office groups.
        $reports = array_values(array_filter($statusMatchedReports, static function (array $r) use ($selectedDivision, $selectedOffice): bool {
            $div = office_division((string)($r['office'] ?? ''));
            if ($selectedDivision !== '' && $div['key'] !== $selectedDivision) {
                return false;
            }
            if ($selectedOffice !== '' && $div['office'] !== $selectedOffice) {
                return false;
            }
            return true;
        }));
        $visibleDivisionGroups = group_reports_by_division($reports);
    } else {
        $reports = report_list($db, $search, $status, $ownId);
    }
    if ($page === 'clinic') {
        $consultCounts = clinic_consultation_counts($db, $user);
        [$month, $from, $before] = month_bounds();
        $clinicVisitCounts = rows($db, 'SELECT visit_date, COUNT(*) AS count FROM visits
            WHERE visit_date >= ? AND visit_date < ? GROUP BY visit_date', [$from, $before]);
        $monthVisits = array_sum(array_column($clinicVisitCounts, 'count'));
        $reportSummary = row($db, "SELECT COUNT(*) AS total,
            SUM(CASE WHEN review_status = 'needs_review' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN review_status = 'reviewed' THEN 1 ELSE 0 END) AS reviewed,
            SUM(CASE WHEN storage_key IS NOT NULL AND storage_key <> '' AND paper_received_at IS NOT NULL THEN 1 ELSE 0 END) AS paper_in,
            SUM(CASE WHEN storage_key IS NOT NULL AND storage_key <> '' THEN 1 ELSE 0 END) AS paper_tracked
            FROM reports WHERE review_status <> 'employee_draft'");
        $pendingCount = (int)($reportSummary['pending'] ?? 0);
        $reviewedCount = (int)($reportSummary['reviewed'] ?? 0);
        $totalReportsClinic = (int)($reportSummary['total'] ?? 0);
        $paperInClinic = (int)($reportSummary['paper_in'] ?? 0);
        $paperTrackedClinic = (int)($reportSummary['paper_tracked'] ?? 0);
        // Monthly report & visit totals across the trailing 12 months anchored at the selected month for the capsule bar chart.
        $trendAnchor = new DateTimeImmutable($from);
        $trendStart = $trendAnchor->modify('-11 months')->format('Y-m-01');
        $monthlyReportCounts = rows($db, "SELECT DATE_FORMAT(COALESCE(report_date, DATE(created_at)), '%Y-%m') AS ym, COUNT(*) AS count
            FROM reports WHERE review_status <> 'employee_draft' AND COALESCE(report_date, DATE(created_at)) >= ? AND COALESCE(report_date, DATE(created_at)) < ?
            GROUP BY ym ORDER BY ym", [$trendStart, $before]);
        $monthlyVisitCounts = rows($db, "SELECT DATE_FORMAT(visit_date, '%Y-%m') AS ym, COUNT(*) AS count
            FROM visits WHERE visit_date >= ? AND visit_date < ?
            GROUP BY ym ORDER BY ym", [$trendStart, $before]);
        $apeRoster = ape_list($db, $year, '');
        $assessed = count(array_filter($apeRoster, static fn(array $employee) => $employee['assessed_at'] !== null));
        $clinicFollowups = clinic_followup_queue($db);
        $fuAttentionCount = (int)($clinicFollowups['counts']['overdue'] ?? 0) + (int)($clinicFollowups['counts']['due_soon'] ?? 0) + (int)($clinicFollowups['counts']['recall'] ?? 0);
    }
}
if (($page === 'followups' || $page === 'export_followups' || $page === 'print_followups') && $clinic) {
    $rawFuBucket = query('bucket', 'all');
    $fuBucket = in_array($rawFuBucket, ['all', 'overdue', 'due_soon', 'recall', 'upcoming'], true) ? $rawFuBucket : 'all';
    $qFuDiv = query('division');
    $fuDivision = isset(DEPED_DIVISIONS[$qFuDiv]) ? $qFuDiv : '';
    $clinicFollowups = clinic_followup_queue($db, [
        'bucket' => $fuBucket,
        'division' => $fuDivision,
        'q' => $search,
    ]);
    if ($page === 'export_followups') {
        $fmt = strtolower(query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_followups');
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_followups', 0, null);
        $expHeaders = ['Status', 'Due / Event Date', 'Employee ID', 'Full Name', 'Office', 'Contact', 'Source', 'Summary', 'Details'];
        $expRows = [];
        foreach ($clinicFollowups['items'] as $it) {
            $expRows[] = [
                $it['status_label'],
                $it['due_date'],
                $it['employee_no'],
                $it['full_name'],
                $it['office'],
                $it['contact_no'],
                $it['source_label'],
                $it['summary'],
                $it['detail'],
            ];
        }
        if ($fmt === 'xlsx') {
            deliver_xlsx('deped_ro1_clinic_followups_' . date('Ymd') . '.xlsx', [[
                'title' => 'Follow-Ups & Recall',
                'heading' => 'DepEd Regional Office I — Clinic Follow-Ups & Preventive Recall Queue',
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Filter: ' . ucfirst(str_replace('_', ' ', $fuBucket)) . ($fuDivision !== '' ? ' · ' . (DEPED_DIVISIONS[$fuDivision]['name'] ?? $fuDivision) : '') . ' · Confidential (RA 10173)',
                'headers' => $expHeaders,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' item(s)', '', '', '', '', '', '', ''],
            ]]);
        }
        deliver_csv('deped_ro1_clinic_followups_' . date('Ymd') . '.csv', $expHeaders, $expRows);
    }
    record_access_audit($db, $user, $config, $page === 'print_followups' ? 'print_followups' : 'view_followups', 'followups', 0, null);
}
if (in_array($page, ['ape', 'summary', 'print_ape_roster', 'print_summary'], true)) {
    $rawApeGap = query('gap', 'all');
    $apeGap = isset(APE_GAP_LABELS[$rawApeGap]) ? $rawApeGap : 'all';
    $apeDiv = trim(query('division'));
    $rawApeEmpCat = query('emp_cat', 'all');
    $apeEmpCat = in_array($rawApeEmpCat, ['all', 'permanent', 'non_plantilla', 'cos', 'jo'], true) ? $rawApeEmpCat : 'all';

    if ($page === 'ape' || $page === 'print_ape_roster') {
        $apeFiltered = ape_list_filtered($db, $year, $search, $apeGap, $apeDiv, $apeEmpCat);
        $apeRoster = $apeFiltered['rows'];
        $apeGapCounts = $apeFiltered['counts'];
        $apeDivisions = $apeFiltered['divisions'];
        // Build clipboard copy payload strictly from incomplete/non-submitter rows when viewing 'all', or exact active filtered rows when viewing a specific gap.
        $copyTargetRows = ($apeGap === 'all')
            ? array_values(array_filter($apeRoster, static fn(array $r): bool => !empty($r['is_incomplete'])))
            : $apeRoster;
        $copyGapLabel = ($apeGap === 'all') ? 'Pending / Incomplete Submissions' : (APE_GAP_LABELS[$apeGap] ?? 'APE Roster');
        $copyScopeParts = [];
        if ($apeDiv !== '' && isset($apeDivisions[$apeDiv])) {
            $copyScopeParts[] = $apeDivisions[$apeDiv];
        }
        if ($apeEmpCat !== 'all') {
            $copyScopeParts[] = strtoupper(str_replace('_', '-', $apeEmpCat));
        }
        $apeCopyPayload = build_nonsubmitters_copy_payload($copyTargetRows, $year, $copyGapLabel, implode(' · ', $copyScopeParts));
        if ($page === 'print_ape_roster') {
            record_access_audit($db, $user, $config, 'print_ape_roster', 'ape', $year, null);
        }
    } else {
        $apeFiltered = ape_list_filtered($db, $year, '', 'all', '', 'all');
        $apeRoster = $apeFiltered['rows'];
        $apeGapCounts = $apeFiltered['counts'];
        $nonSubmitterRows = array_values(array_filter($apeRoster, static fn(array $r): bool => !empty($r['is_incomplete'])));
        $apeCopyPayload = build_nonsubmitters_copy_payload($nonSubmitterRows, $year, 'Not Yet Submitted / Incomplete', '');
        if ($page === 'print_summary') {
            record_access_audit($db, $user, $config, 'print_summary', 'summary', $year, null);
        }
    }
}
if (in_array($page, ['visits', 'summary', 'print_register', 'print_summary'], true)) {
    [$month, $from, $before] = month_bounds();
    $registerDay = query('day');
    if ($page === 'print_register' && valid_date($registerDay)) {
        $from = $registerDay;
        $before = (new DateTimeImmutable($registerDay))->modify('+1 day')->format('Y-m-d');
    }
    $visits = visit_list($db, $from, $before, $page === 'visits' ? $search : '');
}
if ($page === 'visit' || $page === 'print_visit') {
    $visit = visit_by_id($db, $id);
    if (!$visit) {
        problem(404, 'That clinic visit could not be found.');
    }
    record_access_audit($db, $user, $config, 'view_' . $page, 'visit', (int)$visit['id'], (int)$visit['employee_id']);
}
if ($page === 'employees') {
    $showArchivedEmp = query('archived') === '1';
    $term = '%' . $search . '%';
    $archivedEmpCount = (int)(row($db, 'SELECT COUNT(*) AS c FROM employees WHERE active = 0')['c'] ?? 0);
    $employees = rows($db, 'SELECT * FROM employees
        WHERE ' . ($showArchivedEmp ? '1 = 1' : 'active = 1') . '
          AND (full_name LIKE ? OR employee_no LIKE ? OR office LIKE ?)
        ORDER BY active DESC, full_name LIMIT 150', [$term, $term, $term]);
}
if (in_array($page, ['accounts', 'export_personnel', 'print_personnel'], true) && $user['role'] === 'ict' && $workspaceMode === 'staff') {
    $rawScope = query('scope', 'active');
    $selectedScope = in_array($rawScope, ['active', 'archived', 'all'], true) ? $rawScope : 'active';
    $rawEmpCat = query('emp_cat', 'all');
    $selectedEmpCat = in_array($rawEmpCat, ['all', 'permanent', 'non_plantilla', 'cos', 'jo'], true) ? $rawEmpCat : 'all';
    $rawArchReason = query('reason');
    $selectedArchReason = isset(ARCHIVE_REASONS[$rawArchReason]) ? $rawArchReason : '';

    $personnelDir = personnel_directory_rows($db, $selectedScope, $selectedEmpCat, $search, $selectedArchReason);
    $personnelRows = $personnelDir['rows'];
    $personnelCounts = $personnelDir['counts'];

    if ($page === 'export_personnel') {
        $fmt = strtolower(query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $scopeTitle = match ($selectedScope) {
            'archived' => 'Archived & Separated Personnel',
            'all' => 'Complete Personnel Masterlist (Active & Archived)',
            default => 'Active Personnel Directory',
        };
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_personnel_' . $selectedScope);
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_personnel', 0, null);

        $headers = [
            'Employee ID', 'Full Name', 'Office / Unit', 'Position Title', 'Employment Status',
            'Sex', 'Directory Status', 'Separation Reason', 'Effective Date', 'Archive Note',
            'Portal Email', 'Workspace Role', 'Login Status',
        ];
        $expRows = [];
        foreach ($personnelRows as $p) {
            $isAct = (int)$p['active'] === 1;
            $expRows[] = [
                (string)$p['employee_no'],
                (string)$p['full_name'],
                (string)$p['office'],
                (string)($p['position_title'] ?: '—'),
                (string)($p['emp_parsed']['badge'] ?? $p['employment_status']),
                (string)($p['sex'] ?: '—'),
                $isAct ? 'Active' : 'Archived',
                $isAct ? '—' : (string)$p['archive_reason_label'],
                (!$isAct && !empty($p['separation_date'])) ? (string)$p['separation_date'] : '—',
                (!$isAct && !empty($p['archive_note'])) ? (string)$p['archive_note'] : '—',
                (string)($p['email'] ?: 'Unlinked'),
                !empty($p['role']) ? (ROLE_LABELS[$p['role']] ?? (string)$p['role']) : '—',
                !empty($p['account_id']) ? ((int)$p['account_enabled'] === 1 ? 'Enabled' : 'Disabled') : 'No account',
            ];
        }
        $fnameBase = 'deped_ro1_personnel_' . $selectedScope . '_' . date('Ymd');
        if ($fmt === 'xlsx') {
            $sheets = [[
                'title' => match ($selectedScope) {
                    'archived' => 'Archived Personnel',
                    'all' => 'Personnel Masterlist',
                    default => 'Active Personnel',
                },
                'heading' => 'DepEd Regional Office I — ' . $scopeTitle,
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' by ' . $user['display_name'] . ' (ICT Unit) · Non-clinical directory records only',
                'headers' => $headers,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' personnel record(s)', '', '', '', '', '', '', '', '', '', '', ''],
            ]];
            // When exporting the Complete Masterlist, also include a dedicated Archived/Separated sheet for fast HR review.
            if ($selectedScope === 'all') {
                $archOnly = array_values(array_filter($personnelRows, static fn(array $r): bool => (int)$r['active'] === 0));
                $archSheetRows = [];
                foreach ($archOnly as $ap) {
                    $archSheetRows[] = [
                        (string)$ap['employee_no'],
                        (string)$ap['full_name'],
                        (string)$ap['office'],
                        (string)($ap['position_title'] ?: '—'),
                        (string)($ap['emp_parsed']['badge'] ?? $ap['employment_status']),
                        (string)$ap['archive_reason_label'],
                        !empty($ap['separation_date']) ? (string)$ap['separation_date'] : '—',
                        !empty($ap['archived_at']) ? substr((string)$ap['archived_at'], 0, 10) : '—',
                        (string)($ap['archived_by_name'] ?: '—'),
                        (string)($ap['archive_note'] ?: '—'),
                    ];
                }
                $sheets[] = [
                    'title' => 'Archived & Separated',
                    'heading' => 'DepEd Regional Office I — Archived / Separated Personnel',
                    'subtitle' => 'Retired, resigned, transferred, and separated personnel · Historical records preserved',
                    'headers' => ['Employee ID', 'Full Name', 'Office / Unit', 'Position Title', 'Employment Status', 'Separation Reason', 'Effective Date', 'Archived On', 'Archived By', 'Remarks'],
                    'rows' => $archSheetRows,
                    'summary' => ['TOTAL', count($archSheetRows) . ' archived record(s)', '', '', '', '', '', '', '', ''],
                ];
            }
            deliver_xlsx($fnameBase . '.xlsx', $sheets);
        }
        deliver_csv($fnameBase . '.csv', $headers, $expRows);
    }

    if ($page === 'print_personnel') {
        record_access_audit($db, $user, $config, 'print_personnel', 'personnel', 0, null);
    }

    if ($page === 'accounts') {
        $term = '%' . $search . '%';
        $allAccounts = rows($db, "SELECT a.id, a.display_name, a.email, a.role, a.enabled, a.employee_id,
            a.must_change_password, (a.password_hash IS NOT NULL AND a.password_hash <> '') AS has_password,
            e.employee_no, e.office, e.employment_status, e.sex, e.active AS employee_active,
            e.archive_reason, e.separation_date, e.archived_at, e.archive_note
            FROM accounts a LEFT JOIN employees e ON e.id = a.employee_id
            WHERE (e.id IS NULL OR e.active = 1)
              AND (a.display_name LIKE ? OR a.email LIKE ? OR COALESCE(e.employee_no, '') LIKE ? OR COALESCE(e.office, '') LIKE ?)
            ORDER BY a.id DESC LIMIT 250", [$term, $term, $term, $term]);

        $accountCatCounts = ['all' => 0, 'permanent' => 0, 'non_plantilla' => 0, 'cos' => 0, 'jo' => 0];
        $accounts = [];
        foreach ($allAccounts as $accItem) {
            $parsed = parse_employment_status((string)($accItem['employment_status'] ?? ''));
            $accItem['emp_parsed'] = $parsed;
            $accountCatCounts['all']++;
            if ($parsed['key'] === 'permanent') {
                $accountCatCounts['permanent']++;
            } elseif ($parsed['key'] === 'cos') {
                $accountCatCounts['non_plantilla']++;
                $accountCatCounts['cos']++;
            } elseif ($parsed['key'] === 'jo') {
                $accountCatCounts['non_plantilla']++;
                $accountCatCounts['jo']++;
            }
            $matchCat = match ($selectedEmpCat) {
                'permanent' => $parsed['key'] === 'permanent',
                'non_plantilla' => $parsed['category'] === 'non_plantilla',
                'cos' => $parsed['key'] === 'cos',
                'jo' => $parsed['key'] === 'jo',
                default => true,
            };
            if ($matchCat) {
                $accounts[] = $accItem;
            }
        }
        $employeeChoices = employee_choices($db);
        $allLinkedMap = [];
        foreach (rows($db, 'SELECT id, employee_id FROM accounts WHERE employee_id IS NOT NULL') as $lk) {
            $allLinkedMap[(int)$lk['employee_id']] = (int)$lk['id'];
        }
    }
}
// --- 7. Clinic Quick-Search JSON API & Daily BP Rounds Endpoints ---

// Lightweight clinic employee lookup used by the Ctrl+K command palette.
if ($page === 'employee_quick_search' && $clinic) {
    $qTerm = trim(substr(query('q'), 0, 80));
    if ($qTerm !== '') {
        $like = '%' . $qTerm . '%';
        $prefix = $qTerm . '%';
        $hits = rows($db, 'SELECT id, employee_no, full_name, office, position_title
            FROM employees
            WHERE active = 1 AND (full_name LIKE ? OR employee_no LIKE ? OR office LIKE ? OR position_title LIKE ?)
            ORDER BY
                CASE
                    WHEN employee_no = ? THEN 0
                    WHEN full_name LIKE ? OR employee_no LIKE ? THEN 1
                    ELSE 2
                END,
                full_name ASC
            LIMIT 8', [$like, $like, $like, $like, $qTerm, $prefix, $prefix]);
    } else {
        $hits = rows($db, 'SELECT id, employee_no, full_name, office, position_title
            FROM employees
            WHERE active = 1
            ORDER BY full_name ASC LIMIT 6');
    }
    $items = array_map(static fn(array $e): array => [
        'id' => (int)$e['id'],
        'full_name' => (string)$e['full_name'],
        'employee_no' => (string)$e['employee_no'],
        'office' => (string)$e['office'],
        'position' => (string)($e['position_title'] ?? ''),
        'chart_url' => url('chart', ['id' => (int)$e['id']]),
        'ape_url' => url('profile', ['id' => (int)$e['id']]),
        'history_url' => url('history', ['id' => (int)$e['id']]),
        'visit_url' => url('visit_new', ['employee' => (int)$e['id']]),
    ], $hits);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}
// Stream full scanned BP round sheets strictly to authorized clinic staff.
if ($page === 'bp_round_source' && $clinic) {
    $bpSrc = row($db, 'SELECT id, storage_key, source_mime FROM bp_rounds WHERE id = ?', [$id]);
    if (!$bpSrc || empty($bpSrc['storage_key'])) {
        problem(404, 'No source scan is attached to this BP round.');
    }
    record_access_audit($db, $user, $config, query('download') === '1' ? 'download_bp_sheet' : 'view_bp_sheet', 'bp_round', (int)$bpSrc['id'], null);
    deliver_scan($config, $bpSrc, query('preview') === '1', query('inline') === '1', query('download') === '1');
}
if ($page === 'bp_rounds' && $clinic) {
    $bpRoundsList = bp_rounds_list($db, 30);
    $bpOffices = bp_office_catalog($db);
    $bpIdemKey = 'bpr_' . bin2hex(random_bytes(12));
}
if ($page === 'bp_round' && $clinic) {
    $bpRound = bp_round_full($db, $id);
    if (!$bpRound) {
        problem(404, 'That Daily BP Round could not be found.');
    }
    record_access_audit($db, $user, $config, 'view_bp_round', 'bp_round', (int)$bpRound['id'], null);
    $bpOffices = bp_office_catalog($db);
    $bpEmployees = employee_choices($db);
}
if ($page === 'visit_new') {
    $employees = employee_choices($db);
}
// --- 8. Clinic & ICT Exports (Native Excel .xlsx & Formula-Safe .csv) + Printable Medical Registers ---

if ($page === 'export_ape' && $clinic) {
    $fmt = strtolower(query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
    $rawApeGap = query('gap', 'all');
    $apeGap = isset(APE_GAP_LABELS[$rawApeGap]) ? $rawApeGap : 'all';
    $apeDiv = trim(query('division'));
    $rawApeEmpCat = query('emp_cat', 'all');
    $apeEmpCat = in_array($rawApeEmpCat, ['all', 'permanent', 'non_plantilla', 'cos', 'jo'], true) ? $rawApeEmpCat : 'all';

    $filtered = ape_list_filtered($db, $year, $search, $apeGap, $apeDiv, $apeEmpCat);
    $roster = $filtered['rows'];
    record_event($db, (int)$user['id'], 'export', $year, $fmt . '_ape_roster_' . $apeGap);
    record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_ape', $year, null);

    $headers = [
        'Employee ID', 'Full Name', 'Office / Unit', 'Employment Status', 'APE Year',
        'Health Profile', 'Labs Uploaded', 'Labs Approved', 'Clinical Assessment', 'Submission Status',
    ];
    $expRows = [];
    foreach ($roster as $item) {
        $expRows[] = [
            $item['employee_no'],
            $item['full_name'],
            $item['office'],
            (string)($item['emp_parsed']['badge'] ?? ''),
            (string)$year,
            $item['profile_received_at'] !== null ? 'Received' : 'Awaiting profile',
            (int)$item['labs_received'],
            (int)$item['labs_approved'],
            $item['assessed_at'] !== null ? 'Assessed' : 'Awaiting assessment',
            (string)($item['missing_summary'] ?? ''),
        ];
    }
    $slug = $apeGap === 'all' ? "deped_ro1_ape_roster_{$year}" : "deped_ro1_ape_{$apeGap}_{$year}";
    if ($fmt === 'xlsx') {
        $sheets = [[
            'title' => $apeGap === 'all' ? ($year . ' APE Roster') : 'APE Non-Submitters',
            'heading' => 'DepEd Regional Office I — ' . $year . ' APE: ' . (APE_GAP_LABELS[$apeGap] ?? 'Roster'),
            'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Active personnel only (archived staff excluded) · Confidential (RA 10173)',
            'headers' => $headers,
            'rows' => $expRows,
            'summary' => ['TOTAL', count($expRows) . ' active employee(s)', '', '', '', '', '', '', '', ''],
        ]];
        deliver_xlsx($slug . '.xlsx', $sheets);
    }
    deliver_csv($slug . '.csv', $headers, $expRows);
}

if ($page === 'export_summary' && $clinic) {
    $fmt = strtolower(query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
    $filteredAll = ape_list_filtered($db, $year, '', 'all', '', 'all');
    $roster = $filteredAll['rows'];
    [$month, $from, $before] = month_bounds();
    $monthVisitsList = visit_list($db, $from, $before, '');
    record_event($db, (int)$user['id'], 'export', $year, $fmt . '_clinic_summary');
    record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_summary', $year, null);

    $officeTotals = [];
    $totR = $totP = $totL = $totA = 0;
    foreach ($roster as $item) {
        $office = $item['office'];
        $officeTotals[$office] ??= ['roster' => 0, 'profiles' => 0, 'labs' => 0, 'assessed' => 0];
        $officeTotals[$office]['roster']++;
        $pIn = $item['profile_received_at'] !== null ? 1 : 0;
        $lIn = (int)$item['labs_received'] > 0 ? 1 : 0;
        $aIn = $item['assessed_at'] !== null ? 1 : 0;
        $officeTotals[$office]['profiles'] += $pIn;
        $officeTotals[$office]['labs'] += $lIn;
        $officeTotals[$office]['assessed'] += $aIn;
        $totR++;
        $totP += $pIn;
        $totL += $lIn;
        $totA += $aIn;
    }

    $services = [];
    foreach ($monthVisitsList as $v) {
        $services[$v['reason']] = ($services[$v['reason']] ?? 0) + 1;
    }
    arsort($services);

    if ($fmt === 'xlsx') {
        $officeSheetRows = [];
        foreach ($officeTotals as $office => $tot) {
            $pct = $tot['roster'] > 0 ? (int)round(100 * $tot['assessed'] / $tot['roster']) : 0;
            $officeSheetRows[] = [$office, $tot['roster'], $tot['profiles'], $tot['labs'], $tot['assessed'], max(0, $tot['roster'] - $tot['assessed']), $pct . '%'];
        }
        $totPct = $totR > 0 ? (int)round(100 * $totA / $totR) : 0;

        $serviceSheetRows = [];
        foreach ($services as $reason => $cnt) {
            $serviceSheetRows[] = [$reason, $cnt];
        }

        $nonSubRows = [];
        foreach ($roster as $item) {
            if (!empty($item['is_incomplete'])) {
                $nonSubRows[] = [
                    $item['employee_no'],
                    $item['full_name'],
                    $item['office'],
                    (string)($item['emp_parsed']['badge'] ?? ''),
                    $item['profile_received_at'] !== null ? 'Received' : 'Not submitted',
                    (int)$item['labs_received'] > 0 ? ((int)$item['labs_received'] . ' uploaded') : 'None',
                    (string)$item['missing_summary'],
                ];
            }
        }

        deliver_xlsx("deped_ro1_clinic_summary_{$year}_{$month}.xlsx", [
            [
                'title' => 'Office APE Compliance',
                'heading' => "DepEd Regional Office I — {$year} APE Compliance by Office",
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Active personnel only · Confidential (RA 10173)',
                'headers' => ['Office / Unit', 'Active Roster', 'Profiles Received', 'Labs Uploaded', 'Assessed', 'Remaining', 'Completion %'],
                'rows' => $officeSheetRows,
                'summary' => ['REGIONAL OFFICE TOTAL', $totR, $totP, $totL, $totA, max(0, $totR - $totA), $totPct . '%'],
            ],
            [
                'title' => 'Monthly Clinic Services',
                'heading' => 'DepEd Regional Office I — Monthly Clinic Services (' . $month . ')',
                'subtitle' => 'Recorded clinic visits from ' . $from . ' · Confidential (RA 10173)',
                'headers' => ['Reason / Service Category', 'Visits Recorded'],
                'rows' => $serviceSheetRows ?: [['No clinic visits recorded in ' . $month, 0]],
                'summary' => ['TOTAL VISITS', count($monthVisitsList)],
            ],
            [
                'title' => 'Not Yet Submitted',
                'heading' => "DepEd Regional Office I — {$year} APE Not Yet Submitted / Incomplete",
                'subtitle' => 'Active employees missing APE profile or laboratory report · As of ' . date('M j, Y'),
                'headers' => ['Employee ID', 'Full Name', 'Office / Unit', 'Employment Status', 'Health Profile', 'Lab Results', 'Missing Requirements'],
                'rows' => $nonSubRows,
                'summary' => ['TOTAL PENDING', count($nonSubRows) . ' active employee(s)', '', '', '', '', ''],
            ],
        ]);
    }

    $csvRows = [];
    foreach ($officeTotals as $office => $tot) {
        $pct = $tot['roster'] > 0 ? (int)round(100 * $tot['assessed'] / $tot['roster']) : 0;
        $csvRows[] = [
            'APE Office Summary (' . $year . ')',
            $office,
            (string)$tot['roster'],
            (string)$tot['profiles'],
            (string)$tot['labs'],
            (string)$tot['assessed'],
            $pct . '%',
        ];
    }
    foreach ($services as $reason => $cnt) {
        $csvRows[] = ['Monthly Clinic Service (' . $month . ')', $reason, (string)$cnt, '', '', '', ''];
    }
    deliver_csv("deped_ro1_clinic_summary_{$year}_{$month}.csv", [
        'Section', 'Office / Service', 'Personnel / Visits', 'Profiles Received', 'Labs Received', 'Assessed', 'Completion %',
    ], $csvRows);
}

if (($page === 'export_consults' || $page === 'print_consults') && $clinic) {
    $cFilter = in_array(query('status', 'active'), ['active', 'mine', 'urgent', 'escalated', 'waiting', 'resolved'], true)
        ? query('status', 'active') : 'active';
    $consultPrintQueue = clinic_consultation_queue($db, $user, $cFilter);
    if ($page === 'export_consults') {
        $fmt = strtolower(query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_consultations');
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_consults', 0, null);
        $headers = [
            'Case', 'Employee ID', 'Employee', 'Office', 'Reason', 'Linked Result', 'Value', 'Reference Range',
            'Measured Date', 'Priority', 'Red-Flag', 'Status', 'Assigned', 'Last Activity',
        ];
        $expRows = [];
        foreach ($consultPrintQueue as $item) {
            $expRows[] = [
                '#' . $item['id'],
                $item['employee_no'],
                $item['full_name'],
                $item['office'],
                consultation_reason_display($item),
                $item['source_kind'] !== 'general' ? $item['trigger_metric'] : '—',
                trim($item['trigger_value'] . ' ' . $item['trigger_unit']),
                $item['trigger_range'],
                $item['trigger_measured_at'] ?: '—',
                CONSULT_PRIORITY_LABELS[$item['priority']] ?? $item['priority'],
                !empty($item['red_flag_triggered']) ? 'Yes' : 'No',
                CONSULT_STATUS_LABELS[$item['status']] ?? $item['status'],
                $item['assigned_role'] === 'doctor' ? 'Doctor' : 'Nurse',
                $item['last_activity_at'],
            ];
        }
        if ($fmt === 'xlsx') {
            deliver_xlsx("deped_ro1_consultations_{$cFilter}_" . date('Ymd') . '.xlsx', [[
                'title' => 'Consultations Queue',
                'heading' => 'DepEd Regional Office I — Online Consultations & Triage Ledger',
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Filter: ' . ucfirst($cFilter) . ' · Confidential (RA 10173)',
                'headers' => $headers,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' consultation(s)', '', '', '', '', '', '', '', '', '', '', '', ''],
            ]]);
        }
        deliver_csv("deped_ro1_consultations_{$cFilter}.csv", $headers, $expRows);
    }
    record_access_audit($db, $user, $config, 'print_consults', 'consultations', 0, null);
}

if (($page === 'export_diagnostics' || $page === 'print_diagnostics') && $clinic) {
    $rawDiagCat = query('cat', 'laboratory');
    $diagCat = in_array($rawDiagCat, ['laboratory', 'ecg', 'xray', 'treatment'], true) ? $rawDiagCat : 'laboratory';
    $rawDiagPanel = query('panel');
    $diagPanel = in_array($rawDiagPanel, LAB_PANELS, true) ? $rawDiagPanel : '';
    $diagFrom = valid_date(query('from')) ? query('from') : '';
    $diagTo = valid_date(query('to')) ? query('to') : '';
    $rawDiagStatus = query('status', 'all');
    $diagStatus = in_array($rawDiagStatus, ['all', 'needs_review', 'reviewed'], true) ? $rawDiagStatus : 'all';
    $diagEmpId = max(0, (int)query('employee'));

    $diagPrintRows = [];
    if ($diagCat === 'laboratory') {
        $allLab = diagnostic_lab_rows($db, $diagEmpId ?: null, $search, $diagFrom, $diagTo);
        $diagPrintRows = $diagPanel !== ''
            ? array_values(array_filter($allLab, static fn(array $r): bool => $r['resolved_panel'] === $diagPanel))
            : $allLab;
    } elseif ($diagCat === 'ecg' || $diagCat === 'xray') {
        $diagPrintRows = diagnostic_reports_by_type($db, $diagCat, $diagEmpId ?: null, $search, $diagStatus, $diagFrom, $diagTo);
    } else {
        $diagPrintRows = diagnostic_treatments($db, $diagEmpId ?: null, $search, $diagFrom, $diagTo);
    }

    if ($page === 'export_diagnostics') {
        $fmt = strtolower(query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_diagnostics_' . $diagCat);
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_diagnostics', 0, $diagEmpId ?: null);

        if ($diagCat === 'laboratory') {
            $headers = ['Result Date', 'Employee ID', 'Employee Name', 'Office', 'Panel', 'Test / Analyte', 'Result', 'Unit', 'Reference Range', 'Laboratory', 'Remark'];
            $expRows = [];
            foreach ($diagPrintRows as $r) {
                $expRows[] = [
                    (string)($r['report_date'] ?: substr((string)$r['created_at'], 0, 10)),
                    (string)$r['employee_no'],
                    (string)$r['full_name'],
                    (string)$r['office'],
                    (string)$r['resolved_panel'],
                    (string)$r['test_name'],
                    (string)$r['result_value'],
                    (string)($r['unit'] ?? ''),
                    (string)($r['reference_range'] ?? ''),
                    (string)($r['laboratory'] ?? ''),
                    (string)($r['remark'] ?? ''),
                ];
            }
        } elseif ($diagCat === 'ecg' || $diagCat === 'xray') {
            $headers = ['Date', 'Employee ID', 'Employee Name', 'Office', 'Type', 'Facility', 'Review Status', 'Clinic Interpretation'];
            $expRows = [];
            foreach ($diagPrintRows as $r) {
                $expRows[] = [
                    (string)($r['report_date'] ?: substr((string)$r['created_at'], 0, 10)),
                    (string)$r['employee_no'],
                    (string)$r['full_name'],
                    (string)$r['office'],
                    strtoupper($diagCat),
                    (string)($r['laboratory'] ?? ''),
                    $r['review_status'] === 'reviewed' ? 'Approved' : ($r['review_status'] === 'returned' ? 'Returned' : 'Pending review'),
                    (string)($r['clinic_notes'] ?? ''),
                ];
            }
        } else {
            $headers = ['Visit Date', 'Employee ID', 'Employee Name', 'Office', 'Reason', 'Vitals', 'Assessment', 'Plan / Treatment', 'Disposition', 'Attending Staff'];
            $expRows = [];
            foreach ($diagPrintRows as $r) {
                $expRows[] = [
                    (string)$r['visit_date'],
                    (string)$r['employee_no'],
                    (string)$r['full_name'],
                    (string)$r['office'],
                    (string)$r['reason'],
                    vitals_label($r),
                    (string)($r['assessment'] ?? ''),
                    trim(implode(' · ', array_filter([(string)($r['plan'] ?? ''), (string)($r['treatment'] ?? '')]))),
                    (string)($r['disposition'] ?? ''),
                    (string)($r['provider_name'] ?? ''),
                ];
            }
        }
        $fname = "deped_ro1_{$diagCat}_records_" . date('Ymd');
        if ($fmt === 'xlsx') {
            deliver_xlsx($fname . '.xlsx', [[
                'title' => ucfirst($diagCat) . ' Records',
                'heading' => 'DepEd Regional Office I — ' . ucfirst($diagCat) . ' Clinical Register' . ($diagPanel !== '' ? ' (' . $diagPanel . ')' : ''),
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Confidential Medical Record (RA 10173)',
                'headers' => $headers,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' record(s)'],
            ]]);
        }
        deliver_csv($fname . '.csv', $headers, $expRows);
    }
    record_access_audit($db, $user, $config, 'print_diagnostics', 'diagnostics', 0, $diagEmpId ?: null);
}

if (($page === 'export_bp_rounds' || $page === 'print_bp_rounds') && $clinic) {
    $bpExportRows = rows($db, "SELECT vr.measured_date, vr.measured_time, e.employee_no, e.full_name,
            COALESCE(NULLIF(vr.office_at_reading, ''), e.office) AS office,
            vr.systolic, vr.diastolic, vr.pulse, vr.source_kind, vr.recorded_by_name
        FROM vital_readings vr
        JOIN employees e ON e.id = vr.employee_id
        ORDER BY vr.measured_date DESC, vr.id DESC LIMIT 500");
    if ($page === 'export_bp_rounds') {
        $fmt = strtolower(query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_bp_rounds');
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_bp_rounds', 0, null);
        $headers = ['Date', 'Time', 'Employee ID', 'Full Name', 'Office / Unit', 'Systolic (mmHg)', 'Diastolic (mmHg)', 'BP Reading', 'Pulse (bpm)', 'Classification', 'Recorded By', 'Source'];
        $expRows = [];
        foreach ($bpExportRows as $r) {
            $sys = (int)$r['systolic'];
            $dia = (int)$r['diastolic'];
            $cls = ($sys >= 140 || $dia >= 90) ? 'Elevated (>=140/90)' : (($sys >= 130 || $dia >= 85) ? 'Borderline' : 'Normal');
            $expRows[] = [
                (string)$r['measured_date'],
                (string)($r['measured_time'] ?: '—'),
                (string)$r['employee_no'],
                (string)$r['full_name'],
                (string)$r['office'],
                $sys,
                $dia,
                $sys . '/' . $dia . ' mmHg',
                !empty($r['pulse']) ? (int)$r['pulse'] : '—',
                $cls,
                (string)($r['recorded_by_name'] ?: 'Clinic Staff'),
                ($r['source_kind'] ?? '') === 'manual' ? 'Manual Entry' : 'Daily BP Rounds',
            ];
        }
        $fname = 'deped_ro1_daily_bp_rounds_' . date('Ymd');
        if ($fmt === 'xlsx') {
            deliver_xlsx($fname . '.xlsx', [[
                'title' => 'Daily BP Readings',
                'heading' => 'DepEd Regional Office I — Daily Blood Pressure Rounds Register',
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' · Confirmed clinic measurements · Confidential (RA 10173)',
                'headers' => $headers,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' reading(s)'],
            ]]);
        }
        deliver_csv($fname . '.csv', $headers, $expRows);
    }
    record_access_audit($db, $user, $config, 'print_bp_rounds', 'bp_rounds', 0, null);
}

if ($page === 'security' && $workspaceMode === 'employee' && $ownId !== null) {
    $myAccessLog = employee_record_access_log($db, $ownId, (int)$user['id'], 12);
}
if (($page === 'audit' || $page === 'export_audit') && $user['role'] === 'ict' && $workspaceMode === 'staff') {
    $rawRoleFilter = query('role');
    $rawCatFilter = query('category');
    $rawMailFilter = query('mail', 'all');
    $auditFilters = [
        'role' => in_array($rawRoleFilter, ['personnel', 'nurse', 'doctor', 'ict'], true) ? $rawRoleFilter : '',
        'category' => in_array($rawCatFilter, ['view', 'file', 'print', 'export'], true) ? $rawCatFilter : '',
        'from' => valid_date(query('from')) ? query('from') : '',
        'to' => valid_date(query('to')) ? query('to') : '',
        'q' => $search,
        'mail' => in_array($rawMailFilter, ['all', 'sent', 'failed', 'skipped_demo'], true) ? $rawMailFilter : 'all',
    ];
    if ($page === 'export_audit') {
        $fmt = strtolower(query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $auditExportRows = ict_audit_log_entries($db, $auditFilters, 1000);
        record_event($db, (int)$user['id'], 'export', 0, $fmt . '_audit_log');
        record_access_audit($db, $user, $config, 'export_' . $fmt, 'export_audit', 0, null);
        $headers = ['Log ID', 'Timestamp', 'Actor', 'Actor Email', 'Role', 'Activity', 'Resource Type', 'Resource ID', 'Subject Employee ID', 'Subject Office', 'IP Fingerprint'];
        $expRows = [];
        foreach ($auditExportRows as $ev) {
            $expRows[] = [
                (string)$ev['id'],
                $ev['created_at'],
                $ev['actor_name'],
                $ev['actor_email'],
                ROLE_LABELS[$ev['actor_role']] ?? $ev['actor_role'],
                $ev['action_label'],
                $ev['resource_kind'],
                (int)$ev['resource_id'] > 0 ? (string)(int)$ev['resource_id'] : '',
                (string)($ev['subject_employee_no'] ?? ''),
                (string)($ev['subject_office'] ?? ''),
                $ev['ip_fingerprint'],
            ];
        }
        if ($fmt === 'xlsx') {
            deliver_xlsx('deped_ro1_ra10173_audit_' . date('Ymd') . '.xlsx', [[
                'title' => 'RA 10173 Audit Log',
                'heading' => 'DepEd Regional Office I — RA 10173 Security & Record Access Audit Ledger',
                'subtitle' => 'Generated ' . date('M j, Y g:i A') . ' by ' . $user['display_name'] . ' (ICT Unit)',
                'headers' => $headers,
                'rows' => $expRows,
                'summary' => ['TOTAL', count($expRows) . ' event(s)'],
            ]]);
        }
        deliver_csv('deped_ro1_ra10173_audit_' . date('Ymd') . '.csv', $headers, $expRows);
    }
    $auditKpis = ict_audit_summary_kpis($db);
    $activeLockouts = ict_active_lockouts($db);
    $auditEntries = ict_audit_log_entries($db, $auditFilters, 150);
    $mailEntries = ict_mail_outbox_entries($db, $auditFilters['mail'], 50);
}
// Printable F010/F023/APE/Lab Result views render standalone HTML formatted for browser Print / Save as PDF.
if (str_starts_with($page, 'print_')) {
    require $app . '/screens/print.php';
    exit;
}
require $app . '/view.php';
