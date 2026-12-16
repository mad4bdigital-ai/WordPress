<?php
namespace Elementor { class Widget_Base {} }
namespace {
define('ABSPATH',__DIR__);
define('WP_CONTENT_DIR',dirname(__DIR__).'/wp-content');
define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
define('WPMU_PLUGIN_DIR',WP_CONTENT_DIR.'/absent-mu-fixture');
$root=WP_CONTENT_DIR.'/plugins/mad4b-platform';
$case=$argv[1]??'native';
$owner=WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-navigation';
function do_action($h,...$args){$GLOBALS['events'][]=$h;}
$GLOBALS['actions']=[];$GLOBALS['styles']=[];$GLOBALS['scripts']=[];$GLOBALS['shortcodes']=[];
function add_action($h,$cb,$priority=10,$args=1){$GLOBALS['actions'][$h][]=$cb;}
function add_filter($h,$cb,$priority=10,$args=1){$GLOBALS['filters'][$h][]=$cb;}
function add_shortcode($name,$cb){$GLOBALS['shortcodes'][$name]=$cb;}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='elementor/widgets/register');}
function content_url($path){return 'https://example.invalid/wp-content/'.ltrim($path,'/');}
function wp_register_style($h,$u,$d,$v){$GLOBALS['styles'][$h]=$u;}
function wp_register_script($h,$u,$d,$v,$f){$GLOBALS['scripts'][$h]=$u;}
function wp_script_is($h,$s){return false;}
function is_singular($type=null){return true;}
function is_preview(){return false;}
function wp_enqueue_style($h){}
function wp_enqueue_script($h){}
function get_post_type($id){return 'tours-and-activities';}
function get_post_status($id){return 'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['rate_status']??'1';}
function get_option($key,$default=null){return $GLOBALS['pricing_flag']??$default;}
function shared_product_eligible_tour_rate_ids($id){return $GLOBALS['rates']??[];}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function get_queried_object_id(){return 42;}
class WP_Term {public function __construct(public int $term_id){}}
function wp_get_nav_menu_object($id){return new WP_Term((int)$id);}
function get_term_by($field,$slug,$taxonomy){return new WP_Term(10);}
function apply_filters($hook,$value,...$args){return $hook==='wpml_object_id' && $value===11?10:$value;}
class MAD4B_Home_Reviews_Native_Visibility_V1 {public static function has_eligible_content(){return $GLOBALS['reviews']??false;}}
class WP_Post {public $post_type='tours-and-activities';public $ID=42;}
class WP_Query {public $is_singular=true,$queried_object_id=42,$queried_object,$post;}
$GLOBALS['wp_the_query']=new WP_Query();
$GLOBALS['wp_the_query']->queried_object=new WP_Post();
$GLOBALS['wp_the_query']->post=$GLOBALS['wp_the_query']->queried_object;
function get_queried_object(){return new WP_Post();}
function check($ok,$name){if(!$ok)throw new \RuntimeException($name);}
if($case==='partial'){function mad4b_is_main_tour_singular():bool{return true;}}
if($case==='legacy-context'){
    function mad4b_is_main_tour_singular():bool{return true;}
    function mad4b_native_asset_v1(string $name):?array{
        $dir=WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-navigation/assets/';
        return is_file($dir.$name)?['path'=>$dir.$name,'url'=>content_url('plugins/mad4b-experience/src/presentation/modules/tour-navigation/assets/'.$name)]:null;
    }
    function mad4b_native_navigation_asset_v1(string $name):?array{return mad4b_native_asset_v1($name);}
}

if($case==='mu-first'){
    require WP_CONTENT_DIR.'/mu-plugins/mad4b-safe-tour-context.php';
}
if($case==='existing'){
    foreach(['mad4b-safe-tour-context.php','mad4b-itinerary-route-navigator-v1.php','mad4b-tour-contents-widget.php'] as $f)
        require $root.'/modules/presentation/tour-navigation/'.$f;
}
require $case==='standalone'?$owner.'/class-mad4b-native-tour-navigation-loader.php':$root.'/includes/class-mad4b-native-tour-navigation-loader.php';
MAD4B_Native_Tour_Navigation_Loader_V1::boot();
$s=MAD4B_Native_Tour_Navigation_Loader_V1::status();
if($case==='partial'){
    check($s===['context'=>'partial_existing_owner','itinerary'=>'dependency_missing','contents'=>'dependency_missing'],'partial owner');
    check(empty($GLOBALS['actions']),'partial owner hooks');
}elseif($case==='late'){
    check($s===['context'=>'loaded','itinerary'=>'registration_already_completed','contents'=>'registration_already_completed'],'late boot');
    check(empty($GLOBALS['actions']),'late registration');
}else{
    $state=$case==='existing'?'existing_owner':'loaded';
    $contextState=in_array($case,['mu-first','legacy-context'],true)?'existing_owner':$state;
    check($s===['context'=>$contextState,'itinerary'=>$state,'contents'=>$state],'owner status '.json_encode($s));
    if(in_array($case,['mu-first','native-first'],true)){
        $before=(new ReflectionFunction('mad4b_is_main_tour_singular'))->getFileName();
        if($case==='native-first')require WP_CONTENT_DIR.'/mu-plugins/mad4b-safe-tour-context.php';
        else require $root.'/modules/presentation/tour-navigation/mad4b-safe-tour-context.php';
        $expected=$owner.'/mad4b-safe-tour-context.php';
        foreach(['mad4b_is_main_tour_singular','mad4b_native_asset_v1','mad4b_native_navigation_asset_v1'] as $symbol){
            check((new ReflectionFunction($symbol))->getFileName()===$expected,'preserve actual provider '.$symbol);
        }
        check($before===$expected,'provider before compatibility load');
    }
    check((new ReflectionClass('MAD4B_Native_Tour_Navigation_Loader_V1'))->getFileName()===$owner.'/class-mad4b-native-tour-navigation-loader.php','canonical loader');
    check((new ReflectionClass('MAD4B_Itinerary_Route_Navigator_V1'))->getFileName()===$owner.'/mad4b-itinerary-route-navigator-v1.php','canonical navigator');
    check(count($GLOBALS['actions']['elementor/widgets/register']??[])===2,'two widget hooks');
    MAD4B_Native_Tour_Navigation_Loader_V1::boot();
    check(count($GLOBALS['actions']['elementor/widgets/register'])===2,'idempotent widget hooks');
    check(count($GLOBALS['filters']['wp_nav_menu_objects']??[])===1,'idempotent section menu filter');
    check(MAD4B_Native_Tour_Navigation_Loader_V1::status()===['context'=>'existing_owner','itinerary'=>'existing_owner','contents'=>'existing_owner'],'idempotent owner status');
    $m=new class{public array $names=[];function register($w){$this->names[]=$w->get_name();}};
    foreach($GLOBALS['actions']['elementor/widgets/register'] as $cb)$cb($m);
    sort($m->names);
    check($m->names===['mad4b-itinerary-route','mad4b-tour-contents'],'native registrations');
    check(isset($GLOBALS['shortcodes']['mad4b_itinerary_route']),'legacy shortcode');
    check(mad4b_is_main_tour_singular(),'tour context');
    check(function_exists('mad4b_main_tour_post_v1')&&mad4b_main_tour_post_v1()?->ID===42,'post context available even with earlier owner');
    $loader='MAD4B_Tour_Contents_Widget_Loader';
    check($loader::section_availability(42,'prices')===false,'empty rates');
    $GLOBALS['rates']=[7];
    check($loader::section_availability(42,'prices')===null,'nonempty rates not proof');
    $GLOBALS['pricing_flag']='0';
    check($loader::section_availability(42,'prices')===false,'pricing disabled');
    unset($GLOBALS['pricing_flag']);
    $GLOBALS['rate_status']='0';
    check($loader::section_availability(42,'prices')===false,'tour rates disabled');
    unset($GLOBALS['rate_status']);
    check($loader::section_availability(42,'reviews')===false,'reviews absent');
    $GLOBALS['reviews']=true;
    check($loader::section_availability(42,'reviews')===true,'reviews eligible');
    $GLOBALS['reviews']=false;$GLOBALS['rates']=[];
    $items=array_map(fn($url)=>(object)['type'=>'custom','menu_item_parent'=>0,'url'=>$url],['#prices','#reviews','#itinerary']);
    check(count($loader::section_menu_items($items,(object)['menu'=>11]))===1,'translated menu suppression');
    check(count($loader::section_menu_items($items,(object)['menu'=>99]))===3,'unrelated menu preserved');

    foreach($GLOBALS['actions']['wp_enqueue_scripts'] as $cb)$cb();
    foreach(['mad4b-itinerary-route','mad4b-tour-toc-native'] as $h){
        check(isset($GLOBALS['styles'][$h],$GLOBALS['scripts'][$h]),'asset handles '.$h);
        check(str_contains($GLOBALS['styles'][$h],'/mad4b-experience/src/presentation/modules/tour-navigation/assets/'),'portable CSS '.$h);
        check(str_contains($GLOBALS['scripts'][$h],'/mad4b-experience/src/presentation/modules/tour-navigation/assets/'),'portable JS '.$h);
    }
}
echo "PASS $case\n";
}
