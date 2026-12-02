<?php
/** Native JetEngine direct loading, isolated synthetic data only. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
wp_set_current_user(1);
$seed=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$doc=\Elementor\Plugin::$instance->documents->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Fixture Direct Load More','post_name'=>'p1-direct-load-more']);
if(is_wp_error($doc))throw new RuntimeException('fixture create failed');
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[['id'=>'ab11111','elType'=>'container','settings'=>[],'elements'=>[
 ['id'=>'ab11112','elType'=>'widget','widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$seed['listing'],'custom_query'=>'yes','custom_query_id'=>(string)$seed['query'],'posts_num'=>2,'columns'=>1,'_element_id'=>'p1-direct-listing','use_load_more'=>'yes','load_more_id'=>'p1-direct-more','load_more_type'=>'click'],'elements'=>[]],
 ['id'=>'ab11113','elType'=>'widget','widgetType'=>'button','settings'=>['text'=>'More native results','_element_id'=>'p1-direct-more','link'=>['url'=>'#']],'elements'=>[]]
]]]]);
echo wp_json_encode($seed+['direct_page'=>$doc->get_main_id(),'direct_url'=>get_permalink($doc->get_main_id())]).PHP_EOL;
