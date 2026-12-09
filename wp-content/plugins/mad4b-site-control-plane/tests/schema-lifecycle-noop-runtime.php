<?php
/** Offline regression for an already-applied schema and original scheduled lifecycle. */
define( 'ABSPATH', __DIR__ );
define( 'MAD4B_SCP_VERSION', $argv[1] ?? '0.4.147' );
class MAD4B_SCP_Schema {
    const VERSION = 42;
    const MIGRATION_ID = 'fixture-migration';
    public static $ready = true;
    public static function is_ready() { return self::$ready; }
    public static function critical_ready() { return self::$ready; }
    public static $migration_digest = '';
    public static function migration_contract_sha256() { return self::$migration_digest ?: str_repeat( 'a', 64 ); }
}
class MAD4B_SCP_Runtime_Convergence {
    public static function restart_grace_status() {
        ++$GLOBALS['grace_reads'];
        return array( 'active' => true, 'resume_not_before' => time() + 60 );
    }
}
class WP_Error { public function __construct( $code, $message = '' ) {} }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['state'] ?? $default; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $value ) ); }
function update_option( $key, $value, $autoload = false ) {
    ++$GLOBALS['writes'];
    if ( ! empty( $GLOBALS['deny_write'] ) ) return false;
    $GLOBALS['state'] = $value;
    return true;
}
function wp_clear_scheduled_hook( $hook ) { ++$GLOBALS['clears']; }
function wp_get_environment_type() { return $GLOBALS['environment']; }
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

$GLOBALS['writes'] = $GLOBALS['clears'] = 0;
foreach ( array( 'production', 'staging', 'development', 'local' ) as $environment ) {
    $GLOBALS['environment'] = $environment;
    $GLOBALS['state'] = array();
    $GLOBALS['deny_write'] = false;
    check( true === MAD4B_SCP_Schema_Lifecycle::mark_current_package_applied( 'fixture' ), 'Completion readback: ' . $environment );
    $state = $GLOBALS['state'];
    $writes = $GLOBALS['writes'];
    check( true === MAD4B_SCP_Schema_Lifecycle::mark_current_package_applied( 'fixture' ), 'Repeated completion: ' . $environment );
    check( $writes === $GLOBALS['writes'] && $state === $GLOBALS['state'], 'No repeated metadata writes: ' . $environment );
    $GLOBALS['state']['state'] = 'crypto_blocked';
    check( MAD4B_SCP_Schema_Lifecycle::needs_reconciliation(), 'Previous identity cannot mask failed phase: ' . $environment );
    $GLOBALS['deny_write'] = true;
    $clears = $GLOBALS['clears'];
    check( false === MAD4B_SCP_Schema_Lifecycle::mark_current_package_applied( 'fixture' ), 'Failed persistence detected: ' . $environment );
    check( $clears === $GLOBALS['clears'], 'Failed persistence preserves scheduled hook: ' . $environment );
    $GLOBALS['deny_write'] = false;
    MAD4B_SCP_Schema::$ready = false;
    check( false === MAD4B_SCP_Schema_Lifecycle::mark_current_package_applied( 'fixture' ), 'Physical readiness remains required: ' . $environment );
    MAD4B_SCP_Schema::$ready = true;
}
echo "Environment-neutral schema completion: PASS (28 assertions)\n";
// Cross-version subprocesses emit the same key; the shell/CI contract
// compares the results for two different plugin release constants.
$stable = MAD4B_SCP_Schema_Lifecycle::package_identity();
$identity = new ReflectionProperty( MAD4B_SCP_Schema_Lifecycle::class, 'package_identity' );
if ( PHP_VERSION_ID < 80100 ) $identity->setAccessible( true );
$identity->setValue( null, '' );
MAD4B_SCP_Schema::$migration_digest = str_repeat( 'c', 64 );
check( $stable !== MAD4B_SCP_Schema_Lifecycle::package_identity(), 'Changed migration contract must invalidate applied marker' );
check( MAD4B_SCP_Schema_Lifecycle::needs_reconciliation(), 'Changed migration contract requires reconciliation' );
echo "SCHEMA_CONTRACT_IDENTITY=" . $stable . "\n";
echo "Migration contract change: PASS\n";
