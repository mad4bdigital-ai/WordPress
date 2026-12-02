<?php
/** Synthetic hierarchical categories, numeric meta and independent providers. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(home_url()!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
$seed=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
if(count($seed['posts'])!==5)throw new RuntimeException('base fixture required');
function fixture_term($name,$slug,$parent=0){
 $r=wp_insert_term($name,'category',['slug'=>$slug,'parent'=>$parent]);
 if(is_wp_error($r))throw new RuntimeException('fixture term creation failed');
 return (int)$r['term_id'];
}
$parent=fixture_term('Fixture Parent','fixture-parent');
$child=fixture_term('Fixture Child','fixture-child',$parent);
$other=fixture_term('Fixture Other','fixture-other');
foreach($seed['posts'] as $i=>$id){
 wp_set_post_terms($id,[$i<3?$child:$other],'category');
 update_post_meta($id,'fixture_cost',($i+1)*10);
}
$manager=\Jet_Engine\Query_Builder\Manager::instance();
$qid=$manager->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'P1 independent provider'],'args'=>[
 'query_type'=>'posts','cache_query'=>false,'__dynamic_posts'=>[],
 'posts'=>['post_type'=>['post'],'post_status'=>['publish'],'posts_per_page'=>5,'post__in'=>implode(',',$seed['posts']),'orderby'=>[['orderby'=>'ID','order'=>'DESC']]]
 ],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('independent query creation failed');
function fixture_filter($title,$meta){
 $id=wp_insert_post(['post_type'=>'jet-smart-filters','post_status'=>'publish','post_title'=>$title,'meta_input'=>$meta],true);
 if(is_wp_error($id)||!$id)throw new RuntimeException('fixture filter creation failed');
 return $id;
}
$tax=fixture_filter('Fixture taxonomy',['_filter_type'=>'checkboxes','_data_source'=>'taxonomies','_source_taxonomy'=>'category','_show_empty_terms'=>'yes','_terms_relational_operator'=>'union']);
$range=fixture_filter('Fixture cost',['_filter_type'=>'range','_query_var'=>'fixture_cost','_source_min'=>10,'_source_max'=>50,'_source_step'=>10,'_range_inputs_enabled'=>'yes']);
$search=fixture_filter('Fixture independent search',['_filter_type'=>'search','_s_by'=>'default','_s_placeholder'=>'Independent search']);
$docs=\Elementor\Plugin::$instance->documents;
$doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'P1 Composite Filters','post_name'=>'p1-composite-filters']);
if(is_wp_error($doc))throw new RuntimeException('page create failed');
function fixture_widget($id,$type,$settings){return ['id'=>$id,'elType'=>'widget','widgetType'=>$type,'settings'=>$settings,'elements'=>[]];}
$primary=['content_provider'=>'jet-engine','query_id'=>'p1-primary','apply_type'=>'ajax','apply_on'=>'value'];
$secondary=['content_provider'=>'jet-engine','query_id'=>'p1-secondary','apply_type'=>'ajax'];
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'cc11111','elType'=>'container','settings'=>[],'elements'=>[
 fixture_widget('cc11112','jet-smart-filters-checkboxes',$primary+['filter_id'=>[(string)$tax]]),
 fixture_widget('cc11113','jet-smart-filters-range',$primary+['filter_id'=>[(string)$range]]),
 fixture_widget('cc11114','jet-listing-grid',['lisitng_id'=>(string)$seed['listing'],'custom_query'=>'yes','custom_query_id'=>(string)$seed['query'],'posts_num'=>2,'columns'=>1,'_element_id'=>'p1-primary']),
 fixture_widget('cc11115','jet-smart-filters-pagination',$primary+['enable_items'=>'yes','enable_load_more'=>'yes','load_more_text'=>'More primary results','autoscroll'=>'']),
 fixture_widget('cc11116','jet-smart-filters-search',$secondary+['filter_id'=>(string)$search]),
 fixture_widget('cc11117','jet-listing-grid',['lisitng_id'=>(string)$seed['listing'],'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>5,'columns'=>1,'_element_id'=>'p1-secondary'])
]]]]);
echo wp_json_encode(['posts'=>$seed['posts'],'primary_query'=>$seed['query'],'secondary_query'=>(int)$qid,'parent'=>$parent,'child'=>$child,'other'=>$other,'page'=>$doc->get_main_id()]).PHP_EOL;
