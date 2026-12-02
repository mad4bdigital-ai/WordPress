<?php
/** Diagnostic reconciliation plan; existing native owners retain mutation responsibility. */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Presentation_Behavior_Plan {
    public const CONTRACT='mad4b.presentation-behavior-plan.v1';

    private static function digest($value): bool {
        return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }

    /** Compare native expectations and actual evidence again, never accept a supplied verdict. */
    public static function project(array $component,array $context,array $expected,array $actual,?array $graph=null): array {
        $comparison=MAD4B_SCP_Presentation_Runtime_Behavior::compare($expected,$actual);
        $classification=$comparison['classification'];
        $identity=['component_key'=>$component['component_key']??null,'context_digest'=>$context['context_digest']??null,
            'document_id'=>$component['document_id']??null,'definition_digest'=>$component['definition_digest']??null];
        foreach(['component_key','context_digest','definition_digest'] as $key)
            if(!self::digest($identity[$key]))$identity[$key]=null;
        if(!is_int($identity['document_id'])||$identity['document_id']<1)$identity['document_id']=null;
        $bound=self::digest($identity['component_key'])&&self::digest($identity['context_digest'])&&
            self::digest($identity['definition_digest'])&&is_int($identity['document_id'])&&$identity['document_id']>0&&
            ($context['complete']??null)===true&&
            ($expected['component_key']??null)===$identity['component_key']&&($actual['component_key']??null)===$identity['component_key']&&
            ($expected['context_digest']??null)===$identity['context_digest']&&($actual['context_digest']??null)===$identity['context_digest']&&
            ($actual['definition_digest']??null)===$identity['definition_digest'];
        $route_map=[
            'BROKEN_DEPENDENCY'=>['resolve_native_reference','verify_dependency_identity'],
            'QUERY_FAILURE'=>['inspect_native_query_execution','inspect_query_dependencies'],
            'DATA_MISMATCH'=>['compare_native_data_binding','verify_result_semantics'],
            'UNEXPECTED_VISIBLE'=>['inspect_native_visibility_layers','verify_original_display_conditions'],
            'RENDER_FAILURE'=>['inspect_native_render_path','compare_dom_and_stylesheet'],
            'FALLBACK_FAILURE'=>['inspect_native_fallback_configuration','verify_empty_state_render'],
            'INTERACTION_FAILURE'=>['inspect_native_interaction_binding','verify_provider_lifecycle'],
        ];
        $routes=is_string($classification)&&isset($route_map[$classification])?$route_map[$classification]:[];
        $status=$comparison['status'];
        $steps=[];
        if(!$bound){
            $status='recheck';$steps=['refresh_component_and_context_identity'];
        }elseif($status==='recheck'){
            $steps=[$classification==='PENDING_RENDER'?'observe_settled_lifecycle':'collect_missing_native_evidence'];
        }elseif($status==='remediation'){
            $steps=array_merge($routes,['recheck_affected_contexts']);
        }
        $dependencies=['available'=>false,'complete'=>false,'snapshot_sha256'=>null,'required_nodes'=>[],'dependent_nodes'=>[]];
        // Only bind the graph rooted at the same document. No inferred global impact.
        if($bound&&is_array($graph)&&($graph['contract']??null)==='mad4b.resource-dependencies.v1'&&
            ($graph['root']??null)==='elementor_template:'.$identity['document_id']&&self::digest($graph['snapshot_sha256']??null)){
            $nodes=static function($rows):?array{
                if(!is_array($rows)||!array_is_list($rows))return null;
                foreach($rows as $node)if(!is_string($node)||!preg_match('/^[A-Za-z0-9_-]+:[A-Za-z0-9_.:-]+$/D',$node))return null;
                $rows=array_values(array_unique($rows));sort($rows,SORT_STRING);return $rows;
            };
            $required=$nodes($graph['required_nodes']??null);$dependent=$nodes($graph['dependent_nodes']??null);
            if($required!==null&&$dependent!==null)$dependencies=['available'=>true,'complete'=>($graph['complete_graph']??null)===true,
                'snapshot_sha256'=>$graph['snapshot_sha256'],'required_nodes'=>$required,'dependent_nodes'=>$dependent];
        }
        if($status==='remediation'&&!$dependencies['complete'])array_unshift($steps,'refresh_dependency_impact');
        $plan=['contract'=>self::CONTRACT,'identity'=>$identity,'identity_bound'=>$bound,
            'comparison'=>$comparison,'disposition'=>$status,'steps'=>$steps,'dependencies'=>$dependencies,
            'execution_ready'=>false,'authorizing'=>false,'mutation_granted'=>false];
        // No raw widget settings, query results, credentials, or executable commands.
        return $plan+['plan_digest'=>hash('sha256',serialize($plan))];
    }
}
