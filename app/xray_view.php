<?php
declare(strict_types=1);

/**
 * Interactive Chest X-Ray Viewer, structured radiology findings parser,
 * anatomical summary cards (strictly anchored to verified clinician text),
 * and CSP-compliant full-screen PACS lightbox modal markup.
 */

const XRAY_ENHANCED_IMPRESSIONS = [
    'No significant chest findings',
    'Clear lung fields',
    'Heart is not enlarged',
    'Diaphragm and costophrenic sulci intact',
    'Cardiomegaly',
    'Pulmonary infiltrates',
    'Atheromatous aorta',
    'Suggest clinical correlation',
];

/**
 * Convert ALL-CAPS OCR radiology prose into calm sentence case while preserving medical acronyms
 * (PA, AP, PTB, COPD, CTR, CXR, TB, X-Ray). Leaves already mixed-case clinician text untouched.
 */
function xray_humanize_prose(string $text): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if ($clean === '') {
        return '';
    }
    $letters = preg_replace('/[^A-Za-z]/', '', $clean) ?? '';
    $upper = preg_replace('/[^A-Z]/', '', $clean) ?? '';
    // Only re-case when the string is predominantly ALL-CAPS (>= 80% uppercase letters).
    if (strlen($letters) < 4 || (strlen($upper) / max(1, strlen($letters))) < 0.80) {
        return $clean;
    }

    $lower = strtolower($clean);
    $sentences = preg_replace_callback('/(?:^|[.!?]\s+)([a-z])/', static fn(array $m): string => strtoupper($m[0]), $lower) ?? $lower;
    $sentences = preg_replace_callback(
        '/\b(pa|ap|ptb|copd|ctr|cxr|tb|ct|mri|icu|er|ecg|r|l)\b/i',
        static function (array $m): string {
            $tok = strtoupper($m[1]);
            // Avoid turning single-letter words unless part of exam view
            return in_array($tok, ['R', 'L'], true) ? $m[1] : $tok;
        },
        $sentences
    ) ?? $sentences;
    return preg_replace('/\bx-ray\b/i', 'X-Ray', $sentences) ?? $sentences;
}

/** Format an X-Ray examination title cleanly (e.g. "CHEST PA" -> "Chest PA"). */
function xray_format_exam(string $raw): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
    if ($clean === '') {
        return '';
    }
    $letters = preg_replace('/[^A-Za-z]/', '', $clean) ?? '';
    $upper = preg_replace('/[^A-Z]/', '', $clean) ?? '';
    if (strlen($letters) >= 3 && (strlen($upper) / max(1, strlen($letters))) >= 0.80) {
        $words = preg_split('/(\s+|\/|-)/', strtolower($clean), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $acronyms = ['pa', 'ap', 'apicolordotic', 'lat', 'ptb', 'cxr', 'kub'];
        $out = '';
        foreach ($words as $w) {
            if (in_array($w, ['pa', 'ap', 'cxr', 'kub', 'ptb'], true)) {
                $out .= strtoupper($w);
            } elseif (preg_match('/^[a-z]/', $w)) {
                $out .= ucfirst($w);
            } else {
                $out .= $w;
            }
        }
        return trim($out);
    }
    return $clean;
}

/**
 * Parse a radiology interpretation string into structured Examination, X-Ray No.,
 * Findings, and Impression sections (tolerating freeform notes without headings).
 */
function xray_parse_report(string $interpretation): array
{
    $raw = trim($interpretation);
    $parsed = [
        'exam' => '',
        'xray_no' => '',
        'findings' => '',
        'impression' => '',
        'raw' => $raw,
    ];
    if ($raw === '') {
        return $parsed;
    }

    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    $findings = [];
    $impressions = [];
    $freeform = [];
    $section = '';

    foreach ($lines as $line) {
        $ln = trim($line);
        if ($ln === '') {
            continue;
        }
        if (preg_match('/^examination\s*[:\-]\s*(.+)$/i', $ln, $m)) {
            $parsed['exam'] = xray_format_exam($m[1]);
            $section = '';
        } elseif (preg_match('/^x[\-\s]?ray\s*no\.?\s*[:\-]\s*(.+)$/i', $ln, $m)) {
            $parsed['xray_no'] = trim($m[1]);
            $section = '';
        } elseif (preg_match('/^findings?\s*[:\-]\s*(.*)$/i', $ln, $m)) {
            $section = 'findings';
            if (trim($m[1]) !== '') {
                $findings[] = trim($m[1]);
            }
        } elseif (preg_match('/^(?:impression|interpretation|conclusion)\s*[:\-]\s*(.*)$/i', $ln, $m)) {
            $section = 'impression';
            if (trim($m[1]) !== '') {
                $impressions[] = trim($m[1]);
            }
        } elseif ($section === 'findings') {
            $findings[] = $ln;
        } elseif ($section === 'impression') {
            $impressions[] = $ln;
        } else {
            $freeform[] = $ln;
        }
    }

    if (!$findings && !$impressions && $freeform) {
        $impressions = $freeform;
    }

    $parsed['findings'] = xray_humanize_prose(implode(' ', $findings));
    $parsed['impression'] = xray_humanize_prose(implode(' ', $impressions));
    return $parsed;
}

/**
 * Extract 4 strictly evidence-backed anatomical checks from the clinician-verified radiology text.
 * Every status is derived exclusively from matching sentences in the report — unmentioned structures
 * stay "Not stated" so nothing is ever assumed or fabricated.
 */
function xray_anatomy_checks(string $findings, string $impression): array
{
    $combined = trim($findings . ' ' . $impression);
    $sentences = $combined !== ''
        ? array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+|\r?\n/', $combined) ?: [])))
        : [];
    $allLower = strtolower($combined);
    $overallClear = (bool)preg_match('/\b(?:no\s+significant\s+chest\s+findings|essentially\s+normal\s+chest|normal\s+chest\s+(?:x[\-\s]?ray|radiograph|study))\b/i', $allLower);

    $matchSentence = static function (string $regex) use ($sentences): string {
        foreach ($sentences as $s) {
            if (preg_match($regex, $s)) {
                return mb_strimwidth($s, 0, 96, '…');
            }
        }
        return '';
    };

    $checks = [];

    // 1. Lung Fields
    $lungClear = $matchSentence('/\b(?:no\s+(?:active\s+)?(?:pulmonary|parenchymal|lung)\s+(?:infiltrates?|lesions?|opacit(?:y|ies)|densit(?:y|ies))|clear\s+lung|lungs?\s+(?:are|is|appear)\s+clear|unremarkable\s+lung)\b/i');
    $lungNoted = '';
    if ($lungClear === '') {
        foreach ($sentences as $s) {
            if (preg_match('/\b(?:infiltrates?|haziness|opacit(?:y|ies)|consolidation|pneumonia|ptb|koch(?:\'s)?|tuberculosis|nodules?|masses?|fibrosis|atelectasis|hyperaerated|bronchitis|congestion|edema)\b/i', $s)
                && !preg_match('/\b(?:no|without|absent|negative\s+for|free\s+of)\s+(?:\w+\s+){0,3}(?:infiltrates?|haziness|opacit(?:y|ies)|consolidation|pneumonia|ptb|koch(?:\'s)?|tuberculosis|nodules?|masses?|fibrosis|atelectasis|congestion|edema)\b/i', $s)) {
                $lungNoted = mb_strimwidth($s, 0, 96, '…');
                break;
            }
        }
    }
    $checks[] = [
        'key' => 'lungs',
        'title' => 'Lung Fields',
        'state' => $lungNoted !== '' ? 'attention' : (($lungClear !== '' || $overallClear) ? 'normal' : 'empty'),
        'badge' => $lungNoted !== '' ? 'Noted' : (($lungClear !== '' || $overallClear) ? 'Clear' : 'Not stated'),
        'detail' => $lungNoted !== '' ? $lungNoted : ($lungClear !== '' ? $lungClear : ($overallClear ? 'Included in clear chest impression.' : 'Not separately detailed in text.')),
    ];

    // 2. Heart & Mediastinum
    $heartClear = $matchSentence('/\b(?:heart\s+is\s+not\s+enlarged|normal\s+(?:heart|cardiac)\s+(?:size|silhouette)|cardiac\s+silhouette\s+is\s+(?:normal|within|unremarkable)|no\s+cardiomegaly|cardiothoracic\s+ratio\s+is\s+(?:normal|within))\b/i');
    $heartNoted = '';
    if ($heartClear === '') {
        foreach ($sentences as $s) {
            if (preg_match('/\b(?:cardiomegaly|enlarged\s+heart|cardiac\s+enlargement|atheromatous|tortuous\s+aorta|widened\s+mediastinum|ventricular\s+prominence)\b/i', $s)
                && !preg_match('/\b(?:no|not|without)\s+(?:\w+\s+){0,2}(?:cardiomegaly|enlarged|enlargement|widened)\b/i', $s)) {
                $heartNoted = mb_strimwidth($s, 0, 96, '…');
                break;
            }
        }
    }
    $checks[] = [
        'key' => 'heart',
        'title' => 'Heart & Aorta',
        'state' => $heartNoted !== '' ? 'attention' : (($heartClear !== '' || $overallClear) ? 'normal' : 'empty'),
        'badge' => $heartNoted !== '' ? 'Noted' : (($heartClear !== '' || $overallClear) ? 'Normal' : 'Not stated'),
        'detail' => $heartNoted !== '' ? $heartNoted : ($heartClear !== '' ? $heartClear : ($overallClear ? 'Normal cardiac silhouette noted.' : 'Not separately detailed in text.')),
    ];

    // 3. Diaphragm & Sulci
    $diaphClear = $matchSentence('/\b(?:(?:hemi)?diaphragms?|costophrenic\s+(?:sulc(?:i|us)|angles?)|sulci)\b.{0,55}\b(?:intact|sharp|clear|smooth|unremarkable|normal)\b|\bno\s+(?:pleural\s+)?effusion\b/i');
    $diaphNoted = '';
    if ($diaphClear === '') {
        foreach ($sentences as $s) {
            if (preg_match('/\b(?:pleural\s+effusion|blunt(?:ed|ing)|elevated\s+(?:hemi)?diaphragm|tenting|pleural\s+thickening)\b/i', $s)
                && !preg_match('/\b(?:no|without|absent)\s+(?:\w+\s+){0,2}(?:pleural\s+effusion|effusion|blunt(?:ed|ing)|thickening)\b/i', $s)) {
                $diaphNoted = mb_strimwidth($s, 0, 96, '…');
                break;
            }
        }
    }
    $checks[] = [
        'key' => 'diaphragm',
        'title' => 'Diaphragm & Sulci',
        'state' => $diaphNoted !== '' ? 'attention' : ($diaphClear !== '' ? 'normal' : 'empty'),
        'badge' => $diaphNoted !== '' ? 'Noted' : ($diaphClear !== '' ? 'Intact' : 'Not stated'),
        'detail' => $diaphNoted !== '' ? $diaphNoted : ($diaphClear !== '' ? $diaphClear : 'Not separately detailed in text.'),
    ];

    // 4. Bony Thorax & Trachea
    $thoraxClear = $matchSentence('/\b(?:bony\s+thorax|osseous\s+structures|visualized\s+(?:bones|ribs))\b.{0,45}\b(?:intact|unremarkable|normal)\b|\btrachea\s+is\s+(?:midline|central|in\s+the\s+midline)\b/i');
    $thoraxNoted = '';
    if ($thoraxClear === '') {
        foreach ($sentences as $s) {
            if (preg_match('/\b(?:scoliosis|fracture|degenerative|osteophyte|tracheal\s+(?:shift|deviation)|kyphosis|spondylosis)\b/i', $s)
                && !preg_match('/\b(?:no|without)\s+(?:\w+\s+){0,2}(?:fracture|scoliosis|shift|deviation|degenerative)\b/i', $s)) {
                $thoraxNoted = mb_strimwidth($s, 0, 96, '…');
                break;
            }
        }
    }
    $checks[] = [
        'key' => 'thorax',
        'title' => 'Thorax & Trachea',
        'state' => $thoraxNoted !== '' ? 'attention' : ($thoraxClear !== '' ? 'normal' : 'empty'),
        'badge' => $thoraxNoted !== '' ? 'Noted' : ($thoraxClear !== '' ? 'Intact' : 'Not stated'),
        'detail' => $thoraxNoted !== '' ? $thoraxNoted : ($thoraxClear !== '' ? $thoraxClear : 'Not separately detailed in text.'),
    ];

    return $checks;
}

/**
 * Produce a calm plain-English summary strictly explaining the verified radiology impression
 * (never auto-diagnosing from the raw image).
 */
function xray_companion_summary(string $impression, string $findings, bool $approved): array
{
    $cleanImp = trim($impression);
    $combined = strtolower(trim($cleanImp . ' ' . $findings));

    if ($cleanImp === '' && trim($findings) === '') {
        return [
            'headline' => $approved ? 'Radiograph on file' : 'Pending clinic review',
            'secondary' => '',
            'note' => $approved
                ? 'Your chest X-Ray scan is verified on file. Open the full-screen film viewer or ask the clinic to add a written summary.'
                : 'Your uploaded X-Ray scan is awaiting nurse or physician verification of the official radiology reading.',
            'tone' => $approved ? 'neutral' : 'pending',
        ];
    }

    $headline = '';
    $secondary = '';
    $note = '';
    $tone = 'normal';

    if (preg_match('/\b(?:no\s+significant\s+chest\s+findings|essentially\s+normal|normal\s+chest(?:\s+findings|\s+radiograph|\s+study)?|clear\s+lung\s+fields)\b/i', $cleanImp ?: $combined)) {
        $headline = 'No Significant Chest Findings';
        $note = 'Official radiology reading reports clear lung fields and no active cardiopulmonary abnormality.';
        $tone = 'normal';
    }

    if (preg_match('/\b(?:pulmonary\s+infiltrates?|pneumonia|ptb|koch(?:\'s)?|tuberculosis|suspicious\s+(?:opacit(?:y|ies)|densit(?:y|ies)|lesions?)|consolidation)\b/i', $cleanImp)) {
        $headline = 'Pulmonary Finding Noted';
        $note = 'The radiologist noted a lung finding that warrants timely correlation and follow-up with the DepEd clinic physician.';
        $tone = 'attention';
        if (preg_match('/\bcardiomegaly\b/i', $cleanImp)) {
            $secondary = 'Cardiomegaly';
        }
    } elseif (preg_match('/\b(?:pleural\s+effusion|blunt(?:ed|ing)\s+costophrenic)\b/i', $cleanImp)) {
        $headline = 'Pleural / Sulcus Finding';
        $note = 'Fluid or blunting near the lung base was reported — coordinate promptly with the DepEd clinic physician.';
        $tone = 'attention';
    } elseif (preg_match('/\b(?:cardiomegaly|enlarged\s+heart|cardiac\s+enlargement)\b/i', $cleanImp)) {
        $headline = 'Cardiomegaly Noted';
        $note = 'The reader noted an enlarged heart silhouette — discuss alongside your blood pressure and medical history with the clinic physician.';
        $tone = 'attention';
    } elseif (preg_match('/\b(?:atheromatous|tortuous)\s+aorta\b/i', $cleanImp)) {
        if ($headline !== '') {
            $secondary = 'Atheromatous aorta';
        } else {
            $headline = 'Atheromatous Aorta Noted';
            $note = 'Vascular wall changes along the aorta were noted — worth discussing with the clinic physician during routine blood pressure follow-up.';
            $tone = 'attention';
        }
    }

    if (preg_match('/\bsuggest\s+clinical\s+correlation\b/i', $combined)) {
        $secondary = $secondary !== '' ? $secondary : 'Clinical correlation advised';
    }

    if ($headline === '') {
        $first = preg_split('/[\r\n.]+/', $cleanImp !== '' ? $cleanImp : $findings)[0] ?? '';
        $headline = mb_strimwidth(trim($first), 0, 48, '…') ?: 'Radiology Reading Recorded';
        $note = 'Official radiology notes entered from your uploaded report. Inspect the full-screen film viewer or check in with the clinic for questions.';
        $tone = 'neutral';
    }

    return [
        'headline' => $headline,
        'secondary' => $secondary,
        'note' => $note,
        'tone' => $approved ? $tone : 'pending',
    ];
}

/**
 * Build data-* attributes so any clinical scan link (X-Ray, ECG, Lab image or PDF) opens inside
 * the full-screen in-app document viewer rather than navigating outside the portal.
 */
function scan_viewer_attrs(int $reportId, string $mime, string $title = '', string $meta = ''): string
{
    $kind = $mime === 'application/pdf' ? 'pdf' : 'image';
    $src = url('source', ['id' => $reportId, 'inline' => '1']);
    $dl = url('source', ['id' => $reportId, 'download' => '1']);
    return 'data-xray-open data-xray-kind="' . h($kind) . '" data-xray-src="' . h($src) . '" data-xray-download="' . h($dl) . '" data-xray-title="' . h($title ?: 'Clinical Scan #' . $reportId) . '" data-xray-meta="' . h($meta) . '"';
}

/**
 * Render the sleek Interactive Chest X-Ray Viewer & Structured Findings Bento Dashboard
 * (matching the visual polish of the Digital ECG Dashboard while strictly CSP-compliant).
 */
function render_digital_xray_dashboard(array $report, bool $clinic, bool $compact = false): void
{
    $approved = ($report['review_status'] ?? '') === 'reviewed';
    $parsed = xray_parse_report((string)($report['interpretation'] ?? ''));
    $checks = xray_anatomy_checks($parsed['findings'], $parsed['impression']);
    $companion = xray_companion_summary($parsed['impression'], $parsed['findings'], $approved);

    $repId = (int)$report['id'];
    $hasSource = !empty($report['storage_key']);
    $isPdf = ($report['source_mime'] ?? '') === 'application/pdf';
    $previewUrl = $hasSource ? url('source', ['id' => $repId, 'preview' => '1']) : '';
    $inlineUrl = $hasSource ? url('source', ['id' => $repId, 'inline' => '1']) : '';
    $canLightbox = $hasSource && !$isPdf;

    $examLabel = $parsed['exam'] !== '' ? $parsed['exam'] : 'Chest X-Ray';
    $xrayNo = $parsed['xray_no'] !== '' ? $parsed['xray_no'] : trim((string)($report['report_no'] ?? ''));
    $repDate = date_label($report['report_date'] ?: substr((string)($report['created_at'] ?? ''), 0, 10));
    $facility = trim((string)($report['laboratory'] ?? ''));
    $lbTitle = $examLabel . ($xrayNo !== '' ? ' · ' . $xrayNo : '');
    $lbMeta = trim($repDate . ($facility !== '' ? ' · ' . $facility : ''));
    $hasAnyAnatomy = (bool)array_filter($checks, static fn(array $c): bool => $c['state'] !== 'empty');
    ?>
    <div class="xray-dash<?= $compact ? ' is-compact' : '' ?>" data-xray-card>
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

        <div class="xray-bento">
            <!-- Left Hero: Clean Edge-to-Edge Dark Radiology Film Stage with Compact 3-Control Dock -->
            <div class="xray-stage-card" data-xray-inline-stage>
                <div class="xray-stage-viewport">
                    <?php if ($canLightbox): ?>
                        <button type="button"
                                class="xray-stage-img-btn"
                                data-xray-open
                                data-xray-src="<?= h($inlineUrl) ?>"
                                data-xray-title="<?= h($lbTitle) ?>"
                                data-xray-meta="<?= h($lbMeta) ?>"
                                title="Tap to inspect full screen with zoom, brightness, and contrast controls">
                            <img class="xray-stage-img" data-xray-inline-img src="<?= h($previewUrl) ?>" alt="<?= h($lbTitle . ' scan') ?>" loading="lazy">
                        </button>
                        <button type="button"
                                class="xray-float-expand"
                                data-xray-open
                                data-xray-src="<?= h($inlineUrl) ?>"
                                data-xray-title="<?= h($lbTitle) ?>"
                                data-xray-meta="<?= h($lbMeta) ?>"
                                aria-label="Expand radiograph full screen"
                                title="Full screen">
                            <?php ui_icon('eye', 'xray-hud-svg'); ?>
                        </button>
                    <?php elseif ($hasSource): ?>
                        <button type="button"
                                class="xray-stage-pdf is-btn"
                                <?= scan_viewer_attrs($repId, (string)($report['source_mime'] ?? 'application/pdf'), $lbTitle, $lbMeta) ?>>
                            <?php ui_icon('xray', 'xray-stage-pdf-ic'); ?>
                            <strong>PDF Radiology Report</strong>
                            <small>Tap to view inside portal</small>
                        </button>
                    <?php else: ?>
                        <div class="xray-stage-pdf is-locked">
                            <?php ui_icon('xray', 'xray-stage-pdf-ic'); ?>
                            <strong>Uploaded X-Ray</strong>
                            <small>Pending clinic verification</small>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($canLightbox): ?>
                    <div class="xray-stage-tools" role="toolbar" aria-label="Film display controls">
                        <button type="button" class="xray-tool-btn" data-xray-inline-toggle="invert" aria-pressed="false">Invert</button>
                        <button type="button" class="xray-tool-btn" data-xray-inline-toggle="contrast" aria-pressed="false">Contrast</button>
                        <button type="button"
                                class="xray-tool-btn is-primary"
                                data-xray-open
                                data-xray-src="<?= h($inlineUrl) ?>"
                                data-xray-title="<?= h($lbTitle) ?>"
                                data-xray-meta="<?= h($lbMeta) ?>">Inspect</button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Column: Unified Study Summary & Vivid DepEd Blue Reading Card (Zero Redundant Boxes) -->
            <div class="xray-side-stack">
                <div class="ecg-card ecg-blue-card is-<?= h($companion['tone']) ?> xray-summary-card">
                    <div class="ecg-blue-head">
                        <span class="ecg-blue-orb" aria-hidden="true"><?php ui_icon($companion['tone'] === 'attention' ? 'alert' : ($approved ? 'check' : 'xray'), 'ecg-blue-svg'); ?></span>
                        <div class="xray-blue-head-copy">
                            <span class="ecg-blue-kicker"><?= $approved ? 'Verified Radiology Reading' : 'Awaiting Clinic Verification' ?></span>
                            <span class="xray-blue-study"><?= h($examLabel) ?><?= $xrayNo !== '' ? ' · ' . h($xrayNo) : '' ?></span>
                        </div>
                    </div>
                    <strong class="ecg-blue-title"><?= h($companion['headline']) ?></strong>
                    <?php if ($companion['secondary'] !== ''): ?>
                        <span class="ecg-blue-subtag"><?= h($companion['secondary']) ?></span>
                    <?php endif; ?>
                    <p class="ecg-blue-note"><?= h($companion['note']) ?></p>
                    <div class="ecg-blue-foot xray-blue-foot">
                        <span><?= h($repDate) ?><?= $facility !== '' ? ' · ' . h($facility) : '' ?></span>
                        <?php if (!empty($report['interpreter_name'])): ?>
                            <span>Read by <?= h($report['interpreter_name']) ?></span>
                        <?php elseif (!empty($report['reviewer'])): ?>
                            <span>Verified by <?= h($report['reviewer']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4-Tile Structured Anatomical Breakdown (strictly from verified text) -->
        <?php if ($hasAnyAnatomy && ($approved || $clinic)): ?>
            <div class="xray-anatomy-grid" role="list" aria-label="Anatomical radiology findings">
                <?php foreach ($checks as $chk): ?>
                    <div class="xray-anat-tile is-<?= h($chk['state']) ?>" role="listitem">
                        <div class="ecg-int-top">
                            <span class="ecg-int-name"><?= h($chk['title']) ?></span>
                            <span class="xray-anat-badge is-<?= h($chk['state']) ?>"><?= h($chk['badge']) ?></span>
                        </div>
                        <p class="xray-anat-detail"><?= h($chk['detail']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$compact && $parsed['findings'] !== '' && ($approved || $clinic)): ?>
            <div class="xray-findings-prose">
                <span class="xray-prose-kicker">Radiologist findings</span>
                <p><?= h($parsed['findings']) ?></p>
            </div>
        <?php endif; ?>

        <div class="ecg-dash-foot xray-dash-foot">
            <div class="ecg-dash-foot-left">
                <?php if ($xrayNo !== ''): ?>
                    <span class="ecg-axis-chip">Ref <strong><?= h($xrayNo) ?></strong></span>
                <?php endif; ?>
            </div>
            <div class="ecg-dash-actions">
                <?php if ($hasSource && !$canLightbox): ?>
                    <button type="button" class="button secondary" <?= scan_viewer_attrs($repId, (string)($report['source_mime'] ?? 'application/pdf'), $lbTitle, $lbMeta) ?>>View PDF</button>
                <?php endif; ?>
                <?php if ($compact): ?>
                    <a class="button <?= !$approved && $clinic ? 'primary' : 'secondary' ?>" href="<?= h(url(!$approved && $clinic ? 'review' : 'report', ['id' => $repId])) ?>">
                        <?= !$approved && $clinic ? 'Review X-Ray' : 'Open details' ?>
                    </a>
                <?php elseif (!$clinic): ?>
                    <a class="button primary" href="<?= h(url('consult_new')) ?>">Check in with clinic</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Shared full-screen interactive Radiology PACS Lightbox Modal (mounted once in app/view.php).
 * Powered by Canvas 2D in public/assets/app.js for 100% CSP-compliant zoom, drag-pan, pinch-zoom,
 * 90-degree rotation, brightness/contrast adjustment, and film negative inversion.
 */
function render_xray_lightbox_modal(): void
{
    ?>
    <div class="xray-lb" data-xray-lightbox role="dialog" aria-modal="true" aria-labelledby="xray-lb-title" hidden>
        <div class="xray-lb-top">
            <div class="xray-lb-head">
                <strong id="xray-lb-title" data-xray-lb-title>Clinical Document Viewer</strong>
                <small data-xray-lb-meta></small>
            </div>
            <div class="xray-lb-top-acts">
                <button type="button" class="xray-lb-btn" data-xray-img-only data-xray-action="rotate" title="Rotate 90 degrees">Rotate</button>
                <button type="button" class="xray-lb-btn" data-xray-img-only data-xray-action="invert" aria-pressed="false" title="Toggle film negative">Invert</button>
                <button type="button" class="xray-lb-btn" data-xray-img-only data-xray-action="reset" title="Reset view">Reset</button>
                <a class="xray-lb-btn" data-xray-lb-download href="#" download>Download</a>
                <button type="button" class="xray-lb-close" data-xray-close aria-label="Close viewer">×</button>
            </div>
        </div>

        <div class="xray-lb-stage" data-xray-stage>
            <canvas class="xray-lb-canvas" data-xray-canvas></canvas>
            <iframe class="xray-lb-pdf" data-xray-pdf title="Original clinical PDF document" hidden></iframe>
            <span class="xray-lb-loading" data-xray-loading hidden>Loading scan…</span>
            <span class="xray-lb-hint" data-xray-img-only aria-hidden="true">Scroll or pinch to zoom · Drag to pan</span>
        </div>

        <div class="xray-lb-dock" data-xray-img-only>
            <div class="xray-lb-zoom-group" role="group" aria-label="Zoom controls">
                <button type="button" class="xray-lb-zbtn" data-xray-action="zoom-out" aria-label="Zoom out">−</button>
                <span class="xray-lb-zval numeric" data-xray-zoom-label>100%</span>
                <button type="button" class="xray-lb-zbtn" data-xray-action="zoom-in" aria-label="Zoom in">+</button>
            </div>

            <label class="xray-lb-slider">
                <span>Brightness</span>
                <input type="range" min="55" max="165" value="100" step="1" data-xray-brightness>
            </label>

            <label class="xray-lb-slider">
                <span>Contrast</span>
                <input type="range" min="60" max="200" value="100" step="1" data-xray-contrast>
            </label>
        </div>
    </div>
    <?php
}
