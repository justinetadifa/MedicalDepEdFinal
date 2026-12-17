<?php
/**
 * Clinic -> Daily BP Rounds ("Scan BP sheet") screens — Swiss-Medical Edition:
 * - 'bp_rounds': Tactile dual-action capture deck (Use camera with full-page preview + Retake,
 *                Upload BP sheet PDF/JPG/PNG, hatched dropzone, carried-forward office/date,
 *                manual draft CTA, and live shift summary + recent rounds queue).
 * - 'bp_round':  Split division review workspace (dark studio zoomable original on left +
 *                Ice-Mist / Mint-Emerald division cards on right; mobile Original / Review tab
 *                switcher preserving edits; de-boxed rows with precision SYS/DIA readout capsule,
 *                live BP visual tone dots, collapsible optional Time/Pulse drawer, searchable
 *                employee picker, Jump to next flagged, Mark division reviewed with reopen-on-edit,
 *                and floating Matte Obsidian Save bar).
 */
if ($page === 'bp_rounds'):
    $totalSheets = count($bpRoundsList);
    $totalSavedReadings = 0;
    $openDraftSheets = 0;
    foreach ($bpRoundsList as $item) {
        $totalSavedReadings += (int)($item['saved_row_count'] ?? 0);
        if (($item['status'] ?? 'draft') !== 'saved') {
            $openDraftSheets++;
        }
    }
?>
    <div class="bpr-shell">
        <header class="bpr-hero-head">
            <div class="bpr-hero-copy">
                <span class="bpr-kicker">
                    <?php ui_icon('health', 'bpr-kicker-ic'); ?>
                    <span>Clinic · Daily BP Rounds</span>
                </span>
                <h1>Scan BP sheet</h1>
                <p>Capture a paper round sheet with one or multiple offices, verify flagged rows beside the original, and save confirmed BP readings straight to employee health histories.</p>
                <div class="bpr-export-links exp-btn-group">
                    <a class="button secondary" href="<?= h(url('export_bp_rounds', ['format' => 'xlsx'])) ?>"><?php ui_icon('download'); ?><span>Export BP Register (.xlsx)</span></a>
                    <a class="button secondary" href="<?= h(url('print_bp_rounds')) ?>"><?php ui_icon('print'); ?><span>Print / Save PDF</span></a>
                </div>
            </div>
            <div class="bpr-hero-stats" aria-label="BP rounds summary">
                <div class="bpr-stat-tile is-ice">
                    <span class="bpr-stat-lbl">Sheets</span>
                    <strong class="numeric"><?= $totalSheets ?></strong>
                </div>
                <div class="bpr-stat-tile is-ice">
                    <span class="bpr-stat-lbl">Saved readings</span>
                    <strong class="numeric"><?= $totalSavedReadings ?></strong>
                </div>
                <div class="bpr-stat-tile is-dark">
                    <span class="bpr-stat-lbl">Open drafts</span>
                    <strong class="numeric"><?= $openDraftSheets ?></strong>
                </div>
            </div>
        </header>

        <div class="bpr-capture-grid">
            <!-- Primary Capture & Upload Card -->
            <section class="card bpr-capture-card" data-bp-capture
                     data-bp-endpoint="<?= h(url('bp_rounds')) ?>"
                     data-csrf="<?= h(csrf_token()) ?>">
                <form method="post" enctype="multipart/form-data" class="stack bpr-upload-form" data-bp-upload-form>
                    <?= form_action('bp_scan_upload', [
                        'idempotency_key' => $bpIdemKey,
                    ]) ?>

                    <div class="bpr-action-tiles">
                        <button type="button" class="bpr-act-tile is-obsidian" data-bp-cam-open>
                            <span class="bpr-act-top">
                                <span class="bpr-act-orb" aria-hidden="true"><?php ui_icon('camera', 'bpr-act-svg'); ?></span>
                                <span class="bpr-act-badge">Full-page preview</span>
                            </span>
                            <span class="bpr-act-copy">
                                <strong>Use camera</strong>
                                <small>Snap the paper sheet, inspect clarity, retake if needed</small>
                            </span>
                        </button>

                        <button type="button" class="bpr-act-tile is-ice" data-bp-file-trigger>
                            <span class="bpr-act-top">
                                <span class="bpr-act-orb" aria-hidden="true"><?php ui_icon('upload', 'bpr-act-svg'); ?></span>
                                <span class="bpr-act-badge">PDF · JPG · PNG</span>
                            </span>
                            <span class="bpr-act-copy">
                                <strong>Upload BP sheet</strong>
                                <small>Up to 5 PDF pages or photo scan · 8 MB max</small>
                            </span>
                        </button>
                    </div>

                    <input type="file" name="bp_sheet_file" class="sr-only"
                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                           data-bp-file-input>
                    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/*"
                           capture="environment" data-bp-native-cam tabindex="-1">

                    <div class="bpr-dropzone" data-bp-dropzone>
                        <div class="bpr-drop-inner">
                            <span class="bpr-drop-orb" aria-hidden="true"><?php ui_icon('health', 'bpr-act-svg'); ?></span>
                            <div class="bpr-drop-copy">
                                <strong>Drop a BP round sheet here or browse files</strong>
                                <small>Digital PDF text is read first; scanned sheets and phone photos run through local RapidOCR.</small>
                            </div>
                        </div>
                        <div class="bpr-format-chips" aria-hidden="true">
                            <span>Multi-office pages</span>
                            <span>118/76 combined</span>
                            <span>Separate SYS / DIA</span>
                            <span>Optional time &amp; pulse</span>
                        </div>
                    </div>

                    <div class="bpr-defaults-bar">
                        <label class="bpr-def-field">
                            <span>Default office <small>(fallback if unfamiliar layout or offline OCR)</small></span>
                            <select name="default_office" data-bp-default-office>
                                <option value="">Auto-detect from sheet headings</option>
                                <?php foreach ($bpOffices as $offOpt): ?>
                                    <option value="<?= h($offOpt) ?>"><?= h($offOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="bpr-def-field">
                            <span>Default date <small>(if omitted on paper)</small></span>
                            <input type="date" name="default_date" value="<?= h(date('Y-m-d')) ?>" data-bp-default-date>
                        </label>
                    </div>

                    <!-- Live Staged OCR Progress / Extraction Lock Banner -->
                    <div class="bpr-reading-banner" data-bp-reading role="status" aria-live="polite" hidden>
                        <div class="bpr-reading-top">
                            <span class="bpr-spinner" aria-hidden="true"></span>
                            <div>
                                <strong data-bp-reading-title>Reading BP sheet…</strong>
                                <small data-bp-reading-sub>Extracting office headings, employee matches, and systolic/diastolic readings.</small>
                            </div>
                        </div>
                        <ol class="bpr-ocr-stages" data-bp-ocr-stages aria-label="Extraction progress steps">
                            <li class="bpr-stage-step is-active" data-bp-stage="0">1. Uploading</li>
                            <li class="bpr-stage-step" data-bp-stage="1">2. Sharpness</li>
                            <li class="bpr-stage-step" data-bp-stage="2">3. Reading BP</li>
                            <li class="bpr-stage-step" data-bp-stage="3">4. Matching roster</li>
                        </ol>
                    </div>

                    <div class="bpr-error-box" data-bp-error-box role="alert" hidden>
                        <p class="notice error bpr-error-msg" data-bp-error></p>
                        <div class="bpr-retry-bar" data-bp-retry-bar hidden>
                            <small>Hold the camera flat above the full BP round sheet under bright, even light so every row and digit is sharp, then retake.</small>
                            <div class="bpr-retry-acts">
                                <button type="button" class="cf-primary-cta is-sm" data-bp-retry-cam>Try again</button>
                                <button type="button" class="cf-outline-cta is-sm" data-bp-file-trigger>Upload clearer file</button>
                            </div>
                        </div>
                    </div>

                    <!-- Full-Screen Camera Scanner Modal with Full-Page Preview & Retake -->
                    <div class="cam-modal" data-bp-cam-modal role="dialog" aria-modal="true" aria-label="BP round sheet camera scanner" hidden>
                        <div class="cam-stage" data-bp-cam-stage="live">
                            <div class="cam-topbar">
                                <button type="button" class="cam-circle-btn" data-bp-cam-close aria-label="Close camera">×</button>
                                <span class="cam-pill">Daily BP Rounds · Full page</span>
                                <label class="cam-lens-wrap" aria-label="Switch camera lens" hidden>
                                    <select class="cam-lens-select" data-bp-cam-list></select>
                                </label>
                            </div>
                            <div class="cam-viewport">
                                <video class="cam-video" data-bp-cam-video autoplay playsinline muted></video>
                                <div class="cam-guide" aria-hidden="true">
                                    <span class="cam-corner tl"></span>
                                    <span class="cam-corner tr"></span>
                                    <span class="cam-corner bl"></span>
                                    <span class="cam-corner br"></span>
                                </div>
                                <span class="cam-hint">Keep the full BP sheet flat under even light</span>
                                <div class="cam-flash" data-bp-cam-flash aria-hidden="true"></div>
                                <div class="cam-error-card" data-bp-cam-error hidden>
                                    <strong data-bp-cam-error-title>Camera unavailable</strong>
                                    <p data-bp-cam-error-copy>Allow camera permission or use your phone’s built-in camera below.</p>
                                    <div class="cam-error-acts">
                                        <button type="button" class="cam-action-primary" data-bp-native-trigger>Open phone camera</button>
                                        <button type="button" class="cam-action-ghost" data-bp-file-trigger>Upload BP sheet</button>
                                    </div>
                                </div>
                            </div>
                            <div class="cam-controls">
                                <div class="cam-ctrl-left">
                                    <button type="button" class="cam-side-btn" data-bp-native-trigger>Phone cam</button>
                                </div>
                                <button type="button" class="cam-shutter" data-bp-cam-capture aria-label="Capture BP sheet" disabled>
                                    <span class="cam-shutter-core"></span>
                                </button>
                                <div class="cam-ctrl-right">
                                    <button type="button" class="cam-side-btn" data-bp-file-trigger>Files</button>
                                </div>
                            </div>
                        </div>

                        <!-- Full-Page Preview Stage with Retake before Processing -->
                        <div class="cam-stage" data-bp-cam-stage="preview" hidden>
                            <div class="cam-topbar">
                                <button type="button" class="cam-circle-btn" data-bp-cam-retake aria-label="Retake photo">←</button>
                                <span class="cam-pill" data-bp-cam-preview-meta>Check full-page clarity</span>
                                <button type="button" class="cam-circle-btn" data-bp-cam-close aria-label="Close camera">×</button>
                            </div>
                            <div class="cam-viewport is-review">
                                <img class="cam-shot-img" data-bp-cam-preview-img alt="Captured BP round sheet preview">
                            </div>
                            <div class="cam-review-bar bpr-cam-review-bar">
                                <button type="button" class="cam-rev-ghost" data-bp-cam-close>Cancel</button>
                                <button type="button" class="cam-rev-soft" data-bp-cam-retake>Retake</button>
                                <button type="button" class="cam-rev-primary" data-bp-cam-confirm>Read BP sheet</button>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="bpr-manual-foot">
                    <span>Prefer to key in a division round directly without scanning?</span>
                    <form method="post" class="inline-form" data-once-form>
                        <?= form_action('bp_manual_create', ['idempotency_key' => 'bpm_' . bin2hex(random_bytes(8))]) ?>
                        <input type="hidden" name="default_office" value="" data-bp-manual-office>
                        <input type="hidden" name="default_date" value="<?= h(date('Y-m-d')) ?>" data-bp-manual-date>
                        <button type="submit" class="bpr-manual-pill">Start manual draft ↗</button>
                    </form>
                </div>
            </section>

            <!-- Recent Daily BP Rounds Sidebar -->
            <aside class="bpr-side-col">
                <section class="card bpr-recent-card" aria-label="Recent BP round sheets">
                    <div class="bpr-side-head">
                        <div>
                            <h2>Recent BP rounds</h2>
                            <small>Reopen drafts or audit saved sheets</small>
                        </div>
                        <span class="bpr-count-pill numeric"><?= $totalSheets ?></span>
                    </div>
                    <?php if ($bpRoundsList): ?>
                        <ul class="bpr-recent-list">
                            <?php foreach ($bpRoundsList as $item):
                                $st = (string)$item['status'];
                                $stLbl = match ($st) {
                                    'saved' => 'Saved',
                                    'partial_saved' => 'Partial',
                                    default => 'Draft',
                                };
                            ?>
                                <li>
                                    <a class="bpr-recent-row" href="<?= h(url('bp_round', ['id' => $item['id']])) ?>">
                                        <span class="bpr-recent-num numeric">#<?= (int)$item['id'] ?></span>
                                        <div class="bpr-recent-copy">
                                            <strong><?= h($item['source_name'] ?: 'Manual BP draft') ?></strong>
                                            <small class="numeric">
                                                <?= (int)$item['div_count'] ?> <?= (int)$item['div_count'] === 1 ? 'div' : 'divs' ?> ·
                                                <?= (int)$item['saved_row_count'] ?>/<?= (int)$item['row_count'] ?> saved ·
                                                <?= h(date_label(substr((string)$item['created_at'], 0, 10))) ?>
                                            </small>
                                        </div>
                                        <span class="bpr-st-pill is-<?= h($st) ?>"><?= h($stLbl) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="bpr-empty-queue">
                            <span class="bpr-empty-orb" aria-hidden="true"><?php ui_icon('health'); ?></span>
                            <strong>No BP round sheets yet</strong>
                            <p>Capture or upload your first round sheet on the left. Multi-office pages split automatically into reviewable division cards.</p>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="bpr-guide-card" aria-label="Tips for fast scanning">
                    <span class="bpr-guide-kicker">Workflow guide</span>
                    <ol class="bpr-guide-steps">
                        <li><strong>Capture flat</strong> — keep all office headings and BP digits inside the frame.</li>
                        <li><strong>Confirm by division</strong> — fix any coral-flagged rows beside the original scan.</li>
                        <li><strong>Save together</strong> — only reviewed divisions write to employee health histories.</li>
                    </ol>
                </section>
            </aside>
        </div>
    </div>

<?php else: /* $page === 'bp_round' — Swiss-Medical Split Division Review Screen */ ?>
    <?php
    $hasSource = !empty($bpRound['storage_key']);
    $isPdfSource = ($bpRound['source_mime'] ?? '') === 'application/pdf';
    $sourceUrl = url('bp_round_source', ['id' => $bpRound['id'], 'inline' => '1']);
    $downloadUrl = url('bp_round_source', ['id' => $bpRound['id'], 'download' => '1']);
    $empJsonPayload = json_encode(array_map(static fn(array $e): array => [
        'id' => (int)$e['id'],
        'name' => (string)$e['full_name'],
        'no' => (string)$e['employee_no'],
        'office' => (string)$e['office'],
    ], $bpEmployees), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

    $bpToneClass = static function (?int $sys, ?int $dia): string {
        if ($sys === null || $dia === null) {
            return 'is-blank';
        }
        if ($sys >= 140 || $dia >= 90) {
            return 'is-high';
        }
        if ($sys >= 120 || $dia >= 80) {
            return 'is-elev';
        }
        return 'is-norm';
    };
    ?>
    <div class="bpr-review-shell" data-bp-review-root>
        <header class="bpr-review-topbar">
            <div class="bpr-review-title">
                <div class="bpr-crumb-row">
                    <a class="cf-back-pill" href="<?= h(url('bp_rounds')) ?>">
                        <svg class="cf-pen-ic" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 5 7.5 10l5 5"/></svg>
                        <span>Daily BP Rounds</span>
                    </a>
                    <span class="bpr-meta-pill"><?= h($bpRound['ocr_engine']) ?></span>
                </div>
                <h1>BP Round #<?= (int)$bpRound['id'] ?></h1>
                <p>
                    <?= h($bpRound['source_name'] ?: 'Manual BP draft') ?> ·
                    <?= h(date('d M Y · H:i', strtotime((string)$bpRound['created_at']))) ?>
                </p>
            </div>

            <div class="bpr-top-summary">
                <div class="bpr-summary-pills">
                    <span class="bpr-count-chip is-ready numeric">
                        <i class="bpr-dot is-emerald" aria-hidden="true"></i>
                        <span data-bp-top-ready><?= (int)$bpRound['total_ready'] ?></span> ready
                    </span>
                    <span class="bpr-count-chip<?= (int)$bpRound['total_needs_review'] > 0 ? ' is-warn' : ' is-clear' ?> numeric" data-bp-top-flagged-chip>
                        <i class="bpr-dot<?= (int)$bpRound['total_needs_review'] > 0 ? ' is-coral' : ' is-muted' ?>" aria-hidden="true"></i>
                        <span data-bp-top-flagged><?= (int)$bpRound['total_needs_review'] ?></span> need review
                    </span>
                </div>
                <div class="bpr-filter-seg" role="group" aria-label="Filter BP rows" data-bp-filter-group>
                    <button type="button" class="bpr-filter-btn is-active" data-bp-filter="all" aria-pressed="true">All</button>
                    <button type="button" class="bpr-filter-btn" data-bp-filter="flagged" aria-pressed="false">
                        Flagged (<span class="numeric" data-bp-filter-count><?= (int)$bpRound['total_needs_review'] ?></span>)
                    </button>
                </div>
                <button type="button" class="bpr-jump-cta" data-bp-jump-flagged<?= (int)$bpRound['total_needs_review'] < 1 ? ' hidden' : '' ?>>
                    <span>Jump to flagged</span>
                    <span aria-hidden="true">↓</span>
                </button>
            </div>
        </header>

        <!-- Post-Save Clinical Follow-Up Strip for Confirmed Elevated BP (>= 140/90 mmHg) -->
        <?php if (!empty($bpRound['elevated_saved'])):
            $elCount = count($bpRound['elevated_saved']);
        ?>
            <section class="bpr-elev-alert" role="status" aria-label="Elevated blood pressure follow-up list">
                <div class="bpr-elev-head">
                    <span class="bpr-elev-badge">Screening attention · ≥ 140/90</span>
                    <strong><?= $elCount ?> saved <?= $elCount === 1 ? 'reading needs' : 'readings need' ?> clinical follow-up check</strong>
                </div>
                <ul class="bpr-elev-list">
                    <?php foreach ($bpRound['elevated_saved'] as $el): ?>
                        <li class="bpr-elev-item">
                            <div class="bpr-elev-copy">
                                <strong><?= h($el['full_name']) ?></strong>
                                <span class="bpr-elev-bp numeric"><?= (int)$el['systolic'] ?>/<?= (int)$el['diastolic'] ?> mmHg</span>
                                <small><?= h($el['employee_no']) ?> · <?= h($el['office_at_reading']) ?><?= !empty($el['measured_time']) ? ' · ' . h($el['measured_time']) : '' ?></small>
                            </div>
                            <div class="bpr-elev-acts">
                                <a class="bpr-elev-link" href="<?= h(url('chart', ['id' => (int)$el['employee_id'], 'section' => 'treatment'])) ?>">Open chart</a>
                                <a class="bpr-elev-cta" href="<?= h(url('visit_new', ['employee' => (int)$el['employee_id']])) ?>">Record visit ↗</a>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <!-- Duplicate Scan Alert -->
        <?php if (!empty($bpRound['duplicates'])): ?>
            <div class="bpr-alert-strip is-dup" role="status">
                <strong>Possible duplicate scan:</strong>
                This file matches
                <?php foreach ($bpRound['duplicates'] as $dIdx => $dup): ?>
                    <?= $dIdx > 0 ? ', ' : '' ?>
                    <a class="text-link" href="<?= h(url('bp_round', ['id' => $dup['id']])) ?>">BP Round #<?= (int)$dup['id'] ?> (<?= h($dup['status']) ?> · <?= h(date_label(substr((string)$dup['created_at'], 0, 10))) ?>)</a>
                <?php endforeach; ?>.
                Review carefully before saving to avoid duplicate entries.
            </div>
        <?php endif; ?>

        <!-- OCR Warnings / Guidance -->
        <?php if (!empty($bpRound['warnings'])): ?>
            <div class="bpr-alert-strip" role="status">
                <strong>Review note:</strong>
                <?= h(implode(' · ', $bpRound['warnings'])) ?>
            </div>
        <?php endif; ?>

        <!-- Mobile Switcher: Review | Original (preserves all edits in DOM without reloading!) -->
        <?php if ($hasSource): ?>
            <div class="bpr-mob-tabs" role="tablist" aria-label="Switch between Review and Original sheet">
                <button type="button" class="bpr-mob-tab is-active" role="tab" aria-selected="true" data-bp-pane-tab="review">
                    Review (<?= count($bpRound['divisions']) ?>)
                </button>
                <button type="button" class="bpr-mob-tab" role="tab" aria-selected="false" data-bp-pane-tab="original">
                    Original sheet
                </button>
            </div>
        <?php endif; ?>

        <div class="bpr-split-layout<?= $hasSource ? '' : ' is-no-source' ?>">
            <!-- LEFT PANE: High-Contrast Studio Zoomable Original Viewer -->
            <?php if ($hasSource): ?>
                <aside class="bpr-orig-pane is-pane-hidden" data-bp-pane="original">
                    <div class="bpr-orig-card">
                        <div class="bpr-orig-head">
                            <div class="bpr-orig-title">
                                <?php ui_icon('report', 'bpr-orig-ic'); ?>
                                <strong>Original BP sheet</strong>
                                <span class="bpr-spot-chip" data-bp-spot-badge hidden></span>
                            </div>
                            <div class="bpr-orig-tools">
                                <?php if (!$isPdfSource): ?>
                                    <button type="button" class="bpr-zoom-btn" data-bp-zoom="out" aria-label="Zoom out">−</button>
                                    <span class="bpr-zoom-pct numeric" data-bp-zoom-label>100%</span>
                                    <button type="button" class="bpr-zoom-btn" data-bp-zoom="in" aria-label="Zoom in">+</button>
                                    <button type="button" class="bpr-zoom-btn" data-bp-zoom="reset" aria-label="Reset zoom">Fit</button>
                                <?php endif; ?>
                                <a class="bpr-zoom-btn is-full" href="<?= h($sourceUrl) ?>"
                                   data-xray-open
                                   data-xray-src="<?= h($sourceUrl) ?>"
                                   data-xray-download="<?= h($downloadUrl) ?>"
                                   data-xray-kind="<?= $isPdfSource ? 'pdf' : 'image' ?>"
                                   data-xray-title="<?= h('BP Round #' . $bpRound['id']) ?>"
                                   data-xray-meta="<?= h($bpRound['source_name']) ?>">Full ↗</a>
                            </div>
                        </div>

                        <?php if ($isPdfSource): ?>
                            <div class="bpr-pdf-frame-wrap">
                                <iframe class="bpr-pdf-iframe" src="<?= h($sourceUrl) ?>" title="Original BP Round PDF"></iframe>
                            </div>
                        <?php else: ?>
                            <div class="bpr-canvas-stage" data-bp-orig-stage data-bp-orig-src="<?= h($sourceUrl) ?>">
                                <canvas class="bpr-orig-canvas" data-bp-orig-canvas></canvas>
                            </div>
                            <p class="bpr-orig-hint">Scroll or use + / − to zoom · Drag to pan · Double-click to zoom 2×</p>
                        <?php endif; ?>
                    </div>
                </aside>
            <?php endif; ?>

            <!-- RIGHT PANE: Swiss-Medical Editable Division Cards + Matte Obsidian Save Bar -->
            <section class="bpr-review-pane" data-bp-pane="review">
                <form method="post" class="stack bpr-review-form" id="bp-review-form" data-bp-review-form
                      data-employees-json="<?= h($empJsonPayload) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="round_id" value="<?= (int)$bpRound['id'] ?>">
                    <input type="hidden" name="action" value="bp_save_draft" data-bp-action-input>
                    <input type="hidden" name="division_id" value="" data-bp-div-id-input>
                    <input type="hidden" name="mark_reviewed" value="" data-bp-mark-input>

                    <?php foreach ($bpRound['divisions'] as $divIdx => $div):
                        $did = (int)$div['id'];
                        $dState = (string)$div['review_state']; // draft | reviewed | saved
                        $isSavedDiv = $dState === 'saved';
                        $isReviewedDiv = $dState === 'reviewed';
                        $hasOfficeErr = trim((string)$div['matched_office']) === '';
                        $hasDateErr = !valid_date((string)($div['measurement_date'] ?? ''));
                    ?>
                        <section class="card bpr-div-card is-state-<?= h($dState) ?>" data-bp-div-card="<?= $did ?>" data-div-state="<?= h($dState) ?>">
                            <header class="bpr-div-head">
                                <div class="bpr-div-top-meta">
                                    <div class="bpr-div-kicker-row">
                                        <span class="bpr-div-index numeric">Division <?= $divIdx + 1 ?></span>
                                        <?php if ($div['raw_heading'] !== '' && strcasecmp($div['raw_heading'], $div['matched_office']) !== 0): ?>
                                            <span class="bpr-paper-chip">Paper: “<?= h($div['raw_heading']) ?>”</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="bpr-div-state-pill is-<?= h($dState) ?>" data-bp-div-pill="<?= $did ?>">
                                        <?= $isSavedDiv ? 'Saved to history' : ($isReviewedDiv ? 'Reviewed · ready to save' : 'Draft') ?>
                                    </span>
                                </div>

                                <div class="bpr-div-title-row">
                                    <label class="bpr-inline-lbl<?= $hasOfficeErr ? ' is-flagged-field' : '' ?>"<?= $hasOfficeErr ? ' data-bp-flagged="1"' : '' ?>>
                                        <span>Office / Division</span>
                                        <select name="divisions[<?= $did ?>][matched_office]" data-bp-div-office="<?= $did ?>" <?= $isSavedDiv ? 'disabled' : '' ?>>
                                            <option value="">Select office (Needs review)…</option>
                                            <?php foreach ($bpOffices as $offOpt): ?>
                                                <option value="<?= h($offOpt) ?>" <?= $div['matched_office'] === $offOpt ? 'selected' : '' ?>><?= h($offOpt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>

                                    <label class="bpr-inline-lbl bpr-date-lbl<?= $hasDateErr ? ' is-flagged-field' : '' ?>"<?= $hasDateErr ? ' data-bp-flagged="1"' : '' ?>>
                                        <span>Measurement date</span>
                                        <input type="date" name="divisions[<?= $did ?>][measurement_date]"
                                               value="<?= h((string)($div['measurement_date'] ?? '')) ?>"
                                               data-bp-div-date="<?= $did ?>"
                                               <?= $isSavedDiv ? 'disabled' : '' ?>>
                                    </label>
                                </div>

                                <div class="bpr-div-status-bar">
                                    <span class="bpr-div-counts numeric">
                                        <span class="bpr-cnt-seg"><i class="bpr-dot is-emerald" aria-hidden="true"></i><strong><span data-bp-div-ready><?= (int)$div['ready_count'] ?></span> ready</strong></span>
                                        <span class="bpr-cnt-sep" aria-hidden="true">·</span>
                                        <span class="bpr-cnt-seg<?= (int)$div['needs_review_count'] > 0 ? ' is-warn-txt' : '' ?>" data-bp-div-warn-seg>
                                            <i class="bpr-dot<?= (int)$div['needs_review_count'] > 0 ? ' is-coral' : ' is-muted' ?>" aria-hidden="true"></i>
                                            <strong><span data-bp-div-flagged><?= (int)$div['needs_review_count'] ?></span> <span data-bp-div-flagged-lbl><?= (int)$div['needs_review_count'] === 1 ? 'needs review' : 'need review' ?></span></strong>
                                        </span>
                                    </span>
                                </div>

                                <?php if ($div['div_issues'] && !$isSavedDiv): ?>
                                    <p class="bpr-div-warn"><?= h(implode(' · ', $div['div_issues'])) ?></p>
                                <?php endif; ?>
                            </header>

                            <div class="bpr-rows-list" data-bp-div-rows="<?= $did ?>">
                                <?php foreach ($div['rows'] as $row):
                                    $rid = (int)$row['id'];
                                    $isExcl = !empty($row['excluded']);
                                    $isRowSaved = !empty($row['saved_vital_id']);
                                    $issues = $row['issues'] ?? [];
                                    $isFlagged = !$isExcl && !$isRowSaved && !empty($issues);
                                    $sysVal = $row['systolic'] !== null ? (int)$row['systolic'] : null;
                                    $diaVal = $row['diastolic'] !== null ? (int)$row['diastolic'] : null;
                                    $sysBlank = $sysVal === null;
                                    $diaBlank = $diaVal === null;
                                    $bpTone = $bpToneClass($sysVal, $diaVal);
                                    $hasOptData = trim((string)$row['measured_time']) !== '' || $row['pulse'] !== null;
                                    $empDisplay = $row['matched_full_name']
                                        ? ($row['matched_full_name'] . ' (' . $row['matched_employee_no'] . ')')
                                        : '';
                                ?>
                                    <div class="bpr-row<?= $isFlagged ? ' is-flagged' : '' ?><?= $isExcl ? ' is-excluded' : '' ?><?= $isRowSaved ? ' is-saved' : '' ?>"
                                         data-bp-row="<?= $rid ?>"
                                         data-bp-div-owner="<?= $did ?>"
                                         data-bp-page="<?= (int)$row['page_num'] ?>"
                                         <?= (isset($row['y_pos']) && (float)$row['y_pos'] > 0) ? 'data-bp-y="' . h((string)$row['y_pos']) . '"' : '' ?>
                                         data-bp-paper-label="<?= h($row['raw_name'] ?: ($row['raw_employee_no'] ?: 'Row')) ?>"
                                         <?= $isFlagged ? 'data-bp-flagged="1"' : '' ?>>
                                        <input type="hidden" name="rows[<?= $rid ?>][excluded]" value="<?= $isExcl ? '1' : '0' ?>" data-bp-excl-input>

                                        <div class="bpr-row-main">
                                            <!-- Paper Readout + Searchable Employee Picker -->
                                            <div class="bpr-row-emp">
                                                <div class="bpr-paper-line">
                                                    <span class="bpr-paper-lbl">Paper</span>
                                                    <strong><?= h($row['raw_name'] ?: ($row['raw_employee_no'] ?: 'Manual row')) ?></strong>
                                                    <?php if ($row['raw_employee_no'] !== ''): ?>
                                                        <span class="bpr-id-tag numeric"><?= h($row['raw_employee_no']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($row['raw_bp_text'] !== ''): ?>
                                                        <span class="bpr-raw-bp numeric"><?= h($row['raw_bp_text']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ((int)$row['page_num'] > 1): ?>
                                                        <span class="bpr-pg-tag">p.<?= (int)$row['page_num'] ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($isRowSaved): ?>
                                                        <span class="bpr-saved-tag">Saved</span>
                                                    <?php else: ?>
                                                        <span class="bpr-flag-pill" data-bp-row-flag-pill<?= $isFlagged ? '' : ' hidden' ?>>Needs review</span>
                                                        <span class="bpr-resolved-pill" data-bp-row-resolved-pill hidden>Ready</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="bpr-emp-picker" data-bp-emp-picker data-preferred-office="<?= h($div['matched_office']) ?>">
                                                    <input type="hidden" name="rows[<?= $rid ?>][employee_id]" value="<?= $row['employee_id'] ? (int)$row['employee_id'] : '' ?>" data-bp-emp-id>
                                                    <input type="search"
                                                           class="bpr-emp-search<?= empty($row['employee_id']) && !$isExcl ? ' is-needs-input' : '' ?>"
                                                           value="<?= h($empDisplay) ?>"
                                                           placeholder="Search employee name, ID, or office…"
                                                           autocomplete="off"
                                                           data-bp-emp-input
                                                           <?= $isSavedDiv || $isRowSaved ? 'disabled' : '' ?>>
                                                    <div class="bpr-emp-menu" data-bp-emp-menu hidden></div>
                                                </div>

                                                <?php if (!empty($row['candidates']) && !$isSavedDiv && !$isRowSaved): ?>
                                                    <div class="bpr-cand-bar" data-bp-cand-bar>
                                                        <span class="bpr-cand-lbl">Quick pick:</span>
                                                        <?php foreach ($row['candidates'] as $cand): ?>
                                                            <button type="button"
                                                                    class="bpr-cand-chip"
                                                                    data-bp-quick-pick
                                                                    data-emp-id="<?= (int)$cand['id'] ?>"
                                                                    data-emp-label="<?= h($cand['full_name'] . ' (' . $cand['employee_no'] . ')') ?>">
                                                                <strong><?= h($cand['full_name']) ?></strong>
                                                                <small class="numeric"><?= h($cand['employee_no']) ?><?= $cand['hint'] !== '' ? ' · ' . h($cand['hint']) : '' ?></small>
                                                            </button>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($row['match_note'] !== '' && !$isRowSaved): ?>
                                                    <small class="bpr-match-note" data-bp-match-note><?= h($row['match_note']) ?></small>
                                                <?php endif; ?>
                                            </div>

                                            <!-- Unified Precision Sphygmomanometer Systolic / Diastolic Capsule -->
                                            <div class="bpr-bp-capsule <?= h($bpTone) ?>" data-bp-capsule>
                                                <span class="bpr-bp-tone-dot" aria-hidden="true"></span>
                                                <label class="bpr-bp-cell<?= ($sysBlank || !empty($row['unclear_digits'])) && !$isExcl && !$isRowSaved ? ' is-blank' : '' ?>">
                                                    <span>SYS</span>
                                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3"
                                                           name="rows[<?= $rid ?>][systolic]"
                                                           value="<?= $sysVal !== null ? $sysVal : '' ?>"
                                                           placeholder="—"
                                                           class="numeric"
                                                           data-bp-num="sys"
                                                           <?= $isSavedDiv || $isRowSaved ? 'disabled' : '' ?>>
                                                </label>
                                                <span class="bpr-bp-slash" aria-hidden="true">/</span>
                                                <label class="bpr-bp-cell<?= ($diaBlank || !empty($row['unclear_digits'])) && !$isExcl && !$isRowSaved ? ' is-blank' : '' ?>">
                                                    <span>DIA</span>
                                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3"
                                                           name="rows[<?= $rid ?>][diastolic]"
                                                           value="<?= $diaVal !== null ? $diaVal : '' ?>"
                                                           placeholder="—"
                                                           class="numeric"
                                                           data-bp-num="dia"
                                                           <?= $isSavedDiv || $isRowSaved ? 'disabled' : '' ?>>
                                                </label>
                                                <span class="bpr-bp-unit" aria-hidden="true">mmHg</span>
                                            </div>
                                        </div>

                                        <!-- Compact Utility Strip: Collapsible Time/Pulse Drawer + Repeat Guard + Exclude -->
                                        <div class="bpr-row-foot">
                                            <details class="bpr-opt-drawer"<?= $hasOptData ? ' open' : '' ?>>
                                                <summary class="bpr-opt-summary">
                                                    <span><?= $hasOptData ? 'Time &amp; pulse' : '+ Time / pulse' ?></span>
                                                </summary>
                                                <div class="bpr-opt-fields">
                                                    <label class="bpr-mini-inp">
                                                        <span>Time</span>
                                                        <input type="time" name="rows[<?= $rid ?>][measured_time]"
                                                               value="<?= h((string)$row['measured_time']) ?>"
                                                               <?= $isSavedDiv || $isRowSaved ? 'disabled' : '' ?>>
                                                    </label>
                                                    <label class="bpr-mini-inp is-pulse">
                                                        <span>Pulse</span>
                                                        <input type="text" inputmode="numeric" maxlength="3"
                                                               name="rows[<?= $rid ?>][pulse]"
                                                               value="<?= $row['pulse'] !== null ? (int)$row['pulse'] : '' ?>"
                                                               placeholder="bpm"
                                                               class="numeric"
                                                               <?= $isSavedDiv || $isRowSaved ? 'disabled' : '' ?>>
                                                    </label>
                                                </div>
                                            </details>

                                            <div class="bpr-row-flags">
                                                <?php if (!empty($row['existing_bp']) && !$isRowSaved):
                                                    $exBp = $row['existing_bp'];
                                                ?>
                                                    <label class="bpr-repeat-guard">
                                                        <input type="checkbox" name="rows[<?= $rid ?>][allow_repeat]" value="1"
                                                               <?= !empty($row['allow_repeat']) ? 'checked' : '' ?>
                                                               <?= $isSavedDiv ? 'disabled' : '' ?>>
                                                        <span>Existing <?= (int)$exBp['systolic'] ?>/<?= (int)$exBp['diastolic'] ?> (<?= h($exBp['source']) ?>) · Record repeat</span>
                                                    </label>
                                                <?php endif; ?>

                                                <?php if (!$isRowSaved && !$isSavedDiv): ?>
                                                    <button type="button" class="bpr-excl-btn" data-bp-toggle-excl>
                                                        <?= $isExcl ? 'Restore row' : 'Exclude' ?>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <p class="bpr-row-issue" data-bp-row-issue<?= $isFlagged ? '' : ' hidden' ?>><?= h(implode(' · ', $issues)) ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="bpr-filter-empty" data-bp-div-filter-empty hidden>All rows in this division are ready — switch filter to “All” to inspect them.</p>

                            <?php if (!$isSavedDiv): ?>
                                <footer class="bpr-div-foot">
                                    <button type="button" class="bpr-soft-btn" data-bp-add-row="<?= $did ?>">+ Add missed row</button>
                                    <div class="bpr-div-review-acts">
                                        <?php if ($isReviewedDiv): ?>
                                            <button type="button" class="bpr-soft-btn" data-bp-review-btn data-div-id="<?= $did ?>" data-mark="0">Reopen draft</button>
                                        <?php else: ?>
                                            <button type="button" class="bpr-confirm-btn<?= !empty($div['can_mark_reviewed']) ? ' is-ready-to-confirm' : '' ?>" data-bp-review-btn data-div-id="<?= $did ?>" data-mark="1">Mark division reviewed</button>
                                        <?php endif; ?>
                                    </div>
                                </footer>
                            <?php else: ?>
                                <footer class="bpr-div-foot is-saved-foot">
                                    <small>✓ Saved <?= $div['saved_at'] ? h(date('d M Y · H:i', strtotime((string)$div['saved_at']))) : '' ?><?= !empty($div['saver_name']) ? ' by ' . h($div['saver_name']) : '' ?></small>
                                </footer>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>

                    <!-- Inline Undo Toast for Excluded Rows -->
                    <div class="bpr-undo-toast" data-bp-undo-toast role="status" aria-live="polite" hidden>
                        <span data-bp-undo-text>Row excluded.</span>
                        <button type="button" class="bpr-undo-btn" data-bp-undo-btn>Undo</button>
                    </div>

                    <!-- Floating Matte Obsidian Bottom Command Bar -->
                    <div class="bpr-bottom-bar">
                        <div class="bpr-bottom-left">
                            <button type="button" class="bpr-dock-ghost" data-bp-add-div-btn>+ Add division</button>
                            <button type="button" class="bpr-dock-ghost" data-bp-save-draft-btn>Save draft</button>
                        </div>
                        <button type="button"
                                class="bpr-commit-btn"
                                data-bp-commit-btn
                                <?= (int)$bpRound['reviewed_divisions'] < 1 ? 'disabled' : '' ?>>
                            <span>Save reviewed readings<?= (int)$bpRound['reviewed_divisions'] > 0 ? ' (' . (int)$bpRound['reviewed_divisions'] . ' ' . ((int)$bpRound['reviewed_divisions'] === 1 ? 'division' : 'divisions') . ')' : '' ?></span>
                        </button>
                    </div>
                </form>

                <!-- Template for Nurse-Added Missed Rows -->
                <template id="bp-new-row-template">
                    <div class="bpr-row is-new-row" data-bp-new-row>
                        <div class="bpr-row-main">
                            <div class="bpr-row-emp">
                                <div class="bpr-paper-line">
                                    <span class="bpr-paper-lbl">Added row</span>
                                </div>
                                <div class="bpr-emp-picker" data-bp-emp-picker>
                                    <input type="hidden" data-bp-emp-id data-name-tpl="new_rows[__DIV__][__IDX__][employee_id]">
                                    <input type="search" class="bpr-emp-search is-needs-input" placeholder="Search employee name, ID, or office…" autocomplete="off" data-bp-emp-input>
                                    <div class="bpr-emp-menu" data-bp-emp-menu hidden></div>
                                </div>
                            </div>
                            <div class="bpr-bp-capsule is-blank" data-bp-capsule>
                                <span class="bpr-bp-tone-dot" aria-hidden="true"></span>
                                <label class="bpr-bp-cell is-blank">
                                    <span>SYS</span>
                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" placeholder="—" class="numeric" data-bp-num="sys" data-name-tpl="new_rows[__DIV__][__IDX__][systolic]">
                                </label>
                                <span class="bpr-bp-slash" aria-hidden="true">/</span>
                                <label class="bpr-bp-cell is-blank">
                                    <span>DIA</span>
                                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" placeholder="—" class="numeric" data-bp-num="dia" data-name-tpl="new_rows[__DIV__][__IDX__][diastolic]">
                                </label>
                                <span class="bpr-bp-unit" aria-hidden="true">mmHg</span>
                            </div>
                        </div>
                        <div class="bpr-row-foot">
                            <details class="bpr-opt-drawer">
                                <summary class="bpr-opt-summary"><span>+ Time / pulse</span></summary>
                                <div class="bpr-opt-fields">
                                    <label class="bpr-mini-inp">
                                        <span>Time</span>
                                        <input type="time" data-name-tpl="new_rows[__DIV__][__IDX__][measured_time]">
                                    </label>
                                    <label class="bpr-mini-inp is-pulse">
                                        <span>Pulse</span>
                                        <input type="text" inputmode="numeric" maxlength="3" placeholder="bpm" class="numeric" data-name-tpl="new_rows[__DIV__][__IDX__][pulse]">
                                    </label>
                                </div>
                            </details>
                            <button type="button" class="bpr-excl-btn" data-bp-remove-new>Remove</button>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </div>
<?php endif; ?>
