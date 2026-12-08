<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
$root=dirname(__DIR__).'/src/presentation/modules/';
require $root.'141-mad4b-tour-rate-view-inheritance.php';
require $root.'373-mad4b-trust-support-dynamic.php';
$page=(object)['slug'=>'look-and-feel'];
$seed=[['name'=>'mad4b_tour_inquiry_cta','title'=>'Local'],['name'=>'mad4b_brand_template_tab'],['name'=>'mad4b_rate_view_default_v1','title'=>'Local rate']];
foreach (['MAD4B_Trust_Support_Dynamic'=>'option_fields','MAD4B_Tour_Rate_View_Inheritance_V1'=>'look_fields'] as $class=>$method) {
    $first=$class::$method($seed,$page);
    $second=$class::$method($first,$page);
    $names=array_column($first,'name');
    if ($first!==$second || count(array_unique($names))!==count($names) || !in_array('mad4b_tour_inquiry_cta',$names,true) || !in_array($seed[2],$first,true)) throw new RuntimeException($class.' regression');
    echo $class." PASS\n";
}
