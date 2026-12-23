<?php
declare(strict_types=1);

/**
 * Central POST form handler for authenticated workspaces.
 *
 * Preconditions enforced in public/index.php before requiring this file:
 * - User session is authenticated and account is enabled.
 * - CSRF token has passed constant-time validation via check_csrf().
 *
 * Every action enforces workspace/role allowlists and delegates database mutations
 * to transactional functions in records.php, clinical.php, consultations.php, or bp_rounds.php.
 */

// --- 1. Session Control, Workspace Switcher & Per-Workspace Action Allowlist ---

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    redirect('login');
}

// Allow designated staff accounts who also have a linked DepEd employee record to toggle Clinic/ICT <-> My Health.
if ($action === 'switch_workspace') {
    if (!can_switch_workspace($user)) {
        problem(403, 'Workspace switching is only available for employees with assigned operational access.');
    }
    $mode = post('mode') === 'employee' ? 'employee' : 'staff';
    $_SESSION['workspace_mode'] = $mode;
    redirect(home_page($user));
}

// Server-side action allowlist per active workspace: ICT staff view has zero clinical actions.
if ($workspaceMode === 'employee') {
    $permitted = ['upload', 'upload_batch_item', 'sample', 'employee_lab', 'save_profile', 'submit_checkin', 'create_consultation', 'consult_action', 'change_password', 'revoke_other_sessions', 'accept_privacy_consent', 'upload_avatar', 'remove_avatar'];
} elseif ($user['role'] === 'ict') {
    $permitted = ['ict_provision_account', 'ict_update_employment', 'ict_archive_personnel', 'ict_restore_personnel', 'ict_reset_general_password', 'ict_unlock_login', 'assign_access', 'toggle_account_status', 'link_account_employee', 'change_password', 'revoke_other_sessions', 'accept_privacy_consent', 'upload_avatar', 'remove_avatar'];
} else {
    $permitted = ['start_review', 'return_lab', 'save_report', 'save_interpretation', 'retry_ocr', 'receive_paper', 'save_profile',
        'assess_ape', 'save_visit', 'consult_action', 'change_password', 'revoke_other_sessions', 'accept_privacy_consent', 'upload_avatar', 'remove_avatar',
        'bp_scan_upload', 'bp_manual_create', 'bp_save_draft', 'bp_toggle_review', 'bp_add_division', 'bp_save_reviewed'];
}
if (!in_array($action, $permitted, true)) {
    problem(403, 'This action is unavailable in your workspace.');
}

$actor = (int)$user['id'];
// Personnel actions are always pinned to their own linked employee_id; POSTed employee_id is ignored.
$targetEmployee = $ownId ?? (int)post('employee_id');

// Record explicit RA 10173 Data Privacy consent for the authenticated account.
if ($action === 'accept_privacy_consent') {
    $wantsJson = post('response_mode') === 'json';
    $agreed = post('privacy_agree') === '1';
    if (!$agreed) {
        if ($wantsJson) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Please confirm that you agree to the Data Privacy Notice before continuing.']);
            exit;
        }
        flash('Please check the consent box to proceed.', 'error');
        redirect('welcome');
    }
    try {
        execute(
            $db,
            'UPDATE accounts SET privacy_consent_at = NOW(), privacy_consent_version = ? WHERE id = ? AND enabled = 1',
            [PRIVACY_NOTICE_VERSION, $actor]
        );
        record_event($db, $actor, 'account', $actor, 'privacy_consent_accepted');
        $savedAt = (string)(row($db, 'SELECT privacy_consent_at FROM accounts WHERE id = ?', [$actor])['privacy_consent_at'] ?? date('Y-m-d H:i:s'));
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'version' => PRIVACY_NOTICE_VERSION, 'consented_at' => $savedAt]);
            exit;
        }
        flash('Thank you. Your RA 10173 privacy consent has been recorded.');
    } catch (Throwable) {
        if ($wantsJson) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Could not record privacy consent right now. Please try again.']);
            exit;
        }
        flash('Could not record privacy consent right now. Please try again.', 'error');
    }
    redirect('welcome');
}

// --- 2. Laboratory / Imaging / ECG Scan Intake (Async Batch JSON & Standard Form Fallback) ---

// Process one queued file per request so multi-page uploads do not exceed PHP post_max_size.
if ($action === 'upload_batch_item') {
    $scan = null;
    $sendJson = static function (int $status, array $payload): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    try {
        clinical_employee($db, $targetEmployee);
        $type = document_type(post('document_type') ?: 'laboratory');
        $cycle = ape_year(post('ape_year'), $clinic || $type !== 'laboratory');
        // Fall back to base64 staging when mobile browsers or proxies interrupt multipart uploads.
        $hasMultipart = isset($_FILES['report_file']) && is_array($_FILES['report_file'])
            && (int)($_FILES['report_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $b64Payload = post('file_b64');
        $scan = (!$hasMultipart && $b64Payload !== '')
            ? stage_scan_from_base64($config, $b64Payload, post('file_name') ?: 'camera-scan.jpg')
            : stage_scan($config, false);
        // Check whether this employee has already submitted the same file (matched by SHA-256 hash).
        $duplicate = row($db, 'SELECT id, review_status FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $scan['hash']]);
        if ($duplicate) {
            delete_scan($config, $scan);
            $dupId = (int)$duplicate['id'];
            $sendJson(200, [
                'ok' => true,
                'status' => 'duplicate',
                'report_id' => $dupId,
                'filename' => $scan['name'],
                'document_type' => $type,
                'engine' => 'existing',
                'reading_count' => 0,
                'panels' => [],
                'draft' => $duplicate['review_status'] === 'employee_draft',
                'review_url' => url($clinic && $duplicate['review_status'] === 'needs_review' ? 'review' : 'report', ['id' => $dupId]),
                'report_url' => url('report', ['id' => $dupId]),
                'message' => 'Already uploaded earlier — linked to existing report #' . $dupId . '.',
            ]);
        }
        // Send the validated document to the Python OCR service.
        $extraction = read_scan($config, $scan, $type);
        // Reclassify laboratory uploads to ECG or X-Ray when OCR detects imaging with no standard lab rows.
        $detectedType = (string)($extraction['fields']['detected_type'] ?? '');
        if ($type === 'laboratory' && in_array($detectedType, ['xray', 'ecg'], true)) {
            $hasLabRows = (bool)array_filter($extraction['results'], static fn(array $r): bool => ($r['panel'] ?? '') !== 'ECG');
            if (!$hasLabRows) {
                $type = $detectedType;
            }
        }
        if ($type !== 'laboratory') {
            if ($type !== 'ecg') {
                $extraction['results'] = [];
            }
            $extraction['warnings'] = [];
            $extraction['document_check'] = 'attachment_review';
        }
        $draft = !$clinic && $type === 'laboratory';
        $newId = create_report($db, $targetEmployee, $cycle, $actor, $scan, $extraction, $type, !$clinic);
        $readingCount = count(array_filter($extraction['results'], static fn(array $r): bool => trim((string)($r['test_name'] ?? '')) !== '' && trim((string)($r['result_value'] ?? '')) !== ''));
        $hasExtractedInterp = trim((string)($extraction['fields']['interpretation'] ?? '')) !== '';
        $panelSet = [];
        foreach ($extraction['results'] as $rRow) {
            if (trim((string)($rRow['test_name'] ?? '')) !== '') {
                $panelSet[$type === 'ecg' ? 'ECG' : lab_panel($rRow)] = true;
            }
        }
        $panels = array_keys($panelSet);
        $previewTokens = [];
        foreach ($extraction['results'] as $rRow) {
            $tName = trim((string)($rRow['test_name'] ?? ''));
            $tVal = trim((string)($rRow['result_value'] ?? ''));
            if ($tName !== '' && $tVal !== '') {
                $tUnit = trim((string)($rRow['unit'] ?? ''));
                $chip = mb_strimwidth($tName, 0, 18, '…') . ': ' . $tVal . ($tUnit !== '' ? ' ' . $tUnit : '');
                $previewTokens[] = mb_strimwidth($chip, 0, 32, '…');
                if (count($previewTokens) >= 5) {
                    break;
                }
            }
        }
        if (!$previewTokens && $hasExtractedInterp) {
            $interpLines = preg_split('/\r?\n/', trim((string)$extraction['fields']['interpretation'])) ?: [];
            foreach ($interpLines as $il) {
                $cleanIl = trim(preg_replace('/\s+/', ' ', $il) ?? '');
                if (mb_strlen($cleanIl) >= 4) {
                    $previewTokens[] = mb_strimwidth($cleanIl, 0, 34, '…');
                    if (count($previewTokens) >= 3) {
                        break;
                    }
                }
            }
        }
        if (!$previewTokens && !empty($extraction['fields']['laboratory'])) {
            $previewTokens[] = mb_strimwidth(trim((string)$extraction['fields']['laboratory']), 0, 32, '…');
        }
        if (!$previewTokens && !empty($extraction['fields']['report_date'])) {
            $previewTokens[] = 'Date: ' . (string)$extraction['fields']['report_date'];
        }
        $msg = $type === 'laboratory'
            ? ($readingCount > 0
                ? 'Extracted ' . $readingCount . ' ' . ($readingCount === 1 ? 'value' : 'values') . ($panels ? ' (' . implode(', ', $panels) . ')' : '')
                : ($draft ? 'Draft saved. Check the scan and submit it for manual review.' : 'Scan uploaded for manual review'))
            : ($type === 'ecg' && $readingCount > 0
                ? 'Extracted ' . $readingCount . ' ECG ' . ($readingCount === 1 ? 'measurement' : 'measurements') . ' into editable fields'
                : ($hasExtractedInterp
                    ? DOCUMENT_TYPES[$type] . ' details & findings extracted for review'
                    : DOCUMENT_TYPES[$type] . ' saved for clinic review'));
        $sendJson(200, [
            'ok' => true,
            'status' => $readingCount > 0 ? 'extracted' : 'saved',
            'report_id' => $newId,
            'draft' => $draft,
            'filename' => $scan['name'],
            'document_type' => $type,
            'engine' => (string)($extraction['engine'] ?? 'manual'),
            'reading_count' => $readingCount,
            'panels' => $panels,
            'extracted_preview' => $previewTokens,
            'review_url' => url($clinic ? 'review' : 'report', ['id' => $newId]),
            'report_url' => url('report', ['id' => $newId]),
            'message' => $msg,
        ]);
    } catch (PDOException) {
        if ($scan) {
            delete_scan($config, $scan);
            $duplicate = row($db, 'SELECT id, review_status FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $scan['hash']]);
            if ($duplicate) {
                $dupId = (int)$duplicate['id'];
                $sendJson(200, [
                    'ok' => true,
                    'status' => 'duplicate',
                    'report_id' => $dupId,
                    'filename' => $scan['name'],
                    'document_type' => post('document_type') ?: 'laboratory',
                    'engine' => 'existing',
                    'reading_count' => 0,
                    'panels' => [],
                    'draft' => $duplicate['review_status'] === 'employee_draft',
                    'review_url' => url($clinic && $duplicate['review_status'] === 'needs_review' ? 'review' : 'report', ['id' => $dupId]),
                    'report_url' => url('report', ['id' => $dupId]),
                    'message' => 'Already uploaded earlier — linked to existing report #' . $dupId . '.',
                ]);
            }
        }
        $sendJson(500, ['ok' => false, 'status' => 'error', 'message' => 'The report could not be saved. Try again.']);
    } catch (DomainException|RuntimeException $error) {
        if ($scan) {
            delete_scan($config, $scan);
        }
        $sendJson(422, ['ok' => false, 'status' => 'error', 'message' => $error->getMessage()]);
    }
}

// --- Lab report intake (single or multi-file fallback upload, demo sample, or manual clinic entry) ---
if (in_array($action, ['upload', 'sample', 'new_manual'], true)) {
    $scan = null;
    try {
        clinical_employee($db, $targetEmployee);
        $type = document_type($action === 'upload' ? (post('document_type') ?: 'laboratory') : 'laboratory');
        $cycle = ape_year(post('ape_year'), $clinic || $type !== 'laboratory');

        if ($action === 'upload') {
            $entries = uploaded_file_entries('report_files', 'report_file');
            if (!$entries) {
                throw new RuntimeException('Choose at least one PDF, JPG, or PNG file, or capture a page with your camera.');
            }
            if (count($entries) > 1) {
                $createdIds = [];
                $duplicates = 0;
                $errors = [];
                foreach ($entries as $entry) {
                    $itemScan = null;
                    try {
                        $itemScan = stage_scan($config, false, $entry);
                        $dup = row($db, 'SELECT id FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $itemScan['hash']]);
                        if ($dup) {
                            delete_scan($config, $itemScan);
                            $duplicates++;
                            continue;
                        }
                        $ext = read_scan($config, $itemScan, $type);
                        $itemType = $type;
                        $det = (string)($ext['fields']['detected_type'] ?? '');
                        if ($itemType === 'laboratory' && in_array($det, ['xray', 'ecg'], true)) {
                            $hasLabRows = (bool)array_filter($ext['results'], static fn(array $r): bool => ($r['panel'] ?? '') !== 'ECG');
                            if (!$hasLabRows) {
                                $itemType = $det;
                            }
                        }
                        if ($itemType !== 'laboratory') {
                            if ($itemType !== 'ecg') {
                                $ext['results'] = [];
                            }
                            $ext['warnings'] = [];
                            $ext['document_check'] = 'attachment_review';
                        }
                        $createdIds[] = create_report($db, $targetEmployee, $cycle, $actor, $itemScan, $ext, $itemType, !$clinic);
                    } catch (DomainException|RuntimeException|PDOException $e) {
                        if ($itemScan) {
                            delete_scan($config, $itemScan);
                        }
                        $errors[] = ($entry['name'] ?: 'File') . ': ' . ($e instanceof PDOException ? 'Could not save.' : $e->getMessage());
                    }
                }
                if ($createdIds) {
                    $summary = count($createdIds) . ' scanned ' . (count($createdIds) === 1 ? 'file' : 'files') . ' uploaded and processed with OCR.';
                    if ($duplicates > 0) {
                        $summary .= ' ' . $duplicates . ' duplicate ' . ($duplicates === 1 ? 'file was' : 'files were') . ' skipped.';
                    }
                    if ($errors) {
                        $summary .= ' ' . count($errors) . ' failed: ' . $errors[0];
                    }
                    flash($summary);
                    redirect('diagnostics', ['cat' => $type === 'other' ? 'laboratory' : $type, 'view' => 'results']);
                }
                throw new RuntimeException($errors ? implode(' ', array_slice($errors, 0, 2)) : 'All selected files were already uploaded.');
            }
            $scan = stage_scan($config, false, $entries[0]);
            $duplicate = row($db, 'SELECT id FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $scan['hash']]);
            if ($duplicate) {
                delete_scan($config, $scan);
                flash('This file is already attached to a report. Open that report for its current status.');
                redirect('report', ['id' => $duplicate['id']]);
            }
            $extraction = read_scan($config, $scan, $type);
            $det = (string)($extraction['fields']['detected_type'] ?? '');
            if ($type === 'laboratory' && in_array($det, ['xray', 'ecg'], true)) {
                $hasLabRows = (bool)array_filter($extraction['results'], static fn(array $r): bool => ($r['panel'] ?? '') !== 'ECG');
                if (!$hasLabRows) {
                    $type = $det;
                }
            }
            if ($type !== 'laboratory') {
                if ($type !== 'ecg') {
                    $extraction['results'] = [];
                }
                $extraction['warnings'] = [];
                $extraction['document_check'] = 'attachment_review';
            }
            $newId = create_report($db, $targetEmployee, $cycle, $actor, $scan, $extraction, $type, !$clinic);
            flash($clinic ? 'Draft saved. Check the source and the extracted fields.'
                : ($type === 'laboratory' ? 'Check your draft before sending it to the clinic.' : 'Upload received for clinic review.'));
            redirect($clinic ? 'review' : 'report', ['id' => $newId]);
        }

        $extraction = ['fields' => [], 'results' => [], 'warnings' => [], 'engine' => 'manual', 'document_check' => 'manual_review'];
        if ($action !== 'new_manual') {
            $sample = $action === 'sample';
            if ($sample && !$config['demo_mode']) {
                problem(403, 'Sample reports are available in practice mode.');
            }
            if ($sample && $targetEmployee !== 1) {
                throw new DomainException('The sample belongs to Mara Santos (DEMO-0147).');
            }
            $scan = stage_scan($config, $sample);
            $duplicate = row($db, 'SELECT id FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $scan['hash']]);
            if ($duplicate) {
                delete_scan($config, $scan);
                flash('This file is already attached to a report. Open that report for its current status.');
                redirect('report', ['id' => $duplicate['id']]);
            }
            $extraction = read_scan($config, $scan, $type);
            if ($sample && $extraction['engine'] === 'manual') {
                $extraction = sample_draft();
            }
        }
        $newId = create_report($db, $targetEmployee, $cycle, $actor, $scan, $extraction, $type, !$clinic);
        flash($clinic ? 'Draft saved. Check the source and the extracted fields.'
            : 'Check your draft before sending it to the clinic.');
        redirect($clinic ? 'review' : 'report', ['id' => $newId]);
    } catch (PDOException $error) {
        if ($scan) {
            delete_scan($config, $scan);
            $duplicate = row($db, 'SELECT id FROM reports WHERE employee_id = ? AND source_hash = ?', [$targetEmployee, $scan['hash']]);
            if ($duplicate) {
                flash('This file is already attached to a report.');
                redirect('report', ['id' => $duplicate['id']]);
            }
        }
        flash('The report could not be saved. Try again.', 'error');
    } catch (DomainException|RuntimeException $error) {
        if ($scan) {
            delete_scan($config, $scan);
        }
        flash($error->getMessage(), 'error');
    }
    $submittedYear = post('ape_year');
    $_SESSION['form_input'] = [
        'form' => 'intake',
        'data' => ['employee_id' => $targetEmployee, 'ape_year' => $submittedYear, 'document_type' => post('document_type')],
    ];
    $retryParams = ['employee' => $targetEmployee, 'type' => post('document_type') ?: 'laboratory'];
    if ($submittedYear !== '') {
        $retryParams['year'] = $submittedYear;
    }
    redirect('intake', $retryParams);
}

if ($action === 'employee_lab') {
    $id = (int)post('report_id');
    $revision = filter_var(post('edit_version'), FILTER_VALIDATE_INT);
    $intent = post('intent');
    $existing = report_by_id($db, $id, $actor);
    if (!$existing || !$ownId || (int)$existing['employee_id'] !== $ownId || (int)$existing['submitted_by'] !== $actor) {
        problem(404, 'That laboratory report could not be found.');
    }
    if ($revision === false || $revision !== (int)$existing['edit_version'] || !can_edit_employee_lab($existing, $ownId, $actor)) {
        flash('This report has changed or is no longer editable. Check the latest version.', 'error');
        redirect('report', ['id' => $id]);
    }
    $details = [
        'ape_year' => post('ape_year'), 'report_no' => post('report_no'),
        'report_date' => post('report_date'), 'laboratory' => post('laboratory'),
    ];
    $tests = submitted_tests($existing['results']);
    try {
        $details['ape_year'] = ape_year($details['ape_year']);
        $details['report_no'] = field('report_no', 60);
        $details['laboratory'] = field('laboratory', 120);
        $details['report_date'] = date_field('report_date');
        if (!is_array($_POST['test_name'] ?? null) || count($_POST['test_name']) > 40 || post('rows_complete') !== '1') {
            throw new DomainException('Check your report and include up to 40 tests.');
        }
        validate_report_tests($tests, false);
        save_employee_lab($db, $existing, $ownId, $actor, $revision, $intent, $details, $tests);
        flash(match ($intent) {
            'save' => 'Draft saved. You can return to it in Records.',
            'correct' => 'Corrections sent to the clinic with your original scan.',
            'resubmit' => 'Report resubmitted. The clinic can review your corrections now.',
            'submit' => 'Your report is now in the clinic review queue.',
        });
    } catch (DomainException|PDOException $error) {
        $_SESSION['form_input'] = ['form' => 'employee_lab', 'id' => $id, 'revision' => $revision,
            'data' => $details + ['results' => $tests]];
        flash($error instanceof DomainException ? $error->getMessage() : 'Could not save this report. Please try again.', 'error');
        redirect('report', ['id' => $id, 'edit' => 1]);
    } catch (LogicException $error) {
        flash($error->getMessage(), 'error');
    }
    redirect('report', ['id' => $id]);
}

// --- 3. Clinic OCR Retry, Draft Save, Approval & Paper Receipt ---
if ($action === 'start_review' || $action === 'return_lab') {
    $id = (int)post('report_id');
    $revision = filter_var(post('edit_version'), FILTER_VALIDATE_INT);
    try {
        change_lab_review($db, $id, $revision === false ? -1 : $revision, $user, $action, post('instructions'));
        flash($action === 'return_lab' ? 'Returned to the employee for correction.' : 'Review started. The employee can track your progress.');
        redirect($action === 'return_lab' ? 'report' : 'review', ['id' => $id]);
    } catch (LogicException $error) {
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        flash('The report could not be updated. Please try again.', 'error');
    }
    redirect('review', ['id' => $id]);
}

// Re-run OCR on an existing Pending draft when extraction previously fell back to manual review.
if ($action === 'retry_ocr') {
    $id = (int)post('report_id');
    $revision = (int)post('edit_version');
    $report = report_by_id($db, $id);
    if (!$report) {
        problem(404, 'That report could not be found.');
    }
    try {
        if ($revision !== (int)$report['edit_version']) {
            throw new LogicException('Another reviewer changed this report. Open the latest draft before retrying.');
        }
        if (!can_retry_ocr($report)) {
            throw new LogicException('Retry OCR is available for Pending drafts with an attached original scan.');
        }
        $retryDocType = (string)($report['document_type'] ?: 'laboratory');
        $extraction = read_scan($config, ['key' => $report['storage_key'], 'mime' => $report['source_mime']], $retryDocType);
        if ($extraction['engine'] === 'manual') {
            throw new RuntimeException($extraction['warnings'][0] ?? 'OCR could not read the original. Try again or enter the results manually.');
        }
        $detectedType = (string)($extraction['fields']['detected_type'] ?? '');
        $overrideType = null;
        if ($retryDocType === 'laboratory' && in_array($detectedType, ['xray', 'ecg'], true)) {
            $hasLabRows = (bool)array_filter($extraction['results'], static fn(array $r): bool => ($r['panel'] ?? '') !== 'ECG');
            if (!$hasLabRows) {
                $overrideType = $detectedType;
                $retryDocType = $detectedType;
            }
        }
        if ($retryDocType !== 'laboratory') {
            if ($retryDocType !== 'ecg') {
                $extraction['results'] = [];
            }
            $extraction['warnings'] = [];
            $extraction['document_check'] = 'attachment_review';
        }
        $readingCount = count(array_filter($extraction['results'], static fn(array $row): bool => trim((string)($row['result_value'] ?? '')) !== ''));
        $hasInterp = trim((string)($extraction['fields']['interpretation'] ?? '')) !== '';
        $hasFacilityOrDate = trim((string)($extraction['fields']['laboratory'] ?? '')) !== '' || trim((string)($extraction['fields']['report_date'] ?? '')) !== '';
        if (!$readingCount && $retryDocType === 'laboratory') {
            $extraction['results'] = [];
        }
        save_retried_extraction($db, $id, $revision, $extraction, $actor, $overrideType);
        flash($readingCount
            ? ($retryDocType === 'ecg'
                ? "OCR extracted $readingCount ECG " . ($readingCount === 1 ? 'measurement' : 'measurements') . ' into the editable fields below. Compare with the original tracing before approving.'
                : "OCR extracted $readingCount readings into the editable fields. Compare with the original before approving.")
            : ($hasInterp
                ? 'OCR extracted the report findings and impression into the editable fields below.'
                : ($retryDocType === 'ecg' && $hasFacilityOrDate
                    ? 'OCR extracted ECG header details. Enter any remaining printed ECG parameters and cardiologist impression below.'
                    : 'OCR finished without finding supported result rows. Check the original and enter the results manually.')));
    } catch (PDOException) {
        flash('The OCR results could not be saved. Try again.', 'error');
    } catch (LogicException|RuntimeException $error) {
        flash($error->getMessage(), 'error');
    }
    redirect('review', ['id' => $id]);
}

// --- Clinic review: save draft edits or approve a pending submission ---
if ($action === 'save_report') {
    $id = (int)post('report_id');
    $revision = (int)post('edit_version');
    $approve = post('approve') === '1';
    $details = [
        'ape_year' => post('ape_year'), 'report_no' => post('report_no'),
        'report_date' => post('report_date'), 'laboratory' => post('laboratory'), 'review_message' => post('review_message'),
    ];
    if (array_key_exists('interpretation', $_POST)) {
        $details['interpretation'] = field('interpretation', 3000);
    }
    $existing = report_by_id($db, $id);
    if (!$existing || $existing['review_status'] !== 'needs_review') {
        problem(404, 'That pending report could not be found.');
    }
    $tests = submitted_tests();
    try {
        // Prevent clinic staff from approving their own personal laboratory report.
        if ($approve && !empty($user['employee_id']) && (int)$existing['employee_id'] === (int)$user['employee_id']) {
            throw new DomainException('Another clinic staff member must approve your own laboratory report.');
        }
        $details['document_type'] = document_type(post('document_type') ?: $existing['document_type']);
        $lab = $details['document_type'] === 'laboratory';
        $isEcg = $details['document_type'] === 'ecg';
        if ($isEcg) {
            // Keep only populated ECG parameter rows and auto-derive R-R Interval from Heart Rate if omitted.
            $tests = array_values(array_filter($tests, static fn(array $t): bool => $t['test_name'] !== '' && $t['result_value'] !== ''));
            $hasHr = null;
            $hasRr = false;
            foreach ($tests as &$ecgRow) {
                if ($ecgRow['panel'] === '') {
                    $ecgRow['panel'] = 'ECG';
                }
                $lowName = strtolower($ecgRow['test_name']);
                if ($lowName === 'heart rate' && preg_match('/\A\d+(?:\.\d+)?\z/', $ecgRow['result_value'])) {
                    $hrNum = (float)$ecgRow['result_value'];
                    if ($hrNum >= 30 && $hrNum <= 240) {
                        $hasHr = $hrNum;
                    }
                } elseif ($lowName === 'r-r interval' || $lowName === 'rr interval') {
                    $hasRr = true;
                }
            }
            unset($ecgRow);
            if ($hasHr !== null && !$hasRr) {
                $tests[] = [
                    'test_name' => 'R-R Interval',
                    'result_value' => (string)round(60000 / $hasHr),
                    'unit' => 'ms',
                    'panel' => 'ECG',
                    'reference_range' => '600 - 1000 ms',
                    'remark' => '',
                    'review_reasons' => [],
                ];
            }
        }
        if (!$lab && !$existing['storage_key']) {
            throw new DomainException('Attachment review requires an original file.');
        }
        if (!$lab && !$isEcg && $tests) {
            throw new DomainException('Remove the laboratory result rows before changing this report to an attachment.');
        }
        $details['ape_year'] = ape_year($details['ape_year'], true);
        $details['report_date'] = date_field('report_date', $approve);
        $details['report_no'] = field('report_no', 60);
        $details['laboratory'] = field('laboratory', 120);
        $details['review_message'] = field('review_message', 600);
        $count = is_array($_POST['test_name'] ?? null) ? count($_POST['test_name']) : 0;
        if ($count > 40 || ($approve && (post('confirmed') !== 'yes' || ($lab && !$tests)))) {
            throw new DomainException('Confirm the source, employee, document type, and date. Laboratory reports also need at least one named test.');
        }
        validate_report_tests($tests, $isEcg);
        save_report($db, $id, $revision, $details, $tests, $actor, $approve);
        if ($approve && function_exists('notify_employee_report_approved')) {
            try {
                notify_employee_report_approved($db, $config, (int)$existing['employee_id'], (string)$details['document_type']);
            } catch (Throwable) {
            }
        }
        flash($approve ? 'Report approved. The employee can now view the approved results.' : 'Draft saved.');
        redirect($approve ? 'report' : 'review', ['id' => $id]);
    } catch (DomainException $error) {
        $_SESSION['form_input'] = ['form' => 'report', 'id' => $id, 'revision' => $revision,
            'data' => $details + ['results' => $tests]];
        flash($error->getMessage(), 'error');
    } catch (LogicException $error) {
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        flash('The changes could not be saved. Check the report and try again.', 'error');
    }
    redirect('review', ['id' => $id]);
}

if ($action === 'receive_paper') {
    $id = (int)post('report_id');
    $report = report_by_id($db, $id);
    if (!$report || !$report['storage_key']) {
        problem(404, 'An uploaded report is required to record paper receipt.');
    }
    receive_original($db, $id, $actor);
    flash('Original received. The digital review status is unchanged.');
    redirect('report', ['id' => $id]);
}

// --- Clinic formal clinical interpretation for Laboratory, ECG, or X-Ray reports ---
if ($action === 'save_interpretation') {
    $id = (int)post('report_id');
    $report = report_by_id($db, $id);
    if (!$report || $report['review_status'] === 'returned') {
        problem(404, 'That clinical report could not be found.');
    }
    $returnPage = post('return_page') === 'diagnostics' ? 'diagnostics' : 'report';
    $returnCat = in_array(post('return_cat'), ['laboratory', 'ecg', 'xray'], true) ? post('return_cat') : ($report['document_type'] ?: 'laboratory');
    $returnEmp = max(0, (int)post('return_employee'));
    try {
        $text = field('interpretation', 3000);
        save_report_interpretation($db, $id, $text, $actor);
        flash($text !== '' ? 'Clinical interpretation saved.' : 'Clinical interpretation cleared.');
    } catch (DomainException|PDOException $error) {
        flash($error instanceof DomainException ? $error->getMessage() : 'The clinical interpretation could not be saved. Try again.', 'error');
    }
    if ($returnPage === 'diagnostics') {
        $params = ['cat' => $returnCat, 'view' => 'interpretation'];
        if ($returnEmp > 0) {
            $params['employee'] = $returnEmp;
        }
        redirect('diagnostics', $params);
    }
    redirect('report', ['id' => $id]);
}

// --- 4. Annual Physical Exam (APE) & Official Clinic Visits ---

if (in_array($action, ['save_profile', 'assess_ape'], true)) {
    $cycle = (int)post('ape_year') ?: (int)date('Y');
    try {
        store_ape($db, $targetEmployee, ape_year(post('ape_year')), $actor, $action === 'assess_ape');
        flash($action === 'assess_ape' ? 'Clinician assessment saved.' : 'APE health profile saved.');
    } catch (DomainException $error) {
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        flash('The profile could not be saved. Try again.', 'error');
    }
    redirect('profile', ['id' => $targetEmployee, 'year' => $cycle]);
}

if ($action === 'save_visit') {
    $linkedConsultId = max(0, (int)post('consultation_id'));
    try {
        $employee = clinical_employee($db, $targetEmployee);
        $visitId = save_visit($db, $employee, $user, $linkedConsultId ?: null);
        flash($linkedConsultId ? 'Official clinic visit recorded and linked to consultation #' . $linkedConsultId . '.' : 'Clinic visit recorded.');
        redirect('visit', ['id' => $visitId]);
    } catch (DomainException|PDOException $error) {
        $_SESSION['form_input'] = ['form' => 'visit', 'data' => array_map(
            static fn($input) => is_string($input) ? substr($input, 0, 3000) : '', $_POST
        )];
        flash($error instanceof DomainException ? $error->getMessage() : 'The visit could not be saved. Try again.', 'error');
        $retryParams = ['employee' => $targetEmployee];
        if ($linkedConsultId) {
            $retryParams['consultation'] = $linkedConsultId;
        }
        redirect('visit_new', $retryParams);
    }
}

// --- 5. Employee Pre-Consultation Check-Ins & Clinic Consultation Triage ---

// Employee Pre-Consultation Check-In (atomic + idempotent + server-side red-flag verification)
if ($action === 'submit_checkin') {
    $sourceKind = post('source_kind');
    $sourceRecordId = max(0, (int)post('source_record_id'));
    $sourceItemKey = post('source_item_key');
    $idemKey = post('idempotency_key');
    try {
        $emp = employee_by_id($db, (int)$ownId);
        if (!$emp) {
            problem(404, 'Your account must be linked to an employee record.');
        }
        $finding = find_traceable_finding($db, $emp, $sourceKind, $sourceRecordId, $sourceItemKey);
        if (!$finding || !$finding['check_in_eligible']) {
            problem(404, 'That clinical finding could not be verified for your record.');
        }
        $result = create_consultation_checkin($db, $emp, $user, $finding, $_POST);
        if ($result['red_flag']) {
            flash('Your check-in was received and marked Urgent for the clinic. Because you reported a red-flag symptom, do NOT wait for an online reply — seek immediate in-person clinic or emergency care.', 'warn');
        } elseif ($result['created']) {
            flash('Check-in submitted to the DepEd RO I Clinic. The clinic reviews online messages asynchronously and will reply here.');
        } else {
            flash('Opened your existing active consultation for this finding.');
        }
        redirect('consult', ['id' => $result['id']]);
    } catch (DomainException|PDOException|Throwable $error) {
        // Preserve check-in answers and flag whether any red-flag was selected so urgent instructions stay visible on failure!
        $rawSyms = is_array($_POST['symptoms'] ?? null) ? $_POST['symptoms'] : [];
        $urgentPol = checkin_urgent_policy();
        $hadRedFlag = (bool)array_intersect($rawSyms, $urgentPol['red_flag_codes']);
        $_SESSION['form_input'] = [
            'form' => 'checkin',
            'had_red_flag' => $hadRedFlag,
            'save_failed' => true,
            'data' => [
                'idempotency_key' => $idemKey,
                'symptoms' => $rawSyms,
                'symptoms_none' => !empty($_POST['symptoms_none']),
                'moods' => is_array($_POST['moods'] ?? null) ? $_POST['moods'] : [],
                'mood_none' => !empty($_POST['mood_none']),
                'sleep_hours' => post('sleep_hours'),
                'med_adherence' => post('med_adherence'),
                'employee_note' => substr(post('employee_note'), 0, 1500),
            ],
        ];
        $msg = $error instanceof DomainException
            ? $error->getMessage() . ' The clinic has NOT received this check-in yet.'
            : 'Your check-in could not be saved right now. The clinic has NOT received your message — try submitting again or visit the clinic directly.';
        flash($msg, 'error');
        redirect('checkin', ['kind' => $sourceKind, 'source_id' => $sourceRecordId, 'item' => $sourceItemKey]);
    }
}

// --- Upgraded Employee Consultation Request (general or result-linked + structured health history) ---
if ($action === 'create_consultation') {
    $returnPage = post('return_page') === 'checkin' ? 'checkin' : 'consult_new';
    $sourceKind = post('source_kind');
    $sourceRecordId = max(0, (int)post('source_record_id'));
    $sourceItemKey = post('source_item_key');
    try {
        $emp = employee_by_id($db, (int)$ownId);
        if (!$emp) {
            problem(404, 'Your account must be linked to an employee record.');
        }
        $result = create_consultation_request($db, $emp, $user, $_POST);
        if (!$result['created']) {
            flash('Opened your existing active consultation for this finding.');
            redirect('consult', ['id' => $result['id']]);
        }
        if ($result['red_flag']) {
            flash('Your consultation request was received and marked Urgent. Because you reported an urgent warning sign, do NOT wait for an online reply — seek immediate in-person clinic or emergency care.', 'warn');
        }
        redirect('consults', ['sent' => $result['id']]);
    } catch (ConsultationValidationException $error) {
        $_SESSION['form_input'] = [
            'form' => 'consult_new',
            'errors' => $error->fieldErrors,
            'had_red_flag' => $error->hadRedFlag,
            'data' => $_POST,
        ];
        flash($error->getMessage(), 'error');
        $retryParams = ($sourceKind !== '' && $sourceRecordId > 0)
            ? ['kind' => $sourceKind, 'source_id' => $sourceRecordId, 'item' => $sourceItemKey]
            : [];
        redirect($returnPage, $retryParams);
    } catch (DomainException|PDOException|Throwable $error) {
        $_SESSION['form_input'] = [
            'form' => 'consult_new',
            'errors' => [],
            'had_red_flag' => false,
            'data' => $_POST,
        ];
        $msg = $error instanceof DomainException
            ? $error->getMessage()
            : 'Your consultation request could not be saved right now. Please try submitting again or visit the clinic directly.';
        flash($msg, 'error');
        $retryParams = ($sourceKind !== '' && $sourceRecordId > 0)
            ? ['kind' => $sourceKind, 'source_id' => $sourceRecordId, 'item' => $sourceItemKey]
            : [];
        redirect($returnPage, $retryParams);
    }
}

// --- Online Consultation Workflow Actions (employee reply, clinic reply, assessment, internal note, escalate, resolve) ---
if ($action === 'consult_action') {
    $consultId = max(0, (int)post('consultation_id'));
    $op = post('consult_op');
    try {
        perform_consultation_action($db, $consultId, $user, $op, $_POST, $clinic);
        if ($clinic && $op === 'clinic_reply' && function_exists('notify_employee_clinic_reply')) {
            try {
                notify_employee_clinic_reply($db, $config, $consultId);
            } catch (Throwable) {
            }
        }
        $flashMsg = match ($op) {
            'employee_reply' => 'Reply sent to the clinic.',
            'clinic_reply' => post('next_status') === 'waiting_employee' ? 'Guidance sent to the employee. Status set to Clinic replied.' : 'Guidance sent to the employee.',
            'save_assessment' => 'Clinical assessment saved privately for authorized clinic staff.',
            'internal_note' => 'Private internal note saved (visible to clinic staff only).',
            'escalate_doctor' => 'Consultation escalated to the clinic doctor with your private triage note.',
            'resolve' => 'Consultation closed and marked resolved.',
            default => 'Consultation updated.',
        };
        flash($flashMsg);
    } catch (RuntimeException $error) {
        if (str_starts_with($error->getMessage(), '403:')) {
            problem(403, substr($error->getMessage(), 4));
        }
        flash($error->getMessage(), 'error');
    } catch (DomainException $error) {
        if ($op === 'save_assessment') {
            $_SESSION['form_input'] = ['form' => 'consult_assessment', 'id' => $consultId, 'data' => $_POST];
        }
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        if ($op === 'save_assessment') {
            $_SESSION['form_input'] = ['form' => 'consult_assessment', 'id' => $consultId, 'data' => $_POST];
        }
        flash('That consultation update could not be saved. Try again.', 'error');
    }
    redirect('consult', ['id' => $consultId]);
}

// --- 6. Account Security (Password & Profile Photo) ---

// Self-Service Set / Change Password (all authenticated workspaces)
if ($action === 'change_password') {
    $currentPw = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $newPw = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirmPw = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    $freshAcc = row($db, 'SELECT id, password_hash FROM accounts WHERE id = ? AND enabled = 1', [$actor]);
    if (!$freshAcc) {
        problem(403, 'Account is unavailable.');
    }
    $existingHash = (string)($freshAcc['password_hash'] ?? '');
    if ($existingHash !== '' && ($currentPw === '' || !password_verify($currentPw, $existingHash))) {
        flash('Current password is incorrect. Try again.', 'error');
        redirect('security');
    }
    $pwError = validate_new_password($newPw, $confirmPw);
    if ($pwError !== null) {
        flash($pwError, 'error');
        redirect('security');
    }
    try {
        $newSessVer = save_account_password($db, $actor, $newPw, false);
        $_SESSION['session_version'] = $newSessVer;
        record_event($db, $actor, 'account', $actor, 'password_updated');
        session_regenerate_id(true);
        flash($existingHash !== '' ? 'Your personal password has been updated and all other active sessions were signed out.' : 'Your sign-in password has been saved.');
    } catch (Throwable) {
        flash('Could not save your password right now. Please try again.', 'error');
    }
    redirect('security');
}

// Self-Service Sign Out All Other Browsers/Devices (increments accounts.session_version)
if ($action === 'revoke_other_sessions') {
    try {
        $newSessVer = bump_account_session_version($db, $actor);
        $_SESSION['session_version'] = $newSessVer;
        session_regenerate_id(true);
        record_event($db, $actor, 'account', $actor, 'sessions_revoked');
        flash('All other browsers and devices signed into your account have been signed out.');
    } catch (Throwable) {
        flash('Could not sign out other sessions right now. Please try again.', 'error');
    }
    redirect('security');
}

// --- Self-Service Profile Picture Upload & Removal (all authenticated workspaces) ---
if ($action === 'upload_avatar') {
    $wantsJson = post('response_mode') === 'json';
    $freshAcc = row($db, 'SELECT id, avatar_key FROM accounts WHERE id = ? AND enabled = 1', [$actor]);
    if (!$freshAcc) {
        if ($wantsJson) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Account is unavailable.']);
            exit;
        }
        problem(403, 'Account is unavailable.');
    }
    $newKey = null;
    try {
        $newKey = save_avatar_upload($config, $_FILES['avatar_file'] ?? null);
        $oldKey = (string)($freshAcc['avatar_key'] ?? '');
        execute($db, 'UPDATE accounts SET avatar_key = ? WHERE id = ? AND enabled = 1', [$newKey, $actor]);
        record_event($db, $actor, 'account', $actor, 'avatar_updated');
        if ($oldKey !== '' && $oldKey !== $newKey) {
            delete_avatar_file($config, $oldKey);
        }
        flash('Your profile picture has been updated.');
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => true,
                'message' => 'Your profile picture has been updated.',
                'avatar_url' => url('avatar', ['v' => substr($newKey, 0, 12)]),
            ]);
            exit;
        }
    } catch (DomainException $error) {
        if ($newKey !== null) {
            delete_avatar_file($config, $newKey);
        }
        if ($wantsJson) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
            exit;
        }
        flash($error->getMessage(), 'error');
    } catch (Throwable) {
        if ($newKey !== null) {
            delete_avatar_file($config, $newKey);
        }
        if ($wantsJson) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Could not save your profile picture right now. Try again.']);
            exit;
        }
        flash('Could not save your profile picture right now. Try again.', 'error');
    }
    redirect('security');
}

if ($action === 'remove_avatar') {
    $freshAcc = row($db, 'SELECT id, avatar_key FROM accounts WHERE id = ? AND enabled = 1', [$actor]);
    if (!$freshAcc) {
        problem(403, 'Account is unavailable.');
    }
    $oldKey = (string)($freshAcc['avatar_key'] ?? '');
    if ($oldKey !== '') {
        execute($db, 'UPDATE accounts SET avatar_key = NULL WHERE id = ? AND enabled = 1', [$actor]);
        delete_avatar_file($config, $oldKey);
        record_event($db, $actor, 'account', $actor, 'avatar_removed');
        flash('Your profile picture has been removed.');
    }
    redirect('security');
}

// --- 7. ICT Account Provisioning, Role Assignment & Clinic Employee Directory ---

// ICT Provision New DepEd Employee Account (email + Permanent / Non-Plantilla COS/JO + initial password)
if ($action === 'ict_provision_account') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can provision DepEd employee accounts.');
    }
    $firstName = mb_strtoupper(mb_substr(post('first_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $middleName = mb_strtoupper(mb_substr(post('middle_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $lastName = mb_strtoupper(mb_substr(post('last_name'), 0, 60, 'UTF-8'), 'UTF-8');
    $sex = post('sex');
    $rawEmail = post('email_local');
    $office = post('office');
    $empCat = post('employment_category');
    $nonPlantillaType = post('non_plantilla_type');
    $assignedRole = post('assigned_role', 'personnel');
    $employeeNoInput = strtoupper(trim(post('employee_no')));
    $initialPw = is_string($_POST['initial_password'] ?? null) ? $_POST['initial_password'] : '';

    $_SESSION['ict_provision_draft'] = [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'sex' => $sex,
        'email_local' => $rawEmail,
        'office' => $office,
        'employment_category' => $empCat,
        'non_plantilla_type' => $nonPlantillaType,
        'assigned_role' => $assignedRole,
        'employee_no' => $employeeNoInput,
    ];

    try {
        if ($firstName === '' || $lastName === '') {
            throw new DomainException('Enter both the employee\'s first name and last name.');
        }
        if (!isset(REGISTRATION_SEX_OPTIONS[$sex])) {
            throw new DomainException('Select the employee\'s sex (Male or Female).');
        }
        $email = compose_registration_email($config, $rawEmail);
        if ($email === '' || !allowed_email($config, $email)) {
            $hint = '@' . registration_email_domain($config);
            throw new DomainException("Enter a valid DepEd email ending in {$hint}.");
        }
        if (!in_array($office, DEPED_OFFICES, true)) {
            throw new DomainException('Choose a valid DepEd Regional Office I designated office.');
        }
        $employmentStatus = resolve_employment_status($empCat, $nonPlantillaType);
        if ($employmentStatus === null) {
            throw new DomainException('Choose Permanent or Non-Plantilla (Contract of Service / Job Order).');
        }
        if (!isset(ASSIGNABLE_ROLES[$assignedRole])) {
            throw new DomainException('Choose a valid workspace role.');
        }
        if ($employeeNoInput !== '' && !preg_match('/\A[A-Z0-9-]{2,24}\z/', $employeeNoInput)) {
            throw new DomainException('Employee ID must use 2 to 24 letters, numbers, or hyphens (or leave blank to auto-generate).');
        }
        $pwErr = validate_new_password($initialPw, $initialPw);
        if ($pwErr !== null) {
            throw new DomainException('Initial general password must be at least 8 characters and include 1 uppercase letter and 1 number.');
        }
        if (row($db, 'SELECT id FROM accounts WHERE email = ? LIMIT 1', [$email])) {
            throw new DomainException("An account for {$email} already exists in the directory.");
        }
        if ($employeeNoInput !== '' && row($db, 'SELECT id FROM employees WHERE employee_no = ? LIMIT 1', [$employeeNoInput])) {
            throw new DomainException("Employee ID {$employeeNoInput} is already assigned.");
        }

        $fullName = registration_full_name($firstName, $middleName, $lastName);
        $db->beginTransaction();
        try {
            $employeeNo = $employeeNoInput;
            if ($employeeNo === '') {
                $prefix = 'RO1-' . date('Y') . '-';
                for ($attempt = 0; $attempt < 12; $attempt++) {
                    $cand = $prefix . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
                    if (!row($db, 'SELECT id FROM employees WHERE employee_no = ?', [$cand])) {
                        $employeeNo = $cand;
                        break;
                    }
                }
                if ($employeeNo === '') {
                    $employeeNo = 'RO1-' . strtoupper(bin2hex(random_bytes(4)));
                }
            }
            execute(
                $db,
                'INSERT INTO employees (employee_no, full_name, office, sex, employment_status) VALUES (?, ?, ?, ?, ?)',
                [$employeeNo, $fullName, $office, $sex, $employmentStatus]
            );
            $newEmpId = (int)$db->lastInsertId();
            $pwHash = password_hash($initialPw, PASSWORD_DEFAULT);
            execute(
                $db,
                'INSERT INTO accounts (email, display_name, role, employee_id, password_hash, must_change_password, enabled)
                 VALUES (?, ?, ?, ?, ?, 1, 1)',
                [$email, $fullName, $assignedRole, $newEmpId, $pwHash]
            );
            $newAccId = (int)$db->lastInsertId();
            record_event($db, $actor, 'account', $newAccId, 'account_provisioned');
            $db->commit();
        } catch (Throwable $inner) {
            $db->rollBack();
            throw $inner;
        }
        unset($_SESSION['ict_provision_draft']);
        flash("Provisioned {$email} ({$employmentStatus} · " . ROLE_LABELS[$assignedRole] . "). Employee will be prompted to change their general password upon sign-in.");
    } catch (DomainException $error) {
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        flash('Could not create the DepEd account right now. Check for duplicate email or employee ID and try again.', 'error');
    }
    redirect('accounts');
}

// --- ICT Update Employment Classification (Permanent / Non-Plantilla COS or JO) ---
if ($action === 'ict_update_employment') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can update employment classifications.');
    }
    $targetEmpId = max(0, (int)post('employee_id'));
    $empChoice = post('employment_choice');
    $resolved = match ($empChoice) {
        'permanent' => 'Permanent',
        'cos' => 'Non-Plantilla – Contract of Service (COS)',
        'jo' => 'Non-Plantilla – Job Order (JO)',
        default => null,
    };
    if ($targetEmpId <= 0 || $resolved === null) {
        flash('Choose a valid employment classification (Permanent, COS, or JO).', 'error');
        redirect('accounts');
    }
    $emp = row($db, 'SELECT id, full_name FROM employees WHERE id = ?', [$targetEmpId]);
    if (!$emp) {
        flash('Linked employee record not found.', 'error');
        redirect('accounts');
    }
    execute($db, 'UPDATE employees SET employment_status = ? WHERE id = ?', [$resolved, $targetEmpId]);
    record_event($db, $actor, 'employee', $targetEmpId, 'employment_updated');
    flash("Updated employment classification for {$emp['full_name']} to {$resolved}.");
    redirect('accounts');
}

// --- ICT Reset / Issue General Password (flags must_change_password = 1) ---
if ($action === 'ict_reset_general_password') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can issue general passwords.');
    }
    $targetAccId = max(0, (int)post('account_id'));
    $target = row($db, 'SELECT id, display_name, email FROM accounts WHERE id = ? AND enabled = 1', [$targetAccId]);
    if (!$target) {
        flash('Active account not found.', 'error');
        redirect('accounts');
    }
    if ($targetAccId === $actor) {
        flash('Use Account & security to update your own password.', 'error');
        redirect('accounts');
    }
    $genPw = is_string($_POST['general_password'] ?? null) && $_POST['general_password'] !== ''
        ? $_POST['general_password']
        : generate_temp_password();
    $pwErr = validate_new_password($genPw, $genPw);
    if ($pwErr !== null) {
        flash('Temporary password must be at least 8 characters with 1 uppercase letter and 1 number.', 'error');
        redirect('accounts');
    }
    save_account_password($db, $targetAccId, $genPw, true);
    record_event($db, $actor, 'account', $targetAccId, 'temp_password_issued');
    flash("Issued one-time temporary password ({$genPw}) for {$target['display_name']} ({$target['email']}). Active sessions were signed out and they will be prompted to change it on next sign-in.");
    redirect('accounts');
}

// --- ICT Account Enable / Disable Toggle (guards self & last active ICT admin) ---
if ($action === 'toggle_account_status') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can change account status.');
    }
    $targetAccId = max(0, (int)post('account_id'));
    $wantEnabled = post('enabled') === '1' ? 1 : 0;
    $db->beginTransaction();
    try {
        $target = row($db, 'SELECT * FROM accounts WHERE id = ? FOR UPDATE', [$targetAccId]);
        if (!$target) {
            throw new DomainException('That account could not be found.');
        }
        if ($targetAccId === $actor && $wantEnabled === 0) {
            throw new DomainException('You cannot disable the ICT account you are currently signed in with.');
        }
        if ($target['role'] === 'ict' && $wantEnabled === 0 && (int)$target['enabled'] === 1) {
            $activeIct = (int)row($db, "SELECT COUNT(*) AS c FROM accounts WHERE role = 'ict' AND enabled = 1")['c'];
            if ($activeIct <= 1) {
                throw new DomainException('Cannot disable the last active ICT administrator.');
            }
        }
        execute($db, 'UPDATE accounts SET enabled = ? WHERE id = ?', [$wantEnabled, $targetAccId]);
        if ($wantEnabled === 0) {
            execute($db, 'DELETE FROM login_codes WHERE account_id = ?', [$targetAccId]);
            bump_account_session_version($db, $targetAccId);
        }
        record_event($db, $actor, 'account', $targetAccId, $wantEnabled ? 'account_enabled' : 'account_disabled');
        $db->commit();
        flash(($wantEnabled ? 'Enabled' : 'Disabled') . ' account for ' . $target['display_name'] . '.');
    } catch (DomainException $error) {
        $db->rollBack();
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        $db->rollBack();
        flash('Could not update account status right now.', 'error');
    }
    redirect('accounts');
}

// --- ICT Link / Unlink Account to Employee Record (enables Clinic/ICT <-> My Health workspace switcher) ---
if ($action === 'link_account_employee') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can link employee records to accounts.');
    }
    $targetAccId = max(0, (int)post('account_id'));
    $empIdInput = max(0, (int)post('employee_id'));
    $db->beginTransaction();
    try {
        $target = row($db, 'SELECT * FROM accounts WHERE id = ? FOR UPDATE', [$targetAccId]);
        if (!$target) {
            throw new DomainException('That account could not be found.');
        }
        if ($empIdInput === 0) {
            if ($target['role'] === 'personnel') {
                throw new DomainException('Standard DepEd Employee accounts must stay linked to an employee record.');
            }
            execute($db, 'UPDATE accounts SET employee_id = NULL WHERE id = ?', [$targetAccId]);
            record_event($db, $actor, 'account', $targetAccId, 'account_employee_unlinked');
            $db->commit();
            flash('Unlinked employee record from ' . $target['display_name'] . '.');
        } else {
            $emp = row($db, 'SELECT id, full_name, employee_no FROM employees WHERE id = ? FOR UPDATE', [$empIdInput]);
            if (!$emp) {
                throw new DomainException('That employee record does not exist.');
            }
            $conflict = row($db, 'SELECT id, display_name FROM accounts WHERE employee_id = ? AND id <> ? LIMIT 1', [$empIdInput, $targetAccId]);
            if ($conflict) {
                throw new DomainException($emp['full_name'] . ' (' . $emp['employee_no'] . ') is already linked to ' . $conflict['display_name'] . '.');
            }
            execute($db, 'UPDATE accounts SET employee_id = ? WHERE id = ?', [$empIdInput, $targetAccId]);
            record_event($db, $actor, 'account', $targetAccId, 'account_employee_linked');
            $db->commit();
            flash('Linked ' . $target['display_name'] . ' to ' . $emp['full_name'] . ' (' . $emp['employee_no'] . ').');
        }
    } catch (DomainException $error) {
        $db->rollBack();
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        $db->rollBack();
        flash('Could not update employee linkage right now.', 'error');
    }
    redirect('accounts');
}

// --- ICT Operational Access Assignment (all users are DepEd employees; ICT assigns Nurse/Doctor/ICT privileges later) ---
if ($action === 'assign_access') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can assign operational workspace access.');
    }
    $targetAccId = max(0, (int)post('account_id'));
    $newRole = post('assigned_role');
    if (!isset(ASSIGNABLE_ROLES[$newRole])) {
        flash('Choose a valid workspace access level.', 'error');
        redirect('accounts');
    }
    $db->beginTransaction();
    try {
        $target = row($db, 'SELECT * FROM accounts WHERE id = ? FOR UPDATE', [$targetAccId]);
        if (!$target) {
            throw new DomainException('That account could not be found.');
        }
        if ($target['role'] === 'ict' && $newRole !== 'ict') {
            $activeIct = (int)row($db, "SELECT COUNT(*) AS c FROM accounts WHERE role = 'ict' AND enabled = 1")['c'];
            if ($activeIct <= 1) {
                throw new DomainException('Cannot remove ICT access from the last active ICT administrator.');
            }
        }
        execute($db, 'UPDATE accounts SET role = ?, session_version = session_version + 1 WHERE id = ?', [$newRole, $targetAccId]);
        record_event($db, $actor, 'account', $targetAccId, 'access_updated');
        $db->commit();
        flash('Updated assigned workspace access for ' . $target['display_name'] . ' to ' . ROLE_LABELS[$newRole] . '.');
    } catch (DomainException $error) {
        $db->rollBack();
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        $db->rollBack();
        flash('Could not update workspace access right now.', 'error');
    }
    redirect('accounts');
}

if ($action === 'ict_unlock_login') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can clear password login lockouts.');
    }
    $unlockEmail = strtolower(trim(post('unlock_email')));
    if ($unlockEmail === '' || !filter_var($unlockEmail, FILTER_VALIDATE_EMAIL)) {
        flash('Provide a valid account email address to unlock.', 'error');
        redirect('audit');
    }
    try {
        $cleared = ict_unlock_login_attempts($db, $unlockEmail, $actor);
        flash($cleared > 0
            ? 'Cleared active login lockout for ' . $unlockEmail . '. The employee can sign in again immediately.'
            : 'No active login lockout was found for ' . $unlockEmail . '.');
    } catch (Throwable) {
        flash('Could not clear that login lockout right now.', 'error');
    }
    redirect('audit');
}

// --- ICT Personnel Archive & Restore (Retired, Resigned, Transferred, Separated, End of Contract) ---
if ($action === 'ict_archive_personnel') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can archive separated or retired personnel.');
    }
    $targetEmpId = max(0, (int)post('employee_id'));
    $reasonKey = strtolower(trim(post('archive_reason')));
    $sepDate = trim(post('separation_date'));
    $archNote = substr(trim(post('archive_note')), 0, 250);
    if (!isset(ARCHIVE_REASONS[$reasonKey])) {
        flash('Choose a valid archive / separation reason.', 'error');
        redirect('accounts');
    }
    if ($sepDate !== '' && (!valid_date($sepDate) || (int)substr($sepDate, 0, 4) < 1900 || (int)substr($sepDate, 0, 4) > 2099)) {
        flash('Enter a valid separation / effectivity date (YYYY-MM-DD).', 'error');
        redirect('accounts');
    }
    $db->beginTransaction();
    try {
        $emp = row($db, 'SELECT * FROM employees WHERE id = ? FOR UPDATE', [$targetEmpId]);
        if (!$emp) {
            throw new DomainException('That employee record could not be found.');
        }
        if ((int)$emp['active'] === 0) {
            throw new DomainException($emp['full_name'] . ' is already in the Personnel Archive.');
        }
        $linkedAccs = rows($db, 'SELECT * FROM accounts WHERE employee_id = ? FOR UPDATE', [$targetEmpId]);
        foreach ($linkedAccs as $lAcc) {
            if ((int)$lAcc['id'] === $actor) {
                throw new DomainException('You cannot archive your own currently signed-in ICT record.');
            }
            if ($lAcc['role'] === 'ict' && (int)$lAcc['enabled'] === 1) {
                $activeIct = (int)row($db, "SELECT COUNT(*) AS c FROM accounts WHERE role = 'ict' AND enabled = 1")['c'];
                if ($activeIct <= 1) {
                    throw new DomainException('Cannot archive the last active ICT administrator.');
                }
            }
        }
        $now = date('Y-m-d H:i:s');
        execute($db, 'UPDATE employees SET active = 0, archive_reason = ?, separation_date = ?, archived_at = ?, archived_by = ?, archive_note = ? WHERE id = ?', [
            $reasonKey,
            $sepDate !== '' ? $sepDate : date('Y-m-d'),
            $now,
            $actor,
            $archNote,
            $targetEmpId,
        ]);
        foreach ($linkedAccs as $lAcc) {
            $lId = (int)$lAcc['id'];
            execute($db, 'UPDATE accounts SET enabled = 0 WHERE id = ?', [$lId]);
            execute($db, 'DELETE FROM login_codes WHERE account_id = ?', [$lId]);
            bump_account_session_version($db, $lId);
            record_event($db, $actor, 'account', $lId, 'account_disabled_on_archive');
        }
        record_event($db, $actor, 'employee', $targetEmpId, 'archived:' . $reasonKey);
        record_access_audit($db, $user, $config, 'ict_archive_personnel', 'employee', $targetEmpId, $targetEmpId);
        $db->commit();
        flash('Archived ' . $emp['full_name'] . ' (' . $emp['employee_no'] . ') as ' . archive_reason_label($reasonKey) . '. Portal sign-in was disabled and historical medical/audit records remain preserved.');
    } catch (DomainException $error) {
        $db->rollBack();
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        $db->rollBack();
        flash('Could not archive that personnel record right now.', 'error');
    }
    redirect('accounts', ['scope' => 'archived']);
}

if ($action === 'ict_restore_personnel') {
    if ($user['role'] !== 'ict' || $workspaceMode !== 'staff') {
        problem(403, 'Only ICT staff can restore archived personnel.');
    }
    $targetEmpId = max(0, (int)post('employee_id'));
    $restoreLogin = post('restore_login') === '1';
    $db->beginTransaction();
    try {
        $emp = row($db, 'SELECT * FROM employees WHERE id = ? FOR UPDATE', [$targetEmpId]);
        if (!$emp) {
            throw new DomainException('That employee record could not be found.');
        }
        if ((int)$emp['active'] === 1) {
            throw new DomainException($emp['full_name'] . ' is already active.');
        }
        execute($db, "UPDATE employees SET active = 1, archive_reason = '', separation_date = NULL, archived_at = NULL, archived_by = NULL, archive_note = '' WHERE id = ?", [$targetEmpId]);
        if ($restoreLogin) {
            $linkedAccs = rows($db, 'SELECT id FROM accounts WHERE employee_id = ? FOR UPDATE', [$targetEmpId]);
            foreach ($linkedAccs as $lAcc) {
                execute($db, 'UPDATE accounts SET enabled = 1 WHERE id = ?', [(int)$lAcc['id']]);
                record_event($db, $actor, 'account', (int)$lAcc['id'], 'account_restored');
            }
        }
        record_event($db, $actor, 'employee', $targetEmpId, 'restored');
        record_access_audit($db, $user, $config, 'ict_restore_personnel', 'employee', $targetEmpId, $targetEmpId);
        $db->commit();
        flash('Restored ' . $emp['full_name'] . ' (' . $emp['employee_no'] . ') to Active Personnel.' . ($restoreLogin ? ' Linked portal sign-in was re-enabled.' : ''));
    } catch (DomainException $error) {
        $db->rollBack();
        flash($error->getMessage(), 'error');
    } catch (PDOException) {
        $db->rollBack();
        flash('Could not restore that personnel record right now.', 'error');
    }
    redirect('accounts', ['scope' => 'active']);
}

// --- 8. Clinic Daily BP Rounds ("Scan BP sheet") Actions (Strictly Clinic-Only) ---
if ($action === 'bp_scan_upload') {
    if (!$clinic) {
        problem(403, 'Daily BP Rounds are restricted to authorized clinic staff.');
    }
    $wantsJson = post('response_mode') === 'json';
    $sendBpJson = static function (int $status, array $payload): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    $scan = null;
    try {
        $idemKey = post('idempotency_key');
        $fallbackOffice = trim(post('default_office'));
        $fallbackDateRaw = trim(post('default_date'));
        $fallbackDate = valid_date($fallbackDateRaw) ? $fallbackDateRaw : null;

        $hasMultipart = isset($_FILES['bp_sheet_file']) && is_array($_FILES['bp_sheet_file'])
            && (int)($_FILES['bp_sheet_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $b64Payload = post('file_b64');
        $scan = (!$hasMultipart && $b64Payload !== '')
            ? stage_scan_from_base64($config, $b64Payload, post('file_name') ?: 'bp-sheet.jpg')
            : stage_scan($config, false, $_FILES['bp_sheet_file'] ?? null);

        $ocr = read_bp_sheet_scan($config, $scan);
        $roundId = bp_create_round_from_scan($db, $config, $scan, $ocr, $actor, $idemKey, $fallbackOffice, $fallbackDate);
        $reviewUrl = url('bp_round', ['id' => $roundId]);

        $bpPreview = [];
        $bpRowCount = 0;
        foreach (($ocr['divisions'] ?? []) as $bpDiv) {
            $divTitle = trim((string)($bpDiv['heading'] ?? $bpDiv['office'] ?? ''));
            if ($divTitle !== '' && count($bpPreview) < 3) {
                $bpPreview[] = mb_strimwidth($divTitle, 0, 28, '…');
            }
            $bpRowCount += count($bpDiv['rows'] ?? []);
        }
        if ($bpRowCount > 0) {
            $bpPreview[] = $bpRowCount . ($bpRowCount === 1 ? ' BP reading' : ' BP readings');
        }
        if (!empty($ocr['sheet_date'])) {
            $bpPreview[] = (string)$ocr['sheet_date'];
        }
        $msg = ($ocr['ocr_status'] ?? '') === 'manual_draft'
            ? 'Opened an editable BP round draft beside your scan.'
            : 'BP sheet extracted into division review cards.';
        if ($wantsJson) {
            $sendBpJson(200, [
                'ok' => true,
                'round_id' => $roundId,
                'redirect_url' => $reviewUrl,
                'row_count' => $bpRowCount,
                'extracted_preview' => array_slice($bpPreview, 0, 5),
                'message' => $msg,
            ]);
        }
        flash($msg);
        redirect('bp_round', ['id' => $roundId]);
    } catch (DomainException $error) {
        if ($scan) delete_scan($config, $scan);
        if ($wantsJson) {
            $sendBpJson(422, ['ok' => false, 'retry' => false, 'wrong_document' => true, 'message' => $error->getMessage()]);
        }
        flash($error->getMessage(), 'error');
        redirect('bp_rounds');
    } catch (RuntimeException $error) {
        if ($scan) delete_scan($config, $scan);
        if ($wantsJson) {
            $sendBpJson(422, ['ok' => false, 'retry' => true, 'message' => $error->getMessage()]);
        }
        flash($error->getMessage(), 'error');
        redirect('bp_rounds');
    } catch (Throwable $error) {
        if ($scan) delete_scan($config, $scan);
        error_log('bp_scan_upload error: ' . $error->getMessage());
        $fallbackMsg = 'Could not process the BP sheet right now. Try again or start a manual draft.';
        if ($wantsJson) {
            $sendBpJson(500, ['ok' => false, 'retry' => true, 'message' => $fallbackMsg]);
        }
        flash($fallbackMsg, 'error');
        redirect('bp_rounds');
    }
}

if ($action === 'bp_manual_create') {
    if (!$clinic) {
        problem(403, 'Daily BP Rounds are restricted to authorized clinic staff.');
    }
    try {
        $office = trim(post('default_office'));
        $dateRaw = trim(post('default_date'));
        $date = valid_date($dateRaw) ? $dateRaw : date('Y-m-d');
        $roundId = bp_create_manual_round($db, $actor, post('idempotency_key'), $office, $date);
        flash('Manual BP round draft created.');
        redirect('bp_round', ['id' => $roundId]);
    } catch (Throwable $error) {
        flash($error->getMessage(), 'error');
        redirect('bp_rounds');
    }
}

if (in_array($action, ['bp_save_draft', 'bp_toggle_review', 'bp_add_division', 'bp_save_reviewed'], true)) {
    if (!$clinic) {
        problem(403, 'Daily BP Rounds are restricted to authorized clinic staff.');
    }
    $roundId = max(0, (int)post('round_id'));
    try {
        // Always persist any pending form edits first so edits are never lost when clicking review/add/save!
        $editResult = bp_save_round_edits($db, $roundId, $_POST, $actor);

        if ($action === 'bp_save_draft') {
            $reopenNote = !empty($editResult['reopened'])
                ? ' Edited divisions were reopened to Draft for re-confirmation.'
                : '';
            flash('Draft changes saved.' . $reopenNote);
        } elseif ($action === 'bp_add_division') {
            bp_add_division($db, $roundId, trim(post('new_division_office')));
            flash('Added a new division card to this BP round.');
        } elseif ($action === 'bp_toggle_review') {
            $divId = max(0, (int)post('division_id'));
            $mark = post('mark_reviewed') === '1';
            bp_set_division_reviewed($db, $roundId, $divId, $mark, $actor);
            flash($mark ? 'Division marked reviewed and ready to save.' : 'Division reopened for editing.');
        } elseif ($action === 'bp_save_reviewed') {
            $res = bp_save_reviewed_readings($db, $roundId, $user);
            if (!empty($res['idempotent'])) {
                flash('Reviewed readings for this round were already saved.');
            } else {
                $rCnt = (int)$res['saved_readings'];
                $dCnt = (int)$res['saved_divisions'];
                flash("Saved {$rCnt} confirmed BP " . ($rCnt === 1 ? 'reading' : 'readings') . " across {$dCnt} " . ($dCnt === 1 ? 'division' : 'divisions') . ' to employee health histories.');
            }
        }
    } catch (DomainException $error) {
        flash($error->getMessage(), 'error');
    } catch (Throwable $error) {
        error_log($action . ' error: ' . $error->getMessage());
        flash('Could not complete that BP round action right now.', 'error');
    }
    redirect('bp_round', ['id' => $roundId]);
}
