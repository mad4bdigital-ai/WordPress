#!/usr/bin/env python3
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
server = (root / 'includes' / 'class-mad4b-scp-local-oauth-server.php').read_text(encoding='utf-8')
store = (root / 'includes' / 'class-mad4b-scp-local-oauth-store.php').read_text(encoding='utf-8')
guard = (root / 'includes' / 'class-mad4b-scp-local-oauth-loopback-guard.php').read_text(encoding='utf-8')
key_policy = (root / 'includes' / 'class-mad4b-scp-local-oauth-key-path-policy.php').read_text(encoding='utf-8')
init_lock = (root / 'includes' / 'class-mad4b-scp-local-oauth-init-lock.php').read_text(encoding='utf-8')
main = (root / 'mad4b-site-control-plane.php').read_text(encoding='utf-8')
plugin = (root / 'includes' / 'class-mad4b-scp-plugin.php').read_text(encoding='utf-8')
portable = (root / 'includes' / 'class-mad4b-scp-portable-readonly-connection.php').read_text(encoding='utf-8')
convergence = (root / 'includes' / 'class-mad4b-scp-runtime-convergence.php').read_text(encoding='utf-8')
mcp_recovery = (root / 'includes' / 'class-mad4b-scp-mcp-runtime-recovery.php').read_text(encoding='utf-8')

required_server = [
    'mad4b.local-oauth-server.v3',
    'MAD4B_MCP_LOCAL_OAUTH_ENABLED',
    'MAD4B_SCP_Staging_OAuth_Autoconfig::production_profile_enabled()',
    'MAD4B_MCP_LOCAL_OAUTH_CLIENTS',
    'MAD4B_MCP_LOCAL_OAUTH_PRIVATE_KEY_PATH',
    "CHATGPT_CIMD_CLIENT_ID = 'https://chatgpt.com/oauth/client.json'",
    'const MAX_CIMD_BYTES = 65536;',
    'const CIMD_CACHE_TTL = 300;',
    'const MAX_CLIENT_ID_BYTES = 191;',
    'const MAX_URI_BYTES = 2048;',
    'const MAX_TOKEN_INPUT_BYTES = 2048;',
    "authorization_response_iss_parameter_supported' => true",
    "'mad4b:authority:step-up'",
    "normalize_scopes( $scope, $resource = '', $client_id = '' )",
    "Authority step-up scope is reserved for the exact ChatGPT CIMD client.",
    "Authority step-up scope is valid only for the canonical ChatGPT resource.",
    "Authority step-up scope is unavailable outside an exact eligible governed environment.",
    "client_id_metadata_document_supported' => true",
    "dynamic_client_registration_supported' => false",
    "client_registration_mode' => 'cimd_or_pre_registered'",
    "code_challenge_methods_supported' => array( 'S256' )",
    "'protected_resources' => self::resource_identifiers()",
    'public static function resource_identifiers()',
    "MAD4B_SCP_OAuth_Resource_Bridge::resource_identifiers()",
    'return array( self::resource_identifier() );',
    "'alg' => 'RS256'",
    "'use' => 'sig'",
    "'key_ops' => array( 'verify' )",
    "'resource' => $resource",
    "'iss' => self::issuer()",
    "'aud' => $resource",
    "'sub' => 'user:' . (int) $wp_user_id",
    'random_bytes(',
    "hash( 'sha256', $code )",
    "hash( 'sha256', $token )",
    'openssl_sign(',
    'OPENSSL_ALGO_SHA256',
    'pre_http_request',
    'intercept_local_discovery',
    'wp_safe_remote_get(',
    "'redirection' => 0",
    "'sslverify' => true",
    "'limit_response_size' => self::MAX_CIMD_BYTES + 1",
    'fetch_cimd_client',
    'validate_cimd_metadata',
    'cimd_client_id_allowed',
    'valid_cimd_client_id',
    'cimd_cache_ttl',
    "'registration_mode' => 'cimd'",
    "'registration_mode' => 'pre_registered'",
    "! in_array( 'none', $token_methods, true )",
    'Client ID Metadata Document client_id must exactly match the requested URL.',
    'private_key_exposed',
    'private_key_stored_in_database',
    'outside the WordPress web root',
    'Refresh token replay detected; token family revoked.',
    'configured_issuer_validation',
    'mad4b_site_uuid',
    'private static function site_base_url()',
    'private static function protocol_path( $url_or_path )',
    'private static function metadata_url_for_issuer( $issuer )',
    "return self::site_base_url() . self::AUTHORIZE_PATH;",
    "return self::site_base_url() . self::TOKEN_PATH;",
    "return self::site_base_url() . self::JWKS_PATH;",
    "return self::site_base_url() . self::REVOCATION_PATH;",
    "self::protocol_path( self::authorize_url() )",
    "self::protocol_path( self::metadata_url() )",
    'mad4b_local_oauth_issuer_cross_origin',
    'issuer_same_origin_required',
    'issuer_configuration_valid',
    "issuer_transport_allowed",
    "'issuer_transport_allowed' => $transport_allowed",
    "'http_loopback_local_only' => true",
    "'local' === $environment",
    "in_array( $host, array( '127.0.0.1', '::1', 'localhost' ), true )",
    'consent_clickjacking_protected',
    "X-Frame-Options: DENY",
    "frame-ancestors 'none'",
    'Referrer-Policy: no-referrer',
    'X-Content-Type-Options: nosniff',
    'request_param(',
    'OAuth parameter must be scalar',
    'OAuth parameter exceeds its size limit',
    "rest_url( 'mcp/mad4b-chatgpt' )",
    "public static function consent_grant_projection()",
    "MAD4B_SCP_Staging_Write_Authority::reconciliation_plan()",
    "'mad4b.oauth-consent-grant-projection.v3'",
    "'write_authority_granted_by_consent' => false",
    "'oauth_scope_changed' => false",
    "'normal_remote_writes_require_exact_approval' => true",
    "'exact_grant_present'",
    "Live governed write authority",
    "Authority step-up:",
    "This OAuth scope permits ChatGPT to request exact environment-bound governance bootstrap and convergence operations, including bootstrap Control Plane self-update and database-backed governed runtime-gate policy changes only where the current environment policy permits them.",
    "Production writes require an exact Production Site Profile",
    "live governance evidence, not an OAuth permission request",
    "wp_ajax_mad4b_oauth_grant_projection",
    "public static function ajax_grant_projection()",
    "check_ajax_referer( 'mad4b_oauth_grant_projection', 'nonce' )",
    "self::user_authorized( get_current_user_id() )",
    "'catalog_write_tool_count'",
    "'runtime_eligible_write_tool_count'",
    "'provider_gated_write_tool_count'",
    "'governance_gated_write_tool_count'",
    "'catalog_partition_contract' => 'mad4b.write-catalog-partition.v1'",
    "'blocking_conditions'",
    "'blocked_catalog_abilities'",
    "'governance_gated_catalog_abilities'",
    "'projection_consistent'",
    "'consistency_violations'",
    "'catalog_fingerprint'",
    "'runtime_inventory_fingerprint'",
    "'grant_set_fingerprint'",
    "'candidate_fingerprint'",
    "'authority_generation'",
    "'projection_fingerprint'",
    "'grant_lookup_strategy'",
    "broad_environment_grants",
    "authority_projection_inconsistent",
    "provider_gated_runtime_overlap",
    "governance_gated_runtime_overlap",
    "provider_governance_gate_overlap",
    "catalog_runtime_gate_partition_mismatch",
    "method:\"POST\"",
    "new URLSearchParams()",
    "body.set(\"nonce\",nonce)",
    "document.hidden",
    "visibilitychange",
    "Math.min(MAX,BASE*Math.pow(2,failures))",
    "public static function consent_user_identity",
    "'id_exposed_in_primary_ui' => false",
    "Signed in as:",
    "script-src 'nonce-",
    "connect-src 'self'",
    "Live read-only authority refresh: on focus/return and every 60 seconds while visible; paused while hidden. OAuth consent does not depend on this status.",
    "private static $public_jwk_request_cache = null;",
    "if ( is_array( self::$public_jwk_request_cache ) ) return self::$public_jwk_request_cache;",
    "return self::$public_jwk_request_cache;",
    "$mode = @fileperms( $path );",
    "0600 !== ( $mode & 0777 )",
]
for marker in required_server:
    if marker not in server:
        raise SystemExit(f'missing local OAuth server marker: {marker}')

for marker in [
    'mad4b.portable-readonly-connection.v1',
    'MAD4B_SCP_PORTABLE_READONLY_AUTO_CONNECT',
    "MAD4B_MCP_LOCAL_OAUTH_ENABLED",
    "MAD4B_MCP_OAUTH_ENABLED",
    "MAD4B_MCP_OAUTH_MODE",
    "MAD4B_MCP_OAUTH_ALLOWED_SUBJECT_BINDINGS",
    "'write_enabled' => false",
    "'developer_enabled' => false",
    "'breakglass_enabled' => false",
    "'skills_enabled' => false",
]:
    if marker not in portable:
        raise SystemExit(f'missing portable read-only connection marker: {marker}')

for marker in (
    "current_site_identity_uuid",
    "stored_site_identity_matches",
    "'mad4b_site_uuid' => self::current_site_identity_uuid()",
    "previous Site Profile identity",
):
    if marker not in server:
        raise SystemExit(f'local OAuth Site Profile identity binding missing: {marker}')

refresh_body = server.split("private static function exchange_refresh_token( array $params )", 1)[1].split("private static function issue_token_response", 1)[0]
refresh_normalize = "$scopes = self::normalize_scopes( (string) $row['scope'], $resource, $client_id );"
refresh_rotate = "MAD4B_SCP_Local_OAuth_Store::rotate_refresh_token"
if refresh_normalize not in refresh_body:
    raise SystemExit('refresh-token exchange lost exact client-bound scope normalization')
if refresh_body.index(refresh_normalize) > refresh_body.index(refresh_rotate):
    raise SystemExit('refresh-token scope normalization must fail closed before token rotation')
assert refresh_body.index('Refresh token binding does not match.') < refresh_body.index('Refresh token replay detected;')
assert refresh_body.index('$prepared_access = self::mint_access_token') < refresh_body.index(refresh_rotate)
assert refresh_body.index('is_wp_error( $prepared_access )') < refresh_body.index(refresh_rotate)
assert 'false, $replacement, $prepared_access' in refresh_body

for forbidden in [
    'registration_endpoint',
    'client_secret',
    'wp_remote_get(',
    "update_option( 'mad4b_mcp_local_oauth_private_key'",
    "add_option( 'mad4b_mcp_local_oauth_private_key'",
    'strlen( $client_id ) > 512',
    'self::JWKS_PATH === $path',
    'self::AUTHORIZE_PATH === $path',
    'self::TOKEN_PATH === $path',
    'self::REVOCATION_PATH === $path',
    "'mad4b:write'",
    "Signed in WordPress user:",
    "add_query_arg( array( 'action' => 'mad4b_oauth_grant_projection', 'nonce'",
    "setInterval(run,5000)",
]:
    if forbidden in server:
        raise SystemExit(f'forbidden local OAuth server primitive: {forbidden}')

required_store = [
    'mad4b_scp_oauth_codes',
    'mad4b_scp_oauth_refresh_tokens',
    'code_hash char(64)',
    'token_hash char(64)',
    'family_id char(36)',
    'client_id varchar(191)',
    'site_uuid char(36)',
    'const VERSION = 2;',
    'valid_site_uuid',
    'const MAX_CLIENT_ID_BYTES = 191;',
    'valid_client_id',
    'valid_sha256_hex',
    'used_at datetime NULL',
    'revoked_at datetime NULL',
    'replacement_hash char(64)',
    'mark_code_used',
    'rotate_refresh_token',
    'revoke_family',
    'family_is_revoked',
    'Pre-insert guard catches a replay/revocation',
    'Post-insert guard closes the important race',
    "plaintext_authorization_codes_stored' => false",
    "plaintext_refresh_tokens_stored' => false",
]
for marker in required_store:
    if marker not in store:
        raise SystemExit(f'missing local OAuth store marker: {marker}')

required_guard = [
    'pre_http_request',
    '/.well-known/openid-configuration',
    '/.well-known/oauth-authorization-server',
    'MAD4B_SCP_Local_OAuth_Server::metadata()',
    'MAD4B_SCP_Local_OAuth_Server::jwks_document()',
]
for marker in required_guard:
    if marker not in guard:
        raise SystemExit(f'missing local OAuth loopback guard marker: {marker}')
for forbidden in ['wp_remote_get(', 'wp_safe_remote_get(', 'curl_exec(']:
    if forbidden in guard:
        raise SystemExit(f'forbidden loopback guard network primitive: {forbidden}')

required_key_policy = [
    'mad4b.local-oauth-key-path-policy.v3',
    'safe_default_path_for_roots',
    'validate_path_against_roots',
    'canonical_candidate_path',
    'collapse_path',
    'realpath(',
    'DOCUMENT_ROOT',
    'mad4b_local_oauth_key_path_document_root_exposed',
    'mad4b_local_oauth_document_root_unknown',
    "canonical_path_checks' => true",
    "symlink_ancestor_resolution' => true",
    "operator_blocker_visible'",
    'public static function transport_ready()',
    "add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) )",
    "remove_action( 'init', array( 'MAD4B_SCP_Local_OAuth_Server', 'ensure_runtime' ), 1 )",
    "add_action( 'parse_request', array( __CLASS__, 'block_unsafe_protocol' ), -20 )",
    "add_filter( 'pre_http_request', array( __CLASS__, 'block_unsafe_local_discovery' ), 0, 3 )",
    "key_material_exposed' => false",
]
for marker in required_key_policy:
    if marker not in key_policy:
        raise SystemExit(f'missing local OAuth key-path policy marker: {marker}')
for forbidden in ['openssl_pkey_new(', 'openssl_sign(', 'file_get_contents(', 'file_put_contents(']:
    if forbidden in key_policy:
        raise SystemExit(f'key-path policy must not read/write key material: {forbidden}')

required_lock = [
    'mad4b.local-oauth-init-lock.v1',
    "add_action( 'init', array( __CLASS__, 'acquire' ), 0 )",
    "add_action( 'init', array( __CLASS__, 'release' ), 2 )",
    "flock( $handle, LOCK_EX | LOCK_NB )",
    "remove_action( 'init', array( 'MAD4B_SCP_Local_OAuth_Server', 'ensure_runtime' ), 1 )",
    "'blocking_wait_used' => false",
    "flock( self::$handle, LOCK_UN )",
    "'.init.lock'",
    "lock_contains_secret_material' => false",
    'is_file( $key_path )',
    "trailingslashit( wp_normalize_path( ABSPATH ) )",
    "0 === strpos( trailingslashit( dirname( $normalized ) ), $web_root )",
]
for marker in required_lock:
    if marker not in init_lock:
        raise SystemExit(f'missing local OAuth init-lock structural guard: {marker}')
for marker in ("private static function connection_admin_hotpath()", "'mad4b-control-plane-connection'", "'mad4b-control-plane-chatgpt'"):
    if marker not in init_lock:
        raise SystemExit(f'missing local OAuth connection-hotpath lock deferral: {marker}')
lock_acquire = init_lock.split("public static function acquire()", 1)[1].split("public static function release()", 1)[0]
if lock_acquire.index("self::connection_admin_hotpath()") > lock_acquire.index("$key_path = self::key_path();"):
    raise SystemExit("Local OAuth init-lock hotpath guard must run before key-path/filesystem work")
for forbidden in ['file_put_contents(', 'openssl_pkey_new(', 'openssl_sign(', 'update_option(', 'add_option(']:
    if forbidden in init_lock:
        raise SystemExit(f'init lock must not own credentials or persistent authority: {forbidden}')

for loaded in [
    'class-mad4b-scp-local-oauth-store.php',
    'class-mad4b-scp-local-oauth-server.php',
    'class-mad4b-scp-local-oauth-key-path-policy.php',
    'class-mad4b-scp-local-oauth-init-lock.php',
    'class-mad4b-scp-local-oauth-loopback-guard.php',
]:
    if loaded not in main:
        raise SystemExit(f'main plugin does not load local OAuth component: {loaded}')
for boot_marker in [
    'MAD4B_SCP_Local_OAuth_Key_Path_Policy::boot()',
    'MAD4B_SCP_Local_OAuth_Init_Lock::boot()',
    'MAD4B_SCP_Local_OAuth_Loopback_Guard::boot()',
    'MAD4B_SCP_Local_OAuth_Server::boot()',
    'MAD4B_SCP_Local_OAuth_Key_Path_Policy::transport_ready()',
]:
    if boot_marker not in plugin:
        raise SystemExit(f'plugin boot missing local OAuth component: {boot_marker}')

runtime = (root / 'tests' / 'runtime-local-oauth-standalone-smoke.php').read_text(encoding='utf-8')
for marker in [
    'local-oauth-standalone.runtime.v4',
    'family_is_revoked',
    'Model the dangerous interleaving explicitly',
    'too_long_client',
    'configured_issuer_validation',
    'mad4b_local_oauth_issuer_cross_origin',
    'CHATGPT_CIMD_CLIENT_ID',
]:
    if marker not in runtime:
        raise SystemExit(f'missing local OAuth runtime hardening proof: {marker}')

lock_runtime = (root / 'tests' / 'runtime-local-oauth-init-lock-smoke.php').read_text(encoding='utf-8')
for marker in [
    'local-oauth-init-lock.runtime.v1',
    "has_action( 'init', array( 'MAD4B_SCP_Local_OAuth_Init_Lock', 'acquire' ) )",
    "has_action( 'init', array( 'MAD4B_SCP_Local_OAuth_Server', 'ensure_runtime' ) )",
    "'.init.lock'",
]:
    if marker not in lock_runtime:
        raise SystemExit(f'missing local OAuth init-lock runtime proof: {marker}')

key_runtime = (root / 'tests' / 'runtime-local-oauth-key-path-policy-smoke.php').read_text(encoding='utf-8')
for marker in [
    'local-oauth-key-path-policy.runtime.v2',
    '/var/www/html/wp/',
    '/var/www/html',
    '/var/www/.mad4b/oauth/wordpress-local-rs256-private.pem',
    'Dot-segment traversal bypassed document-root containment.',
    'Symlink ancestor bypassed document-root containment.',
    'mad4b_local_oauth_key_path_document_root_exposed',
    'mad4b_local_oauth_key_path_wordpress_exposed',
]:
    if marker not in key_runtime:
        raise SystemExit(f'missing local OAuth document-root runtime proof: {marker}')

print('mad4b.site-control-plane.local-oauth-standalone.v9: PASS')

if "class-mad4b-scp-portable-readonly-connection.php" not in main:
    raise SystemExit('main plugin does not load portable read-only connection')
if "MAD4B_SCP_Portable_Readonly_Connection::bootstrap();" not in main:
    raise SystemExit('portable read-only connection is not bootstrapped')

if main.index("MAD4B_SCP_Upgrade_Continuity::pre_boot();") > main.index("MAD4B_SCP_Portable_Readonly_Connection::bootstrap();"):
    raise SystemExit('portable read-only connection boots before upgrade continuity recovery')
for marker in (
    "site_profile_invalid_fail_closed",
    "foreign_profile_quarantined",
    "profile_authority_inherited",
    "requires_site_enrollment",
    "upgrade_continuity_state",
    "upgrade_continuity_blocker",
    "MAD4B_SCP_Upgrade_Continuity::recovery_status()",
):
    if marker not in portable:
        raise SystemExit(f'portable cross-tenant isolation marker missing: {marker}')

if "return self::block( 'upgrade_continuity_blocked' );" in portable:
    raise SystemExit('stale prior-tenant continuity evidence must not suppress the independent current-origin read-only path')

ensure_runtime = server.split("public static function ensure_runtime()", 1)[1].split("public static function status()", 1)[0]
for marker in (
    "self::request_is_schema_migration_hotpath()",
    "mad4b_local_oauth_store_upgrade_deferred",
):
    if marker not in ensure_runtime:
        raise SystemExit(f"Local OAuth latency-safe store migration guard missing: {marker}")
migration_hotpath = server.split("private static function request_is_schema_migration_hotpath()", 1)[1].split("private static function ensure_signing_key()", 1)[0]
for marker in (
    "MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath()",
    "MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath()",
    "'GET'",
    "'HEAD'",
    "0 === strpos( $page, 'mad4b-control-plane-' )",
    "'plugins.php'",
    "'update.php'",
    "'update-core.php'",
    "'plugin-install.php'",
):
    if marker not in migration_hotpath:
        raise SystemExit(f"Local OAuth schema migration hotpath classification missing: {marker}")
if ensure_runtime.index("request_is_schema_migration_hotpath()") > ensure_runtime.index("install_or_upgrade()"):
    raise SystemExit("Local OAuth schema migration guard must run before dbDelta migration")
if "flock( $handle, LOCK_EX )" in init_lock:
    raise SystemExit("Local OAuth first-boot lock must never block a PHP worker indefinitely")

lifecycle_convergence = server.split("public static function converge_store_for_lifecycle()", 1)[1].split("public static function runtime_identity_status()", 1)[0]
for marker in (
    "mad4b.local-oauth-store-convergence.v1",
    "MAD4B_SCP_Local_OAuth_Store::reset_readiness_cache()",
    "MAD4B_SCP_Local_OAuth_Store::is_ready()",
    "MAD4B_SCP_Local_OAuth_Store::install_or_upgrade()",
    "mad4b_local_oauth_store_convergence_readback_failed",
    "'physical_readback_ready' => true",
):
    if marker not in lifecycle_convergence:
        raise SystemExit(f"Local OAuth lifecycle convergence missing: {marker}")
for forbidden in (
    "current_request_is_protocol_hotpath()",
    "current_request_is_passive_admin_hotpath()",
):
    if forbidden in lifecycle_convergence:
        raise SystemExit(f"Local OAuth lifecycle convergence must rely on its explicit caller, not request sniffing: {forbidden}")

for marker in (
    "'local_oauth_store' => self::phase(",
    "'reconcile_local_oauth_store'",
    "MAD4B_SCP_Local_OAuth_Server::converge_store_for_lifecycle()",
):
    if marker not in convergence:
        raise SystemExit(f"Runtime convergence does not own Local OAuth store repair: {marker}")
for marker in (
    "MAD4B_SCP_Local_OAuth_Server::converge_store_for_lifecycle()",
    "'local_oauth_store' => is_array( $oauth_store ) ? $oauth_store : array()",
):
    if marker not in mcp_recovery:
        raise SystemExit(f"MCP recovery does not converge Local OAuth store after profile/update lifecycle: {marker}")

ensure_runtime = server.split("public static function ensure_runtime()", 1)[1].split("public static function converge_store_for_lifecycle()", 1)[0]
if "MAD4B_SCP_Local_OAuth_Store::is_ready()" in ensure_runtime:
    raise SystemExit("healthy Local OAuth runtime must not SHOW TABLES on every request")
for marker in (
    "$installed_store_version = (int) get_option( MAD4B_SCP_Local_OAuth_Store::OPTION, 0 );",
    "$installed_store_version < MAD4B_SCP_Local_OAuth_Store::VERSION",
):
    if marker not in ensure_runtime:
        raise SystemExit(f"Local OAuth version-marker fast path missing: {marker}")
keygen = server.split("private static function ensure_signing_key()", 1)[1].split("private static function private_key_path()", 1)[0]
if "mad4b_local_oauth_key_generation_deferred" not in keygen:
    raise SystemExit("Local OAuth key generation lacks latency-hotpath deferral")
if keygen.index("request_is_schema_migration_hotpath()") > keygen.index("openssl_pkey_new("):
    raise SystemExit("Local OAuth hotpath guard must precede RSA key generation")

runtime_identity = server.split("public static function runtime_identity_status()", 1)[1].split("public static function status()", 1)[0]
for marker in (
    "MAD4B_SCP_Local_OAuth_Store::OPTION",
    "MAD4B_SCP_Local_OAuth_Store::VERSION",
    "'deep_key_validation_deferred' => true",
    "'physical_store_introspection_deferred' => true",
):
    if marker not in runtime_identity:
        raise SystemExit(f"Local OAuth identity readiness marker missing: {marker}")
for forbidden in (
    "public_jwk()",
    "MAD4B_SCP_Local_OAuth_Store::is_ready()",
    "openssl_pkey_get_private(",
    "openssl_pkey_get_details(",
    "fetch_cimd_client(",
    "wp_safe_remote_get(",
):
    if forbidden in runtime_identity:
        raise SystemExit(f"Local OAuth identity readiness must remain hotpath-safe: {forbidden}")

effective_for_protocol = server.split("private static function effective_for_protocol()", 1)[1].split("private static function request_is_schema_migration_hotpath()", 1)[0]
if "self::runtime_identity_status()" not in effective_for_protocol:
    raise SystemExit("Local OAuth protocol readiness must use runtime_identity_status()")
if "self::status()" in effective_for_protocol:
    raise SystemExit("Local OAuth protocol readiness must not invoke deep status()")

# Consent can POST same-origin and follow 302 only to a client-registered callback.
assert 'consent_form_action_sources( $validated )' in server, 'OAuth consent CSP not derived from verified redirect'
assert 'self::redirect_uri_allowed( $client, $uri )' in server, 'Unregistered redirect may enter CSP'

# Execute original exchange logic against an isolated ledger and unavailable signing key.
result = subprocess.run(["php", str(root / "tests/oauth-refresh-retry-continuity-hermetic.php")], capture_output=True, text=True, check=True)
if result.stdout.strip() != "OAuth refresh retry continuity: 10 cases PASS":
    raise SystemExit("OAuth refresh retry behavioral receipt missing")
print(result.stdout.strip())
