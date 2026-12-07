<?php
declare(strict_types=1);

$title = PAGE_TITLES[$page];
// Render the Welcome splash full-stage (without sidebar/topbar chrome) just like the registration flow.
$welcomeSplash = $user !== null && $page === 'welcome';
$shell = $user !== null && $page !== 'setup' && !$welcomeSplash;
if ($shell) {
    $workspaceMode = active_workspace($user);
    $workspace = $workspaceMode === 'employee'
        ? 'Employee health workspace'
        : ($user['role'] === 'ict' ? 'ICT workspace' : 'Clinic workspace');
    $home = home_page($user);
    $clinicConsultBadge = 0;
    $employeeConsultBadge = 0;
    if ($workspaceMode === 'staff' && is_clinic($user) && isset($db)) {
        $cBadgeRow = row($db, "SELECT COUNT(*) AS c FROM consultations WHERE status <> 'resolved'");
        $clinicConsultBadge = (int)($cBadgeRow['c'] ?? 0);
    } elseif ($workspaceMode === 'employee' && !empty($user['employee_id']) && isset($db)) {
        $employeeConsultBadge = employee_consultation_attention_count($db, (int)$user['employee_id']);
    }
    if ($workspaceMode === 'employee') {
        $nav = [
            'health' => ['label' => 'My health', 'short' => 'My health', 'icon' => 'health', 'href' => url('health')],
            'history' => ['label' => 'Past medical history', 'short' => 'History', 'icon' => 'history', 'href' => url('history')],
            'lab_menu' => [
                'label' => 'Laboratory results', 'short' => 'Laboratory', 'icon' => 'flask',
                'items' => [
                    ['label' => 'Upload Laboratory Result', 'sub' => 'Scan & OCR multiple lab sheets', 'icon' => 'upload', 'href' => url('intake', ['type' => 'laboratory'])],
                    ['label' => 'View Uploaded Lab Results', 'sub' => 'Filter by test, panel & date', 'icon' => 'report', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']),
                     'chips' => [
                         ['Chemistry', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Chemistry'])],
                         ['Hematology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Hematology'])],
                         ['Urinalysis', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Urinalysis'])],
                         ['Endocrinology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Endocrinology/Tumor Markers'])],
                     ]],
                    ['label' => 'Interpretation', 'sub' => 'Clinic impressions & flagged findings', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])],
                ],
            ],
            'ecg_menu' => [
                'label' => 'ECG results', 'short' => 'ECG', 'icon' => 'ecg',
                'items' => [
                    ['label' => 'Upload ECG Result', 'sub' => 'Upload scanned ECG tracings', 'icon' => 'upload', 'href' => url('intake', ['type' => 'ecg'])],
                    ['label' => 'View ECG Result', 'sub' => 'Inspect uploaded ECG records', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Clinician ECG reading & notes', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'interpretation'])],
                ],
            ],
            'xray_menu' => [
                'label' => 'X-Ray results', 'short' => 'X-Ray', 'icon' => 'xray',
                'items' => [
                    ['label' => 'Upload X-Ray Result', 'sub' => 'Upload scanned chest X-Ray reports', 'icon' => 'upload', 'href' => url('intake', ['type' => 'xray'])],
                    ['label' => 'View X-Ray Result', 'sub' => 'Inspect uploaded X-Ray films & reports', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Radiology & physician impression', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'interpretation'])],
                ],
            ],
            'treatment_menu' => [
                'label' => 'Treatment record', 'short' => 'Treatment', 'icon' => 'visit',
                'items' => [
                    ['label' => 'Treatment Record', 'sub' => 'Clinic visits, care & prescriptions', 'icon' => 'visit', 'href' => url('diagnostics', ['cat' => 'treatment', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Clinician guidance & follow-ups', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation'])],
                    ['label' => 'APE Health Profile', 'sub' => 'Annual Physical Exam summary', 'icon' => 'calendar', 'href' => url('profile')],
                    ['label' => 'All My Uploads', 'sub' => 'Track pending & submitted files', 'icon' => 'report', 'href' => url('reports')],
                ],
            ],
            'consults' => ['label' => 'My consultations', 'short' => 'Consults', 'icon' => 'message', 'href' => url('consults'), 'badge' => $employeeConsultBadge, 'badge_class' => 'is-reply'],
        ];
    } elseif ($user['role'] === 'ict') {
        $nav = ['accounts' => ['label' => 'User directory', 'short' => 'Directory', 'icon' => 'account', 'href' => url('accounts')]];
    } else {
        $nav = [
            'clinic' => ['label' => 'Overview', 'short' => 'Overview', 'icon' => 'overview', 'href' => url('clinic')],
            'lab_menu' => [
                'label' => 'Laboratory results', 'short' => 'Laboratory', 'icon' => 'flask',
                'items' => [
                    ['label' => 'Upload Laboratory Result', 'sub' => 'Batch upload & RapidOCR extract', 'icon' => 'upload', 'href' => url('intake', ['type' => 'laboratory'])],
                    ['label' => 'View Uploaded Lab Results', 'sub' => 'Chemistry, Hematology, Urinalysis & Endo', 'icon' => 'report', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'results']),
                     'chips' => [
                         ['Chemistry', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Chemistry'])],
                         ['Hematology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Hematology'])],
                         ['Urinalysis', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Urinalysis'])],
                         ['Endocrinology', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Endocrinology/Tumor Markers'])],
                     ]],
                    ['label' => 'Interpretation', 'sub' => 'Write & review lab interpretations', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])],
                    ['label' => 'Division Review Queue', 'sub' => 'Triage reports by DepEd division', 'icon' => 'overview', 'href' => url('reports')],
                ],
            ],
            'ecg_menu' => [
                'label' => 'ECG results', 'short' => 'ECG', 'icon' => 'ecg',
                'items' => [
                    ['label' => 'Upload ECG Result', 'sub' => 'Batch upload ECG tracings', 'icon' => 'upload', 'href' => url('intake', ['type' => 'ecg'])],
                    ['label' => 'View ECG Result', 'sub' => 'Inspect all uploaded ECGs', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Enter & review ECG impressions', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'ecg', 'view' => 'interpretation'])],
                ],
            ],
            'xray_menu' => [
                'label' => 'X-Ray results', 'short' => 'X-Ray', 'icon' => 'xray',
                'items' => [
                    ['label' => 'Upload X-Ray Result', 'sub' => 'Batch upload chest X-Ray scans', 'icon' => 'upload', 'href' => url('intake', ['type' => 'xray'])],
                    ['label' => 'View X-Ray Result', 'sub' => 'Inspect all uploaded X-Rays', 'icon' => 'eye', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'results'])],
                    ['label' => 'Interpretation', 'sub' => 'Enter & review X-Ray findings', 'icon' => 'notes', 'href' => url('diagnostics', ['cat' => 'xray', 'view' => 'interpretation'])],
                ],
            ],
            'treatment_menu' => [
                'label' => 'Treatment & Consults', 'short' => 'Treatment', 'icon' => 'visit', 'badge' => $clinicConsultBadge, 'badge_class' => '',
                'items' => [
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
    $selected = match ($page) {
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
        'visit', 'visit_new', 'visits' => 'treatment_menu',
        'consults', 'consult', 'checkin' => $workspaceMode === 'employee' ? 'consults' : 'treatment_menu',
        'ape', 'summary' => 'exams_menu',
        'history' => $workspaceMode === 'employee' ? 'history' : 'employees',
        'profile' => $workspaceMode === 'employee' ? 'treatment_menu' : 'employees',
        'chart' => 'employees',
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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · Employee Health</title>
    <!-- Browser tab favicon (zoomed & sharpened from browserLogo.png); UI/print headers use assets/medical-logo.png -->
    <link rel="icon" type="image/png" sizes="256x256" href="<?= h(asset_url('assets/browser-icon.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= h(asset_url('assets/apple-touch-icon.png')) ?>">
    <link rel="shortcut icon" href="<?= h(asset_url('favicon.ico')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/font.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/app.css')) ?>">
    <?php if (!$shell): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/auth.css')) ?>">
    <?php elseif ($page === 'clinic' || $page === 'health'): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/dashboard.css')) ?>">
    <?php endif; ?>
    <script src="<?= h(asset_url('assets/app.js')) ?>" defer></script>
</head>
<?php $heroStage = $welcomeSplash || (!$shell && in_array($page, ['login', 'verify'], true)); ?>
<body class="<?= $shell ? trim('workspace' . ($workspaceMode === 'employee' ? ' workspace-employee' : '') . ($page === 'health' ? ' workspace-spatial' : '')) : ($heroStage ? 'auth-page hero-landing' : 'auth-page') ?>">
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
            <?php if (can_switch_workspace($user)): ?>
                <form method="post" class="workspace-switch-form">
                    <?= form_action('switch_workspace', ['mode' => $workspaceMode === 'staff' ? 'employee' : 'staff']) ?>
                    <button type="submit" class="workspace-switch-btn" title="Switch between your personal employee health view and your assigned staff workspace">
                        <?= $workspaceMode === 'staff' ? 'My Health' : ($user['role'] === 'ict' ? 'ICT Directory' : 'Clinic View') ?>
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
    $mobMoreActive = in_array($page, ['employees', 'ape', 'summary', 'chart', 'visit_new'], true);
    ?>
    <div class="mobile-sheet-backdrop" data-mobile-sheet-backdrop hidden></div>
    <?php if ($workspaceMode === 'employee'): ?>
        <div class="mobile-sheet" id="mobile-sheet-records" data-mobile-sheet="records" role="dialog" aria-modal="true" aria-label="Clinical records and diagnostics" hidden>
            <div class="mobile-sheet-handle" aria-hidden="true"></div>
            <div class="mobile-sheet-head">
                <strong>Records &amp; Diagnostics</strong>
                <button type="button" class="mobile-sheet-close" data-mobile-sheet-close aria-label="Close records menu">×</button>
            </div>
            <div class="mobile-sheet-grid">
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-chem"><?php ui_icon('flask'); ?></span>
                        <span><strong>Laboratory</strong><small>Results &amp; panels</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Chemistry'])) ?>">Chemistry</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Hematology'])) ?>">Hematology</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Urinalysis'])) ?>">Urinalysis</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'panel' => 'Endocrinology/Tumor Markers'])) ?>">Endocrinology</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-hema"><?php ui_icon('ecg'); ?></span>
                        <span><strong>ECG</strong><small>Tracings &amp; reading</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('intake', ['type' => 'ecg'])) ?>">Upload ECG</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">View ECG</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-endo"><?php ui_icon('xray'); ?></span>
                        <span><strong>X-Ray</strong><small>Films &amp; radiology</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('intake', ['type' => 'xray'])) ?>">Upload X-Ray</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">View X-Ray</a>
                        <a class="is-dark" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'interpretation'])) ?>">Interpretation</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-urin"><?php ui_icon('visit'); ?></span>
                        <span><strong>Treatment &amp; APE</strong><small>Visits &amp; profile</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'results'])) ?>">Treatments</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'interpretation'])) ?>">Guidance</a>
                        <a href="<?= h(url('profile')) ?>">APE Profile</a>
                        <a href="<?= h(url('reports')) ?>">All Uploads</a>
                    </div>
                </div>
            </div>
        </div>
        <nav class="mobile-dock" aria-label="Mobile employee navigation">
            <a class="mdock-item<?= $page === 'health' ? ' is-active' : '' ?>" href="<?= h(url('health')) ?>" <?= $page === 'health' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('health', 'mdock-icon'); ?>
                <span>Home</span>
            </a>
            <button type="button" class="mdock-item<?= $mobRecordsActive ? ' is-active' : '' ?>" data-mobile-sheet-open="records" aria-expanded="false" aria-controls="mobile-sheet-records">
                <?php ui_icon('flask', 'mdock-icon'); ?>
                <span>Records</span>
            </button>
            <a class="mdock-item mdock-fab<?= $page === 'intake' ? ' is-active' : '' ?>" href="<?= h(url('intake', ['type' => 'laboratory'])) ?>" <?= $page === 'intake' ? 'aria-current="page"' : '' ?>>
                <span class="mdock-fab-circle"><?php ui_icon('upload', 'mdock-icon'); ?></span>
                <span>Upload</span>
            </a>
            <a class="mdock-item<?= $page === 'history' ? ' is-active' : '' ?>" href="<?= h(url('history')) ?>" <?= $page === 'history' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('history', 'mdock-icon'); ?>
                <span>History</span>
            </a>
            <a class="mdock-item<?= in_array($page, ['consults', 'consult', 'checkin'], true) ? ' is-active' : '' ?>" href="<?= h(url('consults')) ?>" <?= in_array($page, ['consults', 'consult', 'checkin'], true) ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('message', 'mdock-icon'); ?>
                <span>Consults</span>
                <?php if ($employeeConsultBadge > 0): ?>
                    <span class="mdock-badge is-reply"><?= $employeeConsultBadge ?></span>
                <?php endif; ?>
            </a>
        </nav>
    <?php elseif ($user['role'] === 'ict'): ?>
        <nav class="mobile-dock is-compact" aria-label="Mobile ICT navigation">
            <a class="mdock-item<?= $page === 'accounts' ? ' is-active' : '' ?>" href="<?= h(url('accounts')) ?>" <?= $page === 'accounts' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('account', 'mdock-icon'); ?>
                <span>Directory</span>
            </a>
            <a class="mdock-item<?= $page === 'security' ? ' is-active' : '' ?>" href="<?= h(url('security')) ?>" <?= $page === 'security' ? 'aria-current="page"' : '' ?>>
                <?php ui_icon('lock', 'mdock-icon'); ?>
                <span>Account</span>
            </a>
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
                        <a href="<?= h(url('intake', ['type' => 'laboratory'])) ?>">Upload Lab</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">Lab Results</a>
                        <a href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'interpretation'])) ?>">Interpretation</a>
                        <a class="is-dark" href="<?= h(url('reports')) ?>">Division Queue</a>
                    </div>
                </div>
                <div class="mobile-sheet-card">
                    <a class="mobile-sheet-main" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">
                        <span class="ms-icon is-hema"><?php ui_icon('ecg'); ?></span>
                        <span><strong>ECG</strong><small>Tracings &amp; notes</small></span>
                    </a>
                    <div class="ms-sublinks">
                        <a href="<?= h(url('intake', ['type' => 'ecg'])) ?>">Upload ECG</a>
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
                        <a href="<?= h(url('intake', ['type' => 'xray'])) ?>">Upload X-Ray</a>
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

<?php if ($shell && !empty($user['must_change_password']) && $page !== 'security'): ?>
    <div class="default-pw-ribbon" role="status">
        <div class="default-pw-ribbon-copy">
            <?php ui_icon('lock', 'default-pw-icon'); ?>
            <span class="default-pw-full"><strong>General password active:</strong> Your account is still using an ICT-issued default password. Update it to protect your health records.</span>
            <span class="default-pw-short"><strong>Default password active</strong></span>
        </div>
        <a class="default-pw-ribbon-btn" href="<?= h(url('security', ['prompt' => 'password'])) ?>#update-password">
            <span class="default-pw-full">Change password now →</span>
            <span class="default-pw-short">Update →</span>
        </a>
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
    'consults', 'consult', 'checkin' => 'consults',
    'history' => 'history',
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
</body>
</html>
