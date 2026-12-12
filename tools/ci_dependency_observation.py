#!/usr/bin/env python3
"""Discover literal repository dependencies recursively from exact Git objects.

This is an observation graph, not a complete program dependency graph.
Computed paths, shell expansion, runtime includes, external tools and network
inputs may be absent. No edge or absence of an edge authorizes skipping a job.
"""
from __future__ import annotations

import argparse
import ast
from collections import deque
import json
import posixpath
import re
from pathlib import Path

from ci_qualification_identity import canonical_digest, commit_tree, entries, git

# Match path-shaped tokens, not arbitrary substring occurrences.
PATH = re.compile(r"(?<![A-Za-z0-9_./:$-])(?:\./[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*|[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)+)/?(?![A-Za-z0-9_./-])")
TEXT = {".yml", ".yaml", ".py", ".php", ".sh", ".bash", ".js", ".mjs", ".cjs", ".ts", ".json", ".toml", ".xml"}
CONTRACT = "mad4b.ci-dependency-observation.v1"


class Inventory:
    def __init__(self, repo, commit):
        self.repo = repo
        self.commit = commit
        self.tree = commit_tree(repo, commit)
        self.files = {row[0]: tuple(row[1:]) for row in entries(repo, self.tree, [])}
        self.directories = set()
        for path in self.files:
            parent = posixpath.dirname(path)
            while parent:
                self.directories.add(parent)
                parent = posixpath.dirname(parent)
        self.cache = {}
        self.workflows = sorted(p for p in self.files
                                if posixpath.dirname(p) == ".github/workflows"
                                and Path(p).suffix in {".yml", ".yaml"})

    def references(self, path):
        if path in self.cache:
            return self.cache[path]
        refs, unresolved = set(), set()
        mode, kind, _ = self.files[path]
        suffix = Path(path).suffix
        if kind != "blob" or mode == "120000":
            unresolved.add("NON_REGULAR_INPUT")
        elif suffix in TEXT:
            raw = git(self.repo, "show", self.commit + ":" + path)
            try:
                source = raw.decode("utf-8")
            except UnicodeDecodeError:
                source = ""
                unresolved.add("NON_UTF8_INPUT")
            for m in PATH.finditer(source):
                token = m.group().removeprefix("./").rstrip("/")
                if token in self.files:
                    refs.add(token)
                elif token in self.directories:
                    # A literal directory is an observation of all its members.
                    refs.update(p for p in self.files if p.startswith(token + "/"))
            if suffix == ".py":
                try:
                    tree = ast.parse(source)
                except SyntaxError:
                    unresolved.add("PYTHON_PARSE_ERROR")
                else:
                    for node in ast.walk(tree):
                        if isinstance(node, ast.Import):
                            names = [(n.name, 0) for n in node.names]
                        elif isinstance(node, ast.ImportFrom):
                            names = [(node.module or "", node.level)]
                            if not node.module:
                                names = [(n.name, node.level) for n in node.names]
                        else:
                            continue
                        for name, level in names:
                            base = posixpath.dirname(path)
                            for _ in range(max(0, level - 1)):
                                base = posixpath.dirname(base)
                            roots = [base] if level else [base, "", "tools"]
                            for root in roots:
                                stem = posixpath.join(root, name.replace(".", "/"))
                                for p in (stem+".py", stem+"/__init__.py"):
                                    if p in self.files:
                                        refs.add(p)
            if suffix == ".php":
                for match in re.finditer(r'''(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*['"]([^'"]+)['"]''', source):
                    p = posixpath.normpath(posixpath.dirname(path) + "/" + match.group(1).lstrip("/"))
                    if p in self.files:
                        refs.add(p)
                    else:
                        unresolved.add("UNRESOLVED_LITERAL_PHP_INCLUDE")
        refs.discard(path)
        result = (refs, unresolved)
        self.cache[path] = result
        return result

    def closure(self, workflow):
        if workflow not in self.files:
            return set(), {"WORKFLOW_ABSENT"}
        visited, warnings = set(), set()
        queue = deque([workflow])
        while queue:
            path = queue.popleft()
            if path in visited:
                continue
            visited.add(path)
            refs, unresolved = self.references(path)
            warnings.update(unresolved)
            queue.extend(sorted(refs - visited))
        return visited, warnings


def observe(repo, prior, candidate, workflows=()):
    a, b = Inventory(repo, prior), Inventory(repo, candidate)
    all_workflows = sorted(set(a.workflows) | set(b.workflows))
    selected = sorted(set(workflows)) if workflows else all_workflows
    if any(w not in all_workflows for w in selected):
        raise ValueError("unknown workflow")
    changed = {p for p in a.files.keys() | b.files.keys() if a.files.get(p) != b.files.get(p)}
    rows = []
    for workflow in selected:
        old, wa = a.closure(workflow)
        new, wb = b.closure(workflow)
        observed = old | new
        affected = sorted(changed & observed)
        added, removed = sorted(new - old), sorted(old - new)
        state = ("OBSERVED_INPUT_CHANGE" if affected or added or removed
                 else "NO_OBSERVED_CHANGE_CLOSURE_UNPROVEN")
        rows.append({
            "workflow": workflow, "state": state,
            "prior_input_count": len(old), "candidate_input_count": len(new),
            "changed_observed_inputs": affected, "added_inputs": added, "removed_inputs": removed,
            "prior_digest": canonical_digest([[p, *a.files[p]] for p in sorted(old)]),
            "candidate_digest": canonical_digest([[p, *b.files[p]] for p in sorted(new)]),
            "warnings": sorted(wa | wb), "skip_authorized": False,
        })
    return {"contract": CONTRACT, "prior": prior, "candidate": candidate,
            "changed_path_count": len(changed), "workflow_count": len(rows),
            "observed_affected_count": sum(r["state"] == "OBSERVED_INPUT_CHANGE" for r in rows),
            "rows": rows, "dependency_closure_verified": False,
            "reuse_authorized": False, "skip_authorized": False, "release_authorized": False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--repo", type=Path, default=Path("."))
    p.add_argument("--prior", required=True)
    p.add_argument("--candidate", required=True)
    p.add_argument("--workflow", action="append", default=[])
    p.add_argument("--output", type=Path, required=True)
    a = p.parse_args()
    result = observe(a.repo, a.prior, a.candidate, a.workflow)
    a.output.write_text(json.dumps(result, sort_keys=True, indent=2) + "\n")
    print(json.dumps({k: v for k, v in result.items() if k != "rows"}, sort_keys=True))


if __name__ == "__main__":
    main()
