<?php
/** Canonical read-only Rate-to-Tour context. No strategy or checkout registration. */
defined('ABSPATH')||exit;
if(!function_exists('shared_product_tour_context')){
function shared_product_tour_context($rate_id) {
    $rate_id=absint($rate_id);
    if (get_post_type($rate_id)!=='tour-rates' || get_post_status($rate_id)!=='publish') return new WP_Error('invalid_rate');
    $raw=get_post_meta($rate_id,'related_tour_id',true);
    if (!is_scalar($raw) || !ctype_digit((string)$raw)) return new WP_Error('missing_tour_relation');
    $tour_id=absint($raw);
    if(get_post_type($tour_id)!=='tours-and-activities' || get_post_status($tour_id)!=='publish')return new WP_Error('invalid_related_tour');
    $raw_mode=get_post_meta($tour_id,'tour_mode',true);
    if (!is_string($raw_mode) || $raw_mode==='') return new WP_Error('tour_mode_unconfigured');
    $mode=sanitize_key($raw_mode);
    if ($mode!==$raw_mode) return new WP_Error('invalid_tour_mode');
    return ['rate_id'=>$rate_id,'tour_id'=>$tour_id,'tour_mode'=>$mode];
}
}
