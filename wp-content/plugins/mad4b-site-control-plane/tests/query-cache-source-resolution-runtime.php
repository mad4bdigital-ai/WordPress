<?php
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-query-cache-source-resolution.php';
function qcsr_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Query_Cache_Source_Resolution';
$fixture=array('id'=>'1','slug'=>'fixture','meta_fields'=>serialize(array(array('name'=>'rows','type'=>'repeater'),array('name'=>'plain','type'=>'text'))));
$rel=array('id'=>'2','args'=>serialize(array('parent_object'=>'posts::fixture','child_object'=>'posts::post')));
$idx=$c::index(array('post_type'=>array($fixture)),array($rel));
$rep=static fn($key)=>array('kind'=>'repeater_source_candidate','key'=>$key);
qcsr_check($c::resolve($rep('fixture::rows'),$idx)['event_candidate']['kind']==='post_meta','exact owner and repeater field match');
qcsr_check($c::resolve($rep('fixture::plain'),$idx)['state']==='field_type_mismatch','field type mismatch');
qcsr_check($c::resolve($rep('fixture::missing'),$idx)['state']==='missing_field','missing field');
qcsr_check($c::resolve($rep('missing::rows'),$idx)['state']==='missing_owner','missing owner');
qcsr_check($c::resolve($rep('fixture::rows::user'),$idx)['state']==='owner_selector_review','user selector requires separate owner resolution');
$duplicate=$c::index(array('post_type'=>array($fixture),'taxonomy'=>array($fixture)),array($rel));
qcsr_check($c::resolve($rep('fixture::rows'),$duplicate)['state']==='ambiguous_owner','ambiguous owner rejected');
qcsr_check($c::resolve(array('kind'=>'relation','key'=>'2'),$idx)['state']==='relation_definition_matched','relation definition matched');
qcsr_check($c::resolve(array('kind'=>'relation','key'=>'3'),$idx)['state']==='missing_relation','missing relation distinguished');
$j=jet_engine();$m=\Jet_Engine\Query_Builder\Manager::instance();
$providers=array('post_type'=>$j->cpt->data->get_raw(),'taxonomy'=>$j->taxonomies->data->get_raw());
$relations=$j->relations->data->get_raw();$rows=$m->data->get_raw();
$before=hash('sha256',serialize(array($providers,$relations,$rows)));
$index=$c::index($providers,$relations);$registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
$states=array();$cached=array();$distinct=array();$missing=array();$event_queries=array();
foreach($rows as $row){
    $p=MAD4B_SCP_Query_Cache_Dependencies::project($row,$registry);
    if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
    foreach($p['dependencies'] as $d){
        if(!in_array($d['kind'],array('relation','repeater_source_candidate'),true))continue;
        $r=$c::resolve($d,$index);$state=$d['kind'].':'.$r['state'];
        $states[$state]=($states[$state]??0)+1;$distinct[$state][$d['key']]=true;
        if($p['cache_configured'])$cached[$state]=($cached[$state]??0)+1;
        if($r['event_candidate'])$event_queries[$p['id']]=true;
        else $missing[$state][$d['key']]=true;
        if($r['activation_qualified'])throw new RuntimeException('Unexpected qualification');
    }
}
qcsr_check(array_sum($states)>0,'native source observations resolved');
qcsr_check($before===hash('sha256',serialize(array(array('post_type'=>$j->cpt->data->get_raw(),'taxonomy'=>$j->taxonomies->data->get_raw()),$j->relations->data->get_raw(),$m->data->get_raw()))),'native definition preimages unchanged');
echo 'SOURCE_RESOLUTION='.wp_json_encode(array('queries'=>count($rows),'states'=>$states,'cached_observations'=>$cached,'distinct_sources'=>array_map('count',$distinct),'unresolved_selectors'=>array_map('array_keys',$missing),'event_candidate_queries'=>count($event_queries),'authorizing'=>false)).PHP_EOL;
