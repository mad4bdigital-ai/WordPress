#!/usr/bin/env python3
from pathlib import Path
import json
import shutil
import subprocess
import re

root = Path("wp-content/plugins/mad4b-site-control-plane")

def run_php_fixture(name):
    fixture = root / "tests" / name
    if not fixture.is_file():
        raise SystemExit("required PHP lifecycle fixture missing: " + name)
    # The Docker Local CI Python image has no PHP runtime. Each PHP fixture is
    # also an explicit, pinned PHP-image gate; PHP-enabled CI retains execution.
    if shutil.which("php"):
        subprocess.run(["php", str(fixture)], check=True)

self_update = (root / "includes" / "class-mad4b-scp-self-update.php").read_text(encoding="utf-8")
continuation = (root / "includes" / "class-mad4b-scp-post-update-continuation.php").read_text(encoding="utf-8")
peer_governance = (root / "includes" / "class-mad4b-scp-mcp-peer-governance.php").read_text(encoding="utf-8")
servers = (root / "includes" / "class-mad4b-scp-servers.php").read_text(encoding="utf-8") + (Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-server-write-catalog.php').read_text(encoding='utf-8')
servers += (root / "includes" / "class-mad4b-scp-server-core-catalog.php").read_text(encoding="utf-8")
grants = (root / "includes" / "class-mad4b-scp-staging-write-grant-reconciliation.php").read_text(encoding="utf-8")
authority = (root / "includes" / "class-mad4b-scp-staging-write-authority.php").read_text(encoding="utf-8")
authorization = (root / "includes" / "class-mad4b-scp-authorization.php").read_text(encoding="utf-8")
impact = (root / "includes" / "class-mad4b-scp-impact-policy.php").read_text(encoding="utf-8")
commit_guard = (root / "includes" / "class-mad4b-scp-execution-commit-guard.php").read_text(encoding="utf-8")
governance = (root / "includes" / "class-mad4b-scp-governance-abilities.php").read_text(encoding="utf-8")
runtime_convergence = (root / "includes" / "class-mad4b-scp-runtime-convergence.php").read_text(encoding="utf-8")
bootstrap = (root / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
readback_runtime = (root / "tests" / "self-update-readback-runtime.php").read_text(encoding="utf-8")
handoff = json.loads((root / "config" / "staging-deployment-handoff.json").read_text(encoding="utf-8"))

required_self_update = [
    "final class MAD4B_SCP_Self_Update",
    "mad4b.control-plane-self-update.v1",
    "mad4b/control-plane-update-status",
    "mad4b/control-plane-upload-plan",
    "mad4b/control-plane-upload-apply",
    "mad4b/control-plane-native-plan",
    "mad4b/control-plane-native-apply",
    "mad4b.control-plane-native-plan.v1",
    "mad4b.control-plane-native-apply.v1",
    "mad4b.control-plane-bootstrap-apply.v1",
    "mad4b/control-plane-bootstrap-apply",
    "APPLY EXACT STAGING CONTROL PLANE BOOTSTRAP UPDATE",
    "public static function chatgpt_step_up_tools()",
    "public static function can_bootstrap_native_apply",
    "public static function bootstrap_native_apply",
    "mad4b_self_update_bootstrap_not_required",
    "mad4b_self_update_bootstrap_authority_not_clean",
    "MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE",
    "MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID",
    "'authority_mutation_allowed' => false",
    "'production_allowed' => false",
    "'generic_raw_sql_breakglass_included' => false",
    "governed_native_release_pull",
    "caller_package_bytes_allowed",
    "target_derived_from_release_manifest",
    "mad4b_self_update_native_release_drift",
    "mad4b_self_update_native_download_failed",
    "published_from_master",
    "release_root_trust_verified",
    "production_remote_native_pull_allowed",
    "plugin_action_links_",
    "after_plugin_row_",
    "admin_post_mad4b_control_plane_native_update",
    "admin_post_mad4b_control_plane_refresh_update",
    "handle_refresh_update",
    "native_update_ui_state",
    "manifest_unavailable",
    "policy_blocked",
    "native_update_environment_policy_blocked",
    "Check MAD4B updates",
    "'ui_state' =>",
    "'ui_blockers' =>",
    "handle_native_update",
    "download_governed_release_to_protected_storage",
    "wp_safe_redirect",
    "mad4b-site-control-plane-update-channel",
    "mad4b.control-plane-update-pointer.v1",
    "mad4b-site-control-plane-update-pointer.json",
    "mad4b-site-control-plane-update.json",
    "pointer_immutable",
    "legacy_stable_fallback",
    "mad4b_self_update_manifest_digest_mismatch",
    "release_verdict_success",
    "MAD4B_SCP_Site_Profile::managed_runtime_enabled()",
    "package_base64",
    "expected_plan_sha256",
    "MAD4B_SCP_Authorization::authorize_mutation",
    "MAD4B_SCP_Policy::prepare_backup_root()",
    "new Plugin_Upgrader",
    "overwrite_package",
    "base64_decode( $encoded, true )",
    "ZipArchive",
    "mad4b-site-control-plane/MAD4B-BUILD-PROVENANCE.json",
    "mad4b_self_update_zip_symlink_forbidden",
    "rollback_on_failed_readback",
    "release_channel_bound",
    "target_not_current_governed_release",
    "MAD4B_SCP_Site_Profile::site_urls_match_enrollment()",
    "caller_url_allowed",
    "caller_path_allowed",
    "installed_plugin_version_from_disk",
    "installed_provenance",
    "control_plane_version",
    "mad4b_self_update_installed_provenance_version_mismatch",
    "mad4b_self_update_disk_provenance_version_mismatch",
    "cached_manifest",
    "mad4b_self_update_manifest_not_cached",
    "mad4b.control-plane-update-attempt.v1",
    "mad4b_scp_update_attempt_status_v1",
    "'last_update_attempt' => self::last_update_attempt_projection()",
    "'recovery_update' => self::recovery_status_projection()",
    "private static function persist_update_attempt(",
    "private static function failure_phase_for_code(",
    "wordpress_admin_plugin_update_preflight",
]
for marker in required_self_update:
    if marker not in self_update:
        raise SystemExit(f"missing dual-channel self-update invariant: {marker}")

# RC129 uses the existing first-party Site Profile dynamic authority rather
# than a global Production ON/OFF constant. Verify the actual guard function,
# not just a marker somewhere in the source or a comment-only compatibility
# alias. This must fail closed for unregistered origins and runtimes.
release_guard = re.search(
    r"private static function environment_allowed\(\s*\$remote\s*\)\s*\{(?P<body>.*?)\n\s*\}",
    self_update,
    flags=re.S,
)
if release_guard is None:
    raise SystemExit("missing dynamic Control Plane release admission function")
guard = release_guard.group('body')
for marker in (
    "if ( ! class_exists( 'MAD4B_SCP_Site_Profile', false ) ) return false;",
    "MAD4B_SCP_Site_Profile::status()",
    "empty( $site['authority_ready'] )",
    "empty( $site['site_uuid'] )",
    "MAD4B_SCP_Site_Profile::origin_enrolled()",
    "MAD4B_SCP_Site_Profile::site_urls_match_enrollment()",
    "MAD4B_SCP_Site_Profile::managed_runtime_enabled()",
    "return ! $remote || MAD4B_SCP_Site_Profile::write_enabled();",
):
    if marker not in guard:
        raise SystemExit(f"missing scoped dynamic update admission: {marker}")
if 'MAD4B_SCP_PRODUCTION_SELF_UPDATE_ENABLED' in guard:
    raise SystemExit("deprecated static Production update toggle in scoped admission")

# Plugin row remains navigation-only, while the nonce-protected refresh form
# lives on the fully bootstrapped Runtime Update page. Insist on BOTH surfaces:
# do not restore nested forms inside WordPress's Plugins bulk-action form.
runtime_update_admin = (root / "includes" / "class-mad4b-scp-runtime-components-admin-ui.php").read_text(encoding="utf-8")
native_popup = (root / "includes" / "class-mad4b-scp-plugin-update-popup.php").read_text(encoding="utf-8")
# The Stable-channel wording is intentional: selected local/candidate source
# review is separate. Check the bounded POST form, not an obsolete caption.
for surface, start_marker, end_marker, caption in (
    (runtime_update_admin, 'id="mad4b-self-update-check"', '</form></section>', 'Check Stable updates'),
    (native_popup, 'Check official MAD4B release', '</button></form>', 'Check certified updates'),
):
    if start_marker not in surface or end_marker not in surface.split(start_marker, 1)[1]:
        raise SystemExit("missing isolated certified refresh form")
    refresh_form = surface.split(start_marker, 1)[1].split(end_marker, 1)[0]
    for marker in ('<form', 'method="post"', "admin_url( 'admin-post.php' )",
                   'name="action" value="mad4b_control_plane_refresh_update"',
                   "wp_nonce_field( 'mad4b_control_plane_refresh_update' )",
                   'type="submit"', caption):
        if marker not in refresh_form:
            raise SystemExit(f"missing certified refresh form invariant: {marker}")
for marker in ("admin_footer-plugins.php", "plugin_action_links"):
    if marker not in native_popup:
        raise SystemExit(f"missing native Plugins popup refresh invariant: {marker}")
refresh_handler = self_update.split("public static function handle_refresh_update()", 1)[1].split(
    "public static function handle_native_update()", 1)[0]
for marker in ("'POST' !==", "current_user_can( 'manage_options' )",
               "current_user_can( 'update_plugins' )",
               "check_admin_referer( 'mad4b_control_plane_refresh_update' )",
               "self::fetch_manifest( true )", "self::native_release_state( $manifest, true )"):
    if marker not in refresh_handler:
        raise SystemExit(f"missing refresh handler invariant: {marker}")
if ("apply_verified_archive" in refresh_handler or "upload_apply(" in refresh_handler
        or "native_apply(" in refresh_handler):
    raise SystemExit("refresh handler must not install a release")
if "<form" in self_update.split("private static function native_update_action_link", 1)[1].split(
        "private static function native_update_ui_state", 1)[0]:
    raise SystemExit("nested form reintroduced in native Plugins action link")


# Bootstrap self-update is a narrow circular-dependency breaker, not a general
# authority bypass. It is pre-registered only because MCP registration precedes
# OAuth bearer verification, and visibility/execution still require exact
# ChatGPT step-up attribution.
for marker in (
    "'chatgpt_direct_step_up' => true",
    "'exact_chatgpt_client_required' => true",
    "MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE",
    "MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID",
    "verified_bearer_client_is",
):
    if marker not in self_update:
        raise SystemExit(f"bootstrap self-update direct step-up guard missing: {marker}")
for marker in (
    "public static function chatgpt_reviewed_direct_step_up_tools()",
    "MAD4B_SCP_Governed_Ability_Census::structural_step_up()",
    "$step_up = self::chatgpt_reviewed_direct_step_up_tools();",
    "$direct_mutation_transport = array_merge( self::chatgpt_dispatch_transport_tools(), $step_up );",
    "$direct_mutation_transport = array_values( array_unique( array_merge( $direct_mutation_transport, $approval_bootstrap ) ) );",
):
    if marker not in servers:
        raise SystemExit(f"bootstrap self-update stable registration invariant missing: {marker}")
base = servers.split("public static function chatgpt_base_tools()", 1)[1].split("public static function chatgpt_tools()", 1)[0]
for marker in (
    "self::chatgpt_dispatch_transport_tools()",
    "self::chatgpt_reviewed_direct_step_up_tools()",
    "self::chatgpt_approval_bootstrap_tools()",
    "in_array( $ability_name, $direct_mutation_transport, true )",
):
    if marker not in base:
        raise SystemExit("bootstrap direct dispatch guard missing: " + marker)
chatgpt_direct = servers.split("public static function chatgpt_tools()", 1)[1].split("private static function chatgpt_internal_enrollment_mutations()", 1)[0]
for forbidden in (
    "'mad4b/site-profile-feature-reenroll'",
    "'mad4b/site-profile-write-enable'",
    "'mad4b/staging-write-grant-reconcile'",
    "'mad4b/staging-write-candidate-bind'",
):
    if forbidden in chatgpt_direct:
        raise SystemExit(f"low-level enrollment primitive leaked into direct ChatGPT catalog: {forbidden}")

for marker in (
    "if ( class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && MAD4B_SCP_Staging_Write_Authority::effective() ) return array();",
    "private static function bootstrap_candidate_drift_policy()",
    "mad4b.self-update-bootstrap-candidate-drift-policy.v1",
    "'prior_authority_effective_use_normal_path'",
    "'exact_grants_missing_count'",
    "'stale_allow_grants_count'",
    "'unreviewed_stale_allow_grants_count'",
    "'broad_environment_grants_count'",
    "'duplicate_exact_allow_grants_count'",
    "'current_agent_wildcard_grants'",
    "'global_registry_wildcard_grants'",
    "'candidate_drift_not_the_bootstrap_blocker'",
    "'authority_carry_forward' => false",
    "'authority_mutation_allowed' => false",
    "'grant_mutation_allowed' => false",
    "'candidate_binding_mutation_allowed' => false",
    "'post_update_candidate_rebind_required' => true",
    "'post_update_continuation_active'",
    "'active_continuation' => null",
):
    if marker not in self_update:
        raise SystemExit(f"bootstrap self-update fail-closed authority invariant missing: {marker}")
native_apply_body = self_update.split("public static function native_apply", 1)[1].split("public static function bootstrap_native_apply", 1)[0]
for marker in (
    "public static function native_apply( $input, $bootstrap_revalidate = false )",
    "if ( $bootstrap_revalidate )",
    "MAD4B_SCP_Runtime_Release_Set::revalidate_control_plane_bootstrap( $input )",
    ": self::can_bootstrap_native_apply( $input );",
    "mad4b_self_update_bootstrap_revalidation_failed",
):
    if marker not in self_update:
        raise SystemExit(f"bootstrap self-update pre-mutation revalidation invariant missing: {marker}")
verify_index = native_apply_body.find("$verified = self::verify_archive( $tmp, $manifest );")
recheck_index = native_apply_body.find(": self::can_bootstrap_native_apply( $input );")
apply_index = native_apply_body.find("$result = self::apply_verified_archive(")
if min(verify_index, recheck_index, apply_index) < 0 or not (verify_index < recheck_index < apply_index):
    raise SystemExit("bootstrap authority must be revalidated after archive verification and immediately before filesystem mutation")
for marker in (
    "$bootstrap_revalidate ? 'governed_native_release_pull_bootstrap' : 'governed_native_release_pull'",
    "(bool) $bootstrap_revalidate",
):
    if marker not in native_apply_body:
        raise SystemExit(f"native bootstrap apply routing invariant missing: {marker}")
bootstrap_apply_body = self_update.split("public static function bootstrap_native_apply", 1)[1].split("private static function is_control_plane_plugin_file", 1)[0]
if "\n\t\t\ttrue\n\t\t);" not in bootstrap_apply_body:
    raise SystemExit("bootstrap self-update must invoke native apply with pre-mutation authority revalidation enabled")

for forbidden in (
    "MAD4B_SCP_Authorization::authorize_mutation(\n\t\t\tself::BOOTSTRAP_APPLY_ABILITY",
    "mad4b/control-plane-bootstrap-upload",
    "package_base64",
):
    bootstrap_apply = self_update.split("public static function bootstrap_native_apply", 1)[1].split("private static function is_control_plane_plugin_file", 1)[0]
    if forbidden in bootstrap_apply:
        raise SystemExit(f"bootstrap self-update widened beyond manifest-derived native apply: {forbidden}")

# The local wp-admin candidate-drift bootstrap is a file-replacement escape hatch,
# never an authority repair primitive. It may run only for the exact continuation
# blocker and must leave candidate rebinding owner-gated on the new runtime.
local_handler = self_update.split("public static function handle_native_update()", 1)[1].split("public static function native_update_notice()", 1)[0]
for marker in (
    "mad4b_self_update_continuation_prior_authority_drift",
    "self::bootstrap_candidate_drift_policy()",
    "wordpress_admin_candidate_drift_bootstrap",
    "$bootstrap_mode",
):
    if marker not in local_handler:
        raise SystemExit(f"local candidate-drift bootstrap routing invariant missing: {marker}")

# The wp-admin lane must reject known maintenance/continuation blockers before
# downloading the release, then persist a bounded outcome for every terminal
# state so a rolled-back build can still explain the previous attempt.
preflight_index = local_handler.find("self::maintenance_preflight( 'wordpress_admin_plugin_update_preflight' )")
download_index = local_handler.find("self::download_governed_release_to_protected_storage( $manifest )")
if min(preflight_index, download_index) < 0 or preflight_index >= download_index:
    raise SystemExit("native wp-admin update must run read-only maintenance preflight before package download")
principal_index = local_handler.find("self::native_admin_update_principal_matches( $native_user_id )")
if not download_index < principal_index < local_handler.find("self::apply_verified_archive("):
    raise SystemExit("native admin must be rechecked after download and before shared installer")
for marker in (
    "self::persist_update_attempt( 'manifest_error'",
    "self::persist_update_attempt( $lineage['state'], $manifest, $reason )",
    "$lineage = self::native_release_state( $manifest, true );",
    "'available' !== $lineage['state']",
    "self::persist_update_attempt( 'download_error'",
    "self::persist_update_attempt( 'verify_error'",
    "self::persist_update_attempt( 'applying'",
    "'apply_error'",
    "$details['filesystem_replacement_attempted'] = true;",
    "$final_state = $bootstrap_mode ? 'bootstrap_success' : 'success';",
    "self::persist_update_attempt( $final_state",
):
    if marker not in local_handler:
        raise SystemExit(f"native update durable attempt evidence missing: {marker}")
apply_error_persists = [
    match.start()
    for match in re.finditer(r"self::persist_update_attempt\(\s*'apply_error'", local_handler)
]
apply_error_redirects = [
    match.start()
    for match in re.finditer(r"self::redirect_native_result\(\s*'apply_error'", local_handler)
]
if not apply_error_redirects or len(apply_error_persists) != len(apply_error_redirects):
    raise SystemExit(
        "every apply_error redirect must have exactly one durable attempt record "
        f"persists={len(apply_error_persists)} redirects={len(apply_error_redirects)}"
    )
for persist_index, redirect_index in zip(apply_error_persists, apply_error_redirects):
    if persist_index >= redirect_index:
        raise SystemExit("apply_error evidence must be persisted before redirecting the operator")
for marker in (
    "'manifest_error' => 'manifest'",
    "'download_error' => 'download'",
    "'verify_error' => 'verification'",
    "array_key_exists( 'filesystem_replacement_attempted', $details )",
):
    if marker not in self_update:
        raise SystemExit(f"durable update-attempt phase/replacement semantics missing: {marker}")


# Non-REST wp-admin update requests must synchronize the canonical lazy REST
# lifecycle before snapshotting Adapter servers. Otherwise rest_get_server()
# registers MAD4B routes after get_servers() was captured and self-routes can be
# falsely classified as foreign.
peer_status = peer_governance.split("public static function status()", 1)[1].split("public static function analyze_servers", 1)[0]
sync_index = peer_status.find("self::synchronize_rest_inventory_lifecycle()")
server_index = peer_status.find("$servers = $adapter->get_servers();")
if min(sync_index, server_index) < 0 or sync_index >= server_index:
    raise SystemExit("MCP peer status must synchronize REST lifecycle before Adapter server inventory")
peer_sync = peer_governance.split("private static function synchronize_rest_inventory_lifecycle()", 1)[1].split("public static function analyze_servers", 1)[0]
for marker in (
    "did_action( 'wp_loaded' )",
    "rest_get_server",
    "self::rest_server_for_foreign_inventory()",
    "'read_only' => true",
    "'mutation_performed' => false",
    "'canonical_rest_initialized'",
):
    if marker not in peer_sync:
        raise SystemExit(f"read-only MCP peer lifecycle synchronization missing: {marker}")
if "do_action( 'rest_api_init'" in peer_sync or 'do_action( "rest_api_init"' in peer_sync:
    raise SystemExit("MCP peer lifecycle synchronization must never replay rest_api_init manually")

# Continuation transport refusal must preserve exact bounded evidence and
# distinguish unavailable inventory from a real foreign/write-side-channel risk.
transport_snapshot = continuation.split("private static function transport_snapshot()", 1)[1].split("private static function write_snapshot", 1)[0]
for marker in (
    "'inventory_observed'",
    "'inventory_lifecycle_state'",
    "'transport_blockers'",
    "'foreign_transport_unreviewed'",
    "'write_side_channel_detected'",
):
    if marker not in transport_snapshot:
        raise SystemExit(f"continuation transport diagnostic missing: {marker}")
prepare_transport = continuation.split("$transport = self::transport_snapshot();", 1)[1].split("$write_snapshot = self::write_snapshot", 1)[0]
for marker in (
    "mad4b_post_update_continuation_transport_unavailable",
    "mad4b_post_update_continuation_foreign_transport_unreviewed",
    "mad4b_post_update_continuation_write_side_channel_detected",
    "'filesystem_replacement_attempted' => false",
    "'transport_inventory_observed'",
    "'transport_inventory_reason'",
    "'transport_inventory_lifecycle_state'",
    "'transport_server_count'",
    "'transport_blockers'",
):
    if marker not in prepare_transport:
        raise SystemExit(f"continuation transport blocker classification missing: {marker}")

for marker in (
    "'transport_inventory_observed'",
    "'transport_inventory_reason'",
    "'transport_inventory_lifecycle_state'",
    "'transport_server_count'",
    "'transport_blockers'",
):
    if marker not in self_update:
        raise SystemExit(f"durable update-attempt transport evidence missing: {marker}")


peer_lifecycle_fixture = root / "tests" / "mcp-peer-admin-rest-lifecycle-runtime.php"
if not peer_lifecycle_fixture.is_file():
    raise SystemExit("MCP peer admin REST lifecycle PHP fixture missing; run its dedicated PHP gate")

notice = self_update.split("public static function native_update_notice()", 1)[1].split("private static function redirect_native_result", 1)[0]
for marker in (
    "self::last_update_attempt_projection()",
    "$pre_install_block",
    "false === $attempt['filesystem_replacement_attempted']",
    "blocked by a governed pre-installation check",
    "No plugin files were changed",
    "live MCP transport inventory must be verified",
):
    if marker not in notice:
        raise SystemExit(f"operator-safe pre-install failure notice invariant missing: {marker}")
managed_apply_bootstrap = self_update.split("private static function apply_verified_archive(", 1)[1].split("private static function download_governed_release_to_protected_storage", 1)[0]
for marker in (
    "$bootstrap_candidate_drift = false",
    "bootstrap_candidate_drift_policy()",
    "'bootstrap_candidate_drift_quarantined'",
    "'required' => false",
    "'authority_carry_forward' => false",
    "'post_update_candidate_rebind_required' => true",
    "pre_replacement_candidate_drift_bootstrap_revalidation",
    "'candidate_binding_mutation_performed' => false",
):
    if marker not in managed_apply_bootstrap:
        raise SystemExit(f"candidate-drift bootstrap quarantine invariant missing: {marker}")
for forbidden in (
    "MAD4B_SCP_Staging_Write_Authority::reconcile(",
    "MAD4B_SCP_Staging_Write_Authority::bind_candidate_identity(",
):
    if forbidden in managed_apply_bootstrap:
        raise SystemExit(f"self-update bootstrap must not mutate governed authority directly: {forbidden}")

for marker in (
    "'authority_binding', 'owner_rebind_exact_candidate'",
    "'candidate_binding_auto_refresh_policy' => 'post_update_zero_delta_continuation_only'",
    "MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind",
):
    if marker not in runtime_convergence:
        raise SystemExit(f"post-bootstrap authority must remain owner-gated without an active continuation: {marker}")

bootstrap_readback_index = managed_apply_bootstrap.find("$readback = is_wp_error( $activation ) ? $activation : self::verify_installed_identity( $readback_target );")
bootstrap_convergence_index = managed_apply_bootstrap.find("MAD4B_SCP_Runtime_Convergence::mark_post_update_pending")
if min(bootstrap_readback_index, bootstrap_convergence_index) < 0 or bootstrap_readback_index >= bootstrap_convergence_index:
    raise SystemExit("candidate-drift bootstrap must establish exact readback before persisting post-update convergence")
for marker in (
    "$rollback = self::rollback( $backup, $before, $runtime_php_files );",
    "mad4b_self_update_readback_failed",
    "'rollback_ok' => ! is_wp_error( $rollback )",
):
    if marker not in managed_apply_bootstrap:
        raise SystemExit(f"candidate-drift bootstrap lost common rollback/readback safety: {marker}")

if "'release_channel_bound' => true" not in self_update:
    raise SystemExit("governed file upload is not bound to the repository release channel")
if "target_not_current_governed_release:" not in self_update:
    raise SystemExit("governed file upload does not reject non-release package identities")

# Package bytes must never enter authorization/approval canonical payloads.
for marker in (
    "add_filter( 'mad4b_scp_authorization_input', array( __CLASS__, 'authorization_input' ), 20, 3 )",
    "unset( $clean['package_base64'] )",
    "$clean['package_transport'] = 'bounded_base64_zip'",
):
    if marker not in self_update:
        raise SystemExit(f"self-update authorization sanitizer invariant missing: {marker}")

if "public static function authorization_input( $input, $ability_name = '' )" not in authority:
    raise SystemExit("central governed authorization input is not ability-aware")
if "apply_filters(" not in authority or "'mad4b_scp_authorization_input'" not in authority:
    raise SystemExit("central governed authorization input filter missing")
if authorization.count("authorization_input( $input, $ability_name )") < 2:
    raise SystemExit("central authorization and execution claim do not share the ability-aware sanitized input")
if "authorization_input( $input, $ability )" not in commit_guard:
    raise SystemExit("execution commit guard does not use the same ability-aware sanitized input")
if "authorization_input( $operation_input, $ability_name )" not in governance:
    raise SystemExit("approval planning does not use the same ability-aware sanitized input")
if "target_fingerprint( $ability_name, $provider, $authorization_input" not in governance:
    raise SystemExit("approval target fingerprint is not computed from sanitized metadata")
if "$agent['public_id'], $server_id, $ability_name, $provider, $target, $authorization_input, $ticket_class" not in governance:
    raise SystemExit("approval ticket payload is not bound to sanitized metadata")

# Governed native release pull is manifest-derived only. The caller may supply
# neither target identity, URL/path, nor package bytes.
native_plan_schema = self_update.split("private static function native_plan_schema()", 1)[1].split("private static function native_apply_schema()", 1)[0]
native_apply_schema = self_update.split("private static function native_apply_schema()", 1)[1].split("private static function plan_schema()", 1)[0]
for forbidden in ("url", "path", "package_url", "package_path", "package_base64", "version", "source_commit_sha", "archive_sha256", "build_fingerprint", "package_manifest_digest", "size_bytes"):
    if f"'{forbidden}' =>" in native_plan_schema or f"'{forbidden}' =>" in native_apply_schema:
        raise SystemExit(f"caller-controlled native release field leaked into schema: {forbidden}")
for marker in (
    "self::fetch_manifest( true )",
    "self::download_governed_release_to_protected_storage( $manifest )",
    "private static function download_governed_release_to_protected_storage",
    "'stream' => true",
    "'limit_response_size' => $expected_size + 1",
    "$expected_size > self::MAX_UPLOAD_BYTES",
    "$size !== $expected_size",
    "self::temp_archive_path()",
    "self::verify_archive( $tmp, $manifest )",
    "'governed_native_release_pull_bootstrap'",
    "array( 'governed_native_release_pull', 'governed_native_release_pull_bootstrap' )",
    "$native_release_channel ? self::NATIVE_APPLY_CONTRACT : self::APPLY_CONTRACT",
):
    if marker not in self_update:
        raise SystemExit(f"governed native release pull invariant missing: {marker}")

# Verified archive evidence is carried through the exact mutation boundary so
# OPcache invalidation can use the trusted ZIP member index without a post-install tree walk.
for marker in (
    "array $verified_archive",
    "isset( $verified_archive['runtime_php_files'] )",
    "mad4b_self_update_verified_runtime_index_missing",
    "invalidate_runtime_caches( $runtime_php_files )",
):
    if marker not in self_update:
        raise SystemExit(f"verified archive runtime index is not propagated through managed apply: {marker}")

# Remote upload remains bounded file input only; no caller URL/path input is accepted.
plan_schema = self_update.split("private static function plan_schema()", 1)[1].split("private static function apply_schema()", 1)[0]
for forbidden in ("url", "path", "package_url", "package_path"):
    if f"'{forbidden}' =>" in plan_schema:
        raise SystemExit(f"caller-controlled {forbidden} leaked into upload plan schema")

apply_schema = self_update.split("private static function apply_schema()", 1)[1].split("private static function digest(", 1)[0]
if "package_base64" not in apply_schema or "expected_plan_sha256" not in apply_schema:
    raise SystemExit("upload apply schema is not exact-plan plus bounded-file based")

# Enrolled profiles and managed runtimes dynamically control permitted
# Staging and Production release flows. For staged candidate uploads, a
# separate exact owner opt-in and WordPress Staging identity remain mandatory.
# Do not reintroduce hardcoded environment labels as global write authority.
upload_plan_body = self_update.split("public static function upload_plan( $input )", 1)[1].split(
    "public static function upload_apply( $input )", 1
)[0]
upload_apply_body = self_update.split("public static function upload_apply( $input )", 1)[1].split(
    "public static function native_source_relationship(", 1
)[0]
for marker in (
    "self::environment_allowed( true )",
    "current_user_can( 'update_plugins' )",
    "'enrolled_managed_write_profile_required'",
    "'target_version_older_than_runtime'",
    "'staging_candidate_host_opt_in_required'",
    "'explicit_wordpress_staging_environment_required'",
    "'exact_site_deployment_binding_required'",
):
    if marker not in upload_plan_body:
        raise SystemExit(f"governed dynamic upload plan missing: {marker}")
for marker in (
    "self::upload_plan( $plan_input )",
    "if ( empty( $plan['eligible'] ) )",
    "hash_equals( $plan['plan_sha256'], $expected )",
    "MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE",
    "MAD4B_SCP_Staging_Source_Selector::resolve(",
    "hash_equals( $plan['target']['archive_sha256'], $actual_sha )",
):
    if marker not in upload_apply_body:
        raise SystemExit(f"governed dynamic upload apply missing: {marker}")
for marker in (
    "private static function environment_resolution()",
    "MAD4B_SCP_Site_Profile::environment_resolution()",
    "'environment_resolution' => $environment_resolution",
    "'hostname_hint_used_for_authority' => false",
):
    if marker not in self_update:
        raise SystemExit(f"dynamic self-update environment invariant missing: {marker}")
for forbidden_hook in (
    "pre_set_site_transient_update_plugins",
    "site_transient_update_plugins",
    "upgrader_pre_download",
    "upgrader_pre_install",
    "upgrader_post_install",
):
    if forbidden_hook in self_update:
        raise SystemExit(f"self-update must not alter WordPress updater routine: {forbidden_hook}")
for forbidden_registration in (
    "add_filter( 'auto_update_plugin'",
    'add_filter( "auto_update_plugin"',
    "add_action( 'auto_update_plugin'",
    'add_action( "auto_update_plugin"',
):
    if forbidden_registration in self_update:
        raise SystemExit("self-update must observe but never register the auto_update_plugin policy hook")
if "Update URI:" in bootstrap:
    raise SystemExit("WordPress.org-compatible distribution must not claim an external Update URI")
for marker in (
    "MAD4B never publishes a core update transient/package",
    "WordPress automatic-update state is observed read-only",
):
    if marker not in self_update:
        raise SystemExit("observation-only WordPress updater boundary missing: " + marker)
for marker in (
    "'automatic_update_enabled' => (bool) $auto_update['effective_enabled']",
    "'current_offer_auto_update_eligible' =>",
    "'filesystem_execution_preflight' => 'deferred_to_wordpress_automatic_updater'",
    "'mad4b_auto_update_mutation_performed' => false",
):
    if marker not in self_update:
        raise SystemExit(f"WordPress auto-update observation invariant missing: {marker}")

# The Plugins screen must look like an ordinary WordPress plugin while
# retaining the governed updater behind the visible actions.
action_link = self_update.split("private static function native_update_action_link", 1)[1].split("private static function native_update_ui_state", 1)[0]
for marker in (
    "Check MAD4B updates",
    "mad4b-runtime-components&tab=maintenance",
):
    if marker not in action_link:
        raise SystemExit(f"native update action-link UX marker missing: {marker}")
for forbidden in ("<form", "mad4b_control_plane_refresh_update"):
    if forbidden in action_link:
        raise SystemExit(f"nested update-check form must stay outside Plugins row: {forbidden}")
for forbidden in (
    "Retry MAD4B update check",
    "Update MAD4B to",
    "MAD4B update blocked by policy",
):
    if forbidden in action_link:
        raise SystemExit(f"internal/custom update state leaked into plugin action row: {forbidden}")

render_row = self_update.split("public static function render_update_row(", 1)[1].split("public static function render_update_row_fallback", 1)[0]
for marker in (
    "if ( 'available' !== $ui['state'] || ! is_array( $manifest ) ) return;",
    "There is a new version of %1$s available. Version %2$s.",
    "Review certified update",
    "mad4b-runtime-components&tab=maintenance",
):
    if marker not in render_row:
        raise SystemExit(f"WordPress-native update row marker missing: {marker}")
for forbidden in ("Update now", "admin-post.php", "mad4b_control_plane_native_update", "<form"):
    if forbidden in render_row:
        raise SystemExit(f"direct install action must not appear in Plugins update row: {forbidden}")
for forbidden in (
    "mad4b_self_update_manifest_not_cached",
    "manifest_unavailable",
    "policy_blocked",
    "Retry update check",
    "$reason",
    "ui['blockers']",
):
    if forbidden in render_row:
        raise SystemExit(f"diagnostic state leaked into Plugins update row: {forbidden}")

notice = self_update.split("public static function native_update_notice()", 1)[1].split("private static function redirect_native_result", 1)[0]
for forbidden in (
    "Reason: %s",
    "Maintenance state: %s",
    "Owner: %s",
    "Fence source: %s",
    "Active fences: %d",
):
    if forbidden in notice:
        raise SystemExit(f"internal update diagnostic leaked into admin notice: {forbidden}")
for marker in (
    "review Update diagnostics in MAD4B Control Plane",
    "Another governed maintenance operation is active",
):
    if marker not in notice:
        raise SystemExit(f"operator-facing update notice marker missing: {marker}")

refresh_handler = self_update.split("public static function handle_refresh_update()", 1)[1].split("public static function handle_native_update()", 1)[0]
if "delete_site_transient( 'update_plugins' )" in refresh_handler:
    raise SystemExit("explicit MAD4B update check must not clear WordPress core plugin-update metadata")

# The wp-admin update affordance must survive basename drift without enrolling
# WordPress core updater transients or bypassing the governed verifier.
for marker in (
    "add_filter( 'plugin_action_links', array( __CLASS__, 'plugin_action_links_fallback' ), 20, 4 )",
    "add_action( 'after_plugin_row', array( __CLASS__, 'render_update_row_fallback' ), 10, 3 )",
    "private static function is_control_plane_plugin_file",
    "realpath( $candidate )",
    "realpath( MAD4B_SCP_FILE )",
    "private static $rendered_update_rows = array();",
    "'ui_hook_mode' => 'exact_hook_plus_realpath_fallback'",
    "'admin_update_capability' => (bool) current_user_can( 'update_plugins' )",
    "private static function wordpress_auto_update_state()",
    "mad4b.wordpress-plugin-auto-update-observation.v1",
    "wp_is_auto_update_enabled_for_type",
    "get_site_option( 'auto_update_plugins', array() )",
    "get_site_transient( 'update_plugins' )",
    "wp_is_auto_update_forced_for_item",
    "'automatic_update_observation' => $auto_update",
    "plugin_auto_update_setting_html",
    "mad4b-auto-update-state",
):
    if marker not in self_update:
        raise SystemExit(f"native update UI fallback invariant missing: {marker}")

# Uploaded archive staging must inherit MAD4B protected-storage policy, never generic web temp fallback.
if "MAD4B_SCP_Policy::prepare_backup_root()" not in self_update:
    raise SystemExit("uploaded archive staging is not rooted in protected MAD4B storage")
if "get_temp_dir()" in self_update:
    raise SystemExit("self-update upload staging must not fall back to generic WordPress temp storage")

# Exact archive verification must happen before either channel mutates installed bytes.
verify = self_update.split("private static function verify_archive(", 1)[1].split("private static function installed_identity(", 1)[0]
for marker in (
    "hash_file( 'sha256', $path )",
    "mad4b-site-control-plane/",
    "MAD4B-BUILD-PROVENANCE.json",
    "source_commit_sha",
    "build_fingerprint",
    "package_manifest_digest",
):
    if marker not in verify:
        raise SystemExit(f"archive verifier invariant missing: {marker}")

# Common rollback/readback semantics must be used by the managed upload path.
managed_apply = self_update.split("private static function apply_verified_archive(", 1)[1].split("private static function fetch_manifest(", 1)[0]
for marker in ("backup_current()", "verify_installed_identity", "rollback(", "restore_activation_state"):
    if marker not in managed_apply:
        raise SystemExit(f"managed upload rollback/readback invariant missing: {marker}")
for marker in (
    "catch ( Throwable $throwable )",
    "mad4b_self_update_install_exception",
    "self::rollback( $backup, $before, $runtime_php_files )",
):
    if marker not in managed_apply:
        raise SystemExit(f"managed apply exception/rollback safety invariant missing: {marker}")

for marker in (
    "$lease_owner = 'self_update_replacement';",
    "MAD4B_SCP_Runtime_Maintenance_Lease::acquire( $lease_owner )",
    "MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $lease_token, $lease_owner )",
    "$upgrader->maintenance_mode( true );",
    "$upgrader->maintenance_mode( false );",
    "$core_maintenance_open = true;",
    "MAD4B_SCP_Runtime_Maintenance_Lease::release( $lease_token, $lease_owner );",
    "'core_maintenance_window_used' => true",
    "'pre_replacement_runtime_lease' => true",
):
    if marker not in managed_apply:
        raise SystemExit(f"self-update replacement-fence invariant missing: {marker}")
if not (
    managed_apply.index("MAD4B_SCP_Runtime_Maintenance_Lease::acquire( $lease_owner )")
    < managed_apply.index("self::backup_current()")
    < managed_apply.index("$core_maintenance_open = true;")
    < managed_apply.index("$upgrader->maintenance_mode( true );")
    < managed_apply.index("$upgrader->install(")
    < managed_apply.index("MAD4B_SCP_Runtime_Convergence::mark_post_update_pending")
):
    raise SystemExit("self-update replacement window is not continuously fenced")
try_index = managed_apply.find("try {")
catch_index = managed_apply.find("catch ( Throwable $throwable )")
finally_index = managed_apply.find("finally {")
clear_index = managed_apply.find("self::$managed_apply = false;", finally_index)
if min(try_index, catch_index, finally_index, clear_index) < 0 or not (try_index < catch_index < finally_index < clear_index):
    raise SystemExit("managed apply flag must clear even if Plugin_Upgrader throws")
rollback_body = self_update.split("private static function rollback(", 1)[1].split("private static function activation_state()", 1)[0]
copy_index = rollback_body.find("copy_dir( $backup['backup_path'], $root )")
invalidate_index = rollback_body.find("self::invalidate_runtime_caches( $runtime_php_files );")
restore_index = rollback_body.find("self::restore_activation_state( $before )")
if min(copy_index, invalidate_index, restore_index) < 0 or not (copy_index < invalidate_index < restore_index):
    raise SystemExit("rollback must invalidate restored runtime paths before reactivation")

# A verified replacement is not successful until the durable post-update
# convergence checkpoint is established. Failure must rollback before any success audit.
managed_apply = self_update.split("private static function apply_verified_archive(", 1)[1].split("private static function download_governed_release_to_protected_storage", 1)[0]
mark_index = managed_apply.find("MAD4B_SCP_Runtime_Convergence::mark_post_update_pending")
checkpoint_fail_index = managed_apply.find("'checkpoint_persist_failed' === $convergence_state")
rollback_index = managed_apply.find("$rollback = self::rollback( $backup, $before", checkpoint_fail_index)
success_audit_index = managed_apply.find("self::audit( $channel, $target, true", checkpoint_fail_index)
if min(mark_index, checkpoint_fail_index, rollback_index, success_audit_index) < 0 or not (mark_index < checkpoint_fail_index <= rollback_index < success_audit_index):
    raise SystemExit("post-update convergence checkpoint failure must rollback before success audit")
for marker in (
    "'failure_phase' => 'post_update_convergence_checkpoint'",
    "'failure_code' => 'mad4b_self_update_convergence_checkpoint_persist_failed'",
    "mad4b_self_update_convergence_checkpoint_persist_failed",
    "'rollback_ok' => ! is_wp_error( $rollback )",
):
    if marker not in managed_apply:
        raise SystemExit(f"post-update convergence rollback invariant missing: {marker}")

# A successful disk replacement is still not a committed governed update until
# the mandatory success audit is appended. Audit failure must rollback and
# quarantine continuation/convergence rather than returning readback_verified.
for marker in (
    "$success_audit = self::audit( $channel, $target, true",
    "if ( is_wp_error( $success_audit ) )",
    "$rollback = self::rollback( $backup, $before, $runtime_php_files );",
    "MAD4B_SCP_Post_Update_Continuation::cancel( 'self_update_success_audit_failed'",
    "MAD4B_SCP_Runtime_Convergence::block_post_update( 'self_update_success_audit_failed'",
    "mad4b_self_update_success_audit_failed",
    "'convergence_quarantined' => ! is_wp_error( $convergence_block )",
    "return MAD4B_SCP_Audit::record( 'mad4b/control-plane-self-update'",
):
    if marker not in managed_apply and marker not in self_update:
        raise SystemExit(f"mandatory self-update audit invariant missing: {marker}")
success_audit = managed_apply.find("$success_audit = self::audit( $channel, $target, true")
success_audit_fail = managed_apply.find("if ( is_wp_error( $success_audit ) )", success_audit)
final_success = managed_apply.find("'readback_verified' => true", success_audit)
if min(success_audit, success_audit_fail, final_success) < 0 or not (success_audit < success_audit_fail < final_success):
    raise SystemExit("self-update final success can be published before mandatory success-audit result is handled")

# Same-request replacement must verify the new on-disk plugin header and canonical
# control_plane_version, never the stale MAD4B_SCP_VERSION loaded before replacement.
if "get_file_data( $path, array( 'Version' => 'Version' ), 'plugin' )" not in self_update:
    raise SystemExit("self-update readback does not read the installed plugin header from disk")
if "isset( $provenance['control_plane_version'] )" not in self_update:
    raise SystemExit("self-update readback is not bound to canonical provenance control_plane_version")
if "if ( ! empty( $row['version'] ) ) $identity['version']" in self_update:
    raise SystemExit("legacy provenance version override can reintroduce stale same-request readback")
for marker in (
    "define( 'MAD4B_SCP_VERSION', '0.4.0-rc.63' )",
    "* Version: 0.4.0-rc.64",
    "'control_plane_version' => '0.4.0-rc.64'",
    "mad4b_self_update_installed_provenance_version_mismatch",
):
    if marker not in readback_runtime:
        raise SystemExit(f"same-request self-update runtime regression fixture missing: {marker}")
for php_fixture in (
    "self-update-readback-runtime.php",
    "self-update-auto-update-state-runtime.php",
    "self-update-pointer-runtime.php",
    "self-update-candidate-drift-bootstrap-runtime.php",
):
    run_php_fixture(php_fixture)

# Read-side plans remain directly projectable where operator action needs them.
# Broad update status remains in the governed read/logical catalog so composite
# ChatGPT diagnostics stay single-path and bounded.
for marker in (
    "'mad4b/control-plane-update-status'",
    "'mad4b/control-plane-upload-plan'",
):
    if marker not in servers:
        raise SystemExit(f"self-update read projection invariant missing: {marker}")
if servers.count("'mad4b/control-plane-update-status'") != 1:
    raise SystemExit("Control Plane update status must remain read/logical-discovery-only rather than direct ChatGPT status fan-out")
if "self::core_tools( 'mad4b-read' )" not in servers or "public static function chatgpt_full_catalog_candidates()" not in servers:
    raise SystemExit("Control Plane update status lost governed ChatGPT logical discovery path")
read_catalog = servers.split("'mad4b-read' => array_merge( array(", 1)[1].split("), $governed_status", 1)[0]
direct_read_allowlist = servers.split("public static function chatgpt_direct_read_transport_tools()", 1)[1].split("public static function chatgpt_dispatch_transport_tools()", 1)[0]
for direct_plan in (
    "'mad4b/control-plane-upload-plan'",
    "'mad4b/control-plane-native-plan'",
):
    if direct_plan not in read_catalog:
        raise SystemExit(f"Control Plane plan missing from normal read catalog: {direct_plan}")
    if direct_plan not in direct_read_allowlist:
        raise SystemExit(f"Control Plane plan missing from reviewed direct ChatGPT allowlist: {direct_plan}")

# Exact governed-write execution must be converged into the canonical Staging NHI inventory.
if "'mad4b/control-plane-upload-apply' => 'core'" not in grants:
    raise SystemExit("Control Plane upload apply is not eligible for exact Staging NHI grant reconciliation")
if "'mad4b/control-plane-native-apply' => 'core'" not in grants:
    raise SystemExit("Control Plane native apply is not eligible for exact Staging NHI grant reconciliation")

# Ability must be present on the normal governed write projection.
for marker in (
    "'mad4b/control-plane-upload-apply'",
    "'mad4b/control-plane-native-apply'",
    "'mad4b/plugin-package-apply'",
):
    if marker not in servers:
        raise SystemExit(f"self-update write projection invariant missing: {marker}")
if servers.count("'mad4b/control-plane-native-apply'") != 2:
    raise SystemExit("Control Plane native apply projection must be exactly admin + governed write candidate")
if impact.count("'mad4b/control-plane-native-apply'") < 2:
    raise SystemExit("Control Plane native apply must be classified as certified-package and high-impact")

# Bootstrap must load and boot the coordinator.
for marker in (
    "class-mad4b-scp-self-update.php",
    "MAD4B_SCP_Self_Update::boot();",
):
    if marker not in bootstrap:
        raise SystemExit(f"self-update bootstrap invariant missing: {marker}")

channels = handoff.get("self_update", {}).get("channels", {})
if handoff.get("self_update", {}).get("purpose") != "permanent_multi_channel_control_plane_updates_after_first_bootstrap":
    raise SystemExit("deployment handoff still describes the obsolete dual-channel self-update model")
for channel in ("wordpress_native_update", "governed_file_upload", "governed_native_release_pull"):
    if channel not in channels:
        raise SystemExit(f"deployment handoff self-update channel missing: {channel}")
native_handoff = channels["governed_native_release_pull"]
for key, expected in {
    "ability_plan": "mad4b/control-plane-native-plan",
    "ability_apply": "mad4b/control-plane-native-apply",
    "caller_supplied_url_allowed": False,
    "caller_supplied_path_allowed": False,
    "caller_package_bytes_allowed": False,
    "target_derived_from_release_manifest": True,
    "staging_only": False,
    "exact_plan_required": True,
    "exact_one_time_approval_required": True,
    "exact_archive_sha256_required": True,
    "embedded_build_provenance_required": True,
    "backup_before_replace": True,
    "readback_required": True,
    "rollback_on_failed_readback": True,
    "release_verdict_required": True,
    "production_allowed": True,
    "authority_policy": "exact_enrolled_managed_write_site_plus_original_signed_release_approval",
}.items():
    if native_handoff.get(key) != expected:
        raise SystemExit(f"deployment handoff governed native pull invariant mismatch: {key}")
# Production may use the very same root-trusted signed native Release channel,
# never a second unreviewed path. Unsigned/caller-supplied and ungated writes
# remain forbidden on both environments, including for generic uploads.
for blocker in (
    "production_without_signed_release_and_original_write_authority",
    "production_unpromoted_candidate_from_generic_upload",
    "arbitrary_remote_url",
    "arbitrary_filesystem_path",
    "automatic_background_self_update",
    "bypass_exact_approval",
):
    if handoff.get("self_update", {}).get("forbidden", {}).get(blocker) is not True:
        raise SystemExit(f"deployment handoff must forbid unsafe native release: {blocker}")

# Repository-root publishing is deliberately governed in a separate root-governance PR.
# This plugin contract only trusts the fixed repository-owned Release manifest.
for marker in (
    "const RELEASE_TAG           = 'mad4b-site-control-plane-update-channel';",
    "const POINTER_CONTRACT      = 'mad4b.control-plane-update-pointer.v1';",
    "const POINTER_URL           = 'https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/mad4b-site-control-plane-update-pointer.json';",
    "const MANIFEST_URL          = 'https://github.com/mad4bdigital-ai/WordPress/releases/download/mad4b-site-control-plane-update-channel/mad4b-site-control-plane-update.json';",
    "self::fetch_pointer( $force )",
    "self::immutable_manifest_url( $pointer )",
    "hash( 'sha256', $fetched['body'] )",
    "self::validate_pointer_manifest_binding( $pointer, $manifest )",
    "self::manifest_transient_key( $pointer['source_commit_sha'] )",
    "pointer_legacy_fallback_allowed",
    "'release_verdict_success'",
    "'release_channel_bound' => true",
):
    if marker not in self_update:
        raise SystemExit(f"fixed governed release-channel invariant missing: {marker}")

print("mad4b.control-plane-self-update.v1 multi-channel contract: PASS")

# Ordinary plugins.php rendering must be cache-only. Remote GitHub manifest
# fetches are allowed only on explicit refresh/update/status flows.
action_link_body = self_update.split("private static function native_update_action_link( array $links )", 1)[1].split("private static function native_update_ui_state", 1)[0]
assert "self::fetch_manifest(" not in action_link_body
for marker in (
    "Check MAD4B updates",
    "mad4b-runtime-components&tab=maintenance",
):
    assert marker in action_link_body, f"WordPress-native update check navigation missing: {marker}"
for forbidden in ("<form", "admin-post.php", "mad4b_control_plane_refresh_update"):
    assert forbidden not in action_link_body, f"Plugins action link must not submit a nested POST: {forbidden}"
for forbidden in (
    "Retry MAD4B update check",
    "Update MAD4B to",
    "MAD4B update blocked by policy",
):
    assert forbidden not in action_link_body, f"internal update state leaked into plugin action row: {forbidden}"

render_body = self_update.split("public static function render_update_row(", 1)[1].split("public static function render_update_row_fallback", 1)[0]
assert "self::cached_manifest()" in render_body
assert "self::fetch_manifest(" not in render_body
for marker in (
    "if ( 'available' !== $ui['state'] || ! is_array( $manifest ) ) return;",
    "$manifest['display_version']",
    "There is a new version of %1$s available. Version %2$s.",
    "Review certified update",
    "mad4b-runtime-components&tab=maintenance",
):
    assert marker in render_body, f"WordPress-native update row invariant missing: {marker}"
for forbidden in ("Update now", "admin-post.php", "mad4b_control_plane_native_update", "<form"):
    assert forbidden not in render_body, f"direct install action leaked into Plugins row: {forbidden}"
for forbidden in (
    "mad4b_self_update_manifest_not_cached",
    "manifest_unavailable",
    "policy_blocked",
    "Retry update check",
    "A governed MAD4B build update is available",
):
    assert forbidden not in render_body, f"diagnostic/custom update state leaked into Plugins row: {forbidden}"

refresh_body = self_update.split("public static function handle_refresh_update()", 1)[1].split("public static function handle_native_update()", 1)[0]
assert "self::fetch_manifest( true )" in refresh_body
assert "self::redirect_native_result( 'manifest_error'" in refresh_body

managed_apply = self_update.split("private static function apply_verified_archive(", 1)[1].split("private static function download_governed_release_to_protected_storage", 1)[0]
assert "delete_transient( self::MANIFEST_TRANSIENT )" not in managed_apply

# Session-safe/runtime projections must have a public cache-only status path that
# can never initiate outbound release-channel I/O.
assert "public static function cached_status( $input = array() )" in self_update
cached_status = self_update.split("public static function cached_status( $input = array() )", 1)[1].split("public static function upload_plan", 1)[0]
assert "self::cached_manifest()" in cached_status
assert "'outbound_network_performed' => false" in cached_status
assert "self::fetch_manifest(" not in cached_status
assert "wp_safe_remote_get(" not in cached_status

status_body = self_update.split("public static function status( $input = array() )", 1)[1].split("public static function cached_status", 1)[0]
for marker in (
    "'manual_only_scope' => 'mad4b_governed_native_action'",
    "'governed_action_manual_only' => true",
    "'wordpress_core_auto_update_observed' => (bool) $auto_update['effective_enabled']",
    "'wordpress_core_auto_update_governed' => false",
):
    assert marker in status_body, f"governed/core auto-update distinction missing from live status: {marker}"
    assert marker in cached_status, f"governed/core auto-update distinction missing from cached status: {marker}"

# MAD4B auto-update observation must render in WordPress' native Auto-updates
# column, not as a plugin action-link that visually diverges from core plugins.
if "add_filter( 'plugin_auto_update_setting_html', array( __CLASS__, 'plugin_auto_update_setting_html' ), 20, 3 )" not in self_update:
    raise SystemExit("native WordPress auto-update column integration missing")
if "$links['mad4b_auto_update_state']" in self_update:
    raise SystemExit("MAD4B auto-update state must not render in plugin action links")
column_body = self_update.split("public static function plugin_auto_update_setting_html(", 1)[1].split("public static function plugin_action_links(", 1)[0]
for marker in (
    "self::is_control_plane_plugin_file( $plugin_file )",
    "self::wordpress_auto_update_state()",
    "mad4b-auto-update-state",
    "WordPress auto-update selected · governed update remains manual",
    "Governed updates only · automatic update disabled",
):
    if marker not in column_body:
        raise SystemExit(f"native auto-update column invariant missing: {marker}")

# Pointer-first consumer must fail closed on pointer integrity/binding errors and
# may use the legacy stable manifest only when the pointer cannot be reached.
fetch_manifest_body = self_update.split("private static function fetch_manifest( $force = false )", 1)[1].split("private static function clear_manifest_cache()", 1)[0]
assert fetch_manifest_body.index("self::fetch_pointer( $force )") < fetch_manifest_body.index("self::immutable_manifest_url( $pointer )")
assert "self::pointer_legacy_fallback_allowed( $pointer )" in fetch_manifest_body
assert "mad4b_self_update_manifest_digest_mismatch" in fetch_manifest_body
assert "set_transient(\n\t\t\tself::manifest_transient_key( $pointer['source_commit_sha'] )" in fetch_manifest_body
pointer_fallback = self_update.split("private static function pointer_legacy_fallback_allowed", 1)[1].split("private static function fetch_legacy_manifest", 1)[0]
assert "mad4b_self_update_pointer_fetch_failed" in pointer_fallback
assert "mad4b_self_update_pointer_http_error" in pointer_fallback
for forbidden in ("pointer_contract_mismatch", "pointer_digest_invalid", "pointer_asset_invalid", "pointer_trust_invalid"):
    assert forbidden not in pointer_fallback

# Keep post-update bottleneck regressions inside the plugin-owned contract
# boundary. This contract is already release-critical in both Site Control Plane
# and Control Plane Package workflows, so no repository-root workflow widening
# is required to gate these concurrency/restart invariants.
for command in (
    ["python3", str(root / "tests" / "post-update-bottleneck-hardening-contract.py")],
    ["python3", str(root / "tests" / "schema-lifecycle-same-version-contract.py")],
):
    subprocess.run(command, check=True)
for php_fixture in (
    "runtime-restart-barrier-runtime.php",
    "runtime-maintenance-lease-runtime.php",
):
    run_php_fixture(php_fixture)

print("mad4b.control-plane-self-update post-update bottleneck regressions: PASS")


# Runtime self-update admission hardening regression.
semantic_contracts = json.loads((root / "config" / "semantic-content-field-contracts.json").read_text(encoding="utf-8"))
semantic_abilities = semantic_contracts.get("abilities") or {}
expected_operational_contracts = {
    "mad4b/control-plane-native-apply": {"reason", "expected_plan_sha256"},
    "mad4b/control-plane-upload-apply": {
        "version", "source_commit_sha", "archive_sha256", "build_fingerprint",
        "package_manifest_digest", "size_bytes", "reason", "expected_plan_sha256", "package_base64",
    },
    "mad4b/control-plane-bootstrap-apply": {"reason", "expected_plan_sha256", "confirmation"},
    "mad4b/runtime-release-set-apply": {"reason", "expected_plan_sha256", "confirmation"},
    "mad4b/runtime-release-set-bootstrap-apply": {"reason", "expected_plan_sha256", "confirmation"},
}
for ability_name, expected_paths in expected_operational_contracts.items():
    row = semantic_abilities.get(ability_name) or {}
    if row.get("mode") != "exact_paths" or row.get("provider") != "core":
        raise SystemExit(f"self-update semantic contract missing exact core classification: {ability_name}")
    if row.get("brand_paths") not in ([], None):
        raise SystemExit(f"self-update operational ability unexpectedly carries brand paths: {ability_name}")
    operational_paths = set(row.get("operational_paths") or [])
    if not expected_paths.issubset(operational_paths):
        raise SystemExit(
            f"self-update operational semantic paths incomplete: {ability_name} "
            f"missing={sorted(expected_paths - operational_paths)}"
        )

admin_start = servers.find("'mad4b-admin' => array(")
admin_end = servers.find("'mad4b-developer' =>", admin_start)
if admin_start < 0 or admin_end < 0 or "'mad4b/runtime-release-set-apply'" not in servers[admin_start:admin_end]:
    raise SystemExit("runtime release-set normal apply is not mounted on mad4b-admin")
write_candidates_start = servers.find("private static function core_write_candidates()")
write_candidates_end = servers.find("private static function registered_adapter_write_candidates()", write_candidates_start)
if write_candidates_start < 0 or write_candidates_end < 0 or "'mad4b/runtime-release-set-apply'" not in servers[write_candidates_start:write_candidates_end]:
    raise SystemExit("runtime release-set normal apply is missing from governed write candidates")
if "current_execution_readiness()" not in self_update or "current governed write authority is ready" not in self_update:
    raise SystemExit("wp-admin update notice does not re-check current write-authority truth before stale remediation guidance")

# Native admin identity follows the request to the actual replacement boundary.
assert "$bootstrap_mode,\n\t\t\t$native_user_id" in local_handler
assert managed_apply.count("self::replacement_principal_admission( $channel, $native_user_id )") == 2
assert managed_apply.rfind("self::replacement_principal_admission( $channel, $native_user_id )") < managed_apply.index("$upgrader->install(")
assert "self::replacement_source_admission( $target, $channel )" in managed_apply
assert managed_apply.index("self::replacement_source_admission( $target, $channel )") < managed_apply.index("$upgrader->install(")
source_gate_start = self_update.index("private static function replacement_source_admission(")
source_gate_end = self_update.index("private static function apply_verified_archive(", source_gate_start)
assert "MAD4B_Release_Source_Admission::require_for_release" in self_update[source_gate_start:source_gate_end]
assert "true !== $proof" in self_update[source_gate_start:source_gate_end]
assert managed_apply.index("self::replacement_archive_binding( $path, $target, $verified_archive )") < managed_apply.index("$upgrader->install(")
