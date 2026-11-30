<?php
define('ABSPATH','/fixture/');
$GLOBALS['actions']=[];$GLOBALS['filters']=[];$GLOBALS['shortcodes']=[];$GLOBALS['routes']=[];
class WP_Error {public function __construct(public $code,public $message){}}
function is_wp_error($x){return $x instanceof WP_Error;}
function add_action($tag,$cb,$priority=10,$argc=1){$GLOBALS['actions'][$tag][]=$cb;}
function add_filter($tag,$cb,$priority=10,$argc=1){$GLOBALS['filters'][$tag][]=$cb;}
function add_shortcode($tag,$cb){$GLOBALS['shortcodes'][$tag]=$cb;}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$ns.$path]=$args;}
function current_user_can($cap){return $GLOBALS['allowed']&&$cap==='manage_woocommerce';}
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
require dirname(__DIR__).'/woocommerce-travel-bridge.php';
foreach(['WooCommerce_Bridge','Rate_Domain','Safe_Formula','Supplier_Repricing','Tour_Rate_Display','Season_Calendar','Rate_Period_Mode','Internal_Rate_Store'] as $suffix){
 check(is_a('ETG_'.$suffix,'Travel_'.$suffix,true),'alias_'.$suffix);
}
foreach(['supplier-repricing','tour-rate-display','season-calendar','rate-period-mode','internal-rate-store'] as $suffix){
 require_once dirname(__DIR__).'/includes/class-etg-'.$suffix.'.php';
}
check(count($GLOBALS['actions']['plugins_loaded'])===1&&count($GLOBALS['actions']['init'])===2,'no_duplicate_hooks');
check(count($GLOBALS['filters']['booking_experience_supplier_pricing_callback'])===1,'single_pricing_provider');
$cb=$GLOBALS['filters']['booking_experience_supplier_pricing_callback'][0];
check($cb(null)===[Travel_Supplier_Repricing::class,'propose']&&$cb('existing')==='existing','neutral_provider_existing_preserved');
check($GLOBALS['shortcodes']['travel_dynamic_tour_price']===$GLOBALS['shortcodes']['etg_dynamic_tour_price'],'shortcode_compatibility');
Travel_WooCommerce_Bridge::init();
($GLOBALS['actions']['rest_api_init'][0])();
$a=$GLOBALS['routes']['travel-commerce/v1/status'];$b=$GLOBALS['routes']['etg-commerce/v1/status'];
check($a===$b&&$a['methods']==='GET','rest_same_read_only_handler');
$GLOBALS['allowed']=false;check(!$a['permission_callback']()&&!$b['permission_callback'](),'rest_denied_unchanged');
$GLOBALS['allowed']=true;check($a['permission_callback']()&&$b['permission_callback'](),'rest_permission_parity');
check(Travel_Safe_Formula::calculate('base*travelers',['base'=>12.5,'travelers'=>2])===25.0,'formula_unchanged');
check(is_wp_error(Travel_Safe_Formula::calculate('base/0',['base'=>10])),'formula_error_unchanged');
$r=Travel_Supplier_Repricing::propose(['supplier_sku'=>'fixture','currency'=>'USD','travel_date'=>'2027-01-01','cost'=>100],[['id'=>'fixture','kind'=>'markup_percent','value'=>10]]);
check($r['proposed_sell_price']===110.0&&$r['published']===false,'supplier_preview_unchanged');
