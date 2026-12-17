#!/usr/bin/env python3
"""Prepare exact Master component review handoff; never certify or deploy.

Inputs must be obtained independently from the canonical repository and
GitHub Actions. Local digest checks are integrity evidence, not signatures.
The existing release admission and installation authorities remain required.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess

from tools.component_release_evidence import PACKAGE_CHECK
from tools.verify_reconcile_package_parity import verify_exact_git_package
from tools.runtime_release_set_review import header


def sha(data):
    return hashlib.sha256(data).hexdigest()


def bind(repo, package, verdict, *, slug, source, master, version, verdict_digest):
    return _bind_snapshot(repo, package, verdict, slug=slug, source=source, master=master,
                          version=version, verdict_digest=verdict_digest, tip=master)


def _bind_snapshot(repo, package, verdict, *, slug, source, master, version, verdict_digest, tip):
    if (not re.fullmatch(r'[a-z0-9][a-z0-9-]*', slug)
            or slug in ('mad4b-site-control-plane', 'mcp-adapter', 'dynamic-filter-seo-bridge')
            or not re.fullmatch(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)', version)
            or any(not re.fullmatch(r'[a-f0-9]{40}', x) for x in (source, master))
            or not re.fullmatch(r'[a-f0-9]{64}', verdict_digest)):
        raise ValueError('independent component identity invalid or specialized lane required')
    package, verdict = Path(package), Path(verdict)
    if package.name != f'{slug}-{version}.zip':
        raise ValueError('package name mismatch')
    if package.is_symlink() or verdict.is_symlink():
        raise ValueError('symlink input')
    raw = verdict.read_bytes()
    if sha(raw) != verdict_digest:
        raise ValueError('verdict digest mismatch')
    v = json.loads(raw)
    if (v.get('contract') != 'mad4b.repository-release-verdict.v1'
            or v.get('source_commit_sha') != source
            or v.get('owner_attestation_required_for_exact_head') is not False
            or v.get('repository_merge_gate_ready') is not True
            or v.get('repository_governance_ready') is not True
            or v.get('production_authorized') is not False):
        raise ValueError('master verdict not eligible for review')
    checks = v.get('critical_checks')
    if (not isinstance(checks, dict) or not checks
            or len(checks) != v.get('critical_check_count')
            or PACKAGE_CHECK not in checks
            or any(not isinstance(c, dict) or c.get('status') != 'completed'
                   or c.get('conclusion') != 'success' for c in checks.values())):
        raise ValueError('critical check inventory not green')
    component = v.get('component_release_evidence', {}).get(slug, {})
    digest = sha(package.read_bytes())
    if (component.get('source_commit_sha') != source
            or component.get('version') != version
            or component.get('archive_sha256') != digest
            or component.get('package_verified') is not True
            or component.get('ready') is not True
            or component.get('review_only') is not True
            or component.get('deployment_authorized') is not False
            or type(component.get('workflow_run_id')) is not int
            or component['workflow_run_id'] <= 0
            or slug in v.get('component_release_errors', {})):
        raise ValueError('exact component evidence mismatch')
    def git(*args):
        return subprocess.check_output(['git', '-C', str(repo), *args], text=True).strip()
    if (git('rev-parse', 'refs/remotes/origin/master') != tip
            or subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', master, tip],
                              capture_output=True).returncode):
        raise ValueError('local origin/master observation changed')
    if subprocess.run(['git', '-C', str(repo), 'merge-base', '--is-ancestor', source, master],
                      capture_output=True).returncode != 0:
        raise ValueError('source is not ancestor of Master')
    path = 'wp-content/plugins/' + slug
    tree = git('rev-parse', source + ':' + path)
    if git('rev-parse', master + ':' + path) != tree:
        raise ValueError('component source changed on Master')
    identity = header(repo, source, slug)
    if not identity or identity['version'] != version:
        raise ValueError('source plugin header version mismatch')
    parity = verify_exact_git_package(repo, package, slug, source)
    if parity['verified_files'] != component.get('verified_files'):
        raise ValueError('component file inventory mismatch')
    return {'contract': 'mad4b.independent-component-review-handoff.v1',
            'plugin': slug, 'version': version, 'source_commit_sha': source,
            'observed_master_sha': master, 'source_tree_sha': tree,
            'archive_sha256': digest, 'verified_files': parity['verified_files'],
            'repository_verdict_sha256': verdict_digest,
            'package_workflow_run_id': component['workflow_run_id'],
            'critical_check_count': len(checks), 'review_ready': True,
            'review_only': True, 'deployment_authorized': False,
            'production_authorized': False, 'next_action': 'existing_release_authority_review'}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    p.add_argument('--package', type=Path, required=True)
    p.add_argument('--verdict', type=Path, required=True)
    for key in ('slug', 'source', 'master', 'version', 'verdict-digest'):
        p.add_argument('--' + key, required=True)
    a = p.parse_args()
    print(json.dumps(bind(a.repo, a.package, a.verdict, slug=a.slug, source=a.source,
                          master=a.master, version=a.version, verdict_digest=a.verdict_digest),
                     sort_keys=True))


if __name__ == '__main__':
    main()
