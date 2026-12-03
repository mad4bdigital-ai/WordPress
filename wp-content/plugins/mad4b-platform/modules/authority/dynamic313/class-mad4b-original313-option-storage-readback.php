<?php
/** Internal, non-authorizing digest observation; no option values, routes or writes. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Option_Storage_Readback_V1 {
    /** Compare observed WordPress option values to an exact storage digest.
     * Never treat a matching sample as proof of all evaluator reads or future cache coherence.
     */
    public static function compare_wordpress_view(array $names,array $expected):array {
        $first=self::observe($names);
        $result=static fn($state,$changed=[])=>['state'=>$state,'changed_roles'=>$changed,
            'sampled_option_view_matched'=>$state==='OPTION_VIEW_MATCHED_OBSERVED',
            'evaluator_reads_bound'=>false,'global_cache_convergence_verified'=>false,
            'authorizing'=>false,'database_mutation_performed'=>false];
        if($first!==$expected)return $result('OPTION_VIEW_STORAGE_CHANGED_HOLD');
        $changed=[];$missing=new stdClass();
        try{
            foreach($names as $role=>$name){
                $value=get_option($name,$missing);$row=$first['rows'][$role];
                if($value===$missing){if($row!==null)$changed[]=$role;continue;}
                if($row===null){$changed[]=$role;continue;}
                $budget=100000;
                if(!self::plain_value($value,$budget,0)){
                    $changed[]=$role;continue;
                }
                $bytes=maybe_serialize($value);
                if(!is_scalar($bytes)||hash('sha256',(string)$bytes)!==$row['value_sha256'])
                    $changed[]=$role;
            }
        }catch(Throwable $e){return $result('OPTION_VIEW_UNAVAILABLE_HOLD');}
        if(self::observe($names)!==$first)return $result('OPTION_VIEW_STORAGE_CHANGED_HOLD');
        return $changed?$result('OPTION_VIEW_MISMATCH_HOLD',$changed):$result('OPTION_VIEW_MATCHED_OBSERVED');
    }
    public static function value_sha256($value):?string {
        $budget=100000;
        if(!self::plain_value($value,$budget,0))return null;
        $bytes=maybe_serialize($value);
        return is_scalar($bytes)&&strlen((string)$bytes)<=1048576?hash('sha256',(string)$bytes):null;
    }
    /** Exact local Original312 direct read set; indirect provider calls remain unbound. */
    public static function compare_original312_reads(array $names,array $storage,array $reads):array {
        $required=['job','claim','original_request','original_grant','original_transport','original_consumed_claim'];
        $seen=[];$changed=[];$unknown=0;
        if(count($reads)>32||($storage['scope_sha256']??null)!==hash('sha256',json_encode($names,JSON_THROW_ON_ERROR))
            ||($storage['cache_used']??null)!==false||($storage['writer_topology_verified']??null)!==true
            ||!is_array($storage['rows']??null)||array_keys($storage['rows'])!==array_keys($names))
            throw new RuntimeException('ORIGINAL312_OPTION_TRACE_SCOPE_INVALID');
        foreach($reads as $read){
            $role=is_string($read['name']??null)?array_search($read['name'],$names,true):false;
            if($role===false||!in_array($role,$required,true)){$unknown++;continue;}
            $seen[$role]=true;
            $hash=$read['value_sha256']??null;
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
                ||$hash!==($storage['rows'][$role]['value_sha256']??null))$changed[$role]=true;
        }
        $missing=array_values(array_diff($required,array_keys($seen)));
        $matched=!$unknown&&!$missing&&!$changed;
        return ['state'=>$matched?'ORIGINAL312_DIRECT_READS_MATCHED_OBSERVED':'ORIGINAL312_DIRECT_READS_MISMATCH_HOLD',
            'observed_roles'=>array_keys($seen),'changed_roles'=>array_keys($changed),'missing_roles'=>$missing,
            'unknown_reads'=>$unknown,'direct_reads_matched'=>$matched,
            'indirect_dependencies_bound'=>false,'transaction_bound'=>false,'authorizing'=>false];
    }
    private static function plain_value($value,int &$budget,int $depth):bool {
        if(--$budget<0||$depth>32)return false;
        if(!is_array($value))return $value===null||is_scalar($value);
        foreach($value as $item)if(!self::plain_value($item,$budget,$depth+1))return false;
        return true;
    }
    public static function observe(array $names):array {
        global $wpdb;
        if(!isset($wpdb->options)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$wpdb->options)
            ||!$names||count($names)>32)
            throw new RuntimeException('DATABASE_RECEIPT_OBSERVATION_SCOPE_INVALID');
        foreach($names as $role=>$name){
            if(!is_string($role)||!preg_match('/^[a-z][a-z_]{0,63}$/D',$role)
                ||!is_string($name)||!preg_match('/^[a-z0-9_-]{1,191}$/D',$name))
                throw new RuntimeException('DATABASE_RECEIPT_OBSERVATION_SCOPE_INVALID');
        }
        if(count(array_unique($names))!==count($names))
            throw new RuntimeException('DATABASE_RECEIPT_OBSERVATION_SCOPE_INVALID');
        if(!class_exists('MAD4B_SCP_Database_Topology',false)
            || !class_exists('MAD4B_SCP_Database_Transaction_Guard',false))
            throw new RuntimeException('DATABASE_RECEIPT_ORIGINAL_TOPOLOGY_REQUIRED');
        if(MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)
            throw new RuntimeException('DATABASE_RECEIPT_EXTERNAL_TRANSACTION_DENIED');
        $writer=MAD4B_SCP_Database_Topology::assert_write_ready(true);
        if(is_wp_error($writer))throw new RuntimeException('DATABASE_RECEIPT_WRITER_NOT_READY');
        // One SQL statement, no option filters, unserialization or cache.
        // Include the server/session identity in the statement itself, even
        // when all scoped options are absent. Surrounding probes alone cannot
        // detect a router that changes connection only for this statement.
        $placeholders=implode(',',array_fill(0,count($names),'%s'));
        $sql=$wpdb->prepare("SELECT o.option_name,SHA2(CAST(o.option_value AS BINARY),256) AS value_sha256,o.autoload,CONNECTION_ID() AS receipt_connection_id,DATABASE() AS receipt_database_name,@@hostname AS receipt_server_hostname,@@port AS receipt_server_port,@@read_only AS receipt_server_read_only,@@autocommit AS receipt_autocommit FROM (SELECT 1 AS marker) AS probe LEFT JOIN `{$wpdb->options}` AS o ON o.option_name IN ({$placeholders})",...array_values($names));
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!=='' || !is_array($rows) || !$rows || count($rows)>count($names))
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
                !preg_match('/^[a-f0-9]{64}$/D',$row['value_sha256'])||!in_array($row['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true))
                throw new RuntimeException('DATABASE_RECEIPT_STORAGE_ROW_INVALID');
            $out[$key]=['value_sha256'=>$row['value_sha256'],'autoload'=>$row['autoload']];
        }
        return ['rows'=>$out,'scope_sha256'=>hash('sha256',json_encode($names,JSON_THROW_ON_ERROR)),'cache_used'=>false,'writer_topology_verified'=>true,
            'writer_server_sha256'=>$writer['server_fingerprint'],
            'writer_connection_sha256'=>$writer['connection_fingerprint'],
            'authorizing'=>false,'mutation_performed'=>false];
    }
}
