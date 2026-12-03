<a class="text-link" href="<?= h(url('employees')) ?>">← Employees</a>
<div class="page-heading">
    <div><h1><?= h($employee['full_name']) ?></h1><p><?= h($employee['employee_no']) ?> · <?= h($employee['office']) ?></p></div>
    <?php button('intake', 'Upload report', ['employee' => $employee['id'], 'year' => $year], true); ?>
</div>
<nav class="filters chart-tabs" aria-label="Employee chart">
    <?php foreach (['history' => 'Medical History', 'laboratory' => 'Laboratory Results', 'treatment' => 'Treatment Record'] as $tab => $label):
        $active = $tab === $section;
        $params = ['id' => $employee['id'], 'year' => $year];
        if ($tab !== 'history') $params['section'] = $tab;
        ?>
        <a class="filter <?= $active ? 'selected' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>
            href="<?= h(url($tab === 'history' ? 'profile' : 'chart', $params)) ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
</nav>
