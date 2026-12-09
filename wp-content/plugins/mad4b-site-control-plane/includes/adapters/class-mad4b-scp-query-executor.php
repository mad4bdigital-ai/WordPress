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

	/** Native bounded update. Independent of fixture-only execution. */
    private static function reject( $code ) { return new WP_Error( $code, $code ); }
    public static function update_existing_query( $input ) {
        if ( ! is_array( $input ) || ! function_exists( 'current_user_can' ) ||
             ! current_user_can( 'manage_options' ) ) return self::reject( 'query_update_admin_required' );
        $query_id = $input['query_id'] ?? null;
        $sha = $input['expected_args_sha256'] ?? null;
        $taxonomy = $input['taxonomy'] ?? null;
        $slug = $input['term_slug'] ?? null;
        $lang = $input['language_code'] ?? null;
        if ( ! is_string( $query_id ) || ! ctype_digit( $query_id ) ||
             (int) $query_id < 1 ||
             ! is_string( $sha ) || ! preg_match( '/^[a-f0-9]{64}$/D', $sha ) ||
             ! is_string( $taxonomy ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,90}$/D', $taxonomy ) ||
             ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]*$/D', $slug ) ||
             ! is_string( $lang ) || ! preg_match( '/^[a-z]{2,3}$/D', $lang ) )
            return self::reject( 'query_update_invalid_input' );
        $guard = 'MAD4B_SCP_Provider_Compatibility_Certification';
        if ( ! class_exists( $guard, false ) || ! method_exists( $guard, 'mutation_guard' ) ||
             true !== $guard::mutation_guard( 'jetengine', 'jetengine/update-existing-query' ) )
            return self::reject( 'query_update_provider_not_certified' );
        $term = 'MAD4B_SCP_Jet_Query_Native_Term_Resolver';
        $transaction = 'MAD4B_SCP_Jet_Query_Bounded_Transaction';
        $store_class = 'MAD4B_SCP_Jet_Query_Wpdb_Transaction_Store';
        if ( ! class_exists( $term, false ) || ! class_exists( $transaction, false ) ||
             ! class_exists( $store_class, false ) )
            return self::reject( 'query_update_native_components_missing' );
        $local = $term::find( $taxonomy, $slug, $lang );
        if ( ! is_array( $local ) ) return self::reject( 'query_update_local_term_ambiguous' );
        global $wpdb;
        if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) ||
             ! preg_match( '/^[A-Za-z0-9_]+$/D', $wpdb->prefix ) )
            return self::reject( 'query_update_storage_unavailable' );
        $table = $wpdb->prefix . 'jet_post_types';
        $sql = $wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE id=%d AND status=%s LIMIT 2",
            (int) $query_id, 'query'
        );
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        if ( ! is_array( $rows ) || count( $rows ) !== 1 ||
             (string) $rows[0]['id'] !== $query_id )
            return self::reject( 'query_update_identity_unresolved' );
        $row = $rows[0];
        if ( ! isset( $row['args'] ) || ! is_string( $row['args'] ) ||
             ! hash_equals( $sha, hash( 'sha256', $row['args'] ) ) )
            return self::reject( 'query_update_stale' );
        $args = @unserialize( $row['args'], array( 'allowed_classes' => false ) );
        $clause = is_array( $args ) ? ( $args['posts']['tax_query'][0] ?? null ) : null;
        if ( ! is_array( $clause ) || ! isset( $clause['_id'] ) ||
             ( $clause['taxonomy'] ?? null ) !== $taxonomy )
            return self::reject( 'query_update_invalid_clause' );
        $decision = array(
            'target_query_id' => $query_id,
            'target_raw_args_sha256' => $sha,
            'field_path' => 'args.posts.tax_query[0].terms',
            'local_term_id' => (string) $local['id'],
            'term_identity' => array( 'taxonomy' => $taxonomy,
                'slug' => $slug, 'language_code' => $lang ),
            'target_tax_clause_id' => (string) $clause['_id'],
            'source_tax_clause_id' => (string) $clause['_id'],
            'before' => (string) ( $clause['terms'] ?? '' ),
            'target_local_settings_preserved' => true,
            'write_admitted' => false,
        );
        $prepared = $transaction::prepare( $row, $decision, array( $term, 'resolve' ) );
        if ( is_wp_error( $prepared ) ) return $prepared;
        $native_data = null;
        $native_query_db = null;
        if ( class_exists( '\Jet_Engine\Query_Builder\Manager' ) ) {
            $native = \Jet_Engine\Query_Builder\Manager::instance();
            if ( is_object( $native ) && isset( $native->data ) ) $native_data = $native->data;
        }
        if ( function_exists( 'jet_engine' ) ) {
            $provider = jet_engine();
            if ( is_object( $provider ) && isset( $provider->db ) && is_object( $provider->db ) )
                $native_query_db = $provider->db;
        }
        $store = new $store_class( $wpdb, $native_data, $native_query_db );
        $result = $transaction::apply_isolated( $store, $prepared );
        if ( is_wp_error( $result ) ) return $result;
        return array(
            'contract' => 'mad4b.jet-query.existing-update.v1',
            'query_id' => (string) $query_id,
            'changed' => ! empty( $result['changed'] ),
            'local_term_id' => (string) $local['id'],
            'before_sha256' => $result['before_sha256'] ?? $sha,
            'after_sha256' => $result['after_sha256'] ?? $sha,
            'cache_reset_ok' => $result['cache_reset_ok'] ?? true,
            'rollback_receipt_retained_on_server' => false,
        );
    }
}
