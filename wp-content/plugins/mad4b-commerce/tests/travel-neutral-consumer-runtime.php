<?php
// Standalone fixture: exercises actual public resolver without WordPress or DB.
define('ABSPATH','/fixture/');
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
$mode=$argv[1]??'';
if(!in_array($mode,['canonical','legacy','both','missing'],true))exit(2);
function add_action($tag,$cb,$priority=10){$GLOBALS['hooks'][$tag][$priority][]=$cb;}
function add_shortcode($tag,$cb){$GLOBALS['shortcodes'][$tag]=$cb;}
function get_post_type($id){return 'tours-and-activities';}
function get_post_status($id){return 'publish';}
function is_wp_error($v){return false;}
function get_woocommerce_currency(){return 'USD';}
function pricing_currency_convert($amount,$from,$to){return $from===$to?(float)$amount:null;}
if(in_array($mode,['canonical','both'],true)){
 class Travel_Tour_Rate_Display {
  static function resolve($id,$day){return ['source'=>'simple','rates'=>[['price'=>125,'currency'=>'USD']]];}
 }
}
if(in_array($mode,['legacy','both'],true)){
 class ETG_Tour_Rate_Display {
  static function resolve($id,$day){return ['source'=>'simple','rates'=>[['price'=>100,'currency'=>'USD']]];}
 }
}
require dirname(__DIR__).'/modules/commerce/local-tour-public-price-v1.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
$r=shared_lab_tour_price_resolve_uncached(1,'2027-01-01');
if($mode==='missing'){
 check($r===['status'=>'unavailable','reason'=>'retail_source_unavailable'],'missing_provider_unavailable');
}else{
 check($r['status']==='available'&&$r['best']['final']===($mode==='legacy'?100.0:125.0),'expected_provider_'.$mode);
}
foreach($GLOBALS['hooks']['init'][70] as $cb)$cb();
check($GLOBALS['shortcodes']['travel_dynamic_tour_price']===$GLOBALS['shortcodes']['etg_dynamic_tour_price'],'same_shortcode_renderer_'.$mode);
