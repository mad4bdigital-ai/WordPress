#!/usr/bin/env python3
"""Read-only, exact-commit branch and WordPress plugin reconciliation evidence."""
import argparse
import json
import os
import re
import subprocess
from functools import lru_cache
from pathlib import PurePosixPath


class Inventory:
    def __init__(self, root):
        self.root = root

    def git(self, *args):
        return subprocess.check_output(['git', '-C', self.root, *args])

    def commit(self, ref):
        return self.git('rev-parse', '--verify', '--end-of-options', ref + '^{commit}').decode().strip()

    def refs(self):
        rows = self.git('for-each-ref', '--format=%(refname)%09%(objectname)%09%(symref)',
                        'refs/heads', 'refs/remotes').decode().splitlines()
        return {name: self.commit(sha) for name, sha, sym in (r.split('\t') for r in rows) if not sym}

    @lru_cache(maxsize=None)
    def delta(self, base, head):
        fields = self.git('diff', '--raw', '-z', '--no-renames', '--no-abbrev', base, head, '--').split(b'\0')
        result = {}
        for meta, path in zip(fields[0:-1:2], fields[1:-1:2]):
            old_mode, new_mode, old_sha, new_sha, _ = meta[1:].decode().split()
            result[os.fsdecode(path)] = ((old_mode, old_sha), (new_mode, new_sha))
        return result

    @lru_cache(maxsize=None)
    def plugin(self, sha, slug):
        prefix = 'wp-content/plugins/' + slug
        entries = self.git('ls-tree', '-z', sha, '--', prefix).split(b'\0')
        if not entries[0]:
            return {'present': False, 'headers': []}
        meta = entries[0].split(b'\t', 1)[0].split()
        if meta[1] != b'tree':
            return {'present': True, 'tree': None, 'headers': []}
        tree = meta[2].decode()
        headers = []
        for item in self.git('ls-tree', '-z', tree).split(b'\0'):
            if not item:
                continue
            meta, name = item.split(b'\t', 1)
            mode, kind, blob = meta.split()
            if kind != b'blob' or mode not in (b'100644', b'100755') or not name.lower().endswith(b'.php'):
                continue
            raw = self.git('cat-file', 'blob', blob.decode())[:8192].decode('utf-8', 'replace')
            if not re.search(r'^\s*(?:/\*+\s*|\*\s*|//\s*|#\s*)?Plugin Name:\s*\S', raw, re.M | re.I):
                continue
            version = re.search(r'^\s*(?:/\*+\s*|\*\s*|//\s*|#\s*)?Version:\s*(\S+)', raw, re.M | re.I)
            headers.append({'entrypoint': os.fsdecode(name), 'blob': blob.decode(),
                            'version': version.group(1) if version else None})
        return {'present': True, 'tree': tree, 'headers': headers}

    def branch(self, master, head):
        counts = self.git('rev-list', '--left-right', '--count', master + '...' + head).decode().split()
        behind, ahead = map(int, counts)
        try:
            bases = self.git('merge-base', '--all', master, head).decode().splitlines()
        except subprocess.CalledProcessError as exc:
            if exc.returncode != 1:
                raise
            bases = []
        row = {'head': head, 'ahead': ahead, 'behind': behind, 'merge_bases': bases,
               'authorizing': False, 'retirement_authorized': False}
        if len(bases) != 1:
            return dict(row, state='UNRESOLVED_ANCESTRY', paths=[], plugins={})
        base = bases[0]
        source = self.delta(base, head)
        target = self.delta(base, master)
        paths, slugs = [], set()
        for path, (prior, candidate) in sorted(source.items()):
            current = target.get(path, (prior, prior))[1]
            state = ('REPRESENTED_EXACTLY' if candidate == current else
                     'CANDIDATE_ONLY' if prior == current else 'DIVERGENT_CONTENT')
            parts = PurePosixPath(path).parts
            slug = parts[2] if len(parts) >= 4 and parts[:2] == ('wp-content', 'plugins') else None
            if slug:
                slugs.add(slug)
            paths.append({'path': path, 'state': state, 'plugin': slug,
                          'ancestor': prior, 'branch': candidate, 'master': current})
        pending = [p for p in paths if p['state'] != 'REPRESENTED_EXACTLY']
        state = ('ANCESTOR_MERGED' if ahead == 0 else 'EXACT_TREE_EQUIVALENT'
                 if not self.delta(master, head) else 'BRANCH_DELTA_REPRESENTED'
                 if not pending else 'REVIEW_REQUIRED')
        return dict(row, state=state, paths=paths,
                    plugins={slug: {'master': self.plugin(master, slug), 'branch': self.plugin(head, slug)}
                             for slug in sorted(slugs)})

    def report(self, base, refs):
        master = self.commit(base)
        return {'contract': 'mad4b.repository-branch-inventory.v1', 'base': master,
                'authorizing': False, 'live_qualification': False,
                'branches': {name: self.branch(master, head) for name, head in sorted(refs.items())}}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', default='.')
    p.add_argument('--base', default='master')
    p.add_argument('--ref', action='append', default=[])
    a = p.parse_args()
    inv = Inventory(a.repo)
    refs = {r: inv.commit(r) for r in a.ref} if a.ref else inv.refs()
    print(json.dumps(inv.report(a.base, refs), indent=2, sort_keys=True))


if __name__ == '__main__':
    main()
