<?php
define('ABSPATH',__DIR__.'/');
function absint($v){return abs((int)$v);}
function get_post_status($id){return $id===99?'draft':'publish';}
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
$tree=[
 ['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>7,'lazy_load'=>'yes']],
 ['elType'=>'container','elements'=>[
  ['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>99,'custom_query'=>'yes','custom_query_id'=>4]],
  ['widgetType'=>'jet-listing-grid','settings'=>['custom_query'=>'yes']],
  ['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>7,'custom_query'=>'no','custom_query_id'=>8,'pagination'=>'yes']],
  ['widgetType'=>'jet-blog-smart-listing'],
  ['widgetType'=>'template','settings'=>['template_id'=>21]],
 ]],
];
$c=[];MAD4B_SCP_Adaptive_Presentation_Discovery::listing_inventory($tree,$c);
$expected=['jet_listing_grid'=>4,'ordinary_query'=>2,'explicit_lazy'=>1,'custom_query'=>1,'listing_not_published_or_missing'=>1,'custom_query_missing_id'=>1,'missing_listing_id'=>1,'interactive_or_archive_grid'=>1,'other_listing_provider'=>1,'template_reference'=>1];
ksort($c);ksort($expected);
if($c!==$expected)throw new RuntimeException(json_encode($c));
echo "PASS ordinary, explicit, custom, unresolved, interactive, nested and other provider inventory\n";
