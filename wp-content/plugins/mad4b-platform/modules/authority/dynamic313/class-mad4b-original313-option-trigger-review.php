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
        // Positive metadata evidence only; neither an empty result nor an
        // inactive role is proof of complete effective privilege visibility.
        $direct=['global'=>false,'database'=>false,'table'=>false];
        $account_result=$db->query('SELECT CURRENT_USER(),CURRENT_ROLE()');
        if(!$account_result)throw new RuntimeException('OPTION_TRIGGER_GRANT_METADATA_UNAVAILABLE');
        $account_row=$account_result->fetch_row();$account_result->free();
        $account=$account_row[0]??null;$role=$account_row[1]??null;
        if(is_string($account)&&preg_match('/^([A-Za-z0-9_.-]+)@([A-Za-z0-9_.:%-]+)$/D',$account,$m)){
            $grantee="'".$m[1]."'@'".$m[2]."'";
            foreach([
                'global'=>"SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=? AND PRIVILEGE_TYPE='TRIGGER'",
                'database'=>"SELECT COUNT(*) FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA=DATABASE() AND PRIVILEGE_TYPE='TRIGGER'",
                'table'=>"SELECT COUNT(*) FROM information_schema.TABLE_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND PRIVILEGE_TYPE='TRIGGER'"
            ] as $level=>$sql){
                $q=$db->prepare($sql);
                if(!$q)throw new RuntimeException('OPTION_TRIGGER_GRANT_METADATA_UNAVAILABLE');
                try{
                    $bound=$level==='table'?$q->bind_param('ss',$grantee,$table):$q->bind_param('s',$grantee);
                    if(!$bound||!$q->execute()||!$q->bind_result($grants)||$q->fetch()!==true)
                        throw new RuntimeException('OPTION_TRIGGER_GRANT_METADATA_UNAVAILABLE');
                    $direct[$level]=(int)$grants>0;
                }finally{$q->close();}
            }
        }
        $enabled_roles=null;
        // MariaDB exposes the enabled role closure, including nested roles.
        // Other database engines are not silently treated as equivalent.
        if(stripos($db->server_info,'MariaDB')!==false){
            $r=$db->query('SELECT COUNT(*) FROM information_schema.ENABLED_ROLES WHERE ROLE_NAME IS NOT NULL');
            if($r){$roles=$r->fetch_row();$r->free();$enabled_roles=(int)$roles[0];}
        }
        $account_result=$db->query('SELECT CURRENT_USER(),CURRENT_ROLE()');
        if(!$account_result)throw new RuntimeException('OPTION_TRIGGER_GRANT_METADATA_UNAVAILABLE');
        $after_account=$account_result->fetch_row();$account_result->free();
        if($after_account!==$account_row)throw new RuntimeException('OPTION_TRIGGER_ACCOUNT_CHANGED');
        if($identity()!==$before)throw new RuntimeException('OPTION_TRIGGER_SESSION_CHANGED');
        // Metadata visibility depends on effective privileges, including roles.
        // Zero visible triggers is not proof that the table has no triggers.
        return ['state'=>(int)$count>0?'VISIBLE_TRIGGERS_PRESENT':'TRIGGER_VISIBILITY_UNPROVEN',
            'visible_trigger_count'=>(int)$count,'direct_table_trigger_grant_observed'=>$direct['table'],
            'direct_global_trigger_grant_observed'=>$direct['global'],
            'direct_database_trigger_grant_observed'=>$direct['database'],
            'active_role_observed'=>is_string($role)&&$role!==''&&strtoupper($role)!=='NONE',
            'enabled_role_count'=>$enabled_roles,
            'trigger_visibility_complete'=>false,
            'trigger_policy_verified'=>false,'authorizing'=>false,'mutation_performed'=>false];
    }
}
