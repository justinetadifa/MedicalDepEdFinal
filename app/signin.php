<?php
declare(strict_types=1);

/**
 * Unauthenticated Sign-In & 6-Digit OTP Verification Controller.
 *
 * Self-service account creation is intentionally disabled: DepEd Regional Office I
 * employee emails are provisioned exclusively by the ICT Unit.
 *
 * Flow:
 * 1. login               -> Hero landing (Sign In only) & full-stage mascot Sign-In view (?panel=signin)
 * 2. action=signin       -> Validates DepEd email; shows Contact ICT banner if unrecognized/disabled;
 *                           verifies password (with lockout parity) or dispatches 6-digit OTP;
 *                           redirects authenticated users to ?page=welcome ("You Are Now Logged In!").
 * 3. action=verify_code  -> Verifies 6-digit OTP and redirects to ?page=welcome.
 */

if ($action === 'signin') {
    $rawEmail = post('email');
    $mode = post('signin_mode', 'password');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $_SESSION['signin_email'] = trim($rawEmail);

    // Normalize bare username or full email and verify it belongs to an allowed institutional domain.
    $email = normalize_signin_email($db, $config, $rawEmail);
    if ($email === '' || !allowed_email($config, $email)) {
        $hint = '@' . registration_email_domain($config);
        flash("Enter a valid DepEd email address ending in {$hint} to sign in.", 'error');
        redirect('login', ['panel' => 'signin']);
    }

    // Confirm the account has been provisioned and enabled by ICT before attempting authentication.
    $lookup = signin_account_lookup($db, $email);
    if ($lookup['status'] !== 'active') {
        $_SESSION['signin_contact_ict'] = [
            'email' => $email,
            'reason' => $lookup['status'],
        ];
        redirect('login', ['panel' => 'signin']);
    }
    $matchedAccount = $lookup['account'];

    // Dispatch a 6-digit email OTP when passwordless verification is selected.
    if ($mode === 'otp') {
        if (($_SESSION['last_code_request'] ?? 0) + 3 <= time()) {
            $_SESSION['last_code_request'] = time();
            try {
                request_code($db, $config, $email);
            } catch (Throwable) {
                error_log('DepEd failed to prepare a sign-in code.');
            }
        }
        unset($_SESSION['signin_email'], $_SESSION['signin_contact_ict']);
        redirect('verify');
    }

    if ($password === '') {
        flash('Enter your password, or choose "Sign in with 6-digit code".', 'error');
        redirect('login', ['panel' => 'signin']);
    }

    if (empty($matchedAccount['password_hash'])) {
        flash('No password is set on this account yet. Use "Sign in with 6-digit code" below or ask the ICT Unit to issue a general password.', 'error');
        redirect('login', ['panel' => 'signin']);
    }

// Enforce persistent MariaDB + IP lockout cooldown after repeated failed password attempts.
    $cooldown = password_login_cooldown($email, $db, $config);
    if ($cooldown > 0) {
        $mins = max(1, (int)ceil($cooldown / 60));
        flash("Too many failed password attempts. Wait about {$mins} minute(s) or use \"Sign in with 6-digit code\".", 'error');
        redirect('login', ['panel' => 'signin']);
    }

    $verified = verify_password_login($db, $config, $email, $password);
    if ($verified) {
        unset($_SESSION['signin_email'], $_SESSION['signin_contact_ict']);
        prepare_welcome_session($db, $verified);
        redirect('welcome');
    }
    flash('Incorrect DepEd email or password. Check your password or use "Sign in with 6-digit code".', 'error');
    redirect('login', ['panel' => 'signin']);
}

if ($action === 'send_code') {
    $rawEmail = post('email');
    $email = normalize_signin_email($db, $config, $rawEmail);
    if ($email === '' || !allowed_email($config, $email)) {
        flash('Enter a valid DepEd email address to request a sign-in code.', 'error');
        redirect('login', ['panel' => 'signin']);
    }
    $lookup = signin_account_lookup($db, $email);
    if ($lookup['status'] !== 'active') {
        $_SESSION['signin_email'] = trim($rawEmail);
        $_SESSION['signin_contact_ict'] = [
            'email' => $email,
            'reason' => $lookup['status'],
        ];
        redirect('login', ['panel' => 'signin']);
    }
    if (($_SESSION['last_code_request'] ?? 0) + 3 <= time()) {
        $_SESSION['last_code_request'] = time();
        try {
            request_code($db, $config, $email);
        } catch (Throwable) {
            error_log('DepEd failed to prepare a sign-in code.');
        }
    }
    redirect('verify');
}

if ($action === 'verify_code') {
    $verified = verify_code($db, $config, post('code'));
    if ($verified) {
        unset($_SESSION['signin_email'], $_SESSION['signin_contact_ict']);
        prepare_welcome_session($db, $verified);
        redirect('welcome');
    }
    flash('The code is incorrect, expired, or has reached its attempt limit. Check it or request a new code.', 'error');
    redirect('verify');
}

// Block any legacy self-registration POST actions cleanly.
if (str_starts_with($action, 'register_')) {
    flash('Self-registration is disabled. Contact the DepEd RO I ICT Unit to provision your DepEd email account.', 'error');
    redirect('login', ['panel' => 'signin']);
}

// Route unauthenticated GET requests to the OTP verification page only when an OTP session is active.
$requested = query('page', 'login');
if ($requested === 'verify' && isset($_SESSION['otp_email'])) {
    $page = 'verify';
} elseif (in_array($requested, ['register', 'register_email', 'register_verify', 'register_password'], true)) {
    flash('Accounts are provisioned by the DepEd Regional Office I – ICT Unit. Sign in with your DepEd email below.');
    redirect('login', ['panel' => 'signin']);
} else {
    $page = 'login';
}
