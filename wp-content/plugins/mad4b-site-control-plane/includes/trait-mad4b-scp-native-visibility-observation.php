<?php
/** Native nested panel and visibility observation for the existing adapter. */
defined('ABSPATH') || exit;

trait MAD4B_SCP_Native_Visibility_Observation {
    /** Verify ancestry through native child objects, never matching IDs alone.
     * A listing can instantiate the same template/element ID repeatedly.
     * The supplied path is root-to-target and belongs to this request. */
    /**
     * Read exact, authored panel predicates through Elementor and JetEngine.
     * No query is executed merely to fill an unknown observation. In particular
     * an unobserved query or missing operand cannot be interpreted as empty.
     */
    public static function nested_tabs_projection(array $node,array $context,array $instances,array $query_bindings=[]): array {
        $unknown=['state'=>'unresolved','node'=>$node];
        if(!self::actual_context($context)||($node['widgetType']??null)!=='nested-tabs'||
            !is_array($node['elements']??null)||!$node['elements'])return $unknown;
        $manager_class='Jet_Engine\Query_Builder\Manager';
        $gates=[];
        try {
            foreach($node['elements'] as $panel){
                $id=$panel['id']??null;$instance=is_string($id)?($instances[$id]??null):null;
                if(!is_string($id)||$id===''||isset($gates[$id])||!is_object($instance)||
                    !is_callable([$instance,'get_id'])||$instance->get_id()!==$id||
                    !is_callable([$instance,'get_settings'])||!is_callable([$instance,'get_settings_for_display']))return $unknown;
                $raw=$panel['settings']??null;$saved=$instance->get_settings();
                $display=$instance->get_settings_for_display();
                if(!is_array($raw)||!is_array($saved)||!is_array($display)||
                    !filter_var($raw['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN)||
                    !filter_var($saved['jedv_enabled']??false,FILTER_VALIDATE_BOOLEAN))return $unknown;
                // Only exact explicit panel conditions participate, not inferred
                // conditions from a parent, title, or another render instance.
                $rules=$raw['jedv_conditions']??null;$resolved=$display['jedv_conditions']??null;
                if(!is_array($rules)||!array_is_list($rules)||!$rules||
                    !is_array($resolved)||count($rules)!==count($resolved)||
                    ($saved['jedv_conditions']??null)!==$rules)return $unknown;
                foreach($rules as $i=>$rule){
                    $r=$resolved[$i]??null;$type=$rule['jedv_condition']??null;
                    if(!is_array($rule)||!is_array($r)||!is_string($type)||
                        ($r['jedv_condition']??null)!==$type)return $unknown;
                    if(in_array($type,['query-has-items','query-has-not-items'],true)){
                        $qid=filter_var($rule['query_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                        if($qid===false||isset($rule['__dynamic__']['query_id'])||
                            (string)($r['query_id']??'')!==(string)$qid||!class_exists($manager_class,false))return $unknown;
                        $query=$manager_class::instance()->get_query_by_id($qid);
                        if(!is_object($query))return $unknown;
                        // A single explicit query predicate can use an exact
                        // execution supplied by the owning render path.
                        if(count($rules)!==1)return $unknown;
                        $mode=$raw['jedv_type']??'show';
                        if(!in_array($mode,['show','hide'],true)||($saved['jedv_type']??'show')!==$mode||
                            isset($raw['__dynamic__']['jedv_type']))return $unknown;
                        $gate=self::observed_query_panel_gate($instance,$query,$qid,$type,$mode,$context,$query_bindings[$id]??null);
                        if($gate===null)return $unknown;
                        $gates[$id]=$gate;
                        continue 2;
                    }
                    // Native option existence can be evaluated on the real
                    // Elementor instance. Other condition families are not yet
                    // admitted to automatic structural projection.
                    if(!in_array($type,['exists','not-exists'],true)||
                        !array_key_exists('jedv_field',$r)||
                        (!isset($rule['__dynamic__']['jedv_field'])&&empty($rule['jedv_field'])))return $unknown;
                    if(isset($rule['__dynamic__']['jedv_field'])&&
                        !self::registered_option_predicate($rule['__dynamic__']['jedv_field']))return $unknown;
                }
                $component=['component_key'=>$id,'binding'=>['element_instance'=>$instance,'evaluate_native'=>true]];
                $decision=self::dynamic_visibility($component,$context);
                if(($decision['gate_complete']??false)!==true||!in_array($decision['visibility_gate']??null,['allow','deny'],true))return $unknown;
                $gates[$id]=$decision['visibility_gate'];
            }
            if(count($instances)!==count($gates))return $unknown;
            return MAD4B_SCP_Presentation_Runtime_Behavior::project_nested_tabs($node,$gates);
        }catch(Throwable $e){return $unknown;}
    }



    /** An owner-bound, completed native query execution is necessary; no
     * additional query is dispatched and no global result cache is consulted. */
    private static function observed_query_panel_gate(object $panel,object $query,int $id,string $condition,string $mode,array $context,$binding): ?string {
        $module='Jet_Engine\Modules\Dynamic_Visibility\Module';
        $checker='Jet_Engine\Modules\Dynamic_Visibility\Condition_Checker';
        if(!is_array($binding)||($binding['panel_instance']??null)!==$panel||
            ($binding['runtime_instance']??null)!==$query||($binding['query_id']??null)!==$id||
            !is_string($context['context_digest']??null)||$context['context_digest']===''||
            ($binding['context_digest']??null)!==$context['context_digest']||
            !is_int($binding['execution_sequence']??null)||!class_exists($module,false)||!class_exists($checker,false))return null;
        $registry=$module::instance()->conditions??null;
        if(!$registry||!is_callable([$registry,'get_condition'])||!$registry->get_condition($condition)||
            (new $checker)->prevent_check())return null;
        $decision=self::query_data(['component_key'=>$panel->get_id(),'binding'=>$binding],$context);
        $state=$decision['data_state']??null;$count=$decision['count']??null;
        if(($decision['data_complete']??false)!==true||!is_int($count)||$count<0||
            !in_array($state,['AVAILABLE','EMPTY'],true)||($state==='EMPTY')!==($count===0))return null;
        // Matches native Has_Items / Has_Not_Items for a single predicate.
        $allowed=$count>0;
        if($condition==='query-has-not-items')$allowed=!$allowed;
        if($mode==='hide')$allowed=!$allowed;
        return $allowed?'allow':'deny';
    }

    /** An unregistered dynamic option is not a known empty value. */
    private static function registered_option_predicate($raw): bool {
        if(!is_string($raw)||!function_exists('shortcode_parse_atts')||!function_exists('jet_engine')||
            !preg_match('/^\[elementor-tag\s+([^\]]+)\]$/D',$raw,$m))return false;
        $attrs=shortcode_parse_atts($m[1]);
        if(!is_array($attrs)||($attrs['name']??null)!=='jet-options-page'||!is_string($attrs['settings']??null))return false;
        $tag_class='Elementor\Plugin';
        if(!class_exists($tag_class,false))return false;
        $manager=$tag_class::$instance->dynamic_tags??null;
        if(!$manager||!is_callable([$manager,'get_tags'])||!isset($manager->get_tags()['jet-options-page']))return false;
        $settings=json_decode(rawurldecode($attrs['settings']),true);
        $field=is_array($settings)?($settings['option_field']??null):null;
        if(!is_string($field)||substr_count($field,'::')!==1)return false;
        [$slug,$key]=explode('::',$field,2);
        if($slug===''||$key==='')return false;
        $pages=jet_engine()->options_pages->registered_pages??null;
        $page=is_array($pages)?($pages[$slug]??null):null;
        return is_object($page)&&is_callable([$page,'get_field_type_by_name'])&&
            $page->get_field_type_by_name($key)==='text';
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
