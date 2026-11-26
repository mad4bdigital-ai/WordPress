<?php
/** Shared transaction mechanics for the isolated fixture, not a live executor. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-locked-storage-review.php';
require_once __DIR__.'/class-mad4b-original313-atomic-option-mechanics.php';
final class MAD4B_Fixture_Native_Transaction {
    private const SESSION_SQL='SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@read_only AS ro,@@autocommit AS ac';
    private static function scope():void {
        global $wpdb;
        if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'
            ||$wpdb->options!=='fixture_options'||DB_HOST!=='localhost:/fixture-socket/db.sock'
            ||file_exists(ABSPATH.'wp-config.php')||!file_exists('/fixture-socket/db.sock'))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
    }
    use MAD4B_Original313_Atomic_Option_Mechanics_V1;
    public static function rows(mysqli $db,array $names,bool $lock=false):array {
        self::scope();
        return self::atomic_rows($db,$names,$lock);
    }
    public static function apply(mysqli $db,array $names,array $before,array $after,?callable $after_row=null):void {
        self::scope();
        self::atomic_apply($db,$names,$before,$after,$after_row);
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
