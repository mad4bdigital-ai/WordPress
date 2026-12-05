#!/usr/bin/env python3
"""CI-independent native evidence replayer for exact MAD4B Staging package.

Produces observed six-gate results from executed checks. Never signs,
publishes, deploys, contacts WordPress or claims that repository-controlled
tests are trusted without independent operator review/isolation.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import importlib.util
import zipfile

import mad4b_standalone_build as build

GATES = ("g9_delivery_contract", "php74_tree_syntax", "php83_tree_syntax", "canonical_package_receipt",
         "isolated_zip_runtime_integrity", "exact_source_verification")
CONTRACT = "mad4b.standalone-native-evidence.v1"

PHP_VERIFIER = r'''
$root=rtrim($argv[1], "/") . "/";
define("ABSPATH", $root);
define("MAD4B_SCP_DIR", $root);
if (!function_exists("sanitize_key")) {
    function sanitize_key($value) {
        return (string) preg_replace("/[^a-z0-9_\\-]/", "", strtolower((string) $value));
    }
}
require MAD4B_SCP_DIR . "includes/class-mad4b-scp-functional-gap-evidence.php";
$proof=MAD4B_SCP_Functional_Gap_Evidence::package_integrity_status();
if (empty($proof["valid"]) || ($proof["integrity_level"] ?? "") !== "self_consistent_package") {
    fwrite(STDERR, "PACKAGED_RUNTIME_INTEGRITY_FAILED\\n");
    exit(1);
}
echo "PACKAGED_RUNTIME_INTEGRITY_PASS\\n";
'''


def check_command(argv: list[str], root: Path, timeout: int) -> str:
    try:
        p = build.command(argv, root, timeout)
        return "PASS" if p.returncode == 0 else "FAIL"
    except (OSError, subprocess.TimeoutExpired):
        return "BLOCKED"


def isolated_zip_runtime_integrity(root: Path, zip_path: Path, php_bin: str) -> str:
    """Observe an already verified archive with the exact selected PHP runner."""
    try:
        # The current evidence runner owns fixture selection. A historical
        # target checkout need not already contain this test infrastructure.
        module_path = Path(__file__).resolve().parents[1] / build.PLUGIN / "tests/test_fixture_manager.py"
        spec = importlib.util.spec_from_file_location("mad4b_verified_fixture_manager", module_path)
        if spec is None or spec.loader is None:
            return "BLOCKED"
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)

        def visible(directory):
            marker = directory / "visibility.txt"
            marker.write_text("MAD4B_FIXTURE_VISIBLE", encoding="utf-8")
            try:
                result = build.command(
                    [php_bin, "-r", "if (!is_file($argv[1])) exit(3); echo file_get_contents($argv[1]);",
                     str(marker)], root, 10)
                if result.returncode == 0 and result.stdout == "MAD4B_FIXTURE_VISIBLE":
                    return True
                if result.returncode == 3 and marker.is_file():
                    return False
                raise RuntimeError("FIXTURE_INTERPRETER_PROBE_FAILED")
            finally:
                marker.unlink()

        with module.FixtureManager(root, probe=visible) as fixture:
            # Caller has already verified archive membership, types and bytes.
            with zipfile.ZipFile(zip_path) as z:
                z.extractall(fixture.root)
            stage = fixture.root / "mad4b-site-control-plane"
            result = build.command([php_bin, "-r", PHP_VERIFIER, str(stage)], root, 120)
            if result.returncode != 0:
                return "FAIL"
            return "PASS" if result.stdout.strip() in (
                "PACKAGED_RUNTIME_INTEGRITY_PASS", r"PACKAGED_RUNTIME_INTEGRITY_PASS\n"
            ) else "FAIL"
    except (OSError, ValueError, RuntimeError, ImportError, subprocess.TimeoutExpired, zipfile.BadZipFile):
        return "BLOCKED"


def status_from_checks(rows: list[dict]) -> str:
    values = [row["state"] for row in rows]
    if any(value == "FAIL" for value in values):
        return "FAIL"
    if any(value != "PASS" for value in values) or not values:
        return "BLOCKED"
    return "PASS"


def php74_syntax(root: Path, php74: str | None) -> dict:
    """Execute the existing required compatibility gate, never infer PASS."""
    out = {"result": "BLOCKED", "files_checked": 0, "failures": [],
           "native_php_version": "unavailable"}
    binary = shutil.which(php74) if php74 else None
    if not binary:
        return out
    try:
        v = build.command([binary, "-r", "echo PHP_MAJOR_VERSION,'.',PHP_MINOR_VERSION;"],
                          root, 15)
        out["native_php_version"] = v.stdout.strip() if v.returncode == 0 else "unavailable"
    except (OSError, subprocess.TimeoutExpired):
        return out
    if out["native_php_version"] != "7.4":
        return out
    lint = []
    for item in sorted((root / build.PLUGIN).rglob("*.php")):
        state = "BLOCKED" if item.is_symlink() or not item.is_file() else check_command(
            [binary, "-l", str(item)], root, 30)
        lint.append({"name": str(item.relative_to(root)), "state": state})
    out.update(result=status_from_checks(lint), files_checked=len(lint),
               failures=[r["name"] for r in lint if r["state"] != "PASS"][:20])
    return out


# Exact original G9 workflow matrix, not caller-supplied commands.
G9_RUNTIME_IMAGES = {
    "7.4": "sha256:620a6b9f4d4feef2210026172570465e9d0c1de79766418d3affd09190a7fda5",
    "8.3": build.PHP_COMPAT_IMAGE,
}
G9_RUNTIME_TESTS = (
    ("g9-resilience-gates-runtime.php",),
    ("g9-resilience-state-runtime.php",),
    ("g9-fleet-rollout-runtime.php",),
    ("g9-boot-runtime.php",),
    ("g9-ability-collision-runtime.php",),
    ("g9-partial-ability-registration-runtime.php",),
    ("g9-partial-ability-registration-runtime.php", "null"),
    ("g9-partial-ability-registration-runtime.php", "pretend"),
)


def g9_runtime_matrix(root: Path, source: str, archive_sha: str) -> dict:
    """Run the original runtime fixtures in pinned, disposable PHP runners."""
    report = {"contract": "mad4b.g9-runtime-matrix-observation.v1",
              "source_commit_sha": source, "archive_sha256": archive_sha,
              "checks": [], "source_clean": False, "all_checks_pass": False,
              "state": "BLOCKED", "historical_delivery_gate_changed": False,
              "release_certified": False, "authorizing": False}
    try:
        build.source_identity(root, source)
        plugin = root / build.PLUGIN
        build.require(plugin.is_dir() and plugin.resolve() == plugin and "," not in str(plugin),
                      "g9_runtime_source_invalid")
        binary = shutil.which("docker")
        for version, image in G9_RUNTIME_IMAGES.items():
            prefix = [binary, "run", "--rm", "--pull=never", "--network=none",
                      "--read-only", "--cap-drop=ALL", "--security-opt=no-new-privileges",
                      "--user=65534:65534", "--pids-limit=32", "--memory=192m",
                      "--cpus=0.75", "--tmpfs", "/tmp:rw,nosuid,nodev",
                      "--mount", f"type=bind,source={plugin},target=/plugin,readonly",
                      "--workdir", "/plugin", "--entrypoint", "php", image]
            available = False
            if binary:
                try:
                    probe = build.command(prefix + ["-r", "echo PHP_MAJOR_VERSION,'.',PHP_MINOR_VERSION;"], root, 30)
                    available = probe.returncode == 0 and probe.stdout.strip() == version
                except (OSError, subprocess.TimeoutExpired):
                    pass
            for args in G9_RUNTIME_TESTS:
                fixture = plugin / "tests" / args[0]
                row = {"php_version": version, "image": image, "test": list(args),
                       "state": "BLOCKED", "exit_code": None}
                if available and fixture.is_file() and fixture.resolve() == fixture:
                    try:
                        p = build.command(prefix + ["tests/" + args[0], *args[1:]], root, 30)
                        row.update(exit_code=p.returncode,
                                   state="PASS" if p.returncode == 0 else "FAIL",
                                   stdout=p.stdout[-4000:], stderr=p.stderr[-4000:])
                    except (OSError, subprocess.TimeoutExpired):
                        pass
                report["checks"].append(row)
        build.source_identity(root, source)
        report["source_clean"] = True
        report["state"] = status_from_checks(report["checks"])
        report["all_checks_pass"] = report["state"] == "PASS"
    except (build.BuildBlocked, OSError, ValueError, subprocess.SubprocessError) as exc:
        report["blocker"] = str(exc)
    return report


def build_evidence_reuse_review(root: Path, source: str, archive: Path, receipt: dict) -> dict:
    """Recognize exact local build observations, not independently trusted results.

    Only the adjacent original report for this archive is considered. Never
    skip mandatory tests, infer transitive dependencies, or reuse a signature.
    """
    result = {"contract": "mad4b.local-build-evidence-reuse-review.v1",
              "source_commit_sha": source, "archive_sha256": build.sha(archive),
              "state": "PRIOR_BUILD_REPORT_UNAVAILABLE", "matching_local_checks": [],
              "mandatory_gate_reuse_authorized": False, "external_runner_trust_verified": False,
              "authorizing": False}
    path = archive.parent / "STANDALONE-BUILD-REPORT.json"
    try:
        if not path.is_file() or path.is_symlink() or not 0 < path.stat().st_size <= 65536:
            return result
        raw = path.read_bytes()
        report = json.loads(raw)
        keys = ("source_commit_sha", "archive_sha256", "build_fingerprint", "package_manifest_digest")
        if (not isinstance(report, dict) or report.get("contract") != build.CONTRACT
                or report.get("profile") != "local-checks"
                or report.get("build_state") != "BUILT_UNVERIFIED"
                or report.get("zip_filename") != archive.name
                or report.get("archive_bytes") != archive.stat().st_size
                or report.get("source_commit_sha") != source
                or report.get("archive_sha256") != result["archive_sha256"]
                or any(report.get(k) != receipt.get(k) for k in keys)
                or any(report.get(k) is not False for k in
                       ("github_ci_certified", "staging_certified", "production_authorized", "publish_authorized"))):
            result["state"] = "PRIOR_BUILD_IDENTITY_MISMATCH"
            return result
        tests = report.get("tests", {})
        syntax = report.get("php83_syntax_gate", {})
        env = syntax.get("execution_environment", {})
        expected = {"php83_tree_syntax", *build.TESTS}
        checks = tests.get("checks", [])
        if (not isinstance(checks, list) or not all(isinstance(c, dict) for c in checks)
                or len(checks) != len(expected) or {c.get("gate") for c in checks} != expected
                or tests.get("local_tests_passed") is not True
                or any(tests.get(k) is not False for k in
                       ("release_certified", "staging_certified", "external_runner_trust_verified"))
                or any(c.get("state") != "PASS" for c in checks)
                or syntax.get("state") != "PASS" or syntax.get("complete_lint") is not True
                or syntax.get("php_version") != "8.3"
                or type(syntax.get("files_checked")) is not int
                or syntax["files_checked"] != sum(1 for _ in (root / build.PLUGIN).rglob("*.php"))
                or env.get("mode") != "isolated_readonly_source" or env.get("image") != build.PHP_COMPAT_IMAGE
                or env.get("source_mount_readonly") is not True or env.get("network_disabled") is not True
                or env.get("source_path") != build.PLUGIN.as_posix()
                or next(c for c in checks if c["gate"] == "php83_tree_syntax") !=
                   dict(syntax, gate="php83_tree_syntax")):
            result["state"] = "PRIOR_BUILD_CHECK_COVERAGE_UNVERIFIED"
            return result
        result.update(state="EXACT_LOCAL_BUILD_OBSERVATIONS_MATCHED",
                      report_sha256=hashlib.sha256(raw).hexdigest(),
                      matching_local_checks=sorted(expected),
                      php83_files_checked=syntax["files_checked"],
                      runner_image=env["image"])
    except (OSError, ValueError, KeyError, TypeError, AttributeError):
        result["state"] = "PRIOR_BUILD_REPORT_INVALID"
    return result


def cross_head_build_review(root: Path, source: str, target: str, prior: dict) -> dict:
    """Compare the complete isolated build/test source scope across Git heads.

    This is an observation about historical local checks, not a target build
    or acceptance receipt. A new archive and all mandatory gates remain due.
    """
    result = {"contract": "mad4b.cross-head-local-build-evidence-review.v1",
              "previous_source_commit": source, "target_source_commit": target,
              "state": "PRIOR_EVIDENCE_UNAVAILABLE", "matching_local_checks": [],
              "mandatory_gate_reuse_authorized": False,
              "target_archive_verified": False, "release_certified": False,
              "authorizing": False}
    if (prior.get("contract") != "mad4b.local-build-evidence-reuse-review.v1"
            or prior.get("source_commit_sha") != source
            or prior.get("state") != "EXACT_LOCAL_BUILD_OBSERVATIONS_MATCHED"
            or prior.get("authorizing") is not False
            or prior.get("mandatory_gate_reuse_authorized") is not False):
        return result
    try:
        from g9_incremental_review import git
        if not all(isinstance(x, str) and build.SHA40.fullmatch(x) for x in (source, target)):
            raise ValueError("EXACT_HEAD_REQUIRED")
        build.source_identity(root, source)
        from mad4b_local_release_router import compare_release_source_scope, RouteBlocked
        try:
            rows = compare_release_source_scope(root, source, target, read_git=git)
        except RouteBlocked as exc:
            raise ValueError("SOURCE_SCOPE_COMPARISON_UNAVAILABLE") from exc
        build.source_identity(root, source)
        result["scopes"] = rows
        result["prior_report_sha256"] = prior["report_sha256"]
        result["runner_image"] = prior["runner_image"]
        if all(row["unchanged"] for row in rows):
            result.update(state="UNCHANGED_LOCAL_BUILD_SCOPE",
                          matching_local_checks=prior["matching_local_checks"])
        else:
            result["state"] = "CHANGED_BUILD_SCOPE_RETEST_REQUIRED"
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError, build.BuildBlocked):
        result["state"] = "CROSS_HEAD_OBSERVATION_UNAVAILABLE"
    return result


def evidence(root: Path, source: str, zip_path: Path, receipt_path: Path,
             php: str, php74: str | None = None) -> tuple[dict, dict]:
    results = {name: "BLOCKED" for name in GATES}
    notes: dict[str, object] = {"contract": CONTRACT, "source_commit_sha": source,
        "archive_sha256": "", "trusted_signer_verified": False,
        "github_ci_certified": False, "staging_certified": False,
        "production_authorized": False, "external_owner_review_required": True,
        "checks": []}
    try:
        build.source_identity(root, source)
    except build.BuildBlocked as exc:
        notes["blocker"] = str(exc)
        return results, notes
    try:
        receipt = json.loads(receipt_path.read_text(encoding="utf-8"))
        build.verify_zip(zip_path, receipt, source)
        build.require(zip_path.stat().st_size <= build.MAX_STAGING_PACKAGE_BYTES,
                      "package_exceeds_staging_upload_limit")
        results["canonical_package_receipt"] = "PASS"
        notes["archive_sha256"] = build.sha(zip_path)
        notes["build_fingerprint"] = receipt["build_fingerprint"]
        notes["package_manifest_digest"] = receipt["package_manifest_digest"]
        try:
            notes["git_package_byte_review"] = build.verify_git_package_bytes(root, zip_path, source)
        except build.BuildBlocked as exc:
            if str(exc).startswith(("git_package_blob_mismatch:", "git_package_membership_mismatch",
                                    "git_package_duplicate_member")):
                results["exact_source_verification"] = "FAIL"
            raise
        results["exact_source_verification"] = "PASS"
        notes["local_build_evidence_reuse_review"] = build_evidence_reuse_review(root, source, zip_path, receipt)
    except (build.BuildBlocked, ValueError, KeyError, OSError, zipfile.BadZipFile) as exc:
        notes["blocker"] = type(exc).__name__ if not isinstance(exc, build.BuildBlocked) else str(exc)
        return results, notes

    # The Python contract gate is independent of the PHP runner. Preserve
    # an observed contract failure even when PHP is missing or incompatible.
    g9 = root / build.PLUGIN / "tests/g9-delivery-contract.py"
    checks = [{"name": "g9-delivery-contract.py",
               "state": check_command([sys.executable, "-B", str(g9)], root, 180)
               if g9.is_file() else "BLOCKED"}]
    notes["checks"] = checks
    if checks[0]["state"] == "FAIL":
        results["g9_delivery_contract"] = "FAIL"
    # Observe all historical delivery families regardless of the G9 verdict.
    # The observation never substitutes for a mandatory gate.
    try:
        from g9_incremental_review import family_review
        history = family_review(root, source)
        notes["historical_delivery_review"] = history
        notes["g9_incremental_review"] = history["families"]["g9"]
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError):
        notes["historical_delivery_review"] = {"state": "OBSERVATION_UNAVAILABLE",
                                                "authorizing": False}


    # Run the G9 matrix on every exact-package evidence invocation, even
    # if the independent historical source gate failed or native PHP is absent.
    matrix = g9_runtime_matrix(root, source, notes["archive_sha256"])
    notes["g9_runtime_matrix"] = matrix
    if matrix["state"] == "FAIL":
        results["g9_delivery_contract"] = "FAIL"
    if not matrix["source_clean"]:
        results["exact_source_verification"] = "BLOCKED"
        notes["blocker"] = "g9_runtime_source_not_reverified"
        return results, notes

    notes["php74_syntax"] = php74_syntax(root, php74)
    results["php74_tree_syntax"] = notes["php74_syntax"]["result"]

    php_bin = shutil.which(php)
    if not php_bin:
        notes["blocker"] = "native_php_missing"
        return results, notes
    try:
        version = build.command([php_bin, "-r", "echo PHP_MAJOR_VERSION,'.',PHP_MINOR_VERSION;"],
                                root, 15)
        version_str = version.stdout.strip() if version.returncode == 0 else ""
    except (OSError, subprocess.TimeoutExpired):
        version_str = ""
    notes["native_php_version"] = version_str or "unavailable"
    if version_str != "8.3":
        notes["blocker"] = "native_php83_required"
        return results, notes

    lint = []
    for item in sorted((root / build.PLUGIN).rglob("*.php")):
        lint.append({"name": str(item.relative_to(root)),
                     "state": check_command([php_bin, "-l", str(item)], root, 30)})
    results["php83_tree_syntax"] = status_from_checks(lint)
    notes["php83_syntax"] = {"files_checked": len(lint),
                            "result": results["php83_tree_syntax"],
                            "failures": [row["name"] for row in lint if row["state"] != "PASS"][:20]}

    # Named native fixtures must actually execute; their mere presence is not evidence.
    for filename in build.TESTS:
        fixture = root / build.PLUGIN / "tests" / filename
        checks.append({"name": filename,
                       "state": check_command([php_bin, str(fixture)], root, 180)
                       if fixture.is_file() else "BLOCKED"})
    notes["checks"] = checks
    results["g9_delivery_contract"] = status_from_checks(checks + [{"state": matrix["state"]}])

    if results["canonical_package_receipt"] == "PASS":
        results["isolated_zip_runtime_integrity"] = isolated_zip_runtime_integrity(root, zip_path, php_bin)

    try:
        build.source_identity(root, source)
    except build.BuildBlocked:
        results["exact_source_verification"] = "FAIL"
    notes["all_six_gates_pass"] = all(v == "PASS" for v in results.values())
    notes["gate_results"] = results
    notes["authorizing"] = False
    return results, notes


def qualification(results: dict, notes: dict) -> dict:
    """Automatic technical review of the original six gates, not a signature.

    Called only on the current evidence run. A failed or unknown gate cannot
    be waived; existing independent release and target admission are unchanged.
    """
    exact = (isinstance(results, dict) and set(results) == set(GATES)
             and all(v in ("PASS", "FAIL", "BLOCKED") for v in results.values()))
    identity = (notes.get("contract") == CONTRACT
                and isinstance(notes.get("source_commit_sha"), str)
                and build.SHA40.fullmatch(notes["source_commit_sha"]) is not None
                and all(isinstance(notes.get(k), str) and len(notes[k]) == 64
                        and all(c in "0123456789abcdef" for c in notes[k])
                        for k in ("archive_sha256", "build_fingerprint", "package_manifest_digest"))
                and all(notes.get(k) is False for k in ("trusted_signer_verified",
                    "github_ci_certified", "staging_certified", "production_authorized", "authorizing")))
    failed = sorted(k for k in GATES if results.get(k) == "FAIL")
    pending = sorted(k for k in GATES if results.get(k) != "PASS")
    passed = exact and identity and not pending
    return {"contract": "mad4b.automatic-technical-release-review.v1",
            "mode": "automatic_technical_review", "deployment_mode": "on_demand",
            "source_commit_sha": notes.get("source_commit_sha"),
            "archive_sha256": notes.get("archive_sha256"),
            "state": ("TECHNICALLY_VALIDATED" if passed else
                      "TECHNICAL_VALIDATION_FAILED" if failed else "TECHNICAL_VALIDATION_PENDING"),
            "required_gate_count": len(GATES), "passed_gate_count": sum(results.get(k) == "PASS" for k in GATES),
            "failed_gates": failed, "pending_gates": pending,
            "exact_gate_contract_verified": exact, "artifact_identity_present": identity,
            "eligible_for_independent_release_review": bool(passed),
            "release_certified": False, "deployment_authorized": False,
            "automatic_deployment": False, "authorizing": False}


def selected_event_binding(event, source, archive, *, read_selection=None, read_artifact=None):
    """Bind an explicitly invoked evidence run to the original selection.

    Observational only. The event cannot register an artifact or grant access.
    """
    from mad4b_local_release_router import selected_source_status, artifact_review, RouteBlocked
    selection_reader = read_selection or selected_source_status
    artifact_reader = read_artifact or artifact_review
    build.require(isinstance(event, dict) and
        event.get("contract") == "mad4b.selected-source-qualification-event.v1" and
        event.get("state") == "EXACT_PACKAGE_QUALIFICATION_REQUIRED" and
        event.get("original_evidence_engine") == "mad4b_standalone_evidence" and
        event.get("observation_only") is True and
        all(event.get(k) is False for k in ("authorizing", "execution_dispatched",
            "mandatory_gate_reuse_authorized", "release_certified")), "qualification_event_not_ready")
    archive_sha = build.sha(archive)
    identity = {k: event.get(k) for k in ("request_sha", "source_commit", "archive_sha256")}
    raw = (json.dumps(identity, sort_keys=True, ensure_ascii=False, separators=(",", ":")) + "\n").encode()
    build.require(event.get("event_key") == hashlib.sha256(raw).hexdigest() and
        identity["source_commit"] == source and identity["archive_sha256"] == archive_sha,
        "qualification_event_identity_mismatch")
    try:
        selection = selection_reader()
        artifact = artifact_reader(source)
    except (RouteBlocked, OSError, ValueError, KeyError, subprocess.SubprocessError) as exc:
        raise build.BuildBlocked("original_selection_or_artifact_unavailable") from exc
    build.require(selection.get("contract") == "mad4b.selected-control-plane-source-status.v1" and
        selection.get("source_commit_sha") == source and
        selection.get("source_generation") == identity["request_sha"] and
        selection.get("observation_only") is True and selection.get("authorizing") is False and
        selection.get("write_authorized") is False and selection.get("release_certified") is False and
        artifact.get("contract") == "mad4b.selected-release-artifact-review.v1" and
        artifact.get("state") == "VERIFIED_UNSIGNED_BUILD" and artifact.get("selected_commit") == source and
        artifact.get("artifact_sha256") == archive_sha and artifact.get("observation_only") is True and
        all(artifact.get(k) is False for k in ("authorizing", "write_authorized",
            "release_certified", "eligible_to_install_on_site")), "original_selection_or_artifact_mismatch")
    return {"event_key": event["event_key"], "source_commit": source, "archive_sha256": archive_sha,
            "source_generation": selection["source_generation"], "selected_ref": selection["selected_ref"],
            "original_exact_artifact_verified": True, "authorizing": False}


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--repo-root", required=True, type=Path)
    ap.add_argument("--expected-head", required=True)
    ap.add_argument("--zip", required=True, type=Path)
    ap.add_argument("--receipt", required=True, type=Path)
    ap.add_argument("--output-dir", required=True, type=Path)
    ap.add_argument("--php", default="php")
    ap.add_argument("--qualification-event", type=Path, help="Bind this local evidence run to an original ready selection event")
    ap.add_argument("--compare-head", help="Optional exact descendant Git commit for non-authorizing historical build comparison")
    ap.add_argument("--php74", help="Explicit PHP 7.4 CLI for the required compatibility gate")
    args = ap.parse_args()
    root = args.repo_root.resolve(strict=True)
    output = args.output_dir
    if output.is_symlink() or output.resolve().is_relative_to(root):
        raise SystemExit("BLOCKED: unsafe evidence output location")
    try:
        build.require(build.SHA40.fullmatch(args.expected_head) is not None,
                      "invalid_exact_head")
        event = binding = None
        if args.qualification_event is not None:
            event_path = args.qualification_event
            build.require(event_path.is_file() and not event_path.is_symlink() and
                          event_path.stat().st_size <= 65536, "qualification_event_file_invalid")
            event = json.loads(event_path.read_text(encoding="utf-8"))
            binding = selected_event_binding(event, args.expected_head, args.zip)
        results, notes = evidence(root, args.expected_head,
                                  args.zip.resolve(strict=True), args.receipt.resolve(strict=True),
                                  args.php, args.php74)
        if event is not None:
            build.require(selected_event_binding(event, args.expected_head, args.zip) == binding,
                          "selected_event_changed_during_evidence")
            notes["selected_event_binding"] = binding
    except (build.BuildBlocked, OSError, ValueError, KeyError, TypeError) as exc:
        raise SystemExit("BLOCKED: " + str(exc)) from exc
    output.mkdir(parents=True, exist_ok=True)
    notes["authorizing"] = False
    notes["evidence_state"] = "OBSERVED_NOT_SIGNED"
    if args.compare_head is not None:
        notes["cross_head_build_review"] = cross_head_build_review(root, args.expected_head, args.compare_head,
            notes.get("local_build_evidence_reuse_review", {}))
    notes["technical_release_review"] = qualification(results, notes)
    notes["all_six_gates_pass"] = all(v == "PASS" for v in results.values())
    notes["gate_results"] = dict(results)
    # The existing offline publisher consumes the six exact keys and a separate
    # source-bound evidence bundle. Neither file is a trusted signer signature.
    matrix = notes.get("g9_runtime_matrix", {
        "contract": "mad4b.g9-runtime-matrix-observation.v1",
        "source_commit_sha": args.expected_head, "state": "BLOCKED", "checks": [],
        "all_checks_pass": False, "historical_delivery_gate_changed": False,
        "release_certified": False, "authorizing": False})
    (output / "g9-runtime-matrix-observation.json").write_text(
        json.dumps(matrix, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    (output / "GATE-RESULTS.json").write_text(
        json.dumps(results, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    (output / "NATIVE-TEST-EVIDENCE-BUNDLE.json").write_text(
        json.dumps(notes, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"gate_results": results, "evidence": notes["evidence_state"],
                      "technical_release_review": notes["technical_release_review"],
                      "eligible_for_independent_owner_review": notes["technical_release_review"]["eligible_for_independent_release_review"],
                      "staging_certified": False}, sort_keys=True))
    return 0 if notes["technical_release_review"]["eligible_for_independent_release_review"] else 2


if __name__ == "__main__":
    raise SystemExit(main())
