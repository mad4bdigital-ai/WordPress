#!/usr/bin/env python3
"""Check or explicitly refresh repository-only delivery fingerprints; never acceptance."""
from __future__ import annotations

import argparse
import hashlib
import importlib.util
import json
from pathlib import Path, PurePosixPath

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
EXTENSION = HERE.relative_to(REPO)
GROUPS = ("code_paths", "test_paths", "spec_paths", "workflow_paths", "evidence_integrity")
PREFIXES = (
    "wp-content/plugins/mad4b-site-control-plane/",
    "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/",
    ".github/workflows/",
)

_RUN_CACHE: dict[str, dict] | None = None


def source_bytes(repo: Path, path: str, manifest_path: str) -> bytes:
    if not isinstance(path, str) or not path:
        raise ValueError("delivery_binding_path_invalid")
    relative = PurePosixPath(path)
    if (relative.is_absolute() or ".." in relative.parts
            or str(relative) != path or not path.startswith(PREFIXES)
            or path == manifest_path or path.endswith("-delivery.json")):
        raise ValueError("delivery_binding_path_outside_scope_or_cyclic:" + path)
    source = repo / path
    if (source.is_symlink() or not source.is_file()
            or not source.resolve().is_relative_to(repo.resolve())):
        raise ValueError("delivery_binding_source_unavailable:" + path)
    return source.read_bytes()


def reviewed_archival_successor(repo: Path, path: str, recorded_sha: object,
                                recorded_bytes: object, current: bytes) -> bool:
    """Accept historic delivery evidence only through the original source verifier.

    No matching archive hash is replaced. Temporary repos have no authority to
    make old source evidence appear current, and modified bytes always deny.
    """
    if repo.resolve() != REPO.resolve():
        return False
    try:
        source = repo / path
        if source.read_bytes() != current:
            return False
        validator = HERE / "validate.py"
        if validator.is_symlink() or not validator.is_file():
            return False
        module = _RUN_CACHE["validator"].get(str(validator)) if _RUN_CACHE is not None else None
        if module is None:
            spec = importlib.util.spec_from_file_location("feature007_delivery_validator", validator)
            if spec is None or spec.loader is None:
                return False
            module = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(module)
            if _RUN_CACHE is not None:
                _RUN_CACHE["validator"][str(validator)] = module
        return module.matches_immutable_delivery_source(
            repo, path, recorded_sha, recorded_bytes
        )
    except (OSError, ValueError, TypeError, ImportError, AttributeError):
        return False



def reviewed_ci_successor(repo: Path, path: str, historic_sha: object,
                          historic_bytes: object, current: bytes) -> bool:
    """Verify immutable archive against an ancestor and exact CI-only source review.

    HEAD is discovered by Git; historic evidence and its ancestor remain fixed.
    A missing review, modified working tree, missing regression, or synthetic
    repository always fails closed. No owner or runtime authority is inferred.
    """
    if repo.resolve() != REPO.resolve() or not isinstance(historic_sha, str):
        return False
    if historic_bytes is not None and (
            type(historic_bytes) is not int or historic_bytes < 0):
        return False
    # G9's two immutable archived CI sources have a separate exact-source
    # reviewer. The test was archived from the PR base, not the older
    # Feature 007 runtime fixture snapshot. Other paths remain unchanged.
    if path in (
        ".github/workflows/feature-007-spec-ci.yml",
        "wp-content/plugins/mad4b-site-control-plane/tests/g9-delivery-contract.py",
    ):
        proof = repo / "tools/feature007_g9_reviewed_workflow.py"
        if not proof.is_file() or proof.is_symlink():
            return False
        spec = importlib.util.spec_from_file_location("feature007_g9_source_proof", proof)
        if spec is None or spec.loader is None:
            return False
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        if module.admitted(repo, path, historic_sha, historic_bytes, current):
            return True
    import subprocess
    try:
        blob_key = (str(repo.resolve()), path)
        blob = _RUN_CACHE["git_blob"].get(blob_key) if _RUN_CACHE is not None else None
        if blob is None:
            blob = subprocess.check_output(
                ["git", "rev-parse", "HEAD:" + path], cwd=repo,
                stderr=subprocess.DEVNULL, timeout=8).decode().strip()
            if _RUN_CACHE is not None:
                _RUN_CACHE["git_blob"][blob_key] = blob
        identity = hashlib.sha1(
            b"blob " + str(len(current)).encode() + bytes([0]) + current
        ).hexdigest()
        if blob != identity:
            return False
        # These are immutable archive checkpoints, not moving CI HEAD pins.
        ancestors = ("12199d0e8588dcc89d9e35fd8bac98ad6a1cc18f",
                     "68ce3a12bf1bcc476c7ca8ab58c696a7cdadb504")
        # G6 bootstrap and UI source entries are archived at this exact
        # 0.4.217 commit; require the manifest SHA to match the path bytes.
        if path in (
                "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php",
                "wp-content/plugins/mad4b-site-control-plane/MAD4B-RUNTIME-BUILD.txt",
                "wp-content/plugins/mad4b-site-control-plane/README.md"):
            ancestors += ("307281911258139e1280c36ef86974152cc6f355",)
        archive_verified = False
        for ancestor in ancestors:
            show_key = (str(repo.resolve()), ancestor, path)
            cached_old = _RUN_CACHE["git_show"].get(show_key) if _RUN_CACHE is not None else None
            if cached_old is None:
                old = subprocess.run(
                    ["git", "show", ancestor + ":" + path], cwd=repo,
                    stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                    timeout=8, check=False)
                cached_old = (old.returncode, old.stdout)
                if _RUN_CACHE is not None:
                    _RUN_CACHE["git_show"][show_key] = cached_old
            old_rc, old_stdout = cached_old
            if (old_rc == 0
                    and (historic_bytes is None or len(old_stdout) == historic_bytes)
                    and hashlib.sha256(old_stdout).hexdigest() == historic_sha):
                archive_verified = True
                break
        if not archive_verified:
            return False
        registry_paths = (
            "governance/production-readiness/capability-coverage.json",
            "governance/production-readiness/ci-workflow-source-reviews.json",
            "specs/007-content-intelligence-workflow-platform/extensions/"
            "competitive-experience/historical-delivery-source-reviews.json",
            "specs/007-content-intelligence-workflow-platform/extensions/"
            "competitive-experience/ci-successor-source-reviews.json",
        )
        for name in registry_paths:
            reg_key = (str(repo.resolve()), name)
            document = _RUN_CACHE["registry"].get(reg_key) if _RUN_CACHE is not None else None
            if document is None:
                document = json.loads((repo / name).read_text(encoding="utf-8"))
                if _RUN_CACHE is not None:
                    _RUN_CACHE["registry"][reg_key] = document
            workflow_registry = name.endswith("ci-workflow-source-reviews.json")
            if workflow_registry:
                if (document.get("contract") != "mad4b.ci-workflow-source-reviews.v1"
                        or document.get("authorizing") is not False
                        or document.get("production_authorized") is not False
                        or document.get("owner_attestation_provided") is not False
                        or document.get("runtime_scope_widened") is not False
                        or document.get("review_policy") !=
                        "explicit_exact_git_blob_and_fixed_CI_regression_only"):
                    return False
            if name.endswith("ci-successor-source-reviews.json"):
                if (document.get("contract") != "feature007.ci-successor-source-reviews.v1"
                        or document.get("authorizing") is not False
                        or document.get("production_authorized") is not False):
                    return False
            rows = (document.get("reviews", []) if workflow_registry else
                    document.get("reviewed_changes", document.get(
                        "reviewed_sources", [])))
            if workflow_registry and sum(
                    isinstance(row, dict) and row.get("path") == path
                    and row.get("source_blob_sha") == blob for row in rows) != 1:
                continue
            for row in rows:
                if (row.get("path") != path or row.get("source_blob_sha") != blob
                        or row.get("status") != "reviewed_for_ci_only"
                        or row.get("production_authorized") is not False
                        or row.get("live_evidence_required") is not True
                        or (workflow_registry and (
                            row.get("root_policy_authorized") is not False
                            or row.get("owner_role") !=
                            "MAD4B repository CI source reviewer (not owner authorization)"
                            or not isinstance(row.get("review_rationale"), str)
                            or not row.get("review_rationale")))
                        or (not workflow_registry and (
                            not isinstance(row.get("control_ids"), list)
                            or len(row["control_ids"]) < 2))):
                    continue
                tests = row.get("regression_tests")
                if (not isinstance(tests, list) or not tests
                        or any(not isinstance(test, str)
                               or not test.startswith((
                                   "wp-content/plugins/mad4b-site-control-plane/tests/",
                                   "tests/",
                                   "specs/007-content-intelligence-workflow-platform/"
                                   "extensions/competitive-experience/"))
                               or not (repo / test).is_file()
                               or (repo / test).is_symlink()
                               for test in tests)):
                    continue
                return True
    except (OSError, ValueError, TypeError, KeyError, subprocess.TimeoutExpired):
        return False
    return False


def refresh(repo: Path = REPO, write: bool = False) -> dict:
    documents = sorted((repo / EXTENSION).glob("*-delivery.json"))
    if not documents:
        raise ValueError("delivery_manifests_missing")
    if write and repo.resolve() == REPO.resolve():
        # The tracked G1-G9/UI manifests are archival evidence; --write is
        # intentionally limited to disposable fixture repositories.
        raise ValueError("immutable_repository_delivery_rebind_forbidden")
    global _RUN_CACHE
    previous_cache = _RUN_CACHE
    _RUN_CACHE = {"validator": {}, "git_blob": {}, "git_show": {}, "registry": {}}
    results, pending = [], []
    try:
        for manifest in documents:
            if manifest.is_symlink():
                raise ValueError("delivery_manifest_symlink_forbidden")
            relative = manifest.relative_to(repo).as_posix()
            payload = json.loads(manifest.read_text(encoding="utf-8"))
            seen, drift, count = set(), [], 0
            for group in GROUPS:
                for entry in payload.get(group, []):
                    if isinstance(entry, str):  # Legacy inventories bind through evidence_integrity.
                        continue
                    if not isinstance(entry, dict) or "sha256" not in entry:
                        raise ValueError("delivery_fingerprint_record_invalid:" + relative)
                    path = entry.get("path")
                    raw = source_bytes(repo, path, relative)
                    if path in seen:
                        raise ValueError("delivery_fingerprint_duplicate:" + path)
                    seen.add(path)
                    count += 1
                    digest = hashlib.sha256(raw).hexdigest()
                    byte_match = "bytes" not in entry or entry["bytes"] == len(raw)
                    exact = entry["sha256"] == digest and byte_match
                    if not exact and not (
                        reviewed_archival_successor(
                            repo, path, entry["sha256"], entry.get("bytes"), raw
                        ) or reviewed_ci_successor(
                            repo, path, entry["sha256"], entry.get("bytes"), raw
                        )
                    ):
                        drift.append(path)
                        entry["sha256"] = digest
                        if "bytes" in entry:
                            entry["bytes"] = len(raw)
            if not count:
                raise ValueError("delivery_fingerprint_inventory_missing:" + relative)
            if write and drift:
                pending.append((manifest, json.dumps(payload, indent=2) + "\n"))
            results.append({"manifest": relative, "bindings": count, "drift_paths": drift})
    finally:
        _RUN_CACHE = previous_cache
    # Complete admission for every document before any source file is changed.
    # A malformed later inventory must not partially rebind earlier manifests.
    for manifest, content in pending:
        manifest.write_text(content, encoding="utf-8")
    return {"contract": "mad4b.competitive-delivery-fingerprints.v1",
            "mode": "explicit_write" if write else "read_only_check",
            "authorizing": False, "runtime_certification_inferred": False,
            "manifest_count": len(results), "binding_count": sum(r["bindings"] for r in results),
            "drift_count": sum(len(r["drift_paths"]) for r in results), "results": results}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--write", action="store_true", help="Refresh hashes only; never task or acceptance state.")
    args = parser.parse_args()
    try:
        report = refresh(write=args.write)
    except (ValueError, OSError, KeyError, TypeError) as error:
        print("COMPETITIVE_DELIVERY_FINGERPRINTS: FAIL: " + str(error))
        return 1
    print(json.dumps(report, sort_keys=True))
    if report["drift_count"] and not args.write:
        # Surface every unreviewed successor in CI while retaining fail-closed behavior.
        for result in report["results"]:
            for path in result["drift_paths"]:
                print("::error title=Unreviewed historical source drift::"
                      + path + " is not an exact archived source or explicitly "
                      + "reviewed successor; verify Git blob, source-review "
                      + "registry, and regression evidence.")
    return 0 if args.write or report["drift_count"] == 0 else 1


if __name__ == "__main__":
    raise SystemExit(main())
