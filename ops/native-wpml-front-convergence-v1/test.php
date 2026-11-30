<?php
$c=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__.'/wp-content');
$u='12345678-1234-1234-1234-123456789abc';
$central=($c['site']??'tenant')==='central';
if(!$central){
 define('MAD4B_TENANT_COMPANY_CODE','fixture');define('MAD4B_TENANT_ORIGIN','https://company.example');
 define('MAD4B_TENANT_SITE_UUID',$u);define('MAD4B_TENANT_ENVIRONMENT','production');
}
if(!($c['no_wpml']??false))define('ICL_SITEPRESS_VERSION','test');
$home=$central?'https://tours.dev.mad4b.com':'https://company.example';
$env=$central?'staging':'production';$u=$central?'e5e64bca-ed62-48d2-b2b3-dff693cd702a':$u;
$_SERVER['HTTP_HOST']=$c['host']??parse_url($home,PHP_URL_HOST);
function get_option($k,$d=false){global $c,$home,$u;return match($k){
 'home'=>$home,'mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>$u],
 'mad4b_wpml_design_auto_sync_enabled_v1'=>$c['master']??$d,default=>$d};}
function get_post_meta($id,$k,$single){global $c;return in_array($id,$c['excluded']??[],true)?'yes':'no';}
function wp_parse_url($u,$p=-1){return parse_url($u,$p);}
function wp_get_environment_type(){global $env;return $env;}
function home_url($p=''){global $home;return $home.$p;}
function wp_is_uuid($s){return preg_match('/^[a-f0-9-]{36}$/D',$s)===1;}
function is_admin(){global $c;return $c['admin']??false;}
function wp_doing_ajax(){global $c;return $c['ajax']??false;}
function is_preview(){return false;}function is_front_page(){return true;}
function is_checkout(){global $c;return $c['checkout']??false;}
function is_cart(){return false;}function is_account_page(){return false;}
function add_action(...$a){}function add_filter(...$a){}
function content_url($p){global $home;return $home.'/wp-content/'.$p;}
function wp_enqueue_script($h,$url,...$a){$GLOBALS['enqueued']=$url;}
function wp_add_inline_script(...$a){global $c;return !($c['inline_fail']??false);}
function wp_dequeue_script(...$a){$GLOBALS['enqueued']='';}
function remove_action(...$a){$GLOBALS['removed']=true;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function esc_url($v){return $v;}
class Customer_Messaging_Bridge{static function ready(){return true;}static function settings(){global $c;return ['workspace_id'=>($c['bad_ids']??false)?'invalid':'123','webchat_id'=>'456'];}}
class MAD4B_Delayed_Hero_YT{static function mode(){return 'delayed';}static function poster(){global $c,$home;return $c['poster']??$home.'/wp-content/uploads/test.jpg';}}
if(!($c['no_owner']??false))require __DIR__.'/portable-tenant-loader.php';
$base=WP_CONTENT_DIR.'/plugins/mad4b-platform/';
require $base.'includes/class-mad4b-portable-module-scope.php';
if($central&&!($c['no_policy']??false))require $base.'includes/wpml-design-sync-policy.php';
require $base.'modules/compat/340-mad4b-critical-front-scripts.php';
function ck($b,$l){if(!$b)throw new RuntimeException($l);}
if(isset($c['policy'])){
 ck(MAD4B_Portable_Module_Scope_V1::design_sync_allowed(1,2)===$c['policy'],'policy result');
 ck(!class_exists('MAD4B_WPML_Design_Reconciliation_V1',false),'no engine loaded');
}else{
 $GLOBALS['enqueued']='';$GLOBALS['removed']=false;
 if(($c['asset']??'canonical')==='legacy') {mkdir(WP_CONTENT_DIR.'/mu-plugins/assets',0700,true);file_put_contents(WP_CONTENT_DIR.'/mu-plugins/assets/mad4b-chatbotx-delay.js','//test');}
 if(($c['asset']??'canonical')==='canonical'){mkdir($base.'legacy-mu-tree/assets',0700,true);file_put_contents($base.'legacy-mu-tree/assets/mad4b-chatbotx-delay.js','//test');}
 MAD4B_Critical_Front_Scripts_V1::chatbot_bootstrap();
 ck($GLOBALS['removed']===($c['removed']??true),'original footer hook');
 ck(($GLOBALS['enqueued']!=='')===($c['removed']??true),'script enqueue');
 if($GLOBALS['enqueued']!=='')ck(str_contains($GLOBALS['enqueued'],($c['asset']??'canonical')==='legacy'?'/mu-plugins/assets/':'/plugins/mad4b-platform/legacy-mu-tree/assets/'),'asset path');
 $tag='<script defer src="x"></script>';$src=$c['script']??$home.'/wp-content/test.js';
 $out=MAD4B_Critical_Front_Scripts_V1::script_tag($tag,'swiper',$src);
 ck(($out!==$tag)===($c['rewrite']??true),'script tag origin');
 mkdir(WP_CONTENT_DIR.'/uploads',0700,true);file_put_contents(WP_CONTENT_DIR.'/uploads/test.jpg','test');
 ob_start();MAD4B_Critical_Front_Scripts_V1::poster_preload();$out=ob_get_clean();
 ck(($out!=='')===($c['preload']??true),'poster preload');
}
echo 'PASS '.$c['label']."\n";
