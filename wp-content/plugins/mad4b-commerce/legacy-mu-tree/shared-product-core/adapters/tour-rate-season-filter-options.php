<?php
/** Runtime-authorized season options for native Tour Rate filters, derived from eligible rates. */
if (!defined('ABSPATH') || (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || MAD4B_COMMERCE_RUNTIME_ENABLED!==true)) return;
function shared_product_rate_supported_season_options($tour_id) {
 $tour_id=absint($tour_id);
 if (get_post_type($tour_id)!=='tours-and-activities' || get_post_status($tour_id)!=='publish') return [];
 $rates=shared_product_eligible_tour_rate_ids($tour_id);
 $found=[];
 foreach ($rates as $id) {
  foreach (wp_get_post_terms($id,'season') as $term) {
   if ($term instanceof WP_Term) $found[$term->term_id]=$term->name;
  }
 }
 // A deep-linked, valid Season can yield zero Rates. Keep its option visible
 // so JetSmartFilters can show the actual selected value/Active Season chip
 // and the visitor can clear it. Never advertise an unmatched Rate.
 if(class_exists('MAD4B_Rate_Season_Calendar_Integrity_V1',false)){
  $selected=MAD4B_Rate_Season_Calendar_Integrity_V1::selected_season();
  if(!empty($selected['active'])&&empty($selected['invalid'])
     &&($selected['term']??null) instanceof WP_Term){
   $term=$selected['term'];
   $policy=MAD4B_Rate_Season_Calendar_Integrity_V1::policy_term_id($term);
   if($policy>0 && get_term_meta($policy,'season_enabled',true)==='1'
      &&has_term((int)$term->term_id,'season',$tour_id))
       $found[(int)$term->term_id]=$term->name;
  }
 }
 asort($found,SORT_NATURAL|SORT_FLAG_CASE);
 $result=[];foreach($found as $id=>$name)$result[(string)$id]=$name;
 return $result;
}
/** Match the native filter definition, not an ID from another WordPress site. */
function shared_product_is_rate_season_filter_v1($filter_id): bool {
 $id=absint($filter_id);
 if (!$id || get_post_type($id)!=='jet-smart-filters' || get_post_status($id)!=='publish') return false;
 foreach (['_filter_type'=>'select','_data_source'=>'taxonomies','_source_taxonomy'=>'season',
           '_query_var'=>'season','_source_post_type'=>'tour-rates'] as $key=>$expected) {
  if (get_post_meta($id,$key,true)!==$expected) return false;
 }
 return true;
}
add_filter('jet-smart-filters/filters/filter-options',static function($options,$filter_id){
 if (!shared_product_is_rate_season_filter_v1($filter_id)) return $options;
 $current=get_post();
 $tour_id=($current && $current->post_type==='tours-and-activities')?(int)$current->ID:0;
 if (!$tour_id) {$queried=get_queried_object_id();if (get_post_type($queried)==='tours-and-activities')$tour_id=(int)$queried;}
 $placeholder=isset($options['']) && is_string($options['']) && trim($options[''])!=='' ? $options[''] : __('Select Season','mad4b-commerce');
 return [''=>$placeholder]+shared_product_rate_supported_season_options($tour_id);
},20,2);
