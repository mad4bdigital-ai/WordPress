<?php
/** Typed historical receipt digest observation. No enrollment or mutation. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-readback.php';
final class MAD4B_Original313_Receipt_Recovery_Readback_V1 {
    const CONTRACT='mad4b.original313.receipt-recovery-storage-observation.v1';
    public static function observe(string $id,string $historical):array {
        $f=MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class;
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^[a-f0-9]{32}$/D',$historical)||$id===$historical
            ||!class_exists($f,false)||!class_exists('MAD4B_Central_VPS_Broker_V1',false)
            ||!class_exists('MAD4B_Broker_Remote_SSH_Receipt_V1',false))
            throw new RuntimeException('RECOVERY_RECEIPT_OBSERVATION_SCOPE_INVALID');
        $names=['trust'=>$f::TRUST_OPTION,'job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,
            'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,'pending'=>MAD4B_Broker_Remote_SSH_Receipt_V1::WPCLI_PREFIX.$id,
            'historical_job'=>MAD4B_Central_VPS_Broker_V1::JOB.$historical,
            'proof'=>$f::PROOF_PREFIX.$id,'certificate'=>$f::CERT_PREFIX.$id];
        return array_merge(MAD4B_Original313_Option_Storage_Readback_V1::observe($names),
            ['contract'=>self::CONTRACT,'job_id'=>$id,'historical_job_id'=>$historical,
            'live_original_admission_verified'=>false,'original_313_certified'=>false,'recovery_certificate_issued'=>false]);
    }
}
