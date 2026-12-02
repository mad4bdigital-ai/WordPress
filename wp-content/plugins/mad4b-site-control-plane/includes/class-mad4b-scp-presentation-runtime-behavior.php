<?php
/** Context-bound behavioral decisions. Native providers own condition/policy semantics. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Presentation_Runtime_Behavior {
    public const CONTRACT='mad4b.presentation-runtime-behavior.v1';

    /** Native existence is separate from a typed value and provider-defined emptiness. */
    public static function data_state(bool $exists,mixed $value,?bool $valid=null,?bool $empty=null): array {
        $kind=get_debug_type($value);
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

    /** Provider callbacks return normalized, native-source decisions, never raw settings. */
    public static function resolve(array $component,array $context): array {
        $provider=$component['provider']??null;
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
        if(($expected['eligibility']??null)==='not_applicable')return self::result('NOT_APPLICABLE','verified');
        if(($actual['lifecycle']??null)==='pending')return self::result('PENDING_RENDER','recheck');
        if(($actual['complete']??null)!==true||($actual['lifecycle']??null)!=='settled')return $unknown;
        $visible=$actual['visible']??null;
        $wanted=$expected['visibility']??null;
        if(!is_bool($visible)||!in_array($wanted,['visible','hidden'],true))return $unknown;
        if($wanted==='hidden'){
            if($visible)return self::result('UNEXPECTED_VISIBLE','remediation');
            $reason=$expected['visibility_reason']??null;
            if(!is_string($reason)||$reason==='')return $unknown;
            if($reason==='empty'&&!in_array($expected['data_state']??null,['EMPTY','RELATION_EMPTY','MISSING'],true))return $unknown;
            return self::result(match($reason){
                'responsive'=>'RESPONSIVE_HIDDEN','empty'=>'EXPECTED_EMPTY',default=>'EXPECTED_HIDDEN'
            },'verified');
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
