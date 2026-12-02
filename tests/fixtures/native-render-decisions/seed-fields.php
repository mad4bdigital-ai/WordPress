<?php
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require '/fixture-wp/wp-load.php';
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||DB_NAME!=='resource_fixture'||ABSPATH!=='/fixture-wp/'||wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test'||$wpdb->prefix!=='fixture_')exit(2);
if(get_page_by_path('native-field-fixture'))throw new RuntimeException('fresh synthetic field page required');
wp_set_current_user(1);
$doc=\Elementor\Plugin::$instance->documents->create('wp-page',['post_type'=>'page','post_status'=>'publish','post_title'=>'Native field fixture','post_name'=>'native-field-fixture']);
if(is_wp_error($doc))throw new RuntimeException('page creation failed');
$field=static fn($id,$key,$settings=[])=>['id'=>$id,'elType'=>'widget','widgetType'=>'jet-listing-dynamic-field','settings'=>$settings+[
 'dynamic_field_source'=>'meta','dynamic_field_post_meta_custom'=>$key,'object_context'=>'default_object'],'elements'=>[]];
$doc->save(['settings'=>['template'=>'elementor_canvas'],'elements'=>[
 ['id'=>'ab22220','elType'=>'container','settings'=>[],'elements'=>[
 $field('ab22221','fixture_zero',['hide_if_empty'=>'yes','field_fallback'=>'Fixture unexpected fallback']),
 $field('ab22222','fixture_missing',['field_fallback'=>'Fixture fallback']),
 $field('ab22223','fixture_missing',['hide_if_empty'=>'yes']),
 $field('ab22224','fixture_text')
 ]]]]);
update_post_meta($doc->get_main_id(),'fixture_zero',0);
update_post_meta($doc->get_main_id(),'fixture_text','Fixture primary');
echo wp_json_encode(['page'=>$doc->get_main_id()]).PHP_EOL;
