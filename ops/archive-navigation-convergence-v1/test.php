<?php
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__.'/wp-content');
define('MAD4B_TENANT_COMPANY_CODE','fixture');define('MAD4B_TENANT_ORIGIN','https://company.example');define('MAD4B_TENANT_SITE_UUID','12345678-1234-1234-1234-123456789abc');define('MAD4B_TENANT_ENVIRONMENT','production');
$_SERVER['HTTP_HOST']='company.example';
$GLOBALS['uuid']=MAD4B_TENANT_SITE_UUID;
$GLOBALS['profile_ok']=true;
class MAD4B_SCP_Site_Profile{
 static function status(){return ['configured'=>true,'site_uuid'=>$GLOBALS['uuid'],'origin_match'=>$GLOBALS['profile_ok'],'environment_match'=>true,'deployment_binding_match'=>true];}
 static function current_origin(){return MAD4B_TENANT_ORIGIN;}
 static function configured(){return true;}
 static function site_uuid(){return $GLOBALS['uuid'];}
}
class WP_Error {private $code;function __construct($c,...$a){$this->code=$c;}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_option($k,$d=false){return match($k){'home'=>MAD4B_TENANT_ORIGIN,'mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>MAD4B_TENANT_SITE_UUID],'icl_sitepress_settings'=>['active_languages'=>['en','pt-br']],default=>$d};}
function wp_parse_url($u,$p=-1){return parse_url($u,$p);}
function wp_get_environment_type(){return 'production';}
function wp_is_uuid($u){return preg_match('/^[a-f0-9-]{36}$/D',$u)===1;}
function home_url($p=''){return MAD4B_TENANT_ORIGIN.$p;}
function is_admin(){return false;}function is_preview(){return false;}function is_post_type_archive($t){return true;}
function add_action(...$a){}function add_filter(...$a){}
function apply_filters($n,$v,...$a){return $n==='wpml_active_languages'?['en'=>[],'pt-br'=>[]]:$v;}
function get_post_type_archive_link($t){return home_url('/tours-and-activities/');}
function trailingslashit($s){return rtrim($s,'/').'/';}
function get_post_meta($id,$k,$s){return [1=>10,2=>20,3=>30][$id]??'';}
function get_term($id,$tax){return $id===10?(object)['term_id'=>10,'taxonomy'=>$tax]:null;}
function get_term_children($id,$tax){return [11];}
function wp_get_object_terms($ids,$tax,$args){return [(object)['term_id'=>10,'object_id'=>1],(object)['term_id'=>11,'object_id'=>2],(object)['term_id'=>99,'object_id'=>3]];}
function content_url($p){return home_url('/wp-content/'.$p);}
function wp_enqueue_style($h,$url,...$a){$GLOBALS['css']=$url;}
function wp_enqueue_script($h,$url,...$a){$GLOBALS['js']=$url;}
function wp_add_inline_script(...$a){return true;}
function wp_json_encode($v){return json_encode($v);}
function rest_url($p){return home_url('/wp-json/'.$p);}
require __DIR__.'/portable.php';
$root=WP_CONTENT_DIR.'/plugins/mad4b-platform/';
require $root.'modules/compat/341.php';require $root.'modules/compat/342.php';
function ck($v,$l){if(!$v)throw new RuntimeException($l);echo "PASS $l\n";}
function price($id,$currency='USD'){return ['amount'=>$id*10,'currency'=>$currency,'unit'=>'per_person'];}
$c=MAD4B_Archive_Hero_Price_V1::class;
$m=MAD4B_Tour_Query_Mega_Tree::class;
ck($c::scope(),'tenant archive scope');
ck($m::scope(),'native deployment scope');
$GLOBALS['profile_ok']=false;ck(!$m::scope(),'native profile mismatch remains denied');$GLOBALS['profile_ok']=true;
ck($c::price_state([3,1,2,1],fn($id)=>price($id))['best']['tour_id']===1,'minimum over all deduplicated ids');
ck($c::price_state(range(1,131),fn($id)=>throw new RuntimeException('resolver called'))['status']==='unavailable','oversized scope refuses partial minimum');
ck($c::price_state([1,2],fn($id)=>price($id,$id===1?'USD':'EUR'))['status']==='unavailable','mixed currencies denied');
ck($c::price_state([1,2],fn($id)=>$id===1?new WP_Error('component_price_fx_unavailable'):price($id))['status']==='unavailable','FX failure denied');
ck($c::price_state([1],fn($id)=>['amount'=>0,'currency'=>'USD'])['status']==='on_request','zero price hidden');
ck($c::route_language('/pt-br/tours-and-activities/')==='pt-br','dynamic WPML locale');
ck($c::scoped_tour_ids('/tours-and-activities/',[1,2,3])===[1,2,3],'plain archive scope');
ck($c::scoped_tour_ids('/unknown/',[1,2,3])===[],'unknown path denied');
ck($c::scoped_tour_ids('/tours-and-activities/?jsf=jet-engine:tours_query_archive&tax=tour-types:10&unknown=1',[1,2,3])===[],'unknown plain query denied');
ck($c::scoped_tour_ids_by_query([1,2,3],'{"_tax_query_tour-types":"10","_meta_query_start_price|range":"15_25"}')===[2],'intersect native tax and price index');
ck(is_wp_error($c::scoped_tour_ids_by_query([1,2,3],'{"unknown":"x"}')),'unsupported filter denied');
ck(is_wp_error($c::scoped_tour_ids_by_query([1,2,3],'{"_meta_query_start_price|range":"30_10"}')),'invalid range denied');
ck($m::safe_url('https://company.example/tours-and-activities/'),'same origin URL');
ck(!$m::safe_url('https://company.example:444/tours-and-activities/'),'foreign port denied');
ck(!$m::safe_url('https://other.example/tours-and-activities/'),'foreign host denied');
$widget=['id'=>'new-widget','widgetType'=>'mega-menu','settings'=>['_css_classes'=>'foo product-native-navigation bar','menu_items'=>[['product_navigation_key'=>'tours']]],'elements'=>[[]]];
$f=new ReflectionMethod($m,'contains_target');$f->setAccessible(true);
ck($f->invoke(null,[$widget]),'semantic menu widget discovered with different id');
$widget['settings']['_css_classes']='not-product-native-navigation';ck(!$f->invoke(null,[$widget]),'substring not accepted');
$widget['settings']['_css_classes']='product-native-navigation';$widget['settings']['menu_items'][0]['product_navigation_key']='properties';ck(!$f->invoke(null,[$widget]),'other navigation service unchanged');
function get_current_blog_id(){return 1;}
$key=new ReflectionMethod($m,'tree_cache_key');$key->setAccessible(true);
$k=$key->invoke(null,'en');$GLOBALS['uuid']='22345678-1234-1234-1234-123456789abc';ck($k!==$key->invoke(null,'en'),'cache separated by site UUID');$GLOBALS['uuid']=MAD4B_TENANT_SITE_UUID;
ck($k!==$key->invoke(null,'pt-br'),'cache separated by locale');
$asset=$root.'legacy-mu-tree/assets/';mkdir($asset,0700,true);file_put_contents($asset.'mad4b-archive-compact-price-context-v2.js','test');file_put_contents($asset.'mad4b-archive-compact-price.css','test');
$c::assets();ck(str_contains($GLOBALS['js'],'legacy-mu-tree/assets/mad4b-archive-compact-price-context-v2.js'),'canonical v2 asset fallback');
file_put_contents($asset.'mad4b-tour-query-tree.css','test');file_put_contents($asset.'mad4b-tour-query-tree.js','test');
$m::assets();ck(str_contains($GLOBALS['css'],'legacy-mu-tree/assets/mad4b-tour-query-tree.css')&&str_contains($GLOBALS['js'],'legacy-mu-tree/assets/mad4b-tour-query-tree.js'),'canonical navigation assets');
mkdir(WP_CONTENT_DIR.'/mu-plugins/assets',0700,true);file_put_contents(WP_CONTENT_DIR.'/mu-plugins/assets/mad4b-tour-query-tree.js','test');
$m::assets();ck(str_contains($GLOBALS['js'],'/mu-plugins/assets/mad4b-tour-query-tree.js'),'legacy navigation asset precedence');
$_SERVER['HTTP_HOST']='other.example';ck(!$c::scope(),'foreign request host denied');
