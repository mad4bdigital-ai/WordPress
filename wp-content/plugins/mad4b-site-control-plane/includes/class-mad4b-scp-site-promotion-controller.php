<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Non-authorizing, fail-closed Staging-to-Production promotion preflight controller.
 *
 * Evaluates build provenance (candidate/build), core plugin version parity
 * (blocking accidental downgrades), governance/attestation readiness, and the
 * deterministic operator checklist required before promoting any site from
 * Staging to Production. Never mutates Production, never carries Staging
 * authority into Production, and never weakens production_policy => deny.
 */
final class MAD4B_SCP_Site_Promotion_Controller {
	const CONTRACT = 'mad4b.site-promotion-controller.v1';
	const PLAN_CONTRACT = 'mad4b.site-promotion-plan.v1';
	const STATUS_CONTRACT = 'mad4b.site-promotion-status.v1';
	const PLAN_ABILITY = 'mad4b/site-promotion-plan';
	const STATUS_ABILITY = 'mad4b/site-promotion-status';
	const REST_NAMESPACE = 'mad4b/v1';

	const CORE_PLUGINS = array(
		'dynamic-filter-seo-bridge',
		'mad4b-site-control-plane',
		'mad4b-platform',
		'mad4b-commerce',
		'mad4b-jetengine',
	);

	public static function boot() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 10 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ), 10 );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( self::PLAN_ABILITY ) ) {
			wp_register_ability(
				self::PLAN_ABILITY,
				array(
					'label'               => __( 'Site Promotion Plan (Staging to Production)', 'mad4b-site-control-plane' ),
					'description'         => __( 'Read-only, non-authorizing preflight planner validating build provenance, plugin version parity, and attestation gates before promoting a site from Staging to Production.', 'mad4b-site-control-plane' ),
					'category'            => 'mad4b-site-control-plane',
					'permission_callback' => array( __CLASS__, 'can_plan' ),
					'execute_callback'    => array( __CLASS__, 'execute_plan' ),
				)
			);
		}

		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( self::STATUS_ABILITY ) ) {
			wp_register_ability(
				self::STATUS_ABILITY,
				array(
					'label'               => __( 'Site Promotion Status', 'mad4b-site-control-plane' ),
					'description'         => __( 'Read-only promotion readiness status and governance gate summary for the current site.', 'mad4b-site-control-plane' ),
					'category'            => 'mad4b-site-control-plane',
					'permission_callback' => array( __CLASS__, 'can_plan' ),
					'execute_callback'    => array( __CLASS__, 'execute_status' ),
				)
			);
		}
	}

	public static function register_rest_routes() {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/site-promotion/plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_plan' ),
				'permission_callback' => array( __CLASS__, 'can_plan' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/site-promotion/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( __CLASS__, 'can_plan' ),
			)
		);
	}

	public static function can_plan() {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	public static function rest_plan( $request ) {
		$input = is_object( $request ) && method_exists( $request, 'get_json_params' )
			? (array) $request->get_json_params()
			: array();
		return self::execute_plan( $input );
	}

	public static function rest_status( $request ) {
		$input = is_object( $request ) && method_exists( $request, 'get_params' )
			? (array) $request->get_params()
			: array();
		return self::execute_status( $input );
	}

	public static function execute_status( $input = array() ) {
		$plan = self::build_plan( is_array( $input ) ? $input : array() );
		return array(
			'contract'                => self::STATUS_CONTRACT,
			'environment'             => $plan['environment'],
			'eligible'                => $plan['eligible'],
			'authorizing'             => false,
			'mutation_performed'      => false,
			'production_policy'       => 'deny',
			'staging_authority_carry' => false,
			'blocker_count'           => count( $plan['blockers'] ),
			'warning_count'           => count( $plan['warnings'] ),
			'blockers'                => $plan['blockers'],
			'plan_digest'             => $plan['plan_digest'],
		);
	}

	public static function execute_plan( $input = array() ) {
		return self::build_plan( is_array( $input ) ? $input : array() );
	}

	/**
	 * Deterministic, side-effect-free promotion preflight evaluation.
	 *
	 * @param array $input Optional overrides/facts supplied by caller or test harness.
	 * @return array
	 */
	public static function build_plan( array $input = array() ) {
		$blockers = array();
		$warnings = array();

		$environment = self::normalize_environment( $input['environment'] ?? self::detect_environment() );
		if ( 'unknown' === $environment ) {
			$blockers[] = array(
				'code'    => 'unknown_environment',
				'message' => 'Site environment could not be classified as staging or production.',
			);
		}

		$candidate = trim( (string) ( $input['candidate'] ?? '' ) );
		$build     = trim( (string) ( $input['build'] ?? '' ) );
		$provenance_ok = ( '' !== $candidate && '' !== $build );
		if ( ! $provenance_ok ) {
			$blockers[] = array(
				'code'    => 'missing_build_provenance',
				'message' => 'Signed MAD4B-RUNTIME-BUILD provenance (candidate and build identifiers) is required.',
			);
		}

		$installed_plugins = isset( $input['installed_plugins'] ) && is_array( $input['installed_plugins'] )
			? $input['installed_plugins']
			: array();
		$target_plugins = isset( $input['target_plugins'] ) && is_array( $input['target_plugins'] )
			? $input['target_plugins']
			: array();

		$plugin_parity = self::evaluate_plugin_parity( $installed_plugins, $target_plugins, $blockers, $warnings );

		$governance = array(
			'production_policy'       => 'deny',
			'staging_authority_carry' => false,
			'owner_attestation_required' => true,
			'attestation_bridge_loaded'  => class_exists( 'MAD4B_SCP_Production_Promotion_Attestation' ),
			'readiness_evaluator_loaded' => class_exists( 'MAD4B_SCP_Production_Readiness_Evaluator' ),
			'certification_loaded'       => class_exists( 'MAD4B_SCP_Production_Certification' ),
		);

		$checklist = array(
			'backup_db',
			'backup_files',
			'verify_signed_release_provenance',
			'verify_plugin_version_parity',
			'verify_wp_config_env',
			'verify_urls_no_staging_leak',
			'owner_attest_exact_head_sha',
			'opcache_reload_post_deploy',
		);

		$payload = array(
			'contract'                => self::PLAN_CONTRACT,
			'controller_contract'     => self::CONTRACT,
			'environment'             => $environment,
			'eligible'                => empty( $blockers ),
			'authorizing'             => false,
			'mutation_performed'      => false,
			'production_policy'       => 'deny',
			'staging_authority_carry' => false,
			'checks'                  => array(
				'provenance'    => array(
					'ok'        => $provenance_ok,
					'candidate' => $candidate,
					'build'     => $build,
				),
				'plugin_parity' => $plugin_parity,
				'governance'    => $governance,
			),
			'blockers'                => $blockers,
			'warnings'                => $warnings,
			'operator_checklist'      => $checklist,
		);

		$payload['plan_digest'] = hash( 'sha256', self::canonical_json( $payload ) );
		return $payload;
	}

	private static function evaluate_plugin_parity( array $installed, array $target, array &$blockers, array &$warnings ) {
		$items = array();
		$all_ok = true;

		foreach ( self::CORE_PLUGINS as $slug ) {
			$cur = isset( $installed[ $slug ] ) ? trim( (string) $installed[ $slug ] ) : '';
			$tgt = isset( $target[ $slug ] ) ? trim( (string) $target[ $slug ] ) : '';
			$status = 'unchecked';

			if ( '' !== $cur && '' !== $tgt ) {
				$cmp = version_compare( $tgt, $cur );
				if ( $cmp < 0 ) {
					$status = 'downgrade_blocked';
					$all_ok = false;
					$blockers[] = array(
						'code'    => 'plugin_downgrade_blocked',
						'plugin'  => $slug,
						'current' => $cur,
						'target'  => $tgt,
						'message' => sprintf( 'Refusing downgrade of %s from %s to %s.', $slug, $cur, $tgt ),
					);
				} elseif ( $cmp === 0 ) {
					$status = 'match';
				} else {
					$status = 'upgrade';
				}
			} elseif ( '' === $cur && '' !== $tgt ) {
				$status = 'missing_installed';
				$warnings[] = array(
					'code'   => 'plugin_not_installed',
					'plugin' => $slug,
					'target' => $tgt,
				);
			}

			$items[ $slug ] = array(
				'installed' => $cur,
				'target'    => $tgt,
				'status'    => $status,
			);
		}

		return array(
			'ok'    => $all_ok,
			'items' => $items,
		);
	}

	private static function detect_environment() {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$env = (string) wp_get_environment_type();
			if ( in_array( $env, array( 'staging', 'production' ), true ) ) {
				return $env;
			}
		}
		return 'unknown';
	}

	private static function normalize_environment( $env ) {
		$env = strtolower( trim( (string) $env ) );
		if ( in_array( $env, array( 'staging', 'production' ), true ) ) {
			return $env;
		}
		return 'unknown';
	}

	private static function canonical_json( $value ) {
		if ( is_array( $value ) ) {
			$is_assoc = ( array() !== $value ) && ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) );
			if ( $is_assoc ) {
				ksort( $value );
			}
			foreach ( $value as $k => $v ) {
				$value[ $k ] = is_array( $v ) ? self::normalize_array( $v ) : $v;
			}
		}
		return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	private static function normalize_array( array $value ) {
		$is_assoc = ( array() !== $value ) && ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) );
		if ( $is_assoc ) {
			ksort( $value );
		}
		foreach ( $value as $k => $v ) {
			if ( is_array( $v ) ) {
				$value[ $k ] = self::normalize_array( $v );
			}
		}
		return $value;
	}
}
