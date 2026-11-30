<?php
/** Portable entrypoint into the original two-request WordPress CI sequence.
 * Run only on an independently provisioned, isolated disposable fixture.
 * It does not create the fixture and is not a deployment or authority route.
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) throw new RuntimeException('WordPress CLI test fixture required.');
require_once __DIR__.'/runtime-integration-fixture.php';
$phase=getenv('MAD4B_RUNTIME_INTEGRATION_PHASE');
$profile=class_exists('MAD4B_SCP_Site_Profile')?MAD4B_SCP_Site_Profile::status():null;
$installed=class_exists('MAD4B_SCP_Site_Profile')?realpath((new ReflectionClass('MAD4B_SCP_Site_Profile'))->getFileName()):false;
$expected=realpath(dirname(__DIR__).'/includes/class-mad4b-scp-site-profile.php');
$user=wp_get_current_user();
$fixture=[
    'phase'=>$phase, 'marker'=>getenv('MAD4B_RUNTIME_INTEGRATION_FIXTURE'),
    'wp_cli'=>true, 'environment'=>wp_get_environment_type(),
    'home'=>get_option('home'), 'siteurl'=>get_option('siteurl'),
    'db_name'=>defined('DB_NAME')?DB_NAME:null, 'multisite'=>is_multisite(),
    'username'=>$user->user_login, 'admin'=>current_user_can('manage_options'),
    'profile_configured'=>is_array($profile)&&array_key_exists('configured',$profile)?$profile['configured']:null,
    'installed_test_tree_match'=>$installed!==false&&$expected!==false&&$installed===$expected,
];
$error=mad4b_runtime_integration_fixture_error($fixture);
if ($error!=='') throw new RuntimeException('Runtime integration fixture admission: '.$error);
require __DIR__.($phase==='baseline'?'/runtime-smoke.php':'/runtime-reversible-mutation-smoke.php');
