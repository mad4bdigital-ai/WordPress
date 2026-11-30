#!/usr/bin/env python3
"""Non-authorizing, negative-path contract for Feature 007 immutable G6/G8/G9 evidence."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[4]
sys.path.insert(0, str(Path(__file__).resolve().parent))
from historical_source_successor import (is_exact_historical_delivery_successor,
                                         is_exact_reviewed_successor,
                                         is_exact_ci_history_checkout_successor)

EXT = ROOT / "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience"
BOOTSTRAP = "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"
VALIDATOR = "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/validate.py"
n = 0


def verify(message, condition):
    global n
    if not condition:
        raise AssertionError(message)
    n += 1


for group, needle in (("g6", BOOTSTRAP), ("g8", VALIDATOR), ("g9", BOOTSTRAP)):
    payload = json.loads((EXT / (group + "-delivery.json")).read_text(encoding="utf-8"))
    rows = payload["evidence_integrity"] if group == "g9" else [
        item for section in ("code_paths", "test_paths", "spec_paths", "workflow_paths")
        for item in payload[section]
    ]
    record = next(row for row in rows if row["path"] == needle)
    raw = (ROOT / needle).read_bytes()
    sha = record["sha256"]
    size = record["bytes"]
    # G9's immutable archive is exactly the current bootstrap: no successor
    # review is needed when the bytes and recorded length still match.
    exact_archived = hashlib.sha256(raw).hexdigest() == sha and len(raw) == size
    # G9 archived the bootstrap after G6. Validate that separate immutable
    # Git snapshot explicitly; the generic G6 successor still checks its own
    # earlier archive and the current exact CI-reviewed Git blob.
    g9_reviewed = False
    if group == "g9" and needle == BOOTSTRAP:
        original = subprocess.check_output(
            ["git", "show", "736d2e098e3f0b9a1a28160c5b3bad60ea2dd8a4:" + needle],
            cwd=ROOT, stderr=subprocess.DEVNULL, timeout=8)
        g9_reviewed = (hashlib.sha256(original).hexdigest() == sha
                       and len(original) == size
                       and is_exact_reviewed_successor(ROOT, needle, raw))
    verify(group + ":valid original+successor",
           exact_archived or g9_reviewed or is_exact_historical_delivery_successor(ROOT, needle, raw, sha, size))
    verify(group + ":altered historical sha", not is_exact_historical_delivery_successor(ROOT, needle, raw, "0" * 64, size))
    verify(group + ":altered historic size", not is_exact_historical_delivery_successor(ROOT, needle, raw, sha, size + 1))
    verify(group + ":tampered current bytes", not is_exact_historical_delivery_successor(ROOT, needle, raw + b"tamper", sha, size))
    verify(group + ":wrong source scope", not is_exact_historical_delivery_successor(ROOT, needle + ".foreign", raw, sha, size))
    verify(group + ":missing archive record", not is_exact_historical_delivery_successor(ROOT, needle, raw, "", size))
    verify(group + ":wrong typed archive bytes", not is_exact_historical_delivery_successor(ROOT, needle, raw, sha, True))
    verify(group + ":no fabricated environment grant", not is_exact_historical_delivery_successor(ROOT, "../" + needle, raw, sha, size))

# Earlier G1-G5/UI archives omit the byte-count field. The archived SHA must
# still match exact historical Git source; missing bytes is not a wildcard.
sys.path.insert(0, str(EXT))
import validate as extension_validator

legacy = {
    "g1": VALIDATOR,
    "g2": BOOTSTRAP,
    "g3": BOOTSTRAP,
    "g4": BOOTSTRAP,
    "g5": "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-g5-seo-provider-families.php",
    "ui": "wp-content/plugins/mad4b-site-control-plane/tests/admin-pages-wordpress.php",
}
for group, path in legacy.items():
    payload = json.loads((EXT / (group + "-delivery.json")).read_text(encoding="utf-8"))
    record = next(row for section in ("code_paths", "test_paths", "spec_paths", "workflow_paths")
                  for row in payload.get(section, []) if row["path"] == path)
    verify(group + ":legacy historic without bytes", extension_validator.matches_immutable_delivery_source(
        ROOT, path, record["sha256"], record.get("bytes")))
    verify(group + ":historic spoof denied", not extension_validator.matches_immutable_delivery_source(
        ROOT, path, "0" * 64, record.get("bytes")))
    verify(group + ":bad length denied", not extension_validator.matches_immutable_delivery_source(
        ROOT, path, record["sha256"], 1))
verify("new archive path forbidden", not extension_validator.matches_immutable_delivery_source(
    ROOT, VALIDATOR + ".extra", "0" * 64))

verify("unreviewed unrelated path rejected", not is_exact_historical_delivery_successor(
    ROOT, "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-servers.php",
    (ROOT / "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-servers.php").read_bytes(),
    "0"*64, 123,
))
# QA31's reviewed source evolves without rewriting the immutable G2/G8
# delivery snapshots. Only these two explicitly closed paths may succeed;
# changed archives, altered bytes, unknown paths and fake repos all deny.
closed = [
    ("g2", "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-server-write-catalog.php",
     is_exact_historical_delivery_successor),
    ("g8", ".github/workflows/feature-007-pre-staging-hybrid-audit.yml",
     is_exact_ci_history_checkout_successor),
]
# Additional closed historical successors: real archived G2/G4/G8/UI bindings.
# Each case must pass exact original-Git SHA and current reviewed blob,
# then deny corrupt history, changed size, tampered source and foreign paths.
closed.extend([
    ("g2", "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-servers.php", is_exact_historical_delivery_successor),
    ("g2", "wp-content/plugins/mad4b-site-control-plane/config/remote-operation-catalog.php", is_exact_historical_delivery_successor),
    ("g4", "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-adapter-registry.php", is_exact_historical_delivery_successor),
    ("g4", "wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-elementor-adapter.php", is_exact_historical_delivery_successor),
    ("g4", "wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-litespeed-adapter.php", is_exact_historical_delivery_successor),
    ("g8", "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-runtime-convergence.php", is_exact_historical_delivery_successor),
    ("ui", "wp-content/plugins/mad4b-site-control-plane/includes/search/class-mad4b-scp-search-provider-connections.php", is_exact_historical_delivery_successor),
    ("ui", "wp-content/plugins/mad4b-site-control-plane/MAD4B-RUNTIME-BUILD.txt", is_exact_historical_delivery_successor),
    ("ui", "wp-content/plugins/mad4b-site-control-plane/README.md", is_exact_historical_delivery_successor),
    ("ui", "wp-content/plugins/mad4b-site-control-plane/tests/adaptive-search-provider-enrollment-runtime.php", is_exact_historical_delivery_successor),
])

for group, path, validator in closed:
    archive = json.loads((EXT / (group + "-delivery.json")).read_text(encoding="utf-8"))
    entry = next(
        item for section in ("code_paths", "test_paths", "spec_paths", "workflow_paths")
        for item in archive.get(section, [])
        if item["path"] == path
    )
    current = (ROOT / path).read_bytes()
    historic_sha, historic_bytes = entry["sha256"], entry.get("bytes")
    verify(group + ":QA31 exact reviewed successor",
           validator(ROOT, path, current, historic_sha, historic_bytes))
    verify(group + ":QA31 corrupted historical hash denied",
           not validator(ROOT, path, current, "0" * 64, historic_bytes))
    verify(group + ":QA31 corrupted historical bytes denied",
           not validator(ROOT, path, current, historic_sha,
                         (historic_bytes or len(current)) + 1))
    verify(group + ":QA31 modified current source denied",
           not validator(ROOT, path, current + b"\nqa31-tamper", historic_sha, historic_bytes))
    verify(group + ":QA31 foreign pathname denied",
           not validator(ROOT, path + ".other", current, historic_sha, historic_bytes))
    verify(group + ":QA31 temporary repo cannot self-certify",
           not validator(Path("/tmp"), path, current, historic_sha, historic_bytes))

print("FEATURE007_HISTORICAL_DELIVERY_SUCCESSOR: PASS " + str(n) + " positive/negative assertions")
