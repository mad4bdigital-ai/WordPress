<?php
/** Typed historical receipt digest observation. No enrollment or mutation. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-readback.php';
final class MAD4B_Original313_Receipt_Recovery_Readback_V1 {
    const CONTRACT='mad4b.original313.receipt-recovery-storage-observation.v1';
    private static function names(string $id,string $historical):array {
        $f=MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class;
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{32}$/D',$historical)||$id===$historical
            ||!class_exists($f,false)||!class_exists('MAD4B_Central_VPS_Broker_V1',false)
            ||!class_exists('MAD4B_Broker_Remote_SSH_Receipt_V1',false))
            throw new RuntimeException('RECOVERY_RECEIPT_OBSERVATION_SCOPE_INVALID');
        return ['trust'=>$f::TRUST_OPTION,'job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,
            'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,'pending'=>MAD4B_Broker_Remote_SSH_Receipt_V1::WPCLI_PREFIX.$id,
            'historical_job'=>MAD4B_Central_VPS_Broker_V1::JOB.$historical,
            'proof'=>$f::PROOF_PREFIX.$id,'certificate'=>$f::CERT_PREFIX.$id];
    }
    public static function observe(string $id,string $historical):array {
        $names=self::names($id,$historical);
        return array_merge(MAD4B_Original313_Option_Storage_Readback_V1::observe($names),
            ['contract'=>self::CONTRACT,'job_id'=>$id,'historical_job_id'=>$historical,
            'live_original_admission_verified'=>false,'original_313_certified'=>false,'recovery_certificate_issued'=>false]);
    }
    /** Exact direct option dependencies of the existing local Original312 evaluator.
     * Governance and delegation dependencies outside options are not inferred.
     */
    public static function authority_names(array $proof,array $job):array {
        $id=$proof['job_id']??'';$historical=$proof['original_job_id']??'';
        if(!is_string($id)||!is_string($historical)||!class_exists('MAD4B_Central_SSH_Command_Intake_V1',false))
            throw new RuntimeException('RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID');
        $names=self::names($id,$historical);
        foreach(['grant_id','transport_id'] as $field)
            if(!is_string($proof[$field]??null)||!preg_match('/^[a-f0-9]{32}$/D',$proof[$field])
                ||($job[$field]??null)!==$proof[$field])
                throw new RuntimeException('RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID');
        $correlation=$job['correlation_id']??null;
        if(($job['job_id']??null)!==$id||!is_string($correlation)||$correlation===''||strlen($correlation)>1024)
            throw new RuntimeException('RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID');
        $intake=MAD4B_Central_SSH_Command_Intake_V1::class;
        return $names+[
            'broker_public_key'=>MAD4B_Central_VPS_Broker_V1::PUBKEY,
            'original_request'=>$intake::REQUEST_PREFIX.$id,
            'original_grant'=>$intake::PREFIX.$proof['grant_id'],
            'original_transport'=>$intake::TRANSPORT_PREFIX.$proof['transport_id'],
            'original_consumed_claim'=>$intake::CLAIM_PREFIX.$proof['grant_id'].'_'.hash('sha256',$correlation)
        ];
    }
    public static function governance_names(array $proof,array $job):array {
        require_once __DIR__.'/class-mad4b-original313-recovery-governance-review.php';
        foreach(['company','environment'] as $field)
            if(!isset($proof[$field])||($job[$field]??null)!==$proof[$field])
                throw new RuntimeException('RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID');
        $names=self::authority_names($proof,$job)+MAD4B_Original313_Recovery_Governance_Review_V1::names($proof);
        if(!in_array(count($names),[26,28],true)||count(array_unique($names))!==count($names))
            throw new RuntimeException('RECOVERY_AUTHORITY_STORAGE_SCOPE_INVALID');
        return $names;
    }
    public static function observe_authority(array $proof,array $job):array {
        $names=self::authority_names($proof,$job);
        $result=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
        $missing=[];
        foreach($result['rows'] as $role=>$row)
            if(!in_array($role,['proof','certificate'],true)&&$row===null)$missing[]=$role;
        return $result+['contract'=>'mad4b.original313.receipt-recovery-authority-storage-review.v1',
            'job_id'=>$proof['job_id'],'historical_job_id'=>$proof['original_job_id'],
            'missing_required_roles'=>$missing,'direct_option_scope_observed'=>!$missing,
            'governance_dependencies_complete'=>false,'transaction_bound'=>false,
            'original_313_certified'=>false,'recovery_certificate_issued'=>false];
    }
}
