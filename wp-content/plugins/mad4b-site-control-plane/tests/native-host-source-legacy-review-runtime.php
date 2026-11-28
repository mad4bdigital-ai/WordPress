<?php
/** Hermetic compatibility test. No site, signer, grants or mutations. */
define('ABSPATH', __DIR__);
class WP_Error {
    private $code;
    function __construct($code, $message='') {$this->code=$code;}
    function get_error_code(){return $this->code;}
}
function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][]=[$hook,$callback,$priority];}
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_register_ability($name,$data){$GLOBALS['abilities'][$name]=$data;return true;}
function ck($value,$message){if(!$value)throw new RuntimeException($message);echo "PASS ".$message.PHP_EOL;}
require dirname(__DIR__).'/includes/class-mad4b-scp-native-host-source-release-review.php';
$c=MAD4B_SCP_Native_Host_Source_Release_Review::class;
$input=['ability_name'=>$c::ABILITY,'operation_id'=>'host.source.release',
    'host_scope'=>'host:fixture','owner_id'=>'fixture-owner','git_commit'=>str_repeat('a',40),
    'owner_catalog_sha256'=>str_repeat('b',64),'plan_sha256'=>str_repeat('c',64)];
ck($c::request_input($input)===$input,'original exact ticket preserved');
ck($c::request_input(array_merge($input,['wp_user_id'=>1])) instanceof WP_Error,'unexpected principal denied');
foreach(['git_commit','owner_catalog_sha256','plan_sha256','host_scope','operation_id','ability_name'] as $field){
    $bad=$input;$bad[$field]='!';ck($c::request_input($bad) instanceof WP_Error,'reject invalid '.$field);
}
$c::boot();ck(count($GLOBALS['hooks'])===1,'original single registration hook');
($GLOBALS['hooks'][0][1])();$a=$GLOBALS['abilities'][$c::ABILITY];
ck($a['meta']['public']===false&&$a['meta']['show_in_rest']===false&&$a['meta']['mcp']['public']===false,'not a public REST or MCP operation');
ck(call_user_func($a['permission_callback'],$input)->get_error_code()==='mad4b_host_source_native_issuer_not_enrolled','valid ticket still denied execution');
ck(call_user_func($a['execute_callback'],$input)->get_error_code()==='mad4b_host_source_native_issuer_not_enrolled','direct callback also denied');
$prior=$a;$c::register_ability();ck($GLOBALS['abilities'][$c::ABILITY]===$prior,'existing registration not replaced');

 // Exact validation is distinct from authority; even well-shaped alternate
 // inputs are only review candidates and never executable by this provider.
$reordered=array_reverse($input,true);
ck($c::request_input($reordered)===$reordered,'canonical fields accepted independently of input order');
foreach($input as $field=>$value){
    $missing=$input;unset($missing[$field]);
    ck($c::request_input($missing) instanceof WP_Error,'reject missing '.$field);
    $typed=$input;$typed[$field]=array($value);
    ck($c::request_input($typed) instanceof WP_Error,'reject non-string '.$field);
}
foreach(['owner_id'=>'!','host_scope'=>'host:../foreign','git_commit'=>str_repeat('A',40),'plan_sha256'=>str_repeat('c',64)."\n"] as $field=>$value){
    $bad=$input;$bad[$field]=$value;
    ck($c::request_input($bad) instanceof WP_Error,'reject malformed exact identity '.$field);
}
ck($a['input_schema']['additionalProperties']===false&&$a['input_schema']['required']===$c::OPERATION_INPUT,'descriptor preserves exact legacy fields');
foreach([$input,$reordered,[],null] as $candidate){
    ck($c::can_execute($candidate)->get_error_code()==='mad4b_host_source_native_issuer_not_enrolled','permission never grants host release');
    ck($c::execute($candidate)->get_error_code()==='mad4b_host_source_native_issuer_not_enrolled','direct execution remains denied');
}
