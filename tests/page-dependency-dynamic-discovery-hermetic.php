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
// Actual Adaptive owner parser, synthetic native WordPress documents.
require dirname(__DIR__).'/wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
function get_post_status($id){return $GLOBALS['doc_fixture'][$id]['status']??false;}
function get_post_type($id){return $GLOBALS['doc_fixture'][$id]['type']??false;}
function get_post_meta($id,$key,$single){
    pd_check($key==='_elementor_data' && $single===false,'native stored tree read');
    $GLOBALS['doc_reads'][]=$id;
    return $GLOBALS['doc_fixture'][$id]['meta']??[];
}
function tree_template($id){return ['widgetType'=>'template','settings'=>['template_id'=>(string)$id]];}
function tree_listing($id){return ['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$id]];}
function native_doc($type,$nodes,$status='publish'){return ['type'=>$type,'status'=>$status,'meta'=>[json_encode($nodes)]];}
$GLOBALS['doc_fixture']=[1=>native_doc('page',[tree_template(2),tree_template(3)]),2=>native_doc('elementor_library',[tree_listing(4)]),3=>native_doc('elementor_library',[tree_listing(4),tree_template(5),tree_template(6),tree_template(7)]),4=>native_doc('jet-engine',[tree_template(2)]),5=>native_doc('elementor_library',[],'draft'),6=>native_doc('page',[]),7=>['type'=>'elementor_library','status'=>'publish','meta'=>['[]','[]']],8=>native_doc('elementor_library',[['widgetType'=>'global','templateID'=>9]]),9=>native_doc('elementor_library',[]),99=>native_doc('elementor_library',[])];
$GLOBALS['doc_reads']=[];
$prop('edges')->setValue(null,[]);$prop('document_roots')->setValue(null,[]);$prop('unknown')->setValue(null,false);$prop('collecting')->setValue(null,true);
$root=new ReflectionMethod($c,'document_root');$expand=new ReflectionMethod($c,'expand_document_roots');
if(PHP_VERSION_ID<80100){$root->setAccessible(true);$expand->setAccessible(true);}
$root->invoke(null,1);
$c::elementor_widget(new class {
    public function get_name(){return 'heading';}
    public function get_document(){return new class {public function get_main_id(){return 8;}};}
});
$expand->invoke(null);
$keys=array_keys($prop('edges')->getValue());sort($keys);
pd_check($keys===['listing:4','post:1','template:2','template:3','template:7','template:8','template:9'],'typed transitive closure from page and rendered theme document');
pd_check(count($GLOBALS['doc_reads'])===7&&count(array_unique($GLOBALS['doc_reads']))===7,'cycle and shared diamond read each document once');
pd_check(!in_array(5,$GLOBALS['doc_reads'],true)&&!in_array(6,$GLOBALS['doc_reads'],true)&&!in_array(99,$GLOBALS['doc_reads'],true),'no draft, wrong-type or unobserved document read');
pd_check($prop('unknown')->getValue(),'ambiguous and invalid references retain unknown coverage');
$prop('edges')->setValue(null,[]);$prop('unknown')->setValue(null,false);$GLOBALS['fixture_memory_limit']=1;$GLOBALS['doc_reads']=[];
$expand->invoke(null);pd_check(!$GLOBALS['doc_reads']&&$prop('unknown')->getValue(),'resource pressure stops traversal without false proof');
unset($GLOBALS['fixture_memory_limit']);
// Native route revision: observed local graph and qualification scope are distinct.
final class MAD4B_SCP_Adaptive_Asset_Intelligence {
    const EPOCH='mad4b_css_ai_epoch_v1';
    public static function identity(){return ['uuid'=>'fixture-site','host'=>'example.test','environment'=>'staging'];}
}
final class RouteRevisionDb {
    public string $prefix='fixture_',$options='fixture_options',$last_error='';
    public array $rows=[],$args=[],$source=['mad4b_css_ai_epoch_v1'=>'12'];
    public bool $drift=false,$sourceError=false;
    public function prepare($sql,...$args){if(!str_contains($sql,'option_name'))$this->args=$args;return $sql;}
    public function get_results($sql,$format){
        if(str_contains($sql,'option_name')){
            $this->last_error=$this->sourceError?'fixture option read failed':'';
            return array_map(static fn($k,$v)=>['option_name'=>$k,'option_value'=>$v],array_keys($this->source),array_values($this->source));
        }
        pd_check(str_contains($sql,'p.expires_at>UTC_TIMESTAMP()')&&str_contains($sql,'e.expires_at>UTC_TIMESTAMP()'),'only live graph rows');
        if($this->drift)$this->source['mad4b_css_ai_epoch_v1']=(string)((int)$this->source['mad4b_css_ai_epoch_v1']+1);
        return $this->rows;
    }
}
$db=new RouteRevisionDb();$GLOBALS['wpdb']=$db;
foreach(['post:1','template:2','listing:4'] as $key)$db->rows[]=['epoch'=>'7','coverage'=>'unknown','dep_hash'=>$c::hash($key),'dep_key'=>$key];
$stampRows=static function($db,$epoch,$guard='initial')use($c){
    $db->rows=array_values(array_filter($db->rows,static fn($r)=>!str_starts_with($r['dep_key'],'source_revision:')));
    $key='source_revision:'.$c::hash(serialize([$epoch,$guard]));
    $db->rows[]=['epoch'=>$db->rows[0]['epoch'],'coverage'=>'unknown','dep_hash'=>$c::hash($key),'dep_key'=>$key];
    usort($db->rows,static fn($a,$b)=>strcmp($a['dep_hash'],$b['dep_hash']));
};
usort($db->rows,static fn($a,$b)=>strcmp($a['dep_hash'],$b['dep_hash']));
pd_check($c::route_revision('/','en','mobile')['state']==='graph_source_unbound','historical graph requires fresh render stamp');
$stampRows($db,12);
$GLOBALS['fixture_options']['mad4b_css_ai_epoch_v1']=12;
$first=$c::route_revision('/','en','mobile');
pd_check($first['state']==='observed'&&$first['edge_count']===3&&!$first['selective_reuse_authorized']&&!$first['runtime_certified'],'positive observation only');
$inventory=$c::route_revision('/','en','mobile',true);
pd_check(!isset($first['dependencies'])&&count($inventory['dependencies'])===3&&$inventory['qualification_revision']===$first['qualification_revision']&&!array_filter($inventory['dependencies'],static fn($k)=>str_starts_with($k,'source_revision:')),'optional inventory excludes internal stamp and preserves revision');
pd_check($db->args===[$c::hash('page|/|en|mobile'),'/','en','mobile'],'exact route context');
$db->source['mad4b_css_ai_epoch_v1']='13'; // WordPress option cache intentionally remains 12.
pd_check($c::route_revision('/','en','mobile')['state']==='graph_source_stale','old stored graph cannot inherit new global revision');
$stampRows($db,13);
$second=$c::route_revision('/','en','mobile');
pd_check($first['route_observation_revision']===$second['route_observation_revision']&&$first['qualification_revision']!==$second['qualification_revision'],'unrelated global change distinguished but still fences reuse');
foreach($db->rows as &$row)$row['epoch']='8';unset($row);
$third=$c::route_revision('/','en','mobile');
pd_check($third['route_observation_revision']!==$second['route_observation_revision'],'local node revision changes');
pd_check($c::route_revision('/','en','desktop')['route_observation_revision']!==$third['route_observation_revision'],'device separation');
pd_check($c::route_revision('/fr/','fr','mobile')['route_observation_revision']!==$third['route_observation_revision'],'language and path separation');
$db->drift=true;pd_check($c::route_revision('/','en','mobile')['state']==='source_changed_during_read','concurrent revision drift rejected');$db->drift=false;
$db->rows[0]['dep_key']='template:999';pd_check($c::route_revision('/','en','mobile')['state']==='graph_inconsistent','corrupt edge rejected');
$db->rows=[];pd_check($c::route_revision('/','en','mobile')['state']==='route_not_observed','missing graph not proof');
pd_check($c::route_revision('/?x=1','en','mobile')['state']==='invalid_context','query excluded');
$db->sourceError=true;pd_check($c::route_revision('/','en','mobile')['state']==='source_revision_unavailable','database source read failure rejects qualification');$db->sourceError=false;
$sourceMethod=new ReflectionMethod($c,'source_revision');if(PHP_VERSION_ID<80100)$sourceMethod->setAccessible(true);
$prop('collectionRevision')->setValue(null,$sourceMethod->invoke(null));
$db->source['mad4b_css_ai_epoch_v1']='19';
pd_check($c::route_revision('/','en','mobile')['state']==='render_revision_changed','render source snapshot cannot inherit a newer epoch');
$prop('collecting')->setValue(null,true);$prop('edges')->setValue(null,['post:1'=>true]);$prop('queries')->setValue(null,[]);$prop('document_roots')->setValue(null,[]);
$c::finish();pd_check($prop('collectionRevisionRejected')->getValue()&&!$prop('collecting')->getValue()&&!$prop('edges')->getValue(),'stale render discarded before graph persistence');
$prop('collectionRevision')->setValue(null,null);$prop('collectionRevisionRejected')->setValue(null,false);
// Actual transaction control: the final read must not use an old SQL snapshot.
function wp_cache_get(...$a){return $GLOBALS['fixture_cache'][$a[0]]??false;}
function wp_cache_add(...$a){return true;}
function wp_cache_set(...$a){$GLOBALS['fixture_cache'][$a[0]]=$a[1];return true;}
define('DAY_IN_SECONDS',86400);
final class RevisionPersistDb {
    public string $prefix='fixture_',$options='fixture_options',$last_error='';
    public array $calls=[];
    public bool $drift=false;
    public function prepare($sql,...$args){return [$sql,$args];}
    public function get_results($prepared,$format){
        [$sql,$args]=$prepared;$this->calls[]=$sql;
        $locked=str_contains($sql,'LOCK IN SHARE MODE');
        return [['option_name'=>'mad4b_css_ai_epoch_v1','option_value'=>$locked&&$this->drift?'20':'19']];
    }
    public array $written=[];
    public function query($prepared){
        $sql=is_array($prepared)?$prepared[0]:$prepared;$this->calls[]=$sql;
        if(str_contains($sql,'INSERT INTO fixture_mad4b_pd_edges')){
            $this->written=array_column(array_chunk($prepared[1][0],4),2);
            return count($this->written);
        }
        return 1;
    }
}
$persist=new ReflectionMethod($c,'persist_node');if(PHP_VERSION_ID<80100)$persist->setAccessible(true);
foreach([false,true] as $drift){
    $GLOBALS['fixture_cache']=[];
    $db=new RevisionPersistDb();$db->drift=$drift;$GLOBALS['wpdb']=$db;
    $prop('collectionRevision')->setValue(null,['css_epoch'=>19,'guard_epoch'=>'initial']);
    $result=$persist->invoke(null,$c::hash('page|/|en|mobile'),'/','en','mobile','page',['post:1'=>true],false);
    pd_check($result===!$drift,'transaction result follows current source read');
    pd_check($db->written===['post:1','source_revision:'.$c::hash(serialize([19,'initial']))],'page stamp inserted in same edge transaction');
    pd_check(in_array($drift?'ROLLBACK':'COMMIT',$db->calls,true)&&!in_array($drift?'COMMIT':'ROLLBACK',$db->calls,true),'exact commit or rollback');
    pd_check(str_contains($db->calls[count($db->calls)-2],'LOCK IN SHARE MODE'),'locking current read before commit or rollback');
}
$prop('collectionRevision')->setValue(null,null);
// Throttle a matching revision only, not the first render after a source edit.
$db=new RevisionPersistDb();$GLOBALS['wpdb']=$db;
$hash=$c::hash('page|/|en|mobile');$throttle='persist-throttle-'.$hash;
$prop('collectionRevision')->setValue(null,['css_epoch'=>19,'guard_epoch'=>'initial']);
$GLOBALS['fixture_cache']=[$throttle=>'source_revision:'.$c::hash(serialize([18,'initial']))];
pd_check($persist->invoke(null,$hash,'/','en','mobile','page',['post:1'=>true],false),'old throttle cannot delay a new revision');
pd_check($GLOBALS['fixture_cache'][$throttle]==='source_revision:'.$c::hash(serialize([19,'initial'])),'new throttle binds current revision');
$db->calls=[];pd_check(!$persist->invoke(null,$hash,'/','en','mobile','page',['post:1'=>true],false)&&!$db->calls,'same revision throttle avoids database work');
// Old/new membership across the former 120 and 40 term caps.
function get_post_type_object($type){return (object)['public'=>true];}
function get_permalink($id){return false;}
function get_term_link($id,$tax){return false;}
function wp_is_post_revision($id){return false;}
function get_object_taxonomies($type,$output){return ['destination'];}
function wp_get_object_terms($id,$tax,$args){return range(1,173);}
function is_wp_error($x){return false;}
$GLOBALS['doc_fixture'][1]=native_doc('page',[]);
final class MembershipDb {
    public string $prefix='fixture_',$term_taxonomy='fixture_term_taxonomy',$last_error='';
    public array $batches=[],$deps=[];
    public bool $missing=false;
    public function prepare($sql,...$args){return [$sql,$args];}
    public function get_col($q){
        [$sql,$args]=$q;pd_check(str_contains($sql,'taxonomy=%s')&&array_shift($args)==='destination','taxonomy bound lookup');
        pd_check(count($args)<=64,'bounded membership lookup');$this->batches[]=$args;
        if($this->missing&&count($this->batches)===2)array_pop($args);
        return $args;
    }
    public function get_results($q,$format){[$sql,$args]=$q;array_pop($args);$this->deps=array_merge($this->deps,$args);return [];}
}
$db=new MembershipDb();$GLOBALS['wpdb']=$db;$c::terms_changed(1,[],range(1,100),'destination',false,range(80,193));
pd_check(count($db->batches)===4&&count(array_merge(...$db->batches))===193,'all 193 old/new taxonomy IDs mapped');
foreach([1,121,193] as $id)pd_check(in_array($c::hash('term:destination:'.$id),$db->deps,true)&&in_array($c::hash('query_tax:destination:'.$id),$db->deps,true),'late term and predicate invalidate');
$db=new MembershipDb();$GLOBALS['wpdb']=$db;$c::event_post(1);
pd_check(in_array($c::hash('query_tax:destination:173'),$db->deps,true)&&in_array($c::hash('term:destination:173'),$db->deps,true),'post event includes all terms');
$db=new MembershipDb();$db->missing=true;$GLOBALS['wpdb']=$db;$before=$c::guard_epoch();$c::terms_changed(1,[],range(1,193),'destination',false,[]);
pd_check($before!==$c::guard_epoch()&&in_array($c::hash('query_tax:destination:193'),$db->deps,true),'incomplete mapping bumps guard and invalidates known later terms');
$prop('collectionRevision')->setValue(null,null);
// Actual shared authored-option parser, on ordinary and hidden document roots.
require dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/378-mad4b-native-nested-tabs.php';
function shortcode_parse_atts($raw){return json_decode(rawurldecode($raw),true);}
function jet_engine(){return $GLOBALS['fixture_jet_engine'];}
$GLOBALS['fixture_jet_engine']=(object)['options_pages'=>(object)['registered_pages'=>['site_settings'=>new class {public function get_field_type_by_name($key){return $key==='caption'?'text':null;}}]]];
$tag=static fn($key)=>'[elementor-tag '.rawurlencode(json_encode(['name'=>'jet-options-page','settings'=>rawurlencode(json_encode(['option_field'=>'site_settings::'.$key]))])).']';
$GLOBALS['doc_fixture']=[1=>native_doc('page',[tree_template(2),['widgetType'=>'heading','settings'=>['__dynamic__'=>['title'=>$tag('caption')]]]]),2=>native_doc('elementor_library',[['widgetType'=>'jet-listing-grid','settings'=>['custom_query'=>'yes','custom_query_id'=>'91']],['settings'=>['jedv_condition'=>'query-has-items','query_id'=>92]],['settings'=>['__dynamic__'=>['title'=>$tag('missing')]]]])];
$prop('collecting')->setValue(null,true);$prop('edges')->setValue(null,[]);$prop('document_roots')->setValue(null,[]);$root->invoke(null,1);$expand->invoke(null);
$keys=$prop('edges')->getValue();pd_check(isset($keys['option_page:site_settings'],$keys['query_id:91'],$keys['query_id:92']),'shared authored parser observes option and hidden query dependencies on ordinary roots');
$prop('edges')->setValue(null,[]);$GLOBALS['fixture_jet_engine']->options_pages->registered_pages=[];$expand->invoke(null);
pd_check(!isset($prop('edges')->getValue()['option_page:site_settings']),'unregistered option page is not invented');
$prop('collecting')->setValue(null,false);
echo "PAGE_DEPENDENCY_DYNAMIC_DISCOVERY: PASS\n";
