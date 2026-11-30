<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-mad4b-scp-mcp-class-provenance.php';
require_once __DIR__ . '/class-mad4b-scp-mcp-adapter-compatibility.php';
require_once __DIR__ . '/class-mad4b-scp-mcp-catalog-budget.php';

/** Bounded request-local evidence; never repairs registrations or grants. */
final class MAD4B_SCP_MCP_Catalog_Diagnostics {
	const CONTRACT = 'mad4b.mcp-catalog-evidence.v1';
	private static $booted = false;
	private static $failure_logged = false;
	private static $registered_classification = array();
	private static $classification_server = '';
	private static $registered_callbacks = array();

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_filter( 'mcp_adapter_tools_list', array( __CLASS__, 'filter_serializable_tools' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'observe_response' ), PHP_INT_MAX, 3 );
	}

	/** Convert each requested ability using the same official builder as registration. No execution. */
	public static function budget_projection( array $abilities, array $optional ) {
		$abilities = array_values( array_map( 'strval', $abilities ) );
		$optional = array_values( array_unique( array_map( 'strval', $optional ) ) );
		if ( count( array_unique( $abilities ) ) !== count( $abilities ) ) {
			return array( 'ready' => false, 'blocker' => 'mcp_catalog_duplicate_ability', 'selected' => array(), 'excluded_optional' => array() );
		}
		$required = array_values( array_diff( $abilities, $optional ) );
        // The full dynamic requested inventory expands its display estimate.
        // Historical 36/64 suggestions never reject or hide valid Abilities.
        // A runtime optional exclusion must be caused by actual wire/policy
        // failure, not the number of abilities returned by discovery.
        $limits = MAD4B_SCP_MCP_Catalog_Budget::limits( count( $abilities ) );
        // Keep all unique, requested Abilities. No fixed tool-count limit:
        // optional labels indicate failure-isolation policy, not truncation.
        $optional_requested = array_values( array_intersect( $optional, $abilities ) );
        $selected = $abilities;
        $optional_excluded = array();
		return array(
			'ready' => true,
			'blocker' => '',
			'selected' => $selected,
			'excluded_optional' => $optional_excluded,
			'required_count' => count( $required ),
			'optional_capacity' => count( $optional_requested ),
            'effective_max_tools' => $limits['max_tools'],
            'configured_max_tools' => $limits['configured_max_tools'],
            'budget_policy' => $limits['contract'],
            'dynamic_unbounded_catalog' => true,
            'latency_state' => $limits['latency_state'],
		);
	}

	public static function preflight( array $abilities, array $optional ) {
		$out = array(
			'ready' => false,
			'degraded' => false,
			'tools' => array(),
			'failures' => array(),
			'blocker' => '',
			'runtime_class_provenance' => array(),
		);
		$abilities = array_values( array_map( 'strval', $abilities ) );
		$optional = array_values( array_unique( array_map( 'strval', $optional ) ) );
		// Required transport tools are never sacrificed to fit the client refresh
		// budget. Reviewed direct step-ups may be deterministically omitted.
		$budget = self::budget_projection( $abilities, $optional );
		if ( empty( $budget['ready'] ) ) { $out['blocker'] = $budget['blocker']; return $out; }
		$budget_allow = array_fill_keys( $budget['selected'], true );
        $limits = MAD4B_SCP_MCP_Catalog_Budget::limits( count( $abilities ) );
		foreach ( $budget['excluded_optional'] as $name ) {
			$out['failures'][] = array(
				'stage' => 'catalog_budget',
				'error_class' => 'Budget',
				'error_code' => 'mcp_optional_catalog_budget_excluded',
				'schema_fingerprint' => '',
				'source_schema_fingerprint' => '',
				'failing_ability' => $name,
			);
		}

		if ( ! class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) || ! class_exists( 'WP\\MCP\\Domain\\Tools\\RegisterAbilityAsMcpTool' ) || ! function_exists( 'wp_get_ability' ) ) { $out['blocker'] = 'mcp_catalog_builder_unavailable'; return $out; }

		// Source paths and historical file digests are diagnostics only.
		// Actual class/API availability and Ability schema wire-building below
		// remain required; a provider update must not veto MCP registration.
		$out['runtime_class_provenance'] = MAD4B_SCP_MCP_Class_Provenance::status( false, false );
		$out['source_provenance_observational'] = true;
		$names = array(); $catalog_bytes = 32;
		// A colliding wire identity is a catalog-wide integrity failure, not
		// an isolated optional DTO error. Keep independent optional schema and
		// size failures quarantined without rejecting required tools.
		$identity_collision = false;
		// A required Ability is a protocol contract, not a best-effort
		// projection. Only explicitly reviewed optional tools may be
		// quarantined while keeping the required catalog live.
		$required_failed = false;
		// Validate required tools before optional projections. Direct tools must fit
		// the same bounded tools/list envelope exercised by HTTP acceptance; large
		// optional Abilities remain reachable through the stable dispatcher path.
		$ordered = array_merge( array_values( array_diff( $abilities, $optional ) ), array_values( array_intersect( $abilities, $optional ) ) );
		foreach ( $ordered as $name ) {
			if ( ! isset( $budget_allow[ $name ] ) ) continue;
			$stage = 'ability_lookup'; $failure = null; $source_fingerprint = '';
			try {
				$ability = wp_get_ability( $name );
				if ( ! $ability ) {
					$out['failures'][] = array( 'failing_ability' => $name, 'stage' => $stage, 'error_class' => 'Contract', 'error_code' => 'ability_missing', 'source_schema_fingerprint' => '', 'schema_fingerprint' => '' );
					if ( ! in_array( $name, $optional, true ) ) $required_failed = true;
					// The failed Ability is never advertised; a required failure
					// also blocks the entire catalog after all evidence is collected.
					continue;
				}
				$stage = 'source_schema_read';
				$source_fingerprint = hash( 'sha256', serialize( array( $ability->get_input_schema(), $ability->get_output_schema() ) ) );
				// Reject malformed source text before the Adapter normalizes its wire DTO.
				$stage = 'wire_serialization';
				json_encode( array( $ability->get_label(), $ability->get_description() ), JSON_THROW_ON_ERROR );
				$stage = 'official_wire_build';
				$built = MAD4B_SCP_MCP_Adapter_Compatibility::build_ability_wire( $ability );
				if ( is_wp_error( $built ) ) {
					$failure = array( 'stage' => $stage, 'error_class' => 'WP_Error', 'error_code' => sanitize_key( $built->get_error_code() ), 'schema_fingerprint' => '' );
				} elseif ( ! is_array( $built ) || ! isset( $built['wire'] ) || ! is_object( $built['wire'] ) ) {
					$failure = array( 'stage' => $stage, 'error_class' => 'Contract', 'error_code' => 'mcp_catalog_builder_contract_invalid', 'schema_fingerprint' => '' );
				} else {
					$wire = $built['wire'];
					$wire_name = MAD4B_SCP_MCP_Adapter_Compatibility::wire_name( $wire );
					$wire_data = MAD4B_SCP_MCP_Adapter_Compatibility::wire_data( $wire );
					$failure = is_wp_error( $wire_data )
						? array( 'stage' => 'wire_serialization', 'error_class' => 'WP_Error', 'error_code' => sanitize_key( $wire_data->get_error_code() ), 'schema_fingerprint' => '' )
						: self::dto_failure( $wire, $wire_data );
					// Preserve the first failure; serializing it again may throw and
					// otherwise replace the useful validator evidence with a symptom.
					$stage = 'wire_serialization';
					$tool_bytes = $failure || ! is_array( $wire_data ) ? 0 : strlen( json_encode( $wire_data, JSON_THROW_ON_ERROR ) ) + 1;
					$adapter_meta = isset( $built['adapter_meta'] ) && is_array( $built['adapter_meta'] ) ? $built['adapter_meta'] : array();
					if ( ! $failure && ( '' === $wire_name || ! isset( $adapter_meta['ability'] ) || $name !== $adapter_meta['ability'] || isset( $names[ $wire_name ] ) ) ) {
						$failure = array( 'stage' => 'identity', 'error_class' => 'Contract', 'error_code' => 'mcp_identity_collision', 'schema_fingerprint' => '' );
					}
                    $optional_tool = in_array( $name, $optional, true );
                    $tool_byte_limit = $optional_tool
                        ? $limits['max_bytes'] : $limits['configured_max_bytes'];
					if ( ! $failure && $tool_bytes > $tool_byte_limit ) {
						$failure = array(
							'stage' => 'catalog_size',
							'error_class' => 'Budget',
							'error_code' => in_array( $name, $optional, true ) ? 'mcp_optional_catalog_size_excluded' : 'mcp_required_catalog_size_exceeded',
							'schema_fingerprint' => '',
							'tool_bytes' => $tool_bytes,
							'catalog_bytes_before' => max( 0, $catalog_bytes - 32 ),
							'catalog_bytes_limit' => $tool_byte_limit,
						);
					}
					if ( ! $failure ) { $names[ $wire_name ] = true; $catalog_bytes += $tool_bytes; }
				}
			} catch ( Throwable $error ) { $failure = array( 'stage' => $stage, 'error_class' => get_class( $error ), 'error_code' => 'mcp_preflight_exception', 'schema_fingerprint' => '' ); }
			if ( $failure ) {
				if ( ! in_array( $name, $optional, true ) ) $required_failed = true;
				if ( 'mcp_identity_collision' === ( isset( $failure['error_code'] ) ? $failure['error_code'] : '' ) ) {
					$identity_collision = true;
				}
				$failure['failing_ability'] = $name; $failure['source_schema_fingerprint'] = $source_fingerprint; $out['failures'][] = $failure;
				// Fault isolation: exclude the failed tool and retain only verified
				// unique wire names; all permission callbacks remain unchanged.
			} else $out['tools'][] = $name;
		}
		$out['serialized_tool_bytes'] = max( 0, $catalog_bytes - 32 );
		$out['serialized_tool_bytes_limit'] = null;
		$out['per_tool_serialized_bytes_limit'] = $limits['configured_max_bytes'];
        $out['optional_serialized_tool_bytes_limit'] = null;
        $out['optional_per_tool_serialized_bytes_limit'] = $limits['max_bytes'];
        $out['catalog_budget'] = $limits;
		$out['size_policy'] = 'bounded_single_tool_schema_unbounded_total';
		if ( $identity_collision ) {
			// Do not expose a partial executable catalog under an ambiguous
			// MCP tool identity, even when some required tools built successfully.
			$out['blocker'] = 'mcp_catalog_identity_collision';
			$out['tools'] = array();
		} elseif ( $required_failed ) {
			$out['blocker'] = 'mcp_required_tool_preflight_failed';
			$out['tools'] = array();
		}
		$out['degraded'] = ! empty( $out['failures'] ) && '' === $out['blocker'];
		$out['ready'] = '' === $out['blocker'] && ! empty( $out['tools'] );
		if ( ! $out['ready'] && '' === $out['blocker'] ) $out['blocker'] = 'mcp_catalog_empty';
		return $out;
	}

	/** Classify a schema without exposing property names or values. */
	private static function schema_validator_reason( $schema, $prefix ) {
		if ( $schema instanceof \stdClass ) $schema = (array) $schema;
		if ( ! is_array( $schema ) ) return $prefix . '_invalid_object';
		if ( ! array_key_exists( 'type', $schema ) ) return $prefix . '_root_type_missing';
		if ( ! is_string( $schema['type'] ) || 'object' !== $schema['type'] ) return $prefix . '_root_type_not_object';

		$properties_present = array_key_exists( 'properties', $schema );
		$properties = $properties_present ? $schema['properties'] : null;
		if ( $properties instanceof \stdClass ) $properties = (array) $properties;
		if ( $properties_present && ! is_array( $properties ) ) return $prefix . '_properties_not_object';

		if ( array_key_exists( 'required', $schema ) && ! is_array( $schema['required'] ) ) return $prefix . '_required_not_array';
		if ( is_array( $properties ) ) {
			foreach ( $properties as $property ) {
				if ( $property instanceof \stdClass ) $property = (array) $property;
				if ( ! is_array( $property ) ) return $prefix . '_property_not_object';
				if ( isset( $property['type'] ) && ! is_string( $property['type'] ) && ! is_array( $property['type'] ) ) return $prefix . '_property_type_invalid';
			}
		}
		if ( isset( $schema['required'] ) && is_array( $schema['required'] ) ) {
			foreach ( $schema['required'] as $required ) {
				if ( ! is_string( $required ) ) return $prefix . '_required_name_invalid';
				if ( $properties_present && is_array( $properties ) && ! array_key_exists( $required, $properties ) ) return $prefix . '_required_property_missing';
			}
		}
		return '';
	}

	/** Derive locale-independent validator evidence from the DTO wire structure. */
	private static function structural_validator_reason( array $data ) {
		$name = isset( $data['name'] ) ? $data['name'] : '';
		if ( ! is_string( $name ) || '' === $name || strlen( $name ) > 128 || 1 !== preg_match( '/^[A-Za-z0-9_.-]+$/D', $name ) ) return 'tool_name_invalid';

		if ( isset( $data['icons'] ) ) {
			if ( ! is_array( $data['icons'] ) ) return 'tool_icons_invalid';
			foreach ( $data['icons'] as $icon ) {
				if ( ! is_array( $icon ) || ! isset( $icon['src'] ) || ! is_string( $icon['src'] ) ) return 'tool_icon_invalid';
				$src = trim( $icon['src'] );
				$valid_src = 0 === strpos( $src, 'data:' ) ? false !== strpos( $src, ',' ) : ( false !== filter_var( $src, FILTER_VALIDATE_URL ) && ( 0 === strpos( $src, 'http://' ) || 0 === strpos( $src, 'https://' ) ) );
				if ( ! $valid_src ) return 'tool_icon_invalid';
				if ( isset( $icon['mimeType'] ) && ! is_string( $icon['mimeType'] ) ) return 'tool_icon_invalid';
				if ( isset( $icon['sizes'] ) ) {
					if ( ! is_array( $icon['sizes'] ) ) return 'tool_icon_invalid';
					foreach ( $icon['sizes'] as $size ) if ( ! is_string( $size ) || ( 'any' !== strtolower( trim( $size ) ) && 1 !== preg_match( '/^[1-9]\d*x[1-9]\d*$/D', trim( $size ) ) ) ) return 'tool_icon_invalid';
				}
				if ( isset( $icon['theme'] ) && ( ! is_string( $icon['theme'] ) || ! in_array( strtolower( trim( $icon['theme'] ) ), array( 'light', 'dark' ), true ) ) ) return 'tool_icon_invalid';
			}
		}

		if ( isset( $data['annotations'] ) ) {
			if ( ! is_array( $data['annotations'] ) ) return 'tool_annotations_invalid';
			foreach ( $data['annotations'] as $field => $value ) {
				if ( in_array( $field, array( 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint' ), true ) && ! is_bool( $value ) ) return 'tool_annotation_field_invalid';
				if ( 'title' === $field && ( ! is_string( $value ) || '' === trim( $value ) ) ) return 'tool_annotation_field_invalid';
			}
		}

		if ( isset( $data['execution'] ) ) {
			if ( ! is_array( $data['execution'] ) ) return 'tool_execution_invalid';
			if ( isset( $data['execution']['taskSupport'] ) && ( ! is_string( $data['execution']['taskSupport'] ) || ! in_array( $data['execution']['taskSupport'], array( 'forbidden', 'optional', 'required' ), true ) ) ) return 'tool_execution_task_support_invalid';
		}

		$reason = self::schema_validator_reason( isset( $data['inputSchema'] ) ? $data['inputSchema'] : null, 'input_schema' );
		if ( '' !== $reason ) return $reason;
		if ( array_key_exists( 'outputSchema', $data ) ) {
			$reason = self::schema_validator_reason( $data['outputSchema'], 'output_schema' );
			if ( '' !== $reason ) return $reason;
		}
		return '';
	}

	/** Map validator failure into a bounded non-sensitive, locale-stable reason code. */
	public static function validator_reason( $error, array $tool_data = array() ) {
		$structural = self::structural_validator_reason( $tool_data );
		if ( '' !== $structural ) return $structural;
		if ( ! is_wp_error( $error ) || ! method_exists( $error, 'get_error_message' ) ) return 'validator_rejected';
		$message = strtolower( (string) $error->get_error_message() );
		$rules = array(
			'inputschema must be a valid json schema object' => 'input_schema_invalid_object',
			'inputschema must specify a root type' => 'input_schema_root_type_missing',
			'inputschema root type must be' => 'input_schema_root_type_not_object',
			'inputschema properties must be an object/array' => 'input_schema_properties_not_object',
			'inputschema required field must be an array' => 'input_schema_required_not_array',
			'inputschema required field names must be strings' => 'input_schema_required_name_invalid',
			'inputschema required field' => 'input_schema_required_property_missing',
			'outputschema must be a valid json schema object' => 'output_schema_invalid_object',
			'outputschema must specify a root type' => 'output_schema_root_type_missing',
			'outputschema root type must be' => 'output_schema_root_type_not_object',
			'outputschema properties must be an object/array' => 'output_schema_properties_not_object',
			'outputschema required field must be an array' => 'output_schema_required_not_array',
			'outputschema required field names must be strings' => 'output_schema_required_name_invalid',
			'outputschema required field' => 'output_schema_required_property_missing',
			'tool annotations must be an array' => 'tool_annotations_invalid',
			'tool annotation field' => 'tool_annotation_field_invalid',
			'tool execution must be an object/array' => 'tool_execution_invalid',
			'tool execution tasksupport must' => 'tool_execution_task_support_invalid',
			'tool name' => 'tool_name_invalid',
			'tool description must be a string' => 'tool_description_invalid',
			'tool title must be a string' => 'tool_title_invalid',
			'tool _meta must be an object/array' => 'tool_meta_invalid',
			'tool icons' => 'tool_icons_invalid',
			'icon at index' => 'tool_icon_invalid',
		);
		foreach ( $rules as $needle => $reason ) if ( false !== strpos( $message, $needle ) ) return $reason;
		if ( false !== strpos( $message, 'inputschema property' ) && false !== strpos( $message, 'must be an object' ) ) return 'input_schema_property_not_object';
		if ( false !== strpos( $message, 'inputschema property' ) && false !== strpos( $message, 'type must be a string or array' ) ) return 'input_schema_property_type_invalid';
		if ( false !== strpos( $message, 'outputschema property' ) && false !== strpos( $message, 'must be an object' ) ) return 'output_schema_property_not_object';
		if ( false !== strpos( $message, 'outputschema property' ) && false !== strpos( $message, 'type must be a string or array' ) ) return 'output_schema_property_type_invalid';
		return 'validator_rejected';
	}

	/**
	 * Protection behavior excluded by default ONLY for the embedded legacy
	 * Validator's stdClass-properties false positive. JSON {} is an object,
	 * not an array; the exact wire and structural schema checks still run.
	 * No other validation error is ignored and no execution grants change.
	 */
	private static function legacy_properties_false_positive( $error, array $data ) {
		if ( ! is_wp_error( $error ) || 'mcp_tool_validation_failed' !== $error->get_error_code()
			|| '' !== self::structural_validator_reason( $data ) ) return false;
		$message = strtolower( trim( (string) $error->get_error_message() ) );
		$message = preg_replace( '/^tool validation failed:\s*/', '', $message );
		$parts = preg_split( '/\s*[,;]\s*/', $message, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || ! $parts ) return false;
		$permitted = array(
			'tool inputschema properties must be an object/array' =>
				isset( $data['inputSchema']['properties'] ) && $data['inputSchema']['properties'] instanceof \stdClass,
			'tool outputschema properties must be an object/array' =>
				isset( $data['outputSchema']['properties'] ) && $data['outputSchema']['properties'] instanceof \stdClass,
		);
		foreach ( $parts as $part ) {
			if ( ! isset( $permitted[ trim( $part ) ] ) || true !== $permitted[ trim( $part ) ] ) return false;
		}
		return true;
	}

	/** Official validator plus exact wire serialization. Only bounded diagnostic fields escape. */
	public static function dto_failure( $dto, $prepared_data = null ) {
		$stage = 'wire_serialization'; $fingerprint = '';
		try {
			if ( ! class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) ) throw new RuntimeException( 'adapter_compatibility_unavailable' );
			$data = null === $prepared_data
				? MAD4B_SCP_MCP_Adapter_Compatibility::wire_data( $dto )
				: $prepared_data;
			if ( is_wp_error( $data ) || ! is_array( $data ) ) throw new RuntimeException( 'wire_data_unavailable' );
			$fingerprint = hash( 'sha256', serialize( array( $data['inputSchema'] ?? null, $data['outputSchema'] ?? null ) ) );
			$json = json_encode( $data, JSON_THROW_ON_ERROR );

			// MCP Adapter <=0.6 exposes its own DTO validator. Adapter >=0.7
			// projects through exact php-mcp-schema Records instead, so successful
			// projection itself is the official schema validation boundary.
			$stage = 'official_schema_validation';
			if ( class_exists( 'WP\\MCP\\Domain\\Tools\\McpToolValidator' )
				&& method_exists( 'WP\\MCP\\Domain\\Tools\\McpToolValidator', 'validate_tool_dto' )
				&& is_object( $dto )
				&& method_exists( $dto, 'toArray' ) ) {
				$valid = \WP\MCP\Domain\Tools\McpToolValidator::validate_tool_dto( $dto );
				if ( is_wp_error( $valid ) && ! self::legacy_properties_false_positive( $valid, $data ) ) return array(
					'stage' => $stage,
					'error_class' => 'WP_Error',
					'error_code' => sanitize_key( $valid->get_error_code() ),
					'validator_reason' => self::validator_reason( $valid, $data ),
					'schema_fingerprint' => $fingerprint,
				);
			}

			// Keep MAD4B's generation-neutral structural invariants after official
			// projection. They protect the compact external catalog without
			// pretending to replace the Adapter's revision schema validation.
			$stage = 'wire_schema_shape'; $wire = json_decode( $json );
			if ( ! is_object( $wire ) || ! isset( $wire->inputSchema ) || ! is_object( $wire->inputSchema ) || 'object' !== ( $wire->inputSchema->type ?? '' ) || ( property_exists( $wire->inputSchema, 'properties' ) && ! is_object( $wire->inputSchema->properties ) ) ) throw new RuntimeException( 'wire_input_schema_invalid' );
			if ( isset( $wire->outputSchema ) && ( ! is_object( $wire->outputSchema ) || 'object' !== ( $wire->outputSchema->type ?? '' ) ) ) throw new RuntimeException( 'wire_output_schema_invalid' );
			return null;
		} catch ( Throwable $error ) {
			return array(
				'stage' => $stage,
				'error_class' => get_class( $error ),
				'error_code' => 'mcp_tool_serialization_invalid',
				'schema_fingerprint' => $fingerprint,
			);
		}
	}

	/** Freeze reviewed identity/classification once, at server materialization, before OAuth. */
	public static function capture_classification( $server, array $expected ) {
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_tools' ) || ! class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) ) throw new RuntimeException( 'mad4b_catalog_capture_unavailable' );
        $capture_budget = MAD4B_SCP_MCP_Catalog_Budget::limits( count( $expected ) );
        $max_tools = $capture_budget['max_tools'];
		// The inventory size here must match its exact materialized tool set.
		$reviewed = MAD4B_SCP_Servers::chatgpt_reviewed_direct_step_up_tools();
		$dynamic_rows = class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' )
			? MAD4B_SCP_ChatGPT_Tool_Projection::effective_projection_rows()
			: array();
		$tools = MAD4B_SCP_MCP_Adapter_Compatibility::bounded_server_tools( $server, $max_tools );
		if ( is_wp_error( $tools ) || ! is_array( $tools ) ) throw new RuntimeException(
			is_wp_error( $tools ) && 'mad4b_mcp_tool_inventory_overflow' === $tools->get_error_code()
				? 'mad4b_catalog_capture_budget_exceeded'
				: 'mad4b_catalog_capture_unavailable'
		);

		$captured = array();
		foreach ( $tools as $key => $dto ) {
			$name = MAD4B_SCP_MCP_Adapter_Compatibility::wire_name( $dto );
			if ( '' === $name || ( is_string( $key ) && '' !== $key && $key !== $name ) ) throw new RuntimeException( 'mad4b_catalog_capture_identity_invalid' );
			$bound = $server->get_mcp_tool( $name );
			$meta = is_object( $bound ) && method_exists( $bound, 'get_adapter_meta' ) ? $bound->get_adapter_meta() : array();
			$ability = isset( $meta['ability'] ) ? (string) $meta['ability'] : '';
			if ( ! in_array( $ability, $expected, true ) ) throw new RuntimeException( 'mad4b_catalog_capture_identity_invalid' );
			$wire_data = MAD4B_SCP_MCP_Adapter_Compatibility::wire_data( $dto );
			if ( is_wp_error( $wire_data ) || ! is_array( $wire_data ) ) throw new RuntimeException( 'mad4b_catalog_capture_serialization_invalid' );

			$dynamic = isset( $dynamic_rows[ $ability ] ) && is_array( $dynamic_rows[ $ability ] );
			$dynamic_readonly = $dynamic && 'read' === $dynamic_rows[ $ability ]['lane'] && ! empty( $dynamic_rows[ $ability ]['readonly'] );
			$dynamic_breakglass = $dynamic && ! empty( $dynamic_rows[ $ability ]['breakglass'] );
			$direct_step_up = in_array( $ability, $reviewed, true );
			$captured[ $name ] = array(
				'ability' => $ability,
				'direct_step_up' => $direct_step_up,
				'dynamic_projection' => $dynamic,
				'input_schema_sha256' => $dynamic ? $dynamic_rows[ $ability ]['input_schema_sha256'] : '',
				'classification_sha256' => $dynamic ? $dynamic_rows[ $ability ]['classification_sha256'] : '',
				'wire_sha256' => $dynamic ? hash( 'sha256', wp_json_encode( $wire_data ) ) : '',
				'dynamic_readonly' => $dynamic_readonly,
				'dynamic_breakglass' => $dynamic_breakglass,
				'exact_chatgpt_client_required' => $direct_step_up || ( $dynamic && ! $dynamic_readonly ),
			);
		}
		if ( ! empty( self::$registered_classification ) && self::$registered_classification !== $captured ) throw new RuntimeException( 'mad4b_catalog_classification_changed' );
		self::$registered_classification = $captured;
		self::$classification_server = spl_object_hash( $server );
		foreach ( $captured as $name => $row ) if ( $row['dynamic_projection'] ) self::$registered_callbacks[ $name ] = MAD4B_SCP_ChatGPT_Tool_Projection::callback_identity( $server->get_mcp_tool( $name ) );
	}

	public static function materialized_callbacks_match( $tool, $server ) {
		if ( ! class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) ) return false;
		$wire = MAD4B_SCP_MCP_Adapter_Compatibility::runtime_tool_wire( $tool, $server );
		if ( is_wp_error( $wire ) ) return false;
		$name = MAD4B_SCP_MCP_Adapter_Compatibility::wire_name( $wire );
		return '' !== $name
			&& spl_object_hash( $server ) === self::$classification_server
			&& isset( self::$registered_callbacks[ $name ] )
			&& self::$registered_callbacks[ $name ] === MAD4B_SCP_ChatGPT_Tool_Projection::callback_identity( $tool );
	}

	public static function classification_snapshot() { return self::$registered_classification; }

	/** Deny-only final filter: never restore tools removed by earlier role/authority filters. */
	private static function ability_is_direct_step_up( $ability_name ) {
		$ability_name = (string) $ability_name;
		if ( '' === $ability_name || ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) || ! wp_has_ability( $ability_name ) ) return false;
		$ability = wp_get_ability( $ability_name );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) ) return false;
		$meta = $ability->get_meta();
		$mcp = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		return ! empty( $mcp['chatgpt_direct_step_up'] )
			&& ! empty( $mcp['exact_chatgpt_client_required'] )
			&& 'enrollment' === ( isset( $mcp['surface'] ) ? (string) $mcp['surface'] : '' )
			&& array_key_exists( 'readonly', $annotations )
			&& false === $annotations['readonly'];
	}

	/** Deny-only final filter: never restore tools removed by earlier role/authority filters. */
	public static function filter_serializable_tools( $tools, $server ) {
		if ( ! is_array( $tools ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || 'mad4b-chatgpt' !== $server->get_server_id() ) return $tools;
		$step_up_visible = class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false )
			&& MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
			&& MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE )
			&& class_exists( 'MAD4B_SCP_Local_OAuth_Server', false )
			&& MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is( MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID );
		$safe = array();
		foreach ( $tools as $dto ) {
			$name = class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) ? MAD4B_SCP_MCP_Adapter_Compatibility::wire_name( $dto ) : '';
			$bound = $name ? $server->get_mcp_tool( $name ) : null;
			$meta = is_object( $bound ) && method_exists( $bound, 'get_adapter_meta' ) ? $bound->get_adapter_meta() : array();
			$ability = is_array( $meta ) && isset( $meta['ability'] ) ? (string) $meta['ability'] : '';
			$captured = isset( self::$registered_classification[ $name ] ) ? self::$registered_classification[ $name ] : null;
			if ( spl_object_hash( $server ) !== self::$classification_server || ! is_array( $captured ) || $ability !== $captured['ability'] ) throw new RuntimeException( 'mad4b_catalog_classification_unavailable' );
			$direct_step_up = ! empty( $captured['direct_step_up'] );
			$dynamic = ! empty( $captured['dynamic_projection'] );
			$dynamic_readonly = ! empty( $captured['dynamic_readonly'] );
			$dynamic_breakglass = ! empty( $captured['dynamic_breakglass'] );
			if ( $dynamic && ! MAD4B_SCP_ChatGPT_Tool_Projection::materialized_tool_matches( $bound, $server ) ) continue;
			if ( $dynamic && ( ! class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' ) || ! MAD4B_SCP_ChatGPT_Tool_Projection::is_projected( $ability ) ) ) continue;

			// Dynamic projection changes discoverability only. Mutating projections
			// require the exact ChatGPT step-up bearer for visibility; the original
			// Ability permission callback remains authoritative for execution.
			if ( ( $direct_step_up || ( $dynamic && ! $dynamic_readonly ) ) && ! $step_up_visible ) continue;
			if ( $dynamic_breakglass ) {
				$breakglass_scope_visible = class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false )
					&& MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
					&& (
						MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( MAD4B_SCP_OAuth_Resource_Bridge::BREAKGLASS_SCOPE )
						|| ( '' !== $ability && MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'ability:' . $ability ) )
					);
				if ( ! $breakglass_scope_visible || ! class_exists( 'MAD4B_SCP_Policy' ) || ! MAD4B_SCP_Policy::can_breakglass() ) continue;
			}

			$failure = self::dto_failure( $dto );
			if ( ! $failure ) { $safe[] = $dto; continue; }
			if ( ! $direct_step_up && ! $dynamic ) throw new RuntimeException( 'mad4b_required_catalog_schema_invalid' );
			$failure['failing_ability'] = $ability;
			if ( ! self::$failure_logged ) {
				self::$failure_logged = true;
				error_log( '[MAD4B MCP preflight] ' . wp_json_encode( $failure ) );
			}
		}
		return $safe;
	}

	public static function optional_projections( array $abilities = array() ) {
		// Required base transport tools never degrade. Reviewed direct step-ups and
		// explicitly persisted dynamic projections are optional isolation units.
		if ( empty( $abilities ) && ! empty( self::$registered_classification ) ) $abilities = array_column( self::$registered_classification, 'ability' );
		elseif ( empty( $abilities ) && class_exists( 'MAD4B_SCP_Servers', false ) ) {
			$abilities = array_merge(
				class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' ) ? MAD4B_SCP_ChatGPT_Tool_Projection::projected_ability_names() : array(),
				MAD4B_SCP_Servers::chatgpt_reviewed_direct_step_up_tools()
			);
		}
		$dynamic = class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' )
			? array_fill_keys( MAD4B_SCP_ChatGPT_Tool_Projection::projected_ability_names(), true )
			: array();
		// Reuse the canonical MCP materialization classification to isolate
		// optional validation failures without hiding otherwise valid tools.
		// Never classify an unknown provider Ability as optional by metadata alone.
		$materialized_optional = class_exists( 'MAD4B_SCP_Servers' )
			&& method_exists( 'MAD4B_SCP_Servers', 'chatgpt_materialization_optional_tools' )
			? array_fill_keys( MAD4B_SCP_Servers::chatgpt_materialization_optional_tools( $abilities ), true )
			: array();
		$optional = array();
		foreach ( array_values( array_unique( array_map( 'strval', $abilities ) ) ) as $ability_name ) {
			if ( isset( $dynamic[ $ability_name ] ) || isset( $materialized_optional[ $ability_name ] ) ) {
				$optional[] = $ability_name;
				continue;
			}
			if ( ! empty( self::$registered_classification ) ) {
				foreach ( self::$registered_classification as $captured ) {
					if ( $ability_name === $captured['ability'] && ! empty( $captured['direct_step_up'] ) ) $optional[] = $ability_name;
				}
			} elseif ( self::ability_is_direct_step_up( $ability_name ) ) {
				$optional[] = $ability_name;
			}
		}
		return array_values( array_unique( $optional ) );
	}

	public static function inspect( $server, array $expected_abilities ) {
		$out = array( 'contract' => self::CONTRACT, 'observed' => false, 'ready' => false, 'tool_count' => 0, 'actual_names' => array(), 'actual_abilities' => array(), 'missing_abilities' => array(), 'unexpected_abilities' => array(), 'blocker' => 'mcp_server_not_materialized' );
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_tools' ) || ! method_exists( $server, 'get_mcp_tool' ) || ! class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' ) ) return $out;
        $inspect_budget = MAD4B_SCP_MCP_Catalog_Budget::limits( count( $expected_abilities ) );
        $max_tools = $inspect_budget['max_tools'];
		// No fixed total tool count; the Adapter inventory is compared with the
		// expected materialized set for integrity.
		try {
			$tools = MAD4B_SCP_MCP_Adapter_Compatibility::bounded_server_tools( $server, $max_tools );
			if ( is_wp_error( $tools ) ) {
				$out['blocker'] = 'mad4b_mcp_tool_inventory_overflow' === $tools->get_error_code()
					? 'mcp_catalog_budget_exceeded'
					: 'mcp_server_tool_projection_failed';
				return $out;
			}
			if ( ! is_array( $tools ) ) { $out['blocker'] = 'mcp_server_tool_projection_failed'; return $out; }
			$out['observed'] = true;
			$out['tool_count'] = count( $tools );
			foreach ( $tools as $key => $dto ) {
				$name = MAD4B_SCP_MCP_Adapter_Compatibility::wire_name( $dto );
				if ( '' === $name || ! preg_match( '/^[A-Za-z0-9_.-]{1,128}$/D', $name ) || ( is_string( $key ) && '' !== $key && $key !== $name ) ) { $out['blocker'] = 'mcp_tool_identity_invalid'; return $out; }
				$tool = $server->get_mcp_tool( $name );
				$meta = is_object( $tool ) && method_exists( $tool, 'get_adapter_meta' ) ? $tool->get_adapter_meta() : array();
				$ability = is_array( $meta ) && isset( $meta['ability'] ) && is_string( $meta['ability'] ) ? $meta['ability'] : '';
				if ( ! preg_match( '/^[a-z0-9_-]+\/[a-z0-9_-]{1,128}$/D', $ability ) ) { $out['blocker'] = 'mcp_tool_ability_binding_invalid'; return $out; }
				$failure = self::dto_failure( $dto );
				if ( $failure ) { $failure['failing_ability'] = $ability; $out['serialization_failure'] = $failure; $out['blocker'] = 'mcp_actual_tool_serialization_failed'; return $out; }
				$out['actual_names'][] = $name;
				$out['actual_abilities'][] = $ability;
			}
			sort( $out['actual_names'], SORT_STRING );
			sort( $out['actual_abilities'], SORT_STRING );
			$out['missing_abilities'] = array_values( array_diff( $expected_abilities, $out['actual_abilities'] ) );
			$out['unexpected_abilities'] = array_values( array_diff( $out['actual_abilities'], $expected_abilities ) );
			sort( $out['missing_abilities'], SORT_STRING );
			sort( $out['unexpected_abilities'], SORT_STRING );
			$out['inventory_fingerprint'] = hash( 'sha256', wp_json_encode( array( $out['actual_names'], $out['actual_abilities'] ) ) );
			$out['blocker'] = empty( $tools ) ? 'mcp_catalog_empty' : ( count( array_unique( $out['actual_abilities'] ) ) !== count( $tools ) ? 'mcp_catalog_duplicate_ability' : ( ! empty( $out['missing_abilities'] ) || ! empty( $out['unexpected_abilities'] ) ? 'mcp_catalog_projection_mismatch' : '' ) );
			$out['ready'] = '' === $out['blocker'];
		} catch ( Throwable $error ) { $out['blocker'] = 'mcp_catalog_inspection_failed'; }
		return $out;
	}

	/** Bounded observation of failed fixed Developer read calls. No payload or authority changes. */
	private static function observe_fixed_developer_read( $response, $request ) {
		try {
			if ( ! is_object( $response ) || ! method_exists( $response, 'get_status' ) || ! method_exists( $response, 'get_data' ) ) return;
			$body = $request->get_json_params();
			if ( ! is_array( $body ) || 'tools/call' !== ( $body['method'] ?? '' ) ) return;
			$name = $body['params']['name'] ?? '';
			if ( ! in_array( $name, array( 'mad4b-developer-discover', 'mad4b-developer-info' ), true ) ) return;
			$data = $response->get_data();
			if ( $data instanceof stdClass ) $data = (array) $data;
			if ( is_object( $data ) && method_exists( $data, 'toArray' ) ) $data = $data->toArray();
			if ( ! is_array( $data ) ) $data = array();
			$rpc = $data['error'] ?? null;
			if ( is_object( $rpc ) && method_exists( $rpc, 'toArray' ) ) $rpc = $rpc->toArray();
			if ( $rpc instanceof stdClass ) $rpc = (array) $rpc;
			$result = $data['result'] ?? null;
			if ( is_object( $result ) && method_exists( $result, 'toArray' ) ) $result = $result->toArray();
			if ( $result instanceof stdClass ) $result = (array) $result;
			$status = (int) $response->get_status();
			$event = array( 'tool' => $name, 'http_status' => $status,
				'outcome' => $status >= 400 ? 'http_error' : ( is_array( $rpc ) ? 'rpc_error' : ( is_array( $result ) ? ( ! empty( $result['isError'] ) ? 'tool_error' : 'result' ) : 'unknown' ) ),
				'verified_bearer' => class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false ) && MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() );
			$code = $data['code'] ?? '';
			if ( is_string( $code ) && preg_match( '/^mad4b_[a-z0-9_]{1,96}$/D', $code ) ) $event['wp_error_code'] = $code;
			if ( is_array( $rpc ) && is_int( $rpc['code'] ?? null ) ) $event['rpc_error_code'] = $rpc['code'];
			// Only verified requests are logged; never persist arguments, result content, messages or identifiers.
			if ( $event['verified_bearer'] ) error_log( '[MAD4B fixed developer read] ' . wp_json_encode( $event ) );
		} catch ( Throwable $ignored ) { /* Observation must not change the response. */ }
	}

	public static function observe_response( $response, $rest_server, $request ) {
		unset( $rest_server );
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) || '/mcp/mad4b-chatgpt' !== rtrim( (string) $request->get_route(), '/' ) || 'POST' !== $request->get_method() ) return $response;
		if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false ) || ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() ) return $response;
		self::observe_fixed_developer_read( $response, $request );
		$body = $request->get_json_params();
		$method = is_array( $body ) && isset( $body['method'] ) && is_string( $body['method'] ) ? $body['method'] : '';
		if ( ! in_array( $method, array( 'initialize', 'tools/list' ), true ) || ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'header' ) ) return $response;
		$data = $response->get_data();
		if ( $data instanceof stdClass ) $data = (array) $data;
		if ( is_object( $data ) && method_exists( $data, 'toArray' ) ) {
			try { $data = $data->toArray(); } catch ( Throwable $error ) { $data = null; }
		}
		// Adapter generations expose nested response records differently:
		// 0.6.x may surface DTO/stdClass values while 0.7.x returns exact-revision
		// JsonSerializable Records. Normalize only record envelopes here; protocol
		// payload values are never copied into diagnostic headers/logs.
		if ( is_array( $data ) && isset( $data['result'] ) && is_object( $data['result'] ) ) {
			try {
				$normalized = class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' )
					? MAD4B_SCP_MCP_Adapter_Compatibility::wire_data( $data['result'] )
					: null;
				$data['result'] = is_wp_error( $normalized ) || ! is_array( $normalized ) ? null : $normalized;
			} catch ( Throwable $error ) { $data['result'] = null; }
		}
		if ( is_array( $data ) && isset( $data['error'] ) && is_object( $data['error'] ) ) {
			try {
				$normalized_error = class_exists( 'MAD4B_SCP_MCP_Adapter_Compatibility' )
					? MAD4B_SCP_MCP_Adapter_Compatibility::wire_data( $data['error'] )
					: null;
				if ( ! is_wp_error( $normalized_error ) && is_array( $normalized_error ) ) $data['error'] = $normalized_error;
			} catch ( Throwable $error ) {}
		}
		$status = (int) $response->get_status();
		$outcome = $status >= 400 ? 'http_error' : ( ! is_array( $data ) || isset( $data['error'] ) || ! isset( $data['result'] ) || ! is_array( $data['result'] ) ? 'rpc_error' : 'ready' );
		if ( 'ready' === $outcome && 'initialize' === $method ) {
			$result = $data['result'];
			if ( ! isset( $result['protocolVersion'], $result['serverInfo'], $result['capabilities'] ) || ! is_string( $result['protocolVersion'] ) ) $outcome = 'rpc_error';
		}
		$count = null;
		if ( 'ready' === $outcome && 'tools/list' === $method ) {
			$listed = isset( $data['result']['tools'] ) ? $data['result']['tools'] : null;
			$count = is_array( $listed ) ? count( $listed ) : null;
			if ( null === $count ) $outcome = 'catalog_invalid';
			elseif ( 0 === $count ) $outcome = 'catalog_empty';
			// Aggregate tools/list count is telemetry, not a fixed limit on the Ability universe.
		}
        // Server-measured latency includes bootstrap and serialization.
        // No request payload, bearer, client identity or tool arguments persist.
        if ( 'ready' === $outcome && 'tools/list' === $method
             && isset( $_SERVER['REQUEST_TIME_FLOAT'] )
             && is_numeric( $_SERVER['REQUEST_TIME_FLOAT'] ) ) {
            $elapsed_ms = max( 0, ( microtime( true ) - (float) $_SERVER['REQUEST_TIME_FLOAT'] ) * 1000 );
            MAD4B_SCP_MCP_Catalog_Budget::observe( $elapsed_ms, $count );
        }
		// No body, request ID, token, cookie, session value, or error message is copied.
		$evidence = array( 'contract' => self::CONTRACT, 'stage' => $method, 'http_status' => $status, 'outcome' => $outcome, 'session_header_present' => '' !== (string) $request->get_header( 'mcp-session-id' ), 'protocol_header_present' => '' !== (string) $request->get_header( 'mcp-protocol-version' ), 'tool_count' => $count );
		if ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) && isset( $data['error']['code'] ) && is_int( $data['error']['code'] ) ) $evidence['rpc_error_code'] = $data['error']['code'];
		$response->header( 'X-MAD4B-MCP-Stage', $method );
		$response->header( 'X-MAD4B-MCP-Outcome', $outcome );
		if ( 'ready' !== $outcome && ! self::$failure_logged ) {
			self::$failure_logged = true;
			error_log( '[MAD4B MCP discovery] ' . wp_json_encode( $evidence ) );
		}
		return $response;
	}
}
MAD4B_SCP_MCP_Catalog_Diagnostics::boot();
