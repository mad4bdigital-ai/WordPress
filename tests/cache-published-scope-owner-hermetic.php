<?php
define('ABSPATH',__DIR__);
$opts=[];$hooks=[];$events=[];$fallback=[];$fail=false;$environment='staging';$n=0;
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function register_activation_hook(...$a){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,...$a){if($GLOBALS['fail'])return false;$GLOBALS['opts'][$k]=$v;return true;}
function wp_get_environment_type(){return $GLOBALS['environment'];}
function get_post_type($id){return $id===999?'tours-and-activities':'public-type-'.$id;}
function get_post_status($id){return 'publish';}
function get_post_type_object($t){return (object)['public'=>true];}
function get_taxonomy($t){return (object)['public'=>true];}
function sanitize_key($s){return $s;}
function absint($v){return abs((int)$v);}
function wp_rand($a,$b){return $a;}
function wp_json_encode($v){return json_encode($v);}
function do_action($h,...$args){$GLOBALS['events'][]=[$h,$args];}
function ck($v,$s){if(!$v)throw new RuntimeException($s);$GLOBALS['n']++;echo "PASS $s\n";}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
$c=MAD4B_Published_Content_Scope_Cache::class;
ck(isset($c::providers([])['mad4b-published-content-cache']),'provider discoverable without governor');
ck(!$c::hybrid_eligible()&&$c::global_required(true,['kind'=>'public_post_change','post_id'=>1])===true,'missing governor retains global invalidation');
ck($c::query_version('original',(object)['query_type'=>'posts','final_query'=>['post_type'=>'public-type-1']],['cache'=>true])==='original','missing governor retains generation');
if(true){function mad4b_render_query_invalidate($origin=null){$GLOBALS['fallback'][]=$origin;}function mad4b_render_query_effective_generation($q){return 'native';}}
ck($c::hybrid_eligible(),'existing governor enables original scope policy');
$environment='production';ck(!$c::hybrid_eligible(),'production still needs local opt in');$environment='staging';
$opts[$c::OPTION]=['status'=>'paused'];ck(!$c::hybrid_eligible(),'local paused policy preserved');unset($opts[$c::OPTION]);
ck($c::global_required(true,['kind'=>'post_meta','post_id'=>1,'meta_sensitive'=>1])===true,'sensitive metadata retains global path');
ck($c::global_required(true,['kind'=>'taxonomy','taxonomy'=>'price'])===true,'pricing taxonomy retains global path');
for($i=1;$i<=64;$i++)ck($c::global_required(true,['kind'=>'public_post_change','post_id'=>$i])===false,'public scope queued '.$i);
$c::commit();ck(count($opts)===64&&count($events)===64&&!$fallback,'all 64 scope epochs written and confirmed without old cap');
ck($c::global_required(true,['kind'=>'public_post_change','post_id'=>65])===false,'new scope queued');$fail=true;$c::commit();
ck(count($events)===64&&$fallback===[['kind'=>'scoped_epoch_write_failed']],'failed scope write invokes global fallback without false receipt');
$fail=false;$before=count($hooks);$c::on_original_itinerary_meta_change(1,999,'unrelated');ck(count($hooks)===$before,'unrelated metadata cannot queue repeater generation');
$c::on_original_itinerary_meta_change(2,999,'itinerary_item');$c::on_original_itinerary_meta_change(3,999,'itinerary_item');ck(count($hooks)===$before+1,'published itinerary batch queues one shutdown callback');
$c::commit_original_itinerary_repeater_generation();ck(isset($opts['mad4b_render_query_data_generation'])&&!isset($GLOBALS['mad4b_render_query_invalidation_origin']),'original repeater generation written and origin marker cleared');
$previous=$opts['mad4b_render_query_data_generation'];$c::commit_original_itinerary_repeater_generation();ck($opts['mad4b_render_query_data_generation']===$previous,'repeat commit without new edit is inert');
echo "PASS $n assertions\n";
