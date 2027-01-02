#!/usr/bin/env python3
"""Plugin-agnostic CI gate for Mad4b dynamic autonomy & SQL anti-patterns."""
from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Dict, List, Any

SQL_LEFT_JOIN_TT_RE = re.compile(
    r"LEFT\s+JOIN\s+(?:\{\$wpdb->|wp_)term_taxonomy\b[^;]{0,300}\b\w+\.term_taxonomy_id\s+IS\s+NULL\b",
    re.IGNORECASE | re.DOTALL,
)
HARDCODED_TERM_ID_IN_RE = re.compile(
    r"\b(?:tt|t|tr|trm)?\.?term_id\s+IN\s*\(\s*\d+(?:\s*,\s*\d+)*\s*\)",
    re.IGNORECASE,
)
HARDCODED_ID_ARRAY_RE = re.compile(
    r"\[\s*\d{4,6}(?:\s*,\s*\d{4,6}){2,}\s*\]"
)


def line_no(text: str, pos: int) -> int:
    return text.count("\n", 0, pos) + 1


def scan_plugins(root: Path, plugins_rel: str) -> Dict[str, Any]:
    plugins_dir = root / plugins_rel
    findings: List[Dict[str, Any]] = []
    scanned_plugins: List[str] = []
    scanned_files = 0
    orchestrator_checks: List[Dict[str, Any]] = []

    if not plugins_dir.is_dir():
        return {
            "ok": False,
            "error": f"Plugins directory not found: {plugins_dir}",
            "scanned_plugins": [],
            "scanned_files": 0,
            "findings": [],
            "orchestrator_checks": [],
        }

    for plugin_dir in sorted(p for p in plugins_dir.iterdir() if p.is_dir() and p.name.startswith("mad4b-")):
        scanned_plugins.append(plugin_dir.name)
        for php_file in sorted(plugin_dir.rglob("*.php")):
            rel_path = str(php_file.relative_to(root))
            if any(part in ("vendor", "node_modules", ".git") for part in php_file.parts):
                continue
            try:
                text = php_file.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            scanned_files += 1

            for m in SQL_LEFT_JOIN_TT_RE.finditer(text):
                snippet = " ".join(m.group(0).split())[:160]
                findings.append({
                    "rule": "sql_left_join_term_taxonomy_is_null",
                    "severity": "error",
                    "plugin": plugin_dir.name,
                    "file": rel_path,
                    "line": line_no(text, m.start()),
                    "snippet": snippet,
                })

            for m in HARDCODED_TERM_ID_IN_RE.finditer(text):
                findings.append({
                    "rule": "hardcoded_term_id_in_filter",
                    "severity": "error",
                    "plugin": plugin_dir.name,
                    "file": rel_path,
                    "line": line_no(text, m.start()),
                    "snippet": m.group(0)[:120],
                })

            if "function sync_research_trigger_queue" in text:
                fn_start = text.find("function sync_research_trigger_queue")
                fn_slice = text[fn_start : fn_start + 12000]
                checks = {
                    "has_content_hash": "content_hash" in fn_slice,
                    "has_auto_close": "auto_closed" in fn_slice,
                    "no_hardcoded_term_id_in": HARDCODED_TERM_ID_IN_RE.search(fn_slice) is None,
                    "no_hardcoded_id_array": HARDCODED_ID_ARRAY_RE.search(fn_slice) is None,
                    "wired_in_autonomous_cycle": (
                        "function run_autonomous_cycle" in text
                        and "sync_research_trigger_queue(" in text[text.find("function run_autonomous_cycle"):]
                    ),
                }
                failed = [k for k, v in checks.items() if not v]
                orchestrator_checks.append({
                    "plugin": plugin_dir.name,
                    "file": rel_path,
                    "checks": checks,
                    "ok": len(failed) == 0,
                    "failed": failed,
                })
                for k in failed:
                    findings.append({
                        "rule": f"autonomy_contract_{k}",
                        "severity": "error",
                        "plugin": plugin_dir.name,
                        "file": rel_path,
                        "line": line_no(text, fn_start),
                        "snippet": f"Failed autonomy contract check: {k}",
                    })

    return {
        "ok": len(findings) == 0 and len(orchestrator_checks) > 0,
        "scanned_plugins": scanned_plugins,
        "scanned_files": scanned_files,
        "orchestrator_checks": orchestrator_checks,
        "findings_count": len(findings),
        "findings": findings,
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--root", default=".", help="Repository or WordPress root directory")
    parser.add_argument("--plugins-dir", default="wp-content/plugins", help="Relative plugins directory")
    parser.add_argument("--json", action="store_true", help="Print JSON output")
    parser.add_argument("--report-only", action="store_true", help="Exit 0 even if findings exist")
    args = parser.parse_args()

    result = scan_plugins(Path(args.root).resolve(), args.plugins_dir)
    if args.json:
        print(json.dumps(result, indent=2, ensure_ascii=False))
    else:
        print(f"Scanned {len(result['scanned_plugins'])} mad4b-* plugins ({result['scanned_files']} PHP files)")
        print(f"Orchestrators verified: {len(result['orchestrator_checks'])}")
        for oc in result["orchestrator_checks"]:
            status = "PASS" if oc["ok"] else f"FAIL ({', '.join(oc['failed'])})"
            print(f"  - {oc['file']}: {status}")
        print(f"Findings: {result['findings_count']}")
        for f in result["findings"]:
            print(f"  [{f['severity'].upper()}] {f['rule']} at {f['file']}:{f['line']} -> {f['snippet']}")
    if args.report_only:
        return 0
    return 0 if result["ok"] else 1


if __name__ == "__main__":
    sys.exit(main())
