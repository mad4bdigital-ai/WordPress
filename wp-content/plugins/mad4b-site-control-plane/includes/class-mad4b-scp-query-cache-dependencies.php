<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/class-mad4b-scp-dynamic-expression-intelligence.php';

/** Read-only dependency observations. Partial coverage never authorizes cache changes. */
final class MAD4B_SCP_Query_Cache_Dependencies {
    public static function project(array $row,array $registry){
        $a=maybe_unserialize($row['args']??array());
        $type=$a['query_type']??'';
        $base=$a[$type]??array();$dyn=$a['__dynamic_'.$type]??array();
        $deps=array();$review=array();
        $add=static function($kind,$key,$path)use(&$deps,&$review){
            if(!is_string($key)||$key===''||str_contains($key,'%')||str_contains($key,'[')){
                $review['unresolved_selector']=true;return;
            }
            $deps[]=array('kind'=>$kind,'key'=>$key,'path'=>$path);
        };
        $clauses=static function($rows,$kind,$field,$path)use(&$clauses,$add,&$review){
            if(!is_array($rows)){$review['unresolved_clause_shape']=true;return;}
            foreach($rows as $i=>$r){
                if(!is_array($r)){$review['unresolved_clause_shape']=true;continue;}
                $p=$path.'.'.$i;
                if(!empty($r['is_group'])&&isset($r['args']))$clauses($r['args'],$kind,$field,$p.'.args');
                else $add($kind,$r[$field]??null,$p.'.'.$field);
            }
        };
        if(!is_array($base)||!is_array($dyn))return new WP_Error('cache_dependency_shape','Unexpected native definition.');
        if($type==='posts'){
            foreach((array)($base['post_type']??array()) as $i=>$v)$add('post_type',$v,'post_type.'.$i);
            if(empty($base['post_type']))$review['implicit_post_type_scope']=true;
            $clauses($base['tax_query']??array(),'taxonomy','taxonomy','tax_query');
            $clauses($base['meta_query']??array(),'post_meta','key','meta_query');
            if(!empty($base['meta_key']))$add('post_meta',$base['meta_key'],'meta_key');
            foreach((array)($base['orderby']??[]) as $i=>$order){
                if(!is_array($order)){$review['orderby_shape_review']=true;continue;}
                if(in_array($order['orderby']??null,['meta_value','meta_value_num'],true))
                    $add('post_meta',$order['meta_key']??null,'orderby.'.$i.'.meta_key');
            }
        }elseif($type==='terms'){
            foreach((array)($base['taxonomy']??array()) as $i=>$v)$add('taxonomy',$v,'taxonomy.'.$i);
            if(empty($base['taxonomy']))$review['implicit_taxonomy_scope']=true;
            $clauses($base['meta_query']??array(),'term_meta','key','meta_query');
            if(!empty($base['meta_key']))$add('term_meta',$base['meta_key'],'meta_key');
        }elseif($type==='sql'){
            // The native simple SQL builder prefixes each selected table.
            // Advanced SQL (including a separate count query) is opaque.
            if(!empty($base['advanced_mode'])||!empty($dyn['advanced_mode'])){
                $review['advanced_sql_dependency_review']=true;
            }else{
                $table=static function($name,$path)use($add,&$review){
                    if(is_string($name)&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name))$add('sql_table_candidate',$name,$path);
                    else $review['sql_table_unresolved']=true;
                };
                if(empty($dyn['table']))$table($base['table']??null,'table');
                else $review['sql_table_unresolved']=true;
                if(!empty($base['use_join'])||!empty($dyn['use_join'])){
                    if(!empty($dyn['join_tables'])||!empty($dyn['use_join'])||!is_array($base['join_tables']??null))$review['sql_join_context_review']=true;
                    else foreach($base['join_tables'] as $i=>$join)$table(is_array($join)?($join['table']??null):null,'join_tables.'.$i.'.table');
                }
            }
            $review['sql_physical_table_binding_review']=true;
        }elseif($type==='custom-content-type'){
            $slug=$base['content_type']??null;
            if(empty($dyn['content_type'])&&is_string($slug)&&preg_match('/^[a-z0-9_-]{1,80}$/D',$slug))$add('cct',$slug,'content_type');
            else $review['cct_source_unresolved']=true;
            $review['cct_native_storage_review']=true;
        }elseif($type==='repeater'){
            $source=$base['source']??null;
            if(!empty($dyn['source']))$review['repeater_source_unresolved']=true;
            elseif($source==='custom'){
                if(empty($dyn['custom_field']))$add('owner_meta_candidate',$base['custom_field']??null,'custom_field');
                else $review['repeater_source_unresolved']=true;
            }elseif($source==='jet_engine'){
                $selector=$base['jet_engine_field']??null;
                $parts=is_string($selector)?explode('::',$selector):[];
                if(empty($dyn['jet_engine_field'])&&in_array(count($parts),[2,3],true)&&!in_array('',$parts,true))
                    $add('repeater_source_candidate',$selector,'jet_engine_field');
                else $review['repeater_source_unresolved']=true;
            }elseif($source==='custom_content_type_field'){
                $selector=$base['custom_content_type_field']??null;
                $parts=is_string($selector)?explode('__',$selector):[];
                if(empty($dyn['source'])&&empty($dyn['custom_content_type_field'])&&count($parts)===2&&preg_match('/^[a-z0-9_-]{1,80}$/D',$parts[0])&&preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$parts[1])){
                    $add('cct',$parts[0],'custom_content_type_field');
                    $add('cct_repeater_source_candidate',$selector,'custom_content_type_field');
                }else $review['cct_source_unresolved']=true;
                $review['cct_native_storage_review']=true;
            }elseif($source==='jet_engine_option'){
                $selector=$base['jet_engine_option_field']??null;
                $parts=is_string($selector)?explode('::',$selector):[];
                if(empty($dyn['jet_engine_option_field'])&&count($parts)===2&&!in_array('',$parts,true))
                    $add('option_source_candidate',$selector,'jet_engine_option_field');
                else $review['repeater_source_unresolved']=true;
            }else $review['repeater_source_unresolved']=true;
            $review['owner_context_required']=true;
        }elseif($type==='merged-query'){
            foreach((array)($base['queries']??array()) as $i=>$member){
                $id=$member['query_id']??null;
                if((is_string($id)||is_int($id))&&preg_match('/^[1-9][0-9]*$/D',(string)$id))$add('query',(string)$id,'queries.'.$i.'.query_id');
                else $review['merged_member_unresolved']=true;
            }
        }else $review['provider_specific_dependency_review']=true;
        $scan=MAD4B_SCP_Dynamic_Expression_Intelligence::scan(array('base'=>$base,'dynamic'=>$dyn),$registry);
        foreach($scan['references'] as $ref)$add($ref['family'],$ref['local_id'],implode('.',$ref['path']));
        if($scan['opaque_count']||$scan['percent_placeholders']||$scan['unresolved_reference_count'])$review['opaque_expression']=true;
        if(array_filter($dyn))$review['dynamic_context_review']=true;
        if(!empty($a['api_endpoint']))$review['api_context_review']=true;
        return array('id'=>(string)$row['id'],'type'=>$type,'definition_sha256'=>hash('sha256',serialize($row)),'cache_configured'=>filter_var($a['cache_query']??true,FILTER_VALIDATE_BOOLEAN),'dependencies'=>$deps,'review'=>array_keys($review),'coverage_complete'=>false,'activation_qualified'=>false);
    }
    public static function affected(array $items,$kind,$key){
        $found=array();$reverse=array();$by=array();
        foreach($items as $i){
            $id=$i['id'];if(isset($by[$id]))return new WP_Error('cache_dependency_duplicate','Duplicate query ID.');
            $by[$id]=$i;
            foreach($i['dependencies'] as $d){
                if($d['kind']==='query')$reverse[$d['key']][]=$id;
                if($d['kind']===$kind&&$d['key']===$key)$found[$id]=true;
            }
        }
        if($kind==='query'&&isset($by[$key]))$found[$key]=true;
        $queue=array_keys($found);
        for($n=0;$n<count($queue);$n++)foreach($reverse[$queue[$n]]??array() as $id)if(!isset($found[$id])){$found[$id]=true;$queue[]=$id;}
        $ids=array_map('strval',array_keys($found));sort($ids,SORT_STRING);
        $cached=array_values(array_filter($ids,static fn($id)=>$by[$id]['cache_configured']));
        return array('observed_query_ids'=>$ids,'configured_cached_query_ids'=>$cached,'coverage_complete'=>false,'authorizing'=>false);
    }
}
