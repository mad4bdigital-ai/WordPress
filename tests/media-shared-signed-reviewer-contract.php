<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code,public string $message=''){} function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_filter(...$a){}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-adapter.php';
$c=MAD4B_Universal_Media_Apply_V1::class;$m=new ReflectionMethod(MAD4B_Composite_Media_Adapter_V1::class,'actor');
ck($c::signed_media_reviewer()->code==='mad4b_media_signed_host_required','missing signed provider denied');
ck($m->invoke(null)->code==='mad4b_composite_signed_host_required','composite missing provider denied');
if(true){class MAD4B_SCP_Context_Authority{static $p=[];static function ai_review_policy_status(){return self::$p;}}}
if(true){class MAD4B_SCP_Host_Agent_Bridge{static $active=false,$agent=[],$site=[],$bound=true,$throws=false;static function binding_ready(){return self::$bound;}static function active(){if(self::$throws)throw new RuntimeException('fixture');return self::$active;}static function agent(){return self::$agent;}static function site(){return self::$site;}}}
$h=MAD4B_SCP_Host_Agent_Bridge::class;$p=MAD4B_SCP_Context_Authority::class;
$h::$active=true;$h::$agent=['public_id'=>'agent'];$h::$site=['site_uuid'=>'site'];$p::$p=['ready'=>true,'mode'=>'ai_only','ai_agent_public_id'=>'agent'];
$r=$c::signed_media_reviewer();$a=$m->invoke(null);
ck(is_array($r)&&$r['site_uuid']==='site'&&$r['agent_public_id']==='agent','original active signed actor retained');
ck(is_array($a)&&$a['site_uuid']===$r['site_uuid']&&$a['agent_public_id']===$r['agent_public_id'],'composite resolves same actor');
foreach([['ready'=>false],['mode'=>'human_only'],['ai_agent_public_id'=>'other']] as $change){
 $old=$p::$p;$p::$p=array_replace($old,$change);
 ck($c::signed_media_reviewer()->code==='mad4b_media_ai_reviewer_not_delegated','router rejects '.array_key_first($change));
 ck($m->invoke(null)->code==='mad4b_composite_ai_delegate_unavailable','composite rejects '.array_key_first($change));
 $p::$p=$old;
}
$h::$agent=['public_id'=>''];$p::$p['ai_agent_public_id']='';
ck(is_wp_error($c::signed_media_reviewer())&&is_wp_error($m->invoke(null)),'empty matching reviewer denied');
$h::$agent=['public_id'=>'agent'];$p::$p['ai_agent_public_id']='agent';$h::$site=[];
ck(is_wp_error($c::signed_media_reviewer())&&is_wp_error($m->invoke(null)),'missing site denied');
$h::$site=['site_uuid'=>'site'];$h::$active=false;
ck($c::signed_media_reviewer()->code==='mad4b_media_signed_host_required'&&$m->invoke(null)->code==='mad4b_composite_signed_host_required','request revocation rechecked');

ck($c::signed_transport_binding_observed()&&!$c::signed_transport_request_active(),'binding never implies active request');
$h::$active=true;ck($c::signed_transport_request_active(),'original active request observed');
$h::$throws=true;ck(!$c::signed_transport_request_active(),'provider exception fails closed');
$h::$throws=false;$h::$active=false;$h::$bound=false;ck(!$c::signed_transport_binding_observed()&&!$c::signed_transport_request_active(),'revoked binding and inactive request remain separate');
