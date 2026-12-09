#!/usr/bin/env python3
from pathlib import Path

root = Path(__file__).resolve().parents[1]
bridge = (root / 'includes' / 'class-mad4b-scp-oauth-resource-bridge.php').read_text(encoding='utf-8')
local_oauth = (root / 'includes' / 'class-mad4b-scp-local-oauth-server.php').read_text(encoding='utf-8')
context_guard = (root / 'includes' / 'class-mad4b-scp-oauth-request-context-guard.php').read_text(encoding='utf-8')
header_guard = (root / 'includes' / 'class-mad4b-scp-oauth-jwt-header-guard.php').read_text(encoding='utf-8')
outbound_guard = (root / 'includes' / 'class-mad4b-scp-oauth-outbound-budget-guard.php').read_text(encoding='utf-8')
alignment = (root / 'includes' / 'class-mad4b-scp-oauth-challenge-alignment.php').read_text(encoding='utf-8')
overrides = (root / 'includes' / 'class-mad4b-scp-governed-ability-overrides.php').read_text(encoding='utf-8')
servers = (root / 'includes' / 'class-mad4b-scp-servers.php').read_text(encoding='utf-8')
servers += (root / 'includes' / 'class-mad4b-scp-server-core-catalog.php').read_text(encoding='utf-8')
main = (root / 'mad4b-site-control-plane.php').read_text(encoding='utf-8')
plugin = (root / 'includes' / 'class-mad4b-scp-plugin.php').read_text(encoding='utf-8')
runtime_context = (root / 'tests' / 'runtime-oauth-context-cooldown-smoke.php').read_text(encoding='utf-8')
runtime_edges = (root / 'tests' / 'runtime-oauth-edge-guards-smoke.php').read_text(encoding='utf-8')

required = [
    "mad4b.oauth-resource-bridge.v5",
    "MAD4B_MCP_OAUTH_MODE",
    "array( 'local', 'external', 'hybrid' )",
    "MAD4B_MCP_OAUTH_ALLOWED_SUBJECT_BINDINGS",
    "MAD4B_MCP_OAUTH_WP_USER_BY_ISSUER",
    "subject_allowed",
    "verified_bearer_active",
    "AUTHORITY_STEP_UP_SCOPE = 'mad4b:authority:step-up'",
    "BREAKGLASS_SCOPE = 'server:mad4b-breakglass'",
    "verified_bearer_has_scope",
    "verified_bearer_client_is",
    "hash( 'sha256', 'oauth-client' . \"\\0\" . $issuer . \"\\0\" . $client_id )",
    "authority_step_up_scope_available",
    "breakglass_scope_available",
    "MAD4B_SCP_Full_Staging_Authority::APPLY_ABILITY",
    "reset_verified_bearer_context",
    "self::reset_verified_bearer_context( true )",
    "self::reset_verified_bearer_context( false )",
    "bearer_request_resets_identity_before_verification",
    "mad4b_oauth_issuer_untrusted",
    "mad4b_oauth_resource_mismatch",
    "mad4b_oauth_subject_not_approved",
    "validate_local_site_identity_claim",
    "mad4b_oauth_site_identity_mismatch",
    "mad4b_site_uuid",
    "MIN_RSA_BITS = 2048",
    "mad4b_oauth_jwk_rsa_too_small",
    "mad4b_oauth_jwk_use_invalid",
    "mad4b_oauth_jwk_key_ops_invalid",
    "mad4b_oauth_jwk_kid_ambiguous",
    "JWKS_REFRESH_COOLDOWN = 30",
    "claim_jwks_refresh_slot",
    "jwks_refresh_cooldown_seconds",
    "jwks_cache_bound_to_issuer",
    "$issuer . \"\\0\" . (string) $jwks_uri",
    "delete_transient( $key )",
    "'redirection' => 0",
    "MAX_DISCOVERY_BYTES",
    "MAX_JWKS_BYTES",
    "MAX_JWKS_KEYS",
    "resource_metadata=",
    "authorization_server_metadata_urls",
    "/.well-known/oauth-authorization-server",
    "wp_safe_remote_get",
    "openssl_verify",
    "OPENSSL_ALGO_SHA256",
    "RS256",
    "code_challenge_methods_supported",
    "S256",
    "public_key_from_jwk",
    "jwks_rsa_ne_supported",
    "home_url( '/wp-json/mcp/mad4b-chatgpt' )",
    "resource_for_route( $route )",
    "foreach ( array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' ) as $server_id )",
    "resource_identifier( 'mad4b-chatgpt' )",
    "resource_identifier( 'mad4b-enrollment' )",
    "resource_identifier( 'mad4b-developer' )",
    "resource_identifier( 'mad4b-developer-breakglass' )",
    "'protected_transport_server' => 'mad4b-chatgpt'",
    "'protected_transport_servers' => array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' )",
    "stores_bearer_tokens' => false",
    "creates_credentials' => false",
    "write_surfaces_enabled' => false",
    "authority_step_up_surface_enabled' => self::authority_step_up_scope_available()",
    "authority_step_up_scope' => self::AUTHORITY_STEP_UP_SCOPE",
    "breakglass_scope_surface_enabled' => self::breakglass_scope_available()",
    "breakglass_scope' => self::BREAKGLASS_SCOPE",
    "'resource_transport_allowed' => $resource_transport_allowed",
    "'http_loopback_local_only' => ( ! $https && $resource_transport_allowed )",
    "valid_local_http_loopback_url",
    "'local' !== $environment",
    "array( '127.0.0.1', '::1', 'localhost' )",
    "self::valid_authority_url( $issuer )",
    "MAD4B_SCP_Local_OAuth_Server::metadata()",
    "MAD4B_SCP_Local_OAuth_Server::jwks_document()",
    "MAD4B_SCP_Local_OAuth_Server::jwks_url()",
    "mad4b_oauth_local_metadata_invalid",
]
for local_marker in [
    "server:mad4b-breakglass",
    "Raw Breakglass scope requires the dedicated authority step-up scope.",
    "MAD4B_SCP_OAuth_Resource_Bridge::breakglass_scope_available()",
]:
    if local_marker not in local_oauth:
        raise SystemExit(f"missing Local OAuth raw Breakglass scope guard: {local_marker}")

for marker in required:
    if marker not in bridge:
        raise SystemExit(f"missing OAuth bridge marker: {marker}")

for marker in [
    "MAD4B_SCP_Portable_Readonly_Connection::effective()",
    "$portable_ready",
    "$portable_only",
]:
    if marker not in bridge:
        raise SystemExit(f"missing portable OAuth bridge boundary marker: {marker}")

if "rest_url( 'mcp/mad4b-chatgpt' )" in bridge:
    raise SystemExit("OAuth protected-resource identity must not depend on WordPress REST permalink representation")

for marker in [
    "mad4b.oauth-request-context-guard.v1",
    "add_filter( 'rest_pre_dispatch', array( __CLASS__, 'reset_request_context' ), -1, 3 )",
    "'/mcp/mad4b-chatgpt'",
    "verified_bearer_active",
    "reset_verified_bearer_context( true )",
    "reset_verified_bearer_context( false )",
    "clears_stale_oauth_service_user",
    "preserves_clean_local_admin_session",
    "creates_authority' => false",
]:
    if marker not in context_guard:
        raise SystemExit(f"missing OAuth request-context guard marker: {marker}")

for marker in [
    "mad4b.oauth-jwt-header-guard.v1",
    "'/mcp/mad4b-chatgpt'",
    "'at+jwt'",
    "'RS256'",
    "mad4b_oauth_jwt_typ_denied",
    "protected_header_verified_later' => true",
    "claims_used_for_authority' => false",
    "creates_authority' => false",
]:
    if marker not in header_guard:
        raise SystemExit(f"missing OAuth JWT-header guard marker: {marker}")

for marker in [
    "mad4b.oauth-outbound-budget-guard.v1",
    "WINDOW_SECONDS = 30",
    "MAX_REQUESTS_PER_URL = 2",
    "add_option( $name, $now, '', false )",
    "mad4b_oauth_outbound_budget_exhausted",
    "cross_process_atomic_slots' => true",
    "credential_material_stored' => false",
    "creates_authority' => false",
]:
    if marker not in outbound_guard:
        raise SystemExit(f"missing OAuth outbound-budget marker: {marker}")

for marker in [
    "mad4b.remote-oauth-read-policy.v1",
    "MAD4B_MCP_OAUTH_REMOTE_READ_ALLOWLIST",
    "mad4b/filesystem-read",
    "mad4b/database-select",
    "mad4b_remote_oauth_sensitive_read_denied",
    "verified_bearer_active",
    "mad4b_remote_oauth_default",
]:
    if marker not in overrides:
        raise SystemExit(f"missing remote OAuth read-policy marker: {marker}")

alignment_required = [
    "mad4b.oauth-challenge-alignment.v2",
    "rest_post_dispatch",
    "/mcp/mad4b-chatgpt",
    "resource_metadata=",
    "authoritative_well_known_url",
    "MAD4B_SCP_OAuth_Resource_Bridge::resource_identifier( $server_id )",
    "MAD4B_SCP_OAuth_Resource_Bridge::challenge_required_scopes( $resource )",
]
for marker in alignment_required:
    if marker not in alignment:
        raise SystemExit(f"missing OAuth challenge alignment marker: {marker}")

for marker in [
    "'mad4b-chatgpt'",
    'public static function chatgpt_tools()',
    "'MAD4B ChatGPT MCP'",
    'can_chatgpt_transport',
    "'mad4b/filesystem-read'",
    "'mad4b/database-select'",
]:
    if marker not in servers:
        raise SystemExit(f"missing ChatGPT gateway marker: {marker}")

for marker in [
    'runtime-oauth-context-cooldown.v3',
    'claim_jwks_refresh_slot',
    'Second unknown-kid refresh attempt must be suppressed during cooldown.',
    'Pre-gate denial path retained stale OAuth service identity.',
    'No-bearer subrequest inherited stale OAuth service identity.',
    'Clean no-bearer local admin session was incorrectly demoted.',
]:
    if marker not in runtime_context:
        raise SystemExit(f"missing OAuth cooldown/context runtime proof: {marker}")

for marker in [
    'runtime-oauth-edge-guards.v1',
    'JWT without at+jwt typ must be rejected.',
    'Generic JWT typ must not be accepted as an access-token JWT.',
    'Third concurrent outbound request exceeded the atomic URL budget.',
    'Outbound URL budget did not reopen after its window.',
]:
    if marker not in runtime_edges:
        raise SystemExit(f"missing OAuth edge-guard runtime proof: {marker}")

for forbidden in [
    "file_put_contents(",
    "error_log( $token",
    "MAD4B_MCP_MUTATION_ENABLED",
    "mad4b-write' === $route",
    "mad4b-admin' === $route",
    "mad4b-breakglass' === $route",
    "HS256",
    "'http' === $scheme ) return true",
]:
    if forbidden in bridge:
        raise SystemExit(f"forbidden OAuth bridge primitive: {forbidden}")
    if forbidden in context_guard:
        raise SystemExit(f"forbidden OAuth context-guard primitive: {forbidden}")
    if forbidden in alignment:
        raise SystemExit(f"forbidden OAuth challenge alignment primitive: {forbidden}")

for loaded in [
    "class-mad4b-scp-oauth-resource-bridge.php",
    "class-mad4b-scp-oauth-request-context-guard.php",
    "class-mad4b-scp-oauth-jwt-header-guard.php",
    "class-mad4b-scp-oauth-outbound-budget-guard.php",
    "class-mad4b-scp-oauth-challenge-alignment.php",
]:
    if loaded not in main:
        raise SystemExit(f"main plugin does not load OAuth component: {loaded}")
for boot_marker in [
    "MAD4B_SCP_OAuth_Request_Context_Guard::boot()",
    "MAD4B_SCP_OAuth_JWT_Header_Guard::boot()",
    "MAD4B_SCP_OAuth_Resource_Bridge::boot()",
    "MAD4B_SCP_OAuth_Outbound_Budget_Guard::boot()",
]:
    if boot_marker not in plugin:
        raise SystemExit(f"plugin boot does not initialize OAuth component: {boot_marker}")
if "bind_local_oauth_subject_compatibility" not in plugin:
    raise SystemExit("plugin boot does not derive local subject compatibility from issuer-bound policy")

print('mad4b.site-control-plane.oauth-resource-bridge.v10: PASS')

authority_registry = bridge.split("private static function authority_registry( $identity_only = false )", 1)[1].split("private static function authority_registry_valid", 1)[0]
for marker in (
    "MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath()",
    "MAD4B_SCP_Local_OAuth_Server::runtime_identity_status()",
    "MAD4B_SCP_Local_OAuth_Server::status()",
):
    if marker not in authority_registry:
        raise SystemExit(f"OAuth authority runtime selection missing: {marker}")
if authority_registry.index("current_request_is_protocol_hotpath()") > authority_registry.index("runtime_identity_status()"):
    raise SystemExit("OAuth protocol hotpath classification must precede local runtime identity selection")
local_identity = local_oauth.split("public static function runtime_identity_status()", 1)[1].split("public static function status()", 1)[0]
for forbidden in ("public_jwk()", "MAD4B_SCP_Local_OAuth_Store::is_ready()", "openssl_pkey_get_private("):
    if forbidden in local_identity:
        raise SystemExit(f"OAuth protocol identity path performs deep local validation: {forbidden}")

runtime_identity = bridge.split("public static function runtime_identity_status()", 1)[1].split("public static function status()", 1)[0]
for marker in (
    "self::authority_registry( true )",
    "'projection' => 'runtime_identity'",
    "'deep_local_oauth_status_deferred' => true",
    "'outbound_discovery_performed' => false",
):
    if marker not in runtime_identity:
        raise SystemExit(f"OAuth runtime identity projection missing: {marker}")
if "MAD4B_SCP_Local_OAuth_Server::status()" in runtime_identity:
    raise SystemExit("OAuth transport identity readiness must not call deep Local OAuth status")
if "wp_safe_remote_get(" in runtime_identity:
    raise SystemExit("OAuth transport identity readiness must not perform outbound discovery")


# Execute the actual local delegated account resolution and preserve explicit host restrictions.
import subprocess
php = r"""<?php
define('ABSPATH', '/fixture/');
function wp_parse_url($v,$c=-1){return parse_url($v,$c);}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v));}
function absint($v){return abs((int)$v);}
function get_option($key,$default=false){return $default;}
function apply_filters($hook,$value){return $value;}
function has_filter($hook){return false;}
function is_multisite(){return $GLOBALS['multisite']??false;}
function is_user_member_of_blog($id){return $id!==8;}
function get_userdata($id){return in_array($id,array(7,8,9),true)?(object)array('ID'=>$id):false;}
function user_can($u,$cap){return $cap==='read' ? $u->ID!==9 : ($cap==='manage_options' && $u->ID===7);}
function home_url($path=''){return 'https://fixture.example'.$path;}
function untrailingslashit($s){return rtrim($s,'/');}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error {}
class MAD4B_SCP_Site_Profile {
 static function configured(){return true;}
 static function origin_enrolled(){return $GLOBALS['origin']??true;}
 static function site_urls_match_enrollment(){return $GLOBALS['urls']??true;}
 static function oauth_enabled(){return true;}
 static function user_is_enrolled($id){return $id===7;}
 static function current_environment(){return 'staging';}
}
function check($v,$label){if(!$v){fwrite(STDERR,$label.PHP_EOL);exit(1);}}
require $argv[1].'/class-mad4b-scp-policy.php';
require $argv[1].'/class-mad4b-scp-staging-oauth-autoconfig.php';
require $argv[1].'/class-mad4b-scp-local-oauth-server.php';
require $argv[1].'/class-mad4b-scp-oauth-resource-bridge.php';
if(($argv[2]??'')==='explicit') define('MAD4B_MCP_OAUTH_ALLOWED_SUBJECTS',array('user:7'));
$a=new ReflectionMethod('MAD4B_SCP_Staging_OAuth_Autoconfig','native_subject_policy_available');
if(PHP_VERSION_ID<80100)$a->setAccessible(true);
if(($argv[2]??'')==='explicit'){check($a->invoke(null)===false,'explicit host allowlist must win');echo 'explicit host policy: PASS'.PHP_EOL;exit;}
check($a->invoke(null)===true,'native default');
$apply=new ReflectionMethod('MAD4B_SCP_Staging_OAuth_Autoconfig','apply_local_oauth_configuration');
if(PHP_VERSION_ID<80100)$apply->setAccessible(true);
$issuer='https://fixture.example/oauth/mcp';
check($apply->invoke(null,$issuer,array(),0,false)===true,'no owner ID bootstrap');
check(!defined('MAD4B_MCP_OAUTH_WP_USER_ID') && !defined('MAD4B_MCP_OAUTH_ALLOWED_SUBJECTS'),'no artificial owner or subject list');
$b='MAD4B_SCP_OAuth_Resource_Bridge';
check($b::dynamic_local_subject_policy($issuer),'local dynamic mode');
check(!$b::dynamic_local_subject_policy('https://external.example/oauth'),'external issuer remains separate');
check($b::subject_allowed($issuer,'user:7') && $b::subject_allowed($issuer,'user:8'),'different actual WP subjects');
foreach(array('user:9','user:10','user:0','user:08','user:99999999999999999999999999','tenant:7') as $id)check(!$b::subject_allowed($issuer,$id),'denied '.$id);
$m=new ReflectionMethod($b,'native_subject_user_id');if(PHP_VERSION_ID<80100)$m->setAccessible(true);
check($m->invoke(null,$issuer,'user:8')===8,'no administrator remapping');
$auth=new ReflectionMethod('MAD4B_SCP_Local_OAuth_Server','user_authorized');if(PHP_VERSION_ID<80100)$auth->setAccessible(true);
check($auth->invoke(null,8)===true && $auth->invoke(null,9)===false,'consent/token authorization follows capability');
$GLOBALS['multisite']=true;check(!$b::subject_allowed($issuer,'user:8'),'foreign multisite member denied');$GLOBALS['multisite']=false;
$GLOBALS['urls']=false;check(!$b::subject_allowed($issuer,'user:8'),'site origin mismatch denied');$GLOBALS['urls']=true;
$GLOBALS['origin']=false;check(!$b::subject_allowed($issuer,'user:8'),'unbound site denied');
echo 'native dynamic OAuth subjects: PASS'.PHP_EOL;
"""
for mode in ("native","explicit"):
    subprocess.run(["php","--",str(root/"includes"),mode],input=php,text=True,check=True)
admin = (root / "includes/class-mad4b-scp-site-profile-admin.php").read_text(encoding="utf-8")
assert 'name="chatgpt_app_id"' not in admin
assert 'name="oauth_user_ids"' not in admin
assert "Verified OAuth client and WordPress account" in admin

policy = (root / "includes/class-mad4b-scp-policy.php").read_text(encoding="utf-8")
assert "public static function can_connect_user( $user_id )" in policy
assert "Site enrollment identifies the destination, not the connected user's authority." in policy
assert "MAD4B_SCP_Site_Profile::user_is_enrolled( $user_id )" not in policy
