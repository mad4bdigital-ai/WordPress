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

		$alerts = self::build_alerts( $options, $disabled_services, $disabled_destinations, $je_pages, $render_guards );
		$alert_summary = self::summarize_alerts( $alerts );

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
			'alerts'                => $alerts,
			'alert_summary'         => $alert_summary,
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

	/**
	 * Expand warnings into structured, surface-scoped alerts compatible with Control Plane alert feeds.
	 *
	 * @param array<string,mixed> $options
	 * @param array<int,string>   $disabled_services
	 * @param array<int,string>   $disabled_destinations
	 * @param array<int,array<string,mixed>> $je_pages
	 * @param array<string,bool>  $render_guards
	 * @return array<int,array<string,mixed>>
	 */
	public static function build_alerts( $options, $disabled_services, $disabled_destinations, $je_pages, $render_guards ) {
		$alerts = array();
		$je_slugs = array();
		foreach ( $je_pages as $page ) {
			if ( ! empty( $page['slug'] ) ) {
				$je_slugs[] = (string) $page['slug'];
			}
		}

		if ( ! empty( $disabled_services ) && empty( $render_guards['nav_fragment_cache'] ) ) {
			$alerts[] = array(
				'id'          => 'activation.disabled_services.nav_cache_missing',
				'severity'    => 'critical',
				'category'    => 'header_nav_leak',
				'surfaces'    => array( 'header_nav', 'mega_menu', 'widgets' ),
				'keys'        => $disabled_services,
				'message'     => 'Disabled services exist without native nav fragment cache invalidation; stale header items may render.',
				'remediation' => 'Ensure 449-mad4b-native-nav-fragment-cache is active and invalidates on service-activation updates.',
			);
		}
		if ( ( ! empty( $disabled_services ) || ! empty( $disabled_destinations ) ) && empty( $render_guards['company_country_scope'] ) ) {
			$alerts[] = array(
				'id'          => 'activation.scope_guard_missing',
				'severity'    => 'critical',
				'category'    => 'render_gate_missing',
				'surfaces'    => array( 'header_nav', 'widgets', 'queries', 'listings', 'filters' ),
				'keys'        => array_values( array_unique( array_merge( $disabled_services, $disabled_destinations ) ) ),
				'message'     => 'Disabled service/destination flags exist without company country operating scope guard.',
				'remediation' => 'Verify 020-mad4b-company-country-operating-scope-v1 is loaded on the target environment.',
			);
		}
		if ( ( ! empty( $disabled_services ) || ! empty( $disabled_destinations ) ) && empty( $render_guards['render_query_governor'] ) ) {
			$alerts[] = array(
				'id'          => 'activation.render_query_governor_missing',
				'severity'    => 'warning',
				'category'    => 'query_filter_leak',
				'surfaces'    => array( 'queries', 'listings', 'filters' ),
				'keys'        => array_values( array_unique( array_merge( $disabled_services, $disabled_destinations ) ) ),
				'message'     => 'Render/query governor not detected; JetEngine listings and SmartFilters may include disabled services or destinations.',
				'remediation' => 'Verify mad4b-render-query-governor is loaded and covers service-activation and destination-activation.',
			);
		}
		if ( ! empty( $disabled_services ) && empty( $render_guards['dynamic_tags_owner'] ) ) {
			$alerts[] = array(
				'id'          => 'activation.dynamic_tags_owner_missing',
				'severity'    => 'warning',
				'category'    => 'widget_visibility',
				'surfaces'    => array( 'widgets', 'header_nav' ),
				'keys'        => $disabled_services,
				'message'     => 'Company presentation dynamic tags owner not detected; conditional Elementor visibility tags may fail open.',
				'remediation' => 'Ensure mad4b-platform company-presentation-dynamic-tags module is active.',
			);
		}
		if ( ! empty( $disabled_destinations ) && empty( $render_guards['destination_activity_gate'] ) ) {
			$alerts[] = array(
				'id'          => 'activation.destination_gate_missing',
				'severity'    => 'warning',
				'category'    => 'destination_visibility',
				'surfaces'    => array( 'queries', 'listings', 'filters', 'widgets' ),
				'keys'        => $disabled_destinations,
				'message'     => 'Destination activity gate not detected; inactive destinations may still appear in listings or filters.',
				'remediation' => 'Ensure mad4b-platform registry-destination-activity module is active.',
			);
		}
		if ( empty( $options['dynamic-pricing-controls']['present'] ) ) {
			$alerts[] = array(
				'id'          => 'pricing.dynamic_pricing_controls_missing',
				'severity'    => 'warning',
				'category'    => 'pricing_config',
				'surfaces'    => array( 'pricing', 'listings' ),
				'keys'        => array( 'dynamic-pricing-controls' ),
				'message'     => 'dynamic-pricing-controls option is missing on this site.',
				'remediation' => 'Verify Dynamic Pricing Controls JetEngine options page and pricing configuration.',
			);
		}
		if ( empty( $options['look-and-feel']['present'] ) ) {
			$alerts[] = array(
				'id'          => 'presentation.look_and_feel_missing',
				'severity'    => 'info',
				'category'    => 'presentation_config',
				'surfaces'    => array( 'header_nav', 'widgets' ),
				'keys'        => array( 'look-and-feel' ),
				'message'     => 'look-and-feel presentation option is missing on this site.',
				'remediation' => 'Verify Look & Feel JetEngine options page for header/card presentation preferences.',
			);
		}
		foreach ( array( 'service-activation', 'destination-activation', 'dynamic-pricing-controls' ) as $required_slug ) {
			if ( ! in_array( $required_slug, $je_slugs, true ) ) {
				$alerts[] = array(
					'id'          => 'jetengine.options_page_missing.' . str_replace( '-', '_', $required_slug ),
					'severity'    => 'warning',
					'category'    => 'jetengine_options_page',
					'surfaces'    => array( 'admin_ui', 'governance' ),
					'keys'        => array( $required_slug ),
					'message'     => 'Expected JetEngine options page is not registered: ' . $required_slug,
					'remediation' => 'Register or restore the JetEngine options page slug: ' . $required_slug,
				);
			}
		}
		return $alerts;
	}

	public static function summarize_alerts( $alerts ) {
		$counts = array( 'critical' => 0, 'warning' => 0, 'info' => 0, 'total' => count( $alerts ) );
		foreach ( $alerts as $a ) {
			$sev = isset( $a['severity'] ) ? (string) $a['severity'] : 'info';
			if ( isset( $counts[ $sev ] ) ) {
				$counts[ $sev ]++;
			}
		}
		return $counts;
	}
}
