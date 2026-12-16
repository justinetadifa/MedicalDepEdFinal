<?php
/**
 * Authentication, 6-Digit OTP Verification, Post-Login Welcome, Database Setup, and Error screens.
 *
 * Self-service account creation is disabled; accounts are provisioned by ICT via ?page=accounts.
 * - 'login' (default):      Full-bleed native iOS & desktop split portal entry screen.
 * - 'login' (panel=signin): Zero-scroll Sign-In screen with integrated @deped.gov.ph field,
 *                           password/OTP actions, and ICT contact notice for unrecognized accounts.
 * - 'verify':               6-digit OTP verification screen.
 * - 'welcome':              Post-login confirmation modal and quick-action sheet.
 * - 'setup' / 'problem':    Database setup notice (HTTP 503) and HTTP 403/404/413 error views.
 */
?>
<?php if ($page === 'problem'):
    $problemCode = isset($status) ? (int)$status : (http_response_code() ?: 403);
    $detailText = trim((string)($detail ?? 'This request could not be completed.'));
    $isExpiredForm = stripos($detailText, 'expired') !== false || stripos($detailText, 'already submitted') !== false;
    $isFileLimit = $problemCode === 413 || stripos($detailText, 'exceeds') !== false;

    if ($isExpiredForm) {
        $pIcon = 'clock';
        $pTone = 'is-amber';
        $pHeading = 'Form session expired';
        $pHint = 'For security, portal forms expire automatically after inactivity or once submitted.';
    } elseif ($isFileLimit) {
        $pIcon = 'upload';
        $pTone = 'is-amber';
        $pHeading = 'File exceeds upload limit';
        $pHint = 'Compress the PDF or capture a clear phone photo within the allowed size limit, then try again.';
    } elseif ($problemCode === 404) {
        $pIcon = 'search';
        $pTone = 'is-blue';
        $pHeading = 'Record or page not found';
        $pHint = 'The link may have moved, expired, or no longer be available in this workspace.';
    } elseif ($problemCode >= 500) {
        $pIcon = 'shield';
        $pTone = 'is-danger';
        $pHeading = 'Unable to load resource';
        $pHint = 'Please return to the portal and try again. Contact DepEd RO I ICT Unit if this persists.';
    } else {
        $pIcon = 'lock';
        $pTone = 'is-danger';
        $pHeading = 'Access unavailable';
        $pHint = 'This section is restricted to authorized DepEd RO I workspace accounts.';
    }
    $primaryHref = $user ? url(home_page($user)) : url('login', ['panel' => 'signin']);
    $primaryLabel = $user ? 'Back to workspace' : 'Return to sign in';
?>
    <?php if ($user): ?>
        <div class="status-inline-wrap">
            <section class="status-card is-inline" aria-labelledby="status-card-title">
                <div class="status-card-bar" aria-hidden="true"></div>
                <div class="status-inline-head">
                    <span class="status-ic <?= h($pTone) ?>" aria-hidden="true"><?php ui_icon($pIcon); ?></span>
                    <span class="status-code-pill <?= h($pTone) ?> numeric">HTTP <?= $problemCode ?></span>
                </div>
                <div class="status-body">
                    <h1 id="status-card-title"><?= h($pHeading) ?></h1>
                    <p class="status-lead"><?= h($detailText) ?></p>
                    <p class="status-hint"><?= h($pHint) ?></p>
                </div>
                <div class="status-actions">
                    <a class="status-btn-primary" href="<?= h($primaryHref) ?>">
                        <span><?= h($primaryLabel) ?></span>
                        <?php ui_icon('arrow-right', 'status-btn-ic'); ?>
                    </a>
                    <a class="status-btn-secondary" href="<?= h(url('security')) ?>">Account &amp; settings</a>
                </div>
            </section>
        </div>
    <?php else: ?>
        <div class="status-hero-row">
            <span class="status-ic <?= h($pTone) ?>" aria-hidden="true"><?php ui_icon($pIcon); ?></span>
            <div class="status-body">
                <h1 id="status-card-title"><?= h($pHeading) ?></h1>
                <p class="status-lead"><?= h($detailText) ?></p>
            </div>
        </div>
        <div class="status-note-box">
            <p><?= h($pHint) ?></p>
        </div>
        <div class="status-actions">
            <a class="status-btn-primary" href="<?= h($primaryHref) ?>">
                <span><?= h($primaryLabel) ?></span>
                <?php ui_icon('arrow-right', 'status-btn-ic'); ?>
            </a>
            <a class="status-btn-secondary" href="<?= h(url('login')) ?>">Portal home</a>
        </div>
    <?php endif; ?>
<?php elseif ($page === 'setup'): ?>
    <div class="status-hero-row">
        <span class="status-ic is-blue" aria-hidden="true"><?php ui_icon('shield'); ?></span>
        <div class="status-body">
            <h1 id="status-card-title"><?= h($title) ?></h1>
            <p class="status-lead">The portal could not reach the MariaDB database yet.</p>
        </div>
    </div>
    <ol class="status-steps">
        <li>Start <strong>Apache</strong> and <strong>MySQL</strong> in the XAMPP Control Panel.</li>
        <li>Import <code>database/install.sql</code> and <code>database/demo.sql</code> in phpMyAdmin.</li>
        <li>Verify PDO MySQL and <code>app/config.local.php</code> if using a custom port or password.</li>
    </ol>
    <div class="status-actions">
        <a class="status-btn-primary" href="<?= h(url('login')) ?>">
            <span>Try again</span>
            <?php ui_icon('refresh', 'status-btn-ic'); ?>
        </a>
        <a class="status-btn-secondary" href="/phpmyadmin/">Open phpMyAdmin</a>
    </div>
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
    $needsPrivacyConsent = account_needs_privacy_consent($user);
    $welcomeActions = match ($user['role']) {
        'personnel' => [
            ['calendar', 'Complete APE profile', 'Update annual exam details', url('profile')],
            ['upload', 'Upload lab reports', 'Scan or choose PDF, JPG, PNG', url('intake', ['type' => 'laboratory'])],
            ['flask', 'View lab results', 'Reviewed panels and trends', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])],
            ['history', 'Past medical history', 'Chronological health record', url('history')],
        ],
        'ict' => [
            ['account', 'Open user directory', 'Manage provisioned DepEd accounts', url('accounts')],
            ['shield', 'Security & audit console', 'Lockouts, mail ledger & RA 10173 log', url('audit')],
        ],
        default => [
            ['report', 'Review lab reports', 'Division-categorized triage queue', url('reports')],
            ['health', 'Daily BP Rounds', 'Scan & verify division BP sheets', url('bp_rounds')],
            ['clock', 'Follow-ups & recall', 'Overdue follow-ups & high-risk recalls', url('followups')],
            ['visit', 'Record clinic visits', 'Log SOAP notes and disposition', url('visit_new')],
        ],
    };
    $changePwHref = url('security', ['prompt' => 'password']) . '#update-password';
    ?>
    <!-- Stage 1 & 1.5: Animated Lime-Green "You Are Now Logged In!" Modal -> RA 10173 Privacy Consent Modal -->
    <div class="welcome-success-overlay" data-welcome-success role="dialog" aria-modal="true" aria-labelledby="welcome-success-title">
        <div class="welcome-success-veil" aria-hidden="true"></div>

        <!-- Stage 1 Card: Login Celebration -->
        <div class="welcome-success-card" data-ws-login-card>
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
                <p class="ws-pw-note"><span class="ws-pw-mark" aria-hidden="true">*</span> Still using the temporary ICT password.</p>
                <div class="ws-action-stack">
                    <?php if ($needsPrivacyConsent): ?>
                        <button type="button" class="ws-done-btn ws-change-now-btn" data-welcome-success-done data-after-consent-href="<?= h($changePwHref) ?>">Change password</button>
                    <?php else: ?>
                        <a class="ws-done-btn ws-change-now-btn" href="<?= h($changePwHref) ?>">Change password</a>
                    <?php endif; ?>
                    <button type="button" class="ws-later-btn" data-welcome-success-done>Change later</button>
                </div>
            <?php else: ?>
                <button type="button" class="ws-done-btn" data-welcome-success-done>Done</button>
            <?php endif; ?>
        </div>

        <?php if ($needsPrivacyConsent): ?>
            <!-- Stage 1.5 Card: RA 10173 Data Privacy Consent ("SECURITY & TRUST — Your privacy matters.") -->
            <div class="privacy-consent-card" data-privacy-consent hidden>
                <div class="pc-shield-stage" aria-hidden="true">
                    <span class="pc-shield-glow"></span>
                    <svg class="pc-shield-svg" viewBox="0 0 64 64" width="60" height="60" fill="none">
                        <path class="pc-shield-outer" d="M32 5 11 13.5V30c0 13.4 8.9 24.4 21 28.5 12.1-4.1 21-15.1 21-28.5V13.5L32 5Z" fill="#eef4ff" stroke="#1440c6" stroke-width="3" stroke-linejoin="round" />
                        <path class="pc-shield-inner" d="M32 10.5 16 17v13c0 10.3 6.8 18.9 16 22.4 9.2-3.5 16-12.1 16-22.4V17l-16-6.5Z" stroke="rgba(20, 64, 198, 0.22)" stroke-width="1.5" stroke-linejoin="round" />
                        <path class="pc-shield-check" d="M23.5 32.5 29.5 38.5 41.5 25.5" stroke="#1440c6" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>

                <span class="pc-kicker pc-fx pc-fx-1">Security &amp; trust</span>
                <h2 class="pc-title pc-fx pc-fx-2" id="privacy-consent-title">Your privacy matters.</h2>
                <p class="pc-body pc-fx pc-fx-3">
                    To proceed, we need your consent to collect and process your personal and health data for the
                    <strong>Department of Education — Regional Office&nbsp;I</strong>, in accordance with the
                    <strong>Data Privacy Act of 2012 (RA&nbsp;10173)</strong>.
                </p>

                <div class="pc-notice-wrap pc-fx pc-fx-4">
                    <button type="button" class="pc-notice-toggle" data-pc-notice-toggle aria-expanded="false" aria-controls="pc-notice-panel">
                        <span>Read our Privacy Notice</span>
                        <span class="pc-notice-arrow" aria-hidden="true">→</span>
                    </button>
                    <div class="pc-notice-drawer" id="pc-notice-panel" data-pc-notice-drawer>
                        <div class="pc-notice-inner">
                            <div class="pc-notice-scroll">
                                <p><strong>1. Data Collected:</strong> Your DepEd employee profile, office assignment, Annual Physical Examination (APE) details, uploaded laboratory/ECG/X-Ray reports, vitals, and clinic consultation records.</p>
                                <p><strong>2. Security &amp; Access Controls:</strong> Uploaded clinical scans are encrypted at rest with AES-256-GCM. Only authorized DepEd RO&nbsp;I clinic personnel may review clinical records; ICT administrators have zero access to medical contents. Every staff view is logged in your RA&nbsp;10173 Record Access Log.</p>
                                <p><strong>3. Your Rights:</strong> Under RA&nbsp;10173, you may inspect your records and access history anytime, request corrections through the Medical &amp; Dental Unit, or contact the DepEd RO&nbsp;I Data Protection Officer.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <form method="post" class="pc-form pc-fx pc-fx-5" data-pc-form>
                    <?= form_action('accept_privacy_consent') ?>
                    <label class="pc-check-row" for="pc-agree-checkbox">
                        <input id="pc-agree-checkbox" type="checkbox" name="privacy_agree" value="1" class="pc-checkbox" data-pc-checkbox required>
                        <span>I agree to the collection and processing of my data.</span>
                    </label>
                    <p class="pc-error" data-pc-error role="alert" hidden></p>

                    <div class="pc-actions">
                        <button type="submit" class="pc-btn-agree" data-pc-submit disabled>
                            <span data-pc-submit-label>Agree &amp; continue</span>
                        </button>
                        <button type="submit" form="pc-decline-logout-form" class="pc-btn-decline">Sign out</button>
                    </div>
                </form>

                <form method="post" id="pc-decline-logout-form" hidden>
                    <?= form_action('logout') ?>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- Stage 2: Rack-Focus Unblur Quick-Jump Sheet (starts in soft cinema bokeh behind modal) -->
    <main class="welcome-stage is-blurred-behind" data-welcome-stage aria-labelledby="welcome-heading">
        <section class="welcome-sheet">
            <div class="welcome-hero-row">
                <div class="welcome-brand-bar welcome-fx fx-1">
                    <span class="auth-app-icon is-sm" aria-hidden="true">
                        <img src="assets/medical-logo.png" alt="">
                    </span>
                    <span class="welcome-brand-text">DepEd · Regional Office I</span>
                </div>
                <div class="welcome-greeting-row welcome-fx fx-2">
                    <div class="ios-mascot-stage is-on-blue">
                        <?php portal_mascot('welcome-mascot'); ?>
                        <span class="ios-mascot-shadow" aria-hidden="true"></span>
                    </div>
                    <div class="welcome-greeting">
                        <span class="auth-kicker">Welcome back</span>
                        <h1 class="welcome-hi" id="welcome-heading">Hi, <?= h($welcomeGreeting) ?></h1>
                    </div>
                </div>
            </div>

            <div class="welcome-body">
                <nav class="welcome-list" aria-label="Quick portal actions">
                    <?php foreach ($welcomeActions as $wIdx => [$wIcon, $wTitle, $wSub, $wHref]): ?>
                        <a class="welcome-row welcome-fx fx-p<?= (int)$wIdx + 1 ?>" href="<?= h($wHref) ?>">
                            <span class="welcome-row-ic" aria-hidden="true"><?php ui_icon($wIcon); ?></span>
                            <span class="welcome-row-copy">
                                <strong><?= h($wTitle) ?></strong>
                                <small><?= h($wSub) ?></small>
                            </span>
                            <span class="welcome-row-chev" aria-hidden="true"><?php ui_icon('chevron-right'); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php
                $wPrimaryLabel = $workspaceMode === 'employee'
                    ? 'Open My Health'
                    : ($user['role'] === 'ict' ? 'Open ICT Workspace' : 'Open Clinic Workspace');
                ?>
                <a class="auth-btn-primary welcome-fx fx-cta" href="<?= h(url(home_page($user))) ?>">
                    <span><?= h($wPrimaryLabel) ?></span>
                    <?php ui_icon('arrow-right', 'auth-btn-ic'); ?>
                </a>
                <?php if (can_switch_workspace($user)): ?>
                    <?php
                    $wAltMode = $workspaceMode === 'staff' ? 'employee' : 'staff';
                    $wAltLabel = $workspaceMode === 'staff'
                        ? 'Switch to My Health (Personal Workspace)'
                        : ($user['role'] === 'ict' ? 'Switch to ICT Workspace' : 'Switch to Clinic Workspace');
                    ?>
                    <form method="post" class="welcome-ws-switch-form welcome-fx fx-cta">
                        <?= form_action('switch_workspace', ['mode' => $wAltMode]) ?>
                        <button type="submit" class="welcome-ws-switch-btn">
                            <?php ui_icon($workspaceMode === 'staff' ? 'health' : ($user['role'] === 'ict' ? 'shield' : 'overview'), 'welcome-ws-ic'); ?>
                            <span><?= h($wAltLabel) ?></span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </main>
<?php elseif ($page === 'verify'): ?>
    <?php
    $practiceCode = $config['demo_mode'] ? ($_SESSION['demo_code'] ?? null) : null;
    $otpEmail = (string)($_SESSION['otp_email'] ?? '');
    ?>
    <main class="ios-auth-shell" aria-labelledby="verify-card-title">
        <div class="ios-auth-split">
            <!-- Desktop Institutional Brand Half (hidden on mobile <= 900px) -->
            <aside class="ios-brand-panel">
                <div class="ios-brand-top">
                    <div class="ios-brand-seal-row">
                        <span class="auth-app-icon">
                            <img src="assets/medical-logo.png" alt="">
                        </span>
                        <div class="ios-brand-org">
                            <span class="auth-kicker">DepEd · Regional Office I</span>
                            <span class="ios-brand-dept">Department of Education</span>
                        </div>
                        <span class="ios-brand-pill">Region I · Clinic</span>
                    </div>
                </div>

                <div class="ios-landing-stage">
                    <div class="ios-mascot-stage is-on-blue is-landing-mascot">
                        <span class="ios-mascot-bubble" data-mascot-bubble aria-hidden="true">Check your email!</span>
                        <?php portal_mascot('ios-landing-mascot'); ?>
                        <span class="ios-mascot-shadow" aria-hidden="true"></span>
                    </div>
                    <div class="ios-landing-headline-wrap">
                        <h2 class="ios-landing-title">Employee Health Portal</h2>
                        <p class="ios-landing-tagline">Single-use 6-digit email codes keep your laboratory results and annual exam records private.</p>
                    </div>
                    <div class="ios-brand-chips" aria-hidden="true">
                        <span class="ios-brand-chip"><?php ui_icon('lock', 'ios-chip-ic'); ?><span>One-time code</span></span>
                        <span class="ios-brand-chip"><?php ui_icon('flask', 'ios-chip-ic'); ?><span>Lab trends</span></span>
                        <span class="ios-brand-chip"><?php ui_icon('calendar', 'ios-chip-ic'); ?><span>APE profile</span></span>
                    </div>
                </div>

                <div class="ios-brand-foot-row">
                    <p class="ios-brand-foot">San Fernando City, La Union</p>
                    <span class="ios-brand-unit">Medical &amp; Dental Unit</span>
                </div>
            </aside>

            <!-- Verification Form Column -->
            <section class="ios-form-panel">
                <div class="ios-form-hero">
                    <header class="ios-mob-bar">
                        <a class="ios-back-btn" href="<?= h(url('login', ['panel' => 'signin'])) ?>" aria-label="Back to Sign In">
                            <?php ui_icon('chevron-left', 'ios-back-ic'); ?>
                            <span class="ios-back-text">Back to sign in</span>
                        </a>
                        <span class="ios-mob-brand">
                            <img src="assets/medical-logo.png" alt="" width="28" height="28">
                            <span>Employee Health</span>
                        </span>
                        <span class="ios-mob-spacer" aria-hidden="true"></span>
                    </header>

                    <div class="ios-form-header">
                        <div class="ios-mascot-stage is-on-blue-mob is-mob-only-mascot">
                            <?php portal_mascot('ios-mascot'); ?>
                            <span class="ios-mascot-shadow" aria-hidden="true"></span>
                        </div>
                        <div class="ios-form-title-col">
                            <span class="ios-gold-rule ios-desk-gold-rule" aria-hidden="true"></span>
                            <h1 class="ios-title" id="verify-card-title">Enter sign-in code</h1>
                            <p class="ios-sub">Sent to <strong><?= h($otpEmail) ?></strong></p>
                        </div>
                    </div>
                </div>

                <div class="ios-sheet">
                    <div class="ios-sheet-inner">
                        <?php if ($message): ?>
                            <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                        <?php endif; ?>

                        <?php if ($practiceCode !== null): ?>
                            <div class="ios-practice-code" role="status">
                                <span>Local practice code</span>
                                <strong class="numeric"><?= h($practiceCode) ?></strong>
                            </div>
                        <?php endif; ?>

                        <form method="post" class="ios-form" data-otp-form novalidate>
                            <?= form_action('verify_code') ?>
                            <input type="hidden" name="code" value="" data-otp-value>

                            <div class="ios-field">
                                <span class="ios-label">6-digit verification code</span>
                                <div class="otp-grid" data-otp-group>
                                    <?php for ($i = 0; $i < 6; $i++): ?>
                                        <input class="otp-digit" type="text" inputmode="numeric" maxlength="1"
                                               pattern="[0-9]" data-otp-digit
                                               autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>"
                                               aria-label="Digit <?= $i + 1 ?> of 6" <?= $i === 0 ? 'autofocus' : '' ?>>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <p class="ios-field-error" data-otp-error role="alert" hidden></p>

                            <div class="ios-actions">
                                <button type="submit" class="auth-btn-primary" data-loading-label="Verifying…">
                                    <span data-btn-label>Verify &amp; sign in</span>
                                    <?php ui_icon('arrow-right', 'auth-btn-ic'); ?>
                                </button>
                                <button type="submit" form="resend-signin-code-form" class="auth-btn-secondary" data-loading-label="Resending code…">
                                    <?php ui_icon('refresh', 'auth-btn-ic'); ?>
                                    <span data-btn-label>Resend code</span>
                                </button>
                            </div>
                        </form>

                        <form method="post" id="resend-signin-code-form" hidden>
                            <?= form_action('send_code', ['email' => $otpEmail]) ?>
                        </form>

                        <p class="ios-foot-note">
                            Wrong email? <a href="<?= h(url('login', ['panel' => 'signin'])) ?>">Return to Sign In</a>
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </main>
<?php else: ?>
    <?php
    $contactIct = is_array($_SESSION['signin_contact_ict'] ?? null) ? $_SESSION['signin_contact_ict'] : null;
    unset($_SESSION['signin_contact_ict']);
    $showSigninStage = query('panel') === 'signin' || $message !== null || $contactIct !== null;

    $savedSigninEmail = (string)($_SESSION['signin_email'] ?? '');
    unset($_SESSION['signin_email']);
    $signinDomain = registration_email_domain($config);
    // Display only the username prefix when the saved address ends with the primary domain.
    $displaySigninInput = $savedSigninEmail;
    if (str_ends_with(strtolower($displaySigninInput), '@' . strtolower($signinDomain))) {
        $displaySigninInput = substr($displaySigninInput, 0, -strlen('@' . $signinDomain));
    }
    $manilaHour = (int)(new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('G');
    $timeGreeting = $manilaHour < 12 ? 'Good morning!' : ($manilaHour < 18 ? 'Good afternoon!' : 'Good evening!');

    // Shared Sign-In form markup used by both desktop direct sign-in (?page=login) and mobile/dedicated ?panel=signin.
    $renderSigninForm = static function (bool $autofocusEmail = false) use ($contactIct, $message, $signinDomain, $displaySigninInput): void {
        ?>
        <?php if ($contactIct): ?>
            <?php $isDisabledAcc = ($contactIct['reason'] ?? '') === 'disabled'; ?>
            <div class="ios-alert-box" role="alert">
                <span class="ios-alert-ic" aria-hidden="true"><?php ui_icon('alert'); ?></span>
                <div class="ios-alert-copy">
                    <strong><?= $isDisabledAcc ? 'Account disabled' : 'Email not registered' ?></strong>
                    <p>
                        <?php if ($isDisabledAcc): ?>
                            <code><?= h($contactIct['email']) ?></code> is currently disabled. Contact the <strong>DepEd RO I – ICT Unit (ORD)</strong> to restore access.
                        <?php else: ?>
                            <code><?= h($contactIct['email']) ?></code> is not in the portal yet. Contact the <strong>DepEd RO I – ICT Unit (ORD)</strong> to provision your account.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        <?php elseif ($message): ?>
            <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
        <?php endif; ?>

        <form method="post" class="ios-form signin-mascot-form" novalidate>
            <?php form_action('signin'); ?>

            <!-- Unified iOS Compound DepEd Email Input -->
            <div class="ios-field">
                <label class="ios-label" for="signin-email-input">DepEd email</label>
                <div class="ios-input-box is-email">
                    <input class="ios-input"
                           id="signin-email-input"
                           type="text"
                           name="email"
                           inputmode="email"
                           autocomplete="username"
                           maxlength="190"
                           placeholder="username"
                           data-email-local-input
                           data-email-domain="<?= h($signinDomain) ?>"
                           value="<?= h($displaySigninInput) ?>"
                           required<?= $autofocusEmail ? ' autofocus' : '' ?>>
                    <span class="ios-domain-tag" aria-hidden="true">@<?= h($signinDomain) ?></span>
                </div>
            </div>

            <!-- Unified iOS Password Input with Auto-Reveal Clear, Eye Toggle & Caps Lock Hint -->
            <div class="ios-field is-pw-field">
                <div class="ios-label-row">
                    <label class="ios-label" for="signin-password">Password</label>
                    <button type="button" class="ios-clear-btn" data-pw-clear="signin-password" tabindex="-1">Clear</button>
                </div>
                <div class="ios-input-box is-pw">
                    <input class="ios-input"
                           id="signin-password"
                           type="password"
                           name="password"
                           maxlength="128"
                           autocomplete="current-password"
                           placeholder="Enter password">
                    <button type="button" class="ios-eye-btn" data-pw-toggle="signin-password" aria-label="Show password" aria-pressed="false">
                        <span class="pw-eye-show"><?php ui_icon('eye', 'ios-eye-ic'); ?></span>
                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off', 'ios-eye-ic'); ?></span>
                    </button>
                </div>
                <p class="ios-caps-hint" data-caps-hint role="status" hidden>
                    <?php ui_icon('alert', 'ios-caps-ic'); ?>
                    <span>Caps Lock is on</span>
                </p>
            </div>

            <!-- Primary Password Sign-In first in DOM so Enter key submits password login -->
            <div class="ios-actions">
                <button type="submit" name="signin_mode" value="password" class="auth-btn-primary" data-loading-label="Signing in…">
                    <span data-btn-label>Sign in</span>
                    <?php ui_icon('arrow-right', 'auth-btn-ic'); ?>
                </button>
                <div class="ios-or-divider" aria-hidden="true"><span>or</span></div>
                <button type="submit" name="signin_mode" value="otp" class="auth-btn-secondary" data-loading-label="Sending code…">
                    <?php ui_icon('mail', 'auth-btn-ic'); ?>
                    <span data-btn-label>Sign in with 6-digit email code</span>
                </button>
            </div>
        </form>

        <p class="ios-foot-note">
            Need access or a password reset? Contact <strong>DepEd RO&nbsp;I – ICT Unit&nbsp;(ORD)</strong>.
        </p>
        <?php
    };
    ?>

    <?php if (!$showSigninStage): ?>
        <!-- Sculpted Desktop Studio Frame (Direct Sign-In) + Native iOS Mobile Entry Sheet -->
        <main class="ios-auth-shell is-landing" aria-labelledby="hero-headline">
            <div class="ios-landing-split">
                <section class="ios-landing-brand">
                    <div class="ios-brand-seal-row">
                        <span class="auth-app-icon is-hero" aria-hidden="true">
                            <img src="assets/medical-logo.png" alt="">
                        </span>
                        <div class="ios-brand-org">
                            <span class="auth-kicker">DepEd · Regional Office I</span>
                            <span class="ios-brand-dept">Department of Education</span>
                        </div>
                        <span class="ios-brand-pill">Region I · Clinic</span>
                    </div>

                    <div class="ios-landing-stage">
                        <div class="ios-mascot-stage is-on-blue is-landing-mascot">
                            <span class="ios-mascot-bubble" data-mascot-bubble aria-hidden="true"><?= h($timeGreeting) ?></span>
                            <?php portal_mascot('ios-landing-mascot'); ?>
                            <span class="ios-mascot-shadow" aria-hidden="true"></span>
                        </div>
                        <div class="ios-landing-headline-wrap">
                            <h1 class="ios-landing-title" id="hero-headline">Employee Health Portal</h1>
                            <p class="ios-landing-tagline">DepEd Region&nbsp;I clinic &amp; Annual Physical Exam portal.</p>
                        </div>
                        <div class="ios-brand-chips" aria-hidden="true">
                            <span class="ios-brand-chip"><?php ui_icon('flask', 'ios-chip-ic'); ?><span>Lab trends</span></span>
                            <span class="ios-brand-chip"><?php ui_icon('calendar', 'ios-chip-ic'); ?><span>APE profile</span></span>
                            <span class="ios-brand-chip"><?php ui_icon('message', 'ios-chip-ic'); ?><span>Consults</span></span>
                        </div>
                    </div>

                    <div class="ios-brand-foot-row">
                        <p class="ios-brand-foot">San Fernando City, La Union</p>
                        <span class="ios-brand-unit">Medical &amp; Dental Unit</span>
                    </div>
                </section>

                <section class="ios-landing-sheet">
                    <!-- Mobile Native iOS Welcome Sheet (visible <= 900px; untouched mobile UX) -->
                    <div class="ios-landing-sheet-inner ios-mob-landing-cta">
                        <span class="ios-gold-rule" aria-hidden="true"></span>
                        <h2 class="ios-sheet-title">Sign in to continue</h2>
                        <p class="ios-sheet-desc">
                            Access clinic-reviewed lab results, your Annual Physical Exam profile, and private regional clinic consultations.
                        </p>

                        <a class="auth-btn-primary is-hero-cta" href="<?= h(url('login', ['panel' => 'signin'])) ?>">
                            <span>Continue with DepEd email</span>
                            <?php ui_icon('arrow-right', 'auth-btn-ic'); ?>
                        </a>

                        <p class="ios-sheet-footnote">
                            <?php ui_icon('lock', 'ios-footnote-ic'); ?>
                            <span>Official <strong>@<?= h($signinDomain) ?></strong> accounts are issued by <strong>DepEd RO&nbsp;I – ICT Unit</strong>.</span>
                        </p>
                    </div>

                    <!-- Desktop Immediate Sign-In Workspace (visible > 900px; zero wasted click or empty space) -->
                    <div class="ios-desk-signin">
                        <div class="ios-desk-head">
                            <span class="ios-gold-rule" aria-hidden="true"></span>
                            <h2 class="ios-title">Welcome back</h2>
                            <p class="ios-sub">Sign in with your DepEd account</p>
                        </div>
                        <?php $renderSigninForm(false); ?>
                    </div>
                </section>
            </div>
        </main>
    <?php else: ?>
        <!-- Sculpted Desktop Studio Frame + Zero-Scroll Native iOS Mobile Sign-In -->
        <main class="ios-auth-shell" aria-labelledby="signin-card-title">
            <div class="ios-auth-split">
                <!-- Desktop Institutional Brand Half (hidden on mobile <= 900px) -->
                <aside class="ios-brand-panel">
                    <div class="ios-brand-top">
                        <div class="ios-brand-seal-row">
                            <span class="auth-app-icon is-hero">
                                <img src="assets/medical-logo.png" alt="">
                            </span>
                            <div class="ios-brand-org">
                                <span class="auth-kicker">DepEd · Regional Office I</span>
                                <span class="ios-brand-dept">Department of Education</span>
                            </div>
                            <span class="ios-brand-pill">Region I · Clinic</span>
                        </div>
                    </div>

                    <div class="ios-landing-stage">
                        <div class="ios-mascot-stage is-on-blue is-landing-mascot">
                            <span class="ios-mascot-bubble" data-mascot-bubble aria-hidden="true"><?= h($timeGreeting) ?></span>
                            <?php portal_mascot('ios-landing-mascot'); ?>
                            <span class="ios-mascot-shadow" aria-hidden="true"></span>
                        </div>
                        <div class="ios-landing-headline-wrap">
                            <h2 class="ios-landing-title">Employee Health Portal</h2>
                            <p class="ios-landing-tagline">DepEd Region&nbsp;I clinic &amp; Annual Physical Exam portal.</p>
                        </div>
                        <div class="ios-brand-chips" aria-hidden="true">
                            <span class="ios-brand-chip"><?php ui_icon('flask', 'ios-chip-ic'); ?><span>Lab trends</span></span>
                            <span class="ios-brand-chip"><?php ui_icon('calendar', 'ios-chip-ic'); ?><span>APE profile</span></span>
                            <span class="ios-brand-chip"><?php ui_icon('message', 'ios-chip-ic'); ?><span>Consults</span></span>
                        </div>
                    </div>

                    <div class="ios-brand-foot-row">
                        <p class="ios-brand-foot">San Fernando City, La Union</p>
                        <span class="ios-brand-unit">Medical &amp; Dental Unit</span>
                    </div>
                </aside>

                <!-- Sign-In Form Column -->
                <section class="ios-form-panel">
                    <div class="ios-form-hero">
                        <header class="ios-mob-bar is-mob-only-bar">
                            <a class="ios-back-btn" href="<?= h(url('login')) ?>" aria-label="Back to portal home">
                                <?php ui_icon('chevron-left', 'ios-back-ic'); ?>
                                <span class="ios-back-text">Back to portal</span>
                            </a>
                            <span class="ios-mob-brand">
                                <img src="assets/medical-logo.png" alt="" width="28" height="28">
                                <span>Employee Health</span>
                            </span>
                            <span class="ios-mob-spacer" aria-hidden="true"></span>
                        </header>

                        <div class="ios-form-header">
                            <div class="ios-mascot-stage is-on-blue-mob is-mob-only-mascot">
                                <?php portal_mascot('ios-mascot'); ?>
                                <span class="ios-mascot-shadow" aria-hidden="true"></span>
                            </div>
                            <div class="ios-form-title-col">
                                <span class="ios-gold-rule ios-desk-gold-rule" aria-hidden="true"></span>
                                <h1 class="ios-title" id="signin-card-title">Welcome back</h1>
                                <p class="ios-sub">Sign in with your DepEd account</p>
                            </div>
                        </div>
                    </div>

                    <div class="ios-sheet">
                        <div class="ios-sheet-inner">
                            <?php $renderSigninForm(true); ?>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    <?php endif; ?>
<?php endif; ?>
