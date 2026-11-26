<?php
define('ABSPATH','/fixture/');
class WP_Error {function __construct(public string $code){}}
function is_wp_error($x){return $x instanceof WP_Error;}
$GLOBALS['caps']=[];$GLOBALS['abilities']=[];$GLOBALS['hooks']=[];$GLOBALS['filters']=[];
function add_action($name,$cb,...$args){$GLOBALS['hooks'][$name][]=$cb;}
function add_filter($name,$cb,...$args){$GLOBALS['filters'][$name][]=$cb;}
function apply_filters($name,$value,...$args){foreach($GLOBALS['filters'][$name]??[] as $cb)$value=$cb($value,...$args);return $value;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_posts($args){return [];}
function get_terms($args){return [];}
function current_user_can($name,...$args){return in_array($name,$GLOBALS['caps'],true);}
function get_post_type($id){return $id===99?'transportations':'post';}
function doing_action($name){return $GLOBALS['registering']??false;}
function wp_register_ability_category($name,$args){$GLOBALS['category']=$name;}
class FixtureAbility {
 function __construct(public array $args){}
 function get_meta(){return $this->args['meta'];}
 function get_input_schema(){return $this->args['input_schema'];}
}
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
function wp_register_ability($name,$args){return $GLOBALS['abilities'][$name]=new FixtureAbility($args);}
require dirname(__DIR__).'/mad4b-pricing-registry.php';
function ck($x,$label){if(!$x)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$c=MAD4B_Pricing_Native_Read_Abilities_V1::class;
$c::category();ck($GLOBALS['category']==='mad4b-pricing','native category');
$GLOBALS['registering']=true;$c::register();$GLOBALS['registering']=false;
ck(count($GLOBALS['abilities'])===7,'only callable providers registered; absent package guard excluded');
ck(!$GLOBALS['abilities']['mad4b/pricing-sources']->args['permission_callback'](),'registry original permission denied');
function call_ability($name,$in=[]){return ($GLOBALS['abilities']['mad4b/pricing-'.$name]->args['execute_callback'])($in);}
ck(is_wp_error(call_ability('sources')),'direct callback cannot bypass permission');
$GLOBALS['caps']=['commerce_manage_pricing'];
ck(is_wp_error(call_ability('sources')),'source registry requires manage_woocommerce');
$x=call_ability('transport-source-candidates');
ck($x['rows_count']===51&&$x['price_cells']===210&&!$x['checkout_authorized'],'actual transport source callback');
ck(is_wp_error(call_ability('transport-source-candidates',['action'=>'save'])),'write-shaped input rejected');
$GLOBALS['caps']=['manage_woocommerce'];
$x=call_ability('sources',['domain'=>'tour']);
ck($x['contract']===MAD4B_Pricing_Source_Registry::CONTRACT&&$x['source_count']===4&&!$x['quote_authorized'],'actual source registry domain filter');
ck(is_wp_error(call_ability('sources',['domain'=>['tour']])),'non-scalar domain rejected');
ck(is_wp_error(call_ability('sources',['site'=>'another-company'])),'caller supplied site rejected');
ck(is_wp_error(call_ability('sources',['domain'=>'TOUR'])),'invalid domain rejected');
$rows=$c::project([]);
ck(count($rows)===7&&$rows['pricing-sources']['trust_class']==='informational','original catalog gets registered providers only');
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
require dirname(__DIR__,2).'/mad4b-commerce/legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
$c::register();
ck(count($GLOBALS['abilities'])===10,'original package guard makes all ten callbacks discoverable');
ck(is_wp_error(call_ability('package-catalog')),'package requires original administrator capability');
$GLOBALS['caps']=['manage_options'];
ck(call_ability('package-catalog')===['tours'=>[],'tiers'=>[]],'actual package catalog with empty native records');
ck(is_wp_error(call_ability('package-readiness',['from'=>'2026-02-30','to'=>'2026-03-01'])),'original invalid calendar rejected');
ck(is_wp_error(call_ability('package-readiness',['from'=>'2026-11-26'])),'missing required date rejected');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-remote-operation-parity.php';
$central=MAD4B_SCP_Remote_Operation_Parity::catalog();
$pricing=array_filter($central,static fn($row)=>($row['source_plugin']??null)==='mad4b-pricing-registry');
ck(count($pricing)===10,'actual central catalog admits ten registered descriptors');
foreach($pricing as $row)ck($row['remote_registered']===true&&$row['execution_eligible']===false&&$row['operational_state']==='registration_ineligible','discovery without execution grant');
echo "PRICING_NATIVE_ABILITIES: PASS\n";
