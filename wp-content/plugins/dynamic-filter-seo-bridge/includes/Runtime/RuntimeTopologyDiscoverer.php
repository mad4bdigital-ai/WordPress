<?php
namespace DynamicFilterSEOBridge\Runtime;

require_once dirname( __DIR__ ) . '/Identifiers/QueryId.php';
require_once __DIR__.'/TopologyCheckpoint.php';
require_once dirname(__DIR__).'/JetSmartFilters/FilterDefinitionInspector.php';
use DynamicFilterSEOBridge\JetSmartFilters\FilterDefinitionInspector;
require_once dirname(__DIR__).'/Diagnostics/ListingConfigurationInspector.php';
use DynamicFilterSEOBridge\Diagnostics\ListingConfigurationInspector;

use DynamicFilterSEOBridge\Identifiers\QueryId;

final class RuntimeTopologyDiscoverer {
    const CONTRACT = 'etg.dfsb.runtime-topology.v1';
    const DOCUMENT_PAGE_SIZE = 100;
    const MAX_PROVIDER_GROUP_DRIFT = 200;
    const CACHE_TTL = 300;
    const SCAN_HOOK='dfsb_runtime_topology_scan';
    const CHECKPOINT='dfsb_topology_scan_checkpoint';
    const COMPLETE='dfsb_topology_scan_complete';
    const COMPLETE_PREFIX='dfsb_topology_complete_';
    const GENERATION='dfsb_topology_scan_generation';
    const BATCH_DOCUMENTS=100;
    const MAX_STALENESS=1800;

    private $templateProvider;
    private $queryProvider;
    private $templateReferenceProvider;
    private static $memoryCache = null;

    public function __construct( ?callable $templateProvider = null, ?callable $queryProvider = null, ?callable $templateReferenceProvider = null ) {
        $this->templateProvider = $templateProvider;
        $this->queryProvider = $queryProvider;
        $this->templateReferenceProvider = $templateReferenceProvider;
    }

    public function registerInvalidationHooks(): void {
        if ( function_exists( 'add_action' ) ) {
            add_action( 'save_post_elementor_library', array( $this, 'postMutated' ), 20, 2 );
            add_action( 'save_post_page', array( $this, 'postMutated' ), 20, 2 );
            add_action( 'deleted_post', array( $this, 'postMutated' ), 20, 2 );
            add_action('save_post_jet_post_types',[$this,'postMutated'],20,2);
            foreach(['jet-engine/query-builder/after-query-update','jet-engine/query-builder/after-query-delete'] as $hook)add_action($hook,[$this,'invalidate'],20,0);
            add_action('save_post_jet-smart-filters',[$this,'postMutated'],20,2);
            foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
                add_action($hook,[$this,'documentMetaChanged'],20,3);
            add_action('init',[$this,'scheduleScan'],30,0);
            add_action(self::SCAN_HOOK,[$this,'runScan']);
        }
    }

    private static function isEphemeralPost($post):bool{
        if(!is_object($post))return false;
        $type=isset($post->post_type)?(string)$post->post_type:'';
        $status=isset($post->post_status)?(string)$post->post_status:'';
        return $type==='revision'||$status==='auto-draft';
    }
    public function postMutated($postId,$post=null):void{
        if(!is_object($post)&&function_exists('get_post'))$post=get_post((int)$postId);
        if(self::isEphemeralPost($post))return;
        $this->invalidate();
    }
    public function documentMetaChanged($metaId,$postId,$key):void{
        if(!in_array($key,['_elementor_data','_listing_data','_data_source','_source_taxonomy','_query_var','_is_custom_query_var','_custom_query_var','_query_builder_query'],true))return;
        if(function_exists('get_post')){
            $post=get_post((int)$postId);
            if(self::isEphemeralPost($post))return;
        }
        $this->invalidate();
    }

    private function nativeWorkerAvailable():bool{
        return !$this->templateProvider&&!$this->queryProvider&&!$this->templateReferenceProvider
            &&isset($GLOBALS['wpdb']->options)&&function_exists('get_option')&&function_exists('update_option')&&function_exists('delete_option');
    }

    private function generation():string{
        return (string)get_option(self::GENERATION,'initial');
    }
    private function buildIdentity():string{
        static $identity=null;
        if($identity===null){
            $path=dirname(__DIR__,2).'/build-identity.json';
            $identity=is_file($path)?(string)hash_file('sha256',$path):(defined('DFSB_VERSION')?DFSB_VERSION:'source');
        }
        return $identity;
    }
    private function pendingResult():array{
        return ['contract'=>self::CONTRACT,'topology_scan_revision'=>4,'available'=>false,'truncated'=>true,
            'scan_state'=>'pending','bindings'=>[],'query_surfaces'=>[],'authorizing'=>false,'read_only'=>true,'profile_mutation'=>false];
    }
    public function scheduleScan(int $delay=60):void{
        if(!$this->nativeWorkerAvailable()||!function_exists('wp_next_scheduled')||!function_exists('wp_schedule_single_event'))return;
        if(!wp_next_scheduled(self::SCAN_HOOK))wp_schedule_single_event(time()+max(1,$delay),self::SCAN_HOOK);
    }
    public function runScan():void{
        if(!$this->nativeWorkerAvailable())return;
        $db=$GLOBALS['wpdb'];$lock='dfsb_topology_'.substr(hash('sha256',(string)$db->options),0,40);
        $delay=60;$held=false;
        try{
            $held=(string)$db->get_var($db->prepare('SELECT GET_LOCK(%s,0)',[$lock]))==='1';
            if(!$held)return;
            $generation=$this->generation();$build=$this->buildIdentity();
            $stored=(array)get_option(self::CHECKPOINT,[]);
            $checkpoint=($stored['generation']??null)===$generation&&($stored['build']??null)===$build
                ?TopologyCheckpoint::load($stored,true):[];
            $before=$checkpoint;
            $result=$this->scanBatch($checkpoint,self::BATCH_DOCUMENTS,true,null,true);
            if($this->generation()!==$generation)return;
            if(($result['scan_state']??'')==='pending'){
                if($checkpoint)TopologyCheckpoint::save(self::CHECKPOINT,$generation,$build,$stored,$before,$checkpoint,true);
            }elseif(($result['scan_state']??'')==='ready'){
                // Persist the final document batch before building any read indexes.
                $alreadySaved=$before&&($before['fingerprint']??null)===($checkpoint['fingerprint']??null)
                    &&($before['queueIndex']??null)===($checkpoint['queueIndex']??null)&&($before['queueIndex']??-1)===count($before['scanQueue']??[]);
                if(!$alreadySaved&&!TopologyCheckpoint::save(self::CHECKPOINT,$generation,$build,$stored,$before,$checkpoint,true))return;
                $final=(array)get_option(self::CHECKPOINT,[]);
                unset($checkpoint,$before);
                if($this->publishCheckpoint($final,$generation,$build)){
                    delete_option(self::CHECKPOINT);
                    self::$memoryCache=null;
                    $delay=self::CACHE_TTL;
                }
            }else{
                // Never promote incomplete evidence. Restart a failed scan.
                delete_option(self::CHECKPOINT);
            }
        }catch(\Throwable $error){
            // Durable progress survives transient DB or worker failure.
        }finally{
            if($held){
                try{TopologyCheckpoint::prune($db,(array)get_option(self::CHECKPOINT,[]),(array)(get_option(self::COMPLETE,[])['checkpoint']??[]));$this->pruneSnapshots($db);}catch(\Throwable $error){}
                $db->get_var($db->prepare('SELECT RELEASE_LOCK(%s)',[$lock]));
            }
            $this->scheduleScan($delay);
        }
    }

    public function invalidate(): void {
        self::$memoryCache = null;
        if($this->nativeWorkerAvailable()){
            update_option(self::GENERATION,bin2hex(random_bytes(16)),false);
            if(function_exists('do_action'))do_action('dfsb/runtime_topology_changed');
            $this->scheduleScan(1);
        }
        if ( function_exists( 'delete_transient' ) ) { delete_transient( 'etg_dfsb_runtime_topology_v1' ); }
    }

    public function discover( bool $refresh = false, bool $persistCache = true ): array {
        // Runtime readers never start a site-wide scan inside a page request.
        // Explicit diagnostic refresh remains synchronous and read-only.
        if(!$refresh&&$persistCache&&$this->nativeWorkerAvailable()){
            $snapshot=$this->readInventorySnapshot();
            if(($snapshot['scan_state']??'')==='pending')$this->scheduleScan(1);
            return $snapshot;
        }
        if ( ! $refresh && null !== self::$memoryCache && (self::$memoryCache['topology_scan_revision']??0)===4 ) { return self::$memoryCache; }
        if ( $persistCache && ! $refresh && function_exists( 'get_transient' ) ) {
            $cached = get_transient( 'etg_dfsb_runtime_topology_v1' );
            if ( is_array( $cached ) && self::CONTRACT === (string) ( $cached['contract'] ?? '' ) && ($cached['topology_scan_revision']??0)===4 ) {
                self::$memoryCache = $cached;
                return $cached;
            }
        }

        $checkpoint=[];
        $result=$this->scanBatch($checkpoint,PHP_INT_MAX);
        self::$memoryCache=$result;
        if($persistCache&&function_exists('set_transient'))set_transient('etg_dfsb_runtime_topology_v1',$result,self::CACHE_TTL);
        return $result;
    }

    private function sectionKey(string $run,string $section):string{return self::COMPLETE_PREFIX.$run.'_'.$section;}
    private function writeSection(string $run,string $section,array $data):?string{
        $key=$this->sectionKey($run,$section);
        $digest=hash('sha256',serialize($data));
        if(!update_option($key,$data,false)&&get_option($key)!==$data)return null;
        if(function_exists('wp_cache_delete'))wp_cache_delete($key,'options');
        return $digest;
    }
    private function routeKey(string $provider,string $id):string{return $provider.'|'.$id;}
    private function routeShard(string $route):string{return substr(hash('sha256',$route),0,2);}

    private function publishCheckpoint(array $manifest,string $generation,string $build):bool{
        if(($manifest['generation']??null)!==$generation||($manifest['build']??null)!==$build)return false;
        $run=bin2hex(random_bytes(16));$digests=[];
        foreach(TopologyCheckpoint::parts($manifest) as $seq=>$delta){
            $shards=[];
            foreach(['bindings'=>'provider_query_id','querySurfaces'=>'query_id'] as $field=>$identityKey){
                foreach($delta[$field] as $row){
                    $provider=sanitize_key((string)($row[$field==='bindings'?'provider':'content_provider']??''));
                    $id=QueryId::normalize($row[$identityKey]??'');
                    if($provider===''||$id==='')continue;
                    $route=$this->routeKey($provider,$id);$bucket=$this->routeShard($route);
                    $shards[$bucket][$route][$field==='querySurfaces'?'query_surfaces':$field][]=$row;
                }
            }
            foreach($shards as $bucket=>$rows){
                $digest=$this->writeSection($run,'route_'.$bucket.'_'.$seq,$rows);
                if($digest===null)return false;
                $digests[$bucket][$seq]=$digest;
            }
            unset($shards,$delta);
        }
        if($this->generation()!==$generation)return false;
        $pointer=['format'=>2,'run'=>$run,'generation'=>$generation,'build'=>$build,'completed_at'=>time(),
            'query_fingerprint'=>$manifest['scan']['fingerprint'],'native_internal_binding_revision'=>1,
            'topology_scan_revision'=>4,'checkpoint'=>$manifest,'route_digests'=>$digests];
        return update_option(self::COMPLETE,$pointer,false)||get_option(self::COMPLETE)===$pointer;
    }

    private function pruneSnapshots($db):void{
        if(!method_exists($db,'get_col')||!method_exists($db,'esc_like'))return;
        $active=get_option(self::COMPLETE,[]);
        $run=$active['run']??'';
        $prefix=$db->esc_like(self::COMPLETE_PREFIX).'%';
        $keep=is_string($run)&&preg_match('/^[a-f0-9]{32}$/D',$run)?$db->esc_like(self::COMPLETE_PREFIX.$run.'_').'%':'';
        $keys=$db->get_col($db->prepare("SELECT option_name FROM {$db->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT 20",[$prefix,$keep]));
        foreach((array)$keys as $key){
            if(preg_match('/^dfsb_topology_complete_[a-f0-9]{32}_(?:inventory|filters|route_[a-f0-9]{2}(?:_[1-9][0-9]*)?)$/D',$key)
                &&($run===''||strpos($key,self::COMPLETE_PREFIX.$run.'_')!==0))delete_option($key);
        }
    }

    private function currentPointer(bool $checkQueries=true):array{
        $p=get_option(self::COMPLETE,[]);
        if(!is_array($p)||($p['format']??null)!==2||!is_string($p['run']??null)||!preg_match('/^[a-f0-9]{32}$/D',$p['run'])
            ||($p['generation']??null)!==$this->generation()||($p['build']??null)!==$this->buildIdentity()
            ||(int)($p['completed_at']??0)<=time()-self::MAX_STALENESS||($p['topology_scan_revision']??0)!==4
            ||!is_array($p['route_digests']??null)||!is_array($p['checkpoint']??null))return [];
        if(!$checkQueries)return $p;
        try{
            $queries=$this->queries();
            if(!empty($queries['available'])&&($p['query_fingerprint']??'')===$this->queryFingerprintFromQueries($queries['items']))return $p;
        }catch(\Throwable $error){}
        return [];
    }
    private function readSection(array $pointer,string $section,string $digest):?array{
        $key=$this->sectionKey($pointer['run'],$section);
        $data=get_option($key,null);
        if(function_exists('wp_cache_delete'))wp_cache_delete($key,'options');
        if(!is_array($data)||!hash_equals($digest,hash('sha256',serialize($data))))return null;
        return $data;
    }
    private function pointerStillCurrent(array $pointer):bool{
        return $this->generation()===$pointer['generation']&&get_option(self::COMPLETE,[])===$pointer;
    }

    /** Narrow runtime read. Missing/corrupt expected shards are never evidence of absence. */
    public function discoverBinding(string $provider,string $providerId):array{
        if(!$this->nativeWorkerAvailable())return $this->discover();
        $pointer=$this->currentPointer();
        if(!$pointer){$this->scheduleScan(1);return $this->pendingResult();}
        $route=$this->routeKey($provider,$providerId);$bucket=$this->routeShard($route);
        $record=['bindings'=>[],'query_surfaces'=>[]];
        foreach((array)($pointer['route_digests'][$bucket]??[]) as $seq=>$digest){
            $rows=$this->readSection($pointer,'route_'.$bucket.'_'.$seq,(string)$digest);
            if($rows===null){$this->scheduleScan(1);return $this->pendingResult();}
            foreach(['bindings','query_surfaces'] as $field)foreach((array)($rows[$route][$field]??[]) as $row)$record[$field][]=$row;
            unset($rows);
        }
        if(!$this->pointerStillCurrent($pointer))return $this->pendingResult();
        $record['bindings']=$this->normalizeBindings($record['bindings']);
        return ['contract'=>self::CONTRACT,'available'=>true,'truncated'=>false,'bindings_truncated'=>false,'query_surfaces_truncated'=>false,
            'native_internal_binding_revision'=>$pointer['native_internal_binding_revision'],'topology_scan_revision'=>$pointer['topology_scan_revision'],
            'query_fingerprint'=>$pointer['query_fingerprint'],'scan_state'=>'complete','bindings'=>$record['bindings']??[],'query_surfaces'=>$record['query_surfaces']??[]];
    }

    /** The control catalog consumes only normalized provider bindings.
     * Read the same complete, checksum-validated checkpoint and current
     * JetEngine query fingerprint without materializing filter reports,
     * listing documents, reference graphs or provider drift. */
    public function readCatalogBindings():array{
        if(!$this->nativeWorkerAvailable()||!class_exists('\\Jet_Engine\\Query_Builder\\Manager'))return [];
        $p=$this->currentPointer();
        if(!$p)return $this->pendingResult();
        $state=TopologyCheckpoint::load($p['checkpoint'],false,['bindings','scanQueue']);
        if(!$state||$state['queueIndex']!==count($state['scanQueue'])
            ||empty($state['includeFilters'])||empty($state['templates']['available'])
            ||!empty($state['templates']['truncated'])||!empty($state['truncated'])
            ||!empty($state['templateReferencesTruncated'])
            ||($state['fingerprint']??null)!==($p['query_fingerprint']??null)
            ||!$this->pointerStillCurrent($p))return $this->pendingResult();
        $bindings=$this->normalizeBindings($state['bindings']);
        if(!$this->pointerStillCurrent($p))return $this->pendingResult();
        return ['contract'=>self::CONTRACT,'available'=>true,'truncated'=>false,
            'scan_state'=>'complete','bindings'=>$bindings,'query_fingerprint'=>$p['query_fingerprint'],
            'authorizing'=>false,'read_only'=>true,'profile_mutation'=>false];
    }

    /** Read-only complete report, on demand. */
    public function readInventorySnapshot():array{
        if(!$this->nativeWorkerAvailable()||!class_exists('\\Jet_Engine\\Query_Builder\\Manager'))return [];
        $p=$this->currentPointer(false);
        if(!$p)return $this->pendingResult();
        // Full diagnostics are materialized only for callers asking for the entire report.
        $state=TopologyCheckpoint::load($p['checkpoint']);
        if(!$state||$state['queueIndex']!==count($state['scanQueue']))return $this->pendingResult();
        $full=$this->scanBatch($state,1,true,null,false,true);
        if(empty($full['available'])||!empty($full['truncated'])||!$this->pointerStillCurrent($p))return $this->pendingResult();
        $full['scan_state']='complete';
        return $full;
    }

    public function readFilterSnapshot():array{
        if(!$this->nativeWorkerAvailable()||!class_exists('\\Jet_Engine\\Query_Builder\\Manager'))return [];
        $p=$this->currentPointer();
        if(!$p)return $this->pendingResult();
        $state=TopologyCheckpoint::load($p['checkpoint'],false,['filterSurfaces','filterDefinitions']);
        if(!$state||!$this->pointerStillCurrent($p))return $this->pendingResult();
        $catalogue=$state['templates'];
        $catalogue['processed_count']=count($catalogue['items'])+$state['referencedTemplatesScanned'];
        $catalogue['truncated']=false;
        $filter=(new FilterDefinitionInspector())->summarize($catalogue,$state['filterSurfaces'],$state['filterDefinitions'],$state['filterCounters']);
        $filter['cache_scope']='shared_topology_snapshot';
        return $this->pointerStillCurrent($p)?['filter_definition_inspection'=>$filter]:$this->pendingResult();
    }

    /** A checkpoint holds only derived records, IDs and cursors, not native objects. */
    public function scanBatch(array &$checkpoint,int $budget=self::BATCH_DOCUMENTS,bool $includeFilters=false,?callable $restoreObservations=null,bool $deferFinalization=false,bool $finalizeOnly=false):array{
        $queries=$this->queries();
        $queryIndex=$this->queryIndex($queries['items']);
        if(empty($queries['available']))return $this->pendingResult()+['reason'=>'query_inventory_unavailable'];
        $fingerprint=$this->queryFingerprint($queryIndex);
        if(($checkpoint['fingerprint']??null)!==$fingerprint||($checkpoint['includeFilters']??false)!==$includeFilters){if($finalizeOnly)return $this->pendingResult();$checkpoint=[];$restoreObservations=null;}
        $templates=$checkpoint['templates']??$this->templates();
        $bindings = array();
        $providerIds = array();
        $querySurfaces = array();
        $querySurfaceCount = 0;
        $elementsScanned = 0;
        $truncated = false;
        $templateReferences = array();
        $templateReferenceCount = 0;
        $templateReferencesTruncated = false;
        $referencedTemplatesScanned = 0;
        $templateIndex = array();
        $scanQueue = array();
        $scheduled = array();
        $scanned = array();
        $filterSurfaces=[];$filterDefinitions=[];$filterCounters=[];$listingDocuments=[];
        $listingInspector=new ListingConfigurationInspector();
        $inspector=$includeFilters?new FilterDefinitionInspector():null;

        if($checkpoint){
            foreach(['bindings','providerIds','querySurfaces','querySurfaceCount','elementsScanned','truncated','templateReferences','templateReferenceCount','templateReferencesTruncated','referencedTemplatesScanned','scanQueue','scheduled','scanned','filterSurfaces','filterDefinitions','filterCounters','listingDocuments'] as $key)
                ${$key}=$checkpoint[$key];
        }else{
        foreach ( $templates['items'] as $template ) {
            $templateId = absint( $template['id'] ?? 0 );
            if ( ! $templateId || isset( $scheduled[$templateId] ) ) { continue; }
            // Native catalogue retains IDs only; document payloads are read
            // one at a time. Injected providers may supply data directly.
            $data = $template['data'] ?? null;
            $scheduled[$templateId] = true;
            $scanQueue[] = array(
                'template_id' => $templateId,
                'data' => $data,
                'depth' => 0,
                'reference_chain' => array( $templateId ),
                'origin' => 'catalog',
            );
        }

        }
        $queueIndex=(int)($checkpoint['queueIndex']??0);
        $processed=0;
        for ( ; $queueIndex < count( $scanQueue ) && $processed<max(1,$budget); $queueIndex++,$processed++ ) {
            $scan = $scanQueue[$queueIndex];
            $templateId = absint( $scan['template_id'] ?? 0 );
            if ( ! $templateId || isset( $scanned[$templateId] ) ) { continue; }
            $raw=$scan['data']??null;
            if($raw===null){
                $raw=get_post_meta($templateId,'_elementor_data',true);
                if(!empty($GLOBALS['wpdb']->last_error))$truncated=true;
            }
            $data=$this->normalizeTemplateData($raw);
            // An invalid stored document is not proof of absence.
            if(is_string($raw)&&trim($raw)!==''&&json_last_error()!==JSON_ERROR_NONE)$truncated=true;
            unset($scanQueue[$queueIndex]['data'],$raw);
            if(!$data)continue;
            $scanned[$templateId] = true;
            $listingDocuments[$templateId]=$listingInspector->scanDocument($data);
            if($inspector)$inspector->scanDocument($data,$templateId,$filterSurfaces,$filterDefinitions,$filterCounters);
            if ( 'reference' === (string) ( $scan['origin'] ?? '' ) ) { $referencedTemplatesScanned++; }

            $referenceCandidates = array();
            $this->walkElements(
                $data,
                $templateId,
                $queryIndex,
                $bindings,
                $providerIds,
                $querySurfaces,
                $querySurfaceCount,
                $elementsScanned,
                $truncated,
                $referenceCandidates,
                $templateReferenceCount,
                $templateReferencesTruncated
            );
            foreach ( $referenceCandidates as $candidate ) {
                $targetId = absint( $candidate['target_template_id'] ?? 0 );
                $chain = isset( $scan['reference_chain'] ) && is_array( $scan['reference_chain'] ) ? array_values( array_map( 'absint', $scan['reference_chain'] ) ) : array( $templateId );
                $nextDepth = (int) ( $scan['depth'] ?? 0 ) + 1;
                $status = 'template_reference_invalid';
                $resolved = false;

                if ( $targetId ) {
                    if ( in_array( $targetId, $chain, true ) ) {
                        $status = 'cycle_detected';
                    } elseif ( isset( $scheduled[$targetId] ) || isset( $scanned[$targetId] ) ) {
                        $status = 'resolved_catalogued';
                        $resolved = true;
                    } else {
                        $targetData = $this->referencedTemplateData( $targetId, $templateIndex );
                        if ( $targetData ) {
                            $status = 'resolved_reference';
                            $resolved = true;
                            $scheduled[$targetId] = true;
                            $scanQueue[] = array(
                                'template_id' => $targetId,
                                'data' => $this->templateReferenceProvider?$targetData:null,
                                'depth' => $nextDepth,
                                'reference_chain' => array_merge( $chain, array( $targetId ) ),
                                'origin' => 'reference',
                            );
                        } else {
                            $status = 'template_reference_unresolved';
                        }
                    }
                }

                $edge = array(
                    'source_template_id' => $templateId,
                    'source_node_id' => (string) ( $candidate['node_id'] ?? '' ),
                    'target_template_id' => $targetId,
                    'depth' => $nextDepth,
                    'status' => $status,
                    'resolved' => $resolved,
                    'reference_chain' => array_merge( $chain, $targetId ? array( $targetId ) : array() ),
                    'severity_hint' => $resolved ? 'info' : 'warning',
                    'authorizing' => false,
                );
                $templateReferences[] = $edge;
            }
        }

        if($queueIndex<count($scanQueue)||$deferFinalization){
            $checkpoint=compact('fingerprint','templates','bindings','providerIds','querySurfaces','querySurfaceCount',
                'elementsScanned','truncated','templateReferences','templateReferenceCount','templateReferencesTruncated',
                'referencedTemplatesScanned','scanQueue','scheduled','scanned','queueIndex','includeFilters','filterSurfaces','filterDefinitions','filterCounters','listingDocuments');
            if($queueIndex===count($scanQueue)&&$deferFinalization){
                if($truncated||$templateReferencesTruncated||empty($templates['available'])||!empty($templates['truncated'])||!empty($queries['truncated']))return ['available'=>false,'truncated'=>true,'scan_state'=>'failed'];
                return ['available'=>false,'truncated'=>false,'scan_state'=>'ready'];
            }
            return $this->pendingResult()+['documents_processed'=>$queueIndex,'documents_queued'=>count($scanQueue)];
        }
        // Intermediate batches hold only their own observations. Restore the
        // historical records once, after the final document has been visited.
        if($restoreObservations){
            $historical=$restoreObservations();
            foreach(TopologyCheckpoint::OBSERVATIONS as $field){
                if(!is_array($historical[$field]??null))throw new \RuntimeException('topology_checkpoint_observations_invalid');
                ${$field}=in_array($field,TopologyCheckpoint::LISTS,true)?array_merge($historical[$field],${$field}):($historical[$field]+${$field});
                unset($historical[$field]);
            }
        }
        $checkpoint=[];
        usort( $templateReferences, static function ( $a, $b ) {
            $ak = sprintf( '%010d|%s|%010d|%s', (int) ( $a['source_template_id'] ?? 0 ), (string) ( $a['source_node_id'] ?? '' ), (int) ( $a['target_template_id'] ?? 0 ), (string) ( $a['status'] ?? '' ) );
            $bk = sprintf( '%010d|%s|%010d|%s', (int) ( $b['source_template_id'] ?? 0 ), (string) ( $b['source_node_id'] ?? '' ), (int) ( $b['target_template_id'] ?? 0 ), (string) ( $b['status'] ?? '' ) );
            return strcmp( $ak, $bk );
        } );

        $bindings = $this->normalizeBindings( $bindings );
        $drift = $this->providerGroupDrift( $bindings, $querySurfaces, $queryIndex );
        $result = array(
            'query_fingerprint'=>$fingerprint,
            'contract' => self::CONTRACT,
            'native_internal_binding_revision'=>1,
            'topology_scan_revision'=>4,
            'authorizing' => false,
            'read_only' => true,
            'profile_mutation' => false,
            'available' => ! empty( $templates['available'] ) && ! empty( $queries['available'] ),
            'sources' => array( 'templates' => $templates['source'], 'query_builder' => $queries['source'] ),
            'templates_scanned' => count( $templates['items'] ),
            'templates_processed' => count( $scanned ),
            'root_templates_scanned' => count( $templates['items'] ),
            'referenced_templates_scanned' => $referencedTemplatesScanned,
            'template_references' => $templateReferences,
            'template_reference_count' => $templateReferenceCount,
            'template_references_truncated' => $templateReferencesTruncated,
            'template_reference_depth_limit' => null,
            'referenced_template_limit' => null,
            'query_builder_records_observed' => count( $queries['items'] ),
            'elements_scanned' => $elementsScanned,
            'truncated' => $truncated || $templateReferencesTruncated || ! empty( $templates['truncated'] ) || ! empty( $queries['truncated'] ),
            'provider_query_ids' => array_values( array_keys( $providerIds ) ),
            'bindings' => $bindings,
            'binding_count' => count( $bindings ),
            'listing_documents' => $listingDocuments,
            'bindings_truncated' => false,
            'query_surfaces' => $querySurfaces,
            'query_surface_count' => $querySurfaceCount,
            'query_surfaces_truncated' => false,
            'provider_group_drift' => $drift,
            'provider_group_drift_count' => count( $drift ),
            'provider_group_drift_truncated' => false,
        );
        if($inspector){
            $filterCatalogue=$templates;
            $filterCatalogue['processed_count']=count($templates['items'])+$referencedTemplatesScanned;
            $filterCatalogue['truncated']=$result['truncated'];
            $result['filter_definition_inspection']=$inspector->summarize($filterCatalogue,$filterSurfaces,$filterDefinitions,$filterCounters);
            $result['filter_definition_inspection']['cache_scope']='shared_topology_snapshot';
        }
        return $result;
    }

    private function queryFingerprint(array $index):string{
        $records=[];
        foreach(['internal','custom'] as $group){
            foreach($index[$group] as $items)foreach($items as $item){
                unset($item['query']);$records[]=json_encode($item);
            }
        }
        return $this->fingerprintRecords($records);
    }

    // Same multiset as queryFingerprint(), without allocating two query indexes.
    private function queryFingerprintFromQueries(array $queries):string{
        $records=[];
        foreach($queries as $query){
            if(!is_object($query))continue;
            $record=$this->queryRecord($query);
            unset($record['query']);
            $encoded=json_encode($record);
            if($record['internal_id']!=='')$records[]=$encoded;
            if($record['custom_query_id']!=='')$records[]=$encoded;
        }
        return $this->fingerprintRecords($records);
    }

    private function fingerprintRecords(array $records):string{
        sort($records,SORT_STRING);
        $hash=hash_init('sha256');
        foreach($records as $i=>$record){
            if($i!==0)hash_update($hash,"\n");
            hash_update($hash,(string)$record);
        }
        return hash_final($hash);
    }

    private function templates(): array {
        if ( $this->templateProvider ) {
            try {
                $items = call_user_func( $this->templateProvider );
                if ( $items instanceof \Traversable ) { $items = iterator_to_array( $items, false ); }
                return array( 'available' => is_array( $items ), 'source' => 'injected_template_provider', 'items' => is_array( $items ) ? array_values($items) : array(), 'truncated' => false );
            } catch ( \Throwable $error ) {
                return array( 'available' => false, 'source' => 'injected_template_provider_exception', 'items' => array(), 'truncated' => false );
            }
        }
        return self::nativeDocumentCatalogue();
    }

    public static function nativeDocumentCatalogue():array{
        if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_post_meta' ) ) {
            return array( 'available' => false, 'source' => 'elementor_template_api_unavailable', 'items' => array(), 'truncated' => false );
        }
        try {
            $items=[];$seen=[];$page=1;
            do{
                $ids=get_posts([
                    'post_type'=>['elementor_library','page'],'meta_key'=>'_elementor_data',
                    'post_status'=>['publish','draft','private'],'posts_per_page'=>self::DOCUMENT_PAGE_SIZE,
                    'paged'=>$page,'orderby'=>'ID','order'=>'ASC','fields'=>'ids','no_found_rows'=>true,
                    'suppress_filters'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false
                ]);
                if(!is_array($ids)||!empty($GLOBALS['wpdb']->last_error))throw new \RuntimeException('elementor_catalog_page_unavailable');
                foreach($ids as $rawId){
                    $id=absint($rawId);
                    if(!$id||isset($seen[$id]))throw new \RuntimeException('elementor_catalog_page_changed');
                    $seen[$id]=true;$items[]=['id'=>$id];
                }
                $page++;
            }while(count($ids)===self::DOCUMENT_PAGE_SIZE);
            return ['available'=>true,'source'=>'elementor_documents_elementor_data','items'=>$items,'truncated'=>false];
        } catch ( \Throwable $error ) {
            return array( 'available' => false, 'source' => 'elementor_template_scan_exception', 'items' => array(), 'truncated' => false );
        }
    }

    private function referencedTemplateData( int $templateId, array $templateIndex ): array {
        if ( isset( $templateIndex[$templateId] ) && is_array( $templateIndex[$templateId] ) ) { return $templateIndex[$templateId]; }
        if ( $this->templateReferenceProvider ) {
            try { return $this->normalizeTemplateData( call_user_func( $this->templateReferenceProvider, $templateId ) ); }
            catch ( \Throwable $error ) { return array(); }
        }
        if ( ! function_exists( 'get_post_meta' ) ) { return array(); }
        try {
            if ( function_exists( 'get_post_type' ) && 'elementor_library' !== (string) get_post_type( $templateId ) ) { return array(); }
            if ( function_exists( 'get_post_status' ) && ! in_array( (string) get_post_status( $templateId ), array( 'publish', 'draft', 'private' ), true ) ) { return array(); }
            return $this->normalizeTemplateData( get_post_meta( $templateId, '_elementor_data', true ) );
        } catch ( \Throwable $error ) { return array(); }
    }

    private function normalizeTemplateData( $data ): array {
        if ( is_string( $data ) ) {
            $decoded = json_decode( $data, true );
            $data = is_array( $decoded ) ? $decoded : array();
        }
        return is_array( $data ) ? $data : array();
    }

    private function queries(): array {
        try {
            if ( $this->queryProvider ) { $items = call_user_func( $this->queryProvider ); $source = 'injected_query_provider'; }
            else {
                $class = '\\Jet_Engine\\Query_Builder\\Manager';
                if ( ! class_exists( $class ) || ! method_exists( $class, 'instance' ) ) { return array( 'available'=>false, 'source'=>'query_builder_manager_unavailable', 'items'=>array(), 'truncated'=>false ); }
                $manager = $class::instance();
                if ( ! is_object( $manager ) || ! method_exists( $manager, 'get_queries' ) ) { return array( 'available'=>false, 'source'=>'query_builder_inventory_unavailable', 'items'=>array(), 'truncated'=>false ); }
                $items = $manager->get_queries(); $source = 'jet_engine_query_builder_manager_get_queries';
            }
            if ( $items instanceof \Traversable ) { $items = iterator_to_array( $items, false ); }
            if ( ! is_array( $items ) ) { return array( 'available'=>false, 'source'=>$source . '_invalid', 'items'=>array(), 'truncated'=>false ); }
            return array( 'available'=>true, 'source'=>$source, 'items'=>array_values($items), 'truncated'=>false );
        } catch ( \Throwable $error ) {
            return array( 'available'=>false, 'source'=>'query_builder_inventory_exception', 'items'=>array(), 'truncated'=>false );
        }
    }

    private function queryRecord($query):array{
        $internal = isset( $query->id ) && is_scalar( $query->id ) ? trim( (string) $query->id ) : '';
        $custom = isset( $query->query_id ) && is_scalar( $query->query_id ) ? QueryId::normalize( $query->query_id ) : '';
        $type = method_exists( $query, 'get_query_type' ) ? sanitize_key( (string) $query->get_query_type() ) : '';
        $postTypes = array();
        if ( 'posts' === $type && method_exists( $query, 'get_query_args' ) ) {
            $args = $query->get_query_args();
            if ( is_array( $args ) ) { $postTypes = $this->postTypes( $args['post_type'] ?? null ); }
        }
        return array( 'internal_id'=>$internal, 'custom_query_id'=>$custom, 'query_type'=>$type, 'post_types'=>$postTypes, 'query'=>$query );
    }

    private function queryIndex( array $queries ): array {
        $byInternal = array();
        $byCustom = array();
        foreach ( $queries as $query ) {
            if ( ! is_object( $query ) ) { continue; }
            $record=$this->queryRecord($query);
            $internal=$record['internal_id'];$custom=$record['custom_query_id'];
            if ( '' !== $internal ) { if ( ! isset( $byInternal[$internal] ) ) { $byInternal[$internal] = array(); } $byInternal[$internal][] = $record; }
            if ( '' !== $custom ) { if ( ! isset( $byCustom[$custom] ) ) { $byCustom[$custom] = array(); } $byCustom[$custom][] = $record; }
        }
        return array( 'internal'=>$byInternal, 'custom'=>$byCustom );
    }

    private function walkElements( array $nodes, int $templateId, array $queryIndex, array &$bindings, array &$providerIds, array &$querySurfaces, int &$querySurfaceCount, int &$elementsScanned, bool &$truncated, array &$templateReferenceCandidates = array(), int &$templateReferenceCount = 0, bool &$templateReferencesTruncated = false ): void {
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) { continue; }
            $elementsScanned++;
            $settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
            $nodeId = isset( $node['id'] ) && is_scalar( $node['id'] ) ? sanitize_text_field( (string) $node['id'] ) : '';
            $elType = isset( $node['elType'] ) && is_scalar( $node['elType'] ) ? sanitize_key( (string) $node['elType'] ) : '';
            $widgetType = isset( $node['widgetType'] ) && is_scalar( $node['widgetType'] ) ? sanitize_key( (string) $node['widgetType'] ) : '';

            if ( 'template' === $widgetType && array_key_exists( 'template_id', $settings ) ) {
                $templateReferenceCount++;
                $templateReferenceCandidates[] = array(
                    'node_id' => $nodeId,
                    'target_template_id' => is_scalar( $settings['template_id'] ) ? absint( $settings['template_id'] ) : 0,
                );
            }

            foreach ( array( 'query_id', '_element_id' ) as $key ) {
                if ( isset( $settings[$key] ) && is_scalar( $settings[$key] ) ) {
                    $candidate = QueryId::normalize( $settings[$key] );
                    if ( '' !== $candidate ) {
                        $providerIds[$candidate] = true;
                        if ( 'query_id' === $key ) {
                            $querySurfaceCount++;
                                $querySurfaces[] = array(
                                    'template_id'=>$templateId,
                                    'node_id'=>$nodeId,
                                    'el_type'=>$elType,
                                    'widget_type'=>$widgetType,
                                    'setting'=>$key,
                                    'query_id'=>$candidate,
                                    'content_provider'=>isset( $settings['content_provider'] ) && is_scalar( $settings['content_provider'] ) ? sanitize_key( (string) $settings['content_provider'] ) : '',
                                );
                        }
                    }
                }
            }
            $providerQueryId = isset( $settings['_element_id'] ) && is_scalar( $settings['_element_id'] ) ? QueryId::normalize( $settings['_element_id'] ) : '';
            $locator = isset( $settings['custom_query_id'] ) && is_scalar( $settings['custom_query_id'] ) ? trim( (string) $settings['custom_query_id'] ) : '';
            $customQueryEnabled = ! empty( $settings['custom_query'] ) && in_array( strtolower( trim( (string) $settings['custom_query'] ) ), array( '1','yes','true','on' ), true );
            if ( '' !== $providerQueryId && '' !== $locator && $customQueryEnabled ) {
                $matches = isset( $queryIndex['internal'][$locator] ) ? (array) $queryIndex['internal'][$locator] : array();
                if ( ! $matches ) {
                    $customLocator = QueryId::normalize( $locator );
                    $matches = '' !== $customLocator && isset( $queryIndex['custom'][$customLocator] ) ? (array) $queryIndex['custom'][$customLocator] : array();
                }
                $record = array(
                    'provider'=>'jet-engine', 'provider_query_id'=>$providerQueryId, 'template_id'=>$templateId,
                    'element_id'=>$providerQueryId, 'query_builder_locator'=>$locator, 'status'=>'blocked', 'reason'=>'query_builder_locator_not_found',
                    'query_builder_internal_id'=>'', 'query_builder_custom_query_id'=>'', 'query_type'=>'', 'post_types'=>array(),
                );
                if ( 1 === count( $matches ) ) {
                    $match = $matches[0];
                    $record['query_builder_internal_id'] = (string) $match['internal_id'];
                    $record['query_builder_custom_query_id'] = (string) $match['custom_query_id'];
                    $record['query_type'] = (string) $match['query_type'];
                    $record['post_types'] = (array) $match['post_types'];
                    if ( '' === $record['query_builder_custom_query_id'] && (
                        'jet-listing-grid'!==$widgetType || !preg_match('/^[1-9][0-9]*$/D',$locator)
                        || $locator!==$record['query_builder_internal_id']
                        || (function_exists('get_post_status')&&!$this->templateProvider&&get_post_status($templateId)!=='publish')
                    )) { $record['reason'] = 'query_builder_custom_id_missing'; }
                    elseif ( 'posts' !== $record['query_type'] ) { $record['reason'] = 'query_builder_query_not_posts'; }
                    elseif ( ! $record['post_types'] ) { $record['reason'] = 'query_builder_post_type_unbounded'; }
                    else { $record['status'] = 'verified'; $record['reason'] = 'verified'; }
                } elseif ( count( $matches ) > 1 ) { $record['reason'] = 'query_builder_locator_ambiguous'; }
                $bindings[] = $record;
            }
            if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
                $this->walkElements( $node['elements'], $templateId, $queryIndex, $bindings, $providerIds, $querySurfaces, $querySurfaceCount, $elementsScanned, $truncated, $templateReferenceCandidates, $templateReferenceCount, $templateReferencesTruncated );
            }
        }
    }

    private function providerGroupDrift( array $bindings, array $querySurfaces, array $queryIndex ): array {
        $anchors = array();
        $providerPostTypes = array();
        foreach ( $bindings as $binding ) {
            if ( ! is_array( $binding ) || 'verified' !== (string) ( $binding['status'] ?? '' ) ) { continue; }
            $providerQueryId = QueryId::normalize( $binding['provider_query_id'] ?? '' );
            if ( '' === $providerQueryId ) { continue; }
            $postTypes = $this->postTypes( $binding['post_types'] ?? array() );
            if ( ! isset( $providerPostTypes[$providerQueryId] ) ) { $providerPostTypes[$providerQueryId] = array(); }
            $providerPostTypes[$providerQueryId] = array_values( array_unique( array_merge( $providerPostTypes[$providerQueryId], $postTypes ) ) );
            sort( $providerPostTypes[$providerQueryId], SORT_STRING );
            foreach ( (array) ( $binding['template_ids'] ?? array() ) as $templateId ) {
                $templateId = absint( $templateId );
                if ( ! $templateId ) { continue; }
                if ( ! isset( $anchors[$templateId] ) ) { $anchors[$templateId] = array(); }
                $anchors[$templateId][$providerQueryId] = array( 'post_types'=>$postTypes );
            }
        }

        $out = array();
        $seen = array();
        foreach ( $querySurfaces as $surface ) {
            if ( ! is_array( $surface ) ) { continue; }
            $widgetType = sanitize_key( (string) ( $surface['widget_type'] ?? '' ) );
            if ( 0 !== strpos( $widgetType, 'jet-smart-filters-' ) ) { continue; }
            $templateId = absint( $surface['template_id'] ?? 0 );
            $observed = QueryId::normalize( $surface['query_id'] ?? '' );
            if ( ! $templateId || '' === $observed || empty( $anchors[$templateId] ) || isset( $anchors[$templateId][$observed] ) ) { continue; }

            $expectedIds = array_keys( $anchors[$templateId] );
            sort( $expectedIds, SORT_STRING );
            $expectedPostTypes = array();
            foreach ( $anchors[$templateId] as $record ) { $expectedPostTypes = array_merge( $expectedPostTypes, (array) ( $record['post_types'] ?? array() ) ); }
            $expectedPostTypes = array_values( array_unique( $this->postTypes( $expectedPostTypes ) ) );

            $observedPostTypes = isset( $providerPostTypes[$observed] ) ? (array) $providerPostTypes[$observed] : array();
            if ( ! $observedPostTypes && isset( $queryIndex['custom'][$observed] ) && 1 === count( (array) $queryIndex['custom'][$observed] ) ) {
                $match = reset( $queryIndex['custom'][$observed] );
                if ( is_array( $match ) && 'posts' === (string) ( $match['query_type'] ?? '' ) ) { $observedPostTypes = $this->postTypes( $match['post_types'] ?? array() ); }
            }
            $crossPostType = ! empty( $expectedPostTypes ) && ! empty( $observedPostTypes ) && ! array_intersect( $expectedPostTypes, $observedPostTypes );
            $key = implode( '|', array( $templateId, (string) ( $surface['node_id'] ?? '' ), $observed ) );
            if ( isset( $seen[$key] ) ) { continue; }
            $seen[$key] = true;
            $out[] = array(
                'status'=>'drift',
                'reason'=>$crossPostType ? 'provider_group_post_type_mismatch' : 'provider_group_unbound_in_template',
                'severity_hint'=>$crossPostType ? 'blocking' : 'warning',
                'template_id'=>$templateId,
                'node_id'=>(string) ( $surface['node_id'] ?? '' ),
                'widget_type'=>$widgetType,
                'observed_query_id'=>$observed,
                'observed_post_types'=>$observedPostTypes,
                'expected_provider_query_ids'=>$expectedIds,
                'expected_post_types'=>$expectedPostTypes,
                'authorizing'=>false,
            );
        }
        usort( $out, static function ( $a, $b ) {
            $ak = sprintf( '%010d|%s|%s', (int) ( $a['template_id'] ?? 0 ), (string) ( $a['node_id'] ?? '' ), (string) ( $a['observed_query_id'] ?? '' ) );
            $bk = sprintf( '%010d|%s|%s', (int) ( $b['template_id'] ?? 0 ), (string) ( $b['node_id'] ?? '' ), (string) ( $b['observed_query_id'] ?? '' ) );
            return strcmp( $ak, $bk );
        } );
        return $out;
    }

    private function normalizeBindings( array $bindings ): array {
        $groups = array();
        foreach ( $bindings as $binding ) {
            $key = implode( '|', array(
                (string) ( $binding['provider'] ?? '' ), (string) ( $binding['provider_query_id'] ?? '' ),
                (string) ( $binding['query_builder_internal_id'] ?? '' ), (string) ( $binding['query_builder_custom_query_id'] ?? '' ),
                (string) ( $binding['reason'] ?? '' )
            ) );
            if ( ! isset( $groups[$key] ) ) { $binding['template_ids'] = array(); $binding['evidence_count'] = 0; $groups[$key] = $binding; }
            $groups[$key]['evidence_count']++;
            $templateId = (int) ( $binding['template_id'] ?? 0 );
            if ( $templateId ) { $groups[$key]['template_ids'][] = $templateId; }
            unset( $groups[$key]['template_id'] );
        }
        foreach ( $groups as &$binding ) {
            $binding['template_ids'] = array_values( array_unique( array_map( 'absint', (array) $binding['template_ids'] ) ) );
            sort( $binding['template_ids'], SORT_NUMERIC );
        }
        unset( $binding );
        $out = array_values( $groups );
        usort( $out, static function ( $a, $b ) {
            $ak = (string) ($a['provider_query_id'] ?? '') . '|' . (string) ($a['query_builder_custom_query_id'] ?? '') . '|' . (string) ($a['query_builder_internal_id'] ?? '');
            $bk = (string) ($b['provider_query_id'] ?? '') . '|' . (string) ($b['query_builder_custom_query_id'] ?? '') . '|' . (string) ($b['query_builder_internal_id'] ?? '');
            return strcmp( $ak, $bk );
        } );
        return $out;
    }

    private function postTypes( $value ): array {
        $items = is_array( $value ) ? $value : ( is_scalar( $value ) ? array( $value ) : array() );
        $out = array();
        foreach ( $items as $item ) { $item = sanitize_key( (string) $item ); if ( '' === $item || 'any' === $item ) { return array(); } $out[] = $item; }
        $out = array_values( array_unique( array_filter( $out ) ) ); sort( $out, SORT_STRING ); return $out;
    }
}
