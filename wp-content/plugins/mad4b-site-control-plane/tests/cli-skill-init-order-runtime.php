<?php
/** Isolated CLI boot lifecycle: no WordPress DB, provider or execution calls. */
define('ABSPATH',__DIR__);
define('WP_CLI',true);
class WP_Error {}
class WP_CLI {
 public static $arguments=[];
 public static function get_runner(){return (object)['arguments'=>self::$arguments];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-wpcli-passive-gate.php';
function is_wp_error($v){return $v instanceof WP_Error;}
function is_admin(){return false;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_unslash($v){return $v;}
function get_option($key,$default=false){return $key==='schema_version'?9:['fixture'];}
$core=$argv[2]??'';
if($core!==''){
    require $core.'/plugin.php';
    foreach(['class-wp-ability','class-wp-ability-category','class-wp-ability-categories-registry','class-wp-abilities-registry'] as $file)
        require $core.'/abilities-api/'.$file.'.php';
    require $core.'/abilities-api.php';
    function __($s){return $s;}
    function esc_html($s){return $s;}
    function _doing_it_wrong($method,$message,$version){throw new RuntimeException($method.': '.$message);}
    function wp_parse_args($args,$defaults=[]){return array_merge($defaults,(array)$args);}
} else {
    function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][$hook][]=$callback;}
    function add_filter(...$args){}
    function remove_action(...$args){}
    function wp_register_ability(...$args){}
}
function check_order($yes,$why){if(!$yes){fwrite(STDERR,'FAIL '.$why.PHP_EOL);exit(1);}echo 'PASS '.$why.PHP_EOL;}
class BootStub {public static function __callStatic($name,$args){}}
class MAD4B_SCP_Schema {
    const OPTION='schema_version',VERSION=9;
    public static function is_ready(){++$GLOBALS['schema_checks'];return true;}
    public static function critical_ready(){return true;}
}
class MAD4B_SCP_Audit {const LEGACY_OPTION='legacy_audit'; public static function ensure_head_initialized(){++$GLOBALS['audit_checks'];return true;}}
class MAD4B_SCP_Adapter_Registry {
    public static function instance(){return new self();}
    public function register_defaults(){$GLOBALS['sequence'][]='adapter_defaults';}
}
class MAD4B_SCP_Skill_Seeder {public static function bootstrap(){$GLOBALS['sequence'][]='seed';}}
class MAD4B_SCP_Skill_Provider_Discovery {
    public static function bootstrap(){
        $GLOBALS['sequence'][]='provider_discovery';
        if(function_exists('wp_has_ability'))$GLOBALS['observed']=wp_has_ability('fixture/read');
    }
}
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
$commands=['plugin_update'=>['plugin','update','fixture'],'read_status'=>['mad4b','status'],'read_schema'=>['mad4b','diagnostics','schema'],'read_write'=>['mad4b','diagnostics','write'],'read_plan'=>['mad4b','readiness','plan'],'write_run'=>['mad4b','readiness','run'],'read_script'=>['mad4b','status'],'native_post_read'=>['post','list'],'native_meta_read'=>['post','meta','get','7','fixture'],'company_read'=>['mad4b','company-local-readback'],'authority_read'=>['mad4b','authority','auto-plan'],'native_post_write'=>['post','update','7']];
WP_CLI::$arguments=$commands[$mode]??['eval','fixture'];
$GLOBALS['argv']=array_merge(['wp'],WP_CLI::$arguments);
$_SERVER['argv']=$GLOBALS['argv'];
if($mode==='read_script')$_SERVER['argv'][]='--require=fixture.php';
$passive=in_array($mode,['read_status','read_schema','read_write','read_plan','native_post_read','native_meta_read','company_read','authority_read'],true);
$GLOBALS['schema_checks']=$GLOBALS['audit_checks']=0;
$GLOBALS['sequence']=[];$GLOBALS['hooks']=[];
require dirname(__DIR__).'/includes/class-mad4b-scp-plugin.php';
if($core!==''){
    $GLOBALS['observed']=null;$GLOBALS['executions']=0;
    add_action('init', [MAD4B_SCP_Plugin::class,'boot'], -1000000);
    add_action('init', static function(){
        $GLOBALS['sequence'][]='native_provider_init_complete';
        add_action('wp_abilities_api_categories_init',static function(){
            wp_register_ability_category('fixture',['label'=>'Fixture','description'=>'Fixture category']);
        });
        add_action('wp_abilities_api_init',static function(){
            wp_register_ability('fixture/read',['label'=>'Fixture','description'=>'Fixture read',
                'category'=>'fixture','permission_callback'=>static function(){return false;},
                'execute_callback'=>static function(){++$GLOBALS['executions'];}]);
        });
        // A disabled provider deliberately does not attach registration callbacks.
    },5);
    do_action('init');
    check_order(did_action('wp_abilities_api_init')===0,'Core registry not prematurely instantiated during init');
    do_action('wp_loaded');
    if($mode==='plugin_update'||$passive){
        check_order($GLOBALS['schema_checks']===0&&$GLOBALS['audit_checks']===0,'read/lifecycle bootstrap skips schema and audit maintenance');
        check_order($GLOBALS['observed']===null,'read/lifecycle bootstrap skips census');
        exit(0);
    }
    check_order($GLOBALS['observed']===true,'Core lazy registry observes enabled native provider');
    check_order(!wp_has_ability('disabled/read'),'disabled provider not registered');
    check_order(did_action('wp_abilities_api_init')===1,'Core registration lifecycle runs exactly once');
    check_order($GLOBALS['executions']===0,'no ability execution');
    exit(0);
}
MAD4B_SCP_Plugin::boot();
check_order($GLOBALS['sequence']===[],'no Skill provider census during early init');
$callbacks=$GLOBALS['hooks']['wp_loaded']??[];
if($mode==='plugin_update'||$passive){
    check_order($GLOBALS['schema_checks']===0&&$GLOBALS['audit_checks']===0,'read/lifecycle bootstrap skips schema and audit maintenance');
    check_order(count($callbacks)===0,'read/lifecycle bootstrap does not schedule Skill reconciliation');
    exit(0);
}
check_order($GLOBALS['schema_checks']===1&&$GLOBALS['audit_checks']===1,'existing CLI execution retains maintenance');
check_order(count($callbacks)===1,'one late CLI reconciliation hook');
$GLOBALS['sequence'][]='native_provider_init_complete';
foreach($callbacks as $callback)call_user_func($callback);
check_order($GLOBALS['sequence']===['native_provider_init_complete','adapter_defaults','seed','provider_discovery'],'native provider initialization precedes existing Skill reconciliation order');
