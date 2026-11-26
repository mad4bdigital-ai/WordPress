<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-query-intelligence.php';

/** Native save qualification in the isolated fixture only; not an admitted runtime writer. */
final class MAD4B_SCP_Query_Executor {
	public static function execute_fixture( array $input ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE
			|| ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture'
			|| $wpdb->prefix !== 'fixture_' || wp_using_ext_object_cache() || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'query_writer_not_admitted', 'Only isolated fixture execution is admitted.' );
		}
		$id = $input['query_id'] ?? '';
		if ( ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'query_identity_invalid', 'Exact native query ID required.' );
		$data = \Jet_Engine\Query_Builder\Manager::instance()->data;
		$table = Jet_Engine_DB::tables( $data->table, 'name' );
		if ( ! is_string( $table ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) return new WP_Error( 'query_table_invalid', 'Native table unavailable.' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'query_transaction_unavailable', 'Independent InnoDB transaction required.' );
		$committed = false;
		try {
			$before = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id=%d AND status=%s FOR UPDATE", $id, 'query' ), ARRAY_A );
			if ( ! is_array( $before ) || $wpdb->last_error ) throw new RuntimeException( 'query_locked_identity_missing' );
			$data->reset_raw_cache(); jet_engine()->db->query_cache = array();
			$internal = MAD4B_SCP_Query_Intelligence::plan( $input, true );
			if ( is_wp_error( $internal ) ) return $internal;
			$plan = $internal['plan'];
			if ( $internal['row'] !== $before || ! is_string( $input['plan_sha256'] ?? null ) || ! hash_equals( $plan['plan_sha256'], $input['plan_sha256'] ) ) throw new RuntimeException( 'query_plan_stale' );
			if ( ! $plan['changed'] ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			$args = maybe_unserialize( $before['args'] );
			$labels = maybe_unserialize( $before['labels'] );
			if ( ! is_array( $args ) || ! is_array( $labels ) || ! empty( $args['api_endpoint'] ) ) throw new RuntimeException( 'query_public_endpoint_not_admitted' );
			$endpoint = jet_engine()->api->get_endpoints()['edit-query'] ?? null;
			$route = jet_engine()->api->get_route( 'edit-query' ) . $id;
			$verified = false;
			foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
				if ( 1 !== @preg_match( '~^' . $pattern . '$~iD', $route ) ) continue;
				foreach ( $handlers as $handler ) {
					$cb = $handler['callback'] ?? null;
					if ( $endpoint && ! empty( $handler['methods']['POST'] ) && is_array( $cb ) && $cb[0] === $endpoint && $cb[1] === 'callback' ) $verified = true;
				}
			}
			if ( ! $verified ) throw new RuntimeException( 'query_native_route_unverified' );
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_body_params( array( 'id' => $id, 'general_settings' => array_merge( $internal['candidate'], array( 'name' => $labels['name'] ?? '' ) ), 'meta_fields' => maybe_unserialize( $before['meta_fields'] ) ) );
			$response = rest_do_request( $request );
			if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'query_native_save_failed' );
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'query_transaction_lost' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id=%d", $id ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['args'] ) !== $internal['candidate'] ) throw new RuntimeException( 'query_candidate_readback_mismatch' );
			unset( $before['args'], $after['args'] );
			if ( $before !== $after ) throw new RuntimeException( 'query_unrelated_settings_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'query_commit_failed' );
			$committed = true;
			return array( 'changed' => true, 'verified' => true, 'fixture_only' => true );
		} catch ( Throwable $e ) {
			return new WP_Error( 'query_fixture_save_failed', $e->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
			$data->reset_raw_cache(); jet_engine()->db->query_cache = array();
			wp_cache_delete( 'rewrite_rules', 'options' ); wp_cache_delete( 'alloptions', 'options' );
		}
	}
}
