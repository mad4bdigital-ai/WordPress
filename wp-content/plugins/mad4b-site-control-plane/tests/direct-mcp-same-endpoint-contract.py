#!/usr/bin/env python3
"""No-tenth-server Direct/Governed MCP contract with behavioral PHP execution.

This is an offline regression. It does NOT certify live ChatGPT OAuth or MCP.
"""
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
SOURCES = (
    ROOT / "includes/class-mad4b-scp-direct-profile.php",
    ROOT / "includes/class-mad4b-scp-servers.php",
    ROOT / "mad4b-site-control-plane.php",
    ROOT / "tests/direct-mcp-same-endpoint-runtime.php",
)
STEP_UP_RUNTIME = ROOT / "tests/reviewed-step-up-descriptor-runtime.php"
ORIGINAL_TRANSPORT_RUNTIME = ROOT / "tests/original-transport-callback-provenance-runtime.php"


def run(args: list[str]) -> str:
    outcome = subprocess.run(args, cwd=ROOT, capture_output=True, text=True, timeout=120)
    if outcome.returncode:
        sys.stderr.write(outcome.stdout + outcome.stderr)
        raise RuntimeError("Direct profile regression command failed: " + args[1])
    return outcome.stdout


def main() -> None:
    for item in SOURCES + (STEP_UP_RUNTIME, ORIGINAL_TRANSPORT_RUNTIME):
        run(["php", "-l", str(item)])
    php_output = run(["php", str(SOURCES[-1])])
    assert "DIRECT_MCP_RUNTIME: PASS" in php_output
    step_up_output = run(["php", str(STEP_UP_RUNTIME)])
    assert "REVIEWED_STEP_UP_DESCRIPTOR_RUNTIME: PASS" in step_up_output
    provenance_output = run(["php", str(ORIGINAL_TRANSPORT_RUNTIME)])
    assert "ORIGINAL_TRANSPORT_CALLBACK_PROVENANCE_RUNTIME: PASS" in provenance_output

    direct = SOURCES[0].read_text(encoding="utf-8")
    servers = SOURCES[1].read_text(encoding="utf-8")
    reviewed_optional = (ROOT / "includes/class-mad4b-scp-chatgpt-approval-bootstrap.php").read_text(encoding="utf-8")
    main_plugin = SOURCES[2].read_text(encoding="utf-8")
    assert "MAD4B_SCP_Direct_Profile::boot()" in main_plugin
    assert "self::chatgpt_direct_read_transport_tools()" in servers
    assert "MAD4B_SCP_Direct_Profile::catalog_tools()" in servers
    assert "MAD4B_SCP_Direct_Profile::write_tools()" in servers
    assert "MAD4B_SCP_Direct_Profile::read_tools()" in servers
    assert "$management, $dynamic_optional, $reviewed, $profile_tools" in reviewed_optional, "Existing reviewed Dynamic catalog must take precedence over optional Direct profile"
    assert "MAD4B_SCP_ChatGPT_Approval_Bootstrap::materialization_optional_tools" in servers
    assert "'mad4b-direct', 'MAD4B Direct Authenticated MCP'" not in servers
    assert "'mad4b-direct'" not in servers
    assert "const SERVER = 'mad4b-chatgpt'" in direct
    assert "MAD4B_SCP_Policy::can_connect_user" in direct
    assert "verified_bearer_active()" in direct
    assert "current_user_can( 'edit_post', $id )" in direct
    assert "MAD4B_SCP_Admin_Route_Registry::register( self::PAGE, 'manage_options' )" in direct
    assert "current_user_can( 'manage_options' )" in direct
    assert "if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( self::PAGE ); }" in direct
    assert "mad4b_execution_boundary" not in direct
    assert "MAD4B_SCP_Authorization::claim_mutation" not in direct
    print(php_output.strip())
    print(step_up_output.strip())
    print(provenance_output.strip())
    print("DIRECT_SAME_ENDPOINT_CONTRACT: PASS (PHP behavior, nine-server invariant, strict ability mount)")


if __name__ == "__main__":
    main()
