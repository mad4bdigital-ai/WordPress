<?php
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require '/fixture-wp/wp-load.php';
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||DB_NAME!=='resource_fixture'||ABSPATH!=='/fixture-wp/'||wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test'||$wpdb->prefix!=='fixture_')exit(2);
if(get_page_by_path('native-render-fixture'))throw new RuntimeException('fresh fixture page required');
wp_set_current_user(1);
$docs=\Elementor\Plugin::$instance->documents;
$doc=$docs->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Native render fixture','post_name'=>'native-render-fixture']);
if(is_wp_error($doc))throw new RuntimeException('page');
$widget=static fn($id,$settings)=>['id'=>$id,'elType'=>'widget','widgetType'=>'heading','settings'=>$settings,'elements'=>[]];
$hidden=['jedv_enabled'=>'yes','jedv_type'=>'show','jedv_relation'=>'AND','jedv_conditions'=>[['jedv_condition'=>'user']]];
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[
 ['id'=>'ab11111','elType'=>'container','settings'=>[],'elements'=>[
 $widget('ab11112',['title'=>'Visible fixture']),
 $widget('ab11113',['title'=>'Suppressed fixture']+$hidden),
 $widget('ab11114',['title'=>'Responsive fixture','hide_mobile'=>'hidden-mobile'])
 ]]]]);
update_option('permalink_structure','/%postname%/');flush_rewrite_rules();
echo wp_json_encode(['page'=>$doc->get_main_id()]).PHP_EOL;
