<?php
/** Shared transaction mechanics for the isolated fixture, not a live executor. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mad4b-original313-atomic-transaction-lifecycle.php';
require_once __DIR__.'/class-mad4b-original313-recovery-coordinator.php';
final class MAD4B_Fixture_Native_Transaction {
    private static function scope():void {
        global $wpdb;
        if(PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture'
            ||$wpdb->options!=='fixture_options'||DB_HOST!=='localhost:/fixture-socket/db.sock'
            ||file_exists(ABSPATH.'wp-config.php')||!file_exists('/fixture-socket/db.sock'))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
    }
    use MAD4B_Original313_Atomic_Transaction_Lifecycle_V1;
    use MAD4B_Original313_Recovery_Coordinator_V1;
    public static function coordinate(string $directory,array $proof,string $phase,array $names,array $plan,callable $dispatch):array {
        self::scope();
        if(!in_array($directory,['/fixture-journal/production','/fixture-journal/staging'],true))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
        return self::journaled_recovery_attempt($directory,$proof,$phase,$names,$plan,$dispatch);
    }
    public static function review_linked_journal(string $directory,array $proof,array $job,string $phase,string $digest):array {
        self::scope();
        if(!in_array($directory,['/fixture-journal/production','/fixture-journal/staging'],true))
            throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
        return self::review_pinned_linked_recovery($directory,$proof,$job,$phase,$digest);
    }
    public static function repair_cache(array $names,array $review,string $writer):array {
        self::scope();
        return self::reconcile_receipt_cache($names,$review,$writer);
    }

    public static function rows(mysqli $db,array $names,bool $lock=false):array {
        self::scope();
        return self::atomic_rows($db,$names,$lock);
    }
    public static function apply(mysqli $db,array $names,array $before,array $after,?callable $after_row=null):void {
        self::scope();
        self::atomic_apply($db,$names,$before,$after,$after_row);
    }
    public static function run(array $names,array $expected,callable $transition,bool $simulate_lost_commit_response=false,bool $simulate_commit_not_sent=false):string {
        self::scope();
        $guard=MAD4B_SCP_Database_Transaction_Guard::class;
        $topology=MAD4B_SCP_Database_Topology::class;
        if($guard::assert_no_external_transaction()!==true||is_wp_error($writer=$topology::assert_write_ready(true)))
            throw new RuntimeException('FIXTURE_WRITER_NOT_READY');
        $db=($simulate_lost_commit_response||$simulate_commit_not_sent)
            ?new class('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock') extends mysqli {
                public bool $send_commit=true;
                public function commit(int $flags=0,?string $name=null):bool {
                    if(!$this->send_commit)return false;
                    if(!parent::commit($flags,$name))return false;
                    // Real DB commit succeeded, simulate missing acknowledgement.
                    return false;
                }
            }
            :new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
        try{
            if($simulate_commit_not_sent)$db->send_commit=false;
            if(!$db->set_charset('utf8mb4'))throw new RuntimeException('FIXTURE_CHARSET_FAILED');
            // Lab owns this disposable server and grant state; not live authority.
            return self::atomic_run($db,$writer,$names,$expected,
                static fn($storage)=>$storage['direct_global_trigger_grant_observed']===true,$transition);
        }finally{$db->close();}
    }
}
