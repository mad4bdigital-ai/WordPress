#!/usr/bin/env python3
"""Re-verify repository verdict evidence before consumption, never authorize deployment."""
import argparse
import base64
import json
import io
import zipfile
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

from bind_repository_verdict import bind, sha, SLUG

REPO = 'mad4bdigital-ai/WordPress'
WORKFLOW = REPO + '/.github/workflows/mad4b-release-verdict.yml'
BINDING = 'first-party-verdict-binding.json'
VERDICT = 'MAD4B-RELEASE-VERDICT.json'
BUNDLE = 'attestation-bundle.json'


def verify(repo, directory, source, version, run_id, *, distribution_dir=None):
    if not re.fullmatch('[a-f0-9]{40}', source) or not re.fullmatch(r'\d+\.\d+\.\d+', version) or type(run_id) is not int or run_id < 1:
        raise ValueError('invalid exact verdict identity')
    package_name = f'{SLUG}-{version}.zip'
    with tempfile.TemporaryDirectory(prefix='dfsb-verdict-verify-') as tmp:
        root = Path(tmp)
        for name in (package_name, BINDING, VERDICT, BUNDLE):
            origin = directory / name
            if origin.is_symlink() or not origin.is_file() or not 0 < origin.stat().st_size <= 64 * 1024 * 1024:
                raise ValueError('missing or unsafe evidence: ' + name)
            shutil.copyfile(origin, root / name)
        package = root / package_name
        binding = root / BINDING
        expected = bind(repo, package, root / VERDICT, source, version, run_id)
        if json.loads(binding.read_bytes()) != expected:
            raise ValueError('repository verdict binding mismatch')
        bundle = json.loads((root / BUNDLE).read_bytes())
        statement = json.loads(base64.b64decode(bundle['dsseEnvelope']['payload'], validate=True))
        invocation = statement.get('predicate', {}).get('runDetails', {}).get('metadata', {}).get('invocationId', '')
        if not re.fullmatch(rf'https://github\.com/{re.escape(REPO)}/actions/runs/{run_id}/attempts/[1-9][0-9]*', str(invocation)):
            raise ValueError('unexpected verdict workflow invocation')
        subjects = statement.get('subject', [])
        for path in (package, binding):
            subject_digest = sha(path.read_bytes())
            if not any(s.get('name') == path.name and s.get('digest', {}).get('sha256') == subject_digest for s in subjects):
                raise ValueError('missing exact attested subject: ' + path.name)
            common = ['gh', 'attestation', 'verify', str(path), '--repo', REPO,
                      '--signer-workflow', WORKFLOW, '--source-ref', 'refs/heads/master',
                      '--signer-digest', source, '--deny-self-hosted-runners', '--format', 'json']
            for extra in (['--bundle', str(root / BUNDLE)], []):
                result = subprocess.run(common + extra, capture_output=True, text=True, check=True, timeout=90)
                reports = json.loads(result.stdout)
                if not isinstance(reports, list) or not any(
                    row.get('verificationResult', {}).get('statement') == statement for row in reports
                ):
                    raise ValueError('verified statement differs from exact bundle')
        report = {'contract': 'mad4b.first-party-verdict-binding-verification.v1',
                'verified': True, 'binding': expected, 'review_only': True,
                'authorizing': False, 'deployment_authorized': False}

        if distribution_dir is not None:
            # Publish only the four inputs just re-verified in our private
            # snapshot. No local report is a substitute for signed evidence.
            buffer = io.BytesIO()
            with zipfile.ZipFile(buffer, 'w', compression=zipfile.ZIP_STORED) as archive:
                for name in sorted((package_name, BINDING, VERDICT, BUNDLE)):
                    info = zipfile.ZipInfo(name, (2026, 10, 28, 0, 0, 0))
                    info.external_attr = 0o100644 << 16
                    archive.writestr(info, (root / name).read_bytes())
            payload = buffer.getvalue()
            digest = sha(payload)
            destination = Path(distribution_dir)
            destination.mkdir(parents=True, exist_ok=True)
            asset = destination / f'dfsb-verdict-evidence-{source}-{digest}.zip'
            try:
                with asset.open('xb') as output:
                    output.write(payload)
            except FileExistsError:
                if asset.is_symlink() or not asset.is_file() or sha(asset.read_bytes()) != digest:
                    raise ValueError('existing distribution asset differs')
            report['distribution_asset'] = asset.name
            report['distribution_sha256'] = digest
        return report


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    p.add_argument('--directory', type=Path, required=True)
    p.add_argument('--source-sha', required=True)
    p.add_argument('--version', required=True)
    p.add_argument('--run-id', type=int, required=True)
    p.add_argument('--distribution-dir', type=Path)
    a = p.parse_args()
    print(json.dumps(verify(a.repo, a.directory, a.source_sha, a.version, a.run_id, distribution_dir=a.distribution_dir), indent=2, sort_keys=True))
