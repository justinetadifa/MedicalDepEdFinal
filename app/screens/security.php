<?php
/**
 * Account & Password Security Screen (?page=security).
 * Available to all authenticated workspaces (DepEd Employee, Clinic Nurse/Doctor, ICT Admin).
 */
$hasPassword = !empty($user['password_hash']);
$mustChangePw = !empty($user['must_change_password']);
$promptPassword = query('prompt') === 'password';
$linkedEmp = !empty($user['employee_id']) ? employee_by_id($db, (int)$user['employee_id']) : null;
$empClassInfo = $linkedEmp ? parse_employment_status((string)($linkedEmp['employment_status'] ?? '')) : null;
$currentAvatarUrl = account_avatar_url($user);
$backLabel = $workspaceMode === 'employee'
    ? 'My health'
    : ($user['role'] === 'ict' ? 'User directory' : 'Clinic overview');
$roleLabel = ROLE_LABELS[$user['role']] ?? $user['role'];
$workspaceAccessLabel = can_switch_workspace($user)
    ? 'Staff & My Health'
    : ($user['role'] === 'personnel' ? 'Employee health' : 'Staff workspace');
?>
<div class="sec-top-nav">
    <a class="text-link back-pill-link" href="<?= h(url(home_page($user))) ?>">← Back to <?= h($backLabel) ?></a>
    <?php if ($linkedEmp && $workspaceMode === 'employee'): ?>
        <a class="sec-history-chip" href="<?= h(url('history')) ?>">
            <?php ui_icon('history', 'sec-chip-ic'); ?>
            <span>Past medical history</span>
            <?php ui_icon('chevron-right', 'sec-chip-chev'); ?>
        </a>
    <?php endif; ?>
</div>

<div class="page-heading sec-heading">
    <div>
        <h1>Account &amp; security</h1>
        <p>Manage your DepEd profile photo, sign-in password, and workspace access.</p>
    </div>
</div>

<div class="sec-grid">
    <!-- Left Column: Apple-ID-Style DepEd Royal Blue & Gold Profile Card + Grouped Account Info -->
    <aside class="card sec-profile-card" data-avatar-scope>
        <div class="sec-hero-banner">
            <div class="sec-avatar-wrap">
                <span class="sec-avatar<?= $currentAvatarUrl ? ' has-photo' : '' ?>" data-avatar-preview-box>
                    <?php if ($currentAvatarUrl): ?>
                        <img class="avatar-img" src="<?= h($currentAvatarUrl) ?>" alt="<?= h($user['display_name']) ?> profile photo" data-avatar-preview-img>
                    <?php else: ?>
                        <img class="avatar-img" src="" alt="" data-avatar-preview-img hidden>
                        <span data-avatar-fallback><?= h(strtoupper($initial[0] ?? '?')) ?></span>
                    <?php endif; ?>
                </span>
                <label class="sec-avatar-cam-fab" for="sec-avatar-file-input" title="<?= $currentAvatarUrl ? 'Change profile photo' : 'Upload profile photo' ?>" aria-label="<?= $currentAvatarUrl ? 'Change profile photo' : 'Upload profile photo' ?>">
                    <?php ui_icon('camera', 'sec-cam-fab-ic'); ?>
                </label>
            </div>

            <div class="sec-hero-copy">
                <h2><?= h($user['display_name']) ?></h2>
                <p><?= h($user['email']) ?></p>
                <div class="sec-hero-pills">
                    <span class="sec-role-tag"><?= h($roleLabel) ?></span>
                    <?php if ($empClassInfo && $empClassInfo['key'] !== 'other'): ?>
                        <span class="sec-emp-badge is-<?= h($empClassInfo['key']) ?>"><?= h($empClassInfo['badge']) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Subtle Frosted Photo Trigger Actions (revealed Save bar appears only once a file is chosen) -->
            <form method="post" enctype="multipart/form-data" class="sec-avatar-form" data-once-form data-avatar-form>
                <?= form_action('upload_avatar') ?>
                <input id="sec-avatar-file-input" class="sr-only" type="file" name="avatar_file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required data-avatar-input>

                <div class="sec-photo-actions" data-avatar-idle-bar>
                    <label class="sec-photo-btn" for="sec-avatar-file-input">
                        <?php ui_icon('camera', 'sec-photo-ic'); ?>
                        <span><?= $currentAvatarUrl ? 'Change photo' : 'Add photo' ?></span>
                    </label>
                    <?php if ($currentAvatarUrl): ?>
                        <button type="submit" form="sec-remove-avatar-form" class="sec-photo-remove-pill">Remove</button>
                    <?php endif; ?>
                </div>

                <div class="sec-avatar-confirm" data-avatar-confirm-bar hidden>
                    <span class="sec-avatar-picked" data-avatar-filename>Selected photo</span>
                    <div class="sec-avatar-confirm-btns">
                        <button type="submit" class="sec-avatar-save-btn">Save photo</button>
                        <button type="button" class="sec-avatar-cancel-btn" data-avatar-cancel>Cancel</button>
                    </div>
                </div>
                <small class="sec-photo-hint">JPG, PNG, or WebP · up to 10 MB</small>
            </form>
            <?php if ($currentAvatarUrl): ?>
                <form id="sec-remove-avatar-form" method="post" class="sec-avatar-remove-form" data-once-form>
                    <?= form_action('remove_avatar') ?>
                </form>
            <?php endif; ?>
        </div>

        <!-- iOS Grouped Inset Account Details -->
        <div class="sec-info-rows" role="list" aria-label="Account details">
            <div class="sec-info-row" role="listitem">
                <span class="sec-row-ic is-blue" aria-hidden="true"><?php ui_icon('account'); ?></span>
                <div class="sec-row-body">
                    <span class="sec-row-kicker">Employee record</span>
                    <?php if ($linkedEmp): ?>
                        <strong class="numeric"><?= h($linkedEmp['employee_no']) ?></strong>
                        <small><?= h($linkedEmp['office']) ?></small>
                    <?php else: ?>
                        <strong class="sec-muted">Not linked</strong>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sec-info-row" role="listitem">
                <span class="sec-row-ic <?= $mustChangePw ? 'is-amber' : ($hasPassword ? 'is-emerald' : 'is-slate') ?>" aria-hidden="true"><?php ui_icon('lock'); ?></span>
                <div class="sec-row-body">
                    <span class="sec-row-kicker">Sign-in password</span>
                    <strong><?= $mustChangePw ? 'Temporary ICT password' : ($hasPassword ? 'Personal password set' : '6-digit email code only') ?></strong>
                    <small><?= $mustChangePw ? 'Replace with your own password' : 'Email verification code also active' ?></small>
                </div>
                <span class="sec-status-pill <?= $mustChangePw ? 'is-amber' : ($hasPassword ? 'is-emerald' : 'is-slate') ?>">
                    <?= $mustChangePw ? 'Action needed' : ($hasPassword ? 'Protected' : 'OTP only') ?>
                </span>
            </div>

            <div class="sec-info-row sec-session-row" role="listitem">
                <span class="sec-row-ic is-navy" aria-hidden="true"><?php ui_icon('overview'); ?></span>
                <div class="sec-row-body">
                    <span class="sec-row-kicker">Workspace access</span>
                    <strong><?= h($workspaceAccessLabel) ?></strong>
                    <small>Active now: <?= h($workspaceMode === 'employee' ? 'My Health (Employee)' : ($user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace')) ?></small>
                </div>
                <?php if (can_switch_workspace($user)): ?>
                    <form method="post" class="sec-revoke-form">
                        <?= form_action('switch_workspace', ['mode' => $workspaceMode === 'staff' ? 'employee' : 'staff']) ?>
                        <button type="submit" class="sec-ws-btn">
                            <?= h($workspaceMode === 'staff' ? 'Switch to My Health' : ($user['role'] === 'ict' ? 'ICT Workspace' : 'Clinic Workspace')) ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="sec-info-row sec-session-row" role="listitem">
                <span class="sec-row-ic is-slate" aria-hidden="true"><?php ui_icon('refresh'); ?></span>
                <div class="sec-row-body">
                    <span class="sec-row-kicker">Device sessions</span>
                    <strong>Auto-lock after <?= (int)($config['session_idle_minutes'] ?? 30) ?> min idle</strong>
                    <small>Sign out other browsers or shared clinic PCs</small>
                </div>
                <form method="post" class="sec-revoke-form" data-once-form>
                    <?= form_action('revoke_other_sessions') ?>
                    <button type="submit" class="sec-revoke-btn">Sign out others</button>
                </form>
            </div>

            <div class="sec-info-row" role="listitem">
                <span class="sec-row-ic <?= !empty($user['privacy_consent_at']) ? 'is-emerald' : 'is-amber' ?>" aria-hidden="true"><?php ui_icon('shield'); ?></span>
                <div class="sec-row-body">
                    <span class="sec-row-kicker">Data privacy consent</span>
                    <strong><?= !empty($user['privacy_consent_at']) ? 'RA 10173 consent recorded' : 'Pending confirmation' ?></strong>
                    <small class="numeric"><?= !empty($user['privacy_consent_at']) ? 'Agreed ' . h(date_label((string)$user['privacy_consent_at'])) . ' · ' . h((string)($user['privacy_consent_version'] ?: PRIVACY_NOTICE_VERSION)) : 'Confirmed on next sign-in' ?></small>
                </div>
                <span class="sec-status-pill <?= !empty($user['privacy_consent_at']) ? 'is-emerald' : 'is-amber' ?>">
                    <?= !empty($user['privacy_consent_at']) ? 'Verified' : 'Pending' ?>
                </span>
            </div>
        </div>
    </aside>

    <!-- Right Column: Tactile Password Security Card with Live Strength & Requirements Meter -->
    <section class="card panel sec-pw-card<?= $promptPassword ? ' is-spotlight' : '' ?>" id="update-password" tabindex="-1">
        <div class="sec-pw-head">
            <span class="sec-gold-rule" aria-hidden="true"></span>
            <div class="sec-pw-title-row">
                <div>
                    <h2><?= $hasPassword ? 'Update password' : 'Set a sign-in password' ?></h2>
                    <p class="sec-pw-sub">
                        <?= $mustChangePw
                            ? 'Enter the temporary password issued by ICT, then choose your own personal password.'
                            : ($hasPassword
                                ? 'Choose a new personal password below. You can still sign in with a 6-digit email code anytime.'
                                : 'Set a personal password so you can sign in directly with your DepEd email or a 6-digit code.') ?>
                    </p>
                </div>
            </div>

            <?php if ($mustChangePw): ?>
                <div class="sec-pw-alert" role="status">
                    <span class="sec-pw-alert-ic" aria-hidden="true"><?php ui_icon('lock'); ?></span>
                    <div class="sec-pw-alert-copy">
                        <strong>Temporary ICT password active</strong>
                        <span>Update it below to keep your health records accessible only to you.</span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <form method="post" class="stack sec-pw-form" data-once-form data-sec-pw-form>
            <?= form_action('change_password') ?>

            <?php if ($hasPassword): ?>
                <label class="sec-pw-field">
                    <span class="sec-field-label">Current <?= $mustChangePw ? 'temporary ' : '' ?>password</span>
                    <span class="sec-pw-wrap">
                        <input id="sec-current-pw" type="password" name="current_password" autocomplete="current-password" placeholder="Enter current <?= $mustChangePw ? 'temporary ' : '' ?>password" maxlength="128" required<?= $promptPassword ? ' autofocus' : '' ?>>
                        <button type="button" class="sec-pw-eye" data-pw-toggle="sec-current-pw" aria-label="Show current password" aria-pressed="false">
                            <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                            <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                        </button>
                    </span>
                </label>
            <?php endif; ?>

            <div class="sec-pw-field">
                <div class="sec-field-head">
                    <label class="sec-field-label" for="sec-new-pw">New password</label>
                    <span class="sec-strength-label" data-sec-strength-label aria-live="polite"></span>
                </div>
                <span class="sec-pw-wrap">
                    <input id="sec-new-pw" type="password" name="new_password" autocomplete="new-password" placeholder="Create a strong password" maxlength="128" minlength="8" required<?= (!$hasPassword && $promptPassword) ? ' autofocus' : '' ?> data-sec-new-pw>
                    <button type="button" class="sec-pw-eye" data-pw-toggle="sec-new-pw" aria-label="Show new password" aria-pressed="false">
                        <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                    </button>
                </span>

                <!-- 4-Segment Live Password Strength Bar + Requirement Pills (100% CSP-safe) -->
                <div class="sec-strength-meter" data-sec-strength="0" aria-hidden="true">
                    <span></span><span></span><span></span><span></span>
                </div>
                <ul class="sec-req-pills" aria-label="Password requirements">
                    <li class="sec-req-pill" data-sec-rule="len">
                        <?php ui_icon('check', 'sec-req-ic'); ?>
                        <span>8+ characters</span>
                    </li>
                    <li class="sec-req-pill" data-sec-rule="upper">
                        <?php ui_icon('check', 'sec-req-ic'); ?>
                        <span>1 uppercase (A–Z)</span>
                    </li>
                    <li class="sec-req-pill" data-sec-rule="num">
                        <?php ui_icon('check', 'sec-req-ic'); ?>
                        <span>1 number (0–9)</span>
                    </li>
                </ul>
            </div>

            <div class="sec-pw-field">
                <div class="sec-field-head">
                    <label class="sec-field-label" for="sec-confirm-pw">Confirm new password</label>
                    <span class="sec-match-hint" data-sec-match-hint aria-live="polite" hidden></span>
                </div>
                <span class="sec-pw-wrap">
                    <input id="sec-confirm-pw" type="password" name="confirm_password" autocomplete="new-password" placeholder="Re-enter new password" maxlength="128" minlength="8" required data-sec-confirm-pw>
                    <button type="button" class="sec-pw-eye" data-pw-toggle="sec-confirm-pw" aria-label="Show confirm password" aria-pressed="false">
                        <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                    </button>
                </span>
            </div>

            <div class="actions sec-pw-actions">
                <button type="submit" class="button primary sec-pw-submit">
                    <span><?= $hasPassword ? 'Update password' : 'Save password' ?></span>
                    <?php ui_icon('arrow-right', 'sec-submit-ic'); ?>
                </button>
            </div>

            <p class="sec-pw-foot">
                <?php ui_icon('mail', 'sec-foot-ic'); ?>
                <span>6-digit email sign-in codes remain available anytime if you forget your password.</span>
            </p>
        </form>
    </section>
</div>

<?php if ($workspaceMode === 'employee' && $linkedEmp):
    $myAccessLog = $myAccessLog ?? [];
?>
<section class="card panel sec-access-card" aria-label="Record access log">
    <div class="sec-access-head">
        <div class="sec-access-title">
            <span class="sec-access-ic" aria-hidden="true"><?php ui_icon('shield'); ?></span>
            <div>
                <div class="sec-access-kicker-row">
                    <h2>Record access log</h2>
                    <span class="sec-privacy-badge">RA 10173</span>
                </div>
                <p>Recent views, reviews, and downloads of your health records by DepEd RO I clinic personnel.</p>
            </div>
        </div>
        <span class="sec-access-count numeric"><?= count($myAccessLog) ?> recent</span>
    </div>

    <?php if (!$myAccessLog): ?>
        <div class="sec-access-empty">
            <?php ui_icon('check', 'sec-access-empty-ic'); ?>
            <div>
                <strong>No clinic staff accesses logged yet</strong>
                <small>Whenever a DepEd RO I clinic nurse or physician opens your chart, reviews a report, or views a scan, it will appear here automatically.</small>
            </div>
        </div>
    <?php else: ?>
        <ul class="sec-access-list">
            <?php foreach ($myAccessLog as $aRow): ?>
                <li class="sec-access-item">
                    <div class="sec-access-main">
                        <strong><?= h($aRow['actor_name']) ?></strong>
                        <span class="sec-access-role"><?= h($aRow['actor_role_label']) ?></span>
                        <span class="sec-access-act"><?= h($aRow['action_label']) ?></span>
                    </div>
                    <time class="sec-access-time numeric" datetime="<?= h($aRow['created_at']) ?>"><?= h($aRow['created_at']) ?></time>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
