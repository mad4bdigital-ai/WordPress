<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/class-mad4b-scp-query-cache-dependencies.php';

/** Exact native definition matching, independent of record values or event dispatch. */
final class MAD4B_SCP_Query_Cache_Source_Resolution {
    public static function index(array $providers,array $relations){
        $idx=array('owners'=>array(),'relations'=>array());
        foreach($providers as $family=>$rows)foreach($rows as $row){
            $slug=$row['slug']??null;
            if(!is_string($slug)||$slug==='')continue;
            $fields=maybe_unserialize($row['meta_fields']??null);
            // A readable identity with an unreadable definition must remain
            // in the owner index: dropping it can create a false unique match.
            $id=$row['id']??null;
            $id=(is_int($id)||is_string($id))&&preg_match('/^[1-9][0-9]*$/D',(string)$id)?(string)$id:null;
            $idx['owners'][$slug][]=array('family'=>$family,'id'=>$id,'fields'=>is_array($fields)?$fields:null,'sha256'=>hash('sha256',serialize($row)));
        }
        foreach($relations as $row){
            $a=maybe_unserialize($row['args']??array());
            $idx['relations'][(string)$row['id']][]=array('parent'=>$a['parent_object']??null,'child'=>$a['child_object']??null,'sha256'=>hash('sha256',serialize($row)));
        }
        return $idx;
    }
    public static function resolve(array $dep,array $index){
        $kind=$dep['kind'];$key=$dep['key'];
        $result=array('state'=>'unresolved','event_candidate'=>null,'activation_qualified'=>false);
        if($kind==='relation'){
            $matches=$index['relations'][$key]??array();
            if(count($matches)!==1){$result['state']=$matches?'ambiguous_relation':'missing_relation';return $result;}
            $r=$matches[0];
            if(!is_string($r['parent'])||!is_string($r['child'])||!str_contains($r['parent'],'::')||!str_contains($r['child'],'::')){$result['state']='relation_endpoints_unresolved';return $result;}
            return array_replace($result,array('state'=>'relation_definition_matched','definition'=>$r,'event_candidate'=>array('kind'=>'relation','key'=>$key)));
        }
        if($kind!=='repeater_source_candidate')return array_replace($result,array('state'=>'unsupported_source_kind'));
        $parts=explode('::',$key);
        if(count($parts)!==2||in_array('',$parts,true))return array_replace($result,array('state'=>'owner_selector_review'));
        list($slug,$field)=$parts;
        $owners=$index['owners'][$slug]??array();
        if(count($owners)!==1)return array_replace($result,array('state'=>$owners?'ambiguous_owner':'missing_owner'));
        $owner=$owners[0];
        if(!is_string($owner['id']??null)||!preg_match('/^[1-9][0-9]*$/D',$owner['id']))
            return array_replace($result,array('state'=>'owner_identity_unresolved'));
        if(!is_array($owner['fields']??null))
            return array_replace($result,array('state'=>'owner_definition_unobserved'));
        $matches=array_values(array_filter($owner['fields'],static fn($f)=>is_array($f)&&($f['name']??null)===$field));
        if(count($matches)!==1)return array_replace($result,array('state'=>$matches?'ambiguous_field':'missing_field'));
        if(($matches[0]['type']??null)!=='repeater'||($matches[0]['object_type']??'field')!=='field')return array_replace($result,array('state'=>'field_type_mismatch'));
        $event=array('post_type'=>'post_meta','taxonomy'=>'term_meta')[$owner['family']]??null;
        return array_replace($result,array('state'=>$event?'repeater_definition_matched':'owner_event_review','owner_family'=>$owner['family'],'owner_id'=>$owner['id'],'owner_slug'=>$slug,'field'=>$field,'definition_sha256'=>$owner['sha256'],'field_sha256'=>hash('sha256',serialize($matches[0])),'event_candidate'=>$event?array('kind'=>$event,'key'=>$field,'owner_slug'=>$slug,'owner_context_required'=>true):null));
    }
}
