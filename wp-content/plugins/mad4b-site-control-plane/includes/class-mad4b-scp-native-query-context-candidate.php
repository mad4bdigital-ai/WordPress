<?php
if(!defined('ABSPATH'))exit;
/** Explicit, definition-bound candidate. No hook registration or persistent policy here. */
final class MAD4B_SCP_Native_Query_Context_Candidate {
    public static function fingerprint($q){
        return hash('sha256',serialize(array($q->id,$q->query_type,$q->query,$q->dynamic_query,$q->cache_query)));
    }
    public static function positive_ids($value){
        if(!is_array($value))$value=array($value);
        if(!array_is_list($value))return array();
        $ids=array();
        foreach($value as $v){
            if((!is_string($v)&&!is_int($v))||!preg_match('/^[1-9][0-9]*$/D',(string)$v)||(string)(int)$v!==(string)$v)return array();
            $ids[]=(int)$v;
        }
        return array_values(array_unique($ids));
    }
    public static function apply($q,array $contracts){
        $c=$contracts[(string)($q->id??'')]??null;
        if(!is_array($c)||!is_object($q)||!is_a($q,'Jet_Engine\\Query_Builder\\Queries\\Terms_Query')||$q->cache_query||!is_array($q->final_query)||!hash_equals($c['sha256'],self::fingerprint($q)))return false;
        $arg=$c['argument']??null;
        if(!in_array($arg,array('include','object_ids'),true)||!is_string($q->dynamic_query[$arg]??null)||''===$q->dynamic_query[$arg])return false;
        $tax=$q->final_query['taxonomy']??null;
        if($tax!==array($c['taxonomy'])||!taxonomy_exists($c['taxonomy']))return false;
        $ids=self::positive_ids($q->final_query[$arg]??null);
        if('include'===$arg){
            // Explicit positive selector: empty/malformed must not become unrestricted.
            if(!$ids)$q->final_query['include']=array('not-found');
            return true;
        }
        if(($c['strategy']??null)!=='object_terms_include'||array_key_exists('include',$q->final_query))return false;
        // Convert the resolved object selector via WP's native relationship reader.
        // Keep all other constraints and native term query behavior unchanged.
        $terms=array();
        if($ids){
            $r=wp_get_object_terms($ids,$c['taxonomy'],array('fields'=>'ids'));
            if(!is_wp_error($r))$terms=self::positive_ids($r);
        }
        unset($q->final_query['object_ids']);
        $q->final_query['include']=$terms?:array('not-found');
        return true;
    }
}
