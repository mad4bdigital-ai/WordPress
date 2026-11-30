<?php
/** Hermetic exact-size streamed release transport fixture. No real network or updates. */
define('ABSPATH', __DIR__);
define('MAD4B_SCP_VERSION','fixture');
class WP_Error {
    public $code;
    public function __construct($code,$message='',$data=[]) {$this->code=$code;}
    public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function trailingslashit($v){return rtrim($v,'/').'/';}
function wp_mkdir_p($p){return mkdir($p,0700,true);}
function wp_generate_uuid4(){return bin2hex(random_bytes(16));}
function wp_remote_retrieve_response_code($v){return $v['code'];}
class MAD4B_SCP_Policy {
    public static function prepare_backup_root(){return $GLOBALS['root'];}
}
function wp_safe_remote_get($url,$opts){
    $GLOBALS['calls']++;
    $GLOBALS['last']=$opts;
    $GLOBALS['path']=$opts['filename'];
    $h=fopen($opts['filename'],'wb');
    ftruncate($h,$GLOBALS['actual']);
    fclose($h);
    return ['code'=>200];
}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
$GLOBALS['root']=sys_get_temp_dir().'/mad4b-stream-size-'.bin2hex(random_bytes(8));
mkdir($GLOBALS['root'],0700);
$GLOBALS['calls']=0;
$method=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'download_governed_release_to_protected_storage');
if(PHP_VERSION_ID<80100)$method->setAccessible(true);
$manifest=['package_url'=>'https://example.invalid/fixture.zip','size_bytes'=>19695559];
try{
    $GLOBALS['actual']=$manifest['size_bytes'];
    $path=$method->invoke(null,$manifest);
    check(is_string($path)&&filesize($path)===$manifest['size_bytes'],'exact current candidate size streamed');
    check($GLOBALS['last']['stream']===true&&$GLOBALS['last']['limit_response_size']===$manifest['size_bytes']+1,'exact response budget including sentinel');
    unlink($path);
    foreach([-1,1] as $delta){
        $GLOBALS['actual']=$manifest['size_bytes']+$delta;
        $error=$method->invoke(null,$manifest);
        check(is_wp_error($error)&&$error->code==='mad4b_self_update_native_size_mismatch'&&!file_exists($GLOBALS['path']),'reject mismatched size '.$delta.' and clean up');
    }
    $before=$GLOBALS['calls'];
    foreach([0,-1,'19695559',MAD4B_SCP_Self_Update::MAX_UPLOAD_BYTES+1] as $bad){
        $error=$method->invoke(null,array_replace($manifest,['size_bytes'=>$bad]));
        check(is_wp_error($error)&&$error->code==='mad4b_self_update_manifest_size_invalid'&&$GLOBALS['calls']===$before,'invalid or unbounded size never starts transfer');
    }
}finally{
    $dir=$GLOBALS['root'].'/control-plane-upload-staging';
    if(is_dir($dir)){foreach(glob($dir.'/*') as $p)unlink($p);rmdir($dir);}
    rmdir($GLOBALS['root']);
}
