"""Local laboratory report extraction service (default: http://127.0.0.1:8765).

Endpoints:
- GET  /health  -> {"status": "ready", "image_engine": <cli arg>, "active_image_engine": <resolved>}
- POST /extract -> raw PDF/JPG/PNG body with matching Content-Type header.
                   Returns JSON {"fields", "results", "warnings", "engine", "document_check",
                   optional "preview_png"}. X-Document-Type selects attachment handling.
                   Returns HTTP 422 with {"message", "retry": true} when the scan is blurry, blank,
                   corrupted, encrypted, or exceeds MAX_PDF_PAGES so PHP prompts the user to retake.

Image OCR engines (selected via --engine auto|paddle|rapidocr|tesseract):
- auto (default): PaddleOCR -> RapidOCR (PP-OCRv4 ONNX) -> Tesseract.
- RapidOCR runs the same pretrained PP-OCRv4 neural models locally via ONNX CPU without needing
  to train a custom dataset, and handles low-resolution phone photos and shaded hospital headers
  far more reliably than Tesseract alone.

Troubleshooting:
- Check http://127.0.0.1:8765/health to confirm which active_image_engine is running.
- If a date is left blank with a warning, check parse_date() (ambiguous MM/DD vs DD/MM dates are
  intentionally left blank for nurse/doctor review).
- If a multi-year/comparative matrix is left blank with a warning, see is_multi_visit_matrix():
  the parser intentionally avoids guessing which historical column belongs to the current report.
- Checkbox/narrative reports (e.g. Pap smear / Bethesda cytology, X-ray, ECG) intentionally open
  in Manual review / Attachment review rather than fabricating tabular rows.
"""

import argparse
from base64 import b64encode
from csv import DictReader, QUOTE_NONE
from difflib import SequenceMatcher
import hmac
import json
import os
import re
import shutil
import subprocess
import sys
import threading
from contextlib import closing
from datetime import datetime
from functools import lru_cache
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from importlib.util import find_spec
from io import BytesIO, StringIO
from pathlib import Path
from statistics import median
from tempfile import TemporaryDirectory


# Hard limits mirrored by PHP (app/scans.php) and client-side JS (public/assets/app.js).
MAX_BYTES = 8 * 1024 * 1024
MAX_PDF_PAGES = 5
MIME_EXTENSIONS = {"application/pdf": ".pdf", "image/jpeg": ".jpg", "image/png": ".png"}

# Supported lab test names matched at the start of a row/column (longest-first so e.g.
# "fasting blood glucose" matches before "glucose"). Add new local hospital lab aliases here.
TESTS = (
    "fasting blood glucose", "fasting blood sugar", "fasting glucose", "random blood sugar",
    "total cholesterol", "HDL cholesterol", "LDL cholesterol", "VLDL cholesterol", "triglycerides",
    "white blood cell count", "red blood cell count", "platelet count",
    "white blood cells", "white blood cell", "red blood cells", "red blood cell",
    "WBC count", "RBC count",
    "hemoglobin", "hematocrit", "platelets", "platelet",
    "neutrophils", "neutrophil", "segmenters", "lymphocytes", "lymphocyte",
    "monocytes", "monocyte", "eosinophils", "eosinophil", "basophils", "basophil",
    "RDW", "MPV", "ESR",
    "serum creatinine", "creatinine", "blood uric acid", "uric acid", "blood urea nitrogen", "BUN",
    "total bilirubin", "direct bilirubin", "indirect bilirubin", "total protein", "albumin", "globulin",
    "alkaline phosphatase", "ALP", "SGPT/ALT", "SGOT/AST", "SGPT", "SGOT", "ALT", "AST",
    "sodium", "potassium", "chloride", "glucose", "WBC", "RBC", "FBS", "FBG", "RBS",
    "HGB", "HCT", "MCV", "MCH", "MCHC", "PLT", "TC", "TG", "HDL-C", "LDL-C", "HDL", "LDL", "VLDL",
    "CREA", "BUA", "HbA1c", "TSH", "FT4", "FT3", "PSA",
    "urine - WBC", "urine - RBC", "urine - protein", "urine - glucose", "urine - nitrite", "urine - blood",
    "urine-WBC", "urine-RBC", "urine-protein", "urine-glucose", "urine-nitrite", "urine-blood",
    "urine WBC", "urine RBC", "urine protein", "urine glucose", "urine nitrite", "urine blood",
    "pus cells", "specific gravity", "sp. gravity", "sp gravity", "spgravity",
    "color", "colour", "appearance", "transparency", "pH",
    "protein", "ketones", "ketone", "nitrite", "blood", "leukocyte esterase", "urobilinogen", "bilirubin",
    "epithelial cells", "bacteria", "mucus threads", "mucus thread", "casts", "cast", "crystals",
    "reaction", "leucocytes", "leukocytes",
    "amorphous urates/phosphates", "amorphous urates", "amorphous urate",
    "amorphous phosphates", "amorphous phosphate", "yeast cells", "calcium oxalate",
    "AFP", "CEA", "CA 125", "CA 19-9",
)
# Numeric tests that are legitimately dimensionless (should not trigger a "missing unit" warning).
UNITLESS_NUMERIC_TESTS = {
    "specific gravity", "sp. gravity", "sp gravity", "spgravity", "ph",
    "hematocrit", "segmenters", "neutrophil", "neutrophils", "lymphocyte", "lymphocytes",
    "monocyte", "monocytes", "eosinophil", "eosinophils", "basophil", "basophils",
}

# Standard parenthesized clinical codes printed on Philippine urinalysis/chemistry sheets.
PAREN_CODE_MAP = {
    "SG": "Specific Gravity",
    "PRO": "Protein",
    "GLU": "Glucose",
    "LEU": "Leukocytes",
    "NIT": "Nitrite",
    "NT": "Nitrite",
    "BLO": "Blood",
    "URO": "Urobilinogen",
    "KET": "Ketone",
    "BIL": "Bilirubin",
    "FBS": "Fasting Blood Sugar",
    "ALT": "SGPT/ALT",
    "AST": "SGOT/AST",
    "BUN": "Blood Urea Nitrogen",
    "BUA": "Blood Uric Acid",
    "CREA": "Creatinine",
}

# Canonical display names used only when fuzzy OCR matching recovers a garbled label.
CANONICAL_DISPLAY = {
    test.lower(): (
        test if any(ch.isupper() for ch in test) else test.title()
    )
    for test in TESTS
}
CANONICAL_DISPLAY.update({
    "ph": "pH",
    "spgravity": "Specific Gravity",
    "sp. gravity": "Specific Gravity",
    "sp gravity": "Specific Gravity",
    "sgpt/alt": "SGPT/ALT",
    "sgot/ast": "SGOT/AST",
    "blood urea nitrogen": "Blood Urea Nitrogen",
    "blood uric acid": "Blood Uric Acid",
    "fasting blood sugar": "Fasting Blood Sugar",
    "fasting blood glucose": "Fasting Blood Glucose",
    "amorphous urates/phosphates": "Amorphous Urates/Phosphates",
})
COMPACT_TEST_INDEX = [
    (re.sub(r"[^a-z0-9]", "", test.lower()), test, CANONICAL_DISPLAY[test.lower()])
    for test in sorted(TESTS, key=len, reverse=True)
]
# Lines that are clearly administrative/footer metadata and must never be fuzzy-matched as test rows.
NON_TEST_LINE = re.compile(
    r"^(?:patient|employee|company|branch|branches|remarks?|note|print|license|licens|medical\s*tech|"
    r"patholog|physician|gender|sex|age|date|dato|control|specimen|performed|room|hmo|charge|"
    r"examination|nothing\s*follow|macroscopic|microscopic|chemical|differential|blood\s*ind|"
    r"complete\s*blood|clinical\s*lab|hospital|medisense|www\.|filter\s+by|result\s+date)",
    re.IGNORECASE,
)

LABELS = "|".join(re.escape(test) for test in sorted(TESTS, key=len, reverse=True))
# Regex components for structured lab lines:
# - PAREN_ALIAS allows labels like "Fasting Blood Sugar (FBS)" or "Specific Gravity (SG)"
# - NUM_VALUE preserves printed inequality signs (<, >, <=, >=, ≤, ≥), commas, and decimals,
#   and uses a negative lookahead so ISO dates like 2026-11-20 are never misread as "2026".
# - REF_RANGE matches an optional reference-range column sitting between value and unit
#   (including M:/F: sex-stratified ranges printed on Medisense & hospital sheets).
# - UNIT_TOKEN accepts common clinical units + unambiguous OCR spelling variants (normalized later).
PAREN_ALIAS = r"(?:\s*\([A-Za-z0-9/\- ]{1,16}\))?"
NUM_VALUE = r"(?:(?:<=|>=|[<>≤≥])\s*)?[+-]?(?:\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:[.,]\d+)?)(?![\d.,+]|[-/]\d{2}[-/]\d{2})"
FLAG_TOKEN = r"(?:High|Low|[HL*]|(?:\([HL]\)))"
REF_RANGE = (
    r"(?:\(?\s*(?:[MF]\s*[:;]?\s*)?"
    r"(?:(?:<=|>=|[<>≤≥])\s*\d+(?:[.,]\d+)?|\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?)\s*\)?)"
)
UNIT_TOKEN = (
    r"(?:%|"
    r"(?:mg|mmol|mmo|g|ng|pg|[µμu]g|[µμu]mol|[µμu]mo|mEq|meq|mIU|miu|[µμu]IU|uIU|u|iu|1u)\s*[/lI|V]?\s*(?:dl|ml|l)|"
    r"(?:mg|mmol|mmo|[µμu]mol|[µμu]mo)(?:/?d?l)?|"
    r"mm\s*/\s*(?:hr|h)|"
    r"(?:[x×]\s*10\^?\s*[0-9]+|10\^?\s*[0-9]+|cells|[KM])?\s*/?\s*(?:[µμu]l|l|mm3|cumm|hpf|lpf)|"
    r"fl|pg)"
)
STRICT_UNIT_TOKEN = (
    r"(?:%|"
    r"(?:mg|mmol|g|ng|pg|[µμu]g|[µμu]mol|mEq|meq|mIU|miu|[µμu]IU|uIU|u|iu)\s*/\s*(?:dl|ml|l)|"
    r"mm\s*/\s*(?:hr|h)|"
    r"(?:[x×]\s*10\^[0-9]+|10\^[0-9]+|cells|[KM])?\s*/\s*(?:[µμu]l|l|mm3|cumm|hpf|lpf)|"
    r"fl|pg)"
)

# Standalone label line used to merge split table rows (test name on line N, value on line N+1).
STANDALONE_LABEL = re.compile(rf"^((?:{LABELS}){PAREN_ALIAS})\s*:?$", re.IGNORECASE)
CONTINUATION_VALUE = re.compile(
    rf"^(?:{PAREN_ALIAS}\s+)?(?:{NUM_VALUE}|\d+\s*[-–]\s*\d+\s*/[hHlL][pP][fF]|"
    r"(?:not detected|none seen|non-reactive|nonreactive|reactive|abnormal|normal|negative|positive|trace|rare|few|moderate|many)\b)",
    re.IGNORECASE,
)

# Match a single test entry at the start of a line or right-hand table column.
# Keep printed metadata whether the unit precedes or follows the reference column (including attached units like "120-160g/L").
RESULT = re.compile(
    rf"^((?:{LABELS}){PAREN_ALIAS})(?![A-Za-z0-9])(?:\s*[:|]\s*|\s+)"
    rf"({NUM_VALUE})"
    rf"(?:"
    rf"(?:\s*\|\s*|\s+)?(?:(?P<flag_before_unit>{FLAG_TOKEN})\s+)?(?P<unit>{STRICT_UNIT_TOKEN})(?=$|\s|\|)"
    rf"|"
    rf"(?:\s*\|\s*|\s+)(?:(?P<flag_before_range>{FLAG_TOKEN})\s+)?(?P<reference>{REF_RANGE})(?:\s*\|\s*|\s*)(?P<unit_after_range>{UNIT_TOKEN})?(?=$|\s|\|)"
    rf")?",
    re.IGNORECASE,
)
RANGE_HPF = re.compile(
    rf"^((?:{LABELS}){PAREN_ALIAS})(?![A-Za-z0-9])(?:\s*[:|]\s*|\s+)"
    r"(\d+\s*[-–]\s*\d+)\s*(/[hHlL][pP][fF])(?=$|\s|\|)",
    re.IGNORECASE,
)
QUALITATIVE = re.compile(
    rf"^((?:{LABELS}){PAREN_ALIAS})(?![A-Za-z0-9])(?:\s*[:|]\s*|\s+)"
    r"(not detected|none seen|none|non-reactive|nonreactive|reactive|abnormal|normal|negative|positive|trace|rare|few|moderate|many|"
    r"\+{1,4}|[1-4]\+|(?:light |dark |pale )?yellow|amber|straw|clear|(?:slightly\s*)?turbid|cloudy|hazy|acidic(?:\s*pH\s*\d+(?:[.,]\d+)?)?|alkaline)"
    r"(?=$|\s|\||\(|,)",
    re.IGNORECASE,
)
UNIT = re.compile(rf"^{STRICT_UNIT_TOKEN}$", re.IGNORECASE)
TEST_START = re.compile(rf"^((?:{LABELS}){PAREN_ALIAS})(?![A-Za-z0-9])", re.IGNORECASE)
URINE_COLUMN_GAP = re.compile(
    rf"(?:\s{{2,}}[|¦]?\s*|\s*[|¦]\s*)(?=(?:{LABELS})\s*:|(?:crystals|microscopic)\s+results?\b)",
    re.IGNORECASE,
)
URINE_HEADING = re.compile(
    r"(?:^\s*[|¦]?\s*(?:urinalysis|urine\s+analys[ie]s)(?:\s+(?:results?|r[eb]ports?))?\s*[|¦]?\s*$|"
    r"\burinalysis\s+result\b)",
    re.IGNORECASE | re.MULTILINE,
)
LAB_HEADER_DATE = re.compile(
    r"(?:^\s*|\bage\s*[:;]?\s*\d{1,3}\s+|\bperformed\s*[:;]?\s*|\bd[ae][tl][eo]\s*[:;.]?\s*)"
    r"(?:d[ae][tl][eo]\s*[:;.]?\s*)?"
    r"(\d{1,2}[- ]?[a-z]{2,9}[- ]?\d{2,4}|\d{1,4}[-/]\d{1,2}[-/]?\d{2,4})\b",
    re.IGNORECASE | re.MULTILINE,
)
LEADING_DATE_ROW = re.compile(r"^\s*(\d{2}/\d{2}/\d{4})\s+(.+)$")

CHEMISTRY_SI = re.compile(r"\bS\s*[.,]?\s*[I1l]\s*[.,]?\s*U?N[I1]?T", re.IGNORECASE)
CHEMISTRY_CONVENTIONAL = re.compile(r"\b(?:CONVENTIONAL|CONV\.?)\b", re.IGNORECASE)
CHEMISTRY_NORMAL = re.compile(r"\b(?:NORMAL|REFERENCE)\s*(?:VALUES?|RANGES?)\b", re.IGNORECASE)
CHEMISTRY_TITLE = re.compile(r"^\s*(?:clinical\s+)?chemistry\s*(?:results?|report)\s*$", re.IGNORECASE | re.MULTILINE)
CHEMISTRY_REFERENCE = re.compile(
    r"(?<!\S)(?:[MF]?\s*[:;]\s*)?"
    r"(?:[<>≤≥]=?\s*\d+(?:[.,]\d+)?|\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?)"
    r"(?:[ \t]*(?P<unit>(?:mg\s*[/lI|]?d[lL1]|mgd[lL]|mmol\s*/?\s*l|mmo[/V]?[lL]?|[µμu]mol\s*/?\s*l|[µμu]mo[lL]?|"
    r"mIU\s*/\s*L|[µμu]?IU\s*/\s*L|IU/?L?|1U/?L?|U/?L|%)(?:\b|(?=\.|\s|$))))?(?=\.?\s|\.?$)",
    re.IGNORECASE,
)
CHEMISTRY_MEASURED = re.compile(
    rf"^(?P<measured>{NUM_VALUE})(?:\s+(?P<flag>{FLAG_TOKEN}))?$", re.IGNORECASE
)
PANEL_HEADERS = {
    "Chemistry": r"(?:clinical\s+|blood\s+)?chemistry",
    "Hematology": r"h[ae]m?at[oc]l[oc]gy|h[ae]natology|complete\s*blood\s*count(?:\s*\(cbc\))?|cbc",
    "Urinalysis": r"urinalysis|urine\s*(?:analys[ie]s|examination)|routine\s*urine",
    "Endocrinology/Tumor Markers": r"endocrinology(?:\s*/\s*tumou?r\s*markers)?|tumou?r\s*markers|immunology|thyroid\s*profile",
}
PANEL_TESTS = {
    "Hematology": {
        "white blood cell count", "red blood cell count", "platelet count",
        "white blood cells", "white blood cell", "red blood cells", "red blood cell",
        "wbc count", "rbc count", "hemoglobin", "hematocrit", "platelets", "platelet",
        "neutrophils", "neutrophil", "segmenters", "lymphocytes", "lymphocyte",
        "monocytes", "monocyte", "eosinophils", "eosinophil", "basophils", "basophil",
        "rdw", "mpv", "esr", "wbc", "rbc", "hgb", "hct", "mcv", "mch", "mchc", "plt",
    },
    "Urinalysis": set(t.lower() for t in TESTS[TESTS.index("urine - WBC"):TESTS.index("AFP")]),
    "Endocrinology/Tumor Markers": set("tsh ft4 ft3 psa afp cea".split()) | {"ca 125", "ca 19-9"},
}
RECEIPT = re.compile(
    r"\b(?:official (?:payment )?receipt|sales invoice|payment receipt|proof of payment|"
    r"cashier|amount (?:paid|due|tendered)|grand total|transaction receipt|unit price)\b", re.IGNORECASE
)
UNRELATED_DOCUMENT = re.compile(
    r"^\s*(?:curriculum vitae|purchase order|bank statement|boarding pass|billing statement)\s*$",
    re.IGNORECASE | re.MULTILINE,
)
REPORT_CONTEXT = re.compile(
    r"(?:\b(?:laboratory\s*(?:test\s*)?(?:report|results?)|diagnostic\s*(?:report|center|clinic)|chemistry|"
    r"h[ae]m?at[oc]l[oc]gy|h[ae]natology|complete\s*blood\s*count|urine\s*analys[ie]s|"
    r"normal\s*(?:values?|ranges?)|reference\s*(?:values?|ranges?|intervals?)|specimen|"
    r"endocrinology|tumou?r\s*markers)\b|urinalysis)", re.IGNORECASE
)

# Trailing noise between column 1 and column 2 of a side-by-side table (e.g., flags/ref-ranges/pipes).
COL_GAP = re.compile(rf"^(?:\s*\|\s*|\s+)(?:(?:{FLAG_TOKEN}|{REF_RANGE})(?:\s*\|\s*|\s+))*", re.IGNORECASE)
# Guard against multi-year / multi-visit historical summary matrices (e.g. "Analyte 2024 2025 2026").
MULTI_YEAR_HEADER = re.compile(r"\b(?:19|20)\d{2}\b.*\b(?:19|20)\d{2}\b")
MULTI_BARE_NUMS = re.compile(rf"^((?:{LABELS}){PAREN_ALIAS})(?![A-Za-z0-9])\s+(?:\d+(?:\.\d+)?\s+){{2,}}\d+(?:\.\d+)?\s*$", re.IGNORECASE)

# Header fields extracted from report top blocks. Non-clinical boundary labels like Date of Birth
# are split out and ignored so they never contaminate patient name or overwrite report_date.
FIELDS = (
    ("laboratory", r"(?:laboratory|lab\s*name|diagnostic\s*center|medical\s*center|facility|hospital)"),
    ("employee_no", r"(?:employee\s*id|employee\s*no\.?|employee\s*ref\.?|patient\s*id|pat(?:ient|lert|t)?\s*no\.?|hospital\s*no\.?)"),
    ("name", r"(?:pat(?:ient|ent|ient's)\s*name|employee\s*name|patient)"),
    ("report_no", r"(?:report\s*number|report\s*no\.?|report\s*id|lab(?:oratory)?\s*(?:no\.?|number|id)|accession\s*(?:no\.?|number|#)|x[\-\s]?ray\s*no\.?|(?:reference|cont(?:r?o?l?|al|o)|exam(?:ination)?|charge\s*slip|specimen)\s*(?:no\.?|num(?:b[ea]r|er)|nn\.?))"),
    ("collected_on", r"(?:collection\s*date|date\s*collected|test\s*date|specimen\s*date|date\s*taken|exam(?:ination)?\s*date|perfo+rmed)"),
    ("report_date", r"(?:report\s*date|date\s*reported|result\s*date|date\s*released|release\s*date|date\s*printed|d[ae][tl][eo])"),
    ("_ignore_dob", r"(?:date\s*of\s*birth|birth\s*date|dob|age\s*/\s*sex|sex|g[ae]nd[eo]r|ag[ea]|comp[ae]ny|room\s*no\.?|hmo|physician|civil\s*status)"),
)
ALL_FIELD_LABELS = "|".join(pattern for _, pattern in FIELDS)
FIELD_SPLIT = re.compile(rf"(?=(?:^|\s+|\s*\|\s*)(?:{ALL_FIELD_LABELS})(?:\s*[:|.]|\s+(?=[A-Z0-9\-]{{4,}})|(?=[A-Z]{{4,}})))", re.IGNORECASE)
FACILITY_BANNER = re.compile(r"\b(?:laboratory|labor\.?tory|medisense|diagnostic|medical center|imaging center|hospital|clinic)\b", re.IGNORECASE)
SUBTITLE_SKIP = re.compile(r"\b(?:report|chemistry|hematology|urinalysis|fictional|synthetic|summary)\b", re.IGNORECASE)


# --- 1. Value, Unit, Test-Name Normalization & Date Parsing ---


def normalize_numeric_str(value):
    """Fix OCR comma-for-decimal (e.g. '9,63' -> '9.63') without altering thousands commas ('1,250')."""
    text = value.strip()
    if re.fullmatch(r"(?:(?:<=|>=|[<>≤≥])\s*)?[+-]?\d+,\d{1,2}", text):
        return text.replace(",", ".")
    return text


def normalize_ocr_unit(raw_unit, test_name="", reference=""):
    """Normalize unambiguous OCR typos in clinical units while discarding garbled non-unit tokens."""
    u = raw_unit.strip().rstrip(".,;")
    if not u:
        return ""
    if UNIT.fullmatch(u):
        # Preserve already-valid printed units cleanly.
        return re.sub(r"\s+", " ", u)

    compact = re.sub(r"\s+", "", u).lower()
    t_low = test_name.lower()

    if compact in {"%", "percent"}:
        return "%"
    if re.fullmatch(r"mg[/il1|]?d[l1]", compact) or compact in {"mgdl", "mg/d"}:
        return "mg/dL"
    if re.fullmatch(r"mmo[l1]?[/v|]?[l1]?", compact) or compact in {"mmo", "mmol", "mmo/l", "mmovl"}:
        return "mmol/L"
    if re.fullmatch(r"[µμu]mo[l1ti]*[/|]?[l1]?", compact) or compact in {"umo", "umol", "umol/l"}:
        return "umol/L"
    if compact in {"gl", "g/l", "g.l"} or (compact == "9/l" and any(k in t_low for k in ("hemoglobin", "mchc", "protein", "albumin"))):
        return "g/L"
    if compact in {"iul", "iu/l", "1u/l", "1u/", "iu/"}:
        return "IU/L"
    if compact in {"ul", "u/l"}:
        return "U/L"
    if compact in {"fl", "f/l"}:
        return "fL"
    if compact == "pg" or (compact == "pa" and "mch" in t_low and "mchc" not in t_low):
        return "pg"
    if re.fullmatch(r"[x×]?10\^?12/?l", compact):
        return "x10^12/L"
    if re.fullmatch(r"[x×]?10\^?[89]/?l", compact):
        # Note: 'x10^8/L' on CBC WBC/Platelet is a classic low-res OCR confusion for 'x10^9/L'.
        if "8" in compact and not any(k in t_low for k in ("wbc", "white blood", "platelet", "plt")):
            return ""
        return "x10^9/L"
    if compact in {"/hpf", "hpf"}:
        return "/HPF"
    if compact in {"/lpf", "lpf"}:
        return "/LPF"
    return ""


# Review reason labels distinguishing OCR character confidence from parser/column uncertainty.
REASON_UNCERTAIN_CHARS = "Uncertain characters"
REASON_APPROX_TEST_NAME = "Test name matched approximately"
REASON_UNCLEAR_COLUMN = "Column association unclear"

# Explicit closed/sex-prefixed range pattern used to prevent reference intervals from filling a blank Result cell
# while still permitting censored measured results like "<100", "<0.10", or ">=2.80".
CLOSED_OR_SEX_RANGE = re.compile(
    r"^\(?\s*(?:[MF]\s*[:;]?\s*(?:(?:<=|>=|[<>≤≥])\s*\d+(?:[.,]\d+)?|\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?)"
    r"|\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?)\s*\)?$",
    re.IGNORECASE,
)


def add_review_reason(row, reason):
    """Attach a unique human-readable review reason to a parsed result row."""
    reasons = row.setdefault("review_reasons", [])
    if reason and reason not in reasons:
        reasons.append(reason)


def fuzzy_match_test_prefix(line, panel=""):
    """Recover a canonical clinical test name at the start of a noisy OCR row without guessing values.

    Only inspects the leading label cell (before 2+ spaces, '|', ':', or a numeric/qualitative token).
    Returns (canonical_test_name, remainder_of_line, is_approximate) or None if no confident clinical test matches.
    """
    stripped = line.lstrip()
    if not stripped or NON_TEST_LINE.match(stripped):
        return None
    if exact := TEST_START.match(stripped):
        name = exact[1].strip()
        after_exact = stripped[exact.end():]
        # Avoid short-prefix hijacking (e.g., urinalysis "BLOOD" stealing "BLOOD URICACID" or "BLOOD UREA"):
        # if another alphabetic word immediately follows a single space before the column gap, fall through to fuzzy match.
        continues_label = bool(re.match(r"^[ \t][A-Za-z]{3,}(?![A-Za-z0-9]*\d)", after_exact)) and not re.match(
            r"^[ \t](?:NEGATIVE|POSITIVE|TRACE|RARE|FEW|MODERATE|MANY|NORMAL|ABNORMAL|YELLOW|CLEAR|TURBID|HAZY|NONE|NOT|REACTIVE|NONREACTIVE|NON-REACTIVE|ACIDIC|ALKALINE|HIGH|LOW)\b",
            after_exact,
            re.IGNORECASE,
        )
        if not continues_label:
            # Normalize hyphen-glued urinalysis names ("Urine-Protein" -> "Urine - Protein") when exact-matched.
            if re.match(r"^urine-[a-z]", name, re.IGNORECASE):
                name = re.sub(r"^(urine)-", r"\1 - ", name, flags=re.IGNORECASE)
            return name, after_exact, False

    # Split off the candidate label cell before the first wide gap (2+ spaces), pipe, or value token.
    cell_match = re.match(r"^([A-Za-z][A-Za-z0-9 ./()\-]{1,36}?)(?=\s{2,}|\s*[|¦:]|\s+(?:[<>≤≥]?\d|\+{1,4}|[1-4]\+|NEGATIVE|POSITIVE|TRACE|RARE|FEW|MODERATE|MANY|NORMAL|YELLOW|HAZY|CLEAR|TURBID|SLIGHTLY|ACIDIC|NONE)\b|$)", stripped, re.IGNORECASE)
    if not cell_match:
        return None
    candidate = cell_match[1].strip(" .:-")
    rest = stripped[cell_match.end():]
    if not candidate or len(candidate) < 2:
        return None

    # 1. Exact match on a known parenthesized clinical code like "Letkocyfes (LEU)" -> "Leukocytes (LEU)".
    paren = re.search(r"\(([A-Za-z]{2,5})\)$", candidate)
    if paren:
        code = paren[1].upper()
        if code in PAREN_CODE_MAP:
            return f"{PAREN_CODE_MAP[code]} ({code})", rest, True

    # Strip any trailing parenthesized abbreviation before comparing base text.
    base_candidate = re.sub(r"\s*\([^)]*\)$", "", candidate).strip()
    compact_cand = re.sub(r"[^a-z0-9]", "", base_candidate.lower())
    if not compact_cand:
        return None

    # Panel-specific 3-letter CBC OCR confusions (NCV -> MCV, MGH -> MCH).
    if panel == "Hematology":
        if compact_cand == "ncv":
            return "MCV", rest, True
        if compact_cand == "mgh":
            return "MCH", rest, True

    # 2. Exact spaceless match (e.g. "FASTINGBLOOD SUGAR" -> "Fasting Blood Sugar", "BLOOD URICACID").
    for compact_known, _, display in COMPACT_TEST_INDEX:
        if compact_cand == compact_known:
            return display, rest, True

    # Common OCR glyph confusions on CBC & Chemistry sheets.
    if compact_cand in {"sgftialt", "sgptialt", "sgptalt", "sgftalt", "sgpt1alt", "sgft1alt"}:
        return "SGPT/ALT", rest, True
    if compact_cand in {"sgotiast", "sgotast", "sgot1ast", "sg0tiast"}:
        return "SGOT/AST", rest, True
    if compact_cand in {"sloodureanitrogen", "bloodureanitrogen", "bioodureanitrogen"}:
        return "Blood Urea Nitrogen", rest, True
    if compact_cand in {"blooduricacid", "slooduricacid", "biooduricacid", "uricacid"}:
        return "Blood Uric Acid", rest, True
    if compact_cand in {"hemalooit", "hematooit", "hematorit", "hematoerit"}:
        return "Hematocrit", rest, True
    if compact_cand in {"nourtrophii", "neutrophii", "neutrophl", "neutrophli"}:
        return "Neutrophil", rest, True
    if compact_cand in {"monacyle", "monocyie", "monocyto"}:
        return "Monocyte", rest, True
    if compact_cand in {"redblooc", "redbloodc", "redbloodcel", "redbloodcolle", "redbloadcat"}:
        return "Red Blood Cell", rest, True
    if compact_cand in {"whltebloodcel", "whilebloodcells", "whitebloodcel", "vinitabtoodcat"}:
        return "White Blood Cell", rest, True
    if compact_cand in {"plalest", "plalelet", "plaleletcount"}:
        return ("Platelet Count" if "count" in compact_cand else "Platelet"), rest, True

    # 3. Careful SequenceMatcher fuzzy match for longer test names (>= 5 chars) to recover 1-2 char OCR noise.
    if len(compact_cand) < 5:
        return None
    best_score = 0.0
    best_display = ""
    for compact_known, _, display in COMPACT_TEST_INDEX:
        if len(compact_known) < 5:
            continue
        if abs(len(compact_known) - len(compact_cand)) > max(3, int(len(compact_known) * 0.35)):
            continue
        ratio = SequenceMatcher(None, compact_cand, compact_known).ratio()
        if ratio > best_score:
            best_score = ratio
            best_display = display
    min_ratio = 0.78 if len(compact_cand) >= 6 else 0.80
    if best_score >= min_ratio:
        return best_display, rest, True
    return None


def parse_date(value):
    """Parse unambiguous report dates to ISO YYYY-MM-DD.

    Returns (iso_date, is_uncertain). Numeric slash/dash dates where both day and month are <= 12
    and differ (e.g. 04/05/2026) return ("", True) so the date is left blank and flagged for review.
    """
    cleaned = re.sub(r"\s*\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AP]M)?$", "", value.strip(), flags=re.IGNORECASE)
    cleaned = re.sub(r"\s+", " ", cleaned)
    # Repair common 2-3 letter OCR month confusions sandwiched between day and year (e.g. "15-Od-24" -> "15 Oct 24").
    cleaned = re.sub(r"\b(\d{1,2})[- ](?:Od|0ct|Ocl|Octt)[- ](\d{2,4})\b", r"\1 Oct \2", cleaned, flags=re.IGNORECASE)
    cleaned = re.sub(r"\b(\d{1,2})[- ](?:N0v|Novv)[- ](\d{2,4})\b", r"\1 Nov \2", cleaned, flags=re.IGNORECASE)
    cleaned = re.sub(r"\b(\d{1,2})[- ](?:Dcc|Deo)[- ](\d{2,4})\b", r"\1 Dec \2", cleaned, flags=re.IGNORECASE)
    # Restore missing spaces in OCR dates like "15 Oct2024" -> "15 Oct 2024" or "01/142026" -> "01/14/2026".
    cleaned = re.sub(r"\b(\d{1,2})[- ]?([A-Za-z]{3,9})[- ]?(\d{2,4})\b", r"\1 \2 \3", cleaned)
    cleaned = re.sub(r"^(\d{2})/(\d{2})(\d{4})$", r"\1/\2/\3", cleaned)
    for fmt in (
        "%Y-%m-%d", "%Y/%m/%d", "%d %b %Y", "%d %B %Y", "%d %b %y", "%d %B %y",
        "%b %d, %Y", "%B %d, %Y", "%b %d %Y", "%B %d %Y",
        "%d-%b-%Y", "%d-%B-%Y", "%d-%b-%y",
    ):
        try:
            parsed = datetime.strptime(cleaned, fmt).date()
            if 1900 <= parsed.year <= 2099:
                return parsed.isoformat(), False
        except ValueError:
            continue

    slash = re.fullmatch(r"(\d{1,2})[/-](\d{1,2})[/-](\d{4})", cleaned)
    if slash:
        first, second, year = map(int, slash.groups())
        if 1900 <= year <= 2099:
            if first > 12 and 1 <= second <= 12:
                try:
                    return datetime(year, second, first).date().isoformat(), False
                except ValueError:
                    return "", True
            if second > 12 and 1 <= first <= 12:
                try:
                    return datetime(year, first, second).date().isoformat(), False
                except ValueError:
                    return "", True
            if first == second and 1 <= first <= 12:
                try:
                    return datetime(year, first, second).date().isoformat(), False
                except ValueError:
                    return "", True
            if 1 <= first <= 12 and 1 <= second <= 12:
                return "", True
    return "", bool(cleaned)


def merge_split_rows(lines):
    """Rejoin unambiguous split table rows where the test label is alone on line i and its value starts line i+1."""
    merged = []
    idx = 0
    while idx < len(lines):
        current = lines[idx]
        if idx + 1 < len(lines) and STANDALONE_LABEL.fullmatch(current):
            nxt = lines[idx + 1]
            is_next_header = bool(re.match(rf"^(?:{ALL_FIELD_LABELS})\s*[:|]", nxt, re.IGNORECASE))
            is_next_label = bool(re.match(rf"^(?:{LABELS})(?![A-Za-z0-9])", nxt, re.IGNORECASE))
            if not is_next_header and not is_next_label and CONTINUATION_VALUE.match(nxt):
                merged.append(f"{current.rstrip(':').strip()} {nxt}")
                idx += 2
                continue
        merged.append(current)
        idx += 1
    return merged


def is_multi_visit_matrix(lines):
    """Detect comparative multi-year / multi-visit sheets where guessing one column would risk clinical error."""
    bare_multi_rows = sum(1 for line in lines if MULTI_BARE_NUMS.match(line))
    if bare_multi_rows >= 2:
        return True
    for line in lines:
        if ":" in line:
            continue
        years = {int(tok) for tok in line.split() if re.fullmatch(r"(?:199\d|20[0-3]\d)", tok)}
        if len(years) >= 3 or (len(years) >= 2 and bare_multi_rows >= 1):
            return True
    return False


def normalize_qualitative_value(test_name, raw_val):
    """Clean minor OCR spacing glitches in qualitative clinical findings (e.g. SLIGHTLYTURBID -> SLIGHTLY TURBID)."""
    val = raw_val.strip()
    if re.fullmatch(r"slightly\s*turbid", val, re.IGNORECASE):
        return "SLIGHTLY TURBID" if val.isupper() else "Slightly turbid"
    if test_name.lower() == "ph":
        m = re.search(r"(\d+(?:[.,]\d+)?)", val)
        if m:
            return normalize_numeric_str(m[1])
    return val


def extract_rows_from_line(line, panel=""):
    """Extract one or more structured result rows from a single line (supports 2-column side-by-side layouts)."""
    found = []
    remaining = line.strip()
    for _ in range(3):
        if not remaining:
            break
        approx_matched = False
        # Recover garbled leading test names safely before applying structured value regexes.
        if not TEST_START.match(remaining):
            matched_prefix = fuzzy_match_test_prefix(remaining, panel=panel)
            if matched_prefix:
                canon_name, rest, approx_matched = matched_prefix
                remaining = canon_name + rest
        elif re.match(r"^urine-[a-z]", remaining, re.IGNORECASE):
            remaining = re.sub(r"^(urine)-", r"\1 - ", remaining, flags=re.IGNORECASE)

        if range_match := RANGE_HPF.match(remaining):
            row_item = {
                "test_name": range_match[1].strip(),
                "result_value": range_match[2].strip(),
                "unit": range_match[3].strip(),
            }
            if approx_matched:
                add_review_reason(row_item, REASON_APPROX_TEST_NAME)
            found.append(row_item)
            tail = remaining[range_match.end():]
        elif (match := RESULT.match(remaining)) and not re.match(r"\+|\s*[-–]\s*\d", remaining[match.end():]):
            test_name = match[1].strip()
            raw_unit = (match["unit"] or match["unit_after_range"] or "").strip()
            ref = (match["reference"] or "").strip()
            unit = normalize_ocr_unit(raw_unit, test_name=test_name, reference=ref)
            row_item = {
                "test_name": test_name,
                "result_value": normalize_numeric_str(match[2]),
                "unit": unit,
                "reference_range": ref,
                "remark": match["flag_before_unit"] or match["flag_before_range"] or "",
            }
            if approx_matched:
                add_review_reason(row_item, REASON_APPROX_TEST_NAME)
            found.append(row_item)
            tail = remaining[match.end():]
        elif qualitative := QUALITATIVE.match(remaining):
            test_name = qualitative[1].strip()
            row_item = {
                "test_name": test_name,
                "result_value": normalize_qualitative_value(test_name, qualitative[2]),
                "unit": "",
            }
            if approx_matched:
                add_review_reason(row_item, REASON_APPROX_TEST_NAME)
            found.append(row_item)
            tail = remaining[qualitative.end():]
        else:
            break

        gap = COL_GAP.match(tail)
        next_col = tail[gap.end():].strip() if gap else ""
        if next_col and re.match(rf"^(?:{LABELS})(?![A-Za-z0-9])", next_col, re.IGNORECASE):
            found[-1]["_tail"] = tail[:gap.end()]
            remaining = next_col
        else:
            found[-1]["_tail"] = tail
            break
    return found


def result_metadata(text):
    """Read printed reference and flag tokens from the remainder of a measurement row."""
    parts = text.strip(" |")
    flag = ""
    reference = ""
    if match := re.match(rf"^({FLAG_TOKEN})(?=$|\s|\|)", parts, re.IGNORECASE):
        flag = match[1]
        parts = parts[match.end():].strip(" |")
    if match := re.match(rf"^({REF_RANGE})(?=$|\s|\|)", parts):
        reference = match[1]
        parts = parts[match.end():].strip(" |")
    return {"reference_range": reference, "remark": " ".join(p for p in (flag, parts) if p)}


def urinalysis_rows(raw):
    """Keep the two side-by-side test/result pairs independent, including empty cells."""
    found = []
    for cell in URINE_COLUMN_GAP.split(raw.strip(" |¦")):
        cleaned = " ".join(cell.strip(" |¦").split())
        readings = extract_rows_from_line(cleaned, panel="Urinalysis")
        if not readings and (label := TEST_START.match(cleaned)) and cleaned[label.end():].lstrip().startswith(":"):
            readings = [{"test_name": label[1], "result_value": "", "unit": ""}]
        for reading in readings:
            if reading["test_name"].casefold() in {"specific gravity", "sp. gravity", "sp gravity", "spgravity"} and re.fullmatch(
                r"\d{4,}", reading["result_value"]
            ):
                reading["result_value"] = ""
        found.extend(readings)
    return found


# --- 2. Paired SI/Conventional Chemistry & Tabular Column Parsers ---


def paired_chemistry_header(lines):
    """Locate the two Result/Normal Values groups, including stacked SI and conventional labels."""
    chemistry_title = bool(CHEMISTRY_TITLE.search("\n".join(lines)))
    for index, line in enumerate(lines):
        if not CHEMISTRY_NORMAL.search(line):
            continue
        block = " ".join(lines[max(0, index - 1):index + 5])
        if (len(CHEMISTRY_NORMAL.findall(block)) == 2 and re.search(r"\bresults?\b", block, re.I)
                and (chemistry_title or CHEMISTRY_SI.search(block)) and CHEMISTRY_CONVENTIONAL.search(block)):
            return index
    return None


def _detect_paired_chem_bounds(lines, header):
    """Locate the 4 horizontal character-column cutpoints separating the 5 paired-chemistry columns:
    [0: Test] | [1: SI Result] | [2: SI Reference] | [3: Conv Result] | [4: Conv Reference].
    """
    hdr_block = lines[max(0, header - 1):min(len(lines), header + 4)]
    res_xs = []
    norm_xs = []
    for hline in hdr_block:
        for m in re.finditer(r"\bRESULTS?\b", hline, re.I):
            res_xs.append((m.start(), m.end()))
        for m in re.finditer(r"\b(?:NORMAL|REFERENCE)\s*(?:VALUES?|RANGES?)\b", hline, re.I):
            norm_xs.append((m.start(), m.end()))
    res_xs.sort()
    norm_xs.sort()
    if len(res_xs) >= 2 and len(norm_xs) >= 2:
        r1, r2 = res_xs[0], res_xs[-1]
        n1, n2 = norm_xs[0], norm_xs[-1]
        # Verify ordering: Test < SI Result < SI Norm < Conv Result < Conv Norm
        if r1[0] < n1[0] < r2[0] < n2[0]:
            b1 = max(14, r1[0] - 6)
            b2 = int((r1[1] + n1[0]) / 2)
            b3 = int((n1[1] + r2[0]) / 2)
            b4 = int((r2[1] + n2[0]) / 2)
            return (b1, b2, b3, b4)
    return None


def _clean_chem_ref_and_unit(raw_ref, test_name="", is_si=True):
    """Clean OCR typos in a chemistry reference cell and extract its canonical unit.

    Already-clean printed strings (e.g. 'M: 70 - 115 umol/L') are preserved verbatim.
    """
    text = re.sub(r"\s+", " ", (raw_ref or "").strip(" |¦"))
    if not text:
        return "", ""

    # Preserve already-clean references with valid units verbatim (keeps exact formatting in clean PDFs).
    clean_unit_m = re.search(r"(mmol/L|umol/L|mg/dL|IU/L|U/L|g/L|%)\s*$", text)
    if clean_unit_m and re.fullmatch(
        r"(?:[MF]:\s*)?(?:[<>≤≥]=?\s*\d+(?:\.\d+)?|\d+(?:\.\d+)?\s*[-–]\s*\d+(?:\.\d+)?)\s*(?:mmol/L|umol/L|mg/dL|IU/L|U/L|g/L|%)",
        text,
    ):
        return text, clean_unit_m.group(1)

    t_low = (test_name or "").lower()
    s = text.rstrip(".,;")
    # Fix OCR sex-prefix glitches: ":70-115" -> "M: 70-115", "Fr<31" -> "F: <31", "M45" -> "M: <45", "F<31" -> "F: <31"
    s = re.sub(r"^[:;]\s*(?=\d)", "M: ", s)
    s = re.sub(r"^Fr\s*([<>≤≥])", r"F: \1", s)
    s = re.sub(r"^([MF])\s*[:;]\s*", lambda m: m.group(1).upper() + ": ", s)
    s = re.sub(r"^([MF])\s*(?=[<>≤≥])", lambda m: m.group(1).upper() + ": ", s)
    s = re.sub(r"^([MF])(?=\d)", lambda m: m.group(1).upper() + ": <" if any(k in t_low for k in ("sgpt", "sgot", "alt", "ast")) else m.group(1).upper() + ": ", s)

    # Fix comma decimals inside numeric ranges (e.g. "F:>0,9mmoL" -> "F: >0.9mmoL")
    s = re.sub(r"(\d),(\d)", r"\1.\2", s)
    # Fix leading '<' OCR misreads on upper-bound references ("s1.7", "c150", "D.77")
    s = re.sub(r"^((?:[MF]:\s*)?)[sc](?=\d)", r"\1<", s)
    s = re.sub(r"^((?:[MF]:\s*)?)[DO]\.(\d)", r"\1<0.\2", s)

    # Identify and replace trailing OCR-garbled unit token cleanly (never steal trailing digit from e.g. '<31UL').
    unit_out = ""
    unit_tail_m = re.search(
        r"(?:(?<=[\s\d])(?:[a-zA-Zµμ/\\|][a-zA-Zµμ/\\|0-9]*)|(?<=[\s])1[uU][a-zA-Z/\\|]*)\s*$",
        s,
    )
    if unit_tail_m:
        raw_u = unit_tail_m.group(0).strip()
        body = s[:unit_tail_m.start()].rstrip()
        cu = re.sub(r"[^a-z0-9/µμ]", "", raw_u.lower())
        if re.fullmatch(r"mmo[l1]?[/v|]?[l1]?", cu) or cu in {"mmo", "mmol", "mmo/l", "mmovl", "mmov", "mmoll", "mmo/"}:
            unit_out = "mmol/L"
        elif re.fullmatch(r"[µμu]mo[l1]?[/|]?[l1]?", cu) or cu in {"umo", "umol", "umoll", "mo", "mol"}:
            unit_out = "umol/L" if ("creatin" in t_low or "u" in cu or "µ" in cu or "μ" in cu) else "mmol/L"
        elif re.fullmatch(r"mg[/il1|a]?d?[l1o]?", cu) or cu in {"mgd", "mgdl", "mgldl", "mgidl", "mgal", "mgio", "mg/", "md"}:
            unit_out = "mg/dL"
        elif cu in {"iul", "iu/l", "1ul", "1u/l", "1u/", "iu/", "iu", "1u"}:
            unit_out = "IU/L"
        elif cu in {"ul", "u/l", "uil", "/l"}:
            unit_out = "U/L"
        else:
            unit_out = normalize_ocr_unit(raw_u, test_name=test_name)
        if unit_out and body and re.search(r"\d$", body):
            s = f"{body} {unit_out}"

    # Fallback unit inference ONLY from unambiguous clinical chemistry column convention when unit got clipped on edge.
    if not unit_out and re.search(r"\d", s):
        if any(k in t_low for k in ("sgpt", "alt")):
            unit_out = "IU/L" if is_si else "U/L"
        elif any(k in t_low for k in ("sgot", "ast")):
            unit_out = "U/L"
        elif "creatin" in t_low:
            unit_out = "umol/L" if is_si else "mg/dL"
        elif any(k in t_low for k in ("sugar", "glucose", "cholesterol", "triglycerid", "hdl", "ldl", "vldl", "urea", "uric")):
            unit_out = "mmol/L" if is_si else "mg/dL"

    # Restore missing '<' on known upper-limit lipid/enzyme ranges if OCR clipped the symbol (e.g. "2.6 mmol/L" on LDL).
    if re.fullmatch(r"\d+(?:\.\d+)?(?:\s+\S+)?", s) and any(k in t_low for k in ("cholesterol", "triglycerid", "ldl", "vldl")):
        s = "<" + s

    return s.strip(), unit_out


def _slice_paired_chem_cells(raw_line, bounds):
    """Bucket horizontal text segments of a paired-chemistry row into the 5 columns using header cutpoints."""
    b1, b2, b3, b4 = bounds
    cols = [[], [], [], [], []]
    clean_raw = raw_line.replace("|", " ").replace("¦", " ")
    for m in re.finditer(r"\S+(?: \S+)*", clean_raw):
        seg = m.group(0).strip()
        if not seg:
            continue
        start_x = m.start()
        mid_x = (m.start() + m.end()) / 2.0
        # Determine natural column from midpoint, with start_x anchor for Col 0 test names.
        if start_x < b1 - 4 and re.search(r"[A-Za-z]{2,}", seg) and not re.match(r"^[MF]\s*[:;]", seg):
            col_idx = 0
        elif mid_x < b1:
            col_idx = 0
        elif mid_x < b2:
            col_idx = 1
        elif mid_x < b3:
            col_idx = 2
        elif mid_x < b4:
            col_idx = 3
        else:
            col_idx = 4

        # Disambiguate if a reference segment nudged slightly left into a Result column (or vice versa).
        is_pure_meas = bool(CHEMISTRY_MEASURED.fullmatch(seg))
        is_ref_like = bool(re.search(r"[-–<>≤≥]|[MF]\s*[:;]|mmo|umo|mg|iu|u/l|ul\b", seg, re.I)) and not is_pure_meas
        if col_idx == 1 and is_ref_like:
            col_idx = 2
        elif col_idx == 3 and is_ref_like:
            col_idx = 4
        elif col_idx == 2 and is_pure_meas and not cols[1]:
            col_idx = 1
        elif col_idx == 4 and is_pure_meas and not cols[3]:
            col_idx = 3
        cols[col_idx].append(seg)
    return [" ".join(c).strip() for c in cols]


def paired_chemistry_rows(lines, header):
    """Read test, SI result/reference and conventional result/reference cells in printed order.

    Uses column-aware 5-column slicing whenever the paired header cutpoints are available, cleanly
    handling both preceding-Male and following-Female split lines while never fabricating blank cells.
    """
    bounds = _detect_paired_chem_bounds(lines, header)
    if bounds is not None:
        results = []
        previous_pair = []
        pending_top = None  # Buffered preceding M: continuation line before the next test label

        def _make_pair(t_name, approx_flag, si_val_raw, si_ref_raw, conv_val_raw, conv_ref_raw):
            m_si = CHEMISTRY_MEASURED.fullmatch(si_val_raw.strip()) if si_val_raw else None
            m_cv = CHEMISTRY_MEASURED.fullmatch(conv_val_raw.strip()) if conv_val_raw else None
            si_ref, si_unit = _clean_chem_ref_and_unit(si_ref_raw, test_name=t_name, is_si=True)
            cv_ref, cv_unit = _clean_chem_ref_and_unit(conv_ref_raw, test_name=t_name, is_si=False)
            pair = [
                {
                    "test_name": t_name,
                    "result_value": normalize_numeric_str(m_si["measured"]) if m_si else "",
                    "unit": si_unit,
                    "reference_range": si_ref,
                    "remark": (m_si["flag"] or "") if m_si else "",
                    "panel": "Chemistry",
                },
                {
                    "test_name": t_name,
                    "result_value": normalize_numeric_str(m_cv["measured"]) if m_cv else "",
                    "unit": cv_unit,
                    "reference_range": cv_ref,
                    "remark": (m_cv["flag"] or "") if m_cv else "",
                    "panel": "Chemistry",
                },
            ]
            for row_item in pair:
                if approx_flag:
                    add_review_reason(row_item, REASON_APPROX_TEST_NAME)
                if not row_item["result_value"]:
                    add_review_reason(row_item, REASON_UNCLEAR_COLUMN)
            return pair

        for raw in lines[header + 1:]:
            stripped = raw.strip(" |¦")
            if not stripped:
                continue
            if re.match(r"^(?:remarks?\s*:?|omaric|[\W_]*n[o0c][tl]h?[ie]{1,2}n?g\s*f[o0e]l)", stripped, re.I):
                break
            if re.match(r"^(?:test\b|results?\b|normal\s*values?\b|\(?s\.?[i1l]|conventional\b|unit\b)", stripped, re.I):
                continue

            c_test, c_si_val, c_si_ref, c_cv_val, c_cv_ref = _slice_paired_chem_cells(raw, bounds)

            # Check if c_test matches a known Chemistry test label (exact or fuzzy)
            matched = fuzzy_match_test_prefix(c_test, panel="Chemistry") if c_test else None
            if matched and matched[1].strip():
                # Guard: ignore false short matches with leftover junk in c_test
                if len(matched[1].strip()) > 3:
                    matched = None

            if not matched:
                # Continuation line (no test label in Col 0): either Male-above-next-row OR Female/values-below-prev-row.
                if not any((c_si_val, c_si_ref, c_cv_val, c_cv_ref)):
                    continue
                looks_male = any(re.match(r"^(?:M\s*[:;]|\s*[:;]\s*\d|M\d)", x, re.I) for x in (c_si_ref, c_cv_ref) if x)
                looks_female = any(re.match(r"^(?:F\s*[:;]|Fr?\s*<)", x, re.I) for x in (c_si_ref, c_cv_ref) if x)

                if looks_male and not looks_female:
                    # Male reference row sitting immediately above the test label row!
                    pending_top = (c_si_val, c_si_ref, c_cv_val, c_cv_ref)
                    previous_pair = []
                    continue

                if previous_pair:
                    # Merge continuation values / Female references into previous_pair
                    t_name = previous_pair[0]["test_name"]
                    for idx, (v_raw, r_raw, is_si) in enumerate(((c_si_val, c_si_ref, True), (c_cv_val, c_cv_ref, False))):
                        row_item = previous_pair[idx]
                        if v_raw and not row_item["result_value"]:
                            m_v = CHEMISTRY_MEASURED.fullmatch(v_raw.strip())
                            if m_v:
                                row_item["result_value"] = normalize_numeric_str(m_v["measured"])
                                row_item["remark"] = row_item["remark"] or (m_v["flag"] or "")
                                if REASON_UNCLEAR_COLUMN in row_item.get("review_reasons", []):
                                    row_item["review_reasons"].remove(REASON_UNCLEAR_COLUMN)
                        if r_raw:
                            clean_r, u_r = _clean_chem_ref_and_unit(r_raw, test_name=t_name, is_si=is_si)
                            if clean_r:
                                if row_item["reference_range"] and clean_r not in row_item["reference_range"]:
                                    row_item["reference_range"] += " | " + clean_r
                                elif not row_item["reference_range"]:
                                    row_item["reference_range"] = clean_r
                            if u_r and not row_item["unit"]:
                                row_item["unit"] = u_r
                continue

            t_name = matched[0]
            approx_flag = bool(matched[2])
            si_v, si_r, cv_v, cv_r = c_si_val, c_si_ref, c_cv_val, c_cv_ref

            # Merge buffered preceding Male line (if present) BEFORE current row's Female reference / values.
            if pending_top is not None:
                top_si_v, top_si_r, top_cv_v, top_cv_r = pending_top
                pending_top = None
                si_v = si_v or top_si_v
                cv_v = cv_v or top_cv_v
                top_si_clean, top_si_u = _clean_chem_ref_and_unit(top_si_r, test_name=t_name, is_si=True)
                cur_si_clean, cur_si_u = _clean_chem_ref_and_unit(si_r, test_name=t_name, is_si=True)
                top_cv_clean, top_cv_u = _clean_chem_ref_and_unit(top_cv_r, test_name=t_name, is_si=False)
                cur_cv_clean, cur_cv_u = _clean_chem_ref_and_unit(cv_r, test_name=t_name, is_si=False)
                pair = _make_pair(t_name, approx_flag, si_v, "", cv_v, "")
                pair[0]["reference_range"] = " | ".join(p for p in (top_si_clean, cur_si_clean) if p)
                pair[0]["unit"] = cur_si_u or top_si_u
                pair[1]["reference_range"] = " | ".join(p for p in (top_cv_clean, cur_cv_clean) if p)
                pair[1]["unit"] = cur_cv_u or top_cv_u
            else:
                pair = _make_pair(t_name, approx_flag, si_v, si_r, cv_v, cv_r)

            results.extend(pair)
            previous_pair = pair
            if len(results) >= 40:
                break
        if results:
            return results

    # Fallback when header columns could not be located geometrically
    results = []
    previous_pair = []
    pending_split = None  # (test_name, male_si_ref, male_conv_ref)

    for raw in lines[header + 1:]:
        line = raw.strip(" |¦")
        if re.match(r"^(?:remarks?\s*:?|\W*Noth[ie]ng\s*F[eo]l)", line, re.I):
            break
        if re.match(r"^(?:test|result|normal|\(?s\.?[i1l]|conventional)", line, re.I):
            continue

        matched = fuzzy_match_test_prefix(line, panel="Chemistry")
        name_text = matched[0] if matched else ""
        name_approx = bool(matched[2]) if matched else False
        tail = (matched[1].strip(" :|¦") if matched else line).replace("|", " ").replace("¦", " ")
        references = list(CHEMISTRY_REFERENCE.finditer(tail))

        # Handle OCR-split row where line N had label + male refs (no measured values),
        # and line N+1 has the two measured values + female SI reference (e.g. Medisense CREATININE).
        if pending_split and not name_text:
            nums = re.findall(r"(?<!\S)(" + NUM_VALUE + r")(?!\S)", tail)
            if len(nums) >= 2 and not all(re.match(r"^F\s*[:;]", ref[0], re.I) for ref in references if references):
                pass
            if len(references) == 1 and re.match(r"^F\s*[:;]", references[0][0], re.I):
                ref_f = references[0]
                m1 = CHEMISTRY_MEASURED.fullmatch(tail[:ref_f.start()].strip())
                m2 = CHEMISTRY_MEASURED.fullmatch(tail[ref_f.end():].strip())
                if m1 or m2:
                    t_name, ref_si_m, ref_conv_m = pending_split
                    si_unit = normalize_ocr_unit(ref_f["unit"] or ref_si_m[1], test_name=t_name)
                    conv_unit = normalize_ocr_unit(ref_conv_m[1], test_name=t_name)
                    pair = [
                        {
                            "test_name": t_name,
                            "result_value": normalize_numeric_str(m1["measured"]) if m1 else "",
                            "unit": si_unit,
                            "reference_range": f"{ref_si_m[0]} | {ref_f[0].strip()}",
                            "remark": (m1["flag"] or "") if m1 else "",
                            "panel": "Chemistry",
                        },
                        {
                            "test_name": t_name,
                            "result_value": normalize_numeric_str(m2["measured"]) if m2 else "",
                            "unit": conv_unit,
                            "reference_range": ref_conv_m[0],
                            "remark": (m2["flag"] or "") if m2 else "",
                            "panel": "Chemistry",
                        },
                    ]
                    results.extend(pair)
                    previous_pair = pair
                    pending_split = None
                    continue
            pending_split = None

        # Handle 1-reference female continuation line right after a 2-row pair (e.g. "F:0.50-0.90mg/dL").
        if not name_text and len(references) == 1 and previous_pair and re.match(r"^F\s*[:;]", references[0][0], re.I):
            f_ref = references[0]
            target_idx = 1 if (f_ref["unit"] and "mg" in f_ref["unit"].lower()) else 0
            if re.match(r"^M\s*[:;]", previous_pair[target_idx]["reference_range"], re.I):
                previous_pair[target_idx]["reference_range"] += " | " + f_ref[0].strip()
            continue

        # Handle partially truncated right reference (e.g. HDL "0.92 M:>1.15mmo 35.52 p,").
        if name_text and len(references) == 1:
            ref0 = references[0]
            m1 = CHEMISTRY_MEASURED.fullmatch(tail[:ref0.start()].strip())
            after = tail[ref0.end():].strip()
            m2_match = re.match(rf"^({NUM_VALUE})\b", after)
            if m1 and m2_match:
                pair = [
                    {
                        "test_name": name_text,
                        "result_value": normalize_numeric_str(m1["measured"]),
                        "unit": normalize_ocr_unit(ref0["unit"] or "", test_name=name_text),
                        "reference_range": ref0[0].strip(),
                        "remark": m1["flag"] or "",
                        "panel": "Chemistry",
                    },
                    {
                        "test_name": name_text,
                        "result_value": normalize_numeric_str(m2_match[1]),
                        "unit": "",
                        "reference_range": "",
                        "remark": "",
                        "panel": "Chemistry",
                    },
                ]
                results.extend(pair)
                previous_pair = pair
                continue

        if len(references) != 2:
            previous_pair = []
            continue

        if not name_text:
            if previous_pair and all(re.match(r"^F\s*[:;]", ref[0], re.I) for ref in references):
                for row, ref in zip(previous_pair, references):
                    ref_unit = normalize_ocr_unit(ref["unit"] or "", test_name=row["test_name"])
                    if re.match(r"^M\s*[:;]", row["reference_range"], re.I):
                        row["reference_range"] += " | " + ref[0].strip()
                        if row["unit"] and ref_unit and row["unit"].casefold() != ref_unit.casefold():
                            row["unit"] = ""
                        elif not row["unit"] and ref_unit:
                            row["unit"] = ref_unit
                    elif not row["reference_range"]:
                        row["reference_range"] = ref[0].strip()
                        if not row["unit"] and ref_unit:
                            row["unit"] = ref_unit
            previous_pair = []
            continue

        # If both measured slots on this line are empty and references look like male ranges,
        # buffer as pending_split in case the next line holds the measured values + female reference.
        m_first = CHEMISTRY_MEASURED.fullmatch(tail[:references[0].start()].strip())
        m_second = CHEMISTRY_MEASURED.fullmatch(tail[references[0].end():references[1].start()].strip())
        if not m_first and not m_second and (
            re.match(r"^[M:]", references[0][0], re.I) or re.match(r"^M\s*[:;]", references[1][0], re.I)
        ):
            pending_split = (
                name_text,
                (references[0][0].strip(), references[0]["unit"] or ""),
                (references[1][0].strip(), references[1]["unit"] or ""),
            )
            previous_pair = []
            continue

        start = 0
        pair = []
        for ref in references:
            measured = CHEMISTRY_MEASURED.fullmatch(tail[start:ref.start()].strip())
            unit = normalize_ocr_unit(ref["unit"] or "", test_name=name_text)
            row_item = {
                "test_name": name_text,
                "result_value": normalize_numeric_str(measured["measured"]) if measured else "",
                "unit": unit,
                "reference_range": ref[0].strip(),
                "remark": (measured["flag"] or "") if measured else "",
                "panel": "Chemistry",
            }
            if name_approx:
                add_review_reason(row_item, REASON_APPROX_TEST_NAME)
            if not measured:
                add_review_reason(row_item, REASON_UNCLEAR_COLUMN)
            pair.append(row_item)
            start = ref.end()
            if tail[start:start + 1] == ".":
                start += 1
        results.extend(pair)
        previous_pair = pair
        if len(results) >= 40:
            break
    return results


# Separate laboratory results from their reference ranges and remarks using header column coordinates.


def table_columns(line):
    """Recognize ordered Result, Unit, Reference, and Remarks columns or dual-unit headings."""
    columns = list(re.finditer(
        r"\b(?:conventional(?:\s*units?)?|S\.?I\.?(?:\s*units?)?|results?|findings?|units?|"
        r"reference(?:\s*(?:range|value|interval)s?)?|normal\s*(?:values?|ranges?)|remarks?|flags?)\b",
        line, re.IGNORECASE
    ))
    dual = [(m.start(), m[0].lower()) for m in columns if m[0].lower().startswith(("si", "s.i", "conventional"))]
    if len(dual) == 2:
        return "dual", dual
    has_result = any(m[0].lower().startswith(("result", "finding")) for m in columns)
    has_meta = any(m[0].lower().startswith(("reference", "normal", "unit", "flag", "remark")) for m in columns)
    if len(columns) >= 2 and has_result and has_meta and re.search(r"\s{2,}|\|", line):
        # Avoid treating two side-by-side independent panel headers (2+ Result columns without SI/Conventional) as one flat table.
        result_cols = [m for m in columns if m[0].lower().startswith(("result", "finding"))]
        if len(result_cols) >= 2:
            return None
        return ("result", [(m.start(), m[0].lower()) for m in columns])
    return None


def infer_result_reference_columns(raw_lines):
    """Infer virtual (result, reference) column x-positions when a table header was garbled by OCR.

    Prevents a blank Result cell from accidentally grabbing a word (e.g. 'NEGATIVE') from the
    Reference column on hospital urinalysis/CBC sheets whose header line failed to OCR cleanly.
    """
    res_xs = []
    ref_xs = []
    for raw in raw_lines:
        matched = fuzzy_match_test_prefix(raw)
        if not matched:
            continue
        rest = matched[1]
        offset = len(raw) - len(rest)
        cells = list(re.finditer(r"\S.*?(?=\s{2,}|$)", rest))
        if len(cells) == 2:
            res_xs.append(offset + cells[0].start())
            ref_xs.append(offset + cells[1].start())
    if len(res_xs) >= 3:
        rx = round(median(res_xs))
        fx = round(median(ref_xs))
        if fx - rx >= 8:
            return ("result_inferred", [(rx, "result"), (fx, "reference")])
    return None


def split_independent_side_by_side_panels(raw_lines):
    """Detect two independent side-by-side panels (distinct from paired SI/Conventional chemistry tables).

    Returns (header_lines, left_panel_lines, right_panel_lines) if a clean vertical page gutter
    separates two independent test panels; otherwise returns None so normal parsing runs.
    """
    if paired_chemistry_header(raw_lines) is not None:
        return None
    full_text = "\n".join(raw_lines)
    if CHEMISTRY_SI.search(full_text) and CHEMISTRY_CONVENTIONAL.search(full_text):
        return None

    # 1. Explicit dual table header line: two separate "Test/Analyte/Parameter" + "Result/Finding" column groups on one line.
    gutter = None
    header_idx = None
    dual_test_hdr = re.compile(r"\b(?:test|analyte|examination|parameter)\b", re.IGNORECASE)
    dual_res_hdr = re.compile(r"\b(?:results?|findings?)\b", re.IGNORECASE)
    for idx, line in enumerate(raw_lines):
        test_hits = list(dual_test_hdr.finditer(line))
        res_hits = list(dual_res_hdr.finditer(line))
        if len(test_hits) >= 2 and len(res_hits) >= 2:
            second_start = test_hits[1].start()
            if second_start >= 24 and re.search(r"\s{3,}|\|", line[res_hits[0].end():second_start]):
                gutter = second_start
                header_idx = idx
                break
        # Or two independent panel titles on one line (e.g. "HEMATOLOGY              URINALYSIS").
        panel_hits = []
        for cat, pat in PANEL_HEADERS.items():
            for pm in re.finditer(rf"\b(?:{pat})(?:\s*(?:results?|report))?\b", line, re.IGNORECASE):
                panel_hits.append((pm.start(), cat))
        panel_hits.sort()
        distinct_cats = []
        for pos, cat in panel_hits:
            if not any(c == cat for _, c in distinct_cats):
                distinct_cats.append((pos, cat))
        if len(distinct_cats) >= 2 and distinct_cats[1][0] - distinct_cats[0][0] >= 24:
            gutter = distinct_cats[1][0]
            header_idx = idx
            break

    if gutter is None or header_idx is None:
        return None

    # Verify the two panels actually have independent rows on both sides of the gutter.
    left_lines = []
    right_lines = []
    left_tests = 0
    right_tests = 0
    top_lines = raw_lines[:header_idx]
    for line in raw_lines[header_idx:]:
        # Preserve pipe boundaries or wide-space boundaries cleanly without slicing inside a token.
        cut = gutter
        if len(line) > cut and not line[cut - 1].isspace() and line[cut - 1] not in "|¦":
            ws_back = line.rfind("  ", max(0, cut - 12), min(len(line), cut + 8))
            if ws_back != -1:
                cut = ws_back + 2
        left_part = line[:cut].rstrip(" |¦")
        right_part = line[cut:].lstrip(" |¦") if len(line) > cut else ""
        if left_part.strip():
            left_lines.append(left_part)
            if fuzzy_match_test_prefix(left_part):
                left_tests += 1
        if right_part.strip():
            right_lines.append(right_part)
            if fuzzy_match_test_prefix(right_part):
                right_tests += 1

    if left_tests >= 1 and right_tests >= 1:
        return top_lines, left_lines, right_lines
    return None


def positioned_results(raw, table, panel=""):
    matched = fuzzy_match_test_prefix(raw, panel=panel)
    if not matched:
        return None
    test_name, rest, approx_name = matched
    offset = len(raw) - len(rest)
    kind, columns = table
    inferred_col = kind == "result_inferred"
    if kind == "dual":
        boundary = next((m for m in re.finditer(rf"\s{{2,}}(?={NUM_VALUE})|\|\s*(?={NUM_VALUE})", rest)
                         if abs(offset + m.end() - columns[1][0]) < abs(offset + m.end() - columns[0][0])), None)
        if not boundary:
            boundary = re.search(rf"{REF_RANGE}\s*(?:\|\s*)?(?={NUM_VALUE}\s*{STRICT_UNIT_TOKEN})", rest, re.I)
        if not boundary:
            boundary = re.search(rf"{STRICT_UNIT_TOKEN}\s+(?={NUM_VALUE}\s*{STRICT_UNIT_TOKEN})", rest, re.I)
        if boundary:
            groups = [rest[:boundary.end()].strip(" |:"), rest[boundary.end():].strip(" |:")]
            out_rows = [row for group in groups if group for row in extract_rows_from_line(f"{test_name} {group}", panel=panel)]
            if approx_name:
                for r in out_rows:
                    add_review_reason(r, REASON_APPROX_TEST_NAME)
            return out_rows
        if re.search(rf"(?:^|\s){NUM_VALUE}\s*{STRICT_UNIT_TOKEN}", rest, re.I):
            out_rows = extract_rows_from_line(f"{test_name} {rest.strip(' |:')}", panel=panel)
            if approx_name:
                for r in out_rows:
                    add_review_reason(r, REASON_APPROX_TEST_NAME)
            return out_rows
        row_blank = {"test_name": test_name, "result_value": "", "unit": "", "remark": ""}
        if approx_name:
            add_review_reason(row_blank, REASON_APPROX_TEST_NAME)
        add_review_reason(row_blank, REASON_UNCLEAR_COLUMN)
        return [row_blank]

    ambiguous_col = inferred_col
    # Only treat a row as pipe-delimited when it actually has column-separating pipes across all columns
    # (not a single '|' inside a sex-stratified reference like "M: 120-170 | F: 110-160").
    if raw.count("|") >= len(columns):
        cells = [cell.strip() for cell in raw.split("|")[1:]]
        if len(cells) == len(columns):
            assigned = dict(zip((label for _, label in columns), cells))
        else:
            return None
    else:
        assigned = {}
        for cell in re.finditer(r"\S.*?(?=\s{2,}|$)", rest):
            position = offset + cell.start()
            ranked = sorted(columns, key=lambda col: abs(col[0] - position))
            best_pos, label = ranked[0]
            if len(ranked) > 1 and abs(abs(ranked[1][0] - position) - abs(best_pos - position)) <= 2:
                ambiguous_col = True
            if label in assigned:
                # Allow sex-stratified continuation inside the same Reference column (e.g. "M: 120-170 | F: 110-160").
                if label.startswith(("reference", "normal")):
                    assigned[label] = (assigned[label] + " " + cell[0].strip()).strip()
                    continue
                return None
            assigned[label] = cell[0].strip()
    value = next((val for label, val in assigned.items() if label.startswith(("result", "finding"))), "")
    reference = next((val for label, val in assigned.items() if label.startswith(("reference", "normal"))), "")
    raw_unit = next((val for label, val in assigned.items() if label.startswith("unit")), "")
    remark = next((val for label, val in assigned.items() if label.startswith(("remark", "flag"))), "")
    # Only reject closed/sex-prefixed reference intervals mistakenly sitting in the Result slot;
    # keep censored measured readings like "<100", "<0.10", ">=2.80" intact!
    is_accidental_range = bool(value and CLOSED_OR_SEX_RANGE.fullmatch(value) and not RANGE_HPF.match(f"{test_name} {value} {raw_unit}".strip()))
    parsed = extract_rows_from_line(f"{test_name} {value}", panel=panel) if value and not is_accidental_range else []
    result = parsed[0] if parsed else {"test_name": test_name, "result_value": "", "unit": ""}
    # Handle split HPF/LPF ranges like Result="1-3" + Unit="/hpf" when the unit sits in its own Unit column.
    if not result["result_value"] and value and re.fullmatch(r"\d+\s*[-–]\s*\d+", value) and re.fullmatch(r"/[hl]pf", raw_unit, re.I):
        result["result_value"] = re.sub(r"\s+", "", value)
        result["unit"] = raw_unit
    # If the reference column carries a trailing unit (e.g. "120-160g/L", "5.0-11.0x109L") and unit is blank, extract it.
    unit_from_ref = False
    if not raw_unit and reference:
        ref_unit_m = re.search(rf"({UNIT_TOKEN})$", reference, re.IGNORECASE)
        if ref_unit_m:
            raw_unit = ref_unit_m[1]
            unit_from_ref = True
    normalized_unit = normalize_ocr_unit(raw_unit, test_name=test_name, reference=reference)
    if raw_unit and not normalized_unit:
        add_review_reason(result, REASON_UNCERTAIN_CHARS)
    result["unit"] = normalized_unit if raw_unit else result["unit"]
    metadata = result_metadata(result.pop("_tail", ""))
    result.update(reference_range=reference or result.get("reference_range") or metadata["reference_range"],
                  remark=remark or result.get("remark") or metadata["remark"])
    if approx_name:
        add_review_reason(result, REASON_APPROX_TEST_NAME)
    if ambiguous_col or unit_from_ref or (not result["result_value"] and (reference or raw_unit)):
        add_review_reason(result, REASON_UNCLEAR_COLUMN)
    return [result]


def restore_spaced_facility(name):
    """Restore missing spaces in CamelCase OCR facility names (e.g. 'CordilleraDiagnosticCenter')."""
    cleaned = re.sub(r"\s+", " ", (name or "").strip())
    if cleaned and " " not in cleaned and len(cleaned) >= 12:
        cleaned = re.sub(r"(?<=[a-z])(?=[A-Z])", " ", cleaned)
    elif cleaned:
        cleaned = re.sub(r"(?<=[a-z])(?=[A-Z])", " ", cleaned)
    return cleaned[:120]


def detect_facility_banner(lines, text):
    """Identify the laboratory/hospital banner from top lines, tolerating shaded-header OCR splits."""
    top = " ".join(lines[:4])
    if re.search(r"\bmedisense\b", top, re.IGNORECASE):
        return "Medisense Laboratory Center, Inc."
    if re.search(r"lumed\.com\.ph|la\s*u[nr][io]{0,2}[nm]\s*med|la\s*union\s*diagnostic", text, re.IGNORECASE):
        return "La Union Medical Diagnostic Center & Hospital, Inc."
    for header_line in lines[:3]:
        if ":" not in header_line and FACILITY_BANNER.search(header_line) and not SUBTITLE_SKIP.search(header_line):
            cleaned = header_line.strip(" '‘’\"|\\/:;.-")
            if len(cleaned) >= 5:
                return restore_spaced_facility(cleaned)
    return ""


def apply_ocr_character_confidence(results, token_confidences):
    """Mark rows whose OCR character-recognition confidence was low (< 0.88), distinct from parser uncertainty."""
    if not token_confidences:
        return
    # Map lowercase cleaned tokens to their minimum observed OCR score on the page.
    low_tokens = {}
    for tok_text, score in token_confidences:
        if score < 0.88:
            key = re.sub(r"\s+", "", tok_text.strip()).lower()
            if key:
                low_tokens[key] = min(low_tokens.get(key, 1.0), score)
    if not low_tokens:
        return
    for row in results:
        candidates = [
            re.sub(r"\s+", "", str(row.get("result_value", "")).strip()).lower(),
            re.sub(r"\s+", "", str(row.get("unit", "")).strip()).lower(),
            re.sub(r"\s+", "", str(row.get("test_name", "")).strip()).lower(),
        ]
        for cand in candidates:
            if not cand:
                continue
            if cand in low_tokens or any(
                len(k) >= 2 and (k in cand or (len(cand) >= 2 and cand in k))
                for k in low_tokens
            ):
                add_review_reason(row, REASON_UNCERTAIN_CHARS)
                break


def _parse_single_panel_lines(raw_lines, initial_panel="", fields_out=None, ambiguous_dates_out=None,
                              date_prefixed_portal=False, skip_results=False):
    """Parse one vertical column/panel of lines with local headers, repeated-header resets, and row uncertainty."""
    results = []
    fields = fields_out if fields_out is not None else {}
    ambiguous_dates = ambiguous_dates_out if ambiguous_dates_out is not None else []
    normalized = [" ".join(raw.split()) for raw in raw_lines]
    lines = merge_split_rows(normalized)
    raw_index = 0
    panel = initial_panel
    table = None
    inferred_table = None if date_prefixed_portal else infer_result_reference_columns(raw_lines)

    for line in lines:
        merged = normalized[raw_index] != line
        raw = line if merged else raw_lines[raw_index]
        raw_index += 2 if merged else 1

        # Handle sex-stratified continuation reference lines like "F:140-160" right below a Hematology row.
        if results and re.fullmatch(r"F\s*[:;]\s*\d+(?:[.,]\d+)?\s*[-–]\s*\d+(?:[.,]\d+)?", line, re.IGNORECASE):
            if re.match(r"^M\s*[:;]?\s*\d", results[-1].get("reference_range", ""), re.IGNORECASE):
                results[-1]["reference_range"] += " | " + line.strip()
            continue

        # Strip leading date column on date-prefixed portal rows before matching test labels.
        effective_line = line
        effective_raw = raw
        if date_prefixed_portal and (dm := LEADING_DATE_ROW.match(line)):
            effective_line = dm[2].strip()
            effective_raw = effective_line

        for category, title in PANEL_HEADERS.items():
            if re.fullmatch(rf"(?:{title})(?:\s*(?:r[eb]ports?|results?|section))?\s*:?", effective_line, re.IGNORECASE):
                panel, table = category, None
                break
        if header := table_columns(effective_raw):
            table = header
            continue

        segments = [seg.strip(" |") for seg in FIELD_SPLIT.split(effective_line) if seg.strip(" |")]
        matched_field = False
        for seg in segments:
            for key, label in FIELDS:
                match = re.match(rf"^{label}\s*(?:[:|.]|\s+(?=[A-Z0-9\-]{{4,}}))\s*(.+)$", seg, re.IGNORECASE)
                if match:
                    matched_field = True
                    if key.startswith("_ignore_"):
                        break
                    if key not in fields:
                        raw_val = match[1].strip()
                        if key in ("report_date", "collected_on"):
                            iso, uncertain = parse_date(raw_val)
                            if iso:
                                fields[key] = iso
                            elif uncertain:
                                ambiguous_dates.append(raw_val[:40])
                        elif raw_val:
                            fields[key] = restore_spaced_facility(raw_val) if key == "laboratory" else raw_val[:120]
                    break
        if matched_field and len(segments) >= 1 and not RESULT.match(effective_line) and not QUALITATIVE.match(effective_line):
            continue

        if skip_results or len(results) >= 40:
            continue

        active_table = table or inferred_table
        extracted = positioned_results(effective_raw, active_table, panel=panel) if active_table else None
        if extracted is None and panel == "Urinalysis" and not date_prefixed_portal:
            extracted = urinalysis_rows(effective_raw)
        if extracted is None and date_prefixed_portal and STANDALONE_LABEL.fullmatch(effective_line):
            continue
        # A separated range without a measured result is ambiguous in flattened text.
        if extracted is None and (name := TEST_START.match(effective_line)) and re.match(
            r"^\s*[:|]?\s*\d+(?:\.\d+)?\s*[-–]\s*\d", effective_line[name.end():]
        ) and not RANGE_HPF.match(effective_line):
            blank_row = {
                "test_name": name[1],
                "result_value": "",
                "unit": "",
                **result_metadata(effective_line[name.end():].strip(" :|")),
            }
            add_review_reason(blank_row, REASON_UNCLEAR_COLUMN)
            extracted = [blank_row]
        for row in extracted if extracted is not None else extract_rows_from_line(effective_line, panel=panel):
            if len(results) < 40:
                tail = row.pop("_tail", "")
                for key, value in result_metadata(tail).items():
                    row[key] = row.get(key) or value
                base_name = re.sub(r"\s*\([^)]*\)$", "", row["test_name"]).lower()
                row["panel"] = panel or next(
                    (category for category, tests in PANEL_TESTS.items() if base_name in tests),
                    "Chemistry",
                )
                row.setdefault("review_reasons", [])
                results.append(row)
    return results


# Clinical radiology / ECG vocabulary for restoring spaces dropped by PP-OCRv4 on ALL-CAPS prose.
_CLINICAL_SPACE_WORDS = {
    "a", "an", "and", "are", "at", "be", "both", "by", "in", "is", "no", "not", "of", "on", "or", "the", "to", "with",
    "without", "within", "normal", "limits", "significant", "unremarkable", "clear", "intact", "seen", "noted", "present",
    "active", "acute", "chronic", "mild", "moderate", "severe", "bilateral", "left", "right", "upper", "lower", "middle",
    "lobe", "lung", "lungs", "fields", "pulmonary", "infiltrates", "infiltrate", "consolidation", "effusion", "pleural",
    "pneumothorax", "cardiomegaly", "heart", "enlarged", "size", "contour", "mediastinum", "mediastinal", "trachea",
    "midline", "diaphragm", "hemidiaphragm", "hemidiaphragms", "costophrenic", "sulci", "sulcus", "angles", "bony",
    "thorax", "thoracic", "cage", "ribs", "spine", "chest", "findings", "finding", "impression", "impressions", "pa", "ap",
    "view", "lateral", "aorta", "aortic", "knob", "calcification", "atherosclerotic", "hilar", "vascular", "markings",
    "sinus", "rhythm", "rate", "bpm", "regular", "irregular", "axis", "deviation", "interval", "pr", "qrs", "qt", "qtc",
    "st", "t", "wave", "waves", "elevation", "depression", "inversion", "ischemia", "hypertrophy", "block", "bundle",
    "branch", "atrial", "ventricular", "fibrillation", "flutter", "tachycardia", "bradycardia", "arrhythmia", "ecg",
    "ekg", "electrocardiogram", "tracing", "interpret", "interpretation", "clinical", "correlation", "recommended",
    "follow", "up", "negative", "positive", "masses", "nodules", "lesions", "suspicious", "opacity", "opacities",
    "density", "densities", "fibrosis", "tuberculosis", "ptb", "pneumonia", "bronchitis", "edema", "congestion",
    "there", "here", "for", "from", "all", "soft", "tissues", "visualized", "osseous", "structures", "appear", "remains",
}


def _restore_clinical_spaces(text):
    """Restore missing spaces in glued ALL-CAPS RapidOCR clinical prose using dynamic word splitting."""
    if not text:
        return ""
    tokens = re.findall(r"[A-Za-z]+|[^A-Za-z]+", text)
    out = []
    for tok in tokens:
        if not tok.isalpha() or len(tok) < 7 or tok.lower() in _CLINICAL_SPACE_WORDS:
            out.append(tok)
            continue
        low = tok.lower()
        n = len(low)
        # DP to maximize covered dictionary characters with minimum word count.
        dp = [(-1, 0, None)] * (n + 1)
        dp[0] = (0, 0, [])
        for i in range(n):
            if dp[i][0] < 0:
                continue
            cov, words_n, parts = dp[i]
            for j in range(i + 2, min(n, i + 18) + 1):
                w = low[i:j]
                if w in _CLINICAL_SPACE_WORDS:
                    cand = (cov + (j - i), -(abs(words_n) + 1), parts + [tok[i:j]])
                    if cand[:2] > dp[j][:2]:
                        dp[j] = cand
            # Allow skipping a single unmatched short chunk only if it bridges known words
            if i + 1 <= n:
                cand_skip = (cov, -(abs(words_n) + 2), parts + [tok[i:i + 1]])
                if cand_skip[:2] > dp[i + 1][:2]:
                    dp[i + 1] = cand_skip
        best_cov, _, best_parts = dp[n]
        if best_parts and best_cov >= n * 0.72:
            # Merge adjacent single-letter fallback fragments cleanly
            rebuilt = []
            for p in best_parts:
                if len(p) == 1 and rebuilt and len(rebuilt[-1]) <= 2 and rebuilt[-1].lower() not in _CLINICAL_SPACE_WORDS:
                    rebuilt[-1] += p
                else:
                    rebuilt.append(p)
            out.append(" ".join(rebuilt))
        else:
            out.append(tok)
    res = "".join(out)
    res = re.sub(r",(?=[A-Za-z])", ", ", res)
    res = re.sub(r"\.(?=[A-Z])", ". ", res)
    return re.sub(r"\s+", " ", res).strip()


# --- 3. Imaging / ECG Narrative Extraction & Report Classification ---


def parse_imaging_or_ecg_report(raw_lines, text, fields):
    """Extract structured Examination, Findings, and Impression from Chest X-Ray or ECG reports."""
    is_xray = bool(re.search(r"\b(?:x[\-\s]?ray\s*result|chest\s*pa|radiolog(?:ist|ic\s*technologist)|x[\-\s]?ray\s*no)\b", text, re.I))
    is_ecg = bool(re.search(r"\b(?:ecg\s*result|electrocardiogram|12[\-\s]?lead\s*ecg|sinus\s*rhythm)\b", text, re.I))
    if not (is_xray or is_ecg):
        return False

    detected = "xray" if is_xray else "ecg"
    fields["detected_type"] = detected

    exam_val = ""
    xray_no = ""
    findings_lines = []
    impression_lines = []
    section = ""

    stop_re = re.compile(
        r"(?:license\s*no|lien\s*na|licene\s*no|radiologic|radiologist|technologist|cardiologist|"
        r"print\s*date|ptnt\s*date|pent\s*qe|msl-f-|asus\s+vivobook|\d+\.\d+\s*kb|note\s*:|"
        r"\b(?:rrt|rmt|rrpt|lpt|dpbr|fpsp|fpcp|fpha|m\.?\s*d\.?)\b|,\s*[A-Z]{2,5}(?:\s*,\s*[A-Z]{2,5})?\s*$)",
        re.I,
    )

    for raw in raw_lines:
        ln = " ".join(raw.split()).strip(" |¦")
        if not ln:
            continue
        if stop_re.search(ln):
            section = ""
            continue
        if m := re.match(r"^x[\-\s]?ray\s*no\.?\s*[:.]?\s*(.+)$", ln, re.I):
            xray_no = m.group(1).strip()
            if not fields.get("report_no") and xray_no:
                fields["report_no"] = xray_no[:60]
            section = ""
            continue
        if m := re.match(r"^examinat?(?:ion|on|bon)\s*[:.]?\s*(.+)$", ln, re.I):
            exam_val = _restore_clinical_spaces(m.group(1).strip())
            section = ""
            continue
        if m := re.match(r"^(?:f[iu]ndings?)\s*[:.]?\s*(.*)$", ln, re.I):
            section = "findings"
            if m.group(1).strip():
                findings_lines.append(_restore_clinical_spaces(m.group(1).strip()))
            continue
        if m := re.match(r"^(?:impress[il]on|interpretation|conclusion)\s*[:.]?\s*(.*)$", ln, re.I):
            section = "impression"
            if m.group(1).strip():
                impression_lines.append(_restore_clinical_spaces(m.group(1).strip()))
            continue
        if section == "findings":
            # Detect an unlabelled final "NO SIGNIFICANT CHEST FINDINGS." line when phone OCR missed "Impression:"
            restored = _restore_clinical_spaces(ln)
            if re.search(r"\b(?:no\s+significant\s+chest\s+findings|normal\s+chest|essentially\s+normal)\b", restored, re.I) and not impression_lines:
                impression_lines.append(restored)
            elif len(restored) >= 6 and re.search(r"[A-Za-z]{3,}", restored) and not re.match(r"^[a-z]{3,6}$", ln):
                findings_lines.append(restored)
        elif section == "impression":
            restored = _restore_clinical_spaces(ln)
            if len(restored) >= 5 and re.search(r"[A-Za-z]{3,}", restored):
                impression_lines.append(restored)

    parts = []
    if exam_val:
        parts.append(f"Examination: {exam_val}")
    if xray_no:
        parts.append(f"X-Ray No.: {xray_no}")
    if findings_lines:
        parts.append("Findings: " + " ".join(findings_lines))
    if impression_lines:
        parts.append("Impression: " + " ".join(impression_lines))

    if parts:
        fields["interpretation"] = "\n".join(parts)[:2900]
        return True
    return False


ECG_SIGNAL_RE = re.compile(
    r"\b(?:resting\s*ecg|12[\-\s]?lead\s*ecg|electrocardiogram|ecg\s*(?:result|report|tracing)|"
    r"sinus\s*rhythm|pq\s*\(\s*pr\s*\)|qtc\s*\(|qrs[\-\s]?axis|25(?:\.00)?\s*mm/s|10(?:\.00)?\s*mm/mv)\b",
    re.IGNORECASE,
)


def parse_ecg_parameters(text, fields):
    """Extract standard printed 12-lead ECG header measurements with strict physiological bounds.

    Supports BTL, GE MAC, Philips, Schiller, Mindray, and Nihon Kohden printouts without ever
    guessing or fabricating unreadable low-resolution values.
    """
    if not text:
        return []

    # Normalize common OCR typos in ECG header units/labels before matching (e.g. '174ms', 'QTc(Baz) 409ms').
    clean = text.replace("\u00b0", " deg ")
    clean = re.sub(r"(?<=\d)\s*m[s5]\b", " ms", clean, flags=re.I)
    clean = re.sub(r"(?<=\d)\s*bp[mn]\b", " bpm", clean, flags=re.I)

    # Extract Test Date from ECG header if report_date is still blank.
    if not fields.get("report_date"):
        for pat in (
            r"Test\s*D[ae]te\s*[:.]?\s*([0-9A-Za-z/\-\s,:]+?)(?:\s{2,}|\n|$)",
            r"\b(?:Recorded|Date)\s*[:.]?\s*(\d{1,2}[/\-]\d{1,2}[/\-]\d{4}|\d{4}[/\-]\d{1,2}[/\-]\d{1,2}|\d{1,2}[\-\s][A-Za-z]{3,9}[\-\s]\d{2,4})",
        ):
            m_dt = re.search(pat, clean, re.I)
            if m_dt:
                iso, _ = parse_date(m_dt.group(1).strip())
                if iso:
                    fields["report_date"] = iso
                    break

    # Extract Facility from ECG header text if still blank.
    if not fields.get("laboratory"):
        ecg_lines = [" ".join(ln.split()) for ln in clean.splitlines() if ln.strip()]
        banner = detect_facility_banner(ecg_lines, clean)
        if banner:
            fields["laboratory"] = banner

    def _first_int(patterns, lo, hi):
        for pat in patterns:
            for m in re.finditer(pat, clean, re.I):
                try:
                    val = int(m.group(1))
                except (TypeError, ValueError):
                    continue
                if lo <= val <= hi:
                    return val
        return None

    hr = _first_int(
        (
            r"\b(?:HR|Heart\s*Rate|Vent(?:ricular)?\.?\s*Rate)\s*[:=\-]?\s*(\d{2,3})\s*(?:bpm|/min|beats/min)?\b",
            r"\b(\d{2,3})\s*bpm\b",
        ),
        30,
        240,
    )
    rr = _first_int(
        (
            r"\bR[\-\s]?R(?:\s*Int(?:erval)?)?\s*[:=\-]?\s*(\d{3,4})\s*(?:ms|msec)\b",
            r"\bR[\-\s]?R(?:\s*Int(?:erval)?)?\s*[:=]\s*(\d{3,4})\b",
        ),
        250,
        2000,
    )
    pr = _first_int(
        (
            r"\b(?:PQ\s*\(\s*PR\s*\)|PR\s*\(\s*PQ\s*\)|P[RQ]\s*Int(?:erval)?|P[RQ])\s*[:=\-]?\s*(\d{2,3})\s*(?:ms|msec)\b",
            r"\b(?:PQ\s*\(\s*PR\s*\)|PR\s*\(\s*PQ\s*\)|P[RQ]\s*Int(?:erval)?)\s*[:=\-]?\s*(\d{2,3})\b",
        ),
        60,
        400,
    )
    qrs = _first_int(
        (
            r"\bQRS(?:\s*Dur(?:ation)?)?(?!\s*[\-\s]?axis)\s*[:=\-]?\s*(\d{2,3})\s*(?:ms|msec)\b",
            r"\bQRS(?:\s*Dur(?:ation)?)\s*[:=]\s*(\d{2,3})\b",
        ),
        40,
        240,
    )

    qt = None
    qtc = None
    # Combined GE/Philips format: "QT/QTc 382/409 ms" or "QT/QTc: 382 / 409"
    if m_qt_pair := re.search(r"\bQT\s*/\s*QTc[BF]?\s*[:=\-]?\s*(\d{3})\s*/\s*(\d{3})\b", clean, re.I):
        v1, v2 = int(m_qt_pair.group(1)), int(m_qt_pair.group(2))
        if 200 <= v1 <= 700:
            qt = v1
        if 250 <= v2 <= 700:
            qtc = v2

    if qt is None:
        qt = _first_int(
            (
                r"\bQT(?!c)(?:\s*Int(?:erval)?)?\s*[:=\-]?\s*(\d{3})\s*(?:ms|msec)\b",
                r"\bQT(?!c)(?:\s*Int(?:erval)?)\s*[:=]\s*(\d{3})\b",
            ),
            200,
            700,
        )
    if qtc is None:
        qtc = _first_int(
            (
                r"\bQTc(?:[BF]|\s*\([^)]{1,8}\))?\s*[:=\-]?\s*(\d{3})\s*(?:ms|msec)\b",
                r"\bQTc(?:[BF]|\s*\([^)]{1,8}\))\s*[:=\-]?\s*(\d{3})\b",
                r"\bQTc\s*[:=]\s*(\d{3})\b",
            ),
            250,
            700,
        )

    qrs_axis = _first_int(
        (
            r"\bQRS[\-\s]?axis\s*[:=\-]?\s*([+-]?\d{1,3})\s*(?:deg)?\b",
            r"\bP[\-/](?:R|QRS)[\-/]T\s*ax(?:is|es)\s*[:=]?\s*[+-]?\d{1,3}\s*[/,\s]\s*([+-]?\d{1,3})\s*[/,\s]\s*[+-]?\d{1,3}\b",
        ),
        -180,
        180,
    )

    # Derive R-R from HR (or HR from R-R) mathematically when only one of the pair was printed/readable.
    if hr is not None and rr is None:
        derived_rr = round(60000 / hr)
        if 250 <= derived_rr <= 2000:
            rr = derived_rr
    elif rr is not None and hr is None:
        derived_hr = round(60000 / rr)
        if 30 <= derived_hr <= 240:
            hr = derived_hr

    rows = []
    specs = (
        ("Heart Rate", hr, "bpm", "60 - 100 bpm"),
        ("R-R Interval", rr, "ms", "600 - 1000 ms"),
        ("PR Interval", pr, "ms", "120 - 200 ms"),
        ("QRS Duration", qrs, "ms", "<= 120 ms"),
        ("QT Interval", qt, "ms", "350 - 440 ms"),
        ("QTc Interval", qtc, "ms", "< 440 ms (M) / < 460 ms (F)"),
        ("QRS Axis", qrs_axis, "deg", "-30 to +90 deg"),
    )
    for name, val, unit, ref in specs:
        if val is not None:
            rows.append({
                "test_name": name,
                "result_value": str(val),
                "unit": unit,
                "panel": "ECG",
                "reference_range": ref,
                "remark": "",
                "review_reasons": [],
            })

    if rows or ECG_SIGNAL_RE.search(clean):
        fields["detected_type"] = "ecg"
    return rows


# Return extracted fields, test rows, and uncertain-row review reasons for nurse/doctor verification.


def parse_report(text, engine, token_confidences=None, doc_type=""):
    """Extract header fields, measurement rows, field-level review reasons, and review warnings.

    Prefers collection/test date over report/print date when both appear, distinguishes independent
    side-by-side panels from paired SI/conventional chemistry tables, leaves missing or uncertain
    values blank, and exposes field-level uncertainty reasons for clinic review.
    """
    fields = {}
    results = []
    warnings = []
    ambiguous_dates = []
    raw_lines = [re.sub(r"^\s*[|¦]+", lambda m: " " * len(m[0]), raw).rstrip()
                 for raw in text.replace("\f", "\n").splitlines() if raw.strip("\t |¦")]
    normalized = [" ".join(raw.split()) for raw in raw_lines]
    lines = merge_split_rows(normalized)
    multi_visit = is_multi_visit_matrix(lines)
    receipt = bool(RECEIPT.search(text))
    unrelated = bool(UNRELATED_DOCUMENT.search(text))
    chemistry_header = paired_chemistry_header(raw_lines)
    side_by_side = None if (chemistry_header is not None or receipt or unrelated or multi_visit) else split_independent_side_by_side_panels(raw_lines)

    # Detect date-prefixed online portal rows (e.g. "06/01/2024  Color  YELLOW").
    dated_row_dates = [m[1] for line in lines if (m := LEADING_DATE_ROW.match(line))]
    date_prefixed_portal = len(dated_row_dates) >= 3
    initial_panel = ""
    if date_prefixed_portal:
        if re.search(r"\burinalysis\b", text, re.IGNORECASE):
            initial_panel = "Urinalysis"
        elif re.search(r"\bhematology\b", text, re.IGNORECASE):
            initial_panel = "Hematology"
        unique_dates = sorted(set(dated_row_dates))
        if len(unique_dates) == 1:
            iso, uncertain = parse_date(unique_dates[0])
            if iso:
                fields["report_date"] = iso
            elif uncertain:
                ambiguous_dates.append(unique_dates[0])

    if chemistry_header is not None and not (receipt or unrelated or multi_visit):
        # Parse header metadata from top lines and paired SI/Conventional rows from table body.
        _parse_single_panel_lines(raw_lines[:chemistry_header], fields_out=fields, ambiguous_dates_out=ambiguous_dates, skip_results=True)
        results = paired_chemistry_rows(raw_lines, chemistry_header)
        for row in results:
            row.setdefault("review_reasons", [])
    elif side_by_side is not None:
        # Two independent side-by-side panels: extract top metadata, then parse left & right panels independently.
        top_lines, left_lines, right_lines = side_by_side
        _parse_single_panel_lines(top_lines, fields_out=fields, ambiguous_dates_out=ambiguous_dates, skip_results=True)
        left_res = _parse_single_panel_lines(left_lines, fields_out=fields, ambiguous_dates_out=ambiguous_dates)
        right_res = _parse_single_panel_lines(right_lines, fields_out=fields, ambiguous_dates_out=ambiguous_dates)
        results = (left_res + right_res)[:40]
    else:
        results = _parse_single_panel_lines(
            raw_lines,
            initial_panel=initial_panel,
            fields_out=fields,
            ambiguous_dates_out=ambiguous_dates,
            date_prefixed_portal=date_prefixed_portal,
            skip_results=(receipt or unrelated or multi_visit),
        )

    # Prefer a cleaner spaced top banner over an OCR-glued Laboratory: field when both represent the same facility.
    banner = detect_facility_banner(lines, text)
    if banner:
        if "laboratory" not in fields:
            fields["laboratory"] = banner
        else:
            cur_lab = fields["laboratory"]
            if cur_lab.count(" ") < banner.count(" ") and SequenceMatcher(
                None, re.sub(r"\s+", "", cur_lab.lower()), re.sub(r"\s+", "", banner.lower())
            ).ratio() >= 0.84:
                fields["laboratory"] = banner

    if "collected_on" in fields:
        fields["report_date"] = fields.pop("collected_on")
    elif "report_date" not in fields and (match := LAB_HEADER_DATE.search(text)):
        printed_date = match[1]
        iso, uncertain = parse_date(printed_date)
        if iso:
            fields["report_date"] = iso
        elif uncertain:
            ambiguous_dates.append(printed_date)

    # Attach OCR character-level uncertainty flags independently from parser uncertainty flags.
    apply_ocr_character_confidence(results, token_confidences)

    if ambiguous_dates and "report_date" not in fields:
        warnings.append(
            f"The printed date ({ambiguous_dates[0]}) is ambiguous or uncertain and was left blank. Confirm the result date against the original."
        )

    has_imaging_interp = False
    is_ecg_doc = doc_type == "ecg"
    if not results and not (receipt or unrelated or multi_visit):
        has_imaging_interp = parse_imaging_or_ecg_report(raw_lines, text, fields)
        if is_ecg_doc or fields.get("detected_type") == "ecg" or ECG_SIGNAL_RE.search(text):
            ecg_rows = parse_ecg_parameters(text, fields)
            if ecg_rows:
                results = ecg_rows
            elif is_ecg_doc:
                fields["detected_type"] = "ecg"

    if multi_visit:
        warnings.append(
            "This report appears to contain multiple historical result columns (multi-visit summary). Compare the original and enter the target report's values manually."
        )
    elif not results and not has_imaging_interp:
        warnings.append("No supported result rows were found. Compare the original and enter the results manually.")
    elif results and any(
        not result["unit"]
        and re.search(r"\d", result["result_value"])
        and re.sub(r"\s*\([^)]*\)$", "", result["test_name"]).strip().lower() not in UNITLESS_NUMERIC_TESTS
        for result in results
    ):
        warnings.append("Some numeric results are missing units. Check each unit against the original.")
    if any(not result["result_value"] for result in results):
        warnings.append("Some measured cells are blank or uncertain. Check the Result column against the original.")
    if any(result.get("review_reasons") for result in results):
        warnings.append("Some rows have OCR or column-alignment uncertainty flags. Verify highlighted rows against the original.")

    missing_labels = [
        label for key, label in (
            ("laboratory", "laboratory"),
            ("report_no", "report number"),
            ("report_date", "result date"),
        ) if not fields.get(key)
    ]
    if missing_labels:
        warnings.append("Missing report details need review: " + ", ".join(missing_labels) + ".")

    has_reading = any(row["result_value"] for row in results) or has_imaging_interp
    context = chemistry_header is not None or side_by_side is not None or has_imaging_interp or bool(REPORT_CONTEXT.search(text)) or date_prefixed_portal or (
        fields.get("laboratory") and fields.get("report_date") and (fields.get("report_no") or fields.get("name"))
    )
    if receipt:
        check = "wrong_document"
        warnings = ["This appears to be a payment receipt or invoice. Upload the clinical report showing the actual test results."]
    elif unrelated:
        check = "wrong_document"
        warnings = ["This appears to be a non-clinical document. Upload the original clinical report or tracing."]
    elif has_reading and context:
        check = "recognized"
    else:
        check = "manual_review"
        warnings.insert(0, "Manual review required. A supported measured result and clinical report context could not both be confirmed.")
        if not context:
            results = []
    return {"fields": fields, "results": results, "warnings": warnings, "engine": engine, "document_check": check}


# --- 4. Image Preprocessing, Quality Checks & Multi-Engine OCR Execution ---


@lru_cache(maxsize=1)
def paddle_model():
    from paddleocr import PaddleOCR

    return PaddleOCR(
        lang="en", device="cpu", use_doc_orientation_classify=False,
        use_doc_unwarping=False, use_textline_orientation=True, enable_mkldnn=False,
    )


def paddle_text(path):
    tokens = []
    for item in paddle_model().predict(str(path)):
        data = item.json["res"]
        for text, box in zip(data["rec_texts"], data["rec_boxes"]):
            if not text.strip():
                continue
            x, y, right, bottom = map(float, box)
            tokens.append((x, (y + bottom) / 2, bottom - y, text.strip(), (right - x) / len(text.strip())))
    return align_text_tokens(tokens)


@lru_cache(maxsize=1)
def rapidocr_model():
    """Load the pretrained PP-OCRv4 ONNX engine once and reuse it across requests.

    Page orientation & deskew are handled at the page level in rapidocr_extract_page(), so disabling
    per-box angle flipping (use_cls=False) prevents tiny unit tokens like 'mg/dL' from being flipped 180 deg.
    """
    from rapidocr_onnxruntime import RapidOCR

    return RapidOCR(use_cls=False)


def _order_quad_points(pts):
    """Order 4 corner coordinates as [top-left, top-right, bottom-right, bottom-left]."""
    import numpy as np

    rect = np.zeros((4, 2), dtype="float32")
    s = pts.sum(axis=1)
    rect[0] = pts[np.argmin(s)]
    rect[2] = pts[np.argmax(s)]
    diff = np.diff(pts, axis=1)
    rect[1] = pts[np.argmin(diff)]
    rect[3] = pts[np.argmax(diff)]
    return rect


def perspective_flatten_rgb(rgb):
    """Attempt lightweight CPU perspective correction when a clear 4-corner page boundary is photographed on a background.

    Returns a perspective-warped RGB ndarray only when contour geometry is high-confidence and non-trivial;
    returns None otherwise so clean flat scans are never cropped or distorted.
    """
    try:
        import cv2
        import numpy as np
    except ImportError:
        return None

    h, w = rgb.shape[:2]
    if min(h, w) < 400:
        return None
    scale = min(1.0, 900.0 / max(h, w))
    small = cv2.resize(rgb, (max(1, round(w * scale)), max(1, round(h * scale))), interpolation=cv2.INTER_AREA)
    gray = cv2.cvtColor(small, cv2.COLOR_RGB2GRAY)
    blurred = cv2.GaussianBlur(gray, (5, 5), 0)
    edges = cv2.Canny(blurred, 45, 140)
    edges = cv2.dilate(edges, np.ones((5, 5), np.uint8), iterations=1)
    contours, _ = cv2.findContours(edges, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    if not contours:
        return None

    img_area = float(small.shape[0] * small.shape[1])
    best_quad = None
    for cnt in sorted(contours, key=cv2.contourArea, reverse=True)[:5]:
        area = cv2.contourArea(cnt)
        ratio = area / img_area
        if not (0.35 <= ratio <= 0.92):
            continue
        peri = cv2.arcLength(cnt, True)
        approx = cv2.approxPolyDP(cnt, 0.025 * peri, True)
        if len(approx) == 4 and cv2.isContourConvex(approx):
            best_quad = approx.reshape(4, 2).astype("float32") / scale
            break
    if best_quad is None:
        return None

    rect = _order_quad_points(best_quad)
    tl, tr, br, bl = rect
    # Require genuine perspective tilt / keystone offset before warping (avoid touching axis-aligned borders).
    top_dx = abs(tr[1] - tl[1])
    bot_dx = abs(br[1] - bl[1])
    left_dy = abs(bl[0] - tl[0])
    right_dy = abs(br[0] - tr[0])
    if max(top_dx, bot_dx, left_dy, right_dy) < max(h, w) * 0.018:
        return None

    dst_w = int(round(max(float(np.linalg.norm(br - bl)), float(np.linalg.norm(tr - tl)))))
    dst_h = int(round(max(float(np.linalg.norm(tr - br)), float(np.linalg.norm(tl - bl)))))
    if min(dst_w, dst_h) < 350 or not (0.42 <= (dst_w / max(dst_h, 1)) <= 2.35):
        return None

    dst = np.array([[0, 0], [dst_w - 1, 0], [dst_w - 1, dst_h - 1], [0, dst_h - 1]], dtype="float32")
    mat = cv2.getPerspectiveTransform(rect, dst)
    return cv2.warpPerspective(rgb, mat, (dst_w, dst_h), flags=cv2.INTER_CUBIC, borderMode=cv2.BORDER_REPLICATE)


def estimate_box_skew_degrees(ocr_result):
    """Estimate fine skew angle (degrees) directly from RapidOCR quadrilateral text baselines."""
    import math

    angles = []
    vertical_boxes = 0
    total_boxes = 0
    for box, text, _score in (ocr_result or []):
        if len((text or "").strip()) < 3:
            continue
        total_boxes += 1
        dx = float(box[1][0]) - float(box[0][0])
        dy = float(box[1][1]) - float(box[0][1])
        width = math.hypot(dx, dy)
        height = math.hypot(float(box[3][0]) - float(box[0][0]), float(box[3][1]) - float(box[0][1]))
        if height > width * 1.45:
            vertical_boxes += 1
        if width < max(24.0, height * 1.3):
            continue
        deg = math.degrees(math.atan2(dy, dx))
        if -25.0 <= deg <= 25.0:
            angles.append(deg)
    mostly_vertical = total_boxes >= 4 and (vertical_boxes / total_boxes) >= 0.55
    skew = float(median(angles)) if len(angles) >= 3 else 0.0
    return skew, mostly_vertical


def rotate_rgb_white(rgb, angle_deg):
    """Rotate an RGB image cleanly on CPU with expanded canvas and white paper fill."""
    try:
        import cv2
        import numpy as np
    except ImportError:
        from PIL import Image
        import numpy as np
        return np.array(Image.fromarray(rgb).rotate(angle_deg, resample=Image.Resampling.BICUBIC, expand=True, fillcolor=(255, 255, 255)))

    h, w = rgb.shape[:2]
    cx, cy = w / 2.0, h / 2.0
    mat = cv2.getRotationMatrix2D((cx, cy), angle_deg, 1.0)
    cos_v = abs(mat[0, 0])
    sin_v = abs(mat[0, 1])
    new_w = int(round(h * sin_v + w * cos_v))
    new_h = int(round(h * cos_v + w * sin_v))
    mat[0, 2] += (new_w / 2.0) - cx
    mat[1, 2] += (new_h / 2.0) - cy
    return cv2.warpAffine(rgb, mat, (new_w, new_h), flags=cv2.INTER_CUBIC, borderValue=(255, 255, 255))


def _rapidocr_tokens_from_result(result):
    tokens = []
    confidences = []
    for box, text, score in (result or []):
        value = (text or "").strip()
        if not value:
            continue
        xs = [float(pt[0]) for pt in box]
        ys = [float(pt[1]) for pt in box]
        x, y, right, bottom = min(xs), min(ys), max(xs), max(ys)
        tokens.append((x, (y + bottom) / 2, bottom - y, value, max(1.0, (right - x) / len(value))))
        try:
            confidences.append((value, float(score)))
        except (TypeError, ValueError):
            pass
    return align_text_tokens(tokens), confidences


def _ocr_candidate_score(text, confidences):
    """Score an OCR geometry candidate conservatively using clinical parse quality + recognition confidence."""
    if not text.strip():
        return (-1, 0, 0.0)
    parsed = parse_report(text, "rapidocr", token_confidences=confidences)
    recognized = 1 if parsed["document_check"] == "recognized" else 0
    measured_rows = sum(1 for r in parsed["results"] if r.get("result_value"))
    avg_conf = (sum(s for _, s in confidences) / len(confidences)) if confidences else 0.0
    return (recognized, measured_rows, round(avg_conf, 4))


def rapidocr_extract_page(path):
    """Run local PP-OCRv4 with EXIF orientation, CPU perspective/orientation/deskew correction, and automatic fallback."""
    import numpy as np
    from PIL import Image, ImageOps

    with Image.open(path) as source:
        image = ImageOps.exif_transpose(source).convert("RGB")
        # Low-res phone/Messenger images (< 1200px wide) have 6-8px table text; upscaling cleanly
        # to ~1400px dramatically improves PP-OCRv4 recognition accuracy without distorting strokes.
        if image.width < 1200:
            scale = min(2.2, 1400 / image.width, (12_000_000 / max(image.width * image.height, 1)) ** 0.5)
            if scale > 1.05:
                image = image.resize((round(image.width * scale), round(image.height * scale)), Image.Resampling.LANCZOS)
        base_rgb = np.array(image)

    model = rapidocr_model()
    base_res, _ = model(base_rgb)
    best_text, best_conf = _rapidocr_tokens_from_result(base_res)
    best_score = _ocr_candidate_score(best_text, best_conf)
    best_rgb = base_rgb
    best_raw = base_res

    # 1. Coarse orientation check (90/270/180 deg) when boxes look vertical or original pass found no clinical rows.
    skew_deg, mostly_vertical = estimate_box_skew_degrees(best_raw)
    if mostly_vertical or best_score[:2] == (0, 0):
        angles_to_try = (90, 270, 180) if mostly_vertical else (90, 270, 180)
        for rot in angles_to_try:
            k = rot // 90
            cand_rgb = np.ascontiguousarray(np.rot90(base_rgb, k=k))
            cand_res, _ = model(cand_rgb)
            cand_text, cand_conf = _rapidocr_tokens_from_result(cand_res)
            cand_score = _ocr_candidate_score(cand_text, cand_conf)
            if cand_score > best_score:
                best_score, best_text, best_conf, best_rgb, best_raw = cand_score, cand_text, cand_conf, cand_rgb, cand_res
                if cand_score[0] == 1 and cand_score[1] >= 2:
                    break
        skew_deg, _ = estimate_box_skew_degrees(best_raw)

    # 2. Perspective flatten (4-corner photographed sheet) only when page quad geometry is reliable; roll back if worse.
    warped = perspective_flatten_rgb(best_rgb)
    if warped is not None:
        cand_res, _ = model(warped)
        cand_text, cand_conf = _rapidocr_tokens_from_result(cand_res)
        cand_score = _ocr_candidate_score(cand_text, cand_conf)
        if cand_score > best_score:
            best_score, best_text, best_conf, best_rgb, best_raw = cand_score, cand_text, cand_conf, warped, cand_res
            skew_deg, _ = estimate_box_skew_degrees(best_raw)

    # 3. Fine deskew (+/-1.2 to +/-18 deg) from detected text baselines; keep only if equal or better than unrotated.
    if 1.2 <= abs(skew_deg) <= 18.0:
        deskewed = rotate_rgb_white(best_rgb, skew_deg)
        cand_res, _ = model(deskewed)
        cand_text, cand_conf = _rapidocr_tokens_from_result(cand_res)
        cand_score = _ocr_candidate_score(cand_text, cand_conf)
        if cand_score >= best_score:
            best_text, best_conf = cand_text, cand_conf

    return best_text, best_conf


def rapidocr_text(path):
    """Run local PP-OCRv4 and return aligned text (backwards-compatible wrapper)."""
    text, _ = rapidocr_extract_page(path)
    return text


def align_text_tokens(tokens):
    if not tokens:
        return ""
    char_width = max(1, median(token[4] for token in tokens))
    left = min(token[0] for token in tokens)
    lines = []
    for token in sorted(tokens, key=lambda entry: entry[1]):
        if lines and abs(lines[-1][0][1] - token[1]) <= max(5, token[2] * 0.55):
            lines[-1].append(token)
        else:
            lines.append([token])
    aligned = []
    for line in lines:
        text = ""
        for x, _, _, value, _ in sorted(line):
            column = round((x - left) / char_width)
            text += " " * max(int(bool(text)), column - len(text)) + value
        aligned.append(text)
    return "\n".join(aligned)


def locate_tesseract():
    """Find tesseract on PATH or in standard Conda/Windows install locations so VS Code runs work without manual PATH tweaks."""
    found = shutil.which("tesseract")
    candidates = [Path(found)] if found else []
    prefix = Path(sys.prefix)
    candidates.extend([
        prefix / "Library" / "bin" / "tesseract.exe",
        prefix / "bin" / "tesseract",
        Path(r"C:\Program Files\Tesseract-OCR\tesseract.exe"),
        Path(r"C:\Program Files (x86)\Tesseract-OCR\tesseract.exe"),
    ])
    for candidate in candidates:
        if candidate and candidate.is_file():
            return candidate
    return None


def tesseract_env(executable):
    env = os.environ.copy()
    bin_dir = str(executable.parent)
    if bin_dir not in env.get("PATH", ""):
        env["PATH"] = bin_dir + os.pathsep + env.get("PATH", "")
    if not env.get("TESSDATA_PREFIX"):
        prefix = Path(sys.prefix)
        for tess_dir in (
            prefix / "share" / "tessdata",
            prefix / "Library" / "share" / "tessdata",
            executable.parent / "tessdata",
            executable.parent.parent / "share" / "tessdata",
        ):
            if (tess_dir / "eng.traineddata").is_file():
                env["TESSDATA_PREFIX"] = str(tess_dir)
                break
    return env


def resolve_image_engine(setting):
    """Resolve the active local image OCR engine based on --engine flag and installed libraries."""
    has_paddle = bool(find_spec("paddleocr") and find_spec("paddle"))
    has_rapid = bool(find_spec("rapidocr_onnxruntime"))
    has_tess = bool(locate_tesseract())

    if setting == "paddle":
        return "paddleocr" if has_paddle else "pdf-only"
    if setting == "rapidocr":
        return "rapidocr" if has_rapid else "pdf-only"
    if setting == "tesseract":
        return "tesseract" if has_tess else "pdf-only"
    # Auto priority: PaddleOCR -> RapidOCR (PP-OCRv4 ONNX) -> Tesseract.
    if has_paddle:
        return "paddleocr"
    if has_rapid:
        return "rapidocr"
    if has_tess:
        return "tesseract"
    return "pdf-only"


class RetakeScan(ValueError):
    """A file that should be replaced before review."""


def check_image_quality(image):
    """Reject low-resolution, blank/dark/overexposed, or heavily blurred scans with RetakeScan (HTTP 422 retry=true)."""
    from PIL import ImageFilter, ImageOps, ImageStat

    if min(image.size) < 350:
        raise RetakeScan("Try again. Capture the full page at a higher resolution.")
    gray = ImageOps.grayscale(image)
    gray.thumbnail((1100, 1100))
    w, h = gray.size
    gray = gray.crop((w // 20, h // 20, w - w // 20, h - h // 20))
    gray_stat = ImageStat.Stat(gray)
    mean_brightness = gray_stat.mean[0]
    gray_stddev = gray_stat.stddev[0]
    laplacian = ImageFilter.Kernel((3, 3), [0, 1, 0, 1, -4, 1, 0, 1, 0], scale=1, offset=128)
    edges = gray.filter(laplacian).crop((2, 2, gray.width - 2, gray.height - 2))
    edge_stddev = ImageStat.Stat(edges).stddev[0]

    if mean_brightness < 25 or gray_stddev < 4.0:
        raise RetakeScan(
            "Try again. The page looks blank, too dark, or overexposed. Place the report flat under even light and capture the full page."
        )
    if edge_stddev < 2.5:
        raise RetakeScan(
            "Try again. The page looks blurry or out of focus. Hold the camera steady, keep the page flat under even light, and retake."
        )


def check_readable_ocr_text(text):
    """Ensure image OCR found legible words before accepting the page; sharp unfamiliar layouts pass this check and open manual review."""
    alnum = re.findall(r"[A-Za-z0-9]", text)
    words = re.findall(r"[A-Za-z]{2,}", text)
    if len(alnum) < 15 or len(words) < 2:
        raise RetakeScan(
            "Try again. No readable text could be extracted from the scan. Flatten the page under even light, focus clearly, and retake."
        )


def prepare_image(source_path, normalized_path):
    from PIL import Image, ImageOps, UnidentifiedImageError

    try:
        with Image.open(source_path) as raw:
            if raw.width * raw.height > 30_000_000:
                raise ValueError("Choose a scan under 30 megapixels.")
            image = ImageOps.exif_transpose(raw)
            check_image_quality(image)
            if image.mode not in ("RGB", "L"):
                image = image.convert("RGB")
            image.save(normalized_path, format="PNG")
    except RetakeScan:
        raise
    except UnidentifiedImageError as error:
        raise RetakeScan("Try again. The image file could not be opened. Upload a clear JPG or PNG scan.") from error


def tesseract_text(executable, path, *, sparse=False, timeout=55):
    tsv = ["-c", "tessedit_create_tsv=1", "-c", "tessedit_create_txt=0"] if sparse else []
    output = subprocess.run(
        [str(executable), str(path), "stdout", "-l", "eng", "--psm", "11" if sparse else "6",
         "-c", "preserve_interword_spaces=1", *tsv],
        check=True, capture_output=True, timeout=timeout, encoding="utf-8", errors="replace",
        env=tesseract_env(executable),
    ).stdout
    if not sparse:
        return output

    tokens = []
    for word in DictReader(StringIO(output.lstrip("\ufeff")), delimiter="\t", quoting=QUOTE_NONE):
        value = (word.get("text") or "").strip()
        if word.get("level") == "5" and value:
            left, top, width, height = (int(word[key]) for key in ("left", "top", "width", "height"))
            tokens.append((left, top + height / 2, height, value, width / len(value)))
    return align_text_tokens(tokens)


def enhanced_tesseract_image(normalized, work):
    """Upscale and sharpen low-resolution scans (~1800px wide) so Tesseract sees crisp ~24-30px letters."""
    from PIL import Image, ImageFilter, ImageOps

    target = work / "scan-contrast.png"
    with Image.open(normalized) as source:
        image = ImageOps.autocontrast(ImageOps.grayscale(source), cutoff=1)
        if image.width < 1600:
            scale = min(3.0, 1800 / image.width, (20_000_000 / max(image.width * image.height, 1)) ** 0.5)
            image = image.resize((round(image.width * scale), round(image.height * scale)), Image.Resampling.LANCZOS)
        image.filter(ImageFilter.UnsharpMask(radius=1.5, percent=150, threshold=3)).save(target)
    return target


def fill_paired_chemistry_blanks(results, alternatives):
    """Fill a blank only from the same test and representation in a second complete pair."""
    pairs = {}
    for index in range(0, len(alternatives), 2):
        pair = alternatives[index:index + 2]
        if len(pair) == 2:
            pairs.setdefault(pair[0]["test_name"].casefold(), []).append(pair)
    for index in range(0, len(results), 2):
        pair = results[index:index + 2]
        matches = pairs.get(pair[0]["test_name"].casefold(), [])
        if len(matches) != 1:
            continue
        for row, alternative in zip(pair, matches[0]):
            if not row["result_value"] and row["unit"] and row["unit"].casefold() == alternative["unit"].casefold():
                row["result_value"] = alternative["result_value"]
    return results


def image_text(path, setting, work_dir, attachment=False):
    normalized = work_dir / (path.stem + "-clean.png")
    prepare_image(path, normalized)
    active = resolve_image_engine(setting)

    if active == "paddleocr":
        text = paddle_text(normalized)
        if not attachment:
            check_readable_ocr_text(text)
        return text, "paddleocr", []

    if active == "rapidocr":
        text, confidences = rapidocr_extract_page(normalized)
        if not attachment:
            check_readable_ocr_text(text)
        return text, "rapidocr", confidences

    executable = locate_tesseract()
    if active == "tesseract" and executable:
        text = tesseract_text(executable, normalized)
        if not attachment:
            check_readable_ocr_text(text)
        return text, "tesseract", []

    raise ValueError("Image OCR is unavailable. Install rapidocr-onnxruntime, PaddleOCR, or Tesseract, or enter the fields manually.")


def extract_ecg_header_text(normalized_path):
    """Crop and upscale the top ECG parameter header strip (~34% of sheet) for crisp tiny-font OCR."""
    try:
        import numpy as np
        from PIL import Image, ImageFilter, ImageOps
    except ImportError:
        return "", []

    with Image.open(normalized_path) as source:
        img = ImageOps.exif_transpose(source).convert("RGB")

    # ECG printouts are typically landscape; if portrait, inspect both upright top strip and 90-deg landscape top strip.
    candidates = [img]
    if img.height > img.width * 1.1:
        candidates.append(img.rotate(90, expand=True))
        candidates.append(img.rotate(270, expand=True))

    model = rapidocr_model()
    best_text = ""
    best_conf = []
    best_hits = (-1, 0)

    for cand in candidates:
        w, h = cand.size
        crop = cand.crop((0, 0, w, max(60, int(h * 0.34))))
        scale = min(3.8, 2200.0 / max(crop.width, 1))
        if scale > 1.1:
            crop = crop.resize((round(crop.width * scale), round(crop.height * scale)), Image.Resampling.LANCZOS)
        enhanced = ImageOps.autocontrast(crop, cutoff=1).filter(ImageFilter.UnsharpMask(radius=1.2, percent=135, threshold=2))
        res, _ = model(np.array(enhanced))
        txt, conf = _rapidocr_tokens_from_result(res)
        probe_fields = {}
        rows = parse_ecg_parameters(txt, probe_fields)
        score = (len(rows) + (1 if probe_fields.get("laboratory") else 0) + (1 if probe_fields.get("report_date") else 0), len(txt))
        if score > best_hits:
            best_hits, best_text, best_conf = score, txt, conf
            if len(rows) >= 3:
                break

    return best_text, best_conf


def image_report(source, setting, work, attachment, doc_type=""):
    active = resolve_image_engine(setting)
    if attachment or active in ("paddleocr", "rapidocr") or active == "pdf-only":
        text, engine, confidences = image_text(source, setting, work, attachment)
        normalized = work / (source.stem + "-clean.png")
        wants_ecg_header = (
            active == "rapidocr"
            and normalized.is_file()
            and (doc_type == "ecg" or bool(ECG_SIGNAL_RE.search(text)))
        )
        if wants_ecg_header:
            header_text, header_conf = extract_ecg_header_text(normalized)
            if header_text:
                text = header_text + "\n" + text
                confidences = list(header_conf) + list(confidences)
        return parse_report(text, engine, token_confidences=confidences, doc_type=doc_type)

    # Tesseract multi-pass fallback: original -> upscaled high-contrast -> sparse TSV.
    executable = locate_tesseract()
    normalized = work / "scan-clean.png"
    prepare_image(source, normalized)
    text = tesseract_text(executable, normalized, timeout=30)
    result = parse_report(text, "tesseract")
    if result["document_check"] == "wrong_document":
        return result

    paired_chemistry = paired_chemistry_header(text.splitlines()) is not None
    incomplete_pair = paired_chemistry and any(not row["result_value"] for row in result["results"])
    if result["document_check"] == "manual_review" or incomplete_pair:
        try:
            enhanced = enhanced_tesseract_image(normalized, work)
            contrast = tesseract_text(executable, enhanced, timeout=18)
        except (subprocess.TimeoutExpired, subprocess.CalledProcessError):
            contrast = ""
        if contrast:
            alternative = parse_report(contrast, "tesseract")
            if alternative["document_check"] == "wrong_document":
                return alternative
            if alternative["document_check"] == "recognized":
                if not paired_chemistry or result["document_check"] == "manual_review":
                    return alternative
                result["results"] = fill_paired_chemistry_blanks(result["results"], alternative["results"])
                return result

    urine = bool(URINE_HEADING.search(text))
    needs_second_pass = result["document_check"] == "manual_review" or (
        result["document_check"] == "recognized" and urine and any(not r["result_value"] for r in result["results"])
    )
    if not needs_second_pass:
        return result

    try:
        enhanced = work / "scan-contrast.png"
        target = enhanced if enhanced.is_file() else normalized
        sparse = tesseract_text(executable, target, sparse=True, timeout=16)
    except (subprocess.TimeoutExpired, subprocess.CalledProcessError):
        sparse = ""
    check_readable_ocr_text(text + "\n" + sparse)
    if not sparse:
        return result
    alternate = parse_report(("Urinalysis\n" if urine else "") + sparse, "tesseract")
    if alternate["document_check"] == "wrong_document":
        return alternate
    if result["document_check"] == "manual_review" and alternate["document_check"] == "recognized":
        return alternate
    if not urine:
        return result

    alternatives = {}
    for row in alternate["results"]:
        alternatives.setdefault(row["test_name"].casefold(), []).append(row)
    for row in result["results"]:
        matches = alternatives.get(row["test_name"].casefold(), [])
        if not row["result_value"] and len(matches) == 1 and matches[0]["result_value"]:
            row["result_value"] = matches[0]["result_value"]
            row["unit"] = row["unit"] or matches[0]["unit"]
    return result


def render_page(pdf_page, output, scale):
    w, h = pdf_page.get_size()
    max_pixels = 30_000_000
    if w * h * scale * scale > max_pixels:
        scale = (max_pixels / max(w * h, 1)) ** 0.5 * 0.95
        if scale < 0.5:
            raise ValueError("The PDF page is too large. Scan it at a normal page size.")
    with closing(pdf_page.render(scale=scale)) as bitmap:
        bitmap.to_pil().save(output, format="PNG")


# --- 5. Main PDF/Image Extraction Pipeline & Local HTTP Server ---


def extract(data, mime, setting="auto", attachment=False, doc_type=""):
    """Main extraction pipeline:
    - Images (JPG/PNG): EXIF normalize -> quality check -> configured image OCR -> parse_report.
    - PDFs (<= 5 pages): extract embedded digital text first; render any scanned/text-poor page
      to PNG (~216 DPI at scale=3.0) and fall back to image OCR; render page 1 as preview_png.
    """
    with TemporaryDirectory(prefix="clinic-ocr-") as directory:
        work = Path(directory)
        if mime != "application/pdf":
            source = work / ("scan" + MIME_EXTENSIONS[mime])
            source.write_bytes(data)
            return image_report(source, setting, work, attachment, doc_type=doc_type)

        from pypdf import PdfReader
        from pypdf.errors import PdfReadError

        try:
            reader = PdfReader(BytesIO(data))
        except PdfReadError as error:
            raise RetakeScan("Try again. The PDF file could not be read. Re-export or scan the report and upload again.") from error

        if reader.is_encrypted:
            raise RetakeScan("Try again with an unlocked PDF.")
        page_count = len(reader.pages)
        if page_count < 1:
            raise RetakeScan("Try again. The PDF has no readable pages.")
        if page_count > MAX_PDF_PAGES:
            raise RetakeScan(
                f"Try again. This PDF has {page_count} pages, which exceeds the five-page OCR limit. Split the report into files of up to five pages and upload again."
            )

        text_parts = []
        all_confidences = []
        engine = "pdf-text"
        image_pdf = None
        # Read embedded PDF text before attempting image recognition.
        try:
            for index, page in enumerate(reader.pages):
                text = page.extract_text(extraction_mode="layout") or ""
                if len(text.strip()) >= 45:
                    text_parts.append(text)
                    continue
                # Fall back to rasterized image OCR when a PDF page has little or no embedded text.
                if image_pdf is None:
                    import pypdfium2 as pdfium

                    image_pdf = pdfium.PdfDocument(data)
                with closing(image_pdf[index]) as pdf_page:
                    raster = work / f"page-{index + 1}.png"
                    render_page(pdf_page, raster, scale=3.0)
                scanned_text, engine, page_conf = image_text(raster, setting, work, attachment)
                text_parts.append(scanned_text)
                all_confidences.extend(page_conf)
        finally:
            if image_pdf is not None:
                image_pdf.close()

        result = parse_report("\n".join(text_parts), engine, token_confidences=all_confidences, doc_type=doc_type)
        try:
            import pypdfium2 as pdfium

            preview = BytesIO()
            with closing(pdfium.PdfDocument(data)) as document, closing(document[0]) as page:
                render_page(page, preview, scale=1.65)
            if preview.tell() <= 2 * 1024 * 1024:
                result["preview_png"] = b64encode(preview.getvalue()).decode("ascii")
        except Exception as error:
            print(f"PDF preview unavailable ({type(error).__name__}).", flush=True)
        return result


class Handler(BaseHTTPRequestHandler):
    """Local HTTP handler serving /health, POST /extract (lab/imaging), and POST /extract-bp-sheet."""

    def write_json(self, status, payload):
        # Send the extracted results or structured error payload back to the PHP application.
        content = json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(content)))
        self.end_headers()
        self.wfile.write(content)

    def do_GET(self):
        if self.path == "/health":
            active = resolve_image_engine(self.server.ocr_engine)
            self.write_json(200, {
                "status": "ready",
                "image_engine": self.server.ocr_engine,
                "active_image_engine": active,
                "auth_required": bool(getattr(self.server, "shared_secret", "")),
                "max_concurrent": int(getattr(self.server, "max_concurrent", 4)),
            })
        else:
            self.write_json(404, {"message": "Use /health or POST a report to /extract."})

    def do_POST(self):
        if self.path not in ("/extract", "/extract-bp-sheet"):
            self.write_json(404, {"message": "Use POST /extract or POST /extract-bp-sheet."})
            return
        expected_secret = getattr(self.server, "shared_secret", "")
        if expected_secret:
            provided = (self.headers.get("X-OCR-Secret") or "").strip()
            if not provided or not hmac.compare_digest(provided, expected_secret):
                self.write_json(401, {"message": "Unauthorized OCR request."})
                return
        mime = self.headers.get_content_type()
        if mime not in MIME_EXTENSIONS:
            self.write_json(415, {"message": "Unsupported file type. Upload a PDF, JPG, or PNG."})
            return
        try:
            length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            length = 0
        if not 0 < length <= MAX_BYTES:
            self.write_json(413, {"message": "This file exceeds the 8 MB upload limit."})
            return
        sem = getattr(self.server, "work_semaphore", None)
        acquired = True if sem is None else sem.acquire(timeout=45)
        if not acquired:
            self.write_json(503, {"message": "OCR service is busy handling concurrent uploads. Please retry in a few seconds."})
            return
        self.connection.settimeout(15)
        try:
            raw_body = self.rfile.read(length)
            if self.path == "/extract-bp-sheet":
                import bp_sheet
                result = bp_sheet.extract_bp_sheet(raw_body, mime, self.server.ocr_engine, sys.modules[__name__])
                self.write_json(200, result)
                return
            doc_type = (self.headers.get("X-Document-Type") or "").strip().lower()
            attachment = doc_type in ("xray", "ecg", "other")
            result = extract(raw_body, mime, self.server.ocr_engine, attachment, doc_type=doc_type)
        except RetakeScan as error:
            self.write_json(422, {"message": str(error), "retry": True, "document_check": "retake"})
            return
        except ValueError as error:
            self.write_json(422, {"message": str(error), "document_check": "manual_review"})
            return
        except subprocess.TimeoutExpired:
            self.write_json(422, {"message": "Image OCR took too long to read this scan. Try a clearer scan or enter the results manually.",
                                  "document_check": "manual_review"})
            return
        except ImportError:
            self.write_json(422, {"message": "Install the Python requirements from README.md, or enter the fields manually.",
                                  "document_check": "manual_review"})
            return
        except Exception as error:
            print(f"Extraction stopped ({type(error).__name__}).", flush=True)
            self.write_json(422, {"message": "The report could not be read. Try a clearer scan or enter the fields manually.",
                                  "document_check": "manual_review"})
            return
        finally:
            if sem is not None:
                sem.release()
        if attachment and result["document_check"] != "wrong_document":
            is_ecg = doc_type == "ecg" or result.get("fields", {}).get("detected_type") == "ecg"
            if is_ecg:
                result.update(document_check="attachment_review", warnings=[])
            else:
                result.update(document_check="attachment_review", results=[], warnings=[])
        self.write_json(200, result)


def run():
    cli = argparse.ArgumentParser(description="Local laboratory report extraction service")
    cli.add_argument("--port", type=int, default=8765)
    cli.add_argument("--engine", choices=("auto", "paddle", "rapidocr", "tesseract"), default="auto")
    cli.add_argument("--secret", default=os.environ.get("OCR_SHARED_SECRET", ""), help="Optional shared secret required in X-OCR-Secret header")
    cli.add_argument("--max-workers", type=int, default=max(1, int(os.environ.get("OCR_MAX_WORKERS", "4"))), help="Max concurrent OCR extractions")
    args = cli.parse_args()
    with ThreadingHTTPServer(("127.0.0.1", args.port), Handler) as server:
        server.ocr_engine = args.engine
        server.shared_secret = (args.secret or "").strip()
        server.max_concurrent = max(1, args.max_workers)
        server.work_semaphore = threading.BoundedSemaphore(server.max_concurrent)
        active = resolve_image_engine(args.engine)
        auth_note = "enabled" if server.shared_secret else "open-local"
        print(f"Clinic OCR ready at http://127.0.0.1:{args.port} (engine={active}, auth={auth_note}, workers={server.max_concurrent})", flush=True)
        server.serve_forever()


if __name__ == "__main__":
    run()
