<?php
// Hermetic local request state, no WordPress or real registration.
define('ABSPATH',__DIR__);
class WP_Error{public $code; public $message; public $data; function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}function get_error_message(){return $this->message;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($c){return $GLOBALS['admin'];}
function add_action(...$a){if($a[0]==='admin_footer')$GLOBALS['footer']=$a[1];if($a[0]==='admin_post_mad4b_request_owner_enrollment')$GLOBALS['post_handler']=$a[1];if(in_array($a[0],['rest_api_init','wp_abilities_api_init'],true))$GLOBALS['hooks'][$a[0]]=$a[1];}
function register_rest_route($ns,$route,$args){$GLOBALS['routes'][$ns.$route]=$args;}
function wp_register_ability($name,$args){$GLOBALS['abilities'][$name]=$args;}
class FixtureRequest {
    private $params,$body,$files;
    function __construct($params=[],$body='',$files=[]){$this->params=$params;$this->body=$body;$this->files=$files;}
    function get_params(){return $this->params;}
    function get_body(){return $this->body;}
    function get_file_params(){return $this->files;}
}
define('WP_CLI',true);
class WP_CLI {
    static $commands=[],$output;
    static function add_command($name,$callback){self::$commands[$name]=$callback;}
    static function line($line){self::$output=$line;}
    static function error($message){throw new RuntimeException($message);}
}
class RedirectObserved extends Exception{}
function check_admin_referer($a){if($a!=='mad4b_request_owner_enrollment')throw new Exception('unexpected nonce action');$GLOBALS['nonce_checked']=true;}
function wp_safe_redirect($url,$status){if(empty($GLOBALS['nonce_checked'])||$url!=='/wp-admin/admin.php?page=mad4b-host-v3-owner-review'||$status!==303)throw new Exception('incorrect redirect');throw new RedirectObserved();}
function wp_json_encode($x,$f=0){return json_encode($x,$f);}
function get_option($k,$d=false){return $GLOBALS['saved']??$d;}
function add_option($k,$v,...$a){$GLOBALS['inserts']++;if(isset($GLOBALS['race_value'])){$GLOBALS['saved']=$GLOBALS['race_value'];unset($GLOBALS['race_value']);return false;}if(isset($GLOBALS['saved']))return false;$GLOBALS['saved']=$v;$GLOBALS['writes']++;return true;}
function esc_url($s){return $s;} function admin_url($s){return '/wp-admin/'.$s;}
function wp_nonce_field($s){echo 'nonce';} function submit_button($s){echo $s;}
class MAD4B_Authority_Enrollment_Read_Interface{static function permission(){return $GLOBALS['enrolled']?true:new WP_Error('denied');}static function delegation_preview(){throw new Exception('delegation must not gate foundational request');}}
class MAD4B_Host_V3_Owner_Console{const SITE='fixture';static function status_data(){return ['site_identity_verified'=>$GLOBALS['identity'],'company'=>$GLOBALS['company']??'mad4b-central','environment'=>$GLOBALS['environment']??'staging','site_uuid'=>$GLOBALS['site']??self::SITE];}}
require dirname(__DIR__).'/includes/class-mad4b-central-bootstrap-request.php';
$c=MAD4B_Central_Bootstrap_Request::class;
function fixture_contains($value,$needle){return strpos($value,$needle)!==false;}
function ck($ok,$m){if(!$ok)throw new Exception($m);echo "PASS $m\n";}
function render(){ob_start();($GLOBALS['footer'])();return ob_get_clean();}
$GLOBALS['admin']=true;$GLOBALS['enrolled']=true;$GLOBALS['identity']=true;$GLOBALS['writes']=0;$GLOBALS['inserts']=0;$_GET['page']='mad4b-host-v3-owner-review';
ck($c::local_status()['state']==='LOCAL_REQUEST_NOT_RECORDED','missing foundational request');
ck(fixture_contains(render(),'Record central enrollment request'),'action displayed independently of delegation');
ck(fixture_contains(render(),'mad4b-central-enrollment-panel')&&fixture_contains(render(),"human.querySelector('h2')")&&fixture_contains(render(),"insertAdjacentElement('afterend',panel)"),'request has actual Host Authority placement');
ck($GLOBALS['writes']===0,'read and render no writes');
ck(is_wp_error($c::submit(['site_uuid'=>'other'])),'scope override denied');
$r=$c::submit();ck($r['state']==='REQUEST_RECORDED_LOCALLY'&&!$r['authorization_conferred'],'exact request only');
ck($c::submit()===$r&&$GLOBALS['writes']===1,'idempotent request');
ck(!fixture_contains(render(),'<form')&&fixture_contains(render(),'Do not submit again'),'recorded request no duplicate action');
$GLOBALS['saved']=['unexpected'=>true];ck(is_wp_error($c::local_status())&&is_wp_error($c::submit()),'conflict refused');
unset($GLOBALS['saved']);$GLOBALS['identity']=false;ck(is_wp_error($c::submit())&&!fixture_contains(render(),'<form'),'unverified identity refused');
$GLOBALS['identity']=true;$GLOBALS['admin']=false;ck(is_wp_error($c::submit())&&render()==='','nonadministrator refused');
$GLOBALS['admin']=true;$GLOBALS['enrolled']=false;ck(is_wp_error($c::submit())&&render()==='','original permission refused');
ck($GLOBALS['writes']===1,'no extra writes');

$GLOBALS['admin']=true;$GLOBALS['enrolled']=true;$GLOBALS['saved']=$r['request'];
$redirected=false;try{($GLOBALS['post_handler'])();}catch(RedirectObserved $e){$redirected=true;}
ck($redirected&&$GLOBALS['nonce_checked']&&$GLOBALS['writes']===1,'successful recorded request returns to original page without duplicate write');

 // Transport parity: exact same local request, never an enrollment or grant.
($GLOBALS['hooks']['rest_api_init'])();($GLOBALS['hooks']['wp_abilities_api_init'])();
$route=$GLOBALS['routes']['mad4b-host-v3/v1/owner-enrollment-request'];
$ability=$GLOBALS['abilities']['mad4b/owner-enrollment-request'];
ck($c::OPTION==='mad4b_central_owner_enrollment_request_v1','exact owner request storage identity');
ck(isset($GLOBALS['routes']['mad4b-host-v3/v1/owner-enrollment-request']),'exact owner enrollment REST route registered');
ck(isset($GLOBALS['abilities']['mad4b/owner-enrollment-request']),'exact owner enrollment ability registered');
ck($route['methods']==='POST'&&$route['permission_callback']===[$c,'permission'],'REST route remains exact POST under original central permission');
$cli=WP_CLI::$commands['mad4b authority request-enrollment'];
ck($route['methods']==='POST'&&$route['permission_callback']===$ability['permission_callback'],'REST and ability share original permission');
ck($ability['execute_callback']===[$c,'submit']&&$ability['input_schema']['additionalProperties']===false&&$ability['meta']['annotations']['idempotent']===true&&$ability['meta']['public']===false,'exact private idempotent local write descriptor');
$rest=call_user_func($route['callback'],new FixtureRequest(['rest_route'=>'fixture','_wpnonce'=>'fixture']));
$native=call_user_func($ability['execute_callback'],[]);
$cli([],[]);
ck($rest===$native&&json_decode(WP_CLI::$output,true)===$native&&$native===$r&&$GLOBALS['writes']===1,'REST ability CLI and admin replay return the same request');
foreach([new FixtureRequest(['company'=>'anotherco']),new FixtureRequest([],'{}'),new FixtureRequest([], '', ['upload'=>[]])] as $bad){
    ck(is_wp_error(call_user_func($route['callback'],$bad)),'REST rejects scope body and files');
}
ck(is_wp_error(call_user_func($ability['execute_callback'],['environment'=>'production'])),'ability rejects scope override');
$cli_denied=false;
try{$cli([],['environment'=>'production']);}catch(RuntimeException $e){$cli_denied=true;}
ck($cli_denied,'CLI rejects scope override');
foreach(['company'=>'anotherco','environment'=>'production','site'=>'foreign'] as $field=>$value){
    $GLOBALS[$field]=$value;
    ck(is_wp_error($c::local_status())&&is_wp_error($c::submit()),'exact identity rejects '.$field.' drift');
    unset($GLOBALS[$field]);
}
$GLOBALS['enrolled']=false;
ck(is_wp_error(call_user_func($route['permission_callback']))&&is_wp_error(call_user_func($route['callback'],new FixtureRequest()))&&is_wp_error(call_user_func($ability['execute_callback'],[])),'permission enforced at all callback boundaries');
$GLOBALS['enrolled']=true;
unset($GLOBALS['saved']);$GLOBALS['race_value']=$r['request'];
ck($c::submit()===$r&&$GLOBALS['writes']===1,'concurrent identical insert is recovered by exact readback');
unset($GLOBALS['saved']);$GLOBALS['race_value']=['unexpected'=>true];
ck(is_wp_error($c::submit())&&$GLOBALS['saved']===['unexpected'=>true]&&$GLOBALS['writes']===1,'concurrent conflicting insert is not overwritten');

echo "CENTRAL_BOOTSTRAP_LOCAL_REQUEST_CONTRACT: PASS\n";
