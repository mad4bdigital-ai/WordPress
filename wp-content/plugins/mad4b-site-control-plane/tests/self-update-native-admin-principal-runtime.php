<?php
/** Isolated native admin attribution regression, no update execution. */
define('ABSPATH',__DIR__);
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
