<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native save preflight; endpoint discovery and storage projection do not confer write authority. */
final class MAD4B_SCP_JetEngine_Definition_Preflight {
	// Resource protocol mappings, not a list of supported field types.
	private const EDITORS = array(
		'post_type' => 'edit-post-type', 'taxonomy' => 'edit-taxonomy',
		'meta_box' => 'edit-meta-box', 'options_page' => 'edit-options-page',
		'relation' => 'edit-relation', 'content_type' => 'edit-content-type',
	);

	public static function inspect( array $resource, array $candidate ) {
		$j = jet_engine();
		$kind = $resource['kind'];
		$id = $resource['id'];
		$endpoint_name = self::EDITORS[$kind] ?? '';
		$endpoint = $j->api->get_endpoints()[$endpoint_name] ?? null;
		$route = null;
		$callback_sha = null;
		$id_matches = false;
		if ( is_object( $endpoint ) && $endpoint->get_name() === $endpoint_name && 'POST' === $endpoint->get_method() && is_callable( array( $endpoint, 'callback' ) ) ) {
			$route = $j->api->get_route( $endpoint_name ) . rawurlencode( $id );
			$id_matches = 1 === preg_match( '~^(?:' . $endpoint->get_query_params() . ')$~D', $id );
			$reflection = new ReflectionMethod( $endpoint, 'callback' );
			$file = $reflection->getFileName();
			if ( $file && is_readable( $file ) ) $callback_sha = hash_file( 'sha256', $file );
		}
		$registered = false;
		global $wp_rest_server;
		if ( $id_matches && $callback_sha && did_action( 'rest_api_init' ) && is_object( $wp_rest_server ) ) {
			foreach ( $wp_rest_server->get_routes() as $pattern => $handlers ) {
				if ( 1 !== @preg_match( '~^' . $pattern . '$~iD', $route ) ) continue;
				foreach ( $handlers as $handler ) {
					$cb = $handler['callback'] ?? null;
					if ( ! empty( $handler['methods']['POST'] ) && is_array( $cb ) && ( $cb[0] ?? null ) === $endpoint && ( $cb[1] ?? null ) === 'callback' ) $registered = true;
				}
			}
		}
		// Construct exactly the native editor envelope. Never dispatch it in preflight.
		$editor = $resource['provider']->get_item_for_edit( $id );
		$payload = null;
		if ( is_array( $editor ) ) {
			switch ( $kind ) {
				case 'post_type':
				case 'taxonomy':
				case 'meta_box':
					if ( isset( $editor['general_settings'], $editor['meta_fields'] ) ) {
						$payload = $editor;
						$payload['meta_fields'] = $candidate;
					}
					break;
				case 'options_page':
					if ( isset( $editor['general_settings'], $editor['fields'] ) ) {
						$payload = $editor;
						$payload['fields'] = $candidate;
					}
					break;
				case 'relation':
					if ( is_array( $editor['args'] ?? null ) ) {
						$payload = array( 'args' => $editor['args'] );
						$payload['args']['meta_fields'] = $candidate;
					}
					break;
				case 'content_type':
					if ( is_array( $editor['args'] ?? null ) && isset( $editor['slug'] ) ) {
						$payload = array( 'general_settings' => array_replace( $editor['args'], array( 'slug' => $editor['slug'], 'name' => $editor['name'] ?? '' ) ), 'meta_fields' => $candidate );
					}
					break;
			}
		}
		if ( is_array( $payload ) ) $payload['id'] = $id;
		$storage = self::storage( $resource, $candidate );
		$blockers = array( 'context_and_behavioral_qualification_required' );
		if ( ! $id_matches ) $blockers[] = 'native_route_identity_unmatched';
		if ( ! $registered ) $blockers[] = 'native_rest_route_not_verified';
		if ( ! $payload ) $blockers[] = 'native_editor_payload_unresolved';
		if ( ! empty( $storage['review_required'] ) ) $blockers[] = 'storage_effect_review_required';
		return array(
			'endpoint' => $endpoint_name, 'native_route' => $route,
			'endpoint_callback_sha256' => $callback_sha,
			'native_id_matches_route' => $id_matches, 'rest_route_verified' => $registered,
			'payload_ready' => is_array( $payload ), 'payload_keys' => is_array( $payload ) ? array_keys( $payload ) : array(),
			'payload_sha256' => is_array( $payload ) ? hash( 'sha256', serialize( $payload ) ) : null,
			'storage' => $storage, 'relation_editor_contract' => 'relation' === $kind ? self::relation_editor_contract() : null, 'blockers' => $blockers,
			'write_qualified' => false,
		);
	}

	/** Source evidence from the exact installed relation editor declaration. */
	public static function relation_editor_contract() {
		$file = jet_engine()->plugin_path( 'includes/components/relations/pages/edit.php' );
		$source = is_readable( $file ) ? file_get_contents( $file ) : '';
		$out = array( 'allowed_types' => array(), 'disabled' => array(), 'source_sha256' => hash( 'sha256', $source ) );
		foreach ( array( 'allowed_types', 'disabled' ) as $key ) {
			if ( preg_match( "/'" . $key . "'\\s*=>\\s*array\\(([^)]*)\\)/s", $source, $match ) ) {
				preg_match_all( "/'([a-zA-Z0-9_-]+)'/", $match[1], $values );
				$out[$key] = array_values( array_unique( $values[1] ) );
			}
		}
		return $out;
	}

	private static function storage( array $resource, array $candidate ) {
		$kind = $resource['kind'];
		$old = $resource['fields'];
		$args = $resource['args'];
		$provider = $resource['provider'];
		$mode = 'wordpress_meta';
		$before = $after = null;
		$db = null;
		$review = false;
		$relation_evidence = null;
		if ( 'content_type' === $kind && is_callable( array( $provider, 'get_sql_columns_from_fields' ) ) ) {
			$mode = 'cct_columns';
			$service = $provider->get_service_fields( $args );
			$before = $provider->get_sql_columns_from_fields( array_merge( $old, $service ) );
			$after = $provider->get_sql_columns_from_fields( array_merge( $candidate, $service ) );
			$registered = \Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->get_content_type_by_id( (int) $resource['id'] );
			if ( is_object( $registered ) && isset( $registered->db ) ) $db = $registered->db;
			$review = true; // native save can adjust existing columns even if projections match.
		} elseif ( 'post_type' === $kind && ! empty( $args['custom_storage'] ) ) {
			$mode = 'custom_meta_columns';
			$manager = \Jet_Engine\CPT\Custom_Tables\Manager::instance();
			$slug = $resource['row']['slug'];
			$before = array_fill_keys( $manager->prepare_fields( $old, $slug )['as_columns'], 'native_column' );
			$after = array_fill_keys( $manager->prepare_fields( $candidate, $slug )['as_columns'], 'native_column' );
			$db = $manager->get_db_instance( $slug, array_keys( $before ) );
			$review = true;
		} elseif ( 'meta_box' === $kind ) {
			$mode = 'shared_option_definition';
			$review = true; // option-level concurrency and cache coherence.
		} elseif ( 'options_page' === $kind ) {
			$mode = 'options_' . ( $args['storage_type'] ?? 'default' );
			$review = true;
		} elseif ( 'relation' === $kind ) {
			$mode = 'relation_storage';
			$review = true;
			$instance = jet_engine()->relations->get_active_relations( $resource['id'] );
			$relation_evidence = array( 'mode' => empty( $args['db_table'] ) ? 'shared' : 'dedicated', 'type' => $args['type'] ?? null, 'parent_object' => $args['parent_object'] ?? null, 'child_object' => $args['child_object'] ?? null, 'runtime_registered' => is_object( $instance ), 'tables' => array() );
			if ( is_object( $instance ) ) {
				global $wpdb;
				foreach ( array( 'edges' => 'db', 'metadata' => 'meta_db' ) as $role => $prop ) {
					$native = $instance->$prop ?? null;
					$table = is_object( $native ) && is_callable( array( $native, 'table' ) ) ? $native->table() : '';
					if ( ! is_string( $table ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) continue;
					$exists = $native->is_table_exists();
					$relation_evidence['tables'][$role] = array( 'exists' => $exists, 'row_count' => null );
					if ( $exists ) {
						$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE rel_id=%s", $resource['id'] ) );
						if ( null !== $count && ! $wpdb->last_error ) $relation_evidence['tables'][$role]['row_count'] = (int) $count;
					}
				}
			}
		}
		$delta = null;
		if ( is_array( $before ) && is_array( $after ) ) {
			$changed = array();
			foreach ( array_intersect_key( $after, $before ) as $key => $type ) if ( $type !== $before[$key] ) $changed[$key] = array( 'from' => $before[$key], 'to' => $type );
			$delta = array( 'add' => array_diff_key( $after, $before ), 'remove' => array_diff_key( $before, $after ), 'change' => $changed );
		}
		$physical = null;
		if ( is_object( $db ) && is_callable( array( $db, 'get_columns_list' ) ) && is_callable( array( $db, 'is_table_exists' ) ) && $db->is_table_exists() ) {
			$columns = $db->get_columns_list();
			if ( is_array( $columns ) && $columns ) {
				ksort( $columns );
				$physical = array( 'column_count' => count( $columns ), 'column_sha256' => hash( 'sha256', serialize( $columns ) ), 'missing_projected_existing_columns' => array_values( array_diff( array_keys( $before ), array_keys( $columns ) ) ), 'candidate_column_names_already_present' => array_values( array_intersect( array_keys( $delta['add'] ), array_keys( $columns ) ) ) );
			}
		}
		return array( 'mode' => $mode, 'review_required' => $review, 'projected_column_delta' => $delta, 'physical_column_evidence' => $physical, 'physical_schema_verified' => false, 'relation_evidence' => $relation_evidence, 'ddl_possible' => in_array( $mode, array( 'cct_columns', 'custom_meta_columns' ), true ), 'transactional_rollback_sufficient' => false );
	}
}
