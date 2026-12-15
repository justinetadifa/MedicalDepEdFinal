<?php
declare(strict_types=1);

// Session token generation follows core/csrf.php in Hospital-Management-System.
// Copyright (c) 2026 Ahmed Senan Al-Aini. MIT, see reference/UPSTREAM-LICENSE.txt.

/**
 * Session security, CSRF protection, request input, and HTML escaping helpers.
 */

/** Return the active session's 64-character hex CSRF token, creating one if absent. */
function csrf_token(): string
{
    return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}

/** Render a hidden HTML input carrying the active CSRF token. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/**
 * Validate the submitted CSRF token using constant-time comparison.
 *
 * Called in public/index.php for every POST action before any controller executes.
 * Returns JSON HTTP 403 for asynchronous upload endpoints and HTML HTTP 403 for
 * standard form submissions.
 */
function check_csrf(): void
{
    if (!hash_equals(csrf_token(), post('csrf_token'))) {
        $action = post('action');
        // Handle rapid double-submission on sign-in or OTP verification after sign_in() rotated the token.
        if (isset($_SESSION['account_id']) && in_array($action, ['signin', 'verify_code', 'send_code', 'request_code'], true)) {
            redirect('welcome');
        }
        // Return structured JSON for XHR batch/BP upload clients instead of an HTML error page.
        if ($action === 'upload_batch_item' || ($action === 'bp_scan_upload' && post('response_mode') === 'json')) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'status' => 'error', 'message' => 'Your session refreshed. Reload the page and try uploading again.']);
            exit;
        }
        if (function_exists('problem')) {
            problem(403, 'This form expired or was already submitted. Return to the portal and open the form again.');
        }
        http_response_code(403);
        exit('The form expired. Return to the application and open the form again.');
    }
}

/**
 * Establish an authenticated session after credential or OTP verification.
 *
 * Regenerates the session ID to prevent session fixation, pins the account's
 * current session_version (so password changes or remote revocations invalidate
 * stale sessions), and stamps activity/creation timestamps for idle & absolute expiry.
 */
function sign_in(array $user): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $now = time();
    $_SESSION = [
        'account_id' => (int)$user['id'],
        'session_version' => max(1, (int)($user['session_version'] ?? 1)),
        'csrf_token' => bin2hex(random_bytes(32)),
        'signed_in_at' => $now,
        'last_activity' => $now,
        'ua_hash' => substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16),
    ];
}

/** Return the raw client IP string normalized for local/proxy requests. */
function request_client_ip(): string
{
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return $remote !== '' ? $remote : '127.0.0.1';
}

/**
 * Compute a privacy-preserving 64-char SHA-256 fingerprint of a client IP so raw IPs
 * are not persisted in plaintext inside audit or lockout tables.
 */
function client_ip_hash(array $config = [], ?string $ipOverride = null): string
{
    $ip = $ipOverride !== null && trim($ipOverride) !== '' ? trim($ipOverride) : request_client_ip();
    $salt = (string)($config['storage_encryption_key'] ?? '');
    if ($salt === '') {
        $salt = (string)($config['db_name'] ?? 'deped_medical_v2') . '|' . (string)($config['storage_dir'] ?? __DIR__);
    }
    return hash_hmac('sha256', $ip, $salt);
}

/**
 * Check whether the current authenticated session exceeded its idle or absolute timeout.
 * Returns 'idle', 'absolute', or null when the session is still fresh.
 */
function session_expiry_reason(array $config, ?int $now = null): ?string
{
    if (!isset($_SESSION['account_id'])) {
        return null;
    }
    $ts = $now ?? time();
    $idleLimit = max(5, (int)($config['session_idle_minutes'] ?? 30)) * 60;
    $absLimit = max(1, (int)($config['session_absolute_hours'] ?? 12)) * 3600;
    $lastAct = (int)($_SESSION['last_activity'] ?? 0);
    $signedAt = (int)($_SESSION['signed_in_at'] ?? 0);

    if ($lastAct > 0 && ($ts - $lastAct) > $idleLimit) {
        return 'idle';
    }
    if ($signedAt > 0 && ($ts - $signedAt) > $absLimit) {
        return 'absolute';
    }
    return null;
}

/** Clear all session state and rotate session ID safely upon timeout, revocation, or logout. */
function reset_unauthenticated_session(): void
{
    $_SESSION = ['csrf_token' => bin2hex(random_bytes(32))];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/** Escape untrusted text safely for HTML body and attribute contexts. */
function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Read and trim a scalar POST parameter, returning empty string if missing or non-string. */
function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Read and trim a scalar GET query parameter with an optional fallback value. */
function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** Perform a Post/Redirect/Get (HTTP 303) redirect to an internal portal page route. */
function redirect(string $page, array $values = []): never
{
    header('Location: ?' . http_build_query(['page' => $page] + $values), true, 303);
    exit;
}

/** Store a one-time status banner message in the session for display after redirect. */
function flash(string $message, string $tone = 'notice'): void
{
    $_SESSION['flash'] = [$message, $tone];
}

/** Format an ISO YYYY-MM-DD date string into a readable day-month-year label. */
function display_date(string $iso): string
{
    return (new DateTimeImmutable($iso))->format('d M Y');
}

/** Verify that a string is a valid calendar date in exact YYYY-MM-DD format. */
function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}
