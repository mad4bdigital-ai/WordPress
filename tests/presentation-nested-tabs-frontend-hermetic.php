<?php
namespace Elementor {
class Plugin {public static $instance;}
}
namespace {
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-runtime-behavior.php';
function add_filter($h,$cb,$p,$n){$GLOBALS['hook']=$h;}
function did_action($h){return 1;}function is_admin(){return $GLOBALS['admin']??false;}
function is_user_logged_in(){return false;}function is_preview(){return false;}
function wp_doing_ajax(){return $GLOBALS['ajax']??false;}function wp_doing_cron(){return false;}
function get_current_blog_id(){return 1;}
function apply_filters($h,$v,...$a){return $h==='mad4b_presentation_nested_tabs_render_scope'?($GLOBALS['scope']??null):($GLOBALS['bindings']??[]);}
class MAD4B_Presentation_Experience {public static function enabled($k){return true;}}
class MAD4B_SCP_Native_Presentation_Adapters {
 public static function nested_tabs_projection($n,$c,$i,$b){$GLOBALS['calls']++;return MAD4B_SCP_Presentation_Runtime_Behavior::project_nested_tabs($n,['a'=>'deny','b'=>'allow']);}
}
class Mode {public function is_edit_mode(){return false;}public function is_preview_mode(){return false;}}
class Manager {public function create_element_instance($p){return (object)$p;}}
\Elementor\Plugin::$instance=(object)['editor'=>new Mode,'preview'=>new Mode,'elements_manager'=>new Manager];
function check($v,$name){if(!$v)throw new RuntimeException($name);}
require dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/378-mad4b-native-nested-tabs.php';
$n=['id'=>'tabs','widgetType'=>'nested-tabs','settings'=>['tabs'=>[['_id'=>'ta'],['_id'=>'tb']]],'elements'=>[['id'=>'a','elType'=>'container','settings'=>['jedv_enabled'=>'yes']],['id'=>'b','elType'=>'container','settings'=>['jedv_enabled'=>'yes']]]];
$doc=[['id'=>'parent','elements'=>[$n]]];$c='MAD4B_Native_Nested_Tabs_Presentation';$GLOBALS['calls']=0;
check($GLOBALS['hook']==='elementor/frontend/builder_content_data','native registration');
check($c::project_document($doc,7)===$doc&&$GLOBALS['calls']===0,'default preserves');
$GLOBALS['scope']=['cache_safe'=>true,'document_id'=>7,'context'=>['site_id'=>1,'complete'=>true,'context_digest'=>'ctx']];
$r=$c::project_document($doc,7);check(array_column($r[0]['elements'][0]['elements'],'id')===['b'],'authorized projection');
check($c::project_document($doc,8)===$doc,'document mismatch');
$GLOBALS['scope']['context']['site_id']=2;check($c::project_document($doc,7)===$doc,'site mismatch');$GLOBALS['scope']['context']['site_id']=1;
$GLOBALS['ajax']=true;check($c::project_document($doc,7)===$doc,'ajax preserved');$GLOBALS['ajax']=false;
$GLOBALS['admin']=true;check($c::project_document($doc,7)===$doc,'admin preserved');$GLOBALS['admin']=false;
$GLOBALS['scope']['cache_safe']=false;check($c::project_document($doc,7)===$doc,'cache unsafe');
check($GLOBALS['calls']===1,'only authorized evaluation');
echo "NATIVE_NESTED_TABS_FRONTEND: PASS 9 cases\n";
}
