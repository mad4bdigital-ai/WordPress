#!/usr/bin/env python3
from __future__ import annotations

import json
import tempfile
from pathlib import Path
import importlib.util

ROOT = Path(__file__).resolve().parent
SPEC = importlib.util.spec_from_file_location(
    "owner_attestation",
    ROOT / "verify_repository_owner_attestation.py",
)
mod = importlib.util.module_from_spec(SPEC)
assert SPEC and SPEC.loader
SPEC.loader.exec_module(mod)

HEAD = "a" * 40
OTHER = "b" * 40
OWNER = "mad4bdigital-ai"

def policy_file(tmp: Path) -> Path:
    path = tmp / "policy.json"
    path.write_text(
        json.dumps(
            {
                "single_owner_safety": {
                    "authorized_owner_logins": [OWNER],
                    "attestation_command": "OWNER_ATTEST_SINGLE_OWNER",
                    "owner_attestation_remains_exact_sha_scoped": True,
                    "attestation_stale_on_descendant": True,
                }
            }
        ),
        encoding="utf-8",
    )
    return path

def comment(actor: str, sha: str, cid: int = 1) -> dict:
    return {
        "id": cid,
        "user": {"login": actor},
        "body": f"OWNER_ATTEST_SINGLE_OWNER\nexact_head_sha: {sha}",
        "author_association": "OWNER",
        "created_at": "2026-09-25T00:00:00Z",
        "updated_at": "2026-09-25T00:00:00Z",
    }

def review(actor, sha, rid=10, state="COMMENTED", commit_id=None):
    return {
        "id": rid, "user": {"login": actor},
        "body": f"OWNER_ATTEST_SINGLE_OWNER\nexact_head_sha: {sha}",
        "author_association": "OWNER", "state": state,
        "commit_id": sha if commit_id is None else commit_id,
        "submitted_at": "2026-09-26T00:00:00Z",
    }

def run_case(comments, live_head=HEAD, reviews=(), final_head=None):
    pr_reads = 0
    def fake(endpoint: str):
        nonlocal pr_reads
        if "/reviews?" in endpoint:
            page = int(endpoint.rsplit("page=", 1)[1])
            return list(reviews)[(page - 1)*100:page*100]
        if "/pulls/" in endpoint:
            pr_reads += 1
            return {"head": {"sha": live_head if pr_reads == 1 or final_head is None else final_head}}
        if "/issues/" in endpoint and "/comments" in endpoint:
            page = int(endpoint.rsplit("page=", 1)[1])
            return comments[(page - 1)*100:page*100]
        raise AssertionError(f"unexpected endpoint: {endpoint}")
    old = mod.gh_json
    mod.gh_json = fake
    try:
        with tempfile.TemporaryDirectory() as td:
            return mod.verify("mad4bdigital-ai/WordPress", 66, HEAD, policy_file(Path(td)))
    finally:
        mod.gh_json = old

result = run_case([comment(OWNER, OTHER, 1), comment(OWNER, HEAD, 2)])
assert result["verified"] is True
assert result["expected_head_sha"] == HEAD
assert result["live_head_sha"] == HEAD
assert result["selected_attestation"]["comment_id"] == 2
assert result["stale_authorized_attestation_count"] == 1
assert result["stale_on_descendant"] is True

for bad_comments in (
    [comment("someone-else", HEAD)],
    [comment(OWNER, OTHER)],
    [],
):
    try:
        run_case(bad_comments)
    except ValueError as exc:
        assert "no authorized OWNER_ATTEST_SINGLE_OWNER" in str(exc)
    else:
        raise AssertionError("invalid attestation unexpectedly verified")

try:
    run_case([comment(OWNER, HEAD)], live_head=OTHER)
except ValueError as exc:
    assert "pull-request head changed" in str(exc)
else:
    raise AssertionError("head drift unexpectedly verified")

for state in ("COMMENTED", "APPROVED"):
    result = run_case([], reviews=[review(OWNER, HEAD, state=state)])
    assert result["verified"] is True
    selected = result["selected_attestation"]
    assert selected["source_kind"] == "pull_request_review"
    assert selected["review_id"] == 10 and selected["comment_id"] is None

result = run_case([comment(OWNER, HEAD)], reviews=[review(OWNER, HEAD)])
assert result["matching_attestation_count"] == 2
assert result["selected_attestation"]["review_id"] == 10

def deny(reviews, **kwargs):
    try:
        run_case([], reviews=reviews, **kwargs)
    except ValueError:
        return
    raise AssertionError("invalid review unexpectedly verified")

for row in (
    review("someone-else", HEAD),
    review(OWNER, OTHER),
    review(OWNER, HEAD, commit_id=OTHER),
    review(OWNER, HEAD, state="PENDING"),
    review(OWNER, HEAD, state="DISMISSED"),
    review(OWNER, HEAD, state="CHANGES_REQUESTED"),
    dict(review(OWNER, HEAD), submitted_at=None),
    dict(review(OWNER, HEAD), body="approved"),
    dict(review(OWNER, HEAD), id=0),
):
    deny([row])
deny([review(OWNER, HEAD)], final_head=OTHER)
result = run_case([], reviews=[review(OWNER, OTHER), review(OWNER, HEAD, rid=11)])
assert result["stale_authorized_attestation_count"] == 1

# A valid owner review can appear beyond the first API page.
result = run_case([], reviews=[review("other", HEAD, rid=i+1) for i in range(100)]
                  + [review(OWNER, HEAD, rid=101)])
assert result["selected_attestation"]["review_id"] == 101

print("mad4b.repository-owner-attestation.v1: PASS")
