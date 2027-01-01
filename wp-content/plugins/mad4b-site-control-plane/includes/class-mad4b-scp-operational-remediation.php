<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Site-neutral, read-only remediation control plane.
 *
 * A discovered capability is not an execution grant. This surface can only
 * observe canonical WordPress evidence, select the owning remediation lane
 * and produce a fresh, build-bound *review* handoff. Every effectful operation
 * remains owned by its separate registered governed adapter.
 */
final class MAD4B_SCP_Operational_Remediation {
	const CONTRACT = 'mad4b.operational-remediation-control.v1';
	const STATUS_ABILITY = 'mad4b/operational-remediation-status';
	const PREPARE_ABILITY = 'mad4b/operational-remediation-prepare';
	const GUIDANCE_ABILITY = 'mad4b/operational-remediation-guidance';
	const MAX_GATES = 128;
	const MAX_ACTIONS = 256;

	public static function boot() {
		if ( ! class_exists( 'MAD4B_SCP_Staging_Recovery_Center', false ) )
			require_once __DIR__ . '/class-mad4b-scp-staging-recovery-center.php';
		// Reuse the canonical read-only remediation/operation catalog as the
		// parent for an extensible, separately governed MCP workflow bridge.
		if ( ! class_exists( 'MAD4B_SCP_Manual_Workflow_Bridge', false ) )
			require_once __DIR__ . '/class-mad4b-scp-manual-workflow-bridge.php';
		MAD4B_SCP_Manual_Workflow_Bridge::boot();
		if ( ! class_exists( 'MAD4B_SCP_Progressive_Requirements', false ) )
			require_once __DIR__ . '/class-mad4b-scp-progressive-requirements.php';
		MAD4B_SCP_Progressive_Requirements::boot();
		// Extend the existing read-only remediation plane. Individual writes
		// remain with their enrolled, separately approved native executors.
		if ( ! class_exists( 'MAD4B_SCP_Brand_Core_Remote_Recovery', false ) )
			require_once __DIR__ . '/class-mad4b-scp-brand-core-remote-recovery.php';
		MAD4B_SCP_Brand_Core_Remote_Recovery::boot();
        // Host-free WordPress scratch rehearsal is opt-in per exact Staging
        // owner approval and never substitutes Host/MariaDB crash evidence.
        if ( ! class_exists( 'MAD4B_SCP_Native_Recovery', false ) )
            require_once __DIR__ . '/class-mad4b-scp-native-recovery.php';
        MAD4B_SCP_Native_Recovery::boot();
        if ( ! class_exists( 'MAD4B_SCP_Operator_Journeys', false ) )
            require_once __DIR__ . '/class-mad4b-scp-operator-journeys.php';
        MAD4B_SCP_Operator_Journeys::boot();
        if ( ! class_exists( 'MAD4B_SCP_Control_Plane_Test_Router', false ) )
            require_once __DIR__ . '/class-mad4b-scp-control-plane-test-router.php';
        MAD4B_SCP_Control_Plane_Test_Router::boot();
        if ( ! class_exists( 'MAD4B_SCP_Recovery_Route_Matrix', false ) )
            require_once __DIR__ . '/class-mad4b-scp-recovery-route-matrix.php';
        MAD4B_SCP_Recovery_Route_Matrix::boot();
        if ( ! class_exists( 'MAD4B_SCP_Operational_Acceptance_Evidence', false ) )
            require_once __DIR__ . '/class-mad4b-scp-operational-acceptance-evidence.php';
        MAD4B_SCP_Operational_Acceptance_Evidence::boot();
        // Host secret itself is provisioned outside WP; only the existing
        // Site Profile identity digest is enrolled via exact governed CAS.
        if ( ! class_exists( 'MAD4B_SCP_Deployment_Binding_Setup', false ) )
            require_once __DIR__ . '/class-mad4b-scp-deployment-binding-setup.php';
        MAD4B_SCP_Deployment_Binding_Setup::boot();
        if ( ! class_exists( 'MAD4B_SCP_Deployment_Binding_Native', false ) )
            require_once __DIR__ . '/class-mad4b-scp-deployment-binding-native.php';
        MAD4B_SCP_Deployment_Binding_Native::boot();
        if ( ! class_exists( 'MAD4B_SCP_Adaptive_Operation_Router', false ) )
            require_once __DIR__ . '/class-mad4b-scp-adaptive-operation-router.php';
        MAD4B_SCP_Adaptive_Operation_Router::boot();
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 39 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) )
			MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'register_menu' ), 39 );
	}

    public static function enqueue_admin_assets() {
        if ( ! isset( $_GET['page'] ) || 'mad4b-operational-remediation' !== sanitize_key( wp_unslash( $_GET['page'] ) ) )
            return;
        $main = dirname( __DIR__ ) . '/mad4b-site-control-plane.php';
        $css = dirname( __DIR__ ) . '/assets/operational-remediation-ui.css';
        $js = dirname( __DIR__ ) . '/assets/operational-remediation-ui.js';
        wp_enqueue_style( 'mad4b-operational-ui', set_url_scheme( plugins_url( 'assets/operational-remediation-ui.css', $main ), wp_parse_url( home_url('/'), PHP_URL_SCHEME ) ), array(), is_file( $css ) ? (string) filemtime( $css ) : '1' );
        wp_enqueue_script( 'mad4b-operational-ui', set_url_scheme( plugins_url( 'assets/operational-remediation-ui.js', $main ), wp_parse_url( home_url('/'), PHP_URL_SCHEME ) ), array(), is_file( $js ) ? (string) filemtime( $js ) : '1', true );
    }

	public static function register_menu() {
		if ( ! class_exists( 'MAD4B_SCP_Admin_UI', false ) ) return;
		add_submenu_page(
			MAD4B_SCP_Admin_UI::PAGE_SLUG,
			__( 'Operational Remediation', 'mad4b-site-control-plane' ),
			__( 'Operational Remediation', 'mad4b-site-control-plane' ),
			'manage_options',
			'mad4b-operational-remediation',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * A read-only admin view. This is an operator work queue, not an installer,
	 * privileged job runner or one-click approval surface.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) )
			wp_die( esc_html__( 'Administrator capability is required.', 'mad4b-site-control-plane' ), '', array( 'response' => 403 ) );
		$view = self::status( array( 'include_live_acceptance' => false ) );
        if ( is_wp_error( $view ) || ! is_array( $view ) ) {
            $error_code = is_wp_error( $view ) ? $view->get_error_code() : 'invalid_diagnostic';
            echo '<div class="wrap"><h1>' . esc_html__( 'Operational Remediation', 'mad4b-site-control-plane' )
                . '</h1><div class="notice notice-error"><p>'
                . esc_html__( 'The diagnostic could not be loaded. No changes were made. Check the site profile, then retry.', 'mad4b-site-control-plane' )
                . '</p><p><code>' . esc_html( $error_code ) . '</code></p></div></div>';
            return;
        }
        echo '<div class="wrap mad4b-remediation" id="mad4b-remediation">';
        echo '<header class="mad4b-remediation-header"><div><p class="mad4b-eyebrow">MAD4B / Control Plane</p>';
        echo '<h1>Operational Remediation</h1>';
        if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( 'mad4b-operational-remediation' ); }
        echo '<p class="mad4b-header-subtitle">Read-only diagnostics, recovery routes and accountable next actions.</p></div>';
        echo '<a class="button button-secondary mad4b-refresh" href="' . esc_url( admin_url( 'admin.php?page=mad4b-operational-remediation' ) ) . '">Refresh report</a></header>';
        $items = is_array( $view['work_items'] ?? null ) ? $view['work_items'] : array();
        $next = is_array( $view['primary_next_step'] ?? null ) ? $view['primary_next_step'] : array();
        $focus = (string) ( $next['focus_gate'] ?? '' );
        $owner_count = count( array_unique( array_filter( array_map( static fn( $item ) => is_array( $item ) ? (string) ( $item['owner'] ?? '' ) : '', $items ) ) ) );
        echo '<div class="mad4b-metrics" aria-label="Report summary">';
        echo '<div class="mad4b-metric"><span>Open gates</span><strong>' . esc_html( (string) count( $items ) ) . '</strong><small>Unresolved observations</small></div>';
        echo '<div class="mad4b-metric"><span>Responsible lanes</span><strong>' . esc_html( (string) $owner_count ) . '</strong><small>Owners of remediation</small></div>';
        echo '<div class="mad4b-metric"><span>First open gate</span><strong class="mad4b-metric-code">' . esc_html( $focus ?: 'None identified' ) . '</strong><small>Prioritize this blocker</small></div>';
        echo '<div class="mad4b-metric"><span>Report mode</span><strong class="mad4b-metric-code">READ ONLY</strong><small>No permission changes</small></div></div>';
        $tabs = array( 'overview'=>'Overview', 'recovery'=>'Recovery', 'identity'=>'Host &amp; Identity', 'routes'=>'MCP Routes', 'workflows'=>'Workflows', 'blockers'=>'Blockers' );
        echo '<nav class="mad4b-remediation-tabs" aria-label="Report sections" role="tablist">';
        foreach ( $tabs as $id=>$label ) {
            echo '<button type="button" class="mad4b-remediation-tab" role="tab" id="mad4b-tab-' . esc_attr( $id )
                . '" aria-controls="mad4b-pane-' . esc_attr( $id ) . '" aria-selected="' . ( 'overview' === $id ? 'true' : 'false' )
                . '" tabindex="' . ( 'overview' === $id ? '0' : '-1' ) . '" data-tab="' . esc_attr( $id ) . '">' . wp_kses_post( $label )
                . ( 'blockers' === $id ? ' <span class="mad4b-tab-count">' . esc_html( (string) count( $items ) ) . '</span>' : '' )
                . '</button>';
        }
        echo '</nav>';
        echo '<section class="mad4b-remediation-panel" id="mad4b-pane-overview" data-tab-panel="overview" role="tabpanel" aria-labelledby="mad4b-tab-overview" tabindex="0">';
        echo '<h2>Priority and overview</h2>';
        if ( $next ) {
            echo '<div class="notice notice-info inline mad4b-priority" role="status"><p><strong>Recommended next step:</strong> <code>'
                . esc_html( (string) ( $next['state'] ?? 'UNAVAILABLE' ) ) . '</code></p><p>'
                . esc_html( (string) ( $next['why'] ?? '' ) ) . '</p>';
            if ( ! empty( $next['focus_gate'] ) ) echo '<p><strong>First open gate:</strong> <code>'
                . esc_html( (string) $next['focus_gate'] ) . '</code></p>';
            if ( ! empty( $next['next_ability'] ) ) echo '<p><strong>Read/plan tool:</strong> <code>'
                . esc_html( (string) $next['next_ability'] ) . '</code></p>';
            echo '<p class="description">No automatic changes; any mutation requires a fresh exact plan and approval.</p></div>';
        }
        echo '<div class="notice notice-info inline"><p><strong>'
            . esc_html__( 'Operator summary', 'mad4b-site-control-plane' )
            . '</strong></p><p>' . esc_html(
                sprintf( __( '%d unresolved tasks. This page is a read-only guide, not a release or approval.', 'mad4b-site-control-plane' ), count( $items ) )
            ) . '</p></div>';
        if ( ! class_exists( 'MAD4B_SCP_Staging_Recovery_Center', false ) )
            require_once __DIR__ . '/class-mad4b-scp-staging-recovery-center.php';
        echo '<div class="mad4b-overview-note"><strong>Report scope</strong><p>Observation only. Provider installation, host commands, browser execution, owner approval and release acceptance require their original governed workflows.</p></div>';
        echo '</section><section class="mad4b-remediation-panel" id="mad4b-pane-recovery" data-tab-panel="recovery" role="tabpanel" aria-labelledby="mad4b-tab-recovery" tabindex="0">';
        echo '<h2>Recovery and next actions</h2>';
        MAD4B_SCP_Staging_Recovery_Center::render();
        MAD4B_SCP_Control_Plane_Test_Router::render_admin_panel();
        if ( class_exists( 'MAD4B_SCP_Runtime_Recovery_Workspace', false ) )
            MAD4B_SCP_Runtime_Recovery_Workspace::render();
        echo '<h2>' . esc_html__( 'Complete a recovery task', 'mad4b-site-control-plane' ) . '</h2>';
        echo '<ol><li>' . esc_html__( 'Discover the required operation and identify its owner.', 'mad4b-site-control-plane' )
            . '</li><li>' . esc_html__( 'Check prerequisites and plan the exact change.', 'mad4b-site-control-plane' )
            . '</li><li>' . esc_html__( 'Review the plan, then authorize only its governed executor.', 'mad4b-site-control-plane' )
            . '</li><li>' . esc_html__( 'Verify the new state independently; retry or roll back on failure.', 'mad4b-site-control-plane' )
            . '</li></ol>';
        echo '</section><section class="mad4b-remediation-panel" id="mad4b-pane-identity" data-tab-panel="identity" role="tabpanel" aria-labelledby="mad4b-tab-identity" tabindex="0">';
        echo '<h2>Host binding and deployment identity</h2>';
        if ( function_exists( 'wp_get_environment_type' ) && 'staging' === wp_get_environment_type() ) {
        echo '<h2 id="mad4b-staging-deployment-identity">' . esc_html__( 'Staging deployment identity setup', 'mad4b-site-control-plane' ) . '</h2>';
        // Redirect query arguments are informational only. Readback below
        // independently determines whether the operation actually worked.
        $setup_result = isset( $_GET['mad4b_native_host_setup'] )
            ? sanitize_key( wp_unslash( $_GET['mad4b_native_host_setup'] ) ) : '';
        if ( in_array( $setup_result,
            array( 'blocked', 'reconciliation_required', 'new_readback_required', 'reused' ), true ) ) {
            $notice = 'blocked' === $setup_result || 'reconciliation_required' === $setup_result
                ? 'The setup request was not certified. Review the current binding status and audit before retrying.'
                : 'The setup request finished. Verify the independent binding readback shown below.';
            echo '<div class="notice notice-info inline"><p>'
                . esc_html__( $notice, 'mad4b-site-control-plane' )
                . '</p></div>';
        }
        $binding = class_exists( 'MAD4B_SCP_Deployment_Binding_Setup', false )
            ? MAD4B_SCP_Deployment_Binding_Setup::status() : new WP_Error( 'binding_setup_not_mounted' );
        if ( is_wp_error( $binding ) ) {
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html__( 'Deployment identity setup is unavailable on this installed release.', 'mad4b-site-control-plane' )
                . ' <code>' . esc_html( $binding->get_error_code() ) . '</code></p></div>';
        } else {
            echo '<p><strong>' . esc_html__( 'Binding state', 'mad4b-site-control-plane' )
                . ':</strong> <code>' . esc_html( (string) ( $binding['state'] ?? 'UNKNOWN' ) ) . '</code></p>';
            if ( 'HOST_SECRET_NOT_CONFIGURED' === ( $binding['state'] ?? '' ) ) {
                $native_alternative = class_exists( 'MAD4B_SCP_Deployment_Binding_Native', false )
                    ? MAD4B_SCP_Deployment_Binding_Native::status() : array();
                if ( is_array( $native_alternative ) &&
                    ( ! empty( $native_alternative['eligible'] )
                      || 'ALREADY_HAS_PROFILE_BINDING' === ( $native_alternative['state'] ?? '' ) ) ) {
                    echo '<p class="description">'
                        . esc_html__( 'Legacy wp-config Host secret is not configured. This is not a blocker when the WordPress-native binding below is eligible or already verified; use its local setup/readback instead.', 'mad4b-site-control-plane' )
                        . '</p>';
                } else {
                    echo '<p>' . esc_html__( 'The legacy Host binding requires a separately protected host secret outside public_html and an independently approved configuration update. Never paste the secret into ChatGPT or save it in WordPress options.', 'mad4b-site-control-plane' )
                        . '</p>';
                }
            }
            if ( ! empty( $binding['ready_to_bind'] ) )
                echo '<p>' . esc_html__( 'Hosting key detected. Use the exact Staging binding plan and separately approved owner apply through MCP, then verify Site Profile again.', 'mad4b-site-control-plane' ) . '</p>';
        }
        echo '<h3>' . esc_html__( 'Simpler WordPress-native host binding', 'mad4b-site-control-plane' ) . '</h3>';
        $native_binding = class_exists( 'MAD4B_SCP_Deployment_Binding_Native', false )
            ? MAD4B_SCP_Deployment_Binding_Native::status() : new WP_Error( 'native_host_binding_unavailable' );
        if ( is_wp_error( $native_binding ) ) {
            echo '<p class="description">'
                . esc_html__( 'WordPress-native provisioning is not installed or accessible. Use the protected host configuration path.', 'mad4b-site-control-plane' )
                . '</p>';
        } else {
            echo '<p><strong>' . esc_html__( 'Native provisioning', 'mad4b-site-control-plane' )
                . ':</strong> <code>' . esc_html( (string) ( $native_binding['state'] ?? 'UNKNOWN' ) )
                . '</code></p>';
            if ( ! empty( $native_binding['eligible'] ) )
                echo '<p>' . esc_html__( 'Use the WordPress administrator button below for one verified local setup, or use the separately owner-approved MCP plan/apply route. Neither option automatically grants Governed Write or needs SSH/wp-config edits.', 'mad4b-site-control-plane' )
                . '</p><p><code>mad4b/deployment-binding-native-plan</code> → <code>mad4b/deployment-binding-native-apply</code></p>';
            else
                echo '<p class="description">'
                    . esc_html__( 'This host cannot safely create a private file outside the webroot, or a binding already exists. Use the external protected-host setting instead; the system will not fall back to uploads or database storage.', 'mad4b-site-control-plane' )
                    . '</p>';
            if ( 'ALREADY_HAS_PROFILE_BINDING' === ( $native_binding['state'] ?? '' ) ) {
                $proof = MAD4B_SCP_Deployment_Binding_Native::readback( array(
                    'expected_site_uuid' => (string) ( $native_binding['site_uuid'] ?? '' ),
                    'minimum_profile_revision' => (int) ( $native_binding['profile_revision'] ?? 0 ),
                ) );
                $proof_state = is_array( $proof )
                    ? (string) ( $proof['state'] ?? 'BINDING_READBACK_INCOMPLETE' )
                    : 'BINDING_READBACK_INCOMPLETE';
                echo '<p><strong>' . esc_html__( 'Independent binding readback', 'mad4b-site-control-plane' )
                    . ':</strong> <code>' . esc_html( $proof_state ) . '</code></p>';
                if ( 'WORDPRESS_BINDING_READBACK_PASS' === $proof_state ) {
                    echo '<p class="description">'
                        . esc_html__( 'Host binding accepted on a separate request. Next: plan current Staging Governed Write convergence under its own owner approval; no grants are automatically changed.', 'mad4b-site-control-plane' )
                        . ' <code>mad4b/staging-write-authority-convergence-handshake</code></p>';
                } else {
                    echo '<p class="description">'
                        . esc_html__( 'Do not continue to Governed Write. Recheck host key, persisted Site Profile and the audit trail.', 'mad4b-site-control-plane' )
                        . '</p>';
                }
            }
            if ( ! empty( $native_binding['eligible'] ) && current_user_can( 'manage_options' )
                && current_user_can( 'activate_plugins' ) ) {
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
                    . '<input type="hidden" name="action" value="mad4b_complete_staging_host_setup">'
                    . wp_nonce_field( 'mad4b_complete_staging_host_setup_v1', '_wpnonce', false, false )
                    . '<button type="submit" class="button button-primary">'
                    . esc_html__( 'Complete Staging host setup', 'mad4b-site-control-plane' )
                    . '</button></form>';
            }
            echo '<p class="description">'
                . esc_html__( 'A host-local key resists database-only cloning, but is not an independently issued Host attestation or crash-recovery certificate.', 'mad4b-site-control-plane' )
                . '</p>';
        }
        } else {
            echo '<h2 id="mad4b-production-deployment-identity">'
            . esc_html__( 'Production deployment identity — verification only', 'mad4b-site-control-plane' )
            . '</h2>';
        $production_identity = class_exists( 'MAD4B_SCP_Deployment_Binding_Native', false )
            ? MAD4B_SCP_Deployment_Binding_Native::production_status() : new WP_Error( 'production_status_unavailable' );
        $production_state = is_array( $production_identity )
            ? (string) ( $production_identity['state'] ?? 'UNKNOWN' )
            : 'PRODUCTION_STATUS_NOT_AVAILABLE';
        echo '<p><strong>' . esc_html__( 'Production host binding', 'mad4b-site-control-plane' )
            . ':</strong> <code>' . esc_html( $production_state ) . '</code></p>';
        echo '<p class="description">'
            . esc_html__( 'Production verification never provisions a host key or enables Write. Missing or mismatched binding requires a separately approved Production release, protected host configuration, fresh plan and independent readback; the Staging setup button cannot be used.', 'mad4b-site-control-plane' )
            . '</p>';
        }
        echo '</section><section class="mad4b-remediation-panel" id="mad4b-pane-routes" data-tab-panel="routes" role="tabpanel" aria-labelledby="mad4b-tab-routes" tabindex="0">';
        echo '<h2>MCP routes and access requirements</h2>';
        echo '<div class="mad4b-blocker-controls"><label for="mad4b-route-search">Search routes<input type="search" id="mad4b-route-search" placeholder="Stage, MCP ability or approval…"></label>';
        echo '<span id="mad4b-route-results" role="status" aria-live="polite"></span></div>';
        echo '<div class="mad4b-responsive-table mad4b-route-table">';
        if ( class_exists( 'MAD4B_SCP_Recovery_Route_Matrix', false ) )
            MAD4B_SCP_Recovery_Route_Matrix::render_admin();
        echo '</div><p id="mad4b-no-routes" class="mad4b-empty" hidden>No routes match your search.</p>';
        echo '</section><section class="mad4b-remediation-panel" id="mad4b-pane-workflows" data-tab-panel="workflows" role="tabpanel" aria-labelledby="mad4b-tab-workflows" tabindex="0">';
        echo '<h2>Workflow journeys and rehearsal</h2>';
        echo '<h2>' . esc_html__( 'Host-free WordPress rehearsal', 'mad4b-site-control-plane' ) . '</h2>';
        $native = class_exists( 'MAD4B_SCP_Native_Recovery', false )
            ? MAD4B_SCP_Native_Recovery::status() : new WP_Error( 'native_recovery_not_mounted' );
        if ( is_wp_error( $native ) ) {
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html__( 'WordPress-native rehearsal is not available for this user or site. Check Staging identity and plugin version.', 'mad4b-site-control-plane' )
                . ' <code>' . esc_html( $native->get_error_code() ) . '</code></p></div>';
        } else {
            $state = (string) ( $native['state'] ?? 'unknown' );
            $action = (string) ( $native['next_ability'] ?? '' );
            echo '<p><strong>' . esc_html__( 'Current step', 'mad4b-site-control-plane' )
                . ':</strong> <code>' . esc_html( $state ) . '</code></p>';
            if ( $action ) echo '<p><strong>' . esc_html__( 'Next MCP tool', 'mad4b-site-control-plane' )
                . ':</strong> <code dir="ltr">' . esc_html( $action ) . '</code></p>';
            if ( ! empty( $native['job_id'] ) ) echo '<p><strong>' . esc_html__( 'Resume job ID', 'mad4b-site-control-plane' )
                . ':</strong> <code dir="ltr">' . esc_html( $native['job_id'] ) . '</code></p>';
        }
        echo '<p class="description">'
            . esc_html__( 'Probe writes only a temporary WordPress option. Shadow stores source fingerprints but does not transfer ownership or certify MariaDB crash recovery. Use separate approved MCP steps to start and clean up.', 'mad4b-site-control-plane' )
            . '</p>';
        $journeys = class_exists( 'MAD4B_SCP_Operator_Journeys', false )
            ? MAD4B_SCP_Operator_Journeys::discover() : array();
        $task_items = is_array( $journeys ) && is_array( $journeys['journeys'] ?? null )
            ? $journeys['journeys'] : array();
        echo '<h2>' . esc_html__( 'Choose your goal', 'mad4b-site-control-plane' ) . '</h2>';
        echo '<p class="description">'
            . esc_html__( 'Expand a journey to see its individual steps and missing tools. Registered tools still require current permission, approval and independent verification.', 'mad4b-site-control-plane' )
            . '</p>';
        foreach ( $task_items as $task ) {
            if ( ! is_array( $task ) ) continue;
            $steps = is_array( $task['steps'] ?? null ) ? $task['steps'] : array();
            $missing = is_array( $task['missing_abilities'] ?? null ) ? $task['missing_abilities'] : array();
            echo '<details style="max-width:1100px;background:#fff;border:1px solid #dcdcde;border-radius:4px;margin:8px 0;padding:12px 16px">';
            echo '<summary style="cursor:pointer;font-weight:600">' . esc_html( (string) ( $task['label'] ?? '' ) )
                . ' — ' . esc_html( count( $missing ) ? sprintf( __( '%d integrations missing', 'mad4b-site-control-plane' ), count( $missing ) )
                    : __( 'Tools registered; not yet verified', 'mad4b-site-control-plane' ) ) . '</summary>';
            echo '<ol>';
            foreach ( $steps as $step ) {
                if ( ! is_array( $step ) ) continue;
                $mounted = ! empty( $step['mounted'] );
                echo '<li>' . esc_html( ucfirst( str_replace( '_', ' ', (string) ( $step['label'] ?? '' ) ) ) )
                    . ': <code dir="ltr">' . esc_html( (string) ( $step['ability_name'] ?? '' ) ) . '</code> — '
                    . esc_html( $mounted ? __( 'Registered, permission not yet checked', 'mad4b-site-control-plane' )
                        : __( 'Not registered on this site', 'mad4b-site-control-plane' ) )
                    . '</li>';
            }
            echo '</ol><p class="description">' . esc_html( (string) ( $task['user_guidance'] ?? '' ) )
                . '</p></details>';
        }
        echo '</section><section class="mad4b-remediation-panel" id="mad4b-pane-blockers" data-tab-panel="blockers" role="tabpanel" aria-labelledby="mad4b-tab-blockers" tabindex="0">';
        echo '<h2>Outstanding blockers</h2>';
		echo '<p><strong>' . esc_html__( 'Integrity', 'mad4b-site-control-plane' ) . ':</strong> '
			. esc_html( ! empty( $view['diagnostic_integrity_ready'] ) ? 'Verified observation' : 'Blocked: recheck source and providers' ) . '</p>';
		echo '<p><strong>Source:</strong> <code>' . esc_html( (string) ( $view['source_commit_sha'] ?? '' ) ) . '</code> <strong>Plan:</strong> <code>'
			. esc_html( (string) ( $view['plan_sha256'] ?? '' ) ) . '</code></p>';
		$issues = is_array( $view['plan_integrity_blockers'] ?? null ) ? $view['plan_integrity_blockers'] : array();
		if ( $issues ) echo '<div class="notice notice-error inline"><p>'
			. esc_html( implode( ', ', array_slice( $issues, 0, 15 ) ) ) . '</p></div>';
        $owners = array_unique( array_filter( array_map( static fn( $it ) => is_array( $it ) ? (string) ( $it['owner'] ?? '' ) : '', $items ) ) );
        sort( $owners, SORT_NATURAL | SORT_FLAG_CASE );
        echo '<div class="mad4b-blocker-controls"><label for="mad4b-blocker-search">Search gates and actions<input id="mad4b-blocker-search" type="search" placeholder="Gate, operation or ability…"></label>';
        echo '<label for="mad4b-blocker-owner">Responsible lane<select id="mad4b-blocker-owner"><option value="">All owners</option>';
        foreach ( $owners as $owner ) echo '<option value="' . esc_attr( $owner ) . '">' . esc_html( $owner ) . '</option>';
        echo '</select></label><span id="mad4b-blocker-results" role="status" aria-live="polite"></span></div>';
        echo '<div class="mad4b-responsive-table"><table id="mad4b-blocker-table" class="widefat striped"><thead><tr><th scope="col">Gate</th><th scope="col">Owner</th><th scope="col">Remediation</th><th scope="col">Executor evidence</th></tr></thead><tbody>';
		foreach ( array_slice( $items, 0, self::MAX_GATES ) as $item ) {
			if ( ! is_array( $item ) ) continue;
			$paths = is_array( $item['paths'] ?? null ) ? $item['paths'] : array();
            $gate_id = (string) ( $item['gate_id'] ?? '' );
            $owner = (string) ( $item['owner'] ?? '' );
            echo '<tr data-owner="' . esc_attr( $owner ) . '"><td data-label="Gate"><code>' . esc_html( $gate_id ) . '</code></td><td data-label="Owner">'
                . esc_html( $owner ) . '</td><td data-label="Remediation">';
			foreach ( array_slice( $paths, 0, 10 ) as $action ) {
				if ( ! is_array( $action ) ) continue;
				echo '<p><code>' . esc_html( (string) ( $action['action_id'] ?? '' ) ) . '</code> — '
					. esc_html( (string) ( $action['kind'] ?? '' ) ) . '</p>';
			}
			echo '</td><td data-label="Executor evidence">';
			foreach ( array_slice( $paths, 0, 10 ) as $action ) {
				if ( ! is_array( $action ) ) continue;
				echo '<p>' . esc_html( (string) ( $action['apply_ability'] ?? '' ) ) . ': '
					. esc_html( ! empty( $action['apply_registered'] ) ? 'Registered; separate approval required' : 'Missing or external executor' )
					. '</p>';
			}
			echo '</td></tr>';
		}
		if ( ! $items ) echo '<tr><td colspan="4">No blocked gates observed. This is not a release certificate.</td></tr>';
        echo '</tbody></table></div><p id="mad4b-no-blockers" class="mad4b-empty" hidden>No gates match your filters. Clear search or choose all owners.</p>';
        echo '</section></div>';
	}
    private static $owned_guidance = null;
    public static function read_ability_names() {
        if(!function_exists('wp_get_ability') || !(self::$owned_guidance instanceof WP_Ability))return array();
        $a=wp_get_ability(self::GUIDANCE_ABILITY);
        if($a!==self::$owned_guidance || $a->get_name()!==self::GUIDANCE_ABILITY || $a->get_category()!=='mad4b-read')return array();
        $m=$a->get_meta();
        if(($m['public']??null)!==false || ($m['show_in_rest']??null)!==false
           || ($m['mcp']['public']??null)!==false || ($m['mcp']['surface']??null)!=='read'
           || ($m['mcp']['non_authorizing']??null)!==true || ($m['annotations']['readonly']??null)!==true
           || ($m['annotations']['destructive']??null)!==false || ($m['annotations']['idempotent']??null)!==true)return array();
        return array($a->get_name());
    }

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_has_ability' ) ) return;
		$definitions = array(
			self::STATUS_ABILITY => array(
				'label' => 'Operational Remediation Status',
				'description' => 'Inspect canonical Staging and optional independent Live Acceptance, provider registration, next steps and missing evidence. No side effects.',
				'callback' => 'status',
				'properties' => array(
					'include_live_acceptance' => array( 'type' => 'boolean', 'default' => false ),
				),
				'required' => array(),
			),
			self::GUIDANCE_ABILITY => array(
				'label' => 'Operational Remediation Guidance',
				'description' => 'Read-only accountable next action and capability gaps. Never request approval for an unavailable route.',
				'callback' => 'guidance',
				'properties' => array(),
				'required' => array(),
			),
			self::PREPARE_ABILITY => array(
				'label' => 'Prepare Operational Remediation',
				'description' => 'Reject stale plans and select a site-bound governed adapter and independent postcondition. Never executes.',
				'callback' => 'prepare',
				'properties' => array(
					'action_id' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_]{0,95}$' ),
					'expected_plan_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					'expected_source_commit_sha' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{40}$' ),
					'include_live_acceptance' => array( 'type' => 'boolean', 'default' => false ),
				),
				'required' => array( 'action_id', 'expected_plan_sha256', 'expected_source_commit_sha' ),
			),
		);
		foreach ( $definitions as $ability => $definition ) {
			if ( wp_has_ability( $ability ) ) continue;
			$registered = wp_register_ability( $ability, array(
				'label' => $definition['label'],
				'description' => $definition['description'],
				'category' => 'mad4b-read',
				'execute_callback' => array( __CLASS__, $definition['callback'] ),
				'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
				'input_schema' => array(
					'type' => 'object',
					'properties' => $definition['properties'],
					'required' => $definition['required'],
					'additionalProperties' => false,
				),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array(
					'public' => false,
					'show_in_rest' => false,
					'mcp' => array( 'public' => false, 'type' => 'tool',
						'surface' => 'read', 'non_authorizing' => true ),
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			) );
            if($ability===self::GUIDANCE_ABILITY && $registered instanceof WP_Ability)self::$owned_guidance=$registered;
		}
	}

	/** A declared readback is not sufficient without registered readonly metadata. */
	public static function verified_readback_ability( $name ) {
		if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}\/[a-z][a-z0-9_-]{0,95}$/D', $name )
			|| ! function_exists( 'wp_get_ability' ) ) return false;
		$ability = wp_get_ability( $name );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) ) return false;
		$meta = $ability->get_meta();
		return is_array( $meta )
			&& isset( $meta['annotations']['readonly'] ) && true === $meta['annotations']['readonly']
			&& isset( $meta['mcp']['surface'] ) && 'read' === $meta['mcp']['surface']
			&& method_exists( $ability, 'check_permissions' )
			&& true === $ability->check_permissions( array() );
	}

	/** One safe handoff, selected from canonical already-collected gate evidence. */
	public static function primary_next_step( $integrity, array $issues, array $items, $native_ready, $live_requested, $live_ready ) {
		$common = array( 'read_only' => true, 'automatic_execution_allowed' => false,
			'owner_approval_created' => false, 'mutation_performed' => false,
			'no_blind_retry' => true, 'independent_readback_required' => true );
		if ( ! $integrity || $issues )
			return array_merge( $common, array(
				'state' => 'DIAGNOSTIC_INTEGRITY_FIRST',
				'why' => 'One or more source, site, or plan integrity checks are unresolved.',
				'next_ability' => 'mad4b/staging-certification-status',
				'focus_gate' => '',
				'blockers' => array_slice( array_values( $issues ), 0, 12 ),
			) );
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['gate_id'] ) ) continue;
			$paths = isset( $item['paths'] ) && is_array( $item['paths'] ) ? $item['paths'] : array();
			foreach ( $paths as $path ) {
				if ( ! is_array( $path ) ) continue;
				$action = isset( $path['action_id'] ) && is_string( $path['action_id'] )
					? $path['action_id'] : '';
				if ( ! preg_match( '/^[a-z][a-z0-9_]{0,95}$/D', $action ) ) continue;
				// No effectful tool is ever a next step. Its registered existence
				// is only a hint for a separate exact plan and human decision.
				$declared_readback = ! empty( $path['readback_registered'] )
					&& is_string( $path['readback_ability'] ?? null )
					? (string) $path['readback_ability'] : '';
				$readback = self::verified_readback_ability( $declared_readback )
					? $declared_readback : '';
				if ( '' !== $declared_readback && '' === $readback ) return array_merge(
					$common, array(
						'state' => 'READBACK_CONTRACT_UNVERIFIED',
						'why' => 'Declared readback is missing registered readonly metadata; do not execute or repeat a write.',
						'next_ability' => 'mad4b/operation-route-discover',
						'focus_gate' => (string) $item['gate_id'],
						'focus_action_id' => $action,
						'approval_required_if_mutation' => true,
					) );
				return array_merge( $common, array(
					'state' => $readback ? 'VERIFY_CURRENT_GATE_BEFORE_APPROVAL' :
						( ! empty( $path['apply_registered'] ) ? 'PREPARE_EXACT_GOVERNED_REVIEW'
						: 'DISCOVER_EXISTING_NATIVE_CAPABILITY' ),
					'why' => $readback
						? 'Read the current gate after prior or uncertain execution before approving any repeat.'
						: 'Inspect an existing governed route; no new standalone plugin or automatic mutation.',
					'next_ability' => $readback ?: ( ! empty( $path['apply_registered'] )
                        ? 'mad4b/operational-remediation-prepare' : 'mad4b/operation-route-discover' ),
					'focus_gate' => (string) $item['gate_id'],
					'focus_action_id' => $action,
					'approval_required_if_mutation' => true,
				) );
			}
			return array_merge( $common, array(
				'state' => 'CAPABILITY_GAP', 'why' => 'Blocked gate has no declared remediation route.',
				'next_ability' => 'mad4b/operation-route-discover',
				'focus_gate' => (string) $item['gate_id'] ) );
		}
		if ( ! $native_ready ) return array_merge( $common, array(
			'state' => 'VERIFY_NATIVE_STAGING_READINESS',
			'why' => 'No canonical blocked gate is listed but staging readiness is still unverified.',
			'next_ability' => 'mad4b/staging-certification-status', 'focus_gate' => '' ) );
		if ( $live_requested && ! $live_ready ) return array_merge( $common, array(
			'state' => 'EXTERNAL_BROWSER_ACCEPTANCE_REQUIRED',
			'why' => 'Staging gates alone do not certify frontend behavior or release acceptance.',
			'next_ability' => 'mad4b/browser-acceptance-plan', 'focus_gate' => '' ) );
		return array_merge( $common, array(
			'state' => 'GATES_OBSERVED_READY_NOT_RELEASE_CERTIFIED',
			'why' => 'Readiness is not a deployment certificate; independent acceptance is still required.',
			'next_ability' => 'mad4b/operational-acceptance-evidence', 'focus_gate' => '' ) );
	}

	/** Two independent observations. Disagreement is explicitly blocked. */
	public static function status( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! class_exists( 'MAD4B_SCP_Staging_Certification', false ) )
			return self::denied( 'staging_certification_unavailable' );
		$live = ! empty( $input['include_live_acceptance'] );
		$plan = MAD4B_SCP_Staging_Certification::convergence_plan( array(
			'include_live_acceptance' => $live,
			'include_authoritative_content' => false,
			'include_rendered_frontend' => false,
		) );
		$native = MAD4B_SCP_Staging_Certification::status( array( 'compact' => true ) );
		return self::reduce( $native, is_array( $plan ) ? $plan : array(), $live );
	}

    /** Guidance uses canonical status, not caller supplied approval flags. */
    public static function guidance( $input = array() ) {
        $view = self::status( array( 'include_live_acceptance' => false ) );
        return self::guidance_from_status( is_array( $view ) ? $view : array() );
    }

    public static function guidance_from_status( array $view ) {
        $next = is_array( $view['primary_next_step'] ?? null ) ? $view['primary_next_step'] : array();
        $items = is_array( $view['work_items'] ?? null ) ? $view['work_items'] : array();
        $gate = (string) ( $next['focus_gate'] ?? '' );
        $state = (string) ( $next['state'] ?? 'OBSERVATION_UNAVAILABLE' );
        $name = (string) ( $next['next_ability'] ?? '' );
        $route = '';
        $route_state = 'READBACK_UNAVAILABLE';
        // Do not offer a read tool as directly callable just because its
        // name exists. Required arguments need a separate exact plan.
        if ( self::GUIDANCE_ABILITY === $name || self::STATUS_ABILITY === $name ) {
            $route_state = 'RECURSIVE_GUIDANCE_ROUTE';
        } elseif ( self::verified_readback_ability( $name ) ) {
            $ability = wp_get_ability( $name );
            $schema = method_exists( $ability, 'get_input_schema' ) ? $ability->get_input_schema() : null;
            if ( ! is_array( $schema ) || 'object' !== ( $schema['type'] ?? '' )
                || ! function_exists( 'rest_validate_value_from_schema' ) ) {
                $route_state = 'READBACK_SCHEMA_UNVERIFIED';
            } elseif ( true !== rest_validate_value_from_schema( array(), $schema, 'guidance_input' ) ) {
                $route_state = 'EXACT_READBACK_INPUT_REQUIRED';
            } else {
                $route = $name;
                $route_state = 'EMPTY_INPUT_READBACK_VERIFIED';
            }
        }
        $lane = 'operator';
        foreach ( $items as $item ) {
            if ( is_array( $item ) && '' !== $gate && $gate === ( $item['gate_id'] ?? '' ) ) {
                $lane = (string) ( $item['owner'] ?? 'operator' );
                break;
            }
        }
        // This read-only surface has no evidence of an exact current approval
        // receiver. It must not present an unavailable approval as a user task.
        $integrity = true === ( $view['diagnostic_integrity_ready'] ?? false );
        $gap = in_array( $state, array( 'CAPABILITY_GAP', 'READBACK_CONTRACT_UNVERIFIED', 'DISCOVER_EXISTING_NATIVE_CAPABILITY' ), true );
        $next_action = ! $integrity ? 'RECONCILE_DIAGNOSTIC_EVIDENCE'
            : ( $gap || '' === $route ? 'REVIEW_CAPABILITY_GAP' : 'READ_REGISTERED_EVIDENCE' );
        $responsibility = $next_action === 'READ_REGISTERED_EVIDENCE' ? 'assistant_readback' : 'technical_operator';
        return array(
            'contract' => 'mad4b.operational-remediation-guidance.v1',
            'site_uuid' => (string) ( $view['site_uuid'] ?? '' ),
            'observed_state' => $state, 'focus_gate' => $gate, 'remediation_owner' => $lane,
            'next_action' => $next_action, 'responsibility' => $responsibility,
            'next_read_ability' => $route, 'read_ability_verified' => '' !== $route,
            'read_route_state' => $route_state,
            'approval_receiver_verified' => false, 'request_user_approval_now' => false,
            'user_action_state' => 'NO_VERIFIED_USER_ACTION',
            'guidance' => 'Inspect the verified readback or repair the missing technical capability. Request no approval until an independent exact approval receiver and current plan are verified.',
            'read_only' => true, 'authorizing' => false, 'mutation_performed' => false,
        );
    }

	public static function prepare( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$id = isset( $input['action_id'] ) ? (string) $input['action_id'] : '';
		$sha = isset( $input['expected_plan_sha256'] ) ? (string) $input['expected_plan_sha256'] : '';
		$source = isset( $input['expected_source_commit_sha'] ) ? (string) $input['expected_source_commit_sha'] : '';
		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,95}$/D', $id )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', $sha )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $source ) )
			return self::denied( 'invalid_exact_action_identity' );
		if ( ! class_exists( 'MAD4B_SCP_Staging_Certification', false ) )
			return self::denied( 'staging_certification_unavailable' );
		$plan = MAD4B_SCP_Staging_Certification::convergence_plan( array(
			'include_live_acceptance' => ! empty( $input['include_live_acceptance'] ),
			'include_authoritative_content' => false,
			'include_rendered_frontend' => false,
		) );
		return self::prepare_from_plan( is_array( $plan ) ? $plan : array(), $id, $sha, $source );
	}

	/**
	 * Pure plan reducer for an independent second canonical observation.
	 * It does not accept caller-provided "ready" flags as release evidence.
	 */
	public static function reduce( array $native, array $plan, $live_requested = false ) {
		$binding = isset( $plan['plan_binding'] ) && is_array( $plan['plan_binding'] )
			? $plan['plan_binding'] : array();
		$plan_sha = (string) ( $plan['plan_sha256'] ?? '' );
		$source_sha = (string) ( $binding['source_commit_sha'] ?? '' );
		$identity = ! empty( $binding['nonproduction_site_ready'] )
			&& 'staging' === (string) ( $binding['environment'] ?? '' )
			&& (bool) preg_match( '/^[a-f0-9]{40}$/D', $source_sha )
			&& (bool) preg_match( '/^[a-f0-9]{64}$/D', $plan_sha )
			&& is_string( $binding['site_origin'] ?? null ) && '' !== $binding['site_origin']
			&& (bool) preg_match( '/^[a-f0-9]{64}$/D', (string) ( $binding['site_profile_digest'] ?? '' ) )
			&& (bool) preg_match( '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', (string) ( $binding['site_uuid'] ?? '' ) );
		$native_gates = is_array( $native['gates'] ?? null ) ? $native['gates'] : array();
		$blocking = is_array( $plan['blocking_gates'] ?? null ) ? $plan['blocking_gates'] : array();
		$coverage = is_array( $plan['gate_action_coverage'] ?? null ) ? $plan['gate_action_coverage'] : array();
		$actions = is_array( $plan['actions'] ?? null ) ? $plan['actions'] : array();
		$issues = is_array( $plan['plan_integrity_blockers'] ?? null )
			? array_values( $plan['plan_integrity_blockers'] ) : array( 'plan_integrity_unavailable' );
		if ( count( $native_gates ) > self::MAX_GATES || count( $blocking ) > self::MAX_GATES
			|| count( $actions ) > self::MAX_ACTIONS ) $issues[] = 'remediation_inventory_limit_exceeded';
		if ( ! $identity ) $issues[] = 'exact_staging_site_binding_unavailable';
		if ( ! isset( $native['gates'], $native['ready'] ) || ! is_array( $native['gates'] )
			|| ! isset( $plan['blocking_gates'], $plan['actions'], $plan['gate_action_coverage'] )
			|| ! is_array( $plan['blocking_gates'] ) || ! is_array( $plan['actions'] )
			|| ! is_array( $plan['gate_action_coverage'] ) )
			$issues[] = 'canonical_gate_registry_unavailable';
		if ( ! empty( $plan['dispatch_allowed'] ) || ! empty( $plan['autonomous_mutation_authorized'] ) )
			$issues[] = 'remediation_plan_attempts_self_authorization';
		$blocked = array();
		foreach ( array_slice( $blocking, 0, self::MAX_GATES ) as $gate ) {
			if ( ! is_string( $gate ) || ! preg_match( '/^[a-z][a-z0-9_]{0,95}$/D', $gate ) ) {
				$issues[] = 'invalid_remediation_gate_name';
				continue;
			}
			if ( isset( $blocked[ $gate ] ) ) $issues[] = 'duplicate_blocking_gate:' . $gate;
			$blocked[ $gate ] = true;
		}
		// Convergence augments Staging with Host/Developer and independent Live.
		// Compare only shared native gate IDs; a new gate is not a disagreement.
		foreach ( array_slice( $native_gates, 0, self::MAX_GATES, true ) as $id => $gate ) {
			if ( ! is_array( $gate ) || ! is_string( $id ) ) {
				$issues[] = 'invalid_native_gate';
				continue;
			}
			$native_ready = ! empty( $gate['ready'] );
			if ( $native_ready === isset( $blocked[ $id ] ) )
				$issues[] = 'native_convergence_readiness_conflict:' . $id;
		}
		$by_id = array();
		foreach ( array_slice( $actions, 0, self::MAX_ACTIONS ) as $action ) {
			if ( ! is_array( $action ) || ! is_string( $action['action_id'] ?? null ) ) {
				$issues[] = 'invalid_remediation_action';
				continue;
			}
			$key = $action['action_id'];
			if ( isset( $by_id[ $key ] ) ) $issues[] = 'duplicate_remediation_action:' . $key;
			if ( ! empty( $action['automatic_execution_allowed'] )
				|| ! empty( $action['authorizing'] ) || ! empty( $action['mutation_performed'] ) )
				$issues[] = 'unauthorized_plan_action:' . $key;
			$by_id[ $key ] = $action;
		}
		$items = array();
		foreach ( array_keys( $blocked ) as $gate_id ) {
			$action_ids = is_array( $coverage[ $gate_id ] ?? null ) ? $coverage[ $gate_id ] : array();
			$owner = 'operator';
			if ( isset( $native_gates[ $gate_id ] ) && is_array( $native_gates[ $gate_id ] ) )
				$owner = (string) ( $native_gates[ $gate_id ]['remediation_owner'] ?? $owner );
			$paths = array();
			if ( count( $action_ids ) > 32 ) $issues[] = 'remediation_gate_action_limit_exceeded:' . $gate_id;
			$seen_paths = array();
			foreach ( array_slice( $action_ids, 0, 32 ) as $id ) {
				if ( ! is_string( $id ) || ! isset( $by_id[ $id ] ) ) {
					$issues[] = 'missing_remediation_action_for_gate:' . $gate_id;
					continue;
				}
				$action = $by_id[ $id ];
				if ( isset( $seen_paths[ $id ] ) || ! is_array( $action['target_gates'] ?? null )
					|| ! in_array( $gate_id, $action['target_gates'], true ) ) {
					$issues[] = 'remediation_action_binding_conflict:' . $gate_id . ':' . $id;
					continue;
				}
				$seen_paths[ $id ] = true;
				$paths[] = array(
					'action_id' => $id,
					'kind' => (string) ( $action['kind'] ?? 'unknown' ),
					'executor' => (string) ( $action['executor'] ?? 'operator' ),
					'apply_ability' => (string) ( $action['apply_ability'] ?? '' ),
					'apply_registered' => ! empty( $action['apply_ability_registered'] ),
					'readback_ability' => (string) ( $action['readback_ability'] ?? '' ),
					'readback_registered' => ! empty( $action['readback_ability_registered'] ),
					'owner_approval_required' => ! empty( $action['human_decision_required'] ),
					'no_automatic_execution' => true,
				);
			}
			if ( ! $paths ) $issues[] = 'uncovered_remediation_gate:' . $gate_id;
			$items[] = array(
				'gate_id' => $gate_id,
				'owner' => $owner,
				'status' => $paths ? 'NEEDS_EVIDENCE_OR_SEPARATE_AUTHORITY' : 'NO_REGISTERED_REMEDIATION_PATH',
				'paths' => $paths,
			);
		}
		$issues = array_values( array_unique( $issues ) );
		$domains = is_array( $plan['readiness_domains'] ?? null ) ? $plan['readiness_domains'] : array();
		$overlay = is_array( $plan['live_acceptance_overlay'] ?? null ) ? $plan['live_acceptance_overlay'] : array();
		$live_ready = ! $live_requested || ( ! empty( $overlay['included'] ) && ! empty( $overlay['ready'] ) );
		$verified = $identity && ! $issues && ! empty( $plan['gate_coverage_complete'] );
		return array(
			'contract' => self::CONTRACT,
			'state' => ! $verified ? 'DIAGNOSTIC_INTEGRITY_BLOCKED'
				: ( $items ? 'REMEDIATION_REQUIRED'
					: ( ! empty( $native['ready'] ) && ! empty( $plan['current_ready'] )
						? 'OBSERVED_STAGING_GATES_READY' : 'NATIVE_STAGING_EVIDENCE_PENDING' ) ),
			'diagnostic_integrity_ready' => $verified,
			'native_staging_ready' => ! empty( $native['ready'] ),
			'staging_release_gates_ready' => $verified && ! $items && ! empty( $native['ready'] ) && ! empty( $plan['current_ready'] ),
			'live_acceptance_included' => ! empty( $overlay['included'] ),
			'live_acceptance_ready' => $live_requested && $live_ready,
			'full_release_certified' => false,
			'ready_for_automatic_repair' => false,
			'plan_sha256' => $plan_sha,
			'source_commit_sha' => $source_sha,
			'site_uuid' => (string) ( $binding['site_uuid'] ?? '' ),
			'site_profile_digest' => (string) ( $binding['site_profile_digest'] ?? '' ),
			'readiness_domains' => $domains,
			'blocking_gates' => array_keys( $blocked ),
			'work_items' => $items,
			'primary_next_step' => self::primary_next_step( $verified, $issues, $items,
                ! empty( $native['ready'] ) && ! empty( $plan['current_ready'] ),
                $live_requested, $live_ready ),
			'plan_integrity_blockers' => $issues,
			'reverify_ability' => 'mad4b/staging-convergence-verify',
			'prepare_ability' => self::PREPARE_ABILITY,
			'read_only' => true, 'authorizing' => false,
			'mutation_performed' => false, 'production_mutation_performed' => false,
		);
	}

	/**
	 * Pure exact-source action selection. Outputs *descriptive handoff*, not
	 * a grant, command, token, request for authority or remote executable.
	 */
	public static function prepare_from_plan( array $plan, $id, $sha, $source ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_]{0,95}$/D', $id )
			|| ! is_string( $sha ) || ! preg_match( '/^[a-f0-9]{64}$/D', $sha )
			|| ! is_string( $source ) || ! preg_match( '/^[a-f0-9]{40}$/D', $source ) )
			return self::denied( 'invalid_exact_action_identity' );
		$binding = is_array( $plan['plan_binding'] ?? null ) ? $plan['plan_binding'] : array();
		$current_sha = (string) ( $plan['plan_sha256'] ?? '' );
		$current_source = (string) ( $binding['source_commit_sha'] ?? '' );
		if ( strlen( $current_sha ) !== 64 || ! hash_equals( $current_sha, $sha )
			|| strlen( $current_source ) !== 40 || ! hash_equals( $current_source, $source ) )
			return self::denied( 'REPLAN_REQUIRED' );
		if ( empty( $binding['nonproduction_site_ready'] ) || 'staging' !== (string) ( $binding['environment'] ?? '' )
			|| ! is_string( $binding['site_origin'] ?? null ) || '' === $binding['site_origin']
			|| ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $binding['site_profile_digest'] ?? '' ) )
			|| ! preg_match( '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', (string) ( $binding['site_uuid'] ?? '' ) )
			|| empty( $plan['gate_coverage_complete'] ) || ! empty( $plan['plan_integrity_blockers'] )
			|| ! empty( $plan['dispatch_allowed'] ) || ! empty( $plan['autonomous_mutation_authorized'] ) )
			return self::denied( 'SITE_OR_PLAN_INTEGRITY_DENIED' );
		if ( ! is_array( $plan['actions'] ?? null ) || ! is_array( $plan['blocking_gates'] ?? null )
			|| count( $plan['actions'] ) > self::MAX_ACTIONS || count( $plan['blocking_gates'] ) > self::MAX_GATES )
			return self::denied( 'remediation_inventory_limit_or_shape_invalid' );
		$matching = array();
		foreach ( $plan['actions'] as $row ) {
			if ( is_array( $row ) && ( $row['action_id'] ?? '' ) === $id ) $matching[] = $row;
		}
		if ( count( $matching ) !== 1 ) return self::denied( 'ACTION_NOT_UNIQUELY_AVAILABLE' );
		$row = $matching[0];
		$open_gates = is_array( $plan['blocking_gates'] ?? null ) ? $plan['blocking_gates'] : array();
		$target_gates = is_array( $row['target_gates'] ?? null ) ? $row['target_gates'] : array();
		if ( ! $target_gates || count( $target_gates ) > 32
			|| array_diff( $target_gates, $open_gates ) )
			return self::denied( 'ACTION_NOT_BOUND_TO_OPEN_GATE' );
		if ( ! empty( $row['authorizing'] ) || ! empty( $row['mutation_performed'] )
			|| ! empty( $row['automatic_execution_allowed'] ) )
			return self::denied( 'ACTION_ATTEMPTS_SELF_AUTHORIZATION' );
		$apply = is_string( $row['apply_ability'] ?? null ) ? $row['apply_ability'] : '';
		$registered = ! empty( $row['apply_ability_registered'] );
		$readback = is_string( $row['readback_ability'] ?? null ) ? $row['readback_ability'] : '';
		$mode = '' !== $apply && ! $registered ? 'PROVIDER_DISCOVERY_REQUIRED'
			: ( '' !== $apply ? 'SEPARATE_GOVERNED_APPROVAL_REQUIRED'
				: 'EXTERNAL_OR_OWNER_EVIDENCE_REQUIRED' );
		return array(
			'contract' => self::CONTRACT . '.preparation.v1',
			'state' => $mode,
			'action_id' => $id,
			'kind' => (string) ( $row['kind'] ?? 'unknown' ),
			'executor' => (string) ( $row['executor'] ?? 'operator' ),
			'target_gates' => array_values( array_slice( is_array( $row['target_gates'] ?? null ) ? $row['target_gates'] : array(), 0, 32 ) ),
			'apply_ability' => $apply,
			'apply_ability_registered' => $registered,
			'readback_ability' => $readback,
			'readback_registered' => ! empty( $row['readback_ability_registered'] ),
			'expected_plan_sha256' => $sha,
			'expected_source_commit_sha' => $source,
			'site_uuid' => (string) $binding['site_uuid'],
			'site_profile_digest' => (string) $binding['site_profile_digest'],
			'next_step' => 'Authorize a separate adapter-specific plan and invoke that adapter only after its own exact runtime and approval checks. Then reread Staging certification and replan.',
			'ready_for_dispatch' => false, 'approval_issued' => false,
			'full_release_certified' => false, 'authorizing' => false,
			'read_only' => true, 'mutation_performed' => false,
			'production_mutation_performed' => false,
		);
	}

	private static function denied( $reason ) {
		return array(
			'contract' => self::CONTRACT,
			'state' => 'DENIED',
			'blockers' => array( (string) $reason ),
			'ready_for_dispatch' => false, 'full_release_certified' => false,
			'authorizing' => false, 'read_only' => true,
			'mutation_performed' => false, 'production_mutation_performed' => false,
		);
	}
}

// Definition-only admin navigation; no lifecycle work on frontend requests.
if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry', false ) )
	MAD4B_SCP_Admin_Route_Registry::register( 'mad4b-operational-remediation', 'manage_options' );
