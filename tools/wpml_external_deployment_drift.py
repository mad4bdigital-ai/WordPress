#!/usr/bin/env python3
"""Strict classification of legacy live-provenance absence during PR diagnostics.

An older deployed release can legitimately lack a newly introduced build
evidence file. This is *inconclusive deployment drift*, never release success.
A matching release, broken MCP/OAuth endpoint or missing read-only proof must
remain a hard CI failure.
"""


def legacy_provenance_unavailable_on_different_release(evidence):
    if not isinstance(evidence, dict):
        return False
    if (evidence.get("contract") != "mad4b.external-mcp-hotpath-diagnostic.v1"
            or evidence.get("read_only") is not True
            or evidence.get("mutation_performed") is not False
            or evidence.get("authority_granted") is not False
            or evidence.get("acceptance_authorized") is not False
            or evidence.get("deployment_drift") is not True
            or evidence.get("inconclusive") is not True
            or evidence.get("runtime_identity_match") is not False
            or evidence.get("accepted") is not False):
        return False

    live = evidence.get("live_runtime_build") or {}
    expected = evidence.get("expected_runtime_build") or {}
    if (live.get("contract") != "mad4b.runtime-build-evidence.v1"
            or expected.get("contract") != live.get("contract")
            or not isinstance(live.get("release"), str)
            or not isinstance(expected.get("release"), str)
            or not live["release"] or not expected["release"]
            or live["release"] == expected["release"]):
        return False

    # The exact current release must not pass without its package provenance.
    if (evidence.get("live_build_provenance") or {}).get("contract"):
        return False
    if evidence.get("validation_failures") != [
        "build-provenance:http_status=404:allowed=[200]"
    ]:
        return False
    row = (evidence.get("targets") or {}).get("build-provenance") or {}
    if (row.get("curl_exit") != 0
            or row.get("http_status") != 404
            or row.get("hcdn_challenge") is not False
            or row.get("total_seconds") is None
            or not isinstance(row["total_seconds"], (int, float))
            or row["total_seconds"] > 8.0):
        return False

    # This function never changes validation_failures, accepted or authority.
    # Strict install/deployment readiness separately requires exact live SHA.
    return True
