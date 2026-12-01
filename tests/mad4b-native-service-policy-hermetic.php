<?php
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
if(in_array('--presentation',$argv,true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
function add_action(...$args){}
function add_filter(...$args){}
function did_action($h){return 0;}
function get_option($name,$default=[]){return $name==='service-activation'?['tours_channel_mode'=>'standalone_and_tour','properties_channel_mode'=>'tour_only','transportations_channel_mode'=>'disabled']:$default;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot();
$r=MAD4B_Native_Presentation_Loader_V1::status();
if($r['service_policy']!=='loaded'||$r['policy_context']!=='loaded'||$r['navigation']!=='loaded')throw new RuntimeException(json_encode($r));
if(!service_channel_allowed('tours','standalone')||service_channel_allowed('properties','standalone')||!service_channel_allowed('properties','tour_component')||service_channel_allowed('transportations','destination_discovery')||service_channel_allowed('unregistered','standalone'))throw new RuntimeException('policy drift');
if(!Presentation_Policy_Context_v1::decide('tours','navigation','discover')['allowed']||Presentation_Policy_Context_v1::decide('transportations','navigation','discover')['allowed'])throw new RuntimeException('context policy drift');
if(defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))throw new RuntimeException('unexpected commerce activation');
if(!defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && Presentation_Policy_Context_v1::decide('tours','archive','offer')['allowed'])throw new RuntimeException('unexpected offer permission');
echo 'PASS native service policy; no MU tree'.PHP_EOL;
