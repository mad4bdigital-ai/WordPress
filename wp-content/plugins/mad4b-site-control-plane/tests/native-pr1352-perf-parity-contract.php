<?php
/**
 * Hermetic regression contract for PR #1352 performance parity audit.
 * Run with: php native-pr1352-perf-parity-contract.php
 */
error_reporting( E_ALL );

$base    = sys_get_temp_dir() . '/pr1352-perf-parity-' . bin2hex( random_bytes( 5 ) );
$site    = $base . '/site';
$content = $site . '/wp-content';
$uploads = $content . '/uploads';

foreach ( array( $site . '/.well-known', $content . '/mu-plugins', $content . '/plugins', $uploads . '/2026/12' ) as $dir ) {
	if ( ! is_dir( $dir ) && ! mkdir( $dir, 0777, true ) ) {
		fwrite( STDERR, "Could not create hermetic fixture directory\n" );
		exit( 1 );
	}
}
file_put_contents( $site . '/.well-known/ard.json', '{"contract":"test"}' );

define( 'ABSPATH', $site . DIRECTORY_SEPARATOR );
define( 'WP_CONTENT_DIR', $content );
define( 'WPMU_PLUGIN_DIR', $content . '/mu-plugins' );
define( 'WP_PLUGIN_DIR', $content . '/plugins' );
define( 'WP_CLI', false );

$GLOBALS['pr1352_options']        = array();
$GLOBALS['pr1352_updates']        = array();
$GLOBALS['pr1352_http_response']  = null;
$GLOBALS['pr1352_scheduled']      = array();
$GLOBALS['pr1352_schedule_calls'] = array();
$GLOBALS['pr1352_routes']         = array();
$GLOBALS['pr1352_can_manage']     = false;
$GLOBALS['pr1352_uploads']        = $uploads;

class PR1352_WP_Error {}

class PR1352_WPDB {
	public $postmeta = 'wp_postmeta';
	public function get_var( $query ) { return 0; }
}

$wpdb = new PR1352_WPDB();

function pr1352_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { return true; }
function current_user_can( $capability ) { return $capability === 'manage_options' && ! empty( $GLOBALS['pr1352_can_manage'] ); }
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['pr1352_options'] ) ? $GLOBALS['pr1352_options'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['pr1352_updates'][] = $key; $GLOBALS['pr1352_options'][ $key ] = $value; return true; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['pr1352_uploads'] ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path = '/' ) { return 'https://site.test' . $path; }
function wp_safe_remote_head( $url, $args = array() ) { return $GLOBALS['pr1352_http_response']; }
function is_wp_error( $value ) { return $value instanceof PR1352_WP_Error; }
function wp_remote_retrieve_response_code( $response ) { return is_array( $response ) ? (int) ( $response['status'] ?? 0 ) : 0; }
function wp_json_encode( $value, $flags = 0, $depth = 512 ) { return json_encode( $value, $flags, $depth ); }
function wp_next_scheduled( $hook ) { return $GLOBALS['pr1352_scheduled'][ $hook ] ?? false; }
function wp_schedule_event( $timestamp, $recurrence, $hook ) { $GLOBALS['pr1352_scheduled'][ $hook ] = $timestamp; $GLOBALS['pr1352_schedule_calls'][] = array( $recurrence, $hook ); return true; }
function register_rest_route( $namespace, $route, $args ) { $GLOBALS['pr1352_routes'][] = array( $namespace, $route, $args ); return true; }
function rest_ensure_response( $value ) { return $value; }

require_once __DIR__ . '/../includes/class-mad4b-scp-perf-parity-audit.php';

function pr1352_report() {
	return MAD4B_SCP_Perf_Parity_Audit::evaluate();
}

function pr1352_set_hero( $url ) {
	$GLOBALS['pr1352_options']['mad4b_hero_lcp_preload_v1'] = array( 'mobile' => $url, 'desktop' => '' );
}

$hero = $uploads . '/2026/12/hero.webp';
file_put_contents( $hero, str_repeat( 'w', 4096 ) );
pr1352_set_hero( 'https://site.test/wp-content/uploads/2026/12/hero.webp?ver=1' );
$GLOBALS['pr1352_updates'] = array();
$report = pr1352_report();
pr1352_assert( $report['checks']['hero_lcp_preload']['ok'] === true, 'in-root WebP hero should pass' );
pr1352_assert( $report['checks']['hero_lcp_preload']['local_file_valid'] === true, 'in-root hero should be canonicalized' );
pr1352_assert( $GLOBALS['pr1352_updates'] === array(), 'interactive evaluate must not persist options' );

$avif = $uploads . '/2026/12/hero.avif';
file_put_contents( $avif, str_repeat( 'a', 4096 ) );
pr1352_set_hero( 'https://site.test/wp-content/uploads/2026/12/hero.avif' );
$report = pr1352_report();
pr1352_assert( $report['checks']['hero_lcp_preload']['ok'] === true, 'AVIF must pass without being mislabeled WebP' );
pr1352_assert( $report['checks']['hero_lcp_preload']['preferred_format'] === 'avif', 'AVIF should remain the preferred format' );

pr1352_set_hero( 'https://site.test/wp-content/uploads/2026/%2e%2e/%2e%2e/etc/passwd.webp' );
$report = pr1352_report();
pr1352_assert( $report['checks']['hero_lcp_preload']['ok'] === false, 'encoded traversal hero path must fail closed' );
pr1352_assert( $report['checks']['hero_lcp_preload']['local_file_valid'] === false, 'traversal path must not resolve under wp-content' );

pr1352_set_hero( 'https://cdn.example.test/assets/hero.webp' );
$report = pr1352_report();
pr1352_assert( $report['checks']['hero_lcp_preload']['ok'] === true, 'legitimate external CDN hero URL remains supported' );

$large_hero = $uploads . '/2026/12/hero-large.webp';
file_put_contents( $large_hero, str_repeat( 'l', 184321 ) );
pr1352_set_hero( 'https://site.test/wp-content/uploads/2026/12/hero-large.webp' );
$report = pr1352_report();
pr1352_assert( $report['checks']['hero_lcp_preload']['ok'] === false, 'oversized local hero must fail' );

$GLOBALS['pr1352_http_response'] = new PR1352_WP_Error();
$report = pr1352_report();
pr1352_assert( $report['checks']['ard_manifest_reachable']['http_status'] === -1, 'HTTP error should be represented explicitly' );
pr1352_assert( $report['checks']['ard_manifest_reachable']['ok'] === false, 'HTTP error must not count as a passing ARD probe' );
$GLOBALS['pr1352_http_response'] = array( 'status' => 200 );
$report = pr1352_report();
pr1352_assert( $report['checks']['ard_manifest_reachable']['ok'] === true, 'local ARD manifest with HTTP 200 should pass' );

$month = $uploads . '/2026/12';
foreach ( glob( $month . '/mad4b-gov-*' ) ?: array() as $path ) { if ( is_file( $path ) ) unlink( $path ); }
$large_image = $month . '/mad4b-gov-parity.jpg';
$small_avif  = $month . '/mad4b-gov-parity.avif';
file_put_contents( $large_image, str_repeat( 'j', 140000 ) );
file_put_contents( $small_avif, str_repeat( 'a', 50000 ) );
$report = pr1352_report();
pr1352_assert( $report['checks']['image_delivery_hygiene']['avif_covered'] === 1, 'smaller in-family AVIF sidecar should count as coverage' );
unlink( $small_avif );
$report = pr1352_report();
pr1352_assert( $report['checks']['image_delivery_hygiene']['ok'] === false, 'oversized image without AVIF sidecar should fail' );

unlink( $large_image );
for ( $i = 0; $i < 1001; $i++ ) {
	file_put_contents( $month . '/mad4b-gov-cap-' . sprintf( '%04d', $i ) . '.jpg', '' );
}
$report = pr1352_report();
pr1352_assert( $report['checks']['image_delivery_hygiene']['scanned'] === 1000, 'image scan must stop at its file ceiling' );
pr1352_assert( $report['checks']['image_delivery_hygiene']['scan_truncated'] === true, 'capped scan must report truncation' );
pr1352_assert( $report['checks']['image_delivery_hygiene']['ok'] === false, 'truncated scan must not pass as complete' );

MAD4B_SCP_Perf_Parity_Audit::ensure_cron();
MAD4B_SCP_Perf_Parity_Audit::ensure_cron();
pr1352_assert( count( $GLOBALS['pr1352_schedule_calls'] ) === 1, 'daily cron registration must be idempotent' );
pr1352_assert( $GLOBALS['pr1352_schedule_calls'][0] === array( 'hourly', 'mad4b_scp_perf_parity_audit_cron' ), 'cron hook and recurrence must match' );

MAD4B_SCP_Perf_Parity_Audit::register_rest();
pr1352_assert( count( $GLOBALS['pr1352_routes'] ) === 3, 'two protected GET routes and POST auto-heal route should be registered' );
$expected_methods = array(
	'/perf-parity'           => 'GET',
	'/perf-parity/last'      => 'GET',
	'/perf-parity/auto-heal' => 'POST',
);
foreach ( $GLOBALS['pr1352_routes'] as $route ) {
	$path = $route[1];
	pr1352_assert( isset( $expected_methods[ $path ] ), 'unexpected REST route registered: ' . $path );
	pr1352_assert( $route[2]['methods'] === $expected_methods[ $path ], 'unexpected HTTP method for route: ' . $path );
	pr1352_assert( $route[2]['permission_callback'] === array( 'MAD4B_SCP_Perf_Parity_Audit', 'can_manage' ), 'REST routes must use manage_options permission callback' );
}
$GLOBALS['pr1352_can_manage'] = false;
pr1352_assert( MAD4B_SCP_Perf_Parity_Audit::can_manage() === false, 'non-admin user must be denied' );
$GLOBALS['pr1352_can_manage'] = true;
pr1352_assert( MAD4B_SCP_Perf_Parity_Audit::can_manage() === true, 'administrator should be allowed' );

$GLOBALS['pr1352_updates'] = array();
MAD4B_SCP_Perf_Parity_Audit::run_scheduled_audit();
pr1352_assert( in_array( 'mad4b_scp_last_perf_parity_audit', $GLOBALS['pr1352_updates'], true ), 'scheduled run should persist its named report' );

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::CHILD_FIRST
);
foreach ( $iterator as $entry ) {
	$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
}
rmdir( $base );

echo "PASS: PR #1352 perf parity resource bounds, path safety, ARD fail-closed, cron and REST contract\n";
