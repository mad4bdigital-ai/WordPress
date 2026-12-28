<?php
/**
 * Hermetic regression contract for PR #1352 Presentation Integrity discovery.
 * Run with: php native-pr1352-presentation-integrity-contract.php
 */
error_reporting( E_ALL );

$base = sys_get_temp_dir() . '/pr1352-presentation-' . bin2hex( random_bytes( 5 ) );
if ( ! mkdir( $base, 0777, true ) ) {
	fwrite( STDERR, "Could not create hermetic fixture directory\n" );
	exit( 1 );
}

define( 'ABSPATH', $base . DIRECTORY_SEPARATOR );
define( 'WP_CONTENT_DIR', $base . '/wp-content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
define( 'WP_CLI', false );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['pr1352_updates'] = array();
$GLOBALS['pr1352_options'] = array();

class PR1352_Presentation_WPDB {
	public $posts = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $last_error = '';
	public $queries = array();
	public function prepare( $query, ...$args ) { $this->queries[] = array( $query, $args ); return $query; }
	public function get_results( $query, $format = null ) { return array(); }
}

$wpdb = new PR1352_Presentation_WPDB();

function pr1352_presentation_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['pr1352_options'] ) ? $GLOBALS['pr1352_options'][ $key ] : $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['pr1352_updates'][] = $key; $GLOBALS['pr1352_options'][ $key ] = $value; return true; }
function wp_json_encode( $value, $flags = 0, $depth = 512 ) { return json_encode( $value, $flags, $depth ); }
function get_current_blog_id() { return 1; }
function current_user_can( $capability ) { return $capability === 'manage_options'; }
function taxonomy_exists( $taxonomy ) { return false; }

require_once __DIR__ . '/../includes/class-mad4b-scp-presentation-integrity.php';

$GLOBALS['pr1352_updates'] = array();
$report = MAD4B_SCP_Presentation_Integrity_V1::discover();
pr1352_presentation_assert( is_array( $report ) && array_key_exists( 'complete', $report ), 'discover should return a complete diagnostic report' );
pr1352_presentation_assert( $report['complete'] === true, 'empty, bounded inventory should complete' );
pr1352_presentation_assert( $GLOBALS['pr1352_updates'] === array(), 'discover must not persist any option' );

$inventory = MAD4B_SCP_Presentation_Integrity_V1::component_inventory( 0, 1000000 );
pr1352_presentation_assert( $inventory['complete'] === true, 'empty component inventory should complete' );
$limits = array();
foreach ( $wpdb->queries as $query ) {
	if ( strpos( $query[0], 'SELECT p.ID,p.post_type,p.post_status' ) !== false ) {
		$limits[] = $query[1][1] ?? null;
	}
}
pr1352_presentation_assert( $limits && end( $limits ) === 501, 'caller-provided inventory limit should be capped at 500 plus one lookahead row' );
pr1352_presentation_assert( $GLOBALS['pr1352_updates'] === array(), 'component inventory must remain read-only' );

echo "PASS: PR #1352 presentation discovery/read-only and bounded inventory contract\n";
