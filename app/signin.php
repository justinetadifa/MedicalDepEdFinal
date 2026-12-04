<?php
declare(strict_types=1);

/**
 * Unauthenticated authentication & multi-step Create Account controller.
 *
 * Registration steps:
 * 1. register        -> action=register_start       (validates name, role, and 21-office list; assigns staff offices server-side)
 * 2. register_email  -> action=register_send_code   (builds DepEd email, checks existing role auth for ICT/Clinic, sends 6-digit OTP)
 * 3. register_verify -> action=register_verify_code (verifies 6-digit OTP; also supports action=register_resend_code)
 * 4. register_password -> action=register_set_password (validates & hashes password, signs in, redirects to Welcome!)
 * 5. welcome         -> authenticated onboarding splash before entering workspace
 */

if ($action === 'signin') {
    $rawEmail = post('email');
    $mode = post('signin_mode', 'password');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $_SESSION['signin_email'] = trim($rawEmail);

    $email = normalize_signin_email($db, $config, $rawEmail);
    if ($email === '' || !allowed_email($config, $email)) {
        flash('Enter your DepEd email address to sign in.', 'error');
        redirect('login', ['panel' => 'signin']);
    }

    if ($mode === 'otp') {
        if (($_SESSION['last_code_request'] ?? 0) + 3 <= time()) {
            $_SESSION['last_code_request'] = time();
            try {
                request_code($db, $config, $email);
            } catch (Throwable $error) {
                error_log('DepEd failed to prepare a sign-in code.');
            }
        }
        unset($_SESSION['signin_email']);
        redirect('verify');
    }

    if ($password === '') {
        flash('Enter your password, or choose "Sign in with 6-digit code".', 'error');
        redirect('login', ['panel' => 'signin']);
    }

    $cooldown = password_login_cooldown($email);
    if ($cooldown > 0) {
        $mins = max(1, (int)ceil($cooldown / 60));
        flash("Too many failed password attempts. Wait about {$mins} minute(s) or use \"Sign in with 6-digit code\".", 'error');
        redirect('login', ['panel' => 'signin']);
    }

    $verified = verify_password_login($db, $config, $email, $password);
    if ($verified) {
        unset($_SESSION['signin_email']);
        redirect(home_page($verified));
    }
    flash('Incorrect DepEd email or password. Check your details or use "Sign in with 6-digit code".', 'error');
    redirect('login', ['panel' => 'signin']);
}

if ($action === 'send_code') {
    $email = normalize_signin_email($db, $config, post('email'));
    if (($_SESSION['last_code_request'] ?? 0) + 3 <= time() && $email !== '') {
        $_SESSION['last_code_request'] = time();
        try {
            request_code($db, $config, $email);
        } catch (Throwable $error) {
            error_log('DepEd failed to prepare a sign-in code.');
        }
    }
    redirect('verify');
}

if ($action === 'register_start') {
    $firstName = mb_strtoupper(mb_substr(post('first_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $middleName = mb_strtoupper(mb_substr(post('middle_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $lastName = mb_strtoupper(mb_substr(post('last_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $sex = post('sex');
    // Everyone creates a DepEd Employee account; operational clinic/ICT access is assigned later by ICT/Admin.
    $role = 'personnel';
    $submittedOffice = post('office');

    $_SESSION['register_draft'] = [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'sex' => $sex,
        'role' => $role,
        'office' => $submittedOffice,
    ];

    if ($firstName === '' || $lastName === '') {
        flash('Enter both your first name and last name to continue.', 'error');
        redirect('register');
    }
    if (!isset(REGISTRATION_SEX_OPTIONS[$sex])) {
        flash('Select Male or Female before continuing.', 'error');
        redirect('register');
    }

    // Server-side office validation strictly against the 21 official DepEd RO I offices.
    $office = resolve_registration_office('personnel', $submittedOffice);
    if ($office === null) {
        flash('Select your designated office from the DepEd office list before continuing.', 'error');
        redirect('register');
    }

    $_SESSION['registration'] = [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'sex' => $sex,
        'full_name' => registration_full_name($firstName, $middleName, $lastName),
        'greeting_name' => registration_greeting_name($firstName, $sex),
        'role' => 'personnel',
        'role_label' => 'DepEd Employee',
        'office' => $office,
    ];
    unset($_SESSION['register_draft']);
    redirect('register_email');
}

if ($action === 'register_send_code' || $action === 'register_resend_code') {
    $reg = $_SESSION['registration'] ?? null;
    if (!is_array($reg)) {
        flash('Complete your account details first.', 'error');
        redirect('register');
    }

    if ($action === 'register_resend_code') {
        $email = (string)($reg['email'] ?? '');
        if ($email === '') {
            redirect('register_email');
        }
        // Reset rate limit cooldown slightly in demo mode on explicit Regenerate click.
        try {
            $acc = row($db, 'SELECT id FROM accounts WHERE email = ? AND enabled = 1', [$email]);
            if ($acc && $config['demo_mode']) {
                execute($db, 'UPDATE login_codes SET requested_at = 0 WHERE account_id = ?', [$acc['id']]);
            }
            request_code($db, $config, $email);
            flash('A new verification code has been generated.');
        } catch (Throwable $error) {
            error_log('DepEd failed to regenerate verification code.');
            flash('Could not regenerate the code right now. Please try again.', 'error');
        }
        redirect('register_verify');
    }

    $rawEmailInput = post('email_local') !== '' ? post('email_local') : post('email');
    $email = compose_registration_email($config, $rawEmailInput);
    $resolved = resolve_registration_account($db, $config, $reg, $email);
    if (!$resolved['ok']) {
        $_SESSION['register_email_input'] = $rawEmailInput;
        flash($resolved['error'], 'error');
        redirect('register_email');
    }

    $_SESSION['last_code_request'] = time();
    try {
        request_code($db, $config, $resolved['email']);
    } catch (Throwable $error) {
        error_log('DepEd failed to prepare a verification code.');
        flash('Could not send a verification code right now. Please try again.', 'error');
        redirect('register_email');
    }
    $_SESSION['registration']['email'] = $resolved['email'];
    $_SESSION['registration']['display_email'] = $email;
    $_SESSION['registration']['email_local'] = explode('@', $email, 2)[0];
    $_SESSION['registration']['code_sent'] = true;
    unset($_SESSION['register_email_input']);
    redirect('register_verify');
}

if ($action === 'register_verify_code') {
    $reg = $_SESSION['registration'] ?? null;
    if (!is_array($reg) || empty($reg['code_sent'])) {
        redirect('register_email');
    }
    $verified = verify_registration_code($db, $config, post('code'));
    if (!$verified) {
        flash('The code is incorrect, expired, or has reached its attempt limit. Check it or regenerate a new code.', 'error');
        redirect('register_verify');
    }
    $_SESSION['registration']['verified_account_id'] = (int)$verified['id'];
    unset($_SESSION['demo_code']);
    redirect('register_password');
}

if ($action === 'register_set_password') {
    $reg = $_SESSION['registration'] ?? null;
    $accountId = is_array($reg) ? (int)($reg['verified_account_id'] ?? 0) : 0;
    if (!$reg || $accountId < 1) {
        flash('Verify your DepEd email before creating a password.', 'error');
        redirect('register_email');
    }
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $error = validate_new_password($password, $confirm);
    if ($error !== null) {
        flash($error, 'error');
        redirect('register_password');
    }
    $account = row($db, 'SELECT * FROM accounts WHERE id = ? AND enabled = 1', [$accountId]);
    if (!$account) {
        flash('Your account could not be found. Please sign in again.', 'error');
        redirect('login');
    }
    try {
        save_account_password($db, $accountId, $password);
    } catch (Throwable $error) {
        error_log('DepEd failed to save account password: ' . $error->getMessage());
        flash('Could not save your password right now. Please try again.', 'error');
        redirect('register_password');
    }
    $firstName = (string)($reg['first_name'] ?? '');
    $sex = (string)($reg['sex'] ?? '');
    sign_in($account);
    $resolvedFirst = $firstName !== '' ? $firstName : explode(' ', trim($account['display_name']))[0];
    $_SESSION['welcome_first_name'] = $resolvedFirst;
    $_SESSION['welcome_greeting'] = registration_greeting_name($resolvedFirst, $sex);
    redirect('welcome');
}

if ($action === 'verify_code') {
    $verified = verify_code($db, $config, post('code'));
    if ($verified) {
        redirect(home_page($verified));
    }
    flash('The code is incorrect, expired, or has reached its attempt limit. Check it or request a new code.', 'error');
    redirect('verify');
}

$requested = query('page', 'login');
if ($requested === 'verify' && isset($_SESSION['otp_email'])) {
    $page = 'verify';
} elseif ($requested === 'register_password' && !empty($_SESSION['registration']['verified_account_id'])) {
    $page = 'register_password';
} elseif ($requested === 'register_verify' && !empty($_SESSION['registration']['code_sent']) && isset($_SESSION['otp_email'])) {
    $page = 'register_verify';
} elseif ($requested === 'register_email' && isset($_SESSION['registration'])) {
    $page = 'register_email';
} elseif ($requested === 'register') {
    $page = 'register';
} else {
    $page = 'login';
}
