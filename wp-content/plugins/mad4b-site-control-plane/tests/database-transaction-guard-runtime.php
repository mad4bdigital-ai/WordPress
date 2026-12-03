<?php
define( 'ABSPATH', __DIR__ );

class WP_Error {
	private $code;
	public function __construct( $code, $message = '' ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }

class MAD4B_SCP_Database_Topology {
	public static $fingerprint = '';
	public static function assert_write_ready( $refresh = true ) {
		if ( '' === self::$fingerprint ) self::$fingerprint = str_repeat( 'b', 64 );
		return array( 'contract' => 'mad4b.database-topology.v1', 'ready' => true, 'read_your_writes' => true, 'server_fingerprint' => str_repeat( 'c', 64 ), 'connection_fingerprint' => self::$fingerprint );
	}
	public static function assert_same_writer( array $expected ) {
		$current = self::assert_write_ready( true );
		return isset( $expected['connection_fingerprint'] ) && hash_equals( (string) $expected['connection_fingerprint'], (string) $current['connection_fingerprint'] )
			? $current
			: new WP_Error( 'mad4b_database_topology_writer_changed' );
	}
}
class MAD4B_SCP_Database_Failure_Semantics {
	public static function error( $code, $message, $phase, $db_error = '', $rollback_verified = null, array $extra = array() ) { return new WP_Error( $code, $message ); }
}
class MAD4B_SCP_Schema {
	public static $ready = true;
	public static function transactional_storage_status( array $required = array(), $refresh = false ) {
		return array(
			'contract' => 'mad4b.database-transactional-storage.v1',
			'ready' => self::$ready,
			'blockers' => self::$ready ? array() : array( 'nontransactional_engine:operation_heads:myisam' ),
			'connection_fingerprint' => MAD4B_SCP_Database_Topology::$fingerprint ?: str_repeat( 'b', 64 ),
		);
	}
}

class MAD4B_Fake_Transaction_DB {
	public $state = 0;
	public $state_available = true;
	public $queries = array();
	public $last_error = '';
	private $savepoints = array();
	public function suppress_errors( $value = null ) { return false; }
	public function get_var( $sql ) { $this->queries[] = $sql; return null; }
	public function query( $sql ) {
		$this->queries[] = $sql;
		$this->last_error = '';
		if ( ! $this->state_available && 0 === strpos( $sql, 'SAVEPOINT ' ) ) { $this->last_error = 'probe unavailable'; return false; }
		if ( 0 === strpos( $sql, 'SAVEPOINT ' ) ) {
			$name = substr( $sql, strlen( 'SAVEPOINT ' ) );
			if ( $this->state ) $this->savepoints[ $name ] = true;
			return true;
		}
		if ( 0 === strpos( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $sql, strlen( 'RELEASE SAVEPOINT ' ) );
			if ( isset( $this->savepoints[ $name ] ) ) { unset( $this->savepoints[ $name ] ); return true; }
			$this->last_error = 'SAVEPOINT ' . $name . ' does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $sql ) { $this->state = 1; $this->savepoints = array(); return true; }
		if ( 'COMMIT' === $sql || 'ROLLBACK' === $sql ) { $this->state = 0; $this->savepoints = array(); return true; }
		return true;
	}
}

$GLOBALS['wpdb'] = new MAD4B_Fake_Transaction_DB();

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-database-transaction-guard.php';

$check = static function ( $condition, $message ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL database-transaction-guard-runtime: {$message}\n" ); exit( 1 ); }
};
$code = static function ( $value ) { return is_wp_error( $value ) ? $value->get_error_code() : ''; };

MAD4B_SCP_Schema::$ready = false;
$blocked = MAD4B_SCP_Database_Transaction_Guard::begin( 'test', array( 'operation_heads' ), true );
$check( 'mad4b_database_transactional_storage_not_ready' === $code( $blocked ), 'nontransactional storage was admitted' );
$check( 0 === $GLOBALS['wpdb']->state, 'storage rejection started a transaction' );

MAD4B_SCP_Schema::$ready = true;
$GLOBALS['wpdb']->state = 1;
$nested = MAD4B_SCP_Database_Transaction_Guard::begin( 'test', array( 'operation_heads' ), true );
$check( 'mad4b_database_nested_transaction_denied' === $code( $nested ), 'caller-owned transaction was not denied' );
$check( 1 === $GLOBALS['wpdb']->state, 'nested denial implicitly committed or rolled back caller transaction' );

$GLOBALS['wpdb']->state = 0;
$lease = MAD4B_SCP_Database_Transaction_Guard::begin( 'test', array( 'operation_heads' ), true );
$check( is_array( $lease ) && 1 === $GLOBALS['wpdb']->state, 'owned transaction did not start' );
$reentrant = MAD4B_SCP_Database_Transaction_Guard::begin( 'nested', array( 'operation_heads' ), false );
$check( 'mad4b_database_transaction_reentrant_denied' === $code( $reentrant ), 'reentrant MAD4B transaction was admitted' );

$wrong = $lease;
$wrong['token'] = str_repeat( '0', 32 );
$wrong_commit = MAD4B_SCP_Database_Transaction_Guard::commit( $wrong );
$check( 'mad4b_database_transaction_ownership_invalid' === $code( $wrong_commit ), 'wrong ownership token committed transaction' );
$check( 1 === $GLOBALS['wpdb']->state, 'wrong ownership token changed transaction state' );
$check(MAD4B_SCP_Database_Transaction_Guard::lease_is_current($lease),'exact lease current');
$check(MAD4B_SCP_Database_Transaction_Guard::lease_termination_state($lease)==='ACTIVE','active not terminated');
$check(MAD4B_SCP_Database_Transaction_Guard::observe_lease_continuity($lease),'exact marker observed');
$observation = MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction( $lease );
$check( is_array( $observation ) && $observation['owned_transaction_active'] && !$observation['authorizing'] && !isset($observation['token']), 'owned observation not authorizing' );
$wrong = $lease;$wrong['database_topology']['connection_fingerprint'] = str_repeat('d',64);
$check( 'mad4b_database_transaction_ownership_invalid' === $code(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($wrong)), 'modified topology was accepted' );
$check( 'mad4b_database_transaction_ownership_invalid' === $code(MAD4B_SCP_Database_Transaction_Guard::commit($wrong)), 'modified topology committed' );
$wrong = $lease;$wrong['connection_fingerprint'] = str_repeat('d',64);
$check( 'mad4b_database_transaction_ownership_invalid' === $code(MAD4B_SCP_Database_Transaction_Guard::rollback($wrong)), 'modified fingerprint rolled back' );
$check( 1 === $GLOBALS['wpdb']->state, 'invalid lease changed transaction state' );
MAD4B_SCP_Database_Topology::$fingerprint = str_repeat('d',64);
$check( 'mad4b_database_topology_writer_changed' === $code(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)), 'writer change was accepted' );
MAD4B_SCP_Database_Topology::$fingerprint = str_repeat('b',64);
$check( true === MAD4B_SCP_Database_Transaction_Guard::commit( $lease ), 'owned transaction could not commit' );
$check( 'mad4b_database_transaction_ownership_invalid' === $code(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)), 'completed lease reused' );

$check( 0 === $GLOBALS['wpdb']->state, 'commit did not leave transaction state clean' );
$check(!MAD4B_SCP_Database_Transaction_Guard::lease_is_current($lease),'completed lease not current');
$check(MAD4B_SCP_Database_Transaction_Guard::lease_termination_state($lease)==='COMMIT_VERIFIED','exact commit receipt');
$check(MAD4B_SCP_Database_Transaction_Guard::lease_termination_state($wrong)==='UNKNOWN','modified lease has no receipt');


$lease = MAD4B_SCP_Database_Transaction_Guard::begin( 'rollback', array( 'operation_heads' ), false );
$check( is_array( $lease ) && true === MAD4B_SCP_Database_Transaction_Guard::rollback( $lease ), 'owned rollback failed' );
$check( 0 === $GLOBALS['wpdb']->state, 'rollback did not leave transaction state clean' );
$check(MAD4B_SCP_Database_Transaction_Guard::lease_termination_state($lease)==='ROLLBACK_VERIFIED','exact rollback receipt');

foreach ( ['commit','rollback'] as $finish ) {
    $lease=MAD4B_SCP_Database_Transaction_Guard::begin('replacement',[],true);
    $check(is_array($lease),'replacement lease begin');
    $wpdb=$GLOBALS['wpdb'];
    $wpdb->query('COMMIT');
    $wpdb->query('START TRANSACTION');
    $check(1===MAD4B_SCP_Database_Transaction_Guard::transaction_state(),'replacement is open');
    $check('mad4b_database_transaction_owned_state_lost'===$code(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)),'replacement observation refused');
    $offset=count($wpdb->queries);
    $result=MAD4B_SCP_Database_Transaction_Guard::$finish($lease);
    $check('mad4b_database_transaction_'.$finish.'_state_lost'===$code($result),'replacement termination refused');
    $check(!in_array(strtoupper($finish),array_slice($wpdb->queries,$offset),true)&&$wpdb->state===1,'foreign transaction remains untouched');
    $check(MAD4B_SCP_Database_Transaction_Guard::lease_termination_state($lease)==='UNKNOWN','replacement outcome not certified');
    $wpdb->query('ROLLBACK');
    echo "PASS replacement $finish denied\n";
}

$GLOBALS['wpdb']->state_available = false;
$unknown = MAD4B_SCP_Database_Transaction_Guard::preflight( array( 'operation_heads' ), false );
$check( 'mad4b_database_transaction_state_unavailable' === $code( $unknown ), 'unknown transaction state failed open' );

echo "mad4b.database-transaction-guard.runtime.v1: PASS\n";
