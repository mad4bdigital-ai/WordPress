#!/usr/bin/env python3
"""Conservative, non-authorizing qualification reuse planner.

A source match does not imply equivalent execution: GitHub event, exact
commit metadata, dynamic inputs and external dependencies may differ.
No workflow or job is removed from the existing CI schedule by this planner.
"""
from __future__ import annotations
import argparse
import os
from collections import Counter
import json
from pathlib import Path
import re

if __package__:
    from .ci_gate_groups import group_rows, summary
    from .ci_qualification_identity import commit_tree, canonical_digest
else:
    from ci_gate_groups import group_rows, summary
    from ci_qualification_identity import commit_tree, canonical_digest

CONTRACT = "mad4b.ci-qualification-plan.v1"
DEPENDENCY_CONTRACT = "mad4b.ci-dependency-observation.v1"
SOURCE_CONTRACT = "mad4b.ci-qualification-input-observation.v1"
SHA256 = re.compile(r"[a-f0-9]{64}")
FLAGS = ("reuse_authorized", "skip_authorized", "release_authorized")


def require(value, reason):
    if not value:
        raise ValueError(reason)


def digest_valid(value):
    return isinstance(value, str) and SHA256.fullmatch(value) is not None


def plan(repo, prior, candidate, source, dependencies):
    a, b = commit_tree(repo, prior), commit_tree(repo, candidate)
    for report, contract in ((source, SOURCE_CONTRACT), (dependencies, DEPENDENCY_CONTRACT)):
        require(report.get("contract") == contract, "INVALID_OBSERVATION_CONTRACT")
        require(report.get("prior") == prior and report.get("candidate") == candidate,
                "OBSERVATION_SOURCE_MISMATCH")
        require(all(report.get(f) is False for f in FLAGS), "UNEXPECTED_AUTHORIZATION")
    require(source.get("prior_tree") == a and source.get("candidate_tree") == b
            and source.get("full_tree_equal") is (a == b)
            and source.get("scope_roots") == [], "FULL_TREE_OBSERVATION_REQUIRED")
    rows = dependencies.get("rows")
    require(isinstance(rows, list) and len(rows) == dependencies.get("workflow_count"),
            "WORKFLOW_INVENTORY_INVALID")
    seen = set()
    result = []
    for row in rows:
        workflow = row.get("workflow")
        require(isinstance(workflow, str) and re.fullmatch(r"\.github/workflows/[^/]+\.ya?ml", workflow)
                and workflow not in seen, "WORKFLOW_INVALID_OR_DUPLICATE")
        seen.add(workflow)
        require(row.get("skip_authorized") is False, "UNEXPECTED_WORKFLOW_AUTHORIZATION")
        require(digest_valid(row.get("prior_digest")) and digest_valid(row.get("candidate_digest")),
                "WORKFLOW_DIGEST_INVALID")
        changes = row.get("changed_observed_inputs")
        added, removed, warnings = (row.get(k) for k in ("added_inputs","removed_inputs","warnings"))
        require(all(isinstance(x,list) and all(isinstance(v,str) for v in x)
                    for x in (changes,added,removed,warnings)), "INVALID_DEPENDENCY_INPUTS")
        if changes or added or removed or row["prior_digest"] != row["candidate_digest"]:
            state, reason = "RERUN_REQUIRED", "OBSERVED_DEPENDENCY_CHANGED"
            require(a != b, "IDENTICAL_TREE_DEPENDENCY_DRIFT")
        elif a != b:
            state, reason = "RERUN_REQUIRED", "DEPENDENCY_CLOSURE_UNPROVEN"
        else:
            state, reason = "SOURCE_MATCH_CANDIDATE", "EXACT_TREE_EQUAL_RUNTIME_UNPROVEN"
        result.append({"workflow": workflow, "state": state, "reason": reason,
                       "observed_changed_inputs": changes,
                       "dependency_warnings": warnings,
                       "execution_decision": "RUN_NORMALLY", "reuse_authorized": False,
                       "skip_authorized": False})
    # Verify discovery covered all tracked workflows in both immutable trees.
    from subprocess import check_output
    def workflows(commit):
        raw = check_output(["git","-C",str(repo),"ls-tree","-r","-z","--name-only",
                            commit,"--",".github/workflows/"])
        return {p.decode("utf-8",errors="surrogateescape") for p in raw.split(b"\0")
                if re.fullmatch(rb"\.github/workflows/[^/]+\.ya?ml",p)}
    require(seen == workflows(prior) | workflows(candidate), "WORKFLOW_INVENTORY_INCOMPLETE")
    counts = Counter(r["reason"] for r in result)
    output = {"contract": CONTRACT, "prior": prior, "candidate": candidate,
              "prior_tree": a, "candidate_tree": b, "full_tree_equal": a == b,
              "workflow_count": len(result), "reason_counts": dict(counts),
              "source_match_candidates": counts["EXACT_TREE_EQUAL_RUNTIME_UNPROVEN"],
              "execution_skip_count": 0, "rows": result, "affects_release_authority": False,
              "dependency_closure_verified": False, "runtime_identity_complete": False,
              **{f:False for f in FLAGS}}
    output["gate_groups"] = group_rows(result, "workflow")
    output["plan_digest"] = canonical_digest(output)
    return output


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo", type=Path, default=Path("."))
    p.add_argument("--prior", required=True)
    p.add_argument("--candidate", required=True)
    p.add_argument("--source-observation", type=Path, required=True)
    p.add_argument("--dependency-observation", type=Path, required=True)
    p.add_argument("--output", type=Path, required=True)
    a = p.parse_args()
    report = plan(a.repo, a.prior, a.candidate,
                  json.loads(a.source_observation.read_text()),
                  json.loads(a.dependency_observation.read_text()))
    a.output.write_text(json.dumps(report,sort_keys=True,indent=2)+"\n")
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as stream:
            stream.write(summary(report["gate_groups"]))
    print(json.dumps({k:v for k,v in report.items() if k not in ("rows", "gate_groups")},sort_keys=True))


if __name__ == "__main__":
    main()
