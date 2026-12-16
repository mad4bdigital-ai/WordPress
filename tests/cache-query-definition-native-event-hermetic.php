<?php
namespace Jet_Engine\Query_Builder {
 final class Manager {
  public $data;
  public static $instance;
  public static function instance(){return self::$instance;}
 }
}
namespace {
define('ABSPATH',__DIR__.'/');
const ROOT=__DIR__.'/../wp-content/plugins/mad4b-cache-lifecycle/includes/';
require ROOT.'query-definition-observer.php';
require ROOT.'control.php';
function check($ok,$label){if(!$ok)throw new \RuntimeException($label);echo "PASS $label\n";}
function add_filter(...$args){}
function add_action($hook,$cb,$priority=10,$accepted=1){
 $GLOBALS['actions'][$hook][$priority][]=[$cb,$accepted];
}
function has_action($hook,$callback){
 foreach($GLOBALS['actions'][$hook]??[] as $p=>$rows)
  foreach($rows as $row)if($row[0]===$callback)return $p;
 return false;
}
function do_action($hook,...$args){
 $rows=$GLOBALS['actions'][$hook]??[];ksort($rows);
 foreach($rows as $items)foreach($items as [$cb,$n])
  call_user_func_array($cb,array_slice($args,0,$n));
}
function did_action($hook){return $hook==='jet-engine/query-builder/after-queries-setup'&&$GLOBALS['registry_ready']?1:0;}
function get_current_blog_id(){return $GLOBALS['blog'];}
function is_serialized($s){return is_string($s)&&str_starts_with($s,'a:');}
function maybe_serialize($v){return serialize($v);}
function maybe_unserialize($v){return unserialize($v);}
function add_option($key,$value,...$args){if($GLOBALS['wpdb']->raw!==null)return false;$GLOBALS['wpdb']->raw=serialize($value);return true;}
function wp_cache_delete(...$args){return true;}
function mad4b_render_query_invalidate(){++$GLOBALS['invalidations'];}
class DB {
 public $options='wp_options',$last_error='',$raw=null,$writes=0;
 function prepare($sql,...$args){return $sql;}
 function get_var($sql){return $this->raw;}
 function update($table,$data,$where){
  if($this->raw!==$where['option_value'])return 0;
  $this->raw=$data['option_value'];++$this->writes;return 1;
 }
}
class Registry {
 public $rows=[],$reads=0,$table="post_types",$query_args=["status"=>"query"],$db,$count_override=null;
 function __construct(){$this->db=$this;}
 function count($table,$scope){return $this->count_override??count($this->rows);}
 function query($table,$scope,$filter,$cached){check($cached===false&&$scope===["status"=>"query"],"native scoped uncached read");return $this->get_raw();}
 function reset_raw_cache(){}
 function get_raw(){++$this->reads;return $this->rows;}
}
$actions=[];$blog=1;$registry_ready=true;$invalidations=0;$wpdb=new DB();
$registry=new Registry();
$manager=new \Jet_Engine\Query_Builder\Manager();$manager->data=$registry;
\Jet_Engine\Query_Builder\Manager::$instance=$manager;
$observer=MAD4B_Query_Definition_Observer_V1::class;
$control=MAD4B_Cache_Lifecycle_Control_V1::class;
$update='jet-engine/query-builder/after-query-update';$delete='jet-engine/query-builder/after-query-delete';
$mk=static fn($id,$value)=>['id'=>(string)$id,'slug'=>null,'status'=>'query','labels'=>serialize([]),'args'=>serialize(['limit'=>$value]),'meta_fields'=>serialize([])];
$registry->rows=[$mk(5,1),$mk(7,1)];
$control::boot();
check(has_action($control::HOOK,[$observer,'observe'])!==false,'existing periodic recovery retained');
check(has_action($update,[$observer,'request_native_observation'])!==false&&has_action($delete,[$observer,'request_native_observation'])!==false,'both native mutation events bind observer');
$control::bind_query_delete_generation();
check(has_action($delete,'mad4b_render_query_invalidate')===false,'no partial or unproven Governor ownership');
add_action($update,'mad4b_render_query_invalidate',40,0);
do_action('plugins_loaded');do_action('plugins_loaded');
check(count($actions[$delete][40])===1,'existing Governor receives one deletion bridge');
check($observer::observe()['state']==='baseline_observed','initial baseline observed without mutation');
$registry->rows=[$mk(5,2),$mk(7,1)];
do_action($update,['untrusted'=>'ignored']);do_action($update,['untrusted'=>'ignored']);
$registry->rows=[$mk(5,3)];do_action($delete,7);
check(count($actions['shutdown'][50])===1&&$registry->reads===1,'multiple writes register a single deferred observation');
check($invalidations===3,'immediate existing generation fence still receives update and delete');
do_action('shutdown');$state=unserialize($wpdb->raw);
check($registry->reads===2&&$wpdb->writes===1,'one authoritative registry read and CAS write');
check(array_column($state['pending'],'kind')===['changed','removed'],'final update and deletion detected together');
check($state['pending'][5]['after']===$observer::snapshot($registry->rows)[5],'persisted final source hash not hook payload');
do_action('shutdown');check($registry->reads===2,'repeated shutdown callback cannot rescan same mutation');
$registry->rows=[$mk(5,4)];do_action($update);
$blog=2;do_action('shutdown');check($registry->reads===2,'different blog never reads or writes another registry');
$blog=1;$registry_ready=false;do_action('shutdown');
check($registry->reads===2&&$wpdb->writes===1,'unready native registry leaves durable state untouched');
$registry_ready=true;$observer::observe();
check($registry->reads===3&&$wpdb->writes===2,'existing periodic recovery picks up missed native request');
$registry->rows=[];$beforeDeletion=$invalidations;$registry->count_override=1;
check($observer::observe()['state']==='registry_unavailable'&&$wpdb->writes===2&&$invalidations===$beforeDeletion,'partial empty read rejected');
$registry->count_override=null;
check($observer::observe()['state']==='observed'&&$wpdb->writes===3,'confirmed final deletion persisted');
check(unserialize($wpdb->raw)['hashes']===[],'empty registry recorded');
check($invalidations===$beforeDeletion+1,'confirmed final deletion fences native query cache generation once');
echo "QUERY_DEFINITION_NATIVE_EVENT: PASS\n";
}
