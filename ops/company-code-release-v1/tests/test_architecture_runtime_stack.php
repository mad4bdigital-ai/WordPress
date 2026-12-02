<?php
require dirname(__DIR__).'/architecture_runtime_stack.php';
class StackChild {}
class StackReceiver {
    public StackChild $query;
    private StackChild $secret;
    public string $token='private fixture token';
    public function __construct(){ $this->query=new StackChild();$this->secret=new StackChild(); }
    public function render($observer){return $this->leaf($observer,'private fixture argument');}
    public function leaf($observer,$argument){return $observer->capture(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS|DEBUG_BACKTRACE_PROVIDE_OBJECT,64),['provider'=>$this]);}
}
$observer=new MAD4B_Architecture_Runtime_Stack(dirname(__DIR__,2),['company-code-release-v1/tests']);
$obj=new StackReceiver();
$r=$obj->render($observer);
$frames=$r['frames'];
if(count($frames)!==2||$frames[0]['symbol']!=='stackreceiver::leaf'||$frames[1]['adjacent_callee']!==0||
    $frames[0]['receiver']['object_ordinal']!==$frames[1]['receiver']['object_ordinal']||
    $frames[0]['receiver']['object_ordinal']!==$r['native_objects']['provider']['object_ordinal'])throw new RuntimeException('incorrect runtime binding');
if($frames[0]['receiver']['object_properties'][0]['property']!=='query'||count($frames[0]['receiver']['object_properties'])!==1||
    str_contains(json_encode($r),'private fixture')||str_contains(json_encode($r),'secret')||$r['coverage_complete']||$r['authorizing'])throw new RuntimeException('runtime observation privacy');
echo "RUNTIME_STACK: PASS exact receiver identity, adjacent stack, raw public property types and privacy\n";
