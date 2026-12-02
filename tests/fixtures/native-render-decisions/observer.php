<?php
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||DB_NAME!=='resource_fixture'||ABSPATH!=='/fixture-wp/'||wp_get_environment_type()!=='local'||home_url()!=='https://fixture.example.test')return;
require_once '/fixture-code/render-observer/class-mad4b-scp-presentation-integrity.php';
require_once '/fixture-code/render-observer/class-mad4b-scp-native-render-binding.php';
add_action('wp',[MAD4B_SCP_Native_Render_Binding::class,'register'],100);
