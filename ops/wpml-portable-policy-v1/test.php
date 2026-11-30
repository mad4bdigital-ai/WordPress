<?php
$c=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__);define('ICL_SITEPRESS_VERSION','fixture');
$uuid='12345678-1234-1234-1234-123456789abc';
if(($c['site']??'tenant')==='tenant'){
 define('MAD4B_TENANT_COMPANY_CODE','fixture');define('MAD4B_TENANT_ORIGIN','https://company.example');
 define('MAD4B_TENANT_SITE_UUID',$uuid);define('MAD4B_TENANT_ENVIRONMENT','production');
 $home=MAD4B_TENANT_ORIGIN;$env='production';
}else{$home='https://tours.dev.mad4b.com';$env='staging';$uuid='e5e64bca-ed62-48d2-b2b3-dff693cd702a';}
$_SERVER['HTTP_HOST']=parse_url($home,PHP_URL_HOST);
$GLOBALS['options']=['home'=>$home,'mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>$uuid],
 'icl_sitepress_settings'=>['active_languages'=>['en','pt-br','ar']],
 'mad4b_wpml_design_auto_sync_enabled_v1'=>($c['master']??true)?'yes':'no'];
$GLOBALS['writes']=0;$GLOBALS['routes']=[];
function node($color,$text){return ['id'=>'abc','widgetType'=>'button','settings'=>['background_color'=>$color,'button_text'=>$text,'link'=>['url'=>'/'.$text]],'elements'=>[]];}
$GLOBALS['meta']=[1=>json_encode([node('#fff','English')]),2=>json_encode([node('#000','Portugues')])];
class WP_Error {private $code;function __construct($code,...$args){$this->code=$code;}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function add_option($k,$v,...$a){global $c;if($c['bad_backup']??false){$v['original']='bad';$v['old']='bad';}
 if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function update_option($k,$v,...$a){$GLOBALS['options'][$k]=$v;return true;}
function wp_parse_url($u,$p=-1){return parse_url($u,$p);}
function wp_get_environment_type(){global $env;return $env;}
function home_url($p=''){global $home;return $home.$p;}
function wp_is_uuid($s){return preg_match('/^[a-f0-9-]{36}$/D',$s)===1;}
function get_post($id){return in_array($id,[1,2],true)?(object)['ID'=>$id,'post_type'=>get_post_type($id)]:null;}
function get_post_type($id){global $c;return $id===2&&($c['wrong_type']??false)?'product':'page';}
function get_post_status($id){return 'publish';}
function get_post_types(...$a){return ['page','product','post'];}
function get_posts($q){return $q['post_type']==='page'?[1]:[];}
function get_post_meta($id,$k,$single=true){global $c;if($k==='_elementor_data')return $GLOBALS['meta'][$id]??'';
 if($k==='_mad4b_wpml_auto_sync_excluded')return in_array($id,$c['excluded']??[],true)?'yes':'no';return '';}
function update_post_meta($id,$k,$v){$GLOBALS['meta'][$id]=$v;$GLOBALS['writes']++;return true;}
function apply_filters($name,$d,...$a){global $c;
 return match($name){
 'wpml_default_language'=>'en',
 'wpml_active_languages'=>['en'=>[],'pt-br'=>[],'ar'=>[]],
 'wpml_post_language_details'=>['language_code'=>$a[0]===1?'en':(($c['wrong_lang']??false)?'de':'pt-br')],
 'wpml_element_trid'=>($a[0]===2&&($c['wrong_trid']??false))?99:7,
 'wpml_get_element_translations'=>['en'=>(object)['element_id'=>1],'pt-br'=>(object)['element_id'=>2]],
 'wpml_object_id'=>0, default=>$d};}
function add_action(...$a){}function add_filter(...$a){}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function wp_slash($v){return $v;}
function get_current_blog_id(){return 1;}function get_the_title($id){return 'Fixture';}
if(!function_exists('mb_substr')){function mb_substr($s,$start,$len){return substr($s,$start,$len);}}
function register_rest_route($ns,$route,$args){$GLOBALS['routes'][]=$route;}
function current_user_can(...$a){return true;}
if($c['policy']??true)require __DIR__.'/policy.php';
require __DIR__.'/portable-tenant-loader.php';
$base=__DIR__.'/plugins/mad4b-platform/modules/presentation/';
require $base.'301-mad4b-elementor-localization.php';require $base.'305-mad4b-elementor-style-parity.php';
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);}
$before=$GLOBALS['meta'][2];$apply=$c['apply']??true;
if(($c['module']??'301')==='301')$r=MAD4B_Elementor_Localization_V1::sync_source(1,$apply);
else $r=MAD4B_Elementor_Style_Parity_V1::scan($apply);
$expected=$c['expected'];
ck($GLOBALS['writes']===$expected,'write count expected '.$expected.' actual '.$GLOBALS['writes']);
ck(is_wp_error($r)===($c['error']??false),'result error '.(is_wp_error($r)?$r->get_error_code():'none'));
if($expected){$tree=json_decode($GLOBALS['meta'][2],true);$s=$tree[0]['settings'];
 ck($s['background_color']==='#fff'&&$s['button_text']==='Portugues'&&$s['link']['url']==='/Portugues','locale content retained');
 ck(count(array_filter(array_keys($GLOBALS['options']),fn($k)=>str_contains($k,'backup_')))===1,'backup created');
}else ck($GLOBALS['meta'][2]===$before,'target unchanged');
MAD4B_Elementor_Localization_V1::rest_register();
ck(in_array('/jobs/recover',$GLOBALS['routes'],true)===(($c['site']??'tenant')==='central'),'central recovery route only');
if(($c['site']??'tenant')==='tenant')ck(MAD4B_Elementor_Localization_V1::recover_claim([])->get_error_code()==='mad4b_localization_recovery_unauthorized','tenant recovery refused');
echo 'PASS '.$c['label']."\n";
