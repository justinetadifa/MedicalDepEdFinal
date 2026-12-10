<?php
declare(strict_types=1);

/**
 * Swiss-Medical Precision SVG Data Widgets (100% CSP-Compliant, Zero Inline Styles):
 * - swiss_hatched_bars(): Pale Ice-Mist vertical capsule bar chart with 45-degree
 *   diagonal architectural hatch on secondary columns and coral-vermilion (#ff3e24)
 *   emphasis on the active/peak column.
 * - swiss_arc_gauge(): 22-tick segmented semi-circular radial gauge in coral-vermilion
 *   and cool stone with oversized architectural center metric.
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
