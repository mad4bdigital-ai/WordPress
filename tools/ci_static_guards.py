"""Run the union of affected PR guards in one exact-HEAD checkout."""
from pathlib import Path
import argparse
import os
import subprocess
import sys

from ci_gate_groups import GATES

# Each legacy workflow retains its master push trigger and any manual entry.
PATHS = {
    "brand-prefix-guard": [
        "wp-content/plugins/**",
        "wp-content/mu-plugins/**",
        "tools/audit_brand_prefix_guard.py",
        "tools/brand_prefix_baseline.json",
        ".github/workflows/brand-prefix-guard.yml"
    ],
    "remote-surface-gap-guard": [
        "wp-content/plugins/**",
        "tools/audit_remote_surface_gaps.py",
        "tools/remote_surface_gaps_baseline.json",
        ".github/workflows/remote-surface-gap-guard.yml"
    ],
    "pricing-capability-audit": [
        "wp-content/plugins/**",
        "wp-content/mu-plugins/**",
        "tools/audit_admin_pricing_capabilities.py",
        "tests/test_admin_pricing_capability_contract.py",
        ".github/workflows/pricing-capability-audit.yml"
    ],
    "pricing-surface-parity-audit": [
        "wp-content/plugins/mad4b-commerce/**",
        "wp-content/mu-plugins/**",
        "tools/audit_pricing_surface_parity.py",
        "tools/audit_mu_plugin_drift.py",
        "tools/mu_plugin_drift_baseline.json",
        "tests/test_pricing_surface_parity_contract.py",
        ".github/workflows/pricing-surface-parity-audit.yml"
    ],
    "slider-css-overflow-guard": [
        "wp-content/mu-plugins/**",
        "wp-content/themes/**",
        "**/*.css",
        "scripts/ci/check-slider-css-overflow-guard.py",
        ".github/workflows/slider-css-overflow-guard.yml"
    ],
    "mad4b-mcp-skills-coverage": [
        "wp-content/plugins/**",
        "wp-content/mu-plugins/**",
        "plugins/**",
        "tools/audit_mcp_skills_coverage.py",
        "tools/audit_remote_surface_gaps.py",
        ".github/workflows/mad4b-mcp-skills-coverage.yml"
    ],
    "mad4b-perf-parity-guards": [
        "wp-content/plugins/mad4b-platform/**",
        "wp-content/plugins/mad4b-site-control-plane/**",
        "tools/audit_perf_parity_guards.py",
        ".github/workflows/mad4b-perf-parity-guards.yml"
    ],
    "mad4b-hidden-runtime-gates-audit": [
        "wp-content/plugins/mad4b-commerce/**",
        "wp-content/plugins/mad4b-site-control-plane/**",
        "tools/audit_hidden_runtime_gates.py",
        "governance/hidden-runtime-gates-baseline.json",
        ".github/workflows/mad4b-hidden-runtime-gates-audit.yml"
    ]
}
COMMON = {".github/workflows/mad4b-static-guards.yml", "tools/ci_static_guards.py",
          "tools/ci_gate_groups.py", "tools/test_ci_gate_groups.py"}

def matches(path, pattern):
    if pattern.endswith("/**"):
        return path.startswith(pattern[:-2])
    if pattern == "**/*.css":
        return path.endswith(".css")
    if any(c in pattern for c in "*?["):
        raise ValueError("Unsupported guard path pattern")
    return path == pattern


def select(paths):
    if not paths or COMMON.intersection(paths):
        return set(PATHS)
    return {name for name, patterns in PATHS.items()
            if any(matches(p, pattern) for p in paths for pattern in patterns)}


def affected(base, head):
    if subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip() != head:
        raise ValueError("Checkout differs from pull request head")
    try:
        delta = subprocess.check_output(
            ["git", "diff", "--name-only", "--no-renames", "-z", base + "..." + head, "--"])
        paths = [os.fsdecode(p) for p in delta.split(b"\0") if p]
    except subprocess.CalledProcessError:
        paths = []
    # A GitHub-triggered run must never report success without any checks.
    return select(paths) or set(PATHS)


def commands(selected):
    tasks = {gate: [] for gate in GATES[:4]}
    def add(index, command):
        tasks[GATES[index]].append(command.split())
    if "brand-prefix-guard" in selected:
        add(0, "python3 tools/audit_brand_prefix_guard.py")
    if "mad4b-mcp-skills-coverage" in selected:
        add(0, "python3 tools/audit_mcp_skills_coverage.py")
    if "slider-css-overflow-guard" in selected:
        add(1, "python3 scripts/ci/check-slider-css-overflow-guard.py")
        add(1, "python3 scripts/ci/check-widget-dynamic-hierarchy-guard.py")
    if "mad4b-perf-parity-guards" in selected:
        add(1, "python3 tools/audit_perf_parity_guards.py")
        for path in (
            "mad4b-platform/mad4b-platform.php",
            "mad4b-platform/modules/presentation/mad4b-device-aware-render-guard-v1.php",
            "mad4b-platform/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php",
            "mad4b-site-control-plane/mad4b-site-control-plane.php",
            "mad4b-site-control-plane/includes/class-mad4b-scp-perf-parity-audit.php",
            "mad4b-site-control-plane/includes/class-mad4b-scp-site-optimization-planner.php",
        ):
            add(1, "php -l wp-content/plugins/" + path)
    if selected & {"remote-surface-gap-guard", "mad4b-mcp-skills-coverage"}:
        add(2, "python3 tools/audit_remote_surface_gaps.py")
    if "mad4b-hidden-runtime-gates-audit" in selected:
        add(2, "python3 tools/audit_hidden_runtime_gates.py --check-baseline --json-out /tmp/hidden-gates-report.json")
    if "pricing-capability-audit" in selected:
        add(2, "python3 tools/audit_admin_pricing_capabilities.py")
        add(2, "python3 -m unittest tests.test_admin_pricing_capability_contract -v")
    if "pricing-surface-parity-audit" in selected:
        add(1, "python3 tools/audit_pricing_surface_parity.py")
        add(1, "python3 -m unittest tests.test_pricing_surface_parity_contract -v")
        add(3, "python3 tools/audit_mu_plugin_drift.py")
    return tasks


def execute(tasks, runner=subprocess.run):
    rows = []
    for gate, commands_for_gate in tasks.items():
        for argv in commands_for_gate:
            print(f"::group::{gate} / {' '.join(argv)}", flush=True)
            try:
                code = runner(argv, check=False).returncode
            except OSError as exc:
                print(exc, file=sys.stderr)
                code = 1
            print("::endgroup::", flush=True)
            rows.append((gate, argv, code))
    return rows


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--base", required=True)
    parser.add_argument("--head", required=True)
    args = parser.parse_args()
    selected = affected(args.base, args.head)
    print("Selected guards:", sorted(selected))
    rows = execute(commands(selected))
    failure = not rows or any(code != 0 for _, _, code in rows)
    summary = ["## PR static checks", "", "Gate | Passed | Failed", "---|---:|---:"]
    for gate in GATES[:4]:
        codes = [code for name, _, code in rows if name == gate]
        summary.append(f"{gate} | {codes.count(0)} | {len(codes)-codes.count(0)}" if codes
                       else f"{gate} | Out of scope | —")
    for gate, argv, code in rows:
        if code:
            print(f"::error::{gate} exited {code} / {' '.join(argv)}")
    summary += ["", "Release Verdict requires independent repository checks and owner attestation."]
    print("\n".join(summary))
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with Path(os.environ["GITHUB_STEP_SUMMARY"]).open("a") as stream:
            print("\n".join(summary), file=stream)
    return int(failure)


if __name__ == "__main__":
    raise SystemExit(main())
