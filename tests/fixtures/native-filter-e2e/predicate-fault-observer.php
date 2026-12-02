<?php
/** Isolated synthetic AJAX fault; never install on a live site. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_filter('jet-engine/query-builder/query/items',static function($items,$query){
 $fault=$_GET['fixture_predicate_fault']??null;
 if(!wp_doing_ajax()||is_user_logged_in()||($_POST['action']??null)!=='jet_smart_filters'||
    ($_POST['provider']??null)!=='jet-engine/p1-primary'||!in_array($fault,['taxonomy','meta','taxonomy_append'],true)||
    !is_readable(ABSPATH.'composite-ids.json'))return $items;
 $seed=json_decode(file_get_contents(ABSPATH.'composite-ids.json'),true);
 if((int)($query->id??0)!==$seed['primary_query']||!is_array($items)||count($items)!==($fault==='taxonomy_append'?1:2))return $items;
 if($fault==='taxonomy_append'&&(int)($_POST['paged']??0)!==2)return $items;
 $wrong=get_post($seed['posts'][in_array($fault,['taxonomy','taxonomy_append'],true)?3:0]);
 if(!$wrong instanceof WP_Post)return $items;
 // Supply the same native cache evidence as an ordinary returned post.
 update_object_term_cache([$wrong->ID],$wrong->post_type);
 update_meta_cache('post',[$wrong->ID]);
 $items[0]=$wrong;
 return $items;
},10000,2);
