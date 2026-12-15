#!/usr/bin/env python3
"""Strict classification of legacy live-provenance absence during PR diagnostics.

An older deployed release can legitimately lack a newly introduced build
evidence file. This is *inconclusive deployment drift*, never release success.
A matching release, broken MCP/OAuth endpoint or missing read-only proof must
remain a hard CI failure.
"""


import math
from statistics import median


def valid_duration(value):
    return type(value) in (int, float) and math.isfinite(value) and value >= 0


def relative_hotpath_performance(targets):
    """Same-run REST baseline, never an absolute response-time SLA.

    A twofold baseline with extra allowance for observed REST spread is a
    relative anomaly heuristic, not evidence of absolute service health.
    A uniform slowdown requires a historical baseline to distinguish it.
    Transport and response-contract checks remain separate hard failures.
    """
    def control_ok(name):
        row = targets.get(name) or {}
        return (row.get("curl_exit") == 0 and row.get("http_status") == 200
                and row.get("hcdn_challenge") is False
                and valid_duration(row.get("total_seconds")))
    controls = ("rest-core-types", "rest-wpml")
    valid = all(control_ok(name) for name in controls)
    samples = [float(targets[name]["total_seconds"]) for name in controls] if valid else []
    baseline = median(samples) if samples else None
    # Scale with measured latency and variability, not a fixed seconds limit.
    ceiling = max(2 * baseline, max(samples) + 2 * (max(samples)-min(samples))) if samples and baseline > 0 else None
    mcp = targets.get("mcp-chatgpt") or {}
    duration = mcp.get("total_seconds")
    mcp_usable = (mcp.get("curl_exit") == 0 and mcp.get("http_status") in (200,400,401,405)
                  and mcp.get("hcdn_challenge") is False and valid_duration(duration))
    suspected = bool(valid and mcp_usable and ceiling is not None and duration > ceiling)
    return {"rest_baseline_seconds": baseline, "rest_control_samples_seconds": samples,
            "adaptive_mcp_threshold_seconds": ceiling,
            "mcp_to_rest_ratio": duration / baseline if mcp_usable and baseline else None,
            "rest_stack_degraded": not valid,
            "mcp_specific_suspected": suspected,
            "performance_baseline_available": ceiling is not None,
            "absolute_latency_sla_assessed": False,
            "performance_policy": "same_run_rest_relative_v1",
            "bottleneck_classification": ("general_rest_stack" if not valid else
                "mcp_specific" if suspected else
                "performance_baseline_unavailable" if ceiling is None or not mcp_usable else
                "no_relative_mcp_bottleneck_observed")}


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
            or not valid_duration(row.get("total_seconds"))):
        return False

    # This function never changes validation_failures, accepted or authority.
    # Strict install/deployment readiness separately requires exact live SHA.
    return True
