#!/usr/bin/env python3
"""Validate inert competitor evidence and the optional, non-authorizing backlog."""
from __future__ import annotations

import argparse
import hashlib
import json
import re
import runpy
import subprocess
import stat
import sys
import zipfile
from collections import Counter
from pathlib import Path, PurePosixPath

ROOT = Path(__file__).resolve().parent
REPO = ROOT.parents[3]
# Current source may succeed immutable, separately reviewed historic delivery
# evidence only through a closed-path Git-ancestry and CI source review check.
sys.path.insert(0, str(REPO / "wp-content/plugins/mad4b-site-control-plane/tests"))
from historical_source_successor import (
    is_exact_historical_delivery_successor,
    is_exact_historical_test_successor,
    is_exact_ci_history_checkout_successor,
    G6_ADMIN_SMOKE_HISTORIC_BYTES,
    G6_ADMIN_SMOKE_HISTORIC_SHA256,
)

TASK = re.compile(r"^- \[([ x])\] (T(?:39|40)\d{2}) (P[012]) (.+)$")
PHASE = re.compile(r"^## Phase (\d+)\b")
BOUNDARIES = {
    "no_production_authority", "no_breakglass_widening", "no_generic_outbound_http",
    "no_direct_content_mutation_from_signal", "no_vendor_or_business_hardcode",
    "no_documentation_only_completion", "archive_reference_only_no_install_or_execute",
    "marketing_is_not_runtime_evidence", "no_automatic_grants_or_tool_mounts",
    "capability_local_certification", "history_is_not_rollback",
    "new_scopes_require_external_consent", "no_generic_full_access_consent",
    "no_classifier_authority", "no_generated_php_execution", "no_arbitrary_symbol_invocation",
    "preserve_human_owned_changes", "signed_data_pack_non_authorizing",
    "canary_requires_existing_staging_authority",
    "no_cross_site_authority_inference", "automation_kill_switch_required",
    "signatures_do_not_equal_authority", "schema_migration_no_risk_downgrade",
    "fuzzing_disposable_only", "restore_never_replays_authority",
}
EXPECTED_PACKAGES = {
    "ai-engine": ("3.7.6", "ff14536aca8688ddf4631a87e1d33b9fdae983feab0b7c05f2d0cb524aa44ac0"),
    "royal-mcp": ("1.5.0", "ccb8528552f804849726307fe6de1e28bada0404322f79ea5bfcb41edd3b8b70"),
    "miniorange-secure-mcp-server": ("1.4.10", "baf0349514e92b59a57ee88bd5b3fd7095a6a5eec4de91a217f01cd6fee0e838"),
    "easy-mcp-ai": ("1.7.17", "0cf4ab2d7d3e6de0d297ad59df68bdd60722de50e36bc8d792b9a585399be0bb"),
}
EXPECTED_REPORTS = {
    "source-comparison-report.ar.md": "48a28f94e97ec1547d26e208d106e6991d6e39973a5fb9bb76b6f40977915114",
    "source-adaptive-operations-proposal.ar.md": "ce1ebc723b90481fbdb7b01d51335a68cf72a6d989177f703a38b03573447f69",
}

PLUGIN_PREFIX = "wp-content/plugins/mad4b-site-control-plane/"
EXTENSION_PREFIX = "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"
PROGRESS_DELIVERIES = {
    "g6": {
        "contract": "mad4b.competitive-g6-delivery.v1",
        "status": "REPOSITORY_FOUNDATION_PARTIAL_EXTERNAL_ACCEPTANCE_PENDING",
        "pr": 287, "scope_field": "scope_task_ids",
        "tasks": tuple(f"T{i}" for i in (*range(3956, 3966), *range(4016, 4021))),
        "pending_field": "external_acceptance_required",
        "workflow_paths": (".github/workflows/feature-007-spec-ci.yml",),
        "false_fields": ("authorizing", "production_authorized", "runtime_parity_claimed",
                         "provider_execution_certified", "vector_ingestion_certified",
                         "dependency_execution_certified", "live_browser_acceptance",
                         "new_grants_created", "all_task_done_claimed"),
    },
    "g8": {
        "contract": "mad4b.competitive-g8-delivery.v1",
        "status": "REPOSITORY_G8_GUARDED_FOUNDATION_EXTERNAL_ACCEPTANCE_PENDING",
        "pr": 289, "scope_field": "task_scope",
        "tasks": tuple(f"T{i}" for i in (*range(3976, 3981), *range(4071, 4091))),
        "pending_field": "remaining_acceptance",
        "workflow_paths": (".github/workflows/feature-007-spec-ci.yml",
                           ".github/workflows/feature-007-pre-staging-hybrid-audit.yml"),
        "false_fields": ("authorizing", "production_authorized", "runtime_parity_claimed",
                         "live_staging_acceptance", "live_browser_acceptance",
                         "provider_behavior_certified", "host_isolation_verified",
                         "disposable_database_acceptance_verified", "automation_rate_measured",
                         "new_grants_created", "all_task_done_claimed"),
    },
    "g9": {
        "contract": "mad4b.feature007-g9-delivery.v1",
        "status": "REPOSITORY_G9_GUARDED_FOUNDATION_EXTERNAL_ACCEPTANCE_PENDING",
        "pr": 288, "scope_field": "task_ids",
        "tasks": tuple(f"T{i}" for i in (*range(4066, 4071), *range(4091, 4096))),
        "pending_field": "remaining_acceptance",
        "workflow_paths": (".github/workflows/feature-007-spec-ci.yml",),
        "false_fields": ("authorizing", "production_authorized", "runtime_parity_claimed",
                         "live_staging_acceptance", "live_host_isolation_verified",
                         "native_fleet_rollback_dispatched", "external_effect_reconciliation_verified",
                         "post_restore_acceptance_receipt_issued", "all_task_done_claimed",
                         "new_grants_created", "source_files_include_real_execution_adapter",
                         "native_journal_linkage_provider_implemented"),
    },
}

# Each delivery must retain the source foundations for all tasks it marks partial.
# Integration helpers can be added, but one placeholder class cannot stand in for
# another slice's implementation or denial fixtures.
PROGRESS_SOURCES = {
    "g6": {
        "code_paths": tuple(PLUGIN_PREFIX + "includes/class-mad4b-scp-g6-" + stem + ".php"
                            for stem in ("contracts", "operation-compiler", "ai-workspace",
                                         "knowledge-admission", "provider-routing", "retrieval-evaluation",
                                         "acceptance", "conversation-vault", "durable-dag-evidence")),
        "test_paths": tuple(PLUGIN_PREFIX + "tests/g6-" + stem for stem in
                            ("private-preview-contract.php", "compiler-denial-runtime.php",
                             "admission-denial-runtime.php", "provider-retrieval-denials.php",
                             "delivery-integrity.py", "conversation-vault-runtime.php",
                             "durable-dag-evidence.php")),
    },
    "g8": {
        "code_paths": tuple(PLUGIN_PREFIX + "includes/class-mad4b-scp-" + stem + ".php" for stem in
                            ("g8-record", "g8-capability-convergence", "g8-supply-provenance",
                             "g8-schema-migration", "g8-compatibility-fuzz", "automation-slo",
                             "adaptive-runtime-convergence", "runtime-convergence", "operator-workspace")),
        "test_paths": tuple(PLUGIN_PREFIX + "tests/" + stem for stem in
                            ("g8-cron-guard-missing.php", "adaptive-runtime-convergence-runtime.php",
                             "g8-automation-slo-runtime.php", "g8-adaptive-automatic-handoffs.php",
                             "g8-staging-acceptance-readonly.php", "g8-extended-runtime.php",
                             "runtime-convergence-contract.py", "g8-cron-generation-guard.php",
                             "g8-mysql-cas-integration.php")),
    },
    "g9": {
        "code_paths": tuple(PLUGIN_PREFIX + "includes/class-mad4b-scp-" + stem + ".php" for stem in
                            ("resilience-context", "resilience-anchor", "g9-resilience-gates",
                             "g9-local-reader", "g9-release-fence", "g9-fleet-rollout",
                             "g9-restore-convergence", "g9-read-surface", "g9-operational-readiness")),
        "test_paths": tuple(PLUGIN_PREFIX + "tests/g9-" + stem for stem in
                            ("resilience-gates-runtime.php", "resilience-state-runtime.php",
                             "fleet-rollout-runtime.php", "security-source-contract.py", "boot-runtime.php",
                             "delivery-contract.py", "ability-collision-runtime.php",
                             "partial-ability-registration-runtime.php")),
    },
}


def digest(raw: bytes) -> str:
    return hashlib.sha256(raw).hexdigest()


def local_file(root: Path, relative: str) -> Path:
    path = PurePosixPath(relative)
    if not relative or path.is_absolute() or ".." in path.parts or "\\" in relative:
        raise ValueError("unsafe_reference_path:" + relative)
    full = root / relative
    if full.is_symlink() or not full.is_file() or not full.resolve().is_relative_to(root.resolve()):
        raise ValueError("missing_or_unsafe_file:" + relative)
    return full


def inspect_archive(path: Path, expected_root: str) -> tuple[dict, dict]:
    """Read members in memory; never extract, import, include or execute vendor code."""
    raw = path.read_bytes()
    if len(raw) > 16 * 1024 * 1024:
        raise ValueError("archive_size_limit")
    files = {}
    entries = []
    total = 0
    seen = set()
    with zipfile.ZipFile(path) as archive:
        if len(archive.infolist()) > 3000:
            raise ValueError("archive_entry_limit")
        for info in archive.infolist():
            name = info.filename
            p = PurePosixPath(name)
            if (p.is_absolute() or ".." in p.parts or "\\" in name or ":" in name
                    or not p.parts or p.parts[0] != expected_root or "\x00" in name
                    or name != p.as_posix() + ("/" if info.is_dir() else "")):
                raise ValueError("unsafe_archive_path:" + name)
            folded = name.rstrip("/").casefold()
            if folded in seen:
                raise ValueError("duplicate_archive_path:" + name)
            seen.add(folded)
            if stat.S_ISLNK(info.external_attr >> 16) or info.flag_bits & 1:
                raise ValueError("symlink_or_encrypted_archive_entry:" + name)
            mode = stat.S_IFMT(info.external_attr >> 16)
            if mode not in (0, stat.S_IFREG, stat.S_IFDIR):
                raise ValueError("special_archive_entry:" + name)
            total += info.file_size
            if (info.file_size > 12 * 1024 * 1024 or total > 64 * 1024 * 1024
                    or info.file_size > max(1, info.compress_size) * 200):
                raise ValueError("archive_expansion_limit:" + name)
            if info.is_dir():
                continue
            content = archive.read(info)  # ZipFile checks the CRC.
            if len(content) != info.file_size:
                raise ValueError("archive_member_size_mismatch:" + name)
            files[name] = content
            entries.append({"path": name, "bytes": len(content), "sha256": digest(content)})
    return {"bytes": len(raw), "sha256": digest(raw), "file_count": len(entries),
            "uncompressed_bytes": total, "entries": sorted(entries, key=lambda x: x["path"])}, files


def load(root: Path, relative: str) -> dict:
    return json.loads(local_file(root, relative).read_text(encoding="utf-8"))


def build_ledger(root: Path = ROOT) -> dict:
    tasks_raw = local_file(root, "tasks.md").read_bytes()
    status_raw = local_file(root, "task-status.json").read_bytes()
    overrides = json.loads(status_raw).get("overrides", {})
    rows, seen, phase = [], set(), None
    for line in tasks_raw.decode("utf-8").splitlines():
        match = PHASE.match(line)
        if match:
            phase = int(match[1])
        match = TASK.match(line)
        if not match:
            continue
        checked, task_id, priority, summary = match.groups()
        if task_id in seen:
            raise ValueError("duplicate_task_id:" + task_id)
        seen.add(task_id)
        override = overrides.get(task_id, {})
        state = override.get("status", "DONE" if checked == "x" else "OPEN")
        refs = override.get("evidence_refs", [])
        if state not in {"OPEN", "PARTIAL", "DONE", "DEFERRED"} or (checked == "x") != (state == "DONE"):
            raise ValueError("task_status_checkbox_mismatch:" + task_id)
        if state != "OPEN" and (not refs or not override.get("reason")):
            raise ValueError("task_status_missing_evidence:" + task_id)
        rows.append({"task_id": task_id, "phase": phase, "priority": priority,
                     "summary": summary, "status": state, "evidence_refs": refs,
                     "reason": override.get("reason", "")})
    if set(overrides) - seen:
        raise ValueError("unknown_task_override")
    return {"contract": "mad4b.competitive-experience-task-ledger.v1",
            "source_tasks_sha256": digest(tasks_raw), "status_source_sha256": digest(status_raw),
            "authorizing": False, "release_closure_included": False, "task_count": len(rows),
            "counts": {s: sum(r["status"] == s for r in rows) for s in ("OPEN", "PARTIAL", "DONE", "DEFERRED")},
            "tasks": rows}


def matches_reviewed_g6_workflow_successor(repo: Path, path: str, raw: bytes,
                                         historic_sha: str, historic_bytes: object) -> bool:
    """Verify G6's exact historical Git blob and the later immutable G9 snapshot.

    Neither snapshot is rewritten. A future workflow edit is rejected until a
    separate reviewed successor contract is provided.
    """
    workflow = ".github/workflows/feature-007-spec-ci.yml"
    if path != workflow or repo.resolve() != REPO.resolve() or type(historic_bytes) is not int:
        return False
    try:
        g6 = json.loads((ROOT / "g6-delivery.json").read_text())
        g9 = json.loads((ROOT / "g9-delivery.json").read_text())
        old = next(r for r in g6["workflow_paths"] if r["path"] == workflow)
        newer = next(r for r in g9["evidence_integrity"] if r["path"] == workflow)
        if (old["sha256"] != historic_sha or old["bytes"] != historic_bytes
                or hashlib.sha256(raw).hexdigest() != newer["sha256"]
                or len(raw) != newer["bytes"]):
            return False
        current_blob = subprocess.check_output(
            ["git", "rev-parse", "HEAD:" + workflow], cwd=repo, text=True,
            stderr=subprocess.DEVNULL, timeout=8).strip()
        actual_blob = hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
        if actual_blob != current_blob:
            return False
        # Search the actual Git file history, not arbitrary matching loose objects.
        revisions = subprocess.check_output(
            ["git", "log", "--format=%H", "--all", "--", workflow],
            cwd=repo, text=True, stderr=subprocess.DEVNULL, timeout=12).splitlines()
        for revision in revisions:
            candidate = subprocess.check_output(
                ["git", "show", revision + ":" + workflow], cwd=repo,
                stderr=subprocess.DEVNULL, timeout=8)
            if len(candidate) == historic_bytes and hashlib.sha256(candidate).hexdigest() == historic_sha:
                return True
    except (OSError, ValueError, KeyError, TypeError, StopIteration,
            subprocess.CalledProcessError, subprocess.TimeoutExpired):
        return False
    return False


# Cache only an immutable Git witness, never a review decision. On reuse,
# independently recheck current HEAD reachability and exact archived bytes.
# The original --all search remains the fallback for any missing/stale witness.
_ARCHIVE_WITNESSES = {}


def matches_archived_git_bytes(repo: Path, path: str, raw: bytes,
                               historic_sha: str, historic_bytes: object) -> bool:
    key = (str(repo.resolve()), path, historic_sha, historic_bytes)
    witness = _ARCHIVE_WITNESSES.get(key)

    def exact(revision):
        archived = subprocess.check_output(
            ["git", "show", revision + ":" + path], cwd=repo,
            stderr=subprocess.DEVNULL, timeout=8)
        return ((historic_bytes is None or len(archived) == historic_bytes)
                and hashlib.sha256(archived).hexdigest() == historic_sha
                and archived != raw)

    if witness:
        try:
            reachable = subprocess.run(
                ["git", "merge-base", "--is-ancestor", witness, "HEAD"],
                cwd=repo, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                timeout=8, check=False).returncode == 0
            if reachable and exact(witness):
                return True
        except (OSError, subprocess.CalledProcessError, subprocess.TimeoutExpired):
            pass
        _ARCHIVE_WITNESSES.pop(key, None)
    for revision in subprocess.check_output(
        ["git", "log", "--format=%H", "--all", "--", path],
        cwd=repo, text=True, stderr=subprocess.DEVNULL, timeout=12).splitlines():
        if exact(revision):
            if len(_ARCHIVE_WITNESSES) >= 256:
                _ARCHIVE_WITNESSES.clear()
            _ARCHIVE_WITNESSES[key] = revision
            return True
    return False


def matches_reviewed_g8_runtime_successor(repo: Path, path: str, raw: bytes,
                                         historic_sha: str, historic_bytes: object) -> bool:
    """G8 archive remains immutable; only an exact reviewed current Git blob qualifies."""
    # Membership comes from immutable delivery inventories, not a growing
    # per-source allowlist. A matching exact Git review is still mandatory.
    if repo.resolve() != REPO.resolve() or (historic_bytes is not None and type(historic_bytes) is not int):
        return False
    subject = path
    try:
        manifests = sorted(ROOT.glob("*-delivery.json"))
        matching = [
            r for manifest in manifests
            for group in ("code_paths", "test_paths", "spec_paths", "workflow_paths", "evidence_integrity")
            for r in load(ROOT, manifest.name).get(group, [])
            if isinstance(r, dict) and r.get("path") == subject
            and r.get("sha256") == historic_sha and r.get("bytes") == historic_bytes
        ]
        if not matching:
            return False
        current_blob = subprocess.check_output(
            ["git", "rev-parse", "HEAD:" + subject], cwd=repo,
            text=True, stderr=subprocess.DEVNULL, timeout=8).strip()
        actual_blob = hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
        if current_blob != actual_blob:
            return False
        reviews = json.loads((repo / "governance/production-readiness/capability-coverage.json").read_text())
        archival_reviews = load(ROOT, "historical-delivery-source-reviews.json")
        # Runtime capability reviews and immutable-delivery fixture reviews have
        # distinct scopes. Neither ledger can authorize a production release.
        candidates = reviews["reviewed_changes"] + archival_reviews["reviewed_sources"]
        match = next((r for r in candidates
                      if r.get("path") == subject and r.get("source_blob_sha") == actual_blob
                      and r.get("status") == "reviewed_for_ci_only"
                      and r.get("production_authorized") is False
                      and r.get("live_evidence_required") is True
                      and len(r.get("control_ids", [])) >= 2
                      and r.get("regression_tests")
                      and all((repo / t).is_file() for t in r["regression_tests"])), None)
        if not match:
            return False
        return matches_archived_git_bytes(repo, subject, raw, historic_sha, historic_bytes)
    except (OSError, ValueError, KeyError, TypeError, StopIteration,
            subprocess.CalledProcessError, subprocess.TimeoutExpired):
        return False
    return False


def matches_reviewed_ci_delivery_successor(repo: Path, path: str, raw: bytes,
                                           historic_sha: str, historic_bytes: object) -> bool:
    """Use the same exact CI successor proof as the delivery fingerprint audit.

    Only existing G6/G9 archive records are eligible for this bridge. The
    rebinder's proof checks immutable historical bytes, exact current Git
    identity and non-authorizing reviewed source; it never writes archives.
    """
    if repo.resolve() != REPO.resolve() or type(historic_bytes) is not int:
        return False
    workflow = ".github/workflows/feature-007-spec-ci.yml"
    g9_test = PLUGIN_PREFIX + "tests/g9-delivery-contract.py"
    if path not in (workflow, g9_test):
        return False
    try:
        records = [
            r for manifest, group in (("g6-delivery.json", "workflow_paths"),
                                      ("g9-delivery.json", "evidence_integrity"))
            for r in load(ROOT, manifest).get(group, [])
            if isinstance(r, dict) and r.get("path") == path
            and r.get("sha256") == historic_sha and r.get("bytes") == historic_bytes
        ]
        if not records:
            return False
        rebinder = ROOT / "rebind-delivery.py"
        if not rebinder.is_file() or rebinder.is_symlink():
            return False
        proof = runpy.run_path(str(rebinder))["reviewed_ci_successor"]
        return proof(repo, path, historic_sha, historic_bytes, raw)
    except (OSError, ValueError, TypeError, KeyError, ImportError, AttributeError,
            subprocess.CalledProcessError, subprocess.TimeoutExpired):
        return False


def matches_immutable_delivery_source(repo: Path, path: str, digest_sha: object,
                                      recorded_bytes: object = None) -> bool:
    """Accept exact bytes or a *closed-path*, historical+reviewed successor.

    Historical manifests are authoritative and never re-signed. All other
    sources remain strict-current-byte checks; synthetic repos get no escape.
    """
    # Release-marker and README successors require exact Git-bound source reviews;
    # the immutable UI archive is never rewritten for a version-only release.
    if (not isinstance(path, str) or not isinstance(digest_sha, str)
            or (recorded_bytes is not None and type(recorded_bytes) is not int)):
        return False
    try:
        source = repo / path
        if (source.is_symlink() or not source.is_file()
                or not source.resolve().is_relative_to(repo.resolve())):
            return False
        raw = source.read_bytes()
    except (OSError, ValueError):
        return False
    if len(raw) < 20:
        return False
    if (digest(raw) == digest_sha
            and (recorded_bytes is None or type(recorded_bytes) is int
                 and recorded_bytes == len(raw))):
        return True
    if repo.resolve() != REPO.resolve():
        return False
    if matches_reviewed_ci_delivery_successor(repo, path, raw, digest_sha, recorded_bytes):
        return True
    if matches_reviewed_g8_runtime_successor(repo, path, raw, digest_sha, recorded_bytes):
        return True
    if matches_reviewed_g6_workflow_successor(repo, path, raw, digest_sha, recorded_bytes):
        return True
    if is_exact_historical_delivery_successor(repo, path, raw, digest_sha, recorded_bytes):
        return True
    admin = "wp-content/plugins/mad4b-site-control-plane/tests/admin-pages-wordpress.php"
    if (path == admin and digest_sha == G6_ADMIN_SMOKE_HISTORIC_SHA256
            and (recorded_bytes is None or recorded_bytes == G6_ADMIN_SMOKE_HISTORIC_BYTES)):
        return is_exact_historical_test_successor(
            repo, path, raw, digest_sha, G6_ADMIN_SMOKE_HISTORIC_BYTES
        )
    return is_exact_historical_test_successor(
        repo, path, raw, digest_sha, recorded_bytes
    ) or is_exact_ci_history_checkout_successor(
        repo, path, raw, digest_sha, recorded_bytes
    )


def validate_progress_delivery(group: str, root: Path, repo: Path, ledger: dict) -> None:
    """Bind partial repository work to real sources without promoting acceptance."""
    rules = PROGRESS_DELIVERIES[group]
    delivery = load(root, group + "-delivery.json")
    expected_tasks = set(rules["tasks"])

    def exact_tasks(key):
        values = delivery.get(key)
        return (isinstance(values, list) and all(isinstance(value, str) for value in values)
                and len(values) == len(expected_tasks) and set(values) == expected_tasks)

    pending = delivery.get(rules["pending_field"])
    if (delivery.get("contract") != rules["contract"] or delivery.get("status") != rules["status"]
            or delivery.get("implementation_pr") != rules["pr"] or delivery.get("integration_pr") != 258
            or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
            or not exact_tasks(rules["scope_field"]) or not exact_tasks("partial_task_ids")
            or any(delivery.get(key) is not False for key in rules["false_fields"])
            or not isinstance(pending, list) or not pending
            or any(not isinstance(value, str) or not value.strip() for value in pending)
            or (group == "g9" and delivery.get("task_status") != "PARTIAL")):
        raise ValueError(group + "_delivery_boundary_or_progress_invalid")

    declared, records, inventory = set(), [], {}
    prefixes = {"code_paths": PLUGIN_PREFIX + "includes/", "test_paths": PLUGIN_PREFIX + "tests/",
                "spec_paths": EXTENSION_PREFIX, "workflow_paths": ".github/workflows/"}
    for name in ("code_paths", "test_paths", "spec_paths") + (() if group == "g9" else ("workflow_paths",)):
        items = delivery.get(name)
        if not isinstance(items, list) or not items:
            raise ValueError(group + "_delivery_requires_code_tests_and_spec")
        inventory[name] = set()
        for item in items:
            path = item if group == "g9" else item.get("path") if isinstance(item, dict) else None
            if (not isinstance(path, str) or not path or "\\" in path
                    or PurePosixPath(path).as_posix() != path or ".." in PurePosixPath(path).parts
                    or not (path.startswith(prefixes[name])
                            or name == "code_paths" and path == PLUGIN_PREFIX + "mad4b-site-control-plane.php")):
                raise ValueError(group + "_delivery_path_outside_scope:" + name)
            if path in declared:
                raise ValueError(group + "_delivery_duplicate_evidence_path")
            declared.add(path)
            inventory[name].add(path)
            if group != "g9":
                records.append(item)
    if any(not set(paths) <= inventory[name] for name, paths in PROGRESS_SOURCES[group].items()):
        raise ValueError(group + "_delivery_source_slice_missing")
    if (not any(path.startswith(PLUGIN_PREFIX + "includes/class-mad4b-scp-" + group + "-")
                for path in declared)
            or not any(path.startswith(PLUGIN_PREFIX + "tests/" + group + "-") for path in declared)
            or EXTENSION_PREFIX + group + "-delivery.md" not in declared):
        raise ValueError(group + "_delivery_missing_domain_source_or_test")

    required = {PLUGIN_PREFIX + "mad4b-site-control-plane.php", *rules["workflow_paths"]}
    if group == "g9":
        required.add(PLUGIN_PREFIX + "tests/g9-delivery-contract.py")
        records = delivery.get("evidence_integrity")
        if not isinstance(records, list):
            raise ValueError(group + "_delivery_missing_evidence_integrity")
    elif {item["path"] for item in delivery["workflow_paths"]} != set(rules["workflow_paths"]):
        raise ValueError(group + "_delivery_workflow_scope_invalid")
    expected_paths = declared | required
    seen = set()
    for item in records:
        if (not isinstance(item, dict) or set(item) != {"path", "sha256", "bytes"}
                or not isinstance(item["path"], str) or item["path"] not in expected_paths
                or item["path"] in seen or not isinstance(item["sha256"], str)
                or not re.fullmatch(r"[a-f0-9]{64}", item["sha256"])
                or type(item["bytes"]) is not int or item["bytes"] < 1):
            raise ValueError(group + "_delivery_evidence_record_invalid")
        path = item["path"]
        source = local_file(repo, path)
        raw = source.read_bytes()
        if not matches_immutable_delivery_source(
            repo, path, item["sha256"], item["bytes"]
        ):
            raise ValueError(group + "_delivery_source_evidence_drift:" + path)
        seen.add(path)
    if seen != expected_paths:
        raise ValueError(group + "_delivery_evidence_inventory_invalid")
    rows = [row for row in ledger["tasks"] if row["task_id"] in expected_tasks]
    if len(rows) != len(expected_tasks) or {row["task_id"] for row in rows} != expected_tasks:
        raise ValueError(group + "_delivery_canonical_task_scope_invalid")
    for row in rows:
        if (row["status"] != "PARTIAL" or not isinstance(row.get("reason"), str)
                or not row["reason"].strip()):
            raise ValueError(group + "_delivery_canonical_partial_required:" + row["task_id"])
        refs = row.get("evidence_refs")
        if (not isinstance(refs, list) or any(not isinstance(ref, str) for ref in refs)
                or not {group + "-delivery.json", group + "-delivery.md"} <= set(refs)):
            raise ValueError(group + "_partial_task_missing_delivery_binding:" + row["task_id"])


def validate(root: Path = ROOT, repo: Path = REPO) -> dict:
    feature = load(root, "extension.json")
    for name in ("README.md", "spec.md", "plan.md", "traceability.md", "contracts/runtime.md",
                 "contracts/acceptance.md", "comparison.md", "source-comparison-report.ar.md",
                 "adaptive-operations.md", "contracts/adaptive-operations-runtime.md", "source-adaptive-operations-proposal.ar.md",
                 "architecture-expansion.md"):
        local_file(root, name)
    if (feature.get("contract") != "mad4b.competitive-experience-extension.v1"
            or feature.get("authorizing") is not False or feature.get("production_authorized") is not False
            or feature.get("release_closure_included") is not False
            or feature.get("status") not in {"SPEC_BACKLOG_ONLY", "UI_IMPLEMENTATION_IN_PROGRESS", "IMPLEMENTATION_IN_PROGRESS"}):
        raise ValueError("extension_must_be_optional_spec_backlog_non_authorizing")
    if (feature.get("required_phase_count"), feature.get("task_count"), feature.get("capability_count")) != (35, 175, 59):
        raise ValueError("extension_inventory_metadata_mismatch")
    if not BOUNDARIES <= set(feature.get("hard_boundaries", [])):
        raise ValueError("extension_hard_boundary_missing")
    manifest = load(root, "artifact-manifest.json")
    if (manifest.get("contract") != "mad4b.competitor-artifact-manifest.v1"
            or manifest.get("reference_only") is not True or manifest.get("runtime_execution_performed") is not False
            or manifest.get("archive_installation_performed") is not False
            or manifest.get("distribution_package_inclusion_allowed") is not False):
        raise ValueError("archives_must_be_inert_references")
    packages = manifest.get("packages", [])
    if Counter(p["id"] for p in packages) != Counter(EXPECTED_PACKAGES.keys()):
        raise ValueError("exact_supplied_archive_set_required")
    members = {}
    for package in packages:
        package_id = package["id"]
        version, sha = EXPECTED_PACKAGES[package_id]
        path = package["path"]
        if path != f"artifacts/{package_id}-{version}.zip" or package.get("version") != version:
            raise ValueError("archive_identity_path_mismatch:" + package_id)
        inventory, content = inspect_archive(local_file(root, path), package_id)
        if inventory["sha256"] != sha:
            raise ValueError("original_archive_bytes_changed:" + package_id)
        if any(package.get(k) != v for k, v in inventory.items()):
            raise ValueError("archive_inventory_drift:" + package_id)
        header = content[package["entry_point"]].decode("utf-8")
        for field, expected in (("Version", version), ("License", package["license"])):
            match = re.search(r"^\s*\*?\s*" + field + r":\s*(.+)$", header, re.MULTILINE)
            if not match or match[1].strip() != expected:
                raise ValueError("archive_header_identity_mismatch:" + package_id + ":" + field)
        members[package_id] = content
    reports = [manifest["source_report"], *manifest.get("additional_source_reports", [])]
    report_paths = {r["path"] for r in reports}
    if report_paths != {"source-comparison-report.ar.md", "source-adaptive-operations-proposal.ar.md"} or len(reports) != 2:
        raise ValueError("exact_two_user_source_reports_required")
    for report in reports:
        raw = local_file(root, report["path"]).read_bytes()
        if (digest(raw) != report["sha256"] or digest(raw) != EXPECTED_REPORTS[report["path"]]
                or len(raw) != report["bytes"]):
            raise ValueError("source_report_bytes_changed")
    sources = load(root, "source-index.json")["evidence"]
    source_ids = set()
    for source in sources:
        if source["id"] in source_ids or source["kind"] not in {"BUNDLED_STATIC", "CLAIMED_UNVERIFIED", "USER_PROPOSAL_UNVERIFIED", "ARCHITECTURE_DERIVATION"}:
            raise ValueError("source_id_or_evidence_class_invalid")
        source_ids.add(source["id"])
        if source["kind"] == "USER_PROPOSAL_UNVERIFIED":
            if source["package_id"] is not None or source["path"] not in report_paths:
                raise ValueError("user_proposal_source_binding_invalid")
            raw = local_file(root, source["path"]).read_bytes()
        elif source["kind"] == "ARCHITECTURE_DERIVATION":
            if source["package_id"] is not None or source["path"] != "architecture-expansion.md":
                raise ValueError("architecture_derivation_source_binding_invalid")
            raw = local_file(root, source["path"]).read_bytes()
        else:
            raw = members[source["package_id"]][source["path"]]
        lines = raw.splitlines(keepends=True)
        start, end = source["line_start"], source["line_end"]
        if not 1 <= start <= end <= len(lines) or digest(b"".join(lines[start - 1:end])) != source["range_sha256"]:
            raise ValueError("source_line_range_digest_mismatch:" + source["id"])
        if source["kind"] == "CLAIMED_UNVERIFIED" and not source["path"].endswith("readme.txt"):
            raise ValueError("marketing_claim_source_mismatch")
        if source.get("runtime_verified") is not False:
            raise ValueError("static_evidence_cannot_claim_runtime_verification")
    ledger = build_ledger(root)
    if load(root, "task-ledger.generated.json") != ledger:
        raise ValueError("generated_task_ledger_drift")
    expected_tasks = {f"T39{i:02}" for i in range(1, 81)} | {f"T40{i:02}" for i in range(1, 96)}
    if {r["task_id"] for r in ledger["tasks"]} != expected_tasks or any(r["status"] not in {"OPEN", "PARTIAL"} for r in ledger["tasks"]):
        raise ValueError("optional_backlog_cannot_claim_runtime_completion")
    partial = {r["task_id"] for r in ledger["tasks"] if r["status"] == "PARTIAL"}
    ui_partial_ids = {"T3906", "T3907", "T3908", "T3909", "T4061"}
    g1_partial_ids = {f"T390{i}" for i in range(1, 6)} | {f"T40{i:02}" for i in range(1, 11)}
    g2_partial_ids = {f"T39{i:02}" for i in range(11, 26)} | {f"T39{i:02}" for i in range(51, 56)}
    g3_partial_ids = {f"T40{i:02}" for i in range(11, 16)} | {f"T40{i:02}" for i in range(21, 36)}
    g4_partial_ids = {f"T39{i:02}" for i in range(31, 46)} | {f"T39{i:02}" for i in range(66, 76)}
    g5_partial_ids = {f"T39{i:02}" for i in range(26, 31)} | {f"T39{i:02}" for i in range(46, 51)} | {f"T40{i:02}" for i in range(56, 61)}
    new_partial_ids = {task for rules in PROGRESS_DELIVERIES.values() for task in rules["tasks"]}
    g7_partial_ids = {f"T40{i:02}" for i in range(36, 56)} | {"T4061", "T4063", "T4064", "T4065"}
    supported_partial_ids = ui_partial_ids | g1_partial_ids | g2_partial_ids | g3_partial_ids | g4_partial_ids | g5_partial_ids | g7_partial_ids | new_partial_ids
    if partial - supported_partial_ids:
        raise ValueError("implementation_partial_task_owner_invalid:" + ",".join(sorted(partial - supported_partial_ids)))

    ui_partial = partial & ui_partial_ids
    g1_partial = partial & g1_partial_ids
    g2_partial = partial & g2_partial_ids
    g3_partial = partial & g3_partial_ids
    g4_partial = partial & g4_partial_ids
    g5_partial = partial & g5_partial_ids
    g7_partial = partial & g7_partial_ids
    if partial:
        if feature.get("status") not in {"UI_IMPLEMENTATION_IN_PROGRESS", "IMPLEMENTATION_IN_PROGRESS"}:
            raise ValueError("implementation_progress_requires_implementation_state")

        for group, rules in PROGRESS_DELIVERIES.items():
            if partial.intersection(rules["tasks"]) or (root / (group + "-delivery.json")).exists():
                validate_progress_delivery(group, root, repo, ledger)

        if ui_partial:
            delivery = load(root, "ui-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-admin-ui-delivery.v1"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("live_browser_acceptance") is not False or delivery.get("runtime_parity_claimed") is not False
                    or set(delivery.get("partial_task_ids", [])) != ui_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("ui_delivery_boundary_or_progress_invalid")
            for group in ("code_paths", "test_paths"):
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("ui_delivery_requires_code_and_tests")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith("wp-content/plugins/mad4b-site-control-plane/") or ".." in PurePosixPath(path).parts:
                        raise ValueError("ui_delivery_path_outside_plugin")
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("ui_delivery_source_evidence_drift")
            for row in ledger["tasks"]:
                if row["task_id"] in ui_partial and "ui-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("ui_partial_task_missing_delivery_binding:" + row["task_id"])

        if g1_partial:
            delivery = load(root, "g1-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-g1-delivery.v1"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("runtime_parity_claimed") is not False or delivery.get("live_provider_acceptance") is not False
                    or delivery.get("live_browser_acceptance") is not False
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or set(delivery.get("partial_task_ids", [])) != g1_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("g1_delivery_boundary_or_progress_invalid")
            if set(delivery.get("capability_ids", [])) != {"CE001", "CE002", "CE041", "CE042"}:
                raise ValueError("g1_delivery_capability_scope_invalid")
            groups = (
                ("code_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("test_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("spec_paths", "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"),
            )
            for group, prefix in groups:
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("g1_delivery_requires_code_tests_and_spec")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith(prefix) or ".." in PurePosixPath(path).parts:
                        raise ValueError("g1_delivery_path_outside_scope:" + group)
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("g1_delivery_source_evidence_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g1_partial and "g1-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("g1_partial_task_missing_delivery_binding:" + row["task_id"])

        if g2_partial:
            delivery = load(root, "g2-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-g2-delivery.v1"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("runtime_parity_claimed") is not False or delivery.get("live_provider_acceptance") is not False
                    or delivery.get("live_browser_acceptance") is not False
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or set(delivery.get("partial_task_ids", [])) != g2_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("g2_delivery_boundary_or_progress_invalid")
            if set(delivery.get("capability_ids", [])) != {"CE006", "CE007", "CE008", "CE009", "CE010", "CE011", "CE025", "CE026"}:
                raise ValueError("g2_delivery_capability_scope_invalid")
            groups = (
                ("code_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("test_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("spec_paths", "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"),
            )
            for group, prefix in groups:
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("g2_delivery_requires_code_tests_and_spec")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith(prefix) or ".." in PurePosixPath(path).parts:
                        raise ValueError("g2_delivery_path_outside_scope:" + group)
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("g2_delivery_source_evidence_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g2_partial and "g2-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("g2_partial_task_missing_delivery_binding:" + row["task_id"])

        if g3_partial:
            delivery = load(root, "g3-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-g3-delivery.v1"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("runtime_parity_claimed") is not False or delivery.get("live_provider_acceptance") is not False
                    or delivery.get("live_browser_acceptance") is not False
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or set(delivery.get("partial_task_ids", [])) != g3_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("g3_delivery_boundary_or_progress_invalid")
            if set(delivery.get("capability_ids", [])) != {"CE043", "CE045", "CE046", "CE047"}:
                raise ValueError("g3_delivery_capability_scope_invalid")
            groups = (
                ("code_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("test_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("spec_paths", "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"),
            )
            for group, prefix in groups:
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("g3_delivery_requires_code_tests_and_spec")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith(prefix) or ".." in PurePosixPath(path).parts:
                        raise ValueError("g3_delivery_path_outside_scope:" + group)
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not source.resolve().is_relative_to(repo.resolve()) or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("g3_delivery_source_evidence_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g3_partial and "g3-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("g3_partial_task_missing_delivery_binding:" + row["task_id"])

        if g4_partial:
            delivery = load(root, "g4-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-g4-delivery.v1"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("runtime_parity_claimed") is not False or delivery.get("live_provider_acceptance") is not False
                    or delivery.get("live_browser_acceptance") is not False
                    or delivery.get("native_mutation_dispatch_implemented") is not False
                    or delivery.get("status") != "REPOSITORY_G4_FOUNDATION_AND_PREFLIGHT_IMPLEMENTED_PROVIDER_ACCEPTANCE_PENDING"
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or delivery.get("provider_family_contract") != "mad4b.g4-provider-family-catalog.v1"
                    or set(delivery.get("partial_task_ids", [])) != g4_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("g4_delivery_boundary_or_progress_invalid")
            if set(delivery.get("capability_ids", [])) != {"CE015", "CE016", "CE017", "CE018", "CE019", "CE020", "CE021", "CE022", "CE032", "CE033", "CE034", "CE035", "CE036", "CE037", "CE038"}:
                raise ValueError("g4_delivery_capability_scope_invalid")
            groups = (
                ("code_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("test_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("spec_paths", "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"),
            )
            for group, prefix in groups:
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("g4_delivery_requires_code_tests_and_spec")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith(prefix) or ".." in PurePosixPath(path).parts:
                        raise ValueError("g4_delivery_path_outside_scope:" + group)
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not source.resolve().is_relative_to(repo.resolve()) or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("g4_delivery_source_evidence_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g4_partial and "g4-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("g4_partial_task_missing_delivery_binding:" + row["task_id"])

        if g5_partial:
            delivery = load(root, "g5-delivery.json")
            if (delivery.get("contract") != "mad4b.competitive-g5-delivery.v1"
                    or delivery.get("status") != "REPOSITORY_G5_FOUNDATION_IMPLEMENTED_EXTERNAL_ACCEPTANCE_PENDING"
                    or delivery.get("authorizing") is not False or delivery.get("production_authorized") is not False
                    or delivery.get("runtime_parity_claimed") is not False or delivery.get("live_provider_acceptance") is not False
                    or delivery.get("live_browser_acceptance") is not False or delivery.get("paid_provider_capture_performed") is not False
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or delivery.get("provider_reference_contract") != "mad4b.feature007-g5-provider-reference-profiles.v1"
                    or delivery.get("seo_family_contract") != "mad4b.feature007-g5-seo-provider-family.v1"
                    or set(delivery.get("partial_task_ids", [])) != g5_partial
                    or not delivery.get("remaining_acceptance")):
                raise ValueError("g5_delivery_boundary_or_progress_invalid")
            groups = (
                ("code_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("test_paths", "wp-content/plugins/mad4b-site-control-plane/"),
                ("spec_paths", "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/"),
            )
            for group, prefix in groups:
                paths = delivery.get(group, [])
                if not paths:
                    raise ValueError("g5_delivery_requires_code_tests_and_spec")
                for entry in paths:
                    path = entry.get("path", "")
                    if not path.startswith(prefix) or ".." in PurePosixPath(path).parts:
                        raise ValueError("g5_delivery_path_outside_scope:" + group)
                    source = repo / path
                    if source.is_symlink() or not source.is_file() or not source.resolve().is_relative_to(repo.resolve()) or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes")):
                        raise ValueError("g5_delivery_source_evidence_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g5_partial and "g5-delivery.json" not in row["evidence_refs"]:
                    raise ValueError("g5_partial_task_missing_delivery_binding:" + row["task_id"])
        if g7_partial:
            delivery = load(root, "g7-delivery.json")
            expected_g7 = {f"T40{i:02}" for i in range(36, 56)} | {f"T40{i:02}" for i in range(61, 66)}
            limits = delivery.get("claim_limits", {})
            if (delivery.get("contract") != "mad4b.competitive-g7-delivery.v1"
                    or delivery.get("status") != "REPOSITORY_G7_SAFETY_FOUNDATION_IMPLEMENTED_EXTERNAL_ACCEPTANCE_PENDING"
                    or delivery.get("exact_head_binding") != "supplied_by_ci_not_embedded_in_commit"
                    or delivery.get("implementation_pr") != 286 or delivery.get("integration_pr") != 258
                    or set(delivery.get("task_scope", [])) != expected_g7
                    or set(delivery.get("partial_task_ids", [])) != g7_partial
                    or delivery.get("open_task_ids") != ["T4062"]
                    or not limits or any(value is not False for value in limits.values())
                    or not delivery.get("pending_validation")):
                raise ValueError("g7_delivery_boundary_or_progress_invalid")
            groups = delivery.get("group_progress", [])
            assigned = [task for group in groups for task in group.get("task_ids", [])]
            evidence = delivery.get("evidence_integrity", [])
            declared = {entry.get("path") for entry in evidence if isinstance(entry, dict)}
            expected_paths = set(delivery.get("global_evidence", []))
            for group in groups:
                if (group.get("status") != "PARTIAL" or not group.get("remaining_acceptance")
                        or not group.get("evidence_paths")):
                    raise ValueError("g7_group_completion_claim_invalid")
                expected_paths.update(group["evidence_paths"])
            if (set(assigned) != expected_g7 or len(assigned) != len(expected_g7)
                    or not expected_paths or declared != expected_paths or len(evidence) != len(declared)):
                raise ValueError("g7_task_owner_or_evidence_inventory_invalid")
            for entry in evidence:
                path = entry["path"]
                if (not isinstance(path, str)
                        or not (path.startswith("wp-content/plugins/mad4b-site-control-plane/")
                                or path == ".github/workflows/feature-007-spec-ci.yml")
                        or ".." in PurePosixPath(path).parts):
                    raise ValueError("g7_evidence_outside_reviewed_scope")
                source = repo / path
                if (source.is_symlink() or not source.is_file()
                        or not source.resolve().is_relative_to(repo.resolve())
                        or not matches_immutable_delivery_source(repo, path, entry.get("sha256"), entry.get("bytes"))):
                    raise ValueError("g7_evidence_integrity_drift:" + path)
            for row in ledger["tasks"]:
                if row["task_id"] in g7_partial and (
                        "g7-delivery.json" not in row["evidence_refs"]
                        or "g7-delivery.md" not in row["evidence_refs"]):
                    raise ValueError("g7_partial_missing_delivery_binding:" + row["task_id"])
    elif feature.get("status") != "SPEC_BACKLOG_ONLY":
        raise ValueError("implementation_state_without_progress")
    phases = set(range(35))
    for name in ("tasks.md", "plan.md"):
        found = {int(x) for x in re.findall(r"^## Phase (\d+)\b", local_file(root, name).read_text(), re.MULTILINE)}
        if found != phases:
            raise ValueError("extension_phase_parity:" + name)
    matrix = load(root, "capability-matrix.json")
    if (matrix.get("contract") != "mad4b.competitive-capability-matrix.v1" or matrix.get("authorizing") is not False
            or matrix.get("baseline_source_sha") != feature.get("baseline_source_sha")):
        raise ValueError("matrix_identity_or_authority_mismatch")
    streams, capabilities = matrix["workstreams"], matrix["capabilities"]
    stream_ids = {w["id"] for w in streams}
    if len(streams) != 35 or len(stream_ids) != 35:
        raise ValueError("extension_workstream_identity_mismatch")
    if {w["phase"] for w in streams} != phases or len({w["family"] for w in streams}) != 35:
        raise ValueError("extension_workstream_phase_or_family_mismatch")
    mapped = [t for w in streams for t in w["task_ids"]]
    if set(mapped) != expected_tasks or len(mapped) != len(expected_tasks):
        raise ValueError("task_workstream_ownership_mismatch")
    cap_ids = {c["id"] for c in capabilities}
    if cap_ids != {f"CE{i:03}" for i in range(1, 60)} or len(capabilities) != 59:
        raise ValueError("capability_identity_mismatch")
    trace = local_file(root, "traceability.md").read_text()
    for stream in streams:
        if any(r["phase"] != stream["phase"] for r in ledger["tasks"] if r["task_id"] in stream["task_ids"]):
            raise ValueError("task_workstream_phase_mismatch")
        expected_state = "PARTIAL" if partial.intersection(stream["task_ids"]) else "OPEN"
        if f"| {stream['family']} |" not in trace or stream["status"] != expected_state:
            raise ValueError("workstream_traceability_or_status:" + stream["id"])
        if any(dep not in stream_ids for dep in stream["dependencies"]):
            raise ValueError("unknown_workstream_dependency")
        if len(stream["task_ids"]) != 5 or stream["release_blocker"] is not False:
            raise ValueError("extension_must_not_widen_release_blockers")
    visited, pending = set(), set()
    def visit(node):
        if node in pending:
            raise ValueError("workstream_dependency_cycle")
        if node in visited:
            return
        pending.add(node)
        for dep in next(w for w in streams if w["id"] == node)["dependencies"]:
            visit(dep)
        pending.remove(node)
        visited.add(node)
    for node in stream_ids:
        visit(node)
    for cap in capabilities:
        expected_state = "PARTIAL" if partial.intersection(cap["task_ids"]) else "OPEN"
        if cap["workstream_id"] not in stream_ids or cap["implementation_status"] != expected_state or cap["runtime_parity_claimed"] is not False:
            raise ValueError("capability_status_or_owner_invalid")
        owner = next(w for w in streams if w["id"] == cap["workstream_id"])
        if cap["family"] != owner["family"] or cap["risk_class"] not in {"READ_ONLY", "SCOPED_EXTERNAL_READ", "CAPABILITY_LOCAL_MIXED", "HIGH_RISK_EXPLICIT_GATE"}:
            raise ValueError("capability_risk_or_trace_family_mismatch")
        if not set(cap["task_ids"]) <= set(owner["task_ids"]) or not cap["task_ids"]:
            raise ValueError("capability_task_mapping_invalid")
        if not cap["evidence_ids"] or not set(cap["evidence_ids"]) <= source_ids:
            raise ValueError("capability_missing_source_evidence")
        if not cap["acceptance"] or not cap["denial_cases"] or not cap["delta"]:
            raise ValueError("capability_acceptance_incomplete")
        for reference in cap["mad4b_baseline_paths"]:
            local_file(repo, reference)
        if f"| {cap['id']} |" not in trace or f"| {cap['id']} |" not in local_file(root, "comparison.md").read_text():
            raise ValueError("capability_human_matrix_traceability_missing")
    parent = load(root.parents[1], "feature.json")
    freeze = parent["release_closure_scope_freeze"]
    if (parent["required_phase_count"] != 39 or freeze["frozen_task_count"] != 837
            or freeze["max_phase"] != 38 or freeze["new_required_phases_allowed"] is not False):
        raise ValueError("frozen_release_scope_must_not_change")
    ext = parent["optional_spec_extensions"]["competitive_experience"]
    if (ext["path"] != "extensions/competitive-experience" or ext["release_closure_included"] is not False
            or ext.get("contract") != feature["contract"] or ext.get("task_count") != ledger["task_count"]):
        raise ValueError("parent_optional_extension_binding_invalid")
    parent_ledger = load(root.parents[1], "task-ledger.generated.json")
    if parent_ledger["task_count"] != 837 or expected_tasks & {r["task_id"] for r in parent_ledger["tasks"]}:
        raise ValueError("extension_tasks_must_remain_separate_from_frozen_release")
    adaptive = load(root, "adaptive-operations.json")
    adaptive_ids = {f"T40{i:02}" for i in range(1, 96)}
    if (adaptive.get("contract") != "mad4b.adaptive-capability-fabric-v2-spec.v1"
            or adaptive.get("status") != "SPEC_BACKLOG_ONLY" or adaptive.get("authorizing") is not False
            or adaptive.get("production_authorized") is not False or adaptive.get("task_count") != 95
            or set(adaptive.get("task_ids", [])) != adaptive_ids
            or set(adaptive.get("workstream_ids", [])) != {w["id"] for w in streams if w["phase"] >= 16}):
        raise ValueError("adaptive_operations_identity_or_task_binding_invalid")
    forbidden = {"classifier_creates_authority", "confidence_is_safety_proof", "generated_php_execution",
                 "arbitrary_symbol_invocation", "generic_outbound_http", "new_grants_or_mounts_automatic",
                 "host_binary_installation_automatic", "human_edit_overwrite_automatic", "unsafe_read_shadow_allowed",
                 "unknown_external_side_effect_retry", "signed_pack_can_create_authority",
                 "cross_site_authority_inference", "automation_error_budget_bypass", "supply_chain_signature_creates_authority",
                 "schema_migration_can_lower_risk", "fuzzing_live_or_paid_effects", "restore_replays_prior_authority"}
    mandatory = {"canary_requires_existing_staging_authority", "real_rollback_proof_required",
                 "exact_generation_binding_required", "ownership_three_way_cas_required",
                 "data_pack_signature_revocation_anti_replay_required", "promotion_ring_exact_generation_required",
                 "automation_kill_switch_required", "supply_chain_provenance_required", "registry_migration_reversible_required",
                 "fuzzing_disposable_fixture_required", "restore_rebind_current_authority_required"}
    rules = adaptive.get("rules", {})
    if any(rules.get(k) is not False for k in forbidden) or any(rules.get(k) is not True for k in mandatory):
        raise ValueError("adaptive_operations_authority_or_safety_boundary_invalid")
    expected_actions = [["OBSERVE_REGISTERED_METADATA"], ["REFRESH_NON_AUTHORIZING_PROJECTIONS"],
                        ["REPAIR_PROVEN_OWNED_NON_AUTHORIZING_DRIFT"],
                        ["SHADOW_VERIFIED_READ", "RUN_PREAUTHORIZED_DISPOSABLE_CANARY"],
                        ["REFRESH_EXISTING_ELIGIBLE_STAGING_PROJECTION"], []]
    levels = adaptive.get("autonomy_levels", [])
    if len(levels) != 6 or any(level.get("id") != f"L{i}" or level.get("automatic_actions") != expected_actions[i]
                              for i, level in enumerate(levels)):
        raise ValueError("adaptive_autonomy_levels_or_actions_invalid")
    measure = adaptive.get("measurement", {})
    if (measure.get("target_is_aspirational") is not True or measure.get("observed_automation_percent") is not None
            or measure.get("eligible_workload_denominator_required") is not True):
        raise ValueError("adaptive_aspiration_cannot_be_claimed_measurement")
    return {"status": "PASS", "archives": len(packages), "capabilities": len(capabilities),
            "workstreams": len(streams), "extension_tasks": ledger["task_count"],
            "extension_counts": ledger["counts"], "frozen_release_tasks": 837,
            "runtime_parity_claimed": False, "authorizing": False}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--write-ledger", action="store_true")
    args = parser.parse_args()
    try:
        if args.write_ledger:
            (ROOT / "task-ledger.generated.json").write_text(json.dumps(build_ledger(), indent=2) + "\n")
        else:
            print(json.dumps(validate(), sort_keys=True))
    except (ValueError, KeyError, TypeError, OSError, zipfile.BadZipFile) as exc:
        print("COMPETITIVE_EXPERIENCE_SPEC: FAIL: " + str(exc), file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
