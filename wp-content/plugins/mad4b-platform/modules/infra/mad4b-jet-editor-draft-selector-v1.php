<?php
/**
 * Plugin Name: MAD4B JetEngine Related Draft Selection (Editor only)
 * Description: Permit linked Draft extras/transports to appear in native JetEngine editor search; public eligibility stays publish-only.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if (!class_exists('MAD4B_Jet_Editor_Draft_Selector_V1',false)) {
final class MAD4B_Jet_Editor_Draft_Selector_V1 {
 const CONTRACT='mad4b.jet-editor-draft-selector.v1';
 const POST_TYPES=['tours-and-activities','transportations'];
 const STATUSES=['publish','draft','pending','private'];
 public static function editor_tour():int {
  if(!wp_doing_ajax() || !is_user_logged_in())return 0;
  $action=sanitize_key((string)($_REQUEST['action']??''));
  if(!in_array($action,['cx_search_posts','jet_engine_meta_box_posts',
   'mad4b_jet_select_vehicles','mad4b_jet_select_train','mad4b_jet_select_air'],true))return 0;
  $ref=wp_get_referer();if(!$ref)return 0;
  $r=wp_parse_url($ref);$site=wp_parse_url(admin_url());
  if(!$r||!$site||strtolower((string)($r['host']??''))!==strtolower((string)($site['host']??'')))return 0;
  $path=(string)($r['path']??'');
  if(strpos($path,untrailingslashit((string)$site['path']))!==0)return 0;
  $file=basename($path);
  parse_str((string)($r['query']??''),$query);
  if($file==='post-new.php' && sanitize_key((string)($query['post_type']??''))==='tours-and-activities'){
   $obj=get_post_type_object('tours-and-activities');
   return $obj&&current_user_can($obj->cap->edit_posts)?-1:0;
  }
  if($file!=='post.php')return 0;
  $tour=absint($query['post']??0);
  return $tour&&get_post_type($tour)==='tours-and-activities'&&current_user_can('edit_post',$tour)?$tour:0;
 }
 public static function requested_types():array {
  $raw=sanitize_text_field(wp_unslash((string)($_GET['post_type']??'')));
  if($raw==='')return [];
  $types=array_map('sanitize_key',explode(',',$raw));
  return count($types)===1&&in_array($types[0],self::POST_TYPES,true)?$types:[];
 }
 public static function apply_to_query(WP_Query $query):bool {
  if(!self::editor_tour()||!self::requested_types())return false;
  if(!isset($query->query['s_title']))return false; // exact JetEngine posts-search handler
  $pt=$query->get('post_type');
  if(!is_array($pt))$pt=[$pt];
  if($pt!==self::requested_types())return false;
  $query->set('post_status',self::STATUSES);
  $query->set('posts_per_page',100);
  $query->set('no_found_rows',true);
  return true;
 }
 public static function modify_query($query):void {
  if(!$query instanceof WP_Query)return;
  self::apply_to_query($query);
 }
 public static function filter_results($posts,$query):array {
  if(!$query instanceof WP_Query || !isset($query->query['s_title']) || !self::editor_tour() || !self::requested_types())return $posts;
  $pt=$query->get('post_type');if(!is_array($pt))$pt=[$pt];
  if($pt!==self::requested_types())return $posts;
  $out=[];
  foreach((array)$posts as $post){
   if(!$post instanceof WP_Post || !in_array($post->post_status,self::STATUSES,true) ||
     !current_user_can('edit_post',$post->ID))continue;
   if($post->post_type==='tours-and-activities'){
    if(!in_array((string)get_post_meta($post->ID,'tour_mode',true),['activity','extra_trip'],true))continue;
   }
   $out[]=$post;
  }
  return $out;
 }
 /**
  * Native Tour optional extras field uses a JetEngine QueryBuilder Select
  * configured for public posts. For editing ONLY, supply the same IDs plus
  * authorized drafts/pending. This does not affect public listing queries.
  */
 public static function editor_field_options($fields,$owner):array {
  if(!is_admin()||!is_array($fields))return $fields;
  $names=array_column($fields,'name');
  if(!in_array('tour_optional_extras',$names,true)||!in_array('tour_mode',$names,true))return $fields;
  $tour=absint($_GET['post']??0);
  if($tour){if(get_post_type($tour)!=='tours-and-activities'||!current_user_can('edit_post',$tour))return $fields;}
  else{
   $obj=get_post_type_object('tours-and-activities');
   if(!$obj||!current_user_can($obj->cap->edit_posts))return $fields;
  }
  $options=self::extra_options($tour);
  if(!$options)return $fields;
  foreach($fields as &$field){
    if(($field['name']??'')==='tour_optional_extras'){
      $field['options_source']='manual';
      $field['query_id']='';
      $field['options']=$options;
      $field['description']='Select published or draft Activities / Extra Trips. Draft entries remain editor-only until independently approved. Custom extra repeater items do not require this selector.';
      // Only the section itself is conditional; allowing Custom-ONLY rows
      // avoids deadlocking Draft saves on a mandatory Query-backed selector.
      $field['is_required']=false;
    }
  }
  unset($field);
  return $fields;
 }
 public static function extra_options(int $tour=0):array {
  $q=new WP_Query(['post_type'=>'tours-and-activities',
    'post_status'=>self::STATUSES,'posts_per_page'=>1200,'fields'=>'ids',
    'orderby'=>'title','order'=>'ASC','suppress_filters'=>true,
    'no_found_rows'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false]);
  $out=[];$seen=[];
  foreach((array)$q->posts as $v){
    $id=absint($v);
    if($id===$tour || !$id || !current_user_can('edit_post',$id))continue;
    if(!in_array((string)get_post_meta($id,'tour_mode',true),['activity','extra_trip'],true))continue;
    $p=get_post($id);if(!$p)continue;
    $state=$p->post_status==='publish'?'':'['.strtoupper($p->post_status).'] ';
    $out[]=['key'=>(string)$id,'value'=>$state.get_the_title($id).' · #'.$id];
    $seen[$id]=true;
  }
  if($tour){
    $raw=get_post_meta($tour,'tour_optional_extras',true);
    foreach((is_array($raw)?$raw:[$raw]) as $item){$id=absint($item);
      if(!$id||isset($seen[$id])||!current_user_can('edit_post',$id)||get_post_type($id)!=='tours-and-activities')continue;
      $p=get_post($id);if(!$p)continue;
      $out[]=['key'=>(string)$id,'value'=>'[SAVED '.strtoupper($p->post_status).'] '.get_the_title($id).' · #'.$id];
    }
  }
  return $out;
 }
 public static function transport_field_args($args,$field,$owner):array {
  if(!is_admin()||!is_array($args)||!is_array($field))return $args;
  $map=['vehicles_transport_services'=>'vehicles','train_transport_services'=>'train','air_transport_services'=>'air'];
  $kind=$map[(string)($field['name']??'')]??'';
  if(!$kind)return $args;
  // The JetEngine Posts control already honors its `action` attribute.
  $tour=absint($_GET['post']??0);
  if($tour&&!current_user_can('edit_post',$tour))return $args;
  $args['action']='mad4b_jet_select_'.$kind;
  $args['min_input']='0';
  return $args;
 }
 public static function transport_results(string $kind,string $q='',int $max=75):array {
  if(!in_array($kind,['vehicles','train','air'],true))return [];
  if(!class_exists('Shared_Product_Presentation_Transport_Context_v1',false))return [];
  $def=Shared_Product_Presentation_Transport_Context_v1::categories()[$kind]??null;
  if(!$def)return [];
  $args=['post_type'=>'transportations','post_status'=>self::STATUSES,
    'posts_per_page'=>100,'suppress_filters'=>true,'no_found_rows'=>true,
    'orderby'=>'title','order'=>'ASC'];
  if($q!=='')$args['s']=sanitize_text_field($q);
  $posts=get_posts($args);
  $rows=[];
  foreach($posts as $p){
    if(!$p instanceof WP_Post||!current_user_can('edit_post',$p->ID))continue;
    if((int)get_post_meta($p->ID,'trans_mode',true)!==(int)$def['mode_term'])continue;
    $prefix=$p->post_status==='publish'?'':'['.strtoupper($p->post_status).'] ';
    $rows[]=['id'=>$p->ID,'text'=>$prefix.$p->post_title.' · #'.$p->ID];
    if(count($rows)>=$max)break;
  }
  return $rows;
 }
 public static function transport_ajax():void {
  $tour=self::editor_tour();
  if(!$tour)wp_send_json_error(['code'=>'unauthorized_tour_editor'],403);
  $act=sanitize_key((string)($_REQUEST['action']??''));
  $kind=str_replace('mad4b_jet_select_','',$act);
  $q=sanitize_text_field(wp_unslash((string)($_GET['q']??'')));
  $q=mb_substr($q,0,100);
  wp_send_json(['results'=>self::transport_results($kind,$q)]);
 }
 public static function cli($args,$flags):void {
  $tour=absint($args[0]??0);
  if(!$tour||get_post_type($tour)!=='tours-and-activities')WP_CLI::error('Tour ID required');
  $o=[];
  foreach(['tour_optional_extras'=>'tours-and-activities','vehicles_transport_services'=>'transportations','train_transport_services'=>'transportations','air_transport_services'=>'transportations'] as $key=>$type){
   $raw=get_post_meta($tour,$key,true);
   $ids=is_array($raw)?$raw:($raw!==''?[$raw]:[]);
   $items=[];
   foreach($ids as $value){$id=absint($value);$p=get_post($id);
    $items[]=['id'=>$id,'type'=>$p->post_type??null,'status'=>$p->post_status??null,
      'editor_can_edit'=>$p?current_user_can('edit_post',$id):false,
      'type_matches'=>($p->post_type??null)===$type];
   }
   $o[$key]=$items;
  }
  WP_CLI::line(wp_json_encode(['contract'=>self::CONTRACT,'tour'=>$tour,'drafts_visible_in_editor_only'=>true,
    'normal_search_unchanged_without_authorized_referrer'=>true,'field_candidates'=>$o],
    JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));
 }
}
add_filter('jet-engine/meta-boxes/raw-fields',[MAD4B_Jet_Editor_Draft_Selector_V1::class,'editor_field_options'],45,2);
add_filter('jet-engine/meta-fields/posts/args',[MAD4B_Jet_Editor_Draft_Selector_V1::class,'transport_field_args'],30,3);
foreach(['vehicles','train','air'] as $kind)
  add_action('wp_ajax_mad4b_jet_select_'.$kind,[MAD4B_Jet_Editor_Draft_Selector_V1::class,'transport_ajax'],5);
add_action('pre_get_posts',[MAD4B_Jet_Editor_Draft_Selector_V1::class,'modify_query'],15);
add_filter('posts_results',[MAD4B_Jet_Editor_Draft_Selector_V1::class,'filter_results'],20,2);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b editor-linked-drafts',[MAD4B_Jet_Editor_Draft_Selector_V1::class,'cli']);
}
