<?php
/** Inspect native hash behavior on synthetic resolved arguments; no item execution or cache writes. */
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$rows=$m->data->get_raw();$before=hash('sha256',serialize($rows));
$stats=array();$ttl=array();$native=array();$groups=array();$drift=array();$configured=0;
foreach($rows as $r){
    $a=maybe_unserialize($r['args']);$t=$a['query_type']??'unknown';$q=$m->get_query_by_id((int)$r['id']);
    $cache=filter_var($a['cache_query']??true,FILTER_VALIDATE_BOOLEAN);
    if(!$cache)continue;
    $configured++;
    if(!$q||!$q->cache_query||$q->query_type!==$t){$drift[]=array('id'=>(string)$r['id'],'stored_type'=>$t,'runtime_cache'=>$q->cache_query??null);continue;}
    $stats[$t]=($stats[$t]??0)+1;
    $ttl[(string)$q->cache_expires]=($ttl[(string)$q->cache_expires]??0)+1;
    $method=new ReflectionMethod($q,'get_query_hash');
    $args_method=new ReflectionMethod($q,'get_query_hash_args');
    $key=$method->getDeclaringClass()->getName().':'.$args_method->getDeclaringClass()->getName();
    $groups[$key]=($groups[$key]??0)+1;
    if(in_array($t,array('terms','posts','users','repeater'),true)&&!isset($native[$t]))$native[$t]=$q;
}
function cache_check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$tested=array();
foreach($native as $type=>$q){
    // Only the native base implementation with no provider-specific reset.
    if((new ReflectionMethod($q,'get_query_hash'))->getDeclaringClass()->getName()!=='Jet_Engine\\Query_Builder\\Queries\\Base_Query'||(new ReflectionMethod($q,'query_was_changed'))->getDeclaringClass()->getName()!=='Jet_Engine\\Query_Builder\\Queries\\Base_Query')continue;
    $a=clone $q;$a->final_query=array('synthetic_contract_selector'=>array(101));$a->parsed_macros=array();
    $b=clone $a;$b->id='synthetic_other_definition';$b->query_id='synthetic_other_custom_id';
    $h=$a->get_query_hash();
    cache_check($h===$b->get_query_hash(),$type.' same resolved args share key across query identities');
    $b->final_query=array('synthetic_contract_selector'=>array(102));
    cache_check($h!==$b->get_query_hash(),$type.' different resolved args separate key');
    $b=clone $a;$b->cache_expires=$a->cache_expires+1;
    cache_check($h!==$b->get_query_hash(),$type.' TTL separates key');
    cache_check($h!==$a->get_query_hash('count'),$type.' result kind separates key');
    $tested[]=$type;
}
cache_check(array_sum($stats)===array_sum($ttl),'all cached definitions accounted');
cache_check($before===hash('sha256',serialize($m->data->get_raw())),'stored definitions unchanged');
echo 'CACHE_CONTRACT='.wp_json_encode(array('queries'=>count($rows),'configured_cache_enabled'=>$configured,'runtime_cache_enabled'=>array_sum($stats),'configuration_drift'=>$drift,'types'=>$stats,'ttl'=>$ttl,'native_hash_contracts'=>$groups,'synthetic_hash_types'=>$tested,'external_cache'=>wp_using_ext_object_cache(),'query_execution_performed'=>false,'cache_result_access_performed'=>false,'cross_language_result_verified'=>false,'authorizing'=>false)).PHP_EOL;
