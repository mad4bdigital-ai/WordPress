<?php
/** Run ONLY in a fresh, isolated WordPress fixture. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(home_url()!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
$manager=\Jet_Engine\Query_Builder\Manager::instance();
$ids=[];
foreach(range(1,5) as $i){
 $id=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Fixture Alpha '.$i,'post_content'=>'Alpha fixture data'],true);
 if(is_wp_error($id)||!$id)throw new RuntimeException('seed post failed');
 $ids[]=$id;
}
// Native data API, using the native persisted query schema. Frontend CLI does
// not populate the editor's supported-types list.
$qid=$manager->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'P1 native query'],'args'=>[
 'query_type'=>'posts','cache_query'=>false,'__dynamic_posts'=>[],
 'posts'=>['post_type'=>['post'],'post_status'=>['publish'],'posts_per_page'=>2,'post__in'=>implode(',',$ids),'orderby'=>[['orderby'=>'ID','order'=>'ASC']]]
 ],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('query creation failed');
$docs=\Elementor\Plugin::$instance->documents;
$listing=$docs->create(jet_engine()->listings->get_id(),['post_type'=>jet_engine()->listings->post_type->slug(),'post_status'=>'publish','post_title'=>'P1 native listing']);
if(is_wp_error($listing))throw new RuntimeException('listing create failed');
$lid=$listing->get_main_id();
$listing->save(['settings'=>['listing_source'=>'posts','listing_post_type'=>'post'],'elements'=>[['id'=>'aa11111','elType'=>'container','settings'=>[],'elements'=>[['id'=>'aa11112','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>[],'elements'=>[]]]]]]);
update_post_meta($lid,'_listing_type','elementor');update_post_meta($lid,'_entry_type','listing');
update_post_meta($lid,'_listing_data',['source'=>'posts','post_type'=>'post']);
$fid=wp_insert_post(['post_type'=>'jet-smart-filters','post_status'=>'publish','post_title'=>'P1 fixture search','meta_input'=>['_filter_type'=>'search','_s_by'=>'default','_s_placeholder'=>'Fixture search']],true);
if(is_wp_error($fid)||!$fid)throw new RuntimeException('filter creation failed');
$doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'P1 Native Listing','post_name'=>'p1-native-listing']);
if(is_wp_error($doc))throw new RuntimeException('page create failed');
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'bb11111','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'bb11114','elType'=>'widget','widgetType'=>'jet-smart-filters-search','settings'=>['filter_id'=>(string)$fid,'content_provider'=>'jet-engine','query_id'=>'p1-listing','apply_type'=>'ajax','apply_button_text'=>'Apply fixture search'],'elements'=>[]],
 ['id'=>'bb11112','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$lid,'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>2,'columns'=>1,'_element_id'=>'p1-listing'],'elements'=>[]],
 ['id'=>'bb11113','elType'=>'widget','widgetType'=>'jet-smart-filters-pagination','settings'=>['content_provider'=>'jet-engine','query_id'=>'p1-listing','apply_type'=>'ajax','enable_items'=>'yes','enable_load_more'=>'yes','load_more_text'=>'More fixture results','autoscroll'=>''],'elements'=>[]]
]]]]);
update_option('permalink_structure','/%postname%/');flush_rewrite_rules();
$manifest=['posts'=>$ids,'query'=>(int)$qid,'listing'=>$lid,'page'=>$doc->get_main_id()];
echo wp_json_encode($manifest).PHP_EOL;
