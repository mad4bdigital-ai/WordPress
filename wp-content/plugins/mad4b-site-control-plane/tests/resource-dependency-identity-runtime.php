<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-dependency-identity.php';
function di_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function di_query($id,$type,$config){return array('id'=>$id,'args'=>serialize(array('query_type'=>$type,$type=>$config)),'meta_fields'=>serialize(array()));}
function di_relation($id,$parent,$child,$ancestor=null){return array('id'=>$id,'args'=>serialize(array('parent_object'=>$parent,'child_object'=>$child,'type'=>'one_to_many','parent_rel'=>$ancestor)),'meta_fields'=>serialize(array()));}
$c='MAD4B_SCP_Resource_Dependency_Identity';
$a=array('query'=>array(di_query('1','posts',array('posts_per_page'=>5)),di_query('2','merged-query',array('queries'=>array(array('_id'=>10,'query_id'=>'1'))))),
    'relation'=>array(di_relation('3','posts::tour','posts::rate'),di_relation('4','posts::rate','posts::extra','3')));
$b=array('query'=>array(di_query('90','posts',array('posts_per_page'=>5)),di_query('91','merged-query',array('queries'=>array(array('_id'=>10,'query_id'=>'90'))))),
    'relation'=>array(di_relation('93','posts::tour','posts::rate'),di_relation('94','posts::rate','posts::extra','93')));
$x=$c::project($a);$y=$c::project($b);
di_check(!is_wp_error($x)&&!is_wp_error($y),'recursive native projections available');
di_check($x['query:2']['candidate_key']===$y['query:91']['candidate_key'],'merged member local ID remapped in candidate');
di_check($x['relation:4']['candidate_key']===$y['relation:94']['candidate_key'],'parent relation local ID remapped in candidate');
$b['query'][0]=di_query('90','posts',array('posts_per_page'=>10));$y=$c::project($b);
di_check($x['query:2']['candidate_key']!==$y['query:91']['candidate_key'],'child query change propagates');
$b['relation'][0]=di_relation('93','posts::tour','posts::hotel');$y=$c::project($b);
di_check($x['relation:4']['candidate_key']!==$y['relation:94']['candidate_key'],'parent relation change propagates');
$b=$a;$b['query'][]=di_query('5','posts',array('posts_per_page'=>5));$y=$c::project($b);
di_check($y['query:1']['state']==='ambiguous'&&$y['query:2']['dependency_review_required']&&$y['query:2']['references'][0]['state']==='dependency_candidate_review','ambiguous dependency review propagates');
$b=$a;array_shift($b['query']);$y=$c::project($b);
di_check($y['query:2']['candidate_key']===null&&$y['query:2']['references'][0]['state']==='missing','missing dependency not normalized');
$b=$a;$b['relation'][0]=di_relation('3','posts::tour','posts::rate','4');$y=$c::project($b);
di_check($y['relation:3']['candidate_key']===null&&$y['relation:4']['candidate_key']===null,'recursive relation cycle remains unresolved');
$b=$a;$b['query'][0]=di_query('1','merged-query',array('queries'=>array(array('query_id'=>'1'))));$y=$c::project($b);
di_check($y['query:1']['candidate_key']===null&&$y['query:2']['candidate_key']===null,'self cycle and consumer remain unresolved');
$b=$a;$b['query'][]=$b['query'][0];di_check(is_wp_error($c::project($b)),'duplicate local identity rejected');
$j=jet_engine();$providers=array('query'=>\Jet_Engine\Query_Builder\Manager::instance()->data,'glossary'=>$j->glossaries->data,'relation'=>$j->relations->data,'meta_box'=>$j->meta_boxes->data);
$stats=array();$sha=null;
foreach($providers as $family=>$d){
    $offset=0;$seen=array();$native=array();foreach($d->get_raw() as $r)$native[(string)$r['id']]=hash('sha256',serialize($r));
    do{
        $p=$c::inventory(array('family'=>$family,'offset'=>$offset,'limit'=>100,'snapshot_sha256'=>$sha));
        if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
        $sha=$p['snapshot_sha256'];$offset=$p['next_offset'];
        foreach($p['items'] as $r){
            if(isset($seen[$r['local_id']])||$r['definition_sha256']!==$native[$r['local_id']]||$r['reference_mapping_eligible'])throw new RuntimeException('native preimage mismatch');
            $seen[$r['local_id']]=true;
        }
    }while(null!==$offset);
    di_check(count($seen)===$p['total']&&count($native)===$p['total'],'complete native census '.$family);
    $stats[$family]=array_intersect_key($p,array_flip(array('total','states','reference_states','opaque_dynamic_count')));
}
di_check(is_wp_error($c::inventory(array('family'=>'query','snapshot_sha256'=>str_repeat('0',64)))),'stale dependency snapshot rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{di_check(is_wp_error($c::inventory(array('family'=>'query'))),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'STATS='.wp_json_encode($stats).PHP_EOL;
