#!/usr/bin/env python3
"""Static CI gate: prevent new brand-prefixed identifiers (etg-/etg_/rtg-/rtg_) in plugin code."""
from pathlib import Path
import json
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
BASELINE = ROOT / "tools/brand_prefix_baseline.json"
PATTERN = re.compile(r"\b(?:etg[-_]|rtg[-_])[a-zA-Z0-9_-]{2,}")

def scan(root: Path = ROOT) -> dict:
    counts = {}
    for base in ("wp-content/plugins", "wp-content/mu-plugins"):
        d = root / base
        if not d.is_dir():
            continue
        for p in sorted(d.rglob("*.php")):
            txt = p.read_text(encoding="utf-8", errors="replace")
            hits = PATTERN.findall(txt)
            if hits:
                rel = str(p.relative_to(root))
                counts[rel] = len(hits)
    return {"files": counts, "total_hits": sum(counts.values())}

def main() -> int:
    cur = scan()
    if "--write-baseline" in sys.argv:
        BASELINE.write_text(json.dumps(cur, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        print(f"WROTE BASELINE: {len(cur['files'])} files, {cur['total_hits']} hits")
        return 0
    if not BASELINE.is_file():
        print("FAIL: missing baseline tools/brand_prefix_baseline.json")
        return 1
    base = json.loads(BASELINE.read_text(encoding="utf-8"))
    allowed = base.get("files", {})
    violations = []
    for rel, cnt in cur["files"].items():
        if cnt > allowed.get(rel, 0):
            violations.append(f"{rel}: {allowed.get(rel, 0)} -> {cnt}")
    if violations:
        print("FAIL: new brand-prefixed identifiers (etg-/etg_/rtg-/rtg_) detected:")
        for v in violations:
            print(f"  - {v}")
        return 1
    print(f"PASS: brand prefix guard (baseline={base.get('total_hits', 0)}, current={cur['total_hits']})")
    return 0

if __name__ == "__main__":
    sys.exit(main())
