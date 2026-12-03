# Laboratory OCR Evaluation Kit

This folder holds local-only evaluation datasets and answer keys for measuring the DepEd RO I Employee Health Portal OCR service (`http://127.0.0.1:8765/extract`) **before** any nurse or doctor edits.

Access over HTTP is blocked by `.htaccess`. Never commit real patient identifiers to Git.

## Clinic Pilot Protocol (De-identified Hospital Reports)

1. Collect de-identified reports from partner laboratories covering digital PDFs, flatbed-scanned PDFs, and built-in/USB document camera photos.
2. Place the files under `evaluation/pilot/files/` (ignored by Git via `.gitignore`) and create `evaluation/pilot/answer-key.json` using the schema in `evaluation/fictional/answer-key.json`.
3. Map expected fields to the clinic's **Laboratory Results** form:
   - Header fields: `report_no`, `report_date` (`YYYY-MM-DD`, or `""` when ambiguous/missing), `laboratory`.
   - Result rows: `test_name`, `result_value` (preserving exact decimals and inequality signs), `unit` (preserving exact printed unit, or `""` for qualitative/dimensionless tests). Include `panel`, `reference_range`, and `remark` in each pilot answer row to score those fields as well. Use empty strings where the expected cell is blank.
4. Assign every report a `report_group` ID and split into `"dev"` and `"held_out"` **before** tuning `ocr/server.py`. Keep different captures of the same physical report (e.g., scanned PDF + camera photo) in the same split.
5. Set `"is_fictional": false` in your pilot answer key and run:

```bat
conda activate deped-ocr
python tools\evaluate-ocr.py --answer-key evaluation\pilot\answer-key.json --split held_out
```

## Fictional Evaluation Corpus (Current Baseline)

Because no real de-identified hospital reports are supplied in the repository yet, `evaluation/fictional/` provides a deterministic fictional multi-hospital corpus (`dev`, `held_out`, and `manual_only` splits) to verify the evaluator and fix reproducible parser bugs while marking the real clinic accuracy benchmark as **pending**.

The existing fictional key scores three header fields and three fields per expected result row. The score compares exact strings, including case and spacing. A missing result row counts as missing for every required field on that row. Extra rows are reported separately.

Run the fictional evaluator on Windows:

```bat
cd /d C:\xampp\htdocs\deped-medical-v2
conda activate deped-ocr
python tools\evaluate-ocr.py --answer-key evaluation\fictional\answer-key.json --split all
```
