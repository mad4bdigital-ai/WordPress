<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Candidate transactional native writer. Only callable in an isolated acceptance fixture until admitted. */
final class MAD4B_SCP_JetEngine_Definition_Executor {
	public static function execute_fixture( array $input ) {
		global $wpdb;
		if ( PHP_SAPI !== 'cli' || ! defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) || ! MAD4B_JE_ISOLATED_FIXTURE
			|| ABSPATH !== '/fixture-wp/' || $wpdb->get_var( 'SELECT DATABASE()' ) !== 'resource_fixture'
			|| $wpdb->prefix !== 'fixture_' || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'jetengine_writer_not_admitted', 'Only the isolated acceptance fixture is admitted.' );
		}
		$kind = $input['resource_kind'] ?? '';
		$id = $input['resource_id'] ?? '';
		if ( ! in_array( $kind, array( 'post_type', 'taxonomy' ), true ) || ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'jetengine_storage_not_admitted', 'Transactional metadata definitions only.' );
		$data = 'taxonomy' === $kind ? jet_engine()->taxonomies->data : jet_engine()->cpt->data;
		$table = Jet_Engine_DB::tables( $data->table, 'name' );
		if ( ! is_string( $table ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) return new WP_Error( 'jetengine_invalid_table', 'Native table identity not resolved.' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'jetengine_transaction_unavailable', 'Independent InnoDB transaction required.' );
		$committed = false;
		try {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
			if ( ! is_array( $row ) || $wpdb->last_error ) throw new RuntimeException( 'locked_definition_missing' );
			$data->reset_raw_cache();
			jet_engine()->db->query_cache = array();
			$internal = MAD4B_SCP_JetEngine_Definition_Plan::plan( array_replace( $input, array( 'include_preflight' => true ) ), true );
			if ( is_wp_error( $internal ) ) return $internal;
			$plan = $internal['plan'];
			$r = $internal['resource'];
			$source = $r['row'];
			ksort( $source ); $compare = $row; ksort( $compare );
			if ( $source !== $compare ) throw new RuntimeException( 'locked_native_preimage_mismatch' );
			if ( ! is_string( $input['plan_sha256'] ?? null ) || ! hash_equals( $plan['plan_sha256'], $input['plan_sha256'] ) ) throw new RuntimeException( 'stale_plan' );
			$preflight = $plan['native_preflight'];
			if ( ! $preflight['rest_route_verified'] || ! $preflight['payload_ready'] || $preflight['storage']['review_required']
				|| ! $plan['candidate_preserves_other_fields'] || $plan['native_touches_other_fields'] || $plan['unrecognized_settings']
				|| ! empty( $r['args']['delete_metadata'] ) ) throw new RuntimeException( 'native_preflight_not_eligible' );
			if ( ! $plan['changed'] ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			$editor = $data->get_item_for_edit( $id );
			if ( ( $editor['general_settings']['slug'] ?? null ) !== $row['slug'] || ( $editor['meta_fields'] ?? null ) !== $r['fields'] ) throw new RuntimeException( 'editor_preimage_mismatch' );
			$editor['id'] = $id;
			$editor['meta_fields'] = $internal['native'];
			$request = new WP_REST_Request( 'POST', $preflight['native_route'] );
			$request->set_body_params( $editor );
			$response = rest_do_request( $request );
			if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'native_save_failed' );
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'native_transaction_lost' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id=%d", $id ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['meta_fields'] ) !== $internal['native'] ) throw new RuntimeException( 'native_readback_mismatch' );
			$old_settings = $row; $new_settings = $after;
			unset( $old_settings['meta_fields'], $new_settings['meta_fields'] );
			ksort( $old_settings ); ksort( $new_settings );
			if ( $old_settings !== $new_settings ) throw new RuntimeException( 'unrelated_definition_settings_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'commit_failed' );
			$committed = true;
			return array( 'changed' => true, 'verified' => true, 'fixture_only' => true, 'field_count' => count( $internal['native'] ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'jetengine_fixture_write_failed', $e->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
			$data->reset_raw_cache();
			jet_engine()->db->query_cache = array();
		}
	}
}
