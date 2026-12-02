<?php
/** Normalize and persist real direct native browser transport evidence. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/class-mad4b-scp-locale-experience-alerts.php';
require ABSPATH.'observer/class-mad4b-scp-presentation-browser-evidence.php';
wp_set_current_user(1);
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$packet=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$clean=$c::normalize_component_observation($packet);
$r=$clean['direct_listing_transport']??null;
if(!$r||!$r['complete']||$r['generation_status']!=='passed'||$r['coverage_status']!=='passed'||
    $r['verified']!==2||$r['certifies_database_snapshot']||$clean['complete']||$clean['certifies_behavior']||
    !$clean['listing_results']['complete']||$clean['listing_results']['groups'][0]['fragment_context']['semantic_status']!=='passed')
    throw new RuntimeException('native direct packet rejected');
if(($argv[2]??null)==='policy'){
    if($r['policy_coverage_status']!=='passed'||array_column($r['policy_groups'][0]['batches'],'result_count')!==[2,2,1])throw new RuntimeException('direct policy coverage failed');
    foreach($r['policy_groups'][0]['batches'] as $b)if($b['policy_evidence']['transformation']['status']!=='passed')throw new RuntimeException('policy batch rejected');
    $bad=$packet;$bad['component_instances']['direct_listing_transport']['policy_groups'][0]['batches'][1]['policy_evidence']=null;
    $v=$c::normalize_component_observation($bad)['direct_listing_transport'];
    if($v['complete']||$v['policy_coverage_status']!=='unknown')throw new RuntimeException('missing policy accepted');
    $bad=$packet;$bad['component_instances']['direct_listing_transport']['policy_groups'][0]['batches'][1]['policy_evidence']['transformation']['state']='owner_policy_mismatch';
    $v=$c::normalize_component_observation($bad)['direct_listing_transport'];
    if($v['complete']||$v['policy_coverage_status']!=='failed')throw new RuntimeException('mismatched policy accepted');
    $bad=$packet;
    $b=&$bad['component_instances']['direct_listing_transport']['policy_groups'][0]['batches'][1];
    $b['result_count']=1;$b['query_count']=1;$b['policy_evidence']['transformation']['input']=1;$b['policy_evidence']['transformation']['output']=1;$b['policy_evidence']['transformation']['bound_items']=1;
    unset($b);
    $v=$c::normalize_component_observation($bad)['direct_listing_transport'];
    if($v['complete']||$v['policy_coverage_status']!=='unknown')throw new RuntimeException('different rendered counts accepted');
    echo wp_json_encode(['policy_coverage'=>'passed','missing_and_mismatch_validation'=>true]).PHP_EOL;
}
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('storage readback failed');
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'generation'=>$r['generation_status'],'coverage'=>$r['coverage_status'],'verified'=>$r['verified']]).PHP_EOL;
