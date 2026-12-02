<?php
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||DB_NAME!=='resource_fixture'||ABSPATH!=='/fixture-wp/'||wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test')return;
require_once '/fixture-code/render-observer/class-mad4b-scp-content-readiness-alerts.php';
add_action('wp_footer',[MAD4B_SCP_Content_Readiness_Alerts::class,'browser_emit_response_freshness'],PHP_INT_MAX);
