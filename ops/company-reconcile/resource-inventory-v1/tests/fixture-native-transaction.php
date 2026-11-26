<?php
/** Shared transaction mechanics for the isolated fixture, not a live executor. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-locked-storage-review.php';
final class MAD4B_Fixture_Native_Transaction {
    private const SESSION_SQL='SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac';
    private static function scope():void {
        global $wpdb;
        if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'
            ||$wpdb->options!=='fixture_options'||DB_HOST!=='localhost:/fixture-socket/db.sock'
            ||file_exists(ABSPATH.'wp-config.php')||!file_exists('/fixture-socket/db.sock'))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
    }
    public static function rows(mysqli $db,array $names,bool $lock=false):array {
        self::scope();
        if(!$names||count($names)>16||count(array_unique(array_values($names)))!==count($names))
            throw new RuntimeException('FIXTURE_ROW_SCOPE_INVALID');
        foreach($names as $name)
            if(!is_string($name)||!preg_match('/^[a-z0-9_]{1,191}$/D',$name))
                throw new RuntimeException('FIXTURE_ROW_NAME_INVALID');
        // A single deterministic physical-key ordering, regardless of resource.
        $ordered=$names;asort($ordered,SORT_STRING);$observed=[];
        foreach($ordered as $k=>$name){
            $st=$db->prepare('SELECT option_value,autoload FROM fixture_options WHERE option_name=?'.($lock?' FOR UPDATE':''));
            try{
                if(!$st->bind_param('s',$name)||!$st->execute()||!$st->bind_result($v,$a))
                    throw new RuntimeException('FIXTURE_ROW_READ_FAILED');
                $found=$st->fetch();
                if($found===false)throw new RuntimeException('FIXTURE_ROW_READ_FAILED');
                $observed[$k]=$found===true?['bytes'=>$v,'autoload'=>$a]:null;
            }finally{$st->close();}
        }
        $out=[];foreach($names as $k=>$name)$out[$k]=$observed[$k];
        return $out;
    }
    /** Same exact row transition for both receipt families. Fixture scope only. */
    public static function apply(mysqli $db,array $names,array $before,array $after,?callable $after_row=null):void {
        self::scope();
        if($db->query('SELECT @@in_transaction')->fetch_row()[0]!=1)
            throw new RuntimeException('FIXTURE_ATOMIC_TRANSACTION_REQUIRED');
        if(array_keys($names)!==array_keys($before)||array_keys($names)!==array_keys($after)
            ||self::rows($db,$names,true)!==$before)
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
                $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
                $st->bind_param('ss',$name,$new['bytes']);
            }else{
                if($old['autoload']!==$new['autoload'])throw new RuntimeException('FIXTURE_ATOMIC_AUTOLOAD_CHANGED');
                $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ? AND BINARY autoload=BINARY ?');
                $st->bind_param('ssss',$new['bytes'],$name,$old['bytes'],$old['autoload']);
            }
            try{
                if(!$st->execute()||$st->affected_rows!==1)throw new RuntimeException('FIXTURE_CAS_FAILED');
            }finally{$st->close();}
            if($after_row!==null)$after_row($role);
        }
    }
    public static function run(array $names,array $expected,callable $transition):string {
        self::scope();
        $guard=MAD4B_SCP_Database_Transaction_Guard::class;
        $topology=MAD4B_SCP_Database_Topology::class;
        if($guard::assert_no_external_transaction()!==true||is_wp_error($writer=$topology::assert_write_ready(true)))
            throw new RuntimeException('FIXTURE_WRITER_NOT_READY');
        $db=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
        try{
            $db->set_charset('utf8mb4');
            $session=$db->query(self::SESSION_SQL)->fetch_assoc();
            if($session['db']!==$writer['database_name']||$session['host']!==$writer['server_hostname']
                ||(int)$session['port']!==$writer['server_port']||(int)$session['ro']!==0||(int)$session['ac']!==1)
                throw new RuntimeException('FIXTURE_WRITER_MISMATCH');
            $engine=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fixture_options'")->fetch_row();
            if(($engine[0]??null)!=='InnoDB')throw new RuntimeException('FIXTURE_STORAGE_NOT_TRANSACTIONAL');
            if(!$db->begin_transaction())throw new RuntimeException('FIXTURE_BEGIN_FAILED');
            $committing=false;
            try{
                $rows=self::rows($db,$names,true);
                $storage=MAD4B_Original313_Locked_Storage_Review_V1::observe($db,'fixture_options');
                // The lab owns this disposable server and its grant state.
                // This condition is not an operational authority check.
                if($storage['state']!=='LOCKED_STORAGE_SHAPE_MATCHED'||!$storage['direct_global_trigger_grant_observed'])
                    throw new RuntimeException('FIXTURE_LOCKED_STORAGE_NOT_QUALIFIED');
                $state=$transition($db,$rows);
                if(!in_array($state,['ALREADY_MATCHED','EXACT_PREIMAGE'],true))
                    throw new RuntimeException('FIXTURE_TRANSITION_RESULT_INVALID');
                if(self::rows($db,$names,true)!==$expected)
                    throw new RuntimeException('FIXTURE_TRANSACTION_POSTIMAGE_MISMATCH');
                if($db->query(self::SESSION_SQL)->fetch_assoc()!==$session)
                    throw new RuntimeException('FIXTURE_WRITER_CHANGED');
                if($db->query('SELECT @@in_transaction')->fetch_row()[0]!=1)
                    throw new RuntimeException('FIXTURE_TRANSACTION_NOT_ACTIVE');
                $committing=true;
                if(!$db->commit())throw new RuntimeException('FIXTURE_COMMIT_UNCONFIRMED');
                if($db->query(self::SESSION_SQL)->fetch_assoc()!==$session
                    ||$db->query('SELECT @@in_transaction')->fetch_row()[0]!=0)
                    throw new RuntimeException('FIXTURE_RELEASE_UNCONFIRMED');
                return $state==='ALREADY_MATCHED'?'ALREADY_MATCHED':'COMMITTED';
            }catch(Throwable $e){
                if($committing)throw new RuntimeException('FIXTURE_COMMIT_UNCERTAIN_RECONCILE',0,$e);
                $db->rollback();throw $e;
            }
        }finally{$db->close();}
    }
}
