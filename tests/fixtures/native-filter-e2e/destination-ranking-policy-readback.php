<?php
/** Isolated synthetic data, actual destination ranking owner and WordPress reads. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require_once ABSPATH.'observer/mad4b-destination-demand-rank-v1.php';
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require_once ABSPATH.'observer/098-service-visibility-elementor.php';
add_filter('pre_option_service-activation',static fn($v)=>['tours_channel_mode'=>'standalone_and_tour']);

if(!post_type_exists('tours-and-activities'))register_post_type('tours-and-activities',['public'=>true]);
if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['tours-and-activities'],['public'=>true]);
$tag='fixture-rank-'.bin2hex(random_bytes(6));$terms=[];$posts=[];
try{
    foreach(['a','b','c'] as $letter){
        $r=wp_insert_term($tag.'-'.$letter,'destinations');
        if(is_wp_error($r))throw new RuntimeException('fixture term creation');
        $terms[]=(int)$r['term_id'];
    }
    for($i=0;$i<2;$i++){
        $id=wp_insert_post(['post_type'=>'tours-and-activities','post_status'=>'publish','post_title'=>$tag.'-'.$i],true);
        if(is_wp_error($id)||!$id)throw new RuntimeException('fixture tour creation');
        $posts[]=$id;
        $r=wp_set_object_terms($id,[$terms[1]],'destinations');
        if(is_wp_error($r))throw new RuntimeException('fixture association');
    }
    $items=get_terms(['taxonomy'=>'destinations','include'=>$terms,'hide_empty'=>false,'orderby'=>'include']);
    if(is_wp_error($items)||array_map(static fn($t)=>(int)$t->term_id,$items)!==$terms)throw new RuntimeException('fixture native term order');
    $a=MAD4B_SCP_Native_Presentation_Adapters::class;$a::observe_queries();
    $query=(object)['query_type'=>'terms','query'=>['taxonomy'=>['destinations'],'orderby'=>'name','meta_query'=>[['key'=>'destination_type','value'=>'city','compare'=>'=']]]];
    $a::query_started($query);
    $result=apply_filters('jet-engine/query-builder/query/items',$items,$query);
    $receipt=$a::query_observation($query)['policy_observation'];
    if(array_map(static fn($t)=>(int)$t->term_id,$result)!==[$terms[1],$terms[0],$terms[2]]||
        ($receipt['state']??null)!=='OWNER_POLICY_MATCH'||$receipt['baseline']!=='PROVIDER_FILTER_ENTRY'||$receipt['removed']!==0)
        throw new RuntimeException('native ranking qualification failed');
    echo wp_json_encode(['state'=>$receipt['state'],'baseline'=>$receipt['baseline'],'input'=>3,'output'=>3,'stable_tie'=>true]).PHP_EOL;
}finally{
    foreach($posts as $id)wp_delete_post($id,true);
    foreach($terms as $id)wp_delete_term($id,'destinations');
}
