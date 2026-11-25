<?php
namespace BookingExperience;
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')return;
/** Local fixtures may be quoted in authenticated QA but never published to visitors. */
function qa_fixture_ids(){
 $manifest=get_option('booking_experience_qa_pricing_fixtures_v1',[]);
 return array_values(array_filter(array_map('absint',
  is_array($manifest['post_ids']??null)?$manifest['post_ids']:[])));
}
function qa_fixture_taxonomy_ids(){
 $manifest=get_option('booking_experience_qa_pricing_fixtures_v1',[]);
 return array_map('absint',is_array($manifest['taxonomy_ids']??null)?$manifest['taxonomy_ids']:[]);
}
function qa_hidden_from_request(){
 return !current_user_can('manage_woocommerce') && PHP_SAPI!=='cli';
}
add_filter('rest_pre_dispatch',static function($result,$server,$request){
 if(!qa_hidden_from_request()||!in_array($request->get_method(),['GET','HEAD'],true))return $result;
 $route=$request->get_route();
 if(preg_match('~^/wp/v2/(group-size-tiers|guide-languages)/(\d+)(?:/|$)~',$route,$tm)){
  $terms=qa_fixture_taxonomy_ids();
  if(in_array((int)$tm[2],array_values($terms),true))
   return new \WP_Error('rest_term_invalid','Not found',['status'=>404]);
 }

 if(preg_match('~^/wp/v2/(?:properties|units|transportations|property-rates|tours-and-activities|tour-rates)/(\d+)(?:/|$)~',$route,$m)){
  $id=absint($m[1]);
  if(in_array($id,qa_fixture_ids(),true)||get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')
   return new \WP_Error('rest_post_invalid_id','Not found',['status'=>404]);
 }
 return $result;
},1,3);
/** Include WP_Query, CPT listings, JetEngine queries and sitemap post lookups. */
add_action('pre_get_posts',static function($query){
 if(!qa_hidden_from_request()||!$query instanceof \WP_Query)return;
 $types=$query->get('post_type');
 $eligible=['properties','units','property-rates','transportations','tours-and-activities','tour-rates'];
 if($types!==null && $types!=='any' && $types!=='' &&
    !array_intersect($eligible,(array)$types))return;
 $existing=(array)$query->get('post__not_in');
 $query->set('post__not_in',array_unique(array_merge(array_map('absint',$existing),qa_fixture_ids())));
},20);
foreach(['properties','units','transportations','property-rates','tours-and-activities','tour-rates'] as $type){
 add_filter('rest_'.$type.'_query',static function($args){
  if(!qa_hidden_from_request())return $args;
  $existing=(array)($args['post__not_in']??[]);
  $args['post__not_in']=array_values(array_unique(array_merge($existing,qa_fixture_ids())));
  return $args;
 },20);
}
add_filter('wp_sitemaps_posts_query_args',static function($args){
 if(qa_hidden_from_request())$args['post__not_in']=array_unique(array_merge(
  (array)($args['post__not_in']??[]),qa_fixture_ids()));
 return $args;
},20);

add_filter('get_terms',static function($terms,$taxonomies){
 if(!qa_hidden_from_request()||!is_array($terms)||!$terms)return $terms;
 $ids=array_values(qa_fixture_taxonomy_ids());
 return array_values(array_filter($terms,static fn($term)=>
  !$term instanceof \WP_Term || !in_array((int)$term->term_id,$ids,true)));
},90,2);
