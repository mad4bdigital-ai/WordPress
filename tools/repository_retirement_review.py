#!/usr/bin/env python3
"""Project retirement review candidates, never delete or disable components."""
import argparse
import json
import re
import subprocess
from pathlib import Path
from repository_branch_inventory import Inventory
from repository_evidence_ledger import digest
from runtime_release_set_review import prepare, SOURCE_REGISTRY

REPRESENTED = {'ANCESTOR_MERGED', 'EXACT_TREE_EQUIVALENT', 'BRANCH_DELTA_REPRESENTED'}


def branch_review(name, row, baseline):
    state = row['state']
    pending = [p['path'] for p in row['paths'] if p['state'] != 'REPRESENTED_EXACTLY']
    if row['head'] == baseline:
        decision = 'BASELINE_OR_ALIAS_RETAIN'
    elif state in REPRESENTED and (state == 'ANCESTOR_MERGED' or not pending):
        decision = 'SOURCE_HISTORY_REVIEW_CANDIDATE'
    elif state == 'UNRESOLVED_ANCESTRY':
        decision = 'ANCESTRY_REVIEW_REQUIRED'
    else:
        decision = 'UNREPRESENTED_SOURCE_RETAIN'
    return {'ref': name, 'head': row['head'], 'source_state': state,
            'decision': decision, 'ahead': row['ahead'], 'behind': row['behind'],
            'unrepresented_paths': sorted(pending),
            'open_pr_and_protection_review_required': True,
            'external_reference_review_required': True,
            'retirement_authorized': False}


def source_rows(inv, ref):
    try:
        raw = json.loads(inv.git('show', ref + ':' + SOURCE_REGISTRY))
    except (ValueError, subprocess.CalledProcessError):
        return None
    if raw.get('contract') != 'mad4b.cross-plugin-sources.v1' or not isinstance(raw.get('sources'), list):
        return None
    rows = {}
    for row in raw['sources']:
        if (not isinstance(row, dict) or not isinstance(row.get('id'), str)
                or not row['id'] or row['id'] in rows):
            return None
        rows[row['id']] = row
    return rows


def slug(row):
    path = row.get('plugin_subdirectory')
    if isinstance(path, str) and re.fullmatch(r'wp-content/plugins/[a-z0-9][a-z0-9_-]*', path):
        return path.split('/')[-1]
    return None


def consumers(graph, name):
    declared, lexical, mu = set(), set(), set()
    prefix = 'wp-content/plugins/' + name + '/'
    for edge in graph.get('edges', []):
        if edge.get('provider') == name and edge.get('consumer') != name:
            declared.add(edge['consumer'])
    for key, dest in (('plugin_class_observation', lexical), ('mu_class_observation', mu)):
        for row in graph.get(key, {}).get('references', []):
            if any(p.startswith(prefix) for p in row.get('declaration_paths', [])):
                if row.get('consumer') != name:
                    dest.add(row['consumer'])
    return {'declared_or_literal_consumers': sorted(declared),
            'lexical_plugin_consumers': sorted(lexical), 'mu_consumers': sorted(mu)}


def plugin_review(inv, ref, graph, rows):
    result = []
    if rows is None:
        return result
    for ident, old in sorted(rows.items()):
        if old.get('review_state') != 'legacy_retirement_pending':
            continue
        name = slug(old)
        replacement = rows.get(old.get('replacement_source_id'), {})
        new = slug(replacement)
        legacy = inv.plugin(ref, name) if name else {}
        successor = inv.plugin(ref, new) if new else {}
        refs = consumers(graph, name) if name else {}
        gaps = []
        if (not name or not new or name == new or
                old.get('repository') != 'mad4bdigital-ai/WordPress' or
                replacement.get('repository') != old.get('repository')):
            gaps.append('REPLACEMENT_IDENTITY_UNRESOLVED')
        if not legacy.get('present'):
            gaps.append('LEGACY_SOURCE_ABSENCE_REVIEW_REQUIRED')
        headers = successor.get('headers', [])
        if len(headers) != 1 or not successor.get('tree'):
            gaps.append('REPLACEMENT_ENTRYPOINT_UNRESOLVED')
        else:
            entry = new + '/' + headers[0]['entrypoint']
            if entry != replacement.get('plugin_file'):
                gaps.append('REPLACEMENT_ENTRYPOINT_MISMATCH')
        if (replacement.get('review_state') != 'source_reviewed_artifact_certified'
                or replacement.get('package_certification') != 'certified'):
            gaps.append('REPLACEMENT_PACKAGE_CERTIFICATION_PENDING')
        pin = replacement.get('source_commit_sha')
        archive = replacement.get('artifact_sha256')
        if (not isinstance(pin, str) or not re.fullmatch('[a-f0-9]{40}', pin)
                or not isinstance(archive, str) or not re.fullmatch('[a-f0-9]{64}', archive)):
            gaps.append('CERTIFIED_ARTIFACT_IDENTITY_UNAVAILABLE')
        elif new:
            try:
                inv.git('merge-base', '--is-ancestor', pin, ref)
                pinned = inv.plugin(pin, new)
                if (not pinned.get('tree') or pinned['tree'] != successor.get('tree')
                        or len(headers) != 1 or headers[0]['version'] != replacement.get('artifact_version')):
                    gaps.append('REPLACEMENT_SOURCE_OR_VERSION_DRIFT')
            except subprocess.CalledProcessError:
                gaps.append('CERTIFIED_SOURCE_PIN_UNAVAILABLE')
        if any(refs.values()):
            gaps.append('LEGACY_CONSUMERS_REMAIN_OBSERVED')
        # Even an empty static consumer list is not proof of runtime closure.
        gaps.extend(('INDEPENDENT_LIVE_OWNERSHIP_REQUIRED', 'RUNTIME_DEPENDENCY_CLOSURE_REQUIRED',
                     'OFFICIAL_PACKAGE_READBACK_REQUIRED', 'DATA_AND_ROLLBACK_REVIEW_REQUIRED'))
        result.append({'source_id': ident, 'plugin': name, 'replacement_source_id': old.get('replacement_source_id'),
                       'replacement_plugin': new, 'legacy_tree': legacy.get('tree'),
                       'replacement_tree': successor.get('tree'),
                       'replacement_registry_state': replacement.get('review_state'),
                       'observed_consumers': refs, 'gaps': sorted(set(gaps)),
                       'state': 'RETAIN_PENDING_QUALIFICATION', 'retirement_authorized': False})
    return result


def retirement_report(inv, base, refs, *, source_ref=None):
    inventory = inv.report(base, refs)
    base = inventory['base']
    ref = inv.commit(source_ref or base)
    # Use original dependency observation; no separate PHP scanner.
    release = prepare(Path(inv.root), ref, ref)
    graph = release['dependency_observation']
    rows = source_rows(inv, ref)
    plugins = inv.plugin_inventory(ref)
    groups = {}
    for name, item in plugins.items():
        # Tree equality is content evidence only, never semantic ownership.
        tree = item.get('tree')
        if tree:
            groups.setdefault(tree, []).append(name)
    duplicates = [{'tree': tree, 'plugins': sorted(names),
                   'state': 'EXACT_TREE_DUPLICATE_REVIEW', 'retirement_authorized': False}
                  for tree, names in sorted(groups.items()) if len(names) > 1]
    report = {'contract': 'mad4b.repository-retirement-review.v1', 'base': base,
              'source_commit': ref, 'source_registry_observed': rows is not None,
              'branches': [branch_review(n, r, base) for n, r in sorted(inventory['branches'].items())],
              'legacy_plugins': plugin_review(inv, ref, graph, rows),
              'duplicate_plugin_trees': duplicates,
              'dependency_observation_sha256': digest(graph),
              'dependency_coverage_complete': False, 'full_remote_ref_census_proven': False,
              'live_ownership_verified': False, 'retirement_authorized': False,
              'authorizing': False, 'deleted_refs': [], 'removed_plugins': [], 'disabled_plugins': []}
    report['report_sha256'] = digest(report)
    return report


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', default='.')
    p.add_argument('--base', default='master')
    p.add_argument('--ref', action='append', default=[])
    p.add_argument('--source-ref')
    a = p.parse_args()
    inv = Inventory(a.repo)
    refs = {r: inv.commit(r) for r in a.ref} if a.ref else inv.refs()
    print(json.dumps(retirement_report(inv, a.base, refs, source_ref=a.source_ref), indent=2, sort_keys=True))


if __name__ == '__main__':
    main()
