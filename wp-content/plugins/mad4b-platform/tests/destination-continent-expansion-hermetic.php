<?php
define('ABSPATH', __DIR__);
$GLOBALS['calls'] = [];
$GLOBALS['archive'] = true;
$GLOBALS['legacy'] = true;
function add_action($hook,$cb,$priority){$GLOBALS['hook']=[$hook,$cb,$priority];}
function is_admin(){return false;}
function is_post_type_archive($pt){return $GLOBALS['archive'] && $pt==='tours-and-activities';}
function taxonomy_exists($tax){return $tax==='destinations';}
function jet_smart_filters(){}
function get_terms($args){$GLOBALS['query']=$args;return ['12','34',12,0];}
function is_wp_error($v){return false;}
function absint($v){return abs((int)$v);}
function wp_json_encode($v){return json_encode($v);}
function wp_script_is($h,$s){return $h==='jet-smart-filters'&&$s==='registered';}
function wp_dequeue_script($h){$GLOBALS['calls'][]=['dequeue',$h];}
function wp_deregister_script($h){$GLOBALS['calls'][]=['deregister',$h];}
function plugins_url($p,$owner){return 'https://fixture.invalid/'.basename(dirname($owner)).'/'.$p;}
function wp_enqueue_script(...$a){$GLOBALS['calls'][]=['enqueue',...$a];}
function wp_add_inline_script(...$a){$GLOBALS['calls'][]=['inline',...$a];}
function check($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__);
require $root.'/modules/presentation/destination-continent-expansion.php';
check($GLOBALS['hook']===['wp_enqueue_scripts','mad4b_destination_continent_expansion_enqueue',1000],'single late native owner');
$GLOBALS['archive']=false;mad4b_destination_continent_expansion_enqueue();
check(!$GLOBALS['calls'],'non-archive unchanged');
$GLOBALS['archive']=true;mad4b_destination_continent_expansion_enqueue();
$q=$GLOBALS['query'];$c=$GLOBALS['calls'];
check($q['taxonomy']==='destinations'&&$q['parent']===0&&$q['meta_query'][0]['key']==='destination_type'&&$q['meta_query'][0]['value']==='continent','typed root discovery');
check(count($c)===4&&$c[0][0]==='dequeue'&&$c[1][0]==='deregister'&&$c[0][1]===$c[2][1]&&$c[1][1]===$c[2][1],'legacy handle replaced');
check($c[2][3]===['jet-smart-filters']&&$c[2][4]===hash_file('sha256',$root.'/legacy-mu-tree/assets/mad4b-destination-first-root-expanded.js'),'native dependency and content digest');
check($c[3][2]==='window.mad4bDestinationExpansion = {"continentIds":[12,34]};'&&$c[3][3]==='before','deduplicated local continent IDs');
