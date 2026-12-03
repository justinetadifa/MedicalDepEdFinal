"""Local Python OCR evaluator for DepEd RO I Employee Health Portal.

Sends each report in an answer-key JSON to the local /extract endpoint (default:
http://127.0.0.1:8765/extract) and compares the unedited OCR response against the
human-verified answer key BEFORE any nurse or doctor corrections.

Scoring rules:
- Required fields per report = 3 header fields (report_no, report_date, laboratory)
  + 3 fields per expected result row (test_name, result_value, unit).
- Exact-match accuracy = correctly_extracted_required_fields / all_expected_required_fields.
- Missing and incorrect fields both count as errors.
- Extra (unexpected) rows are tracked SEPARATELY and do not inflate the denominator.
- Every value and unit is checked for attachment to the right test (misattachments are
  explicitly detected and counted). Decimals and inequality signs must match as printed.
- Validates that no report_group leaks across 'dev' and 'held_out' splits.

Windows usage:
  cd /d C:\\xampp\\htdocs\\deped-medical-v2
  conda activate deped-ocr
  python tools\\evaluate-ocr.py --answer-key evaluation\\fictional\\answer-key.json --split held_out
"""

import argparse
from collections import Counter, defaultdict
import json
import mimetypes
import statistics
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

HEADER_FIELDS = ("report_no", "report_date", "laboratory")
ROW_FIELDS = ("test_name", "result_value", "unit")
EXTRA_ROW_FIELDS = ("panel", "reference_range", "remark")
TARGET_ACCURACY = 97.0


def norm_space(value):
    """Collapse surrounding/internal whitespace without altering decimals, signs, or casing."""
    return " ".join(str(value or "").strip().split())


def canonical_test_key(name):
    """Normalize only spacing and case when locating which extracted row corresponds to an expected test."""
    return norm_space(name).lower()


def validate_split_integrity(reports):
    """Fail fast if different captures of the same report_group appear in both dev and held_out."""
    group_splits = defaultdict(set)
    for item in reports:
        split = item.get("split", "unspecified")
        if split in ("dev", "held_out"):
            group_splits[item["report_group"]].add(split)
    leaks = {grp: sorted(splits) for grp, splits in group_splits.items() if len(splits) > 1}
    if leaks:
        raise ValueError(f"Split leakage detected! Same report_group appears in multiple splits: {leaks}")


def call_extract(ocr_url, file_bytes, mime):
    """POST raw document bytes to the local OCR server and return (status_code, json_payload, elapsed_ms)."""
    req = urllib.request.Request(
        ocr_url.rstrip("/") + "/extract",
        data=file_bytes,
        headers={"Content-Type": mime},
        method="POST",
    )
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    t0 = time.perf_counter()
    try:
        with opener.open(req, timeout=60) as resp:
            body = json.loads(resp.read().decode("utf-8"))
            return resp.status, body, (time.perf_counter() - t0) * 1000.0
    except urllib.error.HTTPError as err:
        raw = err.read().decode("utf-8", "replace")
        try:
            body = json.loads(raw)
        except json.JSONDecodeError:
            body = {"message": raw}
        return err.code, body, (time.perf_counter() - t0) * 1000.0


def evaluate_case(expected, actual):
    """Score one OCR response against its answer key.

    Returns a metrics dict containing exact matches, total expected required fields,
    missing/incorrect counts, value/unit misattachment counts, extra rows (tracked separately),
    and detailed failure items for root-cause reporting.
    """
    exact = 0
    total = 0
    missing = 0
    incorrect = 0
    misattached_values = 0
    misattached_units = 0
    failures = []

    exp_fields = expected.get("fields", {})
    act_fields = actual.get("fields", {}) or {}
    for key in HEADER_FIELDS:
        total += 1
        e_val = str(exp_fields.get(key, ""))
        a_val = str(act_fields.get(key, ""))
        if e_val == a_val:
            exact += 1
        elif e_val != "" and a_val == "":
            missing += 1
            failures.append((f"missing_header:{key}", f"field.{key}: missing (expected {e_val!r})"))
        else:
            incorrect += 1
            failures.append((f"wrong_header:{key}", f"field.{key}: expected {e_val!r}, got {a_val!r}"))

    exp_rows = expected.get("results", [])
    act_rows = list(actual.get("results", []) or [])
    used_actual = set()

    # Build lookup of all extracted values/units by test so we can detect cross-row misattachment.
    all_act_values = [(j, norm_space(r.get("test_name", "")), norm_space(r.get("result_value", "")), norm_space(r.get("unit", ""))) for j, r in enumerate(act_rows)]

    for idx, e_row in enumerate(exp_rows):
        e_name_raw = str(e_row.get("test_name", ""))
        e_key = canonical_test_key(e_name_raw)
        e_val = str(e_row.get("result_value", ""))
        e_unit = str(e_row.get("unit", ""))
        required_metadata = [key for key in EXTRA_ROW_FIELDS if key in e_row]

        match_idx = None
        for j, a_row in enumerate(act_rows):
            if j not in used_actual and canonical_test_key(a_row.get("test_name", "")) == e_key:
                match_idx = j
                break

        if match_idx is None:
            for key in (*ROW_FIELDS, *required_metadata):
                ev = e_row.get(key, "")
                total += 1
                missing += 1
                failures.append((f"missing_row:{key}", f"row[{idx}]({e_name_raw}).{key}: missing row (expected {ev!r})"))
            # Check whether this test's printed value ended up attached to a different test row.
            if e_val:
                elsewhere = [tn for j, tn, av, _ in all_act_values if av == e_val and canonical_test_key(tn) != e_key]
                if elsewhere:
                    misattached_values += 1
                    failures.append(("misattached_value", f"value {e_val!r} for {e_name_raw!r} appeared under {elsewhere[0]!r}"))
            continue

        used_actual.add(match_idx)
        a_row = act_rows[match_idx]
        a_name = str(a_row.get("test_name", ""))
        a_val = str(a_row.get("result_value", ""))
        a_unit = str(a_row.get("unit", ""))

        # Match rows by name for alignment, then score the actual printed text.
        total += 1
        if a_name == e_name_raw:
            exact += 1
        else:
            incorrect += 1
            failures.append(("wrong_test_name", f"row[{idx}].test_name: expected {e_name_raw!r}, got {a_name!r}"))

        # 2. result_value exact match (preserves exact decimals & inequality signs)
        total += 1
        if a_val == e_val:
            exact += 1
        elif a_val == "" and e_val != "":
            missing += 1
            failures.append(("missing_value", f"row[{idx}]({e_name_raw}).result_value: missing (expected {e_val!r})"))
        else:
            incorrect += 1
            # Check if a_val actually belongs to a different expected test row (value attached to wrong test).
            other_exp = [norm_space(r.get("test_name", "")) for k, r in enumerate(exp_rows) if k != idx and norm_space(r.get("result_value", "")) == a_val]
            if other_exp:
                misattached_values += 1
                failures.append(("misattached_value", f"row[{idx}]({e_name_raw}).result_value: got {a_val!r} (belongs to {other_exp[0]!r}), expected {e_val!r}"))
            else:
                failures.append(("wrong_value", f"row[{idx}]({e_name_raw}).result_value: expected {e_val!r}, got {a_val!r}"))

        # 3. unit exact match (preserves printed unit casing & symbols)
        total += 1
        if a_unit == e_unit:
            exact += 1
        elif a_unit == "" and e_unit != "":
            missing += 1
            failures.append(("missing_unit", f"row[{idx}]({e_name_raw}).unit: missing (expected {e_unit!r})"))
        else:
            incorrect += 1
            other_unit = [norm_space(r.get("test_name", "")) for k, r in enumerate(exp_rows) if k != idx and norm_space(r.get("unit", "")) == a_unit and a_unit != ""]
            if other_unit and a_unit != e_unit:
                misattached_units += 1
            failures.append(("wrong_unit", f"row[{idx}]({e_name_raw}).unit: expected {e_unit!r}, got {a_unit!r}"))

        for key in required_metadata:
            total += 1
            expected_value = str(e_row[key])
            actual_value = str(a_row.get(key, ""))
            if expected_value == actual_value:
                exact += 1
            elif actual_value == "":
                missing += 1
                failures.append((f"missing_{key}", f"row[{idx}]({e_name_raw}).{key}: missing (expected {expected_value!r})"))
            else:
                incorrect += 1
                failures.append((f"wrong_{key}", f"row[{idx}]({e_name_raw}).{key}: expected {expected_value!r}, got {actual_value!r}"))

    extra_rows = []
    for j, a_row in enumerate(act_rows):
        if j not in used_actual:
            extra_rows.append(a_row)
            failures.append(("extra_row", f"extra_row[{j}]: {a_row}"))

    return {
        "exact": exact,
        "total": total,
        "missing": missing,
        "incorrect": incorrect,
        "misattached_values": misattached_values,
        "misattached_units": misattached_units,
        "extra_rows": extra_rows,
        "failures": failures,
    }


def summarize_group(items):
    exact = sum(x["exact"] for x in items)
    total = sum(x["total"] for x in items)
    extra = sum(len(x["extra_rows"]) for x in items)
    times = [x["elapsed_ms"] for x in items]
    pct = (100.0 * exact / total) if total else 0.0
    med = statistics.median(times) if times else 0.0
    return {
        "reports": len(items),
        "exact": exact,
        "total": total,
        "accuracy_pct": round(pct, 2),
        "missing": sum(x["missing"] for x in items),
        "incorrect": sum(x["incorrect"] for x in items),
        "misattached_values": sum(x["misattached_values"] for x in items),
        "misattached_units": sum(x["misattached_units"] for x in items),
        "extra_rows": extra,
        "median_ms": round(med, 1),
        "mean_ms": round(statistics.mean(times), 1) if times else 0.0,
    }


def main():
    parser = argparse.ArgumentParser(description="Evaluate local DepEd OCR /extract endpoint against an answer key.")
    parser.add_argument("--answer-key", default="evaluation/fictional/answer-key.json", help="Path to JSON answer key.")
    parser.add_argument("--split", choices=("dev", "held_out", "manual_only", "all"), default="held_out", help="Which split to evaluate.")
    parser.add_argument("--ocr-url", default="http://127.0.0.1:8765", help="Base URL of local ocr/server.py.")
    parser.add_argument("--json-out", help="Optional path to save machine-readable evaluation results.")
    parser.add_argument("--verbose", action="store_true", help="Print every individual field failure.")
    args = parser.parse_args()

    key_path = Path(args.answer_key).resolve()
    manifest = json.loads(key_path.read_text(encoding="utf-8"))
    all_reports = manifest["reports"]
    validate_split_integrity(all_reports)

    if args.split == "all":
        selected = [r for r in all_reports if r["split"] in ("dev", "held_out")]
    else:
        selected = [r for r in all_reports if r["split"] == args.split]

    if not selected:
        print(f"No reports found for split={args.split!r} in {key_path}", file=sys.stderr)
        return 2

    is_fictional = bool(manifest.get("is_fictional", False))
    print("=" * 78)
    print(f"Dataset : {manifest.get('dataset_name', key_path.name)}")
    print(f"Split   : {args.split} ({len(selected)} captures)")
    if is_fictional:
        print("Status  : FICTIONAL EVALUATION CORPUS — Real clinic accuracy benchmark is PENDING")
    else:
        print("Status  : CLINIC PILOT BENCHMARK (De-identified hospital reports)")
    print("=" * 78)

    results = []
    failure_counts = Counter()

    for item in selected:
        fpath = (key_path.parent / item["file"]).resolve()
        mime = item.get("mime") or mimetypes.guess_type(str(fpath))[0] or "application/pdf"
        status, payload, elapsed_ms = call_extract(args.ocr_url, fpath.read_bytes(), mime)
        if status != 200:
            payload = {"fields": {}, "results": [], "warnings": [payload.get("message", f"HTTP {status}")], "engine": f"http-{status}"}
        scored = evaluate_case(item["expected"], payload)
        scored.update({
            "id": item["id"],
            "report_group": item["report_group"],
            "split": item["split"],
            "layout": item["layout"],
            "input_type": item["input_type"],
            "engine": payload.get("engine", "?"),
            "http_status": status,
            "warnings": payload.get("warnings", []),
            "elapsed_ms": round(elapsed_ms, 1),
        })
        for cat, _ in scored["failures"]:
            failure_counts[cat] += 1
        results.append(scored)

        pct = (100.0 * scored["exact"] / scored["total"]) if scored["total"] else 0.0
        print(
            f"{item['id']:8s} | {item['split']:11s} | {item['layout']:20s} | {item['input_type']:12s} | "
            f"{scored['engine']:9s} | {elapsed_ms:6.1f} ms | {scored['exact']:2d}/{scored['total']:2d} ({pct:5.1f}%) | "
            f"extra={len(scored['extra_rows'])} warn={len(scored['warnings'])}"
        )
        if args.verbose:
            for _, detail in scored["failures"]:
                print(f"    -> {detail}")

    overall = summarize_group(results)
    print("\n--- Overall Summary ---")
    print(
        f"Reports: {overall['reports']} | Required fields: {overall['exact']}/{overall['total']} "
        f"({overall['accuracy_pct']:.2f}%) | Missing: {overall['missing']} | Incorrect: {overall['incorrect']} | "
        f"Misattached val/unit: {overall['misattached_values']}/{overall['misattached_units']} | "
        f"Extra rows (separate): {overall['extra_rows']} | Median time: {overall['median_ms']} ms"
    )
    if args.split != "manual_only":
        verdict = "MEETS >= 97.0% target" if overall["accuracy_pct"] >= TARGET_ACCURACY else "BELOW 97.0% target"
        qualifier = " (fictional set; clinic pilot benchmark PENDING)" if is_fictional else ""
        print(f"Target check: {verdict}{qualifier}")

    print("\n--- By Hospital Layout ---")
    by_layout = defaultdict(list)
    for r in results:
        by_layout[r["layout"]].append(r)
    layout_summary = {}
    for layout in sorted(by_layout):
        s = summarize_group(by_layout[layout])
        layout_summary[layout] = s
        print(
            f"  {layout:22s}: {s['exact']:3d}/{s['total']:3d} ({s['accuracy_pct']:6.2f}%) | "
            f"reports={s['reports']} extra={s['extra_rows']} median={s['median_ms']:6.1f} ms"
        )

    print("\n--- By Input Type ---")
    by_input = defaultdict(list)
    for r in results:
        by_input[r["input_type"]].append(r)
    input_summary = {}
    for inp in sorted(by_input):
        s = summarize_group(by_input[inp])
        input_summary[inp] = s
        print(
            f"  {inp:22s}: {s['exact']:3d}/{s['total']:3d} ({s['accuracy_pct']:6.2f}%) | "
            f"reports={s['reports']} extra={s['extra_rows']} median={s['median_ms']:6.1f} ms"
        )

    print("\n--- Most Common Failures ---")
    if failure_counts:
        for cat, count in failure_counts.most_common(12):
            print(f"  {count:3d}x  {cat}")
    else:
        print("  None (0 failures)")

    if args.json_out:
        out_payload = {
            "dataset": manifest.get("dataset_name"),
            "is_fictional": is_fictional,
            "split": args.split,
            "overall": overall,
            "by_layout": layout_summary,
            "by_input_type": input_summary,
            "failure_counts": dict(failure_counts.most_common()),
            "reports": results,
        }
        Path(args.json_out).write_text(json.dumps(out_payload, indent=2) + "\n", encoding="utf-8")

    return 0


if __name__ == "__main__":
    sys.exit(main())
