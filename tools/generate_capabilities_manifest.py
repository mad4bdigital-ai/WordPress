#!/usr/bin/env python3
import json, pathlib, re, sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
TARGETS = [
    ROOT / "wp-content/plugins/mad4b-commerce",
    ROOT / "wp-content/plugins/mad4b-site-control-plane",
]

route_re = re.compile(r"register_rest_route\([^,]+,\s*['\"]([^'\"]+)['\"]")
cron_re = re.compile(r"wp_schedule_event\([^,]+,\s*'[^']+',\s*'([^']+)'")
opt_re = re.compile(r"'(mad4b_(?:ops|automation|component_pricing|property_reference)[a-z0-9_]*)'")

routes, crons, options = set(), set(), set()
for t in TARGETS:
    if not t.exists():
        continue
    for f in t.rglob("*.php"):
        txt = f.read_text(encoding="utf-8", errors="ignore")
        routes.update(route_re.findall(txt))
        crons.update(cron_re.findall(txt))
        options.update(opt_re.findall(txt))

manifest = {
    "contract": "mad4b.capabilities-manifest.v1",
    "routes_count": len(routes),
    "crons_count": len(crons),
    "options_count": len(options),
    "routes": sorted(routes),
    "crons": sorted(crons),
    "options": sorted(options),
}

out = ROOT / "tools/capabilities-manifest.json"
out.write_text(json.dumps(manifest, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
print(f"MANIFEST_OK routes={len(routes)} crons={len(crons)} options={len(options)}")
