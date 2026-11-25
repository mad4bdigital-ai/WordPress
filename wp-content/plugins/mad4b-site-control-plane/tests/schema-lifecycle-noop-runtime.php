<?php
/** Offline regression for an already-applied schema and original scheduled lifecycle. */
define( 'ABSPATH', __DIR__ );
define( 'MAD4B_SCP_VERSION', 'fixture' );
class MAD4B_SCP_Schema {
    const VERSION = 42;
    const MIGRATION_ID = 'fixture-migration';
    public static $ready = true;
    public static function is_ready() { return self::$ready; }
    public static function migration_contract_sha256() { return str_repeat( 'a', 64 ); }
}
class MAD4B_SCP_Runtime_Convergence {
    public static function restart_grace_status() {
        ++$GLOBALS['grace_reads'];
        return array( 'active' => true, 'resume_not_before' => time() + 60 );
    }
}
function get_option( $key, $default = false ) { return $GLOBALS['state'] ?? $default; }
function absint( $value ) { return abs( (int) $value ); }
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_single_event( $when, $hook ) { ++$GLOBALS['scheduled']; return true; }
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-schema-lifecycle.php';
function check( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); }
$GLOBALS['grace_reads'] = $GLOBALS['scheduled'] = 0;
$GLOBALS['state'] = array( 'applied_package_identity' => MAD4B_SCP_Schema_Lifecycle::package_identity() );
MAD4B_SCP_Schema_Lifecycle::reconcile_scheduled();
check( 0 === $GLOBALS['grace_reads'] && 0 === $GLOBALS['scheduled'], 'Already-applied schema unnecessarily rescheduled' );
MAD4B_SCP_Schema::$ready = false;
MAD4B_SCP_Schema_Lifecycle::reconcile_scheduled();
check( 1 === $GLOBALS['grace_reads'] && 1 === $GLOBALS['scheduled'], 'Incomplete schema bypassed original restart grace' );
MAD4B_SCP_Schema::$ready = true;
$GLOBALS['state']['applied_package_identity'] = str_repeat( 'b', 64 );
MAD4B_SCP_Schema_Lifecycle::reconcile_scheduled();
check( 2 === $GLOBALS['grace_reads'] && 2 === $GLOBALS['scheduled'], 'Changed schema identity bypassed original restart grace' );
echo "PASS applied schema no-op; missing and changed schema preserve restart grace\n";
