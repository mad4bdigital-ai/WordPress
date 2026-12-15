<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Query editor discovery and inert definition planning. Never evaluates queries or macros. */
final class MAD4B_SCP_Query_Intelligence {
	private static function manager() {
		$class = 'Jet_Engine\\Query_Builder\\Manager';
		return class_exists( $class, false ) ? $class::instance() : null;
	}
	private static function digest( $value ) { return hash( 'sha256', serialize( $value ) ); }
	private static function decode( $value ) {
		if ( is_string( $value ) && is_serialized( $value ) ) $value = unserialize( $value, array( 'allowed_classes' => false ) );
		return is_array( $value ) ? $value : array();
	}
	private static function bindings( $template ) {
		$out = array( 'query' => array(), 'dynamicQuery' => array(), 'generalSettings' => array() );
		// Capture only direct native Vue control bindings, including array-indexed controls.
		preg_match_all( '/(?:v-model|:value)="(query|dynamicQuery|generalSettings)\.([a-zA-Z0-9_]+)((?:\s*\[[^"\]]+\]\s*\.[a-zA-Z0-9_]+)*)"/', $template, $matches, PREG_SET_ORDER );
		foreach ( $matches as $m ) {
			$path = $m[2] . preg_replace( '/\s*\[[^\]]+\]\s*\./', '[].', $m[3] );
			$out[$m[1]][$path] = true;
		}
		foreach ( $out as &$paths ) { $paths = array_keys( $paths ); sort( $paths, SORT_STRING ); }
		unset( $paths );
		return $out;
	}
	public static function discover() {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'query_access_denied', 'Administrator permission required.' );
		$m = self::manager();
		if ( ! $m || ! isset( $m->editor, $m->data ) ) return new WP_Error( 'query_provider_unavailable', 'Native query editor unavailable.' );
		return self::discover_snapshot( $m );
	}
	private static function discover_snapshot( $m, $rows = null ) {
		$native_types = $m->editor->get_types();
		// JetEngine registers editor types on admin_init or its native editor
		// hook. Governed REST may run outside both; never infer types from rows.
		if ( empty( $native_types ) ) {
			$registration = array( $m->editor, 'register_query_types' );
			if ( ! is_callable( $registration ) || false === has_action( 'jet-engine/query-builder/editor/types', $registration ) ) {
				return new WP_Error( 'query_native_editor_types_unregistered', 'Native JetEngine editor registration unavailable in this context.' );
			}
			// This is JetEngine's own documented registration-only fallback.
			// It updates in-memory editor descriptors; it never writes query data.
			do_action( 'jet-engine/query-builder/editor/types' );
			$native_types = $m->editor->get_types();
			if ( empty( $native_types ) ) {
				return new WP_Error( 'query_native_editor_types_unregistered', 'Native JetEngine editor has no registered query types.' );
			}
		}
		$types = array(); $observed = array();
		foreach ( ( null === $rows ? $m->data->get_raw() : $rows ) as $row ) {
			$args = self::decode( $row['args'] ?? null ); $type = $args['query_type'] ?? '';
			if ( ! is_string( $type ) || '' === $type ) continue;
			$observed[$type]['count'] = ( $observed[$type]['count'] ?? 0 ) + 1;
			foreach ( array_keys( (array) ( $args[$type] ?? array() ) ) as $key ) $observed[$type]['keys'][$key] = true;
		}
		foreach ( $native_types as $id => $editor ) {
			$level = ob_get_level();
			try {
				$template = (string) $editor->editor_component_template();
				$bindings = self::bindings( $template );
				$reflect = new ReflectionClass( $editor );
				$file = $reflect->getFileName();
				$keys = array_keys( $observed[$id]['keys'] ?? array() ); sort( $keys, SORT_STRING );
				$types[$id] = array( 'id' => $id, 'label' => $editor->get_name(), 'editor_class' => get_class( $editor ), 'editor_sha256' => $file && is_readable( $file ) ? hash_file( 'sha256', $file ) : null,
					'bindings' => $bindings, 'template_present' => '' !== $template, 'observed_keys' => $keys, 'stored_count' => $observed[$id]['count'] ?? 0, 'write_qualified' => false );
			} catch ( Throwable $e ) {
				$types[$id] = array( 'id' => $id, 'discovery_error' => true, 'write_qualified' => false );
			} finally { while ( ob_get_level() > $level ) ob_end_clean(); }
		}
		$shared = array();
		foreach ( array( 'edit.php', 'meta-field.php', 'dynamic-args.php' ) as $name ) {
			$file = $m->component_path( 'templates/admin/' . $name );
			if ( ! is_readable( $file ) ) continue;
			$source = file_get_contents( $file );
			preg_match_all( '/(?:v-model|:value)="(generalSettings|field|currentField|dynamicQuery|advancedSettings)\.([a-zA-Z0-9_]+)"/', $source, $matches, PREG_SET_ORDER );
			$paths = array(); foreach ( $matches as $match ) $paths[] = $match[1] . '.' . $match[2];
			$paths = array_values( array_unique( $paths ) ); sort( $paths, SORT_STRING );
			$shared[$name] = array( 'bindings' => $paths, 'source_sha256' => hash( 'sha256', $source ) );
		}
		ksort( $types, SORT_STRING );
		$contract = array();
		foreach ( $types as $id => $type ) {
			unset( $type['stored_count'], $type['observed_keys'], $type['label'] );
			$contract[$id] = $type;
		}
		return array( 'contract' => 'mad4b.query-intelligence.v1', 'types' => $types, 'shared_control_evidence' => $shared, 'schema_sha256' => self::digest( array( $contract, $shared ) ), 'evidence' => 'rendered_native_template_bindings_not_browser_evaluated', 'unregistered_stored_types' => array_values( array_diff( array_keys( $observed ), array_keys( $types ) ) ), 'write_qualified' => false );
	}
	private static function row( $id ) {
		$m = self::manager();
		if ( ! $m || ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'query_identity_invalid', 'Exact native query ID required.' );
		return self::row_from_snapshot( $id, $m->data->get_raw() );
	}
	private static function row_from_snapshot( $id, $rows ) {
		if ( ! is_string( $id ) || ! ctype_digit( $id ) ) return new WP_Error( 'query_identity_invalid', 'Exact native query ID required.' );
		$found = array();
		foreach ( $rows as $row ) if ( (string) ( $row['id'] ?? '' ) === $id ) $found[] = $row;
		return count( $found ) === 1 ? $found[0] : new WP_Error( 'query_identity_unresolved', 'Expected one native query definition.' );
	}
	/** Expose paths/types, not stored query text, secrets, endpoints or dynamic values. */
	private static function shape( $value, $prefix = '' ) {
		$out = array();
		if ( ! is_array( $value ) ) return $out;
		foreach ( $value as $key => $item ) {
			if ( ! is_int( $key ) && ( ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $key ) || preg_match( '/password|secret|token|credential|api.key|private.key|nonce|authorization/i', $key ) ) ) continue;
			$path = is_int( $key ) ? $prefix . '[]' : ( $prefix === '' ? $key : $prefix . '.' . $key );
			$out[$path] = gettype( $item );
			foreach ( self::shape( $item, $path ) as $p => $t ) $out[$p] = $t;
		}
		return $out;
	}
	public static function read( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'query_access_denied', 'Administrator permission required.' );
		$row = self::row( $input['query_id'] ?? '' ); if ( is_wp_error( $row ) ) return $row;
		$args = self::decode( $row['args'] ?? null ); $type = $args['query_type'] ?? '';
		return array( 'query_id' => (string) $row['id'], 'query_type' => $type, 'definition_sha256' => self::digest( $row ), 'settings_shape' => self::shape( $args ), 'write_qualified' => false );
	}
	public static function plan( array $input, $internal = false ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'query_access_denied', 'Administrator permission required.' );
		$row = self::row( $input['query_id'] ?? '' ); if ( is_wp_error( $row ) ) return $row;
		$sha = self::digest( $row );
		if ( ! is_string( $input['expected_sha256'] ?? null ) || ! hash_equals( $sha, $input['expected_sha256'] ) ) return new WP_Error( 'query_definition_stale', 'Refresh query definition.' );
		$schema = self::discover(); if ( is_wp_error( $schema ) ) return $schema;
		return self::plan_control( $input, $row, $schema, $internal );
	}
	private static function plan_control( array $input, array $row, array $schema, $internal ) {
		$sha = self::digest( $row );
		if ( ! is_string( $input['schema_sha256'] ?? null ) || ! hash_equals( $schema['schema_sha256'], $input['schema_sha256'] ) ) return new WP_Error( 'query_schema_stale', 'Refresh native query schema.' );
		$args = self::decode( $row['args'] ?? null ); $type = $args['query_type'] ?? '';
		$descriptor = $schema['types'][$type] ?? null;
		$path = $input['path'] ?? null;
		if ( ! is_array( $descriptor ) || ! is_array( $path ) || array_values( $path ) !== $path || ! $path || ! array_key_exists( 'value', $input ) ) return new WP_Error( 'query_patch_invalid', 'Exact observed control path and value required.' );
		$scope = array_shift( $path );
		if ( ! in_array( $scope, array( 'query', 'dynamicQuery' ), true ) || ! $path ) return new WP_Error( 'query_scope_invalid', 'Only type-specific control paths are supported by this preview.' );
		$binding = '';
		foreach ( $path as $part ) {
			if ( is_int( $part ) && $part >= 0 ) $binding .= '[]';
			elseif ( is_string( $part ) && preg_match( '/^[a-zA-Z0-9_]+$/D', $part ) ) $binding .= ( $binding === '' ? '' : '.' ) . $part;
			else return new WP_Error( 'query_path_invalid', 'Invalid control path.' );
		}
		if ( ! in_array( $binding, $descriptor['bindings'][$scope] ?? array(), true ) ) return new WP_Error( 'query_control_unobserved', 'Control binding was not observed in native editor.' );
		$root = 'query' === $scope ? $type : '__dynamic_' . $type;
		$candidate = $args;
		if ( ! isset( $candidate[$root] ) ) $candidate[$root] = array();
		$target =& $candidate[$root];
		foreach ( array_slice( $path, 0, -1 ) as $part ) {
			if ( ! is_array( $target ) || ! array_key_exists( $part, $target ) ) return new WP_Error( 'query_parent_unresolved', 'Existing nested clause required.' );
			$target =& $target[$part];
		}
		if ( ! is_array( $target ) ) return new WP_Error( 'query_parent_invalid', 'Control parent is not a container.' );
		$leaf = end( $path );
		if ( ! is_string( $leaf ) ) return new WP_Error( 'query_leaf_invalid', 'Exact named control required.' );
		if ( is_array( $input['value'] ) || is_object( $input['value'] ) || ( isset( $target[$leaf] ) && is_array( $target[$leaf] ) ) ) return new WP_Error( 'query_complex_value_unqualified', 'Complex replacements require a separate structural contract.' );
		if ( preg_match( '/password|secret|token|credential|api.key|private.key|nonce|authorization/i', $binding ) ) return new WP_Error( 'query_sensitive_control', 'Sensitive controls require a separate authority contract.' );
		$target[$leaf] = $input['value']; unset( $target );
		$plan = array( 'query_id' => (string) $row['id'], 'query_type' => $type, 'definition_sha256' => $sha, 'schema_sha256' => $schema['schema_sha256'], 'path' => $input['path'], 'changed' => $candidate !== $args, 'candidate_sha256' => self::digest( $candidate ), 'native_execution_performed' => false, 'behavioral_qualification_complete' => false, 'write_qualified' => false );
		$plan['plan_sha256'] = self::digest( $plan );
		return $internal ? array( 'plan' => $plan, 'row' => $row, 'candidate' => $candidate ) : $plan;
	}

	/** Build one inert candidate using the existing single-control validator. */
	public static function plan_batch( array $input, $internal = false ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'query_access_denied', 'Administrator permission required.' );
		$patches = $input['patches'] ?? null;
		if ( ! is_array( $patches ) || array_values( $patches ) !== $patches || ! $patches ) return new WP_Error( 'query_batch_invalid', 'Expected a nonempty list of scalar control patches.' );
		$m = self::manager();
		if ( ! $m || ! isset( $m->editor, $m->data ) ) return new WP_Error( 'query_provider_unavailable', 'Native query editor unavailable.' );
		$rows = $m->data->get_raw();
		$row = self::row_from_snapshot( $input['query_id'] ?? '', $rows ); if ( is_wp_error( $row ) ) return $row;
		$sha = self::digest( $row );
		if ( ! is_string( $input['expected_sha256'] ?? null ) || ! hash_equals( $sha, $input['expected_sha256'] ) ) return new WP_Error( 'query_definition_stale', 'Refresh query definition.' );
		$args = self::decode( $row['args'] ?? null ); $candidate = $args; $type = $args['query_type'] ?? '';
		$schema = self::discover_snapshot( $m, $rows ); if ( is_wp_error( $schema ) ) return $schema;
		$seen = array(); $ancestors = array(); $plans = array();
		foreach ( $patches as $patch ) {
			if ( ! is_array( $patch ) || count( $patch ) !== 2 || ! isset( $patch['path'] ) || ! array_key_exists( 'value', $patch ) ) return new WP_Error( 'query_batch_patch_invalid', 'Exact path and value required.' );
			$single = self::plan_control( array( 'query_id' => $input['query_id'], 'expected_sha256' => $sha, 'schema_sha256' => $input['schema_sha256'] ?? null, 'path' => $patch['path'], 'value' => $patch['value'] ), $row, $schema, true );
			if ( is_wp_error( $single ) ) return $single;
			$path = $patch['path']; $scope = array_shift( $path );
			$root = 'query' === $scope ? $type : '__dynamic_' . $type;
			$full = array_merge( array( $root ), array_map( 'strval', $path ) );
			$key = serialize( $full );
			if ( isset( $seen[$key] ) || isset( $ancestors[$key] ) ) return new WP_Error( 'query_batch_overlapping_path', 'Repeated or overlapping control path.' );
			for ( $n = 1; $n < count( $full ); ++$n ) {
				$prefix = serialize( array_slice( $full, 0, $n ) );
				if ( isset( $seen[$prefix] ) ) return new WP_Error( 'query_batch_overlapping_path', 'Repeated or overlapping control path.' );
				$ancestors[$prefix] = true;
			}
			$seen[$key] = true;
			if ( ! isset( $candidate[$root] ) ) $candidate[$root] = array();
			$target =& $candidate[$root];
			foreach ( array_slice( $path, 0, -1 ) as $part ) $target =& $target[$part];
			$target[end( $path )] = $patch['value']; unset( $target );
			$plans[] = $single['plan'];
		}
		$readback = self::row( $input['query_id'] );
		if ( is_wp_error( $readback ) || $readback !== $row ) return new WP_Error( 'query_definition_stale', 'Query changed during batch planning.' );
		$plan = array( 'contract' => 'mad4b.query-batch-preview.v1', 'query_id' => $input['query_id'], 'query_type' => $type, 'definition_sha256' => $sha, 'schema_sha256' => $input['schema_sha256'], 'patch_count' => count( $patches ), 'changed' => $candidate !== $args, 'candidate_sha256' => self::digest( $candidate ), 'patch_plan_sha256' => array_column( $plans, 'plan_sha256' ), 'native_execution_performed' => false, 'behavioral_qualification_complete' => false, 'write_qualified' => false );
		$plan['plan_sha256'] = self::digest( $plan );
		return $internal ? array( 'plan' => $plan, 'row' => $row, 'candidate' => $candidate ) : $plan;
	}
}
