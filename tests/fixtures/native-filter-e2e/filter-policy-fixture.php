<?php
/** Isolated fixture only: activate actual service owner for native filter test. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
if(($_SERVER['HTTP_X_MAD4B_ISOLATED_FILTER_POLICY']??null)!=='observe')return;
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
if(!in_array($path,['/p1-native-listing/','/p1-direct-load-more/'],true)&&
    !($path==='/wp-admin/admin-ajax.php'&&($_POST['action']??null)==='jet_smart_filters'&&($_POST['provider']??null)==='jet-engine/p1-listing'))return;
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require_once ABSPATH.'observer/098-service-visibility-elementor.php';
