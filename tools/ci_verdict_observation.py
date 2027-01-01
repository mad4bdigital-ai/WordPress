#!/usr/bin/env python3
"""Advisory runtime evidence in Release Verdict; never change admission.

Reuse the exact-head collector's fresh run inventory, not a second polling
loop. A missing, active or failed latest run is not reusable evidence.
"""
from pathlib import Path
import os
from types import SimpleNamespace
if __package__:
    from .ci_gate_groups import execution_summary
    from .ci_runtime_evidence import WORKFLOW, collect
    from .capture_exact_head_action_jobs import CONTRACT
else:
    from ci_gate_groups import execution_summary
    from ci_runtime_evidence import WORKFLOW, collect
    from capture_exact_head_action_jobs import CONTRACT


def observe(report, *, repository, head, branch, event, pr_number, repo=Path("."), collector=collect):
    result = {"contract": "mad4b.ci-verdict-runtime-observation.v1",
              "state": "NOT_OBSERVED", "bindings": [], "affects_release_authority": False,
              "reuse_authorized": False, "skip_authorized": False, "release_authorized": False}
    scope = {"contract": CONTRACT, "repository": repository, "head_sha": head,
             "head_branch": branch, "event_name": event, "pull_request": pr_number,
             "poll_reused_completed_runs": 0, "source": "github_actions_runs_jobs_api"}
    if any(report.get(k) != v for k, v in scope.items()):
        result["state"] = "EXACT_HEAD_OBSERVATION_REQUIRED"
        return result
    # The collector groups only the latest runs within this verified scope.
    # Keep individual failures, active checks and gaps visible even if the
    # runtime pilot is absent. No aggregate supplies authorization.
    if "gate_groups" in report:
        result["gate_groups"] = report["gate_groups"]
        if os.environ.get("GITHUB_STEP_SUMMARY"):
            with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as stream:
                stream.write(execution_summary(result["gate_groups"]))
    canonical_event = "push" if event == "workflow_dispatch" and pr_number == 0 else event
    rows = report.get("run_admission_diagnostics", {}).get("rows", [])
    matches = [r for r in rows if r.get("workflow_path") == WORKFLOW and r.get("event") == canonical_event]
    if not matches:
        result["state"] = "PILOT_WORKFLOW_NOT_TRIGGERED"
        return result
    if len(matches) != 1:
        result["state"] = "AMBIGUOUS_LATEST_RUN"
        return result
    row = matches[0]
    run_id, attempt = row.get("run_id"), row.get("run_attempt")
    if type(run_id) is not int or run_id <= 0 or type(attempt) is not int or attempt <= 0:
        result["state"] = "RUN_IDENTITY_INVALID"
        return result
    result.update(run_id=run_id, run_attempt=attempt)
    if row.get("state") != "COMPLETED_SUCCESS" or row.get("status") != "completed" or row.get("conclusion") != "success":
        result["state"] = "LATEST_RUN_NOT_SUCCESSFUL"
        return result
    args = SimpleNamespace(repo=repo, repository=repository, head=head, branch=branch,
                           event=canonical_event, pr_number=pr_number, run_id=run_id, environment="all")
    try:
        evidence = collector(args)
        bindings = evidence["bindings"]
        if (evidence.get("state") != "SUCCESSFUL_JOB_OBSERVATIONS_BOUND"
            or evidence.get("contract") != "mad4b.ci-runtime-evidence-collection.v1"
            or not isinstance(bindings, list) or len(bindings) != 2
            or any(b.get("source") != head or b.get("run_id") != run_id or
                   b.get("run_attempt") != attempt or b.get("state") != "SUCCESSFUL_JOB_OBSERVATION_BOUND"
                   or any(b.get(k) is not False for k in ("reuse_authorized","skip_authorized","release_authorized"))
                   for b in bindings)
            or len({b.get("job_id") for b in bindings}) != 2
            or len({b.get("artifact_id") for b in bindings}) != 2):
            raise ValueError("BINDING_SCOPE_MISMATCH")
        result.update(state="SUCCESSFUL_JOB_OBSERVATIONS_BOUND", bindings=bindings)
    except Exception as exc:
        # No new release gate; no exception text (which may expose API details).
        result.update(state="OBSERVATION_UNAVAILABLE", error_type=type(exc).__name__)
    return result
