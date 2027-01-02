#!/usr/bin/env python3
"""Generalized Behavioral Cache & Runtime Invariants CI Gate.

Scans all plugins and MU-plugins under wp-content/ (skipping tests/vendor/node_modules) for:
  1. UNSAFE_FULL_PURGE: native full-cache purge callsites not routed through safe_purge_all
     or explicitly annotated with `mad4b-ci-allow:`.
  2. UNGATED_DIAG_LOG_WRITER: direct .log/.jsonl file writes lacking a runtime diagnostic
     toggle guard (MAD4B_DIAG_PURGE_LOG, .diag-enabled, WP_DEBUG, mad4b_diag_enabled).
  3. PLUGIN_VERSION_PARITY: mismatch between plugin header `Version:` and `const VERSION`
     or `define('<PREFIX>_VERSION', ...)` in main plugin bootstrap files.

Supports --selftest, --json, --root, --php-lint, and --report-only.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import subprocess
import tempfile
from pathlib import Path
from typing import Dict, List

SKIP_DIRS = {"tests", "test", "vendor", "node_modules", ".git"}

PURGE_PATTERNS = [
    ("wp_cache_flush", re.compile(r"\bwp_cache_flush\s*\(\s*\)")),
    ("wp_cache_flush_group", re.compile(r"\bwp_cache_flush_group\s*\(")),
    ("litespeed_purge_all", re.compile(r"do_action\s*\(\s*['\"]litespeed_purge_all['\"]")),
    ("swcfpc_purge_all", re.compile(r"do_action\s*\(\s*['\"]swcfpc_purge_all['\"]")),
    ("rocket_clean_domain", re.compile(r"\brocket_clean_domain\s*\(\s*\)")),
    ("w3tc_flush_all", re.compile(r"\bw3tc_flush_all\s*\(\s*\)")),
]

LOG_WRITE_RE = re.compile(
    r"(?:file_put_contents|error_log|fopen)\s*\([^;\n]{0,220}\.(?:log|jsonl)['\"]",
    re.IGNORECASE,
)

DIAG_GUARD_RE = re.compile(
    r"(?:MAD4B_DIAG_PURGE_LOG|\.diag-enabled|mad4b_diag_enabled|WP_DEBUG|mad4b-ci-allow:)",
    re.IGNORECASE,
)

HEADER_VERSION_RE = re.compile(r"^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?(?:[-+][A-Za-z0-9.]+)?)\s*$", re.MULTILINE)
CONST_VERSION_RE = re.compile(r"\bconst\s+VERSION\s*=\s*['\"]([0-9]+\.[0-9]+(?:\.[0-9]+)?(?:[-+][A-Za-z0-9.]+)?)['\"]")
DEFINE_VERSION_RE = re.compile(r"define\s*\(\s*['\"][A-Z0-9_]+_VERSION['\"]\s*,\s*['\"]([0-9]+\.[0-9]+(?:\.[0-9]+)?(?:[-+][A-Za-z0-9.]+)?)['\"]\s*\)")
ALLOW_RE = re.compile(r"mad4b-ci-allow\s*:", re.IGNORECASE)
SAFE_PURGE_HINT_RE = re.compile(r"safe_purge_all|function\s+safe_purge", re.IGNORECASE)


def iter_php_files(root: Path) -> List[Path]:
    files: List[Path] = []
    for base_rel in ("wp-content/plugins", "wp-content/mu-plugins"):
        base = root / base_rel
        if not base.exists():
            continue
        for dirpath, dirnames, filenames in os.walk(base):
            dirnames[:] = sorted(d for d in dirnames if d not in SKIP_DIRS)
            for name in sorted(filenames):
                if name.endswith(".php"):
                    files.append(Path(dirpath) / name)
    return files


def scan_repo(root: Path, php_lint: bool = False) -> Dict:
    findings: List[Dict] = []
    scanned = 0
    php_bin = shutil.which("php") if php_lint else None

    for path in iter_php_files(root):
        scanned += 1
        rel = path.relative_to(root).as_posix()
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
        except OSError:
            continue
        lines = text.splitlines()

        file_has_safe_helper = bool(SAFE_PURGE_HINT_RE.search(text))
        for idx, line in enumerate(lines, start=1):
            stripped = line.strip()
            if stripped.startswith("//") or stripped.startswith("*") or stripped.startswith("/*"):
                continue
            if ALLOW_RE.search(line) or (idx > 1 and ALLOW_RE.search(lines[idx - 2])):
                continue
            for label, pat in PURGE_PATTERNS:
                if pat.search(line):
                    if file_has_safe_helper and any("safe_purge" in l for l in lines[max(0, idx - 6):idx]):
                        continue
                    window = "\n".join(lines[max(0, idx - 6):min(len(lines), idx + 1)])
                    if "function mad4b_safe_purge" in window or "safe_purge_all" in window:
                        continue
                    findings.append({
                        "code": "UNSAFE_FULL_PURGE",
                        "rule": label,
                        "file": rel,
                        "line": idx,
                        "snippet": stripped[:140],
                    })

        if LOG_WRITE_RE.search(text) and not DIAG_GUARD_RE.search(text):
            for idx, line in enumerate(lines, start=1):
                if LOG_WRITE_RE.search(line) and not ALLOW_RE.search(line):
                    findings.append({
                        "code": "UNGATED_DIAG_LOG_WRITER",
                        "rule": "diag_log_without_toggle",
                        "file": rel,
                        "line": idx,
                        "snippet": line.strip()[:140],
                    })

        hm = HEADER_VERSION_RE.search(text)
        if hm and len(Path(rel).parts) == 4 and rel.startswith("wp-content/plugins/") and re.search(r"^\s*\*\s*Plugin Name:\s*.+", text, re.MULTILINE):
            header_ver = hm.group(1)
            for cm in CONST_VERSION_RE.finditer(text):
                if cm.group(1) != header_ver:
                    findings.append({
                        "code": "PLUGIN_VERSION_PARITY",
                        "rule": "const_version_mismatch",
                        "file": rel,
                        "line": text[: cm.start()].count("\n") + 1,
                        "snippet": f"header={header_ver} const={cm.group(1)}",
                    })
            for dm in DEFINE_VERSION_RE.finditer(text):
                if dm.group(1) != header_ver:
                    findings.append({
                        "code": "PLUGIN_VERSION_PARITY",
                        "rule": "define_version_mismatch",
                        "file": rel,
                        "line": text[: dm.start()].count("\n") + 1,
                        "snippet": f"header={header_ver} define={dm.group(1)}",
                    })

        if php_bin:
            proc = subprocess.run([php_bin, "-l", str(path)], capture_output=True, text=True)
            if proc.returncode != 0:
                findings.append({
                    "code": "PHP_SYNTAX_ERROR",
                    "rule": "php_lint",
                    "file": rel,
                    "line": 1,
                    "snippet": (proc.stdout + proc.stderr).strip()[:160],
                })

    counts: Dict[str, int] = {}
    for f in findings:
        counts[f["code"]] = counts.get(f["code"], 0) + 1

    return {
        "schema": "mad4b.cache_runtime_invariants.v1",
        "root": str(root),
        "scanned_files": scanned,
        "finding_count": len(findings),
        "counts_by_code": counts,
        "findings": findings,
        "status": "PASS" if not findings else "FAIL",
    }


def run_selftest() -> int:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        good_dir = root / "wp-content/plugins/good-plugin"
        bad_dir = root / "wp-content/plugins/bad-plugin"
        good_dir.mkdir(parents=True)
        bad_dir.mkdir(parents=True)

        (good_dir / "good-plugin.php").write_text(
            "<?php\n/*\n * Plugin Name: Good Plugin\n * Version: 1.2.3\n */\n"
            "const VERSION = '1.2.3';\n"
            "if (defined('MAD4B_DIAG_PURGE_LOG') && MAD4B_DIAG_PURGE_LOG) {\n"
            "    file_put_contents('/tmp/x.jsonl', '{}');\n"
            "}\n",
            encoding="utf-8",
        )
        res_good = scan_repo(root)
        assert res_good["status"] == "PASS", f"Expected PASS on good fixture: {res_good}"

        (bad_dir / "bad-plugin.php").write_text(
            "<?php\n/*\n * Plugin Name: Bad Plugin\n * Version: 2.0.0\n */\n"
            "const VERSION = '1.9.9';\n"
            "wp_cache_flush();\n"
            "file_put_contents('/tmp/ungated.log', 'x');\n",
            encoding="utf-8",
        )
        res_bad = scan_repo(root)
        codes = {f["code"] for f in res_bad["findings"]}
        expected = {"PLUGIN_VERSION_PARITY", "UNSAFE_FULL_PURGE", "UNGATED_DIAG_LOG_WRITER"}
        assert expected.issubset(codes), f"Missing expected codes: {expected - codes} (got {codes})"
        print("SELFTEST_PASS: detected", sorted(codes))
        return 0


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--root", default=".", help="Repository root to scan")
    ap.add_argument("--json", action="store_true", help="Emit JSON output")
    ap.add_argument("--php-lint", action="store_true", help="Run php -l when php is available")
    ap.add_argument("--selftest", action="store_true", help="Run hermetic self-test")
    ap.add_argument("--report-only", action="store_true", help="Always exit 0 after reporting")
    args = ap.parse_args()

    if args.selftest:
        return run_selftest()

    report = scan_repo(Path(args.root).resolve(), php_lint=args.php_lint)
    if args.json:
        print(json.dumps(report, indent=2, ensure_ascii=False))
    else:
        print(f"STATUS={report['status']} SCANNED={report['scanned_files']} FINDINGS={report['finding_count']} COUNTS={report['counts_by_code']}")
        for f in report["findings"][:50]:
            print(f"  [{f['code']}] {f['file']}:{f['line']} ({f['rule']}) -> {f['snippet']}")
        if report["finding_count"] > 50:
            print(f"  ... ({report['finding_count'] - 50} more)")

    if args.report_only:
        return 0
    return 0 if report["status"] == "PASS" else 1


if __name__ == "__main__":
    raise SystemExit(main())
