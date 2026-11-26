<?php
/** Read-only selection from actual numbered claims. Not supplier availability. */
if(!defined('ABSPATH'))return;
function abk_reassignment_candidate_context(array $data,string $ref):array|WP_Error {
 $d=abk_occupancy_calendar_group_details($data,$ref);if(is_wp_error($d))return $d;
 $entry=$data['details'][$ref];
 if(isset($d['private'])){
  $p=$d['private'];$b=$p['booking'];
  if(!$b['order']||!is_int($b['assignment_sequence'])||!is_array($p['history'])||$p['history']['sequence']!==$b['assignment_sequence'])
   return new WP_Error('reassignment_preview_authority_unavailable');
  $scope=['property_id'=>$p['property_id'],'unit_id'=>$p['unit_id'],'checkin'=>$b['checkin'],'checkout'=>$b['checkout']];
  $order=$b['order']['id'];$ids=array_keys($p['numbers']);$revision=$b['assignment_sequence'];$kind='private';$state=$b['native_state'];
 }else{
  $order=null;$scope=$d['scope'];$g=$d['group'];$kind='shared';$state='held';$revision=$g['revision'];
  if(!is_array($d['history'])||!is_int($revision))return new WP_Error('reassignment_preview_authority_unavailable');
  $catalog=abk_physical_unit_catalog_read($scope['property_id'],$scope['unit_id']);if(is_wp_error($catalog))return $catalog;
  global $wpdb;$t=ABK_Physical_Unit_Claims::table();
  $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT physical_id FROM $t WHERE group_token=%s LIMIT 2",$entry['token']));
  if(!is_array($ids)||!empty($wpdb->last_error)||count($ids)!==1)return new WP_Error('reassignment_preview_current_invalid');
  $matches=array_values(array_filter($catalog['units'],static fn($u)=>$u['physical_id']===$ids[0]&&$u['number']===$g['physical_assignment']['number']&&$u['state']==='in_service'));
  if(count($matches)!==1)return new WP_Error('reassignment_preview_current_invalid');
 }
 $ids=ABK_Physical_Reassignment::ids($ids);
 if($ids===null||($kind==='shared'&&count($ids)!==1))return new WP_Error('reassignment_preview_current_invalid');
 return ['scope'=>$scope,'current'=>$ids,'revision'=>$revision,'kind'=>$kind,'order_id'=>$order,'native_state'=>$state,'token'=>$entry['token'],'reference'=>$ref];
}
function abk_reassignment_candidates(array $data,string $ref):array|WP_Error {
 $ctx=abk_reassignment_candidate_context($data,$ref);if(is_wp_error($ctx))return $ctx;
 $s=$ctx['scope'];$property=$s['property_id'];$unit=$s['unit_id'];
 $catalog=abk_physical_unit_catalog_read($property,$unit);if(is_wp_error($catalog))return $catalog;
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('reassignment_preview_relation_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$unit));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$property)return new WP_Error('reassignment_preview_relation_invalid');
 $schema=ABK_Physical_Unit_Claims::multiSchema();if(is_wp_error($schema)||($ctx['kind']==='private'&&$schema!==true))return new WP_Error('reassignment_preview_schema_invalid');
 $t=ABK_Physical_Unit_Claims::table();
 // All other claims are blockers, even if their native state needs review.
 $blocked=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT physical_id FROM $t WHERE property_id=%d AND slot_date>=%s AND slot_date<%s AND group_token<>%s LIMIT 2001",$property,$s['checkin'],$s['checkout'],$ctx['token']));
 if(!is_array($blocked)||!empty($wpdb->last_error)||count($blocked)>2000)return new WP_Error('reassignment_preview_claims_unavailable');
 $rows=[];
 foreach($catalog['units'] as $u){
  $id=$u['physical_id'];$current=in_array($id,$ctx['current'],true);
  $status=$u['state']!=='in_service'?'out_of_service':(in_array($id,$blocked,true)?'conflicting_claim':($current?'current':'candidate'));
  $rows[]=['id'=>$id,'number'=>$u['number'],'status'=>$status];
 }
 if(abk_physical_unit_catalog_read($property,$unit)!==$catalog||abk_reassignment_candidate_context($data,$ref)!==$ctx)
  return new WP_Error('reassignment_preview_changed_refresh');
 unset($ctx['token']);$ctx['rows']=$rows;$ctx['availability_verified']=false;$ctx['write_authorized']=false;
 return $ctx;
}
function abk_reassignment_preview(array $c,array $selection,int $revision):array|WP_Error {
 $ids=ABK_Physical_Reassignment::ids($selection);
 if($revision!==$c['revision']||$ids===null||count($ids)!==count($c['current']))return new WP_Error('reassignment_preview_selection_invalid');
 $allowed=[];foreach($c['rows'] as $r)if(in_array($r['status'],['current','candidate'],true))$allowed[$r['id']]=$r['number'];
 if(array_diff($ids,array_keys($allowed)))return new WP_Error('reassignment_preview_selection_conflict');
 if($ids===$c['current'])return new WP_Error('reassignment_preview_no_change');
 return ['before'=>$c['current'],'after'=>$ids,'numbers'=>array_map(static fn($id)=>$allowed[$id],$ids),'revision'=>$revision,'write_authorized'=>false];
}
function abk_reassignment_candidates_render($c,array $base):void {
 echo '<section class="abk-workspace-record"><h3>Reassignment preview</h3>';
 if(is_wp_error($c)){echo '<p role="status">'.esc_html($c->get_error_code()).'</p></section>';return;}
 echo '<p class="description">Same property, unit type and full stay. Candidate means no other recorded numbered claim, not guaranteed supplier availability. Read-only preview.</p>';
 echo '<form method="get" action="'.esc_url(admin_url('tools.php')).'">';
 foreach($base as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr((string)$v).'">';
 echo '<input type="hidden" name="abk_reassignment_revision" value="'.(int)$c['revision'].'">';
 $submitted=isset($_GET['abk_reassignment_preview']);
 $selection=$submitted?($_GET['abk_reassignment_units']??[]):$c['current'];
 $result=null;
 if($submitted){
  $rev=$_GET['abk_reassignment_revision']??null;
  $result=is_array($selection)&&is_string($rev)&&ctype_digit($rev)&&(string)(int)$rev===$rev?abk_reassignment_preview($c,$selection,(int)$rev):new WP_Error('reassignment_preview_selection_invalid');
  if(is_wp_error($result))echo '<p role="status">'.esc_html($result->get_error_code()).'</p>';
  else echo '<p role="status">Proposed rooms: '.esc_html(implode(' · ',$result['numbers'])).'. No changes saved.</p>';
 }
 echo '<fieldset><legend>Select exactly '.count($c['current']).' units</legend><div class="abk-reassignment-options">';
 foreach($c['rows'] as $r){
  $enabled=in_array($r['status'],['current','candidate'],true);
  echo '<label><input type="checkbox" name="abk_reassignment_units[]" value="'.esc_attr($r['id']).'"'.($enabled?'':' disabled').(is_array($selection)&&in_array($r['id'],$selection,true)?' checked':'').'> '.esc_html($r['number'].' · '.$r['status']).'</label>';
 }
 echo '</div></fieldset><p><button class="button" name="abk_reassignment_preview" value="1">Preview reassignment</button></p></form>';
 if(is_array($result))abk_reassignment_apply_form($c,$result,$base);
 echo '</section>';
}
