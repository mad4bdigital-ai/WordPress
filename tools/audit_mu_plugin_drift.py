#!/usr/bin/env python3
"""Static CI gate: prevent new duplicate or drifted files in wp-content/mu-plugins/."""
from pathlib import Path
import json
import sys

ROOT = Path(__file__).resolve().parents[1]
BASELINE_PATH = ROOT / "tools/mu_plugin_drift_baseline.json"

def scan(root: Path = ROOT) -> dict:
    mu_dir = root / "wp-content/mu-plugins"
    plugins_dir = root / "wp-content/plugins"
    plugin_basenames = {p.name for p in plugins_dir.rglob("*.php")}
    overlaps = sorted(p.name for p in mu_dir.glob("*.php") if p.name in plugin_basenames)
    return {"overlapping_mu_plugin_files": overlaps, "count": len(overlaps)}

def main() -> int:
    current = scan()
    if "--write-baseline" in sys.argv:
        BASELINE_PATH.write_text(json.dumps(current, indent=2) + "\n", encoding="utf-8")
        print(f"WROTE BASELINE: {current['count']} overlapping mu-plugins")
        return 0
    if not BASELINE_PATH.is_file():
        print("FAIL: missing baseline tools/mu_plugin_drift_baseline.json")
        return 1
    baseline = json.loads(BASELINE_PATH.read_text(encoding="utf-8"))
    allowed = set(baseline.get("overlapping_mu_plugin_files", []))
    new_overlaps = [f for f in current["overlapping_mu_plugin_files"] if f not in allowed]
    if new_overlaps:
        print("FAIL: new mu-plugin files duplicate plugin-owned modules:")
        for f in new_overlaps:
            print(f"  - wp-content/mu-plugins/{f}")
        return 1
    print(f"PASS: no new mu-plugin overlaps (baseline={len(allowed)}, current={current['count']})")
    return 0

if __name__ == "__main__":
    sys.exit(main())
