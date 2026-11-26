<?php
/** Read-only aggregate evidence for unresolved native repeater sources. */
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-query-cache-source-resolution.php';
global $wpdb;
$j=jet_engine();$m=\Jet_Engine\Query_Builder\Manager::instance();
$providers=array('post_type'=>$j->cpt->data->get_raw(),'taxonomy'=>$j->taxonomies->data->get_raw());
$relations=$j->relations->data->get_raw();$rows=$m->data->get_raw();
$before=hash('sha256',serialize(array($providers,$relations,$rows)));
$c='MAD4B_SCP_Query_Cache_Source_Resolution';
$idx=$c::index($providers,$relations);
$reg=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
$items=array();$missing=array();
foreach($rows as $row){
    $p=MAD4B_SCP_Query_Cache_Dependencies::project($row,$reg);
    if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
    $items[]=$p;
    foreach($p['dependencies'] as $d){
        if($d['kind']!=='repeater_source_candidate')continue;
        if($c::resolve($d,$idx)['state']!=='missing_field')continue;
        $missing[$d['key']][$p['id']]=$p['cache_configured'];
    }
}
$out=array();
foreach($missing as $key=>$query_ids){
    list($slug,$field)=explode('::',$key,2);
    if(!post_type_exists($slug))continue;
    $registered=array();
    foreach(array('cpt'=>$j->cpt->get_meta_fields_for_object($slug),'meta_box'=>$j->meta_boxes->get_meta_fields_for_object($slug)) as $provider=>$fields){
        foreach((array)$fields as $f)if(is_array($f)&&($f['name']??null)===$field)$registered[]=array('provider'=>$provider,'type'=>$f['type']??null);
    }
    $wp_registered=get_registered_meta_keys('post',$slug);
    $counts=$wpdb->get_results($wpdb->prepare("SELECT p.post_type,p.post_status,COUNT(*) AS meta_rows,COUNT(DISTINCT m.post_id) AS objects FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key=%s GROUP BY p.post_type,p.post_status",$field),ARRAY_A);
    if($wpdb->last_error)throw new RuntimeException('Metadata count failed');
    $impact=MAD4B_SCP_Query_Cache_Dependencies::affected($items,'repeater_source_candidate',$key);
    if(is_wp_error($impact))throw new RuntimeException($impact->get_error_code());
    $out[]=array('source'=>$key,'direct_query_count'=>count($query_ids),'direct_cached_count'=>count(array_filter($query_ids)),'registered_jetengine_fields'=>$registered,'registered_wp_meta'=>isset($wp_registered[$field]),'metadata_counts'=>$counts,'observed_query_impact'=>count($impact['observed_query_ids']),'configured_cache_impact'=>count($impact['configured_cached_query_ids']),'authorizing'=>false);
}
if($before!==hash('sha256',serialize(array(array('post_type'=>$j->cpt->data->get_raw(),'taxonomy'=>$j->taxonomies->data->get_raw()),$j->relations->data->get_raw(),$m->data->get_raw()))))throw new RuntimeException('Definition drift');
echo 'MISSING_REPEATER_EVIDENCE='.wp_json_encode(array('sources'=>$out,'definitions_unchanged'=>true,'stored_values_returned'=>false,'coverage_complete'=>false,'authorizing'=>false)).PHP_EOL;
