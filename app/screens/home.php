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
    $fullNameTrim = trim((string)$employee['full_name']);
    $stepProfileDone = !empty($profile['profile_received_at']);
    $stepLabsDone = (int)($labCounts['received'] ?? 0) > 0;
    $stepAssessedDone = !empty($profile['assessed_at']);
    $apeStepsDone = (int)$stepProfileDone + (int)$stepLabsDone + (int)$stepAssessedDone;

    $totalReports = count($reports);
    $approvedReports = 0;
    $pendingReports = 0;
    foreach ($reports as $rep) {
        if ($rep['review_status'] === 'reviewed') {
            $approvedReports++;
        } else {
            $pendingReports++;
        }
    }

    $latestPulseVal = null;
    $latestPulseDate = '';
    foreach ($visitHistory ?? [] as $vh) {
        if ($latestPulseVal === null && !empty($vh['pulse'])) {
            $latestPulseVal = (int)$vh['pulse'];
            $latestPulseDate = display_date($vh['visit_date']);
            break;
        }
    }
    if ($latestPulseVal === null && !empty($profile['pulse'])) {
        $latestPulseVal = (int)$profile['pulse'];
        $latestPulseDate = $year . ' APE';
    }

    $latestBpText = '—';
    $latestBpDate = 'Not recorded';
    if (!empty($bp[0])) {
        $latestBpText = $bp[0]['systolic'] . '/' . $bp[0]['diastolic'];
        $latestBpDate = display_date($bp[0]['visit_date']);
    } elseif (!empty($profile['systolic']) && !empty($profile['diastolic'])) {
        $latestBpText = $profile['systolic'] . '/' . $profile['diastolic'];
        $latestBpDate = $year . ' APE';
    }

    $bloodTypeBadge = trim((string)($profile['blood_type'] ?? '')) !== '' ? trim((string)$profile['blood_type']) : '—';
    $bmiValStr = '—';
    if (!empty($profile['height_m']) && !empty($profile['weight_kg']) && (float)$profile['height_m'] > 0) {
        $bmiValStr = number_format((float)$profile['weight_kg'] / ((float)$profile['height_m'] ** 2), 1);
    }

    $currentYear = (int)date('Y');
    $yearTabs = array_values(array_unique([$currentYear, $currentYear - 1, $currentYear - 2]));
    if (!in_array($year, $yearTabs, true)) {
        $yearTabs[2] = $year;
    }
    rsort($yearTabs);

    $sortedFindings = $latestFindings ?? [];
    usort($sortedFindings, static function (array $a, array $b) use ($openConsultByFinding): int {
        $aScore = (isset($openConsultByFinding[$a['finding_key']]) ? 2 : 0) + (!empty($a['check_in_eligible']) ? 1 : 0);
        $bScore = (isset($openConsultByFinding[$b['finding_key']]) ? 2 : 0) + (!empty($b['check_in_eligible']) ? 1 : 0);
        return $bScore <=> $aScore;
    });

    // Compact list of recent multi-date changes (BP + lab trends)
    $changeRows = [];
    if ($bp && $priorBp) {
        $changeRows[] = [
            'label' => 'Blood pressure',
            'prev' => $priorBp['systolic'] . '/' . $priorBp['diastolic'],
            'latest' => $bp[0]['systolic'] . '/' . $bp[0]['diastolic'] . ' mmHg',
            'note' => display_date($bp[0]['visit_date']),
            'href' => '',
        ];
    }
    foreach (array_slice($trends, 0, 5) as $tr) {
        $changeRows[] = [
            'label' => $tr['name'],
            'prev' => (string)$tr['prior']['result_value'],
            'latest' => trim($tr['current']['result_value'] . ' ' . $tr['unit']),
            'note' => compare_label((float)$tr['delta'], (string)$tr['unit']),
            'href' => url('report', ['id' => (int)$tr['current']['id']]),
        ];
    }
    ?>

    <div class="emp-home">
        <header class="page-heading emp-home-head">
            <div>
                <h1>My health</h1>
                <p><?= h($fullNameTrim) ?><?= !empty($employee['office']) ? ' · ' . h($employee['office']) : '' ?></p>
            </div>
            <div class="actions emp-home-actions">
                <nav class="emp-year-tabs" aria-label="Switch APE year">
                    <?php foreach ($yearTabs as $tabYear): ?>
                        <a class="emp-yr-link<?= $tabYear === $year ? ' is-active' : '' ?>" href="<?= h(url('health', ['year' => $tabYear])) ?>"><?= $tabYear ?></a>
                    <?php endforeach; ?>
                </nav>
                <a class="button primary" href="<?= h(url('intake', ['year' => $year])) ?>">Upload report</a>
                <a class="button secondary" href="<?= h(url('consult_new')) ?>">Request consultation</a>
            </div>
        </header>

        <!-- Clean 4-Metric Real-Data Summary Strip -->
        <section class="emp-metrics" aria-label="Health summary">
            <a class="emp-metric" href="<?= h(url('profile', ['year' => $year])) ?>">
                <span class="emp-metric-lbl">Blood pressure</span>
                <strong class="numeric"><?= h($latestBpText) ?><?php if ($latestBpText !== '—'): ?> <span>mmHg</span><?php endif; ?></strong>
                <small><?= h($latestBpDate) ?></small>
            </a>
            <a class="emp-metric" href="<?= h(url('profile', ['year' => $year])) ?>">
                <span class="emp-metric-lbl"><?= $latestPulseVal !== null ? 'Pulse' : 'BMI' ?></span>
                <strong class="numeric">
                    <?php if ($latestPulseVal !== null): ?>
                        <?= $latestPulseVal ?> <span>bpm</span>
                    <?php else: ?>
                        <?= h($bmiValStr) ?><?php if ($bmiValStr !== '—'): ?> <span>kg/m²</span><?php endif; ?>
                    <?php endif; ?>
                </strong>
                <small><?= $latestPulseVal !== null ? h($bmiValStr !== '—' ? 'BMI ' . $bmiValStr . ' · ' . $latestPulseDate : $latestPulseDate) : h($year . ' APE profile') ?></small>
            </a>
            <a class="emp-metric" href="<?= h(url('profile', ['year' => $year])) ?>">
                <span class="emp-metric-lbl"><?= $year ?> APE</span>
                <strong class="numeric"><?= $apeStepsDone ?> / 3</strong>
                <small><?= $apeStepsDone === 3 ? 'Completed' : ($stepProfileDone ? ($stepLabsDone ? 'Awaiting clinic exam' : 'Upload lab results') : 'Complete health profile') ?></small>
            </a>
            <a class="emp-metric" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                <span class="emp-metric-lbl">Lab reports</span>
                <strong class="numeric"><?= $totalReports ?></strong>
                <small><?= $approvedReports ?> approved<?= $pendingReports > 0 ? ' · ' . $pendingReports . ' pending' : '' ?></small>
            </a>
        </section>

        <!-- Clean 2-Column Workspace -->
        <div class="emp-grid">
            <div class="stack">
                <!-- Clinic-Reviewed Findings (or simple APE Getting Started checklist) -->
                <section class="card emp-card" id="clinical-findings" aria-label="Latest clinic-reviewed findings">
                    <div class="emp-card-head">
                        <h2><?= $sortedFindings ? 'Latest findings' : $year . ' APE checklist' ?></h2>
                        <a class="text-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">All results</a>
                    </div>

                    <?php if ($sortedFindings): ?>
                        <ul class="emp-list">
                            <?php foreach (array_slice($sortedFindings, 0, 6) as $fItem):
                                $activeConsult = $openConsultByFinding[$fItem['finding_key']] ?? null;
                                $measuredTxt = $fItem['measured_at'] ? display_date($fItem['measured_at']) : 'Date missing';
                                $rawRange = trim((string)$fItem['applicable_range']);
                                $cleanRange = stripos($rawRange, 'pending clinic sign-off') !== false ? '' : $rawRange;
                                $needsAttention = !empty($fItem['check_in_eligible']);
                            ?>
                                <li class="emp-finding-row<?= $needsAttention ? ' is-flagged' : '' ?>">
                                    <div class="emp-finding-main">
                                        <div class="emp-finding-top">
                                            <strong><?= h($fItem['metric_name']) ?></strong>
                                            <span class="emp-finding-val numeric"><?= h(trim($fItem['value_raw'] . ' ' . $fItem['unit'])) ?></span>
                                        </div>
                                        <small>
                                            <?= h($fItem['comparison_label']) ?>
                                            <?= $cleanRange !== '' ? ' · Ref ' . h($cleanRange) : '' ?>
                                            · <?= h($measuredTxt) ?>
                                        </small>
                                    </div>
                                    <div class="emp-finding-act">
                                        <?php if ($activeConsult): ?>
                                            <a class="emp-inline-btn" href="<?= h(url('consult', ['id' => $activeConsult['id']])) ?>">Open consultation</a>
                                        <?php elseif ($needsAttention): ?>
                                            <a class="emp-inline-btn is-dark" href="<?= h(url('checkin', [
                                                'kind' => $fItem['source_kind'],
                                                'source_id' => $fItem['source_record_id'],
                                                'item' => $fItem['source_item_key'],
                                            ])) ?>">Check in with clinic</a>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <ol class="emp-checklist">
                            <li class="<?= $stepProfileDone ? 'is-done' : '' ?>">
                                <div>
                                    <strong>1. Complete <?= $year ?> APE health profile</strong>
                                    <small><?= $stepProfileDone ? 'Saved for ' . $year : 'Add your baseline vitals, allergies, and medical history.' ?></small>
                                </div>
                                <a class="emp-inline-btn" href="<?= h(url('profile', ['year' => $year])) ?>"><?= $stepProfileDone ? 'Edit' : 'Start' ?></a>
                            </li>
                            <li class="<?= $stepLabsDone ? 'is-done' : '' ?>">
                                <div>
                                    <strong>2. Upload laboratory or diagnostic reports</strong>
                                    <small><?= $stepLabsDone ? $totalReports . ' report(s) uploaded' : 'Submit PDF or photo scans for clinic review.' ?></small>
                                </div>
                                <a class="emp-inline-btn" href="<?= h(url('intake', ['year' => $year])) ?>">Upload</a>
                            </li>
                            <li class="<?= $stepAssessedDone ? 'is-done' : '' ?>">
                                <div>
                                    <strong>3. Clinic review</strong>
                                    <small><?= $stepAssessedDone ? 'Assessed by clinic staff' : 'Once reviewed, results and follow-up actions appear here.' ?></small>
                                </div>
                            </li>
                        </ol>
                    <?php endif; ?>
                </section>

                <!-- Recent Reports -->
                <section class="card emp-card" aria-label="Recent reports">
                    <div class="emp-card-head">
                        <h2>Recent reports</h2>
                        <a class="text-link" href="<?= h(url('reports')) ?>">View all (<?= $totalReports ?>)</a>
                    </div>
                    <?php if ($reports): ?>
                        <?php reports_table(array_slice($reports, 0, 5), false); ?>
                    <?php else: ?>
                        <p class="emp-empty-copy">No reports uploaded yet. <a class="text-link" href="<?= h(url('intake', ['year' => $year])) ?>">Upload your first report</a>.</p>
                    <?php endif; ?>
                </section>

                <!-- Compact Reading Changes (only when multiple dated readings exist) -->
                <?php if ($changeRows): ?>
                    <section class="card emp-card" aria-label="Recent reading changes">
                        <div class="emp-card-head">
                            <h2>Recent changes</h2>
                            <a class="text-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">Compare all</a>
                        </div>
                        <ul class="emp-list">
                            <?php foreach ($changeRows as $cr): ?>
                                <li class="emp-change-row">
                                    <div>
                                        <strong>
                                            <?php if ($cr['href'] !== ''): ?>
                                                <a class="text-link" href="<?= h($cr['href']) ?>"><?= h($cr['label']) ?></a>
                                            <?php else: ?>
                                                <?= h($cr['label']) ?>
                                            <?php endif; ?>
                                        </strong>
                                        <small><?= h($cr['note']) ?></small>
                                    </div>
                                    <span class="emp-change-val numeric"><?= h($cr['prev']) ?> → <strong><?= h($cr['latest']) ?></strong></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="stack">
                <!-- Consultations & Recent Clinic Visits -->
                <section class="card emp-card" id="consultation-summary" aria-label="Consultations and visits">
                    <div class="emp-card-head">
                        <h2>Consultations &amp; visits</h2>
                        <a class="text-link" href="<?= h(url('consults')) ?>">All consults</a>
                    </div>

                    <?php if (!empty($myConsultations) || !empty($visitHistory)): ?>
                        <ul class="emp-list">
                            <?php foreach (array_slice($myConsultations ?? [], 0, 2) as $mc):
                                $cStat = consultation_employee_status($mc);
                            ?>
                                <li class="emp-simple-row">
                                    <a class="emp-row-link" href="<?= h(url('consult', ['id' => $mc['id']])) ?>">
                                        <div>
                                            <strong><?= h(consultation_reason_display($mc)) ?></strong>
                                            <small><?= h($cStat['label']) ?> · <?= h(date_label(substr((string)$mc['last_activity_at'], 0, 10))) ?></small>
                                        </div>
                                        <span class="emp-row-arrow" aria-hidden="true">→</span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                            <?php foreach (array_slice($visitHistory ?? [], 0, 2) as $vh): ?>
                                <li class="emp-simple-row">
                                    <div class="emp-visit-item">
                                        <strong><?= h($vh['reason'] ?: 'Clinic visit') ?></strong>
                                        <small><?= h(display_date($vh['visit_date'])) ?><?= !empty($vh['followup_date']) ? ' · Follow-up ' . h(display_date($vh['followup_date'])) : '' ?></small>
                                        <?php if (!empty($vh['share_guidance'])): ?>
                                            <p><?= h($vh['share_guidance']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="emp-empty-copy">No consultations or clinic visits yet.</p>
                    <?php endif; ?>
                </section>

                <!-- Standing Profile Snapshot -->
                <section class="card emp-card" aria-label="Health profile summary">
                    <div class="emp-card-head">
                        <h2>Health profile</h2>
                        <a class="text-link" href="<?= h(url('profile', ['year' => $year])) ?>">Edit APE</a>
                    </div>
                    <dl class="emp-kv">
                        <div><dt>Blood type</dt><dd><?= h($bloodTypeBadge) ?></dd></div>
                        <div><dt>Allergies</dt><dd><?= h(trim((string)($profile['allergies'] ?? '')) ?: 'None recorded') ?></dd></div>
                        <div><dt>Conditions</dt><dd><?= h(trim((string)($profile['conditions_reported'] ?? '')) ?: 'None recorded') ?></dd></div>
                        <div><dt>Medications</dt><dd><?= h(trim((string)($profile['medications'] ?? '')) ?: 'None recorded') ?></dd></div>
                    </dl>
                    <div class="emp-card-foot">
                        <a class="text-link" href="<?= h(url('history')) ?>">Past medical history →</a>
                    </div>
                </section>
            </aside>
        </div>
    </div>
<?php endif; ?>
