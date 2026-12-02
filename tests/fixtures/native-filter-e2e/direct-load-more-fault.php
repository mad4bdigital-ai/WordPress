<?php
/** Fixture-only substitution in the second direct native page. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_filter('jet-engine/query-builder/query/items',static function($items,$query){
 if(is_user_logged_in()||($_GET['fixture_direct_fault']??null)!=='1'||
    ($_POST['action']??null)!=='jet_engine_ajax'||($_POST['handler']??null)!=='listing_load_more'||
    !is_readable(ABSPATH.'direct-ids.json'))return $items;
 $seed=json_decode(file_get_contents(ABSPATH.'direct-ids.json'),true);
 if((int)($query->id??0)!==$seed['query']||($_POST['page_settings']['queried_id']??null)!==($seed['direct_page'].'|WP_Post')||
    (int)$query->get_current_items_page()!==2||!is_array($items)||count($items)!==2)return $items;
 $wrong=get_post($seed['direct_page']);
 if($wrong instanceof WP_Post)$items[0]=$wrong;
 return $items;
},10000,2);
