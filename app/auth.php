<?php
declare(strict_types=1);

/**
 * Authentication, role/workspace resolution, 6-digit email OTP verification,
 * password policy enforcement, and DepEd RO I office/employment classification helpers.
 */

// --- 1. Roles, Employment Classifications & Official DepEd RO I Offices ---

const DEMO_DOMAIN = 'example.test';
const PRIVACY_NOTICE_VERSION = '2026-RA10173-v1';

/** Return true when the signed-in account has not yet accepted the active RA 10173 privacy notice version. */
function account_needs_privacy_consent(array $account): bool
{
    return empty($account['privacy_consent_at'])
        || (string)($account['privacy_consent_version'] ?? '') !== PRIVACY_NOTICE_VERSION;
}
// All portal users are DepEd employees; operational workspace privileges are assigned by ICT.
const ROLE_LABELS = [
    'personnel' => 'DepEd Employee',
    'nurse' => 'Clinic Nurse',
    'doctor' => 'Clinic Doctor',
    'ict' => 'ICT Admin',
];

const ASSIGNABLE_ROLES = [
    'personnel' => 'DepEd Employee (standard)',
    'nurse' => 'DepEd Employee + Clinic Nurse access',
    'doctor' => 'DepEd Employee + Clinic Doctor access',
    'ict' => 'DepEd Employee + ICT Admin access',
];

const REGISTRATION_ROLES = [
    'personnel' => 'DepEd Employee',
];

const STAFF_OFFICES = [];

// Allowed sex selections (drives Sir / Ma'am honorific and employee record).
const REGISTRATION_SEX_OPTIONS = [
    'Male' => 'Male',
    'Female' => 'Female',
];

// Canonical DepEd RO I employment classification hierarchy managed by ICT.
const EMPLOYMENT_CATEGORIES = [
    'permanent' => 'Permanent',
    'non_plantilla' => 'Non-Plantilla',
];

const NON_PLANTILLA_SUBTYPES = [
    'cos' => 'Contract of Service (COS)',
    'jo' => 'Job Order (JO)',
];

// Legacy fallback constant retained only for backward compatibility with older scripts.
// ICT provisioning and resets now generate unique cryptographic temporary passwords via generate_temp_password().
const DEFAULT_GENERAL_PASSWORD = 'DepEdRO1@2026';

/**
 * Generate a unique, cryptographically secure, human-readable temporary password
 * (e.g., "Dep-7K4m-9R2x") that avoids ambiguous characters (0/O, 1/l/I) and always
 * satisfies validate_new_password() (>= 8 chars, uppercase, lowercase, digit).
 */
function generate_temp_password(): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $pool = $upper . $lower . $digits;

    $pick = static fn(string $chars): string => $chars[random_int(0, strlen($chars) - 1)];
    $chars = [
        $pick($upper),
        $pick($upper),
        $pick($lower),
        $pick($lower),
        $pick($digits),
        $pick($digits),
        $pick($pool),
        $pick($pool),
    ];
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return 'Dep-' . implode('', array_slice($chars, 0, 4)) . '-' . implode('', array_slice($chars, 4, 4));
}

/**
 * Atomically increment accounts.session_version so all other active browser/device sessions
 * for this account are immediately invalidated on their next request.
 */
function bump_account_session_version(PDO $db, int $accountId): int
{
    try {
        execute($db, 'UPDATE accounts SET session_version = session_version + 1 WHERE id = ?', [$accountId]);
        $r = row($db, 'SELECT session_version FROM accounts WHERE id = ?', [$accountId]);
        return max(1, (int)($r['session_version'] ?? 1));
    } catch (PDOException) {
        // Graceful fallback if running against a pre-migration legacy database.
        return 1;
    }
}

/**
 * Resolve a canonical employment status label from ICT category + optional Non-Plantilla subtype.
 * Returns null if the submitted values are invalid.
 */
function resolve_employment_status(string $category, string $subtype = ''): ?string
{
    $cat = strtolower(trim($category));
    if ($cat === 'permanent') {
        return 'Permanent';
    }
    if ($cat === 'non_plantilla') {
        $sub = strtolower(trim($subtype));
        if (isset(NON_PLANTILLA_SUBTYPES[$sub])) {
            return 'Non-Plantilla – ' . NON_PLANTILLA_SUBTYPES[$sub];
        }
        return null;
    }
    return null;
}

/** Parse a stored employment_status string into normalized category + subtype keys for filters and forms. */
function parse_employment_status(string $status): array
{
    $norm = strtolower(trim($status));
    if (str_contains($norm, 'job order') || preg_match('/\bjo\b/', $norm) === 1) {
        return ['category' => 'non_plantilla', 'subtype' => 'jo', 'key' => 'jo', 'badge' => 'Non-Plantilla · JO', 'label' => 'Non-Plantilla – Job Order (JO)'];
    }
    if (str_contains($norm, 'contract of service') || preg_match('/\bcos\b/', $norm) === 1 || str_contains($norm, 'non-plantilla')) {
        return ['category' => 'non_plantilla', 'subtype' => 'cos', 'key' => 'cos', 'badge' => 'Non-Plantilla · COS', 'label' => 'Non-Plantilla – Contract of Service (COS)'];
    }
    if ($norm === 'permanent' || str_contains($norm, 'plantilla')) {
        return ['category' => 'permanent', 'subtype' => '', 'key' => 'permanent', 'badge' => 'Permanent', 'label' => 'Permanent'];
    }
    return ['category' => '', 'subtype' => '', 'key' => 'other', 'badge' => $status !== '' ? $status : 'Unclassified', 'label' => $status !== '' ? $status : 'Unclassified'];
}

// Exact 21 DepEd Regional Office I designated offices allowed for DepEd employee accounts.
const DEPED_OFFICES = [
    'Administrative Division',
    'Admin – Asset Management',
    'Admin – Cash Section',
    'Admin – General Services Unit',
    'Admin – Payroll Services Unit',
    'Admin – Procurement Unit',
    'Admin – Records Section',
    'Curriculum & Learning Management Division (CLMD)',
    'CLMD – Learning Resource Management Section (LRMS)',
    'CLMD – National Educations Academy of the Philippines (NEAP-R1)',
    'Education Support Services Division (ESSD)',
    'Field Technical Assistance Division (FTAD)',
    'Finance Division',
    'Human Resources Development Division (HRDD)',
    'Office of the Assistant Regional Director',
    'Office of the Regional Director',
    'ORD – ICT Unit',
    'ORD – Legal Unit',
    'ORD – Public Affairs Unit (PAU)',
    'Policy Planning and Research Division (PPRD)',
    'Quality Assurance Division (QAD)',
];

// --- 2. Legacy Self-Registration Helpers (Self-Registration Currently Disabled in app/signin.php) ---

/**
 * Validate or assign the designated office strictly on the server.
 * Note: Public self-registration is blocked in app/signin.php; this helper is retained
 * for backwards compatibility with earlier registration flows.
 */
function resolve_registration_office(string $role, string $submittedOffice): ?string
{
    if (isset(STAFF_OFFICES[$role])) {
        return STAFF_OFFICES[$role];
    }
    if ($role === 'personnel' && in_array($submittedOffice, DEPED_OFFICES, true)) {
        return $submittedOffice;
    }
    return null;
}

/** Format first, middle, and last name cleanly into a single ALL CAPS display name. */
function registration_full_name(string $firstName, string $middleName, string $lastName): string
{
    $parts = array_values(array_filter(
        array_map(static fn(string $p): string => mb_strtoupper(trim($p), 'UTF-8'), [$firstName, $middleName, $lastName]),
        static fn(string $p): bool => $p !== ''
    ));
    return mb_substr(implode(' ', $parts), 0, 120, 'UTF-8');
}

/**
 * Build the personalized greeting label using the user's FIRST name (in ALL CAPS) and sex honorific:
 * - Male   -> "Sir JUAN"
 * - Female -> "Ma'am MARIA"
 */
function registration_greeting_name(string $firstName, string $sex = ''): string
{
    $clean = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $firstName) ?? ''), 'UTF-8');
    if ($clean === '') {
        return 'there';
    }
    $prefix = match (strtolower(trim($sex))) {
        'male' => 'Sir ',
        'female' => "Ma'am ",
        default => '',
    };
    return $prefix . $clean;
}

/**
 * Resolve a DepEd email submitted during registration while enforcing existing role authorization:
 * - 'ict' and 'clinic' NEVER self-escalate privileges; the email must already have an active
 *   authorized account with the matching role ('ict' or 'nurse'/'doctor').
 * - 'personnel' uses an existing personnel account if present, or creates a new scoped employee
 *   and personnel account linked to the validated designated office.
 *
 * Returns ['ok' => true, 'email' => string] or ['ok' => false, 'error' => string].
 */
function resolve_registration_account(PDO $db, array $config, array $reg, string $email): array
{
    if (!allowed_email($config, $email)) {
        $hint = '@' . implode(' or @', $config['email_domains']);
        return ['ok' => false, 'error' => "Enter a valid DepEd email ending in {$hint}."];
    }

    $role = $reg['role'] ?? '';
    $existing = row($db, 'SELECT * FROM accounts WHERE email = ?', [$email]);

    if ($role === 'ict' || $role === 'clinic') {
        $allowedRoles = $role === 'ict' ? ['ict'] : ['nurse', 'doctor'];
        // In local demo_mode, map seeded practice staff usernames (ict / nurse / doctor @deped.gov.ph)
        // to their authorized demo staff account while strictly blocking unauthorized emails.
        $resolvedEmail = $email;
        if (!$existing && $config['demo_mode'] && str_contains($email, '@')) {
            $localPart = explode('@', $email, 2)[0];
            $demoMatch = row($db, 'SELECT * FROM accounts WHERE email = ?', [$localPart . '@' . DEMO_DOMAIN]);
            if ($demoMatch && (int)$demoMatch['enabled'] && in_array($demoMatch['role'], $allowedRoles, true)) {
                $existing = $demoMatch;
                $resolvedEmail = (string)$demoMatch['email'];
            }
        }
        if (!$existing || !(int)$existing['enabled'] || !in_array($existing['role'], $allowedRoles, true)) {
            $workspace = $role === 'ict' ? 'ICT' : 'Clinic';
            $demoTip = $config['demo_mode']
                ? ($role === 'ict' ? ' In practice mode, enter ict.' : ' In practice mode, enter nurse or doctor.')
                : '';
            return [
                'ok' => false,
                'error' => "{$workspace} workspace access requires an authorized {$workspace} account provisioned by ICT.{$demoTip}",
            ];
        }
        return ['ok' => true, 'email' => $resolvedEmail];
    }

    if ($role !== 'personnel') {
        return ['ok' => false, 'error' => 'Choose a valid DepEd role before verifying your email.'];
    }

    // Re-validate office server-side before writing anything to the database.
    $office = resolve_registration_office('personnel', (string)($reg['office'] ?? ''));
    if ($office === null) {
        return ['ok' => false, 'error' => 'Select a valid designated office before continuing.'];
    }

    if ($existing) {
        if (!(int)$existing['enabled']) {
            return ['ok' => false, 'error' => 'This account is currently disabled. Contact the ICT Unit for assistance.'];
        }
        if ($existing['role'] !== 'personnel') {
            return ['ok' => false, 'error' => 'That email is already registered to a staff workspace. Use Sign in instead.'];
        }
        // Keep existing employee office (and sex if provided) updated to the validated selection.
        if (!empty($existing['employee_id'])) {
            $regSex = isset(REGISTRATION_SEX_OPTIONS[$reg['sex'] ?? '']) ? (string)$reg['sex'] : '';
            if ($regSex !== '') {
                execute($db, 'UPDATE employees SET office = ?, sex = ? WHERE id = ?', [$office, $regSex, (int)$existing['employee_id']]);
            } else {
                execute($db, 'UPDATE employees SET office = ? WHERE id = ?', [$office, (int)$existing['employee_id']]);
            }
        }
        return ['ok' => true, 'email' => $email];
    }

    // Provision a new scoped DepEd employee record + personnel account atomically.
    $db->beginTransaction();
    try {
        $prefix = $config['demo_mode'] ? 'DEMO-' : 'EMP-';
        $employeeNo = '';
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = $prefix . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            if (!row($db, 'SELECT id FROM employees WHERE employee_no = ?', [$candidate])) {
                $employeeNo = $candidate;
                break;
            }
        }
        if ($employeeNo === '') {
            $employeeNo = $prefix . strtoupper(bin2hex(random_bytes(3)));
        }
        $regSex = isset(REGISTRATION_SEX_OPTIONS[$reg['sex'] ?? '']) ? (string)$reg['sex'] : '';
        execute(
            $db,
            'INSERT INTO employees (employee_no, full_name, office, sex, employment_status) VALUES (?, ?, ?, ?, ?)',
            [$employeeNo, $reg['full_name'], $office, $regSex, 'Active']
        );
        $employeeId = (int)$db->lastInsertId();
        execute(
            $db,
            "INSERT INTO accounts (email, display_name, role, employee_id, enabled) VALUES (?, ?, 'personnel', ?, 1)",
            [$email, $reg['full_name'], $employeeId]
        );
        $db->commit();
        return ['ok' => true, 'email' => $email];
    } catch (Throwable $error) {
        $db->rollBack();
        return ['ok' => false, 'error' => 'Your account could not be prepared right now. Please try again.'];
    }
}

// --- 3. Email Domain Validation & Workspace Mode Resolution ---

/** Verify email syntax and enforce allowed institutional domains (with example.test allowed only in demo_mode). */
function allowed_email(array $config, string $email): bool
{
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $domain = substr(strrchr($email, '@'), 1);
    // In demo_mode, accept configured DepEd domains (e.g. deped.gov.ph) as well as seeded @example.test practice accounts.
    return $config['demo_mode']
        ? ($domain === DEMO_DOMAIN || in_array($domain, $config['email_domains'], true))
        : ($domain !== DEMO_DOMAIN && in_array($domain, $config['email_domains'], true));
}

/** Return true when the account holds clinic privileges (doctor or nurse). */
function is_clinic(array $account): bool
{
    return in_array($account['role'], ['doctor', 'nurse'], true);
}

/** Return true when an account with assigned staff privileges is also linked to a DepEd employee record. */
function can_switch_workspace(array $account): bool
{
    return $account['role'] !== 'personnel' && !empty($account['employee_id']);
}

/**
 * Determine active workspace view ('employee' vs 'staff').
 * Designated Clinic or ICT employees default to their operational workspace ('staff') and can
 * switch to their personal 'employee' ("My health") workspace when linked to an employee record.
 */
function active_workspace(array $account): string
{
    if ($account['role'] === 'personnel') {
        return 'employee';
    }
    if (can_switch_workspace($account) && ($_SESSION['workspace_mode'] ?? 'staff') === 'employee') {
        return 'employee';
    }
    return 'staff';
}

/** Return the landing page route for the account's current workspace mode and role. */
function home_page(array $account): string
{
    if (active_workspace($account) === 'employee') {
        return 'health';
    }
    return match ($account['role']) {
        'personnel' => 'health',
        'ict' => 'accounts',
        default => 'clinic',
    };
}

// --- 4. Email OTP Issuance & Verification ---

/**
 * Generate and store a hashed 6-digit login code valid for 5 minutes (up to 5 attempts).
 *
 * Uses a FOR UPDATE row lock to enforce the per-account resend cooldown (45s in production,
 * 3s in demo_mode). In demo_mode the code is stored in the session for local testing;
 * otherwise it is sent via PHP mail() and immediately invalidated if delivery fails.
 */
function request_code(PDO $db, array $config, string $email): void
{
    if (($_SESSION['otp_email'] ?? '') !== $email) {
        unset($_SESSION['demo_code']);
    }
    $_SESSION['otp_email'] = $email;
    if (!allowed_email($config, $email)) {
        return;
    }
    $now = time();
    $db->beginTransaction();
    try {
        // Lock the account row while checking cooldown and rotating the OTP hash.
        $account = row($db, 'SELECT id FROM accounts WHERE email = ? AND enabled = 1 FOR UPDATE', [$email]);
        if (!$account) {
            $db->commit();
            return;
        }
        $active = row($db, 'SELECT requested_at FROM login_codes WHERE account_id = ?', [$account['id']]);
        if ($active && (int)$active['requested_at'] + ($config['demo_mode'] ? 3 : 45) > $now) {
            $db->commit();
            return;
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($code, PASSWORD_DEFAULT);
        if ($active) {
            execute($db, 'UPDATE login_codes SET code_hash = ?, requested_at = ?, expires_at = ?, attempts = 0 WHERE account_id = ?',
                [$hash, $now, $now + 300, $account['id']]);
        } else {
            execute($db, 'INSERT INTO login_codes (account_id, code_hash, requested_at, expires_at) VALUES (?, ?, ?, ?)',
                [$account['id'], $hash, $now, $now + 300]);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    if ($config['demo_mode']) {
        $_SESSION['demo_code'] = $code;
        return;
    }
    $otpBody = "Your DepEd Employee Health Portal sign-in code is {$code}.\r\n"
        . "This single-use code expires in 5 minutes.\r\n\r\n"
        . "If you did not request this code, you can ignore this email.\r\n";
    if (function_exists('portal_send_mail')) {
        $mailResult = portal_send_mail($db, $config, $email, 'DepEd Employee Health sign-in code', $otpBody, 'login_otp');
        $accepted = !empty($mailResult['ok']);
    } else {
        $sender = (string)($config['mail_from'] ?? '');
        $accepted = filter_var($sender, FILTER_VALIDATE_EMAIL) && @mail(
            $email,
            'DepEd Employee Health sign-in code',
            $otpBody,
            ['From' => $sender, 'Content-Type' => 'text/plain; charset=UTF-8']
        );
    }
    if (!$accepted) {
        // Invalidate the stored code immediately if the mail relay rejects delivery.
        execute($db, 'UPDATE login_codes SET expires_at = 0 WHERE account_id = ? AND code_hash = ?', [$account['id'], $hash]);
        error_log('DepEd sign-in mail was not accepted. Check SMTP/mail configuration in app/config.local.php.');
    }
}

/**
 * Verify a submitted 6-digit OTP against login_codes and start an authenticated session.
 *
 * Consumes the code atomically inside a transaction so concurrent verification attempts
 * cannot reuse the same OTP or bypass the 5-attempt cap.
 */
function verify_code(PDO $db, array $config, string $code): ?array
{
    $email = $_SESSION['otp_email'] ?? '';
    if (!allowed_email($config, $email) || !preg_match('/\A[0-9]{6}\z/', $code)) {
        return null;
    }
    $db->beginTransaction();
    try {
        $account = row($db, 'SELECT * FROM accounts WHERE email = ? AND enabled = 1 FOR UPDATE', [$email]);
        $saved = $account ? row($db, 'SELECT * FROM login_codes WHERE account_id = ?', [$account['id']]) : null;
        if (!$saved || (int)$saved['expires_at'] <= time() || (int)$saved['attempts'] >= 5) {
            $db->commit();
            return null;
        }
        if (!password_verify($code, $saved['code_hash'])) {
            execute($db, 'UPDATE login_codes SET attempts = attempts + 1 WHERE account_id = ?', [$account['id']]);
            $db->commit();
            return null;
        }
        execute($db, 'UPDATE login_codes SET expires_at = 0 WHERE account_id = ?', [$account['id']]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    sign_in($account);
    return $account;
}

/**
 * Verify a 6-digit registration OTP without discarding the active registration session yet,
 * so the user can proceed to the Create a Password step before finalizing sign-in.
 */
function verify_registration_code(PDO $db, array $config, string $code): ?array
{
    $email = $_SESSION['otp_email'] ?? '';
    if (!allowed_email($config, $email) || !preg_match('/\A[0-9]{6}\z/', $code)) {
        return null;
    }
    $db->beginTransaction();
    try {
        $account = row($db, 'SELECT * FROM accounts WHERE email = ? AND enabled = 1 FOR UPDATE', [$email]);
        $saved = $account ? row($db, 'SELECT * FROM login_codes WHERE account_id = ?', [$account['id']]) : null;
        if (!$saved || (int)$saved['expires_at'] <= time() || (int)$saved['attempts'] >= 5) {
            $db->commit();
            return null;
        }
        if (!password_verify($code, $saved['code_hash'])) {
            execute($db, 'UPDATE login_codes SET attempts = attempts + 1 WHERE account_id = ?', [$account['id']]);
            $db->commit();
            return null;
        }
        execute($db, 'UPDATE login_codes SET expires_at = 0 WHERE account_id = ?', [$account['id']]);
        $db->commit();
        return $account;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

// --- 5. Password Policy, Login Verification & Email Normalization ---

/**
 * Validate password complexity rules enforced across password setup and ICT provisioning:
 * - At least 8 characters (max 128)
 * - At least 1 uppercase letter (A-Z) and 1 digit (0-9)
 * Returns an error message string, or null when valid.
 */
function validate_new_password(string $password, string $confirm): ?string
{
    if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must be at least 8 characters and include at least 1 uppercase letter and 1 number.';
    }
    if (strlen($password) > 128) {
        return 'Choose a password of 128 characters or fewer.';
    }
    if (!hash_equals($password, $confirm)) {
        return 'Passwords do not match. Re-enter and confirm your password.';
    }
    return null;
}

/**
 * Normalize a DepEd sign-in identifier into an email address.
 * Accepts either a bare username prefix or a full/pasted email (automatically collapsing
 * redundant @deped.gov.ph suffixes). In demo_mode, a bare username falls back to @example.test
 * if no @deped.gov.ph account matches.
 */
function normalize_signin_email(PDO $db, array $config, string $rawInput): string
{
    $clean = strtolower(trim($rawInput));
    if ($clean === '') {
        return '';
    }
    $domain = strtolower(registration_email_domain($config));
    // Collapse redundant @deped.gov.ph suffixes if typed or pasted next to the domain badge.
    $deduped = rtrim((string)preg_replace('/(?:\s*@' . preg_quote($domain, '/') . ')+$/i', '', $clean), "@ \t\r\n");
    if ($deduped === '') {
        return '';
    }
    if (str_contains($deduped, '@')) {
        return substr($deduped, 0, 190);
    }
    $primary = substr($deduped . '@' . $domain, 0, 190);
    if ($config['demo_mode']) {
        if (row($db, 'SELECT id FROM accounts WHERE email = ? LIMIT 1', [$primary])) {
            return $primary;
        }
        $demoCandidate = substr($deduped . '@' . DEMO_DOMAIN, 0, 190);
        if (row($db, 'SELECT id FROM accounts WHERE email = ? LIMIT 1', [$demoCandidate])) {
            return $demoCandidate;
        }
    }
    return $primary;
}

/**
 * Check whether an entered email belongs to an active provisioned account.
 * Returns ['status' => 'active'|'disabled'|'not_found', 'account' => ?array].
 */
function signin_account_lookup(PDO $db, string $email): array
{
    $account = row($db, 'SELECT * FROM accounts WHERE email = ? LIMIT 1', [$email]);
    if (!$account) {
        return ['status' => 'not_found', 'account' => null];
    }
    if (!(int)$account['enabled']) {
        return ['status' => 'disabled', 'account' => $account];
    }
    return ['status' => 'active', 'account' => $account];
}

/** Populate personalized Welcome splash session greeting metadata right after sign-in. */
function prepare_welcome_session(PDO $db, array $account): void
{
    $firstName = '';
    $sex = '';
    if (!empty($account['employee_id'])) {
        $emp = row($db, 'SELECT full_name, sex FROM employees WHERE id = ?', [(int)$account['employee_id']]);
        if ($emp) {
            $firstName = explode(' ', trim((string)$emp['full_name']))[0] ?: '';
            $sex = (string)($emp['sex'] ?? '');
        }
    }
    if ($firstName === '') {
        $firstName = explode(' ', trim((string)$account['display_name']))[0] ?: 'there';
    }
    $_SESSION['welcome_first_name'] = $firstName;
    $_SESSION['welcome_greeting'] = registration_greeting_name($firstName, $sex);
}

/**
 * Return remaining lockout seconds if an email hit 5 failed password attempts within 10 minutes
 * from the current IP, or 12 failed attempts across rotating IPs.
 *
 * Checks persistent MariaDB `login_attempts` first (immune to cookie/session clearing) when `$db`
 * is provided, and falls back cleanly to the session mirror for single-argument callers.
 */
function password_login_cooldown(string $email, ?PDO $db = null, array $config = [], ?string $ipOverride = null): int
{
    $key = strtolower(trim($email));
    if ($key === '') {
        return 0;
    }
    $now = time();
    $dbRemaining = 0;

    if ($db !== null) {
        $ipHash = client_ip_hash($config, $ipOverride);
        try {
            $rec = row(
                $db,
                'SELECT fail_count, first_fail_at, locked_until FROM login_attempts WHERE email = ? AND ip_hash = ?',
                [$key, $ipHash]
            );
            if ($rec) {
                $rem = (int)$rec['locked_until'] - $now;
                if ($rem > 0) {
                    $dbRemaining = max($dbRemaining, $rem);
                } elseif ((int)$rec['first_fail_at'] + 600 < $now) {
                    execute($db, 'DELETE FROM login_attempts WHERE email = ? AND ip_hash = ?', [$key, $ipHash]);
                }
            }
            // Cross-IP distributed brute-force guard for the same account within the active 10-minute window.
            $agg = row(
                $db,
                'SELECT SUM(fail_count) AS total_fails, MAX(locked_until) AS max_lock
                 FROM login_attempts WHERE email = ? AND first_fail_at >= ?',
                [$key, $now - 600]
            );
            if ($agg && (int)($agg['total_fails'] ?? 0) >= 12) {
                $remGlobal = (int)($agg['max_lock'] ?? 0) - $now;
                if ($remGlobal > 0) {
                    $dbRemaining = max($dbRemaining, $remGlobal);
                }
            }
        } catch (PDOException) {
            // Fall through to session mirror if login_attempts table has not been migrated yet.
        }
    }

    $sessRemaining = 0;
    $entry = $_SESSION['pw_fail'][$key] ?? null;
    if (is_array($entry)) {
        $rem = (int)($entry['locked_until'] ?? 0) - $now;
        if ($rem > 0) {
            $sessRemaining = $rem;
        } elseif ((int)($entry['first_at'] ?? 0) + 600 < $now) {
            unset($_SESSION['pw_fail'][$key]);
        }
    }
    return max($dbRemaining, $sessRemaining);
}

/**
 * Authenticate an active DepEd account using its saved password hash, with persistent
 * MariaDB rate-limiting (5 failed attempts in 10 minutes -> 15-minute cooldown; 12 across
 * rotating IPs -> global account cooldown) so clearing cookies cannot bypass throttling.
 * Returns the signed-in account row on success, or null when credentials are invalid.
 */
function verify_password_login(PDO $db, array $config, string $email, string $password, ?string $ipOverride = null): ?array
{
    $key = strtolower(trim($email));
    if (password_login_cooldown($key, $db, $config, $ipOverride) > 0) {
        return null;
    }
    if (!allowed_email($config, $email) || $password === '' || strlen($password) > 128) {
        return null;
    }
    $account = row($db, 'SELECT * FROM accounts WHERE email = ? AND enabled = 1', [$email]);
    $hash = is_array($account) ? (string)($account['password_hash'] ?? '') : '';
    $ipHash = client_ip_hash($config, $ipOverride);

    if (!$account || $hash === '' || !password_verify($password, $hash)) {
        $now = time();
        $cooldownSecs = 900; // 15-minute lockout after 5 consecutive failures.

        // Record failure persistently in MariaDB so clearing cookies cannot evade lockout.
        try {
            $existing = row(
                $db,
                'SELECT fail_count, first_fail_at, locked_until FROM login_attempts WHERE email = ? AND ip_hash = ?',
                [$key, $ipHash]
            );
            if ($existing && ((int)$existing['first_fail_at'] + 600 >= $now)) {
                $newCount = (int)$existing['fail_count'] + 1;
                $firstAt = (int)$existing['first_fail_at'];
            } else {
                $newCount = 1;
                $firstAt = $now;
            }
            $lockedUntil = $newCount >= 5 ? ($now + $cooldownSecs) : 0;
            // Also check global count across IPs for this email to set a lock on the 12th cross-IP failure.
            if ($lockedUntil === 0) {
                $agg = row(
                    $db,
                    'SELECT SUM(fail_count) AS total_fails FROM login_attempts WHERE email = ? AND first_fail_at >= ? AND ip_hash <> ?',
                    [$key, $now - 600, $ipHash]
                );
                if (((int)($agg['total_fails'] ?? 0) + $newCount) >= 12) {
                    $lockedUntil = $now + $cooldownSecs;
                }
            }
            execute(
                $db,
                'INSERT INTO login_attempts (email, ip_hash, fail_count, first_fail_at, locked_until)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE fail_count = VALUES(fail_count), first_fail_at = VALUES(first_fail_at), locked_until = VALUES(locked_until)',
                [$key, $ipHash, $newCount, $firstAt, $lockedUntil]
            );
        } catch (PDOException) {
        }

        // Mirror into $_SESSION for single-argument legacy callers.
        $entry = $_SESSION['pw_fail'][$key] ?? ['count' => 0, 'first_at' => $now, 'locked_until' => 0];
        if ((int)$entry['first_at'] + 600 < $now) {
            $entry = ['count' => 0, 'first_at' => $now, 'locked_until' => 0];
        }
        $entry['count'] = (int)$entry['count'] + 1;
        if ($entry['count'] >= 5) {
            $entry['locked_until'] = $now + $cooldownSecs;
        }
        $_SESSION['pw_fail'][$key] = $entry;
        return null;
    }

    // Clear throttling state on successful authentication.
    unset($_SESSION['pw_fail'][$key]);
    try {
        execute($db, 'DELETE FROM login_attempts WHERE email = ? AND ip_hash = ?', [$key, $ipHash]);
    } catch (PDOException) {
    }
    sign_in($account);
    return $account;
}

/**
 * Persist a bcrypt/argon2 password hash on an existing account, update must_change_password,
 * and increment session_version so all other active sessions are immediately signed out.
 * Returns the updated session_version.
 */
function save_account_password(PDO $db, int $accountId, string $password, bool $mustChange = false): int
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    try {
        execute($db, 'UPDATE accounts SET password_hash = ?, must_change_password = ?, session_version = session_version + 1 WHERE id = ? AND enabled = 1', [
            $hash,
            $mustChange ? 1 : 0,
            $accountId,
        ]);
        $r = row($db, 'SELECT session_version FROM accounts WHERE id = ?', [$accountId]);
        return max(1, (int)($r['session_version'] ?? 1));
    } catch (PDOException) {
        execute($db, 'UPDATE accounts SET password_hash = ?, must_change_password = ? WHERE id = ? AND enabled = 1', [
            $hash,
            $mustChange ? 1 : 0,
            $accountId,
        ]);
        return 1;
    }
}

/** Build the primary official DepEd domain suffix shown in the split email pill (@deped.gov.ph). */
function registration_email_domain(array $config): string
{
    return $config['email_domains'][0] ?? 'deped.gov.ph';
}

/**
 * Normalize split DepEd email input: accepts either just the local username
 * or a full pasted address (including redundant @deped.gov.ph suffixes) without doubling the domain.
 */
function compose_registration_email(array $config, string $rawInput): string
{
    $clean = strtolower(trim($rawInput));
    if ($clean === '') {
        return '';
    }
    $domain = strtolower(registration_email_domain($config));
    // Collapse any repeated @deped.gov.ph suffixes and stray trailing @ cleanly.
    $pattern = '/(?:\s*@' . preg_quote($domain, '/') . ')+$/i';
    $stripped = rtrim((string)preg_replace($pattern, '', $clean), "@ \t\r\n");
    if ($stripped === '') {
        return '';
    }
    if (str_contains($stripped, '@')) {
        return substr($stripped, 0, 190);
    }
    return substr($stripped . '@' . $domain, 0, 190);
}
