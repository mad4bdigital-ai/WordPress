<?php
/** Transaction-bound metadata review. No mutation and no authority. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-option-trigger-review.php';
final class MAD4B_Original313_Locked_Storage_Review_V1 {
    public static function observe(mysqli $db,string $table):array {
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table))
            throw new RuntimeException('LOCKED_STORAGE_SCOPE_INVALID');
        $identity=static function()use($db){
            $r=$db->query('SELECT CONNECTION_ID() AS cid,DATABASE() AS dbname,@@in_transaction AS active,@@read_only AS ro');
            if(!$r)throw new RuntimeException('LOCKED_STORAGE_IDENTITY_UNAVAILABLE');
            $row=$r->fetch_assoc();$r->free();
            if(!is_array($row)||(string)$row['active']!=='1'||(string)$row['ro']!=='0'||!is_string($row['dbname'])||$row['dbname']==='')
                throw new RuntimeException('LOCKED_STORAGE_WRITER_TRANSACTION_REQUIRED');
            return $row;
        };
        $before=$identity();
        $triggers=MAD4B_Original313_Option_Trigger_Review_V1::observe($db,$table);
        $queries=[
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ? AND TABLE_TYPE='BASE TABLE' AND ENGINE='InnoDB'",
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ? AND IS_NULLABLE='NO' AND ((COLUMN_NAME='option_name' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=191) OR (COLUMN_NAME='option_value' AND DATA_TYPE='longtext') OR (COLUMN_NAME='autoload' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=8))",
            "SELECT COUNT(*) FROM (SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY ? GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MIN(NON_UNIQUE)=0 AND MIN(SEQ_IN_INDEX)=1 AND MIN(COLUMN_NAME)='option_name' AND COUNT(SUB_PART)=0) exact_indexes"
        ];
        $counts=[];
        foreach($queries as $sql){
            $st=$db->prepare($sql);
            if(!$st)throw new RuntimeException('LOCKED_STORAGE_METADATA_UNAVAILABLE');
            try{
                if(!$st->bind_param('s',$table)||!$st->execute()||!$st->bind_result($count)||$st->fetch()!==true)
                    throw new RuntimeException('LOCKED_STORAGE_METADATA_UNAVAILABLE');
                $counts[]=(int)$count;
            }finally{$st->close();}
        }
        if($identity()!==$before)throw new RuntimeException('LOCKED_STORAGE_SESSION_CHANGED');
        $shape=$counts[0]===1&&$counts[1]===3&&$counts[2]>0;
        return ['contract'=>'mad4b.original313.locked-storage-review.v1',
            'state'=>!$shape?'LOCKED_STORAGE_SHAPE_MISMATCH':($triggers['visible_trigger_count']>0?'LOCKED_STORAGE_TRIGGER_PRESENT':'LOCKED_STORAGE_SHAPE_MATCHED'),
            'innodb_base_table'=>$counts[0]===1,'column_contract_matched'=>$counts[1]===3,'full_unique_name_index'=>$counts[2]>0,
            'visible_trigger_count'=>$triggers['visible_trigger_count'],
            'direct_global_trigger_grant_observed'=>$triggers['direct_global_trigger_grant_observed'],
            'trigger_visibility_complete'=>false,'trigger_policy_verified'=>false,
            'transaction_bound'=>true,'operational_transaction_ready'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
