<?php
/** Read-only package level resolution for native JetEngine term queries. */
defined('ABSPATH') || exit;
/** Resolve a native package term in the active language without guessing a missing translation. */
function mad4b_native_package_context_term_v1(int $id):int {
 if($id<1)return 0;
 $term=get_term($id,'package_levels');
 if(!($term instanceof WP_Term)||$term->taxonomy!=='package_levels')return 0;
 $lang=apply_filters('wpml_current_language',null);
 $local=$lang?(int)apply_filters('wpml_object_id',(int)$term->term_id,'package_levels',false,$lang):(int)$term->term_id;
 $resolved=$local?get_term($local,'package_levels'):null;
 return $resolved instanceof WP_Term&&$resolved->taxonomy==='package_levels'?(int)$resolved->term_id:0;
}
function mad4b_native_package_context_args_v1($q):void {
 if(!is_object($q)||($q->query_type??'')!=='terms'||!is_array($q->final_query)||($q->final_query['taxonomy']??[])!==['package_levels'])return;
 $keys=['current_tour_related_package_level_terms','current_tour_rate_related_package_level_terms'];
 $scope=$q->query_id??'';
 // The native editor preview factory omits the semantic key. Resolve only an
 // exact stored definition, never an unsaved or unrelated preview query.
 if($scope==='' && !empty($q->id)){
  if(!class_exists('Jet_Engine\Query_Builder\Manager'))return;
  $saved=\Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id((int)$q->id);
  if(!is_object($saved)||$saved===$q||($saved->query_type??'')!=='terms'||($q->query??null)!==($saved->query??null)||($q->dynamic_query??null)!==($saved->dynamic_query??null))return;
  $scope=$saved->query_id??'';
 }
 if(!in_array($scope,$keys,true))return;
 // Register the current object as a native macro dependency even if meta is empty.
 $q->apply_macros('%current_id%{"context":"default_object"}');
 $args=&$q->final_query;$ids=[];
 $object=jet_engine()->listings->data->get_current_object();
 if($object instanceof WP_Post&&$object->post_status==='publish'&&(int)($args['queried_object_id']??0)===(int)$object->ID){
  if($object->post_type==='tours-and-activities'&&$scope==='current_tour_related_package_level_terms'){
   $terms=wp_get_object_terms($object->ID,'package_levels',['fields'=>'ids']);
   if(!is_wp_error($terms))foreach((array)$terms as $term){
    $local=mad4b_native_package_context_term_v1((int)$term);
    if($local)$ids[]=$local;
   }
  }elseif($object->post_type==='tour-rates'){
   $values=get_post_meta($object->ID,'related_package_term_id',false);
   $parent=get_post_meta($object->ID,'related_tour_id',false);
   if(count($values)===1&&is_scalar($values[0])&&ctype_digit((string)$values[0])&&(int)$values[0]>0&&count($parent)===1&&is_scalar($parent[0])&&ctype_digit((string)$parent[0])&&get_post_type((int)$parent[0])==='tours-and-activities'&&get_post_status((int)$parent[0])==='publish'){
    $local=mad4b_native_package_context_term_v1((int)$values[0]);
    if($local)$ids=[$local];
   }
  }
 }
 unset($args['object_ids']);
 $args['include']=$ids?array_values(array_unique($ids)):[0];
}
add_action('jet-engine/query-builder/query/after-query-setup','mad4b_native_package_context_args_v1',30);
