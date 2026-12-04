<?php
/**
 * Authentication, Multi-Step Create Account, Welcome Splash, Setup, and Problem screens.
 *
 * Full unauthenticated + onboarding flow:
 * - 'login':             Clean DepEd RO I Hero landing (enhanced-logo.png monolith + Sign in / Create Account).
 * - 'register':          Create Account Step 1 (Name fields, Role at DepEd, Designated office with
 *                        21-office searchable combobox + "Search offices" button for employees,
 *                        and automatic read-only "ICT Unit" / "Clinic" for staff).
 * - 'register_email':    Create Account Step 2 (Mascot greeting + split DepEd email pill input).
 * - 'register_verify':   Create Account Step 3 (Locked split DepEd email + 6-box Generated Code OTP + Regenerate).
 * - 'register_password': Create Account Step 4 (Password + Confirm with Clear/Eye toggles, live 3-bar strength meter, checklist).
 * - 'welcome':           Authenticated Welcome! onboarding splash with role-tailored quick-action pills + Continue.
 * - 'verify':            Existing Sign-In 6-digit OTP verification screen.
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
<?php elseif ($page === 'verify'): ?>
    <?php
    $practiceCode = $config['demo_mode'] ? ($_SESSION['demo_code'] ?? null) : null;
    $regSummary = is_array($_SESSION['registration'] ?? null) ? $_SESSION['registration'] : null;
    ?>
    <div class="auth-heading">
        <h1>Enter your sign-in code</h1>
        <p><?= $practiceCode !== null
            ? 'Enter the six-digit practice code to open your workspace.'
            : 'If your account is active, check your inbox for a six-digit code. It expires after five minutes.' ?></p>
    </div>
    <?php if ($regSummary): ?>
        <div class="reg-carry-banner">
            <strong><?= h($regSummary['full_name']) ?></strong>
            <span><?= h($regSummary['role_label']) ?> · <?= h($regSummary['office']) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($practiceCode !== null): ?>
        <p class="demo-code"><span>Local practice code</span><strong><?= h($practiceCode) ?></strong></p>
    <?php endif; ?>
    <form method="post" class="stack auth-form">
        <?php form_action('verify_code'); ?>
        <label>One-time code
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
        </label>
        <button type="submit" class="button primary">Verify and sign in</button>
    </form>
    <div class="actions auth-links">
        <form method="post">
            <?php form_action('send_code', ['email' => $_SESSION['otp_email']]); ?>
            <button type="submit" class="quiet">Request a new code</button>
        </form>
        <a class="quiet" href="<?= h(url($regSummary ? 'register_email' : 'login', $regSummary ? [] : ['panel' => 'signin'])) ?>"><?= $regSummary ? 'Change DepEd email' : 'Use another email' ?></a>
    </div>
<?php elseif ($page === 'welcome' && $user): ?>
    <?php
    // Step 5: Authenticated Welcome! onboarding splash centered over the soft sky-teal backdrop.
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
    $welcomeActions = match ($user['role']) {
        'personnel' => [
            ['COMPLETE YOUR APE PROFILE', url('profile')],
            ['UPLOAD LAB REPORTS', url('intake')],
            ['COMPARE HEALTH RESULTS', url('health')],
            ['TRACK YOUR APE STATUS', url('reports')],
        ],
        'ict' => [
            ['OPEN USER DIRECTORY', url('accounts')],
            ['MANAGE STAFF ACCOUNTS', url('accounts')],
        ],
        default => [
            ['REVIEW LAB REPORTS', url('reports')],
            ['UPLOAD LAB REPORTS', url('intake')],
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

    <!-- Stage 1: Animated "Account Created" Success Indicator Overlay (reveals Welcome monolith on Done) -->
    <div class="welcome-success-overlay" data-welcome-success role="dialog" aria-modal="true" aria-labelledby="welcome-success-title">
        <div class="welcome-success-veil" aria-hidden="true"></div>
        <div class="welcome-success-card">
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
            <h2 class="ws-title" id="welcome-success-title">Account Created!</h2>
            <p class="ws-sub">Your DepEd Employee Health account has been set up successfully.</p>
            <p class="ws-account-pill"><?= h($user['display_name']) ?> · <?= h($user['email']) ?></p>
            <button type="button" class="ws-done-btn" data-welcome-success-done>Done</button>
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
<?php elseif (in_array($page, ['register', 'register_email', 'register_verify', 'register_password'], true)): ?>
    <?php
    // Shared split backdrop + warm-gold-to-ivory monolith for Create Account steps 1 through 4.
    $draft = $_SESSION['register_draft'] ?? ($_SESSION['registration'] ?? []);
    unset($_SESSION['register_draft']);
    $draftSex = isset(REGISTRATION_SEX_OPTIONS[$draft['sex'] ?? '']) ? (string)$draft['sex'] : '';
    $draftRole = isset(REGISTRATION_ROLES[$draft['role'] ?? '']) ? (string)$draft['role'] : 'personnel';
    $draftOffice = (string)($draft['office'] ?? '');
    if ($draftRole === 'personnel' && !in_array($draftOffice, DEPED_OFFICES, true)) {
        $draftOffice = '';
    }
    $isStaffRole = isset(STAFF_OFFICES[$draftRole]);
    $staffOfficeValue = STAFF_OFFICES[$draftRole] ?? '';

    $reg = is_array($_SESSION['registration'] ?? null) ? $_SESSION['registration'] : null;
    $greetingName = registration_greeting_name((string)($reg['first_name'] ?? ''), (string)($reg['sex'] ?? ''));
    $emailDomain = registration_email_domain($config);
    $savedEmailInput = (string)($_SESSION['register_email_input'] ?? ($reg['email_local'] ?? ''));
    unset($_SESSION['register_email_input']);
    // If a full email was saved on validation retry, display just the local username when it matches the suffix.
    if (str_ends_with(strtolower($savedEmailInput), '@' . strtolower($emailDomain))) {
        $savedEmailInput = substr($savedEmailInput, 0, -strlen('@' . $emailDomain));
    }

    $regEmail = (string)($reg['email'] ?? ($_SESSION['otp_email'] ?? ''));
    $displayEmail = (string)($reg['display_email'] ?? $regEmail);
    $regEmailParts = str_contains($displayEmail, '@') ? explode('@', $displayEmail, 2) : [$savedEmailInput, $emailDomain];
    $practiceCode = $config['demo_mode'] ? ($_SESSION['demo_code'] ?? null) : null;
    $showMonolithTagline = $page !== 'register';

    $backHref = match ($page) {
        'register_email' => url('register'),
        'register_verify' => url('register_email'),
        'register_password' => url('register_email'),
        default => url('login'),
    };
    $backLabel = match ($page) {
        'register_email' => 'Back to Create Account details',
        'register_verify' => 'Back to DepEd email entry',
        'register_password' => 'Back to DepEd email verification',
        default => 'Back to portal home',
    };
    ?>
    <div class="hero-backdrop" aria-hidden="true">
        <span class="hero-glow hero-glow-top"></span>
        <span class="hero-glow hero-glow-streak"></span>
        <span class="hero-plus hero-plus-bottom"></span>
    </div>

    <main class="hero-canvas hero-canvas-form">
        <!-- Left warm-gold-to-ivory monolith anchored consistently across Steps 1-4 -->
        <aside class="hero-monolith <?= $showMonolithTagline ? 'hero-monolith-tagged' : '' ?> hero-blur-reveal hero-d1">
            <span class="hero-plus hero-plus-monolith" aria-hidden="true"></span>
            <div class="hero-monolith-inner">
                <img class="hero-logo hero-blur-reveal hero-d2"
                     src="assets/enhanced-logo.png"
                     alt="Department of Education Region I — Employee Health Portal">
                <?php if ($showMonolithTagline): ?>
                    <p class="monolith-tagline hero-blur-reveal hero-d3" aria-hidden="true">
                        <span class="monolith-tag-top">ACCESS YOUR</span>
                        <span class="monolith-tag-bottom">HEALTH RECORDS</span>
                    </p>
                <?php endif; ?>
            </div>
        </aside>

        <section class="reg-column <?= $page === 'register' ? 'reg-column-wide' : '' ?>" aria-labelledby="reg-card-title">
            <?php if ($page === 'register'): ?>
                <!-- Step 1 Header: Circular Back button beside compact ACCESS YOUR / HEALTH RECORDS lockup -->
                <div class="reg-header-row hero-blur-reveal hero-d2">
                    <a class="reg-back-btn" href="<?= h($backHref) ?>" aria-label="<?= h($backLabel) ?>">
                        <?php ui_icon('chevron-left', 'reg-back-icon'); ?>
                    </a>
                    <div class="reg-brand-headline" aria-hidden="true">
                        <span class="hero-line-gold">ACCESS YOUR</span>
                        <span class="hero-line-blue">HEALTH RECORDS</span>
                    </div>
                </div>

                <!-- Step 1: Create Account Card -->
                <div class="reg-card hero-blur-reveal hero-d3">
                    <h1 class="reg-title" id="reg-card-title">Create Account</h1>
                    <?php if ($message): ?>
                        <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                    <?php endif; ?>

                    <form method="post" class="reg-form" data-register-form novalidate>
                        <?= form_action('register_start') ?>

                        <!-- 3-column Name inputs ordered First -> Middle -> Last; auto-uppercased immediately as typed -->
                        <div class="reg-name-grid">
                            <label class="reg-field">
                                <span class="reg-label">FIRST NAME</span>
                                <input class="reg-name-input" type="text" name="first_name" maxlength="60"
                                       autocomplete="given-name" autocapitalize="characters" data-force-uppercase
                                       value="<?= h($draft['first_name'] ?? '') ?>" required>
                            </label>
                            <label class="reg-field">
                                <span class="reg-label">MIDDLE NAME</span>
                                <input class="reg-name-input" type="text" name="middle_name" maxlength="60"
                                       autocomplete="additional-name" autocapitalize="characters" placeholder="OPTIONAL" data-force-uppercase
                                       value="<?= h($draft['middle_name'] ?? '') ?>">
                            </label>
                            <label class="reg-field">
                                <span class="reg-label">LAST NAME</span>
                                <input class="reg-name-input" type="text" name="last_name" maxlength="60"
                                       autocomplete="family-name" autocapitalize="characters" data-force-uppercase
                                       value="<?= h($draft['last_name'] ?? '') ?>" required>
                            </label>
                        </div>

                        <!-- Sex selector (Male / Female): drives personalized "Hi, Sir / Ma'am <FirstName>!" greeting -->
                        <fieldset class="reg-field reg-sex-fieldset">
                            <legend class="reg-label">SEX</legend>
                            <div class="reg-sex-toggle" role="radiogroup" aria-label="Sex">
                                <?php foreach (REGISTRATION_SEX_OPTIONS as $sexValue => $sexLabel): ?>
                                    <label class="reg-sex-option">
                                        <input type="radio" name="sex" value="<?= h($sexValue) ?>"
                                               <?= $draftSex === $sexValue ? 'checked' : '' ?> required>
                                        <span><?= h($sexLabel) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <?php
                        // All 21 official DEPED_OFFICES organized into 4 color-coded functional clusters
                        // so employees see every office at once with one-tap checkbox selection and zero dropdown scrolling.
                        $officeClusters = [
                            [
                                'id' => 'admin',
                                'title' => 'Administrative Division',
                                'items' => [
                                    ['Administrative Division', 'Admin Main'],
                                    ['Admin – Asset Management', 'Asset Management'],
                                    ['Admin – Cash Section', 'Cash Section'],
                                    ['Admin – General Services Unit', 'General Services'],
                                    ['Admin – Payroll Services Unit', 'Payroll Services'],
                                    ['Admin – Procurement Unit', 'Procurement'],
                                    ['Admin – Records Section', 'Records Section'],
                                ],
                            ],
                            [
                                'id' => 'div',
                                'title' => 'Functional Divisions',
                                'items' => [
                                    ['Education Support Services Division (ESSD)', 'ESSD · Support'],
                                    ['Field Technical Assistance Division (FTAD)', 'FTAD · Tech Assist'],
                                    ['Finance Division', 'Finance Division'],
                                    ['Human Resources Development Division (HRDD)', 'HRDD · HR'],
                                    ['Policy Planning and Research Division (PPRD)', 'PPRD · Planning'],
                                    ['Quality Assurance Division (QAD)', 'QAD · Quality'],
                                ],
                            ],
                            [
                                'id' => 'ord',
                                'title' => 'Office of the Regional Director',
                                'items' => [
                                    ['Office of the Regional Director', 'Regional Director (ORD)'],
                                    ['Office of the Assistant Regional Director', 'Asst. Regional Director'],
                                    ['ORD – ICT Unit', 'ICT Unit'],
                                    ['ORD – Legal Unit', 'Legal Unit'],
                                    ['ORD – Public Affairs Unit (PAU)', 'Public Affairs (PAU)'],
                                ],
                            ],
                            [
                                'id' => 'clmd',
                                'title' => 'Curriculum & Learning (CLMD)',
                                'items' => [
                                    ['Curriculum & Learning Management Division (CLMD)', 'CLMD Main'],
                                    ['CLMD – Learning Resource Management Section (LRMS)', 'LRMS'],
                                    ['CLMD – National Educations Academy of the Philippines (NEAP-R1)', 'NEAP-R1'],
                                ],
                            ],
                        ];
                        ?>
                        <!-- Collapsible Color-Coded Mega-Dropdown + Instant Search (hidden until user opens dropdown or clicks Search) -->
                        <fieldset class="reg-field reg-office-fieldset" data-office-field>
                            <div class="reg-office-top">
                                <legend class="reg-label" id="designated-office-label">DESIGNATED OFFICE</legend>
                            </div>

                            <!-- Sleek Compact Dropdown Trigger + Search Offices Button -->
                            <div class="reg-office-controls">
                                <button type="button"
                                        class="reg-office-trigger <?= $draftOffice === '' ? 'is-placeholder' : '' ?>"
                                        data-office-dropdown-trigger
                                        aria-labelledby="designated-office-label"
                                        aria-haspopup="true"
                                        aria-expanded="false"
                                        aria-controls="office-mega-panel">
                                    <span class="reg-office-trigger-text" data-office-trigger-text><?= h($draftOffice !== '' ? $draftOffice : 'Select your designated office') ?></span>
                                    <span class="reg-caret" aria-hidden="true"></span>
                                </button>
                                <button type="button" class="reg-office-search-btn" data-office-dropdown-search-btn>
                                    <?php ui_icon('search', 'reg-search-icon'); ?>
                                    <span>Search offices</span>
                                </button>
                            </div>

                            <!-- Collapsible Color-Coded 21-Office Checkbox Panel (hidden by default until opened) -->
                            <div class="reg-office-mega-panel" id="office-mega-panel" data-office-mega-panel hidden>
                                <div class="reg-mega-head">
                                    <div class="reg-office-live-search">
                                        <?php ui_icon('search', 'reg-live-search-ic'); ?>
                                        <input type="search"
                                               class="reg-live-search-input"
                                               data-office-live-search
                                               placeholder="Search office or unit…"
                                               aria-label="Search designated office"
                                               autocomplete="off">
                                        <button type="button" class="reg-live-search-clear" data-office-search-clear aria-label="Clear office search" hidden>×</button>
                                    </div>
                                    <button type="button" class="reg-mega-close" data-office-mega-close aria-label="Close designated office picker">Done</button>
                                </div>

                                <div class="reg-office-matrix" role="radiogroup" aria-label="Designated office" data-office-matrix>
                                    <?php foreach ($officeClusters as $cluster): ?>
                                        <div class="reg-office-cat is-cat-<?= h($cluster['id']) ?>" data-office-cat>
                                            <div class="reg-office-cat-head">
                                                <span class="reg-office-cat-dot" aria-hidden="true"></span>
                                                <span><?= h($cluster['title']) ?></span>
                                            </div>
                                            <div class="reg-office-chips">
                                                <?php foreach ($cluster['items'] as [$officialName, $shortLabel]):
                                                    $isChecked = $draftOffice === $officialName;
                                                    $searchHaystack = strtolower($officialName . ' ' . $shortLabel . ' ' . $cluster['title']);
                                                ?>
                                                    <label class="reg-office-chip" title="<?= h($officialName) ?>" data-office-chip data-office-haystack="<?= h($searchHaystack) ?>">
                                                        <input type="radio"
                                                               name="office"
                                                               value="<?= h($officialName) ?>"
                                                               data-office-radio
                                                               <?= $isChecked ? 'checked' : '' ?>
                                                               required>
                                                        <span class="reg-office-pill">
                                                            <span class="reg-cb-box" aria-hidden="true"></span>
                                                            <span class="reg-cb-text"><?= h($shortLabel) ?></span>
                                                        </span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <p class="reg-office-no-match" data-office-no-match hidden>No matching office found. Try another keyword or clear search.</p>
                            </div>

                            <noscript>
                                <select name="office" class="reg-noscript-select" aria-label="Select your designated office">
                                    <option value="">Select your designated office</option>
                                    <?php foreach (DEPED_OFFICES as $officeName): ?>
                                        <option value="<?= h($officeName) ?>" <?= $draftOffice === $officeName ? 'selected' : '' ?>><?= h($officeName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </noscript>

                            <p class="reg-field-error" data-office-error role="alert" hidden></p>
                        </fieldset>

                        <div class="reg-actions">
                            <button type="submit" class="reg-next-btn">
                                <span class="reg-next-text">NEXT</span>
                                <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                            </button>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <!-- Steps 2, 3, and 4 Header: Back button + Mascot + Dynamic Greeting -->
                <div class="reg-mascot-header hero-blur-reveal hero-d2">
                    <a class="reg-back-btn" href="<?= h($backHref) ?>" aria-label="<?= h($backLabel) ?>">
                        <?php ui_icon('chevron-left', 'reg-back-icon'); ?>
                    </a>
                    <div class="reg-mascot-pair">
                        <?php portal_mascot('reg-mascot-img'); ?>
                        <div class="reg-greeting">
                            <p class="reg-greeting-title">Hi, <?= h($greetingName) ?>!</p>
                            <?php if ($page === 'register_password'): ?>
                                <p class="reg-greeting-sub reg-greeting-lock">
                                    <?php ui_icon('lock', 'reg-lock-icon'); ?>
                                    <span>CREATE A PASSWORD</span>
                                </p>
                            <?php else: ?>
                                <p class="reg-greeting-sub">YOU’RE ALMOST THERE!</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($page === 'register_email'): ?>
                    <!-- Step 2: Email Verification — Enter DepEd Email -->
                    <div class="reg-card reg-card-email hero-blur-reveal hero-d3">
                        <h1 class="reg-card-heading" id="reg-card-title">Email Verification</h1>
                        <?php if ($message): ?>
                            <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                        <?php endif; ?>

                        <form method="post" class="reg-form">
                            <?= form_action('register_send_code') ?>
                            <div class="reg-field">
                                <label class="reg-label" for="deped-email-local">DEPED EMAIL</label>
                                <div class="reg-email-pill-row">
                                    <input class="reg-blue-pill-input"
                                           id="deped-email-local"
                                           type="text"
                                           name="email_local"
                                           maxlength="120"
                                           autocomplete="username"
                                           placeholder="DepEd email username"
                                           data-email-local-input
                                           data-email-domain="<?= h($emailDomain) ?>"
                                           value="<?= h($savedEmailInput) ?>"
                                           required
                                           autofocus>
                                    <span class="reg-domain-pill" aria-label="Email domain">@<?= h($emailDomain) ?></span>
                                    <button type="submit" class="reg-next-btn reg-send-btn">
                                        <span class="reg-next-text">SEND</span>
                                        <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                                    </button>
                                </div>
                            </div>
                        </form>

                        <?php if ($reg): ?>
                            <div class="reg-carry-strip">
                                <span><strong><?= h($reg['full_name']) ?></strong> · <?= h($reg['role_label']) ?> · <?= h($reg['office']) ?></span>
                                <a class="reg-carry-edit" href="<?= h(url('register')) ?>">Edit details</a>
                            </div>
                        <?php endif; ?>

                        <?php if ($reg && in_array($reg['role'], ['ict', 'clinic'], true)): ?>
                            <p class="reg-auth-hint">
                                <?= $reg['role'] === 'ict' ? 'ICT' : 'Clinic' ?> workspace access uses existing role authorization.
                                <?php if ($config['demo_mode']): ?>
                                    Practice username: <code><?= $reg['role'] === 'ict' ? 'ict' : 'nurse' ?></code><?= $reg['role'] === 'clinic' ? ' or <code>doctor</code>' : '' ?>.
                                <?php endif; ?>
                            </p>
                        <?php elseif ($config['demo_mode']): ?>
                            <p class="reg-auth-hint">Practice mode is active. Enter any username to generate a local 6-digit verification code for <code>@<?= h($emailDomain) ?></code>.</p>
                        <?php endif; ?>
                    </div>

                <?php elseif ($page === 'register_verify'): ?>
                    <!-- Step 3: Email Verification — 6-Digit Generated Code -->
                    <div class="reg-card reg-card-verify hero-blur-reveal hero-d3">
                        <h1 class="reg-card-heading" id="reg-card-title">Email Verification</h1>
                        <?php if ($message): ?>
                            <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                        <?php endif; ?>

                        <div class="reg-field">
                            <span class="reg-label">DEPED EMAIL</span>
                            <div class="reg-email-locked-row">
                                <span class="reg-blue-pill-static"><?= h($regEmailParts[0]) ?></span>
                                <span class="reg-domain-pill">@<?= h($regEmailParts[1] ?? $emailDomain) ?></span>
                            </div>
                        </div>

                        <!-- Separate form for Regenerate Code button (avoids nested HTML forms) -->
                        <form id="register-resend-form" method="post" class="otp-resend-form">
                            <?= form_action('register_resend_code') ?>
                        </form>

                        <form method="post" class="reg-form" data-otp-form>
                            <?= form_action('register_verify_code') ?>
                            <input type="hidden" name="code" value="" data-otp-value>

                            <div class="otp-box">
                                <p class="otp-box-title">
                                    <span class="otp-q-badge" aria-hidden="true">?</span>
                                    <strong>Generated Code</strong>
                                </p>
                                <p class="otp-box-sub">Open your email <strong><?= h($displayEmail) ?></strong></p>
                                <?php if ($practiceCode !== null): ?>
                                    <p class="otp-practice-pill">
                                        <span>Local practice code</span>
                                        <strong><?= h($practiceCode) ?></strong>
                                    </p>
                                <?php endif; ?>

                                <!-- 6 interactive numeric OTP boxes controlled by app.js ([data-otp-group]) -->
                                <div class="otp-grid" data-otp-group role="group" aria-label="6-digit verification code">
                                    <?php for ($i = 0; $i < 6; $i++): ?>
                                        <input type="text"
                                               class="otp-digit"
                                               data-otp-digit="<?= $i ?>"
                                               inputmode="numeric"
                                               pattern="[0-9]"
                                               maxlength="1"
                                               autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>"
                                               aria-label="Digit <?= $i + 1 ?> of 6"
                                               <?= $i === 0 ? 'autofocus' : '' ?>>
                                    <?php endfor; ?>
                                </div>
                                <p class="reg-field-error" data-otp-error role="alert" hidden></p>
                            </div>

                            <div class="reg-actions reg-actions-split otp-footer-actions">
                                <button type="submit" form="register-resend-form" class="reg-resend-btn">
                                    <?php ui_icon('refresh', 'reg-resend-icon'); ?>
                                    <span>Regenerate code</span>
                                </button>
                                <button type="submit" class="reg-next-btn reg-send-btn">
                                    <span class="reg-next-text">SEND</span>
                                    <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                                </button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <!-- Step 4: Create a Password -->
                    <div class="reg-card reg-card-password hero-blur-reveal hero-d3">
                        <h1 class="sr-only" id="reg-card-title">Create a Password</h1>
                        <?php if ($message): ?>
                            <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
                        <?php endif; ?>

                        <form method="post" class="reg-form" data-password-form novalidate>
                            <?= form_action('register_set_password') ?>

                            <div class="reg-field">
                                <div class="pw-label-row">
                                    <label class="reg-label" for="reg-password">ENTER PASSWORD</label>
                                    <button type="button" class="pw-clear-btn" data-pw-clear="reg-password">Clear</button>
                                </div>
                                <div class="pw-input-wrap">
                                    <input class="reg-blue-pill-input pw-pill-input"
                                           id="reg-password"
                                           type="password"
                                           name="password"
                                           maxlength="128"
                                           autocomplete="new-password"
                                           placeholder="Enter password"
                                           required
                                           autofocus>
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="reg-password" aria-label="Show password" aria-pressed="false">
                                        <span class="pw-eye-show"><?php ui_icon('eye', 'pw-eye-icon'); ?></span>
                                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off', 'pw-eye-icon'); ?></span>
                                    </button>
                                </div>
                            </div>

                            <div class="reg-field">
                                <div class="pw-label-row">
                                    <label class="reg-label" for="reg-confirm-password">CONFIRM PASSWORD</label>
                                    <button type="button" class="pw-clear-btn" data-pw-clear="reg-confirm-password">Clear</button>
                                </div>
                                <div class="pw-input-wrap">
                                    <input class="reg-blue-pill-input pw-pill-input"
                                           id="reg-confirm-password"
                                           type="password"
                                           name="confirm_password"
                                           maxlength="128"
                                           autocomplete="new-password"
                                           placeholder="Confirm password"
                                           required>
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="reg-confirm-password" aria-label="Show confirm password" aria-pressed="false">
                                        <span class="pw-eye-show"><?php ui_icon('eye', 'pw-eye-icon'); ?></span>
                                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off', 'pw-eye-icon'); ?></span>
                                    </button>
                                </div>
                            </div>

                            <!-- 3-segment live password strength indicator -->
                            <div class="pw-meter" data-pw-meter aria-hidden="true">
                                <span class="pw-bar"></span>
                                <span class="pw-bar"></span>
                                <span class="pw-bar"></span>
                            </div>

                            <div class="pw-bottom-row">
                                <div class="pw-rules-col">
                                    <p class="pw-status-text" data-pw-status>Weak password. Must contain:</p>
                                    <ul class="pw-checklist">
                                        <li class="pw-rule" data-pw-rule="upper">
                                            <span class="pw-rule-dot" aria-hidden="true"><?php ui_icon('check', 'pw-rule-check'); ?></span>
                                            <span>At least 1 uppercase</span>
                                        </li>
                                        <li class="pw-rule" data-pw-rule="number">
                                            <span class="pw-rule-dot" aria-hidden="true"><?php ui_icon('check', 'pw-rule-check'); ?></span>
                                            <span>At least 1 number</span>
                                        </li>
                                        <li class="pw-rule" data-pw-rule="length">
                                            <span class="pw-rule-dot" aria-hidden="true"><?php ui_icon('check', 'pw-rule-check'); ?></span>
                                            <span>At least 8 characters</span>
                                        </li>
                                    </ul>
                                    <p class="pw-match-hint" data-pw-match hidden></p>
                                </div>

                                <div class="pw-confirm-col">
                                    <button type="submit" class="reg-next-btn pw-confirm-btn">
                                        <span class="reg-next-text pw-confirm-text">CONFIRM</span>
                                        <span class="reg-next-circle" aria-hidden="true"><?php ui_icon('chevron-right', 'reg-next-icon'); ?></span>
                                    </button>
                                </div>
                            </div>

                            <p class="reg-field-error" data-pw-error role="alert" hidden></p>
                        </form>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>
<?php else: ?>
    <?php
    // Hero Landing Screen ('login') — clean, faithful to the mockup with unified DepEd employee sign-in.
    $openSigninOnLoad = $message !== null || query('panel') === 'signin';
    $savedSigninEmail = (string)($_SESSION['signin_email'] ?? '');
    unset($_SESSION['signin_email']);
    $signinDomain = registration_email_domain($config);
    ?>
    <div class="hero-backdrop" aria-hidden="true">
        <span class="hero-glow hero-glow-top"></span>
        <span class="hero-glow hero-glow-streak"></span>
        <span class="hero-plus hero-plus-bottom"></span>
    </div>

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
                Upload lab reports, view clinic-reviewed results, and track your annual physical exam.
            </p>
            <div class="hero-cta-row hero-blur-reveal hero-d6">
                <a class="hero-pill hero-pill-gold" href="#signin" data-hero-open="signin">
                    <span>Sign in</span>
                    <?php ui_icon('chevron-right', 'hero-pill-icon'); ?>
                </a>
                <a class="hero-pill hero-pill-blue" href="<?= h(url('register')) ?>">
                    <span>Create Account</span>
                    <?php ui_icon('chevron-right', 'hero-pill-icon'); ?>
                </a>
            </div>
        </section>
    </main>

    <!-- Frosted-glass Sign In dialog (single unified DepEd employee sign-in; assigned workspace routes automatically) -->
    <div class="hero-modal" id="signin" data-hero-modal="signin" role="dialog" aria-modal="true"
         aria-labelledby="signin-modal-title" <?= $openSigninOnLoad ? '' : 'hidden' ?>>
        <div class="hero-modal-backdrop" data-hero-close></div>
        <div class="hero-modal-card">
            <div class="hero-modal-head">
                <div class="brand">
                    <img class="brand-logo" src="assets/enhanced-logo.png" alt="">
                    <span><strong>Employee Health</strong><small>DepEd · Regional Office I</small></span>
                </div>
                <button type="button" class="hero-modal-close" data-hero-close aria-label="Close sign in dialog">×</button>
            </div>
            <?php if ($message): ?>
                <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
            <?php endif; ?>
            <div class="auth-heading">
                <h2 id="signin-modal-title">Sign in</h2>
                <p>Enter your DepEd email to open your assigned workspace.</p>
            </div>
            <form method="post" class="stack auth-form signin-unified-form" novalidate>
                <?php form_action('signin'); ?>
                <label class="signin-field">
                    <span>DepEd email</span>
                    <input type="text"
                           name="email"
                           inputmode="email"
                           autocomplete="username"
                           maxlength="190"
                           placeholder="Enter your DepEd email"
                           value="<?= h($savedSigninEmail) ?>"
                           required
                           autofocus>
                </label>
                <label class="signin-field">
                    <span>Password</span>
                    <span class="signin-pw-wrap">
                        <input id="signin-password"
                               type="password"
                               name="password"
                               autocomplete="current-password"
                               maxlength="128"
                               placeholder="Enter your password">
                        <button type="button" class="signin-pw-eye" data-pw-toggle="signin-password" aria-label="Show password" aria-pressed="false">
                            <span class="pw-eye-show"><?php ui_icon('eye', 'pw-eye-icon'); ?></span>
                            <span class="pw-eye-hide" hidden><?php ui_icon('eye-off', 'pw-eye-icon'); ?></span>
                        </button>
                    </span>
                </label>
                <div class="signin-actions-stack">
                    <button type="submit" name="signin_mode" value="password" class="button primary">Sign in</button>
                    <button type="submit" name="signin_mode" value="otp" class="button signin-otp-btn">Sign in with 6-digit code</button>
                </div>
            </form>
            <p class="signin-create-link">New to the portal? <a class="text-link" href="<?= h(url('register')) ?>">Create Account</a></p>
        </div>
    </div>
<?php endif; ?>
