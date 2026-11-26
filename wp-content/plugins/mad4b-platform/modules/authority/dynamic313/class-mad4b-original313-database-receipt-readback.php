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
        if(!class_exists('MAD4B_SCP_Database_Topology',false)
            || !class_exists('MAD4B_SCP_Database_Transaction_Guard',false))
            throw new RuntimeException('DATABASE_RECEIPT_ORIGINAL_TOPOLOGY_REQUIRED');
        if(MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
            throw new RuntimeException('DATABASE_RECEIPT_EXTERNAL_TRANSACTION_DENIED');
        $writer=MAD4B_SCP_Database_Topology::assert_write_ready(true);
        if(is_wp_error($writer))throw new RuntimeException('DATABASE_RECEIPT_WRITER_NOT_READY');
        $names=['job'=>MAD4B_Central_VPS_Broker_V1::JOB.$id,
                'claim'=>MAD4B_Central_VPS_Broker_V1::CLAIM.$id,
                'pending'=>self::PENDING.$id,'finish'=>self::FINISH.$id];
        // One SQL statement, no option filters, unserialization or cache.
        // Include the server/session identity in the statement itself, even
        // when all four options are absent. Surrounding probes alone cannot
        // detect a router that changes connection only for this statement.
        $sql=$wpdb->prepare("SELECT o.option_name,SHA2(CAST(o.option_value AS BINARY),256) AS value_sha256,o.autoload,CONNECTION_ID() AS receipt_connection_id,DATABASE() AS receipt_database_name,@@hostname AS receipt_server_hostname,@@port AS receipt_server_port,@@read_only AS receipt_server_read_only,@@autocommit AS receipt_autocommit FROM (SELECT 1 AS marker) AS probe LEFT JOIN `{$wpdb->options}` AS o ON o.option_name IN (%s,%s,%s,%s)",...array_values($names));
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!=='' || !is_array($rows) || !$rows || count($rows)>4)
            throw new RuntimeException('DATABASE_RECEIPT_STORAGE_READ_FAILED');
        foreach($rows as $row){
            if((string)($row['receipt_connection_id']??'')!==(string)$writer['connection_id']
                || ($row['receipt_database_name']??null)!==$writer['database_name']
                || ($row['receipt_server_hostname']??null)!==$writer['server_hostname']
                || (string)($row['receipt_server_port']??'')!==(string)$writer['server_port']
                || (string)($row['receipt_server_read_only']??'')!=='0'
                || (string)($row['receipt_autocommit']??'')!=='1')
                throw new RuntimeException('DATABASE_RECEIPT_STATEMENT_WRITER_CHANGED');
        }
        if(is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($writer))
            || MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
            throw new RuntimeException('DATABASE_RECEIPT_WRITER_CHANGED');
        $out=array_fill_keys(array_keys($names),null);
        foreach($rows as $row){
            if($row['option_name']===null && count($rows)===1 && $row['value_sha256']===null && $row['autoload']===null)continue;
            $key=array_search($row['option_name'],$names,true);
            if($key===false||$out[$key]!==null||!is_string($row['value_sha256'])||
                !preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256'])||!is_string($row['autoload']))
                throw new RuntimeException('DATABASE_RECEIPT_STORAGE_ROW_INVALID');
            $out[$key]=['value_sha256'=>$row['value_sha256'],'autoload'=>$row['autoload']];
        }
        return ['contract'=>self::CONTRACT,'job_id'=>$id,'rows'=>$out,'cache_used'=>false,
                'writer_topology_verified'=>true,'writer_server_sha256'=>$writer['server_fingerprint'],
                'writer_connection_sha256'=>$writer['connection_fingerprint'],'live_original_admission_verified'=>false,
                'original_313_certified'=>false,'central_receipt_created'=>false,
                'authorizing'=>false,'mutation_performed'=>false];
    }
}
