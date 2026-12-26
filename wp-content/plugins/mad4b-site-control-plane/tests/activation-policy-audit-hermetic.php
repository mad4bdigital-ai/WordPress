<?php
define( 'ABSPATH', __DIR__ );

$GLOBALS['mock_options'] = array(
	'service-activation' => array(
		'tours'          => '1',
		'extra_services' => '0',
		'transfers'      => 'off',
		'visas'          => false,
	),
	'destination-activation' => array(
		'egypt'  => true,
		'jordan' => 'disabled',
	),
	'dynamic-pricing-controls' => array(
		'mode' => 'tiered',
	),
	'look-and-feel' => array(
		'header_style' => 'minimal',
	),
);

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['mock_options'] ) ? $GLOBALS['mock_options'][ $key ] : $default;
}
function current_user_can( $cap ) { return true; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function jet_engine() {
	return (object) array(
		'options_pages' => new class {
			public function get_items() {
				return array(
					array( 'id' => 1, 'slug' => 'service-activation', 'labels' => array( 'name' => 'Service Activation' ) ),
					array( 'id' => 2, 'slug' => 'destination-activation', 'labels' => array( 'name' => 'Destination Activation' ) ),
					array( 'id' => 3, 'slug' => 'dynamic-pricing-controls', 'labels' => array( 'name' => 'Dynamic Pricing Controls' ) ),
				);
			}
		},
	);
}

require_once __DIR__ . '/../includes/class-mad4b-scp-activation-policy-audit.php';

$snap = MAD4B_SCP_Activation_Policy_Audit::build_snapshot();
if ( $snap['contract'] !== 'mad4b.activation-policy-audit.v1' || $snap['authorizing'] !== false || $snap['read_only'] !== true ) {
	fwrite( STDERR, "FAIL contract/authority\n" );
	exit( 1 );
}
if ( $snap['disabled_services'] !== array( 'extra_services', 'transfers', 'visas' ) ) {
	fwrite( STDERR, 'FAIL disabled_services: ' . json_encode( $snap['disabled_services'] ) . "\n" );
	exit( 1 );
}
if ( $snap['disabled_destinations'] !== array( 'jordan' ) ) {
	fwrite( STDERR, 'FAIL disabled_destinations: ' . json_encode( $snap['disabled_destinations'] ) . "\n" );
	exit( 1 );
}
if ( $snap['jetengine_pages_count'] !== 3 ) {
	fwrite( STDERR, "FAIL jetengine_pages_count\n" );
	exit( 1 );
}
if ( empty( $snap['warnings'] ) ) {
	fwrite( STDERR, "FAIL expected guard warning when render guards absent\n" );
	exit( 1 );
}
echo "PASS activation-policy-audit-hermetic (5 assertions)\n";

if ( empty( $snap['alerts'] ) || ( $snap['alert_summary']['critical'] ?? 0 ) < 2 ) {
	fwrite( STDERR, 'FAIL expected critical alerts: ' . json_encode( $snap['alert_summary'] ) . "\n" );
	exit( 1 );
}
$ids = array_column( $snap['alerts'], 'id' );
foreach ( array( 'activation.disabled_services.nav_cache_missing', 'activation.scope_guard_missing', 'activation.render_query_governor_missing', 'activation.dynamic_tags_owner_missing', 'activation.destination_gate_missing' ) as $req ) {
	if ( ! in_array( $req, $ids, true ) ) {
		fwrite( STDERR, "FAIL missing alert id: $req\n" );
		exit( 1 );
	}
}
echo "PASS activation-policy-alerts-extended (" . $snap['alert_summary']['total'] . " alerts: critical=" . $snap['alert_summary']['critical'] . ", warning=" . $snap['alert_summary']['warning'] . ")\n";

if ( count( $snap['post_condition_meta_keys'] ) !== 8 || count( $snap['term_condition_meta_keys'] ) !== 4 ) {
	fwrite( STDERR, "FAIL condition meta keys inventory count\n" );
	exit( 1 );
}
if ( ! in_array( 'query.jetengine_after_setup_hook_missing', array_column( $snap['alerts'], 'id' ), true ) ) {
	fwrite( STDERR, "FAIL missing jetengine_after_setup_hook_missing alert\n" );
	exit( 1 );
}
echo "PASS condition-meta-and-query-hooks-audit (8 post keys, 4 term keys, query hook alert)\n";

$GLOBALS['mock_options']['icl_sitepress_settings'] = array( 'default_language' => 'en', 'active_languages' => array() );
$snap2 = MAD4B_SCP_Activation_Policy_Audit::build_snapshot();
$ids2  = array_column( $snap2['alerts'], 'id' );
foreach ( array( 'elementor.active_kit_missing', 'elementor.theme_builder_conditions_missing', 'wpml.active_languages_empty' ) as $req ) {
	if ( ! in_array( $req, $ids2, true ) ) {
		fwrite( STDERR, "FAIL missing elementor/wpml alert: $req\n" );
		exit( 1 );
	}
}
echo "PASS elementor-theme-builder-and-wpml-audit (3 alerts verified)\n";

if ( count( $snap2['plugin_provider_inventory'] ) !== 15 || count( $snap2['provider_options'] ) !== 12 ) {
	fwrite( STDERR, "FAIL plugin/provider inventory counts\n" );
	exit( 1 );
}
if ( ! in_array( 'provider.not_detected.mad4b_platform', $ids2, true ) || ! in_array( 'provider.not_detected.elementor', $ids2, true ) ) {
	fwrite( STDERR, "FAIL missing provider detection alerts\n" );
	exit( 1 );
}
echo "PASS plugin-and-provider-awareness-audit (15 plugins/providers, 12 config options)\n";

$GLOBALS['mock_options']['active_plugins'] = array(
	'mad4b-platform/mad4b-platform.php',
	'jet-engine/jet-engine.php',
	'custom-vendor-addon/custom-vendor-addon.php',
);
$snap3 = MAD4B_SCP_Activation_Policy_Audit::build_snapshot();
$slugs3 = array_column( $snap3['all_active_plugins'], 'slug' );
if ( $snap3['all_active_plugins_count'] !== 3 || ! in_array( 'custom-vendor-addon', $slugs3, true ) ) {
	fwrite( STDERR, 'FAIL dynamic plugin discovery: ' . json_encode( $slugs3 ) . "\n" );
	exit( 1 );
}
echo "PASS dynamic-all-active-plugins-discovery (3/3 including arbitrary custom-vendor-addon)\n";

$GLOBALS['mock_options']['service-activation'] = array();
for ( $i = 1; $i <= 65; $i++ ) {
	$GLOBALS['mock_options']['service-activation'][ 'svc_' . $i ] = ( $i % 2 === 0 ) ? '1' : '0';
}
$snap4 = MAD4B_SCP_Activation_Policy_Audit::build_snapshot();
if ( count( $snap4['options']['service-activation']['keys'] ) !== 65 ) {
	fwrite( STDERR, 'FAIL option keys still truncated: ' . count( $snap4['options']['service-activation']['keys'] ) . "\n" );
	exit( 1 );
}
if ( ! MAD4B_SCP_Activation_Policy_Audit::is_secret_like_option_name( 'my_api_key' ) || MAD4B_SCP_Activation_Policy_Audit::is_secret_like_option_name( 'service-activation' ) ) {
	fwrite( STDERR, "FAIL secret-like option filter\n" );
	exit( 1 );
}
echo "PASS unbounded-options-and-secret-filter (65/65 keys returned, secret filter verified)\n";

$crit_only = MAD4B_SCP_Activation_Policy_Audit::build_snapshot( array( 'severity' => 'critical' ) );
if ( empty( $crit_only['alerts'] ) || $crit_only['alert_summary']['warning'] !== 0 ) {
	fwrite( STDERR, "FAIL severity filter\n" );
	exit( 1 );
}
$sec_only = MAD4B_SCP_Activation_Policy_Audit::build_snapshot( array( 'section' => 'extensibility_filters' ) );
if ( ( $sec_only['section'] ?? '' ) !== 'extensibility_filters' || count( $sec_only['data'] ) !== 5 ) {
	fwrite( STDERR, "FAIL section filter\n" );
	exit( 1 );
}
if ( empty( $snap4['alert_taxonomy_buckets']['by_surface'] ) || empty( $snap4['alert_taxonomy_buckets']['by_category'] ) ) {
	fwrite( STDERR, "FAIL alert taxonomy buckets\n" );
	exit( 1 );
}
echo "PASS dynamic-filters-and-taxonomy-buckets (severity, section, buckets, 5 extensibility hooks)\n";
