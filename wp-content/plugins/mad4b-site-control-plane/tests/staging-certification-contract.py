#!/usr/bin/env python3
from pathlib import Path
import json
import re
import runpy

ROOT = Path(__file__).resolve().parents[1]
main = (ROOT / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
observer = (ROOT / "includes/class-mad4b-scp-live-acceptance-observer.php").read_text(encoding="utf-8")
authority = (ROOT / "includes/class-mad4b-scp-staging-write-authority.php").read_text(encoding="utf-8")
cert = (ROOT / "includes/class-mad4b-scp-staging-certification.php").read_text(encoding="utf-8")
plugin_runtime = (ROOT / "includes/class-mad4b-scp-plugin.php").read_text(encoding="utf-8")
rest_compat = (ROOT / "includes/class-mad4b-scp-rest-compatibility.php").read_text(encoding="utf-8")
rollback = json.loads((ROOT / "MAD4B-ROLLBACK-CANDIDATE.json").read_text(encoding="utf-8"))
certified_providers = json.loads((ROOT / "config/certified-providers.json").read_text(encoding="utf-8"))
runtime_build = (ROOT / "MAD4B-RUNTIME-BUILD.txt").read_text(encoding="utf-8")
runtime_release_match = re.search(r"^release=((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))$", runtime_build, re.M)
if not runtime_release_match:
    raise SystemExit("runtime build release is missing or malformed")
runtime_release = runtime_release_match.group(1)

def require(text, marker, label):
    if marker not in text:
        raise SystemExit(f"missing {label}: {marker}")

require(main, f"Version: {runtime_release}", "plugin header matches runtime build release")
require(main, f"define( 'MAD4B_SCP_VERSION', '{runtime_release}' );", "runtime constant matches runtime build release")
if not re.fullmatch(r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)", runtime_release):
    raise SystemExit(f"unexpected release-candidate version format: {runtime_release!r}")
require(main, "class-mad4b-scp-staging-certification.php", "staging certification include")
require(main, "MAD4B_SCP_Staging_Certification::boot();", "staging certification boot")

# REST compatibility scope must be initialized before protocol/passive fast
# returns. Otherwise the read ability can report mcp_recovery_scope_evaluated
# as false even though structural local isolation is ready.
plugin_boot = plugin_runtime.split("public static function boot()", 1)[1].split("private static function boot_admin_navigation", 1)[0]
zero_touch = plugin_boot.index("MAD4B_SCP_Provider_Diagnostic_Policy::current_request_is_zero_touch_surface()")
zero_touch_return = plugin_boot.index(") return;", zero_touch)
rest_scope_boot = plugin_boot.index("MAD4B_SCP_REST_Compatibility::boot();")
protocol_fast_return = plugin_boot.index("if ( $protocol_hotpath || $passive_admin_hotpath )")
if not (zero_touch_return < rest_scope_boot < protocol_fast_return):
    raise SystemExit("REST compatibility scope must run after zero-touch denial and before protocol/passive fast return")
if plugin_boot.count("MAD4B_SCP_REST_Compatibility::boot();") != 1:
    raise SystemExit("REST compatibility scope boot must have one canonical placement in plugin boot")
rest_boot = rest_compat.split("public static function boot()", 1)[1].split("private static function scope_mcp_recovery_to_current_http_request", 1)[0]
require(rest_boot, "self::scope_mcp_recovery_to_current_http_request();", "REST recovery scope evaluation")
rest_scope = rest_compat.split("private static function scope_mcp_recovery_to_current_http_request()", 1)[1].split("private static function current_http_request_targets_mad4b_mcp", 1)[0]
require(rest_scope, "if ( self::$mcp_recovery_request ) return;", "MAD4B MCP route no-removal fast path")
require(rest_compat, "'mcp_recovery_scope_evaluated' => self::$mcp_recovery_scope_evaluated", "REST scope readiness evidence")

# Aggregate live acceptance must use the same direct live authority truth as
# mad4b/write-authority-status instead of a stale cached projection.
live_body = observer.split("public static function live_acceptance_status", 1)[1]
require(live_body, "MAD4B_SCP_Live_Truth::current_authority_status()", "live authority source")
require(live_body, "'write_authority' => self::gate", "write authority gate")

# Performance is no longer baseline-only: it evaluates explicit bounded budgets.
perf = observer.split("public static function frontend_performance_status", 1)[1].split("public static function build_provenance_status", 1)[0]
for marker in [
    "mad4b.frontend-performance-evidence.v3",
    "'baseline_only' => false",
    "'budget_evaluated' => $minimum_samples_met",
    "'budget_pass' => $budget_pass",
    "'evaluation_window' => array(",
    "'server_elapsed_strategy' => 'median'",
    "'db_queries_strategy' => 'max'",
    "'peak_memory_strategy' => 'max'",
    "'insufficient_frontend_samples'",
    "'server_elapsed_ms_max'",
    "'db_queries_max'",
    "'peak_memory_bytes_max'",
    "performance_budget_exceeded",
]:
    require(perf, marker, "performance budget invariant")

# Grant drift is inspectable before any operator-authorized reconciliation.
plan = authority.split("public static function reconciliation_plan", 1)[1].split("public static function reconcile", 1)[0]
for marker in [
    "mad4b.governed-write-authority-reconciliation-plan.v2",
    "'read_only' => true",
    "'mutation_performed' => false",
    "'exact_grants_missing_count'",
    "'stale_allow_grants_count'",
    "'duplicate_exact_allow_grants_count'",
    "'current_agent_wildcard_grants'",
    "'global_registry_wildcard_grants'",
    "'grant_lookup_strategy' => 'bulk_agent_grant_snapshot'",
    "'persisted_ready'",
    "'effective_ready'",
    "'write_inventory_fingerprint'",
    "'grant_rows_fingerprint'",
    "'apply_requires_explicit_operator_action' => true",
]:
    require(plan, marker, "read-only reconciliation plan")
for forbidden in [
    "grant_ability(",
    "revoke_allow_grant_by_id(",
    "update_option(",
    "bind_subject(",
    "set_subject_status(",
]:
    if forbidden in plan:
        raise SystemExit(f"reconciliation plan may not mutate authority: {forbidden}")

require(authority, "'mad4b/write-authority-reconciliation-plan'", "reconciliation-plan ability")
require(authority, "'annotations' => array( 'readonly' => true", "read-only ability annotation")

# Unified staging status is observation-only and may never execute remediation.
for marker in [
    "mad4b.staging-certification-status.v1",
    "mad4b.staging-convergence-plan.v1",
    "'mad4b/staging-convergence-plan'",
    "public static function convergence_plan( $input = array() )",
    "'external_mcp_handshake_refresh'",
    "'brand_core_convergence'",
    "'write_authority_reconcile'",
    "'candidate_binding_only'",
    "'mad4b/staging-write-candidate-binding-plan'",
    "'expected_missing_transport_abilities'",
    "$requires_grant_reconcile",
    "'google_drive_reconnect'",
    "'external_oauth_reauthorization'",

    "'browser_acceptance'",
    "'frontend_performance_sampling'",
    "'provider_capability_review'",
    "'provider_mapping_review'",
    "'provider_actions_overflow_review'",
    "'automate_evidence_and_planning_never_self_certify_or_auto_approve_authority'",
    "complete_convergence_coverage",
    "mad4b.staging-gate-action-coverage.v1",
    "'gate_action_coverage'",
    "'plan_integrity_blockers'",
    "'external_execution_requires_independent_preflight' => true",
    "'autonomous_mutation_authorized' => false",
    "'dispatch_allowed' => false",
    "'plan_binding' => $plan_binding",
    "'revalidate_before_any_effect' => true",
    "'signed_replay_safe_receipt'",
    "'missing_action_dependency:'",
    "'review_gate_'",
    "$row['external_preflight_required'] = true;", 
    "ksort( $by_id, SORT_STRING )",
    "'deployment_site_identity'",
    "public static function deployment_host_binding_evidence( array $profile )",
    "'deployment_host_binding'",
    "'deployment_binding_configured'",
    "'same_origin_clone_protection'",
    "'deployment_binding_match'",
    "public static function developer_host_execution_gate( array $host )",
    "'developer_host_execution'",
    "'developer_host_isolation_preflight' => array( 'developer_host_execution' )",
    "'deployment_identity_review' => array( 'deployment_host_binding' )",
    "'release_acceptance' => array( 'deployment_host_binding'",
    "'developer_host_isolation_not_verified'",
    "'developer_host_execution' => 'mad4b/full-staging-authority-status'",
    "'readback_ability' => 'mad4b/full-staging-authority-status'",

    "public static function convergence_site_identity()",
    "MAD4B_SCP_Site_Profile::site_uuid()",
    "MAD4B_SCP_Site_Profile::profile_digest()",
    "MAD4B_SCP_Site_Profile::nonproduction_governed()",
    "'GOVERNED_SITE_IDENTITY_UNAVAILABLE'",
    "'nonproduction_site_ready' => $site_profile['ready']",
    "'runtime_identity_changed_during_plan'",
    "public static function convergence_manifest_file_sha256()",
    "hash_file( 'sha256', $path )",
    "hash_equals( $manifest_at_start, $manifest_at_end )",
    "MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status()",
    "'generated_action_identity_collision:'",
    "'expanded_action_registry_limit_exceeded'",
    "$row['external_execution_authority_granted'] = false",
    "'authoritative_context_content_included' => false",
    "'include_authoritative_content' => false",
    "public static function observe_convergence_ability_registration(",
    "$action['registration_is_not_execution_permission'] = true;", 
    "'unregistered_executor_writes_denied' => true",
    "'mad4b/staging-convergence-verify'",
    "public static function convergence_verify( $input = array() )",
    "public static function compare_convergence_plan(",
    "'REPLAN_REQUIRED'",
    "'CURRENT_STAGING_GATES_READY'",
    "'full_release_certified' => false",
    "'verification_ability' => 'mad4b/staging-convergence-verify'",
    "'verification_requires_exact_source_and_plan' => true",
    "'include_live_acceptance' => array( 'type' => 'boolean', 'default' => false )",
    "merge_live_acceptance_gates",
    "MAD4B_SCP_Live_Acceptance_Observer::live_acceptance_status( array() )",
    "'live_acceptance_registry_unbounded_or_invalid'",
    "'live_acceptance_gate_snapshot_missing'",
    "'revalidate_before_any_effect' => true",
    "'independent_governed_preflight_required' => true",
    "'gate_registry_limit_exceeded'",
    "'action_registry_limit_exceeded'",

    "'read_only' => true",
    "'mutation_performed' => false",
    "'production_mutation_performed' => false",
    "'seo_publication_authorized' => false",
    "'production_activation_authorized' => false",
    "'managed_google_broker'",
    "'external_skill_snapshot'",
    "'write_authority'",
    "'browser_runtime'",
    "'performance_budget'",
    "'admin_query_performance'",
    "'query_monitor_db_attribution'",
    "'admin_query_performance_status'",
    "'query_monitor_db_attribution_status'",
    "'oauth_live_authority_projection'",
    "'rollback_candidate'",
    "'wp_import_export_exact_artifact'",
    "'compact' => array( 'type' => 'boolean', 'default' => false )",
    "'payload_profile' => 'compact'",
    "private static function safe_read( $name, $callback )",
    "private static function compact_gate( array $gate )",
    "'connector_error'",
    "'connector_read_failed:'",
    "'certification_blockers'",
    "! $ready && empty( $blockers )",
    "$state_blocker = sanitize_key( (string) $evidence['state'] )",

]:
    require(cert, marker, "staging certification invariant")
for marker in [
    "MAD4B_SCP_Admin_Query_Performance::status()",
    "MAD4B_SCP_Query_Monitor_Evidence_Bridge::db_attribution_status()",
    "MAD4B_SCP_Local_OAuth_Server::consent_grant_projection()",
    "mad4b.oauth-consent-grant-projection.v3",
    "'oauth_scope_changed'",
    "'write_authority_granted_by_consent'",
    "'projection_consistent'",
    "'caller_component_trace_expected'",
]:
    require(cert, marker, "Staging query-performance/attribution evidence")

for forbidden in [
    "::reconcile(",
    "::review_asset(",
    "::set_auth_mode(",
    "::save_credentials(",
    "::disconnect(",
    "::bind_candidate_identity(",
]:
    if forbidden in cert:
        raise SystemExit(f"staging certification must remain observation-only: {forbidden}")


# Managed Google is an optional auth mode, not a universal Staging requirement.
# Dedicated/custom connections must not be blocked merely because the managed
# broker is intentionally unconfigured.
for marker in [
    "MAD4B_SCP_Google_Drive_Context::auth_mode_status()",
    "private static function managed_google_gate_evidence",
    "'managed_google' === $mode",
    "$non_managed_ready = in_array( $mode, array( 'dedicated_google', 'custom_credentials' ), true )",
    "$mode_known = $applicable || $non_managed_ready",
    "google_auth_mode_unresolved",
    "'selected_auth_mode' => $mode",
    "'applicable' => $applicable",
    "'managed_broker_status' => $managed",
    "'authorizing' => false",
    "'mutation_performed' => false",
    "'managed_google_broker_status' => $managed",
]:
    require(cert, marker, "mode-aware Managed Google certification")

for marker in [
    "mad4b.wp-import-export-exact-remediation.v1",
    "config/certified-providers.json",
    "expected_import",
    "archive_sha256",
    "install_exact_repository_import_artifact",
    "'automatic_install_performed' => false",
    "'production_mutation_performed' => false",
]:
    require(cert, marker, "WP Import/Export remediation invariant")

wp_import = certified_providers["providers"]["wp-import-export"]["components"]["import"]
if wp_import["version"] != "5.0.8":
    raise SystemExit("WP All Import certified version drifted")
if wp_import["archive"] != "wp-all-import-pro.zip":
    raise SystemExit("WP All Import certified archive drifted")
if wp_import["archive_sha256"] != "eca6af2f5ecaa4119d051a0108045f61543d966e4765cfd219e49a60a7a50de3":
    raise SystemExit("WP All Import certified archive SHA-256 drifted")

# Brand Core coverage must reuse the canonical Context Authority implementation.
# Staging Certification may project blockers/pending review, but must not maintain
# a second eligibility definition that can drift from review-hash/freshness/conflict semantics.
brand_core = cert.split("private static function brand_core_context_coverage", 1)[1].split("private static function", 1)[0]
for marker in [
    "mad4b.brand-core-context-coverage.v1",
    "MAD4B_SCP_Context_Authority::brand_core_coverage()",
    "required_context_set_missing:",
    "required_context_set_conflicting:",
    "'canonical_coverage_source'",
    "MAD4B_SCP_Context_Authority::brand_core_coverage",
]:
    require(brand_core, marker, "canonical Brand Core coverage invariant")
for forbidden in [
    "'approved' ===",
    "'brand_authority' ===",
    "'governed' ===",
    "reviewed_content_hash",
    "content_complete",
]:
    if forbidden in brand_core:
        raise SystemExit(f"Staging Certification reimplemented Brand Core eligibility: {forbidden}")

require(cert, "'client_snapshot_token'", "external evidence boundary")

require(cert, "'rollback_artifact_sha256'", "external evidence boundary")

require(cert, "'artifact_retention_verified'", "external evidence boundary")

require(cert, "'external_facts_self_certified' => false", "external evidence boundary")

require(cert, "candidate_identity_ready'] ) && ! empty( $rollback['artifact_retention_verified", "rollback gate requires retained artifact evidence")

# Browser view may reduce existing/fresh evidence but cannot create an executor
# or claim browser parity by itself.
require(cert, "browser_runtime_not_observed", "browser observation gap")
if "browser_runtime_parity_verified' => true" in cert:
    raise SystemExit("staging certification may not self-assert browser parity")

expected_rollback = {
    "contract": "mad4b.rollback-candidate.v1",
    "source_commit_sha": "a56b66120df2493bbd2a5b70e90b74082b495131",
    "control_plane_version": "0.4.0-rc.49",
    "build_fingerprint": "1ea103f87c49e213d98bac3d287a1eddf78a2b90f26ab68cb9a5d270d2989a5c",
    "package_manifest_digest": "100ea4a9d0bcbf18d99c99be6d746689dd1c9e8d90e25f80de931a7824a78358",
    "artifact_sha256": "3140cc6770b9decf0d5741b7a8b53cc319926f16384184f8261a479add3c889e",
    "artifact_name": "mad4b-site-control-plane-0.4.0-rc.49.zip",
}
for key, value in expected_rollback.items():
    if rollback.get(key) != value:
        raise SystemExit(f"rollback candidate drift for {key}: {rollback.get(key)!r}")
if rollback.get("artifact_retention_verified_by_package") is not True:
    raise SystemExit(f"{runtime_release} rollback candidate must be bound to the CI-verifiable rc.49 retention receipt")

receipt_path = ROOT / "MAD4B-ROLLBACK-RETENTION-RECEIPT.json"
if not receipt_path.is_file():
    raise SystemExit("rollback retention receipt missing")
receipt = json.loads(receipt_path.read_text(encoding="utf-8"))
for key, value in {
    "contract": "mad4b.rollback-retention-receipt.v1",
    "verification_source": "github_actions_artifact_api",
    "rollback_source_commit_sha": "a56b66120df2493bbd2a5b70e90b74082b495131",
    "rollback_control_plane_version": "0.4.0-rc.49",
    "plugin_artifact_sha256": "3140cc6770b9decf0d5741b7a8b53cc319926f16384184f8261a479add3c889e",
    "distribution_artifact_id": 10726408580,
    "distribution_artifact_sha256": "5a75706a749ece738c8c60ddb59b02845857869437b5c7cb0e994258973c46e1",
}.items():
    if receipt.get(key) != value:
        raise SystemExit(f"rollback retention receipt drift for {key}: {receipt.get(key)!r}")

for marker in [
    "MAD4B-ROLLBACK-RETENTION-RECEIPT.json",
    "ci_verified_packaged_receipt",
    "github_actions_artifact_api",
    "rollback_artifact_retention_unverified",
]:
    require(cert, marker, "rollback retention receipt invariant")


# Browser certification may consume only a durable completion that was already
# reduced by Browser Acceptance Core and remains bound to the exact current build
# and the currently regenerated signed plan.
for browser_marker in [
    "mad4b.staging-browser-certification-view.v3",
    "MAD4B_SCP_Remote_Operation_Parity::browser_acceptance_receipt_status( $plan )",
    "dedicated_receipt",
    "queue_fallback",
    "MAD4B_SCP_Remote_Work_Queue::list_jobs( 'browser_acceptance_execution' )",
    "'completed' !==",
    "runtime_manifest_match",
    "source_commit_sha",
    "build_fingerprint",
    "package_manifest_digest",
    "hash_equals( strtolower( (string) $plan['plan_digest']",
    "hash_equals( strtolower( (string) $plan['plan_signature']",
    "browser_runtime_parity_verified",
    "durable_receipt_used",
    "durable_job_id",
]:
    require(cert, browser_marker, "durable Browser Acceptance certification invariant")

# Universal WordPress operations is part of the plugin-owned certification surface.
# Keep this chained from the existing baseline-owned workflow instead of widening
# a release-critical repository workflow from a feature PR.
runpy.run_path(str(ROOT / "tests/universal-wordpress-operations-contract.py"), run_name="__main__")
for regression_contract in (
    "effective-environment-authority-contract.py",
    "schema-lifecycle-same-version-contract.py",
    "post-update-bottleneck-hardening-contract.py",
    "mcp-peer-semantic-risk-contract.py",
    "portable-readonly-reconnect-contract.py",
    "dependency-certified-runtime-contract.py",
    "upgrade-continuity-implicit-staging-contract.py",
    "wordpress-recovery-lifecycle-contract.py",
):
    runpy.run_path(str(ROOT / "tests" / regression_contract), run_name="__main__")


print("MAD4B staging post-deployment certification contract PASS")
