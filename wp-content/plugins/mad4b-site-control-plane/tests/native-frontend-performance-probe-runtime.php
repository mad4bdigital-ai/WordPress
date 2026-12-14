<?php
/**
 * WordPress native SAVEQUERIES only for an exact Staging signed browser probe.
 * No external provider, raw SQL persistence or DB option mutation.
 */
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
define( 'REST_REQUEST', false );
define( 'SAVEQUERIES', true );
function sanitize_key($v){return preg_replace('/[^a-z0-9_\-]/','',strtolower($v));}
function sanitize_text_field($v){return strip_tags($v);}
$GLOBALS['frontend_probe_is_admin'] = false;
$GLOBALS['frontend_probe_env'] = 'staging';
$GLOBALS['frontend_probe_valid'] = true;
$GLOBALS['frontend_probe_filters'] = array();
$GLOBALS['frontend_probe_option_reads'] = 0;
function is_admin() { return $GLOBALS['frontend_probe_is_admin']; }
function wp_doing_cron() { return false; }
function wp_unslash( $v ) { return $v; }
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['frontend_probe_filters'][ $hook ] = $callback;
}
function remove_filter( $hook, $callback, $priority = 10 ) {
    unset( $GLOBALS['frontend_probe_filters'][ $hook ] );
}
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_option( $name, $default = false ) {
    ++$GLOBALS['frontend_probe_option_reads'];
    if ( 'test_mad4b_browser_request' !== $name ) return $default;
    return array( 'request_id' => '99999999-aaaa-4aaa-aaaa-999999999999',
        'probe_hash' => hash('sha256','99999999-aaaa-4aaa-aaaa-999999999999'),
        'expires_at_epoch' => time() + 300, 'status' => 'pending_external_executor' );
}
final class MAD4B_SCP_Site_Profile {
    public static function current_environment() { return $GLOBALS['frontend_probe_env']; }
}
final class MAD4B_SCP_Live_Acceptance_Observer {
    public static function staging_capture_allowed() { return $GLOBALS['frontend_probe_valid']; }
}
final class MAD4B_SCP_Remote_Operation_Parity {
    const BROWSER_REQUEST_OPTION = 'test_mad4b_browser_request';
}
final class WPDB_Native_Probe {
    public $save_queries = false;
    public $queries = array();
}
global $wpdb;
$wpdb = new WPDB_Native_Probe();
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-query-monitor-evidence-bridge.php';

$c='MAD4B_SCP_Query_Monitor_Evidence_Bridge';
function assert_native( $ok, $message ) {
    if ( !$ok ) { fwrite( STDERR, 'FAIL ' . $message . "\n" ); exit(1); }
}
assert_native( $c::passive_frontend_should_sample( str_repeat('0',64) )
    && !$c::passive_frontend_should_sample( '01' . str_repeat('a',62) ),
    'request-local one-in-eight sampling is deterministic and bounded' );
$_GET = array();
assert_native( $c::maybe_capture_native_wpdb_queries() === false
    && $GLOBALS['frontend_probe_option_reads']===0 && !$wpdb->save_queries,
    'normal visitors must have zero native probe work' );
$_GET = array( 'mad4b_frontend_probe' => 'malformed' );
assert_native( $c::maybe_capture_native_wpdb_queries() === false
    && $GLOBALS['frontend_probe_option_reads']===0,
    'invalid request is rejected before option reading' );
$_GET = array( 'mad4b_frontend_probe' => '99999999-aaaa-4aaa-aaaa-999999999999' );
$GLOBALS['frontend_probe_env'] = 'production';
assert_native( $c::maybe_capture_native_wpdb_queries() === false
    && $GLOBALS['frontend_probe_option_reads']===0, 'production never instruments' );
$GLOBALS['frontend_probe_env'] = 'staging';
$GLOBALS['frontend_probe_is_admin'] = true;
assert_native( $c::maybe_capture_native_wpdb_queries() === false, 'admin never instruments' );
$GLOBALS['frontend_probe_is_admin'] = false;
$GLOBALS['frontend_probe_valid'] = false;
assert_native( $c::maybe_capture_native_wpdb_queries() === false, 'missing signed acceptance denied' );
$GLOBALS['frontend_probe_valid'] = true;
// Real WordPress 7.x uses the constant and has no mutable save_queries property.
$wpdb = new class { public $queries = array(); };
assert_native( $c::maybe_capture_native_wpdb_queries() === true
    && !property_exists($wpdb,'save_queries')
    && !isset($GLOBALS['frontend_probe_filters']['query']), 'native constant-backed capture requires no invented wpdb property or query mutation' );
// Model QM_DB clearing raw query rows while native WordPress still logs.
assert_native( isset($GLOBALS['frontend_probe_filters']['log_query_custom_data']), 'signed probe registers native query hook' );
$wpdb->queries = array();
$original = array('provider_data'=>'untouched');
for($i=0;$i<405;++$i) {
    $returned=$c::capture_native_probe_query($original, 'SELECT private_marker FROM example', 0.001, 'Provider::load');
    assert_native($returned===$original,'native query log metadata unchanged');
}
$m=new ReflectionMethod($c,'query_performance_profile');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$profile=$m->invoke(null);
assert_native($profile['available']===true && $profile['query_rows_observed']===400 && $profile['duplicate_query_count']===399,'bounded native evidence survives QM raw row clearing');
assert_native($profile['collection_coverage']['state']==='partial_request_observation' && $profile['collection_coverage']['request_effect_absence_proven']===false,'partial observation not presented as whole request');
assert_native(strpos(json_encode($profile),'private_marker')===false && $profile['raw_sql_returned']===false,'no raw SQL retained in profile');
assert_native(!isset($GLOBALS['frontend_probe_filters']['log_query_custom_data']),'native logging hook removed at cap');
echo "NATIVE_FRONTEND_PERFORMANCE_PROBE_PASS\n";
