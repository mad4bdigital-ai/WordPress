#!/usr/bin/env python3
"""Run exact isolated environment-admission regressions in both WP environments."""
from __future__ import annotations
import os
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
PHP_TESTS = (
    "tests/test_are_destination_taxonomy_query_fix.php",
    "tests/runtime/site-environment-safety.php",
    "tests/runtime/company-environment-admission.php",
    "tests/runtime/company-owner-activation-environments.php",
    "tests/runtime/content-creation-environment-boot.php",
    "tests/runtime/editorial-publish-environments.php",
)
for relative in PHP_TESTS:
    path = ROOT / relative
    if not path.is_file() or path.is_symlink():
        raise SystemExit("Missing or unsafe PHP fixture: " + relative)
    for environment in ("staging", "production"):
        result = subprocess.run(
            ["php", str(path), environment],
            cwd=ROOT, text=True, stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT, check=False,
        )
        sys.stdout.write(result.stdout)
        if result.returncode:
            raise SystemExit(result.returncode)
        if "PASS" not in result.stdout:
            raise SystemExit("Fixture emitted no positive assertion receipt: " + relative)

core = os.environ.get("MAD4B_JETENGINE_FIXTURE_WORDPRESS_ROOT", "")
if not core:
    raise SystemExit("Authentic isolated WordPress core fixture is not configured")
core_path = Path(core).resolve()
if not (core_path / "wp-settings.php").is_file():
    raise SystemExit("Authentic isolated WordPress core fixture is incomplete")
launcher = ROOT / "tests/integration/run-content-wordpress-fixture.sh"
if not launcher.is_file() or launcher.is_symlink():
    raise SystemExit("WordPress integration launcher missing or unsafe")
for environment in ("staging", "production"):
    result = subprocess.run(
        ["bash", str(launcher), str(core_path), str(ROOT), environment],
        cwd=ROOT, text=True, stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT, check=False,
    )
    sys.stdout.write(result.stdout)
    if result.returncode:
        raise SystemExit(result.returncode)
    if "PASS" not in result.stdout:
        raise SystemExit("WordPress fixture emitted no positive assertion receipt: " + environment)
print("ENVIRONMENT_ADMISSION_REGRESSIONS_PASS")
