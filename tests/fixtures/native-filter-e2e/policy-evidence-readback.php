<?php
/** Isolated native browser receipt normalization and persistence. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/class-mad4b-scp-locale-experience-alerts.php';
require ABSPATH.'observer/class-mad4b-scp-presentation-browser-evidence.php';
wp_set_current_user(1);
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$packet=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$clean=$c::normalize_component_observation($packet);
$listing=$clean['listing_results']??null;
$p=$listing['groups'][0]['policy_evidence']??null;
if(!$p||!$listing['complete']||$p['post_scope']['status']!=='passed'||$p['transformation']['status']!=='passed'||
    $p['post_scope']['certifies_policy_correctness']||$clean['certifies_behavior'])throw new RuntimeException('policy normalization failed');
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('policy persistent readback failed');
$bad=$packet;$bad['component_instances']['listing_results']['groups'][0]['policy_evidence']['post_scope']['bound_items']=0;
$r=$c::normalize_component_observation($bad)['listing_results'];
if($r['complete']||$r['groups'][0]['policy_evidence']['post_scope']['status']!=='unknown')throw new RuntimeException('unbound policy success accepted');
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'post_scope'=>'passed','transformation'=>'passed','unbound_success_rejected'=>true,'certifies_policy_correctness'=>false]).PHP_EOL;
