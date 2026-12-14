#!/usr/bin/env python3
"""Post-update grant recovery must run only through sealed, verified reconciliation."""
from pathlib import Path
root=Path(__file__).resolve().parents[1]/"includes"
s=(root/"class-mad4b-scp-post-update-approved-grant-recovery.php").read_text()
r=(root/"class-mad4b-scp-runtime-convergence.php").read_text()
for value in (
    "MAD4B_SCP_Environment_Convergence_Policy::current()",
    "MAD4B_SCP_Post_Update_Continuation::approved_grant_baseline()",
    "MAD4B_SCP_Staging_Write_Grant_Reconciliation::can_execute()",
    "MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::plan()",
    "MAD4B_SCP_Staging_Write_Grant_Reconciliation::reconcile( $input )",
    "'verified_oauth_step_up_required'",
    "'stale_grants_require_review'",
    "'nonproduction_approved_auto'] = true",
):
    assert value in s, value
assert "'production_allowed' => false" in s
assert r.index("MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt()") < r.index("$baseline = class_exists( 'MAD4B_SCP_Post_Update_Continuation' )",r.index("MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt()"))
assert "'approved_grant_recovery' => $approved_grant_recovery" in r
assert "$approved_grant_recovery = self::completed_continuation_recovery_receipt( $continuation_result );" in r
assert "if ( null === $approved_grant_recovery )" in r
# Execute the hermetic behavior fixture, not just static source markers.
# Permission-denied and Production branches must not reach mutation.
import subprocess
fixture = Path(__file__).resolve().parent / "post-update-approved-grant-recovery-runtime.php"
# Use the plugin root as the execution context so containerized PHP
# runners preserve the fixture's sibling includes directory.
plugin = fixture.parent.parent
relative = str(fixture.relative_to(plugin))
for lint in (True, False):
    cmd = ["php", "-l", relative] if lint else ["php", relative]
    result = subprocess.run(cmd, cwd=plugin, capture_output=True, text=True, timeout=45)
    if result.returncode:
        raise RuntimeError("Recovery runtime failed: " + result.stdout + result.stderr)
    if not lint and not {"POST_UPDATE_APPROVED_GRANT_RECOVERY_RUNTIME: PASS (production, baseline, cron)", "POST_UPDATE_RECOVERY_RETAINED_PERMIT: PASS (14 cases)"}.issubset(result.stdout.splitlines()):
        raise RuntimeError("Recovery fixture did not complete: " + result.stdout + result.stderr)

print("POST_UPDATE_APPROVED_GRANT_RECOVERY: PASS")
