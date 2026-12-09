<?php
define('ABSPATH', __DIR__);
function home_url($path){return 'https://main.example'.$path;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function has_filter($hook){return $GLOBALS['wpml']?10:false;}
function get_option($key,$default=[]){return $GLOBALS['settings'];}
require __DIR__.'/../includes/class-mad4b-scp-locale-experience-alerts.php';
$c='MAD4B_SCP_Locale_Experience_Alerts';
$GLOBALS['wpml']=true;
$GLOBALS['settings']=['language_negotiation_type'=>2,'language_domains'=>[
'es'=>'https://es.example','fr'=>'fr.example','de'=>'https://de.example/',
'bad'=>'https://user@foreign.example','port'=>'https://foreign.example:8443',
'path'=>'https://foreign.example/path','http'=>'http://foreign.example','ip'=>'https://127.0.0.1',
'internal'=>'https://admin.internal','query'=>'https://foreign.example/?a=b']];
$expected=['https://de.example','https://es.example','https://fr.example','https://main.example'];
if($c::trusted_browser_origins()!==$expected)throw new RuntimeException('domain registry mismatch');
$method=new ReflectionMethod($c,'local_url');
foreach(['https://es.example/tour/'=>true,'https://main.example/'=>true,'https://foreign.example/'=>false,'https://es.example:8443/'=>false,'https://user@es.example/'=>false,'http://es.example/'=>false] as $url=>$want){
 if($method->invoke(null,$url)!==$want)throw new RuntimeException($url);
}
$GLOBALS['settings']['language_negotiation_type']=1;
if($c::trusted_browser_origins()!==['https://main.example'])throw new RuntimeException('directory mode');
$GLOBALS['settings']['language_negotiation_type']=2;$GLOBALS['wpml']=false;
if($c::trusted_browser_origins()!==['https://main.example'])throw new RuntimeException('WPML disabled');
echo "browser-wpml-origin-runtime: PASS\n";

/* Public routes are resolved by registered type, not business taxonomy. */
$GLOBALS['wpml']=true;
$GLOBALS['settings']['language_negotiation_type']=2;
$GLOBALS['fixture_language']='en';
$GLOBALS['fixture_switches']=[];
$GLOBALS['fixture_posts']=[
    11=>['type'=>'product','status'=>'publish','slug'=>'translated-product'],
    12=>['type'=>'article','status'=>'publish','slug'=>'translated-article'],
    13=>['type'=>'internal_listing','status'=>'publish','slug'=>'listing'],
    14=>['type'=>'article','status'=>'draft','slug'=>'draft'],
    15=>['type'=>'private_type','status'=>'publish','slug'=>'private'],
    16=>['type'=>'article','status'=>'publish','slug'=>'localized-article'],
    17=>['type'=>'product','status'=>'publish','slug'=>'failure'],
];
function get_post_status($id){return $GLOBALS['fixture_posts'][$id]['status']??false;}
function get_post_type($id){return $GLOBALS['fixture_posts'][$id]['type']??false;}
function get_post_type_object($type){return (object)['publicly_queryable'=>$type!=='private_type'];}
function get_post_field($field,$id){return $GLOBALS['fixture_posts'][$id]['slug']??'';}
function get_permalink($id){
    if($id===17&&$GLOBALS['fixture_language']==='es')throw new RuntimeException('fixture permalink failure');
    $host=$GLOBALS['fixture_language']==='es'?'https://es.example':'https://main.example';
    return $host.'/catalog/'.get_post_field('post_name',$id).'/';
}
function apply_filters($hook,$value,...$args){
    if($hook==='wpml_element_language_code')return 'es';
    if($hook==='wpml_current_language')return $GLOBALS['fixture_language'];
    if($hook==='wpml_permalink'){
        if(strpos($value,'localized-article')!==false)return 'https://es.example/catalog/wrong-slug/';
        return strpos($value,'translated-article')!==false?'':'https://es.example/?p=11';
    }
    return $value;
}
function do_action($hook,...$args){
    if($hook==='wpml_switch_language'){
        $GLOBALS['fixture_language']=$args[0];$GLOBALS['fixture_switches'][]=$args[0];
    }
}
function get_sample_permalink($id){return ['https://es.example/catalog/%postname%/','localized-article'];}
class MAD4B_SCP_Content_Readiness_Alerts {
    public static function browser_is_definition_post_type($type){return $type==='internal_listing';}
}
function route_check($actual,$expected,$label){
    if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));
}
route_check($c::browser_public_post_permalink(11),'https://es.example/catalog/translated-product/','public product query fallback');
route_check($c::browser_public_post_permalink(12),'https://es.example/catalog/translated-article/','public article empty fallback');
route_check($GLOBALS['fixture_language'],'en','language restored after fallback');
route_check($c::browser_public_post_permalink(13),null,'internal definition excluded despite queryable flag');
route_check($c::browser_public_post_permalink(14),null,'draft excluded');
route_check($c::browser_public_post_permalink(15),null,'private type excluded');
route_check($c::browser_public_post_permalink(16),'https://es.example/catalog/localized-article/','native sample postname corrected');
route_check($GLOBALS['fixture_language'],'en','language restored after native sample');
try{$c::browser_public_post_permalink(17);throw new LogicException('expected exception');}
catch(RuntimeException $e){route_check($e->getMessage(),'fixture permalink failure','native failure propagated');}
route_check($GLOBALS['fixture_language'],'en','language restored on exception');
$GLOBALS['wpml']=false;
route_check($c::browser_public_post_permalink(11),'https://main.example/catalog/translated-product/','WPML absent uses native URL');
echo "PUBLIC_PERMALINK_SITE_NEUTRALITY: PASS (generic types, definition exclusions, slug, context restoration)\n";
