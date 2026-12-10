<?php
declare(strict_types=1);

/**
 * Digital ECG parameter definitions, 1-tap clinician impression presets,
 * plain-English companion explanations (strictly for clinician-verified readings),
 * and the interactive Image-3-inspired Digital ECG dashboard renderer.
 */

const ECG_PARAM_SPECS = [
    'Heart Rate' => [
        'key' => 'hr',
        'label' => 'Heart Rate',
        'short' => 'HR',
        'unit' => 'bpm',
        'ref' => '60 - 100 bpm',
        'min' => 30,
        'max' => 240,
        'norm_lo' => 60,
        'norm_hi' => 100,
        'placeholder' => 'e.g. 68',
        'role' => 'Beats per minute',
    ],
    'R-R Interval' => [
        'key' => 'rr',
        'label' => 'R-R Interval',
        'short' => 'R-R',
        'unit' => 'ms',
        'ref' => '600 - 1000 ms',
        'min' => 250,
        'max' => 2000,
        'norm_lo' => 600,
        'norm_hi' => 1000,
        'placeholder' => 'Auto from HR',
        'role' => 'Time between beats',
    ],
    'PR Interval' => [
        'key' => 'pr',
        'label' => 'PR Interval',
        'short' => 'PR',
        'unit' => 'ms',
        'ref' => '120 - 200 ms',
        'min' => 60,
        'max' => 400,
        'norm_lo' => 120,
        'norm_hi' => 200,
        'placeholder' => 'e.g. 174',
        'role' => 'AV conduction',
    ],
    'QRS Duration' => [
        'key' => 'qrs',
        'label' => 'QRS Duration',
        'short' => 'QRS',
        'unit' => 'ms',
        'ref' => '<= 120 ms',
        'min' => 40,
        'max' => 240,
        'norm_lo' => 40,
        'norm_hi' => 120,
        'placeholder' => 'e.g. 102',
        'role' => 'Ventricular beat',
    ],
    'QT Interval' => [
        'key' => 'qt',
        'label' => 'QT Interval',
        'short' => 'QT',
        'unit' => 'ms',
        'ref' => '350 - 440 ms',
        'min' => 200,
        'max' => 700,
        'norm_lo' => 350,
        'norm_hi' => 440,
        'placeholder' => 'e.g. 382',
        'role' => 'Total electrical cycle',
    ],
    'QTc Interval' => [
        'key' => 'qtc',
        'label' => 'QTc Interval',
        'short' => 'QTc',
        'unit' => 'ms',
        'ref' => '< 440 ms (M) / < 460 ms (F)',
        'min' => 250,
        'max' => 700,
        'norm_lo' => 300,
        'norm_hi' => 459,
        'placeholder' => 'e.g. 409',
        'role' => 'Rate-corrected QT',
    ],
    'QRS Axis' => [
        'key' => 'axis',
        'label' => 'QRS Axis',
        'short' => 'Axis',
        'unit' => 'deg',
        'ref' => '-30 to +90 deg',
        'min' => -180,
        'max' => 180,
        'norm_lo' => -30,
        'norm_hi' => 90,
        'placeholder' => 'e.g. 47',
        'role' => 'Electrical vector',
    ],
];

const ECG_QUICK_IMPRESSIONS = [
    'Normal Sinus Rhythm',
    'Sinus Tachycardia',
    'Sinus Bradycardia',
    'Non-specific ST-T changes',
    'Left Axis Deviation',
    'Right Bundle Branch Block',
    'Left Ventricular Hypertrophy',
    'Atrial Fibrillation',
    'Premature Ventricular Contractions',
    'Suggest clinical correlation',
];

const XRAY_QUICK_IMPRESSIONS = [
    'No significant chest findings',
    'Clear lung fields',
    'Heart is not enlarged',
    'Cardiomegaly',
    'Pulmonary infiltrates',
    'Suggest clinical correlation',
];

/**
 * Normalize saved report_results rows for an ECG report into a keyed map by canonical ECG parameter.
 * Mathematically derives R-R Interval from Heart Rate (or vice versa) for display if only one was recorded.
 */
function ecg_metrics_from_results(array $results, string $sex = ''): array
{
    $byKey = [];
    $aliasMap = [
        'heart rate' => 'Heart Rate',
        'hr' => 'Heart Rate',
        'ventricular rate' => 'Heart Rate',
        'r-r interval' => 'R-R Interval',
        'rr interval' => 'R-R Interval',
        'rr' => 'R-R Interval',
        'pr interval' => 'PR Interval',
        'pq(pr)' => 'PR Interval',
        'pr' => 'PR Interval',
        'qrs duration' => 'QRS Duration',
        'qrs' => 'QRS Duration',
        'qt interval' => 'QT Interval',
        'qt' => 'QT Interval',
        'qtc interval' => 'QTc Interval',
        'qtc' => 'QTc Interval',
        'qrs axis' => 'QRS Axis',
        'axis' => 'QRS Axis',
    ];

    foreach ($results as $row) {
        $rawName = strtolower(trim((string)($row['test_name'] ?? '')));
        $canon = $aliasMap[$rawName] ?? null;
        if ($canon === null || !isset(ECG_PARAM_SPECS[$canon])) {
            continue;
        }
        $val = trim((string)($row['result_value'] ?? ''));
        if ($val === '') {
            continue;
        }
        $spec = ECG_PARAM_SPECS[$canon];
        $num = preg_match('/\A[+-]?\d+(?:\.\d+)?\z/', $val) ? (float)$val : null;
        $byKey[$spec['key']] = [
            'name' => $canon,
            'raw' => $val,
            'num' => $num,
            'unit' => trim((string)($row['unit'] ?? '')) ?: $spec['unit'],
            'ref' => trim((string)($row['reference_range'] ?? '')) ?: $spec['ref'],
            'derived' => false,
            'spec' => $spec,
        ];
    }

    // Derive R-R from HR (60000 / HR) or HR from R-R when only one was stored.
    if (isset($byKey['hr']) && $byKey['hr']['num'] !== null && $byKey['hr']['num'] >= 30 && $byKey['hr']['num'] <= 240 && !isset($byKey['rr'])) {
        $rrVal = (int)round(60000 / $byKey['hr']['num']);
        $byKey['rr'] = [
            'name' => 'R-R Interval',
            'raw' => (string)$rrVal,
            'num' => (float)$rrVal,
            'unit' => 'ms',
            'ref' => ECG_PARAM_SPECS['R-R Interval']['ref'],
            'derived' => true,
            'spec' => ECG_PARAM_SPECS['R-R Interval'],
        ];
    } elseif (isset($byKey['rr']) && $byKey['rr']['num'] !== null && $byKey['rr']['num'] >= 250 && $byKey['rr']['num'] <= 2000 && !isset($byKey['hr'])) {
        $hrVal = (int)round(60000 / $byKey['rr']['num']);
        $byKey['hr'] = [
            'name' => 'Heart Rate',
            'raw' => (string)$hrVal,
            'num' => (float)$hrVal,
            'unit' => 'bpm',
            'ref' => ECG_PARAM_SPECS['Heart Rate']['ref'],
            'derived' => true,
            'spec' => ECG_PARAM_SPECS['Heart Rate'],
        ];
    }

    // Attach calm standard-band status per recorded interval (informational, never auto-diagnosing).
    $sexNorm = strtolower(trim($sex));
    foreach ($byKey as $k => &$m) {
        $num = $m['num'];
        if ($num === null) {
            $m['band'] = 'recorded';
            $m['band_label'] = 'Recorded';
            continue;
        }
        $lo = (float)$m['spec']['norm_lo'];
        $hi = (float)$m['spec']['norm_hi'];
        if ($k === 'qtc') {
            if (str_starts_with($sexNorm, 'm')) {
                $hi = 439.0;
                $m['ref'] = '< 440 ms (M)';
            } elseif (str_starts_with($sexNorm, 'f')) {
                $hi = 459.0;
                $m['ref'] = '< 460 ms (F)';
            } else {
                $hi = 459.0;
            }
        }
        if ($num < $lo) {
            $m['band'] = 'attention';
            $m['band_label'] = $k === 'hr' ? 'Below 60 bpm' : 'Below typical';
        } elseif ($num > $hi) {
            $m['band'] = 'attention';
            $m['band_label'] = $k === 'hr' ? 'Above 100 bpm' : 'Above typical';
        } else {
            $m['band'] = 'normal';
            $m['band_label'] = 'Normal band';
        }
    }
    unset($m);

    return $byKey;
}

/**
 * Produce a calm, clinically honest plain-English companion note strictly explaining
 * the verified clinician/cardiologist interpretation (never auto-diagnosing from numbers alone).
 */
function ecg_companion_summary(string $interpretation, bool $approved): array
{
    $clean = trim($interpretation);
    if ($clean === '') {
        return [
            'headline' => $approved ? 'Recorded ECG' : 'Pending review',
            'secondary' => '',
            'note' => $approved
                ? 'ECG tracing is on file. Ask the DepEd RO I Clinic if you would like a written rhythm summary added.'
                : 'A clinic nurse or physician will verify the printed tracing and enter the cardiologist reading.',
            'tone' => $approved ? 'neutral' : 'pending',
            'rhythm_mode' => 'sinus',
        ];
    }

    $low = strtolower($clean);
    $rhythmMode = 'sinus';
    $headline = '';
    $secondary = '';
    $notes = [];
    $tone = 'normal';

    if (preg_match('/atrial\s+fibrillation|\ba[\-\s]?fib\b/', $low)) {
        $headline = 'Atrial Fibrillation';
        $rhythmMode = 'afib';
        $tone = 'attention';
        $notes[] = 'The clinician noted an irregular atrial rhythm — follow up promptly with the clinic physician to review management.';
    } elseif (preg_match('/sinus\s+tachycardia/', $low)) {
        $headline = 'Sinus Tachycardia';
        $rhythmMode = 'tachy';
        $tone = 'attention';
        $notes[] = 'A regular heartbeat running faster than 100 bpm; often linked to stress, caffeine, fever, or exertion — review with your clinician.';
    } elseif (preg_match('/sinus\s+bradycardia/', $low)) {
        $headline = 'Sinus Bradycardia';
        $rhythmMode = 'brady';
        $tone = 'neutral';
        $notes[] = 'A steady heartbeat slower than 60 bpm; common in active individuals at rest, though worth confirming with the clinic if you feel dizzy.';
    } elseif (preg_match('/normal\s+sinus\s+rhythm|\bnsr\b|within\s+normal\s+limits|normal\s+(?:resting\s+)?ecg/', $low)) {
        $headline = 'Normal Sinus Rhythm';
        $rhythmMode = 'sinus';
        $tone = 'normal';
        $notes[] = 'Steady, regular resting heart rhythm paced normally from the heart’s natural pacemaker.';
    }

    if (preg_match('/non[\-\s]?specific\s+st(?:\s*[-–]\s*t)?/', $low)) {
        $secondary = 'Non-specific ST-T changes';
        $rhythmMode = $rhythmMode === 'sinus' ? 'st_change' : $rhythmMode;
        $tone = 'attention';
        $notes = ['Steady resting rhythm with minor ST-T wave variations noted by the reader — correlate clinically with the DepEd clinic physician.'];
    } elseif (preg_match('/premature\s+ventricular|\bpvc\b/', $low)) {
        $secondary = 'Premature Ventricular Contractions';
        $rhythmMode = 'pvc';
        $tone = 'attention';
        $notes[] = 'Occasional early extra ventricular beats noted — discuss with the clinic physician if accompanied by palpitations.';
    } elseif (preg_match('/right\s+bundle\s+branch\s+block|\brbbb\b/', $low)) {
        $secondary = 'Right Bundle Branch Block';
        $tone = 'attention';
        $notes[] = 'Delayed electrical conduction along the right bundle branch noted — review with your clinician for baseline correlation.';
    } elseif (preg_match('/left\s+ventricular\s+hypertrophy|\blvh\b/', $low)) {
        $secondary = 'Left Ventricular Hypertrophy';
        $tone = 'attention';
        $notes[] = 'Voltage pattern suggesting thickened left heart muscle — discuss blood pressure control with the clinic physician.';
    } elseif (preg_match('/left\s+axis\s+deviation|\blad\b/', $low)) {
        $secondary = 'Left Axis Deviation';
        $tone = 'attention';
        $notes[] = 'Shifted electrical axis noted by the reader — share with the clinic physician alongside your blood pressure history.';
    }

    if ($headline === '') {
        if ($secondary !== '') {
            $headline = $secondary;
            $secondary = '';
        } else {
            // Fall back to the first concise sentence/line of the clinician's written impression.
            $firstLine = preg_split('/[\r\n.]+/', $clean)[0] ?? $clean;
            $headline = mb_strimwidth(trim($firstLine), 0, 48, '…');
            $notes[] = 'Official clinical note entered from your resting 12-lead ECG. Open the original tracing or check in with the clinic for details.';
            $tone = 'neutral';
        }
    }

    return [
        'headline' => $headline,
        'secondary' => $secondary,
        'note' => implode(' ', $notes),
        'tone' => $approved ? $tone : 'pending',
        'rhythm_mode' => $rhythmMode,
    ];
}

/**
 * Render the sleek Image-3-inspired Digital ECG Dashboard card with:
 * - Heartbeat Hero Card (big tabular bpm + animated moving blue ECG canvas + soft blue "Now" pill)
 * - R-R Interval white metric tile stacked above the vivid DepEd Royal Blue rhythm summary card
 * - 4-Tile Interval Breakdown (PR, QRS, QT, QTc + optional QRS Axis)
 * - Direct actions (Inspect original 12-lead tracing, clinic review / check-in)
 *
 * Strictly CSP-compliant: zero inline style attributes and zero inline script tags.
 */
function render_digital_ecg_dashboard(array $report, bool $clinic, array $employee = [], bool $compact = false): void
{
    $approved = ($report['review_status'] ?? '') === 'reviewed';
    $sex = (string)($employee['sex'] ?? ($report['sex'] ?? ''));
    $results = is_array($report['results'] ?? null) ? $report['results'] : [];
    $metrics = ecg_metrics_from_results($results, $sex);
    $interp = trim((string)($report['interpretation'] ?? ''));
    $companion = ecg_companion_summary($interp, $approved);

    $hr = $metrics['hr'] ?? null;
    $rr = $metrics['rr'] ?? null;
    $pr = $metrics['pr'] ?? null;
    $qrs = $metrics['qrs'] ?? null;
    $qt = $metrics['qt'] ?? null;
    $qtc = $metrics['qtc'] ?? null;
    $axis = $metrics['axis'] ?? null;

    $canvasHr = ($hr && $hr['num'] !== null) ? (int)round($hr['num']) : 72;
    $hasRecordedHr = $hr !== null && $hr['num'] !== null;
    $canvasPr = ($pr && $pr['num'] !== null) ? (int)round($pr['num']) : 164;
    $canvasQrs = ($qrs && $qrs['num'] !== null) ? (int)round($qrs['num']) : 94;
    $hasSource = !empty($report['storage_key']);
    $repId = (int)$report['id'];
    $repDate = date_label($report['report_date'] ?: substr((string)($report['created_at'] ?? ''), 0, 10));
    $facility = trim((string)($report['laboratory'] ?? ''));
    ?>
    <div class="ecg-dash<?= $compact ? ' is-compact' : '' ?>">
        <?php if ($compact): ?>
            <div class="ecg-dash-bar">
                <div class="ecg-dash-bar-meta">
                    <span class="ecg-dash-date"><?= h($repDate) ?></span>
                    <?php if ($clinic && !empty($report['full_name'])): ?>
                        <strong class="ecg-dash-emp"><?= h($report['full_name']) ?></strong>
                    <?php endif; ?>
                    <?php if ($facility !== ''): ?>
                        <span class="ecg-dash-fac"><?= h($facility) ?></span>
                    <?php endif; ?>
                </div>
                <div class="ecg-dash-bar-right">
                    <?php status_badge($report['review_status']); ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="ecg-bento">
            <!-- Left Hero: Heartbeat + Animated Moving Blue ECG Strip + Soft "Now" Column -->
            <div class="ecg-card ecg-hero-card">
                <div class="ecg-metric-top">
                    <span class="ecg-icon-pill" aria-hidden="true"><?php ui_icon('ecg', 'ecg-svg'); ?></span>
                    <div class="ecg-metric-copy">
                        <div class="ecg-big-line">
                            <strong class="ecg-big-num numeric"><?= $hr ? h($hr['raw']) : '—' ?></strong>
                            <span class="ecg-big-unit">bpm</span>
                        </div>
                        <span class="ecg-metric-label">Heartbeat</span>
                    </div>
                    <?php if ($hr): ?>
                        <span class="ecg-band-pill is-<?= h($hr['band']) ?>"><?= h($hr['band_label']) ?></span>
                    <?php else: ?>
                        <span class="ecg-band-pill is-muted">60–100 bpm</span>
                    <?php endif; ?>
                </div>

                <div class="ecg-wave-stage<?= $hasRecordedHr ? '' : ' is-preview' ?>">
                    <span class="ecg-now-pill" aria-hidden="true"><?= $hasRecordedHr ? 'Now' : 'Sample' ?></span>
                    <div class="ecg-now-beam" aria-hidden="true"></div>
                    <canvas class="ecg-live-canvas"
                            width="560"
                            height="136"
                            data-ecg-wave
                            data-hr="<?= $canvasHr ?>"
                            data-pr="<?= $canvasPr ?>"
                            data-qrs="<?= $canvasQrs ?>"
                            data-rhythm="<?= h($companion['rhythm_mode']) ?>"
                            data-recorded="<?= $hasRecordedHr ? '1' : '0' ?>"
                            role="img"
                            aria-label="<?= h($hasRecordedHr ? 'Animated ECG rhythm strip paced to recorded ' . $canvasHr . ' beats per minute' : 'Sample resting ECG waveform preview') ?>"></canvas>
                </div>

                <p class="ecg-wave-caption">
                    <span class="ecg-cap-star" aria-hidden="true">*</span>
                    <?php if ($hasRecordedHr): ?>
                        Animated rhythm paced to your recorded <?= (int)$canvasHr ?> bpm — open original 12-lead tracing for clinical review.
                    <?php else: ?>
                        Reference resting trace preview — enter Heart Rate during clinic review to pace to your recorded bpm.
                    <?php endif; ?>
                </p>
            </div>

            <!-- Right Stack: White R-R Interval Card + Vivid DepEd Blue Rhythm Summary Tile -->
            <div class="ecg-side-stack">
                <div class="ecg-card ecg-rr-card">
                    <div class="ecg-metric-top">
                        <span class="ecg-icon-pill is-soft" aria-hidden="true"><?php ui_icon('clock', 'ecg-svg'); ?></span>
                        <div class="ecg-metric-copy">
                            <div class="ecg-big-line">
                                <strong class="ecg-big-num numeric"><?= $rr ? h($rr['raw']) : '—' ?></strong>
                                <span class="ecg-big-unit">ms</span>
                            </div>
                            <span class="ecg-metric-label">R-R Interval</span>
                        </div>
                        <span class="ecg-rr-meta"><?= $rr && $rr['derived'] ? 'Derived' : '600–1000 ms' ?></span>
                    </div>
                </div>

                <div class="ecg-card ecg-blue-card is-<?= h($companion['tone']) ?>">
                    <div class="ecg-blue-head">
                        <span class="ecg-blue-orb" aria-hidden="true"><?php ui_icon($companion['tone'] === 'attention' ? 'alert' : 'health', 'ecg-blue-svg'); ?></span>
                        <span class="ecg-blue-kicker"><?= $approved ? 'Verified Reading' : 'Clinical Status' ?></span>
                    </div>
                    <strong class="ecg-blue-title"><?= h($companion['headline']) ?></strong>
                    <?php if ($companion['secondary'] !== ''): ?>
                        <span class="ecg-blue-subtag"><?= h($companion['secondary']) ?></span>
                    <?php endif; ?>
                    <p class="ecg-blue-note"><?= h($companion['note']) ?></p>
                    <div class="ecg-blue-foot">
                        <?php if (!empty($report['interpreter_name'])): ?>
                            <span>Read by <?= h($report['interpreter_name']) ?></span>
                        <?php elseif (!empty($report['reviewer'])): ?>
                            <span>Reviewed by <?= h($report['reviewer']) ?></span>
                        <?php else: ?>
                            <span><?= $approved ? 'DepEd RO I Medical Unit' : 'Awaiting clinic sign-off' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4-Tile Interval Breakdown: PR, QRS, QT, QTc -->
        <?php
        $intervalTiles = [
            ['key' => 'pr', 'title' => 'PR Interval', 'role' => 'AV conduction', 'defRef' => '120–200 ms', 'item' => $pr],
            ['key' => 'qrs', 'title' => 'QRS Duration', 'role' => 'Ventricular beat', 'defRef' => '≤ 120 ms', 'item' => $qrs],
            ['key' => 'qt', 'title' => 'QT Interval', 'role' => 'Total cycle', 'defRef' => '350–440 ms', 'item' => $qt],
            ['key' => 'qtc', 'title' => 'QTc Interval', 'role' => 'Rate-corrected', 'defRef' => '< 440 / 460 ms', 'item' => $qtc],
        ];
        $hasAnyInterval = $pr || $qrs || $qt || $qtc || $axis;
        ?>
        <?php if (!$compact || $hasAnyInterval): ?>
            <div class="ecg-intervals-grid" role="list" aria-label="ECG interval measurements">
                <?php foreach ($intervalTiles as $tile):
                    $it = $tile['item'];
                    $bandClass = $it ? 'is-' . $it['band'] : 'is-empty';
                ?>
                    <div class="ecg-int-tile <?= h($bandClass) ?>" role="listitem">
                        <div class="ecg-int-top">
                            <span class="ecg-int-name"><?= h($tile['title']) ?></span>
                            <?php if ($it): ?>
                                <span class="ecg-int-state <?= h($bandClass) ?>"><?= h($it['band'] === 'normal' ? 'Normal' : 'Review') ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="ecg-int-val-row">
                            <strong class="ecg-int-num numeric"><?= $it ? h($it['raw']) : '—' ?></strong>
                            <?php if ($it): ?><span class="ecg-int-unit"><?= h($it['unit']) ?></span><?php endif; ?>
                        </div>
                        <small class="ecg-int-role"><?= h($tile['role']) ?> · <?= h($it ? $it['ref'] : $tile['defRef']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="ecg-dash-foot">
            <div class="ecg-dash-foot-left">
                <?php if ($axis): ?>
                    <span class="ecg-axis-chip">QRS Axis <strong class="numeric"><?= h($axis['raw']) ?>°</strong></span>
                <?php endif; ?>
                <?php if (!$compact && $facility !== ''): ?>
                    <span class="ecg-fac-meta"><?= h($facility) ?></span>
                <?php endif; ?>
            </div>
            <div class="ecg-dash-actions">
                <?php if ($hasSource): ?>
                    <a class="button secondary"
                       href="<?= h(url('source', ['id' => $repId, 'inline' => '1'])) ?>"
                       <?= scan_viewer_attrs($repId, (string)($report['source_mime'] ?? 'image/jpeg'), '12-Lead ECG #' . $repId, trim($repDate . ($facility !== '' ? ' · ' . $facility : ''))) ?>>Inspect original 12-lead ECG</a>
                <?php endif; ?>
                <?php if ($compact): ?>
                    <a class="button <?= !$approved && $clinic ? 'primary' : 'secondary' ?>" href="<?= h(url(!$approved && $clinic ? 'review' : 'report', ['id' => $repId])) ?>">
                        <?= !$approved && $clinic ? 'Review & enter values' : 'Open ECG details' ?>
                    </a>
                <?php elseif (!$clinic): ?>
                    <a class="button primary" href="<?= h(url('consult_new')) ?>">Check in with clinic</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
