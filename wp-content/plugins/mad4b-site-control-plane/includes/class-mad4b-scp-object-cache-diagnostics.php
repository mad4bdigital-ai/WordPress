<?php
/**
 * Passive object-cache diagnosis with explicit, bounded Staging CLI acceptance.
 * Page cache, extensions and drop-ins are only hints; no runtime proof inferred.
 */
if (!defined('ABSPATH')) { exit; }
final class MAD4B_SCP_Object_Cache_Diagnostics {
    const CONTRACT='mad4b.object-cache-diagnostics.v1';
    const GROUP='mad4b-object-cache-acceptance';
    const TTL=12;

    public static function status(): array {
        $persistent=function_exists('wp_using_ext_object_cache') && (bool)wp_using_ext_object_cache();
        $api=array(
            'add'=>function_exists('wp_cache_add'),
            'increment'=>function_exists('wp_cache_incr'),
            'get'=>function_exists('wp_cache_get'),
            'delete'=>function_exists('wp_cache_delete'),
        );
        $dropin=defined('WP_CONTENT_DIR') && is_file(WP_CONTENT_DIR.'/object-cache.php');
        $ls=defined('LSCWP_V') || defined('LSCWP_DIR')
            || (function_exists('is_plugin_active') && is_plugin_active('litespeed-cache/litespeed-cache.php'));
        $cls=isset($GLOBALS['wp_object_cache']) && is_object($GLOBALS['wp_object_cache'])
            ? strtolower(get_class($GLOBALS['wp_object_cache'])):'';
        $hint='unknown';
        if(false!==strpos($cls,'memcache')){$hint='memcached_class_hint';}
        elseif(false!==strpos($cls,'redis')){$hint='redis_class_hint';}
        elseif(false!==strpos($cls,'litespeed')||false!==strpos($cls,'lscache')){$hint='litespeed_class_hint';}
        $waf=defined('MAD4B_SCP_EXTERNAL_WAF_RATE_LIMIT_VERIFIED')&&true===MAD4B_SCP_EXTERNAL_WAF_RATE_LIMIT_VERIFIED;
        return array(
            'contract'=>self::CONTRACT,'read_only'=>true,'authorizing'=>false,'mutation_performed'=>false,
            'litespeed_cache_detected'=>(bool)$ls,'object_cache_dropin_present'=>(bool)$dropin,
            'persistent_object_cache_reported'=>$persistent,
            'memcached_php_extension_available'=>extension_loaded('memcached')||class_exists('Memcached',false),
            'memcache_php_extension_available'=>extension_loaded('memcache')||class_exists('Memcache',false),
            'redis_cluster_class_available'=>class_exists('RedisCluster',false),
            'redis_php_extension_available'=>extension_loaded('redis')||class_exists('Redis',false),
            'implementation_hint'=>$hint,'wp_cache_api'=>$api,
            'ajax_rate_limit_mode'=>$persistent&&$api['add']&&$api['increment']?'persistent_object_cache':
                ($waf?'external_waf_attested':'rate_limit_backend_unavailable'),
            'cross_request_proven'=>false,'atomic_increment_proven'=>false,
            'ttl_expiration_proven'=>false,'multi_node_shared_storage_proven'=>false,
            'connection_proven'=>false,'passive_evidence_only'=>true,
            'operator_action'=>'perform_authorized_staging_cross_request_and_concurrency_probe'
        );
    }

    /** Internal exact post_meta observation using the reviewed native
     * LiteSpeed read semantics. No cache key construction, probes, config
     * reads, connection replacement, deletion or provider authority.
     */
    public static function observe_native_post_meta_absence(int $id): array {
        return self::observe_native_absence($id,'post_meta',$id>0);
    }

    /** Internal observation of the key produced by the native custom-table owner. */
    public static function observe_native_custom_post_meta_absence(int $id, object $owner):array {
        $valid=$id>0&&current_user_can('read_post',$id)&&get_class($owner)==='Jet_Engine\\CPT\\Custom_Tables\\Meta_Storage'&&
            $owner->object_type==='post'&&$owner->object_slug===get_post_type($id)&&is_callable([$owner,'get_cache_key']);
        $key=$valid?$owner->get_cache_key($id):'';
        return self::observe_native_absence($key,'jet_engine_custom_tables',$valid&&is_string($key)&&strlen($key)<=200&&preg_match('/^[A-Za-z0-9_]+$/D',$key));
    }

    private static function observe_native_absence($key,string $group,bool $valid):array {
        $out=['contract'=>'mad4b.native-object-cache-absence.v1',
            'state'=>'UNQUALIFIED_PROVIDER','backend_absence_observed'=>false,
            'authorizing'=>false,'provider_receipt_verified'=>false];
        if(!$valid||!function_exists('wp_using_ext_object_cache')||!wp_using_ext_object_cache())return $out;
        try{
            $cache=$GLOBALS['wp_object_cache']??null;
            if(!is_object($cache))return $out;

            // The active drop-in owns key mapping and the native read. This
            // method is a read-only contract: no cache values, local misses or
            // inferred success from extension availability.
            $method='mad4b_observe_backend_key_v1';
            if(method_exists($cache,$method)){
                if(!is_callable([$cache,$method]))return $out;
                $state=$cache->$method($key,$group);
                if(($GLOBALS['wp_object_cache']??null)!==$cache||!wp_using_ext_object_cache())return $out;
                $states=[
                    'absent'=>'NATIVE_ABSENCE_OBSERVED',
                    'present'=>'KEY_PRESENT',
                    'unavailable'=>'BACKEND_UNAVAILABLE_OR_BYPASSED',
                    'request_local'=>'REQUEST_LOCAL_GROUP',
                ];
                $out['state']=is_string($state)?($states[$state]??'PROVIDER_MISS_SEMANTICS_UNQUALIFIED'):'PROVIDER_MISS_SEMANTICS_UNQUALIFIED';
                $out['backend_absence_observed']=$state==='absent';
                return $out;
            }

            // Compatibility for reviewed LiteSpeed wrappers without the
            // explicit method. The wrapper's native semantics apply both to
            // its Redis path and to its Memcached RES_NOTFOUND path.
            if(!class_exists('LiteSpeed\Object_Cache',false)||get_class($cache)!=='WP_Object_Cache')return $out;
            // Discover the observation contract before checking its reviewed source.
            // A generic false result or connectivity API is not a miss receipt.
            $required=['usable','can_read','last_get_missed','is_non_persistent'];
            $missing=array_values(array_filter($required,static fn($method)=>!method_exists('LiteSpeed\\Object_Cache',$method)));
            if($missing){
                $out['state']='PROVIDER_MISS_SEMANTICS_UNQUALIFIED';
                $out['missing_observation_methods']=$missing;
                return $out;
            }
            // Exact reviewed implementations, not an assertion based on class names.
            $pins=[
                'LiteSpeed\Object_Cache'=>['1ce8de683382a35231194285c48abf7bebb6d0d9e0812937fe005ed279de9da5'],
                'WP_Object_Cache'=>['f542d01f5845a57fd387747c0aa6451ade65b99fe673818fbf79c302b76c5d26',
                    'ca76509a1b5f866402d4e1c5c5a7484423092a265eb58d93beb24cb31d0d950a'],
                'LiteSpeed\Root'=>['7e781a6ce9274245ed86abcf3a404980fda74a4466ee506e68dd5fc9d663eaca'],
            ];
            foreach($pins as $class=>$hashes){
                $file=(new ReflectionClass($class))->getFileName();
                if(!is_string($file)||!in_array(hash_file('sha256',$file),$hashes,true))return $out;
            }
            $file=(new ReflectionFunction('wp_cache_get'))->getFileName();
            if(!is_string($file)||hash_file('sha256',$file)!=='fba4fa7189d1506eac28fed65cfc2d415a52448dd482b364812f837bcfca6867')return $out;
            $native=\LiteSpeed\Object_Cache::cls();
            // Native wrapper exposes these through its compatibility __get.
            if($cache->_object_cache===$native&&$native->is_non_persistent($group)){
                $out['state']='REQUEST_LOCAL_GROUP';return $out;
            }
            if($cache->_object_cache!==$native||!$native->can_read($group)||!$native->usable()){
                $out['state']='BACKEND_UNAVAILABLE_OR_BYPASSED';return $out;
            }
            $before=$cache->count_miss;$total=$cache->cache_total;
            $found=null;$value=wp_cache_get($key,$group,true,$found);
            // The wrapper increments count_miss only on the native read
            // path. This rejects a stale last_get_missed after a local miss.
            if($found===false&&$value===false&&is_int($before)&&is_int($total)&&
               $cache->count_miss===$before+1&&$cache->cache_total===$total+1&&
               $native->last_get_missed()===true){
                $out['state']='NATIVE_ABSENCE_OBSERVED';
                $out['backend_absence_observed']=true;
            }else $out['state']=$found===true?'KEY_PRESENT':'NATIVE_ABSENCE_UNCONFIRMED';
        }catch(\Throwable $e){$out['state']='NATIVE_OBSERVATION_FAILED';}
        return $out;
    }

    /** Ephemeral namespaced key only; never exposed through a governed read ability. */
    public static function cli_probe($phase,$token='') {
        if(!defined('WP_CLI')||true!==WP_CLI||!function_exists('wp_get_environment_type')
            ||!in_array(wp_get_environment_type(),array('staging','development','local'),true)
            ||!function_exists('current_user_can')||!current_user_can('manage_options')) {
            return self::error('mad4b_cache_probe_forbidden');
        }
        $status=self::status();
        if(!$status['persistent_object_cache_reported']||in_array(false,$status['wp_cache_api'],true)){
            return self::error('mad4b_cache_probe_backend_unavailable');
        }
        if(in_array($phase,['seed','invalidation-seed'],true)) {
            try{$token=bin2hex(random_bytes(16));}
            catch(\Throwable$e){return self::error('mad4b_cache_probe_random_failed');}
        }
        if(!is_string($token)||1!==preg_match('/^[a-f0-9]{32}$/D',$token)){
            return self::error('mad4b_cache_probe_invalid_token');
        }
        $key='mad4b_ocp_'.hash('sha256',$token);
        if(in_array($phase,['invalidation-seed','invalidation-delete','invalidation-verify'],true)){
            return self::invalidation_probe($phase,$token,$key);
        }
        if('seed'===$phase) {
            if(true!==wp_cache_add($key,1,self::GROUP,self::TTL)){
                return self::error('mad4b_cache_probe_add_failed');
            }
            $count=wp_cache_incr($key,1,self::GROUP);
            if(false===$count||2!==(int)$count){return self::error('mad4b_cache_probe_increment_failed');}
            return array('contract'=>self::CONTRACT,'phase'=>'seed','token'=>$token,
                'counter'=>2,'ttl_seconds'=>self::TTL,'cross_request_proven'=>false,
                'atomic_increment_proven'=>false,'multi_node_shared_storage_proven'=>false);
        }
        $found=false;
        $value=wp_cache_get($key,self::GROUP,false,$found);
        if('expiry'===$phase) {
            return array('contract'=>self::CONTRACT,'phase'=>'expiry',
                'expired_observed'=>!$found,'ttl_expiration_proven'=>false,
                'elapsed_ttl_proven'=>false,
                'expiry_missing_key_is_not_ttl_proof'=>true,
                'multi_node_shared_storage_proven'=>false);
        }
        if(!$found||!is_numeric($value)||(int)$value<2){
            return self::error('mad4b_cache_probe_cross_request_failed');
        }
        if('read'===$phase) {
            return array('contract'=>self::CONTRACT,'phase'=>'read',
                'counter'=>(int)$value,'cross_request_proven'=>true,
                'atomic_increment_proven'=>false,'multi_node_shared_storage_proven'=>false);
        }
        if('increment'===$phase) {
            $count=wp_cache_incr($key,1,self::GROUP);
            if(false===$count||(int)$count<3){return self::error('mad4b_cache_probe_increment_failed');}
            return array('contract'=>self::CONTRACT,'phase'=>'increment','counter'=>(int)$count,
                'atomic_increment_proven'=>false,'parallel_worker_reconciliation_required'=>true);
        }
        return self::error('mad4b_cache_probe_action_unsupported');
    }

    /** Bounded staging-only test of targeted deletion; not provider admission. */
    private static function invalidation_probe($phase,$token,$key) {
        $target=$key.'_target';$control=$key.'_control';$ttl=90;
        $out=['contract'=>self::CONTRACT,'phase'=>$phase,'token'=>$token,
            'provider_receipt_verified'=>false,'execution_ready'=>false,
            'authorizing'=>false,'ttl_seconds'=>$ttl];
        if($phase==='invalidation-seed'){
            $stamp=time();
            if(wp_cache_add($control,$stamp,self::GROUP,$ttl)!==true||
               wp_cache_add($target,$stamp,self::GROUP,$ttl)!==true)
                return self::error('mad4b_cache_probe_add_failed');
            return $out+['seeded'=>true];
        }
        $controlFound=null;$stamp=wp_cache_get($control,self::GROUP,true,$controlFound);
        if($controlFound!==true||!is_int($stamp)||$stamp>time()||time()-$stamp>30)
            return self::error('mad4b_cache_probe_control_unconfirmed');
        $found=null;$value=wp_cache_get($target,self::GROUP,true,$found);
        if($phase==='invalidation-delete'){
            if($found!==true||$value!==$stamp)
                return self::error('mad4b_cache_probe_target_unconfirmed');
            if(wp_cache_delete($target,self::GROUP)!==true)
                return self::error('mad4b_cache_probe_delete_failed');
            return $out+['target_delete_reported'=>true,'control_present'=>true];
        }
        if($found!==false||$value!==false)
            return self::error('mad4b_cache_probe_target_still_present');
        return $out+['target_absence_observed'=>true,'control_present'=>true,
            'independent_process_required'=>true,'eviction_not_excluded'=>true];
    }

    private static function error($code) {
        return class_exists('WP_Error')?new WP_Error($code,'Object Cache acceptance probe denied or failed.'):
            array('error'=>$code);
    }
}
