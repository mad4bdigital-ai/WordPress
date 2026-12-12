#!/usr/bin/env python3
"""Observe qualification input equivalence; never authorize reuse or skip CI.

Git trees bind path names, modes and object IDs, including deleted inputs.
A scoped observation is not a complete dependency graph. Runtime identities
must come from independent execution evidence before reuse can be considered.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path, PurePosixPath

CONTRACT = "mad4b.ci-qualification-input-observation.v1"
OID = re.compile(r"[0-9a-f]{40}|[0-9a-f]{64}")
DIGEST = re.compile(r"[0-9a-f]{64}")


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args])


def canonical_digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=True,
                                    separators=(",", ":")).encode()).hexdigest()


def commit_tree(repo, commit):
    if not isinstance(commit, str) or not OID.fullmatch(commit):
        raise ValueError("exact commit object ID required")
    if git(repo, "cat-file", "-t", commit).strip() != b"commit":
        raise ValueError("not a commit object")
    return git(repo, "rev-parse", commit + "^{tree}").decode().strip()


def scope_roots(roots):
    roots = list(roots)
    for root in roots:
        if not isinstance(root, str) or not root or root == "." or "\\" in root:
            raise ValueError("invalid scope path")
        p = PurePosixPath(root)
        if p.is_absolute() or str(p) != root or ".." in p.parts:
            raise ValueError("invalid scope path")
    if len(set(roots)) != len(roots):
        raise ValueError("duplicate scope path")
    return sorted(roots)


def entries(repo, tree, roots):
    raw = git(repo, "ls-tree", "-r", "-z", "--full-tree", tree)
    rows = []
    for entry in raw.split(b"\0"):
        if not entry:
            continue
        meta, path = entry.split(b"\t", 1)
        mode, kind, oid = meta.decode("ascii").split()
        name = path.decode("utf-8", errors="surrogateescape")
        if not roots or any(name == r or name.startswith(r + "/") for r in roots):
            rows.append([name, mode, kind, oid])
    return sorted(rows)


def runtime_identity(value):
    # These are comparison inputs, NOT verified execution receipts.
    if value is None:
        return None
    if not isinstance(value, dict) or not value:
        raise ValueError("runtime input digest map required")
    for name, digest in value.items():
        if not isinstance(name, str) or not name or not isinstance(digest, str) or not DIGEST.fullmatch(digest):
            raise ValueError("runtime inputs must have exact SHA-256 digests")
    return canonical_digest(value)


def observe(repo, prior, candidate, roots=(), prior_runtime=None, candidate_runtime=None):
    roots = scope_roots(roots)
    old_tree, new_tree = commit_tree(repo, prior), commit_tree(repo, candidate)
    a = entries(repo, old_tree, roots)
    b = a if old_tree == new_tree else entries(repo, new_tree, roots)
    old, new = {r[0]: r[1:] for r in a}, {r[0]: r[1:] for r in b}
    changed = sorted(k for k in old.keys() | new.keys() if old.get(k) != new.get(k))
    missing = [r for r in roots if not any(k == r or k.startswith(r + "/") for k in old)
               or not any(k == r or k.startswith(r + "/") for k in new)]
    ra, rb = runtime_identity(prior_runtime), runtime_identity(candidate_runtime)
    source_equal = not changed and not missing
    runtime_equal = ra is not None and rb is not None and ra == rb
    if not source_equal:
        state = "SOURCE_INPUTS_CHANGED_OR_MISSING"
    elif not runtime_equal:
        state = "SOURCE_EQUAL_RUNTIME_UNKNOWN_OR_CHANGED"
    elif roots:
        state = "SCOPED_INPUTS_EQUAL_DEPENDENCY_CLOSURE_UNPROVEN"
    else:
        state = "FULL_INPUT_IDENTITY_CANDIDATE"
    return {
        "contract": CONTRACT, "prior": prior, "candidate": candidate,
        "prior_tree": old_tree, "candidate_tree": new_tree,
        "full_tree_equal": old_tree == new_tree, "scope_roots": roots,
        "prior_source_digest": canonical_digest(a), "candidate_source_digest": canonical_digest(b),
        "prior_file_count": len(a), "candidate_file_count": len(b),
        "changed_paths": changed, "missing_scope_roots": missing,
        "source_inputs_equal": source_equal, "runtime_inputs_equal": runtime_equal,
        "prior_runtime_digest": ra, "candidate_runtime_digest": rb,
        "state": state, "dependency_closure_verified": False,
        "runtime_evidence_verified": False, "reuse_authorized": False,
        "skip_authorized": False, "release_authorized": False,
    }


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo", type=Path, default=Path("."))
    p.add_argument("--prior", required=True)
    p.add_argument("--candidate", required=True)
    p.add_argument("--scope", action="append", default=[])
    p.add_argument("--prior-runtime", type=Path)
    p.add_argument("--candidate-runtime", type=Path)
    p.add_argument("--output", type=Path)
    a = p.parse_args()
    load = lambda path: json.loads(path.read_text()) if path else None
    report = observe(a.repo, a.prior, a.candidate, a.scope,
                     load(a.prior_runtime), load(a.candidate_runtime))
    if a.output:
        a.output.write_text(json.dumps(report, sort_keys=True, indent=2) + "\n")
    print(json.dumps({k: v for k, v in report.items() if k != "changed_paths"},
                     sort_keys=True))
    print("Changed paths:", len(report["changed_paths"]))


if __name__ == "__main__":
    main()
