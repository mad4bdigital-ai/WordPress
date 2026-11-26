<?php
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-query-cache-dependencies.php';
function qcd_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Query_Cache_Dependencies';
$registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
$make=static function($id,$type,$base,$dynamic=array(),$cache=true){return array('id'=>$id,'args'=>serialize(array('query_type'=>$type,$type=>$base,'__dynamic_'.$type=>$dynamic,'cache_query'=>$cache)));};
$a=$c::project($make(1,'posts',array('post_type'=>array('post'),'meta_query'=>array(array('key'=>'flag'),array('is_group'=>true,'args'=>array(array('key'=>'nested')))),'tax_query'=>array(array('taxonomy'=>'category')))),$registry);
qcd_check(count($a['dependencies'])===4,'native post type taxonomy and nested meta selectors');
$b=$c::project($make(2,'merged-query',array('queries'=>array(array('query_id'=>1))),array(),false),$registry);
$d=$c::project($make(3,'merged-query',array('queries'=>array(array('query_id'=>2),array('query_id'=>4)))),$registry);
$e=$c::project($make(4,'merged-query',array('queries'=>array(array('query_id'=>3)))),$registry);
$r=$c::affected(array($a,$b,$d,$e),'post_meta','nested');
qcd_check($r['observed_query_ids']===array('1','2','3','4'),'transitive propagation through uncached intermediate and cycle');
qcd_check($r['configured_cached_query_ids']===array('1','3','4'),'only configured cached dependents selected');
qcd_check(!$r['coverage_complete']&&!$r['authorizing'],'partial evidence not authorization');
qcd_check($c::affected(array($a,$b),'post_meta','unrelated')['observed_query_ids']===array(),'unobserved selector returns no known match not proof of no dependency');
qcd_check(is_wp_error($c::affected(array($a,$a),'post_meta','flag')),'duplicate query identity rejected');
$x=$c::project($make(5,'repeater',array('source'=>'jet_engine','jet_engine_field'=>'post::rows')),$registry);
qcd_check($x['dependencies'][0]['kind']==='repeater_source_candidate'&&in_array('owner_context_required',$x['review'],true),'repeater context remains explicit review');
$x=$c::project($make(6,'terms',array('taxonomy'=>array('category'),'meta_query'=>array(array('key'=>'%current_meta|field%'))),array('include'=>'%current_id%')),$registry);
qcd_check(in_array('unresolved_selector',$x['review'],true)&&in_array('dynamic_context_review',$x['review'],true),'dynamic selectors not inferred as literal dependencies');
$m=\Jet_Engine\Query_Builder\Manager::instance();$rows=$m->data->get_raw();$before=hash('sha256',serialize($rows));$items=array();$kinds=array();$cached_kinds=array();$review=array();$runtime_cached=0;$keys=array();$cached_items=0;
foreach($rows as $row){
    $x=$c::project($row,$registry);if(is_wp_error($x))throw new RuntimeException($x->get_error_code());
    $items[]=$x;$q=$m->get_query_by_id((int)$x['id']);if($q&&$q->cache_query)$runtime_cached++;
    if($x['cache_configured'])$cached_items++;
    foreach($x['dependencies'] as $dep){
        $k=$dep['kind'];$kinds[$k]=($kinds[$k]??0)+1;
        if($x['cache_configured'])$cached_kinds[$k]=($cached_kinds[$k]??0)+1;
        $keys[$k][$dep['key']]=true;
    }
    foreach($x['review'] as $r)$review[$r]=($review[$r]??0)+1;
}
qcd_check(count($items)===count($rows),'all native rows projected');
qcd_check(!in_array(true,array_column($items,'activation_qualified'),true),'no runtime activation qualified');
qcd_check($before===hash('sha256',serialize($m->data->get_raw())),'native definitions unchanged');
$r=$c::affected($items,'taxonomy','destinations');if(is_wp_error($r))throw new RuntimeException($r->get_error_code());
echo 'CENSUS='.wp_json_encode(array('queries'=>count($items),'configured_cached'=>$cached_items,'runtime_cached'=>$runtime_cached,'observations'=>$kinds,'cached_observations'=>$cached_kinds,'distinct_keys'=>array_map('count',$keys),'review'=>$review,'destinations_observed_dependents'=>count($r['observed_query_ids']),'destinations_configured_cached_dependents'=>count($r['configured_cached_query_ids']),'coverage_complete'=>false,'authorizing'=>false)).PHP_EOL;
