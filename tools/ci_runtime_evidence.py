#!/usr/bin/env python3
"""Bind runtime observations to successful GitHub jobs; never skip tests.

The CLI retrieves live GitHub metadata and archive bytes. Inputs to the pure
verifier are not independently authenticated by the function itself. Even a
successful binding is only evidence of a prior observation, not proof that
the environment or dependency closure is complete.
"""
from __future__ import annotations

import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import subprocess
import zipfile

if __package__:
    from .capture_exact_head_action_jobs import gh_json, run_matches_scope
    from .ci_qualification_identity import canonical_digest, commit_tree, runtime_identity
else:
    from capture_exact_head_action_jobs import gh_json, run_matches_scope
    from ci_qualification_identity import canonical_digest, commit_tree, runtime_identity

WORKFLOW = ".github/workflows/mad4b-dynamic-skills.yml"
JOBS = {
    "staging": "Dynamic Skills + governed write generic Staging runtime",
    "production": "Dynamic Skills + write authority Production fail-closed runtime",
}
REQUIRED_INPUTS = {
    "runner_metadata", "platform", "python_binary", "python_version",
    "git_binary", "bash_binary", "wordpress_core", "wpcli_phar",
    "php_binary", "php_version", "php_modules", "service_image",
}
MAX_ARCHIVE_BYTES = 1024 * 1024


def require(condition, message):
    if not condition:
        raise ValueError(message)


def artifact_name(environment, head, attempt):
    return f"mad4b-dynamic-skills-runtime-{environment}-{head}-attempt-{attempt}"


def decode_observation(archive, artifact, environment):
    require(len(archive) <= MAX_ARCHIVE_BYTES, "ARCHIVE_TOO_LARGE")
    require(artifact.get("digest") == "sha256:" + hashlib.sha256(archive).hexdigest(),
            "ARCHIVE_DIGEST_MISMATCH")
    require(artifact.get("expired") is False, "ARTIFACT_EXPIRED_OR_UNKNOWN")
    with zipfile.ZipFile(io.BytesIO(archive)) as z:
        expected = f"mad4b-runtime-{environment}.json"
        require(z.namelist() == [expected], "ARCHIVE_MEMBER_MISMATCH")
        require(z.getinfo(expected).file_size <= MAX_ARCHIVE_BYTES, "RECEIPT_TOO_LARGE")
        data = json.loads(z.read(expected))
    require(isinstance(data, dict), "OBSERVATION_INVALID")
    return data


def validate_observation(data, *, repository, head, tree, run_id, attempt, event, environment, ref):
    require(data.get("contract") == "mad4b.ci-runtime-input-observation.v1", "OBSERVATION_CONTRACT")
    require(data.get("source") == head and data.get("source_tree") == tree, "SOURCE_MISMATCH")
    context = data.get("context", {})
    expected = {"GITHUB_REPOSITORY": repository, "GITHUB_RUN_ID": str(run_id),
                "GITHUB_RUN_ATTEMPT": str(attempt), "GITHUB_JOB": "runtime-" + environment,
                "GITHUB_EVENT_NAME": event, "GITHUB_WORKFLOW_REF": repository + "/" + WORKFLOW + "@" + ref}
    require(context == expected, "OBSERVATION_CONTEXT_MISMATCH")
    inputs = data.get("inputs")
    require(isinstance(inputs, dict) and REQUIRED_INPUTS <= inputs.keys(), "RUNTIME_INPUTS_MISSING")
    require(runtime_identity(inputs) == data.get("input_digest"), "INPUT_DIGEST_MISMATCH")
    for flag in ("runtime_evidence_verified", "reuse_authorized", "skip_authorized", "release_authorized"):
        require(data.get(flag) is False, "OBSERVATION_MUST_NOT_AUTHORIZE")
    unknown = data.get("unknown_inputs")
    require(isinstance(unknown, list) and unknown and all(isinstance(x, str) and x for x in unknown),
            "RUNTIME_LIMITATIONS_MISSING")
    return inputs


def bind(*, repository, repo_id, head, tree, branch, event, pr_number,
         environment, run, jobs, artifact, archive):
    require(environment in JOBS, "UNKNOWN_JOB")
    require(bool(branch) and event in ("push", "pull_request"), "INVALID_SCOPE")
    require(run_matches_scope(run, head_sha=head, head_branch=branch,
                              pr_number=pr_number, event_name=event), "RUN_SCOPE_MISMATCH")
    require(run.get("event") == event and run.get("path") == WORKFLOW, "WORKFLOW_MISMATCH")
    require(run.get("repository", {}).get("id") == repo_id
            and run.get("head_repository", {}).get("id") == repo_id, "REPOSITORY_MISMATCH")
    require(run.get("status") == "completed" and run.get("conclusion") == "success", "RUN_NOT_SUCCESSFUL")
    run_id, attempt = run.get("id"), run.get("run_attempt")
    require(type(run_id) is int and run_id > 0 and type(attempt) is int and attempt > 0, "RUN_IDENTITY_INVALID")
    matches = [j for j in jobs if j.get("name") == JOBS[environment]]
    require(len(matches) == 1, "JOB_MISSING_OR_AMBIGUOUS")
    job = matches[0]
    require(job.get("run_id") == run_id and job.get("run_attempt") == attempt
            and job.get("head_sha") == head and job.get("status") == "completed"
            and job.get("conclusion") == "success", "JOB_NOT_SUCCESSFUL_OR_WRONG_ATTEMPT")
    for name in ("Observe installed runtime inputs", "Upload installed runtime input observation"):
        steps = [s for s in job.get("steps", []) if s.get("name") == name]
        require(len(steps) == 1 and steps[0].get("conclusion") == "success"
                and steps[0].get("status") == "completed", "OBSERVATION_STEP_NOT_SUCCESSFUL")
    require(artifact.get("name") == artifact_name(environment, head, attempt), "ARTIFACT_NAME_MISMATCH")
    ar = artifact.get("workflow_run", {})
    require(ar.get("id") == run_id and ar.get("head_sha") == head
            and ar.get("head_branch") == branch and ar.get("repository_id") == repo_id
            and ar.get("head_repository_id") == repo_id, "ARTIFACT_RUN_MISMATCH")
    require(type(artifact.get("id")) is int and artifact["id"] > 0
            and type(job.get("id")) is int and job["id"] > 0, "EVIDENCE_ID_INVALID")
    data = decode_observation(archive, artifact, environment)
    ref = f"refs/pull/{pr_number}/merge" if event == "pull_request" else f"refs/heads/{branch}"
    inputs = validate_observation(data, repository=repository, head=head, tree=tree,
                                 run_id=run_id, attempt=attempt, event=event,
                                 environment=environment, ref=ref)
    return {"contract": "mad4b.ci-runtime-job-evidence-binding.v1",
            "repository": repository, "source": head, "source_tree": tree,
            "workflow": WORKFLOW, "event": event, "pull_request": pr_number,
            "run_id": run_id, "run_attempt": attempt, "job_id": job["id"],
            "artifact_id": artifact["id"], "artifact_digest": artifact["digest"],
            "runtime_inputs": inputs, "runtime_input_digest": canonical_digest(inputs),
            "unknown_inputs": data["unknown_inputs"], "state": "SUCCESSFUL_JOB_OBSERVATION_BOUND",
            "dependency_closure_verified": False, "runtime_identity_complete": False,
            "reuse_authorized": False, "skip_authorized": False, "release_authorized": False}


def collect(args):
    require(re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", args.repository), "INVALID_REPOSITORY")
    require(args.run_id > 0, "INVALID_RUN")
    prefix = f"repos/{args.repository}/actions"
    repo_id = gh_json(f"repos/{args.repository}")["id"]
    run = gh_json(f"{prefix}/runs/{args.run_id}")
    require(run.get("id") == args.run_id, "RUN_ID_MISMATCH")
    attempt = run.get("run_attempt")
    require(type(attempt) is int and attempt > 0, "RUN_ATTEMPT_INVALID")
    def pages(endpoint, key):
        out = []
        page = 1
        while True:
            payload = gh_json(f"{endpoint}?per_page=100&page={page}")
            rows = payload[key]
            require(isinstance(rows, list), "PAGINATION_INVALID")
            out.extend(rows)
            if len(rows) < 100:
                return out
            page += 1
    jobs = pages(f"{prefix}/runs/{args.run_id}/attempts/{attempt}/jobs", "jobs")
    artifacts = pages(f"{prefix}/runs/{args.run_id}/artifacts", "artifacts")
    reports = []
    environments = tuple(JOBS) if args.environment == "all" else (args.environment,)
    tree = commit_tree(args.repo, args.head)
    for environment in environments:
        name = artifact_name(environment, args.head, attempt)
        matches = [a for a in artifacts if a.get("name") == name]
        require(len(matches) == 1, "ARTIFACT_MISSING_OR_AMBIGUOUS")
        artifact = matches[0]
        require(type(artifact.get("id")) is int and artifact["id"] > 0, "ARTIFACT_ID_INVALID")
        require(type(artifact.get("size_in_bytes")) is int and 0 < artifact["size_in_bytes"] <= MAX_ARCHIVE_BYTES,
                "ARTIFACT_SIZE_INVALID")
        archive = subprocess.check_output(["gh", "api", f"{prefix}/artifacts/{artifact['id']}/zip"], timeout=30)
        reports.append(bind(repository=args.repository, repo_id=repo_id, head=args.head,
                            tree=tree, branch=args.branch, event=args.event,
                            pr_number=args.pr_number, environment=environment, run=run, jobs=jobs,
                            artifact=artifact, archive=archive))
    # Recheck after download so a concurrent re-run cannot become stale evidence.
    again = gh_json(f"{prefix}/runs/{args.run_id}")
    require(all(again.get(k) == run.get(k) for k in ("id", "run_attempt", "head_sha", "status", "conclusion")),
            "RUN_CHANGED_DURING_COLLECTION")
    return {"contract": "mad4b.ci-runtime-evidence-collection.v1", "bindings": reports,
            "state": "SUCCESSFUL_JOB_OBSERVATIONS_BOUND", "reuse_authorized": False,
            "skip_authorized": False, "release_authorized": False}



def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo", type=Path, default=Path("."))
    p.add_argument("--repository", required=True)
    p.add_argument("--head", required=True)
    p.add_argument("--branch", required=True)
    p.add_argument("--event", choices=("push", "pull_request"), required=True)
    p.add_argument("--pr-number", type=int, default=0)
    p.add_argument("--run-id", type=int, required=True)
    p.add_argument("--environment", choices=(*JOBS, "all"), required=True)
    p.add_argument("--output", type=Path, required=True)
    args = p.parse_args()
    report = collect(args)
    args.output.write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
    print(report["state"], "bindings:", len(report["bindings"]))


if __name__ == "__main__":
    main()
