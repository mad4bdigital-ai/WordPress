#!/usr/bin/env python3
"""Incremental component qualification projection; never a release or test-skip gate."""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

from repository_branch_inventory import Inventory
from runtime_release_set_review import prepare, historical_source_reviews, incremental_review
from generic_plugin_source_review import SourceReviewError

COVERAGE = 'governance/production-readiness/capability-coverage.json'
SPECIAL = {'mad4b-site-control-plane': 'original_control_plane_adapter_distribution',
           'mcp-adapter': 'original_control_plane_adapter_distribution',
           'dynamic-filter-seo-bridge': 'original_dfsb_release_review'}


def digest(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(',', ':')).encode()).hexdigest()


def blob(inv, ref, path):
    raw = inv.git('ls-tree', '-z', ref, '--', path).split(b'\0')[0]
    if not raw:
        return None
    mode, kind, oid = raw.split(b'\t', 1)[0].decode().split()
    return oid if kind == 'blob' and mode in ('100644', '100755') else None


def package_reference(inv, base, head, slug, row, recorded):
    """Read the immutable existing registry only. Never attest an archive from metadata."""
    result = {'state': 'NO_MATCHING_SOURCE_RECORD', 'archive_verified': False,
              'release_authorized': False, 'package_reuse_authorized': False}
    if not recorded:
        return result
    result['source_id'] = recorded.get('id')
    result['build_contract'] = recorded.get('build_contract')
    if recorded.get('repository') != 'mad4bdigital-ai/WordPress':
        return dict(result, state='EXTERNAL_SOURCE_REVIEW_REQUIRED')
    if recorded.get('review_state') == 'legacy_retirement_pending':
        return dict(result, state='LEGACY_COMPATIBILITY_REVIEW_REQUIRED')
    if recorded.get('review_state') == 'source_reviewed_artifact_certified':
        pin, version, archive = (recorded.get(k) for k in
            ('source_commit_sha', 'artifact_version', 'artifact_sha256'))
    elif (recorded.get('review_state') == 'source_reviewed_artifact_pending'
          and recorded.get('candidate_state') == 'REVIEW_ONLY_SOURCE_PINNED'):
        pin, version, archive = (recorded.get(k) for k in
            ('candidate_source_commit_sha', 'candidate_artifact_version', 'candidate_archive_sha256'))
    else:
        return dict(result, state='SOURCE_REVIEW_REQUIRED')
    result.update(source_commit=pin, version=version, declared_archive_sha256=archive)
    if not isinstance(pin, str) or not re.fullmatch('[a-f0-9]{40}', pin):
        return dict(result, state='SOURCE_PIN_UNAVAILABLE')
    try:
        if inv.commit(pin) != pin:
            raise ValueError('nonexact pin')
        inv.git('merge-base', '--is-ancestor', pin, base)
        prior = inv.plugin(pin, slug)
    except (ValueError, subprocess.CalledProcessError):
        return dict(result, state='SOURCE_PIN_NOT_IN_OBSERVED_BASELINE')
    headers = prior.get('headers', [])
    if (len(headers) != 1 or headers[0].get('version') != version
            or recorded.get('plugin_subdirectory') != 'wp-content/plugins/' + slug
            or not prior.get('tree') or prior.get('tree') != row.get('source_tree')
            or version != row.get('source_version')
            or recorded.get('plugin_file') != (row.get('entry_path') or '').removeprefix('wp-content/plugins/')):
        return dict(result, state='SOURCE_OR_VERSION_CHANGED')
    if not isinstance(archive, str) or not re.fullmatch('[a-f0-9]{64}', archive):
        return dict(result, state='EXACT_SOURCE_MATCH_ARCHIVE_EVIDENCE_MISSING')
    return dict(result, state='EXACT_SOURCE_MATCH_ARCHIVE_VERIFICATION_REQUIRED',
                source_tree=prior['tree'],
                official_master_intake_required=(recorded.get('build_contract') == 'github-master-package.v1'
                                                and slug not in SPECIAL),
                verification_lane=SPECIAL.get(slug, 'original_independent_component_handoff'))


def mapped_tests(inv, base, head, changed):
    """Existing reviewed source/test links are scheduling hints, not passing tests."""
    by_path = {}
    gaps = []
    for ref in (base, head):
        try:
            doc = json.loads(inv.git('show', ref + ':' + COVERAGE))
            records = doc['reviewed_changes']
            if not isinstance(records, list):
                raise ValueError('invalid reviewed changes')
        except (ValueError, KeyError, subprocess.CalledProcessError):
            gaps.append({'revision': ref, 'reason': 'REVIEW_MAPPING_UNAVAILABLE'})
            continue
        for record in records:
            if not isinstance(record, dict) or record.get('status') != 'reviewed_for_ci_only':
                continue
            path = record.get('path')
            if path not in changed:
                continue
            oid = blob(inv, ref, path)
            if oid is None or oid != record.get('source_blob_sha'):
                continue
            for test in record.get('regression_tests', []):
                if (not isinstance(test, str) or test.startswith('/') or '..' in test.split('/')
                        or not test.endswith(('.php', '.py', '.js', '.mjs'))):
                    continue
                entry = by_path.setdefault(path, {}).setdefault(test, set())
                entry.add(ref)
    rows = []
    for path in sorted(changed):
        tests = [{'path': test, 'mapping_revisions': sorted(refs),
                  'current_test_blob': blob(inv, head, test), 'pass_verified': False}
                 for test, refs in sorted(by_path.get(path, {}).items())]
        rows.append({'source_path': path, 'tests': tests,
                     'state': 'MAPPED_CANDIDATES' if any(t['current_test_blob'] for t in tests)
                              else 'NO_CURRENT_MAPPED_TEST'})
    return rows, gaps


def qualification_plan(inv, base, head):
    base, head = inv.commit(base), inv.commit(head)
    inv.git('merge-base', '--is-ancestor', base, head)
    branch = inv.branch(base, head)
    # This is the original release-set implementation and original dependency
    # observation, not a parallel package builder or compatibility certificate.
    release = prepare(Path(inv.root), base, head)
    if (release.get('baseline_commit') != base or release.get('source_commit') != head
            or release.get('release_certified') is not False):
        raise ValueError('original release set identity mismatch')
    impact = branch['change_impact']
    incremental = release['incremental_review']
    # Observe previous lexical consumers too: removing a class reference or
    # literal include must not erase the old affected component.
    before = prepare(Path(inv.root), base, base)
    if before.get('source_commit') != base or before.get('release_certified') is not False:
        raise ValueError('baseline release observation identity mismatch')
    previous_impact = incremental_review(release['components'], before['dependency_observation'])
    direct = set(impact['direct_plugins']) | set(incremental['changed_source_components'])
    affected = (set(impact['candidate_impacted_plugins']) | direct |
                set(incremental['unchanged_dependency_review_components']) |
                set(previous_impact['unchanged_dependency_review_components']))
    rows = {r['plugin']: r for r in release['components']}
    records = historical_source_reviews(Path(inv.root), base)
    components = []
    for name in sorted(affected):
        row = rows.get(name)
        if row is None:
            components.append({'plugin': name, 'state': 'ORIGINAL_RELEASE_LANE_UNRESOLVED',
                               'scope': 'DIRECT' if name in direct else 'DEPENDENT',
                               'release_authorized': False})
            continue
        ref = package_reference(inv, base, head, name, row, records.get(name))
        lane = SPECIAL.get(name, 'original_independent_component_handoff')
        components.append({'plugin': name, 'scope': 'DIRECT' if name in direct else 'DEPENDENT',
                           'source_tree_changed': row['changed'], 'source_tree': row['source_tree'],
                           'baseline_version': row['baseline_version'], 'source_version': row['source_version'],
                           'version_review_state': row['state'], 'proposed_version': row['proposed_version'],
                           'declared_dependencies': row['declared_dependencies'],
                           'package_lane': lane, 'package_reference': ref,
                           'package_action': ('REMOVAL_REVIEW_REQUIRED' if not row['source_tree'] else
                                              'ORIGINAL_PACKAGE_QUALIFICATION_REQUIRED' if row['changed'] else
                                              'EXISTING_PACKAGE_AND_DEPENDENCY_REVALIDATION_REQUIRED'),
                           'current_regression_tests_required': True, 'live_compatibility_verified': False,
                           'release_authorized': False})
    changes = inv.delta(base, head)
    mapped, gaps = mapped_tests(inv, base, head, set(changes))
    result = {'contract': 'mad4b.incremental-plugin-qualification-plan.v1',
              'base': base, 'head': head, 'impact_sha256': impact['impact_sha256'],
              'original_release_candidate_set_sha256': release['candidate_set_sha256'],
              'components': components, 'outside_observed_impact': sorted(set(rows)-affected),
              'dependency_observation': release['dependency_observation'],
              'baseline_dependency_observation_sha256': digest(before['dependency_observation']),
              'baseline_release_candidate_set_sha256': before['candidate_set_sha256'],
              'observed_dependency_issue_components': sorted(
                  set(incremental['observed_dependency_issue_components']) |
                  set(previous_impact['observed_dependency_issue_components'])),
              'unscoped_changed_paths': impact['unscoped_changed_paths'],
              'regression_mapping': mapped, 'mapping_gaps': gaps,
              'source_review_candidates_only': True, 'complete_dependency_coverage': False,
              'mandatory_ci_unchanged': True, 'tests_skipped': [], 'tests_passed_by_this_plan': [],
              'package_verification_performed': False, 'release_authorized': False,
              'deployment_authorized': False, 'authorizing': False}
    result['plan_sha256'] = digest(result)
    return result


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', default='.')
    p.add_argument('--base', required=True)
    p.add_argument('--head', required=True)
    a = p.parse_args()
    print(json.dumps(qualification_plan(Inventory(a.repo), a.base, a.head), indent=2, sort_keys=True))


if __name__ == '__main__':
    main()
