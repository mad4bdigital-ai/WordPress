<?php
/* Isolated native owner registration and deterministic JetEngine selector pairing. */
define('ABSPATH',__DIR__.'/fixture/');
$GLOBALS['hooks']=[];$GLOBALS['options']=[];$GLOBALS['authenticated']=false;
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h][$p][]=$cb;}
function add_filter($h,$cb,$p=10,$n=1){add_action($h,$cb,$p,$n);}
function did_action($h){return 0;}
function wp_get_environment_type(){return "staging";}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function get_current_blog_id(){return 1;}
function apply_filters($h,$v,...$args){return $h==='wpml_current_language'?'en':$v;}
function is_admin(){return false;}function wp_doing_ajax(){return false;}function is_user_logged_in(){return $GLOBALS['authenticated'];}
function is_front_page(){return true;}function is_preview(){return false;}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
class MAD4B_Experience_Site_Scope_V1{public static function bound(){return true;}}
class FixtureObject{public int $id=41;}
class FixtureData{
 public $object;public $token='1896725926317420';
 public function __construct(){$this->object=new FixtureObject;}
 public function get_current_object(){return $this->object;}
 public function get_current_object_id($o){return $o->id;}
 public function get_current_object_unique_id($o){return $this->token;}
}
$GLOBALS['data']=new FixtureData;
function jet_engine(){return (object)['listings'=>(object)['data'=>$GLOBALS['data']]];}
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['QUERY_STRING']='';
$root=dirname(__DIR__);
require $root.'/includes/class-mad4b-native-presentation-loader.php';
$loader=MAD4B_Native_Presentation_Loader_V1::class;
$loader::boot_stable_listing_css_owners();
$c=MAD4B_Stable_Listing_CSS_Identity::class;$f=MAD4B_Shared_First_Paint_Performance::class;
check(class_exists($c,false)&&class_exists($f,false),'both_native_owners_loaded');
check(in_array([$f,'start'],$hooks['init'][12],true)&&in_array([$c,'boot'],$hooks['init'][30],true),'native_init_priorities');
$before=$hooks;$loader::boot_stable_listing_css_owners();check($before===$hooks,'existing_owner_not_duplicated');
$GLOBALS['options']['mad4b_scp_brand_context_profile_v1']=['site_uuid'=>'12345678-1234-4321-8123-123456789abc'];
$f::start();$c::boot();
check(in_array([$f,'stable_css_combination'],$hooks['wp'][105],true),'static_css_hook_priority');
foreach(['jet-engine/elementor-views/frontend/listing-content'=>'css_content','jet-engine/listing/item-classes'=>'item_classes','litespeed_buffer_before'=>'normalize_buffer'] as $hook=>$method)
 check(in_array([$c,$method],$hooks[$hook][$method==='normalize_buffer'?10000:9999],true),'original_hook_'.$method);
$data=$GLOBALS['data'];$render=(object)['view'=>'elementor'];
$old='elementor-dcss-'.$data->token;$html='<style>.'.$old.'{color:red}</style>';
check($c::css_content($html,17,[])===$html,'policy_off_preserves_native_css');
check($c::item_classes([$old],$data->object,0,$render)===[$old],'policy_off_preserves_native_class');
$GLOBALS['options']['mad4b_perf_stable_dcss_v1']='on';
$first=$c::css_content($html,17,[]);$classes=$c::item_classes([$old],$data->object,0,$render);
check($classes[0]!==$old&&str_contains($first,'.'.$classes[0]),'selector_and_markup_pair');
$data->token='1896886453071193';$other='elementor-dcss-'.$data->token;
check($c::css_content('<style>.'.$other.'{color:red}</style>',17,[])===$first,'repeat_request_css_identity_stable');
check($c::item_classes([$other],$data->object,0,$render)===$classes,'repeat_request_markup_identity_stable');
$data->object->id=42;check($c::item_classes([$other],$data->object,0,$render)!==$classes,'different_object_identity');
$GLOBALS['authenticated']=true;
check($c::item_classes([$other],$data->object,0,$render)===[$other],'private_home_opt_in_preserved');
$asset='mad4b-elementor-device-mode-frame-cache-v1.js';
check(hash_file('sha256',$root.'/assets/presentation/'.$asset)===hash_file('sha256',$root.'/legacy-mu-tree/assets/'.$asset),'native_js_bytes_preserved');
check(str_contains(file_get_contents($root.'/mad4b-platform.php'),"'boot_stable_listing_css_owners'],16"),'native_entrypoint_registered');
