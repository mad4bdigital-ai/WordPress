<?php
/** Test-only mutation of a synthetic query result, never install on a live site. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_filter('jet-engine/query-builder/query/items',static function($items,$query){
 if(is_admin()||is_user_logged_in()||($_GET['fixture_selector_fault']??null)!=='1'||!is_readable(ABSPATH.'commerce-query-ids.json'))return $items;
 $seed=json_decode(file_get_contents(ABSPATH.'commerce-query-ids.json'),true);
 if((int)($query->id??0)!==$seed['query']||get_queried_object_id()!==$seed['query_pages']['en']||!is_array($items)||count($items)!==1)return $items;
 $wrong=get_post($seed['query_pages']['en']);
 return $wrong instanceof WP_Post?[$wrong]:$items;
},10000,2);
