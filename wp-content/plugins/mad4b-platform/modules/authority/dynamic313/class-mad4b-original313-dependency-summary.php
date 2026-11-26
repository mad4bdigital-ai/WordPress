<?php
/** Aggregate existing nonauthorizing observations; never an execution admission. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Dependency_Summary_V1 {
    public static function summarize(array $storage,array $view,array $linked,?array $users,?array $provider):array {
        $families=[
            'direct_storage'=>!empty($storage['direct_option_scope_observed'])?'OBSERVED':'INCOMPLETE',
            'wordpress_option_view'=>($view['sampled_option_view_matched']??null)===true?'OBSERVED':'INCOMPLETE',
            'linked_storage'=>($linked['linked_observation_state']??null)==='LINKED_DEPENDENCIES_OBSERVED'?'OBSERVED':'INCOMPLETE',
            'user_storage'=>$users===null?'UNAVAILABLE':(($users['state']??null)==='USER_AUTHORITY_STORAGE_OBSERVED'?'OBSERVED':'INCOMPLETE'),
            'provider_descriptor'=>$provider===null?'UNAVAILABLE':(($provider['state']??null)==='PROVIDER_DESCRIPTOR_OBSERVED'?'OBSERVED':'INCOMPLETE'),
        ];
        $issues=[];
        foreach($families as $family=>$state)if($state!=='OBSERVED')$issues[]=$family.':'.$state;
        $writer=$storage['writer_server_sha256']??null;
        if(!is_string($writer)||!preg_match('/^[a-f0-9]{64}$/D',$writer)
            ||($linked['writer_server_sha256']??null)!==$writer
            ||($users!==null&&($users['writer_server_sha256']??null)!==$writer))
            $issues[]='WRITER_OBSERVATION_MISMATCH';
        // Observations from separate sessions cannot certify a single authority
        // evaluation or a write transaction, even when every sample matches.
        $remaining=['ORIGINAL312_EVALUATOR_INPUT_BINDING','EFFECTIVE_USER_CAPABILITY_BINDING',
            'PROFILE_CACHE_BINDING','PROVIDER_RUNTIME_BINDING','COMPLETE_DEPENDENCY_GRAPH',
            'ATOMIC_WRITE_SCOPE_BINDING','FIRST_PARTY_RELEASE_ENROLLMENT'];
        return ['contract'=>'mad4b.original313.dependency-summary.v1',
            'state'=>$issues?'DEPENDENCY_OBSERVATIONS_INCOMPLETE':'DEPENDENCY_OBSERVATIONS_PRESENT',
            'families'=>$families,'observation_issues'=>$issues,'remaining_requirements'=>$remaining,
            'complete_dependency_graph'=>false,'same_transaction_verified'=>false,
            'execution_ready'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
