<?php
// Real source owners with hermetic WP hooks and tenant-local data.
define('ABSPATH','/isolated/');
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
$mode=$argv[1]??'presentation';
if(in_array($mode,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if(in_array($mode,['presentation','conflict'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
$GLOBALS['hooks']=[];$GLOBALS['opts']=[];$GLOBALS['meta']=[];$GLOBALS['terms']=[];$GLOBALS['device']='desktop';
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function apply_filters($h,$v,...$args){return $h==='mad4b/policy_registry/device'?$GLOBALS['device']:$v;}
function do_action(...$args){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function get_post_meta($id,$k,$single){return $GLOBALS['meta'][$id][$k]??'';}
function get_term_meta($id,$k,$single){return $GLOBALS['terms'][$id][$k]??'';}
function get_post_type($id){return $id===8?'tour-rates':($id===9?'property-rates':'tours-and-activities');}
function has_filter($h){return false;}
function wp_json_encode($x,$f=0){return json_encode($x,$f);}
function wp_is_mobile(){return $GLOBALS['device']==='mobile';}
function absint($x){return abs((int)$x);}
function sanitize_key($x){return preg_replace('/[^a-z0-9_-]/','',strtolower($x));}
function get_queried_object_id(){return 11;}
class WP_Post {public function __construct(public $ID){}}
class WP_Term {public function __construct(public $term_id){}}
function jet_engine(){return (object)['listings'=>(object)['data'=>new class {function get_current_object(){return $GLOBALS['current']??new WP_Post(11);}}]];}
function mad4b_secondary_grid_lazy_eligible($settings){return $GLOBALS['proof']??false;}
function ck($v,$msg){if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
if(($argv[2]??'')==='legacy') {
    // Emulate the actual previous MU class loaded first; it remains sole owner.
    if(is_file(dirname(__DIR__).'/legacy.php'))require dirname(__DIR__).'/legacy.php';
    else {
        class MAD4B_Company_Adaptive_Controls {}
        add_filter('jet-engine/listing/grid/is_lazy_load','fixture_legacy_decision',90,2);
        add_filter('jet-engine/listing/grid/is_lazy_load','fixture_legacy_parent',999,2);
        add_action('admin_menu','fixture_legacy_menu');
    }
}
require dirname(__DIR__).'/wp-content/mu-plugins/mad4b-company-policy-registry-v2.php';
require WP_PLUGIN_DIR.'/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
$contract=MAD4B_Company_Runtime_Capability_Contract_V1::class;
$policy=MAD4B_Company_Adaptive_Controls::class;
if(($argv[2]??'')==='legacy'){
    ck(!defined('MAD4B_Company_Adaptive_Controls::OWNER'),'original class retained during transition');
    ck($contract::load_adaptive_policy_projection()==='legacy_or_missing_owner','no duplicate runtime projection');
    ck(count($GLOBALS['hooks']['jet-engine/listing/grid/is_lazy_load'])===2,'only original legacy callbacks registered');
    ck(count($GLOBALS['hooks']['admin_menu'])===1,'no duplicate admin menu');
    exit;
}

ck($policy::OWNER==='mad4b-platform','one platform policy owner');
ck(count($GLOBALS['hooks']['admin_menu'])===1,'single settings page registration');
ck($policy::policy()['desktop_prefetch_px']===1100 && $policy::policy()['desktop_rows']===3,'unconfigured tenant inherits unified source defaults');
// An owner transition carries the exact observed effective defaults as a
// tenant-local preimage; an unconfigured new tenant inherits source defaults.
$legacyEffective=$policy::defaults();
$carried=$policy::policy_from_storage($legacyEffective);
ck($carried===$legacyEffective,'explicit legacy effective settings retain all values');
ck($policy::policy_from_storage(null)['mobile_prefetch_px']===800,'unconfigured tenant inherits mobile baseline');
ck($policy::policy_from_storage(null)===MAD4B_Company_Policy_Registry_V2::company_defaults(),'one canonical default provider');
ck($policy::policy_from_storage(['desktop_prefetch_px'=>900])['desktop_prefetch_px']===900,'explicit tenant customization preserved');
ck($policy::policy_from_storage(['desktop_rows'=>4])['desktop_rows']===4,'partial stored overrides remain authoritative');

$GLOBALS['opts'][$policy::OPTION]=['desktop_prefetch_px'=>1100,'desktop_rows'=>3,'pricing_default'=>'hybrid','listing_mode'=>'ajax_only'];
ck($policy::policy()['desktop_prefetch_px']===1100 && $policy::policy()['desktop_rows']===3,'existing tenant settings preserved');
ck($policy::sanitize(['desktop_rows'=>'99','pricing_default'=>'bad'])['desktop_rows']===6,'existing bounds retained');
$status=$contract::load_adaptive_policy_projection();
if(!in_array($mode,['commerce','presentation'],true)){
 ck($status==='not_applicable' && !function_exists('mad4b_company_adaptive_pricing_resolve'),'disabled/conflict runtime not activated');
 exit;
}
ck($status==='symbols_available','native capability loader qualified');
$contract::load_adaptive_policy_projection();
ck(count($GLOBALS['hooks']['jet-engine/listing/grid/is_lazy_load'])===1,'single presentation registration');
$GLOBALS['meta'][7][$policy::PRICE_META]='dynamic_hotel_rates';
$GLOBALS['meta'][8][$policy::PRICE_META]='fixed_seasonal';
$GLOBALS['meta'][6][$policy::PRICE_META]='dynamic_hotel_rates';
$GLOBALS['terms'][2][$policy::PRICE_META]='hybrid';
$p=mad4b_company_adaptive_pricing_resolve(7,6,8,2);
ck($p['base_strategy']==='fixed_seasonal'&&$p['hotel_component_strategy']==='dynamic_hotel_rates','rate and property component precedence');
ck($p['strategy']==='hybrid'&&$p['amount_authority']==='existing_rate_records','native pricing amount authority retained');
ck($p['source']===$p['base_source']&&count($p['decision_receipts'])===2,'compatibility and V2 receipts retained');
$listing=MAD4B_Company_Adaptive_Listing_Policy_V1::class;
$s=['lisitng_id'=>21,'lazy_load'=>'','columns'=>3];
ck($listing::decision(false,$s)===false,'cannot promote rejected listing');
ck($listing::decision(true,$s)===true,'qualified listing policy retained');
ck($listing::offset(['offset'=>'100px'],$s)===['offset'=>'100px'],'missing native proof never adjusts offset');
$GLOBALS['proof']=true;
ck($listing::offset(['offset'=>'100px'],$s)['offset']==='1100px','approved listing uses tenant offset');
$GLOBALS['opts'][$policy::OPTION]['listing_mode']='off';
ck($listing::decision(true,$s)===false,'company off rejects automatic deferral');
ck($listing::decision(true,array_replace($s,['lazy_load'=>'yes']))===true,'explicit native lazy preserved');
$GLOBALS['meta'][21][$policy::LISTING_META]='native';
ck($listing::decision(true,$s)===false,'explicit native SSR override');
$GLOBALS['current']=new WP_Post(12);
ck($listing::decision(true,array_replace($s,['lazy_load'=>'yes']))===false,'nested post context never detached');
$GLOBALS['current']=new WP_Term(13);
ck($listing::decision(true,$s)===false,'nested term context never detached');
$GLOBALS['current']=new WP_Post(11);
unset($GLOBALS['meta'][21]);
$GLOBALS['opts'][MAD4B_Company_Policy_Registry_V2::OPTION]=['revision'=>1,'rules'=>[['id'=>'listing-rule','policy_id'=>'listing.render.adaptive','state'=>'active','scope'=>'listing','scope_id'=>21,'conditions'=>[],'values'=>['strategy'=>'ajax_only','prefetch_px'=>425]]]];
ck($listing::decision(true,$s)===true && $listing::offset([],$s)['offset']==='425px','versioned scoped rule overrides base policy');
