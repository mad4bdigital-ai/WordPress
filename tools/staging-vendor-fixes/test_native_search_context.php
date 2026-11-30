<?php
// Test the first-party hook against the existing callback contract without WordPress.
define('ABSPATH', __DIR__);
$GLOBALS['hooks']=[];
function add_filter($hook,$callback,$priority=10,$accepted=1){$GLOBALS['hooks'][$hook][$priority]=$callback;}
function jet_search_ajax_handlers(){return new class {function get_custom_search_query_param(){return 'custom_query';}};}
function wp_unslash($s){return stripslashes($s);}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
require $argv[1];
$cb=$GLOBALS['hooks']['jet-smart-filters/filters/localized-data'][20]??null;
check(is_callable($cb),'native hook registered');
$_GET=['custom_query'=>'Cairo','jet_ajax_search_categories'=>'0','jet_ajax_search_settings'=>'{"source":"tours"}','access_token'=>'private','unrelated'=>'x'];
$r=$cb([]);
check($r['extra_props']['custom_query']==='Cairo'&&$r['extra_props']['jet_ajax_search_categories']==='0','search and zero category preserved');
check(!isset($r['extra_props']['access_token'],$r['extra_props']['unrelated'])&&count($r['extra_props'])===3,'only allowed fields');
check($cb($r)===$r,'idempotent with existing vendor repair');
check($cb(['extra_props'=>['custom_query'=>'explicit']])['extra_props']['custom_query']==='explicit','explicit values preserved');
$_GET=['custom_query'=>['x']];
check($cb(['other'=>1])===['other'=>1],'array rejected');
$_GET=['custom_query'=>str_repeat('a',8193)];
check($cb(['other'=>1])===['other'=>1],'oversized input rejected');
check($cb('invalid')==='invalid','non-array data preserved');
