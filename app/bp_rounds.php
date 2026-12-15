<?php
declare(strict_types=1);

/**
 * Clinic -> Daily BP Rounds ("Scan BP sheet") backend module.
 *
 * Security & clinical safety invariants:
 * - Strictly restricted to authorized clinic staff (nurse, doctor). Employees and ICT
 *   cannot view bp_rounds, drafts, or multi-employee scans.
 * - Employees read ONLY their own confirmed rows in vital_readings.
 * - Unclear digits remain NULL; ambiguous names, unfamiliar offices, and ID/name conflicts
 *   are flagged Needs review and blocked from confirmation until explicitly resolved.
 * - Save reviewed readings runs in a single atomic transaction with UNIQUE(source_row_id)
 *   idempotency so retries or double-clicks can never duplicate entries.
 */

// --- 1. Office Alias Normalization & Employee Matching ---

function bp_norm_text(string $s): string
{
    $s = str_replace(['–', '—', '−', "\u{00A0}"], ['-', '-', '-', ' '], $s);
    $s = strtolower(trim($s));
    return preg_replace('/\s+/u', ' ', $s) ?? '';
}

function bp_norm_office_key(string $s): string
{
    $n = bp_norm_text($s);
    $n = preg_replace('/[^a-z0-9]+/', ' ', $n) ?? '';
    return trim($n);
}

/** Collect all active roster office names merged with canonical DEPED_OFFICES. */
function bp_office_catalog(PDO $db): array
{
    $dbOffices = array_column(rows($db, "SELECT DISTINCT office FROM employees WHERE active = 1 AND office <> '' ORDER BY office"), 'office');
    $merged = [];
    foreach (array_merge($dbOffices, DEPED_OFFICES) as $off) {
        $clean = trim((string)$off);
        if ($clean !== '' && !in_array($clean, $merged, true)) {
            $merged[] = $clean;
        }
    }
    sort($merged, SORT_NATURAL | SORT_FLAG_CASE);
    return $merged;
}

/**
 * Map a printed/handwritten office heading (e.g. "ICT U", "Finance", "Admin - Cash") to a
 * roster office string. Returns ['matched_office' => '', 'confident' => false] when unfamiliar.
 */
function bp_match_office(string $rawHeading, array $rosterOffices): array
{
    $heading = trim($rawHeading);
    if ($heading === '') {
        return ['matched_office' => '', 'confident' => false];
    }
    $normH = bp_norm_office_key($heading);
    if ($normH === '') {
        return ['matched_office' => '', 'confident' => false];
    }

    // Index available roster offices by normalized key
    $byKey = [];
    foreach ($rosterOffices as $off) {
        $byKey[bp_norm_office_key($off)] = $off;
    }

    // 1. Direct normalized exact match against roster offices
    if (isset($byKey[$normH])) {
        return ['matched_office' => $byKey[$normH], 'confident' => true];
    }

    // 2. Canonical DepEd RO I shorthand alias map -> ordered preference list of roster targets
    $aliasGroups = [
        [
            'aliases' => ['ict u', 'ictu', 'ict unit', 'ord ict', 'ord ict unit', 'ict', 'ict section', 'ict division'],
            'targets' => ['ORD – ICT Unit', 'Information and Communications Technology'],
        ],
        [
            'aliases' => ['information and communications technology', 'info and comm tech'],
            'targets' => ['Information and Communications Technology', 'ORD – ICT Unit'],
        ],
        [
            'aliases' => ['clmd', 'curriculum', 'curriculum implementation', 'curriculum implementation division', 'curriculum learning management', 'curriculum learning management division', 'curriculum and learning management division'],
            'targets' => ['Curriculum Implementation Division', 'Curriculum & Learning Management Division (CLMD)'],
        ],
        [
            'aliases' => ['lrms', 'clmd lrms', 'learning resource management', 'learning resource management section'],
            'targets' => ['CLMD – Learning Resource Management Section (LRMS)'],
        ],
        [
            'aliases' => ['neap', 'neap r1', 'clmd neap'],
            'targets' => ['CLMD – National Educations Academy of the Philippines (NEAP-R1)'],
        ],
        [
            'aliases' => ['essd', 'education support', 'education support services', 'education support services division'],
            'targets' => ['Education Support Services', 'Education Support Services Division (ESSD)'],
        ],
        [
            'aliases' => ['qad', 'quality assurance', 'quality assurance division', 'quality assurance division qad'],
            'targets' => ['Quality Assurance Division (QAD)'],
        ],
        [
            'aliases' => ['fin', 'finance', 'finance div', 'finance division', 'fd'],
            'targets' => ['Finance Division'],
        ],
        [
            'aliases' => ['adm', 'admin', 'admin div', 'administrative', 'administrative division'],
            'targets' => ['Administrative Division'],
        ],
        [
            'aliases' => ['asset', 'asset management', 'admin asset', 'admin asset management', 'property', 'supply', 'supply unit'],
            'targets' => ['Admin – Asset Management'],
        ],
        [
            'aliases' => ['cash', 'cash section', 'cash unit', 'admin cash', 'admin cash section', 'cashier'],
            'targets' => ['Admin – Cash Section'],
        ],
        [
            'aliases' => ['gsu', 'general services', 'general services unit', 'admin gsu', 'admin general services', 'admin general services unit'],
            'targets' => ['Admin – General Services Unit'],
        ],
        [
            'aliases' => ['payroll', 'payroll unit', 'payroll services', 'payroll services unit', 'admin payroll', 'admin payroll services unit'],
            'targets' => ['Admin – Payroll Services Unit'],
        ],
        [
            'aliases' => ['procurement', 'procurement unit', 'admin procurement', 'admin procurement unit', 'bac'],
            'targets' => ['Admin – Procurement Unit'],
        ],
        [
            'aliases' => ['records', 'records section', 'admin records', 'admin records section'],
            'targets' => ['Admin – Records Section'],
        ],
        [
            'aliases' => ['hrdd', 'human resources', 'human resource development', 'human resources development division'],
            'targets' => ['Human Resources Development Division (HRDD)'],
        ],
        [
            'aliases' => ['ftad', 'field technical', 'field technical assistance', 'field technical assistance division'],
            'targets' => ['Field Technical Assistance Division (FTAD)'],
        ],
        [
            'aliases' => ['pprd', 'policy planning', 'policy planning and research', 'policy planning research division'],
            'targets' => ['Policy Planning and Research Division (PPRD)'],
        ],
        [
            'aliases' => ['ord', 'regional director', 'office of the regional director'],
            'targets' => ['Office of the Regional Director'],
        ],
        [
            'aliases' => ['oard', 'assistant regional director', 'office of the assistant regional director'],
            'targets' => ['Office of the Assistant Regional Director'],
        ],
        [
            'aliases' => ['legal', 'legal unit', 'ord legal', 'ord legal unit'],
            'targets' => ['ORD – Legal Unit'],
        ],
        [
            'aliases' => ['pau', 'public affairs', 'public affairs unit', 'ord pau', 'ord public affairs'],
            'targets' => ['ORD – Public Affairs Unit (PAU)'],
        ],
    ];

    foreach ($aliasGroups as $group) {
        if (in_array($normH, $group['aliases'], true)) {
            foreach ($group['targets'] as $target) {
                $tk = bp_norm_office_key($target);
                if (isset($byKey[$tk])) {
                    return ['matched_office' => $byKey[$tk], 'confident' => true];
                }
            }
            return ['matched_office' => $group['targets'][0], 'confident' => true];
        }
    }

    // 3. Conservative high-similarity fallback only against exact roster office names
    $bestOff = '';
    $bestPct = 0.0;
    foreach ($rosterOffices as $off) {
        $ok = bp_norm_office_key($off);
        if ($ok === '') {
            continue;
        }
        similar_text($normH, $ok, $pct);
        if ($pct > $bestPct) {
            $bestPct = $pct;
            $bestOff = $off;
        }
    }
    if ($bestPct >= 86.0 && $bestOff !== '') {
        return ['matched_office' => $bestOff, 'confident' => true];
    }

    return ['matched_office' => '', 'confident' => false];
}

/** Normalize a person's name into ordered canonical tokens (handling "Last, First" and honorifics). */
function bp_name_tokens(string $raw): array
{
    $s = trim($raw);
    if ($s === '') {
        return [];
    }
    // Convert "Santos, Mara" -> "Mara Santos"
    if (str_contains($s, ',')) {
        $parts = array_map('trim', explode(',', $s, 2));
        if ($parts[0] !== '' && ($parts[1] ?? '') !== '') {
            $s = $parts[1] . ' ' . $parts[0];
        }
    }
    // Split CamelCase words when OCR drops spaces between first and last name (e.g. "GemmaPascual" -> "Gemma Pascual")
    $s = preg_replace('/([a-z])([A-Z])/', '$1 $2', $s) ?? $s;
    $s = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $s) ?? '');
    $stop = ['mr', 'mrs', 'ms', 'miss', 'dr', 'engr', 'atty', 'sir', 'maam', 'jr', 'sr', 'ii', 'iii', 'iv'];
    $rawTokens = preg_split('/\s+/', trim($s)) ?: [];
    $out = [];
    foreach ($rawTokens as $tok) {
        if ($tok === '' || in_array($tok, $stop, true)) {
            continue;
        }
        $out[] = $tok;
    }
    return $out;
}

/** Compute normalized full-name similarity score in [0.0, 1.0]. */
function bp_name_similarity(string $a, string $b): float
{
    $ta = bp_name_tokens($a);
    $tb = bp_name_tokens($b);
    if (!$ta || !$tb) {
        return 0.0;
    }
    $sa = implode(' ', $ta);
    $sb = implode(' ', $tb);
    if ($sa === $sb) {
        return 1.0;
    }
    // Whitespace-stripped exact check handles merged OCR names even when lowercase (e.g., "gemmapascual" === "gemmapascual")
    $flatA = implode('', $ta);
    $flatB = implode('', $tb);
    if ($flatA !== '' && $flatA === $flatB) {
        return 1.0;
    }
    // Check sorted tokens (handles "Tadifa Jervyn" vs "Jervyn Tadifa")
    $tsa = $ta;
    $tsb = $tb;
    sort($tsa);
    sort($tsb);
    if ($tsa === $tsb) {
        return 0.99;
    }
    // Ignore single-letter middle initials when first & last match exactly (e.g., "Justine Tadifa" vs "Justine M Tadifa")
    $fa = array_values(array_filter($ta, static fn(string $t): bool => strlen($t) > 1));
    $fb = array_values(array_filter($tb, static fn(string $t): bool => strlen($t) > 1));
    if (count($fa) >= 2 && $fa === $fb) {
        return 0.97;
    }
    $sfa = $fa;
    $sfb = $fb;
    sort($sfa);
    sort($sfb);
    if (count($sfa) >= 2 && $sfa === $sfb) {
        return 0.96;
    }

    // String + token overlap blend for minor 1-2 char OCR noise (also compare collapsed names for dropped spaces)
    $maxLen = max(strlen($sa), strlen($sb));
    $levSim = $maxLen > 0 ? max(0.0, 1.0 - (levenshtein($sa, $sb) / $maxLen)) : 0.0;
    $levSorted = $maxLen > 0 ? max(0.0, 1.0 - (levenshtein(implode(' ', $tsa), implode(' ', $tsb)) / $maxLen)) : 0.0;
    $maxFlat = max(strlen($flatA), strlen($flatB));
    $levFlat = $maxFlat > 0 ? max(0.0, 1.0 - (levenshtein($flatA, $flatB) / $maxFlat)) : 0.0;
    $bestStr = max($levSim, $levSorted, $levFlat);

    $matchedToks = 0;
    foreach ($fa ?: $ta as $tokA) {
        $bestT = 0.0;
        foreach ($fb ?: $tb as $tokB) {
            $ml = max(strlen($tokA), strlen($tokB));
            $ts = $ml > 0 ? max(0.0, 1.0 - (levenshtein($tokA, $tokB) / $ml)) : 0.0;
            if ($ts > $bestT) {
                $bestT = $ts;
            }
        }
        if ($bestT >= 0.78) {
            $matchedToks++;
        }
    }
    $tokRatio = $matchedToks / max(count($fa ?: $ta), count($fb ?: $tb), 1);
    return round(($bestStr * 0.6) + ($tokRatio * 0.4), 4);
}

/**
 * Match one extracted BP row to an active employee:
 * 1. Exact employee ID first (with name-conflict check when name is also present).
 * 2. Normalized name strictly within the matched office when names only.
 * 3. Ambiguous matches, unfamiliar offices, or ID/name conflicts -> Needs review.
 */
function bp_match_employee(string $rawName, string $rawEmpNo, string $matchedOffice, array $employees): array
{
    $empNo = strtoupper(trim($rawEmpNo));
    $name = trim($rawName);

    // 1. Exact Employee ID match first
    if ($empNo !== '') {
        $idHits = [];
        $normId = preg_replace('/[^A-Z0-9]/', '', $empNo) ?? '';
        foreach ($employees as $emp) {
            $eNo = strtoupper(trim((string)($emp['employee_no'] ?? '')));
            if ($eNo === '') {
                continue;
            }
            if ($eNo === $empNo || (preg_replace('/[^A-Z0-9]/', '', $eNo) ?? '') === $normId) {
                $idHits[] = $emp;
            }
        }
        if (count($idHits) === 1) {
            $hit = $idHits[0];
            if ($name !== '') {
                $sim = bp_name_similarity($name, (string)$hit['full_name']);
                if ($sim < 0.48) {
                    return [
                        'employee_id' => null,
                        'match_status' => 'id_name_conflict',
                        'match_note' => "ID {$hit['employee_no']} belongs to {$hit['full_name']}, but paper shows \"{$name}\"",
                    ];
                }
            }
            return [
                'employee_id' => (int)$hit['id'],
                'match_status' => 'exact_id',
                'match_note' => '',
            ];
        }
    }

    if ($name === '') {
        return [
            'employee_id' => null,
            'match_status' => 'unmatched',
            'match_note' => 'Employee name or ID missing on paper',
        ];
    }

    // Require a resolved office before auto-matching by name alone
    $normOffice = bp_norm_office_key($matchedOffice);
    if ($normOffice === '') {
        return [
            'employee_id' => null,
            'match_status' => 'unmatched',
            'match_note' => 'Confirm division/office heading before matching employee',
        ];
    }

    // Build office-scoped candidate pool
    $officePool = [];
    foreach ($employees as $emp) {
        if (bp_norm_office_key((string)($emp['office'] ?? '')) === $normOffice) {
            $officePool[] = $emp;
        }
    }

    // Score every employee in this office
    $scored = [];
    foreach ($officePool as $emp) {
        $sim = bp_name_similarity($name, (string)$emp['full_name']);
        if ($sim >= 0.72) {
            $scored[] = ['emp' => $emp, 'sim' => $sim];
        }
    }
    usort($scored, static fn(array $a, array $b): int => $b['sim'] <=> $a['sim']);

    if ($scored) {
        $top = $scored[0];
        $second = $scored[1] ?? null;

        // Exact / normalized match tier (>= 0.96)
        $exactHits = array_values(array_filter($scored, static fn(array $s): bool => $s['sim'] >= 0.96));
        if (count($exactHits) === 1) {
            return [
                'employee_id' => (int)$exactHits[0]['emp']['id'],
                'match_status' => 'exact_name',
                'match_note' => '',
            ];
        }
        if (count($exactHits) > 1) {
            $ids = implode(', ', array_map(static fn(array $s): string => (string)$s['emp']['employee_no'], array_slice($exactHits, 0, 3)));
            return [
                'employee_id' => null,
                'match_status' => 'ambiguous',
                'match_note' => count($exactHits) . " employees match \"{$name}\" in {$matchedOffice} ({$ids})",
            ];
        }

        // High-confidence unique fuzzy OCR spelling match (>= 0.85 with clear margin over runner-up)
        $margin = $second ? ($top['sim'] - $second['sim']) : 1.0;
        if ($top['sim'] >= 0.85 && $margin >= 0.10) {
            return [
                'employee_id' => (int)$top['emp']['id'],
                'match_status' => 'fuzzy_name',
                'match_note' => $top['sim'] >= 0.91 ? '' : "OCR spelling check: \"{$name}\" -> {$top['emp']['full_name']}",
            ];
        }
        if ($second && $top['sim'] >= 0.80 && $margin < 0.10) {
            return [
                'employee_id' => null,
                'match_status' => 'ambiguous',
                'match_note' => "Similar names found in {$matchedOffice} — choose exact employee",
            ];
        }
    }

    // Helpful hint if employee exists in another office (still Needs review!)
    $otherMatches = [];
    foreach ($employees as $emp) {
        if (bp_norm_office_key((string)($emp['office'] ?? '')) === $normOffice) {
            continue;
        }
        if (bp_name_similarity($name, (string)$emp['full_name']) >= 0.96) {
            $otherMatches[] = $emp;
        }
    }
    if (count($otherMatches) === 1) {
        return [
            'employee_id' => null,
            'match_status' => 'unmatched',
            'match_note' => "Not in {$matchedOffice} (found {$otherMatches[0]['full_name']} in {$otherMatches[0]['office']})",
        ];
    }

    return [
        'employee_id' => null,
        'match_status' => 'unmatched',
        'match_note' => "No match for \"{$name}\" in {$matchedOffice}",
    ];
}

// --- 2. Python OCR Bridge (/extract-bp-sheet) & Validation Helpers ---

/**
 * Send a staged BP round scan to the local Python OCR service (POST /extract-bp-sheet).
 *
 * Returns extracted division/row JSON on HTTP 200, throws RuntimeException on HTTP 422
 * retryable image issues, throws DomainException for non-BP documents, and falls back
 * to an editable manual draft when the local OCR service is offline or times out.
 */
function read_bp_sheet_scan(array $config, array $scan): array
{
    $fallback = [
        'document_check' => 'manual_review',
        'ocr_status' => 'manual_draft',
        'engine' => 'manual',
        'sheet_date' => null,
        'divisions' => [],
        'warnings' => [],
    ];
    if (!function_exists('curl_init')) {
        $fallback['warnings'][] = 'PHP cURL is disabled. Opened an editable manual draft beside your scan.';
        return $fallback;
    }
    $path = scan_path($config, $scan['key']);
    try {
        $bytes = function_exists('storage_read_bytes')
            ? storage_read_bytes($config, $path)
            : (is_readable($path) ? file_get_contents($path) : false);
    } catch (Throwable) {
        $bytes = false;
    }
    if (!is_string($bytes)) {
        throw new RuntimeException('The uploaded BP sheet could not be opened.');
    }

    $url = rtrim($config['ocr_url'], '/') . '/extract-bp-sheet';
    $headers = ['Content-Type: ' . $scan['mime'], 'Expect:'];
    $ocrSecret = trim((string)($config['ocr_shared_secret'] ?? ''));
    if ($ocrSecret !== '') {
        $headers[] = 'X-OCR-Secret: ' . $ocrSecret;
    }
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $bytes,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_NOPROXY => '127.0.0.1,localhost,::1',
    ]);
    $result = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_errno($handle);
    curl_close($handle);

    if (!is_string($result)) {
        $fallback['warnings'][] = $curlError === CURLE_OPERATION_TIMEDOUT
            ? 'OCR took too long to read this BP sheet. Opened an editable manual draft so you can enter readings beside the original.'
            : 'Local Python OCR service is unavailable. Opened an editable manual draft with your selected office and date carried forward.';
        return $fallback;
    }

    $decoded = json_decode($result, true);
    if ($status === 422 && ($decoded['retry'] ?? false) && is_string($decoded['message'] ?? null)) {
        throw new RuntimeException($decoded['message']);
    }
    if ($status !== 200 || !is_array($decoded)) {
        $fallback['warnings'][] = is_string($decoded['message'] ?? null)
            ? $decoded['message']
            : 'Could not auto-read this layout. Opened an editable manual draft beside the original.';
        return $fallback;
    }

    if (($decoded['document_check'] ?? '') === 'wrong_document') {
        throw new DomainException((string)($decoded['message'] ?? 'This file does not look like a Daily BP Rounds sheet. Please upload or capture a BP sheet.'));
    }

    // Save optional PDF preview image if returned
    if (!empty($decoded['preview_png']) && is_string($decoded['preview_png'])) {
        $pngBytes = base64_decode($decoded['preview_png'], true);
        if ($pngBytes !== false && strlen($pngBytes) > 100) {
            @file_put_contents($path . '.preview.png', $pngBytes, LOCK_EX);
        }
    }

    return [
        'document_check' => (string)($decoded['document_check'] ?? 'recognized'),
        'ocr_status' => in_array((string)($decoded['ocr_status'] ?? ''), ['parsed', 'manual_draft', 'partial'], true)
            ? (string)$decoded['ocr_status']
            : 'parsed',
        'engine' => (string)($decoded['engine'] ?? 'rapidocr'),
        'sheet_date' => valid_date((string)($decoded['sheet_date'] ?? '')) ? (string)$decoded['sheet_date'] : null,
        'divisions' => is_array($decoded['divisions'] ?? null) ? $decoded['divisions'] : [],
        'warnings' => is_array($decoded['warnings'] ?? null) ? $decoded['warnings'] : [],
    ];
}

function bp_valid_systolic(?int $v): bool
{
    return $v !== null && $v >= 60 && $v <= 260;
}

function bp_valid_diastolic(?int $v): bool
{
    return $v !== null && $v >= 35 && $v <= 160;
}

function bp_valid_time(string $t): string
{
    $clean = trim($t);
    if ($clean === '') {
        return '';
    }
    if (preg_match('/\A([01]?\d|2[0-3]):([0-5]\d)\z/', $clean, $m)) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    return '';
}

// --- 3. Draft Creation, Duplicate / Repeat Checks & Full Round Hydration ---

/**
 * Create a BP round draft from an uploaded/captured scan + OCR result.
 * Strictly idempotent on $idempotencyKey so double clicks never create duplicate drafts.
 */
function bp_create_round_from_scan(
    PDO $db,
    array $config,
    array $scan,
    array $ocr,
    int $actorId,
    string $idempotencyKey,
    string $fallbackOffice = '',
    ?string $fallbackDate = null
): int {
    $idem = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $idempotencyKey) ?? '', 0, 64);
    if ($idem === '') {
        $idem = 'bpr_' . bin2hex(random_bytes(12));
    }

    $existing = row($db, 'SELECT id, storage_key FROM bp_rounds WHERE idempotency_key = ?', [$idem]);
    if ($existing) {
        if (($scan['key'] ?? '') !== '' && ($scan['key'] ?? '') !== (string)($existing['storage_key'] ?? '')) {
            delete_scan($config, $scan);
        }
        return (int)$existing['id'];
    }

    $employees = employee_choices($db);
    $rosterOffices = bp_office_catalog($db);
    $sheetDate = valid_date((string)($ocr['sheet_date'] ?? '')) ? (string)$ocr['sheet_date'] : $fallbackDate;
    $rawDivs = is_array($ocr['divisions'] ?? null) ? $ocr['divisions'] : [];
    $ocrStatus = (string)($ocr['ocr_status'] ?? 'parsed');
    if (!$rawDivs) {
        $ocrStatus = 'manual_draft';
    }

    $db->beginTransaction();
    try {
        execute($db, 'INSERT INTO bp_rounds
            (idempotency_key, source_hash, storage_key, source_mime, source_name, ocr_engine, ocr_status, ocr_warnings_json, default_date, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $idem,
            (string)$scan['hash'],
            (string)$scan['key'],
            (string)$scan['mime'],
            (string)$scan['name'],
            (string)($ocr['engine'] ?? 'manual'),
            $ocrStatus,
            json_encode(array_values($ocr['warnings'] ?? []), JSON_UNESCAPED_UNICODE),
            $sheetDate,
            'draft',
            $actorId,
        ]);
        $roundId = (int)$db->lastInsertId();

        if ($rawDivs) {
            foreach ($rawDivs as $dIdx => $rawDiv) {
                $rawHeading = trim((string)($rawDiv['raw_heading'] ?? ''));
                if ($rawHeading === '' && $fallbackOffice !== '') {
                    $offMatch = bp_match_office($fallbackOffice, $rosterOffices);
                    $rawHeading = $fallbackOffice;
                } else {
                    $offMatch = bp_match_office($rawHeading, $rosterOffices);
                }
                $divDate = valid_date((string)($rawDiv['measurement_date'] ?? '')) ? (string)$rawDiv['measurement_date'] : $sheetDate;

                execute($db, 'INSERT INTO bp_round_divisions
                    (round_id, div_order, raw_heading, matched_office, office_confident, measurement_date, review_state)
                    VALUES (?, ?, ?, ?, ?, ?, ?)', [
                    $roundId,
                    $dIdx + 1,
                    substr($rawHeading, 0, 160),
                    substr($offMatch['matched_office'], 0, 120),
                    $offMatch['confident'] ? 1 : 0,
                    $divDate,
                    'draft',
                ]);
                $divId = (int)$db->lastInsertId();

                $rawRows = is_array($rawDiv['rows'] ?? null) ? $rawDiv['rows'] : [];
                foreach ($rawRows as $rIdx => $rr) {
                    $rName = trim((string)($rr['raw_name'] ?? ''));
                    $rEmpNo = trim((string)($rr['raw_employee_no'] ?? ''));
                    $match = bp_match_employee($rName, $rEmpNo, $offMatch['matched_office'], $employees);

                    $sys = isset($rr['systolic']) && $rr['systolic'] !== null && is_numeric($rr['systolic']) ? (int)$rr['systolic'] : null;
                    $dia = isset($rr['diastolic']) && $rr['diastolic'] !== null && is_numeric($rr['diastolic']) ? (int)$rr['diastolic'] : null;
                    $pulse = isset($rr['pulse']) && $rr['pulse'] !== null && is_numeric($rr['pulse']) ? (int)$rr['pulse'] : null;
                    if (!bp_valid_systolic($sys)) $sys = null;
                    if (!bp_valid_diastolic($dia)) $dia = null;
                    if ($sys !== null && $dia !== null && $sys <= $dia) {
                        $sys = null;
                        $dia = null;
                    }
                    if ($pulse !== null && ($pulse < 35 || $pulse > 220)) {
                        $pulse = null;
                    }
                    $unclear = !empty($rr['unclear_digits']) || $sys === null || $dia === null;

                    execute($db, 'INSERT INTO bp_round_rows
                        (division_id, round_id, row_order, page_num, y_pos, raw_name, raw_employee_no, raw_bp_text,
                         employee_id, match_status, match_note, systolic, diastolic, pulse, measured_time, unclear_digits)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                        $divId,
                        $roundId,
                        $rIdx + 1,
                        max(1, (int)($rr['page_num'] ?? 1)),
                        isset($rr['y_pos']) ? (float)$rr['y_pos'] : (isset($rr['y_norm']) ? (float)$rr['y_norm'] : null),
                        substr($rName, 0, 160),
                        substr($rEmpNo, 0, 40),
                        substr(trim((string)($rr['raw_bp_text'] ?? '')), 0, 80),
                        $match['employee_id'],
                        $match['match_status'],
                        substr($match['match_note'], 0, 255),
                        $sys,
                        $dia,
                        $pulse,
                        bp_valid_time((string)($rr['measured_time'] ?? '')),
                        $unclear ? 1 : 0,
                    ]);
                }
            }
        } else {
            // Unfamiliar layout or unavailable OCR -> open editable manual draft carrying forward office & date
            $offMatch = bp_match_office($fallbackOffice, $rosterOffices);
            execute($db, 'INSERT INTO bp_round_divisions
                (round_id, div_order, raw_heading, matched_office, office_confident, measurement_date, review_state)
                VALUES (?, 1, ?, ?, ?, ?, ?)', [
                $roundId,
                substr($fallbackOffice, 0, 160),
                substr($offMatch['matched_office'], 0, 120),
                $offMatch['confident'] ? 1 : 0,
                $sheetDate,
                'draft',
            ]);
            $divId = (int)$db->lastInsertId();
            for ($i = 1; $i <= 3; $i++) {
                execute($db, 'INSERT INTO bp_round_rows
                    (division_id, round_id, row_order, page_num, match_status, unclear_digits)
                    VALUES (?, ?, ?, 1, ?, 0)', [$divId, $roundId, $i, 'unmatched']);
            }
        }

        record_event($db, $actorId, 'bp_round', $roundId, 'created');
        $db->commit();
        return $roundId;
    } catch (PDOException $e) {
        $db->rollBack();
        if ($e->getCode() === '23000') {
            $dup = row($db, 'SELECT id FROM bp_rounds WHERE idempotency_key = ?', [$idem]);
            if ($dup) {
                delete_scan($config, $scan);
                return (int)$dup['id'];
            }
        }
        throw $e;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Create a clean manual BP round draft (no scan attached) with chosen office and date. */
function bp_create_manual_round(PDO $db, int $actorId, string $idempotencyKey, string $office, ?string $date): int
{
    $idem = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $idempotencyKey) ?? '', 0, 64) ?: ('bpm_' . bin2hex(random_bytes(12)));
    $existing = row($db, 'SELECT id FROM bp_rounds WHERE idempotency_key = ?', [$idem]);
    if ($existing) {
        return (int)$existing['id'];
    }
    $rosterOffices = bp_office_catalog($db);
    $offMatch = bp_match_office($office, $rosterOffices);

    $db->beginTransaction();
    try {
        execute($db, 'INSERT INTO bp_rounds
            (idempotency_key, source_hash, storage_key, source_mime, source_name, ocr_engine, ocr_status, ocr_warnings_json, default_date, status, created_by)
            VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $idem, '', '', 'Manual BP round', 'manual', 'manual_draft', '[]', $date, 'draft', $actorId,
        ]);
        $roundId = (int)$db->lastInsertId();
        execute($db, 'INSERT INTO bp_round_divisions
            (round_id, div_order, raw_heading, matched_office, office_confident, measurement_date, review_state)
            VALUES (?, 1, ?, ?, ?, ?, ?)', [
            $roundId, substr($office, 0, 160), substr($offMatch['matched_office'], 0, 120), $offMatch['confident'] ? 1 : 0, $date, 'draft',
        ]);
        $divId = (int)$db->lastInsertId();
        for ($i = 1; $i <= 3; $i++) {
            execute($db, 'INSERT INTO bp_round_rows (division_id, round_id, row_order, page_num, match_status) VALUES (?, ?, ?, 1, ?)', [
                $divId, $roundId, $i, 'unmatched',
            ]);
        }
        record_event($db, $actorId, 'bp_round', $roundId, 'created_manual');
        $db->commit();
        return $roundId;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Find prior BP round drafts/saved sheets with identical SHA-256 scan hash. */
function bp_duplicate_rounds_by_hash(PDO $db, string $hash, int $excludeRoundId = 0): array
{
    if ($hash === '') {
        return [];
    }
    return rows($db, 'SELECT r.id, r.source_name, r.status, r.created_at, u.display_name AS creator
        FROM bp_rounds r JOIN accounts u ON u.id = r.created_by
        WHERE r.source_hash = ? AND r.id <> ?
        ORDER BY r.id DESC LIMIT 5', [$hash, $excludeRoundId]);
}

/**
 * Look up existing confirmed BP readings (from vital_readings or visits) for (employee_id, date) pairs.
 * Returns map ["empId|YYYY-MM-DD" => ['systolic' => int, 'diastolic' => int, 'source' => string, 'time' => string]].
 */
function bp_existing_readings_map(PDO $db, array $empDatePairs, int $excludeRoundId = 0): array
{
    $empIds = [];
    $dates = [];
    foreach ($empDatePairs as [$eid, $dt]) {
        if ($eid > 0 && valid_date($dt)) {
            $empIds[$eid] = $eid;
            $dates[$dt] = $dt;
        }
    }
    if (!$empIds || !$dates) {
        return [];
    }
    $empPh = implode(',', array_fill(0, count($empIds), '?'));
    $dtPh = implode(',', array_fill(0, count($dates), '?'));
    $params = array_merge(array_values($empIds), array_values($dates));
    $map = [];

    $vRows = rows($db, "SELECT employee_id, measured_date, measured_time, systolic, diastolic, source_round_id
        FROM vital_readings
        WHERE employee_id IN ({$empPh}) AND measured_date IN ({$dtPh})
        ORDER BY id DESC", $params);
    foreach ($vRows as $vr) {
        if ($excludeRoundId > 0 && (int)($vr['source_round_id'] ?? 0) === $excludeRoundId) {
            continue;
        }
        $k = (int)$vr['employee_id'] . '|' . (string)$vr['measured_date'];
        if (!isset($map[$k])) {
            $map[$k] = [
                'systolic' => (int)$vr['systolic'],
                'diastolic' => (int)$vr['diastolic'],
                'time' => (string)$vr['measured_time'],
                'source' => 'BP round',
            ];
        }
    }

    $visRows = rows($db, "SELECT employee_id, visit_date, systolic, diastolic
        FROM visits
        WHERE employee_id IN ({$empPh}) AND visit_date IN ({$dtPh})
          AND systolic IS NOT NULL AND diastolic IS NOT NULL
        ORDER BY id DESC", $params);
    foreach ($visRows as $vs) {
        $k = (int)$vs['employee_id'] . '|' . (string)$vs['visit_date'];
        if (!isset($map[$k])) {
            $map[$k] = [
                'systolic' => (int)$vs['systolic'],
                'diastolic' => (int)$vs['diastolic'],
                'time' => '',
                'source' => 'Clinic visit',
            ];
        }
    }
    return $map;
}

/** Evaluate whether one included BP round row is ready or needs review (returns list of reason strings). */
function bp_row_issues(array $row, array $division, array $existingMap): array
{
    if (!empty($row['excluded']) || !empty($row['saved_vital_id'])) {
        return [];
    }
    $issues = [];
    if (empty($row['employee_id'])) {
        $issues[] = match ($row['match_status'] ?? 'unmatched') {
            'ambiguous' => 'Ambiguous name — pick exact employee',
            'id_name_conflict' => 'ID/name conflict — confirm employee',
            default => 'Match employee from roster',
        };
    } elseif (in_array((string)($row['match_status'] ?? ''), ['ambiguous', 'id_name_conflict', 'unmatched'], true)) {
        $issues[] = 'Confirm employee match';
    }

    $sys = $row['systolic'] !== null ? (int)$row['systolic'] : null;
    $dia = $row['diastolic'] !== null ? (int)$row['diastolic'] : null;
    if (!bp_valid_systolic($sys) || !bp_valid_diastolic($dia)) {
        $issues[] = !empty($row['unclear_digits']) ? 'Unclear BP digits — enter systolic & diastolic' : 'Complete systolic & diastolic BP';
    } elseif ($sys <= $dia) {
        $issues[] = 'Systolic must be greater than diastolic';
    }

    $divDate = (string)($division['measurement_date'] ?? '');
    if (!empty($row['employee_id']) && valid_date($divDate)) {
        $ek = (int)$row['employee_id'] . '|' . $divDate;
        if (isset($existingMap[$ek]) && empty($row['allow_repeat'])) {
            $ex = $existingMap[$ek];
            $issues[] = "Existing BP {$ex['systolic']}/{$ex['diastolic']} on {$divDate} ({$ex['source']}) — check Record repeat or exclude";
        }
    }
    return $issues;
}

/**
 * Build up to 4 ranked 1-tap candidate employee chips for unmatched / ambiguous / conflict rows
 * so clinic nurses can resolve ambiguities in a single tap without opening the full search box.
 */
function bp_row_candidate_employees(array $row, array $division, array $employees): array
{
    if (!empty($row['employee_id']) || !empty($row['excluded']) || !empty($row['saved_vital_id'])) {
        return [];
    }
    $rawName = trim((string)($row['raw_name'] ?? ''));
    $rawNo = strtoupper(trim((string)($row['raw_employee_no'] ?? '')));
    $normId = preg_replace('/[^A-Z0-9]/', '', $rawNo) ?? '';
    $normOffice = bp_norm_office_key((string)($division['matched_office'] ?? ''));

    $picked = [];
    $seenIds = [];

    // 1. If an employee ID was read (e.g. ID/name conflict), include the exact ID owner first.
    if ($normId !== '') {
        foreach ($employees as $emp) {
            $eNorm = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($emp['employee_no'] ?? ''))) ?? '';
            if ($eNorm !== '' && $eNorm === $normId) {
                $eid = (int)$emp['id'];
                $seenIds[$eid] = true;
                $picked[] = [
                    'id' => $eid,
                    'full_name' => (string)$emp['full_name'],
                    'employee_no' => (string)$emp['employee_no'],
                    'office' => (string)$emp['office'],
                    'hint' => 'ID match',
                ];
                break;
            }
        }
    }

    // 2. Score name matches (office-scoped first, then cross-office fallback for conflicts/transfers).
    if ($rawName !== '') {
        $scored = [];
        foreach ($employees as $emp) {
            $eid = (int)$emp['id'];
            if (isset($seenIds[$eid])) {
                continue;
            }
            $sim = bp_name_similarity($rawName, (string)$emp['full_name']);
            $sameOff = $normOffice !== '' && bp_norm_office_key((string)$emp['office']) === $normOffice;
            if ($sim < ($sameOff ? 0.50 : 0.72)) {
                continue;
            }
            $scored[] = [
                'emp' => $emp,
                'sim' => $sim,
                'same' => $sameOff,
                'rank' => $sim + ($sameOff ? 0.15 : 0.0),
            ];
        }
        usort($scored, static fn(array $a, array $b): int => $b['rank'] <=> $a['rank']);
        $sameOfficeStrong = array_values(array_filter($scored, static fn(array $c): bool => $c['same'] && $c['sim'] >= 0.80));
        $pool = ($sameOfficeStrong && ($row['match_status'] ?? '') !== 'id_name_conflict')
            ? $sameOfficeStrong
            : $scored;
        foreach (array_slice($pool, 0, max(0, 4 - count($picked))) as $cand) {
            $e = $cand['emp'];
            $picked[] = [
                'id' => (int)$e['id'],
                'full_name' => (string)$e['full_name'],
                'employee_no' => (string)$e['employee_no'],
                'office' => (string)$e['office'],
                'hint' => ($row['match_status'] ?? '') === 'id_name_conflict'
                    ? 'Name match'
                    : ($cand['same'] ? '' : (string)$e['office']),
            ];
        }
    }

    return $picked;
}

/** Load one full BP round with divisions, rows, employee metadata, duplicate alerts, and readiness counts. */
function bp_round_full(PDO $db, int $roundId): ?array
{
    $round = row($db, 'SELECT r.*, u.display_name AS creator_name
        FROM bp_rounds r JOIN accounts u ON u.id = r.created_by
        WHERE r.id = ?', [$roundId]);
    if (!$round) {
        return null;
    }
    $round['warnings'] = json_decode((string)($round['ocr_warnings_json'] ?? '[]'), true) ?: [];
    $round['duplicates'] = bp_duplicate_rounds_by_hash($db, (string)$round['source_hash'], $roundId);

    $divs = rows($db, 'SELECT d.*, rv.display_name AS reviewer_name, sv.display_name AS saver_name
        FROM bp_round_divisions d
        LEFT JOIN accounts rv ON rv.id = d.reviewed_by
        LEFT JOIN accounts sv ON sv.id = d.saved_by
        WHERE d.round_id = ?
        ORDER BY d.div_order ASC, d.id ASC', [$roundId]);

    $allRows = rows($db, 'SELECT rr.*, e.full_name AS matched_full_name, e.employee_no AS matched_employee_no, e.office AS matched_emp_office
        FROM bp_round_rows rr
        LEFT JOIN employees e ON e.id = rr.employee_id
        WHERE rr.round_id = ?
        ORDER BY rr.division_id ASC, rr.row_order ASC, rr.id ASC', [$roundId]);

    $rowsByDiv = [];
    $pairs = [];
    $divDateById = [];
    foreach ($divs as $d) {
        $divDateById[(int)$d['id']] = (string)($d['measurement_date'] ?? '');
    }
    foreach ($allRows as $r) {
        $did = (int)$r['division_id'];
        $rowsByDiv[$did][] = $r;
        if (!empty($r['employee_id']) && valid_date($divDateById[$did] ?? '')) {
            $pairs[] = [(int)$r['employee_id'], $divDateById[$did]];
        }
    }

    $existingMap = bp_existing_readings_map($db, $pairs, $roundId);
    $rosterCache = null;

    $totalReady = 0;
    $totalNeedsReview = 0;
    $reviewedDivCount = 0;
    $savedDivCount = 0;

    foreach ($divs as &$div) {
        $did = (int)$div['id'];
        $dRows = $rowsByDiv[$did] ?? [];
        $readyCnt = 0;
        $flagCnt = 0;
        $inclCnt = 0;
        $divIssues = [];
        if (trim((string)$div['matched_office']) === '') {
            $divIssues[] = 'Select division / office';
        }
        if (!valid_date((string)($div['measurement_date'] ?? ''))) {
            $divIssues[] = 'Confirm measurement date';
        }

        foreach ($dRows as &$row) {
            $row['existing_bp'] = null;
            if (!empty($row['employee_id']) && valid_date((string)($div['measurement_date'] ?? ''))) {
                $ek = (int)$row['employee_id'] . '|' . (string)$div['measurement_date'];
                $row['existing_bp'] = $existingMap[$ek] ?? null;
            }
            $row['issues'] = bp_row_issues($row, $div, $existingMap);
            $row['candidates'] = [];
            if (empty($row['employee_id']) && empty($row['excluded']) && empty($row['saved_vital_id'])) {
                $rosterCache ??= employee_choices($db);
                $row['candidates'] = bp_row_candidate_employees($row, $div, $rosterCache);
            }
            if (empty($row['excluded'])) {
                $inclCnt++;
                if ($row['issues']) {
                    $flagCnt++;
                } else {
                    $readyCnt++;
                }
            }
        }
        unset($row);

        $div['rows'] = $dRows;
        $div['included_count'] = $inclCnt;
        $div['ready_count'] = $readyCnt;
        $div['needs_review_count'] = $flagCnt;
        $div['div_issues'] = $divIssues;
        $div['can_mark_reviewed'] = $div['review_state'] !== 'saved'
            && $inclCnt > 0
            && !$divIssues
            && $flagCnt === 0;

        $totalReady += $readyCnt;
        $totalNeedsReview += $flagCnt + count($divIssues);
        if ($div['review_state'] === 'reviewed') {
            $reviewedDivCount++;
        } elseif ($div['review_state'] === 'saved') {
            $savedDivCount++;
        }
    }
    unset($div);

    $round['divisions'] = $divs;
    $round['total_ready'] = $totalReady;
    $round['total_needs_review'] = $totalNeedsReview;
    $round['reviewed_divisions'] = $reviewedDivCount;
    $round['saved_divisions'] = $savedDivCount;
    $round['elevated_saved'] = rows($db, 'SELECT v.id, v.employee_id, v.measured_date, v.measured_time, v.systolic, v.diastolic, v.office_at_reading,
            e.full_name, e.employee_no
        FROM vital_readings v
        JOIN employees e ON e.id = v.employee_id
        WHERE v.source_round_id = ? AND (v.systolic >= 140 OR v.diastolic >= 90)
        ORDER BY v.systolic DESC, v.diastolic DESC, v.id DESC', [$roundId]);
    return $round;
}

/** Recent BP rounds queue for Clinic -> Daily BP Rounds landing page. */
function bp_rounds_list(PDO $db, int $limit = 25): array
{
    return rows($db, 'SELECT r.*, u.display_name AS creator_name,
            (SELECT COUNT(*) FROM bp_round_divisions d WHERE d.round_id = r.id) AS div_count,
            (SELECT COUNT(*) FROM bp_round_divisions d WHERE d.round_id = r.id AND d.review_state = "reviewed") AS reviewed_div_count,
            (SELECT COUNT(*) FROM bp_round_divisions d WHERE d.round_id = r.id AND d.review_state = "saved") AS saved_div_count,
            (SELECT COUNT(*) FROM bp_round_rows rr WHERE rr.round_id = r.id AND rr.excluded = 0) AS row_count,
            (SELECT COUNT(*) FROM bp_round_rows rr WHERE rr.round_id = r.id AND rr.saved_vital_id IS NOT NULL) AS saved_row_count
        FROM bp_rounds r
        JOIN accounts u ON u.id = r.created_by
        ORDER BY (r.status <> "saved") DESC, r.id DESC
        LIMIT ' . max(1, min(100, $limit)));
}

// --- 4. Draft Editing, Division Confirmation & Atomic Vital History Commit ---

/**
 * Persist edits across all draft/reviewed divisions of a BP round.
 * Automatically reopens review_state ('reviewed' -> 'draft') if any division header or
 * included row was changed after confirmation.
 */
function bp_save_round_edits(PDO $db, int $roundId, array $input, int $actorId): array
{
    $round = bp_round_full($db, $roundId);
    if (!$round) {
        throw new DomainException('That BP round could not be found.');
    }

    $rosterOffices = bp_office_catalog($db);
    $validEmpIds = array_flip(array_map('intval', array_column(employee_choices($db), 'id')));

    $divPost = is_array($input['divisions'] ?? null) ? $input['divisions'] : [];
    $rowPost = is_array($input['rows'] ?? null) ? $input['rows'] : [];
    $newRowPost = is_array($input['new_rows'] ?? null) ? $input['new_rows'] : [];
    $reopenedDivIds = [];

    $db->beginTransaction();
    try {
        foreach ($round['divisions'] as $div) {
            $did = (int)$div['id'];
            if ($div['review_state'] === 'saved') {
                continue; // Saved divisions are immutable
            }
            $dIn = is_array($divPost[$did] ?? null) ? $divPost[$did] : [];
            $newOffice = trim((string)($dIn['matched_office'] ?? $div['matched_office']));
            if ($newOffice !== '' && !in_array($newOffice, $rosterOffices, true)) {
                $om = bp_match_office($newOffice, $rosterOffices);
                $newOffice = $om['matched_office'];
            }
            $newDateRaw = trim((string)($dIn['measurement_date'] ?? ($div['measurement_date'] ?? '')));
            $newDate = valid_date($newDateRaw) ? $newDateRaw : null;

            $divChanged = ($newOffice !== (string)$div['matched_office'])
                || ((string)($newDate ?? '') !== (string)($div['measurement_date'] ?? ''));

            foreach ($div['rows'] as $origRow) {
                $rid = (int)$origRow['id'];
                if (!isset($rowPost[$rid]) || !is_array($rowPost[$rid])) {
                    continue;
                }
                $rIn = $rowPost[$rid];
                $empIdRaw = (int)($rIn['employee_id'] ?? 0);
                $empId = ($empIdRaw > 0 && isset($validEmpIds[$empIdRaw])) ? $empIdRaw : null;
                $sysRaw = trim((string)($rIn['systolic'] ?? ''));
                $diaRaw = trim((string)($rIn['diastolic'] ?? ''));
                $pulRaw = trim((string)($rIn['pulse'] ?? ''));
                $timeRaw = bp_valid_time((string)($rIn['measured_time'] ?? ''));
                $excl = !empty($rIn['excluded']) ? 1 : 0;
                $allowRep = !empty($rIn['allow_repeat']) ? 1 : 0;

                $sys = preg_match('/\A\d{2,3}\z/', $sysRaw) ? (int)$sysRaw : null;
                $dia = preg_match('/\A\d{2,3}\z/', $diaRaw) ? (int)$diaRaw : null;
                $pul = preg_match('/\A\d{2,3}\z/', $pulRaw) && (int)$pulRaw >= 35 && (int)$pulRaw <= 220 ? (int)$pulRaw : null;

                $matchStatus = (string)$origRow['match_status'];
                $matchNote = (string)$origRow['match_note'];
                if ($empId !== ($origRow['employee_id'] !== null ? (int)$origRow['employee_id'] : null)) {
                    $matchStatus = $empId !== null ? 'manual' : 'unmatched';
                    $matchNote = $empId !== null ? '' : 'Match employee from roster';
                } elseif ($empId !== null && in_array($matchStatus, ['ambiguous', 'id_name_conflict', 'unmatched'], true)) {
                    $matchStatus = 'manual';
                    $matchNote = '';
                }

                $unclear = (bp_valid_systolic($sys) && bp_valid_diastolic($dia) && $sys > $dia) ? 0 : 1;

                $rowEdited = ($empId !== ($origRow['employee_id'] !== null ? (int)$origRow['employee_id'] : null))
                    || ($sys !== ($origRow['systolic'] !== null ? (int)$origRow['systolic'] : null))
                    || ($dia !== ($origRow['diastolic'] !== null ? (int)$origRow['diastolic'] : null))
                    || ($pul !== ($origRow['pulse'] !== null ? (int)$origRow['pulse'] : null))
                    || ($timeRaw !== (string)$origRow['measured_time'])
                    || ($excl !== (int)$origRow['excluded'])
                    || ($allowRep !== (int)$origRow['allow_repeat']);

                if ($rowEdited) {
                    if ($excl === 0 || (int)$origRow['excluded'] === 0) {
                        $divChanged = true;
                    }
                    execute($db, 'UPDATE bp_round_rows
                        SET employee_id = ?, match_status = ?, match_note = ?,
                            systolic = ?, diastolic = ?, pulse = ?, measured_time = ?,
                            unclear_digits = ?, excluded = ?, allow_repeat = ?
                        WHERE id = ? AND round_id = ? AND saved_vital_id IS NULL', [
                        $empId, $matchStatus, substr($matchNote, 0, 255),
                        $sys, $dia, $pul, $timeRaw,
                        $unclear, $excl, $allowRep,
                        $rid, $roundId,
                    ]);
                }
            }

            // Append any nurse-added missed rows for this division
            $addedForDiv = is_array($newRowPost[$did] ?? null) ? $newRowPost[$did] : [];
            if ($addedForDiv) {
                $maxOrder = 0;
                foreach ($div['rows'] as $or) {
                    $maxOrder = max($maxOrder, (int)$or['row_order']);
                }
                foreach ($addedForDiv as $nr) {
                    if (!is_array($nr)) continue;
                    $empIdRaw = (int)($nr['employee_id'] ?? 0);
                    $empId = ($empIdRaw > 0 && isset($validEmpIds[$empIdRaw])) ? $empIdRaw : null;
                    $rawName = trim((string)($nr['raw_name'] ?? ''));
                    $sysRaw = trim((string)($nr['systolic'] ?? ''));
                    $diaRaw = trim((string)($nr['diastolic'] ?? ''));
                    $pulRaw = trim((string)($nr['pulse'] ?? ''));
                    $timeRaw = bp_valid_time((string)($nr['measured_time'] ?? ''));
                    $allowRep = !empty($nr['allow_repeat']) ? 1 : 0;
                    if ($empId === null && $rawName === '' && $sysRaw === '' && $diaRaw === '') {
                        continue;
                    }
                    $sys = preg_match('/\A\d{2,3}\z/', $sysRaw) ? (int)$sysRaw : null;
                    $dia = preg_match('/\A\d{2,3}\z/', $diaRaw) ? (int)$diaRaw : null;
                    $pul = preg_match('/\A\d{2,3}\z/', $pulRaw) && (int)$pulRaw >= 35 && (int)$pulRaw <= 220 ? (int)$pulRaw : null;
                    $unclear = (bp_valid_systolic($sys) && bp_valid_diastolic($dia) && $sys > $dia) ? 0 : 1;
                    $maxOrder++;
                    execute($db, 'INSERT INTO bp_round_rows
                        (division_id, round_id, row_order, page_num, raw_name, employee_id, match_status,
                         systolic, diastolic, pulse, measured_time, unclear_digits, excluded, allow_repeat)
                        VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)', [
                        $did, $roundId, $maxOrder, substr($rawName, 0, 160), $empId,
                        $empId !== null ? 'manual' : 'unmatched',
                        $sys, $dia, $pul, $timeRaw, $unclear, $allowRep,
                    ]);
                    $divChanged = true;
                }
            }

            if ($divChanged) {
                $nextState = $div['review_state'] === 'reviewed' ? 'draft' : (string)$div['review_state'];
                if ($div['review_state'] === 'reviewed') {
                    $reopenedDivIds[] = $did;
                }
                execute($db, 'UPDATE bp_round_divisions
                    SET matched_office = ?, office_confident = ?, measurement_date = ?,
                        review_state = ?, reviewed_by = IF(? = "draft", NULL, reviewed_by),
                        reviewed_at = IF(? = "draft", NULL, reviewed_at)
                    WHERE id = ? AND round_id = ?', [
                    $newOffice, $newOffice !== '' ? 1 : 0, $newDate,
                    $nextState, $nextState, $nextState, $did, $roundId,
                ]);
            }
        }

        execute($db, 'UPDATE bp_rounds SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$roundId]);
        $db->commit();
        return ['reopened' => $reopenedDivIds];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Add a blank division card to an existing draft round. */
function bp_add_division(PDO $db, int $roundId, string $office = '', ?string $date = null): int
{
    $round = row($db, 'SELECT id, default_date FROM bp_rounds WHERE id = ?', [$roundId]);
    if (!$round) {
        throw new DomainException('That BP round could not be found.');
    }
    $rosterOffices = bp_office_catalog($db);
    $om = bp_match_office($office, $rosterOffices);
    $maxOrd = (int)row($db, 'SELECT COALESCE(MAX(div_order), 0) AS m FROM bp_round_divisions WHERE round_id = ?', [$roundId])['m'];
    execute($db, 'INSERT INTO bp_round_divisions
        (round_id, div_order, raw_heading, matched_office, office_confident, measurement_date, review_state)
        VALUES (?, ?, ?, ?, ?, ?, ?)', [
        $roundId, $maxOrd + 1, substr($office, 0, 160), substr($om['matched_office'], 0, 120),
        $om['confident'] ? 1 : 0, $date ?: ($round['default_date'] ?: null), 'draft',
    ]);
    $divId = (int)$db->lastInsertId();
    execute($db, 'INSERT INTO bp_round_rows (division_id, round_id, row_order, page_num, match_status) VALUES (?, ?, 1, 1, ?)', [
        $divId, $roundId, 'unmatched',
    ]);
    return $divId;
}

/**
 * Mark a division reviewed (or reopen to draft) after server-side completeness verification.
 */
function bp_set_division_reviewed(PDO $db, int $roundId, int $divisionId, bool $markReviewed, int $actorId): void
{
    $round = bp_round_full($db, $roundId);
    if (!$round) {
        throw new DomainException('That BP round could not be found.');
    }
    $target = null;
    foreach ($round['divisions'] as $d) {
        if ((int)$d['id'] === $divisionId) {
            $target = $d;
            break;
        }
    }
    if (!$target) {
        throw new DomainException('That division card could not be found.');
    }
    if ($target['review_state'] === 'saved') {
        throw new DomainException('This division has already been saved to employee histories.');
    }

    if (!$markReviewed) {
        execute($db, 'UPDATE bp_round_divisions SET review_state = "draft", reviewed_by = NULL, reviewed_at = NULL WHERE id = ? AND round_id = ?', [
            $divisionId, $roundId,
        ]);
        return;
    }

    if (trim((string)$target['matched_office']) === '') {
        throw new DomainException('Select a valid office/division before marking this card reviewed.');
    }
    if (!valid_date((string)($target['measurement_date'] ?? ''))) {
        throw new DomainException('Confirm the measurement date before marking this division reviewed.');
    }
    if ((int)$target['included_count'] < 1) {
        throw new DomainException('Include at least one employee reading before marking this division reviewed.');
    }
    if ((int)$target['needs_review_count'] > 0) {
        throw new DomainException('Resolve all highlighted rows (' . (int)$target['needs_review_count'] . ' needing review) before marking this division reviewed.');
    }

    execute($db, 'UPDATE bp_round_divisions
        SET review_state = "reviewed", reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP
        WHERE id = ? AND round_id = ? AND review_state = "draft"', [$actorId, $divisionId, $roundId]);
    record_event($db, $actorId, 'bp_round_div', $divisionId, 'marked_reviewed');
}

/**
 * Atomically save ALL divisions currently marked 'reviewed' into vital_readings.
 * Draft divisions remain untouched drafts. Retries/double-clicks are idempotent via UNIQUE(source_row_id).
 */
function bp_save_reviewed_readings(PDO $db, int $roundId, array $actor): array
{
    $db->beginTransaction();
    try {
        $lockedRound = row($db, 'SELECT * FROM bp_rounds WHERE id = ? FOR UPDATE', [$roundId]);
        if (!$lockedRound) {
            throw new DomainException('That BP round could not be found.');
        }

        $reviewedDivs = rows($db, 'SELECT * FROM bp_round_divisions
            WHERE round_id = ? AND review_state = "reviewed"
            ORDER BY div_order ASC, id ASC FOR UPDATE', [$roundId]);

        if (!$reviewedDivs) {
            $alreadySaved = (int)row($db, 'SELECT COUNT(*) AS c FROM bp_round_divisions WHERE round_id = ? AND review_state = "saved"', [$roundId])['c'];
            $db->commit();
            if ($alreadySaved > 0) {
                return ['saved_divisions' => 0, 'saved_readings' => 0, 'idempotent' => true];
            }
            throw new DomainException('Mark at least one division reviewed before saving readings.');
        }

        // Load full validation snapshot inside the lock
        $full = bp_round_full($db, $roundId);
        $fullDivById = [];
        foreach ($full['divisions'] as $fd) {
            $fullDivById[(int)$fd['id']] = $fd;
        }

        $savedDivs = 0;
        $savedReadings = 0;
        $saveToken = bin2hex(random_bytes(16));

        foreach ($reviewedDivs as $rDiv) {
            $did = (int)$rDiv['id'];
            $fd = $fullDivById[$did] ?? null;
            if (!$fd || !$fd['can_mark_reviewed']) {
                throw new DomainException('Division "' . ($rDiv['matched_office'] ?: $rDiv['raw_heading'] ?: ('#' . $did)) . '" has unresolved rows or missing date. Review it again before saving.');
            }
            $mDate = (string)$rDiv['measurement_date'];
            $office = (string)$rDiv['matched_office'];

            foreach ($fd['rows'] as $rr) {
                if (!empty($rr['excluded']) || !empty($rr['saved_vital_id'])) {
                    continue;
                }
                $rid = (int)$rr['id'];
                // Double-check idempotency in vital_readings by source_row_id
                $existingVital = row($db, 'SELECT id FROM vital_readings WHERE source_row_id = ?', [$rid]);
                if ($existingVital) {
                    $vitalId = (int)$existingVital['id'];
                } else {
                    execute($db, 'INSERT INTO vital_readings
                        (employee_id, measured_date, measured_time, systolic, diastolic, pulse,
                         source_kind, source_round_id, source_row_id, office_at_reading,
                         recorded_by, recorded_by_name, recorded_by_role, is_repeat)
                        VALUES (?, ?, ?, ?, ?, ?, "bp_round", ?, ?, ?, ?, ?, ?, ?)', [
                        (int)$rr['employee_id'],
                        $mDate,
                        (string)$rr['measured_time'],
                        (int)$rr['systolic'],
                        (int)$rr['diastolic'],
                        $rr['pulse'] !== null ? (int)$rr['pulse'] : null,
                        $roundId,
                        $rid,
                        $office,
                        (int)$actor['id'],
                        (string)$actor['display_name'],
                        (string)$actor['role'],
                        !empty($rr['existing_bp']) ? 1 : 0,
                    ]);
                    $vitalId = (int)$db->lastInsertId();
                    $savedReadings++;
                }
                execute($db, 'UPDATE bp_round_rows SET saved_vital_id = ? WHERE id = ?', [$vitalId, $rid]);
            }

            execute($db, 'UPDATE bp_round_divisions
                SET review_state = "saved", saved_by = ?, saved_at = CURRENT_TIMESTAMP, save_token = ?
                WHERE id = ?', [(int)$actor['id'], $saveToken, $did]);
            $savedDivs++;
        }

        $remainingDrafts = (int)row($db, 'SELECT COUNT(*) AS c FROM bp_round_divisions WHERE round_id = ? AND review_state <> "saved"', [$roundId])['c'];
        $nextRoundStatus = $remainingDrafts === 0 ? 'saved' : 'partial_saved';
        execute($db, 'UPDATE bp_rounds SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$nextRoundStatus, $roundId]);
        record_event($db, (int)$actor['id'], 'bp_round', $roundId, 'readings_saved');

        $db->commit();
        return ['saved_divisions' => $savedDivs, 'saved_readings' => $savedReadings, 'idempotent' => false];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

// --- 5. Employee-Scoped Confirmed BP History Queries ---

/**
 * Fetch confirmed vital_readings for one employee (used by My health, Past medical history,
 * Employee chart, and clinical_flags). Never exposes other employees or unconfirmed drafts.
 */
function employee_vital_readings(PDO $db, int $employeeId, int $limit = 60): array
{
    try {
        return rows($db, 'SELECT id, employee_id, measured_date, measured_time, systolic, diastolic, pulse,
                source_kind, source_round_id, office_at_reading, recorded_by_name, recorded_by_role, is_repeat, created_at
            FROM vital_readings
            WHERE employee_id = ?
            ORDER BY measured_date DESC, measured_time DESC, id DESC
            LIMIT ' . max(1, min(200, $limit)), [$employeeId]);
    } catch (PDOException) {
        return [];
    }
}

/**
 * Unified chronological BP reading series for one employee combining confirmed Daily BP Rounds
 * (vital_readings) and clinician-recorded visits (visits), newest first.
 */
function employee_unified_bp_history(PDO $db, int $employeeId, int $limit = 20): array
{
    $merged = [];
    foreach (employee_vital_readings($db, $employeeId, $limit) as $vr) {
        $merged[] = [
            'visit_date' => (string)$vr['measured_date'],
            'measured_time' => (string)$vr['measured_time'],
            'systolic' => (int)$vr['systolic'],
            'diastolic' => (int)$vr['diastolic'],
            'pulse' => $vr['pulse'] !== null ? (int)$vr['pulse'] : null,
            'source' => 'bp_round',
            'source_label' => 'Daily BP Round',
            'source_round_id' => $vr['source_round_id'] !== null ? (int)$vr['source_round_id'] : null,
            'recorded_by_name' => (string)$vr['recorded_by_name'],
            'is_repeat' => (bool)$vr['is_repeat'],
            'sort_id' => 1000000 + (int)$vr['id'],
        ];
    }
    $visRows = rows($db, 'SELECT id, visit_date, systolic, diastolic, pulse, provider_name
        FROM visits
        WHERE employee_id = ? AND systolic IS NOT NULL AND diastolic IS NOT NULL
        ORDER BY visit_date DESC, id DESC LIMIT ' . max(1, min(100, $limit)), [$employeeId]);
    foreach ($visRows as $vs) {
        $merged[] = [
            'visit_date' => (string)$vs['visit_date'],
            'measured_time' => '',
            'systolic' => (int)$vs['systolic'],
            'diastolic' => (int)$vs['diastolic'],
            'pulse' => $vs['pulse'] !== null ? (int)$vs['pulse'] : null,
            'source' => 'visit',
            'source_label' => 'Clinic visit',
            'source_round_id' => null,
            'recorded_by_name' => (string)$vs['provider_name'],
            'is_repeat' => false,
            'sort_id' => (int)$vs['id'],
        ];
    }
    usort($merged, static function (array $a, array $b): int {
        return strcmp($b['visit_date'], $a['visit_date'])
            ?: strcmp($b['measured_time'], $a['measured_time'])
            ?: ($b['sort_id'] <=> $a['sort_id']);
    });
    return array_slice($merged, 0, $limit);
}
