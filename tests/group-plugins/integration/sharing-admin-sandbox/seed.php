<?php
if(wp_get_environment_type()!=='local'||DB_NAME!=='abk_admin_fixture')throw new RuntimeException('Not isolated');
global $wpdb;
$wpdb->query("CREATE TABLE {$wpdb->prefix}jet_rel_default (rel_id BIGINT, parent_object_id BIGINT, child_object_id BIGINT) ENGINE=InnoDB");
$p=wp_insert_post(['post_type'=>'properties','post_title'=>'Fixture Nile Cruiser','post_status'=>'publish'],true);
$u=wp_insert_post(['post_type'=>'units','post_title'=>'Fixture Triple Cabin','post_status'=>'publish'],true);
foreach([$p,$u] as $id)if(is_wp_error($id)||!$id)throw new RuntimeException('seed failed');
$wpdb->insert($wpdb->prefix.'jet_rel_default',['rel_id'=>223,'parent_object_id'=>$p,'child_object_id'=>$u]);
foreach(['prop_supports_overnight_stay'=>'supported','prop_accommodation_schedule_mode'=>'sailing'] as $k=>$v)update_post_meta($p,$k,$v);
foreach(['unit_readiness'=>'validated','unit_max_occupancy'=>3] as $k=>$v)update_post_meta($u,$k,$v);
update_option('abk_accommodation_sharing_policy_v1',['schema'=>1,'mode'=>'shared_opt_in','matching_rules'=>[],'unmatched_policy'=>'wait_for_match']);
$ids=[];
foreach(range(1,23) as $i){
 $id=wp_insert_post(['post_type'=>'property-rates','post_title'=>sprintf('Fixture Shared Rate %02d',$i),'post_status'=>'publish'],true);
 if(is_wp_error($id)||!$id)throw new RuntimeException('seed failed');
 foreach(['prop_related_unit_id'=>$u,'prop_related_property_id'=>$p,'valid_from'=>'2027-08-01','valid_to'=>'2027-08-31','prop_min_nights'=>1,'prop_max_nights'=>30,'prop_max_adults'=>3,'prop_max_children'=>0,'prop_inventory_policy'=>'on_request','prop_price_unit'=>'per_person_night','base_amount'=>50,'currency'=>'USD','prop_sailing_departures'=>[['prop_departure_date'=>'2027-08-15','prop_return_date'=>'2027-08-18']], '_abk_shared_rate_offer_v1'=>['schema'=>1,'target_occupancy'=>3,'basis'=>'per_person_night','currency'=>'USD','amount'=>50]] as $k=>$v)update_post_meta($id,$k,$v);
 $ids[]=$id;
}
wp_insert_post(['post_type'=>'property-rates','post_title'=>'Fixture Private Rate','post_status'=>'publish']);
echo wp_json_encode(['rate'=>$ids[0],'property'=>$p,'unit'=>$u]).PHP_EOL;
