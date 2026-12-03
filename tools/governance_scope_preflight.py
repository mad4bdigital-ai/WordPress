#!/usr/bin/env python3
"""Read-only planning inventory, not a Feature Boundary decision."""
from __future__ import annotations

import argparse
import ast
import json
import re
import subprocess
from pathlib import PurePosixPath

CONTRACT = "mad4b.governance-scope-preflight.v1"
VERIFIER = "tools/verify_feature_boundary.py"
GROUPS = (
    "IMMUTABLE_FEATURE_PATHS",
    "RELEASE_CRITICAL_ROOT_PATHS",
    "GOVERNANCE_SUPPORT_PATHS",
)


def protected_inventory(source: str) -> dict[str, set[str]]:
    """Read literal baseline definitions as data. Never execute verifier source."""
    tree = ast.parse(source)
    definitions = {}
    for node in tree.body:
        if isinstance(node, ast.Assign):
            for target in node.targets:
                if isinstance(target, ast.Name):
                    if target.id in definitions:
                        definitions[target.id] = None
                    else:
                        definitions[target.id] = node.value

    def read(node, seen=frozenset()):
        if isinstance(node, ast.Constant) and type(node.value) is str:
            return node.value
        if isinstance(node, ast.Name) and node.id not in seen:
            return read(definitions.get(node.id), seen | {node.id})
        if isinstance(node, ast.Set):
            values = [read(item, seen) for item in node.elts]
            if all(type(value) is str for value in values):
                return set(values)
        if isinstance(node, ast.BinOp) and isinstance(node.op, ast.BitOr):
            left, right = read(node.left, seen), read(node.right, seen)
            if isinstance(left, set) and isinstance(right, set):
                return left | right
        raise ValueError("unsupported or ambiguous baseline definition")

    groups = {name: read(definitions.get(name)) for name in GROUPS}
    if any(not isinstance(group, set) or not group for group in groups.values()):
        raise ValueError("invalid baseline path inventory")
    root = read(definitions.get("SENSITIVE_REPOSITORY_ROOT_PATHS"))
    if root != set().union(*groups.values()):
        raise ValueError("baseline root inventory differs from known groups")
    return groups


def plan(source: str, paths: list[str], branch: str, baseline_sha: str) -> dict:
    if not re.fullmatch(r"[0-9a-f]{40}", baseline_sha):
        raise ValueError("exact baseline SHA required")
    if not branch or not paths:
        raise ValueError("planned branch and file inventory required")
    groups = protected_inventory(source)
    rows = []
    for path in sorted(set(paths)):
        if (not path or path.startswith("/") or "\\" in path
                or any(part in ("", ".", "..") for part in path.split("/"))
                or str(PurePosixPath(path)) != path
                or any(ord(char) < 32 for char in path)):
            raise ValueError("invalid repository-relative path")
        matches = [name for name in GROUPS if path in groups[name]]
        rows.append({"path": path, "protected_root": bool(matches),
                     "baseline_groups": matches})
    protected = [row["path"] for row in rows if row["protected_root"]]
    other = [row["path"] for row in rows if not row["protected_root"]]
    reviews = []
    if protected:
        reviews.append("GOVERNANCE_SCOPE_AND_BRANCH_REVIEW")
        reviews.append("EXACT_HEAD_OWNER_ATTESTATION_REQUIRED")
    if protected and other:
        reviews.append("MIXED_SCOPE_REVIEW_REQUIRED")
    reviews.append("INDEPENDENT_FEATURE_BOUNDARY_REQUIRED")
    return {
        "contract": CONTRACT, "baseline_sha": baseline_sha,
        "planned_branch": branch, "files": rows,
        "protected_root_paths": protected, "outside_root_inventory": other,
        "mixed_scope_detected": bool(protected and other),
        "required_reviews": reviews,
        "observation_only": True, "live_master_verified": False,
        "branch_admitted": False, "authorization_granted": False,
        "merge_authorized": False,
    }


def git(*args: str) -> str:
    return subprocess.check_output(["git", *args], text=True)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--base", required=True, help="exact trusted baseline SHA")
    parser.add_argument("--branch", required=True, help="planned or current branch")
    group = parser.add_mutually_exclusive_group(required=True)
    group.add_argument("--path", action="append", help="planned repository-relative file; repeat")
    group.add_argument("--head", help="exact existing head SHA")
    args = parser.parse_args()
    try:
        if not re.fullmatch(r"[0-9a-f]{40}", args.base):
            raise ValueError("exact baseline SHA required")
        paths = args.path
        if args.head is not None:
            if not re.fullmatch(r"[0-9a-f]{40}", args.head):
                raise ValueError("exact head SHA required")
            ancestor = subprocess.run(
                ["git", "merge-base", "--is-ancestor", args.base, args.head],
                check=False, capture_output=True)
            if ancestor.returncode != 0:
                raise ValueError("baseline is not an ancestor of head")
            paths = [path for path in git("diff", "--name-only", "-z", "--no-renames",
                                         args.base + "..." + args.head, "--").split("\0") if path]
        source = git("show", args.base + ":" + VERIFIER)
        result = plan(source, paths, args.branch, args.base)
    except (ValueError, SyntaxError, subprocess.CalledProcessError) as exc:
        parser.exit(2, "PREFLIGHT_UNAVAILABLE: " + str(exc) + "\n")
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
