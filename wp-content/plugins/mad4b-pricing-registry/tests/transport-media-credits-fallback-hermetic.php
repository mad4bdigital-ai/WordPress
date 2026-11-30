<?php
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
function add_filter($name,$fn,...$rest){$GLOBALS['filters'][$name]=$fn;}
function add_action($name,$fn,...$rest){$GLOBALS['actions'][$name]=$fn;}
function apply_filters($name,$value){return 'en';}
function is_admin(){return $GLOBALS['admin']??false;}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES);}
function esc_attr($v){return esc_html($v);}
function esc_url($v){return esc_html($v);}
function get_option($name,$default=[]){return $GLOBALS['items']??$default;}
class FixtureDB {public $prefix='wp_';public function prepare($q,...$args){return $q;}public function get_var($q){return $GLOBALS['already_registered']??0;}}
$wpdb=new FixtureDB();
require dirname(__DIR__).'/includes/transport-media-credits.php';
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$c=MAD4B_Transport_Media_Credits_V1::class;
$GLOBALS['items']=[['label'=>'Fixture vehicle','author'=>'Fixture author','source'=>'https://example.invalid/image','license'=>'CC BY-SA 4.0']];
check(strpos($c::credits(),'Fixture author')!==false,'unreconciled published credit retained');
check(!isset($GLOBALS['actions']['wp_footer']),'no duplicate footer renderer');
$fn=$GLOBALS['filters']['mad4b/media_attribution/legacy_sections'];
check(count($fn(['existing']))===2,'canonical rights page includes legacy fallback');
$GLOBALS['already_registered']=1;
check($c::credits()===''&&$fn(['existing'])===['existing'],'canonical attribution not duplicated');
$GLOBALS['already_registered']=0;$GLOBALS['items'][0]['license']='unknown';
check($c::credits()==='','unverified license excluded');
$GLOBALS['items'][0]['license']='CC BY-SA 4.0';$GLOBALS['admin']=true;
check($c::credits()==='','public fallback not rendered in admin');
