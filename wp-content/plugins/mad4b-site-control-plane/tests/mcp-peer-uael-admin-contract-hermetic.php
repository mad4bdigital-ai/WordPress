<?php
// Optional exact reviewed vendor source enables the positive live-source fixture.
define( 'ABSPATH', __DIR__ . '/' );
$root = sys_get_temp_dir() . '/mad4b-uael-review-' . bin2hex( random_bytes( 8 ) );
$dir = $root . '/ultimate-elementor/includes/admin';
mkdir( $dir, 0700, true );
define( 'WP_PLUGIN_DIR', $root );
$file = $dir . '/settings-api.php';
register_shutdown_function( static function () use ( $file, $dir, $root ) {
    if ( is_file( $file ) ) unlink( $file ); rmdir( $dir ); rmdir( dirname( $dir ) ); rmdir( dirname( dirname( $dir ) ) ); rmdir( $root );
} );
$exact = isset( $argv[1] );
if ( $exact ) {
    if ( ! in_array( hash_file( 'sha256', $argv[1] ), array(
        '86af80b22c20ceaea9823d2890811fe5a650b8b1f50ee4affe58a988c02abbe1',
        '965ccce3d68ca6df11c488b2a272ec96a186119dadc0cb542ab1ddd8eb79f2f8',
    ), true ) ) throw new RuntimeException( 'Unexpected UAEL fixture revision' );
    if ( ! copy( $argv[1], $file ) ) throw new RuntimeException( 'Vendor fixture unavailable' );
} else {
    file_put_contents( $file, '<?php class Settings_Api { public function get_mcp_settings() {} public function update_mcp_settings() {} public function get_mcp_abilities() {} public function get_items_permissions_check() { return true; } }' );
}
$GLOBALS['fixture_settings'] = array();
$GLOBALS['fixture_routes'] = array();
function get_option( $name, $default = null ) { return 'uae_mcp_settings' === $name ? $GLOBALS['fixture_settings'] : $default; }
function add_action( $name, $callback ) {}
function register_rest_route( $namespace, $route, $args ) {
    $args['methods'] = array( $args['methods'] => true );
    $GLOBALS['fixture_routes'][ '/' . $namespace . $route ][] = $args;
}
require $file;
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-mcp-peer-governance.php';
$probe = new ReflectionMethod( 'MAD4B_SCP_MCP_Peer_Governance', 'is_reviewed_non_transport_route' );
if ( PHP_VERSION_ID < 80100 ) $probe->setAccessible( true );
if ( ! method_exists( 'MAD4B_SCP_MCP_Peer_Governance', 'is_reviewed_uael_source_digest' ) ) throw new RuntimeException( 'UAEL source fingerprint allowlist has no direct test seam' );
$digest_probe = new ReflectionMethod( 'MAD4B_SCP_MCP_Peer_Governance', 'is_reviewed_uael_source_digest' );
if ( PHP_VERSION_ID < 80100 ) $digest_probe->setAccessible( true );
if ( ! $digest_probe->invoke( null, '86af80b22c20ceaea9823d2890811fe5a650b8b1f50ee4affe58a988c02abbe1' ) || ! $digest_probe->invoke( null, '965ccce3d68ca6df11c488b2a272ec96a186119dadc0cb542ab1ddd8eb79f2f8' ) || $digest_probe->invoke( null, str_repeat( '0', 64 ) ) ) throw new RuntimeException( 'UAEL source fingerprint allowlist accepted or rejected an unexpected digest' );
$check = static function ( $want, $route, $definition ) use ( $probe ) {
    if ( $want !== $probe->invoke( null, $route, $definition ) ) throw new RuntimeException( 'Unexpected classification: ' . $route );
};
$settings = '/uael/v1/mcp-settings'; $abilities = '/uael/v1/mcp-abilities';
if ( $exact ) {
    Settings_Api::get_instance()->register_routes();
    $routes = $GLOBALS['fixture_routes'];
} else {
    $api = new Settings_Api();
    $endpoint = static function ( $verb, $method ) use ( $api ) { return array( 'methods' => array( $verb => true ), 'callback' => array( $api, $method ), 'permission_callback' => array( $api, 'get_items_permissions_check' ) ); };
    $routes = array( $settings => array( $endpoint( 'GET', 'get_mcp_settings' ), $endpoint( 'POST', 'update_mcp_settings' ) ), $abilities => array( $endpoint( 'GET', 'get_mcp_abilities' ) ) );
}
$check( $exact, $settings, $routes[$settings] );
$check( $exact, $abilities, $routes[$abilities] );
$bad = $routes[$abilities]; $bad[0]['methods'] = array( 'POST' => true ); $check( false, $abilities, $bad );
$bad = $routes[$abilities]; $bad[0]['permission_callback'][1] = 'get_mcp_settings'; $check( false, $abilities, $bad );
$check( false, '/uael/v1/mcp', $routes[$settings] );
$check( false, '/uael/v1/mcp-settings-extra', $routes[$settings] );
$bad = $routes[$settings]; $bad[0]['permission_callback'] = '__return_true'; $check( false, $settings, $bad );
$bad = $routes[$settings]; $bad[0]['callback'][1] = 'get_mcp_abilities'; $check( false, $settings, $bad );
$bad = $routes[$settings]; $bad[0]['methods']['POST'] = true; $check( false, $settings, $bad );
$bad = $routes[$settings]; $bad[] = $bad[0]; $check( false, $settings, $bad );
$check( false, $settings, array( $routes[$settings][0] ) );
$check( false, $settings, array() );
foreach ( array( 'enable_abilities', 'dedicated_server', 'angie_enabled' ) as $flag ) {
    $GLOBALS['fixture_settings'] = array( $flag => true ); $check( false, $settings, $routes[$settings] ); $check( false, $abilities, $routes[$abilities] );
}
$GLOBALS['fixture_settings'] = 'malformed'; $check( false, $settings, $routes[$settings] );
$GLOBALS['fixture_settings'] = array();
if ( $exact ) { file_put_contents( $file, "\n// changed source\n", FILE_APPEND ); $check( false, $settings, $routes[$settings] ); }
echo 'UAEL administrative REST classification: PASS (' . ( $exact ? 'exact reviewed vendor source + negative cases' : 'unreviewed source + negative cases' ) . ")\n";
