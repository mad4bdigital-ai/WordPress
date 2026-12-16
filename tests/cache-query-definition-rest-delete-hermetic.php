<?php
namespace Jet_Engine\Query_Builder\Rest {
    final class Delete_Query {public function callback() {}}
}
namespace {
define('ABSPATH',__DIR__.'/');
final class MAD4B_Query_Definition_Observer_V1 {
    public static int $requested=0;
    public static function request_native_observation():void {++self::$requested;}
}
class WP_Error {}
class WP_REST_Response {
    public function __construct(private $data,private int $status=200){}
    public function get_status():int {return $this->status;}
    public function get_data(){return $this->data;}
}
class Fake_Request {
    public function __construct(private string $method,private string $route){}
    public function get_method():string{return $this->method;}
    public function get_route():string{return $this->route;}
}
function add_filter($hook,$callback,$priority=10,$args=1){
    $GLOBALS['filters'][$hook][$priority][]=[$callback,$args];
}
function add_action($hook,$callback,$priority=10,$args=1){
    $GLOBALS['actions'][$hook][$priority][]=[$callback,$args];
}
function is_wp_error($response):bool {return $response instanceof WP_Error;}
function rest_ensure_response($response){return $response;}
function check($ok,string $message):void{
    if(!$ok)throw new \RuntimeException($message);
    ++$GLOBALS['checks'];echo "PASS $message\n";
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/control.php';
$GLOBALS['checks']=0;$GLOBALS['filters']=[];$GLOBALS['actions']=[];
$owner=MAD4B_Cache_Lifecycle_Control_V1::class;
$owner::boot();
check(($GLOBALS['filters']['rest_request_after_callbacks'][100][0][0]??null)===[$owner,'observe_query_rest_delete'],'native REST hook registered under existing owner');
check(($GLOBALS['filters']['rest_request_after_callbacks'][100][0][1]??null)===3,'native REST hook receives response handler request');
$endpoint=new \Jet_Engine\Query_Builder\Rest\Delete_Query();
$handler=['callback'=>[$endpoint,'callback']];
$request=new Fake_Request('DELETE','/jet-engine/v2/delete-query/67');
$response=new WP_REST_Response(['success'=>true]);
$call=static function($reply,$args=null,$route=null) use ($owner,$handler,$request){return $owner::observe_query_rest_delete($reply,$args??$handler,$route??$request);};
check($call($response)===$response&&MAD4B_Query_Definition_Observer_V1::$requested===1,'successful exact native delete only schedules authoritative read');
$initial=MAD4B_Query_Definition_Observer_V1::$requested;
check($call(new WP_REST_Response(['success'=>false])) instanceof WP_REST_Response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'rejected native response does not schedule');
check($call(new WP_REST_Response(['success'=>'true'])) instanceof WP_REST_Response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'string-like success does not schedule');
check($call(new WP_REST_Response([])) instanceof WP_REST_Response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'missing success does not schedule');
check($call(new WP_REST_Response(['success'=>true],500)) instanceof WP_REST_Response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'non-success HTTP status does not schedule');
check($call(new WP_REST_Response('invalid')) instanceof WP_REST_Response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'invalid payload does not schedule');
check($call(new WP_Error()) instanceof WP_Error&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'WordPress errors do not schedule');
check($call($response,$handler,new Fake_Request('GET','/jet-engine/v2/delete-query/67'))===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'GET is not observed');
check($call($response,$handler,new Fake_Request('DELETE','/jet-engine/v2/delete-query/abc'))===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'nonnumeric query IDs excluded');
check($call($response,$handler,new Fake_Request('DELETE','/jet-engine/v2/edit-query/67'))===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'different native endpoint excluded');
check($call($response,['callback'=>[new \stdClass(),'callback']])===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'wrong callback owner rejected');
check($call($response,['callback'=>[$endpoint,'other_method']])===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'wrong callback method rejected');
check($call($response,['callback'=>'untrusted'])===$response&&MAD4B_Query_Definition_Observer_V1::$requested===$initial,'untrusted string callback rejected');
echo "QUERY_DEFINITION_REST_DELETE: PASS {$GLOBALS['checks']} cases\n";
}
