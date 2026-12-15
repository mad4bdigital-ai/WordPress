<?php
/** Pure read-only WordPress Site Health + existing Query Monitor bridge model. */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['allowed'] = true;
$GLOBALS['administrator'] = false;
$GLOBALS['registered_abilities'] = array();
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['native_hooks'][] = $hook; }
function current_user_can( $cap ) { return $GLOBALS['administrator']; }
function wp_register_ability( $name, $args ) { $GLOBALS['registered_abilities'][ $name ] = $args; }
function wp_has_ability( $name ) { return isset( $GLOBALS['registered_abilities'][ $name ] ); }
function wp_salt( $ctx ) { return 'fixture-secret'; }
function get_option( $k, $fallback = false ) { return array(); }
function is_admin() { return false; }
class WP_Error { public $code; public function __construct( $code ) { $this->code = $code; } }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class MAD4B_SCP_Policy { public static function can_read() { return $GLOBALS['allowed']; } }
class MAD4B_SCP_Site_Profile {
    public static $bound = true;
    public static function status() {
        return array( 'configured_environment' => 'staging',
            'configured' => self::$bound, 'authority_ready' => self::$bound,
            'origin_match' => true, 'environment_match' => true,
            'deployment_binding_match' => self::$bound,
            'mutation_pending_audit' => false );
    }
}
class MAD4B_SCP_Query_Monitor_Evidence_Bridge {}
class MAD4B_SCP_Frontend_Origin_Diagnostic {}
require __DIR__ . '/../bootstrap/mad4b-native-incident-mu.php';
require __DIR__ . '/../includes/class-mad4b-scp-native-runtime-diagnostics.php';
$check = static function ( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); };
MAD4B_SCP_Native_Runtime_Diagnostics::boot();
MAD4B_SCP_Native_Runtime_Diagnostics::register_ability();
// Both services must coexist; diagnostics cannot replace pending scratch jobs
// or remove their source-owned plan/readback/cleanup capability contracts.
require __DIR__ . '/../includes/class-mad4b-scp-native-recovery.php';
MAD4B_SCP_Native_Recovery::register_abilities();
foreach ( array( 'mad4b/native-recovery-status', 'mad4b/native-recovery-plan',
    'mad4b/native-recovery-start', 'mad4b/native-recovery-readback', 'mad4b/native-recovery-cleanup' ) as $legacy ) {
    $check( isset( $GLOBALS['registered_abilities'][$legacy] ), 'Existing native recovery ability removed: ' . $legacy );
}
$check( MAD4B_SCP_Native_Recovery::STATUS !== MAD4B_SCP_Native_Runtime_Diagnostics::ABILITY,
    'Diagnostics reused the scratch recovery ability identity' );
$check( isset( $GLOBALS['registered_abilities'][MAD4B_SCP_Native_Runtime_Diagnostics::ABILITY] ), 'governed read ability unavailable' );
$meta = $GLOBALS['registered_abilities'][MAD4B_SCP_Native_Runtime_Diagnostics::ABILITY]['meta'];
$check( $meta['annotations']['readonly'] && ! $meta['show_in_rest'], 'remote read surface misclassified' );
$status = MAD4B_SCP_Native_Runtime_Diagnostics::status();
$check( ! is_wp_error( $status ) && $status['site_profile_staging_enrolled'] && $status['read_only'] && ! $status['authority_granted'], 'status not restricted to verified read evidence' );
// An incomplete Site Profile must remain diagnostic-only and cannot
// pretend to be an enrolled Staging acceptance.
MAD4B_SCP_Site_Profile::$bound = false;
$unbound = MAD4B_SCP_Native_Runtime_Diagnostics::status();
$check( true === $unbound['local_diagnostics_available'] && false === $unbound['local_diagnostics_require_site_profile'], 'local diagnosis independent of identity' );
$check( is_array( $unbound ) && false === $unbound['read_only_scope_ready']
    && false === $unbound['site_profile_staging_enrolled']
    && false === $unbound['paired_probe']['available'],
    'Unbound Site Profile incorrectly admitted Staging paired probe' );
MAD4B_SCP_Site_Profile::$bound = true;
$check( 'QUERY_MONITOR_NOT_LOADED_IN_THIS_REQUEST' === $status['query_monitor']['status'] && ! $status['query_monitor']['collector_snapshot_taken_in_this_read'], 'Query Monitor unknown runtime mislabeled absent' );
$check( 'RECORDER_NOT_ACTIVE' === $status['incidents']['state'], 'fallback fatal recorder state incorrect' );
$check( 'NOT_TESTED_BY_SITE_LOCAL_DIAGNOSTICS' === $status['external_mcp_acceptance']['state']
    && false === $status['external_mcp_acceptance']['initialize_verified']
    && false === $status['external_mcp_acceptance']['tools_list_verified']
    && false === $status['external_mcp_acceptance']['tools_call_verified']
    && true === $status['external_mcp_acceptance']['absence_of_logged_denial_does_not_prove_absence_of_request'],
    'Local REST/MCP readiness falsely implied successful external ChatGPT transport' );
$probe = MAD4B_SCP_Native_Runtime_Diagnostics::project_probe( array( 'state' => 'FRONTEND_LOOPBACK_5XX_REST_REACHABLE', 'results' => array( 'homepage' => array( 'http_status' => 500, 'body' => 'SECRET_UNSAFE' ), 'rest_root' => array( 'http_status' => 200 ) ) ) );
$check( 500 === $probe['homepage']['http_status'] && 200 === $probe['rest_root']['http_status'] && false === $probe['root_cause_proven'], '500/200 drift label false acceptance' );
$check( strpos( json_encode( $probe ), 'SECRET_UNSAFE' ) === false, 'HTTP body entered persisted projection' );
$GLOBALS['allowed'] = false;
$check( is_wp_error( MAD4B_SCP_Native_Runtime_Diagnostics::status() ), 'read denied identity was permitted' );
$GLOBALS['administrator'] = true;
$check( ! is_wp_error( MAD4B_SCP_Native_Runtime_Diagnostics::status() ), 'local admin could not read native diagnostics' );
$ui = file_get_contents( __DIR__ . '/../includes/class-mad4b-scp-runtime-components-admin-ui.php' );
$check( strpos( $ui, "'diagnostics' => __( 'Diagnostics & Recovery'" ) !== false, 'missing native diagnostics tab' );
$check( strpos( $ui, 'wp_nonce_field( MAD4B_SCP_Native_Runtime_Diagnostics::NONCE_ACTION )' ) !== false, 'admin POST missing nonce' );
$check( strpos( $ui, "'site-health.php'" ) !== false && strpos( $ui, 'plugins.php?s=query-monitor' ) !== false, 'native WordPress tools not linked' );
class MAD4B_SCP_Plugin_Discovery {
    public static $calls = 0;
    public static function capability_graph() {
        self::$calls++;
        return array( 'contract' => 'mad4b.plugin-capability-graph.v1', 'complete' => false, 'installed_plugin_count' => 2,
            'items' => array( array( 'active' => true, 'dependency_gap' => true, 'plugin_file' => 'test/test.php',
                'declared_dependencies' => array( array( 'slug' => 'missing', 'installed' => false, 'active' => false ), array( 'slug' => 'ready', 'installed' => true, 'active' => true ) ) ),
                array( 'active' => false, 'dependency_gap' => true, 'plugin_file' => 'inactive/plugin.php', 'declared_dependencies' => array( array( 'slug' => 'missing', 'active' => false ) ) ) ) );
    }
}
$check( 'NOT_REQUESTED' === MAD4B_SCP_Native_Runtime_Diagnostics::status()['plugin_dependencies']['state'] && 0 === MAD4B_SCP_Plugin_Discovery::$calls, 'default status triggered graph' );
$deps = MAD4B_SCP_Native_Runtime_Diagnostics::status( array( 'include_plugin_dependencies' => true ) )['plugin_dependencies'];
$check( 1 === MAD4B_SCP_Plugin_Discovery::$calls && 'DISCOVERY_PARTIAL' === $deps['state'] && ! $deps['complete'], 'partial graph falsely complete' );
$check( count( $deps['dependency_gaps'] ) === 1 && count( $deps['dependency_gaps'][0]['dependencies'] ) === 1 && 'missing' === $deps['dependency_gaps'][0]['dependencies'][0]['slug'], 'active dependency gap projection incorrect' );
$check( ! $deps['authority_granted'] && ! $deps['root_cause_proven'], 'dependency graph granted authority or claimed causality' );
echo "PASS optional dependency graph projection: 4/4\n";
echo "PASS native WordPress Recovery: registered MCP read, QM reuse, Site Health, 500/200 projection, nonce UI, fail-closed permissions\n";

$GLOBALS['allowed'] = new WP_Error('policy_failed');
$GLOBALS['administrator'] = false;
$check(is_wp_error(MAD4B_SCP_Native_Runtime_Diagnostics::status()), 'WP_Error policy denial became truthy diagnostic access');

$GLOBALS['administrator'] = true;
$check('NOT_REQUESTED' === MAD4B_SCP_Native_Runtime_Diagnostics::status()['callback_ownership']['state'], 'default inventory must remain lazy');
$check(!class_exists('MAD4B_SCP_Runtime_Callback_Ownership',false), 'default read loaded reflection module');
$check('NOT_REQUESTED' === MAD4B_SCP_Native_Runtime_Diagnostics::status(['include_callback_ownership'=>'true'])['callback_ownership']['state'], 'nonboolean opt-in accepted');
$ownership = MAD4B_SCP_Native_Runtime_Diagnostics::status(['include_callback_ownership'=>true])['callback_ownership'];
$check('INVENTORY_UNAVAILABLE' === $ownership['state'] && !$ownership['timing_attribution_available'] && !$ownership['authority_granted'], 'missing hook runtime misclassified');
$check('boolean' === $GLOBALS['registered_abilities'][MAD4B_SCP_Native_Runtime_Diagnostics::ABILITY]['input_schema']['properties']['include_callback_ownership']['type'], 'missing native ability schema');
echo "PASS optional callback ownership: 5/5\n";
