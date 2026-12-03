#!/usr/bin/env python3
"""Verify exact official candidate archives; no installation or runtime certification."""
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
from test_fixture_manager import FixtureManager, php_visibility
import urllib.request
import zipfile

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
    with FixtureManager(ROOT.parent, probe=lambda p: php_visibility(p, relative=True)) as fixtures:
        tmp = str(fixtures.root)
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
        # Execute the upstream implementation in a disposable PHP fixture.
        # Extract only the source files needed by the isolated behavioral test.
        capabilities = row.get("transport_compatibility") or {}
        selected = []
        if capabilities.get("legacy_missing_protocol_header_accepted") is True:
            selected.extend([
                "vendor/wordpress/php-mcp-schema/src/Schemas.php",
                "includes/Core/McpVersionNegotiator.php",
                "includes/Transport/Infrastructure/McpWireOrchestrator.php",
                "includes/Infrastructure/ErrorHandling/McpErrorFactory.php",
                "includes/Transport/Infrastructure/HttpRequestHandler.php",
            ])
        if capabilities.get("ability_input_prepared_before_permission") is True:
            selected.extend([
                "includes/Domain/Utils/AbilityArgumentNormalizer.php",
                "includes/Domain/Utils/AbilityPermissionChecker.php",
            ])
        if selected:
            root = Path(tmp) / "adapter"
            with zipfile.ZipFile(archive) as zf:
                mains = [n for n in zf.namelist() if n == "mcp-adapter.php" or n.endswith("/mcp-adapter.php")]
                if len(mains) != 1 or len(set(zf.namelist())) != len(zf.namelist()):
                    raise SystemExit("candidate archive paths ambiguous")
                prefix = mains[0][:-len("mcp-adapter.php")]
                for rel in selected:
                    dest = root / rel
                    dest.parent.mkdir(parents=True, exist_ok=True)
                    dest.write_bytes(zf.read(prefix + rel))
            # Keep both fixture and extracted source inside the same sandbox
            # working directory; also supports container-backed PHP runners.
            fixture = Path(tmp) / "candidate-behavior.php"
            fixture.write_bytes((ROOT / "mcp-adapter-candidate-behavior.php").read_bytes())
            subprocess.run(["php", fixture.name, root.name, json.dumps(capabilities)],
                           cwd=tmp, check=True)
