<?php
define('ABSPATH',__DIR__.'/');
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
require dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$c='MAD4B_Company_Runtime_Capability_Contract_V1';
$GLOBALS['posts']=[1=>['tour-rates','publish'],2=>['tours-and-activities','publish'],3=>['properties','publish'],4=>['properties','draft'],5=>['attachment','inherit']];
$GLOBALS['meta']=[1=>['related_tour_id'=>'2','has_properties'=>'1','related_properties_id'=>['3','4','5','3']],2=>['tour_mode'=>'package']];
check($c::runtime_mode()==='disabled','mode starts disabled');
check($c::load_rate_related_options_readonly()==='symbols_available','native data readers available');
check($c::runtime_mode()==='disabled','mode unchanged');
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
echo "NATIVE_RATE_RELATED_OPTIONS_READER: PASS 11 cases\n";
