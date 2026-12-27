<?php
/**
 * Plugin Name: MAD4B Transport Gallery Integrity — Per-Mode Evidence
 * Description: Inspects Tour-linked transport media, cross-mode reuse and editorial quarantine without modifying public content, pricing, or Elementor gallery widgets.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Transport_Gallery_Integrity_V1',false)){
final class MAD4B_Transport_Gallery_Integrity_V1 {
 const CONTRACT='mad4b.transport-gallery-integrity.v1';
 public static function linked_ids(int $tour):array {
  if(get_post_type($tour)!=='tours-and-activities')return [];
  $out=[];
  foreach(['vehicles_transport_services','train_transport_services','air_transport_services'] as $field){
   $values=get_post_meta($tour,$field,true);
   if(is_string($values))$values=maybe_unserialize($values);
   if(is_string($values))$values=explode(',',$values);
   if(!is_array($values))continue;
   foreach(array_slice($values,0,100) as $v){
    if(!is_scalar($v)||!ctype_digit(trim((string)$v)))continue;
    $id=absint($v);if($id&&get_post_type($id)==='transportations')$out[$id]=$id;
   }
  }
  return array_values($out);
 }
 public static function audit(int $tour):array {
  $out=['contract'=>self::CONTRACT,'tour'=>$tour,'read_only'=>true,'gallery_is_per_transport'=>true,'media_alerts'=>[],'posts'=>[],'summary'=>['unique_transports'=>0,'media_alerts'=>0,'missing_gallery'=>0,'cross_mode_gallery_reuse'=>0,'quarantined_post_count'=>0]];
  $ids=self::linked_ids($tour);$hashModes=[];
  foreach($ids as $id){
   $raw=trim((string)get_post_meta($id,'trans_gellery',true));
   $urls=array_values(array_filter(array_map('trim',explode(',',$raw))));
   $mode=(int)get_post_meta($id,'trans_mode',true);
   $taxonomy=wp_get_object_terms($id,'transportation-types',['fields'=>'all']);
   $root=[];if(!is_wp_error($taxonomy))foreach((array)$taxonomy as $term)if($term instanceof WP_Term&&$term->parent===0)$root[]=$term->term_id;
   $sha=$raw!==''?hash('sha256',implode(',', $urls)):null;
   if($sha)$hashModes[$sha][$mode][]=$id;
   $review=get_post_meta($id,'_mad4b_transport_media_review_v1',true);if(!is_array($review))$review=[];
   $out['posts'][$id]=['id'=>$id,'title'=>get_the_title($id),'status'=>get_post_status($id),'mode'=>$mode,'terms'=>$root,
    'gallery_count'=>count($urls),'gallery_sha256'=>$sha,'review'=>$review,'alerts'=>[]];
  }
  foreach($out['posts'] as $id=>&$row){
   $alerts=[];
   if($row['mode']<=0||!in_array($row['mode'],$row['terms'],true))$alerts[]='transport_mode_taxonomy_mismatch';
   if($row['gallery_count']===0)$alerts[]='transport_gallery_missing';
   elseif(count($hashModes[$row['gallery_sha256']]??[])>1)$alerts[]='transport_gallery_reused_across_modes';
   if(!empty($row['review']['codes'])&&is_array($row['review']['codes'])){
    foreach($row['review']['codes'] as $code)if(is_string($code)&&preg_match('/^[a-z][a-z0-9_]{2,90}$/',$code))$alerts[]=$code;
    $out['summary']['quarantined_post_count']++;
   }
   $row['alerts']=array_values(array_unique($alerts));
   foreach($row['alerts'] as $code){
    $out['media_alerts'][]=['id'=>$id,'code'=>$code,'mode'=>$row['mode'],'action'=>'review_transport_specific_media'];
    if($code==='transport_gallery_missing')$out['summary']['missing_gallery']++;
    if($code==='transport_gallery_reused_across_modes')$out['summary']['cross_mode_gallery_reuse']++;
   }
  }unset($row);
  $out['summary']['unique_transports']=count($ids);$out['summary']['media_alerts']=count($out['media_alerts']);
  return $out;
 }
 public static function cli($args,$assoc):void {
  $id=absint($args[0]??0);if(get_post_type($id)!=='tours-and-activities')WP_CLI::error('Provide a valid Tour ID');
  WP_CLI::line(wp_json_encode(self::audit($id),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));
 }
}}
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b transport-gallery audit',[MAD4B_Transport_Gallery_Integrity_V1::class,'cli']);
