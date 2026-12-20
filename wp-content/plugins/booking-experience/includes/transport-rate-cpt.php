<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
require_once __DIR__.'/transport-extras-v1.php';
/** CPT rates own transport prices; the legacy CCT is retained, with REST mutations disabled. */
function transport_rate_canonical_parent($transport_id){
 $transport_id=absint($transport_id);
 if(get_post_type($transport_id)!=='transportations')return $transport_id;
 if(!has_filter('wpml_element_trid'))return $transport_id;
 $trid=apply_filters('wpml_element_trid',null,$transport_id,'post_transportations');
 if(!$trid)return $transport_id;
 $translations=apply_filters('wpml_get_element_translations',null,$trid,'post_transportations');
 foreach((array)$translations as $translation)
  if(is_object($translation)&&empty($translation->source_language_code))
   return absint($translation->element_id);
 return $transport_id;
}
/** Exact fixture-scoped draft Rate gate. HTTP and Production cannot opt in. */
function transport_qa_rate_allowed($id,$transport){
 if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='staging'||
   home_url()!=='https://tours.dev.mad4b.com')return false;
 if(get_post_type($id)!=='transport-rates'||get_post_status($id)!=='draft'||
   get_post_meta($id,'_booking_experience_transport_qa_fixture_v1',true)!==
     'mad4b-qa:transport-train-rate:20261103:v1')return false;
 return apply_filters('transport/qa/allow_draft_rate',false,(int)$id,(int)$transport)===true;
}
function transport_rate_candidates($transport_id,$include_drafts=false){
 $transport_id=absint($transport_id);
 if(get_post_type($transport_id)!=='transportations')return [];
 $source_parent=transport_rate_canonical_parent($transport_id);
 $qaDiscover=defined('WP_CLI')&&WP_CLI&&wp_get_environment_type()==='staging'&&
  home_url()==='https://tours.dev.mad4b.com'&&
  apply_filters('transport/qa/allow_draft_discovery',false,$source_parent)===true;
 $posts=get_posts(['post_type'=>'transport-rates',
  'post_status'=>($include_drafts||$qaDiscover)?['publish','draft','pending','private']:'publish',
  'posts_per_page'=>1000,'no_found_rows'=>true,'meta_key'=>'source_post_id','meta_value'=>$source_parent,'suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC']);
 $filtered=array_values(array_filter($posts,static fn($r)=>
  (int)get_post_meta($r->ID,'source_post_id',true)===$source_parent&&
  ($include_drafts||$r->post_status==='publish'||
   transport_qa_rate_allowed($r->ID,$source_parent))));
 if(!has_filter('wpml_element_trid'))return $filtered;
 $language=(string)apply_filters('wpml_current_language',null);
 $groups=[];
 foreach($filtered as $post){
  $trid=apply_filters('wpml_element_trid',null,$post->ID,'post_transport-rates');
  $key=$trid?'t'.$trid:'p'.$post->ID;
  $lang=apply_filters('wpml_post_language_details',null,$post->ID);
  $selected=$groups[$key]??null;
  if(!$selected){$groups[$key]=$post;continue;}
  $previous=apply_filters('wpml_post_language_details',null,$selected->ID);
  if(($lang['language_code']??null)===$language&&($previous['language_code']??null)!==$language)
   $groups[$key]=$post;
 }
 return array_values($groups);
}
function transport_rate_bool($v){return in_array(strtolower((string)$v),['1','true','yes','on'],true);}
function transport_rate_source($id){
 $id=absint($id);$post=get_post($id);
 if(!$post||$post->post_type!=='transport-rates')return new \WP_Error('transport_rate_not_published');
 $parent=absint(get_post_meta($id,'source_post_id',true));
 if($post->post_status!=='publish'&&!transport_qa_rate_allowed($id,$parent))
  return new \WP_Error('transport_rate_not_published');
 if(get_post_type($parent)!=='transportations'||get_post_status($parent)!=='publish')return new \WP_Error('transport_rate_parent_invalid');
 $parent_post=get_post($parent);
 if(!$parent_post||!empty($post->post_password)||!empty($parent_post->post_password))return new \WP_Error('transport_rate_source_protected');
 if(!transport_qa_rate_allowed($id,$parent)&&!current_user_can('manage_woocommerce')&&(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!==''||get_post_meta($parent,'_booking_experience_qa_pricing_fixture',true)!==''))return new \WP_Error('transport_rate_source_protected');
 $currency=strtoupper(trim((string)get_post_meta($id,'currency',true)));
 if(!preg_match('/^[A-Z]{3}$/D',$currency))return new \WP_Error('transport_rate_currency_invalid');
 $price=get_post_meta($id,'base_amount',true);
 if(!is_numeric($price)||!is_finite((float)$price)||(float)$price<=0)return new \WP_Error('transport_rate_price_invalid');
 $unit=function_exists('shared_product_resolve_price_unit')?\shared_product_resolve_price_unit($id):new \WP_Error('unit_resolver_missing');
 if(is_wp_error($unit))return $unit;
 $start=(string)get_post_meta($id,'valid_from',true);$end=(string)get_post_meta($id,'valid_to',true);
 foreach([$start,$end] as $day){if($day==='')continue;
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('UTC'));
  if(!$d||$d->format('Y-m-d')!==$day)return new \WP_Error('transport_rate_dates_invalid');
 }
 if($start!==''&&$end!==''&&$end<$start)return new \WP_Error('transport_rate_dates_reversed');
 $sale=transport_rate_bool(get_post_meta($id,'is_on_sale',true));
 $discount=get_post_meta($id,'sale_price',true);
 if($sale&&(!is_numeric($discount)||(float)$discount<=0||(float)$discount>=(float)$price))return new \WP_Error('transport_rate_sale_invalid');
 $scope=(string)get_post_meta($id,'rate_scope',true);
 if($scope!==''&&!in_array($scope,['both','standalone','tour_component'],true))return new \WP_Error('transport_rate_scope_invalid');
 $validated_extras=Transport_Extras_V1::valid(Transport_Extras_V1::rows($id));
 if(is_wp_error($validated_extras))return $validated_extras;
 $verified_market=Transport_Extras_V1::validate_market(Transport_Extras_V1::market_rows($id));
 if(is_wp_error($verified_market))return $verified_market;
 $route_fields=['trans_from_station_id','trans_to_station_id','trans_pickup_type',
  'trans_dropoff_type','trans_included_km','trans_min_hours','trans_no_passengers',
  'trans_luggage','trans_availability_mode','trans_shared_vehicle_line_id','service_mode',
  '_booking_experience_transport_service_kind_v1'];
 $route_signature=[];foreach($route_fields as $k)$route_signature[$k]=get_post_meta($parent,$k,true);
 $fields=['schema'=>1,'rate_id'=>$id,'transport_id'=>$parent,'currency'=>$currency,'unit'=>$unit['unit'],
  'glossary_id'=>(int)$unit['glossary_id'],'base_amount'=>number_format((float)$price,4,'.',''),
  'valid_from'=>$start,'valid_to'=>$end,'is_on_sale'=>$sale,
  'sale_amount'=>$sale?number_format((float)$discount,4,'.',''):null,
  'stop_sale'=>transport_rate_bool(get_post_meta($id,'stop_sale',true)),
  'prices_for_egyptian'=>transport_rate_bool(get_post_meta($id,'prices_for_egyptian',true)),
  'base_price_egyptian'=>(string)get_post_meta($id,'base_price_egyptian',true),
  'sale_price_egyptian'=>(string)get_post_meta($id,'sale_price_egyptian',true),
  'egyptians_currency'=>(string)get_post_meta($id,'egyptians_currency',true),
  'mode_term_id'=>(int)get_post_meta($id,'trans_mode_term_id',true),
  'type_term_id'=>(int)get_post_meta($id,'trans_type_term_id',true),
  'from_term_id'=>(int)get_post_meta($id,'trans_from_term_id',true),
  'to_term_id'=>(int)get_post_meta($id,'trans_to_term_id',true),
  'extra_km_price_base'=>(string)get_post_meta($id,'trans_extra_km_price_base',true),
  'overtime_price_per_hour_base'=>(string)get_post_meta($id,'trans_overtime_price_per_hour_base',true),
  'rate_scope'=>$scope,'extras_sha256'=>hash('sha256',wp_json_encode($validated_extras)),
  'market_rules_sha256'=>hash('sha256',wp_json_encode($verified_market)),
  'route_sha256'=>hash('sha256',wp_json_encode($route_signature))];
 // A translated Rate is a language presentation of the same financial record.
 // The approval signature covers all price-affecting fields, not the WP post ID.
 $evidence=$fields;unset($evidence['rate_id']);
 return ['data'=>$fields,'sha256'=>hash('sha256',wp_json_encode($evidence))];
}
function transport_rate_approval_verified($id){
 $source=transport_rate_source($id);if(is_wp_error($source))return false;
 $r=get_post_meta($id,'_booking_experience_verified_transport_rate_v1',true);
 return is_array($r)&&($r['schema']??null)===1&&is_string($r['sha256']??null)&&hash_equals($r['sha256'],$source['sha256']);
}
function transport_rate_approve($id){
 if(!current_user_can('manage_woocommerce'))return new \WP_Error('transport_rate_approval_forbidden');
 $source=transport_rate_source($id);if(is_wp_error($source))return $source;
 $old=get_post_meta($id,'_booking_experience_verified_transport_rate_v1',true);
 $r=['schema'=>1,'sha256'=>$source['sha256'],'revision'=>is_array($old)?max(0,(int)($old['revision']??0))+1:1,
  'approved_at'=>current_time('mysql',true),'approved_by'=>get_current_user_id()];
 update_post_meta($id,'_booking_experience_verified_transport_rate_v1',$r);
 return $r;
}
function transport_rate_eligible($id,$date,$context='tour_component'){
 $source=transport_rate_source($id);if(is_wp_error($source))return $source;
 $f=$source['data'];
 if($f['stop_sale'])return new \WP_Error('transport_rate_stop_sale');
 if(!transport_rate_approval_verified($id))return new \WP_Error('transport_rate_approval_missing_or_stale');
 if(!in_array($context,['tour_component','standalone'],true))return new \WP_Error('transport_context_invalid');
 if($f['rate_scope']!==''&&!in_array($f['rate_scope'],['both',$context],true))return new \WP_Error('transport_rate_context_not_allowed');
 if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))return new \WP_Error('transport_rate_date_required');
 if(($f['valid_from']!==''&&$date<$f['valid_from'])||($f['valid_to']!==''&&$date>$f['valid_to']))return new \WP_Error('transport_rate_outside_window');
 return $source;
}
function transport_rate_preview($transport_id,$quantities,$date=null,$rate_id=0,$context='standalone',$extras=[],$passengers=null){
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('transportations',$context))
  return new \WP_Error('transport_service_channel_disabled');
 $transport_id=absint($transport_id);
 if(get_post_type($transport_id)!=='transportations'||get_post_status($transport_id)!=='publish')return new \WP_Error('transport_not_published');
 $date=$date??wp_date('Y-m-d');
 if(!is_array($quantities)||array_diff(array_keys($quantities),['persons','rooms','cabins','vehicles','days','trips','tables']))return new \WP_Error('transport_quantities_invalid');
 foreach($quantities as $value)if((!is_int($value)&&!is_string($value))||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]])===false)return new \WP_Error('transport_quantities_invalid');
 $rates=transport_rate_candidates($transport_id);
 if(!$rates)return new \WP_Error('transport_rate_cpt_not_configured');
 $eligible=[];$errors=[];
 foreach($rates as $rate){if($rate_id&&$rate->ID!==(int)$rate_id)continue;
  $state=transport_rate_eligible($rate->ID,$date,$context);
  if(is_wp_error($state)){$errors[$rate->ID]=$state->get_error_code();continue;}
  $eligible[]=$state;
 }
 if(!$eligible)return new \WP_Error($rate_id?'transport_rate_selected_ineligible':'transport_rate_no_approved_rate_for_date',
  'No verified rate for this date and product',['rate_errors'=>$errors]);
 if(!$rate_id&&count($eligible)>1)return new \WP_Error('transport_rate_selection_required','Choose a rate explicitly before pricing');
 $source=$eligible[0];$f=$source['data'];$id=$f['rate_id'];
 $currency=$f['currency'];$amount=$f['is_on_sale']?(float)$f['sale_amount']:(float)$f['base_amount'];
 if(!function_exists('shared_product_unit_extended_amount'))return new \WP_Error('transport_price_extension_missing');
 $extended=\shared_product_unit_extended_amount($amount,$f['unit'],$quantities);
 if(is_wp_error($extended))return $extended;
 $base=$extended['amount'];
 $market=function_exists('shared_product_market_price_apply')
  ?\shared_product_market_price_apply($transport_id,$id,$base,$currency,
    (defined('WP_CLI')&&WP_CLI&&wp_get_environment_type()==='staging'&&
      home_url()==='https://tours.dev.mad4b.com')?
      apply_filters('transport/qa/market_context',null,$transport_id,$id):null,
    (int)$extended['quantity'],[
      'unit_price'=>$amount,'quantity'=>(int)$extended['quantity'],
      'price_unit'=>$f['unit']])
  :['amount'=>$base,'status'=>'market_provider_unavailable'];
 if(is_wp_error($market))return $market;
 $preset=pricing_preset_apply($transport_id,$id,$market['amount'],$currency,
  ['domain'=>'transportation','rate_id'=>$id,'legacy_receipts'=>['market_pricing'=>$market['receipt']??null]]);
 if(is_wp_error($preset))return $preset;
 $passenger_receipt=Transport_Extras_V1::passenger_review($transport_id,$passengers,$extras);
 if(is_wp_error($passenger_receipt))return $passenger_receipt;
 if(is_array($passengers)&&isset($quantities['persons'])&&
    $passenger_receipt['total_travelers']!==(int)$quantities['persons'])
   return new \WP_Error('transport_passenger_quantity_conflict');
 $extra_receipt=Transport_Extras_V1::quote_rate($id,$transport_id,$extras,$quantities,$f['unit'],$currency);
 if(is_wp_error($extra_receipt))return $extra_receipt;
 $ledger=unified_pricing_ledger($base,$market['amount'],$preset['amount'],$extra_receipt['addon_total'],$currency);
 if(is_wp_error($ledger))return $ledger;
 $record=get_post_meta($id,'_booking_experience_verified_transport_rate_v1',true);
 $routeReadiness=['status'=>'transport_service_kind_unverified',
   'route_price_ready'=>false,'checkout_ready'=>false];
 if(class_exists('BookingExperience\Transport_Route_Readiness_V1')){
  $kind=(string)get_post_meta($transport_id,'_booking_experience_transport_service_kind_v1',true);
  if(!$kind&&function_exists(__NAMESPACE__.'\transport_itinerary_mode'))
   $kind=(string)transport_itinerary_mode($transport_id);
  if(in_array($kind,['car_rental','rail','air','bus'],true)){
   $resolved=Transport_Route_Readiness_V1::evaluate([
    'service_kind'=>$kind,'transport_id'=>$transport_id]);
   $routeReadiness=is_wp_error($resolved)?
     ['status'=>$resolved->get_error_code(),'checkout_ready'=>false]:$resolved;
  }
 }
 $taxStatus=function_exists('wc_tax_enabled')&&wc_tax_enabled()?
  'pending_verified_tax_class_and_jurisdiction':'taxes_disabled_in_staging';
 return ['domain'=>'transportation','provider'=>'transport_rate_cpt','product_id'=>$transport_id,
  'rate_id'=>$id,'rate_code'=>(string)get_post_meta($id,'rate_code',true),
  'currency'=>$currency,'price_unit'=>$f['unit'],'quantity'=>$extended['quantity'],
  'original_price'=>$base,'preview_price'=>$ledger['total'],'financial_ledger'=>$ledger,
  'approval_revision'=>(int)($record['revision']??0),'approval_sha256'=>$source['sha256'],
  'market_receipt'=>$market['receipt']??null,'preset_receipts'=>$preset['receipts'],
  'extras_receipt'=>$extra_receipt,'tax_calculated'=>false,
  'tax_status'=>$taxStatus,'route_readiness'=>$routeReadiness,
  'passenger_receipt'=>$passenger_receipt,
  'supplier_confirmed'=>false,'child_price_verified'=>false,
  'travel_date'=>$date,'availability_status'=>'not_checked_price_only',
  'inventory_required_for_price'=>false,'checkout_ready'=>false,
  'status'=>'shadow_preview_only_not_order_authority'];
}
/** Existing display adapter now reads approved CPT sources, never old parent fields. */
add_filter('pricing_post_quote',static function($quote,$post){
 if($post->post_type!=='transportations'&&$post->post_type!=='transport-rates')return $quote;
 $parent=$post->post_type==='transport-rates'?(int)get_post_meta($post->ID,'source_post_id',true):$post->ID;
 $rates=transport_rate_candidates($parent);
 if(!$rates)return null;
 $matches=[];
 foreach($rates as $rate){if($post->post_type==='transport-rates'&&$rate->ID!==$post->ID)continue;
  $s=transport_rate_eligible($rate->ID,wp_date('Y-m-d'),'standalone');if(is_wp_error($s))continue;
  $f=$s['data'];$matches[]=['currency'=>$f['currency'],'regular'=>(float)$f['base_amount'],
   'sale'=>$f['is_on_sale']?(float)$f['sale_amount']:null];
 }
 // No arbitrary minimum across different pricing units or currencies.
 return count($matches)===1?$matches[0]:null;
},40,2);
/** Existing Tour/Transportation Elementor sections can embed this without CCT widgets. */
add_shortcode('transport_rate_catalog',static function($atts){
 $a=shortcode_atts(['transport_id'=>0],$atts);
 $transport=absint($a['transport_id'])?:get_the_ID();
 if(get_post_type($transport)!=='transportations')return '';
 if(function_exists('service_visibility_active')&&!service_visibility_active('transportations')&&!current_user_can('manage_woocommerce'))return '';
 $rates=transport_rate_candidates($transport);
 if(!$rates)return '<p class="transport-rates-empty">'.esc_html__('Transport rates on request','woocommerce').'</p>';
 ob_start();echo '<section class="transport-rates-cpt" data-transport-id="'.esc_attr($transport).'"><h3>'.esc_html__('Transport Rates','woocommerce').'</h3>';
 echo '<div class="transport-rates-table-wrap"><table class="transport-rates-table"><thead><tr>';
 foreach(['Rate','Period','Unit','Regular','Offer','Status'] as $h)echo '<th scope="col">'.esc_html($h).'</th>';
 echo '</tr></thead><tbody>';
 foreach($rates as $rate){$id=$rate->ID;$s=transport_rate_source($id);if(is_wp_error($s))continue;$f=$s['data'];
  $verified=transport_rate_approval_verified($id);$valid=transport_rate_eligible($id,wp_date('Y-m-d'),'standalone');
  $status=is_wp_error($valid)?$valid->get_error_code():'verified_price_only';
  echo '<tr data-rate-id="'.(int)$id.'"><th scope="row">'.esc_html(get_the_title($id)).'</th>';
  echo '<td>'.esc_html(($f['valid_from']?:'—').' – '.($f['valid_to']?:'—')).'</td>';
  echo '<td>'.esc_html($f['unit']).'</td>';
  echo '<td>'.($status==='verified_price_only'?esc_html($f['base_amount'].' '.$f['currency']):esc_html__('On request','woocommerce')).'</td>';
  echo '<td>'.($status==='verified_price_only'&&$f['is_on_sale']?esc_html($f['sale_amount'].' '.$f['currency']):'—').'</td>';
  echo '<td>'.esc_html($status).'</td></tr>';
 }
 echo '</tbody></table></div><p class="transport-rates-disclaimer">'.esc_html__('Prices require verification for the selected date. Availability and checkout are not confirmed.','woocommerce').'</p></section>';
 return ob_get_clean();
});
/** Admin approval is intentional and separated from publication and stock. */
add_action('add_meta_boxes_transport-rates',static function(){
 add_meta_box('transport-rate-price-approval','Transport Rate Price Approval',static function($post){
  $state=transport_rate_source($post->ID);
  echo '<p>'.esc_html(transport_rate_approval_verified($post->ID)?'Approved current revision':'Not approved / source changed').'</p>';
  echo is_wp_error($state)?'<p>'.esc_html($state->get_error_code()).'</p>':'<p>SHA-256 <code>'.esc_html($state['sha256']).'</code></p>';
  if(current_user_can('manage_woocommerce')){
   echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
   wp_nonce_field('approve_transport_rate_'.$post->ID,'transport_rate_nonce');
   echo '<input type="hidden" name="action" value="approve_transport_rate_cpt"><input type="hidden" name="rate_id" value="'.(int)$post->ID.'">';
   echo '<button type="submit" class="button">Approve Rate Price</button></form>';
  }
  echo '<p>Preview only; does not confirm stock or a booking.</p>';
 },'transport-rates','side','default');
});
add_action('admin_post_approve_transport_rate_cpt',static function(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $id=absint($_POST['rate_id']??0);
 $nonce=sanitize_text_field(wp_unslash((string)($_POST['transport_rate_nonce']??'')));
 if(get_post_type($id)!=='transport-rates'||!wp_verify_nonce($nonce,'approve_transport_rate_'.$id))wp_die('Invalid','',['response'=>403]);
 $s=transport_rate_approve($id);
 wp_safe_redirect(add_query_arg(['post'=>$id,'action'=>'edit','rate_approval'=>is_wp_error($s)?$s->get_error_code():'approved'],admin_url('post.php')));exit;
});

/** Parent editor retains product attributes and provides a link to the real rate owners. */
add_action('add_meta_boxes_transportations',static function(){
 add_meta_box('transport-cpt-rates-link','Transport Pricing — Linked Rates',static function($post){
  $rates=transport_rate_candidates($post->ID,true);
  if(!$rates){echo '<p>No Transport Rates linked. Create a Rate in the Transport Rates post type.</p>';return;}
  echo '<ul>';
  foreach($rates as $r)echo '<li><a href="'.esc_url(get_edit_post_link($r->ID)).'">'.esc_html($r->post_title).' (#'.(int)$r->ID.')</a> '.esc_html($r->post_status).'</li>';
  echo '</ul><p>Price, unit, currency, dates and approval are owned by Transport Rate, not by this product.</p>';
 },'transportations','side','default');
});
