<?php
define('ABSPATH',__DIR__);
class MAD4B_Presentation_Experience{static function enabled($key){return $key!=='mobile-scroll-action'||($GLOBALS['dock_enabled']??true);}static function asset_path($name){return ($GLOBALS['asset_base']??dirname(__DIR__).'/src/presentation/assets/').$name;}}
function add_filter($hook,$cb,$priority,$argc){$GLOBALS['filter']=$cb;}
function add_action(...$args){} function wp_add_inline_script(...$args){}
function is_preview(){return false;} function is_admin(){return false;}function is_post_type_archive($type){return $type==='tours-and-activities';}
function wp_is_mobile(){return $GLOBALS['mobile']??true;}
require dirname(__DIR__).'/src/presentation/modules/363-mad4b-archive-single-mobile-dock.php';
function node($id,$classes='',$children=[]){return ['id'=>$id,'settings'=>['css_classes'=>$classes,'sticky'=>'top','custom'=>'preserved'],'elements'=>$children];}
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$nodes=[node('randomA','mad4b-archive-dock',[node('randomB','mad4b-archive-dock-inner'),node('randomC','unrelated')]),node('650c69','unrelated'),node('randomD','mad4b-archive-dock-inner')];
$cb=$GLOBALS['filter'];
ck($cb($nodes,1234)===$nodes,'missing replacement module preserves native sticky');
require dirname(__DIR__).'/src/presentation/modules/344-mad4b-mobile-scroll-action.php';
ck($cb($nodes,1234)===$nodes,'missing native breakpoint owner preserves sticky');
if (!class_exists('MAD4B_SCP_Browser_Context_Coverage',false)) {class MAD4B_SCP_Browser_Context_Coverage {static function native_responsive_limits(){return ($GLOBALS['limits_available']??true)?['mobile_max'=>810,'tablet_max'=>1260]:null;}}}
$GLOBALS['limits_available']=false;ck($cb($nodes,1234)===$nodes,'invalid responsive configuration preserves sticky');
$GLOBALS['limits_available']=true;$GLOBALS['dock_enabled']=false;ck($cb($nodes,1234)===$nodes,'disabled dock replacement preserves sticky');
$GLOBALS['dock_enabled']=true;$GLOBALS['asset_base']=__DIR__.'/nonexistent/';ck($cb($nodes,1234)===$nodes,'missing replacement assets preserve sticky');unset($GLOBALS['asset_base']);
$result=$cb($nodes,1234);
ck(!isset($result[0]['settings']['sticky'])&&!isset($result[0]['elements'][0]['settings']['sticky']),'semantic dock and marked nested owner');
ck($result[0]['elements'][1]===$nodes[0]['elements'][1]&&$result[1]===$nodes[1]&&$result[2]===$nodes[2],'unrelated and legacy siblings untouched');
ck($result[0]['settings']['custom']==='preserved','other native settings untouched');
$ambiguous=[$nodes[0],node('randomE','mad4b-archive-dock')];
ck($cb($ambiguous,1234)===$ambiguous,'ambiguous semantic binding unchanged');
$GLOBALS['mobile']=false;ck($cb($nodes,1234)===$nodes,'desktop untouched');
$GLOBALS['mobile']=true;$legacy=[node('650c69')];
ck(isset($cb($legacy,1234)[0]['settings']['sticky']),'unclassified legacy element preserves original sticky');
