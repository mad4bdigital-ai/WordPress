<?php
/** Shared transaction mechanics for the isolated fixture, not a live executor. */
defined('ABSPATH') || exit;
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
                $st->bind_param('s',$name);$st->execute();$st->bind_result($v,$a);
                $observed[$k]=$st->fetch()===true?['bytes'=>$v,'autoload'=>$a]:null;
            }finally{$st->close();}
        }
        $out=[];foreach($names as $k=>$name)$out[$k]=$observed[$k];
        return $out;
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
            $db->begin_transaction();$committing=false;
            try{
                $state=$transition($db,self::rows($db,$names,true));
                if(!in_array($state,['ALREADY_MATCHED','EXACT_PREIMAGE'],true))
                    throw new RuntimeException('FIXTURE_TRANSITION_RESULT_INVALID');
                if(self::rows($db,$names,true)!==$expected)
                    throw new RuntimeException('FIXTURE_TRANSACTION_POSTIMAGE_MISMATCH');
                if($db->query(self::SESSION_SQL)->fetch_assoc()!==$session)
                    throw new RuntimeException('FIXTURE_WRITER_CHANGED');
                $committing=true;$db->commit();
                return $state==='ALREADY_MATCHED'?'ALREADY_MATCHED':'COMMITTED';
            }catch(Throwable $e){
                if($committing)throw new RuntimeException('FIXTURE_COMMIT_UNCERTAIN_RECONCILE',0,$e);
                $db->rollback();throw $e;
            }
        }finally{$db->close();}
    }
}
