<?php
/** Isolated bootstrap and negative cache admission tests; no database or headers. */
define('ABSPATH',__DIR__);
$hooks=[];$opts=[];$bound=true;$environment='staging';$n=0;
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function register_activation_hook(...$a){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function wp_get_environment_type(){return $GLOBALS['environment'];}
function is_front_page(){return true;}
function is_post_type_archive(...$a){return false;}
function is_tax(...$a){return false;}
function is_singular(...$a){return false;}
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
class MAD4B_Experience_Site_Scope_V1{static function bound(){return $GLOBALS['bound'];}}
$root=dirname(__DIR__).'/wp-content';
$legacy=$root.'/plugins/mad4b-platform/modules/infra/mad4b-company-browser-html-policy.php';
if(($argv[1]??'native')==='legacy')require $legacy;
require $root.'/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
$c=MAD4B_Company_Browser_HTML_Policy::class;
$native=$root.'/plugins/mad4b-cache-lifecycle/includes/company-browser-html-policy.php';
ck(hash_file('sha256',$native)===hash_file('sha256',$legacy),'original policy bytes preserved');
ck((new ReflectionClass($c))->getFileName()===(($argv[1]??'native')==='legacy'?$legacy:$native),'existing owner retained or native selected');
$matches=array_values(array_filter($hooks,static fn($r)=>is_array($r[1])&&$r[1][0]===$c));
ck($matches===[['mad4b/policy_registry/providers',[$c,'provider'],20],['template_redirect',[$c,'apply_headers'],9999]],'one provider hook and one original response hook');
$provider=$c::provider(['existing'=>['keep'=>true]]);ck($provider['existing']['keep']&&$provider['browser-html-public']['policy_id']==='browser.html.cache','provider does not replace other owners');
ck($provider['browser-html-public']['fields']['home_ttl_seconds']['max']===1800,'bounded original TTL');
ck(!$c::market_scope_verified(),'missing market identity denies eligibility');
ck(!$c::eligible(),'CLI never qualifies for browser cache');
$bound=false;ck(!$c::enabled(),'unbound company denies cache');$bound=true;
$environment='production';unset($_SERVER['MAD4B_IP_MARKET_CACHE_GATE']);ck(!$c::enabled(),'production defaults off without original isolation gate');
$environment='staging';$opts['mad4b_browser_html_public_v1']='off';ck(!$c::enabled(),'explicit local off retained');
$opts['mad4b_browser_html_public_v1']='on';$cfg=$c::config();ck($cfg['ttl_seconds']===1800&&!$cfg['private_content_cached']&&!$cfg['market_specific_html_cached'],'original config remains bounded and non-authorizing');
ck(!$c::eligible(),'config cannot override CLI or missing market gate');
echo "PASS $n assertions\n";
