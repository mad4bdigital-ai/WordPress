<?php
/**
 * Plugin Name: MAD4B Nile Cruise — Inherited Hero Facts & Verified Editor Preview
 * Version: 1.1.3
 * Description: Derive Cruise star/category hero facts from the selected Property and preview linked Tour Extras/Transports using native JetEngine queries, without relaxing guest visibility.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1',false)) {
final class MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1 {
 const CONTRACT='mad4b.nile-cruise-hero-preview-bridge.v1';
 const GROUPS=[
  'current_tour_extras'=>['tour_optional_extras','tours-and-activities','extras'],
  'tours_related_transportations_vehicles'=>['vehicles_transport_services','transportations','vehicles'],
  'tours_related_transportations_train'=>['train_transport_services','transportations','train'],
  'tours_related_transportations_air'=>['air_transport_services','transportations','air']
 ];
 private static array $memo=[];
 private static array $native_hero_scope=[];
 private static bool $checking_elementor_cache=false;
 public static function main_tour(bool $draft=false):int {
  if(is_admin()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST))return 0;
  // WordPress is_singular($post_type) reads queried_object->post_type.
  // JetEngine may temporarily place a Queried_Repeater_Item there while
  // rendering a nested Elementor shortcode; that is not a WP_Post.
  // Use the main query's scalar singular flag and fetch the canonical post
  // by the queried ID instead; do not mutate JetEngine or WordPress Core.
  global $wp_query;
  if(!($wp_query instanceof WP_Query) || !$wp_query->is_singular)return 0;
  $id=absint(get_queried_object_id());
  $post=$id?get_post($id):null;
  if(!($post instanceof WP_Post) || $post->post_type!=='tours-and-activities')return 0;
  if($draft){
   if(!is_preview()||!is_user_logged_in()||!current_user_can('edit_post',$id))return 0;
   return $id;
  }
  if(get_post_status($id)==='publish')return $id;
  return is_preview()&&is_user_logged_in()&&current_user_can('edit_post',$id)?$id:0;
 }
 public static function cruise_tour(bool $draft=false):int {
  $tour=self::main_tour($draft);
  return $tour&&(string)get_post_meta($tour,'tour_mode',true)==='cruise_tour'?$tour:0;
 }
 public static function vessel_facts(int $tour):array {
  if(isset(self::$memo['facts:'.$tour]))return self::$memo['facts:'.$tour];
  $res=['tour_id'=>$tour,'property_id'=>0,'stars'=>null,'category'=>null,
    'stars_term_id'=>0,'category_term_id'=>0,'source'=>null,'missing'=>[]];
  if(!class_exists('MAD4B_Nile_Intelligent_Inheritance_V1',false)){
    $res['missing'][]='inheritance_resolver_unavailable';
    return self::$memo['facts:'.$tour]=$res;
  }
  $inherited=MAD4B_Nile_Intelligent_Inheritance_V1::resolve($tour);
  if(!$inherited['applicable'])return self::$memo['facts:'.$tour]=$res;
  $res['property_id']=(int)$inherited['property_id'];
  $star=$inherited['vessel_stars']??null;
  if(is_array($star)){
    $res['stars']=(string)$star['label'];
    $res['stars_term_id']=(int)$star['term_id'];
  }else $res['missing'][]='vessel_star_term_missing';
  // Hero category comes from Tour Types, never a raw Property Type label.
  // The explicit Tour taxonomy remains primary; compatible vessel-family or
  // experience-tier terms are complementary, without auto-linking them.
  $labels=[];$seen=[];
  foreach((array)$inherited['display_terms'] as $row){
    $label=trim((string)($row['label']??''));
    if(!$label||isset($seen[$label]))continue;
    $labels[]=$label;$seen[$label]=true;
    if(!$res['category_term_id'])$res['category_term_id']=(int)($row['term_id']??0);
    if(count($labels)===2)break;
  }
  if($labels){
    $res['category']=implode(' · ',$labels);
    $res['source']=($inherited['explicit']?'tour_types_explicit':'tour_types_inherited');
  }else $res['missing'][]='nile_tour_type_unresolved';
  return self::$memo['facts:'.$tour]=$res;
 }
 private static function hero_role($widget):string {
  if(!is_object($widget)||!method_exists($widget,'get_name')||$widget->get_name()!=='jet-listing-grid'
    ||!method_exists($widget,'get_settings'))return '';
  $listing=absint($widget->get_settings('lisitng_id'));
  $queryId=absint($widget->get_settings('custom_query_id'));
  if(!$listing||!$queryId||!class_exists('\\Jet_Engine\\Query_Builder\\Manager'))return '';
  if(get_post_status($listing)!=='publish')return '';
  $title=strtolower(wp_strip_all_tags(get_the_title($listing)));
  if(!str_contains($title,'stars term listing')&&!str_contains($title,'nile cruses tour types'))return '';
  $q=\Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id($queryId);
  if(!$q||($q->query_type??'')!=='terms')return '';
  $tax=(array)($q->get_query_args()['taxonomy']??[]);
  if($tax===['stars']&&str_contains($title,'stars'))return 'stars';
  if($tax===['tour-types']&&str_contains($title,'nile'))return 'category';
  return '';
 }
 /**
  * Preserve the actual JetEngine/Elementor HTML/CSS. Never fabricate a badge,
  * icon, typography or container in place of the original listing widget.
  * Scope native term-query selection to this exact authored listing instance.
  */
 public static function native_hero_before($widget):void {
  $tour=self::cruise_tour();
  if(!$tour)return;
  $role=self::hero_role($widget);
  if(!$role)return;
  $facts=self::vessel_facts($tour);
  $id=absint($role==='stars'?$facts['stars_term_id']:$facts['category_term_id']);
  if(!$id)return; // let the original Elementor widget and the alerts explain gaps
  $taxonomy=$role==='stars'?'stars':'tour-types';
  $term=get_term($id,$taxonomy);
  if(!$term instanceof WP_Term||is_wp_error($term))return;
  self::$native_hero_scope[
   method_exists($widget,'get_id')?(string)$widget->get_id():spl_object_id($widget)
  ]=['tour'=>$tour,'role'=>$role,'taxonomy'=>$taxonomy,'term_id'=>$id,
      'listing_id'=>absint($widget->get_settings('lisitng_id'))];
 }
 public static function native_hero_after($widget):void {
  $key=method_exists($widget,'get_id')?(string)$widget->get_id():spl_object_id($widget);
  unset(self::$native_hero_scope[$key]);
 }
 private static function native_terms_stack():bool {
  foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,22) as $frame){
   if(($frame['class']??'')==='Jet_Engine\\Query_Builder\\Queries\\Terms_Query'
       && in_array(($frame['function']??''),['_get_items','get_items_total_count'],true))return true;
  }
  return false;
 }
 /**
  * Elementor element-cache is document-wide, but JetEngine term listing
  * content varies by selected term and company context. A cache snapshot
  * created when the Dynamic Field was hidden may contain ONLY the empty
  * container. Such a snapshot is never valid for a scoped inherited Hero.
  * Rebuild via Elementor's native document cache, without disabling all
  * Elementor caching or altering the authored template/translation.
  */
 public static function validate_elementor_document_cache($value,$postId,$metaKey,$single) {
  if($value!==null||!$single||$metaKey!=='_elementor_element_cache'
    ||!self::$native_hero_scope||self::$checking_elementor_cache)return $value;
  $ctx=end(self::$native_hero_scope);
  if(!is_array($ctx)||empty($ctx['listing_id'])||get_post_type(absint($ctx['tour']??0))!=='tours-and-activities')return $value;
  $source=(int)$ctx['listing_id'];
  $language=(string)apply_filters('wpml_current_language',null);
  $localized=$language ? (int)apply_filters('wpml_object_id',$source,'jet-engine',true,$language):$source;
  if((int)$postId!==$source && (int)$postId!==$localized)return $value;
  self::$checking_elementor_cache=true;
  try {$raw=get_post_meta((int)$postId,$metaKey,true);}
  finally {self::$checking_elementor_cache=false;}
  if(!is_string($raw)||$raw==='')return $value;
  $cache=json_decode($raw,true);
  if(!is_array($cache)||!isset($cache['value']['content']))return $value;
  $content=(string)$cache['value']['content'];
  // Dynamic shortcode is Elementor's own element-cache contract. Valid
  // payloads retain it; stale static/empty snapshots get rebuilt by core.
  if($content!==''&&!str_contains($content,'[elementor-element '))return '';
  return $value;
 }
 public static function native_term_query($query):void {
  if(!self::$native_hero_scope||!$query instanceof WP_Term_Query||!self::native_terms_stack())return;
  $context=end(self::$native_hero_scope);
  if(!is_array($context)||!self::cruise_tour()||self::cruise_tour()!==$context['tour'])return;
  $taxonomy=array_values(array_filter((array)($query->query_vars['taxonomy']??[])));
  if($taxonomy!==[$context['taxonomy']])return;
  $term=get_term((int)$context['term_id'],$context['taxonomy']);
  if(!$term instanceof WP_Term||is_wp_error($term))return;
  // The source Tour can be a Draft with no physically assigned Tour Types.
  // JetEngine still renders the ORIGINAL listing and its authored styles.
  // This affects only the scoped term query, never native archive filters.
  $query->query_vars['include']=[(int)$term->term_id];
  $query->query_vars['object_ids']=[];
  $query->query_vars['exclude']=[];
  $query->query_vars['child_of']=0;
  $query->query_vars['childless']=false;
  $query->query_vars['hide_empty']=false;
 }
 private static function ids($raw):array {
  if(is_string($raw))$raw=maybe_unserialize($raw);
  if(is_string($raw))$raw=$raw===''?[]:explode(',',$raw);
  if(!is_array($raw)||count($raw)>100)return [];
  $out=[];foreach($raw as $value){
    if(!is_scalar($value)||!ctype_digit(trim((string)$value)))return [];
    $id=absint($value);if($id)$out[$id]=$id;
  }
  return array_values($out);
 }
 public static function preview_ids(int $tour,string $queryName):array {
  if(!isset(self::GROUPS[$queryName]))return [];
  [$key,$type,$kind]=self::GROUPS[$queryName];
  $raw=get_post_meta($tour,$key,true);
  $values=self::ids($raw);
  $valid=[];
  foreach($values as $id){
   if($id===$tour||get_post_type($id)!==$type
      ||!in_array(get_post_status($id),['publish','draft','pending','private'],true)
      ||!current_user_can('edit_post',$id))continue;
   if($kind==='extras'){
    if(!in_array((string)get_post_meta($id,'tour_mode',true),['activity','extra_trip'],true))continue;
   }else{
    if(!class_exists('Shared_Product_Presentation_Transport_Context_v1',false))continue;
    $categories=Shared_Product_Presentation_Transport_Context_v1::categories();
    if((int)get_post_meta($id,'trans_mode',true)!==(int)($categories[$kind]['mode_term']??-1))continue;
   }
   $valid[]=$id;
  }
  return $valid;
 }
 public static function native_preview_args($args,$query) {
  $tour=self::main_tour(true);
  if(!$tour||!is_array($args)||!is_object($query)||($query->query_type??'')!=='posts')return $args;
  $name=(string)($query->query_id??'');
  if(!isset(self::GROUPS[$name]))return $args;
  [$field,$posttype,$kind]=self::GROUPS[$name];
  $types=array_map('strval',(array)($args['post_type']??[]));
  if($types!==[$posttype])return $args;
  // Draft inspection must not create an unbounded query when no references
  // remain; the explicit [0] sentinel is essential to avoid empty post__in.
  $ids=self::preview_ids($tour,$name);
  $args['post__in']=$ids?:[0];
  $args['post_status']=['publish','draft','pending','private'];
  $args['posts_per_page']=count($ids)?:1;
  $args['orderby']='post__in';
  $args['ignore_sticky_posts']=true;
  $args['no_found_rows']=true;
  $args['suppress_filters']=false;
  return $args;
 }
 public static function cli($args,$flags):void {
  $tour=absint($args[0]??0);
  if(!$tour||get_post_type($tour)!=='tours-and-activities')WP_CLI::error('Valid Tour ID required');
  $linked=[];
  foreach(self::GROUPS as $name=>$config)$linked[$name]=self::preview_ids($tour,$name);
  WP_CLI::line(wp_json_encode(['contract'=>self::CONTRACT,'tour'=>$tour,'facts'=>self::vessel_facts($tour),
    'query_preview_ids'=>$linked,'read_only'=>true,'public_query_filters_unchanged'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
}
add_action('elementor/frontend/widget/before_render',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'native_hero_before'],10,1);
add_action('elementor/frontend/widget/after_render',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'native_hero_after'],10,1);
add_action('pre_get_terms',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'native_term_query'],20,1);
add_filter('get_post_metadata',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'validate_elementor_document_cache'],90,4);
add_filter('jet-engine/query-builder/types/posts-query/args',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'native_preview_args'],32,2);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-hero-preview',[MAD4B_Nile_Cruise_Hero_Preview_Bridge_V1::class,'cli']);
}
