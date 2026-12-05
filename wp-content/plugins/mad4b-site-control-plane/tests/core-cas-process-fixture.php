<?php
/** Real WordPress + MariaDB, core and shared-cache admission fixtures. No live credentials or data. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH')||!in_array($argv[2]??'',['core-cas','redis-cas-hold','memcached-cas-hold'],true))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
if(($argv[2]??'')==='memcached-cas-hold')define('MAD4B_FIXTURE_MULTI_STORAGE',true);
define('WP_INSTALLING',true);define('MAD4B_JE_ISOLATED_FIXTURE',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','https://fixture.invalid');define('WP_SITEURL','https://fixture.invalid');define('WP_CLI',true);
$table_prefix='fixture_';$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';$_SERVER['HTTPS']='on';
require ABSPATH.'wp-settings.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$shared=($argv[2]??'')!=='core-cas';
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture'&&(bool)wp_using_ext_object_cache()===$shared,'isolated database and expected cache mode');
$phase=$argv[1]??'';
register_post_type('tour-rates',['public'=>true,'has_archive'=>true]);
register_post_type('tours-and-activities',['public'=>true,'has_archive'=>true]);
register_taxonomy('fixture_tax','tour-rates',['public'=>true]);
if($phase==='seed'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty fixture database');
 make_db_current_silent('all');populate_roles();
 update_option('siteurl',WP_SITEURL);update_option('home',WP_HOME);update_option('permalink_structure','/%postname%/');
 update_option('blogname','Fixture');
 $uid=wp_insert_user(['user_login'=>'fixture_cas_admin','user_pass'=>wp_generate_password(),'role'=>'administrator']);
 ck(is_int($uid)&&$uid>0,'fixture admin created');
 $tour=wp_insert_post(['post_type'=>'tours-and-activities','post_status'=>'publish','post_title'=>'Fixture tour'],true);
 $id=wp_insert_post(['post_type'=>'tour-rates','post_status'=>'publish','post_title'=>'Fixture rate'],true);
 ck(is_int($tour)&&is_int($id)&&$tour>0&&$id>0,'fixture rate and parent tour created');
 $mid=add_post_meta($id,'rate_title','fixture-old',true);
 add_post_meta($id,'related_tour_id',$tour,true);
 add_post_meta($id,'fixture_unrelated','preserved',true);
 $term=wp_insert_term('Fixture term','fixture_tax');ck(!is_wp_error($term),'fixture taxonomy created');
 wp_set_object_terms($id,[(int)$term['term_id']],'fixture_tax');
 add_option('fixture_core_cas_ids',[$uid,$id,$mid,$tour],'','no');
 add_option('mad4b_cache_lifecycle_routes_v1',[],'','no');
}
wp_installing(false);
[$uid,$id,$mid,$tour]=get_option('fixture_core_cas_ids');
wp_set_current_user($uid);
ck(current_user_can('manage_options'),'native administrator capability');
class MAD4B_SCP_Site_Profile {
 public static function profile(){return ['site_uuid'=>'11111111-1111-4111-8111-111111111111','canonical_origin'=>'https://fixture.invalid','environment'=>'production'];}
 public static function status(){return ['configured'=>true,'origin_match'=>true,'environment_match'=>true,'deployment_binding_match'=>true,'site_uuid'=>'11111111-1111-4111-8111-111111111111'];}
}
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
require ABSPATH.'evidence.php';
require ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
$guard=MAD4B_SCP_Database_Transaction_Guard::class;$reader=MAD4B_Company_Exact_Resource_Evidence_V1::class;$cache=MAD4B_Cache_Lifecycle_V1::class;
if($phase==='seed'){
 ck(MAD4B_SCP_Schema::install_or_upgrade()===true,'original governance schema installed');
 $before=$reader::inspect('wordpress.post',(string)$id);
 ck($before['state']==='EXACT_RESOURCE_READ_ONLY_OBSERVED','native before image');
 $lease=$guard::begin('fixture_expected_postimage',['outbox'],true);
 ck(is_array($lease),'fixture postimage transaction');
 ck($wpdb->update($wpdb->postmeta,['meta_value'=>'fixture-new'],['meta_id'=>$mid])===1,'fixture expected after image prepared');
 $after=$reader::inspect_owned_post((string)$id,$lease);
 ck($after['state']==='EXACT_RESOURCE_READ_ONLY_OBSERVED'&&$after['before_sha256']!==$before['before_sha256'],'owned expected postimage');
 ck($guard::rollback($lease)===true,'fixture expected image rolled back');
 add_option('fixture_core_cas_images',[$before,$after],'','no');
 return;
}
[$before,$after]=get_option('fixture_core_cas_images');
// Test-only ephemeral signing key, in-memory copy of original source.
// All signature, scope, policy, cache-hold and transaction checks remain.
$keypair=sodium_crypto_sign_keypair();
$secret=sodium_crypto_sign_secretkey($keypair);
$pub=base64_encode(sodium_crypto_sign_publickey($keypair));
$source=file_get_contents(ABSPATH.'cas.php');
$source=preg_replace("/public const ORIGINAL_305_PUBLIC_B64='[^']+';/","public const ORIGINAL_305_PUBLIC_B64='".$pub."';",$source,1,$count);
ck($count===1,'one ephemeral public key substitution in fixture source');
eval('?>'.$source);
$cas=MAD4B_Company_Executor_Time_CAS_V1::class;
$job=str_repeat('a',32);$once='mad4b_executor_cas_once_'.$job;
$fields=['contract'=>$cas::CONTRACT,'original_job_id'=>$job,'company_code'=>'fixture','environment'=>'production',
 'site_uuid'=>'11111111-1111-4111-8111-111111111111','canonical_origin'=>'https://fixture.invalid','native_operation'=>'company.resource.cas.apply',
 'source_plan_sha256'=>hash('sha256','fixture-plan'),'resource_type'=>'wordpress.post','resource_id'=>(string)$id,'post_type'=>'tour-rates','meta_key'=>'rate_title','meta_id'=>$mid,
 'expected_before_sha256'=>$before['before_sha256'],'expected_manifest_sha256'=>$before['resource_manifest_sha256'],'expected_company_preservation_sha256'=>$before['company_preservation_sha256'],
 'expected_meta_value_sha256'=>hash('sha256','fixture-old'),'new_meta_value_sha256'=>hash('sha256','fixture-new'),'expected_after_sha256'=>$after['before_sha256'],
 'issued_epoch'=>time(),'expires_epoch'=>time()+180,'nonce'=>str_repeat('b',32)];
$sign=static fn($f)=>$f+['signature'=>base64_encode(sodium_crypto_sign_detached(implode("\n",array_map(static fn($k)=>(string)$f[$k],$cas::FIELDS)),$secret))];
$proof=$sign($fields);
$physical=static fn()=>$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id=%d",$mid));
// Observe the physical reservation independently of the structured evidence reader.
$reservation=static function()use($wpdb,$once){
 $rows=$wpdb->get_results($wpdb->prepare("SELECT option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2",$once),ARRAY_A);
 if(!is_array($rows)||$wpdb->last_error||count($rows)>1)throw new RuntimeException('reservation observation unavailable');
 return $rows[0]??null;
};

if($phase==='shared-hold'){
 ck($physical()==='fixture-old','physical preimage unchanged before request');
 ck(get_post_meta($id,'rate_title',true)==='fixture-old','native metadata warmed');
 $found=false;$oldCache=wp_cache_get($id,'post_meta',true,$found);
 ck($found&&is_array($oldCache),'shared provider contains actual metadata');
 $oldLedger=$cache::read_route_ledger();
 $oldHead=$cache::observe_resource_generation($id);
 $result=$cas::apply_signed($proof,'fixture-new');
 ck(($result['reason']??null)==='CAS_SHARED_CACHE_SNAPSHOT_NOT_QUALIFIED'&&!$result['atomic_mutation_applied']&&!$result['automatic_retry_authorized'],'original signed executor refuses unqualified shared cache');
 ck($physical()==='fixture-old'&&$cache::read_route_ledger()===$oldLedger&&$cache::observe_resource_generation($id)===$oldHead,'source generation and ledger unchanged');
 ck($reservation()===null,'no durable job reservation created');
 ck(wp_cache_get($id,'post_meta',true,$found)===$oldCache&&$found,'existing shared cache left intact');
}elseif($phase==='shared-observe'){
 ck($physical()==='fixture-old'&&get_post_meta($id,'rate_title',true)==='fixture-old','fresh process sees original source and cache');
 ck($reservation()===null&&$cache::read_route_ledger()===[],'no reservation or outbox created');
 ck($cache::observe_resource_generation($id)['state']==='HEAD_ABSENT','no generation created');
}elseif($phase==='reject'){
 $bad=$proof;$bad['signature']=base64_encode(str_repeat('x',64));
 ck($cas::apply_signed($bad,'fixture-new')['reason']==='SIGNED_ORIGINAL_JOB_CAS_WITNESS_INVALID','invalid signature rejected');
 $bad=$sign(array_replace($fields,['meta_key'=>'single_price']));
 ck($cas::apply_signed($bad,'fixture-new')['reason']==='FIRST_PARTY_TARGET_PROVIDER_SCOPE_NOT_ADMITTED','unadmitted price field rejected by original policy');
 $bad=$sign(array_replace($fields,['expected_after_sha256'=>str_repeat('f',64)]));
 $result=$cas::apply_signed($bad,'fixture-new');
 ck(($result['reason']??null)==='CAS_POSTIMAGE_OR_COMPANY_PRESERVATION_MISMATCH','wrong expected after image rejected: '.($result['reason']??'none'));
 ck($physical()==='fixture-old'&&$reservation()===null&&$cache::read_route_ledger()===[],'failed after-image rolls back source reservation and ledger');
}elseif($phase==='commit'){
 $result=$cas::apply_signed($proof,'fixture-new');
 ck($result['state']==='ATOMIC_CAS_APPLIED_PENDING_INDEPENDENT_313','full original apply_signed commits: '.($result['reason']??'ok'));
 ck($physical()==='fixture-new'&&$result['cache_intent_persisted']&&!$result['original_313_signed'],'native source and durable cache intent committed');
 $stored=$reservation();
 $review=$cas::observe_job_evidence($job);
 ck(is_array($stored)&&$stored['autoload']==='no'&&is_array($review)&&($review['state']??null)==='LOCAL_JOB_EVIDENCE_OBSERVED'&&($review['authorizing']??null)===false,'structured nonauthorizing reservation committed');
 ck(json_decode($stored['option_value'],true)===$review['record']&&$review['record']['fence_sha256']===$fields['new_meta_value_sha256'],'independent physical reservation matches structured record and original fence');
 ck($review['record']['local_precommit_evidence_sha256']===$result['local_precommit_evidence_sha256'],'exact durable job evidence matches response');
 ck($cas::apply_signed($proof,'fixture-new')['state']==='EXECUTOR_CAS_HOLD','original replay denied');
}elseif($phase==='observe'){
 $stored=$reservation();
 $review=$cas::observe_job_evidence($job);
 ck(is_array($review)&&($review['state']??null)==='LOCAL_JOB_EVIDENCE_OBSERVED'&&($review['authorizing']??null)===false,'fresh process recovers original nonauthorizing executor evidence');
 ck(is_array($stored)&&$stored['autoload']==='no'&&json_decode($stored['option_value'],true)===$review['record']&&$review['record']['fence_sha256']===$fields['new_meta_value_sha256'],'fresh physical reservation matches exact original fence and structured record');
 $row=$reader::inspect('wordpress.post',(string)$id);
 ck($row['before_sha256']===$after['before_sha256']&&$row['company_preservation_sha256']===$before['company_preservation_sha256'],'fresh native postimage and company preservation match');
 ck($physical()==='fixture-new'&&get_post_meta($id,'fixture_unrelated',true)==='preserved','exact target and unrelated metadata verified');
 ck($cache::observe_resource_generation($id)['state']==='HEAD_OBSERVED'&&isset($cache::read_route_ledger()['object:post_meta:'.$id]),'generation and pending object intent durable');
}else throw new RuntimeException('invalid phase');
