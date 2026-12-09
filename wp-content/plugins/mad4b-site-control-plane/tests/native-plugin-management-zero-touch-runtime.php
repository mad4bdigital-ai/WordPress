<?php
/**
 * Native WordPress plugin-management hotpath smoke.
 * Isolated PHP 7.4+ test: no DB, WordPress boot, network, file write or mutation.
 */
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
function plugin_dir_path( $file ) { return dirname( (string) $file ) . '/'; }
function is_admin() { return true; }
/** WordPress loads its hook API before active plugins. Record registrations,
 * but never dispatch provider callbacks or simulate an authenticated request. */
$GLOBALS['mad4b_fixture_hooks'] = array();
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['mad4b_fixture_hooks'][$hook][] = array( $callback, $priority, $accepted_args );
    return true;
}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
    return add_filter( $hook, $callback, $priority, $accepted_args );
}
function has_filter( $hook, $callback = false ) {
    foreach ( $GLOBALS['mad4b_fixture_hooks'][$hook] ?? array() as $entry ) {
        if ( false === $callback ) return true;
        if ( $entry[0] === $callback ) return $entry[1];
    }
    return false;
}
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }

$GLOBALS['mad4b_deactivation_hook_registered'] = false;
function register_deactivation_hook( $file, $callback ) {
    $GLOBALS['mad4b_deactivation_hook_registered'] = is_callable( $callback );
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = array( 'tab' => 'upload' );
$_POST = array();
$_REQUEST = $_GET;
$GLOBALS['pagenow'] = 'plugin-install.php';

require dirname( __DIR__ ) . '/mad4b-site-control-plane.php';

function native_hotpath_expect( $ok, $message ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
native_hotpath_expect( defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' )
    && 'wordpress_plugin_management_read' === MAD4B_SCP_EARLY_ZERO_TOUCH_REASON,
    'Plugin-install GET must terminate before full Control Plane bootstrap' );
native_hotpath_expect( ! class_exists( 'MAD4B_SCP_Plugin', false ),
    'Native plugin-install GET unexpectedly parsed the heavy main plugin class' );
native_hotpath_expect( $GLOBALS['mad4b_deactivation_hook_registered'],
    'Read-only fastpath must retain native deactivation hook' );
native_hotpath_expect( in_array(
    array( array( 'MAD4B_SCP_AI_Only_Early_Auth_Guard', 'authenticate' ), 1, 3 ),
    $GLOBALS['mad4b_fixture_hooks']['wp_authenticate_application_password_errors'] ?? array(), true ),
    'Read-only fastpath must retain the original managed AI credential fence' );
native_hotpath_expect( -1000 === has_filter( 'rest_pre_dispatch', array( 'MAD4B_SCP_Private_Operations_Boundary', 'rest' ) ),
    'Read-only fastpath must retain the private operations REST boundary' );
native_hotpath_expect( 10 === has_filter( 'admin_menu', array( 'MAD4B_SCP_Native_Plugin_Admin_Menu', 'register_menu' ) ),
    'Read-only fastpath must retain native admin navigation' );
native_hotpath_expect( 9 === has_filter( 'wp_abilities_api_init', array( 'MAD4B_SCP_Fluent_Native_Abilities', 'abilities' ) ),
    'Read-only fastpath must retain original Fluent registration' );

$source = file_get_contents( dirname( __DIR__ ) . '/mad4b-site-control-plane.php' );
native_hotpath_expect( is_string( $source )
    && false !== strpos( $source, "in_array( \$mad4b_native_plugin_method, array( 'GET', 'HEAD' ), true )" )
    && false !== strpos( $source, "! \$mad4b_native_plugin_has_action" )
    && false !== strpos( $source, "array_key_exists( 'action', \$_REQUEST )" )
    && false !== strpos( $source, "array( 'plugin-install.php', 'plugins.php', 'update-core.php' )" )
    && false !== strpos( $source, "register_activation_hook( __FILE__, array( 'MAD4B_SCP_Plugin', 'activate' ) );" ),
    'Mutation request and native activation declarations must remain in full bootstrap' );
// Schema lifecycle: ordinary GET/HEAD must return before admin capability,
// database table scans, dbDelta, maintenance locks or provider repair.
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-schema-lifecycle.php';
MAD4B_SCP_Schema_Lifecycle::maybe_reconcile_admin_lifecycle();
$_SERVER['REQUEST_METHOD'] = 'HEAD';
MAD4B_SCP_Schema_Lifecycle::maybe_reconcile_admin_lifecycle();
native_hotpath_expect( ! defined( 'MAD4B_SCP_SCHEMA_REPAIR_EXECUTED' ),
    'Native admin read must not initiate schema lifecycle repair' );
// Staging activation seed continuation: isolated native fixture, no real DB,
// network, WordPress install, cron dispatch or persistent mutation.
$GLOBALS['mad4b_activation_result'] = array( 'scheduled' => true, 'state' => 'pending_safe_phases' );
$GLOBALS['mad4b_seed_bootstrap_calls'] = 0;
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['fixture_options'] = array();
$GLOBALS['fixture_calls'] = array( 'audit' => 0, 'crypto' => 0, 'queue' => 0, 'completion' => 0 );
$GLOBALS['fixture_phase'] = 'ready';
function get_option( $key, $default = false ) { return $GLOBALS['fixture_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = false ) {
    if ( 'mad4b_scp_schema_lifecycle_v1' === $key ) {
        ++$GLOBALS['fixture_calls']['completion'];
        if ( 'readback' === $GLOBALS['fixture_phase'] ) return false;
    }
    $GLOBALS['fixture_options'][$key] = $value;
    return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = false ) { return update_option( $key, $value, $autoload ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $v ) ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_clear_scheduled_hook( $hook ) {}
function wp_schedule_single_event( $when, $hook ) { return true; }
class MAD4B_SCP_Staging_OAuth_Autoconfig { public static function bootstrap() {} }
class MAD4B_SCP_Skill_Autoconfig { public static function bootstrap() {} }
class MAD4B_SCP_Staging_Write_Authority { public static function bootstrap() {} }
class MAD4B_SCP_Schema {
    const VERSION = 42;
    const MIGRATION_ID = 'fixture';
    public static function install_or_upgrade() { return true; }
    public static function is_ready() { return 'physical' !== $GLOBALS['fixture_phase']; }
    public static function critical_ready() { return self::is_ready(); }
    public static function migration_contract_sha256() { return str_repeat( 'a', 64 ); }
}
class MAD4B_SCP_Audit {
    const LEGACY_OPTION = 'mad4b_test_audit_option';
    public static function ensure_head_initialized() {
        ++$GLOBALS['fixture_calls']['audit'];
        return 'audit' === $GLOBALS['fixture_phase'] ? new WP_Error( 'fixture_audit' ) : true;
    }
}
class MAD4B_SCP_Crypto_Profile {
    public static function default_profile( $purpose ) { return 'fixture'; }
    public static function provision_for_lifecycle( $profile ) {
        ++$GLOBALS['fixture_calls']['crypto'];
        return 'crypto' === $GLOBALS['fixture_phase'] ? new WP_Error( 'fixture_crypto' ) : true;
    }
}
class MAD4B_SCP_Skill_Seeder {
    public static function bootstrap() { $GLOBALS['mad4b_seed_bootstrap_calls']++; return array( 'state' => 'ready' ); }
}
class MAD4B_SCP_Runtime_Convergence {
    public static function mark_activation_pending() { ++$GLOBALS['fixture_calls']['queue']; return $GLOBALS['mad4b_activation_result']; }
}
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-plugin.php';
MAD4B_SCP_Plugin::activate();
native_hotpath_expect( 0 === $GLOBALS['mad4b_seed_bootstrap_calls'],
    'Queued exact Staging convergence must defer expensive inline Skill seeding' );
$GLOBALS['mad4b_activation_result'] = array( 'scheduled' => false, 'state' => 'pending_manual_resume' );
MAD4B_SCP_Plugin::activate();
native_hotpath_expect( 1 === $GLOBALS['mad4b_seed_bootstrap_calls'],
    'Failed scheduled continuation must retain fail-closed inline Skill bootstrap' );
$GLOBALS['mad4b_activation_result'] = array( 'scheduled' => true, 'state' => 'self_update_checkpoint_preserved' );
MAD4B_SCP_Plugin::activate();
native_hotpath_expect( 2 === $GLOBALS['mad4b_seed_bootstrap_calls'],
    'Unrelated self-update checkpoint must not be treated as an activation seed receipt' );
$GLOBALS['mad4b_activation_result'] = array( 'scheduled' => false, 'state' => 'observe_only_non_staging' );
MAD4B_SCP_Plugin::activate();
native_hotpath_expect( 3 === $GLOBALS['mad4b_seed_bootstrap_calls'],
    'Non-Staging activation must preserve original inline Skill seeding' );
native_hotpath_expect( $GLOBALS['fixture_calls'] === array( 'audit' => 4, 'crypto' => 4, 'queue' => 4, 'completion' => 1 ),
    'Each activation prepares storage once; exact completed marker is reused' );
echo "PASS: native wp-admin zero-touch plus Staging scheduled-seed activation/fallback\n";
// Failures are local fixture values; no real WordPress tables or keys exist.
$schema_error = new ReflectionProperty( MAD4B_SCP_Plugin::class, 'schema_error' );
if ( PHP_VERSION_ID < 80100 ) $schema_error->setAccessible( true );
foreach ( array( 'audit' => 'fixture_audit', 'crypto' => 'fixture_crypto', 'physical' => 'mad4b_schema_lifecycle_physical_readback_failed', 'readback' => 'mad4b_schema_lifecycle_completion_readback_failed' ) as $phase => $code ) {
    $schema_error->setValue( null, null );
    $GLOBALS['fixture_phase'] = $phase;
    unset( $GLOBALS['fixture_options'][MAD4B_SCP_Schema_Lifecycle::STATE_OPTION] );
    MAD4B_SCP_Plugin::activate();
    $error = $schema_error->getValue();
    native_hotpath_expect( is_wp_error( $error ) && $error->get_error_code() === $code, 'Original lifecycle failure must survive: ' . $phase );
    native_hotpath_expect( 4 === $GLOBALS['fixture_calls']['queue'] && 3 === $GLOBALS['mad4b_seed_bootstrap_calls'], 'Failed completion must not start further phases: ' . $phase );
}
echo "PASS: one activation storage preparation and four failure propagation cases\n";

