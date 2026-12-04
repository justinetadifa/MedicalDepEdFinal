<?php
/**
 * Workspace Home Screens — Modern Gallery-Clean "Health Records Dashboard" Redesign:
 * - 'clinic':   Nurse / Doctor operations dashboard (editorial header, capsule bar analytics with live tabs,
 *               overlapping proportional APE breakdown bubbles, lollipop visit pins, clinic calendar, lab review queue).
 * - 'accounts': ICT user directory.
 * - 'health':   Personnel "My health" dashboard (readiness summary, interactive capsule biomarker analytics,
 *               APE checklist, luminous clinical guidance spotlight, overlapping translucent record breakdown bubbles,
 *               lollipop trend pins + vital tiles, detailed statistical sparkline cards, and recent reports).
 *
 * All charts render as 100% CSP-compliant inline SVG (zero inline style= attributes, zero external JS libraries)
 * powered exclusively by real database records.
 */

if (!function_exists('hrd_render_capsule_wave')) {
    /**
     * Render a vertical pill-capsule bar chart (inspired by the rounded capsule analytics bar chart).
     *
     * @param array<int,array{label:string,value:float|int,tone:string,callout?:string}> $bars
     */
    function hrd_render_capsule_wave(array $bars, string $ariaLabel): void
    {
        $count = max(1, count($bars));
        $values = array_map(static fn(array $b): float => (float)$b['value'], $bars);
        // Always use crisp whole-number Y-axis ticks (never fractional 0.5 counts on integer records).
        $topTick = max(2, (int)ceil(max(0.0, ...$values)));
        if ($topTick % 2 !== 0) {
            $topTick++;
        }
        $maxVal = (float)$topTick;
        $midVal = (int)($topTick / 2);

        $plotLeft = 40.0;
        $plotRight = 548.0;
        $plotW = $plotRight - $plotLeft;
        $baseY = 148.0;
        $maxH = 102.0;
        $slotW = $plotW / $count;
        $barW = min(30.0, max(16.0, round($slotW * 0.56, 1)));
        $radius = round($barW / 2, 1);
        ?>
        <svg class="hrd-capsule-svg" viewBox="0 0 560 184" role="img" aria-label="<?= h($ariaLabel) ?>">
            <!-- Subtle horizontal guide lines & clean integer Y-axis ticks -->
            <line class="hrd-gridline" x1="36" y1="46" x2="552" y2="46" />
            <line class="hrd-gridline" x1="36" y1="97" x2="552" y2="97" />
            <line class="hrd-gridline is-base" x1="36" y1="148" x2="552" y2="148" />
            <text class="hrd-axis-y" x="28" y="50" text-anchor="end"><?= h((string)$topTick) ?></text>
            <text class="hrd-axis-y" x="28" y="101" text-anchor="end"><?= h((string)$midVal) ?></text>
            <text class="hrd-axis-y" x="28" y="152" text-anchor="end">0</text>

            <?php foreach ($bars as $i => $bar):
                $val = (float)$bar['value'];
                $tone = (string)($bar['tone'] ?? 'dark');
                $cx = $plotLeft + ($i + 0.5) * $slotW;
                $x = round($cx - $barW / 2, 1);
                // Keep a clean circular capsule stub (height == barW) for zero periods so the baseline stays crisp.
                $h = $val <= 0.0
                    ? $barW
                    : max(30.0, round(($val / $maxVal) * $maxH, 1));
                $y = round($baseY - $h, 1);
                $callout = (string)($bar['callout'] ?? '');
            ?>
                <?php if ($callout !== ''):
                    $pillW = max(42.0, strlen($callout) * 6.8 + 16.0);
                    $pillX = round(max(38.0, min(550.0 - $pillW, $cx - $pillW / 2)), 1);
                    $pillY = max(6.0, round($y - 28.0, 1));
                ?>
                    <rect class="hrd-callout-bg is-<?= h($tone) ?>" x="<?= h((string)$pillX) ?>" y="<?= h((string)$pillY) ?>" width="<?= h((string)$pillW) ?>" height="20" rx="10" />
                    <text class="hrd-callout-txt is-<?= h($tone) ?>" x="<?= h((string)round($pillX + $pillW / 2, 1)) ?>" y="<?= h((string)round($pillY + 13.5, 1)) ?>" text-anchor="middle"><?= h($callout) ?></text>
                <?php endif; ?>
                <rect class="hrd-cap-bar is-<?= h($tone) ?>" x="<?= h((string)$x) ?>" y="<?= h((string)$y) ?>" width="<?= h((string)$barW) ?>" height="<?= h((string)$h) ?>" rx="<?= h((string)$radius) ?>">
                    <title><?= h($bar['label'] . ': ' . $bar['value']) ?></title>
                </rect>
                <text class="hrd-axis-x <?= in_array($tone, ['gold', 'blue'], true) ? 'is-hi' : '' ?>" x="<?= h((string)round($cx, 1)) ?>" y="170" text-anchor="middle"><?= h($bar['label']) ?></text>
            <?php endforeach; ?>
        </svg>
        <?php
    }
}

if (!function_exists('hrd_render_paired_capsules')) {
    /**
     * Render paired Previous (obsidian) vs. Latest (colored accent) pill-capsule bars for comparable medical readings.
     *
     * @param array<int,array{short:string,unit:string,prev:float,latest:float,prev_txt:string,latest_txt:string,pct_txt:string,dir:string}> $pairs
     */
    function hrd_render_paired_capsules(array $pairs, string $ariaLabel): void
    {
        $pairs = array_slice($pairs, 0, 5);
        $count = max(1, count($pairs));
        $plotLeft = 22.0;
        $plotRight = 538.0;
        $slotW = ($plotRight - $plotLeft) / $count;
        $baseY = 148.0;
        $maxH = 88.0;
        $barW = $count <= 4 ? 26.0 : 20.0;
        $gap = 8.0;
        $radius = round($barW / 2, 1);
        ?>
        <svg class="hrd-capsule-svg" viewBox="0 0 560 188" role="img" aria-label="<?= h($ariaLabel) ?>">
            <line class="hrd-gridline" x1="18" y1="56" x2="542" y2="56" />
            <line class="hrd-gridline" x1="18" y1="102" x2="542" y2="102" />
            <line class="hrd-gridline is-base" x1="18" y1="148" x2="542" y2="148" />

            <?php foreach ($pairs as $i => $pair):
                $cx = $plotLeft + ($i + 0.5) * $slotW;
                $pMax = max($pair['prev'], $pair['latest'], 0.001);
                $hPrev = max(24.0, round(($pair['prev'] / $pMax) * $maxH, 1));
                $hCurr = max(24.0, round(($pair['latest'] / $pMax) * $maxH, 1));
                $xPrev = round($cx - $barW - $gap / 2, 1);
                $xCurr = round($cx + $gap / 2, 1);
                $yPrev = round($baseY - $hPrev, 1);
                $yCurr = round($baseY - $hCurr, 1);
                $dir = $pair['dir'];
                $toneCurr = $dir === 'up' ? 'gold' : ($dir === 'down' ? 'mint' : 'blue');
                $pillW = max(54.0, strlen($pair['pct_txt']) * 6.4 + 14.0);
                $pillX = round($cx - $pillW / 2, 1);
            ?>
                <!-- Top percentage delta pill per measurement -->
                <rect class="hrd-pair-pill is-<?= h($dir) ?>" x="<?= h((string)$pillX) ?>" y="8" width="<?= h((string)$pillW) ?>" height="20" rx="10" />
                <text class="hrd-pair-pill-txt is-<?= h($dir) ?>" x="<?= h((string)round($cx, 1)) ?>" y="21.5" text-anchor="middle"><?= h($pair['pct_txt']) ?></text>

                <!-- Previous reading capsule (obsidian) -->
                <text class="hrd-cap-val is-prev" x="<?= h((string)round($xPrev + $barW / 2, 1)) ?>" y="<?= h((string)round($yPrev - 6, 1)) ?>" text-anchor="middle"><?= h($pair['prev_txt']) ?></text>
                <rect class="hrd-cap-bar is-dark" x="<?= h((string)$xPrev) ?>" y="<?= h((string)$yPrev) ?>" width="<?= h((string)$barW) ?>" height="<?= h((string)$hPrev) ?>" rx="<?= h((string)$radius) ?>">
                    <title><?= h($pair['short'] . ' previous: ' . $pair['prev_txt'] . ' ' . $pair['unit']) ?></title>
                </rect>

                <!-- Latest reading capsule (directional accent) -->
                <text class="hrd-cap-val is-curr" x="<?= h((string)round($xCurr + $barW / 2, 1)) ?>" y="<?= h((string)round($yCurr - 6, 1)) ?>" text-anchor="middle"><?= h($pair['latest_txt']) ?></text>
                <rect class="hrd-cap-bar is-<?= h($toneCurr) ?>" x="<?= h((string)$xCurr) ?>" y="<?= h((string)$yCurr) ?>" width="<?= h((string)$barW) ?>" height="<?= h((string)$hCurr) ?>" rx="<?= h((string)$radius) ?>">
                    <title><?= h($pair['short'] . ' latest: ' . $pair['latest_txt'] . ' ' . $pair['unit']) ?></title>
                </rect>

                <!-- Measurement label & unit -->
                <text class="hrd-axis-x is-hi" x="<?= h((string)round($cx, 1)) ?>" y="168" text-anchor="middle"><?= h($pair['short']) ?></text>
                <text class="hrd-axis-sub" x="<?= h((string)round($cx, 1)) ?>" y="182" text-anchor="middle"><?= h($pair['unit']) ?></text>
            <?php endforeach; ?>
        </svg>
        <?php
    }
}

if (!function_exists('hrd_render_bubble_venn')) {
    /**
     * Render translucent overlapping proportional circles (directly inspired by the proportional bubble card).
     *
     * @param array<int,array{label:string,count:int,pct:int,tone:string,meta:string,arrow:string}> $slices
     */
    function hrd_render_bubble_venn(array $slices, string $ariaLabel): void
    {
        // Keep only non-zero bubbles for the Venn circles, sorted largest -> smallest for balanced overlap.
        $active = array_values(array_filter($slices, static fn(array $s): bool => (int)$s['count'] > 0));
        usort($active, static fn(array $a, array $b): int => $b['pct'] <=> $a['pct']);
        $n = count($active);
        ?>
        <svg class="hrd-venn-svg" viewBox="0 0 280 184" role="img" aria-label="<?= h($ariaLabel) ?>">
            <?php if ($n === 0): ?>
                <circle class="hrd-venn-empty" cx="140" cy="92" r="54" stroke-dasharray="5 5" />
                <text class="hrd-venn-pct is-empty" x="140" y="90" text-anchor="middle">0</text>
                <text class="hrd-venn-sub" x="140" y="109" text-anchor="middle">No records yet</text>
            <?php elseif ($n === 1):
                $s0 = $active[0];
            ?>
                <circle class="hrd-venn-circle is-<?= h($s0['tone']) ?>" cx="140" cy="92" r="58" />
                <text class="hrd-venn-pct is-<?= h($s0['tone']) ?> is-lg" x="140" y="100" text-anchor="middle"><?= (int)$s0['pct'] ?>%</text>
            <?php elseif ($n === 2):
                $r0 = round(44 + min(15, ($active[0]['pct'] / 100) * 18), 1);
                $r1 = round(32 + min(14, ($active[1]['pct'] / 100) * 20), 1);
            ?>
                <circle class="hrd-venn-circle is-<?= h($active[0]['tone']) ?>" cx="164" cy="94" r="<?= h((string)$r0) ?>" />
                <circle class="hrd-venn-circle is-<?= h($active[1]['tone']) ?>" cx="102" cy="102" r="<?= h((string)$r1) ?>" />
                <text class="hrd-venn-pct is-<?= h($active[0]['tone']) ?> is-lg" x="164" y="102" text-anchor="middle"><?= (int)$active[0]['pct'] ?>%</text>
                <text class="hrd-venn-pct is-<?= h($active[1]['tone']) ?> is-md" x="102" y="108" text-anchor="middle"><?= (int)$active[1]['pct'] ?>%</text>
            <?php else:
                // 3 calibrated overlapping circles (right-center primary, bottom-left secondary, top-left tertiary).
                $r0 = round(44 + min(15, ($active[0]['pct'] / 100) * 18), 1);
                $r1 = round(31 + min(11, ($active[1]['pct'] / 100) * 24), 1);
                $r2 = round(24 + min(10, ($active[2]['pct'] / 100) * 24), 1);
            ?>
                <circle class="hrd-venn-circle is-<?= h($active[0]['tone']) ?>" cx="168" cy="98" r="<?= h((string)$r0) ?>" />
                <circle class="hrd-venn-circle is-<?= h($active[1]['tone']) ?>" cx="99" cy="116" r="<?= h((string)$r1) ?>" />
                <circle class="hrd-venn-circle is-<?= h($active[2]['tone']) ?>" cx="115" cy="54" r="<?= h((string)$r2) ?>" />
                <text class="hrd-venn-pct is-<?= h($active[0]['tone']) ?> is-lg" x="168" y="105" text-anchor="middle"><?= (int)$active[0]['pct'] ?>%</text>
                <text class="hrd-venn-pct is-<?= h($active[1]['tone']) ?> is-md" x="99" y="122" text-anchor="middle"><?= (int)$active[1]['pct'] ?>%</text>
                <text class="hrd-venn-pct is-<?= h($active[2]['tone']) ?> is-sm" x="115" y="59" text-anchor="middle"><?= (int)$active[2]['pct'] ?>%</text>
            <?php endif; ?>
        </svg>
        <?php
    }
}

if (!function_exists('hrd_render_lollipop')) {
    /**
     * Render a vertical lollipop / stem-dot trend chart with glowing caps and a top summary badge.
     *
     * @param array<int,array{label:string,score:float,tone:string,title:string}> $pins
     */
    function hrd_render_lollipop(array $pins, string $topBadge, string $badgeTone, string $ariaLabel): void
    {
        $count = max(1, count($pins));
        $maxScore = max(1.0, ...array_map(static fn(array $p): float => (float)$p['score'], $pins));
        $left = 20.0;
        $right = 240.0;
        $slot = $count === 1 ? 0.0 : ($right - $left) / ($count - 1);
        $baseY = 92.0;
        $topY = 38.0;
        $pillW = max(62.0, strlen($topBadge) * 6.2 + 16.0);
        $pillX = round((260.0 - $pillW) / 2, 1);
        ?>
        <svg class="hrd-lolli-svg" viewBox="0 0 260 116" role="img" aria-label="<?= h($ariaLabel) ?>">
            <?php if ($topBadge !== ''): ?>
                <rect class="hrd-lolli-badge is-<?= h($badgeTone) ?>" x="<?= h((string)$pillX) ?>" y="4" width="<?= h((string)$pillW) ?>" height="20" rx="10" />
                <text class="hrd-lolli-badge-txt is-<?= h($badgeTone) ?>" x="130" y="17.5" text-anchor="middle"><?= h($topBadge) ?></text>
            <?php endif; ?>
            <line class="hrd-gridline is-base" x1="12" y1="92" x2="248" y2="92" />
            <?php foreach ($pins as $i => $pin):
                $cx = $count === 1 ? 130.0 : round($left + $i * $slot, 1);
                $ratio = max(0.0, min(1.0, (float)$pin['score'] / $maxScore));
                $cy = (float)$pin['score'] <= 0.0 ? 78.0 : round($baseY - 16.0 - $ratio * ($baseY - $topY - 16.0), 1);
                $tone = (string)($pin['tone'] ?? 'blue');
            ?>
                <line class="hrd-lolli-stem" x1="<?= h((string)$cx) ?>" y1="92" x2="<?= h((string)$cx) ?>" y2="<?= h((string)$cy) ?>" />
                <circle class="hrd-lolli-halo is-<?= h($tone) ?>" cx="<?= h((string)$cx) ?>" cy="<?= h((string)$cy) ?>" r="9.5" />
                <circle class="hrd-lolli-dot is-<?= h($tone) ?>" cx="<?= h((string)$cx) ?>" cy="<?= h((string)$cy) ?>" r="4.8">
                    <title><?= h($pin['title']) ?></title>
                </circle>
                <text class="hrd-lolli-lbl" x="<?= h((string)$cx) ?>" y="108" text-anchor="middle"><?= h($pin['label']) ?></text>
            <?php endforeach; ?>
        </svg>
        <?php
    }
}
?>

<?php if ($page === 'clinic'): ?>
    <?php
    // --- Compute 100% real clinical, APE, and queue metrics for the Clinic Operations Dashboard ---
    $monthStart = new DateTimeImmutable($from);
    $monthLabel = $monthStart->format('F Y');
    $shortMonth = $monthStart->format('M Y');
    $previousMonth = $monthStart->modify('-1 month')->format('Y-m');
    $nextMonth = substr($before, 0, 7);
    $today = date('Y-m-d');
    $daysInMonth = (int)$monthStart->format('t');
    $firstWeekday = (int)$monthStart->format('N');

    $dailyVisits = array_fill(1, $daysInMonth, 0);
    foreach ($clinicVisitCounts as $item) {
        $dailyVisits[(int)substr($item['visit_date'], 8, 2)] = (int)$item['count'];
    }
    $visitPeriods = array_chunk($dailyVisits, 7, true);

    // Real APE population breakdown (Assessed vs. In Progress vs. Not Started)
    $rosterTotal = count($apeRoster);
    $apeInProgress = 0;
    foreach ($apeRoster as $empRow) {
        if ($empRow['assessed_at'] === null && (!empty($empRow['profile_received_at']) || (int)($empRow['labs_received'] ?? 0) > 0)) {
            $apeInProgress++;
        }
    }
    $apeNotStarted = max(0, $rosterTotal - $assessed - $apeInProgress);
    $apeDonePct = $rosterTotal > 0 ? (int)round(($assessed / $rosterTotal) * 100) : 0;
    $apeInProgPct = $rosterTotal > 0 ? (int)round(($apeInProgress / $rosterTotal) * 100) : 0;
    $apeNotStartPct = $rosterTotal > 0 ? max(0, 100 - $apeDonePct - $apeInProgPct) : 0;
    $apeActivePct = $rosterTotal > 0 ? (int)round((($assessed + $apeInProgress) / $rosterTotal) * 100) : 0;

    // Report review & paper compliance metrics
    $approvalRateClinic = $totalReportsClinic > 0 ? (int)round(($reviewedCount / $totalReportsClinic) * 100) : 0;
    $paperRateClinic = $paperTrackedClinic > 0 ? (int)round(($paperInClinic / $paperTrackedClinic) * 100) : 0;
    $paperPendingClinic = max(0, $paperTrackedClinic - $paperInClinic);

    // Build 12-month trailing capsule wave (real lab uploads + visits per month)
    $repByYm = [];
    foreach ($monthlyReportCounts ?? [] as $mr) {
        $repByYm[$mr['ym']] = (int)$mr['count'];
    }
    $visByYm = [];
    foreach ($monthlyVisitCounts ?? [] as $mv) {
        $visByYm[$mv['ym']] = (int)$mv['count'];
    }
    $clinicMonthBars = [];
    $peakMonthTotal = 0;
    $monthRaw = [];
    for ($mOff = 11; $mOff >= 0; $mOff--) {
        $dt = $monthStart->modify('-' . $mOff . ' months');
        $ymKey = $dt->format('Y-m');
        $val = ($repByYm[$ymKey] ?? 0) + ($visByYm[$ymKey] ?? 0);
        if ($val > $peakMonthTotal) {
            $peakMonthTotal = $val;
        }
        $monthRaw[] = ['ym' => $ymKey, 'label' => $dt->format('M'), 'val' => $val, 'is_curr' => $ymKey === $month];
    }
    foreach ($monthRaw as $idx => $mr) {
        $tone = $mr['val'] === 0 ? 'muted' : ($mr['is_curr'] ? 'gold' : ($mr['val'] === $peakMonthTotal && $peakMonthTotal > 0 ? 'blue' : 'dark'));
        $callout = '';
        if ($mr['val'] > 0 && ($mr['is_curr'] || ($mr['val'] === $peakMonthTotal && $idx === array_key_last(array_filter($monthRaw, static fn(array $x): bool => $x['val'] === $peakMonthTotal))))) {
            $callout = $mr['val'] . ($mr['val'] === 1 ? ' item' : ' items');
        }
        $clinicMonthBars[] = ['label' => $mr['label'], 'value' => $mr['val'], 'tone' => $tone, 'callout' => $callout];
    }

    // Tab 2: Selected-month weekly visit capsule bars
    $weeklyVisitBars = [];
    $weeklyVisitMax = max(1, ...array_map('array_sum', $visitPeriods));
    foreach ($visitPeriods as $wIdx => $days) {
        $sum = array_sum($days);
        $firstDay = array_key_first($days);
        $lastDay = array_key_last($days);
        $lbl = $monthStart->format('M') . ' ' . ($firstDay === $lastDay ? $firstDay : $firstDay . '–' . $lastDay);
        $tone = $sum === 0 ? 'muted' : ($sum === $weeklyVisitMax ? 'blue' : 'dark');
        $weeklyVisitBars[] = [
            'label' => $lbl,
            'value' => $sum,
            'tone' => $tone,
            'callout' => ($sum > 0 && $sum === $weeklyVisitMax) ? ($sum . ($sum === 1 ? ' visit' : ' visits')) : '',
        ];
    }

    // Tab 3: Pipeline totals capsule bars
    $pipelineBars = [
        ['label' => 'All reports', 'value' => $totalReportsClinic, 'tone' => 'dark', 'callout' => (string)$totalReportsClinic],
        ['label' => 'Needs review', 'value' => $pendingCount, 'tone' => $pendingCount > 0 ? 'gold' : 'muted', 'callout' => $pendingCount > 0 ? $pendingCount . ' queued' : ''],
        ['label' => 'Approved', 'value' => $reviewedCount, 'tone' => $reviewedCount > 0 ? 'mint' : 'muted', 'callout' => $reviewedCount > 0 ? (string)$reviewedCount : ''],
        ['label' => 'Paper in', 'value' => $paperInClinic, 'tone' => $paperInClinic > 0 ? 'blue' : 'muted', 'callout' => $paperInClinic > 0 ? (string)$paperInClinic : ''],
        ['label' => 'Month visits', 'value' => $monthVisits, 'tone' => $monthVisits > 0 ? 'dark' : 'muted', 'callout' => $monthVisits > 0 ? (string)$monthVisits : ''],
    ];

    // Overlapping proportional bubble data (Image 2 style) for 2026 APE population breakdown
    $clinicBubbleSlices = [
        ['label' => 'Not started', 'count' => $apeNotStarted, 'pct' => $apeNotStartPct, 'tone' => 'gold', 'meta' => $apeNotStartPct . '%', 'arrow' => '•'],
        ['label' => 'In progress', 'count' => $apeInProgress, 'pct' => $apeInProgPct, 'tone' => 'blue', 'meta' => $apeInProgPct . '%', 'arrow' => '↗'],
        ['label' => 'Assessed', 'count' => $assessed, 'pct' => $apeDonePct, 'tone' => 'mint', 'meta' => $apeDonePct . '%', 'arrow' => '↗'],
    ];

    // Lollipop pins by week of selected month
    $clinicPins = [];
    foreach ($visitPeriods as $wIdx => $days) {
        $sum = array_sum($days);
        $firstDay = array_key_first($days);
        $lastDay = array_key_last($days);
        $clinicPins[] = [
            'label' => 'W' . ($wIdx + 1),
            'score' => (float)$sum,
            'tone' => $sum > 0 ? ($sum === $weeklyVisitMax ? 'gold' : 'blue') : 'muted',
            'title' => $monthStart->format('M') . " {$firstDay}–{$lastDay}: {$sum} visits",
        ];
    }

    // Ring geometry for APE progress badge (r=28, circ ≈ 175.93)
    $miniRingCirc = 175.93;
    $clinicRingFill = round($miniRingCirc * ($apeDonePct / 100), 2);
    ?>

    <div class="hrd-dashboard">
        <!-- Editorial Split Dashboard Header (Gallery-clean Image 1 layout in DepEd Blue & Gold) -->
        <header class="hrd-header">
            <div class="hrd-title-wrap">
                <div class="hrd-title-row">
                    <h1 class="hrd-display-title">
                        <span class="hrd-title-light">Clinic Operations</span>
                        <span class="hrd-title-bold">Dashboard</span>
                    </h1>
                    <span class="hrd-emblem-stack" aria-hidden="true">
                        <span class="hrd-emblem-circle is-gold">
                            <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 12h4l2.2-5 3.6 10 2.4-5H21" />
                            </svg>
                        </span>
                        <span class="hrd-emblem-arrow">+</span>
                    </span>
                </div>
                <p class="hrd-subtitle">DepEd Regional Office I · Review lab submissions, monitor <?= $year ?> APE compliance, and record clinic visits.</p>
            </div>

            <div class="hrd-controls">
                <div class="hrd-pill-switcher" aria-label="Switch calendar month">
                    <?php if ($previousMonth >= '1900-01'): ?>
                        <a class="hrd-pill-nav" href="<?= h(url('clinic', ['month' => $previousMonth, 'year' => $year])) ?>" aria-label="Previous month">‹</a>
                    <?php endif; ?>
                    <span class="hrd-pill-current"><?php ui_icon('calendar', 'hrd-pill-ic'); ?> <?= h($shortMonth) ?></span>
                    <?php if ($nextMonth <= '2099-12'): ?>
                        <a class="hrd-pill-nav" href="<?= h(url('clinic', ['month' => $nextMonth, 'year' => $year])) ?>" aria-label="Next month">›</a>
                    <?php endif; ?>
                </div>
                <a class="hrd-pill-ghost" href="<?= h(url('intake')) ?>">Upload report</a>
                <a class="hrd-pill-cta" href="<?= h(url('visit_new')) ?>">
                    <span>Record visit</span>
                    <span class="hrd-cta-dot" aria-hidden="true">→</span>
                </a>
            </div>
        </header>

        <!-- ==================== ROW 1: 3-COLUMN GALLERY BENTO ==================== -->
        <div class="hrd-row-top">
            <!-- 1. Left Card: Matte-Obsidian Clinic Pulse Anchor (harmonized with Swiss MedTech palette) -->
            <section class="hrd-card hrd-wellness-card is-obsidian-clinic" aria-label="Clinic summary metrics">
                <div class="hrd-card-head">
                    <span class="hrd-dot-title"><i class="hrd-sq-dot is-gold"></i>Clinic Pulse</span>
                    <a class="hrd-micro-link" href="<?= h(url('employees')) ?>">Directory →</a>
                </div>
                <div class="hrd-hero-stat">
                    <strong class="hrd-hero-num numeric"><?= number_format($rosterTotal) ?></strong>
                    <span class="hrd-pill-delta is-gold"><?= $year ?> roster</span>
                </div>
                <p class="hrd-micro-caption">ACTIVE DEPED RO I EMPLOYEES</p>
                <div class="hrd-hairline"></div>
                <p class="hrd-micro-note">REAL-TIME TRIAGE &amp; LAB QUEUE</p>
                <div class="hrd-sub-split">
                    <a class="hrd-sub-kpi" href="<?= h(url('reports', ['status' => 'needs_review'])) ?>">
                        <div class="hrd-sub-kpi-top">
                            <strong class="numeric"><?= number_format($pendingCount) ?></strong>
                            <span class="hrd-micro-tag <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? 'Queue' : 'Clear' ?></span>
                        </div>
                        <small>Pending labs</small>
                    </a>
                    <a class="hrd-sub-kpi" href="<?= h(url('consults')) ?>">
                        <div class="hrd-sub-kpi-top">
                            <strong class="numeric"><?= number_format((int)($consultCounts['active'] ?? 0)) ?></strong>
                            <span class="hrd-micro-tag <?= ($consultCounts['urgent'] ?? 0) > 0 ? 'is-gold' : 'is-mint' ?>"><?= ($consultCounts['urgent'] ?? 0) > 0 ? $consultCounts['urgent'] . ' urgent' : 'Consults' ?></span>
                        </div>
                        <small>Open check-ins</small>
                    </a>
                </div>
            </section>

            <!-- 2. Center Wide Card: Pill-Capsule Clinic Analytics with Live Interactive Tabs -->
            <section class="hrd-card hrd-analytics-card" data-chart-tabs aria-label="Clinic workload analytics">
                <div class="hrd-analytics-top">
                    <div class="hrd-analytics-left">
                        <span class="hrd-dot-title"><i class="hrd-sq-dot is-blue"></i>Analytics</span>
                        <div class="hrd-analytics-kpis">
                            <div class="hrd-akpi">
                                <span class="hrd-akpi-lbl">Total Labs</span>
                                <strong class="numeric"><?= number_format($totalReportsClinic) ?></strong>
                                <span class="hrd-pill-delta <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? $pendingCount . ' pending' : 'All reviewed' ?></span>
                            </div>
                            <div class="hrd-akpi">
                                <span class="hrd-akpi-lbl">APE Active</span>
                                <strong class="numeric"><?= $apeActivePct ?>%</strong>
                                <span class="hrd-pill-delta is-mint">↗ <?= $assessed + $apeInProgress ?>/<?= $rosterTotal ?></span>
                            </div>
                        </div>
                    </div>
                    <a class="hrd-round-icon-btn" href="<?= h(url('summary')) ?>" aria-label="Open full reports and exports" title="Reports & exports">↗</a>
                </div>

                <!-- Interactive SVG Pill-Capsule Panels -->
                <div class="hrd-chart-stage">
                    <div data-chart-panel="monthly">
                        <?php hrd_render_capsule_wave($clinicMonthBars, '12-month combined lab report and clinic visit volume'); ?>
                    </div>
                    <div data-chart-panel="visits" hidden>
                        <?php hrd_render_capsule_wave($weeklyVisitBars, 'Weekly clinic visits recorded in ' . $monthLabel); ?>
                    </div>
                    <div data-chart-panel="pipeline" hidden>
                        <?php hrd_render_capsule_wave($pipelineBars, 'Clinic laboratory review pipeline counts'); ?>
                    </div>
                </div>

                <!-- Interactive Pill Filter Tabs (matches Image 1's bottom tab strip) -->
                <div class="hrd-tab-bar" role="tablist" aria-label="Switch clinic chart view">
                    <button type="button" class="hrd-tab is-active" role="tab" aria-selected="true" data-chart-tab="monthly">12-Month Activity</button>
                    <button type="button" class="hrd-tab" role="tab" aria-selected="false" data-chart-tab="visits">Monthly Visits</button>
                    <button type="button" class="hrd-tab" role="tab" aria-selected="false" data-chart-tab="pipeline">Report Pipeline</button>
                </div>
            </section>

            <!-- 3. Right Card: APE Progress + Action Checklist -->
            <section class="hrd-card hrd-progress-card" aria-label="Clinic priorities and APE progress">
                <div class="hrd-card-head">
                    <span class="hrd-dot-title"><i class="hrd-sq-dot is-gold"></i>APE Progress</span>
                    <a class="hrd-dots-btn" href="<?= h(url('ape', ['year' => $year])) ?>" aria-label="Open APE roster">•••</a>
                </div>

                <div class="hrd-prog-banner">
                    <div class="hrd-mini-ring-wrap">
                        <svg class="hrd-mini-ring" viewBox="0 0 72 72" width="66" height="66" aria-hidden="true">
                            <circle class="hrd-ring-track" cx="36" cy="36" r="28" fill="none" stroke-width="7" />
                            <?php if ($clinicRingFill > 0): ?>
                                <circle class="hrd-ring-fill is-blue" cx="36" cy="36" r="28" fill="none" stroke-width="7"
                                        stroke-linecap="round"
                                        stroke-dasharray="<?= h($clinicRingFill . ' ' . $miniRingCirc) ?>"
                                        transform="rotate(-90 36 36)" />
                            <?php endif; ?>
                        </svg>
                        <span class="hrd-mini-ring-pct numeric"><?= $apeDonePct ?>%</span>
                    </div>
                    <div class="hrd-prog-copy">
                        <div class="hrd-prog-numline">
                            <small>Assessed</small>
                            <strong class="numeric"><?= number_format($assessed) ?><span class="hrd-prog-denom">/<?= number_format($rosterTotal) ?></span></strong>
                        </div>
                        <div class="hrd-chip-row">
                            <span class="hrd-soft-chip"><?= $year ?> APE</span>
                            <span class="hrd-soft-chip">Clinic</span>
                        </div>
                    </div>
                </div>

                <div class="hrd-check-head">
                    <span class="hrd-dot-title"><i class="hrd-sq-dot is-mint"></i>Clinic Checklist</span>
                </div>
                <ul class="hrd-checklist">
                    <li>
                        <a href="<?= h(url('consults')) ?>" class="hrd-check-row <?= ($consultCounts['active'] ?? 0) > 0 ? 'is-focus' : 'is-done' ?>">
                            <span class="hrd-check-circle <?= ($consultCounts['active'] ?? 0) === 0 ? 'is-checked' : '' ?>"><?= ($consultCounts['active'] ?? 0) === 0 ? '✓' : '' ?></span>
                            <span class="hrd-check-label">Online consultations</span>
                            <span class="hrd-check-meta <?= ($consultCounts['urgent'] ?? 0) > 0 ? 'is-gold' : (($consultCounts['active'] ?? 0) > 0 ? 'is-blue' : 'is-mint') ?>">
                                <?= ($consultCounts['urgent'] ?? 0) > 0 ? $consultCounts['urgent'] . ' urgent' : (($consultCounts['active'] ?? 0) > 0 ? $consultCounts['active'] . ' open' : 'Clear') ?>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= h(url('reports', ['status' => 'needs_review'])) ?>" class="hrd-check-row <?= $pendingCount > 0 ? 'is-focus' : 'is-done' ?>">
                            <span class="hrd-check-circle <?= $pendingCount === 0 ? 'is-checked' : '' ?>"><?= $pendingCount === 0 ? '✓' : '' ?></span>
                            <span class="hrd-check-label">Review pending labs</span>
                            <span class="hrd-check-meta <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? $pendingCount . ' queued' : 'Clear' ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= h(url('ape', ['year' => $year])) ?>" class="hrd-check-row <?= $apeInProgress > 0 ? 'is-focus' : '' ?>">
                            <span class="hrd-check-circle <?= $assessed === $rosterTotal && $rosterTotal > 0 ? 'is-checked' : '' ?>"><?= ($assessed === $rosterTotal && $rosterTotal > 0) ? '✓' : '' ?></span>
                            <span class="hrd-check-label">In-progress APEs</span>
                            <span class="hrd-check-meta is-blue"><?= $apeInProgress ?> active</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= h(url('visits', ['month' => $month])) ?>" class="hrd-check-row">
                            <span class="hrd-check-circle <?= $monthVisits > 0 ? 'is-checked' : '' ?>"><?= $monthVisits > 0 ? '✓' : '' ?></span>
                            <span class="hrd-check-label">Monthly visit log</span>
                            <span class="hrd-check-meta"><?= $monthVisits ?> logged ↗</span>
                        </a>
                    </li>
                </ul>
            </section>
        </div>

        <!-- ==================== ROW 2: BUBBLE BREAKDOWN + CLINIC CALENDAR + LOLLIPOP VITALS ==================== -->
        <div class="hrd-row-bottom">
            <!-- 4. Overlapping Translucent Proportional Bubble Chart (Direct from Image 2!) -->
            <section class="hrd-card hrd-bubble-card" aria-label="<?= $year ?> APE employee status breakdown">
                <div class="hrd-bubble-head">
                    <div>
                        <p class="hrd-bubble-kicker"><?= $year ?> APE Population</p>
                        <div class="hrd-bubble-stat">
                            <strong class="numeric"><?= number_format($rosterTotal) ?> staff</strong>
                            <span class="hrd-pill-delta is-mint"><?= $apeActivePct ?>% active</span>
                        </div>
                    </div>
                    <a class="hrd-outline-btn" href="<?= h(url('ape', ['year' => $year])) ?>">Details</a>
                </div>

                <?php hrd_render_bubble_venn($clinicBubbleSlices, $year . ' Annual Physical Exam population breakdown'); ?>

                <ul class="hrd-bubble-legend">
                    <?php foreach ($clinicBubbleSlices as $sl): ?>
                        <li>
                            <span class="hrd-bl-name"><i class="hrd-bl-dot is-<?= h($sl['tone']) ?>"></i><?= h($sl['label']) ?></span>
                            <span class="hrd-bl-right">
                                <strong class="numeric"><?= number_format($sl['count']) ?></strong>
                                <span class="hrd-bl-sep" aria-hidden="true">·</span>
                                <span class="hrd-bl-trend is-<?= h($sl['tone']) ?>"><?= h($sl['arrow'] . ' ' . $sl['meta']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

            <!-- 5. Upgraded Gallery-Clean Clinic Calendar -->
            <section class="hrd-card hrd-calendar-card" aria-labelledby="clinic-calendar-title">
                <div class="hrd-card-head">
                    <span class="hrd-dot-title" id="clinic-calendar-title"><i class="hrd-sq-dot is-blue"></i>Clinic Calendar</span>
                    <a class="hrd-micro-link" href="<?= h(url('visits', ['month' => $month])) ?>">View register</a>
                </div>
                <div class="overview-calendar-controls">
                    <?php if ($previousMonth >= '1900-01'): ?>
                        <a href="<?= h(url('clinic', ['month' => $previousMonth, 'year' => $year])) ?>" class="overview-calendar-arrow" aria-label="Previous month"><?php ui_icon('chevron-left'); ?></a>
                    <?php endif; ?>
                    <strong><?= h($monthLabel) ?></strong>
                    <?php if ($nextMonth <= '2099-12'): ?>
                        <a href="<?= h(url('clinic', ['month' => $nextMonth, 'year' => $year])) ?>" class="overview-calendar-arrow" aria-label="Next month"><?php ui_icon('chevron-right'); ?></a>
                    <?php endif; ?>
                </div>
                <div class="overview-weekdays" aria-hidden="true">
                    <?php foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $weekday): ?><span><?= h($weekday) ?></span><?php endforeach; ?>
                </div>
                <ol class="overview-calendar-days" aria-label="<?= h($monthLabel . ' clinic visits by date') ?>">
                    <?php for ($slot = 1; $slot < $firstWeekday; $slot++): ?><li aria-hidden="true"></li><?php endfor; ?>
                    <?php foreach ($dailyVisits as $day => $count):
                        $calendarDate = $month . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
                    ?>
                        <li><time datetime="<?= h($calendarDate) ?>"<?= $calendarDate === $today ? ' aria-current="date"' : '' ?> class="<?= $count ? 'has-visits' : '' ?>">
                            <?= $day ?><?php if ($count): ?><span class="sr-only">, <?= number_format($count) ?> <?= $count === 1 ? 'recorded visit' : 'recorded visits' ?></span><?php endif; ?>
                        </time></li>
                    <?php endforeach; ?>
                </ol>
                <p class="overview-calendar-legend">One or more clinic visits recorded</p>
            </section>

            <!-- 6. Right Card: Lollipop Visit Pin Chart + 2 Recessed Metric Tiles -->
            <section class="hrd-card hrd-vitals-card" aria-label="Monthly visit pins and clinic completion rates">
                <div class="hrd-card-head">
                    <span class="hrd-dot-title"><i class="hrd-sq-dot is-mint"></i>Visit Rhythm</span>
                    <span class="hrd-pill-delta is-blue"><?= h($shortMonth) ?></span>
                </div>

                <?php hrd_render_lollipop(
                    $clinicPins,
                    $monthVisits . ($monthVisits === 1 ? ' visit' : ' visits'),
                    $monthVisits > 0 ? 'blue' : 'muted',
                    'Weekly visit distribution for ' . $monthLabel
                ); ?>

                <div class="hrd-vital-tiles">
                    <a class="hrd-vital-tile" href="<?= h(url('reports', ['status' => 'reviewed'])) ?>">
                        <span class="hrd-vt-label">Lab Approval</span>
                        <strong class="hrd-vt-val numeric"><?= $approvalRateClinic ?><span>%</span></strong>
                        <small><?= $reviewedCount ?> of <?= $totalReportsClinic ?> reviewed</small>
                    </a>
                    <a class="hrd-vital-tile" href="<?= h(url('reports')) ?>">
                        <span class="hrd-vt-label">Paper Originals</span>
                        <strong class="hrd-vt-val numeric"><?= $paperRateClinic ?><span>%</span></strong>
                        <small><?= $paperInClinic ?> of <?= $paperTrackedClinic ?> filed</small>
                    </a>
                </div>
            </section>
        </div>

        <!-- ==================== ROW 3: LAB REPORTS AWAITING REVIEW QUEUE ==================== -->
        <section class="hrd-card hrd-table-wrap">
            <div class="panel-title">
                <div>
                    <h2>Lab reports awaiting review</h2>
                    <small>Compare the original scan and confirm extracted fields before approval.</small>
                </div>
                <a class="hrd-outline-btn" href="<?= h(url('reports', ['status' => 'needs_review'])) ?>">Open queue</a>
            </div>
            <?php reports_table(array_slice($reports, 0, 8), true); ?>
        </section>
    </div>

<?php elseif ($page === 'accounts'): ?>
    <?php
    $linkedByEmp = [];
    foreach ($accounts as $accRow) {
        if (!empty($accRow['employee_id'])) {
            $linkedByEmp[(int)$accRow['employee_id']] = (int)$accRow['id'];
        }
    }
    foreach ($allLinkedMap ?? [] as $eId => $aId) {
        $linkedByEmp[(int)$eId] = (int)$aId;
    }
    $provDraft = is_array($_SESSION['ict_provision_draft'] ?? null) ? $_SESSION['ict_provision_draft'] : [];
    unset($_SESSION['ict_provision_draft']);
    $provCat = in_array($provDraft['employment_category'] ?? '', ['permanent', 'non_plantilla'], true)
        ? (string)$provDraft['employment_category'] : 'permanent';
    $provSub = isset(NON_PLANTILLA_SUBTYPES[$provDraft['non_plantilla_type'] ?? ''])
        ? (string)$provDraft['non_plantilla_type'] : 'cos';
    $provSex = isset(REGISTRATION_SEX_OPTIONS[$provDraft['sex'] ?? '']) ? (string)$provDraft['sex'] : '';
    $provRole = isset(ASSIGNABLE_ROLES[$provDraft['assigned_role'] ?? '']) ? (string)$provDraft['assigned_role'] : 'personnel';
    $provOffice = (string)($provDraft['office'] ?? '');
    $ictDomain = registration_email_domain($config);
    $catCounts = $accountCatCounts ?? ['all' => count($accounts), 'permanent' => 0, 'non_plantilla' => 0, 'cos' => 0, 'jo' => 0];
    $curCat = $selectedEmpCat ?? 'all';
    $ictOfficeGroups = [
        'Administrative Division' => [
            'Administrative Division', 'Admin – Asset Management', 'Admin – Cash Section',
            'Admin – General Services Unit', 'Admin – Payroll Services Unit',
            'Admin – Procurement Unit', 'Admin – Records Section',
        ],
        'Office of the Regional Director (ORD)' => [
            'Office of the Regional Director', 'Office of the Assistant Regional Director',
            'ORD – ICT Unit', 'ORD – Legal Unit', 'ORD – Public Affairs Unit (PAU)',
        ],
        'Curriculum & Learning (CLMD)' => [
            'Curriculum & Learning Management Division (CLMD)',
            'CLMD – Learning Resource Management Section (LRMS)',
            'CLMD – National Educations Academy of the Philippines (NEAP-R1)',
        ],
        'Functional Divisions' => [
            'Education Support Services Division (ESSD)', 'Field Technical Assistance Division (FTAD)',
            'Finance Division', 'Human Resources Development Division (HRDD)',
            'Policy Planning and Research Division (PPRD)', 'Quality Assurance Division (QAD)',
        ],
    ];
    ?>
    <div class="page-heading">
        <div>
            <h1>ICT Employee Account Directory</h1>
            <p>Provision official DepEd Regional Office I email accounts, categorize employees as <strong>Permanent</strong> or <strong>Non-Plantilla (COS / JO)</strong>, issue general initial passwords, and assign workspace roles. ICT has zero access to clinical records.</p>
        </div>
    </div>

    <!-- 4-Card ICT Employment Classification KPI Strip -->
    <div class="consult-kpi-strip ict-kpi-strip" role="region" aria-label="Account directory summary">
        <a class="consult-kpi is-obsidian<?= $curCat === 'all' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['q' => $search]))) ?>">
            <span class="consult-kpi-kicker">Total Provisioned</span>
            <strong class="numeric"><?= (int)$catCounts['all'] ?></strong>
            <small>All DepEd portal accounts</small>
        </a>
        <a class="consult-kpi is-gold-card<?= $curCat === 'permanent' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['emp_cat' => 'permanent', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>Permanent</span>
            <strong class="numeric"><?= (int)$catCounts['permanent'] ?></strong>
            <small>Plantilla DepEd personnel</small>
        </a>
        <a class="consult-kpi<?= $curCat === 'cos' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['emp_cat' => 'cos', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>Non-Plantilla · COS</span>
            <strong class="numeric"><?= (int)$catCounts['cos'] ?></strong>
            <small>Contract of Service</small>
        </a>
        <a class="consult-kpi<?= $curCat === 'jo' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['emp_cat' => 'jo', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-wait"></i>Non-Plantilla · JO</span>
            <strong class="numeric"><?= (int)$catCounts['jo'] ?></strong>
            <small>Job Order personnel</small>
        </a>
    </div>

    <!-- Add DepEd Employee Email Provisioning Card -->
    <section class="card panel ict-provision-card" id="provision-account">
        <div class="ict-prov-head">
            <div>
                <span class="diag-kicker"><?php ui_icon('account', 'diag-kicker-icon'); ?><span>ICT Provisioning Console</span></span>
                <h2>Add DepEd Employee Email</h2>
                <p>Register an official <code>@<?= h($ictDomain) ?></code> email with a general initial password. The employee will be prompted to change it to a personal password immediately upon signing in.</p>
            </div>
        </div>

        <form method="post" class="ict-prov-form" data-once-form>
            <?= form_action('ict_provision_account') ?>

            <div class="ict-prov-row-3">
                <label>First name (ALL CAPS)
                    <input type="text" name="first_name" maxlength="60" autocapitalize="characters" data-force-uppercase required value="<?= h($provDraft['first_name'] ?? '') ?>">
                </label>
                <label>Middle name (optional)
                    <input type="text" name="middle_name" maxlength="60" autocapitalize="characters" placeholder="OPTIONAL" data-force-uppercase value="<?= h($provDraft['middle_name'] ?? '') ?>">
                </label>
                <label>Last name (ALL CAPS)
                    <input type="text" name="last_name" maxlength="60" autocapitalize="characters" data-force-uppercase required value="<?= h($provDraft['last_name'] ?? '') ?>">
                </label>
            </div>

            <div class="ict-prov-row-2">
                <label>DepEd Email Address
                    <div class="ict-email-split">
                        <input type="text" name="email_local" maxlength="140" placeholder="DepEd email username"
                               data-email-local-input data-email-domain="<?= h($ictDomain) ?>"
                               value="<?= h($provDraft['email_local'] ?? '') ?>" required>
                        <span class="ict-email-suffix">@<?= h($ictDomain) ?></span>
                    </div>
                </label>
                <div class="ict-prov-subpair">
                    <label>Sex
                        <select name="sex" required>
                            <option value="">Select sex</option>
                            <?php foreach (REGISTRATION_SEX_OPTIONS as $sVal => $sLbl): ?>
                                <option value="<?= h($sVal) ?>" <?= $provSex === $sVal ? 'selected' : '' ?>><?= h($sLbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Employee ID (optional)
                        <input type="text" name="employee_no" maxlength="24" placeholder="Auto-generated if blank"
                               autocapitalize="characters" data-force-uppercase value="<?= h($provDraft['employee_no'] ?? '') ?>">
                    </label>
                </div>
            </div>

            <!-- Employment Classification: PERMANENT vs NON-PLANTILLA -> COS / JO Dropdown -->
            <div class="ict-emp-class-box" data-emp-cat-scope>
                <div class="ict-emp-class-main">
                    <span class="ict-emp-class-label">Employment Classification</span>
                    <div class="ict-cat-toggle" role="radiogroup" aria-label="Employment classification">
                        <label class="ict-cat-opt<?= $provCat === 'permanent' ? ' is-active' : '' ?>" data-emp-cat-opt>
                            <input type="radio" name="employment_category" value="permanent" <?= $provCat === 'permanent' ? 'checked' : '' ?> required>
                            <span class="ict-cat-dot is-perm" aria-hidden="true"></span>
                            <span><strong>PERMANENT</strong><small>Plantilla position</small></span>
                        </label>
                        <label class="ict-cat-opt<?= $provCat === 'non_plantilla' ? ' is-active' : '' ?>" data-emp-cat-opt>
                            <input type="radio" name="employment_category" value="non_plantilla" <?= $provCat === 'non_plantilla' ? 'checked' : '' ?> required>
                            <span class="ict-cat-dot is-nonp" aria-hidden="true"></span>
                            <span><strong>NON-PLANTILLA</strong><small>COS or Job Order</small></span>
                        </label>
                    </div>
                </div>
                <label class="ict-nonp-dropdown-wrap" data-non-plantilla-wrap <?= $provCat === 'non_plantilla' ? '' : 'hidden' ?>>
                    <span>Non-Plantilla Type</span>
                    <select name="non_plantilla_type" data-non-plantilla-select <?= $provCat === 'non_plantilla' ? 'required' : '' ?>>
                        <?php foreach (NON_PLANTILLA_SUBTYPES as $subKey => $subLabel): ?>
                            <option value="<?= h($subKey) ?>" <?= $provSub === $subKey ? 'selected' : '' ?>><?= h($subLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="ict-prov-row-3">
                <label>Designated Office (DepEd RO I)
                    <select name="office" required>
                        <option value="">Select designated office</option>
                        <?php foreach ($ictOfficeGroups as $gTitle => $gOffices): ?>
                            <optgroup label="<?= h($gTitle) ?>">
                                <?php foreach ($gOffices as $offName): ?>
                                    <option value="<?= h($offName) ?>" <?= $provOffice === $offName ? 'selected' : '' ?>><?= h($offName) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Assigned Workspace Access
                    <select name="assigned_role" required>
                        <?php foreach (ASSIGNABLE_ROLES as $rKey => $rLabel): ?>
                            <option value="<?= h($rKey) ?>" <?= $provRole === $rKey ? 'selected' : '' ?>><?= h($rLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>General Initial Password
                    <span class="sec-pw-wrap">
                        <input id="ict-initial-pw" type="text" name="initial_password" maxlength="128"
                               value="<?= h(DEFAULT_GENERAL_PASSWORD) ?>" required>
                    </span>
                    <small class="ict-pw-hint">Employee will see a "Change Now / Change Later" disclaimer on sign-in.</small>
                </label>
            </div>

            <div class="actions">
                <button type="submit" class="button primary diag-upload-cta">Add DepEd Account</button>
            </div>
        </form>
    </section>

    <!-- Directory Table with Employment Classification Filter Bar -->
    <div class="card">
        <div class="directory-search ict-dir-toolbar">
            <?php filter_field('accounts', $search, $curCat !== 'all' ? ['emp_cat' => $curCat] : [], 'Search name, email, office, or employee ID'); ?>
            <nav class="consult-filter-pills" aria-label="Filter by employment classification">
                <?php foreach ([
                    'all' => ['All', (int)$catCounts['all']],
                    'permanent' => ['Permanent', (int)$catCounts['permanent']],
                    'non_plantilla' => ['Non-Plantilla', (int)$catCounts['non_plantilla']],
                    'cos' => ['COS', (int)$catCounts['cos']],
                    'jo' => ['JO', (int)$catCounts['jo']],
                ] as $cKey => [$cLbl, $cNum]): ?>
                    <a class="consult-fpill<?= $curCat === $cKey ? ' is-active' : '' ?>"
                       href="<?= h(url('accounts', array_filter(['emp_cat' => $cKey === 'all' ? '' : $cKey, 'q' => $search]))) ?>">
                        <span><?= h($cLbl) ?></span>
                        <strong><?= $cNum ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Employee accounts and assigned privileges"><table><thead><tr><th>Account &amp; Password</th><th>Classification</th><th>Assigned workspace access</th><th>Linked employee</th><th>Controls</th></tr></thead>
        <tbody>
        <?php foreach ($accounts as $account):
            $isSelf = (int)$account['id'] === (int)$user['id'];
            $isEnabled = (bool)$account['enabled'];
            $curEmpId = (int)($account['employee_id'] ?? 0);
            $parsedEmp = $account['emp_parsed'] ?? parse_employment_status((string)($account['employment_status'] ?? ''));
            $hasPw = !empty($account['has_password']);
            $mustChg = !empty($account['must_change_password']);
        ?>
            <tr>
                <td>
                    <strong><?= h($account['display_name']) ?><?= $isSelf ? ' (You)' : '' ?></strong>
                    <small><?= h($account['email']) ?></small>
                    <?php if (!empty($account['employee_no']) || !empty($account['office'])): ?>
                        <small><?= h(trim(($account['employee_no'] ?: '') . ' · ' . ($account['office'] ?: ''), ' ·')) ?></small>
                    <?php endif; ?>
                    <div class="ict-row-badges">
                        <?php checkpoint($isEnabled, 'Active', 'Disabled'); ?>
                        <?php if ($mustChg): ?>
                            <span class="status needs_review">General password</span>
                        <?php elseif ($hasPw): ?>
                            <span class="status reviewed">Personal password</span>
                        <?php else: ?>
                            <span class="status neutral">6-digit code only</span>
                        <?php endif; ?>
                    </div>
                </td>
                <td>
                    <span class="emp-class-pill is-<?= h($parsedEmp['key']) ?>"><?= h($parsedEmp['badge']) ?></span>
                    <?php if ($curEmpId > 0): ?>
                        <form method="post" class="inline-access-form ict-emp-update-form" data-once-form>
                            <?= form_action('ict_update_employment', ['employee_id' => $curEmpId]) ?>
                            <select name="employment_choice" aria-label="Employment classification for <?= h($account['display_name']) ?>">
                                <option value="permanent" <?= $parsedEmp['key'] === 'permanent' ? 'selected' : '' ?>>Permanent</option>
                                <option value="cos" <?= $parsedEmp['key'] === 'cos' ? 'selected' : '' ?>>Non-Plantilla · COS</option>
                                <option value="jo" <?= $parsedEmp['key'] === 'jo' ? 'selected' : '' ?>>Non-Plantilla · JO</option>
                            </select>
                            <button type="submit" class="button secondary">Set</button>
                        </form>
                    <?php endif; ?>
                </td>
                <td>
                    <form method="post" class="inline-access-form" data-once-form>
                        <?= form_action('assign_access', ['account_id' => $account['id']]) ?>
                        <select name="assigned_role" aria-label="Assigned workspace access for <?= h($account['display_name']) ?>">
                            <?php foreach (ASSIGNABLE_ROLES as $rKey => $rLabel): ?>
                                <option value="<?= h($rKey) ?>" <?= $account['role'] === $rKey ? 'selected' : '' ?>><?= h($rLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="button secondary">Save</button>
                    </form>
                </td>
                <td>
                    <form method="post" class="inline-access-form" data-once-form>
                        <?= form_action('link_account_employee', ['account_id' => $account['id']]) ?>
                        <select name="employee_id" aria-label="Linked employee record for <?= h($account['display_name']) ?>">
                            <?php if ($account['role'] !== 'personnel'): ?>
                                <option value="0" <?= $curEmpId === 0 ? 'selected' : '' ?>>— Unlinked —</option>
                            <?php endif; ?>
                            <?php foreach ($employeeChoices ?? [] as $empOpt):
                                $optId = (int)$empOpt['id'];
                                $ownerAcc = $linkedByEmp[$optId] ?? 0;
                                if ($ownerAcc !== 0 && $ownerAcc !== (int)$account['id']) {
                                    continue;
                                }
                            ?>
                                <option value="<?= $optId ?>" <?= $curEmpId === $optId ? 'selected' : '' ?>>
                                    <?= h($empOpt['full_name'] . ' (' . $empOpt['employee_no'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="button secondary">Link</button>
                    </form>
                </td>
                <td>
                    <?php if (!$isSelf): ?>
                        <div class="ict-ctrl-stack">
                            <?php if ($isEnabled): ?>
                                <form method="post" data-once-form>
                                    <?= form_action('ict_reset_general_password', ['account_id' => $account['id']]) ?>
                                    <button type="submit" class="button secondary" title="Set password to <?= h(DEFAULT_GENERAL_PASSWORD) ?> and prompt change on next sign-in">Issue General PW</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" data-once-form>
                                <?= form_action('toggle_account_status', ['account_id' => $account['id'], 'enabled' => $isEnabled ? '0' : '1']) ?>
                                <button type="submit" class="button <?= $isEnabled ? 'secondary' : 'primary' ?>"><?= $isEnabled ? 'Disable' : 'Enable' ?></button>
                            </form>
                        </div>
                    <?php else: ?>
                        <small>Current session</small>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$accounts): ?><tr><td colspan="5" class="empty">No accounts match this filter.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>

<?php else: ?>
    <?php
    // --- Compute 100% real clinical, vital, laboratory, and APE data for the Spatial Health Interface ---
    $fullNameTrim = trim((string)$employee['full_name']);
    $nameParts = preg_split('/\s+/', $fullNameTrim) ?: ['DepEd'];
    $firstNameRaw = $nameParts[0] ?: 'there';
    $initials = strtoupper(substr($firstNameRaw, 0, 1) . (count($nameParts) > 1 ? substr((string)end($nameParts), 0, 1) : ''));
    $greetingName = registration_greeting_name($firstNameRaw, (string)($employee['sex'] ?? ''));

    // APE checklist milestones for the selected year
    $stepProfileDone = !empty($profile['profile_received_at']);
    $stepLabsDone = (int)($labCounts['received'] ?? 0) > 0;
    $stepAssessedDone = !empty($profile['assessed_at']);
    $apeStepsDone = (int)$stepProfileDone + (int)$stepLabsDone + (int)$stepAssessedDone;
    $apePct = (int)round(($apeStepsDone / 3) * 100);

    // Report & visit counts
    $totalReports = count($reports);
    $approvedReports = 0;
    $pendingReports = 0;
    $paperTracked = 0;
    $paperReceived = 0;
    foreach ($reports as $rep) {
        if ($rep['review_status'] === 'reviewed') {
            $approvedReports++;
        } else {
            $pendingReports++;
        }
        if (!empty($rep['storage_key'])) {
            $paperTracked++;
            if (!empty($rep['paper_received_at'])) {
                $paperReceived++;
            }
        }
    }
    $paperToSubmit = $paperTracked - $paperReceived;
    $visitCount = count($visitHistory ?? []);

    // Pull latest real vital signs from recorded clinic visits, falling back to APE profile
    $latestPulseVal = null;
    $latestPulseDate = '';
    $latestTempVal = null;
    $latestTempDate = '';
    $latestSpo2Val = null;
    $latestSpo2Date = '';
    $latestRespVal = null;
    $latestRespDate = '';
    foreach ($visitHistory ?? [] as $vh) {
        if ($latestPulseVal === null && !empty($vh['pulse'])) {
            $latestPulseVal = (int)$vh['pulse'];
            $latestPulseDate = display_date($vh['visit_date']);
        }
        if ($latestTempVal === null && !empty($vh['temperature'])) {
            $latestTempVal = number_format((float)$vh['temperature'], 1);
            $latestTempDate = display_date($vh['visit_date']);
        }
        if ($latestSpo2Val === null && !empty($vh['spo2'])) {
            $latestSpo2Val = (int)$vh['spo2'];
            $latestSpo2Date = display_date($vh['visit_date']);
        }
        if ($latestRespVal === null && !empty($vh['respiration'])) {
            $latestRespVal = (int)$vh['respiration'];
            $latestRespDate = display_date($vh['visit_date']);
        }
    }
    if ($latestPulseVal === null && !empty($profile['pulse'])) {
        $latestPulseVal = (int)$profile['pulse'];
        $latestPulseDate = $year . ' APE';
    }

    // Blood Pressure (clinic visit preferred, APE profile fallback)
    $latestBpText = '—';
    $latestBpDate = 'Not recorded';
    if (!empty($bp[0])) {
        $latestBpText = $bp[0]['systolic'] . '/' . $bp[0]['diastolic'];
        $latestBpDate = display_date($bp[0]['visit_date']);
    } elseif (!empty($profile['systolic']) && !empty($profile['diastolic'])) {
        $latestBpText = $profile['systolic'] . '/' . $profile['diastolic'];
        $latestBpDate = $year . ' APE';
    }

    // Anthropometrics & profile badges
    $bloodTypeBadge = trim((string)($profile['blood_type'] ?? '')) !== '' ? trim((string)$profile['blood_type']) : '—';
    $bmiValStr = '—';
    $anthropoBadge = 'Set profile';
    if (!empty($profile['height_m']) && !empty($profile['weight_kg']) && (float)$profile['height_m'] > 0) {
        $bmiValStr = number_format((float)$profile['weight_kg'] / ((float)$profile['height_m'] ** 2), 1);
        $anthropoBadge = number_format((float)$profile['height_m'], 2) . 'm / ' . number_format((float)$profile['weight_kg'], 0) . 'kg';
    } elseif (!empty($profile['height_m'])) {
        $anthropoBadge = number_format((float)$profile['height_m'], 2) . 'm';
    } elseif (!empty($profile['weight_kg'])) {
        $anthropoBadge = number_format((float)$profile['weight_kg'], 0) . 'kg';
    }

    // Count declared allergies / conditions & medications cleanly for the bottom rail counter strip
    $countCsvItems = static function (string $text): int {
        $t = trim($text);
        if ($t === '' || preg_match('/^(none|n\/a|na|no known|nil|-)$/i', $t)) {
            return 0;
        }
        $items = array_filter(array_map('trim', preg_split('/[,;\n]+/', $t) ?: []), static fn(string $s): bool => $s !== '');
        return count($items);
    };
    $allergyCount = $countCsvItems((string)($profile['allergies'] ?? ''));
    $medCondCount = $countCsvItems((string)($profile['medications'] ?? '')) + $countCsvItems((string)($profile['conditions_reported'] ?? ''));

    // Year tabs
    $currentYear = (int)date('Y');
    $yearTabs = array_values(array_unique([$currentYear, $currentYear - 1, $currentYear - 2]));
    if (!in_array($year, $yearTabs, true)) {
        $yearTabs[2] = $year;
    }
    rsort($yearTabs);

    // Map each verified finding to an anatomical system pin for interactive filtering
    $mapFindingSystem = static function (array $f): string {
        $k = strtolower((string)($f['metric_name'] ?? '') . ' ' . (string)($f['source_kind'] ?? ''));
        if (str_contains($k, 'blood pressure') || str_contains($k, 'visit_bp') || str_contains($k, 'pulse') || str_contains($k, 'heart')) {
            return 'cardio';
        }
        if (str_contains($k, 'hemoglobin') || str_contains($k, 'hematocrit') || str_contains($k, 'wbc') || str_contains($k, 'rbc') || str_contains($k, 'platelet') || str_contains($k, 'cbc')) {
            return 'hematology';
        }
        if (str_contains($k, 'oxygen') || str_contains($k, 'resp') || str_contains($k, 'chest') || str_contains($k, 'x-ray')) {
            return 'resp';
        }
        return 'metabolic';
    };

    $systemCounts = ['cardio' => 0, 'resp' => 0, 'metabolic' => 0, 'hematology' => 0];
    $annotatedFindings = [];
    foreach ($latestFindings ?? [] as $fItem) {
        $sys = $mapFindingSystem($fItem);
        $systemCounts[$sys]++;
        $fItem['system'] = $sys;
        $annotatedFindings[] = $fItem;
    }
    // Spotlight active-consultation or check-in-eligible findings first inside the matte obsidian focus card.
    usort($annotatedFindings, static function (array $a, array $b) use ($openConsultByFinding): int {
        $aScore = (isset($openConsultByFinding[$a['finding_key']]) ? 2 : 0) + (!empty($a['check_in_eligible']) ? 1 : 0);
        $bScore = (isset($openConsultByFinding[$b['finding_key']]) ? 2 : 0) + (!empty($b['check_in_eligible']) ? 1 : 0);
        return $bScore <=> $aScore;
    });
    if ($latestSpo2Val !== null || $latestRespVal !== null) {
        $systemCounts['resp'] = max(1, $systemCounts['resp']);
    }

    // Active consultations count
    $openConsultsCount = 0;
    foreach ($myConsultations ?? [] as $mc) {
        if (($mc['status'] ?? '') !== 'resolved') {
            $openConsultsCount++;
        }
    }

    // Build unified statistical comparison array for below-the-fold trend sparklines
    $statCards = [];
    if ($bp && $priorBp) {
        $bpChrono = [];
        foreach ($bp as $rowBp) {
            if (!isset($bpChrono[$rowBp['visit_date']]) && count($bpChrono) < 6) {
                $bpChrono[$rowBp['visit_date']] = $rowBp;
            }
        }
        $bpChrono = array_reverse(array_values($bpChrono));
        foreach (['systolic' => ['Systolic blood pressure', 'Systolic BP'], 'diastolic' => ['Diastolic blood pressure', 'Diastolic BP']] as $field => [$fullLbl, $shortLbl]) {
            $curV = (float)$bp[0][$field];
            $priV = (float)$priorBp[$field];
            $delta = $curV - $priV;
            $statCards[] = [
                'label' => $fullLbl, 'short' => $shortLbl, 'unit' => 'mmHg',
                'latest_val' => $curV, 'latest_display' => (string)$bp[0][$field],
                'latest_date' => display_date($bp[0]['visit_date']), 'latest_id' => null,
                'prior_val' => $priV, 'prior_display' => (string)$priorBp[$field],
                'prior_date' => display_date($priorBp['visit_date']), 'prior_id' => null,
                'delta' => $delta, 'pct' => $priV != 0.0 ? ($delta / abs($priV)) * 100.0 : 0.0,
                'series' => array_map(static fn(array $p): float => (float)$p[$field], $bpChrono),
            ];
        }
    }
    foreach ($trends as $trend) {
        $curV = (float)numeric_result((string)$trend['current']['result_value']);
        $priV = (float)numeric_result((string)$trend['prior']['result_value']);
        $delta = (float)$trend['delta'];
        $seriesVals = array_map(static fn(array $p): float => (float)$p['val'], $trend['series'] ?? []);
        if (count($seriesVals) < 2) {
            $seriesVals = [$priV, $curV];
        }
        $statCards[] = [
            'label' => $trend['name'], 'short' => $trend['name'], 'unit' => $trend['unit'],
            'latest_val' => $curV, 'latest_display' => (string)$trend['current']['result_value'],
            'latest_date' => display_date($trend['current']['report_date']), 'latest_id' => (int)$trend['current']['id'],
            'prior_val' => $priV, 'prior_display' => (string)$trend['prior']['result_value'],
            'prior_date' => display_date($trend['prior']['report_date']), 'prior_id' => (int)$trend['prior']['id'],
            'delta' => $delta, 'pct' => $priV != 0.0 ? ($delta / abs($priV)) * 100.0 : 0.0,
            'series' => $seriesVals,
        ];
    }
    $countUp = count(array_filter($statCards, static fn(array $c): bool => $c['delta'] > 0.0005));
    $countDown = count(array_filter($statCards, static fn(array $c): bool => $c['delta'] < -0.0005));
    $countFlat = count($statCards) - $countUp - $countDown;

    // Sex & short office metadata line for the left profile rail
    $sexOfficeLine = trim((($employee['sex'] ?? '') !== '' ? $employee['sex'] . ' · ' : '') . ($employee['office'] ?: 'DepEd RO I'));
    ?>

    <div class="sp-shell" data-spatial-stage>
        <!-- Mobile-First Compact Identity & Quick Action Header (visible <= 780px; desktop uses the left rail & center dock) -->
        <section class="sp-mobile-top" aria-label="Employee health summary and quick actions">
            <!-- Cohesive Obsidian Greeting & Live Pulse Card -->
            <div class="sp-mhero">
                <div class="sp-mhero-row">
                    <a class="sp-mhero-av" href="<?= h(url('security')) ?>" aria-label="Update profile photo and account settings">
                        <span class="sp-avatar<?= !empty($employeeAvatarUrl) ? ' has-photo' : '' ?>">
                            <?php if (!empty($employeeAvatarUrl)): ?>
                                <img class="avatar-img" src="<?= h($employeeAvatarUrl) ?>" alt="<?= h($fullNameTrim) ?>">
                            <?php else: ?>
                                <?= h($initials) ?>
                            <?php endif; ?>
                        </span>
                        <span class="sp-avatar-dot"></span>
                    </a>
                    <div class="sp-mhero-copy">
                        <p class="sp-mhero-greet">Hi, <?= h($greetingName) ?></p>
                        <p class="sp-mhero-office"><?= h($employee['office']) ?></p>
                    </div>
                    <a class="sp-mhero-ape" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <span>APE</span>
                        <strong><?= $apeStepsDone ?>/3</strong>
                    </a>
                </div>
                <div class="sp-mhero-stats">
                    <a class="sp-mstat" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <span><?= $latestBpText !== '—' ? 'Latest BP' : ($bloodTypeBadge !== '—' ? 'Blood Type' : 'Latest BP') ?></span>
                        <strong class="numeric"><?= h($latestBpText !== '—' ? $latestBpText : $bloodTypeBadge) ?></strong>
                        <small><?= h($latestBpText !== '—' ? 'mmHg' : ($bloodTypeBadge !== '—' ? 'Recorded' : 'Add in APE')) ?></small>
                    </a>
                    <a class="sp-mstat" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                        <span>Lab Files</span>
                        <strong class="numeric"><?= $totalReports ?></strong>
                        <small><?= $approvedReports ?> approved</small>
                    </a>
                    <a class="sp-mstat" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <span><?= $year ?> APE</span>
                        <strong class="numeric"><?= $apePct ?>%</strong>
                        <small><?= $apeStepsDone ?> of 3 done</small>
                    </a>
                </div>
            </div>

            <!-- 2x2 Tactile Diagnostic Quick-Launch Grid -->
            <div class="sp-mhub" aria-label="Diagnostic shortcuts">
                <a class="sp-mhub-tile" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                    <span class="sp-mhub-ic is-chem"><?php ui_icon('flask'); ?></span>
                    <span class="sp-mhub-txt">
                        <strong>Laboratory</strong>
                        <small>Chem · Hema · Lab</small>
                    </span>
                </a>
                <a class="sp-mhub-tile" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">
                    <span class="sp-mhub-ic is-hema"><?php ui_icon('ecg'); ?></span>
                    <span class="sp-mhub-txt">
                        <strong>ECG</strong>
                        <small>Tracings &amp; notes</small>
                    </span>
                </a>
                <a class="sp-mhub-tile" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">
                    <span class="sp-mhub-ic is-endo"><?php ui_icon('xray'); ?></span>
                    <span class="sp-mhub-txt">
                        <strong>X-Ray</strong>
                        <small>Films &amp; reading</small>
                    </span>
                </a>
                <a class="sp-mhub-tile" href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'results'])) ?>">
                    <span class="sp-mhub-ic is-urin"><?php ui_icon('visit'); ?></span>
                    <span class="sp-mhub-txt">
                        <strong>Treatment</strong>
                        <small>Visits &amp; guidance</small>
                    </span>
                </a>
            </div>
        </section>

        <!-- ==================== PRIMARY 3-COLUMN SPATIAL MEDTECH STAGE ==================== -->
        <div class="sp-grid">

            <!-- 1. LEFT MONOLITH: Sculpted Employee Profile & Live Vitals Rail -->
            <aside class="sp-rail" aria-label="Employee profile and vital signs">
                <div class="sp-profile-head">
                    <a class="sp-avatar-wrap" href="<?= h(url('security')) ?>" title="Update profile picture">
                        <span class="sp-avatar<?= !empty($employeeAvatarUrl) ? ' has-photo' : '' ?>">
                            <?php if (!empty($employeeAvatarUrl)): ?>
                                <img class="avatar-img" src="<?= h($employeeAvatarUrl) ?>" alt="<?= h($fullNameTrim) ?>">
                            <?php else: ?>
                                <?= h($initials) ?>
                            <?php endif; ?>
                        </span>
                        <span class="sp-avatar-dot"></span>
                    </a>
                    <div class="sp-identity">
                        <h1><?= h($fullNameTrim) ?></h1>
                        <p class="sp-meta-line"><?= h($sexOfficeLine) ?></p>
                        <div class="sp-id-pills">
                            <span class="sp-chip" title="Blood type"><?= h($bloodTypeBadge !== '—' ? $bloodTypeBadge : 'Blood —') ?></span>
                            <a class="sp-chip" href="<?= h(url('history')) ?>" title="Open Past medical history">History ↗</a>
                        </div>
                    </div>
                </div>

                <!-- Embedded Vitals Surface -->
                <div class="sp-vitals-card">
                    <div class="sp-vitals-head">
                        <h2>Vitals</h2>
                        <a class="sp-expand-btn" href="<?= h(url('profile', ['year' => $year])) ?>" aria-label="Update APE profile and vitals" title="Update vitals & APE profile">↗</a>
                    </div>

                    <!-- Top Full-Width Hero Vital: Heart beat / Pulse dot-matrix -->
                    <a class="sp-vital-hero" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <div class="sp-vh-top">
                            <span class="sp-v-lbl">Heart beat</span>
                            <span class="sp-v-date"><?= h($latestPulseDate !== '' ? $latestPulseDate : $year . ' APE') ?></span>
                        </div>
                        <div class="sp-vh-row">
                            <strong class="sp-v-big numeric"><?= h($latestPulseVal !== null ? (string)$latestPulseVal : '—') ?><span><?= $latestPulseVal !== null ? 'bpm' : '' ?></span></strong>
                            <!-- Minimal tactile dot-matrix pulse rhythm graphic -->
                            <svg class="sp-dot-matrix" viewBox="0 0 148 44" width="148" height="44" aria-hidden="true">
                                <circle cx="10" cy="24" r="3.5" class="sp-dm-dark" />
                                <circle cx="24" cy="18" r="5" class="sp-dm-dark" />
                                <circle cx="24" cy="31" r="2.6" class="sp-dm-muted" />
                                <circle cx="40" cy="24" r="4" class="sp-dm-dark" />
                                <circle cx="56" cy="13" r="6" class="sp-dm-gold" />
                                <circle cx="56" cy="28" r="3.2" class="sp-dm-dark" />
                                <circle cx="72" cy="22" r="4.8" class="sp-dm-dark" />
                                <circle cx="88" cy="16" r="3.4" class="sp-dm-muted" />
                                <circle cx="88" cy="29" r="5.2" class="sp-dm-dark" />
                                <circle cx="106" cy="22" r="4" class="sp-dm-dark" />
                                <circle cx="122" cy="13" r="6.2" class="sp-dm-gold" />
                                <circle cx="122" cy="30" r="3.4" class="sp-dm-dark" />
                                <circle cx="138" cy="23" r="4.2" class="sp-dm-muted" />
                            </svg>
                        </div>
                    </a>

                    <!-- 2x2 Tactile Vitals Grid (Pressure, Temperature, Oxygen, Respiratory) -->
                    <div class="sp-vital-grid">
                        <!-- Blood Pressure -->
                        <a class="sp-vtile" href="<?= h(url('profile', ['year' => $year])) ?>">
                            <span class="sp-v-lbl">Pressure</span>
                            <strong class="sp-v-val numeric"><?= h($latestBpText) ?></strong>
                            <svg class="sp-v-svg" viewBox="0 0 100 28" aria-hidden="true">
                                <path d="M2 20 Q24 12, 46 15 T98 11 L98 24 L2 24 Z" class="sp-wave-gold" />
                                <path d="M2 18 Q28 21, 56 17 T98 19 L98 25 L2 25 Z" class="sp-wave-dark" />
                            </svg>
                            <span class="sp-v-foot"><?= h($latestBpDate) ?></span>
                        </a>

                        <!-- Temperature / BMI fallback if no visit temperature -->
                        <a class="sp-vtile" href="<?= h(url('profile', ['year' => $year])) ?>">
                            <span class="sp-v-lbl"><?= $latestTempVal !== null ? 'Temperature' : 'BMI' ?></span>
                            <strong class="sp-v-val numeric"><?= h($latestTempVal !== null ? $latestTempVal . '°' : $bmiValStr) ?></strong>
                            <svg class="sp-v-svg" viewBox="0 0 100 28" aria-hidden="true">
                                <circle cx="12" cy="15" r="3.5" class="sp-dm-dark" />
                                <circle cx="31" cy="15" r="5" class="sp-dm-dark" />
                                <circle cx="54" cy="15" r="6.2" class="sp-dm-muted" />
                                <circle cx="80" cy="15" r="10" class="sp-dm-gold" />
                                <circle cx="80" cy="15" r="4" class="sp-dm-dark" />
                            </svg>
                            <span class="sp-v-foot"><?= h($latestTempVal !== null ? $latestTempDate : ($bmiValStr !== '—' ? 'kg/m² · ' . $year . ' APE' : 'Not recorded')) ?></span>
                        </a>

                        <!-- Oxygen SpO2 -->
                        <a class="sp-vtile" href="<?= h(url('profile', ['year' => $year])) ?>">
                            <span class="sp-v-lbl">Oxygen</span>
                            <strong class="sp-v-val numeric"><?= h($latestSpo2Val !== null ? $latestSpo2Val . '%' : '—') ?></strong>
                            <svg class="sp-v-svg" viewBox="0 0 100 28" aria-hidden="true">
                                <circle cx="16" cy="14" r="10.5" class="sp-dm-gold" />
                                <path d="M16 14 L16 3.5 A10.5 10.5 0 0 1 26.5 14 Z" class="sp-dm-dark" />
                                <circle cx="48" cy="14" r="10.5" class="sp-dm-muted" />
                                <path d="M48 14 L48 3.5 A10.5 10.5 0 1 1 38 17 Z" class="sp-dm-dark" />
                                <circle cx="80" cy="14" r="10.5" class="sp-dm-muted" />
                                <path d="M80 14 L80 3.5 A10.5 10.5 0 0 1 88 21 Z" class="sp-dm-dark" />
                            </svg>
                            <span class="sp-v-foot"><?= h($latestSpo2Val !== null ? $latestSpo2Date : 'SpO2') ?></span>
                        </a>

                        <!-- Respiratory Rate -->
                        <a class="sp-vtile" href="<?= h(url('profile', ['year' => $year])) ?>">
                            <span class="sp-v-lbl">Respiratory</span>
                            <strong class="sp-v-val numeric"><?= h($latestRespVal !== null ? (string)$latestRespVal : '—') ?></strong>
                            <svg class="sp-v-svg" viewBox="0 0 100 28" aria-hidden="true">
                                <rect x="4" y="19" width="18" height="8" rx="2.5" class="sp-dm-dark" />
                                <rect x="27" y="14" width="18" height="13" rx="2.5" class="sp-dm-dark" />
                                <rect x="50" y="9" width="18" height="18" rx="2.5" class="sp-dm-muted" />
                                <rect x="73" y="4" width="18" height="23" rx="2.5" class="sp-dm-gold" />
                            </svg>
                            <span class="sp-v-foot"><?= h($latestRespVal !== null ? $latestRespDate : 'Breaths/min') ?></span>
                        </a>
                    </div>
                </div>

                <!-- Bottom Rail Footer: Allergies & APE Counter Strip -->
                <a class="sp-rail-foot" href="<?= h(url('profile', ['year' => $year])) ?>">
                    <span class="sp-foot-title">Allergies &amp; APE</span>
                    <span class="sp-foot-badges">
                        <span class="sp-fbadge is-dark" title="<?= $allergyCount ?> declared allergies"><?= $allergyCount ?></span>
                        <span class="sp-fbadge is-light" title="<?= $apeStepsDone ?> of 3 APE steps completed"><?= $apeStepsDone ?>/3</span>
                    </span>
                </a>
            </aside>

            <!-- 2. CENTER ANATOMICAL CLINICAL STAGE -->
            <section class="sp-anatomy" aria-label="Interactive body systems overview">
                <!-- Floating vertical Year switcher capsule (top-left of studio) -->
                <nav class="sp-year-float" aria-label="Switch APE year">
                    <?php foreach ($yearTabs as $tabYear): ?>
                        <a class="sp-yr-btn <?= $tabYear === $year ? 'is-active' : '' ?>"
                           href="<?= h(url('health', ['year' => $tabYear])) ?>"><?= $tabYear ?></a>
                    <?php endforeach; ?>
                </nav>

                <!-- Seamless Sculpted Matte-Pearl 3D Anatomical Figure + Interactive Organ Pins -->
                <div class="sp-figure-stage">
                    <!-- Delicate architectural hairline curves visually linking anatomy pins to the stepped right stack -->
                    <svg class="sp-connectors" viewBox="0 0 220 520" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M22 152 C88 152, 118 112, 218 112" />
                        <path d="M12 222 C84 222, 120 278, 218 278" />
                        <path d="M36 286 C104 286, 132 424, 218 424" />
                    </svg>
                    <img class="sp-figure-img"
                         src="assets/anatomy-figure.jpg"
                         alt="Stylized anatomical overview for DepEd employee health systems">

                    <!-- Interactive Clinical Hotspot Pins -->
                    <button type="button" class="sp-pin sp-pin-resp" data-anatomy-pin="resp" aria-pressed="false" title="Respiratory & Vitals">
                        <span class="sp-pin-core">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 4v10M12 8c-3 0-6 2.5-6 7 0 2.5 1.5 4 3.5 4S12 17.5 12 15M12 8c3 0 6 2.5 6 7 0 2.5-1.5 4-3.5 4S12 17.5 12 15" />
                            </svg>
                        </span>
                        <?php if ($systemCounts['resp'] > 0): ?>
                            <span class="sp-pin-badge"><?= str_pad((string)$systemCounts['resp'], 2, '0', STR_PAD_LEFT) ?></span>
                        <?php endif; ?>
                        <span class="sr-only">Filter respiratory findings</span>
                    </button>

                    <button type="button" class="sp-pin sp-pin-cardio is-active" data-anatomy-pin="cardio" aria-pressed="true" title="Cardiovascular & Blood Pressure">
                        <span class="sp-pin-core">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20s-7-4.5-7-9.8A4.2 4.2 0 0 1 9.2 6c1.5 0 2.4.8 2.8 1.6.4-.8 1.3-1.6 2.8-1.6A4.2 4.2 0 0 1 19 10.2C19 15.5 12 20 12 20Z" />
                            </svg>
                        </span>
                        <?php if ($systemCounts['cardio'] > 0): ?>
                            <span class="sp-pin-badge"><?= str_pad((string)$systemCounts['cardio'], 2, '0', STR_PAD_LEFT) ?></span>
                        <?php endif; ?>
                        <span class="sr-only">Filter cardiovascular findings</span>
                    </button>

                    <button type="button" class="sp-pin sp-pin-metabolic" data-anatomy-pin="metabolic" aria-pressed="false" title="Metabolic & Lab Chemistry">
                        <span class="sp-pin-core">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 3h6M10 3v5.5L5.5 17a2.5 2.5 0 0 0 2.2 3.7h8.6a2.5 2.5 0 0 0 2.2-3.7L14 8.5V3" />
                            </svg>
                        </span>
                        <?php if ($systemCounts['metabolic'] > 0): ?>
                            <span class="sp-pin-badge"><?= str_pad((string)$systemCounts['metabolic'], 2, '0', STR_PAD_LEFT) ?></span>
                        <?php endif; ?>
                        <span class="sr-only">Filter metabolic and chemistry lab findings</span>
                    </button>

                    <button type="button" class="sp-pin sp-pin-heme" data-anatomy-pin="hematology" aria-pressed="false" title="Hematology & CBC">
                        <span class="sp-pin-core">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 3s6 6.8 6 11a6 6 0 1 1-12 0c0-4.2 6-11 6-11Z" />
                            </svg>
                        </span>
                        <?php if ($systemCounts['hematology'] > 0): ?>
                            <span class="sp-pin-badge"><?= str_pad((string)$systemCounts['hematology'], 2, '0', STR_PAD_LEFT) ?></span>
                        <?php endif; ?>
                        <span class="sr-only">Filter hematology findings</span>
                    </button>
                </div>

                <!-- Tappable Body-System Labels for Touchscreens (hidden on desktop where pins have hover tooltips) -->
                <div class="sp-mobile-systems" role="group" aria-label="Filter findings by body system">
                    <button type="button" class="sp-sys-chip is-active" data-anatomy-pin="cardio" aria-pressed="true">Heart<?= $systemCounts['cardio'] > 0 ? ' · ' . $systemCounts['cardio'] : '' ?></button>
                    <button type="button" class="sp-sys-chip" data-anatomy-pin="resp" aria-pressed="false">Lungs<?= $systemCounts['resp'] > 0 ? ' · ' . $systemCounts['resp'] : '' ?></button>
                    <button type="button" class="sp-sys-chip" data-anatomy-pin="metabolic" aria-pressed="false">Labs<?= $systemCounts['metabolic'] > 0 ? ' · ' . $systemCounts['metabolic'] : '' ?></button>
                    <button type="button" class="sp-sys-chip" data-anatomy-pin="hematology" aria-pressed="false">Blood<?= $systemCounts['hematology'] > 0 ? ' · ' . $systemCounts['hematology'] : '' ?></button>
                </div>

                <!-- Floating Studio Action Bar beneath figure -->
                <div class="sp-studio-dock">
                    <button type="button" class="sp-dock-reset" data-anatomy-reset hidden>Show all</button>
                    <a class="sp-dock-btn is-primary" href="<?= h(url('intake', ['year' => $year])) ?>">+ Upload lab</a>
                    <a class="sp-dock-btn" href="<?= h(url('profile', ['year' => $year])) ?>">APE profile</a>
                </div>
            </section>

            <!-- 3. RIGHT EDITORIAL STEPPED CARDS STAGE (Findings | Timeline | Visits) -->
            <section class="sp-right" data-chart-tabs aria-label="Findings, lab timeline, and clinic visits">
                <!-- Signature Segmented Pill Switcher -->
                <div class="sp-tabs" role="tablist" aria-label="Switch health record stack">
                    <button type="button" class="sp-tab is-active" role="tab" aria-selected="true" data-chart-tab="findings">
                        <?= $annotatedFindings ? 'Findings' : 'APE Plan' ?>
                    </button>
                    <button type="button" class="sp-tab" role="tab" aria-selected="false" data-chart-tab="timeline">
                        Timeline
                    </button>
                    <button type="button" class="sp-tab" role="tab" aria-selected="false" data-chart-tab="visits">
                        Visits<?= $openConsultsCount > 0 ? ' · ' . $openConsultsCount : '' ?>
                    </button>
                </div>

                <!-- TAB 1: STEPPED CLINICAL FINDINGS (or 3-Step APE Onboarding for New Employees) -->
                <div class="sp-stack" id="clinical-findings" data-chart-panel="findings">
                    <?php if ($annotatedFindings): ?>
                        <?php foreach ($annotatedFindings as $idx => $fItem):
                            $activeConsult = $openConsultByFinding[$fItem['finding_key']] ?? null;
                            $tierClass = $idx === 0 ? 'is-obsidian' : ($idx === 1 ? 'is-slate' : 'is-porcelain');
                            $stepIndent = 'sp-step-' . min(3, $idx);
                            $measuredTxt = $fItem['measured_at'] ? date('d M Y', strtotime($fItem['measured_at'])) : 'Date missing';
                            $rawRange = trim((string)$fItem['applicable_range']);
                            $rawReason = trim((string)$fItem['comparison_reason']);
                            $isPolicyPending = stripos($rawRange, 'pending clinic sign-off') !== false
                                || stripos($rawReason, 'pending clinic sign-off') !== false;
                            $cleanRange = stripos($rawRange, 'pending clinic sign-off') !== false ? '' : $rawRange;
                            if ($isPolicyPending && stripos($rawReason, 'No printed reference range') !== false) {
                                $cleanSub = 'No printed reference range on file · For clinic review.';
                            } elseif ($isPolicyPending) {
                                $cleanSub = 'For clinic nurse or doctor verification.';
                            } else {
                                $cleanSub = $rawReason !== '' ? $rawReason : 'Within recorded reference range.';
                            }
                        ?>
                            <article class="sp-card <?= $tierClass ?> <?= $stepIndent ?>" data-finding-system="<?= h($fItem['system']) ?>">
                                <div class="sp-card-top">
                                    <span class="sp-card-dot <?= $fItem['check_in_eligible'] ? 'is-gold' : '' ?>" aria-hidden="true"></span>
                                    <span class="sp-card-badge"><?= h($fItem['comparison_label']) ?></span>
                                    <time class="sp-card-date numeric"><?= h($measuredTxt) ?></time>
                                </div>

                                <div class="sp-card-body">
                                    <h3 class="sp-card-title"><?= h($fItem['metric_name']) ?></h3>
                                    <p class="sp-card-val numeric">
                                        <strong><?= h(trim($fItem['value_raw'] . ' ' . $fItem['unit'])) ?></strong>
                                        <?php if ($cleanRange !== ''): ?>
                                            <span>Ref <?= h($cleanRange) ?></span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="sp-card-sub"><?= h($cleanSub) ?></p>
                                </div>

                                <div class="sp-card-foot">
                                    <?php if ($activeConsult): ?>
                                        <a class="sp-card-pill is-gold" href="<?= h(url('consult', ['id' => $activeConsult['id']])) ?>">Open consultation →</a>
                                    <?php elseif ($fItem['check_in_eligible']): ?>
                                        <a class="sp-card-pill is-gold" href="<?= h(url('checkin', [
                                            'kind' => $fItem['source_kind'],
                                            'source_id' => $fItem['source_record_id'],
                                            'item' => $fItem['source_item_key'],
                                        ])) ?>">Check in with clinic →</a>
                                    <?php else: ?>
                                        <span class="sp-card-tag">Verified · No check-in needed</span>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <p class="sp-filter-empty" data-anatomy-empty hidden>No recorded findings in that system yet. <button type="button" class="sp-inline-link" data-anatomy-reset>Show all findings</button></p>
                    <?php else: ?>
                        <!-- Brand-new employee: 3 stepped editorial APE onboarding cards (Obsidian -> Slate -> Porcelain) -->
                        <article class="sp-card is-obsidian sp-step-0">
                            <div class="sp-card-top">
                                <span class="sp-card-dot is-gold" aria-hidden="true"></span>
                                <span class="sp-card-date numeric">STEP 01 · <?= $year ?> APE</span>
                            </div>
                            <div class="sp-card-body">
                                <h3 class="sp-card-title">Complete health profile</h3>
                                <p class="sp-card-sub"><?= $stepProfileDone ? 'Saved for ' . $year . ' · Review or update anytime.' : 'Record your blood type, height, weight, allergies, and medical history.' ?></p>
                            </div>
                            <div class="sp-card-foot">
                                <a class="sp-card-pill is-gold" href="<?= h(url('profile', ['year' => $year])) ?>"><?= $stepProfileDone ? 'Edit profile →' : 'Start APE profile →' ?></a>
                                <span class="sp-card-tag"><?= $apeStepsDone ?> of 3 done</span>
                            </div>
                        </article>

                        <article class="sp-card is-slate sp-step-1">
                            <div class="sp-card-top">
                                <span class="sp-card-dot" aria-hidden="true"></span>
                                <span class="sp-card-date numeric">STEP 02 · LABS</span>
                            </div>
                            <div class="sp-card-body">
                                <h3 class="sp-card-title">Upload laboratory report</h3>
                                <p class="sp-card-sub">Submit a PDF, photo, or live camera scan. Our local OCR extracts tests for clinic nurse verification.</p>
                            </div>
                            <div class="sp-card-foot">
                                <a class="sp-card-pill is-light" href="<?= h(url('intake', ['year' => $year])) ?>">Upload lab report →</a>
                            </div>
                        </article>

                        <article class="sp-card is-porcelain sp-step-2">
                            <div class="sp-card-top">
                                <span class="sp-card-dot" aria-hidden="true"></span>
                                <span class="sp-card-date numeric">STEP 03 · CLINIC</span>
                            </div>
                            <div class="sp-card-body">
                                <h3 class="sp-card-title">Clinic review &amp; check-in</h3>
                                <p class="sp-card-sub">Once approved, out-of-range findings appear here with one-click online consultation check-in.</p>
                            </div>
                            <div class="sp-card-foot">
                                <span class="sp-card-tag"><?= $stepAssessedDone ? 'Assessed' : 'Awaiting lab approval' ?></span>
                            </div>
                        </article>
                    <?php endif; ?>
                </div>

                <!-- TAB 2: CHRONOLOGICAL LAB TIMELINE -->
                <div class="sp-stack" data-chart-panel="timeline" hidden>
                    <?php if ($reports): ?>
                        <?php foreach (array_slice($reports, 0, 4) as $rIdx => $rep):
                            $tierClass = $rIdx === 0 ? 'is-obsidian' : ($rIdx === 1 ? 'is-slate' : 'is-porcelain');
                            $stepIndent = 'sp-step-' . min(3, $rIdx);
                            $repDate = $rep['report_date'] ? date('d.m.Y', strtotime($rep['report_date'])) : 'No date';
                            $isReviewed = $rep['review_status'] === 'reviewed';
                        ?>
                            <article class="sp-card <?= $tierClass ?> <?= $stepIndent ?>">
                                <div class="sp-card-top">
                                    <span class="sp-card-dot <?= $isReviewed ? 'is-mint' : 'is-gold' ?>" aria-hidden="true"></span>
                                    <time class="sp-card-date numeric"><?= h($repDate) ?></time>
                                </div>
                                <div class="sp-card-body">
                                    <h3 class="sp-card-title"><?= h($rep['laboratory'] ?: 'Laboratory report') ?></h3>
                                    <p class="sp-card-sub">
                                        <?= $isReviewed ? 'Clinic approved' : 'Pending nurse review' ?>
                                        <?= !empty($rep['report_no']) ? ' · #' . h($rep['report_no']) : '' ?>
                                    </p>
                                </div>
                                <div class="sp-card-foot">
                                    <a class="sp-card-pill <?= $rIdx === 0 ? 'is-gold' : 'is-light' ?>" href="<?= h(url('report', ['id' => $rep['id']])) ?>">Open report →</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <div class="sp-stack-more"><a class="sp-dock-btn" href="<?= h(url('reports')) ?>">View all <?= $totalReports ?> reports →</a></div>
                    <?php else: ?>
                        <article class="sp-card is-obsidian sp-step-0">
                            <div class="sp-card-top">
                                <span class="sp-card-dot is-gold" aria-hidden="true"></span>
                                <span class="sp-card-date numeric"><?= $year ?> TIMELINE</span>
                            </div>
                            <div class="sp-card-body">
                                <h3 class="sp-card-title">No lab reports uploaded yet</h3>
                                <p class="sp-card-sub">Your uploaded laboratory results and verification history will appear here in chronological order.</p>
                            </div>
                            <div class="sp-card-foot">
                                <a class="sp-card-pill is-gold" href="<?= h(url('intake', ['year' => $year])) ?>">Upload first report →</a>
                            </div>
                        </article>
                    <?php endif; ?>
                </div>

                <!-- TAB 3: CLINIC VISITS & ONLINE CONSULTATIONS -->
                <div class="sp-stack" id="consultation-summary" data-chart-panel="visits" hidden>
                    <?php if (!empty($myConsultations) || !empty($visitHistory)): ?>
                        <?php $cardIdx = 0; ?>
                        <?php foreach (array_slice($myConsultations ?? [], 0, 2) as $mc):
                            $tierClass = $cardIdx === 0 ? 'is-obsidian' : 'is-slate';
                            $stepIndent = 'sp-step-' . min(3, $cardIdx);
                            $cardIdx++;
                        ?>
                            <article class="sp-card <?= $tierClass ?> <?= $stepIndent ?>">
                                <div class="sp-card-top">
                                    <span class="sp-card-dot is-gold" aria-hidden="true"></span>
                                    <span class="sp-card-date numeric"><?= h(ucfirst(str_replace('_', ' ', (string)$mc['status']))) ?></span>
                                </div>
                                <div class="sp-card-body">
                                    <h3 class="sp-card-title"><?= h($mc['trigger_metric']) ?> check-in</h3>
                                    <p class="sp-card-sub">Online consultation · <?= h(trim($mc['trigger_value'] . ' ' . $mc['trigger_unit'])) ?></p>
                                </div>
                                <div class="sp-card-foot">
                                    <a class="sp-card-pill is-gold" href="<?= h(url('consult', ['id' => $mc['id']])) ?>">Open thread →</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                        <?php foreach (array_slice($visitHistory ?? [], 0, 3) as $vh):
                            $tierClass = $cardIdx === 0 ? 'is-obsidian' : ($cardIdx === 1 ? 'is-slate' : 'is-porcelain');
                            $stepIndent = 'sp-step-' . min(3, $cardIdx);
                            $cardIdx++;
                        ?>
                            <article class="sp-card <?= $tierClass ?> <?= $stepIndent ?>">
                                <div class="sp-card-top">
                                    <span class="sp-card-dot is-mint" aria-hidden="true"></span>
                                    <time class="sp-card-date numeric"><?= h(date('d.m.Y', strtotime($vh['visit_date']))) ?></time>
                                </div>
                                <div class="sp-card-body">
                                    <h3 class="sp-card-title"><?= h($vh['reason'] ?: 'Clinic consultation') ?></h3>
                                    <p class="sp-card-sub">
                                        <?= !empty($vh['share_guidance']) ? h($vh['share_guidance']) : 'Official DepEd RO I clinic visit recorded.' ?>
                                    </p>
                                </div>
                                <?php if (!empty($vh['followup_date'])): ?>
                                    <div class="sp-card-foot">
                                        <span class="sp-card-tag">Follow-up <?= h(display_date($vh['followup_date'])) ?></span>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                        <div class="sp-stack-more"><a class="sp-dock-btn" href="<?= h(url('consults')) ?>">All consultations →</a></div>
                    <?php else: ?>
                        <article class="sp-card is-obsidian sp-step-0">
                            <div class="sp-card-top">
                                <span class="sp-card-dot is-gold" aria-hidden="true"></span>
                                <span class="sp-card-date numeric">RO I CLINIC</span>
                            </div>
                            <div class="sp-card-body">
                                <h3 class="sp-card-title">No clinic visits yet</h3>
                                <p class="sp-card-sub">Official clinic visits and online check-in conversations with the DepEd RO I nurse or doctor will appear here.</p>
                            </div>
                            <div class="sp-card-foot">
                                <a class="sp-card-pill is-gold" href="<?= h(url('consults')) ?>">My consultations →</a>
                            </div>
                        </article>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- ==================== BELOW-THE-FOLD: COMPARATIVE TRENDS (WHEN AVAILABLE) & RECENT REPORTS ==================== -->
        <?php if ($statCards): ?>
            <section class="hrd-card sp-surface med-trends-card" id="detailed-readings">
                <div class="panel-title med-trends-head">
                    <div>
                        <h2>Latest and previous readings</h2>
                        <small>Detailed statistical increase/decrease comparison across clinic-approved readings on different dates.</small>
                    </div>
                    <div class="med-trend-summary" aria-label="Trend counts">
                        <span class="med-ts-pill is-blue"><?= count($statCards) ?> tracked</span>
                        <?php if ($countDown > 0): ?><span class="med-ts-pill is-down">↓ <?= $countDown ?> decreased</span><?php endif; ?>
                        <?php if ($countUp > 0): ?><span class="med-ts-pill is-up">↑ <?= $countUp ?> increased</span><?php endif; ?>
                        <?php if ($countFlat > 0): ?><span class="med-ts-pill is-flat">• <?= $countFlat ?> steady</span><?php endif; ?>
                    </div>
                </div>
                <?php if ($datedReports): ?>
                    <div class="med-dated-strip">
                        <?php foreach ($datedReports as $index => $item): ?>
                            <a class="med-dated-pill" href="<?= h(url('report', ['id' => $item['id']])) ?>">
                                <small><?= $index === 0 ? 'Latest lab report' : 'Previous lab report' ?></small>
                                <strong><?= h(display_date($item['report_date'])) ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="med-stat-grid" role="region" aria-label="Statistical comparison of previous and latest measurements">
                    <?php foreach ($statCards as $idx => $card):
                        $dir = $card['delta'] > 0.0005 ? 'up' : ($card['delta'] < -0.0005 ? 'down' : 'flat');
                        $arrowChar = $dir === 'up' ? '↑' : ($dir === 'down' ? '↓' : '→');
                        $pctSign = $dir === 'up' ? '+' : ($dir === 'down' ? '-' : '');
                        $pctText = $pctSign . number_format(abs($card['pct']), 1) . '%';
                        $changeText = compare_label($card['delta'], $card['unit']);

                        $pts = $card['series'];
                        $minV = min($pts);
                        $maxV = max($pts);
                        $span = max($maxV - $minV, 0.001);
                        $svgCoords = [];
                        $nPts = count($pts);
                        foreach ($pts as $pi => $pv) {
                            $x = $nPts === 1 ? 66.0 : 12.0 + ($pi / ($nPts - 1)) * 108.0;
                            $y = $maxV === $minV ? 25.0 : 40.0 - (($pv - $minV) / $span) * 28.0;
                            $svgCoords[] = [round($x, 1), round($y, 1)];
                        }
                        $polyStr = implode(' ', array_map(static fn(array $pt): string => $pt[0] . ',' . $pt[1], $svgCoords));
                        $firstPt = $svgCoords[0];
                        $lastPt = $svgCoords[count($svgCoords) - 1];
                        $areaStr = $firstPt[0] . ',45 ' . $polyStr . ' ' . $lastPt[0] . ',45';
                        $gradId = 'trendArea' . $idx;

                        $barMax = max($card['prior_val'], $card['latest_val'], 0.001);
                        $priorBarW = max(16.0, round(($card['prior_val'] / $barMax) * 180.0, 1));
                        $latestBarW = max(16.0, round(($card['latest_val'] / $barMax) * 180.0, 1));
                    ?>
                    <article class="med-stat-card is-<?= h($dir) ?>">
                        <div class="med-stat-top">
                            <h3 class="med-stat-name"><?= h($card['label']) ?></h3>
                            <span class="med-delta-badge is-<?= h($dir) ?>"><?= h($arrowChar . ' ' . $pctText) ?></span>
                        </div>
                        <div class="med-stat-middle">
                            <div class="med-stat-headline">
                                <div class="med-stat-val-line">
                                    <?php if ($card['latest_id']): ?>
                                        <a class="med-stat-big" href="<?= h(url('report', ['id' => $card['latest_id']])) ?>"><?= h($card['latest_display']) ?></a>
                                    <?php else: ?>
                                        <strong class="med-stat-big"><?= h($card['latest_display']) ?></strong>
                                    <?php endif; ?>
                                    <span class="med-stat-unit"><?= h($card['unit']) ?></span>
                                </div>
                                <p class="med-stat-change is-<?= h($dir) ?>"><?= h($changeText) ?></p>
                            </div>
                            <svg class="med-spark-svg" viewBox="0 0 132 50" width="132" height="50" role="img"
                                 aria-label="<?= h($card['label'] . ': ' . $card['prior_display'] . ' to ' . $card['latest_display'] . ' ' . $card['unit'] . ', ' . $changeText) ?>">
                                <defs>
                                    <linearGradient id="<?= h($gradId) ?>" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" class="med-spark-stop-top is-<?= h($dir) ?>" />
                                        <stop offset="100%" class="med-spark-stop-bot is-<?= h($dir) ?>" />
                                    </linearGradient>
                                </defs>
                                <line class="med-spark-grid" x1="8" y1="25" x2="124" y2="25" stroke-dasharray="3 3" />
                                <polygon points="<?= h($areaStr) ?>" fill="url(#<?= h($gradId) ?>)" />
                                <polyline class="med-spark-line is-<?= h($dir) ?>" points="<?= h($polyStr) ?>" fill="none" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
                                <circle class="med-spark-start" cx="<?= h((string)$firstPt[0]) ?>" cy="<?= h((string)$firstPt[1]) ?>" r="3.8" />
                                <circle class="hrd-spark-halo med-spark-halo is-<?= h($dir) ?>" cx="<?= h((string)$lastPt[0]) ?>" cy="<?= h((string)$lastPt[1]) ?>" r="7.5" />
                                <circle class="med-spark-end is-<?= h($dir) ?>" cx="<?= h((string)$lastPt[0]) ?>" cy="<?= h((string)$lastPt[1]) ?>" r="4.2" />
                            </svg>
                        </div>
                        <div class="med-compare-bars">
                            <div class="med-cbar-row">
                                <span class="med-cbar-label">Prev <small><?= h($card['prior_date']) ?></small></span>
                                <svg class="med-cbar-svg" viewBox="0 0 180 10" preserveAspectRatio="none" aria-hidden="true">
                                    <rect class="med-cbar-track" x="0" y="1" width="180" height="8" rx="4" />
                                    <rect class="med-cbar-prev" x="0" y="1" width="<?= h((string)$priorBarW) ?>" height="8" rx="4" />
                                </svg>
                                <?php if ($card['prior_id']): ?>
                                    <a class="med-cbar-val numeric" href="<?= h(url('report', ['id' => $card['prior_id']])) ?>"><?= h($card['prior_display']) ?></a>
                                <?php else: ?>
                                    <span class="med-cbar-val numeric"><?= h($card['prior_display']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="med-cbar-row">
                                <span class="med-cbar-label is-latest">Latest <small><?= h($card['latest_date']) ?></small></span>
                                <svg class="med-cbar-svg" viewBox="0 0 180 10" preserveAspectRatio="none" aria-hidden="true">
                                    <rect class="med-cbar-track" x="0" y="1" width="180" height="8" rx="4" />
                                    <rect class="med-cbar-curr is-<?= h($dir) ?>" x="0" y="1" width="<?= h((string)$latestBarW) ?>" height="8" rx="4" />
                                </svg>
                                <?php if ($card['latest_id']): ?>
                                    <a class="med-cbar-val is-latest numeric" href="<?= h(url('report', ['id' => $card['latest_id']])) ?>"><?= h($card['latest_display']) ?></a>
                                <?php else: ?>
                                    <span class="med-cbar-val is-latest numeric"><?= h($card['latest_display']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($reports): ?>
            <section class="hrd-card sp-surface hrd-table-wrap">
                <div class="panel-title">
                    <div>
                        <h2>Recent lab reports</h2>
                        <small>Uploaded laboratory results, review status, and physical original tracking.</small>
                    </div>
                    <a class="hrd-outline-btn" href="<?= h(url('reports')) ?>">All reports</a>
                </div>
                <?php reports_table(array_slice($reports, 0, 5), false); ?>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>
