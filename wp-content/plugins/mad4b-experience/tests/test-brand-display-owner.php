<?php
/** Isolated read-only rendering contract. */
define('ABSPATH',__DIR__.'/');
define('WP_PLUGIN_DIR',dirname(__DIR__,2));
$case=$argv[1]??'active_missing';
$GLOBALS['hooks']=[];$GLOBALS['case']=$case;
class MAD4B_Presentation_Experience {
    public static function enabled($feature){return $feature==='company-brand-context'&&$GLOBALS['case']!=='disabled';}
}
function add_action($h,$fn,$p=10,$args=1){$GLOBALS['hooks'][$h][$p][]=$fn;}
function add_filter($h,$fn,$p=10,$args=1){add_action($h,$fn,$p,$args);}
function add_shortcode($h,$fn){}
function get_option($k,$default=false){
    if($k==='active_plugins')return $GLOBALS['case']==='inactive'?[]:['mad4b-platform/mad4b-platform.php'];
    if($k==='look-and-feel')return ['mad4b_brand_logo_media'=>71,'mad4b_brand_logo_inverse_media'=>72];
    if($k==='elementor_active_kit')return 5;
    return $default;
}
function get_site_option($k,$default=[]){return $default;}
function get_post_type($id){return in_array($id,[71,72,90],true)?'attachment':null;}
function get_post_mime_type($id){return 'image/png';}
function wp_get_attachment_url($id){return 'https://fixture.invalid/media/'.$id.'.png';}
function get_post_meta($id,$key,$single){return $key==='_elementor_page_settings'?['site_description'=>'Local tagline']:[];}
function get_current_blog_id(){return 1;}
function apply_filters($key,$value,...$args){return $value;}
function did_action($hook){return 0;}
function do_action(...$args){}
function is_admin(){return false;}
function is_user_logged_in(){return false;}
function wp_doing_ajax(){return false;}
function sanitize_text_field($x){return $x;}
function get_bloginfo($key){return $key==='name'?'Local Company':'Local tagline';}
function esc_url_raw($x){return $x;}
function esc_url($x){return $x;}
function esc_html($x){return htmlspecialchars($x,ENT_QUOTES);}
function esc_attr($x){return esc_html($x);}
function home_url($p='/'){return 'https://fixture.invalid'.$p;}
function wp_get_attachment_image($id,$size,$icon,$attrs){return '<img data-fixture-id="'.$id.'">';}
if($case==='existing'){function company_brand_context():array{return ['media_ids'=>['logo_inverse'=>90],'preview'=>true];}}
$dir=dirname(__DIR__).'/src/presentation/modules';
require $dir.'/372-mad4b-footer-look-feel.php';
require $dir.'/375-mad4b-native-company-brand-context.php';
$hooks=$GLOBALS['hooks']['plugins_loaded']??[];ksort($hooks);
foreach($hooks as $items)foreach($items as $fn)$fn();
$html=MAD4B_Footer_LookFeel::brand();
$again=MAD4B_Footer_LookFeel::brand();
$expected=match($case){'existing'=>90,'disabled'=>null,default=>72};
if($expected===null){
    if(!str_contains($html,'mad4b-footer-wordmark')||str_contains($html,'data-fixture-id'))throw new RuntimeException('disabled feature used');
}elseif(!str_contains($html,'data-fixture-id="'.$expected.'"'))throw new RuntimeException('incorrect displayed logo');
if($html!==$again||!str_contains($html,'Local tagline'))throw new RuntimeException('render behavior drift');
if($case==='active_missing'){
    if(!function_exists('company_brand_context'))throw new RuntimeException('actual native provider missing despite absent legacy capability');
    if((new ReflectionFunction('company_brand_context'))->getFileName()!==$dir.'/375-mad4b-native-company-brand-context.php')throw new RuntimeException('wrong native owner');
    if(count($GLOBALS['hooks']['updated_option'][55]??[])!==1)throw new RuntimeException('cache setup not idempotent');
}
if($case==='existing'&&company_brand_context()['preview']!==true)throw new RuntimeException('existing provider changed');
echo 'PASS '.$case.PHP_EOL;
