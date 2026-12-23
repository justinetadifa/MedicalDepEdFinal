<?php
declare(strict_types=1);

/**
 * Shared HTML rendering helpers, route/asset URL builders, SVG icon sprite
 * helper, form input components, mobile lab card grouping, and error page renderer.
 */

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
    'bp_rounds' => 'Daily BP Rounds', 'bp_round' => 'Review BP Round', 'followups' => 'Follow-ups & recall',
    'consults' => 'Consultations', 'consult' => 'Consultation details', 'consult_new' => 'Request consultation', 'checkin' => 'Request consultation',
    'accounts' => 'User directory', 'audit' => 'Security & audit', 'security' => 'Account & settings', 'avatar' => 'Profile photo',
    'print_ape' => 'APE health profile',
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
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 6-2.5 6-2.5 8a1 1 0 0 0 1 1h15a1 1 0 0 0 1-1c0-2-2.5-2-2.5-8M10 20a2.2 2.2 0 0 0 4 0"/>',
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
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'shield' => '<path d="M12 3 4.5 6.2v5.4c0 4.6 3.2 8.7 7.5 9.9 4.3-1.2 7.5-5.3 7.5-9.9V6.2L12 3Z"/><path d="m9 12 2 2 4-4"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/>',
        'monitor' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8m-4-4v4"/>',
        'type' => '<path d="M4 7V5h16v2M9 19h6M12 5v14"/>',
        'mic' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 10a7 7 0 0 0 14 0m-7 7v4m-3 0h6"/>',
        'stop-square' => '<rect x="6" y="6" width="12" height="12" rx="2" fill="currentColor" stroke="none"/>',
        'volume' => '<path d="M11 5 6 9H3v6h3l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/>',
        'sliders' => '<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="8" cy="6" r="2" fill="currentColor"/><circle cx="16" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>',
        'contrast' => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18V3Z" fill="currentColor" stroke="none"/>',
        'swatch' => '<circle cx="8.5" cy="8.5" r="3.2"/><circle cx="15.5" cy="8.5" r="3.2"/><circle cx="12" cy="15.2" r="3.2"/>',
        'crop' => '<path d="M6 2v14a2 2 0 0 0 2 2h14"/><path d="M18 22V8a2 2 0 0 0-2-2H2"/>',
        'rotate-cw' => '<path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/>',
        'flip-h' => '<path d="M12 3v18"/><path d="m8 7-5 5 5 5V7Z"/><path d="m16 7 5 5-5 5V7Z"/>',
        'shuffle' => '<path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/>',
        'smile' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5a4 4 0 0 0 7 0"/><circle cx="9" cy="10" r=".8" fill="currentColor"/><circle cx="15" cy="10" r=".8" fill="currentColor"/>',
        'sparkles' => '<path d="M12 3l1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6L12 3Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
    };
    ?><svg class="<?= h($class) ?>" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor"
        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $shape ?></svg><?php
}

/**
 * Read validated non-sensitive display & accessibility preferences (theme, font scale,
 * high-contrast mode, colorblind-safe palette) from browser cookies so PHP emits the
 * active root classes on <html> on first paint with zero flash under strict CSP.
 *
 * @return array{theme:string, font:string, hc:bool, cb:bool, html_classes:string}
 */
function ui_display_preferences(): array
{
    $rawTheme = strtolower(trim((string)($_COOKIE['deped_ui_theme'] ?? 'light')));
    $theme = in_array($rawTheme, ['light', 'dark', 'system'], true) ? $rawTheme : 'light';
    $rawFont = strtolower(trim((string)($_COOKIE['deped_ui_font'] ?? 'md')));
    $font = in_array($rawFont, ['sm', 'md', 'lg', 'xl'], true) ? $rawFont : 'md';
    $hc = (string)($_COOKIE['deped_ui_hc'] ?? '0') === '1';
    $cb = (string)($_COOKIE['deped_ui_cb'] ?? '0') === '1';

    $classes = ['theme-' . $theme, 'fs-' . $font];
    if ($theme === 'dark') {
        $classes[] = 'is-dark-active';
    }
    if ($hc) {
        $classes[] = 'a11y-hc';
    }
    if ($cb) {
        $classes[] = 'a11y-cb';
    }
    return [
        'theme' => $theme,
        'font' => $font,
        'hc' => $hc,
        'cb' => $cb,
        'html_classes' => implode(' ', $classes),
    ];
}

/**
 * Render an accessible, CSP-compliant Web Speech API Voice Dictation toolbar (en-PH / fil-PH)
 * paired with any consultation textarea by ID. Never auto-submits; inserts editable text cleanly.
 */
function voice_dictation_toolbar(string $targetId, string $label = 'Voice dictation', bool $compact = false): void
{
    ?>
    <div class="vd-bar<?= $compact ? ' is-compact' : '' ?>" data-voice-dictation data-vd-target="<?= h($targetId) ?>">
        <div class="vd-controls">
            <button type="button" class="vd-btn" data-vd-toggle aria-pressed="false" aria-label="<?= h($label) ?>">
                <span class="vd-ic-mic" aria-hidden="true"><?php ui_icon('mic', 'vd-ic'); ?></span>
                <span class="vd-ic-stop" aria-hidden="true" hidden><?php ui_icon('stop-square', 'vd-ic'); ?></span>
                <span class="vd-btn-lbl" data-vd-label>Dictate</span>
                <span class="vd-timer numeric" data-vd-timer hidden>0:00</span>
            </button>
            <div class="vd-lang-seg" role="group" aria-label="Dictation language">
                <button type="button" class="vd-lang-btn is-active" data-vd-lang="en-PH" aria-pressed="true" title="English (Philippines)">EN</button>
                <button type="button" class="vd-lang-btn" data-vd-lang="fil-PH" aria-pressed="false" title="Filipino / Tagalog">FIL</button>
            </div>
        </div>
        <span class="vd-status" data-vd-status aria-live="polite">Speak in English or Filipino · review before sending</span>
    </div>
    <?php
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

/**
 * Render the interactive full-screen Mascot Scanning Stage overlay used during document/BP OCR uploads.
 * 100% CSP-compliant (zero inline style= or script); controlled by public/assets/app.js.
 */
function portal_scan_stage(): void
{
    ?>
    <div class="mscan-overlay" data-scan-stage role="dialog" aria-modal="true" aria-labelledby="mscan-title" aria-live="polite" hidden>
        <div class="mscan-card" data-scan-card>
            <div class="mscan-ambient" aria-hidden="true">
                <span class="mscan-orb is-blue"></span>
                <span class="mscan-orb is-gold"></span>
            </div>

            <div class="mscan-top">
                <span class="mscan-live-pill" data-scan-pill>
                    <?php ui_icon('ecg', 'mscan-live-ic'); ?>
                    <span data-scan-pill-text>Scanning document</span>
                </span>
                <span class="mscan-pct numeric" data-scan-pct>0%</span>
            </div>

            <div class="mscan-arena">
                <div class="mscan-halo" aria-hidden="true"></div>
                <div class="mscan-sparkles" aria-hidden="true">
                    <span class="mscan-spark s1">✦</span>
                    <span class="mscan-spark s2">✦</span>
                    <span class="mscan-spark s3">•</span>
                    <span class="mscan-spark s4">✦</span>
                </div>

                <div class="mscan-doc-card" data-scan-doc-wrap hidden aria-hidden="true">
                    <img class="mscan-doc-img" data-scan-doc-img alt="">
                    <span class="mscan-doc-beam"></span>
                    <span class="mscan-doc-check">✓</span>
                </div>

                <div class="mscan-mascot-wrap">
                    <?php portal_mascot('mscan-mascot'); ?>
                    <span class="mscan-ground-shadow" aria-hidden="true"></span>
                </div>

                <span class="mscan-victory-seal" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
                </span>
            </div>

            <div class="mscan-copy">
                <h2 id="mscan-title" class="mscan-title" data-scan-title>Reading your scan…</h2>
                <p class="mscan-sub" data-scan-sub>Spotting text, headings, and values for you.</p>
            </div>

            <div class="mscan-tokens" data-scan-tokens hidden aria-label="Extracted results preview"></div>

            <div class="mscan-progress-wrap">
                <progress class="mscan-meter" max="100" value="0" data-scan-meter></progress>
                <ol class="mscan-steps" data-scan-steps aria-label="Scan progress steps">
                    <li class="mscan-step is-active" data-scan-step="0"><span>1</span> Upload</li>
                    <li class="mscan-step" data-scan-step="1"><span>2</span> Read text</li>
                    <li class="mscan-step" data-scan-step="2"><span>3</span> Open results</li>
                </ol>
            </div>

            <div class="mscan-foot" data-scan-foot hidden>
                <a class="mscan-go-btn" data-scan-go href="#">Open results now →</a>
            </div>
        </div>
    </div>
    <?php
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
    $label = match ($status) {
        'reviewed' => 'Approved', 'returned' => 'Returned', 'employee_draft' => 'Draft', default => 'Pending',
    };
    ?><span class="status <?= $status === 'reviewed' ? 'reviewed' : 'needs_review' ?>"><?= h($label) ?></span><?php
}

function lab_bell(): void
{
    ?><button type="button" class="lab-bell" data-lab-bell aria-label="Lab notifications" aria-haspopup="dialog" aria-controls="lab-notifications" aria-expanded="false">
        <?php ui_icon('bell'); ?><span hidden></span>
    </button><?php
}

/** One row for the server-rendered clinic summary and the live bell's template. */
function lab_event_row(?array $item = null): void
{
    ?>
    <a class="lab-event" <?php if ($item): ?>data-type="<?= h($item['type']) ?>" href="<?= h(url('review', ['id' => $item['id']])) ?>"<?php endif; ?>>
        <span class="lab-portrait" aria-hidden="true"><?= h($item['initials'] ?? '') ?>
            <?php if (!empty($item['avatar'])): ?><img alt="" src="<?= h($item['avatar']) ?>"><?php endif; ?>
        </span>
        <span class="lab-event-copy">
            <span class="lab-event-heading">
                <b><?= h($item['name'] ?? '') ?></b>
                <time datetime="<?= h($item['date'] ?? '') ?>"><?= h($item['time'] ?? '') ?></time>
            </span>
            <span class="lab-event-division"><?= h($item['division'] ?? '') ?></span>
            <span class="lab-event-meta">
                <span class="lab-event-type"><?= h($item['badge'] ?? '') ?></span>
                <span class="lab-event-id">Report #<?= (int)($item['id'] ?? 0) ?></span>
            </span>
        </span>
        <?php ui_icon('chevron-right', 'lab-event-arrow'); ?>
    </a>
    <?php
}

function lab_tracker(array $progress): void
{
    $steps = ['draft' => 'Draft', 'submitted' => 'Submitted', 'review' => 'Under review', 'approved' => 'Approved'];
    $current = $progress['stage'];
    if ($current === 'returned') {
        $steps['returned'] = 'Correction needed';
        unset($steps['approved']);
    }
    $passed = true;
    ?>
    <ol class="lab-track" aria-label="Lab report progress">
        <?php foreach ($steps as $key => $label):
            $active = $key === $current;
            if ($active) $passed = false;
            $date = $progress['dates'][$key] ?? null;
        ?>
            <li class="<?= $passed || $current === 'approved' ? 'is-complete' : ($active ? 'is-current' : '') ?><?= $key === 'returned' ? ' is-returned' : '' ?>" <?= $active ? 'aria-current="step"' : '' ?>>
                <span><?= h($label) ?></span>
                <?php if ($date): ?><time datetime="<?= h(date('c', strtotime($date))) ?>"><?= h(date('M j', strtotime($date))) ?></time><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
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

function lab_human_test_name(string $raw): string
{
    $name = trim(preg_replace('/\s+/', ' ', $raw));
    if ($name === '') {
        return '';
    }
    // Preserve already mixed-case names (e.g. "Fasting Blood Sugar", "Blood Uric Acid")
    if (preg_match('/[a-z]/', $name)) {
        return $name;
    }
    $keepUpper = [
        'HDL', 'LDL', 'VLDL', 'SGPT', 'SGOT', 'ALT', 'AST', 'BUN', 'FBS', 'RBS',
        'CBC', 'RBC', 'WBC', 'MCV', 'MCH', 'MCHC', 'RDW', 'MPV', 'TSH', 'FT3',
        'FT4', 'T3', 'T4', 'ECG', 'EKG', 'ALP', 'GGT', 'PSA', 'ESR', 'CRP',
        'IGG', 'IGM', 'HIV', 'HBSAG', 'VDRL', 'RPR', 'LDH', 'CPK', 'CK', 'BP', 'BMI',
    ];
    $special = ['HBA1C' => 'HbA1c', 'EGFR' => 'eGFR', 'PH' => 'pH'];

    return preg_replace_callback('/[A-Z0-9]+/', static function (array $m) use ($keepUpper, $special): string {
        $tok = $m[0];
        if (isset($special[$tok])) {
            return $special[$tok];
        }
        if (in_array($tok, $keepUpper, true) || strlen($tok) <= 2) {
            return $tok;
        }
        return ucfirst(strtolower($tok));
    }, $name) ?? $name;
}

function lab_is_si_unit(string $unit): bool
{
    $u = strtolower(trim($unit));
    return str_contains($u, 'mmol') || str_contains($u, 'umol') || str_contains($u, 'µmol');
}

function lab_group_mobile_results(array $tests, array $findings = []): array
{
    $panels = [];
    foreach ($tests as $row) {
        $panel = lab_panel($row);
        $rawName = trim((string)($row['test_name'] ?? ''));
        $normKey = strtolower(preg_replace('/\s+/', ' ', $rawName));
        $rowOrder = (int)($row['row_order'] ?? 0);
        $ev = ($rowOrder > 0 && isset($findings[$rowOrder])) ? $findings[$rowOrder] : null;
        $val = trim((string)($row['result_value'] ?? ''));
        $unit = trim((string)($row['unit'] ?? ''));
        $ref = trim((string)($row['reference_range'] ?? ''));
        $rem = trim((string)($row['remark'] ?? ''));

        if (!isset($panels[$panel])) {
            $panels[$panel] = [];
        }

        if ($normKey !== '' && isset($panels[$panel][$normKey])) {
            $item = &$panels[$panel][$normKey];
            $existingSi = lab_is_si_unit($item['unit']);
            $newSi = lab_is_si_unit($unit);

            // Deduplicate identical numeric enzymatic units (e.g., 28.2 IU/L vs 28.20 U/L)
            $sameNum = is_numeric($item['value']) && is_numeric($val) && abs((float)$item['value'] - (float)$val) < 0.001;
            $bothEnzyme = in_array(strtolower($item['unit']), ['u/l', 'iu/l'], true) && in_array(strtolower($unit), ['u/l', 'iu/l'], true);

            if ($existingSi && !$newSi) {
                // Promote conventional reading (mg/dL, U/L) to primary and tuck SI below
                $prevSecondary = trim($item['value'] . ' ' . $item['unit']);
                if ($prevSecondary !== '' && !in_array($prevSecondary, $item['secondary'], true)) {
                    $item['secondary'][] = $prevSecondary;
                }
                $item['value'] = $val;
                $item['unit'] = $unit;
                if ($ref !== '') {
                    $item['ref'] = $ref;
                }
                if ($rowOrder > 0) {
                    $item['row_order'] = $rowOrder;
                }
            } elseif (!($sameNum && ($bothEnzyme || strtolower($item['unit']) === strtolower($unit)))) {
                $alt = trim($val . ' ' . $unit);
                if ($alt !== '' && !in_array($alt, $item['secondary'], true)) {
                    $item['secondary'][] = $alt;
                }
            }
            if ($rem !== '' && $item['remark'] === '') {
                $item['remark'] = $rem;
            }
            if ($ev !== null) {
                $prio = static fn (?array $e): int => match ($e['comparison'] ?? '') {
                    'above_range', 'below_range' => 3,
                    'needs_clinician_review' => 2,
                    'within_range' => 1,
                    default => 0,
                };
                if ($prio($ev) > $prio($item['ev'])) {
                    $item['ev'] = $ev;
                    if ($rowOrder > 0) {
                        $item['row_order'] = $rowOrder;
                    }
                }
            }
            unset($item);
        } else {
            $key = $normKey !== '' ? $normKey : ('row_' . count($panels[$panel]));
            $panels[$panel][$key] = [
                'name' => lab_human_test_name($rawName),
                'value' => $val,
                'unit' => $unit,
                'ref' => $ref,
                'remark' => $rem,
                'secondary' => [],
                'ev' => $ev,
                'row_order' => $rowOrder,
            ];
        }
    }
    return $panels;
}

function lab_mobile_cards(array $tests, array $findings = [], array $openConsultByFinding = [], int $reportId = 0, bool $clinic = false): void
{
    $grouped = lab_group_mobile_results($tests, $findings);
    if (!$grouped) {
        return;
    }
    ?>
    <div class="lab-mob-panels" role="region" aria-label="Laboratory results summary">
        <?php foreach ($grouped as $panelName => $items):
            $count = count($items);
        ?>
            <section class="lab-mob-group">
                <header class="lab-mob-group-head">
                    <h3><?= h($panelName) ?></h3>
                    <span class="lab-mob-count"><?= $count ?> <?= $count === 1 ? 'test' : 'tests' ?></span>
                </header>
                <ul class="lab-mob-list">
                    <?php foreach ($items as $it):
                        $ev = $it['ev'];
                        $fKey = $ev ? ($ev['finding_key'] ?? '') : '';
                        $openC = $fKey !== '' ? ($openConsultByFinding[$fKey] ?? null) : null;
                        $isFlagged = $ev && in_array($ev['comparison'] ?? '', ['above_range', 'below_range'], true);
                    ?>
                        <li class="lab-mob-row<?= $isFlagged ? ' is-flagged' : '' ?>">
                            <div class="lab-mob-left">
                                <strong class="lab-mob-name"><?= h($it['name']) ?></strong>
                                <?php if ($it['ref'] !== ''): ?>
                                    <span class="lab-mob-ref">Ref <?= h($it['ref']) ?></span>
                                <?php endif; ?>
                                <?php if ($it['remark'] !== ''): ?>
                                    <span class="lab-mob-remark"><?= h($it['remark']) ?></span>
                                <?php endif; ?>
                                <?php if ($ev): ?>
                                    <div class="lab-mob-eval">
                                        <?php finding_badge($ev); ?>
                                        <?php if (!$clinic && $openC): ?>
                                            <a class="lab-mob-act" href="<?= h(url('consult', ['id' => $openC['id']])) ?>">Open consult</a>
                                        <?php elseif (!$clinic && !empty($ev['check_in_eligible']) && $reportId > 0): ?>
                                            <a class="lab-mob-act" href="<?= h(url('checkin', ['kind' => 'lab_result', 'source_id' => $reportId, 'item' => $it['row_order']])) ?>">Ask clinic</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="lab-mob-right">
                                <div class="lab-mob-val numeric">
                                    <strong><?= h($it['value'] !== '' ? $it['value'] : '—') ?></strong>
                                    <?php if ($it['unit'] !== ''): ?><span class="lab-mob-unit"><?= h($it['unit']) ?></span><?php endif; ?>
                                </div>
                                <?php if (!empty($it['secondary'])): ?>
                                    <span class="lab-mob-alt numeric"><?= h(implode(' · ', $it['secondary'])) ?></span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <?php
}

function result_table(array $tests): void
{
    if (!$tests) {
        echo '<p class="empty">No results entered yet.</p>';
        return;
    }
    ?>
    <div class="table-scroll lab-desk-table" tabindex="0" role="region" aria-label="Laboratory measurements"><table class="measurements-table"><thead><tr><th>Panel</th><th>Test</th><th>Result</th><th>Unit</th><th>Reference</th><th>Remarks</th></tr></thead><tbody>
    <?php foreach ($tests as $test): ?>
        <tr><td><?= h(lab_panel($test)) ?></td><td><?= h($test['test_name']) ?></td><td class="numeric"><?= h($test['result_value']) ?></td><td><?= h($test['unit']) ?></td>
            <td><?= h($test['reference_range'] ?? '') ?></td><td><?= h($test['remark'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php lab_mobile_cards($tests); ?>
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
                <?php if ($clinic): ?><strong><?= h((string)($report['full_name'] ?? $label)) ?></strong><small><?= h($label) ?></small>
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
