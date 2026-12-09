#!/usr/bin/env python3
"""Derive exact, non-authorizing release evidence after trusted CI verification.

This consumes the output of the existing master-only signing workflow.
It does not validate a Sigstore trust chain itself or approve installation.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import zipfile

PLUGIN = 'dynamic-filter-seo-bridge'
BOUNDARY = {'status': 'SIGNED_REVIEW_ONLY', 'provider_certified': False,
            'staging_authorized': False, 'production_authorized': False,
            'safe_boot_override': False}


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def load(path):
    return json.loads(path.read_bytes())


def derive(directory, source, version, run_id, pr_number):
    require(re.fullmatch('[a-f0-9]{40}', source), 'invalid source')
    require(re.fullmatch(r'\d+\.\d+\.\d+(?:-alpha\.\d+-rc\.\d+)?', version), 'invalid version')
    require(run_id > 0 and pr_number > 0, 'invalid workflow identity')
    package = directory / (PLUGIN + '-' + version + '.zip')
    sha = digest(package.read_bytes())
    build = load(directory / 'first-build.json')
    require(build['status'] == 'PASS' and build['release_review'] is True
            and build['certified'] is False and build['source_sha'] == source
            and build['version'] == version and build['zip_sha256'] == sha,
            'build identity mismatch')
    require(load(directory / 'release-boundary.json') == BOUNDARY, 'unexpected authority boundary')
    evidence_hashes = {}
    for name in ('attestation-bundle.json', 'bundle-verification.json', 'github-verification.json'):
        data = (directory / name).read_bytes()
        evidence_hashes[name] = digest(data)
        report = json.loads(data)
        if name != 'attestation-bundle.json':
            require(any(
                any(s.get('digest', {}).get('sha256') == sha
                    for s in row.get('verificationResult', {}).get('statement', {}).get('subject', []))
                for row in report
            ), 'verification report subject mismatch: ' + name)
    with zipfile.ZipFile(package) as archive:
        entries = archive.infolist()
        names = [f.filename for f in entries]
        require(len(names) == len(set(names)), 'duplicate ZIP entry')
        require(all(not f.is_dir() and not stat.S_ISLNK(f.external_attr >> 16)
                    and f.filename.startswith(PLUGIN + '/')
                    and '\\' not in f.filename
                    and all(p not in ('', '.', '..') for p in f.filename.split('/'))
                    for f in entries), 'invalid ZIP entry')
        identity_raw = archive.read(PLUGIN + '/build-identity.json')
        identity = json.loads(identity_raw)
        manifest_raw = archive.read(PLUGIN + '/installed-content-manifest.json')
        manifest = json.loads(manifest_raw)
        require(identity['contract'] == 'etg.dfsb.embedded-build-identity.v1'
                and identity['git_sha'] == source and identity['plugin_version'] == version
                and identity['tree_sha'] == build['root_tree_sha']
                and re.fullmatch('[a-f0-9]{40}', identity['tree_sha']), 'embedded identity mismatch')
        files = manifest['files']
        require(manifest['contract'] == 'etg.dfsb.installed-content-manifest.v1'
                and manifest['algorithm'] == 'sha256'
                and len(files) == build['files'] and len(files) > 0,
                'invalid content manifest')
        require(set(names) == {PLUGIN + '/' + p for p in files}
                | {PLUGIN + '/build-identity.json', PLUGIN + '/installed-content-manifest.json'},
                'package file set mismatch')
        require(all(digest(archive.read(PLUGIN + '/' + p)) == h
                    for p, h in files.items()), 'content hash mismatch')
    receipt = {
        'contract': 'etg.dfsb.release-provenance.v6',
        'git_sha': source, 'tree_sha': identity['tree_sha'], 'plugin_version': version,
        'package_sha256': sha, 'embedded_identity_contract': identity['contract'],
        'embedded_identity_sha256': digest(identity_raw),
    }
    record = {
        'contract': 'mad4b.first-party-release-evidence.v1',
        'repository': 'mad4bdigital-ai/WordPress', 'plugin': PLUGIN,
        'source_sha': source, 'version': version, 'review_pr_number': pr_number,
        'verification_run_id': run_id, 'archive_sha256': sha,
        'installed_manifest_sha256': digest(manifest_raw),
        'installed_file_count': len(files), 'verification_report_sha256': evidence_hashes,
        'detached_receipt': receipt, 'authority': BOUNDARY,
        'authorizing': False,
    }
    return record, receipt


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--directory', type=Path, required=True)
    parser.add_argument('--source-sha', required=True)
    parser.add_argument('--version', required=True)
    parser.add_argument('--run-id', type=int, required=True)
    parser.add_argument('--pr-number', type=int, required=True)
    args = parser.parse_args()
    record, receipt = derive(args.directory, args.source_sha, args.version,
                             args.run_id, args.pr_number)
    (args.directory / 'first-party-release-evidence.json').write_text(
        json.dumps(record, sort_keys=True, indent=2) + '\n', encoding='utf-8')
    (args.directory / 'etg-dfsb-provenance.txt').write_text(
        ''.join(f'{k}={v}\n' for k, v in receipt.items()), encoding='utf-8')
    print('DFSB_RELEASE_EVIDENCE: PASS (non-authorizing)')


if __name__ == '__main__':
    main()
