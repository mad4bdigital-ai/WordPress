<?php
/** Only the isolated native relation fixture; preserve result count/type. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_filter('jet-engine/query-builder/query/items',static function($items,$query){
 if(is_admin()||is_user_logged_in()||($_GET['fixture_relation_fault']??null)!=='1'||!is_readable(ABSPATH.'relation-ids.json')||!is_readable(ABSPATH.'seed-ids.json'))return $items;
 $manifest=json_decode(file_get_contents(ABSPATH.'relation-ids.json'),true);
 $seed=json_decode(file_get_contents(ABSPATH.'seed-ids.json'),true);
 if((int)($query->id??0)!==$manifest['query']||get_queried_object_id()!==$manifest['pages']['related']||!is_array($items)||count($items)!==2)return $items;
 $wrong=get_post($seed['posts'][2]);
 if($wrong instanceof WP_Post)$items[0]=$wrong;
 return $items;
},10000,2);
