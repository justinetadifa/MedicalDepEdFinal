<?php
/**
 * ICT Security & RA 10173 Audit Console (?page=audit).
 *
 * Strictly restricted to ICT Admin workspace. Displays metadata-only security events:
 * active password brute-force lockouts (with Unlock action), RA 10173 record access
 * audit trail, and outbound email delivery diagnostics. Zero clinical notes, lab values,
 * diagnoses, or scan contents are ever loaded or displayed here.
 */
$auditKpis = $auditKpis ?? ['active_lockouts' => 0, 'accesses_24h' => 0, 'accesses_7d' => 0, 'exports_7d' => 0, 'mail_sent_7d' => 0, 'mail_failed_7d' => 0, 'mail_demo_7d' => 0];
$activeLockouts = $activeLockouts ?? [];
$auditEntries = $auditEntries ?? [];
$mailEntries = $mailEntries ?? [];
$auditFilters = $auditFilters ?? ['role' => '', 'category' => '', 'from' => '', 'to' => '', 'q' => '', 'mail' => 'all'];

$exportParams = array_filter([
    'role' => $auditFilters['role'],
    'category' => $auditFilters['category'],
    'from' => $auditFilters['from'],
    'to' => $auditFilters['to'],
    'q' => $auditFilters['q'],
]);
$mailPurposeLabel = static function (string $purpose): string {
    return match ($purpose) {
        'otp_signin' => '6-digit sign-in code',
        'report_approved' => 'Approved report alert',
        'clinic_reply' => 'Clinic reply alert',
        default => ucfirst(str_replace('_', ' ', $purpose ?: 'Portal email')),
    };
};
$mailStatusMeta = static function (string $status): array {
    return match ($status) {
        'sent' => ['Sent', 'reviewed'],
        'failed' => ['Failed', 'is-danger'],
        default => ['Demo mode', 'neutral'],
    };
};
?>
<div class="page-heading">
    <div>
        <span class="diag-kicker"><?php ui_icon('shield', 'diag-kicker-icon'); ?><span>Data Privacy Act (RA 10173) · ICT Governance</span></span>
        <h1>Security &amp; audit console</h1>
        <p>Monitor login lockouts, outbound email delivery, and metadata-only record access logs. ICT has zero access to clinical contents.</p>
    </div>
    <div class="actions exp-btn-group">
        <a class="button secondary" href="<?= h(url('export_audit', $exportParams + ['format' => 'xlsx'])) ?>"><?php ui_icon('download'); ?><span>Export Excel (.xlsx)</span></a>
        <a class="button secondary" href="<?= h(url('export_audit', $exportParams + ['format' => 'csv'])) ?>"><?php ui_icon('download'); ?><span>CSV</span></a>
    </div>
</div>

<!-- 4-Card Security & Compliance KPI Strip -->
<div class="consult-kpi-strip ict-kpi-strip" role="region" aria-label="Security and audit summary">
    <div class="consult-kpi is-obsidian">
        <span class="consult-kpi-kicker">Active Lockouts</span>
        <strong class="numeric"><?= (int)$auditKpis['active_lockouts'] ?></strong>
        <small><?= (int)$auditKpis['active_lockouts'] === 0 ? 'No accounts currently throttled' : 'Accounts locked from password tries' ?></small>
    </div>
    <div class="consult-kpi is-gold-card">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>24h Record Accesses</span>
        <strong class="numeric"><?= (int)$auditKpis['accesses_24h'] ?></strong>
        <small class="numeric"><?= (int)$auditKpis['accesses_7d'] ?> logged in past 7 days</small>
    </div>
    <div class="consult-kpi">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>CSV Exports (7d)</span>
        <strong class="numeric"><?= (int)$auditKpis['exports_7d'] ?></strong>
        <small>Clinic &amp; compliance downloads</small>
    </div>
    <div class="consult-kpi">
        <span class="consult-kpi-kicker"><i class="consult-kpi-dot <?= (int)$auditKpis['mail_failed_7d'] > 0 ? 'is-urgent' : 'is-wait' ?>"></i>Email Delivery (7d)</span>
        <strong class="numeric"><?= (int)$auditKpis['mail_sent_7d'] ?> sent</strong>
        <small class="numeric"><?= (int)$auditKpis['mail_failed_7d'] ?> failed · <?= (int)$auditKpis['mail_demo_7d'] ?> demo</small>
    </div>
</div>

<!-- Active Brute-Force Lockouts Panel -->
<section class="card panel audit-section" aria-label="Active password lockouts">
    <div class="audit-sec-head">
        <div>
            <h2>Active password lockouts</h2>
            <p>Accounts automatically lock for 15 minutes after 5 failed attempts from one IP or 12 failures across rotating IPs.</p>
        </div>
        <span class="status <?= $activeLockouts ? 'needs_review' : 'reviewed' ?>">
            <?= $activeLockouts ? count($activeLockouts) . ' locked' : 'All clear' ?>
        </span>
    </div>

    <?php if (!$activeLockouts): ?>
        <div class="audit-empty-strip">
            <span class="audit-empty-ic" aria-hidden="true"><?php ui_icon('check'); ?></span>
            <div>
                <strong>No active password lockouts</strong>
                <small>All DepEd Regional Office I accounts are currently clear to sign in.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Locked accounts">
            <table>
                <thead>
                    <tr>
                        <th>Account email</th>
                        <th>Role</th>
                        <th>Failures</th>
                        <th>Cooldown left</th>
                        <th>Last attempt</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeLockouts as $lock): ?>
                        <tr>
                            <td>
                                <strong><?= h($lock['email']) ?></strong>
                                <?php if ($lock['display_name'] !== ''): ?>
                                    <small><?= h($lock['display_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= h($lock['role'] !== '' ? (ROLE_LABELS[$lock['role']] ?? $lock['role']) : 'Unregistered') ?></td>
                            <td class="numeric">
                                <strong><?= (int)$lock['total_fails'] ?> failed</strong>
                                <small><?= (int)$lock['ip_count'] ?> IP<?= (int)$lock['ip_count'] === 1 ? '' : 's' ?></small>
                            </td>
                            <td class="numeric"><span class="status needs_review">~<?= (int)$lock['remaining_minutes'] ?> min</span></td>
                            <td class="numeric"><small><?= h($lock['last_attempt_at']) ?></small></td>
                            <td>
                                <form method="post" class="inline-access-form" data-once-form>
                                    <?= form_action('ict_unlock_login', ['unlock_email' => $lock['email']]) ?>
                                    <button type="submit" class="button secondary">Unlock</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- RA 10173 Access Audit Trail Panel -->
<section class="card panel audit-section" aria-label="RA 10173 record access trail">
    <div class="audit-sec-head">
        <div>
            <h2>RA 10173 record access trail</h2>
            <p>Metadata-only ledger of record views, original scan streams, printouts, and CSV exports across the portal.</p>
        </div>
        <span class="status neutral numeric"><?= count($auditEntries) ?> shown</span>
    </div>

    <form method="get" class="audit-filter-bar">
        <input type="hidden" name="page" value="audit">
        <input type="hidden" name="mail" value="<?= h($auditFilters['mail']) ?>">
        <label class="audit-f-search">
            <span>Search</span>
            <input type="search" name="q" maxlength="100" value="<?= h($auditFilters['q']) ?>" placeholder="Actor name, email, employee ID, or action">
        </label>
        <label>
            <span>Role</span>
            <select name="role">
                <option value="">All roles</option>
                <?php foreach (['doctor' => 'Clinic Doctor', 'nurse' => 'Clinic Nurse', 'personnel' => 'DepEd Employee', 'ict' => 'ICT Admin'] as $rk => $rl): ?>
                    <option value="<?= h($rk) ?>" <?= $auditFilters['role'] === $rk ? 'selected' : '' ?>><?= h($rl) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Activity</span>
            <select name="category">
                <option value="">All activity</option>
                <option value="view" <?= $auditFilters['category'] === 'view' ? 'selected' : '' ?>>Record views &amp; reviews</option>
                <option value="file" <?= $auditFilters['category'] === 'file' ? 'selected' : '' ?>>Scan views &amp; downloads</option>
                <option value="print" <?= $auditFilters['category'] === 'print' ? 'selected' : '' ?>>Printable views</option>
                <option value="export" <?= $auditFilters['category'] === 'export' ? 'selected' : '' ?>>CSV exports</option>
            </select>
        </label>
        <label>
            <span>From</span>
            <input type="date" name="from" value="<?= h($auditFilters['from']) ?>">
        </label>
        <label>
            <span>To</span>
            <input type="date" name="to" value="<?= h($auditFilters['to']) ?>">
        </label>
        <div class="audit-f-btns">
            <button type="submit" class="button primary">Filter</button>
            <?php if ($auditFilters['q'] !== '' || $auditFilters['role'] !== '' || $auditFilters['category'] !== '' || $auditFilters['from'] !== '' || $auditFilters['to'] !== ''): ?>
                <a class="button secondary" href="<?= h(url('audit')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Record access audit table">
        <table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Resource</th>
                    <th>Subject ID</th>
                    <th>IP hash</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($auditEntries as $ev): ?>
                    <tr>
                        <td class="numeric"><small><?= h($ev['created_at']) ?></small></td>
                        <td>
                            <strong><?= h($ev['actor_name']) ?></strong>
                            <small><?= h((ROLE_LABELS[$ev['actor_role']] ?? $ev['actor_role']) . ' · ' . $ev['actor_email']) ?></small>
                        </td>
                        <td>
                            <span class="audit-act-pill is-<?= h($ev['action_tone']) ?>"><?= h($ev['action_label']) ?></span>
                        </td>
                        <td class="numeric">
                            <small><?= h($ev['resource_kind']) ?><?= (int)$ev['resource_id'] > 0 ? ' #' . (int)$ev['resource_id'] : '' ?></small>
                        </td>
                        <td class="numeric">
                            <?php if (!empty($ev['subject_employee_no'])): ?>
                                <strong><?= h($ev['subject_employee_no']) ?></strong>
                                <?php if (!empty($ev['subject_office'])): ?>
                                    <small><?= h($ev['subject_office']) ?></small>
                                <?php endif; ?>
                            <?php else: ?>
                                <small>—</small>
                            <?php endif; ?>
                        </td>
                        <td class="numeric"><code><?= h($ev['ip_fingerprint']) ?></code></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$auditEntries): ?>
                    <tr><td class="empty" colspan="6">No audit entries match the current filters.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Outbound Email Delivery Ledger Panel -->
<section class="card panel audit-section" aria-label="Outbound email delivery log">
    <div class="audit-sec-head">
        <div>
            <h2>Outbound email delivery log</h2>
            <p>Metadata-only SMTP &amp; OTP delivery log. Verification codes and message bodies are never stored.</p>
        </div>
        <nav class="consult-filter-pills" aria-label="Filter email log by status">
            <?php foreach (['all' => 'All', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped_demo' => 'Demo'] as $mk => $ml): ?>
                <a class="consult-fpill<?= $auditFilters['mail'] === $mk ? ' is-active' : '' ?>"
                   href="<?= h(url('audit', array_filter([
                       'role' => $auditFilters['role'],
                       'category' => $auditFilters['category'],
                       'from' => $auditFilters['from'],
                       'to' => $auditFilters['to'],
                       'q' => $auditFilters['q'],
                       'mail' => $mk === 'all' ? '' : $mk,
                   ]))) ?>"><span><?= h($ml) ?></span></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Outbound email delivery table">
        <table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Purpose</th>
                    <th>Recipient domain</th>
                    <th>Transport</th>
                    <th>Status</th>
                    <th>Diagnostic note</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mailEntries as $ml):
                    [$stLabel, $stCls] = $mailStatusMeta((string)$ml['status']);
                ?>
                    <tr>
                        <td class="numeric"><small><?= h($ml['created_at']) ?></small></td>
                        <td><strong><?= h($mailPurposeLabel((string)$ml['purpose'])) ?></strong></td>
                        <td class="numeric"><code><?= h($ml['recipient_domain'] ?: '—') ?></code></td>
                        <td><small><?= h($ml['transport']) ?></small></td>
                        <td><span class="status <?= h($stCls) ?>"><?= h($stLabel) ?></span></td>
                        <td><small><?= h($ml['error_summary'] ?: '—') ?></small></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$mailEntries): ?>
                    <tr><td class="empty" colspan="6">No outbound email deliveries recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
