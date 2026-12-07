<?php
define('ABSPATH',__DIR__.'/');
define('WPMU_PLUGIN_DIR',__DIR__.'/missing-fixture-mu');
if(in_array('--presentation',$argv,true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
function add_action(...$args){}
function add_filter($hook,$callback,...$args){$GLOBALS['native_filters'][$hook][]=$callback;}
function apply_filters($hook,$value,...$args){foreach($GLOBALS['native_filters'][$hook]??[] as $cb)$value=$cb($value,...$args);return $value;}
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

// Registry-backed owners are discoverable but never implicitly activated.
add_filter('product_navigation_registry',static function($rows){
 $rows['activities']=['post_type'=>'activity-items','label'=>'Activities'];
 return $rows;
});
if(service_channel_owner('activity-items')!=='activities'||service_channel_owner('activities')!=='activities')throw new RuntimeException('dynamic service owner missing');
if(service_channel_mode('activity-items')!=='disabled'||service_channel_allowed('activity-items','tour_component'))throw new RuntimeException('dynamic owner auto-activated');
if(service_channel_owner('tour-rates')!=='tours')throw new RuntimeException('legacy owner changed');
add_filter('product_navigation_registry',static function($rows){
 $rows['conflicting']=['post_type'=>'activity-items','label'=>'Conflict'];
 return $rows;
});
if(service_channel_owner('activity-items')!==null)throw new RuntimeException('ambiguous owner accepted');
if(service_channel_owner('tours-and-activities')!=='tours')throw new RuntimeException('legacy owner overridden');
echo 'PASS registry service ownership and conflict denial'.PHP_EOL;
$known=service_policy_read('properties');
if($known['owner']!=='properties'||$known['mode']!=='tour_only'||$known['channels']['standalone']||!$known['channels']['tour_component'])throw new RuntimeException('read contract drift');
$unknown=service_policy_read('unregistered');
if($unknown['recognized']||$unknown['owner']!==null||$unknown['mode']!=='disabled'||$unknown['channels']!==[])throw new RuntimeException('unknown read contract drift');
$dynamic=service_policy_read('activities');
if(!$dynamic['recognized']||$dynamic['mode']!=='disabled')throw new RuntimeException('dynamic read contract drift');
echo 'PASS read-only service policy contract'.PHP_EOL;
$valid=service_policy_validate('properties','tour_only');
if(!$valid['valid']||$valid['owner']!=='properties')throw new RuntimeException('valid mode rejected');
if(service_policy_validate('properties','invalid')['reason']!=='invalid_mode')throw new RuntimeException('invalid mode accepted');
if(service_policy_validate('unregistered','tour_only')['reason']!=='unknown_service')throw new RuntimeException('unknown service accepted');
$unchanged=service_policy_plan('properties','tour_only');
if(!$unchanged['valid']||$unchanged['changed']||$unchanged['field']!=='properties_channel_mode')throw new RuntimeException('idempotent plan drift');
$changed=service_policy_plan('properties','disabled');
if(!$changed['changed']||$changed['before']!=='tour_only'||$changed['after']!=='disabled')throw new RuntimeException('plan diff drift');
if(service_channel_mode('properties')!=='tour_only')throw new RuntimeException('planning mutated storage');
echo 'PASS service policy validation and read-only planning'.PHP_EOL;




require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-runtime-behavior.php';
$c='MAD4B_SCP_Presentation_Runtime_Behavior';
$ctx=['complete'=>true,'context_digest'=>'context'];
$component=['component_key'=>'component'];
$layer=['provider'=>'native_service_visibility','mandatory'=>true,'binding'=>['service'=>'transportations','surface'=>'navigation','action'=>'discover']];
$hidden=$c::resolve_visibility_layers($component,$ctx,[$layer]);
if(!$hidden['complete']||$hidden['visibility']!=='hidden'||$hidden['visibility_reason']!=='service')throw new RuntimeException('native disabled service not proven');
$actual=['component_key'=>'component','context_digest'=>'context','complete'=>true,'lifecycle'=>'settled','visible'=>false];
if($c::compare($hidden,$actual)['classification']!=='EXPECTED_HIDDEN')throw new RuntimeException('expected service hiding');
$layer['binding']['service']='tours';
$allowed=$c::resolve_visibility_layers($component,$ctx,[$layer]);
if($allowed['complete']||$allowed['visibility_gate']!=='allow')throw new RuntimeException('allowed service is not positive render proof');
$layer['binding']['service']='unknown';
$unknown=$c::resolve_visibility_layers($component,$ctx,[$layer]);
if($unknown['complete']||$unknown['visibility_gate']!=='unresolved')throw new RuntimeException('unknown service not resolved');
echo "PASS native service behavioral adapter, mandatory gates and allowed-not-render-proof\n";
