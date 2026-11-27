<?php
// Hermetic local request state, no WordPress or real registration.
define('ABSPATH',__DIR__);
class WP_Error{public $code; public $message; public $data; function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($c){return $GLOBALS['admin'];}
function add_action(...$a){if($a[0]==='admin_footer')$GLOBALS['footer']=$a[1];if($a[0]==='admin_post_mad4b_request_owner_enrollment')$GLOBALS['post_handler']=$a[1];}
class RedirectObserved extends Exception{}
function check_admin_referer($a){if($a!=='mad4b_request_owner_enrollment')throw new Exception('unexpected nonce action');$GLOBALS['nonce_checked']=true;}
function wp_safe_redirect($url,$status){if(empty($GLOBALS['nonce_checked'])||$url!=='/wp-admin/admin.php?page=mad4b-host-v3-owner-review'||$status!==303)throw new Exception('incorrect redirect');throw new RedirectObserved();}
function wp_json_encode($x,$f=0){return json_encode($x,$f);}
function get_option($k,$d=false){return $GLOBALS['saved']??$d;}
function add_option($k,$v,...$a){$GLOBALS['saved']=$v;$GLOBALS['writes']++;return true;}
function esc_url($s){return $s;} function admin_url($s){return '/wp-admin/'.$s;}
function wp_nonce_field($s){echo 'nonce';} function submit_button($s){echo $s;}
class MAD4B_Authority_Enrollment_Read_Interface{static function permission(){return $GLOBALS['enrolled']?true:new WP_Error('denied');}static function delegation_preview(){throw new Exception('delegation must not gate foundational request');}}
class MAD4B_Host_V3_Owner_Console{const SITE='fixture';static function status_data(){return ['site_identity_verified'=>$GLOBALS['identity'],'company'=>'mad4b-central','environment'=>'staging','site_uuid'=>self::SITE];}}
require dirname(__DIR__).'/includes/class-mad4b-central-bootstrap-request.php';
$c=MAD4B_Central_Bootstrap_Request::class;
function ck($ok,$m){if(!$ok)throw new Exception($m);echo "PASS $m\n";}
function render(){ob_start();($GLOBALS['footer'])();return ob_get_clean();}
$GLOBALS['admin']=true;$GLOBALS['enrolled']=true;$GLOBALS['identity']=true;$GLOBALS['writes']=0;$_GET['page']='mad4b-host-v3-owner-review';
ck($c::local_status()['state']==='LOCAL_REQUEST_NOT_RECORDED','missing foundational request');
ck(str_contains(render(),'Record central enrollment request'),'action displayed independently of delegation');
ck(str_contains(render(),'mad4b-central-enrollment-panel')&&str_contains(render(),"human.querySelector('h2')")&&str_contains(render(),"insertAdjacentElement('afterend',panel)"),'request has actual Host Authority placement');
ck($GLOBALS['writes']===0,'read and render no writes');
ck(is_wp_error($c::submit(['site_uuid'=>'other'])),'scope override denied');
$r=$c::submit();ck($r['state']==='REQUEST_RECORDED_LOCALLY'&&!$r['authorization_conferred'],'exact request only');
ck($c::submit()===$r&&$GLOBALS['writes']===1,'idempotent request');
ck(!str_contains(render(),'<form')&&str_contains(render(),'Do not submit again'),'recorded request no duplicate action');
$GLOBALS['saved']=['unexpected'=>true];ck(is_wp_error($c::local_status())&&is_wp_error($c::submit()),'conflict refused');
unset($GLOBALS['saved']);$GLOBALS['identity']=false;ck(is_wp_error($c::submit())&&!str_contains(render(),'<form'),'unverified identity refused');
$GLOBALS['identity']=true;$GLOBALS['admin']=false;ck(is_wp_error($c::submit())&&render()==='','nonadministrator refused');
$GLOBALS['admin']=true;$GLOBALS['enrolled']=false;ck(is_wp_error($c::submit())&&render()==='','original permission refused');
ck($GLOBALS['writes']===1,'no extra writes');

$GLOBALS['admin']=true;$GLOBALS['enrolled']=true;$GLOBALS['saved']=$r['request'];
$redirected=false;try{($GLOBALS['post_handler'])();}catch(RedirectObserved $e){$redirected=true;}
ck($redirected&&$GLOBALS['nonce_checked']&&$GLOBALS['writes']===1,'successful recorded request returns to original page without duplicate write');
