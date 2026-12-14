<?php
/** Isolated source ownership and denied-cache read isolation. */
define('ABSPATH',__DIR__);define('DAY_IN_SECONDS',86400);
$hooks=[];$groups=[];$opts=[];$n=0;$mode=$argv[1]??'native';
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function register_activation_hook(...$a){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,...$a){if(!empty($GLOBALS['fail_write']))return false;$GLOBALS['opts'][$k]=$v;return true;}
function apply_filters($h,$v,...$a){return $h==='mad4b/render_query/global_invalidation_required'&&!empty($GLOBALS['skip_global'])?false:$v;}
function wp_rand($a,$b){return $a;}
function wp_using_ext_object_cache(){return true;}
function wp_generate_uuid4(){static $i=0;return ++$i===1?'fixture-request-uuid':'fixture-generation-'.$i;}
function wp_cache_add_non_persistent_groups($g){$GLOBALS['groups']=array_merge($GLOBALS['groups'],$g);}
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
$root=dirname(__DIR__).'/wp-content';$original=$root.'/mu-plugins/mad4b-render-query-governor.php';$native=$root.'/plugins/mad4b-cache-lifecycle/includes/render-governor/mad4b-render-query-governor.php';
if($mode==='legacy')require $original;
if($mode==='partial'){function mad4b_render_query_market_identity(){return [];}}
require $root.'/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
foreach($hooks as [$h,$cb,$p])if($h==='plugins_loaded'&&$p===7&&$cb instanceof Closure)$cb();
ck(hash_file('sha256',$original)===hash_file('sha256',$native),'exact governor source retained');
ck(hash_file('sha256',dirname($original).'/includes/mad4b-adaptive-render-profile-v1.php')===hash_file('sha256',dirname($native).'/includes/mad4b-adaptive-render-profile-v1.php'),'exact profile dependency retained');
if($mode==='partial'){ck(!function_exists('mad4b_render_query_invalidate'),'partial owner retained without redeclaration');echo "PASS $n assertions\n";return;}
ck((new ReflectionFunction('mad4b_render_query_invalidate'))->getFileName()===($mode==='legacy'?$original:$native),'exact single owner');
$callbacks=array_values(array_filter($hooks,static fn($r)=>$r[0]==='jet-engine/query-builder/query/after-query-setup'));
$owned=array_values(array_filter($callbacks,static fn($r)=>$r[1] instanceof Closure&&str_ends_with((new ReflectionFunction($r[1]))->getFileName(),'/mad4b-render-query-governor.php')));
ck(count($owned)===2,'one early policy and one final denial hook');
$q=(object)['id'=>4,'name'=>'Rates','query_type'=>'posts','cache_query'=>true,'cache_expires'=>900,'cache_group'=>'previous-shared-group'];
$opts['mad4b_render_query_governor']='off';$owned[0][1]($q);
ck(!$q->cache_query&&$q->cache_expires===0&&str_starts_with($q->cache_group,'mad4b-rg-bypass-')&&$q->cache_group!=='previous-shared-group','denied read quarantined from prior shared group');
ck(in_array($q->cache_group,$groups,true),'request group declared nonpersistent');
$q->cache_group='another-shared-group';$owned[1][1]($q);ck($q->cache_group==='mad4b-rg-bypass-fixture-request-uuid','late native denial also quarantines group');
ck(class_exists('MAD4B_Adaptive_Render_Profile_V1',false),'original profile available');
ck(!mad4b_render_query_scope_bump('invalid','properties'),'unknown scope rejected');
ck(mad4b_render_query_scope_bump('post_type','properties'),'original scoped generation confirms storage');
$key=mad4b_render_query_scope_option('post_type','properties');$old=$opts[$key];$fail_write=true;ck(!mad4b_render_query_scope_bump('post_type','properties')&&$opts[$key]===$old,'failed epoch write never qualifies');$fail_write=false;
$skip_global=true;mad4b_render_query_invalidate(['kind'=>'fixture_scoped']);ck(!isset($opts['mad4b_render_query_data_generation']),'scoped admission preserves original global generation');$skip_global=false;
mad4b_render_query_invalidate(['kind'=>'fixture_unknown']);ck(isset($opts['mad4b_render_query_data_generation'],$opts['mad4b_render_query_global_safety_generation_v1'])&&!isset($GLOBALS['mad4b_render_query_invalidation_origin']),'unknown origin retains native global fallback');
$owned_hooks=array_values(array_filter($hooks,static fn($r)=>$r[0]==='mad4b/render_query/invalidate'&&$r[1]==='mad4b_render_query_invalidate'));ck(count($owned_hooks)===1,'one original global invalidation callback');
echo "PASS $n assertions\n";
