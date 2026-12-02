<?php
/** Real browser packet normalization and persistent readback, fixture only. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
require ABSPATH.'observer/class-mad4b-scp-locale-experience-alerts.php';
require ABSPATH.'observer/class-mad4b-scp-presentation-browser-evidence.php';
wp_set_current_user(1);
$c='MAD4B_SCP_Presentation_Browser_Evidence_V1';
$packet=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$clean=$c::normalize_component_observation($packet);
$s=$clean['listing_results']['groups'][0]['semantic']??null;
if(!$s||!$clean['listing_results']['complete']||$s['selector_status']!=='passed'||$s['delta_status']!=='passed'||$s['certifies_result_semantics']||$clean['certifies_behavior']||$clean['complete'])throw new RuntimeException('semantic packet rejected');
if(!$c::store_component_observation($clean)||!$c::store_component_observation($clean))throw new RuntimeException('persistent readback failed');
$bad=$packet;$bad['component_instances']['listing_results']['groups'][0]['semantic']['bound_items']=0;
$r=$c::normalize_component_observation($bad)['listing_results'];
if($r['complete']||$r['groups'][0]['semantic']['selector_status']!=='unknown')throw new RuntimeException('unbound success accepted');
echo wp_json_encode(['stored'=>true,'idempotent_readback'=>true,'selectors'=>$s['selector_status'],'delta'=>$s['delta_status'],'certifies_result_semantics'=>false]).PHP_EOL;
