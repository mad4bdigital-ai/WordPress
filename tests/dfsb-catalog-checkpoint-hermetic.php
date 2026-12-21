<?php
// Hermetic native projection: real topology/checkpoint code, isolated option store.
namespace Jet_Engine\Query_Builder {
    class Manager {
        public static $queries = [];
        public static function instance() { return new self(); }
        public function get_queries() { return self::$queries; }
    }
}
namespace {
    use DynamicFilterSEOBridge\Runtime\RuntimeTopologyDiscoverer as Topology;
    use DynamicFilterSEOBridge\Runtime\TopologyCheckpoint as Checkpoint;
    use Jet_Engine\Query_Builder\Manager;
    function check($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
    $GLOBALS['wpdb']=(object)['options'=>'fixture_options'];
    $GLOBALS['fixture_options']=[];$GLOBALS['fixture_writes']=[];$GLOBALS['fixture_reads']=[];$GLOBALS['race']=false;
    function get_option($key,$default=false){
        $GLOBALS['fixture_reads'][]=$key;
        if($GLOBALS['race'] && strpos($key,'dfsb_topology_part_')===0){
            $GLOBALS['fixture_options']['dfsb_topology_scan_generation']='race';
            $GLOBALS['race']=false;
        }
        return $GLOBALS['fixture_options'][$key]??$default;
    }
    function update_option($k,$v,$autoload=null){$GLOBALS['fixture_writes'][]=$k;$GLOBALS['fixture_options'][$k]=$v;return true;}
    function delete_option($k){$GLOBALS['fixture_writes'][]=$k;unset($GLOBALS['fixture_options'][$k]);return true;}
    function wp_cache_delete($k,$group){return true;}
    function sanitize_key($v){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$v));}
    function absint($v){return abs((int)$v);}
    $root=dirname(__DIR__).'/wp-content/plugins/dynamic-filter-seo-bridge';
    require $root.'/includes/Runtime/RuntimeTopologyDiscoverer.php';
    $build=is_file($root.'/build-identity.json')?hash_file('sha256',$root.'/build-identity.json'):'source';
    $g='fixture-generation';$fingerprint=hash('sha256','');
    $GLOBALS['fixture_options'][Topology::GENERATION]=$g;
    $base=['fingerprint'=>$fingerprint,'queueIndex'=>1,'includeFilters'=>true,'templates'=>['available'=>true,'truncated'=>false],
        'truncated'=>false,'templateReferencesTruncated'=>false];
    foreach(array_merge(Checkpoint::LISTS,Checkpoint::MAPS) as $f)$base[$f]=[];
    $binding=['provider'=>'jet-engine','provider_query_id'=>'tour','query_builder_internal_id'=>'7','query_builder_custom_query_id'=>'tour','reason'=>'verified','template_id'=>12];
    $base['bindings']=[$binding];$base['scanQueue']=[['id'=>12]];
    check(Checkpoint::save(Topology::CHECKPOINT,$g,$build,[],[],$base),'first checkpoint part');
    $first=$GLOBALS['fixture_options'][Topology::CHECKPOINT];
    $final=$base;$final['queueIndex']=2;$final['scanQueue'][]=['id'=>14];$other=$binding;$other['template_id']=14;$final['bindings'][]=$other;
    // A diagnostic-only graph must never be returned as catalog content.
    $final['filterSurfaces'][]=['marker'=>'diagnostic-only'];
    check(Checkpoint::save(Topology::CHECKPOINT,$g,$build,$first,$base,$final),'second checkpoint part');
    $manifest=$GLOBALS['fixture_options'][Topology::CHECKPOINT];
    $pointer=['format'=>2,'run'=>str_repeat('b',32),'generation'=>$g,'build'=>$build,'completed_at'=>time(),
        'query_fingerprint'=>$fingerprint,'native_internal_binding_revision'=>1,'topology_scan_revision'=>4,
        'checkpoint'=>$manifest,'route_digests'=>[]];
    $GLOBALS['fixture_options'][Topology::COMPLETE]=$pointer;
    $GLOBALS['fixture_writes']=[];
    $t=new Topology();
    $out=$t->readCatalogBindings();
    check($out['scan_state']==='complete' && $out['available']===true && $out['truncated']===false,'valid projection unavailable');
    check(count($out['bindings'])===1 && $out['bindings'][0]['template_ids']===[12,14] && $out['bindings'][0]['evidence_count']===2,'normalized multi-part binding lost');
    check($out['authorizing']===false && $out['read_only']===true && $out['profile_mutation']===false,'projection authority drift');
    check(!array_key_exists('filter_surfaces',$out) && $GLOBALS['fixture_writes']===[],'projection must not expose diagnostic graph or mutate options');
    $partKey=Checkpoint::PREFIX.$manifest['run'].'_2';$saved=$GLOBALS['fixture_options'][$partKey];
    $GLOBALS['fixture_options'][$partKey]['digest']=str_repeat('0',64);
    check($t->readCatalogBindings()['scan_state']==='pending','corrupt part accepted');
    $GLOBALS['fixture_options'][$partKey]=$saved;
    foreach(['includeFilters'=>false,'truncated'=>true,'templateReferencesTruncated'=>true,'queueIndex'=>1] as $key=>$value){
        $bad=$pointer;$bad['checkpoint']['scan'][$key]=$value;$GLOBALS['fixture_options'][Topology::COMPLETE]=$bad;
        check($t->readCatalogBindings()['scan_state']==='pending','incomplete checkpoint accepted: '.$key);
    }
    $GLOBALS['fixture_options'][Topology::COMPLETE]=$pointer;
    Manager::$queries=[(object)['id'=>4,'query_id'=>'new']];
    check($t->readCatalogBindings()['scan_state']==='pending','query fingerprint drift accepted');
    Manager::$queries=[];
    $GLOBALS['race']=true;
    check($t->readCatalogBindings()['scan_state']==='pending','generation change during read accepted');
    check($GLOBALS['fixture_writes']===[],'read path unexpectedly wrote option');
    echo "PASS: verified catalog checkpoint projection, corruption, incompleteness, fingerprint and generation fences\n";
}
