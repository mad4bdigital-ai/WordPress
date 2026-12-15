"""Discover official independent component candidates without changing release authority.

The verdict and original package bytes must be independently obtained from
GitHub. The registry is read from exact observed Master, never a mutable
candidate overlay. New releases remain proposals; the existing certification
and deployment lanes alone can admit them.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile
import zipfile

from tools.independent_component_handoff import bind, header
from tools.component_release_evidence import PACKAGE_CHECK
from tools.master_component_certification_intake import prepare, review
from tools.master_plugin_artifact_intake import unique_object

REGISTRY = 'wp-content/plugins/mad4b-site-control-plane/config/cross-plugin-sources.json'
SPECIALIZED = {'mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge'}
VERSION = re.compile(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)')
SHA = re.compile(r'[0-9a-f]{40}')
DIGEST = re.compile(r'[0-9a-f]{64}')


def version_parts(value):
    return tuple(map(int, value.split('.'))) if isinstance(value, str) and VERSION.fullmatch(value) else None


def plan(repo, packages, verdict, *, source, master, verdict_digest):
    repo, packages, verdict = Path(repo), Path(packages), Path(verdict)
    if (not SHA.fullmatch(source) or not SHA.fullmatch(master)
            or not DIGEST.fullmatch(verdict_digest)
            or verdict.is_symlink() or not verdict.is_file()
            or not packages.is_dir() or packages.is_symlink()):
        raise ValueError('invalid exact discovery inputs')
    def git(*args):
        return subprocess.check_output(['git', '-C', str(repo), *args])
    if git('rev-parse', 'refs/remotes/origin/master').decode().strip() != master:
        raise ValueError('stale observed Master')
    if subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', source, master],
                      capture_output=True).returncode:
        raise ValueError('source outside observed Master')
    raw = verdict.read_bytes()
    if hashlib.sha256(raw).hexdigest() != verdict_digest:
        raise ValueError('verdict digest mismatch')
    doc = json.loads(raw, object_pairs_hook=unique_object)
    if (doc.get('contract') != 'mad4b.repository-release-verdict.v1'
            or doc.get('source_commit_sha') != source
            or not isinstance(doc.get('component_release_evidence'), dict)):
        raise ValueError('invalid component evidence inventory')
    checks = doc.get('critical_checks')
    if (doc.get('owner_attestation_required_for_exact_head') is not False
            or doc.get('repository_merge_gate_ready') is not True
            or doc.get('repository_governance_ready') is not True
            or doc.get('production_authorized') is not False
            or not isinstance(checks, dict) or len(checks) != doc.get('critical_check_count')
            or PACKAGE_CHECK not in checks
            or any(not isinstance(row, dict) or row.get('status') != 'completed'
                   or row.get('conclusion') != 'success' for row in checks.values())):
        raise ValueError('verdict not ready for component review')
    registry_bytes = git('show', master + ':' + REGISTRY)
    registry = json.loads(registry_bytes, object_pairs_hook=unique_object)
    if registry.get('contract') != 'mad4b.cross-plugin-sources.v1':
        raise ValueError('invalid source registry')
    rows = {}
    for row in registry['sources']:
        if row['id'] in rows:
            raise ValueError('duplicate registry identity')
        rows[row['id']] = row
    results = []
    with tempfile.TemporaryDirectory(prefix='exact-master-registry-') as tmp:
        registry_path = Path(tmp) / 'registry.json'
        registry_path.write_bytes(registry_bytes)
        for slug, evidence in sorted(doc['component_release_evidence'].items()):
            result = {'plugin': slug, 'deployment_authorized': False,
                      'production_authorized': False}
            results.append(result)
            if slug in SPECIALIZED:
                result['state'] = 'SPECIALIZED_LANE_REQUIRED'
                continue
            try:
                if not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug) or not isinstance(evidence, dict):
                    raise ValueError('invalid component identity')
                version = evidence.get('version')
                target = version_parts(version)
                if target is None:
                    raise ValueError('invalid component version')
                result['version'] = version
                package = packages / f'{slug}-{version}.zip'
                if not package.exists():
                    result['state'] = 'ORIGINAL_PACKAGE_REQUIRED'
                    continue
                if package.is_symlink() or not package.is_file() or not 0 < package.stat().st_size <= review.MAX_COMPRESSED:
                    raise ValueError('invalid original package')
                row = rows.get(slug)
                if row is not None and (row.get('repository') != 'mad4bdigital-ai/WordPress'
                        or row.get('build_contract') != 'github-master-package.v1'
                        or row.get('provider_id') != slug
                        or row.get('plugin_subdirectory') != 'wp-content/plugins/' + slug):
                    result['state'] = 'EXISTING_SOURCE_LANE_REVIEW_REQUIRED'
                    continue
                # The existing independent handoff owns actual provenance verification.
                handoff = bind(repo, package, verdict, slug=slug, source=source, master=master,
                               version=version, verdict_digest=verdict_digest)
                result['handoff'] = handoff
                if row is None:
                    result['state'] = 'NEW_COMPONENT_SOURCE_REVIEW_REQUIRED'
                    continue
                identity = header(repo, source, slug)
                if row.get('plugin_file') != identity['entry'].removeprefix('wp-content/plugins/'):
                    result['state'] = 'ENTRYPOINT_REVIEW_REQUIRED'
                    continue
                # Both pending and certified observations are lower bounds. A
                # changed digest at the same version never becomes a successor.
                observations = [(row.get('candidate_artifact_version'), row.get('candidate_archive_sha256')),
                                (row.get('artifact_version'), row.get('artifact_sha256'))]
                valid = []
                for known, digest in observations:
                    if not known and not digest:
                        continue
                    parts = version_parts(known)
                    if parts is None or not isinstance(digest, str) or not DIGEST.fullmatch(digest):
                        raise ValueError('incomplete prior release identity')
                    valid.append((parts, digest))
                if not valid:
                    result['state'] = 'VERSION_HISTORY_REVIEW_REQUIRED'
                    continue
                if any(parts == target and digest != handoff['archive_sha256'] for parts, digest in valid):
                    result['state'] = 'VERSION_DIGEST_COLLISION'
                    continue
                if target < max(parts for parts, _ in valid):
                    result['state'] = 'OLDER_THAN_OBSERVED_RELEASE'
                    continue
                if (row.get('candidate_source_commit_sha') == source
                        and row.get('candidate_artifact_version') == version
                        and row.get('candidate_archive_sha256') == handoff['archive_sha256']
                        and row.get('package_certification') == 'pending'):
                    exact = prepare(repo, registry_path, package, verdict, slug=slug, source=source,
                                    master=master, version=version, verdict_digest=verdict_digest)
                    result['state'] = 'EXACT_PENDING_CANDIDATE_VERIFIED'
                    result['certification_review'] = exact['certification_review']
                elif any(parts == target for parts, _ in valid):
                    result['state'] = 'KNOWN_VERSION_REVIEW_REQUIRED'
                else:
                    result['state'] = 'NEW_VERSION_REVIEW_REQUIRED'
                    result['candidate_proposal'] = {'source_commit_sha': source,
                        'version': version, 'archive_sha256': handoff['archive_sha256'],
                        'source_tree_sha': handoff['source_tree_sha'],
                        'history_complete': False, 'certification_granted': False}
            except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError, zipfile.BadZipFile) as exc:
                result['state'] = 'EVIDENCE_REJECTED'
                result['reason'] = str(exc)
    if git('rev-parse', 'refs/remotes/origin/master').decode().strip() != master:
        raise ValueError('Master changed during discovery')
    return {'contract': 'mad4b.dynamic-component-release-plan.v1',
            'source_commit_sha': source, 'observed_master_sha': master,
            'registry_sha256': hashlib.sha256(registry_bytes).hexdigest(),
            'components': results, 'discovery_complete_for_supplied_verdict': True,
            'all_candidates_exactly_reviewed': bool(results) and all(
                r['state'] == 'EXACT_PENDING_CANDIDATE_VERIFIED' for r in results),
            'fleet_inventory_complete': False, 'mutation_performed': False,
            'deployment_authorized': False, 'production_authorized': False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    for key in ('packages', 'verdict'):
        p.add_argument('--' + key, type=Path, required=True)
    for key in ('source', 'master', 'verdict-digest'):
        p.add_argument('--' + key, required=True)
    a = p.parse_args()
    print(json.dumps(plan(a.repo, a.packages, a.verdict, source=a.source,
                          master=a.master, verdict_digest=a.verdict_digest), sort_keys=True))


if __name__ == '__main__':
    main()
