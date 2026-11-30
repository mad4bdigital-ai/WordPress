<?php
/** Observe the physical WordPress options table only. No SQL mutation or authority. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Option_Storage_Preflight_V1 {
    const CONTRACT='mad4b.original313.option-storage-preflight.v1';
    public static function observe():array {
        global $wpdb;
        if(!isset($wpdb->options)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$wpdb->options)
            ||!class_exists('MAD4B_SCP_Database_Topology',false)
            ||!class_exists('MAD4B_SCP_Database_Transaction_Guard',false))
            throw new RuntimeException('OPTION_STORAGE_SCOPE_UNAVAILABLE');
        if(MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
            throw new RuntimeException('OPTION_STORAGE_EXTERNAL_TRANSACTION_DENIED');
        $writer=MAD4B_SCP_Database_Topology::assert_write_ready(true);
        if(is_wp_error($writer))throw new RuntimeException('OPTION_STORAGE_WRITER_NOT_READY');
        $identity='CONNECTION_ID() AS cid,DATABASE() AS dbname,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac';
        $read=static function($sql)use($wpdb,$writer){
            $rows=$wpdb->get_results($wpdb->prepare($sql,$wpdb->options),ARRAY_A);
            if($wpdb->last_error!==''||!is_array($rows)||!$rows||count($rows)>64)
                throw new RuntimeException('OPTION_STORAGE_METADATA_UNAVAILABLE');
            foreach($rows as $row){
                if((string)($row['cid']??'')!==(string)$writer['connection_id']
                    ||($row['dbname']??null)!==$writer['database_name']
                    ||($row['host']??null)!==$writer['server_hostname']
                    ||(string)($row['port']??'')!==(string)$writer['server_port']
                    ||(string)($row['ro']??'')!=='0'||(string)($row['ac']??'')!=='1')
                    throw new RuntimeException('OPTION_STORAGE_METADATA_WRITER_CHANGED');
            }
            return $rows;
        };
        $tables=$read("SELECT ENGINE AS engine,TABLE_TYPE AS table_type,$identity FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s");
        $columns=$read("SELECT COLUMN_NAME AS name,DATA_TYPE AS kind,IS_NULLABLE AS nullable,CHARACTER_MAXIMUM_LENGTH AS max_len,$identity FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND COLUMN_NAME IN ('option_name','option_value','autoload')");
        $indexes=$read("SELECT INDEX_NAME AS name,NON_UNIQUE AS non_unique,SEQ_IN_INDEX AS position,COLUMN_NAME AS column_name,SUB_PART AS sub_part,$identity FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s");
        if(is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($writer))
            ||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
            throw new RuntimeException('OPTION_STORAGE_WRITER_CHANGED');
        $col=[];foreach($columns as $row)$col[$row['name']]=$row;
        $by=[];foreach($indexes as $row)$by[$row['name']][]=$row;
        $unique=false;
        foreach($by as $parts){
            if(count($parts)===1&&(string)$parts[0]['non_unique']==='0'
                &&(string)$parts[0]['position']==='1'&&$parts[0]['column_name']==='option_name'
                &&$parts[0]['sub_part']===null)$unique=true;
        }
        $shape=count($col)===3&&($col['option_name']['kind']??null)==='varchar'
            &&(int)($col['option_name']['max_len']??0)>=191
            &&($col['option_value']['kind']??null)==='longtext'
            &&($col['autoload']['kind']??null)==='varchar'
            &&(int)($col['autoload']['max_len']??0)>=8;
        foreach($col as $row)$shape=$shape&&$row['nullable']==='NO';
        $transactional=count($tables)===1&&strtolower((string)$tables[0]['engine'])==='innodb'
            &&$tables[0]['table_type']==='BASE TABLE';
        $blockers=[];
        if(!$transactional)$blockers[]='options_not_innodb_base_table';
        if(!$shape)$blockers[]='options_column_contract_mismatch';
        if(!$unique)$blockers[]='options_full_unique_name_index_missing';
        return ['contract'=>self::CONTRACT,'state'=>$blockers?'STORAGE_METADATA_BLOCKED':'STORAGE_METADATA_MATCHED',
            'blockers'=>$blockers,'innodb_base_table'=>$transactional,'column_contract_matched'=>$shape,
            'full_unique_name_index'=>$unique,'writer_server_sha256'=>$writer['server_fingerprint'],
            'writer_connection_sha256'=>$writer['connection_fingerprint'],
            'dedicated_transaction_session_verified'=>false,'trigger_policy_verified'=>false,
            'operational_transaction_ready'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
