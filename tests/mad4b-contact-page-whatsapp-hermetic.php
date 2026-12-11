<?php
define('ABSPATH',__DIR__);
function add_action(...$a){}function shortcode_atts($defaults,$attrs,$tag=''){return array_merge($defaults,$attrs);}function get_option($key,$default=[]){return $GLOBALS['options'][$key]??$default;}function apply_filters($hook,$value,...$a){return $value;}function esc_url_raw($s,$schemes){return in_array(parse_url($s,PHP_URL_SCHEME),$schemes,true)?$s:'';}function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}function esc_attr($s){return esc_html($s);}function esc_url($s){return esc_html($s);}function check($ok,$label){if(!$ok)throw new RuntimeException($label);}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/425-mad4b-contact-page-dynamic.php';
$c='MAD4B_Contact_Page_Dynamic';$GLOBALS['options']=['contact-and-help-info'=>['site_whatsapp_num'=>'+20 (123) 456-7890','site_wa_tel_link'=>'tel:+201234567890']];$before=$GLOBALS['options'];
check(str_contains($c::field(['field'=>'whatsapp']),'href="https://wa.me/201234567890"'),'WhatsApp canonical link');check(str_contains($c::field(['field'=>'phone']),'href="tel:+201234567890"'),'telephone independent');check($GLOBALS['options']===$before,'read only');
$GLOBALS['options']['contact-and-help-info']['site_wa_tel_link']='https://example.invalid/';check(str_contains($c::field(['field'=>'whatsapp']),'https://wa.me/201234567890'),'ignore unrelated phone URL');
foreach(['','abc123456789','01234567890','1234567','1234567890123456'] as $v){$GLOBALS['options']['contact-and-help-info']['site_whatsapp_num']=$v;check($c::field(['field'=>'whatsapp'])==='','invalid number omitted');}
echo 'PASS WhatsApp canonical URL, separate phone, read-only options, invalid numbers'.PHP_EOL;
