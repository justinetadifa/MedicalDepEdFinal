<?php
declare(strict_types=1);

/**
 * CSP-compliant inline SVG data visualization helpers (zero inline styles):
 * - swiss_hatched_bars(): Vertical capsule bar chart with hatched secondary columns.
 * - swiss_arc_gauge(): Segmented semi-circular progress gauge.
 * - swiss_bp_trend_chart(): Dual-line systolic/diastolic blood pressure trend chart.
 */

function swiss_hatched_bars(array $items, string $ariaLabel, string $patternId = 'smHatch'): void
{
    $items = array_values(array_slice($items, 0, 6));
    $n = count($items);
    if ($n === 0) {
        return;
    }

    $maxVal = 0.0;
    foreach ($items as $it) {
        $v = (float)($it['value'] ?? 0);
        if ($v > $maxVal) {
            $maxVal = $v;
        }
    }

    $vbW = 320;
    $vbH = 166;
    $padX = 16;
    $topY = 22;
    $baseY = 136;
    $maxBarH = $baseY - $topY; // 114
    $minBarH = 46;
    $slotW = ($vbW - ($padX * 2)) / $n;
    $barW = min(36, max(26, (int)round($slotW * 0.58)));
    $rx = (int)floor($barW / 2);
    $safePatId = preg_replace('/[^a-zA-Z0-9_-]/', '', $patternId) ?: 'smHatch';
    ?>
    <svg class="sm-bars-svg" viewBox="0 0 <?= $vbW ?> <?= $vbH ?>" role="img" aria-label="<?= h($ariaLabel) ?>">
        <defs>
            <pattern id="<?= h($safePatId) ?>" width="5.5" height="5.5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                <rect width="5.5" height="5.5" fill="#d4e3e7"/>
                <line x1="0" y1="0" x2="0" y2="5.5" stroke="#8fa3aa" stroke-width="1.5"/>
            </pattern>
        </defs>
        <?php foreach ($items as $idx => $it):
            $val = (float)($it['value'] ?? 0);
            $isActive = !empty($it['active']);
            $ratio = $maxVal > 0 ? ($val / $maxVal) : 0.0;
            $barH = $val > 0
                ? (int)round($minBarH + ($ratio * ($maxBarH - $minBarH)))
                : 26;
            $cx = $padX + ($idx * $slotW) + ($slotW / 2);
            $x = round($cx - ($barW / 2), 1);
            $y = $baseY - $barH;
            $barRx = min($rx, (int)floor($barH / 2));
            $disp = (string)($it['display'] ?? (string)(int)round($val));
            $lbl = (string)($it['label'] ?? '');
        ?>
            <g class="sm-bar-col<?= $isActive ? ' is-active' : '' ?>">
                <title><?= h($lbl . ': ' . $disp) ?></title>
                <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $barW ?>" height="<?= $barH ?>"
                      rx="<?= $barRx ?>" ry="<?= $barRx ?>"
                      fill="<?= $isActive ? '#ff3e24' : ('url(#' . h($safePatId) . ')') ?>"
                      opacity="<?= $val > 0 ? '1' : '0.52' ?>"/>
                <text class="sm-bar-val<?= $isActive ? ' is-active' : '' ?>" x="<?= round($cx, 1) ?>" y="<?= max(13, $y - 6) ?>" text-anchor="middle"><?= h($disp) ?></text>
                <text class="sm-bar-lbl<?= $isActive ? ' is-active' : '' ?>" x="<?= round($cx, 1) ?>" y="156" text-anchor="middle"><?= h($lbl) ?></text>
            </g>
        <?php endforeach; ?>
    </svg>
    <?php
}

function swiss_arc_gauge(int $pct, string $bigVal, string $unitLabel, string $ariaLabel, int $ticks = 22): void
{
    $clamped = max(0, min(100, $pct));
    $filled = $clamped > 0 ? max(1, (int)round(($clamped / 100) * $ticks)) : 0;
    $cx = 150.0;
    $cy = 148.0;
    $radius = 108.0;
    $tickW = 7.4;
    $tickH = 25.0;
    ?>
    <svg class="sm-gauge-svg" viewBox="0 0 300 170" role="img" aria-label="<?= h($ariaLabel) ?>">
        <g>
            <?php for ($i = 0; $i < $ticks; $i++):
                $angleDeg = -88.0 + ($i * (176.0 / max(1, $ticks - 1)));
                $isLit = $i < $filled;
                $rx = round($cx - ($tickW / 2), 2);
                $ry = round($cy - $radius - ($tickH / 2), 2);
            ?>
                <rect x="<?= $rx ?>" y="<?= $ry ?>" width="<?= $tickW ?>" height="<?= $tickH ?>" rx="3.7" ry="3.7"
                      fill="<?= $isLit ? '#ff3e24' : '#d2d7dc' ?>"
                      transform="rotate(<?= round($angleDeg, 2) ?> <?= $cx ?> <?= $cy ?>)"/>
            <?php endfor; ?>
        </g>
        <text class="sm-gauge-num" x="150" y="138" text-anchor="middle">
            <tspan><?= h($bigVal) ?></tspan>
            <?php if ($unitLabel !== ''): ?>
                <tspan class="sm-gauge-unit" dx="4"><?= h($unitLabel) ?></tspan>
            <?php endif; ?>
        </text>
    </svg>
    <?php
}

/**
 * Swiss-Medical Dual-Line Blood Pressure Trend Chart (SYS / DIA) — 100% CSP-compliant inline SVG.
 * Accepts rows from either employee_unified_bp_history() or history_data()['vital_series']
 * and plots real chronological readings (oldest -> newest, up to latest 10 readings).
 */
function swiss_bp_trend_chart(array $readings, string $title = 'Blood pressure trend', string $subtitle = '', string $actionHref = '', string $actionLabel = '', bool $wide = false): void
{
    $points = [];
    foreach (array_values($readings) as $idx => $r) {
        $sys = isset($r['systolic']) && $r['systolic'] !== '' && $r['systolic'] !== null ? (int)$r['systolic'] : 0;
        $dia = isset($r['diastolic']) && $r['diastolic'] !== '' && $r['diastolic'] !== null ? (int)$r['diastolic'] : 0;
        $dateRaw = trim((string)($r['date'] ?? $r['visit_date'] ?? ''));
        if ($sys <= 0 || $dia <= 0 || $dateRaw === '') {
            continue;
        }
        $timeRaw = trim((string)($r['measured_time'] ?? ''));
        $srcRaw = trim((string)($r['source_label'] ?? $r['source'] ?? 'Clinic'));
        $srcLabel = match (strtolower($srcRaw)) {
            'bp_round', 'daily bp round' => 'Daily BP Round',
            'visit', 'clinic visit' => 'Clinic visit',
            'ape' => 'APE',
            default => $srcRaw !== '' ? $srcRaw : 'Clinic',
        };
        $points[] = [
            'date' => substr($dateRaw, 0, 10),
            'time' => $timeRaw,
            'sort_key' => substr($dateRaw, 0, 10) . ' ' . ($timeRaw !== '' ? $timeRaw : '00:00:00'),
            'idx' => $idx,
            'sys' => $sys,
            'dia' => $dia,
            'pulse' => isset($r['pulse']) && $r['pulse'] !== '' && $r['pulse'] !== null ? (int)$r['pulse'] : null,
            'source' => $srcLabel,
            'is_repeat' => !empty($r['is_repeat']),
        ];
    }

    usort($points, static function (array $a, array $b): int {
        $cmp = strcmp($a['sort_key'], $b['sort_key']);
        return $cmp !== 0 ? $cmp : ($a['idx'] <=> $b['idx']);
    });

    if (count($points) > 10) {
        $points = array_slice($points, -10);
    }
    $count = count($points);

    $shortDate = static function (string $ymd): string {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        if (!$dt) {
            return $ymd;
        }
        return $dt->format('M j');
    };
    $fullDate = static function (string $ymd): string {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        if (!$dt) {
            return $ymd;
        }
        return $dt->format('M j, Y');
    };
    ?>
    <section class="sm-bp-card<?= $wide ? ' is-wide' : '' ?>" aria-label="<?= h($title) ?>">
        <div class="sm-bp-meta-col">
        <div class="sm-bp-head">
            <div class="sm-bp-head-copy">
                <h2><?= h($title) ?></h2>
                <?php if ($subtitle !== ''): ?>
                    <small class="sm-bp-sub"><?= h($subtitle) ?></small>
                <?php endif; ?>
            </div>
            <?php if ($actionHref !== '' && $actionLabel !== ''): ?>
                <a class="sm-period-pill" href="<?= h($actionHref) ?>"><?= h($actionLabel) ?></a>
            <?php endif; ?>
        </div>

        <?php if ($count === 0): ?>
            <div class="sm-bp-empty">
                <strong>No blood pressure readings yet</strong>
                <p>Confirmed Daily BP Round measurements and clinic visit vitals will chart here automatically.</p>
            </div>
        </div>
        <?php else:
            $latest = $points[$count - 1];
            $prev = $count >= 2 ? $points[$count - 2] : null;
            $bpTone = ($latest['sys'] >= 140 || $latest['dia'] >= 90)
                ? 'high'
                : (($latest['sys'] >= 130 || $latest['dia'] >= 85) ? 'elev' : 'norm');
            $bpToneLabel = match ($bpTone) {
                'high' => 'Elevated',
                'elev' => 'Borderline',
                default => 'Normal range',
            };

            $deltaText = 'Baseline reading';
            $deltaTone = 'neutral';
            if ($prev !== null) {
                $dSys = $latest['sys'] - $prev['sys'];
                $dDia = $latest['dia'] - $prev['dia'];
                if ($dSys === 0 && $dDia === 0) {
                    $deltaText = 'Steady vs prior';
                    $deltaTone = 'neutral';
                } elseif ($dSys <= 0 && $dDia <= 0) {
                    $deltaText = '↓ ' . abs($dSys) . '/' . abs($dDia) . ' vs prior';
                    $deltaTone = 'good';
                } elseif ($dSys >= 0 && $dDia >= 0) {
                    $deltaText = '↑ ' . $dSys . '/' . $dDia . ' vs prior';
                    $deltaTone = ($bpTone === 'norm') ? 'neutral' : 'warn';
                } else {
                    $sSign = $dSys > 0 ? '+' . $dSys : (string)$dSys;
                    $dSign = $dDia > 0 ? '+' . $dDia : (string)$dDia;
                    $deltaText = $sSign . '/' . $dSign . ' vs prior';
                    $deltaTone = 'neutral';
                }
            }

            // Compute clean Y-axis scale anchored on multiples of 20 mmHg
            $allSys = array_column($points, 'sys');
            $allDia = array_column($points, 'dia');
            $minRaw = min($allDia);
            $maxRaw = max($allSys);
            $minY = max(40, min(60, (int)(floor(($minRaw - 10) / 20) * 20)));
            $maxY = max(140, (int)(ceil(($maxRaw + 12) / 20) * 20));
            if ($maxY - $minY < 80) {
                $maxY = $minY + 80;
            }

            $vbW = 460.0;
            $vbH = 198.0;
            $plotL = 44.0;
            $plotR = 428.0;
            $plotT = 24.0;
            $plotB = 158.0;
            $plotW = $plotR - $plotL;
            $plotH = $plotB - $plotT;

            $yFor = static function (int $mmHg) use ($minY, $maxY, $plotT, $plotB, $plotH): float {
                $ratio = ($mmHg - $minY) / max(1, $maxY - $minY);
                $clamped = max(0.0, min(1.0, $ratio));
                return round($plotB - ($clamped * $plotH), 1);
            };

            $coords = [];
            for ($i = 0; $i < $count; $i++) {
                if ($count === 1) {
                    $cx = round(($plotL + $plotR) / 2, 1);
                } else {
                    $inset = $count === 2 ? 78.0 : ($count === 3 ? 44.0 : 18.0);
                    $usableW = max(40.0, $plotW - ($inset * 2));
                    $cx = round($plotL + $inset + ($i * ($usableW / ($count - 1))), 1);
                }
                $coords[] = [
                    'x' => $cx,
                    'ySys' => $yFor($points[$i]['sys']),
                    'yDia' => $yFor($points[$i]['dia']),
                    'p' => $points[$i],
                ];
            }

            $sysPts = [];
            $diaPts = [];
            foreach ($coords as $c) {
                $sysPts[] = $c['x'] . ',' . $c['ySys'];
                $diaPts[] = $c['x'] . ',' . $c['yDia'];
            }
            $bandPts = array_merge($sysPts, array_reverse($diaPts));

            $yTicks = [];
            for ($v = $minY; $v <= $maxY; $v += 20) {
                $yTicks[] = $v;
            }
            $y120 = (120 >= $minY && 120 <= $maxY) ? $yFor(120) : null;
            $y80 = (80 >= $minY && 80 <= $maxY) ? $yFor(80) : null;
            $spanLabel = $count === 1
                ? $fullDate($latest['date'])
                : ($shortDate($points[0]['date']) . ' – ' . $shortDate($latest['date']));
        ?>
            <div class="sm-bp-hero">
                <div class="sm-bp-reading numeric">
                    <strong><?= (int)$latest['sys'] ?>/<?= (int)$latest['dia'] ?></strong>
                    <span>mmHg</span>
                    <em class="sm-bp-tone is-<?= h($bpTone) ?>"><?= h($bpToneLabel) ?></em>
                </div>
                <div class="sm-bp-badges">
                    <span class="sm-bp-delta is-<?= h($deltaTone) ?>"><?= h($deltaText) ?></span>
                    <span class="sm-bp-src"><?= h($latest['source']) ?> · <?= h($shortDate($latest['date'])) ?></span>
                </div>
            </div>
            <?php if ($wide): ?>
                <div class="sm-bp-foot is-in-meta">
                    <div class="sm-bp-legend" aria-hidden="true">
                        <span><i class="sm-bp-lg-line is-sys"></i>Systolic</span>
                        <span><i class="sm-bp-lg-line is-dia"></i>Diastolic</span>
                        <span><i class="sm-bp-lg-dash"></i>120/80 guide</span>
                    </div>
                    <span class="sm-bp-count numeric"><?= $count ?> <?= $count === 1 ? 'reading' : 'readings' ?> · <?= h($spanLabel) ?></span>
                </div>
            <?php endif; ?>
        </div>

            <div class="sm-bp-canvas">
                <svg class="sm-bp-svg" viewBox="0 0 <?= (int)$vbW ?> <?= (int)$vbH ?>" role="img" aria-label="<?= h($title . ': latest ' . $latest['sys'] . '/' . $latest['dia'] . ' mmHg across ' . $count . ' ' . ($count === 1 ? 'reading' : 'readings')) ?>">
                    <!-- Clean horizontal gridlines & Y-axis ticks -->
                    <?php foreach ($yTicks as $tv):
                        $ty = $yFor($tv);
                    ?>
                        <line class="sm-bp-grid<?= $tv === $minY ? ' is-base' : '' ?>" x1="<?= $plotL ?>" y1="<?= $ty ?>" x2="<?= $plotR ?>" y2="<?= $ty ?>"/>
                        <text class="sm-bp-axis-y" x="<?= $plotL - 8 ?>" y="<?= round($ty + 3.5, 1) ?>" text-anchor="end"><?= $tv ?></text>
                    <?php endforeach; ?>

                    <!-- Subtle clinical 120/80 mmHg reference guides -->
                    <?php if ($y120 !== null): ?>
                        <line class="sm-bp-ref is-sys" x1="<?= $plotL ?>" y1="<?= $y120 ?>" x2="<?= $plotR ?>" y2="<?= $y120 ?>" stroke-dasharray="4 4"/>
                        <text class="sm-bp-ref-lbl is-sys" x="<?= $plotR + 5 ?>" y="<?= round($y120 + 3, 1) ?>">120</text>
                    <?php endif; ?>
                    <?php if ($y80 !== null): ?>
                        <line class="sm-bp-ref is-dia" x1="<?= $plotL ?>" y1="<?= $y80 ?>" x2="<?= $plotR ?>" y2="<?= $y80 ?>" stroke-dasharray="4 4"/>
                        <text class="sm-bp-ref-lbl is-dia" x="<?= $plotR + 5 ?>" y="<?= round($y80 + 3, 1) ?>">80</text>
                    <?php endif; ?>

                    <?php if ($count >= 2): ?>
                        <!-- Translucent pulse-pressure band between SYS and DIA -->
                        <polygon class="sm-bp-band" points="<?= h(implode(' ', $bandPts)) ?>"/>

                        <!-- Vertical drop guides at each measured date -->
                        <?php foreach ($coords as $c): ?>
                            <line class="sm-bp-stem" x1="<?= $c['x'] ?>" y1="<?= $c['ySys'] ?>" x2="<?= $c['x'] ?>" y2="<?= $c['yDia'] ?>"/>
                        <?php endforeach; ?>

                        <!-- Dual trend polylines: Systolic (coral) & Diastolic (obsidian) -->
                        <polyline class="sm-bp-line is-sys" fill="none" points="<?= h(implode(' ', $sysPts)) ?>"/>
                        <polyline class="sm-bp-line is-dia" fill="none" points="<?= h(implode(' ', $diaPts)) ?>"/>
                    <?php else:
                        $c0 = $coords[0];
                    ?>
                        <!-- Single-reading precision sphygmomanometer capsule -->
                        <line class="sm-bp-single-bar" x1="<?= $c0['x'] ?>" y1="<?= $c0['ySys'] ?>" x2="<?= $c0['x'] ?>" y2="<?= $c0['yDia'] ?>"/>
                    <?php endif; ?>

                    <!-- Interactive accessible data nodes & numeric callouts -->
                    <?php foreach ($coords as $i => $c):
                        $p = $c['p'];
                        $isLatest = $i === ($count - 1);
                        $showLabel = $count <= 6 || $i === 0 || $isLatest || ($i % 2 === 0);
                        $showValues = $count <= 6 || $i === 0 || $isLatest;
                        $tooltip = $fullDate($p['date']) . ($p['time'] !== '' ? ' ' . substr($p['time'], 0, 5) : '')
                            . ': ' . $p['sys'] . '/' . $p['dia'] . ' mmHg'
                            . ($p['pulse'] !== null ? ' · Pulse ' . $p['pulse'] . ' bpm' : '')
                            . ' (' . $p['source'] . ')';
                    ?>
                        <g class="sm-bp-node-group<?= $isLatest ? ' is-latest' : '' ?>">
                            <title><?= h($tooltip) ?></title>
                            <?php if ($isLatest): ?>
                                <circle class="sm-bp-halo is-sys" cx="<?= $c['x'] ?>" cy="<?= $c['ySys'] ?>" r="9.5"/>
                                <circle class="sm-bp-halo is-dia" cx="<?= $c['x'] ?>" cy="<?= $c['yDia'] ?>" r="8.5"/>
                            <?php endif; ?>
                            <circle class="sm-bp-pt is-sys" cx="<?= $c['x'] ?>" cy="<?= $c['ySys'] ?>" r="<?= $isLatest ? '5.2' : '4.2' ?>"/>
                            <circle class="sm-bp-pt is-dia" cx="<?= $c['x'] ?>" cy="<?= $c['yDia'] ?>" r="<?= $isLatest ? '4.8' : '3.8' ?>"/>
                            <?php if ($showValues): ?>
                                <text class="sm-bp-val is-sys<?= $isLatest ? ' is-latest' : '' ?>" x="<?= $c['x'] ?>" y="<?= max(13.0, round($c['ySys'] - 10, 1)) ?>" text-anchor="middle"><?= (int)$p['sys'] ?></text>
                                <text class="sm-bp-val is-dia<?= $isLatest ? ' is-latest' : '' ?>" x="<?= $c['x'] ?>" y="<?= min($plotB + 12.0, round($c['yDia'] + 16, 1)) ?>" text-anchor="middle"><?= (int)$p['dia'] ?></text>
                            <?php endif; ?>
                            <?php if ($showLabel): ?>
                                <text class="sm-bp-axis-x<?= $isLatest ? ' is-latest' : '' ?>" x="<?= $c['x'] ?>" y="186" text-anchor="middle"><?= h($shortDate($p['date'])) ?></text>
                            <?php endif; ?>
                        </g>
                    <?php endforeach; ?>
                </svg>
            </div>

            <?php if (!$wide): ?>
            <div class="sm-bp-foot">
                <div class="sm-bp-legend" aria-hidden="true">
                    <span><i class="sm-bp-lg-line is-sys"></i>Systolic</span>
                    <span><i class="sm-bp-lg-line is-dia"></i>Diastolic</span>
                    <span><i class="sm-bp-lg-dash"></i>120/80 guide</span>
                </div>
                <span class="sm-bp-count numeric"><?= $count ?> <?= $count === 1 ? 'reading' : 'readings' ?> · <?= h($spanLabel) ?></span>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}

/**
 * Compute clean human-readable vertical scale [yMin, yMax, ticks] covering both measured values and any printed reference bounds.
 * Snaps bounds to Wilkinson/Heckbert nice steps (1, 2, 2.5, 5, 10 × 10^k) so Y-axis guides never show messy decimals.
 */
function swiss_lab_y_domain(array $points, ?array $refBand): array
{
    $vals = array_map(static fn(array $p): float => (float)$p['val'], $points);
    if ($refBand !== null) {
        if (($refBand['kind'] ?? '') === 'interval') {
            $vals[] = (float)$refBand['min'];
            $vals[] = (float)$refBand['max'];
        } elseif (isset($refBand['bound'])) {
            $vals[] = (float)$refBand['bound'];
        }
    }
    $lo = min($vals);
    $hi = max($vals);
    $allNonNeg = $lo >= 0.0;
    $span = $hi - $lo;
    $pad = $span < 1e-6 ? max(abs($lo) * 0.12, 4.0) : ($span * 0.18);
    $rawMin = $allNonNeg ? max(0.0, $lo - $pad) : ($lo - $pad);
    $rawMax = $hi + $pad;
    $rawSpan = max(1e-6, $rawMax - $rawMin);

    $niceBases = [1.0, 2.0, 2.5, 5.0, 10.0];
    $exp = floor(log10($rawSpan / 3.2));
    $mag = pow(10.0, $exp);
    $step = $mag;
    foreach ($niceBases as $b) {
        $cand = $b * $mag;
        if (($rawSpan / $cand) <= 4.2) {
            $step = $cand;
            break;
        }
    }

    $yMin = floor(($rawMin + 1e-9) / $step) * $step;
    if ($allNonNeg && $yMin < 0.0) {
        $yMin = 0.0;
    }
    $yMax = ceil(($rawMax - 1e-9) / $step) * $step;

    // Ensure at most 5 evenly spaced clean ticks by stepping up if rounding added an extra interval.
    $guard = 0;
    while ((($yMax - $yMin) / $step) > 4.05 && $guard < 6) {
        $guard++;
        $step *= 2.0;
        $yMin = floor(($rawMin + 1e-9) / $step) * $step;
        if ($allNonNeg && $yMin < 0.0) {
            $yMin = 0.0;
        }
        $yMax = ceil(($rawMax - 1e-9) / $step) * $step;
    }
    if ($yMax - $yMin < 1e-6) {
        $yMax = $yMin + $step;
    }

    $ticks = [];
    $tickCount = max(2, (int)round(($yMax - $yMin) / $step) + 1);
    for ($i = 0; $i < $tickCount; $i++) {
        $tv = $yMin + ($i * $step);
        if ($tv <= $yMax + ($step * 0.02)) {
            $ticks[] = round($tv, 4);
        }
    }
    return [$yMin, $yMax, $ticks];
}

/**
 * Compact CSP-safe inline SVG mini-sparkline for biomarker cards and the Employee Homepage.
 */
function swiss_lab_sparkline_mini(array $series, string $gradId = 'lbtMini', bool $compact = false): void
{
    $points = $series['points'] ?? [];
    $count = count($points);
    if ($count < 2) {
        return;
    }
    $vbW = $compact ? 112 : 420;
    $vbH = $compact ? 36 : 62;
    $padL = $compact ? 6.0 : 18.0;
    $padR = $compact ? 6.0 : 18.0;
    $padT = $compact ? 6.0 : 11.0;
    $padB = $compact ? 6.0 : 11.0;
    $plotW = $vbW - $padL - $padR;
    $plotH = $vbH - $padT - $padB;

    $refBand = $series['ref_band'] ?? null;
    [$yMin, $yMax] = swiss_lab_y_domain($points, $refBand);
    $mapY = static fn(float $v): float => round($padT + (($yMax - $v) / ($yMax - $yMin)) * $plotH, 1);

    $coords = [];
    $linePts = [];
    foreach ($points as $i => $p) {
        $x = round($padL + ($plotW * ($i / max(1, $count - 1))), 1);
        $y = $mapY((float)$p['val']);
        $coords[] = ['x' => $x, 'y' => $y, 'p' => $p];
        $linePts[] = $x . ',' . $y;
    }
    $areaPts = $coords[0]['x'] . ',' . ($vbH - $padB) . ' ' . implode(' ', $linePts) . ' ' . $coords[$count - 1]['x'] . ',' . ($vbH - $padB);

    $tone = !empty($series['is_flagged'])
        ? 'flagged'
        : (($series['comparison'] ?? '') === 'within_range' ? 'normal' : 'blue');
    $safeGrad = preg_replace('/[^a-zA-Z0-9_-]/', '', $gradId) ?: 'lbtMini';
    $strokeCol = match ($tone) {
        'flagged' => '#dc2626',
        'normal' => '#0e8656',
        default => '#1440c6',
    };

    // Optional printed reference-range band rectangle
    $bandRect = null;
    if ($refBand !== null) {
        if (($refBand['kind'] ?? '') === 'interval') {
            $bTop = max($padT, $mapY((float)$refBand['max']));
            $bBot = min($vbH - $padB, $mapY((float)$refBand['min']));
            if ($bBot > $bTop) {
                $bandRect = ['y' => $bTop, 'h' => round($bBot - $bTop, 1)];
            }
        } elseif (isset($refBand['bound'], $refBand['op'])) {
            $by = $mapY((float)$refBand['bound']);
            if (in_array($refBand['op'], ['<', '<='], true)) {
                $bTop = max($padT, $by);
                $bBot = $vbH - $padB;
                if ($bBot > $bTop) {
                    $bandRect = ['y' => $bTop, 'h' => round($bBot - $bTop, 1)];
                }
            } else {
                $bTop = $padT;
                $bBot = min($vbH - $padB, $by);
                if ($bBot > $bTop) {
                    $bandRect = ['y' => $bTop, 'h' => round($bBot - $bTop, 1)];
                }
            }
        }
    }
    ?>
    <svg class="lbt-mini-svg is-<?= h($tone) ?><?= $compact ? ' is-compact' : '' ?>" viewBox="0 0 <?= $vbW ?> <?= $vbH ?>" role="img" aria-label="<?= h($series['name'] . ' longitudinal sparkline') ?>">
        <defs>
            <linearGradient id="<?= h($safeGrad) ?>" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="<?= $strokeCol ?>" stop-opacity="0.22"/>
                <stop offset="100%" stop-color="<?= $strokeCol ?>" stop-opacity="0.01"/>
            </linearGradient>
        </defs>
        <?php if ($bandRect !== null): ?>
            <rect class="lbt-mini-ref" x="<?= $padL ?>" y="<?= $bandRect['y'] ?>" width="<?= $plotW ?>" height="<?= $bandRect['h'] ?>" rx="3"/>
        <?php endif; ?>
        <polygon fill="url(#<?= h($safeGrad) ?>)" points="<?= h($areaPts) ?>"/>
        <polyline class="lbt-mini-line" fill="none" stroke="<?= $strokeCol ?>" points="<?= h(implode(' ', $linePts)) ?>"/>
        <?php foreach ($coords as $idx => $c):
            $isLast = $idx === ($count - 1);
            if ($compact && !$isLast && $idx !== 0) {
                continue;
            }
        ?>
            <?php if ($isLast): ?>
                <circle class="lbt-mini-halo" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="<?= $compact ? '5.5' : '7' ?>" fill="<?= $strokeCol ?>"/>
            <?php endif; ?>
            <circle class="lbt-mini-pt<?= $isLast ? ' is-last' : '' ?>" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="<?= $isLast ? ($compact ? '3.1' : '3.8') : '2.6' ?>" fill="<?= $isLast ? $strokeCol : '#ffffff' ?>" stroke="<?= $strokeCol ?>"/>
        <?php endforeach; ?>
    </svg>
    <?php
}

/**
 * High-resolution interactive SVG longitudinal trend chart for one biomarker inside the Spotlight Stage.
 */
function swiss_lab_spotlight_svg(array $series, string $gradId, array $openConsultByFinding = [], bool $clinic = false): void
{
    $points = $series['points'];
    $count = count($points);
    $vbW = 640;
    $vbH = 246;
    $padL = 56.0;
    $padR = 26.0;
    $padT = 30.0;
    $padB = 42.0;
    $plotW = $vbW - $padL - $padR;
    $plotH = $vbH - $padT - $padB;
    $plotBottom = $vbH - $padB;

    $refBand = $series['ref_band'] ?? null;
    [$yMin, $yMax, $niceTicks] = swiss_lab_y_domain($points, $refBand);
    $mapY = static fn(float $v): float => round($padT + (($yMax - $v) / ($yMax - $yMin)) * $plotH, 1);

    $shortDate = static function (string $ymd): string {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        return $dt ? $dt->format('M j, Y') : $ymd;
    };
    $axisDate = static function (string $ymd) use ($count): string {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        if (!$dt) {
            return $ymd;
        }
        return $count <= 4 ? $dt->format('M j, Y') : $dt->format('M Y');
    };

    $coords = [];
    $linePts = [];
    $xInset = $count >= 2 ? 36.0 : 0.0;
    $xStart = $padL + $xInset;
    $xSpan = max(1.0, $plotW - ($xInset * 2.0));
    foreach ($points as $i => $p) {
        $x = $count === 1
            ? round($padL + ($plotW / 2), 1)
            : round($xStart + ($xSpan * ($i / ($count - 1))), 1);
        $y = $mapY((float)$p['val']);
        $coords[] = ['x' => $x, 'y' => $y, 'p' => $p];
        $linePts[] = $x . ',' . $y;
    }
    $areaPts = $coords[0]['x'] . ',' . $plotBottom . ' ' . implode(' ', $linePts) . ' ' . $coords[$count - 1]['x'] . ',' . $plotBottom;

    $tone = !empty($series['is_flagged'])
        ? 'flagged'
        : (($series['comparison'] ?? '') === 'within_range' ? 'normal' : 'blue');
    $strokeCol = match ($tone) {
        'flagged' => '#dc2626',
        'normal' => '#0e8656',
        default => '#1440c6',
    };
    $safeGrad = preg_replace('/[^a-zA-Z0-9_-]/', '', $gradId) ?: 'lbtSpot';

    // Clean rounded horizontal grid ticks
    $yTicks = [];
    foreach ($niceTicks as $val) {
        $yTicks[] = [
            'val' => format_trend_number((float)$val),
            'y' => $mapY((float)$val),
        ];
    }

    // Printed reference band overlay (only when genuinely printed & unit-compatible)
    $bandRect = null;
    $bandLines = [];
    $bandTagY = null;
    if ($refBand !== null) {
        if (($refBand['kind'] ?? '') === 'interval') {
            $bTop = max($padT, $mapY((float)$refBand['max']));
            $bBot = min($plotBottom, $mapY((float)$refBand['min']));
            if ($bBot > $bTop) {
                $bandRect = ['y' => $bTop, 'h' => round($bBot - $bTop, 1)];
                $bandLines = [$bTop, $bBot];
                $bandTagY = round($bTop + 13.0, 1);
            }
        } elseif (isset($refBand['bound'], $refBand['op'])) {
            $by = $mapY((float)$refBand['bound']);
            if (in_array($refBand['op'], ['<', '<='], true)) {
                $bTop = max($padT, $by);
                if ($plotBottom > $bTop) {
                    $bandRect = ['y' => $bTop, 'h' => round($plotBottom - $bTop, 1)];
                    $bandLines = [$bTop];
                    $bandTagY = round($bTop + 13.0, 1);
                }
            } else {
                $bBot = min($plotBottom, $by);
                if ($bBot > $padT) {
                    $bandRect = ['y' => $padT, 'h' => round($bBot - $padT, 1)];
                    $bandLines = [$bBot];
                    $bandTagY = round($padT + 13.0, 1);
                }
            }
        }
    }
    ?>
    <svg class="lbt-spot-svg is-<?= h($tone) ?>" viewBox="0 0 <?= $vbW ?> <?= $vbH ?>" role="img"
         aria-label="<?= h($series['name'] . ' longitudinal chart across ' . $count . ' readings') ?>">
        <defs>
            <linearGradient id="<?= h($safeGrad) ?>" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="<?= $strokeCol ?>" stop-opacity="0.18"/>
                <stop offset="100%" stop-color="<?= $strokeCol ?>" stop-opacity="0.01"/>
            </linearGradient>
        </defs>

        <!-- Horizontal scale guides + subtle unit label -->
        <?php if (!empty($series['unit'])): ?>
            <text class="lbt-axis-unit" x="<?= $padL - 10 ?>" y="14" text-anchor="end"><?= h($series['unit']) ?></text>
        <?php endif; ?>
        <?php foreach ($yTicks as $tk): ?>
            <line class="lbt-grid-line" x1="<?= $padL ?>" y1="<?= $tk['y'] ?>" x2="<?= $vbW - $padR ?>" y2="<?= $tk['y'] ?>"/>
            <text class="lbt-axis-y numeric" x="<?= $padL - 10 ?>" y="<?= round($tk['y'] + 3.5, 1) ?>" text-anchor="end"><?= h($tk['val']) ?></text>
        <?php endforeach; ?>

        <!-- Printed Reference-Range Band (omitted honestly when lab sheet had no printed range) -->
        <?php if ($bandRect !== null): ?>
            <rect class="lbt-ref-band" x="<?= $padL ?>" y="<?= $bandRect['y'] ?>" width="<?= $plotW ?>" height="<?= $bandRect['h'] ?>" rx="4"/>
            <?php foreach ($bandLines as $by): ?>
                <line class="lbt-ref-dash" x1="<?= $padL ?>" y1="<?= $by ?>" x2="<?= $vbW - $padR ?>" y2="<?= $by ?>"/>
            <?php endforeach; ?>
            <?php if ($bandTagY !== null): ?>
                <text class="lbt-ref-lbl" x="<?= $vbW - $padR - 6 ?>" y="<?= $bandTagY ?>" text-anchor="end">Printed ref: <?= h($refBand['display']) ?></text>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Smooth Gradient Area + Trend Polyline -->
        <?php if ($count >= 2): ?>
            <polygon class="lbt-area" fill="url(#<?= h($safeGrad) ?>)" points="<?= h($areaPts) ?>"/>
            <polyline class="lbt-line" fill="none" stroke="<?= $strokeCol ?>" points="<?= h(implode(' ', $linePts)) ?>"/>
        <?php endif; ?>

        <!-- Interactive Accessible Reading Nodes -->
        <?php foreach ($coords as $i => $c):
            $p = $c['p'];
            $isLast = $i === ($count - 1);
            $pComp = (string)($p['eval']['comparison'] ?? 'needs_clinician_review');
            $pFlag = !empty($p['eval']['printed_flag']);
            $pIsFlagged = in_array($pComp, ['above_range', 'below_range'], true) || $pFlag;
            $ptCol = $pIsFlagged
                ? '#dc2626'
                : ($pComp === 'within_range' ? '#0e8656' : '#1440c6');
            $ptStatusLbl = (string)($p['eval']['comparison_label'] ?? 'Needs clinician review');
            $ptStatusCls = $pIsFlagged
                ? 'is-abnormal'
                : ($pComp === 'within_range' ? 'is-normal' : 'is-review');
            $prevPt = $i > 0 ? $coords[$i - 1]['p'] : null;
            $ptDeltaStr = 'Initial reading in view';
            if ($prevPt !== null) {
                $d = $p['val'] - $prevPt['val'];
                $s = $d > 1e-6 ? '+' : ($d < -1e-6 ? '-' : '');
                $ptDeltaStr = abs($d) < 1e-6
                    ? ('No change vs ' . $shortDate($prevPt['date']))
                    : ($s . format_trend_number(abs($d), $p['val_raw']) . ($series['unit'] !== '' ? ' ' . $series['unit'] : '') . ' vs ' . $shortDate($prevPt['date']));
            }
            // Per-point traceable consultation deep-link (Employee) or original scan metadata (Clinic)
            $ptConsultHref = '';
            $ptConsultLabel = '';
            $ptConsultOpen = '0';
            if (!$clinic) {
                $ptFindingKey = (string)($p['eval']['finding_key'] ?? ('lab:' . $p['report_id'] . ':' . $p['row_order']));
                $ptOpenC = $openConsultByFinding[$ptFindingKey] ?? null;
                if ($ptOpenC) {
                    $ptConsultHref = url('consult', ['id' => (int)$ptOpenC['id']]);
                    $ptConsultLabel = 'Open active consult';
                    $ptConsultOpen = '1';
                } else {
                    $ptConsultHref = url('consult_new', [
                        'kind' => 'lab_result',
                        'source_id' => (int)$p['report_id'],
                        'item' => (string)$p['row_order'],
                    ]);
                    $ptConsultLabel = $pIsFlagged ? 'Discuss flagged result' : 'Discuss with clinic';
                }
            }
            $ptScanHref = !empty($p['storage_key']) ? url('source', ['id' => (int)$p['report_id'], 'inline' => '1']) : '';
            $ptScanSub = trim($shortDate($p['date']) . ($p['laboratory'] !== '' ? ' · ' . $p['laboratory'] : ''));

            $showValLbl = $count <= 7 || $i === 0 || $isLast || ($i % 2 === 0);
            $showXAxis = $count <= 6 || $i === 0 || $isLast || ($i % 2 === 0);
            $valY = $c['y'] < ($padT + 22) ? round($c['y'] + 21, 1) : round($c['y'] - 13, 1);
        ?>
            <g class="lbt-node<?= $isLast ? ' is-selected' : '' ?>"
               tabindex="0"
               role="button"
               data-lbt-point
               data-index="<?= $i + 1 ?>"
               data-total="<?= $count ?>"
               data-date="<?= h($shortDate($p['date'])) ?>"
               data-val="<?= h(trim($p['val_display'] . ' ' . $series['unit'])) ?>"
               data-delta="<?= h($ptDeltaStr) ?>"
               data-ref="<?= h($p['reference_range'] !== '' ? $p['reference_range'] : 'Not printed on lab sheet') ?>"
               data-status="<?= h($ptStatusLbl) ?>"
               data-status-cls="<?= h($ptStatusCls) ?>"
               data-lab="<?= h($p['laboratory'] !== '' ? $p['laboratory'] : 'Approved laboratory report') ?>"
               data-report-no="<?= h($p['report_no']) ?>"
               data-report-href="<?= h(url('report', ['id' => $p['report_id']])) ?>"
               data-remark="<?= h($p['remark']) ?>"
               data-consult-href="<?= h($ptConsultHref) ?>"
               data-consult-label="<?= h($ptConsultLabel) ?>"
               data-consult-flagged="<?= $pIsFlagged ? '1' : '0' ?>"
               data-consult-open="<?= $ptConsultOpen ?>"
               data-scan-href="<?= h($ptScanHref) ?>"
               data-scan-id="<?= (int)$p['report_id'] ?>"
               data-scan-mime="<?= h((string)$p['source_mime']) ?>"
               data-scan-title="<?= h($p['report_no']) ?>"
               data-scan-sub="<?= h($ptScanSub) ?>"
               aria-pressed="<?= $isLast ? 'true' : 'false' ?>"
               aria-label="<?= h($shortDate($p['date']) . ': ' . trim($p['val_display'] . ' ' . $series['unit']) . ' — ' . $ptStatusLbl) ?>">
                <title><?= h($shortDate($p['date']) . ': ' . trim($p['val_display'] . ' ' . $series['unit']) . ' (' . $ptStatusLbl . ')') ?></title>
                <line class="lbt-drop-guide" x1="<?= $c['x'] ?>" y1="<?= $c['y'] ?>" x2="<?= $c['x'] ?>" y2="<?= $plotBottom ?>"/>
                <circle class="lbt-hit" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="18"/>
                <circle class="lbt-node-halo" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="11" fill="<?= $ptCol ?>"/>
                <circle class="lbt-node-dot" cx="<?= $c['x'] ?>" cy="<?= $c['y'] ?>" r="<?= $isLast ? '5.8' : '4.6' ?>" fill="#ffffff" stroke="<?= $ptCol ?>"/>
                <?php if ($showValLbl): ?>
                    <text class="lbt-node-val numeric<?= $isLast ? ' is-last' : '' ?>" x="<?= $c['x'] ?>" y="<?= $valY ?>" text-anchor="middle"><?= h($p['val_display']) ?></text>
                <?php endif; ?>
                <?php if ($showXAxis): ?>
                    <text class="lbt-axis-x<?= $isLast ? ' is-last' : '' ?>" x="<?= $c['x'] ?>" y="<?= $vbH - 14 ?>" text-anchor="middle"><?= h($axisDate($p['date'])) ?></text>
                <?php endif; ?>
            </g>
        <?php endforeach; ?>
    </svg>
    <?php
}

/**
 * Full Interactive Longitudinal Biomarker Trend Studio — rendered inside Clinical Diagnostics (?page=diagnostics&view=trends)
 * and compactly inside the Clinic Employee Chart (?page=chart). 100% CSP-compliant (zero inline styles or scripts).
 */
function swiss_lab_trend_suite(array $bundle, array $openConsultByFinding, bool $clinic, array $opts = []): void
{
    $seriesList = $bundle['series'] ?? [];
    $baselines = $bundle['baselines'] ?? [];
    $summary = $bundle['summary'] ?? [];
    $focusKey = strtolower(trim((string)($opts['focus'] ?? '')));
    $uploadHref = (string)($opts['upload_href'] ?? url('intake', ['type' => 'laboratory']));
    $compact = !empty($opts['compact']);
    $employeeName = trim((string)($opts['employee_name'] ?? ''));

    // Determine initially active spotlight biomarker (deep-linked ?focus=<test_key> or top-priority series)
    $activeIdx = 0;
    if ($focusKey !== '' && $seriesList) {
        foreach ($seriesList as $idx => $s) {
            if (strtolower($s['test_key']) === $focusKey || strtolower($s['series_id']) === $focusKey) {
                $activeIdx = $idx;
                break;
            }
        }
    }

    $fmtShort = static function (string $ymd): string {
        if ($ymd === '') {
            return '—';
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        return $dt ? $dt->format('M Y') : $ymd;
    };
    $fmtFull = static function (string $ymd): string {
        if ($ymd === '') {
            return '—';
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
        return $dt ? $dt->format('M j, Y') : $ymd;
    };

    $spanText = 'No dated history';
    if (!empty($summary['first_date']) && !empty($summary['latest_date'])) {
        $spanText = $summary['first_date'] === $summary['latest_date']
            ? $fmtFull($summary['latest_date'])
            : ($fmtShort($summary['first_date']) . ' – ' . $fmtShort($summary['latest_date']));
    }

    $panelSlugMap = [
        'Chemistry' => 'chem',
        'Hematology' => 'hema',
        'Urinalysis' => 'urin',
        'Endocrinology/Tumor Markers' => 'endo',
        'Unclassified' => 'other',
    ];
    $panelShort = static fn(string $p): string => $p === 'Endocrinology/Tumor Markers' ? 'Endocrinology' : $p;

    $dirArrow = static fn(string $d): string => match ($d) {
        'up' => '↑',
        'down' => '↓',
        default => '→',
    };

    $buildConsultLink = static function (array $item) use ($openConsultByFinding, $clinic): ?array {
        if ($clinic) {
            return null;
        }
        $fk = $item['finding_key'];
        if (isset($openConsultByFinding[$fk])) {
            return [
                'href' => url('consult', ['id' => (int)$openConsultByFinding[$fk]['id']]),
                'label' => 'Open active consult',
                'is_open' => true,
            ];
        }
        return [
            'href' => url('consult_new', [
                'kind' => $item['source_kind'],
                'source_id' => $item['source_record_id'],
                'item' => $item['source_item_key'],
            ]),
            'label' => !empty($item['is_flagged']) ? 'Discuss flagged result' : 'Discuss with clinic',
            'is_open' => false,
        ];
    };
    ?>
    <section class="lbt-suite<?= $compact ? ' is-compact' : '' ?>" data-lbt-suite aria-label="Longitudinal laboratory biomarker trends">
        <?php if (!$compact): ?>
            <!-- 4-Card Trend Overview Ribbon -->
            <div class="lbt-kpi-strip" role="region" aria-label="Biomarker trend summary">
                <div class="lbt-kpi is-blue">
                    <span class="lbt-kpi-kicker">Tracked biomarkers</span>
                    <strong class="numeric"><?= (int)($summary['tracked'] ?? 0) ?></strong>
                    <small>Clinic-approved numeric tests</small>
                </div>
                <div class="lbt-kpi">
                    <span class="lbt-kpi-kicker">Multi-date trends</span>
                    <strong class="numeric"><?= (int)($summary['multi_date'] ?? 0) ?></strong>
                    <small>Tests with 2+ dated readings</small>
                </div>
                <div class="lbt-kpi<?= ((int)($summary['flagged'] ?? 0)) > 0 ? ' is-flagged' : '' ?>">
                    <span class="lbt-kpi-kicker">Flagged latest</span>
                    <strong class="numeric"><?= (int)($summary['flagged'] ?? 0) ?></strong>
                    <small><?= ((int)($summary['flagged'] ?? 0)) > 0 ? 'Outside printed ref or flagged' : 'No out-of-range flags' ?></small>
                </div>
                <div class="lbt-kpi">
                    <span class="lbt-kpi-kicker">History span</span>
                    <strong class="lbt-kpi-span"><?= h($spanText) ?></strong>
                    <small><?= $employeeName !== '' ? h($employeeName) : 'Approved lab timeline' ?></small>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$seriesList && !$baselines): ?>
            <div class="card consult-empty-box lbt-empty">
                <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('chart'); ?></span>
                <h3>No approved numeric laboratory readings yet</h3>
                <p>Biomarker trend lines appear automatically once clinic staff review and approve dated laboratory reports.</p>
                <?php if (!$clinic && $uploadHref !== ''): ?>
                    <a class="consult-empty-cta" href="<?= h($uploadHref) ?>">Upload laboratory report →</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php if ($seriesList): ?>
                <!-- Featured Interactive Spotlight Chart Stage (switches seamlessly via data-lbt-select) -->
                <div class="card lbt-spotlight" id="lbt-spotlight-stage" data-lbt-spotlight>
                    <?php foreach ($seriesList as $idx => $s):
                        $isActive = $idx === $activeIdx;
                        $latest = $s['latest'];
                        $prior = $s['prior'];
                        $pSlug = $panelSlugMap[$s['panel']] ?? 'other';
                        $consultCta = $buildConsultLink($s);
                        $pctStr = $s['pct_change'] !== null
                            ? (' (' . ($s['pct_change'] > 0 ? '+' : '') . format_trend_number((float)$s['pct_change']) . '%)')
                            : '';
                    ?>
                        <div class="lbt-spot-panel<?= $isActive ? ' is-active' : '' ?>"
                             data-lbt-panel="<?= h($s['series_id']) ?>"
                             <?= $isActive ? '' : 'hidden' ?>>
                            <div class="lbt-spot-head">
                                <div class="lbt-spot-title-col">
                                    <div class="lbt-spot-meta-row">
                                        <span class="diag-panel-chip is-<?= h($pSlug) ?>"><?= h($panelShort($s['panel'])) ?></span>
                                        <span class="lbt-spot-count numeric"><?= (int)$s['count'] ?> readings · <?= h($fmtShort($s['first']['date'])) ?> – <?= h($fmtShort($latest['date'])) ?></span>
                                        <?php if ($s['alt_unit_note'] !== ''): ?>
                                            <span class="lbt-alt-unit" title="SI unit reading from the same report">SI: <?= h($s['alt_unit_note']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h2 class="lbt-spot-name"><?= h($s['name']) ?></h2>
                                </div>

                                <div class="lbt-spot-num-col">
                                    <div class="lbt-spot-val numeric">
                                        <strong><?= h($latest['val_display']) ?></strong>
                                        <?php if ($s['unit'] !== ''): ?><span><?= h($s['unit']) ?></span><?php endif; ?>
                                    </div>
                                    <div class="lbt-spot-badges">
                                        <span class="lbt-delta-pill is-<?= h($s['direction']) ?> numeric">
                                            <?= h($dirArrow($s['direction']) . ' ' . $s['delta_display'] . $pctStr) ?>
                                        </span>
                                        <?php if ($s['eval']): finding_badge($s['eval']); endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- High-Resolution Interactive SVG Canvas -->
                            <div class="lbt-spot-canvas">
                                <?php swiss_lab_spotlight_svg($s, 'lbtSpotGrad_' . $idx . '_' . $s['series_id'], $openConsultByFinding, $clinic); ?>
                            </div>

                            <!-- Compact Swiss Min / Max / Span / Reference Micro-Stats Strip -->
                            <div class="lbt-stat-strip" role="group" aria-label="Biomarker range summary">
                                <div class="lbt-stat-cell">
                                    <span>Lowest</span>
                                    <strong class="numeric"><?= h(trim(format_trend_number((float)$s['min_val'], $latest['val_raw']) . ($s['unit'] !== '' ? ' ' . $s['unit'] : ''))) ?></strong>
                                </div>
                                <div class="lbt-stat-cell">
                                    <span>Highest</span>
                                    <strong class="numeric"><?= h(trim(format_trend_number((float)$s['max_val'], $latest['val_raw']) . ($s['unit'] !== '' ? ' ' . $s['unit'] : ''))) ?></strong>
                                </div>
                                <div class="lbt-stat-cell">
                                    <span>Overall span</span>
                                    <strong class="numeric"><?= h($s['span_delta_display'] !== '' ? $s['span_delta_display'] : '—') ?></strong>
                                </div>
                                <div class="lbt-stat-cell">
                                    <span>Printed ref</span>
                                    <strong><?= h($s['ref_band'] !== null ? $s['ref_band']['display'] : 'Not on sheet') ?></strong>
                                </div>
                            </div>

                            <!-- Live Point Inspector Strip (updates on hover, focus, tap, keyboard arrows, or steppers) -->
                            <?php
                            $initComp = (string)($latest['eval']['comparison'] ?? 'needs_clinician_review');
                            $initIsFlag = in_array($initComp, ['above_range', 'below_range'], true) || !empty($latest['eval']['printed_flag']);
                            $initCls = $initIsFlag
                                ? 'is-abnormal'
                                : ($initComp === 'within_range' ? 'is-normal' : 'is-review');
                            $initStatusLbl = (string)($latest['eval']['comparison_label'] ?? 'Needs clinician review');
                            $initDelta = $prior
                                ? ($s['delta_display'] . ' vs ' . $fmtFull($prior['date']))
                                : 'Initial reading in view';
                            ?>
                            <div class="lbt-inspector" data-lbt-inspector aria-live="polite">
                                <div class="lbt-insp-main">
                                    <div class="lbt-insp-kicker-row">
                                        <span class="lbt-insp-kicker">Selected reading</span>
                                        <span class="lbt-insp-status <?= h($initCls) ?>" data-insp-status><?= h($initStatusLbl) ?></span>
                                        <?php if ((int)$s['count'] >= 2): ?>
                                            <span class="lbt-insp-stepper" role="group" aria-label="Step between readings">
                                                <button type="button" class="lbt-step-btn" data-lbt-step="-1" aria-label="Previous reading">‹</button>
                                                <span class="lbt-step-pos numeric" data-insp-pos><?= (int)$s['count'] ?> / <?= (int)$s['count'] ?></span>
                                                <button type="button" class="lbt-step-btn" data-lbt-step="1" aria-label="Next reading">›</button>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="lbt-insp-line">
                                        <strong class="numeric" data-insp-val><?= h(trim($latest['val_display'] . ' ' . $s['unit'])) ?></strong>
                                        <span class="lbt-insp-sep" aria-hidden="true">·</span>
                                        <span data-insp-date><?= h($fmtFull($latest['date'])) ?></span>
                                        <span class="lbt-insp-delta numeric" data-insp-delta><?= h($initDelta) ?></span>
                                    </div>
                                    <small class="lbt-insp-sub">
                                        <span data-insp-lab><?= h($latest['laboratory'] !== '' ? $latest['laboratory'] : 'Approved laboratory report') ?></span>
                                        · Ref: <span data-insp-ref><?= h($latest['reference_range'] !== '' ? $latest['reference_range'] : 'Not printed on lab sheet') ?></span>
                                        <span class="lbt-insp-remark" data-insp-remark<?= $latest['remark'] === '' ? ' hidden' : '' ?>><?= $latest['remark'] !== '' ? (' · Note: ' . h($latest['remark'])) : '' ?></span>
                                    </small>
                                </div>
                                <div class="lbt-insp-acts">
                                    <a class="lbt-insp-report" data-insp-report-link href="<?= h(url('report', ['id' => $latest['report_id']])) ?>">
                                        <span data-insp-report-no><?= h($latest['report_no']) ?></span> →
                                    </a>
                                    <?php if ($consultCta !== null): ?>
                                        <a class="button <?= !empty($s['is_flagged']) ? 'primary' : 'secondary' ?> lbt-consult-btn"
                                           data-insp-consult-link
                                           href="<?= h($consultCta['href']) ?>">
                                            <?php ui_icon('message', 'diag-btn-icon'); ?>
                                            <span data-insp-consult-label><?= h($consultCta['label']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <a class="diag-orig-link"
                                           data-insp-scan-link
                                           href="<?= h(!empty($latest['storage_key']) ? url('source', ['id' => $latest['report_id'], 'inline' => '1']) : '#') ?>"
                                           <?= !empty($latest['storage_key']) ? scan_viewer_attrs((int)$latest['report_id'], (string)$latest['source_mime'], $latest['report_no'], trim($fmtFull($latest['date']) . ($latest['laboratory'] !== '' ? ' · ' . $latest['laboratory'] : ''))) : 'hidden' ?>>View scan</a>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <p class="lbt-clinical-note">
                                <?php if ($s['ref_band'] !== null): ?>
                                    Shaded band reflects the printed laboratory reference range (<?= h($s['ref_band']['display']) ?><?= !empty($s['ref_band']['sex_note']) ? ' · ' . h($s['ref_band']['sex_note']) : '' ?>).
                                <?php else: ?>
                                    No printed reference range was recorded on this lab sheet; only measured numeric change is shown.
                                <?php endif; ?>
                                Hover, tap, or use ← / → keys on chart nodes to inspect each exact report.
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Client-Side Panel & Flagged Filter Bar (Instant Zero-Reload Filtering across Trends & Baselines) -->
                <?php if (!$compact && (count($seriesList) + count($baselines)) > 1):
                    $allCombined = array_merge($seriesList, $baselines);
                    $flaggedTotal = count(array_filter($allCombined, static fn(array $x): bool => !empty($x['is_flagged'])));
                    $seenPanels = [];
                    foreach ($allCombined as $itemRow) {
                        $seenPanels[$itemRow['panel']] = ($seenPanels[$itemRow['panel']] ?? 0) + 1;
                    }
                ?>
                    <div class="lbt-filter-bar" data-lbt-filters role="toolbar" aria-label="Filter biomarkers by panel or flag status">
                        <button type="button" class="lbt-chip is-active" data-lbt-filter="all" aria-pressed="true">
                            All <strong><?= count($allCombined) ?></strong>
                        </button>
                        <?php if ($flaggedTotal > 0): ?>
                            <button type="button" class="lbt-chip is-flagged-chip" data-lbt-filter="flagged" aria-pressed="false">
                                Flagged <strong><?= $flaggedTotal ?></strong>
                            </button>
                        <?php endif; ?>
                        <?php foreach ($seenPanels as $pName => $pCnt): ?>
                            <button type="button" class="lbt-chip" data-lbt-filter="panel:<?= h($pName) ?>" aria-pressed="false">
                                <?= h($panelShort($pName)) ?> <strong><?= $pCnt ?></strong>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Selectable Multi-Date Biomarker Sparkline Card Grid -->
                <div class="lbt-grid" data-lbt-grid>
                    <?php foreach ($seriesList as $idx => $s):
                        $isActive = $idx === $activeIdx;
                        $latest = $s['latest'];
                        $pSlug = $panelSlugMap[$s['panel']] ?? 'other';
                        $pctStr = $s['pct_change'] !== null
                            ? (' · ' . ($s['pct_change'] > 0 ? '+' : '') . format_trend_number((float)$s['pct_change']) . '%')
                            : '';
                    ?>
                        <article class="card lbt-card<?= $isActive ? ' is-selected' : '' ?><?= !empty($s['is_flagged']) ? ' is-flagged' : '' ?>"
                                 data-lbt-card
                                 data-lbt-target="<?= h($s['series_id']) ?>"
                                 data-lbt-panel-name="<?= h($s['panel']) ?>"
                                 data-lbt-flagged="<?= !empty($s['is_flagged']) ? '1' : '0' ?>">
                            <button type="button" class="lbt-card-select" data-lbt-select="<?= h($s['series_id']) ?>"
                                    aria-pressed="<?= $isActive ? 'true' : 'false' ?>">
                                <div class="lbt-card-top">
                                    <span class="diag-panel-chip is-<?= h($pSlug) ?>"><?= h($panelShort($s['panel'])) ?></span>
                                    <?php if ($s['eval']): finding_badge($s['eval']); endif; ?>
                                </div>

                                <div class="lbt-card-head">
                                    <h3 class="lbt-card-name"><?= h($s['name']) ?></h3>
                                    <div class="lbt-card-metric numeric">
                                        <strong><?= h($latest['val_display']) ?></strong>
                                        <?php if ($s['unit'] !== ''): ?><span><?= h($s['unit']) ?></span><?php endif; ?>
                                    </div>
                                </div>

                                <div class="lbt-card-spark">
                                    <?php swiss_lab_sparkline_mini($s, 'lbtCardGrad_' . $idx . '_' . $s['series_id'], false); ?>
                                </div>

                                <div class="lbt-card-foot">
                                    <span class="lbt-delta-pill is-<?= h($s['direction']) ?> numeric">
                                        <?= h($dirArrow($s['direction']) . ' ' . $s['delta_display'] . $pctStr) ?>
                                    </span>
                                    <small class="numeric">
                                        <?= (int)$s['count'] ?> pts · <?= h($fmtShort($s['first']['date'])) ?>–<?= h($fmtShort($latest['date'])) ?>
                                        <?= $s['ref_band'] !== null ? (' · Ref ' . h($s['ref_band']['display'])) : '' ?>
                                    </small>
                                </div>
                            </button>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="lbt-filter-empty" data-lbt-grid-empty hidden>No multi-date trends in this filter — check matching single-reading baselines below or switch back to <strong>All</strong>.</p>
            <?php else: ?>
                <div class="card lbt-notice-strip">
                    <div class="lbt-notice-copy">
                        <strong>Single-date baseline records on file</strong>
                        <p>At least 2 dated approved laboratory reports for the same test and unit are required before a trend line is drawn. Your latest baseline values are listed below.</p>
                    </div>
                    <a class="button primary" href="<?= h($uploadHref) ?>">Upload next APE lab →</a>
                </div>
            <?php endif; ?>

            <!-- Single-Reading Baselines (Honest Snapshot — Never Plotted as a Fake Trend Line) -->
            <?php if ($baselines && !$compact): ?>
                <div class="lbt-baselines-sec" data-lbt-baselines-sec>
                    <div class="lbt-sec-head">
                        <div>
                            <h3>Single-reading baselines</h3>
                            <small><?= count($baselines) ?> approved <?= count($baselines) === 1 ? 'biomarker' : 'biomarkers' ?> with 1 dated reading — upload your next APE lab to unlock trend charts</small>
                        </div>
                    </div>
                    <div class="lbt-base-grid">
                        <?php foreach ($baselines as $b):
                            $latest = $b['latest'];
                            $pSlug = $panelSlugMap[$b['panel']] ?? 'other';
                            $consultCta = $buildConsultLink($b);
                        ?>
                            <article class="card lbt-base-card<?= !empty($b['is_flagged']) ? ' is-flagged' : '' ?>"
                                     data-lbt-base-card
                                     data-lbt-panel-name="<?= h($b['panel']) ?>"
                                     data-lbt-flagged="<?= !empty($b['is_flagged']) ? '1' : '0' ?>">
                                <div class="lbt-card-top">
                                    <span class="diag-panel-chip is-<?= h($pSlug) ?>"><?= h($panelShort($b['panel'])) ?></span>
                                    <?php if ($b['eval']): finding_badge($b['eval']); endif; ?>
                                </div>
                                <div class="lbt-base-main">
                                    <strong><?= h($b['name']) ?></strong>
                                    <span class="lbt-base-val numeric"><?= h(trim($latest['val_display'] . ' ' . $b['unit'])) ?></span>
                                </div>
                                <small class="lbt-base-meta">
                                    <?= h($fmtFull($latest['date'])) ?>
                                    <?= $latest['reference_range'] !== '' ? (' · Ref: ' . h($latest['reference_range'])) : ' · Ref not printed' ?>
                                </small>
                                <div class="lbt-base-acts">
                                    <a class="table-link" href="<?= h(url('report', ['id' => $latest['report_id']])) ?>"><?= h($latest['report_no']) ?></a>
                                    <?php if ($consultCta !== null): ?>
                                        <a class="lbt-base-consult" href="<?= h($consultCta['href']) ?>"><?= h($consultCta['label']) ?> →</a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}
