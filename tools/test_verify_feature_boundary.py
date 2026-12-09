#!/usr/bin/env python3
from __future__ import annotations

import ast
import importlib.util
import re
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
SPEC = importlib.util.spec_from_file_location("verify_feature_boundary", HERE / "verify_feature_boundary.py")
mod = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(mod)

BASE = "b" * 40
HEAD = "h" * 40
BRANCH = "feat/007-example"
FEATURE_PATH = "specs/007-content-intelligence-workflow-platform/feature.json"

POLICY = {
    "contract": "mad4b.repository-governance-policy.v1",
    "target_branch": "master",
    "single_owner_safety": {
        "owner_attestation_remains_exact_sha_scoped": True,
        "attestation_stale_on_descendant": True,
    },
}
GRANT_CATALOG = {
    "contract": "mad4b.repository-feature-boundary-grants.v1",
    "default_policy": "deny",
    "grants": {
        "007": {
            "feature_directory": "specs/007-content-intelligence-workflow-platform",
            "allowed_branch_kinds": ["feat", "fix", "spec"],
            "allowed_path_prefixes": [
                "specs/007-content-intelligence-workflow-platform/",
                "wp-content/plugins/mad4b-site-control-plane/",
            ],
            "allowed_exact_paths": [
                ".github/workflows/feature-007-spec-ci.yml",
                "tools/mad4b_recovery_plane.py",
            ],
            "cross_feature_exact_paths": [
                "specs/006-agent-governed-reversible-control-plane/data-model.md",
            ],
            "self_certifying_paths_forbidden": [
                ".github/workflows/mad4b-site-control-plane.yml",
                ".github/workflows/mad4b-control-plane-package.yml",
            ],
            "repository_governance_mutation_allowed": False,
            "metadata_cannot_widen_grant": True,
            "release_critical_workflows_must_be_baseline_owned": True,
            "integration_hubs": [
                {
                    "branch": "spec/007-competitive-experience-20261006",
                    "pull_request": 258,
                    "mode": "implementation",
                }
            ],
        }
    },
}
FEATURE = {
    "feature_id": "007",
    "feature_directory": "specs/007-content-intelligence-workflow-platform",
    "status": "implementation",
    "implementation_boundary_policy": {
        "contract": "mad4b.feature-boundary-binding.v2",
        "policy_contract": "mad4b.repository-governance-policy.v1",
        "policy_path": ".github/mad4b-repository-governance-policy.json",
        "skill_inventory_source": "wp-content/plugins/mad4b-site-control-plane/config/skill-seed-manifest.json",
        "grant_catalog_path": ".github/mad4b-feature-boundary-grants.json",
        "cross_feature_dependencies_are_exact": True,
        "mutable_metadata_cannot_widen_policy": True,
        "repository_governance_files_are_immutable": True,
    },
    "implementation_branch_policy": {
        "contract": "mad4b.feature-implementation-branch-policy.v2",
        "implementation_prefixes": ["feat/007-", "fix/007-"],
        "specification_maintenance_prefixes": ["spec/007-"],
        "requires_exact_pr_base_ancestry": True,
        "mutable_metadata_cannot_widen_policy": True,
    },
    "cross_feature_contract_dependencies": [
        "specs/006-agent-governed-reversible-control-plane/data-model.md",
    ],
}
SKILLS = {
    "contract": "mad4b.skill-seed-manifest.v1",
    "skills": [{"name": "wordpress-brand-context-builder"}],
}

def fake_load(ref, path):
    if path == mod.REPOSITORY_POLICY_PATH:
        return POLICY
    if path == mod.GRANT_CATALOG_PATH:
        return GRANT_CATALOG
    if path == FEATURE_PATH:
        return FEATURE
    if path == mod.SKILL_INVENTORY_SOURCE:
        return SKILLS
    raise AssertionError(path)

def run_case(changed, *, feature=None, grant_catalog=None, expect_error=None, branch=BRANCH, pr_number=0):
    current_feature = feature if feature is not None else FEATURE
    current_grants = grant_catalog if grant_catalog is not None else GRANT_CATALOG

    def loader(ref, path):
        if path == mod.REPOSITORY_POLICY_PATH:
            return POLICY
        if path == mod.GRANT_CATALOG_PATH:
            return current_grants
        if path == FEATURE_PATH:
            return current_feature
        if path == mod.SKILL_INVENTORY_SOURCE:
            return SKILLS
        raise AssertionError(path)

    with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0, stdout="", stderr="")), \
         patch.object(mod, "run", return_value=""), \
         patch.object(mod, "changed_paths", return_value=list(changed)), \
         patch.object(mod, "find_feature_json", return_value=FEATURE_PATH), \
         patch.object(mod, "load_json_at", side_effect=loader):
        try:
            result = mod.verify(BASE, HEAD, branch, pr_number)
        except RuntimeError as exc:
            if expect_error is None:
                raise
            if expect_error not in str(exc):
                raise AssertionError(f"expected {expect_error!r}, got {exc!r}") from exc
            return
        if expect_error is not None:
            raise AssertionError(f"expected failure {expect_error!r}, got PASS: {result}")
        assert result["ready"] is True
        assert result["trusted_verifier_source"] == "base"
        assert result["pull_request_code_executed"] is False
        if result.get("mode") in {"specification", "implementation", "implementation_spec_maintenance", "implementation_integration_hub"}:
            assert result["grant_source"] == "base"
        else:
            assert "grant_source" not in result
        return result

run_case([
    "specs/007-content-intelligence-workflow-platform/feature.json",
    "wp-content/plugins/mad4b-site-control-plane/includes/example.php",
    ".github/workflows/feature-007-spec-ci.yml",
    "specs/006-agent-governed-reversible-control-plane/data-model.md",
])

integration = run_case(
    [
        "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/tasks.md",
        "wp-content/plugins/mad4b-site-control-plane/includes/example.php",
        ".github/workflows/feature-007-spec-ci.yml",
    ],
    branch="spec/007-competitive-experience-20261006",
    pr_number=258,
)
assert integration["mode"] == "implementation_integration_hub"
assert integration["integration_hub"] is True
assert integration["integration_hub_pr_number"] == 258

run_case(
    ["wp-content/plugins/mad4b-site-control-plane/includes/example.php"],
    branch="spec/007-competitive-experience-20261006",
    pr_number=259,
    expect_error="INTEGRATION_HUB_PR_MISMATCH",
)

run_case(
    ["wp-content/plugins/mad4b-site-control-plane/includes/example.php"],
    branch="spec/007-other-maintenance",
    pr_number=258,
    expect_error="FORBIDDEN_CHANGE",
)

run_case(
    [".github/mad4b-repository-governance-policy.json"],
    expect_error="REPOSITORY_ROOT_OF_TRUST_CHANGED_FROM_FEATURE",
)

run_case(
    [
        "wp-content/plugins/mad4b-site-control-plane/tests/"
        "repository-governance-bootstrap-tool-contract.py"
    ],
    expect_error="REPOSITORY_ROOT_OF_TRUST_CHANGED_FROM_FEATURE",
)

run_case(
    [".github/workflows/mad4b-site-control-plane.yml"],
    expect_error="SELF_CERTIFYING_RELEASE_CRITICAL_CHANGE",
)

widened = dict(FEATURE)
widened["cross_feature_contract_dependencies"] = list(FEATURE["cross_feature_contract_dependencies"]) + [
    ".github/workflows/ungranted.yml"
]
run_case(
    ["specs/007-content-intelligence-workflow-platform/feature.json"],
    feature=widened,
    expect_error="CROSS_FEATURE_DEPENDENCY_GRANT_DRIFT",
)

bad_catalog = dict(GRANT_CATALOG)
bad_catalog["default_policy"] = "allow"
run_case(
    ["specs/007-content-intelligence-workflow-platform/feature.json"],
    grant_catalog=bad_catalog,
    expect_error="FEATURE_BOUNDARY_GRANT_DEFAULT_MUST_DENY",
)

bad_binding = dict(FEATURE)
bad_binding["implementation_boundary_policy"] = dict(FEATURE["implementation_boundary_policy"])
bad_binding["implementation_boundary_policy"]["policy_path"] = ".github/feature-owned-policy.json"
run_case(
    ["specs/007-content-intelligence-workflow-platform/feature.json"],
    feature=bad_binding,
    expect_error="FEATURE_BOUNDARY_BINDING_DRIFT",
)

governance_result = run_case(
    [".github/workflows/mad4b-release-verdict.yml"],
    branch="chore/governance-release-root-hardening",
)
# run_case returns None only for expected failures; repeat directly for result assertions.
with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0, stdout="", stderr="")), \
     patch.object(mod, "run", return_value=""), \
     patch.object(mod, "changed_paths", return_value=[".github/workflows/mad4b-release-verdict.yml"]), \
     patch.object(mod, "load_json_at", side_effect=fake_load):
    governance_result = mod.verify(BASE, HEAD, "chore/governance-release-root-hardening")
assert governance_result["mode"] == "repository_governance_change"
assert governance_result["owner_attestation_required"] is True
assert governance_result["pull_request_code_executed"] is False

run_case(
    [
        ".github/workflows/mad4b-release-verdict.yml",
        "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php",
    ],
    branch="chore/governance-release-root-hardening",
    expect_error="REPOSITORY_GOVERNANCE_SCOPE_MIXED",
)

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0, stdout="", stderr="")), \
     patch.object(mod, "run", return_value=""), \
     patch.object(mod, "changed_paths", return_value=["tools/test_verify_feature_boundary.py"]), \
     patch.object(mod, "load_json_at", side_effect=fake_load):
    governance_test_only = mod.verify(BASE, HEAD, "chore/governance-test-hardening")
assert governance_test_only["mode"] == "repository_governance_change"
assert governance_test_only["owner_attestation_required"] is True

run_case(
    [".github/workflows/mad4b-release-verdict.yml"],
    branch="chore/ordinary-maintenance",
    expect_error="REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN",
)

for protected_root in [
    ".github/mad4b-master-ruleset-template.json",
    ".github/workflows/mad4b-governance-remote-apply.yml",
    "tools/Apply-Mad4bMasterRuleset.ps1",
    "tools/verify_feature_boundary_bootstrap_transition.py",
    "tools/verify_repository_ruleset_template.py",
    "tools/verify_repository_ruleset_restore.py",
    "tools/build_repository_ruleset_attestation.py",
    "tools/publish_repository_ruleset_attestation.py",
    "tools/capture_exact_head_action_jobs.py",
]:
    run_case(
        [protected_root],
        branch="chore/ordinary-maintenance",
        expect_error="REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN",
    )

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
     patch.object(mod, "run", return_value=""), \
     patch.object(mod, "changed_paths", return_value=[".github/workflows/mad4b-release-verdict.yml"]), \
     patch.object(mod, "load_json_at", side_effect=fake_load):
    bootstrap = mod.verify(BASE, HEAD, mod.BOOTSTRAP_ROOT_BRANCH, mod.BOOTSTRAP_PR_NUMBER)
assert bootstrap["mode"] == "repository_governance_bootstrap"
assert bootstrap["bootstrap_exception"] is True
assert bootstrap["owner_attestation_required"] is True
assert bootstrap["bootstrap_pr_number"] == 66

run_case(
    [".github/workflows/mad4b-release-verdict.yml"],
    branch=mod.BOOTSTRAP_ROOT_BRANCH,
    pr_number=67,
    expect_error="REPOSITORY_BOOTSTRAP_PR_MISMATCH",
)

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0, stdout="", stderr="")), \
     patch.object(mod, "run", return_value=""), \
     patch.object(mod, "changed_paths", return_value=["README.md"]), \
     patch.object(mod, "load_json_at", side_effect=fake_load):
    ordinary = mod.verify(BASE, HEAD, "chore/documentation")
assert ordinary["mode"] == "non_feature_branch"
assert ordinary["owner_attestation_required"] is False

# Superseded PR CI must be cancelled when the head changes, but the surviving
# check still certifies its immutable source head. Keep event and PR lanes separate.
evidence_workflows = [
    "mad4b-context-authority.yml",
    "mad4b-site-control-plane.yml",
    "feature-007-critical-kernel.yml",
    "mad4b-live-acceptance-evidence.yml",
    "mad4b-control-plane-package.yml",
    "mad4b-feature-boundary-root.yml",
    "mad4b-release-verdict.yml",
    "mad4b-repository-governance.yml",
]

def evidence_concurrency_key(workflow, sha, event, pr=276):
    text = (HERE.parent / ".github/workflows" / workflow).read_text(encoding="utf-8")
    group = re.search(r"^  group: (.+)$", text, re.M)
    assert group is not None, "missing evidence concurrency group: " + workflow
    contexts = {
        "github.event.pull_request.number": str(pr or ""),
        "github.event.pull_request.number || github.ref": str(pr or "refs/heads/master"),
        "github.event_name": event,
        "github.event.pull_request.head.sha || github.ref": sha if pr else "refs/heads/master",
    }
    return re.sub(
        r"\$\{\{\s*(.*?)\s*\}\}",
        lambda match: contexts[match.group(1)],
        group.group(1),
    ).lower()

for workflow in evidence_workflows:
    workflow_source = (HERE.parent / ".github/workflows" / workflow).read_text(encoding="utf-8")
    group_line = re.search(r"^  group: (.+)$", workflow_source, re.M)
    assert group_line is not None, workflow
    assert "github.event.pull_request.head.sha" not in group_line.group(1), workflow
    assert "cancel-in-progress: true" in workflow_source, workflow
for workflow in evidence_workflows:
    current = evidence_concurrency_key(workflow, "b" * 40, "pull_request")
    # The same PR/workflow/event now shares one lane across successive commits;
    # obsolete queued checks are superseded while each run's source evidence
    # remains pinned to the immutable head SHA at checkout.
    assert current == evidence_concurrency_key(workflow, "a" * 40, "pull_request"), workflow
    assert current != evidence_concurrency_key(workflow, "b" * 40, "pull_request_target"), workflow
    assert current != evidence_concurrency_key(workflow, "b" * 40, "pull_request", pr=277), workflow
    assert current == evidence_concurrency_key(workflow, "b" * 40, "pull_request"), workflow
    # Preserve one master-push lane, including publishing jobs, across source heads.
    assert evidence_concurrency_key(workflow, "b" * 40, "push", pr=0) == evidence_concurrency_key(
        workflow, "a" * 40, "push", pr=0
    ), workflow
assert len({evidence_concurrency_key(workflow, "b" * 40, "pull_request") for workflow in evidence_workflows}) == len(evidence_workflows)

# Release Verdict and Critical Kernel must agree on the path universe that
# requires the schema critical check. Critical workflow files are governance
# inputs: they must self-certify on pull requests, but they must not promote a
# workflow-only change into full-runtime scope.
release_verdict_text = (HERE.parent / ".github/workflows/mad4b-release-verdict.yml").read_text(encoding="utf-8")
critical_kernel_text = (HERE.parent / ".github/workflows/feature-007-critical-kernel.yml").read_text(encoding="utf-8")
critical_workflows_declaration = re.search(
    r"critical_trigger_workflows = \[(.*?)\]\s*critical_workflow_guard_jobs =",
    release_verdict_text,
    re.S,
)
guard_mapping_declaration = re.search(
    r"critical_workflow_guard_jobs = \{(.*?)\}\s*if set\(critical_workflow_guard_jobs\)",
    release_verdict_text,
    re.S,
)
runtime_paths_declaration = re.search(
    r"full_runtime_trigger_paths = \[(.*?)\]",
    release_verdict_text,
    re.S,
)
assert critical_workflows_declaration is not None, "release verdict critical workflow declaration missing"
assert guard_mapping_declaration is not None, "release verdict critical workflow guard mapping missing"
assert runtime_paths_declaration is not None, "release verdict full-runtime path declaration missing"
critical_trigger_workflows = ast.literal_eval("[" + critical_workflows_declaration.group(1) + "]")
critical_workflow_guard_jobs = ast.literal_eval("{" + guard_mapping_declaration.group(1) + "}")
full_runtime_trigger_paths = ast.literal_eval("[" + runtime_paths_declaration.group(1) + "]")
assert set(critical_workflow_guard_jobs) == set(critical_trigger_workflows), (
    "critical workflow guard mapping drift: "
    + repr(sorted(set(critical_trigger_workflows) ^ set(critical_workflow_guard_jobs)))
)
assert "runtime_patterns = set(full_runtime_trigger_paths)" in release_verdict_text
assert "critical_workflow_changes = sorted(" in release_verdict_text
assert "if path in critical_workflow_guard_jobs" in release_verdict_text
assert "required.extend(critical_workflow_guard_jobs[workflow])" in release_verdict_text
assert "critical_workflow_governance_with_release_evidence" in release_verdict_text
assert "critical_workflow_governance" in release_verdict_text
for workflow in critical_trigger_workflows:
    workflow_text = (HERE.parent / workflow).read_text(encoding="utf-8")
    pull_request_block = workflow_text.split("  pull_request:\n", 1)[1].split("  push:\n", 1)[0]
    assert workflow in pull_request_block, (
        "critical workflow must self-trigger for exact-head PR certification: " + workflow
    )
for trigger_path in full_runtime_trigger_paths:
    assert critical_kernel_text.count(trigger_path) >= 2, (
        "critical-kernel full-runtime trigger parity missing PR+master coverage: " + trigger_path
    )

# Governance-only changes that repair Critical Kernel trigger parity must not
# self-deadlock Release Verdict by being promoted to full-runtime scope.
release_evidence_declaration = re.search(
    r"release_evidence_paths = \{(.*?)\}\s*runtime_patterns",
    release_verdict_text,
    re.S,
)
assert release_evidence_declaration is not None, "release verdict evidence-path declaration missing"
release_evidence_paths = ast.literal_eval("{" + release_evidence_declaration.group(1) + "}")
governance_parity_paths = {
    ".github/workflows/feature-007-critical-kernel.yml",
    ".github/workflows/mad4b-release-verdict.yml",
    ".github/workflows/mad4b-feature-boundary-root.yml",
    "tools/test_verify_feature_boundary.py",
}
assert governance_parity_paths.issubset(release_evidence_paths), (
    "release verdict governance parity paths must remain release-evidence scoped: "
    + repr(sorted(governance_parity_paths - release_evidence_paths))
)

# The exact PR #260 Integration Hub boundary repair must not wait for runtime
# package/live-evidence jobs that cannot trigger on this governance-only file set.
assert "integration_hub_boundary_repair_branch = 'gov/feature-007-integration-hub-boundary-20261006'" in release_verdict_text
assert "integration_hub_boundary_repair_expected_base = '3b66989d6f29c104e6f5cd4e7018766214ce8c84'" in release_verdict_text
for path in {
    ".github/mad4b-feature-boundary-grants.json",
    ".github/workflows/mad4b-release-verdict.yml",
    "tools/test_verify_feature_boundary.py",
    "tools/verify_feature_boundary.py",
}:
    assert path in release_verdict_text
assert "os.environ.get('PR_NUMBER', '').strip() == '260'" in release_verdict_text
assert "integration_hub_boundary_repair_bootstrap and set(changed) != integration_hub_boundary_repair_expected_paths" in release_verdict_text
assert "required = ['Repository governance policy', 'Repository feature boundary']" in release_verdict_text
assert "mode = 'integration_hub_boundary_repair_bootstrap'" in release_verdict_text

# Feature Boundary must pin the current trusted target branch, not the historical
# pull-request event base SHA. This keeps strict "branch up to date" rules from
# turning later master commits into false repository-governance scope mixing.
feature_boundary_root_text = (
    HERE.parent / ".github/workflows/mad4b-feature-boundary-root.yml"
).read_text(encoding="utf-8")
assert "BASE_REF: ${{ github.event.pull_request.base.ref }}" in feature_boundary_root_text
assert "EVENT_BASE_SHA: ${{ github.event.pull_request.base.sha }}" in feature_boundary_root_text
assert "\n      BASE_SHA: ${{ github.event.pull_request.base.sha }}\n" not in feature_boundary_root_text
assert "ref: ${{ github.event.pull_request.base.ref }}" in feature_boundary_root_text
assert 'test "$BASE_REF" = "master"' in feature_boundary_root_text
assert '"repos/$GITHUB_REPOSITORY/git/ref/heads/$BASE_REF"' in feature_boundary_root_text
assert 'test "$checked_base_sha" = "$live_base_sha"' in feature_boundary_root_text
assert 'echo "BASE_SHA=$checked_base_sha" >> "$GITHUB_ENV"' in feature_boundary_root_text
assert '--base "$BASE_SHA"' in feature_boundary_root_text

# Baseline-owned exact PR binding admits mixed implementation and root changes.
# Wrong PR or branch must remain denied, and generic governance stays isolated.
reviewed_catalog = dict(GRANT_CATALOG)
reviewed_catalog["reviewed_mixed_integration_prs"] = [
    {"branch": "fix/local-source-mcp-prepare-reconcile-20261124", "pull_request": 1097}
]
mixed_paths = [
    ".github/workflows/mad4b-release-verdict.yml",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php",
]
def reviewed_loader(ref, path):
    if path == mod.GRANT_CATALOG_PATH:
        return reviewed_catalog
    return fake_load(ref, path)

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
     patch.object(mod, "changed_paths", return_value=mixed_paths), \
     patch.object(mod, "load_json_at", side_effect=reviewed_loader):
    approved = mod.verify(BASE, HEAD, "fix/local-source-mcp-prepare-reconcile-20261124", 1097)
assert approved["mode"] == "reviewed_mixed_integration"
assert approved["owner_attestation_required"] is True
assert approved["pull_request_code_executed"] is False

for wrong_branch, wrong_pr in [
    ("fix/local-source-mcp-prepare-reconcile-20261124", 1098),
    ("fix/other-integration", 1097),
]:
    with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
         patch.object(mod, "changed_paths", return_value=mixed_paths), \
         patch.object(mod, "load_json_at", side_effect=reviewed_loader):
        try:
            mod.verify(BASE, HEAD, wrong_branch, wrong_pr)
        except RuntimeError as error:
            assert "REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN" in str(error)
        else:
            raise AssertionError("Unbound mixed integration must be denied")

# An independently reviewed exact-path binding narrows the existing grant.
scoped_catalog = dict(GRANT_CATALOG)
scoped_catalog["reviewed_mixed_integration_prs"] = [
    {"branch": "ci/scoped-example", "pull_request": 1234, "exact_paths": mixed_paths}
]
scoped = run_case(mixed_paths, branch="ci/scoped-example", pr_number=1234,
                  grant_catalog=scoped_catalog)
assert scoped["owner_attestation_required"] is True
assert scoped["governance_scope"]["mixed_review_binding"] == "exact_path_binding"
assert scoped["governance_scope"]["relationship_discovery_grants_authority"] is False

for changed in (mixed_paths + ["tools/unreviewed.py"], mixed_paths[:1]):
    run_case(changed, branch="ci/scoped-example", pr_number=1234,
             grant_catalog=scoped_catalog,
             expect_error="REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")

run_case(mixed_paths, branch="ci/scoped-example", pr_number=1235,
         grant_catalog=scoped_catalog,
         expect_error="REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN")

duplicate_catalog = dict(scoped_catalog)
duplicate_catalog["reviewed_mixed_integration_prs"] = (
    scoped_catalog["reviewed_mixed_integration_prs"] * 2)
run_case(mixed_paths, branch="ci/scoped-example", pr_number=1234,
         grant_catalog=duplicate_catalog,
         expect_error="REPOSITORY_MIXED_INTEGRATION_GRANT_AMBIGUOUS")

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
     patch.object(mod, "changed_paths", return_value=mixed_paths), \
     patch.object(mod, "load_json_at", side_effect=fake_load):
    try:
        mod.verify(BASE, HEAD, "ci/unreviewed", 1234)
    except mod.GovernanceScopeError as error:
        assert error.scope["mixed_scope_detected"] is True
        assert error.scope["outside_root_inventory"] == mixed_paths[1:]
        assert error.scope["mixed_review_binding"] == "no_baseline_binding"
    else:
        raise AssertionError("Unreviewed scope must fail")

with patch.object(mod.subprocess, "check_output",
                  return_value=b"tools/old.py\0tools/new path.py\0") as command:
    assert mod.changed_paths(BASE, HEAD) == ["tools/old.py", "tools/new path.py"]
    assert "--no-renames" in command.call_args.args[0]
    assert "-z" in command.call_args.args[0]

# A single baseline policy admits ordinary additive paths without an additional
# per-file governance PR. This is NOT a new protected-root grant.
evolution_paths = [
    ".github/workflows/mad4b-site-control-plane.yml",
    "wp-content/plugins/mad4b-site-control-plane/includes/class-example.php",
]
evolution_branch = "fix/ordinary-extension-fixture"
evolution_pr = 4321
evolution_catalog = dict(GRANT_CATALOG)
evolution_catalog["reviewed_mixed_integration_prs"] = [
    {"branch": evolution_branch, "pull_request": evolution_pr, "exact_paths": evolution_paths},
]
evolution_catalog["mixed_scope_evolution"] = {
    "contract": "mad4b.mixed-scope-evolution.v1",
    "allowed_added_path_prefixes": [
        "wp-content/plugins/mad4b-site-control-plane/includes/",
        "wp-content/plugins/mad4b-site-control-plane/assets/",
        "wp-content/plugins/mad4b-site-control-plane/config/",
        "wp-content/plugins/mad4b-site-control-plane/tests/",
        "wp-content/plugins/mad4b-site-control-plane/docs/",
        "wp-content/plugins/mad4b-site-control-plane/languages/"
    ],
    "allowed_added_exact_paths": [
        "wp-content/plugins/mad4b-site-control-plane/README.md",
        "wp-content/plugins/mad4b-site-control-plane/MAD4B-RUNTIME-BUILD.txt",
        "governance/production-readiness/capability-coverage.json",
        "specs/007-content-intelligence-workflow-platform/change-slices.json",
        "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/historical-delivery-source-reviews.json"
    ]
}
ordinary_test = "wp-content/plugins/mad4b-site-control-plane/tests/new-regression.php"
ordinary_source = "wp-content/plugins/mad4b-site-control-plane/includes/new-source.php"
historical_review = "specs/007-content-intelligence-workflow-platform/extensions/competitive-experience/historical-delivery-source-reviews.json"
for additions in ([ordinary_test], [ordinary_source], [historical_review],
                  [ordinary_test, ordinary_source, historical_review]):
    evolved = run_case(evolution_paths + additions, branch=evolution_branch,
                       pr_number=evolution_pr, grant_catalog=evolution_catalog)
    assert evolved["mode"] == "reviewed_mixed_integration"
    assert evolved["owner_attestation_required"] is True
    assert evolved["owner_attestation_scope"] == "exact_head"
    assert evolved["governance_scope"]["mixed_review_binding"] == "baseline_policy_scope_extension"
    assert evolved["governance_scope"]["scope_extension_policy_source"] == "base"
    assert evolved["governance_scope"]["scope_extension_added_paths"] == sorted(additions)
    assert evolved["governance_scope"]["relationship_discovery_grants_authority"] is False
    assert evolved["repository_root_changes"] == evolution_paths[:1]
    state = evolved["qualification_state"]
    assert state["boundary_status"] == "pass"
    assert state["owner_attestation_required"] is True
    assert state["owner_attestation_verified_here"] is False
    assert state["required_ci_verified_here"] is False
    assert state["merge_authorized"] is False
    assert state["production_authorized"] is False
unchanged_scope = run_case(evolution_paths, branch=evolution_branch,
                           pr_number=evolution_pr, grant_catalog=evolution_catalog)
assert unchanged_scope["governance_scope"]["mixed_review_binding"] == "exact_path_binding"

for foreign in (
    ".github/workflows/mad4b-release-verdict.yml",
    ".github/workflows/mad4b-control-plane-package.yml",
    ".github/workflows/new-unreviewed.yml",
    ".github/mad4b-feature-boundary-grants.json",
    "tools/verify_feature_boundary.py",
    "tools/unreviewed.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/repository-governance-bootstrap-retirement-contract.py",
    "wp-content/plugins/mad4b-site-control-plane/tests/repository-governance-bootstrap-tool-contract.py",
    "specs/008-unreviewed/feature.json",
    "wp-content/plugins/foreign-plugin/new.php",
    "wp-content/plugins/mad4b-site-control-plane/private/new.php",
):
    run_case(evolution_paths + [foreign], branch=evolution_branch,
             pr_number=evolution_pr, grant_catalog=evolution_catalog,
             expect_error="REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")
for invalid in ("wp-content/plugins/mad4b-site-control-plane/tests/../unsafe.php",
                "wp-content/plugins/mad4b-site-control-plane/tests//unsafe.php"):
    run_case(evolution_paths + [invalid], branch=evolution_branch,
             pr_number=evolution_pr, grant_catalog=evolution_catalog,
             expect_error="REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")
run_case(evolution_paths + [ordinary_test, ordinary_test], branch=evolution_branch,
         pr_number=evolution_pr, grant_catalog=evolution_catalog,
         expect_error="REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")
run_case([evolution_paths[0], ordinary_test], branch=evolution_branch,
         pr_number=evolution_pr, grant_catalog=evolution_catalog,
         expect_error="REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")
for wrong_branch, wrong_pr in ((evolution_branch, evolution_pr + 1),
                               ("fix/unbound-extension", evolution_pr)):
    run_case(evolution_paths + [ordinary_test], branch=wrong_branch,
             pr_number=wrong_pr, grant_catalog=evolution_catalog,
             expect_error="REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN")
without_policy = dict(evolution_catalog)
without_policy.pop("mixed_scope_evolution")
run_case(evolution_paths + [ordinary_test], branch=evolution_branch,
         pr_number=evolution_pr, grant_catalog=without_policy,
         expect_error="REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")

# A root-of-trust policy change cannot be given evolving ordinary scope.
root_catalog = dict(evolution_catalog)
root_paths = [".github/mad4b-feature-boundary-grants.json", evolution_paths[1]]
root_catalog["reviewed_mixed_integration_prs"] = [
    {"branch": evolution_branch, "pull_request": evolution_pr, "exact_paths": root_paths},
]
run_case(root_paths + [ordinary_test], branch=evolution_branch,
         pr_number=evolution_pr, grant_catalog=root_catalog,
         expect_error="REPOSITORY_MIXED_INTEGRATION_EXACT_SCOPE_MISMATCH")
# Invalid policy configuration fails closed, even from a trusted baseline.
for key, value in (("allowed_added_path_prefixes", ["wp-content/plugins/"]),
                   ("allowed_added_exact_paths", [".github/workflows/mad4b-release-verdict.yml"]),
                   ("allowed_added_path_prefixes", [None])):
    invalid_policy = dict(evolution_catalog)
    invalid_policy["mixed_scope_evolution"] = dict(evolution_catalog["mixed_scope_evolution"])
    invalid_policy["mixed_scope_evolution"][key] = value
    run_case(evolution_paths + [ordinary_test], branch=evolution_branch,
             pr_number=evolution_pr, grant_catalog=invalid_policy,
             expect_error="REPOSITORY_MIXED_SCOPE_EVOLUTION_PATHS_INVALID")
print("MIXED_SCOPE_EVOLUTION: PASS (bounded additions, root binding, exact-head review, negative cases)")

# Unified impact evidence applies to every branch type and cannot grant admission.
qualification_paths = [
    ".github/workflows/mad4b-site-control-plane.yml",
    ".github/mad4b-feature-boundary-grants.json",
    "wp-content/plugins/mad4b-site-control-plane/tests/example.php",
    "wp-content/plugins/another-plugin/example.php",
    "specs/007-example/feature.json",
    "governance/production-readiness/capability-coverage.json",
    "tests/fixture.py", "tools/example.py", "docs/example.md", "other.txt",
]
inventory = mod.qualification_inventory(BASE, HEAD, qualification_paths)
assert inventory == mod.qualification_inventory(BASE, HEAD, list(reversed(qualification_paths)))
assert inventory["changed_file_count"] == len(qualification_paths)
assert sorted(p for group in inventory["impact_groups"].values() for p in group) == sorted(qualification_paths)
assert inventory["impact_groups"]["ci_workflow"] == qualification_paths[:1]
assert inventory["impact_groups"]["repository_controls"] == qualification_paths[1:2]
assert inventory["impact_groups"]["plugin:another-plugin"] == qualification_paths[3:4]
assert inventory["authorizing"] is False and inventory["waives_existing_checks"] is False
assert inventory["runtime_certification_inferred"] is False
assert inventory["changed_paths_sha256"] != mod.qualification_inventory(
    BASE, HEAD, qualification_paths[:-1])["changed_paths_sha256"]
for branch in ("fix/ordinary-example", "integration/example", "gov/example"):
    accepted = run_case(["docs/example.md"], branch=branch)
    assert accepted["qualification_inventory"] == mod.qualification_inventory(
        BASE, HEAD, ["docs/example.md"])
    assert accepted["qualification_state"]["merge_authorized"] is False
    assert accepted["qualification_state"]["boundary_status"] == "pass"
for branch in ("fix/unreviewed-example", "integration/unreviewed-example"):
    with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
         patch.object(mod, "changed_paths", return_value=qualification_paths), \
         patch.object(mod, "load_json_at", side_effect=fake_load):
        try:
            mod.verify(BASE, HEAD, branch, 9000)
        except mod.GovernanceScopeError as error:
            assert error.qualification_inventory == inventory
            assert "REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN" in str(error)
        else:
            raise AssertionError("Unified impact inventory must never authorize unreviewed roots")
print("UNIFIED_QUALIFICATION_INVENTORY: PASS (branch-neutral evidence, complete coverage, no admission bypass)")

# A policy adopted on the trusted base removes path-specific admission.
# Independent exact-head owner review remains required even for ordinary paths.
unified_catalog = dict(GRANT_CATALOG)
unified_catalog["unified_scope_policy"] = {
    "contract": "mad4b.repository-unified-scope.v1",
    "mode": "all_repository_paths",
    "authorizing": False,
    "requires_exact_head_owner_attestation": True,
    "waives_existing_checks": False
}
unified_paths = qualification_paths + [
    "wp-content/mu-plugins/new.php",
    "wp-content/plugins/mad4b-commerce/mad4b-commerce.php",
    "wp-content/plugins/mad4b-platform/modules/operations/new.php",
    "ops/company-code-release-v1/catalog/mad4b-release-components.json",
]
for branch in ("fix/007-example", "arbitrary-branch", "gov/example", "spec/999-unbound"):
    for paths in (["README.md"], unified_paths, unified_paths[1:], unified_paths + ["tools/new.py"]):
        result = run_case(paths, branch=branch, pr_number=4321, grant_catalog=unified_catalog)
        assert result["mode"] == "unified_repository_qualification"
        assert result["scope_policy_source"] == "base"
        assert result["forbidden"] == [] and result["immutable_changed"] == []
        assert result["owner_attestation_required"] is True
        assert result["owner_attestation_scope"] == "exact_head"
        assert result["repository_path_eligibility_is_authorizing"] is False
        state = result["qualification_state"]
        assert state["owner_attestation_verified_here"] is False
        assert state["required_ci_verified_here"] is False
        assert state["merge_authorized"] is False
        assert state["production_authorized"] is False
        assert result["qualification_inventory"]["changed_file_count"] == len(paths)
for key, value in (("authorizing", True), ("waives_existing_checks", True),
                   ("requires_exact_head_owner_attestation", False), ("authorizing", 0),
                   ("mode", "unknown")):
    invalid = dict(unified_catalog)
    invalid["unified_scope_policy"] = dict(unified_catalog["unified_scope_policy"])
    invalid["unified_scope_policy"][key] = value
    run_case(unified_paths, branch="any", pr_number=4321, grant_catalog=invalid,
             expect_error="REPOSITORY_UNIFIED_SCOPE_POLICY_INVALID")
run_case(unified_paths, branch="any", pr_number=0, grant_catalog=unified_catalog,
         expect_error="REPOSITORY_UNIFIED_SCOPE_PR_REQUIRED")
for invalid_paths in (["foo/../bar"], ["foo//bar"], ["README.md", "README.md"]):
    run_case(invalid_paths, branch="any", pr_number=4321, grant_catalog=unified_catalog,
             expect_error="REPOSITORY_MIXED_INTEGRATION_OBSERVED_PATHS_INVALID")

def head_only_policy_loader(ref, path):
    if path == mod.GRANT_CATALOG_PATH:
        return unified_catalog if ref == HEAD else GRANT_CATALOG
    return fake_load(ref, path)

with patch.object(mod.subprocess, "run", return_value=SimpleNamespace(returncode=0)), \
     patch.object(mod, "changed_paths", return_value=unified_paths), \
     patch.object(mod, "load_json_at", side_effect=head_only_policy_loader):
    try:
        mod.verify(BASE, HEAD, "arbitrary-branch", 4321)
    except mod.GovernanceScopeError as error:
        assert "REPOSITORY_ROOT_CHANGE_BRANCH_FORBIDDEN" in str(error)
    else:
        raise AssertionError("Untrusted head must not activate the unified policy")

inventory = mod.qualification_inventory(BASE, HEAD, unified_paths)
assert inventory["impact_groups"]["mu_plugins"] == ["wp-content/mu-plugins/new.php"]
assert inventory["impact_groups"]["repository_operations"] == ["ops/company-code-release-v1/catalog/mad4b-release-components.json"]
print("UNIFIED_REPOSITORY_SCOPE: PASS (all paths eligible, exact-head independent review, no self-authorization)")

print("mad4b.repository-feature-boundary.v1: PASS")
