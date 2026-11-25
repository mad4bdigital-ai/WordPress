<?php
/**
 * Original Fluent provider lifecycle compatibility, shared across environments.
 * Only reviewed versions with the known late registration contract. Never
 * enable MCP, alter native permission callbacks, or create a server.
 */
if (!defined('ABSPATH')) exit;
final class MAD4B_SCP_Fluent_Native_Abilities {
    private const PROVIDERS = [
        ['FLUENTCRM_PLUGIN_VERSION',['3.2.6','3.3.1'],'fluentcrm_get_option','FluentCrm\App\Modules\MCP\MCPInit'],
        ['FLUENT_BOARDS_PLUGIN_VERSION',['2.2.2','2.3.0'],'fluent_boards_get_option','FluentBoards\App\Modules\MCP\MCPInit'],
    ];
    private static $bound=false;
    private static $observed=[];
    public static function boot() {
        if(self::$bound)return;
        self::$bound=true;
        add_action('wp_abilities_api_categories_init',[__CLASS__,'categories'],9);
        add_action('wp_abilities_api_init',[__CLASS__,'abilities'],9);
    }
    public static function categories(){self::register('wp_abilities_api_categories_init','registerCategory');}
    public static function abilities(){self::register('wp_abilities_api_init','registerAbilities');}
    private static function original_hook_bound($hook,$class,$method){
        global $wp_filter;
        foreach(($wp_filter[$hook]->callbacks??[]) as $callbacks)
            foreach($callbacks as $entry){
                $callback=$entry['function']??null;
                if(is_array($callback)&&is_object($callback[0]??null)
                    &&get_class($callback[0])===$class&&($callback[1]??null)===$method)return true;
            }
        return false;
    }
    private static function register($hook,$method){
        // Never replay a registry lifecycle after WordPress has closed it.
        if(!doing_action($hook))return;
        foreach(self::PROVIDERS as [$version,$reviewed,$option,$class]){
            $key=$class.':'.$method;
            if(isset(self::$observed[$key]))continue;
            if(!defined($version)||!in_array(constant($version),$reviewed,true)
                ||!function_exists($option)||$option('mcp_enabled','yes')!=='yes'
                ||!class_exists($class)||!method_exists($class,$method))continue;
            self::$observed[$key]=true;
            // A native vendor callback already on this lifecycle owns it.
            // Otherwise run precisely its original registration method now.
            if(self::original_hook_bound($hook,$class,$method))continue;
            $native=new $class();
            if(is_callable([$native,$method]))$native->$method();
        }
    }
}
MAD4B_SCP_Fluent_Native_Abilities::boot();
