<?php
/** Isolated native admin attribution regression, no update execution. */
define('ABSPATH',__DIR__);
class WP_Error { public $code;public $message;public $data;public function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;} }
function is_admin(){return $GLOBALS['admin'];}
function get_current_user_id(){return $GLOBALS['uid'];}
function current_user_can($cap){return $cap==='update_plugins' && $GLOBALS['cap'];}
class MAD4B_SCP_Site_Profile {
    public static function status(){return ['authority_ready'=>$GLOBALS['profile'],'site_uuid'=>'fixture'];}
    public static function origin_enrolled(){return $GLOBALS['origin'];}
    public static function site_urls_match_enrollment(){return true;}
    public static function managed_runtime_enabled(){return true;}
    public static function write_enabled(){return false;}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
$method=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'native_admin_update_principal_matches');
if(PHP_VERSION_ID<80100)$method->setAccessible(true);
$defaults=['admin'=>true,'uid'=>17,'cap'=>true,'profile'=>true,'origin'=>true];
$cases=[
    [[],17,'POST',true],
    [['uid'=>18],17,'POST',false],
    [['uid'=>0],17,'POST',false],
    [['cap'=>false],17,'POST',false],
    [['admin'=>false],17,'POST',false],
    [['profile'=>false],17,'POST',false],
    [['origin'=>false],17,'POST',false],
    [[],17,'GET',false],
    [[],0,'POST',false],
    [[],'17','POST',false],
];
foreach($cases as $i=>[$changes,$expected,$verb,$result]){
    foreach(array_replace($defaults,$changes) as $key=>$value)$GLOBALS[$key]=$value;
    $_SERVER['REQUEST_METHOD']=$verb;
    if($method->invoke(null,$expected)!==$result)throw new RuntimeException("native principal case $i");
}
echo "PASS: ".count($cases)." native admin principal cases; no remote grant issued\n";

$admission=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'replacement_principal_admission');
if(PHP_VERSION_ID<80100)$admission->setAccessible(true);
foreach($defaults as $key=>$value)$GLOBALS[$key]=$value;
$_SERVER['REQUEST_METHOD']='POST';
foreach([
 ['wordpress_admin_plugin_update',17,true],
 ['wordpress_admin_candidate_drift_bootstrap',17,true],
 ['wordpress_admin_plugin_update',null,'mad4b_self_update_native_admin_changed'],
 ['wordpress_admin_plugin_update',18,'mad4b_self_update_native_admin_changed'],
 ['governed_native_release_pull',17,'mad4b_self_update_native_admin_channel_mismatch'],
 ['governed_native_release_pull',null,true],
 ['governed_staging_recovery_cron',null,true],
 ['governed_file_upload',17,'mad4b_self_update_native_admin_channel_mismatch'],
] as [$channel,$expected_uid,$expected]){
 $r=$admission->invoke(null,$channel,$expected_uid);
 if($expected===true?$r!==true:!($r instanceof WP_Error)||$r->code!==$expected||$r->data['filesystem_replacement_attempted']!==false)throw new RuntimeException('channel principal mismatch: '.$channel);
}
$GLOBALS['cap']=false;
$r=$admission->invoke(null,'wordpress_admin_plugin_update',17);
if(!($r instanceof WP_Error)||$r->code!=='mad4b_self_update_native_admin_changed')throw new RuntimeException('revoked admin before replacement');
echo "PASS: 9 replacement principal cases; source admission still required\n";
