<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-smart-filter-intelligence.php';

/** Isolated native REST save qualification; never admitted as a live writer. */
final class MAD4B_SCP_Smart_Filter_Executor {
	public static function execute_fixture( array $input ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE || ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture' || $wpdb->prefix !== 'fixture_' || wp_using_ext_object_cache() || ! current_user_can( 'manage_options' ) ) return new WP_Error( 'smart_filter_writer_not_admitted', 'Isolated fixture only.' );
		$id = $input['filter_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! current_user_can( 'edit_post', $id ) ) return new WP_Error( 'smart_filter_identity_invalid', 'Exact editable filter required.' );
		foreach ( array( $wpdb->posts, $wpdb->postmeta ) as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ) ) return new WP_Error( 'smart_filter_storage_invalid', 'InnoDB required.' );
		}
		if ( '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'smart_filter_transaction_unavailable', 'Independent transaction required.' );
		$committed = false;
		try {
			$post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $id ), ARRAY_A );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id FOR UPDATE", $id ), ARRAY_A );
			if ( ! is_array( $post ) || $wpdb->last_error || $post['post_type'] !== jet_smart_filters()->post_type->slug() ) throw new RuntimeException( 'filter_locked_identity_missing' );
			clean_post_cache( $id ); wp_cache_delete( $id, 'post_meta' );
			$internal = MAD4B_SCP_Smart_Filter_Intelligence::plan( $input, true );
			if ( is_wp_error( $internal ) ) return $internal;
			$p = $internal['plan'];
			if ( ! is_string( $input['plan_sha256'] ?? null ) || ! hash_equals( $p['plan_sha256'], $input['plan_sha256'] ) ) throw new RuntimeException( 'filter_plan_stale' );
			if ( ! $p['changed'] ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			$key = $p['key']; $value = $internal['value'];
			$expected = $rows; $matches = 0;
			foreach ( $expected as &$row ) if ( $row['meta_key'] === $key ) { ++$matches; $row['meta_value'] = is_array( $value ) ? maybe_serialize( $value ) : (string) $value; }
			unset( $row );
			if ( 1 !== $matches ) throw new RuntimeException( 'filter_meta_identity_ambiguous' );
			$api = jet_smart_filters()->rest_api; $route = '/' . trim( $api->get_route( 'filter' ), '/' );
			$endpoint = $api->get_endpoints()['filter'] ?? null; $verified = false;
			foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
				if ( rtrim( $pattern, '/' ) !== $route ) continue;
				foreach ( $handlers as $handler ) {
					$cb = $handler['callback'] ?? null;
					if ( $endpoint && ! empty( $handler['methods']['POST'] ) && is_array( $cb ) && $cb[0] === $endpoint && $cb[1] === 'callback' ) $verified = true;
				}
			}
			if ( ! $verified ) throw new RuntimeException( 'filter_native_route_unverified' );
			$req = new WP_REST_Request( 'POST', $route ); $req->set_body_params( array( 'id' => $id, 'data' => array( $key => wp_slash( $value ) ) ) );
			$res = rest_do_request( $req );
			if ( $res->is_error() || (int) $res->get_data() !== $id ) throw new RuntimeException( 'filter_native_save_failed' );
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'filter_transaction_lost' );
			$after = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id", $id ), ARRAY_A );
			if ( $expected !== $after ) throw new RuntimeException( 'filter_meta_readback_mismatch' );
			$post_after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d", $id ), ARRAY_A );
			foreach ( array( 'post_modified', 'post_modified_gmt' ) as $field ) { unset( $post[$field], $post_after[$field] ); }
			if ( $post !== $post_after ) throw new RuntimeException( 'filter_post_readback_mismatch:' . implode( ',', array_keys( array_diff_assoc( $post, $post_after ) ) ) );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'filter_commit_failed' );
			$committed = true; return array( 'changed' => true, 'verified' => true, 'fixture_only' => true );
		} catch ( Throwable $e ) { return new WP_Error( 'smart_filter_fixture_save_failed', $e->getMessage() ); }
		finally { if ( ! $committed ) $wpdb->query( 'ROLLBACK' ); clean_post_cache( $id ); wp_cache_delete( $id, 'post_meta' ); }
	}
}
