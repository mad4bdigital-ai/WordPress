<?php
/**
 * Plugin Name: MAD4B Google Routes — Server-Side Draft Transport Cost
 * Description: Authorized Google Routes API road metrics and noncommercial native Vehicle Profile cost estimation.
 * Version: 1.2.0
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Google_Transport_Routes_V1',false)){
final class MAD4B_Google_Transport_Routes_V1{
 const CONTRACT='mad4b.google-transport-routes-draft.v1';
 const OPTION='mad4b_google_routes_server_api_key_v1';
 const API='https://routes.googleapis.com/directions/v2:computeRoutes';
 const AJAX='mad4b_google_transport_draft_quote_v1';
 private static function key():string{
  if(defined('MAD4B_GOOGLE_ROUTES_API_KEY')&&is_string(constant('MAD4B_GOOGLE_ROUTES_API_KEY')))
   return trim(constant('MAD4B_GOOGLE_ROUTES_API_KEY'));
  $env=getenv('MAD4B_GOOGLE_ROUTES_API_KEY');
  if(is_string($env)&&$env!=='')return trim($env);
  $db=get_option(self::OPTION,'');
  return is_string($db)?trim($db):'';
 }
 public static function configured():bool{
  $k=self::key();
  return strlen($k)>=25&&strlen($k)<=160&&preg_match('/^[A-Za-z0-9_-]+$/D',$k)===1;
 }
 public static function settingsStatus():array{
  $src=defined('MAD4B_GOOGLE_ROUTES_API_KEY')?'wp-config':(getenv('MAD4B_GOOGLE_ROUTES_API_KEY')?'environment':(get_option(self::OPTION,'')?'site_setting':'not_configured'));
  return ['configured'=>self::configured(),'source'=>$src,'key_exposed'=>false,
   'endpoint'=>self::API,'api_status'=>self::configured()?'not_tested':'not_configured',
   'distance_mode'=>'TRAFFIC_UNAWARE'];
 }
 private static function coordinates(int $id):array|WP_Error{
  $term=get_term($id,'destinations');
  if(!($term instanceof WP_Term))return new WP_Error('google_routes_destination_not_found');
  $canonical=(int)apply_filters('wpml_object_id',$id,'destinations',false,'en');
  if($canonical&&get_term($canonical,'destinations') instanceof WP_Term)$id=$canonical;
  $raw=get_term_meta($id,'google_location',true);
  if(!is_string($raw)||!preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/D',$raw,$m))
   return new WP_Error('google_routes_destination_coordinates_missing');
  $lat=(float)$m[1];$long=(float)$m[2];
  if(!is_finite($lat)||!is_finite($long)||abs($lat)>90||abs($long)>180)
   return new WP_Error('google_routes_destination_coordinates_invalid');
  return ['latitude'=>$lat,'longitude'=>$long];
 }
 public static function route(int $from,int $to):array|WP_Error{
  if(!self::configured())return new WP_Error('google_routes_server_key_not_configured');
  if($from<1||$to<1||$from===$to)return new WP_Error('google_routes_distinct_endpoints_required');
  $a=self::coordinates($from);if(is_wp_error($a))return $a;
  $b=self::coordinates($to);if(is_wp_error($b))return $b;
  return self::compute([$a,$b],'native_destination_term_centroids_not_door_to_door');
 }
 /** Re-resolve native references, never send browser-provided coordinates. */
 public static function segment_route(int $source,array $input):array|WP_Error {
  if(!class_exists('MAD4B_Transport_Distance_Time_V1',false)||!MAD4B_Transport_Distance_Time_V1::permitted())return new WP_Error('google_routes_segment_forbidden');
  if(!class_exists('MAD4B_Transport_Cost_Bridge_V1',false))return new WP_Error('google_routes_segment_provider_missing');
  $sector=MAD4B_Transport_Cost_Bridge_V1::resolve_geographic_segment($source,$input);if(is_wp_error($sector))return $sector;
  if(!$sector||$sector['mode']!=='road')return new WP_Error('google_routes_segment_invalid');
  if(class_exists('MAD4B_Package_Transport_Needs_V2',false)){
   $boundary=MAD4B_Package_Transport_Needs_V2::scope((int)$input['from_term_id'],(int)$input['to_term_id']);
   if(($boundary['scope']??'unknown')==='international')return new WP_Error('international_road_route_requires_manual_review');
  }
  if(count($sector['points'])>27)return new WP_Error('google_routes_segment_waypoint_limit');
  $coords=[];$precision='native_geographic_points';
  foreach($sector['points'] as $point){
   $c=$point['coordinates']??null;
   if(!is_array($c)||!is_numeric($c['latitude']??null)||!is_numeric($c['longitude']??null)||!is_finite((float)$c['latitude'])||!is_finite((float)$c['longitude'])||abs((float)$c['latitude'])>90||abs((float)$c['longitude'])>180)return new WP_Error('google_routes_segment_coordinates_missing');
   if($point['kind']==='destination')$precision='includes_native_destination_centroids';
   $coords[]=['latitude'=>(float)$c['latitude'],'longitude'=>(float)$c['longitude']];
  }
  if(!self::configured())return new WP_Error('google_routes_server_key_not_configured');
  // Only within this PHP request: never persist Google response content.
  static $memo=[];$key=hash('sha256',wp_json_encode([$sector['segment_identity'],$coords,$precision]));
  if(isset($memo[$key]))return array_replace($memo[$key],['request_local_reuse'=>true]);
  $route=self::compute($coords,$precision);if(is_wp_error($route))return $route;
  $route+=['segment_identity'=>$sector['segment_identity'],'waypoint_count'=>count($coords),'request_local_reuse'=>false];
  if(count($memo)<30)$memo[$key]=$route;
  return $route;
 }
 private static function compute(array $coords,string $precision):array|WP_Error {
  $payload=['origin'=>['location'=>['latLng'=>$coords[0]]],
      'destination'=>['location'=>['latLng'=>$coords[count($coords)-1]]],
      'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_UNAWARE',
      'computeAlternativeRoutes'=>false,'units'=>'METRIC'];
  if(count($coords)>2)$payload['intermediates']=array_map(static fn($c)=>['location'=>['latLng'=>$c]],array_slice($coords,1,-1));
  $r=wp_safe_remote_post(self::API,[
    'timeout'=>9,'redirection'=>0,'sslverify'=>true,'blocking'=>true,
    'headers'=>['Content-Type'=>'application/json','X-Goog-Api-Key'=>self::key(),
      'X-Goog-FieldMask'=>'routes.distanceMeters,routes.duration'],
    'body'=>wp_json_encode($payload)]);
  if(is_wp_error($r))return new WP_Error('google_routes_network_error');
  $http=(int)wp_remote_retrieve_response_code($r);
  if($http===401||$http===403)return new WP_Error('google_routes_api_access_denied');
  if($http===429)return new WP_Error('google_routes_quota_exceeded');
  if($http!==200)return new WP_Error('google_routes_provider_http_'.(int)$http);
  $json=json_decode((string)wp_remote_retrieve_body($r),true);
  if(!is_array($json)||count((array)($json['routes']??[]))<1)
   return new WP_Error('google_routes_road_route_not_found');
  $item=$json['routes'][0];
  $metres=$item['distanceMeters']??null;$duration=$item['duration']??null;
  if(!is_numeric($metres)||(float)$metres<50||(float)$metres>10000000||
     !is_string($duration)||!preg_match('/^(\d+(?:\.\d+)?)s$/D',$duration,$m)||
     (float)$m[1]<1||(float)$m[1]>1000000)
   return new WP_Error('google_routes_result_invalid');
  return ['provider'=>'google_routes_compute_routes',
    'status'=>'verified_google_road_network_estimate',
    'distance_km'=>round(((float)$metres)/1000,2),
    'drive_minutes'=>(int)ceil(((float)$m[1])/60),
    'traffic_mode'=>'TRAFFIC_UNAWARE',
    'waypoint_precision'=>$precision,
    'road_network'=>true,'live_traffic'=>false,
    'google_content_persisted'=>false,'api_key_exposed'=>false,
    'provider_pricing_authorized'=>false];
 }
 public static function estimate(int $from,int $to,string $vehicle,string $road='highway',
    string $serviceKind='transfer',string $pdfSourceKey='',bool $returnToOrigin=false):array {
  $base=[
   'contract'=>self::CONTRACT,'from_term_id'=>$from,'to_term_id'=>$to,
   'vehicle'=>$vehicle,'commercial_ready'=>false,'availability_checked'=>false,
   'checkout_ready'=>false,'saved_to_rate'=>false,'cost_receipt_approved'=>false,
   'google_content_persisted'=>false,'server_key_exposed'=>false,
   'direct_transport_post_assigned'=>false
  ];
  if(!class_exists('MAD4B_Transport_Distance_Time_V1',false))
   return $base+['status'=>'native_vehicle_cost_provider_missing'];
  if(!in_array($vehicle,MAD4B_Transport_Distance_Time_V1::VEHICLES,true)||
     !in_array($road,MAD4B_Transport_Distance_Time_V1::ROADS,true)||
     !in_array($serviceKind,['any','transfer','sightseeing','facility','extra'],true))
   return $base+['status'=>'vehicle_road_or_kind_invalid'];
  if($from<1||$to<1||$from===$to)return $base+['status'=>'distinct_destinations_required'];
  if(!(get_term($from,'destinations') instanceof WP_Term)||
     !(get_term($to,'destinations') instanceof WP_Term))
   return $base+['status'=>'endpoint_missing'];
  if(class_exists('MAD4B_Package_Transport_Needs_V2',false)){
   $boundary=MAD4B_Package_Transport_Needs_V2::scope($from,$to);
   if(($boundary['scope']??'unknown')==='international')
    return $base+['status'=>'international_road_route_requires_manual_review',
     'boundary'=>$boundary['scope']];
  }
  $reason='not_requested_route_price_priority';
  $pdf=class_exists('MAD4B_Transport_PDF_Route_Fallback_V1',false)
    ?MAD4B_Transport_PDF_Route_Fallback_V1::resolve(
      $from,$to,$vehicle,$serviceKind,$pdfSourceKey,$returnToOrigin)
    :['status'=>'pdf_fallback_provider_missing','alternatives'=>[]];
  $pdfStatus=(string)($pdf['status']??'pdf_fallback_unknown');
  $common=[
   'google_unavailable_reason'=>null,
   'price_source_priority'=>['fixed_route','distance_time'],
   'pdf_resolution_status'=>$pdfStatus,
   'pdf_alternatives'=>array_values((array)($pdf['alternatives']??[])),
   'alternative_prices_are_indicative_only'=>true,
   'pdf_source_post_assigned'=>false,
   'fixed_pdf_price_added_to_km_min'=>false,
   'distance_km'=>null,'drive_minutes'=>null,
   'distance_source'=>'not_required_for_fixed_route_price',
   'price_currency'=>'EGP','price_role'=>'self_cost',
   'route'=>['provider'=>'transportation_pdf_2026','status'=>$pdfStatus,
    'google_unavailable_reason'=>null,'road_network'=>false,
    'route_distance_not_known'=>true,'return_to_origin'=>$returnToOrigin],
   'fallback_automatic_commercial_approval'=>false
  ];
  if($pdfStatus==='pdf_route_cost_reference_ready'){
   $cost=(float)$pdf['cost_after_discount_egp'];
   return $base+[
     'status'=>'pdf_route_cost_fallback_draft_only',
     'selected_price_source'=>'fixed_route',
     'google_route_requested'=>false,
     'cost_estimate_egp'=>$cost,
     'company_cost_egp'=>$cost,
     'pdf_company_profit_applied_to_cost'=>false,
     'pdf_raw_cost_egp'=>(float)$pdf['raw_pdf_cost_egp'],
     'pdf_company_discount_pct'=>(float)$pdf['company_discount_pct'],
     // This supplier concession belongs to the company. No traveler promotion.
     'pdf_supplier_rebate_pct'=>(float)($pdf['supplier_rebate_pct']??0),
     'pdf_supplier_rebate_savings_egp'=>(float)($pdf['supplier_rebate_savings_egp']??0),
     'supplier_rebate_beneficiary'=>'company_only',
     'traveler_discount_pct'=>0,
     'traveler_promotion_applied'=>false,
     'pdf_company_selling_preview'=>(array)($pdf['company_selling_preview']??[]),
     'pdf_source_key'=>(string)$pdf['selected_source_key'],
     'pdf_route_description'=>(string)$pdf['selected_description'],
     'pdf_includes_visits'=>(bool)$pdf['includes_visits'],
     'pdf_source_sha256'=>MAD4B_Transport_Self_Pricing_Controls_V1::SHA,
     'cost_basis'=>'verified_original_pdf_route_self_cost_after_company_discount',
     'native_pricing_authority'=>'MAD4B_Transport_Self_Pricing_Controls_V1::preview',
     'native_cost_line_items'=>['fixed_pdf_route_cost'=>$cost],
     'dispatch_base'=>['billed_additional_surcharge_egp'=>0,
      'application'=>'not_applicable_pdf_fixed_route'],
     'per_km_egp'=>null,'per_drive_min_egp'=>null,
     'route_label'=>'Transportation 2026 PDF',
     'attribution'=>'MAD4B Self Transportation PDF',
     'operator_selection_verified'=>$pdfSourceKey!==''&&$pdfSourceKey===($pdf['selected_source_key']??null),
     'supplier_date_capacity_verified'=>false
   ]+$common;
  }
  if($pdfStatus==='pdf_route_choice_required')
   return $base+['status'=>'pdf_route_choice_required',
    'required_action'=>'choose_pdf_route_variant_for_price_preview']+$common;
  if($pdfSourceKey!==''||$pdfStatus==='pdf_route_selection_out_of_scope')return $base+[
   'status'=>'pdf_route_selection_out_of_scope','requires_manual_route_review'=>true]+$common;
  $policy=MAD4B_Transport_Distance_Time_V1::current();
  if(($policy['vehicle_profile_owner']??'')==='invalid_term_meta_no_fallback')
   return $base+['status'=>'vehicle_profile_invalid'];
  $profile=$policy['profiles'][$vehicle]??null;
  $calibrated=is_array($profile)&&($profile['per_km']??0)>0&&
    ($profile['per_drive_min']??0)>0;
  // Distance & Time is the secondary source, only after fixed route resolution.
  $geometry=$returnToOrigin ? new WP_Error('return_route_requires_multi_leg_routing') :
    (!in_array($serviceKind,['any','transfer'],true) ?
      new WP_Error('multi_stop_service_needs_route_evidence') :
      ($calibrated?self::route($from,$to):
        new WP_Error('vehicle_km_min_rates_missing')));
  if(!is_wp_error($geometry)){
   $input=['from_term_id'=>$from,'to_term_id'=>$to,'vehicle'=>$vehicle,
    'service'=>'transfer','road'=>$road,'night'=>false,'peak'=>false,
    'km'=>$geometry['distance_km'],'drive_min'=>$geometry['drive_minutes']];
   $quote=MAD4B_Transport_Distance_Time_V1::calculate($input);
   if(is_wp_error($quote))return $base+['status'=>$quote->get_error_code(),
    'routing_provider_status'=>'google_routes_ok'];
   return $base+[
    'status'=>'google_road_cost_draft_only',
    'selected_price_source'=>'distance_time',
    'price_source_priority'=>['fixed_route','distance_time'],
    'pdf_resolution_status'=>$pdfStatus,'route'=>$geometry,
    'distance_km'=>$quote['distance_km'],'drive_minutes'=>$quote['drive_minutes'],
    'per_km_egp'=>(float)$profile['per_km'],
    'per_drive_min_egp'=>(float)$profile['per_drive_min'],
    'cost_estimate_egp'=>$quote['estimated_operating_cost_egp'],
    'native_cost_line_items'=>$quote['line_items'],
    'dispatch_base'=>$quote['dispatch_base'],
    'distance_source'=>'google_routes_road_network_traffic_unaware',
    'route_label'=>'Google Maps Platform Routes API',
    'attribution'=>'Google Maps Platform',
    'native_pricing_authority'=>'MAD4B_Transport_Distance_Time_V1',
    'price_currency'=>'EGP','price_role'=>'self_cost',
    'profile_basis'=>$quote['profile_basis'],
    'pdf_source_quote_added_to_google_cost'=>false
   ];
  }
  return $base+[
   'status'=>$pdfStatus==='pdf_route_selection_out_of_scope'
     ?'pdf_route_selection_out_of_scope':'no_verified_pdf_route_cost',
   'google_unavailable_reason'=>$geometry->get_error_code(),
   'price_source_priority'=>['fixed_route','distance_time'],
   'requires_manual_route_review'=>true,
   'no_unverified_geodesic_price_substituted'=>true
  ]+$common;
 }

 private static function userContext(int $tour,int $rate,int $program):bool{
  if(!is_user_logged_in()||!class_exists('MAD4B_Transport_Distance_Time_V1',false)||!MAD4B_Transport_Distance_Time_V1::permitted())return false;
  if($rate&&get_post_type($rate)==='tour-rates'&&current_user_can('edit_post',$rate))return true;
  if($tour&&get_post_type($tour)==='tours-and-activities'&&current_user_can('edit_post',$tour))return true;
  if($program&&get_term($program,'programs') instanceof WP_Term&&current_user_can('edit_term',$program))return true;
  return false;
 }
 public static function ajax():void{
  check_ajax_referer(self::AJAX,'nonce');
  $tour=absint($_POST['tour_id']??0);$rate=absint($_POST['rate_id']??0);
  $program=absint($_POST['program_id']??0);
  if(!self::userContext($tour,$rate,$program))
   wp_send_json_error(['status'=>'unauthorized'],403);
  $current=get_current_user_id();
  $limiter='mad4b_routes_api_counter_v1_'.get_current_blog_id().'_'.$current;
  $calls=(int)get_transient($limiter);
  if($calls>=12)wp_send_json_error(['status'=>'request_rate_limit'],429);
  set_transient($limiter,$calls+1,MINUTE_IN_SECONDS);
  $from=absint($_POST['from']??0);$to=absint($_POST['to']??0);
  $vehicle=sanitize_key((string)($_POST['vehicle']??''));
  $road=sanitize_key((string)($_POST['road']??'highway'));
  if(!$from||!$to||$from===$to)wp_send_json_error(['status'=>'distinct_destinations_required'],400);
  $serviceKind=sanitize_key((string)($_POST['service_kind']??'transfer'));
  $pdfKey=sanitize_text_field((string)wp_unslash($_POST['pdf_source_key']??''));
  if(!preg_match('/^(?:|(?:Cairo|Aswan|Luxor):[0-9]{1,2})$/D',$pdfKey))$pdfKey='__INVALID__';
  $returnTrip=(string)($_POST['return_to_origin']??'0')==='1';
  $res=self::estimate($from,$to,$vehicle,$road,$serviceKind,$pdfKey,$returnTrip);
  if(!isset($res['cost_estimate_egp']))
   wp_send_json_success($res);
  wp_send_json_success($res);
 }
 public static function vehicleOptions():array{
  if(!class_exists('MAD4B_Transport_Distance_Time_V1',false))return [];
  $p=MAD4B_Transport_Distance_Time_V1::current();
  $names=['limousine'=>'Limousine','luxury_7_seats'=>'Luxury 7 Seats','h1'=>'H1',
    'hiace'=>'Hiace','coaster'=>'Coaster','bus'=>'Bus'];
  $out=[];
  foreach($names as $key=>$label){
   $cost=$p['profiles'][$key]??null;
   $ready=is_array($cost)&&($cost['per_km']??0)>0&&($cost['per_drive_min']??0)>0;
   $out[]=['value'=>$key,'label'=>$label,'calibrated'=>$ready];
  }
  return $out;
 }
 public static function addBox():void{
  add_meta_box('mad4b-google-transport-rate-v1','Road route and vehicle cost (Google Routes)',
    [__CLASS__,'showBox'],'tour-rates','normal','default');
 }
 public static function showBox($post):void{
  if(!self::userContext(0,(int)$post->ID,0))return;
  echo '<p>Choose a saved transport-demand day and vehicle. Google road metrics apply when Routes API is configured. Quotes never modify this Rate.</p>';
  if(!class_exists('MAD4B_Package_Transport_Needs_V2',false))return;
  $model=MAD4B_Package_Transport_Needs_V2::ratePreview((int)$post->ID);$found=0;
  foreach((array)($model['days']??[]) as $day){
    if(!in_array($day['need']??'',['required','optional'],true))continue;
    $a=absint($day['from']??0);$b=absint($day['to']??0);if(!$a||!$b)continue;
    $found++;
    echo '<div class="mad4b-google-route-request" data-from="'.esc_attr($a).
      '" data-to="'.esc_attr($b).'" data-service-kind="'.esc_attr($day['service_kind']??'transfer').'" data-road="highway" style="border:1px solid #ddd;padding:10px;margin-bottom:10px">';
    echo '<strong>'.esc_html($day['day_title']??'Transfer').'</strong></div>';
  }
  if(!$found)echo '<p>No saved transport day has Required/Optional plus From/To coordinates yet.</p>';
 }
 public static function enqueue(string $hook):void{
  if(!in_array($hook,['post.php','term.php'],true))return;
  $id=absint($_GET['post']??0);
  $rate=$id&&get_post_type($id)==='tour-rates'?$id:0;
  $tour=$id&&get_post_type($id)==='tours-and-activities'?$id:0;
  $program=($hook==='term.php'&&sanitize_key((string)($_GET['taxonomy']??''))==='programs')?
    absint($_GET['tag_ID']??0):0;
  if(!self::userContext($tour,$rate,$program)||!is_file(__DIR__.'/mad4b-google-transport-route-preview-v1.js'))return;
  $handle='mad4b-google-transport-route-preview-v1';
  wp_enqueue_script($handle,set_url_scheme(content_url('mu-plugins/mad4b-google-transport-route-preview-v1.js'),'https'),
     ['jquery'],(string)filemtime(__DIR__.'/mad4b-google-transport-route-preview-v1.js'),true);
  wp_add_inline_script($handle,'window.MAD4BGoogleRouteCostV1='.
    wp_json_encode(['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce(self::AJAX),
     'tour_id'=>$tour,'rate_id'=>$rate,'program_id'=>$program,
     'configured'=>self::configured(),'server_key_exposed'=>false,
    'vehicles'=>self::vehicleOptions(),
    'language'=>substr((string)get_user_locale(),0,2)],JSON_HEX_TAG|JSON_HEX_AMP|
     JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
 }
 public static function menu():void{
  add_management_page('Google Routes API','Google Routes API','manage_options',
      'mad4b-google-transport-routes',[__CLASS__,'settingsPage']);
 }
 public static function settingsPage():void{
  if(!current_user_can('manage_options'))return;
  $status=self::settingsStatus();
  echo '<div class="wrap"><h1>Google Routes API — Transport Draft Cost</h1>';
  if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>Routes API configuration saved securely.</p></div>';
  echo '<p>Server-only Google Routes REST API. The existing Vehicle Profile cost model remains authoritative. No commercial price, booking, availability or Cost Receipt approvals.</p>';
  echo '<p><strong>Configuration:</strong> '.esc_html($status['configured']?'Server credential set':'Not configured').
    ' · Source: '.esc_html($status['source']).'</p>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  wp_nonce_field('mad4b_google_routes_save_v1');
  echo '<input type="hidden" name="action" value="mad4b_google_routes_save_v1">';
  echo '<p><label for="mad4b_routes_key"><strong>Restricted Google Routes API server key</strong></label></p>';
  echo '<input id="mad4b_routes_key" name="api_key" type="password" autocomplete="new-password" style="width:440px;max-width:95%" value="" placeholder="Enter a NEW key or leave blank to keep existing">';
  echo '<p>Use Google Cloud billing-enabled API key restricted to <strong>Routes API</strong>. Prefer server IP restrictions. Never copy the Elementor browser key.</p>';
  if(!defined('MAD4B_GOOGLE_ROUTES_API_KEY')&&!getenv('MAD4B_GOOGLE_ROUTES_API_KEY'))
   echo '<label><input type="checkbox" name="clear_key" value="1"> Clear stored key</label>';
  submit_button('Save server key');echo '</form>';
  echo '<p>Configuration precedence: wp-config.php constant → server environment → site option.</p>';
  echo '<p>Route calls are limited to authenticated editor interaction; no results are stored.</p></div>';
 }
 public static function save():void{
  if(!current_user_can('manage_options'))wp_die('Forbidden',403);
  check_admin_referer('mad4b_google_routes_save_v1');
  if(defined('MAD4B_GOOGLE_ROUTES_API_KEY')||getenv('MAD4B_GOOGLE_ROUTES_API_KEY'))
   wp_safe_redirect(admin_url('tools.php?page=mad4b-google-transport-routes&locked=1'));
  else{
   if(!empty($_POST['clear_key']))delete_option(self::OPTION);
   else{
    $incoming=isset($_POST['api_key'])?trim((string)wp_unslash($_POST['api_key'])):'';
    if($incoming!==''){
      if(strlen($incoming)<25||strlen($incoming)>160||!preg_match('/^[A-Za-z0-9_-]+$/D',$incoming))
       wp_die('Invalid API key format',400);
      update_option(self::OPTION,$incoming,false);
    }
   }
   wp_safe_redirect(admin_url('tools.php?page=mad4b-google-transport-routes&saved=1'));
  }
  exit;
 }
 public static function boot():void{
  add_action('wp_ajax_'.self::AJAX,[__CLASS__,'ajax']);
  add_action('admin_enqueue_scripts',[__CLASS__,'enqueue'],78);
  add_action('admin_menu',[__CLASS__,'menu']);
  add_action('admin_post_mad4b_google_routes_save_v1',[__CLASS__,'save']);
  add_action('add_meta_boxes_tour-rates',[__CLASS__,'addBox'],49);
 }
}
MAD4B_Google_Transport_Routes_V1::boot();
}
