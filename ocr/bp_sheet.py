"""Daily BP Rounds sheet extraction (digital PDF first, then RapidOCR/configured OCR).

Preserves page number and vertical row position (y_norm) for every extracted row so each
employee name/ID stays strictly attached to its own systolic/diastolic reading, supports
both combined BP columns ("118/76") and separate Systolic / Diastolic columns, supports
multiple office/division sections per page, leaves unclear digits blank for review,
rejects blurry/blank scans with RetakeScan, and rejects clearly unrelated documents.
"""

from __future__ import annotations

from base64 import b64encode
from contextlib import closing
from datetime import datetime
from io import BytesIO
from pathlib import Path
from statistics import median
from tempfile import TemporaryDirectory
import re


# Known DepEd RO I division / office heading patterns (including common clinic shorthands).
OFFICE_HEADING_RE = re.compile(
    r"^(?:(?:office|division|unit|section|department|dept)\s*[:\-–—]\s*)?"
    r"("
    r"ict\s*u(?:nit)?|ictu|ord\s*[-–—/]?\s*ict(?:\s*unit)?|information\s+and\s+communications?\s+tech(?:nology)?|"
    r"clmd|curriculum(?:\s+(?:implementation|&\s*learning\s+management))?(?:\s+division)?|"
    r"lrms|neap(?:-?r1)?|"
    r"essd|education\s+support\s+services?(?:\s+division)?|"
    r"qad|quality\s+assurance(?:\s+division)?|"
    r"fin(?:ance)?(?:\s+division)?|"
    r"hrdd|human\s+resources?(?:\s+development)?(?:\s+division)?|"
    r"ftad|field\s+technical\s+assistance(?:\s+division)?|"
    r"pprd|policy\s+planning(?:\s*(?:&|and)\s*research)?(?:\s+division)?|"
    r"oard|office\s+of\s+the\s+assistant\s+regional\s+director|"
    r"ord(?:\s*[-–—]\s*(?:legal|pau|public\s+affairs|ict)(?:\s+unit)?)?|office\s+of\s+the\s+regional\s+director|"
    r"legal\s+unit|public\s+affairs(?:\s+unit)?|pau|"
    r"admin(?:istrative)?(?:\s+division)?|"
    r"(?:admin\s*[-–—/]\s*)?(?:asset\s+management|cash(?:\s+section)?|general\s+services(?:\s+unit)?|gsu|"
    r"payroll(?:\s+services)?(?:\s+unit)?|procurement(?:\s+unit)?|records(?:\s+section)?)"
    r")(?:\s*\([A-Za-z0-9\- ]{2,14}\))?\s*$",
    re.IGNORECASE,
)

PREFIXED_OFFICE_RE = re.compile(
    r"^(?:office|division|unit|section|station|department)\s*[:\-–—]\s*(.+)$",
    re.IGNORECASE,
)

SHEET_TITLE_RE = re.compile(
    r"\b(?:daily\s+bp|bp\s+round|bp\s+monitoring|blood\s+pressure\s+(?:round|monitoring|log|sheet|record|tally)|"
    r"bp\s+log|bp\s+sheet|vital\s+signs?\s+(?:round|monitoring|log|sheet)|deped\s+ro\s*1|regional\s+office\s*[i1]|"
    r"department\s+of\s+education|clinic\s+health\s+unit|medical\s+unit)\b",
    re.IGNORECASE,
)

FOOTER_NOISE_RE = re.compile(
    r"^(?:prepared\s+by|noted\s+by|checked\s+by|verified\s+by|recorded\s+by|signature|nurse\s+on\s+duty|"
    r"page\s+\d+|printed\s+on|remarks?\s*:|total\s*:|nothing\s+follows)",
    re.IGNORECASE,
)

UNRELATED_LAB_RE = re.compile(
    r"\b(?:total\s+cholesterol|triglycerides|hdl\b|ldl\b|hemoglobin|hematocrit|platelet|leukocytes|"
    r"urinalysis|specific\s+gravity|creatinine|sgpt|sgot|radiology|pulmonary\s+infiltrates|"
    r"costophrenic|sinus\s+rhythm|qrs\s+duration|qtc|invoice\s+no|official\s+receipt|vat\s+reg|"
    r"purchase\s+order|memorandum\s+no|travel\s+order)\b",
    re.IGNORECASE,
)

EMP_ID_RE = re.compile(r"\b(?:DEMO|EMP|DEPED|RO1|ID)[-_]?\d{3,7}\b", re.IGNORECASE)
PURE_BP_RE = re.compile(r"^(?P<sys>\d{2,3})\s*[/\\|]\s*(?P<dia>\d{2,3})(?:\s*mm\s*hg)?$", re.IGNORECASE)
INLINE_BP_RE = re.compile(r"(?<![\d/])(?P<sys>\d{2,3})\s*[/\\]\s*(?P<dia>\d{2,3})(?!\s*[/\\]\s*\d)(?:\s*mm\s*hg)?", re.IGNORECASE)
UNCLEAR_BP_RE = re.compile(
    r"(?:"
    r"(?P<s1>[0-9?*_#xXoOlI]{1,4})\s*[/\\]\s*(?P<d1>[0-9?*_#xXoOlI]{1,4})|"
    r"(?P<s2>\d{2,3})\s*[/\\]\s*$|"
    r"^[/\\]\s*(?P<d2>\d{2,3})"
    r")",
    re.IGNORECASE,
)
TIME_RE = re.compile(r"\b(?P<h>[01]?\d|2[0-3]):(?P<m>[0-5]\d)(?:\s*(?P<ap>am|pm))?\b", re.IGNORECASE)
PULSE_INLINE_RE = re.compile(r"\b(?:pr|hr|pulse)\s*[:=]?\s*(\d{2,3})\b|\b(\d{2,3})\s*bpm\b", re.IGNORECASE)

MONTHS = {
    "jan": 1, "january": 1, "feb": 2, "february": 2, "mar": 3, "march": 3,
    "apr": 4, "april": 4, "may": 5, "jun": 6, "june": 6, "jul": 7, "july": 7,
    "aug": 8, "august": 8, "sep": 9, "sept": 9, "september": 9,
    "oct": 10, "october": 10, "nov": 11, "november": 11, "dec": 12, "december": 12,
}


# --- 1. Date, Time & Physiological Range Validators ---


def parse_sheet_date(text: str) -> str | None:
    """Extract an unambiguous YYYY-MM-DD measurement date from a header or date line."""
    s = (text or "").strip()
    if not s:
        return None

    # 1. ISO YYYY-MM-DD or YYYY/MM/DD
    m = re.search(r"\b(20\d{2}|19\d{2})[-/](0?[1-9]|1[0-2])[-/](0?[1-9]|[12]\d|3[01])\b", s)
    if m:
        try:
            return datetime(int(m.group(1)), int(m.group(2)), int(m.group(3))).strftime("%Y-%m-%d")
        except ValueError:
            pass

    # 2. Month name: "Dec 10, 2026", "December 10 2026"
    m = re.search(r"\b([A-Za-z]{3,9})\.?\s+(0?[1-9]|[12]\d|3[01])(?:st|nd|rd|th)?,?\s+(20\d{2}|19\d{2})\b", s)
    if m and m.group(1).lower() in MONTHS:
        try:
            return datetime(int(m.group(3)), MONTHS[m.group(1).lower()], int(m.group(2))).strftime("%Y-%m-%d")
        except ValueError:
            pass

    # 3. Day-Month-Year: "10 Dec 2026", "10-Dec-2026"
    m = re.search(r"\b(0?[1-9]|[12]\d|3[01])[-\s]+([A-Za-z]{3,9})\.?[-\s,]+(20\d{2}|19\d{2})\b", s)
    if m and m.group(2).lower() in MONTHS:
        try:
            return datetime(int(m.group(3)), MONTHS[m.group(2).lower()], int(m.group(1))).strftime("%Y-%m-%d")
        except ValueError:
            pass

    # 4. Numeric MM/DD/YYYY or DD/MM/YYYY when labeled with Date or unambiguous (one side > 12)
    m = re.search(r"(?:date\s*[:\-]?\s*)?\b(0?[1-9]|[12]\d|3[01])[-/](0?[1-9]|[12]\d|3[01])[-/](20\d{2}|19\d{2})\b", s, re.IGNORECASE)
    if m:
        a, b, yr = int(m.group(1)), int(m.group(2)), int(m.group(3))
        if a <= 12 and b > 12:
            try:
                return datetime(yr, a, b).strftime("%Y-%m-%d")
            except ValueError:
                pass
        elif b <= 12 and a > 12:
            try:
                return datetime(yr, b, a).strftime("%Y-%m-%d")
            except ValueError:
                pass
        elif a <= 12 and b <= 12 and re.search(r"\bdate\b", s, re.IGNORECASE):
            # Philippine DepEd forms default to MM/DD/YYYY when explicitly labeled "Date:"
            try:
                return datetime(yr, a, b).strftime("%Y-%m-%d")
            except ValueError:
                pass
    return None


def normalize_time_str(h_str: str, m_str: str, ap: str | None) -> str:
    h = int(h_str)
    m = int(m_str)
    if ap:
        ap_l = ap.lower()
        if ap_l == "pm" and h < 12:
            h += 12
        elif ap_l == "am" and h == 12:
            h = 0
    if 0 <= h <= 23 and 0 <= m <= 59:
        return f"{h:02d}:{m:02d}"
    return ""


def valid_bp_pair(sys_v: int | None, dia_v: int | None) -> bool:
    if sys_v is None or dia_v is None:
        return False
    return 60 <= sys_v <= 260 and 35 <= dia_v <= 160 and sys_v > dia_v


def valid_sys(val: int | None) -> bool:
    return val is not None and 60 <= val <= 260


def valid_dia(val: int | None) -> bool:
    return val is not None and 35 <= val <= 160


def valid_pulse(val: int | None) -> bool:
    return val is not None and 35 <= val <= 220


# --- 2. Positioned Token Extraction (Digital PDF First, Image OCR Fallback) ---


def _extract_pdf_page_tokens(reader_page, page_num: int) -> tuple[list[dict], str]:
    """Extract positioned text runs from a digital PDF page via pypdf visitor_text."""
    page_h = float(reader_page.mediabox.height or 792.0)
    page_w = float(reader_page.mediabox.width or 612.0)
    tokens: list[dict] = []

    def visitor(text, cm, tm, font_dict, font_size):
        raw = (text or "").replace("\r", "").replace("\n", " ")
        if not raw.strip():
            return
        # Effective position from transformation matrix (tm[4], tm[5])
        tx = float(tm[4]) if tm and len(tm) >= 6 else 0.0
        ty = float(tm[5]) if tm and len(tm) >= 6 else 0.0
        if cm and len(cm) >= 6 and tx == 0.0 and ty == 0.0:
            tx, ty = float(cm[4]), float(cm[5])
        y_top = max(0.0, page_h - ty)
        h = max(8.0, float(font_size or 10.0))
        # Split long multi-space chunks into separate column tokens when a single PDF show-string spans columns
        parts = re.split(r"(\s{3,})", raw)
        char_w = max(3.5, h * 0.52)
        cursor_x = tx
        for part in parts:
            if not part:
                continue
            if part.strip():
                t_clean = part.strip()
                lead_sp = len(part) - len(part.lstrip(" "))
                x0 = cursor_x + lead_sp * char_w
                w = max(char_w, len(t_clean) * char_w)
                tokens.append({
                    "x0": x0,
                    "x1": x0 + w,
                    "xc": x0 + w / 2.0,
                    "y": y_top,
                    "h": h,
                    "text": t_clean,
                    "conf": 0.99,
                    "page": page_num,
                    "y_norm": round(min(1.0, max(0.0, y_top / max(page_h, 1.0))), 4),
                    "page_w": page_w,
                })
            cursor_x += len(part) * char_w

    plain_text = reader_page.extract_text(visitor_text=visitor) or ""
    return tokens, plain_text


def _rapidocr_bp_tokens(image_rgb, model, page_num: int) -> tuple[list[dict], float]:
    """Run RapidOCR on an RGB numpy array and return positioned token dicts + mean confidence."""
    img_h, img_w = image_rgb.shape[:2]
    raw_res, _ = model(image_rgb)
    tokens: list[dict] = []
    confs: list[float] = []
    if not raw_res:
        return tokens, 0.0

    for item in raw_res:
        if len(item) < 3:
            continue
        box, txt, conf = item[0], (item[1] or "").strip(), float(item[2])
        if not txt or not box or len(box) < 4:
            continue
        xs = [float(p[0]) for p in box]
        ys = [float(p[1]) for p in box]
        x0, x1 = min(xs), max(xs)
        y0, y1 = min(ys), max(ys)
        yc = (y0 + y1) / 2.0
        h = max(8.0, y1 - y0)
        tokens.append({
            "x0": x0,
            "x1": x1,
            "xc": (x0 + x1) / 2.0,
            "y": yc,
            "h": h,
            "text": txt,
            "conf": conf,
            "page": page_num,
            "y_norm": round(min(1.0, max(0.0, yc / max(img_h, 1.0))), 4),
            "page_w": float(img_w),
        })
        confs.append(conf)
    mean_c = sum(confs) / len(confs) if confs else 0.0
    return tokens, mean_c


def _score_bp_tokens(tokens: list[dict]) -> tuple[int, int, float]:
    """Score orientation/preprocessing candidate by valid BP hits, token count, and mean confidence."""
    bp_hits = 0
    for tk in tokens:
        if INLINE_BP_RE.search(tk["text"]):
            bp_hits += 1
    mean_c = sum(t["conf"] for t in tokens) / max(len(tokens), 1)
    return (bp_hits, len(tokens), mean_c)


def _extract_image_page_tokens(path: Path, setting: str, work: Path, page_num: int, srv) -> tuple[list[dict], str]:
    """Normalize image, verify scan quality, auto-orient/deskew, and extract positioned tokens."""
    normalized = work / f"bp-page-{page_num}-clean.png"
    srv.prepare_image(path, normalized)
    active = srv.resolve_image_engine(setting)

    if active == "rapidocr":
        import numpy as np
        from PIL import Image, ImageOps

        with Image.open(normalized) as img_src:
            img = ImageOps.exif_transpose(img_src).convert("RGB")
            # Upscale small photos cleanly so fine printed/handwritten digits are sharp
            if img.width < 1500:
                scale = min(2.2, 1800.0 / max(img.width, 1))
                img = img.resize((round(img.width * scale), round(img.height * scale)), Image.Resampling.LANCZOS)
            base_rgb = np.array(img)

        model = srv.rapidocr_model()
        best_tokens, _ = _rapidocr_bp_tokens(base_rgb, model, page_num)
        best_score = _score_bp_tokens(best_tokens)

        # Check coarse 90/270/180 rotation if upright produced few tokens or zero BP hits
        if best_score[0] == 0 and len(best_tokens) < 40:
            for rot in (90, 270, 180):
                cand_rgb = np.ascontiguousarray(np.rot90(base_rgb, k=rot // 90))
                cand_tokens, _ = _rapidocr_bp_tokens(cand_rgb, model, page_num)
                cand_score = _score_bp_tokens(cand_tokens)
                if cand_score > best_score:
                    best_tokens, best_score = cand_tokens, cand_score
                    base_rgb = cand_rgb

        # Gentle deskew if baseline skew is between 1.2 and 14 deg
        raw_res, _ = model(base_rgb)
        skew_deg, _ = srv.estimate_box_skew_degrees(raw_res)
        if 1.2 <= abs(skew_deg) <= 14.0:
            deskewed = srv.rotate_rgb_white(base_rgb, skew_deg)
            cand_tokens, _ = _rapidocr_bp_tokens(deskewed, model, page_num)
            if _score_bp_tokens(cand_tokens) >= best_score:
                best_tokens = cand_tokens

        joined = " ".join(t["text"] for t in best_tokens)
        srv.check_readable_ocr_text(joined)
        return best_tokens, "rapidocr"

    # Fallback: text-only engines (paddleocr or tesseract) converted into synthetic row tokens
    text, engine, _ = srv.image_text(path, setting, work, attachment=False)
    lines = text.splitlines()
    tokens: list[dict] = []
    total = max(len(lines), 1)
    for idx, line in enumerate(lines):
        if not line.strip():
            continue
        col_parts = re.split(r"(\s{2,})", line)
        x = 10.0
        for cp in col_parts:
            if cp.strip():
                w = len(cp.strip()) * 8.0
                tokens.append({
                    "x0": x, "x1": x + w, "xc": x + w / 2.0,
                    "y": float(idx * 20 + 10), "h": 14.0,
                    "text": cp.strip(), "conf": 0.90,
                    "page": page_num,
                    "y_norm": round((idx + 0.5) / total, 4),
                    "page_w": 1000.0,
                })
            x += len(cp) * 8.0
    return tokens, engine


# --- 3. Row Clustering, Column Header Detection & Cell Parsing ---


def _group_tokens_into_rows(tokens: list[dict]) -> list[list[dict]]:
    """Cluster tokens on one page into strictly aligned horizontal rows."""
    if not tokens:
        return []
    med_h = median(t["h"] for t in tokens)
    y_tol = max(6.0, med_h * 0.58)

    rows: list[list[dict]] = []
    row_ys: list[float] = []
    for tok in sorted(tokens, key=lambda t: (t["y"], t["x0"])):
        placed = False
        if rows and abs(tok["y"] - row_ys[-1]) <= y_tol:
            rows[-1].append(tok)
            row_ys[-1] = sum(t["y"] for t in rows[-1]) / len(rows[-1])
            placed = True
        if not placed:
            rows.append([tok])
            row_ys.append(tok["y"])

    for r in rows:
        r.sort(key=lambda t: t["x0"])
    return rows


def _detect_column_header(row_tokens: list[dict]) -> dict | None:
    """Detect a table column header row and record exact x-centers of columns."""
    joined = " ".join(t["text"] for t in row_tokens)
    joined_split = re.sub(r"([a-z])([A-Z])", r"\1 \2", joined)
    low = joined_split.lower()
    has_name = bool(re.search(r"\b(?:name|employee|personnel|staff)\b", low))
    has_bp = bool(re.search(r"\b(?:bp|blood\s*pressure|reading)\b", low))
    has_sys = bool(re.search(r"\b(?:systolic|sys\.?)\b", low))
    has_dia = bool(re.search(r"\b(?:diastolic|dia\.?)\b", low))
    if not ((has_sys and has_dia) or (has_name and (has_bp or has_sys)) or (has_bp and re.search(r"\b(?:time|pulse|pr|id|no\.?)\b", low))):
        return None

    cols: dict[str, float | None] = {
        "mode": "split" if (has_sys and has_dia) else "combined",
        "id_x": None, "name_x": None, "bp_x": None,
        "sys_x": None, "dia_x": None, "pulse_x": None, "time_x": None,
    }
    # Only record x-centers when column headers appear as distinct tokens (not one merged PDF line)
    if len(row_tokens) >= 2:
        for tok in row_tokens:
            tl = re.sub(r"([a-z])([A-Z])", r"\1 \2", tok["text"].strip()).lower()
            xc = tok["xc"]
            if re.search(r"\b(?:emp(?:loyee)?\s*id|id\s*no\.?|emp\s*no\.?|^id$)\b", tl):
                cols["id_x"] = xc
            elif re.search(r"\b(?:name|employee|personnel|staff)\b", tl):
                cols["name_x"] = xc
            elif re.search(r"\b(?:systolic|sys\.?)\b", tl):
                cols["sys_x"] = xc
            elif re.search(r"\b(?:diastolic|dia\.?)\b", tl):
                cols["dia_x"] = xc
            elif re.search(r"\b(?:bp|blood\s*pressure|reading)\b", tl):
                cols["bp_x"] = xc
            elif re.search(r"\b(?:pulse|pr|hr|bpm)\b", tl):
                cols["pulse_x"] = xc
            elif re.search(r"\btime\b", tl):
                cols["time_x"] = xc
    return cols


def _clean_name_text(raw: str) -> str:
    s = re.sub(r"^\s*\d{1,2}\s*[.)\-:]\s*", "", raw.strip())
    s = re.sub(r"\s+", " ", s).strip(" ,;:-|_")
    return s


def _looks_like_person_name(text: str) -> bool:
    clean = _clean_name_text(text)
    if len(clean) < 3 or len(clean) > 90:
        return False
    if FOOTER_NOISE_RE.search(clean) or SHEET_TITLE_RE.search(clean):
        return False
    if OFFICE_HEADING_RE.match(clean):
        return False
    letters = re.findall(r"[A-Za-z]", clean)
    digits = re.findall(r"\d", clean)
    if len(letters) < 3 or len(digits) > 2:
        return False
    return True


def _parse_bp_cell_tokens(tokens: list[dict], cols: dict | None) -> dict:
    """Parse BP (combined or split), optional employee ID, time, pulse, and name from one row."""
    row_text = " ".join(t["text"] for t in tokens).strip()
    page_num = tokens[0]["page"]
    y_norm = tokens[0]["y_norm"]

    # Skip obvious headers/footers/titles/date-only rows
    if FOOTER_NOISE_RE.match(row_text) or SHEET_TITLE_RE.search(row_text):
        return {"kind": "meta", "text": row_text, "date": parse_sheet_date(row_text)}

    # Check explicit office heading ("Office: ICT U") or known DepEd alias without any BP reading
    has_any_bp_slash = bool(INLINE_BP_RE.search(row_text) or re.search(r"\d\s*[/\\]\s*[0-9?*_#]", row_text))
    pref_m = PREFIXED_OFFICE_RE.match(row_text)
    if pref_m and not has_any_bp_slash:
        heading_val = pref_m.group(1).strip(" :-–—")
        # Strip inline Date: ... if placed on the same line as Office:
        inline_dt = parse_sheet_date(heading_val)
        heading_clean = re.sub(r"\bdate\s*[:\-]?\s*.*$", "", heading_val, flags=re.IGNORECASE).strip(" |·:-–—")
        if heading_clean:
            return {"kind": "office", "heading": heading_clean, "date": inline_dt}

    row_text_split = re.sub(r"([a-z])([A-Z])", r"\1 \2", row_text)
    if not has_any_bp_slash and OFFICE_HEADING_RE.match(row_text_split.strip(" :-–—|")):
        return {"kind": "office", "heading": row_text_split.strip(" :-–—|"), "date": None}

    # Check if this is purely a Date line ("Date: December 10, 2026" or "Measurement Date: 2026-12-07")
    dt_only = parse_sheet_date(row_text)
    if dt_only and not has_any_bp_slash and len(re.sub(r"[^A-Za-z]", "", re.sub(r"\b(?:measurement|monitoring|date|round|measured|as\s+of|jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec|january|february|march|april|june|july|august|september|october|november|december)\b", "", row_text_split, flags=re.IGNORECASE))) < 4:
        return {"kind": "date", "date": dt_only}

    # Extract optional Employee ID token(s)
    emp_no = ""
    id_tok_indices: set[int] = set()
    for i, tk in enumerate(tokens):
        em = EMP_ID_RE.search(tk["text"])
        if em:
            emp_no = em.group(0).upper()
            id_tok_indices.add(i)
            break

    # Extract optional Time token(s)
    measured_time = ""
    time_tok_indices: set[int] = set()
    for i, tk in enumerate(tokens):
        tm = TIME_RE.search(tk["text"])
        if tm:
            measured_time = normalize_time_str(tm.group("h"), tm.group("m"), tm.group("ap"))
            if measured_time:
                time_tok_indices.add(i)
                break

    # Extract optional inline Pulse ("PR 72", "72 bpm")
    pulse: int | None = None
    pulse_tok_indices: set[int] = set()
    for i, tk in enumerate(tokens):
        pm = PULSE_INLINE_RE.search(tk["text"])
        if pm:
            pv = int(pm.group(1) or pm.group(2))
            if valid_pulse(pv):
                pulse = pv
                pulse_tok_indices.add(i)
                break

    sys_v: int | None = None
    dia_v: int | None = None
    raw_bp = ""
    unclear = False
    bp_tok_indices: set[int] = set()
    min_bp_conf = 1.0

    # --- Strategy A: Separate Systolic / Diastolic columns when header detected ---
    if cols and cols.get("mode") == "split" and cols.get("sys_x") is not None and cols.get("dia_x") is not None:
        sys_x = float(cols["sys_x"])
        dia_x = float(cols["dia_x"])
        col_gap = abs(dia_x - sys_x)
        tol_x = max(38.0, col_gap * 0.48)
        pulse_x = float(cols["pulse_x"]) if cols.get("pulse_x") is not None else None

        sys_raw = ""
        dia_raw = ""
        for i, tk in enumerate(tokens):
            if i in id_tok_indices or i in time_tok_indices or i in pulse_tok_indices:
                continue
            txt = tk["text"].strip()
            xc = tk["xc"]
            # Check if token falls under Systolic column
            if abs(xc - sys_x) <= tol_x and abs(xc - sys_x) <= abs(xc - dia_x):
                sys_raw = txt
                bp_tok_indices.add(i)
                min_bp_conf = min(min_bp_conf, tk["conf"])
                if re.fullmatch(r"\d{2,3}", txt) and tk["conf"] >= 0.72:
                    cand = int(txt)
                    if valid_sys(cand):
                        sys_v = cand
                    else:
                        unclear = True
                elif re.search(r"[0-9?*_#]", txt):
                    unclear = True
            elif abs(xc - dia_x) <= tol_x and abs(xc - dia_x) < abs(xc - sys_x):
                dia_raw = txt
                bp_tok_indices.add(i)
                min_bp_conf = min(min_bp_conf, tk["conf"])
                if re.fullmatch(r"\d{2,3}", txt) and tk["conf"] >= 0.72:
                    cand = int(txt)
                    if valid_dia(cand):
                        dia_v = cand
                    else:
                        unclear = True
                elif re.search(r"[0-9?*_#]", txt):
                    unclear = True
            elif pulse_x is not None and pulse is None and abs(xc - pulse_x) <= max(38.0, col_gap * 0.55):
                if re.fullmatch(r"\d{2,3}", txt):
                    pv = int(txt)
                    if valid_pulse(pv):
                        pulse = pv
                        pulse_tok_indices.add(i)

        if sys_raw or dia_raw:
            raw_bp = f"{sys_raw or '?'} / {dia_raw or '?'}"
            if sys_v is not None and dia_v is not None and not valid_bp_pair(sys_v, dia_v):
                sys_v, dia_v, unclear = None, None, True
            elif (sys_v is None) ^ (dia_v is None):
                unclear = True

    # --- Strategy A2: Sequential split Systolic / Diastolic when PDF merged row into one string ---
    inline_split_name_override: str | None = None
    if not bp_tok_indices and cols and cols.get("mode") == "split":
        # Strip known ID, time, and pulse substrings from row_text so only Name + SYS + DIA remain
        scrubbed = row_text
        if emp_no:
            scrubbed = re.sub(re.escape(emp_no), " ", scrubbed, count=1, flags=re.IGNORECASE)
        if measured_time:
            scrubbed = TIME_RE.sub(" ", scrubbed, count=1)
        if pulse is not None:
            scrubbed = PULSE_INLINE_RE.sub(" ", scrubbed, count=1)
        scrubbed = re.sub(r"\b[A-Za-z0-9]{1,3}\s*bpm\b", " ", scrubbed, flags=re.IGNORECASE)
        scrubbed = re.sub(r"\s+", " ", scrubbed).strip()
        m_pair = re.search(r"^(?P<name>.+?)\s+(?P<sys>\d{2,3})\s+(?P<dia>\d{2,3})(?:\s*mm\s*hg)?$", scrubbed, re.IGNORECASE)
        if m_pair:
            sv, dv = int(m_pair.group("sys")), int(m_pair.group("dia"))
            raw_bp = f"{sv} / {dv}"
            bp_tok_indices.add(0)
            inline_split_name_override = _clean_name_text(m_pair.group("name"))
            if valid_bp_pair(sv, dv):
                sys_v, dia_v = sv, dv
            else:
                unclear = True

    # --- Strategy B: Combined BP ("118/76", split "118" "/" "76", or unclear "1?8/76") ---
    if not bp_tok_indices:
        # 1. Single-token exact BP pair
        for i, tk in enumerate(tokens):
            if i in id_tok_indices or i in time_tok_indices or i in pulse_tok_indices:
                continue
            bm = INLINE_BP_RE.search(tk["text"])
            if bm:
                raw_bp = bm.group(0).strip()
                bp_tok_indices.add(i)
                min_bp_conf = min(min_bp_conf, tk["conf"])
                if tk["conf"] < 0.72:
                    unclear = True
                else:
                    sv, dv = int(bm.group("sys")), int(bm.group("dia"))
                    if valid_bp_pair(sv, dv):
                        sys_v, dia_v = sv, dv
                    else:
                        unclear = True
                break

        # 2. Adjacent tokens forming "118" + "/" + "76" or "118/" + "76"
        if not bp_tok_indices:
            for i in range(len(tokens)):
                if i in id_tok_indices or i in time_tok_indices:
                    continue
                t0 = tokens[i]["text"].strip()
                if i + 2 < len(tokens) and tokens[i + 1]["text"].strip() in ("/", "\\", "|"):
                    t2 = tokens[i + 2]["text"].strip()
                    comb = f"{t0}/{t2}"
                    bm = PURE_BP_RE.match(comb)
                    if bm or re.search(r"[0-9?*_#]", t0) and re.search(r"[0-9?*_#]", t2):
                        raw_bp = comb
                        bp_tok_indices.update({i, i + 1, i + 2})
                        min_bp_conf = min(tokens[i]["conf"], tokens[i + 2]["conf"])
                        if bm and min_bp_conf >= 0.72:
                            sv, dv = int(bm.group("sys")), int(bm.group("dia"))
                            if valid_bp_pair(sv, dv):
                                sys_v, dia_v = sv, dv
                            else:
                                unclear = True
                        else:
                            unclear = True
                        break
                if i + 1 < len(tokens) and (t0.endswith("/") or tokens[i + 1]["text"].strip().startswith("/")):
                    comb = f"{t0}{tokens[i + 1]['text'].strip()}"
                    bm = PURE_BP_RE.match(comb)
                    if bm or (re.search(r"[0-9?*_#]", comb) and "/" in comb):
                        raw_bp = comb
                        bp_tok_indices.update({i, i + 1})
                        min_bp_conf = min(tokens[i]["conf"], tokens[i + 1]["conf"])
                        if bm and min_bp_conf >= 0.72:
                            sv, dv = int(bm.group("sys")), int(bm.group("dia"))
                            if valid_bp_pair(sv, dv):
                                sys_v, dia_v = sv, dv
                            else:
                                unclear = True
                        else:
                            unclear = True
                        break

        # 3. Single-token unclear BP like "1?8/76", "12O/80", "118/", "/76"
        if not bp_tok_indices:
            for i, tk in enumerate(tokens):
                if i in id_tok_indices or i in time_tok_indices or i in pulse_tok_indices:
                    continue
                txt = tk["text"].strip()
                if "/" not in txt and "\\" not in txt:
                    continue
                if parse_sheet_date(txt):
                    continue
                um = UNCLEAR_BP_RE.search(txt)
                if um:
                    raw_bp = txt
                    bp_tok_indices.add(i)
                    unclear = True
                    # Preserve the clean half if one side is completely legible and high confidence!
                    if tk["conf"] >= 0.75:
                        s_raw = um.group("s1") or um.group("s2") or ""
                        d_raw = um.group("d1") or um.group("d2") or ""
                        if re.fullmatch(r"\d{2,3}", s_raw) and valid_sys(int(s_raw)):
                            sys_v = int(s_raw)
                        if re.fullmatch(r"\d{2,3}", d_raw) and valid_dia(int(d_raw)):
                            dia_v = int(d_raw)
                        if sys_v is not None and dia_v is not None and not valid_bp_pair(sys_v, dia_v):
                            sys_v, dia_v = None, None
                    break

        # Check optional Pulse column after combined BP
        if bp_tok_indices and pulse is None and cols and cols.get("pulse_x") is not None:
            px = float(cols["pulse_x"])
            for i, tk in enumerate(tokens):
                if i in bp_tok_indices or i in id_tok_indices or i in time_tok_indices:
                    continue
                if abs(tk["xc"] - px) <= 45.0 and re.fullmatch(r"\d{2,3}", tk["text"].strip()):
                    pv = int(tk["text"].strip())
                    if valid_pulse(pv):
                        pulse = pv
                        pulse_tok_indices.add(i)
                        break

    # Collect remaining tokens for the employee name (strip embedded BP / ID / time / pulse noise)
    if inline_split_name_override is not None:
        raw_name = inline_split_name_override
    else:
        name_parts: list[str] = []
        for i, tk in enumerate(tokens):
            if i in id_tok_indices or i in time_tok_indices or i in pulse_tok_indices:
                continue
            t_val = tk["text"].strip()
            if i in bp_tok_indices:
                # If BP was inline inside the same token as the name (e.g. "Mara Santos 118/76"), keep the name prefix!
                if raw_bp and raw_bp in t_val:
                    leftover = t_val.replace(raw_bp, " ").strip()
                    if leftover and not re.fullmatch(r"[\d/\\\-.,:;]+", leftover):
                        name_parts.append(leftover)
                continue
            # Skip leading row numbers ("1.", "2)", "03")
            if not name_parts and re.fullmatch(r"\d{1,2}[.)]?", t_val):
                continue
            # Skip standalone "mmHg" or OCR-mangled pulse fragments ("F6 bpm")
            if re.fullmatch(r"mm\s*hg", t_val, re.IGNORECASE) or re.fullmatch(r"[A-Za-z0-9]{1,3}\s*bpm", t_val, re.IGNORECASE):
                continue
            t_val = re.sub(r"\b[A-Za-z0-9]{1,3}\s*bpm\b", " ", t_val, flags=re.IGNORECASE).strip()
            if t_val:
                name_parts.append(t_val)
        raw_name = _clean_name_text(" ".join(name_parts))

    # Decide if this is a data row vs. potential unfamiliar office heading
    has_bp_evidence = bool(bp_tok_indices) or (sys_v is not None) or (dia_v is not None) or unclear
    if has_bp_evidence and (raw_name != "" or emp_no != ""):
        return {
            "kind": "row",
            "page_num": page_num,
            "y_norm": y_norm,
            "raw_name": raw_name,
            "raw_employee_no": emp_no,
            "raw_bp_text": raw_bp,
            "systolic": sys_v,
            "diastolic": dia_v,
            "pulse": pulse,
            "measured_time": measured_time,
            "unclear_digits": bool(unclear or sys_v is None or dia_v is None),
        }

    # Could be an unfamiliar standalone office heading (short text, no digits/BP)
    if not has_bp_evidence and not emp_no and 2 <= len(row_text) <= 70 and not re.search(r"\d{2,}", row_text):
        return {"kind": "candidate_heading", "heading": row_text.strip(" :-–—|"), "page_num": page_num, "y_norm": y_norm}

    return {"kind": "ignore", "text": row_text}


# --- 4. Multi-Division Sheet Assembly & HTTP Entry Point ---


def parse_bp_sheet_pages(pages_tokens: list[list[dict]], engine: str) -> dict:
    """Assemble structured divisions + rows from positioned tokens across 1..5 pages."""
    all_text = "\n".join(" ".join(t["text"] for t in pt) for pt in pages_tokens)
    has_sheet_signal = bool(
        SHEET_TITLE_RE.search(all_text)
        or re.search(r"\b(?:blood\s+pressure|systolic|diastolic|bp\s*[:/(])\b", all_text, re.IGNORECASE)
        or OFFICE_HEADING_RE.search(all_text)
    )

    sheet_date: str | None = None
    divisions: list[dict] = []
    current_div: dict | None = None
    warnings: list[str] = []

    def start_division(heading: str, div_date: str | None = None) -> dict:
        nonlocal current_div
        d = {
            "raw_heading": heading.strip(),
            "measurement_date": div_date or sheet_date,
            "rows": [],
        }
        divisions.append(d)
        current_div = d
        return d

    for page_tokens in pages_tokens:
        rows = _group_tokens_into_rows(page_tokens)
        cols: dict | None = None
        classified: list[dict] = []

        for r_toks in rows:
            hdr = _detect_column_header(r_toks)
            if hdr is not None:
                classified.append({"kind": "col_header", "cols": hdr})
                continue
            classified.append(_parse_bp_cell_tokens(r_toks, cols))
            if classified[-1]["kind"] == "col_header":
                cols = classified[-1]["cols"]

        # Second pass with active column header state & lookahead for unfamiliar headings
        cols = None
        parsed_events: list[dict] = []
        for idx, r_toks in enumerate(rows):
            hdr = _detect_column_header(r_toks)
            if hdr is not None:
                cols = hdr
                parsed_events.append({"kind": "col_header", "cols": hdr})
                continue
            parsed_events.append(_parse_bp_cell_tokens(r_toks, cols))

        for idx, ev in enumerate(parsed_events):
            k = ev["kind"]
            if k == "meta":
                if ev.get("date") and not sheet_date:
                    sheet_date = ev["date"]
                continue
            if k == "date":
                if not sheet_date:
                    sheet_date = ev["date"]
                if current_div is not None and not current_div["measurement_date"]:
                    current_div["measurement_date"] = ev["date"]
                continue
            if k == "office":
                if ev.get("date") and not sheet_date:
                    sheet_date = ev["date"]
                start_division(ev["heading"], ev.get("date"))
                continue
            if k == "candidate_heading":
                # Treat an unfamiliar standalone line as a new office heading if followed soon by a column header or BP row
                look = parsed_events[idx + 1 : idx + 3]
                if any(nxt["kind"] in ("col_header", "row") for nxt in look):
                    cand_h = ev["heading"]
                    if not re.search(r"^(?:no\.?|#|name|employee|bp|blood\s+pressure|remarks?)$", cand_h, re.IGNORECASE):
                        start_division(cand_h, None)
                continue
            if k == "row":
                if current_div is None:
                    start_division("", sheet_date)
                current_div["rows"].append({
                    "page_num": ev["page_num"],
                    "y_norm": ev["y_norm"],
                    "raw_name": ev["raw_name"],
                    "raw_employee_no": ev["raw_employee_no"],
                    "raw_bp_text": ev["raw_bp_text"],
                    "systolic": ev["systolic"],
                    "diastolic": ev["diastolic"],
                    "pulse": ev["pulse"],
                    "measured_time": ev["measured_time"],
                    "unclear_digits": ev["unclear_digits"],
                })

    # Drop empty divisions (except if user had explicit heading with 0 rows and no other rows)
    non_empty_divs = [d for d in divisions if d["rows"]]
    total_rows = sum(len(d["rows"]) for d in non_empty_divs)

    # Propagate sheet_date into any division that lacked its own date
    if sheet_date:
        for d in non_empty_divs:
            if not d["measurement_date"]:
                d["measurement_date"] = sheet_date

    # Clearly unrelated document check: lab/X-ray/ECG/invoice with zero BP rows (or heavy lab panel markers + no BP sheet title)
    unrelated_hits = len(UNRELATED_LAB_RE.findall(all_text))
    if unrelated_hits >= 2 and not SHEET_TITLE_RE.search(all_text) and total_rows == 0:
        return {
            "document_check": "wrong_document",
            "ocr_status": "wrong_document",
            "engine": engine,
            "sheet_date": None,
            "divisions": [],
            "warnings": [],
            "message": "This file looks like a clinical lab/imaging report or unrelated document rather than a Daily BP Rounds sheet. Please upload or capture a BP sheet.",
        }

    if total_rows == 0 and not has_sheet_signal:
        return {
            "document_check": "wrong_document",
            "ocr_status": "wrong_document",
            "engine": engine,
            "sheet_date": None,
            "divisions": [],
            "warnings": [],
            "message": "No BP readings or BP round headings were found. Please upload or capture a Daily BP Rounds sheet.",
        }

    if total_rows == 0:
        warnings.append("Unfamiliar BP sheet layout — opened an editable manual draft so you can enter readings beside the original.")
        return {
            "document_check": "manual_review",
            "ocr_status": "manual_draft",
            "engine": engine,
            "sheet_date": sheet_date,
            "divisions": non_empty_divs,
            "warnings": warnings,
        }

    if not sheet_date and any(not d["measurement_date"] for d in non_empty_divs):
        warnings.append("Measurement date was not printed on the sheet. Please confirm the date on each division card.")
    if any(r["unclear_digits"] for d in non_empty_divs for r in d["rows"]):
        warnings.append("Some BP digits were unclear or incomplete and were left blank for nurse review.")

    return {
        "document_check": "recognized",
        "ocr_status": "parsed",
        "engine": engine,
        "sheet_date": sheet_date,
        "divisions": non_empty_divs,
        "warnings": warnings,
    }


def extract_bp_sheet(data: bytes, mime: str, setting: str, srv) -> dict:
    """Main BP-sheet pipeline called by POST /extract-bp-sheet in ocr/server.py."""
    with TemporaryDirectory(prefix="bp-round-ocr-") as directory:
        work = Path(directory)
        if mime != "application/pdf":
            source = work / ("bp-sheet" + srv.MIME_EXTENSIONS[mime])
            source.write_bytes(data)
            tokens, engine = _extract_image_page_tokens(source, setting, work, 1, srv)
            return parse_bp_sheet_pages([tokens], engine)

        from pypdf import PdfReader
        from pypdf.errors import PdfReadError

        try:
            reader = PdfReader(BytesIO(data))
        except PdfReadError as error:
            raise srv.RetakeScan("Try again. The PDF file could not be read. Re-export or scan the BP sheet and upload again.") from error

        if reader.is_encrypted:
            raise srv.RetakeScan("Try again with an unlocked PDF.")
        page_count = len(reader.pages)
        if page_count < 1:
            raise srv.RetakeScan("Try again. The PDF has no readable pages.")
        if page_count > srv.MAX_PDF_PAGES:
            raise srv.RetakeScan(
                f"Try again. This PDF has {page_count} pages, which exceeds the five-page limit. Split the BP sheet into files of up to five pages."
            )

        pages_tokens: list[list[dict]] = []
        engine = "pdf-text"
        image_pdf = None
        # Read embedded PDF text coordinates first; fall back to rasterized image OCR on scanned pages.
        try:
            for index, page in enumerate(reader.pages):
                pdf_tokens, plain = _extract_pdf_page_tokens(page, index + 1)
                if len(plain.strip()) >= 35 and pdf_tokens:
                    pages_tokens.append(pdf_tokens)
                    continue
                if image_pdf is None:
                    import pypdfium2 as pdfium
                    image_pdf = pdfium.PdfDocument(data)
                with closing(image_pdf[index]) as pdf_page:
                    raster = work / f"bp-page-{index + 1}.png"
                    srv.render_page(pdf_page, raster, scale=3.0)
                scanned_tokens, engine = _extract_image_page_tokens(raster, setting, work, index + 1, srv)
                pages_tokens.append(scanned_tokens)
        finally:
            if image_pdf is not None:
                image_pdf.close()

        result = parse_bp_sheet_pages(pages_tokens, engine)
        try:
            import pypdfium2 as pdfium
            preview = BytesIO()
            with closing(pdfium.PdfDocument(data)) as document, closing(document[0]) as page:
                srv.render_page(page, preview, scale=1.65)
            if preview.tell() <= 2 * 1024 * 1024:
                result["preview_png"] = b64encode(preview.getvalue()).decode("ascii")
        except Exception:
            pass
        return result
