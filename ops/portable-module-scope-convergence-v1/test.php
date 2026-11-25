<?php
$c=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__);
foreach($c['constants']??[] as $k=>$v)define($k,$v);
$_SERVER['HTTP_HOST']=$c['host']??parse_url($c['home'],PHP_URL_HOST);
$GLOBALS['hooks']=[];$GLOBALS['writes']=0;
function get_option($k,$d=null){global $c;if($k==='home')return $c['home'];if($k==='mad4b_scp_brand_context_profile_v1')return ['site_uuid'=>$c['profile']];if($k==='mad4b_explore_global_contrast_v1')return ['enabled'=>$c['contrast']??true];return $d;}
function wp_parse_url($u,$p=-1){return parse_url($u,$p);}
function wp_get_environment_type(){global $c;return $c['env'];}
function home_url($p=''){global $c;return $c['home'].$p;}
function wp_is_uuid($s){return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$s)===1;}
function apply_filters($n,$d){global $c;return $n==='wpml_current_language'?($c['lang']??'en'):$d;}
function is_admin(){global $c;return $c['admin']??false;}
function add_action($n,$fn,...$args){$GLOBALS['hooks'][$n][]=$fn;}
function add_filter(...$args){}
function getFluentFormCountryList(){return [];}
function update_option(...$args){$GLOBALS['writes']++;}
if(!class_exists('Locale')){class Locale {}}
if(isset($c['native'])){class MAD4B_SCP_Site_Profile{static function current_origin(){global $c;return $c['home'];}static function configured(){global $c;return $c['configured']??true;}static function site_uuid(){global $c;return $c['native'];}}}
if($c['portable']??false)require __DIR__.'/portable-tenant-loader.php';
$base=__DIR__.'/plugins/mad4b-platform/modules/';
require $base.'services/311-mad4b-explore-global-contrast.php';
require $base.'presentation/327-mad4b-fluent-passport-locale.php';
require $base.'compat/338-mad4b-js-cpu-intelligence.php';
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);}
$expected=$c['expected'];
ck(MAD4B_JS_CPU_Intelligence::scope()===$expected,'cpu scope');
ck(MAD4B_Fluent_Passport_Locale_V1::site_active()===($expected&&($c['lang']??'en')!=='xx'),'passport scope');
ob_start();foreach($GLOBALS['hooks']['wp_head']??[] as $fn)$fn();$out=ob_get_clean();
ck(($out!=='')===($expected&&($c['contrast']??true)&&!($c['admin']??false)),'contrast scope');
mkdir(__DIR__.'/mu-plugins',0700,true);
try{
 $file=__DIR__.'/mu-plugins/mad4b-js-cpu-intelligence.json';
 file_put_contents($file,json_encode(['contract'=>'mad4b.js.cpu-plans.v1','site_uuid'=>$c['report_uuid']??$c['profile'],'pages'=>[]]));
 ck((MAD4B_JS_CPU_Intelligence::report()!==[])===($expected&&($c['report_uuid']??$c['profile'])===$c['profile']),'report binding');
 ck($GLOBALS['writes']===0,'no writes during scope checks');
}finally{unlink($file);rmdir(__DIR__.'/mu-plugins');}
echo 'PASS '.$c['label']."\n";
