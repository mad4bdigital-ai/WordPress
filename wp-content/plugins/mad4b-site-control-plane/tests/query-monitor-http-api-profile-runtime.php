<?php
define( 'ABSPATH', '/tmp/' );
define( 'QM_VERSION', '4.0.7' );

class WP_Error {
	private $code;
	public function __construct( $code ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
$GLOBALS['mad4b_http_updated_option'] = null;
function update_option( $key, $value, $autoload = false ) { $GLOBALS['mad4b_http_updated_option'] = array( 'key' => $key, 'value' => $value ); return true; }

class MAD4B_HTTP_Component {
	public $type;
	private $name;
	public function __construct( $type, $name ) { $this->type = $type; $this->name = $name; }
	public function get_name() { return $this->name; }
}
class MAD4B_HTTP_Trace {
	private $caller;
	private $component;
	public function __construct( $caller, $component ) { $this->caller = $caller; $this->component = $component; }
	public function get_caller() { return (object) array( 'id' => $this->caller ); }
	public function get_component() { return $this->component; }
}
class MAD4B_HTTP_Response {
	public $code;
	public function __construct( $code ) { $this->code = $code; }
}
class MAD4B_HTTP_Collector {
	public $data;
	public function __construct( $requests ) { $this->data = (object) array( 'http' => $requests ); }
	public function get_data() { return $this->data; }
}
class MAD4B_DB_Collector {
	public $data;
	public function __construct( $rows ) { $this->data = (object) array( 'rows' => $rows ); }
	public function get_data() { return $this->data; }
}
class QM_Collectors {
	public static $collectors = array();
	public static function get( $id ) { return isset( self::$collectors[$id] ) ? self::$collectors[$id] : null; }
}

$requests = array();

$r = new stdClass();
$r->host = 'api.example.com';
$r->url = 'https://api.example.com/private/path?token=VERY_SECRET_TOKEN';
$r->args = array( 'method' => 'POST', 'headers' => array( 'Authorization' => 'Bearer VERY_SECRET_TOKEN' ), 'body' => 'PRIVATE_BODY' );
$r->ltime = 0.125;
$r->local = false;
$r->result = new MAD4B_HTTP_Response( 200 );
$r->trace = new MAD4B_HTTP_Trace( 'Plugin_A::sync()', new MAD4B_HTTP_Component( 'plugin', 'Plugin A' ) );
$requests[] = $r;

$r = new stdClass();
$r->host = 'api.example.com';
$r->url = 'https://api.example.com/another?api_key=SECOND_SECRET';
$r->args = array( 'method' => 'GET' );
$r->ltime = 0.075;
$r->local = false;
$r->result = new WP_Error( 'timeout_secret_should_not_leak' );
$r->trace = new MAD4B_HTTP_Trace( 'Plugin_A::status()', new MAD4B_HTTP_Component( 'plugin', 'Plugin A' ) );
$requests[] = $r;

$r = new stdClass();
$r->host = 'staging.example.test';
$r->url = 'https://staging.example.test/wp-json/private?nonce=LOCAL_SECRET';
$r->args = array( 'method' => 'HEAD' );
$r->ltime = 0.010;
$r->local = true;
$r->result = new MAD4B_HTTP_Response( 204 );
$r->trace = new MAD4B_HTTP_Trace( 'Core_Check::run()', new MAD4B_HTTP_Component( 'plugin', 'MAD4B Core' ) );
$requests[] = $r;

QM_Collectors::$collectors['http'] = new MAD4B_HTTP_Collector( $requests );

$db_rows = array(
	array(
		'sql' => 'SELECT * FROM private_table WHERE token = "DB_SECRET"',
		'ltime' => 0.010,
		'trace' => new MAD4B_HTTP_Trace( 'Plugin_DB::load()', new MAD4B_HTTP_Component( 'plugin', 'Plugin DB' ) ),
	),
	array(
		'sql' => 'SELECT * FROM private_table WHERE token = "DB_SECRET"',
		'ltime' => 0.012,
		'trace' => new MAD4B_HTTP_Trace( 'Plugin_DB::load()', new MAD4B_HTTP_Component( 'plugin', 'Plugin DB' ) ),
	),
	array(
		'sql' => 'SELECT * FROM slow_private_table',
		'ltime' => 0.080,
		'trace' => new MAD4B_HTTP_Trace( 'Slow_DB::load()', new MAD4B_HTTP_Component( 'plugin', 'Slow DB' ) ),
	),
);
QM_Collectors::$collectors['db_queries'] = new MAD4B_DB_Collector( $db_rows );

final class MAD4B_SCP_Live_Acceptance_Observer {
	const TELEMETRY_OPTION = 'mad4b_http_profile_test_option';
	public static function staging_capture_allowed() { return true; }
}

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-query-monitor-evidence-bridge.php';

function mad4b_http_assert( $condition, $message, $data = null ) {
	if ( $condition ) return;
	fwrite( STDERR, 'FAIL: ' . $message . ( null !== $data ? ' ' . json_encode( $data ) : '' ) . PHP_EOL );
	exit( 1 );
}

$p = MAD4B_SCP_Query_Monitor_Evidence_Bridge::http_api_profile_for_test();
mad4b_http_assert( 'mad4b.http-api-performance-profile.v1' === $p['contract'], 'HTTP profile contract drifted', $p );
mad4b_http_assert( ! empty( $p['available'] ), 'HTTP profile should be available with collector data', $p );
mad4b_http_assert( 3 === (int) $p['request_count'], 'HTTP request count drifted', $p );
mad4b_http_assert( 1 === (int) $p['error_count'], 'HTTP error count drifted', $p );
mad4b_http_assert( 1 === (int) $p['local_count'] && 2 === (int) $p['remote_count'], 'local/remote counts drifted', $p );
mad4b_http_assert( 210.0 === (float) $p['total_time_ms'], 'total HTTP time drifted', $p );
mad4b_http_assert( 'api.example.com' === $p['top_hosts'][0]['host'] && 2 === (int) $p['top_hosts'][0]['count'], 'host aggregation drifted', $p );
mad4b_http_assert( 'Plugin_A::sync' === $p['slowest_calls'][0]['caller'], 'caller attribution drifted', $p );
mad4b_http_assert( 'plugin:Plugin A' === $p['slowest_calls'][0]['component'], 'component attribution drifted', $p );
mad4b_http_assert( 64 === strlen( $p['slowest_calls'][0]['call_fingerprint'] ) && ctype_xdigit( $p['slowest_calls'][0]['call_fingerprint'] ), 'HTTP call fingerprint invalid', $p );

foreach ( array( 'raw_urls_returned', 'request_headers_returned', 'request_bodies_returned', 'response_headers_returned', 'response_bodies_returned' ) as $flag ) {
	mad4b_http_assert( empty( $p[$flag] ), 'sensitive HTTP data exposure flag changed: ' . $flag, $p );
}

$encoded = json_encode( $p );
foreach ( array( 'VERY_SECRET_TOKEN', 'SECOND_SECRET', 'LOCAL_SECRET', '/private/path', '/another', '/wp-json/private', 'Authorization', 'PRIVATE_BODY' ) as $forbidden ) {
	mad4b_http_assert( false === strpos( $encoded, $forbidden ), 'HTTP profile leaked forbidden request detail: ' . $forbidden, $p );
}

$db = MAD4B_SCP_Query_Monitor_Evidence_Bridge::processed_query_performance_profile_for_test();
mad4b_http_assert( 'mad4b.query-performance-profile.v1' === $db['contract'], 'DB profile contract drifted', $db );
mad4b_http_assert( ! empty( $db['available'] ), 'processed DB profile should be available with collector rows', $db );
mad4b_http_assert( 3 === (int) $db['query_rows_observed'], 'processed DB row count drifted', $db );
mad4b_http_assert( 1 === (int) $db['duplicate_query_count'], 'processed DB duplicate count drifted', $db );
mad4b_http_assert( 1 === (int) $db['duplicate_group_count'], 'processed DB duplicate-group count drifted', $db );
mad4b_http_assert( 1 === (int) $db['slow_query_count'], 'processed DB slow-query count drifted', $db );
mad4b_http_assert( 'Plugin_DB::load' === $db['top_callers'][0]['caller'], 'processed DB caller attribution drifted', $db );
mad4b_http_assert( 'plugin:Plugin DB' === $db['top_components'][0]['component'], 'processed DB component attribution drifted', $db );
mad4b_http_assert( 64 === strlen( $db['duplicate_groups'][0]['query_fingerprint'] ), 'processed DB fingerprint invalid', $db );
mad4b_http_assert( empty( $db['raw_sql_returned'] ), 'processed DB profile must not expose raw SQL', $db );
$db_encoded = json_encode( $db );
foreach ( array( 'DB_SECRET', 'private_table', 'slow_private_table', 'SELECT *' ) as $forbidden ) {
	mad4b_http_assert( false === strpos( $db_encoded, $forbidden ), 'processed DB profile leaked raw SQL detail: ' . $forbidden, $db );
}


// Prove post-QM processing enrichment updates only the exact same request sample.
$sample_id = str_repeat( 'a', 64 );
$reflection = new ReflectionClass( 'MAD4B_SCP_Query_Monitor_Evidence_Bridge' );
foreach ( array(
	'request_sample_id' => $sample_id,
	'last_capture_build' => str_repeat( 'b', 64 ),
	'last_capture_class' => 'wp_admin',
	'last_capture_telemetry' => array(
		'events' => array( array( 'type' => 'preserve-me' ) ),
		'performance' => array(
			'samples' => array(
				array( 'sample_id' => str_repeat( 'c', 64 ), 'request_class' => 'frontend', 'http_api_profile' => array( 'available' => false ), 'db_profile' => array( 'available' => false ) ),
				array( 'sample_id' => $sample_id, 'request_class' => 'wp_admin', 'http_api_profile' => array( 'available' => false ), 'db_profile' => array( 'available' => false ) ),
			),
			'last_by_class' => array(
				'wp_admin' => array( 'sample_id' => $sample_id, 'request_class' => 'wp_admin', 'http_api_profile' => array( 'available' => false ), 'db_profile' => array( 'available' => false ) ),
			),
		),
	),
) as $property => $value ) {
	$p_ref = $reflection->getProperty( $property );
	$p_ref->setAccessible( true );
	$p_ref->setValue( null, $value );
}

$outputters = array( 'sentinel' => true );
$returned = MAD4B_SCP_Query_Monitor_Evidence_Bridge::capture_processed_http_profile( $outputters, null );
mad4b_http_assert( $outputters === $returned, 'QM outputter filter must be transparent', $returned );
mad4b_http_assert( is_array( $GLOBALS['mad4b_http_updated_option'] ), 'processed HTTP profile was not persisted' );
mad4b_http_assert( 'mad4b_http_profile_test_option' === $GLOBALS['mad4b_http_updated_option']['key'], 'telemetry option key drifted', $GLOBALS['mad4b_http_updated_option'] );
$stored = $GLOBALS['mad4b_http_updated_option']['value'];
mad4b_http_assert( 'preserve-me' === $stored['events'][0]['type'], 'HTTP enrichment overwrote already-collected telemetry events', $stored );
mad4b_http_assert( empty( $stored['performance']['samples'][0]['http_api_profile']['available'] ), 'HTTP profile leaked into a different request sample', $stored );
mad4b_http_assert( empty( $stored['performance']['samples'][0]['db_profile']['available'] ), 'DB profile leaked into a different request sample', $stored );
mad4b_http_assert( ! empty( $stored['performance']['samples'][1]['http_api_profile']['available'] ), 'matching request sample HTTP profile was not enriched', $stored );
mad4b_http_assert( ! empty( $stored['performance']['samples'][1]['db_profile']['available'] ), 'matching request sample DB profile was not enriched', $stored );
mad4b_http_assert( ! empty( $stored['performance']['last_by_class']['wp_admin']['http_api_profile']['available'] ), 'last_by_class HTTP profile was not enriched', $stored );
mad4b_http_assert( ! empty( $stored['performance']['last_by_class']['wp_admin']['db_profile']['available'] ), 'last_by_class DB profile was not enriched', $stored );
mad4b_http_assert( $sample_id === $stored['performance']['last_http_api_profile_sample_id'], 'HTTP enriched sample identity drifted', $stored );
mad4b_http_assert( $sample_id === $stored['performance']['last_db_query_profile_sample_id'], 'DB enriched sample identity drifted', $stored );
mad4b_http_assert( false === strpos( json_encode( $stored['performance']['samples'][1]['db_profile'] ), 'DB_SECRET' ), 'persisted DB profile leaked raw SQL', $stored );

echo "mad4b.query-monitor-processed-profiles.runtime.v3: PASS\n";

$http=MAD4B_SCP_Query_Monitor_Evidence_Bridge::http_api_profile_for_test()['collection_coverage'];
mad4b_http_assert($http['source_row_count']===3&&$http['processed_row_count']===3&&!$http['request_effect_absence_proven'],'complete supplied rows are not complete effect observation');
QM_Collectors::$collectors['http']=new MAD4B_HTTP_Collector(array_fill(0,300,$requests[0]));
$bounded=MAD4B_SCP_Query_Monitor_Evidence_Bridge::http_api_profile_for_test()['collection_coverage'];
mad4b_http_assert($bounded['source_row_count']===300&&$bounded['processed_row_count']===256&&$bounded['unprocessed_row_count']===44&&$bounded['state']==='partial_supplied_rows','HTTP collection limit is explicit');
QM_Collectors::$collectors['http']=new MAD4B_HTTP_Collector([]);
$empty=MAD4B_SCP_Query_Monitor_Evidence_Bridge::http_api_profile_for_test()['collection_coverage'];
mad4b_http_assert($empty['state']==='unavailable'&&$empty['source_row_count']===null&&!$empty['request_effect_absence_proven'],'empty collector cannot prove absence');
QM_Collectors::$collectors['db_queries']=new MAD4B_DB_Collector(array_merge($db_rows,[null]));
$partial=MAD4B_SCP_Query_Monitor_Evidence_Bridge::processed_query_performance_profile_for_test()['collection_coverage'];
mad4b_http_assert($partial['source_row_count']===4&&$partial['processed_row_count']===3&&$partial['unprocessed_row_count']===1&&!$partial['request_effect_absence_proven'],'unrecognized DB row remains unobserved');
echo "Query Monitor collection coverage: PASS\n";
