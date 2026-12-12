<?php
require __DIR__.'/page-dependency-ordinary-owner-hermetic.php';
function get_option($key,$default=false){return $key==='mad4b_page_dependency_schema_v1'?'installed':($GLOBALS['fixture_options'][$key]??$default);}
function update_option($key,$value,$autoload=null){$GLOBALS['fixture_options'][$key]=$value;return true;}
function do_action(...$args){}
function wp_rand($min,$max){return $min;}
function wp_cache_delete(...$args){return true;}
function sanitize_key($v){return $v;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function wp_get_environment_type(){return 'staging';}
define('ARRAY_A','ARRAY_A');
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
// Test real lookup/invalidation with a synthetic graph larger than both old limits.
final class DynamicImpactDb {
    public string $prefix='fixture_',$last_error='';
    public array $nodes=[],$updates=[],$reads=[];
    public int $failAt=0;
    public bool $badCursor=false;
    public function __construct(){
        for($i=1;$i<=241;$i++){
            $hash=sprintf('%064x',$i);
            $this->nodes[$hash]=['page_hash'=>$hash,'page_path'=>'/fixture-'.$i.'/','node_kind'=>'page','coverage'=>$i===241?'unknown':'complete'];
        }
    }
    public function prepare($sql,...$args){return [$sql,$args];}
    public function get_results($prepared,$format){
        [$sql,$args]=$prepared;$this->reads[]=$args;
        pd_check(str_contains($sql,'ORDER BY e.page_hash ASC LIMIT 80'),'stable keyset ordering');
        $cursor=array_pop($args);pd_check(count($args)<=64,'bounded dependency packet');
        if(count($this->reads)===$this->failAt){$this->last_error='fixture';return null;}
        // All dependency batches overlap intentionally to exercise deduplication.
        if($this->badCursor&&$cursor!=='')return [reset($this->nodes)];
        return array_slice(array_values(array_filter($this->nodes,static fn($r)=>strcmp($r['page_hash'],$cursor)>0)),0,80);
    }
    public function query($prepared){
        [$sql,$args]=$prepared;pd_check(str_contains($sql,'SET epoch=epoch+1'),'epoch update');
        $this->updates[]=$args[0];return 1;
    }
}
$deps=[];for($i=1;$i<=193;$i++)$deps[]='query_id:'.$i;
$GLOBALS['wpdb']=new DynamicImpactDb();
$r=$c::invalidate($deps,'fixture');
pd_check($r['affected']===241&&count($GLOBALS['wpdb']->updates)===241&&count(array_unique($GLOBALS['wpdb']->updates))===241,'all 241 nodes updated exactly once across 193 dependencies');
pd_check(count($GLOBALS['wpdb']->reads)===16,'four dependency batches, four keyset pages each');
pd_check($r['fallback']===true&&$r['coverage_unknown']===true,'unknown coverage retains fallback');
pd_check($r['origin_purge']['requested_paths']===241&&!$r['origin_purge']['generation_acknowledged'],'all paths delivered to provider resolver without invented acknowledgement');
$GLOBALS['wpdb']=new DynamicImpactDb();$GLOBALS['wpdb']->failAt=3;
$r=$c::invalidate($deps,'fixture');
pd_check($r['status']==='graph_lookup_failed'&&$r['hybrid_guard_bumped']&&!$GLOBALS['wpdb']->updates,'failed read causes fallback before any node mutation');
$GLOBALS['wpdb']=new DynamicImpactDb();$GLOBALS['wpdb']->badCursor=true;
$r=$c::invalidate($deps,'fixture');
pd_check($r['status']==='graph_lookup_inconsistent'&&!$GLOBALS['wpdb']->updates,'nonadvancing cursor cannot skip or loop');
$GLOBALS['wpdb']=new DynamicImpactDb();$GLOBALS['fixture_memory_limit']=1;
$r=$c::invalidate($deps,'fixture');
pd_check($r['status']==='graph_lookup_resource_pressure'&&!$GLOBALS['wpdb']->updates&&$r['fallback'],'resource interruption is not completion');
unset($GLOBALS['fixture_memory_limit']);
echo "PAGE_DEPENDENCY_DYNAMIC_DISCOVERY: PASS\n";
