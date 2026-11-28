"""Read-only review of an exact existing policy scope request."""
import hashlib
import json
import re
from pathlib import Path, PurePosixPath

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

def require(condition, code):
    if not condition:
        raise ValueError(code)

def review_scope(request, policy_bytes, candidate_bytes, live_bytes):
    require(request.get("status") == "pending_review", "REQUEST_NOT_PENDING")
    require(request.get("operation") == "company.code.release", "OPERATION_MISMATCH")
    require(request.get("requested_scope_duration") == "standing", "SCOPE_DURATION_MISMATCH")
    require(request.get("policy_path") == "/etc/mad4b/company-code-release-policy.json", "POLICY_PATH_MISMATCH")
    require(sha(policy_bytes) == request.get("expected_policy_sha256"), "POLICY_PREIMAGE_DRIFT")
    policy = json.loads(policy_bytes)
    require(policy.get("contract") == "mad4b.company-code-release-policy.v1", "POLICY_CONTRACT_INVALID")
    scope = request.get("scope")
    target = policy.get("targets", {}).get(scope)
    require(isinstance(target, dict), "TARGET_NOT_ENROLLED")
    require(target.get("site_uuid") == request.get("site_uuid") and target.get("origin") == request.get("origin"), "TARGET_IDENTITY_MISMATCH")
    path = request.get("requested_addition")
    require(isinstance(path, str) and path == str(PurePosixPath(path)) and ".." not in PurePosixPath(path).parts and not path.startswith("/") and "*" not in path, "INVALID_EXACT_PATH")
    require(isinstance(target.get("allowed_targets"), list), "INVALID_EXISTING_SCOPE")
    require(re.fullmatch(r"[a-f0-9]{40}", request.get("initial_release_commit", "")) is not None, "INVALID_COMMIT")
    require(sha(candidate_bytes) == request.get("candidate_sha256"), "CANDIDATE_DRIFT")
    require(sha(live_bytes) == request.get("expected_live_sha256"), "LIVE_PREIMAGE_DRIFT")
    already = path in target["allowed_targets"]
    return {"contract": "mad4b.company-code-release.scope-review.v1",
            "state": "ALREADY_IN_SCOPE" if already else "OWNER_POLICY_REVIEW_REQUIRED",
            "scope": scope, "requested_path": path, "existing_count": len(target["allowed_targets"]),
            "policy_sha256": sha(policy_bytes), "candidate_sha256": sha(candidate_bytes),
            "live_sha256": sha(live_bytes), "source_commit": request["initial_release_commit"],
            "read_only": True, "authorizing": False, "policy_changed": False,
            "release_authorized": False}



def verify_scope_change(request, before_bytes, after_bytes, candidate_bytes, live_bytes):
    """Verify an externally performed exact policy change; never perform it."""
    from copy import deepcopy
    review = review_scope(request, before_bytes, candidate_bytes, live_bytes)
    require(review["state"] == "OWNER_POLICY_REVIEW_REQUIRED", "SCOPE_ALREADY_PRESENT_BEFORE_CHANGE")
    before = json.loads(before_bytes)
    after = json.loads(after_bytes)
    expected = deepcopy(before)
    expected["targets"][review["scope"]]["allowed_targets"].append(review["requested_path"])
    require(after == expected, "UNEXPECTED_POLICY_DELTA")
    return {"contract": "mad4b.company-code-release.scope-verify.v1",
            "state": "EXACT_SCOPE_CHANGE_OBSERVED",
            "scope": review["scope"], "requested_path": review["requested_path"],
            "before_sha256": sha(before_bytes), "after_sha256": sha(after_bytes),
            "read_only": True, "authorizing": False,
            "approval_verified": False, "release_authorized": False,
            "mutation_performed": False}


def main(argv=None):
    """Review explicitly supplied evidence files; no privileged write path."""
    import argparse
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ("request", "policy", "candidate", "live"):
        parser.add_argument("--" + name, required=True, type=Path)
    parser.add_argument("--after-policy", type=Path, help="Verify an externally changed policy against the original evidence")
    args = parser.parse_args(argv)
    try:
        request = json.loads(args.request.read_bytes())
        before, candidate, live = (args.policy.read_bytes(),
                                   args.candidate.read_bytes(), args.live.read_bytes())
        if args.after_policy is None:
            result = review_scope(request, before, candidate, live)
        else:
            result = verify_scope_change(request, before, args.after_policy.read_bytes(), candidate, live)
    except (OSError, ValueError, TypeError, AttributeError) as exc:
        print(json.dumps({"state": "REVIEW_REJECTED",
                          "reason": str(exc) if type(exc) is ValueError else type(exc).__name__,
                          "read_only": True, "authorizing": False}))
        return 2
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
