<?php
declare(strict_types=1);

/**
 * Zero-dependency Microsoft Excel (.xlsx) OpenXML workbook generator.
 *
 * Uses PHP's built-in ZipArchive to emit styled, multi-sheet SpreadsheetML
 * workbooks with DepEd Regional Office I headers, frozen header rows,
 * auto-fitted column widths, explicit inline string cells (preventing dropped
 * leading zeros on Employee IDs or phone numbers), and strict formula-injection
 * sanitization via csv_safe_cell().
 */

/** Strip invalid XML 1.0 control characters and escape XML entities safely. */
function xlsx_xml_escape(string $text): string
{
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** Sanitize an Excel worksheet tab name (max 31 chars, no invalid sheet symbols). */
function xlsx_sheet_name(string $raw, int $index): string
{
    $clean = preg_replace('/[:\\\\\/?*\[\]]+/', ' ', trim($raw)) ?? '';
    $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
    if ($clean === '') {
        $clean = 'Sheet ' . $index;
    }
    if (function_exists('mb_substr')) {
        $clean = mb_substr($clean, 0, 31, 'UTF-8');
    } else {
        $clean = substr($clean, 0, 31);
    }
    return trim($clean) !== '' ? trim($clean) : ('Sheet ' . $index);
}

/** Convert 1-based column index to Excel column letters (1=A, 27=AA). */
function xlsx_col_letter(int $col): string
{
    $letters = '';
    while ($col > 0) {
        $mod = ($col - 1) % 26;
        $letters = chr(65 + $mod) . $letters;
        $col = intdiv($col - 1, 26);
    }
    return $letters;
}

/**
 * Render one Excel inline-string or numeric cell XML node.
 * Strings pass through csv_safe_cell() so leading =/+/-/@ formulas can never execute.
 */
function xlsx_cell_xml(string $ref, mixed $value, int $styleIdx, bool $allowNumeric = false): string
{
    if ($allowNumeric && (is_int($value) || is_float($value))) {
        return '<c r="' . $ref . '" s="' . $styleIdx . '"><v>' . $value . '</v></c>';
    }
    $str = function_exists('csv_safe_cell') ? csv_safe_cell($value) : (string)($value ?? '');
    if ($str === '') {
        return '<c r="' . $ref . '" s="' . $styleIdx . '"/>';
    }
    $escaped = xlsx_xml_escape($str);
    return '<c r="' . $ref . '" s="' . $styleIdx . '" t="inlineStr"><is><t xml:space="preserve">' . $escaped . '</t></is></c>';
}

/**
 * Build the stylesheet XML with DepEd Regional Office I formatting:
 *  0 = normal white body cell (wrapped, thin border)
 *  1 = zebra tinted body cell (#F6F8FC)
 *  2 = DepEd Royal Blue title banner (#1238A8, white bold 13pt)
 *  3 = subtitle / filter metadata strip (#EEF3FB, muted slate italic 9.5pt)
 *  4 = deep navy column header (#0F2A7A, white bold 10pt)
 *  5 = warm DepEd Sun Gold summary/totals footer (#FFF7DB, dark bold 10pt)
 */
function xlsx_styles_xml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5">'
        .   '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
        .   '<font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        .   '<font><i/><sz val="9.5"/><color rgb="FF334155"/><name val="Calibri"/></font>'
        .   '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        .   '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="6">'
        .   '<fill><patternFill patternType="none"/></fill>'
        .   '<fill><patternFill patternType="gray125"/></fill>'
        .   '<fill><patternFill patternType="solid"><fgColor rgb="FFF6F8FC"/><bgColor indexed="64"/></patternFill></fill>'
        .   '<fill><patternFill patternType="solid"><fgColor rgb="FF1238A8"/><bgColor indexed="64"/></patternFill></fill>'
        .   '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF3FB"/><bgColor indexed="64"/></patternFill></fill>'
        .   '<fill><patternFill patternType="solid"><fgColor rgb="FF0F2A7A"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="3">'
        .   '<border><left/><right/><top/><bottom/><diagonal/></border>'
        .   '<border>'
        .     '<left style="thin"><color rgb="FFD6DFEC"/></left>'
        .     '<right style="thin"><color rgb="FFD6DFEC"/></right>'
        .     '<top style="thin"><color rgb="FFD6DFEC"/></top>'
        .     '<bottom style="thin"><color rgb="FFD6DFEC"/></bottom>'
        .     '<diagonal/>'
        .   '</border>'
        .   '<border>'
        .     '<left style="thin"><color rgb="FFB6C7E8"/></left>'
        .     '<right style="thin"><color rgb="FFB6C7E8"/></right>'
        .     '<top style="medium"><color rgb="FF1238A8"/></top>'
        .     '<bottom style="medium"><color rgb="FF1238A8"/></bottom>'
        .     '<diagonal/>'
        .   '</border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="6">'
        .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        .   '<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        .   '<xf numFmtId="0" fontId="1" fillId="3" borderId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
        .   '<xf numFmtId="0" fontId="2" fillId="4" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1" wrapText="1"/></xf>'
        .   '<xf numFmtId="0" fontId="3" fillId="5" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        .   '<xf numFmtId="0" fontId="4" fillId="4" borderId="2" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';
}

/**
 * Build a worksheet XML string from a sheet descriptor:
 * [
 *   'title'    => 'APE Roster',
 *   'heading'  => 'DepEd Regional Office I — 2026 APE Compliance Roster',
 *   'subtitle' => 'Generated Dec 17, 2026 · Active personnel only · Confidential (RA 10173)',
 *   'headers'  => ['Employee ID', 'Full Name', ...],
 *   'rows'     => [['DEMO-0147', 'Mara Santos', ...], ...],
 *   'summary'  => ['TOTAL', '23 active personnel', ...], // optional
 * ]
 */
function xlsx_worksheet_xml(array $sheet): string
{
    $headers = array_values($sheet['headers'] ?? []);
    $rows = array_values($sheet['rows'] ?? []);
    $summary = array_values($sheet['summary'] ?? []);
    $heading = trim((string)($sheet['heading'] ?? ''));
    $subtitle = trim((string)($sheet['subtitle'] ?? ''));

    $colCount = max(1, count($headers));
    foreach ($rows as $r) {
        $colCount = max($colCount, count($r));
    }

    // Auto-estimate comfortable column widths based on header & content character lengths.
    $widths = array_fill(0, $colCount, 12.0);
    foreach ($headers as $cIdx => $hVal) {
        $widths[$cIdx] = max($widths[$cIdx], min(44.0, strlen((string)$hVal) + 5.0));
    }
    foreach ($rows as $r) {
        foreach (array_values($r) as $cIdx => $val) {
            if ($cIdx >= $colCount) {
                break;
            }
            $lines = explode("\n", (string)($val ?? ''));
            $maxLine = 0;
            foreach ($lines as $ln) {
                $len = function_exists('mb_strlen') ? mb_strlen($ln, 'UTF-8') : strlen($ln);
                if ($len > $maxLine) {
                    $maxLine = $len;
                }
            }
            $widths[$cIdx] = max($widths[$cIdx], min(46.0, $maxLine + 4.0));
        }
    }

    $lastCol = xlsx_col_letter($colCount);
    $merges = [];
    $rowXml = '';
    $rowNum = 1;

    if ($heading !== '') {
        $rowXml .= '<row r="' . $rowNum . '" ht="28" customHeight="1">'
            . xlsx_cell_xml('A' . $rowNum, $heading, 2, false);
        for ($c = 2; $c <= $colCount; $c++) {
            $rowXml .= '<c r="' . xlsx_col_letter($c) . $rowNum . '" s="2"/>';
        }
        $rowXml .= '</row>';
        if ($colCount > 1) {
            $merges[] = 'A' . $rowNum . ':' . $lastCol . $rowNum;
        }
        $rowNum++;
    }

    if ($subtitle !== '') {
        $rowXml .= '<row r="' . $rowNum . '" ht="21" customHeight="1">'
            . xlsx_cell_xml('A' . $rowNum, $subtitle, 3, false);
        for ($c = 2; $c <= $colCount; $c++) {
            $rowXml .= '<c r="' . xlsx_col_letter($c) . $rowNum . '" s="3"/>';
        }
        $rowXml .= '</row>';
        if ($colCount > 1) {
            $merges[] = 'A' . $rowNum . ':' . $lastCol . $rowNum;
        }
        $rowNum++;
    }

    $headerRowNum = $rowNum;
    if ($headers) {
        $rowXml .= '<row r="' . $rowNum . '" ht="24" customHeight="1">';
        foreach ($headers as $cIdx => $hVal) {
            $ref = xlsx_col_letter($cIdx + 1) . $rowNum;
            $rowXml .= xlsx_cell_xml($ref, (string)$hVal, 4, false);
        }
        $rowXml .= '</row>';
        $rowNum++;
    }

    foreach ($rows as $rIdx => $dataRow) {
        $style = ($rIdx % 2 === 1) ? 1 : 0;
        $vals = array_values($dataRow);
        $rowXml .= '<row r="' . $rowNum . '">';
        for ($cIdx = 0; $cIdx < $colCount; $cIdx++) {
            $ref = xlsx_col_letter($cIdx + 1) . $rowNum;
            $val = $vals[$cIdx] ?? '';
            $rowXml .= xlsx_cell_xml($ref, $val, $style, is_int($val) || is_float($val));
        }
        $rowXml .= '</row>';
        $rowNum++;
    }

    if ($summary) {
        $rowXml .= '<row r="' . $rowNum . '" ht="22" customHeight="1">';
        for ($cIdx = 0; $cIdx < $colCount; $cIdx++) {
            $ref = xlsx_col_letter($cIdx + 1) . $rowNum;
            $val = $summary[$cIdx] ?? '';
            $rowXml .= xlsx_cell_xml($ref, $val, 5, is_int($val) || is_float($val));
        }
        $rowXml .= '</row>';
        $rowNum++;
    }

    $lastDataRow = max($headerRowNum, $rowNum - 1);
    $colsXml = '<cols>';
    foreach ($widths as $cIdx => $w) {
        $n = $cIdx + 1;
        $colsXml .= '<col min="' . $n . '" max="' . $n . '" width="' . number_format($w, 1, '.', '') . '" customWidth="1"/>';
    }
    $colsXml .= '</cols>';

    $freezeXml = '<sheetViews><sheetView workbookViewId="0">'
        . '<pane ySplit="' . $headerRowNum . '" topLeftCell="A' . ($headerRowNum + 1) . '" activePane="bottomLeft" state="frozen"/>'
        . '</sheetView></sheetViews>';

    $autoFilterXml = $headers
        ? '<autoFilter ref="A' . $headerRowNum . ':' . $lastCol . $lastDataRow . '"/>'
        : '';

    $mergeXml = '';
    if ($merges) {
        $mergeXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $mRef) {
            $mergeXml .= '<mergeCell ref="' . $mRef . '"/>';
        }
        $mergeXml .= '</mergeCells>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $lastCol . $lastDataRow . '"/>'
        . $freezeXml
        . '<sheetFormatPr defaultRowHeight="19"/>'
        . $colsXml
        . '<sheetData>' . $rowXml . '</sheetData>'
        . $autoFilterXml
        . $mergeXml
        . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';
}

/**
 * Compile one or more sheets into a complete binary .xlsx ZIP archive string.
 * Throws RuntimeException if ZipArchive is unavailable or fails to assemble.
 */
function build_xlsx_binary(array $sheets): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PHP ZipArchive extension is required for Excel (.xlsx) export.');
    }
    if (!$sheets) {
        $sheets = [['title' => 'Export', 'headers' => ['Notice'], 'rows' => [['No records available.']]]];
    }

    $tmpPath = tempnam(sys_get_temp_dir(), 'deped_xlsx_');
    if ($tmpPath === false) {
        throw new RuntimeException('Unable to allocate temporary file for Excel export.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpPath, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
        @unlink($tmpPath);
        throw new RuntimeException('Unable to initialize Excel ZIP archive.');
    }

    $usedNames = [];
    $sheetOverrides = '';
    $wbSheetsXml = '';
    $wbRelsXml = '';

    foreach (array_values($sheets) as $idx => $sheet) {
        $n = $idx + 1;
        $baseName = xlsx_sheet_name((string)($sheet['title'] ?? ('Sheet ' . $n)), $n);
        $uniqueName = $baseName;
        $suffix = 2;
        while (isset($usedNames[strtolower($uniqueName)])) {
            $uniqueName = xlsx_sheet_name(substr($baseName, 0, 27) . ' ' . $suffix, $n);
            $suffix++;
        }
        $usedNames[strtolower($uniqueName)] = true;

        $zip->addFromString("xl/worksheets/sheet{$n}.xml", xlsx_worksheet_xml($sheet));
        $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wbSheetsXml .= '<sheet name="' . xlsx_xml_escape($uniqueName) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $wbRelsXml .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }

    $styleRelId = count($sheets) + 1;
    $wbRelsXml .= '<Relationship Id="rId' . $styleRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . $sheetOverrides
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '</Relationships>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $wbSheetsXml . '</sheets>'
        . '</workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $wbRelsXml
        . '</Relationships>';

    $isoNow = gmdate('Y-m-d\TH:i:s\Z');
    $coreProps = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:creator>DepEd Regional Office I Employee Health Portal</dc:creator>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $isoNow . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $isoNow . '</dcterms:modified>'
        . '</cp:coreProperties>';

    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/styles.xml', xlsx_styles_xml());
    $zip->addFromString('docProps/core.xml', $coreProps);
    $zip->close();

    $binary = file_get_contents($tmpPath);
    @unlink($tmpPath);
    if ($binary === false || $binary === '') {
        throw new RuntimeException('Failed to read generated Excel workbook.');
    }
    return $binary;
}

/** Stream a styled native Microsoft Excel (.xlsx) download with secure headers. */
function deliver_xlsx(string $filename, array $sheets): never
{
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'export.xlsx';
    if (!str_ends_with(strtolower($safeName), '.xlsx')) {
        $safeName .= '.xlsx';
    }
    $binary = build_xlsx_binary($sheets);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('Content-Length: ' . strlen($binary));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo $binary;
    exit;
}
