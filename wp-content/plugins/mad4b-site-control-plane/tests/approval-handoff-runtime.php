<?php

define( 'ABSPATH', '/srv/wordpress/' );

class WP_Error {
    private $code;
    private $message;
    public function __construct( $code, $message = '' ) { $this->code = (string) $code; $this->message = (string) $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}

function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
$GLOBALS['fixture_admin'] = true;
$GLOBALS['fixture_user'] = 1;
function current_user_can( $capability ) { return $GLOBALS['fixture_admin'] && 'manage_options' === $capability; }
function rest_url( $path ) { return 'https://staging.client.test/wp-json/' . $path; }
class WP_REST_Server { const CREATABLE = 'POST'; const READABLE = 'GET'; }
function register_rest_route( $namespace, $route, $definition ) { $GLOBALS['fixture_routes'][$namespace.$route] = $definition; }
function admin_url( $path = '' ) { return 'https://staging.client.test/wp-admin/' . ltrim( (string) $path, '/' ); }
function add_action( $hook, $callback = null, $priority = 10, $accepted_args = 1 ) {}
function get_current_user_id() { return $GLOBALS['fixture_user']; }
class MAD4B_SCP_Site_Profile {
    public static $enrolled = true;
    public static function user_is_enrolled($id) { return self::$enrolled && $id === 1; }
}
class MAD4B_SCP_AI_Approval {
    const ABILITY = 'mad4b/approval-ai-decide';
    public static $allowed = true;
    public static $calls = 0;
    public static function dashboard_projection() { return array('read_only'=>true); }
    public static function delegation_status($ability,$input) {
        self::$calls++;
        if ($ability !== self::ABILITY) throw new RuntimeException('Wrong decision ability');
        return array('allowed'=>self::$allowed,'blockers'=>self::$allowed?array():array('fixture_denied'));
    }
}


class MAD4B_SCP_Adapter_Base {
    protected function schema( $properties, $required = array() ) { return array( 'type' => 'object', 'properties' => $properties, 'required' => $required ); }
    public $registered = array();
    protected function add_ability($name, $label, $method, $permission, $schema) { $this->registered[$name] = array('method'=>$method,'permission'=>$permission,'schema'=>$schema); }
}

class MAD4B_SCP_Approval_Tickets {
    const CANDIDATE_BINDING_CONTRACT = 'mad4b.approval-candidate-binding.v2';
    public static $ticket = array();
    public static $binding = array();
    public static function get( $ticket_id ) { return self::$ticket; }
    public static function candidate_binding( $ticket_id ) { return self::$binding; }
}

class MAD4B_SCP_Approval_Repository {
    public static $result = array();
    public static function reconcile_plan( array $candidate, $agent_public_id, $ability, $provider, $target_fingerprint, $input ) {
        return self::$result;
    }
}

class MAD4B_SCP_Approval_Decision_Admin {
    const PAGE_SLUG = 'mad4b-approval-decisions';
    public static $candidate = array();
    public static function current_candidate() { return self::$candidate; }
}

class MAD4B_SCP_Servers {
    public static function provider_for_ability( $server, $ability ) {
        return 'mad4b-write' === $server && 'elementor/update-widget-settings' === $ability ? 'elementor' : null;
    }
}

class MAD4B_SCP_Original305_Incident_Review {
    public static $projection = array();
    public static function status() { return self::$projection; }
}

class MAD4B_SCP_Staging_Write_Authority {
    public static $effective = true;
    public static function effective() { return self::$effective; }
}

require dirname( __DIR__ ) . '/includes/adapters/class-mad4b-scp-approval-handoff-adapter.php';

function mad4b_handoff_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$ticket_id = '11111111-1111-4111-8111-111111111111';
$payload = str_repeat( 'a', 64 );
$sha = str_repeat( 'b', 40 );
$build = str_repeat( 'c', 64 );
$site_uuid = '22222222-2222-4222-8222-222222222222';
$profile_digest = str_repeat( 'd', 64 );

MAD4B_SCP_Approval_Tickets::$ticket = array(
    'ticket_id' => $ticket_id,
    'status' => 'pending',
    'ticket_class' => 'mutation',
    'server_id' => 'mad4b-write',
    'ability_name' => 'elementor/update-widget-settings',
    'provider' => 'elementor',
    'payload_sha256' => $payload,
    'target_fingerprint' => str_repeat( 'e', 64 ),
    'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ),
);

MAD4B_SCP_Approval_Decision_Admin::$candidate = array(
    'ready' => true,
    'source_commit_sha' => $sha,
    'build_fingerprint' => $build,
    'site_uuid' => $site_uuid,
    'site_profile_revision' => 7,
    'site_profile_digest' => $profile_digest,
    'environment' => 'staging',
    'host' => 'staging.client.test',
);

$exact_binding = array(
    'contract' => MAD4B_SCP_Approval_Tickets::CANDIDATE_BINDING_CONTRACT,
    'ticket_id' => $ticket_id,
    'payload_sha256' => $payload,
    'candidate_sha' => $sha,
    'build_fingerprint' => $build,
    'site_uuid' => $site_uuid,
    'profile_revision' => 7,
    'profile_digest' => $profile_digest,
    'environment' => 'staging',
    'host' => 'staging.client.test',
);
MAD4B_SCP_Approval_Tickets::$binding = $exact_binding;

$adapter = new MAD4B_SCP_Approval_Handoff_Adapter();
$names = $adapter->ability_names();
mad4b_handoff_assert( in_array( 'mad4b/approval-plan-reconcile', $names['read'], true ), 'Approval plan reconciliation must be exposed only as a read ability.' );
MAD4B_SCP_Approval_Repository::$result = array(
    'contract' => 'mad4b.approval-plan-reconciliation.v1',
    'found' => true,
    'ticket_id' => $ticket_id,
    'status' => 'pending',
    'effective_status' => 'pending',
    'payload_sha256' => $payload,
    'candidate_binding_exact' => true,
    'duplicate_matches_detected' => false,
    'retry_plan_safe' => false,
    'next_action' => 'use_existing_ticket_or_human_handoff',
    'read_only' => true,
    'mutation_performed' => false,
);
$reconciled = $adapter->reconcile_plan( array(
    'agent_public_id' => '33333333-3333-4333-8333-333333333333',
    'ability' => 'elementor/update-widget-settings',
    'provider' => 'elementor',
    'target_fingerprint' => str_repeat( 'e', 64 ),
    'input' => array( 'post_id' => 1 ),
) );
mad4b_handoff_assert( is_array( $reconciled ) && ! empty( $reconciled['found'] ), 'Exact approval reconciliation must recover the existing ticket.' );
mad4b_handoff_assert( empty( $reconciled['retry_plan_safe'] ), 'Existing pending exact plan must prohibit blind replay.' );
mad4b_handoff_assert( ! empty( $reconciled['read_only'] ) && empty( $reconciled['mutation_performed'] ) && empty( $reconciled['decision_exposed'] ), 'Approval reconciliation must remain read-only and non-authorizing.' );

$result = $adapter->handoff( array( 'ticket_id' => $ticket_id ) );
mad4b_handoff_assert( is_array( $result ), 'Exact v2 handoff must return a read-only result.' );
mad4b_handoff_assert( ! empty( $result['candidate_binding_exact'] ), 'Exact v2 candidate binding must be accepted.' );
mad4b_handoff_assert( ! empty( $result['can_decide_in_admin'] ), 'Exact v2 binding must enable the human decision surface.' );
mad4b_handoff_assert( empty( $result['blockers'] ), 'Exact v2 handoff must have no blockers.' );
mad4b_handoff_assert( ! empty( $result['read_only'] ) && empty( $result['decision_exposed'] ) && empty( $result['target_execution_exposed'] ), 'Handoff must remain read-only.' );

$legacy = $exact_binding;
$legacy['contract'] = 'mad4b.approval-candidate-binding.v1';
MAD4B_SCP_Approval_Tickets::$binding = $legacy;
$result = $adapter->handoff( array( 'ticket_id' => $ticket_id ) );
mad4b_handoff_assert( empty( $result['candidate_binding_exact'] ), 'Legacy v1 candidate binding must fail closed.' );
mad4b_handoff_assert( in_array( 'candidate_binding_missing_or_stale', $result['blockers'], true ), 'Legacy binding must surface the candidate binding blocker.' );

$stale = $exact_binding;
$stale['profile_revision'] = 8;
MAD4B_SCP_Approval_Tickets::$binding = $stale;
$result = $adapter->handoff( array( 'ticket_id' => $ticket_id ) );
mad4b_handoff_assert( empty( $result['candidate_binding_exact'] ), 'Stale Site Profile revision must fail closed.' );
mad4b_handoff_assert( empty( $result['can_decide_in_admin'] ), 'Stale binding must not enable the human decision surface.' );

$stale = $exact_binding;
$stale['build_fingerprint'] = str_repeat( 'f', 64 );
MAD4B_SCP_Approval_Tickets::$binding = $stale;
$result = $adapter->handoff( array( 'ticket_id' => $ticket_id ) );
mad4b_handoff_assert( empty( $result['candidate_binding_exact'] ), 'Stale build fingerprint must fail closed.' );

$preflight_input = array('ticket_id'=>$ticket_id,'decision'=>'approve',
    'expected_payload_sha256'=>str_repeat('a',64),'expected_classification_sha256'=>str_repeat('b',64),
    'operation_input'=>array());
MAD4B_SCP_Approval_Tickets::$ticket = array('ability_name'=>'elementor/update-widget-settings','provider'=>'elementor','status'=>'pending');
$before_ticket = MAD4B_SCP_Approval_Tickets::$ticket;
$preflight = MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input);
mad4b_handoff_assert(is_array($preflight) && $preflight['eligible_at_observation'] === true
    && $preflight['next_ability'] === MAD4B_SCP_AI_Approval::ABILITY, 'Eligible preflight must identify original decision ability.');
foreach (array('authorizing','mutation_performed','execution_authorized','decision_recorded') as $key)
    mad4b_handoff_assert($preflight[$key] === false, 'Preflight must not authorize or mutate: '.$key);
mad4b_handoff_assert($preflight['read_only'] === true && $preflight['requires_original_decision_revalidation'] === true, 'Preflight requires independent revalidation.');
mad4b_handoff_assert(MAD4B_SCP_Approval_Tickets::$ticket === $before_ticket, 'Preflight changed the ticket.');
MAD4B_SCP_AI_Approval::$allowed=false;
$denied=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input);
mad4b_handoff_assert(!$denied['eligible_at_observation'] && $denied['next_ability']==='', 'Denied preflight must not offer decision ability.');
MAD4B_SCP_Approval_Tickets::$ticket['ability_name']='mad4b/original305-incident-review';
$calls=MAD4B_SCP_AI_Approval::$calls;
$incident=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input);
mad4b_handoff_assert(!$incident['eligible_at_observation'] && $incident['independent_incident_review_required'] && MAD4B_SCP_AI_Approval::$calls===$calls,'Incident must not enter AI delegation preflight.');
MAD4B_SCP_Site_Profile::$enrolled=false;
mad4b_handoff_assert(is_wp_error(MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input)), 'Unenrolled caller must be denied.');

// Shared REST/MCP route and permission boundary. No real ticket decision.
MAD4B_SCP_Site_Profile::$enrolled=true;
$adapter->register_abilities();
MAD4B_SCP_Approval_Handoff_Adapter::register_remote_routes();
foreach (array('mad4b/approval-ai-preflight'=>'/approval-handoff/ai/preflight','mad4b/approval-remote-status'=>'/approval-handoff/status') as $ability=>$route) {
    $a=$adapter->registered[$ability];
    $r=$GLOBALS['fixture_routes']['mad4b-central/v1'.$route];
    mad4b_handoff_assert(in_array($ability,$names['read'],true) && !in_array($ability,$names['admin'],true),'Read-only ability classification changed.');
    mad4b_handoff_assert($a['permission']===$r['permission_callback'] && $a['method']===$r['callback'][1],'REST/MCP permission or handler drift.');
    $GLOBALS['fixture_user']=0;
    mad4b_handoff_assert(!call_user_func($a['permission']),'Anonymous request must be denied.');
    $GLOBALS['fixture_user']=1;$GLOBALS['fixture_admin']=false;
    mad4b_handoff_assert(!call_user_func($r['permission_callback']),'Nonadministrator must be denied.');
    $GLOBALS['fixture_admin']=true;MAD4B_SCP_Site_Profile::$enrolled=false;
    mad4b_handoff_assert(!call_user_func($a['permission']),'Unenrolled admin must be denied.');
    MAD4B_SCP_Site_Profile::$enrolled=true;
    mad4b_handoff_assert(call_user_func($r['permission_callback']),'Enrolled administrator may inspect.');
}
mad4b_handoff_assert(!isset($adapter->registered[MAD4B_SCP_AI_Approval::ABILITY]),'Handoff must not register the original mutating decision.');
// The decision identifier is a reference to the original owner, never a
 // new ability of this adapter. Check every exported inventory and route.
$decision_ability = 'mad4b/approval-ai-decide';
mad4b_handoff_assert(MAD4B_SCP_AI_Approval::ABILITY === $decision_ability,'Original AI decision identity drift.');
foreach ($names as $surface => $inventory) {
    mad4b_handoff_assert(!in_array($decision_ability,$inventory,true),'Decision unexpectedly advertised by handoff on '.$surface);
}
mad4b_handoff_assert(!array_key_exists($decision_ability,$adapter->registered),'Handoff must not register a decision alias.');
$expected_routes = array('mad4b-central/v1/approval-handoff/ai/preflight','mad4b-central/v1/approval-handoff/status');
$actual_routes = array_keys($GLOBALS['fixture_routes']);
sort($expected_routes);sort($actual_routes);
mad4b_handoff_assert($actual_routes === $expected_routes,'Handoff must expose only its two inspection routes.');
MAD4B_SCP_AI_Approval::$allowed=true;
MAD4B_SCP_Approval_Tickets::$ticket=$before_ticket;
$decision_reference=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input);
mad4b_handoff_assert($decision_reference['next_ability']===$decision_ability
    && $decision_reference['requires_original_decision_revalidation']===true
    && $decision_reference['decision_recorded']===false
    && $decision_reference['execution_authorized']===false
    && MAD4B_SCP_Approval_Tickets::$ticket===$before_ticket,'Decision reference must not become a decision or execution grant.');
MAD4B_SCP_AI_Approval::$allowed=false;
MAD4B_SCP_Approval_Tickets::$ticket=$before_ticket;
$calls=MAD4B_SCP_AI_Approval::$calls;
$bad=$preflight_input;unset($bad['expected_payload_sha256']);
$extra=$preflight_input;$extra['authorizing']=true;
$invalid_digest=$preflight_input;$invalid_digest['expected_classification_sha256']='bad';
foreach(array($bad,$extra,$invalid_digest) as $invalid) {
    $r=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($invalid);
    mad4b_handoff_assert(is_wp_error($r) && $r->get_error_code()==='mad4b_ai_preflight_invalid','Malformed input must fail before delegation lookup.');
}
mad4b_handoff_assert(MAD4B_SCP_AI_Approval::$calls===$calls,'Invalid input reached decision delegation.');
MAD4B_SCP_Approval_Tickets::$ticket['provider']='mad4b-original305-incident';
$r=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($preflight_input);
mad4b_handoff_assert($r['independent_incident_review_required'] && !$r['eligible_at_observation'] && MAD4B_SCP_AI_Approval::$calls===$calls,'Incident provider alias must also remain independent.');
MAD4B_SCP_Approval_Decision_Admin::$candidate['profile_ready']=true;
$observations=array(
    array(array(),'ORIGINAL305_OBSERVATION_UNAVAILABLE',null),
    array(array('observation'=>array('fresh'=>true,'legacy_hold_present'=>true)),'ORIGINAL305_INDEPENDENT_INCIDENT_REVIEW_REQUIRED',true),
    array(array('observation'=>array('fresh'=>true,'legacy_hold_present'=>false,'signed_readiness_admitted'=>true)),'ORIGINAL305_SIGNED_READINESS_NOT_OBSERVED',false),
    array(array('observation'=>array('fresh'=>true,'legacy_hold_present'=>false,'signed_readiness_admitted'=>true),'wordpress_original_signed_readiness_admitted'=>true),'',false)
);
foreach($observations as $case) {
    MAD4B_SCP_Original305_Incident_Review::$projection=$case[0];
    $r=MAD4B_SCP_Approval_Handoff_Adapter::remote_status();
    mad4b_handoff_assert($r['original305']['hold_present']===$case[2],'Unknown HOLD state must not collapse to false.');
    mad4b_handoff_assert($case[1]==='' ? empty($r['blockers']) : in_array($case[1],$r['blockers'],true),'Original305 status blocker mismatch.');
    foreach(array('authorizing','mutation_performed','decision_exposed','signature_issued','execution_authorized') as $key)
        mad4b_handoff_assert($r[$key]===false,'Status must remain non-authorizing: '.$key);
}
MAD4B_SCP_Approval_Decision_Admin::$candidate['environment']='production';
$r=MAD4B_SCP_Approval_Handoff_Adapter::remote_status();
mad4b_handoff_assert(in_array('ENVIRONMENT_SPECIFIC_AUTHORITY_REVIEW_REQUIRED',$r['blockers'],true) && !$r['execution_authorized'],'Production may not inherit Staging authority.');
MAD4B_SCP_Site_Profile::$enrolled=false;
mad4b_handoff_assert(is_wp_error(MAD4B_SCP_Approval_Handoff_Adapter::remote_status()),'Remote status must enforce enrolled administrator.');
echo "mad4b.approval-handoff.runtime.v1: PASS\n";
