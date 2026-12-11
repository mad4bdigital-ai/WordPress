<?php
/** Isolated common source plan policy; never calls the installer. */
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
$m=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'source_admission_preflight');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
function ck($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
$sha=str_repeat('a',40);
$target=['source_commit_sha'=>$sha];
ck(!$m->invoke(null,$target)['preflight_ready'],'missing source provider');
if(true){class MAD4B_Release_Source_Admission {
    public static $response=[]; public static $calls=[];
    static function check($sha){self::$calls[]=$sha;return self::$response;}
}}
foreach(['',str_repeat('b',39),str_repeat('B',40),1,[]] as $bad)
    ck(!$m->invoke(null,['source_commit_sha'=>$bad])['preflight_ready'],'invalid identity rejected');
ck(MAD4B_Release_Source_Admission::$calls===[],'invalid target does not invoke provider');
foreach([null,false,1,'true',[],['preflight_ready'=>1],['preflight_ready'=>'true']] as $bad) {
    MAD4B_Release_Source_Admission::$response=$bad;
    ck(!$m->invoke(null,$target)['preflight_ready'],'nonboolean proof rejected');
}
MAD4B_Release_Source_Admission::$response=['preflight_ready'=>true,'source_sha'=>str_repeat('b',40)];
ck(!$m->invoke(null,$target)['preflight_ready'],'foreign commit rejected');
MAD4B_Release_Source_Admission::$response=['preflight_ready'=>true,'authorizing'=>true,'source_sha'=>$sha];
ck(!$m->invoke(null,$target)['preflight_ready'],'claimed authority rejected');
MAD4B_Release_Source_Admission::$response=['preflight_ready'=>false,'source_sha'=>'','blockers'=>['signed_host_preflight_missing']];
ck($m->invoke(null,$target)['blockers']===['signed_host_preflight_missing'],'original missing evidence preserved');
MAD4B_Release_Source_Admission::$response=['preflight_ready'=>true,'source_sha'=>$sha,'authorizing'=>false];
ck($m->invoke(null,$target)['preflight_ready']===true,'exact admitted source');
echo "SOURCE_PLAN_POLICY_PASS\n";
