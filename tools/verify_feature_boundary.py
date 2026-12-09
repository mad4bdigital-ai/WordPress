#!/usr/bin/env python3
from __future__ import annotations

import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

CONTRACT = "mad4b.repository-feature-boundary.v1"
REPOSITORY_POLICY_CONTRACT = "mad4b.repository-governance-policy.v1"
BINDING_CONTRACT = "mad4b.feature-boundary-binding.v2"
FEATURE_BRANCH_RE = re.compile(r"^(?P<kind>feat|fix|spec)/(?P<feature_id>[0-9]{3})-")
FEATURE_DIRECTORY_ROOT = "specs/"
RUNTIME_ROOTS = (
    "wp-content/plugins/mad4b-site-control-plane/",
    "wp-content/plugins/mcp-adapter.zip",
)
WORKFLOW_PREFIX_TEMPLATES = ("feature-{feature_id}-", "mad4b-")
TOOL_PREFIXES = ("mad4b_", "verify_")
EXACT_TOOL_NAMES = {"capture-functional-gap-contract-evidence.py"}
SKILL_INVENTORY_SOURCE = "wp-content/plugins/mad4b-site-control-plane/config/skill-seed-manifest.json"
REPOSITORY_POLICY_PATH = ".github/mad4b-repository-governance-policy.json"
GRANT_CATALOG_PATH = ".github/mad4b-feature-boundary-grants.json"
GRANT_CATALOG_CONTRACT = "mad4b.repository-feature-boundary-grants.v1"
OBSOLETE_SELF_POLICY = ".github/mad4b-feature-boundary-policy.json"
BOOTSTRAP_ROOT_BRANCH = "chore/bootstrap-feature-boundary-policy-20260925"
BOOTSTRAP_PR_NUMBER = 66
RELEASE_CRITICAL_ROOT_PATHS = {
    ".github/workflows/feature-007-critical-kernel.yml",
    ".github/workflows/mad4b-control-plane-package.yml",
    ".github/workflows/mad4b-site-control-plane.yml",
    ".github/workflows/mad4b-context-authority.yml",
    ".github/workflows/mad4b-live-acceptance-evidence.yml",
    "tools/verify_release_root_trust.py",
}
IMMUTABLE_FEATURE_PATHS = {
    ".specify/feature.json",
    ".specify/memory/constitution.md",
    REPOSITORY_POLICY_PATH,
    ".github/mad4b-master-ruleset-template.json",
    ".github/workflows/mad4b-repository-governance.yml",
    ".github/workflows/mad4b-release-verdict.yml",
    ".github/workflows/mad4b-owner-attestation-rerun.yml",
    ".github/workflows/mad4b-feature-boundary-root.yml",
    ".github/workflows/mad4b-governance-remote-apply.yml",
    "tools/verify_repository_governance.py",
    "tools/verify_repository_owner_attestation.py",
    "tools/verify_feature_boundary.py",
    "tools/verify_feature_boundary_bootstrap_transition.py",
    "tools/verify_repository_ruleset_template.py",
    "tools/verify_repository_ruleset_restore.py",
    "tools/build_repository_ruleset_attestation.py",
    "tools/publish_repository_ruleset_attestation.py",
    "tools/capture_exact_head_action_jobs.py",
    "tools/Apply-Mad4bMasterRuleset.ps1",
    GRANT_CATALOG_PATH,
    OBSOLETE_SELF_POLICY,
}

GOVERNANCE_SUPPORT_PATHS = {
    "tools/test_verify_feature_boundary.py",
    "tools/test_verify_repository_owner_attestation.py",
    "tools/test_verify_repository_governance_attestation.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/repository-governance-bootstrap-retirement-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/repository-governance-bootstrap-tool-contract.py",
}
SENSITIVE_REPOSITORY_ROOT_PATHS = (
    IMMUTABLE_FEATURE_PATHS
    | RELEASE_CRITICAL_ROOT_PATHS
    | GOVERNANCE_SUPPORT_PATHS
)


def run(*args: str) -> str:
    return subprocess.check_output(list(args), text=True).strip()


def fail(message: str) -> None:
    raise RuntimeError(message)


def read_at(ref: str, path: str) -> str:
    raw = subprocess.check_output(["git", "show", f"{ref}:{path}"])
    if len(raw) > 2 * 1024 * 1024:
        fail(f"FEATURE_BOUNDARY_FILE_TOO_LARGE:{path}")
    return raw.decode("utf-8")


def load_json_at(ref: str, path: str) -> dict:
    try:
        data = json.loads(read_at(ref, path))
    except (subprocess.CalledProcessError, UnicodeDecodeError, json.JSONDecodeError) as exc:
        fail(f"FEATURE_BOUNDARY_JSON_INVALID:{path}:{exc}")
    if not isinstance(data, dict):
        fail(f"FEATURE_BOUNDARY_JSON_OBJECT_REQUIRED:{path}")
    return data


def changed_paths(base: str, head: str) -> list[str]:
    raw = subprocess.check_output(
        ["git", "diff", "--name-only", "-z", "--no-renames", f"{base}...{head}", "--"])
    try:
        return [p.decode("utf-8", errors="strict") for p in raw.split(b"\0") if p]
    except UnicodeDecodeError:
        fail("FEATURE_BOUNDARY_PATH_ENCODING_INVALID")


def starts_with_any(value: str, prefixes) -> bool:
    return any(value.startswith(prefix) for prefix in prefixes)


def validate_repository_policy(base: str) -> dict:
    policy = load_json_at(base, REPOSITORY_POLICY_PATH)
    if policy.get("contract") != REPOSITORY_POLICY_CONTRACT:
        fail("REPOSITORY_GOVERNANCE_POLICY_CONTRACT_INVALID")
    if policy.get("target_branch") != "master":
        fail("REPOSITORY_GOVERNANCE_TARGET_INVALID")
    safety = policy.get("single_owner_safety") or {}
    if safety.get("owner_attestation_remains_exact_sha_scoped") is not True:
        fail("REPOSITORY_GOVERNANCE_EXACT_SHA_ATTESTATION_REQUIRED")
    if safety.get("attestation_stale_on_descendant") is not True:
        fail("REPOSITORY_GOVERNANCE_ATTESTATION_MUST_STALE_ON_DESCENDANT")
    return policy


def feature_grant(base: str, feature_id: str) -> dict:
    catalog = load_json_at(base, GRANT_CATALOG_PATH)
    if catalog.get("contract") != GRANT_CATALOG_CONTRACT:
        fail("FEATURE_BOUNDARY_GRANT_CATALOG_CONTRACT_INVALID")
    if catalog.get("default_policy") != "deny":
        fail("FEATURE_BOUNDARY_GRANT_DEFAULT_MUST_DENY")
    grants = catalog.get("grants") or {}
    grant = grants.get(feature_id)
    if not isinstance(grant, dict):
        fail(f"FEATURE_BOUNDARY_GRANT_MISSING:{feature_id}")
    if grant.get("repository_governance_mutation_allowed") is not False:
        fail("FEATURE_BOUNDARY_GRANT_GOVERNANCE_MUTATION_MUST_DENY")
    if grant.get("metadata_cannot_widen_grant") is not True:
        fail("FEATURE_BOUNDARY_GRANT_METADATA_WIDENING_MUST_DENY")
    if grant.get("release_critical_workflows_must_be_baseline_owned") is not True:
        fail("FEATURE_BOUNDARY_RELEASE_CRITICAL_BASELINE_OWNERSHIP_REQUIRED")
    blocked = grant.get("self_certifying_paths_forbidden") or []
    if not isinstance(blocked, list) or any(not isinstance(path, str) or not path for path in blocked):
        fail("FEATURE_BOUNDARY_SELF_CERTIFYING_PATHS_INVALID")
    integration_hubs = grant.get("integration_hubs") or []
    if not isinstance(integration_hubs, list):
        fail("FEATURE_BOUNDARY_INTEGRATION_HUBS_INVALID")
    seen_hub_branches = set()
    for row in integration_hubs:
        if not isinstance(row, dict):
            fail("FEATURE_BOUNDARY_INTEGRATION_HUB_INVALID")
        branch = str(row.get("branch") or "")
        pull_request = row.get("pull_request")
        mode = str(row.get("mode") or "")
        if not branch.startswith(f"spec/{feature_id}-"):
            fail("FEATURE_BOUNDARY_INTEGRATION_HUB_BRANCH_INVALID:" + branch)
        if branch in seen_hub_branches:
            fail("FEATURE_BOUNDARY_INTEGRATION_HUB_DUPLICATE:" + branch)
        seen_hub_branches.add(branch)
        if not isinstance(pull_request, int) or isinstance(pull_request, bool) or pull_request <= 0:
            fail("FEATURE_BOUNDARY_INTEGRATION_HUB_PR_INVALID:" + branch)
        if mode != "implementation":
            fail("FEATURE_BOUNDARY_INTEGRATION_HUB_MODE_INVALID:" + branch)
    return grant


def find_feature_json(head: str, feature_id: str) -> str:
    names = run("git", "ls-tree", "-r", "--name-only", head, "--", "specs/").splitlines()
    matches = [
        p for p in names
        if p.startswith(f"{FEATURE_DIRECTORY_ROOT}{feature_id}-") and p.endswith("/feature.json")
    ]
    if len(matches) != 1:
        fail(f"FEATURE_METADATA_DISCOVERY_INVALID:id={feature_id}:matches={len(matches)}")
    return matches[0]


class GovernanceScopeError(RuntimeError):
    def __init__(self, message: str, scope: dict):
        super().__init__(message)
        self.scope = scope


def canonical_scope_path(path: object) -> bool:
    return (type(path) is str and bool(path)
            and all(part not in ("", ".", "..") for part in path.split("/"))
            and not any(ord(c) < 32 or ord(c) == 127 for c in path)
            and chr(92) not in path)


def validate_scope_paths(paths: list[str]) -> bool:
    return all(canonical_scope_path(p) for p in paths) and len(set(paths)) == len(paths)


def qualification_inventory(base: str, head: str, changed: list[str]) -> dict:
    """Branch-neutral, non-authorizing impact inventory for the exact Git diff.

    Every path is classified once, including unknown components. Classification
    is evidence for qualification, not permission to change or skip a gate.
    """
    if not validate_scope_paths(changed):
        fail("REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")
    groups = {}
    for path in sorted(changed):
        if path.startswith(".github/workflows/"):
            impact = "ci_workflow"
        elif path in SENSITIVE_REPOSITORY_ROOT_PATHS or path.startswith((".github/", ".specify/", ".githooks/")):
            impact = "repository_controls"
        elif path.startswith("wp-content/mu-plugins/"):
            impact = "mu_plugins"
        elif path.startswith("ops/"):
            impact = "repository_operations"
        elif path.startswith("wp-content/plugins/"):
            parts = path.split("/")
            impact = "plugin:" + parts[2]
        elif path.startswith("specs/"):
            impact = "specification:" + path.split("/")[1]
        elif path.startswith("governance/"):
            impact = "readiness_evidence"
        elif path.startswith("tests/"):
            impact = "repository_tests"
        elif path.startswith("tools/"):
            impact = "repository_tools"
        elif path.startswith("docs/"):
            impact = "documentation"
        else:
            impact = "other_repository_source"
        groups.setdefault(impact, []).append(path)
    paths = sorted(changed)
    digest = hashlib.sha256(json.dumps(
        paths, ensure_ascii=True, separators=(",", ":")).encode("utf-8")).hexdigest()
    return {
        "contract": "mad4b.repository-qualification-inventory.v1",
        "base_sha": base,
        "head_sha": head,
        "changed_paths_sha256": digest,
        "changed_file_count": len(paths),
        "impact_groups": groups,
        "inventory_source": "git_diff",
        "authorizing": False,
        "waives_existing_checks": False,
        "runtime_certification_inferred": False,
    }


def admits_mixed_scope_extension(catalog: dict, approved: set[str],
                                 observed: set[str]) -> bool:
    """Only baseline policy may admit additive ordinary paths.

    Protected-root approval stays exact. An existing mixed binding is required;
    this policy cannot grant a new root, change the approval identity, remove
    approved paths, or admit changes to governance controls. Current-head
    attestation and independent CI remain mandatory in the existing caller.
    """
    policy = catalog.get("mixed_scope_evolution")
    if policy is None:
        return False
    if (not isinstance(policy, dict)
            or set(policy) != {"contract", "allowed_added_path_prefixes",
                               "allowed_added_exact_paths"}
            or policy["contract"] != "mad4b.mixed-scope-evolution.v1"):
        fail("REPOSITORY_MIXED_SCOPE_EVOLUTION_POLICY_INVALID")
    prefixes = policy["allowed_added_path_prefixes"]
    exact = policy["allowed_added_exact_paths"]
    blocked = (".github/", ".specify/", ".githooks/", "tools/")
    if (not isinstance(prefixes, list) or not isinstance(exact, list)
            or any(type(p) is not str or not p.endswith("/")
                   or not canonical_scope_path(p[:-1])
                   or not p.startswith("wp-content/plugins/")
                   or p.count("/") < 4
                   for p in prefixes)
            or any(not canonical_scope_path(p)
                   or p in SENSITIVE_REPOSITORY_ROOT_PATHS
                   or p.startswith(blocked) for p in exact)
            or len(set(prefixes)) != len(prefixes)
            or len(set(exact)) != len(exact)):
        fail("REPOSITORY_MIXED_SCOPE_EVOLUTION_PATHS_INVALID")
    # Never turn a root-of-trust or governance-support change into an
    # evolving mixed grant. Release-critical workflows still need their
    # existing explicit baseline binding and exact-head owner review.
    roots = approved & SENSITIVE_REPOSITORY_ROOT_PATHS
    if (not roots or not roots <= RELEASE_CRITICAL_ROOT_PATHS
            or observed & SENSITIVE_REPOSITORY_ROOT_PATHS != roots
            or not approved < observed):
        return False
    # A permitted subtree may contain protected descendants. The exact
    # observed path and unchanged root set are checked, never just its prefix.
    added = observed - approved
    return all(canonical_scope_path(p)
               and not p.startswith(blocked)
               and p not in SENSITIVE_REPOSITORY_ROOT_PATHS
               and (p in exact or starts_with_any(p, prefixes))
               for p in added)


def reviewed_mixed_scope(catalog: dict, branch: str, pr_number: int,
                         changed: list[str]) -> tuple[bool, str]:
    """Read baseline-owned mixed grants; allow bounded ordinary evolution only by policy."""
    bindings = catalog.get("reviewed_mixed_integration_prs", [])
    if not isinstance(bindings, list):
        fail("REPOSITORY_MIXED_INTEGRATION_GRANTS_INVALID")
    matching = [
        row for row in bindings
        if isinstance(row, dict)
        and row.get("branch") == branch
        and type(row.get("pull_request")) is int
        and row["pull_request"] == int(pr_number or 0)
    ]
    if not matching:
        return False, "no_baseline_binding"
    if len(matching) != 1:
        fail("REPOSITORY_MIXED_INTEGRATION_GRANT_AMBIGUOUS")
    row = matching[0]
    if set(row) == {"branch", "pull_request"}:
        return True, "legacy_pr_branch_binding"
    if set(row) != {"branch", "pull_request", "exact_paths"}:
        fail("REPOSITORY_MIXED_INTEGRATION_GRANT_FIELDS_INVALID")
    if (catalog.get("contract") != GRANT_CATALOG_CONTRACT
            or catalog.get("default_policy") != "deny"):
        fail("REPOSITORY_MIXED_INTEGRATION_CATALOG_INVALID")
    paths = row["exact_paths"]
    if (not isinstance(paths, list) or not paths
            or not validate_scope_paths(paths)):
        fail("REPOSITORY_MIXED_INTEGRATION_EXACT_PATHS_INVALID")
    if not validate_scope_paths(changed):
        fail("REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")
    if set(paths) == set(changed):
        return True, "exact_path_binding"
    if admits_mixed_scope_extension(catalog, set(paths), set(changed)):
        return True, "baseline_policy_scope_extension"
    fail("REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")


def verify(base: str, head: str, head_branch: str, pr_number: int = 0) -> dict:
    ancestry = subprocess.run(
        ["git", "merge-base", "--is-ancestor", base, head],
        text=True,
        capture_output=True,
    )
    if ancestry.returncode != 0:
        fail(f"FEATURE_BASE_NOT_ANCESTOR:base={base}:head={head}")
    changed = changed_paths(base, head)
    inventory = qualification_inventory(base, head, changed)
    try:
        result = verify_scope(base, head, head_branch, pr_number, changed)
    except RuntimeError as exc:
        exc.qualification_inventory = inventory
        raise
    result["qualification_inventory"] = inventory
    result["qualification_state"] = {
        "contract": "mad4b.repository-qualification-state.v1",
        "inventory_status": "complete",
        "boundary_status": "pass",
        "owner_attestation_required": result["owner_attestation_required"],
        "owner_attestation_verified_here": False,
        "required_ci_verified_here": False,
        "merge_authorized": False,
        "production_authorized": False,
    }
    return result


def unified_repository_scope(base: str, head: str, head_branch: str,
                             pr_number: int, changed: list[str],
                             catalog: dict) -> dict | None:
    """Repository-wide path eligibility; qualification is not merge approval.

    Only the trusted base can select this policy. The independent workflow
    still verifies the exact-head owner attestation and required CI remains
    mandatory. Path categories describe impact, never confer authority.
    """
    if "unified_scope_policy" not in catalog:
        return None
    expected = {
        "contract": "mad4b.repository-unified-scope.v1",
        "mode": "all_repository_paths",
        "authorizing": False,
        "requires_exact_head_owner_attestation": True,
        "waives_existing_checks": False,
    }
    policy = catalog["unified_scope_policy"]
    if (catalog.get("contract") != GRANT_CATALOG_CONTRACT
            or catalog.get("default_policy") != "deny"
            or type(policy) is not dict
            or set(policy) != set(expected)
            or any(type(policy[k]) is not type(v) or policy[k] != v
                   for k, v in expected.items())):
        fail("REPOSITORY_UNIFIED_SCOPE_POLICY_INVALID")
    validate_repository_policy(base)
    if not validate_scope_paths(changed):
        fail("REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")
    if type(pr_number) is not int or pr_number <= 0:
        fail("REPOSITORY_UNIFIED_SCOPE_PR_REQUIRED")
    root_changes = sorted(set(changed) & SENSITIVE_REPOSITORY_ROOT_PATHS)
    return {
        "contract": CONTRACT,
        "ready": True,
        "mode": "unified_repository_qualification",
        "base_sha": base,
        "head_sha": head,
        "head_branch": head_branch,
        "changed_file_count": len(changed),
        "feature_id": "",
        "forbidden": [],
        "immutable_changed": [],
        "repository_root_changes": root_changes,
        "scope_policy_source": "base",
        "scope_policy_contract": policy["contract"],
        "owner_attestation_required": True,
        "owner_attestation_scope": "exact_head",
        "trusted_verifier_source": "base",
        "pull_request_code_executed": False,
        "repository_path_eligibility_is_authorizing": False,
    }


def verify_scope(base: str, head: str, head_branch: str, pr_number: int,
                 changed: list[str]) -> dict:
    """Apply trusted baseline policy to the same discovered inventory."""
    catalog = load_json_at(base, GRANT_CATALOG_PATH)
    unified = unified_repository_scope(base, head, head_branch, pr_number, changed, catalog)
    if unified is not None:
        return unified
    match = FEATURE_BRANCH_RE.match(head_branch)
    if not match:
        root_changes = sorted(
            p for p in changed
            if p in SENSITIVE_REPOSITORY_ROOT_PATHS
        )
        if root_changes:
            bootstrap_branch_match = head_branch == BOOTSTRAP_ROOT_BRANCH
            bootstrap = bootstrap_branch_match and int(pr_number or 0) == BOOTSTRAP_PR_NUMBER
            if bootstrap_branch_match and not bootstrap:
                fail("REPOSITORY_BOOTSTRAP_PR_MISMATCH:" + str(pr_number or 0))
            # A baseline-owned PR binding remains mandatory for protected roots.
            # Only its ordinary additions may evolve under baseline-owned policy.
            # PR-supplied changes to this catalog cannot self-authorize.
            catalog = load_json_at(base, GRANT_CATALOG_PATH)
            mixed_scope = sorted(p for p in changed if p not in SENSITIVE_REPOSITORY_ROOT_PATHS)
            scope = {
                "protected_root_paths": root_changes,
                "outside_root_inventory": mixed_scope,
                "mixed_scope_detected": bool(mixed_scope),
                "scope_inventory_source": "base",
                "owner_attestation_required": True,
                "owner_attestation_scope": "exact_head",
                "relationship_discovery_grants_authority": False,
                "required_reviews": ["GOVERNANCE_SCOPE_AND_BRANCH_REVIEW",
                                     "EXACT_HEAD_OWNER_ATTESTATION_REQUIRED",
                                     "INDEPENDENT_FEATURE_BOUNDARY_REQUIRED"],
            }
            if mixed_scope:
                scope["required_reviews"].append("MIXED_SCOPE_REVIEW_REQUIRED")
            try:
                reviewed_mixed, binding_kind = reviewed_mixed_scope(
                    catalog, head_branch, pr_number, changed)
                scope["mixed_review_binding"] = binding_kind
                if binding_kind == "baseline_policy_scope_extension":
                    approved = next(row["exact_paths"] for row in
                                    catalog["reviewed_mixed_integration_prs"]
                                    if row.get("branch") == head_branch
                                    and row.get("pull_request") == pr_number)
                    scope["scope_extension_policy_source"] = "base"
                    scope["scope_extension_added_paths"] = sorted(set(changed) - set(approved))
                if not (bootstrap or head_branch.startswith("chore/governance-")
                        or head_branch.startswith("gov/") or reviewed_mixed):
                    fail("REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN:" + head_branch)
                if mixed_scope and not reviewed_mixed:
                    fail("REPOSITORY_GOVERNANCE_SCOPE_MIXED:" + ",".join(mixed_scope))
                if reviewed_mixed and (not mixed_scope or not root_changes):
                    fail("REPOSITORY_MIXED_INTEGRATION_SCOPE_INCOMPLETE")
            except RuntimeError as exc:
                raise GovernanceScopeError(str(exc), scope) from exc
            return {
                "contract": CONTRACT,
                "ready": True,
                "mode": ("repository_governance_bootstrap" if bootstrap else
                         "reviewed_mixed_integration" if reviewed_mixed else
                         "repository_governance_change"),
                "base_sha": base,
                "head_sha": head,
                "head_branch": head_branch,
                "changed_file_count": len(changed),
                "feature_id": "",
                "forbidden": [],
                "immutable_changed": root_changes,
                "repository_root_changes": root_changes,
                "governance_scope": scope,
                "owner_attestation_required": True,
                "owner_attestation_scope": "exact_head",
                "bootstrap_exception": bootstrap,
                "bootstrap_branch": BOOTSTRAP_ROOT_BRANCH if bootstrap else "",
                "bootstrap_pr_number": BOOTSTRAP_PR_NUMBER if bootstrap else 0,
                "trusted_verifier_source": "base",
                "pull_request_code_executed": False,
            }
        return {
            "contract": CONTRACT,
            "ready": True,
            "mode": "non_feature_branch",
            "base_sha": base,
            "head_sha": head,
            "head_branch": head_branch,
            "changed_file_count": len(changed),
            "feature_id": "",
            "forbidden": [],
            "immutable_changed": [],
            "repository_root_changes": [],
            "owner_attestation_required": False,
            "trusted_verifier_source": "base",
            "pull_request_code_executed": False,
        }

    feature_id = match.group("feature_id")
    branch_kind = match.group("kind")
    validate_repository_policy(base)
    feature_json_path = find_feature_json(head, feature_id)
    feature = load_json_at(head, feature_json_path)
    feature_dir = str(feature.get("feature_directory") or "").strip().rstrip("/")
    status = str(feature.get("status") or "").strip()
    grant = feature_grant(base, feature_id)
    integration_hubs = list(grant.get("integration_hubs") or [])
    integration_binding = next(
        (row for row in integration_hubs if str(row.get("branch") or "") == head_branch),
        None,
    )
    if integration_binding is not None and int(pr_number or 0) != int(integration_binding.get("pull_request") or 0):
        fail(
            "INTEGRATION_HUB_PR_MISMATCH:"
            + head_branch
            + ":expected="
            + str(integration_binding.get("pull_request"))
            + ":observed="
            + str(pr_number or 0)
        )
    granted_feature_dir = str(grant.get("feature_directory") or "").strip().rstrip("/")
    if not granted_feature_dir or feature_dir != granted_feature_dir:
        fail(f"FEATURE_DIRECTORY_NOT_GRANTED:metadata={feature_dir!r}:grant={granted_feature_dir!r}")
    expected_prefix = f"{FEATURE_DIRECTORY_ROOT}{feature_id}-"
    if not feature_dir.startswith(expected_prefix):
        fail(f"FEATURE_DIRECTORY_OUTSIDE_ID_NAMESPACE:{feature_dir!r}")
    if feature_json_path != feature_dir + "/feature.json":
        fail("FEATURE_DIRECTORY_METADATA_PATH_MISMATCH")
    allowed_branch_kinds = set(str(x) for x in (grant.get("allowed_branch_kinds") or []))
    if branch_kind not in allowed_branch_kinds:
        fail(f"FEATURE_BRANCH_KIND_NOT_GRANTED:{branch_kind}")

    binding = feature.get("implementation_boundary_policy") or {}
    expected_binding = {
        "contract": BINDING_CONTRACT,
        "policy_contract": REPOSITORY_POLICY_CONTRACT,
        "policy_path": REPOSITORY_POLICY_PATH,
        "skill_inventory_source": SKILL_INVENTORY_SOURCE,
        "grant_catalog_path": GRANT_CATALOG_PATH,
        "cross_feature_dependencies_are_exact": True,
        "mutable_metadata_cannot_widen_policy": True,
        "repository_governance_files_are_immutable": True,
    }
    if binding != expected_binding:
        fail("FEATURE_BOUNDARY_BINDING_DRIFT")

    expected_branch_policy = {
        "contract": "mad4b.feature-implementation-branch-policy.v2",
        "implementation_prefixes": [f"feat/{feature_id}-", f"fix/{feature_id}-"],
        "specification_maintenance_prefixes": [f"spec/{feature_id}-"],
        "requires_exact_pr_base_ancestry": True,
        "mutable_metadata_cannot_widen_policy": True,
    }
    if feature.get("implementation_branch_policy") != expected_branch_policy:
        fail("FEATURE_BRANCH_POLICY_DRIFT")

    skill_manifest = load_json_at(head, SKILL_INVENTORY_SOURCE)
    if skill_manifest.get("contract") != "mad4b.skill-seed-manifest.v1":
        fail("SKILL_INVENTORY_CONTRACT_INVALID")
    skill_names = {
        str(row.get("name") or "")
        for row in skill_manifest.get("skills", [])
        if isinstance(row, dict) and row.get("name")
    }

    cross = list(feature.get("cross_feature_contract_dependencies") or [])
    if len(cross) != len(set(cross)):
        fail("DUPLICATE_CROSS_FEATURE_DEPENDENCY")
    granted_cross = sorted(str(x) for x in (grant.get("cross_feature_exact_paths") or []))
    if sorted(cross) != granted_cross:
        fail("CROSS_FEATURE_DEPENDENCY_GRANT_DRIFT")

    immutable = sorted(
        p for p in changed
        if p in IMMUTABLE_FEATURE_PATHS or p in GOVERNANCE_SUPPORT_PATHS
    )
    if immutable:
        fail("REPOSITORY_ROOT_OF_TRUST_CHANGED_FROM_FEATURE:" + ",".join(immutable))
    self_certifying = sorted(
        p for p in changed
        if p in set(str(x) for x in (grant.get("self_certifying_paths_forbidden") or []))
    )
    if self_certifying:
        fail("SELF_CERTIFYING_RELEASE_CRITICAL_CHANGE:" + ",".join(self_certifying))

    allowed_prefixes = tuple(str(x) for x in (grant.get("allowed_path_prefixes") or []))
    allowed_exact = set(str(x) for x in (grant.get("allowed_exact_paths") or []))
    granted_cross_set = set(granted_cross)

    def feature_owned(path: str) -> bool:
        return path in allowed_exact or starts_with_any(path, allowed_prefixes)

    def spec_owned(path: str) -> bool:
        if path.startswith(feature_dir + "/"):
            return True
        return path in allowed_exact and (
            path == f".github/workflows/feature-{feature_id}-spec-ci.yml"
            or path == f".github/workflows/feature-{feature_id}-pre-staging-hybrid-audit.yml"
            or path == "tools/mad4b_pre_staging_hybrid_audit.py"
            or "/skills/" in path
        )

    if status == "specification":
        if branch_kind != "spec":
            fail(f"FEATURE_STATUS_BRANCH_MISMATCH:status={status}:branch_kind={branch_kind}")
        forbidden = [p for p in changed if not spec_owned(p)]
        mode = "specification"
    elif status == "implementation":
        if integration_binding is not None:
            forbidden = [p for p in changed if not feature_owned(p) and p not in granted_cross_set]
            undeclared = [
                p for p in changed
                if p.startswith("specs/")
                and not p.startswith(feature_dir + "/")
                and p not in granted_cross_set
            ]
            if undeclared:
                fail("UNDECLARED_CROSS_FEATURE_CHANGE:" + ",".join(sorted(undeclared)))
            mode = "implementation_integration_hub"
        elif branch_kind in {"feat", "fix"}:
            forbidden = [p for p in changed if not feature_owned(p) and p not in granted_cross_set]
            undeclared = [
                p for p in changed
                if p.startswith("specs/")
                and not p.startswith(feature_dir + "/")
                and p not in granted_cross_set
            ]
            if undeclared:
                fail("UNDECLARED_CROSS_FEATURE_CHANGE:" + ",".join(sorted(undeclared)))
            mode = "implementation"
        elif branch_kind == "spec":
            forbidden = [p for p in changed if not spec_owned(p)]
            mode = "implementation_spec_maintenance"
        else:
            fail(f"IMPLEMENTATION_BRANCH_MISMATCH:{head_branch}")
    else:
        fail(f"UNKNOWN_FEATURE_STATUS:{status!r}")

    if forbidden:
        fail("FORBIDDEN_CHANGE:" + ",".join(sorted(forbidden)))

    return {
        "contract": CONTRACT,
        "ready": True,
        "mode": mode,
        "base_sha": base,
        "head_sha": head,
        "head_branch": head_branch,
        "feature_id": feature_id,
        "feature_json": feature_json_path,
        "changed_file_count": len(changed),
        "skill_inventory_count": len(skill_names),
        "cross_feature_dependency_count": len(cross),
        "grant_catalog_path": GRANT_CATALOG_PATH,
        "grant_source": "base",
        "allowed_path_prefix_count": len(allowed_prefixes),
        "allowed_exact_path_count": len(allowed_exact),
        "self_certifying_paths_forbidden": sorted(str(x) for x in (grant.get("self_certifying_paths_forbidden") or [])),
        "forbidden": [],
        "immutable_changed": [],
        "trusted_verifier_source": "base",
        "pull_request_code_executed": False,
        "repository_governance_files_are_immutable": True,
        "owner_attestation_required": False,
        "integration_hub": integration_binding is not None,
        "integration_hub_pr_number": int(integration_binding.get("pull_request") or 0) if integration_binding is not None else 0,
    }


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True)
    ap.add_argument("--head", required=True)
    ap.add_argument("--head-branch", required=True)
    ap.add_argument("--pr-number", type=int, default=0)
    ap.add_argument("--output", type=Path)
    args = ap.parse_args()
    try:
        result = verify(args.base, args.head, args.head_branch, args.pr_number)
    except (RuntimeError, subprocess.CalledProcessError) as exc:
        result = {
            "contract": CONTRACT,
            "ready": False,
            "base_sha": args.base,
            "head_sha": args.head,
            "head_branch": args.head_branch,
            "failure_reason": str(exc),
            "trusted_verifier_source": "base",
            "pull_request_code_executed": False,
        }
        if isinstance(exc, GovernanceScopeError):
            result["governance_scope"] = exc.scope
        inventory = getattr(exc, "qualification_inventory", None)
        if inventory is not None:
            result["qualification_inventory"] = inventory
            result["qualification_state"] = {
                "contract": "mad4b.repository-qualification-state.v1",
                "inventory_status": "complete",
                "boundary_status": "fail",
                "owner_attestation_verified_here": False,
                "required_ci_verified_here": False,
                "merge_authorized": False,
                "production_authorized": False,
            }
        if args.output:
            args.output.write_text(json.dumps(result, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        print("FEATURE_BOUNDARY: FAIL:", exc)
        return 1
    if args.output:
        args.output.write_text(json.dumps(result, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    print("FEATURE_BOUNDARY: PASS")
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
