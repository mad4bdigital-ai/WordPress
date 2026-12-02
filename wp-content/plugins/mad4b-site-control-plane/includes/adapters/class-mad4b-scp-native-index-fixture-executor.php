<?php
defined('ABSPATH') || exit;
require_once dirname(__DIR__).'/class-mad4b-scp-native-index-reconciliation.php';

/** Native writer qualification using the existing isolated resource fixture
 * convention. No live route, cron registration, or production admission. */
final class MAD4B_SCP_Native_Index_Fixture_Executor {
    public static function execute_fixture(array $context,array $localization,array $baseline,array $budget):array {
        global $wpdb;
        $result=static fn(string $state,bool $verified=false,int $processed=0)=>[
            'contract'=>'mad4b.native-index-fixture-execution.v1','state'=>$state,
            'processed'=>$processed,'verified'=>$verified,'fixture_only'=>true,'certifies_live_behavior'=>false];
        if(PHP_SAPI!=='cli'||!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||
            ABSPATH!=='/fixture-wp/'||!is_object($wpdb)||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||
            $wpdb->prefix!=='fixture_'||wp_using_ext_object_cache()||!current_user_can('manage_options'))
            return $result('FIXTURE_NOT_ADMITTED');
        $transaction=false;$committed=false;$processed=0;
        try {
            $manager=jet_smart_filters()->indexer??null;
            $table=Jet_Smart_Filters_DB::get_table_full_name('indexer');
            if(!($manager instanceof Jet_Smart_Filters_Indexer_Manager)||$manager->table_name!==$table)
                return $result('NATIVE_WRITER_UNQUALIFIED');
            foreach([$table,$wpdb->posts,$wpdb->postmeta,$wpdb->term_relationships,$wpdb->term_taxonomy] as $name){
                if(!is_string($name)||!preg_match('/^[a-zA-Z0-9_]+$/D',$name)||
                    $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$name))!=='InnoDB')
                    return $result('FIXTURE_STORAGE_UNQUALIFIED');
            }
            if((string)$wpdb->get_var('SELECT @@in_transaction')!=='0'||$wpdb->query('START TRANSACTION')===false)
                return $result('TRANSACTION_UNAVAILABLE');
            $transaction=true;
            $fresh=MAD4B_SCP_Native_Index_Reconciliation::qualify_full_object_scope($context,$localization,$budget);
            if(($fresh['state']??null)!=='FULL_OBJECT_SCOPE_PROJECTED'||
                !is_string($baseline['revision']??null)||!hash_equals($fresh['revision'],$baseline['revision']))
                return $result('STALE_PLAN');
            foreach(array_keys($fresh['candidates']) as $id)
                if(!current_user_can('edit_post',$id))return $result('OBJECT_NOT_EDITABLE');
            foreach(array_keys($fresh['candidates']) as $id){
                $post=get_post($id);
                if(!($post instanceof WP_Post)||$post->ID!==$id||$post->post_status!=='publish'||
                    $post->post_password!==''||!in_array($post->post_type,$manager->indexed_post_types,true))
                    return $result('OBJECT_CHANGED',false,$processed);
                $manager->post_updated($id,$post);
                $processed++;
                if(!empty($wpdb->last_error)||(string)$wpdb->get_var('SELECT @@in_transaction')!=='1')
                    return $result('NATIVE_EXECUTION_UNCERTAIN',false,$processed);
            }
            $check=MAD4B_SCP_Native_Index_Reconciliation::verify_full_object_scope($context,$fresh,$budget);
            if(($check['state']??null)!=='INDEX_READBACK_MATCHED'||!$check['index_rows_verified']||
                (string)$wpdb->get_var('SELECT @@in_transaction')!=='1')
                return $result('READBACK_NOT_VERIFIED',false,$processed);
            if($wpdb->query('COMMIT')===false)return $result('COMMIT_UNCERTAIN',false,$processed);
            $committed=true;
            $after=MAD4B_SCP_Native_Index_Reconciliation::verify_full_object_scope($context,$fresh,$budget);
            return ($after['state']??null)==='INDEX_READBACK_MATCHED'&&$after['index_rows_verified']?
                $result('FIXTURE_VERIFIED',true,$processed):$result('COMMITTED_READBACK_UNCERTAIN',false,$processed);
        }catch(Throwable $e){return $result('FIXTURE_EXECUTION_UNCERTAIN',false,$processed);}
        finally{
            if($transaction&&!$committed)$wpdb->query('ROLLBACK');
        }
    }
    /** Exercise the real cache owner after an independently verified repair.
     * This remains fixture-only until the live execution contract is qualified. */
    public static function handoff_cache_fixture(array $context,array $baseline,array $budget):array {
        global $wpdb;
        $result=['contract'=>'mad4b.native-index-cache-handoff.v1','state'=>'FIXTURE_NOT_ADMITTED',
            'fixture_only'=>true,'index_rows_verified'=>false,'epochs_updated'=>false,
            'origin_verified'=>false,'recheck_queued'=>false,'closed'=>false];
        if(PHP_SAPI!=='cli'||!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||
            ABSPATH!=='/fixture-wp/'||!is_object($wpdb)||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||
            $wpdb->prefix!=='fixture_'||wp_using_ext_object_cache()||!current_user_can('manage_options'))
            return $result;
        $result['state']='HANDOFF_UNRESOLVED';
        try{
            if(!class_exists('MAD4B_Page_Dependency_Cache',false)||
                !class_exists('MAD4B_SCP_Content_Readiness_Alerts',false))return $result;
            $plan=MAD4B_SCP_Native_Index_Reconciliation::plan_verified_cache_impact($context,$baseline,$budget);
            if(($plan['state']??null)!=='IMPACT_PLANNED'||empty($plan['index_rows_verified']))return $result;
            $result['index_rows_verified']=true;
            $deps=$plan['dependencies'];
            if(!$deps||count($deps)>160||!MAD4B_Page_Dependency_Cache::ready()){
                $result['state']='CACHE_SCOPE_UNAVAILABLE';return $result;
            }
            // Use the existing broad recheck when consumer coverage is partial.
            // Queue before mutation so a failed or partial purge cannot lose work.
            $result['recheck_queued']=MAD4B_SCP_Content_Readiness_Alerts::queue_browser_recheck('native_index_repaired',0,$deps,$generation);
            if(!$result['recheck_queued']){$result['state']='RECHECK_QUEUE_FAILED';return $result;}
            $recovery=MAD4B_SCP_Content_Readiness_Alerts::retry_index_cache($generation);
            $result['retry_scheduled']=$recovery['retry_scheduled'];
            $receipt=$recovery['cache_receipt']??[];
            $result['cache_receipt']=$receipt;
            $result['epochs_updated']=($receipt['contract']??null)==='mad4b.page-dependency.invalidate.v1'&&
                empty($receipt['status'])&&($receipt['affected']??0)>0;
            // Origin may be absent in the isolated fixture. Never treat a
            // successful epoch write or zero paths as proof of origin eviction.
            $origin=$receipt['origin_purge']??[];
            $result['origin_generation_acknowledged']=($origin['generation_acknowledged']??false)===true&&
                ($origin['status']??null)==='ok'&&is_int($origin['requested_paths']??null)&&
                $origin['requested_paths']>0&&$origin['paths']===$origin['requested_paths']&&
                $origin['versioned']===$origin['requested_paths'];
            // The coordinator receipt and a fresh browser response are
            // separate facts. This method never probes or certifies HTML.
            $result['origin_verified']=false;
            $result['origin_barrier_recorded']=$recovery['origin_barrier_recorded'];
            $result['state']=$result['epochs_updated']?'CACHE_EPOCHS_UPDATED_RECHECK_PENDING':'CACHE_INVALIDATION_UNRESOLVED';
        }catch(Throwable $e){$result['state']='HANDOFF_UNRESOLVED';}
        return $result;
    }

}
