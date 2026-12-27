#!/usr/bin/env python3
"""Dynamic inventory & CI regression guard for hidden runtime postmeta, termmeta, and option gates.

Detects keys read inside mad4b-commerce without either:
  1. a writer (update/add_*_meta or update/add_option) in the plugin tree, or
  2. awareness in mad4b-site-control-plane (SCP / MCP / Readiness Alerts).

Covers ALL non-core hidden postmeta (_*), hidden termmeta (_*), and project options
(mad4b_*, shared_*, etg_*, booking_*, travel_*).
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from collections import defaultdict
from pathlib import Path

HIDDEN_KEY = r"_[a-zA-Z][a-zA-Z0-9_-]{2,}"
OPT_KEY = r"(?:mad4b|shared|etg|booking|travel)_[a-zA-Z0-9_-]+"

POSTMETA_READ_RE = re.compile(rf"get_post_meta\s*\([^,]+,\s*['\"]({HIDDEN_KEY})['\"]")
POSTMETA_WRITE_RE = re.compile(rf"(?:update|add)_post_meta\s*\([^,]+,\s*['\"]({HIDDEN_KEY})['\"]")
TERMMETA_READ_RE = re.compile(rf"get_term_meta\s*\([^,]+,\s*['\"]({HIDDEN_KEY})['\"]")
TERMMETA_WRITE_RE = re.compile(rf"(?:update|add)_term_meta\s*\([^,]+,\s*['\"]({HIDDEN_KEY})['\"]")
OPT_READ_RE = re.compile(rf"get_option\s*\(\s*['\"]({OPT_KEY})['\"]")
OPT_WRITE_RE = re.compile(rf"(?:update|add)_option\s*\(\s*['\"]({OPT_KEY})['\"]")
ANY_KEY_REF_RE = re.compile(r"['\"](_[a-zA-Z][a-zA-Z0-9_-]{2,}|(?:mad4b|shared|etg|booking|travel)_[a-zA-Z0-9_-]+)['\"]")

# Ignore standard WordPress / WooCommerce / Elementor / WPML / Yoast / RankMath core meta keys
CORE_PREFIXES = (
    "_wp_",
    "_edit_",
    "_elementor_",
    "_wc_",
    "_wcml_",
    "_icl_",
    "_yoast_",
    "_rank_math_",
    "_aioseo_",
    "_jet_",
    "_billing_",
    "_shipping_",
    "_order_",
    "_cart_",
    "_product_",
    "_customer_",
)
CORE_EXACT = {
    "_thumbnail_id",
    "_price",
    "_regular_price",
    "_sale_price",
    "_stock",
    "_stock_status",
    "_manage_stock",
    "_virtual",
    "_downloadable",
    "_sku",
    "_weight",
    "_tax_status",
    "_tax_class",
    "_currency",
    "_payment_method",
    "_payment_method_title",
    "_transaction_id",
    "_menu_item_object_id",
    "_menu_item_object",
    "_menu_item_type",
    "_menu_item_url",
}

SKIP_DIRS = {".git", "vendor", "node_modules", "tests", "__pycache__"}


def is_core_meta(key: str) -> bool:
    return key in CORE_EXACT or key.startswith(CORE_PREFIXES)


def iter_php_files(root: Path):
    if not root.is_dir():
        return
    for dirpath, dirnames, filenames in os.walk(root):
        dirnames[:] = sorted(d for d in dirnames if d not in SKIP_DIRS)
        for name in sorted(filenames):
            if name.endswith(".php") and ".bak" not in name:
                yield Path(dirpath) / name


def build_orphans(reads: dict[str, set[str]], writes: dict[str, set[str]], scp_refs: dict[str, set[str]]) -> dict:
    out = {}
    for key in sorted(reads):
        if not writes.get(key) and not scp_refs.get(key):
            files = sorted(reads[key])
            out[key] = {"read_file_count": len(files), "files": files}
    return out


def scan(repo_root: Path) -> dict:
    commerce = repo_root / "wp-content" / "plugins" / "mad4b-commerce"
    scp = repo_root / "wp-content" / "plugins" / "mad4b-site-control-plane"

    pm_reads: dict[str, set[str]] = defaultdict(set)
    pm_writes: dict[str, set[str]] = defaultdict(set)
    tm_reads: dict[str, set[str]] = defaultdict(set)
    tm_writes: dict[str, set[str]] = defaultdict(set)
    opt_reads: dict[str, set[str]] = defaultdict(set)
    opt_writes: dict[str, set[str]] = defaultdict(set)
    scp_refs: dict[str, set[str]] = defaultdict(set)

    for path in iter_php_files(commerce):
        rel = path.relative_to(repo_root).as_posix()
        txt = path.read_text(encoding="utf-8", errors="ignore")
        for key in POSTMETA_READ_RE.findall(txt):
            if not is_core_meta(key):
                pm_reads[key].add(rel)
        for key in POSTMETA_WRITE_RE.findall(txt):
            if not is_core_meta(key):
                pm_writes[key].add(rel)
        for key in TERMMETA_READ_RE.findall(txt):
            if not is_core_meta(key):
                tm_reads[key].add(rel)
        for key in TERMMETA_WRITE_RE.findall(txt):
            if not is_core_meta(key):
                tm_writes[key].add(rel)
        for key in OPT_READ_RE.findall(txt):
            opt_reads[key].add(rel)
        for key in OPT_WRITE_RE.findall(txt):
            opt_writes[key].add(rel)

    for path in iter_php_files(scp):
        rel = path.relative_to(repo_root).as_posix()
        txt = path.read_text(encoding="utf-8", errors="ignore")
        for key in ANY_KEY_REF_RE.findall(txt):
            scp_refs[key].add(rel)

    pm_orphans = build_orphans(pm_reads, pm_writes, scp_refs)
    tm_orphans = build_orphans(tm_reads, tm_writes, scp_refs)
    opt_orphans = build_orphans(opt_reads, opt_writes, scp_refs)

    return {
        "schema": "mad4b.hidden_runtime_gates.v2",
        "summary": {
            "hidden_postmeta_reads": len(pm_reads),
            "hidden_postmeta_with_writer": sum(1 for k in pm_reads if pm_writes.get(k)),
            "hidden_postmeta_with_scp_ref": sum(1 for k in pm_reads if scp_refs.get(k)),
            "hidden_postmeta_orphans": len(pm_orphans),
            "hidden_postmeta_mad4b_orphans": sum(1 for k in pm_orphans if k.startswith("_mad4b_")),
            "hidden_postmeta_non_mad4b_orphans": sum(1 for k in pm_orphans if not k.startswith("_mad4b_")),
            "hidden_termmeta_reads": len(tm_reads),
            "hidden_termmeta_orphans": len(tm_orphans),
            "option_reads": len(opt_reads),
            "option_with_writer": sum(1 for k in opt_reads if opt_writes.get(k)),
            "option_with_scp_ref": sum(1 for k in opt_reads if scp_refs.get(k)),
            "option_orphans": len(opt_orphans),
        },
        "hidden_postmeta_orphans": pm_orphans,
        "hidden_termmeta_orphans": tm_orphans,
        "option_orphans": opt_orphans,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo-root", default=".")
    parser.add_argument("--baseline", default="governance/hidden-runtime-gates-baseline.json")
    parser.add_argument("--write-baseline", action="store_true")
    parser.add_argument("--check-baseline", action="store_true")
    parser.add_argument("--json-out", default="")
    args = parser.parse_args()

    repo_root = Path(args.repo_root).resolve()
    report = scan(repo_root)

    if args.json_out:
        out_path = Path(args.json_out)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")

    baseline_path = repo_root / args.baseline
    if args.write_baseline:
        baseline_path.parent.mkdir(parents=True, exist_ok=True)
        baseline_path.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        print(f"WROTE_BASELINE={args.baseline}")
        print(json.dumps(report["summary"], indent=2, sort_keys=True))
        return 0

    print(json.dumps(report["summary"], indent=2, sort_keys=True))

    if args.check_baseline:
        if not baseline_path.is_file():
            print(f"ERROR: baseline file missing: {baseline_path}", file=sys.stderr)
            return 2
        baseline = json.loads(baseline_path.read_text(encoding="utf-8"))
        failed = False
        for bucket in ("hidden_postmeta_orphans", "hidden_termmeta_orphans", "option_orphans"):
            new_keys = sorted(set(report.get(bucket, {})) - set(baseline.get(bucket, {})))
            if new_keys:
                failed = True
                print(f"FAIL: new keys in {bucket}:", file=sys.stderr)
                for k in new_keys:
                    print(f"  - {k}: {report[bucket][k]['files']}", file=sys.stderr)
        if failed:
            return 1
        print("BASELINE_CHECK_OK")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
