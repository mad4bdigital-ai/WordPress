<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_SCP_Provider_Behavioral_Evidence' ) ) {
	require_once __DIR__ . '/class-mad4b-scp-provider-behavioral-evidence.php';
}

/**
 * Capability-first provider compatibility and certification truth.
 *
 * Artifact identity, structural compatibility, behavioral evidence and runtime
 * activation are intentionally separate authorities. A version/hash match may
 * prove the repository baseline, but it never self-activates high-risk writes.
 */
final class MAD4B_SCP_Provider_Compatibility_Certification {
	const CONTRACT = 'mad4b.provider-compatibility-certification.v1';
	const CATALOG_CONTRACT = 'mad4b.provider-capability-contracts.v1';
	const LEVEL_UNKNOWN = 'UNKNOWN';
	const LEVEL_DISCOVERED = 'DISCOVERED';
	const LEVEL_READ = 'READ_COMPATIBLE';
	const LEVEL_BOUNDED_WRITE = 'BOUNDED_WRITE_COMPATIBLE';
	const LEVEL_REVERSIBLE_WRITE = 'REVERSIBLE_WRITE_CERTIFIED';
	const LEVEL_FULL = 'FULLY_CERTIFIED';
	const LEVEL_QUARANTINED = 'QUARANTINED';
	const ACTIVATION_SHADOW = 'shadow';
	const ACTIVATION_CANARY = 'canary';
	const ACTIVATION_ACTIVE = 'active';

	private static $catalog = null;
	private static $assessment_cache = array();

	public static function boot_early() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 38 );
		add_action( 'mad4b_scp_register_adapters', array( __CLASS__, 'register_adapter' ), 22 );
	}

	public static function register_adapter( $registry ) {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || ! class_exists( 'MAD4B_SCP_Adapter_Base' ) ) return;
		$registry->register( new class extends MAD4B_SCP_Adapter_Base {
			public function id() { return 'provider-compatibility'; }
			public function label() { return 'Provider Compatibility'; }
			public function is_available() { return true; }
			public function ability_names() {
				return array( 'read' => array(
					'mad4b/provider-compatibility-inventory',
					'mad4b/provider-capability-certification',
					'mad4b/provider-behavioral-evidence-status',
					'mad4b/provider-recertification-plan',
					'mad4b/provider-mcp-mount-plan',
				), 'content' => array(), 'admin' => array() );
			}
			public function register_abilities() { MAD4B_SCP_Provider_Compatibility_Certification::register_abilities(); }
			protected function mutation_requires_certification() { return false; }
			protected function provider_certification( $available ) { return null; }
		} );
	}

	public static function clear_request_cache() { self::$assessment_cache = array(); }

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		self::register_read_ability( 'mad4b/provider-compatibility-inventory', 'Provider Compatibility Inventory', array( __CLASS__, 'inventory' ) );
		self::register_read_ability( 'mad4b/provider-capability-certification', 'Provider Capability Certification', array( __CLASS__, 'capability_certification' ), self::selector_schema( false ) );
		self::register_read_ability( 'mad4b/provider-behavioral-evidence-status', 'Provider Behavioral Evidence Status', array( __CLASS__, 'behavioral_evidence_status' ), self::selector_schema( true ) );
		self::register_read_ability( 'mad4b/provider-recertification-plan', 'Provider Recertification Plan', array( __CLASS__, 'recertification_plan' ), self::selector_schema( true, true ) );
		self::register_read_ability( 'mad4b/provider-mcp-mount-plan', 'Provider MCP Mount Plan', array( __CLASS__, 'mcp_mount_plan' ) );
	}

	private static function register_read_ability( $name, $label, $callback, $input_schema = null ) {
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) return;
		$args = array(
			'label' => $label,
			'description' => $label . ' from capability-first, fail-closed provider compatibility evidence. This ability never creates mutation or activation authority.',
			'category' => 'mad4b-read',
			'execute_callback' => $callback,
			'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			),
		);
		if ( is_array( $input_schema ) ) $args['input_schema'] = $input_schema;
		wp_register_ability( $name, $args );
	}

	private static function selector_schema( $provider_required, $review_binding = false ) {
		$schema = array(
			'type' => 'object',
			'properties' => array(
				'provider_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '^[a-z0-9_-]+$' ),
				'capability_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'pattern' => '^[a-z0-9._-]+$' ),
				'ability' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 160, 'pattern' => '^[A-Za-z0-9._/-]+$' ),
			),
			'additionalProperties' => false,
		);
		if ( $provider_required ) $schema['required'] = array( 'provider_id' );
        if ($review_binding) $schema['properties']['expected_descriptor_sha256']=array('type'=>'string','pattern'=>'^[a-f0-9]{64}$');
        if ($review_binding) {
            $sha=array('type'=>'string','pattern'=>'^[a-f0-9]{64}$');
            $properties=array('provider_id'=>$schema['properties']['provider_id'],
                'baseline_archive_sha256'=>$sha,'candidate_archive_sha256'=>$sha,
                'candidate_main_sha256'=>$sha,'capability_catalog_sha256'=>$sha,
                'candidate_version'=>array('type'=>'string','minLength'=>1,'maxLength'=>96),
                'capabilities'=>array('type'=>'array','maxItems'=>100,'items'=>array(
                    'type'=>'object','additionalProperties'=>false,'required'=>array('capability_id','state'),
                    'properties'=>array('capability_id'=>$schema['properties']['capability_id'],
                        'state'=>array('type'=>'string','enum'=>array('direct_probe_candidate_changed','direct_probe_candidates_unchanged','probe_coverage_incomplete'))))));
            $required=array_keys($properties);
            $properties['candidate_content_sha256']=$sha;
            $properties['candidate_file_count']=array('type'=>'integer','minimum'=>1,'maximum'=>20000);
            $schema['properties']['semantic_review_hint']=array('type'=>'object','additionalProperties'=>false,
                'properties'=>$properties,'required'=>$required);
        }
		return $schema;
	}

	public static function supports_provider( $provider ) {
		$provider = sanitize_key( (string) $provider );
		$catalog = self::catalog();
		return '' !== $provider && isset( $catalog['providers'][ $provider ] ) && is_array( $catalog['providers'][ $provider ] );
	}

	public static function certification_generation_sha256( $provider ) {
		$provider = sanitize_key( (string) $provider );
		if ( '' === $provider || ! self::supports_provider( $provider ) ) return '';
		$adapter = self::adapter_for_provider( $provider );
		$assessment = self::assess_provider( $provider, $adapter );
		if ( empty( $assessment ) || ! is_array( $assessment ) ) return '';
		$capabilities = array();
		foreach ( isset( $assessment['capabilities'] ) && is_array( $assessment['capabilities'] ) ? $assessment['capabilities'] : array() as $capability_id => $row ) {
			if ( ! is_array( $row ) ) continue;
			$behavioral = isset( $row['behavioral_evidence'] ) && is_array( $row['behavioral_evidence'] ) ? $row['behavioral_evidence'] : array();
			$capabilities[ (string) $capability_id ] = array(
				'capability_contract_digest' => isset( $row['capability_contract_digest'] ) ? (string) $row['capability_contract_digest'] : '',
				'structural_compatible' => ! empty( $row['structural_compatible'] ),
				'certification_level' => isset( $row['certification_level'] ) ? (string) $row['certification_level'] : '',
				'certification_source' => isset( $row['certification_source'] ) ? (string) $row['certification_source'] : '',
				'activation_stage' => isset( $row['activation_stage'] ) ? (string) $row['activation_stage'] : '',
				'read_eligible' => ! empty( $row['read_eligible'] ),
				'write_eligible' => ! empty( $row['write_eligible'] ),
				'behavioral_state' => isset( $behavioral['state'] ) ? (string) $behavioral['state'] : '',
				'behavioral_verified' => ! empty( $behavioral['behavioral_verified'] ),
				'rollback_verified' => ! empty( $behavioral['rollback_verified'] ),
				'receipt_sha256' => isset( $behavioral['receipt_sha256'] ) ? (string) $behavioral['receipt_sha256'] : '',
			);
		}
		ksort( $capabilities, SORT_STRING );
		$artifact = isset( $assessment['artifact'] ) && is_array( $assessment['artifact'] ) ? $assessment['artifact'] : array();
		return self::stable_digest( array(
			'contract' => 'mad4b.provider-certification-generation.v1',
			'provider_id' => $provider,
			'adapter_id' => isset( $assessment['adapter_id'] ) ? (string) $assessment['adapter_id'] : '',
			'available' => ! empty( $assessment['available'] ),
			'compatibility_state' => isset( $assessment['compatibility_state'] ) ? (string) $assessment['compatibility_state'] : '',
			'exact_runtime_certified' => ! empty( $assessment['exact_runtime_certified'] ),
			'runtime_artifact_fingerprint' => isset( $artifact['runtime_artifact_fingerprint'] ) ? (string) $artifact['runtime_artifact_fingerprint'] : '',
			'structural_fingerprint' => isset( $assessment['structural_fingerprint'] ) ? (string) $assessment['structural_fingerprint'] : '',
			'capabilities' => $capabilities,
		) );
	}

    /** Environment binding for evidence correlation only; never an activation decision. */
    public static function observation_scope( array $resolution, array $profile ) {
        $environment = $resolution['effective_environment'] ?? '';
        $uuid = $profile['site_uuid'] ?? '';
        $digest = $profile['profile_digest'] ?? '';
        $origin = $profile['canonical_origin'] ?? '';
        $bound = in_array( $environment, array( 'local', 'development', 'staging', 'production' ), true )
            && ( $profile['configured_environment'] ?? '' ) === $environment
            && true === ( $profile['origin_match'] ?? false )
            && true === ( $profile['environment_match'] ?? false )
            && true === ( $resolution['profile_environment_authoritative'] ?? false )
            && is_string( $uuid ) && preg_match( '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid )
            && is_string( $digest ) && preg_match( '/^[a-f0-9]{64}$/D', $digest )
            && is_string( $origin ) && '' !== $origin;
        return array(
            'contract' => 'mad4b.provider-observation-scope.v1',
            'state' => $bound ? 'EXACT_PROFILE_OBSERVED' : 'IDENTITY_UNRESOLVED',
            'environment' => $bound ? $environment : null,
            'site_uuid' => $bound ? $uuid : null,
            'canonical_origin' => $bound ? $origin : null,
            'profile_digest' => $bound ? $digest : null,
            'read_only' => true, 'authorizing' => false,
            'central_identity_verified' => false, 'mutation_performed' => false,
        );
    }

	public static function inventory() {
		$items = array();
		$registry = self::adapter_registry();
		$catalog = self::catalog();
		foreach ( (array) ( $catalog['providers'] ?? array() ) as $provider => $declaration ) {
			$adapter_id = isset( $declaration['adapter_id'] ) ? sanitize_key( (string) $declaration['adapter_id'] ) : sanitize_key( (string) $provider );
			$adapter = $registry && method_exists( $registry, 'get' ) ? $registry->get( $adapter_id ) : null;
			$items[ $provider ] = self::assess_provider( $provider, $adapter );
		}
		ksort( $items, SORT_STRING );
		$candidate_graph = self::runtime_candidate_graph( $registry, $catalog );
		return array(
			'contract' => self::CONTRACT,
			'catalog_contract' => isset( $catalog['contract'] ) ? (string) $catalog['contract'] : '',
			'catalog_digest' => self::stable_digest( $catalog ),
            'observation_scope' => self::observation_scope(
                is_callable( array( 'MAD4B_SCP_Environment', 'resolution' ) ) ? MAD4B_SCP_Environment::resolution() : array(),
                is_callable( array( 'MAD4B_SCP_Site_Profile', 'status' ) ) ? MAD4B_SCP_Site_Profile::status() : array()
            ),
			'policy_overlay_role' => 'reviewed_semantic_risk_reversibility_and_certification_policy',
			'runtime_candidate_graph' => $candidate_graph,
			'unclassified_runtime_candidate_count' => isset( $candidate_graph['unclassified_count'] ) ? (int) $candidate_graph['unclassified_count'] : 0,
			'authorizing' => false,
			'read_only' => true,
			'providers' => $items,
			'provider_count' => count( $items ),
			'principle' => 'runtime_adapter_discovery_to_reviewed_policy_overlay_to_trusted_behavioral_evidence_to_governed_mount',
		);
	}

	public static function runtime_candidate_graph( $registry = null, $catalog = null ) {
		if ( ! is_object( $registry ) ) $registry = self::adapter_registry();
		if ( ! is_array( $catalog ) ) $catalog = self::catalog();
		$policy_index = array();
		foreach ( (array) ( isset( $catalog['providers'] ) ? $catalog['providers'] : array() ) as $provider_id => $declaration ) {
			if ( ! is_array( $declaration ) ) continue;
			$adapter_id = isset( $declaration['adapter_id'] ) ? sanitize_key( (string) $declaration['adapter_id'] ) : sanitize_key( (string) $provider_id );
			foreach ( (array) ( isset( $declaration['capabilities'] ) ? $declaration['capabilities'] : array() ) as $capability_id => $capability ) {
				if ( ! is_array( $capability ) ) continue;
				foreach ( (array) ( isset( $capability['abilities'] ) ? $capability['abilities'] : array() ) as $ability ) {
					$ability = (string) $ability;
					if ( '' === $ability ) continue;
					$policy_row = array(
						'provider_id' => sanitize_key( (string) $provider_id ),
						'capability_id' => (string) $capability_id,
						'risk' => isset( $capability['risk'] ) ? sanitize_key( (string) $capability['risk'] ) : 'read',
						'reversible' => ! empty( $capability['reversible'] ),
						'rollback_contract' => isset( $capability['rollback_contract'] ) ? (string) $capability['rollback_contract'] : '',
					);
					foreach ( array_values( array_unique( array( $adapter_id, sanitize_key( (string) $provider_id ) ) ) ) as $identity_key ) {
						$key = $identity_key . "\0" . $ability;
						if ( ! isset( $policy_index[ $key ] ) ) $policy_index[ $key ] = array();
						$policy_index[ $key ][] = $policy_row;
					}
				}
			}
		}
		$candidates = array();
		$unclassified = 0;
		$adapters = is_object( $registry ) && method_exists( $registry, 'all' ) ? (array) $registry->all() : array();
		ksort( $adapters, SORT_STRING );
		foreach ( $adapters as $adapter_id => $adapter ) {
			$adapter_id = sanitize_key( (string) $adapter_id );
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'ability_names' ) ) continue;
			$provider_key = method_exists( $adapter, 'provider_key' ) ? sanitize_key( (string) $adapter->provider_key() ) : $adapter_id;
			if ( '' === $provider_key ) $provider_key = $adapter_id;
			$ability_surfaces = array();
			foreach ( (array) $adapter->ability_names() as $surface => $abilities ) {
				$surface = sanitize_key( (string) $surface );
				foreach ( is_array( $abilities ) ? $abilities : array() as $ability ) {
					$ability = (string) $ability;
					if ( '' === $ability ) continue;
					if ( ! isset( $ability_surfaces[ $ability ] ) ) $ability_surfaces[ $ability ] = array();
					$ability_surfaces[ $ability ][] = $surface;
				}
			}
			ksort( $ability_surfaces, SORT_STRING );
			foreach ( $ability_surfaces as $ability => $surfaces ) {
				$surfaces = array_values( array_unique( array_filter( $surfaces ) ) );
				sort( $surfaces, SORT_STRING );
				$matches = array();
				foreach ( array_values( array_unique( array( $adapter_id, $provider_key ) ) ) as $identity_key ) {
					foreach ( isset( $policy_index[ $identity_key . "\0" . $ability ] ) ? $policy_index[ $identity_key . "\0" . $ability ] : array() as $policy_match ) {
						$match_key = ( isset( $policy_match['provider_id'] ) ? $policy_match['provider_id'] : '' ) . "\0" . ( isset( $policy_match['capability_id'] ) ? $policy_match['capability_id'] : '' );
						$matches[ $match_key ] = $policy_match;
					}
				}
				$matches = array_values( $matches );
				if ( empty( $matches ) ) ++$unclassified;
				$candidates[] = array(
					'adapter_id' => $adapter_id,
					'provider_key' => $provider_key,
					'ability' => $ability,
					'surfaces' => $surfaces,
					'policy_state' => $matches ? 'REVIEWED_POLICY_OVERLAY' : 'UNCLASSIFIED_FAIL_CLOSED',
					'policy_matches' => $matches,
					'policy_match_count' => count( $matches ),
					'auto_activation_allowed' => false,
					'authorizing' => false,
				);
			}
		}
		return array(
			'contract' => 'mad4b.provider-runtime-candidate-graph.v1',
			'discovery_source' => 'registered_runtime_adapter_ability_maps',
			'policy_source' => self::CATALOG_CONTRACT,
			'candidate_count' => count( $candidates ),
			'unclassified_count' => $unclassified,
			'candidates' => $candidates,
			'unknown_candidates_fail_closed' => true,
			'policy_overlay_creates_authority' => false,
			'authorizing' => false,
		);
	}

	public static function capability_certification( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$provider = isset( $input['provider_id'] ) ? sanitize_key( (string) $input['provider_id'] ) : '';
		if ( '' === $provider ) return self::blocked_selector( 'provider_id_required' );
		if ( ! self::supports_provider( $provider ) ) return self::blocked_selector( 'provider_not_cataloged', $provider );
		$assessment = self::assess_provider( $provider, self::adapter_for_provider( $provider ) );
		$capability_id = isset( $input['capability_id'] ) ? sanitize_key( str_replace( '.', '_', (string) $input['capability_id'] ) ) : '';
		$ability = isset( $input['ability'] ) ? (string) $input['ability'] : '';
		$matches = array();
		foreach ( (array) ( $assessment['capabilities'] ?? array() ) as $id => $status ) {
			$id_compare = sanitize_key( str_replace( '.', '_', (string) $id ) );
			if ( '' !== $capability_id && $capability_id !== $id_compare ) continue;
			if ( '' !== $ability && ! in_array( $ability, (array) ( $status['abilities'] ?? array() ), true ) ) continue;
			$matches[ $id ] = $status;
		}
		return array(
			'contract' => 'mad4b.provider-capability-certification-result.v1',
			'provider_id' => $provider,
			'compatibility_state' => isset( $assessment['compatibility_state'] ) ? $assessment['compatibility_state'] : 'unknown',
			'artifact' => isset( $assessment['artifact'] ) ? $assessment['artifact'] : array(),
			'capabilities' => $matches,
			'match_count' => count( $matches ),
			'authorizing' => false,
			'read_only' => true,
		);
	}

	public static function behavioral_evidence_status( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$provider = isset( $input['provider_id'] ) ? sanitize_key( (string) $input['provider_id'] ) : '';
		if ( '' === $provider ) return self::blocked_selector( 'provider_id_required' );
		if ( ! self::supports_provider( $provider ) ) return self::blocked_selector( 'provider_not_cataloged', $provider );
		$assessment = self::assess_provider( $provider, self::adapter_for_provider( $provider ) );
		$capability_selector = isset( $input['capability_id'] ) ? sanitize_key( str_replace( '.', '_', (string) $input['capability_id'] ) ) : '';
		$ability = isset( $input['ability'] ) ? (string) $input['ability'] : '';
		$items = array();
		foreach ( (array) ( $assessment['capabilities'] ?? array() ) as $id => $capability ) {
			if ( '' !== $capability_selector && $capability_selector !== sanitize_key( str_replace( '.', '_', (string) $id ) ) ) continue;
			if ( '' !== $ability && ! in_array( $ability, (array) ( $capability['abilities'] ?? array() ), true ) ) continue;
			$items[ $id ] = isset( $capability['behavioral_evidence'] ) ? $capability['behavioral_evidence'] : array();
		}
		return array(
			'contract' => 'mad4b.provider-behavioral-evidence-status.v1',
			'provider_id' => $provider,
			'artifact_fingerprint' => isset( $assessment['artifact']['runtime_artifact_fingerprint'] ) ? $assessment['artifact']['runtime_artifact_fingerprint'] : '',
			'capabilities' => $items,
			'match_count' => count( $items ),
			'authorizing' => false,
			'activation_granted' => false,
			'mutation_granted' => false,
			'read_only' => true,
		);
	}

    /** A graph review is an advisory selector, never a current capability receipt. */
    private static function review_descriptor_matches($provider,$ability,$expected) {
        if(!is_string($ability)||$ability===''||!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!class_exists('MAD4B_SCP_Capability_Descriptor_Registry',false))return false;
        $row=MAD4B_SCP_Capability_Descriptor_Registry::describe($ability);
        return is_array($row)&&($row['ability_name']??null)===$ability&&($row['execution_provider']??null)===$provider&&is_string($row['descriptor_sha256']??null)&&hash_equals($expected,$row['descriptor_sha256']);
    }

    /** Caller-supplied archive analysis is advisory even when the installed
     * main file matches. Never remove original steps or infer complete parity. */
    public static function semantic_review_projection($hint,$provider,array $artifact,array $selected):array {
        $out=array('state'=>'unbound_or_invalid','priorities'=>array(),'main_file_identity_matched'=>false,
            'full_package_identity_verified'=>false,'report_authenticity_verified'=>false,
            'original_steps_preserved'=>true,'certification_reuse_authorized'=>false,'authorizing'=>false);
        if(!is_array($hint)||($hint['provider_id']??null)!==$provider)return $out;
        foreach(array('baseline_archive_sha256','candidate_archive_sha256','candidate_main_sha256','capability_catalog_sha256') as $key)
            if(!is_string($hint[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$hint[$key]))return $out;
        $catalog_path=MAD4B_SCP_DIR.'config/provider-capability-contracts.json';
        $installed=$artifact['installed_artifact_observation']??array();
        if(!is_array($installed)||($installed['bound']??false)!==true||
            ($artifact['baseline_package_sha256']??null)!==$hint['baseline_archive_sha256']||
            ($installed['main_file_sha256']??null)!==$hint['candidate_main_sha256']||
            !is_string($hint['candidate_version']??null)||($installed['installed_version']??null)!==$hint['candidate_version']||
            !is_file($catalog_path)||!hash_equals((string)hash_file('sha256',$catalog_path),$hint['capability_catalog_sha256']))return $out;
        $rows=$hint['capabilities']??null;
        if(!is_array($rows)||count($rows)>100)return $out;
        $priorities=array();$seen=array();
        foreach($rows as $row){
            $id=is_array($row)?($row['capability_id']??null):null;
            $state=is_array($row)?($row['state']??null):null;
            if(!is_string($id)||isset($seen[$id])||!in_array($state,array('direct_probe_candidate_changed','direct_probe_candidates_unchanged','probe_coverage_incomplete'),true))return $out;
            $seen[$id]=true;
            if(!isset($selected[$id]))continue;
            $priorities[$id]=array('observed_hint'=>$state,'review_focus'=>$state==='direct_probe_candidate_changed'
                ?'inspect_changed_probe_candidates':'verify_remaining_dependencies',
                'required_original_probe_unchanged'=>true);
        }
        foreach($selected as $id=>$row)
            if(!isset($priorities[$id]))$priorities[$id]=array('observed_hint'=>'not_supplied','review_focus'=>'original_review','required_original_probe_unchanged'=>true);
        $content=array('state'=>'not_requested','matches_supplied_content_digest'=>false,'authorizing'=>false);
        if(array_key_exists('candidate_content_sha256',$hint)||array_key_exists('candidate_file_count',$hint)){
            $content['state']='unresolved';
            if(is_string($hint['candidate_content_sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$hint['candidate_content_sha256'])&&
                is_int($hint['candidate_file_count']??null)&&$hint['candidate_file_count']>0&&$hint['candidate_file_count']<=20000&&
                class_exists('MAD4B_SCP_Provider_Installed_Artifact')){
                $content=MAD4B_SCP_Provider_Installed_Artifact::content_identity($installed);
                $content['matches_supplied_content_digest']=($content['state']??null)==='regular_file_contents_observed'&&
                    $content['file_count']===$hint['candidate_file_count']&&hash_equals($content['content_sha256'],$hint['candidate_content_sha256']);
            }
        }
        return array_replace($out,array('state'=>!empty($content['matches_supplied_content_digest'])
                ?'installed_file_contents_match_advisory_only':'main_file_matched_advisory_only','main_file_identity_matched'=>true,
            'installed_content_comparison'=>$content,'priorities'=>$priorities,'candidate_archive_sha256'=>$hint['candidate_archive_sha256']));
    }

	public static function recertification_plan( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$provider = isset( $input['provider_id'] ) ? sanitize_key( (string) $input['provider_id'] ) : '';
		if ( '' === $provider ) return self::blocked_selector( 'provider_id_required' );
		if ( ! self::supports_provider( $provider ) ) return self::blocked_selector( 'provider_not_cataloged', $provider );
        $review_bound=array_key_exists('expected_descriptor_sha256',$input);
        if($review_bound&&(($input['provider_id']??null)!==$provider||!self::review_descriptor_matches($provider,$input['ability']??null,$input['expected_descriptor_sha256'])))return self::blocked_selector('qualification_review_descriptor_changed_or_unverified',$provider);
		$assessment = self::assess_provider( $provider, self::adapter_for_provider( $provider ) );
        // The public selector already accepts capability_id and ability. Apply both
        // to the original assessment, not an unrelated provider-wide work plan.
        $capability_selector = $input['capability_id'] ?? '';
        $ability_selector = $input['ability'] ?? '';
        if (!is_string($capability_selector) || !is_string($ability_selector))
            return self::blocked_selector('invalid_exact_selector',$provider);
        $scoped = $capability_selector !== '' || $ability_selector !== '';
        $selected = array();
        foreach ((array)($assessment['capabilities'] ?? array()) as $id=>$capability) {
            if ($capability_selector !== '' && $id !== $capability_selector) continue;
            if ($ability_selector !== '' && !in_array($ability_selector,(array)($capability['abilities']??array()),true)) continue;
            $selected[$id]=$capability;
        }
        if ($scoped && !$selected) return self::blocked_selector('exact_capability_selector_not_found',$provider);
        if ($review_bound&&count($selected)!==1) return self::blocked_selector('qualification_review_capability_ambiguous',$provider);
        $reused=array();$unmounted=false;$selected_read_compatible=false;$selected_not_ready=false;
		$steps = array();
		$owner_review = false;
		$quarantined = false;
		$behavioral_recertified = false;
		foreach ( $selected as $id => $capability ) {
			$level = isset( $capability['certification_level'] ) ? (string) $capability['certification_level'] : self::LEVEL_UNKNOWN;
			$risk = isset( $capability['risk'] ) ? (string) $capability['risk'] : 'unknown';
			$activation_stage = isset( $capability['activation_stage'] ) ? (string) $capability['activation_stage'] : self::ACTIVATION_SHADOW;
			$surface_exposed = ! empty( $capability['surface_exposed'] );
            if ($ability_selector !== '') $surface_exposed = $surface_exposed && in_array($ability_selector,(array)($capability['mounted_abilities']??array()),true);
            if (!$surface_exposed) $unmounted=true;
			if ( ! $surface_exposed ) {
				$steps[] = array(
					'capability_id' => $id,
					'action' => self::LEVEL_QUARANTINED === $level ? 'record_latent_structural_drift' : 'record_unmounted_capability_state',
					'risk' => $risk,
					'activation_stage' => $activation_stage,
					'surface_exposed' => false,
				);
				continue;
			}
			if ( empty( $assessment['available'] ) ) {
				$steps[] = array( 'capability_id' => $id, 'action' => 'adapter_runtime_reconciliation_required', 'risk' => $risk, 'activation_stage' => $activation_stage, 'surface_exposed' => true );
				$quarantined = true;
				continue;
			}
			if ( self::LEVEL_QUARANTINED === $level ) {
				$steps[] = array( 'capability_id' => $id, 'action' => 'structural_reconciliation_required', 'risk' => $risk, 'activation_stage' => $activation_stage, 'surface_exposed' => true );
				$quarantined = true;
				continue;
			}
			if ( 'read' !== $risk && ! empty( $capability['artifact_authority_required'] ) ) {
				$steps[] = array( 'capability_id' => $id, 'action' => 'establish_artifact_authority_before_behavioral_recertification', 'risk' => $risk, 'activation_stage' => $activation_stage, 'surface_exposed' => true );
				$owner_review = true;
				continue;
			}
            if ('read' === $risk && !in_array($level,array(self::LEVEL_READ,self::LEVEL_FULL),true)) $selected_not_ready=true;
            if ('read' === $risk && self::LEVEL_READ === $level) $selected_read_compatible=true;
			if ( 'read' === $risk && self::LEVEL_READ === $level ) {
				$steps[] = array( 'capability_id' => $id, 'action' => 'record_compatible_read_candidate', 'risk' => $risk, 'activation_stage' => $activation_stage );
				continue;
			}
			if ( 'behavioral_receipt' === (string) ( $capability['certification_source'] ?? '' ) && ! empty( $capability['write_eligible'] ) ) $behavioral_recertified = true;
            // Reuse only the certification engine's current eligible result. It
            // already validates artifact, contract, receipt expiry and activation.
            if ('read' !== $risk && ($capability['write_eligible']??false)===true) {
                $reused[$id]=array('certification_source'=>$capability['certification_source']??'',
                    'capability_contract_digest'=>$capability['capability_contract_digest']??'',
                    'behavioral_evidence_state'=>$capability['behavioral_evidence']['state']??'not_applicable',
                    'repeat_probe_required'=>false,'authorizing'=>false);
            }
			if ( 'high_risk_write' === $risk && self::ACTIVATION_ACTIVE !== $activation_stage ) {
				$action = self::ACTIVATION_CANARY === $activation_stage ? 'owner_governed_canary_execution_required' : 'run_behavioral_probe_then_owner_authorize_canary';
				$steps[] = array( 'capability_id' => $id, 'action' => $action, 'risk' => $risk, 'activation_stage' => $activation_stage, 'canary_eligible' => ! empty( $capability['canary_eligible'] ) );
				$owner_review = true;
				continue;
			}
			if ( 'read' !== $risk && empty( $capability['write_eligible'] ) ) {
				$steps[] = array( 'capability_id' => $id, 'action' => ! empty( $capability['reversible'] ) ? 'run_behavioral_and_rollback_probe' : 'run_behavioral_probe_and_owner_review', 'risk' => $risk, 'activation_stage' => $activation_stage );
				$owner_review = true;
			}
		}
		$classification = $quarantined ? 'QUARANTINED' : ( $owner_review ? 'OWNER_REVIEW_REQUIRED' : ( $behavioral_recertified ? 'BEHAVIORALLY_RECERTIFIED' : ( 'certified' === (string) ( $assessment['compatibility_state'] ?? '' ) ? 'CERTIFIED' : 'AUTO_CERTIFIABLE_READ_COMPATIBILITY' ) ) );
        if ($scoped && !$quarantined && !$owner_review) {
            if ($unmounted) $classification='EXACT_CAPABILITY_UNMOUNTED';
            elseif ($selected_not_ready) $classification='EXACT_CAPABILITY_NOT_READY';
            elseif ($behavioral_recertified) $classification='BEHAVIORALLY_RECERTIFIED';
            elseif ($selected_read_compatible) $classification='AUTO_CERTIFIABLE_READ_COMPATIBILITY';
            else $classification='CERTIFIED';
        }
        if($review_bound&&!self::review_descriptor_matches($provider,$ability_selector,$input['expected_descriptor_sha256']))return self::blocked_selector('qualification_review_descriptor_changed_or_unverified',$provider);
        // A matching review key groups technical work only; it is not a receipt,
        // proof of complete dependencies, or permission to execute on another site.
        $review_candidates = array();
        $artifact_digest = $assessment['artifact']['runtime_artifact_fingerprint'] ?? '';
        $structure_digest = $assessment['structural_fingerprint'] ?? '';
        foreach ($steps as $step) {
            $id = $step['capability_id'];
            if (!in_array($step['action'],array('run_behavioral_and_rollback_probe','run_behavioral_probe_and_owner_review'),true)) continue;
            $digest = $selected[$id]['capability_contract_digest'] ?? '';
            if (!is_string($artifact_digest) || !preg_match('/^[a-f0-9]{64}$/D',$artifact_digest)
                || !is_string($structure_digest) || !preg_match('/^[a-f0-9]{64}$/D',$structure_digest)
                || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) continue;
            $identity = array('provider_id'=>$provider,'capability_id'=>$id,
                'artifact_fingerprint'=>$artifact_digest,'structural_fingerprint'=>$structure_digest,
                'capability_contract_digest'=>$digest,'ability'=>$ability_selector,'action'=>$step['action']);
            $review_candidates[$id] = $identity + array(
                'review_key'=>self::stable_digest($identity),'technical_review_only'=>true,
                'site_verification_required'=>true,'certification_reuse_authorized'=>false,'authorizing'=>false);
        }

		return array(
			'contract' => 'mad4b.provider-recertification-plan.v1',
			'provider_id' => $provider,
			'classification' => $classification,
			'compatibility_state' => isset( $assessment['compatibility_state'] ) ? $assessment['compatibility_state'] : 'unknown',
			'artifact_fingerprint' => isset( $assessment['artifact']['runtime_artifact_fingerprint'] ) ? $assessment['artifact']['runtime_artifact_fingerprint'] : '',
			'structural_fingerprint' => isset( $assessment['structural_fingerprint'] ) ? $assessment['structural_fingerprint'] : '',
			'steps' => $steps,
            'selection_scope'=>$scoped?'exact_capability':'provider',
            'selected_capability_ids'=>array_keys($selected),
            'selected_ability'=>$ability_selector,
            'review_descriptor_binding_verified'=>$review_bound,
            'review_descriptor_sha256'=>$review_bound?$input['expected_descriptor_sha256']:'',
            'reused_current_certification'=>$reused,
            'reused_count'=>count($reused),
            'technical_review_candidates'=>$review_candidates,
            'semantic_review_projection'=>array_key_exists('semantic_review_hint',$input)
                ?self::semantic_review_projection($input['semantic_review_hint'],$provider,$assessment['artifact']??array(),$selected)
                :null,
			'owner_review_required' => $owner_review,
			'orchestration' => array(
				'contract' => 'mad4b.provider-recertification-orchestration.v1',
				'version_drift_is_incompatibility' => false,
				'automatic_observation' => true,
				'automatic_structural_assessment' => true,
				'automatic_mutation_probe' => false,
				'automatic_mount_or_grant' => false,
				'behavioral_probe_ability' => 'mad4b/provider-behavioral-recertify',
				'mount_plan_ability' => 'mad4b/provider-mcp-mount-plan',
				'observation_ability' => 'mad4b/adaptive-runtime-convergence-status',
				'reassess_after_receipt' => true,
				'high_risk_owner_promotion_required' => true,
				'production_authorized' => false,
				'authorizing' => false,
			),
			'authorizing' => false,
			'read_only' => true,
		);
	}

	public static function mcp_mount_plan() {
		$inventory = self::inventory();
		$eligible = array();
		$blocked = array();
		$latent = array();
		foreach ( (array) ( $inventory['providers'] ?? array() ) as $provider => $assessment ) {
			foreach ( (array) ( $assessment['capabilities'] ?? array() ) as $capability_id => $capability ) {
				$mounted_abilities = array_fill_keys( (array) ( $capability['mounted_abilities'] ?? array() ), true );
				foreach ( (array) ( $capability['abilities'] ?? array() ) as $ability ) {
					$entry = array(
						'provider' => $provider,
						'capability_id' => $capability_id,
						'ability' => $ability,
						'certification_level' => isset( $capability['certification_level'] ) ? $capability['certification_level'] : self::LEVEL_UNKNOWN,
						'certification_source' => isset( $capability['certification_source'] ) ? $capability['certification_source'] : 'unknown',
						'risk' => isset( $capability['risk'] ) ? $capability['risk'] : 'unknown',
						'activation_stage' => isset( $capability['activation_stage'] ) ? $capability['activation_stage'] : self::ACTIVATION_SHADOW,
						'activation_required' => ! empty( $capability['activation_required'] ),
						'canary_eligible' => ! empty( $capability['canary_eligible'] ),
						'behavioral_evidence_state' => isset( $capability['behavioral_evidence']['state'] ) ? $capability['behavioral_evidence']['state'] : 'not_applicable',
						'artifact_authority_bound' => ! empty( $capability['artifact_authority_bound'] ),
						'artifact_authority_required' => ! empty( $capability['artifact_authority_required'] ),
					);
					if ( ! isset( $mounted_abilities[ (string) $ability ] ) ) {
						$entry['surface'] = 'latent';
						$entry['eligible'] = false;
						$entry['reason'] = 'ability_not_declared_by_adapter_surface';
						$latent[] = $entry;
						continue;
					}
					if ( 'read' === $entry['risk'] ) {
						$entry['surface'] = 'read';
						$entry['eligible'] = ! empty( $capability['read_eligible'] );
					} else {
						$entry['surface'] = 'write';
						$entry['eligible'] = ! empty( $capability['write_eligible'] );
						if ( ! $entry['eligible'] ) $entry['reason'] = ! empty( $capability['artifact_authority_required'] ) ? 'artifact_authority_required' : ( 'high_risk_write' === $entry['risk'] ? 'high_risk_activation_required' : 'capability_write_certification_required' );
					}
					if ( $entry['eligible'] ) $eligible[] = $entry; else $blocked[] = $entry;
				}
			}
		}
		return array(
			'contract' => 'mad4b.provider-mcp-mount-plan.v1',
			'authorizing' => false,
			'read_only' => true,
			'eligible' => $eligible,
			'blocked' => $blocked,
			'eligible_count' => count( $eligible ),
			'blocked_count' => count( $blocked ),
			'latent' => $latent,
			'latent_count' => count( $latent ),
			'note' => 'Behavioral recertification is per-capability and artifact-bound. Only abilities actually declared by the adapter surface participate in mount eligibility; catalog-only latent capabilities are reported separately. High-risk writes never become active from behavioral evidence alone; canary/active promotion remains separately governed. Execution still requires environment policy, exact NHI grants, approval, budgets, stale-state guards and authorization.',
		);
	}

	public static function ability_status( $provider, $ability_name, $adapter = null ) {
		$provider = sanitize_key( (string) $provider );
		$ability_name = (string) $ability_name;
		if ( ! self::supports_provider( $provider ) ) return array();
		$assessment = self::assess_provider( $provider, $adapter ?: self::adapter_for_provider( $provider ) );
		foreach ( (array) ( $assessment['capabilities'] ?? array() ) as $capability_id => $capability ) {
			if ( in_array( $ability_name, (array) ( $capability['abilities'] ?? array() ), true ) ) {
				$capability['provider'] = $provider;
				$capability['capability_id'] = $capability_id;
				$capability['compatibility_state'] = isset( $assessment['compatibility_state'] ) ? $assessment['compatibility_state'] : 'unknown';
				$capability['artifact'] = isset( $assessment['artifact'] ) ? $assessment['artifact'] : array();
				return $capability;
			}
		}
		return array();
	}

	public static function adapter_mount_projection( $provider, $adapter = null ) {
		$provider = sanitize_key( (string) $provider );
		if ( ! self::supports_provider( $provider ) ) {
			return array( 'provider_id' => $provider, 'cataloged' => false, 'write_abilities' => array(), 'eligible' => array(), 'blocked' => array(), 'all_write_abilities_eligible' => false, 'authorizing' => false );
		}
		if ( ! is_object( $adapter ) ) $adapter = self::adapter_for_provider( $provider );
		$map = is_object( $adapter ) && method_exists( $adapter, 'ability_names' ) ? $adapter->ability_names() : array();
		$write_abilities = array();
		// Provider mutations may live on content/admin or on the dedicated write
		// surface. All three must compile through the same capability gate.
		foreach ( array( 'content', 'admin', 'write' ) as $surface ) {
			foreach ( (array) ( isset( $map[ $surface ] ) ? $map[ $surface ] : array() ) as $ability ) {
				$ability = (string) $ability;
				if ( '' !== $ability ) $write_abilities[] = $ability;
			}
		}
		$write_abilities = array_values( array_unique( $write_abilities ) );
		$eligible = array();
		$blocked = array();
		// A projection needs only one provider assessment and a first-match
		// ability index, not a separate capability scan for every write.
		// Preserve the original ability_status precedence for overlapping entries.
		// This local index is diagnostic only; mutation_guard is unchanged.
		$by_ability = array();
		if ( ! empty( $write_abilities ) ) {
			$assessment = self::assess_provider( $provider, $adapter ?: self::adapter_for_provider( $provider ) );
			foreach ( (array) ( $assessment['capabilities'] ?? array() ) as $capability_id => $capability ) {
				foreach ( (array) ( $capability['abilities'] ?? array() ) as $name ) {
					if ( ! is_string( $name ) || array_key_exists( $name, $by_ability ) ) continue;
					$by_ability[ $name ] = $capability;
					$by_ability[ $name ]['capability_id'] = $capability_id;
				}
			}
		}
		foreach ( $write_abilities as $ability ) {
			$status = $by_ability[ $ability ] ?? array();
			$entry = array(
				'ability' => $ability,
				'capability_id' => isset( $status['capability_id'] ) ? (string) $status['capability_id'] : '',
				'certification_level' => isset( $status['certification_level'] ) ? (string) $status['certification_level'] : self::LEVEL_UNKNOWN,
				'certification_source' => isset( $status['certification_source'] ) ? (string) $status['certification_source'] : 'unknown',
				'risk' => isset( $status['risk'] ) ? (string) $status['risk'] : 'unknown',
				'activation_stage' => isset( $status['activation_stage'] ) ? (string) $status['activation_stage'] : self::ACTIVATION_SHADOW,
				'canary_eligible' => ! empty( $status['canary_eligible'] ),
				'behavioral_evidence_state' => isset( $status['behavioral_evidence']['state'] ) ? (string) $status['behavioral_evidence']['state'] : 'not_applicable',
			);
			if ( ! empty( $status['write_eligible'] ) ) $eligible[ $ability ] = $entry;
			else {
				$entry['reason'] = empty( $status )
					? 'ability_capability_not_cataloged'
					: ( ! empty( $status['artifact_authority_required'] )
						? 'artifact_authority_required'
						: ( 'high_risk_write' === $entry['risk'] ? 'high_risk_activation_required' : 'capability_write_certification_required' ) );
				$blocked[ $ability ] = $entry;
			}
		}
		return array(
			'provider_id' => $provider,
			'cataloged' => true,
			'write_abilities' => $write_abilities,
			'eligible' => array_values( $eligible ),
			'blocked' => array_values( $blocked ),
			'all_write_abilities_eligible' => ! empty( $write_abilities ) && empty( $blocked ),
			'authorizing' => false,
		);
	}

	public static function mutation_guard( $provider, $ability_name, $available = null, $adapter = null ) {
		$provider = sanitize_key( (string) $provider );
		$status = self::ability_status( $provider, $ability_name, $adapter );
		if ( ! empty( $status['write_eligible'] ) ) return true;
		$violations = array();
		if ( empty( $status ) ) $violations[] = 'ability_capability_not_cataloged';
		else {
			if ( ! empty( $status['artifact_authority_required'] ) ) $violations[] = 'artifact_authority_required';
			if ( empty( $status['structural_compatible'] ) ) $violations[] = 'structural_contract_not_satisfied';
			if ( empty( $status['artifact_authority_required'] ) && isset( $status['certification_level'] ) && in_array( $status['certification_level'], array( self::LEVEL_DISCOVERED, self::LEVEL_READ, self::LEVEL_UNKNOWN ), true ) ) $violations[] = 'write_behavioral_certification_required';
			if ( 'high_risk_write' === (string) ( $status['risk'] ?? '' ) && self::ACTIVATION_ACTIVE !== (string) ( $status['activation_stage'] ?? self::ACTIVATION_SHADOW ) ) $violations[] = 'high_risk_activation_required';
			if ( self::LEVEL_QUARANTINED === (string) ( $status['certification_level'] ?? '' ) ) $violations[] = 'capability_quarantined';
		}
		return new WP_Error(
			'mad4b_provider_capability_mutation_not_certified',
			'Provider mutation is denied until this exact ability reaches a governed write certification and activation level.',
			array( 'provider' => $provider, 'ability' => (string) $ability_name, 'violations' => array_values( array_unique( $violations ) ), 'capability_status' => $status )
		);
	}

	public static function assess_provider( $provider, $adapter = null ) {
		$provider = sanitize_key( (string) $provider );
		if ( '' === $provider || ! self::supports_provider( $provider ) ) return array();
		$cache_key = $provider . ':' . ( is_object( $adapter ) ? spl_object_hash( $adapter ) : 'none' );
		if ( isset( self::$assessment_cache[ $cache_key ] ) ) return self::$assessment_cache[ $cache_key ];

		$catalog = self::catalog();
		$declaration = isset( $catalog['providers'][ $provider ] ) && is_array( $catalog['providers'][ $provider ] ) ? $catalog['providers'][ $provider ] : array();
		$available = false;
		if ( is_object( $adapter ) && ! is_wp_error( $adapter )
			&& method_exists( $adapter, 'is_available' ) ) {
			try {
				$available = true === $adapter->is_available();
			} catch ( \Throwable $error ) {
				$available = false;
			}
		}
		$runtime = array( 'status' => 'certification_authority_unavailable',
			'runtime_contract_ok' => false );
		if ( class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) {
			try {
				$observed = MAD4B_SCP_Provider_Contracts::runtime_status( $provider, $available );
				if ( is_array( $observed ) ) $runtime = $observed;
			} catch ( \Throwable $error ) {
				// Unknown runtime contract is never a valid source certificate.
			}
		}
		$exact_certified = ( $runtime['runtime_contract_ok'] ?? null ) === true;
		$artifact = self::artifact_evidence( $provider, $runtime, $adapter );
		$artifact_fingerprint = isset( $artifact['runtime_artifact_fingerprint'] ) ? (string) $artifact['runtime_artifact_fingerprint'] : '';
		$artifact_authority_bound = ! empty( $artifact['artifact_authority_bound'] );
		$adapter_ability_names = array();
		if ( is_object( $adapter ) && method_exists( $adapter, 'ability_names' ) ) {
			$adapter_map = $adapter->ability_names();
			foreach ( array( 'read', 'content', 'write', 'admin' ) as $surface ) {
				if ( ! isset( $adapter_map[ $surface ] ) || ! is_array( $adapter_map[ $surface ] ) ) continue;
				foreach ( $adapter_map[ $surface ] as $ability_name ) {
					$ability_name = (string) $ability_name;
					if ( '' !== $ability_name ) $adapter_ability_names[ $ability_name ] = true;
				}
			}
		}
		$capabilities = array();
		$exposed_capabilities = array();
		$exposed_compatible = array();
		$exposed_incompatibilities = array();
		$latent_capabilities = array();
		$latent_incompatibilities = array();
		foreach ( (array) ( $declaration['capabilities'] ?? array() ) as $capability_id => $capability ) {
			$probes = self::evaluate_probes( (array) ( $capability['probes'] ?? array() ), $adapter );
			$structural = ! empty( $probes['compatible'] );
			$declared_abilities = array_values( array_unique( array_map( 'strval', (array) ( $capability['abilities'] ?? array() ) ) ) );
			$mounted_abilities = array_values( array_filter( $declared_abilities, static function ( $ability_name ) use ( $adapter_ability_names ) {
				return isset( $adapter_ability_names[ (string) $ability_name ] );
			} ) );
			$surface_exposed = ! empty( $mounted_abilities );
			if ( $surface_exposed ) {
				$exposed_capabilities[] = (string) $capability_id;
				if ( $structural ) $exposed_compatible[] = (string) $capability_id;
				else $exposed_incompatibilities[] = (string) $capability_id;
			} else {
				$latent_capabilities[] = (string) $capability_id;
				if ( ! $structural ) $latent_incompatibilities[] = (string) $capability_id;
			}
			$risk = isset( $capability['risk'] ) ? sanitize_key( (string) $capability['risk'] ) : 'read';
			$reversible = ! empty( $capability['reversible'] );
			$capability_contract_digest = self::stable_digest( $capability );
			if ( 'read' === $risk ) {
				$behavioral = self::not_applicable_behavioral_evidence( $provider, $capability_id, $artifact_fingerprint, $capability_contract_digest );
			} elseif ( ! $artifact_authority_bound ) {
				$behavioral = self::artifact_authority_required_behavioral_evidence( $provider, $capability_id, $artifact_fingerprint, $capability_contract_digest );
			} else {
				$behavioral = MAD4B_SCP_Provider_Behavioral_Evidence::status( array(
					'provider_id' => $provider,
					'capability_id' => $capability_id,
					'artifact_fingerprint' => $artifact_fingerprint,
					'capability_contract_digest' => $capability_contract_digest,
					'risk' => $risk,
					'reversible' => $reversible,
				) );
			}
			$canary_supported_abilities = array();
			if ( 'high_risk_write' === $risk
				&& $available
				&& $structural
				&& $exact_certified
				&& $artifact_authority_bound
				&& $surface_exposed
				&& is_object( $adapter )
				&& method_exists( $adapter, 'supports_canary_execution' ) ) {
				foreach ( $mounted_abilities as $ability_name ) {
					try {
						if ( true === $adapter->supports_canary_execution( $ability_name ) ) $canary_supported_abilities[] = (string) $ability_name;
					} catch ( Throwable $error ) {
						// Adapter opt-in is evidence only; exceptions fail this bootstrap candidate closed.
					}
				}
			}
			$canary_supported_abilities = array_values( array_unique( $canary_supported_abilities ) );
			sort( $canary_supported_abilities, SORT_STRING );
			$canary_bootstrap_eligible = 'high_risk_write' === $risk && ! empty( $canary_supported_abilities );
			$canary_basis_digest = $canary_bootstrap_eligible ? self::stable_digest( array(
				'contract' => 'mad4b.provider-canary-bootstrap.v1',
				'provider_id' => $provider,
				'capability_id' => (string) $capability_id,
				'artifact_fingerprint' => $artifact_fingerprint,
				'capability_contract_digest' => $capability_contract_digest,
				'exact_runtime_certified' => true,
				'structural_compatible' => true,
				'canary_supported_abilities' => $canary_supported_abilities,
			) ) : '';
			$level = self::level_for( $available, $structural, $exact_certified, $risk, $reversible, $behavioral, $artifact_authority_bound );
			$activation_stage = self::activation_stage_for( $risk, $level, $behavioral, $canary_bootstrap_eligible );
			$write_level_eligible = in_array( $level, array( self::LEVEL_BOUNDED_WRITE, self::LEVEL_REVERSIBLE_WRITE, self::LEVEL_FULL ), true );
			$behavioral_verified = ! empty( $behavioral['behavioral_verified'] );
			$rollback_verified = ! empty( $behavioral['rollback_verified'] );
			$certification_source = 'structural_only';
			if ( 'read' !== $risk && ! $artifact_authority_bound ) $certification_source = 'artifact_authority_missing';
			elseif ( $canary_bootstrap_eligible ) $certification_source = $behavioral_verified ? 'behavioral_receipt_plus_exact_canary_baseline' : 'repository_exact_canary_baseline';
			elseif ( $exact_certified && 'high_risk_write' !== $risk ) $certification_source = 'repository_exact_baseline';
			elseif ( 'read' !== $risk && $write_level_eligible && $behavioral_verified ) $certification_source = 'behavioral_receipt';
			elseif ( 'read' === $risk ) $certification_source = $exact_certified ? 'repository_exact_baseline' : 'structural_compatibility';
			$capabilities[ $capability_id ] = array(
				'capability_id' => $capability_id,
				'capability_contract_digest' => $capability_contract_digest,
				'risk' => $risk,
				'abilities' => $declared_abilities,
				'mounted_abilities' => $mounted_abilities,
				'surface_exposed' => $surface_exposed,
				'reversible' => $reversible,
				'rollback_contract' => isset( $capability['rollback_contract'] ) ? (string) $capability['rollback_contract'] : '',
				'structural_compatible' => $structural,
				'structural_probes' => $probes['probes'],
				'certification_level' => $level,
				'certification_source' => $certification_source,
				'activation_stage' => $activation_stage,
				'activation_required' => 'high_risk_write' === $risk,
				'canary_bootstrap_eligible' => $canary_bootstrap_eligible,
				'canary_basis_digest' => $canary_basis_digest,
				'canary_supported_abilities' => $canary_supported_abilities,
				'canary_eligible' => 'high_risk_write' === $risk
					&& self::ACTIVATION_CANARY === $activation_stage
					&& ( $canary_bootstrap_eligible || $behavioral_verified ),
				'owner_promotion_required' => 'high_risk_write' === $risk,
				'read_eligible' => 'read' === $risk && in_array( $level, array( self::LEVEL_READ, self::LEVEL_FULL ), true ),
				'artifact_authority_bound' => $artifact_authority_bound,
				'artifact_authority_required' => 'read' !== $risk && ! $artifact_authority_bound,
				'write_eligible' => 'read' !== $risk && $artifact_authority_bound && $write_level_eligible && self::ACTIVATION_ACTIVE === $activation_stage,
				'behavioral_evidence' => $behavioral,
				'behavioral_probe_required' => 'read' !== $risk && $artifact_authority_bound && ! $behavioral_verified && ( ! $exact_certified || 'high_risk_write' === $risk ),
				'rollback_probe_required' => 'read' !== $risk && $artifact_authority_bound && $reversible && ! $exact_certified && ! $rollback_verified,
			);
		}
		$installed_artifact_present = ! empty( $artifact['installed_version'] );
		if ( ! $available ) {
			$compatibility_state = $installed_artifact_present ? 'adapter_runtime_unavailable' : 'unavailable';
		} elseif ( ! empty( $exposed_incompatibilities ) ) {
			$compatibility_state = ! empty( $exposed_compatible ) ? 'partially_compatible' : 'breaking_contract_change';
		} elseif ( $exact_certified ) {
			$compatibility_state = 'certified';
		} else {
			$compatibility_state = 'compatible_unattested';
		}
		$structural_fingerprint = self::stable_digest( array_map( static function ( $item ) {
			return array(
				'structural_compatible' => ! empty( $item['structural_compatible'] ),
				'surface_exposed' => ! empty( $item['surface_exposed'] ),
				'mounted_abilities' => isset( $item['mounted_abilities'] ) ? $item['mounted_abilities'] : array(),
				'probes' => isset( $item['structural_probes'] ) ? $item['structural_probes'] : array(),
			);
		}, $capabilities ) );
		$result = array(
			'provider_id' => $provider,
			'adapter_id' => isset( $declaration['adapter_id'] ) ? sanitize_key( (string) $declaration['adapter_id'] ) : $provider,
			'available' => $available,
			'compatibility_state' => $compatibility_state,
			'exact_runtime_certified' => $exact_certified,
			'artifact' => $artifact,
			'structural_fingerprint' => $structural_fingerprint,
			'structural_scope' => array(
				'exposed_capability_count' => count( $exposed_capabilities ),
				'exposed_compatible_count' => count( $exposed_compatible ),
				'exposed_incompatibility_count' => count( $exposed_incompatibilities ),
				'exposed_capabilities' => $exposed_capabilities,
				'exposed_incompatibilities' => $exposed_incompatibilities,
				'latent_capability_count' => count( $latent_capabilities ),
				'latent_incompatibility_count' => count( $latent_incompatibilities ),
				'latent_capabilities' => $latent_capabilities,
				'latent_incompatibilities' => $latent_incompatibilities,
			),
			'capabilities' => $capabilities,
			'authority' => array( 'authorizing' => false, 'mutation_granted' => false, 'activation_granted' => false, 'production_activation' => false ),
		);
		self::$assessment_cache[ $cache_key ] = $result;
		return $result;
	}

	private static function level_for( $available, $structural, $exact_certified, $risk, $reversible, array $behavioral, $artifact_authority_bound = true ) {
		if ( ! $available ) return self::LEVEL_UNKNOWN;
		if ( ! $structural ) return self::LEVEL_QUARANTINED;
		if ( 'read' === $risk ) return $exact_certified ? self::LEVEL_FULL : self::LEVEL_READ;
		if ( ! $artifact_authority_bound ) return self::LEVEL_DISCOVERED;
		if ( 'high_risk_write' === $risk ) return self::LEVEL_DISCOVERED;
		if ( $exact_certified ) return $reversible ? self::LEVEL_REVERSIBLE_WRITE : ( 'bounded_write' === $risk ? self::LEVEL_BOUNDED_WRITE : self::LEVEL_DISCOVERED );
		if ( empty( $behavioral['behavioral_verified'] ) ) return self::LEVEL_DISCOVERED;
		if ( $reversible && empty( $behavioral['rollback_verified'] ) ) return self::LEVEL_DISCOVERED;
		if ( $reversible ) return self::LEVEL_REVERSIBLE_WRITE;
		return 'bounded_write' === $risk ? self::LEVEL_BOUNDED_WRITE : self::LEVEL_DISCOVERED;
	}

	private static function activation_stage_for( $risk, $level, array $behavioral, $canary_bootstrap_eligible = false ) {
		if ( 'read' === $risk ) return self::ACTIVATION_ACTIVE;
		if ( 'high_risk_write' === $risk ) {
			return ! empty( $behavioral['behavioral_verified'] ) || $canary_bootstrap_eligible
				? self::ACTIVATION_CANARY
				: self::ACTIVATION_SHADOW;
		}
		return in_array( $level, array( self::LEVEL_BOUNDED_WRITE, self::LEVEL_REVERSIBLE_WRITE, self::LEVEL_FULL ), true ) ? self::ACTIVATION_ACTIVE : self::ACTIVATION_SHADOW;
	}

	private static function not_applicable_behavioral_evidence( $provider, $capability_id, $artifact_fingerprint, $capability_contract_digest ) {
		return array(
			'contract' => MAD4B_SCP_Provider_Behavioral_Evidence::CONTRACT,
			'provider_id' => (string) $provider,
			'capability_id' => (string) $capability_id,
			'artifact_fingerprint' => (string) $artifact_fingerprint,
			'capability_contract_digest' => (string) $capability_contract_digest,
			'state' => 'not_applicable',
			'behavioral_verified' => false,
			'rollback_verified' => false,
			'authorizing' => false,
			'activation_granted' => false,
			'mutation_granted' => false,
		);
	}

	private static function artifact_authority_required_behavioral_evidence( $provider, $capability_id, $artifact_fingerprint, $capability_contract_digest ) {
		return array(
			'contract' => MAD4B_SCP_Provider_Behavioral_Evidence::CONTRACT,
			'provider_id' => (string) $provider,
			'capability_id' => (string) $capability_id,
			'artifact_fingerprint' => (string) $artifact_fingerprint,
			'capability_contract_digest' => (string) $capability_contract_digest,
			'state' => 'artifact_authority_required',
			'behavioral_verified' => false,
			'rollback_verified' => false,
			'authorizing' => false,
			'activation_granted' => false,
			'mutation_granted' => false,
			'probe_permitted' => false,
		);
	}

	private static function evaluate_probes( array $probes, $adapter ) {
		$results = array();
		$compatible = true;
		foreach ( array_slice( $probes, 0, 30 ) as $probe ) {
			if ( ! is_array( $probe ) ) continue;
			$type = isset( $probe['type'] ) ? sanitize_key( (string) $probe['type'] ) : '';
			$observed = array();
			$passed = false;
			if ( 'adapter_available' === $type ) {
				$passed = is_object( $adapter ) && method_exists( $adapter, 'is_available' ) && (bool) $adapter->is_available();
				$observed[] = $passed ? 'adapter_available' : 'adapter_unavailable';
			} elseif ( 'class_any' === $type ) {
				foreach ( array_slice( (array) ( $probe['values'] ?? array() ), 0, 20 ) as $class ) if ( is_string( $class ) && class_exists( $class ) ) { $passed = true; $observed[] = $class; }
			} elseif ( 'function_any' === $type ) {
				foreach ( array_slice( (array) ( $probe['values'] ?? array() ), 0, 20 ) as $function ) if ( is_string( $function ) && function_exists( $function ) ) { $passed = true; $observed[] = $function; }
			} elseif ( 'symbol_any' === $type ) {
				foreach ( array_slice( (array) ( $probe['classes'] ?? array() ), 0, 20 ) as $class ) if ( is_string( $class ) && class_exists( $class ) ) { $passed = true; $observed[] = 'class:' . $class; }
				foreach ( array_slice( (array) ( $probe['functions'] ?? array() ), 0, 20 ) as $function ) if ( is_string( $function ) && function_exists( $function ) ) { $passed = true; $observed[] = 'function:' . $function; }
			} elseif ( 'declared_class_suffix_any' === $type ) {
				$suffixes = array_values( array_filter( array_map( 'strval', (array) ( $probe['values'] ?? array() ) ) ) );
				foreach ( get_declared_classes() as $class ) {
					foreach ( $suffixes as $suffix ) {
						if ( '' !== $suffix && strlen( $class ) >= strlen( $suffix ) && substr( $class, -strlen( $suffix ) ) === $suffix ) { $passed = true; $observed[] = $class; break 2; }
					}
				}
			}
			if ( ! $passed ) $compatible = false;
			$results[] = array( 'type' => $type, 'passed' => $passed, 'observed' => array_slice( array_values( array_unique( $observed ) ), 0, 20 ) );
		}
		return array( 'compatible' => $compatible, 'probes' => $results );
	}

	private static function artifact_evidence( $provider, array $runtime, $adapter = null ) {
		$contract = class_exists( 'MAD4B_SCP_Provider_Contracts' ) ? MAD4B_SCP_Provider_Contracts::get( $provider ) : array();
		$integrity = isset( $runtime['runtime_integrity'] ) && is_array( $runtime['runtime_integrity'] ) ? $runtime['runtime_integrity'] : array();
		$adapter_reported_version = is_object( $adapter ) && method_exists( $adapter, 'runtime_version' ) ? trim( (string) $adapter->runtime_version() ) : '';
		$runtime_installed_version = isset( $runtime['installed_version'] ) ? trim( (string) $runtime['installed_version'] ) : '';
        $catalog=self::catalog();
        $declaration=isset($catalog['providers'][$provider]) && is_array($catalog['providers'][$provider])
            ?$catalog['providers'][$provider]:array();
        $installed_observation=class_exists('MAD4B_SCP_Provider_Installed_Artifact')
            ?MAD4B_SCP_Provider_Installed_Artifact::observe($provider,$declaration,$adapter,$contract)
            :array('bound'=>false);
        // Installed identity is only evidence, never repository certification or write permission.
        if(''===$runtime_installed_version && !empty($installed_observation['bound']))
            $runtime_installed_version=(string)$installed_observation['installed_version'];
		// In-tree Google Drive Context has no separate plugin header or
		// repository-certified external ZIP. Evaluate its exact build-bound
		// first-party evidence instead of treating it as a missing vendor plugin.
		// This is identity evidence ONLY; it never certifies behavioral writes,
		// rollback, owner consent, or Drive source permission.
		$first_party = self::first_party_context_evidence( $provider, $adapter );
		$artifact_authority_bound = ( ! empty( $contract ) && ( '' !== $runtime_installed_version || ! empty( $runtime['components'] ) ) )
			|| ! empty( $first_party['bound'] );
            $artifact_authority_bound=$artifact_authority_bound || !empty($installed_observation['bound']);
		$component_artifacts = array();
		if ( ! empty( $contract['components'] ) && is_array( $contract['components'] ) ) {
			foreach ( $contract['components'] as $key => $component ) {
				if ( ! is_array( $component ) ) continue;
				$key = sanitize_key( (string) $key );
				$runtime_component = isset( $runtime['components'][ $key ] ) && is_array( $runtime['components'][ $key ] ) ? $runtime['components'][ $key ] : array();
				$component_artifacts[ $key ] = array(
					'plugin_file' => isset( $component['plugin_file'] ) ? (string) $component['plugin_file'] : '',
					'archive' => isset( $component['archive'] ) ? (string) $component['archive'] : '',
					'archive_sha256' => isset( $component['archive_sha256'] ) ? strtolower( (string) $component['archive_sha256'] ) : '',
					'certified_version' => isset( $component['version'] ) ? (string) $component['version'] : '',
					'installed_version' => isset( $runtime_component['installed_version'] ) ? (string) $runtime_component['installed_version'] : '',
					'status' => isset( $runtime_component['status'] ) ? (string) $runtime_component['status'] : 'unknown',
				);
			}
			ksort( $component_artifacts, SORT_STRING );
		}
		$baseline_sha = isset( $contract['archive_sha256'] ) ? (string) $contract['archive_sha256'] : '';
		if ( '' === $baseline_sha && ! empty( $component_artifacts ) ) {
			$baseline_sha = self::stable_digest( array_map( static function ( $item ) { return isset( $item['archive_sha256'] ) ? $item['archive_sha256'] : ''; }, $component_artifacts ) );
		}
		$fingerprint_payload = array(
			'provider' => $provider,
			'installed_version' => $runtime_installed_version,
			'adapter_reported_version' => $adapter_reported_version,
			'artifact_authority_bound' => $artifact_authority_bound,
			'first_party_context' => $first_party,
            'installed_observation'=>$installed_observation,
			'plugin_file' => isset( $contract['plugin_file'] ) ? (string) $contract['plugin_file'] : '',
			'components' => $component_artifacts,
			'certification_authority' => isset( $runtime['certification_authority'] ) ? (string) $runtime['certification_authority'] : '',
			'verified' => array_values( (array) ( $integrity['verified'] ?? array() ) ),
			'missing' => array_values( (array) ( $integrity['missing'] ?? array() ) ),
			'mismatched' => (array) ( $integrity['mismatched'] ?? array() ),
		);
		return array(
			'installed_version' => $runtime_installed_version,
			'adapter_reported_version' => $adapter_reported_version,
			'artifact_authority_bound' => $artifact_authority_bound,
			'artifact_authority_state' => $artifact_authority_bound ? 'bound' : 'missing',
			'first_party_context_evidence' => $first_party,
            'installed_artifact_observation'=>$installed_observation,
            'runtime_identity_source'=>!empty($installed_observation['bound']) ? 'exact_active_wordpress_plugin' : 'original_certified_runtime',
            'exact_repository_certified'=>!empty($runtime['runtime_contract_ok']),
			'certified_versions' => array_values( (array) ( $runtime['certified_versions'] ?? array() ) ),
			'certification_authority' => isset( $runtime['certification_authority'] ) ? (string) $runtime['certification_authority'] : 'repository_baseline',
			'plugin_file' => isset( $contract['plugin_file'] ) ? (string) $contract['plugin_file'] : '',
			'component_artifacts' => $component_artifacts,
			'baseline_package_sha256' => $baseline_sha,
			'runtime_status' => isset( $runtime['status'] ) ? (string) $runtime['status'] : 'unknown',
			'runtime_integrity' => $integrity,
			'runtime_artifact_fingerprint' => self::stable_digest( $fingerprint_payload ),
		);
	}

	/**
	 * Identify the bundled Google Drive provider by its exact locally installed
	 * build and fixed six-file runtime contract. File hashes here provide
	 * tamper/drift detection against the current runtime; they are NOT a
	 * substitute for external package/signature or behavioral/rollback receipts.
	 */
	private static function first_party_context_evidence( $provider, $adapter ) {
		$denied = array( 'bound' => false, 'state' => 'not_applicable' );
		if ( 'google_drive_context' !== $provider ) return $denied;
		$denied['state'] = 'first_party_build_evidence_missing';
		if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'context_provider_contract_status' )
			|| ! class_exists( 'MAD4B_SCP_External_Handshake_Evidence' )
			|| ! method_exists( 'MAD4B_SCP_External_Handshake_Evidence', 'build_fingerprint' )
			|| ! defined( 'MAD4B_SCP_DIR' ) ) return $denied;
		try { $status = $adapter->context_provider_contract_status(); }
		catch ( Throwable $error ) { return $denied; }
		if ( ! is_array( $status ) || ( $status['ready'] ?? null ) !== true
			|| ( $status['first_party'] ?? null ) !== true
			|| ( $status['contract'] ?? null ) !== 'mad4b.google-drive-context-provider.v1'
			|| ( $status['provider'] ?? null ) !== 'google_drive_context'
			|| ! is_string( $status['control_plane_build_fingerprint'] ?? null ) ) return $denied;
		try {
			$observed = MAD4B_SCP_External_Handshake_Evidence::build_fingerprint();
		} catch ( \Throwable $error ) {
			return $denied;
		}
		if ( ! is_string( $observed ) ) return $denied;
		$build = strtolower( trim( $status['control_plane_build_fingerprint'] ) );
		$observed_build = strtolower( trim( $observed ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $build )
			|| ! hash_equals( $build, $observed_build ) ) {
			$denied['state'] = 'first_party_build_identity_drift';
			return $denied;
		}
		$expected_files = array(
			'includes/adapters/class-mad4b-scp-context-adapter.php',
			'includes/adapters/class-mad4b-scp-context-asset-read-model.php',
			'includes/class-mad4b-scp-brand-context-builder.php',
			'includes/class-mad4b-scp-context-authority.php',
			'includes/class-mad4b-scp-context-preflight.php',
			'includes/class-mad4b-scp-context-provider-gateway.php',
			'includes/class-mad4b-scp-google-drive-context.php',
		);
		$files = (array) ( $status['critical_files'] ?? array() );
		if ( count( $files ) !== count( $expected_files ) ) return $denied;
		foreach ( $expected_files as $relative ) {
			$declared = strtolower( (string) ( $files[ $relative ] ?? '' ) );
			$file = MAD4B_SCP_DIR . $relative;
			if ( ! preg_match( '/^[a-f0-9]{64}$/D', $declared )
				|| ! is_file( $file ) || ! is_readable( $file ) ) return $denied;
			$observed = hash_file( 'sha256', $file );
			if ( ! is_string( $observed ) || ! hash_equals( $declared, $observed ) ) {
				$denied['state'] = 'first_party_critical_file_drift';
				return $denied;
			}
		}
		$rollback = (array) ( $status['rollback_contracts'] ?? array() );
		if ( 'mad4b.rollback.google-drive-context-update.v1' !== (string) ( $rollback['context/update-drive-asset'] ?? '' )
			|| 'mad4b.rollback.google-drive-context-recreate.v1' !== (string) ( $rollback['context/recreate-drive-asset'] ?? '' ) ) {
			$denied['state'] = 'first_party_rollback_contract_drift';
			return $denied;
		}
		if ( ! is_string( $status['artifact_fingerprint'] ?? null ) ) return $denied;
		$fingerprint = $status['artifact_fingerprint'];
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) ) return $denied;
		return array(
			'bound' => true,
			'state' => 'first_party_build_bound_not_behaviorally_certified',
			'build_fingerprint' => $build,
			'provider_artifact_fingerprint' => $fingerprint,
			'verified_critical_file_count' => count( $expected_files ),
			'behavioral_certification_granted' => false,
			'rollback_certification_granted' => false,
			'mutation_authorized' => false,
		);
	}

	private static function catalog() {
		if ( null !== self::$catalog ) return self::$catalog;
		$path = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'config/provider-capability-contracts.json' : '';
		if ( '' === $path || ! is_readable( $path ) ) return self::$catalog = array( 'contract' => '', 'providers' => array() );
		$raw = file_get_contents( $path );
		$data = false === $raw ? null : json_decode( $raw, true );
		if ( ! is_array( $data ) || self::CATALOG_CONTRACT !== (string) ( $data['contract'] ?? '' ) || ! isset( $data['providers'] ) || ! is_array( $data['providers'] ) ) return self::$catalog = array( 'contract' => '', 'providers' => array() );
		self::$catalog = $data;
		return self::$catalog;
	}

	private static function adapter_registry() {
		if ( ! class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) return null;
		$registry = MAD4B_SCP_Adapter_Registry::instance();
		$registry->register_defaults();
		return $registry;
	}

	/** Original catalog identity lookup; this does not confer execution authority. */
	public static function adapter_for_provider( $provider ) {
		$catalog = self::catalog();
		$declaration = isset( $catalog['providers'][ $provider ] ) && is_array( $catalog['providers'][ $provider ] ) ? $catalog['providers'][ $provider ] : array();
		$adapter_id = isset( $declaration['adapter_id'] ) ? sanitize_key( (string) $declaration['adapter_id'] ) : sanitize_key( (string) $provider );
		$registry = self::adapter_registry();
		return $registry && method_exists( $registry, 'get' ) ? $registry->get( $adapter_id ) : null;
	}

	private static function stable_digest( $value ) {
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
		return is_string( $encoded ) ? hash( 'sha256', $encoded ) : '';
	}

	private static function blocked_selector( $reason, $provider = '' ) {
		return array(
			'contract' => 'mad4b.provider-capability-certification-result.v1',
			'state' => 'blocked',
			'provider_id' => (string) $provider,
			'blocking_reasons' => array( (string) $reason ),
			'authorizing' => false,
			'read_only' => true,
		);
	}
}

MAD4B_SCP_Provider_Compatibility_Certification::boot_early();
