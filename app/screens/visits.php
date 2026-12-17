<?php
/**
 * Clinic treatment, employee directory, and monthly service summary screens:
 * - 'visit_new': Official SOAP clinic visit form (optionally prefilled from a doctor-escalated consultation).
 * - 'visits':    Monthly visit log with F010 printable register link.
 * - 'visit':     Saved clinic visit details with F023 printable examination record link.
 * - 'employees': Clinic employee roster and quick-add form.
 * - 'summary':   Annual APE completion by office, monthly service counts, and CSV export.
 */
?>
<?php if ($page === 'visit_new'): ?>
    <?php
    $form = ($old['form'] ?? '') === 'visit' ? $old['data'] : ($prefillVisit ?? []);
    $linkedConsultId = (int)($form['consultation_id'] ?? ($prefillConsult['id'] ?? 0));
    ?>
    <a class="text-link" href="<?= h($linkedConsultId ? url('consult', ['id' => $linkedConsultId]) : url('visits')) ?>">← <?= $linkedConsultId ? 'Back to consultation #' . $linkedConsultId : 'Clinic visits' ?></a>
    <div class="page-heading"><div><h1>Record clinic visit</h1><p>One entry for the visit history, treatment register, and examination record.</p></div></div>
    <?php if ($linkedConsultId): ?>
        <div class="notice warn" role="status">
            <strong>Prefilled draft from Consultation #<?= $linkedConsultId ?>:</strong> No visit has been created yet.
            Verify the patient-reported check-in and dated historical readings below, then complete your clinical assessment, disposition, and signature details before clicking <strong>Save visit</strong>. Leaving this page without saving keeps the consultation open.
        </div>
    <?php endif; ?>
    <form method="post" class="stack" data-once-form>
        <?= form_action('save_visit', $linkedConsultId ? ['consultation_id' => $linkedConsultId] : []) ?>
        <section class="card panel stack">
            <h2>Visit details</h2>
            <div class="field-grid">
                <?php employee_select($employees, (int)($form['employee_id'] ?? query('employee')));
                input_field('Visit date', 'visit_date', $form['visit_date'] ?? date('Y-m-d'), 'date', 10, true); ?>
                <label>Reason for visit<input name="reason" list="visit-reasons" maxlength="120" required value="<?= h($form['reason'] ?? '') ?>"></label>
                <datalist id="visit-reasons"><?php foreach (VISIT_REASONS as $reason): ?><option value="<?= h($reason) ?>"><?php endforeach; ?></datalist>
                <?php input_field('Nature of case (optional)', 'case_category', $form['case_category'] ?? ''); ?>
            </div>
            <?php textarea_field('Chief complaint', 'chief_complaint', $form); ?>
            <fieldset><legend>Vital signs</legend><div class="field-grid four">
                <?php foreach (['Systolic BP (mmHg)' => 'systolic', 'Diastolic BP (mmHg)' => 'diastolic', 'Pulse (bpm)' => 'pulse', 'Respirations (/min)' => 'respiration',
                    'SpO₂ (%)' => 'spo2'] as $label => $key) measurement($label, $key, $form);
                measurement('Temperature (°C)', 'temperature', $form, '0.01');
                measurement('BMI (kg/m²)', 'bmi', $form, '0.01'); ?>
            </div></fieldset>
        </section>
        <section class="card panel stack">
            <h2>Clinical notes and disposition</h2>
            <div class="field-grid">
            <?php foreach (['subjective_findings', 'objective_findings', 'assessment', 'plan', 'treatment'] as $key) textarea_field(VISIT_FIELDS[$key], $key, $form, 2000); ?>
            <?php if ($clinic) textarea_field('Prescribed medicines', 'prescription', $form); ?>
            </div>
            <div class="field-grid">
                <label>Disposition<select name="disposition" required><option value="">Select an outcome</option>
                    <?php foreach (DISPOSITIONS as $name): ?><option <?= ($form['disposition'] ?? '') === $name ? 'selected' : '' ?>><?= h($name) ?></option><?php endforeach; ?>
                </select></label>
                <?php input_field('Follow-up date (visible to employee)', 'followup_date', $form['followup_date'] ?? '', 'date'); ?>
                <?php if ($clinic):
                    input_field('Physician license no. (for printed record)', 'license_no', $form['license_no'] ?? '', 'text', 40);
                    input_field('PTR no. (for printed record)', 'ptr_no', $form['ptr_no'] ?? '', 'text', 40);
                endif; ?>
            </div>
            <?php textarea_field(VISIT_FIELDS['share_guidance'], 'share_guidance', $form); ?>
            <button class="button primary" type="submit">Save visit</button>
        </section>
    </form>
<?php elseif ($page === 'visit'): ?>
    <a class="text-link" href="<?= h(url('visits', ['month' => substr($visit['visit_date'], 0, 7)])) ?>">← Clinic visits</a>
    <div class="page-heading">
        <div><h1><?= h($visit['full_name']) ?></h1><p><?= h($visit['employee_no']) ?> · <?= h(display_date($visit['visit_date'])) ?> · <?= h($visit['reason']) ?></p></div>
        <div class="actions"><?php button('print_visit', 'Print F023-style record', ['id' => $visit['id']]); button('print_register', 'Print F010-style register', ['day' => $visit['visit_date']]); ?></div>
    </div>
    <section class="card panel stack">
        <div class="split-title"><h2>Recorded visit</h2><?php checkpoint(true, $visit['disposition'], ''); ?></div>
        <p><?= h(vitals_label($visit)) ?></p>
        <dl class="note-grid">
            <?php foreach (VISIT_FIELDS + ['prescription' => 'Prescribed medicines'] as $key => $label): if (!$visit[$key]) continue; ?>
                <div><dt><?= h($label) ?></dt><dd><?= nl2br(h($visit[$key])) ?></dd></div>
            <?php endforeach; ?>
            <div><dt>Attending staff</dt><dd><?= h($visit['provider_name']) ?> · <?= h(ROLE_LABELS[$visit['provider_role']]) ?></dd></div>
            <?php if (!empty($visit['consultation_id'])): ?><div><dt>Linked consultation</dt><dd><a class="text-link" href="<?= h(url('consult', ['id' => $visit['consultation_id']])) ?>">Consultation #<?= (int)$visit['consultation_id'] ?></a></dd></div><?php endif; ?>
            <?php if ($visit['followup_date']): ?><div><dt>Follow-up</dt><dd><?= h(date_label($visit['followup_date'])) ?></dd></div><?php endif; ?>
        </dl>
    </section>
<?php elseif ($page === 'summary'): ?>
    <?php
    $officeTotals = [];
    $sumRoster = 0;
    $sumProfiles = 0;
    $sumLabs = 0;
    $sumAssessed = 0;
    foreach ($apeRoster as $item) {
        $office = $item['office'];
        $officeTotals[$office] ??= ['roster' => 0, 'profiles' => 0, 'labs' => 0, 'assessed' => 0];
        $officeTotals[$office]['roster']++;
        $pIn = $item['profile_received_at'] !== null ? 1 : 0;
        $lIn = $item['labs_received'] > 0 ? 1 : 0;
        $aIn = $item['assessed_at'] !== null ? 1 : 0;
        $officeTotals[$office]['profiles'] += $pIn;
        $officeTotals[$office]['labs'] += $lIn;
        $officeTotals[$office]['assessed'] += $aIn;
        $sumRoster++;
        $sumProfiles += $pIn;
        $sumLabs += $lIn;
        $sumAssessed += $aIn;
    }
    $services = $dispositions = [];
    $referrals = 0;
    foreach ($visits as $visit) {
        $services[$visit['reason']] = ($services[$visit['reason']] ?? 0) + 1;
        $dispositions[$visit['disposition']] = ($dispositions[$visit['disposition']] ?? 0) + 1;
        $referrals += str_starts_with($visit['disposition'], 'Referred') ? 1 : 0;
    }
    arsort($services);
    arsort($dispositions);

    $apeCompPct = $sumRoster > 0 ? (int)round(($sumAssessed / $sumRoster) * 100) : 0;
    $sumBarRaw = [
        ['label' => 'Roster', 'value' => $sumRoster],
        ['label' => 'Profiles', 'value' => $sumProfiles],
        ['label' => 'Labs', 'value' => $sumLabs],
        ['label' => 'Assessed', 'value' => $sumAssessed],
        ['label' => 'Visits', 'value' => count($visits)],
    ];
    $sumPeakV = 0;
    $sumPeakI = 0;
    foreach ($sumBarRaw as $bi => $br) {
        if ($br['value'] > $sumPeakV) {
            $sumPeakV = $br['value'];
            $sumPeakI = $bi;
        }
    }
    $sumBars = [];
    foreach ($sumBarRaw as $bi => $br) {
        $sumBars[] = [
            'label' => $br['label'],
            'value' => $br['value'],
            'display' => (string)$br['value'],
            'active' => $sumPeakV > 0 && $bi === $sumPeakI,
        ];
    }
    $sumMonthDt = new DateTimeImmutable($from);
    $sumPrevMo = $sumMonthDt->modify('-1 month')->format('Y-m');
    $sumNextMo = $sumMonthDt->modify('+1 month')->format('Y-m');
    ?>
    <div class="sm-page-shell">
        <header class="page-heading sm-page-head">
            <div>
                <h1>Clinic reports</h1>
                <p><?= $year ?> APE completion &amp; <?= h($sumMonthDt->format('F Y')) ?> service summary from active personnel records.</p>
            </div>
            <div class="actions exp-btn-group">
                <?php $sumCopy = $apeCopyPayload ?? ['count' => 0, 'grouped' => '', 'numbered' => '', 'tsv' => '']; ?>
                <button type="button" class="button primary" data-copy-list-open>
                    <?php ui_icon('notes'); ?><span>Copy Non-Submitters (<?= (int)$sumCopy['count'] ?>)</span>
                </button>
                <a class="cf-outline-cta is-sm" href="<?= h(url('export_summary', ['format' => 'xlsx', 'year' => $year, 'month' => $month])) ?>">
                    <?php ui_icon('download', 'cf-pen-ic'); ?>
                    <span>Excel (.xlsx)</span>
                </a>
                <a class="cf-outline-cta is-sm" href="<?= h(url('print_summary', ['year' => $year, 'month' => $month])) ?>">
                    <?php ui_icon('print', 'cf-pen-ic'); ?>
                    <span>Print / Save PDF</span>
                </a>
            </div>
        </header>
        <?php $sumCopyJson = json_encode($sumCopy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'; ?>
        <div class="portal-modal-backdrop" data-copy-list-modal data-copy-payload="<?= h($sumCopyJson) ?>" role="dialog" aria-modal="true" aria-labelledby="sum-copy-list-title" hidden>
            <div class="portal-modal-card is-wide">
                <div class="portal-modal-head">
                    <div>
                        <span class="diag-kicker"><?php ui_icon('notes', 'diag-kicker-icon'); ?><span><?= $year ?> APE Follow-Up List · Active Personnel Only</span></span>
                        <h2 id="sum-copy-list-title">Copy &amp; paste non-submitters (<?= (int)$sumCopy['count'] ?>)</h2>
                    </div>
                    <button type="button" class="qj-esc-btn" data-copy-list-close aria-label="Close">Esc</button>
                </div>
                <div class="copy-fmt-tabs" role="tablist" aria-label="Choose copy format">
                    <button type="button" class="copy-fmt-tab is-active" role="tab" aria-selected="true" data-copy-fmt="grouped">Grouped by Office (Chat / Viber)</button>
                    <button type="button" class="copy-fmt-tab" role="tab" aria-selected="false" data-copy-fmt="numbered">Numbered List (Memo / Word)</button>
                    <button type="button" class="copy-fmt-tab" role="tab" aria-selected="false" data-copy-fmt="tsv">Spreadsheet Columns (Excel / Sheets)</button>
                </div>
                <textarea class="copy-preview-area" data-copy-textarea readonly rows="12" aria-label="Formatted non-submitters list"><?= h($sumCopy['grouped']) ?></textarea>
                <div class="copy-feedback-toast" data-copy-toast role="status" aria-live="polite" hidden></div>
                <div class="portal-modal-actions is-split">
                    <div class="exp-btn-group">
                        <a class="button secondary" href="<?= h(url('export_ape', ['format' => 'xlsx', 'year' => $year, 'gap' => 'not_submitted'])) ?>">
                            <?php ui_icon('download'); ?><span>Excel (.xlsx)</span>
                        </a>
                        <a class="button secondary" href="<?= h(url('print_ape_roster', ['year' => $year, 'gap' => 'not_submitted'])) ?>">
                            <?php ui_icon('print'); ?><span>Print / Save PDF</span>
                        </a>
                    </div>
                    <button type="button" class="button primary" data-copy-do>Copy list to clipboard</button>
                </div>
            </div>
        </div>

        <!-- Obsidian Month Pill Switcher + Year Filter -->
        <div class="sm-toolbar-row">
            <div class="sm-month-pill" aria-label="Switch clinic visit month">
                <a class="sm-month-btn is-dim" href="<?= h(url('summary', ['year' => $year, 'month' => $sumPrevMo])) ?>" aria-label="Previous month">
                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 5 7.5 10l5 5"/></svg>
                </a>
                <span class="sm-month-label"><?= h($sumMonthDt->format('F Y')) ?></span>
                <a class="sm-month-btn is-lit" href="<?= h(url('summary', ['year' => $year, 'month' => $sumNextMo])) ?>" aria-label="Next month">
                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 5 12.5 10l-5 5"/></svg>
                </a>
            </div>

            <form method="get" class="sm-inline-filter">
                <input type="hidden" name="page" value="summary">
                <input type="hidden" name="month" value="<?= h($month) ?>">
                <label class="sm-yr-field">
                    <span>APE Year</span>
                    <input type="number" name="year" min="1900" max="2099" value="<?= $year ?>">
                </label>
                <button type="submit" class="cf-outline-cta is-sm">Update</button>
            </form>
        </div>

        <!-- Swiss MedTech 2-Column Hero: Segmented Coral Gauge + Hatched Capsule Statistics -->
        <div class="sm-summary-hero">
            <section class="sm-gauge-card" aria-label="<?= $year ?> APE completion rate">
                <div class="sm-gauge-top">
                    <span class="sm-gauge-title">APE Performance</span>
                    <span class="sm-gauge-tag"><?= $year ?> Roster</span>
                </div>
                <?php swiss_arc_gauge(
                    $apeCompPct,
                    $apeCompPct . '%',
                    'Assessed',
                    $year . ' APE completion: ' . $sumAssessed . ' of ' . $sumRoster . ' employees assessed (' . $apeCompPct . '%)'
                ); ?>
                <div class="sm-step-pills">
                    <span class="sm-step-chip is-done"><?= $sumAssessed ?> Assessed</span>
                    <span class="sm-step-chip"><?= max(0, $sumRoster - $sumAssessed) ?> Remaining</span>
                </div>
                <a class="sm-detail-pill-cta" href="<?= h(url('ape', ['year' => $year])) ?>">
                    <span>Open APE Roster</span>
                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 14 14 6M8 6h6v6"/></svg>
                </a>
            </section>

            <section class="sm-ice-card sm-stat-card" aria-label="Clinic APE and visit funnel">
                <div class="sm-card-top">
                    <div class="sm-card-id">
                        <span class="sm-white-orb" aria-hidden="true">
                            <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 10h3.5l2-5 3.5 10 2-5h4"/></svg>
                        </span>
                        <strong>Clinic Pipeline</strong>
                    </div>
                    <a class="sm-white-orb is-link" href="<?= h(url('visits', ['month' => $month])) ?>" aria-label="View clinic visits">•••</a>
                </div>
                <?php swiss_hatched_bars($sumBars, 'Clinic roster, profiles received, labs received, assessed, and monthly visits', 'clinicSumHatch'); ?>
            </section>
        </div>

        <!-- 4 Ice-Mist Summary Variables -->
        <div class="sm-var-grid is-four" aria-label="Summary metrics">
            <article class="sm-ice-card sm-var-card">
                <div class="sm-var-link">
                    <div class="sm-var-top">
                        <span class="sm-white-orb is-sm" aria-hidden="true"><?php ui_icon('users', 'sm-mini-ic'); ?></span>
                        <span class="sm-var-lbl">Personnel</span>
                    </div>
                    <div class="sm-var-numline numeric"><strong><?= $sumRoster ?></strong><span>staff</span></div>
                    <small class="sm-var-meta"><?= count($officeTotals) ?> active offices</small>
                </div>
            </article>
            <article class="sm-ice-card sm-var-card">
                <div class="sm-var-link">
                    <div class="sm-var-top">
                        <span class="sm-white-orb is-sm" aria-hidden="true"><?php ui_icon('report', 'sm-mini-ic'); ?></span>
                        <span class="sm-var-lbl">Profiles In</span>
                    </div>
                    <div class="sm-var-numline numeric"><strong><?= $sumProfiles ?></strong><span>of <?= $sumRoster ?></span></div>
                    <small class="sm-var-meta"><?= $year ?> health profile</small>
                </div>
            </article>
            <article class="sm-ice-card sm-var-card">
                <div class="sm-var-link">
                    <div class="sm-var-top">
                        <span class="sm-white-orb is-sm" aria-hidden="true"><?php ui_icon('flask', 'sm-mini-ic'); ?></span>
                        <span class="sm-var-lbl">Labs Filed</span>
                    </div>
                    <div class="sm-var-numline numeric"><strong><?= $sumLabs ?></strong><span>of <?= $sumRoster ?></span></div>
                    <small class="sm-var-meta">Diagnostic results</small>
                </div>
            </article>
            <article class="sm-ice-card sm-var-card">
                <div class="sm-var-link">
                    <div class="sm-var-top">
                        <span class="sm-white-orb is-sm" aria-hidden="true"><?php ui_icon('visit', 'sm-mini-ic'); ?></span>
                        <span class="sm-var-lbl">Month Visits</span>
                    </div>
                    <div class="sm-var-numline numeric"><strong><?= count($visits) ?></strong><span>logged</span></div>
                    <small class="sm-var-meta"><?= $referrals ?> <?= $referrals === 1 ? 'referral' : 'referrals' ?></small>
                </div>
            </article>
        </div>

        <section class="card sm-table-card">
            <div class="panel-title"><div><h2>APE completion by office</h2><small><?= $year ?> · Active employee roster</small></div></div>
            <div class="table-scroll" tabindex="0" role="region" aria-label="APE completion by office"><table><thead><tr><th>Office</th><th>Personnel</th><th>Profiles received</th><th>Lab results received</th><th>Assessed</th></tr></thead><tbody>
            <?php foreach ($officeTotals as $office => $total): ?>
                <tr><td><?= h($office) ?></td><td class="numeric"><?= $total['roster'] ?></td><td class="numeric"><?= $total['profiles'] ?></td>
                    <td class="numeric"><?= $total['labs'] ?></td><td class="numeric"><?= $total['assessed'] ?> <small><?= (int)round(100 * $total['assessed'] / $total['roster']) ?>%</small></td></tr>
            <?php endforeach; ?>
            <?php if (!$officeTotals): ?><tr><td colspan="5" class="empty">No active employees.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>

        <div class="two-col">
            <section class="card sm-table-card">
                <div class="panel-title"><div><h2>Services provided</h2><small><?= h($sumMonthDt->format('F Y')) ?> · <?= count($visits) ?> visits</small></div></div>
                <table><thead><tr><th>Reason for visit</th><th>Visits</th></tr></thead><tbody>
                <?php foreach ($services as $service => $count): ?><tr><td><?= h($service) ?></td><td class="numeric"><?= $count ?></td></tr><?php endforeach; ?>
                <?php if (!$services): ?><tr><td colspan="2" class="empty">No visits for this month.</td></tr><?php endif; ?>
                </tbody></table>
            </section>
            <section class="card sm-table-card">
                <div class="panel-title"><div><h2>Visit dispositions</h2><small><?= $referrals ?> referrals this month</small></div></div>
                <table><thead><tr><th>Outcome</th><th>Visits</th></tr></thead><tbody>
                <?php foreach ($dispositions as $type => $count): ?><tr><td><?= h($type) ?></td><td class="numeric"><?= $count ?></td></tr><?php endforeach; ?>
                <?php if (!$dispositions): ?><tr><td colspan="2" class="empty">No dispositions for this month.</td></tr><?php endif; ?>
                </tbody></table>
            </section>
        </div>
    </div>
<?php else: ?>
    <?php
    $visMonthDt = new DateTimeImmutable($from);
    $visPrevMo = $visMonthDt->modify('-1 month')->format('Y-m');
    $visNextMo = $visMonthDt->modify('+1 month')->format('Y-m');

    // Collect distinct active visit dates for the Swiss horizontal day-pill rail
    $activeDays = [];
    foreach ($visits as $vRow) {
        $dStr = substr((string)$vRow['visit_date'], 0, 10);
        if (!isset($activeDays[$dStr])) {
            $dtObj = new DateTimeImmutable($dStr);
            $activeDays[$dStr] = [
                'date' => $dStr,
                'label' => $dtObj->format('j D'),
                'count' => 0,
            ];
        }
        $activeDays[$dStr]['count']++;
    }
    ?>
    <div class="sm-page-shell">
        <header class="page-heading sm-page-head">
            <div>
                <h1>Clinic visits</h1>
                <p>Track consultations, treatments, and referrals for <?= h($visMonthDt->format('F Y')) ?>.</p>
            </div>
            <div class="actions">
                <a class="cf-outline-cta is-sm" href="<?= h(url('print_register', ['month' => $month])) ?>">Print register</a>
                <a class="cf-primary-cta is-sm" href="<?= h(url('visit_new')) ?>">+ Record visit</a>
            </div>
        </header>

        <!-- Obsidian Month Pill Switcher + Search -->
        <div class="sm-toolbar-row">
            <div class="sm-month-pill" aria-label="Switch visit month">
                <a class="sm-month-btn is-dim" href="<?= h(url('visits', ['month' => $visPrevMo, 'q' => $search])) ?>" aria-label="Previous month">
                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 5 7.5 10l5 5"/></svg>
                </a>
                <span class="sm-month-label"><?= h($visMonthDt->format('F Y')) ?></span>
                <a class="sm-month-btn is-lit" href="<?= h(url('visits', ['month' => $visNextMo, 'q' => $search])) ?>" aria-label="Next month">
                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 5 12.5 10l-5 5"/></svg>
                </a>
            </div>

            <form method="get" class="sm-visit-search">
                <input type="hidden" name="page" value="visits">
                <input type="hidden" name="month" value="<?= h($month) ?>">
                <div class="search-input cf-search-pill">
                    <?php ui_icon('search'); ?>
                    <input class="search-field" type="search" name="q" maxlength="100" value="<?= h($search) ?>" placeholder="Find employee, reason, or disposition">
                </div>
                <button type="submit" class="cf-outline-cta is-sm">Apply</button>
            </form>
        </div>

        <?php if ($activeDays): ?>
            <div class="sm-day-rail" aria-label="Active visit dates this month">
                <?php $firstDayKey = array_key_first($activeDays); ?>
                <?php foreach ($activeDays as $dKey => $dMeta): ?>
                    <span class="sm-day-pill<?= $dKey === $firstDayKey ? ' is-active' : '' ?>">
                        <strong><?= h($dMeta['label']) ?></strong>
                        <small><?= $dMeta['count'] ?></small>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($visits): ?>
            <div class="sm-visit-grid" role="region" aria-label="Recorded clinic visits">
                <?php foreach ($visits as $visit):
                    $vDt = new DateTimeImmutable((string)$visit['visit_date']);
                    $vNameBits = preg_split('/\s+/', trim((string)$visit['full_name'])) ?: ['E'];
                    $vInit = strtoupper(substr($vNameBits[0], 0, 1) . (count($vNameBits) > 1 ? substr((string)end($vNameBits), 0, 1) : ''));
                ?>
                    <article class="sm-ice-card sm-visit-card">
                        <div class="sm-visit-top">
                            <span class="sm-visit-day">
                                <strong><?= h($vDt->format('d')) ?></strong>
                                <small><?= h($vDt->format('M · D')) ?></small>
                            </span>
                            <span class="sm-visit-av" aria-hidden="true"><?= h($vInit) ?></span>
                        </div>
                        <div class="sm-visit-body">
                            <h3><?= h($visit['full_name']) ?></h3>
                            <p class="sm-visit-office"><?= h($visit['office']) ?></p>
                            <div class="sm-visit-tags">
                                <span class="sm-vtag"><?= h($visit['reason']) ?></span>
                                <?php if (!empty($visit['disposition'])): ?>
                                    <span class="sm-vtag is-muted"><?= h($visit['disposition']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="sm-visit-foot">
                            <a class="sm-visit-open-pill" href="<?= h(url('visit', ['id' => $visit['id']])) ?>">
                                <span>Open visit</span>
                                <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 5l5 5-5 5"/></svg>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="sm-ice-card sm-empty-visit">
                <div class="sm-card-top">
                    <div class="sm-card-id">
                        <span class="sm-white-orb" aria-hidden="true"><?php ui_icon('calendar', 'sm-mini-ic'); ?></span>
                        <strong>No visits recorded in <?= h($visMonthDt->format('F Y')) ?></strong>
                    </div>
                </div>
                <p>Switch months above or record a new clinic visit to populate this timeline.</p>
                <div>
                    <a class="cf-primary-cta is-sm" href="<?= h(url('visit_new')) ?>">+ Record visit</a>
                </div>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>
