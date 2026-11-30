<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only handoff from MCP diagnostics to the independent human approval console.
 * This adapter never decides a ticket, exposes a nonce, or invokes the mutation.
 */
final class MAD4B_SCP_Approval_Handoff_Adapter extends MAD4B_SCP_Adapter_Base {
    const CONTRACT = 'mad4b.approval-decision-handoff.v1';
    const RECONCILE_CONTRACT = 'mad4b.approval-plan-reconciliation.v1';

    public function id() { return 'approval-handoff'; }
    public function label() { return 'Human Approval Handoff'; }
    public function is_available() {
        return class_exists( 'MAD4B_SCP_Approval_Tickets' )
  && class_exists( 'MAD4B_SCP_Approval_Decision_Admin' );
    }
    public function ability_names() {
        return array(
  'read' => array( 'mad4b/approval-decision-handoff', 'mad4b/approval-plan-reconcile', 'mad4b/approval-remote-status', 'mad4b/approval-ai-preflight' ),
  'content' => array(),
  'admin' => array(),
        );
    }
    protected function mutation_requires_certification() { return false; }
    protected function provider_certification( $available ) {
        return array(
  'provider' => 'approval-handoff',
  'label' => 'Human Approval Handoff',
  'status' => $available ? 'read_only_compatible' : 'unavailable',
  'contract_mode' => 'read_only_human_decision_handoff',
  'runtime_contract_ok' => (bool) $available,
  'mutation_certified' => false,
        );
    }
    public static function can_manage( $input = null ) { return current_user_can( 'manage_options' ); }
    public function register_abilities() {
        $this->add_ability('mad4b/approval-ai-preflight', 'Inspect Exact AI Approval Eligibility',
            'ai_preflight', array(__CLASS__, 'can_remote_read'), self::ai_preflight_schema());
        $this->add_ability(
            'mad4b/approval-remote-status', 'Inspect Remote Approval Readiness',
            'remote_status', array(__CLASS__, 'can_remote_read'), $this->schema(array())
        );
        $this->add_ability(
  'mad4b/approval-decision-handoff',
  'Inspect Human Approval Handoff',
  'handoff',
  array( __CLASS__, 'can_manage' ),
  $this->schema(
      array( 'ticket_id' => array( 'type' => 'string', 'minLength' => 36, 'maxLength' => 36 ) ),
      array( 'ticket_id' )
  )
        );
        $this->add_ability(
  'mad4b/approval-plan-reconcile',
  'Reconcile Exact Approval Plan',
  'reconcile_plan',
  array( __CLASS__, 'can_manage' ),
  $this->schema(
      array(
          'agent_public_id' => array( 'type' => 'string', 'minLength' => 36, 'maxLength' => 64 ),
          'ability' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 191 ),
          'provider' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 64 ),
          'target_fingerprint' => array( 'type' => 'string', 'maxLength' => 191 ),
          'input' => array( 'type' => 'object', 'additionalProperties' => true, 'default' => array() ),
      ),
      array( 'agent_public_id', 'ability', 'provider' )
  )
        );
    }
    // REST and MCP share the same enrolled administrator check and read model.
    public static function can_remote_read($input = null) {
        return get_current_user_id() > 0 && current_user_can('manage_options')
            && class_exists('MAD4B_SCP_Site_Profile')
            && MAD4B_SCP_Site_Profile::user_is_enrolled(get_current_user_id());
    }
    public static function register_remote_routes() {
        register_rest_route('mad4b-central/v1', '/approval-handoff/ai/preflight', array(
            'methods'=>WP_REST_Server::CREATABLE,
            'permission_callback'=>array(__CLASS__, 'can_remote_read'),
            'callback'=>array(__CLASS__, 'ai_preflight'),
        ));
        register_rest_route('mad4b-central/v1', '/approval-handoff/status', array(
            'methods'=>WP_REST_Server::READABLE,
            'permission_callback'=>array(__CLASS__, 'can_remote_read'),
            'callback'=>array(__CLASS__, 'remote_status'),
        ));
    }
    private static function ai_preflight_schema() {
        return array('type'=>'object','additionalProperties'=>false,'required'=>array('ticket_id','decision','expected_payload_sha256','expected_classification_sha256','operation_input'),'properties'=>array(
            'ticket_id'=>array('type'=>'string','pattern'=>'^[a-fA-F0-9-]{36}$'),
            'decision'=>array('type'=>'string','enum'=>array('approve','reject')),
            'expected_payload_sha256'=>array('type'=>'string','pattern'=>'^[a-fA-F0-9]{64}$'),
            'expected_classification_sha256'=>array('type'=>'string','pattern'=>'^[a-fA-F0-9]{64}$'),
            'operation_input'=>array('type'=>'object','additionalProperties'=>true)));
    }
    public static function ai_preflight($input = null) {
        if (!self::can_remote_read()) return new WP_Error('mad4b_remote_approval_admin_required','An authenticated enrolled administrator is required.',array('status'=>403));
        if (is_object($input) && method_exists($input,'get_json_params')) $input=$input->get_json_params();
        if (!class_exists('MAD4B_SCP_AI_Approval') || !class_exists('MAD4B_SCP_Approval_Tickets')) return new WP_Error('mad4b_ai_approval_runtime_unavailable','Original AI approval runtime unavailable.',array('status'=>503));
        $required=self::ai_preflight_schema()['required'];
        if (!is_array($input) || array_diff($required,array_keys($input)) || array_diff(array_keys($input),$required) || !is_string($input['ticket_id']) || !preg_match('/^[a-f0-9-]{36}$/Di',$input['ticket_id']) || !is_string($input['decision']) || !in_array($input['decision'],array('approve','reject'),true) || !is_array($input['operation_input'])) return new WP_Error('mad4b_ai_preflight_invalid','Exact AI decision input required.',array('status'=>400));
        foreach (array('expected_payload_sha256','expected_classification_sha256') as $key) if (!is_string($input[$key]) || !preg_match('/^[a-f0-9]{64}$/Di',$input[$key])) return new WP_Error('mad4b_ai_preflight_invalid','Exact digest required.',array('status'=>400));
        $ticket=MAD4B_SCP_Approval_Tickets::get(strtolower($input['ticket_id']));
        if (!is_array($ticket)) return new WP_Error('mad4b_ai_preflight_ticket_missing','Exact ticket not found.',array('status'=>404));
        $incident=($ticket['ability_name'] ?? '')==='mad4b/original305-incident-review' || ($ticket['provider'] ?? '')==='mad4b-original305-incident';
        $state=$incident ? array('allowed'=>false,'blockers'=>array('independent_original_incident_authority_required')) : MAD4B_SCP_AI_Approval::delegation_status(MAD4B_SCP_AI_Approval::ABILITY,$input);
        $eligible=($state['allowed'] ?? false)===true && !$incident;
        return array('contract'=>'mad4b.ai-approval-preflight.v1','eligible_at_observation'=>$eligible,'blockers'=>array_values((array)($state['blockers'] ?? array())),
            'next_ability'=>$eligible ? MAD4B_SCP_AI_Approval::ABILITY : '', 'independent_incident_review_required'=>$incident,
            'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,'execution_authorized'=>false,'decision_recorded'=>false,'requires_original_decision_revalidation'=>true);
    }
    public static function remote_status($input = null) {
        if (!self::can_remote_read()) return new WP_Error('mad4b_remote_approval_admin_required', 'An authenticated enrolled administrator is required.', array('status'=>403));
        if (!class_exists('MAD4B_SCP_Approval_Decision_Admin') || !class_exists('MAD4B_SCP_Approval_Tickets')) return new WP_Error('mad4b_remote_approval_unavailable', 'Original approval runtime is unavailable.', array('status'=>503));
        $c=MAD4B_SCP_Approval_Decision_Admin::current_candidate();
        $profile=($c['profile_ready'] ?? false)===true;
        $source=$profile && ($c['ready'] ?? false)===true;
        $incident_available=is_callable(array('MAD4B_SCP_Original305_Incident_Review','status'));
        $i=$incident_available ? MAD4B_SCP_Original305_Incident_Review::status() : array();
        $o=$i['observation'] ?? array();
        $fresh=($o['fresh'] ?? false)===true;
        $hold=$fresh && ($o['legacy_hold_present'] ?? null)===true;
        $readiness=$fresh && ($o['legacy_hold_present'] ?? null)===false && ($o['signed_readiness_admitted'] ?? false)===true && ($i['wordpress_original_signed_readiness_admitted'] ?? false)===true;
        $staging=($c['environment'] ?? '')==='staging';
        $authority=$staging && class_exists('MAD4B_SCP_Staging_Write_Authority') && MAD4B_SCP_Staging_Write_Authority::effective();
        $blockers=array();
        if (!$profile) $blockers[]='SITE_PROFILE_NOT_READY';
        elseif (!$source) $blockers[]='EXACT_BUILD_PROVENANCE_NOT_READY';
        if (!$incident_available) $blockers[]='ORIGINAL305_READ_PROVIDER_UNAVAILABLE';
        if (!$fresh) $blockers[]='ORIGINAL305_OBSERVATION_UNAVAILABLE';
        elseif ($hold) $blockers[]='ORIGINAL305_INDEPENDENT_INCIDENT_REVIEW_REQUIRED';
        elseif (!$readiness) $blockers[]='ORIGINAL305_SIGNED_READINESS_NOT_OBSERVED';
        if (!$staging) $blockers[]='ENVIRONMENT_SPECIFIC_AUTHORITY_REVIEW_REQUIRED';
        elseif (!$authority) $blockers[]='STAGING_WRITE_AUTHORITY_NOT_READY';
        $next=$hold ? 'ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW' : (!$profile ? 'RECONCILE_SITE_PROFILE' : (!$source ? 'RECONCILE_EXACT_BUILD' : (!$incident_available ? 'REVIEW_ORIGINAL305_CAPABILITY_GAP' : (!$fresh || !$readiness ? 'READ_ORIGINAL305_STATUS' : (!$authority ? 'REVIEW_EXISTING_WRITE_AUTHORITY' : 'RECONCILE_EXACT_OPERATION_PLAN')))));
        return array('contract'=>'mad4b.approval-remote-status.v1', 'read_only'=>true,
            'authorizing'=>false,'mutation_performed'=>false,'decision_exposed'=>false,'signature_issued'=>false,'execution_authorized'=>false,
            'candidate'=>array('profile_ready'=>$profile,'ready'=>$source,'environment'=>(string)($c['environment'] ?? ''),'host'=>(string)($c['host'] ?? '')),
            'original305'=>array('observation_fresh'=>$fresh,'hold_present'=>$fresh ? ($o['legacy_hold_present'] ?? null) : null,'signed_readiness_observed'=>$readiness,'ticket_engine_ready'=>($i['ticket_engine_ready'] ?? false)===true),
            'blockers'=>$blockers,'next_action'=>$next,
            'ai_approval'=>class_exists('MAD4B_SCP_AI_Approval') ? MAD4B_SCP_AI_Approval::dashboard_projection() : array('available'=>false,'read_only'=>true),
            'routes'=>array('status'=>rest_url('mad4b-central/v1/approval-handoff/status'),
                'incident_status'=>$incident_available ? rest_url('mad4b-central/v1/original305-incident-review/status') : '',
                'incident_ticket_preflight'=>($i['ticket_preflight_route_available']??false)===true ? rest_url('mad4b-central/v1/original305-incident-review/preflight') : '',
                'incident_ticket_review'=>($i['ticket_review_route_available']??false)===true ? rest_url('mad4b-central/v1/original305-incident-review/tickets') : '',
                'incident_admin'=>$incident_available ? admin_url('tools.php?page=mad4b-original305-incident-review') : '',
                'approval_admin'=>admin_url('admin.php?page=mad4b-approval-decisions'),
                'ai_preflight'=>rest_url('mad4b-central/v1/approval-handoff/ai/preflight'),
                'ai_preflight_ability'=>'mad4b/approval-ai-preflight','original_ai_decision_ability'=>'mad4b/approval-ai-decide',
                'plan_reconciliation_ability'=>'mad4b/approval-plan-reconcile','ticket_readback_ability'=>'mad4b/approval-decision-handoff'),
            'incident_mutation_requires_original_browser_authority'=>true,
            'remote_transport_is_not_authority'=>true);
    }

    public function reconcile_plan( $input ) {
        $input = is_array( $input ) ? $input : array();
        $agent_public_id = isset( $input['agent_public_id'] ) ? strtolower( trim( (string) $input['agent_public_id'] ) ) : '';
        $ability = isset( $input['ability'] ) ? trim( (string) $input['ability'] ) : '';
        $provider = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : '';
        $target_fingerprint = isset( $input['target_fingerprint'] ) ? (string) $input['target_fingerprint'] : '';
        $operation_input = isset( $input['input'] ) && is_array( $input['input'] ) ? $input['input'] : array();
        if ( '' === $agent_public_id || '' === $ability || '' === $provider ) return new WP_Error( 'mad4b_approval_reconcile_input_invalid', 'Exact agent, ability and provider are required.' );
        $mounted_provider = class_exists( 'MAD4B_SCP_Servers' ) ? MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', $ability ) : null;
        if ( null === $mounted_provider ) return new WP_Error( 'mad4b_approval_reconcile_target_not_mounted', 'Approval reconciliation target is not mounted on the governed write surface.' );
        if ( $provider !== sanitize_key( (string) $mounted_provider ) ) return new WP_Error( 'mad4b_approval_reconcile_provider_mismatch', 'Approval reconciliation provider does not match the mounted write target.' );
        if ( ! class_exists( 'MAD4B_SCP_Approval_Repository' ) || ! class_exists( 'MAD4B_SCP_Approval_Decision_Admin' ) ) return new WP_Error( 'mad4b_approval_reconcile_runtime_unavailable', 'Approval reconciliation runtime is unavailable.' );
        $result = MAD4B_SCP_Approval_Repository::reconcile_plan(
            MAD4B_SCP_Approval_Decision_Admin::current_candidate(),
            $agent_public_id,
            $ability,
            $provider,
            $target_fingerprint,
            $operation_input
        );
        if ( is_wp_error( $result ) ) return $result;
        $result['contract'] = self::RECONCILE_CONTRACT;
        $result['authorizing'] = false;
        $result['read_only'] = true;
        $result['mutation_performed'] = false;
        $result['decision_exposed'] = false;
        $result['target_execution_exposed'] = false;

        // Pure, request-local admission diagnostics. This is the existing
        // admin-permission-protected READ endpoint: it never claims a mutation,
        // records a ticket, or exposes raw bearer identity, tokens, or subjects.
        // It helps distinguish an incorrect plan from a remote execution/step-up
        // failure without turning authorization failures into vague transport 500s.
        $planner = array(
            'agent_public_id' => $agent_public_id,
            'server_id' => 'mad4b-write',
            'ability' => $ability,
            'provider' => $provider,
            'input' => $operation_input,
            'ticket_class' => 'mutation',
            'reason' => 'Read-only approval planning admission inspection',
        );
        $guard_code = 'planner_guard_unavailable';
        if ( class_exists( 'MAD4B_SCP_Staging_Write_Planning_Guard' ) ) {
            $guard = MAD4B_SCP_Staging_Write_Planning_Guard::validate_remote_plan_input( $planner );
            $guard_code = is_wp_error( $guard ) ? sanitize_key( $guard->get_error_code() ) : 'pass';
        }
        $result['planner_admission'] = array(
            'contract' => 'mad4b.approval-plan-readonly-admission.v1',
            'admin_capability_observed' => current_user_can( 'manage_options' ),
            'verified_oauth_bearer' => class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' )
                && MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active(),
            'transport_server_id' => class_exists( 'MAD4B_SCP_Transport_Context' )
                ? sanitize_key( (string) MAD4B_SCP_Transport_Context::current_server_id() ) : '',
            'mutation_policy_enabled' => class_exists( 'MAD4B_SCP_Policy' )
                && MAD4B_SCP_Policy::can_mutate(),
            'guard_code' => $guard_code,
            'read_only' => true,
            'mutation_performed' => false,
            'authorization_claimed' => false,
        );
        return $result;
    }

    /** Read-only owner handoff lifecycle; never grants execution authority. */
    private static function handoff_progress( $status, array $blockers ) {
        if ( in_array( $status, array( 'pending', 'approved' ), true ) ) {
            if ( in_array( 'ticket_expired', $blockers, true ) ) return 'expired';
            if ( in_array( 'candidate_binding_missing_or_stale', $blockers, true ) ) return 'stale';
        }
        if ( 'pending' === $status ) return empty( $blockers ) ? 'awaiting_owner_review' : 'review_blocked';
        if ( 'approved' === $status ) return 'decision_recorded_revalidation_required';
        if ( 'executing' === $status ) return 'execution_in_progress';
        if ( in_array( $status, array( 'used', 'failed', 'revoked' ), true ) ) return $status;
        return 'unknown_status';
    }

    public function handoff( $input ) {
        $ticket_id = isset( $input['ticket_id'] ) ? strtolower( trim( (string) $input['ticket_id'] ) ) : '';
        if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $ticket_id ) ) return new WP_Error( 'mad4b_approval_handoff_ticket_invalid', 'A valid exact approval ticket id is required.' );
        $ticket = MAD4B_SCP_Approval_Tickets::get( $ticket_id );
        if ( ! is_array( $ticket ) ) return new WP_Error( 'mad4b_approval_handoff_ticket_missing', 'Approval ticket does not exist.' );

        $candidate = MAD4B_SCP_Approval_Decision_Admin::current_candidate();
        $binding = MAD4B_SCP_Approval_Tickets::candidate_binding( $ticket_id );
        $payload = isset( $ticket['payload_sha256'] ) ? strtolower( trim( (string) $ticket['payload_sha256'] ) ) : '';
        $blockers = array();
        if ( 'pending' !== ( isset( $ticket['status'] ) ? (string) $ticket['status'] : '' ) ) $blockers[] = 'ticket_not_pending';
        $expires = ! empty( $ticket['expires_at'] ) ? strtotime( (string) $ticket['expires_at'] . ' UTC' ) : false;
        if ( false === $expires || $expires < time() ) $blockers[] = 'ticket_expired';
        if ( 'mutation' !== ( isset( $ticket['ticket_class'] ) ? sanitize_key( (string) $ticket['ticket_class'] ) : '' ) ) $blockers[] = 'ticket_class_not_human_decidable';
        if ( 'mad4b-write' !== ( isset( $ticket['server_id'] ) ? sanitize_key( (string) $ticket['server_id'] ) : '' ) ) $blockers[] = 'ticket_server_not_human_decidable';
        if ( empty( $candidate['ready'] ) ) $blockers[] = 'current_candidate_not_ready';

        $binding_ok = is_array( $binding )
  && MAD4B_SCP_Approval_Tickets::CANDIDATE_BINDING_CONTRACT === ( isset( $binding['contract'] ) ? (string) $binding['contract'] : '' )
  && ! empty( $binding['ticket_id'] ) && hash_equals( $ticket_id, strtolower( (string) $binding['ticket_id'] ) )
  && ! empty( $binding['payload_sha256'] ) && '' !== $payload && hash_equals( $payload, strtolower( (string) $binding['payload_sha256'] ) )
  && ! empty( $binding['candidate_sha'] ) && ! empty( $candidate['source_commit_sha'] ) && hash_equals( strtolower( (string) $candidate['source_commit_sha'] ), strtolower( (string) $binding['candidate_sha'] ) )
  && ! empty( $binding['build_fingerprint'] ) && ! empty( $candidate['build_fingerprint'] ) && hash_equals( strtolower( (string) $candidate['build_fingerprint'] ), strtolower( (string) $binding['build_fingerprint'] ) )
  && ! empty( $binding['site_uuid'] ) && ! empty( $candidate['site_uuid'] ) && hash_equals( strtolower( (string) $candidate['site_uuid'] ), strtolower( (string) $binding['site_uuid'] ) )
  && ! empty( $binding['profile_revision'] ) && ! empty( $candidate['site_profile_revision'] ) && hash_equals( (string) (int) $candidate['site_profile_revision'], (string) (int) $binding['profile_revision'] )
  && ! empty( $binding['profile_digest'] ) && ! empty( $candidate['site_profile_digest'] ) && hash_equals( strtolower( (string) $candidate['site_profile_digest'] ), strtolower( (string) $binding['profile_digest'] ) )
  && ! empty( $binding['environment'] ) && ! empty( $candidate['environment'] ) && hash_equals( sanitize_key( (string) $candidate['environment'] ), sanitize_key( (string) $binding['environment'] ) )
  && ! empty( $binding['host'] ) && ! empty( $candidate['host'] ) && hash_equals( strtolower( rtrim( (string) $candidate['host'], '.' ) ), strtolower( rtrim( (string) $binding['host'], '.' ) ) );
        if ( ! $binding_ok ) $blockers[] = 'candidate_binding_missing_or_stale';

        $ability = isset( $ticket['ability_name'] ) ? (string) $ticket['ability_name'] : '';
        $provider = isset( $ticket['provider'] ) ? sanitize_key( (string) $ticket['provider'] ) : '';
        $mounted_provider = '' !== $ability && class_exists( 'MAD4B_SCP_Servers' ) ? MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', $ability ) : null;
        if ( null === $mounted_provider ) $blockers[] = 'ticket_target_not_mounted';
        elseif ( '' === $provider || $provider !== sanitize_key( (string) $mounted_provider ) ) $blockers[] = 'ticket_provider_mismatch';
        if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) || ! MAD4B_SCP_Staging_Write_Authority::effective() ) $blockers[] = 'write_authority_not_ready';
        $blockers = array_values( array_unique( $blockers ) );

        return array(
  'contract' => self::CONTRACT,
  'authorizing' => false,
  'read_only' => true,
  'mutation_exposed' => false,
  'decision_exposed' => false,
  'nonce_exposed' => false,
  'target_execution_exposed' => false,
  'human_action_required' => true,
  'decision_surface' => 'wp_admin_human_only',
  'handoff_progress' => self::handoff_progress( isset( $ticket['status'] ) ? (string) $ticket['status'] : '', $blockers ),
  'execution_authorized_by_handoff' => false,
  'approval_history_url' => admin_url( 'admin.php?page=' . MAD4B_SCP_Approval_Decision_Admin::PAGE_SLUG . '&view=history' ),
  'admin_page_url' => admin_url( 'admin.php?page=' . MAD4B_SCP_Approval_Decision_Admin::PAGE_SLUG ),
  'ticket' => array(
      'ticket_id' => $ticket_id,
      'status' => isset( $ticket['status'] ) ? (string) $ticket['status'] : '',
      'ticket_class' => isset( $ticket['ticket_class'] ) ? (string) $ticket['ticket_class'] : '',
      'server_id' => isset( $ticket['server_id'] ) ? (string) $ticket['server_id'] : '',
      'ability' => $ability,
      'provider' => $provider,
      'payload_sha256' => $payload,
      'target_fingerprint' => isset( $ticket['target_fingerprint'] ) ? (string) $ticket['target_fingerprint'] : '',
      'expires_at' => isset( $ticket['expires_at'] ) ? (string) $ticket['expires_at'] : '',
  ),
  'candidate' => array(
      'ready' => ! empty( $candidate['ready'] ),
      'source_commit_sha' => isset( $candidate['source_commit_sha'] ) ? (string) $candidate['source_commit_sha'] : '',
      'build_fingerprint' => isset( $candidate['build_fingerprint'] ) ? (string) $candidate['build_fingerprint'] : '',
      'environment' => isset( $candidate['environment'] ) ? (string) $candidate['environment'] : '',
      'host' => isset( $candidate['host'] ) ? (string) $candidate['host'] : '',
  ),
  'candidate_binding_exact' => $binding_ok,
  'can_decide_in_admin' => empty( $blockers ),
  'blockers' => $blockers,
        );
    }
}

add_action( 'mad4b_scp_register_adapters', static function ( $registry ) {
    if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) $registry->register( new MAD4B_SCP_Approval_Handoff_Adapter() );
} );

add_action('rest_api_init', array('MAD4B_SCP_Approval_Handoff_Adapter','register_remote_routes'));
