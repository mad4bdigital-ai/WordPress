<?php
/** Isolated descriptor observation using the actual source registry. No provider dispatch. */
define('ABSPATH',__DIR__.'/');
$plugins=dirname(__DIR__,3).'/wp-content/plugins';
define('WP_PLUGIN_DIR',$plugins);
define('WPMU_PLUGIN_DIR',dirname($plugins).'/mu-plugins');
function do_action($hook,...$args){$GLOBALS['registration_hooks'][]=$hook;}
function ck($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
require $plugins.'/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-provider-runtime-review.php';
$c=MAD4B_Original313_Provider_Runtime_Review_V1::class;
ck($c::observe()['state']==='PROVIDER_REGISTRY_UNAVAILABLE','missing registry remains unavailable');
require $plugins.'/mad4b-platform/modules/integrations/344-mad4b-original-native-operation-providers.php';
$first=$c::observe();
ck($first['state']==='PROVIDER_DESCRIPTOR_OBSERVED','actual original registry descriptor observed');
ck($first['provider']==='original_305_wpcli','exact operation provider selected');
ck($first['registry_file_sha256']===hash_file('sha256',$plugins.'/mad4b-platform/modules/integrations/344-mad4b-original-native-operation-providers.php'),'actual source digest matches');
ck($first['registry_file_sha256']===$first['callback_file_sha256'],'callback resolves to original registry file');
ck(!$first['provider_callback_invoked']&&!$first['provider_readiness_verified']&&!$first['authorizing']&&!$first['execution_performed']&&!$first['loaded_opcode_bound'],'metadata never implies admission');
ck($first===$c::observe(),'repeat observation stable');
ck($GLOBALS['registration_hooks']===['mad4b_original_native_operation_providers_register'],'original registration lifecycle reused once');
