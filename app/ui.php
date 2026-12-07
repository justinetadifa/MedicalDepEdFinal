<?php
declare(strict_types=1);

const PAGE_TITLES = [
    'setup' => 'Connect the database', 'login' => 'Sign in', 'register' => 'Create Account',
    'register_email' => 'Email Verification', 'register_verify' => 'Email Verification',
    'register_password' => 'Create a Password', 'welcome' => 'Welcome',
    'verify' => 'Enter your code', 'problem' => 'Page unavailable',
    'clinic' => 'Clinic overview', 'health' => 'My health', 'history' => 'Past medical history', 'profile' => 'APE health profile',
    'ape' => 'Annual physical exams', 'diagnostics' => 'Clinical diagnostics',
    'reports' => 'Clinical reports', 'report' => 'Report details',
    'review' => 'Review report', 'intake' => 'Upload report', 'employees' => 'Employees', 'chart' => 'Employee chart',
    'visits' => 'Clinic visits', 'visit_new' => 'Record clinic visit', 'visit' => 'Clinic visit', 'summary' => 'Clinic reports',
    'consults' => 'Consultations', 'consult' => 'Consultation details', 'consult_new' => 'Request consultation', 'checkin' => 'Request consultation',
    'accounts' => 'User directory', 'security' => 'Account & security', 'avatar' => 'Profile photo',
];

function url(string $page, array $params = []): string
{
    return '?' . http_build_query(['page' => $page] + $params);
}

/**
 * Append file modification timestamp as a cache-buster (?v=...) for local public assets
 * so browsers always load updated CSS, JS, and mascot layers immediately without stale caching.
 */
function asset_url(string $relativePath): string
{
    $full = dirname(__DIR__) . '/public/' . ltrim($relativePath, '/');
    $ver = is_file($full) ? (string)@filemtime($full) : '1';
    return $relativePath . '?v=' . $ver;
}

function ui_icon(string $name, string $class = 'icon'): void
{
    $shape = match ($name) {
        'overview' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'health' => '<path d="M20.8 8.7a4.6 4.6 0 0 0-8.8-1.9 4.6 4.6 0 0 0-8.8 1.9c0 4.4 8.8 10.3 8.8 10.3s8.8-5.9 8.8-10.3Z"/><path d="M7 11h2l1-2 2 4 1-2h4"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-12 5 2 2 4-4"/>',
        'report' => '<path d="M8 3h6l5 5v12a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h2Zm6 0v5h5M8 12h8m-8 4h6"/>',
        'visit' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m-3 3v7m-3.5-3.5h7"/>',
        'users' => '<circle cx="9" cy="7" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2M16 4a3 3 0 0 1 0 6m5 10v-2a4 4 0 0 0-3-3.9"/>',
        'chart' => '<path d="M4 4v16h16M8 16v-4m5 4V8m5 8v-6"/>',
        'account' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10.5" r="1.7"/><path d="M6.5 15.5v-.4a2.5 2.5 0 0 1 5 0v.4M15 10h3m-3 4h3"/>',
        'logout' => '<path d="M9 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4m6-4 4-4-4-4m4 4H9"/>',
        'arrow-up-right' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'arrow-right' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4 4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'eye' => '<path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M3 3l18 18M10.6 10.6a2.8 2.8 0 0 0 3.8 3.8M9.9 5.2A10.7 10.7 0 0 1 12 5c6.2 0 10 7 10 7a17 17 0 0 1-3.3 4.1M6.6 6.7C4 8.5 2 12 2 12s3.8 7 10 7a9.8 9.8 0 0 0 4-.8"/>',
        'refresh' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'message' => '<path d="M21 12a8.5 8.5 0 0 1-8.5 8.5c-1.4 0-2.7-.3-3.9-.9L3 21l1.4-5.2A8.5 8.5 0 1 1 21 12Z"/><path d="M8.5 11.5h7m-7 3h4.5"/>',
        'alert' => '<path d="M10.3 3.9 1.8 18.2A2 2 0 0 0 3.5 21h17a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4m0 4h.01"/>',
        'download' => '<path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3.2 2"/>',
        'camera' => '<path d="M4 8a2 2 0 0 1 2-2h2.2l1.4-2h4.8l1.4 2H18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8Z"/><circle cx="12" cy="13" r="3.5"/>',
        'print' => '<path d="M6 9V4h12v5M6 18H4a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-2"/><rect x="6" y="14" width="12" height="6" rx="1"/>',
        'flask' => '<path d="M10 3v5.5L5.2 17a2.5 2.5 0 0 0 2.2 3.7h9.2a2.5 2.5 0 0 0 2.2-3.7L14 8.5V3M8.5 3h7M7.5 14.5h9"/>',
        'ecg' => '<path d="M3 12h4l2.2-6 3.6 12 2.4-6H21"/>',
        'xray' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 7v10M8.5 9.5h7M8 13h8M9 16h6"/>',
        'upload' => '<path d="M12 16V4m0 0-4 4m4-4 4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'notes' => '<path d="M6 4h12a1 1 0 0 1 1 1v14l-4-2.5L11 19l-5-2.5V5a1 1 0 0 1 1-1Z"/><path d="M9 9h6m-6 3.5h4.5"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
    };
    ?><svg class="<?= h($class) ?>" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor"
        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $shape ?></svg><?php
}

/**
 * Render the 3-layer animated waving DepEd portal mascot (left swaying arm + body + elbow-pivoted waving arm).
 * All three PNG layers share the exact 420x576 canvas so CSS stacks them seamlessly with zero layout shift;
 * both hands animate continuously and react to clicks, hovers, and form typing in public/assets/auth.css + app.js.
 */
function portal_mascot(string $class = ''): void
{
    $classes = trim('mascot-rig ' . $class);
    ?><span class="<?= h($classes) ?>" data-mascot-rig title="Say hi!" aria-hidden="true">
        <img class="mascot-layer mascot-arm-left" src="<?= h(asset_url('assets/portal-mascot-arm-left.png')) ?>" alt="" width="420" height="576">
        <img class="mascot-layer mascot-body" src="<?= h(asset_url('assets/portal-mascot-body.png')) ?>" alt="" width="420" height="576">
        <img class="mascot-layer mascot-arm" src="<?= h(asset_url('assets/portal-mascot-arm.png')) ?>" alt="" width="420" height="576">
    </span><?php
}

function button(string $page, string $text, array $params = [], bool $primary = false): void
{
    ?><a class="button <?= $primary ? 'primary' : 'secondary' ?>" href="<?= h(url($page, $params)) ?>"><?= h($text) ?></a><?php
}

function form_action(string $action, array $values = []): void
{
    echo csrf_field();
    $values = ['action' => $action] + $values;
    foreach ($values as $name => $value) {
        ?><input type="hidden" name="<?= h($name) ?>" value="<?= h($value) ?>"><?php
    }
}

function retry_ocr_button(array $report): void
{
    if (!can_retry_ocr($report)) {
        return;
    }
    ?>
    <form method="post" class="actions" data-once-form>
        <?php form_action('retry_ocr', ['report_id' => $report['id'], 'edit_version' => $report['edit_version']]); ?>
        <button type="submit" class="button secondary">Retry OCR</button>
    </form>
    <?php
}

function date_label(?string $date): string
{
    return $date ? display_date($date) : '—';
}

function status_badge(string $status): void
{
    $approved = $status === 'reviewed';
    ?><span class="status <?= $approved ? 'reviewed' : 'needs_review' ?>"><?= $approved ? 'Submitted' : 'Pending' ?></span><?php
}

function checkpoint(bool $done, string $positive, string $waiting): void
{
    ?><span class="status <?= $done ? 'reviewed' : 'neutral' ?>"><?= h($done ? $positive : $waiting) ?></span><?php
}

function employee_select(array $employees, int $selected = 0): void
{
    ?>
    <label>Employee
      <select name="employee_id" required>
        <option value="">Select an employee</option>
        <?php foreach ($employees as $employee): ?>
            <option value="<?= h($employee['id']) ?>" <?= (int)$employee['id'] === $selected ? 'selected' : '' ?>>
                <?= h($employee['full_name'] . ' · ' . $employee['employee_no'] . ' · ' . $employee['office']) ?>
            </option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
}

function input_field(string $label, string $name, mixed $value = '', string $type = 'text', int $limit = 120, bool $required = false, bool $uppercase = false): void
{
    ?><label><?= h($label) ?>
        <input type="<?= h($type) ?>" name="<?= h($name) ?>" value="<?= h($value ?? '') ?>"
            <?= $type === 'text' ? 'maxlength="' . $limit . '"' : '' ?> <?= $required ? 'required' : '' ?><?= $uppercase ? ' autocapitalize="characters" data-force-uppercase' : '' ?>>
    </label><?php
}

function measurement(string $label, string $key, array $data, string $step = '1'): void
{
    ?><label><?= h($label) ?><input type="number" name="<?= h($key) ?>" value="<?= h($data[$key] ?? '') ?>" min="0" step="<?= h($step) ?>"></label><?php
}

function textarea_field(string $label, string $name, array $data, int $max = 1000): void
{
    ?><label><?= h($label) ?><textarea name="<?= h($name) ?>" maxlength="<?= $max ?>" rows="2"><?= h($data[$name] ?? '') ?></textarea></label><?php
}

function filter_field(string $page, string $search, array $hidden = [], string $placeholder = 'Search'): void
{
    ?><form method="get" class="search-bar">
        <?php foreach (['page' => $page] + $hidden as $key => $value): ?>
            <input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>">
        <?php endforeach; ?>
        <div class="search-input">
            <?php ui_icon('search'); ?>
            <input class="search-field" type="search" aria-label="<?= h($placeholder) ?>" name="q"
                maxlength="100" value="<?= h($search) ?>" placeholder="<?= h($placeholder) ?>">
        </div>
        <button type="submit" class="button secondary">Search</button>
    </form><?php
}

function document_type_field(string $selected): void
{
    ?><label>Document type<select name="document_type">
        <?php foreach (DOCUMENT_TYPES as $key => $label): ?>
            <option value="<?= h($key) ?>" <?= $selected === $key ? 'selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
    </select></label><?php
}

function result_table(array $tests): void
{
    if (!$tests) {
        echo '<p class="empty">No results entered yet.</p>';
        return;
    }
    ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Laboratory measurements"><table class="measurements-table"><thead><tr><th>Panel</th><th>Test</th><th>Result</th><th>Unit</th><th>Reference</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($tests as $test): ?>
        <tr><td><?= h(lab_panel($test)) ?></td><td><?= h($test['test_name']) ?></td><td class="numeric"><?= h($test['result_value']) ?></td><td><?= h($test['unit']) ?></td>
            <td><?= h($test['reference_range'] ?? '') ?></td><td><?= h($test['remark'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
}

function reports_table(array $reports, bool $clinic): void
{
    if (!$reports) {
        echo '<p class="empty">No reports match this view.</p>';
        return;
    }
    ?>
    <div class="table-scroll"><table class="report-table"><thead><tr>
        <th><?= $clinic ? 'Employee / report' : 'Report' ?></th><th>Result date</th><th>Digital status</th><th>Paper original</th><th></th>
    </tr></thead><tbody>
    <?php foreach ($reports as $report): ?>
        <?php $label = $report['report_no'] ?: 'Report #' . $report['id']; ?>
        <tr>
            <td>
                <?php if ($clinic): ?><strong><?= h($report['full_name']) ?></strong><small><?= h($label) ?></small>
                <?php elseif ($report['review_status'] === 'reviewed'): ?><strong><?= h($label) ?></strong><small><?= h($report['laboratory']) ?></small>
                <?php else: ?><strong>Report #<?= h($report['id']) ?></strong><small>Uploaded <?= h(date_label($report['created_at'])) ?></small><?php endif; ?>
            </td>
            <td class="date" data-label="Result date"><?= $clinic || $report['review_status'] === 'reviewed' ? h(date_label($report['report_date'])) : '—' ?></td>
            <td data-label="Digital status"><?php status_badge($report['review_status']); ?>
                <?php if (($report['document_type'] ?? 'laboratory') !== 'laboratory'): ?>
                    <small><?= h(DOCUMENT_TYPES[$report['document_type']]) ?></small>
                    <?php if ($clinic && $report['review_status'] === 'needs_review'): ?><small>Attachment review</small><?php endif; ?>
                <?php elseif ($clinic && $report['review_status'] === 'needs_review' && ($report['document_check'] ?? '') === 'manual_review'): ?>
                    <small>Manual review</small>
                <?php endif; ?>
            </td>
            <td data-label="Paper original"><?= !$report['storage_key'] ? '—' : ($report['paper_received_at'] ? 'Received' : 'To submit') ?></td>
            <td><a class="table-link" href="<?= h(url($clinic && $report['review_status'] === 'needs_review' ? 'review' : 'report', ['id' => $report['id']])) ?>">
                <?= $clinic && $report['review_status'] === 'needs_review' ? 'Review' : 'Open' ?><span class="sr-only"> <?= h($label) ?></span>
            </a></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
}

function problem(int $status, string $detail): never
{
    global $app, $user, $config;
    http_response_code($status);
    $page = 'problem';
    $message = null;
    require $app . '/view.php';
    exit;
}

function compare_label(float $delta, string $unit): string
{
    $number = rtrim(rtrim(number_format(abs($delta), 3, '.', ''), '0'), '.');
    return !$delta || $number === '0' ? 'No change' : ($delta > 0 ? 'Increased by ' : 'Decreased by ') . $number . ' ' . $unit;
}

function vitals_label(array $visit): string
{
    $values = [];
    if ($visit['systolic'] !== null && $visit['diastolic'] !== null) {
        $values[] = 'BP ' . $visit['systolic'] . '/' . $visit['diastolic'] . ' mmHg';
    }
    foreach (['pulse' => ['PR', ' bpm'], 'respiration' => ['RR', '/min'], 'temperature' => ['Temp', ' °C'],
        'spo2' => ['SpO₂', '%'], 'bmi' => ['BMI', ' kg/m²']] as $key => [$label, $unit]) {
        if ($visit[$key] !== null) {
            $values[] = $label . ' ' . $visit[$key] . $unit;
        }
    }
    return $values ? implode(' · ', $values) : '—';
}
