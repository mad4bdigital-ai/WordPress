<?php
/** Synthetic page transformations, restricted to the isolated fixture. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_filter('jet-engine/query-builder/query/items',static function($items,$query){
 $fault=$_GET['fixture_page_delta']??null;
 if(is_admin()||is_user_logged_in()||!in_array($fault,['missing','replacement','reorder'],true)||!is_readable(ABSPATH.'seed-ids.json'))return $items;
 $seed=json_decode(file_get_contents(ABSPATH.'seed-ids.json'),true);
 if((int)($query->id??0)!==$seed['query']||get_queried_object_id()!==$seed['page']||!is_array($items)||count($items)!==2)return $items;
 if($fault==='missing')return array_slice($items,0,1);
 if($fault==='reorder')return array_reverse($items);
 $wrong=get_post($seed['posts'][2]);
 if($wrong instanceof WP_Post)$items[1]=$wrong;
 return $items;
},10000,2);
// Change only the final loop, after the provider result receipt was captured.
add_filter('jet-engine/listing/query/items',static function($items,$settings,$render){
 if(is_admin()||is_user_logged_in()||($_GET['fixture_page_delta']??null)!=='loop'||!is_readable(ABSPATH.'seed-ids.json'))return $items;
 $seed=json_decode(file_get_contents(ABSPATH.'seed-ids.json'),true);
 if(get_queried_object_id()!==$seed['page']||(int)($render->listing_query_id??0)!==$seed['query']||!is_array($items)||count($items)!==2)return $items;
 return array_reverse($items);
},10000,3);
