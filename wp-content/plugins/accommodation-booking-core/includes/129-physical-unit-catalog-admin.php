<?php
/** Optional property-owned physical room/cabin catalog, independent of allotment.
 * Definitions are not reservations. No physical assignment or writes here.
 */
if(!defined('ABSPATH'))return;
function abk_physical_unit_catalog_normalize($raw):array|WP_Error {
 if(!is_array($raw)||count($raw)!==2||($raw['schema']??null)!==1||
    !is_array($raw['units']??null)||!array_is_list($raw['units'])||count($raw['units'])>2000)
  return new WP_Error('physical_unit_catalog_invalid');
 $ids=[];$labels=[];$out=[];
 foreach($raw['units'] as $row){
  if(!is_array($row)||count($row)!==4||
     !is_string($row['physical_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['physical_id'])||
     !is_int($row['unit_id']??null)||$row['unit_id']<1||
     !is_string($row['number']??null)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,39}$/D',$row['number'])||
     trim($row['number'])!==$row['number']||
     !in_array($row['state']??null,['in_service','out_of_service'],true))
   return new WP_Error('physical_unit_catalog_row_invalid');
  $id=$row['physical_id'];$label=strtolower($row['number']);
  if(isset($ids[$id])||isset($labels[$label]))return new WP_Error('physical_unit_catalog_duplicate');
  $ids[$id]=true;$labels[$label]=true;$out[]=$row;
 }
 usort($out,static fn($a,$b)=>strnatcasecmp($a['number'],$b['number']));
 return $out;
}
function abk_physical_unit_catalog_read(int $property,int $unit):array|WP_Error {
 if($property<1||$unit<1||!current_user_can('manage_options')||
    !current_user_can('edit_post',$property)||!current_user_can('edit_post',$unit))
  return new WP_Error('physical_unit_catalog_access_denied');
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 if(get_post_type($property)!==$map['property_post_type']||get_post_status($property)!=='publish'||
    get_post_type($unit)!==$map['unit_post_type']||get_post_status($unit)!=='publish')
  return new WP_Error('physical_unit_catalog_source_invalid');
 global $wpdb;
 $table=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$table))return new WP_Error('physical_unit_catalog_source_invalid');
 $linked=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",(int)$map['relation_id'],$property,$unit));
 if(!empty($wpdb->last_error)||$linked===null||(int)$linked!==1)return new WP_Error('physical_unit_catalog_relation_unverified');
 // Exactly one source definition; duplicate meta is not silently collapsed.
 $stored=get_post_meta($property,'_abk_physical_unit_catalog_v1',false);
 if(!is_array($stored))return new WP_Error('physical_unit_catalog_unavailable');
 if(!$stored)return ['state'=>'not_configured','units'=>[],'assignment_verified'=>false,'availability_verified'=>false];
 if(count($stored)!==1)return new WP_Error('physical_unit_catalog_duplicate_source');
 $all=abk_physical_unit_catalog_normalize($stored[0]);if(is_wp_error($all))return $all;
 $rows=array_values(array_filter($all,static fn($row)=>$row['unit_id']===$unit));
 return ['state'=>'configured','units'=>$rows,'assignment_verified'=>false,'availability_verified'=>false];
}
function abk_physical_unit_catalog_panel(array $scope):void {
 echo '<section class="abk-sim-source"><h2>Physical room / cabin catalog</h2>';
 echo '<p class="description">Property-owned physical identifiers for this unit type. Service status is not date availability. No room or cabin has been assigned by this catalog.</p>';
 $data=abk_physical_unit_catalog_read($scope['property_id'],$scope['unit_id']);
 if(is_wp_error($data)){echo '<p role="status">'.esc_html($data->get_error_code()).'</p></section>';return;}
 if($data['state']==='not_configured'){echo '<p role="status">Physical numbers not configured. Allocation groups remain type-level holds.</p></section>';return;}
 if(!$data['units']){echo '<p>No physical units defined for this unit type.</p></section>';return;}
 $page=isset($_GET['abk_physical_page'])&&is_string($_GET['abk_physical_page'])?max(1,min(40,absint($_GET['abk_physical_page']))):1;
 $total=count($data['units']);$page=min($page,(int)ceil($total/50));
 echo '<p class="description">'.esc_html(sprintf('%d catalog definitions · page %d of %d',$total,$page,(int)ceil($total/50))).'</p><div class="abk-sim-places">';
 foreach(array_slice($data['units'],($page-1)*50,50) as $row){
  echo '<div class="abk-sim-place"><span class="dashicons dashicons-admin-home" aria-hidden="true"></span><strong>'.esc_html($row['number']).'</strong><span>'.esc_html($row['state']==='in_service'?'In service':'Out of service').'</span><span>Assignment unverified</span></div>';
 }
 echo '</div>';
 $base=['page'=>'abk-sharing-simulator','abk_rate'=>$scope['rate_id'],'abk_start'=>$scope['checkin'],'abk_end'=>$scope['checkout']];
 $url=static fn($n)=>add_query_arg($base+['abk_physical_page'=>$n],admin_url('tools.php'));
 if($page>1)echo '<a class="button" href="'.esc_url($url($page-1)).'">Previous physical units</a> ';
 if($page*50<$total)echo '<a class="button" href="'.esc_url($url($page+1)).'">Next physical units</a>';
 echo '</section>';
}
