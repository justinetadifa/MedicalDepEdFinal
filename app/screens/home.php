<?php
/**
 * Workspace Home Screens:
 * - 'clinic':   Nurse/Doctor operations dashboard (12-month activity charts, APE progress, clinic calendar, lab queue).
 * - 'accounts': ICT Employee Account Directory (account provisioning, classification, role assignment, employee linkage).
 * - 'health':   Personnel "My health" dashboard (APE readiness, BP trend chart, traceable findings, recent reports).
 *
 * All charts render as CSP-compliant inline SVG without inline style attributes or external charting libraries.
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
                <a class="hrd-pill-ghost" href="<?= h(url('bp_rounds')) ?>">Daily BP Rounds</a>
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
                            <strong data-pending-total class="numeric"><?= number_format($pendingCount) ?></strong>
                            <span data-pending-label="Queue" class="hrd-micro-tag <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? 'Queue' : 'Clear' ?></span>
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
                                <span data-pending-label="pending" class="hrd-pill-delta <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? $pendingCount . ' pending' : 'Clear' ?></span>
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
                        <a href="<?= h(url('followups')) ?>" class="hrd-check-row <?= ($fuAttentionCount ?? 0) > 0 ? 'is-focus' : 'is-done' ?>">
                            <span class="hrd-check-circle <?= ($fuAttentionCount ?? 0) === 0 ? 'is-checked' : '' ?>"><?= ($fuAttentionCount ?? 0) === 0 ? '✓' : '' ?></span>
                            <span class="hrd-check-label">Follow-ups &amp; recall</span>
                            <span class="hrd-check-meta <?= ($clinicFollowups['counts']['overdue'] ?? 0) > 0 ? 'is-gold' : (($fuAttentionCount ?? 0) > 0 ? 'is-blue' : 'is-mint') ?>">
                                <?= ($clinicFollowups['counts']['overdue'] ?? 0) > 0
                                    ? (int)$clinicFollowups['counts']['overdue'] . ' overdue'
                                    : (($fuAttentionCount ?? 0) > 0 ? (int)$fuAttentionCount . ' due' : 'Clear') ?>
                            </span>
                        </a>
                    </li>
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
                            <span data-pending-label="queued" class="hrd-check-meta <?= $pendingCount > 0 ? 'is-gold' : 'is-mint' ?>"><?= $pendingCount > 0 ? $pendingCount . ' queued' : 'Clear' ?></span>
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
                        <a href="<?= h(url('bp_rounds')) ?>" class="hrd-check-row">
                            <span class="hrd-check-circle">+</span>
                            <span class="hrd-check-label">Daily BP Rounds</span>
                            <span class="hrd-check-meta is-blue">Scan sheet ↗</span>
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

        <!-- ==================== ROW 2.5: FOLLOW-UP & PREVENTIVE RECALL QUEUE ==================== -->
        <?php
        $dashFuItems = array_slice($clinicFollowups['items'] ?? [], 0, 6);
        $dashFuCounts = $clinicFollowups['counts'] ?? ['all' => 0, 'overdue' => 0, 'due_soon' => 0, 'recall' => 0, 'upcoming' => 0];
        ?>
        <section class="hrd-card hrd-table-wrap fu-dash-card" aria-label="Due clinic follow-ups and preventive recall">
            <div class="panel-title">
                <div>
                    <div class="fu-dash-title-row">
                        <h2>Follow-ups &amp; preventive recall</h2>
                        <?php if ((int)$dashFuCounts['overdue'] > 0): ?>
                            <span class="fu-badge is-danger numeric"><?= (int)$dashFuCounts['overdue'] ?> overdue</span>
                        <?php endif; ?>
                        <?php if ((int)$dashFuCounts['due_soon'] > 0): ?>
                            <span class="fu-badge is-amber numeric"><?= (int)$dashFuCounts['due_soon'] ?> due within 7d</span>
                        <?php endif; ?>
                        <?php if ((int)$dashFuCounts['recall'] > 0): ?>
                            <span class="fu-badge is-blue numeric"><?= (int)$dashFuCounts['recall'] ?> recall</span>
                        <?php endif; ?>
                    </div>
                    <small>Scheduled clinic follow-ups plus employees with recent elevated BP (≥140/90) or flagged approved labs.</small>
                </div>
                <a class="hrd-outline-btn" href="<?= h(url('followups')) ?>">Open full queue (<?= (int)$dashFuCounts['all'] ?>)</a>
            </div>
            <?php if (!$dashFuItems): ?>
                <div class="audit-empty-strip">
                    <span class="audit-empty-ic" aria-hidden="true"><?php ui_icon('check'); ?></span>
                    <div>
                        <strong>No overdue follow-ups or pending recalls</strong>
                        <small>Scheduled clinic follow-ups and recent elevated BP or flagged lab alerts will appear here automatically.</small>
                    </div>
                </div>
            <?php else: ?>
                <div class="fu-dash-list">
                    <?php foreach ($dashFuItems as $fItem): ?>
                        <div class="fu-dash-row">
                            <div class="fu-dash-left">
                                <span class="fu-badge is-<?= h($fItem['tone']) ?>"><?= h($fItem['status_label']) ?></span>
                                <div class="fu-dash-person">
                                    <strong><?= h($fItem['full_name']) ?></strong>
                                    <small class="numeric"><?= h($fItem['employee_no']) ?> · <?= h($fItem['office']) ?></small>
                                </div>
                            </div>
                            <div class="fu-dash-mid">
                                <strong><?= h($fItem['summary']) ?></strong>
                                <small><?= h($fItem['source_label']) ?> · <?= h(display_date((string)$fItem['due_date'])) ?></small>
                            </div>
                            <div class="fu-dash-acts">
                                <a class="button secondary fu-act-btn" href="<?= h($fItem['record_visit_url']) ?>">Record visit</a>
                                <a class="table-link" href="<?= h($fItem['source_url']) ?>"><?= h($fItem['source_cta']) ?></a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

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
    $pCounts = $personnelCounts ?? ['active' => count($accounts), 'archived' => 0, 'all' => count($accounts), 'permanent' => 0, 'non_plantilla' => 0, 'cos' => 0, 'jo' => 0];
    $curScope = $selectedScope ?? 'active';
    $curCat = $selectedEmpCat ?? 'all';
    $curArchReason = $selectedArchReason ?? '';
    $ictExportParams = array_filter([
        'scope' => $curScope,
        'emp_cat' => $curCat === 'all' ? '' : $curCat,
        'reason' => $curArchReason,
        'q' => $search,
    ]);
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
    <div class="page-heading ict-dir-head">
        <div>
            <h1>ICT Employee Account Directory</h1>
            <p>Provision official DepEd Regional Office I email accounts, maintain the <strong>Personnel Archive</strong> for retired or separated staff, and export official HR rosters in Excel or PDF. ICT has zero access to clinical records.</p>
        </div>
        <div class="actions exp-btn-group">
            <a class="button secondary" href="<?= h(url('export_personnel', $ictExportParams + ['format' => 'xlsx'])) ?>">
                <?php ui_icon('download'); ?><span>Excel (.xlsx)</span>
            </a>
            <a class="button secondary" href="<?= h(url('print_personnel', $ictExportParams)) ?>">
                <?php ui_icon('print'); ?><span>Print / Save PDF</span>
            </a>
        </div>
    </div>

    <!-- ICT Directory Scope Switcher: Active vs Archived / Separated vs Complete Masterlist -->
    <nav class="ict-scope-tabs" aria-label="Personnel directory scope">
        <a class="ict-scope-tab<?= $curScope === 'active' ? ' is-active' : '' ?>"
           href="<?= h(url('accounts', array_filter(['q' => $search, 'emp_cat' => $curCat === 'all' ? '' : $curCat]))) ?>">
            <span>Active Personnel</span>
            <strong class="numeric"><?= (int)$pCounts['active'] ?></strong>
        </a>
        <a class="ict-scope-tab<?= $curScope === 'archived' ? ' is-active' : '' ?>"
           href="<?= h(url('accounts', array_filter(['scope' => 'archived', 'q' => $search, 'emp_cat' => $curCat === 'all' ? '' : $curCat]))) ?>">
            <span>Archived / Separated</span>
            <strong class="numeric"><?= (int)$pCounts['archived'] ?></strong>
        </a>
        <a class="ict-scope-tab<?= $curScope === 'all' ? ' is-active' : '' ?>"
           href="<?= h(url('accounts', array_filter(['scope' => 'all', 'q' => $search, 'emp_cat' => $curCat === 'all' ? '' : $curCat]))) ?>">
            <span>Complete Masterlist</span>
            <strong class="numeric"><?= (int)$pCounts['all'] ?></strong>
        </a>
    </nav>

    <!-- 4-Card ICT Employment Classification KPI Strip -->
    <div class="consult-kpi-strip ict-kpi-strip" role="region" aria-label="Account directory summary">
        <a class="consult-kpi is-obsidian<?= $curCat === 'all' && $curScope !== 'archived' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['scope' => $curScope === 'active' ? '' : $curScope, 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><?= $curScope === 'archived' ? 'Archived / Separated' : ($curScope === 'all' ? 'Complete Masterlist' : 'Active Provisioned') ?></span>
            <strong class="numeric"><?= $curScope === 'archived' ? (int)$pCounts['archived'] : ($curScope === 'all' ? (int)$pCounts['all'] : (int)$catCounts['all']) ?></strong>
            <small><?= $curScope === 'archived' ? 'Retired, resigned, transferred' : 'DepEd Regional Office I roster' ?></small>
        </a>
        <a class="consult-kpi is-gold-card<?= $curCat === 'permanent' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['scope' => $curScope === 'active' ? '' : $curScope, 'emp_cat' => 'permanent', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-ok"></i>Permanent</span>
            <strong class="numeric"><?= (int)$pCounts['permanent'] ?></strong>
            <small>Plantilla DepEd personnel</small>
        </a>
        <a class="consult-kpi<?= $curCat === 'cos' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['scope' => $curScope === 'active' ? '' : $curScope, 'emp_cat' => 'cos', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-doc"></i>Non-Plantilla · COS</span>
            <strong class="numeric"><?= (int)$pCounts['cos'] ?></strong>
            <small>Contract of Service</small>
        </a>
        <a class="consult-kpi<?= $curCat === 'jo' ? ' is-selected' : '' ?>" href="<?= h(url('accounts', array_filter(['scope' => $curScope === 'active' ? '' : $curScope, 'emp_cat' => 'jo', 'q' => $search]))) ?>">
            <span class="consult-kpi-kicker"><i class="consult-kpi-dot is-wait"></i>Non-Plantilla · JO</span>
            <strong class="numeric"><?= (int)$pCounts['jo'] ?></strong>
            <small>Job Order personnel</small>
        </a>
    </div>

    <?php if ($curScope === 'active'): ?>
    <!-- Add DepEd Employee Email Provisioning Card -->
    <section class="card panel ict-provision-card" id="provision-account">
        <div class="ict-prov-head">
            <div>
                <span class="diag-kicker"><?php ui_icon('account', 'diag-kicker-icon'); ?><span>ICT Provisioning Console</span></span>
                <h2>Add DepEd Employee Email</h2>
                <p>Register an official <code>@<?= h($ictDomain) ?></code> email with a unique temporary password. The employee will be prompted to change it to a personal password immediately upon signing in.</p>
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
                            <span class="ict-cat-emblem" aria-hidden="true"><?php ui_icon('check'); ?></span>
                            <span><strong>PERMANENT</strong><small>Plantilla position</small></span>
                        </label>
                        <label class="ict-cat-opt<?= $provCat === 'non_plantilla' ? ' is-active' : '' ?>" data-emp-cat-opt>
                            <input type="radio" name="employment_category" value="non_plantilla" <?= $provCat === 'non_plantilla' ? 'checked' : '' ?> required>
                            <span class="ict-cat-emblem" aria-hidden="true"><?php ui_icon('account'); ?></span>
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

                <label>Unique Temporary Password
                    <span class="sec-pw-wrap ict-temp-pw-wrap">
                        <input id="ict-initial-pw" type="text" name="initial_password" maxlength="128"
                               value="<?= h(generate_temp_password()) ?>" required>
                        <button type="button" class="ict-pw-regen-btn" data-gen-temp-pw="ict-initial-pw" title="Generate a fresh temporary password">New</button>
                    </span>
                    <small class="ict-pw-hint">Unique per-employee password; they will be prompted to set a personal password on first sign-in.</small>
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
                            <span class="status needs_review">Temporary password</span>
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
                                    <button type="submit" class="button secondary" title="Generate a unique temporary password, revoke active sessions, and prompt change on next sign-in">Issue Temp PW</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" data-once-form>
                                <?= form_action('toggle_account_status', ['account_id' => $account['id'], 'enabled' => $isEnabled ? '0' : '1']) ?>
                                <button type="submit" class="button <?= $isEnabled ? 'secondary' : 'primary' ?>"><?= $isEnabled ? 'Disable' : 'Enable' ?></button>
                            </form>
                            <?php if ($curEmpId > 0): ?>
                                <button type="button"
                                        class="button secondary ict-arch-btn"
                                        data-archive-open
                                        data-emp-id="<?= $curEmpId ?>"
                                        data-emp-name="<?= h($account['display_name']) ?>"
                                        data-emp-no="<?= h((string)($account['employee_no'] ?? '')) ?>"
                                        data-emp-office="<?= h((string)($account['office'] ?? '')) ?>"
                                        title="Move retired, resigned, or separated employee to Personnel Archive">
                                    Archive
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <small>Current session</small>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$accounts): ?><tr><td colspan="5" class="empty">No active accounts match this filter.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>

    <?php else: ?>
    <!-- ICT Personnel Archive & Complete Masterlist View (Strict Non-Clinical HR Directory) -->
    <div class="card">
        <div class="directory-search ict-dir-toolbar">
            <?php filter_field('accounts', $search, array_filter(['scope' => $curScope, 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'reason' => $curArchReason]), 'Search name, employee ID, office, position, or email'); ?>
            <nav class="consult-filter-pills" aria-label="Filter masterlist by classification">
                <?php foreach ([
                    'all' => ['All', $curScope === 'archived' ? (int)$pCounts['archived'] : (int)$pCounts['all']],
                    'permanent' => ['Permanent', (int)$pCounts['permanent']],
                    'non_plantilla' => ['Non-Plantilla', (int)$pCounts['non_plantilla']],
                    'cos' => ['COS', (int)$pCounts['cos']],
                    'jo' => ['JO', (int)$pCounts['jo']],
                ] as $cKey => [$cLbl, $cNum]): ?>
                    <a class="consult-fpill<?= $curCat === $cKey ? ' is-active' : '' ?>"
                       href="<?= h(url('accounts', array_filter(['scope' => $curScope, 'emp_cat' => $cKey === 'all' ? '' : $cKey, 'reason' => $curArchReason, 'q' => $search]))) ?>">
                        <span><?= h($cLbl) ?></span>
                        <strong><?= $cNum ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <?php if ($curScope === 'archived'): ?>
            <div class="ict-reason-bar">
                <span class="ict-reason-lbl">Separation reason:</span>
                <a class="ict-reason-chip<?= $curArchReason === '' ? ' is-active' : '' ?>"
                   href="<?= h(url('accounts', array_filter(['scope' => 'archived', 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'q' => $search]))) ?>">All reasons</a>
                <?php foreach (ARCHIVE_REASONS as $rKey => $rLbl): ?>
                    <a class="ict-reason-chip<?= $curArchReason === $rKey ? ' is-active' : '' ?>"
                       href="<?= h(url('accounts', array_filter(['scope' => 'archived', 'reason' => $rKey, 'emp_cat' => $curCat === 'all' ? '' : $curCat, 'q' => $search]))) ?>"><?= h($rLbl) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Personnel archive and masterlist">
            <table>
                <thead>
                    <tr>
                        <th>Employee &amp; Office</th>
                        <th>Classification</th>
                        <th>Directory Status</th>
                        <th>Separation Details</th>
                        <th>Portal Account &amp; Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($personnelRows ?? [] as $pRow):
                        $pActive = (int)$pRow['active'] === 1;
                        $pEmpId = (int)$pRow['id'];
                        $pIsSelf = !empty($pRow['account_id']) && (int)$pRow['account_id'] === (int)$user['id'];
                    ?>
                        <tr class="<?= $pActive ? '' : 'ict-row-archived' ?>">
                            <td>
                                <strong><?= h($pRow['full_name']) ?><?= $pIsSelf ? ' (You)' : '' ?></strong>
                                <small class="numeric"><?= h($pRow['employee_no']) ?> · <?= h($pRow['office']) ?></small>
                                <?php if (!empty($pRow['position_title'])): ?>
                                    <small><?= h($pRow['position_title']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="emp-class-pill is-<?= h($pRow['emp_parsed']['key']) ?>"><?= h($pRow['emp_parsed']['badge']) ?></span>
                            </td>
                            <td>
                                <?php if ($pActive): ?>
                                    <span class="status reviewed">Active</span>
                                <?php else: ?>
                                    <span class="status needs_review">Archived · <?= h($pRow['archive_reason_label']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pActive): ?>
                                    <small>Currently active in DepEd RO I roster</small>
                                <?php else: ?>
                                    <strong><?= !empty($pRow['separation_date']) ? h(display_date((string)$pRow['separation_date'])) : 'Date not specified' ?></strong>
                                    <?php if (!empty($pRow['archive_note'])): ?>
                                        <small><?= h($pRow['archive_note']) ?></small>
                                    <?php endif; ?>
                                    <?php if (!empty($pRow['archived_by_name'])): ?>
                                        <small>Archived by <?= h($pRow['archived_by_name']) ?><?= !empty($pRow['archived_at']) ? ' · ' . h(date_label(substr((string)$pRow['archived_at'], 0, 10))) : '' ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($pRow['email'])): ?>
                                    <small><?= h($pRow['email']) ?> (<?= (int)$pRow['account_enabled'] === 1 ? 'Enabled' : 'Disabled' ?>)</small>
                                <?php else: ?>
                                    <small>No linked portal account</small>
                                <?php endif; ?>
                                <?php if (!$pActive): ?>
                                    <form method="post" class="ict-restore-form" data-once-form>
                                        <?= form_action('ict_restore_personnel', ['employee_id' => $pEmpId, 'restore_login' => '1']) ?>
                                        <button type="submit" class="button secondary">Restore to Active</button>
                                    </form>
                                <?php elseif (!$pIsSelf): ?>
                                    <div class="ict-ctrl-stack">
                                        <button type="button"
                                                class="button secondary ict-arch-btn"
                                                data-archive-open
                                                data-emp-id="<?= $pEmpId ?>"
                                                data-emp-name="<?= h($pRow['full_name']) ?>"
                                                data-emp-no="<?= h((string)$pRow['employee_no']) ?>"
                                                data-emp-office="<?= h((string)$pRow['office']) ?>">
                                            Archive
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($personnelRows)): ?>
                        <tr>
                            <td colspan="5" class="empty">
                                <?= $curScope === 'archived'
                                    ? 'No archived or separated personnel yet. Use the Archive control on Active Personnel when an employee retires, resigns, or transfers.'
                                    : 'No personnel records match this filter.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ICT Archive Personnel Modal (CSP-compliant, preserves historical clinical & audit records) -->
    <div class="portal-modal-backdrop" data-archive-modal role="dialog" aria-modal="true" aria-labelledby="archive-modal-title" hidden>
        <div class="portal-modal-card">
            <div class="portal-modal-head">
                <div>
                    <span class="diag-kicker"><?php ui_icon('shield', 'diag-kicker-icon'); ?><span>Personnel Archive · ICT Unit</span></span>
                    <h2 id="archive-modal-title">Archive separated personnel</h2>
                </div>
                <button type="button" class="qj-esc-btn" data-archive-close aria-label="Close">Esc</button>
            </div>
            <div class="portal-modal-subject">
                <strong data-archive-emp-name>Employee Name</strong>
                <small class="numeric" data-archive-emp-meta>ID · Office</small>
            </div>
            <p class="portal-modal-info">Archiving immediately disables portal sign-in and excludes this employee from active APE totals and non-submitter lists, while preserving 100% of historical clinical and RA 10173 audit records.</p>
            <form method="post" class="stack" data-once-form>
                <?= form_action('ict_archive_personnel') ?>
                <input type="hidden" name="employee_id" value="0" data-archive-emp-id>
                <label>Separation / archive reason
                    <select name="archive_reason" required>
                        <?php foreach (ARCHIVE_REASONS as $rKey => $rLbl): ?>
                            <option value="<?= h($rKey) ?>"><?= h($rLbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Effective separation date
                    <input type="date" name="separation_date" value="<?= h(date('Y-m-d')) ?>" required>
                </label>
                <label>Remarks / memo reference (optional)
                    <input type="text" name="archive_note" maxlength="250" placeholder="e.g., Optional retirement effective Dec 2026 / Transfer to SDO">
                </label>
                <div class="portal-modal-actions">
                    <button type="button" class="button secondary" data-archive-close>Cancel</button>
                    <button type="submit" class="button primary">Confirm archive</button>
                </div>
            </form>
        </div>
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
        } elseif ($rep['review_status'] === 'needs_review') {
            $pendingReports++;
        }
    }

    $latestPulseVal = null;
    $latestPulseDate = '';
    $latestPulseIso = '';
    foreach ($visitHistory ?? [] as $vh) {
        if ($latestPulseVal === null && !empty($vh['pulse'])) {
            $latestPulseVal = (int)$vh['pulse'];
            $latestPulseIso = (string)$vh['visit_date'];
            $latestPulseDate = display_date($latestPulseIso);
            break;
        }
    }
    foreach ($bp ?? [] as $bpr) {
        if (!empty($bpr['pulse']) && ($latestPulseIso === '' || (string)$bpr['visit_date'] >= $latestPulseIso)) {
            $latestPulseVal = (int)$bpr['pulse'];
            $latestPulseIso = (string)$bpr['visit_date'];
            $latestPulseDate = display_date($latestPulseIso);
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
        $deltaVal = (float)$tr['delta'];
        $deltaAbs = rtrim(rtrim(number_format(abs($deltaVal), 2, '.', ''), '0'), '.');
        $shortNote = $deltaVal < 0
            ? 'Down ' . $deltaAbs . ($tr['unit'] ? ' ' . $tr['unit'] : '')
            : ($deltaVal > 0
                ? 'Up ' . $deltaAbs . ($tr['unit'] ? ' ' . $tr['unit'] : '')
                : 'Unchanged');
        $changeRows[] = [
            'label' => $tr['name'],
            'prev' => (string)$tr['prior']['result_value'],
            'latest' => trim($tr['current']['result_value'] . ' ' . $tr['unit']),
            'note' => $shortNote,
            'dir' => $deltaVal < 0 ? 'down' : ($deltaVal > 0 ? 'up' : 'flat'),
            'href' => url('report', ['id' => (int)$tr['current']['id']]),
        ];
    }

    // Single-Focus Smart "Your Next Step" state (drives both Desktop Next Step card & Mobile Spotlight)
    $nameBits = preg_split('/\s+/', $fullNameTrim) ?: ['D'];
    $empInit = strtoupper(substr($nameBits[0], 0, 1) . (count($nameBits) > 1 ? substr((string)end($nameBits), 0, 1) : ''));
    $mobMustChangePw = !empty($user['must_change_password']);
    $repliedConsult = null;
    foreach ($myConsultations ?? [] as $mcItem) {
        $stMap = consultation_employee_status($mcItem);
        if ($stMap['key'] === 'replied') {
            $repliedConsult = $mcItem;
            break;
        }
    }
    $topFlagged = null;
    foreach ($sortedFindings as $sf) {
        $isOutOfRange = in_array((string)($sf['comparison'] ?? ''), ['above_range', 'below_range'], true)
            || trim((string)($sf['printed_flag'] ?? '')) !== '';
        if (!empty($sf['check_in_eligible']) && $isOutOfRange) {
            $topFlagged = $sf;
            break;
        }
    }

    if ($repliedConsult) {
        $nextStep = [
            'kicker' => 'Clinic reply',
            'tone' => 'reply',
            'title' => 'Clinic replied to your consultation',
            'sub' => consultation_reason_display($repliedConsult) . ' · ' . date_label(substr((string)$repliedConsult['last_activity_at'], 0, 10)),
            'cta' => 'Read clinic reply',
            'href' => url('consult', ['id' => $repliedConsult['id']]),
            'italic' => false,
        ];
    } elseif ($topFlagged) {
        $activeForTop = $openConsultByFinding[$topFlagged['finding_key']] ?? null;
        $nextStep = [
            'kicker' => 'Follow-up recommended',
            'tone' => 'flagged',
            'title' => 'Follow up on ' . $topFlagged['metric_name'] . ' · ' . trim($topFlagged['value_raw'] . ' ' . $topFlagged['unit']),
            'sub' => ($topFlagged['measured_at'] ? display_date($topFlagged['measured_at']) . ' · ' : '')
                . ($activeForTop ? 'Your consultation with the clinic is open.' : 'Flagged in your reviewed record — send a quick check-in to the clinic.'),
            'cta' => $activeForTop ? 'Open consultation' : 'Check in with clinic',
            'href' => $activeForTop
                ? url('consult', ['id' => $activeForTop['id']])
                : url('checkin', [
                    'kind' => $topFlagged['source_kind'],
                    'source_id' => $topFlagged['source_record_id'],
                    'item' => $topFlagged['source_item_key'],
                ]),
            'italic' => false,
        ];
    } elseif (!empty($returnedLabs)) {
        $nextStep = [
            'kicker' => 'Clinic request',
            'tone' => 'action',
            'title' => 'Check your lab report',
            'sub' => 'Read the clinic’s instructions, check your scan and resubmit the corrected report.',
            'cta' => 'Review corrections',
            'href' => url('report', ['id' => $returnedLabs[0]['id']]),
            'italic' => false,
        ];
    } elseif (!empty($labDrafts)) {
        $nextStep = [
            'kicker' => 'Lab results · ' . count($labDrafts) . ' unsent',
            'tone' => 'action',
            'title' => count($labDrafts) === 1 ? 'Finish your lab report' : 'Finish your lab reports',
            'sub' => 'Check the readings against each scan and submit the report for clinic review.',
            'cta' => count($labDrafts) === 1 ? 'Review & submit' : 'View drafts',
            'href' => count($labDrafts) === 1 ? url('report', ['id' => $labDrafts[0]['id']]) : url('reports'),
            'italic' => false,
        ];
    } elseif (!$stepProfileDone) {
        $nextStep = [
            'kicker' => 'Your next step · APE 1 of 3',
            'tone' => 'action',
            'title' => 'Complete your ' . $year . ' APE health profile',
            'sub' => 'Save your baseline medical history, allergies, and contact info before uploading lab results.',
            'cta' => 'Complete profile',
            'href' => url('profile', ['year' => $year]),
            'italic' => false,
        ];
    } elseif (!$stepLabsDone) {
        $nextStep = [
            'kicker' => 'Your next step · APE 2 of 3',
            'tone' => 'action',
            'title' => 'Upload your ' . $year . ' laboratory results',
            'sub' => 'Take a photo or upload a PDF of your lab report so the clinic can review it for your annual exam.',
            'cta' => 'Upload lab scan',
            'href' => url('intake', ['type' => 'laboratory', 'year' => $year]),
            'italic' => false,
        ];
    } elseif (!$stepAssessedDone) {
        $nextStep = [
            'kicker' => 'Your next step · APE 3 of 3',
            'tone' => 'waiting',
            'title' => 'Awaiting clinic APE assessment',
            'sub' => $pendingReports > 0
                ? ($pendingReports . ' uploaded ' . ($pendingReports === 1 ? 'report is' : 'reports are') . ' currently queued for clinic review.')
                : 'Your profile and labs are submitted. No action is needed while the clinic completes your exam.',
            'cta' => 'View APE profile',
            'href' => url('profile', ['year' => $year]),
            'italic' => false,
        ];
    } else {
        $nextStep = [
            'kicker' => 'All caught up',
            'tone' => 'done',
            'title' => $year . ' Annual Physical Exam complete',
            'sub' => 'Your profile, laboratory results, and clinic assessment are on file with DepEd RO I Clinic.',
            'cta' => 'View medical history',
            'href' => url('history'),
            'italic' => false,
        ];
    }

    $mobSpotlight = [
        'kicker' => $nextStep['kicker'],
        'tone' => $nextStep['tone'],
        'title' => $nextStep['title'],
        'sub' => $nextStep['sub'],
        'href' => $nextStep['href'],
        'italic' => false,
    ];
    if ($mobMustChangePw && $nextStep['tone'] === 'done') {
        $mobSpotlight = [
            'kicker' => 'Account security',
            'tone' => 'action',
            'title' => 'Temporary password',
            'sub' => 'Replace the default ICT password with your own',
            'href' => url('security', ['prompt' => 'password']) . '#update-password',
            'italic' => true,
        ];
    }
    $showMobPwFootnote = $mobMustChangePw && !$mobSpotlight['italic'];

    // Build real BP chart series (Daily BP Rounds + Clinic Visits, with APE baseline fallback if empty)
    $bpChartReadings = $bp ?? [];
    if (!$bpChartReadings && !empty($profile['systolic']) && !empty($profile['diastolic'])) {
        $bpChartReadings[] = [
            'visit_date' => !empty($profile['assessment_date']) ? (string)$profile['assessment_date'] : ($year . '-01-01'),
            'systolic' => (int)$profile['systolic'],
            'diastolic' => (int)$profile['diastolic'],
            'pulse' => !empty($profile['pulse']) ? (int)$profile['pulse'] : null,
            'source_label' => $year . ' APE',
        ];
    }
    $firstNameNice = ucfirst(strtolower((string)$nameBits[0]));
    $officeShort = trim((string)($employee['office'] ?: 'DepEd Regional Office I'));
    ?>

    <div class="emp-home">
        <!-- ==================== MOBILE EDITORIAL HEALTH HOME (<= 900px) ==================== -->
        <section class="emob-hero-shell" aria-label="Employee mobile dashboard">
            <!-- Quiet Editorial Mobile Header with Tasteful 44px Profile Avatar -->
            <header class="emob-nav">
                <a class="emob-id" href="<?= h(url('security')) ?>" aria-label="Account, avatar, and profile settings">
                    <span class="emob-av<?= !empty($employeeAvatarUrl) ? ' has-photo' : '' ?>">
                        <?php if (!empty($employeeAvatarUrl)): ?>
                            <img class="avatar-img" src="<?= h($employeeAvatarUrl) ?>" alt="<?= h($fullNameTrim) ?>">
                        <?php else: ?>
                            <?= h($empInit) ?>
                        <?php endif; ?>
                    </span>
                    <span class="emob-id-copy">
                        <strong class="emob-hello">Hi, <?= h($firstNameNice) ?></strong>
                        <span class="emob-office-sub"><?= h($officeShort) ?></span>
                    </span>
                </a>
                <div class="emob-nav-acts">
                    <?php if ($labScope) lab_bell(); ?>
                    <a class="emob-orb-btn<?= !empty($employeeConsultBadge) ? ' has-reply' : '' ?>" href="<?= h(url('consults')) ?>" aria-label="My consultations" title="My consultations">
                        <?php ui_icon('message', 'emob-orb-ic'); ?>
                        <?php if (!empty($employeeConsultBadge)): ?>
                            <span class="emob-orb-count"><?= (int)$employeeConsultBadge ?></span>
                        <?php endif; ?>
                    </a>
                    <a class="emob-orb-btn" href="<?= h(url('security')) ?>" aria-label="Appearance and account settings" title="Account &amp; settings">
                        <?php ui_icon('sliders', 'emob-orb-ic'); ?>
                    </a>
                    <form method="post">
                        <?= form_action('logout') ?>
                        <button type="submit" class="emob-orb-btn" aria-label="Sign out" title="Sign out">
                            <?php ui_icon('logout', 'emob-orb-ic'); ?>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Restrained Segmented Year Switcher + Search Labs Trigger -->
            <div class="emob-meta-bar">
                <nav class="emob-yr-pills" aria-label="Switch APE year">
                    <?php foreach ($yearTabs as $tabYear): ?>
                        <a class="emob-yr-pill<?= $tabYear === $year ? ' is-active' : '' ?>" href="<?= h(url('health', ['year' => $tabYear])) ?>"><?= $tabYear ?></a>
                    <?php endforeach; ?>
                </nav>
                <a class="emob-search-pill" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>" aria-label="Search lab results">
                    <?php ui_icon('search', 'emob-s-ic'); ?>
                    <span>Search labs</span>
                </a>
            </div>

            <?php if ($mobMustChangePw): ?>
                <div class="emob-pw-pill" data-pw-ribbon role="status">
                    <a class="emob-pw-link" href="<?= h(url('security', ['prompt' => 'password'])) ?>#update-password">
                        <?php ui_icon('lock', 'emob-pw-ic'); ?>
                        <span>Temporary password — <strong>Update</strong></span>
                    </a>
                    <button type="button" class="emob-pw-x" data-dismiss-pw-ribbon aria-label="Dismiss reminder for this session">×</button>
                </div>
            <?php endif; ?>

            <!-- Refined Architectural Health Status Card (Structured 3-Step Track + Open Hairline Vitals) -->
            <article class="emob-monolith is-tone-<?= h($nextStep['tone']) ?>" aria-label="Health status and next step">
                <div class="emob-mono-top">
                    <span class="emob-mono-kicker"><?= h($nextStep['kicker']) ?></span>
                    <a class="emob-mono-ape numeric" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <?= $apeStepsDone ?> of 3 complete
                    </a>
                </div>

                <!-- Crisp 3-Segment APE Progress Track -->
                <div class="emob-mono-segbar" aria-hidden="true">
                    <span class="emob-mono-seg<?= $stepProfileDone ? ' is-filled' : ' is-next' ?>"></span>
                    <span class="emob-mono-seg<?= $stepLabsDone ? ' is-filled' : ($stepProfileDone ? ' is-next' : '') ?>"></span>
                    <span class="emob-mono-seg<?= $stepAssessedDone ? ' is-filled' : ($stepLabsDone ? ' is-next' : '') ?>"></span>
                </div>

                <div class="emob-mono-copy">
                    <h2><?= h($nextStep['title']) ?></h2>
                    <p><?= h($nextStep['sub']) ?></p>
                </div>

                <!-- Open 3-Column Vitals Strip -->
                <div class="emob-vitals-strip" aria-label="Latest health summary">
                    <a class="emob-vital-cell" href="<?= h(url('history')) ?>">
                        <span class="emob-vital-lbl">Blood pressure</span>
                        <strong class="numeric"><?= h($latestBpText) ?></strong>
                        <small><?= $latestBpText !== '—' ? 'mmHg' : 'Not set' ?></small>
                    </a>
                    <a class="emob-vital-cell" href="<?= h(url('profile', ['year' => $year])) ?>">
                        <span class="emob-vital-lbl"><?= $latestPulseVal !== null ? 'Pulse' : 'BMI' ?></span>
                        <strong class="numeric"><?= $latestPulseVal !== null ? $latestPulseVal : h($bmiValStr) ?></strong>
                        <small><?= $latestPulseVal !== null ? 'bpm' : 'kg/m²' ?></small>
                    </a>
                    <a class="emob-vital-cell" href="<?= h(url('reports')) ?>">
                        <span class="emob-vital-lbl">Reports</span>
                        <strong class="numeric"><?= $totalReports ?></strong>
                        <small><?= $approvedReports ?> reviewed</small>
                    </a>
                </div>

                <a class="emob-mono-cta" href="<?= h($nextStep['href']) ?>">
                    <span><?= h($nextStep['cta']) ?></span>
                    <span class="emob-mono-arr" aria-hidden="true">→</span>
                </a>
            </article>

            <!-- Balanced Dual Tactile Quick-Action Cards -->
            <div class="emob-quick-pair" aria-label="Quick actions">
                <a class="emob-qcard" href="<?= h(url('intake', ['type' => 'laboratory', 'year' => $year])) ?>">
                    <span class="emob-qorb" aria-hidden="true"><?php ui_icon('camera', 'emob-q-ic'); ?></span>
                    <span class="emob-qcopy">
                        <strong>Scan &amp; upload</strong>
                        <small>Lab, ECG &amp; X-Ray</small>
                    </span>
                </a>
                <a class="emob-qcard" href="<?= h(url('consult_new')) ?>">
                    <span class="emob-qorb" aria-hidden="true"><?php ui_icon('message', 'emob-q-ic'); ?></span>
                    <span class="emob-qcopy">
                        <strong>Ask clinic</strong>
                        <small>Start consultation</small>
                    </span>
                </a>
            </div>

            <!-- Monochrome Icon Category Rail -->
            <nav class="emob-cat-rail" aria-label="Diagnostic records">
                <a class="emob-cat-chip" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>">
                    <?php ui_icon('flask', 'emob-cat-ic'); ?>
                    <span>Laboratory</span>
                </a>
                <a class="emob-cat-chip" href="<?= h(url('diagnostics', ['cat' => 'ecg', 'view' => 'results'])) ?>">
                    <?php ui_icon('ecg', 'emob-cat-ic'); ?>
                    <span>ECG</span>
                </a>
                <a class="emob-cat-chip" href="<?= h(url('diagnostics', ['cat' => 'xray', 'view' => 'results'])) ?>">
                    <?php ui_icon('xray', 'emob-cat-ic'); ?>
                    <span>X-Ray</span>
                </a>
                <a class="emob-cat-chip" href="<?= h(url('diagnostics', ['cat' => 'treatment', 'view' => 'results'])) ?>">
                    <?php ui_icon('visit', 'emob-cat-ic'); ?>
                    <span>Treatment</span>
                </a>
                <a class="emob-cat-chip" href="<?= h(url('profile', ['year' => $year])) ?>">
                    <?php ui_icon('calendar', 'emob-cat-ic'); ?>
                    <span>APE Profile</span>
                </a>
            </nav>
        </section>

        <!-- ==================== DESKTOP HEADER & METRICS (> 900px) ==================== -->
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

        <!-- Clean 4-Metric Real-Data Summary Strip (Desktop) -->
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

        <!-- Single-Focus Smart "Your Next Step" Card (Desktop; Mobile uses synchronized Obsidian Hero) -->
        <section class="emp-next-step is-<?= h($nextStep['tone']) ?>" aria-label="Your next step">
            <div class="emp-next-copy">
                <span class="emp-next-kicker"><?= h($nextStep['kicker']) ?></span>
                <h2><?= h($nextStep['title']) ?></h2>
                <p><?= h($nextStep['sub']) ?></p>
            </div>
            <a class="emp-next-cta" href="<?= h($nextStep['href']) ?>">
                <span><?= h($nextStep['cta']) ?></span>
                <span aria-hidden="true">→</span>
            </a>
        </section>

        <!-- ==================== MAIN WORKSPACE CONTENT ==================== -->
        <div class="emob-sheet">

        <?php
        // Build real-data Swiss MedTech Health Statistics & Variables for Employee My health
        $statCounts = ['laboratory' => 0, 'ecg' => 0, 'xray' => 0];
        foreach ($reports as $repCntRow) {
            $dtKey = (string)($repCntRow['document_type'] ?? 'laboratory');
            if (isset($statCounts[$dtKey])) {
                $statCounts[$dtKey]++;
            } else {
                $statCounts['laboratory']++;
            }
        }
        $empStatRaw = [
            ['label' => 'Labs', 'value' => $statCounts['laboratory']],
            ['label' => 'ECG', 'value' => $statCounts['ecg']],
            ['label' => 'X-Ray', 'value' => $statCounts['xray']],
            ['label' => 'Visits', 'value' => count($visitHistory ?? [])],
            ['label' => 'Consults', 'value' => count($myConsultations ?? [])],
        ];
        $empPeakVal = 0;
        $empPeakIdx = 0;
        foreach ($empStatRaw as $sIdx => $sItem) {
            if ($sItem['value'] > $empPeakVal) {
                $empPeakVal = $sItem['value'];
                $empPeakIdx = $sIdx;
            }
        }
        $empStatBars = [];
        foreach ($empStatRaw as $sIdx => $sItem) {
            $empStatBars[] = [
                'label' => $sItem['label'],
                'value' => $sItem['value'],
                'display' => (string)$sItem['value'],
                'active' => $empPeakVal > 0 && $sIdx === $empPeakIdx,
            ];
        }

        // Map top clinical findings by normalized metric key for real Variable tiles + actionable Check-in pills
        $findByNeed = static function (array $needles) use ($sortedFindings): ?array {
            foreach ($sortedFindings as $sf) {
                $nm = strtolower((string)($sf['metric_name'] ?? ''));
                foreach ($needles as $nd) {
                    if (str_contains($nm, $nd)) {
                        return $sf;
                    }
                }
            }
            return null;
        };
        $glucFinding = $findByNeed(['glucose', 'fbs', 'blood sugar']);
        $cholFinding = $findByNeed(['total cholesterol', 'cholesterol']);
        $bpFinding = $findByNeed(['blood pressure']);

        $smVariables = [];
        if ($latestPulseVal !== null) {
            $smVariables[] = [
                'label' => 'Heart Rate',
                'val' => (string)$latestPulseVal,
                'unit' => 'bpm',
                'meta' => $latestPulseDate,
                'icon' => 'heart',
                'href' => url('profile', ['year' => $year]),
                'finding' => null,
            ];
        }
        $smVariables[] = [
            'label' => 'Blood Pressure',
            'val' => $latestBpText,
            'unit' => $latestBpText !== '—' ? 'mmHg' : '',
            'meta' => $latestBpDate,
            'icon' => 'heart',
            'href' => url('profile', ['year' => $year]),
            'finding' => $bpFinding,
        ];
        if ($glucFinding) {
            $smVariables[] = [
                'label' => 'Glucose',
                'val' => (string)$glucFinding['value_raw'],
                'unit' => (string)$glucFinding['unit'],
                'meta' => !empty($glucFinding['measured_at']) ? display_date($glucFinding['measured_at']) : 'Reviewed lab',
                'icon' => 'drop',
                'href' => url('report', ['id' => (int)$glucFinding['source_record_id']]),
                'finding' => $glucFinding,
            ];
        }
        if ($cholFinding) {
            $smVariables[] = [
                'label' => 'Cholesterol',
                'val' => (string)$cholFinding['value_raw'],
                'unit' => (string)$cholFinding['unit'],
                'meta' => !empty($cholFinding['measured_at']) ? display_date($cholFinding['measured_at']) : 'Reviewed lab',
                'icon' => 'pulse',
                'href' => url('report', ['id' => (int)$cholFinding['source_record_id']]),
                'finding' => $cholFinding,
            ];
        }
        // Fill up to 4 clean variable tiles with additional real findings or BMI / Blood type
        foreach ($sortedFindings as $extraF) {
            if (count($smVariables) >= 4) {
                break;
            }
            $exKey = (string)$extraF['finding_key'];
            $already = false;
            foreach ($smVariables as $sv) {
                if (!empty($sv['finding']) && ($sv['finding']['finding_key'] ?? '') === $exKey) {
                    $already = true;
                    break;
                }
            }
            if ($already) {
                continue;
            }
            $smVariables[] = [
                'label' => (string)$extraF['metric_name'],
                'val' => (string)$extraF['value_raw'],
                'unit' => (string)$extraF['unit'],
                'meta' => !empty($extraF['measured_at']) ? display_date($extraF['measured_at']) : 'Reviewed',
                'icon' => 'pulse',
                'href' => ($extraF['source_kind'] ?? '') === 'lab_result'
                    ? url('report', ['id' => (int)$extraF['source_record_id']])
                    : url('profile', ['year' => $year]),
                'finding' => $extraF,
            ];
        }
        if (count($smVariables) < 4) {
            $smVariables[] = [
                'label' => $bmiValStr !== '—' ? 'Body Mass Index' : 'Blood Type',
                'val' => $bmiValStr !== '—' ? $bmiValStr : $bloodTypeBadge,
                'unit' => $bmiValStr !== '—' ? 'kg/m²' : '',
                'meta' => $year . ' APE profile',
                'icon' => 'pulse',
                'href' => url('profile', ['year' => $year]),
                'finding' => null,
            ];
        }
        $smVariables = array_slice($smVariables, 0, 4);
        $apeReadyPct = (int)round(($apeStepsDone / 3) * 100);
        $careRoster = $clinicCareTeam ?? [];
        ?>

        <!-- Clean 2-Column Workspace (Desktop) / Stacked Section Inside Sheet (Mobile) -->
        <div class="emp-grid">
            <div class="stack">
                <!-- Swiss-Medical Dual-Line Blood Pressure Trend Chart (Daily BP Rounds + Clinic Visits) -->
                <?php swiss_bp_trend_chart(
                    $bpChartReadings,
                    'Blood pressure trend',
                    'Daily BP Rounds & clinic visits',
                    url('history'),
                    'Full history'
                ); ?>

                <!-- Swiss-Medical "Your Statistic" Hatched Capsule Card + "Variables" Ice-Mist Grid -->
                <section class="sm-studio" id="clinical-findings" aria-label="Your health statistics and clinical variables">
                    <div class="sm-sec-head">
                        <h2>Your Statistic</h2>
                        <a class="sm-period-pill" href="<?= h(url('profile', ['year' => $year])) ?>"><?= $year ?> APE</a>
                    </div>

                    <div class="sm-ice-card sm-stat-card">
                        <div class="sm-card-top">
                            <div class="sm-card-id">
                                <span class="sm-white-orb" aria-hidden="true">
                                    <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 10h3.5l2-5 3.5 10 2-5h4"/></svg>
                                </span>
                                <strong>Health Records</strong>
                            </div>
                            <a class="sm-white-orb is-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>" aria-label="Open all diagnostics">•••</a>
                        </div>
                        <?php swiss_hatched_bars($empStatBars, 'Health records count across Laboratory, ECG, X-Ray, Visits, and Consultations', 'empStatHatch'); ?>
                    </div>

                    <div class="sm-sec-head is-sub">
                        <h3>Variables</h3>
                        <a class="sm-dots-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'results'])) ?>" aria-label="All laboratory results">•••</a>
                    </div>

                    <div class="sm-var-grid">
                        <?php foreach ($smVariables as $sv):
                            $svFind = $sv['finding'];
                            $svConsult = $svFind ? ($openConsultByFinding[$svFind['finding_key']] ?? null) : null;
                            $svEligible = $svFind && !empty($svFind['check_in_eligible']);
                        ?>
                            <article class="sm-ice-card sm-var-card">
                                <a class="sm-var-link" href="<?= h($sv['href']) ?>">
                                    <div class="sm-var-top">
                                        <span class="sm-white-orb is-sm" aria-hidden="true">
                                            <?php if ($sv['icon'] === 'heart'): ?>
                                                <svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor"><path d="M10 16.5s-6.2-3.7-6.2-8.2A3.7 3.7 0 0 1 10 5.9a3.7 3.7 0 0 1 6.2 2.4c0 4.5-6.2 8.2-6.2 8.2Z"/></svg>
                                            <?php elseif ($sv['icon'] === 'drop'): ?>
                                                <svg viewBox="0 0 20 20" width="13" height="13" fill="currentColor"><path d="M10 2.8S5 8.5 5 12.1a5 5 0 0 0 10 0C15 8.5 10 2.8 10 2.8Z"/></svg>
                                            <?php else: ?>
                                                <svg viewBox="0 0 20 20" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h3l2-4.5 3 9 2-4.5h4"/></svg>
                                            <?php endif; ?>
                                        </span>
                                        <span class="sm-var-lbl"><?= h($sv['label']) ?></span>
                                    </div>
                                    <div class="sm-var-numline numeric">
                                        <strong><?= h($sv['val']) ?></strong>
                                        <?php if ($sv['unit'] !== ''): ?><span><?= h($sv['unit']) ?></span><?php endif; ?>
                                    </div>
                                    <small class="sm-var-meta"><?= h($sv['meta']) ?></small>
                                </a>
                                <?php if ($svConsult): ?>
                                    <a class="sm-var-cta" href="<?= h(url('consult', ['id' => $svConsult['id']])) ?>">Open consult</a>
                                <?php elseif ($svEligible): ?>
                                    <a class="sm-var-cta is-dark" href="<?= h(url('checkin', [
                                        'kind' => $svFind['source_kind'],
                                        'source_id' => $svFind['source_record_id'],
                                        'item' => $svFind['source_item_key'],
                                    ])) ?>">Check in</a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Recent Reports -->
                <section class="card emp-card" aria-label="Recent reports">
                    <div class="emp-card-head">
                        <h2>Recent reports</h2>
                        <a class="text-link" href="<?= h(url('reports')) ?>">View all (<?= $totalReports ?>)</a>
                    </div>
                    <?php if ($reports): ?>
                        <ul class="emp-list emp-report-list">
                            <?php foreach (array_slice($reports, 0, 4) as $rep):
                                $repReviewed = ($rep['review_status'] ?? '') === 'reviewed';
                                $repDocType = (string)($rep['document_type'] ?? 'laboratory');
                                $repIcon = match ($repDocType) {
                                    'ecg' => 'ecg',
                                    'xray' => 'xray',
                                    'treatment' => 'visit',
                                    'laboratory' => 'flask',
                                    default => 'report',
                                };
                                $parsedXrayExam = ($repDocType === 'xray' && $repReviewed && function_exists('xray_parse_report'))
                                    ? xray_parse_report((string)($rep['interpretation'] ?? ''))['exam']
                                    : '';
                                $repTitle = match ($repDocType) {
                                    'xray' => $parsedXrayExam !== '' ? $parsedXrayExam : 'Chest X-Ray',
                                    'ecg' => 'ECG',
                                    'laboratory' => 'Laboratory',
                                    default => 'Clinical report',
                                };
                                $repDateRaw = $repReviewed
                                    ? (!empty($rep['report_date']) ? (string)$rep['report_date'] : substr((string)$rep['created_at'], 0, 10))
                                    : (!empty($rep['report_date']) ? (string)$rep['report_date'] : substr((string)$rep['created_at'], 0, 10));
                                $repMeta = [date_label($repDateRaw)];
                                if ($repReviewed && !empty($rep['report_no'])) {
                                    $repMeta[] = (string)$rep['report_no'];
                                } else {
                                    $repMeta[] = '#' . (int)$rep['id'];
                                }
                            ?>
                                <li>
                                    <a class="emp-report-row" href="<?= h(url('report', ['id' => $rep['id']])) ?>">
                                        <span class="emp-report-ic is-<?= h($repDocType) ?>" aria-hidden="true">
                                            <?php ui_icon($repIcon); ?>
                                        </span>
                                        <span class="emp-report-main">
                                            <strong><?= h($repTitle) ?></strong>
                                            <small><?= h(implode(' · ', $repMeta)) ?></small>
                                        </span>
                                        <span class="emp-report-end">
                                            <span class="emp-rstat <?= $repReviewed ? 'is-done' : 'is-pending' ?>"><?= $repReviewed ? 'Approved' : ($rep['review_status'] === 'returned' ? 'Returned' : 'Pending') ?></span>
                                            <span class="emp-chev" aria-hidden="true">›</span>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="emp-empty-copy">No reports uploaded yet. <a class="text-link" href="<?= h(url('intake', ['year' => $year])) ?>">Upload your first report</a>.</p>
                    <?php endif; ?>
                </section>

                <!-- Longitudinal Biomarker Sparklines (when multi-date approved labs exist) -->
                <?php $homeBioSeries = array_slice($bioTrends['series'] ?? [], 0, 4); ?>
                <?php if ($homeBioSeries): ?>
                    <section class="card emp-card emp-bio-card" aria-label="Longitudinal laboratory trends">
                        <div class="emp-card-head">
                            <div>
                                <h2>Lab biomarker trends</h2>
                                <small class="emp-card-sub">Clinic-approved readings across APE dates</small>
                            </div>
                            <a class="text-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'trends'])) ?>">Explore trends →</a>
                        </div>
                        <ul class="emp-list emp-bio-list">
                            <?php foreach ($homeBioSeries as $hIdx => $hs):
                                $hLatest = $hs['latest'];
                                $hDirArrow = $hs['direction'] === 'up' ? '↑' : ($hs['direction'] === 'down' ? '↓' : '→');
                                $hPct = $hs['pct_change'] !== null
                                    ? (' · ' . ($hs['pct_change'] > 0 ? '+' : '') . format_trend_number((float)$hs['pct_change']) . '%')
                                    : '';
                                $hFocusHref = url('diagnostics', ['cat' => 'laboratory', 'view' => 'trends', 'focus' => $hs['test_key']]);
                            ?>
                                <li class="emp-bio-item">
                                    <a class="emp-bio-link" href="<?= h($hFocusHref) ?>">
                                        <span class="emp-bio-copy">
                                            <strong><?= h($hs['name']) ?></strong>
                                            <small class="numeric"><?= h($hDirArrow . ' ' . $hs['delta_display'] . $hPct) ?></small>
                                        </span>
                                        <span class="emp-bio-spark" aria-hidden="true">
                                            <?php swiss_lab_sparkline_mini($hs, 'empHomeBio_' . $hIdx . '_' . $hs['series_id'], true); ?>
                                        </span>
                                        <span class="emp-bio-right">
                                            <span class="emp-bio-val numeric">
                                                <strong><?= h($hLatest['val_display']) ?></strong>
                                                <?php if ($hs['unit'] !== ''): ?><small><?= h($hs['unit']) ?></small><?php endif; ?>
                                            </span>
                                            <span class="emp-chev" aria-hidden="true">›</span>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php elseif ($changeRows): ?>
                    <section class="card emp-card" aria-label="Recent reading changes">
                        <div class="emp-card-head">
                            <h2>Recent changes</h2>
                            <a class="text-link" href="<?= h(url('diagnostics', ['cat' => 'laboratory', 'view' => 'trends'])) ?>">Compare all</a>
                        </div>
                        <ul class="emp-list">
                            <?php foreach ($changeRows as $cr):
                                $hasLink = $cr['href'] !== '';
                            ?>
                                <li class="emp-change-item">
                                    <?php if ($hasLink): ?>
                                        <a class="emp-change-link" href="<?= h($cr['href']) ?>">
                                    <?php else: ?>
                                        <div class="emp-change-link is-static">
                                    <?php endif; ?>
                                        <span class="emp-change-copy">
                                            <strong><?= h($cr['label']) ?></strong>
                                            <small><?= h($cr['note']) ?></small>
                                        </span>
                                        <span class="emp-change-right">
                                            <span class="emp-change-stack numeric">
                                                <strong><?= h($cr['latest']) ?></strong>
                                                <small>Prior <?= h($cr['prev']) ?></small>
                                            </span>
                                            <?php if ($hasLink): ?><span class="emp-chev" aria-hidden="true">›</span><?php endif; ?>
                                        </span>
                                    <?php if ($hasLink): ?>
                                        </a>
                                    <?php else: ?>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; ?>
            </div>

            <aside class="stack">
                <!-- Swiss-Medical Clinic Care Team & 22-Tick Coral APE Readiness Gauge -->
                <section class="sm-studio sm-care-panel" aria-label="DepEd RO I Clinic Care Team and APE Readiness">
                    <div class="sm-sec-head">
                        <h2>Clinic Care Team</h2>
                        <a class="sm-period-pill" href="<?= h(url('consult_new')) ?>">Message</a>
                    </div>

                    <?php if ($careRoster): ?>
                        <div class="sm-roster-grid">
                            <?php foreach (array_slice($careRoster, 0, 2) as $clin):
                                $cName = trim((string)($clin['display_name'] ?? 'Clinic Staff'));
                                $cBits = preg_split('/\s+/', $cName) ?: ['C'];
                                $cInit = strtoupper(substr($cBits[0], 0, 1) . (count($cBits) > 1 ? substr((string)end($cBits), 0, 1) : ''));
                                $isDoc = ($clin['role'] ?? '') === 'doctor';
                            ?>
                                <a class="sm-doc-card" href="<?= h(url('consult_new')) ?>">
                                    <div class="sm-doc-head">
                                        <span class="sm-doc-av<?= $isDoc ? ' is-doc' : '' ?>" aria-hidden="true"><?= h($cInit) ?></span>
                                        <strong class="sm-doc-name"><?= h($cName) ?></strong>
                                    </div>
                                    <span class="sm-doc-role">
                                        <i class="sm-cross-ic" aria-hidden="true">+</i>
                                        <span><?= $isDoc ? 'Clinic Physician' : 'Clinic Nurse' ?></span>
                                    </span>
                                    <div class="sm-doc-foot">
                                        <span class="sm-avail-pill">DepEd RO I</span>
                                        <span class="sm-doc-dots" aria-hidden="true">›</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Segmented Semi-Circular Coral Arc Gauge Card (APE Readiness) -->
                    <div class="sm-gauge-card">
                        <div class="sm-gauge-top">
                            <span class="sm-gauge-title">APE Readiness</span>
                            <span class="sm-gauge-tag"><?= $year ?> APE</span>
                        </div>
                        <?php swiss_arc_gauge(
                            $apeReadyPct,
                            $apeStepsDone . '/3',
                            'Steps',
                            $year . ' APE readiness: ' . $apeStepsDone . ' of 3 steps completed (' . $apeReadyPct . '%)'
                        ); ?>
                        <div class="sm-step-pills" aria-label="APE checklist milestones">
                            <span class="sm-step-chip<?= $stepProfileDone ? ' is-done' : '' ?>">Profile</span>
                            <span class="sm-step-chip<?= $stepLabsDone ? ' is-done' : '' ?>">Labs</span>
                            <span class="sm-step-chip<?= $stepAssessedDone ? ' is-done' : '' ?>">Exam</span>
                        </div>
                        <a class="sm-detail-pill-cta" href="<?= h(url('profile', ['year' => $year])) ?>">
                            <span>Detailed APE Profile</span>
                            <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 14 14 6M8 6h6v6"/></svg>
                        </a>
                    </div>

                    <!-- Matte Obsidian Pill CTA Bar (Reference Bottom Pill Accent) -->
                    <a class="sm-obsidian-pill" href="<?= h(url('consult_new')) ?>">
                        <span>Request consultation</span>
                        <span class="sm-obsidian-orb" aria-hidden="true">
                            <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 5l5 5-5 5"/></svg>
                        </span>
                    </a>
                </section>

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
                                        <span class="emp-chev" aria-hidden="true">›</span>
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
                        <a class="emp-foot-link" href="<?= h(url('history')) ?>">
                            <span>Past medical history</span>
                            <span class="emp-chev" aria-hidden="true">›</span>
                        </a>
                    </div>
                </section>
            </aside>
        </div>
        </div>
    </div>
<?php endif; ?>
