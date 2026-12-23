<?php
define( 'ABSPATH', __DIR__ . '/' );
function add_action() {}
function wp_json_encode( $d ) { return json_encode( $d ); }
require_once dirname( __DIR__ ) . '/modules/commerce/mad4b-tour-cost-sheet-sync-v1.php';

function assert_eq( $expected, $actual, $label ) {
    if ( $expected !== $actual ) {
        fwrite( STDERR, "FAIL: {$label} (expected " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . ")\n" );
        exit( 1 );
    }
}

assert_eq( 0, MAD4B_Tour_Cost_Sheet_Sync_V1::col_to_index( 'A' ), 'col A' );
assert_eq( 1, MAD4B_Tour_Cost_Sheet_Sync_V1::col_to_index( 'b' ), 'col b' );
assert_eq( 25, MAD4B_Tour_Cost_Sheet_Sync_V1::col_to_index( 'Z' ), 'col Z' );
assert_eq( 26, MAD4B_Tour_Cost_Sheet_Sync_V1::col_to_index( 'AA' ), 'col AA' );
assert_eq( null, MAD4B_Tour_Cost_Sheet_Sync_V1::col_to_index( '' ), 'col empty' );

assert_eq( 145.5, MAD4B_Tour_Cost_Sheet_Sync_V1::parse_price( '$145.50 USD' ), 'price USD' );
assert_eq( 1200.0, MAD4B_Tour_Cost_Sheet_Sync_V1::parse_price( '1,200' ), 'price comma' );
assert_eq( null, MAD4B_Tour_Cost_Sheet_Sync_V1::parse_price( '—' ), 'price dash' );
assert_eq( null, MAD4B_Tour_Cost_Sheet_Sync_V1::parse_price( 0 ), 'price zero' );

assert_eq( 'EUR', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_currency( ' eur ' ), 'currency eur' );
assert_eq( '', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_currency( 'EURO' ), 'currency invalid' );

assert_eq( 'per_person', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_basis( 'Per Person' ), 'basis pp' );
assert_eq( 'per_group', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_basis( 'Private Group' ), 'basis group' );
assert_eq( 'per_vehicle', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_basis( 'per_car' ), 'basis car' );
assert_eq( '', MAD4B_Tour_Cost_Sheet_Sync_V1::normalize_basis( '-' ), 'basis dash' );

$r1 = MAD4B_Tour_Cost_Sheet_Sync_V1::parse_tour_row( array( 'Cairo Day Tour', '$210', 'EUR', 'Per Group' ), array( 'price_col' => 'B', 'currency_col' => 'C', 'basis_col' => 'D' ) );
$r2 = MAD4B_Tour_Cost_Sheet_Sync_V1::parse_tour_row( array( 'Cairo Day Tour', '210.00', 'eur', 'per-group' ), array( 'price_col' => 'B', 'currency_col' => 'C', 'basis_col' => 'D' ) );
assert_eq( 210.0, $r1['start_cost'], 'row start_cost' );
assert_eq( 'EUR', $r1['currency'], 'row currency' );
assert_eq( 'per_group', $r1['basis'], 'row basis' );
assert_eq( true, $r1['has_price'], 'row has_price' );
assert_eq( $r1['row_hash'], $r2['row_hash'], 'deterministic row_hash' );

$r3 = MAD4B_Tour_Cost_Sheet_Sync_V1::parse_tour_row( array( 'Empty Tour', '' ), array( 'price_col' => 'B' ) );
assert_eq( false, $r3['has_price'], 'empty row has_price' );
assert_eq( null, $r3['start_cost'], 'empty row start_cost' );

echo "mad4b.tour-cost-sheet-sync.hermetic: PASS\n";
