<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-semantic-identity.php';
function si_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Resource_Semantic_Identity';
$rows=array(
'query'=>array('id'=>'1','labels'=>serialize(array('name'=>'Original')),'args'=>serialize(array('query_type'=>'posts','posts'=>array('post_type'=>array('tours'),'posts_per_page'=>5),'description'=>'Original')),'meta_fields'=>serialize(array())),
'glossary'=>array('id'=>'2','labels'=>serialize(array('name'=>'Original')),'args'=>serialize(array('source'=>'manual')),'meta_fields'=>serialize(array(array('value'=>'gold','label'=>'Gold'),array('value'=>'silver','label'=>'Silver')))),
'relation'=>array('id'=>'3','args'=>serialize(array('name'=>'Original','parent_object'=>'posts::tours','child_object'=>'posts::rates','type'=>'one_to_many')),'meta_fields'=>serialize(array())),
'meta_box'=>array('id'=>'4','args'=>serialize(array('name'=>'Original','object_type'=>'post','allowed_post_type'=>array('tours'))),'meta_fields'=>array(array('name'=>'price','type'=>'number','id'=>10)))
);
foreach($rows as $family=>$a){
    $b=$a;$b['id']='999';$b['labels']=serialize(array('name'=>'Renamed'));
    $args=maybe_unserialize($b['args']);if(isset($args['name']))$args['name']='Renamed';if(isset($args['description']))$args['description']='Renamed';$b['args']=serialize($args);
    $x=$c::project($family,$a);$y=$c::project($family,$b);
    si_check(is_string($x['candidate_key'])&&$x['candidate_key']===$y['candidate_key']&&$x['definition_sha256']!==$y['definition_sha256']&&!$x['reference_mapping_eligible'],'rename and owner ID invariant '.$family);
    if($family==='query')$args['posts']['posts_per_page']=10;
    if($family==='relation')$args['type']='many_to_many';
    if($family==='meta_box')$args['allowed_post_type']=array('rates');
    if($family==='glossary')$b['meta_fields']=serialize(array(array('value'=>'diamond','label'=>'Diamond')));
    $b['args']=serialize($args);
    si_check($c::project($family,$b)['candidate_key']!==$x['candidate_key'],'functional identity change detected '.$family);
}
$a=$rows['glossary'];$f=maybe_unserialize($a['meta_fields']);$f[0]['label']='Oro';$b=$a;$b['meta_fields']=serialize($f);
si_check($c::project('glossary',$a)['candidate_key']===$c::project('glossary',$b)['candidate_key'],'glossary label translation candidate');
$f[]=$f[0];$b['meta_fields']=serialize($f);
si_check($c::project('glossary',$b)['candidate_key']===null,'duplicate glossary values unresolved');
$b=$a;$b['args']=serialize(array('source'=>'file'));
si_check($c::project('glossary',$b)['candidate_key']===null,'external glossary source unresolved');
$a=$rows['meta_box'];$b=$a;$b['meta_fields'][]=$b['meta_fields'][0];
si_check($c::project('meta_box',$b)['candidate_key']===null,'duplicate field path unresolved');
$j=jet_engine();$providers=array('query'=>\Jet_Engine\Query_Builder\Manager::instance()->data,'glossary'=>$j->glossaries->data,'relation'=>$j->relations->data,'meta_box'=>$j->meta_boxes->data);
$stats=array();
foreach($providers as $family=>$d){
    $offset=0;$sha=null;$seen=array();$native=array();
    foreach($d->get_raw() as $row)$native[(string)$row['id']]=hash('sha256',serialize($row));
    do{
        $p=$c::inventory(array('family'=>$family,'offset'=>$offset,'limit'=>100,'snapshot_sha256'=>$sha));
        if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
        $offset=$p['next_offset'];$sha=$p['snapshot_sha256'];
        foreach($p['items'] as $r){
            if(isset($seen[$r['local_id']])||$r['definition_sha256']!==$native[$r['local_id']]||$r['reference_mapping_eligible'])throw new RuntimeException('invalid native evidence');
            $seen[$r['local_id']]=true;
        }
    }while(null!==$offset);
    si_check(count($seen)===$p['total']&&count($native)===$p['total']&&array_sum($p['states'])===$p['total'],'complete exact native census '.$family);
    $stats[$family]=$p['states'];
}
si_check(is_wp_error($c::inventory(array('family'=>'query','offset'=>1))),'pagination requires snapshot');
si_check(is_wp_error($c::inventory(array('family'=>'query','snapshot_sha256'=>str_repeat('0',64)))),'stale snapshot rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{si_check(is_wp_error($c::inventory(array('family'=>'query'))),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'STATS='.wp_json_encode($stats).PHP_EOL;
