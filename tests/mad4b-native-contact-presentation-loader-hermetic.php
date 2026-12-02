<?php
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];$GLOBALS['shortcodes']=[];$GLOBALS['options']=[];$GLOBALS['language']='es';
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_shortcode($tag,$cb){$GLOBALS['shortcodes'][$tag]=$cb;}
function shortcode_exists($tag){return isset($GLOBALS['shortcodes'][$tag]);}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='init');}
function is_admin(){return false;}
function get_option($name,$default=[]){return $GLOBALS['options'][$name]??$default;}
function apply_filters($h,$v,...$args){return $h==='wpml_current_language'?$GLOBALS['language']:$v;}
function sanitize_text_field($s){return strip_tags($s);}
function get_bloginfo($key){return 'Fixture Travel';}
function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES);}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function shortcode_atts($d,$a,$tag=''){return array_merge($d,array_intersect_key($a,$d));}
function check($ok,$reason){if(!$ok)throw new RuntimeException($reason);}
if($case==='existing_title')$GLOBALS['shortcodes']['mad4b_contact_title']='original_delivery';
if($case==='existing')require $root.'/modules/presentation/contact/premium-fields.php';
if($case==='partial')$GLOBALS['shortcodes']['mad4b_contact_copy']='other';
require $root.'/includes/class-mad4b-native-contact-presentation-loader.php';
MAD4B_Native_Contact_Presentation_Loader_V1::boot();
$expected=['native'=>'loaded','existing_title'=>'loaded','existing'=>'existing_owner','partial'=>'partial_existing_owner','late'=>'registration_already_completed','missing'=>'file_missing'][$case];
check(MAD4B_Native_Contact_Presentation_Loader_V1::status()===$expected,'owner status');
if(in_array($case,['native','existing','existing_title'],true)){
    MAD4B_Native_Contact_Presentation_Loader_V1::boot();
    check(count($GLOBALS['hooks']['init']??[])===1,'one init owner');
    foreach($GLOBALS['hooks']['init'] as $cb)$cb();
    $keys=array_keys($GLOBALS['shortcodes']);sort($keys);
    check($keys===['mad4b_contact_benefit','mad4b_contact_copy','mad4b_contact_media','mad4b_contact_title'],'exact public presentation shortcodes');
    if($case==='existing_title')check($GLOBALS['shortcodes']['mad4b_contact_title']==='original_delivery','preserve original title owner');
    check(str_contains(MAD4B_Contact_Premium_Fields::title(['key'=>'contact_page_heading','tag'=>'h1']),'Contacto'),'translated title');
    check(MAD4B_Contact_Premium_Fields::title(['tag'=>'script'])==='','invalid title tag rejected');
    check(MAD4B_Contact_Premium_Fields::title(['key'=>'unknown'])==='','invalid title key rejected');
    $GLOBALS['options']['look-and-feel']['contact_page_heading']='<script>local</script>';
    check(str_contains(MAD4B_Contact_Premium_Fields::title(),'&lt;script&gt;'),'local title escaped');
    check(MAD4B_Contact_Premium_Fields::value('contact_page_hero_eyebrow')==='CONTACTA CON Fixture Travel','tenant brand');
    check(MAD4B_Contact_Premium_Fields::value('contact_page_benefit_2_desc')==='Habla con especialistas en viajes','neutral translated copy');
    $GLOBALS['options']['look-and-feel']['contact_page_hero_eyebrow']='<script>custom</script>';
    check(str_contains(MAD4B_Contact_Premium_Fields::copy(['key'=>'contact_page_hero_eyebrow']),'&lt;script&gt;'),'escaped local text');
    check(!shortcode_exists('mad4b_contact_form'),'delivery not installed');
}else check(empty($GLOBALS['hooks']),'unexpected hooks');
echo "PASS $case\n";
