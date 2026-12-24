<?php
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['_test_meta'] = array();
$GLOBALS['_test_events'] = array();
$GLOBALS['_test_posts'] = array(
    100 => 'tours-and-activities',
    101 => 'tours-and-activities',
    102 => 'tours-and-activities',
);
function add_action() {}
function do_action( $hook, $arg = null ) {
    if ( $hook === 'mad4b/tour_pricing/updated' ) {
        $GLOBALS['_test_events'][] = (int) $arg;
    }
}
function apply_filters( $hook, $val, $a = null, $b = null ) {
    if ( $hook === 'wpml_element_trid' && (int) $a === 100 && $b === 'post_tours-and-activities' ) {
        return 777;
    }
    if ( $hook === 'wpml_get_element_translations' && (int) $a === 777 && $b === 'post_tours-and-activities' ) {
        return array(
            'en' => (object) array( 'element_id' => 100 ),
            'ar' => (object) array( 'element_id' => 101 ),
            'de' => (object) array( 'element_id' => 102 ),
        );
    }
    return $val;
}
function get_post_type( $id ) { return $GLOBALS['_test_posts'][ (int) $id ] ?? ''; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['_test_meta'][ (int) $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['_test_meta'][ (int) $id ][ $k ] = $v; return true; }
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

// Verify sync_tour propagates cost meta to WPML siblings without copying sheet binding meta.
$GLOBALS['_test_meta'][100] = array(
    'tour_cost_source_sheet_id' => 'sheet_abc',
    'tour_cost_source_row_start' => 2,
    'tour_cost_source_price_col' => 'C',
    'tour_cost_source_currency_col' => 'D',
    'tour_cost_source_basis_col' => 'E',
);
$rows = array( array(), array( 'k1', 'Tour', '123.45', 'USD', 'per_person' ) );
$sr = MAD4B_Tour_Cost_Sheet_Sync_V1::sync_tour( 100, true, $rows );
assert_eq( 'synced', $sr['status'], 'sync_tour status' );
assert_eq( array( 101, 102 ), $sr['propagated_translations'], 'sync_tour propagated' );
assert_eq( 123.45, get_post_meta( 101, 'tour_start_cost', true ), 'ar cost' );
assert_eq( 'USD', get_post_meta( 102, 'tour_cost_currency', true ), 'de currency' );
assert_eq( '', get_post_meta( 101, 'tour_cost_source_sheet_id', true ), 'ar sheet_id stays empty' );
assert_eq( array( 100, 101, 102 ), $GLOBALS['_test_events'], 'sync_tour events' );

// Verify apply_cost_items also propagates and emits pricing updated events.
$GLOBALS['_test_events'] = array();
$ar = MAD4B_Tour_Cost_Sheet_Sync_V1::apply_cost_items( array(
    array( 'post_id' => 100, 'start_cost' => '250.00', 'currency' => 'EUR', 'basis' => 'per_group', 'sheet_id' => 'sheet_abc', 'row_start' => 2 ),
), true );
assert_eq( 'completed', $ar['status'], 'apply status' );
assert_eq( array( 101, 102 ), $ar['results'][0]['propagated_translations'], 'apply propagated' );
assert_eq( 250.0, get_post_meta( 101, 'tour_start_cost', true ), 'ar apply cost' );
assert_eq( 'per_group', get_post_meta( 102, 'tour_cost_basis', true ), 'de apply basis' );
assert_eq( '', get_post_meta( 102, 'tour_cost_source_sheet_id', true ), 'de sheet_id stays empty' );
assert_eq( array( 100, 101, 102 ), $GLOBALS['_test_events'], 'apply events' );

echo "mad4b.tour-cost-sheet-sync.hermetic: PASS\n";
