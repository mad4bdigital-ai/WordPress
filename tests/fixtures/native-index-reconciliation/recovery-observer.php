<?php
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||DB_NAME!=='resource_fixture'||ABSPATH!=='/fixture-wp/'||wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test')return;
require_once '/fixture-code/render-observer/class-mad4b-scp-content-readiness-alerts.php';
require_once '/fixture-code/page-dependency-cache.php';
$c=MAD4B_SCP_Content_Readiness_Alerts::class;
add_action('mad4b_native_index_cache_retry',[$c,'retry_index_cache_cron'],10,1);
add_action('mad4b_native_index_cache_watchdog',[$c,'index_cache_watchdog']);
add_action('init',[$c,'ensure_index_cache_recovery_schedule'],35);
