<?php
/**
 * Past Medical History Screen (?page=history).
 * Clean, distraction-free longitudinal medical background, chronological timeline,
 * and year-by-year APE archive (zero decorative fake gauges or placeholder bars).
 */

$hData = $historyData;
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
$subIdentity[] = $employee['employee_no'];

$isNegativeNote = static fn(string $text): bool => preg_match('/\A(?:none(?:\s+(?:reported|recorded|known))?|n\/?a|nil|no\s+known(?:\s+\w+)*|[-—]+)\z/i', trim($text)) === 1;
$latestText = static function (array $items, string $fallback) use ($isNegativeNote): string {
    if (!$items) {
        return $fallback;
    }
    $val = trim((string)$items[0]['text']);
    if ($val === '' || $isNegativeNote($val)) {
        return 'None recorded';
    }
    return mb_strimwidth($val, 0, 110, '…');
};

$condSummary = $latestText($hData['conditions'], 'None recorded');
$allergySummary = $latestText($hData['allergies'], 'None recorded');
$medSummary = $latestText($hData['medications'], 'None recorded');
if ($medSummary === 'None recorded' && !empty($hData['visit_prescriptions'])) {
    $medSummary = mb_strimwidth((string)$hData['visit_prescriptions'][0]['text'], 0, 110, '…');
}
$vitalsBits = [];
if ($hData['latest_bp'] !== null) {
    $vitalsBits[] = 'BP ' . $hData['latest_bp'] . ' mmHg';
}
if ($hData['latest_pulse'] !== null) {
    $vitalsBits[] = $hData['latest_pulse'] . ' bpm';
}
if ($hData['weight_kg'] !== null) {
    $vitalsBits[] = rtrim(rtrim(number_format((float)$hData['weight_kg'], 1), '0'), '.') . ' kg';
}
if ($hData['bmi'] !== null) {
    $vitalsBits[] = 'BMI ' . $hData['bmi'];
}
$vitalsSummary = $vitalsBits ? implode(' · ', $vitalsBits) : 'No vitals recorded yet';
?>

<?php if ($clinic): ?>
    <?php require __DIR__ . '/chart-heading.php'; ?>
<?php else: ?>
    <a class="text-link" href="<?= h(url('health')) ?>">← Back to My health</a>
    <div class="page-heading">
        <div>
            <h1>Past medical history</h1>
            <p><?= h($employee['full_name']) ?> · <?= h(implode(' · ', $subIdentity)) ?></p>
        </div>
        <div class="actions">
            <a class="button secondary" href="<?= h(url('profile', ['year' => $year])) ?>">Update APE profile</a>
            <button type="button" class="button secondary pmh-print-btn" data-print-page>Print</button>
        </div>
    </div>
<?php endif; ?>

<div class="emp-home">
    <!-- Clean 4-Card Clinical Background Summary (real data only) -->
    <section class="emp-metrics" aria-label="Medical background summary">
        <div class="emp-metric is-static">
            <span class="emp-metric-lbl">Conditions</span>
            <p class="emp-metric-text"><?= h($condSummary) ?></p>
        </div>
        <div class="emp-metric is-static">
            <span class="emp-metric-lbl">Allergies</span>
            <p class="emp-metric-text"><?= h($allergySummary) ?></p>
        </div>
        <div class="emp-metric is-static">
            <span class="emp-metric-lbl">Medications</span>
            <p class="emp-metric-text"><?= h($medSummary) ?></p>
        </div>
        <div class="emp-metric is-static">
            <span class="emp-metric-lbl">Latest vitals</span>
            <p class="emp-metric-text numeric"><?= h($vitalsSummary) ?></p>
            <?php if ($hData['latest_vital_date']): ?>
                <small><?= h($hData['latest_vital_date']) ?></small>
            <?php endif; ?>
        </div>
    </section>

    <!-- Chronological Medical Timeline -->
    <section class="card emp-card" data-pmh-timeline-scope aria-label="Medical record timeline">
        <div class="emp-card-head is-wrap">
            <h2>Timeline</h2>
            <div class="pmh-filter-pills" role="group" aria-label="Filter timeline by record type">
                <button type="button" class="pmh-fpill is-active" data-pmh-filter="all">All <span><?= count($hData['timeline']) ?></span></button>
                <button type="button" class="pmh-fpill" data-pmh-filter="visit">Visits</button>
                <button type="button" class="pmh-fpill" data-pmh-filter="lab">Labs</button>
                <button type="button" class="pmh-fpill" data-pmh-filter="ape">APE</button>
                <button type="button" class="pmh-fpill" data-pmh-filter="consult">Consults</button>
            </div>
        </div>

        <?php if ($hData['timeline']): ?>
            <ul class="emp-list">
                <?php foreach ($hData['timeline'] as $ev): ?>
                    <li class="emp-tl-row" data-pmh-type="<?= h($ev['type']) ?>">
                        <time class="emp-tl-date numeric"><?= h($ev['date_label']) ?></time>
                        <div class="emp-tl-main">
                            <div class="emp-tl-top">
                                <strong><?= h($ev['title']) ?></strong>
                                <span class="emp-tl-tag"><?= h($ev['tag']) ?></span>
                            </div>
                            <p><?= h($ev['subtitle']) ?></p>
                            <?php if ($ev['meta'] !== ''): ?>
                                <small><?= h($ev['meta']) ?></small>
                            <?php endif; ?>
                        </div>
                        <?php if ($ev['href'] !== ''): ?>
                            <a class="emp-inline-btn" href="<?= h($ev['href']) ?>">Open</a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="emp-empty-copy" data-pmh-empty hidden>No records of this type yet.</p>
        <?php else: ?>
            <p class="emp-empty-copy">No medical history events recorded yet. <a class="text-link" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('profile', ['year' => $year])) ?>">Complete your <?= $year ?> APE profile</a>.</p>
        <?php endif; ?>
    </section>

    <!-- Year-by-Year Annual Exam Archive -->
    <section class="card emp-card" aria-label="Annual physical exam archive">
        <div class="emp-card-head">
            <h2>Annual exam archive</h2>
            <a class="text-link" href="<?= h($clinic ? url('profile', ['id' => $employee['id'], 'year' => $year]) : url('profile', ['year' => $year])) ?>">
                <?= $clinic ? 'Edit ' . $year . ' APE' : 'Update ' . $year . ' APE' ?>
            </a>
        </div>

        <?php if ($hData['profiles']): ?>
            <div class="pmh-archive-list">
                <?php foreach ($hData['profiles'] as $idx => $prof): ?>
                    <details class="pmh-year-block" <?= $idx === 0 ? 'open' : '' ?>>
                        <summary class="pmh-year-head">
                            <span class="pmh-year-pill"><?= (int)$prof['ape_year'] ?></span>
                            <strong><?= !empty($prof['assessed_at']) ? 'Assessed · ' . h(date_label($prof['assessment_date'] ?: substr((string)$prof['assessed_at'], 0, 10))) : 'Profile saved' ?></strong>
                            <small>
                                <?php
                                $vQuick = [];
                                if ($prof['systolic'] !== null && $prof['diastolic'] !== null) $vQuick[] = 'BP ' . $prof['systolic'] . '/' . $prof['diastolic'];
                                if ($prof['pulse'] !== null) $vQuick[] = $prof['pulse'] . ' bpm';
                                if ($prof['blood_type'] !== '') $vQuick[] = 'Blood ' . $prof['blood_type'];
                                echo h($vQuick ? implode(' · ', $vQuick) : 'Vitals pending');
                                ?>
                            </small>
                            <span class="division-chevron" aria-hidden="true">▾</span>
                        </summary>
                        <dl class="pmh-history-grid">
                            <div><dt>Conditions</dt><dd><?= h(trim((string)$prof['conditions_reported']) ?: 'None recorded') ?></dd></div>
                            <div><dt>Allergies</dt><dd><?= h(trim((string)$prof['allergies']) ?: 'None recorded') ?></dd></div>
                            <div><dt>Medications</dt><dd><?= h(trim((string)$prof['medications']) ?: 'None recorded') ?></dd></div>
                            <div><dt>Surgeries &amp; hospitalizations</dt><dd><?= h(trim((string)$prof['surgery_hospitalization']) ?: 'None recorded') ?></dd></div>
                            <div><dt>Family history</dt><dd><?= h(trim((string)$prof['family_history']) ?: 'None recorded') ?></dd></div>
                            <div>
                                <dt>Lifestyle &amp; screenings</dt>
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
            <p class="emp-empty-copy">No annual exam profiles recorded yet.</p>
        <?php endif; ?>
    </section>
</div>
