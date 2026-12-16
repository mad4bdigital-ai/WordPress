<?php
/** Track native Query Builder definition changes, without executing queries. */
defined('ABSPATH')||exit;
final class MAD4B_Query_Definition_Observer_V1 {
    const OPTION='mad4b_cache_query_definition_observation_v1';
    private static array $native_sites=[];
    private static bool $shutdown_registered=false;
    /** Coalesce successful native writes in one request. The authoritative
     * registry is read after the provider has completed its write lifecycle.
     * Cron remains the recovery path for out-of-band writes and failed reads. */
    public static function request_native_observation():void {
        self::$native_sites[get_current_blog_id()]=true;
        if(self::$shutdown_registered)return;
        self::$shutdown_registered=true;
        add_action('shutdown',[self::class,'observe_native_request'],50,0);
    }
    public static function observe_native_request():void {
        $site=get_current_blog_id();
        // Never switch blogs or attribute another site's mutation to this
        // registry. Its existing cron observer will recover the change.
        if(!isset(self::$native_sites[$site]))return;
        unset(self::$native_sites[$site]);
        self::observe();
    }

    /** Preserve associative and list order: e.g. multi-column orderby is ordered. */
    private static function valid_value($v,int $depth=0):bool {
        if($depth>64)return false;
        if(is_array($v)){foreach($v as $x)if(!self::valid_value($x,$depth+1))return false;return true;}
        return is_null($v)||is_scalar($v);
    }
    public static function snapshot(array $rows):?array {
        $out=[];
        foreach($rows as $row){
            if(!is_array($row)||($row['status']??null)!=='query')return null;
            $id=filter_var($row['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false||isset($out[$id]))return null;
            $definition=[];
            foreach(['slug','status','labels','args','meta_fields'] as $key){
                if(!array_key_exists($key,$row))return null;
                $value=$row[$key];
                if(in_array($key,['labels','args','meta_fields'],true)){
                    if(!is_string($value)||!is_serialized($value))return null;
                    $value=@unserialize($value,['allowed_classes'=>false]);
                    if(!is_array($value)||!self::valid_value($value))return null;
                }elseif(!is_null($value)&&!is_string($value))return null;
                $definition[$key]=$value;
            }
            // Serialize preserves integer/string distinctions and ordered maps.
            $out[$id]=hash('sha256',serialize($definition));
        }
        ksort($out,SORT_NUMERIC);
        return $out;
    }
    public static function diff(array $before,array $after):array {
        $changes=[];
        foreach($before as $id=>$sha){
            if(!array_key_exists($id,$after))$changes[$id]='removed';
            elseif(!hash_equals($sha,$after[$id]))$changes[$id]='changed';
        }
        foreach($after as $id=>$sha)if(!array_key_exists($id,$before))$changes[$id]='added';
        ksort($changes,SORT_NUMERIC);
        return $changes;
    }
    /** A first observation establishes a baseline, not a mutation claim.
     * Pending changes survive later scans and are not acknowledged by detection. */
    public static function next_state(?array $previous,array $hashes,bool $complete=false):?array {
        if($previous===null)return ['contract'=>1,'hashes'=>$hashes,'pending'=>[]];
        if(($previous['contract']??null)!==1||!is_array($previous['hashes']??null)||!is_array($previous['pending']??null))return null;
        foreach($previous['hashes'] as $id=>$sha)if(!is_int($id)||$id<1||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))return null;
        // Native registry returning zero after nonzero is ambiguous; never
        // treat a failed/partial read as deletion of the entire inventory.
        if(!$hashes&&$previous['hashes']&&!$complete)return null;
        $changes=self::diff($previous['hashes'],$hashes);$pending=$previous['pending'];
        foreach($changes as $id=>$kind){
            $pending[$id]=['kind'=>$kind,'before'=>$previous['hashes'][$id]??null,'after'=>$hashes[$id]??null];
        }
        ksort($pending,SORT_NUMERIC);
        return ['contract'=>1,'hashes'=>$hashes,'pending'=>$pending];
    }
    private static function valid_count($value):bool {
        return (is_int($value)&&$value>=0)||(is_string($value)&&ctype_digit($value)&&((string)(int)$value)===$value);
    }
    public static function observe():array {
        $manager='Jet_Engine\Query_Builder\Manager';$unknown=['state'=>'registry_unavailable','coverage_complete'=>false];
        if(!class_exists($manager,false)||!did_action('jet-engine/query-builder/after-queries-setup'))return $unknown;
        global $wpdb;
        try{
            $data=$manager::instance()->data??null;
            if(!is_object($data)||($data->table??null)!=='post_types'||($data->query_args??null)!==['status'=>'query']||!is_callable([$data->db??null,'count'])||!is_callable([$data->db??null,'query']))return $unknown;
            // Capture the authoritative baseline before the registry read.
            // A concurrent writer must win or fail the subsequent CAS, never
            // allow an older snapshot to overwrite a newly observed change.
            $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",self::OPTION));
            if($wpdb->last_error!=='')return $unknown;
            $previous=$raw===null?null:maybe_unserialize($raw);
            if($raw!==null&&!is_array($previous))return ['state'=>'baseline_invalid','coverage_complete'=>false];
            $scope=['status'=>'query'];
            $before=$data->db->count($data->table,$scope);
            if($wpdb->last_error!==''||!self::valid_count($before))return $unknown;
            $rows=$data->db->query($data->table,$scope,null,false);
            if(!is_array($rows)||$wpdb->last_error!=='')return $unknown;
            $after=$data->db->count($data->table,$scope);
            if($wpdb->last_error!==''||!self::valid_count($after)||(int)$before!==count($rows)||(int)$after!==count($rows))return $unknown;
            $hashes=self::snapshot($rows);if($hashes===null)return $unknown;
            $next=self::next_state($previous,$hashes,true);
            if($next===null)return ['state'=>'snapshot_unproven','coverage_complete'=>false];
            if($next!==$previous){
                if($raw===null)$saved=add_option(self::OPTION,$next,'','no');
                else $saved=$wpdb->update($wpdb->options,['option_value'=>maybe_serialize($next)],['option_name'=>self::OPTION,'option_value'=>$raw])===1;
                if(!$saved)return ['state'=>'concurrent_observation_retry','coverage_complete'=>false];
                wp_cache_delete(self::OPTION,'options');
                wp_cache_delete('notoptions','options');
            }
            // A newly persisted removal also covers providers without a delete hook.
            if($previous!==null&&in_array('removed',self::diff($previous['hashes'],$hashes),true)
                &&function_exists('mad4b_render_query_invalidate')
                &&has_action('jet-engine/query-builder/after-query-update','mad4b_render_query_invalidate')!==false)
                mad4b_render_query_invalidate();
            $result=['state'=>$previous===null?'baseline_observed':'observed','definitions'=>count($hashes),
                'pending_dependencies'=>array_map(static fn($id)=>'query_id:'.$id,array_keys($next['pending'])),
                'coverage_complete'=>false,'invalidation_verified'=>false];
            // A consumer must independently acknowledge durable delivery;
            // detection does not clear the pending set.
            if($result['pending_dependencies'])do_action('mad4b/cache_lifecycle/query_definition_changes',$result['pending_dependencies']);
            return $result;
        }catch(Throwable $e){return $unknown;}
    }
}
