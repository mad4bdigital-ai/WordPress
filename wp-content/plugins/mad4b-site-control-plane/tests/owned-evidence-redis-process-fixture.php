<?php
/** Real WP core / MariaDB / fixture Redis. Synthetic records only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_INSTALLING',true);define('MAD4B_JE_ISOLATED_FIXTURE',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','https://fixture.invalid');define('WP_SITEURL','https://fixture.invalid');
$table_prefix='fixture_';$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture'&&wp_using_ext_object_cache()&&defined('MAD4B_CI_REDIS_OBJECT_CACHE'),'isolated database and Redis fixture');

$phase=$argv[1]??'';
register_post_type('fixture_transport',['public'=>true]);
register_taxonomy('fixture_tax','fixture_transport');
if($phase==='seed'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty fixture database');
 make_db_current_silent('all');populate_roles();update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 update_option('blogname','Fixture');
 update_option('mad4b_company_brand_kit',['color'=>'fixture']);
 $id=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Fixture']);
 ck(is_int($id)&&$id>0,'synthetic post');
 add_post_meta($id,'rate_title','old');add_post_meta($id,'fixture_array',['x'=>1]);add_post_meta($id,'fixture_array',['x'=>2]);
 $t=wp_insert_term('Fixture term','fixture_tax');ck(!is_wp_error($t),'synthetic term');
 wp_set_object_terms($id,[(int)$t['term_id']],'fixture_tax');
 add_option('fixture_evidence_id',$id,'','no');
}
wp_installing(false);
class MAD4B_SCP_Site_Profile {
 public static function profile(){return ['site_uuid'=>'11111111-1111-4111-8111-111111111111','canonical_origin'=>'https://fixture.invalid','environment'=>'production'];}
 public static function status(){return ['configured'=>true,'origin_match'=>true,'environment_match'=>true,'deployment_binding_match'=>true,'site_uuid'=>'11111111-1111-4111-8111-111111111111'];}
}
add_filter('user_has_cap',static function($caps){$caps['manage_options']=true;return $caps;});
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
require ABSPATH.'evidence.php';
$guard=MAD4B_SCP_Database_Transaction_Guard::class;$reader=MAD4B_Company_Exact_Resource_Evidence_V1::class;
$id=(int)get_option('fixture_evidence_id');
$keys=['before_sha256','resource_manifest_sha256','company_preservation_sha256'];
$compare=static fn($a,$b)=>array_intersect_key($a,array_flip($keys))===array_intersect_key($b,array_flip($keys))&&isset($a['before_sha256'],$b['before_sha256']);
if($phase==='seed'){
 ck(MAD4B_SCP_Schema::install_or_upgrade()===true,'original governance schema installed');
 $native=$reader::inspect('wordpress.post',(string)$id);
 ck($native['state']==='EXACT_RESOURCE_READ_ONLY_OBSERVED','native baseline read');
 add_option('fixture_evidence_baseline',array_intersect_key($native,array_flip($keys)),'','no');
 return;
}
$baseline=get_option('fixture_evidence_baseline');
if($phase==='warm'){
 ck($compare($reader::inspect('wordpress.post',(string)$id),$baseline),'fresh native digest matches baseline');
 ck(get_post_meta($id,'rate_title',true)==='old','old value warm');
 return;
}
if($phase==='filter-parity'){
 $out=$reader::observe_native_post_parity((string)$id);
 ck($out['matched']&&!$out['authorizing']&&!$out['native_filter_parity_certified'],'observed parity is nonauthorizing');
 $option=static fn()=>['color'=>'virtual'];
 add_filter('pre_option_mad4b_company_brand_kit',$option);
 $out=$reader::observe_native_post_parity((string)$id);
 ck(!$out['matched']&&in_array('company_preservation_sha256',$out['differences'],true),'virtual option mismatch observed');
 remove_filter('pre_option_mad4b_company_brand_kit',$option);
 $meta=static fn($v,$object,$key)=>$key===''?['rate_title'=>['virtual']]:$v;
 add_filter('get_post_metadata',$meta,10,3);
 $out=$reader::observe_native_post_parity((string)$id);
 ck(!$out['matched']&&in_array('before_sha256',$out['differences'],true),'virtual metadata mismatch observed');
 remove_filter('get_post_metadata',$meta,10);
 $terms=static fn()=>[];
 add_filter('wp_get_object_terms',$terms);
 $out=$reader::observe_native_post_parity((string)$id);
 ck(!$out['matched']&&in_array('resource_manifest_sha256',$out['differences'],true),'filtered taxonomy visibility mismatch observed');
 remove_filter('wp_get_object_terms',$terms);
 ck($reader::observe_native_post_parity((string)$id)['matched'],'native parity restored without cache reset');
 $lease=$guard::begin('fixture_parity_nested',['outbox'],true);
 ck(is_array($lease),'caller owns transaction');
 ck($reader::observe_native_post_parity((string)$id)['state']==='PARITY_PRECONDITION_HOLD'&&is_array($guard::observe_owned_transaction($lease)),'parity never enters caller transaction');
 ck($guard::rollback($lease)===true,'caller rollback intact');
 return;
}
if($phase==='lock-closure'){
 require ABSPATH.'cas.php';
 $lock=new ReflectionMethod(MAD4B_Company_Executor_Time_CAS_V1::class,'lock_rows');
 $term=$wpdb->get_row($wpdb->prepare(
  "SELECT tt.term_taxonomy_id,tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=%d",$id),ARRAY_A);
 ck(is_array($term),'fixture linked taxonomy identity');
 $lease=$guard::begin('fixture_lock_closure',['outbox'],true);
 ck(is_array($lease)&&$lock->invoke(null,$id),'original executor locks resource closure');
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $observer->suppress_errors(true);
 $observer->query('SET SESSION innodb_lock_wait_timeout=1');
 foreach([[$wpdb->term_taxonomy,'term_taxonomy_id',(int)$term['term_taxonomy_id']],
          [$wpdb->terms,'term_id',(int)$term['term_id']]] as [$table,$column,$value]){
  $sql=$observer->prepare("SELECT $column FROM $table WHERE $column=%d FOR UPDATE",$value);
  ck($observer->query('START TRANSACTION')!==false,'independent lock test starts');
  $result=$observer->get_var($sql);
  ck($result===null&&stripos($observer->last_error,'Lock wait timeout')!==false,'independent connection blocked by '.$column);
  $observer->query('ROLLBACK');
 }
 ck($guard::rollback($lease)===true,'original lock closure released');
 ck((int)$observer->get_var($observer->prepare("SELECT term_id FROM {$wpdb->terms} WHERE term_id=%d FOR UPDATE",(int)$term['term_id']))===(int)$term['term_id'],'term lock available after rollback');
 $observer->close();
 return;
}
if($phase==='inspect-rollback'){
 $physical=MAD4B_SCP_Schema::wordpress_resource_storage_status();
 ck($physical['ready']&&count($physical['tables'])===6,'resource storage dependency closure ready');
 $lease=$guard::begin('fixture_owned_evidence',['outbox'],true);
 ck(is_array($lease),'owned transaction');
 $first=$reader::inspect_owned_post((string)$id,$lease);
 ck($compare($first,$baseline),'physical reader matches native baseline');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'new'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'fixture uncommitted update');
 $after=$reader::inspect_owned_post((string)$id,$lease);
 ck($after['state']==='EXACT_RESOURCE_READ_ONLY_OBSERVED'&&$after['before_sha256']!==$first['before_sha256']&&$after['company_preservation_sha256']===$first['company_preservation_sha256'],'physical reader sees changed postimage');
 $found=false;$cached=wp_cache_get($id,'post_meta',false,$found);
 ck($found&&$cached['rate_title'][0]==='old','shared metadata cache not populated with uncommitted value');
 ck($guard::rollback($lease)===true,'original rollback');
 ck($reader::inspect_owned_post((string)$id,$lease)['state']==='EXACT_RESOURCE_READBACK_HOLD','expired ownership rejected');
 return;
}
if($phase==='verify'){
 ck(get_post_meta($id,'rate_title',true)==='old'&&$compare($reader::inspect('wordpress.post',(string)$id),$baseline),'independent process observes original digest and value');
 return;
}
if($phase==='inspect-commit'){
 $physical=MAD4B_SCP_Schema::wordpress_resource_storage_status();
 ck($physical['ready']&&count($physical['tables'])===6,'resource storage dependency closure ready');
 $lease=$guard::begin('fixture_owned_evidence',['outbox'],true);
 ck(is_array($lease),'owned commit transaction');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'new'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'fixture postimage update');
 $after=$reader::inspect_owned_post((string)$id,$lease);
 ck($after['state']==='EXACT_RESOURCE_READ_ONLY_OBSERVED'&&$after['before_sha256']!==$baseline['before_sha256'],'owned postimage observed');
 $found=false;$cached=wp_cache_get($id,'post_meta',false,$found);
 ck($found&&$cached['rate_title'][0]==='old','old shared value preserved before commit');
 ck(MAD4B_SCP_Schema::wordpress_resource_storage_status()['observation_sha256']===$physical['observation_sha256'],'resource storage observation stable before commit');
 ck($guard::commit($lease)===true,'original guard commit');
 wp_cache_delete($id,'post_meta');
 $native=$reader::inspect('wordpress.post',(string)$id);
 ck($compare($native,$after),'native reader matches committed physical postimage');
 add_option('fixture_evidence_postimage',array_intersect_key($after,array_flip($keys)),'','no');
 return;
}
if($phase==='verify-commit'){
 ck(get_post_meta($id,'rate_title',true)==='new','independent new committed value');
 ck($compare($reader::inspect('wordpress.post',(string)$id),get_option('fixture_evidence_postimage')),'independent committed digest matches');
 return;
}
if($phase==='reconcile-postimage'){
 foreach(['canonicalization','database-failure-semantics','operation-journal','dynamic-recovery','resource-registry'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $j=MAD4B_SCP_Operation_Journal::class;$recovery=MAD4B_SCP_Dynamic_Recovery::class;
 $post=get_option('fixture_evidence_postimage');
 $sample=$reader::observe_committed_post((string)$id);
 ck($sample['state']==='PHYSICAL_SAMPLE_OBSERVED'&&$compare($sample,$post),'original committed physical sample matches postimage');
 $target=array_intersect_key($sample,array_flip(['site_uuid','canonical_origin','environment','ownership_scope','company_preservation_sha256']));
 $target+=['resource_id'=>(string)$id,'preimage_sha256'=>$baseline['before_sha256'],'postimage_sha256'=>$post['before_sha256'],'pre_manifest_sha256'=>$baseline['resource_manifest_sha256'],'post_manifest_sha256'=>$post['resource_manifest_sha256']];
 $ctx=['operation_id'=>wp_generate_uuid4(),'operation_key'=>'fixture.postimage','operation_binding_sha256'=>hash('sha256','fixture-operation'),'hard_deadline_at'=>gmdate('c',time()+3600)];
 $gen=$j::begin($ctx,'planned');ck(is_array($gen),'original journal genesis');
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$target)['state']==='TARGET_REFERENCE_NOT_OBSERVED','unbound target refused');
 $digest=MAD4B_SCP_Canonicalization::digest('resource-postimage-target:v1',$target);
 $e=MAD4B_SCP_Resource_Registry::summarize_effect_observation([['kind'=>'table','name'=>'postmeta']]);
 $ref=$j::record_effect_observation($ctx,1,$gen['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$digest,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
 ck(is_array($ref),'target reference recorded on original journal');
 $out=$recovery::observe_resource_postimage($ctx['operation_id'],$target);
 ck($out['state']==='POSTIMAGE_MATCH'&&!$out['causal_effect_verified']&&!$out['execution_receipt_eligible']&&!$out['retry_authorized'],'matching physical state not execution receipt');
 ck($out['reference_event_sha256']===[$ref['event_sha256']],'comparison references original exact event');
 $wrong=$target;$wrong['resource_id']=(string)($id+1);
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$wrong)['state']==='TARGET_REFERENCE_NOT_OBSERVED','different resource not accepted');
 $lease=$guard::begin('fixture_postimage_nested',['outbox'],true);
 ck(is_array($lease)&&$reader::observe_committed_post((string)$id)['state']==='READBACK_UNAVAILABLE'&&is_array($guard::observe_owned_transaction($lease)),'committed reader preserves caller transaction');
 ck($guard::rollback($lease)===true,'caller rollback preserved');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'old'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'fixture restore preimage physically');
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$target)['state']==='PREIMAGE_MATCH','physical preimage distinguished despite warm cache');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'third'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'fixture other physical value');
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$target)['state']==='OTHER_PHYSICAL_STATE','other state requires review');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'new'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'fixture restore postimage');
 update_option('mad4b_company_brand_kit',['color'=>'changed']);
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$target)['state']==='IDENTITY_OR_PRESERVATION_MISMATCH','preservation drift blocks comparison');
 update_option('mad4b_company_brand_kit',['color'=>'fixture']);
 ck($recovery::observe_resource_postimage($ctx['operation_id'],$target)['state']==='POSTIMAGE_MATCH','restored fixture postimage matches');
 ck((int)$j::head($ctx['operation_id'])['latest_sequence']===2,'comparison does not append or advance operation');
 $id2=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Fixture two']);ck(is_int($id2)&&$id2>0,'second synthetic resource');
 add_post_meta($id2,'rate_title','old');
 $pre2=$reader::observe_committed_post((string)$id2);
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'new'],['post_id'=>$id2,'meta_key'=>'rate_title'])===1,'second synthetic postimage');
 $post2=$reader::observe_committed_post((string)$id2);
 $target2=array_replace($target,['resource_id'=>(string)$id2,'preimage_sha256'=>$pre2['before_sha256'],'postimage_sha256'=>$post2['before_sha256'],'pre_manifest_sha256'=>$pre2['resource_manifest_sha256'],'post_manifest_sha256'=>$post2['resource_manifest_sha256']]);
 $targets=[$target,$target2];usort($targets,static fn($a,$b)=>strcmp($a['resource_id'],$b['resource_id']));
 $digest2=MAD4B_SCP_Canonicalization::digest('resource-postimage-target-set:v1',$targets);
 $setref=$j::record_effect_observation($ctx,2,$ref['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$digest2,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
 ck(is_array($setref),'exact full set bound to original journal');
 $out=$recovery::observe_resource_postimage_set($ctx['operation_id'],array_reverse($targets));
 ck($out['state']==='ALL_POSTIMAGE_MATCH'&&count($out['resources'])===2&&!$out['snapshot_certified']&&!$out['effect_closure_verified']&&!$out['execution_receipt_eligible'],'both resources match without asserting complete effect');
 ck($recovery::observe_resource_postimage_set($ctx['operation_id'],[$target])['state']==='TARGET_REFERENCE_NOT_OBSERVED','subset cannot claim declared set');
 ck($recovery::observe_resource_postimage_set($ctx['operation_id'],[$target,$target])['state']==='READBACK_UNAVAILABLE','duplicate resource refused');
 ck($reader::observe_committed_post_set([(string)$id,'9999999999'])['state']==='READBACK_UNAVAILABLE','missing member invalidates entire sample');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'old'],['post_id'=>$id2,'meta_key'=>'rate_title'])===1,'second physical preimage restored');
 $out=$recovery::observe_resource_postimage_set($ctx['operation_id'],$targets);
 ck($out['state']==='MIXED_OR_OTHER_PHYSICAL_STATE'&&in_array('PREIMAGE_MATCH',array_column($out['resources'],'state'),true)&&in_array('POSTIMAGE_MATCH',array_column($out['resources'],'state'),true),'mixed set not promoted to success');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'old'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'first physical preimage restored');
 ck($recovery::observe_resource_postimage_set($ctx['operation_id'],$targets)['state']==='ALL_PREIMAGE_MATCH','all preimages distinguished');
 $lease=$guard::begin('fixture_set_nested',['outbox'],true);
 ck(is_array($lease)&&$reader::observe_committed_post_set([(string)$id,(string)$id2])['state']==='READBACK_UNAVAILABLE'&&is_array($guard::observe_owned_transaction($lease)),'set read preserves external transaction');
 ck($guard::rollback($lease)===true,'external set transaction rollback');
 ck($reader::observe_committed_post_set(array_map('strval',range(1,21)))['state']==='READBACK_UNAVAILABLE','oversized resource sample refused without partial result');
 update_option('mad4b_company_brand_kit',['color'=>'changed']);
 ck($recovery::observe_resource_postimage_set($ctx['operation_id'],$targets)['state']==='IDENTITY_OR_PRESERVATION_MISMATCH','common company preservation drift blocks entire set');
 update_option('mad4b_company_brand_kit',['color'=>'fixture']);
 ck((int)$j::head($ctx['operation_id'])['latest_sequence']===3,'set comparisons never advance journal');
 update_option('db_version',(int)$GLOBALS['wp_db_version']);
 $term=wp_insert_term('Mixed fixture term','fixture_tax');ck(!is_wp_error($term),'synthetic mixed term');
 $tid=(string)$term['term_id'];ck(is_int(add_term_meta((int)$tid,'fixture_value','old')),'native term meta fixture seeded');
 $members=[['resource_type'=>'wordpress.post','resource_id'=>(string)$id],['resource_type'=>'wordpress.term','resource_id'=>$tid]];
 $mixed=$reader::observe_committed_resource_set($members);
 ck($mixed['state']==='PHYSICAL_SET_SAMPLE_OBSERVED'&&count($mixed['resources'])===2,'mixed native physical sample');
 $termPre=$mixed['resources'][1];$native=$reader::inspect('wordpress.term',$tid);
 ck($compare($native,$termPre),'physical term digest matches original native term reader');
 ck($wpdb->update($wpdb->termmeta,['meta_value'=>'new'],['term_id'=>(int)$tid,'meta_key'=>'fixture_value'])===1,'synthetic physical term update');
 $termPost=$reader::observe_committed_resource_set($members)['resources'][1];
 ck($termPost['before_sha256']!==$termPre['before_sha256'],'term physical digest changes');
 $mixedTargets=[array_merge($target,['resource_type'=>'wordpress.post']),array_replace($target,['resource_type'=>'wordpress.term','resource_id'=>$tid,'ownership_scope'=>$termPre['ownership_scope'],'preimage_sha256'=>$termPre['before_sha256'],'postimage_sha256'=>$termPost['before_sha256'],'pre_manifest_sha256'=>$termPre['resource_manifest_sha256'],'post_manifest_sha256'=>$termPost['resource_manifest_sha256']])];
 $digest3=MAD4B_SCP_Canonicalization::digest('resource-typed-postimage-target-set:v1',$mixedTargets);
 $mixedRef=$j::record_effect_observation($ctx,3,$setref['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$digest3,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
 ck(is_array($mixedRef),'typed target set bound to journal');
 $out=$recovery::observe_typed_resource_postimage_set($ctx['operation_id'],array_reverse($mixedTargets));
 ck($out['state']==='MIXED_OR_OTHER_PHYSICAL_STATE'&&array_column($out['resources'],'state')===['PREIMAGE_MATCH','POSTIMAGE_MATCH'],'mixed post and term states distinguished');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'new'],['post_id'=>$id,'meta_key'=>'rate_title'])===1,'post restored to postimage');
 ck($recovery::observe_typed_resource_postimage_set($ctx['operation_id'],$mixedTargets)['state']==='ALL_POSTIMAGE_MATCH','typed post and term postimages match');
 ck($reader::observe_committed_resource_set([['resource_type'=>'woocommerce.order','resource_id'=>'1']])['state']==='READBACK_UNAVAILABLE','unimplemented provider refused');
 ck($reader::observe_committed_resource_set([$members[0],$members[0]])['state']==='READBACK_UNAVAILABLE','duplicate typed identity refused');
 ck((int)$j::head($ctx['operation_id'])['latest_sequence']===4,'typed comparison does not advance journal');
 if(is_file(ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php')){
  require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
  $je=jet_engine();$je->framework_loader();$je->framework->store_versions();$je->framework->include_modules();
  require_once ABSPATH.'wp-content/plugins/jet-engine/includes/core/db.php';Jet_Engine_DB::create_all_tables();
  update_option('jet_engine_modules',['custom-content-types']);$je->init();$je->components->register_components();$je->components->init_components();
  $module=\Jet_Engine\Modules\Custom_Content_Types\Module::instance();if(!$module->manager)$module->init();
  $dir=$module->module_path('');require_once $dir.'single-item-factory.php';require_once $dir.'factory.php';
  $factory=new \Jet_Engine\Modules\Custom_Content_Types\Factory(['slug'=>'fixture_rows','name'=>'Fixture rows','has_single'=>false],[],901);
  $factory->db->create_table();$module->manager->register_instance('fixture_rows',$factory);
  $table=$factory->db->table();
  ck($wpdb->insert($table,['cct_status'=>'draft'])===1,'synthetic CCT physical row seeded');$rowid=(string)$wpdb->insert_id;
  $member=['resource_type'=>'jetengine.cct','resource_id'=>'fixture_rows:901:'.$rowid];
  $mixedMembers=[$members[0],$member];
  $cctPreSet=$reader::observe_committed_resource_set($mixedMembers);
  ck($cctPreSet['state']==='PHYSICAL_SET_SAMPLE_OBSERVED','mixed native CCT and post sample');
  $cctPre=$cctPreSet['resources'][0];
  ck($cctPre['resource_type']==='jetengine.cct'&&$cctPre['ownership_scope']==='unclassified'&&!$cctPre['authorizing'],'CCT digest without inferred ownership');
  ck($wpdb->update($table,['cct_status'=>'publish'],['_ID'=>(int)$rowid])===1,'synthetic CCT postimage');
  $cctPost=$reader::observe_committed_resource_set($mixedMembers)['resources'][0];
  ck($cctPre['before_sha256']!==$cctPost['before_sha256'],'physical CCT digest changes');
  $cctTarget=array_replace($target,$member,['ownership_scope'=>$cctPre['ownership_scope'],'preimage_sha256'=>$cctPre['before_sha256'],'postimage_sha256'=>$cctPost['before_sha256'],'pre_manifest_sha256'=>$cctPre['resource_manifest_sha256'],'post_manifest_sha256'=>$cctPost['resource_manifest_sha256']]);
  $cctTargets=[$cctTarget,array_merge($target,['resource_type'=>'wordpress.post'])];
  $digest4=MAD4B_SCP_Canonicalization::digest('resource-typed-postimage-target-set:v1',$cctTargets);
  $cctRef=$j::record_effect_observation($ctx,4,$mixedRef['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$digest4,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
  ck(is_array($cctRef),'CCT and post set journal binding');
  ck($recovery::observe_typed_resource_postimage_set($ctx['operation_id'],$cctTargets)['state']==='ALL_POSTIMAGE_MATCH','CCT and post match declared postimages');
  ck($reader::observe_committed_resource_set([array_replace($member,['resource_id'=>'fixture_rows:902:'.$rowid])])['state']==='READBACK_UNAVAILABLE','wrong CCT definition id refused');
  ck($reader::observe_committed_resource_set([array_replace($member,['resource_id'=>'unregistered:901:'.$rowid])])['state']==='READBACK_UNAVAILABLE','unregistered CCT refused');
  ck($wpdb->update($table,['cct_status'=>'draft'],['_ID'=>(int)$rowid])===1,'CCT preimage restored');
  ck($recovery::observe_typed_resource_postimage_set($ctx['operation_id'],$cctTargets)['state']==='MIXED_OR_OTHER_PHYSICAL_STATE','mixed CCT and post not success');
  ck($wpdb->query("ALTER TABLE `{$table}` ENGINE=MyISAM")!==false,'fixture CCT nontransactional');
  ck($reader::observe_committed_resource_set($mixedMembers)['state']==='READBACK_UNAVAILABLE','nontransactional CCT refuses whole sample');
  ck($wpdb->query("ALTER TABLE `{$table}` ENGINE=InnoDB")!==false,'fixture CCT restored');
  ck($wpdb->delete($table,['_ID'=>(int)$rowid])===1&&$reader::observe_committed_resource_set($mixedMembers)['state']==='READBACK_UNAVAILABLE','missing CCT row refuses whole sample');
  require_once $je->relations->component_path('relation.php');
  $relations=[];
  foreach([902=>false,903=>true,904=>false] as $rid=>$dedicated){
   $rel=new \Jet_Engine\Relations\Relation($rid,['db_table'=>$dedicated,'parent_object'=>'posts::fixture_transport','child_object'=>'posts::fixture_transport','type'=>'many_to_many'],true);
   if($rid!==904){$rel->db->create_table();$rel->meta_db->create_table();}$je->relations->add_active_relation($rid,$rel);
   $rel->update($id,$id2);$rel->update_meta($id,$id2,'fixture_weight','old');
   $relations[$rid]=$rel;
  }
  $edge=static fn($rid)=>['resource_type'=>'jetengine.relation','resource_id'=>$rid.':'.$id.':'.$id2];
  $relMembers=[$edge(902),$edge(903),$members[0],$members[1]];
  $before=$reader::observe_committed_resource_set($relMembers);
  ck($before['state']==='PHYSICAL_SET_SAMPLE_OBSERVED'&&count($before['resources'])===4,'shared dedicated relations and native resources sampled together');
  $relations[904]->update_meta($id,$id2,'fixture_weight','neighbor');
  ck($reader::observe_committed_resource_set($relMembers)['observation_sha256']===$before['observation_sha256'],'shared table neighbor relation isolated');
  $relations[902]->update_meta($id,$id2,'fixture_weight','new');
  $after=$reader::observe_committed_resource_set($relMembers);
  ck($after['state']==='PHYSICAL_SET_SAMPLE_OBSERVED'&&$before['resources'][0]['before_sha256']!==$after['resources'][0]['before_sha256'],'relation metadata changes exact digest');
  ck($before['resources'][1]['before_sha256']===$after['resources'][1]['before_sha256'],'dedicated relation unchanged');
  $targets=[];
  foreach($before['resources'] as $i=>$r){
   $t=array_intersect_key($r,array_flip(['site_uuid','canonical_origin','environment','ownership_scope','company_preservation_sha256','resource_type','resource_id']));
   $targets[]=$t+['preimage_sha256'=>$r['before_sha256'],'postimage_sha256'=>$after['resources'][$i]['before_sha256'],'pre_manifest_sha256'=>$r['resource_manifest_sha256'],'post_manifest_sha256'=>$after['resources'][$i]['resource_manifest_sha256']];
  }
  $rd=MAD4B_SCP_Canonicalization::digest('resource-typed-postimage-target-set:v1',$targets);
  $rr=$j::record_effect_observation($ctx,5,$cctRef['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$rd,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
  ck(is_array($rr),'mixed relation set bound to original journal');
  ck($recovery::observe_typed_resource_postimage_set($ctx['operation_id'],array_reverse($targets))['state']==='ALL_POSTIMAGE_MATCH','relation set matches all postimages');
  $relations[902]->update_meta($id,$id2,'fixture_weight','old');
  ck($recovery::observe_typed_resource_postimage_set($ctx['operation_id'],$targets)['state']==='ALL_PREIMAGE_MATCH','relation set preimages distinguished');
  ck($reader::observe_committed_resource_set([$edge(999)])['state']==='READBACK_UNAVAILABLE','unknown relation refused');
  ck($reader::observe_committed_resource_set([['resource_type'=>'jetengine.relation','resource_id'=>'902:'.$id2.':'.$id]])['state']==='READBACK_UNAVAILABLE','reversed edge refused');
  $rel=$relations[903];$rel->update_meta($id,$id2,'fixture_weight',str_repeat('x',33000));
  ck($reader::observe_committed_resource_set([$edge(903)])['state']==='READBACK_UNAVAILABLE','oversized relation metadata refused rather than omitted');
  $rel->update_meta($id,$id2,'fixture_weight','old');
  ck($reader::observe_committed_resource_set([$edge(903)])['state']==='PHYSICAL_SET_SAMPLE_OBSERVED','bounded relation metadata restored');
  $rel->delete_meta($id,$id2,'fixture_weight');
  ck($reader::observe_committed_resource_set([$edge(903)])['state']==='PHYSICAL_SET_SAMPLE_OBSERVED','empty metadata set valid for existing edge');
  $rel=$relations[902];$rel->db->insert(['rel_id'=>902,'parent_object_id'=>$id,'child_object_id'=>$id2,'parent_rel'=>0]);
  ck($reader::observe_committed_resource_set([$edge(902)])['state']==='READBACK_UNAVAILABLE','duplicate native edge refused');

  require_once $je->cpt->component_path('custom-tables/db.php');
  require_once $je->cpt->component_path('custom-tables/meta-storage.php');
  $custom=new \Jet_Engine\CPT\Custom_Tables\DB('fixture_custom_meta',['meta_ID'=>'bigint(20) NOT NULL AUTO_INCREMENT','object_ID'=>'bigint(20)','fixture_custom'=>'TEXT','fixture_neighbor'=>'TEXT']);
  $custom->create_table();
  $storage=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($custom,'post','fixture_transport',['fixture_custom','fixture_neighbor']);
  update_post_meta($id,'fixture_custom','old');
  update_post_meta($id,'fixture_neighbor','preserve');
  ck(get_post_meta($id,'fixture_custom',true)==='old','native custom metadata hook seeds and reads value');
  $cm=['resource_type'=>'jetengine.custom_post_meta','resource_id'=>'fixture_transport:'.$id];
  $cmMembers=[$cm,$members[0],$members[1],$edge(903)];
  $pre=$reader::observe_committed_resource_set($cmMembers);
  ck($pre['state']==='PHYSICAL_SET_SAMPLE_OBSERVED'&&count($pre['resources'])===4,'mixed custom metadata, post, term and relation observed');
  $customTable=$custom->table();
  // Exact field projection on the original owned transaction reader.
  $reg=MAD4B_SCP_Resource_Registry::class;$identity=$cm['resource_id'];
  ck($reg::inspect_owned_custom_post_meta($identity,[],'fixture_custom')['state']==='EXACT_RESOURCE_READBACK_HOLD','exact field read requires owned transaction');
  $lease=$guard::begin('fixture_custom_field',['outbox'],true);
  ck(is_array($lease),'exact field fixture transaction opened');
  try {
   $original=$reg::inspect_owned_custom_post_meta($identity,$lease);
   $fieldBefore=$reg::inspect_owned_custom_post_meta($identity,$lease,'fixture_custom');
   $f=$fieldBefore['field_storage_observation'];
   ck($f['state']==='DECLARED_PHYSICAL_COLUMN_OBSERVED'&&$f['row_cardinality']===1&&$f['physical_row_verified'],'declared field matched to exact physical column and row');
   ck($fieldBefore['before_sha256']===$original['before_sha256']&&$fieldBefore['resource_manifest_sha256']===$original['resource_manifest_sha256']&&!isset($original['field_storage_observation']),'original resource digest and result shape preserved');
   ck(!$f['field_routing_verified']&&!$f['mutation_qualified']&&!$f['authorizing']&&!isset($f['value'],$f['value_sha256']),'column readback not routing or mutation authorization');
   foreach(['missing_field','meta_ID','object_ID','fixture_custom`'] as $bad)
    ck($reg::inspect_owned_custom_post_meta($identity,$lease,$bad)['state']==='EXACT_RESOURCE_READBACK_HOLD','unbound or invalid field rejected '.$bad);
   ck($wpdb->update($customTable,['fixture_custom'=>'field_fixture_change'],['object_ID'=>$id])===1,'synthetic physical field changed inside owned transaction');
   $fieldAfter=$reg::inspect_owned_custom_post_meta($identity,$lease,'fixture_custom');
   ck($fieldAfter['before_sha256']!==$fieldBefore['before_sha256']&&$fieldAfter['field_storage_observation']===$f,'physical row digest changes while field schema remains stable');
  } finally {ck($guard::rollback($lease)===true,'exact field fixture rolled back');}
  ck($reg::inspect_owned_custom_post_meta($identity,$lease,'fixture_custom')['state']==='EXACT_RESOURCE_READBACK_HOLD','closed transaction cannot read field evidence');
  $lease=$guard::begin('fixture_custom_field_verify',['outbox'],true);
  ck(is_array($lease),'field verification transaction opened');
  try {ck($reg::inspect_owned_custom_post_meta($identity,$lease,'fixture_custom')===$fieldBefore,'exact physical field observation restored after rollback');}
  finally {ck($guard::rollback($lease)===true,'field verification transaction closed');}
  // Exercise the real adapter on synthetic records only. The fixture's exact
  // allowlist is not installed on a company, nor is a dispatcher grant issued.
  if(!defined('MAD4B_SCP_DIR'))define('MAD4B_SCP_DIR','/package/');
  require_once '/package/includes/class-mad4b-scp-policy.php';
  require_once '/package/includes/class-mad4b-scp-audit.php';
  require_once '/package/includes/adapters/class-mad4b-scp-adapter-base.php';
  require_once '/package/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
  $uid=wp_insert_user(['user_login'=>'fixture_meta_editor','user_pass'=>wp_generate_password(),'role'=>'administrator']);
  ck(is_int($uid)&&$uid>0,'synthetic adapter editor created');
  $previousUser=get_current_user_id();wp_set_current_user($uid);
  $adapter=new MAD4B_SCP_JetEngine_Adapter();$ability='jetengine/update-post-meta';
  $input=['post_id'=>$id,'field'=>'fixture_custom','value'=>'adapter_fixture_change','expected_sha256'=>hash('sha256',wp_json_encode('old'))];
  $allow=static fn($allowed,$field,$postId)=>$field==='fixture_custom'&&(int)$postId===$id;
  $physical=static function()use($wpdb,$customTable,$id){return $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$customTable}` WHERE object_ID=%d",$id),ARRAY_A);};
  $nativeBefore=$physical();$ordinaryBefore=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A);
  try {
   ck($adapter->can_edit_post($input),'original adapter permission callback permits synthetic editor');
   ck(is_wp_error($adapter->capture_reversible_state($ability,$input)),'original field policy denies without fixture allowlist');
   add_filter('mad4b_scp_jetengine_field_write_allowed',$allow,10,3);
   try {
    $snap=$adapter->capture_reversible_state($ability,$input);
    ck(!is_wp_error($snap)&&$snap['state']===['exists'=>true,'value'=>'old'],'actual custom storage capture through adapter');
    $result=$adapter->update_post_meta_value($input);
    ck(!is_wp_error($result)&&$result['value']==='adapter_fixture_change','actual JetEngine adapter update returns desired value');
    $expected=$nativeBefore;$expected['fixture_custom']='adapter_fixture_change';
    ck($physical()===$expected,'adapter changed only declared custom column, preserving neighbor and row identity');
    ck($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A)===$ordinaryBefore,'adapter did not change ordinary postmeta rows');
    ck($adapter->read_reversible_state($ability,$snap['target'])===['exists'=>true,'value'=>'adapter_fixture_change'],'native adapter readback matches physical postimage');
    ck($adapter->restore_reversible_state($ability,$snap['target'],$snap['state'],[])===true,'original adapter restore succeeds');
    ck($physical()===$nativeBefore&&$adapter->read_reversible_state($ability,$snap['target'])===$snap['state'],'adapter restore recovers complete custom row and API value');
    ck($reader::observe_committed_resource_set($cmMembers)['resources'][0]['before_sha256']===$pre['resources'][0]['before_sha256'],'physical digest restored by actual adapter restore');
   } finally {remove_filter('mad4b_scp_jetengine_field_write_allowed',$allow,10);}
   // Separate disposable ordinary metadata object: prove the exact-row native
   // primitive without introducing a production ability or changing the single-row contract.
   require_once '/package/includes/adapters/class-mad4b-scp-full-content-operations-adapter.php';
   $content=new MAD4B_SCP_Full_Content_Operations_Adapter();
   $mp=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Multi-row fixture']);
   ck(is_int($mp)&&$mp>0,'synthetic multi-row object created');
   $key='fixture_multi';$v1=['x'=>1];$v2=['x'=>2];$v3=['x'=>3];
   $mid1=add_post_meta($mp,$key,$v1);$mid2=add_post_meta($mp,$key,$v2);$mid3=add_post_meta($mp,$key,$v1);
   ck($mid1&&$mid2&&$mid3&&count(array_unique([$mid1,$mid2,$mid3]))===3,'native rows include distinct IDs and repeated identical value');
   $rows=static fn()=>$wpdb->get_results($wpdb->prepare("SELECT meta_id,post_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND BINARY meta_key=BINARY %s ORDER BY meta_id",$mp,$key),ARRAY_A);
   $before=$rows();$beforeValues=get_post_meta($mp,$key,false);
   ck(count($before)===3&&$beforeValues===[$v1,$v2,$v1],'actual API and physical multiset agree');
   $mi=['post_id'=>$mp,'field'=>$key,'value'=>$v3,'expected_sha256'=>hash('sha256',wp_json_encode($v1))];
   $ci=['post_id'=>$mp,'key'=>$key,'value'=>$v3,'expected_exists'=>true,'expected_sha256'=>$mi['expected_sha256']];
   $permit=static fn($allowed,$field,$postId)=>$field===$key&&(int)$postId===$mp;
   add_filter('mad4b_scp_jetengine_field_write_allowed',$permit,10,3);
   try {
    ck($adapter->can_edit_post($mi)&&$content->can_edit_post($ci),'original permission callbacks permit fixture editor');
    $jt=['post_id'=>$mp,'field'=>$key];$ctarget=['post_id'=>$mp,'key'=>$key];
    foreach([
      'JetEngine capture'=>$adapter->capture_reversible_state($ability,$mi),
      'JetEngine update'=>$adapter->update_post_meta_value($mi),
      'JetEngine readback'=>$adapter->read_reversible_state($ability,$jt),
      'JetEngine restore'=>$adapter->restore_reversible_state($ability,$jt,['exists'=>true,'value'=>$v1],[]),
      'Content set capture'=>$content->capture_reversible_state('mad4b/content-set-meta',$ci),
      'Content delete capture'=>$content->capture_reversible_state('mad4b/content-delete-meta',$ci),
      'Content set'=>$content->content_set_meta($ci),
      'Content delete'=>$content->content_delete_meta($ci),
      'Content readback'=>$content->read_reversible_state('mad4b/content-set-meta',$ctarget),
      'Content restore'=>$content->restore_reversible_state('mad4b/content-set-meta',$ctarget,['exists'=>true,'value'=>$v1],[])
     ] as $label=>$out){
      ck(is_wp_error($out)&&$out->get_error_code()==='mad4b_single_meta_contract_incomplete'&&$out->get_error_data()['storage_observation']['api_row_count']===3,$label.' refuses actual multi-row target');
     }
    ck($rows()===$before&&get_post_meta($mp,$key,false)===$beforeValues,'all multi-row values and physical IDs preserved by rejected contracts');
   } finally {remove_filter('mad4b_scp_jetengine_field_write_allowed',$permit,10);}
   $target=get_metadata_by_mid('post',$mid2);
   ck($target&& (int)$target->post_id===$mp&&$target->meta_key===$key&&$target->meta_value===$v2,'original exact-row native read resolves ID and typed value');
   // The native API alone is not CAS, an authority, or a general storage router.
   ck(update_metadata_by_mid('post',$mid2,$v3)===true,'native exact-row primitive changes selected row');
   $expectedRows=$before;$expectedRows[1]['meta_value']=maybe_serialize($v3);
   ck($rows()===$expectedRows&&get_post_meta($mp,$key,false)===[$v1,$v3,$v1],'selected row changed with sibling rows and IDs intact');
   ck(update_metadata_by_mid('post',$mid2,$v2)===true,'native exact-row inverse succeeds');
   ck($rows()===$before&&get_post_meta($mp,$key,false)===$beforeValues,'native exact-row inverse restores complete physical row set and API values');
   // Use the existing executor closure lock, not an alternate mutation path.
   require_once ABSPATH.'cas.php';$lock=new ReflectionMethod(MAD4B_Company_Executor_Time_CAS_V1::class,'lock_rows');
   ck($reg::inspect_owned_post_meta_row($mp,$key,$mid2,[])['state']==='EXACT_RESOURCE_READBACK_HOLD','exact row evidence requires original transaction');
   $lease=$guard::begin('fixture_meta_row_lock',['outbox'],true);ck(is_array($lease),'exact row transaction opened');
   try {
    ck($lock->invoke(null,$mp),'original executor locks multi-row resource');
    $rowBefore=$reg::inspect_owned_post_meta_row($mp,$key,$mid2,$lease);
    ck($rowBefore['state']==='EXACT_POST_META_ROW_OBSERVED'&&$rowBefore['row_count']===3&&!$rowBefore['authorizing']&&!$rowBefore['lock_verified']&&!$rowBefore['mutation_qualified'],'exact row and siblings observed without authority or implied lock');
    foreach([[$id,$key,$mid2],[$mp,'Fixture_multi',$mid2],[$mp,$key,999999999],[$mp,'fixture_token',$mid2]] as [$pid,$mk,$mid])
     ck($reg::inspect_owned_post_meta_row($pid,$mk,$mid,$lease)['state']==='EXACT_RESOURCE_READBACK_HOLD','mismatched or sensitive exact row refused');
    $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);$observer->suppress_errors(true);$observer->query('SET SESSION innodb_lock_wait_timeout=1');
    try {
     foreach([$mid2,$mid3] as $mid){
      ck($observer->query('START TRANSACTION')!==false,'independent metadata lock probe starts');
      $locked=$observer->get_var($observer->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_id=%d FOR UPDATE",$mid));
      ck($locked===null&&stripos($observer->last_error,'Lock wait timeout')!==false,'original resource lock blocks independent metadata row writer');
      $observer->query('ROLLBACK');
     }
    } finally {$observer->close();}
    // Test-only CAS rehearsal: original lock above, read-only exact comparison,
    // native writer and full physical postimage check. No registered writer or grant.
    $attempt=static function(array $expected,$value)use($reg,$mp,$key,$mid2,$lease,$rows){
     $check=$reg::compare_owned_post_meta_row($mp,$key,$mid2,$lease,$expected);
     if($check['state']!=='EXACT_PREIMAGE_MATCH')return $check;
     $before=$rows();$desired=$before;
     foreach($desired as &$r)if((int)$r['meta_id']===$mid2)$r['meta_value']=maybe_serialize($value);unset($r);
     update_metadata_by_mid('post',$mid2,$value);
     return ['state'=>$rows()===$desired?'FIXTURE_POSTIMAGE_MATCH':'FIXTURE_POSTIMAGE_MISMATCH','authorizing'=>false];
    };
    $wrong=$rowBefore;unset($wrong['sibling_set_sha256']);
    ck($attempt($wrong,$v3)['state']==='EXPECTED_PREIMAGE_INVALID'&&$rows()===$before,'incomplete expected preimage refuses fixture write');
    $wrong=$rowBefore;$wrong['identity_sha256']=str_repeat('0',64);
    ck($attempt($wrong,$v3)['differences']===['identity_sha256']&&$rows()===$before,'wrong identity refuses fixture write');
    $cmp=$reg::compare_owned_post_meta_row($mp,$key,$mid2,$lease,$rowBefore);
    ck($cmp['state']==='EXACT_PREIMAGE_MATCH'&&!$cmp['lock_verified']&&!$cmp['mutation_qualified']&&!$cmp['authorizing'],'exact comparison is not a lock or grant');
    ck($attempt($rowBefore,$v3)['state']==='FIXTURE_POSTIMAGE_MATCH','locked fixture CAS changes only exact native row');
    $physicalAfter=$rows();$stale=$attempt($rowBefore,$v1);
    ck($stale['state']==='PREIMAGE_MISMATCH'&&$stale['differences']===['row_state_sha256','sibling_set_sha256']&&$rows()===$physicalAfter,'stale target refuses second write');

    $changed=$reg::inspect_owned_post_meta_row($mp,$key,$mid2,$lease);
    ck($changed['identity_sha256']===$rowBefore['identity_sha256']&&$changed['row_state_sha256']!==$rowBefore['row_state_sha256']&&$changed['sibling_set_sha256']!==$rowBefore['sibling_set_sha256'],'row identity stable and exact state digests change');
    ck($changed['other_rows_sha256']===$rowBefore['other_rows_sha256'],'non-target rows digest remains stable');
    ck($attempt($changed,$v2)['state']==='FIXTURE_POSTIMAGE_MATCH','locked inverse uses fresh postimage');
    ck($reg::inspect_owned_post_meta_row($mp,$key,$mid2,$lease)===$rowBefore,'row inverse restores exact physical digests');
    ck(update_metadata_by_mid('post',$mid3,$v3)===true,'synthetic sibling row changes independently');
    $changed=$reg::inspect_owned_post_meta_row($mp,$key,$mid2,$lease);
    ck($changed['row_state_sha256']===$rowBefore['row_state_sha256']&&$changed['sibling_set_sha256']!==$rowBefore['sibling_set_sha256'],'sibling drift detected even when target value unchanged');
    $physicalAfter=$rows();$stale=$attempt($rowBefore,$v3);
    ck($stale['state']==='PREIMAGE_MISMATCH'&&$stale['differences']===['sibling_set_sha256']&&$rows()===$physicalAfter,'sibling-only drift refuses fixture write');
    ck($changed['other_rows_sha256']!==$rowBefore['other_rows_sha256'],'non-target digest detects sibling drift');
    // Native hooks may claim success without writing. The physical comparison
    // must reject the false success, even with a fresh expected preimage.
    $noop=static fn($check)=>true;
    add_filter('update_post_metadata_by_mid',$noop,10,1);
    try {ck($attempt($changed,$v3)['state']==='FIXTURE_POSTIMAGE_MISMATCH'&&$rows()===$physicalAfter,'false native success rejected by full physical postimage');}
    finally {remove_filter('update_post_metadata_by_mid',$noop,10);}

   } finally {ck($guard::rollback($lease)===true,'original multi-row transaction rolled back');}
   ck($reg::inspect_owned_post_meta_row($mp,$key,$mid2,$lease)['state']==='EXACT_RESOURCE_READBACK_HOLD','closed transaction rejects exact row read');
   // The API may cache uncommitted values. Verify physical rollback first,
   // then invalidate only the disposable target cache before API comparison.
   ck($rows()===$before,'transaction rollback restores complete physical row set');
   wp_cache_delete($mp,'post_meta');ck(get_post_meta($mp,$key,false)===$beforeValues,'targeted cache refresh matches rolled-back rows');

  } finally {wp_set_current_user($previousUser);}
  ck($wpdb->update($customTable,['fixture_custom'=>'new'],['object_ID'=>$id])===1,'synthetic physical custom metadata changed');
  ck(get_post_meta($id,'fixture_custom',true)==='old','native custom cache remains warm');
  $post=$reader::observe_committed_resource_set($cmMembers);
  ck($post['state']==='PHYSICAL_SET_SAMPLE_OBSERVED'&&$pre['resources'][0]['before_sha256']!==$post['resources'][0]['before_sha256'],'physical custom digest detects change despite warm cache');
  ck($pre['resources'][2]['before_sha256']===$post['resources'][2]['before_sha256'],'ordinary post digest does not cover custom metadata');
  $ct=[];
  foreach($pre['resources'] as $i=>$r){
   $t=array_intersect_key($r,array_flip(['site_uuid','canonical_origin','environment','ownership_scope','company_preservation_sha256','resource_type','resource_id']));
   $ct[]=$t+['preimage_sha256'=>$r['before_sha256'],'postimage_sha256'=>$post['resources'][$i]['before_sha256'],'pre_manifest_sha256'=>$r['resource_manifest_sha256'],'post_manifest_sha256'=>$post['resources'][$i]['resource_manifest_sha256']];
  }
  $cd=MAD4B_SCP_Canonicalization::digest('resource-typed-postimage-target-set:v1',$ct);
  $cr=$j::record_effect_observation($ctx,6,$rr['event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$cd,'observation_sha256'=>$e['observation_sha256'],'job_identity_sha256'=>null]);
  ck(is_array($cr)&&$recovery::observe_typed_resource_postimage_set($ctx['operation_id'],$ct)['state']==='ALL_POSTIMAGE_MATCH','custom metadata set journal-bound postimage');
  ck($reader::observe_committed_resource_set([array_replace($cm,['resource_id'=>'fixture_transport:9999999999'])])['state']==='READBACK_UNAVAILABLE','missing custom object refused');
  ck($reader::observe_committed_resource_set([array_replace($cm,['resource_id'=>'post:'.$id])])['state']==='READBACK_UNAVAILABLE','wrong object type refused');
  require_once '/package/includes/class-mad4b-scp-resource-dependencies.php';
  $deps=MAD4B_SCP_Resource_Dependencies::class;
  $graph=$deps::observe_post_instance((string)$id);
  $keys=array_map(static fn($m)=>$m['resource_type'].':'.$m['resource_id'],$graph['members']??[]);
  ck($graph['state']==='DIRECT_CANDIDATES_OBSERVED'&&!$graph['effect_closure_verified']&&!$graph['execution_ready'],'direct instance discovery is nonauthorizing');
  ck(in_array('wordpress.post:'.$id,$keys,true)&&in_array('jetengine.custom_post_meta:fixture_transport:'.$id,$keys,true),'root and custom storage automatically discovered');
  ck(count(array_filter($keys,static fn($k)=>str_starts_with($k,'wordpress.term:')))===1,'physical taxonomy membership discovered');
  ck(in_array('jetengine.relation:903:'.$id.':'.$id2,$keys,true)&&in_array('jetengine.relation:904:'.$id.':'.$id2,$keys,true),'shared and dedicated outgoing edges discovered');
  ck(in_array('duplicate_relation_edge',$graph['blockers'],true),'duplicate edge reported as blocker');
  $incoming=$deps::observe_post_instance((string)$id2);
  ck(in_array('jetengine.relation:903:'.$id.':'.$id2,array_map(static fn($m)=>$m['resource_type'].':'.$m['resource_id'],$incoming['members']),true),'incoming relation discovered');
  ck(in_array('custom_row_unverified',$incoming['blockers'],true),'registered custom storage without row explicitly unresolved');
  ck($deps::observe_post_instance((string)$id)['observation_sha256']===$graph['observation_sha256'],'stable direct graph fingerprint');
  $lease=$guard::begin('fixture_dependencies_nested',['outbox'],true);
  ck(is_array($lease)&&$deps::observe_post_instance((string)$id)['state']==='READBACK_UNAVAILABLE'&&is_array($guard::observe_owned_transaction($lease)),'discovery preserves caller transaction');
  ck($guard::rollback($lease)===true,'caller dependency transaction closed');
  $id3=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Fixture three']);
  ck(is_int($id3)&&$id3>0,'synthetic transitive endpoint created');
  $relations[903]->update($id2,$id3);
  $chain=$deps::observe_post_instance_graph((string)$id,2);
  ck(($chain['expanded_posts']['wordpress.post:'.$id3]??null)===2,'two-hop endpoint reached through intermediate post');
  $one=$deps::observe_post_instance_graph((string)$id,1);
  ck(!isset($one['expanded_posts']['wordpress.post:'.$id3])&&in_array('depth_frontier',$one['blockers'],true),'depth boundary retains candidate without expansion');
  $relations[903]->update($id3,$id);
  $walk=$deps::observe_post_instance_graph((string)$id,2);
  ck($walk['state']==='RECURSIVE_CANDIDATES_OBSERVED'&&count($walk['expanded_posts'])===3,'cyclic native endpoint graph terminates with three unique posts');
  ck(count($walk['members'])===count(array_unique(array_map(static fn($m)=>$m['resource_type'].':'.$m['resource_id'],$walk['members']))),'compiled typed identities unique');
  ck(in_array('wordpress.post:'.$id3,array_keys($walk['expanded_posts']),true)&&!$walk['effect_closure_verified']&&!$walk['execution_ready'],'transitive graph remains advisory');
  ck($deps::observe_post_instance_graph((string)$id,2)['observation_sha256']===$walk['observation_sha256'],'recursive fingerprint stable');
  $shallow=$deps::observe_post_instance_graph((string)$id,0);
  ck(count($shallow['expanded_posts'])===1&&in_array('depth_frontier',$shallow['blockers'],true),'depth frontier explicitly marked');
  ck($deps::observe_post_instance_graph((string)$id,4)['state']==='READBACK_UNAVAILABLE','unsupported traversal depth refused');
  ck($deps::observe_post_instance_graph('9999999999')['state']==='READBACK_UNAVAILABLE','missing graph root refused');
  ck($wpdb->insert($table,['cct_status'=>'draft'])===1,'synthetic CCT endpoint seeded');$ci=(string)$wpdb->insert_id;
  ck($wpdb->insert($table,['cct_status'=>'draft'])===1,'second CCT endpoint seeded');$ci2=(string)$wpdb->insert_id;
  $cross=[];
  foreach([905=>['posts::fixture_transport','cct::fixture_rows',$id,$ci],906=>['cct::fixture_rows','cct::fixture_rows',$ci,$ci2],907=>['cct::fixture_rows','terms::fixture_tax',$ci2,(int)$tid]] as $rid=>$cfg){
   $rel=new \Jet_Engine\Relations\Relation($rid,['db_table'=>true,'parent_object'=>$cfg[0],'child_object'=>$cfg[1],'type'=>'many_to_many'],true);
   $rel->db->create_table();$rel->meta_db->create_table();$je->relations->add_active_relation($rid,$rel);
   $rel->db->insert(['rel_id'=>$rid,'parent_object_id'=>$cfg[2],'child_object_id'=>$cfg[3],'parent_rel'=>0]);$cross[$rid]=$rel;
  }
  $graph=$deps::observe_typed_instance_graph((string)$id,3);
  ck($graph['state']==='RECURSIVE_CANDIDATES_OBSERVED','typed traversal returns candidates');
  $keys=array_map(static fn($m)=>$m['resource_type'].':'.$m['resource_id'],$graph['members']);
  ck(in_array('jetengine.cct:fixture_rows:901:'.$ci,$keys,true),'post to native CCT endpoint resolved');
  ck(in_array('jetengine.cct:fixture_rows:901:'.$ci2,$keys,true),'CCT to CCT endpoint resolved');
  ck(in_array('wordpress.term:'.$tid,$keys,true),'CCT to native term endpoint resolved');
  ck(($graph['expanded_resources']['jetengine.cct:fixture_rows:901:'.$ci]??null)===1&&($graph['expanded_resources']['jetengine.cct:fixture_rows:901:'.$ci2]??null)===2,'cross-provider expansion records actual hop distance');
  ck(in_array(['from'=>'jetengine.cct:fixture_rows:901:'.$ci2,'to'=>'wordpress.term:'.$tid,'basis'=>'physical_relation_endpoint'],$graph['membership_links'],true),'term reached through CCT endpoint declaration');
  ck(count($keys)===count(array_unique($keys))&&!$graph['effect_closure_verified'],'typed identities remain unique and advisory');
  ck($deps::observe_typed_instance_graph((string)$id,3)['observation_sha256']===$graph['observation_sha256'],'typed graph stable');
  $cross[905]->db->insert(['rel_id'=>905,'parent_object_id'=>$id,'child_object_id'=>999999999,'parent_rel'=>0]);
  $missing=$deps::observe_typed_instance_graph((string)$id,3);
  ck(in_array('wordpress.post:'.$id.':endpoint_identity_unverified',$missing['blockers'],true),'missing cross-provider endpoint is explicit blocker');
  ck(!in_array('jetengine.cct:fixture_rows:901:999999999',array_map(static fn($m)=>$m['resource_type'].':'.$m['resource_id'],$missing['members']),true),'unverified endpoint excluded from candidate identities');
  // A separate clean graph exercises dynamic candidate union and all five physical readers.
  register_post_type('fixture_evidence',['public'=>true]);
  register_taxonomy('fixture_evidence_tax','fixture_evidence');
  $et=wp_insert_term('Evidence term','fixture_evidence_tax');ck(!is_wp_error($et),'isolated candidate taxonomy created');
  $ev=wp_insert_post(['post_type'=>'fixture_evidence','post_status'=>'draft','post_title'=>'Evidence root']);
  ck(is_int($ev)&&$ev>0,'cross storage fixture root created');
  wp_set_object_terms($ev,[(int)$et['term_id']],'fixture_evidence_tax');
  $edb=new \Jet_Engine\CPT\Custom_Tables\DB('fixture_evidence_meta',['meta_ID'=>'bigint(20) NOT NULL AUTO_INCREMENT','object_ID'=>'bigint(20)','fixture_extra'=>'TEXT']);
  $edb->create_table();
  $estore=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($edb,'post','fixture_evidence',['fixture_extra']);
  update_post_meta($ev,'fixture_extra','first');
  ck($wpdb->insert($table,['cct_status'=>'draft'])===1,'cross storage fixture CCT row seeded');$ec=(string)$wpdb->insert_id;
  $er=new \Jet_Engine\Relations\Relation(908,['db_table'=>true,'parent_object'=>'posts::fixture_evidence','child_object'=>'cct::fixture_rows','type'=>'many_to_many'],true);
  $er->db->create_table();$er->meta_db->create_table();$je->relations->add_active_relation(908,$er);
  $er->db->insert(['rel_id'=>908,'parent_object_id'=>$ev,'child_object_id'=>$ec,'parent_rel'=>0]);
  $evidence=$deps::observe_cross_storage_candidates([(string)$ev],1);
  ck($evidence['state']==='CANDIDATE_PHYSICAL_SET_OBSERVED','discovered cross storage candidate set physically observed');
  $types=array_column($evidence['physical_observation']['resources'],'resource_type');sort($types,SORT_STRING);
  ck($types===['jetengine.cct','jetengine.custom_post_meta','jetengine.relation','wordpress.post','wordpress.term'],'all five native resource types discovered and read: '.implode(',',$types));
  ck(!$evidence['causal_effect_verified']&&!$evidence['effect_closure_verified']&&!$evidence['snapshot_certified'],'cross storage evidence is not causal closure');
  ck($deps::observe_cross_storage_candidates([(string)$ev],1)===$evidence,'cross storage evidence stable');
  $fieldPreviousUser=get_current_user_id();wp_set_current_user($uid);
  $inv=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($ev);
  ck($inv['state']==='PHYSICAL_FIELD_INVENTORY_OBSERVED'&&isset($inv['fields']['custom:fixture_extra']),'native custom column inventory discovered');
  ck(!isset($inv['fields']['postmeta:fixture_extra'])&&!$inv['field_routing_verified'],'custom storage not mislabeled as core or certified routing');
  $parity=$reg::observe_native_field_parity($ev,'fixture_extra');
  ck($parity['state']==='SCALAR_VALUE_MATCH'&&$parity['storage']==='jetengine_custom_post_meta'&&!$parity['write_routing_verified'],'custom native scalar parity observed without write claim');
  $wpdb->update($edb->table(),['fixture_extra'=>'second'],['object_ID'=>$ev]);
  $driftParity=$reg::observe_native_field_parity($ev,'fixture_extra');
  ck($driftParity['state']==='SCALAR_VALUE_DRIFT','custom warm cache drift detected');
  $fieldReview=$recovery::review_post_field_inventory($inv);
  ck($fieldReview['state']==='FIELD_INVENTORY_REVIEW_PROJECTED'&&count($fieldReview['changes'])===1&&$fieldReview['changes'][0]['storage']==='jetengine_custom_post_meta'&&$fieldReview['changes'][0]['field']==='fixture_extra','custom column drift detected without row selector');
  ck($fieldReview['changes'][0]['registered_field_references']===[]&&!$fieldReview['field_routing_verified'],'custom routing not inferred');
  $wpdb->insert($wpdb->postmeta,['post_id'=>$ev,'meta_key'=>'fixture_extra','meta_value'=>'shadow']);
  $overlap=MAD4B_SCP_Resource_Registry::observe_post_field_inventory($ev);
  ck(isset($overlap['fields']['custom:fixture_extra'],$overlap['fields']['postmeta:fixture_extra']),'same key in two physical stores retained');
  $wpdb->update($edb->table(),['fixture_extra'=>'third'],['object_ID'=>$ev]);
  $overlapReview=$recovery::review_post_field_inventory($overlap);
  ck($overlapReview['changes'][0]['state']==='MULTIPLE_STORAGE_LOCATIONS_REVIEW'&&$overlapReview['changes'][0]['registered_field_references']===[],'overlap not routed to writer');
  ck($reg::observe_native_field_parity($ev,'fixture_extra')['state']==='MULTIPLE_STORAGE_LOCATIONS_REVIEW','overlapping storage refuses parity match');
  $wpdb->delete($wpdb->postmeta,['post_id'=>$ev,'meta_key'=>'fixture_extra']);
  $wpdb->update($edb->table(),['fixture_extra'=>'second'],['object_ID'=>$ev]);
  // Native CRUD only in disposable fixture, never the live provider.
  $beforeNative=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$edb->table()} WHERE object_ID=%d",$ev),ARRAY_A);
  update_post_meta($ev,'fixture_extra','native fixture write');
  $afterNative=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$edb->table()} WHERE object_ID=%d",$ev),ARRAY_A);
  $expectedNative=$beforeNative;$expectedNative['fixture_extra']='native fixture write';
  ck($afterNative===$expectedNative&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$ev,'fixture_extra'))===0,'fixture native update touches exact custom column not core');
  ck($reg::observe_native_field_parity($ev,'fixture_extra')['state']==='SCALAR_VALUE_MATCH','native custom write readback parity');
  delete_post_meta($ev,'fixture_extra');
  $afterDelete=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$edb->table()} WHERE object_ID=%d",$ev),ARRAY_A);
  ck(is_array($afterDelete)&&$afterDelete['meta_ID']===$beforeNative['meta_ID']&&$afterDelete['fixture_extra']===''&&metadata_exists('post',$ev,'fixture_extra'),'native custom delete clears column but preserves metadata existence');
  update_post_meta($ev,'fixture_extra','second');
  ck($reg::observe_native_field_parity($ev,'fixture_extra')['state']==='SCALAR_VALUE_MATCH','fixture native value restored');
  wp_set_current_user($fieldPreviousUser);
  $changedEvidence=$deps::observe_cross_storage_candidates([(string)$ev],1);
  ck($changedEvidence['discovery_sha256']===$evidence['discovery_sha256']&&$changedEvidence['observation_sha256']!==$evidence['observation_sha256'],'physical custom storage drift changes evidence without graph drift');
  $delta=$recovery::compare_cross_storage_samples($evidence,$changedEvidence);
  ck($delta['state']==='SAME_CANDIDATE_SET_COMPARED'&&!$delta['graph_changed']&&count($delta['targets'])===5,'cross storage delta projects exact existing typed target set');
  $deltaStates=array_column($delta['resources'],'state','resource_key');
  ck($deltaStates['jetengine.custom_post_meta:fixture_evidence:'.$ev]==='OBSERVED_STATE_CHANGED'&&count(array_filter($deltaStates,static fn($v)=>$v==='OBSERVED_UNCHANGED'))===4,'one custom storage change and four unchanged candidates classified');
  ck($recovery::observe_cross_storage_postimage($ctx['operation_id'],$evidence,$changedEvidence)['journal_comparison']['state']==='TARGET_REFERENCE_NOT_OBSERVED','unrecorded candidate target set not journal qualified');
  $unboundReview=$recovery::plan_cross_storage_review($ctx['operation_id'],$evidence,$changedEvidence);
  ck($unboundReview['state']==='ADVISORY_REVIEW_PROJECTED'&&count(array_filter($unboundReview['resources'],static fn($r)=>$r['review_action']==='REOBSERVE_EXACT_RESOURCE_AND_MEMBERSHIP'))===5,'unbound review never assumes current state');
  $head=$j::head($ctx['operation_id']);
  $deltaRef=$j::record_effect_observation($ctx,(int)$head['latest_sequence'],$head['latest_event_sha256'],['scope'=>'immediate','resource_set_sha256'=>$delta['target_sha256'],'observation_sha256'=>$changedEvidence['observation_sha256'],'job_identity_sha256'=>null]);
  ck(!is_wp_error($deltaRef),'fixture exact cross storage target reference recorded');
  $bound=$recovery::observe_cross_storage_postimage($ctx['operation_id'],$evidence,$changedEvidence);
  ck($bound['journal_comparison']['state']==='ALL_POSTIMAGE_MATCH'&&!$bound['effect_closure_verified'],'original journal comparison verifies exact current candidate postimages only');
  $review=$recovery::plan_cross_storage_review($ctx['operation_id'],$evidence,$changedEvidence);
  ck($review['state']==='ADVISORY_REVIEW_PROJECTED'&&count(array_filter($review['resources'],static fn($r)=>$r['review_action']==='PRESERVE_OBSERVED_STATE'))===5,'matching postimages projected as preserve only');
  ck(!$review['execution_ready']&&!$review['retry_authorized']&&!$review['authorizing'],'review is never execution or retry admission');
  ck($recovery::plan_cross_storage_review($ctx['operation_id'],$evidence,$changedEvidence)===$review,'review digest stable');
  $wpdb->update($edb->table(),['fixture_extra'=>'third'],['object_ID'=>$ev]);
  ck($recovery::observe_cross_storage_postimage($ctx['operation_id'],$evidence,$changedEvidence)['journal_comparison']['state']==='MIXED_OR_OTHER_PHYSICAL_STATE','later physical drift detected through original recovery');
  $conflictReview=$recovery::plan_cross_storage_review($ctx['operation_id'],$evidence,$changedEvidence);
  $conflicts=array_values(array_filter($conflictReview['resources'],static fn($r)=>$r['review_action']==='REVIEW_CONFLICTING_PHYSICAL_STATE'));
  ck(count($conflicts)===1&&$conflicts[0]['resource_key']==='jetengine.custom_post_meta:fixture_evidence:'.$ev&&$conflicts[0]['exact_repair_operation']===null,'conflict review does not invent unsupported repair');
  $wpdb->update($edb->table(),['fixture_extra'=>'second'],['object_ID'=>$ev]);
  $tampered=$changedEvidence;$tampered['root_ids']=['9999999999'];
  ck($recovery::compare_cross_storage_samples($evidence,$tampered)['state']==='SAMPLE_INVALID','candidate observation digest mismatch refused');
  ck($recovery::compare_cross_storage_samples($evidence,$deps::observe_cross_storage_candidates([(string)$ev],0))['state']==='DISCOVERY_SCOPE_MISMATCH','different discovery depth refused');
  wp_set_object_terms($ev,[],'fixture_evidence_tax');
  $removed=$deps::observe_cross_storage_candidates([(string)$ev],1);
  $membershipDelta=$recovery::compare_cross_storage_samples($changedEvidence,$removed);
  ck($membershipDelta['state']==='CANDIDATE_MEMBERSHIP_CHANGED'&&!isset($membershipDelta['targets'])&&in_array('CANDIDATE_NOT_REDISCOVERED',array_column($membershipDelta['resources'],'state'),true),'removed membership not interpreted as deleted resource');
  $reverseDelta=$recovery::compare_cross_storage_samples($removed,$changedEvidence);
  ck($reverseDelta['state']==='CANDIDATE_MEMBERSHIP_CHANGED'&&in_array('CANDIDATE_NEWLY_DISCOVERED',array_column($reverseDelta['resources'],'state'),true),'newly discovered candidate not interpreted as creation');
  ck(!isset($recovery::observe_cross_storage_postimage($ctx['operation_id'],$changedEvidence,$removed)['journal_comparison']),'membership delta never submits truncated intersection for journal comparison');
  $membershipReview=$recovery::plan_cross_storage_review($ctx['operation_id'],$changedEvidence,$removed);
  ck($membershipReview['journal_comparison_state']==='NOT_COMPARED'&&count(array_filter($membershipReview['resources'],static fn($r)=>$r['review_action']==='REOBSERVE_EXACT_RESOURCE_AND_MEMBERSHIP'))===5,'changed membership requires reobservation not deletion');
  wp_set_object_terms($ev,[(int)$et['term_id']],'fixture_evidence_tax');
  ck($j::head($ctx['operation_id'])['latest_event_sha256']===$deltaRef['event_sha256'],'cross storage comparison does not advance journal');
  ck($deps::observe_cross_storage_candidates([(string)$ev,(string)$ev],1)['state']==='READBACK_UNAVAILABLE','duplicate roots rejected');
  $ev2=wp_insert_post(['post_type'=>'fixture_evidence','post_status'=>'draft','post_title'=>'Second evidence root']);
  ck(is_int($ev2)&&$ev2>0,'second cross storage root created');
  wp_set_object_terms($ev2,[(int)$et['term_id']],'fixture_evidence_tax');
  update_post_meta($ev2,'fixture_extra','neighbor');
  $er->db->insert(['rel_id'=>908,'parent_object_id'=>$ev2,'child_object_id'=>$ec,'parent_rel'=>0]);
  $union=$deps::observe_cross_storage_candidates([(string)$ev,(string)$ev2],0);
  ck($union['state']==='CANDIDATE_PHYSICAL_SET_OBSERVED'&&count($union['candidate_members'])===8&&count($union['physical_observation']['resources'])===8,'two roots deduplicate shared CCT and term identities');
  ck($deps::observe_cross_storage_candidates([(string)$ev2,(string)$ev],0)===$union,'root order does not change evidence');
  ck(!empty($union['discovery_blockers'])&&!$union['effect_closure_verified'],'bounded frontier retained in observed union');
  $missingRow=$deps::observe_cross_storage_candidates([(string)$id2],0);
  ck($missingRow['state']==='CANDIDATE_PHYSICAL_READBACK_UNAVAILABLE'&&!empty($missingRow['discovery_blockers']),'unreadable candidate not silently dropped');
  $custom->insert(['object_ID'=>$id,'fixture_custom'=>'duplicate']);
  ck($reader::observe_committed_resource_set([$cm])['state']==='READBACK_UNAVAILABLE','duplicate custom rows refused');
  $custom->insert(['object_ID'=>$id2,'fixture_custom'=>'other']);
  $other=['resource_type'=>'jetengine.custom_post_meta','resource_id'=>'fixture_transport:'.$id2];
  ck($reader::observe_committed_resource_set([$other])['state']==='PHYSICAL_SET_SAMPLE_OBSERVED','different exact object remains readable');
  $duplicateOwner=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($custom,'post','fixture_transport',['fixture_custom']);
  ck($reader::observe_committed_resource_set([$other])['state']==='READBACK_UNAVAILABLE','ambiguous registered storage owners refused');
  ck(in_array('custom_owner_ambiguous',$deps::observe_post_instance((string)$id2)['blockers'],true),'ambiguous custom owner reported in graph');


 }
 return;
}
throw new RuntimeException('invalid fixture phase');
