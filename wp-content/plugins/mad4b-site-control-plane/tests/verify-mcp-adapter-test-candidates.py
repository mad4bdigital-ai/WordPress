#!/usr/bin/env python3
"""Verify exact official candidate archives; no installation or runtime certification."""
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import urllib.request

ROOT = Path(__file__).resolve().parent
document = json.loads((ROOT / "mcp-adapter-upstream-candidates.json").read_text())
if document.get("contract") != "mad4b.mcp-adapter-test-candidates.v1" or document.get("promotion_authorized") is not False:
    raise SystemExit("invalid test candidate contract")
for version, row in document["candidates"].items():
    expected_url = f"https://github.com/WordPress/mcp-adapter/releases/download/v{version}/mcp-adapter.zip"
    if (not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version)
            or row.get("version") != version or row.get("package_url") != expected_url
            or not re.fullmatch(r"[a-f0-9]{64}", row.get("archive_sha256", ""))
            or type(row.get("archive_bytes")) is not int
            or not 0 < row["archive_bytes"] <= 20 * 1024 * 1024):
        raise SystemExit("invalid exact candidate identity")
    with tempfile.TemporaryDirectory() as tmp:
        archive = Path(tmp) / "mcp-adapter.zip"
        with urllib.request.urlopen(expected_url, timeout=30) as response:
            raw = response.read(row["archive_bytes"] + 1)
        if len(raw) != row["archive_bytes"] or hashlib.sha256(raw).hexdigest() != row["archive_sha256"]:
            raise SystemExit("candidate archive mismatch")
        archive.write_bytes(raw)
        result = subprocess.run([sys.executable, str(ROOT / "mcp-adapter-protocol-matrix.py"),
                                 str(archive), "--candidate"], check=True, capture_output=True, text=True)
        evidence = json.loads(result.stdout)
        if evidence.get("candidate_only") is not True or evidence.get("ready") is not False or evidence.get("promotion_authorized") is not False:
            raise SystemExit("candidate unexpectedly authorized")
        print(result.stdout)
