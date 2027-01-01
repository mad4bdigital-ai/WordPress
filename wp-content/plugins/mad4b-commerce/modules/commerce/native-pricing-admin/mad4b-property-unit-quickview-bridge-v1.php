<?php
/**
 * Plugin Name: MAD4B Native Property Unit Quick View — source presentation bridge
 * Description: Validates Rate > Property > Unit using existing policies and renders the original JetEngine Unit Listing in a same-origin iframe.
 * Version: 0.1.0 QA
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Property_Unit_Quickview_Bridge_V1',false)){
final class MAD4B_Property_Unit_Quickview_Bridge_V1 {
 const KEY='mad4b_unit_quickview';
 const MAX_RELATIONS=120;
 public static function source():bool {
  $opt=apply_filters('mad4b_unit_qv_bridge_enabled',get_option('mad4b_unit_qv_bridge_enabled',null));
  if($opt!==null)return in_array($opt,[true,1,'1','on','yes'],true);
  $env=function_exists('wp_get_environment_type')?wp_get_environment_type():'production';
  return in_array($env,['staging','development','local'],true);
 }
 public static function numeric($v):int {
  if(!is_scalar($v)||is_bool($v)||!preg_match('/^[1-9][0-9]{0,10}$/D',(string)$v))return 0;
  return absint($v);
 }
 private static function connected(int $property,int $unit):bool {
  global $wpdb;
  $relation=$wpdb->get_var($wpdb->prepare(
   "SELECT child_object_id FROM {$wpdb->prefix}jet_rel_default WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d LIMIT 1",
   223,$property,$unit));
  return (int)$relation===$unit;
 }
 public static function property_in_plan(array $plan,int $property):bool {
  if(!$property)return false;
  if(($plan['mode']??'')==='simple_or'){
   $ids=array_map('absint',(array)($plan['properties']??[]));
   return $ids&&count($ids)<=self::MAX_RELATIONS&&in_array($property,$ids,true);
  }
  foreach((array)($plan['stages']??[]) as $stage){
   if(!is_array($stage))continue;
   $ids=array_map('absint',(array)($stage['properties']??[]));
   if(count($ids)>self::MAX_RELATIONS)return false;
   if(in_array($property,$ids,true))return true;
  }
  return false;
 }
 public static function display_title(int $unit):string {
  $post=get_post($unit);
  if(!$post||$post->post_type!=='units')return '';
  $title=trim(preg_replace('/^QA ONLY\s*·\s*/iu','',(string)$post->post_title));
  if(stripos($title,'cabin')===false&&stripos($title,'suite')===false)
   $title.=' Cabin';
  return wp_strip_all_tags($title);
 }
 /**
  * Render-time correction only. Elementor/JetEngine source listings are
  * unchanged. A Tour query's Elementor fragment must not be mistaken for
  * details of the linked Unit. Values come only from the authorized Unit.
  */
 public static function unit_scoped_fragment(int $unit,string $html,bool $qa):string {
  if(!class_exists('\DOMDocument')||!is_string($html)||$html==='')return '';
  $dom=new \DOMDocument('1.0','UTF-8');
  $prior=libxml_use_internal_errors(true);
  try{
   $loaded=$dom->loadHTML('<?xml encoding="UTF-8"?><div id="mad4b-unit-fragment-root">'
     .$html.'</div>',LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD);
  }finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
  if(!$loaded)return '';
  $xpath=new \DOMXPath($dom);
  $byId=static function(string $id)use($xpath):?\DOMNode {
   $query='//*[contains(concat(" ",normalize-space(@class)," ")," elementor-element-'.$id.' ")]';
   $nodes=$xpath->query($query);
   return $nodes&&$nodes->length?$nodes->item(0):null;
  };
  $setField=static function(string $widgetId,string $value)use($xpath,$byId):void{
   $widget=$byId($widgetId);
   if(!$widget)return;
   $values=$xpath->query('.//*[contains(concat(" ",normalize-space(@class)," ")," jet-listing-dynamic-field__content ")]',$widget);
   if($values&&$values->length)$values->item(0)->textContent=$value;
  };
  $title=self::display_title($unit);
  if($title==='')return '';
  $setField('60139ae',$title);
  $types=['twin_room'=>'Twin Cabin','family_room'=>'Family Suite'];
  $roomType=(string)get_post_meta($unit,'room_type',true);
  $safeType=$types[$roomType]??ucwords(str_replace('_',' ',sanitize_key($roomType)));
  if($safeType!=='')$setField('8f26863',$safeType);
  // Some source detail widgets are removed by Elementor's visibility cache
  // under the host Tour. Display Unit-backed facts in the *same native content
  // container*, not values inherited from Tour's filtered listing grids.
  $detailRoot=$byId('d1ae891');
  $hasNativeSpecs=$byId('29a3de0') instanceof \DOMElement;
  if(!$hasNativeSpecs && $detailRoot instanceof \DOMElement){
   $facts=[
    ['Area','footage_sqft','sq ft'],
    ['Beds','no_beds',''],
    ['Bathrooms','no_bathrooms',''],
    ['Adults','no_adults',''],
    ['Children','no_children',''],
   ];
   $dl=$dom->createElement('dl');
   $dl->setAttribute('class','mad4b-native-unit-specs');
   $n=0;
   foreach($facts as [$label,$metaKey,$suffix]){
    $value=get_post_meta($unit,$metaKey,true);
    if(!is_scalar($value)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',trim((string)$value)))continue;
    if((int)$value===0&&$metaKey!=='no_children')continue;
    $item=$dom->createElement('div');$item->setAttribute('class','mad4b-native-unit-spec');
    $dt=$dom->createElement('dt');$dt->appendChild($dom->createTextNode($label));
    $dd=$dom->createElement('dd');$dd->appendChild($dom->createTextNode(
     trim((string)absint($value).' '.$suffix)));
    $item->appendChild($dt);$item->appendChild($dd);$dl->appendChild($item);$n++;
   }
   if($n>0)$detailRoot->appendChild($dl);
  }
  foreach(['180bd02'=>'footage_sqft','4bf026d'=>'no_beds',
    'a9b26e0'=>'no_bathrooms','dce75fa'=>'no_adults'] as $widget=>$key){
   $n=get_post_meta($unit,$key,true);
   if(is_scalar($n)&&ctype_digit(trim((string)$n))&&(int)$n>0)
    $setField($widget,(string)absint($n));
  }
  // Native Unit's primary image from WordPress Media; never the Tour hero.
  $media=$byId('9286b3b');
  $featured=(int)get_post_thumbnail_id($unit);
  $imgUrl=$featured?wp_get_attachment_image_url($featured,'large'):'';
  if($media instanceof \DOMElement &&$imgUrl){
   $media->setAttribute('style','background-image:none!important');
   $img=$dom->createElement('img');
   foreach(['src'=>esc_url($imgUrl),
     'alt'=>$qa?'Illustrative cabin interior':'Cabin interior',
     'loading'=>'eager','decoding'=>'async',
     'class'=>'mad4b-native-unit-image'] as $key=>$value)
    $img->setAttribute($key,$value);
   $media->appendChild($img);
  }
  // Query 228/231 is not Unit-scoped in this Tour-hosted read-only iframe.
  // Never print Tour amenities or another Property's services as room facts.
  foreach(['dc4107c','2293b41','5a3b11b'] as $nodeId){
   $node=$byId($nodeId);
   if($node&&$node->parentNode)$node->parentNode->removeChild($node);
  }
  // The original source template remains intact in Elementor. Avoid adding
  // any unverified price, supplier name, stock or commercial promise.
  $root=$xpath->query('//*[@id="mad4b-unit-fragment-root"]')->item(0);
  if(!$root)return '';
  $result='';
  foreach($root->childNodes as $child)$result.=$dom->saveHTML($child);
  return str_contains($result,'elementor-37527')&&
    str_contains($result,esc_html($title))?$result:'';
 }
 public static function proof(int $tour,int $rate,int $property,int $unit,bool $qa):bool {
  if(!self::source()||!$tour||!$property||!$unit
   ||get_post_type($tour)!=='tours-and-activities'
   ||get_post_status($tour)!=='publish'
   ||get_post_type($property)!=='properties'
   ||get_post_type($unit)!=='units'
   ||!self::connected($property,$unit))return false;
  $parent=get_post($tour);$prop=get_post($property);$child=get_post($unit);
  if(!$parent||!$prop||!$child||$parent->post_password!=='')return false;
  if($qa){
   // These protected Drafts are exact, noncommercial QA fixtures already
   // rendered on the separately labeled QA page. Never generalize to Drafts.
   return $tour===60439&&$rate===0&&$property===66998
    &&in_array($unit,[66999,67005],true)
    &&$prop->post_status==='draft'&&$child->post_status==='draft'
    &&str_starts_with((string)$prop->post_title,'QA ONLY')
    &&str_starts_with((string)$child->post_title,'QA ONLY')
    &&get_post_meta($unit,'mad4b_preview_fixture_data',true)==='illustrative_only_not_saleable_v1';
  }
  if($prop->post_password!==''||$child->post_password!=='')return false;
  if(!$rate||get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'
   ||(int)get_post_meta($rate,'related_tour_id',true)!==$tour
   ||$prop->post_status!=='publish'||$child->post_status!=='publish'
   ||(string)get_post_meta($unit,'unit_available',true)!=='true'
   ||in_array(strtolower((string)get_post_meta($unit,'stop_sale',true)),['1','yes','true'],true))return false;
  if(!function_exists('BookingExperience\\tour_stay_rate_plan'))return false;
  $plan=BookingExperience\tour_stay_rate_plan($rate);
  if(is_wp_error($plan)||!is_array($plan))return false;
  if(!self::property_in_plan($plan,$property))return false;
  $langParent=apply_filters('wpml_post_language_details',null,$tour);
  $langChild=apply_filters('wpml_post_language_details',null,$unit);
  if(is_array($langParent)&&is_array($langChild)&&
    !empty($langParent['language_code'])&&!empty($langChild['language_code'])&&
    $langParent['language_code']!==$langChild['language_code'])return false;
  return true;
 }
 public static function request():array {
  return [
   self::numeric($_GET['mad4b_parent']??0),
   self::numeric($_GET['mad4b_rate']??0),
   self::numeric($_GET['mad4b_property']??0),
   self::numeric($_GET['mad4b_unit']??0)
  ];
 }
 public static function view():void {
  if(!self::source()||(string)($_GET[self::KEY]??'')!=='1')return;
  [$tour,$rate,$property,$unit]=self::request();
  $qa=(string)($_GET['mad4b_units_preview']??'')==='1';
  if(!is_singular('tours-and-activities')||(int)get_queried_object_id()!==$tour
    ||!self::proof($tour,$rate,$property,$unit,$qa)){
   status_header(403);nocache_headers();
   wp_die(esc_html__('Room preview unavailable for this accommodation.','mad4b'),
    'Room preview unavailable',['response'=>403]);
  }
  if(!function_exists('jet_engine')||!class_exists('\Elementor\Core\Files\CSS\Post')){
   status_header(503);wp_die('Native Unit template unavailable','Preview error',['response'=>503]);
  }
  nocache_headers();header('X-Frame-Options: SAMEORIGIN');
  // Consent remains owned by the enclosing Tour page. This authorized,
  // noncommercial iframe does not re-display a second consent panel.
  // The site's consent gate in wp_head remains active and defaults closed.
  if(class_exists('MAD4B_Consent_Gateway',false))
   remove_action('wp_footer',[MAD4B_Consent_Gateway::class,'foot'],99);
  header('Referrer-Policy: same-origin');
  header("Content-Security-Policy: frame-ancestors 'self'");
  header('X-Robots-Tag: noindex, nofollow, noarchive',true);
  try{
   $frontend=jet_engine()->frontend;
   $previous=$frontend->get_listing_id();
   $old=jet_engine()->listings->data->get_current_object();
   $unitObject=get_post($unit);
   global $post;
   $originalPost=$post;
   // Elementor caches template fragments by document ID, not by the
   // queried Unit. Disable that cache only inside this authorized iframe:
   // a cached Tour fragment must never overwrite an actual Unit title.
   $noElementCache=static fn($value)=>'disable';
   add_filter('pre_option_elementor_element_cache_ttl',$noElementCache,10,1);
   try{
    $post=$unitObject;
    setup_postdata($post);
    jet_engine()->listings->data->set_current_object($unitObject);
    $frontend->set_listing(37527); // original detailed Unit Listing
    $html=$frontend->get_listing_item($unitObject);
   }finally{
    remove_filter('pre_option_elementor_element_cache_ttl',$noElementCache,10);
    $post=$originalPost;
    if($post instanceof \WP_Post)setup_postdata($post);
    if(is_object($old))jet_engine()->listings->data->set_current_object($old);
    $frontend->reset_listing();
    if($previous)$frontend->set_listing($previous);
   }
  }catch(\Throwable $e){
   status_header(503);wp_die('Native Unit details unavailable','Preview error',['response'=>503]);
  }
  $html=is_string($html)?self::unit_scoped_fragment($unit,$html,$qa):'';
  if($html===''||!str_contains($html,'elementor-37527')){
   status_header(503);wp_die('Native Unit details unavailable','Preview error',['response'=>503]);
  }
  wp_enqueue_style('elementor-frontend');
  // A manually composed source-native iframe does not pass through
  // Elementor's theme-builder bootstrap. Register Elementor's actual frontend
  // config rather than inventing an elementorFrontendConfig object.
  $elementorFrontend=\Elementor\Plugin::$instance->frontend;
  if(!has_action('wp_enqueue_scripts',[$elementorFrontend,'enqueue_scripts']))
   add_action('wp_enqueue_scripts',[$elementorFrontend,'enqueue_scripts'],105);
  (new \Elementor\Core\Files\CSS\Post(37527))->enqueue();
  // The frame owns only viewing; selection is requested of the main page and
  // validated by the already-existing Form #6 stay choice where available.
  $label=$qa?'Select for preview':'Select Room';
  $title=self::display_title($unit);
  status_header(200);
  echo '<!doctype html><html lang="'.esc_attr(get_bloginfo('language')).'"><head><meta charset="utf-8">'
   .'<meta name="viewport" content="width=device-width, initial-scale=1"><title>'.esc_html($title).' — Quick View</title>';
  wp_head();
  echo '<style id="mad4b-native-unit-iframe-css">'
   .'body{margin:0!important;background:#fff!important;color:#153c4b!important}'
   .'#wpadminbar,.ast-header-break-point .main-header-bar,header.site-header,footer.site-footer{display:none!important}'
   .'.mad4b-unit-frame-content{max-width:1050px;margin:0 auto;padding:clamp(12px,2vw,24px)}'
   .'.mad4b-unit-frame-kicker{font-size:12px;font-weight:700;color:#b28b4d;margin-bottom:8px}'
   .'.mad4b-unit-frame-content h2{font-family:inherit;font-size:clamp(20px,2.5vw,30px);margin:4px 0 14px;color:#153c4b}'
   .'.mad4b-unit-frame-content .mad4b-qv-root{max-width:100%}'
   .'.mad4b-unit-frame-content .mad4b-qv-hide{display:none!important}'
   .'.mad4b-unit-frame-content .jet-listing-not-found{display:none!important}'
   .'.mad4b-unit-frame-footer{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:22px 0}'
   .'.mad4b-unit-frame-select{border:1px solid #174a55;background:#174a55;border-radius:9px;padding:12px 18px;min-height:44px;color:white;font-size:15px;font-weight:700;cursor:pointer}'
   .'.mad4b-unit-frame-select:focus-visible{outline:3px solid #b48d50;outline-offset:3px}'
   .'.mad4b-unit-frame-status{font-size:13px;color:#624e25}'
   .'.mad4b-unit-frame-qa{padding:9px 0;margin:0 0 16px;border-bottom:1px solid #e6e9eb;font-size:12px;line-height:1.55;color:#5a7077}'
   .'.mad4b-unit-frame-content .mad4b-qv-meta-hide{display:none!important}'
   .'.mad4b-unit-frame-content .mad4b-qv-media{min-width:0!important;overflow:hidden;border-radius:12px}'
   .'.mad4b-unit-frame-content .mad4b-qv-gallery{min-height:240px!important;overflow:hidden;border-radius:11px!important;display:block!important}'
   .'.mad4b-unit-frame-content .mad4b-native-unit-image{display:block;width:100%;height:100%;min-height:240px;max-height:400px;object-fit:cover;border-radius:11px}'
   .'.mad4b-unit-frame-content .mad4b-qv-details{min-width:0;max-width:100%}'
   .'.mad4b-unit-frame-content .mad4b-qv-specs{width:100%;min-width:0}'
   .'.mad4b-unit-frame-content .mad4b-native-unit-specs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:14px 0 0;padding:0}'
   .'.mad4b-unit-frame-content .mad4b-native-unit-spec{padding:12px;border-radius:9px;border:1px solid #e6ebed;background:#f8fbfb;min-width:0}'
   .'.mad4b-unit-frame-content .mad4b-native-unit-spec dt{font-size:12px;color:#5c747b;font-weight:500}'
   .'.mad4b-unit-frame-content .mad4b-native-unit-spec dd{font-size:16px;color:#154a54;font-weight:700;margin:3px 0 0}'
   .'@media(max-width:420px){.mad4b-unit-frame-content .mad4b-native-unit-specs{gap:7px}.mad4b-unit-frame-content .mad4b-native-unit-spec{padding:9px}}'
   .'.mad4b-unit-frame-content .jet-listing-not-found{display:none!important}'
   .'@media(max-width:767px){.mad4b-unit-frame-content .mad4b-qv-root{min-width:0}.mad4b-unit-frame-content{padding:12px}}'
   .(string)apply_filters('mad4b_unit_qv_frame_extra_css',(string)get_option('mad4b_unit_qv_frame_extra_css_v1','')).'</style></head><body class="mad4b-native-unit-quickview-frame">'
   .'<main class="mad4b-unit-frame-content"><div class="mad4b-unit-frame-kicker">'
   .esc_html($qa?'Cabin layout preview':'Room & cabin details').'</div>'
   .'<h2>'.esc_html($title).'</h2>';
  if($qa)echo '<p class="mad4b-unit-frame-qa">Illustrative cabin configuration and reference photography. Actual vessel, cabin category, features, pricing and availability require supplier confirmation.</p>';
  echo $html;
  echo '<div class="mad4b-unit-frame-footer"><button type="button" class="mad4b-unit-frame-select"'
   .' id="mad4b-unit-frame-select">'.esc_html($label).'</button>'
   .'<output class="mad4b-unit-frame-status" id="mad4b-unit-frame-status" aria-live="polite"></output></div>'
   .'</main>';
  // Only known IDs are emitted as JSON; no data from request enters raw JS.
  $config=wp_json_encode(['tourId'=>$tour,'rateId'=>$rate,'propertyId'=>$property,
   'unitId'=>$unit,'qaOnly'=>$qa],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
  echo '<script>(function(){"use strict";const c='.$config.';'
   .'const select=document.getElementById("mad4b-unit-frame-select"),status=document.getElementById("mad4b-unit-frame-status");'
   .'select?.addEventListener("click",()=>{status.textContent="Checking the selected accommodation…";'
   .'window.parent.postMessage({type:"mad4b-unit-preview-select-request",tourId:c.tourId,rateId:c.rateId,propertyId:c.propertyId,unitId:c.unitId},location.origin);});'
   .'window.addEventListener("message",e=>{if(e.origin!==location.origin||e.source!==window.parent||e.data?.type!=="mad4b-unit-preview-select-result"'
   .'||Number(e.data.unitId)!==c.unitId)return;'
   .'status.textContent=e.data.ok?(c.qaOnly?"Example selected for preview only · not added to booking":"Selection registered for review")'
   .':String(e.data.message||"Choose the Tour Rate and hotel before selecting a room");});'
   .'})()</script>';
  wp_footer();
  echo '</body></html>';
  exit;
 }
 public static function json_view():void {
  if(!self::source()||(string)($_GET['mad4b_unit_qv_json']??'')!=='1')return;
  [$tour,$rate,$property,$unit]=self::request();
  $qa=(string)($_GET['mad4b_units_preview']??'')==='1';
  if(!is_singular('tours-and-activities')||(int)get_queried_object_id()!==$tour
    ||!self::proof($tour,$rate,$property,$unit,$qa)){
   status_header(403);nocache_headers();
   wp_send_json_error(['message'=>'Room preview unavailable for this accommodation.'],403);
  }
  nocache_headers();
  $collect_ids=static function(int $post_id,array $keys):array {
   $ids=[];
   $thumb=(int)get_post_thumbnail_id($post_id);
   if($thumb>0)$ids[]=$thumb;
   foreach($keys as $k){
    $raw=get_post_meta($post_id,$k,true);
    if(is_array($raw)){
     foreach($raw as $item){
      if(is_array($item)&&isset($item['id']))$ids[]=(int)$item['id'];
      elseif(is_numeric($item))$ids[]=(int)$item;
     }
    }elseif(is_string($raw)&&$raw!==''){
     foreach(explode(',',$raw) as $part){
      $part=trim($part);
      if(ctype_digit($part))$ids[]=(int)$part;
     }
    }elseif(is_numeric($raw)){
     $ids[]=(int)$raw;
    }
   }
   return array_values(array_unique(array_filter($ids)));
  };
  $filter_urls=static function(array $ids):array {
   $urls=[];
   foreach($ids as $aid){
    $url=wp_get_attachment_image_url($aid,'large')?:wp_get_attachment_url($aid);
    if(!$url)continue;
    $meta=wp_get_attachment_metadata($aid);
    $w=(int)($meta['width']??0);
    $base=strtolower(basename((string)parse_url($url,PHP_URL_PATH)));
    if(($w>0&&$w<300)||preg_match('/(^|[_-])(logo|star\d*|icon|badge)([_.-]|$)/',$base))continue;
    if(!in_array($url,$urls,true))$urls[]=$url;
   }
   return $urls;
  };
  $gallery=$filter_urls($collect_ids($unit,['unit_gellery','gallery','room_gallery','unit_gallery']));
  $isFallback=false;
  if(empty($gallery)){
   $gallery=$filter_urls($collect_ids($property,['property_gallery','gallery']));
   $isFallback=!empty($gallery);
  }
  $types=['twin_room'=>'Twin Cabin','family_room'=>'Family Suite'];
  $rawType=trim((string)get_post_meta($unit,'room_type',true));
  $roomType=$rawType!==''?($types[$rawType]??ucwords(str_replace('_',' ',sanitize_key($rawType)))):'';
  $specs=[];
  foreach([['sq ft','footage_sqft'],['Beds','no_beds'],['Baths','no_bathrooms'],['Adults','no_adults'],['Children','no_children']] as [$label,$key]){
   $val=get_post_meta($unit,$key,true);
   if(!is_scalar($val)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',trim((string)$val)))continue;
   if((int)$val===0&&$key!=='no_children')continue;
   $specs[]=$label==='sq ft'?(absint($val).' '.$label):(absint($val).' '.$label);
  }
  $amenities=[];
  $terms=wp_get_object_terms($unit,'amenities',['fields'=>'names']);
  if(!is_wp_error($terms)&&is_array($terms)){
   $amenities=array_values(array_unique(array_filter(array_map('trim',$terms))));
  }
  $boardType='';
  $pru=get_post_meta($property,'property_room_units',true);
  $pruArr=is_string($pru)?json_decode($pru,true):(is_array($pru)?$pru:[]);
  if(is_array($pruArr)){
   foreach($pruArr as $row){
    if(is_array($row)&&(int)($row['unit_id']??0)===$unit&&!empty($row['board_type'])){
     $boardType=sanitize_text_field((string)$row['board_type']);
     break;
    }
   }
  }
  wp_send_json_success([
   'tourId'=>$tour,
   'rateId'=>$rate,
   'propertyId'=>$property,
   'unitId'=>$unit,
   'title'=>self::display_title($unit),
   'propertyTitle'=>wp_strip_all_tags(get_the_title($property)),
   'roomType'=>$roomType,
   'boardType'=>$boardType,
   'gallery'=>$gallery,
   'isPropertyFallback'=>$isFallback,
   'specs'=>$specs,
   'amenities'=>$amenities,
   'qaOnly'=>$qa,
  ],200);
 }
 public static function enqueue():void {
  if(!self::source()||!is_singular('tours-and-activities')||
    (string)($_GET[self::KEY]??'')==='1')return;
  $qp_dir=WP_PLUGIN_DIR.'/mad4b-platform/modules/infra/migrated-mu/mad4b-extra-quick-preview';$css_l=$qp_dir.'/quick-preview.css';$css=is_readable($css_l)?$css_l:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-extra-quick-preview/quick-preview.css');$css_u=is_readable($css_l)?plugins_url('mad4b-extra-quick-preview/quick-preview.css',WP_PLUGIN_DIR.'/mad4b-platform/modules/infra/migrated-mu/mad4b-extra-quick-preview-v1.php'):content_url('mu-plugins/mad4b-extra-quick-preview/quick-preview.css');if(is_readable($css))wp_enqueue_style('mad4b-extra-quick-preview',$css_u,[],(string)filemtime($css));
  // Reuse the existing Extra/Transport Quick View dialog controller; do not
  // replace its transport/extra handlers or duplicate their modal implementation.
  $qp_js=WP_PLUGIN_DIR.'/mad4b-platform/modules/infra/migrated-mu/mad4b-extra-quick-preview/quick-preview.js';$act_l=__DIR__.'/mad4b-property-units-preview-assets/native-unit-actions.js';$controller=is_readable($qp_js)?$qp_js:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-extra-quick-preview/quick-preview.js');$actions=is_readable($act_l)?$act_l:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-property-units-preview-assets/native-unit-actions.js');$ctrl_u=is_readable($qp_js)?plugins_url('mad4b-extra-quick-preview/quick-preview.js',WP_PLUGIN_DIR.'/mad4b-platform/modules/infra/migrated-mu/mad4b-extra-quick-preview-v1.php'):content_url('mu-plugins/mad4b-extra-quick-preview/quick-preview.js');if(is_readable($controller)&&is_readable($actions)){wp_enqueue_script('mad4b-extra-quick-preview',$ctrl_u,
    [],(string)filemtime($controller),true);
   $act_u=is_readable($act_l)?plugins_url('mad4b-property-units-preview-assets/native-unit-actions.js',__FILE__):content_url('mu-plugins/mad4b-property-units-preview-assets/native-unit-actions.js');
   wp_enqueue_script('mad4b-property-unit-native-actions',
    $act_u,
    ['mad4b-extra-quick-preview'],(string)filemtime($actions),true);
   wp_add_inline_script('mad4b-property-unit-native-actions',
    'window.MAD4BNativeUnitChoiceConfigV1=Object.freeze('.wp_json_encode([
     'tourId'=>(int)get_queried_object_id(),'sourceOnly'=>true,
     'catalogPolicy'=>'Form6 stay-options only; no standalone unit payment'
    ],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).');','before');
  }
 }
}}
add_action('template_redirect',[MAD4B_Property_Unit_Quickview_Bridge_V1::class,'view'],2);
add_action('template_redirect',[MAD4B_Property_Unit_Quickview_Bridge_V1::class,'json_view'],1);
add_action('wp_enqueue_scripts',[MAD4B_Property_Unit_Quickview_Bridge_V1::class,'enqueue'],115);
