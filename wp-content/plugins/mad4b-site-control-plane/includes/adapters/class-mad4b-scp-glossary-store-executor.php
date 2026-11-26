<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-glossary-store-intelligence.php';
final class MAD4B_SCP_Glossary_Store_Executor {
	public static function execute_fixture( array $i ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE || ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture' || $wpdb->prefix !== 'fixture_' || wp_using_ext_object_cache() || ! current_user_can( 'manage_options' ) ) return new WP_Error( 'definition_writer_not_admitted', 'Isolated fixture only.' );
		$d = MAD4B_SCP_Glossary_Store_Intelligence::provider( $i['family'] ?? '' ); $id = $i['id'] ?? '';
		if ( ! $d || ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'definition_identity_invalid', 'Exact native definition required.' );
		$table = Jet_Engine_DB::tables( $d->table, 'name' );
		if ( ! is_string( $table ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) || 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ) || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'definition_transaction_unavailable', 'Independent InnoDB transaction required.' );
		$committed = false;
		try {
			$status = 'glossary' === $i['family'] ? 'glossary' : 'data-store';
			$before = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d AND status=%s FOR UPDATE", $id, $status ), ARRAY_A );
			if ( ! is_array( $before ) || $wpdb->last_error ) throw new RuntimeException( 'definition_locked_identity_missing' );
			$x = MAD4B_SCP_Glossary_Store_Intelligence::plan( $i, true );
			if ( is_wp_error( $x ) ) return $x;
			if ( $x['before'] !== $before || ! is_string( $i['plan_sha256'] ?? null ) || ! hash_equals( $x['plan']['plan_sha256'], $i['plan_sha256'] ) ) throw new RuntimeException( 'definition_plan_stale' );
			if ( ! $x['plan']['changed'] ) return array( 'changed' => false, 'verified' => true );
			$candidate = $x['candidate'];
			if ( 'glossary' === $i['family'] ) {
				$args = maybe_unserialize( $candidate['args'] ); $labels = maybe_unserialize( $candidate['labels'] );
				if ( ! is_array( $args ) || ! is_array( $labels ) || ( $args['source'] ?? 'manual' ) !== 'manual' ) throw new RuntimeException( 'glossary_external_source_unqualified' );
				$d->set_request( array_merge( $args, $labels, array( 'id' => $id, 'fields' => maybe_unserialize( $candidate['meta_fields'] ) ) ) );
				$result = $d->edit_item( false );
			} else {
				// Use the native storage primitive, not the dashboard whole-family delete/reinsert.
				$result = $d->update_item_in_db( array( 'id' => $id, 'labels' => maybe_unserialize( $candidate['labels'] ) ) );
			}
			if ( (string) $result !== $id || $wpdb->last_error || '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'definition_save_failed' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d", $id ), ARRAY_A );
			if ( $after !== $candidate ) throw new RuntimeException( 'definition_readback_mismatch' );
			do_action( 'mad4b_scp_fixture_definition_after_readback', $id );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'definition_commit_failed' );
			$committed = true; return array( 'changed' => true, 'verified' => true );
		} catch ( Throwable $e ) { return new WP_Error( 'definition_fixture_failed', $e->getMessage() ); }
		finally { if ( ! $committed ) $wpdb->query( 'ROLLBACK' ); $d->reset_raw_cache(); jet_engine()->db->query_cache = array(); }
	}
}
