<?php
function wp_json_encode($x){return json_encode($x);}
function fixture_log($x){$GLOBALS['logs'][]=$x;}
class MAD4B_SCP_OAuth_Resource_Bridge {static $verified=true; static function verified_bearer_active(){return self::$verified;}}
class Fixture {	private static function observe_fixed_developer_read( $response, $request ) {
		try {
			if ( ! is_object( $response ) || ! method_exists( $response, 'get_status' ) || ! method_exists( $response, 'get_data' ) ) return;
			$body = $request->get_json_params();
			if ( ! is_array( $body ) || 'tools/call' !== ( $body['method'] ?? '' ) ) return;
			$name = $body['params']['name'] ?? '';
			if ( ! in_array( $name, array( 'mad4b-developer-discover', 'mad4b-developer-info' ), true ) ) return;
			$data = $response->get_data();
			if ( $data instanceof stdClass ) $data = (array) $data;
			if ( is_object( $data ) && method_exists( $data, 'toArray' ) ) $data = $data->toArray();
			if ( ! is_array( $data ) ) $data = array();
			$rpc = $data['error'] ?? null;
			if ( is_object( $rpc ) && method_exists( $rpc, 'toArray' ) ) $rpc = $rpc->toArray();
			if ( $rpc instanceof stdClass ) $rpc = (array) $rpc;
			$result = $data['result'] ?? null;
			if ( is_object( $result ) && method_exists( $result, 'toArray' ) ) $result = $result->toArray();
			if ( $result instanceof stdClass ) $result = (array) $result;
			$status = (int) $response->get_status();
			$event = array( 'tool' => $name, 'http_status' => $status,
				'outcome' => $status >= 400 ? 'http_error' : ( is_array( $rpc ) ? 'rpc_error' : ( is_array( $result ) ? ( ! empty( $result['isError'] ) ? 'tool_error' : 'result' ) : 'unknown' ) ),
				'verified_bearer' => class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false ) && MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() );
			$code = $data['code'] ?? '';
			if ( is_string( $code ) && preg_match( '/^mad4b_[a-z0-9_]{1,96}$/D', $code ) ) $event['wp_error_code'] = $code;
			if ( is_array( $rpc ) && is_int( $rpc['code'] ?? null ) ) $event['rpc_error_code'] = $rpc['code'];
			// Only verified requests are logged; never persist arguments, result content, messages or identifiers.
			if ( $event['verified_bearer'] ) fixture_log( '[MAD4B fixed developer read] ' . wp_json_encode( $event ) );
		} catch ( Throwable $ignored ) { /* Observation must not change the response. */ }
	}
public static function run($response,$request){self::observe_fixed_developer_read($response,$request);}}
class Req {function __construct(private array $body){}function get_json_params(){return $this->body;}}
class Res {function __construct(private int $status,private mixed $data){}function get_status(){return $this->status;}function get_data(){return $this->data;}}
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo 'PASS '.$m.PHP_EOL;}
function run($n,$status,$data,$verified=true){$GLOBALS['logs']=[];MAD4B_SCP_OAuth_Resource_Bridge::$verified=$verified;$r=new Res($status,$data);Fixture::run($r,new Req(['method'=>'tools/call','params'=>['name'=>$n,'arguments'=>['secret'=>'never-log']]]));return implode('', $GLOBALS['logs']);}
$n='mad4b-developer-info';$l=run($n,503,['code'=>'mad4b_mcp_catalog_not_ready','message'=>'never-log']);ck(str_contains($l,'mad4b_mcp_catalog_not_ready')&&!str_contains($l,'never-log'),'bounded HTTP code no payload');
$l=run($n,200,['error'=>['code'=>-32603,'message'=>'never-log']]);ck(str_contains($l,'-32603')&&!str_contains($l,'never-log'),'RPC code no message');
$l=run('mad4b-developer-discover',200,['result'=>['isError'=>true,'content'=>['never-log']]]);ck(str_contains($l,'tool_error')&&!str_contains($l,'never-log'),'tool error no content');
ck(run($n,200,['result'=>['content'=>['never-log']]],false)==='','unverified bearer not logged');
ck(run('mad4b-developer-execute',200,['result'=>[]])==='','execution not observed');
ck(str_contains(run($n,200,['result'=>(object)['content'=>['never-log']]]),'result'),'object result observed');
