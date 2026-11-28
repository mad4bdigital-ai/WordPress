<?php
/** Isolated source-boundary test, with no WordPress boot or install. */
define('ABSPATH',__DIR__);
class WP_Error {
    public $code;public $message;public $data;
    function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}
}
function is_wp_error($r){return $r instanceof WP_Error;}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
$m=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'replacement_source_admission');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo 'PASS '.$m.PHP_EOL;}
$sha=str_repeat('a',40);
$r=$m->invoke(null,['source_commit_sha'=>$sha]);
ck(is_wp_error($r)&&$r->code==='mad4b_release_preflight_verifier_missing','missing original source provider blocks');
if(true){class MAD4B_Release_Source_Admission {
    public static $result=null;public static $calls=[];
    static function require_for_release($sha){self::$calls[]=$sha;return self::$result;}
}}
foreach(['',str_repeat('A',40),str_repeat('a',39),42,[]] as $bad){
    $r=$m->invoke(null,['source_commit_sha'=>$bad]);
    ck(is_wp_error($r)&&$r->code==='mad4b_self_update_target_source_invalid','reject invalid commit identity');
}
ck(MAD4B_Release_Source_Admission::$calls===[],'invalid target never reaches source verifier');
foreach([null,false,0,1,'true',[],['preflight_ready'=>true]] as $bad){
    MAD4B_Release_Source_Admission::$result=$bad;
    $r=$m->invoke(null,['source_commit_sha'=>$sha]);
    ck(is_wp_error($r)&&$r->code==='mad4b_release_source_preflight_required','reject non-boolean or denied admission');
}
$denied=new WP_Error('fixture_signed_source_denied');
MAD4B_Release_Source_Admission::$result=$denied;
ck($m->invoke(null,['source_commit_sha'=>$sha])===$denied,'preserve original provider denial');
MAD4B_Release_Source_Admission::$result=true;
ck($m->invoke(null,['source_commit_sha'=>$sha])===true,'accept exact original verified source');
ck(count(array_unique(MAD4B_Release_Source_Admission::$calls))===1&&end(MAD4B_Release_Source_Admission::$calls)===$sha,'provider receives exact source identity only');
