<?php
/** Internal atomic option primitives. No hook, public executor, or authorization.
 * The consuming typed adapter owns authority, session, rollback and commit.
 */
defined('ABSPATH') || exit;
trait MAD4B_Original313_Atomic_Option_Mechanics_V1 {
    private static function atomic_table():string {
        global $wpdb;
        if(!isset($wpdb->options)||!is_string($wpdb->options)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$wpdb->options))
            throw new RuntimeException('ORIGINAL313_ATOMIC_TABLE_SCOPE_INVALID');
        return '`'.$wpdb->options.'`';
    }
    private static function atomic_transaction_active(mysqli $db):bool {
        $r=$db->query('SELECT @@in_transaction');
        if(!$r)throw new RuntimeException('ORIGINAL313_ATOMIC_SESSION_UNAVAILABLE');
        $row=$r->fetch_row();$r->free();
        return is_array($row)&&(string)$row[0]==='1';
    }
    private static function atomic_rows(mysqli $db,array $names,bool $lock=false):array {
        $table=self::atomic_table();
        if($lock&&!self::atomic_transaction_active($db))throw new RuntimeException('FIXTURE_ATOMIC_TRANSACTION_REQUIRED');
        if(!$names||count($names)>32||count(array_unique(array_values($names)))!==count($names))
            throw new RuntimeException('FIXTURE_ROW_SCOPE_INVALID');
        foreach($names as $name)
            if(!is_string($name)||!preg_match('/^[a-z0-9_-]{1,191}$/D',$name))
                throw new RuntimeException('FIXTURE_ROW_NAME_INVALID');
        // A single deterministic physical-key ordering, regardless of resource.
        $ordered=$names;asort($ordered,SORT_STRING);$observed=[];$total=0;
        foreach($ordered as $k=>$name){
            $st=$db->prepare('SELECT option_name,IF(OCTET_LENGTH(option_value)<=1048576,option_value,NULL),autoload FROM '. $table .' WHERE option_name=?'.($lock?' FOR UPDATE':''));
            if(!$st)throw new RuntimeException('FIXTURE_ROW_READ_FAILED');
            try{
                if(!$st->bind_param('s',$name)||!$st->execute()||!$st->bind_result($physical,$v,$a))
                    throw new RuntimeException('FIXTURE_ROW_READ_FAILED');
                $found=$st->fetch();
                if($found===false)throw new RuntimeException('FIXTURE_ROW_READ_FAILED');
                if($found===true&&($physical!==$name||!is_string($v)||!is_string($a)))
                    throw new RuntimeException('ORIGINAL313_ATOMIC_ROW_IDENTITY_OR_SIZE_MISMATCH');
                if($found===true&&($total+=strlen($v))>16777216)throw new RuntimeException('ORIGINAL313_ATOMIC_SCOPE_SIZE_EXCEEDED');
                $observed[$k]=$found===true?['bytes'=>$v,'autoload'=>$a]:null;
                if($found===true&&$st->fetch()!==null)throw new RuntimeException('ORIGINAL313_ATOMIC_ROW_IDENTITY_OR_SIZE_MISMATCH');
            }finally{$st->close();}
        }
        $out=[];foreach($names as $k=>$name)$out[$k]=$observed[$k];
        return $out;
    }
    /** Internal storage mechanics. Caller must establish operation authority and locked storage policy. */
    private static function atomic_apply(mysqli $db,array $names,array $before,array $after,?callable $after_row=null):void {
        $table=self::atomic_table();
        if(!self::atomic_transaction_active($db))
            throw new RuntimeException('FIXTURE_ATOMIC_TRANSACTION_REQUIRED');
        if(array_keys($names)!==array_keys($before)||array_keys($names)!==array_keys($after)
            ||self::atomic_rows($db,$names,true)!==$before)
            throw new RuntimeException('FIXTURE_ATOMIC_PREIMAGE_MISMATCH');
        // No delete operation, no arbitrary SQL, no mutation of immutable rows.
        $ordered=$names;asort($ordered,SORT_STRING);
        foreach($ordered as $role=>$name){
            $old=$before[$role];$new=$after[$role];
            if($old===$new)continue;
            if(!is_array($new)||array_keys($new)!==['bytes','autoload']||!is_string($new['bytes'])
                ||strlen($new['bytes'])>1048576||!in_array($new['autoload'],['yes','no','on','off','auto','auto-on','auto-off'],true))
                throw new RuntimeException('FIXTURE_ATOMIC_POSTIMAGE_INVALID');
            if($old===null){
                if($new['autoload']!=='off')throw new RuntimeException('FIXTURE_ATOMIC_APPEND_POLICY_INVALID');
                $st=$db->prepare("INSERT INTO $table(option_name,option_value,autoload) VALUES (?,?,'off')");
                if(!$st)throw new RuntimeException('FIXTURE_CAS_FAILED');
                $bound=$st->bind_param('ss',$name,$new['bytes']);
            }else{
                if($old['autoload']!==$new['autoload'])throw new RuntimeException('FIXTURE_ATOMIC_AUTOLOAD_CHANGED');
                $st=$db->prepare('UPDATE '.$table.' SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ? AND BINARY autoload=BINARY ?');
                if(!$st)throw new RuntimeException('FIXTURE_CAS_FAILED');
                $bound=$st->bind_param('ssss',$new['bytes'],$name,$old['bytes'],$old['autoload']);
            }
            try{
                if(!$bound||!$st->execute()||$st->affected_rows!==1)throw new RuntimeException('FIXTURE_CAS_FAILED');
            }finally{$st->close();}
            if($after_row!==null)$after_row($role);
        }
    }
}
