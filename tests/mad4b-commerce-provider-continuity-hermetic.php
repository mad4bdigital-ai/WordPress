<?php
// Standalone, no WordPress, HTTP or live writes.
// The dependency gate executes fixtures without arguments. Exercise every case.
if (!isset($argv[1])) {
    foreach (['facet','facet-present','destination-native','destination-legacy-deny','destination-missing','fx','fx-bad-required'] as $case) {
        $process=proc_open([PHP_BINARY,__FILE__,$case],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if (!is_resource($process) || proc_close($process)!==0) exit(1);
    }
    exit(0);
}
define('ABSPATH',__DIR__);define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';$core=$root.'/legacy-mu-tree/shared-product-core';$mode=$argv[1]??'fx';
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
function add_action(...$args){} function add_filter(...$args){}
if($mode==='facet'||$mode==='facet-present'){
 function get_woocommerce_currency(){return 'USD';}function apply_filters($h,$v){return $v;}function current_time($f){return '2026-12-11';}
 if($mode==='facet-present'){
  define('ARRAY_A','ARRAY_A');
  function shared_lab_tour_price_resolve($id){return ['status'=>'available','best'=>['final'=>$id===11?100:200],'currency'=>'USD'];}
  function pricing_currency_convert($amount,$from,$to){return $amount;}
  function get_posts($args){check($args['post_status']==='publish','published tours only');return [11,12];}
  function update_meta_cache($type,$ids){check($type==='post'&&$ids===[11,12],'request-local meta prime');}
  $GLOBALS['wpdb']=new class{public $postmeta='fixture_postmeta';function prepare($sql,$key){check(str_starts_with($sql,'SELECT ')&&$key==='related_tour_id','read-only relation scan');return $sql;}function get_results($sql,$format){return [['post_id'=>21,'meta_value'=>'11']];}};
 }else{function get_posts($args){throw new RuntimeException('catalog scan without provider');}}
 require $core.'/adapters/presentation-catalog-price-facet-v1.php';
 if($mode==='facet-present'){
  check(shared_presentation_catalog_price_facet_index_v1()===['valid'=>true,'quotes'=>[11=>100.0,12=>200.0],'currency'=>'USD'],'canonical quotes preserved');
  check(!isset($GLOBALS['mad4b_catalog_rate_lookup_v1']),'temporary relation map cleared');
 }else check(shared_presentation_catalog_price_facet_index_v1()===['valid'=>false,'quotes'=>[],'currency'=>'USD'],'absent resolver');
}elseif(str_starts_with($mode,'destination')){
 class WP_Term{} function get_term($id,$tax){return $id===1||$id===2?new WP_Term:null;}
 function get_term_meta($id,$key,$single){return $id===2?'0':'1';}
 if($mode!=='destination-missing'){function native_destination_activation_visible($id){return true;}}
 if($mode==='destination-legacy-deny'){function destinations_activation_allowed($id){return false;}}
 require $core.'/adapters/presentation-destination-commercial-listing-guard-v1.php';
 check(shared_presentation_destination_editorial_allowed_v1(1)===($mode==='destination-native'),'exact owner precedence');
 check(!shared_presentation_destination_editorial_allowed_v1(2),'private veto');check(!shared_presentation_destination_editorial_allowed_v1(3),'unknown term');
 check(!shared_presentation_destination_commercial_allowed_v1(1),'editorial never grants sale');
}else{
 $dir=sys_get_temp_dir().'/mad4b-fx-fixture-'.bin2hex(random_bytes(8));mkdir($dir,0700);mkdir($dir.'/currency-data',0700);define('WPMU_PLUGIN_DIR',$dir);define('HOUR_IN_SECONDS',3600);define('DAY_IN_SECONDS',86400);
 register_shutdown_function(static function()use($dir){foreach(glob($dir.'/currency-data/*')?:[] as $f)unlink($f);if(is_file($dir.'/currency-data/.refresh.lock'))unlink($dir.'/currency-data/.refresh.lock');rmdir($dir.'/currency-data');rmdir($dir);});
 class WP_Error{public function __construct(public $code,public $message){}} class MAD4B_SCP_Site_Profile{static function status(){return ['configured'=>true,'authority_ready'=>true,'same_origin_clone_protection'=>true,'deployment_binding_match'=>true,'origin_match'=>true,'environment_match'=>true,'environment'=>'staging','site_uuid'=>'fixture'];}}
 function wp_get_environment_type(){return 'staging';}function get_option($key,$default=[]){return $default;}function update_option(...$args){}function is_wp_error($x){return $x instanceof WP_Error;}function wp_remote_retrieve_response_code($r){return 200;}function wp_remote_retrieve_body($r){return json_encode($GLOBALS['entries']);}function wp_safe_remote_get($url,$args){return []; }function wp_json_encode($v,$flags){return json_encode($v,$flags);}
 require $core.'/pricing/currency-provider.php';require $root.'/modules/compat/pricing-fx-auto-refresh.php';
 $file=$dir.'/currency-data/public-rates.json';check(mad4b_fx_snapshot_file()===$file,'canonical writer path');check(pricing_public_fx_snapshot()===null,'missing snapshot fails closed');
 $old=['base'=>'USD','fetched_at'=>gmdate('c'),'rates'=>['USD'=>1,'EUR'=>0.9,'EGP'=>50,'GBP'=>0.8]];file_put_contents($file,json_encode($old));check(pricing_public_fx_rate('USD','EGP')===50.0,'same live file as writer');
 $old['fetched_at']=gmdate('c',time()-3*DAY_IN_SECONDS);file_put_contents($file,json_encode($old));check(pricing_public_fx_snapshot()===null,'stale snapshot denied');
 $rows=['EUR'=>0.9,'EGP'=>50,'GBP'=>0.8,'CAD'=>1.4,'AUD'=>1.5,'NZD'=>1.6,'JPY'=>150,'CHF'=>0.9,'CNY'=>7.2,'INR'=>80,'SEK'=>10,'NOK'=>10,'DKK'=>7,'PLN'=>4,'CZK'=>23,'HUF'=>400,'RON'=>4.5,'BRL'=>5,'MXN'=>18,'ZAR'=>18,'USDC'=>1];if($mode==='fx-bad-required')$rows['EGP']=0;
 $GLOBALS['entries']=[];foreach($rows as $quote=>$rate)$GLOBALS['entries'][]=['base'=>'USD','quote'=>$quote,'rate'=>$rate,'date'=>gmdate('Y-m-d')];
 $before=file_get_contents($file);$res=mad4b_fx_refresh();if($mode==='fx-bad-required'){check(is_wp_error($res),'invalid required rejected');check(file_get_contents($file)===$before,'invalid feed preserves snapshot');}else{check(!is_wp_error($res)&&$res['status']==='updated','extended symbol tolerated');$data=pricing_public_fx_snapshot();check(is_array($data)&&!isset($data['rates']['USDC']),'extended symbol excluded');check(pricing_public_fx_rate('USD','EGP')===50.0,'fresh data read immediately');}
}
echo 'PASS '.$mode.PHP_EOL;
