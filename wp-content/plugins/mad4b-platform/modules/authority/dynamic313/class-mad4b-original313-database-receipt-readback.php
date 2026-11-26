<?php
/** Source candidate: internal byte-level observation only. No routes or writes. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-storage-readback.php';
final class MAD4B_Original313_Database_Receipt_Readback_V1 {
    const CONTRACT='mad4b.database.original313-option-storage-observation.v1';
    // Candidate typed receipt namespaces, not enrolled.
    const PENDING='mad4b_broker_native_database_pending_v1_';
    const FINISH='mad4b_broker_native_database_finish_v1_';
    public static function observe(string $id):array {
        global $wpdb;
        if(!preg_match('/^[a-f0-9]{32}$/D',$id)
            || !class_exists('MAD4B_Central_VPS_Broker_V1',false)
            || !isset($wpdb->options) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$wpdb->options))
            throw new RuntimeException('DATABASE_RECEIPT_OBSERVATION_SCOPE_INVALID');
        $names=['job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,
                'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,
                'pending'=>self::PENDING.$id,'finish'=>self::FINISH.$id];
        $observed=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
        return array_merge($observed,['contract'=>self::CONTRACT,'job_id'=>$id,
                'live_original_admission_verified'=>false,'original_313_certified'=>false,'central_receipt_created'=>false]);
    }
}
