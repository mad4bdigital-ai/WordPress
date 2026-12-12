<?php
// Test the actual plugin entrypoint without a WP runtime or external IO.
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__);
$mode=$argv[1]??'public';$hooks=[];$writes=0;
if($mode==='cli')define('WP_CLI',true);
if($mode==='cron')define('DOING_CRON',true);
$_SERVER['REQUEST_URI']=$mode==='rest'?'/wp-json/mad4b/v1/status':'/';
function wp_get_environment_type(){return $GLOBALS['mode']==='unsupported'?'local':($GLOBALS['mode']==='production'?'production':'staging');}
function is_admin(){return $GLOBALS['mode']==='admin';}
function add_action(...$args){$GLOBALS['hooks'][]=$args;}
function get_option($key,$default=false){return $key==='mad4b_scp_brand_context_profile_v1'?['site_uuid'=>'12345678-1234-4321-8123-123456789abc','brand_id'=>str_repeat('a',32)]:$default;}
function update_option(...$args){++$GLOBALS['writes'];throw new RuntimeException('Unexpected write');}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function home_url($path){return 'https://fixture.invalid'.$path;}
function site_url($path){return 'https://fixture.invalid'.$path;}
function verify($value,$label){if(!$value)throw new RuntimeException($label);echo "PASS $label\n";}
require dirname(__DIR__).'/mad4b-adaptive-asset-intelligence.php';
if($mode==='unsupported'){
 verify(!class_exists('MAD4B_SCP_Adaptive_Asset_Intelligence',false)&&!$hooks,'unsupported environment unchanged');exit;
}
verify(class_exists('MAD4B_SCP_Adaptive_Asset_Intelligence',false)&&class_exists('MAD4B_SCP_Adaptive_Presentation_Discovery',false),'canonical readers loaded');
verify(MAD4B_SCP_Adaptive_Asset_Intelligence::identity()['environment']===wp_get_environment_type(),'actual native identity');
$graph=MAD4B_SCP_Adaptive_Presentation_Discovery::document_asset_inputs([['widgetType'=>'template','settings'=>['template_id'=>'42']]]);
verify($graph['references']===['template:42'],'actual parser reads positive dependency');
if(in_array($mode,['public','production'],true)){
 verify(!$hooks&&!class_exists('MAD4B_SCP_Theme_Builder_Priority_Plan',false),'public read only: no management hook or theme scan bootstrap');
}else verify(count($hooks)===1&&$hooks[0][0]==='plugins_loaded'&&$hooks[0][2]===100,'management hook registration preserved');
verify($writes===0,'no option mutation on bootstrap');
