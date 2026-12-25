<?php
namespace DynamicFilterSEOBridge\Presentation {
 class PresentationResolver {
  public $ctx;
  public $vals;
  public function __construct($ctx, $vals){$this->ctx=$ctx;$this->vals=$vals;}
  public function slot($id){return '';}
  public function value($key,$c=null){return $this->vals[$key]??'';}
  public function context(){return $this->ctx;}
  public function slotRows($id,$alias){return [];}
 }
}
namespace {
 function add_filter($name,$callback,$priority=10,$args=1){$GLOBALS['filters'][$name][$priority][]=$callback;}
 function absint($x){return abs((int)$x);}
 function add_action($name,$callback,$priority=10,$args=1){}
 function sanitize_key($x){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$x));}
 abstract class Jet_Engine_Base_Macros {
  public function __construct(){add_filter('jet-engine/listings/macros-list',[$this,'register_macros']);}
  abstract public function macros_tag();abstract public function macros_name();abstract public function macros_callback($args=[]);abstract public function macros_args();
  public function register_macros($list){$list[$this->macros_tag()]=['label'=>$this->macros_name(),'cb'=>[$this,'_macros_callback'],'args'=>$this->macros_args()];return $list;}
  public function _macros_callback($args=[]){return $this->macros_callback($args);}
 }
 function check($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
 require dirname(__DIR__).'/includes/JetEngine/ListingIntegration.php';

 function run_macros($ctx,$vals){
  $GLOBALS['filters']=[];
  $r=new \DynamicFilterSEOBridge\Presentation\PresentationResolver($ctx,$vals);
  $i=new \DynamicFilterSEOBridge\JetEngine\ListingIntegration($r);
  $i->registerMacros();
  $filters=$GLOBALS['filters']['jet-engine/listings/macros-list'];ksort($filters);
  $list=[];foreach($filters as $group)foreach($group as $fn)$list=$fn($list);
  return [$i,$list];
 }

 // Active plural state
 [$i,$list]=run_macros(['active'=>true,'in_scope'=>true,'runtime_ready'=>true,'filters'=>['location'=>12,'style'=>5],'terms'=>['location'=>['term_id'=>12,'slug'=>'cairo','name'=>'Cairo']]],['title'=>'Cairo Tours','result_count'=>'12']);
 $obj=$i->neutralFilterContextObject();
 check($obj->dfsb_context===true,'dfsb_context flag present');
 check($obj->active_filter_count===2,'active_filter_count=2');
 check($obj->has_filters==='yes','has_filters=yes');
 check($obj->result_summary==='12 results','result_summary plural');
 check(call_user_func($list['dfsb_filter_context_value']['cb'],['field'=>'title','fallback'=>'All Tours'])==='Cairo Tours','context value title');
 check(call_user_func($list['dfsb_filter_context_value']['cb'],['field'=>'missing_field','fallback'=>'All Tours'])==='All Tours','missing field returns fallback');
 check(call_user_func($list['dfsb_filter_result_summary']['cb'],['fallback'=>'Browse all'])==='12 results','summary plural');
 check(call_user_func($list['dfsb_filter_result_summary']['cb'],['singular'=>'%d tour','plural'=>'%d tours','fallback'=>'Browse all'])==='12 tours','custom plural');

 // Active singular state
 [,$list1]=run_macros(['active'=>true,'in_scope'=>true,'runtime_ready'=>true,'filters'=>['location'=>12]],['title'=>'Solo','result_count'=>'1']);
 check(call_user_func($list1['dfsb_filter_result_summary']['cb'],['singular'=>'%d tour','plural'=>'%d tours','fallback'=>'Browse all'])==='1 tour','custom singular');

 // Inactive / cleared state returns exact fallback (never blank)
 [,$list2]=run_macros(['active'=>false,'in_scope'=>true,'runtime_ready'=>true,'filters'=>[]],[]);
 check(call_user_func($list2['dfsb_filter_context_value']['cb'],['field'=>'title','fallback'=>'Tours & Activities'])==='Tours & Activities','cleared state restores fallback');
 check(call_user_func($list2['dfsb_filter_result_summary']['cb'],['fallback'=>'All tours'])==='All tours','cleared summary restores fallback');
 check(count(array_filter(array_keys($list2),static function($k){return strpos($k,'dfsb_')!==0&&preg_match('/_filter_(?:context_value|result_summary)$/',$k);}))===0,'strictly neutral dfsb_ tags only');

 echo 'DFSB_NEUTRAL_JETENGINE_CONTEXT_MACROS: PASS'.PHP_EOL;
}
