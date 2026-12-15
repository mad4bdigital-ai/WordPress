#!/usr/bin/env python3
"""Bridge the original Master ZIP to the existing cross-plugin review, not an installer."""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import zipfile

from tools.independent_component_handoff import bind
from tools.runtime_release_set_review import header

REVIEW = Path(__file__).with_name('mad4b-cross-plugin-certification-review.py')
spec = importlib.util.spec_from_file_location('cross_plugin_certification_review', REVIEW)
review = importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)


def prepare(repo, registry, package, verdict, *, slug, source, master, version, verdict_digest):
    package = Path(package)
    handoff = bind(repo, package, verdict, slug=slug, source=source, master=master,
                   version=version, verdict_digest=verdict_digest)
    doc = json.loads(Path(registry).read_text())
    rows = [x for x in doc.get('sources', []) if x.get('id') == slug]
    if doc.get('contract') != 'mad4b.cross-plugin-sources.v1' or len(rows) != 1:
        raise ValueError('exact source registry row required')
    row = rows[0]
    identity = header(repo, source, slug)
    expected = {
        'repository': 'mad4bdigital-ai/WordPress',
        'plugin_subdirectory': 'wp-content/plugins/' + slug,
        'plugin_file': identity['entry'].removeprefix('wp-content/plugins/'),
        'provider_id': slug,
        'review_state': 'source_reviewed_artifact_pending',
        'candidate_source_commit_sha': source,
        'candidate_artifact_version': version,
        'build_contract': 'github-master-package.v1',
        'candidate_archive_sha256': handoff['archive_sha256'],
        'package_certification': 'pending',
        'source_commit_sha': '', 'artifact_sha256': '', 'artifact_version': '',
        'production_promotion_attestation': '',
    }
    if any(row.get(k) != v for k, v in expected.items()):
        raise ValueError('registry identity or review state mismatch')
    with zipfile.ZipFile(package) as z:
        files = [{'path': x.filename, 'sha256': hashlib.sha256(z.read(x)).hexdigest(),
                  'bytes': x.file_size} for x in z.infolist() if not x.is_dir()]
    files.sort(key=lambda x: x['path'])
    if len(files) != handoff['verified_files']:
        raise ValueError('package inventory mismatch')
    receipt = {
        'contract': 'mad4b.cross-plugin-candidate-artifact.v1',
        'status': 'OFFICIAL_MASTER_PACKAGE_PENDING_INDEPENDENT_REVIEW',
        'source_id': slug, 'repository': row['repository'], 'source_commit_sha': source,
        'plugin_subdirectory': row['plugin_subdirectory'], 'plugin_file': row['plugin_file'],
        'version': version, 'build_contract': row['build_contract'],
        'archive_sha256': handoff['archive_sha256'], 'archive_bytes': package.stat().st_size,
        'archive_file_count': len(files), 'source_file_count': len(files),
        'archive_manifest_sha256': hashlib.sha256(json.dumps(files, sort_keys=True,
            separators=(',', ':')).encode()).hexdigest(),
        'artifact_origin': 'github_master_package_intake',
        'repository_verdict_sha256': verdict_digest,
        'observed_master_sha': master,
        'package_workflow_run_id': handoff['package_workflow_run_id'],
        'source_blob_verification': True, 'outcome_authorizes_deployment': False,
        'production_promotion_granted': False, 'wordpress_execution_performed': False,
    }
    # Reuse the existing independent review implementation against exact original bytes.
    import tempfile
    with tempfile.TemporaryDirectory(prefix='master-component-intake-') as tmp:
        path = Path(tmp) / 'receipt.json'
        path.write_text(json.dumps(receipt))
        result = review.verify(registry, slug, package, path)
    return {'handoff': handoff, 'candidate_receipt': receipt, 'certification_review': result,
            'native_next_phase': 'independent_certification_review',
            'mutation_performed': False, 'deployment_authorized': False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    for key in ('registry','package','verdict'):
        p.add_argument('--' + key, type=Path, required=True)
    for key in ('slug','source','master','version','verdict-digest'):
        p.add_argument('--' + key, required=True)
    a = p.parse_args()
    print(json.dumps(prepare(a.repo, a.registry, a.package, a.verdict, slug=a.slug,
                             source=a.source, master=a.master, version=a.version,
                             verdict_digest=a.verdict_digest), sort_keys=True))


if __name__ == '__main__':
    main()
