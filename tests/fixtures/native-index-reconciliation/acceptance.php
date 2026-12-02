<?php
/** Synthetic native index acceptance. Run once in a fresh isolated database. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require '/fixture-wp/wp-load.php';
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||
    ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'||$wpdb->prefix!=='fixture_'||
    wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test'||
    $wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||wp_using_ext_object_cache())exit(2);
require '/fixture-code/class-mad4b-scp-native-index-calculation.php';
require '/fixture-code/adapters/class-mad4b-scp-native-index-fixture-executor.php';
function require_fixture($ok,string $reason):void{if(!$ok)throw new RuntimeException($reason);}
wp_set_current_user(1);
require_fixture(current_user_can('manage_options'),'fixture administrator required');
$manager=jet_smart_filters()->indexer;
require_fixture($manager instanceof Jet_Smart_Filters_Indexer_Manager&&$manager->is_indexer_enabled===true&&$manager->indexed_post_types===['post'],'native index manager not qualified');
require_fixture(count(get_posts(['post_type'=>'jet-smart-filters','post_status'=>'any','posts_per_page'=>1]))===0,'fresh filter fixture required');
Jet_Smart_Filters_DB::create_table('indexer');
$table=Jet_Smart_Filters_DB::get_table_full_name('indexer');
require_fixture($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))==='InnoDB','native index table required');
function synthetic_term(string $name,string $tax):int{
    $term=wp_insert_term($name,$tax);
    require_fixture(!is_wp_error($term),'term creation failed');
    return (int)$term['term_id'];
}
function synthetic_filter(string $title,array $meta):int{
    $id=wp_insert_post(['post_type'=>'jet-smart-filters','post_status'=>'publish','post_title'=>$title,'meta_input'=>$meta],true);
    require_fixture(is_int($id)&&$id>0,'filter creation failed');
    return $id;
}
$a=synthetic_term('Fixture A','category');$b=synthetic_term('Fixture B','category');
$tag=synthetic_term('Fixture tag','post_tag');
$posts=[];
foreach([[$a,'active',0],[$b,'inactive',10],[$a,'active',20]] as $i=>[$term,$state,$duration]){
    $id=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Index fixture '.($i+1)],true);
    require_fixture(is_int($id)&&$id>1,'post creation failed');
    wp_set_post_terms($id,[$term],'category');
    wp_set_post_terms($id,[$tag],'post_tag');
    update_post_meta($id,'fixture_state',$state);
    update_post_meta($id,'fixture_duration',$duration);
    $posts[]=$id;
}
synthetic_filter('Fixture category',['_filter_type'=>'checkboxes','_data_source'=>'taxonomies','_source_taxonomy'=>'category']);
synthetic_filter('Fixture tags',['_filter_type'=>'checkboxes','_data_source'=>'taxonomies','_source_taxonomy'=>'post_tag']);
synthetic_filter('Fixture state',['_filter_type'=>'checkboxes','_data_source'=>'manual_input','_query_var'=>'fixture_state','_is_custom_checkbox'=>'false','_source_manual_input'=>[['value'=>'active','label'=>'Active'],['value'=>'inactive','label'=>'Inactive']]]);
synthetic_filter('Fixture range',['_filter_type'=>'check-range','_query_var'=>'fixture_duration','_source_manual_input_range'=>[['min'=>'0','max'=>'20']]]);
$schema=$manager->filters_data();
require_fixture(in_array('category',$schema['tax_query'],true)&&in_array('post_tag',$schema['tax_query'],true)&&
    isset($schema['meta_query']['normal']['fixture_state'],$schema['meta_query']['range']['fixture_duration']),'native global definitions unavailable');
foreach($posts as $id)$manager->post_updated($id,get_post($id));
function fixture_rows(string $table,array $ids):array{
    global $wpdb;
    $ph=implode(',',array_fill(0,count($ids),'%d'));
    $rows=$wpdb->get_results($wpdb->prepare("SELECT item_id,item_query,item_key,item_value,item_value_num FROM `{$table}` WHERE type='post' AND item_id IN ($ph) ORDER BY item_id,item_query,item_key,item_value,item_value_num",$ids),ARRAY_A);
    require_fixture(is_array($rows)&&!$wpdb->last_error,'fixture row read failed');
    return $rows;
}
$original=fixture_rows($table,$posts);
require_fixture(count($original)===12,'unexpected native row projection');
$context=['type'=>'post','queried_ids'=>$posts,'indexing_data'=>['tax_query'=>['category'=>[$a,$b]]]];
$budget=['objects'=>10,'options'=>30,'rows'=>100];
$c=MAD4B_SCP_Native_Index_Reconciliation::class;
require_fixture($c::plan_taxonomy($context,$budget)['state']==='NO_ROW_DRIFT','initial native rows not matched');
// Controlled corruption of synthetic fixture rows only, preserving aggregate counts.
foreach([[$posts[0],$a,$b],[$posts[1],$b,$a]] as [$id,$from,$to]){
    $changed=$wpdb->update($table,['item_value'=>(string)$to,'item_value_num'=>$to],['type'=>'post','item_id'=>$id,'item_query'=>'tax_query','item_key'=>'category','item_value'=>(string)$from]);
    require_fixture($changed===1,'synthetic drift injection failed');
}
$local=$c::plan_taxonomy($context,$budget);
require_fixture($local['state']==='CANDIDATES_LOCALIZED'&&$local['candidate_objects']===2&&$local['missing_rows']===2&&$local['extra_rows']===2,'membership drift not localized');
$full=$c::qualify_full_object_scope($context,$local,$budget);
require_fixture($full['state']==='FULL_OBJECT_SCOPE_PROJECTED'&&$full['missing_rows']===2&&$full['extra_rows']===2,'native global projection not qualified:'.($full['reason']??$full['state']));
$unaffected=fixture_rows($table,[$posts[2]]);
$stale=$full;$stale['revision']=str_repeat('a',64);
$before=fixture_rows($table,$posts);
$refused=MAD4B_SCP_Native_Index_Fixture_Executor::execute_fixture($context,$local,$stale,$budget);
require_fixture($refused['state']==='STALE_PLAN'&&fixture_rows($table,$posts)===$before,'stale plan changed index');
$result=MAD4B_SCP_Native_Index_Fixture_Executor::execute_fixture($context,$local,$full,$budget);
require_fixture($result['state']==='FIXTURE_VERIFIED'&&$result['processed']===2&&$result['verified'],'native execution failed:'.$result['state']);
require_fixture(fixture_rows($table,$posts)===$original,'full native index readback differs');
require_fixture(fixture_rows($table,[$posts[2]])===$unaffected,'unaffected post changed');
require_fixture($c::plan_taxonomy($context,$budget)['state']==='NO_ROW_DRIFT','localized drift remains');
echo wp_json_encode(['contract'=>'mad4b.native-index-real-fixture.v1','state'=>'PASS','wordpress'=>get_bloginfo('version'),
    'php'=>PHP_VERSION,'database'=>$wpdb->db_version(),'candidate_objects'=>2,'unaffected_objects'=>1,
    'rows_verified'=>count($original),'stale_plan_refused'=>true,'native_execution_verified'=>true,
    'live_certification'=>false],JSON_UNESCAPED_SLASHES).PHP_EOL;
