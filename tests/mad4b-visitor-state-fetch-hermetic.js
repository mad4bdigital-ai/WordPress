const assert = require('node:assert/strict');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const source = 'wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-visitor-state-batch.php';
function render(defer) {
  const fixture = `define('ABSPATH',__DIR__);function add_action(...$a){}function add_filter(...$a){}function get_option($k,$d){return $k==='mad4b_visitor_preference_eager_v1'?'${defer?'off':'on'}':'on';}function is_admin(){return false;}function wp_doing_ajax(){return false;}function admin_url($s){return 'https://fixture.invalid/wp-admin/'.$s;}function wp_json_encode($s){return json_encode($s);}require '${source}';MAD4B_Visitor_State_Batch::head();echo MAD4B_Visitor_State_Batch::eager_shortcode('<form class="country-switcher"></form>','mad4b_country_switcher');`;
  const html = execFileSync('php',['-r',fixture],{cwd:root,encoding:'utf8'});
  assert.equal(html.includes('?.read()?.catch(function(){});'), !defer);
  assert(!html.includes('travelBookingNationalityServerFirstPaint=true'));
  return html.match(/<script id="mad4b-visitor-preference-batch"[^>]*>([\s\S]*?)<\/script>/)[1];
}
async function check(defer) {
  let calls=0, timeout, cleared=0, options, ready;
  const data={contract:'mad4b.visitor-preferences.batch.v1',country:{country:''},nationality:{country:''}};
  const window={};
  const document={readyState:'loading',addEventListener(name,fn,opt){assert.equal(name,'DOMContentLoaded');assert.equal(opt.once,true);ready=fn;}};
  const ctx={window,document,AbortController,
    setTimeout(fn,ms){assert.equal(ms,6500);timeout=fn;return 1},
    clearTimeout(id){assert.equal(id,1);cleared++},
    fetch(url,opt){calls++;options=opt;assert.equal(url,'https://fixture.invalid/wp-admin/admin-ajax.php?action=mad4b_visitor_preference_state');if(calls===1)return new Promise((resolve,reject)=>opt.signal.addEventListener('abort',()=>reject(Error('timeout'))));return Promise.resolve({ok:true,json:()=>Promise.resolve({success:true,data})});}};
  vm.runInNewContext(render(defer),ctx);
  const api=window.MAD4BVisitorPreferenceBatch;
  const first=api.read();assert.equal(api.read(),first);
  if(defer){assert.equal(calls,0);assert.equal(timeout,undefined);document.readyState='interactive';ready();await Promise.resolve();}
  assert.equal(calls,1);assert.equal(options.cache,'no-store');assert.equal(options.credentials,'same-origin');
  timeout();await assert.rejects(first,/timeout/);assert.equal(cleared,1);
  assert.equal(await api.read(),data);assert.equal(calls,2);assert.equal(cleared,2);
  assert.equal(await api.read(),data);assert.equal(calls,2);
}
(async()=>{await check(false);console.log('PASS eager deduplication, deadline and failure recovery');await check(true);console.log('PASS deferred DOM readiness, deduplication, deadline, private fetch and recovery');})().catch(e=>{console.error(e);process.exitCode=1});
const cookieFixture = `
define('ABSPATH', __DIR__);
function add_action(...$args){} function add_filter(...$args){}
function wp_doing_ajax(){return $GLOBALS['ajax'];}
function is_user_logged_in(){return $GLOBALS['logged'];}
function WC(){return (object)['session'=>$GLOBALS['session']];}
class MAD4B_Country_Switcher {static function saved_country(){return 'EG';}}
class Travel_Booking_Traveller_Nationality_Switcher {
 static function selected_manual(){return in_array($_COOKIE['travel_booking_nationality_preference_v1']??null,['verified-old','canonical-EG'],true)?'EG':'';}
 static function canonical_cookie($country){return 'canonical-'.$country;}
}
class FixtureSession {function has_session(){return false;}function get_session_data(){return ['existing'=>'data'];}}
require '${source}';
$method = new ReflectionMethod('MAD4B_Visitor_State_Batch','cookie_updates');
$key='travel_booking_nationality_preference_v1';
function trial($cookie,$changes=[]){
 global $method,$key;
 $_COOKIE=[$key=>$cookie,'mad4b_country_selected_v1'=>'legacy-country'];
 $_SERVER=['REQUEST_METHOD'=>'GET'];$_GET=['action'=>'mad4b_visitor_preference_state'];
 $GLOBALS['ajax']=true;$GLOBALS['logged']=false;$GLOBALS['session']=null;
 foreach($changes as $k=>$v){
  if($k==='cookie')$_COOKIE[$v]='1';
  elseif($k==='auth')$_SERVER['HTTP_AUTHORIZATION']='fixture';
  elseif($k==='method')$_SERVER['REQUEST_METHOD']=$v;
  elseif($k==='action')$_GET['action']=$v;
  else $GLOBALS[$k]=$v;
 }
 return $method->invoke(null,['explicit'=>true]);
}
echo json_encode([
 trial('verified-old'),trial('canonical-EG'),trial('forged'),trial(['bad']),
 trial('verified-old',['cookie'=>'wp_woocommerce_session_fixture']),
 trial('verified-old',['cookie'=>'wordpress_logged_in_fixture']),
 trial('verified-old',['session'=>new FixtureSession]),
 trial('verified-old',['logged'=>true]),trial('verified-old',['auth'=>true]),
 trial('verified-old',['method'=>'POST']),trial('verified-old',['ajax'=>false]),
 trial('verified-old',['action'=>'other'])
]);
`;
const updates=JSON.parse(execFileSync('php',['-r',cookieFixture],{cwd:root,encoding:'utf8'}));
assert.deepEqual(updates[0],{travel_booking_nationality_preference_v1:'canonical-EG'});
assert.equal(updates.length,12);
assert(updates.slice(1).every(x=>Array.isArray(x)&&x.length===0));
console.log('PASS 12 provider-owned cookie cases; missing API, invalid input, sessions and authentication remain untouched');
