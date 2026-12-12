<?php
// Structural registration must not depend on request identity arriving later.
define( 'ABSPATH', __DIR__ );
function add_action() {} function add_filter() {}
function sanitize_key( $value ) { return $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][$name] ?? $default; }
function wp_has_ability( $name ) { return isset( $GLOBALS['abilities'][$name] ); }
function wp_get_ability( $name ) { return $GLOBALS['abilities'][$name] ?? null; }
function wp_get_abilities() { throw new RuntimeException( 'Registration notice scanned the Ability universe' ); }
class MAD4B_SCP_MCP_Catalog_Diagnostics {
 const MAX_TOOLS = 36; const MAX_SERIALIZED_TOOL_BYTES = 98304;
 static function optional_projections( $catalog ) { return array(); }
 static function preflight() { throw new RuntimeException( 'Deep MCP catalog inspection failed' ); }
}
class MAD4B_SCP_Catalog_Object_Store {
 public static $status_calls = 0; public static $throw_on_status = false;
 static function status() {
  ++self::$status_calls;
  if ( self::$throw_on_status ) throw new RuntimeException( 'Simulated deep catalog storage backend failure' );
  return array( 'indexed_bytes' => 0, 'indexed_objects' => 0 );
 }
}
class MAD4B_SCP_MCP_Protocol_Profile {
 static function status() { throw new RuntimeException( 'Simulated optional protocol provider failure' ); }
}
class WP_Error {
 private $code; private $message; private $data;
 function __construct( $code, $message, $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
 function get_error_code() { return $this->code; }
 function get_error_message() { return $this->message; }
 function get_error_data() { return $this->data; }
}
class MAD4B_SCP_Site_Profile {
 static function configured() { return true; } static function current_environment() { return 'staging'; }
 static function origin_enrolled() { return true; } static function site_urls_match_enrollment() { return true; }
 static function site_uuid() { return 'fixture'; } static function current_origin() { return 'https://ci.test'; } static function revision() { return 1; }
}
class MAD4B_SCP_Policy {
 static function can_read() { return true; }
 static function can_breakglass() { $GLOBALS['identity_checks']++; return false; }
}
class MAD4B_SCP_Authorization { static function execution_boundary_verified( $ability ) { return false; } }
class MAD4B_SCP_Execution_Fence {
 static function require_projected_call_seal( $ability ) { $GLOBALS['projection_seal_requirements'][] = (string) $ability; return true; }
 static function final_execution_wrapper_verified( $ability ) { return true; }
 static function seal_projected_call( $ability, $args, $tool, $server ) { return true; }
}
class MAD4B_SCP_Servers {
 public static $census_calls = 0;
 static function chatgpt_base_tools() { return array(); } static function chatgpt_reviewed_direct_step_up_tools() { ++self::$census_calls; return array(); }
 static function core_tools( $server ) { return array(); } static function provider_for_ability( $server, $ability ) { return 'runtime-fixture'; }
 static function provider_for_capability_descriptor( $server, $ability ) { return 'fixture'; }
}
class Ability {
 protected $execute_callback; protected $permission_callback;
 function __construct() { $this->execute_callback = static function() {}; $this->permission_callback = static function() {}; }
 function get_meta() { return array( 'annotations' => array( 'readonly' => true ), 'mcp' => array( 'surface' => 'breakglass' ) ); }
 function get_input_schema() { return array( 'type' => 'object', 'properties' => array() ); }
 function get_output_schema() { return array( 'type' => 'object' ); }
 function get_category() { return 'mad4b-read'; } function get_label() { return 'Sensitive read'; } function get_description() { return 'fixture'; }
 function execute() { throw new RuntimeException( 'Forbidden callback reached' ); }
}
require __DIR__ . '/../includes/class-mad4b-scp-ability-contract-inspector.php';
require __DIR__ . '/../includes/class-mad4b-scp-chatgpt-tool-projection.php';
require __DIR__ . '/../includes/class-mad4b-scp-ability-catalog-transport.php';
$name = 'fixture/breakglass'; $GLOBALS['abilities'][$name] = new Ability(); $GLOBALS['identity_checks'] = 0; $GLOBALS['projection_seal_requirements'] = array();
$row = MAD4B_SCP_ChatGPT_Tool_Projection::describe_ability( $name );
$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION] = array( 'contract' => MAD4B_SCP_ChatGPT_Tool_Projection::CONTRACT, 'revision' => 1, 'binding' => MAD4B_SCP_ChatGPT_Tool_Projection::current_binding(), 'abilities' => array( $name => $row ) );
if ( array( $name ) !== MAD4B_SCP_ChatGPT_Tool_Projection::projected_ability_names() || 0 !== $GLOBALS['identity_checks'] ) throw new RuntimeException( 'Registration evaluated pre-auth identity' );
$snapshot = MAD4B_SCP_ChatGPT_Tool_Projection::registration_diagnostic_snapshot();
if ( 1 !== $snapshot['stored_count'] || 1 !== $snapshot['effective_count'] || $snapshot['abilities'][0]['stale'] || $snapshot['catalog_preflight_performed'] || $snapshot['universe_scan_performed'] || 0 !== $GLOBALS['identity_checks'] ) throw new RuntimeException( 'Registration bookkeeping changed projection or evaluated authority' );
$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION]['abilities'][$name]['classification_sha256'] = str_repeat( '0', 64 );
$snapshot = MAD4B_SCP_ChatGPT_Tool_Projection::registration_diagnostic_snapshot();
if ( 0 !== $snapshot['effective_count'] || ! $snapshot['abilities'][0]['stale'] ) throw new RuntimeException( 'Registration bookkeeping missed classification drift' );
$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION]['abilities'][$name] = $row;
$recovery = MAD4B_SCP_ChatGPT_Tool_Projection::recovery_plan();
if ( is_wp_error( $recovery ) || ! empty( $recovery['mutation_performed'] )
    || ! empty( $recovery['retained_ability_names'] )
    || 'BLOCKED_NO_MUTATION' !== ( $recovery['state'] ?? '' )
    || ! isset( $recovery['excluded_abilities'][$name] ) ) {
    throw new RuntimeException( 'Stale projection recovery planner retained Breakglass or mutated live selection' );
}
echo "PASS read-only projection recovery: sensitive saved tool excluded without scanning or changing site-global settings\n";
echo "PASS registration bookkeeping: no DTO build, universe scan or permission callback\n";
$tool = new class { function get_adapter_meta() { return array( 'ability' => 'fixture/breakglass' ); } };
$server = new class { function get_server_id() { return 'mad4b-chatgpt'; } };
$denied = MAD4B_SCP_ChatGPT_Tool_Projection::guard_tool_call( array(), 'fixture-breakglass', $tool, $server );
if ( ! is_wp_error( $denied ) || 'mad4b_projection_breakglass_disabled' !== $denied->get_error_code() || 1 !== $GLOBALS['identity_checks'] ) throw new RuntimeException( 'Execution did not check post-auth authority' );
if ( array( $name ) !== $GLOBALS['projection_seal_requirements'] ) throw new RuntimeException( 'Execution did not arm final projected-call admission before authority checks' );
$wire_error = MAD4B_SCP_Ability_Catalog_Transport::mcp_result( new WP_Error( 'mad4b_catalog_snapshot_expired', 'Expired', array( 'status' => 410, 'private' => 'do not expose' ) ) );
$envelope = json_decode( $wire_error->get_error_message(), true );
if ( 410 !== $envelope['status'] || isset( $envelope['private'] ) ) throw new RuntimeException( 'Bounded MCP error contract lost status or exposed data' );
echo "PASS projection lifecycle: identity-free registration, guarded execution and bounded Adapter error envelope\n";

$protected_tool = new class( $GLOBALS['abilities'][$name] ) {
 protected $ability;
 function __construct( $ability ) { $this->ability = $ability; }
};
$callbacks = MAD4B_SCP_ChatGPT_Tool_Projection::callback_identity( $protected_tool );
if ( ! is_array( $callbacks ) || 2 !== count( $callbacks ) || ! is_callable( $callbacks[0] ) || ! is_callable( $callbacks[1] ) ) throw new RuntimeException( 'Protected callback identity unavailable on supported PHP' );
echo "PASS protected reflection: Adapter Ability and callbacks accessible on PHP 7.4+\n";

// A summary-only status request must remain available even when optional
// catalog storage and protocol diagnostics would throw an exception.
$before_status_calls = MAD4B_SCP_Catalog_Object_Store::$status_calls;
MAD4B_SCP_Catalog_Object_Store::$throw_on_status = true;
$summary = MAD4B_SCP_ChatGPT_Tool_Projection::status( array( 'detail' => 'summary' ) );
if ( ! is_array( $summary ) || empty( $summary['bounded_status'] )
    || ! empty( $summary['catalog_preflight_performed'] )
    || empty( $summary['storage']['measurements_deferred'] )
    || 'summary_metadata_only' !== $summary['storage']['reason']
    || MAD4B_SCP_Catalog_Object_Store::$status_calls !== $before_status_calls
    || 'deferred' !== $summary['protocol_profile']['state']
    || ! empty( $summary['protocol_profile_inspection_performed'] )
    || empty( $summary['read_only'] ) || ! empty( $summary['mutation_performed'] ) ) {
    throw new RuntimeException( 'Summary unexpectedly ran deep storage SQL or lost fail-soft protocol metadata' );
}
// Explicitly requested protocol inspection remains fail-soft, without authorizing anything.
$protocol = MAD4B_SCP_ChatGPT_Tool_Projection::status( array( 'include_protocol_profile' => true ) );
if ( ! is_array( $protocol ) || empty( $protocol['protocol_profile_inspection_performed'] )
    || 'mad4b_protocol_diagnostic_unavailable' !== ( $protocol['protocol_profile']['blocker'] ?? '' )
    || MAD4B_SCP_Catalog_Object_Store::$status_calls !== $before_status_calls
    || empty( $protocol['read_only'] ) || ! empty( $protocol['mutation_performed'] ) ) {
    throw new RuntimeException( 'Opt-in protocol failure did not degrade safely' );
}
$deep = MAD4B_SCP_ChatGPT_Tool_Projection::status( array( 'include_catalog_preflight' => true ) );
if ( empty( $deep['catalog_preflight_performed'] )
    || 'mad4b_catalog_preflight_exception' !== $deep['catalog_preflight_error_code']
    || 'mad4b_catalog_storage_diagnostic_unavailable' !== $deep['storage']['error_code']
    || MAD4B_SCP_Catalog_Object_Store::$status_calls !== $before_status_calls + 1
    || empty( $deep['read_only'] ) || ! empty( $deep['mutation_performed'] ) ) {
    throw new RuntimeException( 'Explicit deep storage/catalog failure did not degrade safely' );
}
// Existing site-global projections can grow; each change request remains
// limited to 64. The original method plans only and invokes no Ability.
$original_projection=$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION];
$large=array();
for($i=0;$i<130;$i++)$large['test/projected-'.$i]=array('id'=>$i);
$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION]['abilities']=$large;
$desired_method=new ReflectionMethod('MAD4B_SCP_ChatGPT_Tool_Projection','desired_names');
if(PHP_VERSION_ID<80100)$desired_method->setAccessible(true);
$expanded=$desired_method->invoke(null,array('mode'=>'add',
 'ability_names'=>array('test/projected-130')));
if(!is_array($expanded)||count($expanded)!==131
 ||!in_array('test/projected-130',$expanded,true))
 throw new RuntimeException('Existing projection incorrectly capped at 64');
$too_many=array();
for($i=0;$i<65;$i++)$too_many[]='test/new-'.$i;
$blocked=$desired_method->invoke(null,array('mode'=>'replace','ability_names'=>$too_many));
if(!is_wp_error($blocked)
 ||$blocked->get_error_code()!=='mad4b_chatgpt_projection_change_batch_too_large')
 throw new RuntimeException('Per-request projection batch bypassed 64 tools');
$GLOBALS['options'][MAD4B_SCP_ChatGPT_Tool_Projection::OPTION]=$original_projection;
echo "PASS dynamic projection is unbounded in stored count with bounded batches
";
echo "PASS projection summary remains bounded and deep dependencies fail soft\\n";

// Keep the original real inspector in this regression, including classification
// and binding checks for selected rows. Negative lookups need no census.
$projection_option = MAD4B_SCP_ChatGPT_Tool_Projection::OPTION;
$saved_projection = $GLOBALS['options'][$projection_option];
$before = MAD4B_SCP_Servers::$census_calls;
for ( $i = 0; $i < 1000; ++$i ) {
    if ( MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'fixture/absent-' . $i ) )
        throw new RuntimeException( 'Absent projection unexpectedly effective' );
}
$GLOBALS['options'][$projection_option]['abilities']['fixture/malformed'] = 'bad';
if ( MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( 'fixture/malformed' )
    || MAD4B_SCP_Servers::$census_calls !== $before )
    throw new RuntimeException( 'Negative lookup unnecessarily enumerated census' );
if ( ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( $name )
    || MAD4B_SCP_Servers::$census_calls !== $before + 1 )
    throw new RuntimeException( 'Selected projection lost original inspection' );
$GLOBALS['options'][$projection_option]['abilities'][$name]['classification_sha256'] = str_repeat( '0', 64 );
if ( MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( $name ) )
    throw new RuntimeException( 'Classification drift not detected' );
$GLOBALS['options'][$projection_option]['abilities'] = array();
$before = MAD4B_SCP_Servers::$census_calls;
if ( array() !== MAD4B_SCP_ChatGPT_Tool_Projection::effective_projection_rows()
    || MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( $name )
    || MAD4B_SCP_Servers::$census_calls !== $before )
    throw new RuntimeException( 'Empty registry did not return immediate negative result' );
$GLOBALS['options'][$projection_option] = $saved_projection;
echo "PASS negative projection census fastpath with original inspector and fresh classification checks\n";
