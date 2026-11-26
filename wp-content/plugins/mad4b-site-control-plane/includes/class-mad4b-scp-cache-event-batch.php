<?php
if(!defined('ABSPATH'))exit;

/** Coalesce observed identities within one explicit transaction boundary.
 * No database, cache, or hook operations. A caller's outcome is not an authority receipt.
 */
final class MAD4B_SCP_Cache_Event_Batch {
    public static function identity(array $event){
        if(($event['contract']??null)!=='mad4b.cache-event-observation.v1')return new WP_Error('cache_batch_invalid_event','Normalized observation required.');
        $kind=$event['kind']??null;$key=$event['key']??null;
        if(!is_string($kind)||!is_string($key)||$key==='')return new WP_Error('cache_batch_invalid_identity','Exact resource identity required.');
        $parts=array($kind,$key,$event['owner_slug']??null,$event['object_id']??null,$event['parent_id']??null,$event['child_id']??null);
        return hash('sha256',serialize($parts));
    }
    public static function review(array $events,array $before,array $after,$outcome){
        if(!in_array($outcome,array('commit','rollback','unknown'),true))return new WP_Error('cache_batch_invalid_outcome','Explicit boundary outcome required.');
        $groups=array();
        foreach($events as $event){
            if(!is_array($event))return new WP_Error('cache_batch_invalid_event','Normalized observation required.');
            $id=self::identity($event);if(is_wp_error($id))return $id;
            if(!isset($groups[$id]))$groups[$id]=array('identity'=>$id,'observation_count'=>0,'operations'=>array());
            $groups[$id]['observation_count']++;
            $op=$event['operation']??null;
            if(!is_string($op)||$op==='')return new WP_Error('cache_batch_invalid_operation','Operation required.');
            $groups[$id]['operations'][$op]=true;
        }
        $changed=array();$states=array();
        foreach($groups as $id=>&$group){
            $group['operations']=array_keys($group['operations']);
            $a=$before[$id]??null;$b=$after[$id]??null;
            $valid=is_string($a)&&is_string($b)&&preg_match('/^[a-f0-9]{64}$/D',$a)&&preg_match('/^[a-f0-9]{64}$/D',$b);
            $state=$outcome==='unknown'?'outcome_unknown':(!$valid?'readback_missing':($outcome==='rollback'?($a===$b?'rolled_back':'rollback_mismatch'):($a===$b?'unchanged':'changed_candidate')));
            $group['state']=$state;$states[$state]=($states[$state]??0)+1;
            if($state==='changed_candidate')$changed[]=$id;
        }unset($group);
        return array('groups'=>array_values($groups),'states'=>$states,'changed_candidates'=>$changed,'outcome_observed'=>$outcome,'commit_verified'=>false,'authorizing'=>false);
    }
}
