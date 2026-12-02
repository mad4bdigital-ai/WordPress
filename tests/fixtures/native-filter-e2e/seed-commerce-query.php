<?php
/** Synthetic multilingual product query; use only the disposable fixture. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
global $sitepress,$woocommerce_wpml;
if(!$woocommerce_wpml->get_setting('set_up_wizard_run'))throw new RuntimeException('complete native WCML setup first');
$seed=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$sitepress->switch_lang('en');
$m=\Jet_Engine\Query_Builder\Manager::instance();
$qid=$m->data->update_item_in_db(['slug'=>null,'status'=>'query','labels'=>['name'=>'Fixture translated products'],'args'=>[
 'query_type'=>'posts','cache_query'=>false,'__dynamic_posts'=>[],
 'posts'=>['post_type'=>['product'],'post_status'=>['publish'],'posts_per_page'=>5,'suppress_filters'=>false,'post__in'=>implode(',',array_values($seed['products']))]
 ],'meta_fields'=>[]]);
if(!$qid)throw new RuntimeException('query creation failed');
$docs=\Elementor\Plugin::$instance->documents;
$listing=$docs->create(jet_engine()->listings->get_id(),['post_type'=>jet_engine()->listings->post_type->slug(),'post_status'=>'publish','post_title'=>'Fixture product listing']);
if(is_wp_error($listing))throw new RuntimeException('listing create failed');
$lid=$listing->get_main_id();
$listing->save(['settings'=>['listing_source'=>'posts','listing_post_type'=>'product'],'elements'=>[['id'=>'ee11111','elType'=>'container','settings'=>[],'elements'=>[['id'=>'ee11112','elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>[],'elements'=>[]]]]]]);
update_post_meta($lid,'_listing_type','elementor');update_post_meta($lid,'_entry_type','listing');
update_post_meta($lid,'_listing_data',['source'=>'posts','post_type'=>'product']);
$pages=[];$urls=[];$filters=[];
foreach(['en','es'] as $lang){
 $sitepress->switch_lang($lang);
 $fid=wp_insert_post(['post_type'=>'jet-smart-filters','post_status'=>'publish','post_title'=>'Fixture product search '.$lang,'meta_input'=>['_filter_type'=>'search','_s_by'=>'default','_s_placeholder'=>'Fixture product search']],true);
 if(is_wp_error($fid)||!$fid)throw new RuntimeException('filter creation failed');
 $sitepress->set_element_language_details($fid,'post_jet-smart-filters',$lang==='en'?null:$sitepress->get_element_trid($filters['en'],'post_jet-smart-filters'),$lang,$lang==='en'?null:'en');
 $filters[$lang]=$fid;
 $doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Fixture commerce query '.$lang,'post_name'=>'p1-commerce-query-'.$lang]);
 if(is_wp_error($doc))throw new RuntimeException('page create failed');
 $pid=$doc->get_main_id();
 $sitepress->set_element_language_details($pid,'post_page',$lang==='en'?null:$sitepress->get_element_trid($pages['en'],'post_page'),$lang,$lang==='en'?null:'en');
 $pages[$lang]=$pid;
 $doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'ee11113','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'ee11114','elType'=>'widget','widgetType'=>'jet-smart-filters-search','settings'=>['filter_id'=>(string)$fid,'content_provider'=>'jet-engine','query_id'=>'p1-commerce-query','apply_type'=>'ajax'],'elements'=>[]],
 ['id'=>'ee11115','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$lid,'custom_query'=>'yes','custom_query_id'=>(string)$qid,'posts_num'=>5,'columns'=>1,'_element_id'=>'p1-commerce-query'],'elements'=>[]]
 ]]]]);
 $urls[$lang]=get_permalink($pid);
}
echo wp_json_encode($seed+['query'=>(int)$qid,'query_pages'=>$pages,'query_urls'=>$urls]).PHP_EOL;
