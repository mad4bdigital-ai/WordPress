<?php
define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/../includes/class-mad4b-scp-site-promotion-controller.php';

function assert_true( $cond, $msg ) {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Missing provenance -> ineligible (matches allroyalegypt.com state)
$p1 = MAD4B_SCP_Site_Promotion_Controller::build_plan( array(
	'environment' => 'production',
	'candidate'   => '',
	'build'       => '',
) );
assert_true( false === $p1['eligible'], 'missing provenance must block eligibility' );
assert_true( false === $p1['authorizing'], 'plan must be non-authorizing' );
assert_true( false === $p1['mutation_performed'], 'plan must perform zero mutation' );
assert_true( 'deny' === $p1['production_policy'], 'production_policy must stay deny' );
assert_true( false === $p1['staging_authority_carry'], 'staging authority must never carry' );
$codes1 = array_column( $p1['blockers'], 'code' );
assert_true( in_array( 'missing_build_provenance', $codes1, true ), 'missing_build_provenance blocker expected' );

// 2. Downgrade attempt -> blocked
$p2 = MAD4B_SCP_Site_Promotion_Controller::build_plan( array(
	'environment'       => 'staging',
	'candidate'         => 'cand-20261226',
	'build'             => 'build-e3e974a88c',
	'installed_plugins' => array( 'mad4b-commerce' => '0.1.76' ),
	'target_plugins'    => array( 'mad4b-commerce' => '0.1.69' ),
) );
assert_true( false === $p2['eligible'], 'downgrade must block eligibility' );
$codes2 = array_column( $p2['blockers'], 'code' );
assert_true( in_array( 'plugin_downgrade_blocked', $codes2, true ), 'plugin_downgrade_blocked expected' );

// 3. Valid staging candidate with matching/upgraded plugins -> eligible (still non-authorizing)
$input3 = array(
	'environment'       => 'staging',
	'candidate'         => 'cand-20261226',
	'build'             => 'build-e3e974a88c',
	'installed_plugins' => array(
		'dynamic-filter-seo-bridge' => '0.4.39',
		'mad4b-site-control-plane'  => '0.4.213',
		'mad4b-platform'            => '0.2.122',
		'mad4b-commerce'            => '0.1.76',
	),
	'target_plugins'    => array(
		'dynamic-filter-seo-bridge' => '0.4.39',
		'mad4b-site-control-plane'  => '0.4.213',
		'mad4b-platform'            => '0.2.123',
		'mad4b-commerce'            => '0.1.76',
	),
);
$p3a = MAD4B_SCP_Site_Promotion_Controller::build_plan( $input3 );
$p3b = MAD4B_SCP_Site_Promotion_Controller::build_plan( $input3 );
assert_true( true === $p3a['eligible'], 'valid staging candidate must be eligible' );
assert_true( false === $p3a['authorizing'], 'eligible plan remains non-authorizing' );
assert_true( false === $p3a['mutation_performed'], 'eligible plan performs zero mutation' );
assert_true( $p3a['plan_digest'] === $p3b['plan_digest'], 'plan_digest must be deterministic' );
assert_true( 64 === strlen( $p3a['plan_digest'] ), 'plan_digest must be sha256 hex' );

// 4. Status wrapper matches plan
$st = MAD4B_SCP_Site_Promotion_Controller::execute_status( $input3 );
assert_true( $st['plan_digest'] === $p3a['plan_digest'], 'status digest must match plan digest' );
assert_true( 0 === $st['blocker_count'], 'valid candidate has 0 blockers' );

echo "PASS site-promotion-controller-hermetic (4 cases)\n";
