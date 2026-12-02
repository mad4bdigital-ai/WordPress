<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/class-mad4b-scp-query-cache-source-resolution.php';

/** Candidate event vocabulary for the existing lifecycle; no hook registration or cache mutation. */
final class MAD4B_SCP_Cache_Event_Contract {
    private static function id($v){
        return (is_string($v)||is_int($v))&&preg_match('/^[1-9][0-9]*$/D',(string)$v)?(string)$v:null;
    }
    private static function key($v){
        return is_string($v)&&$v!==''&&strlen($v)<=255&&!preg_match('/[\x00-\x1f\x7f]/',$v)?$v:null;
    }
    public static function observe($hook,array $args,array $scope=array()){
        $kind=null;$key=null;$owner=null;$id=null;$op=null;$extra=array();
        $meta=array('added_post_meta'=>array('post_meta','add'),'updated_post_meta'=>array('post_meta','update'),'deleted_post_meta'=>array('post_meta','delete'),
                    'added_term_meta'=>array('term_meta','add'),'updated_term_meta'=>array('term_meta','update'),'deleted_term_meta'=>array('term_meta','delete'));
        if(isset($meta[$hook])){
            list($kind,$op)=$meta[$hook];$id=self::id($args[1]??null);$key=self::key($args[2]??null);$owner=self::key($scope['owner_slug']??null);
            if(!$id||!$key||!$owner)return new WP_Error('cache_event_scope_missing','Exact metadata owner required.');
        }elseif(in_array($hook,['added_option','updated_option','deleted_option'],true)){
            $kind='option';$op=['added_option'=>'add','updated_option'=>'update','deleted_option'=>'delete'][$hook];
            $key=self::key($args[0]??null);
            if(!$key)return new WP_Error('cache_event_scope_missing','Exact option name required.');
        }elseif($hook==='set_object_terms'){
            $kind='taxonomy';$op='assign';$key=self::key($args[3]??null);$id=self::id($args[0]??null);
            if(!$id||!$key)return new WP_Error('cache_event_scope_missing','Exact taxonomy assignment required.');
        }elseif(in_array($hook,array('created_term','edited_term','delete_term'),true)){
            $kind='taxonomy';$op=array('created_term'=>'create','edited_term'=>'update','delete_term'=>'delete')[$hook];
            $id=self::id($args[0]??null);$key=self::key($args[2]??null);
            if(!$id||!$key)return new WP_Error('cache_event_scope_missing','Exact term identity required.');
        }elseif(in_array($hook,array('jet-engine/relation/update/after','jet-engine/relation/delete/after','jet-engine/relation/update-all-meta/after'),true)){
            $kind='relation';$op=array('jet-engine/relation/update/after'=>'update','jet-engine/relation/delete/after'=>'delete','jet-engine/relation/update-all-meta/after'=>'meta_update')[$hook];
            $key=self::id($scope['relation_id']??null);$parent=self::id($args[0]??null);$child=self::id($args[1]??null);
            if(!$key||!$parent||!$child)return new WP_Error('cache_event_scope_missing','Exact relation and endpoints required.');
            $extra=array('parent_id'=>$parent,'child_id'=>$child);
        }elseif(is_string($hook)&&preg_match('~^jet-engine/custom-content-types/(created-item|updated-item|delete-item)/([a-z0-9_-]+)$~D',$hook,$match)){
            $kind='cct';$key=$match[2];$op=array('created-item'=>'create','updated-item'=>'update','delete-item'=>'delete')[$match[1]];
            if($op==='create')$id=self::id($args[1]??null);
            elseif($op==='delete')$id=self::id($args[0]??null);
            else $id=self::id(is_array($args[0]??null)?($args[0]['_ID']??null):null);
            if(!$id)return new WP_Error('cache_event_scope_missing','Exact CCT identity required.');
            if($op==='update'&&is_array($args[1]??null)&&$args[1]===array())$extra['possible_create_duplicate']=true;
        }else return new WP_Error('cache_event_unsupported','Unrecognized native event.');
        return array_merge(array('contract'=>'mad4b.cache-event-observation.v1','hook'=>$hook,'kind'=>$kind,'key'=>$key,'operation'=>$op,'owner_slug'=>$owner,'object_id'=>$id,'commit_verified'=>false,'authorizing'=>false),$extra);
    }
    /** Advisory native object-key dependencies, not delivery instructions.
     * Physical custom ownership must be reviewed separately; a native hook
     * or matching field selector is not proof of a committed storage route.
     */
    public static function object_cache_preview(array $event):array {
        $out=['contract'=>'mad4b.cache-object-dependency-preview.v1','state'=>'STORAGE_DEPENDENCY_REVIEW_REQUIRED',
            'object_key_candidates'=>[],'coverage_complete'=>false,'commit_verified'=>false,'authorizing'=>false,
            'mutation_performed'=>false];
        if(($event['contract']??null)!=='mad4b.cache-event-observation.v1')return $out;
        $kind=$event['kind']??null;$key=self::key($event['key']??null);
        if(!$key)return $out;
        if(in_array($kind,['post_meta','term_meta'],true)){
            $id=self::id($event['object_id']??null);
            if(!$id||!self::key($event['owner_slug']??null))return $out;
            $out['object_key_candidates'][]=['group'=>$kind,'key'=>$id,'scope'=>'native_metadata_object'];
            $out['state']='NATIVE_KEY_CANDIDATE';
        }elseif($kind==='option'){
            // Both positive and negative buckets may change on add/delete
            // or an autoload transition. No option value is needed.
            foreach(['alloptions','notoptions',$key] as $candidate){
                $out['object_key_candidates'][$candidate]=['group'=>'options','key'=>$candidate,
                    'scope'=>in_array($candidate,['alloptions','notoptions'],true)?'shared_bucket':'individual_option'];
            }
            $out['object_key_candidates']=array_values($out['object_key_candidates']);
            $out['state']='NATIVE_KEY_CANDIDATE';
        }
        return $out;
    }

    public static function preview(array $event,array $items,array $source_index){
        $selectors=array(array('kind'=>$event['kind'],'key'=>$event['key']));
        // Exact owner/field matches only; global predicates remain broad.
        if(in_array($event['kind'],array('post_meta','term_meta'),true)){
            $candidate=$event['owner_slug'].'::'.$event['key'];
            $d=array('kind'=>'repeater_source_candidate','key'=>$candidate);
            $r=MAD4B_SCP_Query_Cache_Source_Resolution::resolve($d,$source_index);
            if(($r['event_candidate']['kind']??null)===$event['kind'])$selectors[]=$d;
        }
        $all=array();$cached=array();
        foreach($selectors as $s){
            $r=MAD4B_SCP_Query_Cache_Dependencies::affected($items,$s['kind'],$s['key']);
            if(is_wp_error($r))return $r;
            foreach($r['observed_query_ids'] as $id)$all[$id]=true;
            foreach($r['configured_cached_query_ids'] as $id)$cached[$id]=true;
        }
        $all=array_map('strval',array_keys($all));$cached=array_map('strval',array_keys($cached));sort($all,SORT_STRING);sort($cached,SORT_STRING);
        return array('selectors'=>$selectors,'observed_query_ids'=>$all,'configured_cached_query_ids'=>$cached,'commit_verified'=>false,'coverage_complete'=>false,'authorizing'=>false);
    }
}
