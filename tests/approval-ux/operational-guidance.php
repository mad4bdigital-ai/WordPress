<?php
define('ABSPATH', __DIR__);
class FixtureAbility {
    public $allowed=true,$readonly=true;
    public $schema=['type'=>'object','properties'=>[]];
    function get_input_schema(){return $this->schema;}
    function get_meta(){return ['annotations'=>['readonly'=>$this->readonly],'mcp'=>['surface'=>'read']];}
    function check_permissions($input){return $this->allowed;}
}
$GLOBALS['abilities']=[];
function rest_validate_value_from_schema($value,$schema,$param){return empty($schema['required']);}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
require $argv[1];
$c='MAD4B_SCP_Operational_Remediation';
function ck($name,$ok){if(!$ok)throw new RuntimeException($name);echo "PASS ".$name.PHP_EOL;}
$v=['diagnostic_integrity_ready'=>true,'site_uuid'=>'fixture','primary_next_step'=>['state'=>'VERIFY_CURRENT_GATE_BEFORE_APPROVAL','focus_gate'=>'owner_registration','next_ability'=>'mad4b/example-read'],'work_items'=>[['gate_id'=>'owner_registration','owner'=>'original_registrar']]];
$x=$c::guidance_from_status($v);
ck('missing route not suggested',$x['next_read_ability']===''&&$x['next_action']==='REVIEW_CAPABILITY_GAP');
ck('owning lane retained',$x['remediation_owner']==='original_registrar');
ck('approval not requested',$x['request_user_approval_now']===false&&$x['approval_receiver_verified']===false);
$GLOBALS['abilities']['mad4b/example-read']=new FixtureAbility();
$x=$c::guidance_from_status($v);
ck('registered permitted read route',$x['next_read_ability']==='mad4b/example-read'&&$x['responsibility']==='assistant_readback');
$GLOBALS['abilities']['mad4b/example-read']->allowed=false;
ck('denied route omitted',$c::guidance_from_status($v)['next_read_ability']==='');
$GLOBALS['abilities']['mad4b/example-read']->allowed=true;
$GLOBALS['abilities']['mad4b/example-read']->readonly=false;
ck('effectful route omitted',$c::guidance_from_status($v)['next_read_ability']==='');
$v['diagnostic_integrity_ready']=false;
ck('integrity first',$c::guidance_from_status($v)['next_action']==='RECONCILE_DIAGNOSTIC_EVIDENCE');
$x=$c::guidance_from_status([]);
ck('unknown observation held',$x['request_user_approval_now']===false&&$x['authorizing']===false&&$x['mutation_performed']===false);

function wp_has_ability($name){return isset($GLOBALS['registered'][$name]);}
class WP_Ability extends FixtureAbility {
    function __construct(private $name,private $definition){}
    function get_name(){return $this->name;}
    function get_category(){return $this->definition['category'];}
    function get_meta(){return $this->definition['meta'];}
}
function wp_register_ability($name,$definition){
    $GLOBALS['registered'][$name]=$definition;
    return $GLOBALS['abilities'][$name]=new WP_Ability($name,$definition);
}
$c::register_abilities();
$d=$GLOBALS['registered'][$c::GUIDANCE_ABILITY];
ck('guidance registered readonly',$d['meta']['annotations']['readonly']===true&&$d['meta']['mcp']['non_authorizing']===true&&$d['meta']['public']===false);
ck('existing read policy retained',$d['permission_callback']===['MAD4B_SCP_Policy','can_read']);

$v['diagnostic_integrity_ready']=true;
$GLOBALS['abilities']['mad4b/example-read']->readonly=true;
$GLOBALS['abilities']['mad4b/example-read']->schema=['type'=>'object','required'=>['exact_plan']];
$x=$c::guidance_from_status($v);
ck('required read arguments not invented',$x['next_read_ability']===''&&$x['read_route_state']==='EXACT_READBACK_INPUT_REQUIRED');
$GLOBALS['abilities']['mad4b/example-read']->schema=null;
ck('unknown schema held',$c::guidance_from_status($v)['read_route_state']==='READBACK_SCHEMA_UNVERIFIED');
$v['primary_next_step']['next_ability']=$c::GUIDANCE_ABILITY;
ck('recursive guidance omitted',$c::guidance_from_status($v)['read_route_state']==='RECURSIVE_GUIDANCE_ROUTE');

ck('owned registration discovered',$c::read_ability_names()===[$c::GUIDANCE_ABILITY]);
$GLOBALS['abilities'][$c::GUIDANCE_ABILITY]=new WP_Ability($c::GUIDANCE_ABILITY,$d);
ck('same-name replacement excluded',$c::read_ability_names()===[]);
