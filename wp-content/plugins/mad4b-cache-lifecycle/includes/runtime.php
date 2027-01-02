<?php
/** Internal MAD4B Targeted Cache Lifecycle runtime
 * Uses native LiteSpeed URL invalidation; never flushes Object Cache.
 */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/generation-identity.php';
if(!class_exists('MAD4B_Cache_Lifecycle_V1',false)){
final class MAD4B_Cache_Lifecycle_V1 {
 const VERSION='1.0.40';
 const OPTION='mad4b_cache_lifecycle_routes_v1';
 private static $posts=[];
 private static $terms=[];
 private static $extra=[];
 private static $removed=[];
 private static $dirty=false;
 private static $archive_types=[];
 private static bool $membership_change=false;
 private static bool $taxonomy_change=false;
 private static ?string $observation_request=null;
 private static array $presentation_dependencies=[];
 private static array $presentation_documents=[];
 private static ?array $option_read_scope=null;
 public static function boot(){
  add_action('save_post',[__CLASS__,'post'],40);
  add_action('before_delete_post',[__CLASS__,'removed'],40);
  add_action('transition_post_status',static function($new,$old,$p){if($new!==$old&&($new==='publish'||$old==='publish')){self::$membership_change=true;if($old==='publish'&&$new!=='publish')self::removed($p->ID);else self::post($p->ID,true);}},40,3);
  foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)add_action($hook,static function($mid,$id,$key) use ($hook){
   if(self::metadata_changes_public_html($key)){
    $is_fe_get = (PHP_SAPI !== 'cli')
     && (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'GET')
     && !(function_exists('is_admin') && is_admin())
     && !(defined('DOING_CRON') && DOING_CRON)
     && !(defined('REST_REQUEST') && REST_REQUEST)
     && !(defined('DOING_AJAX') && DOING_AJAX);
    if($is_fe_get){
     if(defined('WP_CONTENT_DIR')){
      $bt=[];
      foreach(array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,9),1) as $frame){
       $fn=($frame['class']??'').($frame['type']??'').($frame['function']??'');
       $loc=isset($frame['file'])?basename($frame['file']).':'.($frame['line']??0):'';
       $bt[]=trim($fn.($loc!==''?'@'.$loc:''));
      }
      $logLine=(function_exists('wp_json_encode')?wp_json_encode([
       'ts'=>gmdate('c'),'sapi'=>PHP_SAPI,'source'=>'runtime_frontend_get_meta_skipped',
       'hook'=>$hook,'post_id'=>(int)$id,'meta_key'=>(string)$key,
       'uri'=>substr((string)($_SERVER['REQUEST_URI']??''),0,120),'bt'=>$bt,
      ],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):json_encode([
       'ts'=>gmdate('c'),'source'=>'runtime_frontend_get_meta_skipped',
       'hook'=>$hook,'post_id'=>(int)$id,'meta_key'=>(string)$key,
      ]))."\n";
      if((defined('MAD4B_DIAG_PURGE_LOG')&&MAD4B_DIAG_PURGE_LOG)||is_file(WP_CONTENT_DIR.'/.mad4b-purge/.diag-enabled')){@file_put_contents(WP_CONTENT_DIR.'/.mad4b-purge/origin-callers.log',$logLine,FILE_APPEND|LOCK_EX);}
     }
    }else{
     self::post($id);
    }
   }
   self::observe_presentation_document_change($id,$key,$hook);
  },40,3);
  add_action('set_object_terms',[__CLASS__,'post_terms_changed'],40,6);
  foreach(['update_post_metadata','delete_post_metadata'] as $hook)add_filter($hook,[__CLASS__,'observe_previous_related_tour'],10,3);
  add_action('pre_delete_term',static function($id,$taxonomy){self::term($id,0,$taxonomy);},40,2);
  foreach(['created_term','edited_term','delete_term'] as $hook)add_action($hook,[__CLASS__,'term'],40,3);
  add_action('shutdown',[__CLASS__,'flush'],15);
  foreach(['added_option','updated_option','deleted_option'] as $hook)add_action($hook,[__CLASS__,'observe_presentation_option_change'],40,1);
  add_action('shutdown',[__CLASS__,'flush_presentation_dependencies'],16);
  // Native metadata writes and verified reconciliation receipts share the graph lifecycle.
  add_action('mad4b/reconciliation/presentation_changed',static function($ids){
   foreach((array)$ids as $id){self::post($id);self::observe_presentation_document_change($id,'_elementor_data','mad4b/reconciliation/presentation_changed');}
  },10,1);
  add_action('shutdown',[__CLASS__,'flush_presentation_documents'],17);

  add_action('init',[__CLASS__,'register_cct'],99);
  foreach(['jet-engine/relation/update/after','jet-engine/relation/delete/after'] as $hook)add_action($hook,static function($parent,$child,$unused,$relation){if(!is_object($relation)||!method_exists($relation,'get_args'))return;$a=$relation->get_args();if(str_starts_with((string)($a['parent_object']??''),'posts::'))self::post((int)$parent);if(str_starts_with((string)($a['child_object']??''),'posts::'))self::post((int)$child);},40,4);
  add_action('template_redirect',[__CLASS__,'headers'],0);
  add_filter('rest_post_dispatch',[__CLASS__,'rest_headers'],999,3);
  add_filter('wp_headers',[__CLASS__,'early_headers'],999);
 }

 /** Resolve changed storage names using the actual registered JetEngine pages.
  * No option values are exposed and an unknown storage mode is not guessed. */
 public static function presentation_option_dependencies(string $option,array $pages):array {
  $deps=[];
  foreach($pages as $slug=>$page){
   if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)||!is_object($page))continue;
   $storage=$page->storage_type??null;
   if($storage==='default'&&$option===$slug)$deps[]='option_page:'.$slug;
   if($storage!=='separate'||!is_callable([$page,'get_separate_option_name']))continue;
   foreach(($page->page['fields']??[]) as $key=>$field){
    $name=is_array($field)?($field['name']??(is_string($key)?$key:null)):null;
    if(is_string($name)&&$name!==''&&$page->get_separate_option_name($name)===$option){
     $deps[]='option_page:'.$slug;break;
    }
   }
  }
  return array_values(array_unique($deps));
 }
 public static function observe_presentation_option_change($option):void {
  if(!is_string($option)||$option===''||!function_exists('jet_engine'))return;
  try{
   $pages=jet_engine()->options_pages->registered_pages??null;
   if(!is_array($pages))return;
   foreach(self::presentation_option_dependencies($option,$pages) as $dep)self::$presentation_dependencies[$dep]=true;
  }catch(Throwable $e){return;}
 }
 public static function observe_presentation_document_change($id,$key,string $hook='unspecified'):void {
  if(!in_array($key,['_elementor_data','_elementor_page_settings','_elementor_conditions','_elementor_template_type','_listing_data','litespeed_no_cache','litespeed_no_image_lazy','litespeed_no_vpi'],true))return;
  $id=absint($id);
  if(!$id||wp_is_post_revision($id)||get_post_status($id)!=='publish')return;
  $type=get_post_type($id);
  if(!$type)return;
  if(in_array($type,['elementor_library','jet-engine'],true)){
   self::$presentation_documents['template:'.$id]=true;
   self::$presentation_documents['listing:'.$id]=true;
  }else{
   $object=get_post_type_object($type);
   if($object&&!empty($object->public))self::$presentation_documents['post:'.$id]=true;
  }
  if(defined('WP_CONTENT_DIR')){
   $bt=[];
   foreach(array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,9),1) as $frame){
    $fn=($frame['class']??'').($frame['type']??'').($frame['function']??'');
    $loc=isset($frame['file'])?basename($frame['file']).':'.($frame['line']??0):'';
    $bt[]=trim($fn.($loc!==''?'@'.$loc:''));
   }
   $line=(function_exists('wp_json_encode')?wp_json_encode([
    'ts'=>gmdate('c'),'sapi'=>PHP_SAPI,'hook'=>$hook,'post_id'=>$id,
    'post_type'=>$type,'meta_key'=>$key,'bt'=>$bt,
   ],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):json_encode([
    'ts'=>gmdate('c'),'sapi'=>PHP_SAPI,'hook'=>$hook,'post_id'=>$id,
    'post_type'=>$type,'meta_key'=>$key,'bt'=>$bt,
   ]))."\n";
   if((defined('MAD4B_DIAG_PURGE_LOG')&&MAD4B_DIAG_PURGE_LOG)||is_file(WP_CONTENT_DIR.'/.mad4b-purge/.diag-enabled')){@file_put_contents(WP_CONTENT_DIR.'/.mad4b-purge/presentation-changes.log',$line,FILE_APPEND|LOCK_EX);}
  }
 }
 public static function flush_presentation_documents():void {
  if(!self::$presentation_documents)return;
  $deps=array_keys(self::$presentation_documents);
  self::$presentation_documents=[];
  if(!class_exists('MAD4B_Page_Dependency_Cache',false)||!MAD4B_Page_Dependency_Cache::ready()){
   do_action('mad4b/cache_lifecycle/presentation_dependency_observation',['state'=>'graph_unavailable','dependencies'=>$deps,'coverage_complete'=>false]);return;
  }
  // The graph owner batches SQL internally and deduplicates all affected nodes.
  $receipt=MAD4B_Page_Dependency_Cache::invalidate($deps,'presentation_document_change');
  do_action('mad4b/cache_lifecycle/presentation_dependency_observation',['state'=>'graph_invalidation_requested','dependencies'=>$deps,'coverage_complete'=>false,'receipt'=>$receipt]);
 }
 public static function flush_presentation_dependencies():void {
  if(!self::$presentation_dependencies)return;
  $deps=array_keys(self::$presentation_dependencies);
  self::$presentation_dependencies=[];
  // A registered option can affect hidden or unobserved documents. Keep
  // the existing global CSS revision/queue until negative coverage is proven.
  $owner='MAD4B_SCP_Adaptive_Asset_Intelligence';
  try{$css=is_callable([$owner,'mark_dirty'])?$owner::mark_dirty('presentation_option_changed','/',true):['queued'=>false,'state'=>'owner_unavailable'];}
  catch(Throwable $e){$css=['queued'=>false,'state'=>'owner_failed'];}
  if(!class_exists('MAD4B_Page_Dependency_Cache',false)||!MAD4B_Page_Dependency_Cache::ready()){
   do_action('mad4b/cache_lifecycle/presentation_dependency_observation',['state'=>'graph_unavailable','dependencies'=>$deps,'coverage_complete'=>false,'css_revision_receipt'=>$css]);return;
  }
  $receipt=MAD4B_Page_Dependency_Cache::invalidate($deps,'presentation_option_change');
  do_action('mad4b/cache_lifecycle/presentation_dependency_observation',['state'=>'graph_invalidation_requested','dependencies'=>$deps,'coverage_complete'=>false,'receipt'=>$receipt,'css_revision_receipt'=>$css]);
 }
 /** Preserve the original old-relation dependency observation. */
 public static function observe_previous_related_tour($check,$id,$key){
  if($key==='related_tour_id'){ $old=(int)get_post_meta($id,$key,true);if($old&&get_post_type($old)==='tours-and-activities')self::post($old);}
  return $check;
 }
 /**
  * Non-rendering, runtime-derived metadata is NOT a content edit.
  *
  * Elementor automatically rewrites element/usage cache entries during
  * frontend rendering and cron, including for shared Elementor templates.
  * Those writes were rotating the entire homepage generation repeatedly.
  * The actual Elementor document, widget/settings, post and taxonomy edits
  * continue through existing post/meta/term hooks and MUST invalidate.
  *
  * Unknown metadata is always treated as content-affecting (fail safe).
  * Future derived metadata must be explicitly classified and tested.
  * No generic wildcard can suppress public content invalidation.
  */
 public static function metadata_changes_public_html($key): bool {
  if($key==='_elementor_page_assets')return false;
  if(!is_string($key)||$key==='')return true;
  $non_rendering=[
   '_edit_lock','_edit_last','_wp_old_slug',
   '_elementor_css','_elementor_css_version',
   '_elementor_controls_usage','_elementor_element_cache'
  ];
  return !in_array($key,$non_rendering,true);
 }
 // MAD4B_SOURCE_RELATION_DEPENDENCY_BEGIN_V1
 /**
  * Read the active, original JetEngine relations for known public dependency
  * edges. This is positive-only evidence: missing, failed or bounded reads
  * never certify that a source has no downstream cache dependency.
  * No writes, price changes, network calls or cache purge are performed here.
  */
 public static function source_relation_impact_preview(int $postId):array {
  $post=$postId>0?get_post($postId):null;
  $type=is_object($post)?(string)($post->post_type??''):'';
  $base=['contract'=>'mad4b.cache.source-relation-impact.v1',
    'source_post_id'=>$postId,'source_type'=>$type,
    'status'=>'unproven','linked_property_ids'=>[],
    'linked_tour_ids'=>[],'relations_checked'=>[],
    'negative_impact_certified'=>false,'mutation_performed'=>false];
  if(!$post||$postId<1||!in_array($type,['units','properties','transportations'],true))
   return array_merge($base,['status'=>'unsupported_source_type']);
  if(!function_exists('jet_engine'))
   return array_merge($base,['status'=>'jetengine_relations_unavailable']);
  try {
   $engine=jet_engine();
   $manager=is_object($engine)&&isset($engine->relations)?$engine->relations:null;
   if(!is_object($manager)||!method_exists($manager,'get_active_relations'))
    return array_merge($base,['status'=>'jetengine_relations_unavailable']);
   $active=(array)$manager->get_active_relations();
  } catch(Throwable $e) {
   return array_merge($base,['status'=>'jetengine_relation_discovery_failed',
     'relations_checked'=>['discovery'=>'failed']]);
  }
  $relations=[];$checks=[];$truncated=count($active)>200;$partial=false;
  if($truncated)$active=array_slice($active,0,200);
  foreach($active as $rel){
   if(!is_object($rel)||!method_exists($rel,'get_args')){
    $partial=true;$checks['definition_errors']=($checks['definition_errors']??0)+1;continue;
   }
   try{$args=(array)$rel->get_args();}
   catch(Throwable $e){$partial=true;$checks['definition_errors']=($checks['definition_errors']??0)+1;continue;}
   $parent=(string)($args['parent_object']??'');
   $child=(string)($args['child_object']??'');
   $key=$parent.'>'.$child;
   if(in_array($key,[
      'posts::properties>posts::units',
      'posts::properties>posts::tours-and-activities',
      'posts::tours-and-activities>posts::transportations'],true))
    $relations[$key][]=$rel;
  }
  $read=function(string $key,int $id,string $method,string $expected)use(&$relations,&$checks,&$truncated,&$partial):array {
   if(empty($relations[$key])){$checks[$key]='missing_or_unavailable';$partial=true;return [];}
   $out=[];$inspected=0;$readFailed=false;
   foreach($relations[$key] as $relation){
    if(!method_exists($relation,$method)){$readFailed=true;continue;}
    try{$rows=(array)$relation->$method($id,'ids');}
    catch(Throwable $e){$readFailed=true;continue;}
    $remaining=max(0,100-$inspected);
    if(count($rows)>$remaining){$truncated=true;$rows=array_slice($rows,0,$remaining);}
    $inspected+=count($rows);
    foreach($rows as $value){
     $linked=filter_var($value,FILTER_VALIDATE_INT,
      ['options'=>['min_range'=>1]]);
     if($linked===false)continue;
     $linked=(int)$linked;
     if(get_post_type($linked)===$expected&&get_post_status($linked)==='publish')
      $out[$linked]=true;
    }
    if($inspected>=100)break;
   }
   if($readFailed){$checks[$key]='partial_read_failure';$partial=true;}
   else $checks[$key]='read_partial';
   return array_keys($out);
  };
  $propertyIds=[];$tourIds=[];
  if($type==='units')
   $propertyIds=$read('posts::properties>posts::units',$postId,'get_parents','properties');
  elseif($type==='properties')$propertyIds=[$postId];
  if($type==='transportations')
   $tourIds=$read('posts::tours-and-activities>posts::transportations',
       $postId,'get_parents','tours-and-activities');
  else {
   $propertiesToInspect=array_slice($propertyIds,0,40);
   if(count($propertyIds)>40){$truncated=true;$checks['property_traversal']='bounded_40_properties';}
   foreach($propertiesToInspect as $property){
    $found=$read('posts::properties>posts::tours-and-activities',
         (int)$property,'get_children','tours-and-activities');
    foreach($found as $id)$tourIds[(int)$id]=(int)$id;
   }
  }
  $tourIds=array_values(array_unique(array_map('intval',array_values($tourIds))));
  sort($tourIds,SORT_NUMERIC);
  $propertyIds=array_values(array_unique(array_map('intval',$propertyIds)));
  sort($propertyIds,SORT_NUMERIC);
  $status=$truncated?'partial_bounded_overflow':
   ($partial?'partial_unverified':($tourIds?'known_tour_links_partial':'no_tour_links_observed'));
  return array_merge($base,['status'=>$status,
    'linked_property_ids'=>$propertyIds,'linked_tour_ids'=>$tourIds,
    'relations_checked'=>$checks]);
 }
 // MAD4B_SOURCE_RELATION_DEPENDENCY_END_V1
 public static function post($id,$force=false){
  if($force)self::$membership_change=true;
  $p=get_post((int)$id);if(isset(self::$posts[(int)$id]))return;if(!$p||wp_is_post_revision($id)||wp_is_post_autosave($id))return;
  $type=get_post_type_object($p->post_type);
  if(!$type||!$type->public||in_array($p->post_type,['attachment','jet-form-builder','tour_orders','tour_bookings','jet-engine-booking'],true))return;
  // Tour rates are internal pricing records, not independently renderable
  // public pages. Invalidate their related tour, not /tour-rates/ URLs.
  if($p->post_type==='tour-rates'){
   if($p->post_status==='publish'||$force){
    $tour=(int)get_post_meta($id,'related_tour_id',true);
    if($tour&&get_post_type($tour)==='tours-and-activities')self::post($tour);
   }
   return;
  }
  if($p->post_status==='publish'||$force){self::$posts[(int)$id]=true;$link=get_permalink($id);if(self::safe_url($link))self::$extra[]=$link;
   // MAD4B_SOURCE_RELATION_CASCADE_BEGIN_V1
   // Add only directly proven public targets; original graph fallback
   // remains in force for absent or incomplete supplier/rate relationships.
   if(in_array($p->post_type,['units','properties','transportations'],true)){
    $impact=self::source_relation_impact_preview((int)$id);
    foreach((array)$impact['linked_property_ids'] as $parentId)
     if((int)$parentId!==(int)$id)self::post((int)$parentId);
    foreach((array)$impact['linked_tour_ids'] as $tourId)
     self::post((int)$tourId);
   }
   // MAD4B_SOURCE_RELATION_CASCADE_END_V1
  }
 }
 public static function post_terms_changed($id,$terms,$tt_ids,$taxonomy,$append=false,$old_tt_ids=[]){
  // JetEngine can re-save the same membership on every content edit.
  // Preserve home invalidation only for a real taxonomy membership delta.
  $newIds=array_values(array_unique(array_map('intval',(array)$tt_ids)));
  $oldIds=array_values(array_unique(array_map('intval',(array)$old_tt_ids)));
  sort($newIds,SORT_NUMERIC);sort($oldIds,SORT_NUMERIC);
  // In replacement mode the complete old/new membership is supplied by
  // WordPress. An identical set is not a public-content mutation. Append
  // mode does not supply a complete old snapshot, so retain conservative invalidation.
  if(!$append && is_array($tt_ids) && is_array($old_tt_ids) && $newIds===$oldIds)return;
  if($append && is_array($tt_ids) && (!$newIds || (is_array($old_tt_ids) && !array_diff($newIds,$oldIds))))return;
  if($append || $newIds!==$oldIds)self::$taxonomy_change=true;
  self::post($id);
 }
 public static function removed($id){self::post($id,true);if(get_post_type((int)$id)==='tour-rates')return;$url=get_permalink($id);if(self::safe_url($url))self::$removed[self::key($url)]=true;}
 public static function term($id,$tt=0,$taxonomy=''){
  self::$taxonomy_change=true;
  $tax=get_taxonomy($taxonomy);if($tax&&$tax->public){self::$terms[(int)$id]=$taxonomy;$link=get_term_link((int)$id,$taxonomy);if(!is_wp_error($link)&&self::safe_url($link))self::$extra[]=$link;}
 }

 public static function register_cct(){
  if(!function_exists('jet_engine')||!isset(jet_engine()->relations)||!method_exists(jet_engine()->relations,'get_active_relations'))return;
  $slugs=[];foreach(jet_engine()->relations->get_active_relations() as $relation){
   if(!method_exists($relation,'get_args'))continue;$a=$relation->get_args();
   if(!str_starts_with((string)($a['child_object']??''),'cct::')||!str_starts_with((string)($a['parent_object']??''),'posts::'))continue;
   $type=substr($a['parent_object'],7);$pt=get_post_type_object($type);if(!$pt||!$pt->public||in_array($type,['tour_orders','tour_bookings','jet-engine-booking'],true))continue;
   $slug=substr($a['child_object'],5);if(preg_match('/^[a-z0-9_-]+$/D',$slug))$slugs[$slug]=true;
  }
  foreach(array_keys($slugs) as $slug){
   add_action('jet-engine/custom-content-types/updated-item/'.$slug,static function($item,$prev)use($slug){self::cct_changed($slug,$item,$prev);},40,2);
   add_action('jet-engine/custom-content-types/delete-item/'.$slug,static function($id,$item)use($slug){$item['_ID']=$id;self::cct_changed($slug,$item,[]);},40,2);
  }
 }
 public static function cct_changed($slug,$item,$prev=[]){
  if(!is_array($item)||!function_exists('jet_engine')||!isset(jet_engine()->relations))return;
  foreach(jet_engine()->relations->get_active_relations() as $relation){
   if(!method_exists($relation,'get_args')||!method_exists($relation,'get_parents'))continue;$a=$relation->get_args();
   if(($a['child_object']??'')!=='cct::'.$slug||!str_starts_with((string)($a['parent_object']??''),'posts::'))continue;
   $type=substr($a['parent_object'],7);$pt=get_post_type_object($type);if(!$pt||!$pt->public||in_array($type,['tour_orders','tour_bookings','jet-engine-booking'],true))continue;
   self::$dirty=true;self::$archive_types[$type]=true;
   foreach(array_unique([(int)($item['_ID']??0),(int)($prev['_ID']??0)]) as $id){if(!$id)continue;foreach(array_slice((array)$relation->get_parents($id,'ids'),0,100) as $parent)self::post((int)$parent);}
  }
 }
 public static function safe_url($url){
  if(!is_string($url)||!$url)return false;$u=wp_parse_url($url);$home=wp_parse_url(get_option('home'));
  if(!$u||($u['scheme']??'')!=='https'||($u['host']??'')!==($home['host']??'')||isset($u['query'])||isset($u['fragment'])||isset($u['user'])||isset($u['pass'])||isset($u['port']))return false;
  return !preg_match('~/(?:wp-admin|wp-json|cart|checkout|account|my-account|booking|reserve|order-pay)(?:/|$)~i',rawurldecode($u['path']??'/'));
 }
 public static function key($url){return hash('sha256',rawurldecode((string)(wp_parse_url($url,PHP_URL_PATH)?:'/')));}
 public static function revision($url){$rows=get_option(self::OPTION,[]);return $rows[self::key($url)]['revision']??substr(hash('sha256',get_option('home').'|'.self::key($url).'|v1'),0,24);}
 /**
  * Read-only homepage impact gate. A content-only update to an unrelated
  * public CPT must not evict the entire mobile/desktop home cache.
  *
  * The gate is deliberately conservative: status, term-membership, template,
  * front-page changes and an incomplete/stale per-locale/device dependency
  * inventory keep the original all-language home invalidation behavior.
  * It never trusts a negative result unless the homepage query IDs are
  * inspectable and all expected home variants have fresh graph snapshots.
  */
 public static function home_impact_preview(array $post_ids,bool $membership_or_taxonomy=false):array {
  if($membership_or_taxonomy)return ['purge'=>true,'reason'=>'membership_or_taxonomy_change'];
  if(!$post_ids)return ['purge'=>true,'reason'=>'unknown_change'];
  $changed=[];
  foreach($post_ids as $id){
   $id=(int)$id;$type=$id>0?get_post_type($id):false;
   if(!$type)return ['purge'=>true,'reason'=>'unknown_post'];
   // Shared templates and WordPress pages may be referenced from any home.
   if(in_array($type,['page','elementor_library','elementor-hf'],true))
     return ['purge'=>true,'reason'=>'document_or_template_change'];
   $changed[$type]=true;
  }
  if(!class_exists('MAD4B_Page_Dependency_Cache',false)
    ||!MAD4B_Page_Dependency_Cache::ready())
    return ['purge'=>true,'reason'=>'dependency_graph_unavailable'];
  $languages=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
  if(!is_array($languages)||!$languages)return ['purge'=>true,'reason'=>'language_inventory_missing'];
  $root=home_url('/');$host=(string)wp_parse_url($root,PHP_URL_HOST);
  $paths=[];
  foreach(array_keys($languages) as $code){
   $code=(string)$code;
   $url=apply_filters('wpml_permalink',$root,$code);
   $path=is_string($url)?wp_parse_url($url,PHP_URL_PATH):null;
   if(!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/iD',$code)
      ||!is_string($path)||!preg_match('~^/(?:[a-z]{2}(?:-[a-z]{2})?/)?$~iD',$path)
      ||wp_parse_url($url,PHP_URL_HOST)!==$host||wp_parse_url($url,PHP_URL_QUERY)!==null)
     return ['purge'=>true,'reason'=>'unexpected_home_path'];
   $paths[$path]=$code;
  }
  if(!$paths||count($paths)!==count($languages))
    return ['purge'=>true,'reason'=>'ambiguous_locale_path'];
  if(!is_callable(['MAD4B_Page_Dependency_Cache','route_revision']))
    return ['purge'=>true,'reason'=>'dependency_revision_unavailable'];
  $seen=[];$observed_types=[];$query_ids=[];$direct_posts=[];$unknown=false;$source=null;
  foreach($paths as $path=>$code)foreach(['desktop','mobile'] as $device){
   $row=MAD4B_Page_Dependency_Cache::route_revision($path,$code,$device,true);
   if(($row['state']??'')!=='observed'||!is_array($row['dependencies']??null)
      ||($row['path']??null)!==$path||($row['language']??null)!==$code
      ||($row['device']??null)!==$device||($row['site_host']??null)!==$host
      ||!is_string($row['qualification_revision']??null))
     return ['purge'=>true,'reason'=>'incomplete_home_variant_graph'];
   $fence=[$row['site_uuid']??null,$row['environment']??null,$row['global_css_epoch']??null,$row['guard_epoch']??null];
   if($source!==null&&$source!==$fence)return ['purge'=>true,'reason'=>'home_source_revision_changed'];
   $source=$fence;
   $seen[$path.'|'.$device]=[$path,$code,$device,$row['qualification_revision']];
   if(($row['coverage']??'')!=='complete')$unknown=true;
   foreach($row['dependencies'] as $key){
    if(preg_match('/^post:([0-9]+)$/D',$key,$m))$direct_posts[(int)$m[1]]=true;
    if(preg_match('/^query_pt:([a-z0-9_-]+)$/D',$key,$m))$observed_types[$m[1]]=true;
    if(preg_match('/^query_id:([0-9]+)$/D',$key,$m))$query_ids[(int)$m[1]]=true;
   }
  }
  // Directly observed home cards establish currently relevant source types.
  foreach(array_keys($direct_posts) as $id){
   $type=get_post_type($id);
   if(is_string($type))$observed_types[$type]=true;
  }
  // Query Builder may contain future members that are absent from today's
  // homepage. Inspect its registered source types, not only rendered posts.
  if($query_ids){
   if(!class_exists('Jet_Engine\Query_Builder\Manager'))
      return ['purge'=>true,'reason'=>'query_registry_unavailable'];
   $manager=\Jet_Engine\Query_Builder\Manager::instance();
   foreach(array_keys($query_ids) as $qid){
    $query=$manager->get_query_by_id($qid);
    if(!$query)return ['purge'=>true,'reason'=>'query_definition_missing'];
    $kind=(string)($query->query_type??'');
    if($kind==='terms')continue;
    if($kind!=='posts')return ['purge'=>true,'reason'=>'unsupported_home_query_type'];
    $settings=(array)($query->query??[]);
    $types=$settings['post_type']??[];
    if(is_string($types))$types=array_filter(preg_split('/[,:\\s]+/',$types));
    if(!is_array($types)||!$types)return ['purge'=>true,'reason'=>'dynamic_home_post_query'];
    foreach($types as $type)if(is_string($type))$observed_types[$type]=true;
   }
  }
  if(!$direct_posts && !$query_ids)return ['purge'=>true,'reason'=>'graph_has_no_render_evidence'];
  foreach($post_ids as $id)if(isset($direct_posts[(int)$id]))
    return ['purge'=>true,'reason'=>'direct_home_card'];
  foreach(array_keys($changed) as $type)if(isset($observed_types[$type]))
    return ['purge'=>true,'reason'=>'homepage_post_type_dependency'];
  // Positive observations do not prove negative coverage. Even a site-owned
  // exclusion policy cannot turn an incomplete graph into a complete one.
  if($unknown)return ['purge'=>true,'reason'=>'home_graph_coverage_unknown'];
  // Keep the original additional audited content-only policy requirement.
  $policy=get_option('mad4b_cache_lifecycle_home_content_only_exclusions_v1',[]);
  $policy=is_array($policy)?$policy:[];
  $host=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
  foreach(array_keys($changed) as $type){
   $rule=$policy[$type]??null;
   if(!is_array($rule)||($rule['mode']??'')!=='content_only'
      ||($rule['host']??'')!==$host
      ||(int)($rule['expires_at']??0)<=time())
     return ['purge'=>true,'reason'=>'unapproved_unrelated_type','type'=>$type];
  }
  foreach($seen as [$path,$code,$device,$revision]){
   $fresh=MAD4B_Page_Dependency_Cache::route_revision($path,$code,$device);
   if(($fresh['state']??'')!=='observed'||($fresh['coverage']??'')!=='complete'
      ||($fresh['qualification_revision']??null)!==$revision)
     return ['purge'=>true,'reason'=>'home_source_revision_changed'];
  }
  return ['purge'=>false,'reason'=>'audited_unrelated_content_only',
    'types'=>array_keys($changed),'observed_types'=>array_keys($observed_types),
    'home_variants'=>count($seen)];
 }
 public static function dependencies(){
  $homeImpact=self::home_impact_preview(array_keys(self::$posts),self::$membership_change||self::$taxonomy_change||self::$dirty);
  $urls=self::$extra;$langs=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);if(!is_array($langs)||!$langs)$langs=['default'=>[]];
  $blogBase=(int)get_option('page_for_posts');
  $purgeBlog=$blogBase>0&&(self::$dirty||self::$taxonomy_change||isset(self::$archive_types['post']));
  if(!$purgeBlog&&$blogBase>0){
   foreach(array_keys(self::$posts) as $bid){
    $bt=get_post_type((int)$bid);
    if($bt==='post'||(int)$bid===$blogBase){$purgeBlog=true;break;}
   }
  }
  $original=apply_filters('wpml_current_language',null);
  foreach($langs as $code=>$unused){
   if($code!=='default')do_action('wpml_switch_language',$code);
   if($homeImpact['purge'])$urls[]=home_url('/');foreach(array_keys(self::$archive_types) as $type){$archive=get_post_type_archive_link($type);if($archive)$urls[]=$archive;}
   if($purgeBlog){$blog=$blogBase;
   if($blog&&$code!=='default')$blog=(int)apply_filters('wpml_object_id',$blog,'page',false,$code);
   if($blog&&get_post_status($blog)==='publish')$urls[]=get_permalink($blog);}
   foreach(array_keys(self::$posts) as $id){
    $p=get_post($id);if(!$p)continue;$translated=$code==='default'?$id:(int)apply_filters('wpml_object_id',$id,$p->post_type,false,$code);
    if($translated&&get_post_status($translated)==='publish')$urls[]=get_permalink($translated);
    $archive=get_post_type_archive_link($p->post_type);if($archive)$urls[]=$archive;
    foreach(get_object_taxonomies($p->post_type,'objects') as $tax){
     if(!$tax->public)continue;$terms=wp_get_object_terms($translated?:$id,$tax->name,['fields'=>'ids']);if(is_wp_error($terms))continue;
     foreach(array_slice($terms,0,30) as $tid){$link=get_term_link((int)$tid,$tax->name);if(!is_wp_error($link))$urls[]=$link;}
    }
   }
   foreach(self::$terms as $id=>$tax){$tid=$code==='default'?$id:(int)apply_filters('wpml_object_id',$id,$tax,false,$code);if($tid){$link=get_term_link($tid,$tax);if(!is_wp_error($link))$urls[]=$link;}}
  }
  do_action('wpml_switch_language',$original);
  return array_values(array_unique(array_filter($urls,[__CLASS__,'safe_url'])));
 }
 /** Observe the original connection before taking ownership of a transaction. */
 public static function ledger_connection(bool $active):?string {
  global $wpdb;
  $row=$wpdb->get_row('SELECT CONNECTION_ID() AS cid, @@in_transaction AS tx, @@autocommit AS ac',ARRAY_A);
  if($wpdb->last_error||!is_array($row)||!ctype_digit((string)($row['cid']??''))||
     (string)($row['tx']??'')!==($active?'1':'0')||(string)($row['ac']??'')!=='1')return null;
  return (string)$row['cid'];
 }
 /** The existing route option has one transaction owner for enqueue and ack.
  * The callback is pure: return changed rows, or null to refuse a stale ack.
  * No provider action runs inside the database transaction.
  */
 /** Resolve the authoritative route ledger table (wp_options or offloaded large option store). */
 private static function ledger_table():string {
  global $wpdb;
  $store=$wpdb->prefix."mad4b_large_option_store";
  if(preg_match("/^[A-Za-z0-9_]+$/D",$store)){
   $has_wp=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->options} WHERE option_name=%s LIMIT 1",self::OPTION));
   if($has_wp===null&&!$wpdb->last_error){
    $exists=$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$store));
    if($exists===$store){
     $has_store=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM `{$store}` WHERE option_name=%s LIMIT 1",self::OPTION));
     if($has_store!==null&&!$wpdb->last_error)return $store;
    }
   }
  }
  return $wpdb->options;
 }
 public static function mutate_route_ledger(callable $change):bool {
  global $wpdb;
  $cid=self::ledger_connection(false);if($cid===null)return false;
  $owned=false;$name=self::OPTION;$table=self::ledger_table();
  try{
   if($wpdb->query('START TRANSACTION')===false)return false;
   $owned=true;
   if(self::ledger_connection(true)!==$cid)throw new RuntimeException('CACHE_QUEUE_CONNECTION_CHANGED');
   $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name=%s FOR UPDATE",$name));
   if($wpdb->last_error||!is_string($raw)||!is_array($rows=maybe_unserialize($raw)))throw new RuntimeException('CACHE_QUEUE_READ_FAILED');
   $next=$change($rows);
   if($next===null){
    if(self::ledger_connection(true)!==$cid||$wpdb->query('ROLLBACK')===false)throw new RuntimeException('CACHE_QUEUE_ROLLBACK_UNCERTAIN');
    $owned=false;return false;
   }
   if(!is_array($next)||self::ledger_connection(true)!==$cid)throw new RuntimeException('CACHE_QUEUE_TRANSACTION_LOST');
   $serialized=(string)maybe_serialize($next);
   $upd=$table===$wpdb->options
    ?['option_value'=>$serialized]
    :['option_value'=>$serialized,'payload_bytes'=>strlen($serialized),'payload_sha256'=>hash('sha256',$serialized),'updated_at'=>current_time('mysql',true)];
   $affected=$wpdb->update($table,$upd,['option_name'=>$name]);
   if($affected===false||($affected!==1&&$serialized!==$raw))
    throw new RuntimeException('CACHE_QUEUE_WRITE_FAILED');
   if(self::ledger_connection(true)!==$cid||$wpdb->query('COMMIT')===false)
    throw new RuntimeException('CACHE_QUEUE_COMMIT_UNCERTAIN');
   $owned=false;
   if(self::ledger_connection(false)!==$cid)throw new RuntimeException('CACHE_QUEUE_COMMIT_UNCERTAIN');
  }catch(Throwable $e){
   if($owned&&self::ledger_connection(true)===$cid)$wpdb->query('ROLLBACK');
   error_log('MAD4B_CACHE_LIFECYCLE_LEDGER_UNCONFIRMED');return false;
  }
  wp_cache_delete($name,'options');
  return true;
 }
 /** Construct route intent rows only; no storage, dispatch or authority.
  * Inputs must be the existing dependency owner's resolved safe URLs.
  * Consumers still need an admitted mutation and its transaction owner.
  */
 public static function build_route_intents(array $urls,string $reason='content_change'):array {
  $rows=[];$now=time();
  foreach(array_values(array_unique(array_filter($urls,[__CLASS__,'safe_url']))) as $url){
   $key=self::key($url);
   $rows[$key]=['url'=>$url,'revision'=>substr(hash('sha256',wp_generate_uuid4()),0,24),
    'state'=>'PENDING_INVALIDATION','updated'=>$now,'reason'=>sanitize_key($reason),
    'expect_absent'=>isset(self::$removed[$key]),'delivery_state'=>'READY'];
  }
  return $rows;
 }
 /** Resolve existing rate dependencies outside a transaction, without
  * consuming the request's normal shutdown accumulator. No authority.
  */
 public static function preview_rate_title_intents(int $id):array {
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(!is_callable([$guard,'assert_no_external_transaction'])||
     $guard::assert_no_external_transaction()!==true)return [];
  $p=get_post($id);
  if(!$p||$p->post_type!=='tour-rates'||$p->post_status!=='publish')return [];
  $tour=(int)get_post_meta($id,'related_tour_id',true);
  if(!$tour||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return [];
  $saved=[self::$posts,self::$terms,self::$extra,self::$removed,self::$dirty,
   self::$archive_types,self::$membership_change,self::$taxonomy_change];
  $language=apply_filters('wpml_current_language',null);
  try{
   self::$posts=[];self::$terms=[];self::$extra=[];self::$removed=[];self::$dirty=false;
   self::$archive_types=[];self::$membership_change=false;self::$taxonomy_change=false;
   self::post($id);
   $urls=self::dependencies();
   if(!self::$posts||!self::safe_url(get_permalink($tour))||!in_array(get_permalink($tour),$urls,true)||count($urls)>200)return [];
   return self::build_route_intents($urls,'original_rate_title_cas');
  }finally{
   [self::$posts,self::$terms,self::$extra,self::$removed,self::$dirty,
    self::$archive_types,self::$membership_change,self::$taxonomy_change]=$saved;
   if(apply_filters('wpml_current_language',null)!==$language)do_action('wpml_switch_language',$language);
  }
 }
 /** Indexed, tenant-local head. Never consume through the options cache.
  * No public operation registration or cache-key binding is provided here.
  */
 private static function resource_generation_option(int|string $id,string $group='post_meta'):?string {
  return MAD4B_Cache_Generation_Identity_V1::option_name($id,$group);
 }
 private static function generation_row(int|string $id,bool $lock,string $group='post_meta'):?array {
  global $wpdb;
  if(!is_string($wpdb->options??null)||$wpdb->options!==$wpdb->prefix.'options'||
     !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->options))return null;
  $name=self::resource_generation_option($id,$group);if($name===null)return null;
  $rows=$wpdb->get_results($wpdb->prepare(
   "SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2".($lock?' FOR UPDATE':''),$name),ARRAY_A);
  if($wpdb->last_error||!is_array($rows)||count($rows)>1)return null;
  if(!$rows)return ['state'=>'HEAD_ABSENT'];
  $r=$rows[0];
  if(($r['option_name']??null)!==$name||($r['autoload']??null)!=='no'||
     !is_string($r['option_value']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['option_value']))return null;
  return ['state'=>'HEAD_OBSERVED','generation'=>$r['option_value']];
 }
 /** Candidate namespace snapshot. All three heads come from a single
  * physical SELECT on the reader's connection, including an existing
  * repeatable-read snapshot. A caller must bind before reading data and
  * retain the binding through cache population. No drop-in admission.
  */
 private static function observe_option_namespace(string $option):?array {
  global $wpdb;
  if(in_array($option,['alloptions','notoptions'],true)||
     self::resource_generation_option($option,'options')===null||
     !is_string($wpdb->options??null)||$wpdb->options!==$wpdb->prefix.'options'||
     !preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->options))return null;
  $active=self::ledger_connection(true)!==null;
  $cid=self::ledger_connection($active);if($cid===null)return null;
  $names=[];
  foreach(['alloptions','notoptions',$option] as $key)$names[self::resource_generation_option($key,'options')]=$key;
  $rows=$wpdb->get_results($wpdb->prepare(
   "SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name IN (%s,%s,%s) LIMIT 4",...array_keys($names)),ARRAY_A);
  if($wpdb->last_error||!is_array($rows)||count($rows)!==3||self::ledger_connection($active)!==$cid)return null;
  $heads=[];
  foreach($rows as $row){
   $key=$names[$row['option_name']??'']??null;
   if($key===null||isset($heads[$key])||($row['autoload']??null)!=='no'||
      !is_string($row['option_value']??null)||!preg_match('/^[a-f0-9]{64}$/D',$row['option_value']))return null;
   $heads[$key]=$row['option_value'];
  }
  ksort($heads,SORT_STRING);
  return ['connection_id'=>$cid,'transaction_active'=>$active,'heads'=>$heads,
   'authorizing'=>false,'cache_binding_qualified'=>false];
 }
 /** Candidate bounded scope on an already established repeatable-read
  * transaction. No implicit transaction, arbitrary provider dispatch or
  * admitted caller. An active scope never silently falls back for a bound
  * key when the reader identity or snapshot is no longer valid.
  */
 private static function open_option_read_scope(string $option,array $lease):bool {
  global $wpdb;
  self::prune_closed_option_read_scope();
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(self::$option_read_scope!==null||!is_callable([$guard,'observe_owned_transaction']))return false;
  // A session default does not establish the actual next-transaction
  // isolation. Require the original owner's explicit isolation request.
  $owned=$guard::observe_owned_transaction($lease);
  if(!is_array($owned)||($owned['requested_isolation']??null)!=='REPEATABLE READ')return false;
  $cid=self::ledger_connection(true);if($cid===null)return false;
  $snapshot=self::observe_option_namespace($option);
  if($snapshot===null||!$snapshot['transaction_active']||$snapshot['connection_id']!==$cid)return false;
  return self::install_option_binding_scope($option,$lease,$snapshot,'read');
 }
 /** Private writer binding: use only the exact locked generation preimage
  * of the original guard. Scratch identities are never persisted as heads.
  * This is a namespace participant, not a writer or operation grant.
  */
 private static function open_option_write_scope(string $option,array $lease,array $expected):bool {
  self::prune_closed_option_read_scope();
  if(self::$option_read_scope!==null)return false;
  $current=self::capture_owned_option_generations($lease,$option);
  if($current===null||$current!==$expected)return false;
  $cid=self::ledger_connection(true);if($cid===null)return false;
  $heads=[];
  try{
   foreach($current as $key=>$head){
    $scratch=bin2hex(random_bytes(32));
    if($scratch===($head['head']['generation']??null))return false;
    $heads[$key]=$scratch;
   }
  }catch(Throwable $e){return false;}
  return self::install_option_binding_scope($option,$lease,['connection_id'=>$cid,'transaction_active'=>true,'heads'=>$heads],'write');
 }
 private static function install_option_binding_scope(string $option,array $lease,array $snapshot,string $mode):bool {
  global $wpdb;
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(!is_callable([$guard,'observe_lease_continuity'])||!$guard::observe_lease_continuity($lease)||
   self::ledger_connection(true)!==$snapshot['connection_id'])return false;
  self::$option_read_scope=['option'=>$option,'table'=>$wpdb->options,'db'=>$wpdb,'snapshot'=>$snapshot,'lease'=>$lease,'invalid'=>false,'mode'=>$mode];
  return true;
 }
 /** Lazy lifetime closure uses the original owner's in-process lease.
  * No cache hooks, no external callbacks and no additional SQL queries.
  * Lost database continuity with a still-current lease remains a hold.
  */
 private static function prune_closed_option_read_scope():void {
  if(self::$option_read_scope===null)return;
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  // Uncertain termination or missing history stays fenced for this
  // process. It cannot be converted into unbound cache access.
  if(self::$option_read_scope['termination_unknown']??false)return;
  if(!is_callable([$guard,'lease_termination_state'])){
   self::$option_read_scope['termination_unknown']=true;return;
  }
  $state=$guard::lease_termination_state(self::$option_read_scope['lease']);
  if(in_array($state,['COMMIT_VERIFIED','ROLLBACK_VERIFIED'],true))self::close_option_read_scope();
  elseif($state!=='ACTIVE')self::$option_read_scope['termination_unknown']=true;
 }
 private static function close_option_read_scope():void {
  // The original transaction owner releases the savepoint at commit or
  // rollback. Never issue a rollback or commit on behalf of the reader.
  self::$option_read_scope=null;
 }
 /** Verify continuity using the original guard-owned transaction marker.
  * Release/recreate does not modify source data. A commit/rebegin,
  * reconnect or rollback past the marker loses it, even on the same
  * connection. No per-key requery of the generation rows.
  */
 private static function resolve_option_read_scope_key(string $key):array {
  global $wpdb;
  self::prune_closed_option_read_scope();
  $scope=self::$option_read_scope;
  if($scope===null||!isset($scope['snapshot']['heads'][$key]))return ['state'=>'UNBOUND','key'=>null];
  $invalid=['state'=>'SCOPE_INVALID','key'=>null];
  if(($scope['termination_unknown']??false)||$scope['invalid']||$wpdb!==$scope['db']||$wpdb->options!==$scope['table'])return $invalid;
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  $ok=is_callable([$guard,'observe_lease_continuity'])&&$guard::observe_lease_continuity($scope['lease']);
  if(!$ok||self::ledger_connection(true)!==$scope['snapshot']['connection_id']){self::$option_read_scope['invalid']=true;return $invalid;}
  $encoded=MAD4B_Cache_Generation_Identity_V1::key($key,'options',$scope['snapshot']['heads'][$key]);
  return $encoded===null?$invalid:['state'=>'BOUND','key'=>$encoded];
 }
 /** Advisory observation outside a transaction, not a provider key epoch
  * certification. Absent is not a valid generation, and errors are distinct.
  */
 public static function observe_resource_generation(int $id):array {
  return self::observe_metadata_generation($id,'post_meta');
 }
 public static function observe_term_generation(int $id):array {
  return self::observe_metadata_generation($id,'term_meta');
 }
 private static function observe_metadata_generation(int $id,string $group):array {
  $out=['contract'=>'mad4b.resource-cache-generation-observation.v1',(match($group){'options'=>'option_key','term_meta'=>'term_id','jet_engine_custom_tables'=>'custom_key',default=>'post_id'})=>$id,
   'authorizing'=>false,'mutation_performed'=>false,'cache_binding_qualified'=>false];
  $cid=self::ledger_connection(false);
  if($cid===null)return $out+['state'=>'HEAD_UNAVAILABLE'];
  $row=self::generation_row($id,false,$group);
  if($row===null||self::ledger_connection(false)!==$cid)return $out+['state'=>'HEAD_UNAVAILABLE'];
  return $out+$row;
 }
 /** Lock the existing generation before the source statement. The
  * caller must already own the resource row locks and transaction.
  * The result is a preimage observation, not a write grant.
  */
 public static function capture_owned_resource_generation(array $lease,int $id):?array {
  return self::capture_owned_metadata_generation($lease,$id,'post_meta');
 }
 /** Shared internal participant; term writes have no admitted caller yet. */
 private static function capture_owned_metadata_generation(array $lease,int|string $id,string $group):?array {
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease)))return null;
  $cid=self::ledger_connection(true);if($cid===null)return null;
  $row=self::generation_row($id,true,$group);
  if($row===null||self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return null;
  return [(match($group){'options'=>'option_key','term_meta'=>'term_id','jet_engine_custom_tables'=>'custom_key',default=>'post_id'})=>$id,'connection_id'=>$cid,'lease_sha256'=>hash('sha256',(string)($lease['token']??'')),'head'=>$row];
 }
 /** Private participant in the same existing CAS/cache transaction.
  * A fresh opaque generation is used rather than resetting a counter.
  * Never starts or commits a transaction; false requires caller rollback.
  */
 private static function advance_owned_generation(array $lease,int|string $id,string $cid,array $expected,string $group='post_meta',?array &$observedHead=null):bool {
  $observedHead=null;
  global $wpdb;
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $row=self::generation_row($id,true,$group);
  if($row===null||$expected!==[(match($group){'options'=>'option_key','term_meta'=>'term_id','jet_engine_custom_tables'=>'custom_key',default=>'post_id'})=>$id,'connection_id'=>$cid,'lease_sha256'=>hash('sha256',(string)($lease['token']??'')),'head'=>$row])return false;
  try{$next=bin2hex(random_bytes(32));}catch(Throwable $e){return false;}
  $name=self::resource_generation_option($id,$group);if($name===null)return false;
  if(self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  if($row['state']==='HEAD_ABSENT'){
   $n=$wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$name,$next));
  }else{
   if($row['generation']===$next)return false;
   $n=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s AND autoload='no'",$next,$name,$row['generation']));
  }
  if($n!==1||$wpdb->last_error||self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $observed=self::generation_row($id,true,$group);
  if($observed!==['state'=>'HEAD_OBSERVED','generation'=>$next]||
   self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $observedHead=$observed;return true;
 }
 /** Fixed native option scopes share the same physical head participant.
  * Sorted locks, no arbitrary scope dispatch, no admitted writer.
  * Any failure requires the caller to roll back the entire transaction.
  */
 private static function capture_owned_option_generations(array $lease,string $option):?array {
  if(in_array($option,['alloptions','notoptions'],true)||self::resource_generation_option($option,'options')===null)return null;
  $keys=['alloptions','notoptions',$option];
  usort($keys,static fn($a,$b)=>strcmp(self::resource_generation_option($a,'options'),self::resource_generation_option($b,'options')));
  $heads=[];
  foreach($keys as $key){
   $head=self::capture_owned_metadata_generation($lease,$key,'options');
   if($head===null)return null;
   $heads[$key]=$head;
  }
  return $heads;
 }
 private static function advance_owned_option_generations(array $lease,string $option,array $expected):bool {
  $current=self::capture_owned_option_generations($lease,$option);
  if($current===null||$current!==$expected)return false;
  foreach($current as $key=>$head)
   if(!self::advance_owned_generation($lease,(string)$key,$head['connection_id'],$head,'options'))return false;
  return true;
 }
 /** Pure projection of native object identities into the existing ledger namespace.
  * These are candidate identities, not pending ledger rows or delivery grants.
  * Shared option buckets are deduplicated across all affected option names.
  */
 public static function preview_object_dependencies(array $candidates):array {
  $out=['contract'=>'mad4b.cache-outbox-object-plan.v1','state'=>'DEPENDENCY_REVIEW_REQUIRED',
   'objects'=>[],'rejected'=>0,'truncated'=>false,'persist_qualified'=>false,'authorizing'=>false];
  $out['truncated']=count($candidates)>200;
  foreach(array_slice($candidates,0,200) as $candidate){
   if(!is_array($candidate)||!is_string($group=$candidate['group']??null)||
      (!is_string($key=$candidate['key']??null)&&!is_int($key))){++$out['rejected'];continue;}
   $key=(string)$key;$scope=$candidate['scope']??null;
   if(in_array($group,['post_meta','term_meta'],true)&&$scope==='native_metadata_object'&&
      preg_match('/^[1-9][0-9]{0,9}$/D',$key)){
    $identity='object:'.$group.':'.$key;
   }elseif($group==='options'&&is_string($scope)&&
      preg_match('/^[A-Za-z0-9_.:-]{1,191}$/D',$key)&&
      $key!==self::OPTION&&!str_starts_with($key,'mad4b_cache_resource_generation_')&&
      ((in_array($key,['alloptions','notoptions'],true)&&$scope==='shared_bucket')||
       (!in_array($key,['alloptions','notoptions'],true)&&$scope==='individual_option'))){
    $identity='object:options:'.hash('sha256',$key);
   }elseif($group==='jet_engine_custom_tables'&&$scope==='native_custom_metadata_object'&&
      preg_match('/^[A-Za-z0-9_]{1,64}_[1-9][0-9]{0,9}$/D',$key)){
    $identity='object:jet_engine_custom_tables:'.hash('sha256',$key);
   }else{++$out['rejected'];continue;}
   $out['objects'][$identity]=['group'=>$group,'key'=>$key,'scope'=>$scope];
  }
  ksort($out['objects'],SORT_STRING);
  return $out;
 }
 /** Participate in the existing guard-owned transaction. No begin, commit,
  * rollback, hooks, cache deletion or provider call. Caller must abort on
  * false. Only the original route option and READY intents are accepted.
  */
 public static function persist_owned_route_intents(array $lease,array $intents,int $postId,?array $generationBefore=null,?string &$intentEvidence=null):bool {
  $intentEvidence=null;
  global $wpdb;
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(!is_callable([$guard,'observe_owned_transaction'])||
     !$intents||count($intents)>200||$postId<1||$generationBefore===null||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $cid=self::ledger_connection(true);if($cid===null)return false;
  foreach($intents as $key=>$row){
   if(!is_array($row)||array_keys($row)!==['url','revision','state','updated','reason','expect_absent','delivery_state']||
     !self::safe_url($row['url'])||self::key($row['url'])!==$key||
     !preg_match('/^[a-f0-9]{24}$/D',(string)$row['revision'])||
     $row['state']!=='PENDING_INVALIDATION'||$row['delivery_state']!=='READY'||
     !is_int($row['updated'])||$row['reason']!=='original_rate_title_cas'||$row['expect_absent']!==false)return false;
  }
  // Resource rows -> head -> route ledger. Reject an intervening
  // generation owner rather than silently rotate twice.
  $head=null;$ledgerEvidence=null;
  if(!self::advance_owned_generation($lease,$postId,$cid,$generationBefore,'post_meta',$head))return false;
  if(!self::persist_owned_ledger_rows($lease,$cid,$postId,$intents,null,[],$ledgerEvidence))return false;
  $intentEvidence=hash('sha256',serialize(['mad4b.owned-cache-intent-material.v1',$postId,$generationBefore['head'],$head,$ledgerEvidence]));
  return true;
 }
 /** Bind the existing execution context to its exact resource intent.
  * A binding is local correlation evidence, not an authorization or receipt. */
 private static function custom_intent_journal_binding(array $context,int $id,string $field,array $preimage):?array {
  if(($context['contract']??null)!=='mad4b.reversible-execution-context.v1'||($context['ability']??null)!=='jetengine/update-post-meta'||
     ($context['target_type']??null)!=='jetengine-post-meta'||($context['target_id']??null)!==$id.':'.$field||
     ($context['storage_preimage']??null)!==$preimage||($preimage['native_state_sha256']??null)!==($context['before_sha256']??null))return null;
  $mid=$context['mutation_id']??null;$sha=$context['rollback_payload_sha256']??null;
  if(!is_string($mid)||!preg_match('/^[a-f0-9-]{36}$/D',$mid)||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))return null;
  return ['mutation_id'=>$mid,'rollback_payload_sha256'=>$sha,'preimage_sha256'=>$preimage['evidence_sha256']];
 }
 /** Internal object-only participant; no source mutation, hooks or delivery.
  * Keep the original generation and route ledger as the single durable owner.
  */
 public static function persist_owned_custom_object_intent(array $lease,int $postId,string $field,string $value,array $preimage,array $generationBefore,?array &$recorded=null):bool {
  $recorded=null;
  $guard='MAD4B_SCP_Database_Transaction_Guard';$registry='MAD4B_SCP_Resource_Registry';
  if($postId<1||!current_user_can('manage_options')||!current_user_can('edit_post',$postId)||
     !is_callable([$guard,'observe_owned_transaction'])||!is_callable([$registry,'inspect_owned_custom_post_meta'])||
     is_wp_error($guard::observe_owned_transaction($lease))||strlen($value)>262144||is_serialized($value))return false;
  if(($preimage['contract']??null)!=='mad4b.scalar-storage-preimage.v1'||($preimage['storage']??null)!=='jetengine_custom_post_meta'||
     ($preimage['post_id']??null)!==$postId||($preimage['field']??null)!==$field)return false;
  $digest=$preimage['evidence_sha256']??null;$material=$preimage;unset($material['evidence_sha256']);
  if(!is_string($digest)||!hash_equals(hash('sha256',serialize($material)),$digest))return false;
  $type=get_post_type($postId);if(!is_string($type)||!preg_match('/^[a-z0-9_-]{1,20}$/D',$type))return false;
  $read=$registry::inspect_owned_custom_post_meta($type.':'.$postId,$lease,$field,true,['key'=>$field,'value'=>$value],true);
  $lock=$read['range_lock_observation']??[];$keySha=$lock['custom_cache_key_sha256']??null;
  if(($read['scalar_parity']??null)!==true||($lock['state']??null)!=='INDEXED_LOCKING_READ_COMPLETED'||
     ($lock['storage_row_identity_sha256']??null)!==($preimage['storage_row_identity_sha256']??null)||
     ($lock['resource_identity_sha256']??null)!==($preimage['resource_identity_sha256']??null)||
     !is_string($keySha)||!preg_match('/^[a-f0-9]{64}$/D',$keySha))return false;
  $cid=self::ledger_connection(true);if($cid===null||!self::advance_owned_generation($lease,$postId,$cid,$generationBefore))return false;
  // A distinct custom intent covers both native meta caches; no URL dependency
  // absence is inferred. The future delivery worker must resolve this owner.
  $custom=['state'=>'OBJECT_INVALIDATION_PENDING','post_id'=>$postId,'post_type'=>$type,'field'=>$field,
   'cache_key_sha256'=>$keySha,'storage_row_identity_sha256'=>$lock['storage_row_identity_sha256'],
   'resource_identity_sha256'=>$lock['resource_identity_sha256'],'route_keys'=>null,
   'revision'=>substr(hash('sha256',wp_generate_uuid4()),0,24),'updated'=>time()];
  $journal='MAD4B_SCP_Reversible_Adapter_Mutations';
  $context=is_callable([$journal,'current_mutation_context'])?$journal::current_mutation_context():[];
  if($context!==[]){
   $binding=self::custom_intent_journal_binding($context,$postId,$field,$preimage);
   if($binding===null)return false;
   $custom['journal_binding']=$binding;
  }
  if(!self::persist_owned_ledger_rows($lease,$cid,$postId,[],$custom))return false;
  $recorded=$custom;return true;
 }
 /** Typed candidate identity only; the current provider worker must not consume it. */
 private static function typed_object_identity_matches(string $objectKey,array $identity):bool {
  $group=$identity['group']??null;$key=$identity['key']??null;$gen=$identity['generation']??null;
  if(!is_string($gen)||!preg_match('/^[a-f0-9]{64}$/D',$gen))return false;
  if($group==='options')return is_string($key)&&self::resource_generation_option($key,'options')!==null&&
   $objectKey==='object:options:'.hash('sha256',$key);
  if($group==='term_meta')return is_int($key)&&$key>0&&$objectKey==='object:term_meta:'.$key;
  return false;
 }
 private static function validate_typed_route_intents(array $intents,string $reason):bool {
  if(!$intents||count($intents)>200)return false;
  foreach($intents as $key=>$row){
   if(!is_array($row)||array_keys($row)!==['url','revision','state','updated','reason','expect_absent','delivery_state']||
      !self::safe_url($row['url'])||self::key($row['url'])!==$key||
      !is_string($row['revision'])||!preg_match('/^[a-f0-9]{24}$/D',$row['revision'])||
      $row['state']!=='PENDING_INVALIDATION'||$row['delivery_state']!=='READY'||
      !is_int($row['updated'])||$row['reason']!==$reason||$row['expect_absent']!==false)return false;
  }
  return true;
 }
 /** Internal option participant. False requires rollback of the whole caller transaction.
  * The existing delivery worker does not qualify these typed rows. */
 private static function persist_owned_option_intents(array $lease,array $intents,string $option,array $expected):bool {
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if(!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease))||
     !self::validate_typed_route_intents($intents,'native_option_change'))return false;
  $cid=self::ledger_connection(true);if($cid===null)return false;
  if(!self::advance_owned_option_generations($lease,$option,$expected))return false;
  $objects=[];
  foreach(['alloptions','notoptions',$option] as $key){
   $head=self::generation_row($key,true,'options');
   if(($head['state']??null)!=='HEAD_OBSERVED')return false;
   $objects['object:options:'.hash('sha256',$key)]=['group'=>'options','key'=>$key,'generation'=>$head['generation']];
  }
  return self::persist_owned_ledger_rows($lease,$cid,0,$intents,null,$objects);
 }
 /** Exact physical observation in one SELECT. A digest is only a
  * reconciliation witness; it is not a durable operation receipt.
  * No cached values, provider calls or source replay.
  */
 private static function option_outcome_sample(string $option,bool $active,array $routeKeys):?array {
  global $wpdb;
  if(in_array($option,['alloptions','notoptions'],true)||self::resource_generation_option($option,'options')===null||
     !is_string($wpdb->options??null)||$wpdb->options!==$wpdb->prefix.'options'||!preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->options))return null;
  $cid=self::ledger_connection($active);if($cid===null)return null;
  if(!$routeKeys||count($routeKeys)>200)return null;
  foreach($routeKeys as $key)if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))return null;
  $routeKeys=array_values(array_unique($routeKeys));sort($routeKeys,SORT_STRING);
  $names=[$option,self::OPTION];
  foreach(['alloptions','notoptions',$option] as $key)$names[]=self::resource_generation_option($key,'options');
  $rows=$wpdb->get_results($wpdb->prepare(
   "SELECT option_id,option_name,CASE WHEN OCTET_LENGTH(option_value)<=4194304 THEN option_value ELSE NULL END AS option_value,autoload FROM {$wpdb->options} WHERE option_name IN (%s,%s,%s,%s,%s) LIMIT 6",...$names),ARRAY_A);
  if($wpdb->last_error||!is_array($rows)||count($rows)>5||self::ledger_connection($active)!==$cid)return null;
  $actual=[];$bytes=0;
  foreach($rows as $r){
   $key=$r['option_name']??null;
   if(!is_string($key)||!in_array($key,$names,true)||isset($actual[$key])||!is_string($r['option_value']??null))return null;
   $bytes+=strlen($r['option_value']);if($bytes>5242880)return null;
   $actual[$key]=$r;
  }
  if(!isset($actual[self::OPTION])||!in_array($actual[self::OPTION]['autoload']??null,['no','off'],true))return null;
  foreach(array_slice($names,2) as $key)
   if(!isset($actual[$key])||$actual[$key]['autoload']!=='no'||!preg_match('/^[a-f0-9]{64}$/D',$actual[$key]['option_value']))return null;
  $raw=$actual[self::OPTION]['option_value'];
  if(strlen($raw)>4194304)return null;
  $ledger=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>64]);
  if(!is_array($ledger)||serialize($ledger)!==$raw)return null;
  $keys=$routeKeys;
  foreach(['alloptions','notoptions',$option] as $key)$keys[]='object:options:'.hash('sha256',$key);
  $projection=[];
  foreach($keys as $key){
   if(array_key_exists($key,$ledger)&&!is_array($ledger[$key]))return null;
   $projection[$key]=array_key_exists($key,$ledger)?['present'=>true,'row'=>$ledger[$key]]:['present'=>false];
  }
  ksort($projection,SORT_STRING);
  $actual[self::OPTION]['option_value']=$projection;
  ksort($actual,SORT_STRING);
  return ['option'=>$option,'table'=>$wpdb->options,'connection'=>$cid,'active'=>$active,'route_keys'=>$routeKeys,
   'sha256'=>hash('sha256',serialize($actual))];
 }
 /** Compare only a distinct connection's stable observation with the
  * exact pre/post images. An old image is NOT proof of rollback, since
  * the original writer could still be active or a later inverse applied.
  */
 private static function observe_option_outcome(array $before,array $after):array {
  $out=['state'=>'OUTCOME_UNRESOLVED','authorizing'=>false,'replay_allowed'=>false,'release_qualified'=>false];
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  $topology='MAD4B_SCP_Database_Topology';
  if(!current_user_can('manage_options')||!is_callable([$guard,'assert_no_external_transaction'])||
     $guard::assert_no_external_transaction()!==true)return $out;
  $writer=$topology::assert_write_ready(true);if(is_wp_error($writer))return $out;
  if(($before['active']??null)!==true||($after['active']??null)!==true||
     ($before['option']??null)!==($after['option']??null)||($before['table']??null)!==($after['table']??null)||
     ($before['connection']??null)!==($after['connection']??null)||
     !is_array($before['route_keys']??null)||$before['route_keys']!==($after['route_keys']??null)||
     !is_string($before['option']??null)||!is_string($before['connection']??null)||!ctype_digit($before['connection'])||
     !is_string($before['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$before['sha256'])||
     !is_string($after['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$after['sha256'])||
     $before['sha256']===$after['sha256'])return $out;
  $first=self::option_outcome_sample($before['option'],false,$before['route_keys']);
  $second=self::option_outcome_sample($before['option'],false,$before['route_keys']);
  if($first===null||$first!==$second||$first['table']!==$before['table']||$first['connection']===$before['connection']||is_wp_error($topology::assert_same_writer($writer))||$guard::assert_no_external_transaction()!==true)return $out;
  $state=match($first['sha256']){
   $after['sha256']=>'POSTIMAGE_OBSERVED',
   $before['sha256']=>'PREIMAGE_OBSERVED',
   default=>'DIVERGED_OBSERVED',
  };
  return array_replace($out,['state'=>$state]);
 }
 /** Advisory review binds physical evidence to an exact existing pending
  * claim. No claim creation, completion, reclaim or profile certification.
  * The supplied witness still requires independent operation provenance.
  */
 private static function observe_claim_bound_option_outcome(array $claim,array $before,array $after):array {
  $out=['state'=>'CLAIM_OUTCOME_UNRESOLVED','authorizing'=>false,'replay_allowed'=>false,'release_qualified'=>false,'provider_postcondition_certified'=>false];
  $class='MAD4B_SCP_Durable_Execution';
  if(!is_callable([$class,'observe_pending_claim'])||
     !is_string($claim['scope_key']??null)||!is_string($claim['idempotency_key']??null)||
     !is_string($claim['request_sha256']??null)||!is_int($claim['claim_epoch']??null))return $out;
  $read=static fn()=>$class::observe_pending_claim($claim['scope_key'],$claim['idempotency_key'],$claim['request_sha256'],$claim['claim_epoch']);
  $first=$read();
  if(($first['state']??null)!=='PENDING_CLAIM_OBSERVED')return $out;
  $physical=self::observe_option_outcome($before,$after);
  if($physical['state']==='OUTCOME_UNRESOLVED'||$first!==$read())return $out;
  return array_replace($out,['state'=>$physical['state'],'claim_row_sha256'=>$first['claim_row_sha256'],
   'witness_sha256'=>hash('sha256',serialize([$first,$before,$after,$physical]))]);
 }
 /** Epoch-bound candidate review: strict equality to an existing
  * captured epoch. Not proof of an authorized operation or lineage
  * across legitimate later epoch advances. No initialization. */
 private static function observe_epoch_bound_option_outcome(array $claim,array $before,array $after,array $epoch):array {
  $out=['state'=>'EPOCH_OUTCOME_UNRESOLVED','authorizing'=>false,'replay_allowed'=>false,'release_qualified'=>false,'provider_postcondition_certified'=>false];
  $class='MAD4B_SCP_Restore_Epoch';
  if(!is_callable([$class,'observe_existing_material']))return $out;
  $current=$class::observe_existing_material();
  if($current===null||$current!==$epoch)return $out;
  $review=self::observe_claim_bound_option_outcome($claim,$before,$after);
  if($review['state']==='CLAIM_OUTCOME_UNRESOLVED'||$current!==$class::observe_existing_material())return $out;
  return array_replace($review,['epoch_material_sha256'=>hash('sha256',serialize($current)),
   'witness_sha256'=>hash('sha256',serialize([$current,$review])),'operation_provenance_verified'=>false]);
 }
 /** Join the exact locally recorded checkpoint material to the current
  * physical review. A local audit hash is not independent authority.
  */
 private static function observe_checkpoint_bound_option_outcome(string $attempt,string $ability,array $claim,array $before,array $after,array $epoch):array {
  $out=['state'=>'CHECKPOINT_OUTCOME_UNRESOLVED','authorizing'=>false,'replay_allowed'=>false,'release_qualified'=>false,'provider_postcondition_certified'=>false,'operation_provenance_verified'=>false];
  $audit='MAD4B_SCP_Audit';
  if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{64}$/D',$attempt)||
     !preg_match('~^[a-z0-9_-]+/[a-z0-9_-]+$~D',$ability)||strlen($ability)>191||
     !is_callable([$audit,'observe_verified_chain_head'])||!is_callable([$audit,'execution_checkpoint_events']))return $out;
  $head=$audit::observe_verified_chain_head();
  if(($head['state']??null)!=='LOCAL_AUDIT_CHAIN_HEAD_VERIFIED')return $out;
  $lookup=$audit::execution_checkpoint_events($attempt,50);
  if(is_wp_error($lookup)||empty($lookup['chain_valid'])||empty($lookup['head_consistent'])||($lookup['scan_bound_reached']??true)||$lookup['count']>=50)return $out;
  $matches=array_values(array_filter($lookup['events'],static fn($event)=>($event['summary']['reason_code']??null)==='execution_checkpoint'&&($event['summary']['crash_point']??null)==='provider_returned'));
  if(count($matches)!==1)return $out;
  $entry=$matches[0];$summary=$entry['summary'];
  $material=hash('sha256',serialize([$claim,$before,$after,$epoch]));
  if($entry['ability']!=='mad4b/authorization:'.$ability||$entry['status']!=='execution_checkpoint'||
     ($summary['ability']??null)!==$ability||($summary['native_outcome_material_sha256']??null)!==$material)return $out;
  $review=self::observe_epoch_bound_option_outcome($claim,$before,$after,$epoch);
  if($review['state']==='EPOCH_OUTCOME_UNRESOLVED'||$head!==$audit::observe_verified_chain_head()||
     $lookup!==$audit::execution_checkpoint_events($attempt,50))return $out;
  return array_replace($review,['local_checkpoint_matched'=>true,'execution_attempt_sha256'=>$attempt,'audit_event_sha256'=>$entry['entry_hash'],
   'external_anchor_verified'=>false,'witness_sha256'=>hash('sha256',serialize([$review,$attempt,$entry['entry_hash']]))]);
 }
 /** Private term participant; no new native writer or delivery admission. */
 private static function persist_owned_term_intents(array $lease,array $intents,int $termId,array $expected):bool {
  $guard='MAD4B_SCP_Database_Transaction_Guard';
  if($termId<1||!is_callable([$guard,'observe_owned_transaction'])||is_wp_error($guard::observe_owned_transaction($lease))||
     !self::validate_typed_route_intents($intents,'native_term_meta_change'))return false;
  $cid=self::ledger_connection(true);if($cid===null)return false;
  $head=null;
  if(!self::advance_owned_generation($lease,$termId,$cid,$expected,'term_meta',$head))return false;
  return self::persist_owned_ledger_rows($lease,$cid,0,$intents,null,[
   'object:term_meta:'.$termId=>['group'=>'term_meta','key'=>$termId,'generation'=>$head['generation']]]);
 }
 private static function persist_owned_ledger_rows(array $lease,string $cid,int $postId,array $intents,?array $custom=null,array $typed=[],?string &$ledgerEvidence=null):bool {
  $ledgerEvidence=null;
  global $wpdb;$guard='MAD4B_SCP_Database_Transaction_Guard';
  if(self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $table=self::ledger_table();
  $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name=%s FOR UPDATE",self::OPTION));
  if($wpdb->last_error||!is_string($raw)||strlen($raw)>4194304)return false;
  $rows=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>64]);
  if(!is_array($rows)||serialize($rows)!==$raw)return false;
  // Independent reserved key: a later URL revision cannot discard a
  // pending resource invalidation. A newer mutation of this same resource
  // supersedes the deletion intent, never a different resource.
  if($typed){
   if($custom!==null||$postId!==0||count($typed)>3||!$intents)return false;
   foreach($typed as $objectKey=>$identity){
    if(!self::typed_object_identity_matches($objectKey,$identity))return false;
    $routeKeys=array_keys($intents);
    if(array_key_exists($objectKey,$rows)){
     $prior=$rows[$objectKey];
     if(!is_array($prior)||!self::typed_object_identity_matches($objectKey,$prior)||
        (($prior['state']??null)!=='OBJECT_INVALIDATION_PENDING'&&!(($prior['state']??null)==='OBJECT_READBACK_PENDING'&&($prior['group']??null)==='options'))||
        !is_string($prior['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$prior['revision']))return false;
     $previous=self::object_route_keys($prior);
     $routeKeys=$previous===null?null:array_values(array_unique(array_merge($previous,$routeKeys)));
     $identity['superseded_revision']=$prior['revision'];
     $identity['superseded_intent_sha256']=hash('sha256',serialize($prior));
    }
    if(is_array($routeKeys)&&count($routeKeys)>400)$routeKeys=null;
    if(is_array($routeKeys))sort($routeKeys,SORT_STRING);
    // Do not mix object IDs with route hashes for subsequent shared buckets.
    $newObjects[$objectKey]=array_merge(['state'=>'OBJECT_INVALIDATION_PENDING'],$identity,[
     'route_keys'=>$routeKeys,'revision'=>substr(hash('sha256',wp_generate_uuid4()),0,24),'updated'=>time()]);
   }
   $intents=array_replace($intents,$newObjects);
  }elseif($custom!==null){
   $objectKey='object:jet_engine_custom_tables:'.$postId;
   if(isset($rows[$objectKey])){
    $previous=$rows[$objectKey];
    if(!is_array($previous)||($previous['state']??null)!=='OBJECT_INVALIDATION_PENDING'||
       ($previous['post_id']??null)!==$postId||($previous['cache_key_sha256']??null)!==$custom['cache_key_sha256'])return false;
   }
   $intents[$objectKey]=$custom;
  }else{
  $objectKey='object:post_meta:'.$postId;
  $routeKeys=array_keys($intents);
  if(isset($rows[$objectKey])){
   $previous=self::object_route_keys($rows[$objectKey]);
   // A legacy or malformed dependency map cannot be narrowed by a new edit.
   $routeKeys=$previous===null?null:array_values(array_unique(array_merge($previous,$routeKeys)));
  }
  if(is_array($routeKeys)&&count($routeKeys)>400)$routeKeys=null;
  if(is_array($routeKeys))sort($routeKeys,SORT_STRING);
  $intents[$objectKey]=['state'=>'OBJECT_INVALIDATION_PENDING','post_id'=>$postId,'route_keys'=>$routeKeys,
   'revision'=>substr(hash('sha256',wp_generate_uuid4()),0,24),'updated'=>time()];
  }
  $next=serialize(array_replace($rows,$intents));
  if(strlen($next)>4194304||self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $n=$table===$wpdb->options
   ?$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$next,self::OPTION,$raw))
   :$wpdb->query($wpdb->prepare("UPDATE `{$table}` SET option_value=%s, payload_bytes=%d, payload_sha256=%s, updated_at=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$next,strlen($next),hash('sha256',$next),current_time('mysql',true),self::OPTION,$raw));
  if($n!==1||$wpdb->last_error||self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  $observed=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name=%s",self::OPTION));
  if($wpdb->last_error||$observed!==$next||self::ledger_connection(true)!==$cid||is_wp_error($guard::observe_owned_transaction($lease)))return false;
  ksort($intents,SORT_STRING);
  $ledgerEvidence=hash('sha256',serialize($intents));
  return true;
 }
 public static function queue_urls($urls,$reason='content_change'){
  $safe=array_values(array_unique(array_filter($urls,[__CLASS__,'safe_url'])));if(!$safe)return [];
  if(self::ledger_connection(false)===null){error_log('MAD4B_CACHE_LIFECYCLE_CALLER_TRANSACTION');return [];}
  add_option(self::OPTION,[],'','no');
  $created=self::build_route_intents($safe,$reason);
  $ok=self::mutate_route_ledger(static function(array $rows)use($created){
   $now=time();$rows=array_replace($rows,$created);
   foreach($rows as $key=>$row)if(($row['state']??'')==='VERIFIED'&&($row['updated']??0)<$now-30*DAY_IN_SECONDS)unset($rows[$key]);
   return $rows;
  });
  if(!$ok)return [];
  if($reason!=='page_dependency_origin')self::deliver_ready_rows($created,12);
  return $safe; // Durable enqueue, not a provider receipt.
 }
 /** Renderer-specific compare-and-swap. The observed revision is a
  * precondition, not authority to overwrite an in-flight route intent.
  * General content invalidation keeps its own existing enqueue semantics.
  */
 public static function queue_renderer_origin(string $url,?string $expected,string $revision):array {
  if(!self::safe_url($url)||!preg_match('/^[a-f0-9]{24}$/D',$revision)||
     ($expected!==null&&(!preg_match('/^[a-f0-9]{24}$/D',$expected)||$expected===$revision)))
   return ['state'=>'INVALID_INTENT','route'=>null];
  if(self::ledger_connection(false)===null)return ['state'=>'LEDGER_UNAVAILABLE','route'=>null];
  add_option(self::OPTION,[],'','no');
  $key=self::key($url);$created=self::build_route_intents([$url],'page_dependency_origin');
  $created[$key]['revision']=$revision;
  $created[$key]['renderer_expected_revision']=$expected;
  $matches=static fn($row)=>is_array($row)&&($row['url']??null)===$url&&
   ($row['reason']??null)==='page_dependency_origin'&&($row['revision']??null)===$revision&&
   array_key_exists('renderer_expected_revision',$row)&&$row['renderer_expected_revision']===$expected;
  $result=['state'=>'LEDGER_UNCONFIRMED','route'=>null];
  $ok=self::mutate_route_ledger(static function(array $rows)use($key,$url,$expected,$created,$matches,&$result){
   $present=array_key_exists($key,$rows);$old=$rows[$key]??null;
   if($matches($old)){
    $result=['state'=>'REPLAY_OBSERVED','route'=>null];return null;
   }
   if(($present&&(!is_array($old)||($old['url']??null)!==$url||
      !is_string($old['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$old['revision'])))||
      ($present?($old['revision']!==$expected):($expected!==null))){
    $result=['state'=>'REVISION_CONFLICT','route'=>null];return null;
   }
   if($present&&($old['delivery_state']??null)!=='HOOK_RETURNED'){
    $result=['state'=>'ACTIVE_OR_UNKNOWN_INTENT','route'=>null];return null;
   }
   $rows[$key]=$created[$key];return $rows;
  });
  if($ok)return ['state'=>'QUEUED','route'=>$created[$key]];
  if($result['state']==='REPLAY_OBSERVED'){
   $rows=self::read_route_ledger();$row=$rows[$key]??null;
   return $matches($row)?['state'=>'REPLAYED','route'=>$row]:['state'=>'LEDGER_UNCONFIRMED','route'=>null];
  }
  return $result;
 }
 /** Read authoritative pending rows even if the options object cache is stale. */
 public static function read_route_ledger():?array {
  global $wpdb;
  $cid=self::ledger_connection(false);if($cid===null)return null;
  $table=self::ledger_table();
  $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name=%s",self::OPTION));
  if($wpdb->last_error||!is_string($raw)||self::ledger_connection(false)!==$cid)return null;
  $rows=maybe_unserialize($raw);return is_array($rows)?$rows:null;
 }
 /** A missing or malformed scope is unknown, never an empty dependency set. */
 private static function object_route_keys($row):?array {
  if(!is_array($row)||(($row['state']??null)!=='OBJECT_INVALIDATION_PENDING'&&
     !(($row['state']??null)==='OBJECT_READBACK_PENDING'&&($row['group']??null)==='options'&&is_string($row['key']??null)&&self::typed_object_identity_matches('object:options:'.hash('sha256',$row['key']),$row)))||
     !is_array($keys=$row['route_keys']??null)||!$keys||count($keys)>400)return null;
  foreach($keys as $key)if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))return null;
  return array_values(array_unique($keys));
 }
 private static function route_waits_for_object(array $rows,string $key):bool {
  foreach($rows as $k=>$row){
   if(!is_string($k)||!str_starts_with($k,'object:'))continue;
   $scope=self::object_route_keys($row);
   if($scope===null||in_array($key,$scope,true))return true;
  }
  return false;
 }
 /** Idempotent targeted deletion, not replay of the source mutation.
  * A missing cache entry is an observation, not a backend health receipt.
  * Exact revision removal protects newer pending resource changes.
  */
 /** Request distinction is observational, not a signed worker identity. */
 private static function observation_request():string {
  return self::$observation_request??=bin2hex(random_bytes(32));
 }
 /** Bounded native option cache parity. No value or value digest leaves
  * this process. Unknown/missing cache entries and oversized buckets hold.
  */
 private static function option_cache_matches_physical(string $key):?bool {
  global $wpdb;
  if(self::resource_generation_option($key,'options')===null||self::ledger_connection(false)===null)return null;
  $found=null;$cached=wp_cache_get($key,'options',true,$found);
  if($found!==true)return null;
  if($key==='alloptions'){
   $autoload=wp_autoload_values_to_autoload();
   if(!is_array($autoload)||!$autoload||count($autoload)>10||array_filter($autoload,static fn($v)=>!is_string($v)||!preg_match('/^[a-z-]{1,16}$/D',$v)))return null;
   $marks=implode(',',array_fill(0,count($autoload),'%s'));
   $rows=$wpdb->get_results($wpdb->prepare("SELECT option_name,option_value FROM {$wpdb->options} WHERE autoload IN ($marks) LIMIT 501",...$autoload),ARRAY_A);
   if($wpdb->last_error||!is_array($rows)||!$rows||count($rows)>500||!is_array($cached)||count($cached)>500)return null;
   $actual=[];$bytes=0;
   foreach($rows as $r){$bytes+=strlen($r['option_value']);if($bytes>1048576)return null;$actual[$r['option_name']]=$r['option_value'];}
   ksort($actual);ksort($cached);return $actual===$cached;
  }
  if($key==='notoptions'){
   if(!is_array($cached)||count($cached)>500)return null;
   foreach($cached as $name=>$value){
    if(!is_string($name)||$name===''||strlen($name)>191||$value!==true)return null;
    $present=$wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$wpdb->options} WHERE option_name=%s LIMIT 1",$name));
    if($wpdb->last_error)return null;
    if($present!==null)return false;
   }
   return true;
  }
  $rows=$wpdb->get_results($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2",$key),ARRAY_A);
  if($wpdb->last_error||!is_array($rows)||count($rows)!==1||$rows[0]['option_name']!==$key||
     in_array($rows[0]['autoload'],wp_autoload_values_to_autoload(),true)||strlen($rows[0]['option_value'])>1048576)return null;
  return $cached===$rows[0]['option_value'];
 }
 /** Observe readback in a different request and writer connection. This
  * is not provider attestation or delayed-fill exclusion, so it cannot
  * remove a fence. Only the exact observed ledger revision is updated.
  */
 private static function observe_option_intent_readback(string $objectKey):array {
  $out=['state'=>'READBACK_UNQUALIFIED','mutation_performed'=>false,'authorizing'=>false,'release_qualified'=>false];
  $cid=self::ledger_connection(false);
  $ledger=self::read_route_ledger();$row=$ledger[$objectKey]??null;
  if($cid===null||!is_array($row)||($row['state']??null)!=='OBJECT_READBACK_PENDING'||($row['group']??null)!=='options')return $out;
  $key=$row['key']??null;$generation=$row['generation']??null;$revision=$row['revision']??null;$deletion=$row['deletion_observation']??[];
  if(!is_string($key)||self::resource_generation_option($key,'options')===null||$objectKey!=='object:options:'.hash('sha256',$key)||
     !is_string($generation)||!preg_match('/^[a-f0-9]{64}$/D',$generation)||!is_string($revision)||!preg_match('/^[a-f0-9]{24}$/D',$revision)||
     ($deletion['generation']??null)!==$generation||($deletion['revision']??null)!==$revision||
     ($deletion['positive_delete_and_miss']??null)!==true||!is_string($deletion['request']??null)||!is_string($deletion['connection']??null)||
     $deletion['request']===self::observation_request()||$deletion['connection']===$cid)return $out;
  $expected=['state'=>'HEAD_OBSERVED','generation'=>$generation];
  if(self::generation_row($key,false,'options')!==$expected)return $out;
  $first=self::option_cache_matches_physical($key);
  $second=self::option_cache_matches_physical($key);
  if($first===null||$first!==$second||self::ledger_connection(false)!==$cid||
     self::generation_row($key,false,'options')!==$expected||(self::read_route_ledger()[$objectKey]??null)!==$row)return $out;
  $state=$first?'READBACK_MATCH_OBSERVED':'READBACK_DRIFT_OBSERVED';
  $saved=self::mutate_route_ledger(static function(array $current)use($objectKey,$row,$state,$generation,$revision,$cid){
   if(($current[$objectKey]??null)!==$row)return null;
   $current[$objectKey]['readback_observation']=['state'=>$state,'generation'=>$generation,'revision'=>$revision,
    'request'=>self::observation_request(),'connection'=>$cid,'observed_at'=>time(),
    'independent_provider_receipt_verified'=>false,'delayed_fill_excluded'=>false,'release_qualified'=>false];
   return strlen(serialize($current))<=4194304?$current:null;
  });
  return $saved?array_replace($out,['state'=>$state,'mutation_performed'=>true]):$out;
 }
 /** Recovered private option candidate. No public or scheduled caller.
  * Retains the exact revision and route fences after a positive deletion.
  * A forced miss alone is not a receipt, and cannot release a route.
  */
 private static function recover_supported_object_intents(int $limit,bool $optionCandidate):array {
  if(!$optionCandidate)return self::recover_object_intents($limit);
  $out=['observed_absent'=>0,'pending'=>0,'failed'=>0,'unconfirmed_absence'=>0,'provider_receipt_verified'=>false,'authorizing'=>false];
  $rows=self::read_route_ledger();$cid=self::ledger_connection(false);
  if($rows===null||$cid===null)return $out+['state'=>'LEDGER_UNAVAILABLE'];
  $pending=array_filter($rows,static fn($r,$k)=>is_string($k)&&str_starts_with($k,'object:'),ARRAY_FILTER_USE_BOTH);
  $options=array_filter($pending,static fn($r)=>is_array($r)&&($r['group']??null)==='options'&&($r['state']??null)==='OBJECT_INVALIDATION_PENDING');
  uasort($options,static fn($a,$b)=>(int)($a['updated']??0)<=>(int)($b['updated']??0));
  foreach(array_slice($options,0,max(0,min(3,$limit)),true) as $objectKey=>$row){
   if(!self::typed_object_identity_matches($objectKey,$row)||!is_string($row['revision']??null)||!preg_match('/^[a-f0-9]{24}$/D',$row['revision'])||
      !is_int($row['updated']??null)||self::object_route_keys($row)===null||class_exists('LiteSpeed\Object_Cache',false)){
    ++$out['failed'];continue;
   }
   $key=$row['key'];$generation=$row['generation'];$revision=$row['revision'];
   $expected=['state'=>'HEAD_OBSERVED','generation'=>$generation];
   if(self::ledger_connection(false)!==$cid||self::generation_row($key,false,'options')!==$expected||
      (self::read_route_ledger()[$objectKey]??null)!==$row){++$out['failed'];continue;}
   try{
    $deleted=wp_cache_delete($key,'options');
    $found=null;wp_cache_get($key,'options',true,$found);
    if($deleted!==true||$found!==false){++$out['unconfirmed_absence'];++$out['failed'];continue;}
   }catch(Throwable $e){++$out['unconfirmed_absence'];++$out['failed'];continue;}
   if(self::ledger_connection(false)!==$cid||self::generation_row($key,false,'options')!==$expected){++$out['failed'];continue;}
   $saved=self::mutate_route_ledger(static function(array $current)use($objectKey,$row,$generation,$revision,$cid){
    if(($current[$objectKey]??null)!==$row)return null;
    $current[$objectKey]['state']='OBJECT_READBACK_PENDING';
    $current[$objectKey]['deletion_observation']=['generation'=>$generation,'revision'=>$revision,'positive_delete_and_miss'=>true,'observed_at'=>time(),
      'request'=>self::observation_request(),'connection'=>$cid,'independent_readback_verified'=>false,'provider_receipt_verified'=>false];
    return strlen(serialize($current))<=4194304?$current:null;
   });
   if($saved)++$out['observed_absent'];else ++$out['failed'];
  }
  $remaining=self::read_route_ledger();
  if($remaining===null)return $out+['state'=>'LEDGER_UNAVAILABLE'];
  $out['pending']=count(array_filter(array_keys($remaining),static fn($k)=>is_string($k)&&str_starts_with($k,'object:')));
  return $out+['state'=>'OBJECT_CACHE_OBSERVATION'];
 }
 /** Delete one key through WordPress and observe absence through the same owner. */
 private static function invalidate_object_key($key,string $group,callable $observe):?string {
  if(!function_exists('wp_using_ext_object_cache'))return null;
  $external=wp_using_ext_object_cache();
  $owner=$GLOBALS['wp_object_cache']??null;
  if(!is_object($owner))return null;
  if(!$external&&(!defined('WP_CONTENT_DIR')||file_exists(WP_CONTENT_DIR.'/object-cache.php')||
    is_link(WP_CONTENT_DIR.'/object-cache.php')))return null;

  wp_cache_delete($key,$group);
  if(($GLOBALS['wp_object_cache']??null)!==$owner||wp_using_ext_object_cache()!==$external)return null;

  if($external){
   // The observer owns the first forced read. A generic miss can prime a
   // negative entry in request memory. A true delete is also insufficient.
   $evidence=$observe();
   $scope=($evidence['backend_absence_observed']??null)===true?'native_backend_absence':null;
  }else{
   $found=null;
   wp_cache_get($key,$group,false,$found);
   $scope=$found===false?'request_local_absence':null;
  }
  return ($GLOBALS['wp_object_cache']??null)===$owner&&wp_using_ext_object_cache()===$external?$scope:null;
 }
 public static function recover_object_intents(int $limit=3,?array $exactCustom=null):array {
  $out=['observed_absent'=>0,'pending'=>0,'failed'=>0,'unconfirmed_absence'=>0,'native_absence_observed'=>0,'deferred_operator'=>0];
  $rows=self::read_route_ledger();
  if($rows===null)return $out+['state'=>'LEDGER_UNAVAILABLE'];
  $pending=array_filter($rows,static fn($r,$k)=>is_string($k)&&str_starts_with($k,'object:'),ARRAY_FILTER_USE_BOTH);
  if($exactCustom!==null){
   $id=$exactCustom['post_id']??null;$key=is_int($id)&&$id>0?'object:jet_engine_custom_tables:'.$id:'';
   // Immediate delivery selects only the exact committed row, never another
   // pending resource or a newer generation of the same resource.
   if(!current_user_can('manage_options')||$key===''||($pending[$key]??null)!==$exactCustom)
    return array_replace($out,['state'=>'EXACT_INTENT_UNAVAILABLE','failed'=>1,'pending'=>count($pending),'provider_receipt_verified'=>false]);
   $pending=[$key=>$exactCustom];
  }
  // An unauthenticated timer must not exhaust the existing core recovery
  // budget on custom intents requiring an operator. Leave those rows intact.
  if(!current_user_can('manage_options'))foreach($pending as $key=>$row){
   if(is_array($row)&&is_int($row['post_id']??null)&&$row['post_id']>0&&
      $key==='object:jet_engine_custom_tables:'.$row['post_id']&&($row['state']??null)==='OBJECT_INVALIDATION_PENDING'){
    unset($pending[$key]);++$out['deferred_operator'];
   }
  }
  $out['deferred_typed']=0;
  foreach($pending as $key=>$row)if(is_array($row)&&in_array($row['state']??null,['OBJECT_INVALIDATION_PENDING','OBJECT_READBACK_PENDING'],true)&&self::typed_object_identity_matches($key,$row)){unset($pending[$key]);++$out['deferred_typed'];}
  uasort($pending,static fn($a,$b)=>(int)($a['updated']??0)<=>(int)($b['updated']??0));
  foreach(array_slice($pending,0,max(0,min(3,$limit)),true) as $key=>$row){
   $id=$row['post_id']??null;$rev=$row['revision']??null;
   $custom=is_int($id)&&$key==='object:jet_engine_custom_tables:'.$id;
   if(!is_int($id)||$id<1||(!$custom&&$key!=='object:post_meta:'.$id)||
      ($row['state']??null)!=='OBJECT_INVALIDATION_PENDING'||
      !is_string($rev)||!preg_match('/^[a-f0-9]{24}$/D',$rev)){++$out['failed'];continue;}
   if(self::ledger_connection(false)===null){++$out['failed'];break;}
   try{
    $diag='MAD4B_SCP_Object_Cache_Diagnostics';
    $cacheOwner=$GLOBALS['wp_object_cache']??null;
    $customScope=null;
    if($custom){
     // Resolve the exact committed resource under the original operator permissions.
     $registry='MAD4B_SCP_Resource_Registry';$owner=null;
     if(!is_callable([$registry,'observe_custom_cache_intent_target'])||
        ($registry::observe_custom_cache_intent_target($row,$owner)['state']??null)!=='CUSTOM_CACHE_TARGET_MATCH'||!is_object($owner)){
      ++$out['failed'];continue;
     }
     $owner->db->reset_found_items_cache();
     $customScope=self::invalidate_object_key($owner->get_cache_key($id),'jet_engine_custom_tables',
      static fn()=>is_callable([$diag,'observe_native_custom_post_meta_absence'])?$diag::observe_native_custom_post_meta_absence($id,$owner):[]);
     if($customScope===null){++$out['unconfirmed_absence'];++$out['failed'];continue;}
    }
    $scope=self::invalidate_object_key($id,'post_meta',
     static fn()=>is_callable([$diag,'observe_native_post_meta_absence'])?$diag::observe_native_post_meta_absence($id):[]);
    if($scope===null||($custom&&($customScope!==$scope||($GLOBALS['wp_object_cache']??null)!==$cacheOwner))){
     ++$out['unconfirmed_absence'];++$out['failed'];continue;
    }
    $native=$scope==='native_backend_absence';
    if($native)++$out['native_absence_observed'];
    if($custom){
     $rechecked=null;
     if(($registry::observe_custom_cache_intent_target($row,$rechecked)['state']??null)!=='CUSTOM_CACHE_TARGET_MATCH'||$rechecked!==$owner){++$out['failed'];continue;}
    }
   }catch(Throwable $e){++$out['failed'];continue;}
   // Keep local evidence of the exact bound intent, not a provider receipt.
   // Its insertion and pending-row removal share the existing ledger transaction.
   $observation=null;$observationKey=null;
   if($custom&&array_key_exists('journal_binding',$row)){
    $binding=$row['journal_binding'];$mid=$binding['mutation_id']??null;
    if(!is_array($binding)||!is_string($mid)||!preg_match('/^[a-f0-9-]{36}$/D',$mid)||
       !is_string($binding['rollback_payload_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$binding['rollback_payload_sha256'])||
       !is_string($binding['preimage_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$binding['preimage_sha256'])){++$out['failed'];continue;}
    $observationKey='object-delivery:'.$mid;
    $observation=['contract'=>'mad4b.local-object-delivery-observation.v1','state'=>'OBJECT_ABSENCE_OBSERVED',
      'journal_binding'=>$binding,'post_id'=>$id,'field'=>$row['field'],'resource_identity_sha256'=>$row['resource_identity_sha256'],
      'storage_row_identity_sha256'=>$row['storage_row_identity_sha256'],'cache_key_sha256'=>$row['cache_key_sha256'],
      'intent_revision'=>$rev,'intent_sha256'=>hash('sha256',serialize($row)),
      'observation_scope'=>$scope,'updated'=>time(),'provider_receipt_verified'=>false];
    $observation['observation_sha256']=hash('sha256',serialize($observation));
   }
   $ack=self::mutate_route_ledger(static function(array $current)use($key,$rev,$id,$row,$observationKey,$observation){
    $r=$current[$key]??[];
    if($r!==$row)return null;
    if(($r['revision']??null)!==$rev||($r['post_id']??null)!==$id||
       ($r['state']??null)!=='OBJECT_INVALIDATION_PENDING')return null;
    if($observationKey!==null){
     if(array_key_exists($observationKey,$current))return null;
     $current[$observationKey]=$observation;
    }
    unset($current[$key]);
    return strlen(serialize($current))<=4194304?$current:null;
   });
   if($ack&&$observationKey!==null){
    $observed=self::read_route_ledger();
    $ack=is_array($observed)&&($observed[$observationKey]??null)===$observation;
   }
   if($ack)++$out['observed_absent'];else ++$out['failed'];
  }
  $remaining=self::read_route_ledger();
  if($remaining===null)return $out+['state'=>'LEDGER_UNAVAILABLE'];
  $out['pending']=count(array_filter(array_keys($remaining),static fn($k)=>is_string($k)&&str_starts_with($k,'object:')));
  return $out+['state'=>'OBJECT_CACHE_OBSERVATION','provider_receipt_verified'=>false];
 }
 /** First delivery only: no automatic repeat of an entered provider call.
  * No synthetic receipt: WordPress action return is not LiteSpeed proof.
  */
 public static function page_dependency_web_delivery_available():bool {
  return PHP_SAPI!=='cli'&&PHP_SAPI!=='phpdbg'
   &&!(defined('WP_CLI')&&WP_CLI)&&!(defined('DOING_CRON')&&DOING_CRON)
   &&defined('LITESPEED_ON')&&LITESPEED_ON
   &&!headers_sent()&&!defined('LITESPEED_DID_send_headers')
   &&!empty($_SERVER['REQUEST_METHOD'])&&has_action('litespeed_purge_url');
 }
 /** Deferred intents are delivered by the existing ledger on real HTTP requests,
  * before the native LiteSpeed response-header phase. No new purge endpoint.
  */
 public static function deliver_page_dependency_web():array {
  if(!self::page_dependency_web_delivery_available())return ['state'=>'WEB_DELIVERY_UNAVAILABLE'];
  // CLI mutations can enqueue content/query revisions without a web-only
  // LiteSpeed provider. Recover the actually requested public route first,
  // not an unrelated backlog of purges on the visitor hot path.
  $routeKey=null;
  if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&empty($_SERVER['QUERY_STRING'])
     &&!self::context()&&!is_user_logged_in()){
   $path=wp_parse_url((string)($_SERVER['REQUEST_URI']??'/'),PHP_URL_PATH);
   if(is_string($path)&&str_starts_with($path,'/')){
    $url='https://'.wp_parse_url(get_option('home'),PHP_URL_HOST).$path;
    if(self::safe_url($url))$routeKey=self::key($url);
   }
  }
  $hint=get_option(self::OPTION,[]);
  if(!self::web_delivery_candidates((array)$hint,$routeKey))return ['state'=>'NO_PENDING_WEB_DELIVERY'];
  $rows=self::read_route_ledger();
  if($rows===null)return ['state'=>'LEDGER_UNAVAILABLE'];
  $rows=self::web_delivery_candidates($rows,$routeKey);
  return ['state'=>'WEB_DELIVERY_SCAN']+self::deliver_ready_rows($rows,12);
 }
 /** Read-only selection: never replay ENTERED or returned provider calls. */
 public static function web_delivery_candidates(array $rows,?string $routeKey):array {
  $ready=static fn($r)=>is_array($r)&&($r['delivery_state']??null)==='READY'
     &&($r['state']??null)==='PENDING_INVALIDATION';
  if($routeKey!==null&&isset($rows[$routeKey])&&$ready($rows[$routeKey])
     &&in_array($rows[$routeKey]['reason']??null,['content_change','query_definition_change'],true))
   return [$routeKey=>$rows[$routeKey]];
  return array_filter($rows,static fn($r)=>$ready($r)&&($r['reason']??null)==='page_dependency_origin');
 }
 private static function deliver_ready_rows(array $rows,int $limit):array {
  $out=['entered'=>0,'returned'=>0,'uncertain'=>0,'skipped'=>0,'provider_available'=>(bool)has_action('litespeed_purge_url')];
  if(!$out['provider_available'])return $out;
  $ledger=self::read_route_ledger();
  if($ledger===null)return $out;
  $ready=[];
  foreach($rows as $key=>$row){
   if(!is_array($row)||($row['delivery_state']??null)!=='READY'||($row['state']??null)!=='PENDING_INVALIDATION'||
      !self::safe_url($row['url']??null)||self::key($row['url'])!==$key||
      !preg_match('/^[a-f0-9]{24}$/D',(string)($row['revision']??'')))continue;
   if(($row['reason']??null)==='page_dependency_origin'&&!self::page_dependency_web_delivery_available())continue;
   if(self::route_waits_for_object($ledger,$key))continue;
   $ready[$key]=$row;
  }
  uasort($ready,static fn($a,$b)=>(int)($a['updated']??0)<=>(int)($b['updated']??0));
  foreach(array_slice($ready,0,$limit,true) as $key=>$row){
   if(!has_action('litespeed_purge_url'))break;
   $token=wp_generate_uuid4();$revision=$row['revision'];$url=$row['url'];
   $claimed=self::mutate_route_ledger(static function(array $current)use($key,$revision,$url,$token){
    if(self::route_waits_for_object($current,$key))return null;
    $r=$current[$key]??[];
    if(($r['revision']??null)!==$revision||($r['delivery_state']??null)!=='READY'||
       ($r['state']??null)!=='PENDING_INVALIDATION'||($r['url']??null)!==$url)return null;
    $current[$key]['delivery_state']='ENTERED';
    $current[$key]['delivery_token']=$token;
    $current[$key]['delivery_entered']=time();
    return $current;
   });
   if(!$claimed){++$out['skipped'];continue;}
   ++$out['entered'];$state='HOOK_RETURNED';
   try{do_action('litespeed_purge_url',$url);}
   catch(Throwable $e){$state='UNCERTAIN';error_log('MAD4B_CACHE_LIFECYCLE_DELIVERY_UNCERTAIN');}
   $saved=self::mutate_route_ledger(static function(array $current)use($key,$revision,$token,$state){
    $r=$current[$key]??[];
    if(($r['revision']??null)!==$revision||($r['delivery_state']??null)!=='ENTERED'||
       ($r['delivery_token']??null)!==$token)return null;
    $current[$key]['delivery_state']=$state;
    $current[$key]['delivery_observed']=time();
    return $current;
   });
   if($saved&&$state==='HOOK_RETURNED')++$out['returned'];else ++$out['uncertain'];
  }
  return $out;
 }
 /** Report authoritative pending object intents, without exposing key material. */
 public static function object_recovery_status():array {
  $rows=self::read_route_ledger();
  $out=['state'=>'LEDGER_UNAVAILABLE','core_pending'=>null,'custom_pending'=>null,'unclassified_pending'=>null,
   'custom_requires_operator_context'=>true,'automatic_custom_recovery_qualified'=>false,'authorizing'=>false];
  if($rows===null)return $out;
  $out['state']='LEDGER_OBSERVED';$out['core_pending']=$out['custom_pending']=$out['unclassified_pending']=0;
  foreach($rows as $key=>$row){
   if(!is_string($key)||!str_starts_with($key,'object:'))continue;
   $id=is_array($row)?($row['post_id']??null):null;
   if(!is_int($id)||$id<1||($row['state']??null)!=='OBJECT_INVALIDATION_PENDING')++$out['unclassified_pending'];
   elseif($key==='object:post_meta:'.$id)++$out['core_pending'];
   elseif($key==='object:jet_engine_custom_tables:'.$id)++$out['custom_pending'];
   else ++$out['unclassified_pending'];
  }
  return $out;
 }
 public static function recover_ready_delivery():array {
  $objects=self::recover_object_intents();
  $rows=self::read_route_ledger();
  if($rows===null)return ['state'=>'LEDGER_UNAVAILABLE','purge_reissued'=>false];
  return ['state'=>'FIRST_DELIVERY_SCAN','purge_reissued'=>false,'object_cache_observation'=>$objects]+self::deliver_ready_rows($rows,3);
 }
 public static function flush(){if(!self::$posts&&!self::$terms&&!self::$dirty)return;$urls=self::dependencies();self::$posts=[];self::$terms=[];self::$extra=[];self::queue_urls($urls);self::$removed=[];self::$dirty=false;self::$archive_types=[];self::$membership_change=false;self::$taxonomy_change=false;}
 public static function context(){
  foreach(array_keys($_COOKIE) as $key)if(preg_match('/(?:currency|market|passport|traveller|traveler|mad4b_country_selected_v1|travel_booking_nationality_preference_v1|woocommerce_items_in_cart|wp_woocommerce_session_)/i',(string)$key))return 'personalized_cookie';
  if(isset($_GET['_mad4b_cache_delivery']))return 'native_purge_delivery';
  // Unified Date Intent and WCML's URL currency selector are visitor context.
  // Protect them at WordPress origin even when the edge already bypasses queries.
  foreach(array_keys($_GET) as $key)if(preg_match('/^(?:currency|market|country|passport|travel_date|start_date|adults|children|infants|wc-ajax|wcmlc|mad4b_date_(?:mode|from|to|clear))$/i',(string)$key))return 'personalized_query';
  return null;
 }

 /** A current response already isolated by the cache owner, not a request
  * to disable caching or certify CDN/element cache configuration. */
 public static function render_isolation_evidence():array {
  $unknown=['isolated'=>false,'reason'=>'private_response_not_observed'];
  if(!defined('DONOTCACHEPAGE')||DONOTCACHEPAGE!==true||!function_exists('headers_list'))return $unknown;
  $control=[];$policy=[];
  foreach(headers_list() as $header){
   if(stripos($header,'Cache-Control:')===0)$control[]=strtolower(trim(substr($header,14)));
   if(stripos($header,'X-MAD4B-Cache-Policy:')===0)$policy[]=trim(substr($header,21));
  }
  return self::classify_render_isolation($control,$policy);
 }
 public static function classify_render_isolation(array $control,array $policy):array {
  $unknown=['isolated'=>false,'reason'=>'private_response_not_observed'];
  if(count($control)!==1||$policy!==['private-context']||!is_string($control[0]))return $unknown;
  $tokens=array_map('trim',explode(',',strtolower($control[0])));
  if(!in_array('private',$tokens,true)||!in_array('no-store',$tokens,true)||in_array('public',$tokens,true))return $unknown;
  foreach($tokens as $token)if(str_starts_with($token,'s-maxage='))return $unknown;
  return ['isolated'=>true,'reason'=>'native_private_response','scope'=>'current_origin_response_only'];
 }
 public static function early_headers($headers){if(self::context()){$headers['Cache-Control']='private, no-store, no-cache, max-age=0, must-revalidate';$headers['X-MAD4B-Cache-Policy']='private-context';}return $headers;}
 public static function headers(){
  if(headers_sent())return;
  $private=self::context()||is_user_logged_in()||is_preview()||is_search()||($_SERVER['REQUEST_METHOD']??'GET')!=='GET';
  if($private){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);do_action('litespeed_control_set_nocache','MAD4B private context');nocache_headers();header('Cache-Control: private, no-store, no-cache, max-age=0, must-revalidate',true);header('X-MAD4B-Cache-Policy: private-context');return;}
  if(is_404()||is_feed()||is_admin())return;
  $url='https://'.(wp_parse_url(get_option('home'),PHP_URL_HOST)).(wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/');
  if(!self::safe_url($url))return;
  // Native page cache stays enabled; shared edge HTML requires proven context isolation.
  if(defined('LITESPEED_ON')&&LITESPEED_ON&&get_option('mad4b_cache_lifecycle_edge_isolation_verified_v1',false)!==true){header('Cache-Control: private, max-age=0, must-revalidate',true);header('X-MAD4B-Edge-Policy: origin-page-cache');}
  header('Vary: Cookie',false);
  header('X-MAD4B-Content-Revision: '.self::revision($url));header('X-MAD4B-Cache-Lifecycle: '.self::VERSION);
 }
 public static function rest_headers($response,$server,$request){
  $route=$request->get_route();if(preg_match('~(?:quote|booking|checkout|payment|availability|pricing|calculate|cart)~i',$route)||self::context()){$response=rest_ensure_response($response);$response->header('Cache-Control','private, no-store, no-cache, max-age=0, must-revalidate');$response->header('X-MAD4B-Cache-Policy','private-commerce');}return $response;
 }
}
MAD4B_Cache_Lifecycle_V1::boot();

}
