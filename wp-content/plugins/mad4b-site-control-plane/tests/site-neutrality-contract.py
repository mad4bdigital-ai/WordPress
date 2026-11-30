#!/usr/bin/env python3
"""Owned subprocess runner for site-neutral runtime behavior; no live requests."""
import os
import re
from pathlib import Path
import shutil
import subprocess
import sys

PLUGIN = Path(__file__).resolve().parents[1]
ROOT = PLUGIN.parents[2]
php = os.environ.get("MAD4B_TEST_PHP_BIN") or shutil.which("php")
if not php:
    raise SystemExit("Site neutrality requires a PHP runtime")
commands = [
    [sys.executable, str(ROOT / "tools/check_plugin_site_neutrality.py"), "--self-test"],
    [sys.executable, str(ROOT / "tests/staging-public-http-contract.py")],
    [php, str(PLUGIN / "tests/elementor-site-neutral-runtime.php")],
    [php, str(PLUGIN / "tests/object-cache-diagnostics-runtime.php")],
    [php, str(PLUGIN / "tests/admin-file-workspace-runtime.php")],
]
for command in commands:
    result = subprocess.run(command, cwd=ROOT, capture_output=True, text=True, timeout=30)
    if result.returncode or result.stderr or "Warning:" in result.stdout:
        raise SystemExit("SITE_NEUTRALITY: failed subprocess:\n" + result.stdout[-1600:] + result.stderr[-1600:])
    print(result.stdout.strip())
# Keep the advisory file-manager check out of passive/cache status and
# require that all actual writes remain inside the existing signed ZIP lane.
self_update = (PLUGIN / "includes/class-mad4b-scp-self-update.php").read_text()
workspace = (PLUGIN / "includes/class-mad4b-scp-admin-file-workspace.php").read_text()
deep = self_update.split("public static function status( $input = array() )", 1)[1].split("public static function cached_status( $input = array() )", 1)[0]
cached = self_update.split("public static function cached_status( $input = array() )", 1)[1].split("public static function upload_plan( $input )", 1)[0]
assert "'wordpress_admin_file_workspace' => self::admin_file_workspace_handoff()" in deep
assert "admin_file_workspace_handoff()" not in cached
for required in ("'file_manager_remote_api_enabled' => false", "'el_finder_remote_transport_enabled' => false", "'arbitrary_path_or_url_allowed' => false", "'production_write_authorized' => false", "'mutation_performed' => false"):
    assert required in workspace, required
assert "'caller_path_allowed' => false" in self_update
assert "self::verify_archive( $tmp, $plan['target'] )" in self_update


# General test labels describe capabilities, not a particular customer.
# Legacy slugs, artifact IDs, exact site fixtures, and historical evidence
# are intentionally outside this display-label contract.
company_acronym = re.compile(r"\b(?:ETG|ARE)\b")
company_name = re.compile(r"\b(?:wayfa(?:[\s_-]*tours)?|all[\s_-]+royal(?:[\s_-]+egypt)?|egypt[\s_-]+tour[\s_-]+gates|toursdev)\b", re.I)
def company_label(label):
    return bool(company_acronym.search(label) or company_name.search(label))

for label in ("ETG deployment contract", "ARE staging acceptance", "WayfaTours source parity",
              "All Royal Egypt evidence", "Egypt Tour Gates runtime"):
    assert company_label(label), label
for label in ("Company staging deployment contract", "Dynamic Filter SEO Bridge", "MAD4B source parity",
              "Provider capabilities are verified"):
    assert not company_label(label), label

# Match the conventional workflow/job/step name positions only, not
# artifact upload inputs or commands, which retain their technical identities.
label_pattern = re.compile(r"^(?:name:| {4}name:| {6}- name:)\s*(.+)$")
violations = []
workflow_count = 0
for path in sorted((ROOT / ".github/workflows").glob("*")):
    if path.suffix not in (".yml", ".yaml"):
        continue
    workflow_count += 1
    for line_number, line in enumerate(path.read_text(encoding="utf-8").splitlines(), 1):
        match = label_pattern.match(line)
        if match and company_label(match.group(1)):
            violations.append(f"{path.relative_to(ROOT)}:{line_number}: {match.group(1)}")
assert workflow_count > 0, "No workflow inventory found"
if violations:
    raise SystemExit("SITE_NEUTRAL_TEST_LABELS: brand-specific display labels:\n" + "\n".join(violations))
print(f"SITE_NEUTRAL_TEST_LABELS: PASS ({workflow_count} workflows); fixture and evidence identity unchanged")

print("SITE_NEUTRALITY_CONTRACT: PASS; source and hermetic fixtures only; live acceptance not inferred")
