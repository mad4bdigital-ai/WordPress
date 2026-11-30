<?php
/**
 * Compatibility bridge to the single Control Plane source. No second
 * provider bootstrap and no fallback which enables a disabled plugin.
 */
if (!defined('ABSPATH')) exit;
$mad4b_fluent_sources=[];
foreach((array)get_option('active_plugins',[]) as $file){
    if(!is_string($file)||!preg_match('#^[a-z0-9-]+/mad4b-site-control-plane\\.php$#D',$file))continue;
    $candidate=WP_PLUGIN_DIR.'/'.dirname($file).'/bootstrap/mad4b-fluent-native-abilities.php';
    if(is_file($candidate)&&is_readable($candidate)&&!is_link($candidate))$mad4b_fluent_sources[$file]=$candidate;
}
if(count($mad4b_fluent_sources)===1)require_once reset($mad4b_fluent_sources);
unset($mad4b_fluent_sources,$file,$candidate);
