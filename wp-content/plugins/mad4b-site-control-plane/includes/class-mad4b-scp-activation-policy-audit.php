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
	const ABILITY_ID      = 'mad4b/activation-policy-audit';
	const REST_DIFF_ROUTE = '/activation-policy/diff';
	const TOGGLES_OPTION  = 'mad4b_activation_policy_toggles';

	const DEFAULT_TOGGLES = array(
		'enable_audit'               => true,
		'enable_alerts'              => true,
		'enable_dynamic_discovery'   => true,
		'enable_diff_and_plan'       => true,
		'enable_wpcli'               => true,
		'enable_enforcement'            => false,
		'enable_staging_remediation'    => false,
		'enable_production_remediation' => false,
		'enable_remediation_any_env'    => false,
	);

	const CORE_OPTIONS = array(
		'service-activation',
		'destination-activation',
		'dynamic-pricing-controls',
		'look-and-feel',
		'product_navigation_sources',
		'elementor_active_kit',
		'elementor_pro_theme_builder_conditions',
		'icl_sitepress_settings',
	);

	const ELEMENTOR_TEMPLATE_META_KEYS = array(
		'_elementor_conditions',
		'_elementor_template_type',
		'_elementor_page_settings',
		'_elementor_data',
	);

	const PROVIDER_OPTIONS = array(
		'active_plugins',
		'woocommerce_currency',
		'woocommerce_default_customer_address',
		'litespeed.conf.cache',
		'litespeed.conf.optm-css_comb',
		'rank_math_modules',
		'jet_smart_filters_settings',
		'jet_engine_modules',
		'mad4b_sheet_sync_config_v1',
		'mad4b_cost_source_registry_v1',
		'mad4b_dynamic_dimension_markup_v1',
		'mad4b_tour_cost_composition_v1',
	);

	const POST_CONDITION_META_KEYS = array(
		'tour_public_status',
		'tour_mode',
		'tour_extras_status',
		'tour_optional_extras',
		'stop_sale',
		'_booking_experience_qa_pricing_fixture',
		'_mad4b_is_test_data',
		'_mad4b_hub_import_owner',
	);

	const TERM_CONDITION_META_KEYS = array(
		'is_public',
		'destination_type',
		'season_enabled',
		'_mad4b_station_locality_internal',
	);

	public static function init() {
		$toggles = self::get_toggles();
		if ( ! $toggles['enable_audit'] ) {
			return;
		}
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		}
		if ( $toggles['enable_wpcli'] && defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'mad4b activation-policy', __CLASS__ );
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
		if ( self::get_toggles()['enable_diff_and_plan'] ) {
			register_rest_route(
				self::REST_NAMESPACE,
				self::REST_DIFF_ROUTE,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_diff' ),
					'permission_callback' => array( __CLASS__, 'can_read' ),
				)
			);
		}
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

	public static function rest_audit( $request = null ) {
		$args = array();
		if ( is_object( $request ) && method_exists( $request, 'get_params' ) ) {
			$args = (array) $request->get_params();
		} elseif ( is_array( $request ) ) {
			$args = $request;
		}
		$snap = self::build_snapshot( $args );
		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $snap ) : $snap;
	}

	/**
	 * Build normalized read-only snapshot of activation, pricing, presentation, and JetEngine options pages.
	 *
	 * @return array<string,mixed>
	 */
	public static function build_snapshot( $args = array() ) {
		$toggles = self::get_toggles();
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
			'extra_trip_visibility_gate' => function_exists( 'mad4b_registry_extra_trip_is_visible' ) || function_exists( 'mad4b_extra_trip_visibility_boot' ),
			'query_builder_invalidate'  => function_exists( 'mad4b_render_query_invalidate' ),
			'jetengine_query_hook'      => function_exists( 'has_action' ) && (bool) has_action( 'jet-engine/query-builder/query/after-query-setup' ),
		);

		$warnings = array();
		if ( ! empty( $disabled_services ) && ! $render_guards['nav_fragment_cache'] ) {
			$warnings[] = 'disabled_services_present_without_nav_fragment_cache_invalidation';
		}
		if ( ( ! empty( $disabled_services ) || ! empty( $disabled_destinations ) ) && ! $render_guards['company_country_scope'] ) {
			$warnings[] = 'activation_flags_present_without_company_country_scope_guard';
		}

		$alerts = $toggles['enable_alerts']
			? self::build_alerts( $options, $disabled_services, $disabled_destinations, $je_pages, $render_guards )
			: array();
		$alert_summary = self::summarize_alerts( $alerts );

		$alert_buckets = self::bucket_alerts( $alerts );
		$snapshot = array(
			'contract'              => 'mad4b.activation-policy-audit.v1',
			'authorizing'           => false,
			'read_only'             => true,
			'options'               => $options,
			'disabled_services'     => $disabled_services,
			'disabled_destinations' => $disabled_destinations,
			'jetengine_pages_count' => count( $je_pages ),
			'jetengine_pages'       => $je_pages,
			'post_condition_meta_keys'     => self::POST_CONDITION_META_KEYS,
			'term_condition_meta_keys'     => self::TERM_CONDITION_META_KEYS,
			'elementor_template_meta_keys' => self::ELEMENTOR_TEMPLATE_META_KEYS,
			'elementor_status'             => self::collect_elementor_status(),
			'wpml_status'                  => self::collect_wpml_status(),
			'provider_options'             => self::collect_provider_options(),
			'plugin_provider_inventory'    => self::collect_plugin_provider_inventory(),
			'all_active_plugins_count'     => count( $all_plugins = $toggles['enable_dynamic_discovery'] ? self::discover_all_active_plugins() : array() ),
			'all_active_plugins'           => $all_plugins,
			'dynamic_non_secret_options'   => $toggles['enable_dynamic_discovery'] ? self::discover_non_secret_option_keys() : array(),
			'registered_post_types'        => function_exists( 'get_post_types' ) ? array_values( get_post_types( array(), 'names' ) ) : array(),
			'registered_taxonomies'        => function_exists( 'get_taxonomies' ) ? array_values( get_taxonomies( array(), 'names' ) ) : array(),
			'condition_key_audit'      => self::audit_condition_meta_counts(),
			'channel_policy_audit'     => self::audit_channel_mode_conflicts(),
			'render_guards'            => $render_guards,
			'warnings'                 => $warnings,
			'alerts'                   => $alerts,
			'alert_summary'            => $alert_summary,
			'alert_taxonomy_buckets'   => $alert_buckets,
			'governance'               => array(
				'production_policy'           => 'deny',
				'owner_attestation_required'  => true,
				'allow_production_write'      => false,
				'environment'                 => self::detect_environment(),
				'staging_remediation_allowed' => self::staging_remediation_allowed(),
				'toggles'                     => $toggles,
			),
			'extensibility_filters'    => array(
				'mad4b/activation_policy/toggles',
				'mad4b/activation_policy/core_options',
				'mad4b/activation_policy/post_condition_meta_keys',
				'mad4b/activation_policy/term_condition_meta_keys',
				'mad4b/activation_policy/alerts',
				'mad4b/activation_policy/snapshot',
			),
		);
		if ( function_exists( 'apply_filters' ) ) {
			$snapshot = apply_filters( 'mad4b/activation_policy/snapshot', $snapshot );
		}
		return ! empty( $args ) ? self::filter_snapshot( $snapshot, $args ) : $snapshot;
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
			'keys'       => is_array( $value ) ? array_map( 'strval', array_keys( $value ) ) : array(),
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
		if ( empty( $render_guards['jetengine_query_hook'] ) ) {
			$alerts[] = array(
				'id'          => 'query.jetengine_after_setup_hook_missing',
				'severity'    => 'warning',
				'category'    => 'query_condition_gate',
				'surfaces'    => array( 'queries', 'listings', 'filters' ),
				'keys'        => array( 'jet-engine/query-builder/query/after-query-setup' ),
				'message'     => 'No active listener on jet-engine/query-builder/query/after-query-setup; Query Builder listings may bypass site condition filters.',
				'remediation' => 'Verify mad4b-render-query-governor hooks into jet-engine/query-builder/query/after-query-setup.',
			);
		}
		$el_status = self::collect_elementor_status();
		if ( empty( $el_status['active_kit_id'] ) ) {
			$alerts[] = array(
				'id'          => 'elementor.active_kit_missing',
				'severity'    => 'warning',
				'category'    => 'elementor_theme_builder',
				'surfaces'    => array( 'header_nav', 'widgets', 'listings' ),
				'keys'        => array( 'elementor_active_kit' ),
				'message'     => 'elementor_active_kit is missing or zero; global styles and widget bindings may drift.',
				'remediation' => 'Verify active Elementor Kit ID on the target site.',
			);
		}
		if ( empty( $el_status['theme_builder_conditions_present'] ) ) {
			$alerts[] = array(
				'id'          => 'elementor.theme_builder_conditions_missing',
				'severity'    => 'warning',
				'category'    => 'elementor_theme_builder',
				'surfaces'    => array( 'header_nav', 'widgets', 'templates' ),
				'keys'        => array( 'elementor_pro_theme_builder_conditions', '_elementor_conditions' ),
				'message'     => 'elementor_pro_theme_builder_conditions option is missing or empty; header/footer/single display rules may be unverified.',
				'remediation' => 'Inspect Theme Builder templates and _elementor_conditions meta across all active languages.',
			);
		}
		$wpml_status = self::collect_wpml_status();
		if ( ! empty( $wpml_status['settings_present'] ) && empty( $wpml_status['active_languages'] ) ) {
			$alerts[] = array(
				'id'          => 'wpml.active_languages_empty',
				'severity'    => 'warning',
				'category'    => 'wpml_multilingual',
				'surfaces'    => array( 'header_nav', 'queries', 'listings', 'filters', 'templates' ),
				'keys'        => array( 'icl_sitepress_settings' ),
				'message'     => 'icl_sitepress_settings is present but active_languages is empty; language-scoped caches and template bindings cannot be validated.',
				'remediation' => 'Verify WPML active_languages configuration and icl_sitepress_settings integrity.',
			);
		}
		$providers = self::collect_plugin_provider_inventory();
		foreach ( array( 'mad4b_platform', 'mad4b_commerce', 'dfsb', 'jet_engine', 'elementor' ) as $req_provider ) {
			if ( empty( $providers[ $req_provider ]['detected'] ) ) {
				$alerts[] = array(
					'id'          => 'provider.not_detected.' . $req_provider,
					'severity'    => in_array( $req_provider, array( 'mad4b_platform', 'jet_engine' ), true ) ? 'critical' : 'warning',
					'category'    => 'plugin_provider_awareness',
					'surfaces'    => array( 'runtime', 'widgets', 'queries', 'listings', 'filters' ),
					'keys'        => array( $req_provider ),
					'message'     => 'Expected plugin/provider runtime not detected: ' . $req_provider,
					'remediation' => 'Verify active_plugins and plugin bootstrap for ' . $req_provider,
				);
			}
		}
		$key_audit = self::audit_condition_meta_counts();
		if ( ! empty( $key_audit['available'] ) ) {
			foreach ( array( '_booking_experience_qa_pricing_fixture', '_mad4b_is_test_data' ) as $test_key ) {
				$cnt = isset( $key_audit['post_meta'][ $test_key ] ) ? (int) $key_audit['post_meta'][ $test_key ] : 0;
				if ( $cnt > 0 ) {
					$alerts[] = array(
						'id'          => 'data.test_fixture_meta_present.' . ltrim( $test_key, '_' ),
						'severity'    => 'critical',
						'category'    => 'test_data_leak',
						'surfaces'    => array( 'pricing', 'listings', 'queries' ),
						'keys'        => array( $test_key ),
						'count'       => $cnt,
						'message'     => "Detected {$cnt} postmeta row(s) flagged with {$test_key}.",
						'remediation' => 'Ensure test/QA fixture rows are excluded from public queries and pricing feeds.',
					);
				}
			}
		}
		$channel_audit = self::audit_channel_mode_conflicts();
		if ( empty( $channel_audit['commerce_runtime_enabled'] ) ) {
			$alerts[] = array(
				'id'       => 'guard.commerce_runtime_disabled',
				'severity' => 'critical',
				'category' => 'render_guard',
				'surfaces' => array( 'header', 'top_bar', 'hero_tabs', 'search', 'archive' ),
				'message'  => 'MAD4B_COMMERCE_RUNTIME_ENABLED is not true; 098-service-visibility-elementor.php guards return early.',
			);
		}
		foreach ( $channel_audit['fallback_services'] as $svc ) {
			$alerts[] = array(
				'id'       => 'policy.channel_mode_fallback.' . $svc,
				'severity' => 'warning',
				'category' => 'service_channel',
				'surfaces' => array( 'header', 'hero_tabs', 'search', 'archive' ),
				'message'  => 'Service is in legacy active_services without explicit ' . $svc . '_channel_mode.',
			);
		}
		foreach ( $channel_audit['discovery_conflicts'] as $svc ) {
			$alerts[] = array(
				'id'       => 'policy.discovery_surface_conflict.' . $svc,
				'severity' => 'warning',
				'category' => 'service_channel',
				'surfaces' => array( 'hero_tabs', 'search', 'archive' ),
				'message'  => 'Service appears in discovery_surfaces while channel mode is not standalone_and_tour.',
			);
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

	/**
	 * Read-only counts for sensitive post/term condition keys (skipped when $wpdb is unavailable).
	 *
	 * @return array<string,mixed>
	 */
	public static function audit_condition_meta_counts() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return array( 'available' => false, 'post_meta' => array(), 'term_meta' => array() );
		}
		$pm_placeholders = implode( ',', array_fill( 0, count( self::POST_CONDITION_META_KEYS ), '%s' ) );
		$tm_placeholders = implode( ',', array_fill( 0, count( self::TERM_CONDITION_META_KEYS ), '%s' ) );
		$pm_rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, COUNT(*) AS cnt FROM {$wpdb->postmeta} WHERE meta_key IN ($pm_placeholders) GROUP BY meta_key", ...self::POST_CONDITION_META_KEYS ), 'ARRAY_A' );
		$tm_rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, COUNT(*) AS cnt FROM {$wpdb->termmeta} WHERE meta_key IN ($tm_placeholders) GROUP BY meta_key", ...self::TERM_CONDITION_META_KEYS ), 'ARRAY_A' );
		$pm = array();
		foreach ( (array) $pm_rows as $r ) { $pm[ (string) $r['meta_key'] ] = (int) $r['cnt']; }
		$tm = array();
		foreach ( (array) $tm_rows as $r ) { $tm[ (string) $r['meta_key'] ] = (int) $r['cnt']; }
		return array( 'available' => true, 'post_meta' => $pm, 'term_meta' => $tm );
	}

	/**
	 * Read-only Elementor Theme Builder status.
	 *
	 * @return array<string,mixed>
	 */
	public static function collect_elementor_status() {
		$kit = function_exists( 'get_option' ) ? (int) get_option( 'elementor_active_kit', 0 ) : 0;
		$tb  = function_exists( 'get_option' ) ? get_option( 'elementor_pro_theme_builder_conditions', null ) : null;
		return array(
			'active_kit_id'                    => $kit,
			'theme_builder_conditions_present' => is_array( $tb ) && ! empty( $tb ),
			'theme_builder_locations'          => is_array( $tb ) ? array_map( 'strval', array_keys( $tb ) ) : array(),
		);
	}

	/**
	 * Read-only WPML configuration status.
	 *
	 * @return array<string,mixed>
	 */
	public static function collect_wpml_status() {
		$settings = function_exists( 'get_option' ) ? get_option( 'icl_sitepress_settings', null ) : null;
		$langs    = array();
		$default  = '';
		if ( is_array( $settings ) ) {
			if ( isset( $settings['active_languages'] ) && is_array( $settings['active_languages'] ) ) {
				$langs = array_values( array_map( 'strval', $settings['active_languages'] ) );
			}
			if ( isset( $settings['default_language'] ) ) {
				$default = (string) $settings['default_language'];
			}
		}
		return array(
			'settings_present'    => is_array( $settings ),
			'default_language'    => $default,
			'active_languages'    => $langs,
			'wpml_filter_present' => function_exists( 'has_filter' ) && (bool) has_filter( 'wpml_current_language' ),
		);
	}

	/**
	 * Read-only presence & digest summary of plugin/provider configuration options (no secret values returned).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function collect_provider_options() {
		$out = array();
		foreach ( self::PROVIDER_OPTIONS as $key ) {
			$raw = function_exists( 'get_option' ) ? get_option( $key, null ) : null;
			$out[ $key ] = self::summarize_option( $raw );
		}
		return $out;
	}

	/**
	 * Read-only detection of first-party MAD4B plugins and core third-party providers.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function collect_plugin_provider_inventory() {
		return array(
			'mad4b_scp'         => array( 'detected' => defined( 'MAD4B_SCP_VERSION' ), 'version' => defined( 'MAD4B_SCP_VERSION' ) ? (string) MAD4B_SCP_VERSION : '' ),
			'mad4b_platform'    => array( 'detected' => class_exists( 'MAD4B_Platform' ), 'version' => class_exists( 'MAD4B_Platform' ) && defined( 'MAD4B_Platform::VERSION' ) ? (string) MAD4B_Platform::VERSION : '' ),
			'mad4b_commerce'    => array( 'detected' => defined( 'MAD4B_COMMERCE_VERSION' ) || class_exists( 'MAD4B_Commerce' ), 'version' => defined( 'MAD4B_COMMERCE_VERSION' ) ? (string) MAD4B_COMMERCE_VERSION : '' ),
			'mad4b_jetengine'   => array( 'detected' => defined( 'MAD4B_JETENGINE_VERSION' ) || class_exists( 'MAD4B_JetEngine' ), 'version' => defined( 'MAD4B_JETENGINE_VERSION' ) ? (string) MAD4B_JETENGINE_VERSION : '' ),
			'dfsb'              => array( 'detected' => defined( 'DFSB_VERSION' ) || class_exists( 'DFSB_Plugin' ), 'version' => defined( 'DFSB_VERSION' ) ? (string) DFSB_VERSION : '' ),
			'jet_engine'        => array( 'detected' => function_exists( 'jet_engine' ), 'version' => defined( 'JET_ENGINE_VERSION' ) ? (string) JET_ENGINE_VERSION : '' ),
			'jet_smart_filters' => array( 'detected' => function_exists( 'jet_smart_filters' ) || defined( 'JET_SMART_FILTERS_VERSION' ), 'version' => defined( 'JET_SMART_FILTERS_VERSION' ) ? (string) JET_SMART_FILTERS_VERSION : '' ),
			'elementor'         => array( 'detected' => defined( 'ELEMENTOR_VERSION' ), 'version' => defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '' ),
			'elementor_pro'     => array( 'detected' => defined( 'ELEMENTOR_PRO_VERSION' ), 'version' => defined( 'ELEMENTOR_PRO_VERSION' ) ? (string) ELEMENTOR_PRO_VERSION : '' ),
			'woocommerce'       => array( 'detected' => class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ), 'version' => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '' ),
			'wpml'              => array( 'detected' => defined( 'ICL_SITEPRESS_VERSION' ) || ( function_exists( 'has_filter' ) && (bool) has_filter( 'wpml_current_language' ) ), 'version' => defined( 'ICL_SITEPRESS_VERSION' ) ? (string) ICL_SITEPRESS_VERSION : '' ),
			'litespeed_cache'   => array( 'detected' => defined( 'LSCWP_V' ), 'version' => defined( 'LSCWP_V' ) ? (string) LSCWP_V : '' ),
			'redis_object'      => array( 'detected' => defined( 'WP_REDIS_VERSION' ), 'version' => defined( 'WP_REDIS_VERSION' ) ? (string) WP_REDIS_VERSION : '' ),
			'rank_math'         => array( 'detected' => defined( 'RANK_MATH_VERSION' ), 'version' => defined( 'RANK_MATH_VERSION' ) ? (string) RANK_MATH_VERSION : '' ),
			'fluent_forms'      => array( 'detected' => defined( 'FLUENTFORM_VERSION' ), 'version' => defined( 'FLUENTFORM_VERSION' ) ? (string) FLUENTFORM_VERSION : '' ),
		);
	}

	/**
	 * Dynamically discover ALL active plugins on the site (single-site + multisite network-active).
	 * Never limited to a hardcoded provider allowlist; returns metadata only (no secrets).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function discover_all_active_plugins() {
		$single = function_exists( 'get_option' ) ? (array) get_option( 'active_plugins', array() ) : array();
		$net    = function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' )
			? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
			: array();
		$all_files = array_values( array_unique( array_filter( array_merge( $single, $net ), 'is_string' ) ) );
		sort( $all_files );

		$plugin_dir = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '';
		$out = array();
		foreach ( $all_files as $file ) {
			$slug = strpos( $file, '/' ) !== false ? dirname( $file ) : basename( $file, '.php' );
			$name = $slug;
			$ver  = '';
			$full = ( '' !== $plugin_dir ) ? $plugin_dir . '/' . $file : '';
			if ( '' !== $full && is_file( $full ) && function_exists( 'get_file_data' ) ) {
				$hdr = get_file_data( $full, array( 'Name' => 'Plugin Name', 'Version' => 'Version' ) );
				if ( ! empty( $hdr['Name'] ) ) {
					$name = (string) $hdr['Name'];
				}
				if ( ! empty( $hdr['Version'] ) ) {
					$ver = (string) $hdr['Version'];
				}
			}
			$out[] = array(
				'file'           => $file,
				'slug'           => $slug,
				'name'           => $name,
				'version'        => $ver,
				'network_active' => in_array( $file, $net, true ),
				'is_mad4b'       => ( 0 === strpos( $slug, 'mad4b-' ) || 'dynamic-filter-seo-bridge' === $slug ),
			);
		}
		return $out;
	}

	/**
	 * Dynamically discover non-secret option names across the site (no values returned, no fixed list cap).
	 * Secret-like names (*secret*, *token*, *key*, *pass*, *auth*, *cred*, *salt*, *nonce*, *private*, *oauth*) are excluded.
	 *
	 * @return array<string,mixed>
	 */
	public static function discover_non_secret_option_keys() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return array( 'available' => false, 'count' => 0, 'option_names' => array() );
		}
		$rows = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name NOT LIKE '\_transient\_%' AND option_name NOT LIKE '\_site\_transient\_%' ORDER BY option_name ASC" );
		$filtered = array();
		foreach ( (array) $rows as $name ) {
			if ( ! is_string( $name ) || '' === $name ) {
				continue;
			}
			if ( self::is_secret_like_option_name( $name ) ) {
				continue;
			}
			$filtered[] = $name;
		}
		return array( 'available' => true, 'count' => count( $filtered ), 'option_names' => $filtered );
	}

	/**
	 * True when an option name resembles credentials, secrets, tokens, or auth keys.
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function is_secret_like_option_name( $name ) {
		return (bool) preg_match( '/(secret|token|api[_-]?key|private[_-]?key|password|passwd|auth|credential|salt|nonce|oauth|hmac|signing)/i', (string) $name );
	}

	/**
	 * Dynamic alert classification buckets by severity, surface, and category for scalable UI/automation.
	 *
	 * @param array<int,array<string,mixed>> $alerts
	 * @return array<string,array<string,int>>
	 */
	public static function bucket_alerts( $alerts ) {
		$by_sev = array();
		$by_cat = array();
		$by_sur = array();
		foreach ( $alerts as $a ) {
			$sev = isset( $a['severity'] ) ? (string) $a['severity'] : 'info';
			$cat = isset( $a['category'] ) ? (string) $a['category'] : 'general';
			$by_sev[ $sev ] = ( $by_sev[ $sev ] ?? 0 ) + 1;
			$by_cat[ $cat ] = ( $by_cat[ $cat ] ?? 0 ) + 1;
			foreach ( (array) ( $a['surfaces'] ?? array() ) as $s ) {
				$sk = (string) $s;
				$by_sur[ $sk ] = ( $by_sur[ $sk ] ?? 0 ) + 1;
			}
		}
		ksort( $by_sev );
		ksort( $by_cat );
		ksort( $by_sur );
		return array( 'by_severity' => $by_sev, 'by_category' => $by_cat, 'by_surface' => $by_sur );
	}

	/**
	 * Filter an audit snapshot dynamically by severity, surface, category, section, or search term.
	 *
	 * @param array<string,mixed> $snapshot
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function filter_snapshot( $snapshot, $args ) {
		$severity = isset( $args['severity'] ) ? strtolower( trim( (string) $args['severity'] ) ) : '';
		$surface  = isset( $args['surface'] ) ? strtolower( trim( (string) $args['surface'] ) ) : '';
		$category = isset( $args['category'] ) ? strtolower( trim( (string) $args['category'] ) ) : '';
		$section  = isset( $args['section'] ) ? trim( (string) $args['section'] ) : '';
		$search   = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';

		if ( isset( $snapshot['alerts'] ) && is_array( $snapshot['alerts'] ) && ( $severity || $surface || $category || $search ) ) {
			$filtered = array();
			foreach ( $snapshot['alerts'] as $a ) {
				if ( $severity && strtolower( (string) ( $a['severity'] ?? '' ) ) !== $severity ) { continue; }
				if ( $category && strtolower( (string) ( $a['category'] ?? '' ) ) !== $category ) { continue; }
				if ( $surface ) {
					$surfaces = array_map( 'strtolower', array_map( 'strval', (array) ( $a['surfaces'] ?? array() ) ) );
					if ( ! in_array( $surface, $surfaces, true ) ) { continue; }
				}
				if ( $search ) {
					$hay = strtolower( (string) ( $a['id'] ?? '' ) . ' ' . (string) ( $a['message'] ?? '' ) );
					if ( strpos( $hay, $search ) === false ) { continue; }
				}
				$filtered[] = $a;
			}
			$snapshot['alerts']                 = $filtered;
			$snapshot['alert_summary']          = self::summarize_alerts( $filtered );
			$snapshot['alert_taxonomy_buckets'] = self::bucket_alerts( $filtered );
		}

		if ( $section && isset( $snapshot[ $section ] ) ) {
			return array(
				'contract' => $snapshot['contract'],
				'section'  => $section,
				'data'     => $snapshot[ $section ],
			);
		}
		return $snapshot;
	}

	/**
	 * Resolve optional toggles (read-only defaults; production write is hard-locked false).
	 *
	 * @return array<string,bool>
	 */
	public static function get_toggles() {
		$stored = function_exists( 'get_option' ) ? get_option( self::TOGGLES_OPTION, array() ) : array();
		$merged = self::DEFAULT_TOGGLES;
		if ( is_array( $stored ) ) {
			foreach ( self::DEFAULT_TOGGLES as $k => $default ) {
				if ( array_key_exists( $k, $stored ) ) {
					$merged[ $k ] = (bool) $stored[ $k ];
				}
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'mad4b/activation_policy/toggles', $merged );
			if ( is_array( $filtered ) ) {
				foreach ( self::DEFAULT_TOGGLES as $k => $default ) {
					if ( array_key_exists( $k, $filtered ) ) {
						$merged[ $k ] = (bool) $filtered[ $k ];
					}
				}
			}
		}
		// Hard-locked non-overridable guardrails.
		$merged['allow_production_write'] = false;
		return $merged;
	}

	public static function detect_environment() {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$env = strtolower( trim( (string) wp_get_environment_type() ) );
			if ( $env !== '' ) {
				return $env;
			}
		}
		return 'production';
	}

	public static function is_production_environment() {
		$env = self::detect_environment();
		return ! in_array( $env, array( 'staging', 'development', 'local' ), true );
	}

	/**
	 * Generalized, fail-closed remediation gate usable across ANY environment.
	 * Production ALWAYS requires explicit owner attestation matching plan_sha256.
	 *
	 * @param string               $plan_sha256
	 * @param array<string,mixed>  $args
	 * @return array<string,mixed>
	 */
	public static function evaluate_execution_gate( $plan_sha256 = '', $args = array() ) {
		$env      = isset( $args['environment'] ) && is_string( $args['environment'] ) && $args['environment'] !== ''
			? strtolower( trim( $args['environment'] ) )
			: self::detect_environment();
		$is_prod  = ! in_array( $env, array( 'staging', 'development', 'local' ), true );
		$toggles  = self::get_toggles();
		$toggle_ok = $is_prod
			? ( ! empty( $toggles['enable_production_remediation'] ) || ! empty( $toggles['enable_remediation_any_env'] ) )
			: ( ! empty( $toggles['enable_staging_remediation'] ) || ! empty( $toggles['enable_remediation_any_env'] ) );

		$attest_required = $is_prod;
		$attest_given    = isset( $args['owner_attestation_sha256'] ) ? strtolower( trim( (string) $args['owner_attestation_sha256'] ) ) : '';
		$attest_ok       = ! $attest_required || ( $plan_sha256 !== '' && hash_equals( strtolower( (string) $plan_sha256 ), $attest_given ) );

		$allowed = $toggle_ok && $attest_ok;
		$reason  = '';
		if ( ! $toggle_ok ) {
			$reason = $is_prod ? 'production_remediation_toggle_disabled' : 'remediation_toggle_disabled';
		} elseif ( ! $attest_ok ) {
			$reason = 'production_denied_owner_attestation_required';
		}

		return array(
			'environment'                => $env,
			'is_production'              => $is_prod,
			'production_policy'          => 'deny',
			'owner_attestation_required' => $attest_required,
			'owner_attestation_verified' => $attest_required ? $attest_ok : null,
			'apply_allowed'              => $allowed,
			'blocked_reason'             => $reason,
			'plan_sha256'                => (string) $plan_sha256,
		);
	}

	public static function staging_remediation_allowed() {
		$gate = self::evaluate_execution_gate( '', array( 'environment' => self::detect_environment() ) );
		return ! $gate['is_production'] && ! empty( $gate['apply_allowed'] );
	}

	/**
	 * Compare a current snapshot against a baseline snapshot.
	 *
	 * @param array<string,mixed> $current
	 * @param array<string,mixed> $baseline
	 * @return array<string,mixed>
	 */
	public static function diff_snapshots( $current, $baseline ) {
		$opt_drift = array();
		$cur_opts  = isset( $current['options'] ) && is_array( $current['options'] ) ? $current['options'] : array();
		$base_opts = isset( $baseline['options'] ) && is_array( $baseline['options'] ) ? $baseline['options'] : array();
		$keys      = array_unique( array_merge( array_keys( $cur_opts ), array_keys( $base_opts ) ) );
		sort( $keys );
		foreach ( $keys as $k ) {
			$c_sha = (string) ( $cur_opts[ $k ]['sha256'] ?? '' );
			$b_sha = (string) ( $base_opts[ $k ]['sha256'] ?? '' );
			if ( $c_sha !== $b_sha ) {
				$opt_drift[] = array(
					'key'             => $k,
					'status'          => ! isset( $cur_opts[ $k ]['present'] ) || ! $cur_opts[ $k ]['present'] ? 'missing' : 'changed',
					'expected_sha256' => $c_sha,
					'target_sha256'   => $b_sha,
				);
			}
		}

		$cur_svc  = array_map( 'strval', (array) ( $current['disabled_services'] ?? array() ) );
		$base_svc = array_map( 'strval', (array) ( $baseline['disabled_services'] ?? array() ) );
		$cur_dst  = array_map( 'strval', (array) ( $current['disabled_destinations'] ?? array() ) );
		$base_dst = array_map( 'strval', (array) ( $baseline['disabled_destinations'] ?? array() ) );

		$regressed = array();
		$cur_g     = (array) ( $current['render_guards'] ?? array() );
		$base_g    = (array) ( $baseline['render_guards'] ?? array() );
		foreach ( $base_g as $gk => $gv ) {
			if ( $gv && empty( $cur_g[ $gk ] ) ) {
				$regressed[] = (string) $gk;
			}
		}

		$svc_added   = array_values( array_diff( $cur_svc, $base_svc ) );
		$svc_removed = array_values( array_diff( $base_svc, $cur_svc ) );
		$dst_added   = array_values( array_diff( $cur_dst, $base_dst ) );
		$dst_removed = array_values( array_diff( $base_dst, $cur_dst ) );
		$drift_count = count( $opt_drift ) + count( $svc_added ) + count( $svc_removed ) + count( $dst_added ) + count( $dst_removed ) + count( $regressed );

		return array(
			'has_drift'             => $drift_count > 0,
			'drift_count'           => $drift_count,
			'option_drift'          => $opt_drift,
			'disabled_services'     => array( 'added' => $svc_added, 'removed' => $svc_removed ),
			'disabled_destinations' => array( 'added' => $dst_added, 'removed' => $dst_removed ),
			'regressed_guards'      => $regressed,
		);
	}

	/**
	 * Build a fail-closed, Staging-only CAS dry-run remediation plan.
	 *
	 * @param array<string,mixed> $diff
	 * @return array<string,mixed>
	 */
	public static function build_remediation_plan( $diff, $args = array() ) {
		$actions = array();
		foreach ( (array) ( $diff['option_drift'] ?? array() ) as $item ) {
			$actions[] = array(
				'action'          => 'cas_sync_option',
				'key'             => (string) ( $item['key'] ?? '' ),
				'expected_sha256' => (string) ( $item['expected_sha256'] ?? '' ),
				'target_sha256'   => (string) ( $item['target_sha256'] ?? '' ),
				'requires_cas'    => true,
			);
		}
		foreach ( (array) ( $diff['disabled_services']['added'] ?? array() ) as $svc ) {
			$actions[] = array( 'action' => 'review_service_flag', 'key' => (string) $svc, 'change' => 'added', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_services']['removed'] ?? array() ) as $svc ) {
			$actions[] = array( 'action' => 'review_service_flag', 'key' => (string) $svc, 'change' => 'removed', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_destinations']['added'] ?? array() ) as $dst ) {
			$actions[] = array( 'action' => 'review_destination_flag', 'key' => (string) $dst, 'change' => 'added', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_destinations']['removed'] ?? array() ) as $dst ) {
			$actions[] = array( 'action' => 'review_destination_flag', 'key' => (string) $dst, 'change' => 'removed', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['regressed_guards'] ?? array() ) as $guard ) {
			$actions[] = array( 'action' => 'verify_render_guard', 'key' => (string) $guard, 'requires_cas' => false );
		}

		$plan_sha256 = hash( 'sha256', (string) json_encode( $actions ) );
		$gate        = self::evaluate_execution_gate( $plan_sha256, is_array( $args ) ? $args : array() );

		return array(
			'mode'                       => 'dry_run',
			'production_policy'          => $gate['production_policy'],
			'owner_attestation_required' => true,
			'owner_attestation_verified' => $gate['owner_attestation_verified'],
			'environment'                => $gate['environment'],
			'is_production'              => $gate['is_production'],
			'plan_sha256'                => $plan_sha256,
			'apply_allowed'              => $gate['apply_allowed'],
			'blocked_reason'             => $gate['blocked_reason'],
			'actions_count'              => count( $actions ),
			'actions'                    => $actions,
		);
	}

	public static function rest_diff( $request = null ) {
		$baseline = array();
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) && isset( $json['baseline'] ) && is_array( $json['baseline'] ) ) {
				$baseline = $json['baseline'];
			} elseif ( is_array( $json ) ) {
				$baseline = $json;
			}
		}
		$current = self::build_snapshot();
		$diff    = self::diff_snapshots( $current, $baseline );
		$payload = array(
			'contract' => 'mad4b.activation-policy-diff.v1',
			'diff'     => $diff,
			'plan'     => self::build_remediation_plan( $diff ),
		);
		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * WP-CLI: wp mad4b activation-policy audit [--severity=...] [--surface=...]
	 */
	public function audit( $args = array(), $assoc_args = array() ) {
		$snap = self::build_snapshot( is_array( $assoc_args ) ? $assoc_args : array() );
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::line( function_exists( 'wp_json_encode' ) ? wp_json_encode( $snap ) : json_encode( $snap ) );
		}
	}

	/**
	 * WP-CLI: wp mad4b activation-policy diff <baseline.json>
	 */
	public function diff( $args = array() ) {
		$file = isset( $args[0] ) ? (string) $args[0] : '';
		if ( $file === '' || ! is_readable( $file ) ) {
			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::error( 'Missing or unreadable baseline JSON file.' );
			}
			return;
		}
		$baseline = json_decode( (string) file_get_contents( $file ), true );
		if ( ! is_array( $baseline ) ) {
			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::error( 'Invalid baseline JSON.' );
			}
			return;
		}
		$diff    = self::diff_snapshots( self::build_snapshot(), $baseline );
		$payload = array(
			'contract' => 'mad4b.activation-policy-diff.v1',
			'diff'     => $diff,
			'plan'     => self::build_remediation_plan( $diff ),
		);
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::line( function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload ) );
		}
	}
	/**
	 * Read-only audit of channel mode fallback risks, discovery conflicts, and runtime guard flag.
	 *
	 * @return array<string,mixed>
	 */
	public static function audit_channel_mode_conflicts() {
		$settings = function_exists( 'get_option' ) ? get_option( 'service-activation', array() ) : array();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$owners = array(
			'tours'           => 'tour',
			'properties'      => 'property',
			'transportations' => 'transportation',
			'visas'           => 'visa',
		);
		$active_legacy = array_map( 'strval', (array) ( $settings['active_services'] ?? array() ) );
		$modes_map     = isset( $settings['service_channel_modes'] ) && is_array( $settings['service_channel_modes'] ) ? $settings['service_channel_modes'] : array();
		$surfaces      = array_map( 'strval', (array) ( $settings['discovery_surfaces'] ?? array() ) );

		$fallback  = array();
		$conflicts = array();
		$effective = array();
		foreach ( $owners as $owner => $surface_key ) {
			$direct = $settings[ $owner . '_channel_mode' ] ?? null;
			$mapped = $modes_map[ $owner ] ?? null;
			$has_explicit = ( is_string( $direct ) && $direct !== '' ) || ( is_string( $mapped ) && $mapped !== '' );
			if ( is_string( $direct ) && $direct !== '' ) {
				$mode = $direct;
			} elseif ( is_string( $mapped ) && $mapped !== '' ) {
				$mode = $mapped;
			} else {
				$mode = in_array( $owner, $active_legacy, true ) ? 'standalone_and_tour' : 'disabled';
			}
			$effective[ $owner ] = $mode;
			if ( ! $has_explicit && in_array( $owner, $active_legacy, true ) ) {
				$fallback[] = $owner;
			}
			if ( in_array( $surface_key, $surfaces, true ) && $mode !== 'standalone_and_tour' ) {
				$conflicts[] = $owner;
			}
		}

		return array(
			'commerce_runtime_enabled' => defined( 'MAD4B_COMMERCE_RUNTIME_ENABLED' ) && MAD4B_COMMERCE_RUNTIME_ENABLED,
			'effective_modes'          => $effective,
			'fallback_services'        => $fallback,
			'discovery_conflicts'      => $conflicts,
		);
	}

	/**
	 * Read-only scan of Elementor data nodes for nested-tabs items missing service_visibility_key.
	 *
	 * @param array<int,mixed> $nodes
	 * @return array<string,mixed>
	 */
	public static function audit_nested_tabs_visibility_gaps( $nodes ) {
		$unscoped = array();
		$walk     = static function ( $items ) use ( &$walk, &$unscoped ) {
			if ( ! is_array( $items ) ) {
				return;
			}
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( ( $item['widgetType'] ?? '' ) === 'nested-tabs' ) {
					$tabs = $item['settings']['tabs'] ?? array();
					if ( is_array( $tabs ) ) {
						foreach ( $tabs as $idx => $tab ) {
							if ( ! is_array( $tab ) ) {
								continue;
							}
							$key = trim( (string) ( $tab['service_visibility_key'] ?? '' ) );
							if ( $key === '' ) {
								$unscoped[] = array(
									'widget_id' => (string) ( $item['id'] ?? '' ),
									'tab_index' => (int) $idx,
									'tab_title' => (string) ( $tab['tab_title'] ?? '' ),
								);
							}
						}
					}
				}
				if ( isset( $item['elements'] ) && is_array( $item['elements'] ) ) {
					$walk( $item['elements'] );
				}
			}
		};
		$walk( $nodes );
		return array(
			'unscoped_tabs_count' => count( $unscoped ),
			'unscoped_tabs'       => $unscoped,
		);
	}

}
