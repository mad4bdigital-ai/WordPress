<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native editor schema and inert filter definition planning. */
final class MAD4B_SCP_Smart_Filter_Intelligence {
	private static function hash_value( $v ) { return hash( 'sha256', serialize( $v ) ); }
	private static function authorized() { return current_user_can( 'manage_options' ) && function_exists( 'jet_smart_filters' ); }
	private static function native() {
		$f = jet_smart_filters();
		if ( ! isset( $f->filter_types, $f->providers, $f->data ) ) return null;
		require_once $f->plugin_path( 'admin/includes/data.php' );
		return new Jet_Smart_Filters_Admin_Data();
	}
	private static function safe_key( $key ) {
		return is_string( $key ) && preg_match( '/^[A-Za-z0-9_-]+$/D', $key ) && ! preg_match( '/password|secret|token|credential|api.key|private.key|nonce|authorization/i', $key );
	}
	private static function project( array $d ) {
		$out = array( 'type' => $d['type'] ?? 'unknown', 'has_default' => array_key_exists( 'value', $d ), 'conditional' => ! empty( $d['conditions'] ) );
		if ( is_array( $d['conditions'] ?? null ) ) $out['conditions'] = $d['conditions'];
		if ( is_array( $d['options'] ?? null ) ) $out['option_keys'] = array_keys( $d['options'] );
		if ( isset( $d['fields'] ) && is_array( $d['fields'] ) ) {
			$out['fields'] = array();
			foreach ( $d['fields'] as $key => $field ) if ( self::safe_key( $key ) && is_array( $field ) ) $out['fields'][$key] = self::project( $field );
		}
		return $out;
	}
	public static function discover() {
		if ( ! self::authorized() ) return new WP_Error( 'smart_filter_access_denied', 'Native filter administrator required.' );
		$a = self::native(); if ( ! $a ) return new WP_Error( 'smart_filter_provider_unavailable', 'Native filter editor unavailable.' );
		$f = jet_smart_filters(); $controls = array();
		foreach ( $a->settings() as $group => $g ) {
			foreach ( $g['settings'] ?? array() as $key => $d ) {
				if ( ! self::safe_key( $key ) || ! is_array( $d ) ) continue;
				if ( isset( $controls[$key] ) ) return new WP_Error( 'smart_filter_schema_conflict', 'Duplicate native control identity.' );
				$controls[$key] = self::project( $d );
				$controls[$key]['group'] = $group;
			}
		}
		$types = array_keys( $f->filter_types->get_filter_types() ); $providers = array_keys( $f->providers->get_providers() ); $sources = array_keys( $a->sources() );
		sort( $types ); sort( $providers ); sort( $sources ); ksort( $controls );
		$r = array( 'types' => $types, 'providers' => $providers, 'sources' => $sources, 'controls' => $controls, 'classic_editor' => (bool) $f->is_classic_admin, 'evidence' => 'native_admin_data_after_filters' );
		$r['schema_sha256'] = self::hash_value( $r ); $r['write_qualified'] = false;
		return $r;
	}
	private static function resolve( $id ) {
		if ( ! self::authorized() ) return new WP_Error( 'smart_filter_access_denied', 'Native filter administrator required.' );
		if ( ! is_int( $id ) || $id < 1 ) return new WP_Error( 'smart_filter_identity_invalid', 'Exact filter ID required.' );
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== jet_smart_filters()->post_type->slug() || ! current_user_can( 'read_post', $id ) ) return new WP_Error( 'smart_filter_missing', 'Exact native filter not found.' );
		$m = get_post_meta( $id ); unset( $m['_edit_lock'], $m['_edit_last'] ); ksort( $m );
		return array( 'id' => $id, 'meta' => $m, 'sha' => self::hash_value( array( $p->post_title, $p->post_name, $p->post_status, $p->post_content, $m ) ) );
	}
	private static function values( array $m ) {
		$out = array();
		foreach ( $m as $key => $rows ) if ( count( $rows ) === 1 ) {
			$v = $rows[0]; $out[$key] = is_serialized( $v ) ? unserialize( $v, array( 'allowed_classes' => false ) ) : $v;
		}
		return $out;
	}
	/** Conservative structural comparison of native declarative conditions; unknown operators remain unresolved. */
	private static function condition_state( array $descriptor, array $values ) {
		$conditions = $descriptor['conditions'] ?? array();
		foreach ( $conditions as $k => $expected ) {
			if ( ! is_string( $k ) || ! array_key_exists( $k, $values ) ) return 'unresolved';
			$actual = $values[$k]; $choices = is_array( $expected ) ? $expected : array( $expected );
			if ( ! array_is_list( $choices ) || ! is_scalar( $actual ) ) return 'unresolved';
			$match = false;
			foreach ( $choices as $choice ) {
				if ( ! is_scalar( $choice ) ) return 'unresolved';
				if ( is_bool( $choice ) ) {
					$b = filter_var( $actual, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
					if ( $b === $choice ) $match = true;
				} elseif ( (string) $actual === (string) $choice ) $match = true;
			}
			if ( ! $match ) return 'inactive';
		}
		return 'matched';
	}
	public static function read( array $input ) {
		$r = self::resolve( $input['filter_id'] ?? null ); if ( is_wp_error( $r ) ) return $r;
		$s = self::discover(); if ( is_wp_error( $s ) ) return $s;
		$v = self::values( $r['meta'] ); $fields = array(); $unregistered = array(); $refs = array();
		foreach ( $r['meta'] as $key => $rows ) {
			if ( ! self::safe_key( $key ) ) continue;
			if ( ! isset( $s['controls'][$key] ) ) { $unregistered[] = $key; continue; }
			$fields[$key] = array( 'stored_type' => isset( $v[$key] ) ? gettype( $v[$key] ) : 'ambiguous', 'cardinality' => count( $rows ), 'condition_state' => self::condition_state( $s['controls'][$key], $v ) );
			if ( is_scalar( $v[$key] ?? null ) && '' !== (string) $v[$key] && '0' !== (string) $v[$key] && preg_match( '/(?:query|glossary|taxonom|post_type|cct|provider)/i', $key ) ) $refs[] = array( 'control' => $key, 'value_type' => gettype( $v[$key] ), 'evidence' => 'native_registered_reference_candidate' );
		}
		return array( 'filter_id' => $r['id'], 'filter_type' => $v['_filter_type'] ?? null, 'data_source' => $v['_data_source'] ?? null, 'definition_sha256' => $r['sha'], 'fields' => $fields, 'unregistered_stored_keys' => $unregistered, 'reference_candidates' => $refs, 'write_qualified' => false );
	}
	public static function plan( array $input, $internal = false ) {
		$r = self::resolve( $input['filter_id'] ?? null ); if ( is_wp_error( $r ) ) return $r;
		$s = self::discover(); if ( is_wp_error( $s ) ) return $s;
		foreach ( array( 'expected_sha256' => $r['sha'], 'schema_sha256' => $s['schema_sha256'] ) as $key => $hash ) if ( ! is_string( $input[$key] ?? null ) || ! hash_equals( $hash, $input[$key] ) ) return new WP_Error( 'smart_filter_stale', 'Refresh native definition and schema.' );
		$k = $input['key'] ?? null; $v = self::values( $r['meta'] );
		if ( ! self::safe_key( $k ) || ! isset( $s['controls'][$k] ) || ! array_key_exists( $k, $v ) || ! array_key_exists( 'value', $input ) || ! is_scalar( $input['value'] ) ) return new WP_Error( 'smart_filter_control_invalid', 'Existing registered control required.' );
		$d = $s['controls'][$k];
		if ( 'html' === $d['type'] || in_array( $k, array( 'title', '_filter_type', '_data_source', '_language_code' ), true ) ) return new WP_Error( 'smart_filter_migration_required', 'Structural or identity change requires a separate migration contract.' );
		$state = self::condition_state( $d, $v );
		if ( $state !== 'matched' ) return new WP_Error( 'smart_filter_control_context_unresolved', 'Native control condition is inactive or unresolved.' );
		$path = $input['path'] ?? array();
		if ( ! is_array( $path ) || ! array_is_list( $path ) ) return new WP_Error( 'smart_filter_path_invalid', 'Exact path required.' );
		$after = $v;
		if ( 'repeater' === $d['type'] ) {
			if ( count( $path ) !== 2 || ! is_int( $path[0] ) || $path[0] < 0 || ! self::safe_key( $path[1] ) || ! isset( $d['fields'][$path[1]] ) || ! is_array( $v[$k] ) || ! array_is_list( $v[$k] ) || ! is_array( $v[$k][$path[0]] ?? null ) || ! array_key_exists( $path[1], $v[$k][$path[0]] ) || ! is_scalar( $v[$k][$path[0]][$path[1]] ) ) return new WP_Error( 'smart_filter_repeater_path_invalid', 'Existing native repeater scalar leaf required.' );
			$d = $d['fields'][$path[1]];
			if ( self::condition_state( $d, $v[$k][$path[0]] ) !== 'matched' ) return new WP_Error( 'smart_filter_control_context_unresolved', 'Nested control condition unresolved.' );
			$after[$k][$path[0]][$path[1]] = $input['value'];
		} else {
			if ( $path || ! is_scalar( $v[$k] ) ) return new WP_Error( 'smart_filter_control_invalid', 'Existing scalar control required.' );
			$after[$k] = $input['value'];
		}
		if ( in_array( $d['type'], array( 'html', 'repeater' ), true ) ) return new WP_Error( 'smart_filter_nested_type_invalid', 'Complex replacement requires a separate contract.' );
		if ( 'number' === $d['type'] && ! is_numeric( $input['value'] ) ) return new WP_Error( 'smart_filter_number_invalid', 'Numeric control requires a numeric value.' );
		if ( 'switcher' === $d['type'] && null === filter_var( $input['value'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ) return new WP_Error( 'smart_filter_switch_invalid', 'Switcher requires a recognized boolean value.' );
		if ( isset( $d['option_keys'] ) && ! in_array( (string) $input['value'], array_map( 'strval', $d['option_keys'] ), true ) ) return new WP_Error( 'smart_filter_option_invalid', 'Value not in native options.' );
		$p = array( 'filter_id' => $r['id'], 'key' => $k, 'path' => $path, 'definition_sha256' => $r['sha'], 'schema_sha256' => $s['schema_sha256'], 'candidate_sha256' => self::hash_value( $after ), 'changed' => $after !== $v, 'condition_state' => $state, 'dependency_review_required' => true, 'write_qualified' => false );
		$p['plan_sha256'] = self::hash_value( $p ); return $internal ? array( 'plan' => $p, 'value' => $after[$k] ) : $p;
	}
}
