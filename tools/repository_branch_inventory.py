#!/usr/bin/env python3
"""Read-only, exact-commit branch and WordPress plugin reconciliation evidence."""
import argparse
import hashlib
import json
import os
import re
import subprocess
from functools import lru_cache
from pathlib import Path, PurePosixPath
import sys

# Reuse the original architecture graph traversal and cycle detection.
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'ops/company-code-release-v1'))
from architecture_impact import analyze


class Inventory:
    def __init__(self, root):
        self.root = root

    def git(self, *args):
        return subprocess.check_output(['git', '-C', self.root, '--literal-pathspecs', *args])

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

    def plugin_header(self, blob, name):
        raw = self.git('cat-file', 'blob', blob)[:8192].decode('utf-8', 'replace')
        if not re.search(r'^\s*(?:/\*+\s*|\*\s*|//\s*|#\s*)?Plugin Name:\s*\S', raw, re.M | re.I):
            return None
        version = re.search(r'^\s*(?:/\*+\s*|\*\s*|//\s*|#\s*)?Version:\s*(\S+)', raw, re.M | re.I)
        requirements = re.search(r'^\s*(?:/\*+\s*|\*\s*|//\s*|#\s*)?Requires Plugins:[ \t]*([^\r\n]*)', raw, re.M | re.I)
        tokens = [v.strip() for v in requirements.group(1).split(',') if v.strip()] if requirements else []
        valid = sorted({v for v in tokens if re.fullmatch(r'[a-z0-9][a-z0-9_-]*', v)})
        invalid = sorted(set(tokens) - set(valid))
        return {'entrypoint': name, 'blob': blob, 'version': version.group(1) if version else None,
                'requires_plugins': valid, 'invalid_dependency_tokens': invalid}

    @lru_cache(maxsize=None)
    def plugin(self, sha, slug):
        prefix = 'wp-content/plugins/' + slug
        entries = self.git('ls-tree', '-z', sha, '--', prefix).split(b'\0')
        if not entries[0]:
            return {'present': False, 'headers': []}
        meta = entries[0].split(b'\t', 1)[0].split()
        if meta[1] != b'tree':
            header = (self.plugin_header(meta[2].decode(), slug)
                      if meta[0] in (b'100644', b'100755') and slug.lower().endswith('.php') else None)
            return {'present': True, 'tree': None, 'blob': meta[2].decode(),
                    'headers': [header] if header else []}
        tree = meta[2].decode()
        headers = []
        for item in self.git('ls-tree', '-z', tree).split(b'\0'):
            if not item:
                continue
            meta, name = item.split(b'\t', 1)
            mode, kind, blob = meta.split()
            if kind != b'blob' or mode not in (b'100644', b'100755') or not name.lower().endswith(b'.php'):
                continue
            header = self.plugin_header(blob.decode(), os.fsdecode(name))
            if header:
                headers.append(header)
        return {'present': True, 'tree': tree, 'headers': headers}

    def plugin_inventory(self, sha):
        root = self.git('ls-tree', '-z', sha, '--', 'wp-content/plugins').split(b'\0')[0]
        if not root:
            return {}
        mode, kind, tree = root.split(b'\t', 1)[0].split()
        if kind != b'tree':
            return {}
        names = []
        for row in self.git('ls-tree', '-z', tree.decode()).split(b'\0'):
            if not row:
                continue
            meta, name = row.split(b'\t', 1)
            mode, kind, _ = meta.split()
            if kind == b'tree' or (kind == b'blob' and name.lower().endswith(b'.php')):
                names.append(os.fsdecode(name))
        return {name: self.plugin(sha, name) for name in sorted(names)}

    @lru_cache(maxsize=None)
    def dependency_graph(self, sha):
        """Declared WordPress header edges only; no inferred live dependency grants."""
        plugins = self.plugin_inventory(sha)
        ids = {name: 'plugin:' + name for name in plugins}
        nodes = {node: {'id': node, 'kind': 'plugin', 'key': name}
                 for name, node in ids.items()}
        aliases = {}
        gaps, edges = [], []
        for name, item in plugins.items():
            headers = item['headers']
            if len(headers) != 1:
                gaps.append({'plugin': name, 'reason': 'ENTRYPOINT_MISSING_OR_AMBIGUOUS',
                             'entrypoints': [h['entrypoint'] for h in headers]})
                continue
            # WordPress identifies dependencies by slug, not by display title.
            alias = name[:-4] if name.endswith('.php') and item.get('tree') is None else name
            aliases.setdefault(alias, []).append(name)
        for name, item in plugins.items():
            for header in item['headers']:
                if header['invalid_dependency_tokens']:
                    gaps.append({'plugin': name, 'reason': 'INVALID_DECLARED_DEPENDENCY',
                                 'tokens': header['invalid_dependency_tokens']})
                for required in header['requires_plugins']:
                    matches = aliases.get(required, [])
                    if len(matches) == 1:
                        target = ids[matches[0]]
                    else:
                        target = 'unresolved-plugin:' + required
                        nodes[target] = {'id': target, 'kind': 'unresolved_plugin', 'key': required}
                        gaps.append({'plugin': name, 'dependency': required,
                                     'reason': 'DEPENDENCY_NOT_IN_SOURCE_OR_AMBIGUOUS',
                                     'candidates': sorted(matches)})
                    # Preserve ambiguous consumer entrypoint declarations as candidates,
                    # rather than silently selecting one as the installed owner.
                    relation = 'DEPENDS_ON' if len(item['headers']) == 1 else 'LOADS_CANDIDATE'
                    edges.append({'source': ids[name], 'target': target, 'relation': relation,
                                  'evidence': {'contract': 'wordpress.requires-plugins.header',
                                               'entrypoint': header['entrypoint'], 'blob': header['blob']}})
        graph = {'contract': 'mad4b.architecture.evidence-graph.v1', 'source_commit': sha,
                 'nodes': [nodes[k] for k in sorted(nodes)], 'edges': edges, 'gaps': gaps,
                 'transfer_authorized': False, 'coverage_complete': False}
        graph['graph_sha256'] = hashlib.sha256(json.dumps(graph, sort_keys=True,
                                                separators=(',', ':')).encode()).hexdigest()
        return graph

    def change_impact(self, base, head, paths, architecture_graphs=None):
        """Evaluate each revision separately, then union their affected identities.
        A removed dependency must remain visible in the previous-revision analysis.
        """
        changed = {p['plugin'] for p in paths if p['plugin']}
        unscoped = sorted(p['path'] for p in paths if not p['plugin'])
        result = {'contract': 'mad4b.repository-plugin-impact.v1', 'base': base, 'head': head,
                  'direct_plugins': sorted(changed), 'unscoped_changed_paths': unscoped,
                  'dependency_coverage_complete': False, 'authorizing': False,
                  'qualification_scope_only': True, 'snapshots': {}}
        impacted, candidate = set(), set()
        for label, sha in (('base', base), ('head', head)):
            graph = self.dependency_graph(sha)
            ids = {n['id'] for n in graph['nodes']}
            roots = {k for name in changed for k in ('plugin:' + name, 'unresolved-plugin:' + name) if k in ids}
            # A newly added or removed single-file plugin can also satisfy a slug.
            roots.update('unresolved-plugin:' + n[:-4] for n in changed
                         if n.endswith('.php') and 'unresolved-plugin:' + n[:-4] in ids)
            report = analyze(graph, roots)
            def plugin_names(items):
                return {x.split(':', 1)[1] for x in items if x.startswith('plugin:')}
            impacted.update(plugin_names(report['impacted']))
            candidate.update(plugin_names(report['candidate_impacted']))
            result['snapshots'][label] = {
                'source_commit': sha, 'graph_sha256': graph['graph_sha256'],
                'roots': sorted(roots), 'cycles': report['cycles'],
                'declared_dependency_order': report['declared_dependency_order'],
                'declared_impacted': report['impacted'], 'candidate_impacted': report['candidate_impacted'],
                'dependency_count': report['dependency_count'], 'gaps': graph['gaps'],
                'edges': graph['edges']}
            if architecture_graphs and sha in architecture_graphs:
                existing = architecture_graphs[sha]
                if (existing.get('contract') != 'mad4b.architecture.evidence-graph.v1'
                        or existing.get('source_commit') != sha or existing.get('transfer_authorized') is not False):
                    raise ValueError('Architecture graph must be bound to exact revision and non-authorizing')
                known = {n['id'] for n in existing['nodes']}
                requested = {'source_file:' + p['path'] for p in paths}
                observed = analyze(existing, requested & known)
                result['snapshots'][label]['architecture_evidence'] = {
                    'missing_roots': sorted(requested - known),
                    'declared_impacted': observed['impacted'],
                    'lexical_candidate_impacted': observed['candidate_impacted'],
                    'cycles': observed['cycles'], 'coverage_complete': False}
                lexical_plugins = set()
                for ident in observed['candidate_impacted']:
                    if ident.startswith('source_file:wp-content/plugins/'):
                        parts = PurePosixPath(ident.removeprefix('source_file:')).parts
                        if len(parts) >= 3:
                            lexical_plugins.add(parts[2])
                candidate.update(lexical_plugins)
                # The original lexical graph may identify a plugin consumer
                # whose own declared dependents must also be requalified.
                lexical_roots = {'plugin:' + name for name in lexical_plugins} & ids
                combined = analyze(graph, roots | lexical_roots)
                candidate.update(plugin_names(combined['candidate_impacted']))
                result['snapshots'][label]['architecture_evidence']['candidate_plugin_roots'] = sorted(lexical_plugins)
                result['snapshots'][label]['architecture_evidence']['candidate_declared_downstream'] = combined['candidate_impacted']
        result['declared_impacted_plugins'] = sorted(impacted | changed)
        result['candidate_impacted_plugins'] = sorted(candidate | impacted | changed)
        result['requires_live_dependency_verification'] = True
        result['scope_state'] = ('NO_PENDING_SOURCE_DELTA' if not paths else
                                 'PARTIAL_REVIEW_REQUIRED')
        result['impact_sha256'] = hashlib.sha256(json.dumps(result, sort_keys=True,
                                                 separators=(',', ':')).encode()).hexdigest()
        return result

    def branch(self, master, head, architecture_graphs=None):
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
            slug = parts[2] if len(parts) >= 3 and parts[:2] == ('wp-content', 'plugins') else None
            scope = ('plugin' if slug else 'mu-plugin' if parts[:2] == ('wp-content', 'mu-plugins')
                     else 'theme' if parts[:2] == ('wp-content', 'themes') else 'repository')
            if slug:
                slugs.add(slug)
            paths.append({'path': path, 'state': state, 'plugin': slug, 'scope': scope,
                          'ancestor': prior, 'branch': candidate, 'master': current})
        pending = [p for p in paths if p['state'] != 'REPRESENTED_EXACTLY']
        state = ('ANCESTOR_MERGED' if ahead == 0 else 'EXACT_TREE_EQUIVALENT'
                 if not self.delta(master, head) else 'BRANCH_DELTA_REPRESENTED'
                 if not pending else 'REVIEW_REQUIRED')
        # Scope impact to the exact master/branch difference, not just the
        # merge-base delta: a represented historical change needs no replay.
        impact_paths = []
        for path in self.delta(master, head):
            parts = PurePosixPath(path).parts
            slug = parts[2] if len(parts) >= 3 and parts[:2] == ('wp-content', 'plugins') else None
            impact_paths.append({'path': path, 'plugin': slug})
        # An already merged ancestor does not propose reverting newer master work.
        if ahead == 0 or state in ('EXACT_TREE_EQUIVALENT', 'BRANCH_DELTA_REPRESENTED'):
            impact_paths = []
        else:
            pending_paths = {p['path'] for p in pending}
            impact_paths = [p for p in impact_paths if p['path'] in pending_paths]
        return dict(row, state=state, paths=paths,
                    change_impact=self.change_impact(master, head, impact_paths, architecture_graphs),
                    plugins={slug: {'master': self.plugin(master, slug), 'branch': self.plugin(head, slug)}
                             for slug in sorted(slugs)})

    def report(self, base, refs, architecture_graphs=None):
        if self.git('rev-parse', '--is-shallow-repository').strip() == b'true':
            raise ValueError('Complete Git history is required for branch reconciliation')
        master = self.commit(base)
        return {'contract': 'mad4b.repository-branch-inventory.v1', 'base': master,
                'authorizing': False, 'live_qualification': False,
                'base_plugins': self.plugin_inventory(master),
                'branches': {name: self.branch(master, head, architecture_graphs) for name, head in sorted(refs.items())}}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', default='.')
    p.add_argument('--base', default='master')
    p.add_argument('--ref', action='append', default=[])
    p.add_argument('--architecture-graph', action='append', default=[], help='Optional existing exact-commit architecture evidence JSON; repeat per revision')
    a = p.parse_args()
    inv = Inventory(a.repo)
    refs = {r: inv.commit(r) for r in a.ref} if a.ref else inv.refs()
    graphs = {}
    for path in a.architecture_graph:
        graph = json.loads(Path(path).read_text(encoding='utf-8'))
        sha = graph.get('source_commit')
        if (not isinstance(sha, str) or inv.commit(sha) != sha or sha in graphs
                or graph.get('contract') != 'mad4b.architecture.evidence-graph.v1'
                or graph.get('transfer_authorized') is not False):
            raise ValueError('Invalid or duplicate exact-revision architecture evidence')
        graphs[sha] = graph
    print(json.dumps(inv.report(a.base, refs, graphs), indent=2, sort_keys=True))


if __name__ == '__main__':
    main()
