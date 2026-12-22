<?php
// Rendered only for an employee's own editable lab scan.
$draft = $report['review_status'] === 'employee_draft';
$reportUrl = url('report', ['id' => $report['id']]);
$renderReading = static function (array $test): void {
    $name = $test['test_name'] ?? '';
    ?>
    <div class="result-row lab-entry">
        <div class="lab-entry-main">
            <label>Test name<input name="test_name[]" maxlength="120" value="<?= h($name) ?>" placeholder="Test name"></label>
            <label>Result<input name="result_value[]" maxlength="200" value="<?= h($test['result_value'] ?? '') ?>" placeholder="Value" class="numeric"></label>
            <label>Unit<input name="unit[]" maxlength="40" value="<?= h($test['unit'] ?? '') ?>" placeholder="Unit"></label>
        </div>
        <input type="hidden" name="original_row[]" value="<?= (int)($test['row_order'] ?? 0) ?>">
        <details>
            <summary><?= h(!empty($test['reference_range']) ? 'Ref ' . $test['reference_range'] : 'Reference range') ?> · More</summary>
            <div class="lab-entry-extra">
                <label>Printed reference range<input name="reference_range[]" maxlength="200" value="<?= h($test['reference_range'] ?? '') ?>"></label>
                <label>Panel<select name="panel[]">
                    <option value="">Auto panel</option>
                    <?php foreach (LAB_PANELS as $panel): ?>
                        <option <?= ($test['panel'] ?? '') === $panel ? 'selected' : '' ?>><?= h($panel) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Printed remark<input name="remark[]" maxlength="200" value="<?= h($test['remark'] ?? '') ?>"></label>
                <button type="button" class="quiet" data-remove-row>Remove test</button>
            </div>
        </details>
    </div>
    <?php
};
?>
<form method="post" class="lab-editor" data-once-form data-guard-unsaved autocomplete="off">
    <?php form_action('employee_lab', ['report_id' => $report['id'], 'edit_version' => $report['edit_version']]); ?>
    <div class="report-top-nav">
        <a class="text-link back-pill-link" href="<?= h($draft ? url('reports') : $reportUrl) ?>">← <?= $draft ? 'My reports' : 'Report' ?></a>
        <span class="status needs_review"><?= $draft ? 'Draft · Not sent' : 'Pending review' ?></span>
    </div>
    <section class="card panel lab-editor-head">
        <h1><?= $draft ? 'Check your lab report' : 'Correct your lab report' ?></h1>
        <p><?= $draft ? 'Compare the fields with your scan before sending it to the clinic.' : 'The clinic has your scan. You can send corrections until a nurse or doctor updates the report.' ?></p>
        <a class="button secondary" href="<?= h(url('source', ['id' => $report['id'], 'inline' => 1])) ?>"
           <?= scan_viewer_attrs((int)$report['id'], (string)$report['source_mime'], 'Original lab report', $report['source_name'] ?? '') ?>>View original scan</a>
        <div class="lab-fields">
            <label>Laboratory<input name="laboratory" maxlength="120" value="<?= h($report['laboratory']) ?>"></label>
            <label>Report number<input name="report_no" maxlength="60" value="<?= h($report['report_no'] ?? '') ?>"></label>
            <label>Result date<input type="date" name="report_date" min="1900-01-01" max="2099-12-31" value="<?= h($report['report_date'] ?? '') ?>"></label>
            <label>APE year<input type="number" name="ape_year" min="1900" max="2099" required value="<?= h($report['ape_year'] ?? '') ?>"></label>
        </div>
    </section>
    <section class="card panel lab-readings">
        <h2>Test results</h2>
        <p>Copy only what’s printed. Leave unclear values blank for the clinic to check.</p>
        <?php if (!$report['results']): ?>
            <p class="notice warn">No readings were extracted. You can submit the original scan for manual review.</p>
        <?php endif; ?>
        <div data-test-rows>
            <?php foreach ($report['results'] ?: [[]] as $test) $renderReading($test); ?>
        </div>
        <template id="result-row-template"><?php $renderReading([]); ?></template>
        <button type="button" class="quiet" data-add-row <?= count($report['results']) >= 40 ? 'disabled' : '' ?>>+ Add test</button>
    </section>
    <input type="hidden" name="rows_complete" value="1">
    <div class="lab-editor-actions">
        <?php if ($draft): ?>
            <button type="submit" name="intent" value="save" class="button secondary">Save draft</button>
            <button type="submit" name="intent" value="submit" class="button primary">Submit to clinic</button>
        <?php else: ?>
            <a href="<?= h($reportUrl) ?>" class="button secondary">Cancel</a>
            <button type="submit" name="intent" value="correct" class="button primary">Submit corrections</button>
        <?php endif; ?>
    </div>
</form>
