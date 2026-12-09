<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * PRIVATE QUALIFICATION ADAPTER, not loaded by WordPress or an MCP ability.
 * Exact InnoDB CAS storage for a single existing Query Builder row. Applies
 * no changes until a separately authorized caller runs the bounded contract.
 */
final class MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store {
	private $wpdb;
	private $table;
	private $active = false;
	private $native_data;
	private $native_query_db;
	private $cache_reset_ok = true;
	public function __construct( $wpdb, $native_data = null, $native_query_db = null ) {
		$this->wpdb = $wpdb;
		$this->native_data = $native_data;
		$this->native_query_db = $native_query_db;
		$this->table = $wpdb->prefix . 'jet_post_types';
	}
	private function table_ok() { return is_string( $this->table ) && preg_match( '/^[A-Za-z0-9_]+$/D', $this->table ); }
	public function begin() {
		if ( $this->active || ! $this->table_ok() ) return false;
		$sql = $this->wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $this->table);
		if ( 'InnoDB' !== $this->wpdb->get_var( $sql ) ) return false;
		if ( '0' !== (string) $this->wpdb->get_var('SELECT @@in_transaction') ) return false;
		if ( false === $this->wpdb->query('START TRANSACTION') ) return false;
		$this->active = true;
		$this->cache_reset_ok = true;
		return true;
	}
	/** Read-only current row recheck for a genuine NO_OP; opens no transaction. */
	public function read_current( $id ) {
		if ( $this->active || ! $this->table_ok() || ! is_int( $id ) || $id < 1 ) return null;
		$sql = $this->wpdb->prepare("SELECT * FROM `{$this->table}` WHERE id=%d AND status=%s LIMIT 2", $id, 'query');
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) && count( $rows ) === 1 ? $rows[0] : null;
	}
	public function read_for_update( $id ) {
		if ( ! $this->active || ! $this->table_ok() || ! is_int( $id ) || $id < 1 ) return null;
		$sql = $this->wpdb->prepare("SELECT * FROM `{$this->table}` WHERE id=%d AND status=%s LIMIT 2 FOR UPDATE", $id, 'query');
		$rows = $this->wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) && count( $rows ) === 1 ? $rows[0] : null;
	}
	public function cas_args( $id, $previous, $replacement ) {
		if ( ! $this->active || ! $this->table_ok() || ! is_int( $id ) || $id < 1 ||
			! is_string( $previous ) || ! is_string( $replacement ) || $previous === $replacement ) return false;
		// BINARY comparison is an exact byte guard: it prevents a stale write.
		$sql = $this->wpdb->prepare("UPDATE `{$this->table}` SET args=%s WHERE id=%d AND status=%s AND BINARY args=BINARY %s LIMIT 1", $replacement, $id, 'query', $previous);
		return 1 === $this->wpdb->query( $sql );
	}
	public function commit() {
		if ( ! $this->active || false === $this->wpdb->query('COMMIT') ) return false;
		$this->active = false;
		// Invalidate *both* JetEngine native in-process caches after commit.
		// A failure here never pretends to undo an already durable write.
		if ( $this->native_data && method_exists( $this->native_data, 'reset_raw_cache' ) ) {
			try { $this->native_data->reset_raw_cache(); }
			catch ( Throwable $e ) { $this->cache_reset_ok = false; }
		}
		if ( is_object( $this->native_query_db ) && property_exists( $this->native_query_db, 'query_cache' ) ) {
			try { $this->native_query_db->query_cache = array(); }
			catch ( Throwable $e ) { $this->cache_reset_ok = false; }
		}
		return true;
	}
	public function cache_reset_ok() { return $this->cache_reset_ok; }
	public function rollback() {
		if ( ! $this->active ) return false;
		$r = $this->wpdb->query('ROLLBACK');
		$this->active = false;
		return false !== $r;
	}
}
