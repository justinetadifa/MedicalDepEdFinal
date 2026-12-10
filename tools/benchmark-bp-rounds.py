"""
Held-Out Accuracy Benchmark for Clinic -> Daily BP Rounds ("Scan BP sheet").

Measures exact row accuracy BEFORE nurse corrections against the 97.0% target:
- A correct row must match ALL FOUR: division (office), employee, systolic, and diastolic.
- Missing or wrong rows are counted as errors.
- Extra (spurious) rows are tracked and reported explicitly.
- Printed and Handwritten held-out sheets are evaluated and reported separately.

Uses 100% fictional / de-identified employees and real end-to-end execution through:
  1. Live local Python OCR service (POST http://127.0.0.1:8765/extract-bp-sheet)
  2. Real PHP office & employee matcher (app/bp_rounds.php: bp_match_office + bp_match_employee)
"""

import io
import json
import math
import os
import random
import subprocess
import sys
import urllib.request
from PIL import Image, ImageDraw, ImageFont

FONT_DIR = r"C:\Windows\Fonts"
OCR_ENDPOINT = "http://127.0.0.1:8765/extract-bp-sheet"
PHP_EXE = r"C:\xampp\php\php.exe"
REPO_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# Held-out fictional roster (completely separate from demo DB and E2E tests)
OFFICES = [
    "ORD – ICT Unit",
    "Finance Division",
    "Curriculum Implementation Division",
    "Quality Assurance Division (QAD)",
    "Education Support Services",
    "Admin – Cash Section",
]

ROSTER = [
    # ORD - ICT Unit
    {"id": 101, "employee_no": "RO1-2001", "full_name": "Ramon Villanueva", "office": "ORD – ICT Unit"},
    {"id": 102, "employee_no": "RO1-2002", "full_name": "Clarissa Mendoza", "office": "ORD – ICT Unit"},
    {"id": 103, "employee_no": "RO1-2003", "full_name": "Dante Aquino", "office": "ORD – ICT Unit"},
    {"id": 104, "employee_no": "RO1-2004", "full_name": "Lourdes Bautista", "office": "ORD – ICT Unit"},
    {"id": 105, "employee_no": "RO1-2005", "full_name": "Victor Soriano", "office": "ORD – ICT Unit"},
    {"id": 106, "employee_no": "RO1-2006", "full_name": "Gemma Pascual", "office": "ORD – ICT Unit"},
    {"id": 107, "employee_no": "RO1-2007", "full_name": "Arturo Navarro", "office": "ORD – ICT Unit"},
    # Finance Division
    {"id": 108, "employee_no": "RO1-2008", "full_name": "Teresa Salazar", "office": "Finance Division"},
    {"id": 109, "employee_no": "RO1-2009", "full_name": "Ernesto Ramos", "office": "Finance Division"},
    {"id": 110, "employee_no": "RO1-2010", "full_name": "Marisol Castillo", "office": "Finance Division"},
    {"id": 111, "employee_no": "RO1-2011", "full_name": "Rodolfo Morales", "office": "Finance Division"},
    {"id": 112, "employee_no": "RO1-2012", "full_name": "Evelyn Domingo", "office": "Finance Division"},
    {"id": 113, "employee_no": "RO1-2013", "full_name": "Nestor Velasquez", "office": "Finance Division"},
    {"id": 114, "employee_no": "RO1-2014", "full_name": "Corazon Padilla", "office": "Finance Division"},
    # Curriculum Implementation Division
    {"id": 115, "employee_no": "RO1-2015", "full_name": "Danilo Fernandez", "office": "Curriculum Implementation Division"},
    {"id": 116, "employee_no": "RO1-2016", "full_name": "Rosario Mercado", "office": "Curriculum Implementation Division"},
    {"id": 117, "employee_no": "RO1-2017", "full_name": "Hector Espino", "office": "Curriculum Implementation Division"},
    {"id": 118, "employee_no": "RO1-2018", "full_name": "Leticia Manalo", "office": "Curriculum Implementation Division"},
    {"id": 119, "employee_no": "RO1-2019", "full_name": "Armando De Leon", "office": "Curriculum Implementation Division"},
    {"id": 120, "employee_no": "RO1-2020", "full_name": "Beatriz Ocampo", "office": "Curriculum Implementation Division"},
    {"id": 121, "employee_no": "RO1-2021", "full_name": "Gabriel Corpuz", "office": "Curriculum Implementation Division"},
    {"id": 122, "employee_no": "RO1-2022", "full_name": "Celia Pangilinan", "office": "Curriculum Implementation Division"},
    {"id": 123, "employee_no": "RO1-2023", "full_name": "Orlando Valdez", "office": "Curriculum Implementation Division"},
    {"id": 124, "employee_no": "RO1-2024", "full_name": "Norma Herrera", "office": "Curriculum Implementation Division"},
    {"id": 125, "employee_no": "RO1-2025", "full_name": "Ruben Tolentino", "office": "Curriculum Implementation Division"},
    {"id": 126, "employee_no": "RO1-2026", "full_name": "Milagros Rivera", "office": "Curriculum Implementation Division"},
    # Quality Assurance Division (QAD)
    {"id": 127, "employee_no": "RO1-2027", "full_name": "Eduardo Rosario", "office": "Quality Assurance Division (QAD)"},
    {"id": 128, "employee_no": "RO1-2028", "full_name": "Ligaya Cruz", "office": "Quality Assurance Division (QAD)"},
    {"id": 129, "employee_no": "RO1-2029", "full_name": "Reynaldo Torres", "office": "Quality Assurance Division (QAD)"},
    {"id": 130, "employee_no": "RO1-2030", "full_name": "Josefina Perez", "office": "Quality Assurance Division (QAD)"},
    {"id": 131, "employee_no": "RO1-2031", "full_name": "Manuel Lim", "office": "Quality Assurance Division (QAD)"},
    # Education Support Services
    {"id": 132, "employee_no": "RO1-2032", "full_name": "Aurelio Santos", "office": "Education Support Services"},
    {"id": 133, "employee_no": "RO1-2033", "full_name": "Zenaida Guzman", "office": "Education Support Services"},
    {"id": 134, "employee_no": "RO1-2034", "full_name": "Benito Santiago", "office": "Education Support Services"},
    {"id": 135, "employee_no": "RO1-2035", "full_name": "Natividad Alcantara", "office": "Education Support Services"},
    {"id": 136, "employee_no": "RO1-2036", "full_name": "Florentino Diaz", "office": "Education Support Services"},
    # Admin - Cash Section
    {"id": 137, "employee_no": "RO1-2037", "full_name": "Sonia Miranda", "office": "Admin – Cash Section"},
    {"id": 138, "employee_no": "RO1-2038", "full_name": "Teodoro Aguilar", "office": "Admin – Cash Section"},
    {"id": 139, "employee_no": "RO1-2039", "full_name": "Imelda Ferrer", "office": "Admin – Cash Section"},
    {"id": 140, "employee_no": "RO1-2040", "full_name": "Renato Galang", "office": "Admin – Cash Section"},
    {"id": 141, "employee_no": "RO1-2041", "full_name": "Estrella Castro", "office": "Admin – Cash Section"},
]
BY_ID = {e["id"]: e for e in ROSTER}


def load_font(name: str, size: int):
    p = os.path.join(FONT_DIR, name)
    return ImageFont.truetype(p, size) if os.path.exists(p) else ImageFont.load_default()


def add_paper_effects(img: Image.Image, seed: int, tilt_deg: float = 0.0, noise_sigma: float = 0.0, gradient: bool = False) -> Image.Image:
    rng = random.Random(seed)
    out = img.copy()
    if gradient:
        px = out.load()
        w, h = out.size
        for y in range(0, h, 2):
            shade = int(14 * (y / max(1, h)))
            for x in range(0, w, 2):
                r, g, b = px[x, y]
                nr = max(0, r - shade)
                ng = max(0, g - shade)
                nb = max(0, b - shade)
                px[x, y] = (nr, ng, nb)
                if x + 1 < w:
                    px[x + 1, y] = (nr, ng, nb)
                if y + 1 < h:
                    px[x, y + 1] = (nr, ng, nb)
                    if x + 1 < w:
                        px[x + 1, y + 1] = (nr, ng, nb)
    if noise_sigma > 0:
        px = out.load()
        w, h = out.size
        # Lightweight deterministic salt/grain on 10% of pixels for realistic scan texture
        for _ in range(int(w * h * 0.04)):
            x = rng.randrange(w)
            y = rng.randrange(h)
            delta = int(rng.gauss(0, noise_sigma))
            r, g, b = px[x, y]
            px[x, y] = (
                max(0, min(255, r + delta)),
                max(0, min(255, g + delta)),
                max(0, min(255, b + delta)),
            )
    if abs(tilt_deg) > 0.05:
        out = out.rotate(tilt_deg, resample=Image.Resampling.BICUBIC, expand=True, fillcolor=(248, 249, 250))
    return out


def make_digital_pdf(pages_lines: list[list[tuple[int, int, str]]]) -> bytes:
    """Create a clean multi-page text-layer PDF 1.4 with exact (x, y) positioned cells."""
    objs = []
    # Obj 1: Catalog, Obj 2: Pages, Obj 3: Font
    page_obj_nums = []
    next_num = 4
    page_entries = []
    for lines in pages_lines:
        p_num = next_num
        c_num = next_num + 1
        next_num += 2
        page_obj_nums.append(p_num)
        ops = ["BT", "/F1 11 Tf"]
        for x, y, txt in lines:
            esc = txt.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")
            ops.append(f"1 0 0 1 {x} {y} Tm ({esc}) Tj")
        ops.append("ET")
        stream = "\n".join(ops).encode("latin-1", "replace")
        page_entries.append((p_num, c_num, stream))

    kids = " ".join(f"{n} 0 R" for n in page_obj_nums)
    objs.append(b"1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n")
    objs.append(f"2 0 obj << /Type /Pages /Kids [{kids}] /Count {len(page_obj_nums)} >> endobj\n".encode("ascii"))
    objs.append(b"3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n")
    for p_num, c_num, stream in page_entries:
        objs.append(
            f"{p_num} 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] "
            f"/Resources << /Font << /F1 3 0 R >> >> /Contents {c_num} 0 R >> endobj\n".encode("ascii")
        )
        objs.append(
            f"{c_num} 0 obj << /Length {len(stream)} >> stream\n".encode("ascii") + stream + b"\nendstream endobj\n"
        )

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
    return bytes(pdf)


def render_sheet_image(
    sections: list[dict],
    sheet_date: str,
    split_cols: bool = False,
    show_id: bool = False,
    show_pulse: bool = False,
    ruled_grid: bool = False,
    name_font: str = "arial.ttf",
    bp_font: str = "arial.ttf",
    name_size: int = 24,
    bp_size: int = 24,
    ink_color: tuple[int, int, int] = (18, 22, 30),
    jitter_seed: int = 0,
    row_jitter: int = 0,
    tilt_deg: float = 0.0,
    noise_sigma: float = 0.0,
    gradient: bool = False,
) -> Image.Image:
    rng = random.Random(jitter_seed)
    total_rows = sum(len(s["rows"]) for s in sections)
    height = max(1250, 260 + len(sections) * 145 + total_rows * 66)
    img = Image.new("RGB", (1450, height), (255, 255, 255))
    d = ImageDraw.Draw(img)

    f_title = load_font("arialbd.ttf", 32)
    f_sub = load_font("arial.ttf", 22)
    f_head = load_font("arialbd.ttf", 25)
    f_col = load_font("arialbd.ttf", 20)
    f_name = load_font(name_font, name_size)
    f_bp = load_font(bp_font, bp_size)

    d.text((75, 55), "DEPED RO I CLINIC - DAILY BLOOD PRESSURE ROUND SHEET", fill=(18, 24, 34), font=f_title)
    d.text((75, 102), f"Measurement Date: {sheet_date}", fill=(40, 46, 58), font=f_sub)
    y = 165

    for sec in sections:
        d.text((75, y), sec["heading"], fill=(12, 18, 28), font=f_head)
        y += 40
        d.line([(75, y), (1375, y)], fill=(90, 98, 110), width=2)
        y += 14

        x_id = 85
        x_name = 285 if show_id else 85
        x_bp = 820
        x_dia = 1030
        x_pulse = 1190 if split_cols else 1080

        if show_id:
            d.text((x_id, y), "Emp ID", fill=(55, 62, 74), font=f_col)
        d.text((x_name, y), "Employee Name", fill=(55, 62, 74), font=f_col)
        if split_cols:
            d.text((x_bp, y), "Systolic", fill=(55, 62, 74), font=f_col)
            d.text((x_dia, y), "Diastolic", fill=(55, 62, 74), font=f_col)
        else:
            d.text((x_bp, y), "BP (mmHg)", fill=(55, 62, 74), font=f_col)
        if show_pulse:
            d.text((x_pulse, y), "Pulse", fill=(55, 62, 74), font=f_col)
        y += 34
        d.line([(75, y), (1375, y)], fill=(170, 176, 188), width=1)
        y += 14

        for r in sec["rows"]:
            emp = BY_ID[r["emp_id"]]
            jy = rng.randint(-row_jitter, row_jitter) if row_jitter else 0
            jx = rng.randint(-row_jitter, row_jitter) if row_jitter else 0
            if show_id:
                d.text((x_id, y + jy), emp["employee_no"], fill=(20, 24, 32), font=load_font("arial.ttf", 22))
            d.text((x_name + jx, y + jy), emp["full_name"], fill=ink_color if name_font != "arial.ttf" else (18, 22, 30), font=f_name)
            if split_cols:
                d.text((x_bp + 12 + jx, y + jy), str(r["sys"]), fill=ink_color, font=f_bp)
                d.text((x_dia + 12 + jx, y + jy), str(r["dia"]), fill=ink_color, font=f_bp)
            else:
                d.text((x_bp + jx, y + jy), f"{r['sys']}/{r['dia']}", fill=ink_color, font=f_bp)
            if show_pulse and r.get("pulse"):
                d.text((x_pulse + jx, y + jy), f"{r['pulse']} bpm", fill=ink_color, font=f_bp)
            y += 60
            if ruled_grid:
                d.line([(75, y - 8), (1375, y - 8)], fill=(205, 210, 218), width=1)
        y += 45

    return add_paper_effects(img, seed=jitter_seed + 17, tilt_deg=tilt_deg, noise_sigma=noise_sigma, gradient=gradient)


def pil_to_bytes(img: Image.Image, fmt: str = "PNG", quality: int = 85) -> bytes:
    buf = io.BytesIO()
    if fmt == "JPEG":
        img.convert("RGB").save(buf, format="JPEG", quality=quality)
    elif fmt == "PDF":
        img.convert("RGB").save(buf, format="PDF", resolution=150.0)
    else:
        img.save(buf, format="PNG")
    return buf.getvalue()


def build_held_out_benchmark() -> list[dict]:
    """Return 12 held-out sheets: 7 Printed (70 rows) + 5 Handwritten (40 rows)."""
    sheets = []

    # ---- PRINTED HELD-OUT SHEETS (7 sheets, 70 rows) ----
    # P01: Digital text-layer PDF, 3 offices (aliases ICT U, Finance, QAD), combined BP
    p01_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 118, "dia": 76},
            {"emp_id": 102, "sys": 112, "dia": 72},
            {"emp_id": 103, "sys": 134, "dia": 86},
            {"emp_id": 104, "sys": 120, "dia": 78},
        ]},
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 108, "sys": 126, "dia": 82},
            {"emp_id": 109, "sys": 138, "dia": 88},
            {"emp_id": 110, "sys": 110, "dia": 70},
        ]},
        {"heading": "QAD", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 124, "dia": 80},
            {"emp_id": 128, "sys": 116, "dia": 74},
            {"emp_id": 129, "sys": 142, "dia": 90},
        ]},
    ]
    p01_lines = [(45, 750, "DAILY BP ROUND SHEET   Date: 2026-12-01")]
    yy = 710
    for sec in p01_secs:
        p01_lines.append((45, yy, sec["heading"]))
        yy -= 22
        p01_lines.append((45, yy, "Employee Name"))
        p01_lines.append((340, yy, "BP (mmHg)"))
        yy -= 22
        for r in sec["rows"]:
            p01_lines.append((45, yy, BY_ID[r["emp_id"]]["full_name"]))
            p01_lines.append((340, yy, f"{r['sys']}/{r['dia']}"))
            yy -= 22
        yy -= 16
    sheets.append({
        "id": "P01_digital_multi_combined.pdf",
        "category": "printed",
        "mime": "application/pdf",
        "bytes": make_digital_pdf([p01_lines]),
        "sections": p01_secs,
    })

    # P02: Digital text-layer PDF, 2 offices, separate Systolic & Diastolic columns + Time + Pulse
    p02_secs = [
        {"heading": "CLMD", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 115, "sys": 122, "dia": 78, "time": "08:15", "pulse": 72},
            {"emp_id": 116, "sys": 114, "dia": 74, "time": "08:20", "pulse": 68},
            {"emp_id": 117, "sys": 136, "dia": 84, "time": "08:24", "pulse": 80},
            {"emp_id": 118, "sys": 118, "dia": 76, "time": "08:29", "pulse": 74},
            {"emp_id": 119, "sys": 128, "dia": 82, "time": "08:35", "pulse": 76},
        ]},
        {"heading": "ESSD", "office": "Education Support Services", "rows": [
            {"emp_id": 132, "sys": 130, "dia": 84, "time": "09:05", "pulse": 78},
            {"emp_id": 133, "sys": 108, "dia": 68, "time": "09:10", "pulse": 66},
            {"emp_id": 134, "sys": 144, "dia": 92, "time": "09:14", "pulse": 84},
            {"emp_id": 135, "sys": 116, "dia": 72, "time": "09:18", "pulse": 70},
            {"emp_id": 136, "sys": 124, "dia": 78, "time": "09:22", "pulse": 73},
        ]},
    ]
    p02_lines = [(45, 750, "DAILY BLOOD PRESSURE LOG   Date: 2026-12-02")]
    yy = 710
    for sec in p02_secs:
        p02_lines.append((45, yy, sec["heading"]))
        yy -= 22
        p02_lines.extend([(45, yy, "Employee Name"), (280, yy, "Systolic"), (360, yy, "Diastolic"), (445, yy, "Time"), (510, yy, "Pulse")])
        yy -= 22
        for r in sec["rows"]:
            p02_lines.extend([
                (45, yy, BY_ID[r["emp_id"]]["full_name"]),
                (285, yy, str(r["sys"])),
                (365, yy, str(r["dia"])),
                (445, yy, r["time"]),
                (510, yy, f"{r['pulse']} bpm"),
            ])
            yy -= 22
        yy -= 16
    sheets.append({
        "id": "P02_digital_split_cols.pdf",
        "category": "printed",
        "mime": "application/pdf",
        "bytes": make_digital_pdf([p02_lines]),
        "sections": p02_secs,
    })

    # P03: Scanned PNG, 3 offices (ICT U, Cash Section, Finance), slight tilt & paper grain
    p03_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 105, "sys": 126, "dia": 80},
            {"emp_id": 106, "sys": 114, "dia": 72},
            {"emp_id": 107, "sys": 132, "dia": 84},
        ]},
        {"heading": "Cash Section", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 137, "sys": 118, "dia": 76},
            {"emp_id": 138, "sys": 140, "dia": 88},
            {"emp_id": 139, "sys": 122, "dia": 78},
        ]},
        {"heading": "Finance Division", "office": "Finance Division", "rows": [
            {"emp_id": 111, "sys": 128, "dia": 82},
            {"emp_id": 112, "sys": 116, "dia": 74},
            {"emp_id": 113, "sys": 136, "dia": 86},
        ]},
    ]
    sheets.append({
        "id": "P03_scan_multi_office.png",
        "category": "printed",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(p03_secs, "2026-12-03", tilt_deg=0.6, noise_sigma=8, jitter_seed=303)),
        "sections": p03_secs,
    })

    # P04: Scanned PNG, separate Systolic/Diastolic + Employee ID column
    p04_secs = [
        {"heading": "Quality Assurance Division (QAD)", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 120, "dia": 78},
            {"emp_id": 128, "sys": 112, "dia": 70},
            {"emp_id": 129, "sys": 138, "dia": 86},
            {"emp_id": 130, "sys": 124, "dia": 80},
            {"emp_id": 131, "sys": 130, "dia": 84},
        ]},
        {"heading": "Curriculum Implementation Division", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 120, "sys": 118, "dia": 74},
            {"emp_id": 121, "sys": 126, "dia": 82},
            {"emp_id": 122, "sys": 114, "dia": 72},
            {"emp_id": 123, "sys": 134, "dia": 86},
            {"emp_id": 124, "sys": 122, "dia": 78},
        ]},
    ]
    sheets.append({
        "id": "P04_scan_split_cols_id.png",
        "category": "printed",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(p04_secs, "2026-12-04", split_cols=True, show_id=True, ruled_grid=True, jitter_seed=404)),
        "sections": p04_secs,
    })

    # P05: Camera-style JPG (Q82 + gentle uneven lighting + 1.1 deg tilt), combined BP + pulse
    p05_secs = [
        {"heading": "Education Support Services", "office": "Education Support Services", "rows": [
            {"emp_id": 132, "sys": 124, "dia": 80, "pulse": 72},
            {"emp_id": 133, "sys": 110, "dia": 70, "pulse": 68},
            {"emp_id": 134, "sys": 138, "dia": 88, "pulse": 82},
            {"emp_id": 135, "sys": 116, "dia": 74, "pulse": 71},
        ]},
        {"heading": "ICT Unit", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 120, "dia": 76, "pulse": 74},
            {"emp_id": 102, "sys": 114, "dia": 72, "pulse": 67},
            {"emp_id": 103, "sys": 130, "dia": 84, "pulse": 79},
            {"emp_id": 104, "sys": 122, "dia": 78, "pulse": 75},
        ]},
    ]
    sheets.append({
        "id": "P05_camera_jpg_pulse.jpg",
        "category": "printed",
        "mime": "image/jpeg",
        "bytes": pil_to_bytes(render_sheet_image(p05_secs, "2026-12-05", show_pulse=True, tilt_deg=-1.1, noise_sigma=10, gradient=True, jitter_seed=505), "JPEG", 82),
        "sections": p05_secs,
    })

    # P06: Dense 12-row single-division ruled table
    p06_secs = [
        {"heading": "Curriculum Implementation Division", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 115, "sys": 118, "dia": 76},
            {"emp_id": 116, "sys": 112, "dia": 70},
            {"emp_id": 117, "sys": 132, "dia": 84},
            {"emp_id": 118, "sys": 124, "dia": 80},
            {"emp_id": 119, "sys": 128, "dia": 82},
            {"emp_id": 120, "sys": 116, "dia": 74},
            {"emp_id": 121, "sys": 136, "dia": 88},
            {"emp_id": 122, "sys": 110, "dia": 68},
            {"emp_id": 123, "sys": 140, "dia": 90},
            {"emp_id": 124, "sys": 120, "dia": 78},
            {"emp_id": 125, "sys": 126, "dia": 80},
            {"emp_id": 126, "sys": 114, "dia": 72},
        ]},
    ]
    sheets.append({
        "id": "P06_dense_12row_grid.png",
        "category": "printed",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(p06_secs, "2026-12-06", ruled_grid=True, jitter_seed=606)),
        "sections": p06_secs,
    })

    # P07: 2-page scanned raster PDF (image-only PDF -> forces pypdfium2 + RapidOCR path!)
    p07_pg1 = [
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 108, "sys": 122, "dia": 78},
            {"emp_id": 109, "sys": 134, "dia": 86},
            {"emp_id": 110, "sys": 114, "dia": 72},
            {"emp_id": 114, "sys": 128, "dia": 82},
        ]},
        {"heading": "Admin - Cash", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 137, "sys": 116, "dia": 74},
            {"emp_id": 140, "sys": 132, "dia": 84},
            {"emp_id": 141, "sys": 120, "dia": 78},
        ]},
    ]
    p07_pg2 = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 118, "dia": 76},
            {"emp_id": 103, "sys": 136, "dia": 88},
            {"emp_id": 106, "sys": 112, "dia": 70},
            {"emp_id": 107, "sys": 126, "dia": 80},
        ]},
    ]
    im_pg1 = render_sheet_image(p07_pg1, "2026-12-07", jitter_seed=707).convert("RGB")
    im_pg2 = render_sheet_image(p07_pg2, "2026-12-07", jitter_seed=708).convert("RGB")
    pdf_buf = io.BytesIO()
    im_pg1.save(pdf_buf, format="PDF", save_all=True, append_images=[im_pg2], resolution=150.0)
    sheets.append({
        "id": "P07_multipage_scanned.pdf",
        "category": "printed",
        "mime": "application/pdf",
        "bytes": pdf_buf.getvalue(),
        "sections": p07_pg1 + p07_pg2,
    })

    # ---- HANDWRITTEN HELD-OUT SHEETS (5 sheets, 40 rows) ----
    # H01: Neat hand-printed (Segoe Print, blue ballpoint) names + combined BP
    h01_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 118, "dia": 76},
            {"emp_id": 102, "sys": 114, "dia": 72},
            {"emp_id": 104, "sys": 126, "dia": 82},
            {"emp_id": 105, "sys": 132, "dia": 84},
        ]},
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 108, "sys": 120, "dia": 78},
            {"emp_id": 110, "sys": 112, "dia": 70},
            {"emp_id": 111, "sys": 138, "dia": 88},
            {"emp_id": 112, "sys": 124, "dia": 80},
        ]},
    ]
    sheets.append({
        "id": "H01_hand_segoeprint_blue.png",
        "category": "handwritten",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(
            h01_secs, "2026-12-08",
            name_font="segoepr.ttf", bp_font="segoepr.ttf", name_size=24, bp_size=26,
            ink_color=(24, 52, 134), ruled_grid=True, row_jitter=3, tilt_deg=0.7, noise_sigma=7, jitter_seed=801,
        )),
        "sections": h01_secs,
    })

    # H02: Printed employee roster sheet + handwritten separate Systolic / Diastolic columns (Ink Free)
    h02_secs = [
        {"heading": "QAD", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 122, "dia": 78},
            {"emp_id": 128, "sys": 116, "dia": 74},
            {"emp_id": 129, "sys": 140, "dia": 88},
            {"emp_id": 130, "sys": 118, "dia": 76},
        ]},
        {"heading": "CLMD", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 115, "sys": 128, "dia": 82},
            {"emp_id": 116, "sys": 110, "dia": 68},
            {"emp_id": 118, "sys": 124, "dia": 80},
            {"emp_id": 120, "sys": 134, "dia": 86},
        ]},
    ]
    sheets.append({
        "id": "H02_printed_names_hand_split_bp.png",
        "category": "handwritten",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(
            h02_secs, "2026-12-08",
            split_cols=True, name_font="arial.ttf", bp_font="Inkfree.ttf", name_size=24, bp_size=28,
            ink_color=(20, 42, 118), ruled_grid=True, row_jitter=3, tilt_deg=-0.8, noise_sigma=8, jitter_seed=802,
        )),
        "sections": h02_secs,
    })

    # H03: Printed names + handwritten Bradley Hand ITC combined BP + pulse
    h03_secs = [
        {"heading": "ESSD", "office": "Education Support Services", "rows": [
            {"emp_id": 132, "sys": 120, "dia": 78, "pulse": 72},
            {"emp_id": 133, "sys": 112, "dia": 72, "pulse": 68},
            {"emp_id": 135, "sys": 128, "dia": 84, "pulse": 76},
            {"emp_id": 136, "sys": 136, "dia": 86, "pulse": 80},
        ]},
        {"heading": "Admin - Cash Section", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 137, "sys": 118, "dia": 74, "pulse": 70},
            {"emp_id": 138, "sys": 130, "dia": 82, "pulse": 74},
            {"emp_id": 139, "sys": 114, "dia": 70, "pulse": 66},
            {"emp_id": 141, "sys": 126, "dia": 80, "pulse": 75},
        ]},
    ]
    sheets.append({
        "id": "H03_printed_names_bradley_bp.png",
        "category": "handwritten",
        "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(
            h03_secs, "2026-12-09",
            show_pulse=True, name_font="arial.ttf", bp_font="BRADHITC.TTF", name_size=24, bp_size=29,
            ink_color=(18, 34, 96), ruled_grid=True, row_jitter=3, tilt_deg=0.9, noise_sigma=8, jitter_seed=803,
        )),
        "sections": h03_secs,
    })

    # H04: Cursive handwriting (Segoe Script) for both names and BP, JPEG Q78 + tilt 1.3 deg
    h04_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 103, "sys": 134, "dia": 86},
            {"emp_id": 104, "sys": 118, "dia": 76},
            {"emp_id": 106, "sys": 112, "dia": 72},
            {"emp_id": 107, "sys": 128, "dia": 82},
        ]},
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 109, "sys": 136, "dia": 88},
            {"emp_id": 111, "sys": 122, "dia": 78},
            {"emp_id": 113, "sys": 126, "dia": 80},
            {"emp_id": 114, "sys": 116, "dia": 74},
        ]},
    ]
    sheets.append({
        "id": "H04_cursive_segoescript.jpg",
        "category": "handwritten",
        "mime": "image/jpeg",
        "bytes": pil_to_bytes(render_sheet_image(
            h04_secs, "2026-12-09",
            name_font="segoesc.ttf", bp_font="segoesc.ttf", name_size=26, bp_size=27,
            ink_color=(28, 32, 42), ruled_grid=True, row_jitter=4, tilt_deg=1.3, noise_sigma=10, gradient=True, jitter_seed=804,
        ), "JPEG", 78),
        "sections": h04_secs,
    })

    # H05: Camera photo style handwritten (Ink Free) names & combined BP, lighting gradient + JPEG Q76
    h05_secs = [
        {"heading": "CLMD", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 117, "sys": 130, "dia": 84},
            {"emp_id": 119, "sys": 124, "dia": 80},
            {"emp_id": 121, "sys": 118, "dia": 76},
            {"emp_id": 125, "sys": 122, "dia": 78},
        ]},
        {"heading": "QAD", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 120, "dia": 76},
            {"emp_id": 129, "sys": 138, "dia": 86},
            {"emp_id": 130, "sys": 114, "dia": 72},
            {"emp_id": 131, "sys": 126, "dia": 82},
        ]},
    ]
    sheets.append({
        "id": "H05_camera_inkfree_noisy.jpg",
        "category": "handwritten",
        "mime": "image/jpeg",
        "bytes": pil_to_bytes(render_sheet_image(
            h05_secs, "2026-12-10",
            name_font="Inkfree.ttf", bp_font="Inkfree.ttf", name_size=27, bp_size=29,
            ink_color=(25, 44, 110), ruled_grid=True, row_jitter=4, tilt_deg=-1.4, noise_sigma=11, gradient=True, jitter_seed=805,
        ), "JPEG", 76),
        "sections": h05_secs,
    })

    return sheets


def call_ocr(payload_bytes: bytes, mime: str) -> dict:
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    req = urllib.request.Request(OCR_ENDPOINT, data=payload_bytes, headers={"Content-Type": mime}, method="POST")
    with opener.open(req, timeout=60) as resp:
        return json.loads(resp.read().decode("utf-8"))


def match_via_php(ocr_divisions: list[dict]) -> list[dict]:
    """Run the EXACT production PHP office & employee matchers (app/bp_rounds.php) on OCR output."""
    php_code = r"""
$root = $argv[1];
require_once $root . '/app/security.php';
require_once $root . '/app/records.php';
require_once $root . '/app/bp_rounds.php';
$payload = json_decode(stream_get_contents(STDIN), true);
$offices = $payload['offices'];
$roster = $payload['roster'];
$out = [];
foreach ($payload['divisions'] as $div) {
    $om = bp_match_office((string)($div['raw_heading'] ?? ''), $offices);
    $matchedOff = (string)$om['matched_office'];
    foreach (($div['rows'] ?? []) as $row) {
        $em = bp_match_employee((string)($row['raw_name'] ?? ''), (string)($row['raw_employee_no'] ?? ''), $matchedOff, $roster);
        $out[] = [
            'division' => $matchedOff,
            'raw_heading' => (string)($div['raw_heading'] ?? ''),
            'employee_id' => $em['employee_id'],
            'match_status' => $em['match_status'],
            'raw_name' => (string)($row['raw_name'] ?? ''),
            'systolic' => $row['systolic'] ?? null,
            'diastolic' => $row['diastolic'] ?? null,
        ];
    }
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
"""
    proc = subprocess.run(
        [PHP_EXE, "-r", php_code, REPO_ROOT],
        input=json.dumps({"offices": OFFICES, "roster": ROSTER, "divisions": ocr_divisions}).encode("utf-8"),
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        check=True,
    )
    return json.loads(proc.stdout.decode("utf-8"))


def score_sheet(gt_sections: list[dict], pred_rows: list[dict]) -> dict:
    gt_rows = []
    for sec in gt_sections:
        for r in sec["rows"]:
            gt_rows.append({
                "division": sec["office"],
                "employee_id": r["emp_id"],
                "systolic": r["sys"],
                "diastolic": r["dia"],
            })

    used_pred = set()
    exact = 0
    errors = []

    # Pass 1: 1-to-1 exact match on all 4 fields (division, employee_id, systolic, diastolic)
    unmatched_gt = []
    for gi, g in enumerate(gt_rows):
        found = None
        for pi, p in enumerate(pred_rows):
            if pi in used_pred:
                continue
            if (
                p["division"] == g["division"]
                and p["employee_id"] == g["employee_id"]
                and p["systolic"] == g["systolic"]
                and p["diastolic"] == g["diastolic"]
            ):
                found = pi
                break
        if found is not None:
            used_pred.add(found)
            exact += 1
        else:
            unmatched_gt.append(g)

    # Pass 2: Diagnostic pairing of unmatched ground-truth rows with leftover predictions to classify failure reason
    err_counts = {"missing_row": 0, "wrong_division": 0, "wrong_or_unmatched_employee": 0, "wrong_or_blank_bp": 0}
    for g in unmatched_gt:
        emp_name = BY_ID[g["employee_id"]]["full_name"]
        cand_pi = None
        for pi, p in enumerate(pred_rows):
            if pi in used_pred:
                continue
            same_bp = (p["systolic"] == g["systolic"] and p["diastolic"] == g["diastolic"] and p["division"] == g["division"])
            if p["employee_id"] == g["employee_id"] or emp_name.split()[-1].lower() in (p["raw_name"] or "").lower() or same_bp:
                cand_pi = pi
                break
        if cand_pi is None:
            err_counts["missing_row"] += 1
            errors.append(f"MISSING {emp_name} ({g['division']} {g['systolic']}/{g['diastolic']})")
        else:
            p = pred_rows[cand_pi]
            used_pred.add(cand_pi)
            reasons = []
            if p["division"] != g["division"]:
                err_counts["wrong_division"] += 1
                reasons.append(f"div={p['division']!r}!=gt({g['division']!r})")
            if p["employee_id"] != g["employee_id"]:
                err_counts["wrong_or_unmatched_employee"] += 1
                reasons.append(f"emp={p['employee_id']}/{p['match_status']} raw={p['raw_name']!r}")
            if p["systolic"] != g["systolic"] or p["diastolic"] != g["diastolic"]:
                err_counts["wrong_or_blank_bp"] += 1
                reasons.append(f"bp={p['systolic']}/{p['diastolic']}!=gt({g['systolic']}/{g['diastolic']})")
            errors.append(f"WRONG {emp_name}: " + "; ".join(reasons))

    extra_rows = [pred_rows[i] for i in range(len(pred_rows)) if i not in used_pred]
    return {
        "total_gt": len(gt_rows),
        "exact": exact,
        "error_rows": len(gt_rows) - exact,
        "extra_rows": len(extra_rows),
        "extra_detail": extra_rows,
        "err_counts": err_counts,
        "errors": errors,
    }


def build_unseen_held_out_benchmark() -> list[dict]:
    """Strictly unseen held-out split (different fonts, office orders, BP pairs, and seeds; never inspected during development)."""
    sheets = []
    # U-P01: Digital PDF (multi-office: ORD - ICT Unit, Admin - Cash, QAD), combined BP
    u1_secs = [
        {"heading": "ORD - ICT Unit", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 102, "sys": 116, "dia": 74},
            {"emp_id": 105, "sys": 130, "dia": 84},
            {"emp_id": 107, "sys": 124, "dia": 78},
        ]},
        {"heading": "Admin - Cash Section", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 138, "sys": 136, "dia": 88},
            {"emp_id": 140, "sys": 120, "dia": 76},
            {"emp_id": 141, "sys": 112, "dia": 70},
        ]},
        {"heading": "Quality Assurance Division", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 128, "sys": 118, "dia": 76},
            {"emp_id": 130, "sys": 128, "dia": 82},
            {"emp_id": 131, "sys": 140, "dia": 90},
        ]},
    ]
    u1_lines = [(45, 750, "DAILY BP ROUNDS   Date: 2026-12-11")]
    yy = 710
    for sec in u1_secs:
        u1_lines.append((45, yy, sec["heading"]))
        yy -= 22
        u1_lines.extend([(45, yy, "Employee Name"), (340, yy, "BP")])
        yy -= 22
        for r in sec["rows"]:
            u1_lines.extend([(45, yy, BY_ID[r["emp_id"]]["full_name"]), (340, yy, f"{r['sys']}/{r['dia']}")])
            yy -= 22
        yy -= 14
    sheets.append({"id": "UP01_digital_3office.pdf", "category": "printed", "mime": "application/pdf", "bytes": make_digital_pdf([u1_lines]), "sections": u1_secs})

    # U-P02: Scanned PNG using Calibri font, separate Systolic / Diastolic columns + Pulse
    u2_secs = [
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 108, "sys": 122, "dia": 78, "pulse": 70},
            {"emp_id": 110, "sys": 114, "dia": 72, "pulse": 66},
            {"emp_id": 112, "sys": 126, "dia": 82, "pulse": 75},
            {"emp_id": 114, "sys": 132, "dia": 84, "pulse": 79},
        ]},
        {"heading": "ESSD", "office": "Education Support Services", "rows": [
            {"emp_id": 132, "sys": 128, "dia": 80, "pulse": 74},
            {"emp_id": 134, "sys": 142, "dia": 90, "pulse": 82},
            {"emp_id": 135, "sys": 116, "dia": 74, "pulse": 69},
            {"emp_id": 136, "sys": 120, "dia": 78, "pulse": 72},
        ]},
    ]
    sheets.append({
        "id": "UP02_calibri_split_cols.png", "category": "printed", "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(u2_secs, "2026-12-12", split_cols=True, show_pulse=True, name_font="calibri.ttf", bp_font="calibri.ttf", name_size=26, bp_size=26, ruled_grid=True, tilt_deg=0.8, noise_sigma=8, jitter_seed=901)),
        "sections": u2_secs,
    })

    # U-P03: Scanned JPG using Segoe UI, combined BP + Employee IDs, lighting gradient
    u3_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 120, "dia": 78},
            {"emp_id": 103, "sys": 134, "dia": 86},
            {"emp_id": 104, "sys": 116, "dia": 72},
            {"emp_id": 106, "sys": 110, "dia": 68},
        ]},
        {"heading": "CLMD", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 117, "sys": 128, "dia": 82},
            {"emp_id": 121, "sys": 138, "dia": 88},
            {"emp_id": 123, "sys": 122, "dia": 76},
            {"emp_id": 125, "sys": 118, "dia": 74},
            {"emp_id": 126, "sys": 124, "dia": 80},
        ]},
    ]
    sheets.append({
        "id": "UP03_segoeui_camera_ids.jpg", "category": "printed", "mime": "image/jpeg",
        "bytes": pil_to_bytes(render_sheet_image(u3_secs, "2026-12-13", show_id=True, name_font="segoeui.ttf", bp_font="segoeui.ttf", name_size=24, bp_size=24, tilt_deg=-1.0, noise_sigma=9, gradient=True, jitter_seed=902), "JPEG", 80),
        "sections": u3_secs,
    })

    # U-P04: Scanned PNG using Times New Roman serif font, 10 rows across 2 divisions
    u4_secs = [
        {"heading": "Finance Division", "office": "Finance Division", "rows": [
            {"emp_id": 109, "sys": 136, "dia": 86},
            {"emp_id": 111, "sys": 120, "dia": 78},
            {"emp_id": 113, "sys": 128, "dia": 82},
            {"emp_id": 114, "sys": 116, "dia": 74},
            {"emp_id": 108, "sys": 124, "dia": 80},
        ]},
        {"heading": "Cash Section", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 137, "sys": 118, "dia": 76},
            {"emp_id": 138, "sys": 132, "dia": 84},
            {"emp_id": 139, "sys": 112, "dia": 70},
            {"emp_id": 140, "sys": 126, "dia": 82},
            {"emp_id": 141, "sys": 122, "dia": 78},
        ]},
    ]
    sheets.append({
        "id": "UP04_times_serif_2div.png", "category": "printed", "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(u4_secs, "2026-12-14", name_font="times.ttf", bp_font="times.ttf", name_size=25, bp_size=25, ruled_grid=True, tilt_deg=0.5, noise_sigma=6, jitter_seed=903)),
        "sections": u4_secs,
    })

    # U-P05: Digital PDF separate Systolic / Diastolic columns + Time (no pulse)
    u5_secs = [
        {"heading": "QAD", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 126, "dia": 80, "time": "08:05"},
            {"emp_id": 128, "sys": 114, "dia": 72, "time": "08:12"},
            {"emp_id": 129, "sys": 138, "dia": 88, "time": "08:18"},
            {"emp_id": 130, "sys": 120, "dia": 76, "time": "08:25"},
            {"emp_id": 131, "sys": 132, "dia": 84, "time": "08:30"},
        ]},
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 102, "sys": 118, "dia": 74, "time": "08:45"},
            {"emp_id": 104, "sys": 122, "dia": 78, "time": "08:50"},
            {"emp_id": 105, "sys": 130, "dia": 84, "time": "08:55"},
            {"emp_id": 107, "sys": 116, "dia": 72, "time": "09:02"},
        ]},
    ]
    u5_lines = [(45, 750, "DAILY BLOOD PRESSURE MONITORING   Date: 2026-12-15")]
    yy = 710
    for sec in u5_secs:
        u5_lines.append((45, yy, sec["heading"]))
        yy -= 22
        u5_lines.extend([(45, yy, "Employee Name"), (290, yy, "Systolic"), (370, yy, "Diastolic"), (455, yy, "Time")])
        yy -= 22
        for r in sec["rows"]:
            u5_lines.extend([(45, yy, BY_ID[r["emp_id"]]["full_name"]), (295, yy, str(r["sys"])), (375, yy, str(r["dia"])), (455, yy, r["time"])])
            yy -= 22
        yy -= 14
    sheets.append({"id": "UP05_digital_split_time.pdf", "category": "printed", "mime": "application/pdf", "bytes": make_digital_pdf([u5_lines]), "sections": u5_secs})

    # U-P06: 2-page scanned PDF (3 offices across 2 pages, Consolas monospace + Arial)
    u6_p1 = [
        {"heading": "Curriculum Implementation Division", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 115, "sys": 120, "dia": 78},
            {"emp_id": 116, "sys": 114, "dia": 72},
            {"emp_id": 118, "sys": 126, "dia": 82},
            {"emp_id": 119, "sys": 132, "dia": 84},
            {"emp_id": 122, "sys": 112, "dia": 70},
        ]},
    ]
    u6_p2 = [
        {"heading": "Education Support Services", "office": "Education Support Services", "rows": [
            {"emp_id": 133, "sys": 110, "dia": 68},
            {"emp_id": 135, "sys": 124, "dia": 80},
            {"emp_id": 136, "sys": 128, "dia": 82},
        ]},
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 118, "dia": 76},
            {"emp_id": 103, "sys": 134, "dia": 86},
            {"emp_id": 106, "sys": 114, "dia": 74},
        ]},
    ]
    im1 = render_sheet_image(u6_p1, "2026-12-16", name_font="calibri.ttf", bp_font="consola.ttf", jitter_seed=904).convert("RGB")
    im2 = render_sheet_image(u6_p2, "2026-12-16", name_font="calibri.ttf", bp_font="consola.ttf", jitter_seed=905).convert("RGB")
    pb = io.BytesIO()
    im1.save(pb, format="PDF", save_all=True, append_images=[im2], resolution=150.0)
    sheets.append({"id": "UP06_multipage_calibri_mono.pdf", "category": "printed", "mime": "application/pdf", "bytes": pb.getvalue(), "sections": u6_p1 + u6_p2})

    # ---- UNSEEN HANDWRITTEN HELD-OUT SHEETS (4 sheets, 32 rows) ----
    # U-H01: Printed names + MV Boli handwritten combined BP
    uh1_secs = [
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 101, "sys": 122, "dia": 78},
            {"emp_id": 102, "sys": 116, "dia": 74},
            {"emp_id": 105, "sys": 134, "dia": 86},
            {"emp_id": 107, "sys": 120, "dia": 76},
        ]},
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 109, "sys": 138, "dia": 88},
            {"emp_id": 110, "sys": 112, "dia": 70},
            {"emp_id": 112, "sys": 124, "dia": 80},
            {"emp_id": 114, "sys": 128, "dia": 82},
        ]},
    ]
    sheets.append({
        "id": "UH01_printed_names_mvboli_bp.png", "category": "handwritten", "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(uh1_secs, "2026-12-17", name_font="arial.ttf", bp_font="mvboli.ttf", name_size=24, bp_size=27, ink_color=(20, 44, 122), ruled_grid=True, row_jitter=3, tilt_deg=0.8, noise_sigma=7, jitter_seed=911)),
        "sections": uh1_secs,
    })

    # U-H02: Hand-printed (Segoe Print) names + combined BP across CLMD & Cash
    uh2_secs = [
        {"heading": "CLMD", "office": "Curriculum Implementation Division", "rows": [
            {"emp_id": 116, "sys": 114, "dia": 72},
            {"emp_id": 118, "sys": 126, "dia": 80},
            {"emp_id": 120, "sys": 118, "dia": 76},
            {"emp_id": 124, "sys": 132, "dia": 84},
        ]},
        {"heading": "Cash Section", "office": "Admin – Cash Section", "rows": [
            {"emp_id": 137, "sys": 120, "dia": 78},
            {"emp_id": 139, "sys": 110, "dia": 68},
            {"emp_id": 140, "sys": 130, "dia": 84},
            {"emp_id": 141, "sys": 122, "dia": 78},
        ]},
    ]
    sheets.append({
        "id": "UH02_segoeprint_full_sheet.png", "category": "handwritten", "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(uh2_secs, "2026-12-17", name_font="segoepr.ttf", bp_font="segoepr.ttf", name_size=24, bp_size=26, ink_color=(26, 48, 120), ruled_grid=True, row_jitter=3, tilt_deg=-0.9, noise_sigma=8, jitter_seed=912)),
        "sections": uh2_secs,
    })

    # U-H03: Printed names + Bradley Hand separate Systolic/Diastolic columns
    uh3_secs = [
        {"heading": "QAD", "office": "Quality Assurance Division (QAD)", "rows": [
            {"emp_id": 127, "sys": 124, "dia": 80},
            {"emp_id": 128, "sys": 114, "dia": 72},
            {"emp_id": 129, "sys": 140, "dia": 88},
            {"emp_id": 131, "sys": 128, "dia": 82},
        ]},
        {"heading": "ESSD", "office": "Education Support Services", "rows": [
            {"emp_id": 132, "sys": 122, "dia": 78},
            {"emp_id": 133, "sys": 112, "dia": 70},
            {"emp_id": 134, "sys": 136, "dia": 86},
            {"emp_id": 136, "sys": 120, "dia": 76},
        ]},
    ]
    sheets.append({
        "id": "UH03_printed_names_bradley_split.png", "category": "handwritten", "mime": "image/png",
        "bytes": pil_to_bytes(render_sheet_image(uh3_secs, "2026-12-18", split_cols=True, name_font="calibri.ttf", bp_font="BRADHITC.TTF", name_size=25, bp_size=29, ink_color=(18, 36, 102), ruled_grid=True, row_jitter=3, tilt_deg=0.9, noise_sigma=8, jitter_seed=913)),
        "sections": uh3_secs,
    })

    # U-H04: Cursive/loose handwriting (Ink Free + Segoe Script mix, JPEG camera photo)
    uh4_secs = [
        {"heading": "Finance", "office": "Finance Division", "rows": [
            {"emp_id": 108, "sys": 120, "dia": 78},
            {"emp_id": 111, "sys": 130, "dia": 84},
            {"emp_id": 113, "sys": 126, "dia": 80},
            {"emp_id": 114, "sys": 118, "dia": 74},
        ]},
        {"heading": "ICT U", "office": "ORD – ICT Unit", "rows": [
            {"emp_id": 103, "sys": 136, "dia": 86},
            {"emp_id": 104, "sys": 116, "dia": 74},
            {"emp_id": 106, "sys": 114, "dia": 72},
            {"emp_id": 107, "sys": 128, "dia": 82},
        ]},
    ]
    sheets.append({
        "id": "UH04_cursive_camera_jpg.jpg", "category": "handwritten", "mime": "image/jpeg",
        "bytes": pil_to_bytes(render_sheet_image(uh4_secs, "2026-12-18", name_font="segoesc.ttf", bp_font="Inkfree.ttf", name_size=25, bp_size=28, ink_color=(26, 30, 42), ruled_grid=True, row_jitter=4, tilt_deg=-1.2, noise_sigma=10, gradient=True, jitter_seed=914), "JPEG", 78),
        "sections": uh4_secs,
    })
    return sheets


def main():
    unseen = "--unseen" in sys.argv
    sheets = build_unseen_held_out_benchmark() if unseen else build_held_out_benchmark()
    summary = {
        "printed": {"sheets": 0, "total_gt": 0, "exact": 0, "error_rows": 0, "extra_rows": 0, "err_counts": {"missing_row": 0, "wrong_division": 0, "wrong_or_unmatched_employee": 0, "wrong_or_blank_bp": 0}},
        "handwritten": {"sheets": 0, "total_gt": 0, "exact": 0, "error_rows": 0, "extra_rows": 0, "err_counts": {"missing_row": 0, "wrong_division": 0, "wrong_or_unmatched_employee": 0, "wrong_or_blank_bp": 0}},
    }

    split_lbl = "STRICTLY UNSEEN HELD-OUT SPLIT" if unseen else "PRIMARY HELD-OUT SPLIT"
    print(f"=== {split_lbl} — BP SHEET BENCHMARK (BEFORE NURSE CORRECTIONS) ===\n")
    for sh in sheets:
        ocr = call_ocr(sh["bytes"], sh["mime"])
        preds = match_via_php(ocr.get("divisions", []))
        res = score_sheet(sh["sections"], preds)
        cat = sh["category"]
        s = summary[cat]
        s["sheets"] += 1
        s["total_gt"] += res["total_gt"]
        s["exact"] += res["exact"]
        s["error_rows"] += res["error_rows"]
        s["extra_rows"] += res["extra_rows"]
        for k, v in res["err_counts"].items():
            s["err_counts"][k] += v

        acc = (res["exact"] / res["total_gt"] * 100.0) if res["total_gt"] else 0.0
        print(f"[{cat.upper():11s}] {sh['id']:36s} | engine={ocr.get('engine','?'):8s} | exact={res['exact']:2d}/{res['total_gt']:2d} ({acc:5.1f}%) | errors={res['error_rows']} | extra={res['extra_rows']}")
        for e in res["errors"]:
            print(f"    -> {e}")
        for ex in res["extra_detail"]:
            print(f"    -> EXTRA: div={ex['division']!r} raw={ex['raw_name']!r} bp={ex['systolic']}/{ex['diastolic']}")

    print("\n=== CATEGORY SUMMARY (TARGET: 97.0% EXACT ROW ACCURACY BEFORE NURSE CORRECTIONS) ===")
    for cat in ("printed", "handwritten"):
        s = summary[cat]
        acc = (s["exact"] / s["total_gt"] * 100.0) if s["total_gt"] else 0.0
        met = "MEETS >=97.0% TARGET" if acc >= 97.0 else "BELOW 97.0% TARGET"
        print(
            f"{cat.upper():12s}: {s['exact']}/{s['total_gt']} exact rows ({acc:.2f}%) across {s['sheets']} held-out sheets "
            f"| errors={s['error_rows']} (missing={s['err_counts']['missing_row']}, wrong_div={s['err_counts']['wrong_division']}, "
            f"wrong_emp={s['err_counts']['wrong_or_unmatched_employee']}, wrong_bp={s['err_counts']['wrong_or_blank_bp']}) "
            f"| extra_rows={s['extra_rows']} | {met}"
        )


if __name__ == "__main__":
    main()
