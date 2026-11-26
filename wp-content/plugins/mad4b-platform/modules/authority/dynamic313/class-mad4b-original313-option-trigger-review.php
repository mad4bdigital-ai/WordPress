<?php
/** Read-only trigger observation on the transaction's current connection. */
defined('ABSPATH') || exit;
final class MAD4B_Original313_Option_Trigger_Review_V1 {
    public static function observe(mysqli $db,string $table):array {
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table))
            throw new RuntimeException('OPTION_TRIGGER_SCOPE_INVALID');
        $identity=static function()use($db){
            $r=$db->query('SELECT CONNECTION_ID() AS cid,DATABASE() AS dbname,@@in_transaction AS active');
            if(!$r)throw new RuntimeException('OPTION_TRIGGER_SESSION_UNAVAILABLE');
            $row=$r->fetch_assoc();$r->free();
            if(!is_array($row)||(string)$row['active']!=='1'||!is_string($row['dbname'])||$row['dbname']==='')
                throw new RuntimeException('OPTION_TRIGGER_TRANSACTION_REQUIRED');
            return $row;
        };
        $before=$identity();
        // Touch the actual table so the transaction retains its metadata lock.
        $r=$db->query('SELECT 1 FROM `'.$table.'` LIMIT 1');
        if(!$r)throw new RuntimeException('OPTION_TRIGGER_TABLE_UNAVAILABLE');
        $r->free();
        $st=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?');
        if(!$st)throw new RuntimeException('OPTION_TRIGGER_METADATA_UNAVAILABLE');
        try{
            if(!$st->bind_param('s',$table)||!$st->execute()||!$st->bind_result($count)||$st->fetch()!==true)
                throw new RuntimeException('OPTION_TRIGGER_METADATA_UNAVAILABLE');
        }finally{$st->close();}
        if($identity()!==$before)throw new RuntimeException('OPTION_TRIGGER_SESSION_CHANGED');
        // Metadata visibility depends on effective privileges, including roles.
        // Zero visible triggers is not proof that the table has no triggers.
        return ['state'=>(int)$count>0?'VISIBLE_TRIGGERS_PRESENT':'TRIGGER_VISIBILITY_UNPROVEN',
            'visible_trigger_count'=>(int)$count,'trigger_visibility_complete'=>false,
            'trigger_policy_verified'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
