<?php
if ( ! defined( 'ABSPATH' ) ) exit(1);
require_once dirname(__DIR__) . '/includes/adapters/class-mad4b-scp-listing-intelligence.php';
function li_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
$s=MAD4B_SCP_Listing_Intelligence::discover();
li_check(!is_wp_error($s)&&!$s['write_qualified'],'native listing schema');
$j=jet_engine();
li_check(array_keys($s['sources'])===array_keys($j->listings->post_type->get_listing_item_sources()),'native sources');
li_check(array_keys($s['views'])===array_keys($j->listings->post_type->get_listing_views()),'native views');
li_check($s['component_control_types']===$j->listings->components->get_supported_control_types(),'component controls');
$posts=get_posts(array('post_type'=>$j->listings->post_type->slug(),'post_status'=>array('publish','draft','pending','private','future'),'posts_per_page'=>-1,'suppress_filters'=>true));
$stats=array('resources'=>0,'nodes'=>0,'dynamic_bindings'=>0,'global_bindings'=>0,'references'=>0,'missing_source'=>0,'source_conflicts'=>0,'invalid_tree'=>0,'duplicate_ids'=>0,'explicit_views'=>0,'with_tree'=>0);$types=array();$plans=array();$sample=null;
foreach($posts as $post){
    $id=$post->ID;$r=MAD4B_SCP_Listing_Intelligence::read(array('post_id'=>$id));
    if(is_wp_error($r)||$r['view']!==$j->listings->data->get_listing_type($id)||$r['write_qualified'])throw new RuntimeException('read failed');
    ++$stats['resources'];$stats['nodes']+=$r['node_count'];$stats['dynamic_bindings']+=$r['dynamic_tag_bindings'];$stats['global_bindings']+=$r['global_style_bindings'];$stats['references']+=count($r['reference_candidates']);
    $stats['missing_source']+=(int)is_null($r['source_candidate']);$stats['source_conflicts']+=(int)$r['source_conflict'];$stats['invalid_tree']+=(int)$r['elementor_tree_invalid'];$stats['duplicate_ids']+=$r['duplicate_ids'];$stats['explicit_views']+=(int)$r['explicit_view'];$stats['with_tree']+=(int)$r['elementor_tree_present'];
    foreach($r['types'] as $type=>$count)$types[$type]=($types[$type]??0)+$count;
    foreach(array('listing'=>'_listing_data','page'=>'_elementor_page_settings') as $scope=>$meta){
        if(isset($plans[$scope]))continue;
        $settings=get_post_meta($id,$meta,true);
        if(!is_array($settings))continue;
        foreach($settings as $key=>$value){
            if(!is_string($key)||!is_scalar($value)||preg_match('/password|secret|token|credential|api.key|private.key|nonce|authorization/i',$key))continue;
            $i=array('post_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'scope'=>$scope,'key'=>$key,'value'=>$value);
            $p=MAD4B_SCP_Listing_Intelligence::plan($i);
            if(is_wp_error($p)||$p['changed'])throw new RuntimeException('no-op plan failed');
            $i['value']=is_bool($value)?!$value:'fixture_preview';
            $p=MAD4B_SCP_Listing_Intelligence::plan($i);
            if(is_wp_error($p)||!$p['changed']||$p['write_qualified'])throw new RuntimeException('preview failed');
            $after=MAD4B_SCP_Listing_Intelligence::read($i);
            if($after['definition_sha256']!==$r['definition_sha256'])throw new RuntimeException('unexpected write');
            $plans[$scope]=true;$sample=$i;break;
        }
    }
}
li_check($stats['resources']===count($posts),'all live listing posts inspected');
li_check(count($plans)===2,'both existing settings scopes planned and verified unchanged');
$sample['expected_sha256']=str_repeat('0',64);li_check(is_wp_error(MAD4B_SCP_Listing_Intelligence::plan($sample)),'stale definition rejected');
li_check(is_wp_error(MAD4B_SCP_Listing_Intelligence::read(array('post_id'=>0))),'invalid identity rejected');
$widget_stats=array('registered_used'=>0,'schemas_read'=>0,'declared_controls'=>0,'unregistered_node_types'=>array(),'failed'=>array());
foreach($types as $type=>$count){
    if(!in_array($type,array_merge($s['elementor_widgets'],$s['elementor_structural_elements']),true)){$widget_stats['unregistered_node_types'][]=$type;continue;}
    ++$widget_stats['registered_used'];
    try{$w=MAD4B_SCP_Listing_Intelligence::widget_schema(array('widget_type'=>$type));if(is_wp_error($w))throw new RuntimeException('schema unavailable');++$widget_stats['schemas_read'];$widget_stats['declared_controls']+=count($w['controls']);}
    catch(Throwable $e){$widget_stats['failed'][]=$type;}
}
li_check($widget_stats['registered_used']>0&&$widget_stats['schemas_read']===$widget_stats['registered_used'],'all observed registered widget and structural schemas');
li_check(is_wp_error(MAD4B_SCP_Listing_Intelligence::widget_schema(array('widget_type'=>'fixture_unregistered'))),'unregistered widget rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{li_check(is_wp_error(MAD4B_SCP_Listing_Intelligence::discover()),'anonymous access rejected');}finally{wp_set_current_user($uid);}
echo 'STATS='.wp_json_encode($stats).PHP_EOL;
echo 'WIDGET_STATS='.wp_json_encode($widget_stats).PHP_EOL;
