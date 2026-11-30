#!/usr/bin/env python3
from pathlib import Path
import re
import subprocess

root = Path(__file__).resolve().parents[1]
inc = root / "includes"

developer = (inc / "class-mad4b-scp-developer-runtime.php").read_text(encoding="utf-8")
host_caps = (inc / "class-mad4b-scp-developer-host-capabilities.php").read_text(encoding="utf-8")
workspace = (inc / "class-mad4b-scp-developer-workspace.php").read_text(encoding="utf-8")
abilities = (inc / "class-mad4b-scp-abilities.php").read_text(encoding="utf-8")
preparation_bridge = (inc / "class-mad4b-scp-developer-preparation-bridge.php").read_text(encoding="utf-8")
identity = (inc / "class-mad4b-scp-identity-context.php").read_text(encoding="utf-8")
planning = (inc / "class-mad4b-scp-staging-write-planning-guard.php").read_text(encoding="utf-8")
write_authority = (inc / "class-mad4b-scp-staging-write-authority.php").read_text(encoding="utf-8")
servers = (inc / "class-mad4b-scp-servers.php").read_text(encoding="utf-8")
policy = (inc / "class-mad4b-scp-policy.php").read_text(encoding="utf-8")
auth = (inc / "class-mad4b-scp-authorization.php").read_text(encoding="utf-8")
fence = (inc / "class-mad4b-scp-execution-fence.php").read_text(encoding="utf-8")
impact = (inc / "class-mad4b-scp-impact-policy.php").read_text(encoding="utf-8")
governance = (inc / "class-mad4b-scp-governance-abilities.php").read_text(encoding="utf-8")
authority = (inc / "class-mad4b-scp-developer-authority.php").read_text(encoding="utf-8")
registry = (inc / "class-mad4b-scp-agent-registry.php").read_text(encoding="utf-8")
transport = (inc / "class-mad4b-scp-transport-context.php").read_text(encoding="utf-8")
connection = (inc / "class-mad4b-scp-connection-status.php").read_text(encoding="utf-8")
oauth = (inc / "class-mad4b-scp-oauth-resource-bridge.php").read_text(encoding="utf-8")
local_oauth = (inc / "class-mad4b-scp-local-oauth-server.php").read_text(encoding="utf-8")
oauth_context = (inc / "class-mad4b-scp-oauth-request-context-guard.php").read_text(encoding="utf-8")
oauth_header = (inc / "class-mad4b-scp-oauth-jwt-header-guard.php").read_text(encoding="utf-8")
oauth_challenge = (inc / "class-mad4b-scp-oauth-challenge-alignment.php").read_text(encoding="utf-8")
compat = (inc / "class-mad4b-scp-mcp-client-compatibility.php").read_text(encoding="utf-8")
plugin = (root / "mad4b-site-control-plane.php").read_text(encoding="utf-8")
runtime_build = (root / "MAD4B-RUNTIME-BUILD.txt").read_text(encoding="utf-8")
runbook = (root / "docs/DEVELOPER-AGENT-RUNTIME.md").read_text(encoding="utf-8")

required_tools = [
    "mad4b/developer-runtime-status",
    "mad4b/developer-wp-cli",
    "mad4b/developer-filesystem",
    "mad4b/developer-package-install",
    "mad4b/developer-workspace-status",
    "mad4b/developer-workspace-read",
    "mad4b/developer-workspace-promote-plan",
    "mad4b/developer-workspace-apply",
    "mad4b/developer-workspace-promote",
    "mad4b/developer-breakglass-shell",
    "mad4b/developer-breakglass-wp-eval",
]
for tool in required_tools:
    assert tool in developer or tool in workspace, tool

subprocess.run(["php", "-l", str(inc / "class-mad4b-scp-developer-host-capabilities.php")], check=True)
subprocess.run(["php", "-l", str(inc / "class-mad4b-scp-developer-runtime.php")], check=True)
subprocess.run(["php", "-l", str(inc / "class-mad4b-scp-developer-workspace.php")], check=True)

for server in ["mad4b-developer", "mad4b-developer-breakglass"]:
    assert server in servers, server
    assert server in auth, f"authorization missing {server}"
    assert server in fence, f"execution fence missing {server}"

assert "MAD4B_SCP_Developer_Runtime::configured_agent_public_id()" in policy
assert "MAD4B_SCP_Developer_Runtime::developer_flag_enabled()" in policy
assert "can_developer_read" in policy
assert "can_developer_runtime_status" in policy
assert "MAD4B_SCP_Agent_Registry::exact_grant( $agent['id'], 'mad4b-developer', 'mad4b/developer-runtime-status', 'core' )" in policy
assert "can_developer_breakglass" in policy
# Production is no longer a universal blacklist. Exact enrolled Write and
# governed operation admission are evaluated for each current request.
start = developer.index( "private static function runtime_gate( " )
end = developer.index( "public static function kill_switch_enabled", start )
runtime_gate = developer[start:end]
assert "MAD4B_SCP_Site_Profile::write_enabled()" in runtime_gate
assert "MAD4B_SCP_Site_Profile::managed_runtime_enabled()" in runtime_gate
assert "mad4b_developer_site_authority_required" in runtime_gate
assert "mad4b_developer_root_execution_denied" in runtime_gate
assert "mad4b_developer_production_denied" not in runtime_gate
assert "mad4b_developer_root_execution_denied" in developer
assert "expected_source_commit_sha" in developer
assert "expected_site_uuid" in developer
assert "expected_environment" in developer
assert "MAD4B_MCP_DEVELOPER_NETWORK_ENABLED" in developer
assert "MAD4B_SCP_Authorization::authorize_mutation" in developer
assert "array( 'MAD4B_SCP_Policy', 'can_developer_runtime_status' )" in developer
assert "mad4b/developer-php-eval" not in developer
assert "mad4b/developer-shell-exec" not in developer
assert "normal_wp_cli_guard" in developer
assert "isolated_wp_cli_cwd" in developer
assert "mad4b_developer_wp_cli_isolated_cwd_inside_wordpress" in developer
assert "'--skip-packages'" in developer
assert "WP_CLI_CONFIG_PATH" in developer
assert "WP_CLI_SYSTEM_SETTINGS_PATH" in developer
assert "WP_CLI_DISABLE_AUTO_CHECK_UPDATE" in developer
assert "mad4b_developer_wp_cli_alias_denied" in developer
assert "mad4b_developer_wp_cli_escape_denied" in developer
assert "mad4b_developer_wp_cli_command_not_allowlisted" in developer
assert "mad4b_developer_wp_cli_subcommand_not_allowlisted" in developer
assert "finite read/verification surface" in developer
assert "mad4b_developer_package_source_breakglass_required" in developer
assert "mad4b_developer_package_version_required" in developer
assert "mad4b_developer_package_overwrite_denied" in developer
assert "'--version=' . $version" in developer
assert "array( 'package', 'version', '_mad4b_approval_ticket_id' )" in developer
assert "WordPress.org-style plugin slug" in developer
assert "'maxLength' => 191" in developer
for readonly_family in ["'plugin' => array( 'list', 'status', 'get'", "'theme'  => array( 'list', 'status', 'get'", "'core'   => array( 'version', 'check-update', 'verify-checksums'"]:
    assert readonly_family in developer, readonly_family
assert "mad4b_developer_package_activation_denied" in developer
assert "normal_filesystem_mutation_guard" in developer
assert "MAD4B_SCP_Policy::can_mutate_file" in developer
assert "mad4b_developer_filesystem_code_root_denied" in developer
assert "mad4b_developer_filesystem_code_mutation_denied" in developer
assert "'expected_absent' => array( 'type' => 'boolean'" in developer
assert "mad4b_developer_write_sha_required" in developer
assert "mad4b_developer_write_absence_confirmation_required" in developer
assert "mad4b_developer_file_unexpectedly_exists" in developer
assert "mad4b_developer_file_expectation_conflict" in developer
assert "$args[] = '--activate'" not in developer
for flag in ["'--exec'", "'--require'", "'--ssh'", "'--http'", "'--path'"]:
    assert flag in developer, flag
assert "permission_callback( $permission, $readonly, $name, $category )" in developer
assert "'_mad4b_approval_ticket_id'" in developer
assert "network_default_deny" in developer
assert "network_sandbox_binary" in developer
assert "bounded_execution_argv" in developer
assert "mad4b_developer_network_isolation_unavailable" in developer
assert "prlimit_binary" in developer
assert "DEFAULT_MEMORY_LIMIT_BYTES" in developer
assert "MAX_OPEN_FILES" in developer
assert "MAX_PROCESSES" in developer
assert "'resource_limiter_binary_present' => '' !== $prlimit" in host_caps
assert "'resource_limits_enforcement' => 'execution_proves_prlimit_or_fails_closed'" in developer
assert "'network_sandbox_binary_present' => '' !== $sandbox" in host_caps
assert "self::runtime_gate( false, $input, false )" in developer
assert "secret_redaction_enabled" in developer
assert "proc_open" in developer
assert "public static function lint_workspace_php_file" in developer
assert "mad4b/developer-workspace-php-lint" in developer
assert "array( PHP_BINARY, '-l', $file )" in developer
workspace_lint = developer.split("public static function lint_workspace_php_file(", 1)[1]
assert "mad4b_developer_workspace_lint_site_authority_required" in workspace_lint
assert "mad4b_developer_workspace_lint_runtime_not_ready" in workspace_lint
assert "mad4b_developer_workspace_lint_web_root_denied" in workspace_lint
assert "mad4b_developer_workspace_lint_escape" in workspace_lint
assert "mad4b_developer_workspace_lint_runtime_not_ready" in developer
assert "MAD4B_SCP_Developer_Runtime::lint_workspace_php_file( $absolute, $project )" in workspace
assert "private static function php_token_parse" in workspace
assert "token_get_all( $code )" in workspace
assert "mad4b_developer_workspace_php_primitive_denied" in workspace
assert "$token_guard = self::php_token_parse( $source, $file['path'] );" in workspace
assert "wp eval" not in developer.lower() or "'eval'" in developer

# Developer Workspace is the governed source-code path: author outside web roots,
# bind every batch to an exact manifest and promote only after lint/backup/readback.
for marker in [
    "const CONTRACT = 'mad4b.developer-workspace.v1'",
    "const PROMOTION_PLAN_CONTRACT = 'mad4b.developer-workspace-promotion-plan.v1'",
    "const PROMOTION_CONTRACT = 'mad4b.developer-workspace-promotion.v1'",
    "mad4b/developer-workspace-status",
    "mad4b/developer-workspace-read",
    "mad4b/developer-workspace-apply",
    "mad4b/developer-workspace-promote",
    "MAD4B_SCP_Policy::prepare_backup_root()",
    "mad4b_developer_workspace_web_exposed",
    "expected_manifest_sha256",
    "expected_workspace_manifest_sha256",
    "expected_installed_manifest_sha256",
    "expected_plan_sha256",
    "promotion_plan_sha256",
    "mad4b_developer_workspace_promotion_plan_changed",
    "mad4b_developer_workspace_target_manifest_stale",
    "mad4b_developer_workspace_target_absence_confirmation_required",
    "snapshot_project",
    "restore_snapshot",
    "lint_php_files",
    "Plugin_Upgrader",
    "overwrite_package",
    "backup_installed_plugin",
    "rollback_plugin",
    "verify_installed",
    "readback_verified",
    "installed_manifest_sha256",
    "MAD4B_SCP_Developer_Runtime::lint_workspace_php_file",
    "exact_grant",
    "MAD4B_MCP_DEVELOPER_WORKSPACE_ROOT",
    "wordpress_parent_default",
    ".mad4b-developer-workspaces",
    "workspace_root( $create = false )",
    "addon_registry_state",
    "unregistered_development_candidate",
    "production_promotion_authorized' => false",
    "breakglass_authorized' => false",
]:
    assert marker in workspace, marker

for forbidden in [
    "shell_exec(",
    "eval(",
    "database-raw-query",
    "developer-breakglass-shell",
    "developer-breakglass-wp-eval",
]:
    assert forbidden not in workspace, "Developer Workspace leaked forbidden primitive: " + forbidden

assert "class-mad4b-scp-developer-workspace.php" in plugin
assert "MAD4B_SCP_Developer_Workspace::tool_names()" in developer
assert "'mad4b/developer-workspace-apply' === $ability_name" in impact
assert "'development_source'" in impact
assert "'protected_workspace'" in impact
assert "if ( 'mad4b/developer-workspace-apply' === (string) $ability_name ) return true;" in impact
ai_approval = (inc / "class-mad4b-scp-ai-approval.php").read_text(encoding="utf-8")
assert "$bounded_developer_ticket" in ai_approval
assert "ai_approval_developer_executor_separation_required" in ai_approval
assert "developer_executor_separation_required' => true" in ai_approval
assert "ai_approval_developer_promotion_plan_digest_invalid" in ai_approval
assert "ai_approval_developer_promotion_workspace_digest_invalid" in ai_approval
assert "ai_approval_developer_promotion_installed_digest_invalid" in ai_approval
assert "array( 'mad4b/developer-workspace-apply', 'mad4b/developer-workspace-promote' )" in ai_approval
assert "'mad4b/developer-workspace-promote' === $ability_name" in impact
assert "'certified_package'" in impact
assert "'development_promotion'" in impact
assert "array( 'mad4b/developer-workspace-apply', 'mad4b/developer-workspace-promote' )" in impact
assert "0 === strpos( $ability_name, 'mad4b/developer-' ) && ! $bounded_developer_ai" in impact

# Read-only Workspace status/planning must not create durable state or clear
# persistent plugin-update transients.
status_body = workspace.split("public static function status", 1)[1].split("public static function read", 1)[0]
plan_body = workspace.split("public static function promote_plan", 1)[1].split("public static function apply", 1)[0]
for read_body in [status_body, plan_body]:
    assert "workspace_root( true )" not in read_body
    assert "wp_mkdir_p(" not in read_body
    assert "prepare_backup_root()" not in read_body
assert "wp_clean_plugins_cache( true )" not in plan_body
assert "wp_clean_plugins_cache( false )" in plan_body
assert "'workspace_exists' => false" in status_body

# No direct PHP eval()/shell_exec()/system()/passthru() execution primitive.
for pattern in [
    r"(?<![A-Za-z0-9_])eval\s*\(",
    r"(?<![A-Za-z0-9_])shell_exec\s*\(",
    r"(?<![A-Za-z0-9_])system\s*\(",
    r"(?<![A-Za-z0-9_])passthru\s*\(",
    r"(?<![A-Za-z0-9_])assert\s*\(",
    r"(?<![A-Za-z0-9_])exec\s*\(",
    r"(?<![A-Za-z0-9_])popen\s*\(",
]:
    assert re.search(pattern, developer) is None, pattern

# Runtime execution tools and authority bootstrap must not be projected
# into the normal ChatGPT catalog.
start = servers.index("public static function chatgpt_tools")
end = servers.index("private static function surface_for_server", start)
chatgpt = servers[start:end]
assert "developer-runtime-status" not in chatgpt
for direct_workspace_tool in ["developer-workspace-status", "developer-workspace-read", "developer-workspace-promote-plan", "developer-workspace-apply", "developer-workspace-promote"]:
    assert direct_workspace_tool not in chatgpt, direct_workspace_tool
assert "self::core_tools( 'mad4b-developer' )" not in chatgpt
assert "self::core_tools( 'mad4b-developer-breakglass' )" not in chatgpt
assert "array_diff( $tools, MAD4B_SCP_Developer_Authority::enrollment_tools() )" in chatgpt

# The normal Developer plane may be reached from the same compact ChatGPT app
# only through the bounded dispatcher; direct Developer tools remain unmounted.
for dispatcher in [
    "mad4b/developer-discover",
    "mad4b/developer-info",
    "mad4b/developer-execute",
]:
    assert dispatcher in abilities, dispatcher
    assert dispatcher in servers, dispatcher
for direct_tool in [
    "mad4b/developer-wp-cli",
    "mad4b/developer-filesystem",
    "mad4b/developer-package-install",
]:
    assert f"'{direct_tool}'" not in chatgpt, direct_tool
assert "'mad4b/developer-execute'" in servers
assert "developer-dispatch" in abilities
assert "generic_remote_admin'] = false" in abilities
assert "production_mutation_allowed'] = false" in abilities
assert "breakglass_allowed'] = false" in abilities
assert "public function can_developer_dispatch" in abilities
assert "public function developer_execute" in abilities
assert "MAD4B_SCP_Transport_Context::with_developer_dispatch_target" in abilities
assert "public static function approval_lane" in preparation_bridge
assert "MAD4B_SCP_Developer_Preparation_Bridge::approval_lane(" in abilities
assert "MAD4B_SCP_Impact_Policy::classify" in preparation_bridge
assert "production_mutation' => false" in abilities
assert "breakglass_authorized' => false" in abilities

authority_tools = [
    "mad4b/developer-authority-status",
    "mad4b/developer-authority-plan",
    "mad4b/developer-authority-apply",
    "mad4b/developer-authority-disable",
    "mad4b/developer-breakglass-authority-plan",
    "mad4b/developer-breakglass-authority-apply",
]
for tool in authority_tools:
    assert tool in authority, tool
assert "class-mad4b-scp-developer-authority.php" in servers
assert "MAD4B_SCP_Developer_Authority::enrollment_tools()" in servers
assert "mad4b.developer-authority.v1" in authority
assert "self::$booted || ! function_exists( 'add_action' )" in authority
assert "PROVISION MAD4B DEVELOPER AGENT" in authority
assert "PROVISION MAD4B DEVELOPER BREAKGLASS" in authority
assert "DISABLE MAD4B DEVELOPER AGENT" in authority
assert "production_allowed' => false" in authority
assert "expected_plan_sha256" in authority
assert "expected_source_commit_sha" in authority
assert "expected_site_uuid" in authority
assert "expected_profile_revision" in authority
assert "expected_profile_digest" in authority
assert "remove_filter( 'wp_register_ability_args', $augment" in authority
assert "MAD4B_SCP_Staging_Write_Authority', 'augment_write_ability" in authority
assert "mad4b_scp_developer_kill_switch" in authority
assert "configuration_snapshot" in authority
assert "restore_configuration" in authority
assert "force_fail_closed" in authority
assert "mad4b/developer-authority-rollback" in authority
assert "completion_audit_failed" in authority
assert "rollback_incomplete" in authority
assert "strict_grant_inventory" in authority
assert "unexpected_allow_grant:" in authority
assert "non_exact_environment_allow:" in authority
assert "duplicate_exact_allow:" in authority
assert "effective_deny:" in authority
assert "wildcard_grant:" in authority
assert "'ready' => $ready" in authority
assert "get_agent_by_slug" in registry
assert "Existing subject binding could not be re-enabled." in registry
assert "array( 'status' => 'enabled', 'label' => sanitize_text_field( $label )" in registry
assert "mad4b_scp_allow_developer_breakglass_grant_creation" in registry
assert "'mad4b-developer', 'mad4b-developer-breakglass'" in transport


# Developer transport must be first-class but isolated from the operational resource.
assert "array( 'mad4b-read', 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-content', 'mad4b-write', 'mad4b-admin', 'mad4b-developer', 'mad4b-developer-breakglass', 'mad4b-breakglass' )" in connection

for marker in [
    "'mad4b-developer' => array( 'MAD4B_SCP_Servers', 'can_developer_transport' )",
    "'mad4b-developer-breakglass' => array( 'MAD4B_SCP_Servers', 'can_developer_breakglass_transport' )",
    "return 'developer';",
    "return 'developer-breakglass';",
]:
    assert marker in connection, marker

for marker in [
    "const DEVELOPER_SCOPE = 'server:mad4b-developer'",
    "const DEVELOPER_BREAKGLASS_SCOPE = 'server:mad4b-developer-breakglass'",
    "home_url( '/wp-json/mcp/mad4b-developer' )",
    "home_url( '/wp-json/mcp/mad4b-developer-breakglass' )",
    "'subject_type' => $subject_type",
    "'oauth_developer'",
]:
    assert marker in oauth, marker

for source in [oauth_context, oauth_header, oauth_challenge]:
    assert "/mcp/mad4b-developer" in source
    assert "/mcp/mad4b-developer-breakglass" in source

derivation_marker = "hash( 'sha256', 'oauth-developer' . \"\\0\" ."
assert derivation_marker in authority
assert derivation_marker in oauth
for marker in [
    "public static function chatgpt_dispatch_identity",
    "mad4b:authority:step-up",
    "mcp_developer_dispatch",
    "public static function chatgpt_dispatch_scope_allowed",
    "MAD4B_SCP_Transport_Context::developer_dispatch_target_matches",
    "production_authorized' => false",
    "breakglass_authorized' => false",
]:
    assert marker in authority, marker
for marker in [
    "private static $request_subject_override = array();",
    "public static function with_request_subject_override",
    "'oauth_developer' !== $subject_type",
    "'mcp_developer_dispatch' !== $origin",
    "finally",
]:
    assert marker in identity, marker
for marker in [
    "private static $developer_dispatch_target = '';",
    "public static function with_developer_dispatch_target",
    "public static function developer_dispatch_target_matches",
    "MAD4B_SCP_Developer_Authority::chatgpt_dispatch_identity()",
    "MAD4B_SCP_Identity_Context::with_request_subject_override",
    "mad4b_developer_dispatch_breakglass_denied",
]:
    assert marker in transport, marker
assert "'subject_type' => $subject_type" in oauth
assert "'oauth_developer'" in oauth
assert "'server:mad4b-developer'" in local_oauth
assert "'server:mad4b-developer-breakglass'" in local_oauth
assert "Developer resource requires exactly the normal Developer server scope." in local_oauth
assert "Developer Breakglass resource requires exactly the Breakglass server scope." in local_oauth
assert "'aud' => $resource" in local_oauth
assert "'resource' => $resource" in local_oauth

for marker in [
    "DEVELOPER_RESOURCE_PATH",
    "DEVELOPER_BREAKGLASS_RESOURCE_PATH",
    "authoritative_well_known_url( 'mad4b-developer' )",
    "authoritative_well_known_url( 'mad4b-developer-breakglass' )",
]:
    assert marker in compat, marker

assert "developer-breakglass-" in impact and "return 'exceptional'" in impact
assert "developer-" in impact and "return 'high'" in impact
assert "0 === strpos( $ability_name, 'mad4b/developer-' )" in impact
assert "human_only" in impact
assert "MAD4B_SCP_Authorization::claim_mutation" in auth
assert "MAD4B_SCP_Approval_Tickets::claim_exact" in auth
assert "MAD4B_SCP_Budgets::reserve" in auth
assert "finalize_execution_claim" in auth
assert "array( 'content', 'write', 'admin', 'breakglass', 'developer', 'developer-breakglass' )" in auth
assert "MAD4B_SCP_Developer_Authority::chatgpt_dispatch_scope_allowed" in auth
assert "'server_id' => array( 'type' => 'string', 'enum' => MAD4B_SCP_Servers::expected_server_ids() )" in governance
for marker in [
    "'mad4b-developer' === $server_id",
    "MAD4B_SCP_Developer_Authority::status()",
    "MAD4B_SCP_Developer_Runtime::tool_names( false )",
    "mad4b_remote_plan_developer_target_denied",
    "mad4b_remote_plan_developer_read_target_denied",
    "Developer approval planning may target only the normal Developer inventory; Breakglass is excluded.",
]:
    assert marker in planning, marker
assert "array( 'enrollment', 'developer-dispatch', 'write-dispatch' )" in write_authority
assert "MAD4B_SCP_Impact_Policy::ticket_class_for" in governance
assert "MAD4B_SCP_Approval_Tickets::create_pending" in governance
assert "class-mad4b-scp-developer-host-capabilities.php" in plugin
assert plugin.index("class-mad4b-scp-developer-host-capabilities.php") < plugin.index("class-mad4b-scp-developer-runtime.php")
assert "class-mad4b-scp-developer-runtime.php" in plugin
runtime_release_match = re.search(r"^release=(\d+\.\d+\.\d+(?:-rc\.\d+)?)$", runtime_build, re.M)
assert runtime_release_match, "runtime release marker missing"
runtime_release = runtime_release_match.group(1)
assert f"Version: {runtime_release}" in plugin
assert f"define( 'MAD4B_SCP_VERSION', '{runtime_release}' );" in plugin
assert "mad4b.developer-runtime.v1" in runbook
assert "mad4b.developer-authority.v1" in runbook
assert "PROVISION MAD4B DEVELOPER AGENT" in runbook
assert "DISABLE MAD4B DEVELOPER AGENT" in runbook
assert "No SQL, WP-CLI or manual database mutation is required for this bootstrap." in runbook
assert "Production execution is denied by code." in runbook

for marker in [
    "mad4b.developer-host-capabilities.v1",
    "normal_no_network_execution_ready",
    "workspace_php_lint_ready",
    "network_isolation_backend_certified",
    "capability_fingerprint",
    "resource_limiter_unavailable",
    "network_isolation_unavailable",
    "network_isolation_backend_uncertified",
    "root_execution_denied",
    "php_linter_unavailable",
]:
    assert marker in host_caps, marker
for marker in [
    "'host_capabilities_contract' => $host['contract']",
    "'host_capability_fingerprint' => $host['capability_fingerprint']",
    "'execution_readiness' => array(",
    "'host_capabilities' => $host",
    "MAD4B_SCP_Developer_Host_Capabilities::prlimit_binary()",
    "MAD4B_SCP_Developer_Host_Capabilities::network_sandbox_binary()",
]:
    assert marker in developer, marker

print("mad4b.developer-runtime-contract.v26: PASS")
