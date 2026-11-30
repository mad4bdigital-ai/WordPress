<?php
/** Restrict only the dedicated accommodation candidate query, including AJAX calls. */
if(!defined('ABSPATH'))return;
function abk_jet_rate_unit_context($query){
 $mapping=abk_meta_map();
 if(is_wp_error($mapping)||!is_object($query))return 0;
 $clauses=$query->final_query['meta_query']??null;
 if(!is_array($clauses))return 0;
 $units=[];
 foreach($clauses as $clause){
  if(!is_array($clause)||($clause['key']??'')!==$mapping['related_unit'])continue;
  if(!in_array(($clause['compare']??'='),['=','=='],true))return 0;
  $value=$clause['value']??null;
  if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1)return 0;
  $units[]=(int)$value;
 }
 return count($units)===1?$units[0]:0;
}
function abk_guard_jet_rate_items($items,$query,$unit_id=0){
 if(!is_object($query)|| (string)($query->query_id??'')!=='abk_unit_rate_candidates_unverified')return $items;
 if(!is_array($items))return [];
 $unit_id=abk_jet_rate_unit_context($query);
 if(!$unit_id)return [];
 $verified=abk_unit_rate_listing($unit_id);
 if(is_wp_error($verified))return [];
 $allowed=array_fill_keys(array_map(static fn($row)=>(int)$row['rate_id'],$verified),true);
 return array_values(array_filter($items,static function($item)use($allowed){
  $id=$item instanceof WP_Post?(int)$item->ID:(is_object($item)?(int)($item->ID??0):0);
  return $id>0 && isset($allowed[$id]);
 }));
}
add_filter('jet-engine/query-builder/query/items','abk_guard_jet_rate_items',9999,2);
/** Do not let an incomplete JSF provider fall through to its default WP_Query. */
add_action('jet-smart-filters/render/ajax/before',static function($render,$provider_id,$query_id){
 foreach (\BookingContext\filter_contracts() as $contract) {
  if ((string)$provider_id===$contract['provider'] || (string)$query_id===$contract['query_id'])
   wp_send_json_error(['code'=>$contract['denial_code']??'context_not_certified'],403);
 }
},1,3);
/** Translate only approved native JetSmartFilters query keys to ABK semantics. */
function abk_native_jsf_rate_filters($raw){
 if(!is_array($raw))return new WP_Error('abk_jsf_query_invalid');
 $mapped=[];
 $meta=abk_meta_map();if(is_wp_error($meta))return $meta;
 $basis_key='meta_query_'.$meta['price_unit'];
 $date_key='meta_query_advanced_date__any__'.$meta['rate_start'].'__'.$meta['rate_end'];
 foreach($raw as $key=>$value){
  if(!is_string($key))return new WP_Error('abk_jsf_query_invalid');
  // JSF native POST wraps query meta keys with a leading underscore.
  // Accept both native and legacy spelling; do not broaden the key allowlist.
  if($key===$basis_key||$key==='_'.$basis_key){
   if(!is_scalar($value))return new WP_Error('abk_jsf_basis_invalid');
   $mapped['price_unit']=sanitize_text_field((string)$value);
  }elseif(in_array($key,[$date_key,$date_key.'|date','_'.$date_key,'_'.$date_key.'|date'],true)){
   if(!is_scalar($value))return new WP_Error('abk_jsf_date_range_invalid');
   if(!preg_match('/^(\d{4})\.(\d{1,2})\.(\d{1,2})-(\d{4})\.(\d{1,2})\.(\d{1,2})$/',(string)$value,$m))return new WP_Error('abk_jsf_date_range_invalid');
   $from=sprintf('%04d-%02d-%02d',(int)$m[1],(int)$m[2],(int)$m[3]);
   $to=sprintf('%04d-%02d-%02d',(int)$m[4],(int)$m[5],(int)$m[6]);
   if(!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||!checkdate((int)$m[5],(int)$m[6],(int)$m[4])||$from>$to)return new WP_Error('abk_jsf_date_range_invalid');
   $mapped['stay_range_from']=$from;$mapped['stay_range_to']=$to;
  }elseif(str_starts_with(ltrim($key,'_'),'meta_query_')
         ||str_starts_with(ltrim($key,'_'),'tax_query_')){
   return new WP_Error('abk_jsf_filter_not_supported');
  }
 }
 return $mapped;
}
/** Server-only projection of the native JSF contract through verified entity relationships. */
function abk_verified_jsf_unit_response($unit,$query,$property_id=0){
 $map=abk_entity_map();
 if(is_wp_error($map)||!$unit||get_post_type($unit)!==$map['unit_post_type']||get_post_status($unit)!=='publish')
  return new WP_Error('abk_jsf_unit_invalid');
 $native=abk_native_jsf_rate_filters($query);
 if(is_wp_error($native))return $native;
 $items=abk_unit_rate_listing($unit,$property_id);
 if(is_wp_error($items))return $items;
 $filtered=abk_filter_unit_rate_items($items,$native);
 if(is_wp_error($filtered))return $filtered;
 $html=abk_render_verified_unit_rate_items($filtered);
 return ['content'=>$html,'pagination'=>['found_posts'=>count($filtered),'max_num_pages'=>1,'page'=>1]];
}
/** Fail closed before JSF dispatch when a provider attempts an unscoped ABK grid. */
function abk_block_unscoped_jsf_grid(){
 $requested=isset($_REQUEST['query_id'])&&is_scalar($_REQUEST['query_id'])?(string)wp_unslash($_REQUEST['query_id']):'';
 $provider=isset($_REQUEST['provider'])&&is_scalar($_REQUEST['provider'])?(string)wp_unslash($_REQUEST['provider']):'';
 $settings=isset($_REQUEST['settings'])&&is_array($_REQUEST['settings'])?wp_unslash($_REQUEST['settings']):[];
 $listing=isset($settings['lisitng_id'])?absint($settings['lisitng_id']):0;
 $candidate=isset($settings['custom_query_id'])?absint($settings['custom_query_id']):0;
 if(!function_exists('BookingContext\\match_filter_request'))return;
 $matched=\BookingContext\match_filter_request($provider,$requested,$listing,$candidate);
 if($matched===null)return; // not one of our declared contracts
 $contract=$matched['contract'];
 $denial=$contract['denial_code']??'context_not_certified';
 if(!$matched['authorized'])
  wp_send_json_error(['code'=>$denial],403);
 $token='';
 foreach(['context_token','abk_context'] as $key) {
  if(isset($_REQUEST[$key])&&is_scalar($_REQUEST[$key])){
   $token=(string)wp_unslash($_REQUEST[$key]);break;
  }
 }
 if($token!=='' && str_starts_with($token,'v1.')){
  $verified=\BookingContext\verify($token);
  if(is_wp_error($verified) || $verified['provider']!==$contract['context_provider'])
   wp_send_json_error(['code'=>$denial],403);
  $declared_unit=isset($_REQUEST['abk_unit_id'])&&is_scalar($_REQUEST['abk_unit_id'])?
   absint($_REQUEST['abk_unit_id']):0;
  $verified_unit=absint($verified['selection']['unit_id']??0);
  if($declared_unit && $verified_unit && $declared_unit!==$verified_unit)
   wp_send_json_error(['code'=>'context_identity_mismatch'],403);
  $result=\BookingContext\render_verified_filter($contract,$verified,isset($_REQUEST['query'])?wp_unslash($_REQUEST['query']):[]);
  if(is_wp_error($result))wp_send_json_error(['code'=>$result->get_error_code()],422);
  wp_send_json($result);
 }
 // Backward-compatible token verifies source relations on every request as well.
 if($token!=='' && function_exists('abk_tour_unit_context_verify') && $contract['context_provider']==='tour_stay'){
  $legacy=abk_tour_unit_context_verify($token);
  if(is_wp_error($legacy))wp_send_json_error(['code'=>$denial],403);
  $legacy_unit=isset($_REQUEST['abk_unit_id'])&&is_scalar($_REQUEST['abk_unit_id'])?absint($_REQUEST['abk_unit_id']):0;
  if($legacy_unit && $legacy_unit!==(int)$legacy['unit_id'])wp_send_json_error(['code'=>'context_identity_mismatch'],403);
  $result=abk_verified_jsf_unit_response($legacy['unit_id'],
   isset($_REQUEST['query'])?wp_unslash($_REQUEST['query']):[],$legacy['property_id']);
  if(is_wp_error($result))wp_send_json_error(['code'=>$result->get_error_code()],422);
  wp_send_json($result);
 }
 // Existing standalone legacy path remains subject to its original visibility/nonce policy.
 $unit=isset($_REQUEST['abk_unit_id'])&&is_scalar($_REQUEST['abk_unit_id'])?absint($_REQUEST['abk_unit_id']):0;
 $nonce=isset($_REQUEST['abk_nonce'])&&is_scalar($_REQUEST['abk_nonce'])?
  sanitize_text_field(wp_unslash($_REQUEST['abk_nonce'])):'';
 $map=abk_entity_map();
 $enabled=function_exists('service_visibility_active')?service_visibility_active('properties'):false;
 if($contract['context_provider']==='tour_stay' && !is_wp_error($map) && $unit &&
    get_post_type($unit)===$map['unit_post_type'] && get_post_status($unit)==='publish' &&
    $enabled && wp_verify_nonce($nonce,'abk_unit_rates_'.$unit)){
  $result=abk_verified_jsf_unit_response($unit,isset($_REQUEST['query'])?wp_unslash($_REQUEST['query']):[]);
  if(is_wp_error($result))wp_send_json_error(['code'=>$result->get_error_code()],422);
  wp_send_json($result);
 }
 wp_send_json_error(['code'=>$denial],403);
}
add_action('wp_ajax_jet_smart_filters','abk_block_unscoped_jsf_grid',0);
add_action('wp_ajax_nopriv_jet_smart_filters','abk_block_unscoped_jsf_grid',0);
