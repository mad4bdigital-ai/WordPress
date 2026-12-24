<?php
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['_test_meta'] = array(); $GLOBALS['_test_options'] = array(); $GLOBALS['_test_events'] = array();
$GLOBALS['_test_posts'] = array( 200 => 'properties', 201 => 'properties', 202 => 'properties' );
function add_action() {}
function do_action( $hook, $a1 = null, $a2 = null ) {
    if ( $hook === 'mad4b/property_pricing/updated' || $hook === 'mad4b_property_cost_updated' ) $GLOBALS['_test_events'][] = array( 'hook' => $hook, 'id' => (int) $a1 );
}
function apply_filters( $hook, $val, $a = null, $b = null ) {
    if ( $hook === 'wpml_element_trid' && (int) $a === 200 && $b === 'post_properties' ) return 888;
    if ( $hook === 'wpml_get_element_translations' && (int) $a === 888 && $b === 'post_properties' ) {
        return array( 'en' => (object) array( 'element_id' => 200 ), 'ar' => (object) array( 'element_id' => 201 ), 'es' => (object) array( 'element_id' => 202 ) );
    }
    return $val;
}
function get_post_type( $id ) { return $GLOBALS['_test_posts'][ (int) $id ] ?? ''; }
function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['_test_meta'][ (int) $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['_test_meta'][ (int) $id ][ $k ] = $v; return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['_test_options'] ) ? $GLOBALS['_test_options'][ $k ] : $d; }
function wp_json_encode( $d ) { return json_encode( $d ); }
require_once dirname( __DIR__ ) . '/modules/commerce/mad4b-property-cost-sheet-sync-v1.php';
function assert_eq( $e, $a, $l ) { if ( $e !== $a ) { fwrite( STDERR, "FAIL: {$l} (expected " . var_export( $e, true ) . ", got " . var_export( $a, true ) . ")\n" ); exit( 1 ); } }

assert_eq( 365.0, MAD4B_Property_Cost_Sheet_Sync_V1::parse_price( '365E' ), 'parse 365E' );
assert_eq( 220.0, MAD4B_Property_Cost_Sheet_Sync_V1::parse_price( '220 E' ), 'parse 220 E' );
assert_eq( 114.0, MAD4B_Property_Cost_Sheet_Sync_V1::parse_price( '114 EUR' ), 'parse 114 EUR' );
assert_eq( 'EUR', MAD4B_Property_Cost_Sheet_Sync_V1::detect_currency( '365E' ), 'detect 365E' );
assert_eq( 'EUR', MAD4B_Property_Cost_Sheet_Sync_V1::detect_currency( '114 EUR' ), 'detect 114 EUR' );
assert_eq( 'USD', MAD4B_Property_Cost_Sheet_Sync_V1::detect_currency( '$95 USD' ), 'detect USD' );

$sn = MAD4B_Property_Cost_Sheet_Sync_V1::parse_structured_notes( "from 1 Jul till 31 Aug with 80 USD PP\nNew Year Gala Dinner (Obligatory) USD 150 per person\nPer person", 'peak' );
assert_eq( 1, count( $sn['mandatory_supplements'] ), 'mandatory count' );
assert_eq( 150.0, $sn['mandatory_supplements'][0]['amount'], 'mandatory amount' );
assert_eq( 1, count( $sn['date_overrides'] ), 'override count' );
assert_eq( 80.0, $sn['date_overrides'][0]['amount'], 'override amount' );

$rows = array(
    array( 'Stella Gardens Resort & Spa', 'Single', '114 EUR', 'Soft all-inclusive', 'Aqua Park entrance fees: 10.00 EUR per person per night OBLIGATORY SUPPLEMENT', '', 'Single', '120 EUR', '', '', '', 'Single', '140 EUR', '', 'New Year Gala Dinner 31.12.2026: $120 per person obligatory' ),
    array( '', 'Double', '65 EUR', 'Soft all-inclusive', 'Per person', '', 'Double', '75 EUR', '', '', '', 'Double', '85 EUR', '', '' ),
    array( '', 'Triple', '65 EUR', 'Soft all-inclusive', 'Per person', '', 'Triple', '75 EUR', '', '', '', 'Triple', '85 EUR', '', '' ),
);
$parsed = MAD4B_Property_Cost_Sheet_Sync_V1::parse_property_block( $rows, 0 );
assert_eq( 'EUR', $parsed['currency'], 'block currency EUR' );
assert_eq( 65.0, $parsed['start_cost'], 'block start_cost' );
assert_eq( 'all-inclusive', $parsed['seasonal'][2]['board_type'], 'peak board fallback' );
assert_eq( 2, count( $parsed['mandatory_supplements'] ), 'block mandatory supplements' );

$apply = MAD4B_Property_Cost_Sheet_Sync_V1::apply_cost_items( array( array(
    'post_id' => 200, 'central_property_id' => 36097, 'sheet_id' => '1PxrMcF2CuZrRGZ6R-2ZEeuqHXoqL6dT150XkhZk04-c', 'tab_name' => 'Costal', 'row_start' => 16,
    'approval_status' => 'approved', 'currency' => 'EUR', 'single_cost' => 114, 'double_cost' => 65, 'triple_cost' => 65,
    'seasonal' => $parsed['seasonal'], 'mandatory_supplements' => $parsed['mandatory_supplements'], 'date_overrides' => $parsed['date_overrides'], 'row_hash' => $parsed['row_hash'],
) ), false );
assert_eq( 'completed', $apply['status'], 'apply status' );
assert_eq( 'synced', $apply['results'][0]['status'], 'apply item synced' );
assert_eq( array( 201, 202 ), $apply['results'][0]['propagated_translations'], 'apply WPML siblings' );
assert_eq( 'EUR', get_post_meta( 201, 'property_cost_currency', true ), 'ar currency propagated' );
assert_eq( 65.0, get_post_meta( 202, 'property_start_cost', true ), 'es start_cost propagated' );
assert_eq( '', get_post_meta( 201, 'property_cost_source_sheet_id', true ), 'ar sheet_id not copied' );
assert_eq( 'approved', get_post_meta( 200, 'property_cost_approval_status', true ), 'approval status saved' );
assert_eq( 6, count( $GLOBALS['_test_events'] ), '2 hooks x 3 languages emitted' );

$apply2 = MAD4B_Property_Cost_Sheet_Sync_V1::apply_cost_items( array( array( 'post_id' => 200, 'approval_status' => 'approved', 'currency' => 'EUR', 'row_hash' => $parsed['row_hash'] ) ), false );
assert_eq( 'unchanged', $apply2['results'][0]['status'], 'delta hash skip' );
$apply3 = MAD4B_Property_Cost_Sheet_Sync_V1::apply_cost_items( array( array( 'post_id' => 200, 'approval_status' => 'skip', 'currency' => 'USD', 'start_cost' => 50 ) ), true );
assert_eq( 'skipped_by_approval', $apply3['results'][0]['status'], 'skip gate' );

$GLOBALS['_test_options']['mad4b_company_policy_registry_v2'] = array( 'rules' => array( 'company-global-profit-v1' => array( 'state' => 'active', 'values' => array( 'method' => 'target_margin_percent', 'percent' => 25 ) ) ) );
$GLOBALS['_test_options']['mad4b_dynamic_dimension_markup_v1'] = array( 'enabled' => true, 'preview_only' => true, 'commercial_active' => false );
assert_eq( true, MAD4B_Property_Cost_Sheet_Sync_V1::audit_profit_policy_interaction()['single_margin_owner_safe'], 'audit safe preview_only' );
$GLOBALS['_test_options']['mad4b_dynamic_dimension_markup_v1'] = array( 'enabled' => true, 'preview_only' => false, 'commercial_active' => true );
assert_eq( false, MAD4B_Property_Cost_Sheet_Sync_V1::audit_profit_policy_interaction()['single_margin_owner_safe'], 'audit flags double margin' );

echo "mad4b.property-cost-sheet-sync.hermetic: PASS\n";
