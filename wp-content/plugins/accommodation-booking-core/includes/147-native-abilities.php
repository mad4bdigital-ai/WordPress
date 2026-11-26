<?php
/** Existing WordPress Abilities registry is the sole catalog. No parallel
 * registry, public endpoint, role grant or mutation admission. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/125-sharing-workspace-admin.php';
function abk_sharing_simulator_source(int $rate,string $start,string $end):array|WP_Error {
 if(!current_user_can('manage_options')||!current_user_can('edit_post',$rate))
  return new WP_Error('sharing_simulator_access_denied');
 $offer=get_post_meta($rate,'_abk_shared_rate_offer_v1',true);
 $capacity=is_array($offer)?($offer['target_occupancy']??null):null;
 if(!is_int($capacity)||$capacity<2||$capacity>50)return new WP_Error('stay_shared_rate_offer_unverified');
 $q=abk_accommodation_sharing_preview(['rate_id'=>$rate,'checkin'=>$start,'checkout'=>$end,
  'adults'=>1,'children'=>0,'infants'=>0,'sharing'=>['mode'=>'shared','consent'=>true,'target_occupancy'=>$capacity]]);
 if(is_wp_error($q))return $q;
 foreach([$q['property_id'],$q['unit_id']] as $id)
  if(!current_user_can('edit_post',$id))return new WP_Error('sharing_simulator_access_denied');
 $amount=$q['shared_price_reference'];$minor=(int)round($amount*100);
 if(!is_finite($amount)||$minor<1||$minor>intdiv(1000000000,$capacity)||abs($amount*100-$minor)>0.00001)
  return new WP_Error('sharing_simulator_amount_invalid');
 return ['capacity'=>$capacity,'perPlaceMinor'=>$minor,'currency'=>$q['currency'],'nights'=>$q['nights'],
  'basis'=>$q['basis'],'rate_id'=>$rate,'property_id'=>$q['property_id'],'unit_id'=>$q['unit_id'],
  'reference_digest'=>$q['reference_digest'],'policy_source'=>$q['policy']['source'],'unmatched_policy'=>$q['unmatched_policy']];
}

function abk_operation_scope(array $in):array|WP_Error {
 $s=abk_sharing_simulator_source($in['rate_id'],$in['checkin'],$in['checkout']);
 if(is_wp_error($s))return $s;
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('accommodation_operation_scope_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$s['unit_id']));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$s['property_id'])return new WP_Error('accommodation_operation_scope_invalid');
 return $s+['checkin'=>$in['checkin'],'checkout'=>$in['checkout']];
}
function abk_operation_request(array $scope,int $id):array|WP_Error {
 if(!class_exists('Commerce\Composition\RequestSharingProjection')||!is_callable(['Commerce\Composition\RequestSharingProjection','read']))return new WP_Error('accommodation_request_provider_unavailable');
 $q=\Commerce\Composition\RequestSharingProjection::read($id);
 if(is_wp_error($q))return $q;
 $r=abk_sharing_workspace_member($q,$scope);
 if(is_wp_error($r)||$r['request_id']!==$id)return new WP_Error('accommodation_request_scope_invalid');
 $roster=abk_sharing_travelers_read($r);if(is_wp_error($roster))return $roster;
 return ['row'=>$r,'roster'=>$roster];
}
/** Native callback declarations, not an independent persistent catalog.
 * Register only callable capabilities. Schema and callback are co-located. */
function abk_native_read_definitions():array {
 $id=['type'=>'integer','minimum'=>1];$date=['type'=>'string','pattern'=>'^[0-9]{4}-[0-9]{2}-[0-9]{2}$'];
 $page=['type'=>'integer','minimum'=>1,'maximum'=>80];
 $ref=['type'=>'string','pattern'=>'^[a-f0-9]{12}$'];$member=['type'=>'string','pattern'=>'^[a-f0-9]{32}$'];
 $stay=['rate_id'=>$id,'checkin'=>$date,'checkout'=>$date];
 $calendar=['property_id'=>$id,'unit_id'=>$id,'checkin'=>$date,'checkout'=>$date];
 return [
  'sharing-preview'=>['Shared-place price reference (no reservation).',$stay,[], 'abk_sharing_simulator_source',static fn($i)=>abk_sharing_simulator_source($i['rate_id'],$i['checkin'],$i['checkout'])],
  'inventory-read'=>['Read shadow unit inventory; not a lock.',['unit_id'=>$id,'checkin'=>$date,'checkout'=>$date],['rooms'=>['type'=>'integer','minimum'=>1,'maximum'=>99]],'abk_stay_inventory_check',static fn($i)=>current_user_can('edit_post',$i['unit_id'])?abk_stay_inventory_check($i['unit_id'],$i['checkin'],$i['checkout'],$i['rooms']??1):new WP_Error('accommodation_operation_denied')],
  'physical-units-read'=>['Read property-owned room or cabin definitions.',['property_id'=>$id,'unit_id'=>$id],[],'abk_physical_unit_catalog_read',static fn($i)=>abk_physical_unit_catalog_read($i['property_id'],$i['unit_id'])],
  'occupancy-read'=>['Read numbered recorded occupancy, excluding internal token index.',$calendar,['page'=>$page],'abk_occupancy_calendar_read',static function($i){
   $r=abk_occupancy_calendar_read($i['property_id'],$i['unit_id'],$i['checkin'],$i['checkout'],$i['page']??1);
   if(is_wp_error($r))return $r;unset($r['details']);return $r;
  }],
  'reservations-read'=>['Read native unit reservations and permitted order status.',$calendar,['page'=>$page],'abk_native_occupancy_read',static fn($i)=>abk_native_occupancy_read($i['property_id'],$i['unit_id'],$i['checkin'],$i['checkout'],$i['page']??1)],
  'groups-read'=>['Read aggregate sharing groups without original request IDs.',$stay,['page'=>$page],'abk_sharing_groups_read',static function($i){
   $s=abk_operation_scope($i);if(is_wp_error($s))return $s;
   $r=abk_sharing_groups_read($s,$i['page']??1);if(is_wp_error($r))return $r;
   foreach($r['groups'] as &$g){$g['request_count']=count($g['members']);unset($g['members']);}unset($g);return $r;
  }],
  'request-reconcile'=>['Read exact-stay original request distribution.',$stay+['request_id'=>$id],[],'abk_request_allocation_read',static function($i){
   $s=abk_operation_scope($i);if(is_wp_error($s))return $s;$r=abk_operation_request($s,$i['request_id']);if(is_wp_error($r))return $r;
   return abk_request_allocation_read($r['row'],$s,$r['roster']);
  }],
  'transfer-history'=>['Read original request transfer history.',$stay+['request_id'=>$id],[],'abk_member_transfer_history',static function($i){
   $s=abk_operation_scope($i);if(is_wp_error($s))return $s;$r=abk_operation_request($s,$i['request_id']);if(is_wp_error($r))return $r;
   return abk_member_transfer_history($r['row'],$s,$r['roster']);
  }],
  'reassignment-preview'=>['Discover candidate rooms for one visible group.',$calendar+['group_reference'=>$ref],['page'=>$page],'abk_reassignment_candidates',static function($i){
   $r=abk_occupancy_calendar_read($i['property_id'],$i['unit_id'],$i['checkin'],$i['checkout'],$i['page']??1);if(is_wp_error($r))return $r;
   return abk_reassignment_candidates($r,$i['group_reference']);
  }],
  'matching-preview'=>['Discover structural transfer candidates and pending approval status.',$calendar+['group_reference'=>$ref,'member_id'=>$member],['page'=>$page],'abk_member_matching_discover',static function($i){
   $r=abk_occupancy_calendar_read($i['property_id'],$i['unit_id'],$i['checkin'],$i['checkout'],$i['page']??1);if(is_wp_error($r))return $r;
   return abk_member_matching_discover($r,$i['group_reference'],$i['member_id']);
  }],
 ];
}
function abk_native_read_execute(string $op,$input) {
 if(!current_user_can('manage_options'))return new WP_Error('accommodation_operation_denied');
 $d=abk_native_read_definitions()[$op]??null;
 if(!$d||!is_callable($d[3]))return new WP_Error('accommodation_operation_unavailable');
 if(!is_array($input)||array_diff(array_keys($input),array_keys($d[1]+$d[2]))||array_diff(array_keys($d[1]),array_keys($input)))return new WP_Error('accommodation_operation_input_invalid');
 foreach($input as $key=>$value){
  $schema=($d[1]+$d[2])[$key];
  if($schema['type']==='integer'&&(!is_int($value)||$value<$schema['minimum']||$value>($schema['maximum']??PHP_INT_MAX)))return new WP_Error('accommodation_operation_input_invalid');
  if($schema['type']==='string'&&(!is_string($value)||strlen($value)>64||!preg_match('/'.$schema['pattern'].'/D',$value)))return new WP_Error('accommodation_operation_input_invalid');
 }
 return ($d[4])($input);
}
function abk_native_register_abilities():void {
 if(!function_exists('wp_register_ability'))return;
 foreach(abk_native_read_definitions() as $op=>$d){
  if(!is_callable($d[3]))continue;
  $name='mad4b/accommodation-'.$op;
  if(function_exists('wp_has_ability')&&wp_has_ability($name))continue;
  wp_register_ability($name,['label'=>'Accommodation '.str_replace('-',' ',$op),'description'=>$d[0],'category'=>'mad4b-accommodation',
   'permission_callback'=>static fn()=>current_user_can('manage_options'),
   'execute_callback'=>static fn($i)=>abk_native_read_execute($op,$i),
   'input_schema'=>['type'=>'object','properties'=>$d[1]+$d[2],'required'=>array_keys($d[1]),'additionalProperties'=>false],
   'output_schema'=>['type'=>'object','additionalProperties'=>true],
   'meta'=>['show_in_rest'=>true,'abk_native_operation'=>$op,'mcp'=>['public'=>false,'surface'=>'read','type'=>'tool'],'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]]);
 }
}
add_action('wp_abilities_api_categories_init',static function(){
 if(function_exists('wp_register_ability_category'))wp_register_ability_category('mad4b-accommodation',['label'=>'Accommodation','description'=>'Native accommodation reads and non-authorizing previews']);
});
add_action('wp_abilities_api_init','abk_native_register_abilities',30);

/** Project actual registered native abilities into the existing remote-operation
 * catalog. Informational until the original add-on certification is available;
 * never claim core identity, change a grant, or expose a new mutation. */
function abk_native_operation_catalog(array $rows):array {
 if(!function_exists('wp_get_ability')||!function_exists('wp_has_ability')||
    (function_exists('doing_action')&&doing_action('wp_abilities_api_init')))return $rows;
 $provider='accommodation-booking-core';$trust='informational';
 if(class_exists('MAD4B_SCP_Addon_Registry')&&is_callable(['MAD4B_SCP_Addon_Registry','execution_binding'])){
  $binding=MAD4B_SCP_Addon_Registry::execution_binding('accommodation-booking-core');
  if(is_array($binding)&&is_string($binding['provider_id']??null)&&preg_match('/^[a-z0-9_-]{1,96}$/D',$binding['provider_id'])){
   $provider=$binding['provider_id'];$trust='certified_addon';
  }
 }
 foreach(abk_native_read_definitions() as $op=>$d){
  $name='mad4b/accommodation-'.$op;$key='accommodation-'.$op;
  if(isset($rows[$key])||!is_callable($d[3])||!wp_has_ability($name))continue;
  $a=wp_get_ability($name);if(!is_object($a)||!method_exists($a,'get_meta')||!method_exists($a,'get_input_schema'))continue;
  $meta=$a->get_meta();
  if(($meta['abk_native_operation']??null)!==$op||($meta['annotations']['readonly']??null)!==true||
     ($meta['mcp']['surface']??null)!=='read'||$a->get_input_schema()!==['type'=>'object','properties'=>$d[1]+$d[2],'required'=>array_keys($d[1]),'additionalProperties'=>false])continue;
  $rows[$key]=['feature_id'=>'accommodation-management','capability_tags'=>array_merge(['accommodation','read','native'],explode('-',$op)),
   'provider'=>$provider,'status_ability'=>$name,'local_surface'=>'wp-admin:Tools/Accommodation Sharing Simulator',
   'remote_ability'=>$name,'authority_surface'=>'mad4b-read','executor'=>'wordpress_native','remote_mode'=>'native_read_only',
   'remote_caller_role'=>'operator','production_policy'=>'deny','human_decision_required'=>false,
   'registrar_id'=>'accommodation-booking-core','source_plugin'=>'accommodation-booking-core','trust_class'=>$trust];
 }
 return $rows;
}
add_filter('mad4b_scp_remote_operation_catalog','abk_native_operation_catalog',30);
