<?php
/** Isolated native owner integration; synthetic provider definition. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require_once ABSPATH.'observer/company-top-cities-eligibility.php';
require_once ABSPATH.'observer/mad4b-destination-demand-rank-v1.php';
if(!post_type_exists('tours-and-activities'))register_post_type('tours-and-activities',['public'=>true]);
if(!taxonomy_exists('destinations'))register_taxonomy('destinations',['tours-and-activities'],['public'=>true,'hierarchical'=>true]);
$tag='fixture-eligibility-'.bin2hex(random_bytes(6));$terms=[];$posts=[];
try{
    foreach(['country','a','b','c','child'] as $label){
        $parent=$label==='country'?0:($label==='child'?$terms['a']:$terms['country']);
        $r=wp_insert_term($tag.'-'.$label,'destinations',['parent'=>$parent]);
        if(is_wp_error($r))throw new RuntimeException('fixture term creation');
        $id=$terms[$label]=(int)$r['term_id'];
        foreach(['is_public'=>'1','destination_public_status'=>'1','is_featured'=>'1','featured_image'=>'1','destination_type'=>$label==='country'?'country':($label==='child'?'place_attraction':'city')] as $key=>$value)update_term_meta($id,$key,$value);
    }
    foreach(['child','b','b'] as $i=>$label){
        $id=wp_insert_post(['post_type'=>'tours-and-activities','post_status'=>'publish','post_title'=>$tag.'-'.$i],true);
        if(is_wp_error($id)||!$id)throw new RuntimeException('fixture tour creation');
        $posts[]=$id;
        if(is_wp_error(wp_set_object_terms($id,[$terms[$label]],'destinations')))throw new RuntimeException('fixture association');
    }
    $ids=[$terms['a'],$terms['b'],$terms['c']];
    $items=get_terms(['taxonomy'=>'destinations','include'=>$ids,'hide_empty'=>false,'orderby'=>'include']);
    if(is_wp_error($items)||array_map(static fn($t)=>(int)$t->term_id,$items)!==$ids)throw new RuntimeException('fixture term order');
    if(!mad4b_homepage_destination_is_eligible($terms['child']))throw new RuntimeException('active hierarchy not resolved');
    update_term_meta($terms['country'],'destination_public_status','0');
    if(mad4b_homepage_destination_is_eligible($terms['child']))throw new RuntimeException('inactive ancestor accepted');
    update_term_meta($terms['country'],'destination_public_status','1');
    $a=MAD4B_SCP_Native_Presentation_Adapters::class;$a::observe_queries();
    $q=(object)['id'=>288,'query_type'=>'terms','query'=>['taxonomy'=>['destinations'],'orderby'=>'name','meta_query'=>[['key'=>'destination_type','value'=>'city','compare'=>'=']]]];
    $a::query_started($q);
    $result=apply_filters('jet-engine/query-builder/query/items',$items,$q);
    $r=$a::query_observation($q)['policy_observation'];
    if(array_map(static fn($t)=>(int)$t->term_id,$result)!==[$terms['b'],$terms['a']]||
        ($r['state']??null)!=='OWNER_POLICY_MATCH'||$r['input_count']!==3||$r['output_count']!==2||$r['removed']!==1||
        array_column($r['stages'],'policy')!==['destination_featured_tour_eligibility.v1','destination_demand_order.v1'])
        throw new RuntimeException('native chain qualification failed '.json_encode($r));
    echo wp_json_encode(['state'=>$r['state'],'stages'=>$r['stages'],'ancestor_activation_check'=>true,'descendant_tour_eligibility'=>true]).PHP_EOL;
}finally{
    foreach($posts as $id)wp_delete_post($id,true);
    foreach(array_reverse($terms) as $id)wp_delete_term($id,'destinations');
}
