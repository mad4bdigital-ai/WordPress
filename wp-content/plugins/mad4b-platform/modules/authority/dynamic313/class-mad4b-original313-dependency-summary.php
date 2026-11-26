<?php
/** Aggregate existing nonauthorizing observations; never an execution admission. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Dependency_Summary_V1 {
    /** Compare two process-cache observations to the independent storage snapshot.
     * This is not a proof of every runtime environment or authority evaluation input.
     */
    public static function compare_profile_cache(array $storage,?array $before,?array $after):array {
        $hash=$storage['rows']['profile']['value_sha256']??null;
        $base=['contract'=>'mad4b.original313.profile-cache-storage-review.v1',
            'sampled_profile_storage_matched'=>false,'runtime_environment_bound'=>false,
            'evaluator_reads_bound'=>false,'authorizing'=>false];
        if($before===null||$after===null)return ['state'=>'PROFILE_OBSERVATION_UNAVAILABLE']+$base;
        if($before!==$after)return ['state'=>'PROFILE_OBSERVATION_CHANGED_HOLD']+$base;
        if(($before['contract']??null)!=='mad4b.site-profile.cache-observation.v1'
            ||($before['authorizing']??null)!==false
            ||($storage['read_only_transaction_verified']??null)!==true
            ||($storage['snapshot_consistency_verified']??null)!==true)
            return ['state'=>'PROFILE_OBSERVATION_UNQUALIFIED']+$base;
        if(($before['state']??null)!=='PROFILE_CACHE_MATCHED_OBSERVED'
            ||($before['cached_profile_matches_option']??null)!==true
            ||($before['cached_status_digest_matches']??null)!==true)
            return ['state'=>'PROFILE_CACHE_INCOMPLETE_HOLD']+$base;
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
            ||($before['option_record_sha256']??null)!==$hash)
            return ['state'=>'PROFILE_STORAGE_MISMATCH_HOLD']+$base;
        return ['state'=>'PROFILE_STORAGE_MATCHED_OBSERVED','sampled_profile_storage_matched'=>true]+$base;
    }
    public static function summarize(array $storage,array $view,array $linked,?array $users,?array $provider,?array $profile=null):array {
        $families=[
            'direct_storage'=>!empty($storage['direct_option_scope_observed'])?'OBSERVED':'INCOMPLETE',
            'wordpress_option_view'=>($view['sampled_option_view_matched']??null)===true?'OBSERVED':'INCOMPLETE',
            'linked_storage'=>($linked['linked_observation_state']??null)==='LINKED_DEPENDENCIES_OBSERVED'?'OBSERVED':'INCOMPLETE',
            'user_storage'=>$users===null?'UNAVAILABLE':(($users['state']??null)==='USER_AUTHORITY_STORAGE_OBSERVED'?'OBSERVED':'INCOMPLETE'),
            'provider_descriptor'=>$provider===null?'UNAVAILABLE':(($provider['state']??null)==='PROVIDER_DESCRIPTOR_OBSERVED'?'OBSERVED':'INCOMPLETE'),
            'profile_cache'=>$profile===null||($profile['state']??null)==='PROFILE_OBSERVATION_UNAVAILABLE'?'UNAVAILABLE':
                (($profile['state']??null)==='PROFILE_STORAGE_MATCHED_OBSERVED'&&($profile['sampled_profile_storage_matched']??null)===true?'OBSERVED':'INCOMPLETE'),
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
