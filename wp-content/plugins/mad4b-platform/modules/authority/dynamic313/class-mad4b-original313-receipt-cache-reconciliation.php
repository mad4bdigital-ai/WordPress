<?php
/** Internal, bounded postimage cache maintenance. No database mutation or authorization. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-readback.php';
trait MAD4B_Original313_Receipt_Cache_Reconciliation_V1 {
    private static function reconcile_receipt_cache(array $names,array $transition,string $writer):array {
        $result=static fn($state,$attempted=false,$matched=false)=>[
            'state'=>$state,'cache_invalidation_attempted'=>$attempted,'option_readback_matched'=>$matched,
            'global_cache_convergence_verified'=>false,'database_retry_allowed'=>false,
            'authorizing'=>false,'database_mutation_performed'=>false,'original_313_certified'=>false];
        if(!preg_match('/^[a-f0-9]{64}$/D',$writer)
            ||($transition['authorizing']??null)!==false
            ||!is_array($transition['before']??null)||!is_array($transition['after']??null)
            ||array_keys($transition['before'])!==array_keys($names)||array_keys($transition['after'])!==array_keys($names))
            throw new RuntimeException('RECEIPT_CACHE_SCOPE_INVALID');
        $changed=[];
        foreach($names as $role=>$name){
            if(in_array($name,['alloptions','notoptions'],true))throw new RuntimeException('RECEIPT_CACHE_SCOPE_INVALID');
            if($transition['before'][$role]!==$transition['after'][$role]){
                $row=$transition['after'][$role];
                if(!is_array($row)||!is_string($row['value_sha256']??null)
                    ||!preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256']))
                    throw new RuntimeException('RECEIPT_CACHE_SCOPE_INVALID');
                $changed[$role]=$name;
            }
        }
        if(!$changed||count($changed)>3)throw new RuntimeException('RECEIPT_CACHE_SCOPE_INVALID');
        $observe=static function()use($names,$transition,$writer){
            $read=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
            return $read['writer_server_sha256']===$writer&&$read['rows']===$transition['after'];
        };
        try{if(!$observe())return $result('CACHE_POSTIMAGE_NOT_MATCHED_HOLD');}
        catch(Throwable $e){return $result('CACHE_STORAGE_READBACK_UNAVAILABLE_HOLD');}
        // Core option caching uses both shared maps and individual keys.
        // Never flush the whole cache or unrelated cache groups.
        try{
            foreach(array_merge(array_values($changed),['alloptions','notoptions']) as $key)
                wp_cache_delete($key,'options');
            $matched=true;$missing=new stdClass();
            foreach($changed as $role=>$name){
                $v=get_option($name,$missing);
                if($v===$missing||hash('sha256',maybe_serialize($v))!==$transition['after'][$role]['value_sha256'])
                    $matched=false;
            }
        }catch(Throwable $e){return $result('CACHE_PROVIDER_UNAVAILABLE_HOLD',true);}
        try{if(!$observe())return $result('CACHE_POSTIMAGE_CHANGED_HOLD',true);}
        catch(Throwable $e){return $result('CACHE_STORAGE_READBACK_UNAVAILABLE_HOLD',true);}
        return $matched?$result('CACHE_READBACK_MATCHED_OBSERVED',true,true):$result('CACHE_OPTION_READBACK_MISMATCH_HOLD',true);
    }
}
