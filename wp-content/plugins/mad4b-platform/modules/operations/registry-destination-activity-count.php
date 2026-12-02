<?php
/** Read-only destination count and native Elementor registration. */
defined('ABSPATH')||exit;

/** Descendants, never parents or siblings; depth is not artificially limited. */
function registry_destination_activity_descendants(int $term_id):array {
 if(!$term_id||!taxonomy_exists('destinations'))return [];
 $ids=get_term_children($term_id,'destinations');
 if(is_wp_error($ids))return [];
 return array_values(array_unique(array_filter(array_map('intval',$ids),static function($id){
  return registry_destination_activity_term_ready($id);
 })));
}
/**
 * Elementor count dynamic tag for the copied *native* JetEngine Dynamic Field.
 * It derives activity visibility from the same Registry owner IDs as the grid;
 * the old Tours Query Builder 273 does not participate.
 */
function registry_destination_activity_visible_count():int{
 $term=registry_destination_activity_current_term();
 if(!$term)return 0;
 $ids=registry_destination_activity_ids($term);
 $path=rawurldecode((string)($_SERVER['REQUEST_URI']??''));
 if(preg_match('~/jsf/jet-engine:registry_destination_activity_grid/tax/([^/]+)~',$path,$match)){
  foreach(['tour-styles','destinations'] as $tax){
   if(!preg_match('~(?:^|[;,])'.preg_quote($tax,'~').':([a-z0-9-]+)~i',$match[1],$tm))continue;
   $selected=get_term_by('slug',sanitize_title($tm[1]),$tax);
   if(!$selected instanceof WP_Term)return 0;
   if($tax==='destinations'){
    $desc=registry_destination_activity_descendants($term);
    if(!in_array((int)$selected->term_id,$desc,true))return 0;
    $ids=array_values(array_filter($ids,static fn($id)=>registry_destination_activity_term_matches_post((int)$id,(int)$selected->term_id)));
   }else{
    $ids=array_values(array_filter($ids,static function($id)use($selected){
     $t=wp_get_post_terms((int)$id,'tour-styles',['fields'=>'ids']);
     return !is_wp_error($t)&&in_array((int)$selected->term_id,array_map('intval',$t),true);
    }));
   }
  }
 }
 return count($ids);
}
add_action('elementor/dynamic_tags/register',static function($manager):void{
 if(!class_exists('Registry_Activity_Count_Tag',false)){
  class Registry_Activity_Count_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
   public function get_name(){return 'registry-activity-count';}
   public function get_title(){return 'Registry — Eligible Destination Activities Count';}
   public function get_group(){return 'product-navigation';}
   public function get_categories(){return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY];}
   public function get_value(array $options=[]){
    $n=registry_destination_activity_visible_count();
    $is_ar=(string)apply_filters('wpml_current_language',null)==='ar';
    return $is_ar?('عرض '.number_format_i18n($n).' من الأنشطة'):('Showing '.number_format_i18n($n).' '.($n===1?'activity':'activities'));
   }
  }
 }
 $manager->register(new Registry_Activity_Count_Tag());
},50);
