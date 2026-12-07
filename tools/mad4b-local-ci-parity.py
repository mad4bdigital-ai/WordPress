#!/usr/bin/env python3
"""Exact-SHA, non-authorizing local CI evidence for any WordPress hosting target.

The runner executes read-only repository fixtures on a disposable checkout.
It NEVER installs WordPress, changes the hosted site, promotes a release, or
converts local observations to official GitHub or Staging certification.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.request
import urllib.parse

CONTRACT = "mad4b.local-ci-multi-environment.v1"
REPO = "mad4bdigital-ai/WordPress"
SHA = re.compile(r"^[a-f0-9]{40}$")
REF = re.compile(r"^[A-Za-z0-9_][A-Za-z0-9._/-]{0,119}$")
TEST_ROOT = "wp-content/plugins/mad4b-site-control-plane/tests/"
# G9's reviewed workflow predecessor is 2,421 commits behind the selected
# source on the current integration line. Keep enough bounded ancestry for
# exact Git-provenance fixtures while avoiding an unbounded full-history clone.
ISOLATED_HISTORY_DEPTH = 3000
DOCKER_IMAGES = {
    "php": "php:8.3-cli@sha256:aafe21201943a8a6e497ddfb471e2ce68ada76adede38c7d61fede8918b24319",
    # The Python contract includes exact Git ancestry checks; slim Python lacks
    # Git, so use a digest-pinned Microsoft devcontainer image with Python 3.11
    # and Git preinstalled. Execution remains read-only, network-none and capless.
    "python": "mcr.microsoft.com/devcontainers/python@sha256:cbd8462c5f978ee054c1ef2f3493033c2efbe56c7b51a7ed32439d76b19b3636",
}
# Named gates, not the complete GitHub Actions job graph. Fail closed on coverage.
# Test selection is exclusively the reviewed gates manifest in the exact SHA.
# No site type or PR number is hard-coded into test enrollment.
# Baseline gates are pinned outside the candidate-controlled manifest.
# Extensions remain dynamic, but an altered manifest cannot silently drop or
# rename an established gate while still reporting a fully passed target set.
BASELINE_GATE_SPECS = (
    ("g9-delivery", "python", "g9-delivery-contract.py", (), ("core", "extended")),
    ("g9-source", "python", "g9-security-source-contract.py", (), ("core", "extended")),
    ("g9-resilience", "php", "g9-resilience-gates-runtime.php", (), ("extended",)),
    ("g9-restore", "php", "g9-resilience-state-runtime.php", (), ("extended",)),
    ("g9-fleet", "php", "g9-fleet-rollout-runtime.php", (), ("extended",)),
    ("selected-head-contract", "python", "selected-head-update-contract.py", (), ("core", "extended")),
    ("selected-head-disabled", "php", "selected-head-update-runtime.php", ("disabled",), ("extended",)),
    ("selected-head-normal", "php", "selected-head-update-runtime.php", ("normal",), ("core", "extended")),
    ("selected-head-master", "php", "selected-head-update-runtime.php", ("master",), ("extended",)),
    ("selected-head-missing", "php", "selected-head-update-runtime.php", ("missing",), ("extended",)),
    ("selected-head-uncertified", "php", "selected-head-update-runtime.php", ("uncertified",), ("extended",)),
    ("selected-head-drift", "php", "selected-head-update-runtime.php", ("drift",), ("core", "extended")),
    ("selected-head-bad-archive", "php", "selected-head-update-runtime.php", ("bad-archive",), ("core", "extended")),
    ("staging-selector", "php", "staging-source-selector-runtime.php", (), ("core", "extended")),
    ("staging-upload-contract", "python", "self-update-staging-candidate-contract.py", (), ("core", "extended")),
    ("release-channel-contract", "python", "self-update-dual-channel-contract.py", (), ("core", "extended")),
    ("release-channel-peer-admin-lifecycle", "php", "mcp-peer-admin-rest-lifecycle-runtime.php", (), ("extended",)),
    ("release-channel-self-update-readback", "php", "self-update-readback-runtime.php", (), ("extended",)),
    ("release-channel-auto-update-state", "php", "self-update-auto-update-state-runtime.php", (), ("extended",)),
    ("release-channel-self-update-pointer", "php", "self-update-pointer-runtime.php", (), ("extended",)),
    ("release-channel-candidate-drift-bootstrap", "php", "self-update-candidate-drift-bootstrap-runtime.php", (), ("extended",)),
    ("release-channel-runtime-restart-barrier", "php", "runtime-restart-barrier-runtime.php", (), ("extended",)),
    ("release-channel-runtime-maintenance-lease", "php", "runtime-maintenance-lease-runtime.php", (), ("extended",)),
    ("runtime-release-set", "python", "runtime-release-set-contract.py", (), ("extended",)),
    ("imp07-source", "python", "imp07-import-source-contract.py", (), ("core", "extended")),
    ("imp07-runtime", "php", "imp07-import-source-runtime.php", (), ("extended",)),
    ("enrollment-dispatch", "php", "enrollment-dispatch-runtime.php", (), ("core", "extended")),
    ("local-ci-contract", "python", "local-ci-multi-environment-contract.py", (), ("core", "extended")),
)


def sha256(data):
    return hashlib.sha256(data).hexdigest()


def run(cmd, cwd=None, timeout=120):
    """No shell or output execution. Input must come from local trusted control."""
    try:
        result = subprocess.run(cmd, cwd=str(cwd) if cwd else None, capture_output=True,
                                text=True, timeout=timeout, errors="replace", check=False)
        return result.returncode, (result.stdout + "\n" + result.stderr)[-2500:]
    except (OSError, subprocess.TimeoutExpired) as exc:
        return 125, type(exc).__name__ + ": " + str(exc)[:400]


def prepare_isolated_checkout(repo, checkout, upstream, selected_ref, expected_sha):
    """Build an exact disposable checkout without relying on a partial local clone.

    A partial-clone source may not be able to serve promised blobs through its
    local upload-pack process. In that case fetch the pinned ref directly from
    the allowlisted GitHub origin into a fresh disposable repository.
    """
    code, output = run(["git", "clone", "--quiet", "--no-local", str(repo), str(checkout)], timeout=120)
    source = "local_git_transport"
    if code:
        shutil.rmtree(checkout, ignore_errors=True)
        code, output = run(["git", "init", "--quiet", str(checkout)], timeout=20)
        if code:
            raise ValueError("cannot initialize isolated checkout: " + output)
        code, output = run(["git", "remote", "add", "origin", upstream], cwd=checkout, timeout=10)
        if code:
            raise ValueError("cannot configure trusted source remote: " + output)
        code, output = run(["git", "fetch", "--quiet", "--no-tags",
                            "--depth=" + str(ISOLATED_HISTORY_DEPTH),
                            upstream, selected_ref], cwd=checkout, timeout=240)
        if code:
            raise ValueError("cannot fetch exact candidate from trusted GitHub origin: " + output)
        source = "direct_github_fallback_after_local_clone_failure"
    else:
        code, output = run(["git", "checkout", "--quiet", "--detach", expected_sha], cwd=checkout)
        if code:
            code, output = run(["git", "fetch", "--no-tags",
                                "--depth=" + str(ISOLATED_HISTORY_DEPTH),
                                upstream, selected_ref], cwd=checkout, timeout=240)
            if code:
                raise ValueError("cannot fetch exact candidate into isolated checkout: " + output)
            source = "direct_github_fallback_after_local_checkout_failure"
    if source == "local_git_transport":
        shallow_code, shallow = run(["git", "rev-parse", "--is-shallow-repository"], cwd=checkout)
        if shallow_code:
            raise ValueError("cannot inspect isolated Git history: " + shallow)
        if shallow.strip() == "true":
            code, output = run(["git", "fetch", "--quiet", "--no-tags",
                                "--deepen=" + str(ISOLATED_HISTORY_DEPTH),
                                upstream, selected_ref], cwd=checkout, timeout=240)
            if code:
                raise ValueError("cannot deepen exact candidate history: " + output)
            source = "local_git_transport_with_bounded_history_deepening"
    code, output = run(["git", "checkout", "--quiet", "--detach", expected_sha], cwd=checkout)
    if code:
        raise ValueError("fetched source differs from reviewed SHA: " + output)
    code, output = run(["git", "rev-parse", "HEAD"], cwd=checkout)
    if code or output.strip() != expected_sha:
        raise ValueError("isolated commit identity mismatch")
    return source


def clean_reference(kind, ref):
    if kind == "commit":
        if not SHA.fullmatch(ref):
            raise ValueError("commit must be an exact lowercase 40-character SHA")
    elif kind == "pull_request":
        if not re.fullmatch(r"[1-9][0-9]{0,8}", ref):
            raise ValueError("PR must be a positive decimal number")
    elif kind == "branch":
        if (not REF.fullmatch(ref) or ".." in ref or "//" in ref
                or ref.endswith(("/", ".", ".lock"))):
            raise ValueError("unsafe branch reference")
    else:
        raise ValueError("unsupported source type")
    return ref


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def resolve(kind, ref, repo=REPO):
    if repo != REPO:
        raise ValueError("repository not allowlisted by this runner")
    clean_reference(kind, ref)
    if kind == "commit":
        return ref
    path = ("pulls/" + ref) if kind == "pull_request" else ("branches/" + urllib.parse.quote(ref, safe=""))
    url = "https://api.github.com/repos/" + repo + "/" + path
    opener = urllib.request.build_opener(NoRedirect())
    req = urllib.request.Request(url, headers={
        "Accept": "application/vnd.github+json",
        "User-Agent": "MAD4B-Local-CI-Exact-Source",
    })
    with opener.open(req, timeout=12) as res:
        if res.status != 200:
            raise ValueError("source lookup failed")
        raw = res.read(262145)
    if len(raw) > 262144:
        raise ValueError("source lookup exceeded bound")
    obj = json.loads(raw)
    if kind == "pull_request":
        source_repo = ((obj.get("head") or {}).get("repo") or {}).get("full_name", "")
        if obj.get("state") != "open" or source_repo.lower() != repo.lower():
            raise ValueError("closed/foreign PR is ineligible")
        digest = (obj.get("head") or {}).get("sha")
    else:
        digest = (obj.get("commit") or {}).get("sha")
    if not isinstance(digest, str) or not SHA.fullmatch(digest):
        raise ValueError("GitHub returned invalid exact SHA")
    return digest



def load_manifest(checkout, profile):
    """Suite data is committed with the candidate HEAD, never fetched as a URL."""
    path = checkout / "tools/mad4b-local-ci-gates.json"
    raw = path.read_bytes()
    if len(raw) > 100000:
        raise ValueError("local CI gate manifest too large")
    obj = json.loads(raw)
    if (not isinstance(obj, dict)
            or obj.get("contract") != "mad4b.local-ci-gate-manifest.v1"
            or obj.get("non_authorizing") is not True
            or obj.get("github_workflows_fully_represented") is not False
            or not isinstance(obj.get("gates"), list)
            or not 1 <= len(obj["gates"]) <= 300):
        raise ValueError("local CI gate manifest contract invalid")
    ids = set()
    rows = []
    specs = {}
    for gate in obj["gates"]:
        if not isinstance(gate, dict):
            raise ValueError("malformed CI gate")
        name, kind, filename = (gate.get("name"), gate.get("language"), gate.get("file"))
        params, profiles = gate.get("args"), gate.get("profiles")
        if (not isinstance(name, str) or not re.fullmatch(r"[a-z0-9][a-z0-9-]{1,80}", name)
                or name in ids or kind not in ("php", "python")
                or not isinstance(filename, str)
                or not re.fullmatch(r"[a-zA-Z0-9_-]+[.](?:php|py)", filename)
                or not filename.endswith(".php" if kind == "php" else ".py")
                or not isinstance(params, list) or len(params) > 6
                or any(not isinstance(arg, str) or len(arg) > 120 or not re.fullmatch(r"[a-zA-Z0-9_-]+", arg) for arg in params)
                or not isinstance(profiles, list)
                or any(x not in ("core", "extended") for x in profiles)
                or not profiles):
            raise ValueError("unsafe or malformed CI gate declaration")
        ids.add(name)
        specs[name] = (kind, filename, tuple(params), frozenset(profiles))
        if profile in profiles:
            rows.append((name, kind, filename, *params))
    for name, kind, filename, params, profiles in BASELINE_GATE_SPECS:
        if specs.get(name) != (kind, filename, params, frozenset(profiles)):
            raise ValueError("required local CI baseline gate missing or changed: " + name)
    if not rows:
        raise ValueError("selected CI profile has no gates")
    return rows, sha256(raw)


def summarize_checks(checks):
    """Fail closed for partial execution; test coverage never certifies GitHub CI."""
    states = [c.get("state") if isinstance(c, dict) else None
              for c in checks]
    counts = {s: states.count(s) for s in ("PASS", "FAIL", "NOT_RUN")}
    counts["INVALID"] = len(states) - sum(counts.values())
    if counts["FAIL"] or counts["INVALID"]:
        verdict = "LOCAL_CI_PARITY_FAIL"
    elif not checks or counts["NOT_RUN"]:
        verdict = "LOCAL_CI_PARITY_BLOCKED"
    else:
        verdict = "LOCAL_CI_PARITY_PARTIAL"
    passed = bool(checks) and counts["PASS"] == len(checks)
    return counts, verdict, passed


def docker_ready():
    if shutil.which("docker") is None:
        return False
    code, _ = run(["docker", "info", "--format", "{{.ServerVersion}}"], timeout=10)
    return code == 0


def observe_gate_command(cmd, source, timeout):
    """Full-stream digests for completed gates; bounded diagnostic text only."""
    started = time.monotonic()
    try:
        result = subprocess.run(cmd, cwd=str(source), capture_output=True,
                                timeout=timeout, check=False)
        stdout, stderr = result.stdout, result.stderr
        combined = (stdout.decode("utf-8", errors="replace").replace("\r\n", "\n").replace("\r", "\n")
                    + "\n" + stderr.decode("utf-8", errors="replace").replace("\r\n", "\n").replace("\r", "\n"))
        # Preserve the legacy bounded output digest for existing report readers.
        legacy = combined[-2500:]
        return {"state": "PASS" if result.returncode == 0 else "FAIL",
                "exit_code": result.returncode, "output_sha256": sha256(legacy.encode()),
                "output_tail": legacy[-1000:], "output_digest_scope": "legacy_tail_2500_chars",
                "execution_evidence": {"contract": "mad4b.local-ci-gate-observation.v1",
                    "complete": True, "authorizing": False,
                    "duration_ms": round((time.monotonic() - started) * 1000),
                    "stdout": {"sha256": sha256(stdout), "bytes": len(stdout)},
                    "stderr": {"sha256": sha256(stderr), "bytes": len(stderr)}}}
    except (OSError, subprocess.TimeoutExpired) as exc:
        message = type(exc).__name__ + ": " + str(exc)[:400]
        return {"state": "FAIL", "exit_code": 125,
                "output_sha256": sha256(message.encode()), "output_tail": message[-1000:],
                "output_digest_scope": "legacy_diagnostic",
                "execution_evidence": {"contract": "mad4b.local-ci-gate-observation.v1",
                    "complete": False, "authorizing": False,
                    "duration_ms": round((time.monotonic() - started) * 1000),
                    "reason": type(exc).__name__}}


def execute_test(runtime, source, kind, args, timeout):
    if runtime == "docker":
        image = DOCKER_IMAGES[kind]
        inspect, _ = run(["docker", "image", "inspect", image], timeout=10)
        if inspect:
            return {"state": "NOT_RUN", "reason": "docker_image_missing:" + image}
        cmd = ["docker", "run", "--rm", "--network", "none", "--read-only",
               "--cap-drop=ALL", "--security-opt", "no-new-privileges",
               "--pids-limit", "128", "--memory", "512m", "--cpus", "2",
               "--mount", "type=bind,source=" + str(source) + ",target=/source,readonly",
               "--tmpfs", "/tmp:rw,nosuid,size=64m", "--workdir", "/source",
               image, "php" if kind == "php" else "python3", *args]
    else:
        # Use the interpreter that launched this runner, not Windows
        # Store python3 aliases or a second unreviewed Python installation.
        executable = shutil.which("php") if kind == "php" else sys.executable
        if executable is None:
            return {"state": "NOT_RUN", "reason": "native_runtime_missing:" + kind}
        cmd = [executable, *args]
    return observe_gate_command(cmd, source, timeout)


def inspect_site_evidence(path, expected_host, expected_sha):
    """MCP/WP-CLI host snapshot is observational, never a signing authority."""
    if not path:
        return {"state": "NOT_RUN", "reason": "host_snapshot_not_supplied"}
    obj = json.loads(Path(path).read_text(encoding="utf-8"))
    required = ("target_type", "site_url", "wordpress_environment",
                "profile_environment", "installed_source_sha")
    if not isinstance(obj, dict) or any(not isinstance(obj.get(k), str) for k in required):
        raise ValueError("host snapshot schema invalid")
    if obj["target_type"] not in ("hostinger", "wordpress_hosted", "wordpress_local"):
        raise ValueError("unknown site target type")
    if not obj["site_url"].startswith("https://") and obj["target_type"] != "wordpress_local":
        raise ValueError("remote WordPress site must be HTTPS")
    if expected_host and obj["site_url"].rstrip("/") != expected_host.rstrip("/"):
        raise ValueError("site URL differs from selected target")
    if not SHA.fullmatch(obj["installed_source_sha"]):
        raise ValueError("host snapshot source SHA invalid")
    return {"state": "OBSERVED_NOT_CERTIFIED", "target_type": obj["target_type"],
            "site_url": obj["site_url"], "wordpress_environment": obj["wordpress_environment"],
            "profile_environment": obj["profile_environment"],
            "installed_source_sha": obj["installed_source_sha"],
            "candidate_already_installed": obj["installed_source_sha"] == expected_sha,
            "deployment_binding_ready": obj.get("deployment_binding_ready") is True,
            "host_snapshot_signed": False, "host_mutation_performed": False}



def probe_wordpress_rest(site_url, target_type):
    """Public HTTPS read-only reachability, NOT authenticated MCP acceptance."""
    from urllib.parse import urlsplit, urlunsplit
    from ipaddress import ip_address
    parsed = urlsplit(site_url)
    if parsed.username or parsed.password or parsed.query or parsed.fragment:
        raise ValueError("credentials/queries/fragments not allowed in site target")
    if target_type != "wordpress_local":
        if parsed.scheme != "https" or not parsed.hostname:
            raise ValueError("hosted target must use an exact HTTPS origin")
        try:
            ip = ip_address(parsed.hostname)
            if not ip.is_global:
                raise ValueError("non-public hosted IP target rejected")
        except ValueError as exc:
            if "rejected" in str(exc):
                raise
    elif parsed.scheme not in ("http", "https"):
        raise ValueError("local WordPress URL must be HTTP(S)")
    if parsed.path not in ("", "/"):
        raise ValueError("site probe requires the origin, not a caller-defined path")
    url = urlunsplit((parsed.scheme, parsed.netloc, "/wp-json/", "", ""))
    req = urllib.request.Request(url, headers={
        "Accept": "application/json", "User-Agent": "MAD4B-ReadOnly-CI-Probe"
    })
    opener = urllib.request.build_opener(NoRedirect())
    try:
        with opener.open(req, timeout=8) as response:
            status = int(response.status)
            body = response.read(1048577)
        if status != 200 or len(body) > 1048576:
            return {"state": "UNVERIFIED", "reason": "rest_api_unavailable_or_unbounded"}
        doc = json.loads(body)
        return {"state": "REACHABLE_NOT_CERTIFIED" if isinstance(doc, dict) and ("routes" in doc or "namespaces" in doc) else "UNVERIFIED",
                "endpoint": url, "http_status": status, "read_only": True,
                "hosting_not_docker_assumed": True}
    except (OSError, ValueError, json.JSONDecodeError) as exc:
        return {"state": "UNVERIFIED", "reason": type(exc).__name__}

def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--repository-path", required=True)
    ap.add_argument("--source-type", choices=("commit", "pull_request", "branch"), required=True)
    ap.add_argument("--source-reference", required=True)
    ap.add_argument("--expected-sha", required=True)
    ap.add_argument("--repository", default=REPO)
    ap.add_argument("--runtime", choices=("auto", "docker", "native"), default="auto")
    ap.add_argument("--allow-native-execution", action="store_true")
    ap.add_argument("--profile", choices=("core", "extended"), default="extended")
    ap.add_argument("--output", required=True)
    ap.add_argument("--target-type", choices=("hostinger", "wordpress_hosted", "wordpress_local"), default="hostinger")
    ap.add_argument("--site-evidence")
    ap.add_argument("--probe-site", action="store_true")
    ap.add_argument("--expected-site-url", default="")
    ap.add_argument("--timeout", type=int, default=90)
    args = ap.parse_args(argv)
    out = Path(args.output).resolve()
    out.mkdir(parents=True, exist_ok=True)
    report = {"contract": CONTRACT, "repository": args.repository,
              "selection": {"type": args.source_type, "reference": args.source_reference},
              "exact_sha": args.expected_sha, "profile": args.profile,
              "hosting_target": args.target_type, "github_ci_certified": False,
              "staging_certified": False, "production_authorized": False,
              "release_promotion_authorized": False, "host_mutation_performed": False,
              "checks": [], "site": {}, "parity_verdict": "LOCAL_CI_PARITY_PARTIAL"}
    try:
        if not SHA.fullmatch(args.expected_sha):
            raise ValueError("expected SHA must be exact lowercase")
        if args.repository != REPO:
            raise ValueError("repository not on this runner's allowlist")
        clean_reference(args.source_type, args.source_reference)
        if args.probe_site and not args.expected_site_url:
            raise ValueError("--probe-site requires an explicit expected site origin")
        if resolve(args.source_type, args.source_reference, args.repository) != args.expected_sha:
            raise ValueError("source HEAD changed before tests")
        repo = Path(args.repository_path).resolve()
        if not (repo / ".git").exists():
            raise ValueError("repository path must be a Git checkout")
        runtime = args.runtime
        if runtime == "auto":
            runtime = "docker" if docker_ready() else "native"
        if runtime == "native" and not args.allow_native_execution:
            raise ValueError("native PR code execution requires --allow-native-execution")
        report["runtime"] = runtime
        report["source_verified_before"] = True
        origin_code, origin = run(["git", "remote", "get-url", "origin"], cwd=repo, timeout=10)
        if origin_code:
            raise ValueError("cannot resolve trusted Git remote")
        upstream = origin.strip()
        if not re.fullmatch(r"(?:https://github[.]com/|git@github[.]com:)" +
                            r"mad4bdigital-ai/WordPress(?:[.]git)?", upstream):
            raise ValueError("origin does not match the allowlisted repository")
        selected_ref = ("refs/pull/" + args.source_reference + "/head"
                        if args.source_type == "pull_request" else
                        "refs/heads/" + args.source_reference
                        if args.source_type == "branch" else args.expected_sha)
        with tempfile.TemporaryDirectory(prefix="mad4b-local-ci-") as temp:
            checkout = Path(temp) / "source"
            report["checkout_source"] = prepare_isolated_checkout(
                repo, checkout, upstream, selected_ref, args.expected_sha)
            choices, gate_manifest_sha = load_manifest(checkout, args.profile)
            report["tests"] = len(choices)
            report["gate_manifest_sha256"] = gate_manifest_sha
            report["gate_manifest_path"] = "tools/mad4b-local-ci-gates.json"
            for name, kind, filename, *parameters in choices:
                rel = TEST_ROOT + filename
                if not (checkout / rel).is_file():
                    result = {"state": "FAIL", "reason": "required_test_missing"}
                else:
                    result = execute_test(runtime, checkout, kind, [rel, *parameters], args.timeout)
                report["checks"].append({"name": name, "language": kind, **result})
            if resolve(args.source_type, args.source_reference, args.repository) != args.expected_sha:
                raise ValueError("source HEAD moved during the run")
            report["source_verified_after"] = True
        report["site"] = inspect_site_evidence(args.site_evidence, args.expected_site_url, args.expected_sha)
        report["site_reachability"] = (
            probe_wordpress_rest(args.expected_site_url, args.target_type)
            if args.probe_site and args.expected_site_url else
            {"state": "NOT_RUN", "reason": "explicit_readonly_probe_not_requested"}
        )
        if report["site"].get("target_type") not in (None, args.target_type):
            raise ValueError("site snapshot host type conflicts with target type")
        counts, verdict, passed = summarize_checks(report["checks"])
        report["counts"] = counts
        # BLOCKED means the targeted suite did not execute fully, not just
        # that the overall GitHub workflow matrix remains unrepresented.
        report["parity_verdict"] = verdict
        report["tested_gate_set_passed"] = passed
        report["coverage"] = {"suite": "targeted_repo_contracts", "all_github_workflows_reproduced": False,
                              "wordpress_database_integration_run": False,
                              "browser_matrix_run": False, "hostinger_live_acceptance_run": False}
    except Exception as exc:
        report["parity_verdict"] = "LOCAL_CI_PARITY_FAIL"
        report["blocker"] = type(exc).__name__ + ": " + str(exc)[:500]
    receipt = json.dumps(report, sort_keys=True, indent=2) + "\n"
    (out / "LOCAL-CI-PARITY-REPORT.json").write_text(receipt, encoding="utf-8")
    print(json.dumps({"verdict": report["parity_verdict"], "head": args.expected_sha,
                      "counts": report.get("counts"), "blocker": report.get("blocker"),
                      "report": str(out / "LOCAL-CI-PARITY-REPORT.json")}, sort_keys=True))
    return 0 if report.get("tested_gate_set_passed") and report.get("source_verified_after") else 1


if __name__ == "__main__":
    sys.exit(main())
