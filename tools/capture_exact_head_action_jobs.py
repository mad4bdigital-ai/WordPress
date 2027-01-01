#!/usr/bin/env python3
"""Capture exact-head GitHub Actions jobs in check-run-compatible shape."""

from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
import time
from pathlib import Path

CONTRACT = "mad4b.exact-head-action-jobs.v2"
MAX_RUN_PAGES = 5
MAX_JOB_PAGES = 5
GH_API_MAX_ATTEMPTS = 6
GH_API_RETRY_BASE_SECONDS = 2
GH_API_RETRY_MAX_SECONDS = 20
GH_API_TRANSIENT_HTTP_STATUSES = frozenset({429, 500, 502, 503, 504})
GH_API_TRANSIENT_ERROR_MARKERS = (
    "server error",
    "timeout",
    "timed out",
    "connection reset",
    "connection refused",
    "tls handshake timeout",
    "temporary failure",
    "unexpected eof",
    "secondary rate limit",
    "rate limit exceeded",
)
TRUSTED_PULL_REQUEST_TARGET_WORKFLOWS = (
    ".github/workflows/mad4b-feature-boundary-root.yml",
)


def gh_api_failure_is_transient(stderr: str) -> bool:
    """Retry only bounded GitHub/network failures; permanent API errors fail closed."""
    normalized = (stderr or "").strip().lower()
    status_match = re.search(r"\bhttp\s+(\d{3})\b", normalized)
    status = int(status_match.group(1)) if status_match else None
    if status in GH_API_TRANSIENT_HTTP_STATUSES:
        return True
    return any(marker in normalized for marker in GH_API_TRANSIENT_ERROR_MARKERS)


def gh_json(endpoint: str):
    """Fetch JSON from GitHub with bounded retry for transient infrastructure failures."""
    command = [
        "gh",
        "api",
        "-H",
        "Accept: application/vnd.github+json",
        endpoint,
    ]
    for attempt in range(1, GH_API_MAX_ATTEMPTS + 1):
        completed = subprocess.run(
            command,
            text=True,
            capture_output=True,
            check=False,
        )
        if completed.returncode == 0:
            return json.loads(completed.stdout)

        stderr = completed.stderr or ""
        if (
            attempt >= GH_API_MAX_ATTEMPTS
            or not gh_api_failure_is_transient(stderr)
        ):
            raise subprocess.CalledProcessError(
                completed.returncode,
                command,
                output=completed.stdout,
                stderr=stderr,
            )

        delay = min(
            GH_API_RETRY_BASE_SECONDS * (2 ** (attempt - 1)),
            GH_API_RETRY_MAX_SECONDS,
        )
        print(
            "GitHub API transient failure; retrying "
            f"attempt={attempt + 1}/{GH_API_MAX_ATTEMPTS} delay_seconds={delay}: "
            f"{stderr.strip()}",
            file=sys.stderr,
        )
        time.sleep(delay)

    raise AssertionError("unreachable GitHub API retry state")


def pull_request_numbers(run: dict) -> list[int]:
    rows = run.get("pull_requests", [])
    if not isinstance(rows, list):
        return []
    numbers = []
    for row in rows:
        if not isinstance(row, dict):
            continue
        try:
            number = int(row.get("number") or 0)
        except (TypeError, ValueError):
            continue
        if number > 0:
            numbers.append(number)
    return sorted(set(numbers))


def canonical_evidence_events(*, event_name: str, pr_number: int) -> tuple[str, ...]:
    """Resolve the only run events trusted for this verdict invocation."""
    event_name = event_name.strip()
    if event_name == "pull_request" and pr_number > 0:
        # Repository Feature Boundary intentionally runs from the trusted base
        # under pull_request_target. It is the only target-event evidence that
        # may join the exact PR's ordinary pull_request evidence.
        return ("pull_request", "pull_request_target")
    if event_name == "push" and pr_number == 0:
        return ("push",)
    if event_name == "workflow_dispatch" and pr_number == 0:
        # Manual verdicts explicitly re-evaluate canonical push evidence for the
        # selected exact branch/SHA. They do not mix workflow_dispatch jobs into
        # release evidence.
        return ("push",)
    return ()


def run_matches_scope(
    run: dict,
    *,
    head_sha: str,
    head_branch: str,
    pr_number: int,
    event_name: str,
) -> bool:
    run_head = str(run.get("head_sha") or "").strip().lower()
    if run_head != head_sha:
        return False

    run_branch = str(run.get("head_branch") or "").strip()
    run_event = str(run.get("event") or "").strip()
    run_path = str(run.get("path") or "").strip()
    associated_prs = pull_request_numbers(run)
    evidence_events = canonical_evidence_events(
        event_name=event_name,
        pr_number=pr_number,
    )

    # Missing/unsupported invocation provenance is never equivalent to
    # head-SHA-only scope. Fail closed instead of silently widening evidence.
    if not evidence_events or run_event not in evidence_events:
        return False

    if pr_number > 0:
        # PR evidence must prove the exact PR association. Branch equality alone
        # is insufficient because GitHub can expose same-SHA pull_request runs
        # with head_branch=master and no pull_requests association.
        if pr_number not in associated_prs:
            return False
        if head_branch and run_branch != head_branch:
            return False
        if run_event == "pull_request_target":
            return run_path in TRUSTED_PULL_REQUEST_TARGET_WORKFLOWS
        return run_event == "pull_request"

    # Push/manual replay evidence is canonical push evidence from the exact
    # selected branch only.
    if head_branch and run_branch != head_branch:
        return False
    return run_event == "push"



def summarize_run_admission(scoped_runs: list[dict], jobs: list[dict]) -> dict:
    """Advisory observation only: never manufacture check evidence or retry a denial."""
    job_counts = {}
    for job in jobs:
        rid = job.get("workflow_run_id")
        job_counts[rid] = job_counts.get(rid, 0) + 1
    latest = {}
    for run in scoped_runs:
        path = run.get("path")
        event = run.get("event")
        rid = run.get("id")
        if not isinstance(path, str) or not path or not isinstance(event, str):
            continue
        if type(rid) is not int or rid <= 0:
            continue
        key = (path, event)
        attempt = run.get("run_attempt", 1)
        if type(attempt) is not int or attempt < 1:
            continue
        order = (rid, attempt)
        if key not in latest or order > latest[key][0]:
            latest[key] = (order, run)
    rows = []
    for (path, event), ((rid, attempt), run) in sorted(latest.items()):
        status, conclusion = run.get("status"), run.get("conclusion")
        count = job_counts.get(rid, 0)
        if status == "completed" and conclusion == "startup_failure":
            state = "STARTUP_FAILURE"
            action = ("REVIEW_ACTIONS_EVENT_POLICY" if event == "pull_request_target"
                      else "REVIEW_STARTUP_DIAGNOSTICS")
        elif status in {"queued", "requested", "waiting", "pending", "in_progress"}:
            state, action = "ACTIVE", "OBSERVE_EXISTING_RUN"
        elif status == "completed" and count == 0:
            state, action = "NO_JOB_EVIDENCE", "REVIEW_MISSING_EVIDENCE"
        elif status == "completed" and conclusion == "success":
            state, action = "COMPLETED_SUCCESS", "REVIEW_EXISTING_JOB_EVIDENCE"
        elif status == "completed" and conclusion in {"failure", "cancelled", "timed_out"}:
            state, action = "TERMINAL_NON_SUCCESS", "REVIEW_NATIVE_RETRY_ELIGIBILITY"
        else:
            state, action = "UNKNOWN", "REVIEW_RUN_STATE"
        rows.append({
            "workflow_path": path, "event": event, "run_id": rid,
            "run_attempt": attempt, "status": status, "conclusion": conclusion,
            "observed_job_count": count, "state": state, "recommended_review": action,
        })
    return {
        "contract": "mad4b.ci-run-admission-observation.v1",
        "rows": rows,
        "policy_cause_verified": False,
        "current_base_verified": False,
        "retry_authorized": False,
        "release_authorized": False,
        "execution_performed": False,
    }



def required_startup_blockers(report: dict, pending_names: list[str]) -> list[dict]:
    """Stop waiting only on a known required workflow's observed startup failure.

    This is a negative-only diagnostic. Final verdict emission still collects
    independent job evidence again and enforces the original release gates.
    """
    if report.get("contract") != CONTRACT or report.get("event_name") != "pull_request":
        return []
    if report.get("scope_mode") != "exact_pr_event_provenance":
        return []
    diagnostic = report.get("run_admission_diagnostics") or {}
    if diagnostic.get("contract") != "mad4b.ci-run-admission-observation.v1":
        return []
    if "Repository feature boundary" not in pending_names:
        return []
    rows = diagnostic.get("rows", [])
    if not isinstance(rows, list):
        return []
    matches = [
        row for row in rows
        if isinstance(row, dict)
        and row.get("workflow_path") == ".github/workflows/mad4b-feature-boundary-root.yml"
        and row.get("event") == "pull_request_target"
    ]
    if len(matches) != 1:
        return []
    row = matches[0]
    if (
        row.get("state") != "STARTUP_FAILURE"
        or row.get("status") != "completed"
        or row.get("conclusion") != "startup_failure"
        or type(row.get("observed_job_count")) is not int
        or row["observed_job_count"] != 0
        or type(row.get("run_id")) is not int
        or row["run_id"] <= 0
    ):
        return []
    return [{
        "required_check": "Repository feature boundary",
        "workflow_path": row["workflow_path"],
        "run_id": row["run_id"],
        "reason": "REQUIRED_WORKFLOW_STARTUP_FAILURE",
        "release_authorized": False,
        "retry_authorized": False,
    }]


def mapped_pr_startup_blockers(report: dict, pending_names: list[str],
                               workflow_jobs: dict) -> list[dict]:
    """Reuse the verdict's existing job inventory for negative-only diagnostics.

    No discovery by names from unrelated runs; ambiguous bindings are ignored.
    Only ordinary exact-PR runs are covered here. The trusted feature-boundary
    event has its separate provenance rule in required_startup_blockers.
    """
    if report.get("contract") != CONTRACT or report.get("event_name") != "pull_request":
        return []
    if report.get("scope_mode") != "exact_pr_event_provenance":
        return []
    diagnostic = report.get("run_admission_diagnostics")
    if not isinstance(diagnostic, dict) or diagnostic.get("contract") != "mad4b.ci-run-admission-observation.v1":
        return []
    rows = diagnostic.get("rows")
    if not isinstance(rows, list) or not isinstance(workflow_jobs, dict):
        return []
    bindings = {}
    for path, names in workflow_jobs.items():
        if (not isinstance(path, str) or not path.startswith(".github/workflows/")
                or "/" in path[len(".github/workflows/"):]
                or not path.endswith((".yml", ".yaml"))
                or not isinstance(names, list)):
            continue
        for name in names:
            if isinstance(name, str) and name and name != "Repository feature boundary":
                bindings.setdefault(name, set()).add(path)
    result = []
    for name in sorted(set(pending_names)):
        candidates = bindings.get(name, set())
        if len(candidates) != 1:
            continue
        path = next(iter(candidates))
        matches = [row for row in rows if isinstance(row, dict)
                   and row.get("workflow_path") == path
                   and row.get("event") == "pull_request"]
        if len(matches) != 1:
            continue
        row = matches[0]
        if (row.get("state") == "STARTUP_FAILURE"
                and row.get("status") == "completed"
                and row.get("conclusion") == "startup_failure"
                and type(row.get("observed_job_count")) is int
                and row["observed_job_count"] == 0
                and type(row.get("run_id")) is int and row["run_id"] > 0):
            result.append({
                "required_check": name, "workflow_path": path,
                "run_id": row["run_id"],
                "reason": "REQUIRED_WORKFLOW_STARTUP_FAILURE",
                "release_authorized": False, "retry_authorized": False,
            })
    return result


def release_startup_diagnostics(report: dict, pending_names: list[str],
                                workflow_jobs: dict) -> dict:
    """Record scoped startup observations; never determine release readiness."""
    blockers = required_startup_blockers(report, pending_names)
    blockers.extend(mapped_pr_startup_blockers(report, pending_names, workflow_jobs))
    return {
        "contract": "mad4b.release-startup-diagnostics.v1",
        "required_startup_blockers": blockers,
        "observation_only": True,
        "policy_cause_verified": False,
        "current_base_verified": False,
        "retry_authorized": False,
        "release_authorized": False,
    }


def reusable_completed_poll_jobs(previous: dict, run: dict, scope: dict) -> list[dict]:
    """Reuse only terminal successful jobs of the same observed run attempt.

    This is an invocation-local polling optimization, not release evidence.
    The final verdict must independently fetch every required job again.
    """
    if not isinstance(previous, dict) or previous.get("contract") != CONTRACT:
        return []
    if any(previous.get(key) != value for key, value in scope.items()):
        return []
    if run.get("status") != "completed" or run.get("conclusion") != "success":
        return []
    rid = run.get("id")
    attempt = run.get("run_attempt", 1)
    if type(rid) is not int or rid < 1 or type(attempt) is not int or attempt < 1:
        return []
    diagnostic = previous.get("run_admission_diagnostics")
    if not isinstance(diagnostic, dict):
        return []
    rows = diagnostic.get("rows")
    if not isinstance(rows, list):
        return []
    matched = [row for row in rows if isinstance(row, dict)
               and row.get("run_id") == rid
               and row.get("run_attempt") == attempt
               and row.get("workflow_path") == run.get("path")
               and row.get("event") == run.get("event")
               and row.get("status") == "completed"
               and row.get("conclusion") == "success"]
    if len(matched) != 1:
        return []
    prior_jobs = previous.get("check_runs")
    if not isinstance(prior_jobs, list):
        return []
    jobs = [job for job in prior_jobs if isinstance(job, dict)
            and job.get("workflow_run_id") == rid]
    if not jobs or len(jobs) != matched[0].get("observed_job_count"):
        return []
    ids = set()
    for job in jobs:
        jid = job.get("id")
        if (type(jid) is not int or jid < 1 or jid in ids
                or not job.get("name") or job.get("status") != "completed"
                or not job.get("conclusion")
                or job.get("run_attempt") != attempt
                or job.get("head_sha") != str(run.get("head_sha") or "").lower()
                or job.get("workflow_path") != run.get("path")
                or job.get("workflow_event") != run.get("event")
                or job.get("workflow_head_branch") != run.get("head_branch")
                or job.get("workflow_pull_requests") != pull_request_numbers(run)):
            return []
        ids.add(jid)
    return jobs


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--repository", required=True)
    parser.add_argument("--head-sha", required=True)
    parser.add_argument(
        "--event",
        required=True,
        choices=("push", "pull_request", "workflow_dispatch"),
        help="Release Verdict invocation event; evidence is derived explicitly from this mode.",
    )
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--reuse-completed-from", type=Path,
                        help="Optional previous polling observation only; never use for final verdict.")
    args = parser.parse_args()

    repository = args.repository.strip()
    head_sha = args.head_sha.strip().lower()
    head_branch = __import__("os").environ.get("HEAD_BRANCH", "").strip()
    event_name = args.event.strip()
    raw_pr_number = __import__("os").environ.get("PR_NUMBER", "").strip()
    try:
        pr_number = int(raw_pr_number or "0")
    except ValueError as exc:
        raise SystemExit("PR_NUMBER must be an integer when provided") from exc
    if pr_number < 0:
        raise SystemExit("PR_NUMBER may not be negative")
    if "/" not in repository:
        raise SystemExit("repository must use owner/name form")
    if len(head_sha) != 40 or any(ch not in "0123456789abcdef" for ch in head_sha):
        raise SystemExit("head SHA must be an exact 40-character lowercase SHA")

    evidence_events = canonical_evidence_events(
        event_name=event_name,
        pr_number=pr_number,
    )
    if not evidence_events:
        raise SystemExit(
            "unsupported Release Verdict event/PR scope: "
            f"event={event_name!r} pull_request={pr_number}"
        )

    runs = []
    for page in range(1, MAX_RUN_PAGES + 1):
        payload = gh_json(
            f"repos/{repository}/actions/runs"
            f"?head_sha={head_sha}&per_page=100&page={page}"
        )
        page_rows = payload.get("workflow_runs", [])
        if not isinstance(page_rows, list):
            raise SystemExit("workflow-runs response shape invalid")
        runs.extend(row for row in page_rows if isinstance(row, dict))
        if len(page_rows) < 100:
            break
    else:
        raise SystemExit("workflow-run pagination exceeded safety bound")

    previous = {}
    if args.reuse_completed_from:
        try:
            previous = json.loads(args.reuse_completed_from.read_text(encoding="utf-8"))
        except (OSError, ValueError):
            # Missing or invalid optimization input always falls back to live collection.
            previous = {}
    poll_scope = {
        "repository": repository, "head_sha": head_sha, "head_branch": head_branch,
        "event_name": event_name, "pull_request": pr_number,
    }
    reused_runs = 0
    jobs = []
    scoped_runs = []
    seen_run_ids = set()
    for run in runs:
        run_id = int(run.get("id") or 0)
        if run_id < 1 or run_id in seen_run_ids:
            continue
        if not run_matches_scope(
            run,
            head_sha=head_sha,
            head_branch=head_branch,
            pr_number=pr_number,
            event_name=event_name,
        ):
            continue
        seen_run_ids.add(run_id)
        scoped_runs.append(run)
        run_head = str(run.get("head_sha") or "").lower()
        run_branch = str(run.get("head_branch") or "").strip()
        run_event = str(run.get("event") or "").strip()
        associated_prs = pull_request_numbers(run)
        reused = reusable_completed_poll_jobs(previous, run, poll_scope)
        if reused:
            jobs.extend(reused)
            reused_runs += 1
            continue

        for page in range(1, MAX_JOB_PAGES + 1):
            payload = gh_json(
                f"repos/{repository}/actions/runs/{run_id}/jobs"
                f"?per_page=100&page={page}"
            )
            page_jobs = payload.get("jobs", [])
            if not isinstance(page_jobs, list):
                raise SystemExit(f"jobs response shape invalid for run {run_id}")
            for job in page_jobs:
                if not isinstance(job, dict):
                    continue
                jobs.append(
                    {
                        "id": int(job.get("id") or 0),
                        "name": str(job.get("name") or ""),
                        "status": str(job.get("status") or ""),
                        "conclusion": job.get("conclusion"),
                        "workflow_run_id": run_id,
                        "workflow_name": str(run.get("name") or ""),
                        "workflow_path": str(run.get("path") or ""),
                        "workflow_event": run_event,
                        "workflow_head_branch": run_branch,
                        "workflow_pull_requests": associated_prs,
                        "run_attempt": int(run.get("run_attempt") or 1),
                        "head_sha": run_head,
                    }
                )
            if len(page_jobs) < 100:
                break
        else:
            raise SystemExit(f"job pagination exceeded safety bound for run {run_id}")

    jobs = [row for row in jobs if row["id"] > 0 and row["name"]]
    jobs.sort(key=lambda row: row["id"])

    scope_mode = (
        "exact_pr_event_provenance"
        if pr_number > 0
        else (
            "manual_replay_of_exact_push"
            if event_name == "workflow_dispatch"
            else "exact_branch_push_event"
        )
    )
    result = {
        "contract": CONTRACT,
        "repository": repository,
        "head_sha": head_sha,
        "head_branch": head_branch,
        "event_name": event_name,
        "evidence_events": list(evidence_events),
        "trusted_pull_request_target_workflows": list(
            TRUSTED_PULL_REQUEST_TARGET_WORKFLOWS
        ),
        "pull_request": pr_number,
        "scope_mode": scope_mode,
        "workflow_run_count": len(seen_run_ids),
        "job_count": len(jobs),
        "poll_reused_completed_runs": reused_runs,
        # Preserve the legacy key so the release-verdict parser remains unchanged.
        "check_runs": jobs,
        "run_admission_diagnostics": summarize_run_admission(scoped_runs, jobs),
        "source": "github_actions_runs_jobs_api",
    }
    if __package__:
        from .ci_gate_groups import group_rows
    else:
        from ci_gate_groups import group_rows
    result["gate_groups"] = group_rows(result["run_admission_diagnostics"]["rows"], "workflow_path")
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(result, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    print(
        "EXACT_HEAD_ACTION_JOBS: PASS "
        f"scope={scope_mode} runs={result['workflow_run_count']} jobs={result['job_count']} "
        f"poll_reused_completed_runs={reused_runs}"
    )
    for row in result["run_admission_diagnostics"]["rows"]:
        if row["state"] in {"STARTUP_FAILURE", "NO_JOB_EVIDENCE"}:
            print("CI_RUN_ADMISSION: " + json.dumps(row, sort_keys=True), file=sys.stderr)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
