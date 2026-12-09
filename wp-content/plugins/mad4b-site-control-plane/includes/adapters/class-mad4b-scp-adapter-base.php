<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/../class-mad4b-scp-mutation-principal.php';

if ( ! class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' ) ) {
	require_once dirname( __DIR__ ) . '/class-mad4b-scp-provider-compatibility-certification.php';
}

abstract class MAD4B_SCP_Adapter_Base {
	abstract public function id();
	abstract public function label();
	abstract public function is_available();
	abstract public function ability_names();
	abstract public function register_abilities();

	public function register_category() { wp_register_ability_category( 'mad4b-' . $this->id(), array( 'label' => 'MAD4B ' . $this->label(), 'description' => 'Governed ' . $this->label() . ' integration abilities.' ) ); }

	public function status() {
		$available = (bool) $this->is_available();
		$version = $this->detect_plugin_version();
		$certification = $this->provider_certification( $available );
		if ( '' === $version && is_array( $certification ) && ! empty( $certification['installed_version'] ) ) $version = (string) $certification['installed_version'];
		$status = array(
			'id' => $this->id(), 'label' => $this->label(), 'available' => $available,
			'abilities' => $this->ability_names(), 'version' => $version,
			'mutation_master_enabled' => MAD4B_SCP_Policy::can_mutate(),
			'reversible_contracts' => $this->reversible_contracts(),
		);
		if ( is_array( $certification ) ) $status['provider_certification'] = $certification;
		$status['mutation_requires_certification'] = $this->mutation_requires_certification();
		if ( class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' ) && MAD4B_SCP_Provider_Compatibility_Certification::supports_provider( $this->provider_key() ) ) {
			// Keep provider_certification as immutable artifact/runtime truth. Capability
			// certification is a separate authority and must never rewrite
			// runtime_contract_ok, especially when a drifted capability is restored by
			// bounded behavioral evidence.
			$status['capability_certification'] = MAD4B_SCP_Provider_Compatibility_Certification::assess_provider( $this->provider_key(), $this );
			$status['capability_mount_projection'] = MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection( $this->provider_key(), $this );
			$status['capability_certification_mode'] = 'per_ability_separate_from_artifact_truth';
		}
		return $status;
	}

	public function provider_key() { return sanitize_key( (string) $this->certified_provider_key() ); }
	public function runtime_version() { return (string) $this->detect_plugin_version(); }
	protected function certified_provider_key() { return $this->id(); }
	protected function provider_certification( $available ) {
		if ( ! class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) return null;
		return MAD4B_SCP_Provider_Contracts::runtime_status( $this->certified_provider_key(), (bool) $available );
	}
	protected function mutation_requires_certification() {
		$required = 'media' !== $this->id();
		return (bool) apply_filters( 'mad4b_scp_adapter_mutation_requires_certification', $required, $this->id(), $this );
	}

	/**
	 * Explicit ability => restore-contract map. Empty means governed but not reversible.
	 * Subclasses must opt in per ability; discovery never infers reversibility from a writer.
	 */
	public function reversible_contracts() { return array(); }
	public function reversible_contract_for( $ability_name ) {
		$contracts = $this->reversible_contracts();
		$contract = isset( $contracts[ $ability_name ] ) ? (string) $contracts[ $ability_name ] : '';
		return preg_match( '/^mad4b\.rollback\.[a-z0-9._-]+\.v[0-9]+$/', $contract ) ? $contract : '';
	}
	public function capture_reversible_state( $ability_name, array $input ) { return new WP_Error( 'mad4b_reversible_capture_unsupported', 'This adapter ability has no reversible capture implementation.' ); }
	public function read_reversible_state( $ability_name, array $target ) { return new WP_Error( 'mad4b_reversible_readback_unsupported', 'This adapter ability has no reversible readback implementation.' ); }
	public function restore_reversible_state( $ability_name, array $target, array $state, array $record ) { return new WP_Error( 'mad4b_reversible_restore_unsupported', 'This adapter ability has no reversible restore implementation.' ); }

	/** Preserve the legacy exists/value contract only where a single row is sufficient.
	 * This is a cardinality observation, not a transaction or a mutation permission.
	 */
	protected function single_post_meta_state( $id, $key ) {
		$exists = metadata_exists( 'post', $id, $key );
		$rows = get_post_meta( $id, $key, false );
		$value = get_post_meta( $id, $key, true );
		// This is the effective WordPress API projection. Metadata filters may
		// redirect it to a custom store; row shape does not prove physical storage.
		$count = is_array( $rows ) ? count( $rows ) : null;
		$reason = null;
		if ( ! is_bool( $exists ) || null === $count ) $reason = 'INVALID_API_OBSERVATION';
		elseif ( $count > 1 ) $reason = 'MULTIPLE_API_ROWS';
		elseif ( $count !== ( $exists ? 1 : 0 ) ) $reason = 'EXISTENCE_CARDINALITY_MISMATCH';
		elseif ( $exists && reset( $rows ) !== $value ) $reason = 'SINGLE_VALUE_PROJECTION_MISMATCH';
		if ( null !== $reason )
			return new WP_Error( 'mad4b_single_meta_contract_incomplete', 'Single-row metadata contract cannot represent the observed rows. Dedicated storage review is required.',
				array( 'storage_observation' => array( 'scope' => 'wordpress_post_meta_api', 'reason' => $reason,
					'api_row_count' => $count, 'exists' => is_bool( $exists ) ? $exists : null,
					'physical_storage_verified' => false, 'mutation_qualified' => false, 'authorizing' => false ) ) );
		return array( 'exists' => $exists, 'value' => $value );
	}

	protected function restore_single_post_meta_state( $id, $key, array $state ) {
		if ( ! is_bool( $state['exists'] ?? null ) || ! array_key_exists( 'value', $state ) )
			return new WP_Error( 'mad4b_single_meta_restore_invalid', 'Single-row rollback state is incomplete.' );
		$state = array( 'exists' => $state['exists'], 'value' => $state['value'] );
		$current = $this->single_post_meta_state( $id, $key );
		if ( is_wp_error( $current ) ) return $current;
		if ( $current === $state ) return true;
		if ( $state['exists'] ) update_post_meta( $id, $key, wp_slash( $state['value'] ) ); else delete_post_meta( $id, $key );
		$after = $this->single_post_meta_state( $id, $key );
		if ( is_wp_error( $after ) ) return $after;
		if ( $after !== $state ) return new WP_Error( 'mad4b_single_meta_restore_mismatch', 'Single-row rollback readback does not match the saved state.' );
		return true;
	}

	/**
	 * High-risk canary execution is opt-in per adapter and per exact ability.
	 * The default is permanently fail-closed. The Control Plane wrapper owns NHI,
	 * one-time approval, budgets and evidence binding; an adapter opt-in must still
	 * re-run its native/runtime safety guards before producing any side effect.
	 */
	public function supports_canary_execution( $ability_name ) { return false; }
	public function execute_canary( $ability_name, array $input ) {
		return new WP_Error( 'mad4b_provider_canary_execution_unsupported', 'This adapter does not implement governed canary execution for the requested ability.' );
	}

	/**
	 * Public canary responses never expose the raw provider result. Adapters may
	 * explicitly opt into a bounded, non-sensitive summary. Empty is the safe
	 * default; the wrapper still records a digest of the complete provider result.
	 */
	public function canary_result_summary( $ability_name, $result ) { return array(); }

	/**
	 * Optional provider-neutral content-experience helpers.
	 *
	 * Adapters opt in explicitly. The base never infers helper write support from
	 * plugin presence or from an arbitrary Ability name.
	 */
	public function content_experience_helpers() { return array(); }
	/** Optional provider-declared media-field candidates for Content Experience bootstrap. */
	public function content_experience_media_field_candidates( $post_type ) { return array(); }
	public function plan_content_experience_helper( $helper_id, $input, array $profile, $operation ) {
		return new WP_Error( 'mad4b_content_experience_helper_planning_unsupported', 'Adapter does not implement this content-experience helper.' );
	}
	public function apply_content_experience_helper( $helper_id, array $plan, array $context ) {
		return new WP_Error( 'mad4b_content_experience_helper_apply_unsupported', 'Adapter does not implement this content-experience helper.' );
	}
	public function capture_content_experience_helper_state( $helper_id, array $plan, array $context ) {
		return new WP_Error( 'mad4b_content_experience_helper_capture_unsupported', 'Adapter does not implement reversible helper state capture.' );
	}
	public function restore_content_experience_helper_state( $helper_id, array $state, array $context ) {
		return new WP_Error( 'mad4b_content_experience_helper_restore_unsupported', 'Adapter does not implement reversible helper restore.' );
	}
	public function verify_content_experience_helper( $helper_id, array $context ) {
		return array( 'supported' => false, 'verified' => false, 'reason_code' => 'helper_verification_unsupported' );
	}

	public function declared_server_for_ability( $ability_name ) {
		$map = $this->ability_names();
		foreach ( array( 'content', 'write', 'admin', 'read' ) as $surface ) {
			if ( isset( $map[ $surface ] ) && is_array( $map[ $surface ] ) && in_array( $ability_name, $map[ $surface ], true ) ) return 'mad4b-' . $surface;
		}
		return '';
	}

	/**
	 * Default native write-mount gate, shared by every reviewed Adapter.
	 *
	 * The original Server Write Catalog asks adapters for live eligibility
	 * BEFORE adding content/admin/write operations to MCP. A new Adapter
	 * without a custom guard must not inherit an executable write mount
	 * merely because a WordPress Ability was registered. This is not a
	 * permission or grant: certification and original authorization still run.
	 * More restrictive provider-specific overrides take precedence.
	 */
	public function mutation_ability_runtime_eligibility( $ability_name ) {
		$names = $this->ability_names();
		foreach ( array( 'content', 'admin', 'write' ) as $surface ) {
			if ( isset( $names[ $surface ] ) && is_array( $names[ $surface ] )
				&& in_array( (string) $ability_name, $names[ $surface ], true ) ) {
				return $this->is_available() ? true : $this->unavailable_error();
			}
		}
		return new WP_Error( 'mad4b_adapter_mutation_not_declared',
			'The requested native mutation is not declared by this adapter.' );
	}

	private function mutation_permission_callback( $permission, $readonly, $ability_name, $surface ) {
		if ( $readonly ) return $permission;
		return function ( $input = null ) use ( $permission, $ability_name, $surface ) {
			// A trusted local WP-CLI operator explicitly selected an enrolled
			// WordPress user. Only the exact draft-content ability may inherit
			// that user's existing post permissions; no remote MCP request, NHI
			// issuance, unrelated mutating ability or publish operation qualifies.
			$native_draft = 'mad4b/content-apply-bundle' === $ability_name
				&& class_exists( 'MAD4B_SCP_Policy' )
				&& MAD4B_SCP_Policy::can_native_content_draft( $input );
			$granted = call_user_func( $permission, $input );
			if ( is_wp_error( $granted ) || ( ! $granted && ! $native_draft ) ) return $granted;
			// The Write catalog is request-local and can cache a previously
			// ready adapter. A provider that disappears after mounting must not
			// retain permission via the already-registered WordPress Ability.
			// Reuse the SAME provider-specific runtime gate as the mount resolver;
			// never infer write authority from a cached descriptor or annotation.
			$runtime_eligibility = $this->mutation_ability_runtime_eligibility( $ability_name );
			if ( true !== $runtime_eligibility ) return is_wp_error( $runtime_eligibility )
				? $runtime_eligibility
				: new WP_Error( 'mad4b_adapter_runtime_eligibility_unverified',
					'Adapter mutation is not runtime eligible.' );
			// Direct, explicitly write-scoped OAuth content draft requests can
			// enroll a user-owned execution actor. The existing compact ChatGPT
			// read-scope path must instead use the signed prepared dispatcher.
            if ( ! $native_draft && 'mad4b/content-apply-bundle' === $ability_name
                && class_exists( 'MAD4B_SCP_Delegation_Mode' )
				&& class_exists( 'MAD4B_SCP_Identity_Context' ) ) {
				$subject = MAD4B_SCP_Identity_Context::current();
				if ( is_array( $subject )
					&& MAD4B_SCP_Delegation_Mode::DELEGATED
						=== MAD4B_SCP_Delegation_Mode::mode_for_identity( $subject ) ) {
					$cap = MAD4B_SCP_Delegation_Mode::authorize_delegated_ability( $subject, $ability_name, $input );
					if ( is_wp_error( $cap ) || true !== $cap ) return $cap;
					$actor = class_exists( 'MAD4B_SCP_Agent_Registry' )
						? MAD4B_SCP_Agent_Registry::resolve_agent( $subject )
						: new WP_Error( 'mad4b_delegation_registry_unavailable', 'Registry unavailable.' );
					if ( is_wp_error( $actor ) ) {
						$actor = MAD4B_SCP_Delegation_Mode::ensure_content_actor( $subject );
						if ( is_wp_error( $actor ) ) return $actor;
					}
				}
			}
			if ( ! $native_draft && ! MAD4B_SCP_Policy::can_mutate() )
				return new WP_Error( 'mad4b_mutation_disabled', 'MAD4B mutation surfaces require a governed principal or a trusted enrolled native draft operator.' );
			if ( $this->mutation_requires_certification() ) {
				if ( class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' ) && MAD4B_SCP_Provider_Compatibility_Certification::supports_provider( $this->provider_key() ) ) {
					$provider_guard = MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard( $this->provider_key(), $ability_name, (bool) $this->is_available(), $this );
				} else {
					if ( ! class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) return new WP_Error( 'mad4b_provider_contracts_unavailable', 'Provider mutation is denied because the certification authority is unavailable.' );
					$provider_guard = MAD4B_SCP_Provider_Contracts::mutation_guard( $this->certified_provider_key(), (bool) $this->is_available() );
				}
				if ( is_wp_error( $provider_guard ) || true !== $provider_guard ) return $provider_guard;
			}
            // Verified WordPress user inherits native reversible adapter
            // capability after provider certification. The journal verifies
            // actor binding and undoes only the original user's mutation.
            if ( class_exists( 'MAD4B_SCP_Mutation_Principal' )
                && in_array( $ability_name,
                    MAD4B_SCP_Mutation_Principal::allowed_native_abilities(), true )
                && class_exists( 'MAD4B_SCP_Identity_Context' )
                && class_exists( 'MAD4B_SCP_Delegation_Mode' ) ) {
                $who = MAD4B_SCP_Identity_Context::current();
                if ( is_array( $who ) &&
                    MAD4B_SCP_Delegation_Mode::verified_wordpress_user( $who ) ) {
                    $cap = MAD4B_SCP_Delegation_Mode::authorize_delegated_ability(
                        $who, $ability_name, is_array( $input ) ? $input : array() );
                    if ( is_wp_error( $cap ) || true !== $cap ) return $cap;
                    if ( ! MAD4B_SCP_Mutation_Principal::schema_ready() )
                        return new WP_Error( 'mad4b_native_journal_migration_pending',
                            'Typed mutation journal migration is not ready.' );
                    return true;
                }
            }
			// Native content draft work is an already-authorized local operator
			// action, not a remote agent operation. Provider certification and
			// the bundle's own exact-input, journal and rollback guards still run.
			// Never mint or reuse an agent approval ticket here.
			if ( $native_draft ) return true;
			if ( ! class_exists( 'MAD4B_SCP_Authorization' ) ) return new WP_Error( 'mad4b_authorization_unavailable', 'MAD4B central authorization is unavailable.' );
			$authorization = MAD4B_SCP_Authorization::authorize_mutation( $ability_name, 'mad4b-' . sanitize_key( $surface ), $this->certified_provider_key(), $input );
			if ( is_wp_error( $authorization ) ) return $authorization;
			return true;
		};
	}

	/** Optional descriptive resource binding; never used by execution policy. */
	protected function resource_catalog_binding( $method ) { return null; }

	protected function add_ability( $name, $label, $method, $permission, $input_schema = null, $surface = 'read', $readonly = true, $destructive = false, $idempotent = true, $storage_scope = '', array $impact_binding = array(), array $input_roles = array() ) {
		$effective_destructive = $readonly ? (bool) $destructive : true;
		$execute_callback = is_string( $method ) ? array( $this, $method ) : $method;
		$reversible_contract = $readonly ? '' : $this->reversible_contract_for( $name );
		if ( '' !== $reversible_contract ) {
			$execute_callback = function ( $input = array() ) use ( $name, $method ) {
				// Exact enrolled Staging WP-CLI draft uses its own journal and compensation.
				if ( 'mad4b/content-apply-bundle' === $name && 'dynamic-content' === $this->id()
					&& 'apply_bundle' === $method && class_exists( 'MAD4B_SCP_Policy' )
					&& MAD4B_SCP_Policy::can_native_content_draft( $input ) ) return $this->apply_bundle( $input );
				if ( ! class_exists( 'MAD4B_SCP_Reversible_Adapter_Mutations' ) ) return new WP_Error( 'mad4b_reversible_adapter_manager_unavailable', 'Reversible adapter mutation manager is unavailable.' );
				return MAD4B_SCP_Reversible_Adapter_Mutations::execute( $this, $name, $method, is_array( $input ) ? $input : array() );
			};
		}
		if ( ! is_callable( $execute_callback ) ) return;
		$args = array(
			'label' => $label,
			'description' => $label . ' through the governed MAD4B ' . $this->label() . ' adapter.',
			'category' => 'mad4b-' . $this->id(),
			'execute_callback' => $execute_callback,
			'permission_callback' => $this->mutation_permission_callback( $permission, (bool) $readonly, $name, $surface ),
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => $surface ),
				'annotations' => array( 'readonly' => (bool) $readonly, 'destructive' => $effective_destructive, 'idempotent' => (bool) $idempotent ),
			),
		);
		if ( '' !== $reversible_contract ) $args['meta']['mcp']['mad4b_reversible_contract'] = $reversible_contract;
		if ( '' !== $reversible_contract && in_array( $storage_scope, array( 'single_key', 'fixed_key_group' ), true ) )
			$args['meta']['metadata_storage_contract'] = array( 'contract' => 'mad4b.metadata-storage-declaration.v1',
				'api' => 'wordpress_post_meta', 'cardinality' => 'zero_or_one_row_per_key', 'scope' => $storage_scope,
				'rollback_contract' => $reversible_contract );
		if ( isset($args['meta']['metadata_storage_contract']) && $impact_binding )
			$args['meta']['resource_impact_binding'] = array('contract'=>'mad4b.resource-impact-binding.v1',
				'resource_type'=>'wordpress.post','selector_kind'=>'post_meta') + $impact_binding;
		if ( isset($args['meta']['metadata_storage_contract']) && 'single_key' === $storage_scope && $input_roles )
			$args['meta']['metadata_input_roles'] = array('contract'=>'mad4b.metadata-input-roles.v1') + $input_roles;
		if ( ! $readonly && '' !== $reversible_contract && 'taxonomy_membership' === $storage_scope && $impact_binding )
			$args['meta']['resource_impact_binding'] = array('contract'=>'mad4b.resource-impact-binding.v1',
				'resource_type'=>'wordpress.post','selector_kind'=>'taxonomy_membership') + $impact_binding;
		if ( ! $readonly && '' !== $reversible_contract && in_array($storage_scope,array('post_creation','term_creation'),true) && $impact_binding )
			$args['meta']['resource_impact_binding'] = array('contract'=>'mad4b.resource-impact-binding.v1',
				'resource_type'=>$storage_scope==='term_creation'?'wordpress.term':'wordpress.post','selector_kind'=>$storage_scope) + $impact_binding;
		if ( ! $readonly && '' !== $reversible_contract && 'bundle_creation' === $storage_scope && $impact_binding )
			$args['meta']['resource_impact_binding'] = array('contract'=>'mad4b.resource-impact-binding.v1',
				'resource_type'=>'wordpress.post','selector_kind'=>'bundle_creation') + $impact_binding;
		if ( is_array( $input_schema ) ) $args['input_schema'] = $input_schema;
		if ( $readonly && 'read' === $surface ) {
			$binding = $this->resource_catalog_binding( $method );
			if ( is_array( $binding ) ) $args['meta']['resource_catalog_binding'] = $binding;
		}
		wp_register_ability( $name, $args );
	}

	protected function schema( array $properties, array $required = array() ) { $schema = array( 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false ); if ( $required ) $schema['required'] = $required; return $schema; }
	protected function json_value_schema() { return array( 'anyOf' => array( array( 'type' => 'string' ), array( 'type' => 'number' ), array( 'type' => 'integer' ), array( 'type' => 'boolean' ), array( 'type' => 'array' ), array( 'type' => 'object' ), array( 'type' => 'null' ) ) ); }
	protected function unavailable_error() { return new WP_Error( 'mad4b_adapter_unavailable', $this->label() . ' is not active or its expected runtime contract is unavailable.' ); }
	protected function normalize( $value ) { $encoded = wp_json_encode( $value ); if ( false === $encoded ) return null; return json_decode( $encoded, true ); }
	protected function hash_value( $value ) { return hash( 'sha256', wp_json_encode( $value ) ); }
	protected function detect_plugin_version() { return ''; }
}

// The canary subsystem is part of adapter governance, not a provider-specific
// side channel. Load it immediately after the base contract exists so its
// extension hook is registered before the first deterministic registry build.
require_once dirname( __DIR__ ) . '/class-mad4b-scp-provider-canary-execution.php';
require_once __DIR__ . '/class-mad4b-scp-provider-canary-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-acceptance-target-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-full-content-operations-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-translation-bridge-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-native-provider-bridge-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-jetengine-diagnostics-adapter.php';
require_once __DIR__ . '/class-mad4b-scp-mutation-semantics-adapter.php';
MAD4B_SCP_Provider_Canary_Execution::boot_early();
MAD4B_SCP_Provider_Canary_Adapter::boot();
MAD4B_SCP_Full_Content_Operations_Adapter::boot();
MAD4B_SCP_Translation_Bridge_Adapter::boot();
MAD4B_SCP_Native_Provider_Bridge_Adapter::boot();
MAD4B_SCP_JetEngine_Diagnostics_Bootstrap::boot();
MAD4B_SCP_Mutation_Semantics_Adapter::boot();