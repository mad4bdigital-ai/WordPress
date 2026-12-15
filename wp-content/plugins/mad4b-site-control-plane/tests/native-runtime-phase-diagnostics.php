<?php
define('ABSPATH',__DIR__);define('MAD4B_SCP_VERSION','0.4.181');
$options=[];$hooks=[];$admin=false;$writes=0;$n=0;
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['writes']++;$GLOBALS['options'][$key]=$value;return true;}
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][]=$hook;}
function current_user_can($cap){return $GLOBALS['admin']&&$cap==='manage_options';}
function get_num_queries(){return 17;}
require dirname(__DIR__).'/includes/class-mad4b-scp-runtime-phase-diagnostics.php';
$c='MAD4B_SCP_Runtime_Phase_Diagnostics';
function expect($ok,$label){if(!$ok)throw new RuntimeException($label);$GLOBALS['n']++;echo "PASS $label\n";}
expect($c::classify('/wp-json/mcp/mad4b-chatgpt')==='mcp','exact MCP');
expect($c::classify('/index.php','/mcp/mad4b-chatgpt')==='mcp','plain permalink');
expect($c::classify('/wp-json/mcp/mad4b-chatgpt-foreign')==='','foreign MCP excluded');
expect($c::classify('/wp-json/')==='rest_index','REST control');
expect($c::classify('/wp-json/wpml/v1/rest/status')==='wpml','WPML control');
expect($c::classify('/oauth/mcp/token')==='oauth','OAuth');
expect($c::classify('/shop/')==='','frontend excluded');
expect($c::classify([],[])==='','malformed input');
expect($c::status()===['available'=>false],'private status');
$admin=true;
$r=$c::project(['family'=>'mcp','at'=>time(),'version'=>'0.4.181','http_status'=>401,'php_elapsed_ms'=>3.5,'phases_ms'=>['init'=>2.0,'secret'=>4],'token'=>'private','db_queries'=>-1]);
expect(!isset($r['token'])&&!isset($r['phases_ms']['secret']),'discard request data');
expect($r['db_queries']===null&&$r['php_elapsed_ms']===3.5,'numeric projection');
expect($c::project(['family'=>'mcp','at'=>time()-8*86400])===[],'expired row');
$options[$c::PREFIX.'mcp']=[$r,['family'=>'oauth','at'=>time()]];
$s=$c::status();expect(count($s['samples']['mcp'])===1&&!$s['capture_active'],'private bounded history');
$options[$c::WINDOW]=time()+300;expect($c::status()['capture_active'],'capture window');
$options[$c::WINDOW]=time()+601;expect(!$c::status()['capture_active'],'reject oversized window');
expect($writes===0,'status never writes');
$c::boot();expect(count($hooks)===0,'CLI capture excluded');
$until=time()+300;$options[$c::WINDOW]=$until;
foreach(['until'=>$until,'family'=>'wpml','phases'=>['init'=>2.5]] as $key=>$value){$p=new ReflectionProperty($c,$key);if(PHP_VERSION_ID<80100)$p->setAccessible(true);$p->setValue(null,$value);}
$c::finish();expect($writes===1&&count($c::status()['samples']['wpml'])===1,'capture stores sample');
$c::finish();expect($writes===1,'per-family write throttle');
$options[$c::WINDOW]=0;$c::finish();expect($writes===1,'stop prevents storage');
expect($c::classify('/.well-known/oauth-protected-resource/wp-json/mcp/mad4b-chatgpt')==='oauth','OAuth discovery not MCP');
expect($c::classify('/.well-known/oauth-authorization-server/oauth/mcp')==='oauth','OAuth issuer discovery');
expect($c::project(['family'=>'mcp','at'=>time(),'phases_ms'=>'bad'])['phases_ms']===[],'malformed phase storage');
$family=new ReflectionProperty($c,'family');if(PHP_VERSION_ID<80100)$family->setAccessible(true);$family->setValue(null,'mcp');
$request=new class {function get_route(){return '/mcp/mad4b-chatgpt';}};
$other=new class {function get_route(){return '/wp/v2/types/post';}};
$result=new stdClass();
expect($c::authentication_begin($result)===$result&&$c::authentication_end($result)===$result,'authentication result preserved');
expect($c::dispatch_begin($result,null,$other)===$result,'unrelated dispatch result preserved');
expect($c::dispatch_begin($result,null,$request)===$result,'dispatch result preserved');
expect($c::dispatch_end($result,null,$other)===$result,'nested dispatch ignored');
expect($c::dispatch_end($result,null,$request)===$result,'dispatch completion preserved');
foreach(['authentication_ms','dispatch_ms'] as $k){$prop=new ReflectionProperty($c,$k);if(PHP_VERSION_ID<80100)$prop->setAccessible(true);expect(is_float($prop->getValue())&&$prop->getValue()>=0,$k.' recorded');}
expect($c::span_begin('mcp_registration')===null,'disabled span is inert');
$capture=new ReflectionProperty($c,'capture');if(PHP_VERSION_ID<80100)$capture->setAccessible(true);$capture->setValue(null,true);
expect($c::span_begin('unknown')===null,'unknown span excluded');
$outer=$c::span_begin('mcp_registration');$inner=$c::span_begin('skill_certification');
expect($c::observe_query($result,'private sql',0.025,'private stack')===$result,'query filter result preserved');
expect($c::http_begin(false,[],'https://example.test/private')===false,'HTTP filter preserved');
$c::http_end(null,'response',null,[],'https://example.test/private');
$c::http_begin(false,[],'https://example.test/duplicate');
$c::http_begin(false,[],'https://example.test/duplicate');
$c::http_end(null,'response',null,[],'https://example.test/duplicate');
$c::http_end(null,'response',null,[],'https://example.test/duplicate');
$c::span_end($inner);$c::span_end($outer);
$until=time()+300;$options[$c::WINDOW]=$until;
foreach(['until'=>$until,'family'=>'rest_core'] as $key=>$value){$prop=new ReflectionProperty($c,$key);if(PHP_VERSION_ID<80100)$prop->setAccessible(true);$prop->setValue(null,$value);}
$c::finish();$rows=$c::status()['samples']['rest_core'];$last=end($rows);
expect($last['callback_spans']['mcp_registration']['count']===1&&$last['callback_spans']['skill_certification']['count']===1,'nested explicit spans');
expect($last['observed_db']['skill_certification']['count']===1&&$last['observed_db']['skill_certification']['ms']===25.0,'native SQL signal attributed');
expect($last['observed_http']['skill_certification']['count']===1,'paired HTTP attributed');
expect($last['http_unpaired']===2,'ambiguous same URL group excluded');
expect(strpos(json_encode($last),'private')===false,'no SQL URL or arguments stored');
$bad=$c::project(['family'=>'mcp','at'=>time(),'callback_spans'=>['mcp_registration'=>['count'=>1,'ms'=>4,'queries'=>1],'secret'=>['count'=>1,'ms'=>7]]]);
expect(!isset($bad['callback_spans']['secret']),'unknown span storage ignored');
$seed=['family'=>'mcp','version'=>'0.4.181','build_sha256'=>str_repeat('a',64),'method'=>'GET','http_status'=>401];
$now=time();$samples=[];
foreach([100,105,95,300] as $i=>$value){$samples[]=$seed+['at'=>$now-60+$i*15,'php_elapsed_ms'=>$value,'phases_ms'=>['init'=>$value/2],'callback_spans'=>['mcp_registration'=>['count'=>1,'ms'=>$value/4,'queries'=>3]]];}
$analysis=MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$samples]);
$m=$analysis['families']['mcp'];
expect($m['state']==='ABOVE_HISTORICAL_ENVELOPE'&&$m['baseline_count']===3,'dynamic historical regression');
expect($m['metrics']['request.php_elapsed_ms']['median_ms']===100.0,'historical median');
expect($m['ranked_increases'][0]['metric']==='phase.init','rank observed increases');
expect(!$analysis['root_cause_proven']&&!$analysis['automatic_repair'],'analysis non authorizing');
$wrong=$samples;$wrong[1]['method']='POST';expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$wrong])['families']['mcp']['state']==='INSUFFICIENT_COMPARABLE_HISTORY','method cohort isolation');
$wrong=$samples;$wrong[1]['build_sha256']=str_repeat('b',64);expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$wrong])['families']['mcp']['baseline_count']===2,'exact build isolation');
$wrong=$samples;$wrong[1]['http_status']=200;expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$wrong])['families']['mcp']['baseline_count']===2,'response status isolation');
$wrong=$samples;$wrong[1]['at']=$wrong[3]['at'];expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$wrong])['families']['mcp']['baseline_count']===2,'same timestamp not historical');
$normal=$samples;$normal[3]['php_elapsed_ms']=103;expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze(['mcp'=>$normal])['families']['mcp']['state']==='WITHIN_HISTORICAL_ENVELOPE','normal observed variation');
expect(MAD4B_SCP_Runtime_Performance_Analysis::analyze([])['families']['oauth']['state']==='NO_SAMPLES','missing samples explicit');
// Exercise actual admin handler, including permission, method and nonce failures.
class FixtureStop extends RuntimeException {}
function wp_die($message,$title='',$args=[]){throw new FixtureStop((string)($args['response']??0));}
function check_admin_referer($action){if(!($GLOBALS['nonce_ok']??false)||$action!==MAD4B_SCP_Runtime_Phase_Diagnostics::POST_ACTION)throw new FixtureStop('nonce');}
function admin_url($path){return 'https://fixture.test/wp-admin/'.$path;}
function wp_safe_redirect($url){throw new FixtureStop('redirect');}
function capture_result($c){try{$c::admin_capture();}catch(FixtureStop $e){return $e->getMessage();}return 'unexpected';}
$before=$writes;$admin=false;$_SERVER['REQUEST_METHOD']='POST';$_POST=['capture_mode'=>'start'];$nonce_ok=true;
expect(capture_result($c)==='403'&&$writes===$before,'capture denies non-admin');
$admin=true;$_SERVER['REQUEST_METHOD']='GET';
expect(capture_result($c)==='405'&&$writes===$before,'capture requires POST');
$_SERVER['REQUEST_METHOD']='POST';$nonce_ok=false;
expect(capture_result($c)==='nonce'&&$writes===$before,'capture rejects invalid nonce');
$nonce_ok=true;$_POST=['capture_mode'=>['start']];
expect(capture_result($c)==='400'&&$writes===$before,'capture rejects malformed mode');
$_POST=['capture_mode'=>'start'];
expect(capture_result($c)==='redirect'&&$writes===$before+1&&$c::status()['capture_active'],'admin starts capture');
$_POST=['capture_mode'=>'stop'];
expect(capture_result($c)==='redirect'&&$writes===$before+2&&!$c::status()['capture_active'],'admin stops capture');
// Exercise source-owned Skill observer on the existing protocol fastpath.
class MAD4B_SCP_MCP_Request_Scope {static function current_request_is_protocol_hotpath(){return true;}}
require dirname(__DIR__).'/includes/class-mad4b-scp-skill-runtime-certification.php';
$before=$writes;
$skill=MAD4B_SCP_Skill_Runtime_Certification::observe();
expect($writes===$before&&$skill['state']==='pending','skill hotpath retains historical read semantics');
$stack=new ReflectionProperty($c,'span_stack');if(PHP_VERSION_ID<80100)$stack->setAccessible(true);
expect($stack->getValue()===[],'skill early return closes span');
echo "TOTAL $n PASS\n";
