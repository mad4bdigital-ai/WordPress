<?php
/** Direct governance storage observation, not a replacement for Original312. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-readback.php';
final class MAD4B_Original313_Recovery_Governance_Review_V1 {
    /** Scope follows the original local company delegation path.
     * Names are the original providers' storage namespaces; no caller-selected options.
     */
    public static function names(array $proof):array {
        $company=$proof['company']??null;$env=$proof['environment']??null;
        if(!is_string($company)||!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
            ||$company==='tours-central'||!in_array($env,['staging','production'],true))
            throw new RuntimeException('RECOVERY_GOVERNANCE_SCOPE_INVALID');
        $names=[
            'profile'=>'mad4b_scp_site_profile_v2','legacy_profile'=>'mad4b_scp_site_profile_v1',
            'home'=>'home','siteurl'=>'siteurl',
            'company_registry'=>'mad4b_tourism_company_site_registry_v1',
            'managers'=>'mad4b_company_manager_registry_v1','members'=>'mad4b_company_manager_memberships_v1',
            'assignments'=>$env==='staging'?'mad4b_company_environment_manager_assignments_v1':'mad4b_manager_company_assignments_v1',
            'central_companies'=>'mad4b_central_companies_v1','environment_sites'=>'mad4b_portfolio_environment_sites_v1',
            'default_environment'=>'mad4b_company_default_execution_environment_v1',
            'native_host_receipt'=>'mad4b_company_native_host_proof_receipt_v1_'.$company.'_'.$env,
            'native_company_slot'=>'mad4b_company_native_wpcli_slot_v1_'.$company.'_'.$env,
            'native_principal_slot'=>'mad4b_native_vps_principal_standing_v1'
        ];
        if($env==='staging')$names+=['environment_proofs'=>'mad4b_environment_signed_proofs_v1',
            'environment_trust'=>'mad4b_environment_p256_trust_v1_'.str_replace('-','_',$company).'_'.$env];
        return $names;
    }
    public static function observe(array $proof):array {
        $names=self::names($proof);
        return MAD4B_Original313_Option_Storage_Readback_V1::observe($names)
            +['contract'=>'mad4b.original313.recovery-governance-storage-observation.v1',
            'scope_sha256'=>hash('sha256',json_encode($names,JSON_THROW_ON_ERROR)),
            'complete_governance_dependency_proof'=>false,'transaction_bound'=>false];
    }
    public static function compare(array $proof,array $first,array $second):array {
        $names=self::names($proof);
        $scope=hash('sha256',json_encode($names,JSON_THROW_ON_ERROR));
        foreach([$first,$second] as $item){
            if(($item['contract']??null)!=='mad4b.original313.recovery-governance-storage-observation.v1'
                ||($item['scope_sha256']??null)!==$scope||($item['cache_used']??null)!==false
                ||($item['writer_topology_verified']??null)!==true||($item['authorizing']??null)!==false
                ||($item['mutation_performed']??null)!==false||!is_array($item['rows']??null)
                ||array_keys($item['rows'])!==array_keys($names))
                throw new RuntimeException('RECOVERY_GOVERNANCE_OBSERVATION_INVALID');
            foreach(['writer_server_sha256','writer_connection_sha256'] as $key)
                if(!is_string($item[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$item[$key]))
                    throw new RuntimeException('RECOVERY_GOVERNANCE_OBSERVATION_INVALID');
            foreach($item['rows'] as $row)
                if($row!==null&&(!is_array($row)||array_keys($row)!==['value_sha256','autoload']
                    ||!is_string($row['value_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256'])
                    ||!in_array($row['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true)))
                    throw new RuntimeException('RECOVERY_GOVERNANCE_OBSERVATION_INVALID');
        }
        $changed=[];
        foreach($names as $role=>$name)if($first['rows'][$role]!==$second['rows'][$role])$changed[]=$role;
        $same=$first['writer_server_sha256']===$second['writer_server_sha256']
            &&$first['writer_connection_sha256']===$second['writer_connection_sha256'];
        return ['state'=>!$same?'GOVERNANCE_WRITER_CHANGED':($changed?'GOVERNANCE_STORAGE_CHANGED':'GOVERNANCE_STORAGE_STABLE_OBSERVED'),
            'observed_roles'=>count($names),'changed_roles'=>$changed,
            'same_observed_writer'=>$same,'complete_governance_dependency_proof'=>false,
            'transaction_bound'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
