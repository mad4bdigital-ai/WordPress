#!/usr/bin/env python3
"""Execute standalone PHP assertions through the readiness runner's Python lane."""
from pathlib import Path
import shutil
import subprocess

tests = Path(__file__).resolve().parent
# Ensure the undo fault-injection fixture is tied to the registered undo ability.
grants = (tests.parent / 'includes/class-mad4b-scp-staging-write-grant-reconciliation.php').read_text()
if "'mad4b/mutation-undo'" not in grants:
    raise SystemExit('FAIL: mutation-undo ability missing from source')
php = shutil.which('php')
if not php:
    raise SystemExit('PHP CLI is required; standalone ETG assertions were not executed')
for name in ('runtime-etg-dfsb-write-smoke.php', 'object-cache-diagnostics-runtime.php', 'undo-intent-fault-injection.php'):
    subprocess.run([php, str(tests / name)], check=True)
print('PASS actual standalone ETG write, cache, and journal/undo fault-injection assertions; no PHPUnit assumption or runtime certification')
