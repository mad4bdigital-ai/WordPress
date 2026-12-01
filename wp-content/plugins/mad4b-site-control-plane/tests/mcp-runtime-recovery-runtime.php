<?php
$cases = array( 'authorized', 'transaction_contention', 'transaction_owner_replaced', 'filesystem_lock_busy', 'persistent_cache_stale', 'cli_generic_refresh', 'cron_generic_refresh', 'cli_direct_recovery_denied', 'cron_direct_recovery_denied', 'cron_conflict_auto_recovery', 'cron_conflict_auto_backup_failed', 'convergence_conflict_auto_recovery', 'production_conflict_auto_denied', 'auto_conflict_schedule', 'nonce', 'build', 'capability', 'post', 'production', 'protocol', 'diagnostic', 'integrity', 'source_unverified', 'audit_unavailable', 'audit_failed', 'lease_busy', 'stale_managed', 'unmanaged', 'receipt_managed', 'receipt_foreign_site', 'receipt_audit_failed', 'conflict_authorized', 'conflict_wrong_hash', 'conflict_wrong_confirmation', 'conflict_backup_failed', 'conflict_audit_failed', 'update_schedule', 'renamed_update_schedule', 'profile_schedule', 'cron_busy_retry', 'cron_failure_preserves_receipt', 'cron_schedule_failure' );
if ( ! isset( $argv[1] ) ) {
	foreach ( $cases as $case ) { passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $case ), $code ); if ( $code ) exit( $code ); }
	echo 'mad4b.mcp-runtime-recovery.v1: ' . count( $cases ) . '/' . count( $cases ) . ' PASS' . PHP_EOL; exit;
}
$case = $argv[1];
if ( in_array( $case, array( 'cli_generic_refresh', 'cli_direct_recovery_denied' ), true ) && ! defined( 'WP_CLI' ) ) define( 'WP_CLI', true );
$root = sys_get_temp_dir() . '/mad4b-recovery-' . getmypid();
$GLOBALS['root'] = $root;
$source = dirname( __DIR__ );
define( 'ABSPATH', $root . '/' ); define( 'WP_PLUGIN_DIR', $root . '/plugins' ); define( 'WPMU_PLUGIN_DIR', $root . '/mu' ); define( 'MAD4B_SCP_DIR', $source . '/' ); define( 'MAD4B_SCP_FILE', $source . '/mad4b-site-control-plane.php' );
function check_recovery( $v, $m ) { if ( ! $v ) throw new RuntimeException( $GLOBALS['case'] . ': ' . $m ); }
class WP_Error { private $code; function __construct( $c, $m = '' ) { $this->code=$c; } function get_error_code() { return $this->code; } }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v ) ); }
function sanitize_text_field( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function trailingslashit( $v ) { return rtrim( $v, '/' ) . '/'; }
function wp_normalize_path( $v ) { return str_replace( '\\', '/', $v ); }
function home_url( $p = '' ) { return 'https://staging.fixture.test' . $p; }
function wp_parse_url( $v, $part = -1 ) { return parse_url( $v, $part ); }
function current_user_can( $c ) { return 'capability' !== $GLOBALS['case']; }
function is_admin() { return true; }
function wp_doing_cron() { return in_array( $GLOBALS['case'], array( 'cron_generic_refresh', 'cron_direct_recovery_denied', 'cron_conflict_auto_recovery', 'cron_conflict_auto_backup_failed', 'cron_busy_retry', 'cron_failure_preserves_receipt' ), true ); }
function current_filter() {
	if ( 'cron_direct_recovery_denied' === $GLOBALS['case'] ) return 'foreign_cron_hook';
	if ( in_array( $GLOBALS['case'], array( 'cron_conflict_auto_recovery', 'cron_conflict_auto_backup_failed', 'cron_busy_retry', 'cron_failure_preserves_receipt' ), true ) ) return MAD4B_SCP_MCP_Runtime_Recovery::HOOK;
	return '';
}
function wp_verify_nonce( $v, $action ) { return 'nonce' !== $GLOBALS['case'] && 'valid' === $v; }
function get_option( $k, $default = null ) {
	if ( isset( $GLOBALS['option_cache'] ) && array_key_exists( $k, $GLOBALS['option_cache'] ) ) return $GLOBALS['option_cache'][ $k ];
	return $GLOBALS['options'][ $k ] ?? $default;
}
function wp_cache_delete( $k, $group = '' ) {
	if ( 'options' === $group && isset( $GLOBALS['option_cache'] ) ) {
		if ( 'notoptions' === $k ) unset( $GLOBALS['option_cache']['notoptions'] );
		else unset( $GLOBALS['option_cache'][ $k ] );
	}
	$GLOBALS['cache_delete_calls'] = isset( $GLOBALS['cache_delete_calls'] ) ? $GLOBALS['cache_delete_calls'] + 1 : 1;
	return true;
}
function add_option( $k, $v, $deprecated = '', $autoload = 'yes' ) { if ( array_key_exists( $k, $GLOBALS['options'] ) ) return false; $GLOBALS['options'][ $k ]=$v; return true; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['options'][ $k ]=$v; return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); return true; }
function wp_mkdir_p( $v ) { return mkdir( $v, 0777, true ); }
function plugin_basename( $v ) { return 'mad4b-site-control-plane/mad4b-site-control-plane.php'; }
function wp_next_scheduled( $hook ) { return $GLOBALS['scheduled'][ $hook ] ?? false; }
function wp_schedule_single_event( $when, $hook ) { if ('cron_schedule_failure'===$GLOBALS['case']) return false; $GLOBALS['scheduled'][ $hook ]=$when; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['scheduled'][ $hook ] ); }
class MAD4B_SCP_Site_Profile {
	static function current_environment() { return in_array( $GLOBALS['case'], array( 'production', 'production_conflict_auto_denied' ), true ) ? 'production' : 'staging'; }
	static function current_host() { return 'staging.fixture.test'; }
	static function nonproduction_governed( $feature ) { return ! in_array( $GLOBALS['case'], array( 'production', 'production_conflict_auto_denied' ), true ); }
	static function origin_enrolled() { return true; }
	static function managed_runtime_enabled() { return true; }
	static function status() { return array(
		'site_uuid' => '123e4567-e89b-42d3-a456-426614174000',
		'revision' => 7,
		'profile_digest' => str_repeat( 'a', 64 ),
		'environment' => self::current_environment(),
		'canonical_origin' => 'https://staging.fixture.test',
		'authority_ready' => ! in_array( $GLOBALS['case'], array( 'production', 'production_conflict_auto_denied' ), true ),
	); }
}
class MAD4B_SCP_MCP_Request_Scope { static function current_request_is_protocol_hotpath() { return 'protocol' === $GLOBALS['case']; } static function current_request_is_endpoint_diagnostic_job() { return 'diagnostic' === $GLOBALS['case']; } }
class MAD4B_SCP_Dependency_Manager { static function mcp_adapter_disk_integrity( $verify_official_release=false ) {
    // Disk-integrity PASS is not independent official source verification.
    $ready=!in_array($GLOBALS['case'],['integrity','cron_failure_preserves_receipt'],true);
    return array( 'ready'=>$ready,
        'source_verified'=>$ready && 'source_unverified' !== $GLOBALS['case']
            && (bool) $verify_official_release );
} static function mcp_adapter_plugin_identity( $refresh=false ) { return array( 'plugin_file' => 'renamed-mcp/mcp-adapter.php', 'ambiguous' => false, 'candidate_count' => 1 ); } }
class MAD4B_SCP_Endpoint_Diagnostic { static function build_fingerprint() { return 'current-build'; } }
class MAD4B_SCP_Runtime_Maintenance_Lease {
	static function acquire( $owner ) { $GLOBALS['lease_acquired']=true; return 'cron_busy_retry'===$GLOBALS['case'] ? new WP_Error('mad4b_runtime_maintenance_busy') : ('lease_busy' === $GLOBALS['case'] ? new WP_Error( 'lease_busy' ) : 'fenced-token'); }
	static function refresh( $token, $owner ) { return true; }
	static function release( $token, $owner ) { $GLOBALS['lease_released']=true; }
}
class MAD4B_SCP_Audit {
	static function storage_status() { return array( 'ready' => 'audit_unavailable' !== $GLOBALS['case'] ); }
	static function record( $event, $data, $state ) { $GLOBALS['audit_events'][]=$event; $GLOBALS['audit_payloads'][]=$data; return in_array( $GLOBALS['case'], array( 'audit_failed', 'receipt_audit_failed', 'conflict_audit_failed' ), true ) ? new WP_Error( 'audit_failed' ) : true; }
}
class MAD4B_SCP_Policy {
	static function prepare_backup_root() {
		if ( in_array( $GLOBALS['case'], array( 'conflict_backup_failed', 'cron_conflict_auto_backup_failed' ), true ) ) return new WP_Error( 'backup_unavailable' );
		$path = $GLOBALS['root'] . '-protected-backups';
		if ( ! is_dir( $path ) && ! mkdir( $path, 0700, true ) ) return new WP_Error( 'backup_create_failed' );
		return $path;
	}
}
function recovery_remove( $p ) { if ( is_dir( $p ) && ! is_link( $p ) ) { foreach ( array_diff( scandir( $p ), array( '.', '..' ) ) as $f ) recovery_remove( $p . '/' . $f ); rmdir( $p ); } elseif ( file_exists( $p ) || is_link( $p ) ) unlink( $p ); }
register_shutdown_function( function () use ( $root ) { recovery_remove( $root ); recovery_remove( $root . '-protected-backups' ); } );
mkdir( WP_PLUGIN_DIR . '/mcp-adapter/includes/Core', 0777, true ); mkdir( WPMU_PLUGIN_DIR, 0777, true );
$adapter = WP_PLUGIN_DIR . '/mcp-adapter/includes/Core/McpAdapter.php';
file_put_contents( $adapter, '<?php namespace WP\\MCP\\Core; class McpAdapter {}' ); require $adapter;
$options=array( 'active_plugins' => array( 'mcp-adapter/mcp-adapter.php', 'mad4b-site-control-plane/mad4b-site-control-plane.php' ) );
$_SERVER['REQUEST_METHOD']='post' === $case ? 'GET' : 'POST';
$_POST=array( 'action'=>'mad4b_repair_mcp_runtime', 'nonce'=>'valid', 'build'=>'build' === $case ? 'old-build' : 'current-build' );
require $source . '/includes/class-mad4b-scp-mcp-mu-bootstrap-refresh.php';
require $source . '/includes/class-mad4b-scp-mcp-runtime-conflict-guard.php';
require $source . '/includes/class-mad4b-scp-mcp-runtime-recovery.php';
$destination = WPMU_PLUGIN_DIR . '/000-mad4b-mcp-adapter-bootstrap.php';
if ( 'cli_generic_refresh' === $case ) {
	$status = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::bootstrap();
	check_recovery( ! empty( $status['refresh_deferred'] ) && 'deferred_request_hotpath' === ( $status['state'] ?? '' ), 'generic WP-CLI entered MCP filesystem repair lifecycle' );
	check_recovery( ! file_exists( WPMU_PLUGIN_DIR . '/000-mad4b-mcp-adapter-bootstrap.php' ), 'generic WP-CLI mutated MU filesystem' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}

if ( 'cron_generic_refresh' === $case ) {
	$status = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::bootstrap();
	check_recovery( ! empty( $status['refresh_deferred'] ) && 'deferred_request_hotpath' === ( $status['state'] ?? '' ), 'generic wp-cron entered MCP filesystem repair lifecycle' );
	check_recovery( ! file_exists( WPMU_PLUGIN_DIR . '/000-mad4b-mcp-adapter-bootstrap.php' ), 'generic wp-cron mutated MU filesystem' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}

if ( in_array( $case, array( 'cli_direct_recovery_denied', 'cron_direct_recovery_denied' ), true ) ) {
	$result = MAD4B_SCP_MCP_Runtime_Recovery::run();
	check_recovery( is_wp_error( $result ) && 'mad4b_mcp_repair_lifecycle_required' === $result->get_error_code(), 'generic infrastructure context invoked direct MCP recovery' );
	check_recovery( ! file_exists( WPMU_PLUGIN_DIR . '/000-mad4b-mcp-adapter-bootstrap.php' ), 'denied direct recovery mutated MU filesystem' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}

if ( 'filesystem_lock_busy' === $case ) {
	$lock = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::acquire_managed_filesystem_lock( $destination );
	check_recovery( ! is_wp_error( $lock ), 'fixture could not acquire filesystem lock' );
	try {
		$second = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::acquire_managed_filesystem_lock( $destination );
		check_recovery( is_wp_error( $second ) && 'mu_bootstrap_filesystem_lock_busy' === $second->get_error_code(), 'second writer acquired managed filesystem mutex' );
	} finally {
		MAD4B_SCP_MCP_MU_Bootstrap_Refresh::release_managed_filesystem_lock( $lock );
	}
	$after = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::acquire_managed_filesystem_lock( $destination );
	check_recovery( ! is_wp_error( $after ), 'filesystem lock remained stuck after owner release' );
	MAD4B_SCP_MCP_MU_Bootstrap_Refresh::release_managed_filesystem_lock( $after );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}
if ( 'persistent_cache_stale' === $case ) {
	$first = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::begin_transaction( 'install', '', str_repeat( 'd', 64 ) );
	check_recovery( is_string( $first ) && 32 === strlen( $first ), 'persistent-cache fixture failed to acquire transaction' );
	$GLOBALS['option_cache'][ MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_OPTION ] = array();
	$before_cache_deletes = isset( $GLOBALS['cache_delete_calls'] ) ? $GLOBALS['cache_delete_calls'] : 0;
	$reconcile = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::reconcile_transaction( $destination );
	check_recovery( is_wp_error( $reconcile ) && 'mu_bootstrap_transaction_in_progress' === $reconcile->get_error_code(), 'stale persistent cache hid authoritative transaction row' );
	check_recovery( ( $GLOBALS['cache_delete_calls'] ?? 0 ) > $before_cache_deletes, 'transaction read did not invalidate persistent option cache' );
	check_recovery( MAD4B_SCP_MCP_MU_Bootstrap_Refresh::complete_transaction( $first ), 'owner could not complete cache regression transaction' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}
if ( 'transaction_owner_replaced' === $case ) {
	$first = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::begin_transaction( 'install', '', str_repeat( 'a', 64 ) );
	check_recovery( is_string( $first ) && 32 === strlen( $first ), 'old worker failed to acquire transaction' );
	$newer = array(
		'contract' => MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_CONTRACT,
		'transaction_id' => str_repeat( 'b', 32 ),
		'state' => 'prepared',
		'operation' => 'refresh',
		'previous_sha256' => str_repeat( 'c', 64 ),
		'target_sha256' => str_repeat( 'd', 64 ),
		'created_at' => time(),
	);
	$GLOBALS['options'][ MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_OPTION ] = $newer;
	$marked = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::mark_transaction_replaced( $first );
	check_recovery( is_wp_error( $marked ) && 'mu_bootstrap_transaction_not_owner' === $marked->get_error_code(), 'stale owner marked newer transaction replaced' );
	$blocked = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::block_transaction( 'stale_worker', $first );
	check_recovery( is_wp_error( $blocked ) && 'mu_bootstrap_transaction_not_owner' === $blocked->get_error_code(), 'stale owner blocked newer transaction' );
	check_recovery( ! MAD4B_SCP_MCP_MU_Bootstrap_Refresh::complete_transaction( $first ), 'stale owner deleted newer transaction' );
	check_recovery( $newer === get_option( MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_OPTION, null ), 'newer transaction changed under stale owner' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}
if ( 'transaction_contention' === $case ) {
	$first = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::begin_transaction( 'install', '', str_repeat( 'a', 64 ) );
	check_recovery( is_string( $first ) && 32 === strlen( $first ), 'first worker failed to acquire transaction' );
	$snapshot = get_option( MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_OPTION, array() );
	$second = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::begin_transaction( 'refresh', str_repeat( 'b', 64 ), str_repeat( 'c', 64 ) );
	check_recovery( is_wp_error( $second ) && 'mu_bootstrap_transaction_already_pending' === $second->get_error_code(), 'second worker acquired active transaction' );
	check_recovery( $snapshot === get_option( MAD4B_SCP_MCP_MU_Bootstrap_Refresh::TRANSACTION_OPTION, array() ), 'second worker mutated owner marker' );
	$reconcile = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::reconcile_transaction( $destination );
	check_recovery( is_wp_error( $reconcile ) && 'mu_bootstrap_transaction_in_progress' === $reconcile->get_error_code(), 'fresh owner transaction was reconciled by another worker' );
	check_recovery( MAD4B_SCP_MCP_MU_Bootstrap_Refresh::complete_transaction( $first ), 'owner could not complete transaction' );
	echo $case . ': PASS' . PHP_EOL;
	exit;
}
if ( 'stale_managed' === $case ) file_put_contents( $destination, '<?php // mad4b.mcp-adapter-mu-bootstrap.v4' );
if ( 'unmanaged' === $case ) file_put_contents( $destination, '<?php // foreign owner' );
if ( in_array( $case, array( 'cron_conflict_auto_recovery', 'cron_conflict_auto_backup_failed', 'convergence_conflict_auto_recovery', 'production_conflict_auto_denied', 'auto_conflict_schedule' ), true ) ) file_put_contents( $destination, '<?php // unknown pre-existing MU owner for automatic recovery' );
if ( in_array( $case, array( 'receipt_managed', 'receipt_foreign_site', 'receipt_audit_failed' ), true ) ) {
	file_put_contents( $destination, '<?php // site-owned prior loader' );
	$owned_hash = hash_file( 'sha256', $destination );
	$GLOBALS['options'][ MAD4B_SCP_MCP_MU_Bootstrap_Refresh::OWNERSHIP_OPTION ] = array(
		'contract' => MAD4B_SCP_MCP_MU_Bootstrap_Refresh::OWNERSHIP_CONTRACT,
		'sha256' => $owned_hash,
		'source' => 'prior_refresh',
		'site_uuid' => 'receipt_foreign_site' === $case ? 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' : '123e4567-e89b-42d3-a456-426614174000',
		'site_profile_revision' => 6,
		'environment' => 'staging',
		'origin_sha256' => hash( 'sha256', 'https://staging.fixture.test' ),
		'updated_at' => time() - 3600,
	);
}
if ( in_array( $case, array( 'conflict_authorized', 'conflict_wrong_hash', 'conflict_wrong_confirmation', 'conflict_backup_failed', 'conflict_audit_failed' ), true ) ) {
	file_put_contents( $destination, '<?php // unknown pre-existing MU owner' );
	$observed = hash_file( 'sha256', $destination );
	$_POST = array(
		'action' => MAD4B_SCP_MCP_Runtime_Recovery::CONFLICT_ACTION,
		'nonce' => 'valid',
		'build' => 'current-build',
		'observed_sha256' => 'conflict_wrong_hash' === $case ? str_repeat( 'f', 64 ) : $observed,
		'confirmation' => 'conflict_wrong_confirmation' === $case ? 'NO' : MAD4B_SCP_MCP_Runtime_Recovery::CONFLICT_CONFIRMATION,
	);
	$auth = MAD4B_SCP_MCP_Runtime_Recovery::authorize_conflict();
	if ( 'conflict_wrong_hash' === $case ) {
		check_recovery( is_wp_error( $auth ) && 'mad4b_mcp_conflict_repair_stale_plan' === $auth->get_error_code(), 'stale conflict hash was accepted' );
		check_recovery( '<?php // unknown pre-existing MU owner' === file_get_contents( $destination ), 'stale conflict plan mutated MU bytes' );
		echo $case . ': PASS' . PHP_EOL; exit;
	}
	if ( 'conflict_wrong_confirmation' === $case ) {
		check_recovery( is_wp_error( $auth ) && 'mad4b_mcp_conflict_repair_confirmation_required' === $auth->get_error_code(), 'wrong conflict confirmation was accepted' );
		check_recovery( '<?php // unknown pre-existing MU owner' === file_get_contents( $destination ), 'wrong confirmation mutated MU bytes' );
		echo $case . ': PASS' . PHP_EOL; exit;
	}
	check_recovery( is_string( $auth ) && hash_equals( $observed, $auth ), 'conflict authorization did not bind exact observed hash' );
	$result = MAD4B_SCP_MCP_Runtime_Recovery::run( '', true, $auth );
	if ( 'conflict_backup_failed' === $case ) {
		check_recovery( is_wp_error( $result ) && 'mu_bootstrap_conflict_backup_root_unavailable' === $result->get_error_code(), 'backup failure did not block explicit conflict recovery' );
		check_recovery( '<?php // unknown pre-existing MU owner' === file_get_contents( $destination ), 'backup failure mutated unknown MU bytes' );
		echo $case . ': PASS' . PHP_EOL; exit;
	}
	if ( 'conflict_audit_failed' === $case ) {
		check_recovery( is_wp_error( $result ) && 'audit_failed_mu_refresh_rolled_back' === $result->get_error_code(), 'audit failure did not report rolled-back explicit conflict recovery' );
		check_recovery( '<?php // unknown pre-existing MU owner' === file_get_contents( $destination ), 'audit failure did not restore unknown MU bytes' );
		$receipt = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::ownership_receipt_status( $observed );
		check_recovery( empty( $receipt['ready'] ), 'audit failure left a trusted ownership receipt for unknown bytes' );
		$backups = glob( $root . '-protected-backups/mcp-mu-bootstrap-conflict-*.bak' );
		check_recovery( is_array( $backups ) && 1 === count( $backups ) && hash_file( 'sha256', $backups[0] ) === $observed, 'audit failure lost protected conflict backup' );
		echo $case . ': PASS' . PHP_EOL; exit;
	}
	check_recovery( ! is_wp_error( $result ) && ! empty( $result['explicit_conflict_recovery'] ), 'explicit conflict recovery failed' );
	check_recovery( hash_file( 'sha256', $destination ) === hash_file( 'sha256', $source . '/bootstrap/mad4b-mcp-adapter-mu-bootstrap.php' ), 'explicit conflict recovery did not install certified bytes' );
	$backups = glob( $root . '-protected-backups/mcp-mu-bootstrap-conflict-*.bak' );
	check_recovery( is_array( $backups ) && 1 === count( $backups ) && hash_file( 'sha256', $backups[0] ) === $observed, 'explicit conflict recovery backup missing or mismatched' );
	$receipt = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::ownership_receipt_status( hash_file( 'sha256', $destination ) );
	check_recovery( ! empty( $receipt['ready'] ), 'explicit conflict recovery did not persist site-bound ownership receipt' );
	check_recovery( in_array( 'mad4b/mcp-mu-bootstrap-conflict-replaced', $GLOBALS['audit_events'] ?? array(), true ), 'explicit conflict recovery audit evidence missing' );
	echo $case . ': PASS' . PHP_EOL; exit;
}
// Unknown MU bootstrap bytes belong to neither this Site nor this plugin.
// Cron and convergence leases are not owner consent. Only a separately
// confirmed admin replacement with an exact SHA may alter such a file.
if ( 'auto_conflict_schedule' === $case ) {
    MAD4B_SCP_MCP_Runtime_Recovery::maybe_schedule_conflict_recovery();
    check_recovery( empty( $GLOBALS['scheduled'] ), 'unknown MU file triggered unauthorized auto-repair schedule' );
    check_recovery( '<?php // unknown pre-existing MU owner for automatic recovery' === file_get_contents( $destination ), 'scan mutated unknown MU file' );
    echo $case . ': PASS' . PHP_EOL; exit;
}
if ( in_array( $case, array(
    'cron_conflict_auto_recovery', 'cron_conflict_auto_backup_failed',
    'convergence_conflict_auto_recovery', 'production_conflict_auto_denied'
), true ) ) {
    $observed = hash_file( 'sha256', $destination );
    $result = in_array( $case, array( 'convergence_conflict_auto_recovery', 'production_conflict_auto_denied' ), true )
        ? MAD4B_SCP_MCP_Runtime_Recovery::run( 'borrowed-convergence-lease' )
        : MAD4B_SCP_MCP_Runtime_Recovery::run();
    $expected = 'production_conflict_auto_denied' === $case
        ? 'mad4b_mcp_repair_profile_ineligible' : 'unmanaged_mu_bootstrap_path_conflict';
    check_recovery( is_wp_error( $result ) && $expected === $result->get_error_code(),
        'unknown MU bytes were not rejected by the exact owner/Production gate' );
    check_recovery( hash_equals( $observed, hash_file( 'sha256', $destination ) ),
        'unowned MU file changed during denied background recovery' );
    $backups = glob( $root . '-protected-backups/mcp-mu-bootstrap-conflict-*.bak' );
    check_recovery( empty( $backups ), 'background recovery created an unauthorized conflict backup' );
    $receipt = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::ownership_receipt_status( $observed );
    check_recovery( empty( $receipt['ready'] ), 'failed background recovery forged ownership' );
    check_recovery( ! MAD4B_SCP_MCP_Runtime_Recovery::active(), 'background recovery privilege leaked' );
    echo $case . ': PASS' . PHP_EOL; exit;
}
if ('cron_schedule_failure'===$case) {
    check_recovery(false===MAD4B_SCP_MCP_Runtime_Recovery::schedule(),'scheduler failure reported as success');
    echo $case.': PASS'.PHP_EOL;exit;
}
if (in_array($case,['cron_busy_retry','cron_failure_preserves_receipt'],true)) {
    $prior=['state'=>'armed_for_next_request','receipt'=>'previous-verified-recovery'];
    $GLOBALS['options'][MAD4B_SCP_MCP_Runtime_Recovery::OPTION]=$prior;
    $n=$case==='cron_busy_retry'?4:1;
    for($i=1;$i<=$n;$i++){
        $GLOBALS['scheduled']=[];
        MAD4B_SCP_MCP_Runtime_Recovery::run_cron();
        $status=get_option(MAD4B_SCP_MCP_Runtime_Recovery::CRON_STATUS_OPTION);
        check_recovery(get_option(MAD4B_SCP_MCP_Runtime_Recovery::OPTION)===$prior,'cron failure erased earlier receipt');
        check_recovery(!$status['connection_certified']&&!$status['authorizing'],'failure fabricated acceptance');
        if($case==='cron_busy_retry'){
            check_recovery($status['busy_attempts']===$i,'retry budget reset');
            check_recovery($status['retry_scheduled']===($i<=3),'busy retry did not remain bounded');
        }else check_recovery($status['state']==='blocked'&&!$status['retry_scheduled'],'unverified source was blindly retried');
    }
    check_recovery(!file_exists($destination),'failed cron wrote filesystem bytes');
    echo $case.': PASS'.PHP_EOL;exit;
}
if ( in_array( $case, array( 'update_schedule', 'renamed_update_schedule' ), true ) ) {
	MAD4B_SCP_MCP_Runtime_Recovery::after_upgrade( null, array( 'type'=>'plugin', 'plugins'=>array( 'foreign/foreign.php' ) ) );
	check_recovery( empty( $GLOBALS['scheduled'] ), 'foreign update scheduled recovery' );
	$updated_adapter = 'renamed_update_schedule' === $case ? 'renamed-mcp/mcp-adapter.php' : 'renamed-mcp/mcp-adapter.php';
	MAD4B_SCP_MCP_Runtime_Recovery::after_upgrade( null, array( 'type'=>'plugin', 'plugins'=>array( $updated_adapter ) ) );
	check_recovery( 1===count( $GLOBALS['scheduled'] ), 'dynamic adapter update did not schedule new-request recovery' );
	MAD4B_SCP_MCP_Runtime_Recovery::schedule(); check_recovery( 1===count( $GLOBALS['scheduled'] ), 'schedule duplicated' );
} elseif ( 'profile_schedule' === $case ) {
	MAD4B_SCP_MCP_Runtime_Recovery::profile_saved(); check_recovery( 1===count( $GLOBALS['scheduled'] ), 'staging profile did not schedule' );
	$GLOBALS['case']='production'; MAD4B_SCP_MCP_Runtime_Recovery::profile_saved(); check_recovery( empty( $GLOBALS['scheduled'] ), 'Production transition did not cancel recovery' );
} else {
	$result=MAD4B_SCP_MCP_Runtime_Recovery::run( '', true );
	if ( in_array( $case, array( 'authorized', 'receipt_managed' ), true ) ) {
		check_recovery( ! is_wp_error( $result ) && $result['next_request_required'] && ! $result['connection_certified'], 'recovery did not arm next request' );
		check_recovery( 'current-build' === ( $result['target_build'] ?? '' ) && 64 === strlen( (string) ( $result['expected_mu_sha256'] ?? '' ) ), 'recovery omitted bounded node target evidence' );
		check_recovery( '123e4567-e89b-42d3-a456-426614174000' === ( $result['site_uuid'] ?? '' ) && 7 === (int) ( $result['site_profile_revision'] ?? 0 ) && str_repeat( 'a', 64 ) === ( $result['site_profile_digest'] ?? '' ), 'recovery node evidence is not bound to the exact Site Profile generation' );
		check_recovery( 64 === strlen( (string) ( $result['node_evidence_sha256'] ?? '' ) ), 'recovery node evidence lacks a stable bounded fingerprint' );
		check_recovery( empty( $result['cluster_identity_configured'] ) && empty( $result['eligible_for_cluster_aggregation'] ) && empty( $result['node_runtime_execution_verified'] ), 'single-request recovery incorrectly self-certified cluster/runtime execution' );
		check_recovery( is_file( $destination ) && hash_file( 'sha256', $destination )===hash_file( 'sha256', $source . '/bootstrap/mad4b-mcp-adapter-mu-bootstrap.php' ), 'bootstrap readback mismatch' );
		check_recovery( ! empty( $GLOBALS['audit_events'] ), 'recovery lacked audit evidence' );
		$receipt = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::ownership_receipt_status( hash_file( 'sha256', $destination ) );
		check_recovery( ! empty( $receipt['ready'] ), 'successful recovery did not persist valid ownership receipt' );
	} else {
		check_recovery( is_wp_error( $result ), 'negative boundary accepted' );
        if ( 'source_unverified' === $case ) {
            check_recovery( 'mcp_adapter_official_source_unverified' === $result->get_error_code(),
                'unverified official MCP Adapter source was allowed to reach Recovery' );
            check_recovery( empty( $GLOBALS['lease_acquired'] ),
                'unverified official source acquired a privileged maintenance lease' );
        }
		if ( 'stale_managed' === $case ) check_recovery( '<?php // mad4b.mcp-adapter-mu-bootstrap.v4'===file_get_contents( $destination ), 'marker-only bootstrap was treated as historical MAD4B ownership' );
		elseif ( 'unmanaged' === $case ) check_recovery( '<?php // foreign owner'===file_get_contents( $destination ), 'unmanaged bootstrap overwritten' );
		elseif ( 'receipt_foreign_site' === $case ) check_recovery( '<?php // site-owned prior loader'===file_get_contents( $destination ), 'foreign-site ownership receipt authorized MU replacement' );
		elseif ( 'receipt_audit_failed' === $case ) {
			check_recovery( '<?php // site-owned prior loader'===file_get_contents( $destination ), 'audit failure did not restore receipt-owned MU bytes' );
			$old_hash = hash_file( 'sha256', $destination );
			$receipt = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::ownership_receipt_status( $old_hash );
			check_recovery( ! empty( $receipt['ready'] ) && 'prior_refresh' === ( $receipt['source'] ?? '' ), 'audit failure did not restore prior ownership receipt' );
		}
		else check_recovery( ! file_exists( $destination ), 'denied/rolled-back recovery left bootstrap bytes' );
	}
	check_recovery( ! MAD4B_SCP_MCP_Runtime_Recovery::active(), 'recovery privilege leaked beyond lifecycle' );
	if ( ! empty( $GLOBALS['lease_acquired'] ) && 'lease_busy' !== $case ) check_recovery( ! empty( $GLOBALS['lease_released'] ), 'shared lease leaked' );
}
echo $case . ': PASS' . PHP_EOL;
