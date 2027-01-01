<?php
/** Full admin surface smoke: real disposable WordPress, never live certification. */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) throw new RuntimeException( 'Disposable administrator WordPress required.' );
require_once ABSPATH . 'wp-admin/includes/admin.php';
// This disposable test exercises both administrator and company-operations
// routes. An administrator role alone need not carry the company capability.
$fixture_actor = wp_get_current_user();
$fixture_company_cap = 'mad4b_manage_company_operations';
$fixture_added_cap = ! current_user_can( $fixture_company_cap );
$fixture_previous_caps = $fixture_actor->caps;
if ( $fixture_added_cap ) $fixture_actor->add_cap( $fixture_company_cap );
register_shutdown_function( static function () use ( $fixture_actor, $fixture_company_cap, $fixture_added_cap, $fixture_previous_caps ) {
    if ( ! $fixture_added_cap ) return;
    if ( array_key_exists( $fixture_company_cap, $fixture_previous_caps ) ) $fixture_actor->add_cap( $fixture_company_cap, $fixture_previous_caps[$fixture_company_cap] );
    else $fixture_actor->remove_cap( $fixture_company_cap );
} );
set_current_screen( 'dashboard' );
$GLOBALS['menu'] = array(); $GLOBALS['submenu'] = array(); $GLOBALS['admin_page_hooks'] = array(); $GLOBALS['_registered_pages'] = array();
do_action( 'admin_menu' );
$assertions = 0; $renders = 0; $requests = 0; $render_failures = array(); $rendered_control_counts = array();
$check = static function ( $ok, $message ) use ( &$assertions ) { ++$assertions; if ( ! $ok ) throw new RuntimeException( $message ); };
$stop_http = static function () use ( &$requests ) { ++$requests; return new WP_Error( 'admin_smoke_outbound_denied', 'Ordinary page rendering must use local or cached evidence.' ); };
add_filter( 'pre_http_request', $stop_http, PHP_INT_MAX );
set_error_handler( static function ( $severity, $message, $file, $line ) { if ( ( error_reporting() & $severity ) && false !== strpos( $file, 'mad4b-site-control-plane/' ) ) throw new ErrorException( $message, 0, $severity, $file, $line ); } );
$pages = array(
	'mad4b-assistant-workspace' => array( 'MAD4B_SCP_Assistant_Operator_Workspace', 'render', array( '' ) ),
	'mad4b-provider-connections' => array( 'MAD4B_SCP_Provider_Connections_Admin_UI', 'render', array( '' ) ),
	'mad4b-operational-remediation' => array( 'MAD4B_SCP_Operational_Remediation', 'render_page', array( '' ) ),
	'mad4b-control-plane' => array( 'MAD4B_SCP_Admin_UI', 'render_page', array( 'overview', 'tasks', 'controls', 'agents', 'approvals', 'mutations', 'consent', 'history', 'audit' ) ),
	'mad4b-control-plane-security' => array( 'MAD4B_SCP_Security_Forensics', 'render', array( 'overview', 'file-integrity', 'activity-audit', 'plugin-guardian', 'threat-scanner', 'incidents', 'evidence-vault', 'policies' ) ),
	'mad4b-control-plane-context' => array( 'MAD4B_SCP_Context_Admin_UI', 'render_page', array( 'overview', 'google-drive', 'sources', 'assets', 'quality', 'intelligence' ) ),
	'mad4b-mcp-principal-mode' => array( 'MAD4B_SCP_Delegation_Mode', 'page', array( '' ) ),
	'mad4b-control-plane-connection' => array( 'MAD4B_SCP_Connection_Admin_UI', 'render_page', array( 'readiness', 'oauth', 'endpoints', 'isolation', 'certification' ) ),
	'mad4b-control-plane-chatgpt' => array( 'MAD4B_SCP_ChatGPT_Connection_Admin_UI', 'render_page', array( '' ) ),
	'mad4b-direct-access-profile' => array( 'MAD4B_SCP_Direct_Profile', 'render_page', array( '' ) ),
	// Source-owned read-only/admin forms introduced after the original page census.
	// Render real handlers: do not hide newly registered pages from coverage.
	'mad4b-content-readiness-alerts' => array( 'MAD4B_SCP_Content_Readiness_Alerts', 'render', array( '' ) ),
	'mad4b-content-readiness-workflow' => array( 'MAD4B_SCP_Readiness_Workflow_Options', 'render', array( '' ) ),
	'mad4b-content-completeness' => array( 'MAD4B_SCP_Content_Completeness', 'render', array( '' ) ),
	'mad4b-frontend-impact-priority' => array( 'MAD4B_SCP_Frontend_Impact_Priority', 'admin', array( '' ) ),
	'mad4b-control-plane-content-pipeline' => array( 'MAD4B_SCP_Dynamic_Content_Pipeline_Admin', 'render', array( '' ) ),
	'mad4b-control-plane-site-profile' => array( 'MAD4B_SCP_Site_Profile_Admin', 'render_page', array( '' ) ),
	'mad4b-control-plane-performance' => array( 'MAD4B_SCP_Admin_Query_Performance_UI', 'render_page', array( '' ) ),
	'mad4b-control-plane-skills' => array( 'MAD4B_SCP_Skills_Admin_UI', 'render_page', array( '' ) ),
	'mad4b-skills-operations' => array( 'MAD4B_SCP_Skills_Admin_UI', 'render_operations_page', array( '' ) ),
	'mad4b-readiness-scopes' => array( 'MAD4B_SCP_Readiness_Scopes', 'screen', array( '' ) ),
	'mad4b-browser-acceptance' => array( 'MAD4B_SCP_Browser_Acceptance_Admin_UI', 'render_page', array( '' ) ),
	'mad4b-control-plane-oauth-canary' => array( 'MAD4B_SCP_Local_OAuth_Browser_Canary', 'render_page', array( '' ) ),
	'mad4b-runtime-components' => array( 'MAD4B_SCP_Runtime_Components_Admin_UI', 'render_page', array( 'overview', 'core', 'plugins', 'mu-plugins', 'drop-ins', 'themes', 'astra', 'maintenance' ) ),
	'mad4b-adapter-coverage' => array( 'MAD4B_SCP_Adapter_Coverage_Admin_UI', 'render_page', array( 'overview', 'installed', 'priority', 'functional', 'mcp-routes', 'capabilities', 'native-peers', 'route-preview', 'requests' ) ),
	'mad4b-operator-control-center' => array( 'MAD4B_SCP_Operator_Control_Center', 'render_page', array( '' ) ),
	'mad4b-optional-governance-options' => array( 'MAD4B_SCP_Optional_Governance', 'page', array( '' ) ),
	'mad4b-approval-decisions' => array( 'MAD4B_SCP_Approval_Decision_Admin', 'render_page', array( 'actionable', 'history' ) ),
	'mad4b-search-intelligence' => array( 'MAD4B_SCP_Search_Experience', 'render', MAD4B_SCP_Search_Context::policy()['section_order'] ),
	'mad4b-growth-providers' => array( 'MAD4B_SCP_G5_External_Providers', 'render', array( '' ) ),
	'mad4b-ai-knowledge-workspace' => array( 'MAD4B_SCP_G6_Acceptance', 'render', array( '' ) ),
	'mad4b-plugin-deployment' => array( 'MAD4B_SCP_Cross_Plugin_Admin', 'render', array( '' ) ),
    // These three pages were registered through the shared Admin Route
    // Registry; smoke each real page as soon as it becomes discoverable.
    'mad4b-market-profiles' => array( 'MAD4B_SCP_Market_Profiles', 'admin_page', array( '' ) ),
    'mad4b-season-calendar' => array( 'MAD4B_SCP_Season_Calendar', 'admin_page', array( '' ) ),
    'mad4b-source-hub' => array( 'MAD4B_SCP_Source_Hub', 'admin_page', array( '' ) ),
    'mad4b-site-promotion' => array( 'MAD4B_SCP_Site_Promotion_Admin', 'render', array( '' ) ),
    'mad4b-scp-dynamic-enrichment' => array( 'MAD4B_SCP_Dynamic_Enrichment_Rules', 'render_page', array( '' ) ),
);
$routes = MAD4B_SCP_Admin_Route_Registry::routes();
$check( ! array_diff( array_keys( $routes ), array_keys( $pages ) ) && ! array_diff( array_keys( $pages ), array_keys( $routes ) ), 'Every declared page must have a smoke case. Missing: ' . implode( ', ', array_diff( array_keys( $routes ), array_keys( $pages ) ) ) . '; stale: ' . implode( ', ', array_diff( array_keys( $pages ), array_keys( $routes ) ) ) );
// Keep discovered provider tabs synchronized with their rendered callback smoke cases.
$nav_definitions = MAD4B_SCP_Admin_Navigation_Manifest::definitions();
$adapter_manifest_tabs = $nav_definitions['mad4b-adapter-coverage'][4] ?? array();
$check( $adapter_manifest_tabs === $pages['mad4b-adapter-coverage'][2],
    'Provider Coverage tab manifest and disposable WordPress render cases must match exactly.' );
$workspaces = MAD4B_SCP_Admin_Workspace::inventory();
$check( ! array_diff( array_keys( $routes ), array_keys( $workspaces ) ) && ! array_diff( array_keys( $workspaces ), array_keys( $routes ) ), 'Every registered page is discoverable for the authorized disposable actor. Missing: ' . implode( ', ', array_diff( array_keys( $routes ), array_keys( $workspaces ) ) ) );
foreach ( $workspaces as $slug => $workspace ) {
	$_GET = array( 'page' => $slug );
	$check( $slug === MAD4B_SCP_Admin_Workspace::current_page(), 'Workspace exact route and capability: ' . $slug );
	$check( false !== strpos( $workspace['url'], 'admin.php?page=' ) && false === $workspace['authorizing'], 'Workspace canonical, non-authorizing URL: ' . $slug );
}
$_GET = array( 'page' => 'mad4b-unregistered' );
$check( '' === MAD4B_SCP_Admin_Workspace::current_page(), 'An unregistered prefix match receives no workspace.' );
$_GET = array( 'page' => array( 'mad4b-control-plane' ) );
$check( '' === MAD4B_SCP_Admin_Workspace::current_page(), 'Nested route input is rejected.' );
$before_profile = get_option( MAD4B_SCP_Site_Profile::OPTION );
$before_pipeline = get_option( MAD4B_SCP_Dynamic_Content_Pipeline::OPTION );
$before_optional = get_option( MAD4B_SCP_Optional_Governance::OPTION, null );
$malformed = array();
foreach ( array( 'agent', 'folder', 'mode_filter', 'category_filter', 'review_filter', 'status_filter', 'asset_search', 'intel_action', '_wpnonce', 'category', 'query', 'task_scope', 'asset_id', 'skill', 'level', 'target', 'paged', 'profile_id', 'section', 'mad4b_notice', 'mad4b_error', 'mad4b_pipeline_saved', 'mad4b_pipeline_error', 'mad4b_site_profile', 'mad4b_skill_notice', 'mad4b_skill_error', 'saved', 'mad4b_decision_result', 'mad4b_decision_status', 'mad4b_notice_receipt', 'mad4b_performance_apply', 'mad4b_runtime_release_set', 'mad4b_runtime_release_detail', 'mad4b_provider_notice', 'mad4b_provider_operation', 'plugin_file', 'ability', 'dimension', 'expected_graph_sha256', 'offset' ) as $key ) $malformed[ $key ] = array( 'nested' => array( 'invalid' ) );
$render = static function ( $slug, array $page, array $query ) use ( &$renders, &$rendered_control_counts, $check ) {
	$_GET = array_merge( array( 'page' => $slug ), $query ); $_POST = array(); $_REQUEST = $_GET;
	set_current_screen( 'mad4b-control-plane_page_' . $slug );
	ob_start();
	try { call_user_func( array( $page[0], $page[1] ) ); MAD4B_SCP_MCP_Registration_Diagnostics_Admin::render(); MAD4B_SCP_Runtime_Release_Set::admin_notice(); $html = ob_get_clean(); }
	catch ( Throwable $error ) { ob_end_clean(); throw new RuntimeException( $slug . ': ' . $error->getMessage() . ' (' . basename( $error->getFile() ) . ':' . $error->getLine() . ')', 0, $error ); }
	++$renders; $check( false !== strpos( $html, '<h1>' ), $slug . ': page renders a title' );
	$check( ! preg_match( '#/wp-admin/mad4b-[a-z-]+["?]#', $html ), $slug . ': canonical admin URLs' );
	$doc = new DOMDocument(); @$doc->loadHTML( '<!doctype html><html><body>' . $html . '</body></html>' ); $xpath = new DOMXPath( $doc );
	// Discover real rendered controls rather than equating a route with its
	// form fields/buttons. This is a census, never a JS click or effect pass.
	$key = $slug . ':' . (string) ( $query['tab'] ?? $query['section'] ?? $query['view'] ?? 'default' );
	$rendered_control_counts[ $key ] = array(
		'forms' => $xpath->query( '//form' )->length,
		'buttons' => $xpath->query( '//button | //input[@type="submit"] | //input[@type="button"]' )->length,
		'fields' => $xpath->query( '//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea' )->length,
		'links' => $xpath->query( '//a[@href]' )->length,
		'js_events_tested' => false,
		'field_write_execution_tested' => false,
	);
	foreach ( $xpath->query( '//form[translate(@method,"POST","post")="post"]' ) as $form ) {
		$check( $xpath->query( './/input[contains(@name,"nonce")]', $form )->length > 0, $slug . ': every write form has a nonce' );
		if ( false !== strpos( $form->getAttribute( 'action' ), 'admin-post.php' ) ) foreach ( $xpath->query( './/input[@name="action"]', $form ) as $action ) $check( false !== has_action( 'admin_post_' . $action->getAttribute( 'value' ) ), $slug . ': submitted admin action is registered: ' . $action->getAttribute( 'value' ) );
	}
	return $html;
};
$probe_render = static function ( $slug, array $page, array $query ) use ( $render, &$render_failures ) {
	try { return $render( $slug, $page, $query ); }
	catch ( Throwable $error ) { $render_failures[] = $error->getMessage(); fwrite( STDERR, 'Admin page smoke: ' . $error->getMessage() . "\n" ); return ''; }
};
foreach ( $pages as $slug => $page ) {
	// This company page requires exact enrolled origin. Exercise its renderer
	// after the explicit disposable Site Profile enrollment below.
	if ( 'mad4b-skills-operations' === $slug ) continue;
	foreach ( $page[2] as $tab ) {
		$key = in_array( $slug, array( 'mad4b-search-intelligence', 'mad4b-control-plane-security' ), true ) ? 'section' : ( 'mad4b-approval-decisions' === $slug ? 'view' : 'tab' );
		$probe_render( $slug, $page, array( $key => $tab ) );
		$probe_render( $slug, $page, array_merge( $malformed, array( $key => $tab ) ) );
	}
	$probe_render( $slug, $page, array( 'tab' => array( 'invalid' ), 'view' => array( 'invalid' ), 'section' => array( 'invalid' ) ) );
}
$_GET = array( 'mad4b_notice_receipt' => MAD4B_SCP_Admin_Experience::notice_receipt( 'test-page', 'saved', 'state-a' ) );
$check( MAD4B_SCP_Admin_Experience::notice_verified( 'test-page', 'saved', 'state-a' ), 'Issued notice verifies exact actor/view.' );
$check( ! MAD4B_SCP_Admin_Experience::notice_verified( 'test-page', 'saved', 'state-b' ) && ! MAD4B_SCP_Admin_Experience::notice_verified( 'other-page', 'saved', 'state-a' ), 'Stale view and cross-page notices denied.' );
$_GET['mad4b_notice_receipt'] .= '0';
$check( ! MAD4B_SCP_Admin_Experience::notice_verified( 'test-page', 'saved', 'state-a' ), 'Tampered notice denied.' );
// A query flag is not a verified successful save or an Audit v2 receipt.
foreach ( array( '1', 'unchanged' ) as $saved_flag ) {
    $html = $render( 'mad4b-optional-governance-options', $pages['mad4b-optional-governance-options'], array( 'saved' => $saved_flag ) );
    $check( false === strpos( $html, 'Advisory options saved and audited.' )
        && false === strpos( $html, 'No new mutation, audit or revision was needed.' ),
        'Forged Optional Governance saved URL must not manufacture success or audit evidence.' );
}
$html = $render( 'mad4b-browser-acceptance', $pages['mad4b-browser-acceptance'], array( 'saved' => '1' ) );
$check( false === strpos( $html, 'Preference saved; execution and browser acceptance remain separately unverified.' ), 'Forged Browser Acceptance URL success denied.' );
$check( false !== strpos( $html, 'expected_configuration_revision' ), 'Browser preference form binds current revision.' );
$html = $render( 'mad4b-control-plane-content-pipeline', $pages['mad4b-control-plane-content-pipeline'], array( 'mad4b_pipeline_saved' => '1' ) );
$check( false === strpos( $html, 'Pipeline settings saved and verified.' ), 'A GET flag cannot fabricate pipeline success.' );
$html = $render( 'mad4b-control-plane-context', $pages['mad4b-control-plane-context'], array( 'mad4b_notice' => 'google_connected' ) );
$check( false === strpos( $html, 'Google Drive connected. Access mode:' ), 'A GET flag cannot fabricate Google connection.' );
$html = $render( 'mad4b-runtime-components', $pages['mad4b-runtime-components'], array( 'tab' => 'maintenance', 'mad4b_runtime_release_set' => 'committed' ) );
$check( false === strpos( $html, 'MAD4B runtime release set: committed' ), 'A GET flag cannot fabricate an installed runtime release.' );
$html = $render( 'mad4b-control-plane-performance', $pages['mad4b-control-plane-performance'], array( 'mad4b_performance_apply' => 'queued' ) );
$check( false === strpos( $html, 'Maintenance request: queued' ), 'A GET flag cannot fabricate worker admission.' );
$check( $before_profile === get_option( MAD4B_SCP_Site_Profile::OPTION ) && $before_pipeline === get_option( MAD4B_SCP_Dynamic_Content_Pipeline::OPTION ), 'GET rendering preserves Site Profile and pipeline settings.' );
$check( $before_optional === get_option( MAD4B_SCP_Optional_Governance::OPTION, null ), 'Optional Governance GET rendering must not persist settings or grants.' );
$old_home = get_option( 'home' ); $old_siteurl = get_option( 'siteurl' );
update_option( 'home', 'https://asi-disposable.test' ); update_option( 'siteurl', 'https://asi-disposable.test' );
$enrolled = MAD4B_SCP_Site_Profile::save_current_site( array( 'environment' => 'staging', 'display_name' => 'Disposable admin acceptance', 'oauth_enabled' => false, 'skills_enabled' => false, 'write_enabled' => false ) );
$check( ! is_wp_error( $enrolled ) && MAD4B_SCP_Search_Runtime::can_configure(), 'Explicit disposable enrollment enables local configuration without remote writes.' );
$check( MAD4B_SCP_Skill_Registry::catalog_enabled(), 'Disposable enrollment establishes exact Skill catalog scope.' );
$check( current_user_can( 'mad4b_manage_company_operations' ), 'Company operations smoke requires the existing company capability.' );
foreach ( array( array(), array( 'skill_offset' => '50' ), array_merge( $malformed, array( 'skill_offset' => array( 'invalid' ) ) ), array( 'tab' => array( 'invalid' ), 'view' => array( 'invalid' ), 'section' => array( 'invalid' ) ) ) as $query ) {
    $probe_render( 'mad4b-skills-operations', $pages['mad4b-skills-operations'], $query );
}
$saved = MAD4B_SCP_Search_Profile_Admin::save( array( 'operation' => 'create', 'profile_id' => 'disposable.admin.profile', 'expected_revision' => '0', 'brand_id' => '', 'market_id' => 'sample-market', 'market_country' => 'GB', 'languages' => 'en,ar', 'engines' => 'google', 'providers' => array() ) );
$check( ! is_wp_error( $saved ), 'Real WordPress saves and verifies the first paused profile.' );
$check( ! $saved['profile']['enabled'] && $saved['profile']['provider_policy']['freeze_spend'], 'Real WordPress draft remains paused with spend frozen.' );
$enrolled_profile = get_option( MAD4B_SCP_Site_Profile::OPTION );
$authority = get_option( MAD4B_SCP_Staging_Write_Authority::OPTION );
foreach ( $pages['mad4b-search-intelligence'][2] as $section ) {
	$probe_render( 'mad4b-search-intelligence', $pages['mad4b-search-intelligence'], array( 'section' => $section ) );
	$probe_render( 'mad4b-search-intelligence', $pages['mad4b-search-intelligence'], array( 'section' => $section, 'profile_id' => 'disposable.admin.profile', 'mad4b_notice_receipt' => array( 'invalid' ) ) );
}
$check( $enrolled_profile === get_option( MAD4B_SCP_Site_Profile::OPTION ) && $authority === get_option( MAD4B_SCP_Staging_Write_Authority::OPTION ), 'Configured Search GET views preserve Site Profile and write authority.' );
$html = $render( 'mad4b-search-intelligence', $pages['mad4b-search-intelligence'], array( 'section' => 'providers', 'mad4b_provider_notice' => 'serpapi', 'mad4b_provider_operation' => 'save' ) );
$check( false === strpos( $html, 'Provider settings saved and verified.' ), 'A provider GET flag cannot fabricate save success.' );
$check( false !== strpos( $html, 'Add or manage search API credentials' ) && false !== strpos( $html, 'search-providers' ), 'Provider setup remains prominent after a profile is created.' );
$check( 0 === $requests, 'All ordinary GET views make zero outbound requests.' );
$check( count( $rendered_control_counts ) >= count( $pages ), 'Every registered admin page records a rendered Control DOM census' );
$check( array_sum( array_map( static function ( $row ) {
    return $row['buttons'] + $row['fields'] + $row['forms'] + $row['links'];
}, $rendered_control_counts ) ) > 0, 'Admin Control coverage needs actual rendered interactive elements, not route-only discovery' );
$admin_id = get_current_user_id();
$deny_die = static function () { return static function () { throw new RuntimeException( 'expected_permission_denial' ); }; };
add_filter( 'wp_die_handler', $deny_die, PHP_INT_MAX );
wp_set_current_user( 0 );
$check( ! MAD4B_SCP_Admin_Workspace::inventory(), 'Revoked actor receives no workspace inventory.' );
foreach ( $pages as $slug => $page ) {
	$_GET = array( 'page' => $slug ); $_POST = array(); $_REQUEST = $_GET;
	ob_start(); $denied = false;
	try { call_user_func( array( $page[0], $page[1] ) ); }
	catch ( RuntimeException $e ) { if ( 'expected_permission_denial' !== $e->getMessage() ) throw $e; $denied = true; }
	$html = ob_get_clean();
	$check( $denied || '' === trim( $html ), $slug . ': unauthorized direct renderer exposes no settings' );
}
wp_set_current_user( $admin_id ); remove_filter( 'wp_die_handler', $deny_die, PHP_INT_MAX );
update_option( 'home', $old_home ); update_option( 'siteurl', $old_siteurl );
if ( false === $before_profile ) delete_option( MAD4B_SCP_Site_Profile::OPTION ); else update_option( MAD4B_SCP_Site_Profile::OPTION, $before_profile );
$check( ! $render_failures, 'All views must pass: ' . implode( ' | ', array_unique( $render_failures ) ) );
remove_filter( 'pre_http_request', $stop_http, PHP_INT_MAX ); restore_error_handler();
echo wp_json_encode( array( 'contract' => 'mad4b.admin-pages-disposable-evidence.v1', 'status' => 'PASS', 'page_count' => count( $pages ), 'renders' => $renders, 'assertions' => $assertions, 'outbound_requests' => $requests, 'evidence_class' => 'disposable_wordpress', 'live_browser_acceptance' => false,
'control_census' => $rendered_control_counts,
'control_census_coverage' => 'rendered_disposable_html_only',
'per_control_js_interaction_verified' => false, 'authorizing' => false ), JSON_UNESCAPED_SLASHES ) . "\n";
