<?php
/** Independent validation and DB readback of the actual browser packet. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(home_url()!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/class-mad4b-scp-locale-experience-alerts.php';
require ABSPATH.'observer/class-mad4b-scp-presentation-browser-evidence.php';
wp_set_current_user(1);
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$packet=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$clean=$c::normalize_component_observation($packet);
if(!$clean||!$clean['filter_events']['complete']||$clean['filter_events']['coverage_status']!=='passed'||
    $clean['filter_events']['generation_status']!=='passed'||!$clean['listing_results']['complete']||
    $clean['certifies_behavior']||$clean['complete'])throw new RuntimeException('native browser evidence rejected');
$expected=$argv[2]??'covered';
$group=$clean['filter_events']['coverage']['groups'][0]??[];
if(($clean['filter_events']['semantic_coverage_status']??null)!==($expected==='empty'?'not_applicable':'passed'))throw new RuntimeException('cumulative semantic status mismatch');
if($expected==='covered'){
 $batches=$clean['filter_events']['semantic_coverage']['groups'][0]['batches'];
 if(count($batches)!==3||array_column($batches,'result_count')!==[2,2,1])throw new RuntimeException('semantic batch readback mismatch');
 $forged=$packet;$forged['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][1]['bound_items']=0;
 $r=$c::normalize_component_observation($forged)['filter_events'];
 if($r['complete']||$r['semantic_coverage_status']!=='unknown')throw new RuntimeException('unbound cumulative success accepted');
}

if(($argv[3]??null)==='policy'){
 $status=$clean['filter_events']['policy_coverage_status']??null;
 if($status!==($expected==='empty'?'not_applicable':'passed'))throw new RuntimeException('policy coverage status mismatch');
 if($expected==='covered'){
  foreach($batches as $b)if(($b['policy_evidence']['transformation']['status']??null)!=='passed')throw new RuntimeException('policy batch missing');
  $bad=$packet;unset($bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][1]['policy_evidence']);
  $r=$c::normalize_component_observation($bad)['filter_events'];
  if($r['complete']||$r['policy_coverage_status']!=='unknown')throw new RuntimeException('missing policy evidence accepted');
  $bad=$packet;$bad['component_instances']['filter_events']['semantic_coverage']['groups'][0]['batches'][1]['policy_evidence']['transformation']['state']='owner_policy_mismatch';
  $r=$c::normalize_component_observation($bad)['filter_events'];
  if($r['complete']||$r['policy_coverage_status']!=='failed')throw new RuntimeException('policy mismatch accepted');
 }
 echo wp_json_encode(['policy_coverage'=>$status,'missing_and_mismatch_validation'=>$expected==='covered']).PHP_EOL;
}
if(!in_array($expected,['covered','empty'],true)||($group['state']??null)!==$expected)throw new RuntimeException('unexpected coverage state');
if($expected==='empty'&&($clean['listing_results']['groups'][0]['result_count']!==0||$group['pages']!==0))throw new RuntimeException('empty evidence mismatch');
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('database readback failed');
$bad=$packet;$bad['component_instances']['filter_events']['coverage']['groups'][0]['observed_pages']=2;
if($c::normalize_component_observation($bad)!==null)throw new RuntimeException('contradictory coverage accepted');
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'coverage'=>$clean['filter_events']['coverage_status'],
 'generation'=>$clean['filter_events']['generation_status'],'semantic'=>$clean['filter_events']['semantic_coverage_status'],'page_count'=>$clean['filter_events']['coverage']['groups'][0]['observed_pages'],
 'result_count'=>$clean['listing_results']['groups'][0]['result_count'],'certifies_behavior'=>false]).PHP_EOL;
