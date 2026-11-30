<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Passenger-facing route presentation. Schedule/stop times are NOT live timetable authority. */
function transport_itinerary_post_id($id){
 $id=absint($id);return get_post_type($id)==='transportations'&&get_post_status($id)==='publish'?$id:0;
}
function transport_itinerary_mode($id){
 if(!transport_itinerary_post_id($id))return null;
 $flight=(string)get_post_meta($id,'trans_flight_number',true);
 $air=get_post_meta($id,'trans_plain_transit',true);
 $train=(string)get_post_meta($id,'trans_train_number',true);
 $line=get_post_meta($id,'trans_train_line_id',true);
 $stops=get_post_meta($id,'trans_train_stops',true);
 if($flight!==''||(is_array($air)&&$air)||get_post_meta($id,'trans_air_type_details',true)!=='')return 'air';
 if($train!==''||absint($line)||(is_array($stops)&&$stops))return 'rail';
 $vehicleStops=get_post_meta($id,'trans_shared_vehicle_stops',true);
 $vehicleLine=absint(get_post_meta($id,'trans_shared_vehicle_line_id',true));
 $category=absint(get_post_meta($id,'trans_type',true));
 if((is_array($vehicleStops)&&$vehicleStops)||$vehicleLine||in_array($category,[571,572,573],true))return 'bus';
 return null;
}
function transport_itinerary_station($id){
 $id=absint($id);
 if(!$id||get_post_type($id)!=='stations'||get_post_status($id)!=='publish')return null;
 $localized=apply_filters('wpml_object_id',$id,'stations',true);
 if($localized&&get_post_type($localized)==='stations')$id=(int)$localized;
 $name=trim(wp_strip_all_tags(get_the_title($id)));
 return $name!==''?['id'=>$id,'name'=>$name,'code'=>(string)get_post_meta($id,'station_code',true)]:null;
}
/** Existing Shared Vehicle Line references can point to Stations or Properties. */
function transport_itinerary_stop_place($id,$kind){
 $id=absint($id);
 if($kind!=='bus'||get_post_type($id)!=='properties')return transport_itinerary_station($id);
 if(get_post_status($id)!=='publish')return null;
 $localized=apply_filters('wpml_object_id',$id,'properties',true);
 if($localized&&get_post_type($localized)==='properties')$id=absint($localized);
 $name=trim(wp_strip_all_tags(get_the_title($id)));
 return $name!==''?['id'=>$id,'name'=>$name,'code'=>'property:'.$id]:null;
}
function transport_itinerary_stops($raw,$kind){
 if(!is_array($raw))return [];
 if(count($raw)>100)return [];
 $rows=[];
 foreach($raw as $row){
  if(!is_array($row))continue;
  $ids=$row[$kind==='air'?'airport_id':'station_id']??0;
  if(!is_array($ids))$ids=[$ids];
  if(count($ids)>8)continue;
  $number=filter_var($row['sort_num']??null,FILTER_VALIDATE_INT);
  if($number===false||$number<0||$number>1000)continue;
  $time=(string)($row['time']??'');
  foreach($ids as $offset=>$rawId){
   $station=transport_itinerary_stop_place($rawId,$kind);
   if(!$station)continue;
   $rows[]=['sequence'=>$number,'subsequence'=>$offset,'station'=>$station,
    'time'=>preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)?$time:null];
  }
 }
 usort($rows,static fn($a,$b)=>($a['sequence']<=>$b['sequence']) ?: ($a['subsequence']<=>$b['subsequence']));
 $out=[];$seen=[];
 foreach($rows as $row){$code=$row['station']['code']?:'id-'.$row['station']['id'];
  if($kind!=='bus'&&isset($seen[$code]))continue;
  $seen[$code]=true;$out[]=$row;
 }
 return $out;
}
function transport_itinerary_data($transport_id){
 $id=transport_itinerary_post_id($transport_id);
 if(!$id)return new \WP_Error('transport_itinerary_missing');
 $mode=transport_itinerary_mode($id);
 if(!$mode)return new \WP_Error('transport_itinerary_mode_unsupported');
 $from=transport_itinerary_station(get_post_meta($id,'trans_from_station_id',true));
 $to=transport_itinerary_station(get_post_meta($id,'trans_to_station_id',true));
 $fromLabel=$from['name']??null;$toLabel=$to['name']??null;
 $field=$mode==='air'?'trans_plain_transit':($mode==='bus'?'trans_shared_vehicle_stops':'trans_train_stops');
 $raw=get_post_meta($id,$field,true);
 $stops=transport_itinerary_stops($raw,$mode);
 $source='transportation_stops';
 if($mode==='bus'&&!$stops){
  $line=absint(get_post_meta($id,'trans_shared_vehicle_line_id',true));
  if($line&&in_array(get_post_type($line),['shared-vehicle-lines','shared-shuttle-lines'],true)&&get_post_status($line)==='publish'){
   $stops=transport_itinerary_stops(get_post_meta($line,'shared-vehicle-line_stops',true),'bus');
   $source='shared_vehicle_line_stops';
   if(!$from)$from=transport_itinerary_station(get_post_meta($line,'shared-vehicle-line_from_station',true));
   if(!$to)$to=transport_itinerary_station(get_post_meta($line,'shared-vehicle-line_to_station',true));
  }
 }
 if($mode==='rail'&&!$stops){
  $line=absint(get_post_meta($id,'trans_train_line_id',true));
  if($line&&get_post_type($line)==='train_line'){
   $stops=transport_itinerary_stops(get_post_meta($line,'train_line_stops',true),'rail');
   $source='train_line_stops';
  }
 }
 $first=$stops[0]['station']['name']??null;$last=$stops[count($stops)-1]['station']['name']??null;
 // Even when the stored stop order points in the opposite direction,
 // keep explicit product origin/destination and flag the mismatch.
 $routeOk=(!$from||!$stops||($from['code']?:$from['name'])===($stops[0]['station']['code']?:$first))&&
  (!$to||!$stops||($to['code']?:$to['name'])===($stops[count($stops)-1]['station']['code']?:$last));
 // Expose the shared native geographic identity without replacing a service's
 // own scheduled stops, segment endpoints or commercial availability.
 $lineRefs=[];$lineStatus='registry_unavailable';
 if(class_exists('MAD4B_Geographic_Route_Registry_V1',false)){
  $related=\MAD4B_Geographic_Route_Registry_V1::transportation_lines($id);
  if(is_wp_error($related))$lineStatus=$related->get_error_code();
  else{
   $lineStatus=$related?'native_lines_resolved':'no_native_line_reference';
   foreach($related as $r)$lineRefs[]=['line_id'=>$r['line_id'],'canonical_line_id'=>$r['canonical_line_id'],'mode'=>$r['mode'],'point_count'=>count($r['points']),'intermediate_stops_known'=>$r['intermediate_stops_known']];
  }
 }
 return ['transport_id'=>$id,'mode'=>$mode,'from'=>$from,'to'=>$to,'stops'=>$stops,
  'geographic_line_refs'=>$lineRefs,'geographic_line_status'=>$lineStatus,
  'source'=>$source,'direction_consistent'=>$routeOk,
  'identifier'=>$mode==='rail'?(string)get_post_meta($id,'trans_train_number',true):
    ($mode==='air'?(string)get_post_meta($id,'trans_flight_number',true):''),
  'operator'=>$mode==='rail'?(string)get_post_meta($id,'trans_train_operator',true):'',
  'schedule_verified'=>false,'availability_status'=>'not_checked','checkout_ready'=>false];
}
function transport_itinerary_markup($id){
 $data=transport_itinerary_data($id);if(is_wp_error($data))return '';
 $mode=match($data['mode']){'air'=>__('Flight route','woocommerce'),'rail'=>__('Train route','woocommerce'),'bus'=>__('Bus / Shuttle route','woocommerce')};
 ob_start();?>
 <section class="transport-itinerary" data-mode="<?php echo esc_attr($data['mode']);?>" data-transport-id="<?php echo (int)$id;?>">
  <h3><?php echo esc_html($mode);?><?php if($data['identifier']!==''):?> <span class="transport-itinerary-number"><?php echo esc_html($data['identifier']);?></span><?php endif;?></h3>
  <div class="transport-itinerary-endpoints">
   <div><small><?php esc_html_e('From','woocommerce');?></small><strong><?php echo esc_html($data['from']['name']??'—');?></strong></div>
   <span aria-hidden="true">→</span>
   <div><small><?php esc_html_e('To','woocommerce');?></small><strong><?php echo esc_html($data['to']['name']??'—');?></strong></div>
  </div>
  <?php if($data['stops']):?>
   <details class="transport-itinerary-stops">
    <summary><?php echo esc_html(sprintf(__('Show %d route stations / stops','woocommerce'),count($data['stops'])));?></summary>
    <ol>
     <?php foreach($data['stops'] as $row):?><li><span><?php echo esc_html($row['station']['name']);?></span></li><?php endforeach;?>
    </ol>
   </details>
  <?php else:?>
   <p class="transport-itinerary-inquiry"><?php esc_html_e('Intermediate stops are not provided. Ask for the detailed route.','woocommerce');?></p>
  <?php endif;?>
  <?php if(!$data['direction_consistent']):?><p class="transport-itinerary-issue"><?php esc_html_e('The saved station sequence needs review against the journey direction.','woocommerce');?></p><?php endif;?>
  <p class="transport-itinerary-notice"><?php esc_html_e('Route information is indicative. Departure/arrival times, fares and seat availability require confirmation with the transport provider.','woocommerce');?></p>
 </section>
 <?php return ob_get_clean();
}
add_shortcode('booking_transport_itinerary',static function($atts){
 $a=shortcode_atts(['transport_id'=>0],$atts);
 $id=absint($a['transport_id'])?:get_the_ID();
 if(!transport_itinerary_post_id($id))return '';
 if(function_exists('service_visible_in_current_page')&&!service_visible_in_current_page('transportations')&&!current_user_can('edit_posts'))return '';
 return transport_itinerary_markup($id);
});
add_action('wp_enqueue_scripts',static function(){
 if(!is_singular('transportations')&&!is_singular('tours-and-activities'))return;
 wp_register_style('booking-transport-itinerary',false,[], '0.7.3');
 wp_enqueue_style('booking-transport-itinerary');
 wp_add_inline_style('booking-transport-itinerary',
 '.transport-itinerary{margin:1rem 0;padding:1.25rem;border:1px solid #dbe1e8;border-radius:12px}.transport-itinerary-endpoints{display:flex;justify-content:space-between;gap:1rem;margin:1rem 0}.transport-itinerary-endpoints div{display:grid;gap:0.3rem;flex:1}.transport-itinerary-endpoints small{opacity:.75}.transport-itinerary-stops ol{padding-inline-start:1.4rem;max-height:26rem;overflow:auto}.transport-itinerary-stops li{padding:.4rem .25rem;border-bottom:1px solid #edf1f4}.transport-itinerary-notice,.transport-itinerary-issue{font-size:.875rem;opacity:.83}.transport-itinerary-issue{color:#a05e00}.transport-itinerary summary{cursor:pointer;font-weight:600}');
});
