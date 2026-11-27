#!/usr/bin/env python3
"""Run the original Host source suite with a disposable PHP fixture runner."""
import os
from pathlib import Path
import shlex
import shutil
import subprocess
import sys
import tempfile

PHP_IMAGE = 'sha256:9e2a4e9b1704c05cc469fddbf9b0f0f205e2bb13efd249bbad177289ebdc5c7c'
TESTS = Path(__file__).resolve().parent
MU = TESTS.parents[2] / 'wp-content/mu-plugins/532-mad4b-release-source-admission.php'


def main():
    docker = shutil.which('docker')
    if not docker or not MU.is_file() or MU.is_symlink():
        raise SystemExit('BLOCKED: Docker and original MU source required')
    with tempfile.TemporaryDirectory(prefix='mad4b-inventory-suite-', dir='/var/tmp') as tmp:
        root = Path(tmp)
        fixtures = root / 'fixtures'
        fixtures.mkdir(mode=0o700)
        launcher = root / 'php'
        argv = [docker, 'run', '--rm', '--pull=never', '--network', 'none',
                '--read-only', '--tmpfs', '/tmp:rw,nosuid,nodev',
                '-v', f'{MU}:{MU}:ro', '-v', f'{fixtures}:{fixtures}:ro',
                PHP_IMAGE, 'php']
        launcher.write_text('#!/bin/sh\nexec ' + shlex.join(argv) + ' "$@"\n')
        launcher.chmod(0o700)
        env = dict(os.environ, PATH=tmp + os.pathsep + os.environ.get('PATH', ''),
                   MAD4B_INVENTORY_TEST_TMPDIR=str(fixtures))
        return subprocess.run([sys.executable, '-B', '-m', 'unittest', 'discover',
                               '-s', str(TESTS), '-p', 'test_*.py'],
                              cwd=TESTS.parent, env=env, check=False).returncode


if __name__ == '__main__':
    sys.exit(main())
