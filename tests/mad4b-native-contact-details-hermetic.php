<?php
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];$GLOBALS['shortcodes']=[];$GLOBALS['options']=[];$GLOBALS['lang']='fr';
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_shortcode($tag,$cb){$GLOBALS['shortcodes'][$tag]=$cb;}
function shortcode_exists($tag){return isset($GLOBALS['shortcodes'][$tag]);}
function get_option($n,$d=[]){return $GLOBALS['options'][$n]??$d;}
function apply_filters($h,$v,...$args){if($h==='wpml_current_language')return $GLOBALS['lang'];return $v;}
function sanitize_text_field($s){return trim(strip_tags($s));}
function sanitize_email($s){return filter_var($s,FILTER_SANITIZE_EMAIL);}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}
function wp_parse_url($s){return parse_url($s);}
function esc_url_raw($s,$schemes){return in_array(parse_url($s,PHP_URL_SCHEME),$schemes,true)?$s:'';}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
function check($v,$m){if(!$v)throw new RuntimeException($m);}
if($case==='legacy'){
 class MAD4B_Contact_Page_Dynamic {
  public static function field($a){return 'LEGACY_'.$a['field'];}
 }
}
if($case==='existing')$GLOBALS['shortcodes']['mad4b_contact_details']='original';
require $root.'/modules/presentation/contact/public-details.php';
foreach($GLOBALS['hooks']['init'] as $cb){$cb();$cb();}
if($case==='existing'){
 check($GLOBALS['shortcodes']['mad4b_contact_details']==='original','preserve original shortcode');
}elseif($case==='legacy'){
 check(str_contains(MAD4B_Native_Contact_Details_V1::render(),'LEGACY_address'),'prefer original renderer');
}else{
 check(shortcode_exists('mad4b_contact_details'),'register shortcode without MU');
 check(MAD4B_Native_Contact_Details_V1::render()==='','no invented data');
 check(MAD4B_Native_Contact_Details_V1::readiness()['configured_count']===0,'empty readiness');
 $GLOBALS['options']=['contact-and-help-info'=>['site_location_address'=>'Local & Office','site_email'=>'public@example.invalid','site_whatsapp_num'=>'+201234567890','site_location_address_link'=>'https://example.invalid/map'],'look-and-feel'=>['contact_page_office_hours'=>'09:00–17:00']];
 $before=$GLOBALS['options'];
 $html=MAD4B_Native_Contact_Details_V1::render();
 check(str_contains($html,'Local &amp; Office'),'local address escaped');
 check(str_contains($html,'mailto:public@example.invalid'),'public email');
 check(str_contains($html,'tel:+201234567890'),'phone link');
 check(str_contains($html,'https://wa.me/201234567890'),'whatsapp link');
 check(str_contains($html,'Horaires'),'localized label');
 check(MAD4B_Native_Contact_Details_V1::readiness()['configured_count']===6,'six fields');
 check(!str_contains(json_encode(MAD4B_Native_Contact_Details_V1::readiness()),'public@example.invalid'),'no values in diagnostic');
 check($before===$GLOBALS['options'],'options unchanged');
 $GLOBALS['options']['contact-and-help-info']['site_location_address_link']='javascript:bad';
 $GLOBALS['options']['contact-and-help-info']['site_whatsapp_num']='invalid';
 $GLOBALS['options']['contact-and-help-info']['site_email']='invalid';
 $GLOBALS['options']['look-and-feel']['contact_page_office_hours']='';
 $r=MAD4B_Native_Contact_Details_V1::readiness();
 check($r['configured_count']===1,'invalid and missing fields omitted');
 check(!str_contains(MAD4B_Native_Contact_Details_V1::render(),'javascript:'),'unsafe map rejected');
 $GLOBALS['options']=['contact-and-help-info'=>['support_chat_url'=>'https://example.invalid/chat']];
 check(MAD4B_Native_Contact_Details_V1::render()==='','chat does not imply public contact details');
}
echo "PASS $case\n";
