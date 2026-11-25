<?php
// Source-reconciliation regression: provider failures must not break the switcher.
define('ABSPATH', __DIR__.'/');
$GLOBALS['fixture']=array();
class WP_Error {}
class WC_Countries {
 public function get_countries(){
  if(!empty($GLOBALS['fixture']['country_throw']))throw new RuntimeException('provider unavailable');
  return $GLOBALS['fixture']['countries']??array('EG'=>'Egypt');
 }
}
function WC(){return $GLOBALS['fixture']['woo']??null;}
function get_option($key,$default){return $GLOBALS['fixture']['settings']??$default;}
function get_woocommerce_currencies(){return $GLOBALS['fixture']['names']??array('USD'=>'US dollar');}
function get_woocommerce_currency_symbol($code){
 if(!empty($GLOBALS['fixture']['symbol_throw']))throw new RuntimeException('symbol unavailable');
 return $GLOBALS['fixture']['symbol']??'$';
}
function apply_filters($tag,$value,...$args){return $GLOBALS['fixture']['language']??$value;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
class MAD4B_SCP_Market_Profiles {
 public static function by_country($country,$language){
  if(!empty($GLOBALS['fixture']['market_throw']))throw new RuntimeException('market unavailable');
  return $GLOBALS['fixture']['market']??array('country'=>$country);
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-switcher-sources.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL: ".$label.PHP_EOL);exit(1);}}
$s=MAD4B_SCP_Switcher_Sources::class;
set_error_handler(static function($severity,$message){throw new ErrorException($message,0,$severity);});
check($s::valid_country('eg')==='EG','native country accepted');
check($s::valid_country(array('EG'))==='','nonstring country denied');
$GLOBALS['fixture']['countries']=new WP_Error();
check($s::countries()===array(),'invalid provider result fails soft');
$GLOBALS['fixture']['country_throw']=true;
check($s::countries()===array(),'country exception fails soft');
$GLOBALS['fixture']=array('language'=>new WP_Error());
check($s::current_language()==='','invalid language fails soft');
$GLOBALS['fixture']=array('settings'=>new WP_Error());
check($s::currencies()===array(),'invalid WCML settings fail soft');
$GLOBALS['fixture']=array('settings'=>array('currency_options'=>array('USD'=>array(),'bad'=>array())), 'names'=>new WP_Error(),'symbol_throw'=>true);
check($s::currencies()===array('USD'=>array('code'=>'USD','name'=>'USD','symbol'=>'USD')),'currency provider exception and invalid code contained');
$GLOBALS['fixture']=array('settings'=>array('currency_options'=>array('USD'=>array())), 'symbol'=>new WP_Error());
check($s::currencies()['USD']['symbol']==='USD','invalid currency symbol fails soft');
$GLOBALS['fixture']=array('market_throw'=>true);
check($s::approved_market('EG','en')===array(),'market exception fails soft');
$GLOBALS['fixture']=array('market'=>new WP_Error());
check($s::approved_market('EG','en')===array(),'invalid market result fails soft');
restore_error_handler();
echo "PASS: switcher native providers and 10 failure/validity cases".PHP_EOL;
