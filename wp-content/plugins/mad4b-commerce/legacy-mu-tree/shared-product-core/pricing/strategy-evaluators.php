<?php
/** Extensible, explicit rate matrix evaluators. Never infer missing prices. */
if (!defined('ABSPATH') || (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || MAD4B_COMMERCE_RUNTIME_ENABLED!==true)) return;
function shared_product_rate_matrix($rate_id) {
    $raw=get_post_meta($rate_id,'shared_product_rate_matrix',true);
    if(!is_string($raw) || trim($raw)==='' || strlen($raw)>60000)return new WP_Error('rate_matrix_not_configured');
    $matrix=json_decode($raw,true);
    if(json_last_error()!==JSON_ERROR_NONE || !is_array($matrix) || count($matrix)>100)return new WP_Error('invalid_rate_matrix');
    return $matrix;
}
function shared_product_matrix_quote($rate_id,$audience,$occupancy,$currency,$context=[]) {
    if(!is_array($context)||!in_array($audience,['general','egyptians'],true)||!in_array($occupancy,['single','double','triple'],true))return new WP_Error('invalid_matrix_context');
    $resolved=shared_product_resolve_strategy($rate_id);
    if(is_wp_error($resolved))return $resolved;
    $strategy=$resolved['strategy'];
    if($strategy==='rate_occupancy'){
        $q=shared_product_quote_snapshot($rate_id,$audience,$occupancy,$currency);
        return is_wp_error($q)?$q:array_merge($q,['tour_id'=>$resolved['tour_id'],'tour_mode'=>$resolved['tour_mode'],'pricing_strategy'=>$strategy]);
    }
    $matrix=shared_product_rate_matrix($rate_id);
    if(is_wp_error($matrix))return $matrix;
    if(($matrix['schema']??null)!==1 || ($matrix['strategy']??'')!==$strategy || !is_string($matrix['currency']??null) || !preg_match('/^[A-Z]{3}$/D',$matrix['currency']))return new WP_Error('rate_matrix_schema_mismatch');
    $base=$matrix['currency'];$amount=null;$lookup='';
    if($strategy==='group_size_tiered'){
        $rawSize=$context['group_size']??null;
        $size=(is_int($rawSize)||is_string($rawSize))?filter_var($rawSize,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]):false;
        if($size===false || $size<$resolved['minimum_travelers'] || $size>$resolved['maximum_travelers'])return new WP_Error('invalid_group_size');
        $tiers=$matrix['tiers']??null;
        if(!is_array($tiers)||!array_is_list($tiers)||!$tiers||count($tiers)>100)return new WP_Error('invalid_group_tiers');
        $ranges=[];$matches=[];
        foreach($tiers as $tier){
            if(!is_array($tier))return new WP_Error('invalid_group_tier');
            $bounds=[];
            foreach(['min','max'] as $key){$v=$tier[$key]??null;if((!is_int($v)&&!is_string($v))||($n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]))===false)return new WP_Error('invalid_group_tier');$bounds[$key]=$n;}
            $min=$bounds['min'];$max=$bounds['max'];if($max<$min)return new WP_Error('invalid_group_tier');
            foreach($ranges as [$lo,$hi])if($min<=$hi&&$max>=$lo)return new WP_Error('ambiguous_group_tier');
            $ranges[]=[$min,$max];
            if($size>=$min&&$size<=$max){$matches[]=$tier;$lookup="$min-$max";}
        }
        if(count($matches)!==1)return new WP_Error('rate_matrix_price_missing');
        $amount=$matches[0]['price_per_person']??null;
    } elseif($strategy==='seasonal_occupancy'){
        $season=$context['season']??'';if(!is_string($season)||sanitize_key($season)!==$season)return new WP_Error('invalid_matrix_context');
        if(!$season||!isset(($matrix['seasons']??[])[$season]))return new WP_Error('season_not_configured');
        $amount=$matrix['seasons'][$season][$occupancy]??null;$lookup=$season.'/'.$occupancy;
    } elseif($strategy==='accommodation_matrix'){
        $season=$context['season']??'';if(!is_string($season)||sanitize_key($season)!==$season)return new WP_Error('invalid_matrix_context');$level=$context['accommodation']??'';if(!is_string($level)||sanitize_key($level)!==$level)return new WP_Error('invalid_matrix_context');
        if(!$season||!$level)return new WP_Error('missing_accommodation_selection');
        $amount=$matrix['accommodations'][$level][$season][$occupancy]??null;$lookup=$level.'/'.$season.'/'.$occupancy;
    } else return new WP_Error('strategy_evaluator_not_certified');
    if(!is_scalar($amount)||!is_numeric($amount)||!is_finite((float)$amount)||(float)$amount<=0)return new WP_Error('rate_matrix_price_missing');
    // Keep rate availability and audience checks authoritative; never use a disabled rate.
    $availability=pricing_audience_quote($rate_id,$audience,$occupancy);
    if(($availability['status']??'')!=='available')return new WP_Error('rate_unavailable');
    $target=strtoupper($currency?:pricing_display_currency());
    $wcml=get_option('_wcml_settings',[]);
    $options=$wcml['currency_options']??[];
    if(!is_array($options)||(!isset($options[$target])&&($options!==[]||!function_exists('get_woocommerce_currency')||$target!==get_woocommerce_currency()||!function_exists('get_woocommerce_currencies')||!isset(get_woocommerce_currencies()[$target]))))return new WP_Error('unsupported_currency');
    if(!function_exists('get_woocommerce_currencies')||!isset(get_woocommerce_currencies()[$base]))return new WP_Error('unsupported_source_currency');
    $converted=pricing_currency_convert((float)$amount,$base,$target);
    if($converted===null||!is_finite($converted)||$converted<=0)return new WP_Error('fx_unavailable');
    return ['schema'=>1,'rate_id'=>$rate_id,'tour_id'=>$resolved['tour_id'],'tour_mode'=>$resolved['tour_mode'],
      'pricing_strategy'=>$strategy,'lookup'=>$lookup,'audience'=>$audience,'occupancy'=>$occupancy,
      'source_currency'=>$base,'source_amount'=>(float)$amount,'display_currency'=>$target,'display_amount'=>$converted,
      'group_size'=>isset($size)?$size:null,'quoted_at_utc'=>gmdate('c'),'status'=>'matrix_quote_not_financial_checkout_authority'];
}

/** Context-bound base-only matrix preview. Not an order, checkout, or full package quote. */
function shared_product_native_matrix_context_preview_v1($payload) {
    if(!is_array($payload)||array_diff(array_keys($payload),['tour_id','rate_id','travel_date','occupancy','quantities','selections']))return new WP_Error('matrix_preview_invalid_payload');
    foreach(['tour_id','rate_id'] as $key)if(!is_int($payload[$key]??null)||$payload[$key]<1)return new WP_Error('matrix_preview_invalid_identity');
    if(!function_exists('shared_product_booking_v2_validate')||!function_exists('shared_product_booking_v2_rate_iso')||!function_exists('shared_product_resolve_price_unit')||!function_exists('shared_product_unit_extended_amount')||!class_exists('Shared_Product_Scheduling_Eligibility'))return new WP_Error('matrix_preview_context_provider_missing');
    $tour=$payload['tour_id'];$rate=$payload['rate_id'];$date=$payload['travel_date']??null;
    if(!is_string($date)||!shared_product_booking_v2_rate_iso($date)||shared_product_booking_v2_rate_iso($date)!==$date)return new WP_Error('matrix_preview_date_required');
    foreach([$tour,$rate] as $id){$post=get_post($id);if(!$post||$post->post_status!=='publish'||$post->post_password!==''||in_array(strtolower((string)get_post_meta($id,'stop_sale',true)),['1','yes','true'],true)||get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')return new WP_Error('matrix_preview_source_unavailable');}
    if((string)get_post_meta($tour,'tour_public_status',true)==='0')return new WP_Error('matrix_preview_source_unavailable');
    $selection=$payload['selections']??[];
    if(!is_array($selection)||array_diff(array_keys($selection),['property_id','package_term_id','season_term_id']))return new WP_Error('matrix_preview_invalid_selection');
    foreach($selection as $id)if(!is_int($id)||$id<1)return new WP_Error('matrix_preview_invalid_selection');
    $c=shared_product_booking_v2_validate(array_merge($payload,['schema_version'=>2,'source'=>'rate','audience'=>'general','booking_intent'=>'quote']));
    if(is_wp_error($c))return $c;
    $resolved=shared_product_resolve_strategy($rate);if(is_wp_error($resolved))return $resolved;
    $strategy=$resolved['strategy'];$persons=$c['quantities']['persons'];
    if($persons<$resolved['minimum_travelers']||$persons>$resolved['maximum_travelers'])return new WP_Error('booking_v2_strategy_traveler_bounds');
    if(!in_array($strategy,['group_size_tiered','seasonal_occupancy','accommodation_matrix'],true))return new WP_Error('matrix_preview_strategy_unsupported');
    $unit=shared_product_resolve_price_unit($rate);if(is_wp_error($unit))return $unit;
    $context=[];$property=null;
    if($strategy==='group_size_tiered'){
        if($selection||$unit['unit']!=='per_person')return new WP_Error('matrix_preview_group_scope_invalid');
        $context['group_size']=$persons;
    }else{
        $season=$c['travel_season'];
        if(($season['status']??null)!=='season_taxonomy_verified'||!is_string($season['slug']??null)||$season['slug']==='')return new WP_Error('matrix_preview_native_season_required');
        $context['season']=$season['slug'];
        if($strategy==='seasonal_occupancy'&&array_intersect_key($selection,array_flip(['property_id','package_term_id'])))return new WP_Error('matrix_preview_unpriced_selection');
        if($strategy==='accommodation_matrix'){
            if(!isset($selection['property_id'])||!function_exists('shared_product_select_package_accommodation'))return new WP_Error('matrix_preview_native_property_required');
            $property=shared_product_select_package_accommodation($rate,$selection['property_id'],$selection['package_term_id']??null);
            if(is_wp_error($property))return $property;
            // Explicit matrix-owned property identity -> row key. Never guess from a title or package slug.
            $matrix=shared_product_rate_matrix($rate);if(is_wp_error($matrix))return $matrix;
            $keys=$matrix['property_keys']??null;
            $key=is_array($keys)?($keys[$selection['property_id']]??null):null;
            if(!is_string($key)||$key===''||sanitize_key($key)!==$key)return new WP_Error('matrix_preview_property_key_unconfigured');
            $context['accommodation']=$key;
        }
    }
    $schedule=Shared_Product_Scheduling_Eligibility::decide($tour,$date,'rate',$rate,'quote','general',array_intersect_key($selection,['property_id'=>true]));
    if(is_wp_error($schedule))return $schedule;
    if(($schedule['booking_eligibility']['status']??null)!=='eligible')return new WP_Error('matrix_preview_schedule_unqualified');
    $quote=shared_product_matrix_quote($rate,'general',$c['occupancy'],null,$context);if(is_wp_error($quote))return $quote;
    $extended=shared_product_unit_extended_amount($quote['display_amount'],$unit['unit'],$c['quantities']);if(is_wp_error($extended))return $extended;
    return ['contract'=>'mad4b.native-matrix-context-preview.v1','tour_id'=>$tour,'rate_id'=>$rate,'travel_date'=>$date,
      'strategy'=>$strategy,'lookup'=>$quote['lookup'],'unit'=>$unit['unit'],'quantity'=>$extended['quantity'],
      'base_preview_amount'=>$extended['amount'],'currency'=>$quote['display_currency'],'season'=>$c['travel_season'],'property'=>$property,
      'schedule_decision'=>$schedule['booking_eligibility'],'status'=>'matrix_base_preview_only_not_booking_authority',
      'checkout_ready'=>false,'checkout_authorized'=>false,'order_created'=>false,'mutation_performed'=>false];
}

/** Manage rate matrices without editing code or vendor plugins. */
add_action('add_meta_boxes_tour-rates',static function(){
 add_meta_box('shared-product-rate-matrix',__('Pricing Strategy Matrix','woocommerce'),static function($post){
   wp_nonce_field('shared_product_rate_matrix_save','shared_product_matrix_nonce');
   $value=get_post_meta($post->ID,'shared_product_rate_matrix',true);
   echo '<p>'.esc_html__('Optional JSON price matrix. The parent tour determines the strategy. Invalid or missing matrices cannot produce prices.','woocommerce').'</p>';
   echo '<textarea name="shared_product_rate_matrix" rows="12" style="width:100%;font-family:monospace" spellcheck="false">'.esc_textarea($value).'</textarea>';
   echo '<p class="description">Schema 1; group_size_tiered: tiers[min,max,price_per_person]; seasonal_occupancy: seasons; accommodation_matrix: accommodations; property_keys maps related Property IDs to exact accommodation matrix row keys for the context preview. Currency is required.</p>';
 },'tour-rates','normal','default');
});
add_action('save_post_tour-rates',static function($id,$post){
 if(!isset($_POST['shared_product_matrix_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['shared_product_matrix_nonce'])),'shared_product_rate_matrix_save'))return;
 if(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)return;
 if(!current_user_can('edit_post',$id))return;
 $raw=wp_unslash($_POST['shared_product_rate_matrix']??'');
 if(!is_string($raw))return;
 if(trim($raw)===''){delete_post_meta($id,'shared_product_rate_matrix');return;}
 if(strlen($raw)>60000)return;
 $matrix=json_decode($raw,true);
 if(json_last_error()!==JSON_ERROR_NONE||!is_array($matrix)||($matrix['schema']??null)!==1||!isset(shared_product_strategy_types()[$matrix['strategy']??'']))return;
 if(!isset($matrix['currency'])||!is_string($matrix['currency'])||!preg_match('/^[A-Z]{3}$/D',$matrix['currency']))return;
 update_post_meta($id,'shared_product_rate_matrix',wp_json_encode($matrix,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
},20,2);
