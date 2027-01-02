<?php
/**
 * Plugin Name: MAD4B Site Control Plane
 * Plugin URI: https://github.com/mad4bdigital-ai/WordPress
 * Description: Governed WordPress Abilities and MCP control surfaces for site, content, plugins, filesystem, database, diagnostics, adapters, and breakglass recovery.
 * Version: 0.4.251
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * Author: MAD4B
 * License: GPL-2.0-or-later
 * Text Domain: mad4b-site-control-plane
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* MAD4B_TENANT_NATIVE_OWNERSHIP_BRIDGE */
foreach (['mad4b-commerce', 'mad4b-platform'] as $mad4b_owner_slug) {
    $mad4b_owner_dir = dirname(__DIR__) . '/' . $mad4b_owner_slug;
    foreach (['class-mad4b-native-migrated-mu-loader.php', 'class-mad4b-explicit-shim-registry.php'] as $mad4b_inc) {
        $mad4b_inc_path = $mad4b_owner_dir . '/includes/' . $mad4b_inc;
        if (is_file($mad4b_inc_path) && is_readable($mad4b_inc_path)) {
            require_once $mad4b_inc_path;
        }
    }
}
unset($mad4b_owner_slug, $mad4b_owner_dir, $mad4b_inc, $mad4b_inc_path);
// Always register the managed AI credential fence before the foreign REST
// zero-touch return. Missing/revoked enrollment must fail closed on every site.
require_once __DIR__ . '/includes/class-mad4b-scp-ai-only-early-auth-guard.php';
// PR813's early privacy fence must survive foreign REST/CLI zero-touch routes.
// Its source is already present; preserve all newer PR814 security hooks.
require_once __DIR__ . '/includes/class-mad4b-scp-private-operations-boundary.php';
// Register only original Fluent lifecycle callbacks, including portable sites.
require_once __DIR__ . '/bootstrap/mad4b-fluent-native-abilities.php';

// Request-local, O(1) bootstrap timing markers. No persistent cache, DB
// writes, user context, file hashing or authority changes. The registration
// and initialization phases are measured independently for MCP performance
// attribution; this does not claim to measure other plugins or proxy latency.
if ( ! defined( 'MAD4B_SCP_BOOT_START_AT' ) ) define( 'MAD4B_SCP_BOOT_START_AT', microtime( true ) );

define( 'MAD4B_SCP_VERSION', '0.4.251' );
define( 'MAD4B_SCP_FILE', __FILE__ );
define( 'MAD4B_SCP_DIR', plugin_dir_path( __FILE__ ) );
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-phase-diagnostics.php';
MAD4B_SCP_Runtime_Phase_Diagnostics::boot();
// Lightweight, source-verified JetEngine Tour Highlights consumer.
// Register before the optional fastpath return so Elementor/JetEngine AJAX works.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-tour-highlights-v1.php';
// Additive, bounded ID->Title/Name enricher for MAD4B REST/MCP responses.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-entity-label-enricher-v1.php';
define( 'MAD4B_SCP_BOOT_RUNTIME_FILE_SHA256', is_readable( __FILE__ ) ? hash_file( 'sha256', __FILE__ ) : '' );
$mad4b_scp_boot_provenance_path = MAD4B_SCP_DIR . 'MAD4B-BUILD-PROVENANCE.json';
define( 'MAD4B_SCP_BOOT_PROVENANCE_SHA256', is_readable( $mad4b_scp_boot_provenance_path ) ? hash_file( 'sha256', $mad4b_scp_boot_provenance_path ) : '' );
unset( $mad4b_scp_boot_provenance_path );
// Source-owned, context-scoped core Settings API compatibility. Prevents
// early REST discovery from re-authorizing non-editable General Settings.
if ( function_exists( 'is_admin' ) && is_admin() ) {
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-general-settings-contract.php';
}


// Keep this tiny lifecycle hook available even on the foreign REST kernel.
// Sender and notification consumer hooks must remain available in CRM/F Forms
// AJAX, cron and CLI contexts while foreign REST stays in the zero-touch kernel.
// Company-specific sender and email hooks are owned by the Company Management Add-on.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-catalog-lifecycle.php';
register_deactivation_hook( __FILE__, array( 'MAD4B_SCP_Catalog_Lifecycle', 'deactivate' ) );

// Passive WP-CLI Core inspection is not an MCP/Abilities request. Avoid
// loading the heavyweight Control Plane for exact, non-mutating CLI commands.
// Developer commands, CLI eval/scripts, unknown commands, HTTP and web traffic
// retain the unchanged full runtime and permission lifecycle.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wpcli-passive-gate.php';
    if ( MAD4B_SCP_WPCLI_Passive_Gate::allowed_request() ) {
        if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' ) ) {
            define( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON', 'wpcli_passive_core_read' );
        }
        return;
    }
}


// Plain GET/HEAD views of WordPress's native plugin-management screens
// must not parse hundreds of Control Plane modules or start any MAD4B
// schema, audit, key recovery, provider discovery or background convergence.
// Upload/install/update/activate/deactivate actions are NOT bypassed: they
// use update.php, a non-read method, or an explicit action and retain the
// normal activation/deactivation hook and all fail-closed write gates.
// Deactivation has already been registered above, so it remains callable.
$mad4b_native_plugin_page = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] )
    ? $GLOBALS['pagenow'] : '';
$mad4b_native_plugin_method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] )
    ? strtoupper( trim( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
// Presence alone excludes the read fastpath, including malformed array-valued
// actions. WordPress core owns dispatch; this gate must never reinterpret it.
$mad4b_native_plugin_has_action = array_key_exists( 'action', $_REQUEST );
if ( function_exists( 'is_admin' ) && is_admin()
    && ( ! defined( 'WP_CLI' ) || ! WP_CLI )
    && ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX )
    && in_array( $mad4b_native_plugin_page, array( 'plugin-install.php', 'plugins.php', 'update-core.php' ), true )
    && in_array( $mad4b_native_plugin_method, array( 'GET', 'HEAD' ), true )
    && ! $mad4b_native_plugin_has_action
) {
    if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' ) ) {
        define( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON', 'wordpress_plugin_management_read' );
    }
    // Keep navigation visible without loading the expensive Control Plane
    // runtime on native plugin-management GET/HEAD requests.
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-plugin-admin-menu.php';
    MAD4B_SCP_Native_Plugin_Admin_Menu::boot();
    // Register a source-only Plugins row review dialog before the fastpath return.
    // No network, grants or Control Plane runtime are booted on GET/HEAD.
    if ( 'plugins.php' === $mad4b_native_plugin_page ) {
        require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-update-popup.php';
        MAD4B_SCP_Plugin_Update_Popup::boot();
    }
    return;
}
unset( $mad4b_native_plugin_page, $mad4b_native_plugin_method, $mad4b_native_plugin_has_action );

/*
 * Early zero-touch kernel for unrelated REST/admin-AJAX requests.
 *
 * The full Control Plane is intentionally large and must not be parsed merely
 * because WordPress is serving WP Core, WPML, WooCommerce, Elementor or another
 * provider's REST/AJAX endpoint. Keep only Site Profile + request-scope so the
 * official MCP Adapter can still be disarmed on exact governed sites. MAD4B's
 * own REST/MCP surfaces always continue into the full bootstrap.
 */
$mad4b_scp_early_zero_touch_reason = '';
if ( ! ( defined( 'MAD4B_SCP_FORCE_FULL_BOOT' ) && true === constant( 'MAD4B_SCP_FORCE_FULL_BOOT' ) ) ) {
	$mad4b_scp_early_route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$mad4b_scp_early_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$mad4b_scp_early_rest_path = '';

	if ( '' !== trim( $mad4b_scp_early_route ) ) {
		$mad4b_scp_early_rest_path = '/' . ltrim( rtrim( $mad4b_scp_early_route, '/' ), '/' );
	} elseif ( '' !== $mad4b_scp_early_uri ) {
		$mad4b_scp_early_path = wp_parse_url( $mad4b_scp_early_uri, PHP_URL_PATH );
		if ( is_string( $mad4b_scp_early_path ) && '' !== $mad4b_scp_early_path ) {
			$mad4b_scp_early_path = '/' . ltrim( rawurldecode( $mad4b_scp_early_path ), '/' );
			$mad4b_scp_early_prefix = function_exists( 'rest_get_url_prefix' ) ? trim( (string) rest_get_url_prefix(), '/' ) : 'wp-json';
			$mad4b_scp_early_needle = '/' . $mad4b_scp_early_prefix . '/';
			$mad4b_scp_early_offset = strpos( $mad4b_scp_early_path, $mad4b_scp_early_needle );
			if ( false !== $mad4b_scp_early_offset ) {
				$mad4b_scp_early_rest_path = '/' . ltrim( substr( $mad4b_scp_early_path, $mad4b_scp_early_offset + strlen( $mad4b_scp_early_needle ) ), '/' );
				$mad4b_scp_early_rest_path = '/' . ltrim( rtrim( $mad4b_scp_early_rest_path, '/' ), '/' );
			}
		}
	}

	if ( '' !== $mad4b_scp_early_rest_path ) {
		$mad4b_scp_early_owned = 0 === strpos( $mad4b_scp_early_rest_path, '/mcp/mad4b-' )
			|| 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b/' )
            || 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-frontend-impact/v1/' )
            || 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-localization/v1/' )
            || 0 === strpos( $mad4b_scp_early_rest_path, '/mad4b-content-readiness/v1/' )
            || in_array($mad4b_scp_early_rest_path,array(
                    '/mad4b-local-ai/v1/context-review',
                    '/mad4b-local-ai/v1/domain-review'),true);
		// Unified Approval is a Local-only, source-bound MAD4B-owned REST surface.
		if ( function_exists('wp_get_environment_type') && 'local' === wp_get_environment_type()
		     && in_array( $mad4b_scp_early_rest_path, array(
		         '/mad4b-unified/v1/policy',
		         '/mad4b-unified/v1/gates/plan',
		         '/mad4b-unified/v1/reviews/open',
		         '/mad4b-unified/v1/reviews/ai',
		         '/mad4b-unified/v1/reviews/read',
		         '/mad4b-unified/v1/browser/plan',
		         '/mad4b-unified/v1/queue/gate',
		         '/mad4b-unified/v1/extensions',
		     ), true ) ) $mad4b_scp_early_owned = true;
		if ( ! $mad4b_scp_early_owned ) $mad4b_scp_early_zero_touch_reason = 'foreign_rest';
	} elseif ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		$mad4b_scp_early_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mad4b_scp_early_owned = 0 === strpos( $mad4b_scp_early_action, 'mad4b_' ) || 0 === strpos( $mad4b_scp_early_action, 'mad4b-' );
		if ( ! $mad4b_scp_early_owned ) $mad4b_scp_early_zero_touch_reason = 'foreign_admin_ajax';
	}
}

if ( '' !== $mad4b_scp_early_zero_touch_reason ) {
	if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' ) ) define( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON', $mad4b_scp_early_zero_touch_reason );
	require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-profile.php';
	require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-request-scope.php';
	MAD4B_SCP_MCP_Request_Scope::bootstrap();
	// Native WCML preference continuity without booting management surfaces.
	if ( 'foreign_admin_ajax' === $mad4b_scp_early_zero_touch_reason
		&& 'wcml_switch_currency' === $mad4b_scp_early_action ) {
		require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-profiles.php';
		require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-context.php';
		require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-preferences.php';
		add_action( 'wcml_switch_currency', array( 'MAD4B_SCP_Market_Preferences', 'native_wcml_manual' ), 10, 1 );
	}
	unset(
		$mad4b_scp_early_route,
		$mad4b_scp_early_uri,
		$mad4b_scp_early_rest_path,
		$mad4b_scp_early_path,
		$mad4b_scp_early_prefix,
		$mad4b_scp_early_needle,
		$mad4b_scp_early_offset,
		$mad4b_scp_early_owned,
		$mad4b_scp_early_action,
		$mad4b_scp_early_zero_touch_reason
	);
	return;
}
unset( $mad4b_scp_early_zero_touch_reason );

// Shared read-only viewport planner is required by public CSS consumers
// even when the lightweight public document kernel owns the request.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-browser-context-coverage.php';

// Request-aware public singular kernel. OFF by default and restricted to
// read-only, signed-site, cookie-free canonical routes; no authorization or
// public cache admission is created by this optional source module.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-public-document-kernel.php';
if ( MAD4B_SCP_Public_Document_Kernel::try_boot() ) {
    return;
}

// MAD4B R14: Anonymous frontend Bootstrap Split (kill-switch: mad4b_perf_scp_frontend_split_v1).
// Keeps only verified public runtime classes (market/currency, tour highlights, firecrawl proof)
// and skips heavy MCP/admin/audit/trace/alerts modules on anonymous GET/HEAD frontend requests.
if ( ! defined( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON' )
    && ( ! defined( 'WP_CLI' ) || ! WP_CLI )
    && ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX )
    && ( ! defined( 'DOING_CRON' ) || ! DOING_CRON )
    && ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST )
    && ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST )
    && ( ! function_exists( 'is_admin' ) || ! is_admin() )
    && empty( $_SERVER['HTTP_AUTHORIZATION'] )
    && empty( $_SERVER['HTTP_PHP_AUTH_USER'] )
    && empty( $_GET['elementor-preview'] )
    && empty( $_GET['preview'] )
    && empty( $_GET['mad4b_scp_trace'] )
    && in_array( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true )
    && ! preg_match( '#^/(?:[a-z]{2}(?:-[a-z]{2})?/)?(?:wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-json|oauth|\.well-known)(?:/|\?|$)#i', (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) )
    && ( ! function_exists( 'get_option' ) || (bool) get_option( 'mad4b_perf_scp_frontend_split_v1', true ) )
) {
    $mad4b_scp_is_logged_in = false;
    foreach ( array_keys( (array) ( $_COOKIE ?? array() ) ) as $mad4b_scp_ck ) {
        if ( preg_match( '/^wordpress_(?:logged_in_|sec_)/iD', (string) $mad4b_scp_ck ) ) {
            $mad4b_scp_is_logged_in = true;
            break;
        }
    }
    if ( ! $mad4b_scp_is_logged_in ) {
        define( 'MAD4B_SCP_EARLY_ZERO_TOUCH_REASON', 'anonymous_frontend_split_v1' );
        foreach ( array(
            'includes/class-mad4b-scp-site-profile.php',
            'includes/class-mad4b-scp-market-profiles.php',
            'includes/class-mad4b-scp-switcher-sources.php',
            'includes/class-mad4b-scp-market-context.php',
            'includes/class-mad4b-scp-market-preferences.php',
            'includes/class-mad4b-scp-tour-highlights-presentation-v1.php',
            'includes/class-mad4b-scp-firecrawl-enrollment-client.php',
        ) as $mad4b_scp_rel ) {
            $mad4b_scp_abs = MAD4B_SCP_DIR . $mad4b_scp_rel;
            if ( is_file( $mad4b_scp_abs ) ) {
                require_once $mad4b_scp_abs;
            }
        }
        if ( class_exists( 'MAD4B_SCP_Market_Context' ) && method_exists( 'MAD4B_SCP_Market_Context', 'boot' ) ) {
            MAD4B_SCP_Market_Context::boot();
        }
        if ( class_exists( 'MAD4B_SCP_Market_Preferences' ) && method_exists( 'MAD4B_SCP_Market_Preferences', 'boot' ) ) {
            MAD4B_SCP_Market_Preferences::boot();
        }
        if ( class_exists( 'MAD4B_Tour_Highlights_Presentation_V1' ) && method_exists( 'MAD4B_Tour_Highlights_Presentation_V1', 'register' ) ) {
            MAD4B_Tour_Highlights_Presentation_V1::register();
        }
        if ( class_exists( 'MAD4B_SCP_Firecrawl_Enrollment_Client' ) && method_exists( 'MAD4B_SCP_Firecrawl_Enrollment_Client', 'boot' ) ) {
            MAD4B_SCP_Firecrawl_Enrollment_Client::boot();
        }
        if ( ! headers_sent() ) {
            header( 'X-MAD4B-SCP-Boot: frontend-split-v1', true );
        }
        unset( $mad4b_scp_is_logged_in, $mad4b_scp_ck, $mad4b_scp_rel, $mad4b_scp_abs );
        return;
    }
    unset( $mad4b_scp_is_logged_in, $mad4b_scp_ck );
}

require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-route-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-workspace.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-guided-operator-experience.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-workspace.php';
MAD4B_SCP_Admin_Route_Registry::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-lifecycle-rest.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-profiles.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-switcher-sources.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-market-preferences.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-season-calendar.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-readiness-alerts.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-frontend-impact-priority.php';
// Passive observation is available in every environment; the existing
// preparation, capture and external delivery policy remains unchanged.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-readiness-event-automation.php';
add_action('wp_abilities_api_init',array('MAD4B_SCP_Readiness_Event_Automation','register_observation'),39);
// Readiness routes are registered across environments; each endpoint retains
// its existing capability checks and external-delivery policy.
{
	require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-readiness-integrations.php';
	require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-readiness-scopes.php';
	require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-readiness-preactivation.php';
}
// REV121: explicitly Staging-only Company Operations modules.
if ( class_exists('MAD4B_Company_Portfolio_Manager_V1', false)
    && MAD4B_Company_Portfolio_Manager_V1::staging() ) {
	// Company Management verifies enrolled identity and host-ledger authority.
	do_action('mad4b_scp_company_management_bootstrap');
}
// Company Operations Policy is available in every WordPress environment.
// The active Company Portfolio Manager owns its copy when installed. Otherwise,
// the site's Control Plane provides its native policy; never define the class twice.
// Company staff, migration, owner-activation and fixture modules stay independent.
if ( ! class_exists( 'MAD4B_SCP_Company_Operations_Policy', false ) ) {
    $mad4b_company_portfolio_active = in_array(
        'mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php',
        (array) get_option( 'active_plugins', array() ),
        true
    );
    $mad4b_company_policy_path = $mad4b_company_portfolio_active
        ? WP_PLUGIN_DIR . '/mad4b-company-portfolio-manager/includes/class-mad4b-scp-company-operations-policy.php'
        : MAD4B_SCP_DIR . 'includes/class-mad4b-scp-company-operations-policy.php';
    if ( is_readable( $mad4b_company_policy_path ) ) {
        require_once $mad4b_company_policy_path;
    }
    unset( $mad4b_company_portfolio_active, $mad4b_company_policy_path );
}
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-source-hub.php';
// Read-only JetEngine REST consumer governance; runtime admission requires server proofs.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-hub-jetengine-consumer-governance.php';
MAD4B_SCP_Hub_JetEngine_Consumer_Governance::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-public-holidays.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connection-identity-resolver.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connection-doctor.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-environment.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dfsb-environment-policy.php';
MAD4B_SCP_DFSB_Environment_Policy::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-maintenance-lease.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-post-update-continuation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-portable-readonly-connection.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dependency-manager.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-database-topology.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-database-failure-semantics.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-schema.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-persisted-contract-compatibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-generation-fence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-database-transaction-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-schema-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-durable-execution.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-network-operation-journal.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-canonicalization.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-time-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-entropy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operation-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-resource-constraint-set.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operation-journal.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-structural-redaction.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-evidence-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-metrics.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-observability.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-projection-hotset-recommender.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dynamic-ttl-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-semantic-diff.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dynamic-provider-contract.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-declarative-adapter-manifest.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wordpress-domain-coverage.php';
require_once MAD4B_SCP_DIR . 'includes/domains/class-mad4b-scp-domain-native-providers.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dynamic-recovery.php';
// Provider readiness is an independent read surface, not a Content Job dependency.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-provider-readiness-matrix.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-jobs.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-intent-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-artifacts.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-intelligence-pipeline.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-runtime-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-semantic-recipe.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-recipe-gap.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-intake-preview.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-evidence-preview.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-opportunity-preview.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-aci01-native-relation-audit.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dynamic-content-pipeline.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-gate-funnel.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-background-agent-admission.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-background-agent-dispatch.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-governed-draft.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-publication-verification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-pack.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-research-intelligence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-scrape-transfer.php';
MAD4B_SCP_Scrape_Transfer::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-guided-continuation.php';
MAD4B_SCP_Guided_Continuation::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-obstacle-resolution.php';
MAD4B_SCP_Runtime_Obstacle_Resolution::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-search-measurement.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-search-runtime-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-search-eligibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-search-evidence-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-account-budget-authority.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-search-decision-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-search-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-search-fault-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-bootstrap.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-doctor.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cli.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cli-execution-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cli-readiness.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-host-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-session-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-runner-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-sessions.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-operation-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-registered-write-admission.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-developer-authority-policy-v2.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-grant-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-attestation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-receipt-verifier.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-identifiers.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-identity-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-authority.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-abuse-budget.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-legacy-dispatch-migration.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-agent-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-authority-auto-reconciliation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-authority-reviews-bridge.php';
// Assistant read-only GA/GB bootstrap is a first-class plugin lifecycle contract,
// not a side effect of loading NHI Agent Registry. Hook registration precedes the
// native WordPress Abilities/Adapter lifecycle and never grants execution.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-planning.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-bootstrap-diagnostic.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-solution-discovery.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-solution-router.php';
// The capability atlas must be loaded before its lifecycle hook is registered.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-atlas.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-task-contract.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-task-journal-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-read-work-operations.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-assistant-operator-workspace.php';
MAD4B_SCP_Assistant_Planning::boot();
MAD4B_SCP_Assistant_Bootstrap_Diagnostic::boot();
MAD4B_SCP_Assistant_Convergence::boot();
MAD4B_SCP_Solution_Discovery::boot();
MAD4B_SCP_Capability_Atlas::boot();
MAD4B_SCP_Assistant_Solution_Router::boot();
MAD4B_SCP_Assistant_Operator_Workspace::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-governed-runtime-gates.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-policy.php';
// The VPS Local Client experiment is opt-in and *only* loads on a local,
// explicitly site-UUID-pinned installation. No Local Client UI, credential
// provisioning or local authority is exposed on Staging/Production.
if ( function_exists( 'wp_get_environment_type' )
    && 'local' === wp_get_environment_type()
    && defined( 'MAD4B_LOCAL_CLIENT_SITE_UUID' ) ) {
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-client.php';
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-client-admin.php';
}
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-passwordless-connection.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-local-document-normalizer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wordpress-media-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-source-pipeline.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connector-resilience.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-read-consistency.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-audit.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-contracts.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g4-provider-families.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g5-external-providers.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g5-growth-evidence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g5-provider-profiles.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g5-seo-provider-families.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g5-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-ai-workspace.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-knowledge-admission.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-provider-routing.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-retrieval-evaluation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-conversation-vault.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-durable-dag-evidence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g6-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-operations-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ownership-reconciliation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-operator-journal.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-host-readiness.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-update-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-action-center.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-read-surfaces.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-compensation-audit.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-release-acceptance-audit.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g7-workload-measurement.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-installed-artifact.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-compatibility-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-auto-reconcile-scenarios.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-automation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-test-attestation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-runtime-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-circuit-breaker.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-transport-eligibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-health-view.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-traits.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-execution-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-shadow-read.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-callback-order.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-governed-provider-plan.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-addon-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-data-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-data-governance-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-decommission-portability.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-decommission-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-portability-import.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-scheduler-admission.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-scheduler-backlog.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-impact-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-approval-impact-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-authorization-decision-graph.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-crypto-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-certification-pack-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-receipt.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-approval-tickets.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-budgets.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-provider-isolation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-request-scope.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-diagnostic-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-adapter-metadata-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-peer-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-store.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-oauth-autoconfig.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-server.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-chatgpt-oauth-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-consent-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-key-path-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-restore-epoch.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-init-lock.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-loopback-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-oauth-browser-canary.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-resource-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-chatgpt-auto-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-multi-authority-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-subject-user-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-application-password-agent-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-external-handshake-evidence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-frontend-origin-diagnostic.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-security-diagnostics.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-upload-execution-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-security-forensics.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-live-acceptance-observer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-preview-matrix.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-record.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-supply-provenance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-schema-migration.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-restore-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-capability-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g8-compatibility-fuzz.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-automation-slo.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-query-monitor-evidence-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-query-performance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-query-performance-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-core-web-vitals.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-live-acceptance-finalizer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-unchanged-attestation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-promotion-attestation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wpml-response-contract.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-external-wpml-acceptance-finalizer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-truth-projection.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-acceptance-provider-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-acceptance-planner.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-acceptance-verdict-reducer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-acceptance-runner.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-acceptance-core.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g9-read-surface.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-request-context-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-jwt-header-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-egress-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-outbound-budget-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-subject-gate.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-client-profile-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-protocol-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-client-compatibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-oauth-challenge-alignment.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-transport-context.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-transport-admission.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connection-status.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-authority.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-source-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-review-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-model-router.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-task-routing.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-core-ai-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-ai-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-ollama-ability.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-agent-grant-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-core-connector-vault.php';
MAD4B_SCP_Core_AI_Governance::boot();
MAD4B_SCP_Core_Connector_Vault::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-grant-mode.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-review-worker.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-domain-executors.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-native-owner-review.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-native-owner-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-source-repair.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-authority-setup-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-only-local-activation.php';
// MAD4B Control Plane Core: unified approval and background agent authorization (review-only).
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-approval-workflow.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-background-authorization.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-gate-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-approval-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-approval-extensions.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-approval-queue-bridge.php';
// REST/admin pilot is limited to the enrolled Local environment; no staging/production activation.
if (function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local') {
    add_action('plugins_loaded', array('MAD4B_SCP_Unified_Approval_Admin', 'boot'), 110);
}

require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-deployment-mode-resolver.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operational-scope-guard.php';
MAD4B_SCP_Deployment_Mode_Resolver::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-semantic-content-field-contracts.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ai-approval.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-google-drive-context.php';
// Staging-only governed pending Google OAuth revocation retry via discoverable Abilities.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-google-revocation-remote.php';
// Provider-neutral health, human OAuth handoff and approved refresh lifecycle.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-connection-center.php';
// Existing PR813 read-only Core-signed code inventory comparison; not a new
// publisher, broker, grant or certificate. Retain PR814 source review separately.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-company-code-reconciliation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-preflight.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-intelligence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-provider-gateway.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-brand-context-builder.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-brand-core-control-loop.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-compatibility-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-commit-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-policy-resolution.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-workstream-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-production-readiness-evaluator.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-controller.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-activation-policy-audit.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-provenance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-snapshot.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-rewrite.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-smoke.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-promotion-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ability-categories.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operator-control-center.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-request-generation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-error-contract-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-interaction-broker.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-settings-locator.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-interaction-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-authorization.php';
// The mutation execution-boundary filter must exist before any ability can be
// materialized. Nested write dispatch calls Ability::execute() directly, so
// permission callbacks alone are not a sufficient execution fence.
MAD4B_SCP_Authorization::boot();
MAD4B_SCP_Error_Contract_Registry::boot();
// Metadata-only, actor-bound adaptive recovery. No secret ingress or automatic write.
MAD4B_SCP_Adaptive_Interaction_Broker::boot();
MAD4B_SCP_Adaptive_Interaction_UI::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-fence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mutation-manager.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-postcondition-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-reversible-adapter-mutations.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-discovery.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-autopilot.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-functional-gap-evidence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-functional-gap-runtime-diagnostic.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-code-snippets-runtime-diagnostic.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-backend-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-runner-bridge.php';
MAD4B_SCP_Runtime_Backend_Registry::register_lifecycle();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-developer-host-capabilities.php';
MAD4B_SCP_Developer_Host_Capabilities::discovery_boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-developer-runtime.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-developer-workspace.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-transport-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-hybrid.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dependency-impact-graph.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operation-registry.php';
// Source-only bounded catalog review; never installs or activates a Provider.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-source-release-review.php';
// Preserve historical Host ticket validation and deny-only Ability; no execution authority.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-host-source-release-review.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-semantic-intent-router.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operation-pipeline.php';
// Company-specific inventory/readback abilities are owned by the Company Management Add-on.

require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-transaction.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cross-plugin-deployment.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cross-plugin-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operation-resume.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-state-view.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-activation-state.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wordpress-lifecycle-migration-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin-package.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-plugin-update.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-self-update.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-selected-head-update.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wordpress-native-opt-in.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-release-set.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-workflow-providers.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operating-model.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-governed-ability-overrides.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-abilities.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-distributed-lock.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-catalog-table-backend.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-catalog-backend-controller.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ability-contract-inspector.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-descriptor-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-competitive-evidence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-policy-classifier.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-evidence-graph.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-preparation-receipt.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-replay-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-catalog-object-store.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-adapter-compatibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-ability-catalog-transport.php';
MAD4B_SCP_Ability_Catalog_Transport::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-chatgpt-tool-projection.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-search-index.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-source-inventory.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-global-runtime-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-capability-dependency-planner.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-recovery-route-resolver.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-unified-capability-gateway.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-autoconfig.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-company-reconcile-skill-set.php';
MAD4B_SCP_Company_Reconcile_Skill_Set_V1::boot();
// Read-only Original Dynamic 313 company code-release diagnostics.
// This is not a dispatcher, broker grant, or publication authority.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-company-code-release-readiness.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-seeder.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-resource-reader.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-resource-writer.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-snapshot-identity.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-exporter.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-runtime-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-external-skill-sources.php';
require_once MAD4B_SCP_DIR . 'includes/class-skill-task-composition.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skill-abilities.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-work-queue.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-operation-parity.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-enrollment-dispatch.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media-storage.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media-manifest.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media-planning.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-media-rights.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-media-rights.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-media-manifest.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remote-media-recovery.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-profiles.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-bootstrap.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adaptive-search-intelligence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-experience-runtime.php';
MAD4B_SCP_Content_Experience_Governance::boot();
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-adapter-base.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-aci01-read-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-context-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-local-brand-draft-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-skills-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-runtime-component-adapters.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-dfsb-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-dfsb-write-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-indexflow-routes-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-approval-handoff-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-elementor-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-jetengine-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-jetsmartfilters-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-bitflows-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-media-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-remote-media-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-seo-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-woocommerce-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-chatbotx-provider-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-polylang-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-litespeed-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-form-provider-adapters.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-wp-import-export-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-wp-native-build-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-full-content-operations-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-translation-bridge-adapter.php';
require_once MAD4B_SCP_DIR . 'includes/adapters/class-mad4b-scp-repository-family-adapter.php';
MAD4B_SCP_Full_Content_Operations_Adapter::boot();
MAD4B_SCP_Translation_Bridge_Adapter::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-remediation-coverage.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-root-cause-resolver.php';
MAD4B_SCP_Root_Cause_Resolver::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adapter-registry.php';
// The bundled native-build adapter is discovered on ALL admin read requests.
// Its ability metadata references the source worker and self-approval class,
// so their trusted definitions/registration must precede adapter projection.
// Boot registers hooks only; it does not start a job, enable opt-in, grant
// write authority, or authorize installation.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-wp-native-build.php';
MAD4B_SCP_WP_Native_Build::boot();
MAD4B_SCP_Adapter_Registry::boot_ability_registration();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-servers.php';
// Original host review readers only; no remote enrollment or write projection.
if ( class_exists( 'MAD4B_Host_V3_Owner_Console', false ) && class_exists( 'MAD4B_Host_V3_Remote_Handoff', false ) ) {
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-authority-enrollment-read-interface.php';
    require_once MAD4B_SCP_DIR . 'includes/class-mad4b-central-bootstrap-request.php';
}
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-mu-bootstrap-refresh.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-runtime-conflict-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-runtime-recovery.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-registration-bridge.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-registration-rescue-v1.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-registration-diagnostics-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-authority.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-grant-reconciliation-plan.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-grant-reconciliation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-owner-intent.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-authority-convergence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-candidate-binding.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-write-planning-guard.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-rest-compatibility.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-closure-matrix.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-write-runtime-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-live-truth.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-certification.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-operational-remediation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-original305-incident-review.php';
MAD4B_SCP_Original305_Incident_Review::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso01-read-foundation.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-local-transport-policy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-scope.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-registry.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-forms.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-storage-adapters.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-drafts.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-changes.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-native-executor.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-wp-post-driver.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-bulk.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-bulk-runtime.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-workflows.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-templates.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-operations.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-gateway.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-form-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-cso-secrets.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-recovery-lifecycle.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-recovery-workspace.php';
// Loaded again only if the trusted MU bootstrap has not already loaded it.
// Normal plugin includes never activate the pre-plugin shutdown observer.
require_once MAD4B_SCP_DIR . 'bootstrap/mad4b-native-incident-mu.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-runtime-diagnostics.php';
MAD4B_SCP_Native_Runtime_Diagnostics::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-governance-abilities.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g2-governance-experience.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-g2-permission-changes.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connection-ability.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-experience.php';
MAD4B_SCP_Admin_Experience::boot();
MAD4B_SCP_Cross_Plugin_Deployment::boot();
MAD4B_SCP_Cross_Plugin_Admin::boot();
MAD4B_SCP_G5_External_Providers::boot();
MAD4B_SCP_G5_Growth_Evidence::boot();
MAD4B_SCP_G5_SEO_Provider_Families::boot();
MAD4B_SCP_G5_Acceptance::boot();
MAD4B_SCP_G6_Acceptance::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-settings-persistence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-optional-governance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-optional-governance-remote.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-faore-staging-canary-inspection.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-direct-profile.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-dynamic-content-pipeline-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-surface-coverage.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-context-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-connections-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-setup-coverage.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-connection-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-endpoint-diagnostic.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-host-identity-live.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-staging-autopilot.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-profile-admin.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-connection-stage-diagnostics.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-chatgpt-connection-admin-ui.php';
MAD4B_SCP_Admin_Surface_Coverage::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-adapter-coverage-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-runtime-components-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-browser-acceptance-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-opt-in.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-cron-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-hybrid-acceptance.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-site-capability-discovery.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-provider-field-intelligence.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-visual-seo-strategy.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-fcp-local-observability.php';
MAD4B_SCP_FCP_Local_Observability::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-fcp-queue-readback.php';
MAD4B_SCP_FCP_Queue_Readback::boot();
// Central Original305 Job/Claim observation only, not an execution authority.
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-original-job-readback.php';
MAD4B_SCP_Original_Job_Readback::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-native-capability-browser-provider.php';
add_filter( 'mad4b_browser_acceptance_providers', array( 'MAD4B_SCP_Native_Capability_Browser_Provider', 'register' ), 15 );
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-skills-admin-ui.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-upgrade-continuity.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-reconnect-hardening.php';
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-firecrawl-enrollment-client.php';
add_action('plugins_loaded', ['MAD4B_SCP_Firecrawl_Enrollment_Client','boot'], 5);
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-plugin.php';
if ( ! defined( 'MAD4B_SCP_BOOT_MODULES_READY_AT' ) ) define( 'MAD4B_SCP_BOOT_MODULES_READY_AT', microtime( true ) );

/*
 * Register ordinary wp-admin settings handlers before the heavier runtime
 * bootstrap begins. admin-ajax.php is a narrow lifecycle and may be short-
 * circuited by performance/security layers before init; settings actions must
 * therefore exist as soon as their classes are loaded. All boot methods are
 * idempotent and later calls remain safe.
 */
MAD4B_SCP_Context_Admin_UI::boot();
if ( file_exists( __DIR__ . '/includes/class-mad4b-scp-perf-parity-audit.php' ) ) { require_once __DIR__ . '/includes/class-mad4b-scp-perf-parity-audit.php'; }
if ( file_exists( __DIR__ . '/includes/class-mad4b-scp-site-optimization-planner.php' ) ) { require_once __DIR__ . '/includes/class-mad4b-scp-site-optimization-planner.php'; }
MAD4B_SCP_Browser_Acceptance_Admin_UI::boot();
MAD4B_SCP_Site_Profile_Admin::boot();
MAD4B_SCP_Admin_Settings_Persistence::boot();
MAD4B_SCP_Optional_Governance::boot();
MAD4B_SCP_Optional_Governance_Remote::boot();
MAD4B_SCP_FAORE_Staging_Canary_Inspection::boot();
MAD4B_SCP_Direct_Profile::boot();
MAD4B_SCP_Staging_OAuth_Autoconfig::boot_admin_actions_early();

MAD4B_SCP_Site_Profile::bootstrap();
$mad4b_upgrade_continuity = MAD4B_SCP_Upgrade_Continuity::pre_boot();
if ( ! empty( $mad4b_upgrade_continuity['recovered'] ) ) {
	MAD4B_SCP_Site_Profile::reset_cache();
	MAD4B_SCP_Site_Profile::bootstrap();
}
// Portable read-only OAuth must observe the final post-recovery Site Profile
// state. Booting it before continuity recovery can freeze request-local OAuth
// constants against stale identity and can mask invalid stored profile state.
MAD4B_SCP_Portable_Readonly_Connection::bootstrap();
unset( $mad4b_upgrade_continuity );
// Classify MCP/OAuth protocol hotpaths before any subsequent runtime bootstrap.
// The classifier is read-only and request-local; early placement prevents
// post-update maintenance/recovery hooks from being treated like ordinary
// request-serving work during the first reconnect after a package replacement.
MAD4B_SCP_MCP_Request_Scope::bootstrap();
MAD4B_SCP_Site_Profile::boot();
MAD4B_SCP_Site_Lifecycle_REST::boot();
MAD4B_SCP_Market_Profiles::boot();
MAD4B_SCP_Market_Context::boot();
MAD4B_SCP_Market_Preferences::boot();
MAD4B_SCP_Season_Calendar::boot();
MAD4B_SCP_Content_Readiness_Alerts::boot();
MAD4B_SCP_Frontend_Impact_Priority::boot();
if ( class_exists('MAD4B_SCP_Readiness_Integrations', false) ) {
	MAD4B_SCP_Readiness_Integrations::boot();
	MAD4B_SCP_Readiness_Scopes::boot();
	MAD4B_SCP_Readiness_PreActivation::boot();
}
MAD4B_SCP_Public_Holidays::boot();
MAD4B_SCP_Source_Hub::boot();
MAD4B_SCP_Staging_Autopilot::boot();
MAD4B_SCP_Test_Attestation::boot();
MAD4B_SCP_Production_Automation::boot();
MAD4B_SCP_Governed_Runtime_Gates::boot();
MAD4B_SCP_Governed_Runtime_Gates::bootstrap_runtime();
MAD4B_SCP_Upgrade_Continuity::boot();
MAD4B_SCP_Reconnect_Hardening::boot();
MAD4B_SCP_Dependency_Manager::boot();
MAD4B_SCP_OAuth_Subject_User_Bridge::boot();
MAD4B_SCP_Production_Certification::boot();
MAD4B_SCP_Production_Readiness_Evaluator::boot();
MAD4B_SCP_Site_Promotion_Controller::boot();
MAD4B_SCP_Activation_Policy_Audit::init();
MAD4B_SCP_Site_Promotion_Registry::boot();
MAD4B_SCP_Ability_Categories::boot();
MAD4B_SCP_Site_Promotion_Admin::boot();
MAD4B_SCP_Operator_Control_Center::boot();
MAD4B_SCP_Automation_SLO::boot();
MAD4B_SCP_G7_Read_Surfaces::boot();
MAD4B_SCP_Security_Diagnostics::boot();
MAD4B_SCP_Upload_Execution_Guard::boot();
require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-chatgpt-file-transfer.php';
MAD4B_SCP_ChatGPT_File_Transfer::boot();
MAD4B_SCP_Security_Forensics::boot();
MAD4B_SCP_ACI01_Intake_Preview::boot();
MAD4B_SCP_ACI01_Evidence_Preview::boot();
MAD4B_SCP_ACI01_Opportunity_Preview::boot();
MAD4B_SCP_ACI01_Native_Relation_Audit::boot();

$mad4b_passive_admin_read = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
	&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath();
$mad4b_diagnostic_catalog_target = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
	&& method_exists( 'MAD4B_SCP_MCP_Request_Scope', 'endpoint_diagnostic_routing_server_id' )
	? (string) MAD4B_SCP_MCP_Request_Scope::endpoint_diagnostic_routing_server_id()
	: '';

// Definition-only catalog wiring. A MU-signed diagnostic target may select the
// exact provider-backed catalog before worker authorization, but it does not
// make the request non-passive and grants no lifecycle or mutation authority.
if ( ! $mad4b_passive_admin_read || '' !== $mad4b_diagnostic_catalog_target ) {
	MAD4B_SCP_Staging_Certification::boot();
	MAD4B_SCP_Operational_Remediation::boot();
	MAD4B_SCP_CSO01_Read_Foundation::boot();
    // Opt-in CSO extensions remain inert unless a deploy-time flag enables
    // the exact component. Discovery/form validation are non-authorizing.
    if ( MAD4B_SCP_CSO_Scope::enabled( 'discovery' ) ) {
        MAD4B_SCP_CSO_WP_Post_Driver::boot();
        MAD4B_SCP_CSO_Gateway::boot();
        MAD4B_SCP_CSO_Form_UI::boot();
        if ( MAD4B_SCP_CSO_Scope::enabled( 'secrets' ) ) MAD4B_SCP_CSO_Secrets::boot();
    }
	MAD4B_SCP_Acceptance_Core::boot_early();
	MAD4B_SCP_Connection_Ability::boot();
	MAD4B_SCP_Read_Consistency::boot();
	MAD4B_SCP_Multi_Authority_Registry::boot();
	MAD4B_SCP_Context_Authority::boot();
	MAD4B_SCP_AI_Approval::boot();
	MAD4B_SCP_Provider_Transport_Registry::boot();
	MAD4B_SCP_MCP_Hybrid::boot();
	MAD4B_SCP_Dependency_Impact_Graph::boot();
	MAD4B_SCP_Operation_Registry::boot();
	MAD4B_SCP_Native_Source_Release_Review::boot();
	MAD4B_SCP_Native_Host_Source_Release_Review::boot();
	MAD4B_SCP_Company_Code_Reconciliation::boot();
	MAD4B_SCP_Operation_Pipeline::boot();
	MAD4B_SCP_Provider_Autopilot::boot();
	MAD4B_SCP_Plugin_Transaction::boot();
	MAD4B_SCP_Operation_Resume::boot();
	MAD4B_SCP_Plugin_Lifecycle::boot();
	MAD4B_SCP_Plugin_Package::boot();
	MAD4B_SCP_Remote_Plugin_Update::boot();
	MAD4B_SCP_Self_Update::boot();
	MAD4B_SCP_Selected_Head_Update::boot();
	MAD4B_SCP_WordPress_Native_Opt_In::boot();
	MAD4B_SCP_Runtime_Release_Set::boot();
	MAD4B_SCP_G9_Read_Surface::boot();
	MAD4B_SCP_Functional_Gap_Runtime_Diagnostic::boot();
	MAD4B_SCP_Code_Snippets_Runtime_Diagnostic::boot();
	MAD4B_SCP_Workflow_Providers::boot();
	MAD4B_SCP_Addon_Registry::boot();
	MAD4B_SCP_Operating_Model::boot();
	MAD4B_SCP_Governed_Ability_Overrides::boot();
	$mad4b_write_augment = array( 'MAD4B_SCP_Staging_Write_Authority', 'augment_write_ability' );
	if ( false === has_filter( 'wp_register_ability_args', $mad4b_write_augment ) ) add_filter( 'wp_register_ability_args', $mad4b_write_augment, 70, 2 );
	unset( $mad4b_write_augment );
	add_action( 'wp_abilities_api_init', array( 'MAD4B_SCP_Staging_Write_Authority', 'register_status_ability' ), 35 );
	MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::boot();
	MAD4B_SCP_Staging_Write_Grant_Reconciliation::boot();
	MAD4B_SCP_Staging_Write_Owner_Intent::boot();
MAD4B_SCP_Staging_Write_Authority_Convergence::boot();
	MAD4B_SCP_Staging_Write_Candidate_Binding::boot();
	MAD4B_SCP_Staging_Write_Planning_Guard::boot();
	add_action( 'wp_abilities_api_init', array( 'MAD4B_SCP_REST_Compatibility', 'register_ability' ), 36 );
	add_action( 'wp_abilities_api_init', array( 'MAD4B_SCP_Write_Runtime_Certification', 'register_ability' ), 37 );
	MAD4B_SCP_Governance_Abilities::boot();
	MAD4B_SCP_G2_Governance_Experience::boot();
	MAD4B_SCP_G2_Permission_Changes::boot();
	MAD4B_SCP_Skill_Abilities::boot();
	MAD4B_SCP_Skills_Adapter::boot();
	MAD4B_SCP_MCP_Adapter_Metadata_Bridge::bootstrap();
}

// Ordinary Control Plane GET/HEAD pages are render requests, not lifecycle jobs.
// Keep the global request bootstrap intentionally narrow: page-specific render
// code may read bounded/current evidence, while provider discovery, acceptance
// telemetry, write/catalog reconciliation, package/update lifecycle and Skill
// certification run only on explicit deep/action/protocol/CLI surfaces.
if ( ! $mad4b_passive_admin_read ) {
	MAD4B_SCP_Adaptive_Runtime_Convergence::boot();
	MAD4B_SCP_Live_Acceptance_Observer::boot_early();
	MAD4B_SCP_Preview_Matrix::boot();
	MAD4B_SCP_Query_Monitor_Evidence_Bridge::boot_early();
	MAD4B_SCP_Admin_Query_Performance::boot();
	MAD4B_SCP_Live_Acceptance_Finalizer::boot_early();
	MAD4B_SCP_Production_Unchanged_Attestation::boot_early();
	MAD4B_SCP_WPML_Response_Contract::boot_early();
	MAD4B_SCP_Live_Truth::boot_early();
	MAD4B_SCP_Context_Provider_Gateway::boot();
	MAD4B_SCP_Brand_Context_Builder::boot();
	remove_action( 'plugins_loaded', array( 'MAD4B_SCP_Skill_Provider_Discovery', 'bootstrap' ), 30 );

	MAD4B_SCP_Skill_Autoconfig::bootstrap();
	MAD4B_SCP_Staging_Write_Authority::bootstrap();
	// Managed MU reconciliation mutates filesystem state and therefore never runs
	// during plugin include. Defer it until init, where lifecycle/auth context is
	// complete; passive Control Plane GET/HEAD never reaches this branch.
	add_action( 'init', array( 'MAD4B_SCP_MCP_MU_Bootstrap_Refresh', 'bootstrap' ), 20 );
	add_action( 'init', array( 'MAD4B_SCP_MCP_Runtime_Conflict_Guard', 'bootstrap' ), 21 );
	MAD4B_SCP_MCP_Registration_Rescue::boot();
	MAD4B_SCP_MCP_Registration_Diagnostics_Admin::boot();
	MAD4B_SCP_External_Handshake_Evidence::boot();
	MAD4B_SCP_ChatGPT_OAuth_Lifecycle::boot();
	MAD4B_SCP_Local_OAuth_Consent_UI::boot();
	MAD4B_SCP_Schema_Lifecycle::boot();
}

// Registration/transport hooks are cheap and request-local. Keep them available
// so passive pages can project expected gateway readiness without materializing
// provider registries or replaying REST lifecycle.
MAD4B_SCP_MCP_Runtime_Recovery::boot();
MAD4B_SCP_MCP_Registration_Bridge::boot_early();
MAD4B_SCP_MCP_Provider_Isolation::boot_early();
MAD4B_SCP_Context_Admin_UI::boot();
register_activation_hook( __FILE__, array( 'MAD4B_SCP_Plugin', 'activate' ) );
add_action( 'init', array( 'MAD4B_SCP_Plugin', 'boot' ), -1000000 );
if ( ! defined( 'MAD4B_SCP_BOOT_HOOKS_READY_AT' ) ) define( 'MAD4B_SCP_BOOT_HOOKS_READY_AT', microtime( true ) );
unset( $mad4b_passive_admin_read, $mad4b_diagnostic_catalog_target );

require_once __DIR__ . '/includes/class-mad4b-scp-agentic-discovery-alerts.php';
MAD4B_SCP_Agentic_Discovery_Alerts::register();

require_once __DIR__ . '/includes/class-mad4b-scp-dynamic-enrichment-rules.php';
MAD4B_SCP_Dynamic_Enrichment_Rules::register();

require_once __DIR__ . '/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php';
MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::register();

require_once __DIR__ . '/includes/class-mad4b-scp-unit-media-parity-audit.php';
MAD4B_SCP_Unit_Media_Parity_Audit::register();

require_once __DIR__ . '/includes/class-mad4b-scp-admin-bar-page-context.php';
MAD4B_SCP_Admin_Bar_Page_Context::register();

require_once __DIR__ . '/includes/class-mad4b-scp-presentation-invariants-guard.php';
MAD4B_SCP_Presentation_Invariants_Guard::register();
require_once __DIR__ . '/includes/class-mad4b-scp-proactive-ops-loop.php';
MAD4B_SCP_Proactive_Ops_Loop::register();
require_once __DIR__ . '/includes/class-mad4b-scp-plugin-providers.php';
MAD4B_SCP_Plugin_Providers::register();

// Report the denial reason and rating provenance only to the protected preview.
add_filter('mad4b_stay_preview_diagnostics',static function(array $report,int $rate):array{
    if(!current_user_can('commerce_manage_pricing'))return $report;
    $report['rate_guarded']=(bool)get_post_meta($rate,'_mad4b_booking_guard',true);
    foreach($report['stages'] as $key=>$stage){
        foreach($stage['eligible'] as $id){
            $rating=get_post_meta($id,'_mad4b_web_rating_source_v1',true);
            if(is_string($rating))$rating=json_decode($rating,true);
            $report['stages'][$key]['properties'][$id]=[
                'guarded'=>(bool)get_post_meta($id,'_mad4b_booking_guard',true),
                'verified_stars'=>(int)($rating['stars']??0)
            ];
        }
    }
    return $report;
},10,2);
