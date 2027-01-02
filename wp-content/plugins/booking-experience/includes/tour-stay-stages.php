<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Explicit stage plan stored on Tour Rate; legacy OR remains authoritative if absent. */
function tour_stay_stage_validate($rate_id,$rows,$package_override=null){
 $rate_id=absint($rate_id);
 if(get_post_type($rate_id)!=='tour-rates'||!in_array(get_post_status($rate_id),['publish','draft','pending','private'],true))
  return new \WP_Error('tour_stage_rate_unpublished');
 if(!is_array($rows)||count($rows)>20)return new \WP_Error('tour_stage_list_invalid');
 $seen=[];$output=[];
 foreach($rows as $r){
  if(!is_array($r)||array_diff(array_keys($r),[
   'key','label','day_offset','nights','traveler_group','destination_term_id',
   'properties','price_policy','transport_ids']))return new \WP_Error('tour_stage_fields_invalid');
  $key=$r['key']??'';$group=$r['traveler_group']??'all';
  if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||isset($seen[$key]))
   return new \WP_Error('tour_stage_key_duplicate_or_invalid');
  if(!is_string($group)||!preg_match('/^[a-z0-9_-]{1,35}$/D',$group))
   return new \WP_Error('tour_stage_group_invalid');
  $offset=filter_var($r['day_offset']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>365]]);
  $nights=filter_var($r['nights']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>90]]);
  if($offset===false||$offset===null||$nights===false||$nights===null||$offset+$nights>366)
   return new \WP_Error('tour_stage_calendar_invalid');
  $choices=$r['properties']??null;
  $has_transport_choices=is_array($r['transport_ids']??null)&&!empty($r['transport_ids']);
  if(!is_array($choices)||(!$choices&&!$has_transport_choices)||count($choices)>30)return new \WP_Error('tour_stage_property_choices_invalid');
  $ids=[];
  foreach($choices as $id){
   if(!is_numeric($id)||!ctype_digit((string)$id)||!($id=absint($id))||
      get_post_type($id)!=='properties'||get_post_status($id)!=='publish'||in_array($id,$ids,true))
    return new \WP_Error('tour_stage_property_unverified');
   if(!tour_stay_property_package_allowed($rate_id,$id,$package_override))return new \WP_Error('tour_stage_property_package_not_allowed');
   $ids[]=$id;
  }
  $destination=absint($r['destination_term_id']??0);
  if($destination && !get_term($destination,'destinations') instanceof \WP_Term)
   return new \WP_Error('tour_stage_destination_invalid');
  $transport=$r['transport_ids']??[];
  if(!is_array($transport)||count($transport)>15)return new \WP_Error('tour_stage_transports_invalid');
  $transport_allowed=[];
  // Authoring validates linked published transports without requiring a published rate.
  // Public plan resolution below retains its published-rate and service-channel gates.
  $tour_id=absint(get_post_meta($rate_id,'related_tour_id',true));
  if($transport && get_post_type($tour_id)!=='tours-and-activities')
   return new \WP_Error('tour_stage_tour_invalid');
  foreach([
   ['tour_vehicles_transport_status','vehicles_transport_services'],
   ['tour_train_transport_status','train_transport_services'],
   ['tour_air_transport_status','air_transport_services'],
  ] as $keys){
   if((string)get_post_meta($tour_id,$keys[0],true)!=='1')continue;
   $linked=get_post_meta($tour_id,$keys[1],true);
   if(is_scalar($linked)&&$linked!=='')$linked=[$linked];
   foreach(is_array($linked)?$linked:[] as $id)
    if(is_scalar($id)&&ctype_digit((string)$id)&&get_post_type((int)$id)==='transportations'&&get_post_status((int)$id)==='publish')
     $transport_allowed[]=(int)$id;
  }
  $transports=[];
  foreach($transport as $transport_id){
   if(!ctype_digit((string)$transport_id)||!in_array((int)$transport_id,$transport_allowed,true)||
      in_array((int)$transport_id,$transports,true))
    return new \WP_Error('tour_stage_transport_not_linked');
   $transports[]=(int)$transport_id;
  }
  $policy=$r['price_policy']??'inquiry';
  if(!in_array($policy,['inquiry','included','additional'],true))
   return new \WP_Error('tour_stage_price_policy_invalid');
  $label=$r['label']??$key;
  if(!is_string($label)||trim($label)===''||mb_strlen($label)>110)
   return new \WP_Error('tour_stage_label_invalid');
  $seen[$key]=true;
  $output[]=['key'=>$key,'label'=>sanitize_text_field($label),
   'day_offset'=>$offset,'nights'=>$nights,'traveler_group'=>$group,
   'destination_term_id'=>$destination,'properties'=>$ids,'transport_ids'=>$transports,'price_policy'=>$policy];
 }
 // Parallel legs may overlap if travel groups differ. Same group's two hotel
 // stays on the same night would double bill/allocate rooms: reject.
 foreach($output as $a=>$left)foreach($output as $b=>$right){
  if($b<=$a||($left['traveler_group']!==$right['traveler_group']&&$left['traveler_group']!=='all'&&$right['traveler_group']!=='all'))continue;
  if($left['day_offset']<$right['day_offset']+$right['nights']&&
    $right['day_offset']<$left['day_offset']+$left['nights'])
   return new \WP_Error('tour_stage_same_group_night_overlap');
 }
 return $output;
}
/** A legacy reader cannot safely interpret a typed itinerary as hotel-only choices. */
function tour_stay_has_typed_rows($rows):bool {
 if(!is_array($rows))return false;
 foreach($rows as $row)if(is_array($row)&&array_intersect(array_keys($row),['stage_kind','unit_ids','cruise_program_id','sailing_run_key','sailing_date','route_line_id','boarding_station_id','arrival_station_id','cabin_class','service_date']))return true;
 return false;
}
function tour_stay_legacy_editor_compatible($rate_id):bool {
 return !tour_stay_has_typed_rows(get_post_meta($rate_id,'_booking_experience_stay_stages_v1',true));
}
/** Staff readback of saved stage references, not an assignment or commercial validator. */
function tour_stay_stage_inspection(int $rate_id):array|\WP_Error {
 if(get_post_type($rate_id)!=='tour-rates'||!in_array(get_post_status($rate_id),['publish','draft','pending','private'],true)||!current_user_can('edit_post',$rate_id))return new \WP_Error('tour_stage_inspection_forbidden','Stage inspection unavailable',['status'=>403]);
 $tour=(int)get_post_meta($rate_id,'related_tour_id',true);
 if($tour<1||get_post_type($tour)!=='tours-and-activities'||!current_user_can('edit_post',$tour))return new \WP_Error('tour_stage_inspection_forbidden','Stage inspection unavailable',['status'=>403]);
 $saved=get_post_meta($rate_id,'_booking_experience_stay_stages_v1',true);
 if($saved==='')$saved=[];
 if(!is_array($saved)||count($saved)>20)return new \WP_Error('tour_stage_inspection_invalid','Stage records require review',['status'=>422]);
 $typed=tour_stay_has_typed_rows($saved);$rows=[];$seen=[];
 $integer=static fn($v,$min,$max)=>is_int($v)||is_string($v)?filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]):false;
 $date=static function($v){if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return null;$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('UTC'));return $d&&$d->format('Y-m-d')===$v?$v:null;};
 $refs=static function($values,$type,$max)use($integer){
  if(!is_array($values)||count($values)>$max)return null;$out=[];$seen=[];
  foreach($values as $value){$id=$integer($value,1,PHP_INT_MAX);if(!$id||isset($seen[$id]))return null;$seen[$id]=true;$out[]=['id'=>$id,'published_type_match'=>get_post_type($id)===$type&&get_post_status($id)==='publish'];}return $out;
 };
 foreach($saved as $raw){
  $row=['key'=>null,'kind'=>null,'day_offset'=>null,'nights'=>null,'service_date'=>null,'references'=>[],'issues'=>[]];
  if(!is_array($raw)){$row['issues'][]='stage_record_invalid';$rows[]=$row;continue;}
  $key=$raw['key']??null;if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||isset($seen[$key]))$row['issues'][]='stage_key_invalid_or_duplicate';else{$row['key']=$key;$seen[$key]=true;}
  $kind=$raw['stage_kind']??(tour_stay_has_typed_rows([$raw])?null:'legacy_hotel');
  if(!in_array($kind,['legacy_hotel','hotel','resort','cruise','sleeper_train'],true)){$row['issues'][]='stage_kind_invalid';$rows[]=$row;continue;}$row['kind']=$kind;
  $offset=$integer($raw['day_offset']??null,0,365);$nights=$integer($raw['nights']??null,1,90);
  if($offset===false||$nights===false||$offset+$nights>366)$row['issues'][]='stage_geometry_invalid';else{$row['day_offset']=$offset;$row['nights']=$nights;}
  if($kind!=='legacy_hotel'){$row['service_date']=$date($raw['service_date']??null);if(!$row['service_date'])$row['issues'][]='stage_service_date_invalid';}
  $allowed=['key','label','day_offset','nights','traveler_group','destination_term_id','properties','transport_ids','price_policy'];
  if($kind!=='legacy_hotel')$allowed=array_merge($allowed,['stage_kind','service_date','unit_ids']);
  if($kind==='cruise')$allowed=array_merge($allowed,['cruise_program_id','sailing_run_key','sailing_date']);
  if($kind==='sleeper_train')$allowed=array_merge($allowed,['route_line_id','boarding_station_id','arrival_station_id','cabin_class']);
  if(array_diff(array_keys($raw),$allowed))$row['issues'][]='stage_fields_outside_kind';
  foreach(['properties'=>['properties',30],'transport_ids'=>['transportations',15],'unit_ids'=>['units',30]] as $field=>[$type,$max]){
   $values=$refs($raw[$field]??[],$type,$max);if($values===null){$row['issues'][]=$field.'_invalid';continue;}$row['references'][$field]=$values;
   foreach($values as $value)if(!$value['published_type_match']){$row['issues'][]=$field.'_reference_unavailable';break;}
  }
  $properties=$row['references']['properties']??[];$transports=$row['references']['transport_ids']??[];$units=$row['references']['unit_ids']??[];
  if($kind==='sleeper_train'){
   if($properties||$units||count($transports)!==1||$nights!==1)$row['issues'][]='rail_stage_shape_invalid';
   foreach(['route_line_id'=>'train_line','boarding_station_id'=>'stations','arrival_station_id'=>'stations'] as $field=>$type){$value=$refs([$raw[$field]??null],$type,1);if($value===null||!$value[0]['published_type_match'])$row['issues'][]=$field.'_reference_unavailable';if($value!==null)$row['references'][$field]=$value;}
   if(isset($row['references']['boarding_station_id'][0]['id'],$row['references']['arrival_station_id'][0]['id'])&&$row['references']['boarding_station_id'][0]['id']===$row['references']['arrival_station_id'][0]['id'])$row['issues'][]='rail_station_pair_invalid';
   if(in_array($raw['cabin_class']??null,['Standard','Elite'],true))$row['cabin_class']=$raw['cabin_class'];else $row['issues'][]='rail_cabin_class_invalid';
  }elseif($kind==='cruise'){
   if(count($properties)!==1||count($units)>1)$row['issues'][]='cruise_stage_shape_invalid';
   $pid=$integer($raw['cruise_program_id']??null,1,PHP_INT_MAX);if(!$pid||!get_term($pid,'programs') instanceof \WP_Term)$row['issues'][]='cruise_program_reference_unavailable';else $row['cruise_program_id']=$pid;
   $run=$raw['sailing_run_key']??null;if(!is_string($run)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$run))$row['issues'][]='cruise_run_key_invalid';else $row['sailing_run_key']=$run;
   if(!$row['service_date']||$date($raw['sailing_date']??null)!==$row['service_date'])$row['issues'][]='cruise_sailing_date_mismatch';
  }elseif(!$properties)$row['issues'][]='hotel_property_missing';
  $rows[]=$row;
 }
 return ['contract'=>'mad4b.tour-stay-stage-inspection.v1','rate_id'=>$rate_id,'tour_id'=>$tour,'typed_rows_present'=>$typed,'source'=>'_booking_experience_stay_stages_v1','rows'=>$rows,'stage_count'=>count($rows),'inspection_only'=>true,'assignment_verified'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
}
function tour_stay_rate_plan($rate_id){
 $rate_id=absint($rate_id);
 if(!tour_stay_legacy_editor_compatible($rate_id))return new \WP_Error('tour_stay_typed_consumer_not_qualified');
 if((string)get_post_meta($rate_id,'has_properties',true)==='0')return new \WP_Error('tour_accommodation_disabled');
 if(!function_exists('shared_product_rate_related_options'))return new \WP_Error('tour_stage_provider_missing');
 $base=\shared_product_rate_related_options($rate_id);if(is_wp_error($base))return $base;
 $saved=get_post_meta($rate_id,'_booking_experience_stay_stages_v1',true);
 $multiple=tour_stay_has_multiple($rate_id);
 if($multiple){
  if(!is_array($saved)||!$saved)return new \WP_Error('tour_stage_list_required');
  $parsed=tour_stay_stage_validate($rate_id,$saved);
  if(is_wp_error($parsed))return $parsed;
  return ['schema'=>1,'rate_id'=>$rate_id,'tour_id'=>(int)get_post_meta($rate_id,'related_tour_id',true),
   'mode'=>'multi_stage','stages'=>$parsed,'legacy_or_preserved'=>true,'checkout_ready'=>false];
 }
 // When no stages exist, one OR choice is the unaltered default, with no
 // invented nights or room allocation.
 return ['schema'=>1,'rate_id'=>$rate_id,'tour_id'=>(int)get_post_meta($rate_id,'related_tour_id',true),
  'mode'=>'simple_or','relationship'=>'OR','max_selected'=>1,
  'price_policy'=>(string)get_post_meta($rate_id,'_booking_experience_simple_stay_price_policy_v1',true)==='included'?'included':'inquiry',
  'properties'=>array_values(array_filter(array_column($base['properties'],'id'),static function($id)use($rate_id){return tour_stay_property_package_allowed($rate_id,$id);})),
  'stages'=>[],'checkout_ready'=>false];
}
