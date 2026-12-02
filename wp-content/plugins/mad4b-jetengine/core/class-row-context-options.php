<?php
defined('ABSPATH') || exit;
/**
 * Local, read-only row-context resolver. The trusted caller supplies the
 * server-owned relationship contract; the row supplies only a selected ID.
 * No global post, fixed relation ID, REST registration, or persistence.
 */
final class MAD4B_JetEngine_Row_Context_Options_V1 {
    private static function id($v): int {
        if (!is_int($v) && !(is_string($v) && preg_match('/^[1-9][0-9]*$/D',$v))) return 0;
        $n=(int)$v; return $n>0 && (string)$n===(string)$v ? $n : 0;
    }
    private static function relation(string $parent,string $child) {
        if (!function_exists('jet_engine')) return new WP_Error('row_context_provider_missing');
        $manager=jet_engine()->relations??null;
        if (!is_object($manager)||!is_callable([$manager,'get_active_relations'])) return new WP_Error('row_context_provider_missing');
        $all=$manager->get_active_relations();
        if (!is_array($all)) return new WP_Error('row_context_relation_registry_invalid');
        $matches=[];
        foreach($all as $id=>$r){
            if (!is_object($r)||!is_callable([$r,'get_args'])||!is_callable([$r,'get_children'])) continue;
            if($r->get_args('parent_object')==='posts::'.$parent && $r->get_args('child_object')==='posts::'.$child) $matches[$id]=$r;
        }
        if(count($matches)!==1) return new WP_Error(count($matches)?'row_context_relation_ambiguous':'row_context_relation_missing');
        return reset($matches);
    }
    private static function children($relation,int $parent) {
        $rows=$relation->get_children($parent,'ids');
        if(!is_array($rows))return new WP_Error('row_context_relation_result_invalid');
        $ids=[];
        foreach($rows as $v){$id=self::id($v);if(!$id)return new WP_Error('row_context_relation_id_invalid');$ids[$id]=$id;}
        return array_values($ids);
    }
    /**
     * Resolve owner -> selected parent -> candidate children. Context and
     * expected types are explicit; callers must not take the contract from HTTP.
     */
    public static function related_post_choices($ownerId,array $row,array $contract) {
        $owner=self::id($ownerId);
        foreach(['owner_type','parent_type','child_type','selector'] as $key)
            if(!is_string($contract[$key]??null)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$contract[$key]))return new WP_Error('row_context_contract_invalid');
        $selected=self::id($row[$contract['selector']]??null);
        if(!$owner||get_post_type($owner)!==$contract['owner_type']||!current_user_can('edit_post',$owner))return new WP_Error('row_context_owner_denied');
        if(!$selected)return ['state'=>'SELECT_PARENT_FIRST','options'=>[]];
        if(get_post_type($selected)!==$contract['parent_type']||!current_user_can('read_post',$selected))return new WP_Error('row_context_parent_denied');
        $ownerRel=self::relation($contract['owner_type'],$contract['parent_type']);
        if(is_wp_error($ownerRel))return $ownerRel;
        $parents=self::children($ownerRel,$owner);
        if(is_wp_error($parents))return $parents;
        if(!in_array($selected,$parents,true))return new WP_Error('row_context_parent_not_related');
        $rel=self::relation($contract['parent_type'],$contract['child_type']);
        if(is_wp_error($rel))return $rel;
        $children=self::children($rel,$selected);
        if(is_wp_error($children))return $children;
        $options=[];
        foreach($children as $id){
            if(get_post_type($id)!==$contract['child_type']||get_post_status($id)!=='publish'||!current_user_can('read_post',$id))continue;
            $options[]=['key'=>(string)$id,'value'=>get_the_title($id),'is_checked'=>false];
        }
        return ['state'=>'RESOLVED','options'=>$options];
    }
}
