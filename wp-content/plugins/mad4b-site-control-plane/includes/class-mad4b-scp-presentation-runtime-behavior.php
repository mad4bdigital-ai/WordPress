<?php
/** Context-bound behavioral decisions. Native providers own condition/policy semantics. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Presentation_Runtime_Behavior {
    public const CONTRACT='mad4b.presentation-runtime-behavior.v1';

    /** Native existence is separate from a typed value and provider-defined emptiness. */
    public static function data_state(bool $exists,$value,?bool $valid=null,?bool $empty=null): array {
        $kind=function_exists('get_debug_type')?get_debug_type($value):(is_object($value)?get_class($value):gettype($value));
        $state=!$exists?'MISSING':($valid===false?'INVALID':
            ($empty===true?'EMPTY':($empty===false?'AVAILABLE':
                ($value===null?'UNRESOLVED':(($value===''||$value===[])?'EMPTY':'AVAILABLE')))));
        return ['state'=>$state,'value_type'=>$exists?$kind:'absent'];
    }

    /** Read native metadata only with an explicit selector; never infer a binding. */
    public static function native_meta_state(string $type,int $id,string $key,?bool $valid=null,?bool $empty=null): array {
        if(!in_array($type,['post','term','user'],true)||$id<=0||$key===''||
            !function_exists('metadata_exists')||!function_exists('get_metadata'))
            return ['state'=>'UNRESOLVED','source'=>'wordpress_metadata'];
        try {
            $exists=metadata_exists($type,$id,$key);
            if(!$exists)return self::data_state(false,null)+['source'=>'wordpress_metadata'];
            return self::data_state(true,get_metadata($type,$id,$key,true),$valid,$empty)+['source'=>'wordpress_metadata'];
        }catch(Throwable $e){return ['state'=>'UNRESOLVED','source'=>'wordpress_metadata'];}
    }

    /**
     * Resolve the current WordPress request only; never simulate a front-end
     * query from a REST or administrative request. No raw query/user data escapes.
     */
    public static function current_context(array $viewport,string $instance,string $phase): array {
        $width=$viewport['width']??null;$height=$viewport['height']??null;
        if(!is_int($width)||!is_int($height)||$width<=0||$height<=0||$instance===''||
            !in_array($phase,['initial','pending','settled','interaction'],true)||
            !function_exists('is_admin')||is_admin()||
            !function_exists('did_action')||!did_action('wp'))
            return ['complete'=>false,'reason'=>'native_request_context_unavailable'];
        try {
            $locale=get_locale();
            $wpml=has_filter('wpml_current_language')!==false||has_filter('wpml_default_language')!==false;
            $current=$wpml?apply_filters('wpml_current_language',null):str_replace('_','-',$locale);
            $default=$wpml?apply_filters('wpml_default_language',null):str_replace('_','-',get_option('WPLANG')?:$locale);
            if(!is_string($current)||$current===''||!is_string($default)||$default==='')
                return ['complete'=>false,'reason'=>'native_language_context_unavailable'];
            $object=get_queried_object();
            $kind=$object instanceof WP_Post?'post':($object instanceof WP_Term?'term':($object instanceof WP_Post_Type?'post_type':($object instanceof WP_User?'user':'none')));
            $object_id=$kind==='post'?(int)$object->ID:($kind==='term'?(int)$object->term_id:0);
            $object_type=$kind==='post'?$object->post_type:($kind==='term'?$object->taxonomy:($kind==='post_type'?$object->name:null));
            $breakpoints=[];$breakpoints_complete=false;
            $elementor='Elementor\Plugin';
            if(class_exists($elementor,false)){
                $manager=$elementor::$instance->breakpoints??null;
                if($manager&&is_callable([$manager,'get_active_breakpoints'])){
                    $breakpoints_complete=true;
                    foreach($manager->get_active_breakpoints() as $name=>$point){
                        if(!is_string($name)||!is_callable([$point,'get_value'])||!is_callable([$point,'get_direction'])){
                            $breakpoints_complete=false;continue;
                        }
                        $breakpoints[$name]=['value'=>$point->get_value(),'direction'=>$point->get_direction()];
                    }
                    ksort($breakpoints,SORT_STRING);
                }
            }
            $context=['site_id'=>get_current_blog_id(),'language'=>$current,'default_language'=>$default,'locale'=>$locale,
                'object_kind'=>$kind,'object_id'=>$object_id,'object_type'=>$object_type,
                'archive'=>is_archive(),'singular'=>is_singular(),'logged_in'=>is_user_logged_in(),
                'currency'=>function_exists('get_woocommerce_currency')?get_woocommerce_currency():null,
                'viewport'=>['width'=>$width,'height'=>$height],'breakpoints'=>$breakpoints,'breakpoints_complete'=>$breakpoints_complete,
                'instance'=>$instance,'phase'=>$phase];
            // Personalized and author archive contexts require an adapter-owned identity;
            // a public observation must not certify a different user's state.
            $context['complete']=!$context['logged_in']&&$kind!=='user';
            $context['context_digest']=hash('sha256',wp_json_encode($context));
            return $context;
        }catch(Throwable $e){return ['complete'=>false,'reason'=>'native_request_context_failed'];}
    }


    /**
     * Server-only context for structural projection. A server request cannot
     * establish the browser viewport; do not invent dimensions or device.
     * The sequence distinguishes repeated template calls in the same request.
     */
    public static function current_server_context(int $document_id): array {
        static $sequence=0;
        $unknown=['complete'=>false,'reason'=>'server_render_context_unavailable'];
        if($document_id<1||!function_exists('did_action')||!did_action('wp')||
            !function_exists('is_admin')||is_admin()||is_user_logged_in()||is_preview())return $unknown;
        try {
            $locale=get_locale();
            $wpml=has_filter('wpml_current_language')!==false||has_filter('wpml_default_language')!==false;
            $language=$wpml?apply_filters('wpml_current_language',null):str_replace('_','-',$locale);
            $default=$wpml?apply_filters('wpml_default_language',null):str_replace('_','-',get_option('WPLANG')?:$locale);
            if(!is_string($language)||$language===''||!is_string($default)||$default==='')return $unknown;
            $object=get_queried_object();
            $kind=$object instanceof WP_Post?'post':($object instanceof WP_Term?'term':($object instanceof WP_Post_Type?'post_type':($object===null?'none':'unsupported')));
            if($kind==='unsupported')return $unknown;
            $context=['site_id'=>get_current_blog_id(),'document_id'=>$document_id,'language'=>$language,'default_language'=>$default,
                'locale'=>$locale,'object_kind'=>$kind,'object_id'=>$kind==='post'?(int)$object->ID:($kind==='term'?(int)$object->term_id:0),
                'object_type'=>$kind==='post'?$object->post_type:($kind==='term'?$object->taxonomy:($kind==='post_type'?$object->name:null)),
                'archive'=>is_archive(),'singular'=>is_singular(),'logged_in'=>false,
                'currency'=>function_exists('get_woocommerce_currency')?get_woocommerce_currency():null,
                'viewport'=>null,'breakpoints_complete'=>false,'phase'=>'initial','instance'=>'server:'.$document_id.':'.(++$sequence),
                'scope'=>'server_render_only','complete'=>true];
            $encoded=wp_json_encode($context);
            if(!is_string($encoded))return $unknown;
            $context['context_digest']=hash('sha256',$encoded);
            return $context;
        }catch(Throwable $e){return $unknown;}
    }

    /** Provider callbacks return normalized, native-source decisions, never raw settings. */
    public static function resolve(array $component,array $context): array {
        $provider=$component['provider']??null;
        if(($context['complete']??true)!==true)return ['complete'=>false,'reason'=>'provider_context_incomplete'];
        try {
            $adapters=function_exists('apply_filters')?apply_filters('mad4b_presentation_runtime_behavior_adapters',[],$context):[];
            if(!is_string($provider)||!is_array($adapters)||!is_callable($adapters[$provider]??null))
                return ['complete'=>false,'reason'=>'provider_adapter_unavailable'];
            $decision=call_user_func($adapters[$provider],$component,$context);
            if(!is_array($decision)||($decision['component_key']??null)!==($component['component_key']??null)||
                ($decision['context_digest']??null)!==($context['context_digest']??null))
                return ['complete'=>false,'reason'=>'provider_decision_invalid'];
            return $decision;
        }catch(Throwable $e){return ['complete'=>false,'reason'=>'provider_decision_failed'];}
    }

    /**
     * A native provider may prove one mandatory visibility gate without proving
     * that the entire component renders. Never turn an allowed gate into a
     * positive render expectation. Callers supply authored, mandatory layers.
     */
    public static function resolve_visibility_layers(array $component,array $context,array $layers): array {
        $base=['component_key'=>$component['component_key']??null,'context_digest'=>$context['context_digest']??null];
        if(($context['complete']??false)!==true||!$layers)return $base+['complete'=>false,'reason'=>'visibility_context_incomplete'];
        $evidence=[];$hidden=null;$unknown=false;
        foreach($layers as $layer){
            if(!is_array($layer)||($layer['mandatory']??null)!==true||!is_string($layer['provider']??null)){
                $unknown=true;continue;
            }
            $decision=self::resolve(array_merge($component,$layer,['component_key'=>$base['component_key']]),$context);
            $gate=$decision['visibility_gate']??null;$source=$decision['source']??null;
            if(($decision['gate_complete']??null)!==true||!in_array($gate,['allow','deny'],true)||!is_string($source)||$source===''){
                $unknown=true;continue;
            }
            $evidence[]=['provider'=>$layer['provider'],'source'=>$source,'gate'=>$gate,'reason'=>$decision['visibility_reason']??null,'lineage_depth'=>is_int($layer['lineage_depth']??null)?$layer['lineage_depth']:null];
            if($gate==='deny'&&is_string($decision['visibility_reason']??null)&&$decision['visibility_reason']!=='')
                $hidden=$decision['visibility_reason'];
            elseif($gate==='deny')$unknown=true;
        }
        if($hidden!==null)return $base+['complete'=>true,'visibility'=>'hidden','visibility_reason'=>$hidden,
            'data_state'=>'NOT_APPLICABLE','evidence'=>$evidence];
        return $base+['complete'=>false,'visibility_gate'=>$unknown?'unresolved':'allow',
            'reason'=>$unknown?'visibility_layer_unresolved':'allowed_not_render_proof','evidence'=>$evidence];
    }

    /**
     * Project explicitly resolved panel availability before Elementor creates
     * nested-tab instances. The title repeater and child tree are one unit.
     * Missing or uncertain evidence must preserve the authored document.
     */
    public static function project_nested_tabs(array $node,array $gates): array {
        $unresolved=['state'=>'unresolved','node'=>$node];
        if(($node['widgetType']??null)!=='nested-tabs')return $unresolved;
        $settings=$node['settings']??null;$panels=$node['elements']??null;
        $tabs=is_array($settings)?($settings['tabs']??null):null;
        if(!is_array($tabs)||!is_array($panels)||!array_is_list($tabs)||!array_is_list($panels)||
            !$tabs||count($tabs)!==count($panels)||isset($settings['__dynamic__']['tabs']))return $unresolved;
        $seen=[];$titles=[];$kept_tabs=[];$kept_panels=[];
        foreach($panels as $i=>$panel){
            $id=is_array($panel)?($panel['id']??null):null;
            $tab=$tabs[$i];$tid=is_array($tab)?($tab['_id']??null):null;
            if(!is_string($id)||$id===''||isset($seen[$id])||
                !is_string($tid)||$tid===''||isset($titles[$tid])||
                !in_array($gates[$id]??null,['allow','deny'],true))return $unresolved;
            $seen[$id]=true;$titles[$tid]=true;
            if($gates[$id]==='allow'){$kept_tabs[]=$tab;$kept_panels[]=$panel;}
        }
        if(count($gates)!==count($seen))return $unresolved;
        if(!$kept_tabs)return ['state'=>'empty','node'=>null];
        if(count($kept_tabs)===count($tabs))return ['state'=>'unchanged','node'=>$node];
        // Native renderer assigns indices/ARIA relationships and initial
        // selection from the projected arrays; preserve stable authored IDs.
        $node['settings']['tabs']=$kept_tabs;$node['elements']=$kept_panels;
        return ['state'=>'projected','node'=>$node];
    }


    /** Apply an instance-scoped projection to a document without saving it.
     * Preserve all unrelated elements and do not remove a parent implicitly. */
    public static function project_nested_tabs_tree(array $nodes,callable $resolve): array {
        $out=[];
        foreach($nodes as $node){
            if(!is_array($node)){$out[]=$node;continue;}
            if(($node['widgetType']??null)==='nested-tabs'){
                try{$result=$resolve($node);}catch(Throwable $e){$result=null;}
                $state=is_array($result)?($result['state']??null):null;
                if($state==='empty'&&array_key_exists('node',$result)&&$result['node']===null)continue;
                if($state==='projected'&&is_array($result['node']??null)&&
                    ($result['node']['id']??null)===($node['id']??null)&&
                    ($result['node']['widgetType']??null)==='nested-tabs')$node=$result['node'];
            }
            if(is_array($node['elements']??null))$node['elements']=self::project_nested_tabs_tree($node['elements'],$resolve);
            $out[]=$node;
        }
        return $out;
    }

    private static function result(string $classification,string $status): array {
        return ['classification'=>$classification,'status'=>$status,'blocking'=>$status!=='verified'];
    }

    /** Only compare an observation of the exact component, instance and context. */
    public static function compare(array $expected,array $actual): array {
        $unknown=self::result('UNRESOLVED','recheck');
        foreach(['component_key','context_digest'] as $key){
            if(!is_string($expected[$key]??null)||$expected[$key]===''||
                !is_string($actual[$key]??null)||!hash_equals($expected[$key],$actual[$key]))return $unknown;
        }
        if(($expected['complete']??null)!==true)return $unknown;
        if(($actual['lifecycle']??null)==='pending')return self::result('PENDING_RENDER','recheck');
        if(($actual['complete']??null)!==true||($actual['lifecycle']??null)!=='settled')return $unknown;
        $visible=$actual['visible']??null;
        $wanted=$expected['visibility']??null;
        if(!is_bool($visible))return $unknown;
        if(($expected['eligibility']??null)==='not_applicable'){
            return $visible?self::result('UNEXPECTED_VISIBLE','remediation'):self::result('NOT_APPLICABLE','verified');
        }
        if(!in_array($wanted,['visible','hidden'],true))return $unknown;
        if($wanted==='hidden'){
            if($visible)return self::result('UNEXPECTED_VISIBLE','remediation');
            $reason=$expected['visibility_reason']??null;
            if(!is_string($reason)||$reason==='')return $unknown;
            if($reason==='empty'&&!in_array($expected['data_state']??null,['EMPTY','RELATION_EMPTY','MISSING'],true))return $unknown;
            return self::result($reason==='responsive'?'RESPONSIVE_HIDDEN':($reason==='empty'?'EXPECTED_EMPTY':'EXPECTED_HIDDEN'),'verified');
        }
        $data=$expected['data_state']??null;
        if($data==='PENDING')return self::result('PENDING_RENDER','recheck');
        if($data==='QUERY_ERROR')return self::result('QUERY_FAILURE','remediation');
        if(in_array($data,['REFERENCE_BROKEN','RELATION_MISSING','MISSING'],true)&&($expected['fallback_required']??null)!==true)
            return self::result('BROKEN_DEPENDENCY','remediation');
        if(!in_array($data,['AVAILABLE','EMPTY','RELATION_EMPTY','NOT_APPLICABLE','MISSING','REFERENCE_BROKEN','RELATION_MISSING','INVALID'],true))return $unknown;
        $fallback=($expected['fallback_required']??null)===true;
        if($fallback){
            if(($actual['fallback_verified']??null)===false||!$visible||($actual['rendered']??null)===false)
                return self::result('FALLBACK_FAILURE','remediation');
            if(($actual['fallback_verified']??null)!==true)return $unknown;
        }
        if($data==='INVALID'&&!$fallback)return self::result('DATA_MISMATCH','remediation');
        if(!$visible||($actual['rendered']??null)===false)return self::result('RENDER_FAILURE','remediation');
        if(($actual['rendered']??null)!==true)return $unknown;
        if(($actual['interaction_verified']??null)===false)return self::result('INTERACTION_FAILURE','remediation');
        if(($expected['interaction_required']??false)===true&&($actual['interaction_verified']??null)!==true)return $unknown;
        if(($actual['data_matches']??null)===false)return self::result('DATA_MISMATCH','remediation');
        if(!$fallback&&$data!=='NOT_APPLICABLE'&&($actual['data_matches']??null)!==true)return $unknown;
        if($fallback)return self::result('FALLBACK_VERIFIED','verified');
        return self::result(in_array($data,['EMPTY','RELATION_EMPTY'],true)?'EXPECTED_EMPTY':'VERIFIED_VISIBLE','verified');
    }
}
