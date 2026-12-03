#!/usr/bin/env python3
"""Read-only branch divergence census; never approves, merges, or deletes.

A matching tip change is NOT proof the branch's earlier behavior is present.
Every non-ancestor ref stays a review candidate until independently certified.
"""
from __future__ import annotations
import argparse
from datetime import datetime, timezone
import json
from pathlib import Path
import re
import subprocess

from functools import lru_cache
import importlib.util


@lru_cache(maxsize=1)
def preflight_module():
    """Load the colocated optional dependency without changing sys.path."""
    path = Path(__file__).resolve().with_name('governance_scope_preflight.py')
    spec = importlib.util.spec_from_file_location('mad4b_census_preflight', path)
    if spec is None or spec.loader is None:
        raise ImportError('governance preflight module unavailable')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def git(repo: Path, *args: str, permitted=(0,)):
    process = subprocess.run(
        ['git', '-C', str(repo), *args],
        capture_output=True, text=True, check=False, timeout=65,
    )
    if process.returncode not in permitted:
        raise RuntimeError('GIT_CENSUS_FAILED:' + args[0])
    return process.returncode, process.stdout.strip()

def blob(repo: Path, sha: str, path: str):
    if not path or path.startswith(('/', '-')):
        return None
    code, data = git(repo, 'rev-parse', '--verify', sha + ':' + path,
                     permitted=(0, 128))
    return data if code == 0 and re.fullmatch('[a-f0-9]{40}', data) else None

def governance_observation(repo: Path, baseline: str, source: str,
                           head: str, branch: str) -> dict:
    """Independent planning inventory; never an admission decision."""
    unavailable = {
        'baseline_sha': baseline, 'head_sha': head,
        'observation_only': True, 'branch_admitted': False,
        'authorization_granted': False, 'merge_authorized': False,
        'live_master_verified': False,
    }
    try:
        rc, _ = git(repo, 'merge-base', '--is-ancestor', baseline, head,
                    permitted=(0, 1))
        if rc:
            return {**unavailable, 'status': 'unavailable',
                    'reason': 'baseline_not_ancestor_of_branch'}
        # Whole baseline-to-head path inventory, not the sampled tip paths.
        raw = subprocess.check_output(
            ['git', '-C', str(repo), 'diff', '--name-only', '-z',
             '--no-renames', baseline + '...' + head, '--'], timeout=65)
        paths = [p.decode('utf-8', errors='strict')
                 for p in raw.split(b'\x00') if p]
        if not paths:
            return {**unavailable, 'status': 'empty_diff',
                    'reason': 'no_changed_paths'}
        preflight = preflight_module()
        if not re.fullmatch(r'[0-9a-f]{40}', head):
            raise ValueError('exact candidate SHA required')
        candidates = preflight.read_candidate_tests(
            head, paths, reader=lambda *args: git(repo, *args)[1])
        return {**preflight.plan(source, paths, branch, baseline, candidates),
                'status': 'observed', 'head_sha': head}
    except (ValueError, SyntaxError, RuntimeError, ImportError, OSError, subprocess.SubprocessError):
        return {**unavailable, 'status': 'unavailable',
                'reason': 'scope_observation_failed'}


def build(repo: Path, candidate_ref: str = 'HEAD', tip_limit: int = 24,
          governance_base: str | None = None):
    _, head = git(repo, 'rev-parse', '--verify', candidate_ref + '^{commit}')
    _, name = git(repo, 'branch', '--show-current')
    _, refs = git(repo, 'for-each-ref',
                  '--format=%(refname:short)%09%(objectname)%09%(committerdate:unix)',
                  'refs/heads')
    source = None
    if governance_base is not None:
        if not re.fullmatch('[a-f0-9]{40}', governance_base):
            raise ValueError('exact governance baseline SHA required')
        preflight = preflight_module()
        _, source = git(repo, 'show', governance_base + ':' + preflight.VERIFIER)
        preflight.protected_inventory(source)
    rows = []
    for record in refs.splitlines():
        branch, commit, changed = record.split('\t')
        if commit == head:
            continue
        rc, _ = git(repo, 'merge-base', '--is-ancestor', commit, head,
                    permitted=(0, 1))
        if rc == 0:
            rows.append({'branch': branch, 'tip': commit,
                         'classification': 'contained_ancestor',
                         'unique_commits': 0})
            continue
        _, divergence = git(repo, 'rev-list', '--left-right', '--count',
                            head + '...' + commit)
        behind, unique = [int(x) for x in divergence.split()]
        _, subject = git(repo, 'log', '-1', '--format=%s', commit)
        _, filenames = git(repo, 'diff-tree', '--root', '--first-parent',
                           '--no-commit-id', '--name-only', '-r',
                           '--no-renames', commit)
        names = sorted(set(filenames.splitlines()))
        different = [
            path for path in names[:tip_limit]
            if blob(repo, commit, path) != blob(repo, head, path)
        ]
        rows.append({
            'branch': branch, 'tip': commit, 'tip_subject': subject,
            'tip_utc': datetime.fromtimestamp(int(changed), timezone.utc).isoformat(),
            'classification': 'divergent_review_required',
            'unique_commits': unique, 'candidate_commits_not_on_branch': behind,
            'tip_paths_total': len(names),
            'tip_paths_sampled': min(tip_limit, len(names)),
            'tip_paths_differ': different,
            'tip_comparison_truncated': len(names) > tip_limit,
            'whole_branch_semantic_parity_unverified': True,
        })
        if source is not None:
            rows[-1]['governance_scope_preflight'] = governance_observation(
                repo, governance_base, source, commit, branch)
    pending = sorted(
        (row for row in rows if row['classification'] == 'divergent_review_required'),
        key=lambda row: row['tip_utc'], reverse=True,
    )
    stable = sorted(
        (row for row in rows if row['classification'] == 'contained_ancestor'),
        key=lambda row: row['branch'],
    )
    cutoff = datetime.now(timezone.utc).timestamp() - 172800
    return {
        'contract': 'mad4b.unified-local-branch-census-readonly.v1',
        'candidate': head, 'current_worktree_branch': name,
        'observed_utc': datetime.now(timezone.utc).isoformat(),
        'counts': {
            'other_local_refs': len(rows),
            'contained_ancestors': len(stable),
            'divergent_review_required': len(pending),
            'recent_divergent_refs_48h': sum(
                datetime.fromisoformat(row['tip_utc']).timestamp() >= cutoff
                for row in pending
            ),
        },
        'branches': pending + stable,
        **({'governance_baseline_sha': governance_base,
            'governance_scope_observation_only': True}
           if governance_base is not None else {}),
        'auto_merge_authorized': False,
        'auto_delete_authorized': False,
        'signed_release_authorized': False,
        'source_coverage_proven_by_this_census': False,
        'warning': ('Tip byte comparison is not whole-branch semantic proof; '
                    'preserve divergent refs until independently reviewed.'),
    }

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--repo', type=Path, required=True)
    parser.add_argument('--candidate', default='HEAD')
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--governance-base', help='exact trusted baseline SHA; optional advisory full-path review')
    opt = parser.parse_args()
    report = build(opt.repo, opt.candidate, governance_base=opt.governance_base)
    opt.output.parent.mkdir(parents=True, exist_ok=True)
    opt.output.write_text(json.dumps(report, indent=2, ensure_ascii=False) + '\n')
    print(json.dumps({
        'state': 'BRANCH_CENSUS_ONLY__SEMANTIC_REVIEW_REQUIRED',
        'candidate': report['candidate'],
        'counts': report['counts'],
        'auto_merge_authorized': False, 'auto_delete_authorized': False,
    }, sort_keys=True))

if __name__ == '__main__':
    main()
