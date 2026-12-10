#!/usr/bin/env python3
"""Fresh verification of signed DFSB review evidence; never an install permit."""
import argparse
import base64
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
from derive_release_evidence import BOUNDARY, PLUGIN, derive, digest, load, require

REPO = 'mad4bdigital-ai/WordPress'
WORKFLOW = REPO + '/.github/workflows/dfsb-release-review-attestation.yml'


def verify_archive(directory, source, version, run_id, pr_number, signer_sha):
    require(re.fullmatch('[a-f0-9]{40}', signer_sha), 'invalid signer commit')
    require(re.fullmatch('[a-f0-9]{40}', source), 'invalid source commit')
    require(re.fullmatch(r'\d+\.\d+\.\d+(?:-alpha\.\d+-rc\.\d+)?', version), 'invalid version')
    require(run_id > 0 and pr_number > 0, 'invalid run identity')
    name = PLUGIN + '-' + version + '.zip'
    with tempfile.TemporaryDirectory(prefix='dfsb-release-verify-') as tmp:
        root = Path(tmp)
        for item in (name, 'first-build.json', 'release-boundary.json', 'attestation-bundle.json'):
            original = directory / item
            require(original.is_file() and not original.is_symlink(), 'missing or unsafe input: ' + item)
            require(original.stat().st_size <= 64 * 1024 * 1024, 'oversize input: ' + item)
            shutil.copyfile(original, root / item)
        package = root / name
        sha = digest(package.read_bytes())
        bundle = load(root / 'attestation-bundle.json')
        signed_statement = json.loads(base64.b64decode(bundle['dsseEnvelope']['payload'], validate=True))
        common = ['gh', 'attestation', 'verify', str(package), '--repo', REPO,
                  '--signer-workflow', WORKFLOW, '--source-ref', 'refs/heads/master',
                  '--signer-digest', signer_sha, '--deny-self-hosted-runners', '--format', 'json']
        for filename, additional in (
            ('bundle-verification.json', ['--bundle', str(root / 'attestation-bundle.json')]),
            ('github-verification.json', []),
        ):
            result = subprocess.run(common + additional, capture_output=True,
                                    text=True, check=True, timeout=90)
            report = json.loads(result.stdout)
            invocation = rf'https://github\.com/{re.escape(REPO)}/actions/runs/{run_id}/attempts/[1-9][0-9]*'
            matched = []
            for row in report:
                statement = row.get('verificationResult', {}).get('statement', {})
                subjects = statement.get('subject', [])
                run = statement.get('predicate', {}).get('runDetails', {}).get('metadata', {}).get('invocationId', '')
                if statement == signed_statement and re.fullmatch(invocation, str(run)) and any(
                    s.get('name') == name and s.get('digest', {}).get('sha256') == sha for s in subjects
                ):
                    matched.append(row)
            require(matched, 'unexpected workflow run or package subject')
            (root / filename).write_text(json.dumps(matched), encoding='utf-8')
        record, _ = derive(root, source, version, run_id, pr_number)
        require(record['archive_sha256'] == sha, 'archive changed')
        require(record['authority'] == BOUNDARY and record['authorizing'] is False,
                'unexpected authority claim')
        archived = directory / 'first-party-release-evidence.json'
        if archived.exists():
            require(archived.is_file() and not archived.is_symlink(), 'unsafe archived record')
            old = load(archived)
            for key in ('contract', 'repository', 'plugin', 'source_sha', 'version',
                        'review_pr_number', 'verification_run_id', 'archive_sha256',
                        'installed_manifest_sha256', 'installed_file_count',
                        'detached_receipt', 'authority', 'authorizing'):
                require(old.get(key) == record[key], 'archived evidence mismatch: ' + key)
        return {'contract': 'mad4b.first-party-release-verification.v1',
                'verified': True, 'signer_commit_sha': signer_sha,
                'evidence': record, 'authorizing': False}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--directory', type=Path, required=True)
    p.add_argument('--source-sha', required=True)
    p.add_argument('--version', required=True)
    p.add_argument('--run-id', type=int, required=True)
    p.add_argument('--pr-number', type=int, required=True)
    p.add_argument('--signer-sha', required=True)
    a = p.parse_args()
    print(json.dumps(verify_archive(a.directory, a.source_sha, a.version,
                                    a.run_id, a.pr_number, a.signer_sha), sort_keys=True, indent=2))
