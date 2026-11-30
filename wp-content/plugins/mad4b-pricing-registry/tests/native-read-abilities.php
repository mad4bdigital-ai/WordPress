<?php
define('ABSPATH','/fixture/');define('WP_PLUGIN_DIR',dirname(__DIR__,2));
class WP_Error {function __construct(public string $code){}}
function is_wp_error($x){return $x instanceof WP_Error;}
$GLOBALS['caps']=[];$GLOBALS['abilities']=[];$GLOBALS['hooks']=[];$GLOBALS['filters']=[];
function add_action($name,$cb,...$args){$GLOBALS['hooks'][$name][]=$cb;}
function add_filter($name,$cb,...$args){$GLOBALS['filters'][$name][]=$cb;}
function apply_filters($name,$value,...$args){foreach($GLOBALS['filters'][$name]??[] as $cb)$value=$cb($value,...$args);return $value;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_posts($args){return [];}
function get_option($key,$default=false){return $default;}
function home_url($path='/'){return 'https://fixture.invalid'.$path;}
function admin_url($path=''){return 'https://fixture.invalid/wp-admin/'.$path;}
function get_terms($args){return [];}
function current_user_can($name,...$args){return in_array($name,$GLOBALS['caps'],true);}
function get_post_type($id){return $id===99?'transportations':'post';}
function doing_action($name){return $GLOBALS['registering']??false;}
function wp_register_ability_category($name,$args){$GLOBALS['category']=$name;}
class FixtureAbility {
 function __construct(public array $args){}
 function get_meta(){return $this->args['meta'];}
 function get_input_schema(){return $this->args['input_schema'];}
 function execute($i){if(!($this->args['permission_callback'])())return new WP_Error('permission_denied');return ($this->args['execute_callback'])($i);}
}
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
function wp_register_ability($name,$args){return $GLOBALS['abilities'][$name]=new FixtureAbility($args);}
require dirname(__DIR__).'/mad4b-pricing-registry.php';
function ck($x,$label){if(!$x)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$c=MAD4B_Pricing_Native_Read_Abilities_V1::class;
$c::category();ck($GLOBALS['category']==='mad4b-pricing','native category');
$GLOBALS['registering']=true;$c::register();$GLOBALS['registering']=false;
ck(count($GLOBALS['abilities'])===10,'only callable providers registered; absent package guard excluded');
ck(!$GLOBALS['abilities']['mad4b/pricing-sources']->args['permission_callback'](),'registry original permission denied');
function call_ability($name,$in=[]){return ($GLOBALS['abilities']['mad4b/pricing-'.$name]->args['execute_callback'])($in);}
ck(is_wp_error(call_ability('sources')),'direct callback cannot bypass permission');
$GLOBALS['caps']=['commerce_manage_pricing'];
ck(is_wp_error(call_ability('sources')),'source registry requires manage_woocommerce');
$x=call_ability('transport-source-candidates');
ck($x['rows_count']===51&&$x['price_cells']===210&&!$x['checkout_authorized'],'actual transport source callback');
$diff=$x['localized_consistency'];
ck($diff['status']==='transcriptions_match'&&$diff['same_pdf_sha256']===true&&$diff['compared_cells']===255&&count($diff['mismatches'])===0&&!$diff['commercial_approval'],'verified transcriptions agree without commercial approval');
ck(is_wp_error(call_ability('transport-source-candidates',['action'=>'save'])),'write-shaped input rejected');
$GLOBALS['caps']=['manage_woocommerce'];
$x=call_ability('sources',['domain'=>'tour']);
ck($x['contract']===MAD4B_Pricing_Source_Registry::CONTRACT&&$x['source_count']===4&&!$x['quote_authorized'],'actual source registry domain filter');
ck(is_wp_error(call_ability('sources',['domain'=>['tour']])),'non-scalar domain rejected');
ck(is_wp_error(call_ability('sources',['site'=>'another-company'])),'caller supplied site rejected');
ck(is_wp_error(call_ability('sources',['domain'=>'TOUR'])),'invalid domain rejected');
$rows=$c::project([]);
ck(count($rows)===10&&$rows['pricing-sources']['trust_class']==='informational','original catalog gets registered providers only');
ck($rows['pricing-sources']['production_policy']==='deny','no automatic production authority');
$all=$GLOBALS['abilities'];$c::register();ck($all===$GLOBALS['abilities'],'idempotent registration');
$original=$GLOBALS['abilities']['mad4b/pricing-sources'];
$GLOBALS['abilities']['mad4b/pricing-sources']=new FixtureAbility($original->args);
ck(!isset($c::project([])['pricing-sources']),'foreign object with matching metadata excluded');
$GLOBALS['abilities']['mad4b/pricing-sources']=$original;
$original->args['meta']['annotations']['readonly']=false;
ck(!isset($c::project([])['pricing-sources']),'changed read annotation excluded');
$original->args['meta']['annotations']['readonly']=true;
$original->args['input_schema']['additionalProperties']=true;
ck(!isset($c::project([])['pricing-sources']),'schema drift excluded');
$original->args['input_schema']['additionalProperties']=false;
ck($c::project(['pricing-sources'=>['sentinel'=>true]])['pricing-sources']===['sentinel'=>true],'existing central row preserved');
foreach($GLOBALS['abilities'] as $a)ck($a->args['meta']['mcp']['public']===false&&$a->args['meta']['annotations']['readonly']===true,'private read descriptor');
$GLOBALS['caps']=[];
ck(is_wp_error(call_ability('transport-pdf-review')),'PDF review rejects unauthorized caller');
$GLOBALS['caps']=['manage_woocommerce'];
$x=call_ability('transport-pdf-review',['city'=>'Cairo']);
ck($x['count']===13&&!$x['checkout_authorized']&&!$x['mutation_performed'],'actual original PDF Cairo review');
ck(is_wp_error(call_ability('transport-pdf-review',['city'=>'Unknown'])),'reject unknown city instead of broadening scope');
ck(is_wp_error(call_ability('transport-self-catalog')),'self catalog requires original pricing capability');
$GLOBALS['caps']=['manage_woocommerce','commerce_manage_pricing'];
$x=call_ability('transport-self-catalog',['city'=>'Luxor']);
ck(count($x['items'])===23&&!$x['checkout_authorized']&&!$x['public_price_written'],'actual original self catalog');
$x=call_ability('transport-self-preview',['key'=>'Cairo:1','vehicle'=>'luxury_7_seats','quantity'=>2]);
ck($x['status']==='currency_not_selected'&&$x['source_amount']===1400&&$x['extended_reference_amount']===2800.0&&!$x['checkout_ready'],'actual original self preview remains unapproved');
ck(is_wp_error(call_ability('transport-self-preview',['key'=>'Cairo:1','vehicle'=>'luxury_7_seats','quantity'=>31])),'reject quantity outside source limit');
ck(is_wp_error(call_ability('transport-self-preview',['key'=>'Cairo:1','vehicle'=>'unknown','quantity'=>1])),'reject invalid vehicle');
ck(is_wp_error(call_ability('transport-self-preview',['key'=>'Cairo:1','vehicle'=>'luxury_7_seats','quantity'=>1,'action'=>'save'])),'reject preview write-shaped input');
require dirname(__DIR__,2).'/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
$c::register();
ck(count($GLOBALS['abilities'])===14,'original package guard makes all fourteen callbacks discoverable');
ck(is_wp_error(call_ability('package-catalog')),'package requires original administrator capability');
$GLOBALS['caps']=['manage_options'];
ck(call_ability('package-catalog')===['tours'=>[],'tiers'=>[]],'actual package catalog with empty native records');
$x=call_ability('package-seasonal-tours');ck($x['tours']===[]&&$x['readonly']===true&&!$x['checkout_authorized'],'original seasonal list read');
ck(is_wp_error(call_ability('package-readiness',['from'=>'2026-02-30','to'=>'2026-03-01'])),'original invalid calendar rejected');
ck(is_wp_error(call_ability('package-readiness',['from'=>'2026-11-26'])),'missing required date rejected');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-remote-operation-parity.php';
$central=MAD4B_SCP_Remote_Operation_Parity::catalog();
$pricing=array_filter($central,static fn($row)=>($row['source_plugin']??null)==='mad4b-pricing-registry');
ck(count($pricing)===14,'actual central catalog admits fourteen registered descriptors');
foreach($pricing as $row)ck($row['remote_registered']===true&&$row['execution_eligible']===false&&$row['operational_state']==='registration_ineligible','discovery without execution grant');
echo "PRICING_NATIVE_ABILITIES: PASS\n";

// Providers are independently loaded MU owners; absent owners must not be advertised.
ck(!isset($GLOBALS['abilities']['mad4b/pricing-policy-registry'])&&!isset($GLOBALS['abilities']['mad4b/pricing-rules-visibility']),'missing policy owners excluded');
require dirname(__DIR__,3).'/mu-plugins/mad4b-unified-pricing-policy-registry-v1.php';
$c::register();ck(isset($GLOBALS['abilities']['mad4b/pricing-policy-registry'])&&!isset($GLOBALS['abilities']['mad4b/pricing-rules-visibility']),'only available policy owner admitted');
require dirname(__DIR__,3).'/mu-plugins/mad4b-pricing-rules-visibility-v1.php';
$c::register();ck(count($GLOBALS['abilities'])===16,'two native policy reads discovered');
$GLOBALS['caps']=['manage_woocommerce'];ck(is_wp_error(call_ability('policy-registry'))&&is_wp_error(call_ability('rules-visibility')),'both original capabilities required');
$GLOBALS['caps']=['manage_woocommerce','commerce_manage_pricing'];
ck(is_wp_error(call_ability('policy-registry',['action'=>'save'])),'write shaped policy input rejected');
$x=call_ability('policy-registry');ck($x['schema']==='mad4b.pricing-policy-registry.read.v1'&&$x['read_only']&&$x['stores_unmodified'],'real native policy snapshot');
class PolicyFixtureDB{public $posts='posts',$termmeta='termmeta',$postmeta='postmeta';function get_var($q){if(!str_starts_with($q,'SELECT'))throw new RuntimeException('unexpected write');return 0;}function prepare($q,...$args){return $q;}}
$wpdb=new PolicyFixtureDB();$x=call_ability('rules-visibility');ck($x['read_only']&&$x['no_sale_quote_authority']&&$x['unified_registry']['schema']==='mad4b.pricing-policy-registry.read.v1','real visibility delegates to registry');
$central=MAD4B_SCP_Remote_Operation_Parity::catalog();foreach(['pricing-policy-registry','pricing-rules-visibility'] as $key){$row=$central[$key]??[];ck(($row['remote_registered']??false)===true&&($row['execution_eligible']??true)===false&&($row['production_policy']??'')==='deny','actual catalog read discovery without remote grant '.$key);}

$GLOBALS['caps']=['manage_woocommerce'];ck(is_wp_error($c::cli_read('policy-registry')),'CLI denies missing original capability');
$GLOBALS['caps']=['manage_woocommerce','commerce_manage_pricing'];
ck($c::cli_read('policy-registry')===call_ability('policy-registry'),'CLI invokes same registered policy ability');
ck($c::cli_read('rules-visibility')===call_ability('rules-visibility'),'CLI invokes same registered visibility ability');
ck(is_wp_error($c::cli_read('policy-registry',['save']))&&is_wp_error($c::cli_read('rules-visibility',[],['force'=>true])),'CLI rejects extra inputs');
ck(is_wp_error($c::cli_read('sources')),'CLI does not expose arbitrary operation');
$old=$GLOBALS['abilities']['mad4b/pricing-policy-registry'];$GLOBALS['abilities']['mad4b/pricing-policy-registry']=new FixtureAbility($old->args);ck(is_wp_error($c::cli_read('policy-registry')),'CLI rejects substituted ability');$GLOBALS['abilities']['mad4b/pricing-policy-registry']=$old;
