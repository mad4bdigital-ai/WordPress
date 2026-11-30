<?php
// Fixtures only: no WP runtime, DB, original signing key, or remote execution.
define('ABSPATH','/test/');
class WP_Error{public function __construct(public $code,$message,$data){}}
class WP_REST_Server{const READABLE='GET';}
class WP_REST_Request{function __construct(private $method='GET',private $query=[],private $body='',private $files=[]){ }function get_method(){return $this->method;}function get_query_params(){return $this->query;}function get_body(){return $this->body;}function get_body_params(){return [];}function get_file_params(){return $this->files;}}
class Response{public $headers=[];function __construct(private $data){}function get_data(){return $this->data;}function header($k,$v){$this->headers[$k]=$v;}}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}function add_action(...$args){}function is_wp_error($v){return $v instanceof WP_Error;}function rest_ensure_response($r){return new Response($r);}function register_rest_route($a,$b,$c){$GLOBALS['routes'][$b]=$c;}function wp_register_ability($a,$b){$GLOBALS['ability']=$b;$GLOBALS['abilities'][$a]=$b;}
class MAD4B_Host_V3_Owner_Console{const SITE='fixture';static $allow=true;static $site='fixture';static $write=false;static $record=null;static $plan_state='MISSING';static $reads=0;static function view_permission(){return self::$allow?true:new WP_Error('denied','denied',[]);}static function plan_data(){$plan=['contract'=>'mad4b.original305.owner-v3-review-plan.v1','original318_state'=>self::$plan_state,'write_authorized'=>false,'site_uuid'=>self::$site,'company'=>'mad4b-central','environment'=>'staging'];return ['contract'=>'mad4b.original305.owner-v3-review-plan-result.v1','plan'=>$plan,'plan_sha256'=>hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES)),'existing_request'=>self::$record,'expires_review_request_after_seconds'=>900];}static function status_data(){self::$reads++;return ['contract'=>'mad4b.original305.owner-v3-console-status.v1','company'=>'mad4b-central','environment'=>'staging','site_uuid'=>self::$site,'site_identity_verified'=>true,'standing_write_enabled'=>self::$write,'current'=>['state'=>'MISSING']];}}
class MAD4B_Host_V3_Remote_Handoff{static $offer=false;static $mode='normal';static function remote_status($r){if(self::$mode==='error')return new WP_Error('fixture_provider_error','fixture',[]);return new Response(['contract'=>self::$mode==='wrong_contract'?'wrong':'mad4b.original305.remote-owner-status.v1','site_uuid'=>'fixture','signed_root_offer_present'=>self::$offer,'plan_sha256'=>self::$mode==='drift'?str_repeat('a',64):MAD4B_Host_V3_Owner_Console::plan_data()['plan_sha256']]);}}
define('WP_CLI',true);
class WP_CLI {
    static $commands = [], $line;
    static function add_command($name,$callback){self::$commands[$name]=$callback;}
    static function line($line){self::$line=$line;}
    static function error($message){throw new RuntimeException($message);}
}
require $argv[1];
function check($v,$s){if(!$v){fwrite(STDERR,"FAIL $s\n");exit(1);}echo "PASS $s\n";}
$c='MAD4B_Authority_Enrollment_Read_Interface';$r=$c::read();check($r['next_step']==='CHECK_CENTRAL_OWNER_REGISTRATION','missing offer');
MAD4B_Host_V3_Remote_Handoff::$offer=true;$r=$c::read();check($r['root_offer_reported_by_original_reader'] && !$r['exact_offer_binding_verified_by_interface'] && $r['next_step']==='VERIFY_EXACT_ORIGINAL_OFFER_AND_REVIEW_RECEIVER','dynamic original offer');
MAD4B_Host_V3_Owner_Console::$write=true;$r=$c::read();check($r['standing_write_reported_by_original_reader'] && !$r['write_authorized_by_interface'] && !$r['enrollment_issued'],'does not confer authority');
check(is_wp_error($c::read(['scope'=>'production'])),'no target override');
MAD4B_Host_V3_Owner_Console::$site='other';check(is_wp_error($c::read()),'site mismatch');MAD4B_Host_V3_Owner_Console::$site='fixture';
MAD4B_Host_V3_Owner_Console::$allow=false;check(is_wp_error($c::read()) && is_wp_error($c::rest(null)),'original permission denied');MAD4B_Host_V3_Owner_Console::$allow=true;
$c::routes();check($GLOBALS['routes']['/enrollment-status']['methods']==='GET' && $GLOBALS['routes']['/enrollment-status']['permission_callback']===[$c,'permission'],'REST read-only original permission');
$c::ability();check($GLOBALS['ability']['meta']['public']===false && $GLOBALS['ability']['meta']['mcp']['public']===false && $GLOBALS['ability']['meta']['annotations']['readonly']===true,'ability private read-only');
check($c::rest(new WP_REST_Request())->headers['Cache-Control']==='private, no-store, max-age=0','private no-store');

$d=$c::delegation_preview();check($d['review_only'] && !$d['authorization_conferred'] && !$d['approval_issued'] && $d['not_valid_as_owner_intent'],'delegation preview is not approval');
check(is_wp_error($c::delegation_preview(['scope'=>'production'])),'delegation target override rejected');
MAD4B_Host_V3_Owner_Console::$allow=false;check(is_wp_error($c::delegation_preview()),'delegation original permission denied');MAD4B_Host_V3_Owner_Console::$allow=true;
check($GLOBALS['routes']['/delegation-preview']['methods']==='GET','delegation REST GET only');
$c::delegation_ability();check($GLOBALS['ability']['meta']['public']===false && $GLOBALS['ability']['meta']['mcp']['public']===false,'delegation ability private');

MAD4B_Host_V3_Remote_Handoff::$mode='drift';check(is_wp_error($c::delegation_preview()),'plan generation drift rejected');
MAD4B_Host_V3_Remote_Handoff::$mode='error';check(is_wp_error($c::read()),'original provider error propagated');
MAD4B_Host_V3_Remote_Handoff::$mode='wrong_contract';check(is_wp_error($c::read()),'unknown original contract rejected');
MAD4B_Host_V3_Remote_Handoff::$mode='normal';MAD4B_Host_V3_Owner_Console::$record=['request_id'=>str_repeat('b',32),'state'=>'PENDING_INDEPENDENT_OWNER_STEPUP'];$d=$c::delegation_preview();check($d['review_already_recorded'] && !$d['repeat_review_recommended'] && !$d['authorization_conferred'],'existing review not repeated');

MAD4B_Host_V3_Remote_Handoff::$offer=true;$r=$c::read();
check($r['review_scope']==='EXISTING_ORIGINAL_HOST_REVIEW' && !$r['foundational_owner_registration_verified_by_interface'],'root offer is not foundational registration');
check(!$r['approval_receiver_verified_by_interface'] && !$r['request_user_approval_now'] && $r['responsibility']==='technical_operator','no unverified owner action requested');
MAD4B_Host_V3_Remote_Handoff::$offer=false;$r=$c::read();
check(!$r['request_user_approval_now'] && !$r['approval_receiver_verified_by_interface'],'missing offer remains technical responsibility');
function is_admin(){return true;}function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
$_GET['page']='mad4b-host-v3-owner-review';
ob_start();$c::panel();$html=ob_get_clean();
check(str_contains($html,'Foundational registration and its approval receiver are not verified') && str_contains($html,'Central WordPress: review and status only'),'panel separates WordPress review from foundational approval');
MAD4B_Host_V3_Remote_Handoff::$mode='error';
ob_start();$c::panel();$html=ob_get_clean();
check(str_contains($html,'Original review status unavailable') && str_contains($html,'Technical verification required'),'provider error visible instead of silent panel');
MAD4B_Host_V3_Owner_Console::$allow=false;
ob_start();$c::panel();$html=ob_get_clean();check($html==='','panel respects original permission');

MAD4B_Host_V3_Owner_Console::$allow=true;
MAD4B_Host_V3_Remote_Handoff::$mode='normal';
ob_start();$c::panel();$html=ob_get_clean();
foreach(['Global Owner Registration','Authority Policy','Persistent Delegation','Company &amp; Environment Scope','Activation &amp; Verification','Revocation &amp; Recovery'] as $stage)check(str_contains($html,$stage),'lifecycle stage: '.$stage);
check(str_contains($html,'Review recorded — not a grant'),'recorded review not shown as active grant');
check(str_contains($html,'Local review scope verified') && str_contains($html,'not a fleet-wide authority assessment'),'exact local scope only');
check(str_contains($html,'Standing Write reported — not independently verified here'),'reported write not shown as verified activation');
check(str_contains($html,'no new approval request is verified') && !str_contains($html,'<form') && !str_contains($html,'<button'),'lifecycle has no approval action');
MAD4B_Host_V3_Owner_Console::$record=null;
MAD4B_Host_V3_Owner_Console::$write=false;
ob_start();$c::panel();$html=ob_get_clean();
check(str_contains($html,'Unsigned preview available') && str_contains($html,'Standing Write not reported'),'unsigned and unreported states distinguished');
MAD4B_Host_V3_Remote_Handoff::$mode='drift';
ob_start();$c::panel();$html=ob_get_clean();
check(str_contains($html,'Review status unavailable') && !str_contains($html,'Unsigned preview available'),'plan drift does not display available preview');

MAD4B_Host_V3_Remote_Handoff::$mode='normal';
check(!is_wp_error($c::rest(new WP_REST_Request('GET',['_wpnonce'=>'fixture','rest_route'=>'/fixture']))),'transport-only query accepted');
foreach(['rest','delegation_rest'] as $method){
    check(is_wp_error($c::$method(new WP_REST_Request('GET',['target'=>'other:production']))),'REST rejects target input '.$method);
    check(is_wp_error($c::$method(new WP_REST_Request('GET',[],'{}'))),'REST rejects body '.$method);
    check(is_wp_error($c::$method(new WP_REST_Request('POST'))),'REST rejects write method '.$method);
}
MAD4B_Host_V3_Owner_Console::$record=['request_id'=>str_repeat('c',32),'created_epoch'=>time()-901];
$d=$c::delegation_preview();check($d['review_already_recorded'] && $d['review_record_freshness']==='EXPIRED_REPORTED_WINDOW' && !$d['authorization_conferred'],'historical review not current');
check($d['delegating_site_uuid']===$d['site_uuid'] && $d['activation_operation']==='authority.persistent.activate' && $d['revocation_operation']==='authority.persistent.revoke' && $d['delegation_receipt_state']==='NOT_VERIFIED_BY_THIS_INTERFACE','central delegation lifecycle distinct from owner registration');
check($d['original_review_request_id']===MAD4B_Host_V3_Owner_Console::$record['request_id'] && !$d['repeat_review_recommended'],'expired review retains original tracking identity');
MAD4B_Host_V3_Owner_Console::$record['created_epoch']=time();
$d=$c::delegation_preview();check($d['review_record_freshness']==='WITHIN_REPORTED_WINDOW' && !$d['authorization_conferred'],'reported freshness not authority');
MAD4B_Host_V3_Owner_Console::$plan_state='CHANGED';
check(is_wp_error($c::delegation_preview()),'status and plan state mismatch rejected');
MAD4B_Host_V3_Owner_Console::$plan_state='MISSING';
MAD4B_Host_V3_Owner_Console::$reads=0;
ob_start();$c::panel();ob_end_clean();
check(MAD4B_Host_V3_Owner_Console::$reads===1,'panel uses one status snapshot');

foreach(['mad4b/authority-enrollment-status'=>'read','mad4b/authority-delegation-preview'=>'delegation_preview'] as $name=>$callback){
    $a=$GLOBALS['abilities'][$name];
    check($a['execute_callback']===[$c,$callback] && $a['permission_callback']===[$c,'permission'],'ability exact callbacks '.$name);
    check($a['input_schema']===['type'=>'object','additionalProperties'=>false,'default'=>[]] && $a['meta']['show_in_rest']===false && $a['meta']['annotations']['destructive']===false && $a['meta']['annotations']['idempotent']===true,'ability contract '.$name);
    check(is_wp_error(call_user_func($a['execute_callback'],['target'=>'other:production'])),'ability rejects unexpected input '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=false;
    check(is_wp_error(call_user_func($a['permission_callback'])) && is_wp_error(call_user_func($a['execute_callback'],[])),'ability denied at callback boundary '.$name);
    MAD4B_Host_V3_Owner_Console::$allow=true;
}
foreach(['/enrollment-status'=>'rest','/delegation-preview'=>'delegation_rest'] as $route=>$callback){
    $a=$GLOBALS['routes'][$route];
    check($a['methods']==='GET' && $a['callback']===[$c,$callback] && $a['permission_callback']===[$c,'permission'],'REST exact registration '.$route);
    check($c::$callback(new WP_REST_Request())->headers['Cache-Control']==='private, no-store, max-age=0','REST success response private '.$route);
}

$callback=WP_CLI::$commands['mad4b authority enrollment-status'];
MAD4B_Host_V3_Owner_Console::$allow=true;
MAD4B_Host_V3_Remote_Handoff::$mode='normal';
MAD4B_Host_V3_Owner_Console::$site='fixture';
$callback([],[]);
check(json_decode(WP_CLI::$line,true)===$c::read(),'CLI returns shared enrollment action');
try{$callback(['foreign'],[]);exit(1);}catch(RuntimeException $e){check(true,'CLI rejects target override');}
