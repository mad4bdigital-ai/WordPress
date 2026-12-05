<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('MAD4B_JE_ISOLATED_FIXTURE',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('db_version',(int)$GLOBALS['wp_db_version']);
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');

populate_roles();
$uid=wp_insert_user(array('user_login'=>'fixture_admin','user_pass'=>wp_generate_password(),'role'=>'administrator'));
explain($uid);wp_set_current_user($uid);
check(current_user_can('manage_options'),'fixture administrator');

// Actual WordPress metadata API, backed by the isolated MariaDB fixture.
require_once '/package/includes/class-mad4b-scp-activity-sync-runtime.php';
$activityPost=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_title'=>'Activity native read fixture'],true);explain($activityPost);
$activityKey='fixture_activity_scalar';
$activityReadBinding=['entity_id'=>(string)$activityPost,'profile'=>['post_type'=>'post','meta_keys'=>[$activityKey]]];
$activityReadSource=['field_bindings'=>[]];
$activityRead=static fn()=>MAD4B_SCP_Activity_Sync_Runtime::read_wordpress($activityReadSource,[$activityKey],$activityReadBinding);
$absent=$activityRead();
check(is_wp_error($absent)&&$absent->get_error_code()==='mad4b_sync_wp_field_cardinality_unqualified','activity read refuses absent native metadata');
add_post_meta($activityPost,$activityKey,'');
$empty=$activityRead();explain($empty);
check($empty['fields'][$activityKey]===''&&$empty['state']==='present','activity read distinguishes existing blank native row');
update_post_meta($activityPost,$activityKey,'first');
$one=$activityRead();explain($one);
check($one['fields'][$activityKey]==='first'&&$one['revision']!==$empty['revision'],'activity native revision tracks scalar value change');
add_post_meta($activityPost,$activityKey,'first');
$multiple=$activityRead();
check(is_wp_error($multiple)&&$multiple->get_error_code()==='mad4b_sync_wp_field_cardinality_unqualified','activity read refuses even identical duplicate native rows');
delete_post_meta($activityPost,$activityKey);
add_post_meta($activityPost,$activityKey,['nested'=>'value']);
$structured=$activityRead();
check(is_wp_error($structured)&&$structured->get_error_code()==='mad4b_sync_wp_field_unreadable','activity scalar reader refuses structured metadata');
delete_post_meta($activityPost,$activityKey);
add_post_meta($activityPost,$activityKey,'first');
check($activityRead()['revision']===$one['revision'],'activity value revision is not physical row identity');
wp_delete_post($activityPost,true);

require_once '/package/includes/class-mad4b-scp-policy.php';
require_once '/package/includes/adapters/class-mad4b-scp-adapter-base.php';
require_once '/package/includes/adapters/class-mad4b-scp-full-content-operations-adapter.php';
require_once '/package/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
// Provider marker for registration-only Rank Math fixture; no SEO plugin boot or mutation.
define('RANK_MATH_VERSION','fixture-registration-only');
require_once '/package/includes/adapters/class-mad4b-scp-seo-adapter.php';
require_once '/package/includes/adapters/class-mad4b-scp-core-content-modeling-adapter.php';
add_action('wp_abilities_api_categories_init',static function(){
 foreach([new MAD4B_SCP_Full_Content_Operations_Adapter(),new MAD4B_SCP_JetEngine_Adapter(),new MAD4B_SCP_SEO_Adapter(),new MAD4B_SCP_Core_Content_Modeling_Adapter()] as $a)$a->register_category();
});
add_action('wp_abilities_api_init',static function(){
 foreach([new MAD4B_SCP_Full_Content_Operations_Adapter(),new MAD4B_SCP_JetEngine_Adapter(),new MAD4B_SCP_SEO_Adapter(),new MAD4B_SCP_Core_Content_Modeling_Adapter()] as $a)$a->register_abilities();
});
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
$j=jet_engine();
\Jet_Engine\MCP_Tools\Registry::instance()->load();
$j->framework_loader();
// WordPress has already booted in this fixture. Reproduce the native Cherry X
// phase ordering: register all participating loaders, collect versions, then
// include the selected modules before initializing either provider.
$jfbAvailable=is_file(ABSPATH.'wp-content/plugins/jetformbuilder/jet-form-builder.php')&&is_file(ABSPATH.'wp-content/plugins/woocommerce/includes/class-wc-data-store.php');
$jfbLoader=null;
if($jfbAvailable){
 require_once ABSPATH.'wp-content/plugins/jetformbuilder/jet-form-builder.php';
 jet_form_builder_init();
 $jfbLoader=jet_form_builder()->module('framework')->get_loader();
}
$j->framework->store_versions();
if($jfbLoader)$jfbLoader->store_versions();
$j->framework->include_modules();
if($jfbLoader){
 $jfbLoader->include_modules();
 $style=$jfbLoader->get_included_module_data('style-manager.php');
 $jeStyle=$j->framework->get_included_module_data('style-manager.php');
 check(is_array($style)&&is_array($jeStyle)&&$style['path']===$jeStyle['path']&&is_file($style['path'].'style-manager.php')&&!empty($style['url']),'native Cherry X loaders agree on selected shared style module');
}
require_once ABSPATH.'wp-content/plugins/jet-engine/includes/core/db.php';
Jet_Engine_DB::create_all_tables();
update_option('jet_engine_modules',array('calendar','maps-listings','custom-content-types'));
// Native JFB after_setup_theme priority 0 precedes JetEngine init -999.
if($jfbLoader){
 jet_form_builder()->init_plugin();
 check(is_object(\JFB_Modules\Jet_Style\Style_Manager::instance()->get_manager()),'JetFormBuilder native style manager initialized');
 check(is_object(jet_form_builder()->form_handler),'native JetFormBuilder handler available before resource operations');
}
$j->init();
$j->components->register_components();
$j->components->init_components();
check(isset($j->cpt->data,$j->taxonomies->data),'native JetEngine providers loaded');

$base='/package/includes/adapters/';
foreach(array('schema','plan','executor') as $n)require_once $base.'class-mad4b-scp-jetengine-definition-'.$n.'.php';
$m=\Jet_Engine\Query_Builder\Manager::instance();
$m->register_instances();
rest_get_server();
if(!$m->editor->get_types())$m->editor->register_query_types();
require_once ABSPATH.'wp-admin/includes/admin.php';
require_once $j->plugin_path('includes/base/base-admin-page.php');
require_once $j->plugin_path('includes/components/meta-boxes/pages/edit.php');
require_once $j->plugin_path('includes/components/meta-boxes/fields-options/option-sources.php');
Jet_Engine_Meta_Boxes_Option_Sources::instance();

require_once '/package/includes/class-mad4b-scp-resource-dependencies.php';
function fixture_native_create($route,$params){
    $trace=static function($sql)use($route){
      if(preg_match('/^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([a-zA-Z0-9_]+)`?/i',$sql,$m))
        $GLOBALS['fixture_mutation_tables'][$route][$m[1]]=true;
      return $sql;
    };
    add_filter('query',$trace);
    $req=new WP_REST_Request('POST',rtrim(jet_engine()->api->get_route($route),'/'));
    $req->set_body_params($params);try{$res=rest_do_request($req);}finally{remove_filter('query',$trace);}$b=$res->get_data();
    if($res->is_error()||empty($b['success'])||empty($b['item_id']))throw new RuntimeException('native create failed '.$route);
    jet_engine()->db->query_cache=array();
    return (string)$b['item_id'];
}
$cpts=array();
foreach(array('fixture_tours','fixture_rates') as $slug){
    $id=fixture_native_create('add-post-type',array('general_settings'=>array('name'=>$slug,'slug'=>$slug,'custom_storage'=>false,'delete_metadata'=>false),'advanced_settings'=>array('public'=>true,'show_ui'=>true,'map_meta_cap'=>true),'meta_fields'=>array()));
    $j->cpt->data->reset_raw_cache();$cpts[$slug]=$id;
    check(ctype_digit($id),'native base CPT '.$slug);
    // Reproduce registration on the next request using the native manager.
}
$j->cpt->register_instances();
check(post_type_exists('fixture_tours')&&post_type_exists('fixture_rates'),'native base definitions registered');
$tour=wp_insert_post(array('post_type'=>'fixture_tours','post_title'=>'Existing tour','post_status'=>'publish'),true);
$rate=wp_insert_post(array('post_type'=>'fixture_rates','post_title'=>'Existing rate','post_status'=>'publish'),true);
explain($tour);explain($rate);update_post_meta($tour,'fixture_preserved','Tour sentinel');update_post_meta($rate,'fixture_preserved','Rate sentinel');
$before_posts=$wpdb->get_results("SELECT * FROM {$wpdb->posts} ORDER BY ID",ARRAY_A);
$before_meta=$wpdb->get_results("SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id",ARRAY_A);
$queries=array();
foreach(array('tours_a'=>'fixture_tours','tours_b'=>'fixture_tours','rates'=>'fixture_rates') as $name=>$slug){
    $id=fixture_native_create('add-query',array('general_settings'=>array('name'=>$name,'query_type'=>'posts','posts'=>array('post_type'=>array($slug),'post_status'=>array('publish'),'posts_per_page'=>10),'__dynamic_posts'=>array(),'api_endpoint'=>false,'cache_query'=>false)));
    $m->data->reset_raw_cache();$queries[$name]=$id;check(ctype_digit($id),'native posts query '.$name);
}
$queries['merged']=fixture_native_create('add-query',array('general_settings'=>array('name'=>'Merged tours','query_type'=>'merged-query','merged-query'=>array('base_query_type'=>'posts','queries'=>array(array('_id'=>101,'query_id'=>$queries['tours_a']),array('_id'=>102,'query_id'=>$queries['tours_b']))),'__dynamic_merged-query'=>array(),'api_endpoint'=>false,'cache_query'=>false)));
$m->data->reset_raw_cache();check(ctype_digit($queries['merged']),'native merged query');
// Native listing registration and stored query source, without executing it.
$lp=$j->listings->post_type->slug();
$listing=wp_insert_post(['post_type'=>$lp,'post_title'=>'Fixture derived listing','post_status'=>'publish'],true);explain($listing);
update_post_meta($listing,'_elementor_page_settings',['listing_source'=>'query']);
update_post_meta($listing,'_listing_data',['source'=>'query']);
update_post_meta($listing,'_query_id',$queries['merged']);
$derived=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['posts::fixture_tours']);explain($derived);
$consumers=array_column($derived['consumers'],null,'node');
check(isset($consumers['query:'.$queries['tours_a']],$consumers['query:'.$queries['tours_b']]),'native source queries selected by reverse reference');
check(($consumers['query:'.$queries['merged']]['distance']??null)===2,'native merged query reached transitively');
check(($consumers['listing:'.$listing]['distance']??null)===3,'native listing query consumer reached transitively');
// Simulate drift in the observed native registry, without modifying posts.
$driftMode='appear';$readCount=0;
$driftFilter=static function($declarations)use(&$driftMode,&$readCount){
 foreach($declarations as &$d){
  if(($d['family']??null)!=='listing')continue;
  $reader=$d['reader'];
  $d['reader']=static function()use($reader,&$readCount,&$driftMode){
   $rows=$reader();++$readCount;
   if($readCount>=2){
    if($driftMode==='appear'){$extra=$rows[0];$extra['id']='999999999';$rows[]=$extra;}
    elseif($driftMode==='disappear')array_pop($rows);
    elseif($driftMode==='change')$rows[0]['definition_sha256']=str_repeat('a',64);
   }
   return $rows;
  };
 }
 unset($d);
 return $declarations;
};
add_filter('mad4b_scp_resource_family_declarations',$driftFilter);
try{
 foreach(['appear','disappear','change'] as $mode){
  $driftMode=$mode;$readCount=0;
  $drift=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['posts::fixture_tours']);
  check(is_wp_error($drift)&&$drift->get_error_code()==='dependency_snapshot_changed'&&$readCount>=2,'post-backed census rejects '.$mode.' during graph build');
 }
}finally{remove_filter('mad4b_scp_resource_family_declarations',$driftFilter);}
// Independently verify a disappeared declaration against the actual baseline.
$registryBaseline=MAD4B_SCP_Resource_Registry::discover();
$dropListing=static function($declarations){return array_values(array_filter($declarations,static fn($d)=>($d['family']??null)!=='listing'));};
add_filter('mad4b_scp_resource_family_declarations',$dropListing);
try{
 $drift=MAD4B_SCP_Resource_Registry::confirm_graph_inventory($registryBaseline['families'],[]);
 check(is_wp_error($drift)&&$drift->get_error_code()==='dependency_snapshot_changed','disappearing provider declaration rejected');
}finally{remove_filter('mad4b_scp_resource_family_declarations',$dropListing);}

check(!isset($consumers['query:'.$queries['rates']])&&!$derived['runtime_effect_verified']&&!$derived['execution_ready'],'unrelated query excluded without runtime claim');
check(MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['posts::fixture_tours'])===$derived,'stable consumer observation');
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
check(MAD4B_SCP_Schema::install_or_upgrade()===true,'original transaction schema for instance consumer bridge');
$terminationGuard=MAD4B_SCP_Database_Transaction_Guard::class;
$priorTerminationLease=null;
foreach(['commit','rollback'] as $terminationMode){
 $terminationLease=$terminationGuard::begin('fixture_termination_evidence',['outbox'],true);
 check(is_array($terminationLease)&&$terminationGuard::lease_is_current($terminationLease),'native exact transaction identity '.$terminationMode);
 check($terminationGuard::observe_lease_continuity($terminationLease)&&$terminationGuard::lease_termination_state($terminationLease)==='ACTIVE','native original marker observed '.$terminationMode);
 $invalidLease=$terminationLease;$invalidLease['scope']='different';
 check(!$terminationGuard::observe_lease_continuity($invalidLease)&&$terminationGuard::lease_termination_state($invalidLease)==='UNKNOWN','foreign transaction identity rejected '.$terminationMode);
 check($terminationGuard::$terminationMode($terminationLease)===true,'native exact termination '.$terminationMode);
 check(!$terminationGuard::lease_is_current($terminationLease)&&$terminationGuard::lease_termination_state($terminationLease)===strtoupper($terminationMode).'_VERIFIED','native exact termination evidence '.$terminationMode);
 if($priorTerminationLease!==null)check($terminationGuard::lease_termination_state($priorTerminationLease)==='UNKNOWN','overwritten process-local history is unknown');
 $priorTerminationLease=$terminationLease;
}

require_once '/package/includes/class-mad4b-scp-managed-skills-lease.php';
$skillsLease=MAD4B_SCP_Managed_Skills_Lease::class;
$skillsOption='mad4b_fixture_managed_lease';
$skillsOwner=$skillsLease::acquire($skillsOption,120);
check(is_string($skillsOwner),'native managed lease acquired');
$skillsRaw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$skillsOption));
$foreign=$skillsLease::release($skillsOption,'foreign-owner');
check($foreign['state']==='FOREIGN_GENERATION_PRESERVED'&&$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$skillsOption))===$skillsRaw,'native managed foreign release preserves physical row');
$released=$skillsLease::release($skillsOption,$skillsOwner);
check($released['state']==='LEASE_RELEASE_REPORTED'&&$released['cas_delete_reported']&&!$released['worker_termination_verified'],'native managed release reports CAS without termination claim');
check($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name=%s",$skillsOption))==0,'native managed lease physical row absent');
check($skillsLease::release($skillsOption,$skillsOwner)['state']==='NO_LEASE_RECORD_OBSERVED','native managed repeated release is observation only');

require_once '/package/includes/class-mad4b-scp-site-profile.php';
require_once '/package/includes/class-mad4b-scp-restore-epoch.php';
define('MAD4B_SCP_RESTORE_EPOCH_PATH','/tmp/fixture-restore-epoch/epoch.json');
$epochClass=MAD4B_SCP_Restore_Epoch::class;
check($epochClass::observe_existing_material()===null&&!file_exists(MAD4B_SCP_RESTORE_EPOCH_PATH),'epoch observation does not initialize missing material');
$siteClass=MAD4B_SCP_Site_Profile::class;
$env=$siteClass::current_environment();$origin=$siteClass::current_origin();
$profile=['contract'=>$siteClass::CONTRACT,'version'=>$siteClass::VERSION,'site_uuid'=>wp_generate_uuid4(),'revision'=>1,
 'environment'=>$env,'canonical_origin'=>$origin,'display_name'=>'Isolated epoch fixture','chatgpt_app_id'=>'',
 'oauth_user_ids'=>[$uid],'related_origins'=>[$env=>$origin],
 'features'=>['oauth'=>false,'skills'=>false,'write'=>false,'production_write_confirmed'=>false,'provider_isolation'=>false,'managed_runtime'=>false,'acceptance'=>false],
 'legacy_agent_slug'=>'','legacy_zero_touch'=>false,'created_at'=>gmdate('c'),'updated_at'=>gmdate('c')];
check(update_option($siteClass::OPTION,$profile,false),'isolated site profile stored');
$siteClass::reset_cache();
check($siteClass::origin_enrolled(),'isolated origin enrolled');
$epoch=$epochClass::material();explain($epoch);
check(is_array($epoch)&&$epoch['epoch']===1&&$epochClass::observe_existing_material()===$epoch,'physical epoch matches external record');
$epochRaw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$epochClass::OPTION));
$epochFile=file_get_contents(MAD4B_SCP_RESTORE_EPOCH_PATH);
$warmBinding=get_option($epochClass::OPTION);
$badBinding=$warmBinding;$badBinding['epoch']++;
check($wpdb->update($wpdb->options,['option_value'=>serialize($badBinding)],['option_name'=>$epochClass::OPTION])===1,'physical epoch drift injected without cache eviction');
// WP_INSTALLING can bypass the object cache. Model a stale option read
// explicitly, while the real MariaDB physical row remains changed.
$staleOption=static fn()=>$warmBinding;
add_filter('pre_option_'.$epochClass::OPTION,$staleOption);
try {
 check(get_option($epochClass::OPTION)===$warmBinding,'stale option read injected');
 check($epochClass::observe_existing_material()===null,'physical epoch mismatch refused despite stale option read');
} finally {remove_filter('pre_option_'.$epochClass::OPTION,$staleOption);}
check($wpdb->update($wpdb->options,['option_value'=>$epochRaw],['option_name'=>$epochClass::OPTION])===1,'physical epoch bytes restored');
check($epochClass::observe_existing_material()===$epoch,'restored physical epoch matches');
wp_set_current_user(0);
check($epochClass::observe_existing_material()===null,'epoch unauthorized observer denied');
wp_set_current_user($uid);
check(file_get_contents(MAD4B_SCP_RESTORE_EPOCH_PATH)===$epochFile,'epoch observation leaves external file unchanged');

 // Real same-connection replacement transaction; do not terminate a caller's work.
 foreach(['commit','rollback'] as $finish){
  $guard=MAD4B_SCP_Database_Transaction_Guard::class;
  $lease=$guard::begin('fixture_replaced_transaction',['outbox'],true);
  check(is_array($lease),'native owner lease before replacement '.$finish);
  check($wpdb->query('COMMIT')!==false&&$wpdb->query('START TRANSACTION')!==false,'native replacement transaction '.$finish);
  try{
   check($guard::transaction_state()===1,'native replacement open '.$finish);
   $observed=$guard::observe_owned_transaction($lease);
   check(is_wp_error($observed)&&$observed->get_error_code()==='mad4b_database_transaction_owned_state_lost','native continuity loss detected '.$finish);
   $result=$guard::$finish($lease);
   check(is_wp_error($result)&&$result->get_error_code()==='mad4b_database_transaction_'.$finish.'_state_lost','native replacement termination denied '.$finish);
   check($guard::transaction_state()===1,'native replacement transaction preserved '.$finish);
   check($guard::lease_termination_state($lease)==='UNKNOWN','replacement transaction never certifies termination '.$finish);
  }finally{$wpdb->query('ROLLBACK');}
 }

$combined=MAD4B_SCP_Resource_Dependencies::observe_derived_post_candidates((string)$tour,0);explain($combined);
check($combined['definition_observation']['consumers']===$derived['consumers']&&strlen($combined['instance_graph_sha256'])===64&&!$combined['effect_closure_verified'],'physical instance graph linked to native definition consumers');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_derived_post_candidates('9999999999',0)),'missing physical root cannot project consumers');
$fieldQueries=[];
foreach([
 'price'=>['post_type'=>['fixture_tours'],'meta_query'=>[['key'=>'fixture_price','compare'=>'>','value'=>'0']]],
 'order'=>['post_type'=>['fixture_tours'],'orderby'=>[['orderby'=>'meta_value_num','meta_key'=>'fixture_price','order'=>'ASC']]],
 'other'=>['post_type'=>['fixture_tours'],'meta_query'=>[['key'=>'fixture_other','compare'=>'EXISTS']]],
 'outside'=>['post_type'=>['fixture_rates'],'meta_query'=>[['key'=>'fixture_price','compare'=>'EXISTS']]]
] as $name=>$config){
 $fieldQueries[$name]=fixture_native_create('add-query',['general_settings'=>['name'=>'Impact '.$name,'query_type'=>'posts','posts'=>$config,'__dynamic_posts'=>[],'api_endpoint'=>false,'cache_query'=>$name==='order']]);
 $m->data->reset_raw_cache();
}
$fieldQueries['merged']=fixture_native_create('add-query',['general_settings'=>['name'=>'Impact merged','query_type'=>'merged-query','merged-query'=>['base_query_type'=>'posts','queries'=>[['_id'=>201,'query_id'=>$fieldQueries['price']],['_id'=>202,'query_id'=>$fieldQueries['other']]]],'__dynamic_merged-query'=>[],'api_endpoint'=>false,'cache_query'=>false]]);
$m->data->reset_raw_cache();
$impact=MAD4B_SCP_Resource_Dependencies::observe_post_meta_impact('mad4b/content-set-meta',(string)$tour,'fixture_price');explain($impact);
$impactRows=array_column($impact['definition_observation']['consumers'],null,'node');
$metaImpact=$impact['definition_observation']['meta_impact'];
check($impactRows['query:'.$fieldQueries['price']]['impact_priority']==='field_reference_candidate','exact field selector priority');
check($impactRows['query:'.$fieldQueries['order']]['impact_priority']==='field_reference_candidate'&&in_array($fieldQueries['order'],$metaImpact['configured_cached_query_ids'],true),'native meta orderby dependency priority');
check($impactRows['query:'.$fieldQueries['merged']]['impact_priority']==='field_reference_candidate','field priority propagates through native merged query');
check($impactRows['query:'.$fieldQueries['other']]['impact_priority']==='context_review','nonmatching field consumer retained for review');
check(in_array($fieldQueries['outside'],$metaImpact['field_reference_outside_type_projection'],true),'same key outside type projection retained separately');
check(!$impact['cache_invalidation_authorized']&&!$impact['effect_closure_verified'],'priority not invalidation or effect authority');
$del=MAD4B_SCP_Resource_Dependencies::observe_post_meta_impact('mad4b/content-delete-meta',(string)$tour,'fixture_price');explain($del);
check($del['definition_observation']===$impact['definition_observation'],'delete uses same observed field references');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_post_meta_impact('mad4b/content-update-post',(string)$tour,'fixture_price')),'unsupported operation not guessed');
$nativeImpact=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('jetengine/update-post-meta',['post_id'=>$tour,'field'=>'fixture_price']);explain($nativeImpact);
check($nativeImpact['definition_observation']===$impact['definition_observation'],'native JetEngine registration shares field impact without name allowlist');
check($nativeImpact['registered_impact_binding']['key_parameter']==='field'&&$impact['registered_impact_binding']['key_parameter']==='key','original selector binding preserved');

$overlap=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_dependency_overlap('jetengine/update-post-meta',['post_id'=>$tour,'field'=>'fixture_price'],'mad4b/content-set-meta',['post_id'=>$tour,'key'=>'fixture_other']);
check($overlap['state']==='CURRENT_DEPENDENCY_OVERLAP_OBSERVED'&&$overlap['same_resource']&&$overlap['shared_field_reference_query_count']>=1,'different registered fields share native merged query candidate');
check($overlap['left_impact_sha256']===hash('sha256',serialize($nativeImpact))&&!$overlap['historical_effect_verified']&&!$overlap['conflicts_excluded']&&!$overlap['authorizing'],'overlap bound to original observer without historical effect claim');
$disjoint=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_dependency_overlap('jetengine/update-post-meta',['post_id'=>$tour,'field'=>'fixture_price'],'mad4b/content-set-meta',['post_id'=>$rate,'key'=>'fixture_unreferenced']);
check($disjoint['state']==='CURRENT_DEPENDENCY_OVERLAP_OBSERVED'&&!$disjoint['same_resource']&&$disjoint['shared_field_reference_query_count']===0&&!$disjoint['conflicts_excluded'],'no shared field references is not proof of independence');
check(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_dependency_overlap('jetengine/get-post-meta',['post_id'=>$tour,'field'=>'fixture_price'],'mad4b/content-set-meta',['post_id'=>$tour,'key'=>'fixture_other'])['state']==='DEPENDENCY_OVERLAP_UNAVAILABLE','unregistered impact scope remains unavailable');

check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('jetengine/update-post-meta',['post_id'=>$tour,'key'=>'fixture_price'])),'incorrect native selector rejected');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('jetengine/get-post-meta',['post_id'=>$tour,'field'=>'fixture_price'])),'read-only operation not adopted');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('jetengine/update-post-meta',['post_id'=>$tour,'field'=>'fixture_price','value'=>'new'])),'mutation payload not accepted by read-only impact observer');
$seoQueries=[];
foreach(['title'=>'rank_math_title','description'=>'rank_math_description','robots'=>'rank_math_robots'] as $alias=>$key){
 $seoQueries[$alias]=fixture_native_create('add-query',['general_settings'=>['name'=>'SEO impact '.$alias,'query_type'=>'posts','posts'=>['post_type'=>['fixture_tours'],'meta_query'=>[['key'=>$key,'compare'=>'EXISTS']]],'__dynamic_posts'=>[],'api_endpoint'=>false,'cache_query'=>false]]);
 $m->data->reset_raw_cache();
}
$group=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('seo/update-meta',['post_id'=>$tour,'fields'=>['title','description']]);explain($group);
$gi=$group['definition_observation']['meta_impact'];
check($group['meta_keys']===['rank_math_description','rank_math_title']&&$group['registered_impact_binding']['field_map']['title']==='rank_math_title','group aliases resolve original provider map');
check(in_array($seoQueries['title'],$gi['field_reference_query_ids'],true)&&in_array($seoQueries['description'],$gi['field_reference_query_ids'],true),'group unions exact query references');
check(!in_array($seoQueries['robots'],$gi['field_reference_query_ids'],true)&&$gi['unmatched_consumers_retained'],'unselected group field not promoted');
check($gi['per_field_query_ids']['rank_math_title']===[$seoQueries['title']]&&$gi['per_field_query_ids']['rank_math_description']===[$seoQueries['description']],'per-field evidence preserved');
check(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('seo/update-meta',['post_id'=>$tour,'fields'=>['description','title']])===$group,'canonical group ordering');
foreach([['title','title'],['unknown'],['title'=>'new'],[]] as $bad)
 check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('seo/update-meta',['post_id'=>$tour,'fields'=>$bad])),'invalid group selector refused');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_post_meta_impact('seo/update-meta',(string)$tour,'rank_math_title')),'group contract cannot enter single-key path');
$oneGroup=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('seo/update-meta',['post_id'=>$tour,'fields'=>['title']]);explain($oneGroup);
check($oneGroup['meta_keys']===['rank_math_title']&&$oneGroup['definition_observation']['meta_impact']['per_field_query_ids']===['rank_math_title'=>[$seoQueries['title']]],'single selected group field retains group evidence shape');
check(!$group['authorizing']&&!$group['cache_invalidation_authorized'],'group remains observation only');
register_taxonomy('fixture_impact_tax',['fixture_tours'],['public'=>true]);
$ta=wp_insert_term('Impact A','fixture_impact_tax');explain($ta);
$tb=wp_insert_term('Impact B','fixture_impact_tax');explain($tb);
$tidA=(int)$ta['term_id'];$tidB=(int)$tb['term_id'];
$assigned=wp_set_object_terms($tour,[$tidA],'fixture_impact_tax');explain($assigned);
$select=['object_id'=>$tour,'taxonomy'=>'fixture_impact_tax','term_ids'=>[$tidB],'expected_term_ids'=>[$tidA],'append'=>false];
$membership=MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',$select);explain($membership);
check(count($membership['members'])===3&&$membership['candidate_additions']===[$tidB]&&$membership['candidate_removals']===[$tidA],'native replacement observes post and both term identities');
check(!$membership['authorizing']&&!$membership['count_effect_verified']&&!$membership['effect_closure_verified'],'membership proposal is not execution evidence');
check(in_array('taxonomy:fixture_impact_tax',$membership['definition_observation']['seed_declarations'],true),'taxonomy definition consumers included');
$add=MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',array_replace($select,['append'=>true]));explain($add);
check(count($add['proposed_term_ids'])===2&&$add['candidate_removals']===[],'append preserves existing membership');
$clear=MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',array_replace($select,['term_ids'=>[]]));explain($clear);
check($clear['candidate_removals']===[$tidA]&&$clear['proposed_term_ids']===[],'empty replacement observes removals');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',array_replace($select,['expected_term_ids'=>[]]))),'stale expected membership refused');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',array_replace($select,['term_ids'=>[999999999]]))),'missing proposed term refused');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_membership_impact('mad4b/taxonomy-set-object-terms',array_replace($select,['object_id'=>$rate]))),'wrong post type membership refused');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_meta_impact('mad4b/taxonomy-set-object-terms',['object_id'=>$tour,'key'=>'fixture_price'])),'membership contract not adopted as metadata');
check(wp_get_object_terms($tour,'fixture_impact_tax',['fields'=>'ids'])===[$tidA],'impact observer does not write membership');
wp_delete_term($tidA,'fixture_impact_tax');wp_delete_term($tidB,'fixture_impact_tax');unregister_taxonomy('fixture_impact_tax');
$createAbility='mad4b/content-create-post';
$future=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_impact($createAbility,['post_type'=>'fixture_tours']);explain($future);
check($future['resource_id']===null&&$future['binding']===null&&!$future['authorizing'],'future creation has no invented identity');
check(in_array('post_type:fixture_tours',$future['definition_observation']['seed_declarations'],true),'creation type projects native consumers');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_impact($createAbility,['post_type'=>'fixture_tours','post_title'=>'new'])),'creation observer refuses mutation payload');
$binding=hash('sha256','fixture-only-creation-binding');
$target=['kind'=>'post-create','post_type'=>'fixture_tours','binding'=>$binding];
$absent=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,$target);explain($absent);
check($absent['state']==='NO_EXACT_BINDING_ROW_OBSERVED'&&!$absent['absence_certified'],'no binding row is not certified absence');
$marker=MAD4B_SCP_Core_Content_Modeling_Adapter::POST_BINDING_META;
$created=wp_insert_post(['post_type'=>'fixture_tours','post_title'=>'Synthetic binding fixture','post_status'=>'draft','meta_input'=>[$marker=>$binding]],true);explain($created);
$seen=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,$target);explain($seen);
check($seen['state']==='EXACT_BINDING_ROW_OBSERVED'&&$seen['resource_id']===(string)$created&&!$seen['journal_target_verified'],'physical identity resolved without causal claim');
$original=(new MAD4B_SCP_Core_Content_Modeling_Adapter())->read_reversible_state($createAbility,$target);explain($original);
check($original['post_id']===$created,'original rollback reader agrees on fixture identity');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,array_replace($target,['post_type'=>'fixture_rates']))),'wrong destination type refused');
add_post_meta($created,$marker,hash('sha256','second-binding'));
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,$target)),'multiple binding values on same post refused');
delete_post_meta($created,$marker,hash('sha256','second-binding'));
$neighbor=wp_insert_post(['post_type'=>'fixture_rates','post_title'=>'Synthetic collision','post_status'=>'draft','meta_input'=>[$marker=>$binding]],true);explain($neighbor);
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,$target)),'same binding across destination types refused');
wp_delete_post($neighbor,true);wp_delete_post($created,true);
check(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($createAbility,$target)===$absent,'binding row no longer observed after fixture cleanup');
$termAbility='mad4b/taxonomy-create-term';
register_taxonomy('fixture_creation_tax',['fixture_tours'],['public'=>true]);
register_taxonomy('fixture_other_tax',['fixture_tours'],['public'=>true]);
$termFuture=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_impact($termAbility,['taxonomy'=>'fixture_creation_tax']);explain($termFuture);
check($termFuture['taxonomy']==='fixture_creation_tax'&&$termFuture['resource_id']===null&&$termFuture['binding']===null,'future term creation has no destination ID');
check(in_array('taxonomy:fixture_creation_tax',$termFuture['definition_observation']['seed_declarations'],true),'term creation projects taxonomy consumers');
$termBinding=hash('sha256','fixture-only-term-creation-binding');
$termTarget=['kind'=>'term-create','taxonomy'=>'fixture_creation_tax','binding'=>$termBinding];
$termAbsent=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,$termTarget);explain($termAbsent);
check($termAbsent['state']==='NO_EXACT_BINDING_ROW_OBSERVED'&&!$termAbsent['absence_certified'],'term absence is observation only');
$tc=wp_insert_term('Synthetic term binding','fixture_creation_tax');explain($tc);$tcid=(int)$tc['term_id'];
$termMarker=MAD4B_SCP_Core_Content_Modeling_Adapter::TERM_BINDING_META;
check(is_int(add_term_meta($tcid,$termMarker,$termBinding,true)),'native term binding metadata inserted');
$termSeen=MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,$termTarget);explain($termSeen);
check($termSeen['resource_id']===(string)$tcid&&$termSeen['state']==='EXACT_BINDING_ROW_OBSERVED'&&!$termSeen['journal_target_verified'],'term physical identity resolves exact binding');
$termOriginal=(new MAD4B_SCP_Core_Content_Modeling_Adapter())->read_reversible_state($termAbility,$termTarget);explain($termOriginal);
check($termOriginal['term_id']===$tcid,'original term rollback reader agrees');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,array_replace($termTarget,['taxonomy'=>'fixture_other_tax']))),'wrong destination taxonomy refused');
check(is_int(add_term_meta($tcid,$termMarker,hash('sha256','second-term-binding'))),'native second term binding inserted');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,$termTarget)),'multiple term binding values refused');
delete_term_meta($tcid,$termMarker,hash('sha256','second-term-binding'));
$tn=wp_insert_term('Synthetic collision','fixture_other_tax');explain($tn);$tnid=(int)$tn['term_id'];check(is_int(add_term_meta($tnid,$termMarker,$termBinding,true)),'native cross-taxonomy binding inserted');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,$termTarget)),'cross-taxonomy binding collision refused');
wp_delete_term($tnid,'fixture_other_tax');wp_delete_term($tcid,'fixture_creation_tax');
check(MAD4B_SCP_Resource_Dependencies::observe_registered_creation_identity($termAbility,$termTarget)===$termAbsent,'term binding absence restored in fixture');
unregister_taxonomy('fixture_creation_tax');unregister_taxonomy('fixture_other_tax');
$importer=new MAD4B_SCP_Full_Content_Operations_Adapter();
register_taxonomy('fixture_bundle_tax',['fixture_tours'],['public'=>true]);
$bt=wp_insert_term('Portable destination','fixture_bundle_tax',['slug'=>'portable-destination']);explain($bt);$btid=(int)$bt['term_id'];
$bundle=['contract'=>MAD4B_SCP_Full_Content_Operations_Adapter::EXPORT_CONTRACT,'source_home'=>'https://source.invalid','posts'=>[
 ['source_post_id'=>900001,'post_type'=>'fixture_tours','post_title'=>'Portable parent','terms'=>['fixture_bundle_tax'=>[['slug'=>'portable-destination']]]],
 ['source_post_id'=>900002,'source_parent_post_id'=>900001,'post_type'=>'fixture_tours','post_title'=>'Portable child','terms'=>['fixture_bundle_tax'=>[['slug'=>'portable-destination']]]]
]];
$plan=$importer->observe_portable_import_plan($bundle);explain($plan);
check($plan['items'][0]['destination_post_id']===null&&$plan['items'][1]['source_parent_post_id']===900001,'portable plan preserves source parent without destination IDs');
check($plan['items'][0]['destination_term_ids']===['fixture_bundle_tax'=>[$btid]],'native taxonomy slug resolves local term identity');
check(in_array('post_type:fixture_tours',$plan['definition_observation']['seed_declarations'],true)&&!$plan['authorizing'],'portable plan links original definition consumers');
$bad=$bundle;$bad['posts'][1]['source_parent_post_id']=999999;
check(is_wp_error($importer->observe_portable_import_plan($bad)),'unresolved source parent refused');
$bad=$bundle;$bad['posts'][0]['source_parent_post_id']=900002;
check(is_wp_error($importer->observe_portable_import_plan($bad)),'cyclic source parent refused');
$bad=$bundle;$bad['posts'][0]['terms']['fixture_bundle_tax'][0]['slug']='missing';
check(is_wp_error($importer->observe_portable_import_plan($bad)),'missing portable taxonomy reference refused');
$marker=MAD4B_SCP_Full_Content_Operations_Adapter::IMPORT_BINDING_META;$bind=hash('sha256','synthetic-portable-bundle');
$dest1=wp_insert_post(['post_type'=>'fixture_tours','post_title'=>'Synthetic parent','post_status'=>'draft','meta_input'=>[$marker=>$bind]],true);explain($dest1);
$dest2=wp_insert_post(['post_type'=>'fixture_tours','post_title'=>'Synthetic child','post_status'=>'draft','post_parent'=>$dest1,'meta_input'=>[$marker=>$bind]],true);explain($dest2);
foreach([$dest1,$dest2] as $dest)explain(wp_set_object_terms($dest,[$btid],'fixture_bundle_tax'));
$map=[900001=>$dest1,900002=>$dest2];
$obs=$importer->observe_portable_import_identity($bundle,'draft',$bind,$map);explain($obs);
check($obs['state']==='SUPPLIED_MAP_PHYSICAL_STRUCTURE_MATCH'&&$obs['members'][1]['destination_parent_id']===$dest1&&!$obs['source_map_verified'],'supplied map matches native group and remapped parent without provenance claim');
// Synthetic completed ledger row: fixture-only, no actual dispatch or approval.
$scope=hash('sha256','fixture-bundle-scope');$request=hash('sha256','fixture-bundle-request');
$ledger=MAD4B_SCP_Schema::tables()['idempotency'];
$storedResult=['contract'=>'mad4b.replay-result.v1','state'=>'completed','authorizing'=>false,'dispatch_result'=>[
 'contract'=>'mad4b.chatgpt-write-execute.v1','ability_name'=>'mad4b/content-import-bundle','mutation_performed'=>true,
 'result'=>['contract'=>MAD4B_SCP_Full_Content_Operations_Adapter::CONTRACT,'bundle_contract'=>$bundle['contract'],
 'status'=>'draft','verified'=>true,'reversible'=>true,'binding'=>$bind,'source_post_map'=>$map,'created_post_ids'=>[$dest1,$dest2],'count'=>2]
]];
$json=wp_json_encode($storedResult,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$resultSha=hash('sha256',$json);
$now=gmdate('Y-m-d H:i:s');
check($wpdb->insert($ledger,['scope_key'=>$scope,'idempotency_key'=>'preparation-replay-v1','request_sha256'=>$request,'claim_epoch'=>1,'status'=>'completed','result_json'=>$json,'result_sha256'=>$resultSha,'reconciliation_ref'=>'','expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'created_at'=>$now,'updated_at'=>$now])===1,'synthetic completed replay result stored');
$recorded=$importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,1,$resultSha);explain($recorded);
check($recorded['state']==='RECORDED_RESULT_STRUCTURE_MATCH'&&$recorded['physical_observation']['members'][0]['destination_post_id']===$dest1&&!$recorded['journal_target_verified'],'persisted map read without replaying import');
check(is_wp_error($importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,2,$resultSha)),'wrong claim epoch refused');
check(is_wp_error($importer->observe_recorded_portable_import($bundle,'draft',$scope,hash('sha256','wrong'),1,$resultSha)),'wrong request refused');
check(is_wp_error($importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,1,hash('sha256','wrong'))),'wrong result fingerprint refused');
$wpdb->update($ledger,['result_json'=>$json.' '],['scope_key'=>$scope]);
check(is_wp_error($importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,1,$resultSha)),'stored result byte drift refused');
$wpdb->update($ledger,['result_json'=>$json,'status'=>'pending'],['scope_key'=>$scope]);
check(is_wp_error($importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,1,$resultSha)),'pending ledger not replayed or claimed');

$pendingRead=static fn()=>MAD4B_SCP_Durable_Execution::observe_pending_claim($scope,'preparation-replay-v1',$request,1);
$pendingBefore=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$ledger} WHERE scope_key=%s",$scope),ARRAY_A);
$pending=$pendingRead();
check($pending['state']==='PENDING_CLAIM_OBSERVED'&&!$pending['authorizing']&&!$pending['execution_ready']&&strlen($pending['claim_row_sha256'])===64,'pending claim exact nonauthorizing observation');
check($pendingRead()===$pending,'pending observation stable');
check(MAD4B_SCP_Durable_Execution::observe_pending_claim($scope,'preparation-replay-v1',$request,2)['state']==='PENDING_CLAIM_UNAVAILABLE','pending wrong epoch denied');
check(MAD4B_SCP_Durable_Execution::observe_pending_claim($scope,'preparation-replay-v1',str_repeat('0',64),1)['state']==='PENDING_CLAIM_UNAVAILABLE','pending wrong request denied');
check($wpdb->get_row($wpdb->prepare("SELECT * FROM {$ledger} WHERE scope_key=%s",$scope),ARRAY_A)===$pendingBefore,'pending observation does not mutate claim');
$wpdb->update($ledger,['result_sha256'=>str_repeat('0',64)],['scope_key'=>$scope]);
check($pendingRead()['state']==='PENDING_CLAIM_UNAVAILABLE','pending corrupt result digest denied');
$wpdb->update($ledger,['result_sha256'=>$resultSha],['scope_key'=>$scope]);
check($wpdb->query('START TRANSACTION')!==false,'pending external transaction fixture starts');
try {
 check($pendingRead()['state']==='PENDING_CLAIM_UNAVAILABLE'&&MAD4B_SCP_Database_Transaction_Guard::transaction_state()===1,'pending observer preserves caller transaction');
} finally {$wpdb->query('ROLLBACK');}
wp_set_current_user(0);
check($pendingRead()['state']==='PENDING_CLAIM_UNAVAILABLE','pending unauthorized observer denied');
wp_set_current_user($uid);
$wpdb->update($ledger,['status'=>'completed'],['scope_key'=>$scope]);
check($pendingRead()['state']==='PENDING_CLAIM_UNAVAILABLE','completed claim not observed as pending');

check($importer->observe_recorded_portable_import($bundle,'draft',$scope,$request,1,$resultSha)===$recorded,'recorded map observation stable');

check(MAD4B_SCP_Replay_Policy::observe_completed_execution_receipt($scope,$request,1,$resultSha)['state']==='REPLAY_CANONICAL_RECEIPT_MISSING','existing completed replay result has no canonical receipt');
$receiptCandidate=$storedResult;$receiptCandidate['dispatch_result']['execution_receipt']=['ability'=>'mad4b/content-import-bundle','receipt_version'=>1,'authorizing'=>false,'stages'=>['readback_reconciliation'=>['status'=>'PASS']]];
$receiptJson=wp_json_encode($receiptCandidate,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$receiptResultSha=hash('sha256',$receiptJson);
$wpdb->update($ledger,['result_json'=>$receiptJson,'result_sha256'=>$receiptResultSha],['scope_key'=>$scope]);
$receiptRead=MAD4B_SCP_Durable_Execution::observe_completed_result($scope,MAD4B_SCP_Replay_Policy::DURABLE_KEY,$request,1,$receiptResultSha);explain($receiptRead);
check($receiptRead['result']===$receiptCandidate&&$receiptRead['result']['dispatch_result']['execution_receipt']['authorizing']===false,'existing durable result storage preserves typed receipt candidate exactly');
check(in_array(MAD4B_SCP_Replay_Policy::observe_completed_execution_receipt($scope,$request,1,$receiptResultSha)['state'],['REPLAY_RECEIPT_UNQUALIFIED','REPLAY_RECEIPT_SIGNATURE_UNVERIFIED'],true),'unsigned stored candidate does not become verified receipt');
check(MAD4B_SCP_Replay_Policy::observe_completed_execution_receipt($scope,$request,2,$receiptResultSha)['state']==='REPLAY_RECEIPT_UNAVAILABLE','wrong replay epoch cannot retrieve receipt candidate');
$wpdb->update($ledger,['result_json'=>$json,'result_sha256'=>$resultSha],['scope_key'=>$scope]);

// Isolated synthetic journal evidence, using native provider readback hashes.
$mutations=MAD4B_SCP_Schema::tables()['mutations'];
$mid=wp_generate_uuid4();$ability='mad4b/content-import-bundle';$restore=$importer->reversible_contract_for($ability);
update_post_meta($dest2,'fixture_parity_array',['a'=>[1,true],'b'=>'value']);
add_post_meta($dest2,'fixture_parity_multi','first');add_post_meta($dest2,'fixture_parity_multi','second');
$pre=['posts'=>[]];$postState=$importer->read_reversible_state($ability,['binding'=>$bind]);explain($postState);
$encode=static fn($v)=>wp_json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$preSha=hash('sha256',$encode($pre));$postSha=hash('sha256',$encode($postState));
$rollback=$encode(['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>$importer->id(),'ability'=>$ability,'restore_contract'=>$restore,'target'=>['binding'=>$bind],'state'=>$pre]);
check($wpdb->insert($mutations,['mutation_id'=>$mid,'request_id'=>'fixture-journal','server_id'=>'fixture','ability_name'=>$ability,'provider'=>'core','target_type'=>'content-import-bundle','target_id'=>$bind,'impact'=>'high','status'=>'verified','reversible'=>1,'before_sha256'=>$preSha,'after_sha256'=>$postSha,'rollback_payload'=>$rollback,'rollback_payload_sha256'=>hash('sha256',$rollback),'verification_code'=>'provider_readback_recorded','error_code'=>'','created_at'=>$now,'updated_at'=>$now])===1,'synthetic mutation journal fixture stored');
$storedResult['dispatch_result']['result']+=['mutation_id'=>$mid,'restore_contract'=>$restore,'before_sha256'=>$preSha,'after_sha256'=>$postSha,'post_fingerprints'=>$postState['posts']];
$jjson=$encode($storedResult);$jsha=hash('sha256',$jjson);
$wpdb->update($ledger,['result_json'=>$jjson,'result_sha256'=>$jsha],['scope_key'=>$scope]);
$readJournal=static fn()=>$importer->observe_journal_bound_portable_import($bundle,'draft',$scope,$request,1,$jsha);
$joined=$readJournal();explain($joined);
check($joined['mutation_journal_observation']['state']==='NATIVE_RECORDED_POSTIMAGE_MATCH'&&$joined['mutation_journal_observation']['journal_target_matched']&&!$joined['mutation_journal_observation']['physical_postimage_verified'],'durable result and native journal readback agree');
check($joined['mutation_journal_observation']['physical_fingerprint_state']==='PHYSICAL_FINGERPRINT_MATCH'&&$joined['mutation_journal_observation']['native_physical_fingerprint_match'],'same historical fingerprint matches ordinary physical post and metadata');
get_post($dest2);get_post_meta($dest2);
check($wpdb->update($wpdb->posts,['post_title'=>'Physical only drift'],['ID'=>$dest2])===1,'fixture direct database drift seeded');
$physicalDrift=$readJournal();explain($physicalDrift);
check($physicalDrift['mutation_journal_observation']['physical_fingerprint_state']==='PHYSICAL_FINGERPRINT_DRIFT','physical title drift detected without cache invalidation');
check(!$physicalDrift['mutation_journal_observation']['native_physical_fingerprint_match'],'stale native post cache distinguished from physical fingerprint');
$wpdb->update($wpdb->posts,['post_title'=>'Synthetic child'],['ID'=>$dest2]);
check($readJournal()===$joined,'physical restoration matches original fingerprints');
check(!$joined['authorizing']&&!$joined['effect_closure_verified']&&!$joined['source_map_verified'],'journal observation not execution admission or provenance');
$wpdb->update($mutations,['target_id'=>hash('sha256','other')],['mutation_id'=>$mid]);
check(is_wp_error($readJournal()),'journal target mismatch refused');
$wpdb->update($mutations,['target_id'=>$bind,'rollback_payload'=>$rollback.' '],['mutation_id'=>$mid]);
check(is_wp_error($readJournal()),'journal payload byte drift refused');
$wpdb->update($mutations,['rollback_payload'=>$rollback,'status'=>'undone'],['mutation_id'=>$mid]);
check(is_wp_error($readJournal()),'nonverified journal refused');
$wpdb->update($mutations,['status'=>'verified'],['mutation_id'=>$mid]);
explain(wp_update_post(['ID'=>$dest2,'post_title'=>'Changed after recorded result'],true));
$drift=$readJournal();explain($drift);
check($drift['mutation_journal_observation']['state']==='NATIVE_RECORDED_POSTIMAGE_DRIFT'&&!$drift['mutation_journal_observation']['native_state_matches'],'native title drift detected despite unchanged group structure');
explain(wp_update_post(['ID'=>$dest2,'post_title'=>'Synthetic child'],true));
check($drift['mutation_journal_observation']['physical_fingerprint_state']==='PHYSICAL_FINGERPRINT_DRIFT'&&$drift['mutation_journal_observation']['native_physical_fingerprint_match'],'native and physical agree on changed state');
check($readJournal()===$joined,'restored native readback matches recorded state');
$wpdb->delete($mutations,['mutation_id'=>$mid]);
check(is_wp_error($readJournal()),'missing mutation journal refused');
$wpdb->delete($ledger,['scope_key'=>$scope,'idempotency_key'=>'preparation-replay-v1']);
$original=$importer->read_reversible_state('mad4b/content-import-bundle',['binding'=>$bind]);explain($original);
$originalIds=array_map('intval',array_keys($original['posts']));sort($originalIds,SORT_NUMERIC);
$expectedIds=[$dest1,$dest2];sort($expectedIds,SORT_NUMERIC);
check($originalIds===$expectedIds,'original rollback group agrees with physical candidate membership');
$extra=wp_insert_post(['post_type'=>'fixture_rates','post_title'=>'Synthetic extra member','post_status'=>'draft','meta_input'=>[$marker=>$bind]],true);explain($extra);
check(is_wp_error($importer->observe_portable_import_identity($bundle,'draft',$bind,$map)),'extra bound destination member refused');
wp_delete_post($extra,true);
check(is_wp_error($importer->observe_portable_import_identity($bundle,'pending',$bind,$map)),'destination status drift refused');
check(is_wp_error($importer->observe_portable_import_identity($bundle,'draft',$bind,[900001=>$dest2,900002=>$dest1])),'swapped parent child map refused');
check(is_wp_error($importer->observe_portable_import_identity($bundle,'draft',$bind,[900001=>$dest1,900002=>$dest1])),'duplicate destination identity refused');
explain(wp_set_object_terms($dest2,[],'fixture_bundle_tax'));
check(is_wp_error($importer->observe_portable_import_identity($bundle,'draft',$bind,$map)),'destination term drift refused');
explain(wp_set_object_terms($dest2,[$btid],'fixture_bundle_tax'));
add_post_meta($dest2,$marker,hash('sha256','other-binding'));
check(is_wp_error($importer->observe_portable_import_identity($bundle,'draft',$bind,$map)),'multiple group markers on destination refused');
wp_delete_post($dest2,true);wp_delete_post($dest1,true);wp_delete_term($btid,'fixture_bundle_tax');unregister_taxonomy('fixture_bundle_tax');
$reviewBindings=MAD4B_SCP_Progressive_Operation_Discovery::observe_existing_resource_review_bindings();
$reviewNames=array_column($reviewBindings,'ability');
check(in_array('mad4b/content-set-meta',$reviewNames,true)&&in_array('mad4b/taxonomy-set-object-terms',$reviewNames,true),'review catalog references original existing resource selectors');
check(!in_array('mad4b/content-import-bundle',$reviewNames,true)&&!in_array('mad4b/content-create-post',$reviewNames,true)&&!in_array('mad4b/taxonomy-create-term',$reviewNames,true),'creation contracts not proposed for existing resource review');
check(count(array_filter($reviewBindings,static fn($r)=>$r['authorizing']||$r['repair_qualified']||$r['target_match_verified']))===0,'catalog references are type-level only');
require_once '/package/includes/class-mad4b-scp-dynamic-recovery.php';
$metaId=add_post_meta($tour,'fixture_exact_review','initial',true);
check(is_int($metaId),'exact field fixture row created');
$priorRow=MAD4B_SCP_Resource_Registry::observe_post_meta_row($tour,'fixture_exact_review',$metaId);
check($priorRow['state']==='PHYSICAL_ROW_SAMPLE_OBSERVED','original exact physical row observed');
$unchanged=MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($priorRow);
check($unchanged['state']==='OBSERVED_ROW_UNCHANGED'&&$unchanged['registered_field_references']===[],'unchanged exact row does not propose operation');
update_metadata_by_mid('post',$metaId,'changed');
$changedRow=MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($priorRow);
check($changedRow['state']==='EXACT_FIELD_SELECTOR_REVIEW'&&$changedRow['row_changed']&&!$changedRow['siblings_changed'],'exact physical field drift identified');
$refs=array_column($changedRow['registered_field_references'],null,'ability');
check(($refs['mad4b/content-set-meta']['identity_selectors']??null)===['post_id'=>$tour,'key'=>'fixture_exact_review']&&($refs['jetengine/update-post-meta']['identity_selectors']??null)===['post_id'=>$tour,'field'=>'fixture_exact_review'],'original selector mapping uses actual input parameter names');
check(!isset($refs['seo/update-meta'])&&!isset($refs['mad4b/taxonomy-set-object-terms'])&&$changedRow['exact_repair_operation']===null&&!$changedRow['desired_value_verified'],'unrelated selectors excluded and desired value not inferred');
$groupRefs=array_column(MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_review_bindings($tour,'rank_math_title'),null,'ability');
check(($groupRefs['seo/update-meta']['identity_selectors']??null)===['post_id'=>$tour,'fields'=>['title']],'registered fixed field group resolves exact alias');

$shapes=MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_input_shapes($tour,'fixture_exact_review');
$shapeBy=array_column($shapes['operations'],null,'ability');
check($shapes['state']==='REGISTERED_INPUT_SHAPES_OBSERVED'&&!$shapes['authorizing']&&!$shapes['execution_ready']&&!$shapes['value_semantics_verified'],'registered input shape observation remains descriptive');
check($shapeBy['jetengine/update-post-meta']['required_nonidentity_parameters']===['value']&&$shapeBy['jetengine/update-post-meta']['optional_nonidentity_parameters']===['allow_create','expected_sha256'],'JetEngine required and optional input shape read from actual registration');
check($shapeBy['mad4b/content-set-meta']['required_nonidentity_parameters']===['expected_exists','expected_sha256','value']&&$shapeBy['mad4b/content-delete-meta']['required_nonidentity_parameters']===['expected_exists','expected_sha256'],'core set and delete shapes remain distinct');
check($shapeBy['jetengine/update-post-meta']['registration_sha256']===$refs['jetengine/update-post-meta']['registration_sha256']&&!$shapeBy['jetengine/update-post-meta']['repair_input_generated'],'input shape bound to original registration without generating input');

$jeRoles=$shapeBy['jetengine/update-post-meta']['declared_input_roles'];$setRoles=$shapeBy['mad4b/content-set-meta']['declared_input_roles'];$deleteRoles=$shapeBy['mad4b/content-delete-meta']['declared_input_roles'];
check($jeRoles['effect']==='set'&&$jeRoles['value_parameter']==='value'&&$jeRoles['expected_value_sha256_parameter']==='expected_sha256'&&$jeRoles['create_parameter']==='allow_create'&&$jeRoles['existence_parameter']===null,'JetEngine source declares value hash and creation control roles');
check($setRoles['effect']==='set'&&$setRoles['existence_parameter']==='expected_exists'&&$setRoles['create_parameter']===null,'core set source declares existing state control');
check($deleteRoles['effect']==='delete'&&$deleteRoles['value_parameter']===null&&$deleteRoles['existence_parameter']==='expected_exists','core delete source declares distinct effect without desired value');
check($jeRoles['hash_contract']==='sha256_wp_json_encode_value'&&$setRoles['hash_contract']===$jeRoles['hash_contract']&&!$jeRoles['runtime_semantics_verified']&&!$jeRoles['authorizing'],'declared roles distinguish value hash from full journal state and do not imply authorization');
check(count(array_unique([$jeRoles['roles_sha256'],$setRoles['roles_sha256'],$deleteRoles['roles_sha256']]))===3,'role fingerprints bound to distinct original registrations');

$groupShapes=array_column(MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_input_shapes($tour,'rank_math_title')['operations'],null,'ability');
check($groupShapes['seo/update-meta']['selector_scope']==='fixed_key_group'&&$groupShapes['seo/update-meta']['identity_parameters']===['post_id','fields'],'group input shape explicitly distinguished from scalar');
check($groupShapes['seo/update-meta']['declared_input_roles']===null,'undeclared group effect not inferred from schema');
check(MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_input_shapes($tour,'fixture_exact_review')===$shapes,'registered input shape observation stable');
check(MAD4B_SCP_Progressive_Operation_Discovery::observe_meta_field_input_shapes($tour,'_protected')['operations']===[],'protected field input shape excluded');

check(MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($priorRow)===$changedRow,'exact field review stable');
$sibling=add_post_meta($tour,'fixture_exact_review','sibling');
$multi=MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($priorRow);
check($multi['state']==='MULTI_ROW_REVIEW_REQUIRED'&&$multi['siblings_changed']&&$multi['registered_field_references']===[],'single key operations not projected for multi row drift');
delete_metadata_by_mid('post',$sibling);
$tamperedRow=$priorRow;$tamperedRow['key']='fixture_preserved';
check(MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($tamperedRow)['state']==='SAMPLE_INVALID','altered historical sample refused');
delete_metadata_by_mid('post',$metaId);
check(MAD4B_SCP_Dynamic_Recovery::review_exact_meta_row($priorRow)['state']==='CURRENT_ROW_UNAVAILABLE','missing row not inferred as repairable deletion');
$parity=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_preserved');
check($parity['state']==='SCALAR_VALUE_MATCH'&&$parity['storage']==='wordpress_postmeta'&&!$parity['write_routing_verified'],'core native scalar parity observed without write claim');
check(strlen($parity['native_target_fingerprint'])===64&&$parity['native_target_fingerprint']!==MAD4B_SCP_Resource_Registry::observe_native_field_parity($rate,'fixture_preserved')['native_target_fingerprint'],'native scalar target identity distinct across resources');

$basis=MAD4B_SCP_Dynamic_Recovery::review_scalar_input_basis($tour,'fixture_preserved');
$coreRead=(new MAD4B_SCP_Full_Content_Operations_Adapter())->content_get_meta(['post_id'=>$tour,'key'=>'fixture_preserved']);explain($coreRead);
$jetRead=(new MAD4B_SCP_JetEngine_Adapter())->get_post_meta_value(['post_id'=>$tour,'field'=>'fixture_preserved']);explain($jetRead);
check($basis['state']==='SCALAR_INPUT_BASIS_OBSERVED'&&$basis['native_value_sha256']===$coreRead['sha256']&&$basis['native_value_sha256']===$jetRead['sha256']&&$basis['native_value_sha256']!==$basis['native_state_sha256'],'observed value hash agrees with both original readers and differs from journal state hash');
$basisBy=array_column($basis['operations'],null,'ability');
check(isset($basisBy['mad4b/content-set-meta'],$basisBy['jetengine/update-post-meta'])&&!isset($basisBy['mad4b/content-delete-meta'])&&$basis['observed_exists']===true,'only declared scalar set roles associated with existing state');
check($basisBy['mad4b/content-set-meta']['observed_existence_role']==='expected_exists'&&$basisBy['jetengine/update-post-meta']['creation_control_role']==='allow_create'&&!$basis['repair_input_generated']&&!$basis['desired_value_verified']&&!$basis['authorizing']&&!str_contains(serialize($basis),'Tour sentinel'),'state basis remains redacted and nonexecuting');
check(MAD4B_SCP_Dynamic_Recovery::review_scalar_input_basis($tour,'fixture_preserved')===$basis,'scalar input basis stable');

$virtual=static function($check,$id,$key,$single)use($tour){return $id===$tour&&$key==='fixture_preserved'?['virtual fixture']:$check;};
add_filter('get_post_metadata',$virtual,100,4);
try {
 $drift=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_preserved');
 check($drift['state']==='SCALAR_VALUE_DRIFT'&&!$drift['observed_scalar_match'],'native metadata filter drift detected');
 check(MAD4B_SCP_Dynamic_Recovery::review_scalar_input_basis($tour,'fixture_preserved')['state']==='SCALAR_VALUE_DRIFT','input basis refuses inconsistent native read');
} finally {remove_filter('get_post_metadata',$virtual,100);}
check(MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'_protected')['state']==='READBACK_UNAVAILABLE','protected metadata parity refused');
check(MAD4B_SCP_Dynamic_Recovery::review_scalar_input_basis($tour,'_protected')['operations']===[],'protected field input basis refused');
add_post_meta($tour,'fixture_parity_serialized',['value'=>'fixture'],true);
check(MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_parity_serialized')['state']==='NATIVE_SINGLE_SCALAR_UNAVAILABLE','non-scalar native projection not qualified');
delete_post_meta($tour,'fixture_parity_serialized');
$inventory=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($tour);
check($inventory['state']==='PHYSICAL_FIELD_INVENTORY_OBSERVED'&&isset($inventory['fields']['postmeta:fixture_preserved']),'ordinary field inventory needs only post ID');
add_post_meta($tour,'_fixture_inventory_protected','fixture-only');
add_post_meta($tour,'password','fixture-only');
$excludedInventory=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($tour);
check($excludedInventory['state']==='PHYSICAL_FIELD_INVENTORY_OBSERVED'&&!isset($excludedInventory['fields']['postmeta:_fixture_inventory_protected'],$excludedInventory['fields']['postmeta:password'])&&$excludedInventory['excluded_postmeta_rows']===$inventory['excluded_postmeta_rows']+2,'protected and sensitive fields excluded from inventory');
delete_post_meta($tour,'_fixture_inventory_protected');delete_post_meta($tour,'password');
check(MAD4B_SCP_Dynamic_Recovery::review_post_field_inventory($inventory)['changes']===[],'unchanged field inventory');
update_post_meta($tour,'fixture_preserved','fixture changed');
$changedParity=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_preserved');
check($changedParity['native_target_fingerprint']===$parity['native_target_fingerprint']&&$changedParity['native_state_sha256']!==$parity['native_state_sha256'],'native target fingerprint stable across value changes');
add_post_meta($tour,'fixture_new_inventory','new');
$invReview=MAD4B_SCP_Dynamic_Recovery::review_post_field_inventory($inventory);
check($invReview['state']==='FIELD_INVENTORY_REVIEW_PROJECTED'&&count($invReview['changes'])===2,'automatic field change and arrival discovered');
$by=array_column($invReview['changes'],null,'field');
check($by['fixture_preserved']['state']==='FIELD_STATE_CHANGED'&&count($by['fixture_preserved']['registered_field_references'])>0,'changed single core field linked to registered selectors');
check($by['fixture_new_inventory']['state']==='FIELD_NEWLY_OBSERVED'&&$by['fixture_new_inventory']['registered_field_references']===[],'new field not interpreted as desired creation');

$boundReview=MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($inventory,'fixture_preserved');
check($boundReview['state']==='STORAGE_BOUND_SELECTOR_REVIEW'&&$boundReview['storage']==='wordpress_postmeta'&&$boundReview['storage_row_identity_sha256']===$inventory['fields']['postmeta:fixture_preserved']['first_row_identity_sha256'],'ordinary field binds exact inventory and row identity');
check($boundReview['registered_field_references']===$by['fixture_preserved']['registered_field_references']&&!$boundReview['authorizing']&&!$boundReview['write_routing_verified']&&!$boundReview['desired_value_verified']&&$boundReview['exact_repair_operation']===null,'bound selectors remain advisory');
check(MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($inventory,'fixture_preserved')===$boundReview,'storage bound review stable');
check(MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($inventory,'fixture_new_inventory')['state']==='FIELD_NEWLY_OBSERVED','new field not qualified by storage review');
add_filter('get_post_metadata',$virtual,100,4);
try{check(MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($inventory,'fixture_preserved')['state']==='SCALAR_VALUE_DRIFT','storage bound review refuses virtual read drift');}finally{remove_filter('get_post_metadata',$virtual,100);}
add_post_meta($tour,'fixture_identity_replaced','before');
$activityIdentityBinding=['entity_id'=>(string)$tour,'profile'=>['post_type'=>get_post_type($tour),'meta_keys'=>['fixture_identity_replaced']]];
$activityIdentitySource=['field_bindings'=>['logical_field'=>['provider_field'=>'fixture_identity_replaced']]];
$activityIdentity=static fn()=>MAD4B_SCP_Activity_Sync_Runtime::observe_wordpress_storage_identity($activityIdentitySource,'logical_field',$activityIdentityBinding);
$firstActivityIdentity=$activityIdentity();
check($firstActivityIdentity['state']==='ACTIVITY_NATIVE_STORAGE_MATCH'&&$firstActivityIdentity['storage']==='wordpress_postmeta'&&$firstActivityIdentity['selector']==='fixture_identity_replaced','activity logical field matches registered native row through explicit selector');
check(!$firstActivityIdentity['authorizing']&&!$firstActivityIdentity['write_routing_verified']&&!$firstActivityIdentity['desired_value_verified']&&$activityIdentity()===$firstActivityIdentity,'activity storage identity stable and nonauthorizing');

$replaceIdentity=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_identity_replaced')['native_target_fingerprint'];
$replacePrior=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($tour);
delete_post_meta($tour,'fixture_identity_replaced');add_post_meta($tour,'fixture_identity_replaced','after');
check(MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_identity_replaced')['native_target_fingerprint']!==$replaceIdentity,'recreated row has a different native target fingerprint');
check(MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($replacePrior,'fixture_identity_replaced')['state']==='ROW_IDENTITY_MISMATCH','recreated ordinary row not treated as same physical target');
update_post_meta($tour,'fixture_identity_replaced','before');
$secondActivityIdentity=$activityIdentity();
check($secondActivityIdentity['state']==='ACTIVITY_NATIVE_STORAGE_MATCH'&&$secondActivityIdentity['value_revision']===$firstActivityIdentity['value_revision']&&$secondActivityIdentity['native_target_fingerprint']!==$firstActivityIdentity['native_target_fingerprint'],'activity review detects recreated row even when logical revision matches');
// Real SQL predicate and registry observation only: no authority stubs and no live data.
$casKey='fixture_activity_exact_cas';
$oldMid=add_post_meta($tour,$casKey,'Base',true);check(is_int($oldMid),'activity CAS synthetic row created');
$oldParity=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,$casKey);
$oldSample=MAD4B_SCP_Resource_Registry::observe_post_meta_row($tour,$casKey,$oldMid);
check($oldSample['state']==='PHYSICAL_ROW_SAMPLE_OBSERVED'&&$oldSample['row']['identity_sha256']===$oldParity['storage_row_identity_sha256'],'activity CAS real row sample matches approved parity identity');
delete_metadata_by_mid('post',$oldMid);$newMid=add_post_meta($tour,$casKey,'Base',true);
$newSample=MAD4B_SCP_Resource_Registry::observe_post_meta_row($tour,$casKey,$newMid);
check($newMid!==$oldMid&&$newSample['row']['identity_sha256']!==$oldSample['row']['identity_sha256'],'activity CAS recreated row differs despite equal bytes');
$cas=static function($mid,$postId,$key,$old,$new)use($wpdb){return $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_id = %d AND post_id = %d AND BINARY meta_key = BINARY %s AND BINARY meta_value = BINARY %s LIMIT 1",$new,$mid,$postId,$key,$old));};
check($cas($oldMid,$tour,$casKey,'Base','Changed')===0,'activity CAS stale row ID changes no row');
check($cas($newMid,$rate,$casKey,'Base','Changed')===0&&$cas($newMid,$tour,strtoupper($casKey),'Base','Changed')===0,'activity CAS wrong post and case-altered key change no row');
check($cas($newMid,$tour,$casKey,'base','Changed')===0,'activity CAS compares exact previous value bytes');
check($cas($newMid,$tour,$casKey,'Base','Changed')===1,'activity CAS exact SQL predicate changes one synthetic row');
wp_cache_delete($tour,'post_meta');
check(get_post_meta($tour,$casKey,true)==='Changed'&&MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,$casKey)['storage_row_identity_sha256']===$newSample['row']['identity_sha256'],'activity CAS readback preserves physical identity');
delete_metadata_by_mid('post',$newMid);


delete_post_meta($tour,'fixture_identity_replaced');

update_post_meta($tour,'fixture_preserved','Tour sentinel');delete_post_meta($tour,'fixture_new_inventory');
check((bool)wp_delete_post($listing,true),'remove only synthetic listing after consumer observation');

$schema=MAD4B_SCP_JetEngine_Definition_Schema::discover();explain($schema);
$cases=array(
    array('fixture_tours','fixture_queried_rates','checkbox','rates'),
    array('fixture_tours','fixture_extras','select','merged'),
    array('fixture_rates','fixture_related_tour','posts','merged')
);
$apply=static function($case,$fault=false)use($cpts,$queries,$schema,$j){
    list($slug,$field,$type,$q)=$case;
    $i=array('resource_kind'=>'post_type','resource_id'=>$cpts[$slug],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array($field),'settings'=>array('type'=>$type,'title'=>$field,'options_source'=>'query','query_id'=>$queries[$q]),'include_preflight'=>true);
    $r=MAD4B_SCP_JetEngine_Definition_Plan::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $seen=false;
    $inject=static function($res,$handler,$req)use($p,&$seen){if($req->get_route()===$p['native_preflight']['native_route']){$seen=!is_wp_error($res)&&!empty(rest_ensure_response($res)->get_data()['success']);return new WP_Error('fixture_fault','Injected failure',array('status'=>500));}return $res;};
    if($fault)add_filter('rest_request_after_callbacks',$inject,100,3);
    try{$x=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($i);}finally{if($fault)remove_filter('rest_request_after_callbacks',$inject,100);}
    if($fault){
        check(is_wp_error($x)&&$seen,'native callback before injected failure');
        $after=MAD4B_SCP_JetEngine_Definition_Plan::read($i);explain($after);
        check($after['definition_sha256']===$r['definition_sha256'],'failed binding rolled back exactly');
        return;
    }
    explain($x);
    $after=MAD4B_SCP_JetEngine_Definition_Plan::read($i);explain($after);
    $matches=array_values(array_filter($after['fields'],static fn($f)=>($f['name']??'')===$field));
    check(count($matches)===1&&($matches[0]['options_source']??null)==='query'&&(string)($matches[0]['query_id']??'')===$queries[$q],'native binding readback '.$field);
    return $x;
};
$first=$apply($cases[0]);check($first['changed'],'first phase committed');
$apply($cases[1],true);
foreach($cases as $case)$apply($case);
foreach($cases as $case){$x=$apply($case);check(!$x['changed']&&$x['verified'],'idempotent completed binding '.$case[1]);}
check($before_posts===$wpdb->get_results("SELECT * FROM {$wpdb->posts} ORDER BY ID",ARRAY_A),'all fixture posts preserved exactly');
check($before_meta===$wpdb->get_results("SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id",ARRAY_A),'all fixture postmeta preserved exactly');
$g=MAD4B_SCP_Resource_Dependencies::inspect(array('include_diagnostics'=>true));explain($g);
$expected=array('post_type:'.$cpts['fixture_tours'],'post_type:'.$cpts['fixture_rates']);
foreach($queries as $id)$expected[]='query:'.$id;sort($expected,SORT_STRING);
$found=false;foreach($g['cyclic_group_plans'] as $cycle)if($cycle['members']===$expected&&$cycle['hypothetical_base_order']['ordered_count']===6)$found=true;
check($found,'final graph retains all six cyclic resources');
$definitionValidator=new ReflectionMethod(MAD4B_SCP_Resource_Dependencies::class,'validate_definition_observation');
$definitionValidator->setAccessible(true);
$nativeDefinitions=array_values($m->data->get_raw());
$nativeNodes=[];
foreach($nativeDefinitions as $row)$nativeNodes['query:'.$row['id']]=['family'=>'query','definition_sha256'=>hash('sha256',serialize($row))];
check(count($nativeDefinitions)>1,'native definition drift fixture has multiple resources');
check($definitionValidator->invoke(null,'query',$nativeNodes,$nativeDefinitions)===$nativeDefinitions,'complete native definition observation accepted');
check($definitionValidator->invoke(null,'query',$nativeNodes,array_reverse($nativeDefinitions))===array_reverse($nativeDefinitions),'definition order does not invalidate membership');
$appeared=$nativeDefinitions;$new=$nativeDefinitions[0];$new['id']='999999999';$appeared[]=$new;
check(is_wp_error($definitionValidator->invoke(null,'query',$nativeNodes,$appeared)),'new native definition rejected');
$disappeared=$nativeDefinitions;array_pop($disappeared);
check(is_wp_error($definitionValidator->invoke(null,'query',$nativeNodes,$disappeared)),'missing native definition rejected');
$duplicate=$nativeDefinitions;$duplicate[]=$duplicate[0];
check(is_wp_error($definitionValidator->invoke(null,'query',$nativeNodes,$duplicate)),'duplicate native definition rejected');
$changed=$nativeDefinitions;$changed[0]['fixture_changed']=true;
check(is_wp_error($definitionValidator->invoke(null,'query',$nativeNodes,$changed)),'changed native definition rejected');
check(is_wp_error($definitionValidator->invoke(null,'query',$nativeNodes,null)),'unavailable native definition observation rejected');
check($definitionValidator->invoke(null,'query',[],[])===[],'empty native family remains valid');

$reviewProjection=MAD4B_SCP_Resource_Dependencies::reference_review_observation(['snapshot_sha256'=>$g['snapshot_sha256']]);
check(!is_wp_error($reviewProjection)&&$reviewProjection['snapshot_sha256']===$g['snapshot_sha256'],'reference projection shares exact graph digest');
check($reviewProjection['unresolved_references']===$g['unresolved_references']&&!$reviewProjection['authorizing'],'reference projection preserves unresolved edges and nonauthorizing status');
foreach($queries as $id)check(in_array('query',$reviewProjection['known_ids'][$id]??[],true),'reference index reuses native query identity '.$id);
foreach($cpts as $id)check(in_array('post_type',$reviewProjection['known_ids'][$id]??[],true),'reference index reuses native post type identity '.$id);
check(!isset($reviewProjection['order_summary'],$reviewProjection['group_plan_summary']),'reference projection omits unused graph ordering');
check(is_wp_error(MAD4B_SCP_Resource_Dependencies::reference_review_observation(['snapshot_sha256'=>str_repeat('0',64)])),'reference graph confirmation rejects stale snapshot');

$m->data->reset_raw_cache();$j->db->query_cache=array();$m->setup_queries();
foreach($queries as $name=>$id){
    $query=$m->get_query_by_id($id);
    check(is_object($query),'native runtime query registered '.$name);
    $items=$query->get_items();
    $ids=array_map(static fn($item)=>(int)($item->ID??0),(array)$items);
    $expected_id=$name==='rates'?$rate:$tour;
    check(count($ids)>0&&array_unique($ids)===array($expected_id),'native query results '.$name);
}

require_once '/package/includes/class-mad4b-scp-resource-registry.php';
$observed=MAD4B_SCP_Resource_Registry::discover();
explain($observed);
$families=array_column($observed['families'],null,'family');
foreach(['post_type','taxonomy','meta_box','query'] as $family){
 $m=$families[$family]['mutation_discovery']??[];
 check(($m['state']??null)==='LOADED_CANDIDATE_SYMBOLS_OBSERVED'&&!$m['transactional_writer_qualified']&&!$m['authorizing'],'actual JetEngine candidate writer symbols '.$family);
 echo 'MUTATION_FAMILY='.$family.' SYMBOLS='.$m['symbol_count'].PHP_EOL;
}
check($observed['registry_sha256']===MAD4B_SCP_Resource_Registry::discover()['registry_sha256'],'actual mutation discovery stable');
foreach(['post_type'=>'jet_post_types','taxonomy'=>'jet_taxonomies','query'=>'jet_post_types','meta_box'=>'options'] as $family=>$table){
 $o=$families[$family]['physical_storage_observation'];
 $mapped=array_column($o['targets'],null,'table');
 check(isset($mapped[$table])&&$mapped[$table]['state']==='TABLE_OBSERVED'&&$mapped[$table]['engine']==='innodb'&&!$o['mutation_effects_verified'],'actual mapped physical table '.$family);
}
check($families['meta_box']['physical_storage_observation']['targets'][0]['selector']['option_name']==='jet_engine_meta_boxes','native shared option identity');
foreach(['add-post-type','add-query'] as $route)
 check(isset($GLOBALS['fixture_mutation_tables'][$route][$wpdb->prefix.'jet_post_types']),'native DML trace matches declared table '.$route);
$trace=static function($sql){
 if(preg_match('/^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([a-zA-Z0-9_]+)`?/i',$sql,$m))$GLOBALS['fixture_meta_dml'][$m[1]]=true;
 return $sql;
};
add_filter('query',$trace);
try{$metaId=$j->meta_boxes->data->update_item_in_db(['id'=>'meta-fixture-observation','args'=>[],'meta_fields'=>[]]);}
finally{remove_filter('query',$trace);}
check($metaId==='meta-fixture-observation'&&isset($GLOBALS['fixture_meta_dml'][$wpdb->options]),'native meta box write trace matches options');
check(isset(get_option('jet_engine_meta_boxes')['meta-fixture-observation']),'native meta box option readback');
check($observed['registry_sha256']===MAD4B_SCP_Resource_Registry::discover()['registry_sha256'],'physical observation stable after fixture data write');
// Synthetic registered native instance stores. Only this disposable DB
// is changed; runtime discovery itself must issue no DDL or writes.
$module=\Jet_Engine\Modules\Custom_Content_Types\Module::instance();
if(!$module->manager)$module->init();
$manager=$module->manager;
$dir=$module->module_path('');
require_once $dir.'single-item-factory.php';
require_once $dir.'factory.php';
$factory=new \Jet_Engine\Modules\Custom_Content_Types\Factory(['slug'=>'fixture_rows','name'=>'Fixture rows','has_single'=>false],[],901);
$factory->db->create_table();
$manager->register_instance('fixture_rows',$factory);
require_once $j->relations->component_path('relation.php');
foreach([902=>false,903=>true] as $id=>$dedicated){
 $rel=new \Jet_Engine\Relations\Relation($id,['db_table'=>$dedicated,'parent_object'=>'posts::fixture_tours','child_object'=>'posts::fixture_rates','type'=>'many_to_many'],true);
 $rel->db->create_table();$rel->meta_db->create_table();
 $j->relations->add_active_relation($id,$rel);
}
require_once $j->cpt->component_path('custom-tables/db.php');
require_once $j->cpt->component_path('custom-tables/meta-storage.php');
$db=new \Jet_Engine\CPT\Custom_Tables\DB('fixture_custom_meta',['meta_ID'=>'bigint(20) NOT NULL AUTO_INCREMENT','object_ID'=>'bigint(20)','fixture_custom'=>'TEXT']);
$db->create_table();
$storage=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($db,'post','fixture_tours',['fixture_custom']);
$writes=0;
$watch=static function($sql)use(&$writes){if(preg_match('/^\s*(INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE|REPLACE)\b/i',$sql))++$writes;return $sql;};
add_filter('query',$watch);
try{$mapped=MAD4B_SCP_Resource_Registry::discover();}finally{remove_filter('query',$watch);}
explain($mapped);check($writes===0,'instance discovery performs no DML or DDL');
$rows=array_column($mapped['families'],null,'family');
$targets=static function($family,$role)use($rows){return array_values(array_filter($rows[$family]['physical_storage_observation']['targets'],static fn($t)=>$t['role']===$role));};
$cct=$targets('content_type','content_rows');
check(count($cct)===1&&$cct[0]['table']===substr($factory->db->table(),strlen($wpdb->prefix))&&$cct[0]['state']==='TABLE_OBSERVED','registered CCT instance storage resolved physically');
$edges=$targets('relation','relation_edges');$meta=$targets('relation','relation_metadata');
check(count($edges)===2&&count($meta)===2&&count(array_unique(array_column($edges,'table')))===2,'shared and dedicated relation row stores distinct');
foreach(array_merge($edges,$meta) as $t)check($t['state']==='TABLE_OBSERVED'&&$t['engine']==='innodb','relation instance table '.$t['table']);
$custom=$targets('post_type','custom_metadata_rows');
check(count($custom)===1&&$custom[0]['table']===substr($db->table(),strlen($wpdb->prefix))&&$custom[0]['state']==='TABLE_OBSERVED','registered custom metadata hook mapped to native table');
check(!$rows['content_type']['physical_storage_observation']['storage_closure_verified'],'instance observation does not certify mutation closure');

// Exercise the original JetEngine adapter on an existing native custom field.
// These are disposable fixture permissions, not changes to site policy.
if(!defined('MAD4B_SCP_DIR'))define('MAD4B_SCP_DIR','/package/');
require_once '/package/includes/class-mad4b-scp-audit.php';
$nativeAdapter=new MAD4B_SCP_JetEngine_Adapter();
$nativeAbility='jetengine/update-post-meta';
update_post_meta($tour,'fixture_custom','original custom value');
$activityCustomBinding=['entity_id'=>(string)$tour,'profile'=>['post_type'=>get_post_type($tour),'meta_keys'=>['fixture_custom']]];
$activityCustom=static fn()=>MAD4B_SCP_Activity_Sync_Runtime::observe_wordpress_storage_identity(['field_bindings'=>[]],'fixture_custom',$activityCustomBinding);
$activityCustomIdentity=$activityCustom();
check($activityCustomIdentity['state']==='ACTIVITY_NATIVE_STORAGE_MATCH'&&$activityCustomIdentity['storage']==='jetengine_custom_post_meta','activity reader dynamically recognizes JetEngine custom physical storage');

$customTargetBefore=MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_custom')['native_target_fingerprint'];
$physicalCustom=static fn()=> $wpdb->get_row($wpdb->prepare("SELECT * FROM {$db->table()} WHERE object_ID=%d",$tour),ARRAY_A);
$physicalCore=static fn()=> $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$tour),ARRAY_A);
$beforeCustom=$physicalCustom();$beforeCore=$physicalCore();
$customPrior=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($tour);
$cacheDependency=MAD4B_SCP_Resource_Registry::observe_custom_post_cache_dependency($tour,'fixture_custom');
check($cacheDependency['state']==='NATIVE_CUSTOM_KEY_CANDIDATE'&&$cacheDependency['object_key_candidates']===[['group'=>'jet_engine_custom_tables','key'=>$storage->get_cache_key($tour),'scope'=>'native_custom_metadata_object']],'native custom cache key derived from exact reviewed owner');
check($cacheDependency['storage_row_identity_sha256']===$customPrior['custom_storage_identity_sha256']&&!$cacheDependency['authorizing']&&!$cacheDependency['commit_verified']&&!$cacheDependency['coverage_complete'],'cache dependency bound to physical row identity without qualification');
check(MAD4B_SCP_Resource_Registry::observe_custom_post_cache_dependency($tour,'fixture_missing')['object_key_candidates']===[],'missing field does not project custom cache key');
require_once '/package/includes/class-mad4b-scp-cache-event-contract.php';
$qcd=MAD4B_SCP_Query_Cache_Dependencies::class;
$registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
$project=static fn($id,$type,$base,$cache=true)=>$qcd::project(['id'=>$id,'args'=>serialize(['query_type'=>$type,$type=>$base,'cache_query'=>$cache])],$registry);
$items=[$project(1,'custom-content-type',['content_type'=>'fixture_rows']),
        $project(2,'repeater',['source'=>'custom_content_type_field','custom_content_type_field'=>'fixture_rows__details']),
        $project(3,'custom-content-type',['content_type'=>'other_rows']),
        $project(4,'merged-query',['queries'=>[['query_id'=>1]]],false),
        $project(5,'merged-query',['queries'=>[['query_id'=>4]]])];
$event=MAD4B_SCP_Cache_Event_Contract::observe('jet-engine/custom-content-types/created-item/fixture_rows',[[],7]);
$impact=MAD4B_SCP_Cache_Event_Contract::preview($event,$items,[]);
check($impact['observed_query_ids']===['1','2','4','5']&&$impact['configured_cached_query_ids']===['1','2','5'],'CCT definition selectors and transitive merged queries');
check(!$impact['coverage_complete']&&!$impact['authorizing']&&!$impact['commit_verified'],'CCT dependency preview remains advisory');
$unknown=$project(6,'custom-content-type',['content_type'=>'%current_type%']);
check(in_array('cct_source_unresolved',$unknown['review'],true)&&!$unknown['dependencies'],'dynamic CCT type not guessed');

check(is_array($beforeCustom)&&$beforeCustom['fixture_custom']==='original custom value','adapter fixture native custom row seeded');
// Negative qualification: the native custom table hook ignores prev_value.
// This is evidence against using the existing hook as a conditional writer.
$coreProbe='fixture_cas_native_comparison';
add_post_meta($tour,$coreProbe,'current core value',true);
$coreAttempt=update_post_meta($tour,$coreProbe,'candidate core value','stale core value');
check($coreAttempt===false&&get_post_meta($tour,$coreProbe,true)==='current core value','core native metadata update rejects stale nonempty previous value');
delete_post_meta($tour,$coreProbe);
$customAttempt=update_post_meta($tour,'fixture_custom','candidate custom value','stale custom value');
check($customAttempt===true&&$physicalCustom()['fixture_custom']==='candidate custom value','JetEngine native hook ignores stale previous value: conditional writer not qualified');
check(get_post_meta($tour,'fixture_custom',true)==='candidate custom value','JetEngine native hook invalidates custom cache after unconditional change');
check($activityCustom()['native_target_fingerprint']===$customTargetBefore,'unconditional native custom write retains row identity but not CAS semantics');
update_post_meta($tour,'fixture_custom','original custom value');
check($physicalCustom()===$beforeCustom&&$physicalCore()===$beforeCore&&$activityCustom()===$activityCustomIdentity,'native CAS negative qualification restores synthetic fixture state');
// The native DB helper accepts a WHERE map, but returns no affected-row evidence.
$customMid=(int)$beforeCustom['meta_ID'];
$nativeWhere=['meta_ID'=>$customMid,'object_ID'=>$tour,'fixture_custom'=>'stale fixture value'];
$miss=$db->update(['fixture_custom'=>'candidate'], $nativeWhere);
check($miss===null&&$physicalCustom()===$beforeCustom,'native custom DB update does not report zero affected rows');
$nativeWhere['fixture_custom']='original custom value';
$hit=$db->update(['fixture_custom'=>'candidate'], $nativeWhere);
check($hit===null&&$physicalCustom()['fixture_custom']==='candidate','native custom DB update does not report successful affected row either');
check(get_post_meta($tour,'fixture_custom',true)==='original custom value','native DB helper alone leaves warmed metadata cache stale');
update_post_meta($tour,'fixture_custom','original custom value');
check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'native DB helper fixture restored by original metadata hook');
$indexes=$wpdb->get_results('SHOW INDEX FROM `'.$db->table().'`',ARRAY_A);
$lookup=array_values(array_filter($indexes,static fn($i)=>$i['Column_name']==='object_ID'&&(int)$i['Seq_in_index']===1));
check(count($lookup)===1&&(string)$lookup[0]['Non_unique']==='1','native custom schema has nonunique object lookup: cardinality cannot be assumed');
$writerReview=static fn()=>MAD4B_SCP_Resource_Registry::observe_scalar_writer_requirements($tour,'fixture_custom');
$customWriter=$writerReview();
check($customWriter['state']==='NATIVE_WRITER_REQUIREMENTS_OBSERVED'&&$customWriter['storage']==='jetengine_custom_post_meta'&&$customWriter['native_target_fingerprint']===$customTargetBefore,'writer requirements bound to actual custom storage identity');
check($customWriter['requirements']['cache_symbols_available']&&$customWriter['requirements']['cache_group']==='jet_engine_custom_tables'&&$customWriter['requirements']['row_cardinality_lock_required']&&!$customWriter['requirements']['unique_object_index_observed'],'writer requirements resolve native cache and nonunique cardinality');
check($customWriter['requirements']['range_lock_minimum_isolation']==='REPEATABLE READ','nonunique custom writer explicitly requires range-lock isolation');
check($writerReview()===$customWriter&&!$customWriter['authorizing']&&!$customWriter['execution_ready']&&!$customWriter['atomic_writer_certified']&&!$customWriter['cache_invalidation_certified'],'stable writer requirements are descriptive only');
check($customWriter['requirements']['core_shadow_range_lock_required']&&$customWriter['requirements']['post_identity_lock_required'],'writer discovery includes independent core shadow and post identity lock requirements');
check($customWriter['requirements']['object_key_candidates']===$cacheDependency['object_key_candidates'],'writer requirements reuse native reviewed cache dependency');
check($customWriter['requirements']['cache_dependency_state']==='EXACT_OBJECT_KEY_CANDIDATE'&&!$customWriter['requirements']['cache_dependency_coverage_complete'],'exact key candidate does not claim complete cache coverage');
$coreWriter=MAD4B_SCP_Resource_Registry::observe_scalar_writer_requirements($tour,'fixture_preserved');
check($coreWriter['state']==='NATIVE_WRITER_REQUIREMENTS_OBSERVED'&&$coreWriter['storage']==='wordpress_postmeta'&&$coreWriter['requirements']['cache_group']==='post_meta','same contract resolves ordinary metadata on custom-enabled CPT');
check($coreWriter['requirements']['object_key_candidates']===[['group'=>'post_meta','key'=>$tour,'scope'=>'native_metadata_object']],'core writer exact cache key candidate');
check($wpdb->query('ALTER TABLE `'.$db->table().'` ADD UNIQUE INDEX fixture_b49_unique_object (object_ID)')!==false,'fixture adds unique custom object index');
try{
 $uniqueWriter=$writerReview();
 check($uniqueWriter['requirements']['unique_object_index_observed']&&!$uniqueWriter['requirements']['row_cardinality_lock_required'],'unique custom object index observed');
 check($uniqueWriter['requirements']['core_shadow_range_lock_required']&&$uniqueWriter['requirements']['post_identity_lock_required']&&$uniqueWriter['requirements']['range_lock_minimum_isolation']==='REPEATABLE READ','unique custom index retains independent core shadow range requirement');
}finally{check($wpdb->query('ALTER TABLE `'.$db->table().'` DROP INDEX fixture_b49_unique_object')!==false,'fixture restores original index');}

check(MAD4B_SCP_Resource_Registry::observe_scalar_writer_requirements($tour,'fixture_missing_writer')['state']==='STORAGE_UNQUALIFIED','writer requirements refuse missing field');

// Isolated synthetic SQL predicate qualification, not a production executor.
$fixtureCustomCas=static function($mid,$oid,$previous,$next)use($wpdb,$db){
 return $wpdb->query($wpdb->prepare('UPDATE `'.$db->table().'` SET `fixture_custom`=%s WHERE `meta_ID`=%d AND `object_ID`=%d AND BINARY `fixture_custom`=BINARY %s LIMIT 1',$next,$mid,$oid,$previous));
};
check($fixtureCustomCas($customMid,$tour,'Original custom value','candidate')===0&&$physicalCustom()===$beforeCustom,'custom SQL CAS rejects case-only previous-value mismatch');
check($fixtureCustomCas($customMid,$rate,'original custom value','candidate')===0&&$physicalCustom()===$beforeCustom,'custom SQL CAS binds row and object together');
check($fixtureCustomCas($customMid,$tour,'original custom value','candidate')===1,'custom SQL CAS reports exact affected-row count');
check(get_post_meta($tour,'fixture_custom',true)==='original custom value','custom SQL write requires native cache invalidation');
$db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
check(get_post_meta($tour,'fixture_custom',true)==='candidate'&&$activityCustom()['native_target_fingerprint']===$customTargetBefore,'native cache invalidation restores logical and physical parity after custom CAS');
$actualCustom=$physicalCustom();$expectedCustom=$beforeCustom;$expectedCustom['fixture_custom']='candidate';
check($actualCustom===$expectedCustom&&$physicalCore()===$beforeCore,'custom CAS changes only the selected column and preserves core store');
update_post_meta($tour,'fixture_custom','original custom value');
check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'custom CAS synthetic state fully restored');
// Exercise the original transaction owner and a genuinely independent SQL connection.
// All writes are restricted to the synthetic fixture table and are rolled back.
$lockTable=$db->table();$lockReader=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$lockReader->suppress_errors(true);
check($lockReader->get_var('SELECT CONNECTION_ID()')!==$wpdb->get_var('SELECT CONNECTION_ID()'),'cardinality probe uses independent database connection');
check($lockReader->query('SET SESSION innodb_lock_wait_timeout=1')!==false,'cardinality probe has bounded lock wait');
$originalIsolation=strtoupper((string)$wpdb->get_var('SELECT @@session.tx_isolation'));
check(in_array($originalIsolation,['REPEATABLE-READ','READ-COMMITTED','READ-UNCOMMITTED','SERIALIZABLE'],true),'fixture isolation observed');
try {
 foreach(['REPEATABLE READ','READ COMMITTED'] as $isolation){
  check($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation)!==false,'fixture sets session isolation '.$isolation);
  $lease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_custom_cardinality',['outbox'],true);
  check(!is_wp_error($lease),'original transaction owner acquired '.$isolation);
  try {
   $locked=$wpdb->get_results($wpdb->prepare('SELECT meta_ID FROM `'.$lockTable.'` FORCE INDEX (`object_ID`) WHERE object_ID=%d FOR UPDATE',$tour),ARRAY_A);
   check(count($locked)===1&&(int)$locked[0]['meta_ID']===$customMid&&!is_wp_error(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)),'exact existing row locked '.$isolation);
   $blocked=$lockReader->query($lockReader->prepare('UPDATE `'.$lockTable.'` SET fixture_custom=%s WHERE meta_ID=%d','fixture contender',$customMid));
   check($blocked===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'independent existing row update blocked '.$isolation);
   check($lockReader->query('START TRANSACTION')!==false,'contender transaction starts '.$isolation);
   try {
    $duplicate=$lockReader->query($lockReader->prepare('INSERT INTO `'.$lockTable.'` (object_ID,fixture_custom) VALUES (%d,%s)',$tour,'fixture duplicate'));
    if($isolation==='REPEATABLE READ')check($duplicate===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'indexed range prevents same-object insertion at repeatable read');
    else check($duplicate===1,'read committed permits same-object insertion despite existing row lock');
   } finally { $lockReader->query('ROLLBACK'); }
  } finally {check(MAD4B_SCP_Database_Transaction_Guard::rollback($lease)===true,'original transaction owner releases locks '.$isolation);}
 }
 // The guard requests next-transaction isolation without changing the session default.
 $lease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_explicit_cardinality',['outbox'],true,'REPEATABLE READ');
 check(!is_wp_error($lease)&&$lease['requested_isolation']==='REPEATABLE READ','guard records explicit next-transaction isolation');
 try {
  check(strtoupper((string)$wpdb->get_var('SELECT @@session.tx_isolation'))==='READ-COMMITTED','explicit isolation preserves session default');
  $bad=$lease;$bad['requested_isolation']=null;
  check(is_wp_error(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($bad)),'altered isolation lease rejected');
  $read=MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta('fixture_tours:'.$tour,$lease,'fixture_custom',false,null,true);
  check(($read['range_lock_observation']['state']??null)==='INDEXED_LOCKING_READ_COMPLETED'&&$read['range_lock_observation']['storage_row_identity_sha256']===$activityCustomIdentity['storage_row_identity_sha256']&&!$read['range_lock_observation']['authorizing'],'registry locks discovered index and binds original row identity');
  check($read['range_lock_observation']['core_shadow_absent_under_lock']&&$read['range_lock_observation']['post_identity_locking_read'],'custom locking read protects resource and core metadata namespace');
  $postBlocked=$lockReader->query($lockReader->prepare("UPDATE {$wpdb->posts} SET post_type=%s WHERE ID=%d",'fixture_rates',$tour));
  check($postBlocked===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'competing resource type change blocked');
  check($lockReader->query('START TRANSACTION')!==false,'core shadow contender starts');
  try {
   $shadow=$lockReader->query($lockReader->prepare("INSERT INTO {$wpdb->postmeta} (post_id,meta_key,meta_value) VALUES (%d,%s,%s)",$tour,'FIXTURE_CUSTOM','fixture shadow'));
   check($shadow===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'competing core shadow insert blocked during custom lock');
  } finally {$lockReader->query('ROLLBACK');}

  $blocked=$lockReader->query($lockReader->prepare('UPDATE `'.$lockTable.'` SET fixture_custom=%s WHERE meta_ID=%d','fixture contender',$customMid));
  check($blocked===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'registry locking read blocks competing row update');
  check($lockReader->query('START TRANSACTION')!==false,'explicit isolation contender begins');
  try {
   $dup=$lockReader->query($lockReader->prepare('INSERT INTO `'.$lockTable.'` (object_ID,fixture_custom) VALUES (%d,%s)',$tour,'fixture duplicate'));
   check($dup===false&&stripos($lockReader->last_error,'lock wait timeout')!==false,'registry locking read prevents duplicate insert under explicit isolation');
  } finally {$lockReader->query('ROLLBACK');}
 } finally {check(MAD4B_SCP_Database_Transaction_Guard::rollback($lease)===true,'explicit guard rollback releases lock');}
 check($wpdb->insert($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom','meta_value'=>'fixture shadow'])===1,'existing core shadow fixture created');
 $shadowMid=$wpdb->insert_id;
 $lease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_shadow_cardinality',['outbox'],true,'REPEATABLE READ');
 check(!is_wp_error($lease),'shadow review transaction begins');
 try {
  $shadowReview=MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta('fixture_tours:'.$tour,$lease,'fixture_custom',false,null,true);
  check(!isset($shadowReview['range_lock_observation']),'existing overlapping core storage refuses locking qualification');
 } finally {check(MAD4B_SCP_Database_Transaction_Guard::rollback($lease)===true,'shadow review transaction rolled back');}
 check($wpdb->delete($wpdb->postmeta,['meta_id'=>$shadowMid])===1,'synthetic shadow removed');
 wp_cache_delete($tour,'post_meta');

 $lease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_default_cardinality',['outbox'],true);
 check(!is_wp_error($lease),'default transaction still available');
 try {
  $unqualified=MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta('fixture_tours:'.$tour,$lease,'fixture_custom',false,null,true);
  check(!isset($unqualified['range_lock_observation']),'registry refuses lock qualification without explicit isolation');
 } finally {check(MAD4B_SCP_Database_Transaction_Guard::rollback($lease)===true,'default guard rollback verified');}
 // Synthetic end-to-end transaction qualification. No production writer registration.
 $lockedRead=static function($lease,$value)use($tour){return MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta('fixture_tours:'.$tour,$lease,'fixture_custom',true,['key'=>'fixture_custom','value'=>$value],true);};
 $independentValue=static fn()=> $lockReader->get_var($lockReader->prepare('SELECT fixture_custom FROM `'.$lockTable.'` WHERE meta_ID=%d',$customMid));
 foreach(['rollback','commit'] as $finish){
  $lease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_custom_cas_'.$finish,['outbox'],true,'REPEATABLE READ');
  check(!is_wp_error($lease),'transactional custom CAS begins '.$finish);
  $closed=false;
  try {
   $pre=$lockedRead($lease,'original custom value');
   check(($pre['scalar_parity']??false)===true&&($pre['range_lock_observation']['storage_row_identity_sha256']??null)===$activityCustomIdentity['storage_row_identity_sha256'],'transactional custom CAS binds approved value and row '.$finish);
   check($fixtureCustomCas($customMid,$tour,'stale value','candidate')===0,'transactional custom CAS rejects stale value '.$finish);
   check($fixtureCustomCas($customMid,$tour,'original custom value','candidate')===1,'transactional custom CAS writes exactly one row '.$finish);
   $post=$lockedRead($lease,'candidate');
   check(($post['scalar_parity']??false)===true&&($post['range_lock_observation']['storage_row_identity_sha256']??null)===$pre['range_lock_observation']['storage_row_identity_sha256'],'transactional custom CAS verifies locked readback '.$finish);
   check($independentValue()==='original custom value','uncommitted custom CAS invisible to independent reader '.$finish);
   $result=$finish==='commit'?MAD4B_SCP_Database_Transaction_Guard::commit($lease):MAD4B_SCP_Database_Transaction_Guard::rollback($lease);
   $closed=true;check($result===true,'transactional custom CAS closes '.$finish);
  } finally {if(!$closed)MAD4B_SCP_Database_Transaction_Guard::rollback($lease);}
  check($independentValue()===($finish==='commit'?'candidate':'original custom value'),'independent read verifies transaction outcome '.$finish);
 }
 check(get_post_meta($tour,'fixture_custom',true)==='original custom value','committed custom CAS requires native cache refresh');
 $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
 check(get_post_meta($tour,'fixture_custom',true)==='candidate'&&$activityCustom()['native_target_fingerprint']===$customTargetBefore,'postcommit native read matches independent committed value and identity');
 $expectedCustom=$beforeCustom;$expectedCustom['fixture_custom']='candidate';
 check($physicalCustom()===$expectedCustom&&$physicalCore()===$beforeCore,'transactional custom CAS preserves other columns and core store');
 update_post_meta($tour,'fixture_custom','original custom value');
 check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'transactional custom CAS fixture restored');
} finally {
 $wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL '.str_replace('-',' ',$originalIsolation));
 $lockReader->close();
}
check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'cardinality contention probe preserves fixture data and identity');




$nativeInput=['post_id'=>$tour,'field'=>'fixture_custom','value'=>'updated custom value','expected_sha256'=>hash('sha256',wp_json_encode('original custom value'))];
check($nativeAdapter->can_edit_post($nativeInput),'original adapter permission callback accepts fixture administrator');
$denied=$nativeAdapter->capture_reversible_state($nativeAbility,$nativeInput);
check(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_jetengine_field_policy_denied'&&$physicalCustom()===$beforeCustom,'original field policy denies unapproved custom field capture');
$allowFixture=static fn($allow,$key,$id)=>$allow||($key==='fixture_custom'&&$id===$tour);
add_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10,3);
try {
 $saved=$nativeAdapter->capture_reversible_state($nativeAbility,$nativeInput);explain($saved);
 check($saved['state']===['exists'=>true,'value'=>'original custom value'],'adapter captures existing custom value with original contract');

 $storagePreimage=MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($nativeAbility,$saved);
 check(is_array($storagePreimage)&&$storagePreimage['storage']==='jetengine_custom_post_meta'&&$storagePreimage['storage_row_identity_sha256']===$customPrior['custom_storage_identity_sha256']&&$storagePreimage['inventory_observation_sha256']===$customPrior['observation_sha256'],'prospective preimage binds current custom row and inventory');
 check($storagePreimage['native_state_sha256']===hash('sha256',$encode($saved['state']))&&!$storagePreimage['snapshot_certified']&&!str_contains(serialize($storagePreimage),'original custom value'),'prospective storage receipt binds original native state without raw value');
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($nativeAbility,$saved)===$storagePreimage,'prospective storage receipt stable');
 $continuity=static fn($e)=>MAD4B_SCP_Reversible_Adapter_Mutations::scalar_preimage_continuity($nativeAbility,$saved,$e);
 check($continuity($storagePreimage),'journal scalar preimage matches exact native target before dispatch');
 $lockedReview=static fn($lease,$e,$snapshot)=>MAD4B_SCP_Reversible_Adapter_Mutations::observe_locked_custom_preimage($nativeAbility,$snapshot,$e,$lease);
 $lockedLease=MAD4B_SCP_Database_Transaction_Guard::begin('fixture_locked_preimage',['outbox'],true,'REPEATABLE READ');
 check(!is_wp_error($lockedLease),'locked preimage fixture obtains original guard lease');
 try {
  $verified=$lockedReview($lockedLease,$storagePreimage,$saved);
  check($verified['state']==='LOCKED_CUSTOM_PREIMAGE_MATCH'&&$verified['preimage_sha256']===$storagePreimage['evidence_sha256']&&$verified['resource_identity_sha256']===$storagePreimage['resource_identity_sha256']&&!$verified['authorizing']&&!$verified['execution_ready'],'locked preimage matches durable exact identity and remains nonauthorizing');
  $alteredLease=$lockedLease;$alteredLease['requested_isolation']=null;
  check($lockedReview($alteredLease,$storagePreimage,$saved)['state']==='LOCKED_PREIMAGE_UNQUALIFIED','locked preimage refuses mismatched lease');
  $alteredEvidence=$storagePreimage;$alteredEvidence['storage_row_identity_sha256']=str_repeat('f',64);
  check($lockedReview($lockedLease,$alteredEvidence,$saved)['state']==='LOCKED_PREIMAGE_UNQUALIFIED','locked preimage refuses altered digest material');
  unset($alteredEvidence['evidence_sha256']);$alteredEvidence['evidence_sha256']=hash('sha256',serialize($alteredEvidence));
  check($lockedReview($lockedLease,$alteredEvidence,$saved)['state']==='LOCKED_PREIMAGE_UNQUALIFIED','locked preimage refuses different row even with consistent digest');
  $alteredSnapshot=$saved;$alteredSnapshot['target']['field']='fixture_preserved';
  check($lockedReview($lockedLease,$storagePreimage,$alteredSnapshot)['state']==='LOCKED_PREIMAGE_UNQUALIFIED','locked preimage refuses different registered selector');
  check($fixtureCustomCas($customMid,$tour,'original custom value','fixture locked change')===1,'locked preimage fixture changes exact row inside transaction');
  check($lockedReview($lockedLease,$storagePreimage,$saved)['state']==='LOCKED_PREIMAGE_UNQUALIFIED','locked preimage refuses changed value under same row identity');
 }finally{check(MAD4B_SCP_Database_Transaction_Guard::rollback($lockedLease)===true,'locked preimage fixture rolls back');}
 check($lockedReview($lockedLease,$storagePreimage,$saved)['state']==='LOCKED_PREIMAGE_UNQUALIFIED'&&$physicalCustom()===$beforeCustom,'closed lease cannot qualify preimage and fixture is restored');
 // Test the private primitive only on the disposable fixture's existing policy-approved field.
 // This is not a provider certification or an authorized MCP dispatch test.
 $primitive=new ReflectionMethod($nativeAdapter,'write_locked_custom_scalar');
 $candidateInput=$nativeInput;$candidateInput['value']='fixture transactional writer';
 $staleCandidate=$candidateInput;$staleCandidate['expected_sha256']=str_repeat('a',64);
 $refused=$primitive->invoke($nativeAdapter,$tour,'fixture_custom','original custom value',$staleCandidate,$storagePreimage);
 check(is_wp_error($refused)&&$physicalCustom()===$beforeCustom,'transactional primitive refuses stale expected value');
 $wrongIdentity=$storagePreimage;$wrongIdentity['storage_row_identity_sha256']=str_repeat('f',64);
 unset($wrongIdentity['evidence_sha256']);$wrongIdentity['evidence_sha256']=hash('sha256',serialize($wrongIdentity));
 $refused=$primitive->invoke($nativeAdapter,$tour,'fixture_custom','original custom value',$candidateInput,$wrongIdentity);
 check(is_wp_error($refused)&&$physicalCustom()===$beforeCustom,'transactional primitive refuses different physical identity');

 $unknownHook=static fn($result)=>$result;
 add_filter('update_post_metadata',$unknownHook,20,1);
 try {
  $refused=$primitive->invoke($nativeAdapter,$tour,'fixture_custom','original custom value',$candidateInput,$storagePreimage);
  check(is_wp_error($refused)&&$physicalCustom()===$beforeCustom,'transactional primitive refuses unknown native metadata interceptor');
 } finally {remove_filter('update_post_metadata',$unknownHook,20);}
 $cacheChild=static function($mode,$expected)use($tour){
  if(!is_file('/fixture-wp/cache-child.php'))return;
  $proc=proc_open([PHP_BINARY,'/fixture-wp/cache-child.php',(string)$tour,$expected,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  if(!is_resource($proc))throw new RuntimeException('fixture cache child failed to start');
  $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
  echo $stdout;if($code!==0)throw new RuntimeException('fixture cache child failed '.$stderr);
 };
 $cacheChild('warm','original custom value');
 $hookEvents=[];
 $listener=static function($mid,$pid,$key,$value)use(&$hookEvents,$tour,$wpdb){if($pid===$tour&&$key==='fixture_custom')$hookEvents[]=[$value,MAD4B_SCP_Database_Transaction_Guard::transaction_state()];};
 add_action('updated_post_meta',$listener,10,4);
 try {
  $result=$primitive->invoke($nativeAdapter,$tour,'fixture_custom','original custom value',$candidateInput,$storagePreimage);
  explain($result);
  check($result===true&&get_post_meta($tour,'fixture_custom',true)===$candidateInput['value'],'transactional primitive commits original native field with exact readback');
  $expected=$beforeCustom;$expected['fixture_custom']=$candidateInput['value'];
  check($physicalCustom()===$expected&&$physicalCore()===$beforeCore,'transactional primitive preserves all other physical columns');
  check($hookEvents===[[$candidateInput['value'],0]],'transactional primitive emits native updated hook after commit only');
  $cacheChild('verify',$candidateInput['value']);
 } finally {remove_action('updated_post_meta',$listener,10);update_post_meta($tour,'fixture_custom','original custom value');}
 check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'transactional primitive fixture restored');
 if(is_file('/fixture-wp/cache-child.php')){
  // Inject only the exact custom cache deletion failure. The real shared cache
  // and database remain available for independent verification.
  $nativeCache=$GLOBALS['wp_object_cache'];$cacheKey=$storage->get_cache_key($tour);
  $faultCache=new class($nativeCache,$cacheKey){
   public $failures=0;
   private $native; private $key; public function __construct($native,$key){$this->native=$native;$this->key=$key;}
   public function get($key,$group='default',$force=false,&$found=null){return $this->native->get($key,$group,$force,$found);}
   public function delete($key,$group='default'){
    if($key===$this->key&&$group==='jet_engine_custom_tables'){++$this->failures;return false;}
    return $this->native->delete($key,$group);
   }
   public function __call($method,$args){return $this->native->$method(...$args);}
   public function __get($key){return $this->native->$key;}
   public function __isset($key){return isset($this->native->$key);}
  };
  $hookEvents=[];add_action('updated_post_meta',$listener,10,4);
  $GLOBALS['wp_object_cache']=$faultCache;
  try{
   $faultResult=$primitive->invoke($nativeAdapter,$tour,'fixture_custom','original custom value',$candidateInput,$storagePreimage);
   check(is_wp_error($faultResult)&&$faultResult->get_error_code()==='mad4b_jetengine_native_cache_delivery_uncertain'&&$faultCache->failures===1,'cache delete failure is explicitly uncertain after commit');
   $faultData=$faultResult->get_error_data();
   check($faultData['database_commit_confirmed']===true&&!$faultData['cache_delivery_confirmed']&&!$faultData['native_hooks_delivered']&&$faultData['reconciliation_required']&&!$faultData['blind_retry_allowed'],'cache delivery uncertainty is distinct from database commit');
   check($physicalCustom()['fixture_custom']===$candidateInput['value']&&$hookEvents===[],'cache failure preserves committed value and defers hooks');
  }finally{$GLOBALS['wp_object_cache']=$nativeCache;remove_action('updated_post_meta',$listener,10);}
  $cacheChild('stale','original custom value');
  require_once '/package/includes/class-mad4b-scp-object-cache-diagnostics.php';
  $customAbsence=static fn()=>MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($tour,$storage);
  $present=$customAbsence();
  check($present['state']==='KEY_PRESENT'&&!$present['backend_absence_observed'],'native custom cache observer refuses stale present key');
  $wrong=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($rate,$storage);
  check(!$wrong['backend_absence_observed'],'native custom cache observer rejects mismatched owner type');

  // Finalize only a synthetic journal row through the original failure handler.
  $faultMutation=wp_generate_uuid4();$faultBefore=hash('sha256',$encode($saved['state']));
  $faultPayload=$encode(['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>$nativeAdapter->id(),'ability'=>$nativeAbility,'restore_contract'=>$nativeAdapter->reversible_contract_for($nativeAbility),'target'=>$saved['target'],'state'=>$saved['state'],'storage_preimage'=>$storagePreimage]);
  $faultJournal=['mutation_id'=>$faultMutation,'request_id'=>'fixture-cache-fault','server_id'=>'fixture','ability_name'=>$nativeAbility,'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'impact'=>'high','status'=>'executing','reversible'=>1,'before_sha256'=>$faultBefore,'after_sha256'=>'','rollback_payload'=>$faultPayload,'rollback_payload_sha256'=>hash('sha256',$faultPayload),'verification_code'=>'','error_code'=>'','created_at'=>$now,'updated_at'=>$now];
  check($wpdb->insert($mutations,$faultJournal)===1,'cache fault journal fixture persisted');
  check($nativeAdapter->read_reversible_state($nativeAbility,$saved['target'])===$saved['state'],'native journal readback is demonstrably stale after commit');
  $finalizer=new ReflectionMethod('MAD4B_SCP_Reversible_Adapter_Mutations','finalize_provider_failure');
  $classified=$finalizer->invoke(null,$nativeAdapter,$nativeAbility,$nativeAdapter->provider_key(),$faultMutation,$saved,$faultBefore,$faultResult,$faultResult->get_error_code());
  $faultRecord=MAD4B_SCP_Mutation_Manager::get($faultMutation);
  check(is_wp_error($classified)&&$classified->get_error_code()===$faultResult->get_error_code()&&$faultRecord['status']==='verification_failed'&&$faultRecord['verification_code']==='native_cache_delivery_unconfirmed','cache fault retained as durable uncertain journal outcome');
  check($faultRecord['after_sha256']===''&&!MAD4B_SCP_Reversible_Adapter_Mutations::can_undo_record($faultRecord),'cache fault does not promote stale readback to undo evidence');
  $faultEvidence=$classified->get_error_data()['mad4b_mutation_evidence'];
  check(!$faultEvidence['restore_available']&&!$faultEvidence['blind_retry_allowed']&&!$faultEvidence['postcondition_recovery']['retry_reclaim_eligible']&&$faultEvidence['postcondition_recovery']['reconciliation_required'],'cache fault journal requires reconciliation without retry or restore');
  check($physicalCustom()['fixture_custom']===$candidateInput['value'],'failure journal classification does not replay committed write');
  check($wpdb->delete($mutations,['mutation_id'=>$faultMutation])===1,'synthetic fault journal removed after qualification');

  $db->reset_found_items_cache();
  check(wp_cache_delete($cacheKey,'jet_engine_custom_tables')===true,'fixture repairs exact stale cache key without replaying write');
  $absent=$customAbsence();
  check($absent['state']==='NATIVE_ABSENCE_OBSERVED'&&$absent['backend_absence_observed']&&!$absent['authorizing']&&!$absent['provider_receipt_verified'],'native custom cache absence confirmed by exact provider read');
  check(wp_cache_delete($cacheKey,'jet_engine_custom_tables')===false&&$customAbsence()['backend_absence_observed'],'already absent custom key supports idempotent invalidation evidence');

  wp_cache_delete($tour,'post_meta');
  $cacheChild('verify',$candidateInput['value']);
  update_post_meta($tour,'fixture_custom','original custom value');
  check($physicalCustom()===$beforeCustom&&$activityCustom()===$activityCustomIdentity,'cache delivery fault fixture restored');
 }



 $altered=$storagePreimage;$altered['storage_row_identity_sha256']=str_repeat('f',64);
 check(!$continuity($altered),'journal preimage rejects altered row evidence');
 add_post_meta($tour,'fixture_unrelated_preimage','unrelated',true);
 check($continuity($storagePreimage),'journal preimage ignores unrelated inventory drift');
 delete_post_meta($tour,'fixture_unrelated_preimage');
 update_post_meta($tour,'fixture_custom','changed before dispatch');
 check(!$continuity($storagePreimage),'journal preimage refuses native value drift');
 update_post_meta($tour,'fixture_custom','original custom value');
 check($continuity($storagePreimage),'journal preimage matches restored value on original row');
 $coreKey='fixture_preimage_recreated';
 $mid=add_post_meta($tour,$coreKey,'same scalar',true);
 $coreSnapshot=['target'=>['post_id'=>$tour,'field'=>$coreKey],'state'=>['exists'=>true,'value'=>'same scalar']];
 $corePre=MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($nativeAbility,$coreSnapshot);
 check(is_array($corePre)&&MAD4B_SCP_Reversible_Adapter_Mutations::scalar_preimage_continuity($nativeAbility,$coreSnapshot,$corePre),'journal preimage binds core row through registered selector');
 delete_metadata_by_mid('post',$mid);$newMid=add_post_meta($tour,$coreKey,'same scalar',true);
 check($newMid!==$mid&&!MAD4B_SCP_Reversible_Adapter_Mutations::scalar_preimage_continuity($nativeAbility,$coreSnapshot,$corePre),'journal preimage rejects same-value replacement before dispatch');
 delete_metadata_by_mid('post',$newMid);


 $envelope=MAD4B_SCP_Reversible_Adapter_Mutations::encode_rollback_envelope($nativeAdapter,$nativeAbility,$saved);explain($envelope);
 $envelopeDecoded=json_decode($envelope,true);
 check($envelopeDecoded['storage_preimage']===$storagePreimage&&$envelopeDecoded['state']===$saved['state']&&$envelopeDecoded['target']===$saved['target'],'original rollback encoder persists storage preimage with unchanged target and state');
 check(MAD4B_SCP_Reversible_Adapter_Mutations::encode_rollback_envelope($nativeAdapter,$nativeAbility,$saved)===$envelope,'original rollback envelope stable');
 $legacySnapshot=$saved;$legacySnapshot['state']['value']=['fixture'];
 $legacyEnvelope=MAD4B_SCP_Reversible_Adapter_Mutations::encode_rollback_envelope($nativeAdapter,$nativeAbility,$legacySnapshot);explain($legacyEnvelope);
 check(!isset(json_decode($legacyEnvelope,true)['storage_preimage'])&&json_decode($legacyEnvelope,true)['state']===$legacySnapshot['state'],'non-scalar legacy envelope remains compatible');
 $oversizedSnapshot=$saved;$oversizedSnapshot['state']['value']=str_repeat('a',262145);
 check(is_wp_error(MAD4B_SCP_Reversible_Adapter_Mutations::encode_rollback_envelope($nativeAdapter,$nativeAbility,$oversizedSnapshot)),'rollback byte limit preserved');

 $wrongSaved=$saved;$wrongSaved['state']['value']='not the current value';
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($nativeAbility,$wrongSaved)===null,'prospective receipt refuses mismatched native state');
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage('fixture/unregistered',$saved)===null,'prospective receipt refuses unregistered ability');
 $wpdb->insert($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom','meta_value'=>'shadow']);
 check($activityCustom()['state']!=='ACTIVITY_NATIVE_STORAGE_MATCH','activity review refuses overlapping core and custom storage');
 check($writerReview()['state']==='STORAGE_UNQUALIFIED','writer requirements refuse overlapping native stores');
 check(!$continuity($storagePreimage),'journal preimage refuses overlapping native stores');
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($nativeAbility,$saved)===null,'prospective receipt refuses overlapping stores');
 $wpdb->delete($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom']);

 $stale=$nativeInput;$stale['expected_sha256']=str_repeat('0',64);
 $rejected=$nativeAdapter->update_post_meta_value($stale);
 check(is_wp_error($rejected)&&$rejected->get_error_code()==='mad4b_jetengine_stale_meta'&&$physicalCustom()===$beforeCustom&&$physicalCore()===$beforeCore,'adapter stale custom update rejected without physical mutation');
 $updated=$nativeAdapter->update_post_meta_value($nativeInput);explain($updated);
 $afterExpected=$beforeCustom;$afterExpected['fixture_custom']='updated custom value';
 check($updated['value']==='updated custom value'&&$physicalCustom()===$afterExpected&&$physicalCore()===$beforeCore,'adapter writes only exact custom column preserving core and row identity');
 check($nativeAdapter->read_reversible_state($nativeAbility,$saved['target'])===['exists'=>true,'value'=>'updated custom value'],'adapter native reversible readback matches custom postimage');
 check(MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_custom')['state']==='SCALAR_VALUE_MATCH','adapter custom postimage matches physical observation');
 check(MAD4B_SCP_Resource_Registry::observe_native_field_parity($tour,'fixture_custom')['native_target_fingerprint']===$customTargetBefore&&$customTargetBefore!==$parity['native_target_fingerprint'],'custom row target stable across native write and distinct from core metadata');

 $customBasis=MAD4B_SCP_Dynamic_Recovery::review_scalar_input_basis($tour,'fixture_custom');
 check($customBasis['state']==='SCALAR_INPUT_BASIS_OBSERVED'&&$customBasis['storage']==='jetengine_custom_post_meta'&&$customBasis['native_value_sha256']===$nativeAdapter->get_post_meta_value(['post_id'=>$tour,'field'=>'fixture_custom'])['sha256']&&!$customBasis['write_routing_verified'],'custom field input basis agrees with native provider without selecting writer');


 $customReview=MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($customPrior,'fixture_custom');
 check($customReview['state']==='STORAGE_BOUND_SELECTOR_REVIEW'&&$customReview['storage']==='jetengine_custom_post_meta'&&$customReview['storage_row_identity_sha256']===$customPrior['custom_storage_identity_sha256'],'custom field binds exact native storage identity');
 check(in_array($nativeAbility,array_column($customReview['registered_field_references'],'ability'),true)&&!$customReview['write_routing_verified']&&!$customReview['execution_ready'],'custom selectors discovered dynamically without writer admission');

 $metaMutation=wp_generate_uuid4();$target=$saved['target'];$metaState=$saved['state'];
 $metaBeforeSha=hash('sha256',$encode($metaState));$metaAfterSha=hash('sha256',$encode(['exists'=>true,'value'=>'updated custom value']));
 $metaPayload=$encode(['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>$nativeAdapter->id(),'ability'=>$nativeAbility,'restore_contract'=>$nativeAdapter->reversible_contract_for($nativeAbility),'target'=>$target,'state'=>$metaState]);
 $metaJournal=['mutation_id'=>$metaMutation,'request_id'=>'fixture-meta-journal','server_id'=>'fixture','ability_name'=>$nativeAbility,'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'impact'=>'high','status'=>'verified','reversible'=>1,'before_sha256'=>$metaBeforeSha,'after_sha256'=>$metaAfterSha,'rollback_payload'=>$metaPayload,'rollback_payload_sha256'=>hash('sha256',$metaPayload),'verification_code'=>'provider_readback_recorded','error_code'=>'','created_at'=>$now,'updated_at'=>$now];
 check($wpdb->insert($mutations,$metaJournal)===1,'scalar preimage fixture mutation journal stored');
 $observePreimage=static fn()=>MAD4B_SCP_Reversible_Adapter_Mutations::observe_recorded_scalar_preimage($nativeAdapter,$nativeAbility,$metaMutation,$saved['target_type'],$saved['target_id'],$target);
 $metaEvidence=$observePreimage();
 check($metaEvidence['state']==='RECORDED_SCALAR_PREIMAGE_MATCHED'&&$metaEvidence['recorded_before_sha256']===$metaBeforeSha,'original mutation journal scalar preimage verified');
 check(!$metaEvidence['desired_value_verified']&&!$metaEvidence['authorizing']&&!$metaEvidence['historical_storage_identity_verified']&&!str_contains(serialize($metaEvidence),'original custom value'),'recorded scalar evidence does not disclose value or imply historical physical identity');
 check($observePreimage()===$metaEvidence,'scalar journal evidence stable');

 $wpdb->update($mutations,['rollback_payload'=>$envelope,'rollback_payload_sha256'=>hash('sha256',$envelope)],['mutation_id'=>$metaMutation]);
 check(MAD4B_SCP_Reversible_Adapter_Mutations::can_undo_record(MAD4B_SCP_Mutation_Manager::get($metaMutation))&&$observePreimage()['state']==='RECORDED_SCALAR_PREIMAGE_MATCHED','extended stored rollback envelope compatible with original decoder');

 $joinedStorage=$observePreimage();
 check($joinedStorage['recorded_storage_identity_matches']===true&&$joinedStorage['storage_row_identity_sha256']===$customReview['storage_row_identity_sha256']&&$joinedStorage['recorded_field_state_sha256']===$customReview['prior_field_state_sha256'],'historical recorded identity matches current physical row and prior field digest');
 check(!$joinedStorage['historical_storage_identity_verified']&&!$joinedStorage['desired_value_verified']&&!$joinedStorage['authorizing'],'local journal match does not certify historical authenticity or desired repair');
 $badEnvelope=$envelopeDecoded;$badEnvelope['storage_preimage']['storage_row_identity_sha256']=str_repeat('0',64);
 $badJson=$encode($badEnvelope);$wpdb->update($mutations,['rollback_payload'=>$badJson,'rollback_payload_sha256'=>hash('sha256',$badJson)],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='RECORDED_STORAGE_EVIDENCE_MISMATCH','inner storage evidence digest corruption refused even with updated outer digest');
 $badReceipt=$badEnvelope['storage_preimage'];unset($badReceipt['evidence_sha256']);$badReceipt['evidence_sha256']=hash('sha256',serialize($badReceipt));$badEnvelope['storage_preimage']=$badReceipt;
 $badJson=$encode($badEnvelope);$wpdb->update($mutations,['rollback_payload'=>$badJson,'rollback_payload_sha256'=>hash('sha256',$badJson)],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='RECORDED_STORAGE_EVIDENCE_MISMATCH','self-consistent but wrong physical identity refused');
 $wpdb->update($mutations,['rollback_payload'=>$envelope,'rollback_payload_sha256'=>hash('sha256',$envelope)],['mutation_id'=>$metaMutation]);
 $wpdb->insert($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom','meta_value'=>'shadow']);
 check($observePreimage()['state']==='RECORDED_STORAGE_EVIDENCE_MISMATCH','historical storage join refuses current overlapping stores');
 $wpdb->delete($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom']);
 check($observePreimage()===$joinedStorage,'historical identity match restored after removing fixture overlap');

 $auditReview=static fn()=>MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_journal_audit($nativeAdapter,$nativeAbility,$metaMutation,$saved['target_type'],$saved['target_id'],$target);
 check($auditReview()['state']==='AUDIT_RECEIPT_UNAVAILABLE','storage bound journal without audit receipt remains unqualified');

 $jointReview=static fn()=>MAD4B_SCP_Dynamic_Recovery::review_scalar_journal_input_basis($customPrior,'fixture_custom',$nativeAdapter,$nativeAbility,$metaMutation,$saved['target_type'],$saved['target_id'],$target);
 check($jointReview()['state']==='AUDIT_RECEIPT_UNAVAILABLE','joined input basis requires original audit receipt');

 require_once '/package/includes/class-mad4b-scp-structural-redaction.php';
 $summary=['mutation_id'=>$metaMutation,'ability'=>$nativeAbility,'adapter'=>$nativeAdapter->id(),'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'before_sha256'=>$metaBeforeSha,'after_sha256'=>$metaAfterSha,'journal_envelope_sha256'=>hash('sha256',$envelope)];
 $entry=MAD4B_SCP_Audit::record('mad4b/reversible-adapter-verified',$summary);explain($entry);
 check($entry['summary']===$summary&&MAD4B_SCP_Audit::verify_chain(),'original audit append preserves exact journal digest and verifies chain');
 $auditBefore=MAD4B_SCP_Audit::storage_status();
 check(false!==$wpdb->query('START TRANSACTION'),'audit external transaction fixture starts');
 try {
  $denied=MAD4B_SCP_Audit::record('fixture/unregistered_transaction',['scope'=>'fixture']);
  check(is_wp_error($denied)&&$denied->get_error_code()==='mad4b_audit_unrecognized_transaction','audit refuses implicit transaction replacement');
  check(MAD4B_SCP_Database_Transaction_Guard::transaction_state()===1,'audit preserves caller transaction');
 } finally { $wpdb->query('ROLLBACK'); }
 check(MAD4B_SCP_Audit::storage_status()===$auditBefore,'denied audit leaves committed chain unchanged');


 $scope=MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($entry['summary']);
 check(is_array($scope)&&$scope['post_id']===$tour&&$scope['field']==='fixture_custom'&&$scope['registration_sha256']===$storagePreimage['registration_sha256']&&!$scope['effect_scope_verified']&&!$scope['authorizing'],'journal scope resolves actual registered scalar selectors without certifying effects');
 check(!str_contains(serialize($scope),'original custom value')&&MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($summary)===$scope,'journal scope stable and excludes historical value');
 $wrongScope=$summary;$wrongScope['journal_envelope_sha256']=str_repeat('0',64);
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($wrongScope)===null,'journal scope refuses mismatched envelope digest');
 $wrongScope=$summary;$wrongScope['target_id']=$tour.':another_field';
 check(MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($wrongScope)===null,'journal scope refuses mismatched declared target');

 $joinedAudit=$auditReview();
 check($joinedAudit['state']==='LOCAL_JOURNAL_AND_AUDIT_MATCH'&&$joinedAudit['audit_receipt_sha256']===$entry['entry_hash']&&!$joinedAudit['external_anchor_verified']&&!$joinedAudit['desired_value_verified']&&!$joinedAudit['authorizing'],'exact stored envelope joined to original local audit chain without external trust claim');
 check($auditReview()===$joinedAudit,'journal audit join stable');

 $joint=$jointReview();
 check($joint['state']==='LOCAL_HISTORICAL_INPUT_BASIS_MATCH'&&$joint['historical_state_sha256']===$metaBeforeSha&&$joint['current_state_sha256']===$metaAfterSha&&$joint['current_value_sha256']===$customBasis['native_value_sha256'],'historical and current semantic input basis joined through exact original evidence');
 check($joint['field_review_sha256']===$customReview['review_sha256']&&$joint['input_basis_sha256']===$customBasis['review_sha256']&&$joint['audit_review_sha256']===$joinedAudit['review_sha256'],'joined basis binds all original reviews');
 check(!$joint['authorizing']&&!$joint['execution_ready']&&!$joint['desired_value_verified']&&!$joint['external_anchor_verified']&&!$joint['later_mutation_conflicts_excluded']&&!$joint['repair_input_generated']&&!str_contains(serialize($joint),'original custom value'),'joined review is advisory and excludes raw historical value');
 check($jointReview()===$joint,'joined historical input basis stable');
 check($joint['native_target_fingerprint']===$customTargetBefore,'historical join carries exact native target fingerprint');
 $missingManaged=MAD4B_SCP_Dynamic_Recovery::review_scalar_managed_history($customPrior,'fixture_custom',$nativeAdapter,$nativeAbility,$metaMutation,$saved['target_type'],$saved['target_id'],$target,[],[]);
 check($missingManaged['state']==='MANAGED_BASELINE_UNAVAILABLE'&&!$missingManaged['desired_value_verified']&&!$missingManaged['execution_ready'],'history alone cannot qualify managed state');
 check($joint['receipt_sequence']===$entry['sequence']&&$joint['audit_head_sequence']===$entry['sequence']&&$joint['later_audit_event_count']===0&&!$joint['later_audit_review_required']&&!$joint['later_mutation_conflicts_excluded'],'empty audit suffix is not proof of conflict exclusion');
 check(MAD4B_SCP_Dynamic_Recovery::review_scalar_journal_input_basis($customPrior,'fixture_custom',$nativeAdapter,$nativeAbility,$metaMutation,$saved['target_type'],$saved['target_id'],['post_id'=>$tour,'field'=>'another_field'])['state']==='REGISTERED_SET_TARGET_MISMATCH','joined basis refuses different registered target');

 $otherEnvelope=$envelopeDecoded;$otherEnvelope['storage_preimage']['inventory_observation_sha256']=str_repeat('a',64);$receipt=$otherEnvelope['storage_preimage'];unset($receipt['evidence_sha256']);$receipt['evidence_sha256']=hash('sha256',serialize($receipt));$otherEnvelope['storage_preimage']=$receipt;
 $otherJson=$encode($otherEnvelope);$wpdb->update($mutations,['rollback_payload'=>$otherJson,'rollback_payload_sha256'=>hash('sha256',$otherJson)],['mutation_id'=>$metaMutation]);
 check($auditReview()['state']==='AUDIT_RECEIPT_MISMATCH','self-consistent altered journal envelope cannot match original audit receipt');
 check($jointReview()['state']==='HISTORICAL_INPUT_BASIS_MISMATCH','joined basis rejects different historical inventory digest');
 $wpdb->update($mutations,['rollback_payload'=>$envelope,'rollback_payload_sha256'=>hash('sha256',$envelope)],['mutation_id'=>$metaMutation]);
 $auditTable=MAD4B_SCP_Schema::tables()['audit_events'];
 $auditRow=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$auditTable} WHERE event_id=%s",$entry['event_id']),ARRAY_A);
 $checkpointBefore=MAD4B_SCP_Audit::observe_verified_chain_head();
 check($checkpointBefore['state']==='LOCAL_AUDIT_CHAIN_HEAD_VERIFIED'&&$checkpointBefore['entry_sha256']===$entry['entry_hash']&&$checkpointBefore['sequence']===$entry['sequence'],'local checkpoint uses verified original chain head');
 check(!$checkpointBefore['authorizing']&&!$checkpointBefore['external_anchor_verified']&&!$checkpointBefore['independent_timestamp_verified']&&!$checkpointBefore['historical_signature_verified'],'local checkpoint is not external historical signature proof');
 check(MAD4B_SCP_Audit::observe_verified_chain_head()===$checkpointBefore,'local checkpoint observation stable');
 $prefixReview=static fn()=>MAD4B_SCP_Audit::observe_checkpoint_continuity($checkpointBefore['sequence'],$checkpointBefore['entry_sha256'],$checkpointBefore['legacy_anchor_sha256']);
 $prefixBefore=$prefixReview();
 check($prefixBefore['state']==='LOCAL_AUDIT_PREFIX_MATCH'&&$prefixBefore['subsequent_event_count']===0&&!$prefixBefore['external_anchor_verified']&&!$prefixBefore['authorizing'],'current checkpoint matches exact local prefix without external trust');
 check(MAD4B_SCP_Audit::observe_checkpoint_continuity($checkpointBefore['sequence'],str_repeat('0',64),$checkpointBefore['legacy_anchor_sha256'])['state']==='AUDIT_CHECKPOINT_PREFIX_MISMATCH','wrong historical entry hash refused');
 check(MAD4B_SCP_Audit::observe_checkpoint_continuity($checkpointBefore['sequence'],$checkpointBefore['entry_sha256'],str_repeat('0',64))['state']==='AUDIT_CHECKPOINT_PREFIX_MISMATCH','wrong legacy anchor refused');
 check(MAD4B_SCP_Audit::observe_checkpoint_continuity($checkpointBefore['sequence']+1,$checkpointBefore['entry_sha256'],$checkpointBefore['legacy_anchor_sha256'])['state']==='AUDIT_CHECKPOINT_PREFIX_MISMATCH','future checkpoint sequence refused');


 $wpdb->update($auditTable,['summary_json'=>$auditRow['summary_json'].' '],['event_id'=>$entry['event_id']]);
 // Whitespace alone decodes to the same entry; alter actual semantic content instead.
 $badSummary=$summary;$badSummary['target_id']='wrong';
 $wpdb->update($auditTable,['summary_json'=>$encode($badSummary)],['event_id'=>$entry['event_id']]);
 check(!MAD4B_SCP_Audit::verify_chain()&&$auditReview()['state']==='AUDIT_RECEIPT_MISMATCH','altered audit event refused');
 check(MAD4B_SCP_Audit::observe_verified_chain_head()['state']==='AUDIT_CHECKPOINT_CHAIN_INVALID','consistent head alone cannot qualify altered chain');
 check($prefixReview()['state']==='AUDIT_CHECKPOINT_CHAIN_INVALID','altered chain cannot establish checkpoint continuity');
 $wpdb->update($auditTable,['summary_json'=>$auditRow['summary_json']],['event_id'=>$entry['event_id']]);
 check($auditReview()===$joinedAudit,'audit join restored after isolated fault injection');
 check(MAD4B_SCP_Audit::observe_verified_chain_head()===$checkpointBefore,'checkpoint restored after fixture fault removed');

 $suffixEntry=MAD4B_SCP_Audit::record('fixture/observation',['scope'=>'read_only_fixture']);explain($suffixEntry);
 $checkpointAfter=MAD4B_SCP_Audit::observe_verified_chain_head();
 check($checkpointAfter['state']==='LOCAL_AUDIT_CHAIN_HEAD_VERIFIED'&&$checkpointAfter['sequence']===$checkpointBefore['sequence']+1&&$checkpointAfter['entry_sha256']===$suffixEntry['entry_hash']&&$checkpointAfter['review_sha256']!==$checkpointBefore['review_sha256'],'append advances cumulative checkpoint without separate receipt index');
 $prefixAfter=$prefixReview();
 check($prefixAfter['state']==='LOCAL_AUDIT_PREFIX_MATCH'&&$prefixAfter['subsequent_event_count']===1&&$prefixAfter['current_head_sha256']===$suffixEntry['entry_hash']&&$prefixAfter['checkpoint_sha256']===$checkpointBefore['entry_sha256'],'original checkpoint remains in extended local chain');
 check($prefixReview()===$prefixAfter&&!$prefixAfter['historical_signature_verified']&&!$prefixAfter['independent_timestamp_verified'],'extended prefix review stable and nonauthorizing');


 $laterAudit=$auditReview();$laterJoint=$jointReview();
 check($laterAudit['receipt_sequence']===$entry['sequence']&&$laterAudit['audit_head_sequence']===$suffixEntry['sequence']&&$laterAudit['later_audit_event_count']===1&&$laterAudit['later_audit_review_required'],'original audit append advances review watermark');
 check($laterJoint['state']==='LOCAL_HISTORICAL_INPUT_BASIS_MATCH'&&$laterJoint['later_audit_event_count']===1&&$laterJoint['later_audit_review_required']&&!$laterJoint['later_mutation_conflicts_excluded']&&!$laterJoint['authorizing'],'later audit activity propagated without inferring mutation conflict');
 check($laterJoint['review_sha256']!==$joint['review_sha256']&&$jointReview()===$laterJoint,'later audit head invalidates previous review fingerprint');

 check($joint['suffix_review']['complete']&&array_sum($joint['suffix_review']['counts'])===0&&!$joint['suffix_review']['effect_scope_verified'],'empty verified suffix remains nonauthorizing');
 check($joint['conflict_review']['state']==='NO_PRIORITY_CANDIDATE_OBSERVED'&&!$joint['conflict_review']['conflicts_excluded']&&$joint['conflict_review']['recommendation']==='PRESERVE_CURRENT_STATE_PENDING_REVIEW','empty suffix does not become repair permission');
 check($laterJoint['conflict_review']['review_priorities']===['UNRESOLVED_EVENT_SCOPE_REVIEW'],'unknown event scope is an explicit review priority');
 check($laterJoint['suffix_review']['counts']['unscoped_event']===1&&!$laterJoint['suffix_review']['effect_scope_verified'],'unscoped audit event remains unresolved');
 explain(MAD4B_SCP_Audit::record('fixture/observation',['target_id'=>$saved['target_id']]));
 explain(MAD4B_SCP_Audit::record('fixture/observation',['post_id'=>$tour]));
 explain(MAD4B_SCP_Audit::record('fixture/observation',['target_id'=>'other-resource']));
 explain(MAD4B_SCP_Audit::record('fixture/observation',['mutation_id'=>$metaMutation]));
 $classified=$jointReview();$suffix=$classified['suffix_review'];
 check($suffix['state']==='AUDIT_SUFFIX_IDENTIFIERS_OBSERVED'&&$suffix['complete']&&$suffix['counts']===['same_mutation_reference'=>1,'exact_target_identifier'=>1,'related_resource_identifier'=>1,'other_identifier'=>1,'unscoped_event'=>1],'verified suffix distinguishes five identifier relations');
 check($classified['later_audit_event_count']===5&&array_sum($suffix['counts'])===5&&!$classified['later_mutation_conflicts_excluded']&&!$suffix['effect_scope_verified'],'identifier classification does not infer actual effect or conflict closure');
 check($jointReview()===$classified&&$classified['review_sha256']!==$laterJoint['review_sha256'],'suffix classification stable and bound to new audit head');

 check($suffix['declared_target_counts']===['exact_declared_target'=>0,'same_declared_resource'=>0,'other_declared_resource'=>0,'unresolved'=>5],'identifier hints without matched journal evidence remain unresolved');
 $unmatched=$summary;$unmatched['mutation_id']=wp_generate_uuid4();
 explain(MAD4B_SCP_Audit::record('mad4b/reversible-adapter-verified',$unmatched));
 $unresolved=$jointReview()['suffix_review'];
 check($unresolved['counts']['exact_target_identifier']===2&&$unresolved['declared_target_counts']['unresolved']===6&&!$unresolved['effect_scope_verified'],'later verified event label without matching journal is not declared scope proof');

 check($unresolved['dependency_reviews']===[],'unmatched events do not trigger dependency projection');
 $sharedQuery=fixture_native_create('add-query',['general_settings'=>['name'=>'Historical overlap fixture','query_type'=>'posts','posts'=>['post_type'=>['fixture_tours'],'meta_query'=>[['key'=>'fixture_custom','compare'=>'EXISTS'],['key'=>'fixture_preserved','compare'=>'EXISTS']]],'__dynamic_posts'=>[],'api_endpoint'=>false,'cache_query'=>true]]);\Jet_Engine\Query_Builder\Manager::instance()->data->reset_raw_cache();
 $coreAdapter=new MAD4B_SCP_Full_Content_Operations_Adapter();$coreAbility='mad4b/content-set-meta';
 $coreInput=['post_id'=>$tour,'key'=>'fixture_preserved','value'=>'later fixture value','expected_exists'=>true,'expected_sha256'=>hash('sha256',wp_json_encode('Tour sentinel'))];
 $coreSaved=$coreAdapter->capture_reversible_state($coreAbility,$coreInput);explain($coreSaved);
 $coreEnvelope=MAD4B_SCP_Reversible_Adapter_Mutations::encode_rollback_envelope($coreAdapter,$coreAbility,$coreSaved);explain($coreEnvelope);
 check(isset(json_decode($coreEnvelope,true)['storage_preimage']),'later core fixture captures native storage preimage');
 $coreUpdated=$coreAdapter->content_set_meta($coreInput);explain($coreUpdated);
 $coreAfter=$coreAdapter->read_reversible_state($coreAbility,$coreSaved['target']);
 check($coreAfter===['exists'=>true,'value'=>'later fixture value'],'later native core adapter readback matches');
 $coreMutation=wp_generate_uuid4();$coreRow=array_replace($metaJournal,['mutation_id'=>$coreMutation,'request_id'=>'fixture-later-core-journal','ability_name'=>$coreAbility,'provider'=>$coreAdapter->provider_key()?:$coreAdapter->id(),'target_type'=>$coreSaved['target_type'],'target_id'=>$coreSaved['target_id'],'before_sha256'=>hash('sha256',$encode($coreSaved['state'])),'after_sha256'=>hash('sha256',$encode($coreAfter)),'rollback_payload'=>$coreEnvelope,'rollback_payload_sha256'=>hash('sha256',$coreEnvelope)]);
 check($wpdb->insert($mutations,$coreRow)===1,'later fixture journal row stored');
 $coreSummary=['mutation_id'=>$coreMutation,'ability'=>$coreAbility,'adapter'=>$coreAdapter->id(),'provider'=>$coreRow['provider'],'target_type'=>$coreRow['target_type'],'target_id'=>$coreRow['target_id'],'before_sha256'=>$coreRow['before_sha256'],'after_sha256'=>$coreRow['after_sha256'],'journal_envelope_sha256'=>$coreRow['rollback_payload_sha256']];
 $coreEntry=MAD4B_SCP_Audit::record('mad4b/reversible-adapter-verified',$coreSummary);explain($coreEntry);
 $linked=$jointReview();$linkedSuffix=$linked['suffix_review'];$link=$linkedSuffix['dependency_reviews'][0]??[];
 check($linked['state']==='LOCAL_HISTORICAL_INPUT_BASIS_MATCH'&&$linkedSuffix['declared_target_counts']['same_declared_resource']===1&&count($linkedSuffix['dependency_reviews'])===1&&$link['event_sha256']===$coreEntry['entry_hash'],'later journal target resolved and linked to exact audit event');
 check($link['current_overlap']['state']==='CURRENT_DEPENDENCY_OVERLAP_OBSERVED'&&$link['current_overlap']['shared_field_reference_query_count']>=1&&$link['current_overlap']['shared_configured_cached_query_count']>=1&&!$link['current_overlap']['historical_effect_verified']&&!$linked['later_mutation_conflicts_excluded'],'later distinct field shares current cached query candidate without historical effect claim');
 check($jointReview()===$linked&&!str_contains(serialize($linked),'later fixture value'),'linked dependency review stable and excludes raw value');

 $decision=$linked['conflict_review'];
 check($decision['state']==='CONFLICT_CANDIDATES_REQUIRE_REVIEW'&&in_array('SHARED_FIELD_QUERY_REVIEW',$decision['review_priorities'],true)&&in_array('SAME_RESOURCE_REVIEW',$decision['review_priorities'],true)&&$decision['shared_query_event_count']===1,'linked evidence projects shared query and same resource review priorities');
 check(in_array('ORIGINAL_MUTATION_REFERENCE_REVIEW',$decision['review_priorities'],true)&&in_array('UNRESOLVED_EVENT_SCOPE_REVIEW',$decision['review_priorities'],true)&&$decision['unresolved_event_count']===6,'reference and unresolved event priorities remain visible together');
 check(!$decision['authorizing']&&!$decision['execution_ready']&&!$decision['historical_effect_verified']&&!$decision['conflicts_excluded']&&$decision['suffix_sha256']===$linkedSuffix['suffix_sha256'],'review priority is bound to evidence but never execution permission');

 $restoredCore=$coreAdapter->restore_reversible_state($coreAbility,$coreSaved['target'],$coreSaved['state'],[]);check($restoredCore===true,'later core fixture restored');
 $wpdb->delete($mutations,['mutation_id'=>$coreMutation]);
 check($jointReview()['suffix_review']['dependency_reviews']===[],'removed fixture journal makes later scope unresolved again');






 $wpdb->update($mutations,['rollback_payload'=>$metaPayload,'rollback_payload_sha256'=>hash('sha256',$metaPayload)],['mutation_id'=>$metaMutation]);

 $wpdb->update($mutations,['rollback_payload'=>$metaPayload.' '],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='JOURNAL_PREIMAGE_UNAVAILABLE','scalar journal payload corruption refused');
 $wpdb->update($mutations,['rollback_payload'=>$metaPayload,'before_sha256'=>str_repeat('0',64)],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='JOURNAL_PREIMAGE_UNAVAILABLE','scalar journal preimage digest mismatch refused');
 $wpdb->update($mutations,['before_sha256'=>$metaBeforeSha,'after_sha256'=>str_repeat('0',64)],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='RECORDED_POSTIMAGE_NOT_CURRENT','scalar journal current postimage mismatch refused');
 $wpdb->update($mutations,['after_sha256'=>$metaAfterSha,'status'=>'undone'],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='JOURNAL_PREIMAGE_UNAVAILABLE','undone scalar journal not eligible');
 $wpdb->update($mutations,['status'=>'verified','target_id'=>'other'],['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='JOURNAL_PREIMAGE_UNAVAILABLE','wrong scalar journal target refused');
 $wpdb->delete($mutations,['mutation_id'=>$metaMutation]);
 check($observePreimage()['state']==='JOURNAL_PREIMAGE_UNAVAILABLE','missing scalar journal refused');

 $wpdb->insert($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom','meta_value'=>'shadow']);
 check(MAD4B_SCP_Dynamic_Recovery::review_storage_bound_field($customPrior,'fixture_custom')['state']==='MULTIPLE_STORAGE_LOCATIONS_REVIEW','storage bound review refuses overlapping physical stores');
 $wpdb->delete($wpdb->postmeta,['post_id'=>$tour,'meta_key'=>'fixture_custom']);

 $restored=$nativeAdapter->restore_reversible_state($nativeAbility,$saved['target'],$saved['state'],[]);explain($restored);
 check($restored===true&&$physicalCustom()===$beforeCustom&&$physicalCore()===$beforeCore,'adapter restores exact existing custom row and preserves core rows');
 check($nativeAdapter->read_reversible_state($nativeAbility,$saved['target'])===$saved['state'],'adapter native restored state matches original');
} finally {remove_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10);}


// Synthetic receipt projection only: no signer, grants or production execution.
$attempt=hash('sha256','fixture execution attempt');$receiptHash=hash('sha256','fixture receipt identity');
$projection=['contract'=>'mad4b.execution-receipt.v1','receipt_sha256'=>$receiptHash,'receipt_id'=>'execution-receipt:v1:'.$receiptHash,'ability'=>'fixture/typed-operation','provider_id'=>'core','target_fingerprint'=>hash('sha256','fixture operation target'),'authorizing'=>false,'receipt_version'=>1,'stages'=>['readback_reconciliation'=>['status'=>'PASS','evidence_sha256'=>hash('sha256','fixture readback')]]];
$terminalSummary=['reason_code'=>'unified_execution_receipt_committed','execution_attempt_sha256'=>$attempt,'crash_point'=>'durable_receipt_committed','execution_receipt'=>$projection,'execution_receipt_sha256'=>$receiptHash,'execution_receipt_signature_state'=>'signed'];
check(MAD4B_SCP_Audit::observe_execution_receipt_projection($attempt)['state']==='RECEIPT_PROJECTION_NOT_FOUND','no durable receipt projection inferred from missing audit event');
$projected=MAD4B_SCP_Audit::record('mad4b/authorization:fixture/typed-operation',$terminalSummary,'completed');explain($projected);
check($projected['summary']['execution_receipt']['authorizing']==='[REDACTED]'&&$projected['summary']['execution_receipt']['receipt_version']==='1','original audit normalization redacts authority marker and changes receipt scalar types');
$observedProjection=MAD4B_SCP_Audit::observe_execution_receipt_projection($attempt);
check($observedProjection['state']==='LOCAL_RECEIPT_PROJECTION_OBSERVED'&&$observedProjection['recorded_receipt_sha256']===$receiptHash&&$observedProjection['audit_event_sha256']===$projected['entry_hash'],'durable receipt projection read from original audit chain');
check($observedProjection['audit_projection_is_lossy']&&!$observedProjection['cryptographic_signature_verified']&&!$observedProjection['operation_provenance_independently_verified']&&!$observedProjection['authorizing'],'local audit projection never substitutes for signature or authority');
check(MAD4B_SCP_Audit::observe_execution_receipt_projection($attempt)===$observedProjection,'durable projection review stable');
$wrong=$terminalSummary;$wrong['execution_attempt_sha256']=hash('sha256','fixture other attempt');$wrong['execution_receipt_sha256']=str_repeat('0',64);
explain(MAD4B_SCP_Audit::record('mad4b/authorization:fixture/typed-operation',$wrong,'completed'));
check(MAD4B_SCP_Audit::observe_execution_receipt_projection($wrong['execution_attempt_sha256'])['state']==='RECEIPT_PROJECTION_INCONSISTENT','mismatched receipt digest not accepted as durable projection');
explain(MAD4B_SCP_Audit::record('mad4b/authorization:fixture/typed-operation',$terminalSummary,'completed'));
check(MAD4B_SCP_Audit::observe_execution_receipt_projection($attempt)['state']==='RECEIPT_PROJECTION_AMBIGUOUS','duplicate terminal receipt projections remain unresolved');

if(is_file(ABSPATH.'wp-content/plugins/jetformbuilder/jet-form-builder.php')&&is_file(ABSPATH.'wp-content/plugins/woocommerce/includes/class-wc-data-store.php')){
 check($jfbLoader!==null,'JetFormBuilder framework registered before native initialization');
 check(is_object(jet_form_builder()->form_handler),'JetFormBuilder native handler remains initialized');
 jet_form_builder()->actions->register_action_types();
 $native=jet_form_builder()->actions->get_actions();
 check(count($native)>0,'actual JFB action registry populated');
 require_once ABSPATH.'wp-content/plugins/woocommerce/includes/class-wc-data-store.php';
 $storeDefaults=(new ReflectionClass('WC_Data_Store'))->getDefaultProperties()['stores'];
 $extra=static function($stores){$stores['fixture-extension']='Fixture_Unloaded_Data_Store';return $stores;};
 add_filter('woocommerce_data_stores',$extra);
 try{$obs=MAD4B_SCP_Resource_Registry::discover();}finally{remove_filter('woocommerce_data_stores',$extra);}
 explain($obs);
 $families=array_column($obs['families'],null,'family');
 $a=$families['form_action']['action_store_observation'];
 $by=array_column($a['entries'],null,'id');
 check($a['count']===count($native)&&isset($by['insert_post'],$by['send_email']),'actual registered JFB action identities reflected');
 check($by['insert_post']['loaded']&&count($by['insert_post']['entrypoints'])===1&&in_array('possible_resource_mutation',$by['insert_post']['effect_hints']),'native JFB insert handler candidate');
 check(in_array('possible_external_delivery',$by['send_email']['effect_hints'])&&!$a['mutation_effects_verified'],'native JFB email isolated as external candidate');
 $wc=$families['commerce_data_store']['action_store_observation'];
 $stores=array_column($wc['entries'],null,'id');
 check($wc['count']===count($storeDefaults)+1&&isset($stores['fixture-extension'],$stores['product'],$stores['order']),'actual Woo declaration source plus extension filter');
 check(!$stores['fixture-extension']['loaded']&&!$wc['selected_runtime_store_verified'],'Woo store not instantiated or considered selected');
 $i=MAD4B_SCP_Resource_Registry::inventory(['family'=>'form_action','limit'=>100]);
 explain($i);check($i['total']===$a['count']&&!$i['write_qualified'],'action registration inventory uses real identities');
 $large=static function($stores){for($i=0;$i<101;$i++)$stores['fixture-'.$i]='Fixture_Unloaded_Data_Store';return $stores;};
 add_filter('woocommerce_data_stores',$large);
 try{
  $overflow=MAD4B_SCP_Resource_Registry::discover();
  $f=array_column($overflow['families'],null,'family');
  check($f['commerce_data_store']['action_store_observation']['truncated'],'bounded registry explicitly marks truncation');
  $incomplete=MAD4B_SCP_Resource_Registry::inventory(['family'=>'commerce_data_store']);
  check(is_wp_error($incomplete)&&$incomplete->get_error_code()==='resource_registration_inventory_incomplete','partial registration inventory never presented as complete');
 }finally{remove_filter('woocommerce_data_stores',$large);}
 echo 'JFB_ACTIONS='.$a['count'].' WC_STORE_DECLARATIONS='.$wc['count'].PHP_EOL;
}
if(is_file(ABSPATH.'wp-content/plugins/woocommerce/woocommerce.php')){
 // Complete native plugin boot in the same disposable installation.
 wp_installing(false);
 require_once ABSPATH.'wp-content/plugins/woocommerce/woocommerce.php';
 WC()->on_plugins_loaded();
 // Install the native schema before boot reads session and webhook storage.
 WC_Install::create_tables();
 foreach(['woocommerce_sessions','wc_webhooks'] as $table){
  $name=$wpdb->prefix.$table;
  check($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))===$name,'native WooCommerce table ready before init '.$table);
 }
 WC()->init();
 check(did_action('woocommerce_init')>0,'actual WooCommerce runtime initialized');
 $controller=wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class);
 $read=static function(){
  $r=MAD4B_SCP_Resource_Registry::discover();explain($r);
  $families=array_column($r['families'],null,'family');
  return $families['commerce_data_store']['physical_storage_observation'];
 };
 foreach(['no'=>'ORDER_CPT','yes'=>'ORDER_HPOS'] as $enabled=>$mode){
  update_option('woocommerce_custom_orders_table_enabled',$enabled);
  $native=WC_Data_Store::load('order')->get_current_class_name();
  $o=$read();$selected=array_column($o['commerce_selection']['selected'],null,'id');
  check($selected['order']['class']===$native&&$selected['order']['mode']===$mode,'native order store selection matches actual resolver '.$mode);
  check($selected['product']['class']===WC_Data_Store::load('product')->get_current_class_name(),'native product store selection matches actual resolver '.$mode);
  $targets=array_values(array_filter($o['targets'],static fn($t)=>($t['selector']['store']??'')==='order'));
  check(count($targets)===($enabled==='yes'?4:2),'native primary table candidates '.$mode);
  foreach($targets as $t)check($t['state']==='TABLE_OBSERVED'&&$t['engine']==='innodb','physical order table '.$t['table']);
  check(!$o['storage_closure_verified']&&!$o['commerce_selection']['effect_closure_verified'],'runtime selection does not prove side effect closure');
 }
 $override=static fn($store)=>'Fixture_Unknown_Order_Store';
 add_filter('woocommerce_order_data_store',$override,10000);
 try{
  $o=$read();$sel=array_column($o['commerce_selection']['selected'],null,'id');
  check($sel['order']['mode']==='UNMAPPED_STORE'&&$sel['order']['class']==='Fixture_Unknown_Order_Store','unknown override remains unmapped');
  check(!array_filter($o['targets'],static fn($t)=>($t['selector']['store']??'')==='order')&&!class_exists('Fixture_Unknown_Order_Store',false),'unknown store not constructed or assigned native tables');
 }finally{remove_filter('woocommerce_order_data_store',$override,10000);}
 check($read()['commerce_selection']['selected'][1]['mode']==='ORDER_HPOS','removing override restores native HPOS observation');

 // Synthetic draft/pending commerce only; no checkout, payment or real delivery.
 $trace=function($label,$fn)use($wpdb){
  $events=[];$overflow=false;
  $record=static function($kind,$name)use(&$events,&$overflow){if(count($events)>=4096){$overflow=true;return;}$events[]=['kind'=>$kind,'name'=>$name];};
  $query=static function($sql)use($wpdb,$record){
   if(preg_match('/^\s*(?:INSERT(?: IGNORE)? INTO|UPDATE|DELETE FROM|REPLACE INTO)\s+`?([A-Za-z0-9_]+)`?/i',$sql,$m)&&str_starts_with($m[1],$wpdb->prefix))$record('table',substr($m[1],strlen($wpdb->prefix)));
   return $sql;
  };
  $hook=static function($name)use($record){if(is_string($name)&&preg_match('/^woocommerce_(?:before|after|new|update|delete|order|product)/',$name))$record('hook',$name);};
  $mail=static function($pre)use($record){$record('external','mail_attempt');return false;};
  $http=static function($pre)use($record){$record('external','http_attempt');return new WP_Error('fixture_http_blocked');};
  add_filter('query',$query);add_action('all',$hook);add_filter('pre_wp_mail',$mail,999);add_filter('pre_http_request',$http,999);
  try{$result=$fn();}finally{remove_filter('query',$query);remove_action('all',$hook);remove_filter('pre_wp_mail',$mail,999);remove_filter('pre_http_request',$http,999);}
  $o=MAD4B_SCP_Resource_Registry::summarize_effect_observation($events);
  check(!$overflow&&!$o['truncated']&&!$o['invalid_events']&&!$o['effect_closure_verified'],'bounded effect trace '.$label);
  echo 'EFFECT '.$label.' '.wp_json_encode(['tables'=>array_keys($o['tables']),'hooks'=>array_keys($o['hooks']),'external_attempts'=>$o['external_attempts']]).PHP_EOL;
  return [$result,$o];
 };
 update_option('woocommerce_custom_orders_table_data_sync_enabled','no');
 [$product,$effect]=$trace('product-create',static function(){
  $p=new WC_Product_Simple();$p->set_name('Fixture product');$p->set_status('draft');$p->set_regular_price('20');$p->set_manage_stock(true);$p->set_stock_quantity(10);$p->save();return $p;
 });
 check($product->get_id()>0&&isset($effect['tables']['posts'],$effect['tables']['postmeta'],$effect['tables']['wc_product_meta_lookup']),'native product write reaches lookup beyond primary tables');
 foreach(['no'=>'CPT','yes'=>'HPOS'] as $enabled=>$mode){
  update_option('woocommerce_custom_orders_table_enabled',$enabled);
  [$order,$effect]=$trace('order-create-'.$mode,static function()use($product){
   $o=new WC_Order();$o->set_status('pending');$o->set_created_via('fixture');$o->set_currency('USD');$o->set_billing_first_name('Fixture');
   $item=new WC_Order_Item_Product();$item->set_product($product);$item->set_quantity(1);$item->set_subtotal('20');$item->set_total('20');$o->add_item($item);$o->set_total('20');$o->save();return $o;
  });
  check($order->get_id()>0&&isset($effect['tables']['woocommerce_order_items'],$effect['tables']['woocommerce_order_itemmeta']),'native '.$mode.' order reaches item stores');
  check(isset($effect['tables'][$enabled==='yes'?'wc_orders':'posts']),'native '.$mode.' order reaches selected primary store');
  [$note,$effect]=$trace('order-note-'.$mode,static fn()=>$order->add_order_note('Fixture internal note',0,false));
  check($note>0&&isset($effect['tables']['comments']),'native '.$mode.' internal note reaches comments');
  check((string)$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$product->get_id(),'_stock'))==='10','pending fixture order preserves physical stock '.$mode);
  check($order->get_status()==='pending'&&!$order->get_date_paid(),'no paid state '.$mode);
 }

 // Only exact fixture tasks, never drain the existing WooCommerce queue.
 check(ActionScheduler::is_initialized(),'native scheduler initialized');
 $store=ActionScheduler::store();$runner=ActionScheduler::runner();
 check(in_array(get_class($store),['ActionScheduler_DBStore','ActionScheduler_HybridStore'],true),'actual native scheduler store selected');
 echo 'SCHEDULER_STORE='.get_class($store).PHP_EOL;
 $signals=[];$listeners=[];
 $hookMap=['stored_action'=>'as_stored','before_execute'=>'as_before_execute','begin_execute'=>'as_begin_execute','after_execute'=>'as_after_execute','failed_execution'=>'as_failed_execution','execution_ignored'=>'as_execution_ignored','canceled_action'=>'as_canceled'];
 foreach($hookMap as $hook=>$signal){
  $cb=static function()use(&$signals,$signal){$signals[]=['kind'=>'deferred','name'=>$signal];};
  $listeners['action_scheduler_'.$hook]=$cb;add_action('action_scheduler_'.$hook,$cb);
 }
 $calls=0;
 $callback=static function($kind)use(&$calls){
  ++$calls;
  update_option('fixture_deferred_effect_'.$kind,'applied',false);
  if($kind==='fail')throw new RuntimeException('synthetic failure after effect');
 };
 add_action('fixture_deferred_effect',$callback,10,1);
 try{
  $id=as_schedule_single_action(time()-1,'fixture_deferred_effect',['ok'],'fixture-effects');
  check($id>0&&$store->get_status($id)===ActionScheduler_Store::STATUS_PENDING&&$calls===0,'native enqueue persists pending without executing effect');
  $action=$store->fetch_action($id);
  $reg=MAD4B_SCP_Resource_Registry::class;
  $pending=$reg::observe_deferred_action($id);
  check($pending['state']==='PHYSICAL_ROW_OBSERVED'&&$pending['scheduler_status']==='pending'&&!$pending['effect_verified'],'independent physical pending observation');
  $identity=$pending['job_identity_sha256'];
  $admin=get_current_user_id();wp_set_current_user(0);
  try{check($reg::observe_deferred_action($id)['state']==='READBACK_UNAVAILABLE','unprivileged physical action read denied');}
  finally{wp_set_current_user($admin);}
  check($reg::observe_deferred_action($id,str_repeat('a',64))['state']==='IDENTITY_MISMATCH','wrong job identity refused');
  check($reg::observe_deferred_action($id+10000000)['state']==='PHYSICAL_ROW_NOT_OBSERVED','missing physical row is not completion');
 check((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE action_id=%d",$id))===1,'exact synthetic job physically stored');
  check($action->get_hook()==='fixture_deferred_effect'&&$action->get_args()===['ok']&&$action->get_group()==='fixture-effects','exact synthetic job identity readback');
  $runner->process_action($id,'fixture-only');
  check($store->get_status($id)===ActionScheduler_Store::STATUS_COMPLETE&&$calls===1&&get_option('fixture_deferred_effect_ok')==='applied','native exact job execution completes and effect observed');
  $done=$reg::observe_deferred_action($id,$identity);
  check($done['state']==='PHYSICAL_ROW_OBSERVED'&&$done['identity_matches_expected']&&$done['scheduler_status']==='complete'&&!$done['effect_verified'],'same physical job identity observed complete without effect certification');
  $runner->process_action($id,'fixture-only');
  check($calls===1,'completed job not executed again by native runner');
  $failed=as_schedule_single_action(time()-1,'fixture_deferred_effect',['fail'],'fixture-effects');
  check($failed>0&&$store->get_status($failed)===ActionScheduler_Store::STATUS_PENDING,'failure fixture job pending');
  $failureIdentity=$reg::observe_deferred_action($failed)['job_identity_sha256'];
  $runner->process_action($failed,'fixture-only');
  check($store->get_status($failed)===ActionScheduler_Store::STATUS_FAILED&&$calls===2,'native job failure recorded');
  check(get_option('fixture_deferred_effect_fail')==='applied','failed job can retain earlier committed effect');
  $failure=$reg::observe_deferred_action($failed,$failureIdentity);
  check($failure['scheduler_status']==='failed'&&!$failure['retry_authorized'],'physical failure is not retry authority');
  $reader=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
  check($reader->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name='fixture_deferred_effect_fail'")==='applied','separate connection verifies persisted partial effect despite failed job');
  $reader->close();
  $cancel=as_schedule_single_action(time()+3600,'fixture_deferred_effect',['cancel'],'fixture-effects');
  check($cancel>0&&as_unschedule_action('fixture_deferred_effect',['cancel'],'fixture-effects')===$cancel,'native exact cancellation');
  check($store->get_status($cancel)===ActionScheduler_Store::STATUS_CANCELED&&$calls===2,'canceled job not executed');
  $runner->process_action($cancel,'fixture-only');
  check($calls===2&&!get_option('fixture_deferred_effect_cancel'),'canceled job ignored by runner');
  $table=$wpdb->prefix.'actionscheduler_actions';
  check($wpdb->query('START TRANSACTION')!==false,'enqueue rollback fixture transaction starts');
  $rolled=as_schedule_single_action(time()+3600,'fixture_deferred_effect',['rollback'],'fixture-effects');
  check($rolled>0&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE action_id=%d",$rolled))===1,'pending job row visible in caller transaction');
  check($reg::observe_deferred_action($rolled)['state']==='READBACK_UNAVAILABLE','physical readback does not consume caller transaction');
  check($wpdb->query('ROLLBACK')!==false&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE action_id=%d",$rolled))===0,'enqueue physical row rolls back despite stored signal');
  check($reg::observe_deferred_action($rolled)['state']==='PHYSICAL_ROW_NOT_OBSERVED','rolled back job absent independently of stored signal');
  $o=MAD4B_SCP_Resource_Registry::summarize_effect_observation($signals);
  check(isset($o['deferred_signals']['as_stored'],$o['deferred_signals']['as_after_execute'],$o['deferred_signals']['as_failed_execution'],$o['deferred_signals']['as_execution_ignored'])&&!$o['deferred_completion_verified'],'native deferred lifecycle signal graph is nonauthorizing');
  echo 'DEFERRED_AS '.wp_json_encode($o['deferred_signals']).PHP_EOL;
 }finally{
  remove_action('fixture_deferred_effect',$callback,10);
  foreach($listeners as $hook=>$cb)remove_action($hook,$cb);
 }
 // Cron has no native per-event completion receipt. Schedule and cancel
 // exact events; manually dispatch only a synthetic callback to illustrate
 // absence from the cron list is not evidence of successful execution.
 $signals=[];$cronHook='fixture_deferred_cron';
 $schedule=static function($event)use(&$signals,$cronHook){if(($event->hook??null)===$cronHook)$signals[]=['kind'=>'deferred','name'=>'cron_schedule_filter'];return $event;};
 $unschedule=static function($pre,$ts,$hook)use(&$signals,$cronHook){if($hook===$cronHook)$signals[]=['kind'=>'deferred','name'=>'cron_unschedule_filter'];return $pre;};
 add_filter('schedule_event',$schedule);add_filter('pre_unschedule_event',$unschedule,10,3);
 $ts=time()+3600;$args=['synthetic'];
 try{
  check(wp_schedule_single_event($ts,$cronHook,$args,true)===true&&wp_next_scheduled($cronHook,$args)===$ts,'native cron exact event scheduled');
  check(wp_unschedule_event($ts,$cronHook,$args,true)===true&&wp_next_scheduled($cronHook,$args)===false,'native cron exact event removed');
  check(!get_option('fixture_cron_effect'),'cron absence does not prove callback execution');
  $cb=static function()use(&$signals){$signals[]=['kind'=>'deferred','name'=>'cron_callback_entered'];update_option('fixture_cron_effect','applied',false);$signals[]=['kind'=>'deferred','name'=>'cron_callback_returned'];};
  add_action($cronHook,$cb);
  try{do_action($cronHook);}finally{remove_action($cronHook,$cb);}
  check(get_option('fixture_cron_effect')==='applied'&&wp_next_scheduled($cronHook,$args)===false,'explicit synthetic dispatch separate from scheduler removal');
  $o=MAD4B_SCP_Resource_Registry::summarize_effect_observation($signals);
  check(count($o['deferred_signals'])===4&&!$o['deferred_completion_verified'],'cron signals not native completion receipt');
  echo 'DEFERRED_CRON '.wp_json_encode($o['deferred_signals']).PHP_EOL;
 }finally{remove_filter('schedule_event',$schedule);remove_filter('pre_unschedule_event',$unschedule,10);}

}
// Load the actual cache lifecycle participant after the independent native writer
// tests. Its normal metadata interceptor is not removed or replaced.
if(is_file(ABSPATH.'cache-lifecycle-runtime.php')){
 require ABSPATH.'cache-lifecycle-runtime.php';
 $cacheLifecycle='MAD4B_Cache_Lifecycle_V1';$guard='MAD4B_SCP_Database_Transaction_Guard';
 $objectKey='object:jet_engine_custom_tables:'.$tour;
 $otherKey='object:post_meta:'.$rate;
 $baselineLedger=[$otherKey=>['state'=>'OBJECT_INVALIDATION_PENDING','post_id'=>$rate,'route_keys'=>[str_repeat('a',64)],'revision'=>str_repeat('b',24),'updated'=>time()+100]];
 check(add_option($cacheLifecycle::OPTION,$baselineLedger,'','no'),'atomic custom cache fixture seeds existing ledger');
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $external=static fn()=> $observer->get_var($observer->prepare("SELECT fixture_custom FROM `{$db->table()}` WHERE object_ID=%d",$tour));
 $ledger=static fn()=>maybe_unserialize($observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$cacheLifecycle::OPTION)));
 $initial=$physicalCustom();$original=$initial['fixture_custom'];
 check($original==='original custom value','atomic custom cache baseline is original native value');
 $candidate='fixture outbox committed';
 $identity=$storagePreimage['storage_row_identity_sha256'];
 foreach(['rollback','commit'] as $mode){
  $lease=$guard::begin('fixture_custom_outbox_'.$mode,['outbox'],true,'REPEATABLE READ');
  check(!is_wp_error($lease),'atomic custom cache begins '.$mode);
  $closed=false;
  try{
   $lock=MAD4B_SCP_Resource_Registry::inspect_owned_custom_post_meta('fixture_tours:'.$tour,$lease,'fixture_custom',true,['key'=>'fixture_custom','value'=>$original],true);
   check(($lock['range_lock_observation']['storage_row_identity_sha256']??null)===$identity,'atomic custom cache locks original row '.$mode);
   $generation=$cacheLifecycle::capture_owned_resource_generation($lease,$tour);
   check(is_array($generation)&&$generation['head']['state']==='HEAD_ABSENT','atomic custom cache locks absent generation '.$mode);
   check($fixtureCustomCas($customMid,$tour,$original,$candidate)===1,'atomic custom cache changes synthetic row '.$mode);
   check(!$cacheLifecycle::persist_owned_custom_object_intent($lease,$tour,'fixture_custom','wrong value',$storagePreimage,$generation),'custom outbox refuses wrong locked postimage '.$mode);
   check($cacheLifecycle::persist_owned_custom_object_intent($lease,$tour,'fixture_custom',$candidate,$storagePreimage,$generation),'custom outbox persists exact native intent '.$mode);
   check($external()===$original&&$ledger()===$baselineLedger,'independent connection sees neither uncommitted content nor intent '.$mode);
   check(!$cacheLifecycle::persist_owned_custom_object_intent($lease,$tour,'fixture_custom',$candidate,$storagePreimage,$generation),'custom outbox refuses stale generation owner '.$mode);
   $result=$mode==='rollback'?$guard::rollback($lease):$guard::commit($lease);$closed=true;check($result===true,'atomic custom cache closes '.$mode);
  }finally{if(!$closed)$guard::rollback($lease);}
  $persisted=$ledger();$head=$cacheLifecycle::observe_resource_generation($tour);
  if($mode==='rollback')check($external()===$original&&$persisted===$baselineLedger&&$head['state']==='HEAD_ABSENT','atomic rollback removes content effect intent and generation together');
  else{
   $intent=$persisted[$objectKey]??[];
   check($external()===$candidate&&$head['state']==='HEAD_OBSERVED'&&($intent['state']??null)==='OBJECT_INVALIDATION_PENDING','atomic commit persists content intent and generation together');
   check($intent['cache_key_sha256']===hash('sha256',$storage->get_cache_key($tour))&&$intent['storage_row_identity_sha256']===$identity&&$intent['route_keys']===null&&!str_contains(serialize($intent),$candidate),'durable custom intent binds native key without value or invented dependencies');
   check($persisted[$otherKey]===$baselineLedger[$otherKey],'custom outbox preserves unrelated core intent');
  }
 }
 $pending=$ledger()[$objectKey];
 require ABSPATH.'cache-lifecycle-control.php';
 $control='MAD4B_Cache_Lifecycle_Control_V1';
 $status=$cacheLifecycle::object_recovery_status();
 check($status['state']==='LEDGER_OBSERVED'&&$status['core_pending']===1&&$status['custom_pending']===1&&!$status['automatic_custom_recovery_qualified'],'physical ledger status distinguishes core and custom recovery');
 check($control::status()['object_recovery']===$status,'existing lifecycle status exposes exact recovery backlog');
 wp_cache_set($rate,['fixture_probe'=>['cached']],'post_meta');
 $operator=get_current_user_id();wp_set_current_user(0);
 try{
  $denied=$control::recover_objects_for_operator();
  check($denied['state']==='OPERATOR_CONTEXT_REQUIRED'&&$ledger()[$objectKey]===$pending,'operator recovery endpoint requires existing capability');
  $timer=$cacheLifecycle::recover_object_intents(1);
  check($timer['deferred_operator']===1&&$timer['failed']===0&&$ledger()[$objectKey]===$pending,'timer defers custom intent without granting capability');
  check($timer['observed_absent']===1&&!isset($ledger()[$otherKey])&&$external()===$candidate,'deferred custom intent does not consume core recovery budget');
  check(get_current_user_id()===0,'timer does not impersonate an operator');
 }finally{wp_set_current_user($operator);}
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($otherKey,$baselineLedger){$rows[$otherKey]=$baselineLedger[$otherKey];return $rows;}),'fixture restores unrelated core intent for operator recovery');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey){$rows[$objectKey]['cache_key_sha256']=str_repeat('f',64);return $rows;}),'fixture changes persisted key identity');
 $denied=$cacheLifecycle::recover_object_intents(1);
 check($denied['failed']===1&&isset($ledger()[$objectKey])&&$external()===$candidate,'custom recovery refuses changed key identity without source mutation');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey,$pending){$rows[$objectKey]=$pending;return $rows;}),'fixture restores exact pending intent');
 if(is_file(ABSPATH.'cache-child.php')){
  wp_cache_set($storage->get_cache_key($tour),$initial,'jet_engine_custom_tables');
  $GLOBALS['wp_object_cache']=$faultCache;
  try{$failed=$cacheLifecycle::recover_object_intents(1);check($failed['failed']===1&&$ledger()[$objectKey]===$pending,'custom recovery preserves intent when native cache delivery fails');}
  finally{$GLOBALS['wp_object_cache']=$nativeCache;}
 }
 $restored=$cacheLifecycle::recover_object_intents(1);
 check($restored['observed_absent']===1&&$restored['failed']===0&&!isset($ledger()[$objectKey]),'original worker acknowledges exact custom intent after native absence');
 check($cacheLifecycle::object_recovery_status()['custom_pending']===0,'physical recovery status reflects acknowledged custom intent');
 check($external()===$candidate&&$ledger()===$baselineLedger,'custom recovery preserves committed source and unrelated intent');
 check(get_post_meta($tour,'fixture_custom',true)===$candidate,'native metadata read reflects committed value after recovery');

 $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
 update_post_meta($tour,'fixture_custom',$original);
 check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'atomic custom cache fixture restores source and existing ledger');
 $chain=new ReflectionMethod('MAD4B_SCP_Resource_Registry','native_custom_update_chain_matches');
 check($chain->invoke(null,$storage,'fixture_custom','fixture_tours')===true,'original lifecycle observer is neutral for unrelated native field');
 check($chain->invoke(null,$storage,'related_tour_id','fixture_tours')===false,'relation dependency observer is not omitted for its active field');
 if(has_filter('update_post_metadata',['WC_Post_Data','update_post_metadata'])!==false){
  check($chain->invoke(null,$storage,'fixture_custom','product')===false,'WooCommerce product metadata observer remains unqualified');
 }else{
  check(!class_exists('WC_Post_Data',false),'WooCommerce observer not loaded in provider-optional fixture');
  echo "SKIP WooCommerce product metadata observer: original provider not loaded".PHP_EOL;
 }
 $opaque=static fn($result)=>$result;add_filter('update_post_metadata',$opaque,20,1);
 try{check($chain->invoke(null,$storage,'fixture_custom','fixture_tours')===false,'unknown metadata interceptor remains unqualified with lifecycle active');}
 finally{remove_filter('update_post_metadata',$opaque,20);}
 add_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10,3);
 try{
  $headBefore=$cacheLifecycle::observe_resource_generation($tour);
  $badIntent=$pending;$badIntent['cache_key_sha256']=str_repeat('f',64);
  check($cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey,$badIntent){$rows[$objectKey]=$badIntent;return $rows;}),'writer rollback fixture seeds conflicting intent');
  $refused=$primitive->invoke($nativeAdapter,$tour,'fixture_custom',$original,$candidateInput,$storagePreimage);
  check(is_wp_error($refused)&&$refused->get_error_code()==='mad4b_jetengine_native_outbox_unavailable','active native writer refuses conflicting durable intent');
  check($external()===$original&&$ledger()[$objectKey]===$badIntent&&$cacheLifecycle::observe_resource_generation($tour)===$headBefore,'writer rollback preserves source ledger and generation on outbox conflict');
  check($cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey){unset($rows[$objectKey]);return $rows;}),'fixture clears conflicting intent');
  $hookEvents=[];add_action('updated_post_meta',$listener,10,4);
  try{
   $result=$primitive->invoke($nativeAdapter,$tour,'fixture_custom',$original,$candidateInput,$storagePreimage);explain($result);
   check($result===true&&$external()===$candidateInput['value']&&$ledger()===$baselineLedger,'active native writer commits and acknowledges only exact outbox intent');
   check($cacheLifecycle::observe_resource_generation($tour)!==$headBefore&&$hookEvents===[[$candidateInput['value'],0]],'native writer advances generation and emits hook after confirmed delivery');
  }finally{remove_action('updated_post_meta',$listener,10);update_post_meta($tour,'fixture_custom',$original);}
  if(is_file(ABSPATH.'cache-child.php')){
   $hookEvents=[];add_action('updated_post_meta',$listener,10,4);
   $GLOBALS['wp_object_cache']=$faultCache;
   try{
    $result=$primitive->invoke($nativeAdapter,$tour,'fixture_custom',$original,$candidateInput,$storagePreimage);
    $durableRow=$ledger()[$objectKey]??null;
    check(is_wp_error($result)&&$result->get_error_code()==='mad4b_jetengine_native_cache_delivery_uncertain'&&is_array($durableRow)&&$external()===$candidateInput['value'],'native writer persists committed intent when delivery fails');
    check($hookEvents===[],'durable delivery failure does not emit native update hooks');
   }finally{$GLOBALS['wp_object_cache']=$nativeCache;remove_action('updated_post_meta',$listener,10);}
   $staleIntent=$durableRow;$staleIntent['revision']=str_repeat('a',24);
   check($cacheLifecycle::recover_object_intents(1,$staleIntent)['state']==='EXACT_INTENT_UNAVAILABLE'&&$ledger()[$objectKey]===$durableRow,'exact recovery cannot acknowledge a different intent revision');
   $cacheChild('stale',$original);
   $delivery=$cacheLifecycle::recover_object_intents(1,$durableRow);
   check($delivery['observed_absent']===1&&$delivery['failed']===0&&$ledger()===$baselineLedger&&$external()===$candidateInput['value'],'exact recovery clears durable intent without source replay');
   $cacheChild('verify',$candidateInput['value']);
   update_post_meta($tour,'fixture_custom',$original);
  }
 }finally{remove_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10);}
 check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'integrated native writer fixture restored');
 // Fault injection: a consumer has already run before another hook throws.
 // The original writer must distinguish cache recovery from hook completion.
 add_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10,3);
 $entered=0;$later=0;
 $throwing=static function($mid,$pid,$key,$value)use($tour,&$entered){if($pid===$tour&&$key==='fixture_custom'){++$entered;throw new RuntimeException('synthetic hook failure');}};
 $nextHook=static function($mid,$pid,$key,$value)use($tour,&$later){if($pid===$tour&&$key==='fixture_custom')++$later;};
 add_action('updated_post_meta',$throwing,9,4);add_action('updated_postmeta',$nextHook,10,4);
 try{
  $result=$primitive->invoke($nativeAdapter,$tour,'fixture_custom',$original,$candidateInput,$storagePreimage);
  check(is_wp_error($result)&&$result->get_error_code()==='mad4b_jetengine_native_hooks_uncertain','writer distinguishes hook exception from cache failure');
  $details=$result->get_error_data();
  check($details['database_commit_confirmed']&&$details['cache_delivery_confirmed']&&$details['native_hooks_delivery_state']==='entered_unconfirmed','hook uncertainty preserves separate commit and cache observations');
  check($entered===1&&$later===0&&$external()===$candidateInput['value']&&$ledger()===$baselineLedger,'partial hook delivery leaves committed source and acknowledged cache intent');
 }finally{remove_action('updated_post_meta',$throwing,9);remove_action('updated_postmeta',$nextHook,10);remove_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10);}
 if(is_file(ABSPATH.'cache-child.php'))$cacheChild('verify',$candidateInput['value']);
 // Exercise the actual failure finalizer on synthetic journal rows only.
 $finalizer=new ReflectionMethod('MAD4B_SCP_Reversible_Adapter_Mutations','finalize_provider_failure');
 $beforeHash=hash('sha256',$encode($saved['state']));
 $payload=$encode(['contract'=>'mad4b.rollback.adapter.v1','adapter_id'=>$nativeAdapter->id(),'ability'=>$nativeAbility,'restore_contract'=>$nativeAdapter->reversible_contract_for($nativeAbility),'target'=>$saved['target'],'state'=>$saved['state'],'storage_preimage'=>$storagePreimage]);
 $cases=[
  'mad4b_jetengine_native_hooks_uncertain'=>'native_hooks_delivery_unconfirmed',
  'mad4b_jetengine_native_postcommit_uncertain'=>'native_postcommit_readback_unconfirmed',
  'mad4b_jetengine_native_postcommit_changed'=>'native_postcommit_readback_changed',
  'mad4b_jetengine_native_commit_uncertain'=>'native_commit_unconfirmed',
  'mad4b_jetengine_native_rollback_uncertain'=>'native_rollback_unconfirmed',
 ];
 foreach($cases as $code=>$classification){
  $mid=wp_generate_uuid4();$journal=['mutation_id'=>$mid,'request_id'=>'fixture-hook-fault','server_id'=>'fixture','ability_name'=>$nativeAbility,'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'impact'=>'high','status'=>'executing','reversible'=>1,'before_sha256'=>$beforeHash,'after_sha256'=>'','rollback_payload'=>$payload,'rollback_payload_sha256'=>hash('sha256',$payload),'verification_code'=>'','error_code'=>'','created_at'=>$now,'updated_at'=>$now];
  check($wpdb->insert($mutations,$journal)===1,'synthetic native uncertainty journal seeded '.$classification);
  $err=$code===$result->get_error_code()?$result:new WP_Error($code,'synthetic uncertainty');
  $failure=$finalizer->invoke(null,$nativeAdapter,$nativeAbility,$nativeAdapter->provider_key(),$mid,$saved,$beforeHash,$err,$code);
  $record=MAD4B_SCP_Mutation_Manager::get($mid);$evidence=$failure->get_error_data()['mad4b_mutation_evidence'];
  check($record['status']==='verification_failed'&&$record['verification_code']===$classification&&$record['after_sha256']===''&&!MAD4B_SCP_Reversible_Adapter_Mutations::can_undo_record($record),'native uncertainty is not promoted to undo evidence '.$classification);
  check(!$evidence['restore_available']&&!$evidence['blind_retry_allowed']&&!$evidence['postcondition_recovery']['retry_reclaim_eligible']&&$evidence['postcondition_recovery']['reconciliation_required'],'native uncertainty requires reconciliation '.$classification);
  check($wpdb->delete($mutations,['mutation_id'=>$mid])===1,'synthetic native uncertainty journal removed '.$classification);
 }
 check($entered===1&&$later===0&&$external()===$candidateInput['value'],'journal classification does not replay hooks or source');
 update_post_meta($tour,'fixture_custom',$original);
 check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'native hook failure fixture restored');
 // Test the internal persistence primitive using a disposable synthetic journal.
 // No execution identity is installed and no provider dispatch is authorized.
 $checkpointMethod=new ReflectionMethod('MAD4B_SCP_Reversible_Adapter_Mutations','persist_native_effect_checkpoint');
 $mid=wp_generate_uuid4();$payloadSha=hash('sha256',$payload);
 $journal=['mutation_id'=>$mid,'request_id'=>'fixture-effect-checkpoint','server_id'=>'fixture','ability_name'=>$nativeAbility,'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'impact'=>'high','status'=>'executing','reversible'=>1,'before_sha256'=>$beforeHash,'after_sha256'=>'','rollback_payload'=>$payload,'rollback_payload_sha256'=>$payloadSha,'verification_code'=>'','error_code'=>'','created_at'=>$now,'updated_at'=>$now];
 check($wpdb->insert($mutations,$journal)===1,'effect checkpoint fixture seeds executing journal');
 $context=['contract'=>'mad4b.reversible-execution-context.v1','mutation_id'=>$mid,'ability'=>$nativeAbility,'adapter_id'=>$nativeAdapter->id(),'provider'=>$nativeAdapter->provider_key(),'target_type'=>$saved['target_type'],'target_id'=>$saved['target_id'],'before_sha256'=>$beforeHash,'rollback_payload_sha256'=>$payloadSha,'storage_preimage'=>$storagePreimage];
 $step=static fn($stage,$lease=null)=>$checkpointMethod->invoke(null,$context,$tour,'fixture_custom',$storagePreimage,$stage,$lease);
 $outside=static fn()=>$observer->get_row($observer->prepare("SELECT status,verification_code,after_sha256 FROM `{$mutations}` WHERE mutation_id=%s",$mid),ARRAY_A);
 check(!MAD4B_SCP_Reversible_Adapter_Mutations::checkpoint_native_effect($tour,'fixture_custom',$storagePreimage,'native_cache_confirmed'),'effect checkpoint public handoff requires original execution context');
 check(!$step('native_hooks_entered')&&!$step('native_source_persisted'),'effect checkpoint rejects skipped stage and missing lease');
 foreach(['rollback','commit'] as $mode){
  $lease=$guard::begin('jetengine_native_scalar',['outbox','mutations'],true,'REPEATABLE READ');
  check(!is_wp_error($lease),'effect checkpoint fixture transaction '.$mode);
  $closed=false;
  try{
   check($fixtureCustomCas($customMid,$tour,$original,$candidateInput['value'])===1,'effect checkpoint fixture writes synthetic row '.$mode);
   $wrong=$context;$wrong['rollback_payload_sha256']=str_repeat('0',64);
   check(!$checkpointMethod->invoke(null,$wrong,$tour,'fixture_custom',$storagePreimage,'native_source_persisted',$lease),'effect checkpoint refuses mismatched original payload '.$mode);
   check($step('native_source_persisted',$lease)&&!$step('native_source_persisted',$lease),'effect checkpoint exact transition once '.$mode);
   check($outside()['verification_code']===''&&$external()===$original,'independent connection cannot see uncommitted checkpoint or source '.$mode);
   $result=$mode==='rollback'?$guard::rollback($lease):$guard::commit($lease);$closed=true;
   check($result===true,'effect checkpoint closes transaction '.$mode);
  }finally{if(!$closed)$guard::rollback($lease);}
  if($mode==='rollback')check($outside()['verification_code']===''&&$external()===$original,'effect checkpoint rolls back with source');
  else check($outside()['verification_code']==='native_source_persisted'&&$external()===$candidateInput['value'],'effect checkpoint commits with source');
 }
 check(!$step('native_hooks_entered')&&$step('native_cache_confirmed')&&$outside()['verification_code']==='native_cache_confirmed','effect checkpoint records cache before entering hooks');
 check(!$step('native_hooks_returned')&&$step('native_hooks_entered')&&$outside()['verification_code']==='native_hooks_entered','effect checkpoint records entered hooks before return');
 check(!$step('native_hooks_not_required')&&$step('native_hooks_returned')&&$outside()['verification_code']==='native_hooks_returned','effect checkpoint refuses inconsistent branch and records return');
 $record=MAD4B_SCP_Mutation_Manager::get($mid);
 check($record['status']==='executing'&&$record['after_sha256']===''&&!MAD4B_SCP_Reversible_Adapter_Mutations::can_undo_record($record),'effect checkpoints never mint verified status or undo evidence');
 // The final reader must agree with the exact requested native value and
 // terminal effect checkpoint, not merely return an arbitrary state object.
 $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
 $after=$nativeAdapter->read_reversible_state($nativeAbility,$saved['target']);
 $completion=new ReflectionMethod('MAD4B_SCP_Reversible_Adapter_Mutations','native_completion_error');
 $validateCompletion=static fn($state,$preimage=null)=>$completion->invoke(null,$mid,$saved,$beforeHash,$payload,$preimage??$storagePreimage,$candidateInput,$state);
 check($validateCompletion($after)===null,'native completion accepts exact physical logical readback and terminal checkpoint');
 check($validateCompletion(['exists'=>true,'value'=>'different fixture value'])==='mad4b_jetengine_native_postcommit_changed','native completion rejects different final provider value');
 check($validateCompletion(new WP_Error('fixture_readback_failed'))==='mad4b_jetengine_native_postcommit_uncertain','native completion rejects unavailable final readback');
 $wrongPreimage=$storagePreimage;$wrongPreimage['storage_row_identity_sha256']=str_repeat('f',64);
 check($validateCompletion($after,$wrongPreimage)==='mad4b_jetengine_native_postcommit_uncertain','native completion rejects mismatched storage row');
 check($wpdb->update($mutations,['verification_code'=>'native_hooks_entered'],['mutation_id'=>$mid])===1,'fixture simulates incomplete effect checkpoint');
 check($validateCompletion($after)==='mad4b_jetengine_native_effect_checkpoint_uncertain','native completion rejects incomplete hook checkpoint');
 check($wpdb->update($mutations,['verification_code'=>'native_hooks_returned'],['mutation_id'=>$mid])===1,'fixture restores terminal effect checkpoint');
 $reviewEffect=static fn()=>MAD4B_SCP_Dynamic_Recovery::review_native_effect_checkpoint($mid);
 $observed=$reviewEffect();
 check($observed['state']==='LOCAL_CHECKPOINT_OBSERVED'&&$observed['checkpoint']==='native_hooks_returned'&&$observed['review_next']==='review_readback_and_effects','dynamic recovery observes original local checkpoint');
 check(!$observed['authorizing']&&!$observed['execution_ready']&&!$observed['hook_replay_qualified']&&!$observed['provider_receipt_verified']&&$reviewEffect()===$observed,'checkpoint recovery review stable and nonauthorizing');
 $actor=get_current_user_id();wp_set_current_user(0);
 try{check($reviewEffect()['state']==='CHECKPOINT_UNQUALIFIED','checkpoint recovery requires existing operator capability');}finally{wp_set_current_user($actor);}
 $err=new WP_Error('mad4b_jetengine_native_postcommit_uncertain','synthetic readback uncertainty');
 $failure=$finalizer->invoke(null,$nativeAdapter,$nativeAbility,$nativeAdapter->provider_key(),$mid,$saved,$beforeHash,$err,$err->get_error_code());
 $record=MAD4B_SCP_Mutation_Manager::get($mid);
 check($record['status']==='verification_failed'&&$record['verification_code']==='native_hooks_returned'&&$record['error_code']===$err->get_error_code()&&$record['after_sha256']==='','failure finalization preserves last durable checkpoint separately from error');
 $evidence=$failure->get_error_data()['mad4b_mutation_evidence'];
 check($evidence['native_effect_checkpoint']==='native_hooks_returned'&&$evidence['native_failure_classification']==='native_postcommit_readback_unconfirmed'&&!$evidence['restore_available'],'failure evidence distinguishes stage and error without restore');
 $observed=$reviewEffect();
 check($observed['state']==='LOCAL_CHECKPOINT_OBSERVED'&&$observed['journal_status']==='verification_failed'&&$observed['checkpoint']==='native_hooks_returned','dynamic recovery reads checkpoint after failure finalization');
 check($observed['cache_intent']['state']==='INTENT_ABSENT_UNPROVEN'&&!$observed['cache_intent']['delivery_confirmed'],'missing custom cache intent is not a delivery receipt');
 $bindingMethod=new ReflectionMethod($cacheLifecycle,'custom_intent_journal_binding');
 $binding=$bindingMethod->invoke(null,$context,$tour,'fixture_custom',$storagePreimage);
 check($binding===['mutation_id'=>$mid,'rollback_payload_sha256'=>$payloadSha,'preimage_sha256'=>$storagePreimage['evidence_sha256']],'native intent correlation derives exact original journal binding');
 check($bindingMethod->invoke(null,$context,$tour,'another_field',$storagePreimage)===null,'native intent binding refuses different field');
 $boundIntent=$pending;$boundIntent['journal_binding']=$binding;
 $putIntent=static fn($intent)=>$cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey,$intent){$rows[$objectKey]=$intent;return $rows;});
 check($putIntent($pending)&&$reviewEffect()['cache_intent']['state']==='INTENT_UNBOUND','legacy pending intent is not attributed to journal');
 check($putIntent($boundIntent),'fixture persists local correlated intent');
 $joined=$reviewEffect();
 check($joined['cache_intent']['state']==='EXACT_PENDING_INTENT_OBSERVED'&&$joined['cache_intent']['intent_sha256']===hash('sha256',serialize($boundIntent))&&!$joined['cache_intent']['delivery_confirmed']&&!$joined['execution_ready'],'dynamic recovery joins exact pending local intent without granting recovery');
 $otherIntent=$boundIntent;$otherIntent['journal_binding']['mutation_id']=wp_generate_uuid4();
 check($putIntent($otherIntent)&&$reviewEffect()['cache_intent']['state']==='OTHER_MUTATION_INTENT','dynamic recovery refuses attribution of a different mutation intent');
 $badIntent=$boundIntent;$badIntent['journal_binding']['rollback_payload_sha256']=str_repeat('f',64);
 check($putIntent($badIntent)&&$reviewEffect()['cache_intent']['state']==='INTENT_BINDING_MISMATCH','dynamic recovery detects mismatched original envelope binding');
 $badIntent=$boundIntent;$badIntent['storage_row_identity_sha256']=str_repeat('f',64);
 check($putIntent($badIntent)&&$reviewEffect()['cache_intent']['state']==='INTENT_BINDING_MISMATCH','dynamic recovery detects mismatched physical row binding');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($objectKey){unset($rows[$objectKey]);return $rows;})&&$reviewEffect()['cache_intent']['state']==='INTENT_ABSENT_UNPROVEN','fixture removes intent without inferring delivery');
 $obsKey='object-delivery:'.$mid;
 check($putIntent($boundIntent),'fixture restores exact journal bound cache intent');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($obsKey){$rows[$obsKey]=['state'=>'fixture_conflict'];return $rows;}),'fixture seeds conflicting delivery observation');
 $recovery=$cacheLifecycle::recover_object_intents(1,$boundIntent);
 check($recovery['failed']===1&&$ledger()[$objectKey]===$boundIntent&&$ledger()[$obsKey]===['state'=>'fixture_conflict'],'delivery conflict retains pending intent and prior observation');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($obsKey){unset($rows[$obsKey]);return $rows;}),'fixture clears conflicting observation');
 if(is_file(ABSPATH.'cache-child.php')){
  $interrupt=static function($mode,$inspect,$argument=null)use($tour,$mid){
   $proc=proc_open([PHP_BINARY,'/fixture-wp/cache-child.php',(string)$tour,$argument??$mid,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
   if(!is_resource($proc))throw new RuntimeException('crash fixture child start failed');
   stream_set_timeout($pipes[1],15);$reached=false;
   try{
    while(($line=fgets($pipes[1]))!==false){echo $line;if(trim($line)==='FIXTURE_CRASH_BARRIER'){$reached=true;break;}}
    check($reached,'independent PHP process reaches '.$mode.' barrier');
    $inspect();
   }finally{
    proc_terminate($proc,9);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($proc);if(!$reached)echo $stderr.PHP_EOL;
   }
   check($exit===137||$exit===9||$exit===-1,'isolated PHP process terminated at '.$mode);
  };
  $interrupt('interrupt-before-ack',static function()use($ledger,$objectKey,$boundIntent,$obsKey,$external,$candidateInput){
   $rows=$ledger();check($rows[$objectKey]===$boundIntent&&!isset($rows[$obsKey])&&$external()===$candidateInput['value'],'uncommitted acknowledgement invisible to independent connection');
  });
  check($ledger()[$objectKey]===$boundIntent&&!isset($ledger()[$obsKey])&&$external()===$candidateInput['value'],'process death rolls back only acknowledgement while retaining committed source');
  $interrupt('interrupt-after-ack',static function()use($ledger,$objectKey,$obsKey,$external,$candidateInput){
   $rows=$ledger();check(!isset($rows[$objectKey])&&is_array($rows[$obsKey]??null)&&$external()===$candidateInput['value'],'committed acknowledgement visible before process death');
  });
  check(!isset($ledger()[$objectKey])&&isset($ledger()[$obsKey]),'process death after acknowledgement retains durable evidence');
 }else {
  $recovery=$cacheLifecycle::recover_object_intents(1,$boundIntent);
  check($recovery['observed_absent']===1&&$recovery['failed']===0,'in-process original worker acknowledges exact intent');
 }
 $durable=$ledger();$observation=$durable[$obsKey]??null;
 check(!isset($durable[$objectKey])&&is_array($observation),'worker atomically replaces pending intent with durable local observation');
 check($observation['journal_binding']===$binding&&$observation['intent_sha256']===hash('sha256',serialize($boundIntent))&&$observation['intent_revision']===$boundIntent['revision']&&!$observation['provider_receipt_verified'],'independent connection observes exact original intent binding without provider receipt');
 $joined=$reviewEffect();
 check($joined['cache_intent']['local_delivery_observation']==='LOCAL_ABSENCE_OBSERVED'&&$joined['cache_intent']['observation_sha256']===$observation['observation_sha256']&&!$joined['cache_intent']['delivery_confirmed']&&!$joined['execution_ready'],'dynamic recovery observes durable local delivery without authorizing execution');
 $cacheStatus=$control::status();
 check($cacheStatus['object_delivery_observations']===1&&$cacheStatus['total_routes']===0&&$cacheStatus['object_cache_pending']===1,'local delivery observation does not enter route or pending counts');
 check($cacheLifecycle::recover_object_intents(1,$boundIntent)['state']==='EXACT_INTENT_UNAVAILABLE'&&$ledger()[$obsKey]===$observation,'repeat exact recovery preserves original observation');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($obsKey){$rows[$obsKey]['intent_revision']=str_repeat('f',24);return $rows;})&&$reviewEffect()['cache_intent']['local_delivery_observation']==='UNQUALIFIED','modified delivery observation fails integrity review');
 check($cacheLifecycle::mutate_route_ledger(static function($rows)use($obsKey){unset($rows[$obsKey]);return $rows;})&&$ledger()===$baselineLedger,'fixture removes local observation and preserves unrelated ledger');
 check($external()===$candidateInput['value'],'local delivery observation never replays source mutation');


 check($wpdb->update($mutations,['rollback_payload_sha256'=>str_repeat('f',64)],['mutation_id'=>$mid])===1&&$reviewEffect()['state']==='CHECKPOINT_UNQUALIFIED','checkpoint review refuses corrupted rollback envelope');
 check($wpdb->update($mutations,['rollback_payload_sha256'=>$payloadSha],['mutation_id'=>$mid])===1,'fixture restores original envelope digest');
 check($external()===$candidateInput['value']&&!MAD4B_SCP_Reversible_Adapter_Mutations::can_undo_record(MAD4B_SCP_Mutation_Manager::get($mid)),'checkpoint review and failure classification leave source unchanged and undo unavailable');
 check($wpdb->delete($mutations,['mutation_id'=>$mid])===1,'effect checkpoint synthetic journal removed');
 $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
 update_post_meta($tour,'fixture_custom',$original);
 check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'effect checkpoint fixture restored');
 if(is_file(ABSPATH.'cache-child.php')){
  $headBefore=$cacheLifecycle::observe_resource_generation($tour);
  $cacheChild('verify',$original);
  $cacheChild('warm',$original);
  $interrupt('interrupt-before-source-commit',static function()use($ledger,$baselineLedger,$external,$original,$cacheLifecycle,$tour,$headBefore){
   check($external()===$original,'source invisible before writer commit');
   check($ledger()===$baselineLedger,'outbox invisible before writer commit');
   check($cacheLifecycle::observe_resource_generation($tour)===$headBefore,'generation invisible before writer commit');
  },$original);
  check($external()===$original&&$ledger()===$baselineLedger&&$cacheLifecycle::observe_resource_generation($tour)===$headBefore,'writer death before commit rolls back source intent and generation');
  $cacheChild('verify',$original);
  $interrupt('interrupt-after-source-commit',static function()use($ledger,$objectKey,$external,$candidateInput,$cacheLifecycle,$tour,$headBefore){
   check($external()===$candidateInput['value']&&isset($ledger()[$objectKey])&&$cacheLifecycle::observe_resource_generation($tour)!==$headBefore,'source intent and generation durable before writer delivery begins');
  },$original);
  $crashIntent=$ledger()[$objectKey]??null;
  check(is_array($crashIntent)&&$external()===$candidateInput['value'],'writer death after source commit retains exact pending intent');
  $cacheChild('stale',$original);
  $cacheChild('local-recovery',$original);
  check($ledger()[$objectKey]===$crashIntent&&$external()===$candidateInput['value'],'request-local recovery preserves durable work for persistent recovery');
  $cacheChild('stale',$original);
  $delivery=$cacheLifecycle::recover_object_intents(1,$crashIntent);
  check($delivery['observed_absent']===1&&$delivery['failed']===0&&$ledger()===$baselineLedger&&$external()===$candidateInput['value'],'recovery after writer death repairs cache without replaying source');
  $cacheChild('verify',$candidateInput['value']);
  $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
  update_post_meta($tour,'fixture_custom',$original);
  check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'source crash fixture restored');
  // Reproduce the remaining native race with an actual JetEngine reader,
  // then qualify the existing request-local group policy without changing production.
  foreach(['late-fill','late-fill-local'] as $mode){
   $proc=proc_open([PHP_BINARY,'/fixture-wp/cache-child.php',(string)$tour,$original,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
   if(!is_resource($proc))throw new RuntimeException('late fill fixture child start failed');
   stream_set_timeout($pipes[1],15);$ready=false;$completed=false;
   try{
    while(($line=fgets($pipes[1]))!==false){echo $line;if(trim($line)==='FIXTURE_READER_READY'){$ready=true;break;}}
    check($ready,'old JetEngine reader reaches snapshot barrier '.$mode);
    add_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10,3);
    try{$written=$primitive->invoke($nativeAdapter,$tour,'fixture_custom',$original,$candidateInput,$storagePreimage);explain($written);check($written===true&&$external()===$candidateInput['value']&&$ledger()===$baselineLedger,'native writer commits and acknowledges before delayed fill '.$mode);}
    finally{remove_filter('mad4b_scp_jetengine_field_write_allowed',$allowFixture,10);}
    // The writer's final readback may warm current data. Remove only that
    // disposable key so the old reader exercises the native cache-miss path.
    wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
    fwrite($pipes[0],"continue\n");fclose($pipes[0]);unset($pipes[0]);
    $stdout=stream_get_contents($pipes[1]);echo $stdout;$completed=true;
   }finally{
    if(!$completed)proc_terminate($proc,9);
    foreach([0,1] as $index)if(isset($pipes[$index]))fclose($pipes[$index]);
    $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($proc);
   }
   check($exit===0,'delayed native reader exits '.$mode.' '.$stderr);
   if($mode==='late-fill')$cacheChild('stale',$original);
   else $cacheChild('verify',$candidateInput['value']);
   $db->reset_found_items_cache();wp_cache_delete($storage->get_cache_key($tour),'jet_engine_custom_tables');
   update_post_meta($tour,'fixture_custom',$original);
   check($physicalCustom()===$initial&&$ledger()===$baselineLedger,'late fill experiment restores source and ledger '.$mode);
  }

 }
 $observer->close();
}
// Structured SQL source observations and native CCT definition consumers.
require_once '/package/includes/class-mad4b-scp-query-cache-dependencies.php';
$registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
$project=static fn($id,$type,$base,$dynamic=[])=>MAD4B_SCP_Query_Cache_Dependencies::project(['id'=>$id,'args'=>serialize(['query_type'=>$type,$type=>$base,'__dynamic_'.$type=>$dynamic])],$registry);
$sql=$project(901,'sql',['table'=>'fixture_source','use_join'=>true,'join_tables'=>[['table'=>'fixture_join'],['table'=>'fixture_join']]]);
check(array_column($sql['dependencies'],'key')===['fixture_source','fixture_join','fixture_join']&&!$sql['activation_qualified'],'structured SQL table and repeated join candidates');
check(MAD4B_SCP_Query_Cache_Dependencies::affected([$sql],'sql_table_candidate','fixture_join')['observed_query_ids']===['901'],'join dependency deduplicated by query identity');
$off=$project(902,'sql',['table'=>'fixture_source','use_join'=>false,'join_tables'=>[['table'=>'fixture_join']]]);
check(array_column($off['dependencies'],'key')===['fixture_source'],'disabled join not projected');
$advanced=$project(903,'sql',['table'=>'fixture_source','advanced_mode'=>true,'manual_query'=>'SELECT * FROM {prefix}fixture_other','count_query'=>'SELECT COUNT(*) FROM {prefix}fixture_count']);
check(!$advanced['dependencies']&&in_array('advanced_sql_dependency_review',$advanced['review'],true),'advanced SQL and count query not guessed');
$dynamic=$project(904,'sql',['table'=>'fixture_source','use_join'=>true,'join_tables'=>[['table'=>'fixture_join']]],['table'=>'%dynamic_table%','join_tables'=>['x'=>'%dynamic_join%']]);
check(!array_filter($dynamic['dependencies'],static fn($d)=>$d['kind']==='sql_table_candidate')&&in_array('sql_join_context_review',$dynamic['review'],true),'dynamic tables not projected as fixed identity');
$invalid=$project(905,'sql',['table'=>'other_schema.fixture_source']);
check(!$invalid['dependencies']&&in_array('sql_table_unresolved',$invalid['review'],true),'nonlocal table expression not projected');
$dynCct=$project(906,'custom-content-type',['content_type'=>'fixture_rows'],['content_type'=>'%current_type%']);
check(!array_filter($dynCct['dependencies'],static fn($d)=>$d['kind']==='cct'),'dynamic override suppresses literal CCT selector');
$module=\Jet_Engine\Modules\Custom_Content_Types\Module::instance();
$data=$module->manager->data;
$data->set_request(['name'=>'Fixture cache consumers','slug'=>'fixture_cache_consumers','args'=>[],'meta_fields'=>[]]);
$cctId=$data->create_item(false);
check(ctype_digit((string)$cctId)&&(int)$cctId>0,'native CCT definition stored');
$data->reset_raw_cache();
$queryManager=\Jet_Engine\Query_Builder\Manager::instance();
$cctQueryManager=\Jet_Engine\Modules\Custom_Content_Types\Query_Builder\Manager::instance();
if(!isset($queryManager->editor->get_types()['custom-content-type']))$cctQueryManager->register_editor_component($queryManager->editor);
check(isset($queryManager->editor->get_types()['custom-content-type']),'native CCT query editor registered');
$cacheQuery=fixture_native_create('add-query',['general_settings'=>['name'=>'Fixture CCT cache','query_type'=>'custom-content-type','custom-content-type'=>['content_type'=>'fixture_cache_consumers'],'cache_query'=>true]]);
\Jet_Engine\Query_Builder\Manager::instance()->data->reset_raw_cache();
$cacheListing=wp_insert_post(['post_type'=>$j->listings->post_type->slug(),'post_title'=>'Fixture CCT query listing','post_status'=>'publish'],true);
check(is_int($cacheListing)&&$cacheListing>0,'native CCT listing fixture created');
update_post_meta($cacheListing,'_elementor_page_settings',['listing_source'=>'query']);
update_post_meta($cacheListing,'_listing_data',['source'=>'query']);
update_post_meta($cacheListing,'_query_id',$cacheQuery);
$impact=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['cct::fixture_cache_consumers']);
check(!is_wp_error($impact),'CCT definition graph observed');
$consumers=array_column($impact['consumers'],null,'node');
check(isset($consumers['query:'.$cacheQuery])&&($consumers['listing:'.$cacheListing]['distance']??null)===2,'CCT query and listing reached by native reverse reference');
check(!$impact['complete_graph']&&!$impact['authorizing']&&!$impact['execution_ready'],'CCT consumer graph never authorizes execution');
// Bind SQL sources to the original runtime registry's observed table targets.
$cctFactory=$module->manager->get_content_types('fixture_cache_consumers');
if(!$cctFactory){
 $cctFactory=new \Jet_Engine\Modules\Custom_Content_Types\Factory(['slug'=>'fixture_cache_consumers','name'=>'Fixture cache consumers','has_single'=>false],[],(int)$cctId);
 $module->manager->register_instance('fixture_cache_consumers',$cctFactory);
}
$cctFactory->db->create_table();
$sqlTable=substr($cctFactory->db->table(),strlen($wpdb->prefix));
$customTable=substr($storage->db->table(),strlen($wpdb->prefix));
$registerSQL=static function($name,$base){
 $id=fixture_native_create('add-query',['general_settings'=>['name'=>$name,'query_type'=>'sql','sql'=>$base,'cache_query'=>true]]);
 \Jet_Engine\Query_Builder\Manager::instance()->data->reset_raw_cache();
 return $id;
};
$sqlId=$registerSQL('Fixture physical CCT SQL',['table'=>$sqlTable,'use_join'=>false]);
$sqlCustom=$registerSQL('Fixture physical custom SQL',['table'=>$customTable,'use_join'=>false]);
$sqlUnknown=$registerSQL('Fixture missing SQL',['table'=>'fixture_unobserved_table','use_join'=>false]);
$sqlAdvanced=$registerSQL('Fixture manual SQL',['table'=>$sqlTable,'advanced_mode'=>true,'manual_query'=>'SELECT * FROM {prefix}'.$sqlTable]);
$sqlListing=wp_insert_post(['post_type'=>$j->listings->post_type->slug(),'post_title'=>'Fixture physical SQL listing','post_status'=>'publish'],true);
update_post_meta($sqlListing,'_elementor_page_settings',['listing_source'=>'query']);
update_post_meta($sqlListing,'_listing_data',['source'=>'query']);
update_post_meta($sqlListing,'_query_id',$sqlId);
$impact=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['cct::fixture_cache_consumers']);
check(!is_wp_error($impact),'physical CCT consumer graph observed');
$consumer=array_column($impact['consumers'],null,'node');
check(($consumer['query:'.$sqlId]['basis']??null)==='query_physical_table_owner_candidate','SQL table resolves registered physical CCT owner');
check(($consumer['listing:'.$sqlListing]['distance']??null)===2,'physical CCT SQL consumer reaches native listing');
check(!isset($consumer['query:'.$sqlUnknown],$consumer['query:'.$sqlAdvanced])&&!isset($consumer['query:'.$sqlUnknown])&&!isset($consumer['query:'.$sqlAdvanced]),'unobserved table and manual SQL not assigned to CCT');
$impact=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['posts::fixture_tours']);
check(!is_wp_error($impact),'physical custom metadata consumer graph observed');
$consumer=array_column($impact['consumers'],null,'node');
check(($consumer['query:'.$sqlCustom]['basis']??null)==='query_physical_table_owner_candidate','SQL table resolves registered custom metadata owner');
check(!$impact['authorizing']&&!$impact['runtime_effect_verified']&&!$impact['complete_graph'],'physical table consumers remain advisory');
// Native relation definitions and shared/dedicated physical consumer identities.
$relationIds=[];$relationInstances=[];
foreach(['shared_a'=>false,'shared_b'=>false,'dedicated'=>true] as $name=>$dedicated){
 $args=['name'=>'Fixture cache '.$name,'parent_object'=>'posts::fixture_tours','child_object'=>'posts::fixture_rates','type'=>'many_to_many','db_table'=>$dedicated];
 $j->relations->data->set_request($args+['meta_fields'=>[]]);
 $rid=(string)$j->relations->data->create_item(false);
 check(ctype_digit($rid)&&(int)$rid>0,'native relation definition '.$name);
 $j->relations->data->reset_raw_cache();
 $instance=new \Jet_Engine\Relations\Relation((int)$rid,$args,true);
 foreach([$instance->db,$instance->meta_db] as $store){
  $table=$store->table();
  if($wpdb->get_var($wpdb->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY %s',$table))!==$table)$store->create_table();
 }
 $j->relations->add_active_relation((int)$rid,$instance);
 $relationIds[$name]=$rid;$relationInstances[$name]=$instance;
}
$a=$relationInstances['shared_a'];$b=$relationInstances['shared_b'];$d=$relationInstances['dedicated'];
check($a->db->table()===$b->db->table()&&$a->db->table()!==$d->db->table(),'shared and dedicated physical relation identities');
foreach([$a->db,$d->db,$d->meta_db] as $store){
 $table=$store->table();
 $indexes=$wpdb->get_results($wpdb->prepare('SELECT INDEX_NAME,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY %s ORDER BY INDEX_NAME,SEQ_IN_INDEX',$table),ARRAY_A);
 check(is_array($indexes)&&!$wpdb->last_error&&in_array('_ID',array_column($indexes,'COLUMN_NAME'),true),'physical relation primary index observed '.$table);
 echo 'RELATION_INDEX_OBSERVATION '.wp_json_encode(['table'=>$table,'indexes'=>$indexes]).PHP_EOL;
}
$sharedSql=$registerSQL('Fixture shared relation SQL',['table'=>substr($a->db->table(),strlen($wpdb->prefix))]);
$dedicatedSql=$registerSQL('Fixture dedicated relation SQL',['table'=>substr($d->db->table(),strlen($wpdb->prefix))]);
$dedicatedMetaSql=$registerSQL('Fixture dedicated relation metadata SQL',['table'=>substr($d->meta_db->table(),strlen($wpdb->prefix))]);
$relListing=wp_insert_post(['post_type'=>$j->listings->post_type->slug(),'post_title'=>'Fixture relation listing','post_status'=>'publish'],true);
update_post_meta($relListing,'_elementor_page_settings',['listing_source'=>'query']);
update_post_meta($relListing,'_listing_data',['source'=>'query']);
update_post_meta($relListing,'_query_id',$sharedSql);
foreach($relationIds as $name=>$rid){
 $impact=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['relation::'.$rid]);
 check(!is_wp_error($impact),'exact registered relation seed '.$name);
 $consumers=array_column($impact['consumers'],null,'node');
 if($name==='dedicated'){
  check(isset($consumers['query:'.$dedicatedSql],$consumers['query:'.$dedicatedMetaSql])&&!isset($consumers['query:'.$sharedSql]),'dedicated relation edge and metadata consumers separated');
 }else{
  check(isset($consumers['query:'.$sharedSql])&&($consumers['listing:'.$relListing]['distance']??null)===2&&!isset($consumers['query:'.$dedicatedSql]),'shared table consumers retained for '.$name);
 }
 check(!$impact['runtime_effect_verified']&&!$impact['execution_ready']&&!$impact['authorizing'],'relation table impact not execution authority '.$name);
}
$missing=MAD4B_SCP_Resource_Dependencies::inspect_definition_consumers(['relation::9999999999']);
check(!is_wp_error($missing)&&in_array('relation_seed_missing',$missing['blockers'],true)&&!$missing['consumers'],'missing relation seed does not invent consumers');
if(!class_exists('WP_CLI')){class WP_CLI {}}
require '/package/tests/cache-event-contract-runtime.php';
// The codec and private generation participant do not authorize a source write.
$genCodec=MAD4B_Cache_Generation_Identity_V1::class;
$genOwner=MAD4B_Cache_Lifecycle_V1::class;
$genGuard=MAD4B_SCP_Database_Transaction_Guard::class;
check($genCodec::option_name(123)==='mad4b_cache_resource_generation_v1_post_meta_123','existing post generation identity unchanged');
check($genCodec::option_name(123,'term_meta')!==$genCodec::option_name(123),'post and term generation isolated');
check($genCodec::option_name('alloptions','options')!==$genCodec::option_name('notoptions','options'),'shared option scopes distinct');
check($genCodec::option_name('mad4b_cache_lifecycle_routes_v1','options')===null&&$genCodec::option_name('mad4b_cache_resource_generation_v1_post_meta_123','options')===null,'recursive ledger and generation keys refused');
check($genCodec::key(123,'term_meta',str_repeat('a',64))!==$genCodec::key(123,'post_meta',str_repeat('a',64))&&$genCodec::key(123,'term_meta','invalid')===null,'namespace codec exact and group isolated');
$deps=[['group'=>'term_meta','key'=>123,'scope'=>'native_metadata_object'],['group'=>'options','key'=>'alloptions','scope'=>'shared_bucket'],['group'=>'options','key'=>'notoptions','scope'=>'shared_bucket'],['group'=>'options','key'=>'fixture_generation_probe','scope'=>'individual_option'],['group'=>'options','key'=>'alloptions','scope'=>'shared_bucket'],['group'=>'post_meta','key'=>123,'scope'=>'native_metadata_object']];
$projection=$genOwner::preview_object_dependencies($deps);
check(count($projection['objects'])===5&&$projection['rejected']===0&&!$projection['authorizing']&&!$projection['persist_qualified'],'typed dependencies deduplicate shared buckets without write grant');
check($projection===$genOwner::preview_object_dependencies(array_reverse($deps)),'dependency projection stable across event order');
check($genOwner::preview_object_dependencies([['group'=>'options','key'=>'alloptions','scope'=>'individual_option']])['rejected']===1,'incorrect option scope rejected');
check($genOwner::preview_object_dependencies(array_fill(0,201,$deps[0]))['truncated'],'oversized dependency projection explicitly truncated');
$genCapture=new ReflectionMethod($genOwner,'capture_owned_metadata_generation');
$genAdvance=new ReflectionMethod($genOwner,'advance_owned_generation');
$optCapture=new ReflectionMethod($genOwner,'capture_owned_option_generations');
$optAdvance=new ReflectionMethod($genOwner,'advance_owned_option_generations');
$termProbe=987654321;
$optProbe='fixture_generation_probe';
$physicalGen=static fn($name)=>$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$name));
$termName=$genCodec::option_name($termProbe,'term_meta');
$optNames=array_map(static fn($k)=>$genCodec::option_name($k,'options'),['alloptions','notoptions',$optProbe]);
check($genOwner::observe_term_generation($termProbe)['state']==='HEAD_ABSENT','uninitialized term head observed without mutation');
check($optCapture->invoke(null,[],$optProbe)===null,'private participant refuses missing owned lease');
foreach(['rollback','commit'] as $genMode){
 $genLease=$genGuard::begin('fixture_generation_identity',['outbox'],true);
 check(is_array($genLease),'native generation lease '.$genMode);
 try{
  $termHead=$genCapture->invoke(null,$genLease,$termProbe,'term_meta');
  $optHeads=$optCapture->invoke(null,$genLease,$optProbe);
  check($termHead['head']['state']==='HEAD_ABSENT'&&count($optHeads)===3,'capture term and three option scopes '.$genMode);
  check($genAdvance->invoke(null,$genLease,$termProbe,$termHead['connection_id'],$termHead,'term_meta'),'advance term within owned transaction '.$genMode);
  check($optAdvance->invoke(null,$genLease,$optProbe,$optHeads),'advance three option scopes within owned transaction '.$genMode);
  check(!$optAdvance->invoke(null,$genLease,$optProbe,$optHeads),'stale option preimage refused '.$genMode);
  check($genOwner::observe_term_generation($termProbe)['state']==='HEAD_UNAVAILABLE','observer refuses caller transaction '.$genMode);
  check($genGuard::$genMode($genLease)===true,'native generation transaction '.$genMode);
 }finally{if($genGuard::lease_is_current($genLease))$genGuard::rollback($genLease);}
 $values=array_map($physicalGen,$optNames);
 if($genMode==='rollback')check($physicalGen($termName)===null&&$values===[null,null,null],'rollback removes every generation head');
 else check($genOwner::observe_term_generation($termProbe)['state']==='HEAD_OBSERVED'&&count(array_unique($values))===3&&!in_array(null,$values,true),'commit persists distinct typed generation heads');
}
// Candidate option scope: native transaction snapshot, no live drop-in binding.
$openRead=new ReflectionMethod($genOwner,'open_option_read_scope');
$openWrite=new ReflectionMethod($genOwner,'open_option_write_scope');
$resolveKey=new ReflectionMethod($genOwner,'resolve_option_read_scope_key');
$observeNamespace=new ReflectionMethod($genOwner,'observe_option_namespace');
$closeScope=new ReflectionMethod($genOwner,'close_option_read_scope');
$scopeKey=$optProbe;
$beforeScope=$observeNamespace->invoke(null,$scopeKey);
check(is_array($beforeScope)&&count($beforeScope['heads'])===3&&!$beforeScope['transaction_active']&&!$beforeScope['cache_binding_qualified'],'three physical option heads observed outside transaction');
check($observeNamespace->invoke(null,'alloptions')===null&&$observeNamespace->invoke(null,$genOwner::OPTION)===null,'reserved option namespace rejected');
check($observeNamespace->invoke(null,'fixture_uninitialized_scope')===null,'incomplete option namespace refused');
check(!$openRead->invoke(null,$scopeKey,[]),'reader refuses absent lease');
$scopeLease=$genGuard::begin('fixture_option_implicit',['outbox'],true);
check(is_array($scopeLease)&&!$openRead->invoke(null,$scopeKey,$scopeLease),'implicit isolation cannot bind reader');
check($genGuard::rollback($scopeLease)===true,'implicit isolation lease closed');
$scopeLease=$genGuard::begin('fixture_option_scope_read',['outbox'],true,'REPEATABLE READ');
check(is_array($scopeLease)&&$openRead->invoke(null,$scopeKey,$scopeLease),'explicit repeatable read scope opens');
check(!$openRead->invoke(null,$scopeKey,$scopeLease),'nested reader cannot replace scope');
$oldScope=$observeNamespace->invoke(null,$scopeKey);
$oldKeys=[];
foreach($oldScope['heads'] as $k=>$v){
 $oldKeys[$k]=$resolveKey->invoke(null,$k);
 check($oldKeys[$k]===['state'=>'BOUND','key'=>$genCodec::key($k,'options',$v)],'exact captured option key '.$k);
}
check($resolveKey->invoke(null,'fixture_unrelated_option')===['state'=>'UNBOUND','key'=>null],'unrelated option remains unbound');
$writer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
try{
 $reader=$wpdb;
 try{$wpdb=$writer;check($resolveKey->invoke(null,$scopeKey)['state']==='SCOPE_INVALID','replacement wpdb rejected');}
 finally{$wpdb=$reader;}
 check($resolveKey->invoke(null,$scopeKey)===$oldKeys[$scopeKey],'original reader retains binding after temporary object swap');
 check($writer->query('START TRANSACTION')!==false,'independent generation writer starts');
 foreach($oldScope['heads'] as $k=>$v){
  $next=bin2hex(random_bytes(32));
  check($writer->query($writer->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$next,$genCodec::option_name($k,'options'),$v))===1,'independent head advances '.$k);
 }
 check($writer->query('COMMIT')!==false,'independent generation writer commits');
 check($observeNamespace->invoke(null,$scopeKey)===$oldScope,'reader snapshot retains all three previous heads');
 foreach($oldKeys as $k=>$v)check($resolveKey->invoke(null,$k)===$v,'late reader retains original key '.$k);
 check($genGuard::rollback($scopeLease)===true,'original reader rolls back');
 check($resolveKey->invoke(null,$scopeKey)['state']==='UNBOUND','verified rollback retires scope');
 $fresh=$observeNamespace->invoke(null,$scopeKey);
 check(is_array($fresh)&&$fresh['heads']!==$oldScope['heads'],'fresh reader sees new generation set');
 foreach($fresh['heads'] as $k=>$v)check($v!==$oldScope['heads'][$k],'fresh generation distinct '.$k);
}finally{
 if($genGuard::lease_is_current($scopeLease))$genGuard::rollback($scopeLease);
 $writer->close();
}
$scopeLease=$genGuard::begin('fixture_option_scope_write',['outbox'],true,'REPEATABLE READ');
check(is_array($scopeLease),'writer scope fixture owns transaction');
try{
 $pre=$optCapture->invoke(null,$scopeLease,$scopeKey);
 $bad=$pre;unset($bad[$scopeKey]);
 check(!$openWrite->invoke(null,$scopeKey,$scopeLease,$bad),'incomplete writer preimage refused');
 check($openWrite->invoke(null,$scopeKey,$scopeLease,$pre),'writer opens scratch scope from locked preimage');
 foreach($fresh['heads'] as $k=>$v){
  $r=$resolveKey->invoke(null,$k);
  check($r['state']==='BOUND'&&$r['key']!==$genCodec::key($k,'options',$v),'scratch key isolated '.$k);
 }
 check(!$openRead->invoke(null,$scopeKey,$scopeLease),'writer scope cannot be replaced by reader');
 check($genGuard::commit($scopeLease)===true,'writer scope commit verified');
 check($resolveKey->invoke(null,$scopeKey)['state']==='UNBOUND','verified commit retires writer scratch');
 check($observeNamespace->invoke(null,$scopeKey)===$fresh,'scratch heads never persisted');
}finally{if($genGuard::lease_is_current($scopeLease))$genGuard::rollback($scopeLease);}
// Private typed outbox participant, real DB, no qualified provider delivery.
$optionPersist=new ReflectionMethod($genOwner,'persist_owned_option_intents');
$termPersist=new ReflectionMethod($genOwner,'persist_owned_term_intents');
$routeBlocked=new ReflectionMethod($genOwner,'route_waits_for_object');
$u1='https://fixture.invalid/typed-outbox-one/';
$u2='https://fixture.invalid/typed-outbox-two/';
$i1=$genOwner::build_route_intents([$u1],'native_option_change');
$i2=$genOwner::build_route_intents([$u2],'native_option_change');
$it=$genOwner::build_route_intents([$u2],'native_term_meta_change');
check(count($i1)===1&&count($i2)===1&&count($it)===1,'typed route intents built by original owner');
$ledgerBefore=$genOwner::read_route_ledger();
$namespaceBefore=$observeNamespace->invoke(null,$scopeKey);
$termBefore=$genOwner::observe_term_generation($termProbe);
$sourceKey='fixture_typed_outbox_value';
check(add_option($sourceKey,'old','','no'),'synthetic source option seeded');
$externalDb=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$readSource=static fn()=>$externalDb->get_var($externalDb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$sourceKey));
$readLedger=static fn()=>unserialize($externalDb->get_var($externalDb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$genOwner::OPTION)),['allowed_classes'=>false]);
$typedKeys=array_map(static fn($k)=>'object:options:'.hash('sha256',$k),['alloptions','notoptions',$sourceKey]);
$typedTerm='object:term_meta:'.$termProbe;
try{
 foreach(['rollback','commit'] as $mode){
  $lease=$genGuard::begin('fixture_typed_outbox',['outbox'],true,'REPEATABLE READ');
  check(is_array($lease),'typed outbox lease '.$mode);
  try{
   check($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",'new',$sourceKey))===1,'synthetic source mutation '.$mode);
   $pre=$optCapture->invoke(null,$lease,$sourceKey);
   $tp=$genCapture->invoke(null,$lease,$termProbe,'term_meta');
   check(!$optionPersist->invoke(null,$lease,$it,$sourceKey,$pre),'wrong intent reason refused '.$mode);
   check($optionPersist->invoke(null,$lease,$i1,$sourceKey,$pre),'persist three option intents '.$mode);
   check($termPersist->invoke(null,$lease,$it,$termProbe,$tp),'persist typed term intent '.$mode);
   check($readSource()==='old'&&$readLedger()===$ledgerBefore,'independent source and ledger unchanged before '.$mode);
   check($genGuard::$mode($lease)===true,'typed source and ledger '.$mode);
  }finally{if($genGuard::lease_is_current($lease))$genGuard::rollback($lease);}
  $rows=$genOwner::read_route_ledger();
  if($mode==='rollback'){
   check($readSource()==='old'&&$rows===$ledgerBefore&&$observeNamespace->invoke(null,$scopeKey)===$namespaceBefore&&$genOwner::observe_term_generation($termProbe)===$termBefore,'rollback restores source all heads and ledger');
  }else{
   check($readSource()==='new'&&$readLedger()===$rows,'independent commit sees source and ledger');
   $newHeads=$observeNamespace->invoke(null,$sourceKey)['heads'];
   foreach(['alloptions','notoptions',$sourceKey] as $k){
    $r=$rows['object:options:'.hash('sha256',$k)];
    check($r['generation']===$newHeads[$k]&&$r['route_keys']===array_keys($i1),'typed option row exact generation and scope '.$k);
   }
   check($rows[$typedTerm]['generation']===$genOwner::observe_term_generation($termProbe)['generation'],'typed term row exact generation');
   check($routeBlocked->invoke(null,$rows,$genOwner::key($u1))&&$routeBlocked->invoke(null,$rows,$genOwner::key($u2)),'unqualified typed rows fence both routes');
   foreach($ledgerBefore as $k=>$v)check($rows[$k]===$v,'unrelated original ledger row preserved');
  }
 }
 $before=$genOwner::read_route_ledger();
 $lease=$genGuard::begin('fixture_typed_supersede',['outbox'],true,'REPEATABLE READ');
 try{
  $pre=$optCapture->invoke(null,$lease,$sourceKey);
  check($optionPersist->invoke(null,$lease,$i2,$sourceKey,$pre),'new generation supersedes typed intent');
  check($genGuard::commit($lease)===true,'superseding option commit');
 }finally{if($genGuard::lease_is_current($lease))$genGuard::rollback($lease);}
 $after=$genOwner::read_route_ledger();
 foreach($typedKeys as $k){
  $expected=array_merge(array_keys($i1),array_keys($i2));sort($expected,SORT_STRING);
  check($after[$k]['route_keys']===$expected&&$after[$k]['superseded_revision']===$before[$k]['revision']&&$after[$k]['generation']!==$before[$k]['generation'],'supersede preserves both dependency scopes '.$k);
 }
 // Fault injection: ledger write fails; caller rollback must remove source and heads.
 $lease=$genGuard::begin('fixture_typed_outbox_fault',['outbox'],true,'REPEATABLE READ');
 $priorHeads=$observeNamespace->invoke(null,$sourceKey);
 try{
  $pre=$optCapture->invoke(null,$lease,$sourceKey);
  check($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",'fault',$sourceKey))===1,'fault source staged');
  $failLedger=static fn($sql)=>str_starts_with($sql,'UPDATE ')&&str_contains($sql,$genOwner::OPTION)?'SELECT 1':$sql;
  add_filter('query',$failLedger);
  try{check(!$optionPersist->invoke(null,$lease,$i1,$sourceKey,$pre),'ledger fault rejects participant');}
  finally{remove_filter('query',$failLedger);}
  check($genGuard::rollback($lease)===true,'failed ledger transaction rolled back');
 }finally{if($genGuard::lease_is_current($lease))$genGuard::rollback($lease);}
 check($readSource()==='new'&&$genOwner::read_route_ledger()===$after&&$observeNamespace->invoke(null,$sourceKey)['heads']===$priorHeads['heads'],'failed ledger preserves committed source and generations');
 // No typed provider call, no removal from the durable ledger.
 $recovery=$genOwner::recover_object_intents(0);
 check($recovery['deferred_typed']===4&&$genOwner::read_route_ledger()===$after,'typed candidates deferred without provider qualification');
}finally{$externalDb->close();}
// Compare stable physical observations from a separate DB connection.
$sample=new ReflectionMethod($genOwner,'option_outcome_sample');
$outcome=new ReflectionMethod($genOwner,'observe_option_outcome');
$claimOutcome=new ReflectionMethod($genOwner,'observe_claim_bound_option_outcome');
$epochOutcome=new ReflectionMethod($genOwner,'observe_epoch_bound_option_outcome');
$outcomeRoutes=array_keys($i1+$i2);
check($sample->invoke(null,$sourceKey,false,[])===null,'empty outcome route scope refused');
check($sample->invoke(null,'alloptions',false,$outcomeRoutes)===null,'reserved outcome key refused');
$claimTable=MAD4B_SCP_Schema::tables()['idempotency'];
$claim=['scope_key'=>hash('sha256','fixture-option-outcome'),'idempotency_key'=>'fixture-option-outcome','request_sha256'=>hash('sha256','fixture-outcome-request'),'claim_epoch'=>1];
$stamp=gmdate('Y-m-d H:i:s');
check($wpdb->insert($claimTable,$claim+['status'=>'pending','result_json'=>null,'result_sha256'=>'','reconciliation_ref'=>'','expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'created_at'=>$stamp,'updated_at'=>$stamp])===1,'isolated pending outcome claim recorded');
$claimBefore=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$claimTable} WHERE scope_key=%s",$claim['scope_key']),ARRAY_A);
$epochWitness=$epochClass::observe_existing_material();
check(is_array($epochWitness),'existing physical epoch for outcome review');
$observerDb=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$observerDb->set_prefix($wpdb->prefix);
$writerDb=$wpdb;
try{
 foreach(['rollback','commit'] as $mode){
  $lease=$genGuard::begin('fixture_option_outcome',['outbox'],true,'REPEATABLE READ');
  check(is_array($lease),'outcome writer lease '.$mode);
  try{
   $beforeSample=$sample->invoke(null,$sourceKey,true,$outcomeRoutes);
   $pre=$optCapture->invoke(null,$lease,$sourceKey);
   check(is_array($beforeSample)&&strlen($beforeSample['sha256'])===64,'exact before digest '.$mode);
   check($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",'outcome-'.$mode,$sourceKey))===1,'source postimage staged '.$mode);
   check($optionPersist->invoke(null,$lease,$i1,$sourceKey,$pre),'outcome outbox staged '.$mode);
   $afterSample=$sample->invoke(null,$sourceKey,true,$outcomeRoutes);
   check(is_array($afterSample)&&$afterSample['sha256']!==$beforeSample['sha256'],'exact after digest differs '.$mode);
   check($outcome->invoke(null,$beforeSample,$afterSample)['state']==='OUTCOME_UNRESOLVED','caller transaction not consumed');
   check($genGuard::$mode($lease)===true,'writer ends '.$mode);
  }finally{if($genGuard::lease_is_current($lease))$genGuard::rollback($lease);}
  check($outcome->invoke(null,$beforeSample,$afterSample)['state']==='OUTCOME_UNRESOLVED','original connection cannot certify independent observation');
  $wpdb=$observerDb;
  try{
   $want=$mode==='commit'?'POSTIMAGE_OBSERVED':'PREIMAGE_OBSERVED';
   $physical=$outcome->invoke(null,$beforeSample,$afterSample);
   check($physical['state']===$want&&!$physical['authorizing']&&!$physical['replay_allowed']&&!$physical['release_qualified'],'independent physical outcome '.$mode);
   $review=$claimOutcome->invoke(null,$claim,$beforeSample,$afterSample);
   check($review['state']===$want&&!$review['provider_postcondition_certified'],'exact pending claim binds physical outcome '.$mode);
   $badClaim=$claim;$badClaim['claim_epoch']=2;
   check($claimOutcome->invoke(null,$badClaim,$beforeSample,$afterSample)['state']==='CLAIM_OUTCOME_UNRESOLVED','wrong claim epoch denied '.$mode);
   $review=$epochOutcome->invoke(null,$claim,$beforeSample,$afterSample,$epochWitness);
   check($review['state']===$want&&!$review['operation_provenance_verified'],'existing epoch binds physical outcome '.$mode);
   $badEpoch=$epochWitness;$badEpoch['epoch']++;
   check($epochOutcome->invoke(null,$claim,$beforeSample,$afterSample,$badEpoch)['state']==='EPOCH_OUTCOME_UNRESOLVED','wrong restore epoch denied '.$mode);
  }finally{$wpdb=$writerDb;}
 }
 // Synthetic checkpoint through the original writer; no admitted execution.
 require_once '/package/includes/class-mad4b-scp-execution-evidence-policy.php';
 require_once '/package/includes/class-mad4b-scp-authorization.php';
 $checkpointReview=new ReflectionMethod($genOwner,'observe_checkpoint_bound_option_outcome');
 $fixtureAbility='mad4b/fixture-option-outcome';
 $fixtureAttempt=['ability'=>$fixtureAbility,'provider'=>'core','request_id'=>'fixture-option-checkpoint',
  'target_fingerprint'=>hash('sha256',$sourceKey),'policy_decision_sha256'=>hash('sha256','fixture-only')];
 $materialHash=hash('sha256',serialize([$claim,$beforeSample,$afterSample,$epochWitness]));
 $checkpoint=MAD4B_SCP_Authorization::execution_checkpoint($fixtureAttempt,'provider_returned',['native_outcome_material_sha256'=>$materialHash]);
 check(is_array($checkpoint)&&!$checkpoint['authorizing'],'original checkpoint writer records synthetic witness');
 $attemptId=$checkpoint['execution_attempt_sha256'];
 $wpdb=$observerDb;
 try{
  $readCheckpoint=static fn()=>$checkpointReview->invoke(null,$attemptId,$fixtureAbility,$claim,$beforeSample,$afterSample,$epochWitness);
  $observed=$readCheckpoint();
  check($observed['state']==='POSTIMAGE_OBSERVED'&&$observed['local_checkpoint_matched']&&!$observed['operation_provenance_verified']&&!$observed['external_anchor_verified']&&!$observed['replay_allowed'],'local checkpoint binds exact observed outcome without grant');
  check($readCheckpoint()===$observed,'checkpoint witness stable across reads');
  check($checkpointReview->invoke(null,str_repeat('0',64),$fixtureAbility,$claim,$beforeSample,$afterSample,$epochWitness)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','unknown attempt denied');
  $bad=$beforeSample;$bad['sha256']=str_repeat('a',64);
  check($checkpointReview->invoke(null,$attemptId,$fixtureAbility,$claim,$bad,$afterSample,$epochWitness)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','substituted before witness denied');
  check($checkpointReview->invoke(null,$attemptId,'mad4b/other',$claim,$beforeSample,$afterSample,$epochWitness)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','wrong ability denied');
  $events=MAD4B_SCP_Audit::execution_checkpoint_events($attemptId,50);
  check($events['count']===1&&!$events['scan_bound_reached'],'exact checkpoint lookup within scan bound');
  check(MAD4B_SCP_Audit::execution_checkpoint_events($attemptId,1)['scan_bound_reached'],'raw query limit explicitly reported');
  $entry=$events['events'][0];$auditTable=MAD4B_SCP_Schema::tables()['audit_events'];
  $rawAudit=$wpdb->get_var($wpdb->prepare("SELECT summary_json FROM {$auditTable} WHERE event_id=%s",$entry['event_id']));
  $bad=json_decode($rawAudit,true);$bad['native_outcome_material_sha256']=str_repeat('f',64);
  check($wpdb->update($auditTable,['summary_json'=>wp_json_encode($bad,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)],['event_id'=>$entry['event_id']])===1,'isolated audit drift injected');
  try{check($readCheckpoint()['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','altered audit chain cannot bind evidence');}
  finally{$wpdb->update($auditTable,['summary_json'=>$rawAudit],['event_id'=>$entry['event_id']]);}
  check($readCheckpoint()===$observed,'restored audit bytes recover exact local review');
  $duplicate=MAD4B_SCP_Authorization::execution_checkpoint($fixtureAttempt,'provider_returned',['native_outcome_material_sha256'=>$materialHash]);
  check(is_array($duplicate)&&$duplicate['execution_attempt_sha256']===$attemptId,'duplicate checkpoint fixture recorded');
  check($readCheckpoint()['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','ambiguous provider returned checkpoint denied');
 }finally{$wpdb=$writerDb;}
 $wpdb=$observerDb;
 try{
  $bad=$afterSample;$bad['route_keys']=[];
  check($outcome->invoke(null,$beforeSample,$bad)['state']==='OUTCOME_UNRESOLVED','mismatched route witness refused');
  $bad=$afterSample;$bad['sha256']='not-a-digest';
  check($outcome->invoke(null,$beforeSample,$bad)['state']==='OUTCOME_UNRESOLVED','invalid witness digest refused');
  // Unrelated ledger rows are outside the exact operation projection.
  $baselineOutcome=$outcome->invoke(null,$beforeSample,$afterSample);
  $outsideKey=hash('sha256','fixture-unrelated-outcome-route');
  check($genOwner::mutate_route_ledger(static function($rows)use($outsideKey){$rows[$outsideKey]=['state'=>'VERIFIED'];return $rows;}),'unrelated ledger row inserted');
  check($outcome->invoke(null,$beforeSample,$afterSample)===$baselineOutcome,'unrelated ledger row does not change relevant witness');
  check($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",'third-image',$sourceKey))===1,'third physical image injected');
  $diverged=$outcome->invoke(null,$beforeSample,$afterSample);
  check($diverged['state']==='DIVERGED_OBSERVED'&&!$diverged['replay_allowed'],'third image remains non-replayable');
  $admin=get_current_user_id();wp_set_current_user(0);
  try{check($outcome->invoke(null,$beforeSample,$afterSample)['state']==='OUTCOME_UNRESOLVED','unprivileged outcome reader refused');}
  finally{wp_set_current_user($admin);}
 }finally{$wpdb=$writerDb;}
 check($wpdb->get_row($wpdb->prepare("SELECT * FROM {$claimTable} WHERE scope_key=%s",$claim['scope_key']),ARRAY_A)===$claimBefore,'all review paths leave pending claim unchanged');
 check($epochClass::observe_existing_material()===$epochWitness,'outcome review leaves epoch unchanged');
}finally{$wpdb=$writerDb;$observerDb->close();}
// Isolated terminal fault: scope must never be silently unbound after loss of marker.
$scopeLease=$genGuard::begin('fixture_option_scope_unknown',['outbox'],true,'REPEATABLE READ');
check(is_array($scopeLease)&&$openRead->invoke(null,$scopeKey,$scopeLease),'new scope after verified close');
$scopeMarker=(new ReflectionProperty($genGuard,'owned_marker'))->getValue();
check($wpdb->query('RELEASE SAVEPOINT '.$scopeMarker)!==false,'fixture removes transaction marker');
check($resolveKey->invoke(null,$scopeKey)['state']==='SCOPE_INVALID','lost marker invalidates binding');
check(is_wp_error($genGuard::rollback($scopeLease)),'lost continuity refuses automatic rollback');
check($resolveKey->invoke(null,$scopeKey)['state']==='SCOPE_INVALID','unknown termination remains held');
check($wpdb->query('ROLLBACK')!==false,'fixture cleans its own isolated transaction');
$closeScope->invoke(null); // Test-only reset, not an admitted recovery path.
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
