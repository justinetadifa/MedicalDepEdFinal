<?php
/**
 * Dedicated Past Medical History Bento Screen (?page=history).
 * - Employee view: Personal longitudinal medical history, portrait identity card, APE readiness tick ring,
 *   vitals trend, history coverage bar, filterable timeline, 2x2 clinical background tiles, and multi-year archive.
 * - Clinic view (?page=history&id=<employee_id>): Same sleek view embedded under Employee Chart tabs
 *   with clinician-level visit details and print summary support.
 */

$hData = $historyData;
$nameParts = preg_split('/\s+/', trim((string)$employee['full_name'])) ?: ['E'];
$empInitials = strtoupper(substr($nameParts[0], 0, 1) . (count($nameParts) > 1 ? substr((string)end($nameParts), 0, 1) : ''));
$divInfo = office_division((string)$employee['office']);
$avatarUrl = $employeeAvatarUrl ?? null;

$subIdentity = [];
if ($hData['age'] !== null) {
    $subIdentity[] = $hData['age'] . ' yrs';
}
if (!empty($employee['sex'])) {
    $subIdentity[] = $employee['sex'];
}
if ($hData['blood_type'] !== '') {
    $subIdentity[] = 'Blood ' . $hData['blood_type'];
}
$subIdentityLine = $subIdentity ? implode(' · ', $subIdentity) : $employee['employee_no'];

// Precompute 36-tick radial SVG gauge geometry (pure geometry, zero inline CSS styles).
$totalTicks = 36;
$activeTicks = (int)round(($hData['ape_score_pct'] / 100) * $totalTicks);
$gaugeTicks = [];
for ($i = 0; $i < $totalTicks; $i++) {
    $deg = -90 + ($i * (360 / $totalTicks));
    $rad = deg2rad($deg);
    $x1 = round(110 + 74 * cos($rad), 2);
    $y1 = round(110 + 74 * sin($rad), 2);
    $x2 = round(110 + 94 * cos($rad), 2);
    $y2 = round(110 + 94 * sin($rad), 2);
    $cls = 'pmh-tick';
    if ($i < $activeTicks) {
        $cls = ($i >= max(0, $activeTicks - 4)) ? 'pmh-tick is-gold' : 'pmh-tick is-active';
    }
    $gaugeTicks[] = ['x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2, 'cls' => $cls];
}

// Precompute stepped vitals bar chart (14 slots; real pulse/systolic history when available).
$vitalSlots = 14;
$series = $hData['vital_series'];
$chartBars = [];
$hasVitalBars = count($series) > 0;
if ($hasVitalBars) {
    $values = [];
    foreach ($series as $pt) {
        $values[] = $pt['pulse'] ?? $pt['systolic'] ?? 75;
    }
    $minV = max(40, min($values) - 12);
    $maxV = max($minV + 20, max($values) + 8);
    $padLeft = max(0, $vitalSlots - count($series));
    for ($s = 0; $s < $vitalSlots; $s++) {
        $idx = $s - $padLeft;
        if ($idx < 0) {
            $chartBars[] = ['h' => 14, 'active' => false, 'gold' => false];
        } else {
            $val = $values[$idx];
            $norm = ($val - $minV) / ($maxV - $minV);
            $barH = (int)round(18 + max(0.0, min(1.0, $norm)) * 46);
            $chartBars[] = ['h' => $barH, 'active' => true, 'gold' => $idx === count($series) - 1];
        }
    }
} else {
    $placeholderHeights = [20, 26, 22, 30, 24, 28, 20, 26, 32, 24, 28, 22, 26, 20];
    foreach ($placeholderHeights as $ph) {
        $chartBars[] = ['h' => $ph, 'active' => false, 'gold' => false];
    }
}

// Precompute 40 vertical tick segments for Medical History Coverage bar.
$segTotal = 40;
$segActive = (int)round(($hData['coverage_pct'] / 100) * $segTotal);

// Helper to summarize multi-year free-text clinical lists concisely for the 2x2 Bento tiles.
$isNegativeNote = static fn(string $text): bool => preg_match('/\A(?:none(?:\s+(?:reported|recorded|known))?|n\/?a|nil|no\s+known(?:\s+\w+)*|[-—]+)\z/i', trim($text)) === 1;
$summarizeList = static function (array $items, string $emptyLabel) use ($isNegativeNote): array {
    if (!$items) {
        return ['count' => 0, 'headline' => 'None', 'preview' => $emptyLabel, 'has' => false];
    }
    $latest = trim((string)$items[0]['text']);
    if ($isNegativeNote($latest)) {
        return ['count' => 0, 'headline' => 'None', 'preview' => $latest, 'has' => false, 'year' => (int)$items[0]['year']];
    }
    $parts = array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $latest) ?: []), static fn(string $p): bool => $p !== '' && !$isNegativeNote($p)));
    $count = max(1, count($parts));
    $headline = $count === 1 ? '1 item' : $count . ' items';
    return [
        'count' => $count,
        'headline' => $headline,
        'preview' => mb_strimwidth($latest, 0, 74, '…'),
        'has' => true,
        'year' => (int)$items[0]['year'],
    ];
};

$condTile = $summarizeList($hData['conditions'], 'No chronic or past conditions recorded');
$allergyTile = $summarizeList($hData['allergies'], 'No drug or food allergies recorded');
$medTile = $summarizeList($hData['medications'], 'No maintenance medications recorded');
if (!$medTile['has'] && !empty($hData['visit_prescriptions'])) {
    $rxFirst = (string)$hData['visit_prescriptions'][0]['text'];
    $medTile = [
        'count' => count($hData['visit_prescriptions']),
        'headline' => count($hData['visit_prescriptions']) . ' Rx',
        'preview' => mb_strimwidth($rxFirst, 0, 74, '…'),
        'has' => true,
    ];
}
$surgCount = count($hData['surgeries']) + count($hData['family_history']);
?>

<?php if ($clinic): ?>
    <?php require __DIR__ . '/chart-heading.php'; ?>
<?php else: ?>
    <a class="text-link" href="<?= h(url('health')) ?>">← Back to My health</a>
    <div class="page-heading pmh-page-head">
        <div>
            <h1>Past medical history</h1>
            <p>Your longitudinal health background, past conditions, allergies, clinic visits, and annual exams in one structured view.</p>
        </div>
        <div class="actions">
            <a class="button secondary" href="<?= h(url('profile', ['year' => $year])) ?>">Update APE profile</a>
            <button type="button" class="pmh-print-btn" data-print-page><?php ui_icon('print'); ?><span>Print summary</span></button>
        </div>
    </div>
<?php endif; ?>

<div class="pmh-stage">
    <!-- ==================== ROW 1: 3-COLUMN ASYMMETRIC BENTO GRID ==================== -->
    <div class="pmh-top-grid">

        <!-- 1. Portrait Identity Hero Card (Aligned to Swiss MedTech warm stone + obsidian + champagne gold) -->
        <section class="pmh-card pmh-portrait-card<?= $avatarUrl ? ' has-photo' : '' ?>" aria-label="Employee portrait and identity">
            <?php if ($avatarUrl): ?>
                <img class="pmh-portrait-photo" src="<?= h($avatarUrl) ?>" alt="<?= h($employee['full_name']) ?>">
                <div class="pmh-portrait-scrim" aria-hidden="true"></div>
            <?php else: ?>
                <div class="pmh-portrait-studio" aria-hidden="true">
                    <span class="pmh-studio-ring"></span>
                    <span class="pmh-studio-monogram"><?= h($empInitials) ?></span>
                </div>
            <?php endif; ?>

            <div class="pmh-portrait-top">
                <div class="pmh-portrait-id">
                    <h2><?= h($employee['full_name']) ?></h2>
                    <p><?= h($subIdentityLine) ?></p>
                    <span class="pmh-div-tag"><?= h($divInfo['short']) ?> · <?= h($employee['employee_no']) ?></span>
                </div>
                <a class="pmh-icon-circle" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('security')) ?>"
                   title="<?= $clinic ? 'Edit employee APE profile' : 'Upload or change profile picture' ?>"
                   aria-label="<?= $clinic ? 'Edit employee APE profile' : 'Upload or change profile picture' ?>">
                    <?php ui_icon($clinic ? 'arrow-up-right' : 'camera'); ?>
                </a>
            </div>

            <div class="pmh-portrait-foot">
                <div class="pmh-glass-dock">
                    <a class="pmh-glass-btn" href="<?= h($clinic ? url('chart', ['id' => $employee['id'], 'section' => 'laboratory']) : url('reports')) ?>" title="Lab reports" aria-label="Lab reports"><?php ui_icon('report'); ?></a>
                    <a class="pmh-glass-btn" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('profile', ['year' => $year])) ?>" title="APE health profile" aria-label="APE health profile"><?php ui_icon('calendar'); ?></a>
                    <a class="pmh-glass-btn" href="<?= h($clinic ? url('visit_new', ['employee' => $employee['id']]) : url('consults')) ?>" title="<?= $clinic ? 'Record clinic visit' : 'My consultations' ?>" aria-label="<?= $clinic ? 'Record clinic visit' : 'My consultations' ?>"><?php ui_icon($clinic ? 'visit' : 'message'); ?></a>
                </div>
                <?php if (!$clinic && !$avatarUrl): ?>
                    <a class="pmh-add-photo-pill" href="<?= h(url('security')) ?>">+ Add photo</a>
                <?php elseif (!$clinic): ?>
                    <a class="pmh-add-photo-pill is-subtle" href="<?= h(url('security')) ?>">Change photo</a>
                <?php endif; ?>
            </div>
        </section>

        <!-- 2. Last Check-Up & APE Readiness Radial Tick Gauge Card -->
        <section class="pmh-card pmh-score-card" aria-label="Annual check-up readiness">
            <header class="pmh-card-head">
                <div class="pmh-head-left">
                    <span class="pmh-head-orb"><?php ui_icon('health'); ?></span>
                    <h3>Last Check-Up</h3>
                </div>
                <span class="pmh-head-chip"><?= h($hData['last_checkup_date'] ? display_date($hData['last_checkup_date']) : $year . ' APE') ?></span>
            </header>

            <div class="pmh-gauge-wrap">
                <svg class="pmh-gauge-svg" viewBox="0 0 220 220" width="210" height="210" role="img" aria-label="<?= $hData['ape_score_pct'] ?> percent annual exam readiness">
                    <?php foreach ($gaugeTicks as $t): ?>
                        <line x1="<?= $t['x1'] ?>" y1="<?= $t['y1'] ?>" x2="<?= $t['x2'] ?>" y2="<?= $t['y2'] ?>" class="<?= $t['cls'] ?>" />
                    <?php endforeach; ?>
                </svg>
                <div class="pmh-gauge-center">
                    <strong class="numeric"><?= (int)$hData['ape_score_pct'] ?>%</strong>
                    <span><?= $year ?> APE Ready</span>
                    <small><?= (int)$hData['ape_steps_done'] ?> of 3 steps done</small>
                </div>
            </div>

            <a class="pmh-insight-bar" href="<?= h($hData['banner_url']) ?>">
                <span class="pmh-insight-orb" aria-hidden="true"><?php ui_icon('check'); ?></span>
                <span class="pmh-insight-copy">
                    <strong><?= h($hData['banner_title']) ?></strong>
                    <small><?= h($hData['banner_text']) ?></small>
                </span>
                <span class="pmh-insight-go" aria-hidden="true">→</span>
            </a>
        </section>

        <!-- 3. Right Stacked Vitals Trend + History Documentation Coverage -->
        <div class="pmh-right-stack">
            <!-- 3A: Heart Rate & Blood Pressure Trend Card -->
            <section class="pmh-card pmh-vitals-card" aria-label="Heart rate and blood pressure trend">
                <header class="pmh-card-head">
                    <div class="pmh-head-left">
                        <span class="pmh-head-orb is-gold"><?php ui_icon('health'); ?></span>
                        <h3>Heart Rate &amp; Pressure</h3>
                    </div>
                    <span class="pmh-head-meta"><?= h($hData['latest_vital_date'] ?: 'No readings yet') ?></span>
                </header>
                <div class="pmh-vital-readout">
                    <?php if ($hData['latest_pulse'] !== null): ?>
                        <strong class="numeric"><?= (int)$hData['latest_pulse'] ?> <span>bpm</span></strong>
                        <?php if ($hData['latest_bp'] !== null): ?>
                            <span class="pmh-vital-tag">BP <?= h($hData['latest_bp']) ?> mmHg</span>
                        <?php endif; ?>
                    <?php elseif ($hData['latest_bp'] !== null): ?>
                        <strong class="numeric"><?= h($hData['latest_bp']) ?> <span>mmHg</span></strong>
                        <span class="pmh-vital-tag">Latest BP</span>
                    <?php else: ?>
                        <strong class="numeric">—</strong>
                        <span class="pmh-vital-tag">Awaiting clinic vitals</span>
                    <?php endif; ?>
                </div>
                <svg class="pmh-step-chart" viewBox="0 0 364 68" preserveAspectRatio="none" aria-hidden="true">
                    <?php foreach ($chartBars as $idx => $bar):
                        $bx = $idx * 26;
                        $by = 68 - $bar['h'];
                        $bCls = $bar['gold'] ? 'pmh-bar is-gold' : ($bar['active'] ? 'pmh-bar is-active' : 'pmh-bar');
                    ?>
                        <rect x="<?= $bx ?>" y="<?= $by ?>" width="22" height="<?= $bar['h'] ?>" rx="5" class="<?= $bCls ?>" />
                    <?php endforeach; ?>
                </svg>
                <small class="pmh-card-foot-note">
                    <?= $hasVitalBars
                        ? 'Plotted from ' . count($series) . ' chronological clinic &amp; APE reading' . (count($series) === 1 ? '' : 's') . '.'
                        : 'Chronological pulse and blood pressure bars populate automatically as visits and APE vitals are saved.' ?>
                </small>
            </section>

            <!-- 3B: Medical History Coverage Progress Card -->
            <section class="pmh-card pmh-coverage-card" aria-label="Medical history documentation coverage">
                <header class="pmh-card-head">
                    <div class="pmh-head-left">
                        <span class="pmh-head-orb is-dark"><?php ui_icon('history'); ?></span>
                        <h3>History Coverage</h3>
                    </div>
                    <span class="pmh-head-meta"><?= (int)$hData['covered_count'] ?> / <?= (int)$hData['coverage_total'] ?> domains</span>
                </header>
                <div class="pmh-cov-row">
                    <strong class="numeric"><?= (int)$hData['coverage_pct'] ?>%</strong>
                    <span class="pmh-cov-sub">
                        <?= (int)$hData['visits_count'] ?> visit<?= $hData['visits_count'] === 1 ? '' : 's' ?> ·
                        <?= (int)$hData['reports_count'] ?> lab<?= $hData['reports_count'] === 1 ? '' : 's' ?> ·
                        <?= count($hData['profiles']) ?> APE yr<?= count($hData['profiles']) === 1 ? '' : 's' ?>
                    </span>
                </div>
                <div class="pmh-seg-bar" role="img" aria-label="<?= (int)$hData['coverage_pct'] ?> percent of medical history domains recorded">
                    <?php for ($i = 0; $i < $segTotal; $i++):
                        $sCls = 'pmh-seg';
                        if ($i < $segActive) {
                            $sCls = ($i >= max(0, $segActive - 5)) ? 'pmh-seg is-gold' : 'pmh-seg is-on';
                        }
                    ?>
                        <span class="<?= $sCls ?>"></span>
                    <?php endfor; ?>
                </div>
            </section>
        </div>
    </div>

    <!-- ==================== ROW 2: TIMELINE + 2x2 CLINICAL BACKGROUND QUAD ==================== -->
    <div class="pmh-bottom-grid">

        <!-- Left: Chronological Medical Record Timeline (Filterable) -->
        <section class="pmh-card pmh-timeline-card" data-pmh-timeline-scope aria-label="Chronological medical record timeline">
            <header class="pmh-card-head pmh-timeline-head">
                <div class="pmh-head-left">
                    <span class="pmh-head-orb"><?php ui_icon('report'); ?></span>
                    <div>
                        <h3>Medical Record Timeline</h3>
                        <small>Chronological visits, approved lab panels, annual exams, and consultations</small>
                    </div>
                </div>
                <div class="pmh-filter-pills" role="group" aria-label="Filter timeline by record type">
                    <button type="button" class="pmh-fpill is-active" data-pmh-filter="all">All <span><?= count($hData['timeline']) ?></span></button>
                    <button type="button" class="pmh-fpill" data-pmh-filter="visit">Visits</button>
                    <button type="button" class="pmh-fpill" data-pmh-filter="lab">Labs</button>
                    <button type="button" class="pmh-fpill" data-pmh-filter="ape">APE</button>
                    <button type="button" class="pmh-fpill" data-pmh-filter="consult">Consults</button>
                </div>
            </header>

            <?php if ($hData['timeline']): ?>
                <ol class="pmh-timeline-list">
                    <?php foreach ($hData['timeline'] as $ev): ?>
                        <li class="pmh-tl-item is-<?= h($ev['type']) ?>" data-pmh-type="<?= h($ev['type']) ?>">
                            <div class="pmh-tl-date">
                                <time><?= h($ev['date_label']) ?></time>
                                <span><?= h($ev['tag']) ?></span>
                            </div>
                            <div class="pmh-tl-rail" aria-hidden="true">
                                <span class="pmh-tl-node is-<?= h($ev['type']) ?>"></span>
                            </div>
                            <div class="pmh-tl-card">
                                <span class="pmh-tl-ic is-<?= h($ev['type']) ?>" aria-hidden="true">
                                    <?php ui_icon(match ($ev['type']) {
                                        'visit' => 'visit',
                                        'lab' => 'report',
                                        'ape' => 'calendar',
                                        default => 'message',
                                    }); ?>
                                </span>
                                <div class="pmh-tl-body">
                                    <div class="pmh-tl-top">
                                        <strong><?= h($ev['title']) ?></strong>
                                        <span class="pmh-tl-badge is-<?= h($ev['type']) ?>"><?= h($ev['badge']) ?></span>
                                    </div>
                                    <p><?= h($ev['subtitle']) ?></p>
                                    <?php if ($ev['meta'] !== ''): ?>
                                        <small><?= h($ev['meta']) ?></small>
                                    <?php endif; ?>
                                </div>
                                <?php if ($ev['href'] !== ''): ?>
                                    <a class="pmh-tl-go" href="<?= h($ev['href']) ?>" aria-label="Open <?= h($ev['title']) ?>">→</a>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p class="pmh-tl-empty-filter" data-pmh-empty hidden>No records of this type yet.</p>
            <?php else: ?>
                <div class="consult-empty-box">
                    <span class="consult-empty-orb" aria-hidden="true"><?php ui_icon('history'); ?></span>
                    <h3>No medical history events yet</h3>
                    <p>Completed APE health profiles, approved laboratory reports, clinic visits, and consultations will appear here in chronological order.</p>
                    <a class="consult-empty-cta" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('profile', ['year' => $year])) ?>">Complete APE profile →</a>
                </div>
            <?php endif; ?>
        </section>

        <!-- Right: 2x2 Past Medical Background Bento Tiles -->
        <div class="pmh-quad-grid" aria-label="Past medical background summary">
            <!-- Tile 1: Known Conditions -->
            <article class="pmh-card pmh-quad-tile<?= $condTile['has'] ? ' has-data' : '' ?>">
                <div class="pmh-quad-top">
                    <span>Past Conditions</span>
                    <i class="pmh-quad-ic is-dark" aria-hidden="true"><?php ui_icon('health'); ?></i>
                </div>
                <strong class="pmh-quad-val"><?= h($condTile['headline']) ?></strong>
                <p class="pmh-quad-desc"><?= h($condTile['preview']) ?></p>
                <div class="pmh-mini-bars" aria-hidden="true">
                    <span class="<?= $condTile['count'] >= 1 ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $condTile['count'] >= 2 ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $condTile['count'] >= 3 ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $condTile['count'] >= 4 ? 'is-gold' : '' ?>"></span>
                </div>
            </article>

            <!-- Tile 2: Allergies -->
            <article class="pmh-card pmh-quad-tile<?= $allergyTile['has'] ? ' is-alert-tile' : '' ?>">
                <div class="pmh-quad-top">
                    <span>Allergies</span>
                    <i class="pmh-quad-ic is-warn" aria-hidden="true"><?php ui_icon('alert'); ?></i>
                </div>
                <strong class="pmh-quad-val"><?= h($allergyTile['headline']) ?></strong>
                <p class="pmh-quad-desc"><?= h($allergyTile['preview']) ?></p>
                <div class="pmh-mini-bars" aria-hidden="true">
                    <span class="<?= $allergyTile['count'] >= 1 ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $allergyTile['count'] >= 2 ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $allergyTile['count'] >= 3 ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $allergyTile['count'] >= 4 ? 'is-dark' : '' ?>"></span>
                </div>
            </article>

            <!-- Tile 3: Maintenance Medications -->
            <article class="pmh-card pmh-quad-tile">
                <div class="pmh-quad-top">
                    <span>Medications</span>
                    <i class="pmh-quad-ic is-gold" aria-hidden="true"><?php ui_icon('visit'); ?></i>
                </div>
                <strong class="pmh-quad-val"><?= h($medTile['headline']) ?></strong>
                <p class="pmh-quad-desc"><?= h($medTile['preview']) ?></p>
                <div class="pmh-mini-bars" aria-hidden="true">
                    <span class="<?= $medTile['count'] >= 1 ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $medTile['count'] >= 2 ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $medTile['count'] >= 3 ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $medTile['count'] >= 4 ? 'is-dark' : '' ?>"></span>
                </div>
            </article>

            <!-- Tile 4: Weight / BMI & Surgical/Family History -->
            <article class="pmh-card pmh-quad-tile">
                <div class="pmh-quad-top">
                    <span>Body &amp; Family</span>
                    <i class="pmh-quad-ic is-mint" aria-hidden="true"><?php ui_icon('users'); ?></i>
                </div>
                <strong class="pmh-quad-val numeric">
                    <?= $hData['weight_kg'] !== null ? h(rtrim(rtrim(number_format($hData['weight_kg'], 1), '0'), '.') . ' kg') : ($hData['bmi'] !== null ? h('BMI ' . $hData['bmi']) : '—') ?>
                </strong>
                <p class="pmh-quad-desc">
                    <?php
                    $bodyBits = [];
                    if ($hData['bmi'] !== null) $bodyBits[] = 'BMI ' . $hData['bmi'];
                    if ($hData['surgeries']) $bodyBits[] = 'Past surgery/hosp. noted';
                    if ($hData['family_history']) $bodyBits[] = 'Family history noted';
                    echo h($bodyBits ? implode(' · ', $bodyBits) : 'No height, weight, or family history recorded yet');
                    ?>
                </p>
                <div class="pmh-mini-bars" aria-hidden="true">
                    <span class="<?= $hData['weight_kg'] !== null ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $hData['bmi'] !== null ? 'is-dark' : '' ?>"></span>
                    <span class="<?= $hData['surgeries'] ? 'is-gold' : '' ?>"></span>
                    <span class="<?= $hData['family_history'] ? 'is-gold' : '' ?>"></span>
                </div>
            </article>
        </div>
    </div>

    <!-- ==================== ROW 3: YEAR-BY-YEAR STRUCTURED PAST MEDICAL HISTORY ARCHIVE ==================== -->
    <section class="pmh-card pmh-archive-card" aria-label="Structured multi-year past medical history archive">
        <header class="pmh-card-head">
            <div class="pmh-head-left">
                <span class="pmh-head-orb is-dark"><?php ui_icon('calendar'); ?></span>
                <div>
                    <h3>Year-by-Year Past Medical History Archive</h3>
                    <small>Complete unabbreviated background declarations and clinician assessments across annual exams</small>
                </div>
            </div>
            <a class="office-focus-link" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('profile', ['year' => $year])) ?>">
                <?= $clinic ? 'Edit ' . $year . ' APE profile →' : 'Update ' . $year . ' history →' ?>
            </a>
        </header>

        <?php if ($hData['profiles']): ?>
            <div class="pmh-archive-list">
                <?php foreach ($hData['profiles'] as $idx => $prof): ?>
                    <details class="pmh-year-block" <?= $idx === 0 ? 'open' : '' ?>>
                        <summary class="pmh-year-head">
                            <span class="pmh-year-pill"><?= (int)$prof['ape_year'] ?> APE</span>
                            <strong><?= !empty($prof['assessed_at']) ? 'Clinician assessed · ' . h(date_label($prof['assessment_date'] ?: substr((string)$prof['assessed_at'], 0, 10))) : 'Employee health profile saved' ?></strong>
                            <small>
                                <?php
                                $vQuick = [];
                                if ($prof['systolic'] !== null && $prof['diastolic'] !== null) $vQuick[] = 'BP ' . $prof['systolic'] . '/' . $prof['diastolic'];
                                if ($prof['pulse'] !== null) $vQuick[] = $prof['pulse'] . ' bpm';
                                if ($prof['blood_type'] !== '') $vQuick[] = 'Blood ' . $prof['blood_type'];
                                echo h($vQuick ? implode(' · ', $vQuick) : 'Baseline vitals pending');
                                ?>
                            </small>
                            <span class="division-chevron" aria-hidden="true">▾</span>
                        </summary>
                        <dl class="pmh-history-grid">
                            <div>
                                <dt>Past &amp; chronic conditions</dt>
                                <dd><?= h(trim((string)$prof['conditions_reported']) ?: 'None recorded') ?></dd>
                            </div>
                            <div>
                                <dt>Allergies</dt>
                                <dd><?= h(trim((string)$prof['allergies']) ?: 'None recorded') ?></dd>
                            </div>
                            <div>
                                <dt>Maintenance medications</dt>
                                <dd><?= h(trim((string)$prof['medications']) ?: 'None recorded') ?></dd>
                            </div>
                            <div>
                                <dt>Surgeries &amp; hospitalizations</dt>
                                <dd><?= h(trim((string)$prof['surgery_hospitalization']) ?: 'None recorded') ?></dd>
                            </div>
                            <div>
                                <dt>Family medical history</dt>
                                <dd><?= h(trim((string)$prof['family_history']) ?: 'None recorded') ?></dd>
                            </div>
                            <div>
                                <dt>Lifestyle &amp; preventive screenings</dt>
                                <dd>
                                    <?php
                                    $ls = trim((string)$prof['lifestyle']);
                                    $sc = trim((string)$prof['screening_history']);
                                    echo h(($ls !== '' || $sc !== '') ? trim($ls . ($ls !== '' && $sc !== '' ? ' · ' : '') . $sc) : 'None recorded');
                                    ?>
                                </dd>
                            </div>
                            <?php if (trim((string)$prof['clinical_assessment']) !== ''): ?>
                                <div class="is-full-span">
                                    <dt>Clinician assessment<?= !empty($prof['assessor']) ? ' (' . h($prof['assessor']) . ')' : '' ?></dt>
                                    <dd><?= nl2br(h(trim((string)$prof['clinical_assessment']))) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="pmh-archive-empty">
                <p>No annual physical exam history has been recorded yet. Start by completing the <?= $year ?> APE health profile to document allergies, past conditions, medications, surgeries, and family history.</p>
            </div>
        <?php endif; ?>
    </section>
</div>
