<?php
/** Read-only integration test, WP-CLI eval-file. No persistent changes. */
if (!defined('ABSPATH') || !defined('WP_CLI')) exit(3);
if (!class_exists('MAD4B_Tour_Price_Distribution_V1')) {
    require_once '/tmp/mad4b-price-distribution-preflight.php';
}
$cls='MAD4B_Tour_Price_Distribution_V1';
$p=get_post(60629);
if (!$p || $p->post_type !== 'tours-and-activities') WP_CLI::error('MISSING_REPRESENTATIVE_TOUR');
$amount_before=get_post_meta($p->ID,'start_price',true);
$result=$cls::snapshot($p->ID);
if (($result['contract']??'')!==$cls::CONTRACT) WP_CLI::error('DISTRIBUTION_CONTRACT_MISMATCH');
if (($result['state']??'')!=='price_reference_available') WP_CLI::error('PRICE_REFERENCE_UNAVAILABLE');
$q=$result['quote'];
if (!is_array($q) || ($q['amount']??0)<=0 || !preg_match('/^[A-Z]{3}$/',(string)($q['currency']??''))) WP_CLI::error('INVALID_WEIGHTED_QUOTE');
if (($q['source']??'')==='tour_rate') {
    if ((int)($q['rate']['id']??0)<=0 || empty($q['rate']['occupancy'])) WP_CLI::error('RATE_PROVENANCE_MISSING');
    if ((int)($q['weights']['rate']??-1)<0) WP_CLI::error('WEIGHT_RECEIPT_MISSING');
}
if (isset($result['distribution']['verified_booking_url']) && $result['distribution']['verified_booking_url']!==null)
    WP_CLI::error('UNVERIFIED_BOOKING_URL_EXPOSED');
if (($result['distribution']['google_things_to_do_price_ready']??true)!==false || ($result['distribution']['price_preview_eligible']??false)!==true)
    WP_CLI::error('WRONG_EXTERNAL_ELIGIBILITY_ON_PRICE_ONLY');
if (get_post_meta($p->ID,'start_price',true)!==$amount_before) WP_CLI::error('MUTATED_TOUR_PRICE');
// Invalid checkout price must never make product-Offer eligible.
$bad=static fn($previous,$ctx)=>['checkout_ready'=>true,'fees_included'=>true,'standard_adult'=>true,
    'total'=>(float)$ctx['quote']['amount']+7,'currency'=>$ctx['currency'],
    'booking_url'=>home_url('/checkout/')];
add_filter('mad4b_distribution_confirmed_retail_price_v1',$bad,10,2);
$rejected=$cls::snapshot($p->ID);
remove_filter('mad4b_distribution_confirmed_retail_price_v1',$bad,10);
if (($rejected['distribution']['merchant_offer_price_ready']??true)!==false) WP_CLI::error('MISMATCHED_CHECKOUT_TOTAL_ACCEPTED');
$foreign=static fn($previous,$ctx)=>['checkout_ready'=>true,'fees_included'=>true,'standard_adult'=>true,
    'total'=>$ctx['quote']['amount'],'currency'=>$ctx['currency'],
    'booking_url'=>'https://outside.invalid/checkout/'];
add_filter('mad4b_distribution_confirmed_retail_price_v1',$foreign,10,2);
$rejected=$cls::snapshot($p->ID);
remove_filter('mad4b_distribution_confirmed_retail_price_v1',$foreign,10);
if (($rejected['distribution']['merchant_offer_price_ready']??true)!==false) WP_CLI::error('FOREIGN_CHECKOUT_URL_ACCEPTED');
$verified=static fn($previous,$ctx)=>['checkout_ready'=>true,'fees_included'=>true,'standard_adult'=>true,
    'availability_confirmed'=>true,'booking_window_verified'=>true,'one_adult_bookable'=>true,'price_is_total_transaction'=>true,
    'total'=>$ctx['quote']['amount'],'currency'=>$ctx['currency'],
    'booking_url'=>home_url('/checkout/')];
add_filter('mad4b_distribution_confirmed_retail_price_v1',$verified,10,2);
$good=$cls::snapshot($p->ID);
$offer=$cls::schema_offer(null,$p->ID);
remove_filter('mad4b_distribution_confirmed_retail_price_v1',$verified,10);
if (($good['distribution']['merchant_offer_price_ready']??false)!==true
    || ($good['distribution']['google_things_to_do_price_ready']??false)!==true
    || ($good['distribution']['google_things_to_do_submission_ready']??true)!==false
    || ($offer['checkout_ready']??false)!==true
    || (float)($offer['price']??0)!==(float)$q['amount']) WP_CLI::error('VERIFIED_DISTRIBUTION_BRIDGE_FAILED');
// The public schema must stay tourism-only unless a checkout-confirming provider exists.
$schema_class='MAD4B_Tour_Destination_Structured_Data';
if (class_exists($schema_class)) {
    $tour_schema=$schema_class::tour_node($p);
    if (($tour_schema['@type']??null)!=='TouristTrip' || isset($tour_schema['offers'])) WP_CLI::error('PUBLIC_SCHEMA_SHOULD_NOT_ASSERT_PRODUCT');
}
$invalid=$cls::snapshot($p->ID, '2026-99-99');
if (($invalid['reason']??'')!=='invalid_date') WP_CLI::error('INVALID_DATE_ACCEPTED');
if (($cls::snapshot(-1)['state']??'')!=='price_on_request') WP_CLI::error('MISSING_TOUR_NOT_HANDLED');
// Never expose read-only distribution snapshots to unauthenticated callers.
if (get_current_user_id()===0) {
    if (!did_action('rest_api_init')) do_action('rest_api_init');
    $request=new WP_REST_Request('GET','/mad4b-distribution/v1/tour/'.$p->ID);
    $response=rest_do_request($request);
    if ($response->get_status() < 400) WP_CLI::error('ANONYMOUS_DISTRIBUTION_LEAK');
}
echo wp_json_encode(['tests_passed'=>10,'tour_id'=>$p->ID,
    'weighted_amount'=>$q['amount'],'currency'=>$q['currency'],
    'winner'=>$q['source'],'rate_id'=>$q['rate']['id']??null,
    'weights'=>$q['weights'],'content_distribution_ready'=>true,
    'external_google_submission_ready'=>false,'database_mutations'=>false],JSON_UNESCAPED_SLASHES).PHP_EOL;
