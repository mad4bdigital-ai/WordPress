#!/usr/bin/env python3
"""Fail-closed source contract for provider-neutral connection maintenance.

This is a no-network source test, not PHP/browser/release certification.
"""
from pathlib import Path

PLUGIN = Path(__file__).resolve().parents[1]
INC = PLUGIN / "includes"


def check(file, *markers):
    text = file.read_text(encoding="utf-8")
    for marker in markers:
        if marker not in text:
            raise AssertionError(f"PROVIDER_CONNECTION_CONTRACT_MISSING:{file.name}:{marker}")


check(
    INC / "class-mad4b-scp-google-drive-context.php",
    "public static function refresh_existing_connection(",
    "public static function encrypted_grant_identity_sha256()",
    "self::refresh_retry_blocker(",
    "self::access_token()",
    "mad4b_google_refresh_readback_failed",
    "no_scope_widening",
)
check(
    INC / "class-mad4b-scp-context-admin-ui.php",
    "ACTION_REFRESH_GOOGLE",
    "handle_refresh_google()",
    "expected_google_grant_sha256",
    "confirm_google_refresh",
    "Refresh Connection",
    "Reconnect with Google",
    "google_reauthorization_action",
    "mad4b_google_reconnect_stale_or_unconfirmed",
    "revocation_pending",
)
check(
    INC / "class-mad4b-scp-provider-connection-center.php",
    "mad4b/provider-connection-discover",
    "mad4b/provider-connection-plan",
    "mad4b/provider-connection-refresh",
    "can_refresh(",
    "claim_mutation(",
    "verified_bearer_client_is(",
    "_mad4b_approval_ticket_id",
    "remote_refresh_reviewed",
    "production_mutation_allowed' => false",
    "owner_handoff_url",
    "native_oauth_session_ttl_seconds()",
    "is_callable( array( 'MAD4B_SCP_Google_Drive_Context', 'authorization_session_ttl_seconds' ) )",
    "mad4b_provider_oauth_session_policy_unavailable",
    "'mutation_performed' => false",
    "'oauth_authorization_session_ttl_seconds' => self::native_oauth_session_ttl_seconds()",
)
check(
    INC / "class-mad4b-scp-provider-connections-admin-ui.php",
    "class MAD4B_SCP_Provider_Connections_Admin_UI",
    "schedule_submenu(",
    "Open connection controls",
    "exact one-time approval",
)
check(
    INC / "class-mad4b-scp-staging-write-grant-reconciliation.php",
    "'mad4b/provider-connection-refresh' => 'core'",
)
check(
    PLUGIN / "tests/staging-write-grant-reviewed-inventory-runtime.php",
    "Provider token refresh must not be automatically granted on Production.",
)
check(
    PLUGIN / "mad4b-site-control-plane.php",
    "class-mad4b-scp-provider-connection-center.php",
    "class-mad4b-scp-provider-connections-admin-ui.php",
)
ui = (INC / "class-mad4b-scp-context-admin-ui.php").read_text(encoding="utf-8")
if ui.count("submit_button( __( 'Refresh Connection'") != 1:
    raise AssertionError("GOOGLE_REFRESH_CTA_MUST_NOT_BE_DUPLICATED")
if ui.count("google_reauthorization_action") < 2:
    raise AssertionError("GOOGLE_OWNER_RECONSENT_STATE_BINDING_MISSING")

print("PASS: provider connection authorization, single refresh CTA, owner handoff and Staging grant invariants")

# Generic multi-connector CLI parity assertions (PR #1326)
center = (INC / "class-mad4b-scp-provider-connection-center.php").read_text(encoding="utf-8")
assert "mad4b provider discover" in center, "cli discover command must be registered"
assert "function cli_provider_slug(" in center, "cli_provider_slug helper must exist"
assert "function cli_discover(" in center, "cli_discover handler must exist"
assert "self::plan( array( 'provider' => self::cli_provider_slug( $assoc ) ) )" in center, "cli_reconnect_plan must accept --provider"
assert "$provider = self::cli_provider_slug( $assoc );" in center, "cli_reconnect_start must accept --provider"
assert "preg_match( '/^[a-z][a-z0-9_-]{0,63}$/', $raw )" in center, "cli_provider_slug must validate slug format"
