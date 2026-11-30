"""Retire one explicitly completed report worktree, never a broad prune.

The caller owns the completed task and must ensure its workers have stopped.
The process cwd check is supplementary, not a lease or proof of exclusivity.
"""
import argparse
import json
import os
from pathlib import Path
import subprocess


def git(repo, *args):
    return subprocess.run(["git", "-C", str(repo), *args],
                          capture_output=True, text=True, check=False)


def checked(repo, *args):
    result = git(repo, *args)
    if result.returncode:
        raise RuntimeError("GIT_REVIEW_UNAVAILABLE")
    return result.stdout


def review(repo, root, tree, expected):
    repo, root, tree = map(Path, (repo, root, tree))
    if (not tree.is_dir() or tree.resolve() != tree or root.resolve() != root
            or tree.parent.parent != root or tree.name != "tree"
            or repo.resolve() == tree or tree in repo.resolve().parents):
        return "OUTSIDE_REPORT_SCOPE"
    head = checked(repo, "rev-parse", "HEAD").strip()
    if not expected or len(expected) not in (40, 64) or any(c not in "0123456789abcdef" for c in expected):
        return "INVALID_COMMIT"
    records = checked(repo, "worktree", "list", "--porcelain", "-z").split("\0\0")
    record = next((r.split("\0") for r in records
                   if r.split("\0")[0] == "worktree " + str(tree)), [])
    if ("detached" not in record or "HEAD " + expected not in record
            or any(x.startswith(("locked", "prunable")) for x in record)):
        return "NOT_EXACT_UNLOCKED_DETACHED"
    if git(repo, "merge-base", "--is-ancestor", expected, head).returncode:
        return "UNMERGED"
    if checked(tree, "status", "--porcelain", "--untracked-files=all", "--ignored"):
        return "DIRTY_OR_GENERATED"
    for proc in Path("/proc").glob("[0-9]*"):
        try:
            cwd = os.readlink(proc / "cwd")
        except FileNotFoundError:
            continue
        except PermissionError:
            return "PROCESS_REVIEW_UNAVAILABLE"
        except OSError:
            continue
        if cwd == str(tree) or cwd.startswith(str(tree) + "/"):
            return "PROCESS_ACTIVE"
    return "ELIGIBLE_COMPLETED_WORKTREE"


def retire(repo, root, tree, expected, apply=False):
    state = review(repo, root, tree, expected)
    result = {"path": str(tree), "commit": expected, "state": state, "removed": False}
    if apply and state == "ELIGIBLE_COMPLETED_WORKTREE":
        # Git revalidates worktree status and locks; no --force.
        r = git(repo, "worktree", "remove", str(tree))
        result["removed"] = r.returncode == 0
        result["state"] = "REMOVED" if result["removed"] else "GIT_REFUSED"
    return result


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--integration", required=True)
    parser.add_argument("--reports-root", required=True)
    parser.add_argument("--completed-worktree", required=True)
    parser.add_argument("--commit", required=True)
    parser.add_argument("--retire-completed", action="store_true",
                        help="Caller confirms the exact task is complete and all workers stopped.")
    args = parser.parse_args()
    print(json.dumps(retire(args.integration, args.reports_root,
                            args.completed_worktree, args.commit,
                            args.retire_completed), sort_keys=True))
