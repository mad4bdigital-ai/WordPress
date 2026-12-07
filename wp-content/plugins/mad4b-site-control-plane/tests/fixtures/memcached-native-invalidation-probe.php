<?php
// Disposable native PHP extension adapter: not a production drop-in.
if(PHP_SAPI!=="cli"||__DIR__!=="/fixture"){exit(2);}
define('ABSPATH',__DIR__); define('WP_CLI',true);
function wp_using_ext_object_cache(){return true;}
function wp_get_environment_type(){return 'local';}
function current_user_can($c){return $c==='manage_options';}
class WP_Error {
    public $code;
    public $message;
    function __construct($code, $message){$this->code=$code;$this->message=$message;}
}
function fixture_key($k,$g){return 'mad4b_fixture:'.hash('sha256',$g.':'.$k);}
function fixture_client(){
    if(!extension_loaded('memcached'))throw new RuntimeException('native extension required');
    static $client=null;
    if($client===null){
        $client=new Memcached();
        $client->setOption(Memcached::OPT_CONNECT_TIMEOUT,300);
        $client->setOption(Memcached::OPT_POLL_TIMEOUT,300);
        if(!$client->addServer('/fixture/socket/memcached.sock',0))
            throw new RuntimeException('fixture socket registration failed');
    }
    return $client;
}
function wp_cache_add($k,$v,$g,$ttl){
    return fixture_client()->add(fixture_key($k,$g),$v,$ttl);
}
function wp_cache_get($k,$g,$force=false,&$found=null){
    $c=fixture_client();$value=$c->get(fixture_key($k,$g));
    $found=$c->getResultCode()===Memcached::RES_SUCCESS;
    return $found?$value:false;
}
function wp_cache_delete($k,$g){
    return fixture_client()->delete(fixture_key($k,$g));
}
function wp_cache_incr($k,$by,$g){
    return fixture_client()->increment(fixture_key($k,$g),$by);
}
require '/fixture/diagnostics.php';
$r=MAD4B_SCP_Object_Cache_Diagnostics::cli_probe($argv[1],$argv[2]??'');
echo json_encode($r),PHP_EOL;exit($r instanceof WP_Error?1:0);
