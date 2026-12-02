<?php
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];
function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$cb;}
function add_filter($hook,$cb,$priority=10,$args=1){add_action($hook,$cb,$priority,$args);}
function did_action($hook){return (int)($GLOBALS['case']==='late'&&$hook==='admin_init');}
function check($ok,$reason){if(!$ok)throw new RuntimeException($reason);}
if($case==='existing')require $root.'/modules/compat/tour-content-layout-control.php';
require $root.'/modules/presentation/native-tour-layout-loader.php';
MAD4B_Native_Tour_Layout_Loader_V1::boot();
$expected=['native'=>'loaded','existing'=>'existing_owner','late'=>'registration_already_completed','missing'=>'file_missing'][$case];
check(MAD4B_Native_Tour_Layout_Loader_V1::status()===$expected,'unexpected owner status');
if(in_array($case,['native','existing'],true)){
    check(class_exists('MAD4B_Tour_Layout_Control_V1',false),'layout controller missing');
    check(method_exists('MAD4B_Tour_Layout_Control_V1','photo_slots'),'photo slots missing');
    check(method_exists('MAD4B_Tour_Layout_Control_V1','order_for'),'section ordering missing');
    check(count($GLOBALS['hooks']['admin_post_mad4b_tour_layout_global']??[])===1,'one admin owner');
    check(count($GLOBALS['hooks']['elementor/frontend/builder_content_data']??[])===1,'one frontend owner');
    MAD4B_Native_Tour_Layout_Loader_V1::boot();
    check(MAD4B_Native_Tour_Layout_Loader_V1::status()==='existing_owner','idempotent owner');
    check(count($GLOBALS['hooks']['admin_post_mad4b_tour_layout_global'])===1,'duplicate admin owner');
}else check(empty($GLOBALS['hooks']),'unexpected registration');
check(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'),'commerce mode changed');
echo "PASS $case\n";
