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
?>
<a class="text-link" href="<?= h(url(home_page($user))) ?>">← Back to <?= $workspaceMode === 'employee' ? 'My health' : ($user['role'] === 'ict' ? 'User directory' : 'Clinic overview') ?></a>

<div class="page-heading sec-heading">
    <div>
        <h1>Account &amp; security</h1>
        <p>Profile photo, password, and DepEd RO I workspace access.</p>
    </div>
    <?php if ($linkedEmp && $workspaceMode === 'employee'): ?>
        <div class="actions">
            <a class="button secondary" href="<?= h(url('history')) ?>">Past medical history</a>
        </div>
    <?php endif; ?>
</div>

<div class="sec-grid">
    <!-- Left Column: Unified Account Profile, Photo Controls & Details -->
    <aside class="card sec-profile-card">
        <div class="sec-hero">
            <span class="sec-avatar<?= $currentAvatarUrl ? ' has-photo' : '' ?>" data-avatar-preview-box>
                <?php if ($currentAvatarUrl): ?>
                    <img class="avatar-img" src="<?= h($currentAvatarUrl) ?>" alt="<?= h($user['display_name']) ?> profile photo" data-avatar-preview-img>
                <?php else: ?>
                    <img class="avatar-img" src="" alt="" data-avatar-preview-img hidden>
                    <span data-avatar-fallback><?= h(strtoupper($initial[0] ?? '?')) ?></span>
                <?php endif; ?>
            </span>
            <div class="sec-hero-copy">
                <h2><?= h($user['display_name']) ?></h2>
                <p><?= h($user['email']) ?></p>
                <span class="sec-role-tag"><?= h(ROLE_LABELS[$user['role']] ?? $user['role']) ?></span>
            </div>
        </div>

        <!-- Compact Profile Photo Control -->
        <div class="sec-avatar-panel" data-avatar-scope>
            <form method="post" enctype="multipart/form-data" class="sec-avatar-form" data-once-form>
                <?= form_action('upload_avatar') ?>
                <div class="sec-avatar-row">
                    <label class="sec-avatar-picker">
                        <?php ui_icon('camera'); ?>
                        <span data-avatar-filename><?= $currentAvatarUrl ? 'Change photo' : 'Upload photo' ?></span>
                        <input type="file" name="avatar_file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required data-avatar-input>
                    </label>
                    <button type="submit" class="sec-avatar-save-btn">Save</button>
                </div>
                <div class="sec-avatar-foot">
                    <small>JPG, PNG, or WebP · max 2 MB</small>
                    <?php if ($currentAvatarUrl): ?>
                        <button type="submit" form="sec-remove-avatar-form" class="sec-avatar-remove-btn">Remove photo</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($currentAvatarUrl): ?>
                <form id="sec-remove-avatar-form" method="post" class="sec-avatar-remove-form" data-once-form>
                    <?= form_action('remove_avatar') ?>
                </form>
            <?php endif; ?>
        </div>

        <dl class="sec-meta-list">
            <div>
                <dt>Employee record</dt>
                <dd>
                    <?php if ($linkedEmp): ?>
                        <strong><?= h($linkedEmp['employee_no']) ?></strong>
                        <small><?= h($linkedEmp['office']) ?></small>
                        <?php if ($empClassInfo && $empClassInfo['key'] !== 'other'): ?>
                            <span class="emp-class-pill is-<?= h($empClassInfo['key']) ?>"><?= h($empClassInfo['badge']) ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="sec-muted">Not linked</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Sign-in password</dt>
                <dd>
                    <?php if ($mustChangePw): ?>
                        <span class="sec-temp-note"><span class="default-pw-mark" aria-hidden="true">*</span> Temporary password</span>
                    <?php elseif ($hasPassword): ?>
                        <span class="sec-ok-note">Personal password set</span>
                    <?php else: ?>
                        <span class="sec-muted">6-digit email code only</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Workspace access</dt>
                <dd><?= can_switch_workspace($user) ? 'Dual access (Staff &amp; My Health)' : ($user['role'] === 'personnel' ? 'Employee health' : 'Staff workspace') ?></dd>
            </div>
        </dl>
    </aside>

    <!-- Right Column: Clean Password Update Card -->
    <section class="card panel sec-pw-card<?= $promptPassword ? ' is-spotlight' : '' ?>" id="update-password" tabindex="-1">
        <div class="sec-pw-head">
            <h2><?= $hasPassword ? 'Update password' : 'Set a sign-in password' ?></h2>
            <?php if ($mustChangePw): ?>
                <p class="sec-pw-alert" role="status">
                    <span class="default-pw-mark" aria-hidden="true">*</span>
                    <span>Using a temporary ICT password — enter it below to replace it with your own.</span>
                </p>
            <?php else: ?>
                <p class="sec-pw-sub">
                    <?= $hasPassword
                        ? 'Enter your current password, then choose a new one. You can still sign in with a 6-digit email code anytime.'
                        : 'Set a personal password so you can sign in directly with your DepEd email or a 6-digit code.' ?>
                </p>
            <?php endif; ?>
        </div>

        <form method="post" class="stack sec-pw-form" data-once-form>
            <?= form_action('change_password') ?>

            <?php if ($hasPassword): ?>
                <label class="sec-pw-field">
                    <span>Current <?= $mustChangePw ? 'temporary ' : '' ?>password</span>
                    <span class="sec-pw-wrap">
                        <input id="sec-current-pw" type="password" name="current_password" autocomplete="current-password" maxlength="128" required<?= $promptPassword ? ' autofocus' : '' ?>>
                        <button type="button" class="sec-pw-eye" data-pw-toggle="sec-current-pw" aria-label="Show current password" aria-pressed="false">
                            <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                            <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                        </button>
                    </span>
                </label>
            <?php endif; ?>

            <label class="sec-pw-field">
                <span>New password</span>
                <span class="sec-pw-wrap">
                    <input id="sec-new-pw" type="password" name="new_password" autocomplete="new-password" maxlength="128" minlength="8" required<?= (!$hasPassword && $promptPassword) ? ' autofocus' : '' ?>>
                    <button type="button" class="sec-pw-eye" data-pw-toggle="sec-new-pw" aria-label="Show new password" aria-pressed="false">
                        <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                    </button>
                </span>
            </label>

            <label class="sec-pw-field">
                <span>Confirm new password</span>
                <span class="sec-pw-wrap">
                    <input id="sec-confirm-pw" type="password" name="confirm_password" autocomplete="new-password" maxlength="128" minlength="8" required>
                    <button type="button" class="sec-pw-eye" data-pw-toggle="sec-confirm-pw" aria-label="Show confirm password" aria-pressed="false">
                        <span class="pw-eye-show"><?php ui_icon('eye'); ?></span>
                        <span class="pw-eye-hide" hidden><?php ui_icon('eye-off'); ?></span>
                    </button>
                </span>
            </label>

            <p class="sec-rules-line">Requirements: at least 8 characters, 1 uppercase letter, and 1 number.</p>

            <div class="actions sec-pw-actions">
                <button type="submit" class="button primary"><?= $hasPassword ? 'Update password' : 'Save password' ?></button>
            </div>
        </form>
    </section>
</div>
