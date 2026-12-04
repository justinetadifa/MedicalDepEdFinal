<?php
/**
 * Account & Password Security Screen (?page=security).
 * Available to all authenticated workspaces (DepEd Employee, Clinic Nurse/Doctor, ICT Admin).
 */
$hasPassword = !empty($user['password_hash']);
$mustChangePw = !empty($user['must_change_password']);
$promptPassword = $mustChangePw || query('prompt') === 'password';
$linkedEmp = !empty($user['employee_id']) ? employee_by_id($db, (int)$user['employee_id']) : null;
$empClassInfo = $linkedEmp ? parse_employment_status((string)($linkedEmp['employment_status'] ?? '')) : null;
$currentAvatarUrl = account_avatar_url($user);
?>
<a class="text-link" href="<?= h(url(home_page($user))) ?>">← Back to <?= $workspaceMode === 'employee' ? 'My health' : ($user['role'] === 'ict' ? 'User directory' : 'Clinic overview') ?></a>

<div class="page-heading">
    <div>
        <h1>Account &amp; security</h1>
        <p>Manage your profile picture, sign-in password, and assigned DepEd Regional Office I workspace access.</p>
    </div>
    <?php if ($linkedEmp && $workspaceMode === 'employee'): ?>
        <?php button('history', 'Past medical history'); ?>
    <?php endif; ?>
</div>

<div class="sec-grid">
    <!-- Left Summary Monolith (matte obsidian accent header + profile photo uploader + account metadata) -->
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
            <div>
                <h2><?= h($user['display_name']) ?></h2>
                <p><?= h($user['email']) ?></p>
            </div>
        </div>

        <!-- Profile Picture Upload & Management -->
        <div class="sec-avatar-panel" data-avatar-scope>
            <div class="sec-avatar-panel-head">
                <div>
                    <strong>Profile picture</strong>
                    <small>Shown in your workspace header<?= $linkedEmp ? ', My health, and Past medical history' : ' and clinic consultations' ?>.</small>
                </div>
            </div>
            <form method="post" enctype="multipart/form-data" class="sec-avatar-form" data-once-form>
                <?= form_action('upload_avatar') ?>
                <label class="sec-avatar-picker">
                    <?php ui_icon('camera'); ?>
                    <span data-avatar-filename><?= $currentAvatarUrl ? 'Choose a new photo…' : 'Choose a profile photo…' ?></span>
                    <input type="file" name="avatar_file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required data-avatar-input>
                </label>
                <div class="sec-avatar-actions">
                    <button type="submit" class="sec-avatar-save-btn">Save photo</button>
                    <small>JPG, PNG, or WebP · max 2 MB</small>
                </div>
            </form>
            <?php if ($currentAvatarUrl): ?>
                <form method="post" class="sec-avatar-remove-form" data-once-form>
                    <?= form_action('remove_avatar') ?>
                    <button type="submit" class="quiet sec-avatar-remove-btn">Remove current photo</button>
                </form>
            <?php endif; ?>
        </div>

        <dl class="sec-meta-list">
            <div>
                <dt>Assigned access</dt>
                <dd><span class="sec-pill is-gold"><?= h(ROLE_LABELS[$user['role']] ?? $user['role']) ?></span></dd>
            </div>
            <div>
                <dt>Linked employee record</dt>
                <dd>
                    <?php if ($linkedEmp): ?>
                        <strong><?= h($linkedEmp['employee_no']) ?></strong>
                        <small><?= h($linkedEmp['office']) ?></small>
                        <?php if ($empClassInfo && $empClassInfo['key'] !== 'other'): ?>
                            <span class="emp-class-pill is-<?= h($empClassInfo['key']) ?>"><?= h($empClassInfo['badge']) ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="sec-muted">Not linked (ask ICT to link for My Health access)</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Password sign-in</dt>
                <dd>
                    <?php if ($mustChangePw): ?>
                        <span class="status needs_review">General password · change recommended</span>
                    <?php else: ?>
                        <?php checkpoint($hasPassword, 'Personal password active', '6-digit code only'); ?>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Workspace switcher</dt>
                <dd><?= can_switch_workspace($user) ? 'Available (Clinic / ICT ↔ My Health)' : ($user['role'] === 'personnel' ? 'Standard employee workspace' : 'Requires linked employee record') ?></dd>
            </div>
        </dl>
    </aside>

    <!-- Right Set / Change Password Card (direct target for "Change Password Now" disclaimer button) -->
    <section class="card panel sec-pw-card<?= $promptPassword ? ' is-spotlight' : '' ?>" id="update-password" tabindex="-1">
        <?php if ($mustChangePw): ?>
            <div class="sec-pw-alert" role="status">
                <span class="sec-pw-alert-icon" aria-hidden="true"><?php ui_icon('lock'); ?></span>
                <div>
                    <strong>Update your general ICT password</strong>
                    <p>Your account was provisioned with a general DepEd password. Enter it as your current password below and replace it with a private personal password. Once saved, this reminder will disappear.</p>
                </div>
            </div>
        <?php endif; ?>
        <h2><?= $hasPassword ? 'Update password' : 'Set a sign-in password' ?></h2>
        <p>
            <?= $hasPassword
                ? 'Confirm your current password, then choose a strong personal password. You can also sign in using a 6-digit email code anytime.'
                : 'Your account currently signs in with a 6-digit one-time code. Set a personal password below so you can also sign in directly with your DepEd email.' ?>
        </p>

        <form method="post" class="stack sec-pw-form" data-once-form>
            <?= form_action('change_password') ?>

            <?php if ($hasPassword): ?>
                <label class="sec-pw-field">
                    <span>Current <?= $mustChangePw ? 'general ' : '' ?>password</span>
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
                <span>New personal password</span>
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

            <ul class="sec-rules">
                <li>At least 8 characters long</li>
                <li>At least 1 uppercase letter (A–Z)</li>
                <li>At least 1 number (0–9)</li>
            </ul>

            <div class="actions">
                <button type="submit" class="button primary"><?= $hasPassword ? 'Update password' : 'Save password' ?></button>
            </div>
        </form>
    </section>
</div>
