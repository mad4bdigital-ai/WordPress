<?php
/** Isolated filesystem-only boundary tests; never runs the upgrader. */
define('ABSPATH',__DIR__);
class WP_Error {public $code;public $message;public $data;function __construct($code,$message='',$data=[]){$this->code=$code;$this->message=$message;$this->data=$data;}}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
$m=new ReflectionMethod(MAD4B_SCP_Self_Update::class,'replacement_archive_binding');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$path=tempnam(sys_get_temp_dir(),'mad4b-archive-binding-');
try{
 file_put_contents($path,'original fixture bytes');
 $target=['archive_sha256'=>hash_file('sha256',$path),'size_bytes'=>filesize($path)];
 $verified=['archive_sha256'=>$target['archive_sha256']];
 ck($m->invoke(null,$path,$target,$verified)===true,'exact protected archive accepted');
 foreach([['size_bytes'=>0],['size_bytes'=>24*1024*1024+1],['archive_sha256'=>'invalid'],['size_bytes'=>(string)$target['size_bytes']]] as $change){
  $r=$m->invoke(null,$path,array_replace($target,$change),$verified);
  ck(is_wp_error($r)&&$r->code==='mad4b_self_update_replacement_archive_identity_invalid','invalid reviewed target rejected');
 }
 $r=$m->invoke(null,$path,$target,['archive_sha256'=>str_repeat('a',64)]);
 ck(is_wp_error($r)&&$r->code==='mad4b_self_update_replacement_archive_identity_invalid','mismatched verification result rejected');
 file_put_contents($path,str_repeat('x',$target['size_bytes']));
 $r=$m->invoke(null,$path,$target,$verified);
 ck(is_wp_error($r)&&$r->code==='mad4b_self_update_replacement_archive_changed','same-size substituted bytes rejected');
 file_put_contents($path,'short');
 ck(is_wp_error($m->invoke(null,$path,$target,$verified)),'different-size archive rejected');
 file_put_contents($path,'original fixture bytes');
 $link=$path.'.link';symlink($path,$link);
 try{ck(is_wp_error($m->invoke(null,$link,$target,$verified)),'symlink substitution rejected');}finally{unlink($link);}
 unlink($path);
 ck(is_wp_error($m->invoke(null,$path,$target,$verified)),'missing archive rejected');
}finally{if(is_file($path))unlink($path);}
