"""Generate a deterministic fictional multi-hospital evaluation dataset and answer key.

Purpose:
- Used ONLY when real de-identified hospital reports are not yet supplied for the clinic pilot.
- Produces realistic digital PDFs (embedded selectable text), flatbed-scanned image-only PDFs,
  and simulated camera photos (mild tilt, soft illumination falloff, mild JPEG compression)
  across 5 hospital layouts + 2 manual-entry-only layouts.
- Splits reports strictly by report_group into 'dev' and 'held_out' BEFORE parser tuning,
  keeping multiple captures of the same report in the same split.

Run:
  python tools/generate-fictional-eval.py
"""

import json
import math
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

OUT_DIR = Path(__file__).resolve().parent.parent / "evaluation" / "fictional"
FILES_DIR = OUT_DIR / "files"


def pdf_escape(text):
    """Escape ASCII text for a PDF literal string."""
    return text.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")


def write_digital_pdf(pdf_lines, output_path):
    """Write a clean, valid single-page PDF with embedded selectable Helvetica text.

    Each item in pdf_lines is (x_pt, y_pt, font_size, text) in standard Letter coordinates (612x792 pt).
    Using real PDF text streams ensures pypdf extracts layout-mode text without OCR, matching
    electronic LIS/hospital PDF exports.
    """
    stream_cmds = ["BT"]
    for x, y, size, text in pdf_lines:
        stream_cmds.append(f"/F1 {size} Tf")
        stream_cmds.append(f"1 0 0 1 {x} {y} Tm")
        stream_cmds.append(f"({pdf_escape(text)}) Tj")
    stream_cmds.append("ET")
    stream_bytes = ("\n".join(stream_cmds) + "\n").encode("latin-1", "replace")

    objects = [
        b"1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
        b"2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
        b"3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj\n",
        b"4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        (
            f"5 0 obj\n<< /Length {len(stream_bytes)} >>\nstream\n".encode("ascii")
            + stream_bytes
            + b"endstream\nendobj\n"
        ),
    ]

    buf = bytearray(b"%PDF-1.4\n")
    offsets = [0]
    for obj in objects:
        offsets.append(len(buf))
        buf.extend(obj)
    xref_pos = len(buf)
    buf.extend(f"xref\n0 {len(objects) + 1}\n".encode("ascii"))
    buf.extend(b"0000000000 65535 f \n")
    for off in offsets[1:]:
        buf.extend(f"{off:010d} 00000 n \n".encode("ascii"))
    buf.extend(
        f"trailer\n<< /Size {len(objects) + 1} /Root 1 0 R >>\nstartxref\n{xref_pos}\n%%EOF\n".encode("ascii")
    )
    output_path.write_bytes(bytes(buf))


def pick_font(size):
    """Choose a clear serif/sans system font (Georgia/Cambria/Calibri/Arial) to approximate printed lab reports."""
    for candidate in (
        r"C:\Windows\Fonts\georgia.ttf",
        r"C:\Windows\Fonts\times.ttf",
        r"C:\Windows\Fonts\calibri.ttf",
        r"C:\Windows\Fonts\arial.ttf",
    ):
        if Path(candidate).is_file():
            return ImageFont.truetype(candidate, size)
    return ImageFont.load_default()


def render_page_image(pdf_lines, dpi_scale=2.7):
    """Render positioned report lines onto a crisp Letter-ratio RGB page (approx 1652x2138 px)."""
    width = int(round(612 * dpi_scale))
    height = int(round(792 * dpi_scale))
    img = Image.new("RGB", (width, height), (255, 255, 255))
    draw = ImageDraw.Draw(img)
    font_cache = {}
    for x_pt, y_pt, size_pt, text in pdf_lines:
        px_size = max(14, int(round(size_pt * dpi_scale * 1.05)))
        if px_size not in font_cache:
            font_cache[px_size] = pick_font(px_size)
        px_x = int(round(x_pt * dpi_scale))
        px_y = int(round((792 - y_pt) * dpi_scale))
        draw.text((px_x, px_y), text, fill=(18, 22, 28), font=font_cache[px_size])
    return img


def write_scanned_pdf(pdf_lines, output_path):
    """Save an image-only PDF (no embedded text) simulating a 200-DPI flatbed scanner export."""
    img = render_page_image(pdf_lines, dpi_scale=2.7)
    img.save(output_path, format="PDF", resolution=200.0)


def write_camera_photo(pdf_lines, output_path, tilt_deg=0.7):
    """Save a JPEG simulating a handheld/document-camera page photo (warm paper tint + gentle tilt + desk border)."""
    page = render_page_image(pdf_lines, dpi_scale=2.6)
    # Apply slight warm ambient paper tone and subtle desk border around the full page.
    bg = Image.new("RGB", (page.width + 70, page.height + 70), (222, 224, 228))
    # Gentle warm tint mimicking office fluorescent lighting
    warm = Image.new("RGB", page.size, (250, 249, 245))
    tinted = Image.blend(page, warm, 0.06)
    bg.paste(tinted, (35, 35))
    if abs(tilt_deg) > 0.01:
        bg = bg.rotate(tilt_deg, resample=Image.Resampling.BICUBIC, expand=False, fillcolor=(222, 224, 228))
    bg.save(output_path, format="JPEG", quality=91)


def build_metro_chemistry(report_no, date_str, rows, dob="1986-04-12"):
    """Layout 1: Metro Regional Medical Center — wrapped test labels, ref range BETWEEN result & unit, plus footnote."""
    lines = [
        (54, 742, 16, "Metro Regional Medical Center"),
        (54, 722, 10, "Department of Pathology and Clinical Chemistry"),
        (54, 694, 10, f"Laboratory: Metro Regional Medical Center"),
        (54, 676, 10, f"Patient Name: De-identified Pilot Subject   Date of Birth: {dob}"),
        (54, 658, 10, f"Report No.: {report_no}   Date Collected: {date_str}"),
        (54, 624, 10, "Test"),
        (250, 624, 10, "Result"),
        (340, 624, 10, "Reference Range"),
        (470, 624, 10, "Unit"),
    ]
    y = 596
    for idx, (label_lines, value, ref_range, unit) in enumerate(rows):
        if len(label_lines) == 2:
            # Simulates a wrapped two-line test label where result/ref/unit align with line 2.
            lines.append((54, y, 10, label_lines[0]))
            y -= 15
            lines.append((60, y, 10, label_lines[1]))
        else:
            lines.append((54, y, 10, label_lines[0]))
        lines.append((250, y, 10, value))
        lines.append((340, y, 10, ref_range))
        lines.append((470, y, 10, unit))
        y -= 26
    # Footnote mentioning a test name & cutoff that must NOT become an extra result row.
    lines.append((54, y - 16, 9, "Clinical Note: LDL cholesterol target < 100 mg/dL for high-risk adults."))
    lines.append((54, y - 32, 9, "FICTIONAL EVALUATION REPORT - NO PATIENT DATA"))
    return lines


def build_stjude_cbc_twocol(report_no, date_str, left_rows, right_rows):
    """Layout 2: Saint Jude Clinical Laboratory — 2-column side-by-side hematology layout (no 'Laboratory:' prefix)."""
    lines = [
        (54, 742, 16, "Saint Jude Clinical Laboratory"),
        (54, 722, 10, "Complete Blood Count Report"),
        (54, 692, 10, f"Patient: De-identified Pilot Subject   Accession No.: {report_no}"),
        (54, 674, 10, f"Date of Birth: 1989-07-09   Result Date: {date_str}"),
        (54, 638, 10, "Parameter"),
        (175, 638, 10, "Result"),
        (235, 638, 10, "Unit"),
        (320, 638, 10, "Parameter"),
        (445, 638, 10, "Result"),
        (510, 638, 10, "Unit"),
    ]
    y = 610
    for (lt, lv, lu), (rt, rv, ru) in zip(left_rows, right_rows):
        lines.append((54, y, 10, lt))
        lines.append((175, y, 10, lv))
        lines.append((235, y, 10, lu))
        lines.append((320, y, 10, rt))
        lines.append((445, y, 10, rv))
        lines.append((510, y, 10, ru))
        y -= 28
    lines.append((54, y - 20, 9, "FICTIONAL EVALUATION REPORT - NO PATIENT DATA"))
    return lines


def build_cordillera_splitrow(report_no, date_str, rows):
    """Layout 3: Cordillera Diagnostic Center — split table rows (test name on line 1, result+unit on line 2)."""
    lines = [
        (54, 742, 16, "Cordillera Diagnostic Center"),
        (54, 718, 10, "Laboratory: Cordillera Diagnostic Center"),
        (54, 698, 10, f"Patient Name: De-identified Pilot Subject   Report ID: {report_no}"),
        (54, 678, 10, f"Date Released: {date_str}"),
        (54, 642, 10, "Examination / Analyte"),
        (280, 642, 10, "Result"),
        (380, 642, 10, "Unit"),
        (470, 642, 10, "Normal Range"),
    ]
    y = 612
    for name, value, unit, ref in rows:
        lines.append((54, y, 10, name))
        y -= 17
        lines.append((280, y, 10, value))
        lines.append((380, y, 10, unit))
        lines.append((470, y, 10, ref))
        y -= 26
    lines.append((54, y - 16, 9, "FICTIONAL EVALUATION REPORT - NO PATIENT DATA"))
    return lines


def build_ilocos_immuno_elec(report_no, date_str, rows):
    """Layout 4: Ilocos Valley Medical Center — inequality values, no-space %, electrolytes, and H/L flags."""
    lines = [
        (54, 742, 16, "Ilocos Valley Medical Center"),
        (54, 718, 10, "Laboratory: Ilocos Valley Medical Center"),
        (54, 698, 10, f"Report Number: {report_no}"),
        (54, 678, 10, f"Report Date: {date_str}"),
        (54, 642, 10, "Test"),
        (240, 642, 10, "Result"),
        (330, 642, 10, "Flag"),
        (395, 642, 10, "Unit"),
    ]
    y = 612
    for name, value, flag, unit in rows:
        lines.append((54, y, 10, name))
        lines.append((240, y, 10, value))
        if flag:
            lines.append((330, y, 10, flag))
        if unit:
            lines.append((395, y, 10, unit))
        y -= 28
    lines.append((54, y - 18, 9, "FICTIONAL EVALUATION REPORT - NO PATIENT DATA"))
    return lines


def build_launion_urinalysis(report_no, date_str, rows, xray_line=None):
    """Layout 5: La Union Health Diagnostic Clinic — urinalysis qualitative/range values + dimensionless SG."""
    lines = [
        (54, 742, 16, "La Union Health Diagnostic Clinic"),
        (54, 718, 10, "Laboratory: La Union Health Diagnostic Clinic"),
        (54, 698, 10, f"Lab No.: {report_no}"),
        (54, 678, 10, f"Specimen Date: {date_str}"),
        (54, 642, 10, "Urinalysis Parameter"),
        (280, 642, 10, "Finding"),
        (390, 642, 10, "Unit"),
    ]
    y = 612
    for name, value, unit in rows:
        lines.append((54, y, 10, name))
        lines.append((280, y, 10, value))
        if unit:
            lines.append((390, y, 10, unit))
        y -= 26
    if xray_line:
        lines.append((54, y - 10, 10, xray_line))
        y -= 32
    lines.append((54, y - 16, 9, "FICTIONAL EVALUATION REPORT - NO PATIENT DATA"))
    return lines


def build_manual_narrative():
    """Manual-entry layout 1: Free-text radiology/physician narrative with no structured test table."""
    return [
        (54, 742, 15, "Regional Specialty Imaging Center"),
        (54, 718, 10, "Report Number: RSIC-2026-401"),
        (54, 698, 10, "Report Date: 2026-11-24"),
        (54, 660, 10, "EXAMINATION: PA CHEST RADIOGRAPH"),
        (54, 632, 10, "Both lung fields are clear with no active parenchymal infiltrates."),
        (54, 612, 10, "Heart size is within normal limits. Diaphragms and costophrenic sulci are intact."),
        (54, 584, 10, "IMPRESSION: Essentially normal chest findings. Correlate clinically."),
        (54, 540, 9, "FICTIONAL EVALUATION REPORT - MANUAL ENTRY EXPECTED"),
    ]


def build_manual_multivisit():
    """Manual-entry layout 2: Multi-year historical matrix (3 date columns) where single-report OCR is unsafe."""
    return [
        (54, 742, 15, "Northern Luzon Executive Wellness Clinic"),
        (54, 718, 10, "Multi-Year Comparative Laboratory Summary"),
        (54, 694, 10, "Report Date: 04/05/2026"),
        (54, 660, 10, "Analyte              2024        2025        2026"),
        (54, 632, 10, "Glucose              98          101         95"),
        (54, 608, 10, "Cholesterol          195         188         179"),
        (54, 560, 9, "FICTIONAL EVALUATION REPORT - AMBIGUOUS MULTI-VISIT MATRIX"),
    ]


def main():
    FILES_DIR.mkdir(parents=True, exist_ok=True)
    for stale in FILES_DIR.glob("*"):
        stale.unlink()

    records = []

    def add_case(case_id, report_group, split, layout, input_type, filename, mime, expected, pdf_lines):
        fpath = FILES_DIR / filename
        if input_type == "digital_pdf":
            write_digital_pdf(pdf_lines, fpath)
        elif input_type == "scanned_pdf":
            write_scanned_pdf(pdf_lines, fpath)
        elif input_type == "camera_photo":
            write_camera_photo(pdf_lines, fpath, tilt_deg=0.6 if "01" in case_id else -0.5)
        else:
            raise ValueError(input_type)
        records.append({
            "id": case_id,
            "report_group": report_group,
            "split": split,
            "layout": layout,
            "input_type": input_type,
            "file": f"files/{filename}",
            "mime": mime,
            "expected": expected,
        })

    # ========================= DEVELOPMENT SET (7 captures / 5 unique reports) =========================
    dev01_lines = build_metro_chemistry(
        "MRMC-2026-1042",
        "14-Nov-2026 07:30 AM",
        [
            (["Fasting Blood Sugar", "(FBS)"], "108.5", "70 - 100", "mg/dL"),
            (["Total cholesterol"], "214.0", "< 200", "mg/dL"),
            (["HDL cholesterol"], "52.4", "> 40", "mg/dL"),
            (["LDL cholesterol"], "<=130", "< 130", "mg/dL"),
            (["Triglycerides"], "148", "< 150", "mg/dL"),
        ],
    )
    dev01_expected = {
        "fields": {
            "report_no": "MRMC-2026-1042",
            "report_date": "2026-11-14",
            "laboratory": "Metro Regional Medical Center",
        },
        "results": [
            {"test_name": "Fasting Blood Sugar (FBS)", "result_value": "108.5", "unit": "mg/dL"},
            {"test_name": "Total cholesterol", "result_value": "214.0", "unit": "mg/dL"},
            {"test_name": "HDL cholesterol", "result_value": "52.4", "unit": "mg/dL"},
            {"test_name": "LDL cholesterol", "result_value": "<=130", "unit": "mg/dL"},
            {"test_name": "Triglycerides", "result_value": "148", "unit": "mg/dL"},
        ],
    }
    add_case("DEV-01a", "R-DEV-01", "dev", "metro_chemistry", "digital_pdf", "dev-01a-metro-digital.pdf", "application/pdf", dev01_expected, dev01_lines)
    add_case("DEV-01b", "R-DEV-01", "dev", "metro_chemistry", "camera_photo", "dev-01b-metro-camera.jpg", "image/jpeg", dev01_expected, dev01_lines)

    dev02_lines = build_stjude_cbc_twocol(
        "SJCL-88219",
        "November 18, 2026",
        [("Hemoglobin", "14.2", "g/dL"), ("Hematocrit", "42.6", "%"), ("MCV", "88.5", "fL")],
        [("WBC", "6.4", "10^9/L"), ("Platelet count", "245,000", "/uL"), ("MCHC", "33.4", "g/dL")],
    )
    dev02_expected = {
        "fields": {
            "report_no": "SJCL-88219",
            "report_date": "2026-11-18",
            "laboratory": "Saint Jude Clinical Laboratory",
        },
        "results": [
            {"test_name": "Hemoglobin", "result_value": "14.2", "unit": "g/dL"},
            {"test_name": "WBC", "result_value": "6.4", "unit": "10^9/L"},
            {"test_name": "Hematocrit", "result_value": "42.6", "unit": "%"},
            {"test_name": "Platelet count", "result_value": "245,000", "unit": "/uL"},
            {"test_name": "MCV", "result_value": "88.5", "unit": "fL"},
            {"test_name": "MCHC", "result_value": "33.4", "unit": "g/dL"},
        ],
    }
    add_case("DEV-02", "R-DEV-02", "dev", "stjude_cbc_twocol", "digital_pdf", "dev-02-stjude-cbc-digital.pdf", "application/pdf", dev02_expected, dev02_lines)

    dev03_lines = build_cordillera_splitrow(
        "CDC-2026-309",
        "11/22/2026",
        [
            ("Creatinine", "0.86", "mg/dL", "0.60 - 1.20"),
            ("Uric acid", "6.1", "mg/dL", "3.5 - 7.2"),
            ("BUN", "14.5", "mg/dL", "7.0 - 20.0"),
            ("SGPT", "28", "U/L", "< 40"),
            ("SGOT", "24", "U/L", "< 35"),
        ],
    )
    dev03_expected = {
        "fields": {
            "report_no": "CDC-2026-309",
            "report_date": "2026-11-22",
            "laboratory": "Cordillera Diagnostic Center",
        },
        "results": [
            {"test_name": "Creatinine", "result_value": "0.86", "unit": "mg/dL"},
            {"test_name": "Uric acid", "result_value": "6.1", "unit": "mg/dL"},
            {"test_name": "BUN", "result_value": "14.5", "unit": "mg/dL"},
            {"test_name": "SGPT", "result_value": "28", "unit": "U/L"},
            {"test_name": "SGOT", "result_value": "24", "unit": "U/L"},
        ],
    }
    add_case("DEV-03a", "R-DEV-03", "dev", "cordillera_splitrow", "scanned_pdf", "dev-03a-cordillera-scanned.pdf", "application/pdf", dev03_expected, dev03_lines)
    add_case("DEV-03b", "R-DEV-03", "dev", "cordillera_splitrow", "camera_photo", "dev-03b-cordillera-camera.jpg", "image/jpeg", dev03_expected, dev03_lines)

    dev04_lines = build_ilocos_immuno_elec(
        "IVMC-2026-7741",
        "2026/11/25",
        [
            ("PSA", "<0.05", "", "ng/mL"),
            ("HbA1c", "5.8%", "", ""),
            ("Sodium", "140", "", "mEq/L"),
            ("Potassium", "4.2", "", "mEq/L"),
            ("TSH", ">=4.50", "H", "mIU/L"),
        ],
    )
    dev04_expected = {
        "fields": {
            "report_no": "IVMC-2026-7741",
            "report_date": "2026-11-25",
            "laboratory": "Ilocos Valley Medical Center",
        },
        "results": [
            {"test_name": "PSA", "result_value": "<0.05", "unit": "ng/mL"},
            {"test_name": "HbA1c", "result_value": "5.8", "unit": "%"},
            {"test_name": "Sodium", "result_value": "140", "unit": "mEq/L"},
            {"test_name": "Potassium", "result_value": "4.2", "unit": "mEq/L"},
            {"test_name": "TSH", "result_value": ">=4.50", "unit": "mIU/L"},
        ],
    }
    add_case("DEV-04", "R-DEV-04", "dev", "ilocos_immuno_elec", "scanned_pdf", "dev-04-ilocos-scanned.pdf", "application/pdf", dev04_expected, dev04_lines)

    dev05_lines = build_launion_urinalysis(
        "LUHD-5501",
        "20 Nov 2026",
        [
            ("Specific gravity", "1.020", ""),
            ("Urine - Protein", "Negative", ""),
            ("Urine - Glucose", "Negative", ""),
            ("Urine - Nitrite", "Negative", ""),
            ("Urine - Blood", "Trace", ""),
            ("Urine - WBC", "0-2", "/hpf"),
        ],
        xray_line="Chest X-Ray: Normal (Date: 2026-11-20)",
    )
    dev05_expected = {
        "fields": {
            "report_no": "LUHD-5501",
            "report_date": "2026-11-20",
            "laboratory": "La Union Health Diagnostic Clinic",
        },
        "results": [
            {"test_name": "Specific gravity", "result_value": "1.020", "unit": ""},
            {"test_name": "Urine - Protein", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Glucose", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Nitrite", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Blood", "result_value": "Trace", "unit": ""},
            {"test_name": "Urine - WBC", "result_value": "0-2", "unit": "/hpf"},
            {"test_name": "Chest X-Ray", "result_value": "Normal", "unit": ""},
        ],
    }
    add_case("DEV-05", "R-DEV-05", "dev", "launion_urinalysis", "digital_pdf", "dev-05-launion-digital.pdf", "application/pdf", dev05_expected, dev05_lines)

    # ========================= HELD-OUT TEST SET (7 captures / 5 distinct reports) =========================
    hold01_lines = build_metro_chemistry(
        "MRMC-2026-2091",
        "19-Nov-2026 08:15 AM",
        [
            (["Fasting Blood Sugar", "(FBS)"], "94.2", "70 - 100", "mg/dL"),
            (["Total cholesterol"], "188", "< 200", "mg/dL"),
            (["HDL cholesterol"], "61.5", "> 40", "mg/dL"),
            (["LDL cholesterol"], "<100", "< 130", "mg/dL"),
            (["Triglycerides"], "112", "< 150", "mg/dL"),
            (["Uric acid"], "5.4", "3.5 - 7.2", "mg/dL"),
        ],
        dob="1991-09-21",
    )
    hold01_expected = {
        "fields": {
            "report_no": "MRMC-2026-2091",
            "report_date": "2026-11-19",
            "laboratory": "Metro Regional Medical Center",
        },
        "results": [
            {"test_name": "Fasting Blood Sugar (FBS)", "result_value": "94.2", "unit": "mg/dL"},
            {"test_name": "Total cholesterol", "result_value": "188", "unit": "mg/dL"},
            {"test_name": "HDL cholesterol", "result_value": "61.5", "unit": "mg/dL"},
            {"test_name": "LDL cholesterol", "result_value": "<100", "unit": "mg/dL"},
            {"test_name": "Triglycerides", "result_value": "112", "unit": "mg/dL"},
            {"test_name": "Uric acid", "result_value": "5.4", "unit": "mg/dL"},
        ],
    }
    add_case("HOLD-01a", "R-HOLD-01", "held_out", "metro_chemistry", "digital_pdf", "hold-01a-metro-digital.pdf", "application/pdf", hold01_expected, hold01_lines)
    add_case("HOLD-01b", "R-HOLD-01", "held_out", "metro_chemistry", "camera_photo", "hold-01b-metro-camera.jpg", "image/jpeg", hold01_expected, hold01_lines)

    hold02_lines = build_stjude_cbc_twocol(
        "SJCL-91402",
        "November 21, 2026",
        [("Hemoglobin", "13.1", "g/dL"), ("Hematocrit", "39.8", "%"), ("MCV", "86.0", "fL")],
        [("WBC", "7.2", "10^9/L"), ("Platelet count", "280,000", "/uL"), ("MCH", "29.5", "pg")],
    )
    hold02_expected = {
        "fields": {
            "report_no": "SJCL-91402",
            "report_date": "2026-11-21",
            "laboratory": "Saint Jude Clinical Laboratory",
        },
        "results": [
            {"test_name": "Hemoglobin", "result_value": "13.1", "unit": "g/dL"},
            {"test_name": "WBC", "result_value": "7.2", "unit": "10^9/L"},
            {"test_name": "Hematocrit", "result_value": "39.8", "unit": "%"},
            {"test_name": "Platelet count", "result_value": "280,000", "unit": "/uL"},
            {"test_name": "MCV", "result_value": "86.0", "unit": "fL"},
            {"test_name": "MCH", "result_value": "29.5", "unit": "pg"},
        ],
    }
    add_case("HOLD-02", "R-HOLD-02", "held_out", "stjude_cbc_twocol", "digital_pdf", "hold-02-stjude-cbc-digital.pdf", "application/pdf", hold02_expected, hold02_lines)

    hold03_lines = build_cordillera_splitrow(
        "CDC-2026-618",
        "11/23/2026",
        [
            ("Creatinine", "0.92", "mg/dL", "0.60 - 1.20"),
            ("BUN", "13.0", "mg/dL", "7.0 - 20.0"),
            ("SGPT", "31", "U/L", "< 40"),
            ("SGOT", "26", "U/L", "< 35"),
            ("Uric acid", "5.8", "mg/dL", "3.5 - 7.2"),
        ],
    )
    hold03_expected = {
        "fields": {
            "report_no": "CDC-2026-618",
            "report_date": "2026-11-23",
            "laboratory": "Cordillera Diagnostic Center",
        },
        "results": [
            {"test_name": "Creatinine", "result_value": "0.92", "unit": "mg/dL"},
            {"test_name": "BUN", "result_value": "13.0", "unit": "mg/dL"},
            {"test_name": "SGPT", "result_value": "31", "unit": "U/L"},
            {"test_name": "SGOT", "result_value": "26", "unit": "U/L"},
            {"test_name": "Uric acid", "result_value": "5.8", "unit": "mg/dL"},
        ],
    }
    add_case("HOLD-03a", "R-HOLD-03", "held_out", "cordillera_splitrow", "scanned_pdf", "hold-03a-cordillera-scanned.pdf", "application/pdf", hold03_expected, hold03_lines)
    add_case("HOLD-03b", "R-HOLD-03", "held_out", "cordillera_splitrow", "camera_photo", "hold-03b-cordillera-camera.jpg", "image/jpeg", hold03_expected, hold03_lines)

    hold04_lines = build_ilocos_immuno_elec(
        "IVMC-2026-8840",
        "2026/11/24",
        [
            ("PSA", "<0.10", "", "ng/mL"),
            ("HbA1c", "6.1%", "", ""),
            ("Sodium", "139", "", "mEq/L"),
            ("Potassium", "4.0", "", "mEq/L"),
            ("Chloride", "102", "", "mEq/L"),
            ("TSH", ">=2.80", "", "mIU/L"),
        ],
    )
    hold04_expected = {
        "fields": {
            "report_no": "IVMC-2026-8840",
            "report_date": "2026-11-24",
            "laboratory": "Ilocos Valley Medical Center",
        },
        "results": [
            {"test_name": "PSA", "result_value": "<0.10", "unit": "ng/mL"},
            {"test_name": "HbA1c", "result_value": "6.1", "unit": "%"},
            {"test_name": "Sodium", "result_value": "139", "unit": "mEq/L"},
            {"test_name": "Potassium", "result_value": "4.0", "unit": "mEq/L"},
            {"test_name": "Chloride", "result_value": "102", "unit": "mEq/L"},
            {"test_name": "TSH", "result_value": ">=2.80", "unit": "mIU/L"},
        ],
    }
    add_case("HOLD-04", "R-HOLD-04", "held_out", "ilocos_immuno_elec", "scanned_pdf", "hold-04-ilocos-scanned.pdf", "application/pdf", hold04_expected, hold04_lines)

    hold05_lines = build_launion_urinalysis(
        "LUHD-7742",
        "24 Nov 2026",
        [
            ("Specific gravity", "1.015", ""),
            ("Urine - Protein", "Negative", ""),
            ("Urine - Glucose", "Negative", ""),
            ("Urine - Nitrite", "Negative", ""),
            ("Urine - Blood", "Negative", ""),
            ("Urine - WBC", "1-3", "/hpf"),
        ],
    )
    hold05_expected = {
        "fields": {
            "report_no": "LUHD-7742",
            "report_date": "2026-11-24",
            "laboratory": "La Union Health Diagnostic Clinic",
        },
        "results": [
            {"test_name": "Specific gravity", "result_value": "1.015", "unit": ""},
            {"test_name": "Urine - Protein", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Glucose", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Nitrite", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - Blood", "result_value": "Negative", "unit": ""},
            {"test_name": "Urine - WBC", "result_value": "1-3", "unit": "/hpf"},
        ],
    }
    add_case("HOLD-05", "R-HOLD-05", "held_out", "launion_urinalysis", "scanned_pdf", "hold-05-launion-scanned.pdf", "application/pdf", hold05_expected, hold05_lines)

    # ========================= MANUAL-ENTRY CHECKS (tracked separately) =========================
    add_case(
        "MAN-01", "R-MAN-01", "manual_only", "narrative_radiology", "digital_pdf",
        "man-01-narrative-radiology.pdf", "application/pdf",
        {"fields": {"report_no": "RSIC-2026-401", "report_date": "2026-11-24", "laboratory": "Regional Specialty Imaging Center"}, "results": []},
        build_manual_narrative(),
    )
    add_case(
        "MAN-02", "R-MAN-02", "manual_only", "multi_visit_matrix", "scanned_pdf",
        "man-02-multivisit-matrix.pdf", "application/pdf",
        {"fields": {"report_no": "", "report_date": "", "laboratory": "Northern Luzon Executive Wellness Clinic"}, "results": []},
        build_manual_multivisit(),
    )

    manifest = {
        "dataset_name": "DepEd RO I Fictional Multi-Hospital Evaluation Corpus",
        "is_fictional": True,
        "notes": (
            "Fictional reports generated solely to build and test the evaluator because no real "
            "de-identified hospital reports have been supplied yet. Clinic accuracy benchmark remains PENDING."
        ),
        "required_fields": {
            "header": ["report_no", "report_date", "laboratory"],
            "result_row": ["test_name", "result_value", "unit"],
        },
        "reports": records,
    }
    answer_key_path = OUT_DIR / "answer-key.json"
    answer_key_path.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
    print(f"Generated {len(records)} evaluation captures -> {answer_key_path}")


if __name__ == "__main__":
    main()
