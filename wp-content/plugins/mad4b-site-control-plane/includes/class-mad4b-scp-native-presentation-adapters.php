<?php
/** Read-only projections from native provider contracts, not substitute query engines. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Native_Presentation_Adapters {
    private static ?WeakMap $query_results=null;
    private static bool $observing=false;

    public static function register(): void {
        add_filter('mad4b_presentation_runtime_behavior_adapters',[self::class,'adapters']);
        add_action('wp',static function(){
            // Native owners can request passive observations in a dedicated audit.
            if(apply_filters('mad4b_presentation_observe_native_queries',false)===true)self::observe_queries();
        },100);
    }

    public static function adapters(array $adapters): array {
        return $adapters+[
            'wordpress_native_data'=>[self::class,'wordpress_data'],
            'jetengine_query_data'=>[self::class,'query_data'],
            'jetengine_relation_data'=>[self::class,'relation_data'],
            'jetengine_dynamic_visibility'=>[self::class,'dynamic_visibility'],
        ];
    }

    private static function base(array $component,array $context,string $source): array {
        return ['component_key'=>$component['component_key']??null,'context_digest'=>$context['context_digest']??null,
            'source'=>$source,'complete'=>false];
    }
    private static function state(array $base,string $state,?int $count=null): array {
        return $base+['data_state'=>$state,'data_complete'=>!in_array($state,['UNRESOLVED','PENDING'],true),'count'=>$count];
    }
    private static function positive_id($value): bool {
        return is_int($value)&&$value>0;
    }
    private static function actual_context(array $context): bool {
        return ($context['complete']??false)===true&&function_exists('did_action')&&did_action('wp')>0&&
            function_exists('is_admin')&&!is_admin()&&(!function_exists('is_preview')||!is_preview())&&
            (!function_exists('is_user_logged_in')||!is_user_logged_in());
    }

    public static function wordpress_data(array $component,array $context): array {
        $base=self::base($component,$context,'wordpress_native');
        $binding=$component['binding']??null;
        if(!is_array($binding))return self::state($base,'UNRESOLVED');
        try {
            $type=$binding['type']??null;$id=$binding['object_id']??null;$key=$binding['key']??null;
            if($type==='metadata'&&self::positive_id($id)&&is_string($key)&&$key!==''){
                $data=MAD4B_SCP_Presentation_Runtime_Behavior::native_meta_state((string)($binding['object_type']??''),$id,$key);
                return self::state($base,$data['state'])+['value_type'=>$data['value_type']??null];
            }
            if($type==='option'&&is_string($key)&&$key!==''){
                $sentinel=new stdClass;$value=get_option($key,$sentinel);
                $data=MAD4B_SCP_Presentation_Runtime_Behavior::data_state($value!==$sentinel,$value===$sentinel?null:$value);
                return self::state($base,$data['state'])+['value_type'=>$data['value_type']];
            }
            if($type==='attachment'&&self::positive_id($id)){
                $post=get_post($id);
                if(!$post||($post->post_type??null)!=='attachment')return self::state($base,'REFERENCE_BROKEN');
                // Native record exists; media delivery is an independent browser observation.
                return self::state($base,'AVAILABLE')+['media_delivery_verified'=>false];
            }
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
        return self::state($base,'UNRESOLVED');
    }

    /** Capture only a query already executed by JetEngine, with no extra SQL. */
    public static function observe_queries(): void {
        if(self::$observing)return;
        self::$observing=true;
        self::$query_results=new WeakMap;
        add_action('jet-engine/query-builder/query/before-get-items',[self::class,'query_started'],PHP_INT_MAX,2);
        add_filter('jet-engine/query-builder/query/items',[self::class,'query_finished'],PHP_INT_MAX,2);
    }
    public static function query_started($query,$cached=false): void {
        if(is_object($query)&&self::$query_results!==null){
            $sequence=(self::$query_results[$query]['sequence']??0)+1;
            self::$query_results[$query]=['state'=>'PENDING','count'=>null,'cached'=>$cached===true,'sequence'=>$sequence];
        }
    }
    public static function query_finished($items,$query) {
        if(is_object($query)&&self::$query_results!==null){
            $previous=self::$query_results[$query]??[];
            // Never turn an observation of an arbitrary query into a known execution.
            if(($previous['state']??null)==='PENDING'){
                $state=function_exists('is_wp_error')&&is_wp_error($items)?'QUERY_ERROR':
                    (is_array($items)?($items?'AVAILABLE':'EMPTY'):'UNRESOLVED');
                self::$query_results[$query]=['state'=>$state,'count'=>is_array($items)?count($items):null,'cached'=>$previous['cached'],'sequence'=>$previous['sequence']];
            }
        }
        return $items; // never alter the provider's result
    }

    /** Callers capture this token at the exact native execution they consume.
     * A later execution of the same query object cannot verify an earlier one. */
    public static function query_execution_sequence(object $query): ?int {
        return self::$query_results!==null?(self::$query_results[$query]['sequence']??null):null;
    }

    public static function query_data(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_query_items');
        $binding=$component['binding']??null;
        $id=is_array($binding)?($binding['query_id']??null):null;
        $manager_class='Jet_Engine\\Query_Builder\\Manager';
        if(!self::positive_id($id)||!class_exists($manager_class,false)||!self::actual_context($context))
            return self::state($base,'UNRESOLVED');
        try {
            $manager=$manager_class::instance();
            if(!did_action('jet-engine/query-builder/after-queries-setup')||!is_callable([$manager,'get_query_by_id']))
                return self::state($base,'UNRESOLVED');
            $registered=$manager->get_query_by_id($id);
            if(!$registered)return self::state($base,'REFERENCE_BROKEN');
            $query=$binding['runtime_instance']??null;
            if(!is_object($query)||($query!==$registered&&(int)($query->id??0)!==$id)||self::$query_results===null||
                !isset(self::$query_results[$query]))return self::state($base,'UNRESOLVED');
            $observed=self::$query_results[$query];
            if(($binding['execution_sequence']??null)!==$observed['sequence'])return self::state($base,'UNRESOLVED');
            return self::state($base,$observed['state'],$observed['count'])+['cached'=>$observed['cached'],'execution_sequence'=>$observed['sequence']];
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
    }

    public static function relation_data(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_relations');
        $binding=$component['binding']??null;
        if(!is_array($binding)||!self::actual_context($context)||!function_exists('jet_engine'))
            return self::state($base,'UNRESOLVED');
        $id=$binding['relation_id']??null;$object=$binding['object_id']??null;$direction=$binding['direction']??null;
        if(!self::positive_id($id)||!self::positive_id($object)||!in_array($direction,['parents','children'],true))
            return self::state($base,'UNRESOLVED');
        try {
            $manager=jet_engine()->relations??null;
            if(!$manager||!is_callable([$manager,'get_active_relations']))return self::state($base,'UNRESOLVED');
            $relation=$manager->get_active_relations($id);
            if(!$relation){
                // An inactive definition is not the same as a missing definition.
                $data=$manager->data??null;
                if(!$data||!is_callable([$data,'get_raw']))return self::state($base,'UNRESOLVED');
                $definitions=$data->get_raw();
                if(!is_array($definitions))return self::state($base,'UNRESOLVED');
                foreach($definitions as $definition){
                    if(!is_array($definition)||!isset($definition['id']))return self::state($base,'UNRESOLVED');
                    if((string)$definition['id']===(string)$id)return self::state($base,'UNRESOLVED');
                }
                return self::state($base,'RELATION_MISSING');
            }
            $method=$direction==='parents'?'get_parents':'get_children';
            if(!is_callable([$relation,$method]))return self::state($base,'UNRESOLVED');
            $ids=$relation->$method($object,'ids');
            global $wpdb;
            if(!empty($wpdb->last_error)||!is_array($ids))return self::state($base,'UNRESOLVED');
            foreach($ids as $related)if((!is_int($related)&&!is_string($related))||
                !preg_match('/^[1-9][0-9]*$/D',(string)$related))return self::state($base,'UNRESOLVED');
            return self::state($base,$ids?'AVAILABLE':'RELATION_EMPTY',count($ids));
        }catch(Throwable $e){return self::state($base,'UNRESOLVED');}
    }

    /** Explicit audit of the native checker, using the real element and its
     * native display settings. Never reconstruct the provider's boolean logic. */
    public static function dynamic_visibility(array $component,array $context): array {
        $base=self::base($component,$context,'jetengine_native_condition_checker')+['gate_complete'=>false];
        $binding=$component['binding']??null;
        $module_class='Jet_Engine\\Modules\\Dynamic_Visibility\\Module';
        $checker_class='Jet_Engine\\Modules\\Dynamic_Visibility\\Condition_Checker';
        if(!self::actual_context($context)||!is_array($binding)||($binding['evaluate_native']??null)!==true||
            !class_exists($module_class,false)||!class_exists($checker_class,false))return $base;
        $element=$binding['element_instance']??null;
        if(!is_object($element)||!is_callable([$element,'get_settings'])||!is_callable([$element,'get_settings_for_display']))return $base;
        try {
            $settings=$element->get_settings();$display=$element->get_settings_for_display();
            if(!is_array($settings)||!is_array($display))return $base;
            $enabled=filter_var($settings['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN);
            $checker=new $checker_class;
            if($checker->prevent_check())return $base;
            if($enabled){
                $rules=$display['jedv_conditions']??null;
                $registry=$module_class::instance()->conditions??null;
                if(!is_array($rules)||!$rules||!$registry||!is_callable([$registry,'get_condition']))return $base;
                foreach($rules as $rule)
                    if(!is_array($rule)||!is_string($rule['jedv_condition']??null)||!$registry->get_condition($rule['jedv_condition']))return $base;
            }
            $visible=$checker->check_cond($settings,$display);
            if(!is_bool($visible))return $base;
            return array_replace($base,['gate_complete'=>true,'visibility_gate'=>$visible?'allow':'deny',
                'visibility_reason'=>$visible?null:'dynamic_visibility']);
        }catch(Throwable $e){return $base;}
    }
}
