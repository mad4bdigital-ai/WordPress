<?php
define('ABSPATH',__DIR__.'/');
$case=$argv[1]??'ordinary';
if($case==='strategy-first')define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
define('WPMU_PLUGIN_DIR',__DIR__.'/nonexistent-native-mu-fixture');
function post_type_exists($type){return in_array($type,['tour-rates','tours-and-activities','properties'],true);}
class WP_Error {function __construct(public string $code){}}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($n){return abs((int)$n);}
function sanitize_key($s){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$s));}
function maybe_unserialize($x){return $x;}
function get_post_type($i){return $GLOBALS['posts'][$i][0]??null;}
function get_post_status($i){return $GLOBALS['posts'][$i][1]??null;}
function get_post_meta($i,$k,$single){return $GLOBALS['meta'][$i][$k]??'';}
function get_the_title($i){return 'Item '.$i;}
function get_permalink($i){return '/item/'.$i;}
function get_the_post_thumbnail_url($i,$size){return false;}
function service_channel_allowed($type,$channel){return $GLOBALS['channels'][$type.':'.$channel]??true;}
function add_filter(...$a){$GLOBALS['registered_hooks'][]=$a[0];}
function add_action($hook,$cb,$priority=10){$GLOBALS['actions'][$hook][$priority][]=$cb;}
function run_optional_loader(){
 check(count($GLOBALS['actions']['plugins_loaded'][13]??[])===1,'optional reader scheduled after strategy');
 foreach($GLOBALS['actions']['plugins_loaded'][13] as $cb)$cb();
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$c='MAD4B_Company_Runtime_Capability_Contract_V1';
$GLOBALS['posts']=[1=>['tour-rates','publish'],2=>['tours-and-activities','publish'],3=>['properties','publish'],4=>['properties','draft'],5=>['attachment','inherit']];
$GLOBALS['meta']=[1=>['related_tour_id'=>'2','has_properties'=>'1','related_properties_id'=>['3','4','5','3']],2=>['tour_mode'=>'package']];
$expected_mode=$case==='strategy-first'?'presentation':'disabled';
check($c::runtime_mode()===$expected_mode,'mode starts unchanged');
if($case==='foreign-owner'){
 function shared_product_optional_tour_ids_for_tour($parent){return [];}
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/extra-quote-readonly-runtime-v1.php';
 run_optional_loader();
 check($c::load_optional_tour_relations_readonly()==='provider_owner_conflict','foreign owner preserved');
 check($c::load_rate_related_options_readonly()==='provider_owner_conflict','foreign owner not mixed with related group');
 check(!function_exists('shared_product_allowed_optional_tour_ids')&&!function_exists('shared_product_tour_context')&&!function_exists('shared_product_rate_related_options'),'no partial provider load');
 check(empty($GLOBALS['registered_hooks']),'no search hooks');
 echo "FOREIGN_OWNER_CONFLICT: PASS 5 cases\n";exit;
}
if(in_array($case,['preview-first','strategy-first'],true)){
 require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/extra-quote-readonly-runtime-v1.php';
 check(!function_exists('shared_product_tour_context'),'strategy context not loaded prematurely');
 if($case==='strategy-first'){
  check($c::load_presentation_preview_group()==='symbols_available','original preview group loads at priority 12');
  check(function_exists('shared_product_strategy_quote')&&function_exists('shared_product_tour_context'),'strategy group preserved');
 }
 run_optional_loader();
 $source=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/optional-tour-relations-readonly.php';
 foreach(['shared_product_optional_tour_ids_for_tour','shared_product_allowed_optional_tour_ids'] as $symbol){
  check(function_exists($symbol)&&realpath((new ReflectionFunction($symbol))->getFileName())===realpath($source),'single source owner '.$symbol);
 }
 check($c::load_optional_tour_relations_readonly()==='existing_owner','optional reader reused');
 check(!function_exists('shared_product_rate_related_options'),'no unrelated adapter before explicit loading');
}

check($c::load_rate_related_options_readonly()==='symbols_available','native data readers available');
check($c::runtime_mode()===$expected_mode,'mode unchanged');
check(empty($GLOBALS['registered_hooks']),'no search hooks installed');
$r=shared_product_rate_related_options(1);
check(!is_wp_error($r)&&array_column($r['properties'],'id')===[3],'typed published property only');
check($r['status']==='related_options_only_inventory_and_prices_not_confirmed','no quote authority');
$GLOBALS['channels']['properties:tour_component']=false;
check(shared_product_rate_related_options(1)['properties']===[],'service channel honored');
$GLOBALS['channels']['properties:tour_component']=true;
$GLOBALS['channels']['properties:standalone']=false;
check(shared_product_rate_related_options(1)['properties'][0]['url']==='','standalone channel honored');
$GLOBALS['meta'][1]['related_tour_id']='5';
check(shared_product_rate_related_options(1)->code==='invalid_related_tour','invalid parent rejected');
$GLOBALS['meta'][1]['related_tour_id']='2';$GLOBALS['meta'][2]['tour_mode']='';
check(shared_product_rate_related_options(1)->code==='tour_mode_unconfigured','missing mode rejected');
check($c::load_rate_related_options_readonly()==='existing_owner','idempotent owner reuse');
$GLOBALS['meta'][2]['tour_mode']='package';$GLOBALS['meta'][2]['tour_extras_status']='1';
$GLOBALS['posts'][6]=['tours-and-activities','publish'];$GLOBALS['meta'][6]=['tour_mode'=>'activity','tour_public_status'=>'1'];
$GLOBALS['meta'][2]['tour_optional_extras']=['6','6'];
check(shared_product_optional_tour_ids_for_tour(2)===[6]&&shared_product_allowed_optional_tour_ids(1)===[6],'direct and rate optional allowlist parity');
$GLOBALS['meta'][6]['tour_public_status']='0';
check(shared_product_optional_tour_ids_for_tour(2)->code==='optional_tour_not_public'&&shared_product_allowed_optional_tour_ids(1)->code==='optional_tour_not_public','same public status guard');
$GLOBALS['meta'][6]['tour_public_status']='1';$GLOBALS['meta'][6]['tour_mode']='package';
check(shared_product_optional_tour_ids_for_tour(2)->code==='invalid_optional_tour_mode','invalid mode rejected');
echo 'NATIVE_RATE_RELATED_OPTIONS_READER: PASS '.($case==='strategy-first'?22:($case==='preview-first'?20:14))." cases\n";
