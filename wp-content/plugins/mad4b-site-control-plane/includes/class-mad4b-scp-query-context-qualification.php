<?php
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/class-mad4b-scp-native-query-context-candidate.php';

/** Definition-based discovery only. Never evaluates macros or installs a runtime hook. */
final class MAD4B_SCP_Query_Context_Qualification {
    public static function project(array $row,$q,array $registry){
        $a=maybe_unserialize($row['args']??array());
        if(!is_array($a))return array();
        $type=$a['query_type']??null;
        if(!is_string($type))return array();
        $base=$a[$type]??array();$dyn=$a['__dynamic_'.$type]??array();
        if(!is_array($base)||!is_array($dyn))return array();
        // Semantics of known WP native selectors; not a list of company resources.
        $keys=array('terms'=>array('include'=>'positive','object_ids'=>'positive','exclude'=>'negative'),
                    'posts'=>array('post__in'=>'positive','post__not_in'=>'negative'))[$type]??array();
        $items=array();
        foreach($keys as $key=>$polarity){
            $expr=$dyn[$key]??null;
            $origin='dynamic';
            if(empty($expr)&&is_string($base[$key]??null)&&str_contains($base[$key],'%')){
                $expr=$base[$key];$origin='static_expression';
            }
            if(empty($expr))continue;
            $macro=is_string($expr)&&preg_match('/^%([a-z_-]+)(?:\||%)/D',$expr,$m)?$m[1]:null;
            $registered=$macro!==null&&in_array($macro,$registry,true);
            $blockers=array('consumer_intent_unverified','behavioral_evidence_required');
            $cache=filter_var($a['cache_query']??true,FILTER_VALIDATE_BOOLEAN);
            if($cache)$blockers[]='cache_context_review';
            if(!empty($a['api_endpoint']))$blockers[]='api_consumer_review';
            if(!$registered)$blockers[]='expression_contract_unresolved';
            if($macro==='jsf_filter_query')$blockers[]='optional_filter_semantics_review';
            if($origin!=='dynamic')$blockers[]='static_expression_review';
            $strategy=null;
            $tax=$base['taxonomy']??null;
            $runtime=is_object($q)&&(string)$q->id===(string)$row['id']&&$q->query_type===$type;
            if(!$runtime)$blockers[]='runtime_instance_unavailable';
            if($runtime&&($q->query!==$base||$q->dynamic_query!==$dyn||$q->cache_query!==$cache)){
                $runtime=false;$blockers[]='runtime_definition_drift';
            }
            if($polarity==='negative')$blockers[]='negative_selector_not_candidate';
            elseif($type!=='terms')$blockers[]='native_posts_strategy_unqualified';
            elseif(!is_array($tax)||count($tax)!==1||!is_string($tax[0]??null)||!taxonomy_exists($tax[0]))$blockers[]='taxonomy_scope_unresolved';
            elseif($key==='object_ids'&&(array_key_exists('include',$base)||!empty($dyn['include'])))$blockers[]='existing_include_intersection_review';
            elseif($runtime&&is_a($q,'Jet_Engine\\Query_Builder\\Queries\\Terms_Query')&&!$cache&&empty($a['api_endpoint'])&&$registered&&$macro!=='jsf_filter_query'&&$origin==='dynamic'&&is_string($expr)){
                $strategy=$key==='include'?'positive_include_empty_guard':'object_terms_include';
            }
            $items[]=array('query_id'=>(string)$row['id'],'query_type'=>$type,'argument'=>$key,'polarity'=>$polarity,'expression_origin'=>$origin,'macro'=>$registered?$macro:null,'macro_registered'=>$registered,'cache_enabled'=>$cache,'taxonomy'=>is_array($tax)?$tax:array(),'definition_sha256'=>hash('sha256',serialize($row)),'runtime_sha256'=>$runtime?MAD4B_SCP_Native_Query_Context_Candidate::fingerprint($q):null,'strategy_candidate'=>$strategy,'blockers'=>$blockers,'consumer_intent_verified'=>false,'write_qualified'=>false,'activation_qualified'=>false);
        }
        return $items;
    }
    public static function inventory(array $input=array()){
        if(!current_user_can('manage_options'))return new WP_Error('query_context_denied','Administrator required.');
        if(!function_exists('jet_engine')||!class_exists('Jet_Engine\\Query_Builder\\Manager',false))return new WP_Error('query_context_unavailable','Native query manager required.');
        $m=\Jet_Engine\Query_Builder\Manager::instance();
        $macros=array_keys(jet_engine()->listings->macros->get_all());sort($macros);
        $rows=$m->data->get_raw();$out=array();$ids=array();
        foreach($rows as $r){
            $id=(string)$r['id'];
            if(isset($ids[$id]))return new WP_Error('query_context_duplicate','Duplicate query identity.');
            $ids[$id]=true;
            foreach(self::project($r,$m->get_query_by_id((int)$id),$macros) as $i)$out[]=$i;
        }
        usort($out,static fn($a,$b)=>strcmp($a['query_id'].':'.$a['argument'],$b['query_id'].':'.$b['argument']));
        $sha=hash('sha256',serialize(array(home_url(),wp_get_environment_type(),defined('JET_ENGINE_VERSION')?JET_ENGINE_VERSION:null,$macros,$out)));
        if(isset($input['snapshot_sha256'])&&$input['snapshot_sha256']!==$sha)return new WP_Error('query_context_stale','Refresh query context census.');
        $offset=$input['offset']??0;$limit=$input['limit']??100;
        if(!is_int($offset)||$offset<0||!is_int($limit)||$limit<1||$limit>200||($offset>0&&!isset($input['snapshot_sha256'])))return new WP_Error('query_context_page_invalid','Snapshot required for pagination.');
        $page=array_slice($out,$offset,$limit);
        $positive=array_values(array_filter($out,static fn($r)=>$r['polarity']==='positive'));
        $strategies=array_count_values(array_filter(array_column($out,'strategy_candidate'),'is_string'));
        $reasons=array();foreach($out as $r)foreach($r['blockers'] as $b)$reasons[$b]=($reasons[$b]??0)+1;
        return array('contract'=>'mad4b.query-context-qualification.v1','native_queries'=>count($ids),'affected_queries'=>count(array_unique(array_column($out,'query_id'))),'total'=>count($out),'positive_count'=>count($positive),'negative_count'=>count($out)-count($positive),'cache_enabled_positive_count'=>count(array_filter($positive,static fn($r)=>$r['cache_enabled'])),'strategy_candidates'=>$strategies,'review_reasons'=>$reasons,'snapshot_sha256'=>$sha,'items'=>$page,'next_offset'=>$offset+count($page)<count($out)?$offset+count($page):null,'evaluation_performed'=>false,'authorizing'=>false);
    }
}
