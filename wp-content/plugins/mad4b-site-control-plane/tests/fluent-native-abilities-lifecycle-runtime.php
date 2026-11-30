<?php
namespace FluentCrm\App\Modules\MCP {
 class MCPInit {
  static $cats=0,$abilities=0;
  function registerCategory(){self::$cats++;}
  function registerAbilities(){self::$abilities++;}
 }
}
namespace FluentBoards\App\Modules\MCP {
 class MCPInit {
  static $cats=0,$abilities=0;
  function registerCategory(){self::$cats++;}
  function registerAbilities(){self::$abilities++;}
 }
}
namespace {
define('ABSPATH',__DIR__);
define('FLUENTCRM_PLUGIN_VERSION','3.3.1');
define('FLUENT_BOARDS_PLUGIN_VERSION','2.3.0');
$GLOBALS['crm']='yes';$GLOBALS['boards']='yes';$GLOBALS['hook']='';
function fluentcrm_get_option($key,$default){return $GLOBALS['crm'];}
function fluent_boards_get_option($key,$default){return $GLOBALS['boards'];}
function add_action($hook,$fn,$pri=10){
 if(!isset($GLOBALS['wp_filter'][$hook]))$GLOBALS['wp_filter'][$hook]=(object)['callbacks'=>[]];
 $GLOBALS['wp_filter'][$hook]->callbacks[$pri][]=['function'=>$fn];
}
function doing_action($hook){return $GLOBALS['hook']===$hook;}
function fire($hook){
 $GLOBALS['hook']=$hook;$callbacks=$GLOBALS['wp_filter'][$hook]->callbacks;ksort($callbacks);
 foreach($callbacks as $list)foreach($list as $row)call_user_func($row['function']);
 $GLOBALS['hook']='';
}
function ck($yes,$why){if(!$yes)throw new \RuntimeException($why);echo "PASS $why\n";}
$c=\FluentCrm\App\Modules\MCP\MCPInit::class;$b=\FluentBoards\App\Modules\MCP\MCPInit::class;
require dirname(__DIR__).'/bootstrap/mad4b-fluent-native-abilities.php';
MAD4B_SCP_Fluent_Native_Abilities::boot();
ck(count($GLOBALS['wp_filter']['wp_abilities_api_init']->callbacks[9])===1,'one canonical bootstrap');
MAD4B_SCP_Fluent_Native_Abilities::abilities();
ck($c::$abilities===0&&$b::$abilities===0,'no out-of-lifecycle registration');
$native=new $c();
add_action('wp_abilities_api_categories_init',[$native,'registerCategory'],10);
add_action('wp_abilities_api_init',[$native,'registerAbilities'],10);
fire('wp_abilities_api_categories_init');
ck($c::$cats===1&&$b::$cats===1,'original category owner reused; late provider recovered');
$GLOBALS['boards']='no';
fire('wp_abilities_api_init');
ck($c::$abilities===1&&$b::$abilities===0,'disabled provider not registered');
$GLOBALS['boards']='yes';
$GLOBALS['hook']='wp_abilities_api_init';MAD4B_SCP_Fluent_Native_Abilities::abilities();MAD4B_SCP_Fluent_Native_Abilities::abilities();$GLOBALS['hook']='';
ck($c::$abilities===1&&$b::$abilities===1,'exact native method, no repeated registration');
ck(!isset($GLOBALS['wp_filter']['mcp_adapter_init']),'no server or transport registration added');
}
