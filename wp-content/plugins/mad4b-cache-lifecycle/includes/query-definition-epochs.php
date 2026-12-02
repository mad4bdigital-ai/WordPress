<?php
/** Resume selective epoch transitions for already observed graph nodes. */
defined('ABSPATH')||exit;
final class MAD4B_Query_Definition_Epochs_V1 {
    public static function plan(array $rows):?array {
        $nodes=[];
        foreach($rows as $row){
            $hash=$row['page_hash']??null;$kind=$row['node_kind']??null;
            $epoch=filter_var($row['epoch']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX-1]]);
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||isset($nodes[$hash])||
                !in_array($kind,['query','fragment'],true)||$epoch===false)return null;
            $nodes[$hash]=['kind'=>$kind,'before'=>$epoch,'target'=>$epoch+1,'state'=>'pending'];
        }
        ksort($nodes,SORT_STRING);
        return ['contract'=>1,'nodes'=>$nodes,'coverage_complete'=>false];
    }

    /** Refresh positive evidence without replacing previously saved targets.
     * Expiry or removal of an edge is not proof that its cache entry expired. */
    public static function refresh_plan(array $plan,array $rows):?array {
        if(($plan['contract']??null)!==1||!is_array($plan['nodes']??null))return null;
        $fresh=self::plan($rows);
        if($fresh===null)return null;
        foreach($plan['nodes'] as $hash=>$intent){
            if(!is_string($hash)||!is_array($intent)||!in_array($intent['kind']??null,['query','fragment'],true))return null;
            if(isset($fresh['nodes'][$hash])){
                $current=$fresh['nodes'][$hash];
                if($current['kind']!==$intent['kind'])return null;
                // A recreated graph row may restart its epoch at one.
                // Never certify it from the previous incarnation's receipt.
                if($current['before']<($intent['before']??PHP_INT_MAX)){
                    $intent=$current;
                }elseif(($intent['state']??null)==='epoch_observed'&&
                    $current['before']<($intent['target']??PHP_INT_MAX)){
                    $intent['state']='pending';unset($intent['observed_epoch']);
                }
                unset($intent['edge_missing']);
            }else{
                $intent['edge_missing']=true;
            }
            $plan['nodes'][$hash]=$intent;
        }
        foreach($fresh['nodes'] as $hash=>$intent)
            if(!isset($plan['nodes'][$hash]))$plan['nodes'][$hash]=$intent;
        ksort($plan['nodes'],SORT_STRING);
        return $plan;
    }


    /** Route proof must be renewed if an internal generation target changes.
     * Missing-edge observations alone are not new generation targets. */
    public static function target_digest(array $plan):?string {
        if(($plan['contract']??null)!==1||!is_array($plan['nodes']??null))return null;
        $targets=[];
        foreach($plan['nodes'] as $hash=>$node){
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_array($node)||
                !in_array($node['kind']??null,['query','fragment'],true)||
                !is_int($node['target']??null)||$node['target']<2)return null;
            $targets[$hash]=[$node['kind'],$node['target']];
        }
        ksort($targets,SORT_STRING);
        return hash('sha256',serialize($targets));
    }

    public static function decision(array $intent,?int $current):string {
        if(!is_int($intent['before']??null)||!is_int($intent['target']??null)||
            $intent['before']<1||$intent['before']>=PHP_INT_MAX||$intent['target']!==$intent['before']+1||
            $current===null||$current<$intent['before'])return 'unresolved';
        return $current===$intent['before']?'advance':'readback';
    }
    private static function rows(int $id):?array {
        global $wpdb;
        $p=$wpdb->prefix.'mad4b_pd_pages';$e=$wpdb->prefix.'mad4b_pd_edges';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT p.page_hash,p.node_kind,p.epoch
            FROM $p p JOIN $e e ON p.page_hash=e.page_hash
            WHERE e.dep_hash=%s AND e.expires_at>UTC_TIMESTAMP() AND p.expires_at>UTC_TIMESTAMP()
            AND p.node_kind IN ('query','fragment')",hash('sha256','query_id:'.$id)),ARRAY_A);
        return is_array($rows)&&$wpdb->last_error===''?$rows:null;
    }
    private static function current(int $id,string $hash,string $kind):?int {
        global $wpdb;$p=$wpdb->prefix.'mad4b_pd_pages';$e=$wpdb->prefix.'mad4b_pd_edges';
        $v=$wpdb->get_var($wpdb->prepare("SELECT p.epoch FROM $p p JOIN $e e ON p.page_hash=e.page_hash
            WHERE p.page_hash=%s AND p.node_kind=%s AND e.dep_hash=%s
            AND e.expires_at>UTC_TIMESTAMP() AND p.expires_at>UTC_TIMESTAMP()",
            $hash,$kind,hash('sha256','query_id:'.$id)));
        $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $wpdb->last_error===''&&$n!==false?$n:null;
    }
    private static function apply_node(int $id,string $hash,array $intent):array {
        global $wpdb;
        $kind=$intent['kind']??null;
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||!in_array($kind,['query','fragment'],true))return $intent;
        $epoch=self::current($id,$hash,$kind);$decision=self::decision($intent,$epoch);
        if($decision==='unresolved')return $intent;
        if($decision==='advance'){
            $p=$wpdb->prefix.'mad4b_pd_pages';$e=$wpdb->prefix.'mad4b_pd_edges';
            $changed=$wpdb->query($wpdb->prepare("UPDATE $p p JOIN $e e ON p.page_hash=e.page_hash
                SET p.epoch=%d,p.updated_at=UTC_TIMESTAMP()
                WHERE p.page_hash=%s AND p.node_kind=%s AND p.epoch=%d AND e.dep_hash=%s
                AND p.expires_at>UTC_TIMESTAMP() AND e.expires_at>UTC_TIMESTAMP()",
                $intent['target'],$hash,$kind,$intent['before'],hash('sha256','query_id:'.$id)));
            if($changed===false)return $intent;
        }
        $readback=self::current($id,$hash,$kind);
        if($readback===null||$readback<$intent['target'])return $intent;
        $group=MAD4B_Page_Dependency_Cache::GROUP;
        wp_cache_delete('epoch-'.$hash,$group);
        wp_cache_delete('persist-throttle-'.$hash,$group);
        $found=false;$cached=wp_cache_get('epoch-'.$hash,$group,false,$found);
        if($found&&(!is_int($cached)||$cached<$intent['target']))return $intent;
        $intent['state']='epoch_observed';
        $intent['observed_epoch']=$readback;
        return $intent;
    }
    public static function status(array $plan):array {
        $nodes=$plan['nodes']??null;
        if(($plan['contract']??null)!==1||!is_array($nodes))return ['complete_observed_nodes'=>false,'coverage_complete'=>false];
        $done=count(array_filter($nodes,static fn($n)=>is_array($n)&&($n['state']??null)==='epoch_observed'&&empty($n['edge_missing'])&&
            is_int($n['observed_epoch']??null)&&is_int($n['target']??null)&&$n['observed_epoch']>=$n['target']));
        return ['complete_observed_nodes'=>$done===count($nodes),'observed'=>$done,'total'=>count($nodes),'coverage_complete'=>false];
    }
    private static function save(string $raw,array $state):bool {
        global $wpdb;$key=MAD4B_Query_Definition_Observer_V1::OPTION;
        if($wpdb->update($wpdb->options,['option_value'=>maybe_serialize($state)],['option_name'=>$key,'option_value'=>$raw])!==1)return false;
        wp_cache_delete($key,'options');
        return true;
    }
    public static function run():array {
        $unknown=['state'=>'epoch_observation_unavailable','coverage_complete'=>false];
        if(!class_exists('MAD4B_Page_Dependency_Cache',false)||!MAD4B_Page_Dependency_Cache::ready()||
            MAD4B_Cache_Lifecycle_V1::ledger_connection(false)===null)return $unknown;
        global $wpdb;
        try{
            $key=MAD4B_Query_Definition_Observer_V1::OPTION;
            $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
            if(!is_string($raw)||$wpdb->last_error!=='')return $unknown;
            $state=maybe_unserialize($raw);
            if(!is_array($state)||($state['contract']??null)!==1||!is_array($state['pending']??null))return $unknown;
            $started=microtime(true);$next=$state;$observed=0;
            foreach($state['pending'] as $id=>$row){
                if(!is_int($id)||$id<1||!is_array($row))continue;
                if(microtime(true)-$started>=2.0)break;
                $plan=$row['epoch_plan']??null;
                if(!is_array($plan)){
                    $rows=self::rows($id);if($rows===null)continue;
                    $plan=self::plan($rows);if($plan===null)continue;
                    // Persist the target before any epoch mutation.
                    $next['pending'][$id]['epoch_plan']=$plan;
                    if(!self::save($raw,$next))return ['state'=>'concurrent_epoch_plan_retry','coverage_complete'=>false];
                    return ['state'=>'epoch_plan_saved','query_id'=>$id,'nodes'=>count($plan['nodes']),'coverage_complete'=>false];
                }
                if(($plan['contract']??null)!==1||!is_array($plan['nodes']??null))continue;
                $rows=self::rows($id);if($rows===null)continue;
                $refreshed=self::refresh_plan($plan,$rows);if($refreshed===null)continue;
                if($refreshed!==$plan){
                    // Save newly discovered targets before advancing any of them.
                    $next['pending'][$id]['epoch_plan']=$refreshed;
                    if(self::target_digest($refreshed)!==self::target_digest($plan))
                        $next['pending'][$id]['route_after_epoch']=false;
                    if(!self::save($raw,$next))return ['state'=>'concurrent_epoch_plan_retry','coverage_complete'=>false];
                    return ['state'=>'epoch_plan_refreshed','query_id'=>$id,'nodes'=>count($refreshed['nodes']),'coverage_complete'=>false];
                }
                foreach($plan['nodes'] as $hash=>$intent){
                    if(microtime(true)-$started>=2.0)break;
                    if(!is_string($hash)||!is_array($intent)||($intent['state']??null)!=='pending'||!empty($intent['edge_missing']))continue;
                    $result=self::apply_node($id,$hash,$intent);
                    if($result!==$intent){$plan['nodes'][$hash]=$result;++$observed;}
                }
                $next['pending'][$id]['epoch_plan']=$plan;
            }
            if($next!==$state&&!self::save($raw,$next))return ['state'=>'concurrent_epoch_receipt_retry','coverage_complete'=>false];
            return ['state'=>'epoch_readback','observed'=>$observed,'coverage_complete'=>false];
        }catch(Throwable $e){return $unknown;}
    }
}
