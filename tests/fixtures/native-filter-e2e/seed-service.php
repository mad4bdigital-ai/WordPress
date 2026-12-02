<?php
/** Synthetic service activation data; never run on a company database. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
global $sitepress;
if(is_object($sitepress))$sitepress->switch_lang('en');
update_option('service-activation',['properties_channel_mode'=>'standalone_and_tour','transportations_channel_mode'=>'tour_only']);
$ids=[];
foreach(['properties','transportations'] as $type){
 $id=wp_insert_post(['post_type'=>$type,'post_status'=>'publish','post_title'=>'Fixture '.$type],true);
 if(is_wp_error($id)||!$id)throw new RuntimeException('service fixture post failed');
 $ids[$type]=$id;
}
$m=\Jet_Engine\Query_Builder\Manager::instance();
$qid=$m->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'Fixture service eligibility'],'args'=>[
 'query_type'=>'posts','cache_query'=>false,'__dynamic_posts'=>[],
 'posts'=>['post_type'=>array_keys($ids),'post_status'=>['publish'],'posts_per_page'=>5,'post__in'=>implode(',',array_values($ids)),'orderby'=>[['orderby'=>'ID','order'=>'ASC']]]
 ],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('query creation failed');
$docs=\Elementor\Plugin::$instance->documents;
$listing=$docs->create(jet_engine()->listings->get_id(),['post_type'=>jet_engine()->listings->post_type->slug(),'post_status'=>'publish','post_title'=>'Fixture service listing']);
if(is_wp_error($listing))throw new RuntimeException('listing creation failed');
$lid=$listing->get_main_id();
$listing->save(['settings'=>['listing_source'=>'posts','listing_post_type'=>'properties'],'elements'=>[['id'=>'ff11111','elType'=>'container','settings'=>[],'elements'=>[['id'=>'ff11112','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>[],'elements'=>[]]]]]]);
update_post_meta($lid,'_listing_type','elementor');update_post_meta($lid,'_entry_type','listing');
update_post_meta($lid,'_listing_data',['source'=>'posts','post_type'=>'properties']);
$doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Fixture Service Eligibility','post_name'=>'p1-service-eligibility']);
if(is_wp_error($doc))throw new RuntimeException('page creation failed');
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'ff11113','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'ff11114','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$lid,'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>5,'columns'=>1],'elements'=>[]]
]]]]);
echo wp_json_encode(['posts'=>$ids,'query'=>(int)$qid,'page'=>$doc->get_main_id(),'url'=>get_permalink($doc->get_main_id())]).PHP_EOL;
