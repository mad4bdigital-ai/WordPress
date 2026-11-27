<?php
if(!defined('ABSPATH'))exit;
/** Historical metadata only, from the existing protected host observation mount. */
final class MAD4B_Company_Resource_Host_Evidence {
    private const MAX_BYTES=131072;
    private static function canonical($v){
        if(is_object($v)){
            $a=get_object_vars($v);ksort($a,SORT_STRING);
            foreach($a as &$x)$x=self::canonical($x);unset($x);
            return (object)$a;
        }
        if(is_array($v))return array_map([__CLASS__,'canonical'],$v);
        return $v;
    }
    private static function digest($v){
        return hash('sha256',json_encode(self::canonical($v),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
    private static function sha($s,$len=64){return is_string($s)&&preg_match('/^[a-f0-9]{'.$len.'}$/D',$s);}
    private static function count_map($v){
        if(!is_object($v))throw new InvalidArgumentException('count map');
        $out=[];
        foreach(get_object_vars($v) as $key=>$count){
            if(!preg_match('/^[A-Z_]{1,80}$/D',$key)||!is_int($count)||$count<0)throw new InvalidArgumentException('count');
            $out[$key]=$count;
        }
        return $out;
    }
    private static function identity($v){
        if(!is_object($v))throw new InvalidArgumentException('identity');
        $r=get_object_vars($v);$keys=array_keys($r);sort($keys);
        if($keys!==['company','environment','origin','site_uuid']
            ||!is_string($r['company'])||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$r['company'])
            ||!in_array($r['environment'],['staging','production'],true)
            ||!is_string($r['site_uuid'])||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$r['site_uuid'])
            ||!is_string($r['origin'])||!preg_match('#^https://[a-z0-9.-]+/?$#D',$r['origin']))throw new InvalidArgumentException('identity shape');
        ksort($r);return $r;
    }
    /** Pure parser; never invokes a provider or evaluates a report. */
    public static function project(string $raw,array $registry):array {
        $empty=['state'=>'HOST_REVIEW_UNAVAILABLE','rows'=>[],'authorizing'=>false];
        try{
            if(strlen($raw)>self::MAX_BYTES||!$registry||count($registry)>200)return $empty;
            $d=json_decode($raw,false,32,JSON_THROW_ON_ERROR);
            if(!is_object($d)||($d->contract??null)!=='mad4b.host-resource-evidence-observation.v1'
                ||($d->state??null)!=='HISTORICAL_REVIEW_PREPARED'
                ||($d->authorizing??null)!==false||($d->execution_performed??null)!==false
                ||($d->fresh_live_observation??null)!==false||($d->published??null)!==false
                ||!is_int($d->prepared_at??null)||$d->prepared_at<=0||$d->prepared_at>time()+60
                ||!self::sha($d->development_head??null,40)||!self::sha($d->evidence_source_commit??null,40)
                ||($d->source_generation_matches??null)!==($d->development_head===$d->evidence_source_commit))return $empty;
            $s=$d->summary??null;
            if(!is_object($s)||($s->contract??null)!=='mad4b.unified-resource-evidence-summary.v1'
                ||($s->source_commit??null)!==$d->evidence_source_commit||($s->read_only??null)!==true
                ||!self::sha($s->original_review_sha256??null)||!self::sha($s->summary_sha256??null))return $empty;
            foreach(['fresh_live_observation','single_cross_resource_snapshot_verified','complete_reconciliation_verified','authorizing','mutation_performed'] as $flag)
                if(($s->$flag??null)!==false)return $empty;
            $body=clone $s;unset($body->summary_sha256);
            if(!hash_equals($s->summary_sha256,self::digest($body)))return $empty;
            $expected=[];foreach($registry as $key=>$identity)$expected[$key]=self::identity((object)$identity);
            ksort($expected);
            if(!self::sha($d->registry_sha256??null)||!hash_equals($d->registry_sha256,self::digest((object)array_map(static fn($r)=>(object)$r,$expected))))return $empty;
            if(!is_array($s->environments??null)||count($s->environments)!==count($expected))return $empty;
            $seen=[];$rows=[];$source_count=0;
            foreach($s->environments as $e){
                $t=self::identity($e->target??null);$key=$t['company'].':'.$t['environment'];
                if(($e->environment_key??null)!==$key||isset($seen[$key])||($expected[$key]??null)!==$t
                    ||($e->authorizing??null)!==false)return $empty;
                $seen[$key]=true;
                $rs=$e->resource_state??null;$ss=$e->schema_state??null;
                if(!in_array($rs,['SOURCE_REFERENCE','COMPARED_PARTIAL','NOT_OBSERVED'],true)
                    ||!in_array($ss,['SOURCE_REFERENCE','COMPARED_METADATA_ONLY','TARGET_METADATA_ONLY','NOT_OBSERVED'],true))return $empty;
                if($rs==='SOURCE_REFERENCE'||$ss==='SOURCE_REFERENCE'){
                    if($rs!==$ss||self::identity($s->source_identity??null)!==$t)return $empty;
                    ++$source_count;
                }
                $families=$e->definition_families??null;if(!is_array($families)||count($families)>512)return $empty;
                if($rs!=='COMPARED_PARTIAL'&&$families)return $empty;
                $base=['company'=>$t['company'],'environment'=>$t['environment'],'semantic_family'=>'resource_evidence',
                    'source_family'=>'historical_review','target_scope'=>'registered_environment',
                    'classification_basis'=>'historical_observation_only'];
                $rowbase=['selector'=>'','planner'=>'','executor'=>'','capability_family'=>'host_resource_evidence',
                    'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false];
                $summary=['resource_state'=>$rs,'schema_state'=>$ss,'definition_family_count'=>count($families),
                    'source_commit'=>$s->source_commit,'summary_sha256'=>$s->summary_sha256,
                    'fresh_live_observation'=>false,'complete_reconciliation_verified'=>false];
                if(isset($e->check_states))$summary['check_states']=self::count_map($e->check_states);
                if(isset($e->reader_coverage_summary)){
                    $v=$e->reader_coverage_summary;
                    if(!is_object($v)||($v->operation??null)!=='wordpress.resource.inventory.read'
                        ||!in_array($v->state??null,['CENTRAL_SOURCE','ORIGINAL_LOCAL_WPCLI_READ','PINNED_STAGING_READ',
                          'ORIGINAL_PINNED_RESOURCE_READ','REGISTERED_IDENTITY_INCOMPLETE','EXACT_HOST_SCOPE_NOT_REGISTERED',
                          'NATIVE_LOCAL_RESOURCE_READER_NOT_QUALIFIED','NATIVE_ENVIRONMENT_RESOURCE_READER_NOT_QUALIFIED',
                          'CENTRAL_AND_HOST_SCOPE_MISMATCH','ORIGINAL_RESOURCE_READER_OBSERVATION_UNAVAILABLE'],true)
                        ||!is_bool($v->local_database_binding_observed??null)||!self::sha($v->coverage_sha256??null)
                        ||($v->host_authority_required_globally??null)!==false
                        ||($v->operation_specific_admission_required??null)!==true||($v->authorizing??null)!==false)return $empty;
                    $summary['reader_coverage_summary']=['operation'=>$v->operation,'state'=>$v->state,
                        'coverage_sha256'=>$v->coverage_sha256,'local_database_binding_observed'=>$v->local_database_binding_observed,
                        'host_authority_required_globally'=>false,'operation_specific_admission_required'=>true,'authorizing'=>false];
                }
                if(isset($e->database_metadata_summary)){
                    $v=$e->database_metadata_summary;
                    if(!is_object($v)||!in_array($ss,['TARGET_METADATA_ONLY','COMPARED_METADATA_ONLY'],true)
                        ||($v->operation??null)!=='database.schema.inventory.read'
                        ||!in_array($v->reader??null,['original_local_wpcli','cross_ssh_wpcli','hostinger_pinned_read'],true)
                        ||!is_int($v->table_count??null)||$v->table_count<0
                        ||!self::sha($v->provider_observation_sha256??null)||!self::sha($v->observation_sha256??null)
                        ||($v->native_sql_endpoint_verified??null)!==false||($v->backup_execution_ready??null)!==false
                        ||($v->execution_authorized??null)!==false)return $empty;
                    $summary['database_metadata_summary']=['operation'=>$v->operation,'reader'=>$v->reader,
                        'table_count'=>$v->table_count,'provider_observation_sha256'=>$v->provider_observation_sha256,
                        'observation_sha256'=>$v->observation_sha256,'native_sql_endpoint_verified'=>false,
                        'backup_execution_ready'=>false,'execution_authorized'=>false];
                }
                if(isset($e->schema_summary)){
                    $v=$e->schema_summary;
                    if(!is_int($v->table_count??null)||$v->table_count<0||($v->ownership_verified??null)!==false)return $empty;
                    $counts=self::count_map($v->state_counts??null);
                    if(array_sum($counts)!==$v->table_count)return $empty;
                    $summary['schema_summary']=['table_count'=>$v->table_count,'state_counts'=>$counts,'ownership_verified'=>false];
                }
                if(isset($e->option_storage_summary)){
                    $v=$e->option_storage_summary;
                    if(!is_int($v->page_count??null)||$v->page_count<0||($v->values_compared??null)!==false
                        ||($v->same_collection_generation_verified??null)!==false)return $empty;
                    $summary['option_storage_summary']=['page_count'=>$v->page_count,'field_states'=>self::count_map($v->field_states??null),'values_compared'=>false];
                }
                $rows[]=$rowbase+['id'=>'resource-evidence:'.$key,'source_identity'=>$key,'kind'=>'historical_environment_evidence',
                    'classification_overrides'=>$base+['family'=>'environment_evidence','provider_setup_state'=>$rs],
                    'evidence_summary'=>$summary];
                $names=[];
                foreach($families as $f){
                    $name=$f->observed_family??null;
                    if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_:-]{0,95}$/D',$name)||isset($names[$name])
                        ||!in_array($f->state??null,['OBSERVED','NOT_OBSERVED'],true)
                        ||($f->catalog_family_binding_verified??null)!==false||!is_int($f->candidate_count??null)||$f->candidate_count<0)return $empty;
                    $names[$name]=true;
                    $data=['observed_family'=>$name,'state'=>$f->state,'candidate_count'=>$f->candidate_count,
                        'catalog_family_binding_verified'=>false,'source_commit'=>$s->source_commit];
                    foreach(['source_only_definition_count','target_only_definition_count','ambiguous_identity_count'] as $field){
                        $v=$f->$field??null;if($v!==null&&(!is_int($v)||$v<0))return $empty;$data[$field]=$v;
                    }
                    $rows[]=$rowbase+['id'=>'resource-evidence:'.$key.':'.$name,'source_identity'=>$name,'kind'=>'historical_definition_evidence',
                        'classification_overrides'=>$base+['family'=>$name,'resource_kind'=>$name,'provider_setup_state'=>$f->state],
                        'evidence_summary'=>$data];
                }
            }
            if($source_count!==1)return $empty;
            return ['state'=>'HISTORICAL_REVIEW_OBSERVED','rows'=>$rows,'prepared_at'=>$d->prepared_at,
                'evidence_source_commit'=>$d->evidence_source_commit,'development_head_at_preparation'=>$d->development_head,
                'summary_sha256'=>$s->summary_sha256,'authorizing'=>false,'fresh_live_observation'=>false];
        }catch(Throwable $e){return $empty;}
    }
    public static function observe():array {
        $empty=['state'=>'HOST_REVIEW_UNAVAILABLE','rows'=>[],'authorizing'=>false];
        if(!class_exists('MAD4B_SCP_Policy',false)||!MAD4B_SCP_Policy::can_admin()||!MAD4B_SCP_Policy::can_read()
            ||!class_exists('MAD4B_Company_Environment_Registry_V2',false)||!MAD4B_Company_Environment_Registry_V2::admin())return $empty;
        $path='/run/mad4b-native-abilities/resource-evidence-observation.json';
        if(!is_file($path)||is_link($path)||!is_readable($path)||fileowner($path)!==0||(fileperms($path)&0022)!==0)return $empty;
        $raw=file_get_contents($path,false,null,0,self::MAX_BYTES+1);if(!is_string($raw))return $empty;
        $registry=[];
        foreach(MAD4B_Company_Environment_Registry_V2::discover() as $company=>$r)
            foreach($r['environments'] as $env=>$t)
                $registry[$company.':'.$env]=['company'=>$company,'environment'=>$env,'origin'=>$t['canonical_origin']??null,'site_uuid'=>$t['site_uuid']??null];
        return self::project($raw,$registry);
    }
}
