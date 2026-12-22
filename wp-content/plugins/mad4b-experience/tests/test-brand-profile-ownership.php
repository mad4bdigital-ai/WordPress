<?php
/** Exercise the real profile owner, historical adapter and native resolver in independent processes. */
$mode=$argv[1]??'standalone';
if(!in_array($mode,['standalone','standalone-no-commerce','legacy-first','experience-first','native-first','late-standalone','missing','disabled','existing'],true))exit(2);
define('ABSPATH',__DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED',!in_array($mode,['disabled','standalone-no-commerce'],true));
define('DAY_IN_SECONDS',86400);
$plugins=dirname(__DIR__,2);
$tmp=$mode==='missing'?sys_get_temp_dir().'/mad4b-missing-brand-'.bin2hex(random_bytes(8)):null;
define('WP_PLUGIN_DIR',$tmp??$plugins);
$owner=$plugins.'/mad4b-experience/src/presentation/modules/company-brand-context.php';
$native=$plugins.'/mad4b-experience/src/presentation/modules/375-mad4b-native-company-brand-context.php';
$legacy=$plugins.'/mad4b-platform/modules/operations/company-brand-context.php';
$GLOBALS['hooks']=[];$GLOBALS['events']=[];$GLOBALS['mode']=$mode;
class MAD4B_Presentation_Experience {public static function enabled($f){return $f==='company-brand-context'&&$GLOBALS['mode']!=='disabled';}}
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][$p][]=$cb;}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function did_action($h){return $GLOBALS['did'][$h]??0;}
function do_action($h,...$args){$GLOBALS['did'][$h]=did_action($h)+1;$GLOBALS['events'][]=[$h,$args];$hooks=$GLOBALS['hooks'][$h]??[];ksort($hooks);foreach($hooks as $callbacks)foreach($callbacks as $cb)$cb(...$args);}
function get_option($k,$d=false){
    if($k==='look-and-feel'){
        if($GLOBALS['mode']==='native-first')return ['mad4b_brand_name'=>'Native Company','mad4b_brand_logo_media'=>71];
        return ['company_brand_profile'=>'custom','company_brand_name'=>'Local Company','company_brand_logo_default'=>71,'company_brand_logo_inverse'=>72,'company_brand_color_primary'=>'#112233'];
    }
    return $k==='home'?($GLOBALS['fixture_home']??'https://fixture.invalid'):$d;
}
function get_bloginfo($k){return 'Fixture Company';}
function wp_get_environment_type(){return 'production';}
function wp_doing_ajax(){return false;}
function wp_unslash($v){return $v;}
function wp_json_encode($v){return json_encode($v);}
function apply_filters($h,$v,...$args){return $v;}
function get_current_blog_id(){return $GLOBALS['fixture_blog']??1;}
function get_post_type($id){return in_array($id,[71,72],true)?'attachment':false;}
function get_post_mime_type($id){return 'image/png';}
function wp_get_attachment_url($id){$GLOBALS['fixture_media_reads']=($GLOBALS['fixture_media_reads']??0)+1;return 'https://fixture.invalid/media/'.$id.'.png';}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
function get_post_meta(...$args){return [];}
function sanitize_text_field($v){return trim($v);}
function esc_url_raw($v){return $v;}
function wp_salt($type){return 'test-only-nonce-salt';}
function is_admin(){return false;}
function is_user_logged_in(){return false;}
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
if($mode==='existing'){function company_brand_context():array{return ['provider'=>'external'];}}
if($mode==='legacy-first'||$mode==='missing'||$mode==='disabled')require $legacy;
if($mode==='missing'){
    check(!function_exists('company_brand_context'),'absent owner must not define fallback in Platform');
    check(($GLOBALS['events'][0][0]??'')==='mad4b/company_brand_context/hold','missing dependency diagnostic');
}else{
    if($mode==='late-standalone')do_action('plugins_loaded');
    require $native;if($mode!=='late-standalone')do_action('plugins_loaded');
    if(in_array($mode,['experience-first','native-first','existing','disabled'],true))require $legacy;
    if($mode==='disabled'){
        check(!function_exists('company_brand_context'),'disabled providers inert');
        check(!$GLOBALS['hooks'],'disabled hooks absent');
    }elseif($mode==='existing'){
        check(company_brand_context()===['provider'=>'external'],'existing provider preserved');
    }elseif($mode==='native-first'){
        check((new ReflectionFunction('company_brand_context'))->getFileName()===$native,'native provider not replaced by late legacy adapter');
        check(company_brand_context()['media_ids']['logo_default']===71,'native local media');
    }else{
        check((new ReflectionFunction('company_brand_context'))->getFileName()===$owner,'full Experience owner');
        check((new ReflectionClass('Company_Brand_Context_v1'))->getFileName()===$owner,'full class ownership');
        $c=company_brand_context();
        check($c['enabled']===true&&$c['profile']==='custom'&&$c['name']==='Local Company','configured profile parity');
        check($c['media_ids']['logo_inverse']===72&&$c['colors']['primary']==='#112233','local media and token parity');
        foreach(['template_redirect','get_site_icon_url','elementor/element_cache/unique_id','option_look-and-feel'] as $h){
            check(count(array_merge(...array_values($GLOBALS['hooks'][$h]??[])))===1,'single registration '.$h);
        }
        $params=company_brand_preview_parameters('wayfa',time()+600);
        if($mode==='standalone-no-commerce'){
            check(!company_brand_preview_parameters_valid($params),'existing preview admission not expanded');
            $_GET=$params;
            check(company_brand_context()['preview']===false&&company_brand_context()['profile']==='custom','local display independent; signed preview policy unchanged');
            require $legacy;
            check((new ReflectionFunction('company_brand_context'))->getFileName()===$owner,'legacy disabled does not replace local owner');
        }else{
        check(company_brand_preview_parameters_valid($params),'signed preview preserved');
        $invalid=$params;$invalid['company_brand_token']=str_repeat('0',64);
        check(!company_brand_preview_parameters_valid($invalid),'forged preview denied');
        $_GET=$params;
        check(company_brand_context()['preview']===true&&company_brand_context()['profile']==='wayfa','preview context preserved');
        $_GET=$invalid;
        check(company_brand_context()['preview']===false&&company_brand_context()['profile']==='custom','invalid preview cannot replace local profile');
        }
    }
}
if(function_exists('company_brand_normalize_option_media')){
    $input=['home_page_header_image'=>71,'unrelated'=>'original'];
    $first=company_brand_normalize_option_media($input);
    $reads=$GLOBALS['fixture_media_reads'];
    check($first['home_page_header_image']==='https://fixture.invalid/media/71.png','media normalized');
    check(company_brand_normalize_option_media($input)===$first&&$GLOBALS['fixture_media_reads']===$reads,'identical option reused');
    $changed=$input;$changed['home_page_header_image']=72;
    check(company_brand_normalize_option_media($changed)['home_page_header_image']==='https://fixture.invalid/media/72.png','changed option requalified');
    $changed['unrelated']='changed';
    check(company_brand_normalize_option_media($changed)['unrelated']==='changed','nonmedia change preserved');
    $reads=$GLOBALS['fixture_media_reads'];$GLOBALS['fixture_blog']=2;
    company_brand_normalize_option_media($changed);
    check($GLOBALS['fixture_media_reads']>$reads,'blog switch invalidates memo');
    $reads=$GLOBALS['fixture_media_reads'];$GLOBALS['fixture_home']='https://other.invalid';
    company_brand_normalize_option_media($changed);
    check($GLOBALS['fixture_media_reads']>$reads,'home change invalidates memo');
}
echo "PASS $mode\n";
