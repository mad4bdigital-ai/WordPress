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
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('storage readback failed');
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'generation'=>$r['generation_status'],'coverage'=>$r['coverage_status'],'verified'=>$r['verified']]).PHP_EOL;
