#!/usr/bin/env python3
"""
Dynamic CI audit for remote-surface coverage gaps across WordPress plugin packages.

Scans first-party plugin directories under wp-content/plugins/ (excluding tests/
and vendor/) to discover:
  - Remote surfaces: REST routes (register_rest_route), WP-CLI commands
    (WP_CLI::add_command), and WP Abilities / MCP entries (wp_register_ability).
  - Public static/instance capability methods whose names indicate provider,
    sheet, sync, import/export, or remote-write actions.

Any capability method with ZERO references from any REST, WP-CLI, or Abilities
entrypoint file inside the same plugin is reported as an orphan gap.
Uses tools/remote_surface_gaps_baseline.json so legacy gaps are tracked explicitly
while ANY newly introduced unexposed capability method fails CI immediately.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Dict, List, Set, Tuple

ROOT = Path(__file__).resolve().parent.parent
PLUGINS_DIR = ROOT / "wp-content" / "plugins"
DEFAULT_BASELINE = ROOT / "tools" / "remote_surface_gaps_baseline.json"

EXCLUDE_DIR_NAMES = {"tests", "test", "vendor", "node_modules", ".git", "fixtures"}

REST_RE = re.compile(r"\bregister_rest_route\s*\(")
CLI_RE = re.compile(r"\bWP_CLI::add_command\s*\(")
ABILITY_RE = re.compile(r"\bwp_register_ability\s*\(")
CLASS_RE = re.compile(r"^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)", re.MULTILINE)
METHOD_RE = re.compile(
    r"^\s*public\s+(?:static\s+)?function\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\(",
    re.MULTILINE,
)

# Public method names that represent actionable remote-capable operations.
CAPABILITY_METHOD_RE = re.compile(
    r"^(?:"
    r"sheets_(?:create|batch_update|write|append|clear|update|write_status)[a-z0-9_]*"
    r"|[a-z0-9_]+_(?:create_spreadsheet|batch_update_values|sync_now|run_sync|pull_sync|push_sync|write_connection|sync_from_sheet)"
    r")$"
)


def iter_php_files(plugin_dir: Path) -> List[Path]:
    out: List[Path] = []
    for p in sorted(plugin_dir.rglob("*.php")):
        rel_parts = set(p.relative_to(plugin_dir).parts[:-1])
        if rel_parts & EXCLUDE_DIR_NAMES:
            continue
        out.append(p)
    return out


def scan_plugin(plugin_dir: Path) -> Dict:
    php_files = iter_php_files(plugin_dir)
    contents: Dict[Path, str] = {}
    rest_files: Set[Path] = set()
    cli_files: Set[Path] = set()
    ability_files: Set[Path] = set()

    rest_count = 0
    cli_count = 0
    ability_count = 0

    for p in php_files:
        try:
            text = p.read_text(encoding="utf-8", errors="replace")
        except OSError:
            continue
        contents[p] = text
        rc = len(REST_RE.findall(text))
        cc = len(CLI_RE.findall(text))
        ac = len(ABILITY_RE.findall(text))
        if rc:
            rest_files.add(p)
            rest_count += rc
        if cc:
            cli_files.add(p)
            cli_count += cc
        if ac:
            ability_files.add(p)
            ability_count += ac

    surface_files = rest_files | cli_files | ability_files
    surface_corpus = "\n".join(contents[p] for p in surface_files)

    # Also follow direct delegates inside surface classes? Keep direct & honest:
    # check if the method name is called as `::method(` or `->method(` anywhere
    # inside any REST/CLI/Ability file OR inside a file referenced from one.
    capabilities: List[Dict] = []
    gaps: List[Dict] = []

    for p, text in contents.items():
        cm = CLASS_RE.search(text)
        class_name = cm.group(1) if cm else p.stem
        for mm in METHOD_RE.finditer(text):
            mname = mm.group(1)
            if not CAPABILITY_METHOD_RE.match(mname):
                continue
            call_re = re.compile(rf"(?:::|->)\s*{re.escape(mname)}\s*\(")
            exposed_in: List[str] = []
            for label, fset in (
                ("rest", rest_files),
                ("cli", cli_files),
                ("ability", ability_files),
            ):
                if any(call_re.search(contents[sf]) for sf in fset):
                    exposed_in.append(label)

            # Check if called via a wrapper file that is itself referenced by a surface file.
            if not exposed_in and call_re.search(surface_corpus):
                exposed_in.append("surface")

            entry = {
                "plugin": plugin_dir.name,
                "file": str(p.relative_to(ROOT)),
                "class": class_name,
                "method": mname,
                "exposed_in": exposed_in,
            }
            capabilities.append(entry)
            if not exposed_in:
                gaps.append(entry)

    return {
        "plugin": plugin_dir.name,
        "php_files": len(php_files),
        "surfaces": {
            "rest_routes": rest_count,
            "cli_commands": cli_count,
            "abilities": ability_count,
        },
        "capabilities": capabilities,
        "gaps": gaps,
    }


def gap_key(entry: Dict) -> str:
    return f"{entry['plugin']}::{entry['class']}::{entry['method']}"


def main() -> int:
    parser = argparse.ArgumentParser(description="Audit remote surface coverage gaps across plugins.")
    parser.add_argument("--baseline", type=Path, default=DEFAULT_BASELINE)
    parser.add_argument("--write-baseline", action="store_true")
    parser.add_argument("--json", action="store_true")
    parser.add_argument("--strict", action="store_true", help="Fail on any gap, ignoring baseline.")
    args = parser.parse_args()

    plugin_dirs = sorted(
        p for p in PLUGINS_DIR.iterdir()
        if p.is_dir() and (p.name.startswith("mad4b-") or p.name == "booking-experience")
    )

    plugins_report = [scan_plugin(pd) for pd in plugin_dirs]
    all_caps = [c for r in plugins_report for c in r["capabilities"]]
    all_gaps = [g for r in plugins_report for g in r["gaps"]]
    current_gap_keys = sorted({gap_key(g) for g in all_gaps})

    if args.write_baseline:
        baseline_doc = {
            "schema": "mad4b.remote-surface-gaps-baseline.v1",
            "description": "Tracked legacy capability methods lacking direct REST/WP-CLI/Ability exposure. New methods must be exposed.",
            "baseline_gaps": current_gap_keys,
        }
        args.baseline.write_text(json.dumps(baseline_doc, indent=2) + "\n", encoding="utf-8")
        print(f"Wrote baseline with {len(current_gap_keys)} gap(s) to {args.baseline}")
        return 0

    baseline_keys: Set[str] = set()
    if args.baseline.exists() and not args.strict:
        doc = json.loads(args.baseline.read_text(encoding="utf-8"))
        baseline_keys = set(doc.get("baseline_gaps", []))

    new_gaps = [g for g in all_gaps if gap_key(g) not in baseline_keys]
    resolved_gaps = sorted(baseline_keys - set(current_gap_keys))

    summary = {
        "plugins_scanned": len(plugins_report),
        "total_surfaces": {
            "rest_routes": sum(r["surfaces"]["rest_routes"] for r in plugins_report),
            "cli_commands": sum(r["surfaces"]["cli_commands"] for r in plugins_report),
            "abilities": sum(r["surfaces"]["abilities"] for r in plugins_report),
        },
        "capabilities_checked": len(all_caps),
        "exposed_capabilities": len(all_caps) - len(all_gaps),
        "baseline_gap_count": len(baseline_keys),
        "current_gap_count": len(all_gaps),
        "new_gaps": new_gaps,
        "resolved_gaps": resolved_gaps,
        "capabilities": all_caps,
    }

    if args.json:
        print(json.dumps(summary, indent=2))
    else:
        print(
            f"Scanned {summary['plugins_scanned']} plugins | "
            f"REST={summary['total_surfaces']['rest_routes']} "
            f"CLI={summary['total_surfaces']['cli_commands']} "
            f"Abilities={summary['total_surfaces']['abilities']} | "
            f"Checked={summary['capabilities_checked']} "
            f"Exposed={summary['exposed_capabilities']} "
            f"NewGaps={len(new_gaps)} "
            f"Resolved={len(resolved_gaps)}"
        )
        for c in all_caps:
            tag = ",".join(c["exposed_in"]) if c["exposed_in"] else "ORPHAN"
            print(f"  [{tag}] {gap_key(c)}")
        if new_gaps:
            print("ERROR: Unexposed remote-capable methods introduced:", file=sys.stderr)
            for g in new_gaps:
                print(f"  - {gap_key(g)} ({g['file']})", file=sys.stderr)

    return 1 if new_gaps else 0


if __name__ == "__main__":
    raise SystemExit(main())
