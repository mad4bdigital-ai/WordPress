#!/usr/bin/env python3
"""Fail-closed gate for vendor package acceptance. No deployment actions."""
import argparse
import json
import pathlib
import sys

REQUIRED = ("php_lint", "wordpress_bootstrap", "abilities_registration",
            "mcp_adapter", "rest_smoke", "regression")


def assess(report, evidence):
    failures = []
    if report.get("fail_closed") or report.get("error"):
        failures.append("package_inspection_failed")
    packages = report.get("packages")
    if not isinstance(packages, list) or not packages:
        failures.append("missing_packages")
        packages = []
    seen = set()
    for package in packages:
        slug = package.get("slug")
        if not slug or slug in seen:
            failures.append("missing_or_duplicate_slug")
        seen.add(slug)
        if package.get("approved_for_deployment") is not False:
            failures.append(f"{slug}:unexpected_approval_flag")
        if not package.get("sha256") or len(package["sha256"]) != 64:
            failures.append(f"{slug}:missing_sha256")
        if package.get("comparison", {}).get("status") != "compared":
            failures.append(f"{slug}:source_comparison_missing")
        tests = evidence.get("plugins", {}).get(slug, {})
        if tests.get("package_sha256") != package.get("sha256"):
            failures.append(f"{slug}:evidence_package_hash_mismatch")
        if tests.get("version") != package.get("version"):
            failures.append(f"{slug}:evidence_version_mismatch")
        for check in REQUIRED:
            if tests.get(check) is not True:
                failures.append(f"{slug}:{check}_not_passed")
    if evidence.get("schema_version") != 1:
        failures.append("evidence_schema_missing")
    if not evidence.get("environment", {}).get("wordpress_version"):
        failures.append("wordpress_version_missing")
    if not evidence.get("environment", {}).get("php_version"):
        failures.append("php_version_missing")
    return {"eligible": not failures, "failures": failures,
            "review_required": True, "deployment_performed": False}


def main():
    p = argparse.ArgumentParser()
    p.add_argument("--package-report", type=pathlib.Path, required=True)
    p.add_argument("--evidence", type=pathlib.Path, required=True)
    p.add_argument("--output", type=pathlib.Path, required=True)
    args = p.parse_args()
    try:
        report = json.loads(args.package_report.read_text())
        evidence = json.loads(args.evidence.read_text())
        result = assess(report, evidence)
    except (OSError, ValueError, TypeError) as exc:
        result = {"eligible": False, "failures": ["invalid_evidence: " + str(exc)],
                  "review_required": True, "deployment_performed": False}
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(result, indent=2) + "\n")
    print(json.dumps(result))
    return 0 if result["eligible"] else 1


if __name__ == "__main__":
    sys.exit(main())
