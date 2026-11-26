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
		if ( 'meta_box' === $kind ) return self::execute_shared_option_fixture( $input );
		if ( ! in_array( $kind, array( 'post_type', 'taxonomy', 'options_page' ), true ) || ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'jetengine_storage_not_admitted', 'Transactional metadata definitions only.' );
		$data = 'options_page' === $kind ? jet_engine()->options_pages->data : ( 'taxonomy' === $kind ? jet_engine()->taxonomies->data : jet_engine()->cpt->data );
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
			if ( ! $preflight['rest_route_verified'] || ! $preflight['payload_ready'] || ( $preflight['storage']['review_required'] && ! ( 'options_page' === $kind && in_array( $preflight['storage']['mode'], array( 'options_default', 'options_separate' ), true ) ) )
				|| ! $plan['candidate_preserves_other_fields'] || $plan['native_touches_other_fields'] || $plan['unrecognized_settings']
				|| ! empty( $r['args']['delete_metadata'] ) ) throw new RuntimeException( 'native_preflight_not_eligible' );
			if ( ! $plan['changed'] ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			$editor = $data->get_item_for_edit( $id );
			$field_key = 'options_page' === $kind ? 'fields' : 'meta_fields';
			if ( ( $editor['general_settings']['slug'] ?? null ) !== $row['slug'] || ( $editor[$field_key] ?? null ) !== $r['fields'] ) throw new RuntimeException( 'editor_preimage_mismatch' );
			$editor['id'] = $id;
			$editor[$field_key] = $internal['native'];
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

	/** Shared option preimage must be locked and checked in its entirety. Fixture has no persistent object cache. */
	private static function execute_shared_option_fixture( array $input ) {
		global $wpdb;
		$id = $input['resource_id'] ?? '';
		$data = jet_engine()->meta_boxes->data;
		$option = $data->option_name;
		$table = $wpdb->options;
		if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,191}$/D', $id ) || wp_using_ext_object_cache() || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) return new WP_Error( 'jetengine_shared_option_not_admitted', 'Exact shared option and local cache required.' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'jetengine_transaction_unavailable', 'Independent InnoDB transaction required.' );
		$committed = false;
		try {
			$before = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE option_name=%s FOR UPDATE", $option ), ARRAY_A );
			$raw = is_array( $before ) ? maybe_unserialize( $before['option_value'] ) : null;
			if ( ! is_array( $raw ) || ! isset( $raw[$id] ) ) throw new RuntimeException( 'shared_option_identity_missing' );
			self::clear_option_cache( $option );
			$data->reset_raw_cache();
			$internal = MAD4B_SCP_JetEngine_Definition_Plan::plan( array_replace( $input, array( 'include_preflight' => true ) ), true );
			if ( is_wp_error( $internal ) ) return $internal;
			$plan = $internal['plan']; $r = $internal['resource']; $preflight = $plan['native_preflight'];
			if ( $raw[$id] !== $r['row'] || ! is_string( $input['plan_sha256'] ?? null ) || ! hash_equals( $plan['plan_sha256'], $input['plan_sha256'] ) ) throw new RuntimeException( 'shared_option_stale_plan' );
			if ( ! $preflight['payload_ready'] || ! $plan['candidate_preserves_other_fields'] || $plan['native_touches_other_fields'] || $plan['unrecognized_settings'] || ! empty( $r['args']['delete_metadata'] ) ) throw new RuntimeException( 'shared_option_preflight_not_eligible' );
			if ( ! $plan['changed'] ) return array( 'changed' => false, 'verified' => true, 'fixture_only' => true );
			$editor = $data->get_item_for_edit( $id );
			if ( ( $editor['meta_fields'] ?? null ) !== $r['fields'] || ( $editor['general_settings'] ?? null ) !== $r['args'] ) throw new RuntimeException( 'shared_option_editor_preimage_mismatch' );
			$editor['id'] = $id; $editor['meta_fields'] = $internal['native'];
			if ( $preflight['rest_route_verified'] ) {
				$request = new WP_REST_Request( 'POST', $preflight['native_route'] );
				$request->set_body_params( $editor );
				$response = rest_do_request( $request );
				if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'native_save_failed' );
				$transport = 'native_rest';
			} elseif ( ! $preflight['native_id_matches_route'] && $preflight['endpoint_callback_sha256'] && is_callable( array( $data, 'edit_item' ) ) ) {
				// Fixture-only native provider test for IDs the REST grammar cannot represent.
				// No fallback after a permission denial or failed REST request.
				$data->set_request( array( 'id' => $id, 'args' => $editor['general_settings'], 'meta_fields' => $editor['meta_fields'] ) );
				if ( ! $data->edit_item( false ) ) throw new RuntimeException( 'native_data_save_failed' );
				$transport = 'native_data';
			} else throw new RuntimeException( 'native_route_not_admitted' );
			if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) throw new RuntimeException( 'native_transaction_lost' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE option_name=%s", $option ), ARRAY_A );
			$expected = $raw;
			$expected[$id]['meta_fields'] = $internal['native'];
			if ( ! is_array( $after ) || maybe_unserialize( $after['option_value'] ) !== $expected ) throw new RuntimeException( 'shared_option_readback_mismatch' );
			unset( $before['option_value'], $after['option_value'] );
			if ( $before !== $after ) throw new RuntimeException( 'shared_option_metadata_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'commit_failed' );
			$committed = true;
			return array( 'changed' => true, 'verified' => true, 'fixture_only' => true, 'transport' => $transport );
		} catch ( Throwable $e ) {
			return new WP_Error( 'jetengine_fixture_shared_write_failed', $e->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
			self::clear_option_cache( $option );
			$data->reset_raw_cache();
		}
	}
	private static function clear_option_cache( $option ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
