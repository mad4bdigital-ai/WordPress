<?php
define('ABSPATH',__DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED',($argv[1]??'')==='commerce');
class WP_Post {
 public function __construct(public int $ID,public string $post_type='tours-and-activities'){}
}
class WP_Query {
 public bool $is_singular=true;
 public int $queried_object_id=0;
 public $queried_object=null,$post=null;
}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$root=dirname(__DIR__).'/wp-content/plugins/';
if(MAD4B_COMMERCE_RUNTIME_ENABLED)
 require $root.'mad4b-commerce/legacy-mu-tree/shared-product-core/contracts/primary-tour-query-context-v1.php';
require $root.'mad4b-experience/src/presentation/modules/tour-navigation/mad4b-safe-tour-context.php';
$tour=new WP_Post(42);$other=new WP_Post(99,'page');$item=new WP_Post(88);
$posts=[42=>$tour,99=>$other,88=>$item];
$main=new WP_Query();$main->queried_object=$tour;$main->queried_object_id=42;$main->post=$tour;
$nested=new WP_Query();$row=(object)['station_id'=>7];$nested->queried_object=$row;$nested->queried_object_id=88;$nested->post=$item;
$GLOBALS['wp_the_query']=$main;$GLOBALS['wp_query']=$nested;
check(mad4b_main_tour_post_v1()===$tour&&mad4b_is_main_tour_singular(),'primary tour survives nested item query');
$main->queried_object=$row;
check(mad4b_main_tour_post_v1()===$tour,'main repeater override resolves original identity');
check($nested->queried_object===$row&&!property_exists($row,'post_type'),'repeater object unchanged');
$main->post=$item;
check(mad4b_main_tour_post_v1()===$tour,'mismatched current post never replaces queried ID');
$main->queried_object_id=0;
check(mad4b_main_tour_post_v1()===null&&!mad4b_is_main_tour_singular(),'missing original identity fails closed');
$main->queried_object=$other;$main->queried_object_id=99;
check(!mad4b_is_main_tour_singular(),'page rejected even with tour listing item');
$main->queried_object=$tour;$main->queried_object_id=42;$main->is_singular=false;
check(!mad4b_is_main_tour_singular(),'archive never becomes tour due to listing');
unset($GLOBALS['wp_the_query']);
check(!mad4b_is_main_tour_singular(),'missing main query does not adopt item');
