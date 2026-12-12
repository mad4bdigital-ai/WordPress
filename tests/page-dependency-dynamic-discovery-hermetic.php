<?php
require __DIR__.'/page-dependency-ordinary-owner-hermetic.php';
function get_option($key,$default=false){return $key==='mad4b_page_dependency_schema_v1'?'installed':$default;}
function absint($v){return abs((int)$v);}
function wp_json_encode($v){return json_encode($v);}
function wp_convert_hr_to_bytes($v){return $GLOBALS['fixture_memory_limit']??-1;}
$c=MAD4B_Page_Dependency_Cache::class;
$prop=static function($name){$p=new ReflectionProperty(MAD4B_Page_Dependency_Cache::class,$name);if(PHP_VERSION_ID<80100)$p->setAccessible(true);return $p;};
$prop('collecting')->setValue(null,true);
for($i=1;$i<=320;$i++)$c::depend('post:'.$i);
for($i=1;$i<=40;$i++)$c::observe_query((object)['id'=>$i,'query_type'=>'posts','final_query'=>['post_type'=>'page','post_status'=>'publish']]);
pd_check(count($prop('edges')->getValue())===401,'all 320 posts and 81 query dependencies retained');
pd_check(count($prop('queries')->getValue())===40,'all 40 unique supported queries retained');
for($i=1;$i<=40;$i++)$c::observe_query((object)['id'=>$i,'query_type'=>'posts','final_query'=>['post_type'=>'page','post_status'=>'publish']]);
pd_check(count($prop('queries')->getValue())===40,'duplicate queries do not consume new inventory');
$c::observe_query((object)['id'=>41,'query_type'=>'posts','final_query'=>['post_type'=>'page','meta_query'=>[['key'=>'foo']]]]);
pd_check(count($prop('queries')->getValue())===40 && $prop('unknown')->getValue(),'unsupported predicate remains unknown');
$prop('unknown')->setValue(null,false);
$GLOBALS['fixture_memory_limit']=1;
$c::depend('post:999');
$c::observe_query((object)['id'=>42,'query_type'=>'posts','final_query'=>['post_type'=>'page']]);
pd_check(count($prop('edges')->getValue())===401 && count($prop('queries')->getValue())===40 && $prop('unknown')->getValue(),'memory pressure retains partial graph and fallback');
unset($GLOBALS['fixture_memory_limit']);
$prop('collecting')->setValue(null,false);$c::depend('post:999');
pd_check(!isset($prop('edges')->getValue()['post:999']),'outside collection no mutation');
// Exercise the existing transactional writer's real batching function.
final class DynamicGraphDb {
    public array $batches=[];
    public int $failAt=0;
    public function prepare($sql,$args){return $args;}
    public function query($args){
        $this->batches[]=$args;
        return count($this->batches)===$this->failAt?false:intdiv(count($args),4);
    }
}
$GLOBALS['wpdb']=new DynamicGraphDb();
$insert=new ReflectionMethod($c,'insert_edges');
if(PHP_VERSION_ID<80100)$insert->setAccessible(true);
$deps=$prop('edges')->getValue();
pd_check($insert->invoke(null,'fixture_edges',str_repeat('a',64),$deps,'2026-12-13 00:00:00'),'all observed dependencies reach batched writer');
$written=[];foreach($GLOBALS['wpdb']->batches as $batch){
    pd_check(count($batch)<=64*4,'bounded SQL packet');
    foreach(array_chunk($batch,4) as $row)$written[]=$row[2];
}
pd_check($written===array_keys($deps) && count($GLOBALS['wpdb']->batches)===7,'401 edges preserved through seven chunks');
$GLOBALS['wpdb']=new DynamicGraphDb();$GLOBALS['wpdb']->failAt=2;
pd_check(!$insert->invoke(null,'fixture_edges',str_repeat('a',64),$deps,'2026-12-13 00:00:00'),'failed chunk remains a failure for transactional caller');
echo "PAGE_DEPENDENCY_DYNAMIC_DISCOVERY: PASS\n";
