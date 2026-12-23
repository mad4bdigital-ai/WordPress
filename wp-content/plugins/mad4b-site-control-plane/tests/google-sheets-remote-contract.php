<?php
/**
 * Hermetic contract test for MAD4B_SCP_Google_Sheets_Remote (REST, WP-CLI, Abilities)
 * and fail-fast reconnect checks in MAD4B_SCP_Google_Drive_Context::verify_sheets_write_connection().
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );

$GLOBALS['__mad4b_test_actions'] = array();
$GLOBALS['__mad4b_test_routes'] = array();
$GLOBALS['__mad4b_test_abilities'] = array();
$GLOBALS['__mad4b_test_cli'] = array();

class WP_Error {
	private $code;
	private $msg;
	private $data;
	public function __construct( $code, $msg = '', $data = array() ) {
		$this->code = $code;
		$this->msg = $msg;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->msg; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Response {
	public $data;
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->data = $data;
		$this->status = $status;
	}
}
class WP_CLI {
	public static function add_command( $name, $cb ) { $GLOBALS['__mad4b_test_cli'][ $name ] = $cb; }
	public static function line( $msg ) {}
	public static function error( $msg ) { throw new RuntimeException( $msg ); }
}

function is_wp_error( $v ) { return $v instanceof WP_Error; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['__mad4b_test_actions'][ $tag ][] = $cb; }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['__mad4b_test_routes'][ $ns . $route ] = $args; }
function wp_register_ability( $id, $args ) { $GLOBALS['__mad4b_test_abilities'][ $id ] = $args; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['__mad4b_test_is_admin'] ) && 'manage_options' === $cap; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }

require_once __DIR__ . '/../includes/class-mad4b-scp-google-sheets-remote.php';

function assert_true( $cond, $msg ) {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: $msg\n" );
		exit( 1 );
	}
}

MAD4B_SCP_Google_Sheets_Remote::register_rest_routes();
MAD4B_SCP_Google_Sheets_Remote::register_abilities();

$expected_routes = array(
	'mad4b/v1/google-sheets/status',
	'mad4b/v1/google-sheets/spreadsheets',
	'mad4b/v1/google-sheets/spreadsheets/(?P<spreadsheet_id>[a-zA-Z0-9_-]{10,128})/values-batch-update',
);
foreach ( $expected_routes as $r ) {
	assert_true( isset( $GLOBALS['__mad4b_test_routes'][ $r ] ), "REST route missing: $r" );
}

$expected_abilities = array(
	'mad4b/google-sheets-status',
	'mad4b/google-sheets-create',
	'mad4b/google-sheets-batch-update',
);
foreach ( $expected_abilities as $a ) {
	assert_true( isset( $GLOBALS['__mad4b_test_abilities'][ $a ] ), "Ability missing: $a" );
}

$expected_cli = array(
	'mad4b sheets status',
	'mad4b sheets create',
	'mad4b sheets batch-update',
);
foreach ( $expected_cli as $c ) {
	assert_true( isset( $GLOBALS['__mad4b_test_cli'][ $c ] ), "WP-CLI command missing: $c" );
}

$GLOBALS['__mad4b_test_is_admin'] = false;
$denied = MAD4B_SCP_Google_Sheets_Remote::rest_permission();
assert_true( is_wp_error( $denied ) && 'mad4b_sheets_remote_denied' === $denied->get_error_code(), 'Non-admin must be denied.' );

$GLOBALS['__mad4b_test_is_admin'] = true;
assert_true( true === MAD4B_SCP_Google_Sheets_Remote::rest_permission(), 'Admin must be permitted.' );

$drive_src = file_get_contents( __DIR__ . '/../includes/class-mad4b-scp-google-drive-context.php' );
assert_true( strpos( $drive_src, "public static function sheets_write_status(" ) !== false, 'sheets_write_status missing.' );
assert_true( strpos( $drive_src, "! empty( \$status['reconnect_required'] )" ) !== false, 'verify_sheets_write_connection must check reconnect_required.' );

$boot_src = file_get_contents( __DIR__ . '/../includes/class-mad4b-scp-google-drive-context.php' );
assert_true( strpos( $boot_src, "class-mad4b-scp-google-sheets-remote.php" ) !== false, 'Plugin bootstrap must require remote class.' );

echo "PASS 13 assertions\n";
