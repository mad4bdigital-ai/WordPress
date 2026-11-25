<?php
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__.'/wp-content');define('WPMU_PLUGIN_DIR',WP_CONTENT_DIR.'/mu-plugins');
define('MAD4B_TENANT_ORIGIN','https://fixture.example');define('MAD4B_TENANT_SITE_UUID','12345678-1234-1234-1234-123456789abc');define('MAD4B_TENANT_ENVIRONMENT','production');
$case=$argv[1];$GLOBALS['hooks']=[];$GLOBALS['styles']=[];$GLOBALS['scripts']=[];$GLOBALS['done']=[];$GLOBALS['prints']=[];$GLOBALS['writes']=0;
function get_option($k,$d=false){global $case;return match($k){
 'home'=>MAD4B_TENANT_ORIGIN,'mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>MAD4B_TENANT_SITE_UUID],
 'mad4b-presentation-experience_features_v1'=>$case==='off'?['tour-inquiry-sidebar'=>false,'chatbotx-elementor-kit'=>false,'mobile-scroll-action'=>false]:[],
 'mad4b-visitor-experience_features_v1'=>$case==='off'?['fluent-phone-brand-and-dial'=>false,'visitor-switchers-locale'=>false]:[],
 'mad4b_perf_home_phone_helper_on_demand_v1'=>$case==='lazy_off'?'off':'on',default=>$d};}
function get_site_option($k,$d=false){return $d;}
function wp_parse_url($s,$p=-1){return parse_url($s,$p);}
function wp_get_environment_type(){global $case;return $case==='wrong_env'?'staging':'production';}
function wp_is_uuid($s){return $s===MAD4B_TENANT_SITE_UUID;}
function home_url($p=''){return MAD4B_TENANT_ORIGIN.$p;}
function plugin_dir_url($f){return home_url('/wp-content/plugins/mad4b-experience/src/'.basename(dirname($f)).'/');}
function set_url_scheme($u,$s){return $u;}
function is_admin(){return false;}function is_preview(){return false;}
function is_singular($t=''){global $case;return in_array($case,['tour','property'],true)&&($t===''||$case==='tour');}
function is_archive(){global $case;return $case==='archive';}
function is_post_type_archive($t){return is_archive();}
function is_front_page(){global $case;return in_array($case,['home','lazy_off','already_done'],true);}
function add_action($n,$f,$p=10,$a=1){$GLOBALS['hooks'][$n][]=$f;}
function add_filter(...$a){add_action(...$a);}
function apply_filters($n,$v,...$a){return $n==='wpml_current_language'?'es':$v;}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES);}
function esc_attr($v){return esc_html($v);}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function wp_enqueue_style($h,$url,...$a){$GLOBALS['styles'][$h]=$url;}
function wp_enqueue_script($h,$url,...$a){$GLOBALS['scripts'][$h]=$url;}
function wp_script_is($h,$s){global $case;return $s==='done'?$case==='already_done':isset($GLOBALS['scripts'][$h]);}
function wp_dequeue_script($h){unset($GLOBALS['scripts'][$h]);}
function wp_style_is($h,$s){return $s==='done'?isset($GLOBALS['done'][$h]):isset($GLOBALS['styles'][$h]);}
function wp_print_styles($hs){foreach($hs as $h){$GLOBALS['prints'][]=$h;$GLOBALS['done'][$h]=true;}}
function add_query_arg($k,$v,$url){return $url.'?'.$k.'='.$v;}
function wp_add_inline_style(...$a){}function wp_add_inline_script(...$a){}
function update_option(...$a){$GLOBALS['writes']++;}
class Customer_Messaging_Bridge{static function ready(){return true;}}
class Widget {public $classes=[];function get_settings($n){return 'side inquiry form';}function get_id(){return 'other';}function add_render_attribute($a,$b,$c){$this->classes[]=$c;}}
$root=WP_CONTENT_DIR.'/plugins/mad4b-experience/src/';
if($case==='legacy_loaded'){
    mkdir(WPMU_PLUGIN_DIR.'/portable-modules',0700,true);
    foreach(['347-mad4b-tour-inquiry-sidebar-sticky.php','350-mad4b-visitor-switchers-locale.php','343-mad4b-chatbotx-elementor-kit.php','344-mad4b-mobile-scroll-action.php','348-mad4b-fluent-phone-brand-and-dial.php'] as $name){
        $f=WPMU_PLUGIN_DIR.'/portable-modules/'.$name;
        file_put_contents($f,'<?php /* original owner fixture */');require $f;
    }
}
require $root.'shared/scope.php';
require $root.'presentation/bootstrap.php';require $root.'visitor/bootstrap.php';
function ck($v,$l){if(!$v)throw new RuntimeException($l);}
function invoke($hook){foreach($GLOBALS['hooks'][$hook]??[] as $f)call_user_func($f);}
invoke('init');
invoke('wp_enqueue_scripts');
if($case==='legacy_loaded'){
    ck(!class_exists('MAD4B_Tour_Inquiry_Sidebar_Sticky',false)
        && !class_exists('MAD4B_ChatbotX_Elementor_Kit',false)
        && !class_exists('MAD4B_Mobile_Scroll_Action',false)
        && !class_exists('MAD4B_Fluent_Phone_Brand_And_Dial',false)
        && !function_exists('mad4b_etg_switcher_locale_copy'),'legacy owner prevents canonical inclusion');
}else if(in_array($case,['off','wrong_env'],true)){
 ck(!$GLOBALS['scripts']&&!$GLOBALS['styles'],'disabled scope');
 ck(empty($GLOBALS['hooks']['do_shortcode_tag']),'switcher hooks disabled');
}else{
 ck(str_contains($GLOBALS['styles']['mad4b-chatbotx-elementor-kit']??'','/presentation/assets/'),'Chatbot CSS exists canonical only');
 ck(mad4b_etg_switcher_locale_copy()[0]==='País y pasaporte','Spanish labels');
 ck(str_contains($GLOBALS['scripts']['mad4b-fluent-phone-brand-and-dial']??'','/visitor/assets/'),'phone asset canonical');
 if($case==='tour'||$case==='property'){
  $w=new Widget;MAD4B_Tour_Inquiry_Sidebar_Sticky::identify($w);
  ck($w->classes===($case==='tour'?['mad4b-product-sticky-panel','mad4b-tour-inquiry-column']:['mad4b-product-sticky-panel']),'sidebar classes');
  MAD4B_Tour_Inquiry_Sidebar_Sticky::print_source_presentation_styles();
  MAD4B_Tour_Inquiry_Sidebar_Sticky::print_source_presentation_styles();
  ck($GLOBALS['prints']===($case==='tour'?['mad4b-tour-inquiry-sidebar-sticky','mad4b-sticky-hover-protection']:[]),'late CSS once');
 }
 if($case==='archive')ck(str_contains($GLOBALS['scripts']['mad4b-mobile-scroll-action']??'','viewport-v2.js'),'mobile v2');
 ob_start();invoke('wp_footer');$out=ob_get_clean();
 if($case==='home'){
  ck(!isset($GLOBALS['scripts']['mad4b-fluent-phone-brand-and-dial']),'phone dequeued');
  ck(str_contains($out,'mad4b-phone-helper-on-demand')&&str_contains($out,'/visitor/assets/')&&str_contains($out,'MutationObserver'),'canonical deferred loader');
 }else ck($out===''&&isset($GLOBALS['scripts']['mad4b-fluent-phone-brand-and-dial']),'normal phone behavior');
}
ck($GLOBALS['writes']===0,'no writes');
echo 'PASS '.$case."\n";
