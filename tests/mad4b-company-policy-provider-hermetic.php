<?php
/** Exercise source modules, not copies or a payment execution environment. */
define('ABSPATH',__DIR__);
$mode=$argv[1]??'inactive';
$source_plugins=dirname(__DIR__).'/wp-content/plugins';
$missing_root=sys_get_temp_dir().'/mad4b-policy-absent-'.bin2hex(random_bytes(12));
define('WP_PLUGIN_DIR',$mode==='missing'?$missing_root:$source_plugins);
if(!in_array($mode,['inactive','canonical-first','platform-first','partial','external','late-inactive','late-canonical','missing'],true))exit(2);
$hooks=[];$shortcodes=[];$events=[];$writes=0;$did=[];
function add_action($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook][$priority][]=$cb;}
function add_shortcode($name,$cb){$GLOBALS['shortcodes'][$name][]=$cb;}
function shortcode_exists($name){return isset($GLOBALS['shortcodes'][$name]);}
function did_action($hook){return $GLOBALS['did'][$hook]??0;}
function do_action($hook,...$args){$GLOBALS['did'][$hook]=did_action($hook)+1;$GLOBALS['events'][]=[$hook,$args];$list=$GLOBALS['hooks'][$hook]??[];ksort($list);foreach($list as $callbacks)foreach($callbacks as $cb)$cb(...$args);}
function get_option($key,$default=false){return match($key){'mad4b-company-policy-library'=>['booking_approval'=>'approved','booking_revision'=>'r1','booking_en'=>'<p>{{company_name}} terms</p>'],'blogname'=>'Local Company',default=>$default};}
function apply_filters($hook,$value,...$args){return $hook==='wpml_current_language'?'en':$value;}
function get_locale(){return 'en_US';}
function wp_strip_all_tags($value){return strip_tags($value);}
function esc_html($value){return htmlspecialchars($value,ENT_QUOTES);}
function wp_kses_post($value){return $value;}
function sanitize_key($v){return strtolower($v);}
function shortcode_atts($defaults,$attributes,$tag=''){return array_replace($defaults,$attributes);}
function update_option(...$args){$GLOBALS['writes']++;throw new RuntimeException('unexpected write');}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$platform=$source_plugins.'/mad4b-platform/modules/operations/mad4b-company-policy-library.php';
$canonical=WP_PLUGIN_DIR.'/commerce-composition/includes/CompanyPolicyLibrary.php';
$core=WP_PLUGIN_DIR.'/commerce-composition/includes/CompanyPolicyLibraryCore.php';
$advance=WP_PLUGIN_DIR.'/commerce-composition/includes/RequestAdvancePayments.php';
if(in_array($mode,['canonical-first','late-canonical'],true)){require $canonical;require $advance;}
if(str_starts_with($mode,'late-'))do_action('plugins_loaded');
if($mode==='external')add_shortcode('mad4b_company_policy',static fn()=> 'external');
require $platform;
if($mode==='platform-first'){require $canonical;require $advance;}
if($mode==='partial')require $canonical;
if($mode==='inactive')check(!class_exists('MAD4B_Customer_Policy_Control',false),'inactive installed provider was loaded');
if(!str_starts_with($mode,'late-')){do_action('plugins_loaded');do_action('plugins_loaded');}
if($mode==='missing'){
    check(!class_exists('MAD4B_Customer_Policy_Control',false)&&!function_exists('mad4b_company_policy_html'),'absent canonical owner must not synthesize a fallback');
    check(!$shortcodes&&!isset($hooks['rest_api_init'])&&!isset($hooks['save_post'])&&!isset($hooks['init']),'missing dependency registers no policy controls');
    $diagnostics=array_values(array_filter($events,static fn($e)=>$e[0]==='mad4b/company_policy_library/hold'));
    check(count($diagnostics)===1,'one idempotent dependency hold');
    $hold=$diagnostics[0][1][0];
    check($hold['contract']==='mad4b.company-policy-library.missing-dependency.v1'&&$hold['site_data_mutated']===false,'nonmutating hold contract');
    check($hold['missing_dependencies']===['CompanyPolicyLibraryCore.php','LifecycleAccess.php','CompanyLegalRules.php'],'exact missing canonical dependency inventory');
    check($writes===0,'no writes');
    echo "PASS $mode\n";exit;
}
check(count($shortcodes['mad4b_company_policy']??[])===1,'single shortcode owner');
if(in_array($mode,['canonical-first','platform-first','partial','late-canonical'],true)){
    check((new ReflectionFunction('mad4b_company_policy_html'))->getFileName()===$core,'canonical implementation');
    check(isset($shortcodes['mad4b_policy_summary'],$shortcodes['mad4b_policy_value']),'canonical contracts');
    check(count($hooks['elementor/dynamic_tags/register'][10]??[])===1,'single tag registration');
    check(count($hooks['init'][90]??[])===1,'single option page');
    $diagnostics=array_filter($events,static fn($e)=>$e[0]==='mad4b/company-policy/provider-incomplete');
    check(count($diagnostics)===($mode==='partial'?1:0),'partial provider diagnostic');
}elseif(in_array($mode,['inactive','late-inactive'],true)){
    check(class_exists('MAD4B_Customer_Policy_Control',false)&&!MAD4B_Customer_Policy_Control::fullBooted(),'narrative-only owner; full provider remains inactive');
    check(!class_exists('Commerce\\Composition\\RequestAdvancePayments',false),'payment provider remains absent');
    check((new ReflectionFunction('mad4b_company_policy_html'))->getFileName()===$core,'canonical narrative owner');
    check(mad4b_company_policy_html('booking')==='<p>Local Company terms</p>','approved local policy');
    check(!isset($shortcodes['mad4b_policy_value'],$hooks['rest_api_init'],$hooks['save_post']),'no financial or write contracts');
    check(str_contains(mad4b_company_policy_html('cancellation'),'not yet been confirmed'),'unconfigured policy');
}else{
    check(!function_exists('mad4b_company_policy_html'),'external provider not replaced');
}
check($writes===0,'no writes');
echo "PASS $mode\n";
