#!/usr/bin/env python3
"""Run the existing acceptance core contract against exact source in isolation."""
from pathlib import Path
import shutil
import subprocess

root = Path(__file__).resolve().parent
source = root.parent / "includes/class-mad4b-scp-acceptance-core.php"
data = source.read_text()
for required in (
    "provider_operationally_certified",
    "acceptance_provider_registry_empty",
    "acceptance_execution_available",
):
    if required not in data:
        raise SystemExit("FAIL: acceptance core fail-closed source guard missing: " + required)
php = shutil.which("php")
if not php:
    raise SystemExit("FAIL: PHP CLI required for acceptance contract")
result = subprocess.run(
    [php, str(root / "acceptance-core-contract.php")],
    cwd=root.parent, capture_output=True, text=True, timeout=40, check=False,
)
if result.returncode or "Acceptance scoped observation envelope: PASS" not in result.stdout:
    raise SystemExit("FAIL: acceptance core contract\n" + (result.stdout + result.stderr)[-2500:])
print("ACCEPTANCE_CORE_READINESS_REGRESSION: PASS")
