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
            'health' => ['My health', 'My health', 'health'],
            'consults' => ['My consultations', 'Consultations', 'message'],
            'profile' => ['APE profile', 'APE profile', 'calendar'],
            'reports' => ['My reports', 'My reports', 'report'],
        ];
    } elseif ($user['role'] === 'ict') {
        $nav = ['accounts' => ['User directory', 'Directory', 'account']];
    } else {
        $nav = [
            'clinic' => ['Overview', 'Overview', 'overview'],
            'consults' => ['Consultations', 'Consultations', 'message'],
            'ape' => ['Annual physical exams', 'Exams', 'calendar'],
            'reports' => ['Clinical reports', 'Reports', 'report'],
            'visits' => ['Clinic visits', 'Visits', 'visit'],
            'employees' => ['Employees', 'Employees', 'users'],
            'summary' => ['Clinic summaries', 'Summaries', 'chart'],
        ];
    }
    $selected = match ($page) {
        'visit', 'visit_new' => 'visits',
        'intake', 'report', 'review' => 'reports',
        'consult', 'checkin' => 'consults',
        'profile' => $workspaceMode === 'employee' ? 'profile' : 'employees',
        'chart' => 'employees',
        default => $page,
    };
    preg_match('/^\X/u', trim($user['display_name']), $initial);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · Employee Health</title>
    <!-- Browser tab favicon (generated from browser icon.png); UI/print headers use assets/medical-logo.png -->
    <link rel="icon" type="image/png" href="assets/browser-icon.png">
    <link rel="apple-touch-icon" href="assets/browser-icon.png">
    <link rel="stylesheet" href="<?= h(asset_url('assets/font.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset_url('assets/app.css')) ?>">
    <?php if (!$shell): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/auth.css')) ?>">
    <?php elseif ($page === 'clinic' || $page === 'health'): ?>
        <link rel="stylesheet" href="<?= h(asset_url('assets/dashboard.css')) ?>">
    <?php endif; ?>
    <script src="<?= h(asset_url('assets/app.js')) ?>" defer></script>
</head>
<?php $heroStage = $welcomeSplash || (!$shell && in_array($page, ['login', 'register', 'register_email', 'register_verify', 'register_password'], true)); ?>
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
            <?php foreach ($nav as $link => [$label, $short, $icon]): ?>
                <a class="topbar-pill" href="<?= h(url($link)) ?>" <?= $selected === $link ? 'aria-current="page"' : '' ?>>
                    <?php ui_icon($icon, 'topbar-pill-icon'); ?>
                    <span><?= h($short) ?></span>
                    <?php if ($link === 'consults' && $clinicConsultBadge > 0): ?>
                        <span class="nav-count-badge" aria-label="<?= $clinicConsultBadge ?> open consultations"><?= $clinicConsultBadge ?></span>
                    <?php elseif ($link === 'consults' && $employeeConsultBadge > 0): ?>
                        <span class="nav-count-badge is-reply" aria-label="<?= $employeeConsultBadge ?> clinic <?= $employeeConsultBadge === 1 ? 'reply' : 'replies' ?> awaiting you"><?= $employeeConsultBadge ?></span>
                    <?php endif; ?>
                </a>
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
            <a class="topbar-account<?= $page === 'security' ? ' is-current' : '' ?>" href="<?= h(url('security')) ?>" title="Account and password settings">
                <span class="avatar" aria-hidden="true"><?= h(strtoupper($initial[0] ?? '?')) ?></span>
                <span><strong><?= h($user['display_name']) ?></strong><small><?= h($workspaceMode === 'employee' ? 'DepEd Employee' : ROLE_LABELS[$user['role']]) ?></small></span>
            </a>
            <a class="quiet mobile-sec-btn" href="<?= h(url('security')) ?>" aria-label="Account and password settings" title="Account and password settings"><?php ui_icon('lock'); ?></a>
            <form method="post">
                <?= form_action('logout') ?>
                <button class="quiet signout" type="submit" aria-label="Sign out" title="Sign out"><?php ui_icon('logout'); ?><span>Sign out</span></button>
            </form>
        </div>
    </header>
    <div class="workspace-frame">
        <main class="main-content" id="main-content" tabindex="-1">
<?php elseif ($heroStage): ?>
    <!-- Full-stage split hero layout shared by the landing page and Create Account / email verification flow -->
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

<?php if ($message && !$heroStage): ?>
    <p class="notice <?= h($message[1]) ?>" role="status"><?= h($message[0]) ?></p>
<?php endif; ?>

<?php
$screen = match ($page) {
    'login', 'register', 'register_email', 'register_verify', 'register_password', 'welcome', 'verify', 'setup', 'problem' => 'login',
    'clinic', 'health', 'accounts' => 'home',
    'reports', 'intake', 'report', 'review' => 'labs',
    'ape', 'profile', 'employees' => 'ape',
    'chart' => 'chart',
    'visits', 'visit', 'visit_new', 'summary' => 'visits',
    'consults', 'consult', 'checkin' => 'consults',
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
