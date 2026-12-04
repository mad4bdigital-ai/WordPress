<?php
// Fixture only. Never load on a real site.
if(!defined('ABSPATH')||!defined('DB_NAME')||wp_get_environment_type()!=='local'||DB_NAME!=='abk_admin_fixture')return;
add_filter('pre_wp_mail',static fn()=>false,PHP_INT_MAX);
add_filter('pre_http_request',static fn()=>new WP_Error('fixture_external_disabled'),PHP_INT_MAX);
add_action('init',static function(){
 foreach(['properties','units','property-rates'] as $type)register_post_type($type,['public'=>true,'show_ui'=>true,'supports'=>['title']]);
});
// Synthetic JetEngine field/glossary adapter; actual WordPress records and SQL.
if (!function_exists("jet_engine")) {
function jet_engine(){return (object)[
 'cpt'=>(object)['data'=>new class{function get_items(){return [['slug'=>'property-rates','meta_fields'=>[['name'=>'prop_price_unit','options_source'=>'glossary','glossary_id'=>88]]]];}}],
 'glossaries'=>(object)['data'=>new class{function get_items(){return [['id'=>88,'meta_fields'=>[['value'=>'per_person_night','label'=>'Per person per night']]]];}}]
 ];}
}
