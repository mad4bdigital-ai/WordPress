<?php
/** Synthetic taxonomy and fault lanes, isolated fixture only. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
add_action('init',static function(){
 if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['post'],['public'=>true,'hierarchical'=>true]);
},1);
if(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)!=='/p1-native-term-policy/')return;
require_once ABSPATH.'observer/company-top-cities-eligibility.php';
$mode=$_SERVER['HTTP_X_MAD4B_ISOLATED_TERM_POLICY']??'normal';
if(!in_array($mode,['normal','outside','provider','loop'],true)||!is_readable(ABSPATH.'term-policy-ids.json'))return;
$seed=json_decode(file_get_contents(ABSPATH.'term-policy-ids.json'),true);
if($mode==='outside')add_filter('get_terms',static function($items,$tax,$args,$q)use($seed){
 if(($q->query_vars['_mad4b_home_featured_role']??null)==='states_cities'&&is_array($items)&&count($items)===2)$items[1]=get_term($seed['terms']['disabled'],'destinations');
 return $items;
},1600,4);
if($mode==='provider')add_filter('jet-engine/query-builder/query/items',static function($items,$q)use($seed){
 if((int)($q->id??0)===$seed['query']&&is_array($items)&&count($items)===2)return array_reverse($items);
 return $items;
},1600,2);
if($mode==='loop')add_filter('jet-engine/listing/query/items',static function($items,$settings,$render)use($seed){
 if((int)($render->listing_query_id??0)===$seed['query']&&is_array($items)&&count($items)===2)return array_reverse($items);
 return $items;
},10000,3);
