<?php
/** Isolated native policy-definition cache; no database, network or live files. */
define('ABSPATH',__DIR__);
$hooks=[];$opts=[];$cache=[];$builds=0;$n=0;$redirect=null;$mode=$argv[1]??'fail';
class WP_Error{function __construct(public string $code){} function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function register_activation_hook(...$a){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,...$a){if($GLOBALS['mode']==='fail')return false;if($GLOBALS['mode']!=='mismatch')$GLOBALS['opts'][$k]=$v;return true;}
function apply_filters($h,$v,...$a){return $v;}
function has_filter(...$a){return false;}
function wp_get_environment_type(){return 'staging';}
function wp_using_ext_object_cache(){return true;}
function wp_is_mobile(){return false;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function absint($v){return abs((int)$v);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_current_blog_id(){return 1;}
function determine_locale(){return 'en';}
function wp_cache_get($k,$g){return $GLOBALS['cache'][$g][$k]??false;}
function wp_cache_set($k,$v,$g,$ttl){$GLOBALS['cache'][$g][$k]=$v;return true;}
function current_user_can($c){return $c==='manage_options';}
function check_admin_referer($a){}
function wp_unslash($v){return $v;}
function admin_url($p){return 'https://fixture.invalid/wp-admin/'.$p;}
function add_query_arg($k,$v,$u){return $u.'&'.$k.'='.$v;}
function wp_safe_redirect($u){$GLOBALS['redirect']=$u;}
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
$c=MAD4B_Pricing_Cache_Inheritance_V1::class;
ck(isset($c::registry_provider([])['pricing-cache-inheritance']),'native pricing cache provider discoverable');
ck(str_contains((new ReflectionClass($c))->getFileName(),'/mad4b-cache-lifecycle/includes/'),'original class owned by cache lifecycle');
$h=array_values(array_filter($hooks,static fn($v)=>is_array($v[1])&&$v[1][0]===$c&&$v[0]==='mad4b/policy_registry/providers'));ck(count($h)===1,'one policy provider registration');
foreach(['rate_price_amount','customer_quote','checkout_total','live_availability','currency_conversion_amount','rate_schedule_definition','unknown_resource'] as $surface){$v=$c::decision($surface);ck(!$v['cacheable']&&!$v['persistent_cache_activated']&&$v['ttl_seconds']===0,'native per-request '.$surface);}
$opts['home']='https://fixture.invalid';$build=static function(){++$GLOBALS['builds'];return ['packages'=>['strategy'=>'fixed']];};
ck($c::memoize_mode_policies($build)===$c::memoize_mode_policies($build)&&$builds===1,'normalized definition reuse only');
$opts['shared_product_pricing_policies']=['revision'=>2];$c::memoize_mode_policies($build);ck($builds===2,'policy change invalidates definition key in same request');
$opts[$c::OPTION]=['company'=>['mode'=>'private_only']];$c::memoize_mode_policies($build);$c::memoize_mode_policies($build);ck($builds===4,'local request-only setting respected');unset($opts[$c::OPTION]);
ck(!$c::metrics()['stores_quote_or_rate_amount'],'no quote or amount persistence');
$_POST=['scope'=>'company','scope_id'=>'','static_ttl'=>'120','mode'=>'auto'];
register_shutdown_function(static function()use($c){$success=$GLOBALS['mode']==='success';ck(str_contains((string)$GLOBALS['redirect'],$success?'pricing_cache_saved=1':'pricing_cache_error=config_write_unconfirmed'),'admin save reports exact storage outcome');ck($success?($GLOBALS['opts'][$c::OPTION]['company']['static_ttl']??null)===120:!isset($GLOBALS['opts'][$c::OPTION]),'settings readback matches outcome');echo "PASS {$GLOBALS['n']} assertions\n";});
$c::save_admin();
