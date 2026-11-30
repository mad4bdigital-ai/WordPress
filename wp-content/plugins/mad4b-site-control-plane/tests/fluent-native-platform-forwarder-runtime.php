<?php
/** Exercise the original Platform forwarder before Control Plane loads. */
define('ABSPATH',__DIR__.'/');
$plugins=dirname(__DIR__,2);
$forwarder=$plugins.'/mad4b-platform/modules/bootstrap/005-mad4b-fluentcrm-abilities-early-registration.php';
$root=sys_get_temp_dir().'/mad4b-fluent-forwarder-'.bin2hex(random_bytes(8));
mkdir($root,0700);
define('WP_PLUGIN_DIR',$root);
$GLOBALS['fixture_active']=[];
$GLOBALS['fixture_actions']=[];
function get_option($key,$default=[]){return $key==='active_plugins'?$GLOBALS['fixture_active']:$default;}
function add_action($hook,$callback,$priority=10){$GLOBALS['fixture_actions'][]=[$hook,$callback,$priority];}
function ck($value,$label){if(!$value)throw new RuntimeException($label);echo "PASS $label\n";}
$names=['mad4b-site-control-plane','alternate-control-plane'];
try {
 foreach($names as $name){
  mkdir($root.'/'.$name.'/bootstrap',0700,true);
  copy(dirname(__DIR__).'/bootstrap/mad4b-fluent-native-abilities.php',$root.'/'.$name.'/bootstrap/mad4b-fluent-native-abilities.php');
 }
 require $forwarder;
 ck(!class_exists('MAD4B_SCP_Fluent_Native_Abilities',false),'inactive source is not loaded');
 $GLOBALS['fixture_active']=['mad4b-site-control-plane/mad4b-site-control-planeXphp','../mad4b-site-control-plane/mad4b-site-control-plane.php'];
 require $forwarder;
 ck(!class_exists('MAD4B_SCP_Fluent_Native_Abilities',false),'malformed active plugin paths do not qualify');
 $GLOBALS['fixture_active']=array_map(static fn($n)=>$n.'/mad4b-site-control-plane.php',$names);
 require $forwarder;
 ck(!class_exists('MAD4B_SCP_Fluent_Native_Abilities',false),'ambiguous active sources remain unresolved');
 $GLOBALS['fixture_active']=['mad4b-site-control-plane/mad4b-site-control-plane.php'];
 require $forwarder;
 ck(class_exists('MAD4B_SCP_Fluent_Native_Abilities',false),'exact active original bootstrap loaded before plugin initialization');
 ck(array_column($GLOBALS['fixture_actions'],0)===['wp_abilities_api_categories_init','wp_abilities_api_init'],'original lifecycle hooks only');
 require $forwarder;
 MAD4B_SCP_Fluent_Native_Abilities::boot();
 ck(count($GLOBALS['fixture_actions'])===2,'repeated load is idempotent');
} finally {
 foreach($names as $name){
  unlink($root.'/'.$name.'/bootstrap/mad4b-fluent-native-abilities.php');
  rmdir($root.'/'.$name.'/bootstrap');rmdir($root.'/'.$name);
 }
 rmdir($root);
}
