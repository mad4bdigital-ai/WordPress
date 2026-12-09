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
import stat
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



def verify_distribution(repo, asset, source, version, run_id, *, installed_root=None):
    """Consume a content-addressed release asset; verify signed evidence anew."""
    if not re.fullmatch('[a-f0-9]{40}', source) or not re.fullmatch(r'\d+\.\d+\.\d+', version):
        raise ValueError('invalid distribution identity')
    if asset.is_symlink() or not asset.is_file() or not 0 < asset.stat().st_size <= 256 * 1024 * 1024:
        raise ValueError('invalid distribution asset')
    raw = asset.read_bytes()
    if asset.name != f'dfsb-verdict-evidence-{source}-{sha(raw)}.zip':
        raise ValueError('distribution asset digest or source mismatch')
    package_name = f'{SLUG}-{version}.zip'
    names = {package_name, BINDING, VERDICT, BUNDLE}
    with tempfile.TemporaryDirectory(prefix='dfsb-distribution-consume-') as tmp:
        root = Path(tmp)
        with zipfile.ZipFile(io.BytesIO(raw)) as archive:
            members = archive.infolist()
            if len(members) != len(names) or {m.filename for m in members} != names:
                raise ValueError('unexpected distribution members')
            for member in members:
                if (member.is_dir() or stat.S_IFMT(member.external_attr >> 16) not in (0, stat.S_IFREG)
                        or not 0 < member.file_size <= 64 * 1024 * 1024):
                    raise ValueError('unsafe distribution member')
                (root / member.filename).write_bytes(archive.read(member))
        report = verify(repo, root, source, version, run_id)
        report['distribution_sha256'] = sha(raw)
        if installed_root is not None:
            report['installed_content'] = verify_installed(root / package_name, installed_root)
        return report


def verify_installed(package, installed_root):
    """Exact on-disk parity against the already verified package, no writes."""
    root = Path(installed_root)
    if root.is_symlink() or not root.is_dir():
        raise ValueError('invalid installed plugin root')
    prefix = SLUG + '/'
    with zipfile.ZipFile(package) as archive:
        expected = {m.filename[len(prefix):]: sha(archive.read(m)) for m in archive.infolist()
                    if not m.is_dir()}
    actual = {}
    for path in root.rglob('*'):
        if path.is_symlink() or not (path.is_dir() or path.is_file()):
            raise ValueError('unsafe installed plugin entry')
        if path.is_file():
            name = path.relative_to(root).as_posix()
            if name not in expected:
                raise ValueError('unexpected installed plugin file: ' + name)
            actual[name] = sha(path.read_bytes())
    if actual != expected:
        raise ValueError('installed plugin differs from verified package')
    return {'verified': True, 'files': len(expected), 'authorizing': False}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    inputs = p.add_mutually_exclusive_group(required=True)
    inputs.add_argument('--directory', type=Path)
    inputs.add_argument('--distribution-asset', type=Path)
    p.add_argument('--installed-root', type=Path)
    p.add_argument('--source-sha', required=True)
    p.add_argument('--version', required=True)
    p.add_argument('--run-id', type=int, required=True)
    p.add_argument('--distribution-dir', type=Path)
    a = p.parse_args()
    if a.distribution_asset:
        if a.distribution_dir:
            p.error('--distribution-dir requires --directory')
        report = verify_distribution(a.repo, a.distribution_asset, a.source_sha,
                                     a.version, a.run_id, installed_root=a.installed_root)
    else:
        if a.installed_root:
            p.error('--installed-root requires --distribution-asset')
        report = verify(a.repo, a.directory, a.source_sha, a.version, a.run_id,
                        distribution_dir=a.distribution_dir)
    print(json.dumps(report, indent=2, sort_keys=True))
