<?php
/**
 * Hermetic runtime smoke test for all 5 unified MAD4B admin suite navigation bars (58 views).
 */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
}
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

// Minimal WordPress helper stubs for hermetic CLI execution.
if ( ! function_exists( '__' ) ) { function __( $text, $domain = 'default' ) { return (string) $text; } }
if ( ! function_exists( 'esc_attr' ) ) { function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_attr__' ) ) { function esc_attr__( $v, $d = 'default' ) { return esc_attr( $v ); } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); } }
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $val = null, $url = '' ) {
		if ( is_array( $key ) ) {
			$url = (string) $val;
			$sep = strpos( $url, '?' ) === false ? '?' : '&';
			return $url . $sep . http_build_query( $key );
		}
		$sep = strpos( $url, '?' ) === false ? '?' : '&';
		return $url . $sep . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $val );
	}
}
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
if ( ! function_exists( 'add_shortcode' ) ) { function add_shortcode() {} }
if ( ! function_exists( 'register_activation_hook' ) ) { function register_activation_hook() {} }
if ( ! function_exists( 'register_deactivation_hook' ) ) { function register_deactivation_hook() {} }
if ( ! function_exists( 'plugins_url' ) ) { function plugins_url( $path = '' ) { return 'https://example.test/wp-content/plugins/' . ltrim( (string) $path, '/' ); } }
if ( ! function_exists( 'plugin_dir_path' ) ) { function plugin_dir_path( $file ) { return rtrim( dirname( $file ), '/' ) . '/'; } }
if ( ! function_exists( 'plugin_dir_url' ) ) { function plugin_dir_url( $file ) { return 'https://example.test/wp-content/plugins/'; } }
if ( ! function_exists( 'is_admin' ) ) { function is_admin() { return true; } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $default = false ) { return $default; } }
if ( ! function_exists( 'wp_next_scheduled' ) ) { function wp_next_scheduled() { return false; } }
if ( ! function_exists( 'wp_schedule_event' ) ) { function wp_schedule_event() {} }

$plugins = WP_CONTENT_DIR . '/plugins/';
$suites  = array(
	array(
		'file'   => $plugins . 'mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php',
		'class'  => 'MAD4B_SCP_Dynamic_Enrichment_Rules',
		'groups' => 'suite_nav_groups',
		'render' => 'render_suite_nav',
		'expect' => 20,
	),
	array(
		'file'   => $plugins . 'mad4b-site-control-plane/includes/class-mad4b-scp-admin-experience.php',
		'class'  => 'MAD4B_SCP_Admin_Experience',
		'groups' => 'infra_nav_groups',
		'render' => 'render_infra_nav',
		'expect' => 11,
	),
	array(
		'file'   => $plugins . 'mad4b-content-hub/mad4b-content-hub.php',
		'class'  => 'MAD4B_Content_Hub',
		'groups' => 'hub_nav_groups',
		'render' => 'render_hub_nav',
		'expect' => 9,
	),
	array(
		'file'   => $plugins . 'mad4b-company-portfolio-manager/includes/class-mad4b-company-brand-readiness-hub.php',
		'class'  => 'MAD4B_Company_Brand_Readiness_Hub',
		'groups' => 'company_nav_groups',
		'render' => 'render_company_nav',
		'expect' => 10,
	),
	array(
		'file'   => $plugins . 'mad4b-jetengine/core/class-mad4b-jetengine-core.php',
		'class'  => 'MAD4B_JetEngine_Core_V1',
		'groups' => 'jetengine_nav_groups',
		'render' => 'render_jetengine_nav',
		'expect' => 8,
	),
);

$aria_labels = array();
$total_checks = 0;

foreach ( $suites as $s ) {
	if ( ! file_exists( $s['file'] ) ) {
		fwrite( STDERR, "FAIL missing file: {$s['file']}\n" );
		exit( 1 );
	}
	require_once $s['file'];
	$groups = call_user_func( array( $s['class'], $s['groups'] ) );
	$slugs  = array();
	foreach ( $groups as $g ) {
		foreach ( $g['items'] as $slug => $item ) {
			$slugs[ $slug ] = $item;
		}
	}
	if ( count( $slugs ) !== $s['expect'] ) {
		fwrite( STDERR, "FAIL {$s['class']}::{$s['groups']} count=" . count( $slugs ) . " expected={$s['expect']}\n" );
		exit( 1 );
	}
	foreach ( $slugs as $slug => $item ) {
		ob_start();
		call_user_func( array( $s['class'], $s['render'] ), $slug );
		$html = ob_get_clean();
		if ( strpos( $html, 'role="navigation"' ) === false ) {
			fwrite( STDERR, "FAIL $slug missing role=navigation\n" );
			exit( 1 );
		}
		if ( preg_match( '/aria-label="([^"]+)"/', $html, $am ) ) {
			$aria_labels[ $s['class'] ] = $am[1];
		} else {
			fwrite( STDERR, "FAIL $slug missing aria-label\n" );
			exit( 1 );
		}
		if ( substr_count( $html, 'aria-current="page"' ) !== 1 ) {
			fwrite( STDERR, "FAIL $slug expected exactly 1 aria-current=page\n" );
			exit( 1 );
		}
		if ( substr_count( $html, 'nav-tab-active' ) !== 1 ) {
			fwrite( STDERR, "FAIL $slug expected exactly 1 nav-tab-active\n" );
			exit( 1 );
		}
		if ( strpos( $html, 'href=""' ) !== false ) {
			fwrite( STDERR, "FAIL $slug contains empty href\n" );
			exit( 1 );
		}
		$total_checks++;
	}
}

if ( count( array_unique( array_values( $aria_labels ) ) ) !== 5 ) {
	fwrite( STDERR, "FAIL aria-label values must be unique across all 5 suites\n" );
	exit( 1 );
}

echo "OK: admin-suite-nav-runtime passed (5 suites, $total_checks active-state renders)\n";
