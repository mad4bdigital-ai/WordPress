<?php
/** Source candidate: internal byte-level observation only. No routes or writes. */
defined('ABSPATH') || exit;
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
        // One SQL statement, no option filters, unserialization or cache.
        // The caller must separately verify original writer topology and authority.
        $sql=$wpdb->prepare("SELECT option_name,SHA2(CAST(option_value AS BINARY),256) AS value_sha256,autoload FROM `{$wpdb->options}` WHERE option_name IN (%s,%s,%s,%s)",...array_values($names));
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!=='' || !is_array($rows))throw new RuntimeException('DATABASE_RECEIPT_STORAGE_READ_FAILED');
        $out=array_fill_keys(array_keys($names),null);
        foreach($rows as $row){
            $key=array_search($row['option_name'],$names,true);
            if($key===false||$out[$key]!==null||!is_string($row['value_sha256'])||
                !preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256'])||!is_string($row['autoload']))
                throw new RuntimeException('DATABASE_RECEIPT_STORAGE_ROW_INVALID');
            $out[$key]=['value_sha256'=>$row['value_sha256'],'autoload'=>$row['autoload']];
        }
        return ['contract'=>self::CONTRACT,'job_id'=>$id,'rows'=>$out,'cache_used'=>false,
                'writer_topology_verified'=>false,'live_original_admission_verified'=>false,
                'original_313_certified'=>false,'central_receipt_created'=>false,
                'authorizing'=>false,'mutation_performed'=>false];
    }
}
