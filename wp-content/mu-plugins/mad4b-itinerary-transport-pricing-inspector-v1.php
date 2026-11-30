<?php
/**
 * Plugin Name: MAD4B Itinerary Transportation — Tour/Tier Pricing Inspector
 * Description: Read-only tour-level itinerary transport coverage and draft route candidates inside native Dynamic Pricing Controls and Tour Rate Generator.
 * Version: 1.3.1
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Itinerary_Transport_Audit_UI_V1',false)){
final class MAD4B_Itinerary_Transport_Audit_UI_V1{
 const CONTRACT='mad4b.itinerary-transport-pricing-inspection.v1';
 const AJAX='mad4b_itinerary_transport_pricing_inspect_v1';
 const HANDLE='mad4b-itinerary-transport-pricing-inspector-v1';
 const SCRIPT='mad4b-itinerary-transport-pricing-inspector-v1.js';
 private static function permitted():bool {
  return is_user_logged_in()&&
   class_exists('MAD4B_Transport_Self_Pricing_Controls_V1',false)&&
   MAD4B_Transport_Self_Pricing_Controls_V1::permitted()&&
   (current_user_can('edit_posts')||current_user_can('manage_woocommerce'));
 }
 private static function lang():string{
  $lang=substr((string)get_user_locale(),0,2);
  return in_array($lang,['ar','en','es','fr','it','de'],true)?$lang:'en';
 }
 private static function modeHint(string $title):array {
  $text=html_entity_decode(wp_strip_all_tags($title),ENT_QUOTES|ENT_HTML5,'UTF-8');
  if(mb_strlen($text)>240)$text=mb_substr($text,0,240);
  $patterns=[
   'train'=>'~\b(train|sleeper|rail|tren|ferrocarril|zug|bahn|treno|treno notte|قطار|القطار)\b~iu',
   'flight'=>'~\b(flight|fly|flying|airport flight|vuelo|volo|flug|fliegen|vol aérien|طيران|الطيران|رحلة جوية)\b~iu',
   'boat'=>'~\b(sailing|sail|cruise|riverboat|felucca|crucero|croisi[eè]re|kreuzfahrt|navigazione|كروز|إبحار|باخرة)\b~iu',
   'road'=>'~\b(transfer|drive|driving|road|car ride|traslado|transfert|transferencia|autofahrt|fahrt|trasferimento|انتقال|نقل بري|بسيارة)\b~iu'
  ];
  $hits=[];foreach($patterns as $mode=>$pattern)if(preg_match($pattern,$text))$hits[]=$mode;
  return ['suggested_mode'=>count($hits)>1?'mixed':($hits[0]??null),
   'observed_mode_terms'=>$hits,'evidence'=>'day_title_only',
   'verified_route'=>false,'automatic_assignment'=>false,
   'editable_need_only'=>true];
 }
 private static function listTours():array{
  $ids=get_posts(['post_type'=>'tours-and-activities','post_status'=>['publish','draft','pending'],
    'fields'=>'ids','posts_per_page'=>1000,'no_found_rows'=>true,
    'suppress_filters'=>true,'orderby'=>'title','order'=>'ASC']);
  $rows=[];
  foreach($ids as $id){
   $id=(int)$id;if(!current_user_can('edit_post',$id))continue;
   $raw=get_post_meta($id,'itinerary_item',true);
   $lang=apply_filters('wpml_post_language_details',null,$id);
   $tierSlugs=[];
   $lev=wp_get_post_terms($id,'package_levels',['fields'=>'ids']);
   if(!is_wp_error($lev))foreach($lev as $tid){
    if(class_exists('MAD4B_Package_Transport_Needs_V2',false))$tierSlugs[]=MAD4B_Package_Transport_Needs_V2::tierSlug((int)$tid);
   }
   $programList=[];
   if((string)get_post_meta($id,'tour_mode',true)==='cruise_tour'){
    $prog=wp_get_post_terms($id,'programs',['fields'=>'ids']);
    if(is_wp_error($prog))$prog=[];
    $extra=get_post_meta($id,'related_program_terms',true);
    if(is_array($extra))foreach($extra as $tid)if(is_numeric($tid))$prog[]=absint($tid);
    foreach(array_unique($prog) as $tid){
     $term=get_term((int)$tid,'programs');
     if($term instanceof WP_Term && current_user_can('edit_term',$term->term_id))
      $programList[]=['id'=>(int)$term->term_id,'name'=>$term->name];
    }
   }
   $rows[]=['id'=>$id,
    'name'=>mb_substr(html_entity_decode(wp_strip_all_tags((string)get_the_title($id)),ENT_QUOTES,'UTF-8'),0,120),
    'status'=>get_post_status($id),
    'language'=>is_array($lang)?(string)($lang['language_code']??'unknown'):'unknown',
    'itinerary_rows'=>is_array($raw)?count($raw):0,
    'tier_slugs'=>array_values(array_unique($tierSlugs)),
    'programs'=>$programList];
  }
  return $rows;
 }
 private static function tiers():array{
  $terms=get_terms(['taxonomy'=>'package_levels','hide_empty'=>false,'number'=>100]);
  $list=[];
  if(!is_wp_error($terms))foreach($terms as $t){
   $slug=class_exists('MAD4B_Package_Transport_Needs_V2',false)?
       MAD4B_Package_Transport_Needs_V2::tierSlug((int)$t->term_id):$t->slug;
   if(in_array($slug,['silver-package','gold-package','platinum-package','diamond-package'],true))
    $list[]=['id'=>(int)$t->term_id,'name'=>$t->name,'slug'=>$slug];
  }
  usort($list,static function($a,$b){
   $order=['silver-package'=>0,'gold-package'=>1,'platinum-package'=>2,'diamond-package'=>3];
   return ($order[$a['slug']]??9)<=>($order[$b['slug']]??9);
  });
  return $list;
 }
 private static function countStatus(array $rows):array{
  $stats=['total'=>0,'required'=>0,'optional'=>0,'none'=>0,'review'=>0,
          'route_complete'=>0,'confirmed_draft_candidates'=>0,'modes'=>[]];
  foreach($rows as $row){
   if(!is_array($row))continue;
   $stats['total']++;
   $need=(string)($row['mad4b_transport_need_v1']??'review');
   if(!in_array($need,['required','optional','none','review'],true))$need='review';
   $stats[$need]++;
   $mode=(string)($row['mad4b_transport_mode_v1']??'auto');
   $stats['modes'][$mode]=($stats['modes'][$mode]??0)+1;
   if(absint($row['mad4b_transport_from_term_v1']??0)&&
      absint($row['mad4b_transport_to_term_v1']??0))$stats['route_complete']++;
  }
  return $stats;
 }
 public static function inspect(int $tour,int $tier=0,int $program=0):array{
  $base=['contract'=>self::CONTRACT,'tour_id'=>$tour,'tier_id'=>$tier,
   'program_id'=>$program,'read_only'=>true,'rate_saved'=>false,
   'source_post_assigned'=>false,'checkout_authorized'=>false,
   'source_price_changed'=>false,'available_bookings_confirmed'=>false];
  if(!self::permitted()||!current_user_can('edit_post',$tour)||
     get_post_type($tour)!=='tours-and-activities')
    return $base+['status'=>'not_authorized_or_tour_invalid'];
  $term=null;
  if($tier>0){
   $term=get_term($tier,'package_levels');
   if(!($term instanceof WP_Term))
    return $base+['status'=>'selected_package_term_invalid'];
  }
  if($program){
   $p=get_term($program,'programs');
   if(!($p instanceof WP_Term)||!current_user_can('edit_term',$program))
    return $base+['status'=>'program_invalid_or_denied'];
  }
  $source=class_exists('MAD4B_Guide_Service_Composition_V1',false)?
    MAD4B_Guide_Service_Composition_V1::source($tour,$program):
    new WP_Error('itinerary_source_unavailable');
  if(is_wp_error($source))
    return $base+['status'=>$source->get_error_code(),
     'source_status'=>'itinerary_not_certifiable','days'=>[]];
  $sourceId=(int)$source['source_id'];
  if(!current_user_can($source['source_kind']==='term'?'edit_term':'edit_post',$sourceId))
   return $base+['status'=>'canonical_itinerary_source_denied','days'=>[]];
  $raw=$source['source_kind']==='term'
    ?get_term_meta($sourceId,'program_itinerary',true)
    :get_post_meta($sourceId,'itinerary_item',true);
  if(!is_array($raw))return $base+['status'=>'itinerary_not_array','days'=>[]];
  $result=class_exists('MAD4B_Package_Transport_Needs_V2',false) && $tier>0 ?
    MAD4B_Package_Transport_Needs_V2::inspect($tour,$tier,$program):null;
  $levelTerms=wp_get_post_terms($tour,'package_levels',['fields'=>'ids']);
  $levelSlugs=[];
  if(!is_wp_error($levelTerms))foreach($levelTerms as $id){
   if(class_exists('MAD4B_Package_Transport_Needs_V2',false))$levelSlugs[]=MAD4B_Package_Transport_Needs_V2::tierSlug((int)$id);
  }
  $tierSlug=$tier&&class_exists('MAD4B_Package_Transport_Needs_V2',false)
    ?MAD4B_Package_Transport_Needs_V2::tierSlug($tier):'';
  $singleDayStops=in_array((string)($source['day_unit_basis']??''),[
    'explicit_one_day_aggregated_stages',
    'explicit_single_day_duration_taxonomy',
  ],true);
  $rows=[];
  $stageMap=[];
  if(is_array($result)){
   foreach((array)($result['days']??[]) as $day)$stageMap[(string)$day['day_key']]=$day;
  }
  foreach($raw as $key=>$row){
   if(!is_array($row)||(!isset($source['days'][$key])&&!$singleDayStops))continue;
   $need=(string)($row['mad4b_transport_need_v1']??'review');
   if(!in_array($need,['review','none','required','optional'],true))$need='review';
   $from=absint($row['mad4b_transport_from_term_v1']??0);
   $to=absint($row['mad4b_transport_to_term_v1']??0);
   $title=mb_substr(html_entity_decode(wp_strip_all_tags((string)($row['title']??'')),ENT_QUOTES|ENT_HTML5,'UTF-8'),0,180);
   $resolved=$stageMap[(string)$key]??null;
   $mode=(string)($row['mad4b_transport_mode_v1']??'auto');
   $candidates=[];
   foreach(array_slice((array)($resolved['eligible']??[]),0,25) as $candidate){
    $ref=$candidate['pdf_fallback_cost_reference']??null;
    $candidates[]=[
     'source_key'=>(string)($candidate['source_key']??''),
     'vehicle'=>(string)($candidate['vehicle_key']??''),
     'transportation_id'=>(int)($candidate['transportation_id']??0),
     'cost_egp'=>is_array($ref)?($ref['company_cost_egp']??null):null,
     'indicative_selling_egp'=>is_array($ref)?
       ($ref['company_selling_preview']['indicative_selling_price_egp']??null):null,
     'company_margin_pct'=>is_array($ref)?
       ($ref['company_selling_preview']['company_margin_percent']??null):null,
     'commercial_approved'=>false,'selection_required'=>true
    ];
   }
   $a=$from?get_term($from,'destinations'):null;
   $b=$to?get_term($to,'destinations'):null;
   $rows[]=[
    'day_key'=>(string)$key,'title'=>$title,
    'row_role'=>$singleDayStops?'stop_within_one_day':'numbered_day',
    'day_group'=>$singleDayStops?'day-1':(string)$key,
    'automatic_duplicate_transfer_cost'=>false,
    'need'=>$need,'mode'=>$mode,
    'from_term_id'=>$from,'from_name'=>$a instanceof WP_Term?$a->name:null,
    'to_term_id'=>$to,'to_name'=>$b instanceof WP_Term?$b->name:null,
    'scope'=>(string)($row['mad4b_transport_scope_v2']??'auto'),
    'vehicle_preference'=>(string)($row['mad4b_transport_vehicle_v1']??'auto'),
    'service_type'=>(string)($row['mad4b_transport_service_v1']??'any'),
    'status'=>$resolved['status']??($need==='none'?'no_transport':
      ($need==='review'?'need_unreviewed':'package_level_needed_for_candidate_lookup')),
    'candidates'=>$candidates,
    'candidate_count'=>count((array)($resolved['eligible']??[])),
    'needs_route_review_count'=>count((array)($resolved['reviews']??[])),
    'title_hint'=>self::modeHint($title),
    'edited_in_existing_itinerary'=>true,
    'auto_assign_from_title'=>false,
   ];
  }
  $stats=self::countStatus($raw);
  $stats['draft_candidates']=array_sum(array_column($rows,'candidate_count'));
  $stats['verified_day_units']=count($source['days']);
  $stats['stops_within_one_day']=$singleDayStops?count($rows):0;
  $stats['rows_are_day_units']=!$singleDayStops;
  $stats['no_commercial_selection_authorized']=true;
  return $base+[
   'status'=>'ok','source_kind'=>$source['source_kind'],
   'source_id'=>$sourceId,'source_hash'=>$source['source_hash'],
   'program_required'=>false,'tier_slug'=>$tierSlug,
   'tier_not_assigned_to_tour'=>$tier>0&&!in_array($tierSlug,$levelSlugs,true),
   'tour_level_slugs'=>array_values(array_unique($levelSlugs)),
   'model_status'=>$result['status']??($tier>0?'native_transport_needs_provider_missing':'package_level_not_selected'),
   'stats'=>$stats,'days'=>$rows,'title'=>get_the_title($tour),
   'tour_edit_url'=>get_edit_post_link($tour,'raw'),
   'itinerary_source_edit_url'=>$source['source_kind']==='term'
     ?get_edit_term_link($sourceId,'programs','')
     :get_edit_post_link($sourceId,'raw'),
   'itinerary_source_owner_id'=>$sourceId,
   'itinerary_owner_differs_from_selected_tour'=>$source['source_kind']==='post'&&$sourceId!==$tour,
   'itinerary_canonical_source_note'=>'Edit the canonical itinerary source for changes to appear in the candidate resolver',
   'rate_generator_url'=>admin_url('admin.php?page=mad4b-rate-generation&source_tour_id='.$tour),
  ];
 }
 public static function api():void {
  check_ajax_referer(self::AJAX,'nonce');
  if(!self::permitted())wp_send_json_error(['code'=>'not_authorized'],403);
  $task=sanitize_key((string)($_POST['task']??''));
  if($task==='list'){
   $list=self::listTours();$tiers=self::tiers();
   wp_send_json_success(['contract'=>self::CONTRACT,
    'tours'=>$list,'tiers'=>$tiers,
    'tour_count'=>count($list),'read_only'=>true,
    'route_endpoints_must_be_authored'=>true,
    'provider_approval_not_assumed'=>true]);
  }
  if($task!=='inspect')wp_send_json_error(['code'=>'unknown_task'],400);
  $tour=absint($_POST['tour_id']??0);
  $tier=absint($_POST['tier_id']??0);
  $program=absint($_POST['program_id']??0);
  $result=self::inspect($tour,$tier,$program);
  if(($result['status']??'')!=='ok')
   wp_send_json_error(['code'=>(string)($result['status']??'unavailable')],422);
  // Passenger demand belongs to a validated customer request. It never lives
  // in itinerary template metadata and cannot default from a Rate quantity.
  $kind=sanitize_key((string)($_POST['request_kind']??''));
  $request_id=absint($_POST['request_id']??0);
  $result['request_party']=['status'=>'not_selected','counts'=>null,
    'source'=>'request_required_for_real_passenger_count',
    'vehicle_capacity_verified'=>false,'checkout_authorized'=>false];
  if($kind!=='' || $request_id>0){
   if(!in_array($kind,['fluent_form6','woocommerce_order'],true) || $request_id===0){
    $result['request_party']=['status'=>'requires_review',
      'reason'=>'request_type_and_id_required','counts'=>null];
   }elseif(!class_exists('MAD4B_Transport_Request_Party_Context_V1',false)){
    $result['request_party']=['status'=>'requires_review',
      'reason'=>'native_request_passenger_provider_missing','counts'=>null];
   }else{
    $party=MAD4B_Transport_Request_Party_Context_V1::resolve($kind,$request_id,$tour);
    $result['request_party']=is_wp_error($party)
       ?['status'=>'requires_review','reason'=>$party->get_error_code(),'counts'=>null]
       :$party;
   }
  }
  // Verified customer party -> source-backed conservative capacity matrix.
  // Suitcase count is not present in Form 6, so absent means UNKNOWN, not zero.
  $result['vehicle_sizing']=['status'=>'request_not_selected',
    'vehicles'=>[],'commercial_approved'=>false,
    'actual_fleet_verified'=>false];
  $rawBags=$_POST['large_bags']??null;
  $bags=null;
  $bagsValid=$rawBags===null||$rawBags===''||
    (is_scalar($rawBags)&&!is_bool($rawBags)&&
      preg_match('/^(0|[1-9][0-9]*)$/D',(string)$rawBags)&&
      filter_var((string)$rawBags,FILTER_VALIDATE_INT)!==false);
  if($bagsValid&&$rawBags!==null&&$rawBags!=='')$bags=(int)$rawBags;
  if(!empty($result['request_party']['status']) &&
     str_starts_with((string)$result['request_party']['status'],'verified_')){
   if(!$bagsValid){
    $result['vehicle_sizing']=['status'=>'large_bags_input_invalid',
      'vehicles'=>[],'commercial_approved'=>false];
   }elseif(!class_exists('MAD4B_PDF_Vehicle_Capacity_Policy_V1',false)){
    $result['vehicle_sizing']=['status'=>'capacity_policy_not_loaded',
      'vehicles'=>[],'commercial_approved'=>false];
   }else{
    $result['vehicle_sizing']=MAD4B_PDF_Vehicle_Capacity_Policy_V1::fromVerifiedRequest(
       $result['request_party'],$bags);
    $byKey=[];
    foreach($result['vehicle_sizing']['vehicles'] as $v)
      $byKey[$v['vehicle_key']]=$v;
    foreach($result['days'] as &$day){
      foreach($day['candidates'] as &$candidate){
        $key=(string)($candidate['vehicle']??'');
        if(isset($byKey[$key])){
          $candidate['capacity_estimate']=$byKey[$key];
          $candidate['capacity_estimate']['commercially_bookable']=false;
        }
      }unset($candidate);
    }unset($day);
   }
  }
  $result['vehicle_quantity_is_planning_only']=true;
  $result['luggage_source_not_verified']=true;
  $result['child_seat_supplier_confirmation_required']=true;
  wp_send_json_success($result);
 }
 private static function page():string{
  if(!is_admin())return '';
  $page=sanitize_key((string)($_GET['page']??''));
  if(class_exists('MAD4B_Pricing_Page_Context_V1',false)&&MAD4B_Pricing_Page_Context_V1::matches($page))return 'dpc';
  if($page==='mad4b-rate-generation'||($page==='wc-settings'&&
       sanitize_key((string)($_GET['tab']??''))==='rate_generation'))return 'rate_generator';
  return '';
 }
 public static function assets($hook):void{
  $page=self::page();
  if(!$page||!self::permitted()||!is_file(__DIR__.'/'.self::SCRIPT))return;
  wp_enqueue_script(self::HANDLE,
    set_url_scheme(content_url('mu-plugins/'.self::SCRIPT),'https'),[],
    (string)filemtime(__DIR__.'/'.self::SCRIPT),true);
  wp_add_inline_script(self::HANDLE,'window.MAD4BTransportPricingInspectorV1='.
    wp_json_encode([
     'action'=>self::AJAX,'nonce'=>wp_create_nonce(self::AJAX),
     'url'=>admin_url('admin-ajax.php'),'page'=>$page,
     'language'=>self::lang(),'read_only'=>true,
     'requires_explicit_itinerary_endpoints'=>true,
     'generator_url'=>admin_url('admin.php?page=mad4b-rate-generation'),
    ],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
  wp_register_style(self::HANDLE,false,[], '1.0.0');wp_enqueue_style(self::HANDLE);
  wp_add_inline_style(self::HANDLE,'
  .mad4b-tr-inspector{max-width:1180px;margin:18px 0;border:1px solid #c4cdd8;
    border-radius:9px;background:#fff;box-shadow:0 2px 6px #19233710;color:#24344a}
  .mad4b-tr-inspector summary{cursor:pointer;padding:14px 18px;font-size:15px;font-weight:650}
  .mad4b-tr-inspector .mad4b-tr-body{padding:0 18px 16px}
  .mad4b-tr-inspector .mad4b-tr-tools{display:flex;gap:10px;align-items:end;flex-wrap:wrap;
    padding:10px 0}
  .mad4b-tr-inspector label{display:grid;gap:5px;font-size:12px;font-weight:600;min-width:125px}
  .mad4b-tr-inspector select{max-width:360px}
  .mad4b-tr-inspector [data-tr=tour]{min-width:285px;max-width:430px}
  .mad4b-tr-inspector .mad4b-tr-summary{display:flex;flex-wrap:wrap;gap:9px;margin:9px 0}
  .mad4b-tr-inspector .mad4b-tr-stat{background:#f5f7fa;border:1px solid #e2e6ec;
    border-radius:7px;padding:8px 12px;font-size:12px}
  .mad4b-tr-inspector .mad4b-tr-stat strong{display:block;font-size:18px;color:#16243a}
  .mad4b-tr-inspector table{width:100%;table-layout:auto;border-collapse:collapse}
  .mad4b-tr-inspector th,.mad4b-tr-inspector td{border-bottom:1px solid #e4e8ee;
    padding:9px 7px;vertical-align:top;text-align:start;word-break:normal}
  .mad4b-tr-inspector th{background:#f5f7fa}
  .mad4b-tr-inspector .mad4b-tr-table{overflow-x:auto}
  .mad4b-tr-inspector .mad4b-tr-muted{font-size:12px;color:#606d80}
  .mad4b-tr-inspector .mad4b-tr-warning{color:#8b4b1a}
  .mad4b-tr-inspector .mad4b-tr-empty{color:#6d7078}
  .mad4b-tr-inspector .mad4b-tr-links{display:flex;gap:13px;flex-wrap:wrap}
  ');
 }
 public static function boot():void{
  add_action('admin_enqueue_scripts',[__CLASS__,'assets'],109);
  add_action('wp_ajax_'.self::AJAX,[__CLASS__,'api']);
 }
}
MAD4B_Itinerary_Transport_Audit_UI_V1::boot();
}

