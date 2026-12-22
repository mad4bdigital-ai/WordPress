<?php
/** Hermetic regression: generic Tour role cache and native fresh boundaries. */
define('ABSPATH', __DIR__);
$_SERVER['REQUEST_METHOD']='GET'; $_SERVER['REQUEST_URI']='/';
$GLOBALS['language']='en'; $GLOBALS['admin']=false;$GLOBALS['queries']=0;
$GLOBALS['epochs']=['posts'=>'p1','mad4b_tour_role_graph_v1'=>'g1'];$GLOBALS['cache']=[];$GLOBALS['actions']=[];
function get_option($name,$fallback=null){return $fallback;}
function get_post($id){return $id===100||$id===101?(object)['post_type'=>'elementor_library','post_status'=>'publish','post_password'=>'']:null;}
function get_post_type($id){return get_post($id)->post_type??null;}
function get_post_meta($id,$key,$single=false){
 if($key==='_elementor_template_type')return $id===100?'single':'container';
 if($key==='_elementor_conditions')return ['include/singular/tours-and-activities'];
 if($key==='_elementor_data')return json_encode($id===100?[['widgetType'=>'template','settings'=>['template_id'=>101]]]:[['widgetType'=>'fluent-form-widget','settings'=>['form_list'=>6]]]);
 return null;
}
function get_posts($args){++$GLOBALS['queries'];return [100];}
function apply_filters($hook,$value,...$args){if($hook==='wpml_default_language')return 'en';if($hook==='wpml_current_language')return $GLOBALS['language'];return $value;}
function absint($x){return abs((int)$x);}
function did_action($x){return 0;}
function is_admin(){return $GLOBALS['admin'];}
function is_user_logged_in(){return false;}
function get_current_blog_id(){return 1;}
function wp_using_ext_object_cache(){return true;}
function wp_cache_get_last_changed($g){return $GLOBALS['epochs'][$g]??'1';}
function wp_cache_set_last_changed($g){$GLOBALS['epochs'][$g].='x';}
function wp_cache_get($k,$g){return $GLOBALS['cache'][$g][$k]??false;}
function wp_cache_set($k,$v,$g,$ttl){$GLOBALS['cache'][$g][$k]=$v;return true;}
function add_action($h,$callback,$priority=10,$args=1){$GLOBALS['actions'][$h][]=$callback;}
require __DIR__.'/../modules/presentation/company-runtime-capability-contract-v1.php';
function check($v,$label){if(!$v){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "PASS $label\n";}
$c='MAD4B_Company_Runtime_Capability_Contract_V1';
check(count($GLOBALS['actions'])===0,'capability inventory loads without side-effect hooks');
$c::register_tour_template_graph_invalidation();
check($c::tour_template_role('content')===101 && $GLOBALS['queries']===1,'native generic discovery');
check($c::tour_template_role('content')===101 && $GLOBALS['queries']===1,'same request memo');
$group='mad4b_tour_role_graph_v1'; $GLOBALS['language']='fr';
$key=serialize([1,'en','fr',0,'p1']);
$cacheKey=hash('sha256',serialize([$key,'g1']));
$GLOBALS['cache'][$group][$cacheKey]=['content'=>101];
check($c::tour_template_role('content')===101 && $GLOBALS['queries']===1,'persistent hit preserves original role');
foreach($GLOBALS['actions']['updated_post_meta'] as $hook)$hook(1,101,'_elementor_data');
check(wp_cache_get_last_changed($group)==='g1x','template metadata invalidates shared epoch');
$GLOBALS['language']='de';
check($c::tour_template_role('content')===101 && $GLOBALS['queries']===2,'new epoch recovers native discovery');
$GLOBALS['admin']=true;
check($c::tour_template_role('content')===101 && $GLOBALS['queries']===3,'editorial request stays fresh');
