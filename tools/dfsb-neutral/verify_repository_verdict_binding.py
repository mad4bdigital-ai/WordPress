#!/usr/bin/env python3
"""Re-verify repository verdict evidence before consumption, never authorize deployment."""
import argparse
import base64
import json
import io
import os
import zipfile
from pathlib import Path, PurePosixPath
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
BOOT_BINDING_DIR = Path('/etc/mad4b/dfsb-release-verdicts')
DEFAULT_CONTAINER_PLUGIN = '/var/www/html/wp-content/plugins/' + SLUG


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
            # Provide the unmodified inner WordPress plugin ZIP alongside
            # the evidence bundle. Content addressing and readback still
            # apply; publication does not confer installation or boot authority.
            package_payload = package.read_bytes()
            package_digest = sha(package_payload)
            if package_digest != expected['archive_sha256']:
                raise ValueError('package changed after verification')
            package_asset = destination / f'{SLUG}-{source}-{package_digest}.zip'
            try:
                with package_asset.open('xb') as output:
                    output.write(package_payload)
            except FileExistsError:
                if package_asset.is_symlink() or not package_asset.is_file() or sha(package_asset.read_bytes()) != package_digest:
                    raise ValueError('existing package asset differs')
            report['package_asset'] = package_asset.name
            report['package_asset_sha256'] = package_digest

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


def _trusted_directory(path):
    for part in (path, *path.parents):
        meta = part.lstat()
        if not stat.S_ISDIR(meta.st_mode) or meta.st_uid != 0 or meta.st_mode & 0o022:
            raise ValueError('untrusted boot binding directory: ' + str(part))


def container_layout(container, plugin_path=DEFAULT_CONTAINER_PLUGIN):
    """Discover the existing mount mapping, never mutate Docker configuration."""
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.-]*', container):
        raise ValueError('invalid container identity')
    plugin = PurePosixPath(plugin_path)
    if not plugin.is_absolute() or str(plugin) != plugin_path or '..' in plugin.parts or plugin.name != SLUG:
        raise ValueError('invalid container plugin path')
    cp = subprocess.run(['docker', 'inspect', '--type', 'container', container],
                        capture_output=True, text=True, check=True, timeout=30)
    rows = json.loads(cp.stdout)
    if not isinstance(rows, list) or len(rows) != 1 or rows[0].get('State', {}).get('Running') is not True:
        raise ValueError('running container not found')
    row = rows[0]
    identity = row.get('Id', '')
    if not re.fullmatch(r'[a-f0-9]{64}', identity):
        raise ValueError('invalid inspected container identity')
    mounts = row.get('Mounts', [])
    def overlaps(target, path):
        return target == path or target in path.parents or path in target.parents
    evidence = PurePosixPath(str(BOOT_BINDING_DIR))
    evidence_mounts = [m for m in mounts if overlaps(PurePosixPath(m['Destination']), evidence)]
    exact = [m for m in evidence_mounts if m['Destination'] == str(evidence)]
    binding_ready = (len(exact) == 1 and len(evidence_mounts) == 1
                     and exact[0].get('Type') == 'bind' and exact[0].get('RW') is False
                     and exact[0].get('Source') == str(BOOT_BINDING_DIR))
    candidates = []
    for mount in mounts:
        target = PurePosixPath(mount['Destination'])
        if plugin == target or target in plugin.parents:
            candidates.append((len(target.parts), mount, target))
        elif plugin in target.parents:
            raise ValueError('nested mount changes installed plugin content')
    if not candidates:
        raise ValueError('installed plugin has no host-visible mount')
    _, mount, target = max(candidates, key=lambda item: item[0])
    host = Path(mount.get('Source', ''))
    if mount.get('Type') not in ('bind', 'volume') or not host.is_absolute():
        raise ValueError('installed plugin mount is not host-readable')
    installed = host / str(plugin.relative_to(target))
    return {'container_id': identity, 'container_plugin_path': str(plugin),
            'installed_root': str(installed), 'binding_mount_ready': binding_ready,
            'required_bind': str(BOOT_BINDING_DIR) + ':' + str(evidence) + ':ro'}


def publish_container_binding(repo, asset, source, version, run_id, container, plugin_path=DEFAULT_CONTAINER_PLUGIN):
    layout = container_layout(container, plugin_path)
    if not layout['binding_mount_ready']:
        raise ValueError('required read-only release binding mount is missing or unsafe')
    report = publish_boot_binding(repo, asset, source, version, run_id, Path(layout['installed_root']))
    # Re-observe the same container/mounts and actual bytes through PHP.
    if container_layout(container, plugin_path) != layout:
        raise ValueError('container release mount changed during publication')
    path = str(BOOT_BINDING_DIR / (source + '.json'))
    script = "if (!is_readable($argv[1])) exit(2); echo hash_file('sha256', $argv[1]);"
    cp = subprocess.run(['docker', 'exec', '--user', '65534:65534', layout['container_id'],
                         'php', '-r', script, path], capture_output=True, text=True, check=True, timeout=30)
    if cp.stdout.strip() != report['boot_binding_sha256']:
        raise ValueError('runtime binding readback mismatch')
    return {**report, 'container_layout': layout, 'runtime_binding_readback_verified': True}


def publish_boot_binding(repo, asset, source, version, run_id, installed_root):
    """Host-side handoff; never accepts a caller-supplied verification report."""
    if os.geteuid() != 0 or installed_root is None:
        raise ValueError('boot binding requires root and exact installed parity')
    report = verify_distribution(repo, asset, source, version, run_id, installed_root=installed_root)
    if report.get('verified') is not True or report.get('installed_content', {}).get('verified') is not True:
        raise ValueError('boot binding verification incomplete')
    # Create only in a trusted parent. WordPress cannot create or replace this binding.
    for directory in (BOOT_BINDING_DIR.parent, BOOT_BINDING_DIR):
        _trusted_directory(directory.parent)
        directory.mkdir(mode=0o755, exist_ok=True)
        _trusted_directory(directory)
    dest = BOOT_BINDING_DIR / (source + '.json')
    payload = (json.dumps(report['binding'], sort_keys=True, indent=2) + '\n').encode()
    # Atomic no-clobber publication from a protected directory.
    fd, name = tempfile.mkstemp(prefix='.dfsb-', dir=BOOT_BINDING_DIR)
    try:
        with os.fdopen(fd, 'wb') as handle:
            handle.write(payload)
            handle.flush()
            os.fsync(handle.fileno())
            os.fchmod(handle.fileno(), 0o644)
        try:
            os.link(name, dest)
        except FileExistsError:
            meta = dest.lstat()
            if (not stat.S_ISREG(meta.st_mode) or meta.st_uid != 0 or meta.st_mode & 0o022
                    or dest.read_bytes() != payload):
                raise ValueError('existing boot binding differs or is unsafe')
    finally:
        os.unlink(name)
    return {**report, 'boot_binding_path': str(dest), 'boot_binding_sha256': sha(payload)}


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repo', type=Path, default=Path.cwd())
    inputs = p.add_mutually_exclusive_group(required=True)
    inputs.add_argument('--directory', type=Path)
    inputs.add_argument('--distribution-asset', type=Path)
    p.add_argument('--installed-root', type=Path)
    p.add_argument('--container')
    p.add_argument('--container-plugin-path', default=DEFAULT_CONTAINER_PLUGIN)
    p.add_argument('--publish-boot-binding', action='store_true')
    p.add_argument('--source-sha', required=True)
    p.add_argument('--version', required=True)
    p.add_argument('--run-id', type=int, required=True)
    p.add_argument('--distribution-dir', type=Path)
    a = p.parse_args()
    if a.publish_boot_binding:
        if not a.distribution_asset or bool(a.installed_root) == bool(a.container) or a.distribution_dir:
            p.error('--publish-boot-binding requires --distribution-asset and exactly one of --installed-root or --container')
        if a.container:
            report = publish_container_binding(a.repo, a.distribution_asset, a.source_sha, a.version,
                                               a.run_id, a.container, a.container_plugin_path)
        else:
            report = publish_boot_binding(a.repo, a.distribution_asset, a.source_sha,
                                          a.version, a.run_id, a.installed_root)
    elif a.container:
        p.error('--container requires --publish-boot-binding')
    elif a.distribution_asset:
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
