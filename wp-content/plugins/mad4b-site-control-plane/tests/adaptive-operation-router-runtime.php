<?php
/* Adaptive route selection is evidence preparation, never mutation execution. */
define( 'ABSPATH', __DIR__ );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function sanitize_key( $x ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $x ) ); }
function add_action( $hook, $callback, $priority = 10 ) {}
$GLOBALS['abilities'] = array();
function wp_register_ability( $name, $definition ) { $GLOBALS['abilities'][ $name ] = $definition; }
function wp_has_ability( $name ) { return isset( $GLOBALS['abilities'][ $name ] ); }
function require_route( $yes, $why ) {
    if ( ! $yes ) { fwrite( STDERR, 'FAIL: ' . $why . PHP_EOL ); exit( 1 ); }
}
class MAD4B_SCP_Policy {
    public static $can = true;
    public static function can_read() { return self::$can; }
}
class MAD4B_SCP_Servers {
    public static $base = array( 'mad4b/read-execute', 'mad4b/write-execute',
        'mad4b/enrollment-execute', 'mad4b/developer-execute' );
    public static function chatgpt_base_tools() { return self::$base; }
}
class MAD4B_SCP_Operation_Registry {
    public static function discover( $input ) {
        if ( $input['operation'] !== 'create_trip' )
            return new WP_Error( 'mad4b_operation_not_registered' );
        return array( 'planner' => 'example/trip-plan',
            'executor' => 'example/trip-apply' );
    }
}
// A registered semantic operation is reviewed by the dependency planner
// before route selection. The fixture needs to supply this independent read
// gate rather than treating its deliberate absence as a successful route.
class MAD4B_SCP_Capability_Dependency_Planner {
    public static $ready = true;
    public static function inspect( $input ) {
        return self::$ready ? array( 'missing_registered_abilities' => array() )
            : new WP_Error( 'mad4b_dependency_planner_blocked' );
    }
}
class MAD4B_SCP_Unified_Capability_Gateway {
    public static function search( $input ) {
        if ( 'nonexistent' === $input['task'] ) return array( 'items' => array() );
        if ( false !== strpos( (string) $input['task'], 'update plugin' ) ) return array(
            'items' => array(
                array( 'ability_name' => 'example/control-plane-update-status',
                    'relevance_score' => 78, 'declared_readonly' => true ),
                array( 'ability_name' => 'example/control-plane-selected-head-plan',
                    'relevance_score' => 74, 'declared_readonly' => true ),
                array( 'ability_name' => 'example/wp-native-build-plan',
                    'relevance_score' => 66, 'declared_readonly' => true ),
            ) );
        if ( false !== strpos( (string) $input['task'], 'build package' ) ) return array(
            'items' => array(
                array( 'ability_name' => 'example/control-plane-update-status',
                    'relevance_score' => 78, 'declared_readonly' => true ),
                array( 'ability_name' => 'example/control-plane-selected-head-plan',
                    'relevance_score' => 74, 'declared_readonly' => true ),
                array( 'ability_name' => 'example/wp-native-build-plan',
                    'relevance_score' => 66, 'declared_readonly' => true ),
            ) );
        return array( 'items' => array(
            array( 'ability_name' => 'example/trip-apply',
                'relevance_score' => 20 ),
            array( 'ability_name' => 'example/trip-plan',
                'relevance_score' => 18 ),
        ) );
    }
    public static function prepare( $input, $transport = 'internal' ) {
        $items = array();
        foreach ( $input['ability_names'] as $name ) {
            $read = substr( $name, -5 ) === '-plan' || substr( $name, -7 ) === '-status';
            $enrollment = strpos( $name, 'example/enroll-' ) === 0;
            $developer = strpos( $name, 'example/developer-' ) === 0;
            $lane = $enrollment ? 'enrollment' :
                ( $developer ? 'developer' : ( $read ? 'read' : 'write' ) );
            $items[] = array(
                'ability_name' => $name, 'execution_eligible' => true,
                'preparation_receipt_ready' => true,
                'preparation_receipt' => 'SIGNED_FIXTURE_RECEIPT_' . $name,
                'descriptor_sha256' => str_repeat( 'd', 64 ),
                'input_schema_sha256' => str_repeat( 'a', 64 ),
                'classification_sha256' => str_repeat( 'b', 64 ),
                'authority_scope_sha256' => str_repeat( 'c', 64 ),
                'classification' => $read ? 'read' : 'write',
                'execution' => array( 'state' => $enrollment
                    ? 'requires_operation_resolution' : 'governed_dispatch',
                    'expected_execution_lane' => $enrollment ? '' : $lane,
                    'dispatch_tool' => $enrollment ? 'mad4b/enrollment-execute'
                        : ( $developer ? 'mad4b/developer-execute'
                        : ( $read ? 'mad4b/read-execute' : 'mad4b/write-execute' ) ),
                    'expected_input_schema_sha256' => str_repeat( 'a', 64 ),
                    'expected_classification_sha256' => str_repeat( 'b', 64 ) ),
            );
            if ( $name === 'seo/update-meta' ) {
                $items[count($items)-1]['execution']['native_principal_route'] = array(
                    'state'=>'TARGET_NATIVE_PROVIDER_CANDIDATE','ability_name'=>$name,
                    'execution_authorized'=>false,'automatic_fallback_after_denial'=>false );
            }
        }
        return array( 'abilities' => $items );
    }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-global-runtime-lifecycle.php';
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-adaptive-operation-router.php';
MAD4B_SCP_Adaptive_Operation_Router::register_abilities();
require_route( count( $GLOBALS['abilities'] ) === 2, 'two read-only router abilities' );
foreach ( $GLOBALS['abilities'] as $name => $ability ) {
    require_route( $ability['meta']['annotations']['readonly'] === true
        && !$ability['meta']['mcp']['public']
        && !$ability['input_schema']['additionalProperties'],
        'the planner has no mutation or public ungoverned API' );
}
$router = 'MAD4B_SCP_Adaptive_Operation_Router';
$read = $router::plan( array( 'ability_name' => 'example/trip-plan', 'intent' => 'read' ) );
require_route( $read['state'] === 'ROUTE_SELECTED_REQUIRES_EXECUTION_REVALIDATION'
    && $read['selected']['route'] === 'read-execute'
    && $read['selected']['dispatch_tool'] === 'mad4b/read-execute'
    && $read['selected']['preparation_receipt'] === 'SIGNED_FIXTURE_RECEIPT_example/trip-plan'
    && $read['authority_effect'] === 'none', 'read route uses canonical dispatcher and receipt' );
$write = $router::plan( array( 'ability_name' => 'example/trip-apply', 'intent' => 'write' ) );
require_route( $write['state'] === 'ROUTE_SELECTED_REQUIRES_EXECUTION_REVALIDATION'
    && $write['selected']['route'] === 'write-execute'
    && $write['selected']['client_tool_visibility'] === 'UNVERIFIED_UNTIL_HOST_TOOLS_LIST'
    && $write['requires_exact_owner_approval_for_mutations']
    && !$write['production_auto_write_enabled']
    && $write['never_auto_executes'] === true,
    'write route metadata never issues permission or executes' );
require_route( is_array($write['global_runtime_dispatch'])
    && $write['global_runtime_dispatch']['state']==='WAITING_PREFLIGHT'
    && !$write['global_runtime_dispatch']['dispatch_performed']
    && !$write['global_runtime_dispatch']['alternate_mutation_authorized'],
    'Lifecycle must only project a prepared write route without dispatch authority' );
$auto = $router::plan( array( 'task' => 'create trip', 'intent' => 'auto' ) );
require_route( $auto['selected']['ability_name'] === 'example/trip-plan',
    'automatic semantic selection prefers safe read planning when available' );
// A broad update task is an objective, not a request for status alone.
$exact_update = $router::plan( array(
    'task' => 'update plugin to exact PR HEAD', 'intent' => 'read' ) );
require_route( $exact_update['selected']['ability_name'] === 'example/control-plane-selected-head-plan'
    && $exact_update['selected']['execution_lane'] === 'read'
    && !$exact_update['mutation_performed'],
    'exact PR HEAD update selects certified candidate preflight before generic status' );
$status_request = $router::plan( array(
    'task' => 'check status of update plugin', 'intent' => 'read' ) );
require_route( $status_request['selected']['ability_name'] === 'example/control-plane-update-status',
    'explicit status question still ranks status reader first' );
$build_request = $router::plan( array(
    'task' => 'build package for exact PR HEAD', 'intent' => 'read' ) );
require_route( $build_request['selected']['ability_name'] === 'example/wp-native-build-plan',
    'specific WP-Cron BUILD goal selects native build planning, not installation' );
require_route( $router::task_goal_alignment_bonus( array(
    'task' => 'update plugin to exact PR HEAD' ), 'example/wp-native-build-start' ) === 0
    && $router::task_goal_alignment_bonus( array(
    'task' => 'check update plugin status' ), 'example/control-plane-selected-head-plan' ) === 0,
    'goal hints never upgrade an execute endpoint or override explicit status intent' );
$semantic = $router::plan( array( 'operation' => 'create_trip', 'intent' => 'read' ) );
require_route( $semantic['selected']['ability_name'] === 'example/trip-plan',
    'exact operation resolver uses registered planner rather than guessing names' );
$exec = $router::plan( array( 'operation' => 'create_trip', 'phase' => 'execute', 'intent' => 'write' ) );
require_route( $exec['selected']['ability_name'] === 'example/trip-apply',
    'exact static operation executor is described but NOT invoked' );
$unknown = $router::plan( array( 'operation' => 'delete_secret' ) );
require_route( is_wp_error( $unknown ), 'no invented semantic operation aliases' );
$no_result = $router::plan( array( 'task' => 'nonexistent' ) );
require_route( $no_result['state'] === 'NO_REGISTERED_MATCH',
    'unknown tasks return no fabricated adapter' );
$in_doubt = $router::plan( array(
    'task' => 'create trip', 'intent' => 'auto',
    'failed_transport' => 'write-execute', 'failure_code' => 'tool_internal_error' ) );
require_route( $in_doubt['state'] === 'PREVIOUS_WRITE_REQUIRES_INDEPENDENT_READBACK'
    && $in_doubt['selected'] === null,
    'a fallback read may not silently convert a failed write into a replay' );
require_route( is_array($in_doubt['global_runtime_dispatch'])
    && $in_doubt['global_runtime_dispatch']['state']==='NEEDS_RECONCILIATION'
    && !$in_doubt['global_runtime_dispatch']['blind_write_retry_allowed'],
    'Uncertain write transport must reach durable Lifecycle reconciliation, not automatic retry' );
$write_failed = $router::plan( array(
    'ability_name' => 'example/trip-apply', 'intent' => 'write',
    'failed_transport' => 'direct', 'failure_code' => 'tool_not_found' ) );
require_route( $write_failed['selected'] === null,
    'untrusted host-side tool failure report grants no automatic write reroute' );
$read_failed = $router::plan( array(
    'ability_name' => 'example/trip-plan', 'intent' => 'read',
    'failed_transport' => 'read-execute', 'failure_code' => 'connection_reset' ) );
require_route( $read_failed['selected'] === null,
    'failed read dispatcher requires discovery, not pretending another route is active' );
MAD4B_SCP_Servers::$base = array( 'mad4b/read-execute' );
$missing_write = $router::plan( array( 'ability_name' => 'example/trip-apply' ) );
require_route( $missing_write['state'] === 'NO_VERIFIED_ROUTE_AVAILABLE',
    'missing governed write transport is never upgraded to direct privileged mutation' );
MAD4B_SCP_Servers::$base = array( 'mad4b/read-execute', 'mad4b/write-execute' );
require_route( is_wp_error( $router::plan( array(
    'task' => 'a', 'ability_name' => 'example/trip-apply' ) ) ),
    'ambiguous task selection denied' );
require_route( is_wp_error( $router::plan( array(
    'ability_name' => 'mad4b/x', 'unexpected_transport' => 'breakglass' ) ) ),
    'unknown routing fields cannot inject privileged lanes' );
require_route( is_wp_error( $router::plan( array(
    'ability_name' => 'example/trip-apply', 'max_candidates' => 1000 ) ) ),
    'bounded candidate planning' );
MAD4B_SCP_Policy::$can = false;
require_route( is_wp_error( $router::plan( array( 'ability_name' => 'example/trip-plan' ) ) ),
    'canonical policy reader remains mandatory' );
// Restore canonical read authority AND all previously deliberately removed
// dispatcher transports. The missing-write test may not accidentally deny
// subsequent enrollment/developer semantic routing.
MAD4B_SCP_Policy::$can = true;
MAD4B_SCP_Servers::$base = array(
    'mad4b/read-execute', 'mad4b/write-execute',
    'mad4b/enrollment-execute', 'mad4b/developer-execute',
);
$enrollment = $router::plan( array(
    'ability_name' => 'example/enroll-managed-skills', 'intent' => 'write' ) );
require_route( $enrollment['state'] === 'ENROLLMENT_OPERATION_ID_AND_DIGESTS_REQUIRED'
    && $enrollment['selected']['route'] === 'enrollment-execute'
    && $enrollment['selected']['enrollment_operation_resolution_required'],
    'enrollment operations require exact operation ID plus original registration digests' );
$dev = $router::plan( array(
    'ability_name' => 'example/developer-filesystem', 'intent' => 'write' ) );
require_route( $dev['state'] === 'ISOLATED_DEVELOPER_STEP_UP_REQUIRED'
    && $dev['selected']['route'] === 'developer-execute'
    && $dev['selected']['developer_isolated_step_up_required'],
    'developer lane cannot be changed into ordinary write approval' );
$enrollment_doubt = $router::plan( array(
    'ability_name' => 'example/enroll-managed-skills', 'intent' => 'write',
    'failed_transport' => 'enrollment-execute', 'failure_code' => 'timeout' ) );
require_route( $enrollment_doubt['selected'] === null
    && $enrollment_doubt['state'] === 'PREVIOUS_WRITE_REQUIRES_INDEPENDENT_READBACK',
    'indeterminate enrollment completion cannot be replayed' );
$safe_direct_visibility = $router::plan( array(
    'ability_name' => 'example/trip-apply', 'intent' => 'write',
    'failed_transport' => 'direct', 'failure_code' => 'tool_not_found' ) );
require_route( $safe_direct_visibility['selected'] === null
    && $safe_direct_visibility['failure_resolution']['state'] === 'DIRECT_CLIENT_VISIBILITY_UNVERIFIED'
    && $safe_direct_visibility['failure_resolution']['automatic_retry_allowed'] === false
    && $safe_direct_visibility['failure_resolution']['requires_original_one_time_approval_for_mutation']
    && $safe_direct_visibility['transport_options'][0]['mode'] === 'canonical_governed_dispatch',
    'tool not found advises governed original lane but never blindly reruns writes' );
$denied_lane = $router::failure_advice( array(
    'failed_transport' => 'write-execute',
    'failure_code' => 'approval_denied' ) );
require_route( $denied_lane['state'] === 'AUTHORITY_DENIAL_NO_ALTERNATE_EXECUTION'
    && !$denied_lane['automatic_retry_allowed'],
    'authorization denial cannot be disguised as recoverable transport failure' );
$internal = $router::failure_advice( array(
    'failed_transport' => 'write-execute',
    'failure_code' => 'tool_internal_error' ) );
require_route( $internal['state'] === 'TRANSPORT_RESULT_INDETERMINATE'
    && $internal['requires_independent_readback'],
    'unknown write result requires independent receipt before another attempt' );
require_route( is_wp_error( $router::plan( array(
    'task' => 'create trip', 'intent' => 'auto', 'phase' => 'execute' ) ) ),
    'natural language task never silently authorizes effectful phase' );
$explicit_execution = $router::plan( array(
    'ability_name' => 'example/trip-apply', 'phase' => 'execute', 'intent' => 'write' ) );
require_route( $explicit_execution['selected']['route'] === 'write-execute'
    && $explicit_execution['selection_strategy'] ===
        'live_registered_ability_metadata_schema_pinned_canonical_lane'
    && $explicit_execution['transport_options'][0]['verified_in_host_tools_list'] === false,
    'exact write route is only an untrusted until execution revalidates' );
foreach ( array( 'platform_safety_blocked', 'host_safety_blocked', 'platform_policy_denied',
    'safety_check_rejected', 'automatic_approval_rejected', 'tool_execution_rejected' ) as $code ) {
    $platform = $router::plan( array( 'ability_name' => 'example/trip-apply', 'intent' => 'write',
        'failed_transport' => 'direct', 'failure_code' => $code ) );
    require_route( $platform['selected'] === null && $platform['transport_options'] === array()
        && $platform['alternate_recovery_routes'] === null
        && $platform['state'] === 'HOST_SAFETY_REJECTION_NO_ALTERNATE_EXECUTION'
        && ! $platform['failure_resolution']['plugin_can_remove_host_safety_rejection']
        && ! $platform['failure_resolution']['automatic_retry_allowed']
        && $platform['failure_resolution']['mutation_delivery_state'] === 'unverified'
        && $platform['local_admin_handoff']['requires_independent_readback_first'],
        'platform safety report suggested a retry or alternate remote execution: ' . $code );
}
echo "mad4b.site-control-plane.adaptive-operation-router.runtime.v1: PASS\n";

$native=$router::plan(array('ability_name'=>'seo/update-meta','intent'=>'write'));
require_route($native['selected']['native_principal_route']['ability_name']==='seo/update-meta'
    && $native['candidates'][0]['native_principal_route']===$native['selected']['native_principal_route']
    && !$native['selected']['native_principal_route']['execution_authorized']
    && $native['selected']['dispatch_tool']==='mad4b/write-execute','native principal route travels with original dispatcher');
$failed=$router::plan(array('ability_name'=>'seo/update-meta','intent'=>'write','failed_transport'=>'write-execute','failure_code'=>'permission_denied'));
require_route($failed['selected']===null&&!$failed['failure_resolution']['automatic_retry_allowed'],'native candidate cannot authorize fallback');
echo "native principal adaptive route: PASS\n";
