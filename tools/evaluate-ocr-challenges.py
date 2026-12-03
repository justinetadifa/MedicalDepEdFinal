"""Dedicated OCR Challenge Suite Runner (Section 7 verification).

Evaluates five targeted OCR failure modes separately from aggregate accuracy:
1. Skewed & 90-degree rotated scan photos (CPU geometry correction)
2. Two independent side-by-side panels (distinct from paired SI/Conventional)
3. Paired SI & Conventional unit columns across page breaks
4. Ambiguous columns & field-level review reasons (OCR confidence vs parser uncertainty)
5. Manual-review forms (multi-visit summary matrix & checkbox cytology)

Reports wrong-row assignments, wrong-unit assignments, missing rows, review-reason flags,
and manual-review outcomes separately from aggregate accuracy.
"""

import io
import sys
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from ocr.server import (  # noqa: E402
    REASON_APPROX_TEST_NAME,
    REASON_UNCERTAIN_CHARS,
    REASON_UNCLEAR_COLUMN,
    extract,
    parse_report,
)


def _render_image(lines, rotate_deg=0.0):
    img = Image.new("RGB", (1100, 760), (255, 255, 255))
    draw = ImageDraw.Draw(img)
    try:
        font = ImageFont.truetype("C:/Windows/Fonts/consola.ttf", 24)
    except OSError:
        font = ImageFont.load_default()
    y = 48
    for line in lines:
        draw.text((64, y), line, fill=(20, 20, 20), font=font)
        y += 42
    if rotate_deg:
        img = img.rotate(rotate_deg, resample=Image.Resampling.BICUBIC, expand=True, fillcolor=(245, 245, 245))
    buf = io.BytesIO()
    img.save(buf, format="PNG")
    return buf.getvalue()


def score_structured(expected_rows, actual_rows):
    """Score rows separating missing rows, wrong-row value assignments, and wrong-unit assignments."""
    wrong_row = 0
    wrong_unit = 0
    missing_rows = 0
    matched_fields = 0
    total_fields = len(expected_rows) * 3
    used = set()

    for exp_name, exp_val, exp_unit in expected_rows:
        idx = next(
            (i for i, r in enumerate(actual_rows) if i not in used and r.get("test_name", "").strip().lower() == exp_name.lower()),
            None,
        )
        if idx is None:
            missing_rows += 1
            continue
        used.add(idx)
        row = actual_rows[idx]
        matched_fields += 1  # test_name matched
        if row.get("result_value", "") == exp_val:
            matched_fields += 1
        else:
            # Check if a neighbor row's value leaked into this row
            neighbor_vals = {v for n, v, _ in expected_rows if n.lower() != exp_name.lower() and v}
            if row.get("result_value", "") in neighbor_vals:
                wrong_row += 1
        if row.get("unit", "") == exp_unit:
            matched_fields += 1
        else:
            wrong_unit += 1

    return {
        "matched": matched_fields,
        "total": total_fields,
        "missing_rows": missing_rows,
        "wrong_row": wrong_row,
        "wrong_unit": wrong_unit,
    }


def main():
    print("=" * 84)
    print("DepEd RO I OCR Challenge Suite (Fictional Fixtures — Distinct Failure-Mode Report)")
    print("=" * 84)

    base_lines = [
        "Northstar Fictional Diagnostic Center",
        "Laboratory Report   Report No: NFDC-774   Date Collected: 21 Nov 2026",
        "Test                     Result     Unit      Reference Range",
        "Fasting blood glucose    142        mg/dL     70 - 100",
        "Total cholesterol        218        mg/dL     < 200",
        "Creatinine               0.94       mg/dL     0.60 - 1.20",
    ]
    base_expected = [
        ("Fasting blood glucose", "142", "mg/dL"),
        ("Total cholesterol", "218", "mg/dL"),
        ("Creatinine", "0.94", "mg/dL"),
    ]

    cases = []

    # 1a. Skewed photo (+6.5 deg)
    res_skew = extract(_render_image(base_lines, rotate_deg=6.5), "image/png", setting="rapidocr")
    cases.append(("CHAL-01 skew_6.5deg", "recognized", res_skew["document_check"], score_structured(base_expected, res_skew["results"]), res_skew["results"]))

    # 1b. Sideways rotated photo (90 deg)
    res_rot = extract(_render_image(base_lines, rotate_deg=90.0), "image/png", setting="rapidocr")
    cases.append(("CHAL-02 rotate_90deg", "recognized", res_rot["document_check"], score_structured(base_expected, res_rot["results"]), res_rot["results"]))

    # 2. Two independent side-by-side panels
    two_panel_txt = """Baguio Fictional Medical Center
Laboratory Report   Report No: BFMC-501   Date Collected: 20 Nov 2026
HEMATOLOGY                                     URINALYSIS
TEST           RESULT   UNIT       REFERENCE    TEST             RESULT     UNIT
Hemoglobin     142      g/L        120-160      Color            Yellow
Hematocrit     42.5     %          38-47        Specific gravity 1.020
WBC            6.2      x10^9/L    4.5-10.0     Protein          Negative
Platelet count 260      x10^9/L    150-400      Urine WBC        1-2        /hpf
"""
    res_two = parse_report(two_panel_txt, "pdf-text")
    exp_two = [
        ("Hemoglobin", "142", "g/L"),
        ("Hematocrit", "42.5", "%"),
        ("WBC", "6.2", "x10^9/L"),
        ("Platelet count", "260", "x10^9/L"),
        ("Color", "Yellow", ""),
        ("Specific gravity", "1.020", ""),
        ("Protein", "Negative", ""),
        ("Urine WBC", "1-2", "/hpf"),
    ]
    cases.append(("CHAL-03 two_indep_panels", "recognized", res_two["document_check"], score_structured(exp_two, res_two["results"]), res_two["results"]))

    # 3. Paired SI + Conventional with blank cell and repeated page-break header
    paired_txt = """Cedar Diagnostic Laboratory
CHEMISTRY RESULT
Patient Name: Fictional Patient    Age: 34    Date: 17 Nov 2026
Control Number: FICTION-102
TEST           RESULT       NORMAL VALUES         RESULT           NORMAL VALUES
               (S.I. UNIT)  (S.I. UNIT)           CONVENTIONAL     CONVENTIONAL UNIT
CREATININE     58.3         M: 70 - 115 umol/L     0.66            M: 0.80 - 1.30 mg/dL
                            F: 44 - 80 umol/L                      F: 0.50 - 0.90 mg/dL
LDL            2.64         <2.6 mmol/L                            <100 mg/dL
\f
TEST           RESULT       NORMAL VALUES         RESULT           NORMAL VALUES
               (S.I. UNIT)  (S.I. UNIT)           CONVENTIONAL     CONVENTIONAL UNIT
SGPT/ALT       22.1         <45 IU/L               22.10           <45 IU/L
"""
    res_pair = parse_report(paired_txt, "pdf-text")
    exp_pair = [
        ("CREATININE", "58.3", "umol/L"),
        ("CREATININE", "0.66", "mg/dL"),
        ("LDL", "2.64", "mmol/L"),
        ("LDL", "", "mg/dL"),
        ("SGPT/ALT", "22.1", "IU/L"),
        ("SGPT/ALT", "22.10", "IU/L"),
    ]
    cases.append(("CHAL-04 paired_si_conv", "recognized", res_pair["document_check"], score_structured(exp_pair, res_pair["results"]), res_pair["results"]))

    # 4. Ambiguous columns + distinct OCR confidence vs parser uncertainty
    ambig_txt = """Harbor Fictional Lab
Laboratory Report   Report No: HFL-89   Date: 2026-11-21
Hemogiobin       139       120-160g/L
Creatinine       0.92      0.60-1.20mg/dL
Glucose          99        70-100mg/dL
Uric acid                  3.5-7.2mg/dL
"""
    res_amb = parse_report(ambig_txt, "rapidocr", token_confidences=[("0.92", 0.74), ("139", 0.97), ("99", 0.98)])
    exp_amb = [
        ("Hemoglobin", "139", "g/L"),
        ("Creatinine", "0.92", "mg/dL"),
        ("Glucose", "99", "mg/dL"),
        ("Uric acid", "", "mg/dL"),
    ]
    cases.append(("CHAL-05 ambig_cols_flags", "recognized", res_amb["document_check"], score_structured(exp_amb, res_amb["results"]), res_amb["results"]))

    # 5. Manual-review forms (multi-visit matrix + Bethesda checkbox cytology)
    manual_forms = [
        ("CHAL-06 manual_multivisit", """Northstar Fictional Lab
Laboratory Summary   Date: 2026-11-20
Test                2024    2025    2026
Fasting glucose     95      102     118
Total cholesterol   180     190     210
"""),
        ("CHAL-07 manual_cytology", """Ilocos Fictional Pathology Clinic
CYTOLOGY REPORT (BETHESDA SYSTEM)
Date: 2026-11-18   Report No: CYT-91
[X] Satisfactory for evaluation
[X] Negative for intraepithelial lesion or malignancy
"""),
    ]
    manual_outcomes = []
    for cid, txt in manual_forms:
        out = parse_report(txt, "rapidocr")
        ok_manual = out["document_check"] == "manual_review" and len(out["results"]) == 0
        manual_outcomes.append((cid, out["document_check"], len(out["results"]), ok_manual))

    tot_matched = tot_fields = tot_missing = tot_wrow = tot_wunit = 0
    for cid, exp_chk, act_chk, sc, rows in cases:
        tot_matched += sc["matched"]
        tot_fields += sc["total"]
        tot_missing += sc["missing_rows"]
        tot_wrow += sc["wrong_row"]
        tot_wunit += sc["wrong_unit"]
        flagged = sum(1 for r in rows if r.get("review_reasons"))
        pct = 100.0 * sc["matched"] / sc["total"] if sc["total"] else 0.0
        print(
            f"{cid:25s} | check={act_chk:13s} (exp={exp_chk:10s}) | "
            f"{sc['matched']:2d}/{sc['total']:2d} ({pct:5.1f}%) | "
            f"missing_rows={sc['missing_rows']} wrong_row={sc['wrong_row']} wrong_unit={sc['wrong_unit']} flagged_rows={flagged}"
        )

    print("\n--- Manual-Review Safety Outcomes (Tracked Separately) ---")
    for cid, act_chk, nrows, ok in manual_outcomes:
        print(f"  {cid:25s} | outcome={act_chk:13s} | fabricated_rows={nrows} | status={'PASS' if ok else 'FAIL'}")

    # Verify distinct review-reason labels in CHAL-05
    amb_reasons = {r["test_name"]: r.get("review_reasons", []) for r in res_amb["results"]}
    print("\n--- Field-Level Uncertainty Check (CHAL-05) ---")
    for name, reasons in amb_reasons.items():
        print(f"  {name:18s}: {reasons}")
    assert REASON_APPROX_TEST_NAME in amb_reasons["Hemoglobin"]
    assert REASON_UNCERTAIN_CHARS in amb_reasons["Creatinine"]
    assert REASON_UNCLEAR_COLUMN in amb_reasons["Uric acid"]

    print("\n--- Challenge Aggregate (Structured Cases Only) ---")
    agg = 100.0 * tot_matched / tot_fields if tot_fields else 0.0
    print(
        f"Fields: {tot_matched}/{tot_fields} ({agg:.2f}%) | Missing rows: {tot_missing} | "
        f"Wrong-row assignments: {tot_wrow} | Wrong-unit assignments: {tot_wunit} | "
        f"Manual-review safe: {sum(1 for *_, ok in manual_outcomes if ok)}/{len(manual_outcomes)}"
    )
    if tot_missing or tot_wrow or tot_wunit or any(not ok for *_, ok in manual_outcomes):
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
