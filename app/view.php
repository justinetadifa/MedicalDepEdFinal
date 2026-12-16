<?php
declare(strict_types=1);

/**
 * Master HTML layout shell shared across Employee, Clinic, ICT, and Sign-In pages.
 *
 * Builds workspace-scoped top/mobile navigation, renders flash messages and
 * temporary-password reminders, includes the screen template for the active $page,
 * and mounts shared CSP-compliant overlays (scan progress stage, radiology lightbox,
 * and the clinic Ctrl+K quick-jump modal).
 */

$title = PAGE_TITLES[$page];
// Render the Welcome splash full-stage (without sidebar/topbar chrome) just like the registration flow.
$welcomeSplash = $user !== null && $page === 'welcome';
$shell = $user !== null && $page !== 'setup' && !$welcomeSplash;
$clinic = false;
if ($shell) {
    $workspaceMode = active_workspace($user);
    $clinic = $workspaceMode === 'staff' && is_clinic($user);
    $workspace = $workspaceMode === 'employee'
        ? 'Employee health workspace'
        : ($user['role'] === 'ict' ? 'ICT workspace' : 'Clinic workspace');
    $home = home_page($user);
    $clinicConsultBadge = 0;
    $employeeConsultBadge = 0;
    if ($workspaceMode === 'staff' && is_clinic($user) && isset($db)) {
        $cBadgeRow = row($db, "SELECT COUNT(*) AS c FROM consultations WHERE status <> 'resolved'");
        $clinicConsultBadge = (int)($cBadgeRow['c'] ?? 0);
        $clinicFuBadge = 0;
        if (function_exists('clinic_followup_queue')) {
            $navFu = isset($clinicFollowups) && is_array($clinicFollowups) ? $clinicFollowups : clinic_followup_queue($db);
            $clinicFuBadge = (int)($navFu['counts']['overdue'] ?? 0) + (int)($navFu['counts']['due_soon'] ?? 0);
        }
    } elseif ($workspaceMode === 'employee' && !empty($user['employee_id']) && isset($db)) {
        $employeeConsultBadge = employee_consultation_attention_count($db, (int)$user['employee_id']);
    }
    if ($workspaceMode === 'employee') {
        $nav = [
            'health' => ['label' => 'My health', 'short' => 'My health', 'icon' => 'health', 'href' => url('health')],
            'records' => ['label' => 'Records & results', 'short' => 'Records', 'icon' => 'flask', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])],
            'intake' => ['label' => 'Upload results', 'short' => 'Upload', 'icon' => 'upload', 'href' => url('intake', ['type' => 'laboratory'])],
            'history' => ['label' => 'Medical history', 'short' => 'History', 'icon' => 'history', 'href' => url('history')],
            'consults' => ['label' => 'My consultations', 'short' => 'Consults', 'icon' => 'message', 'href' => url('consults'), 'badge' => $employeeConsultBadge, 'badge_class' => 'is-reply'],
        ];
    } elseif ($user['role'] === 'ict') {
        $ictLockCount = isset($db) && function_exists('ict_active_lockouts') ? count(ict_active_lockouts($db)) : 0;
        $nav = [
            'accounts' => ['label' => 'User directory', 'short' => 'Directory', 'icon' => 'account', 'href' => url('accounts')],
            'audit' => ['label' => 'Security & audit', 'short' => 'Security & audit', 'icon' => 'shield', 'href' => url('audit'), 'badge' => $ictLockCount, 'badge_class' => ''],
        ];
    } else {
        $nav = [
            'clinic' => ['label' => 'Overview', 'short' => 'Overview', 'icon' => 'overview', 'href' => url('clinic')],
            'lab_menu' => [
                'label' => 'Laboratory results', 'short' => 'Laboratory', 'icon' => 'flask',
                'items' => [
                    ['label' => 'Division Review Queue', 'sub' => 'Triage & approve pending reports by DepEd division', 'icon' => 'overview', 'href' => url('reports')],
                    ['label' => 'View Uploaded Lab Results', 'sub' => 'Chemistry, Hematology, Urinalysis & Endo', 'icon' => 'report', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']),
                     'chips' => [
                         ['Chemistry', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Chemistry'])],
                         ['Hematology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Hematology'])],
                         ['Urinalysis', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Urinalysis'])],
                         ['Endocrinology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Endocrinology/Tumor Markers'])],
                     ]],
                    ['label' => 'Interpretation', 'sub' => 'Write & review lab interpretations', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])],
                ],
            ],
            'ecg_menu' => [
                'label' => 'ECG results', 'short' => 'ECG', 'icon' => 'ecg',
                'items' => [
                    ['label' => 'View ECG Result', 'sub' => 'Inspect employee-submitted ECG tracings', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Enter & review ECG impressions', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'interpretation'])],
                ],
            ],
            'xray_menu' => [
                'label' => 'X-Ray results', 'short' => 'X-Ray', 'icon' => 'xray',
                'items' => [
                    ['label' => 'View X-Ray Result', 'sub' => 'Inspect employee-submitted chest X-Rays', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Enter & review X-Ray findings', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'interpretation'])],
                ],
            ],
            'treatment_menu' => [
                'label' => 'Treatment & Consults', 'short' => 'Treatment', 'icon' => 'visit', 'badge' => $clinicConsultBadge, 'badge_class' => '',
                'items' => [
                    ['label' => 'Daily BP Rounds', 'sub' => 'Scan & review office BP round sheets', 'icon' => 'health', 'href' => url('bp_rounds')],
                    ['label' => 'Follow-Ups & Recall', 'sub' => ($clinicFuBadge ?? 0) > 0 ? ($clinicFuBadge . ' overdue or due within 7 days') : 'Scheduled follow-ups & high-risk recalls', 'icon' => 'clock', 'href' => url('followups'), 'badge' => $clinicFuBadge ?? 0],
                    ['label' => 'Treatment Records', 'sub' => 'All clinic visits & prescriptions', 'icon' => 'visit', 'href' => url('visits')],
                    ['label' => 'Record Treatment / Visit', 'sub' => 'Log SOAP notes, Rx & disposition', 'icon' => 'upload', 'href' => url('visit_new')],
                    ['label' => 'Consultations Queue', 'sub' => $clinicConsultBadge > 0 ? $clinicConsultBadge . ' active employee check-ins' : 'Employee triage messages', 'icon' => 'message', 'href' => url('consults'), 'badge' => $clinicConsultBadge],
                    ['label' => 'Treatment Interpretation', 'sub' => 'Assessments, plans & follow-ups', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation'])],
                ],
            ],
            'employees' => ['label' => 'Employees', 'short' => 'Employees', 'icon' => 'users', 'href' => url('employees')],
            'exams_menu' => [
                'label' => 'Exams & Summaries', 'short' => 'Exams', 'icon' => 'calendar',
                'items' => [
                    ['label' => 'Annual Physical Exams', 'sub' => 'APE roster & clinician assessments', 'icon' => 'calendar', 'href' => url('ape')],
                    ['label' => 'Clinic Summaries', 'sub' => 'Division compliance & monthly stats', 'icon' => 'chart', 'href' => url('summary')],
                ],
            ],
        ];
    }
    $activeDiagCat = $page === 'diagnostics' ? query('cat', 'laboratory') : ($page === 'intake' ? query('type', 'laboratory') : '');
    if (in_array($page, ['report', 'review'], true) && isset($report['document_type'])) {
        $activeDiagCat = (string)$report['document_type'];
    }
    $selected = $workspaceMode === 'employee'
        ? match ($page) {
            'diagnostics', 'reports', 'report' => 'records',
            'intake' => 'intake',
            'history', 'profile' => 'history',
            'consults', 'consult', 'consult_new', 'checkin' => 'consults',
            default => $page,
        }
        : match ($page) {
            'diagnostics' => match ($activeDiagCat) {
                'ecg' => 'ecg_menu',
                'xray' => 'xray_menu',
                'treatment' => 'treatment_menu',
                default => 'lab_menu',
            },
            'intake', 'report', 'review' => match ($activeDiagCat) {
                'ecg' => 'ecg_menu',
                'xray' => 'xray_menu',
                default => 'lab_menu',
            },
            'reports' => 'lab_menu',
            'visit', 'visit_new', 'visits', 'bp_rounds', 'bp_round', 'followups' => 'treatment_menu',
            'consults', 'consult', 'consult_new', 'checkin' => 'treatment_menu',
            'ape', 'summary' => 'exams_menu',
            'history', 'profile', 'chart' => 'employees',
            default => $page,
        };
    preg_match('/^\X/u', trim($user['display_name']), $initial);
    $userAvatarUrl = account_avatar_url($user);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= !$shell ? '#1238a8' : (($workspaceMode === 'employee' && $page === 'health') ? '#f3f5f8' : '#e6e3db') ?>">
    <title><?= h($title) ?> · Employee Health</title>
    <!-- Browser tab favicon (zoomed & sharpened from browserLogo.png); UI/print headers use assets/medical-logo.png -->
    <link rel="icon" type="image/png" sizes="256x256" href="<?= h(asset_url('assets/browser-icon.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= h(asset_url('assets/apple-touch-icon.png')) ?>">
    <link rel="shortcut icon" href="<?= h(asset_url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/font.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/app.css')) ?>">
    <?php if (!$shell): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/auth.css')) ?>">
    <?php elseif ($page === 'clinic'): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/dashboard.css')) ?>">
    <?php endif; ?>
    <script src="<?= h(asset_url('assets/app.js')) ?>" defer></script>
</head>
<?php $heroStage = $welcomeSplash || (!$shell && in_array($page, ['login', 'verify'], true)); ?>
<body class="<?= $shell ? trim('workspace' . ($workspaceMode === 'employee' ? ' workspace-employee' : '') . ($workspaceMode === 'employee' && $page === 'health' ? ' emp-mobile-hero-page' : '')) : ($heroStage ? 'auth-page hero-landing' : 'auth-page') ?>">
<?php if ($shell): ?>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <!-- Unified top pill navigation shell inspired by the modern dashboard layout, branded in DepEd Blue & Gold -->
    <header class="topbar">
        <a href="<?= h(url($home)) ?>" class="brand">
            <img class="brand-logo" src="assets/medical-logo.png" alt="DepEd Regional Office I Employee Health Portal logo">
            <span><strong>Employee Health</strong><small>DepEd · Regional Office I</small></span>
        </a>
        <nav class="topbar-nav" aria-label="<?= h($workspace) ?>">
            <?php foreach ($nav as $link => $item):
                $isActive = $selected === $link;
                $hasMenu = !empty($item['items']);
                $badgeCount = (int)($item['badge'] ?? 0);
                $badgeCls = (string)($item['badge_class'] ?? '');
            ?>
                <?php if ($hasMenu): ?>
                    <div class="nav-dd" data-nav-dd>
                        <button type="button"
                                class="topbar-pill nav-dd-trigger<?= $isActive ? ' is-current' : '' ?>"
                                data-nav-dd-trigger
                                aria-expanded="false"
                                aria-haspopup="menu"
                                <?= $isActive ? 'aria-current="page"' : '' ?>>
                            <?php ui_icon($item['icon'], 'topbar-pill-icon'); ?>
                            <span><?= h($item['short']) ?></span>
                            <?php if ($badgeCount > 0): ?>
                                <span class="nav-count-badge <?= h($badgeCls) ?>"><?= $badgeCount ?></span>
                            <?php endif; ?>
                            <?php ui_icon('chevron-down', 'nav-dd-caret'); ?>
                        </button>
                        <div class="nav-dd-menu" data-nav-dd-menu role="menu" hidden>
                            <div class="nav-dd-head"><?= h($item['label']) ?></div>
                            <?php foreach ($item['items'] as $sub): ?>
                                <div class="nav-dd-entry">
                                    <a class="nav-dd-item" role="menuitem" href="<?= h($sub['href']) ?>">
                                        <span class="nav-dd-icon-box" aria-hidden="true"><?php ui_icon($sub['icon'], 'nav-dd-icon'); ?></span>
                                        <span class="nav-dd-copy">
                                            <strong><?= h($sub['label']) ?></strong>
                                            <?php if (!empty($sub['sub'])): ?><small><?= h($sub['sub']) ?></small><?php endif; ?>
                                        </span>
                                        <?php if (!empty($sub['badge'])): ?>
                                            <span class="nav-count-badge"><?= (int)$sub['badge'] ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <?php if (!empty($sub['chips'])): ?>
                                        <div class="nav-dd-chips" aria-label="Laboratory panels">
                                            <?php foreach ($sub['chips'] as [$cLabel, $cHref]): ?>
                                                <a class="nav-dd-chip" role="menuitem" href="<?= h($cHref) ?>"><?= h($cLabel) ?></a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <a class="topbar-pill" href="<?= h($item['href']) ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <?php ui_icon($item['icon'], 'topbar-pill-icon'); ?>
                        <span><?= h($item['short']) ?></span>
                        <?php if ($badgeCount > 0): ?>
                            <span class="nav-count-badge <?= h($badgeCls) ?>" aria-label="<?= $badgeCount ?> active items"><?= $badgeCount ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="topbar-tools">
            <?php if ($clinic): ?>
                <button type="button" class="qj-trigger-btn" data-qj-open aria-label="Quick jump to employee or clinic tool" title="Find employee (Ctrl+K)">
                    <?php ui_icon('search', 'qj-trig-ic'); ?>
                    <span class="qj-trig-lbl">Find employee</span>
                    <kbd class="qj-kbd">Ctrl K</kbd>
                </button>
            <?php endif; ?>
            <?php if (can_switch_workspace($user)):
                $wsStaffLabel = $user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace';
                $wsStaffShort = $user['role'] === 'ict' ? 'ICT View' : 'Clinic View';
                $wsNextMode = $workspaceMode === 'staff' ? 'employee' : 'staff';
                $wsBtnIcon = $workspaceMode === 'staff' ? 'health' : ($user['role'] === 'ict' ? 'shield' : 'overview');
                ?>
                <form method="post" class="workspace-switch-form">
                    <?= form_action('switch_workspace', ['mode' => $wsNextMode]) ?>
                    <button type="submit" class="workspace-switch-btn<?= $workspaceMode === 'employee' ? ' is-return' : '' ?>" title="<?= h($workspaceMode === 'staff' ? 'Switch to your personal Employee Health workspace' : 'Return to ' . $wsStaffLabel) ?>">
                        <?php ui_icon($wsBtnIcon, 'ws-switch-ic'); ?>
                        <span class="ws-lbl-full"><?= h($workspaceMode === 'staff' ? 'My Health' : $wsStaffLabel) ?></span>
                        <span class="ws-lbl-short"><?= h($workspaceMode === 'staff' ? 'My Health' : $wsStaffShort) ?></span>
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($config['demo_mode']): ?><span class="system-label">Practice data</span><?php endif; ?>
            <a class="topbar-account<?= $page === 'security' ? ' is-current' : '' ?>" href="<?= h(url('security')) ?>" title="Account, profile picture, and password settings">
                <span class="avatar<?= $userAvatarUrl ? ' has-photo' : '' ?>" aria-hidden="true">
                    <?php if ($userAvatarUrl): ?>
                        <img class="avatar-img" src="<?= h($userAvatarUrl) ?>" alt="">
                    <?php else: ?>
                        <?= h(strtoupper($initial[0] ?? '?')) ?>
                    <?php endif; ?>
                </span>
                <span><strong><?= h($user['display_name']) ?></strong><small><?= h($workspaceMode === 'employee' ? 'DepEd Employee' : ROLE_LABELS[$user['role']]) ?></small></span>
            </a>
            <a class="mobile-profile-btn<?= $page === 'security' ? ' is-current' : '' ?><?= !empty($user['must_change_password']) ? ' has-alert' : '' ?>"
               href="<?= h(url('security')) ?>"
               aria-label="Account, profile photo, and password settings"
               title="Account & security">
                <span class="avatar<?= $userAvatarUrl ? ' has-photo' : '' ?>" aria-hidden="true">
                    <?php if ($userAvatarUrl): ?>
                        <img class="avatar-img" src="<?= h($userAvatarUrl) ?>" alt="">
                    <?php else: ?>
                        <?= h(strtoupper($initial[0] ?? '?')) ?>
                    <?php endif; ?>
                </span>
            </a>
            <form method="post">
                <?= form_action('logout') ?>
                <button class="quiet signout" type="submit" aria-label="Sign out" title="Sign out"><?php ui_icon('logout'); ?><span>Sign out</span></button>
            </form>
        </div>
    </header>

    <!-- Purpose-built Non-Scrolling Mobile Bottom Dock (<= 900px) + Upward Glass Diagnostics Sheet -->
    <?php
    $mobRecordsActive = in_array($page, ['diagnostics', 'reports', 'report', 'review', 'profile'], true)
        || ($workspaceMode === 'staff' && $page === 'intake');
    $mobMoreActive = in_array($page, ['employees', 'ape', 'summary', 'chart', 'visit_new', 'bp_rounds', 'bp_round', 'followups'], true);
    ?>
    <div class="mobile-sheet-backdrop" data-mobile-sheet-backdrop hidden></div>
    <?php if ($workspaceMode === 'employee'): ?>
        <nav class="mobile-dock is-emp-pill" aria-label="Mobile employee navigation">
            <a class="mdock-item<?= $page === 'health' ? ' is-active' : '' ?>" href="<?= h(url('health')) ?>" aria-label="Home" title="Home" <?= $page === 'health' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('health', 'mdock-icon'); ?>
                <span class="mdock-lbl">Home</span>
            </a>
            <a class="mdock-item<?= in_array($page, ['diagnostics', 'reports', 'report'], true) ? ' is-active' : '' ?>" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>" aria-label="Records" title="Records" <?= in_array($page, ['diagnostics', 'reports', 'report'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('flask', 'mdock-icon'); ?>
                <span class="mdock-lbl">Records</span>
            </a>
            <a class="mdock-item<?= $page === 'intake' ? ' is-active' : '' ?>" href="<?= h(url('intake', ['type' => 'laboratory'])) ?>" aria-label="Upload" title="Upload" <?= $page === 'intake' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('upload', 'mdock-icon'); ?>
                <span class="mdock-lbl">Upload</span>
            </a>
            <a class="mdock-item<?= in_array($page, ['history', 'profile'], true) ? ' is-active' : '' ?>" href="<?= h(url('history')) ?>" aria-label="History" title="History" <?= in_array($page, ['history', 'profile'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('history', 'mdock-icon'); ?>
                <span class="mdock-lbl">History</span>
            </a>
            <a class="mdock-item<?= in_array($page, ['consults', 'consult', 'consult_new', 'checkin'], true) ? ' is-active' : '' ?>" href="<?= h(url('consults')) ?>" aria-label="Consults" title="Consults" <?= in_array($page, ['consults', 'consult', 'consult_new', 'checkin'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('message', 'mdock-icon'); ?>
                <span class="mdock-lbl">Consults</span>
                <?php if ($employeeConsultBadge > 0): ?>
                    <span class="mdock-badge is-reply"><?= $employeeConsultBadge ?></span>
                <?php endif; ?>
            </a>
        </nav>
    <?php elseif ($user['role'] === 'ict'): ?>
        <nav class="mobile-dock is-compact<?= can_switch_workspace($user) ? ' has-4' : '' ?>" aria-label="Mobile ICT navigation">
            <a class="mdock-item<?= $page === 'accounts' ? ' is-active' : '' ?>" href="<?= h(url('accounts')) ?>" <?= $page === 'accounts' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('account', 'mdock-icon'); ?>
                <span>Directory</span>
            </a>
            <a class="mdock-item<?= $page === 'audit' ? ' is-active' : '' ?>" href="<?= h(url('audit')) ?>" <?= $page === 'audit' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('shield', 'mdock-icon'); ?>
                <span>Audit</span>
                <?php if (!empty($ictLockCount)): ?>
                    <span class="mdock-badge"><?= (int)$ictLockCount ?></span>
                <?php endif; ?>
            </a>
            <a class="mdock-item<?= $page === 'security' ? ' is-active' : '' ?>" href="<?= h(url('security')) ?>" <?= $page === 'security' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('lock', 'mdock-icon'); ?>
                <span>Account</span>
            </a>
            <?php if (can_switch_workspace($user)): ?>
                <form method="post" class="mdock-ws-form">
                    <?= form_action('switch_workspace', ['mode' => 'employee']) ?>
                    <button type="submit" class="mdock-item is-ws-switch" title="Switch to your personal Employee Health workspace">
                        <?php ui_icon('health', 'mdock-icon'); ?>
                        <span>My Health</span>
                    </button>
                </form>
            <?php endif; ?>
        </nav>
    <?php else: ?>
        <div class="mobile-sheet" id="mobile-sheet-records" data-mobile-sheet="records" role="dialog" aria-modal="true" aria-label="Clinic diagnostics menu" hidden>
            <div class="mobile-sheet-handle" aria-hidden="true"></div>
            <div class="mobile-sheet-head">
                <strong>Clinic Diagnostics</strong>
                <button type="button" class="mobile-sheet-close" data-mobile-sheet-close aria-label="Close diagnostics menu">×</button>
            </div>
            <div class="mobile-sheet-grid">
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-chem"><?php ui_icon('flask'); ?></span>
                        <span><strong>Laboratory</strong><small>Results &amp; queue</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a class="is-dark" href="<?= h(url('reports')) ?>">Division Queue</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">Lab Results</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-hema"><?php ui_icon('ecg'); ?></span>
                        <span><strong>ECG</strong><small>Tracings &amp; notes</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">View ECG</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-endo"><?php ui_icon('xray'); ?></span>
                        <span><strong>X-Ray</strong><small>Films &amp; impressions</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">View X-Ray</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation'])) ?>">
                        <span class="ms-icon is-urin"><?php ui_icon('visit'); ?></span>
                        <span><strong>Treatments</strong><small>Visits &amp; notes</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('bp_rounds')) ?>">Daily BP Rounds</a>
                        <a href="<?= h(url('visit_new')) ?>">Record Visit</a>
                        <a href="<?= h(url('visits')) ?>">All Visits</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="mobile-sheet" id="mobile-sheet-more" data-mobile-sheet="more" role="dialog" aria-modal="true" aria-label="More clinic tools" hidden>
            <div class="mobile-sheet-handle" aria-hidden="true"></div>
            <div class="mobile-sheet-head">
                <strong>Clinic Tools</strong>
                <button type="button" class="mobile-sheet-close" data-mobile-sheet-close aria-label="Close clinic tools menu">×</button>
            </div>
            <div class="mobile-sheet-list">
                <?php if (can_switch_workspace($user)): ?>
                    <form method="post" class="ms-ws-switch-form">
                        <?= form_action('switch_workspace', ['mode' => 'employee']) ?>
                        <button type="submit" class="nav-dd-item ms-ws-switch-btn">
                            <span class="nav-dd-icon-box is-ws-personal"><?php ui_icon('health', 'nav-dd-icon'); ?></span>
                            <span class="nav-dd-copy"><strong>Switch to My Health</strong><small>Open your personal Employee Workspace &amp; uploads</small></span>
                        </button>
                    </form>
                <?php endif; ?>
                <a class="nav-dd-item" href="<?= h(url('bp_rounds')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('health', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Daily BP Rounds</strong><small>Scan paper BP sheets &amp; verify by division</small></span></a>
                <a class="nav-dd-item" href="<?= h(url('followups')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('clock', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Follow-Ups &amp; Recall</strong><small>Overdue check-ups, elevated BP &amp; flagged labs</small></span></a>
                <a class="nav-dd-item" href="<?= h(url('employees')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('users', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Employees Directory</strong><small>Search charts &amp; medical history</small></span></a>
                <a class="nav-dd-item" href="<?= h(url('ape')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('calendar', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Annual Physical Exams</strong><small>APE roster &amp; assessments</small></span></a>
                <a class="nav-dd-item" href="<?= h(url('summary')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('chart', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Clinic Summaries</strong><small>Monthly reports &amp; exports</small></span></a>
                <a class="nav-dd-item" href="<?= h(url('visit_new')) ?>"><span class="nav-dd-icon-box"><?php ui_icon('visit', 'nav-dd-icon'); ?></span><span class="nav-dd-copy"><strong>Record Clinic Visit</strong><small>Log SOAP notes &amp; prescriptions</small></span></a>
            </div>
        </div>
        <nav class="mobile-dock" aria-label="Mobile clinic navigation">
            <a class="mdock-item<?= $page === 'clinic' ? ' is-active' : '' ?>" href="<?= h(url('clinic')) ?>" <?= $page === 'clinic' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('overview', 'mdock-icon'); ?>
                <span>Home</span>
            </a>
            <button type="button" class="mdock-item<?= $mobRecordsActive ? ' is-active' : '' ?>" data-mobile-sheet-open="records" aria-expanded="false" aria-controls="mobile-sheet-records">
                <?php ui_icon('flask', 'mdock-icon'); ?>
                <span>Records</span>
            </button>
            <a class="mdock-item<?= in_array($page, ['consults', 'consult'], true) ? ' is-active' : '' ?>" href="<?= h(url('consults')) ?>" <?= in_array($page, ['consults', 'consult'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('message', 'mdock-icon'); ?>
                <span>Consults</span>
                <?php if ($clinicConsultBadge > 0): ?>
                    <span class="mdock-badge"><?= $clinicConsultBadge ?></span>
                <?php endif; ?>
            </a>
            <a class="mdock-item<?= in_array($page, ['visits', 'visit'], true) ? ' is-active' : '' ?>" href="<?= h(url('visits')) ?>" <?= in_array($page, ['visits', 'visit'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('visit', 'mdock-icon'); ?>
                <span>Visits</span>
            </a>
            <button type="button" class="mdock-item<?= $mobMoreActive ? ' is-active' : '' ?>" data-mobile-sheet-open="more" aria-expanded="false" aria-controls="mobile-sheet-more">
                <?php ui_icon('users', 'mdock-icon'); ?>
                <span>More</span>
            </button>
        </nav>
    <?php endif; ?>
    <div class="workspace-frame">
        <main class="main-content" id="main-content" tabindex="-1">
<?php elseif ($heroStage): ?>
    <!-- Full-stage split hero layout shared by the landing page, mascot Sign-In, OTP verify, and Welcome splash -->
    <a class="skip-link" href="#main-content">Skip to content</a>
    <div class="hero-stage" id="main-content" tabindex="-1">
<?php else: ?>
    <div class="auth-shell">
    <main class="auth">
        <div class="brand auth-brand">
            <img class="brand-logo" src="assets/enhanced-logo.png" alt="DepEd Regional Office I Employee Health Portal logo">
            <span><strong>Employee Health</strong><small>DepEd · Regional Office I</small></span>
        </div>
<?php endif; ?>

<?php if ($shell && can_switch_workspace($user) && $workspaceMode === 'employee'): ?>
    <?php $wsReturnLabel = $user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace'; ?>
    <div class="ws-mode-ribbon" role="region" aria-label="Active workspace notice">
        <div class="ws-mode-copy">
            <?php ui_icon('health', 'ws-mode-ic'); ?>
            <span class="ws-mode-full"><strong>Personal Employee Workspace (My Health)</strong> — viewing and uploading your own DepEd health records.</span>
            <span class="ws-mode-short"><strong>My Health</strong> · Personal records</span>
        </div>
        <form method="post" class="ws-mode-form">
            <?= form_action('switch_workspace', ['mode' => 'staff']) ?>
            <button type="submit" class="ws-mode-btn">
                <span>Back to <?= h($wsReturnLabel) ?></span>
                <?php ui_icon('arrow-right', 'ws-mode-arr'); ?>
            </button>
        </form>
    </div>
<?php endif; ?>

<?php if ($shell && !empty($user['must_change_password']) && $page !== 'security'): ?>
    <div class="default-pw-ribbon" data-pw-ribbon role="status">
        <div class="default-pw-ribbon-copy">
            <?php ui_icon('lock', 'default-pw-ic'); ?>
            <span class="default-pw-full"><strong>Temporary password</strong> — you’re still using the default ICT password.</span>
            <span class="default-pw-short"><strong>Temporary password</strong></span>
        </div>
        <div class="default-pw-ribbon-acts">
            <a class="default-pw-ribbon-btn" href="<?= h(url('security', ['prompt' => 'password'])) ?>#update-password">
                <span class="default-pw-full">Change password</span>
                <span class="default-pw-short">Update</span>
            </a>
            <button type="button" class="default-pw-dismiss" data-dismiss-pw-ribbon aria-label="Dismiss reminder for this session" title="Hide for this session">×</button>
        </div>
    </div>
<?php endif; ?>

<?php if ($message && !$heroStage): ?>
    <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
<?php endif; ?>

<?php
$screen = match ($page) {
    'login', 'register', 'register_email', 'register_verify', 'register_password', 'welcome', 'verify', 'setup', 'problem' => 'login',
    'clinic', 'health', 'accounts' => 'home',
    'reports', 'intake', 'report', 'review' => 'labs',
    'diagnostics' => 'diagnostics',
    'ape', 'profile', 'employees' => 'ape',
    'chart' => 'chart',
    'visits', 'visit', 'visit_new', 'summary' => 'visits',
    'bp_rounds', 'bp_round' => 'bp-rounds',
    'followups' => 'followups',
    'consults', 'consult', 'consult_new', 'checkin' => 'consults',
    'history' => 'history',
    'audit' => 'audit',
    'security' => 'security',
};
require __DIR__ . '/screens/' . $screen . '.php';
?>
<?php if ($heroStage): ?>
    </div>
<?php else: ?>
</main>
<?php if (!$shell) require __DIR__ . '/screens/login-art.php'; ?>
</div>
<?php endif; ?>
<?php if ($shell && in_array($page, ['report', 'review', 'diagnostics', 'chart', 'reports', 'bp_round'], true) && function_exists('render_xray_lightbox_modal')) {
    render_xray_lightbox_modal();
} ?>
<?php if ($shell && in_array($page, ['intake', 'bp_rounds'], true) && function_exists('portal_scan_stage')) {
    portal_scan_stage();
} ?>
<?php if ($shell && $clinic): ?>
    <!-- Clinic Quick-Jump Employee & Tool Command Palette (Ctrl+K) -->
    <div class="qj-backdrop" data-qj-modal data-qj-endpoint="<?= h(url('employee_quick_search')) ?>" role="dialog" aria-modal="true" aria-label="Quick jump to employee" hidden>
        <div class="qj-dialog">
            <div class="qj-search-row">
                <?php ui_icon('search', 'qj-search-ic'); ?>
                <input type="search" class="qj-input" data-qj-input placeholder="Search employee name, ID, or office…" autocomplete="off" aria-label="Search employees">
                <button type="button" class="qj-esc-btn" data-qj-close>Esc</button>
            </div>
            <div class="qj-shortcuts" aria-label="Clinic quick actions">
                <a class="qj-sc-pill is-dark" href="<?= h(url('bp_rounds')) ?>">Scan BP sheet</a>
                <a class="qj-sc-pill" href="<?= h(url('followups')) ?>">Follow-ups</a>
                <a class="qj-sc-pill" href="<?= h(url('visit_new')) ?>">Record clinic visit</a>
                <a class="qj-sc-pill" href="<?= h(url('reports', ['status' => 'needs_review'])) ?>">Pending labs</a>
                <a class="qj-sc-pill" href="<?= h(url('consults')) ?>">Consultations</a>
            </div>
            <div class="qj-results" data-qj-results aria-live="polite">
                <p class="qj-hint">Type a name, employee ID, or office to jump straight to their chart, history, or new visit.</p>
            </div>
        </div>
    </div>
<?php endif; ?>
</body>
</html>
