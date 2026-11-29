<?php
// Isolated read-model test. No real WordPress or host mutations.
define('ABSPATH',__DIR__);
function add_action(...$args){}
function esc_html($v){return htmlspecialchars($v,ENT_QUOTES);}
class MAD4B_SCP_Delegation_Mode{
    const PAGE_SLUG='fixture-principal';
    static $mode='delegated_user';
    static function selected_mode(){return self::$mode;}
    static function native_write_abilities(){return ['fixture/native-one','fixture/native-two'];}
    static function page(){}
}
class FixtureAbility {
    private $name;
    function __construct($name){$this->name=$name;}
    function get_name(){return $this->name;}
}
function wp_get_ability($name){return $GLOBALS['fixture_abilities'][$name]??null;}
function did_action($name){return $GLOBALS['fixture_phase'][$name]??0;}
function doing_action($name){return ($GLOBALS['fixture_active']??null)===$name;}
class MAD4B_SCP_Servers {
    static $catalog=[];
    static $calls=0;
    static function live_write_provider_snapshot(){self::$calls++;return self::$catalog;}
}
require dirname(__DIR__).'/includes/class-mad4b-authority-enrollment-read-interface.php';
function ck($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
$c=MAD4B_Authority_Enrollment_Read_Interface::class;
ck($c::ABILITY==='mad4b/authority-enrollment-status','exact authority enrollment status ability');
ck($c::DELEGATION_ABILITY==='mad4b/authority-delegation-preview','exact authority delegation preview ability');
foreach(array('delegated_user','independent_nhi') as $mode){
    MAD4B_SCP_Delegation_Mode::$mode=$mode;$r=$c::authority_mode_review();
    ck($r['observed_mcp_principal_mode']===$mode,'native principal observation '.$mode);
    ck(array_column($r['modes'],'id')===array('independent','wordpress_native','hybrid'),'three modes');
    ck($r['current_host_policy_unchanged']&&$r['protected_host_operations_use_original_policy'],'host policy preserved');
    foreach(array('automatic_fallback','activation_supported','authorization_conferred','dispatch_attempted') as $key)ck($r[$key]===false,$key);
    ck($r['modes'][1]['state']==='DESIGN_REVIEW_ONLY'&&$r['modes'][2]['state']==='DESIGN_REVIEW_ONLY','no false readiness');
    $recovery=$r['administrative_recovery'];
    ck($recovery['state']==='INDEPENDENT_RECOVERY_PROVIDER_NOT_VERIFIED'&&$recovery['normal_execution_policy_preserved'],'recovery separate from normal execution');
    ck(!$recovery['activation_supported']&&!$recovery['authorization_conferred'],'recovery review cannot authorize');
    ck(in_array('independent_policy_admission',$recovery['requirements'],true)&&in_array('backup_and_rollback',$recovery['requirements'],true),'recovery prerequisites exposed');
}
$m=new ReflectionMethod($c,'mode_review_panel');ob_start();$m->invoke(null,$r);$html=ob_get_clean();
ck(strpos($html,'Authority Mode')!==false&&strpos($html,'wordpress_native')!==false&&strpos($html,'hybrid')!==false,'render modes');
ck(strpos($html,'<form')===false&&strpos($html,'No mode activation')!==false,'read-only panel');
ck(strpos($html,'Administrative Recovery')!==false&&strpos($html,'Recovery activation is not available')!==false,'recovery status rendered');

class WP_Error{public $code; public $message; public function __construct($code,$message){$this->code=$code;$this->message=$message;}}
$proposal=['central'=>'independent','companies'=>['exampleco'=>'hybrid'],'environments'=>['exampleco:staging'=>'wordpress_native']];
foreach([['exampleco','staging','wordpress_native','environment'],['exampleco','production','hybrid','company'],['anotherco','production','independent','central']] as [$co,$env,$mode,$level]){
    $plan=$c::proposed_mode($proposal,$co,$env);
    ck($plan['proposed_mode']===$mode&&$plan['proposed_source']===$level,'proposal precedence '.$level);
    ck($plan['original_checks_preserved']&&!$plan['effective_policy_changed']&&!$plan['activation_supported']&&!$plan['authorization_conferred']&&!$plan['automatic_fallback'],'proposal cannot authorize '.$level);
}
ck($c::proposed_mode(['central'=>'unknown'],'exampleco','staging') instanceof WP_Error,'reject unknown mode');
ck($c::proposed_mode($proposal,'exampleco','unknown') instanceof WP_Error,'reject unknown environment');
ck($c::proposed_mode(['central'=>'independent','environments'=>['*:staging'=>'hybrid']],'exampleco','staging') instanceof WP_Error,'reject wildcard');
ck($c::proposed_mode(['central'=>'independent','activate'=>true],'exampleco','staging') instanceof WP_Error,'reject activation input');

function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($c){return $GLOBALS['draft_admin'];}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_option($k,$d=false){return $GLOBALS['draft_options'][$k]??$d;}
function update_option($k,$v,$autoload){$GLOBALS['draft_options'][$k]=$v;}
class AuthorityFixtureResponse{private $data;function __construct($d){$this->data=$d;}function get_data(){return $this->data;}}
class MAD4B_Host_V3_Remote_Handoff{static function remote_status($input){$plan=['contract'=>'mad4b.original305.owner-v3-review-plan.v1','site_uuid'=>'fixture','company'=>'mad4b-central','environment'=>'staging','original318_state'=>'OWNER_REVIEW_PENDING','write_authorized'=>false];return new AuthorityFixtureResponse(['contract'=>'mad4b.original305.remote-owner-status.v1','site_uuid'=>'fixture','plan_sha256'=>hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES)),'signed_root_offer_present'=>false]);}}
class MAD4B_Host_V3_Owner_Console{const SITE='fixture';static function view_permission(){return $GLOBALS['draft_view'];}static function status_data(){return ['contract'=>'mad4b.original305.owner-v3-console-status.v1','site_identity_verified'=>$GLOBALS['draft_identity'],'site_uuid'=>self::SITE,'company'=>'mad4b-central','environment'=>'staging','current'=>['state'=>'OWNER_REVIEW_PENDING'],'standing_write_enabled'=>false];}static function plan_data(){$plan=['contract'=>'mad4b.original305.owner-v3-review-plan.v1','site_uuid'=>self::SITE,'company'=>'mad4b-central','environment'=>'staging','original318_state'=>'OWNER_REVIEW_PENDING','write_authorized'=>false];return ['contract'=>'mad4b.original305.owner-v3-review-plan-result.v1','plan'=>$plan,'plan_sha256'=>hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES))];}}
$GLOBALS['draft_options']=[];$GLOBALS['draft_admin']=false;$GLOBALS['draft_view']=true;$GLOBALS['draft_identity']=true;
$read=$c::read();
ck(is_array($read)&&$read['contract']==='mad4b.authority-enrollment-read-interface.v1'&&$read['read_only']===true,'authority enrollment status exact source read');
ck($read['foundational_owner_registration_verified_by_interface']===false&&$read['write_authorized_by_interface']===false,'status read never claims owner enrollment or write authority');
ck(is_wp_error($c::read(['site_uuid'=>'other'])),'authority status rejects target override');
$preview=$c::delegation_preview();
ck(is_array($preview)&&$preview['contract']==='mad4b.authority-delegation-preview.v1'&&$preview['review_only']===true,'delegation preview exact read interface');
ck($preview['not_valid_as_owner_intent']===true&&$preview['authorization_conferred']===false&&$preview['enrollment_issued']===false,'delegation preview is never owner intent or enrollment');
$GLOBALS['draft_view']=false;
ck(is_wp_error($c::read())&&is_wp_error($c::delegation_preview()),'authority read and delegation preview preserve original permission');
$GLOBALS['draft_view']=true;
ck(is_wp_error($c::save_mode_draft('wordpress_native'))&&!$GLOBALS['draft_options'],'draft nonadministrator refused');
$GLOBALS['draft_admin']=true;$GLOBALS['draft_view']=false;ck(is_wp_error($c::save_mode_draft('wordpress_native'))&&!$GLOBALS['draft_options'],'draft original permission preserved');
$GLOBALS['draft_view']=true;$GLOBALS['draft_identity']=false;ck(is_wp_error($c::save_mode_draft('wordpress_native'))&&!$GLOBALS['draft_options'],'draft exact identity required');
$GLOBALS['draft_identity']=true;ck(is_wp_error($c::save_mode_draft('unknown'))&&!$GLOBALS['draft_options'],'draft invalid mode refused');
$d=$c::save_mode_draft('wordpress_native');ck($d['state']==='DRAFT_ONLY'&&!$d['authorization_conferred']&&array_keys($GLOBALS['draft_options'])===[$c::MODE_DRAFT_OPTION],'only separate draft option written');
ck($c::save_mode_draft('wordpress_native')===$d,'deterministic draft idempotence');
$m=new ReflectionMethod($c,'saved_mode_draft');ck($m->invoke(null,'fixture')===$d&&$m->invoke(null,'other')===null,'exact draft scope readback');
$GLOBALS['draft_options'][$c::MODE_DRAFT_OPTION]['proposed_central_mode']='hybrid';ck($m->invoke(null,'fixture')===null,'tampered draft rejected');

function add_option($k,$v,$deprecated='',$autoload=false){
    if(array_key_exists($k,$GLOBALS['draft_options']))return false;
    $GLOBALS['draft_options'][$k]=$v;return true;
}
$GLOBALS['draft_options']=[];$GLOBALS['draft_admin']=false;
ck(is_wp_error($c::save_policy_review_snapshot($proposal))&&!$GLOBALS['draft_options'],'snapshot requires administrator');
$GLOBALS['draft_admin']=true;$GLOBALS['draft_identity']=false;
ck(is_wp_error($c::save_policy_review_snapshot($proposal))&&!$GLOBALS['draft_options'],'snapshot requires exact central identity');
$GLOBALS['draft_identity']=true;
ck(is_wp_error($c::save_policy_review_snapshot(['central'=>'hybrid','environments'=>['*:staging'=>'hybrid']]))&&!$GLOBALS['draft_options'],'snapshot rejects wildcard');
$a=$c::save_policy_review_snapshot($proposal);
ck($a['state']==='DRAFT_ONLY'&&!$a['effective_policy_changed']&&!$a['authorization_conferred'],'snapshot is not active policy');
ck($a['proposal']===$proposal,'snapshot retains scoped overrides');
ck($c::save_policy_review_snapshot(array_reverse($proposal,true))===$a&&count($GLOBALS['draft_options'])===1,'snapshot deterministic reuse');
$b=$c::save_policy_review_snapshot(['central'=>'hybrid','companies'=>$proposal['companies'],'environments'=>$proposal['environments']]);
ck($a['snapshot_sha256']!==$b['snapshot_sha256']&&count($GLOBALS['draft_options'])===2,'different draft cannot overwrite earlier snapshot');
$key='mad4b_authority_policy_review_snapshot_'.$a['snapshot_sha256'];
$GLOBALS['draft_options'][$key]['state']='TAMPERED';
ck(is_wp_error($c::save_policy_review_snapshot($proposal))&&$GLOBALS['draft_options'][$key]['state']==='TAMPERED','snapshot conflict rejected without overwrite');

 // Request-local inventory: do not initialize or infer an unsettled write catalog.
$GLOBALS['fixture_abilities']=['fixture/native-one'=>new FixtureAbility('fixture/native-one')];
$GLOBALS['fixture_phase']=['wp_abilities_api_init'=>1,'rest_api_init'=>0];
$inv=$c::native_provider_inventory();
ck($inv['registered_abilities']===['fixture/native-one']&&$inv['unobserved_abilities']===['fixture/native-two']&&!$inv['registration_complete'],'partial native registration distinguished');
ck(!$inv['write_catalog_observed']&&MAD4B_SCP_Servers::$calls===0,'no catalog lookup before REST registration settles');
$GLOBALS['fixture_abilities']['fixture/native-two']=new FixtureAbility('fixture/native-two');
$GLOBALS['fixture_phase']['rest_api_init']=1;$GLOBALS['fixture_active']='rest_api_init';
$inv=$c::native_provider_inventory();
ck($inv['registration_complete']&&!$inv['write_catalog_observed']&&MAD4B_SCP_Servers::$calls===0,'active registration phase is not negative mount evidence');
$GLOBALS['fixture_active']=null;
MAD4B_SCP_Servers::$catalog=['fixture/native-one'=>'fixture-provider'];
$inv=$c::native_provider_inventory();
ck($inv['write_catalog_observed']&&$inv['mounted_write_providers']===['fixture/native-one'=>'fixture-provider']&&$inv['registered_not_mounted']===['fixture/native-two'],'settled exact catalog separates registered and mounted');
ck(!$inv['execution_ready']&&!$inv['authorization_conferred'],'catalog inventory never confers authority');
MAD4B_SCP_Servers::$catalog=['fixture/native-one'=>['unexpected']];
$inv=$c::native_provider_inventory();
ck(!$inv['write_catalog_observed']&&$inv['mounted_write_providers']===[]&&$inv['registered_not_mounted']===[],'invalid provider descriptor invalidates whole observation');
$GLOBALS['fixture_abilities']['fixture/native-two']=new FixtureAbility('fixture/foreign');
$inv=$c::native_provider_inventory();
ck(!$inv['registration_complete']&&in_array('fixture/native-two',$inv['unobserved_abilities'],true),'foreign ability object rejected');
