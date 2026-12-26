<?php
/**
 * Read-only, fail-closed activation & visibility policy awareness for MAD4B Site Control Plane.
 *
 * Exposes a single normalized snapshot of:
 * - service-activation
 * - destination-activation
 * - dynamic-pricing-controls
 * - look-and-feel
 * - All registered JetEngine options pages
 *
 * Does NOT mutate options, bypass owner approval, or grant Production authority.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MAD4B_SCP_Activation_Policy_Audit {

	const REST_NAMESPACE = 'mad4b/v1';
	const REST_ROUTE     = '/activation-policy/audit';
	const ABILITY_ID     = 'mad4b/activation-policy-audit';

	const CORE_OPTIONS = array(
		'service-activation',
		'destination-activation',
		'dynamic-pricing-controls',
		'look-and-feel',
		'product_navigation_sources',
	);

	public static function init() {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		}
	}

	public static function register_rest_routes() {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_audit' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
			)
		);
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			self::ABILITY_ID,
			array(
				'label'               => 'Activation & Visibility Policy Audit',
				'description'         => 'Read-only audit of service-activation, destination-activation, dynamic-pricing-controls, look-and-feel, and all JetEngine options pages.',
				'category'            => 'mad4b-read',
				'execute_callback'    => array( __CLASS__, 'build_snapshot' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
			)
		);
	}

	public static function can_read() {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	public static function rest_audit() {
		return function_exists( 'rest_ensure_response' )
			? rest_ensure_response( self::build_snapshot() )
			: self::build_snapshot();
	}

	/**
	 * Build normalized read-only snapshot of activation, pricing, presentation, and JetEngine options pages.
	 *
	 * @return array<string,mixed>
	 */
	public static function build_snapshot() {
		$options = array();
		foreach ( self::CORE_OPTIONS as $key ) {
			$raw = function_exists( 'get_option' ) ? get_option( $key, null ) : null;
			$options[ $key ] = self::summarize_option( $raw );
		}

		$je_pages = self::collect_jetengine_options_pages();
		$disabled_services = self::extract_disabled_flags(
			function_exists( 'get_option' ) ? get_option( 'service-activation', array() ) : array()
		);
		$disabled_destinations = self::extract_disabled_flags(
			function_exists( 'get_option' ) ? get_option( 'destination-activation', array() ) : array()
		);

		$render_guards = array(
			'company_country_scope'     => class_exists( 'MAD4B_Company_Country_Operating_Scope_V1' ),
			'render_query_governor'     => defined( 'MAD4B_RENDER_QUERY_GOVERNOR_VERSION' ) || function_exists( 'mad4b_rqg_boot' ),
			'nav_fragment_cache'        => class_exists( 'MAD4B_Native_Nav_Fragment_Cache' ) || function_exists( 'mad4b_nav_fragment_cache_version' ),
			'dynamic_tags_owner'        => function_exists( 'mad4b_company_presentation_service_active' ),
			'destination_activity_gate' => function_exists( 'mad4b_destination_is_active' ),
		);

		$warnings = array();
		if ( ! empty( $disabled_services ) && ! $render_guards['nav_fragment_cache'] ) {
			$warnings[] = 'disabled_services_present_without_nav_fragment_cache_invalidation';
		}
		if ( ( ! empty( $disabled_services ) || ! empty( $disabled_destinations ) ) && ! $render_guards['company_country_scope'] ) {
			$warnings[] = 'activation_flags_present_without_company_country_scope_guard';
		}

		return array(
			'contract'              => 'mad4b.activation-policy-audit.v1',
			'authorizing'           => false,
			'read_only'             => true,
			'options'               => $options,
			'disabled_services'     => $disabled_services,
			'disabled_destinations' => $disabled_destinations,
			'jetengine_pages_count' => count( $je_pages ),
			'jetengine_pages'       => $je_pages,
			'render_guards'         => $render_guards,
			'warnings'              => $warnings,
		);
	}

	private static function summarize_option( $value ) {
		if ( null === $value ) {
			return array( 'present' => false, 'type' => 'null', 'keys_count' => 0, 'sha256' => '' );
		}
		$encoded = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $value ) : (string) json_encode( $value );
		return array(
			'present'    => true,
			'type'       => gettype( $value ),
			'keys_count' => is_array( $value ) ? count( $value ) : 0,
			'keys'       => is_array( $value ) ? array_slice( array_map( 'strval', array_keys( $value ) ), 0, 50 ) : array(),
			'sha256'     => hash( 'sha256', $encoded ),
		);
	}

	/**
	 * Extract keys explicitly marked false/'0'/'off'/'no'/'disabled'/'hidden'.
	 *
	 * @param mixed $option
	 * @return array<int,string>
	 */
	public static function extract_disabled_flags( $option ) {
		if ( ! is_array( $option ) ) {
			return array();
		}
		$disabled = array();
		$falsy    = array( '0', 'false', 'off', 'no', 'disabled', 'hidden', 'inactive' );
		foreach ( $option as $k => $v ) {
			if ( is_bool( $v ) && false === $v ) {
				$disabled[] = (string) $k;
			} elseif ( is_int( $v ) && 0 === $v ) {
				$disabled[] = (string) $k;
			} elseif ( is_string( $v ) && in_array( strtolower( trim( $v ) ), $falsy, true ) ) {
				$disabled[] = (string) $k;
			}
		}
		sort( $disabled );
		return array_values( array_unique( $disabled ) );
	}

	private static function collect_jetengine_options_pages() {
		if ( ! function_exists( 'jet_engine' ) || ! isset( jet_engine()->options_pages ) || ! method_exists( jet_engine()->options_pages, 'get_items' ) ) {
			return array();
		}
		$items = jet_engine()->options_pages->get_items();
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( $items as $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			$slug = isset( $page['slug'] ) ? (string) $page['slug'] : '';
			if ( '' === $slug ) {
				continue;
			}
			$out[] = array(
				'id'     => isset( $page['id'] ) ? (int) $page['id'] : 0,
				'slug'   => $slug,
				'labels' => isset( $page['labels']['name'] ) ? (string) $page['labels']['name'] : $slug,
			);
		}
		return $out;
	}
}
