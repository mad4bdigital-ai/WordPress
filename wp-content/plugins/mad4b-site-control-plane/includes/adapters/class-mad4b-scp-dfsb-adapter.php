<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only MCP adapter for Dynamic Filter SEO Bridge.
 *
 * This adapter intentionally consumes DFSB's non-authorizing service layer rather
 * than proxying browser AJAX endpoints or creating a second write plane. It does
 * not enable the DFSB bridge, mutate profiles, publish SEO state, alter Elementor
 * documents, or grant any authority.
 */
if ( ! class_exists( 'MAD4B_SCP_Object_Cache_Diagnostics' ) ) {
	require_once dirname( __DIR__ ) . '/class-mad4b-scp-object-cache-diagnostics.php';
}

final class MAD4B_SCP_DFSB_Adapter extends MAD4B_SCP_Adapter_Base {
	const CONTRACT = 'mad4b.etg-dfsb-read-adapter.v1';
	const SUPPORTED_VERSION = '0.4.30';
	const RECENT_SUPPORTED_VERSION = '0.4.29';
	const PRIOR_SUPPORTED_VERSION = '0.4.28';
	const PREVIOUS_SUPPORTED_VERSION = '0.4.25';
	const HISTORICAL_SUPPORTED_VERSION = '0.4.24';
	const EARLIEST_SUPPORTED_VERSION = '0.4.19';

	/** Exact reviewed source compatibility; not provider or deployment certification. */
	public static function supports_neutral_version( $version ) {
		return in_array( (string) $version, array( self::SUPPORTED_VERSION, self::RECENT_SUPPORTED_VERSION, self::PRIOR_SUPPORTED_VERSION, self::PREVIOUS_SUPPORTED_VERSION, self::HISTORICAL_SUPPORTED_VERSION, self::EARLIEST_SUPPORTED_VERSION ), true );
	}

    const LEGACY_VERSION = '0.4.0-alpha.13';

    private function service_namespace() {
        // Prefer the reviewed neutral package. Never silently fall back to an
        // obsolete provider when a neutral package is installed but drifting.
        if ( defined('DFSB_VERSION') ) {
            return self::supports_neutral_version( DFSB_VERSION ) ? '\\DynamicFilterSEOBridge\\' : '';
        }
        return defined('ETG_DFSB_VERSION') && self::LEGACY_VERSION === (string) ETG_DFSB_VERSION
            ? '\\ETG\\DynamicFilterSEOBridge\\' : '';
    }

    private function service_class($suffix) {
        $namespace=$this->service_namespace();
        return $namespace === '' ? '' : $namespace.$suffix;
    }

	public function id() { return 'etg-dfsb'; }
	public function label() { return 'Dynamic Filter SEO Bridge'; }

    public function is_available() {
        $namespace=$this->service_namespace();
        if ($namespace === '') return false;
        foreach (array('Bootstrap','Config\\Configuration','Config\\ProfileRegistry',
            'Diagnostics\\RuntimeInventory','Diagnostics\\BuildIdentity',
            'Diagnostics\\InventoryProfilePlanner','Presentation\\InventoryContentCatalog') as $service) {
            if (!class_exists($namespace.$service)) return false;
        }
        return true;
    }

    public function ability_names() {
        $read = array();
        foreach ( array_keys( $this->read_definitions() ) as $suffix ) {
            $read[] = 'dfsb/' . $suffix;
            $read[] = 'etg-dfsb/' . $suffix;
        }
        $read = array_merge( $read, $this->native_evidence_read_abilities() );
        return array('read'=>array_values(array_unique($read)), 'content'=>array(), 'admin'=>array());
    }

	/**
	 * DFSB owns the canonical EvidenceProvider abilities. MAD4B only declares
	 * projection ownership after proving the native abilities are present and
	 * remain bounded read-only callables. Older/drifted DFSB packages therefore do
	 * not create dead MCP tools, and no duplicate ability implementation is added.
	 */
	private function native_evidence_read_abilities() {
		$candidates = array( 'etg-dfsb/evidence-provider', 'etg-dfsb/evidence-query' );
		if ( ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) ) return array();
		$available = array();
		foreach ( $candidates as $ability_name ) {
			// WP_Error, unexpected Ability implementations or a throwing
			// metadata provider are not positive evidence of a safe native read.
			try {
				if ( true !== wp_has_ability( $ability_name ) ) continue;
				$ability = wp_get_ability( $ability_name );
				if ( ! is_object( $ability ) || is_wp_error( $ability )
					|| ! method_exists( $ability, 'get_meta' )
					|| ! method_exists( $ability, 'execute' ) ) continue;
				$meta = $ability->get_meta();
			} catch ( \Throwable $error ) {
				continue;
			}
			if ( ! is_array( $meta ) ) continue;
			$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
			if ( ! array_key_exists( 'readonly', $annotations ) || true !== $annotations['readonly'] ) continue;
			if ( ! array_key_exists( 'destructive', $annotations ) || false !== $annotations['destructive'] ) continue;
			$available[] = $ability_name;
		}
		return $available;
	}

	protected function detect_plugin_version() {
		return defined('DFSB_VERSION') ? (string) DFSB_VERSION : (defined('ETG_DFSB_VERSION') ? (string) ETG_DFSB_VERSION : '');
	}

	protected function mutation_requires_certification() { return false; }

	protected function provider_certification( $available ) {
		return array(
			'provider' => 'etg-dfsb',
			'label' => 'Dynamic Filter SEO Bridge',
			'status' => $available ? 'read_only_compatible' : 'unavailable_or_version_drift',
			'certified_version' => $available ? $this->detect_plugin_version() : '',
			'installed_version' => $this->detect_plugin_version(),
			'contract_mode' => 'read_only_non_authorizing_service_adapter',
			'runtime_contract_ok' => (bool) $available,
			'mutation_certified' => false,
		);
	}

	public function status() {
		$status = parent::status();
		$status['contract'] = self::CONTRACT;
		$status['supported_bridge_version'] = $this->service_namespace() === '\\ETG\\DynamicFilterSEOBridge\\' ? self::LEGACY_VERSION : self::SUPPORTED_VERSION;
		$status['supported_etg_version'] = self::LEGACY_VERSION;
		$status['supported_neutral_versions'] = array( self::SUPPORTED_VERSION, self::RECENT_SUPPORTED_VERSION, self::PRIOR_SUPPORTED_VERSION, self::PREVIOUS_SUPPORTED_VERSION, self::HISTORICAL_SUPPORTED_VERSION, self::EARLIEST_SUPPORTED_VERSION );
		$status['version_compatible'] = $this->is_available();
		$status['authority_mode'] = 'read_only_non_authorizing';
		$status['mounted_surface'] = 'mad4b-read';
		$status['mutation_exposed'] = false;
		$status['profile_mutation_exposed'] = false;
		$status['seo_publication_mutation_exposed'] = false;
		$status['ajax_proxy_exposed'] = false;
		$status['elementor_document_mutation_delegated_to'] = 'elementor-adapter';
		$status['native_evidence_projection'] = $this->native_evidence_read_abilities();
		if ( $this->is_available() ) {
			try {
				$dfsb_static_class = $this->service_class('Bootstrap');
            $status['etg_readiness'] = $dfsb_static_class::instance()->readiness();
			} catch ( Throwable $error ) {
				$status['etg_readiness'] = array( 'available' => false, 'error' => 'readiness_unavailable' );
			}
		}
		return $status;
	}

    /** A single descriptor per existing read operation; aliases cannot drift in schema. */
    private function read_definitions() {
        return array(
            'status'=>array('Get DFSB MCP Integration Status','Dynamic Filter SEO Bridge Status','status',null),
            'build-identity'=>array('Read DFSB Exact Build Identity','Read Dynamic Filter SEO Bridge Exact Build Identity','build_identity',null),
            'configuration'=>array('Read DFSB Configuration','Read Dynamic Filter SEO Bridge Configuration','configuration',null),
            'runtime-inventory'=>array('Read DFSB Runtime Inventory','Read Dynamic Filter SEO Bridge Runtime Inventory','runtime_inventory',null),
            'profiles'=>array('Read DFSB Surface Profiles','Read Dynamic Filter SEO Bridge Profiles','profiles',null),
            'profile-blueprint'=>array('Build DFSB Non-Authorizing Profile Blueprint','Build Non-Authorizing Dynamic Filter SEO Bridge Profile Blueprint','profile_blueprint',
                $this->schema(array(
                    'post_type'=>array('type'=>'string','minLength'=>1,'maxLength'=>64),
                    'taxonomies'=>array('type'=>'array','maxItems'=>20,'items'=>array('type'=>'string','minLength'=>1,'maxLength'=>64)),
                    'profile_id'=>array('type'=>'string','maxLength'=>64),
                ),array('post_type','taxonomies'))),
            'profile-plan'=>array('Plan DFSB Profiles from Runtime Inventory','Plan Dynamic Filter SEO Bridge Profiles','profile_plan',null),
            'profile-diff'=>array('Compare DFSB Profile Against Verified Runtime Plan','Compare Dynamic Filter SEO Bridge Profile Plans','profile_diff',
                $this->schema(array('profile_id'=>array('type'=>'string','minLength'=>1,'maxLength'=>64)),array('profile_id'))),
            'slot-plan'=>array('Preview DFSB Dynamic Content Slot Without Saving','Preview Dynamic Filter SEO Bridge Content Slot Without Saving','slot_plan',
                $this->schema(array('slot'=>array('type'=>'object','maxProperties'=>24,'additionalProperties'=>true)),array('slot'))),
            'object-cache-status'=>array('Read DFSB Object Cache Preconditions (Memcached/LSMCD)','Read Dynamic Filter SEO Bridge Object Cache Preconditions','object_cache_status',$this->schema(array())),
            'content-catalog'=>array('Read DFSB Dynamic Content Catalog','Read Dynamic Filter SEO Bridge Content Catalog','content_catalog',null),
        );
    }

    public function register_abilities() {
        $read = array('MAD4B_SCP_Policy','can_read');
        $definitions = $this->read_definitions();
        // Preserve the historical registration order across namespaces.
        foreach (array('etg-dfsb/'=>0,'dfsb/'=>1) as $prefix=>$labelIndex) {
            foreach ($definitions as $suffix=>$definition) {
                $this->add_ability($prefix.$suffix,$definition[$labelIndex],$definition[2],$read,$definition[3]);
            }
        }
    }

    public function build_identity() {
        $guard = $this->guard_runtime();
        if ( is_wp_error( $guard ) ) return $guard;
        try {
  $dfsb_static_class = $this->service_class('Diagnostics\BuildIdentity');
            $identity = $dfsb_static_class::collect();
  if ( ! is_array( $identity ) ) return $this->runtime_error( 'build_identity_unavailable' );
  $identity['adapter_contract'] = self::CONTRACT;
  $identity['authorizing'] = false;
  $identity['read_only'] = true;
  $identity['mutation_exposed'] = false;
  return $identity;
        } catch ( Throwable $error ) {
  return $this->runtime_error( 'build_identity_unavailable' );
        }
    }

	public function configuration() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		try {
			$dfsb_service_class_1 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_1();
			return array(
				'contract' => self::CONTRACT,
				'authorizing' => false,
				'read_only' => true,
				'mutation_exposed' => false,
				'enabled' => $config->enabled(),
				'revision' => $config->revision(),
				'validation_errors' => $config->validationErrors(),
				'configuration' => $config->all(),
			);
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'configuration_unavailable' );
		}
	}

	public function runtime_inventory() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		try {
			$dfsb_service_class_2 = $this->service_class('Diagnostics\RuntimeInventory');
            $inventory = new $dfsb_service_class_2();
			return $inventory->collect();
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'runtime_inventory_unavailable' );
		}
	}

	public function profiles() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		try {
			$dfsb_service_class_3 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_3();
			$dfsb_service_class_4 = $this->service_class('Config\ProfileRegistry');
            $registry = new $dfsb_service_class_4( $config );
			$profiles = $registry->all();
			return array(
				'contract' => self::CONTRACT,
				'authorizing' => false,
				'read_only' => true,
				'profile_mutation' => false,
				'profile_count' => count( $profiles ),
				'validation_errors' => $registry->validationErrors(),
				'profiles' => $profiles,
				'discovery' => $registry->discovery(),
			);
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'profiles_unavailable' );
		}
	}

	public function profile_blueprint( $input ) {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		$input = is_array( $input ) ? $input : array();
		$post_type = isset( $input['post_type'] ) ? sanitize_key( (string) $input['post_type'] ) : '';
		$profile_id = isset( $input['profile_id'] ) ? sanitize_key( (string) $input['profile_id'] ) : '';
		$taxonomies = array();
		foreach ( array_slice( isset( $input['taxonomies'] ) && is_array( $input['taxonomies'] ) ? $input['taxonomies'] : array(), 0, 20 ) as $taxonomy ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			if ( '' !== $taxonomy ) $taxonomies[] = $taxonomy;
		}
		$taxonomies = array_values( array_unique( $taxonomies ) );
		if ( '' === $post_type ) return new WP_Error( 'mad4b_etg_dfsb_post_type_required', 'A bounded post_type is required.' );
		try {
			$dfsb_service_class_5 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_5();
			$dfsb_service_class_6 = $this->service_class('Config\ProfileRegistry');
            $registry = new $dfsb_service_class_6( $config );
			return $registry->blueprint( $post_type, $taxonomies, $profile_id );
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'profile_blueprint_unavailable' );
		}
	}

	public function profile_plan() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		try {
			$dfsb_service_class_7 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_7();
			$dfsb_service_class_8 = $this->service_class('Config\ProfileRegistry');
            $registry = new $dfsb_service_class_8( $config );
			$dfsb_service_class_9 = $this->service_class('Diagnostics\RuntimeInventory');
            $inventory = new $dfsb_service_class_9();
			$dfsb_service_class_10 = $this->service_class('Diagnostics\InventoryProfilePlanner');
            $planner = new $dfsb_service_class_10();
			return $planner->plan( $inventory->collect(), $registry->all() );
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'profile_plan_unavailable' );
		}
	}

	/**
	 * Governed read planning only. An inventory proposal is not a write grant
	 * or a signal that publication or indexing is safe.
	 */
	public function profile_diff( $input = array() ) {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		$input = is_array( $input ) ? $input : array();
		$id = isset( $input['profile_id'] ) ? sanitize_key( (string) $input['profile_id'] ) : '';
		if ( '' === $id ) return new WP_Error( 'mad4b_etg_profile_id_required', 'A Profile ID is required.' );
		try {
			$dfsb_service_class_11 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_11();
			$dfsb_service_class_12 = $this->service_class('Config\ProfileRegistry');
            $profiles = new $dfsb_service_class_12( $config );
			$dfsb_service_class_13 = $this->service_class('Diagnostics\RuntimeInventory');
            $inventory = new $dfsb_service_class_13();
			$snapshot = $inventory->collect();
			$dfsb_service_class_14 = $this->service_class('Diagnostics\InventoryProfilePlanner');
            $planner = new $dfsb_service_class_14();
			$plan = $planner->plan( $snapshot, $profiles->all() );
			$proposal = isset( $plan['proposals'][ $id ] ) && is_array( $plan['proposals'][ $id ] ) ? $plan['proposals'][ $id ] : array();
			if ( ! $proposal ) return new WP_Error( 'mad4b_etg_profile_not_found', 'No verified proposal exists for this Profile.' );
			$changes = is_array( $proposal['changes'] ?? null ) ? array_values( $proposal['changes'] ) : array();
			if ( count( $changes ) > 50 ) return new WP_Error( 'mad4b_etg_diff_too_large', 'Profile diff exceeds the bounded read contract.' );
			return array(
				'contract' => 'mad4b.etg-dfsb.profile-diff.v1',
				'profile_id' => $id, 'revision' => $config->revision(),
				'snapshot_fingerprint' => (string) ( $snapshot['snapshot_fingerprint'] ?? '' ),
				'state' => $changes ? 'review_required' : 'aligned',
				'structural_plan_eligible' => ( $proposal['safe_to_apply'] ?? null ) === true,
				'blocking_reasons' => array_values( (array) ( $proposal['blocking_reasons'] ?? array() ) ),
				'changes' => $changes, 'authorizing' => false,
				'read_only' => true, 'apply_authorized' => false,
				'mutation_performed' => false,
			);
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'profile_diff_unavailable' );
		}
	}

	/** Dry-run Content Slot normalization and compare hashes, never write options. */
	public function slot_plan( $input = array() ) {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		$input = is_array( $input ) ? $input : array();
		$raw = isset( $input['slot'] ) && is_array( $input['slot'] ) ? $input['slot'] : array();
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $raw ) : json_encode( $raw );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 32768 ) {
			return new WP_Error( 'mad4b_etg_slot_plan_too_large', 'Slot planning payload exceeds bounded limits.' );
		}
		try {
			if ( ! class_exists( $this->service_class('Presentation\ContentSlotRegistry') ) ) return $this->runtime_error( 'slot_registry_unavailable' );
			$dfsb_service_class_15 = $this->service_class('Presentation\ContentSlotRegistry');
            $slots = new $dfsb_service_class_15();
			$proposed = $slots->normalize( $raw );
			$id = (string) ( $proposed['id'] ?? '' );
			if ( '' === $id || 0 === strpos( $id, 'etg_background_' ) ) {
				return new WP_Error( 'mad4b_etg_slot_id_invalid', 'A non-reserved Slot ID is required.' );
			}
			$current = $slots->get( $id );
			unset( $current['origin'], $current['internal'] );
			$keys = array_values( array_unique( array_merge( array_keys( $current ), array_keys( $proposed ) ) ) );
			$changed = array();
			foreach ( $keys as $key ) {
				if ( ( $current[ $key ] ?? null ) !== ( $proposed[ $key ] ?? null ) ) $changed[] = $key;
			}
			return array(
				'contract' => 'mad4b.etg-dfsb.slot-plan.v1',
				'slot_id' => $id, 'revision' => $slots->revision(),
				'state' => ! $current ? 'create_candidate' : ( $changed ? 'update_candidate' : 'aligned' ),
				'changed_fields' => array_slice( $changed, 0, 24 ),
				'current_sha256' => hash( 'sha256', function_exists( 'wp_json_encode' ) ? wp_json_encode( $current ) : json_encode( $current ) ),
				'proposed_sha256' => hash( 'sha256', function_exists( 'wp_json_encode' ) ? wp_json_encode( $proposed ) : json_encode( $proposed ) ),
				'authorizing' => false, 'read_only' => true,
				'apply_authorized' => false, 'seo_publication_authorized' => false,
				'mutation_performed' => false,
			);
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'slot_plan_unavailable' );
		}
	}

	/** Passive diagnostics only; the staging key probe is never exposed through MCP. */
	public function object_cache_status() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		return MAD4B_SCP_Object_Cache_Diagnostics::status();
	}

	public function content_catalog() {
		$guard = $this->guard_runtime();
		if ( is_wp_error( $guard ) ) return $guard;
		try {
			$dfsb_service_class_16 = $this->service_class('Config\Configuration');
            $config = new $dfsb_service_class_16();
			$dfsb_service_class_17 = $this->service_class('Config\ProfileRegistry');
            $registry = new $dfsb_service_class_17( $config );
			$dfsb_service_class_18 = $this->service_class('Diagnostics\RuntimeInventory');
            $inventory = new $dfsb_service_class_18();
			$dfsb_service_class_19 = $this->service_class('Presentation\InventoryContentCatalog');
            $catalog = new $dfsb_service_class_19();
			return $catalog->build( $inventory->collect(), $registry->all() );
		} catch ( Throwable $error ) {
			return $this->runtime_error( 'content_catalog_unavailable' );
		}
	}

    private function guard_runtime() {
        if ($this->service_namespace() === '') {
            return new WP_Error('mad4b_etg_dfsb_version_drift',
                'No exact supported DFSB read-only provider runtime is active.');
        }
        if (!$this->is_available()) return $this->unavailable_error();
        return true;
    }

	private function runtime_error( $code ) {
		return new WP_Error( 'mad4b_etg_dfsb_' . sanitize_key( (string) $code ), 'DFSB read service is unavailable for this request.' );
	}
}

add_action( 'mad4b_scp_register_adapters', static function ( $registry ) {
	if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) {
		$registry->register( new MAD4B_SCP_DFSB_Adapter() );
	}
} );

// Compatibility alias for existing MAD4B Control Plane registrations.
if (!class_exists('MAD4B_SCP_ETG_DFSB_Adapter',false)) { class_alias(MAD4B_SCP_DFSB_Adapter::class, 'MAD4B_SCP_ETG_DFSB_Adapter'); }
