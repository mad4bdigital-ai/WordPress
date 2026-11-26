<?php
/** Pure diagnostic contract only; no signed admission, runtime modification or execution. */
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-dependency-summary.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
$c=MAD4B_Original313_Dependency_Summary_V1::class;
$r=$c::summarize([],[],[],null,null);
ck($r['state']==='DEPENDENCY_OBSERVATIONS_INCOMPLETE','empty diagnostics incomplete');
ck($r['families']['user_storage']==='UNAVAILABLE'&&$r['families']['provider_descriptor']==='UNAVAILABLE','missing reviews explicit');
ck(in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true),'missing writer explicit');
ck(!$r['same_transaction_verified']&&!$r['execution_ready']&&!$r['authorizing']&&!$r['mutation_performed'],'diagnostic contract never authorizes');
ck(count($r['remaining_requirements'])===7,'remaining verification requirements explicit');
$writer=str_repeat('a',64);
$r=$c::summarize(['writer_server_sha256'=>$writer],[],['writer_server_sha256'=>str_repeat('b',64)],null,null);
ck(in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true),'different writers reported');
$r=$c::summarize(['writer_server_sha256'=>$writer],[],['writer_server_sha256'=>$writer],null,null);
ck(!in_array('WRITER_OBSERVATION_MISMATCH',$r['observation_issues'],true)&&!$r['same_transaction_verified'],'matching writer is not same transaction');

// Pure digest comparison, not a Site Profile enrollment or a runtime authorization.
$stored=['rows'=>['profile'=>['value_sha256'=>str_repeat('c',64)]],
    'read_only_transaction_verified'=>true,'snapshot_consistency_verified'=>true];
$sample=['contract'=>'mad4b.site-profile.cache-observation.v1','state'=>'PROFILE_CACHE_MATCHED_OBSERVED',
    'cached_profile_matches_option'=>true,'cached_status_digest_matches'=>true,
    'option_record_sha256'=>str_repeat('c',64),'authorizing'=>false];
$matched=$c::compare_profile_cache($stored,$sample,$sample);
ck($matched['state']==='PROFILE_STORAGE_MATCHED_OBSERVED'&&$matched['sampled_profile_storage_matched']
    &&!$matched['evaluator_reads_bound']&&!$matched['authorizing'],'matching digest remains a nonauthorizing observation');
$stale=array_replace($sample,['option_record_sha256'=>str_repeat('d',64)]);
ck($c::compare_profile_cache($stored,$stale,$stale)['state']==='PROFILE_STORAGE_MISMATCH_HOLD','stale cache despite matching WP view held');
ck($c::compare_profile_cache($stored,$sample,$stale)['state']==='PROFILE_OBSERVATION_CHANGED_HOLD','changed process sample held');
ck($c::compare_profile_cache($stored,null,$sample)['state']==='PROFILE_OBSERVATION_UNAVAILABLE','missing process sample unavailable');
ck($c::compare_profile_cache([],$sample,$sample)['state']==='PROFILE_OBSERVATION_UNQUALIFIED','missing independent snapshot unqualified');
$missing=array_replace($sample,['cached_status_digest_matches'=>false]);
ck($c::compare_profile_cache($stored,$missing,$missing)['state']==='PROFILE_CACHE_INCOMPLETE_HOLD','cached status mismatch held');
$r=$c::summarize([],[],[],null,null,$matched);
ck($r['families']['profile_cache']==='OBSERVED'&&!$r['execution_ready']
    &&in_array('PROFILE_CACHE_BINDING',$r['remaining_requirements'],true),'profile observation does not close runtime binding requirement');
