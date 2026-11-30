<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;

/** Reuse the existing package taxonomy; never infer eligibility from property type. */
add_action('init',static function(){
 if(taxonomy_exists('package_levels'))register_taxonomy_for_object_type('package_levels','properties');
},99);
function tour_stay_property_package_allowed($rate_id,$property_id,$package_override=null){
 $rate_id=absint($rate_id);$property_id=absint($property_id);
 if(get_post_type($rate_id)!=='tour-rates'||
    !in_array(get_post_status($rate_id),['publish','draft','pending','private'],true)||
    get_post_type($property_id)!=='properties'||get_post_status($property_id)!=='publish')return false;
 $package=$package_override??get_post_meta($rate_id,'related_package_term_id',true);
 if($package!==''&&$package!==null&&(!is_scalar($package)||!ctype_digit((string)$package)))return false;
 $package=(int)$package;
 if($package && !(get_term($package,'package_levels') instanceof \WP_Term))return false;
 $terms=wp_get_object_terms($property_id,'package_levels',['fields'=>'ids']);
 if(is_wp_error($terms))return false;
 if($package && $terms)return in_array($package,array_map('intval',$terms),true);
 // Optional item taxonomy: a pre-existing explicit Rate -> Property link is
 // authoritative when the Property carries no package taxonomy. No discovery.
 $linked=get_post_meta($rate_id,'related_properties_id',true);
 // Older JetEngine single-select Rates legitimately store one published
 // Property ID as a digit string. Read it as a one-item relation without
 // rewriting saved metadata or widening eligibility to a different Property.
 if(is_scalar($linked)&&!is_bool($linked)&&ctype_digit((string)$linked))
   $linked=[(string)$linked];
 if(!is_array($linked)||count($linked)>80)return false;
 foreach($linked as $value){
   if(!is_scalar($value)||is_bool($value)||!ctype_digit((string)$value))return false;
 }
 return in_array($property_id,array_map('absint',$linked),true);
}
add_filter('cx_post_meta/pre_process_key/related_properties_id',static function($processed,$id,$key){
 if(get_post_type($id)!=='tour-rates')return $processed;
 if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return true;
 if(!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
 if(!array_key_exists($key,$_POST))return true;
 $multiple=$_POST['has_multiple_accommodation_stages']??(tour_stay_has_multiple($id)?'1':'0');
 if((string)$multiple==='1')return true;
 $raw=wp_unslash($_POST[$key]);
 if(is_string($raw))$raw=trim($raw)===''?[]:preg_split('/\s*,\s*/',trim($raw));
 if(!is_array($raw))$raw=[$raw];
 foreach($raw as $property){
  if(!is_scalar($property)||!ctype_digit((string)$property)||get_post_type((int)$property)!=='properties'||get_post_status((int)$property)!=='publish'||!tour_stay_property_package_allowed($id,(int)$property,$_POST['related_package_term_id']??null)){
   tour_stay_stage_notice('tour_property_package_not_allowed');return true;
  }
 }
 // An explicit empty choice still requires the rate package before a manual accommodation edit.
 $package=$_POST['related_package_term_id']??get_post_meta($id,'related_package_term_id',true);
 if(!is_scalar($package)||!ctype_digit((string)$package)||!(int)$package||!get_term((int)$package,'package_levels') instanceof \WP_Term){tour_stay_stage_notice('tour_property_package_required');return true;}
 update_post_meta($id,$key,array_values(array_map('intval',$raw)));return true;
},10,3);

/** Missing helper preserves the historical nonempty-stage meaning without record migration. */
function tour_stay_has_multiple($id){
 $meta=get_post_meta($id);
 if(isset($meta['has_multiple_accommodation_stages']))
  return (string)maybe_unserialize($meta['has_multiple_accommodation_stages'][0])==='1';
 $rows=get_post_meta($id,'_booking_experience_stay_stages_v1',true);
 return is_array($rows)&&!empty($rows);
}
add_filter('get_post_metadata',static function($value,$id,$key,$single){
 if($key!=='has_multiple_accommodation_stages'||$value!==null||get_post_type($id)!=='tour-rates')return $value;
 $meta=get_post_meta($id);
 if(isset($meta[$key]))return $value;
 $inferred=tour_stay_has_multiple($id)?'1':'0';
 return $single?$inferred:[$inferred];
},10,4);

function tour_stay_stage_notice($error){
 set_transient('tour_stay_save_error_'.get_current_user_id(),is_wp_error($error)?$error->get_error_code():$error,60);
}
function tour_stay_stage_normalize($rows){
 if(!is_array($rows))return new \WP_Error('tour_stage_list_invalid');
 foreach($rows as &$row){
  if(!is_array($row))return new \WP_Error('tour_stage_fields_invalid');
  foreach(['properties','transport_ids'] as $key){
   $v=$row[$key]??[];
   if(is_string($v))$v=trim($v)===''?[]:preg_split('/\\s*,\\s*/',trim($v));
   $row[$key]=is_array($v)?array_values($v):$v;
  }
 }
 unset($row);
 return array_values($rows);
}
/** Own this canonical field's save, including hidden/missing-input preservation. */
function tour_stay_native_save($processed,$id,$key,$field=null,$box=null){
 if(get_post_type($id)!=='tour-rates')return $processed;
 if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)||wp_is_post_revision($id))return true;
 if(!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
 $helper=isset($_POST['has_multiple_accommodation_stages'])?wp_unslash($_POST['has_multiple_accommodation_stages']):null;
 if($helper!==null&&!in_array($helper,['0','1'],true)){tour_stay_stage_notice('tour_stage_helper_invalid');return true;}
 $enabled=$helper!==null?$helper==='1':tour_stay_has_multiple($id);
 if(!$enabled||!array_key_exists($key,$_POST))return true;
 $raw=wp_unslash($_POST[$key]);
 // Empty native inputs are intentional only when the enabled repeater was submitted.
 if($raw===''||$raw===[])$rows=[];
 else $rows=tour_stay_stage_normalize($raw);
 if(is_wp_error($rows)){tour_stay_stage_notice($rows);return true;}
 $valid=tour_stay_stage_validate($id,$rows,$_POST['related_package_term_id']??null);
 if(is_wp_error($valid)){tour_stay_stage_notice($valid);return true;}
 if($valid===[])delete_post_meta($id,$key);
 else update_post_meta($id,$key,$valid);
 return true;
}
add_filter('cx_post_meta/pre_process_key/_booking_experience_stay_stages_v1',__NAMESPACE__.'\\tour_stay_native_save',10,5);
foreach(['accommodation_assignment_mode'=>['manual','auto'],'has_multiple_accommodation_stages'=>['0','1'],'prop_use_in_tour_rate_generation'=>['0','1']] as $meta_key=>$allowed){
 add_filter('cx_post_meta/pre_process_key/'.$meta_key,static function($processed,$id,$key)use($allowed){
  if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return true;
  if(get_post_type($id)==='tour-rates'&&!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
  if(!array_key_exists($key,$_POST))return true;
  $value=wp_unslash($_POST[$key]);
  if(!is_string($value)||!in_array($value,$allowed,true)){tour_stay_stage_notice('tour_accommodation_setting_invalid');return true;}
  // Do not activate an invalid new plan while preserving the last valid plan.
  if($key==='has_multiple_accommodation_stages'&&$value==='1'&&isset($_POST['_booking_experience_stay_stages_v1'])){
   $raw=wp_unslash($_POST['_booking_experience_stay_stages_v1']);
   $rows=$raw===''?[]:tour_stay_stage_normalize($raw);
   if(is_wp_error($rows)||($rows&&is_wp_error(tour_stay_stage_validate($id,$rows,$_POST['related_package_term_id']??null))))return true;
  }
  update_post_meta($id,$key,$value);return true;
 },10,3);
}

/** A new Rate has no existing Property relation to fall back on. */
function tour_stay_source_property_eligible(int $rate,int $property,int $tier):bool {
 if($rate)return tour_stay_property_package_allowed($rate,$property,$tier);
 if(!$tier||get_post_type($property)!=='properties'||get_post_status($property)!=='publish'||!get_term($tier,'package_levels') instanceof \WP_Term)return false;
 $terms=wp_get_object_terms($property,'package_levels',['fields'=>'ids']);return is_array($terms)&&in_array($tier,array_map('intval',$terms),true);
}
/** One native non-hotel assignment projection, independent of Stage Guard review. */
function tour_stay_nonhotel_source_assignment(int $tour,int $tier,string $date,array $original,array $binding,int $rate=0):array|\WP_Error {
 if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish'||$tier<1)return new \WP_Error('typed_assignment_parent_scope_invalid');
 $pre='MAD4B_Package_Commercial_Cost_Preflight_V1';$bridge='MAD4B_Transport_Cost_Bridge_V1';
 if(!is_callable([$pre,'nonHotelReference'])||!is_callable([$bridge,'stage_date']))return new \WP_Error('typed_assignment_native_provider_missing');
 $kind=$original['lodging_kind']??null;$key=$original['stage_key']??null;$day=(int)($original['source_day_start']??0);$nights=(int)($original['nights']??0);$offset=$day-1;
 if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||$day<1||$nights<1||$nights>30||($binding['stage_key']??null)!==$key||($binding['lodging_kind']??null)!==$kind||(int)($binding['source_day_start']??0)!==$day||(int)($binding['nights']??0)!==$nights)return new \WP_Error('typed_assignment_stage_review_invalid');
 $service=$bridge::stage_date($date,$offset);if(is_wp_error($service)||$service==='')return new \WP_Error('typed_assignment_service_date_invalid');
 $row=['key'=>$key,'label'=>$key,'stage_kind'=>$kind,'day_offset'=>$offset,'nights'=>$nights,'traveler_group'=>'all','destination_term_id'=>0,'properties'=>[],'transport_ids'=>[],'price_policy'=>'inquiry','service_date'=>$service];$sailingEvidence=null;
 if($kind==='sleeper_train'){
   if($nights!==1||!empty($binding['selected_property_id']))return new \WP_Error('typed_assignment_rail_scope_invalid');
   $ref=$pre::nonHotelReference($tour,$tier,$original,$binding,['start_date'=>$date,'adults'=>2,'children'=>0,'infants'=>0,'currency'=>'EGP']);
   $train=(int)($binding['selected_train_id']??0);$line=$ref['line_id']??null;$seg=$ref['segment']??[];$board=$seg['boarding_station_id']??null;$arrival=$seg['arrival_station_id']??null;
   if(!$train||!current_user_can('edit_post',$train)||($ref['status']??null)!=='rail_dated_sector_cost_reference_only'||($ref['train_id']??null)!==$train||($ref['service_date']??null)!==$service||!is_int($line)||$line<1||!is_int($board)||!is_int($arrival)||$board<1||$arrival<1||$board===$arrival||!in_array($ref['cabin_class']??null,['Standard','Elite'],true)||($ref['cabin_class']??null)!==($binding['selected_train_cabin_class']??null))return new \WP_Error('typed_assignment_rail_sector_unverified');
   $row['transport_ids']=[$train];$row['route_line_id']=$line;$row['boarding_station_id']=$board;$row['arrival_station_id']=$arrival;$row['cabin_class']=$ref['cabin_class'];
  }elseif($kind==='cruise'){
   $runs='MAD4B_Property_Cruise_Runs_V1';
   if(!is_callable([$runs,'sailings'])||!is_callable([$runs,'isCruise'])||!function_exists(__NAMESPACE__.'\\booking_experience_stay_context'))return new \WP_Error('typed_assignment_cruise_provider_missing');
   $vessel=(int)($binding['selected_vessel_id']??0);$unit=(int)($binding['selected_cabin_unit_id']??0);$program=$binding['cruise_program']??null;
   if(!is_array($program)||!$vessel||!$unit||!current_user_can('edit_post',$vessel)||!current_user_can('edit_post',$unit)||!$runs::isCruise($vessel)||!tour_stay_source_property_eligible($rate,$vessel,$tier)||is_wp_error(booking_experience_stay_context($vessel,$unit)))return new \WP_Error('typed_assignment_cruise_cabin_unverified');
   $pid=(int)($program['program_term_id_en']??0);$fromPort=$program['route_from']??null;$toPort=$program['route_to']??null;$variant=$program['route_variant']??'';
   if(!$pid||!get_term($pid,'programs') instanceof \WP_Term||(int)($program['nights']??0)!==$nights||empty($program['source_first_and_last_days_direction_checked'])||!is_string($fromPort)||$fromPort===''||!is_string($toPort)||$toPort===''||!is_string($variant)||(!empty($binding['selected_property_id'])&&(int)$binding['selected_property_id']!==$vessel)||(!empty($program['vessel_id'])&&(int)$program['vessel_id']!==$vessel)||(!empty($program['cabin_unit_id'])&&(int)$program['cabin_unit_id']!==$unit))return new \WP_Error('typed_assignment_cruise_program_unverified');
   // The existing preflight validates the native Program duration, tier, and direction even when cost is missing.
   $ref=$pre::nonHotelReference($tour,$tier,$original,$binding,['start_date'=>$date,'adults'=>2,'children'=>0,'infants'=>0,'currency'=>'EGP']);
   if(($ref['schedule_confirmed']??null)!==true||($ref['vessel_id']??null)!==$vessel||($ref['cabin_unit_id']??null)!==$unit||($ref['program_id']??null)!==$pid||($ref['service_date']??null)!==$service)return new \WP_Error('typed_assignment_cruise_schedule_unverified');
   $sail=$runs::sailings($vessel,$pid,$service,['from'=>$fromPort,'to'=>$toPort,'variant'=>$variant]);$matches=$sail['matches']??[];
   if(!is_array($matches)||count($matches)!==1||!empty($sail['reviews']))return new \WP_Error('typed_assignment_cruise_schedule_unverified');
   $run=$matches[0];$runKey=$run['run_key']??null;
   if(!is_string($runKey)||!preg_match('/^[a-z0-9_-]{1,100}$/D',$runKey)||($run['property_id']??null)!==$vessel||($run['program_term_id']??null)!==$pid||($run['departure_date']??null)!==$service||($run['operator_schedule_status']??null)!=='operator_confirmed'||($run['operator_evidence_present']??null)!==true||!empty($run['exceptions']['issues'])||!empty($run['exceptions']['cancelled']))return new \WP_Error('typed_assignment_cruise_schedule_unverified');
   $row['properties']=[$vessel];$row['unit_ids']=[$unit];$row['cruise_program_id']=$pid;$row['sailing_run_key']=$runKey;$row['sailing_date']=$service;
   // Bind the exact schedule observation into the preview digest, including time changes.
   $sailingEvidence=hash('sha256',wp_json_encode([$run,get_post_meta($vessel,$runs::RUNS,true),get_post_meta($vessel,$runs::EXCEPTIONS,true)]));
  }else return new \WP_Error('typed_assignment_stage_kind_invalid');
 return ['row'=>$row,'sailing_evidence_sha256'=>$sailingEvidence];
}

/** Shared source-only projection for the existing manual draft writer and native generator. */
function tour_stay_source_assignment(int $tour,int $tier,string $date,int $rate=0):array|\WP_Error {
 if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish'||$tier<1)return new \WP_Error('typed_assignment_parent_scope_invalid');
 if($rate&&(!current_user_can('edit_post',$rate)||(int)get_post_meta($rate,'related_tour_id',true)!==$tour||(int)get_post_meta($rate,'related_package_term_id',true)!==$tier))return new \WP_Error('typed_assignment_parent_scope_invalid');
 $guard='MAD4B_Package_Stage_Rate_Guard_V1';$admission='MAD4B_Package_Supplier_Admission_V1';$pre='MAD4B_Package_Commercial_Cost_Preflight_V1';$bridge='MAD4B_Transport_Cost_Bridge_V1';
 foreach([[$guard,'review'],[$admission,'sourceStages'],[$pre,'nonHotelReference'],[$bridge,'stage_date']] as $cb)if(!is_callable($cb))return new \WP_Error('typed_assignment_native_provider_missing');
 $plan=get_post_meta($tour,$guard::SOURCE,true);$links=get_post_meta($tour,$guard::BINDINGS,true);$bindings=$admission::sourceStages($tour,$plan,$links);if(is_wp_error($bindings))return $bindings;
 if(count($bindings)>20)return new \WP_Error('typed_assignment_stage_limit');
 $review=$guard::review($tour,$tier,$date,$date);
 if(($review['applies']??false)!==true||($review['source_tour_id']??null)!==$tour||($review['tier_id']??null)!==$tier||!in_array($tier,$review['effective_tier_ids']??[],true)||!is_string($review['source_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['source_digest']))return new \WP_Error('typed_assignment_source_scope_unverified');
 // Global source drift is never downgraded to an editorial draft issue.
 $stageKeys=array_column($bindings,'stage_key');foreach($review['blockers']??[] as $reason){if(!is_string($reason)||!in_array(explode(':',$reason,2)[0],$stageKeys,true))return new \WP_Error('typed_assignment_source_scope_unverified');}
 $by=[];foreach($review['stages']??[] as $item){$key=$item['key']??null;if(!is_string($key)||isset($by[$key]))return new \WP_Error('typed_assignment_stage_review_invalid');$by[$key]=$item;}
 if(count($by)!==count($bindings))return new \WP_Error('typed_assignment_stage_review_invalid');
 $originals=array_column($plan['stages'],null,'stage_key');$rows=[];$hasNonHotel=false;$sailingEvidence=[];
 foreach($bindings as $binding){$key=$binding['stage_key'];$kind=$binding['lodging_kind'];$r=$by[$key]??[];$offset=$binding['source_day_start']-1;$nights=$binding['nights'];
  if(!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||($r['kind']??null)!==$kind||($r['day_start']??null)!==$offset+1||($r['nights']??null)!==$nights)return new \WP_Error('typed_assignment_stage_review_invalid');
  $service=$bridge::stage_date($date,$offset);if(is_wp_error($service)||$service==='')return new \WP_Error('typed_assignment_service_date_invalid');
  $row=['key'=>$key,'label'=>$key,'stage_kind'=>$kind,'day_offset'=>$offset,'nights'=>$nights,'traveler_group'=>'all','destination_term_id'=>0,'properties'=>[],'transport_ids'=>[],'price_policy'=>'inquiry','service_date'=>$service];
  if(in_array($kind,['hotel','resort'],true)){
   $allowed=['stage_supplier_cost_receipt_missing','stage_supplier_rate_not_verified','stage_supplier_rate_period_uncovered','stage_property_standard_party_cost_receipt_recheck_required'];
   if(array_diff($r['blocked']??[],array_merge($allowed,$r['hotel_cost_receipt_review']['blockers']??[])))return new \WP_Error('typed_assignment_hotel_scope_unverified');
   $id=(int)($binding['selected_property_id']??0);$units=array_values(array_unique(array_map('intval',$binding['bookable_unit_ids']??[])));
   if(!$id||!current_user_can('edit_post',$id)||$id!==($r['selected_property_id']??null)||!in_array($id,$r['eligible_property_ids']??[],true)||$units!==($r['selected_unit_ids']??null)||!tour_stay_source_property_eligible($rate,$id,$tier)||!function_exists(__NAMESPACE__.'\\booking_experience_stay_context'))return new \WP_Error('typed_assignment_hotel_scope_unverified');
   foreach($units as $unit)if(!current_user_can('edit_post',$unit)||is_wp_error(booking_experience_stay_context($id,$unit)))return new \WP_Error('typed_assignment_hotel_unit_unverified');
   $row['properties']=[$id];$row['unit_ids']=$units;
  }else{
   $part=tour_stay_nonhotel_source_assignment($tour,$tier,$date,$originals[$key],$binding,$rate);if(is_wp_error($part))return $part;
   $row=$part['row'];if($part['sailing_evidence_sha256']!==null)$sailingEvidence[$key]=$part['sailing_evidence_sha256'];$hasNonHotel=true;
  }
  $rows[]=$row;
 }
 if(!$hasNonHotel)return new \WP_Error('typed_assignment_use_existing_hotel_editor');
 if(get_post_meta($tour,$guard::SOURCE,true)!==$plan||get_post_meta($tour,$guard::BINDINGS,true)!==$links)return new \WP_Error('typed_assignment_source_changed');
 return ['tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$date,'source_digest'=>$review['source_digest'],'source_records_sha256'=>hash('sha256',wp_json_encode([$plan,$links])),'sailing_evidence_sha256'=>$sailingEvidence,'rows'=>$rows,'commercially_approved'=>false,'checkout_ready'=>false];
}

/** Native draft assignment from saved source selections; no price or sale activation. */
function tour_stay_draft_source_assignment(int $rate):array|\WP_Error {
 if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$rate)||get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='draft'||(string)get_post_meta($rate,'stop_sale',true)!=='1'||(string)get_post_meta($rate,'avilabile_status',true)!=='0')return new \WP_Error('typed_assignment_requires_stopped_draft');
 if(get_post_meta($rate,'_shared_generated_rate_key',true)!==''||get_post_meta($rate,'related_program_term_id',true)!=='')return new \WP_Error('typed_assignment_existing_generator_or_program_scope');
 $tour=(int)get_post_meta($rate,'related_tour_id',true);$tier=(int)get_post_meta($rate,'related_package_term_id',true);
 if(!$tour||!$tier||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish'||!current_user_can('edit_post',$tour))return new \WP_Error('typed_assignment_parent_scope_invalid');
 $from=get_post_meta($rate,'tour_rate_start_date',true);$to=get_post_meta($rate,'tour_rate_end_date',true);
 if(!is_scalar($from)||!ctype_digit((string)$from)||(int)$from<1||(int)$from%86400!==0||(string)$from!==(string)$to)return new \WP_Error('typed_assignment_exact_departure_required');
 $date=gmdate('Y-m-d',(int)$from);
 $projection=tour_stay_source_assignment($tour,$tier,$date,$rate);if(is_wp_error($projection))return $projection;
 $stored=get_post_meta($rate,'_booking_experience_stay_stages_v1',false);
 if(!is_array($stored)||count($stored)>1||(count($stored)===1&&(!is_array($stored[0])||!$stored[0])))return new \WP_Error('typed_assignment_storage_review_required');
 $out=['contract'=>'mad4b.tour-stay-draft-source-assignment.v1','rate_id'=>$rate,'previous_rows_sha256'=>hash('sha256',wp_json_encode($stored))]+$projection;
 $out['plan_sha256']=hash('sha256',wp_json_encode($out));return $out;
}
/** Explicit save of the freshly re-derived draft plan, using the original stage field. */
function tour_stay_save_draft_source_assignment(int $rate,string $expected):array|\WP_Error {
 if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$rate))return new \WP_Error('typed_assignment_save_denied');
 $lock='mad4b_tour_stay_draft_assignment_'.$rate;if(!add_option($lock,'locked','',false))return new \WP_Error('typed_assignment_busy');
 try{
  $plan=tour_stay_draft_source_assignment($rate);if(is_wp_error($plan))return $plan;
  if(!hash_equals($expected,$plan['plan_sha256']))return new \WP_Error('typed_assignment_plan_changed');
  $key='_booking_experience_stay_stages_v1';$old=get_post_meta($rate,$key,false);
  if(hash('sha256',wp_json_encode($old))!==$plan['previous_rows_sha256']||get_post_status($rate)!=='draft'||(string)get_post_meta($rate,'stop_sale',true)!=='1'||(string)get_post_meta($rate,'avilabile_status',true)!=='0')return new \WP_Error('typed_assignment_draft_changed');
  $guard='MAD4B_Package_Stage_Rate_Guard_V1';$tour=$plan['tour_id'];
  if((int)get_post_meta($rate,'related_tour_id',true)!==$tour||(int)get_post_meta($rate,'related_package_term_id',true)!==$plan['tier_id']||get_post_meta($rate,'_shared_generated_rate_key',true)!==''||get_post_meta($rate,'related_program_term_id',true)!==''||hash('sha256',wp_json_encode([get_post_meta($tour,$guard::SOURCE,true),get_post_meta($tour,$guard::BINDINGS,true)]))!==$plan['source_records_sha256'])return new \WP_Error('typed_assignment_source_changed');
  $ts=(string)strtotime($plan['departure'].' 00:00:00 UTC');if((string)get_post_meta($rate,'tour_rate_start_date',true)!==$ts||(string)get_post_meta($rate,'tour_rate_end_date',true)!==$ts)return new \WP_Error('typed_assignment_draft_changed');
  if($old===[$plan['rows']])return ['status'=>'unchanged','rate_id'=>$rate,'checkout_ready'=>false];
  $ok=$old?update_post_meta($rate,$key,$plan['rows'],$old[0]):add_post_meta($rate,$key,$plan['rows'],true);
  if(!$ok||get_post_meta($rate,$key,false)!==[$plan['rows']])return new \WP_Error('typed_assignment_readback_failed');
  return ['status'=>'saved_draft_references','rate_id'=>$rate,'stage_count'=>count($plan['rows']),'checkout_ready'=>false];
 }finally{delete_option($lock);}
}

function tour_stay_native_fields(){
 $child=static function($name,$title,$type,$extra=[]) {return array_merge(['name'=>$name,'title'=>$title,'type'=>$type,'options_source'=>'manual'],$extra);};
 $boolean=static function($name,$title,$extra=[]){return array_merge(['name'=>$name,'title'=>$title,'object_type'=>'field','type'=>'radio','options_source'=>'glossary','glossary_id'=>'321','default_val'=>'0','width'=>'50%','show_in_rest'=>false],$extra);};
 $defs=[
  'mode'=>$child('accommodation_assignment_mode','Accommodation Assignment Mode','select',['object_type'=>'field','default_val'=>'manual','width'=>'50%','options'=>[['key'=>'manual','value'=>'Manual custom rate'],['key'=>'auto','value'=>'Automatic generated rate']],'description'=>'Manual rates use authored hotels. Automatic generation discovers opted-in hotels in the linked tour destinations; stage dates and nights still require itinerary inputs.']),
  'helper'=>$boolean('has_multiple_accommodation_stages','Has Multiple Accommodation Stages'),
  'property'=>$boolean('prop_use_in_tour_rate_generation','Use in Tour Rate Generation',['description'=>'Explicit opt-in for hotel discovery during automatic Tour Rate generation. Default False.']),
  'stages'=>[
   'name'=>'_booking_experience_stay_stages_v1','title'=>'Accommodation Stages','object_type'=>'field','type'=>'repeater','width'=>'100%',
   'options'=>[],'options_source'=>'manual','repeater_save_separate'=>false,'repeater_title_field'=>'label','show_in_rest'=>false,
   'conditional_logic'=>true,'conditional_relation'=>'AND','conditions'=>[['field'=>'has_multiple_accommodation_stages','operator'=>'equal','value'=>'1','values'=>[]]],
   'description'=>'One row per itinerary stay. Key must remain stable when rows move. Alternative hotels within a row are OR choices; distinct rows are separate stays. Clearing all rows while enabled makes the plan incomplete.',
   'repeater-fields'=>[
    $child('key','Stable stage key','text'),$child('label','Stage label','text'),
    $child('day_offset','Day offset from departure','number',['min_value'=>0,'max_value'=>365,'step_value'=>1]),
    $child('nights','Nights','number',['min_value'=>1,'max_value'=>90,'step_value'=>1]),
    $child('traveler_group','Traveler group','text',['default_val'=>'all']),
    $child('destination_term_id','Destination term ID','number',['min_value'=>0,'step_value'=>1]),
    $child('properties','Alternative hotels (OR)','posts',['search_post_type'=>['properties'],'is_multiple'=>true]),
    $child('price_policy','Pricing policy','select',['default_val'=>'inquiry','options'=>[['key'=>'inquiry','value'=>'Inquiry'],['key'=>'included','value'=>'Included'],['key'=>'additional','value'=>'Additional']]]),
    $child('transport_ids','Linked internal transportation','posts',['search_post_type'=>['transportations'],'is_multiple'=>true]),
   ],
  ],
 ];
 $index=827100;
 foreach($defs as &$def){$def['id']=++$index;$def['isNested']=false;
  if(isset($def['repeater-fields']))foreach($def['repeater-fields'] as &$child)$child['id']=++$index;
 }unset($def,$child);
 return $defs;
}
/** Explicit installer; no automatic database mutation on normal requests. */
function tour_stay_install_native_fields($backup_dir){
 if(!defined('BOOKING_EXPERIENCE_INSTALL_NATIVE_FIELDS')||!BOOKING_EXPERIENCE_INSTALL_NATIVE_FIELDS)
  return new \WP_Error('tour_stage_install_not_authorized');
 global $wpdb;
 $defs=tour_stay_native_fields();
 foreach([328=>['tour-rates',['mode','helper','stages']],26=>['properties',['property']]] as $id=>$spec){
  $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jet_post_types WHERE id=%d",$id),ARRAY_A);
  if(!$row||$row['slug']!==$spec[0])return new \WP_Error('tour_stage_definition_mismatch');
  $backup=rtrim($backup_dir,'/').'/jet-definition-'.$id.'.json';
  if(!file_exists($backup)&&file_put_contents($backup,wp_json_encode($row,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false)return new \WP_Error('tour_stage_backup_failed');
  $fields=maybe_unserialize($row['meta_fields']);
  if(!is_array($fields))return new \WP_Error('tour_stage_definition_invalid');
  foreach($fields as &$field){
   if($id===328&&($field['name']??'')==='related_properties_id'){
    $conditions=$field['conditions']??[];
    $conditions=array_values(array_filter($conditions,static function($c){return ($c['field']??'')!=='has_multiple_accommodation_stages';}));
    $conditions[]=['field'=>'has_multiple_accommodation_stages','operator'=>'not_equal','value'=>'1','values'=>[]];
    $field['conditions']=$conditions;$field['conditional_logic']=true;$field['conditional_relation']='AND';
   }
  }unset($field);
  foreach($spec[1] as $k){
   $def=$defs[$k];$found=false;
   foreach($fields as &$field)if(($field['name']??'')===$def['name']){$field=array_merge($field,$def);$found=true;}unset($field);
   if(!$found)$fields[]=$def;
  }
  jet_engine()->cpt->data->update_item_in_db(['id'=>$id,'meta_fields'=>$fields]);
 }
 return true;
}

