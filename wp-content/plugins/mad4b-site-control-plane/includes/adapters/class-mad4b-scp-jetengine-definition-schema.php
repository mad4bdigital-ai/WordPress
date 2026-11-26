<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read-only runtime evidence; discovery never grants mutation authority. */
final class MAD4B_SCP_JetEngine_Definition_Schema {
	public static function discover() {
		if ( ! function_exists( 'jet_engine' ) ) return new WP_Error( 'jetengine_unavailable', 'JetEngine is not loaded.' );
		$engine = jet_engine();
		$config = null;
		$capture = static function( $value ) use ( &$config ) { $config = $value; return $value; };
		try {
			if ( ! class_exists( 'Jet_Engine_CPT_Page_Base' ) ) require_once $engine->plugin_path( 'includes/base/base-admin-page.php' );
			if ( ! class_exists( 'Jet_Engine_Meta_Boxes_Page_Edit' ) ) require_once $engine->plugin_path( 'includes/components/meta-boxes/pages/edit.php' );
			add_filter( 'jet-engine/meta-fields/config', $capture, PHP_INT_MAX );
			Jet_Engine_Meta_Boxes_Page_Edit::enqueue_meta_fields();
		} catch ( Throwable $e ) {
			return new WP_Error( 'jetengine_schema_unavailable', 'Native editor configuration could not be captured.' );
		} finally {
			remove_filter( 'jet-engine/meta-fields/config', $capture, PHP_INT_MAX );
		}
		if ( ! is_array( $config ) || empty( $config['field_types'] ) ) return new WP_Error( 'jetengine_schema_empty', 'No native field registry returned.' );
		$result = array( 'contract' => 'mad4b.jetengine.definition-schema.v1', 'context' => 'shared_editor', 'write_qualified' => false );
		foreach ( array( 'field_types', 'allowed_sources', 'sanitize_options', 'condition_operators', 'quick_edit_supports', 'allowed_types', 'disabled' ) as $key ) $result[$key] = $config[$key] ?? array();
		$result['repeater_types'] = array_values( array_filter( $result['field_types'], static function( $item ) {
			return isset( $item['value'] ) && ! in_array( $item['value'], array( 'repeater', 'html' ), true ) && empty( $item['skip_repeater'] );
		} ) );
		$result['metabox_sources'] = $engine->meta_boxes->get_sources();

		// Capture provider-rendered controls (including PHP extension hooks). Do not return executable markup.
		$level = ob_get_level();
		ob_start();
		try {
			Jet_Engine_Meta_Boxes_Page_Edit::add_meta_fields_template();
			$markup = ob_get_contents();
		} catch ( Throwable $e ) {
			return new WP_Error( 'jetengine_controls_unavailable', 'Native editor templates could not be rendered.' );
		} finally {
			while ( ob_get_level() > $level ) ob_end_clean();
		}
		$patterns = array(
			'field' => "/setFieldProp\\(\\s*'([a-zA-Z0-9_-]+)'|:value=\"field\\.([a-zA-Z0-9_-]+)/",
			'repeater' => "/setRepeaterFieldProp\\(\\s*[^,]+,\\s*'([a-zA-Z0-9_-]+)'|field\\['repeater-fields'\\]\\[\\s*rFieldIndex\\s*\\]\\.([a-zA-Z0-9_-]+)/",
			'option' => "/setOptionProp\\(\\s*[^,]+,\\s*'([a-zA-Z0-9_-]+)'/",
			'condition' => "/setConditionProp\\(\\s*[^,]+,\\s*'([a-zA-Z0-9_-]+)'/",
		);
		$result['editor_control_keys'] = array();
		foreach ( $patterns as $scope => $pattern ) {
			preg_match_all( $pattern, $markup, $matches, PREG_SET_ORDER );
			$keys = array();
			foreach ( $matches as $match ) $keys[] = ! empty( $match[1] ) ? $match[1] : $match[2];
			$keys = array_values( array_unique( $keys ) );
			sort( $keys, SORT_STRING );
			$result['editor_control_keys'][$scope] = $keys;
		}
		$result['control_evidence'] = 'rendered_php_template_bindings_not_browser_evaluated';

		$result['schema_sha256'] = hash( 'sha256', wp_json_encode( $result ) );
		return $result;
	}

	/** Accept future registry types without a type-specific switch. This is a preview, not proof of storage. */
	public static function validate( array $input ) {
		$schema = self::discover();
		if ( is_wp_error( $schema ) ) return $schema;
		if ( ! isset( $input['schema_sha256'] ) || ! is_string( $input['schema_sha256'] ) || ! hash_equals( $schema['schema_sha256'], $input['schema_sha256'] ) ) return new WP_Error( 'jetengine_schema_stale', 'Refresh the runtime schema first.' );
		$fields = $input['fields'] ?? null;
		$issues = array();
		$walk = static function( $items, $path, $nested = false ) use ( &$walk, &$issues, $schema ) {
			if ( ! is_array( $items ) || array_values( $items ) !== $items ) { $issues[] = array( 'path' => $path, 'code' => 'expected_field_list' ); return; }
			$types = array_column( $nested ? $schema['repeater_types'] : $schema['field_types'], 'value' );
			$names = array();
			foreach ( $items as $i => $field ) {
				$p = $path . '/' . $i;
				if ( ! is_array( $field ) ) { $issues[] = array( 'path' => $p, 'code' => 'invalid_field' ); continue; }
				$name = $field['name'] ?? null;
				if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $name ) || isset( $names[$name] ) ) $issues[] = array( 'path' => $p, 'code' => 'invalid_or_duplicate_name' );
				else $names[$name] = true;
				$role = $field['object_type'] ?? 'field';
				$type = $field['type'] ?? null;
				if ( 'field' !== $role ) { $issues[] = array( 'path' => $p, 'code' => 'layout_role_requires_context' ); continue; }
				if ( ! in_array( $type, $types, true ) ) $issues[] = array( 'path' => $p, 'code' => 'type_not_registered_for_context' );
				if ( isset( $field['options_source'] ) && ! in_array( $field['options_source'], array_column( $schema['allowed_sources'], 'value' ), true ) ) $issues[] = array( 'path' => $p, 'code' => 'unknown_option_source' );
				if ( isset( $field['sanitize'] ) && ! in_array( $field['sanitize'], array_column( $schema['sanitize_options'], 'value' ), true ) ) $issues[] = array( 'path' => $p, 'code' => 'unknown_sanitize_policy' );
				if ( ! empty( $field['repeater-fields'] ) ) {
					if ( 'repeater' !== $type || $nested ) $issues[] = array( 'path' => $p, 'code' => 'unsupported_child_context' );
					else $walk( $field['repeater-fields'], $p . '/repeater-fields', true );
				}
			}
		};
		$walk( $fields, '/fields' );
		if ( $issues ) return array( 'valid' => false, 'issues' => $issues, 'write_qualified' => false );
		// Only preview native normalization in memory; editor-specific rules and dependency resolution remain separate.
		$normalized = jet_engine()->cpt->data->sanitize_meta_fields( $fields );
		return array( 'valid' => true, 'native_normalized' => $normalized, 'normalization_changed' => $normalized !== $fields, 'schema_sha256' => $schema['schema_sha256'], 'write_qualified' => false, 'scope' => 'shared_editor_structural_preview' );
	}
}
