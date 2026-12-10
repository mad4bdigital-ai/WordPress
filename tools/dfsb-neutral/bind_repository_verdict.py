#!/usr/bin/env python3
"""Bind a canonical DFSB review ZIP to the existing exact repository verdict.

The output is evidence for the master workflow to attest, not a new release
authority, provider certificate, install permission or Safe Boot override.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
import zipfile

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from verify_reconcile_package_parity import verify_exact_git_package

SLUG = 'dynamic-filter-seo-bridge'


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def bind(repo, package, verdict_path, source, version, run_id):
    if not re.fullmatch('[a-f0-9]{40}', source) or not re.fullmatch(r'\d+\.\d+\.\d+', version) or run_id < 1:
        raise ValueError('invalid release identity')
    raw_verdict = verdict_path.read_bytes()
    verdict = json.loads(raw_verdict)
    if (verdict.get('contract') != 'mad4b.repository-release-verdict.v1'
            or verdict.get('source_commit_sha') != source
            or verdict.get('owner_attestation_required_for_exact_head') is not False
            or any(verdict.get(k) is not True for k in (
                'repository_merge_gate_ready', 'repository_governance_ready'))
            or verdict.get('production_authorized') is not False):
        raise ValueError('exact master release verdict not ready')
    if 'component_release_evidence' in verdict:
        component = verdict['component_release_evidence'].get(SLUG, {})
        if (component.get('source_commit_sha') != source or component.get('version') != version
                or component.get('archive_sha256') != sha(package.read_bytes())
                or component.get('package_verified') is not True or component.get('ready') is not True
                or component.get('review_only') is not True or component.get('deployment_authorized') is not False):
            raise ValueError('exact DFSB component release evidence not ready')
    elif verdict.get('repository_release_ready') is not True:
        # Historical signed verdicts retain their original verification contract.
        raise ValueError('exact master release verdict not ready')
    checks = verdict.get('critical_checks')
    if not isinstance(checks, dict) or not checks or len(checks) != verdict.get('critical_check_count'):
        raise ValueError('critical check inventory missing')
    if any(not isinstance(row, dict) or row.get('status') != 'completed'
           or row.get('conclusion') != 'success' for row in checks.values()):
        raise ValueError('critical checks not green')
    if 'DFSB neutral exact source contract' not in checks:
        raise ValueError('DFSB exact source check missing')
    parity = verify_exact_git_package(repo, package, SLUG, source, dfsb_identity=True)
    with zipfile.ZipFile(package) as archive:
        identity_raw = archive.read(SLUG + '/build-identity.json')
        manifest_raw = archive.read(SLUG + '/installed-content-manifest.json')
    identity = json.loads(identity_raw)
    if identity['plugin_version'] != version or package.name != f'{SLUG}-{version}.zip':
        raise ValueError('version mismatch')
    return {
        'contract': 'mad4b.first-party-repository-verdict-binding.v1',
        'repository': 'mad4bdigital-ai/WordPress',
        'plugin': SLUG, 'version': version, 'source_sha': source,
        'tree_sha': identity['tree_sha'], 'archive_sha256': sha(package.read_bytes()),
        'embedded_identity_sha256': sha(identity_raw),
        'installed_manifest_sha256': sha(manifest_raw),
        'installed_file_count': parity['verified_files'],
        'repository_verdict_sha256': sha(raw_verdict),
        'repository_verdict_run_id': run_id,
        'critical_check_count': len(checks),
        'review_only': True, 'authorizing': False,
    }


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    p.add_argument('--package', type=Path, required=True)
    p.add_argument('--verdict', type=Path, required=True)
    p.add_argument('--source-sha', required=True)
    p.add_argument('--version', required=True)
    p.add_argument('--run-id', type=int, required=True)
    p.add_argument('--output', type=Path, required=True)
    a = p.parse_args()
    record = bind(a.repo, a.package, a.verdict, a.source_sha, a.version, a.run_id)
    a.output.write_text(json.dumps(record, indent=2, sort_keys=True) + '\n')
