from pathlib import Path

root = Path(__file__).resolve().parents[1]
admin = (root / 'includes/class-mad4b-scp-approval-decision-admin.php').read_text(encoding='utf-8')
plugin = (root / 'includes/class-mad4b-scp-plugin.php').read_text(encoding='utf-8')
tickets = (root / 'includes/class-mad4b-scp-approval-tickets.php').read_text(encoding='utf-8')
repository = (root / 'includes/class-mad4b-scp-approval-repository.php').read_text(encoding='utf-8')
planner = (root / 'includes/class-mad4b-scp-staging-write-planning-guard.php').read_text(encoding='utf-8')
servers = (root / 'includes/class-mad4b-scp-servers.php').read_text(encoding='utf-8') + (root / 'includes/class-mad4b-scp-server-core-catalog.php').read_text(encoding='utf-8')
handoff = (root / 'includes/adapters/class-mad4b-scp-approval-handoff-adapter.php').read_text(encoding='utf-8')
ai_approval = (root / 'includes/class-mad4b-scp-ai-approval.php').read_text(encoding='utf-8')
impact_policy = (root / 'includes/class-mad4b-scp-impact-policy.php').read_text(encoding='utf-8')
main = (root / 'mad4b-site-control-plane.php').read_text(encoding='utf-8')

required_admin = [
    "const CONTRACT = 'mad4b.approval-decision-admin.v2'",
    "add_action( 'admin_post_' . self::ACTION",
    "add_action( 'admin_init', array( __CLASS__, 'protect_read_model_hot_path' ), 0 )",
    "public static function protect_read_model_hot_path()",
    "remove_action( 'admin_init', array( 'MAD4B_SCP_Plugin', 'prime_admin_mcp_runtime' ), 1 )",
    "remove_action( 'admin_init', array( 'MAD4B_SCP_Plugin', 'reconcile_authority_on_mad4b_admin' ), 20 )",
    "MAD4B_SCP_Policy::can_approve_mutations()",
    "check_admin_referer( self::nonce_action",
    "MAD4B_SCP_Site_Profile::origin_enrolled()",
    "MAD4B_SCP_Site_Profile::write_enabled()",
    "'site_uuid'",
    "'site_profile_revision'",
    "'site_profile_digest'",
    "'mutation' !==",
    "'mad4b-write' !==",
    "'mad4b/database-raw-query'",
    "expected_payload_sha256",
    "expected_candidate_sha",
    "expected_build_fingerprint",
    "MAD4B_SCP_Schema::critical_ready()",
    "MAD4B_SCP_Approval_Tickets::candidate_binding_from_ticket",
    "MAD4B_SCP_Approval_Tickets::decide_pending",
    "MAD4B_SCP_Staging_Write_Authority::is_write_ability",
    "MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write'",
    "prepare_authority_runtime_after_validation",
    "rest_get_server()",
    "MAD4B_SCP_MCP_Registration_Rescue::reconcile( 'admin_approval_decision' )",
    "MAD4B_SCP_Live_Truth::current_authority_status()",
]
missing = [marker for marker in required_admin if marker not in admin]
if missing:
    raise SystemExit('Missing tenant-bound Approval Console invariant: ' + ' | '.join(missing))

for forbidden in [
    "const STAGING_HOST", 'staging.egypttourgates.com', 'egypttourgates.com'
]:
    if forbidden in admin:
        raise SystemExit('Approval decision runtime retained ETG-specific authority: ' + forbidden)

forbidden_admin = [
    "wp_register_ability(", "mad4b/approval-decision", "MAD4B_SCP_Mutation_Manager",
    "call_user_func(", "execute_callback", "mad4b/database-update", "mad4b/filesystem-write",
]
found = [marker for marker in forbidden_admin if marker in admin]
if found:
    raise SystemExit('Human decision console gained target-execution or MCP authority: ' + ' | '.join(found))

# GET remains a read-model surface and removes expensive authority lifecycle hooks.
protect_start = admin.index('public static function protect_read_model_hot_path')
protect_end = admin.index('public static function register_page', protect_start)
protect_body = admin[protect_start:protect_end]
for required in [
    "'GET' !== strtoupper",
    "self::PAGE_SLUG !== $page",
    "remove_action( 'admin_init', array( 'MAD4B_SCP_Plugin', 'prime_admin_mcp_runtime' ), 1 )",
    "remove_action( 'admin_init', array( 'MAD4B_SCP_Plugin', 'reconcile_authority_on_mad4b_admin' ), 20 )",
]:
    if required not in protect_body:
        raise SystemExit('Approval GET hot-path guard regressed: ' + required)
for forbidden in ['rest_get_server(', '::reconcile()', 'decide_pending(', 'MAD4B_SCP_Mutation_Manager']:
    if forbidden in protect_body:
        raise SystemExit('Approval GET hot-path guard gained side effects: ' + forbidden)

handler_start = admin.index('public static function handle_admin_post')
handler_end = admin.index('public static function render_page', handler_start)
handler_body = admin[handler_start:handler_end]
if handler_body.index('check_admin_referer( self::nonce_action') > handler_body.index('self::decide( $request )'):
    raise SystemExit('Approval admin-post can enter decision logic before nonce validation')

decide_start = admin.index('public static function decide')
decide_end = admin.index('public static function handle_admin_post', decide_start)
decide_body = admin[decide_start:decide_end]
for first, second, label in [
    ('MAD4B_SCP_Schema::critical_ready()', 'validate_decision_for_test(', 'physical schema guard must precede exact validation'),
    ('validate_decision_for_test(', 'prepare_authority_runtime_after_validation()', 'validation must precede authority runtime preparation'),
    ('prepare_authority_runtime_after_validation()', 'MAD4B_SCP_Staging_Write_Authority::is_write_ability', 'runtime preparation must precede mounted-target recheck'),
    ('MAD4B_SCP_Staging_Write_Authority::is_write_ability', 'MAD4B_SCP_Approval_Tickets::decide_pending', 'target recheck must precede ticket transition'),
]:
    if decide_body.index(first) > decide_body.index(second):
        raise SystemExit('Approval lifecycle ordering regressed: ' + label)

prepare_start = admin.index('private static function prepare_authority_runtime_after_validation')
prepare_end = admin.index('public static function decide', prepare_start)
prepare_body = admin[prepare_start:prepare_end]
if "MAD4B_SCP_Staging_Write_Authority::reconcile()" in prepare_body:
    raise SystemExit('Approval decision readiness may not create/revoke authority grants')
for forbidden in ['decide_pending(', 'wp_register_ability(', 'MAD4B_SCP_Mutation_Manager', 'call_user_func(']:
    if forbidden in prepare_body:
        raise SystemExit('Authority runtime preparation gained decision or target-execution authority: ' + forbidden)

for marker in [
    'public static function is_authority_admin_surface()',
    "'mad4b-approval-decisions' === $page",
    'public static function reconcile_authority_on_mad4b_admin()',
    'public static function prime_admin_mcp_runtime()',
]:
    if marker not in plugin:
        raise SystemExit('Approval decision page is missing governed admin routing: ' + marker)

# Candidate binding v2 is durable on the approval row and includes Site Profile
# identity/revision/digest in addition to build provenance and payload.
required_ticket = [
    "const CANDIDATE_BINDING_CONTRACT = 'mad4b.approval-candidate-binding.v2'",
    "public static function bind_ticket_to_current_candidate",
    "public static function candidate_binding_from_ticket",
    "'candidate_binding_contract'",
    "'candidate_sha'",
    "'build_fingerprint'",
    "'binding_environment'",
    "'binding_host'",
    "'site_uuid'",
    "'site_profile_revision'",
    "'site_profile_digest'",
    "'bound_at'",
    "private static function save_candidate_binding",
    "private static function validate_ticket_candidate_binding",
    "private static function profile_snapshot",
    "private static function profile_bindings_equal",
    "MAD4B_SCP_Site_Profile::origin_enrolled()",
    "MAD4B_SCP_Site_Profile::write_enabled()",
    "$wpdb->update(",
    "private static function require_critical_schema()",
    "MAD4B_SCP_Schema::critical_ready()",
    "public static function decide_pending",
    "status = 'approved'",
    "status = 'revoked'",
    "status = 'pending' AND payload_sha256 = %s AND expires_at >= %s",
    "MAD4B_SCP_Audit::record( 'mad4b/approval-decision'",
    "require_once __DIR__ . '/class-mad4b-scp-approval-repository.php'",
    "require_once __DIR__ . '/class-mad4b-scp-approval-decision-admin.php'",
    "MAD4B_SCP_Approval_Decision_Admin::boot()",
]
missing = [marker for marker in required_ticket if marker not in tickets]
if missing:
    raise SystemExit('Missing v2 tenant/build approval-ticket invariant: ' + ' | '.join(missing))

for forbidden in ["const STAGING_HOST", 'staging.egypttourgates.com', 'egypttourgates.com']:
    if forbidden in tickets:
        raise SystemExit('Approval ticket authority retained ETG-specific binding: ' + forbidden)

save_start = tickets.index('private static function save_candidate_binding')
save_end = tickets.index('private static function validate_ticket_candidate_binding', save_start)
save_body = tickets[save_start:save_end]
for required in ["'site_uuid'", "'site_profile_revision'", "'site_profile_digest'", '$wpdb->update(']:
    if required not in save_body:
        raise SystemExit('Candidate binding persistence lost tenant field: ' + required)
if 'update_option( self::CANDIDATE_BINDINGS_OPTION' in save_body:
    raise SystemExit('Candidate binding regressed to option-based primary persistence')

create_start = tickets.index('public static function create_pending')
create_end = tickets.index('public static function bind_ticket_to_current_candidate', create_start)
create_body = tickets[create_start:create_end]
if 'current_candidate_binding' in create_body or 'save_candidate_binding' in create_body:
    raise SystemExit('Generic create_pending unexpectedly requires live build provenance')
if "profile_snapshot( true )" not in create_body:
    raise SystemExit('Governed create_pending no longer pre-binds the exact Site Profile')

validate_start = tickets.index('public static function validate_exact')
validate_end = tickets.index('public static function authorize_exact', validate_start)
validate_body = tickets[validate_start:validate_end]
for required in ['canonical_payload_hash(', 'validate_ticket_candidate_binding(', "'mad4b_approval_replay_denied'"]:
    if required not in validate_body:
        raise SystemExit('Exact approval validation lost fail-closed invariant: ' + required)

# Read model is bounded, paginated, tenant/build exact and write-free.
for marker in [
    "const CONTRACT = 'mad4b.approval-read-model.v3'",
    'public static function actionable',
    'public static function history',
    'public static function reconcile_plan',
    'public static function effective_status',
    "MAD4B_SCP_Approval_Tickets::canonical_payload_hash",
    "LIMIT 2",
    "'duplicate_matches_detected'",
    "'retry_plan_safe'",
    "'next_action'",
    "'site_uuid'", "'site_profile_revision'", "'site_profile_digest'",
    "'expired'", "'stale'",
]:
    if marker not in repository:
        raise SystemExit('Approval read model invariant missing: ' + marker)
for forbidden in [
    '$wpdb->insert(', '$wpdb->update(', '$wpdb->delete(', 'update_option(',
    'MAD4B_SCP_Staging_Write_Authority::reconcile(', 'rest_get_server(',
    'staging.egypttourgates.com', 'egypttourgates.com',
]:
    if forbidden in repository:
        raise SystemExit('Approval read model gained a write/runtime/site-specific side effect: ' + forbidden)

# Remote approval planning still creates only a pending ticket and then binds it;
# it must not auto-approve, execute, or permit Breakglass.
for marker in [
    "isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] )",
    "MAD4B_SCP_Approval_Tickets::bind_ticket_to_current_candidate",
    "'mad4b_candidate_bound_pending_ticket'",
    "'candidate_binding_required_for_remote_plan' => true",
    "'creates_pending_ticket_only' => true",
    "'auto_approves' => false",
    "'target_ticket_class' => 'mutation'",
    "'breakglass_target_allowed' => false",
]:
    if marker not in planner:
        raise SystemExit('Remote approval planner invariant missing: ' + marker)

if "$wpdb->delete( $t['approvals']" not in tickets or "mad4b_approval_candidate_binding_failed" not in tickets:
    raise SystemExit('Remote planning does not fail closed when candidate binding persistence fails')
if 'approval-decision' in servers:
    raise SystemExit('Human approval decision leaked into MCP server projection')

# Handoff remains read-only and surfaces only the human action path.
required_handoff = [
    "const CONTRACT = 'mad4b.approval-decision-handoff.v1'",
    "const RECONCILE_CONTRACT = 'mad4b.approval-plan-reconciliation.v1'",
    "'mad4b/approval-decision-handoff'",
    "'mad4b/approval-plan-reconcile'",
    "'read' => array( 'mad4b/approval-decision-handoff', 'mad4b/approval-plan-reconcile', 'mad4b/approval-remote-status', 'mad4b/approval-ai-preflight' )",
    "'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,'execution_authorized'=>false,'decision_recorded'=>false", 
    "public function reconcile_plan",
    "MAD4B_SCP_Approval_Repository::reconcile_plan",
    "$result['authorizing'] = false",
    "$result['read_only'] = true",
    "$result['mutation_performed'] = false",
    "$result['decision_exposed'] = false",
    "$result['target_execution_exposed'] = false",
    "'content' => array()", "'admin' => array()",
    "'human_action_required' => true", "'decision_exposed' => false",
    "'nonce_exposed' => false", "'target_execution_exposed' => false",
    "MAD4B_SCP_Approval_Decision_Admin::current_candidate()",
    "MAD4B_SCP_Approval_Tickets::candidate_binding",
    "MAD4B_SCP_Approval_Tickets::CANDIDATE_BINDING_CONTRACT",
    "'site_uuid'", "'profile_revision'", "'profile_digest'", "'environment'", "'host'",
    "MAD4B_SCP_Approval_Decision_Admin::PAGE_SLUG",
]
missing = [marker for marker in required_handoff if marker not in handoff]
if missing:
    raise SystemExit('Missing read-only approval handoff invariant: ' + ' | '.join(missing))
if "mad4b.approval-candidate-binding.v1" in handoff:
    raise SystemExit('Approval handoff still accepts legacy v1 candidate binding')

for forbidden_handoff in [
    'decide_pending(', 'wp_create_nonce(', 'wp_nonce_field(', 'admin_post_',
    'MAD4B_SCP_Mutation_Manager', 'execute_callback', 'mad4b/database-update',
    'mad4b/filesystem-write', "'decision' => 'approve'", 'update_option(', 'delete_option(',
]:
    if forbidden_handoff in handoff:
        raise SystemExit('Approval handoff gained decision or mutation authority: ' + forbidden_handoff)

# AI approval is a separate, bounded decision surface. Human wp-admin remains
# available as fallback, but Staging-eligible mutation tickets can be decided by
# an exact AI Agent without weakening Production or Breakglass boundaries.
for marker in [
    "class-mad4b-scp-ai-approval.php",
    "MAD4B_SCP_AI_Approval::boot();",
]:
    if marker not in main:
        raise SystemExit('AI approval runtime wiring missing: ' + marker)
for marker in [
    "const CONTRACT = 'mad4b.ai-approval.v1'",
    "const DELEGATION_CONTRACT = 'mad4b.ai-approval-standing-delegation.v1'",
    "const ABILITY = 'mad4b/approval-ai-decide'",
    "expected_payload_sha256",
    "expected_classification_sha256",
    "operation_input",
    "MAD4B_SCP_Approval_Tickets::decide_pending_by_ai",
    "'production_authorized' => $production_batch && empty( $blockers )",
    "'breakglass_authorized' => false",
    "'prior_human_approval_required' => false",
]:
    if marker not in ai_approval:
        raise SystemExit('AI approval decision contract missing: ' + marker)
# A reserved raw-SQL name in a negative denylist is not exposure.
# Require its explicit fail-closed denial instead of forbidding the literal.
if "'mad4b/database-raw-query' ), true ) ) $blockers[] = 'ai_approval_reserved_human_or_governance_operation'" not in ai_approval:
    raise SystemExit('AI approval raw-SQL exclusion is missing from the auto-all denylist')
for forbidden in [
    "mad4b-developer-breakglass",
    "production_authorized' => true",
    "breakglass_authorized' => true",
]:
    if forbidden in ai_approval:
        raise SystemExit('AI approval surface widened into forbidden authority: ' + forbidden)
for marker in [
    "public static function decide_pending_by_ai",
    "'approver_type' => 'ai_agent'",
    "'production_mutation' => false",
    "'breakglass_authorized' => false",
    "validate_ticket_candidate_binding",
]:
    if marker not in tickets:
        raise SystemExit('AI ticket-decision invariant missing: ' + marker)
for marker in [
    "const CLASSIFICATION_CONTRACT = 'mad4b.operation-classification.v1'",
    "'operation_type' => $operation_type",
    "'mutation_kind' => $mutation_kind",
    "'side_effect_scope' => $side_effect_scope",
    "'approval_lane' => $approval_lane",
    "'human_approval_required' => ! $readonly && ! $ai_eligible",
    "$operation_type = $readonly ? 'observe' : 'governed_mutation'",
    "$approval_lane = $readonly ? 'none'",
    "'production_auto_approval' => false",
    "'breakglass_auto_approval' => false",
]:
    if marker not in impact_policy:
        raise SystemExit('Operation classification invariant missing: ' + marker)
for marker in [
    "'mad4b/operation-classify'",
    "MAD4B_SCP_AI_Approval::ABILITY",
    "MAD4B_SCP_AI_Approval::catalog_eligible()",
    "'ai_approval_standing_delegation_not_eligible'",
]:
    if marker not in servers:
        raise SystemExit('Core AI approval/catalog invariant missing: ' + marker)
# The exact preflight may name the original decision ability as a next step,
# but must never register it, invoke it, or convey an authorization receipt.
for marker in ("'write' =>", "MAD4B_SCP_AI_Approval::decide(", "decide_pending_by_ai(",
               "wp_get_ability(", "->execute(", "'mad4b/approval-ai-decide', '"):
    if marker in handoff:
        raise SystemExit('Human approval handoff must remain strictly read-only: ' + marker)
for marker in ("MAD4B_SCP_AI_Approval::delegation_status(MAD4B_SCP_AI_Approval::ABILITY,$input)",
               "'next_ability'=>$eligible ? MAD4B_SCP_AI_Approval::ABILITY : ''",
               "'read_only'=>true", "'authorizing'=>false", "'mutation_performed'=>false",
               "'execution_authorized'=>false", "'decision_recorded'=>false",
               "'requires_original_decision_revalidation'=>true"):
    if marker not in handoff:
        raise SystemExit('Non-authorizing AI preflight invariant missing: ' + marker)

print('mad4b.approval-decision.contract.v8: PASS')
