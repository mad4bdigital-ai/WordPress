<?php
/** Read-only context inspection, Local Lab. Does not grant booking authority. */
defined('ABSPATH') || exit;

// The authored provider names are the semantic contract, not database IDs.
if (!class_exists('Shared_Tour_Rate_Presentation_Binding_v1',false)) {
final class Shared_Tour_Rate_Presentation_Binding_v1 {
 private const PROVIDERS=['tour_rates'=>'grid','tour_rates_accordion'=>'accordion'];
 private static function positive_id($v):int {
  return (is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]*$/D',(string)$v)&&(string)(int)$v===(string)$v?(int)$v:0;
 }
 public static function template(int $id):?array {
  if(get_post_type($id)!=='elementor_library'||get_post_status($id)!=='publish')return null;
  $tree=json_decode((string)get_post_meta($id,'_elementor_data',true),true);
  if(!is_array($tree))return null;
  $found=[];$containers=[];
  $walk=static function(array $nodes,?string $parent=null)use(&$walk,&$found,&$containers):void {
   foreach($nodes as $n){
    if(!is_array($n))continue;
    $s=$n['settings']??[];$nid=$n['id']??null;
    $container=($n['elType']??'')==='container'&&is_string($nid)&&$nid!==''?$nid:null;
    if($container!==null)$containers[$container]=($containers[$container]??0)+1;
    $provider=$s['_element_id']??'';
    if(($n['widgetType']??'')==='jet-listing-grid'&&is_string($provider)&&isset(self::PROVIDERS[$provider]))
     $found[]=['provider'=>$provider,'parent'=>$parent,'listing'=>self::positive_id($s['lisitng_id']??null),'query'=>self::positive_id($s['custom_query_id']??null),'custom'=>($s['custom_query']??'')==='yes'];
    if(is_array($n['elements']??null))$walk($n['elements'],$container);
   }
  };
  $walk($tree);
  if(count($found)!==2||$found[0]['provider']===$found[1]['provider']||!$found[0]['parent']||$found[0]['parent']!==$found[1]['parent']||($containers[$found[0]['parent']]??0)!==1)return null;
  if(!class_exists('Shared_Product_Presentation_Compatibility_v1'))return null;
  $bindings=[];
  foreach($found as $r){
   if(!$r['custom']||!$r['listing']||!$r['query']||get_post_status($r['listing'])!=='publish')return null;
   $mode=self::PROVIDERS[$r['provider']];
   $binding=Shared_Product_Presentation_Compatibility_v1::validate_binding(['slot'=>'tour.rate_list','mode'=>$mode,'template_id'=>$id,'listing_id'=>$r['listing'],'query_id'=>$r['query'],'provider_id'=>$r['provider']]);
   if(empty($binding['ok']))return null;
   $bindings[$mode]=$binding;
  }
  return ['template_id'=>$id,'container_id'=>$found[0]['parent'],'bindings'=>$bindings];
 }
 public static function for_tour(int $tour,string $mode):?array {
  $language=apply_filters('wpml_post_language_details',null,$tour);
  $locale=is_array($language)?($language['language_code']??''):'';
  return self::for_language((string)$locale,$mode);
 }
 // Only public GET rendering after WordPress has resolved the request may reuse
 // discovery. No persistent cache, admin/AJAX/REST/write-context reuse, or
 // price/eligibility caching. Keep site and both language contexts isolated.
 private static function render_memo_key(string $locale):?string {
  if(($_SERVER['REQUEST_METHOD']??'')!=='GET'||is_admin()||wp_doing_ajax()
     ||(defined('REST_REQUEST')&&REST_REQUEST)||!did_action('wp')||is_user_logged_in()
     ||is_preview()||is_customize_preview())return null;
  return serialize([get_current_blog_id(),$locale,(string)apply_filters('wpml_current_language',null)]);
 }
 public static function for_language(string $locale,string $mode):?array {
  if(!in_array($mode,['grid','accordion'],true))return null;
  static $memo=[];
  $key=self::render_memo_key($locale);
  if($key!==null&&array_key_exists($key,$memo))return $memo[$key][$mode];
  $ids=get_posts(['post_type'=>'elementor_library','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true,'meta_query'=>[['key'=>'_elementor_data','value'=>'tour_rates_accordion','compare'=>'LIKE']]]);
  $matches=['grid'=>[],'accordion'=>[]];
  foreach(array_unique(array_map('intval',$ids)) as $id){
   $lang=apply_filters('wpml_post_language_details',null,$id);
   if($locale!==''&&(!is_array($lang)||($lang['language_code']??'')!==$locale))continue;
   $binding=self::template($id);
   foreach(['grid','accordion'] as $view){
    if($binding!==null&&isset($binding['bindings'][$view]))$matches[$view][]=$binding['bindings'][$view];
   }
  }
  $resolved=[];
  foreach($matches as $view=>$rows)$resolved[$view]=count($rows)===1?$rows[0]:null;
  if($key!==null)$memo[$key]=$resolved;
  return $resolved[$mode];
 }
 public static function matches_listing_query($query,string $locale):bool {
  if(!is_object($query)||($query->query_id??'')!=='tour_rates'||($query->query_type??'')!=='posts')return false;
  $id=self::positive_id($query->id??null);
  if(!$id)return false;
  foreach(['grid','accordion'] as $mode){
   $binding=self::for_language($locale,$mode);
   if($binding&&$binding['query_id']===$id)return true;
  }
  return false;
 }
}
}

if (function_exists('wp_get_environment_type') && (defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED)
 && defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED) {
final class Shared_Product_Presentation_Context_v1 {
 public static function inspect(int $id): array {
  if (!class_exists('Shared_Product_Presentation_Compatibility_v1'))
   return ['ok'=>false,'code'=>'UNAVAILABLE'];
  $context=Shared_Product_Presentation_Compatibility_v1::context_for_tour($id);
  if (empty($context['ok'])) return $context;
  $rate_view=class_exists('MAD4B_Tour_Rate_View_Inheritance_V1')
   ? MAD4B_Tour_Rate_View_Inheritance_V1::resolve($id) : [];
  $mode=in_array(($rate_view['style']??''),['accordion','grid'],true)
   ? $rate_view['style'] : (get_post_meta($id,'tour_rates_display_style',true)==='Accordion'?'accordion':'grid');
  $binding=Shared_Tour_Rate_Presentation_Binding_v1::for_tour($id,$mode);
  if(empty($binding['ok']))return ['ok'=>false,'code'=>'BINDING_UNAVAILABLE'];
  return $context+['mode'=>$mode,'binding'=>$binding,
   'can_mutate'=>false,'authorization'=>'not_evaluated'];
 }
 public static function resolve_referer(int $tour_id,string $referer,string $request_host):array {
  $context=self::inspect($tour_id);
  if(empty($context['ok']))return $context;
  $parts=wp_parse_url($referer);
  if(!is_array($parts)||!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)
   ||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))
   return ['ok'=>false,'code'=>'INVALID_REFERER'];
  $host=wp_parse_url('http://'.$request_host);
  if(!is_array($host)||empty($host['host'])
   ||strtolower((string)$parts['host'])!==strtolower((string)$host['host'])
   ||(int)($parts['port']??0)!==(int)($host['port']??0))
   return ['ok'=>false,'code'=>'CROSS_ORIGIN_REFERER'];
  $base=wp_parse_url(home_url('/'));
  if(!is_array($base)||empty($base['host']))return ['ok'=>false,'code'=>'HOME_URL_UNAVAILABLE'];
  // Normalize a same-origin Dev Tunnel route only for WordPress permalink
  // resolution. Never use the rewritten value as a redirect or HTTP URL.
  $normal=(string)($base['scheme']??'http').'://'.$base['host']
   .(isset($base['port'])?':'.$base['port']:'')
   .(string)($parts['path']??'/')
   .(isset($parts['query'])?'?'.$parts['query']:'');
  if((int)url_to_postid($normal)!==$tour_id)
   return ['ok'=>false,'code'=>'CROSS_TOUR_REFERER'];
  $params=[];
  if(isset($parts['query']))parse_str((string)$parts['query'],$params);
  $currency=isset($params['wcmlc'])&&is_scalar($params['wcmlc'])
   ?strtoupper((string)$params['wcmlc']):'';
  if($currency!==''&&!preg_match('/^[A-Z]{3}$/D',$currency))
   return ['ok'=>false,'code'=>'INVALID_CURRENCY_HINT'];
  return ['ok'=>true,'code'=>'REFERER_TOUR_VERIFIED','tour_id'=>$tour_id,
   'provider_id'=>$context['binding']['provider_id'],'mode'=>$context['mode'],
   'listing_id'=>$context['binding']['listing_id'],
   'query_id'=>$context['binding']['query_id'],
   'requested_currency'=>$currency,'currency_is_rate_filter'=>false,
   'signed_request_validated'=>false,'booking_authorized'=>false];
 }
 public static function translated_term(int $id,string $taxonomy,string $language):array {
  if($id<=0||!in_array($taxonomy,['season','package_levels'],true))
   return ['ok'=>false,'code'=>'INVALID_TERM'];
  $langs=(array)apply_filters('wpml_active_languages',null);
  if(!isset($langs[$language]))return ['ok'=>false,'code'=>'UNSUPPORTED_LANGUAGE'];
  if(!term_exists($id,$taxonomy))return ['ok'=>false,'code'=>'UNKNOWN_TERM'];
  $mapped=apply_filters('wpml_object_id',$id,$taxonomy,false,$language);
  if(!$mapped||!term_exists((int)$mapped,$taxonomy))
   return ['ok'=>false,'code'=>'TRANSLATION_MISSING'];
  return ['ok'=>true,'term_id'=>(int)$mapped,'taxonomy'=>$taxonomy,
   'language'=>$language,'source_id'=>$id];
 }
}
}

// REV81: Native Elementor Tour pricing scenario (projection, never writes template).
if (!function_exists('shared_tour_presentation_scenario_v2')) {
function shared_tour_presentation_scenario_v2(int $tour):array {
 if(get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')
  return ['scenario'=>'invalid','source'=>'unavailable'];
 $quote=function_exists('shared_lab_tour_price_resolve')?shared_lab_tour_price_resolve($tour):
  ((class_exists('Travel_Tour_Rate_Display')||class_exists('ETG_Tour_Rate_Display'))?(class_exists('Travel_Tour_Rate_Display',false)?Travel_Tour_Rate_Display::class:ETG_Tour_Rate_Display::class)::resolve($tour):
  new WP_Error('retail_source_unavailable'));
 $source=is_wp_error($quote)?'unavailable':(($quote['status']??'available')==='unavailable'?'unavailable':($quote['source']??'unavailable'));
 $scenario=in_array($source,['simple','dynamic_cost_mapping'],true)?'direct':($source==='tour-rates'?'rates':'inquiry');
 $entry=class_exists('Shared_Tour_Pricing_Entry_v1')
  ?Shared_Tour_Pricing_Entry_v1::chosen($tour):[];
 if(($entry['resolved']??'')==='inquiry')$scenario='inquiry';
 return ['scenario'=>$scenario,'source'=>$source,
  'reason'=>is_wp_error($quote)?$quote->get_error_code():'validated_source',
  'entry_mode'=>$entry['resolved']??'auto','checkout_ready'=>false];
}
}
add_filter('jet-engine/options-pages/raw-fields',static function($fields,$page){
 if(($page->slug??'')!=='service-activation')return $fields;
 $fields[]=['name'=>'shared_tour_presentation_mode','title'=>'Tour Pricing Presentation Context',
   'type'=>'select','object_type'=>'field','options_source'=>'manual',
   'options'=>[
    ['key'=>'adaptive','value'=>'Adaptive — native Elementor/JetEngine display'],
    ['key'=>'native','value'=>'Original authored Elementor template unchanged']]];
 return $fields;
},40,2);
add_filter('elementor/frontend/builder_content_data',static function($nodes,$template_id){
 if(!is_array($nodes)||is_admin())return $nodes;
 $tour_post=function_exists('shared_presentation_primary_tour_post_v1') ? shared_presentation_primary_tour_post_v1() : null;
 if(!($tour_post instanceof WP_Post))return $nodes;
 if(class_exists('Elementor\Plugin')&&\Elementor\Plugin::$instance->preview->is_preview_mode())
  return $nodes;
 $options=get_option('service-activation',[]);
 if(is_array($options)&&($options['shared_tour_presentation_mode']??'adaptive')==='native')
  return $nodes;
 $binding=Shared_Tour_Rate_Presentation_Binding_v1::template((int)$template_id);
 if($binding===null)return $nodes;
 $context=shared_tour_presentation_scenario_v2((int)$tour_post->ID);
 if(!in_array($context['scenario'],['direct','inquiry','rates'],true))return $nodes;
 $count=0;
 $verify=static function($items)use(&$verify,&$count,$binding){
  foreach($items as $n){
   if(!is_array($n))continue;
   if(($n['id']??'')===$binding['container_id']&&($n['elType']??'')==='container')$count++;
   if(is_array($n['elements']??null))$verify($n['elements']);
  }
 };
 $verify($nodes);
 if($count!==1)return $nodes;
 $walk=static function($items)use(&$walk,$context,$binding){
  foreach($items as &$node){
   if(!is_array($node))continue;
   if(($node['id']??'')===$binding['container_id']&&($node['elType']??'')==='container'){
    if($context['scenario']==='rates'){
     $node['elements'][]=['id'=>'b76ef28','elType'=>'widget',
      'widgetType'=>'shortcode',
      'settings'=>['shortcode'=>'[shared_tour_included_bundle_label]'],
      'elements'=>[]];
    }else{
     $shortcode=$context['scenario']==='direct'
       ?'[etg_dynamic_tour_price]':'[shared_tour_inquiry_price]';
     $node['elements']=[['id'=>'a18fb39','elType'=>'widget','widgetType'=>'shortcode',
       'settings'=>['shortcode'=>$shortcode],'elements'=>[]]];
    }
   }elseif(isset($node['elements'])&&is_array($node['elements']))
    $node['elements']=$walk($node['elements']);
  }
  unset($node);
  return $items;
 };
 return $walk($nodes);
},185,2);
// Apply the same pricing scenario to the original Tour Content section (24784),
 // not just to the nested Rates template (48317). Do not alter saved Elementor data.
add_filter('do_shortcode_tag',static function($output,$tag){
 if($tag!=='etg_dynamic_tour_price'||is_admin())return $output;
 $tour_post=function_exists('shared_presentation_primary_tour_post_v1') ? shared_presentation_primary_tour_post_v1() : null;
 if(!($tour_post instanceof WP_Post))return $output;
 $tour=(int)$tour_post->ID;
 if(!$tour)return $output;
 $context=shared_tour_presentation_scenario_v2($tour);
 if(($context['scenario']??'')==='inquiry' || (trim((string)$output)==='' && get_post_status($tour)==='publish'))
  return '<p class="tour-price-inquiry">'.esc_html__('Price on request','woocommerce').'</p>';
 return $output;
},25,2);

add_shortcode('shared_tour_inquiry_price',static function(){
 return '<p class="tour-price-inquiry">'.esc_html__('Price on request','woocommerce').'</p>';
});
add_shortcode('shared_tour_included_bundle_label',static function(){
 $tour_post=function_exists('shared_presentation_primary_tour_post_v1')?shared_presentation_primary_tour_post_v1():null;
 if(!($tour_post instanceof WP_Post)||$tour_post->post_type!=='tours-and-activities'||$tour_post->post_status!=='publish')return '';
 $tour=(int)$tour_post->ID;
 if(!function_exists('BookingExperience\tour_stay_rate_plan')
    ||!function_exists('shared_lab_tour_price_resolve')
    ||!function_exists('shared_product_eligible_tour_rate_ids'))return '';
 $quote=shared_lab_tour_price_resolve($tour);
 if(is_wp_error($quote)||($quote['status']??'')!=='available'
    ||($quote['source']??'')!=='tour-rates'||($quote['period']??'')!=='current')return '';
 if((shared_tour_presentation_scenario_v2($tour)['scenario']??'')!=='rates')return '';
 $parent=$tour;
 if(class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false))
  $parent=(int)(MAD4B_Tour_Rate_Language_Policy_V1::resolve_context($tour)['query_tour_id']??0);
 if($parent<1)return '';
 $related=array_values(array_unique(array_map('intval',shared_product_eligible_tour_rate_ids($parent))));
 $best=(int)($quote['best']['rate_id']??0);
 if(!$best||!in_array($best,$related,true))return '';
 // Keep the conservative single commercial family rule. Never infer
 // page-wide inclusions from the cheapest alternative or an upcoming price.
 $groups=[];
 foreach($related as $rid){
  if($rid<1||get_post_type($rid)!=='tour-rates'||get_post_status($rid)!=='publish'
     ||(int)get_post_meta($rid,'related_tour_id',true)!==$parent
     ||in_array(strtolower((string)get_post_meta($rid,'stop_sale',true)),['1','yes','true'],true))return '';
  $trid=apply_filters('wpml_element_trid',null,$rid,'post_tour-rates');
  $groups[(string)($trid?:$rid)]=true;
 }
 if(count($groups)!==1)return '';
 $states=[];
 foreach($related as $id){
  $plan=BookingExperience\tour_stay_rate_plan($id);
  $hotel=false;$transport=false;
  if(is_array($plan)){
   $hotel=($plan['mode']??'')==='simple_or'
     ?($plan['price_policy']??'')==='included'&&!empty($plan['properties']):false;
   foreach($plan['stages']??[] as $stage)
    if(($stage['price_policy']??'')==='included')$hotel=true;
  }
  $policies=get_post_meta($id,'_booking_experience_internal_transport_policies_v1',true);
  if(is_array($policies)&&in_array('included',$policies,true))$transport=true;
  $states[]=[$hotel,$transport];
 }
 if(!$states)return '';
 // Do not promise an inclusion unless every surviving Rate confirms it.
 $hotel=!in_array(false,array_column($states,0),true);
 $transfer=!in_array(false,array_column($states,1),true);
 if(!$hotel&&!$transfer)return '';
 $labels=[];
 if($hotel)$labels[]=esc_html__('Accommodation included','woocommerce');
 if($transfer)$labels[]=esc_html__('Transfers included','woocommerce');
 return '<p class="tour-included-services">'.implode(' · ',$labels).
  ' <small>'.esc_html__('Availability subject to confirmation','woocommerce').'</small></p>';
});
