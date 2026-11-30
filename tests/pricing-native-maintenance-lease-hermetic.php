<?php
/** Synthetic state only: use the original maintenance lease and vendor factory.
 * No WordPress bootstrap, network, live options or permissions mutation.
 */
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/','',(string)$v));}
function absint($v){return abs((int)$v);}
function wp_generate_uuid4(){static $i=0;return sprintf('11111111-1111-4111-8111-%012d',++$i);}
function add_option($key,$value,$unused='',$autoload=null){
 if(array_key_exists($key,$GLOBALS['options']))return false;
 $GLOBALS['options'][$key]=$value;return true;
}
function delete_option($key){unset($GLOBALS['options'][$key]);return true;}
class WP_Error {
 public function __construct(private $code,$message='',$data=null){}
 public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
$argv[2]='old';
require __DIR__.'/pricing-native-factory-rebuild-hermetic.php';
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/';
require $root.'class-mad4b-scp-runtime-maintenance-lease.php';
require $root.'class-mad4b-scp-global-runtime-lifecycle.php';
$l=MAD4B_SCP_Runtime_Maintenance_Lease::class;
$owner='fixture_namespace_migration';
$clear=$l::preflight($owner);
ck($clear['classification']==='CLEAR'&&$clear['safe_to_acquire']&&!$clear['automatic_mutation_retry_allowed'],'native_clear_is_not_mutation_authority');
$token=$l::acquire($owner);
ck(is_string($token)&&$l::owned($token,$owner),'native_maintenance_owner_acquired');
$busy=$l::preflight('fixture_other_maintenance');
ck($busy['classification']==='ACTIVE_RETRYABLE'&&!$busy['safe_to_acquire'],'parallel_maintenance_preflight_blocked');
ck(is_wp_error($l::acquire('fixture_other_maintenance')),'parallel_maintenance_acquire_blocked');
ck($l::refresh($token,$owner)===true,'original_lease_renewal');
$GLOBALS['writes']=[];
$factory->update_options(['fixture_repeater'=>[['amount'=>'9']]],false,true);
ck($GLOBALS['writes']===[$slug.'_fixture_repeater']&&$factory->get('fixture_repeater')===[['amount'=>'9']],'native_option_update_not_covered_by_maintenance_lease');
ck($l::owned($token,$owner),'ordinary_option_update_does_not_release_maintenance_lease');
$state=MAD4B_SCP_Global_Runtime_Lifecycle::evaluate([
 ['id'=>'maintenance_preflight','kind'=>'read'],
 ['id'=>'writer_quiescence','kind'=>'verify','depends_on'=>['maintenance_preflight'],'requires_source_owner'=>true],
 ['id'=>'atomic_migration','kind'=>'write','depends_on'=>['writer_quiescence']],
 ['id'=>'native_readback','kind'=>'verify','depends_on'=>['atomic_migration']],
 ['id'=>'resume','kind'=>'release','depends_on'=>['native_readback']]
]);
ck($state['steps'][2]['state']==='WAITING_DEPENDENCY'&&!$state['native_write_authority_granted'],'lifecycle_does_not_equate_lease_with_quiescence');
$l::release($token,$owner);
ck($l::preflight($owner)['classification']==='CLEAR','native_release_readback');
ck($GLOBALS['options']['unrelated']==='keep','unrelated_data_preserved');
echo "RESULT=MAINTENANCE_LEASE_SERIALIZES_MAINTENANCE_ONLY\n";
