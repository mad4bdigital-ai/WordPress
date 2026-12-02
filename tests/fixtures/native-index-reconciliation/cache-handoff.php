<?php
/** Real rollback fault injection, only after acceptance.php in its own fixture. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require '/fixture-wp/wp-load.php';
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||
    ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'||$wpdb->prefix!=='fixture_'||
    wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test'||
    $wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||wp_using_ext_object_cache())exit(2);
require_once '/fixture-code/render-observer/adapters/class-mad4b-scp-native-index-fixture-executor.php';
function check_fixture($ok,string $reason):void{if(!$ok)throw new RuntimeException($reason);}
wp_set_current_user(1);
check_fixture(current_user_can('manage_options'),'fixture administrator required');
$manager=jet_smart_filters()->indexer;
$table=Jet_Smart_Filters_DB::get_table_full_name('indexer');
check_fixture($table==='fixture_jet_smart_filters_indexer'&&$manager->table_name===$table,'exact fixture table required');
$posts=[];
foreach([1,2,3] as $i){
    $found=get_posts(['post_type'=>'post','post_status'=>'publish','title'=>'Index fixture '.$i,'posts_per_page'=>2,'fields'=>'ids']);
    check_fixture(count($found)===1,'exact synthetic fixture post required');
    $posts[]=(int)$found[0];
}
$a=get_term_by('slug','fixture-a','category');$b=get_term_by('slug','fixture-b','category');
check_fixture($a instanceof WP_Term&&$b instanceof WP_Term,'synthetic fixture terms required');
$context=['type'=>'post','queried_ids'=>$posts,'indexing_data'=>['tax_query'=>['category'=>[$a->term_id,$b->term_id]]]];
$budget=['objects'=>10,'options'=>30,'rows'=>100];
$c=MAD4B_SCP_Native_Index_Reconciliation::class;
function all_fixture_rows(string $table,array $ids):array{
    global $wpdb;
    $ph=implode(',',array_fill(0,count($ids),'%d'));
    $rows=$wpdb->get_results($wpdb->prepare("SELECT item_id,item_query,item_key,item_value,item_value_num FROM `{$table}` WHERE type='post' AND item_id IN ($ph) ORDER BY item_id,item_query,item_key,item_value,item_value_num",$ids),ARRAY_A);
    check_fixture(is_array($rows)&&!$wpdb->last_error,'fixture read failed');
    return $rows;
}
$original=all_fixture_rows($table,$posts);
check_fixture(count($original)===12&&$c::plan_taxonomy($context,$budget)['state']==='NO_ROW_DRIFT','successful base fixture required');
$changed=$wpdb->update($table,['item_value'=>(string)$b->term_id,'item_value_num'=>$b->term_id],
    ['type'=>'post','item_id'=>$posts[0],'item_query'=>'tax_query','item_key'=>'category','item_value'=>(string)$a->term_id]);
check_fixture($changed===1,'fixture drift injection failed');
$local=$c::plan_taxonomy($context,$budget);
$full=$c::qualify_full_object_scope($context,$local,$budget);
check_fixture($local['candidate_objects']===1&&$full['state']==='FULL_OBJECT_SCOPE_PROJECTED','single fixture candidate expected');
$before=all_fixture_rows($table,$posts);
$trigger='fixture_index_readback_fault';
check_fixture($wpdb->get_var('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')==='0','fresh fixture trigger scope required');
$created=false;
try{
    // Inject a nonfatal incorrect numeric value into only the synthetic
    // duration index row. The writer itself and its transaction are native.
    $sql="CREATE TRIGGER `{$trigger}` BEFORE INSERT ON `{$table}` FOR EACH ROW
        SET NEW.item_value_num = IF(NEW.type='post' AND NEW.item_query='meta_query' AND NEW.item_key='fixture_duration',99,NEW.item_value_num)";
    check_fixture($wpdb->query($sql)!==false,'fixture trigger creation failed');
    $created=true;
    $r=MAD4B_SCP_Native_Index_Fixture_Executor::execute_fixture($context,$local,$full,$budget);
    check_fixture($r['state']==='READBACK_NOT_VERIFIED'&&!$r['verified'],'incorrect native numeric write accepted');
    check_fixture(all_fixture_rows($table,$posts)===$before,'real rollback did not restore exact prior rows');
    check_fixture((string)$wpdb->get_var('SELECT @@in_transaction')==='0','transaction remained open');
}finally{
    if($created)check_fixture($wpdb->query("DROP TRIGGER `{$trigger}`")!==false,'fixture trigger cleanup failed');
}
$r=MAD4B_SCP_Native_Index_Fixture_Executor::execute_fixture($context,$local,$full,$budget);
check_fixture($r['state']==='FIXTURE_VERIFIED'&&$r['processed']===1&&all_fixture_rows($table,$posts)===$original,'recovery after fault failed');
$impact=$c::plan_verified_cache_impact($context,$full,$budget);
check_fixture($impact['state']==='IMPACT_PLANNED'&&$impact['index_rows_verified']&&
    in_array('post:'.$posts[0],$impact['dependencies'],true)&&
    in_array('query_tax:category:'.$b->term_id,$impact['dependencies'],true)&&
    !$impact['coverage_complete']&&!$impact['cache_invalidated']&&!$impact['browser_verified'],
    'real post-repair cache impact handoff failed');

require_once '/fixture-code/page-dependency-cache.php';
require_once '/fixture-code/render-observer/class-mad4b-scp-content-readiness-alerts.php';
$installed=MAD4B_Page_Dependency_Cache::install();
check_fixture($installed['installed'],'native graph schema failed');
$pages=$wpdb->prefix.'mad4b_pd_pages';$edges=$wpdb->prefix.'mad4b_pd_edges';
$dep='post:'.$posts[0];$target=hash('sha256','fixture-cache-handoff-target');$control=hash('sha256','fixture-cache-handoff-control');
$expiry=gmdate('Y-m-d H:i:s',time()+3600);
foreach([$target=>'/native-field-fixture/',$control=>'/native-render-fixture/'] as $hash=>$path){
    check_fixture($wpdb->replace($pages,['page_hash'=>$hash,'page_path'=>$path,'language'=>'en','device'=>'desktop',
        'node_kind'=>'page','epoch'=>1,'hit_count'=>0,'coverage'=>'complete','updated_at'=>gmdate('Y-m-d H:i:s'),'expires_at'=>$expiry])!==false,'synthetic graph node');
    $key=$hash===$target?$dep:'post:999999';
    check_fixture($wpdb->replace($edges,['dep_hash'=>hash('sha256',$key),'page_hash'=>$hash,'dep_key'=>$key,'expires_at'=>$expiry])!==false,'synthetic dependency edge');
}
$queue_before=get_option(MAD4B_SCP_Content_Readiness_Alerts::BROWSER_QUEUE,[]);
$handoff=MAD4B_SCP_Native_Index_Fixture_Executor::handoff_cache_fixture($context,$full,$budget);
check_fixture($handoff['state']==='CACHE_EPOCHS_UPDATED_RECHECK_PENDING'&&$handoff['epochs_updated']&&$handoff['recheck_queued']&&!$handoff['closed'],'native cache handoff not verified: '.($handoff['state']??''));
check_fixture((int)$wpdb->get_var($wpdb->prepare("SELECT epoch FROM $pages WHERE page_hash=%s",$target))===2,'target epoch not advanced');
check_fixture((int)$wpdb->get_var($wpdb->prepare("SELECT epoch FROM $pages WHERE page_hash=%s",$control))===1,'unrelated epoch changed');
$queue=get_option(MAD4B_SCP_Content_Readiness_Alerts::BROWSER_QUEUE,[]);
check_fixture($queue!==$queue_before&&count(array_filter($queue,static fn($item)=>($item['reason']??null)==='native_index_repaired'))===1,'actual recheck generation not persisted');
check_fixture(!$handoff['origin_verified'],'unavailable fixture origin unexpectedly certified');
$pending=$queue[hash('sha256','native_index_repaired|0')];
check_fixture($pending['origin_pending']&&$pending['cache_recovery']['attempts']===1&&
    is_int(wp_next_scheduled('mad4b_native_index_cache_retry',[$pending['generation']])),
    'durable native WP-Cron retry missing');
echo wp_json_encode(['state'=>'PASS','index_rows_verified'=>true,'target_epoch'=>2,'unrelated_epoch'=>1,
    'origin_verified'=>false,'recheck_queued'=>true,'wp_cron_retry_scheduled'=>true,'closed'=>false,'live_certification'=>false]).PHP_EOL;
