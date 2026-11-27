<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Rate-specific journey stages. The legacy related_properties_id OR is untouched. */
add_action('add_meta_boxes_tour-rates',static function(){
 add_meta_box('tour-stay-composition','Accommodation authoring and transport policies',static function($post){
  if(!current_user_can('edit_post',$post->ID))return;
  if(!tour_stay_legacy_editor_compatible($post->ID)){
   echo '<p>Typed itinerary stages — stored references only. Assignment, availability and pricing are not confirmed. Existing settings are preserved.</p>';
   $inspection=tour_stay_stage_inspection((int)$post->ID);
   if(is_wp_error($inspection)){echo '<p>'.esc_html($inspection->get_error_code()).'</p>';return;}
   echo '<table class="widefat striped"><thead><tr><th>Stage</th><th>Day / Nights</th><th>Saved references</th><th>Review issues</th></tr></thead><tbody>';
   foreach($inspection['rows'] as $row){$refs=[];foreach($row['references'] as $field=>$values)foreach($values as $value)$refs[]=$field.' #'.$value['id'].($value['published_type_match']?'':' (unavailable)');foreach(['cruise_program_id','sailing_run_key','cabin_class'] as $field)if(isset($row[$field]))$refs[]=$field.': '.$row[$field];echo '<tr><td>'.esc_html(($row['key']??'Invalid').' / '.($row['kind']??'Unknown')).'</td><td>'.esc_html(($row['day_offset']===null?'?':$row['day_offset']+1).' / '.($row['nights']??'?').' · '.($row['service_date']??'')).'</td><td>'.esc_html(implode(' · ',$refs)).'</td><td>'.esc_html(implode(' · ',$row['issues'])?:'Stored shape inspected; assignment not verified').'</td></tr>';}
   echo '</tbody></table>';return;
  }
  echo '<p>Accommodation choices and stages are edited in the native Tour Rate fields. Enable “Has Multiple Accommodation Stages” to configure sequential stays. Each stage keeps its own alternative hotels. Dates, nights and order must be authored explicitly.</p>';
  wp_nonce_field('tour_stay_stages_'.$post->ID,'tour_stay_stages_nonce');
  $simple=(string)get_post_meta($post->ID,'_booking_experience_simple_stay_price_policy_v1',true);
  echo '<p><label><strong>Single Hotel / OR choice — pricing</strong> ';
  echo '<select name="tour_stay_simple_price_policy">';
  foreach(['inquiry'=>'Inquiry until stay assignment confirmed','included'=>'Included in Tour Rate (no extra hotel charge)'] as $key=>$label)
   echo '<option value="'.esc_attr($key).'" '.selected($simple?:'inquiry',$key,false).'>'.esc_html($label).'</option>';
  echo '</select></label></p>';
  echo '<p><small>Included is a selling-price entitlement only. Hotel availability, room assignment and supplier confirmation remain separate.</small></p>';
   $p=get_post_meta($post->ID,'_booking_experience_internal_transport_policies_v1',true);
  echo '<h4>Internal transportation pricing policy</h4>';
  echo '<p>Optional JSON map of existing linked Transportation IDs to inquiry, included or additional. Default inquiry avoids double billing.</p>';
  echo '<textarea name="tour_stay_transport_policies_json" rows="4" style="width:100%" placeholder="{}">'.esc_textarea(is_array($p)?wp_json_encode($p,JSON_PRETTY_PRINT):'').'</textarea>';
},'tour-rates','normal','default');
});
add_action('save_post_tour-rates',static function($id,$post){
 if(!isset($_POST['tour_stay_stages_nonce'])||!is_string($_POST['tour_stay_stages_nonce']))return;
 if(!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tour_stay_stages_nonce'])),'tour_stay_stages_'.$id))return;
 if(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)return;
 if(!current_user_can('edit_post',$id)||get_post_type($id)!=='tour-rates')return;
 if(!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return;}
 $simple=$_POST['tour_stay_simple_price_policy']??null;
 if(is_string($simple)&&in_array($simple,['inquiry','included'],true))
  update_post_meta($id,'_booking_experience_simple_stay_price_policy_v1',$simple);
 $transport_raw=$_POST['tour_stay_transport_policies_json']??null;
 if(is_string($transport_raw)){
  $transport_raw=trim(wp_unslash($transport_raw));
  if($transport_raw==='')delete_post_meta($id,'_booking_experience_internal_transport_policies_v1');
  elseif(strlen($transport_raw)<12000){
   $policies=json_decode($transport_raw,true);
   if(json_last_error()===JSON_ERROR_NONE && is_array($policies) && count($policies)<=40){
    $opts=\shared_product_rate_related_options($id);
    if(!is_wp_error($opts)){
     $allowed=[];foreach($opts['transportation'] as $rows)foreach($rows as $row)$allowed[]=(int)$row['id'];
     $normalized=[];$valid_policies=true;
     foreach($policies as $transport_id=>$mode){
      if(!ctype_digit((string)$transport_id)||!in_array((int)$transport_id,$allowed,true)||
        !in_array($mode,['inquiry','included','additional'],true)){$valid_policies=false;break;}
      $normalized[(string)$transport_id]=$mode;
     }
     if($valid_policies)update_post_meta($id,'_booking_experience_internal_transport_policies_v1',$normalized);
    }
   }
  }
 }

},35,2);
add_action('admin_notices',static function(){
 if(!current_user_can('edit_posts'))return;
 $key='tour_stay_save_error_'.get_current_user_id();$error=get_transient($key);
 if(!$error)return;
 delete_transient($key);
 echo '<div class="notice notice-error"><p>Accommodation stages were not saved: '.esc_html($error).'. Previous settings were preserved.</p></div>';
});
