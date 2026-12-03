<?php
// Disposable protocol adapter: not a production drop-in.
if(PHP_SAPI!=="cli"||__DIR__!=="/fixture"){exit(2);}
define('ABSPATH',__DIR__); define('WP_CLI',true);
function wp_using_ext_object_cache(){return true;}
function wp_get_environment_type(){return 'local';}
function current_user_can($c){return $c==='manage_options';}
class WP_Error {public $code; public $message; function __construct($code,$message){$this->code=$code;$this->message=$message;}}
function fixture_key($k,$g){return 'mad4b_fixture:'.hash('sha256',$g.':'.$k);}
function fixture_socket(){
    $s=@stream_socket_client('unix:///fixture/socket/memcached.sock',$errno,$errstr,1);
    if($s)stream_set_timeout($s,1);
    return $s;
}
function wp_cache_add($k,$v,$g,$ttl){
    $s=fixture_socket(); if(!$s)return false;
    $v=(string)$v; $k=fixture_key($k,$g);
    fwrite($s,"add $k 0 $ttl ".strlen($v)."\r\n$v\r\n");
    $r=fgets($s); fclose($s); return $r==="STORED\r\n";
}
function wp_cache_get($k,$g,$force=false,&$found=null){
    $found=false; $s=fixture_socket(); if(!$s)return false;
    $k=fixture_key($k,$g); fwrite($s,"get $k\r\n");$r=fgets($s);
    if(!is_string($r)||strpos($r,"VALUE $k ")!==0){fclose($s);return false;}
    $v=fgets($s);$end=fgets($s);fclose($s);
    if($end!=="END\r\n"||!is_string($v))return false;
    $found=true;return (int)trim($v);
}
function wp_cache_delete($k,$g){
    $s=fixture_socket(); if(!$s)return false;
    $k=fixture_key($k,$g); fwrite($s,"delete $k\r\n");$r=fgets($s);fclose($s);
    return $r==="DELETED\r\n";
}
function wp_cache_incr($k,$by,$g){
    $s=fixture_socket(); if(!$s)return false;
    $k=fixture_key($k,$g); fwrite($s,"incr $k $by\r\n");$r=fgets($s);fclose($s);
    return is_string($r)&&ctype_digit(trim($r))?(int)trim($r):false;
}
require '/fixture/diagnostics.php';
$r=MAD4B_SCP_Object_Cache_Diagnostics::cli_probe($argv[1],$argv[2]??'');
echo json_encode($r),PHP_EOL;exit($r instanceof WP_Error?1:0);
