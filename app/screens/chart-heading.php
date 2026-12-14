<?php
/**
 * Shared clinic employee chart header and section tab navigation included by
 * chart.php, history.php, diagnostics.php (employee-scoped), and ape.php.
 */
$chParts = preg_split('/\s+/', trim((string)$employee['full_name'])) ?: ['E'];
$chInitials = strtoupper(substr($chParts[0], 0, 1) . (count($chParts) > 1 ? substr((string)end($chParts), 0, 1) : ''));
$chAvatar = $employeeAvatarUrl ?? null;
?>
<a class="text-link back-pill-link" href="<?= h(url('employees')) ?>">← Employees</a>
<div class="page-heading chart-page-heading">
    <div class="chart-heading-id">
        <span class="chart-heading-avatar<?= $chAvatar ? ' has-photo' : '' ?>" aria-hidden="true">
            <?php if ($chAvatar): ?>
                <img class="avatar-img" src="<?= h($chAvatar) ?>" alt="">
            <?php else: ?>
                <?= h($chInitials) ?>
            <?php endif; ?>
        </span>
        <div>
            <h1><?= h($employee['full_name']) ?></h1>
            <p><?= h($employee['employee_no']) ?> · <?= h($employee['office']) ?></p>
        </div>
    </div>
    <div class="actions">
        <?php if ($page === 'history'): ?>
            <button type="button" class="button secondary" data-print-page><?php ui_icon('print'); ?><span>Print summary</span></button>
        <?php endif; ?>
        <?php button('visit_new', 'Record visit', ['employee' => $employee['id']], false); ?>
        <?php button('intake', 'Upload report', ['employee' => $employee['id'], 'year' => $year], true); ?>
    </div>
</div>
<nav class="filters chart-tabs" aria-label="Employee chart">
    <?php
    $chartTabs = [
        'pmh' => ['Past Medical History', url('history', ['id' => $employee['id'], 'year' => $year])],
        'laboratory' => ['Laboratory Results', url('diagnostics', ['cat' => 'laboratory', 'view' => 'results', 'employee' => $employee['id']])],
        'ecg' => ['ECG Results', url('diagnostics', ['cat' => 'ecg', 'view' => 'results', 'employee' => $employee['id']])],
        'xray' => ['X-Ray Results', url('diagnostics', ['cat' => 'xray', 'view' => 'results', 'employee' => $employee['id']])],
        'treatment' => ['Treatment Record', url('chart', ['id' => $employee['id'], 'year' => $year, 'section' => 'treatment'])],
        'history' => ['APE Profile', url('profile', ['id' => $employee['id'], 'year' => $year])],
    ];
    foreach ($chartTabs as $tab => [$label, $href]):
        $active = $tab === $section;
        ?>
        <a class="filter <?= $active ? 'selected' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>
            href="<?= h($href) ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
</nav>
