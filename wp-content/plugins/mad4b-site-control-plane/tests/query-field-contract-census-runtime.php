<?php
/** Observe query-option field contracts without executing the referenced queries. */
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
$j=jet_engine();$m=\Jet_Engine\Query_Builder\Manager::instance();
$providers=array('post_type'=>$j->cpt->data,'taxonomy'=>$j->taxonomies->data,'meta_box'=>$j->meta_boxes->data,'options_page'=>$j->options_pages->data,'relation'=>$j->relations->data);
if(class_exists('Jet_Engine\\Modules\\Custom_Content_Types\\Module',false))$providers['content_type']=\Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->data;
$raw=array();foreach($providers as $family=>$provider)$raw[$family]=$provider->get_raw();
$queries=$m->data->get_raw();$before=hash('sha256',serialize(array($raw,$queries)));
// Keep local IDs exact. A malformed reference must never alias another query.
$query_id=static function($value){
    if(!is_int($value)&&!is_string($value))return null;
    $id=(string)$value;
    return preg_match('/^[1-9][0-9]*$/D',$id)&& (string)(int)$id===$id ? $id:null;
};
$by=array();foreach($queries as $r){
    if(!is_array($r)||null===($id=$query_id($r['id']??null)))throw new RuntimeException('Invalid query identity');
    if(isset($by[$id]))throw new RuntimeException('Duplicate query');$by[$id]=$r;
}
$items=array();$families=array();$types=array();$states=array();$macros=array();$projections=array();
$walk=static function(array $fields,$path,$family,$row,$ancestor_ambiguous=false)use(&$walk,&$items,&$families,&$types,&$states,&$macros,&$projections,$by,$query_id){
    $names=array_count_values(array_filter(array_column($fields,'name'),'is_string'));
    foreach($fields as $i=>$f){
        if(!is_array($f))continue;
        $name=is_string($f['name']??null)?$f['name']:'';$p=array_merge($path,array($name));
        if(($f['options_source']??null)==='query'){
            $id=$query_id($f['query_id']??null);$q=$id!==null?($by[$id]??null):null;$a=$q?maybe_unserialize($q['args']??null):array();
            $args_valid=is_array($a);if(!$args_valid)$a=array();
            $type=$f['type']??'unknown';$qt=$a['query_type']??null;$depth=count($p)-1;
            // Conditions of the installed native shared field editor, not proof of frontend execution.
            $eligible=in_array($type,array('checkbox','select','radio'),true)&&($depth>0||($f['object_type']??null)==='field');
            $value=($f['query_value_field']??'')?:'ID';$label=($f['query_label_field']??'')?:'post_title';
            $ambiguous=$ancestor_ambiguous||($names[$name]??0)>1||in_array('', $p, true);
            $state=!$eligible?'stored_source_not_editor_eligible':($ambiguous?'field_identity_ambiguous':($id===null?'query_reference_invalid':(!$q?'query_reference_unresolved':(!$args_valid||!is_string($qt)||$qt===''?'query_contract_incomplete':'native_editor_option_candidate'))));
            $dynamic=is_string($qt)&&$qt!==''?($a['__dynamic_'.$qt]??array()):array();if(!is_array($dynamic))$dynamic=array();
            $binding=array();
            foreach($dynamic as $k=>$expr)if(is_string($expr)&&preg_match('/^%([a-z_-]+)(?:\||%)/D',$expr,$match)){$binding[$k]=$match[1];$macros[$match[1]]=($macros[$match[1]]??0)+1;}
            $identity=array('family'=>$family,'resource_id'=>(string)$row['id'],'path'=>$p,'index'=>$i);
            $items[]=array('identity'=>$identity,'field_type'=>$type,'query_id'=>$id,'query_type'=>$qt,'state'=>$state,'depth'=>$depth,'ambiguous_sibling_name'=>$ambiguous,'projection'=>array('value'=>$value,'label'=>$label),'dynamic_macro_names'=>$binding,'cache_enabled'=>$q?filter_var($a['cache_query']??true,FILTER_VALIDATE_BOOLEAN):null,'field_sha256'=>hash('sha256',serialize($f)),'definition_sha256'=>hash('sha256',serialize($row)),'query_sha256'=>$q?hash('sha256',serialize($q)):null,'runtime_verified'=>false);
            $families[$family]=($families[$family]??0)+1;$types[$type]=($types[$type]??0)+1;$states[$state]=($states[$state]??0)+1;
            $k=(is_string($qt)?$qt:'missing').':'.(is_string($value)?$value:'invalid').':'.(is_string($label)?$label:'invalid');$projections[$k]=($projections[$k]??0)+1;
        }
        if(is_array($f['repeater-fields']??null))$walk($f['repeater-fields'],$p,$family,$row,$ancestor_ambiguous||($names[$name]??0)>1||$name==='');
    }
};
foreach($raw as $family=>$rows)foreach($rows as $r){
    $f=maybe_unserialize($r['meta_fields']??array());
    if(!is_array($f))throw new RuntimeException('Unexpected field definition shape');
    $walk($f,array(),$family,$r);
}
$after=array();foreach($providers as $family=>$provider)$after[$family]=$provider->get_raw();
if($before!==hash('sha256',serialize(array($after,$m->data->get_raw()))))throw new RuntimeException('Definition drift');
$summary=array('resources'=>array_map('count',$raw),'total'=>count($items),'families'=>$families,'field_types'=>$types,'states'=>$states,'nested'=>count(array_filter($items,static fn($r)=>$r['depth']>0)),'distinct_queries'=>count(array_unique(array_column($items,'query_id'))),'cache_enabled'=>count(array_filter($items,static fn($r)=>$r['cache_enabled']===true)),'macro_observations'=>$macros,'projections'=>$projections,'ambiguous_siblings'=>count(array_filter($items,static fn($r)=>$r['ambiguous_sibling_name'])),'snapshot_sha256'=>hash('sha256',serialize($items)),'definitions_unchanged'=>true,'query_execution_performed'=>false,'authorizing'=>false);
$eligible=array_values(array_filter($items,static fn($r)=>$r['state']==='native_editor_option_candidate'));
$missing=array_values(array_filter($items,static fn($r)=>$r['query_sha256']===null));
$summary['editor_candidate_distinct_queries']=count(array_unique(array_column($eligible,'query_id')));
$summary['missing_query_reference_count']=count($missing);
$summary['unresolved_editor_references']=array_map(static fn($r)=>array('identity'=>$r['identity'],'query_id'=>$r['query_id']),array_values(array_filter($missing,static fn($r)=>$r['state']==='query_reference_unresolved')));
$summary['editor_reference_review']=array_map(static fn($r)=>array('identity'=>$r['identity'],'query_id'=>$r['query_id'],'state'=>$r['state'],'field_sha256'=>$r['field_sha256'],'definition_sha256'=>$r['definition_sha256'],'query_sha256'=>$r['query_sha256']),array_values(array_filter($items,static fn($r)=>in_array($r['state'],array('field_identity_ambiguous','query_reference_invalid','query_reference_unresolved','query_contract_incomplete'),true))));
$summary['editor_candidate_cache_count']=count(array_filter($eligible,static fn($r)=>$r['cache_enabled']===true));
$summary['editor_candidate_nested_count']=count(array_filter($eligible,static fn($r)=>$r['depth']>0));
$checks=array(
    'all_observations_classified'=>array_sum($states)===count($items),
    'all_families_accounted'=>array_sum($families)===count($items),
    'all_projections_accounted'=>array_sum($projections)===count($items),
    'exact_definition_integrity'=>$summary['definitions_unchanged'],
    'no_runtime_qualification'=>!in_array(true,array_column($items,'runtime_verified'),true),
    'no_missing_query_in_editor_candidates'=>!array_filter($eligible,static fn($r)=>$r['query_sha256']===null),
    'nested_count_consistent'=>$summary['nested']<=count($items)
);
foreach($checks as $name=>$ok){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
echo 'CENSUS='.wp_json_encode($summary).PHP_EOL;
