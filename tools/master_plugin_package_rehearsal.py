#!/usr/bin/env python3
"""Rehearse exact plugin package preparation and restoration in private temp storage.

No destination argument, WordPress bootstrap, installation, or live mutation.
Can be invoked on an existing SSH test host with archive bytes on stdin.
"""
import argparse
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import tempfile
import zipfile


def digest(data):
    return hashlib.sha256(data).hexdigest()


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def inventory(root):
    result = {}
    for path in root.rglob('*'):
        require(not path.is_symlink(), 'TREE_SYMLINK')
        if path.is_file():
            result[path.relative_to(root).as_posix()] = digest(path.read_bytes())
        else:
            require(path.is_dir(), 'TREE_NONREGULAR')
    return result


def rehearse(raw, slug, expected, *, lint=True, simulate_failure=False):
    require(re.fullmatch('[a-z0-9][a-z0-9-]*', slug), 'INVALID_SLUG')
    require(re.fullmatch('[a-f0-9]{64}', expected) and digest(raw) == expected, 'ARCHIVE_DIGEST_MISMATCH')
    with tempfile.TemporaryDirectory(prefix='mad4b-package-rehearsal-', dir='/tmp') as tmp:
        root = Path(tmp)
        candidate = root/'candidate'
        live = root/'fixture'
        backup = root/'backup'
        candidate.mkdir()
        live.mkdir()
        # An isolated fixture, deliberately not a copy of the site's live files.
        (live/'prior-fixture.txt').write_bytes(b'isolated prior state')
        before = inventory(live)
        files = {}
        with zipfile.ZipFile(io.BytesIO(raw)) as archive:
            seen = set()
            for item in archive.infolist():
                name = item.filename
                parts = name.rstrip('/').split('/')
                mode = stat.S_IFMT(item.external_attr >> 16)
                require(len(parts) >= 2 and parts[0] == slug and
                        not any(p in ('','.','..') for p in parts) and '\\' not in name and
                        name not in seen and mode in (0,stat.S_IFREG,stat.S_IFDIR),
                        'UNSAFE_PACKAGE_MEMBER')
                seen.add(name)
                if item.is_dir():
                    require(mode in (0,stat.S_IFDIR),'DIRECTORY_MODE_MISMATCH')
                    continue
                require(mode in (0,stat.S_IFREG),'FILE_MODE_MISMATCH')
                relative = PurePosixPath(*parts[1:]).as_posix()
                require(relative not in files,'DUPLICATE_FILE')
                data = archive.read(item)
                dest = candidate/relative
                dest.parent.mkdir(parents=True, exist_ok=True)
                with dest.open('xb') as out:
                    out.write(data)
                files[relative] = digest(data)
        require(bool(files) and inventory(candidate) == files,'CANDIDATE_TREE_DRIFT')
        php_files = sorted(p for p in files if p.endswith('.php'))
        if lint:
            for name in php_files:
                proc = subprocess.run(['php','-n','-l'], input=(candidate/name).read_bytes(),
                                      capture_output=True,timeout=30)
                require(proc.returncode == 0,'PHP_LINT_FAILED:'+name)
        os.replace(live,backup)
        try:
            os.replace(candidate,live)
            require(inventory(live) == files,'REPLACEMENT_DRIFT')
            if simulate_failure:
                raise RuntimeError('INJECTED_POST_REPLACE_FAILURE')
        finally:
            if live.exists():
                os.replace(live,root/'removed-candidate')
            os.replace(backup,live)
            require(inventory(live) == before,'ROLLBACK_DRIFT')
        return {'contract':'mad4b.isolated-plugin-package-rehearsal.v1',
                'archive_sha256':expected,'slug':slug,'files_verified':len(files),
                'php_linted':len(php_files) if lint else 0,'fixture_restore_verified':True,
                'wordpress_paths_touched':False,'live_install_verified':False,
                'authorizing':False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--slug',required=True)
    p.add_argument('--sha256',required=True)
    a = p.parse_args()
    print(json.dumps(rehearse(sys.stdin.buffer.read(),a.slug,a.sha256),sort_keys=True))


if __name__ == '__main__':
    main()
