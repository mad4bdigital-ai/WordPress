from pathlib import Path

root = Path(__file__).resolve().parents[1]
parity = (root / 'includes' / 'class-mad4b-scp-remote-operation-parity.php').read_text(encoding='utf-8') + (Path(__file__).resolve().parents[1] / 'config/remote-operation-catalog.php').read_text(encoding='utf-8')
skills_lease = (root / 'includes' / 'class-mad4b-scp-managed-skills-lease.php').read_text(encoding='utf-8')
dispatch = (root / 'includes' / 'class-mad4b-scp-enrollment-dispatch.php').read_text(encoding='utf-8')
servers = (root / 'includes' / 'class-mad4b-scp-servers.php').read_text(encoding='utf-8') + (Path(__file__).resolve().parents[1] / 'includes/class-mad4b-scp-server-write-catalog.php').read_text(encoding='utf-8')
servers += (root / 'includes' / 'class-mad4b-scp-server-core-catalog.php').read_text(encoding='utf-8')
abilities = (root / 'includes' / 'class-mad4b-scp-abilities.php').read_text(encoding='utf-8')
registration_trait = (root / 'includes' / 'trait-mad4b-scp-abilities-registration.php').read_text(encoding='utf-8')
write_authority = (root / 'includes' / 'class-mad4b-scp-staging-write-authority.php').read_text(encoding='utf-8')
oauth = (root / 'includes' / 'class-mad4b-scp-oauth-resource-bridge.php').read_text(encoding='utf-8')
main = (root / 'mad4b-site-control-plane.php').read_text(encoding='utf-8')
perf = (root / 'includes' / 'class-mad4b-scp-admin-query-performance.php').read_text(encoding='utf-8')
qm_bridge = (root / 'includes' / 'class-mad4b-scp-query-monitor-evidence-bridge.php').read_text(encoding='utf-8')
generalization = (root.parents[2] / 'specs' / '007-content-intelligence-workflow-platform' / 'contracts' / 'generalization-rules.md').read_text(encoding='utf-8')
contract = (root.parents[2] / 'specs' / '007-content-intelligence-workflow-platform' / 'contracts' / 'remote-operation-parity-discoverability.md').read_text(encoding='utf-8')

for marker in [
    "MAD4B_SCP_Skill_Seeder::reconcile_batch(",
    "MAD4B_SCP_Skill_Seeder::observe_ready()",
    "'seed_cursor'",
    "'seed_accumulator'",
    "'state' => 'in_progress'",
]:
    if marker not in parity:
        raise SystemExit(f'missing checkpointed managed Skills convergence invariant: {marker}')

required_parity_markers = [
    "const CONTRACT = 'mad4b.remote-operation-parity.v1';",
    "const CATALOG_VERSION = 3;",
    "const STATUS_ABILITY = 'mad4b/remote-operation-parity-status';",
    "const DISCOVER_ABILITY = 'mad4b/operation-discover';",
    "const SKILLS_ABILITY = 'mad4b/reconcile-managed-skills';",
    "const FRONTEND_SAMPLE_ABILITY = 'mad4b/frontend-performance-sample-run';",
    "const BROWSER_ACCEPTANCE_ABILITY = 'mad4b/browser-acceptance-run';",
    "const BROWSER_ACCEPTANCE_RECEIPT_OPTION = 'mad4b_scp_browser_acceptance_receipt_v1';",
    "public static function browser_acceptance_receipt_status(",
    "mad4b.remote-browser-acceptance-receipt.v1",
    "browser_acceptance_receipt_persisted",
    "challenge_expires > ( time() + 120 )",
    "const PERFORMANCE_INDEX_ABILITY = 'mad4b/admin-query-performance-apply';",
    "const PERFORMANCE_RECONCILE_ABILITY = 'mad4b/admin-query-performance-reconcile';",
    "const QUERY_MONITOR_ATTRIBUTION_ABILITY = 'mad4b/query-monitor-db-attribution-bootstrap';",
    "const QUERY_MONITOR_ATTRIBUTION_CONFIRMATION = 'ENABLE STAGING QUERY MONITOR DB ATTRIBUTION';",
    "'query_monitor_db_attribution_bootstrap' => array(",
    "'staging_write_authority_convergence' => array(",
    "'remote_ability' => 'mad4b/staging-write-authority-convergence-apply'",
    "'remote_mode' => 'exact_write_only_convergence'",
    "'no-breakglass'",
    "'remote_mode' => 'exact_staging_instrumentation_bootstrap'",
    "public static function bootstrap_query_monitor_db_attribution( $input )",
    "'mad4b.remote-query-monitor-db-attribution-bootstrap.v1'",
    "const WORK_COMPLETE_ABILITY = 'mad4b/remote-operation-work-complete';",
    "'external_executor_work_completion' => array(",
    "'remote_ability' => self::WORK_COMPLETE_ABILITY",
    "'remote_mode' => 'leased_semantic_work_completion'",
    "const PERFORMANCE_RECONCILE_CONFIRMATION = 'RECONCILE STALE STAGING PERFORMANCE INDEXES';",
    "'generic_remote_admin' => false",
    "'production_mutation_allowed' => false",
    "'raw_shell_exposed' => false",
    "'raw_sql_exposed' => false",
    "'future_feature_discovery' => true",
    "'requires_prior_ability_name' => false",
    "'ability_hints' => $ability_hints",
    "'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 )",
    "'offset' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 500, 'default' => 0 )",
    "'next_offset' => $next_offset",
    "array_slice( $scored_matches, $offset, $limit, true )",
    "'include_ability_hints' => array( 'type' => 'boolean', 'default' => false )",
    "'contract' => 'mad4b.operation-discovery.v2'",
    "$include_ability_hints = ! empty( $input['include_ability_hints'] );",
    "$candidates = class_exists( 'MAD4B_SCP_Servers' )",
    "'truncated' => $truncated",
    "'total_match_count' => $total_match_count",
    "$row['discovery_score'] = $score;",
    "uasort( $scored_matches",
    "count( $query_tokens ) + 2",
    "MAD4B_SCP_Connector_Resilience::classify_exception( $e )",
    "'error_fingerprint' => hash( 'sha256'",
    "'discovery_federation' => array(",
    "'abilities' => 'mad4b/tool-discover'",
    "'addons' => 'mad4b/addon-registry-status'",
    "'capability_traits' => 'mad4b/capability-trait-resolve'",
    "'operational_state'",
    "'blockers'",
    "'next_action'",
    "private static function executor_recovery_action( $state )",
    "'browser_provider_waiting' => 'connect_certified_external_browser_executor'",
    "'wp_cron_disabled' => 'enable_wordpress_cron_or_external_cron_runner'",
    "'remote_ability_not_registered'",
    "'mount_required_provider_or_ability_then_refresh_catalog'",
    "'manual_only_count'",
    "'remote_parity_ready'",
    "'feature_id'",
    "'capability_tags'",
    "'status_ability'",
    "'authority_surface'",
    "'executor'",
    "'provider'",
    "'remote_mode'",
    "'production_policy'",
    "'human_decision_required'",
    "'remote_caller_role'",
    "registration_remote_caller_role_invalid",
    "array( 'operator', 'external_executor', 'owner', 'system' )",
    "apply_filters( 'mad4b_scp_remote_operation_catalog', $rows )",
    "$row['catalog_contract'] = self::CONTRACT;",
    "$row['catalog_version'] = self::CATALOG_VERSION;",
    "'registration_digest'",
    "'registrar_id'",
    "'source_plugin'",
    "'trust_class'",
    "'executor_available'",
    "'executor_state'",
    "'rejected_registrations'",
    "'rejected_registration_count'",
    "'external_browser_agent'",
    "external_registration_core_impersonation_denied",
    "certified_addon_pair_not_current",
    "certified_addon_provider_binding_mismatch",
    "MAD4B_SCP_Addon_Registry::execution_binding",
    "'execution_eligible'",
    "'addon_pair_fingerprint'",
    "'addon_certification_fingerprint'",
    "'wordpress_cron_maintenance_worker'",
    "'checkpointed_convergence'",
    "'durable_external_executor_request'",
    "'durable_signed_browser_acceptance'",
    "'durable_scheduled_operation'",
    "'synchronous_ddl' => false",
    "'pending_external_executor'",
    "'manual_interaction_required' => false",
    "const SKILLS_LOCK_TTL = 900;",
    "MAD4B_SCP_Managed_Skills_Lease::acquire(",
    "MAD4B_SCP_Managed_Skills_Lease::refresh(",
    "MAD4B_SCP_Managed_Skills_Lease::release(",
    "refresh_skills_lock",
    "private static function block_skills_job",
    "public static function managed_skills_reconciliation_status()",
    "public static function reconciliation_status( $operation_id )",
    "'mad4b.remote-managed-skills-reconciliation-status.v1'",
    "'lease_remaining_seconds'",
    "'blind_retry_allowed' => false",
    "'next_action'",
    "'mad4b_scp_remote_operation_reconciliation_status'",
    "did_action( 'wp_abilities_api_init' ) > 0",
    "foreach ( self::catalog() as $row )",
    "'mad4b-enrollment' !==",
    "empty( $row['remote_registered'] )",
    "empty( $row['execution_eligible'] )",
]
for marker in required_parity_markers:
    if marker not in parity:
        raise SystemExit(f'missing remote parity/discoverability invariant: {marker}')

frontend_status = parity.split('private static function frontend_sample_request_status()', 1)[1].split('public static function can_execute', 1)[0]
for marker in [
    'private static function exact_identity_matches',
    'private static function current_build_identity',
    "'current_build_match'",
    "'superseded_build'",
    "'superseded_by_identity'",
    "self::exact_identity_matches( $request_identity, $current_identity )",
    "self::persist_browser_request( $request )",
]:
    if marker not in parity:
        raise SystemExit(f'frontend sampling build-transition invariant missing: {marker}')
if frontend_status.index("'superseded_build'") > frontend_status.index("'expired_waiting_executor'"):
    raise SystemExit('stale-build frontend requests must be superseded before expiry handling')

frontend_collect = parity.split('public static function collect_frontend_samples( $input )', 1)[1].split('private static function persist_browser_acceptance_receipt', 1)[0]
for marker in [
    "'mad4b_frontend_sample_transition_persist_failed'",
    "self::exact_identity_matches( $current_identity, $input_identity )",
    "'A different browser sampling request for this exact build is already pending.'",
]:
    if marker not in frontend_collect:
        raise SystemExit(f'frontend sampling exact-build in-flight guard missing: {marker}')
if "['expected_identity']['source_commit_sha']" in frontend_collect.split("$same =", 1)[1].split("if ( $same )", 1)[0]:
    raise SystemExit('frontend sampling duplicate detection must compare the full exact-build identity, not source SHA only')

managed_skills_status = parity.split("public static function managed_skills_reconciliation_status()", 1)[1].split("public static function reconciliation_status", 1)[0]
for marker in (
    "MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status()",
    "$checkpoint_identity_current",
    "self::skills_identity_matches( $checkpoint_identity, $current_identity )",
    "self::skills_checkpoint_resume_policy( $checkpoint, $checkpoint_identity_current, $lock_active )",
    "'checkpoint_identity_current' => $checkpoint_identity_current",
    "'checkpoint_identity' => $checkpoint_identity",
    "'current_identity' => $current_identity",
    "'reconciliation_required' => ! $ready",
):
    if marker not in managed_skills_status:
        raise SystemExit("managed Skills status lost exact-build checkpoint freshness: " + marker)
if "&& $checkpoint_identity_current;" not in managed_skills_status:
    raise SystemExit("completed Skills checkpoint must not be ready unless it matches the current build")
resume_policy = parity.split("public static function skills_checkpoint_resume_policy(",1)[1].split("public static function managed_skills_reconciliation_status(",1)[0]
for marker in (
    "'stale_build_checkpoint'",
    "'awaiting_exact_resume'",
    "'running' === $status && false === $lock_active",
    "&& true === $identity_current && $valid_id && $valid_stage",
    "resume_same_operation_after_exact_authorization",
    "'blind_retry_allowed' => false",
    "'requires_fresh_exact_authorization' => true",
):
    if marker not in resume_policy:
        raise SystemExit("managed Skills resume policy lost fail-closed exact-build verification: " + marker)


for marker in (
    'private static function compare_and_swap_option(',
    "'option_value' => maybe_serialize( $expected )",
    'self::compare_and_swap_option( $option_name, $current, $next )',
    'self::compare_and_swap_option( $option_name, $current, null )',
    'mad4b_remote_skill_lock_heartbeat_raced',
    'mad4b_remote_skill_lock_reclaim_raced',
):
    if marker not in skills_lease:
        raise SystemExit('managed Skills lease lost atomic owner fencing: ' + marker)
if "delete_option( self::SKILLS_LOCK_OPTION" in parity or 'delete_option(' in skills_lease:
    raise SystemExit("direct delete_option Skills lock reclamation is ABA-unsafe; CAS option fencing is required")

for forbidden in [
    'shell_exec(',
    'exec(',
    'system(',
    'passthru(',
    'proc_open(',
    'eval(',
    'mad4b/database-raw-query',
    'wp_remote_get(',
]:
    if forbidden in parity:
        raise SystemExit(f'forbidden generic execution primitive in remote parity runtime: {forbidden}')

for ability in [
    'mad4b/remote-operation-parity-status',
    'mad4b/operation-discover',
]:
    read_catalog = servers.split("'mad4b-read' =>", 1)[1].split("'mad4b-chatgpt' =>", 1)[0]
    if ability not in read_catalog or "self::core_tools( 'mad4b-read' )" not in servers:
        raise SystemExit(f'{ability} must remain in the read discovery universe shared with ChatGPT')
    if "MAD4B_SCP_Capability_Descriptor_Registry::describe( $ability_name )" not in abilities or "'read' !== $row['lane']" not in abilities:
        raise SystemExit('Remote parity discovery must preserve governed read classification admission')

for ability in [
    'mad4b/reconcile-managed-skills',
    'mad4b/frontend-performance-sample-run',
    'mad4b/browser-acceptance-run',
    'mad4b/admin-query-performance-apply',
    'mad4b/admin-query-performance-reconcile',
    'mad4b/query-monitor-db-attribution-bootstrap',
    'mad4b/remote-operation-work-claim',
    'mad4b/remote-operation-work-complete',
]:
    if ability not in parity:
        raise SystemExit(f'{ability} missing from Remote Operation Parity enrollment inventory')

if "MAD4B_SCP_Remote_Operation_Parity::enrollment_abilities()" not in servers:
    raise SystemExit('bounded enrollment server is not sourced from Remote Operation Parity enrollment inventory')

for marker in [
    "private static function provider_for_enrollment_catalog_ability",
    "MAD4B_SCP_Remote_Operation_Parity::catalog()",
    "'certified_addon' !== $trust",
    "sanitize_key( (string) $row['provider'] )",
    "if ( 'mad4b-enrollment' === $server_id )",
    "self::provider_for_enrollment_catalog_ability( $ability_name )",
]:
    if marker not in servers:
        raise SystemExit(f'enrollment provider attribution invariant missing: {marker}')

enrollment_method = parity.split('public static function enrollment_abilities()', 1)[1].split('public static function register_abilities()', 1)[0]
if "self::catalog()" not in enrollment_method:
    raise SystemExit('enrollment mount does not derive future registered operations from the validated catalog')
if "did_action( 'wp_abilities_api_init' ) > 0" not in enrollment_method:
    raise SystemExit('dynamic enrollment mount must wait until the Ability registry is materialized')

write_start = servers.find("'mad4b-write' => array(")
admin_start = servers.find("'mad4b-admin' => array(", write_start + 1)
write_section = servers[write_start:admin_start] if write_start >= 0 and admin_start > write_start else ''
for dispatcher in [
    'mad4b/enrollment-discover',
    'mad4b/enrollment-info',
    'mad4b/enrollment-execute',
]:
    if dispatcher in write_section:
        raise SystemExit(f'{dispatcher} unexpectedly entered normal governed-write candidates')

for ability in [
    'mad4b/reconcile-managed-skills',
    'mad4b/frontend-performance-sample-run',
    'mad4b/browser-acceptance-run',
    'mad4b/admin-query-performance-apply',
    'mad4b/admin-query-performance-reconcile',
    'mad4b/query-monitor-db-attribution-bootstrap',
    'mad4b/remote-operation-work-claim',
    'mad4b/remote-operation-work-complete',
]:
    if ability in write_section:
        raise SystemExit(f'{ability} unexpectedly entered normal governed-write inventory')

if "class-mad4b-scp-remote-operation-parity.php" not in main:
    raise SystemExit('remote operation parity runtime is not loaded by the plugin')
if "class-mad4b-scp-enrollment-dispatch.php" not in main:
    raise SystemExit('bounded enrollment dispatcher is not loaded by the plugin')

required_dispatch_markers = [
    "const CONTRACT = 'mad4b.chatgpt-enrollment-dispatch.v1'",
    "const DISCOVER_ABILITY = 'mad4b/enrollment-discover'",
    "const INFO_ABILITY = 'mad4b/enrollment-info'",
    "const EXECUTE_ABILITY = 'mad4b/enrollment-execute'",
    "MAD4B_SCP_Remote_Operation_Parity::catalog()",
    "MAD4B_SCP_Remote_Operation_Parity::enrollment_abilities()",
    "'mad4b-enrollment' !==",
    "human_decision_required",
    "remote_caller_role",
    "'operator' !==",
    "'deny' !==",
    "remote_parity_ready",
    "execution_eligible",
    "remote_registered",
    "expected_registration_digest",
    "expected_dispatch_policy_digest",
    "expected_input_schema_sha256",
    "dispatch_policy_digest",
    "MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE",
    "verified_bearer_has_scope",
    "verified_bearer_client_is",
    "MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID",
    "generic_raw_sql_breakglass_enabled",
    "production_mutation_allowed' => false",
    "breakglass_included' => false",
    "human_decision_operations_excluded' => true",
    "MAD4B_SCP_Servers::ability_is_mounted( 'mad4b-enrollment'",
    "'mad4b_enrollment_dispatch_target_surface_mismatch'",
    "'mad4b_enrollment_dispatch_generic_admin_denied'",
    "'mad4b_enrollment_dispatch_target_production_denied'",
    "'mutation_evidence_source'",
    "'target_result'",
    "'not_reported'",
    "private static function query_matches",
    "PREG_SPLIT_NO_EMPTY",
    "self::query_matches( $query, $haystack )",
]
# The compact Enrollment dispatcher must never call its nested mutation
# directly: it requires the parent-bound, one-time child operation fence.
for marker in (
    "MAD4B_SCP_Execution_Fence::with_governed_child(",
    "'mad4b_enrollment_dispatch_child_fence_unavailable'",
    "'enrollment_dispatch'",
):
    if marker not in dispatch:
        raise SystemExit("enrollment nested mutation lost governed child permit: " + marker)
if "$result = $ability->execute( $params );" in dispatch:
    raise SystemExit("enrollment dispatcher executes a nested mutation without a governed child fence")

for marker in required_dispatch_markers:
    if marker not in dispatch:
        raise SystemExit(f'missing bounded enrollment dispatcher invariant: {marker}')

for forbidden in [
    'shell_exec(',
    'exec(',
    'system(',
    'passthru(',
    'proc_open(',
    'eval(',
    'mad4b/database-raw-query',
]:
    if forbidden in dispatch:
        raise SystemExit(f'forbidden generic execution primitive in enrollment dispatcher: {forbidden}')

for marker in [
    "'mad4b/enrollment-discover'",
    "'mad4b/enrollment-info'",
    "'mad4b/enrollment-execute'",
    "MAD4B_SCP_Enrollment_Dispatch::can_execute",
    "MAD4B_SCP_Enrollment_Dispatch::discover",
    "MAD4B_SCP_Enrollment_Dispatch::info",
    "MAD4B_SCP_Enrollment_Dispatch::execute",
    "MAD4B_SCP_Remote_Operation_Parity::reconciliation_status( $operation_id )",
    "'mad4b.chatgpt-enrollment-mutation-reconciliation.v1'",
    "'blind_retry_allowed' => false",
]:
    if marker not in abilities:
        raise SystemExit(f'canonical core Enrollment dispatcher invariant missing: {marker}')
# Ability registration and its schemas were extracted into the first-party
# registration Trait. Preserve the actual loader/use/call and exact required
# enrollment pin fields. A fixture-only string elsewhere is not sufficient.
for marker in (
    "require_once __DIR__ . '/trait-mad4b-scp-abilities-registration.php';",
    "use MAD4B_SCP_Abilities_Registration_Trait;",
    "$this->register_source_abilities();",
):
    if marker not in abilities:
        raise SystemExit(f"core Enrollment registration Trait not loaded: {marker}")
for marker in (
    "trait MAD4B_SCP_Abilities_Registration_Trait",
    "private function register_source_abilities()",
    "$this->add( 'mad4b/enrollment-execute'",
    "'expected_registration_digest' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64",
    "'expected_dispatch_policy_digest' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64",
    "'expected_input_schema_sha256' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64",
    "array( 'operation_id', 'expected_registration_digest', 'expected_dispatch_policy_digest', 'expected_input_schema_sha256' )",
):
    if marker not in registration_trait:
        raise SystemExit(f"core Enrollment registration Trait missing exact pin: {marker}")

if "MAD4B_SCP_Enrollment_Dispatch::boot();" in dispatch:
    raise SystemExit('Enrollment policy helper must not self-register abilities after core dispatcher adoption')

for marker in [
    "$mcp_meta = array( 'public' => false, 'type' => 'tool' );",
    "$mcp_meta['surface'] = 'enrollment';",
    "$mcp_meta['generic_remote_admin'] = false;",
    "$mcp_meta['production_mutation_allowed'] = false;",
    "'mcp' => $mcp_meta",
]:
    if marker not in abilities:
        raise SystemExit(f'core Enrollment dispatcher lost explicit enrollment authority metadata: {marker}')

augment = write_authority.split('public static function augment_write_ability', 1)[1].split('public static function reconciliation_plan', 1)[0]
for marker in [
    "$mcp_surface = isset( $mcp['surface'] ) ? sanitize_key( (string) $mcp['surface'] ) : '';",
    "if ( in_array( $mcp_surface, array( 'enrollment', 'developer-dispatch', 'write-dispatch' ), true ) ) return $args;",
]:
    if marker not in augment:
        raise SystemExit(f'Enrollment dispatcher is no longer isolated from governed-write augmentation: {marker}')
guard_index = augment.find("if ( in_array( $mcp_surface, array( 'enrollment', 'developer-dispatch', 'write-dispatch' ), true ) ) return $args;")
approval_index = augment.find("self::APPROVAL_INPUT_KEY")
authority_index = augment.find("mad4b_governed_write_authority")
if min(guard_index, approval_index, authority_index) < 0 or guard_index > approval_index or guard_index > authority_index:
    raise SystemExit('Enrollment authority isolation must execute before governed-write approval/NHI metadata is added')
for marker in [
    "'mad4b/enrollment-discover', 'mad4b/enrollment-info', 'mad4b/enrollment-execute'",
    "public static function chatgpt_dispatch_transport_tools()",
    "$tools = array( 'mad4b/write-execute', 'mad4b/developer-execute', 'mad4b/enrollment-execute' );",
    "array_merge( self::chatgpt_dispatch_transport_tools(), $step_up )",
]:
    if marker not in servers:
        raise SystemExit(f'compact ChatGPT Enrollment projection invariant missing: {marker}')

if "MAD4B_SCP_Enrollment_Dispatch::EXECUTE_ABILITY" not in oauth:
    raise SystemExit('OAuth resource bridge does not advertise authority step-up when enrollment dispatch is available')

for marker in [
    "public static function chatgpt_direct_step_up_tools()",
    "public static function can_execute_chatgpt_direct_step_up",
    "'chatgpt_direct_step_up' => true",
    "'chatgpt_direct_step_up' => (bool) $chatgpt_direct_step_up",
    "external_registration_direct_chatgpt_step_up_denied",
    "MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE",
    "MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID",
]:
    if marker not in parity:
        raise SystemExit(f'semantic direct ChatGPT step-up invariant missing: {marker}')

semantic_projection = servers.split("public static function chatgpt_tools()", 1)[1].split("private static function chatgpt_internal_enrollment_mutations()", 1)[0]
for marker in [
    "MAD4B_SCP_Governed_Ability_Census::structural_step_up()",
    "public static function chatgpt_reviewed_direct_step_up_tools()",
    "$step_up = self::chatgpt_reviewed_direct_step_up_tools();",
]:
    if marker not in servers:
        raise SystemExit(f'compact ChatGPT semantic step-up projection missing: {marker}')

if "public static function chatgpt_tools()" not in dispatch:
    raise SystemExit('Enrollment dispatcher does not explicitly advertise its compatibility transport for OAuth step-up discovery')

enrollment_target = abilities.split("private function governed_enrollment_target(", 1)[1].split("public function can_enrollment_dispatch(", 1)[0]
if "MAD4B_SCP_Remote_Operation_Parity::enrollment_abilities()" not in enrollment_target:
    raise SystemExit("Core Enrollment target allowlist is not sourced from Remote Operation Parity")
for forbidden in [
    "MAD4B_SCP_Servers::core_tools( 'mad4b-enrollment' )",
    "MAD4B_SCP_Servers::external_write_tools()",
    "MAD4B_SCP_Full_Staging_Authority",
    "MAD4B_SCP_Developer_Authority",
]:
    if forbidden in enrollment_target:
        raise SystemExit(f'Core Enrollment target widened beyond bounded parity inventory: {forbidden}')
enrollment_permission = abilities.split("public function can_enrollment_dispatch(", 1)[1].split("public function enrollment_discover(", 1)[0]
if "MAD4B_SCP_Policy::can_mutate()" in enrollment_permission:
    raise SystemExit("Enrollment dispatcher must not depend on normal governed-write mutation readiness")
if "MAD4B_SCP_Enrollment_Dispatch::can_execute" not in enrollment_permission:
    raise SystemExit("Core Enrollment permission path must delegate to hardened Enrollment policy helper")
if "MAD4B_SCP_Remote_Operation_Parity::can_execute(" not in enrollment_permission:
    raise SystemExit("Core Enrollment permission path must retain Remote Operation Parity authority checks")

claim_catalog = parity.split("'external_executor_work_claim' => array(", 1)[1].split("'external_executor_work_completion' => array(", 1)[0]
complete_catalog = parity.split("'external_executor_work_completion' => array(", 1)[1].split("'brand_context_materialization_reconciliation' => array(", 1)[0]
if "'remote_caller_role' => 'external_executor'" not in claim_catalog:
    raise SystemExit('external work claim must remain external-executor scoped')
if "'remote_caller_role' => 'external_executor'" not in complete_catalog:
    raise SystemExit('external work completion must remain external-executor scoped')
skills_catalog = parity.split("'managed_skills_reconciliation' => array(", 1)[1].split("'frontend_performance_sampling' => array(", 1)[0]
frontend_catalog = parity.split("'frontend_performance_sampling' => array(", 1)[1].split("'browser_acceptance_execution' => array(", 1)[0]
browser_catalog = parity.split("'browser_acceptance_execution' => array(", 1)[1].split("'external_executor_work_claim' => array(", 1)[0]
if "'remote_caller_role' => 'operator'" not in skills_catalog:
    raise SystemExit('managed Skills reconciliation must remain operator scoped')
if "'remote_caller_role' => 'operator'" not in frontend_catalog:
    raise SystemExit('Frontend sample request must remain operator scoped')
if "'remote_caller_role' => 'operator'" not in browser_catalog:
    raise SystemExit('Browser Acceptance request must remain operator scoped')
for marker in (
    "'authority_surface' => 'mad4b-enrollment'",
    "'executor' => 'external_browser_agent'",
    "'production_policy' => 'deny'",
    "'human_decision_required' => false",
    "self::BROWSER_ACCEPTANCE_ABILITY",
):
    if marker not in browser_catalog:
        raise SystemExit('Browser Acceptance catalog lost bounded remote parity invariant: ' + marker)

for marker in [
    'public static function enqueue_explicit(',
    'public static function run_scheduled_apply(',
    "const CRON_HOOK = 'mad4b_scp_admin_query_performance_async';",
    "MAD4B_SCP_Audit::record(",
    "wp_schedule_single_event(",
    "mad4b_admin_query_performance_cron_disabled",
    "const JOB_LOCK_OPTION = 'mad4b_scp_admin_query_performance_job_lock_v1';",
    "acquire_job_lock",
    "release_job_lock",
    "mad4b_admin_query_performance_lock_reclaim_raced",
    "mad4b_admin_query_performance_queue_required",
    "const JOB_RUNNING_TTL = 1800;",
    "public static function reconcile_stale_job(",
    "mad4b_admin_query_performance_reconciliation_required",
    "'blind_retry_allowed' => false",
]:
    if marker not in perf:
        raise SystemExit(f'performance maintenance lacks durable queued execution invariant: {marker}')

if "self::apply_explicit();" in perf.split("public static function handle_explicit_apply()", 1)[1].split("public static function maintenance_job_status()", 1)[0]:
    raise SystemExit('wp-admin performance action must enqueue maintenance instead of running DDL synchronously')

direct_apply = perf.split("public static function apply_explicit()", 1)[1].split("public static function maybe_ensure_staging_indexes()", 1)[0]
if "apply_indexes()" in direct_apply:
    raise SystemExit("legacy apply_explicit path must never execute DDL synchronously")
maybe_apply = perf.split("public static function maybe_ensure_staging_indexes()", 1)[1].split("private static function apply_indexes()", 1)[0]
if "apply_indexes()" in maybe_apply:
    raise SystemExit("maybe_ensure_staging_indexes must remain queue-only")
worker = perf.split("public static function run_scheduled_apply(", 1)[1].split("private static function audit_job(", 1)[0]
if "$result = self::apply_indexes();" not in worker:
    raise SystemExit("private performance DDL must be reachable only from the scheduled worker")

if "apply_indexes()" in perf.split("public static function reconcile_stale_job(", 1)[1].split("public static function enqueue_explicit(", 1)[0]:
    raise SystemExit("stale performance reconciliation must never execute or retry DDL")

for marker in [
    "public static function db_attribution_status()",
    "public static function enable_db_attribution_explicit()",
    "'conflicting_db_dropin'",
    "@fopen( $dropin, 'x' )",
    "'foreign_dropin_replaced' => false",
    "'staging' !== (string) $status['environment']",
]:
    if marker not in qm_bridge:
        raise SystemExit(f'Query Monitor governed attribution bootstrap invariant missing: {marker}')

remote_qm = parity.split("public static function bootstrap_query_monitor_db_attribution( $input )", 1)[1].split("public static function reconcile_performance_indexes( $input )", 1)[0]
for marker in [
    "self::assert_exact_build( $input )",
    "MAD4B_SCP_Query_Monitor_Evidence_Bridge::enable_db_attribution_explicit()",
    "'production_mutation' => false",
    "'foreign_dropin_replaced' => false",
]:
    if marker not in remote_qm:
        raise SystemExit(f'Remote Query Monitor attribution bootstrap lost bounded invariant: {marker}')
if "file_put_contents(" in remote_qm or "$wpdb" in remote_qm:
    raise SystemExit("Remote Query Monitor operation must delegate to the bounded bridge instead of implementing generic filesystem/database mutation")


if 'One service, many frontends' not in generalization:
    raise SystemExit('generalization contract lost one-service-many-frontends rule')

for marker in [
    'Remote parity by default',
    'No generic remote-admin fallback',
    'Discoverability',
    'Future feature onboarding',
    'Human decisions remain human',
    'External browser work claim/completion',
]:
    if marker not in contract:
        raise SystemExit(f'remote parity contract missing policy section: {marker}')

# The full onboarding chain must be discoverable with exact pre-registered
# Abilities. Registration is metadata only and MUST NOT confer write grants.
for operation_id, ability in {
    'google_grant_health': 'context/google-drive-status',
    'google_pending_revocation_recovery': 'mad4b/google-revocation-retry',
    'brand_context_governed_source_registration': 'context/governed-source-upsert',
    'brand_context_source_scan': 'context/source-scan-apply',
    'brand_context_owner_review': 'context/remote-owner-review-apply',
    'brand_core_publication_readiness': 'context/brand-core-coverage',
    'content_post_intake_plan': 'mad4b/aci01-intake-preview',
    'content_post_job_begin': 'mad4b/content-job-create',
    'content_post_draft_creation': 'mad4b/content-create-post',
    'content_post_publication_transition': 'mad4b/content-update-post',
    'content_post_publication_verification': 'mad4b/content-get-post',
}.items():
    if f"'{operation_id}' => array(" not in parity:
        raise SystemExit(f'governed lifecycle operation missing from dynamic discovery: {operation_id}')
    if f"'remote_ability' => '{ability}'" not in parity:
        raise SystemExit(f'governed lifecycle remote Ability not registered: {ability}')

if "'site_administrator' === $role && $admin_read_only" not in parity:
    raise SystemExit('staging admin read discovery exception not source-owned or explicit')
for needle in [
    "'mad4b-read' === (string) $row['authority_surface']",
    "'deny' === (string) $row['production_policy']",
    "'core' === (string) $row['trust_class']",
    "'mad4b-core' === (string) $row['registrar_id']",
    "external_registration_core_impersonation_denied",
]:
    if needle not in parity:
        raise SystemExit(f'remote discovery safety guard regressed: {needle}')

print('mad4b.remote-operation-parity.v1: PASS')
