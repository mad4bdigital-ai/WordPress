#!/usr/bin/env python3
"""Execute exact native resource identity fixtures without a WordPress bootstrap."""
from pathlib import Path
import shutil
import subprocess

root = Path(__file__).resolve().parent
source = root.parent / "includes"
names = (
    "class-mad4b-scp-resource-portable-identity.php",
    "class-mad4b-scp-resource-semantic-identity.php",
    "class-mad4b-scp-resource-dependency-identity.php",
    "class-mad4b-scp-resource-definition-normalization.php",
    "class-mad4b-scp-resource-reference-review.php",
)
for name in names:
    data = (source / name).read_text()
    if "ABSPATH" not in data or "class MAD4B_SCP_Resource_" not in data:
        raise SystemExit("FAIL: native resource identity source guard absent: " + name)
php = shutil.which("php")
if not php:
    raise SystemExit("FAIL: PHP CLI required for resource identity assertions")
result = subprocess.run(
    [php, str(root / "resource-identity-projection-hermetic.php")],
    cwd=root.parent, capture_output=True, text=True, timeout=40, check=False,
)
if result.returncode or "RESOURCE_IDENTITY_PROJECTION_HERMETIC: PASS" not in result.stdout:
    raise SystemExit("FAIL: resource identity behavior\n" + (result.stdout + result.stderr)[-2500:])
print("RESOURCE_IDENTITY_READINESS_REGRESSION: PASS")
