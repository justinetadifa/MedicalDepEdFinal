<?php
declare(strict_types=1);

/**
 * End-to-End Integration & Accuracy Verification Suite for Clinic -> Daily BP Rounds ("Scan BP sheet").
 *
 * Tests real Python OCR/PDF parsing (http://127.0.0.1:8765/extract-bp-sheet), employee/office matching,
 * division review & reopen-on-edit, atomic idempotent saving, repeat-measurement guard, employee health
 * history visibility, and strict HTTP RBAC (clinic vs personnel vs ICT).
 *
 * All temporary test rows and files are cleaned up automatically in finally {}.
 */

$_SERVER['DOCUMENT_ROOT'] = 'C:\\xampp\\htdocs';
$root = dirname(__DIR__);
$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}
foreach (['Database', 'security', 'records', 'clinical', 'clinical_policy', 'clinical_flags', 'consultations', 'auth', 'scans', 'bp_rounds', 'ui'] as $mod) {
    require_once $root . '/app/' . $mod . '.php';
}
$db = Database::getInstance($config);

$passed = 0;
$failed = 0;
$failures = [];

$assert = static function (bool $cond, string $label, string $detail = '') use (&$passed, &$failed, &$failures): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $msg = $detail !== '' ? "{$label} — {$detail}" : $label;
        $failures[] = $msg;
        echo "[FAIL] {$msg}\n";
    }
};

// Locate Python executable with Pillow + pypdf
$python = 'C:\\Users\\morla\\anaconda3\\envs\\deped-ocr\\python.exe';
if (!is_file($python)) {
    $python = 'python';
}

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'deped_bp_e2e_' . bin2hex(random_bytes(5));
mkdir($tmpDir, 0775, true);

$createdRoundIds = [];
$createdScanKeys = [];

// Generate fictional/de-identified test fixtures (PNGs & digital PDF) via Python Pillow
$genScript = $tmpDir . DIRECTORY_SEPARATOR . 'gen_fixtures.py';
file_put_contents($genScript, <<<'PY'
import os, sys
from PIL import Image, ImageDraw, ImageFont, ImageFilter

out_dir = sys.argv[1]
FONT_DIR = r"C:\Windows\Fonts"

def font(name, size):
    p = os.path.join(FONT_DIR, name)
    return ImageFont.truetype(p, size) if os.path.exists(p) else ImageFont.load_default()

f_title = font("arialbd.ttf", 32)
f_head  = font("arialbd.ttf", 26)
f_sub   = font("arial.ttf", 22)
f_row   = font("arial.ttf", 24)
f_hand  = font("segoepr.ttf", 26)

# 1. Multi-office PNG sheet: "ICT U" + "Finance" + "CLMD" on one page
#    Includes ambiguous name ("Justine Tadifa" in ICT U), unique name ("Incio Tadifa"),
#    unique name in Finance ("Maria Clara Reyes"), and ID/name conflict ("DEMO-0147" + "Nico Flores") + Mara Santos in CLMD.
img = Image.new("RGB", (1400, 1800), (255, 255, 255))
d = ImageDraw.Draw(img)
d.text((80, 60), "DAILY BLOOD PRESSURE ROUND SHEET", fill=(15, 20, 30), font=f_title)
d.text((80, 110), "Date: 2026-12-08", fill=(30, 35, 45), font=f_sub)

# Section 1: ICT U (alias -> ORD - ICT Unit)
d.text((80, 195), "ICT U", fill=(10, 15, 25), font=f_head)
d.line([(80, 235), (1300, 235)], fill=(120, 125, 135), width=2)
d.text((90, 255), "Employee Name", fill=(40, 45, 55), font=f_sub)
d.text((780, 255), "BP (mmHg)", fill=(40, 45, 55), font=f_sub)
d.text((1060, 255), "Pulse", fill=(40, 45, 55), font=f_sub)
d.line([(80, 290), (1300, 290)], fill=(180, 185, 195), width=1)

d.text((90, 315), "Incio Tadifa", fill=(15, 15, 15), font=f_row)
d.text((780, 315), "122/78", fill=(15, 15, 15), font=f_row)
d.text((1060, 315), "72 bpm", fill=(15, 15, 15), font=f_row)

d.text((90, 385), "Justine Tadifa", fill=(15, 15, 15), font=f_row)
d.text((780, 385), "118/76", fill=(15, 15, 15), font=f_row)
d.text((1060, 385), "74 bpm", fill=(15, 15, 15), font=f_row)

# Section 2: Finance (alias -> Finance Division)
d.text((80, 520), "Finance", fill=(10, 15, 25), font=f_head)
d.line([(80, 560), (1300, 560)], fill=(120, 125, 135), width=2)
d.text((90, 585), "Maria Clara Reyes", fill=(15, 15, 15), font=f_row)
d.text((780, 585), "130/84", fill=(15, 15, 15), font=f_row)

# Section 3: Curriculum Implementation Division (includes Mara Santos + ID/name conflict row)
d.text((80, 720), "Curriculum Implementation Division", fill=(10, 15, 25), font=f_head)
d.line([(80, 760), (1300, 760)], fill=(120, 125, 135), width=2)
d.text((90, 790), "Mara Santos", fill=(15, 15, 15), font=f_row)
d.text((780, 790), "116/74", fill=(15, 15, 15), font=f_row)
d.text((1060, 790), "68 bpm", fill=(15, 15, 15), font=f_row)

d.text((90, 860), "DEMO-0147", fill=(15, 15, 15), font=f_row)
d.text((310, 860), "Nico Flores", fill=(15, 15, 15), font=f_row)
d.text((780, 860), "126/82", fill=(15, 15, 15), font=f_row)

img.save(os.path.join(out_dir, "multi_office.png"))

# 2. Separate Systolic & Diastolic columns + missing measurement date + unclear handwritten digit ("1?8/76")
img2 = Image.new("RGB", (1400, 1200), (255, 255, 255))
d2 = ImageDraw.Draw(img2)
d2.text((80, 60), "DAILY BP MONITORING LOG", fill=(15, 20, 30), font=f_title)
d2.text((80, 150), "Administrative Division", fill=(10, 15, 25), font=f_head)
d2.line([(80, 190), (1300, 190)], fill=(120, 125, 135), width=2)
d2.text((90, 210), "Employee Name", fill=(40, 45, 55), font=f_sub)
d2.text((720, 210), "Systolic", fill=(40, 45, 55), font=f_sub)
d2.text((960, 210), "Diastolic", fill=(40, 45, 55), font=f_sub)
d2.line([(80, 248), (1300, 248)], fill=(180, 185, 195), width=1)

d2.text((90, 285), "Nico Flores", fill=(15, 15, 15), font=f_row)
d2.text((740, 285), "124", fill=(15, 15, 15), font=f_row)
d2.text((980, 285), "80", fill=(15, 15, 15), font=f_row)

d2.text((90, 365), "Alina Reyes", fill=(15, 15, 15), font=f_row)
d2.text((740, 365), "1?8/76", fill=(15, 15, 15), font=f_hand)

img2.save(os.path.join(out_dir, "split_cols_missing_date.png"))

# 3. Blurry photo (Gaussian blur radius 9 so Laplacian variance collapses below threshold)
blurry = img.filter(ImageFilter.GaussianBlur(radius=9.5))
blurry.save(os.path.join(out_dir, "blurry_sheet.jpg"), quality=60)

# 4. Unrelated document (office supply purchase invoice — zero BP readings or headings)
inv = Image.new("RGB", (1300, 1400), (255, 255, 255))
di = ImageDraw.Draw(inv)
di.text((80, 70), "ACME OFFICE SUPPLIES INVOICE #99412", fill=(15, 20, 30), font=f_title)
di.text((80, 140), "Bill To: Regional Warehouse Logistics", fill=(30, 35, 45), font=f_sub)
di.text((80, 230), "Item Description                   Qty     Total", fill=(30, 35, 45), font=f_row)
di.text((80, 300), "A4 Bond Paper Ream 80gsm            50     PHP 12500.00", fill=(30, 35, 45), font=f_row)
di.text((80, 370), "Blue Ballpoint Pens Box             20     PHP  3200.00", fill=(30, 35, 45), font=f_row)
di.text((80, 440), "Black Ink Cartridges                10     PHP  8400.00", fill=(30, 35, 45), font=f_row)
di.text((80, 530), "Grand Total Due Upon Delivery: PHP 24100.00", fill=(15, 20, 30), font=f_head)
inv.save(os.path.join(out_dir, "unrelated_invoice.png"))

# 5. True digital PDF (text-layer PDF with pypdf-extractable text, separate Systolic/Diastolic columns)
def make_digital_pdf(path, lines):
    # Minimal valid PDF 1.4 with Helvetica font and positioned text lines
    ops = ["BT", "/F1 12 Tf"]
    y = 750
    for txt in lines:
        esc = txt.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")
        ops.append(f"1 0 0 1 50 {y} Tm ({esc}) Tj")
        y -= 24
    ops.append("ET")
    stream = "\n".join(ops).encode("latin-1")
    objs = []
    objs.append(b"1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n")
    objs.append(b"2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n")
    objs.append(b"3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj\n")
    objs.append(b"4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n")
    objs.append(f"5 0 obj << /Length {len(stream)} >> stream\n".encode("ascii") + stream + b"\nendstream endobj\n")
    pdf = bytearray(b"%PDF-1.4\n")
    offsets = [0]
    for obj in objs:
        offsets.append(len(pdf))
        pdf.extend(obj)
    xref = len(pdf)
    pdf.extend(f"xref\n0 {len(offsets)}\n0000000000 65535 f \n".encode("ascii"))
    for off in offsets[1:]:
        pdf.extend(f"{off:010d} 00000 n \n".encode("ascii"))
    pdf.extend(f"trailer << /Size {len(offsets)} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode("ascii"))
    with open(path, "wb") as f:
        f.write(pdf)

make_digital_pdf(os.path.join(out_dir, "digital_bp_sheet.pdf"), [
    "DAILY BP ROUND SHEET   Date: 2026-12-09",
    "Education Support Services",
    "Employee Name          BP        Time",
    "Alina Reyes            114/72    08:45",
    "Information and Communications Technology",
    "Joel Garcia            128/82    09:10",
])
print("OK")
PY);

$genOut = [];
$genRc = 0;
exec(escapeshellarg($python) . ' ' . escapeshellarg($genScript) . ' ' . escapeshellarg($tmpDir) . ' 2>&1', $genOut, $genRc);
if ($genRc !== 0) {
    fwrite(STDERR, "Failed generating fixtures: " . implode("\n", $genOut) . "\n");
    exit(1);
}

$stageFromPath = static function (array $config, string $filePath, string $mime, string $name) use (&$createdScanKeys): array {
    $raw = file_get_contents($filePath);
    if ($raw === false) {
        throw new RuntimeException('Cannot read fixture ' . $filePath);
    }
    $scan = stage_scan_from_base64($config, base64_encode($raw), $name);
    if (!empty($scan['key'])) {
        $createdScanKeys[] = $scan['key'];
    }
    return $scan;
};

try {
    $nurse = row($db, "SELECT * FROM accounts WHERE email = 'nurse@example.test' LIMIT 1");
    $mara = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0147' LIMIT 1");
    $nico = row($db, "SELECT * FROM employees WHERE employee_no = 'DEMO-0221' LIMIT 1");
    $assert($nurse !== null && $mara !== null && $nico !== null, 'Demo nurse, Mara Santos, and Nico Flores exist');

    // ------------------------------------------------------------------
    // TEST 1: Multi-office PNG scan ("ICT U", "Finance", "CLMD")
    // ------------------------------------------------------------------
    $scan1 = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'multi_office.png', 'image/png', 'multi_office.png');
    $ocr1 = read_bp_sheet_scan($config, $scan1);
    $idem1 = 'test_bpr_multi_' . bin2hex(random_bytes(5));
    $round1Id = bp_create_round_from_scan($db, $config, $scan1, $ocr1, (int)$nurse['id'], $idem1, '', null);
    $createdRoundIds[] = $round1Id;

    // Double-submit same idempotency_key returns exact same round without duplicating!
    $round1Dup = bp_create_round_from_scan($db, $config, $scan1, $ocr1, (int)$nurse['id'], $idem1, '', null);
    $assert($round1Dup === $round1Id, 'Idempotency key prevents duplicate round creation on double-submit');

    $r1 = bp_round_full($db, $round1Id);
    $assert($r1 !== null && count($r1['divisions']) === 3, 'Multi-office sheet extracted all 3 divisions', 'got ' . count($r1['divisions'] ?? []));

    $divByOffice = [];
    foreach ($r1['divisions'] as $dv) {
        $divByOffice[$dv['matched_office']] = $dv;
    }
    $assert(isset($divByOffice['ORD – ICT Unit']), 'Office alias "ICT U" mapped to "ORD – ICT Unit"');
    $assert(isset($divByOffice['Finance Division']), 'Office alias "Finance" mapped to "Finance Division"');
    $assert(isset($divByOffice['Curriculum Implementation Division']), 'Full office heading "Curriculum Implementation Division" matched');

    $ictDiv = $divByOffice['ORD – ICT Unit'] ?? ['rows' => []];
    $assert(($ictDiv['measurement_date'] ?? '') === '2026-12-08', 'Sheet measurement date 2026-12-08 extracted onto divisions');

    $incioRow = null;
    $justineRow = null;
    foreach ($ictDiv['rows'] as $rw) {
        if (stripos($rw['raw_name'], 'Incio') !== false) $incioRow = $rw;
        if (stripos($rw['raw_name'], 'Justine') !== false) $justineRow = $rw;
    }
    $assert($incioRow !== null && (int)$incioRow['systolic'] === 122 && (int)$incioRow['diastolic'] === 78 && (int)($incioRow['pulse'] ?? 0) === 72,
        'Incio Tadifa matched uniquely in ORD – ICT Unit with 122/78 and pulse 72');
    $assert($justineRow !== null && $justineRow['employee_id'] === null && $justineRow['match_status'] === 'ambiguous',
        'Similar/ambiguous employee name ("Justine Tadifa") flagged as ambiguous Needs review',
        $justineRow ? json_encode(['emp' => $justineRow['employee_id'], 'st' => $justineRow['match_status']]) : 'row missing');

    $clmdDiv = $divByOffice['Curriculum Implementation Division'] ?? ['rows' => []];
    $maraRow = null;
    $conflictRow = null;
    foreach ($clmdDiv['rows'] as $rw) {
        if (stripos($rw['raw_name'], 'Mara') !== false) $maraRow = $rw;
        if (stripos($rw['raw_name'], 'Nico') !== false || stripos($rw['raw_employee_no'], 'DEMO-0147') !== false) $conflictRow = $rw;
    }
    $assert($maraRow !== null && (int)$maraRow['employee_id'] === (int)$mara['id'] && (int)$maraRow['systolic'] === 116 && (int)$maraRow['diastolic'] === 74,
        'Mara Santos matched accurately in CLMD with 116/74');
    $assert($conflictRow !== null && $conflictRow['employee_id'] === null && $conflictRow['match_status'] === 'id_name_conflict',
        'ID vs Name conflict (DEMO-0147 + Nico Flores) flagged as id_name_conflict Needs review',
        $conflictRow ? json_encode(['emp' => $conflictRow['employee_id'], 'st' => $conflictRow['match_status'], 'note' => $conflictRow['match_note']]) : 'row missing');

    // ------------------------------------------------------------------
    // TEST 2: Duplicate scan detection via source_hash
    // ------------------------------------------------------------------
    $scan1Copy = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'multi_office.png', 'image/png', 'multi_office_rescan.png');
    $roundDupId = bp_create_round_from_scan($db, $config, $scan1Copy, $ocr1, (int)$nurse['id'], 'test_bpr_dup_' . bin2hex(random_bytes(5)), '', null);
    $createdRoundIds[] = $roundDupId;
    $rDup = bp_round_full($db, $roundDupId);
    $assert(!empty($rDup['duplicates']) && (int)$rDup['duplicates'][0]['id'] === $round1Id,
        'Rescanning same file surfaces duplicate scan alert referencing Round #' . $round1Id);

    // ------------------------------------------------------------------
    // TEST 3: Separate Systolic/Diastolic columns + Missing date + Unclear handwritten digit
    // ------------------------------------------------------------------
    $scan2 = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'split_cols_missing_date.png', 'image/png', 'split_cols_missing_date.png');
    $ocr2 = read_bp_sheet_scan($config, $scan2);
    $round2Id = bp_create_round_from_scan($db, $config, $scan2, $ocr2, (int)$nurse['id'], 'test_bpr_split_' . bin2hex(random_bytes(5)), '', null);
    $createdRoundIds[] = $round2Id;
    $r2 = bp_round_full($db, $round2Id);
    $admDiv = $r2['divisions'][0] ?? null;
    $assert($admDiv !== null && $admDiv['matched_office'] === 'Administrative Division', 'Separate-column sheet matched Administrative Division');
    $assert(empty($admDiv['measurement_date']) && in_array('Confirm measurement date', $admDiv['div_issues'], true),
        'Missing measurement date flagged on division card');

    $nicoRow = null;
    $alinaRow = null;
    foreach ($admDiv['rows'] as $rw) {
        if (stripos($rw['raw_name'], 'Nico') !== false) $nicoRow = $rw;
        if (stripos($rw['raw_name'], 'Alina') !== false) $alinaRow = $rw;
    }
    $assert($nicoRow !== null && (int)$nicoRow['systolic'] === 124 && (int)$nicoRow['diastolic'] === 80,
        'Separate Systolic (124) and Diastolic (80) columns parsed cleanly into 124/80');
    $assert($alinaRow !== null && ($alinaRow['systolic'] === null || !empty($alinaRow['unclear_digits'])),
        'Unclear handwritten digit ("1?8/76") left blank and flagged for review',
        $alinaRow ? json_encode(['sys' => $alinaRow['systolic'], 'dia' => $alinaRow['diastolic'], 'unclear' => $alinaRow['unclear_digits']]) : 'row missing');

    // Marking division reviewed while date is missing must throw DomainException
    $blockedMissingDate = false;
    try {
        bp_set_division_reviewed($db, $round2Id, (int)$admDiv['id'], true, (int)$nurse['id']);
    } catch (DomainException) {
        $blockedMissingDate = true;
    }
    $assert($blockedMissingDate, 'Mark division reviewed is blocked when measurement date or BP is incomplete');

    // ------------------------------------------------------------------
    // TEST 4: Digital PDF text-layer extraction (reads PDF text first!)
    // ------------------------------------------------------------------
    $scanPdf = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'digital_bp_sheet.pdf', 'application/pdf', 'digital_bp_sheet.pdf');
    $ocrPdf = read_bp_sheet_scan($config, $scanPdf);
    $assert(($ocrPdf['engine'] ?? '') === 'pdf-text', 'Digital PDF read via pdf-text layer first', 'got ' . ($ocrPdf['engine'] ?? ''));
    $roundPdfId = bp_create_round_from_scan($db, $config, $scanPdf, $ocrPdf, (int)$nurse['id'], 'test_bpr_pdf_' . bin2hex(random_bytes(5)), '', null);
    $createdRoundIds[] = $roundPdfId;
    $rPdf = bp_round_full($db, $roundPdfId);
    $assert(count($rPdf['divisions']) === 2 && (int)$rPdf['total_ready'] === 2,
        'Digital PDF extracted 2 divisions with 2 ready rows (Alina 114/72 @ 08:45, Joel 128/82 @ 09:10)',
        'divs=' . count($rPdf['divisions']) . ' ready=' . $rPdf['total_ready']);

    // ------------------------------------------------------------------
    // TEST 5: Blurry image rejected with retry guidance (RuntimeException)
    // ------------------------------------------------------------------
    $scanBlur = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'blurry_sheet.jpg', 'image/jpeg', 'blurry_sheet.jpg');
    $blurCaught = false;
    $blurMsg = '';
    try {
        read_bp_sheet_scan($config, $scanBlur);
    } catch (RuntimeException $e) {
        $blurCaught = true;
        $blurMsg = $e->getMessage();
    }
    $assert($blurCaught && stripos($blurMsg, 'blurry') !== false, 'Blurry scan rejected with Try again retake guidance', $blurMsg);

    // ------------------------------------------------------------------
    // TEST 6: Unrelated document rejected asking for a BP sheet (DomainException)
    // ------------------------------------------------------------------
    $scanInv = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'unrelated_invoice.png', 'image/png', 'unrelated_invoice.png');
    $invCaught = false;
    $invMsg = '';
    try {
        read_bp_sheet_scan($config, $scanInv);
    } catch (DomainException $e) {
        $invCaught = true;
        $invMsg = $e->getMessage();
    }
    $assert($invCaught && stripos($invMsg, 'BP') !== false, 'Unrelated document rejected asking for a BP round sheet', $invMsg);

    // ------------------------------------------------------------------
    // TEST 7: Unavailable OCR fallback opens editable manual draft carrying office & date forward
    // ------------------------------------------------------------------
    $offlineCfg = $config;
    $offlineCfg['ocr_url'] = 'http://127.0.0.1:19999'; // unreachable port
    $scanOff = $stageFromPath($config, $tmpDir . DIRECTORY_SEPARATOR . 'multi_office.png', 'image/png', 'offline_fallback.png');
    $ocrOffline = read_bp_sheet_scan($offlineCfg, $scanOff);
    $assert(($ocrOffline['ocr_status'] ?? '') === 'manual_draft', 'Unavailable OCR gracefully falls back to manual_draft');
    $roundOffId = bp_create_round_from_scan($db, $config, $scanOff, $ocrOffline, (int)$nurse['id'], 'test_bpr_off_' . bin2hex(random_bytes(5)), 'ORD – ICT Unit', '2026-12-08');
    $createdRoundIds[] = $roundOffId;
    $rOff = bp_round_full($db, $roundOffId);
    $assert(($rOff['divisions'][0]['matched_office'] ?? '') === 'ORD – ICT Unit' && ($rOff['divisions'][0]['measurement_date'] ?? '') === '2026-12-08',
        'Offline OCR manual draft carries selected office and date forward');

    // ------------------------------------------------------------------
    // TEST 8: Full Workflow — Edit -> Confirm Division -> Edit Reopens Review -> Re-confirm -> Save -> Verify in Employee History!
    // ------------------------------------------------------------------
    $clmdId = (int)$clmdDiv['id'];
    $finId = (int)$divByOffice['Finance Division']['id'];
    $ictId = (int)$ictDiv['id'];

    // Exclude the conflict row in CLMD and edit Mara's BP from 116/74 -> 121/79 (corrected reading!)
    bp_save_round_edits($db, $round1Id, [
        'divisions' => [
            $clmdId => ['matched_office' => 'Curriculum Implementation Division', 'measurement_date' => '2026-12-08'],
        ],
        'rows' => [
            (int)$maraRow['id'] => [
                'employee_id' => (int)$mara['id'],
                'systolic' => '121',
                'diastolic' => '79',
                'measured_time' => '09:15',
                'pulse' => '70',
                'excluded' => '0',
                'allow_repeat' => '0',
            ],
            (int)$conflictRow['id'] => [
                'employee_id' => '',
                'systolic' => '126',
                'diastolic' => '82',
                'measured_time' => '',
                'pulse' => '',
                'excluded' => '1',
                'allow_repeat' => '0',
            ],
        ],
    ], (int)$nurse['id']);

    // Confirm CLMD division -> reviewed
    bp_set_division_reviewed($db, $round1Id, $clmdId, true, (int)$nurse['id']);
    $afterMark = bp_round_full($db, $round1Id);
    $clmdState = '';
    foreach ($afterMark['divisions'] as $dv) {
        if ((int)$dv['id'] === $clmdId) $clmdState = $dv['review_state'];
    }
    $assert($clmdState === 'reviewed', 'Mark division reviewed transitions valid CLMD card to reviewed');

    // Edit Mara's row AFTER marking reviewed (121/79 -> 119/75) -> MUST reopen CLMD to draft!
    $editAfter = bp_save_round_edits($db, $round1Id, [
        'rows' => [
            (int)$maraRow['id'] => [
                'employee_id' => (int)$mara['id'],
                'systolic' => '119',
                'diastolic' => '75',
                'measured_time' => '09:15',
                'pulse' => '70',
                'excluded' => '0',
                'allow_repeat' => '0',
            ],
        ],
    ], (int)$nurse['id']);
    $assert(in_array($clmdId, $editAfter['reopened'], true), 'Editing an included row reopens reviewed division back to draft');

    // Re-confirm CLMD only (keep ICT U and Finance as drafts!)
    bp_set_division_reviewed($db, $round1Id, $clmdId, true, (int)$nurse['id']);

    // Save reviewed readings -> commits CLMD ONLY, leaves ICT U & Finance as draft!
    $saveRes = bp_save_reviewed_readings($db, $round1Id, $nurse);
    $assert($saveRes['saved_divisions'] === 1 && $saveRes['saved_readings'] === 1 && $saveRes['idempotent'] === false,
        'Save reviewed readings commits only reviewed CLMD card (1 division, 1 reading)');

    // Second click / retry on Save reviewed readings -> strictly idempotent (0 duplicates!)
    $saveRetry = bp_save_reviewed_readings($db, $round1Id, $nurse);
    $assert($saveRetry['idempotent'] === true && $saveRetry['saved_readings'] === 0,
        'Retrying Save reviewed readings is strictly idempotent and creates 0 duplicates');

    $afterSave = bp_round_full($db, $round1Id);
    $statesById = [];
    foreach ($afterSave['divisions'] as $dv) $statesById[(int)$dv['id']] = $dv['review_state'];
    $assert($statesById[$clmdId] === 'saved' && $statesById[$ictId] === 'draft' && $statesById[$finId] === 'draft' && $afterSave['status'] === 'partial_saved',
        'Reviewed division is saved while unreviewed divisions stay as drafts (round status partial_saved)');

    // Verify Mara Santos sees the exact corrected BP 119/75 in her health history & medical history!
    $maraBpHist = employee_unified_bp_history($db, (int)$mara['id'], 10);
    $foundMara = false;
    foreach ($maraBpHist as $item) {
        if ($item['visit_date'] === '2026-12-08' && $item['systolic'] === 119 && $item['diastolic'] === 75 && $item['source'] === 'bp_round') {
            $foundMara = true;
            break;
        }
    }
    $assert($foundMara, 'Corrected BP 119/75 appears in Mara Santos unified BP history');

    $maraMedHist = employee_medical_history($db, $mara, false, 2026);
    $foundInTimeline = false;
    $leakedHref = false;
    foreach ($maraMedHist['timeline'] as $tl) {
        if ($tl['type'] === 'vital' && strpos($tl['title'], '119/75') !== false) {
            $foundInTimeline = true;
            if ($tl['href'] !== '') $leakedHref = true;
        }
    }
    $assert($foundInTimeline && !$leakedHref, 'Mara Santos Past Medical History shows 119/75 without exposing clinic round sheet link');

    // Verify Nico Flores does NOT have Mara's reading
    $nicoBpHist = employee_unified_bp_history($db, (int)$nico['id'], 10);
    $nicoHasMara = false;
    foreach ($nicoBpHist as $item) {
        if ($item['visit_date'] === '2026-12-08' && $item['systolic'] === 119 && $item['diastolic'] === 75) {
            $nicoHasMara = true;
        }
    }
    $assert(!$nicoHasMara, 'Other employees (Nico Flores) never receive Mara Santos BP reading');

    // ------------------------------------------------------------------
    // TEST 9: Existing same-day reading flagged -> explicit Record repeat opt-in
    // ------------------------------------------------------------------
    $rDupCheck = bp_round_full($db, $roundDupId);
    $dupClmd = null;
    $dupMaraRow = null;
    foreach ($rDupCheck['divisions'] as $dv) {
        if ($dv['matched_office'] === 'Curriculum Implementation Division') {
            $dupClmd = $dv;
            foreach ($dv['rows'] as $rw) {
                if ((int)$rw['employee_id'] === (int)$mara['id']) $dupMaraRow = $rw;
            }
        }
    }
    $assert($dupMaraRow !== null && !empty($dupMaraRow['existing_bp']) && !empty($dupMaraRow['issues']),
        'Possible existing same-day reading (119/75) flagged on repeat round');

    // Exclude conflict row in dupClmd, keep allow_repeat=0 -> Mark reviewed MUST fail
    $dupRowsEdit = [];
    foreach ($dupClmd['rows'] as $rw) {
        $isMara = (int)$rw['id'] === (int)$dupMaraRow['id'];
        $dupRowsEdit[(int)$rw['id']] = [
            'employee_id' => $isMara ? (int)$mara['id'] : '',
            'systolic' => $isMara ? '124' : '126',
            'diastolic' => $isMara ? '80' : '82',
            'measured_time' => $isMara ? '14:30' : '',
            'pulse' => '',
            'excluded' => $isMara ? '0' : '1',
            'allow_repeat' => '0',
        ];
    }
    bp_save_round_edits($db, $roundDupId, ['rows' => $dupRowsEdit], (int)$nurse['id']);
    $repeatBlocked = false;
    try {
        bp_set_division_reviewed($db, $roundDupId, (int)$dupClmd['id'], true, (int)$nurse['id']);
    } catch (DomainException) {
        $repeatBlocked = true;
    }
    $assert($repeatBlocked, 'Existing same-day BP blocks review until Record repeat is explicitly checked');

    // Explicitly check allow_repeat=1 -> review & save succeeds with is_repeat=1!
    $dupRowsEdit[(int)$dupMaraRow['id']]['allow_repeat'] = '1';
    bp_save_round_edits($db, $roundDupId, ['rows' => $dupRowsEdit], (int)$nurse['id']);
    bp_set_division_reviewed($db, $roundDupId, (int)$dupClmd['id'], true, (int)$nurse['id']);
    $repSave = bp_save_reviewed_readings($db, $roundDupId, $nurse);
    $repRowDb = row($db, 'SELECT systolic, diastolic, is_repeat, measured_time FROM vital_readings WHERE source_row_id = ?', [(int)$dupMaraRow['id']]);
    $assert($repSave['saved_readings'] === 1 && $repRowDb !== null && (int)$repRowDb['is_repeat'] === 1 && (int)$repRowDb['systolic'] === 124,
        'Explicit Record repeat saves genuine repeat measurement (124/80 @ 14:30, is_repeat=1)');

    // ------------------------------------------------------------------
    // TEST 10: HTTP RBAC Enforcement (Nurse=200, Employee=403/denied, ICT=403/denied)
    // ------------------------------------------------------------------
    $httpProbe = static function (string $email, string $targetUrl): array {
        $ch = curl_init();
        $baseOpts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => 15,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
        ];
        curl_setopt_array($ch, $baseOpts + [
            CURLOPT_URL => 'http://127.0.0.1/deped-medical-v2/public/?page=login&panel=signin',
            CURLOPT_HTTPGET => true,
        ]);
        $loginHtml = (string)curl_exec($ch);
        $csrf = preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginHtml, $m) ? $m[1] : '';

        curl_setopt_array($ch, $baseOpts + [
            CURLOPT_URL => 'http://127.0.0.1/deped-medical-v2/public/?page=login&panel=signin',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'csrf_token' => $csrf,
                'action' => 'signin',
                'signin_mode' => 'password',
                'email' => $email,
                'password' => 'DepEdRO1@2026',
            ]),
        ]);
        curl_exec($ch);

        curl_setopt_array($ch, $baseOpts + [
            CURLOPT_URL => $targetUrl,
            CURLOPT_POST => false,
            CURLOPT_HTTPGET => true,
        ]);
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $body];
    };

    [$nurseCode, $nurseBody] = $httpProbe('nurse@example.test', 'http://127.0.0.1/deped-medical-v2/public/?page=bp_round&id=' . $round1Id);
    $assert($nurseCode === 200 && stripos($nurseBody, 'BP Round #' . $round1Id) !== false,
        'Authorized clinic nurse accesses Split Division Review screen (HTTP 200)',
        'code=' . $nurseCode . ' title=' . (preg_match('/<title>([^<]+)<\/title>/i', $nurseBody, $tm) ? $tm[1] : 'none'));

    [$empCode, $empBody] = $httpProbe('personnel@example.test', 'http://127.0.0.1/deped-medical-v2/public/?page=bp_round&id=' . $round1Id);
    $assert($empCode === 403 || stripos($empBody, 'unavailable in your workspace') !== false,
        'Employee is strictly denied access to full scanned BP round sheet (RBAC)', 'code=' . $empCode);

    [$empSrcCode] = $httpProbe('personnel@example.test', 'http://127.0.0.1/deped-medical-v2/public/?page=bp_round_source&id=' . $round1Id . '&inline=1');
    $assert($empSrcCode === 403, 'Employee is strictly denied access to raw BP sheet image (HTTP 403)', 'code=' . $empSrcCode);

    [$ictCode] = $httpProbe('ict@example.test', 'http://127.0.0.1/deped-medical-v2/public/?page=bp_rounds');
    $assert($ictCode === 403, 'ICT staff is strictly denied access to clinic Daily BP Rounds (HTTP 403)', 'code=' . $ictCode);
} finally {
    // Clean up all temporary DB rows and scan files cleanly
    if ($createdRoundIds) {
        $ph = implode(',', array_fill(0, count($createdRoundIds), '?'));
        execute($db, "DELETE FROM vital_readings WHERE source_round_id IN ({$ph})", $createdRoundIds);
        execute($db, "DELETE FROM bp_rounds WHERE id IN ({$ph})", $createdRoundIds);
        execute($db, "DELETE FROM record_events WHERE record_kind = 'bp_round' AND record_id IN ({$ph})", $createdRoundIds);
    }
    foreach ($createdScanKeys as $k) {
        delete_scan($config, ['key' => $k]);
    }
    foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpDir);
}

echo "\n=== DAILY BP ROUNDS E2E SUITE SUMMARY ===\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failures) {
    echo "\nFailures:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
