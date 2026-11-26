<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-jetengine-definition-preflight.php';

/** Native definition read and non-mutating field patch plan. Resource adapters are not field type lists. */
final class MAD4B_SCP_JetEngine_Definition_Plan {
	private static function providers() {
		$j = jet_engine();
		$providers = array();
		foreach ( array( 'post_type' => 'cpt', 'taxonomy' => 'taxonomies', 'meta_box' => 'meta_boxes', 'options_page' => 'options_pages', 'relation' => 'relations' ) as $kind => $property ) {
			if ( isset( $j->$property->data ) ) $providers[$kind] = $j->$property->data;
		}
		$cct = 'Jet_Engine\\Modules\\Custom_Content_Types\\Module';
		if ( class_exists( $cct, false ) && isset( $cct::instance()->manager->data ) ) $providers['content_type'] = $cct::instance()->manager->data;
		return $providers;
	}
	private static function decode( $value ) {
		if ( is_string( $value ) ) $value = is_serialized( $value ) ? unserialize( $value, array( 'allowed_classes' => false ) ) : json_decode( $value, true );
		return is_array( $value ) ? $value : null;
	}
	private static function digest( $value ) {
		return hash( 'sha256', serialize( $value ) );
	}
	private static function resolve( array $input ) {
		$kind = $input['resource_kind'] ?? '';
		$id = $input['resource_id'] ?? '';
		if ( ! is_string( $kind ) || ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,191}$/D', $id ) || ! function_exists( 'jet_engine' ) ) return new WP_Error( 'jetengine_invalid_resource', 'Exact resource kind and native local ID required.' );
		$providers = self::providers();
		$data = $providers[$kind] ?? null;
		if ( ! $data || ! is_callable( array( $data, 'get_raw' ) ) || ! is_callable( array( $data, 'sanitize_meta_fields' ) ) ) return new WP_Error( 'jetengine_resource_unavailable', 'Native resource provider unavailable.' );
		$matches = array();
		foreach ( $data->get_raw() as $row ) if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === (string) $id ) $matches[] = $row;
		if ( 1 !== count( $matches ) ) return new WP_Error( 'jetengine_resource_identity', 'Expected one matching native definition.' );
		$row = $matches[0];
		$fields = self::decode( $row['meta_fields'] ?? array() );
		$args = self::decode( $row['args'] ?? array() );
		if ( null === $fields || null === $args || array_values( $fields ) !== $fields ) return new WP_Error( 'jetengine_definition_encoding', 'Native field list or settings cannot be decoded.' );
		return array( 'provider' => $data, 'row' => $row, 'fields' => $fields, 'args' => $args, 'kind' => $kind, 'id' => $id );
	}
	public static function inventory() {
		if ( ! function_exists( 'jet_engine' ) ) return new WP_Error( 'jetengine_unavailable', 'JetEngine is not loaded.' );
		$result = array();
		foreach ( self::providers() as $kind => $data ) {
			$items = array();
			foreach ( $data->get_raw() as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) continue;
				$args = self::decode( $row['args'] ?? array() );
				$items[] = array( 'id' => (string) $row['id'], 'slug' => $row['slug'] ?? '', 'name' => $args['name'] ?? '', 'definition_sha256' => self::digest( $row ) );
			}
			$result[$kind] = $items;
		}
		return array( 'resources' => $result, 'write_qualified' => false );
	}
	public static function read( array $input ) {
		$r = self::resolve( $input );
		if ( is_wp_error( $r ) ) return $r;
		return array( 'resource_kind' => $r['kind'], 'resource_id' => $r['id'], 'definition_sha256' => self::digest( $r['row'] ), 'settings_sha256' => self::digest( $r['args'] ), 'fields' => $r['fields'], 'write_qualified' => false );
	}
	/** Merge at an exact name path, never replacing siblings, IDs or field identity. */
	private static function patch( array &$fields, array $path, array $settings, $depth = 0 ) {
		$name = array_shift( $path );
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $name ) ) return new WP_Error( 'jetengine_field_path_invalid', 'Invalid exact field path.' );
		$matches = array();
		foreach ( $fields as $i => $f ) if ( is_array( $f ) && ( $f['name'] ?? null ) === $name ) $matches[] = $i;
		if ( count( $matches ) > 1 ) return new WP_Error( 'jetengine_field_path_ambiguous', 'Duplicate field identity.' );
		if ( $path ) {
			if ( count( $matches ) !== 1 || ( $fields[$matches[0]]['type'] ?? null ) !== 'repeater' || ! is_array( $fields[$matches[0]]['repeater-fields'] ?? null ) ) return new WP_Error( 'jetengine_parent_unresolved', 'Repeater parent not resolved.' );
			return self::patch( $fields[$matches[0]]['repeater-fields'], $path, $settings, $depth + 1 );
		}
		if ( array_intersect( array_keys( $settings ), array( 'id', 'name', 'object_type', 'repeater-fields', 'collapsed', 'isNested' ) ) ) return new WP_Error( 'jetengine_identity_patch_denied', 'Identity and child list are managed separately.' );
		if ( $matches ) {
			$i = $matches[0];
			if ( isset( $settings['type'] ) && $settings['type'] !== ( $fields[$i]['type'] ?? null ) ) return new WP_Error( 'jetengine_type_migration_required', 'Changing field type requires storage migration evidence.' );
			$fields[$i] = array_replace( $fields[$i], $settings );
			return array( 'field' => $fields[$i], 'nested' => $depth > 0, 'action' => 'patch' );
		}
		if ( ! is_string( $settings['type'] ?? null ) || ! is_string( $settings['title'] ?? null ) || trim( $settings['title'] ) === '' ) return new WP_Error( 'jetengine_new_field_incomplete', 'New fields require type and title.' );
		$ids = array_map( 'intval', array_column( $fields, 'id' ) );
		$id = 1;
		while ( in_array( $id, $ids, true ) ) ++$id;
		$f = array_replace( array( 'name' => $name, 'object_type' => 'field', 'id' => $id, 'width' => '100%', 'options' => array(), 'repeater-fields' => array() ), $settings );
		$fields[] = $f;
		return array( 'field' => $f, 'nested' => $depth > 0, 'action' => 'add' );
	}
	/** Compare unrelated fields in their original order, excluding only the exact edited leaf. */
	private static function without_path( array $fields, array $path ) {
		$name = array_shift( $path );
		foreach ( $fields as $i => $f ) {
			if ( ! is_array( $f ) || ( $f['name'] ?? null ) !== $name ) continue;
			if ( ! $path ) unset( $fields[$i] );
			elseif ( is_array( $f['repeater-fields'] ?? null ) ) $fields[$i]['repeater-fields'] = self::without_path( $f['repeater-fields'], $path );
		}
		return array_values( $fields );
	}
	public static function plan( array $input, $internal = false ) {
		$r = self::resolve( $input );
		if ( is_wp_error( $r ) ) return $r;
		$before = self::digest( $r['row'] );
		if ( ! is_string( $input['expected_sha256'] ?? null ) || ! hash_equals( $before, $input['expected_sha256'] ) ) return new WP_Error( 'jetengine_definition_stale', 'Read current definition first.' );
		$schema = MAD4B_SCP_JetEngine_Definition_Schema::discover();
		if ( is_wp_error( $schema ) ) return $schema;
		if ( ! is_string( $input['schema_sha256'] ?? null ) || ! hash_equals( $schema['schema_sha256'], $input['schema_sha256'] ) ) return new WP_Error( 'jetengine_schema_stale', 'Refresh runtime schema first.' );
		$path = $input['field_path'] ?? null;
		$settings = $input['settings'] ?? null;
		if ( ! is_array( $path ) || ! $path || count( $path ) > 2 || ! is_array( $settings ) || ! $settings ) return new WP_Error( 'jetengine_patch_invalid', 'Provide a field or repeater child path and settings.' );
		$fields = $r['fields'];
		$patch = self::patch( $fields, $path, $settings );
		if ( is_wp_error( $patch ) ) return $patch;
		$types = array_column( $patch['nested'] ? $schema['repeater_types'] : $schema['field_types'], 'value' );
		if ( ! in_array( $patch['field']['type'] ?? null, $types, true ) ) return new WP_Error( 'jetengine_type_unregistered', 'Type not available in the shared editor registry.' );
		if ( 'relation' === $r['kind'] ) {
			$context = MAD4B_SCP_JetEngine_Definition_Preflight::relation_editor_contract();
			if ( ! in_array( $patch['field']['type'] ?? null, $context['allowed_types'], true ) || $patch['nested'] ) return new WP_Error( 'jetengine_relation_type_unqualified', 'Field type not declared by installed relation editor.' );
			if ( array_intersect( array_keys( $settings ), $context['disabled'] ) ) return new WP_Error( 'jetengine_relation_control_disabled', 'Control disabled by installed relation editor.' );
		}
		$unknown = array_diff( array_keys( $settings ), $schema['editor_control_keys'][$patch['nested'] ? 'repeater' : 'field'] );
		foreach ( array( 'options_source' => 'allowed_sources', 'sanitize' => 'sanitize_options' ) as $key => $registry ) {
			if ( array_key_exists( $key, $settings ) && ! in_array( $settings[$key], array_column( $schema[$registry], 'value' ), true ) ) return new WP_Error( 'jetengine_setting_value_unregistered', 'Setting value not registered by native provider.' );
		}
		$native = $r['provider']->sanitize_meta_fields( $fields );
		if ( ! is_array( $native ) ) return new WP_Error( 'jetengine_native_preview_failed', 'Native normalization failed.' );
		$plan = array( 'contract' => 'mad4b.jetengine.definition-plan.v1', 'resource_kind' => $r['kind'], 'resource_id' => $r['id'], 'expected_sha256' => $before, 'schema_sha256' => $schema['schema_sha256'], 'field_path' => $path, 'action' => $patch['action'], 'changed' => $fields !== $r['fields'], 'candidate_fields_sha256' => self::digest( $fields ), 'native_fields_sha256' => self::digest( $native ), 'native_normalization_changed' => $native !== $fields, 'candidate_preserves_other_fields' => self::without_path( $fields, $path ) === self::without_path( $r['fields'], $path ), 'native_touches_other_fields' => self::without_path( $native, $path ) !== self::without_path( $r['fields'], $path ), 'unrecognized_settings' => array_values( $unknown ), 'storage_review_required' => 'content_type' === $r['kind'] || 'relation' === $r['kind'] || ! empty( $r['args']['custom_storage'] ), 'context_qualification_complete' => false, 'write_qualified' => false );
		if ( ! empty( $input['include_preflight'] ) ) $plan['native_preflight'] = MAD4B_SCP_JetEngine_Definition_Preflight::inspect( $r, $native );
		$plan['plan_sha256'] = self::digest( $plan );
		return $internal ? array( 'plan' => $plan, 'resource' => $r, 'candidate' => $fields, 'native' => $native ) : $plan;
	}
}
