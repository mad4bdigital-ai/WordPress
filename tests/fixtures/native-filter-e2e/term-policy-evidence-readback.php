<?php
/** Independent normalization and persistence of real term listing evidence. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/class-mad4b-scp-locale-experience-alerts.php';
require ABSPATH.'observer/class-mad4b-scp-presentation-browser-evidence.php';
wp_set_current_user(1);
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$packet=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$clean=$c::normalize_component_observation($packet);
$r=$clean['listing_results']??null;
$p=$r['groups'][0]['policy_evidence']['term_scope']??null;
if(!$r||!$r['complete']||($p['status']??null)!=='passed'||$p['receipt']['returned']!==2||
 $p['receipt']['outside']!==0||$p['receipt']['bound_items']!==2||$p['certifies_policy_correctness']||$clean['certifies_behavior'])
 throw new RuntimeException('term browser evidence rejected');
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('storage');
foreach(['bound_items'=>1,'state'=>'owner_scope_mismatch'] as $k=>$v){
 $bad=$packet;$bad['component_instances']['listing_results']['groups'][0]['policy_evidence']['term_scope'][$k]=$v;
 $r=$c::normalize_component_observation($bad)['listing_results'];
 if($r['complete']||$r['groups'][0]['policy_evidence']['term_scope']['status']!==($k==='state'?'failed':'unknown'))throw new RuntimeException('forged term success');
}
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'term_scope'=>'passed','forged_success_rejected'=>true]).PHP_EOL;
