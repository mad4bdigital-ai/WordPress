<?php
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['mad4b_test_options'] = array();
class WP_Error {
	private $code; private $message; private $data;
	public function __construct( $c, $m = '', $d = null ) { $this->code=$c; $this->message=$m; $this->data=$d; }
	public function get_error_code(){ return $this->code; }
	public function get_error_message(){ return $this->message; }
	public function get_error_data(){ return $this->data; }
}
function is_wp_error( $v ){ return $v instanceof WP_Error; }
function sanitize_key( $v ){ return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $v ) ); }
function absint( $v ){ return abs( (int) $v ); }
function get_option( $k, $d = false ){ return array_key_exists( $k, $GLOBALS['mad4b_test_options'] ) ? $GLOBALS['mad4b_test_options'][ $k ] : $d; }
function add_option( $k, $v, $deprecated = '', $autoload = null ){ if ( array_key_exists( $k, $GLOBALS['mad4b_test_options'] ) ) return false; $GLOBALS['mad4b_test_options'][$k]=$v; return true; }
function update_option( $k, $v, $autoload = null ){ if(array_key_exists($k,$GLOBALS['mad4b_test_options'])&&serialize($GLOBALS['mad4b_test_options'][$k])===serialize($v))return false; $GLOBALS['mad4b_test_options'][$k]=$v; return true; }
function delete_option( $k ){ if (($GLOBALS['mad4b_test_delete_failure'] ?? '') === $k) return false; unset( $GLOBALS['mad4b_test_options'][$k] ); return true; }
function wp_generate_uuid4(){ static $n=0; ++$n; return sprintf( '11111111-1111-4111-8111-%012d', $n ); }

require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-runtime-maintenance-lease.php';

function ok( $condition, $message ){ if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); } }

$clear = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'CLEAR' === $clear['classification'] && ! empty( $clear['safe_to_acquire'] ), 'empty maintenance lane must classify CLEAR' );
ok( empty( $clear['automatic_mutation_retry_allowed'] ), 'maintenance preflight must never authorize blind mutation retry' );

$token = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'runtime_convergence' );
ok( is_string( $token ) && '' !== $token, 'first worker must acquire lease' );
$status = MAD4B_SCP_Runtime_Maintenance_Lease::status();
ok( ! empty( $status['active'] ) && 'runtime_convergence' === $status['owner'], 'lease status must expose owner' );
$active_preflight = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'ACTIVE_RETRYABLE' === $active_preflight['classification'], 'active shared fence must classify ACTIVE_RETRYABLE' );
ok( empty( $active_preflight['safe_to_acquire'] ) && ! empty( $active_preflight['retryable'] ), 'active shared fence must block acquisition but remain bounded-retryable' );
ok( 'runtime_convergence' === $active_preflight['owner'], 'preflight must expose bounded owner evidence' );


$contender = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
ok( is_wp_error( $contender ) && 'mad4b_runtime_maintenance_busy' === $contender->get_error_code(), 'competing worker must fail closed' );

$shared = $GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ];
$shared['expires_at'] = time() - 1;
$GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ] = $shared;
foreach ( MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options() as $option ) {
	$row = $GLOBALS['mad4b_test_options'][ $option ];
	$row['expires_at'] = time() - 1;
	$GLOBALS['mad4b_test_options'][ $option ] = $row;
}
$contender = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
ok( is_wp_error( $contender ) && 'mad4b_runtime_maintenance_busy' === $contender->get_error_code(), 'expired soft lease must remain fenced until hard deadline' );
$soft_preflight = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'ACTIVE_RETRYABLE' === $soft_preflight['classification'], 'soft-expired shared fence must remain ACTIVE_RETRYABLE until hard deadline' );
ok( ! empty( $soft_preflight['soft_lease_expired'] ), 'soft-expired preflight evidence missing' );


$refresh = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $token, 'runtime_convergence' );
ok( true === $refresh, 'owner must renew lease' );
ok( MAD4B_SCP_Runtime_Maintenance_Lease::owned( $token, 'runtime_convergence' ), 'renewed token must retain ownership' );
// A second refresh inside the same second produces byte-identical expiry and
// timestamp fields. WordPress/MySQL report that no-op as false/0; it must remain
// a verified owned lease rather than a false lease-lost signal.
$refresh_same_second = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $token, 'runtime_convergence' );
ok( true === $refresh_same_second, 'same-second no-op refresh must preserve verified ownership' );

$wrong = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( 'wrong-token', 'runtime_convergence' );
ok( is_wp_error( $wrong ) && 'mad4b_runtime_maintenance_lease_lost' === $wrong->get_error_code(), 'stale token must be fenced' );

$release = MAD4B_SCP_Runtime_Maintenance_Lease::release( $token, 'runtime_convergence' );
ok( 'LEASE_RELEASE_REPORTED' === $release['state'] && count($release['sources']) === 3, 'release reports all three CAS readbacks' );
ok( !$release['worker_termination_verified'] && !$release['operation_effect_verified'] && !$release['authorizing'] && !$release['automatic_retry_allowed'], 'release is not proof of worker termination or effects' );
ok( false === strpos( serialize( $release ), $token ), 'release receipt does not expose token' );
ok( false === get_option( MAD4B_SCP_Runtime_Maintenance_Lease::OPTION, false ), 'shared lease must be released' );
foreach ( MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options() as $option ) ok( false === get_option( $option, false ), 'legacy fence must be released' );

$schema = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
ok( is_string( $schema ) && '' !== $schema, 'next owner must acquire after verified release' );
MAD4B_SCP_Runtime_Maintenance_Lease::release( $schema, 'schema_lifecycle' );

$leaseClass = MAD4B_SCP_Runtime_Maintenance_Lease::class;
$partialToken = $leaseClass::acquire('partial_release');
ok(is_string($partialToken), 'partial release fixture acquired');
$failedOption = $leaseClass::legacy_options()[0];
$GLOBALS['mad4b_test_delete_failure'] = $failedOption;
$partial = $leaseClass::release($partialToken,'partial_release');
ok($partial['state']==='LEASE_RELEASE_UNVERIFIED' && $partial['sources'][$failedOption]==='CAS_DELETE_UNCONFIRMED','partial release cannot report success');
ok(get_option($failedOption,false)['token']===$partialToken,'failed deletion retained exact fence');
ok($leaseClass::status()['active'],'retained fence still blocks next worker');
unset($GLOBALS['mad4b_test_delete_failure']);
$leaseClass::release($partialToken,'partial_release');
ok($leaseClass::release($partialToken,'partial_release')['state']==='NO_LEASE_RECORD_OBSERVED','absent record distinguished from successful release');
ok($leaseClass::release('','partial_release')['state']==='LEASE_RELEASE_UNVERIFIED','empty token rejected');
// An old worker may not delete or refresh a newer generation that reused the
// same option names after the old worker lost ownership.
$old = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'old_worker' );
ok( is_string( $old ) && '' !== $old, 'old-worker fixture could not acquire lease' );
$new_token = 'newer-worker-token';
$new_record = array(
	'contract' => MAD4B_SCP_Runtime_Maintenance_Lease::CONTRACT,
	'token' => $new_token,
	'owner' => 'new_worker',
	'expires_at' => time() + MAD4B_SCP_Runtime_Maintenance_Lease::LEASE_TTL,
	'hard_expires_at' => time() + MAD4B_SCP_Runtime_Maintenance_Lease::HARD_TTL,
	'acquired_at' => gmdate( 'c' ),
);
$GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ] = $new_record;
foreach ( MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options() as $option ) $GLOBALS['mad4b_test_options'][ $option ] = $new_record;
$foreignRelease = MAD4B_SCP_Runtime_Maintenance_Lease::release( $old, 'old_worker' );
ok( 'FOREIGN_GENERATION_PRESERVED' === $foreignRelease['state'], 'foreign generation is not reported as released' );
ok( $new_token === get_option( MAD4B_SCP_Runtime_Maintenance_Lease::OPTION, array() )['token'], 'stale owner deleted newer shared lease' );
$stale_refresh = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $old, 'old_worker' );
ok( is_wp_error( $stale_refresh ) && 'mad4b_runtime_maintenance_lease_lost' === $stale_refresh->get_error_code(), 'stale owner refreshed newer shared lease' );
MAD4B_SCP_Runtime_Maintenance_Lease::release( $new_token, 'new_worker' );
ok( false === get_option( MAD4B_SCP_Runtime_Maintenance_Lease::OPTION, false ), 'new owner could not release replacement lease' );

// A pre-hard-fence runtime may leave only a legacy token with expires_at.
// New code must not steal it immediately at nominal expiry because the old
// worker can still be inside a slow dbDelta/filesystem phase.
$legacy_option = MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options()[0];
$GLOBALS['mad4b_test_options'][ $legacy_option ] = array(
	'token' => 'legacy-worker-token',
	'owner' => 'legacy_runtime',
	'expires_at' => time() - 1,
);
$legacy_status = MAD4B_SCP_Runtime_Maintenance_Lease::status();
ok( ! empty( $legacy_status['active'] ), 'legacy-only maintenance fence must be visible to transport status' );
ok( ! empty( $legacy_status['legacy_only_fence'] ), 'legacy-only maintenance fence must be classified explicitly' );
ok( $legacy_option === $legacy_status['fence_source'], 'legacy-only status must expose the active fence source' );
ok( ! empty( $legacy_status['legacy_expiry_grace_applied'] ), 'legacy-only status must report bounded expiry grace' );
$legacy_preflight = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'LEGACY_GRACE' === $legacy_preflight['classification'], 'legacy-only fence inside grace must classify LEGACY_GRACE' );
ok( ! empty( $legacy_preflight['retryable'] ) && empty( $legacy_preflight['safe_to_acquire'] ), 'legacy grace must remain fenced without force release' );

ok( empty( $legacy_status['fence_token_conflict'] ), 'one legacy fence must not report a token conflict' );

$other_legacy_option = MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options()[1];
$GLOBALS['mad4b_test_options'][ $other_legacy_option ] = array(
	'token' => 'different-legacy-worker-token',
	'owner' => 'other_legacy_runtime',
	'expires_at' => time() + 60,
);
$conflict_status = MAD4B_SCP_Runtime_Maintenance_Lease::status();
ok( ! empty( $conflict_status['active'] ), 'conflicting active fences must keep transport closed' );
ok( ! empty( $conflict_status['fence_token_conflict'] ), 'different active fence tokens must be diagnosed explicitly' );
ok( 2 === (int) $conflict_status['active_fence_count'], 'conflicting legacy fences must expose their exact active count' );
$conflict_preflight = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'FENCE_CONFLICT' === $conflict_preflight['classification'], 'conflicting tokens must classify FENCE_CONFLICT' );
ok( ! empty( $conflict_preflight['operator_action_required'] ) && empty( $conflict_preflight['retryable'] ), 'fence conflict must require operator inspection' );

unset( $GLOBALS['mad4b_test_options'][ $other_legacy_option ] );

$legacy_busy = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
ok( is_wp_error( $legacy_busy ) && 'mad4b_runtime_maintenance_busy' === $legacy_busy->get_error_code(), 'recently expired legacy lease must receive bounded overrun fencing' );
$GLOBALS['mad4b_test_options'][ $legacy_option ]['expires_at'] = time() - MAD4B_SCP_Runtime_Maintenance_Lease::LEGACY_EXPIRY_GRACE - 1;
$legacy_expired_status = MAD4B_SCP_Runtime_Maintenance_Lease::status();
ok( empty( $legacy_expired_status['active'] ), 'legacy-only fence must stop blocking transport after bounded overrun grace' );
$stale_preflight = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'STALE_RECLAIMABLE' === $stale_preflight['classification'] && ! empty( $stale_preflight['safe_to_acquire'] ), 'hard-expired fence must be reclaimable only through normal acquire' );
$after_grace = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
ok( is_string( $after_grace ) && '' !== $after_grace, 'legacy lease may be reclaimed only after overrun grace expires' );
MAD4B_SCP_Runtime_Maintenance_Lease::release( $after_grace, 'schema_lifecycle' );

$GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ] = array(
	'owner' => 'tokenless_residue',
	'expires_at' => time() + 60,
);
$tokenless = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'STALE_RECLAIMABLE' === $tokenless['classification'] && ! empty( $tokenless['safe_to_acquire'] ), 'tokenless residue must preserve safe acquire-time cleanup' );
unset( $GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ] );

$GLOBALS['mad4b_test_options'][ MAD4B_SCP_Runtime_Maintenance_Lease::OPTION ] = array(
	'token' => 'active-malformed-token',
	'expires_at' => time() + 60,
	'hard_expires_at' => time() + 600,
);
$malformed = MAD4B_SCP_Runtime_Maintenance_Lease::preflight( 'self_update_replacement' );
ok( 'STALE_REPAIR_REQUIRED' === $malformed['classification'], 'active malformed maintenance record must require repair' );
ok( ! empty( $malformed['operator_action_required'] ) && empty( $malformed['safe_to_acquire'] ), 'active malformed maintenance record must fail closed' );

$GLOBALS['mad4b_test_options']=[];
$token=MAD4B_SCP_Runtime_Maintenance_Lease::acquire('runtime_convergence');
$legacy=MAD4B_SCP_Runtime_Maintenance_Lease::legacy_options()[0];
unset($GLOBALS['mad4b_test_options'][$legacy]);
ok(!MAD4B_SCP_Runtime_Maintenance_Lease::owned($token,'runtime_convergence'),'missing mirror must invalidate ownership');
MAD4B_SCP_Runtime_Maintenance_Lease::release($token,'runtime_convergence');
$token=MAD4B_SCP_Runtime_Maintenance_Lease::acquire('runtime_convergence');
foreach($GLOBALS['mad4b_test_options'] as &$row){$row['expires_at']=time()-10;$row['hard_expires_at']=time()-1;}unset($row);
ok(!MAD4B_SCP_Runtime_Maintenance_Lease::owned($token,'runtime_convergence'),'hard-expired worker must not report ownership');
MAD4B_SCP_Runtime_Maintenance_Lease::release($token,'runtime_convergence');
$GLOBALS['mad4b_test_options'][MAD4B_SCP_Runtime_Maintenance_Lease::OPTION]='corrupt-lock';
$before=$GLOBALS['mad4b_test_options'];
$pre=MAD4B_SCP_Runtime_Maintenance_Lease::preflight('runtime_convergence');
ok(!$pre['safe_to_acquire'] && $pre['operator_action_required'],'scalar corrupted lease must not appear clear');
ok(is_wp_error(MAD4B_SCP_Runtime_Maintenance_Lease::acquire('runtime_convergence')) && $GLOBALS['mad4b_test_options']===$before,'corrupt lease must not be altered');
echo "mad4b.runtime-maintenance-lease.v1: PASS\n";
