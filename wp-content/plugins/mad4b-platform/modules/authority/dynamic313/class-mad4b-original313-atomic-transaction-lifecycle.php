<?php
/** Internal lifecycle; no registered executor or authority. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-atomic-option-mechanics.php';
require_once __DIR__.'/class-mad4b-original313-locked-storage-review.php';
trait MAD4B_Original313_Atomic_Transaction_Lifecycle_V1 {
    use MAD4B_Original313_Atomic_Option_Mechanics_V1;
    private static function atomic_identity(mysqli $db):array {
        $r=$db->query('SELECT CONNECTION_ID() AS id,DATABASE() AS db,@@hostname AS host,@@port AS port,@@server_id AS sid,VERSION() AS version,@@read_only AS ro,@@autocommit AS ac');
        if(!$r)throw new RuntimeException('ORIGINAL313_TRANSACTION_IDENTITY_UNAVAILABLE');
        $row=$r->fetch_assoc();$r->free();
        if(!is_array($row)||(int)$row['id']<1)
            throw new RuntimeException('ORIGINAL313_TRANSACTION_IDENTITY_UNAVAILABLE');
        return $row;
    }
    /** Consuming adapter must own the connection and validate original operation authority.
     * Policy and transition are internal trusted call sites, not user input.
     * No automatic retry; once COMMIT is attempted, reconcile independently.
     */
    private static function atomic_run(mysqli $db,array $writer,array $names,array $expected,callable $policy,callable $transition):string {
        global $wpdb;
        $session=self::atomic_identity($db);
        if($session['db']!==$writer['database_name']||$session['host']!==$writer['server_hostname']
            ||(int)$session['port']!==(int)$writer['server_port']||(int)$session['ro']!==0||(int)$session['ac']!==1
            ||(int)$session['id']===(int)$writer['connection_id']||self::atomic_transaction_active($db))
            throw new RuntimeException('FIXTURE_WRITER_MISMATCH');
        // Absent option names must be protected against concurrent insertions.
        // The current native MariaDB adapter requires repeatable-read gap locks.
        $r=$db->query('SELECT @@tx_isolation');
        if(!$r)throw new RuntimeException('ORIGINAL313_TRANSACTION_ISOLATION_UNAVAILABLE');
        $isolation=$r->fetch_row();$r->free();
        if(($isolation[0]??null)!=='REPEATABLE-READ')
            throw new RuntimeException('ORIGINAL313_TRANSACTION_ISOLATION_NOT_QUALIFIED');
        if(!$db->begin_transaction())throw new RuntimeException('FIXTURE_BEGIN_FAILED');
        $committing=false;
        try{
            $rows=self::atomic_rows($db,$names,true);
            $storage=MAD4B_Original313_Locked_Storage_Review_V1::observe($db,$wpdb->options);
            if($storage['state']!=='LOCKED_STORAGE_SHAPE_MATCHED'||$policy($storage)!==true)
                throw new RuntimeException('FIXTURE_LOCKED_STORAGE_NOT_QUALIFIED');
            $state=$transition($db,$rows);
            if(!in_array($state,['ALREADY_MATCHED','EXACT_PREIMAGE'],true))
                throw new RuntimeException('FIXTURE_TRANSITION_RESULT_INVALID');
            if(self::atomic_rows($db,$names,true)!==$expected)
                throw new RuntimeException('FIXTURE_TRANSACTION_POSTIMAGE_MISMATCH');
            if(self::atomic_identity($db)!==$session||!self::atomic_transaction_active($db))
                throw new RuntimeException('FIXTURE_WRITER_CHANGED');
            $committing=true;
            if(!$db->commit())throw new RuntimeException('FIXTURE_COMMIT_UNCONFIRMED');
            if(self::atomic_identity($db)!==$session||self::atomic_transaction_active($db))
                throw new RuntimeException('FIXTURE_RELEASE_UNCONFIRMED');
            return $state==='ALREADY_MATCHED'?'ALREADY_MATCHED':'COMMITTED';
        }catch(Throwable $e){
            if($committing)throw new RuntimeException('FIXTURE_COMMIT_UNCERTAIN_RECONCILE');
            try{
                if(self::atomic_identity($db)!==$session||!self::atomic_transaction_active($db)
                    ||!$db->rollback()||self::atomic_identity($db)!==$session||self::atomic_transaction_active($db))
                    throw new RuntimeException('ORIGINAL313_ROLLBACK_UNCONFIRMED');
            }catch(Throwable $ignored){
                throw new RuntimeException('ORIGINAL313_ROLLBACK_UNCONFIRMED');
            }
            throw $e;
        }
    }
}
