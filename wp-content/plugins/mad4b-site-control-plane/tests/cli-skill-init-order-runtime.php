<?php
/** Isolated CLI boot lifecycle: no WordPress DB, provider or execution calls. */
define('ABSPATH',__DIR__);
define('WP_CLI',true);
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function is_admin(){return false;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_unslash($v){return $v;}
function get_option($key,$default=false){return $key==='schema_version'?9:['fixture'];}
function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][$hook][]=$callback;}
function add_filter(...$args){}
function remove_action(...$args){}
function wp_register_ability(...$args){}
function check_order($yes,$why){if(!$yes){fwrite(STDERR,'FAIL '.$why.PHP_EOL);exit(1);}echo 'PASS '.$why.PHP_EOL;}
class BootStub {public static function __callStatic($name,$args){}}
class MAD4B_SCP_Schema {
    const OPTION='schema_version',VERSION=9;
    public static function is_ready(){return true;}
    public static function critical_ready(){return true;}
}
class MAD4B_SCP_Audit {const LEGACY_OPTION='legacy_audit'; public static function ensure_head_initialized(){return true;}}
class MAD4B_SCP_Adapter_Registry {
    public static function instance(){return new self();}
    public function register_defaults(){$GLOBALS['sequence'][]='adapter_defaults';}
}
class MAD4B_SCP_Skill_Seeder {public static function bootstrap(){$GLOBALS['sequence'][]='seed';}}
class MAD4B_SCP_Skill_Provider_Discovery {public static function bootstrap(){$GLOBALS['sequence'][]='provider_discovery';}}
foreach([
 'Admin_UI','Context_Admin_UI','Connection_Admin_UI','ChatGPT_Connection_Admin_UI',
 'Local_OAuth_Browser_Canary','Adapter_Coverage_Admin_UI','Runtime_Components_Admin_UI','Skills_Admin_UI',
 'REST_Compatibility','Staging_OAuth_Autoconfig','Skill_Autoconfig','Staging_Write_Authority',
 'MCP_Provider_Isolation','Local_OAuth_Key_Path_Policy','Local_OAuth_Init_Lock','Local_OAuth_Loopback_Guard',
 'Local_OAuth_Server','MCP_Client_Compatibility','MCP_Transport_Admission','Skill_Resource_Writer',
 'Connection_Ability','Functional_Gap_Runtime_Diagnostic','Code_Snippets_Runtime_Diagnostic',
 'Governed_Ability_Overrides','Staging_Write_Candidate_Binding','Staging_Write_Planning_Guard',
 'Write_Runtime_Certification','Governance_Abilities','Skill_Abilities','Skills_Adapter',
 'Skill_Runtime_Certification','MCP_Registration_Bridge'
] as $suffix)class_alias('BootStub','MAD4B_SCP_'.$suffix);
$mode=$argv[1]??'normal';
$GLOBALS['argv']=$mode==='plugin_update'?['wp','plugin','update','fixture']:['wp','eval','fixture'];
$GLOBALS['sequence']=[];$GLOBALS['hooks']=[];
require dirname(__DIR__).'/includes/class-mad4b-scp-plugin.php';
MAD4B_SCP_Plugin::boot();
check_order($GLOBALS['sequence']===[],'no Skill provider census during early init');
$callbacks=$GLOBALS['hooks']['wp_loaded']??[];
if($mode==='plugin_update'){
    check_order(count($callbacks)===0,'plugin update lifecycle does not schedule Skill reconciliation');
    exit(0);
}
check_order(count($callbacks)===1,'one late CLI reconciliation hook');
$GLOBALS['sequence'][]='native_provider_init_complete';
foreach($callbacks as $callback)call_user_func($callback);
check_order($GLOBALS['sequence']===['native_provider_init_complete','adapter_defaults','seed','provider_discovery'],'native provider initialization precedes existing Skill reconciliation order');
