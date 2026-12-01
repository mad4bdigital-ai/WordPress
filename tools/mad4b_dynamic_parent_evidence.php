<?php
/** Read-only evidence for missing post parents; no fixed CPT/metadata key mapping. */
if (!defined('ABSPATH')) { fwrite(STDERR,"WordPress bootstrap required\n"); exit(2); }
if (empty($args[0]) || !is_readable($args[0])) { fwrite(STDERR,"Pass validation JSON\n"); exit(2); }
$input=json_decode(file_get_contents($args[0]),true);
if (!is_array($input) || !isset($input['results'])) { fwrite(STDERR,"Invalid validation JSON\n"); exit(2); }
global $wpdb;
$summary=array();$examples=array();$rows=0;
foreach ($input['results'] as $item) {
 if (($item['status']??'')!=='NOT_FOUND_IN_DATABASE' || ($item['finding']['kind']??'')!=='missing_post_parent') continue;
 $f=$item['finding'];$id=(int)$f['post_id'];$parent=(int)$f['parent'];
 $post=$wpdb->get_row($wpdb->prepare("SELECT ID,post_type,post_parent,post_status FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
 if (!$post || (int)$post['post_parent']!==$parent) { $state='CHANGED_SINCE_SNAPSHOT'; }
 else {
  $metadata=$wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d",$id),ARRAY_A);
  $meta=array();foreach ($metadata as $m) $meta[$m['meta_key']][]=$m['meta_value'];
  $menu=is_nav_menu_item($id);
  $file=isset($meta['_wp_attached_file']);
  $menu_object=isset($meta['_menu_item_object_id']);
  $state=$menu?'MENU_ITEM_ORPHAN_PARENT':($file?'MEDIA_ORPHAN_PARENT':($menu_object?'MENU_LIKE_ORPHAN_PARENT':'UNCLASSIFIED_ORPHAN_PARENT'));
 }
 $summary[$state]=($summary[$state]??0)+1;$rows++;
 if (count($examples[$state]??array())<5) $examples[$state][]=array('post_id'=>$id,'post_type'=>$post['post_type']??null,'missing_parent'=>$parent);
}
echo wp_json_encode(array('contract'=>'mad4b.dynamic-parent-evidence.v1','mutation_performed'=>false,'verified_rows'=>$rows,'states'=>$summary,'examples'=>$examples),JSON_UNESCAPED_UNICODE);
