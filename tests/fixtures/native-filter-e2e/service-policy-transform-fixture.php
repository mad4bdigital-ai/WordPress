<?php
/** Isolated test only: exercise the native POST-query policy independently
 * of its normal earlier WP_Query restriction. Do not deploy this fixture. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
$mode=$_GET['fixture_policy_transform']??($_SERVER['HTTP_X_MAD4B_ISOLATED_POLICY_FIXTURE']??null);
if(!in_array($mode,['clean','fault-before','fault-after','native-scope','native-scope-fault'],true)||!is_readable(ABSPATH.'service-ids.json')||
    parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)!=='/p1-service-eligibility/')return;
$seed=json_decode(file_get_contents(ABSPATH.'service-ids.json'),true);
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require_once ABSPATH.'observer/098-service-visibility-elementor.php';
if(in_array($mode,['native-scope','native-scope-fault'],true)){
    add_filter('jet-engine/query-builder/query/items',static function($items,$q)use($mode,$seed){
        if($mode==='native-scope-fault'&&(int)($q->id??0)===$seed['query']&&is_array($items)&&count($items)===1)
            return [get_post($seed['posts']['transportations'])];
        return $items;
    },1501,2);
    return;
}

add_action('pre_get_posts',static function($q)use($seed){
    $ids=array_map('intval',(array)$q->get('post__in'));
    $expected=array_values($seed['posts']);sort($ids);sort($expected);
    if(!$q->is_main_query()&&$ids===$expected)$q->set('post_type',array_keys($seed['posts']));
},102);
add_filter('jet-engine/query-builder/query/items',static function($items,$q)use($mode,$seed){
    if($mode==='fault-before'&&(int)($q->id??0)===$seed['query']&&is_array($items))return array_reverse($items);
    return $items;
},1499,2);
add_filter('jet-engine/query-builder/query/items',static function($items,$q)use($mode,$seed){
    if($mode==='fault-after'&&(int)($q->id??0)===$seed['query']&&is_array($items)){
        $p=get_post($seed['posts']['transportations']);if($p instanceof WP_Post)$items[]=$p;
    }
    return $items;
},1501,2);
