<?php
/**
 * Authentication, Mascot Sign-In, 6-Digit OTP Verification, Welcome Celebration, Setup, and Problem screens.
 *
 * Self-service account creation is removed: DepEd RO I employee emails are provisioned exclusively by ICT.
 * - 'login' (default):     DepEd RO I Hero landing (warm-gold monolith + prominent Sign In CTA only).
 * - 'login' (panel=signin):Full-stage split Sign-In canvas with waving DepEd mascot, royal-blue pill inputs,
 *                          @deped.gov.ph redundancy stripping, Contact ICT banner for unrecognized emails,
 *                          golden SIGN IN button, and staggered blur-to-crisp animations.
 * - 'verify':              Full-stage 6-digit OTP verification with matching waving mascot & 6-box code input.
 * - 'welcome':             Authenticated "You Are Now Logged In!" celebration modal (with General Password
 *                          Change Now / Change Later disclaimer when must_change_password = 1) -> silky
 *                          rack-focus blur-to-sharp Welcome monolith reveal.
 */
?>
<?php if ($page === 'problem' && $user): ?>
    <div class="page-heading">
        <div><h1><?= h($title) ?></h1><p><?= h($detail) ?></p></div>
        <div class="actions"><?php button(home_page($user), 'Back to workspace'); ?></div>
    </div>
<?php elseif ($page === 'setup'): ?>
    <div class="auth-heading">
        <h1><?= h($title) ?></h1>
        <p>Start Apache and MySQL in XAMPP. Import <code>database/install.sql</code> and then <code>database/demo.sql</code> in phpMyAdmin to try the app.</p>
        <p>Check the PDO MySQL extension and <code>app/config.local.php</code> if you use a custom database password or port.</p>
    </div>
    <div class="actions auth-actions">
        <a class="button primary" href="/phpmyadmin/">Open phpMyAdmin</a>
        <?php button('login', 'Try again'); ?>
    </div>
<?php elseif ($page === 'problem'): ?>
    <div class="auth-heading">
        <h1><?= h($title) ?></h1>
        <p><?= h($detail) ?></p>
    </div>
    <div class="actions auth-actions"><?php button('login', 'Back to sign in'); ?></div>
<?php elseif ($page === 'welcome' && $user): ?>
    <?php
    $welcomeGreeting = trim((string)($_SESSION['welcome_greeting'] ?? ''));
    if ($welcomeGreeting === '') {
        $fallbackFirst = trim((string)($_SESSION['welcome_first_name'] ?? ''));
        if ($fallbackFirst === '') {
            $fallbackFirst = explode(' ', trim((string)$user['display_name']))[0] ?: 'there';
        }
        $empSex = '';
        if (!empty($user['employee_id']) && isset($db)) {
            $empRow = row($db, 'SELECT sex FROM employees WHERE id = ?', [(int)$user['employee_id']]);
            $empSex = (string)($empRow['sex'] ?? '');
        }
        $welcomeGreeting = registration_greeting_name($fallbackFirst, $empSex);
    }
    $mustChangePw = !empty($user['must_change_password']);
    $welcomeActions = match ($user['role']) {
        'personnel' => [
            ['COMPLETE YOUR APE PROFILE', url('profile')],
            ['UPLOAD LAB REPORTS', url('intake', ['type' => 'laboratory'])],
            ['VIEW LAB RESULTS', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])],
            ['PAST MEDICAL HISTORY', url('history')],
        ],
        'ict' => [
            ['OPEN USER DIRECTORY', url('accounts')],
            ['ADD DEPED EMPLOYEE EMAIL', url('accounts') . '#provision-account'],
        ],
        default => [
            ['REVIEW LAB REPORTS', url('reports')],
            ['UPLOAD LAB REPORTS', url('intake', ['type' => 'laboratory'])],
            ['RECORD CLINIC VISITS', url('visit_new')],
            ['TRACK APE STATUS', url('ape')],
        ],
    };
    ?>
    <div class="welcome-backdrop" aria-hidden="true">
        <span class="welcome-mist welcome-mist-left"></span>
        <span class="welcome-mist welcome-mist-right"></span>
        <span class="welcome-mist welcome-mist-gold"></span>
    </div>

    <!-- Stage 1: Animated "You Are Now Logged In!" Celebration Modal (+ General Password Disclaimer when active) -->
    <div class="welcome-success-overlay" data-welcome-success role="dialog" aria-modal="true" aria-labelledby="welcome-success-title">
        <div class="welcome-success-veil" aria-hidden="true"></div>
        <div class="welcome-success-card<?= $mustChangePw ? ' has-pw-disclaimer' : '' ?>">
            <div class="ws-badge-stage" aria-hidden="true">
                <span class="ws-badge-glow"></span>
                <span class="ws-ring ws-ring-1"></span>
                <span class="ws-ring ws-ring-2"></span>
                <span class="ws-spark s1"></span>
                <span class="ws-spark s2"></span>
                <span class="ws-spark s3"></span>
                <span class="ws-spark s4"></span>
                <span class="ws-spark s5"></span>
                <span class="ws-spark s6"></span>
                <svg class="ws-badge-svg" viewBox="0 0 100 100" width="108" height="108">
                    <defs>
                        <linearGradient id="wsSealGrad" x1="15%" y1="10%" x2="85%" y2="90%">
                            <stop offset="0%" stop-color="#cefd92" />
                            <stop offset="52%" stop-color="#aaf269" />
                            <stop offset="100%" stop-color="#84e046" />
                        </linearGradient>
                    </defs>
                    <path class="ws-seal-shape" fill="url(#wsSealGrad)"
                          d="M50.0 4.5 C52.7 4.5 55.7 7.5 58.1 9.3 C60.5 11.1 61.9 14.3 64.4 15.4 C66.8 16.4 70.1 15.1 73.1 15.5 C76.0 15.9 80.3 15.9 82.2 17.8 C84.1 19.7 84.1 24.0 84.5 26.9 C84.9 29.9 83.6 33.2 84.6 35.6 C85.7 38.1 88.9 39.5 90.7 41.9 C92.5 44.3 95.5 47.3 95.5 50.0 C95.5 52.7 92.5 55.7 90.7 58.1 C88.9 60.5 85.7 61.9 84.6 64.4 C83.6 66.8 84.9 70.1 84.5 73.1 C84.1 76.0 84.1 80.3 82.2 82.2 C80.3 84.1 76.0 84.1 73.1 84.5 C70.1 84.9 66.8 83.6 64.4 84.6 C61.9 85.7 60.5 88.9 58.1 90.7 C55.7 92.5 52.7 95.5 50.0 95.5 C47.3 95.5 44.3 92.5 41.9 90.7 C39.5 88.9 38.1 85.7 35.6 84.6 C33.2 83.6 29.9 84.9 26.9 84.5 C24.0 84.1 19.7 84.1 17.8 82.2 C15.9 80.3 15.9 76.0 15.5 73.1 C15.1 70.1 16.4 66.8 15.4 64.4 C14.3 61.9 11.1 60.5 9.3 58.1 C7.5 55.7 4.5 52.7 4.5 50.0 C4.5 47.3 7.5 44.3 9.3 41.9 C11.1 39.5 14.3 38.1 15.4 35.6 C16.4 33.2 15.1 29.9 15.5 26.9 C15.9 24.0 15.9 19.7 17.8 17.8 C19.7 15.9 24.0 15.9 26.9 15.5 C29.9 15.1 33.2 16.4 35.6 15.4 C38.1 14.3 39.5 11.1 41.9 9.3 C44.3 7.5 47.3 4.5 50.0 4.5 Z" />
                    <path class="ws-check-path" d="M35 51.5 L45.5 62 L66 39.5" fill="none" stroke="#064e2b" stroke-width="6.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </div>
            <h2 class="ws-title" id="welcome-success-title">You Are Now Logged In!</h2>
            <p class="ws-sub">Welcome to the DepEd Regional Office I Employee Health Portal.</p>
            <p class="ws-account-pill"><?= h($user['display_name']) ?> · <?= h($user['email']) ?></p>

            <?php if ($mustChangePw): ?>
                <div class="ws-pw-disclaimer" role="note" aria-label="General password security notice">
                    <div class="ws-pw-disc-head">
                        <?php ui_icon('lock', 'ws-pw-disc-icon'); ?>
                        <strong>General Password Active</strong>
                    </div>
                    <p>Your account was set up with a general password issued by the ICT Unit. Please update it to your own personal password to protect your medical records.</p>
                </div>
                <div class="ws-action-stack">
                    <a class="ws-done-btn ws-change-now-btn" href="<?= h(url('security', ['prompt' => 'password'])) ?>#update-password">
                        <span>Change Password Now</span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <button type="button" class="ws-later-btn" data-welcome-success-done>Change Later</button>
                </div>
            <?php else: ?>
                <button type="button" class="ws-done-btn" data-welcome-success-done>Done</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stage 2: Welcome Monolith (starts in soft bokeh depth behind overlay, then rack-focuses into crisp staggered reveal) -->
    <main class="welcome-stage is-blurred-behind" data-welcome-stage aria-labelledby="welcome-heading">
        <section class="welcome-monolith">
            <span class="welcome-monolith-sheen" aria-hidden="true"></span>
            <img class="welcome-logo welcome-fx fx-1"
                 src="assets/enhanced-logo.png"
                 alt="Department of Education Region I — Employee Health Portal">

            <div class="welcome-hero-row welcome-fx fx-2">
                <?php portal_mascot('welcome-mascot'); ?>
                <div class="welcome-greeting">
                    <h1 class="welcome-hi" id="welcome-heading">Hi, <?= h($welcomeGreeting) ?>!</h1>
                    <p class="welcome-script" aria-hidden="true">Welcome!</p>
                </div>
            </div>

            <p class="welcome-sub welcome-fx fx-3">Now you can...</p>

            <nav class="welcome-pills" aria-label="Quick portal actions">
                <?php foreach ($welcomeActions as $pIdx => [$pillLabel, $pillHref]): ?>
                    <a class="welcome-pill welcome-fx fx-p<?= (int)$pIdx + 1 ?>" href="<?= h($pillHref) ?>"><?= h($pillLabel) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="welcome-cta-wrap welcome-fx fx-cta">
                <a class="welcome-continue-btn" href="<?= h(url(home_page($user))) ?>">
                    <span>CONTINUE</span>
                    <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                </a>
            </div>
        </section>
    </main>
<?php elseif ($page === 'verify'): ?>
    <?php
    $practiceCode = $config['demo_mode'] ? ($_SESSION['demo_code'] ?? null) : null;
    $otpEmail = (string)($_SESSION['otp_email'] ?? '');
    $emailDomain = registration_email_domain($config);
    $otpParts = str_contains($otpEmail, '@') ? explode('@', $otpEmail, 2) : [$otpEmail, $emailDomain];
    ?>
    <div class="hero-backdrop" aria-hidden="true">
        <span class="hero-glow hero-glow-top"></span>
        <span class="hero-glow hero-glow-streak"></span>
        <span class="hero-glow hero-glow-gold"></span>
        <span class="hero-plus hero-plus-bottom"></span>
    </div>

    <main class="hero-canvas hero-canvas-form">
        <aside class="hero-monolith hero-monolith-tagged hero-blur-reveal hero-d1">
            <span class="hero-plus hero-plus-monolith" aria-hidden="true"></span>
            <div class="hero-monolith-inner">
                <img class="hero-logo hero-blur-reveal hero-d2"
                     src="assets/enhanced-logo.png"
                     alt="Department of Education Region I — Employee Health Portal">
                <p class="monolith-tagline hero-blur-reveal hero-d3" aria-hidden="true">
                    <span class="monolith-tag-top">ACCESS YOUR</span>
                    <span class="monolith-tag-bottom">HEALTH RECORDS</span>
                </p>
            </div>
        </aside>

        <section class="reg-column" aria-labelledby="verify-card-title">
            <div class="reg-mascot-header hero-blur-reveal hero-d2">
                <a class="reg-back-btn" href="<?= h(url('login', ['panel' => 'signin'])) ?>" aria-label="Back to Sign In">
                    <?php ui_icon('chevron-left', 'reg-back-icon'); ?>
                </a>
                <?php portal_mascot('reg-mascot-img'); ?>
                <div class="reg-mascot-copy">
                    <p class="reg-mascot-hi">Almost in!</p>
                    <p class="reg-mascot-sub">ENTER YOUR 6-DIGIT SIGN-IN CODE</p>
                </div>
            </div>

            <div class="reg-card reg-card-email hero-blur-reveal hero-d3">
                <h1 class="reg-title" id="verify-card-title">One-Time Code Verification</h1>
                <?php if ($message): ?>
                    <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                <?php endif; ?>

                <div class="reg-field">
                    <span class="reg-label">DEPED EMAIL</span>
                    <div class="reg-email-pill-row reg-email-locked-row">
                        <span class="reg-email-locked-pill"><?= h($otpParts[0]) ?></span>
                        <span class="reg-domain-pill">@<?= h($otpParts[1] ?? $emailDomain) ?></span>
                    </div>
                </div>

                <?php if ($practiceCode !== null): ?>
                    <p class="demo-code"><span>Local practice code</span><strong><?= h($practiceCode) ?></strong></p>
                <?php endif; ?>

                <form method="post" class="reg-form" data-otp-form novalidate>
                    <?= form_action('verify_code') ?>
                    <input type="hidden" name="code" value="" data-otp-hidden>
                    <div class="reg-field">
                        <span class="reg-label">6-DIGIT VERIFICATION CODE</span>
                        <div class="otp-box-row" data-otp-group>
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <input class="otp-digit-box" type="text" inputmode="numeric" maxlength="1"
                                       pattern="[0-9]" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>"
                                       aria-label="Digit <?= $i + 1 ?> of 6" <?= $i === 0 ? 'autofocus' : '' ?>>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <p class="reg-field-error" data-otp-error role="alert" hidden></p>
                    <div class="otp-footer-actions">
                        <button type="submit" form="resend-signin-code-form" class="reg-resend-btn">
                            <?php ui_icon('refresh', 'reg-resend-icon'); ?>
                            <span>Resend code</span>
                        </button>
                        <button type="submit" class="reg-next-btn">
                            <span class="reg-next-text">VERIFY</span>
                            <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                        </button>
                    </div>
                </form>
                <form method="post" id="resend-signin-code-form" hidden>
                    <?= form_action('send_code', ['email' => $otpEmail]) ?>
                </form>
                <div class="reg-summary-strip">
                    <span>Use a different DepEd email?</span>
                    <a class="text-link" href="<?= h(url('login', ['panel' => 'signin'])) ?>">Back to Sign In</a>
                </div>
            </div>
        </section>
    </main>
<?php else: ?>
    <?php
    // Sign-In Only Portal:
    // - Default (?page=login): Hero Landing with golden monolith + single prominent SIGN IN pill.
    // - Full-stage Sign In (?page=login&panel=signin): Waving DepEd mascot + royal-blue pill inputs +
    //   Contact ICT banner (when email not found/disabled) + golden SIGN IN button + blur-reveal animations.
    $contactIct = is_array($_SESSION['signin_contact_ict'] ?? null) ? $_SESSION['signin_contact_ict'] : null;
    unset($_SESSION['signin_contact_ict']);
    $showSigninStage = query('panel') === 'signin' || $message !== null || $contactIct !== null;

    $savedSigninEmail = (string)($_SESSION['signin_email'] ?? '');
    unset($_SESSION['signin_email']);
    $signinDomain = registration_email_domain($config);
    // Display just the username when it ends with @deped.gov.ph so it pairs cleanly with the @deped.gov.ph pill.
    $displaySigninInput = $savedSigninEmail;
    if (str_ends_with(strtolower($displaySigninInput), '@' . strtolower($signinDomain))) {
        $displaySigninInput = substr($displaySigninInput, 0, -strlen('@' . $signinDomain));
    }
    ?>
    <div class="hero-backdrop" aria-hidden="true">
        <span class="hero-glow hero-glow-top"></span>
        <span class="hero-glow hero-glow-streak"></span>
        <span class="hero-glow hero-glow-gold"></span>
        <span class="hero-plus hero-plus-bottom"></span>
    </div>

    <?php if (!$showSigninStage): ?>
        <!-- Hero Landing Stage (Sign In Only — Self-Registration Removed) -->
        <main class="hero-canvas" data-hero-canvas>
            <aside class="hero-monolith hero-blur-reveal hero-d1">
                <span class="hero-plus hero-plus-monolith" aria-hidden="true"></span>
                <div class="hero-monolith-inner">
                    <img class="hero-logo hero-blur-reveal hero-d2"
                         src="assets/enhanced-logo.png"
                         alt="Department of Education Region I — Employee Health Portal">
                </div>
            </aside>

            <section class="hero-copy" aria-labelledby="hero-headline">
                <h1 class="hero-headline" id="hero-headline">
                    <span class="hero-line-gold hero-blur-reveal hero-d3">ACCESS YOUR</span>
                    <span class="hero-line-blue hero-blur-reveal hero-d4">HEALTH RECORDS</span>
                </h1>
                <p class="hero-subtitle hero-blur-reveal hero-d5">
                    Upload lab reports, view clinic-reviewed results, and track your annual physical exam using your official DepEd email account.
                </p>
                <div class="hero-cta-row hero-blur-reveal hero-d6">
                    <a class="hero-pill hero-pill-gold hero-pill-solo" href="<?= h(url('login', ['panel' => 'signin'])) ?>">
                        <span>Sign in</span>
                        <?php ui_icon('chevron-right', 'hero-pill-icon'); ?>
                    </a>
                </div>
                <p class="hero-ict-footnote hero-blur-reveal hero-d6">
                    Accounts are managed by the <strong>DepEd Regional Office I – ICT Unit</strong>. Need access? Contact ICT to register your <code>@<?= h($signinDomain) ?></code> email.
                </p>
            </section>
        </main>
    <?php else: ?>
        <!-- Full-Stage Mascot Sign-In View (Same Beloved Visual Language: Waving Mascot, Royal-Blue Pill Inputs, Golden Pill Button & Blur Effects) -->
        <main class="hero-canvas hero-canvas-form">
            <aside class="hero-monolith hero-monolith-tagged hero-blur-reveal hero-d1">
                <span class="hero-plus hero-plus-monolith" aria-hidden="true"></span>
                <div class="hero-monolith-inner">
                    <img class="hero-logo hero-blur-reveal hero-d2"
                         src="assets/enhanced-logo.png"
                         alt="Department of Education Region I — Employee Health Portal">
                    <p class="monolith-tagline hero-blur-reveal hero-d3" aria-hidden="true">
                        <span class="monolith-tag-top">ACCESS YOUR</span>
                        <span class="monolith-tag-bottom">HEALTH RECORDS</span>
                    </p>
                </div>
            </aside>

            <section class="reg-column" aria-labelledby="signin-card-title">
                <!-- Animated Waving Mascot Header -->
                <div class="reg-mascot-header hero-blur-reveal hero-d2">
                    <a class="reg-back-btn" href="<?= h(url('login')) ?>" aria-label="Back to portal home">
                        <?php ui_icon('chevron-left', 'reg-back-icon'); ?>
                    </a>
                    <?php portal_mascot('reg-mascot-img'); ?>
                    <div class="reg-mascot-copy">
                        <p class="reg-mascot-hi">Welcome back!</p>
                        <p class="reg-mascot-sub">SIGN IN WITH YOUR DEPED ACCOUNT</p>
                    </div>
                </div>

                <!-- Frosted White Rounded Sign-In Card -->
                <div class="reg-card reg-card-signin hero-blur-reveal hero-d3">
                    <h1 class="reg-title" id="signin-card-title">Sign In</h1>

                    <?php if ($contactIct): ?>
                        <?php $isDisabledAcc = ($contactIct['reason'] ?? '') === 'disabled'; ?>
                        <div class="signin-ict-banner" role="alert">
                            <span class="signin-ict-orb" aria-hidden="true"><?php ui_icon('alert'); ?></span>
                            <div class="signin-ict-copy">
                                <strong><?= $isDisabledAcc ? 'Account Disabled — Contact ICT Unit' : 'Email Not Registered — Contact ICT Unit' ?></strong>
                                <p>
                                    <?php if ($isDisabledAcc): ?>
                                        The account <code><?= h($contactIct['email']) ?></code> is currently disabled. Please coordinate with the <strong>DepEd Regional Office I – ICT Unit (ORD)</strong> to reactivate your access.
                                    <?php else: ?>
                                        The email <code><?= h($contactIct['email']) ?></code> is not yet listed in the portal. Self-registration is disabled — please contact the <strong>DepEd Regional Office I – ICT Unit (ORD)</strong> to have your DepEd email added and provisioned.
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    <?php elseif ($message): ?>
                        <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                    <?php endif; ?>

                    <form method="post" class="reg-form signin-mascot-form" novalidate>
                        <?php form_action('signin'); ?>

                        <!-- Royal-Blue Split DepEd Email Field with Automatic @deped.gov.ph Deduplication -->
                        <div class="reg-field">
                            <label class="reg-label" for="signin-email-input">DEPED EMAIL</label>
                            <div class="reg-email-pill-row reg-email-pill-signin">
                                <input class="reg-blue-pill-input"
                                       id="signin-email-input"
                                       type="text"
                                       name="email"
                                       inputmode="email"
                                       autocomplete="username"
                                       maxlength="190"
                                       placeholder="DepEd email username"
                                       data-email-local-input
                                       data-email-domain="<?= h($signinDomain) ?>"
                                       value="<?= h($displaySigninInput) ?>"
                                       required
                                       autofocus>
                                <span class="reg-domain-pill" aria-hidden="true">@<?= h($signinDomain) ?></span>
                            </div>
                        </div>

                        <!-- Royal-Blue Password Pill with Clear + Eye Show/Hide Toggle -->
                        <div class="reg-field">
                            <div class="pw-label-row">
                                <label class="reg-label" for="signin-password">PASSWORD</label>
                                <button type="button" class="pw-clear-btn" data-pw-clear="signin-password">Clear</button>
                            </div>
                            <div class="pw-input-wrap">
                                <input class="reg-blue-pill-input pw-pill-input"
                                       id="signin-password"
                                       type="password"
                                       name="password"
                                       maxlength="128"
                                       autocomplete="current-password"
                                       placeholder="Enter your password">
                                <button type="button" class="pw-eye-btn" data-pw-toggle="signin-password" aria-label="Show password" aria-pressed="false">
                                    <span class="pw-eye-show"><?php ui_icon('eye', 'pw-eye-icon'); ?></span>
                                    <span class="pw-eye-hide" hidden><?php ui_icon('eye-off', 'pw-eye-icon'); ?></span>
                                </button>
                            </div>
                        </div>

                        <div class="signin-btn-row">
                            <button type="submit" name="signin_mode" value="otp" class="signin-otp-pill">
                                <span>Sign in with 6-digit code</span>
                            </button>
                            <button type="submit" name="signin_mode" value="password" class="reg-next-btn">
                                <span class="reg-next-text">SIGN IN</span>
                                <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                            </button>
                        </div>
                    </form>

                    <div class="signin-ict-foot">
                        <span>Not yet in the system or forgot your general password?</span>
                        <strong>Contact DepEd RO I – ICT Unit (ORD)</strong>
                    </div>
                </div>
            </section>
        </main>
    <?php endif; ?>
<?php endif; ?>
