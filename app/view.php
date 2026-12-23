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
    $labScope = $clinic ? 'clinic' : ($workspaceMode === 'employee' && !empty($user['employee_id']) ? 'employee' : '');
    $workspace = $workspaceMode === 'employee'
        ? 'Employee health workspace'
        : ($user['role'] === 'ict' ? 'ICT workspace' : 'Clinic workspace');
    $home = home_page($user);
    $clinicConsultBadge = 0;
    $clinicPendingLabsBadge = 0;
    $clinicFuBadge = 0;
    $employeeConsultBadge = 0;
    if ($workspaceMode === 'staff' && is_clinic($user) && isset($db)) {
        $cBadgeRow = row($db, "SELECT COUNT(*) AS c FROM consultations WHERE status <> 'resolved'");
        $clinicConsultBadge = (int)($cBadgeRow['c'] ?? 0);
        $pBadgeRow = row($db, "SELECT COUNT(*) AS c FROM reports WHERE review_status = 'needs_review'");
        $clinicPendingLabsBadge = (int)($pBadgeRow['c'] ?? 0);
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
                'label' => 'Laboratory results', 'short' => 'Laboratory', 'icon' => 'flask', 'badge' => $clinicPendingLabsBadge,
                'items' => [
                    ['label' => 'Division Review Queue', 'sub' => 'Triage & approve pending reports by DepEd division', 'icon' => 'overview', 'href' => url('reports'), 'badge' => $clinicPendingLabsBadge],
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
$uiPrefs = function_exists('ui_display_preferences') ? ui_display_preferences() : ['theme' => 'light', 'font' => 'md', 'html_classes' => 'theme-light fs-md'];
$metaThemeColor = $uiPrefs['theme'] === 'dark'
    ? '#000000'
    : (!$shell ? '#1238a8' : (($workspaceMode === 'employee' && $page === 'health') ? '#f3f5f8' : '#e6e3db'));
?>
<!doctype html>
<html lang="en" class="<?= h($uiPrefs['html_classes']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= h($metaThemeColor) ?>">
    <title><?= h($title) ?> · Employee Health</title>
    <!-- Browser tab favicon (zoomed & sharpened from browserLogo.png); UI/print headers use assets/medical-logo.png -->
    <link rel="icon" type="image/png" sizes="256x256" href="<?= h(asset_url('assets/browser-icon.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= h(asset_url('assets/apple-touch-icon.png')) ?>">
    <link rel="shortcut icon" href="<?= h(asset_url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/font.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/app.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/liquid-glass.css')) ?>">
    <?php if ($page === 'profile'): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/ape-profile.css')) ?>">
        <script src="<?= h(asset_url('assets/ape-profile.js')) ?>" defer></script>
    <?php endif; ?>
    <?php if (!empty($labScope)): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/lab-workflow.css')) ?>">
        <script src="<?= h(asset_url('assets/lab-notifications.js')) ?>" defer></script>
    <?php endif; ?>
    <?php if (!$shell): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/auth.css')) ?>">
    <?php elseif ($page === 'clinic'): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/dashboard.css')) ?>">
    <?php endif; ?>
    <script src="<?= h(asset_url('assets/app.js')) ?>" defer></script>
</head>
<?php
$heroStage = $welcomeSplash || (!$shell && in_array($page, ['login', 'verify'], true));
$statusStage = !$shell && !$heroStage;
?>
<body class="<?= $shell ? trim('workspace' . ($workspaceMode === 'employee' ? ' workspace-employee' : '') . ($workspaceMode === 'employee' && $page === 'health' ? ' emp-mobile-hero-page' : '')) : ($heroStage ? 'auth-page hero-landing' : 'auth-page auth-status-page') ?>">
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
                            <?php if ($link === 'lab_menu'): ?>
                                <span class="nav-count-badge" data-lab-pending <?= $badgeCount ? '' : 'hidden' ?>><?= $badgeCount ?></span>
                            <?php elseif ($badgeCount > 0): ?>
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
                                        <?php if ($link === 'lab_menu' && isset($sub['badge'])): ?>
                                            <span class="nav-count-badge" data-lab-pending <?= $sub['badge'] ? '' : 'hidden' ?>><?= (int)$sub['badge'] ?></span>
                                        <?php elseif (!empty($sub['badge'])): ?>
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
            <?php if ($labScope) lab_bell(); ?>
            <button type="button"
                    class="qj-trigger-btn"
                    data-qj-open
                    aria-label="<?= h($clinic ? 'Find employee or open command shortcuts' : 'Open quick jump and shortcuts') ?>"
                    title="<?= h($clinic ? 'Find employee & shortcuts (Ctrl+K)' : 'Quick jump & shortcuts (Ctrl+K)') ?>">
                <?php ui_icon('search', 'qj-trig-ic'); ?>
                <span class="qj-trig-lbl"><?= h($clinic ? 'Find employee' : 'Quick jump') ?></span>
                <kbd class="qj-kbd" data-qj-kbd>Ctrl K</kbd>
            </button>
            <?php if (can_switch_workspace($user)):
                $wsStaffLabel = $user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace';
                $wsStaffShort = $user['role'] === 'ict' ? 'ICT View' : 'Clinic View';
                $wsNextMode = $workspaceMode === 'staff' ? 'employee' : 'staff';
                $wsBtnIcon = $workspaceMode === 'staff' ? 'health' : ($user['role'] === 'ict' ? 'shield' : 'overview');
                ?>
                <form method="post" class="workspace-switch-form">
                    <?= form_action('switch_workspace', ['mode' => $wsNextMode]) ?>
                    <button type="submit" class="workspace-switch-btn<?= $workspaceMode === 'employee' ? ' is-return' : '' ?>" aria-label="<?= h($workspaceMode === 'employee' ? 'Return to ' . $wsStaffLabel : 'Switch to My Health') ?>" title="<?= h($workspaceMode === 'staff' ? 'Switch to your personal Employee Health workspace' : 'Return to ' . $wsStaffLabel) ?>">
                        <?php ui_icon($wsBtnIcon, 'ws-switch-ic'); ?>
                        <span class="ws-lbl-full"><?= h($workspaceMode === 'staff' ? 'My Health' : $wsStaffLabel) ?></span>
                        <span class="ws-lbl-short"><?= h($workspaceMode === 'staff' ? 'My Health' : $wsStaffShort) ?></span>
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($config['demo_mode']): ?><span class="system-label">Practice data</span><?php endif; ?>
            <a class="topbar-account<?= $page === 'security' ? ' is-current' : '' ?>" href="<?= h(url('security')) ?>" title="Account, display settings, dark mode, font size, and password">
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
    <?php if ($labScope): ?>
        <dialog id="lab-notifications" class="lab-dialog" aria-labelledby="lab-notifications-title"
                data-scope="<?= h($labScope) ?>" data-csrf="<?= h(csrf_token()) ?>"
                data-endpoint="<?= h(url('lab_notifications', ['scope' => $labScope, 'account' => $user['id']])) ?>">
            <header class="lab-dialog-head">
                <div class="lab-dialog-brand">
                    <img src="<?= h(asset_url('assets/browser-icon.png')) ?>" width="44" height="44" alt="">
                    <div>
                        <small>DepEd · Regional Office I</small>
                        <h2 id="lab-notifications-title">Lab notifications</h2>
                    </div>
                    <button type="button" data-lab-close aria-label="Close notifications" autofocus><?php ui_icon('x'); ?></button>
                </div>
                <div class="lab-dialog-sub">
                    <span data-lab-summary role="status">Checking for updates…</span>
                    <button type="button" data-lab-update hidden>Show latest ↑</button>
                    <button type="button" data-lab-read hidden><?php ui_icon('check'); ?> Mark all read</button>
                </div>
                <div class="lab-filters" role="group" aria-label="Filter lab notifications" hidden>
                    <?php
                    $labFilters = ['all' => 'All', 'unread' => 'Unread'] + ($clinic
                        ? ['submitted' => 'Submitted', 'corrections' => 'Corrections']
                        : ['review' => 'In review', 'returned' => 'Returned', 'approved' => 'Approved']);
                    foreach ($labFilters as $key => $label): ?>
                        <button type="button" data-lab-filter="<?= h($key) ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"
                                aria-controls="lab-event-list"><?= h($label) ?></button>
                    <?php endforeach; ?>
                </div>
            </header>
            <div class="lab-event-scroll">
                <div class="lab-events" id="lab-event-list" data-lab-events></div>
                <div class="lab-empty" data-lab-empty hidden>
                    <?php ui_icon('bell'); ?><span></span>
                </div>
                <button type="button" class="lab-more" data-lab-more hidden>Show more</button>
            </div>
            <footer class="lab-dialog-foot">
                <a class="lab-dialog-all" href="<?= h(url('reports')) ?>">
                    <?= $clinic ? 'Open review queue' : 'Open my reports' ?><?php ui_icon('arrow-right'); ?>
                </a>
            </footer>
        </dialog>
        <template id="lab-event-template"><?php lab_event_row(); ?></template>
        <span class="sr-only" role="status" data-lab-announce></span>
    <?php endif; ?>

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
                        <a class="is-dark" href="<?= h(url('reports')) ?>">Division Queue <span data-lab-pending <?= $clinicPendingLabsBadge ? '' : 'hidden' ?>><?= $clinicPendingLabsBadge ?></span></a>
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
                <span class="mdock-badge" data-lab-pending <?= $clinicPendingLabsBadge ? '' : 'hidden' ?>><?= $clinicPendingLabsBadge ?></span>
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
    <a class="skip-link" href="#main-content">Skip to content</a>
    <div class="status-stage" id="main-content" tabindex="-1">
        <main class="status-card" aria-labelledby="status-card-title">
            <div class="status-card-bar" aria-hidden="true"></div>
            <div class="status-brand-row">
                <a class="status-brand" href="<?= h(url('login')) ?>">
                    <span class="status-brand-mark" aria-hidden="true">
                        <img src="assets/medical-logo.png" alt="">
                    </span>
                    <span class="status-brand-copy">
                        <strong>Employee Health</strong>
                        <small>DepEd · Regional Office I</small>
                    </span>
                </a>
                <?php if ($page === 'setup'): ?>
                    <span class="status-code-pill is-blue">503 · Setup</span>
                <?php elseif ($page === 'problem'):
                    $problemCode = isset($status) ? (int)$status : (http_response_code() ?: 403);
                    $problemPillTone = $problemCode >= 500 ? 'is-danger' : ($problemCode === 404 ? 'is-neutral' : 'is-amber');
                ?>
                    <span class="status-code-pill <?= h($problemPillTone) ?> numeric">HTTP <?= $problemCode ?></span>
                <?php endif; ?>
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

<?php if (!empty($returnedLabs) && $page !== 'health'): ?>
    <section class="card panel lab-inbox" aria-label="Corrections requested">
        <h2>Corrections requested</h2>
        <?php foreach ($returnedLabs as $item): ?>
            <a href="<?= h(url('report', ['id' => $item['id']])) ?>">
                <span><?= h($item['source_name'] ?: 'Report #' . $item['id']) ?></span><strong>Fix &amp; resubmit →</strong>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if (!empty($labDrafts) && $page !== 'health'): ?>
    <section class="card panel lab-inbox" aria-label="Unsent laboratory reports">
        <h2>Lab drafts · <?= count($labDrafts) ?> unsent</h2>
        <?php $shownDrafts = $page === 'reports' ? $labDrafts : array_slice($labDrafts, 0, 1); ?>
        <?php foreach ($shownDrafts as $draft): ?>
            <a href="<?= h(url('report', ['id' => $draft['id']])) ?>">
                <span><?= h($draft['source_name'] ?: 'Report #' . $draft['id']) ?><small><?= h(date('M j, Y · g:i A', strtotime($draft['created_at']))) ?></small></span>
                <strong>Review &amp; submit →</strong>
            </a>
        <?php endforeach; ?>
        <?php if (count($shownDrafts) < count($labDrafts)): ?>
            <a href="<?= h(url('reports')) ?>"><strong>View all drafts →</strong></a>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (isset($labNotifications)): ?>
    <section class="card panel lab-inbox" aria-label="Clinic notifications" data-lab-latest <?= $labNotifications ? '' : 'hidden' ?>>
        <h2>Latest lab submissions</h2>
        <?php foreach ($labNotifications as $notification) {
            lab_event_row(lab_notification_item($notification));
        } ?>
    </section>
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
<?php elseif ($statusStage): ?>
        </main>
        <p class="status-stage-foot">Department of Education · Regional Office I · Medical &amp; Dental Unit</p>
    </div>
<?php else: ?>
</main>
</div>
<?php endif; ?>
<?php if ($shell && in_array($page, ['report', 'review', 'diagnostics', 'chart', 'reports', 'bp_round'], true) && function_exists('render_xray_lightbox_modal')) {
    render_xray_lightbox_modal();
} ?>
<?php if ($shell && in_array($page, ['intake', 'bp_rounds'], true) && function_exists('portal_scan_stage')) {
    portal_scan_stage();
} ?>
<?php if ($shell):
    $qjCommands = [];
    $qjTabs = [];
    $qjPinned = [];
    $qjPlaceholder = 'Jump to tools, pages, or display settings…';

    if ($clinic) {
        $qjPlaceholder = 'Search employees, clinic tools, panels, exports, or theme…';
        $qjTabs = [
            ['id' => 'all', 'label' => 'All'],
            ['id' => 'employees', 'label' => 'Employees'],
            ['id' => 'clinical', 'label' => 'Clinical'],
            ['id' => 'diagnostics', 'label' => 'Diagnostics'],
            ['id' => 'exports', 'label' => 'Exports'],
            ['id' => 'display', 'label' => 'Display'],
        ];
        $qjPinned = [
            ['label' => 'Scan BP sheet', 'href' => url('bp_rounds'), 'chord' => 'G B', 'primary' => true],
            ['label' => 'Record visit', 'href' => url('visit_new'), 'chord' => 'G N', 'primary' => false],
            ['label' => 'Pending labs', 'href' => url('reports', ['status' => 'needs_review']), 'chord' => 'G Q', 'badge' => $clinicPendingLabsBadge, 'primary' => false],
            ['label' => 'Follow-ups', 'href' => url('followups'), 'chord' => 'G F', 'badge' => $clinicFuBadge, 'primary' => false],
            ['label' => 'Consultations', 'href' => url('consults'), 'chord' => 'G C', 'badge' => $clinicConsultBadge, 'primary' => false],
        ];
        $qjCommands = [
            // Clinical Workflow Actions
            ['id' => 'clinic-bp', 'cat' => 'clinical', 'icon' => 'health', 'label' => 'Daily BP Rounds — Scan paper sheet', 'sub' => 'Upload or photograph office BP sheet for RapidOCR & review', 'href' => url('bp_rounds'), 'chord' => 'g b', 'keys' => 'bp blood pressure rounds scan sheet camera ocr'],
            ['id' => 'clinic-visit-new', 'cat' => 'clinical', 'icon' => 'upload', 'label' => 'Record clinic visit / treatment', 'sub' => 'Log vitals, SOAP notes, prescription & disposition', 'href' => url('visit_new'), 'chord' => 'g n', 'keys' => 'new visit treatment soap rx consultation record'],
            ['id' => 'clinic-pending', 'cat' => 'clinical', 'icon' => 'report', 'label' => 'Pending lab review queue', 'sub' => 'Compare original scans & approve extracted values by division', 'href' => url('reports', ['status' => 'needs_review']), 'chord' => 'g q', 'badge' => $clinicPendingLabsBadge > 0 ? ($clinicPendingLabsBadge . ' queued') : 'Clear', 'tone' => $clinicPendingLabsBadge > 0 ? 'amber' : 'ok', 'keys' => 'pending review approve queue labs triage division'],
            ['id' => 'clinic-followups', 'cat' => 'clinical', 'icon' => 'clock', 'label' => 'Follow-ups & preventive recall', 'sub' => 'Overdue clinic follow-ups, high BP >=140/90 & flagged labs', 'href' => url('followups'), 'chord' => 'g f', 'badge' => $clinicFuBadge > 0 ? ($clinicFuBadge . ' due') : '', 'tone' => 'amber', 'keys' => 'followup recall overdue high bp alert schedule'],
            ['id' => 'clinic-consults', 'cat' => 'clinical', 'icon' => 'message', 'label' => 'Consultations & triage queue', 'sub' => 'Reply to employee health check-ins & clinical guidance threads', 'href' => url('consults'), 'chord' => 'g c', 'badge' => $clinicConsultBadge > 0 ? ($clinicConsultBadge . ' active') : '', 'tone' => 'blue', 'keys' => 'consults messages chat triage inbox employee check-in'],
            ['id' => 'clinic-home', 'cat' => 'clinical', 'icon' => 'overview', 'label' => 'Clinic overview dashboard', 'sub' => 'Pulse metrics, 12-month analytics, APE Venn & calendar', 'href' => url('clinic'), 'chord' => 'g h', 'keys' => 'home dashboard overview pulse calendar'],
            ['id' => 'clinic-employees', 'cat' => 'clinical', 'icon' => 'users', 'label' => 'Employees clinical directory', 'sub' => 'Browse active DepEd RO I personnel charts & histories', 'href' => url('employees'), 'chord' => 'g e', 'keys' => 'employees staff roster directory people charts'],
            ['id' => 'clinic-ape', 'cat' => 'clinical', 'icon' => 'calendar', 'label' => 'Annual Physical Exams (APE roster)', 'sub' => 'Track 2026 APE profiles, labs, and physician assessments', 'href' => url('ape'), 'chord' => 'g a', 'keys' => 'ape annual physical exam roster compliance'],
            ['id' => 'clinic-visits', 'cat' => 'clinical', 'icon' => 'visit', 'label' => 'Treatment records & visit register', 'sub' => 'Monthly log of clinic visits, vitals & medications', 'href' => url('visits'), 'chord' => 'g v', 'keys' => 'visits register treatment log history'],
            ['id' => 'clinic-summary', 'cat' => 'clinical', 'icon' => 'chart', 'label' => 'Clinic summaries & division stats', 'sub' => 'Monthly volume, compliance percentages & division breakdown', 'href' => url('summary'), 'chord' => 'g s', 'keys' => 'summary statistics analytics compliance division report'],

            // Diagnostics & Laboratory Panels
            ['id' => 'diag-lab', 'cat' => 'diagnostics', 'icon' => 'flask', 'label' => 'All uploaded laboratory results', 'sub' => 'Chemistry, Hematology, Urinalysis & Endocrinology results', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']), 'chord' => 'g l', 'keys' => 'lab laboratory results diagnostic tests'],
            ['id' => 'diag-chem', 'cat' => 'diagnostics', 'icon' => 'flask', 'label' => 'Chemistry panel results', 'sub' => 'FBS, HbA1c, lipid profile, creatinine, uric acid, SGPT/SGOT', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Chemistry']), 'keys' => 'chemistry fbs glucose cholesterol lipid hba1c creatinine'],
            ['id' => 'diag-hema', 'cat' => 'diagnostics', 'icon' => 'flask', 'label' => 'Hematology (CBC) panel results', 'sub' => 'Hemoglobin, hematocrit, WBC, RBC & platelet counts', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Hematology']), 'keys' => 'hematology cbc hemoglobin platelet wbc'],
            ['id' => 'diag-urin', 'cat' => 'diagnostics', 'icon' => 'flask', 'label' => 'Urinalysis panel results', 'sub' => 'Physical, chemical & microscopic urine examinations', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Urinalysis']), 'keys' => 'urinalysis urine'],
            ['id' => 'diag-endo', 'cat' => 'diagnostics', 'icon' => 'flask', 'label' => 'Endocrinology / Tumor Markers', 'sub' => 'TSH, FT3, FT4, PSA and endocrine laboratory studies', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Endocrinology/Tumor Markers']), 'keys' => 'endocrinology thyroid tsh ft4 psa tumor'],
            ['id' => 'diag-lab-interp', 'cat' => 'diagnostics', 'icon' => 'notes', 'label' => 'Laboratory interpretations', 'sub' => 'Write and review clinical interpretations for lab reports', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation']), 'keys' => 'interpretation remarks notes laboratory'],
            ['id' => 'diag-ecg', 'cat' => 'diagnostics', 'icon' => 'ecg', 'label' => 'ECG results & tracings', 'sub' => 'Inspect employee-submitted 12-lead ECG reports', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'results']), 'keys' => 'ecg ekg heart tracing rhythm'],
            ['id' => 'diag-xray', 'cat' => 'diagnostics', 'icon' => 'xray', 'label' => 'Chest X-Ray results & imaging', 'sub' => 'Inspect uploaded radiologic films and official readings', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'results']), 'keys' => 'xray x-ray chest radiology imaging'],
            ['id' => 'diag-tx-interp', 'cat' => 'diagnostics', 'icon' => 'notes', 'label' => 'Treatment interpretations & plans', 'sub' => 'Review visit assessments, medications and follow-up plans', 'href' => url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation']), 'keys' => 'treatment interpretation assessment plan'],

            // Exports & Printable Forms
            ['id' => 'exp-nonsub', 'cat' => 'exports', 'icon' => 'notes', 'label' => 'APE Non-Submitters — Copy / Export list', 'sub' => 'View active employees who have not yet submitted APE profile or labs', 'href' => url('ape', ['gap' => 'not_submitted']), 'keys' => 'non submitters pending missing copy paste ape list'],
            ['id' => 'exp-print-ape-roster', 'cat' => 'exports', 'icon' => 'print', 'label' => 'Print APE Non-Submitters Roster (PDF)', 'sub' => 'Executive DepEd RO I printable PDF of pending APE submissions', 'href' => url('print_ape_roster', ['gap' => 'not_submitted']), 'keys' => 'print pdf ape non submitters roster'],
            ['id' => 'exp-print-reg', 'cat' => 'exports', 'icon' => 'print', 'label' => 'Print monthly clinic visit register (PDF)', 'sub' => 'Official formatted print sheet for current month visits', 'href' => url('print_register'), 'keys' => 'print register pdf monthly visits logbook'],
            ['id' => 'exp-print-sum', 'cat' => 'exports', 'icon' => 'print', 'label' => 'Print clinic compliance summary (PDF)', 'sub' => 'Executive office-by-office APE and monthly service PDF report', 'href' => url('print_summary'), 'keys' => 'print pdf summary compliance report'],
            ['id' => 'exp-ape-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export APE compliance roster (Excel .xlsx)', 'sub' => 'Download styled DepEd RO I annual physical exam Excel workbook', 'href' => url('export_ape', ['format' => 'xlsx']), 'keys' => 'export excel xlsx csv ape spreadsheet download'],
            ['id' => 'exp-sum-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export clinic summary & non-submitters (Excel .xlsx)', 'sub' => '3-sheet Excel workbook: Office Compliance, Monthly Services, Non-Submitters', 'href' => url('export_summary', ['format' => 'xlsx']), 'keys' => 'export excel xlsx summary stats non submitters'],
            ['id' => 'exp-fu-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export follow-ups & recalls (Excel .xlsx)', 'sub' => 'Download overdue follow-ups and high-risk recall queue', 'href' => url('export_followups', ['format' => 'xlsx']), 'keys' => 'export excel xlsx followups recall spreadsheet'],
            ['id' => 'exp-bp-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export Daily BP Rounds register (Excel .xlsx)', 'sub' => 'Download confirmed blood pressure measurements to Excel', 'href' => url('export_bp_rounds', ['format' => 'xlsx']), 'keys' => 'export excel xlsx bp blood pressure rounds'],
            ['id' => 'exp-con-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export consultations log (Excel .xlsx)', 'sub' => 'Download consultation triage and resolution ledger', 'href' => url('export_consults', ['format' => 'xlsx']), 'keys' => 'export excel xlsx consultations triage'],
        ];
    } elseif ($workspaceMode === 'employee') {
        $qjPlaceholder = 'Jump to uploads, labs, history, consults, or theme…';
        $qjTabs = [
            ['id' => 'all', 'label' => 'All'],
            ['id' => 'actions', 'label' => 'Actions'],
            ['id' => 'records', 'label' => 'My Records'],
            ['id' => 'display', 'label' => 'Display'],
        ];
        $qjPinned = [
            ['label' => 'Upload lab', 'href' => url('intake', ['type' => 'laboratory']), 'chord' => 'G U', 'primary' => true],
            ['label' => 'Ask clinic', 'href' => url('consult_new'), 'chord' => 'G N', 'primary' => false],
            ['label' => 'My labs', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']), 'chord' => 'G L', 'primary' => false],
            ['label' => 'APE profile', 'href' => url('profile'), 'chord' => 'G A', 'primary' => false],
        ];
        $qjCommands = [
            // Employee Actions
            ['id' => 'emp-up-lab', 'cat' => 'actions', 'icon' => 'upload', 'label' => 'Upload laboratory result (PDF / Camera)', 'sub' => 'Scan or upload blood chemistry, CBC, urinalysis & more', 'href' => url('intake', ['type' => 'laboratory']), 'chord' => 'g u', 'keys' => 'upload scan camera pdf lab laboratory photo'],
            ['id' => 'emp-up-ecg', 'cat' => 'actions', 'icon' => 'ecg', 'label' => 'Upload ECG tracing', 'sub' => 'Submit your 12-lead ECG result for clinic review', 'href' => url('intake', ['type' => 'ecg']), 'keys' => 'upload ecg ekg heart tracing'],
            ['id' => 'emp-up-xray', 'cat' => 'actions', 'icon' => 'xray', 'label' => 'Upload Chest X-Ray', 'sub' => 'Submit your chest X-Ray film or radiologist reading', 'href' => url('intake', ['type' => 'xray']), 'keys' => 'upload xray x-ray chest film'],
            ['id' => 'emp-consult-new', 'cat' => 'actions', 'icon' => 'message', 'label' => 'Request clinic consultation', 'sub' => 'Send symptoms or lab questions to the DepEd RO I clinic', 'href' => url('consult_new'), 'chord' => 'g n', 'keys' => 'consult ask doctor nurse message request voice'],
            ['id' => 'emp-print-ape', 'cat' => 'actions', 'icon' => 'print', 'label' => 'Print my APE Health Profile (F010)', 'sub' => 'Open official printable Annual Physical Exam sheet', 'href' => url('print_ape'), 'keys' => 'print f010 ape pdf profile certificate'],

            // My Records
            ['id' => 'emp-home', 'cat' => 'records', 'icon' => 'health', 'label' => 'My health dashboard', 'sub' => 'BP trends, APE readiness gauge & clinical summary', 'href' => url('health'), 'chord' => 'g h', 'keys' => 'home dashboard health bp vitals'],
            ['id' => 'emp-labs', 'cat' => 'records', 'icon' => 'flask', 'label' => 'Laboratory results & trend studio', 'sub' => 'Interactive charts across reviewed lab panels', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']), 'chord' => 'g l', 'keys' => 'labs laboratory trends charts chemistry cbc'],
            ['id' => 'emp-reports', 'cat' => 'records', 'icon' => 'report', 'label' => 'My uploaded reports', 'sub' => 'Check pending & approved PDF/photo submissions', 'href' => url('reports'), 'chord' => 'g r', 'keys' => 'reports uploads pending approved status'],
            ['id' => 'emp-history', 'cat' => 'records', 'icon' => 'history', 'label' => 'Past medical history timeline', 'sub' => 'Chronological record of visits, BP rounds & diagnostics', 'href' => url('history'), 'chord' => 'g m', 'keys' => 'history timeline past visits vitals bp'],
            ['id' => 'emp-ape', 'cat' => 'records', 'icon' => 'calendar', 'label' => 'My 2026 APE health profile', 'sub' => 'Update medical history, allergies, medications & emergency contact', 'href' => url('profile'), 'chord' => 'g a', 'keys' => 'ape profile allergies medications blood type'],
            ['id' => 'emp-consults', 'cat' => 'records', 'icon' => 'message', 'label' => 'My consultations & clinic replies', 'sub' => 'Read clinician advice and continue active threads', 'href' => url('consults'), 'chord' => 'g c', 'badge' => $employeeConsultBadge > 0 ? ($employeeConsultBadge . ' reply') : '', 'tone' => 'blue', 'keys' => 'consultations replies inbox messages'],
        ];
    } else {
        // ICT Workspace (strictly non-clinical account & security tools)
        $qjPlaceholder = 'Jump to user directory, filters, audit log, or theme…';
        $qjTabs = [
            ['id' => 'all', 'label' => 'All'],
            ['id' => 'directory', 'label' => 'Directory'],
            ['id' => 'exports', 'label' => 'Exports'],
            ['id' => 'display', 'label' => 'Display'],
        ];
        $qjPinned = [
            ['label' => 'User directory', 'href' => url('accounts'), 'chord' => 'G H', 'primary' => true],
            ['label' => 'Security & audit', 'href' => url('audit'), 'chord' => 'G A', 'badge' => (int)($ictLockCount ?? 0), 'primary' => false],
            ['label' => 'Export audit CSV', 'href' => url('export_audit'), 'primary' => false],
        ];
        $qjCommands = [
            ['id' => 'ict-accounts', 'cat' => 'directory', 'icon' => 'account', 'label' => 'ICT User Account Directory (Active)', 'sub' => 'Provision DepEd emails, reset passwords & assign workspace roles', 'href' => url('accounts'), 'chord' => 'g h', 'keys' => 'users accounts directory provision add employee password'],
            ['id' => 'ict-archive', 'cat' => 'directory', 'icon' => 'history', 'label' => 'Personnel Archive (Retired & Separated)', 'sub' => 'Browse retired, resigned, transferred, or separated employees & restore records', 'href' => url('accounts', ['scope' => 'archived']), 'chord' => 'g r', 'keys' => 'archive retired resigned separated transferred left former personnel'],
            ['id' => 'ict-masterlist', 'cat' => 'directory', 'icon' => 'users', 'label' => 'Complete Personnel Masterlist (Active & Archived)', 'sub' => 'View all active and former DepEd RO I personnel in one table', 'href' => url('accounts', ['scope' => 'all']), 'keys' => 'masterlist all personnel roster active archived'],
            ['id' => 'ict-perm', 'cat' => 'directory', 'icon' => 'users', 'label' => 'Filter: Permanent plantilla personnel', 'sub' => 'Show Permanent DepEd Regional Office I accounts', 'href' => url('accounts', ['emp_cat' => 'permanent']), 'keys' => 'permanent plantilla filter personnel'],
            ['id' => 'ict-cos', 'cat' => 'directory', 'icon' => 'users', 'label' => 'Filter: Non-Plantilla (COS)', 'sub' => 'Show Contract of Service accounts', 'href' => url('accounts', ['emp_cat' => 'cos']), 'keys' => 'cos contract of service non-plantilla filter'],
            ['id' => 'ict-jo', 'cat' => 'directory', 'icon' => 'users', 'label' => 'Filter: Non-Plantilla (JO)', 'sub' => 'Show Job Order accounts', 'href' => url('accounts', ['emp_cat' => 'jo']), 'keys' => 'jo job order non-plantilla filter'],
            ['id' => 'ict-audit', 'cat' => 'directory', 'icon' => 'shield', 'label' => 'Security, lockouts & RA 10173 audit log', 'sub' => 'Clear login lockouts, inspect OTP mail log & access audit', 'href' => url('audit'), 'chord' => 'g a', 'badge' => !empty($ictLockCount) ? ($ictLockCount . ' locked') : '', 'tone' => 'amber', 'keys' => 'audit security lockouts otp mail ra 10173 privacy'],
            ['id' => 'ict-exp-master-xlsx', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export Complete Personnel Masterlist (Excel .xlsx)', 'sub' => 'Download Active + Archived HR masterlist workbook (non-clinical)', 'href' => url('export_personnel', ['scope' => 'all', 'format' => 'xlsx']), 'keys' => 'export excel xlsx personnel masterlist archive retired'],
            ['id' => 'ict-print-master-pdf', 'cat' => 'exports', 'icon' => 'print', 'label' => 'Print Personnel Masterlist / Archive (PDF)', 'sub' => 'Official DepEd RO I ICT printable personnel directory', 'href' => url('print_personnel', ['scope' => 'all']), 'keys' => 'print pdf personnel directory masterlist archive'],
            ['id' => 'ict-export-audit', 'cat' => 'exports', 'icon' => 'download', 'label' => 'Export RA 10173 audit ledger (Excel .xlsx)', 'sub' => 'Download security and record-access audit workbook', 'href' => url('export_audit', ['format' => 'xlsx']), 'keys' => 'export excel xlsx csv audit log download compliance'],
        ];
    }

    // Shared Workspace Switcher + Live Instant Display & Accessibility Commands
    if (can_switch_workspace($user)) {
        $wsSwitchLabel = $workspaceMode === 'staff'
            ? 'Switch to My Health (Employee Workspace)'
            : 'Return to ' . ($user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace');
        $wsSwitchSub = $workspaceMode === 'staff'
            ? 'View and upload your own personal DepEd medical records'
            : 'Return to your operational ' . ($user['role'] === 'ict' ? 'ICT administration' : 'clinic care') . ' tools';
        $qjCommands[] = [
            'id' => 'cmd-switch-ws',
            'cat' => 'display',
            'icon' => $workspaceMode === 'staff' ? 'health' : ($user['role'] === 'ict' ? 'shield' : 'overview'),
            'label' => $wsSwitchLabel,
            'sub' => $wsSwitchSub,
            'action' => 'switch_workspace',
            'chord' => 'g w',
            'keys' => 'switch workspace my health clinic ict personal mode',
        ];
    }

    array_push(
        $qjCommands,
        ['id' => 'cmd-theme', 'cat' => 'display', 'icon' => 'eye', 'label' => 'Toggle Dark / Light Mode', 'sub' => 'Switch instantly between pure black OLED dark and crisp light', 'action' => 'toggle_theme', 'chord' => 'alt+d', 'state' => 'theme', 'keys' => 'dark mode light theme black oled night appearance'],
        ['id' => 'cmd-hc', 'cat' => 'display', 'icon' => 'shield', 'label' => 'Toggle High-Contrast Mode', 'sub' => 'Force crisp 2px borders and maximum text contrast', 'action' => 'toggle_hc', 'state' => 'hc', 'keys' => 'high contrast accessibility low vision outdoor bright borders'],
        ['id' => 'cmd-cb', 'cat' => 'display', 'icon' => 'chart', 'label' => 'Toggle Colorblind-Safe Palette & Icons', 'sub' => 'Apply Okabe-Ito colors with check/triangle/diamond badges & dashed charts', 'action' => 'toggle_cb', 'state' => 'cb', 'keys' => 'colorblind palette accessibility okabe ito icons dashed'],
        ['id' => 'cmd-font-up', 'cat' => 'display', 'icon' => 'notes', 'label' => 'Increase text size', 'sub' => 'Scale portal typography up (Compact → Default → Large → Extra Large)', 'action' => 'font_up', 'state' => 'font', 'keys' => 'font size larger bigger zoom text readability'],
        ['id' => 'cmd-font-down', 'cat' => 'display', 'icon' => 'notes', 'label' => 'Decrease text size', 'sub' => 'Scale portal typography down cleanly', 'action' => 'font_down', 'state' => 'font', 'keys' => 'font size smaller compact zoom text'],
        ['id' => 'cmd-settings', 'cat' => 'display', 'icon' => 'lock', 'label' => 'Account, appearance & password settings', 'sub' => 'Profile photo, theme, text size, sessions & password', 'href' => url('security'), 'chord' => 'g ,', 'keys' => 'settings account security password photo privacy sessions']
    );
    $qjCommandsJson = json_encode($qjCommands, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
    <!-- Unified Raycast/Spotlight-Style Command Palette & Keyboard Shortcuts (Ctrl+K / Cmd+K / ?) -->
    <div class="qj-backdrop"
         data-qj-modal
         data-qj-mode="<?= h($clinic ? 'clinic' : ($workspaceMode === 'employee' ? 'employee' : 'ict')) ?>"
         <?= $clinic ? 'data-qj-endpoint="' . h(url('employee_quick_search')) . '"' : '' ?>
         data-qj-commands="<?= h($qjCommandsJson) ?>"
         role="dialog"
         aria-modal="true"
         aria-label="Command palette and keyboard shortcuts"
         hidden>
        <div class="qj-dialog">
            <div class="qj-search-row">
                <?php ui_icon('search', 'qj-search-ic'); ?>
                <input type="search"
                       class="qj-input"
                       data-qj-input
                       placeholder="<?= h($qjPlaceholder) ?>"
                       autocomplete="off"
                       spellcheck="false"
                       aria-label="Search commands and shortcuts">
                <button type="button" class="qj-clear-btn" data-qj-clear hidden aria-label="Clear search">Clear</button>
                <button type="button" class="qj-esc-btn" data-qj-close>Esc</button>
            </div>

            <div class="qj-tabs" role="tablist" aria-label="Filter shortcut categories">
                <?php foreach ($qjTabs as $tIdx => $tab): ?>
                    <button type="button"
                            class="qj-tab<?= $tIdx === 0 ? ' is-active' : '' ?>"
                            role="tab"
                            aria-selected="<?= $tIdx === 0 ? 'true' : 'false' ?>"
                            data-qj-tab="<?= h($tab['id']) ?>">
                        <?= h($tab['label']) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="qj-shortcuts" aria-label="Pinned quick actions">
                <?php foreach ($qjPinned as $pin): ?>
                    <a class="qj-sc-pill<?= !empty($pin['primary']) ? ' is-primary' : '' ?>" href="<?= h($pin['href']) ?>">
                        <span><?= h($pin['label']) ?></span>
                        <?php if (!empty($pin['badge'])): ?>
                            <span class="qj-sc-badge numeric"><?= (int)$pin['badge'] ?></span>
                        <?php elseif (!empty($pin['chord'])): ?>
                            <kbd class="qj-sc-kbd"><?= h($pin['chord']) ?></kbd>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="qj-toast" data-qj-toast role="status" aria-live="polite" hidden></div>

            <div class="qj-results" data-qj-results aria-live="polite"></div>

            <div class="qj-footer" aria-hidden="true">
                <span class="qj-ft-item"><kbd>↑</kbd><kbd>↓</kbd> Navigate</span>
                <span class="qj-ft-item"><kbd>↵</kbd> Open / Run</span>
                <span class="qj-ft-item"><kbd>Tab</kbd> Filter</span>
                <span class="qj-ft-item"><kbd>G</kbd> + key Chords</span>
                <span class="qj-ft-item"><kbd>Alt</kbd><kbd>D</kbd> Theme</span>
            </div>
        </div>
    </div>

    <!-- Subtle Floating Chord Hint HUD (briefly visible after pressing 'G' outside an input) -->
    <div class="qj-chord-hud" data-qj-chord-hud role="status" aria-live="polite" hidden></div>
<?php endif; ?>
</body>
</html>
