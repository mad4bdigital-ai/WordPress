<?php
/** Passive Company Manager projection of actual cache provider capabilities. */
defined('ABSPATH') || exit;
final class MAD4B_Company_Cache_Provider_Discovery_V1 {
    const ABILITY='mad4b/company-cache-provider-discover';
    const CONTRACT='mad4b.company-cache-provider-discovery.v1';
    private static $registered=null;
    public static function registration_matches():bool {
        return is_object(self::$registered)&&function_exists('wp_get_ability')&&wp_get_ability(self::ABILITY)===self::$registered;
    }
    public static function boot():void {
        add_action('wp_abilities_api_init',[__CLASS__,'register_abilities'],85);
    }
    public static function permission():bool {
        return class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
            && MAD4B_Company_Portfolio_Manager_V1::staging()
            && is_user_logged_in() && class_exists('MAD4B_SCP_Policy',false)
            && MAD4B_SCP_Policy::can_read()===true && MAD4B_SCP_Policy::can_admin()===true;
    }
    private static function source_available():bool {
        return class_exists('MAD4B_Cache_Lifecycle_V1',false)
            || is_callable(['MAD4B_SCP_Object_Cache_Diagnostics','status'])
            || function_exists('wp_using_ext_object_cache');
    }
    public static function register_abilities():void {
        if(!class_exists('MAD4B_Company_Portfolio_Manager_V1',false)
            || !MAD4B_Company_Portfolio_Manager_V1::staging()
            || !function_exists('wp_register_ability') || !self::source_available()
            || wp_has_ability(self::ABILITY))return;
        self::$registered=wp_register_ability(self::ABILITY,[
            'label'=>'Company Cache Provider Discovery',
            'description'=>'Discover locally loaded native cache providers, supported interfaces, source fingerprints and execution qualification gaps. Company Manager read-only inventory; not a cache mutation or remote dispatch.',
            'category'=>'mad4b-read',
            'permission_callback'=>[__CLASS__,'permission'],
            'execute_callback'=>[__CLASS__,'discover'],
            'input_schema'=>['type'=>'object','additionalProperties'=>false,'properties'=>[
                'family'=>['type'=>'string','maxLength'=>100],
                'provider'=>['type'=>'string','maxLength'=>100],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>200],
                'offset'=>['type'=>'integer','minimum'=>0]]],
            'output_schema'=>['type'=>'object','additionalProperties'=>true],
            'meta'=>['public'=>false,'show_in_rest'=>false,'mcp'=>['public'=>false,'surface'=>'read','type'=>'tool'],
                'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
        ]);
    }
    // Enumerate only actual loaded provider symbols. Method names are evidence,
    // not executable operation declarations or caller-selected callbacks.
    private static function provider($name,$family,$class):?array {
        if(!is_string($class)||!class_exists($class,false))return null;
        $reflection=new ReflectionClass($class);$methods=[];
        foreach($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
            if($method->isConstructor()||$method->isDestructor()||str_starts_with($method->name,'__'))continue;
            $methods[]=$method->name;
        }
        sort($methods,SORT_STRING);
        $file=$reflection->getFileName();
        return ['provider'=>$name,'family'=>$family,'source_class'=>$class,
            'source_sha256'=>is_string($file)&&is_readable($file)?hash_file('sha256',$file):null,
            'observed_interfaces'=>$methods,'execution_ready'=>false,'authorizing'=>false];
    }
    public static function discover($input=[]){
        if(!self::permission())return new WP_Error('mad4b_company_cache_read_denied','Central administrative read permission required',['status'=>403]);
        if(!is_array($input)||array_diff(array_keys($input),['family','provider','limit','offset'])
            ||!is_string($input['family']??'')||strlen($input['family']??'')>100
            ||!is_string($input['provider']??'')||strlen($input['provider']??'')>100
            ||(isset($input['limit'])&&(!is_int($input['limit'])||$input['limit']<1||$input['limit']>200))
            ||(isset($input['offset'])&&(!is_int($input['offset'])||$input['offset']<0)))
            return new WP_Error('mad4b_company_cache_input_invalid','Invalid discovery parameters',['status'=>422]);
        $providers=[];
        $native=[
            ['cache-lifecycle','page-invalidation','MAD4B_Cache_Lifecycle_V1'],
            ['object-cache-diagnostics','object-cache','MAD4B_SCP_Object_Cache_Diagnostics'],
            ['litespeed','object-cache','LiteSpeed\\Object_Cache'],
            ['jetengine-query-cache','query-cache','Jet_Engine\\Query_Builder\\Queries\\Base_Query'],
        ];
        if(isset($GLOBALS['wp_object_cache'])&&is_object($GLOBALS['wp_object_cache']))
            $native[]=['wordpress-object-cache','object-cache',get_class($GLOBALS['wp_object_cache'])];
        foreach($native as $definition){
            $row=self::provider(...$definition);
            if($row!==null)$providers[]=$row;
        }
        // Native PHP driver interfaces are availability evidence, not proof of connection.
        foreach(['Redis','RedisCluster','Memcache','Memcached'] as $driver){
            if(class_exists($driver,false)){
                $row=self::provider(strtolower($driver),'cache-driver',$driver);
                if($row!==null)$providers[]=$row;
            }
        }
        $diagnostics=is_callable(['MAD4B_SCP_Object_Cache_Diagnostics','status'])
            ?MAD4B_SCP_Object_Cache_Diagnostics::status():null;
        $apis=[];
        foreach(['wp_cache_get','wp_cache_set','wp_cache_delete','wp_cache_add','wp_cache_incr','wp_cache_set_last_changed','wp_cache_flush_group'] as $api)
            if(function_exists($api))$apis[]=$api;
        $families=array_values(array_unique(array_column($providers,'family')));sort($families,SORT_STRING);
        $matches=array_values(array_filter($providers,static fn($r)=>
            (($input['family']??'')===''||$r['family']===$input['family'])
            &&(($input['provider']??'')===''||$r['provider']===$input['provider'])));
        $offset=$input['offset']??0;$limit=$input['limit']??50;
        return ['contract'=>self::CONTRACT,'scope'=>'current_site_only','source_families'=>$families,
            'provider_count'=>count($providers),'match_count'=>count($matches),
            'providers'=>array_slice($matches,$offset,$limit),'next_offset'=>$offset+$limit<count($matches)?$offset+$limit:null,
            'wp_cache_api'=>$apis,'passive_diagnostics'=>$diagnostics,
            'outbox_runtime_qualified'=>false,'automatic_delivery_active'=>false,
            'execution_ready'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
