<?php
/** Exercise the canonical policy provider and historical MU path without WordPress writes. */
$mode=$argv[1]??'legacy-first';
if(!in_array($mode,['legacy-first','commerce-first','provider-missing','files-missing','partial-files'],true))exit(2);
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins';
$legacy=$root.'/mad4b-platform/modules/operations/mad4b-company-policy-library.php';
$owner=$root.'/commerce-composition/includes';
$tmp=null;
if(in_array($mode,['files-missing','partial-files'],true)){
    $tmp=sys_get_temp_dir().'/mad4b-policy-owner-'.bin2hex(random_bytes(8));
    mkdir($tmp.'/commerce-composition/includes',0700,true);
    if($mode==='partial-files')copy($owner.'/CompanyPolicyLibraryCore.php',$tmp.'/commerce-composition/includes/CompanyPolicyLibraryCore.php');
}
define('WP_PLUGIN_DIR',$tmp??$root);
$GLOBALS['did']=[];$GLOBALS['hooks']=[];$GLOBALS['shortcodes']=[];$GLOBALS['holds']=[];
class WP_Error{function __construct(public string $code){}function get_error_code(){return $this->code;}}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function add_action($h,$cb,...$args){$GLOBALS['hooks'][$h][]=$cb;}
function add_shortcode($h,$cb){$GLOBALS['shortcodes'][$h][]=$cb;}
function did_action($h){return $GLOBALS['did'][$h]??0;}
function shortcode_exists($h){return isset($GLOBALS['shortcodes'][$h]);}
function do_action($h,$value=[]){$GLOBALS['did'][$h]=did_action($h)+1;if($h==='plugins_loaded'){foreach($GLOBALS['hooks'][$h]??[] as $cb)$cb();}else $GLOBALS['holds'][$h][]=$value;}
function apply_filters($h,$v,...$args){return $v;}
function get_locale(){return 'en_US';}
function get_the_ID(){return 0;}
function get_post_type($id){return false;}
function get_option($key,$default=false){return $key==='mad4b-company-policy-library'?[
    'booking_approval'=>'approved','booking_revision'=>array_key_exists('fixture_revision',$GLOBALS)?$GLOBALS['fixture_revision']:'local-1','booking_en'=>'Local terms for {{company_name}}.',
    'commerce_advance_mode'=>'percent','commerce_advance_percent'=>'25',
]:$default;}
function get_bloginfo($key){return 'Fixture Company';}
function wp_strip_all_tags($s){return strip_tags($s);}
function wp_kses_post($s){return $s;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_attr($s){return esc_html($s);}
function esc_html__($s,$domain){return esc_html($s);}
function sanitize_text_field($s){return trim($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function shortcode_atts($defaults,$atts){return array_replace($defaults,(array)$atts);}
function home_url($path='/'){return 'https://fixture.invalid'.$path;}
function wp_json_encode($v){return json_encode($v);}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_woocommerce_currencies(){return ['USD'=>'US Dollar'];}
function get_woocommerce_currency(){return 'USD';}
function wc_price($v,$args=[]){return (string)$v;}
try{
    if($tmp){
        require $legacy;do_action('plugins_loaded');
        check(!class_exists('MAD4B_Customer_Policy_Control',false),'missing provider must not define an independent owner');
        check(count($GLOBALS['hooks'])===1&&!$GLOBALS['shortcodes'],'missing files must not register partial hooks');
        $hold=$GLOBALS['holds']['mad4b/company_policy_library/hold'][0]??[];
        check(count($hold['missing_dependencies']??[])===($mode==='partial-files'?2:3),'exact missing dependencies');
        check(($hold['site_data_mutated']??true)===false,'no writes');
    }else{
        if($mode==='commerce-first'){
            require_once $owner.'/CompanyPolicyLibrary.php';
            require_once $owner.'/RequestAdvancePayments.php';
            require $legacy;
        }else{
            require $legacy;
            require_once $owner.'/CompanyPolicyLibrary.php';
            if($mode==='legacy-first')require_once $owner.'/RequestAdvancePayments.php';
        }
        do_action('plugins_loaded');
        MAD4B_Customer_Policy_Control::boot();
        check((new ReflectionClass('MAD4B_Customer_Policy_Control'))->getFileName()===$owner.'/CompanyPolicyLibraryCore.php','single class owner');
        foreach(['mad4b_company_policy_types','mad4b_company_policy_locales','mad4b_company_policy_html'] as $symbol)
            check((new ReflectionFunction($symbol))->getFileName()===$owner.'/CompanyPolicyLibraryCore.php','single function owner: '.$symbol);
        foreach($GLOBALS['hooks'] as $h=>$callbacks)check(count($callbacks)===1,'duplicate hook '.$h);
        check(count($GLOBALS['hooks'])===7,'all six registration hooks preserved');
        foreach(['mad4b_company_policy','mad4b_policy_summary','mad4b_policy_value'] as $tag)
            check(count($GLOBALS['shortcodes'][$tag]??[])===1,'single shortcode owner: '.$tag);
        $html=mad4b_company_policy_html('booking');
        check(str_contains($html,'Local terms for Fixture Company.'),'local approved narrative preserved');
        foreach([null,false,true,0,1,1.5,[],['approved'],new stdClass(),''," \t\n"] as $revision){
            $GLOBALS['fixture_revision']=$revision;
            $n=MAD4B_Customer_Policy_Control::narrative('booking');
            check($n===['html'=>'','source'=>'unconfigured'],'non-string or empty revision must not approve narrative');
        }
        foreach(['local-1','0',' review-2 '] as $revision){
            $GLOBALS['fixture_revision']=$revision;
            $n=MAD4B_Customer_Policy_Control::narrative('booking');
            check($n['source']==='company'&&$n['revision']===$revision,'exact valid text revision preserved');
        }
        unset($GLOBALS['fixture_revision']);
        $snapshot=MAD4B_Customer_Policy_Control::snapshot(0);
        check($snapshot['booking_confirmed']===false&&$snapshot['final_trip_total']===null,'no booking authorization');
        if($mode==='provider-missing'){
            check($snapshot['rules']['mode']==='request_only'&&$snapshot['provider_status']==='unavailable','unavailable authority explicit');
            check(str_contains($html,'no online collection'),'no payment promise when provider missing');
            check(MAD4B_Customer_Policy_Control::refundPlan(null,'2027-01-01')->get_error_code()==='customer_policy_advance_provider_unavailable','refund fail closed');
            require_once $owner.'/RequestAdvancePayments.php';
        }
        $snapshot=MAD4B_Customer_Policy_Control::snapshot(0);
        check($snapshot['rules']['mode']==='percent'&&$snapshot['rules']['percent']==='25'&&!isset($snapshot['provider_status']),'real payment policy provider discovered at call time');
        check(!isset($GLOBALS['holds']['mad4b/company_policy_library/hold']),'unexpected missing dependencies');
    }
    echo "PASS $mode\n";
}finally{
    if($tmp){
        $file=$tmp.'/commerce-composition/includes/CompanyPolicyLibraryCore.php';
        if(is_file($file))unlink($file);
        rmdir(dirname($file));rmdir(dirname($file,2));rmdir($tmp);
    }
}
