<?php
namespace Elementor { class Widget_Base {} }
namespace {
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',dirname(__DIR__).'/wp-content');
define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
define('WPMU_PLUGIN_DIR',WP_CONTENT_DIR.'/mu-plugins');
$GLOBALS['actions']=[];$GLOBALS['styles']=[];$GLOBALS['scripts']=[];$GLOBALS['dequeues']=[];$GLOBALS['enqueued']=false;
function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['actions'][$hook][]=$cb;}
function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['filters'][$hook][]=$cb;}
function add_shortcode($name,$cb){$GLOBALS['shortcodes'][$name]=$cb;}
function content_url($path){return 'https://example.invalid/wp-content/'.ltrim($path,'/');}
function wp_register_style($h,$u,$d,$v){$GLOBALS['styles'][$h]=$u;}
function wp_register_script($h,$u,$d,$v,$f){$GLOBALS['scripts'][$h]=$u;}
function wp_script_is($h,$s){return $GLOBALS['enqueued'];}
function wp_dequeue_script($h){$GLOBALS['dequeues'][]=$h;}
function is_singular($type=null){return true;}
function is_preview(){return false;}
function wp_enqueue_style($h){}
function wp_enqueue_script($h){}
class WP_Post {public $post_type='tours-and-activities';public $ID=42;}
class WP_Query {public $is_singular=true,$queried_object_id=42,$queried_object,$post;}
$GLOBALS['wp_the_query']=new WP_Query();
$GLOBALS['wp_the_query']->queried_object=new WP_Post();
$GLOBALS['wp_the_query']->post=$GLOBALS['wp_the_query']->queried_object;
function get_queried_object(){return new WP_Post();}
function check($ok,$name){if(!$ok)throw new \RuntimeException($name);echo "PASS $name\n";}
require WPMU_PLUGIN_DIR.'/mad4b-safe-tour-context.php';
require WPMU_PLUGIN_DIR.'/mad4b-tour-contents-widget.php';
require WP_CONTENT_DIR.'/plugins/mad4b-platform/modules/content/mad4b-destination-contents-widget.php';
require WPMU_PLUGIN_DIR.'/mad4b-itinerary-route-navigator-v1.php';
$m=new class {public array $names=[];function register($w){$this->names[]=$w->get_name();}};
foreach($GLOBALS['actions']['elementor/widgets/register'] as $cb)$cb($m);
sort($m->names);
check($m->names===['mad4b-destination-contents','mad4b-itinerary-route','mad4b-tour-contents'],'three original widgets registered');
check(mad4b_is_main_tour_singular(),'original safe tour context');
check(mad4b_native_navigation_asset_v1('missing.css')===null,'missing asset unresolved');
check(mad4b_native_navigation_asset_v1('../missing.css')===null,'invalid asset name rejected');
foreach($GLOBALS['actions']['wp_enqueue_scripts'] as $cb)$cb();
foreach(['mad4b-destination-contents-native','mad4b-tour-toc-native','mad4b-itinerary-route'] as $h){
 $prefix=$h==='mad4b-destination-contents-native'?'/mad4b-platform/legacy-mu-tree/assets/':'/mad4b-experience/src/presentation/modules/tour-navigation/assets/';
 check(isset($GLOBALS['styles'][$h],$GLOBALS['scripts'][$h])&&str_contains($GLOBALS['styles'][$h],$prefix)&&str_contains($GLOBALS['scripts'][$h],$prefix),$h.' canonical assets');
}
check($GLOBALS['dequeues']===[],'legacy fallback remains until native script enqueued');
$GLOBALS['enqueued']=true;MAD4B_Tour_Contents_Widget_Loader::suppress_legacy();
check($GLOBALS['dequeues']===['mad4b-mobile-tour-toc'],'native replacement suppresses legacy only when enqueued');
$n=count($GLOBALS['actions']['elementor/widgets/register']);
MAD4B_Itinerary_Route_Navigator_V1::init();
check(count($GLOBALS['actions']['elementor/widgets/register'])===$n,'navigator init idempotent');
}
