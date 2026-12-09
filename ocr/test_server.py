import io
import unittest
from PIL import Image, ImageDraw, ImageFont

from ocr.server import (
    REASON_APPROX_TEST_NAME,
    REASON_UNCERTAIN_CHARS,
    REASON_UNCLEAR_COLUMN,
    extract,
    parse_report,
)


def _render_synthetic_lab_image(lines, rotate_deg=0.0):
    """Render a crisp fictional lab report image on white paper, optionally skewed/rotated for geometry tests."""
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


class PairedChemistryTests(unittest.TestCase):
    def test_reference_cells_keep_their_own_units_and_cannot_fill_blank_results(self):
        text = """Cedar Diagnostic Laboratory
CHEMISTRY RESULT
Patient Name: Fictional Patient    Age: 34    Date: 17 Nov 2026
Control Number: FICTION-102
TEST           RESULT       NORMAL VALUES         RESULT           NORMAL VALUES
               (S.I. UNIT)  (S.I. UNIT)           CONVENTIONAL     CONVENTIONAL UNIT
CREATININE     58.3         M: 70 - 115 umol/L     0.66            M: 0.80 - 1.30 mg/dL
                            F: 44 - 80 umol/L                      F: 0.50 - 0.90 mg/dL
LDL            2.64         <2.6 mmol/L                            <100 mg/dL
HDL                         >1.15 mmol/L          47.18           >44 mg/dL
\f
TEST           RESULT       NORMAL VALUES         RESULT           NORMAL VALUES
               (S.I. UNIT)  (S.I. UNIT)           CONVENTIONAL     CONVENTIONAL UNIT
SGPT/ALT       22.1         <45 IU/L               22.10           <45 IU/L
Remarks: Fictional training report.
"""
        report = parse_report(text, "pdf-text")
        self.assertEqual(report["document_check"], "recognized")
        self.assertEqual(report["fields"]["report_date"], "2026-11-17")
        self.assertEqual(
            [(row["test_name"], row["result_value"], row["unit"]) for row in report["results"]],
            [
                ("CREATININE", "58.3", "umol/L"),
                ("CREATININE", "0.66", "mg/dL"),
                ("LDL", "2.64", "mmol/L"),
                ("LDL", "", "mg/dL"),
                ("HDL", "", "mmol/L"),
                ("HDL", "47.18", "mg/dL"),
                ("SGPT/ALT", "22.1", "IU/L"),
                ("SGPT/ALT", "22.10", "IU/L"),
            ],
        )
        self.assertEqual(report["results"][0]["reference_range"], "M: 70 - 115 umol/L | F: 44 - 80 umol/L")
        self.assertEqual(report["results"][1]["reference_range"], "M: 0.80 - 1.30 mg/dL | F: 0.50 - 0.90 mg/dL")
        self.assertEqual(report["results"][3]["reference_range"], "<100 mg/dL")
        # Blank LDL conventional and HDL SI cells must carry parser column-uncertainty flag, never guessed values.
        self.assertIn(REASON_UNCLEAR_COLUMN, report["results"][3]["review_reasons"])
        self.assertIn(REASON_UNCLEAR_COLUMN, report["results"][4]["review_reasons"])

    def test_medisense_hematology_and_portal_urinalysis_ocr_recovery(self):
        hema = """Medisense Labor   Center, Inc.
HEMATCLOGYRESULT
Patient Name: Fictional Employee   Gender: FEMALE   Age: 53   Date: 15-Oct-24
Company: DEPARTMENT OF EDUCATION - REGION I   Control Number: 0856161
TEST              RESULT      NORMALVALUES      UNIT
Hemogiobin        139         M:120-170         gL
                              F:140-160
Hemalooit         40.9        M:40-54           %
                              F:38-47
Red Bloo C        4.81        M4.6-6.0          X1012L
                              F:4.0-5.5
Whlte Blood Cel   5.85        5-10              X109/L
Nourtrophii       39.0        40-70
Lymphocyte        50.6        20-40
Monacyle          7.4         0-10
"""
        r_hema = parse_report(hema, "rapidocr")
        self.assertEqual(r_hema["document_check"], "recognized")
        self.assertEqual(r_hema["fields"]["laboratory"], "Medisense Laboratory Center, Inc.")
        self.assertEqual(r_hema["fields"]["report_no"], "0856161")
        self.assertEqual(r_hema["fields"]["report_date"], "2024-10-15")
        got = {row["test_name"]: (row["result_value"], row["unit"]) for row in r_hema["results"]}
        self.assertEqual(got["Hemoglobin"], ("139", "g/L"))
        self.assertEqual(got["Hematocrit"], ("40.9", "%"))
        self.assertEqual(got["Red Blood Cell"], ("4.81", "x10^12/L"))
        self.assertEqual(got["White Blood Cell"], ("5.85", "x10^9/L"))
        self.assertEqual(got["Neutrophil"], ("39.0", ""))
        self.assertEqual(got["Monocyte"], ("7.4", ""))
        # Fuzzy-matched test names must carry explicit approximate-match review reasons.
        reasons_by_name = {row["test_name"]: row["review_reasons"] for row in r_hema["results"]}
        self.assertIn(REASON_APPROX_TEST_NAME, reasons_by_name["Hemoglobin"])
        self.assertIn(REASON_APPROX_TEST_NAME, reasons_by_name["Hematocrit"])
        self.assertNotIn(REASON_APPROX_TEST_NAME, reasons_by_name["Lymphocyte"])

        portal = """Chemistry Result | Hematology Result | Urinalysis Result
Result date   Test            Result
06/01/2024    Color           YELLOW
06/01/2024    SpGravity       1.025
06/01/2024    Glucose         +++
06/01/2024    WBC             3-5/HPF
06/01/2024    RBC             1-3/HPF
"""
        r_portal = parse_report(portal, "rapidocr")
        self.assertEqual(r_portal["document_check"], "recognized")
        pgot = {row["test_name"]: (row["result_value"], row["unit"]) for row in r_portal["results"]}
        self.assertEqual(pgot["Color"], ("YELLOW", ""))
        self.assertEqual(pgot["SpGravity"], ("1.025", ""))
        self.assertEqual(pgot["Glucose"], ("+++", ""))
        self.assertEqual(pgot["WBC"], ("3-5", "/HPF"))
        self.assertEqual(pgot["RBC"], ("1-3", "/HPF"))


class OcrChallengeFixtureTests(unittest.TestCase):
    def test_two_independent_side_by_side_panels_keep_local_columns_separate(self):
        text = """Baguio Fictional Medical Center
Laboratory Report   Report No: BFMC-501   Date Collected: 20 Nov 2026
HEMATOLOGY                                     URINALYSIS
TEST           RESULT   UNIT       REFERENCE    TEST             RESULT     UNIT
Hemoglobin     142      g/L        120-160      Color            Yellow
Hematocrit     42.5     %          38-47        Specific gravity 1.020
WBC            6.2      x10^9/L    4.5-10.0     Protein          Negative
Platelet count 260      x10^9/L    150-400      Urine WBC        1-2        /hpf
"""
        report = parse_report(text, "pdf-text")
        self.assertEqual(report["document_check"], "recognized")
        got = {(r["panel"], r["test_name"]): (r["result_value"], r["unit"], r["reference_range"]) for r in report["results"]}
        self.assertEqual(got[("Hematology", "Hemoglobin")], ("142", "g/L", "120-160"))
        self.assertEqual(got[("Hematology", "WBC")], ("6.2", "x10^9/L", "4.5-10.0"))
        self.assertEqual(got[("Urinalysis", "Color")], ("Yellow", "", ""))
        self.assertEqual(got[("Urinalysis", "Specific gravity")], ("1.020", "", ""))
        self.assertEqual(got[("Urinalysis", "Urine WBC")], ("1-2", "/hpf", ""))
        self.assertEqual(len(report["results"]), 8)

    def test_distinguishes_ocr_character_confidence_from_parser_uncertainty(self):
        text = """Harbor Fictional Lab
Laboratory Report   Report No: HFL-88   Date: 2026-11-21
Test                    Result     Unit      Reference Range
Fasting blood glucose   142        mg/dL     70 - 100
Total cholesterol       185        mg/dL     < 200
"""
        # High parser certainty on row 1, low OCR character score on '142' only.
        report = parse_report(text, "rapidocr", token_confidences=[("142", 0.72), ("185", 0.99)])
        by_name = {r["test_name"]: r for r in report["results"]}
        self.assertIn(REASON_UNCERTAIN_CHARS, by_name["Fasting blood glucose"]["review_reasons"])
        self.assertNotIn(REASON_UNCLEAR_COLUMN, by_name["Fasting blood glucose"]["review_reasons"])
        self.assertEqual(by_name["Total cholesterol"]["review_reasons"], [])

    def test_manual_review_forms_do_not_fabricate_rows(self):
        multi_visit = """Northstar Fictional Lab
Laboratory Summary   Date: 2026-11-20
Test                2024    2025    2026
Fasting glucose     95      102     118
Total cholesterol   180     190     210
"""
        mv = parse_report(multi_visit, "pdf-text")
        self.assertEqual(mv["document_check"], "manual_review")
        self.assertEqual(mv["results"], [])

        cytology = """Ilocos Fictional Pathology Clinic
CYTOLOGY REPORT (BETHESDA SYSTEM)
Date: 2026-11-18   Report No: CYT-91
[X] Satisfactory for evaluation
[X] Negative for intraepithelial lesion or malignancy
Interpretation: Normal cervical cytology.
"""
        cy = parse_report(cytology, "rapidocr")
        self.assertEqual(cy["document_check"], "manual_review")
        self.assertEqual(cy["results"], [])

    def test_skewed_and_rotated_scan_geometry_correction(self):
        lines = [
            "Northstar Fictional Diagnostic Center",
            "Laboratory Report   Report No: NFDC-774   Date Collected: 21 Nov 2026",
            "Test                     Result     Unit      Reference Range",
            "Fasting blood glucose    142        mg/dL     70 - 100",
            "Total cholesterol        218        mg/dL     < 200",
            "Creatinine               0.94       mg/dL     0.60 - 1.20",
        ]
        # 6.5-degree skewed scan
        skewed_bytes = _render_synthetic_lab_image(lines, rotate_deg=6.5)
        res_skew = extract(skewed_bytes, "image/png", setting="rapidocr")
        self.assertEqual(res_skew["document_check"], "recognized")
        got = {r["test_name"].lower(): (r["result_value"], r["unit"]) for r in res_skew["results"]}
        self.assertEqual(got.get("fasting blood glucose"), ("142", "mg/dL"))
        self.assertEqual(got.get("total cholesterol"), ("218", "mg/dL"))
        self.assertEqual(got.get("creatinine"), ("0.94", "mg/dL"))

        # 90-degree sideways scan
        sideways_bytes = _render_synthetic_lab_image(lines, rotate_deg=90.0)
        res_rot = extract(sideways_bytes, "image/png", setting="rapidocr")
        self.assertEqual(res_rot["document_check"], "recognized")
        got_rot = {r["test_name"].lower(): (r["result_value"], r["unit"]) for r in res_rot["results"]}
        self.assertEqual(got_rot.get("fasting blood glucose"), ("142", "mg/dL"))
        self.assertEqual(got_rot.get("total cholesterol"), ("218", "mg/dL"))

    def test_ecg_header_parameter_extraction_and_bounds(self):
        btl_ecg = """La Union Medical Diagnostic Center & Hospital, Inc.
Test Date: 1/14/2025 11:57:20 AM    Test type: Resting ECG
HR 68bpm   PQ(PR) 174ms   QRS 102ms   QT 382ms   QTc(Baz) 409ms   QRS-axis 47 deg
25.00 mm/sec   10.00 mm/mV
"""
        res = parse_report(btl_ecg, "rapidocr", doc_type="ecg")
        self.assertEqual(res["fields"].get("detected_type"), "ecg")
        self.assertEqual(res["fields"].get("laboratory"), "La Union Medical Diagnostic Center & Hospital, Inc.")
        self.assertEqual(res["fields"].get("report_date"), "2025-01-14")
        got = {r["test_name"]: (r["result_value"], r["unit"], r["panel"]) for r in res["results"]}
        self.assertEqual(got["Heart Rate"], ("68", "bpm", "ECG"))
        self.assertEqual(got["R-R Interval"], ("882", "ms", "ECG"))
        self.assertEqual(got["PR Interval"], ("174", "ms", "ECG"))
        self.assertEqual(got["QRS Duration"], ("102", "ms", "ECG"))
        self.assertEqual(got["QT Interval"], ("382", "ms", "ECG"))
        self.assertEqual(got["QTc Interval"], ("409", "ms", "ECG"))
        self.assertEqual(got["QRS Axis"], ("47", "deg", "ECG"))

        # GE/Philips combined QT/QTc + out-of-range garbage rejection (HR 999 ignored)
        ge_ecg = """Regional Heart Diagnostic Clinic
12-Lead ECG   Date: 2026-03-19
Vent. rate: 76 bpm   PR int: 158 ms   QRS dur: 92 ms   QT/QTc: 374/418 ms   P-R-T axes: 45 52 38
"""
        res2 = parse_report(ge_ecg, "rapidocr", doc_type="ecg")
        got2 = {r["test_name"]: r["result_value"] for r in res2["results"]}
        self.assertEqual(got2["Heart Rate"], "76")
        self.assertEqual(got2["R-R Interval"], "789")
        self.assertEqual(got2["PR Interval"], "158")
        self.assertEqual(got2["QRS Duration"], "92")
        self.assertEqual(got2["QT Interval"], "374")
        self.assertEqual(got2["QTc Interval"], "418")
        self.assertEqual(got2["QRS Axis"], "52")

        # Synthetic ECG image with top-header crop pass
        ecg_img = _render_synthetic_lab_image([
            "La Union Medical Diagnostic Center & Hospital, Inc.",
            "Test Date: 1/14/2025    Test type: Resting ECG",
            "HR 72 bpm   RR 833 ms   PQ(PR) 164 ms   QRS 96 ms   QT 378 ms   QTc 414 ms",
        ])
        res_img = extract(ecg_img, "image/png", setting="rapidocr", attachment=True, doc_type="ecg")
        got_img = {r["test_name"]: r["result_value"] for r in res_img["results"]}
        self.assertEqual(got_img.get("Heart Rate"), "72")
        self.assertEqual(got_img.get("PR Interval"), "164")
        self.assertEqual(got_img.get("QRS Duration"), "96")
        self.assertEqual(got_img.get("QTc Interval"), "414")


if __name__ == "__main__":
    unittest.main()
