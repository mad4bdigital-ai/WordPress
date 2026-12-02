#!/usr/bin/env python3
"""Verify the exact MCP Adapter release transport/session compatibility matrix.

Usage:
    python3 mcp-adapter-protocol-matrix.py /tmp/mcp-adapter.zip
"""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import sys
import zipfile
from pathlib import Path


def fail(message: str) -> None:
    raise SystemExit(f"FAIL mcp-adapter-protocol-matrix: {message}")


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("archive", type=Path)
parser.add_argument("--candidate", action="store_true",
                    help="Verify test-only upstream candidate; never authorize runtime promotion")
args = parser.parse_args()
archive_path = args.archive
if not archive_path.is_file():
    fail(f"archive not found: {archive_path}")

with zipfile.ZipFile(archive_path) as zf:
    names = zf.namelist()
    mains = [n for n in names if n.endswith("/mcp-adapter.php") or n == "mcp-adapter.php"]
    if len(mains) != 1:
        fail(f"unexpected adapter roots: {mains}")
    prefix = mains[0][:-len("mcp-adapter.php")]

    def source(relative: str) -> str:
        name = prefix + relative
        if name not in names:
            fail(f"missing exact release source: {relative}")
        return zf.read(name).decode("utf-8", errors="strict")

    plugin = source("mcp-adapter.php")
    version_values = []
    for line in plugin.splitlines():
        match = re.match(r"^\s*\*\s*Version:\s*([^\s]+)\s*$", line)
        if match:
            version_values.append(match.group(1))
    if len(version_values) != 1 or re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version_values[0]) is None:
        fail(f"unsupported or ambiguous plugin version header: {version_values}")
    observed_version = version_values[0]
    # The independently SHA-pinned certified ZIP is the source of truth.
    # Never accept a candidate by version text alone or silently fall back.
    catalog_path = Path(__file__).resolve().parents[1] / "config/certified-provider-profiles.json"
    catalog = json.loads(catalog_path.read_text(encoding="utf-8"))
    if args.candidate:
        candidates = json.loads(Path(__file__).with_name("mcp-adapter-upstream-candidates.json").read_text(encoding="utf-8"))
        if candidates.get("contract") != "mad4b.mcp-adapter-test-candidates.v1" or candidates.get("promotion_authorized") is not False:
            fail("candidate evidence contract invalid")
        profile = candidates.get("candidates", {}).get(observed_version)
    else:
        profile = (catalog.get("providers") or {}).get("mcp_adapter", {}).get(observed_version)
    if not isinstance(profile, dict) or profile.get("version") != observed_version:
        fail("exact official adapter release profile unavailable")
    digest = hashlib.sha256(archive_path.read_bytes()).hexdigest()
    if (digest != profile.get("archive_sha256")
            or archive_path.stat().st_size != profile.get("archive_bytes")):
        fail("archive SHA256 or byte length does not match exact certified release")

    negotiator = source("includes/Core/McpVersionNegotiator.php")
    orchestrator = source("includes/Transport/Infrastructure/McpWireOrchestrator.php")
    handler = source("includes/Transport/Infrastructure/HttpRequestHandler.php")
    transport = source("includes/Transport/HttpTransport.php")
    session = source("includes/Transport/Infrastructure/HttpSessionValidator.php")

    # Exact revision contract: modern 2026 is per-request; legacy identifiers
    # remain negotiable through the 2025 schema.
    for marker in (
        "Schemas::V2026_07_28",
        "Schemas::V2025_11_25",
        "'2025-06-18'",
        "'2024-11-05'",
        "LEGACY_PROTOCOL_VERSIONS",
        "PROTOCOL_VERSION_HEADER_SINCE",
    ):
        if marker not in negotiator:
            fail(f"version negotiator missing marker: {marker}")

    if "return Schemas::V2025_11_25 === $selection && 'initialize' !== $generic['method'];" not in orchestrator:
        fail("legacy session requirement is not exact 2025/non-initialize")
    for marker in (
        "Schemas::V2026_07_28 === $body_revision",
        "Schemas::V2026_07_28 === $header_revision",
        "context_2026_07_28",
        "context_2025_11_25",
    ):
        if marker not in orchestrator:
            fail(f"wire orchestrator missing revision boundary: {marker}")

    # The HTTP handler must consult the wire orchestrator before requiring a
    # session. This prevents applying the legacy session contract to 2026 calls.
    required_order = [
        "$this->orchestrator->requires_2025_11_25_http_session",
        "HttpSessionValidator::validate_session_with_error_handler",
        "$this->orchestrator->process",
    ]
    positions = [handler.find(marker) for marker in required_order]
    if any(pos < 0 for pos in positions) or positions != sorted(positions):
        fail(f"HTTP session/revision ordering drift: {positions}")

    if "McpWireOrchestrator::negotiated_protocol_version" not in handler:
        fail("HTTP handler no longer binds protocol header to negotiated legacy session")
    # Check the declared transport capability, not an Adapter version range.
    # A new profile must explicitly attest the relaxed legacy-header behavior.
    relaxed_header = (profile.get("transport_compatibility") or {}).get(
        "legacy_missing_protocol_header_accepted", False)
    if type(relaxed_header) is not bool:
        fail("legacy protocol-header capability must be boolean")
    if relaxed_header:
        if not re.search(r"if\s*\(\s*null\s*===\s*\$header_version\s*\)\s*\{\s*return null;", handler):
            fail("declared missing legacy header acceptance not observed")
        if "$header_version === $negotiated" not in handler:
            fail("explicit protocol header mismatch no longer rejected")
    elif "McpVersionNegotiator::requires_protocol_version_header" not in handler:
        fail("legacy protocol-header policy missing")

    prepared_permissions = (profile.get("transport_compatibility") or {}).get(
        "ability_input_prepared_before_permission", False)
    if type(prepared_permissions) is not bool:
        fail("permission preparation capability must be boolean")
    if prepared_permissions:
        checker = source("includes/Domain/Utils/AbilityPermissionChecker.php")
        tool = source("includes/Domain/Tools/McpTool.php")
        execute = source("includes/Abilities/ExecuteAbilityAbility.php")
        if "AbilityPermissionChecker::check" not in tool or "AbilityPermissionChecker::check" not in execute:
            fail("ability permission preparation not wired to both call paths")
        for marker in ("->prepare_input(", "->normalize_input(", "->validate_input(", "->check_permissions("):
            if marker not in checker:
                fail(f"permission input preparation missing: {marker}")
        if not re.search(r"is_wp_error\( \$input \)\s*\?\s*\$input\s*:\s*\$ability->check_permissions", checker):
            fail("invalid prepared input is not rejected before permissions")

    # Independently pinned upstream release deliberately collapses WP_Error from a custom
    # transport permission callback to false. MAD4B must preserve the bounded
    # error before this seam; if upstream behavior changes we require review.
    permission_block = re.search(
        r"public function check_permission\s*\([^)]*\)\s*\{(?P<body>.*?)\n\t\}",
        transport,
        flags=re.S,
    )
    if not permission_block:
        fail("unable to locate HttpTransport::check_permission")
    body = permission_block.group("body")
    if "is_wp_error( $result )" not in body or "return false;" not in body:
        fail("upstream permission WP_Error behavior changed; review MAD4B admission bridge")

    for marker in (
        "Missing Mcp-Session-Id header",
        "User not authenticated",
        "Invalid or expired session",
    ):
        if marker not in session:
            fail(f"legacy session fail-closed invariant missing: {marker}")

evidence = {
    "contract": "mad4b.mcp-adapter-protocol-matrix.v1",
    "adapter_version": observed_version,
    "legacy_session_revisions": ["2024-11-05", "2025-06-18", "2025-11-25"],
    "modern_per_request_revisions": ["2026-07-28"],
    "legacy_session_required_after_initialize": True,
    "modern_2026_session_required": False,
    "permission_callback_wp_error_passthrough": False,
    "mad4b_pre_permission_admission_bridge_required": True,
    "legacy_missing_protocol_header_accepted": relaxed_header,
    "ability_input_prepared_before_permission": prepared_permissions,
    "candidate_only": args.candidate,
    "promotion_authorized": False,
    "ready": not args.candidate,
}
print(json.dumps(evidence, indent=2, sort_keys=True))
