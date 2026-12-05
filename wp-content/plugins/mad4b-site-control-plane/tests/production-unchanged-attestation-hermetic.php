<?php
/** Pure receipt normalization and digest checks; no OAuth, network, DB or production access. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; public function __construct($code,$message='',$data=array()){$this->code=$code;} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_normalize_path($path){return str_replace('\\','/',$path);}
function att_check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS '.$label.PHP_EOL;}
class MAD4B_SCP_Site_Profile { public static function related_origin($environment){return 'production'===$environment?'https://prod.example.invalid':'';} }
require_once dirname(__DIR__).'/includes/class-mad4b-scp-production-unchanged-attestation.php';
$c='MAD4B_SCP_Production_Unchanged_Attestation';
att_check($c::CONTRACT==='mad4b.production-unchanged-receipt.v2','exact v2 contract identity');
att_check($c::MAX_PLUGINS===256&&$c::MAX_OBSERVATION_WINDOW===300&&$c::TTL===1800,'bounded plugin and freshness windows');

$runtime=array('contract'=>$c::RUNTIME_CONTRACT,'environment'=>' Production ','site_url'=>'https://prod.example.invalid/','wordpress_version'=>'7.1.3','php_version'=>'8.5.12','db_server_info'=>'MariaDB 11.8.9','active_theme_stylesheet'=>'Theme-Child','active_theme_version'=>'1.2.0');
$normalized_runtime=$c::normalize_runtime($runtime);
att_check(!is_wp_error($normalized_runtime)&&$normalized_runtime['environment']==='production'&&$normalized_runtime['site_url']==='https://prod.example.invalid'&&$normalized_runtime['active_theme_stylesheet']==='theme-child','production runtime canonicalization');
att_check(is_wp_error($c::normalize_runtime(array_merge($runtime,array('site_url'=>'https://staging.example.invalid')))),'foreign environment origin denied');
att_check(is_wp_error($c::normalize_runtime(array_merge($runtime,array('php_version'=>'')))),'incomplete runtime identity denied');
att_check(is_wp_error($c::normalize_runtime(array_replace($runtime,array('contract'=>'wrong')))),'wrong runtime contract denied');

$plugins=array(
 array('plugin_file'=>'zeta/zeta.php','version'=>'2.0','active'=>true),
 array('plugin_file'=>'alpha/alpha.php','version'=>'1.0','active'=>false),
);
$normalized_plugins=$c::normalize_plugins($plugins);
att_check(!is_wp_error($normalized_plugins)&&$normalized_plugins[0]['plugin_file']==='alpha/alpha.php'&&count($normalized_plugins)===2,'plugin inventory sorted by stable identity');
att_check(is_wp_error($c::normalize_plugins(array($plugins[0],$plugins[0]))),'duplicate plugin identities denied');
att_check(is_wp_error($c::normalize_plugins(array(array('plugin_file'=>'../evil.php','version'=>'1','active'=>true)))),'path traversal plugin identity denied');
att_check(is_wp_error($c::normalize_plugins(array(array('plugin_file'=>'/absolute/plugin.php','version'=>'1','active'=>true)))),'absolute plugin path denied');
att_check(is_wp_error($c::normalize_plugins(array())),'empty plugin inventory denied');

$now=strtotime('2026-11-29T04:00:00Z');
$observation=function($at,$runtime,$plugins)use($c){return array('observed_at'=>$at,'runtime'=>$runtime,'plugin_inventory_contract'=>$c::PLUGIN_CONTRACT,'plugins'=>$plugins);};
$baseline=$observation('2026-11-29T03:58:00Z',$normalized_runtime,$normalized_plugins);
$observed=$observation('2026-11-29T03:59:00Z',$normalized_runtime,$normalized_plugins);
$normalized_observation=$c::normalize_observation($baseline);
att_check(!is_wp_error($normalized_observation)&&count($normalized_observation['plugins'])===2,'full production observation normalized');
att_check(is_wp_error($c::normalize_observation(array_merge($baseline,array('plugin_inventory_contract'=>'bad')))),'plugin inventory contract mismatch denied');

$candidate=array('source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('c',64),'artifact_identity'=>'mad4b-control-plane-core');
$receipt=array(
 'contract'=>$c::CONTRACT,'candidate_sha'=>$candidate['source_commit_sha'],'build_fingerprint'=>$candidate['build_fingerprint'],
 'package_manifest_digest'=>$candidate['package_manifest_digest'],'artifact_identity'=>$candidate['artifact_identity'],
 'target'=>'production','origin'=>'https://prod.example.invalid','environment'=>'production',
 'producer'=>array('contract'=>$c::PRODUCER_CONTRACT,'read_only'=>true,'environment_ability'=>$c::ENVIRONMENT_ABILITY,'site_ability'=>$c::SITE_ABILITY,'plugin_inventory_ability'=>$c::PLUGIN_ABILITY),
 'baseline'=>$baseline,'observed'=>$observed,'issued_at'=>'2026-11-29T03:59:30Z',
 'issuer'=>$c::FINALIZER_ISSUER,'provenance'=>$c::FINALIZER_PROVENANCE
);
$receipt['evidence_digest']=$c::receipt_digest($receipt);
$gate=$c::evaluate_receipt($receipt,$candidate,true,$now);
att_check(!empty($gate['ready'])&&$gate['state']==='ready'&&$gate['fresh']===true,'matching fresh unchanged receipt passes read-only evaluation');
att_check(!empty($gate['producer_verified'])&&preg_match('/^sha256:[a-f0-9]{64}$/',$gate['production_runtime_identity']),'receipt output binds derived runtime identity');

$changed=$receipt;$changed['observed']['runtime']['php_version']='8.5.13';$changed['evidence_digest']=$c::receipt_digest($changed);
$changed_gate=$c::evaluate_receipt($changed,$candidate,true,$now);
att_check(empty($changed_gate['ready'])&&in_array('production_snapshot_changed',$changed_gate['blockers'],true),'runtime drift blocks unchanged receipt');
$wrong_candidate=$receipt;$wrong_candidate['candidate_sha']=str_repeat('d',40);$wrong_candidate['evidence_digest']=$c::receipt_digest($wrong_candidate);
$wrong_gate=$c::evaluate_receipt($wrong_candidate,$candidate,true,$now);
att_check(in_array('candidate_mismatch',$wrong_gate['blockers'],true),'candidate mismatch denied');
$untrusted=$c::evaluate_receipt($receipt,$candidate,false,$now);
att_check(in_array('untrusted_finalizer_context',$untrusted['blockers'],true),'untrusted external finalizer denied');
$stale=$receipt;$stale['issued_at']='2026-11-29T03:40:00Z';$stale['baseline']['observed_at']='2026-11-29T03:00:00Z';$stale['observed']['observed_at']='2026-11-29T03:01:00Z';$stale['evidence_digest']=$c::receipt_digest($stale);
$stale_gate=$c::evaluate_receipt($stale,$candidate,true,$now);
att_check(in_array('stale_evidence',$stale_gate['blockers'],true),'stale receipt denied');

// Digest input order is canonical; the externally supplied digest never hashes itself.
$reordered=$receipt;$reordered['candidate_sha']='';$reordered['candidate_sha']=$candidate['source_commit_sha'];$reordered['producer']=array_reverse($receipt['producer'],true);
att_check($c::receipt_digest($receipt)===$c::receipt_digest($reordered),'receipt digest canonical over object key order');
$bad_digest=$receipt;$bad_digest['evidence_digest']=str_repeat('0',64);
att_check(in_array('evidence_digest_mismatch',$c::evaluate_receipt($bad_digest,$candidate,true,$now)['blockers'],true),'tampered receipt digest denied');

echo "PRODUCTION_UNCHANGED_ATTESTATION_HERMETIC: PASS".PHP_EOL;
