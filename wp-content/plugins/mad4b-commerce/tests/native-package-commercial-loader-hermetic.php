<?php
define('ABSPATH',__DIR__);define('WP_PLUGIN_DIR',dirname(__DIR__,2));
class WP_Error{function __construct(public string $code,...$args){}function get_error_code(){return $this->code;}}
class WP_Term{}
class WP_Post{}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_shortcode($name,$callback){$GLOBALS['shortcodes'][$name][]=$callback;}
function add_action(...$a){$GLOBALS['hooks'][]=$a;}
function add_filter(...$a){$GLOBALS['hooks'][]=$a;}
function apply_filters($name,$value,...$args){return $value;}
function did_action($h){return (int)$GLOBALS['late'];}
function current_user_can(...$a){return false;}
function get_posts($a){$GLOBALS['query']=$a;return range(1,125);}
function _prime_post_caches($ids,$terms,$meta){$GLOBALS['primed']=count($ids);}
function get_post($id){return null;}
function get_post_type($id){return false;}
function get_post_status($id){return false;}
function get_post_meta(...$a){return '';}
function get_option($key,$default=false){return $default;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function home_url($path=''){return 'https://fixture.invalid'.$path;}
function has_filter($h){return false;}
class MAD4B_Company_Runtime_Capability_Contract_V1{static function runtime_mode(){return $GLOBALS['mode'];}}
$mode='presentation';$late=false;$hooks=[];$n=0;
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
require dirname(__DIR__).'/modules/commerce/native-package-commercial-loader-v1.php';
$c=MAD4B_Native_Package_Commercial_Loader_V1::class;
ck($c::boot()===['state'=>'commerce_not_selected']&&!$hooks,'presentation does not activate commercial write handlers');
$mode='disabled';ck($c::boot()===['state'=>'commerce_not_selected']&&!$hooks,'disabled mode does not load');
$mode='commerce';$late=true;ck($c::boot()===['state'=>'registration_already_completed']&&!$hooks,'late registration rejected');$late=false;
if(($argv[1]??'')==='existing'){
 class MAD4B_Package_Transport_Needs_V2 { public static function inspect($tour,$tier,$program=0){return ['status'=>'ok'];} }
 require dirname(__DIR__).'/modules/commerce/native-package-commercial/000-mad4b-pricing-page-context.php';
 require dirname(__DIR__).'/modules/commerce/native-package-commercial/mad4b-package-cost-receipt-gate-v1.php';
}
$r=$c::boot();ck(count($r)===40&&!array_diff($r,['loaded','existing_owner']),'forty native or retained owners available');
if(($argv[1]??'')==='existing')ck($r['MAD4B_Pricing_Page_Context_V1']==='existing_owner'&&$r['MAD4B_Package_Cost_Receipt_Gate_V1']==='existing_owner','early legacy symbols retained');
$coverage=MAD4B_Package_Commercial_Cost_Preflight_V1::transportCoverage([],[]);
ck($coverage['declared_requirements_covered']===false&&$coverage['commercially_approved']===false,'missing transport evidence never proves commercial coverage');
if(($argv[1]??'')==='existing')ck($r['MAD4B_Package_Transport_Needs_V2']==='existing_owner'&&$coverage['required_count']===null&&$coverage['blockers']===['transport_coverage_provider_unavailable'],'old transport owner retained without fatal or zero-cost inference');
else ck($r['MAD4B_Package_Transport_Needs_V2']==='loaded'&&is_callable(['MAD4B_Package_Transport_Needs_V2','coverage']),'native original transport coverage available');
ck(count($GLOBALS['shortcodes']['mad4b_flow_stages_widget']??[])===1,'one flow stages shortcode');
$before=count($hooks);ck(array_unique(array_values($c::boot()))===['existing_owner']&&count($hooks)===$before,'repeat boot no duplicate registration');
ck(count(array_filter($hooks,fn($a)=>($a[0]??'')==='mad4b/pricing_registry/quote_handlers'))===1,'layered quote hook registered once');
$gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
ck(!$gate::commercialTrustStatus()['configured'],'no implicit commercial trust');
$gate::registerCommercialVerifier();
ck(count($hooks)===$before,'no verifier registered without trust');
$r=$gate::validate([],['kind'=>'hotel','tour_id'=>11,'stage_key'=>'fixture','service_date'=>'2027-01-01']);
ck(!$r['qualified'],'missing receipt cannot qualify');
$ad=MAD4B_Package_Supplier_Admission_V1::class;
ck(is_wp_error($ad::inspect(11,'2027-01-01')),'admission denied without capability');
$m=new ReflectionMethod(MAD4B_Stay_Layered_Pricing_V1::class,'rate_sources');
$r=$m->invoke(null,1,0,'2027-01-01',4,2,0,'full-board',['rate_post_type'=>'property-rates']);
ck($query['posts_per_page']===-1&&$primed===125&&$r===['unit_rate'=>[],'property_rate'=>[]],'uncapped mapped rate census primes metadata');
ck(MAD4B_Geographic_Route_Registry_V1::coordinates('25.5,32.5')===['latitude'=>25.5,'longitude'=>32.5]&&MAD4B_Geographic_Route_Registry_V1::coordinates('95,32')===null,'valid local geographic coordinates only');
echo "PASS $n assertions\n";
