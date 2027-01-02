<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Governed Google Drive source provider for Context Authority.
 *
 * OAuth supports explicit read-only and read+write modes. Full Drive OAuth
 * authority never implies MAD4B mutation authority: writes remain bounded to
 * selected Context source folders and are intended to run through mad4b-write
 * with exact NHI grants and one-time approval.
 *
 * Credentials/tokens are encrypted at rest with a site-bound key derived from
 * WordPress salts.
 */
final class MAD4B_SCP_Google_Drive_Context {
	const CONTRACT = 'mad4b.google-drive-context.v1';
	const CONFIG_OPTION = 'mad4b_scp_google_drive_oauth_config_v1';
	const DEDICATED_CONFIG_OPTION = 'mad4b_scp_google_drive_dedicated_oauth_config_v1';
	const TOKEN_OPTION = 'mad4b_scp_google_drive_oauth_token_v1';
	const MANUAL_REVOCATION_AUDIT_OPTION = 'mad4b_scp_google_drive_manual_revocation_audit_v1';
	const SCOPE_DIAGNOSTIC_OPTION = 'mad4b_scp_google_scope_diagnostic_v1';
	const SCOPE_DIAGNOSTIC_RULE_REVISION = 2;
	const SCOPE_DIAGNOSTIC_CONTRACT = 'mad4b.google-scope-rejection.v1';
	const AUTH_MODE_OPTION = 'mad4b_scp_google_drive_auth_mode_v1';
	const AUTH_MODE_CONTRACT = 'mad4b.google-drive-auth-mode.v1';
	const WORKSPACE_GRANTS_OPTION = 'mad4b_scp_google_workspace_grants_v1';
	const WORKSPACE_GRANTS_CONTRACT = 'mad4b.google-workspace-grants.v1';
	const AUTH_MODE_CUSTOM = 'custom_credentials';
	const AUTH_MODE_MANAGED = 'managed_google';
	const AUTH_MODE_DEDICATED = 'dedicated_google';
	const MANAGED_SESSION_CONTRACT = 'mad4b.google-managed-oauth-session.v1';
	const MANAGED_REDEEM_CONTRACT = 'mad4b.google-managed-oauth-redemption.v1';
	const MANAGED_REFRESH_CONTRACT = 'mad4b.google-managed-oauth-refresh.v1';
	const MANAGED_SITE_AUTH_CONTRACT = 'mad4b.google-managed-oauth-site-request-auth.v1';
	const MANAGED_SITE_AUTH_SCHEME = 'MAD4B-GOOGLE-OAUTH-SITE-V1';
	const MANAGED_SCOPE_PROFILE_FULL_OWNER = 'full_owner';
	const MANAGED_SCOPE_PROFILE_SELECTED = 'site_selected_v1';

	const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';
	const DRIVE_API = 'https://www.googleapis.com/drive/v3';
	const DRIVE_UPLOAD_API = 'https://www.googleapis.com/upload/drive/v3';
	const DOCS_API = 'https://docs.googleapis.com/v1';
	const SHEETS_API = 'https://sheets.googleapis.com/v4';
	const READ_SCOPE = 'https://www.googleapis.com/auth/drive.readonly';
	const WRITE_SCOPE = 'https://www.googleapis.com/auth/drive';
	const DOCS_READ_SCOPE = 'https://www.googleapis.com/auth/documents.readonly';
	const DOCS_WRITE_SCOPE = 'https://www.googleapis.com/auth/documents';
	const SHEETS_READ_SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';
	const SHEETS_WRITE_SCOPE = 'https://www.googleapis.com/auth/spreadsheets';
	const SCRIPT_PROJECTS_READ_SCOPE = 'https://www.googleapis.com/auth/script.projects.readonly';
	const SCRIPT_PROJECTS_WRITE_SCOPE = 'https://www.googleapis.com/auth/script.projects';
	const SCRIPT_DEPLOYMENTS_READ_SCOPE = 'https://www.googleapis.com/auth/script.deployments.readonly';
	const SCRIPT_DEPLOYMENTS_WRITE_SCOPE = 'https://www.googleapis.com/auth/script.deployments';
	const SCRIPT_PROCESSES_SCOPE = 'https://www.googleapis.com/auth/script.processes';
	const SCRIPT_METRICS_SCOPE = 'https://www.googleapis.com/auth/script.metrics';
	const DRIVE_SCRIPTS_SCOPE = 'https://www.googleapis.com/auth/drive.scripts';
	const GEMINI_CLOUD_SCOPE = 'https://www.googleapis.com/auth/cloud-platform';
	const GEMINI_RETRIEVER_SCOPE = 'https://www.googleapis.com/auth/generative-language.retriever';
	const GMAIL_READ_SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';
	const GMAIL_FULL_SCOPE = 'https://mail.google.com/';
	const GMAIL_SETTINGS_SCOPE = 'https://www.googleapis.com/auth/gmail.settings.basic';
	const GMAIL_SHARING_SCOPE = 'https://www.googleapis.com/auth/gmail.settings.sharing';
	const CALENDAR_READ_SCOPE = 'https://www.googleapis.com/auth/calendar.readonly';
	const CALENDAR_FULL_SCOPE = 'https://www.googleapis.com/auth/calendar';
	const ANALYTICS_READ_SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';
	const ANALYTICS_EDIT_SCOPE = 'https://www.googleapis.com/auth/analytics.edit';
	const TAG_MANAGER_READ_SCOPE = 'https://www.googleapis.com/auth/tagmanager.readonly';
	const TAG_MANAGER_EDIT_SCOPE = 'https://www.googleapis.com/auth/tagmanager.edit.containers';
	const TAG_MANAGER_EDIT_VERSIONS_SCOPE = 'https://www.googleapis.com/auth/tagmanager.edit.containerversions';
	const TAG_MANAGER_PUBLISH_SCOPE = 'https://www.googleapis.com/auth/tagmanager.publish';
	const SEARCH_CONSOLE_READ_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
	const GOOGLE_ADS_SCOPE = 'https://www.googleapis.com/auth/adwords';
	const IDENTITY_OPENID_SCOPE = 'openid';
	const IDENTITY_EMAIL_SCOPE = 'https://www.googleapis.com/auth/userinfo.email';
	const IDENTITY_PROFILE_SCOPE = 'https://www.googleapis.com/auth/userinfo.profile';

	const MAX_SCAN_FILES = 500;
	const MAX_SCAN_FOLDERS = 120;
	const MAX_SCAN_WALL_SECONDS = 10;
	const REFRESH_FAILURE_COOLDOWN_SECONDS = 60;
	const MAX_TEXT_BYTES = 262144;
	const MAX_BINARY_BYTES = 16777216;
	const MAX_WRITE_BYTES = 1048576;
	const MAX_REVERSIBLE_TEXT_BYTES = 196608;
	const MAX_PARENT_DEPTH = 16;

	private static $scan_deadline = 0.0;

	private static function provider_timeout( $default_timeout ) {
		$default_timeout = max( 0.25, (float) $default_timeout );
		if ( self::$scan_deadline <= 0 ) return $default_timeout;
		$remaining = self::$scan_deadline - microtime( true );
		if ( $remaining <= 0.25 ) {
			return new WP_Error(
				'mad4b_google_drive_scan_time_budget_exhausted',
				'Google Drive source scan exhausted its request-time budget before the next provider call.',
				array( 'network_request_suppressed' => true )
			);
		}
		return max( 0.25, min( $default_timeout, $remaining ) );
	}

	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=mad4b_context_google_callback' );
	}

	public static function managed_redirect_uri() {
		return admin_url( 'admin-post.php?action=mad4b_context_google_managed_callback' );
	}

	public static function dedicated_redirect_uri() {
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment() ) return '';
		$origin = rtrim( (string) MAD4B_SCP_Site_Profile::site_origin(), '/' );
		if ( '' === $origin ) return '';
		return add_query_arg( array( 'action' => 'mad4b_context_google_dedicated_callback' ), $origin . '/wp-admin/admin-post.php' );
	}

	public static function auth_mode() {
		$record = get_option( self::AUTH_MODE_OPTION, array() );
		if ( is_array( $record ) && self::AUTH_MODE_CONTRACT === ( isset( $record['contract'] ) ? (string) $record['contract'] : '' ) ) {
			$mode = isset( $record['mode'] ) ? sanitize_key( (string) $record['mode'] ) : '';
			if ( in_array( $mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_MANAGED, self::AUTH_MODE_DEDICATED ), true ) ) return $mode;
		}

		// Preserve existing site-local OAuth configuration. Only a genuinely
		// unconfigured site starts with the normal Managed Google Sign-In path.
		$dedicated_constants = defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' ) && defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' )
			&& '' !== trim( (string) constant( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' ) )
			&& '' !== trim( (string) constant( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' ) );
		$dedicated = get_option( self::DEDICATED_CONFIG_OPTION, array() );
		if ( $dedicated_constants || ( is_array( $dedicated ) && self::CONTRACT === ( isset( $dedicated['contract'] ) ? (string) $dedicated['contract'] : '' ) && ! empty( $dedicated['client_id'] ) && ! empty( $dedicated['client_secret'] ) ) ) {
			return self::AUTH_MODE_DEDICATED;
		}

		$custom_constants = defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' ) && defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' )
			&& '' !== trim( (string) constant( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' ) )
			&& '' !== trim( (string) constant( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' ) );
		$custom = get_option( self::CONFIG_OPTION, array() );
		if ( $custom_constants || ( is_array( $custom ) && self::CONTRACT === ( isset( $custom['contract'] ) ? (string) $custom['contract'] : '' ) && ! empty( $custom['client_id'] ) && ! empty( $custom['client_secret'] ) ) ) {
			return self::AUTH_MODE_CUSTOM;
		}

		return self::AUTH_MODE_MANAGED;
	}

	public static function managed_broker_status() {
		$base = self::managed_broker_base_url();
		$site_auth = self::managed_site_auth_status();
		$base_configured = ! is_wp_error( $base );
		$configured = $base_configured && ! empty( $site_auth['configured'] );
		$blockers = array();
		if ( ! $base_configured ) $blockers[] = 'managed_google_oauth_broker_not_configured';
		if ( empty( $site_auth['configured'] ) ) $blockers[] = 'managed_google_oauth_site_request_auth_not_configured';
		$base_source = defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' )
			? 'constant'
			: ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' ) ? 'environment' : 'environment_default' );
		return array(
			'contract' => 'mad4b.google-managed-oauth-broker-status.v2',
			'configured' => $configured,
			'base_url' => $base_configured ? (string) $base : '',
			'base_url_source' => $base_source,
			'one_click_sign_in_ready' => $configured,
			'session_endpoint' => $base_configured ? self::managed_broker_endpoint( 'session' ) : '',
			'redeem_endpoint' => $base_configured ? self::managed_broker_endpoint( 'redeem' ) : '',
			'refresh_endpoint' => $base_configured ? self::managed_broker_endpoint( 'refresh' ) : '',
			'google_client_secret_on_site' => false,
			'one_time_handoff' => true,
			'verifier_bound' => true,
			'site_request_auth' => $site_auth,
			'blockers' => array_values( array_unique( $blockers ) ),
		);
	}

	public static function dedicated_oauth_status() {
		$credentials = self::credentials( self::AUTH_MODE_DEDICATED );
		$redirect_uri = self::dedicated_redirect_uri();
		return array(
			'contract' => 'mad4b.google-dedicated-oauth-status.v1',
			'configured' => ! is_wp_error( $credentials ) && '' !== $redirect_uri,
			'configured_by_constants' => defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' ) && defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' ),
			'client_id' => is_wp_error( $credentials ) ? '' : sanitize_text_field( (string) $credentials['client_id'] ),
			'client_id_suffix' => is_wp_error( $credentials ) ? '' : self::suffix( $credentials['client_id'] ),
			'redirect_uri' => $redirect_uri,
			'credential_custody' => 'dedicated_site_managed',
			'google_client_secret_on_site' => true,
			'central_mad4b_dependency' => false,
			'primary_domain_derived_from_site_profile' => true,
			'blockers' => ! is_wp_error( $credentials ) && '' !== $redirect_uri ? array() : array( is_wp_error( $credentials ) ? 'dedicated_google_oauth_credentials_missing' : 'dedicated_google_site_origin_unavailable' ),
		);
	}

	public static function auth_mode_status() {
		$mode = self::auth_mode();
		$broker = self::managed_broker_status();
		$dedicated_oauth = self::dedicated_oauth_status();
		$stored = get_option( self::TOKEN_OPTION, array() );
		$connected_record_present = is_array( $stored ) && self::CONTRACT === ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' );
		return array(
			'contract' => self::AUTH_MODE_CONTRACT,
			'mode' => $mode,
			'supported_modes' => array( self::AUTH_MODE_MANAGED, self::AUTH_MODE_DEDICATED, self::AUTH_MODE_CUSTOM ),
			'recommended_mode' => self::AUTH_MODE_MANAGED,
			'switch_requires_disconnect' => true,
			'switch_blocked' => $connected_record_present,
			'managed_google' => array(
				'configured' => ! empty( $broker['configured'] ),
				'credential_custody' => 'mad4b_managed_oauth',
				'google_client_secret_on_site' => false,
				'broker' => $broker,
			),
			'dedicated_google' => $dedicated_oauth,
			'custom_credentials' => array(
				'credential_custody' => 'site_managed',
				'google_client_secret_on_site' => true,
			),
		);
	}

	public static function workspace_grant_catalog() {
		return array(
			'drive' => array(
				'label' => 'Google Drive',
				'default' => 'read',
				'modes' => array(
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::READ_SCOPE ), 'sensitivity' => 'restricted' ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::WRITE_SCOPE ), 'sensitivity' => 'restricted' ),
				),
			),
			'docs' => array(
				'label' => 'Google Docs',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::DOCS_READ_SCOPE ) ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::DOCS_WRITE_SCOPE ) ),
				),
			),
			'sheets' => array(
				'label' => 'Google Sheets',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::SHEETS_READ_SCOPE ) ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::SHEETS_WRITE_SCOPE ) ),
				),
			),
			'apps_script' => array(
				'label' => 'Apps Script',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::SCRIPT_PROJECTS_READ_SCOPE, self::SCRIPT_DEPLOYMENTS_READ_SCOPE, self::SCRIPT_PROCESSES_SCOPE, self::SCRIPT_METRICS_SCOPE ) ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::SCRIPT_PROJECTS_WRITE_SCOPE, self::SCRIPT_DEPLOYMENTS_WRITE_SCOPE, self::SCRIPT_PROCESSES_SCOPE, self::SCRIPT_METRICS_SCOPE, self::DRIVE_SCRIPTS_SCOPE ) ),
				),
			),
			'gemini' => array(
				'label' => 'Gemini API',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'api' => array( 'label' => 'OAuth API', 'scopes' => array( self::GEMINI_CLOUD_SCOPE, self::GEMINI_RETRIEVER_SCOPE ), 'note' => 'Gemini OAuth runtime; not a Workspace document authority.' ),
				),
			),
			'gmail' => array(
				'label' => 'Gmail',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::GMAIL_READ_SCOPE ), 'sensitivity' => 'restricted' ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::GMAIL_FULL_SCOPE, self::GMAIL_SETTINGS_SCOPE, self::GMAIL_SHARING_SCOPE ), 'sensitivity' => 'restricted' ),
				),
			),
			'google_ads' => array(
				'label' => 'Google Ads',
				'default' => 'off',
				'modes' => array(
					'off' => array('label'=>'Off','scopes'=>array()),
					'read' => array('label'=>'Account/report access (effective permissions controlled in Google Ads)','scopes'=>array(self::GOOGLE_ADS_SCOPE)),
				),
			),
			'search_console' => array(
				'label' => 'Google Search Console',
				'default' => 'off',
				'modes' => array(
					'off' => array('label'=>'Off','scopes'=>array()),
					'read' => array('label'=>'Read-only','scopes'=>array(self::SEARCH_CONSOLE_READ_SCOPE)),
				),
			),
			'analytics' => array(
				'label' => 'Google Analytics 4',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::ANALYTICS_READ_SCOPE ) ),
					'draft' => array( 'label' => 'Manage configuration', 'scopes' => array( self::ANALYTICS_READ_SCOPE, self::ANALYTICS_EDIT_SCOPE ), 'sensitivity' => 'sensitive' ),
				),
			),
			'tag_manager' => array(
				'label' => 'Google Tag Manager',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::TAG_MANAGER_READ_SCOPE ) ),
					'draft' => array( 'label' => 'Manage workspaces', 'scopes' => array( self::TAG_MANAGER_READ_SCOPE, self::TAG_MANAGER_EDIT_SCOPE ) ),
					'publish' => array( 'label' => 'Publish (separate approval required)', 'scopes' => array( self::TAG_MANAGER_READ_SCOPE, self::TAG_MANAGER_EDIT_SCOPE, self::TAG_MANAGER_EDIT_VERSIONS_SCOPE, self::TAG_MANAGER_PUBLISH_SCOPE ), 'exclude_from_full_suite' => true, 'sensitivity' => 'sensitive' ),
				),
			),
			'calendar' => array(
				'label' => 'Google Calendar',
				'default' => 'off',
				'modes' => array(
					'off' => array( 'label' => 'Off', 'scopes' => array() ),
					'read' => array( 'label' => 'Read-only', 'scopes' => array( self::CALENDAR_READ_SCOPE ) ),
					'full' => array( 'label' => 'Full', 'scopes' => array( self::CALENDAR_FULL_SCOPE ) ),
				),
			),
		);
	}

	public static function full_suite_grant_selection() {
		$selection = array();
		foreach ( self::workspace_grant_catalog() as $app => $definition ) {
			$selected = '';
			foreach ( isset( $definition['modes'] ) && is_array( $definition['modes'] ) ? $definition['modes'] : array() as $mode => $mode_definition ) {
				if ( 'off' === (string) $mode ) continue;
				if ( ! empty( $mode_definition['exclude_from_full_suite'] ) ) continue;
				$selected = sanitize_key( (string) $mode );
			}
			if ( '' === $selected ) $selected = isset( $definition['default'] ) ? sanitize_key( (string) $definition['default'] ) : 'off';
			$selection[ $app ] = $selected;
		}
		return $selection;
	}

	public static function workspace_grants_status() {
		$catalog = self::workspace_grant_catalog();
		$stored = get_option( self::WORKSPACE_GRANTS_OPTION, array() );
		$configured = is_array( $stored ) && self::WORKSPACE_GRANTS_CONTRACT === ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' ) && isset( $stored['selection'] ) && is_array( $stored['selection'] );
		$selection = array();
		foreach ( $catalog as $app => $definition ) $selection[ $app ] = isset( $definition['default'] ) ? (string) $definition['default'] : 'off';
		if ( $configured ) {
			foreach ( $catalog as $app => $definition ) {
				$mode = isset( $stored['selection'][ $app ] ) ? sanitize_key( (string) $stored['selection'][ $app ] ) : $selection[ $app ];
				if ( isset( $definition['modes'][ $mode ] ) ) $selection[ $app ] = $mode;
			}
		}
		$scopes = self::scopes_for_workspace_grants( $selection );
		$full = self::full_suite_grant_selection();
		$token = self::token_record();
		$granted_scopes = is_array( $token ) && ! empty( $token['refresh_token'] ) ? self::scope_items( isset( $token['scope'] ) ? $token['scope'] : '' ) : array();
		$broker_scope_profile = is_array( $token ) && isset( $token['broker_scope_profile'] ) ? sanitize_key( (string) $token['broker_scope_profile'] ) : '';
		$broker_requested_scopes = is_array( $token ) && isset( $token['broker_requested_scopes'] ) && is_array( $token['broker_requested_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $token['broker_requested_scopes'] ) ) )
			: array();
		$governed_requested_scopes = $scopes; // Previously granted broker capabilities cannot expand current selections.
		$local_missing_scopes = self::uncovered_scopes( $scopes, $granted_scopes );
		$broker_missing_scopes = self::uncovered_scopes( $broker_requested_scopes, $granted_scopes );
		$missing_scopes = $local_missing_scopes; // Legacy broker-only scopes are not re-requested.
		$supplemental_identity_scopes = self::provider_identity_scopes_from( $granted_scopes );
		$extra_granted_scopes = self::uncovered_scopes( self::capability_scope_items( $granted_scopes ), $governed_requested_scopes );
		return array(
			'contract' => self::WORKSPACE_GRANTS_CONTRACT,
			'configured' => $configured,
			'selection' => $selection,
			'scopes' => $scopes,
			'scope_count' => count( $scopes ),
			'full_suite_selected' => $selection === $full,
			'grant_sha256' => hash( 'sha256', wp_json_encode( $selection, JSON_UNESCAPED_SLASHES ) ),
			'connected_grant_present' => ! empty( $granted_scopes ),
			'granted_scope_count' => count( $granted_scopes ),
			'missing_scope_count' => count( $missing_scopes ),
			'local_missing_scope_count' => count( $local_missing_scopes ),
			'managed_scope_profile' => $broker_scope_profile,
			'managed_profile_scope_count' => count( $broker_requested_scopes ),
			'managed_profile_missing_scope_count' => count( $broker_missing_scopes ),
			'managed_profile_reconsent_required' => ! empty( $granted_scopes ) && ! empty( $broker_missing_scopes ),
			'extra_granted_scope_count' => count( $extra_granted_scopes ),
			'supplemental_identity_scope_count' => count( $supplemental_identity_scopes ),
			'supplemental_identity_scopes' => self::scope_diagnostic_labels( $supplemental_identity_scopes ),
			'incremental_consent_required' => ! empty( $granted_scopes ) && ! empty( $missing_scopes ),
			'scope_reduction_requires_revoke' => ! empty( $granted_scopes ) && ! empty( $extra_granted_scopes ),
			'catalog' => $catalog,
		);
	}

	/**
	 * In-process measurement grant for the separately reviewed Google bridge.
	 * Neither this token nor a refresh token is ever exposed by a WP Ability.
	 * The existing owner-managed Google OAuth must be reconsented with the
	 * explicitly selected Analytics/GTM scopes before this will work.
	 */
	public static function measurement_broker_grant_for_scope( $scope ) {
		$scope = trim( (string) $scope );
		$allowed = array( self::ANALYTICS_READ_SCOPE, self::ANALYTICS_EDIT_SCOPE,
			self::TAG_MANAGER_READ_SCOPE, self::TAG_MANAGER_EDIT_SCOPE, self::TAG_MANAGER_EDIT_VERSIONS_SCOPE, self::TAG_MANAGER_PUBLISH_SCOPE,
			self::SEARCH_CONSOLE_READ_SCOPE, self::GOOGLE_ADS_SCOPE );
		if ( ! in_array( $scope, $allowed, true ) ||
			! current_user_can( 'manage_options' ) ||
			! class_exists( 'MAD4B_SCP_Policy' ) || ! MAD4B_SCP_Policy::can_read() ||
			! class_exists( 'MAD4B_SCP_Site_Profile' ) ) return null;
		$site = MAD4B_SCP_Site_Profile::status();
		if ( ! is_array( $site ) || empty( $site['origin_match'] ) ||
			empty( $site['environment_match'] ) || empty( $site['site_uuid'] ) ||
			empty( $site['profile_digest'] ) ) return null;
		$grants = self::workspace_grants_status();
		if ( empty( $grants['configured'] ) || ! in_array( $scope,
			isset( $grants['scopes'] ) && is_array( $grants['scopes'] ) ? $grants['scopes'] : array(), true ) ) return null;
		$stored = self::token_record();
		if ( ! is_array( $stored ) || empty( $stored['refresh_token'] ) ||
			(int)($stored['consent_wp_user_id'] ?? 0) !== (int)get_current_user_id() ||
			! empty( $stored['revocation_pending'] ) ||
			! hash_equals( (string)( $grants['grant_sha256'] ?? '' ), (string)( $stored['workspace_grant_sha256'] ?? '' ) ) ||
			! in_array( $scope, self::scope_items( $stored['scope'] ?? '' ), true ) ) return null;
		$token = self::access_token();
		if ( is_wp_error( $token ) || ! is_string( $token ) || '' === $token ) return null;
		return array( 'access_token' => $token, 'scopes' => self::scope_items( $stored['scope'] ),
			'subject_binding_verified' => true, 'site_binding_verified' => true,
			'site_uuid' => (string)$site['site_uuid'], 'grant_sha256' => (string)$grants['grant_sha256'] );
	}

	public static function save_workspace_grants( $selection ) {
		$catalog = self::workspace_grant_catalog();
		$selection = is_array( $selection ) ? $selection : array();
		foreach ( array_keys( $selection ) as $app ) if ( ! isset( $catalog[ $app ] ) ) return new WP_Error( 'mad4b_google_workspace_grant_app_invalid', 'Unknown Google Workspace grant application.' );
		$normalized = array();
		foreach ( $catalog as $app => $definition ) {
			$mode = isset( $selection[ $app ] ) ? sanitize_key( (string) $selection[ $app ] ) : ( isset( $definition['default'] ) ? (string) $definition['default'] : 'off' );
			if ( ! isset( $definition['modes'][ $mode ] ) ) return new WP_Error( 'mad4b_google_workspace_grant_mode_invalid', 'Google Workspace grant mode is invalid.', array( 'app' => $app ) );
			$normalized[ $app ] = $mode;
		}
		if ( ! in_array( $normalized['drive'], array( 'read', 'full' ), true ) ) return new WP_Error( 'mad4b_google_workspace_drive_grant_required', 'Google Drive must remain at least read-only for Context Authority.' );

		$requested_scopes = self::scopes_for_workspace_grants( $normalized );
		$stored_token = get_option( self::TOKEN_OPTION, array() );
		$stored_token_present = is_array( $stored_token ) && self::CONTRACT === ( isset( $stored_token['contract'] ) ? (string) $stored_token['contract'] : '' );
		$current_token = $stored_token_present ? self::token_record() : array();
		if ( $stored_token_present && ( ! is_array( $current_token ) || empty( $current_token['refresh_token'] ) ) ) {
			return new WP_Error( 'mad4b_google_workspace_grants_change_requires_disconnect', 'Stored Google authorization is unreadable. Disconnect and revoke before changing Workspace app grants.' );
		}
		$granted_scopes = is_array( $current_token ) && ! empty( $current_token['refresh_token'] ) ? self::scope_items( isset( $current_token['scope'] ) ? $current_token['scope'] : '' ) : array();
		$removed_grants = self::uncovered_scopes( $granted_scopes, $requested_scopes );
		if ( ! empty( $removed_grants ) ) {
			return new WP_Error(
				'mad4b_google_workspace_grants_reduction_requires_revoke',
				'Reducing an existing Google grant requires disconnect and provider revocation so least privilege can be proven.',
				array(
					'removed_scope_count' => count( $removed_grants ),
					'incremental_expansion_allowed' => true,
					'revocation_required' => true,
				)
			);
		}
		$missing_scopes = self::uncovered_scopes( $requested_scopes, $granted_scopes );
		$record = array(
			'contract' => self::WORKSPACE_GRANTS_CONTRACT,
			'selection' => $normalized,
			'grant_sha256' => hash( 'sha256', wp_json_encode( $normalized, JSON_UNESCAPED_SLASHES ) ),
			'incremental_consent_required' => ! empty( $granted_scopes ) && ! empty( $missing_scopes ),
			'pending_scope_count' => count( $missing_scopes ),
			'updated_at' => gmdate( 'c' ),
		);
		if ( ! self::write_option( self::WORKSPACE_GRANTS_OPTION, $record ) ) return new WP_Error( 'mad4b_google_workspace_grants_persist_failed', 'Google Workspace grant selection could not be persisted.' );
		return self::workspace_grants_status();
	}

	public static function set_auth_mode( $mode ) {
		$mode = sanitize_key( (string) $mode );
		if ( ! in_array( $mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_MANAGED, self::AUTH_MODE_DEDICATED ), true ) ) return new WP_Error( 'mad4b_google_drive_auth_mode_invalid', 'Google Drive authentication mode is invalid.' );
		if ( hash_equals( self::auth_mode(), $mode ) ) return self::auth_mode_status();
		$stored = get_option( self::TOKEN_OPTION, array() );
		if ( is_array( $stored ) && self::CONTRACT === ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' ) ) {
			return new WP_Error( 'mad4b_google_drive_auth_mode_change_requires_disconnect', 'Disconnect and revoke the current Google connection before changing authentication mode.' );
		}
		if ( self::AUTH_MODE_MANAGED === $mode ) {
			$broker = self::managed_broker_status();
			if ( empty( $broker['configured'] ) ) return new WP_Error( 'mad4b_google_managed_broker_not_configured', 'Managed Google Sign-In requires the broker URL and site request-signing credential.' );
		}
		if ( self::AUTH_MODE_DEDICATED === $mode && '' === self::dedicated_redirect_uri() ) return new WP_Error( 'mad4b_google_dedicated_site_origin_unavailable', 'Dedicated Google Sign-In requires an enrolled Site Profile whose canonical origin matches this site.' );
		$record = array( 'contract' => self::AUTH_MODE_CONTRACT, 'mode' => $mode, 'updated_at' => gmdate( 'c' ) );
		if ( ! self::write_option( self::AUTH_MODE_OPTION, $record ) ) return new WP_Error( 'mad4b_google_drive_auth_mode_persist_failed', 'Google Drive authentication mode could not be persisted.', array( 'requested_mode' => $mode, 'effective_mode' => self::auth_mode(), 'option_present' => false !== get_option( self::AUTH_MODE_OPTION, false ) ) );
		return self::auth_mode_status();
	}

	public static function credentials_status() {
		$mode = self::auth_mode();
		$credentials = self::credentials( self::auth_mode() );
		$broker = self::managed_broker_status();
		$dedicated_oauth = self::dedicated_oauth_status();
		$custom_configured = ! is_wp_error( $credentials );
		$managed_configured = ! empty( $broker['configured'] );
		$dedicated_configured = ! empty( $dedicated_oauth['configured'] );
		return array(
			'contract' => self::CONTRACT,
			'auth_mode_contract' => self::AUTH_MODE_CONTRACT,
			'auth_mode' => $mode,
			'configured' => self::AUTH_MODE_MANAGED === $mode ? $managed_configured : ( self::AUTH_MODE_DEDICATED === $mode ? $dedicated_configured : $custom_configured ),
			'configured_by_constants' => self::AUTH_MODE_CUSTOM === $mode
				? defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' ) && defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' )
				: ( self::AUTH_MODE_DEDICATED === $mode && defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' ) && defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' ) ),
			'credential_custody' => self::AUTH_MODE_MANAGED === $mode ? 'mad4b_managed_oauth' : ( self::AUTH_MODE_DEDICATED === $mode ? 'dedicated_site_managed' : 'site_managed' ),
			'google_client_secret_on_site' => in_array( $mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ),
			'central_mad4b_dependency' => self::AUTH_MODE_MANAGED === $mode,
			'client_id' => in_array( $mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ) && ! is_wp_error( $credentials ) ? sanitize_text_field( (string) $credentials['client_id'] ) : '',
			'client_id_suffix' => in_array( $mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ) && ! is_wp_error( $credentials ) ? self::suffix( $credentials['client_id'] ) : '',
			'redirect_uri' => self::AUTH_MODE_MANAGED === $mode ? self::managed_redirect_uri() : ( self::AUTH_MODE_DEDICATED === $mode ? self::dedicated_redirect_uri() : self::redirect_uri() ),
			'custom_redirect_uri' => self::redirect_uri(),
			'managed_redirect_uri' => self::managed_redirect_uri(),
			'dedicated_redirect_uri' => self::dedicated_redirect_uri(),
			'managed_broker' => $broker,
			'dedicated_oauth' => $dedicated_oauth,
			'read_scope' => self::READ_SCOPE,
			'write_scope' => self::WRITE_SCOPE,
			'supported_access_modes' => array( 'read_only', 'read_write' ),
			'workspace_grants' => self::workspace_grants_status(),
		);
	}

	public static function save_credentials( $client_id, $client_secret ) {
		if ( self::AUTH_MODE_CUSTOM !== self::auth_mode() ) return new WP_Error( 'mad4b_google_drive_custom_credentials_mode_inactive', 'Switch Google Drive authentication to Custom OAuth App before saving client credentials.' );
		$constant_id = defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' );
		$constant_secret = defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' );
		if ( $constant_id xor $constant_secret ) return new WP_Error( 'mad4b_google_drive_constants_incomplete', 'Define both Google Drive OAuth constants or neither of them.' );
		if ( $constant_id && $constant_secret ) return new WP_Error( 'mad4b_google_drive_credentials_managed_by_constants', 'Google Drive credentials are managed by wp-config constants.' );
		$client_id = trim( sanitize_text_field( (string) $client_id ) );
		$client_secret = trim( (string) $client_secret );
		if ( '' === $client_id || strlen( $client_id ) > 512 ) return new WP_Error( 'mad4b_google_drive_client_id_invalid', 'A valid Google OAuth client ID is required.' );
		$current = get_option( self::CONFIG_OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$secret_envelope = isset( $current['client_secret'] ) ? (string) $current['client_secret'] : '';
		$current_client_id = isset( $current['client_id'] ) ? trim( (string) $current['client_id'] ) : '';
		if ( '' === $client_secret && '' !== $current_client_id && ! hash_equals( $current_client_id, $client_id ) ) return new WP_Error( 'mad4b_google_drive_client_secret_required_for_new_client', 'Client Secret is required when changing the Google OAuth Client ID.' );
		if ( '' !== $client_secret ) {
			$secret_envelope = self::encrypt_secret( $client_secret );
			if ( is_wp_error( $secret_envelope ) ) return $secret_envelope;
		}
		if ( '' === $secret_envelope ) return new WP_Error( 'mad4b_google_drive_client_secret_required', 'Google OAuth client secret is required on first setup.' );
		$record = array(
			'contract' => self::CONTRACT,
			'client_id' => $client_id,
			'client_secret' => $secret_envelope,
			'redirect_uri' => self::redirect_uri(),
			'scope' => self::READ_SCOPE,
			'updated_at' => gmdate( 'c' ),
		);
		if ( ! self::write_option( self::CONFIG_OPTION, $record ) ) return new WP_Error( 'mad4b_google_drive_config_persist_failed', 'Google OAuth configuration could not be persisted.' );
		return self::credentials_status();
	}

	public static function save_dedicated_credentials( $client_id, $client_secret ) {
		if ( self::AUTH_MODE_DEDICATED !== self::auth_mode() ) return new WP_Error( 'mad4b_google_drive_dedicated_mode_inactive', 'Switch Google Drive authentication to Dedicated Site OAuth before saving dedicated client credentials.' );
		if ( '' === self::dedicated_redirect_uri() ) return new WP_Error( 'mad4b_google_dedicated_site_origin_unavailable', 'Dedicated Google Sign-In requires an enrolled Site Profile whose canonical origin matches this site.' );
		$constant_id = defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' );
		$constant_secret = defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' );
		if ( $constant_id xor $constant_secret ) return new WP_Error( 'mad4b_google_dedicated_constants_incomplete', 'Define both dedicated Google OAuth constants or neither of them.' );
		if ( $constant_id && $constant_secret ) return new WP_Error( 'mad4b_google_dedicated_credentials_managed_by_constants', 'Dedicated Google OAuth credentials are managed by wp-config constants.' );
		$client_id = trim( sanitize_text_field( (string) $client_id ) );
		$client_secret = trim( (string) $client_secret );
		if ( '' === $client_id || strlen( $client_id ) > 512 ) return new WP_Error( 'mad4b_google_dedicated_client_id_invalid', 'A valid dedicated Google OAuth client ID is required.' );
		$current = get_option( self::DEDICATED_CONFIG_OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$secret_envelope = isset( $current['client_secret'] ) ? (string) $current['client_secret'] : '';
		$current_client_id = isset( $current['client_id'] ) ? trim( (string) $current['client_id'] ) : '';
		if ( '' === $client_secret && '' !== $current_client_id && ! hash_equals( $current_client_id, $client_id ) ) return new WP_Error( 'mad4b_google_dedicated_client_secret_required_for_new_client', 'Client Secret is required when changing the dedicated Google OAuth Client ID.' );
		if ( '' !== $client_secret ) {
			$secret_envelope = self::encrypt_secret( $client_secret );
			if ( is_wp_error( $secret_envelope ) ) return $secret_envelope;
		}
		if ( '' === $secret_envelope ) return new WP_Error( 'mad4b_google_dedicated_client_secret_required', 'Dedicated Google OAuth client secret is required on first setup.' );
		$record = array(
			'contract' => self::CONTRACT,
			'client_id' => $client_id,
			'client_secret' => $secret_envelope,
			'redirect_uri' => self::dedicated_redirect_uri(),
			'scope' => self::READ_SCOPE,
			'updated_at' => gmdate( 'c' ),
		);
		if ( ! self::write_option( self::DEDICATED_CONFIG_OPTION, $record ) ) return new WP_Error( 'mad4b_google_dedicated_config_persist_failed', 'Dedicated Google OAuth configuration could not be persisted.' );
		return self::dedicated_oauth_status();
	}

	public static function connection_status() {
		$stored_token = get_option( self::TOKEN_OPTION, array() );
		$stored_token_present = is_array( $stored_token ) && self::CONTRACT === ( isset( $stored_token['contract'] ) ? (string) $stored_token['contract'] : '' );
		$token = self::token_record();
		$token_unreadable = $stored_token_present && ( ! is_array( $token ) || empty( $token['refresh_token'] ) );
		$credentials = self::credentials_status();
		$connected = ! $token_unreadable && is_array( $token ) && ! empty( $token['refresh_token'] );
		$revocation_pending = $connected && ! empty( $token['revocation_pending'] );
		$scope = $connected && isset( $token['scope'] ) ? trim( (string) $token['scope'] ) : '';
		$expires_at = $connected && isset( $token['expires_at'] ) ? (int) $token['expires_at'] : 0;
		$access_token_present = $connected && ! empty( $token['access_token'] );
		$access_token_valid = $access_token_present && $expires_at > time() + 90;
		// A pending revoke is explicitly transport-disabled: never suggest
		// refreshing a credential retained solely for safe remote revocation retry.
		$refresh_required = $connected && ! $revocation_pending && ! $access_token_valid;
		$refresh_failure_code = $connected && isset( $token['refresh_failure_code'] ) ? sanitize_key( (string) $token['refresh_failure_code'] ) : '';
		$refresh_failure_provider_code = $connected && isset( $token['refresh_failure_provider_code'] ) ? sanitize_key( (string) $token['refresh_failure_provider_code'] ) : '';
		$refresh_failure_http_status = $connected && isset( $token['refresh_failure_http_status'] ) ? absint( $token['refresh_failure_http_status'] ) : 0;
		$refresh_failure_at = $connected && isset( $token['refresh_failure_at'] ) ? sanitize_text_field( (string) $token['refresh_failure_at'] ) : '';
		$refresh_failed = '' !== $refresh_failure_code;
		$transport_usable = $connected && ! $revocation_pending && ! $refresh_failed;
		$broker_scope_profile = $connected && isset( $token['broker_scope_profile'] ) ? sanitize_key( (string) $token['broker_scope_profile'] ) : '';
		$broker_requested_scopes = $connected && isset( $token['broker_requested_scopes'] ) && is_array( $token['broker_requested_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $token['broker_requested_scopes'] ) ) )
			: array();
		$broker_missing_scopes = $connected ? self::uncovered_scopes( $broker_requested_scopes, self::scope_items( $scope ) ) : array();
		$managed_profile_reconsent_required = self::AUTH_MODE_MANAGED === self::auth_mode() && $connected && ! empty( $broker_missing_scopes );
		$read_available = $transport_usable && self::scope_allows_read( $scope );
		$write_available = $transport_usable && self::scope_allows_write( $scope );
		$health_state = ! $connected
			? ( $token_unreadable ? 'token_unreadable' : 'disconnected' )
			: ( $revocation_pending
				? 'revocation_pending'
				: ( $refresh_failed ? 'refresh_failed' : ( $refresh_required ? 'refresh_required' : 'healthy' ) ) );
		$blockers = self::connection_blockers( $credentials, $token );
		$write_blockers = array();
		if ( ! $write_available ) {
			// A locally disabled, pending revocation takes precedence over
			// missing-scope/expired-token advice. Never ask the operator to
			// widen grants or refresh while remote revocation is uncertain.
			if ( $revocation_pending ) $write_blockers[] = 'google_drive_revocation_pending';
			elseif ( $refresh_failed ) $write_blockers[] = 'google_drive_token_refresh_failed';
			elseif ( ! $connected ) $write_blockers[] = 'google_drive_not_connected';
			elseif ( ! self::scope_allows_write( $scope ) ) $write_blockers[] = 'google_drive_write_scope_not_granted';
		}
		return array(
			'contract' => self::CONTRACT,
			'auth_mode' => self::auth_mode(),
			'credential_custody' => self::AUTH_MODE_MANAGED === self::auth_mode() ? 'mad4b_managed_oauth' : ( self::AUTH_MODE_DEDICATED === self::auth_mode() ? 'dedicated_site_managed' : 'site_managed' ),
			'configured' => ! empty( $credentials['configured'] ),
			'connected' => $connected,
			'read_available' => $read_available,
			'write_available' => $write_available,
			'read_only' => $connected && ! $write_available && self::scope_allows_read( $scope ),
			'access_mode' => $token_unreadable ? 'token_unreadable' : ( $revocation_pending ? 'revocation_pending' : ( $write_available ? 'read_write' : 'read_only' ) ),
			'revocation_pending' => $revocation_pending,
			'token_unreadable' => $token_unreadable,
			'revocation_error' => $revocation_pending && isset( $token['revocation_error'] ) ? sanitize_key( (string) $token['revocation_error'] ) : '',
			'revocation_attempted_at' => $revocation_pending && isset( $token['revocation_attempted_at'] ) ? sanitize_text_field( (string) $token['revocation_attempted_at'] ) : '',
			'revocation_attempts' => $revocation_pending ? self::safe_revocation_attempts( $token['revocation_attempts'] ?? array() ) : array(),
			'scope' => $scope,
			'account_email' => $connected && isset( $token['account_email'] ) ? sanitize_email( (string) $token['account_email'] ) : '',
			'account_name' => $connected && isset( $token['account_name'] ) ? sanitize_text_field( (string) $token['account_name'] ) : '',
			'permission_id' => $connected && isset( $token['permission_id'] ) ? sanitize_text_field( (string) $token['permission_id'] ) : '',
			'expires_at' => $expires_at,
			'credential_fresh' => $access_token_valid,
			'refresh_required' => $refresh_required,
			'refresh_failed' => $refresh_failed,
			'refresh_failure_code' => $refresh_failure_code,
			'refresh_failure_provider_code' => $refresh_failure_provider_code,
			'refresh_failure_http_status' => $refresh_failure_http_status,
			'refresh_failure_at' => $refresh_failure_at,
			'reconnect_required' => $refresh_failed && in_array( $refresh_failure_provider_code, array( 'invalid_grant', 'invalid_client', 'unauthorized_client' ), true ),
			'managed_scope_profile' => $broker_scope_profile,
			'managed_profile_scope_count' => count( $broker_requested_scopes ),
			'managed_profile_missing_scope_count' => count( $broker_missing_scopes ),
			'managed_profile_reconsent_required' => $managed_profile_reconsent_required,
			'health_state' => $health_state,
			'token_healthy' => 'healthy' === $health_state,
			'last_verified_at' => $connected && isset( $token['last_verified_at'] ) ? sanitize_text_field( (string) $token['last_verified_at'] ) : '',
			'blockers' => $blockers,
			'write_blockers' => array_values( array_unique( $write_blockers ) ),
			'scope_diagnostic' => self::scope_diagnostic_status(),
		);
	}

	public static function public_connection_status() {
		$status = self::connection_status();
		$public = array(
			'contract' => 'mad4b.google-drive-public-connection.v1',
			'auth_mode' => isset( $status['auth_mode'] ) ? (string) $status['auth_mode'] : self::AUTH_MODE_CUSTOM,
			'credential_custody' => isset( $status['credential_custody'] ) ? (string) $status['credential_custody'] : 'site_managed',
			'configured' => ! empty( $status['configured'] ),
			'connected' => ! empty( $status['connected'] ),
			'read_available' => ! empty( $status['read_available'] ),
			'write_available' => ! empty( $status['write_available'] ),
			'read_only' => ! empty( $status['read_only'] ),
			'access_mode' => isset( $status['access_mode'] ) ? (string) $status['access_mode'] : 'read_only',
			'revocation_pending' => ! empty( $status['revocation_pending'] ),
			'token_unreadable' => ! empty( $status['token_unreadable'] ),
			'revocation_error' => isset( $status['revocation_error'] ) ? (string) $status['revocation_error'] : '',
			'revocation_attempted_at' => isset( $status['revocation_attempted_at'] ) ? (string) $status['revocation_attempted_at'] : '',
			'revocation_attempts' => $status['revocation_attempts'] ?? array(),
			'expires_at' => isset( $status['expires_at'] ) ? (int) $status['expires_at'] : 0,
			'credential_fresh' => ! empty( $status['credential_fresh'] ),
			'refresh_required' => ! empty( $status['refresh_required'] ),
			'refresh_failed' => ! empty( $status['refresh_failed'] ),
			'refresh_failure_code' => isset( $status['refresh_failure_code'] ) ? (string) $status['refresh_failure_code'] : '',
			'refresh_failure_provider_code' => isset( $status['refresh_failure_provider_code'] ) ? (string) $status['refresh_failure_provider_code'] : '',
			'refresh_failure_http_status' => isset( $status['refresh_failure_http_status'] ) ? (int) $status['refresh_failure_http_status'] : 0,
			'refresh_failure_at' => isset( $status['refresh_failure_at'] ) ? (string) $status['refresh_failure_at'] : '',
			'reconnect_required' => ! empty( $status['reconnect_required'] ),
			'managed_scope_profile' => isset( $status['managed_scope_profile'] ) ? (string) $status['managed_scope_profile'] : '',
			'managed_profile_scope_count' => isset( $status['managed_profile_scope_count'] ) ? (int) $status['managed_profile_scope_count'] : 0,
			'managed_profile_missing_scope_count' => isset( $status['managed_profile_missing_scope_count'] ) ? (int) $status['managed_profile_missing_scope_count'] : 0,
			'managed_profile_reconsent_required' => ! empty( $status['managed_profile_reconsent_required'] ),
			'health_state' => isset( $status['health_state'] ) ? (string) $status['health_state'] : 'unknown',
			'token_healthy' => ! empty( $status['token_healthy'] ),
			'last_verified_at' => isset( $status['last_verified_at'] ) ? (string) $status['last_verified_at'] : '',
			'blockers' => isset( $status['blockers'] ) && is_array( $status['blockers'] ) ? array_values( $status['blockers'] ) : array(),
			'write_blockers' => isset( $status['write_blockers'] ) && is_array( $status['write_blockers'] ) ? array_values( $status['write_blockers'] ) : array(),
			'scope_diagnostic' => isset( $status['scope_diagnostic'] ) && is_array( $status['scope_diagnostic'] ) ? $status['scope_diagnostic'] : array(),
		);
		$public['verification_guidance'] = self::connection_verification_guidance( $status );
		return $public;
	}

	/** Scope availability does not prove successful renewal or remote continuity. */
	public static function connection_verification_guidance( array $status ) {
		$state = $status['health_state'] ?? 'unknown';
		$action = 'inspect_connection_state';
		if ( 'refresh_required' === $state ) $action = 'perform_governed_refresh_then_verify_provider_read';
		elseif ( 'refresh_failed' === $state ) $action = true === ( $status['reconnect_required'] ?? false ) ? 'reconnect_provider_with_owner' : 'inspect_refresh_failure_and_backoff';
		elseif ( 'healthy' === $state ) $action = 'verify_provider_read_continuity';
		elseif ( 'revocation_pending' === $state ) $action = 'complete_governed_revocation';
		return array(
			'contract' => 'mad4b.provider-connection-verification-guidance.v1',
			'next_action' => $action,
			'refresh_pending' => 'refresh_required' === $state,
			'provider_continuity_verified_by_status' => false,
			'write_certification_evaluated' => false,
			'execution_allowed_by_guidance' => false, 'mutation_performed' => false,
		);
	}

	public static function runtime_readiness() {
		$credentials = self::credentials_status();
		$connection = self::public_connection_status();
		$gemini_enabled_defined = defined( 'MAD4B_CONTEXT_GEMINI_ENABLED' );
		$gemini_enabled_effective = self::gemini_extractor_enabled();
		$gemini_key_present = '' !== self::gemini_extractor_key();
		$gemini_model_present = defined( 'MAD4B_CONTEXT_GEMINI_MODEL' ) && '' !== trim( (string) constant( 'MAD4B_CONTEXT_GEMINI_MODEL' ) );
		$generic_url_present = defined( 'MAD4B_CONTEXT_EXTRACTOR_URL' ) && '' !== trim( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_URL' ) );
		$generic_token_present = defined( 'MAD4B_CONTEXT_EXTRACTOR_TOKEN' ) && '' !== trim( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_TOKEN' ) );
		$dependencies = array(
			'ziparchive' => array( 'available' => class_exists( 'ZipArchive' ), 'required_for' => array( 'xlsx', 'pptx', 'docx', 'odf', 'epub', 'zip', 'google_forms' ) ),
			'mbstring' => array( 'available' => extension_loaded( 'mbstring' ) && function_exists( 'mb_strlen' ), 'required_for' => array( 'unicode_text_normalization' ) ),
			'zlib' => array( 'available' => extension_loaded( 'zlib' ) && function_exists( 'gzuncompress' ), 'required_for' => array( 'compressed_pdf_streams', 'archive_payloads' ) ),
			'imagick' => array( 'available' => extension_loaded( 'imagick' ) && class_exists( 'Imagick' ), 'required_for' => array( 'optional_local_raster_preparation' ) ),
		);
		return array(
			'contract' => 'mad4b.google-drive-context-runtime-readiness.v1',
			'php_version' => PHP_VERSION,
			'dependencies' => $dependencies,
			'oauth' => array(
				'auth_mode' => self::auth_mode(),
				'auth_mode_contract' => self::AUTH_MODE_CONTRACT,
				'credentials_configured' => ! empty( $credentials['configured'] ),
				'managed_broker' => self::managed_broker_status(),
				'dedicated_oauth' => self::dedicated_oauth_status(),
				'central_mad4b_dependency' => self::AUTH_MODE_MANAGED === self::auth_mode(),
				'google_client_secret_on_site' => in_array( self::auth_mode(), array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ),
				'configured_by_constants' => ! empty( $credentials['configured_by_constants'] ),
				'redirect_uri_configured' => '' !== (string) self::redirect_uri_for_mode( self::auth_mode() ),
				'redirect_uri' => self::redirect_uri_for_mode( self::auth_mode() ),
				'state_site_binding' => true,
				'pkce_s256' => true,
				'connection' => $connection,
			),
			'extractor' => array(
				'gemini_enabled_defined' => $gemini_enabled_defined,
				'gemini_enabled_effective' => $gemini_enabled_effective,
				'gemini_api_key_present' => $gemini_key_present,
				'gemini_model_present' => $gemini_model_present,
				'gemini_model_effective' => self::gemini_model(),
				'generic_extractor_url_present' => $generic_url_present,
				'generic_extractor_token_present' => $generic_token_present,
				'gemini_configured' => self::gemini_extractor_configured(),
				'generic_extractor_configured' => self::generic_extractor_configured(),
				'external_extractor_configured' => self::external_extractor_configured(),
			),
			'normalization_capabilities' => self::normalization_capabilities(),
			'limits' => array(
				'max_text_bytes' => self::MAX_TEXT_BYTES,
				'max_binary_bytes' => self::MAX_BINARY_BYTES,
				'max_write_bytes' => self::MAX_WRITE_BYTES,
				'max_reversible_text_bytes' => self::MAX_REVERSIBLE_TEXT_BYTES,
			),
			'secrets_exposed' => false,
		);
	}

	/**
	 * A pending reconnection plan is stateless and indefinitely renewable.
	 * Individual PKCE/state sessions MUST expire and are single-use.
	 *
	 * Local/Dedicated: 24-hour upper bound; Google authorization CODES
	 * themselves are short-lived and must be redeemed immediately.
	 * Managed: 10 minutes because the external broker owns its lifetime.
	 */
	const LOCAL_AUTHORIZATION_TTL_SECONDS = 86400;
	const MANAGED_AUTHORIZATION_TTL_SECONDS = 600;

	public static function authorization_session_ttl_seconds() {
		return self::AUTH_MODE_MANAGED === self::auth_mode()
			? self::MANAGED_AUTHORIZATION_TTL_SECONDS
			: self::LOCAL_AUTHORIZATION_TTL_SECONDS;
	}

	public static function authorization_url( $access_mode = 'read_only' ) {
		if ( ! in_array( self::auth_mode(), array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ) ) return new WP_Error( 'mad4b_google_drive_local_oauth_mode_inactive', 'Custom or Dedicated Site Google OAuth must be the active authentication mode.' );
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_google_drive_admin_required', 'Administrator capability is required to connect Google Drive.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() || '' === MAD4B_SCP_Site_Profile::site_uuid() ) return new WP_Error( 'mad4b_google_drive_site_profile_required', 'Enroll this Site Profile before connecting Google Drive.' );
		$credentials = self::credentials( self::auth_mode() );
		if ( is_wp_error( $credentials ) ) return $credentials;
		$stored_token = get_option( self::TOKEN_OPTION, array() );
		$stored_token_present = is_array( $stored_token ) && self::CONTRACT === ( isset( $stored_token['contract'] ) ? (string) $stored_token['contract'] : '' );
		$current_token = self::token_record();
		if ( $stored_token_present && ( ! is_array( $current_token ) || empty( $current_token['refresh_token'] ) ) ) return new WP_Error( 'mad4b_google_drive_token_unreadable_manual_revoke_required', 'Stored Google token is unreadable. Clear the local token and revoke MAD4B access in the Google account before reconnecting.' );
		if ( is_array( $current_token ) && ! empty( $current_token['revocation_pending'] ) ) return new WP_Error( 'mad4b_google_drive_revocation_pending', 'Google Drive revocation is still pending. Retry revoke before starting a new OAuth connection.' );
		$access_mode = sanitize_key( (string) $access_mode );
		if ( ! in_array( $access_mode, array( 'read_only', 'read_write' ), true ) ) return new WP_Error( 'mad4b_google_drive_access_mode_invalid', 'Google Drive access mode must be read_only or read_write.' );
		$requested_scope = self::requested_scope_for_access_mode( $access_mode );
		if ( is_wp_error( $requested_scope ) ) return $requested_scope;
		$workspace_grant_sha256 = (string) ( self::workspace_grants_status()['grant_sha256'] ?? '' );
		try {
			$pkce_verifier = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
		} catch ( Exception $e ) {
			return new WP_Error( 'mad4b_google_drive_pkce_generation_failed', 'Unable to generate the Google OAuth PKCE verifier.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $pkce_verifier ) ) return new WP_Error( 'mad4b_google_drive_pkce_generation_failed', 'Generated Google OAuth PKCE verifier is invalid.' );
		$pkce_challenge = rtrim( strtr( base64_encode( hash( 'sha256', $pkce_verifier, true ) ), '+/', '-_' ), '=' );
		$state = wp_generate_password( 64, false, false );
		if ( '' === $state ) return new WP_Error( 'mad4b_google_drive_state_generation_failed', 'Unable to generate OAuth state.' );
		$redirect_uri = self::redirect_uri_for_mode( self::auth_mode() );
		if ( '' === $redirect_uri ) return new WP_Error( 'mad4b_google_drive_oauth_redirect_unavailable', 'Google OAuth redirect URI is unavailable for the selected authentication mode.' );
		set_transient(
			self::state_key( get_current_user_id() ),
			array(
				'state' => hash( 'sha256', $state ),
				'redirect_uri' => $redirect_uri,
				'auth_mode' => self::auth_mode(),
				'site_uuid' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::site_uuid() : '',
				'access_mode' => $access_mode,
				'requested_scope' => $requested_scope,
				'workspace_grant_sha256' => $workspace_grant_sha256,
				'pkce_verifier' => $pkce_verifier,
				'created_at' => time(),
			),
			self::LOCAL_AUTHORIZATION_TTL_SECONDS
		);
		return add_query_arg(
			array(
				'client_id' => $credentials['client_id'],
				'redirect_uri' => $redirect_uri,
				'response_type' => 'code',
				'scope' => $requested_scope,
				'access_type' => 'offline',
				// Do not merge older consents (e.g. Gmail SMTP) with today's
                // exact saved Workspace selections. Reconnect is explicit.
                'include_granted_scopes' => 'false',
				'prompt' => 'consent',
				'code_challenge' => $pkce_challenge,
				'code_challenge_method' => 'S256',
				'state' => $state,
			),
			self::AUTH_ENDPOINT
		);
	}

	public static function complete_oauth( $code, $state ) {
		if ( ! in_array( self::auth_mode(), array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_DEDICATED ), true ) ) return new WP_Error( 'mad4b_google_drive_local_oauth_mode_inactive', 'Custom or Dedicated Site Google OAuth must be the active authentication mode.' );
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_google_drive_admin_required', 'Administrator capability is required to complete Google Drive connection.' );
		$stored = get_transient( self::state_key( get_current_user_id() ) );
		delete_transient( self::state_key( get_current_user_id() ) );
		$state = trim( (string) $state );
		if ( ! is_array( $stored ) || empty( $stored['state'] ) || '' === $state || ! hash_equals( (string) $stored['state'], hash( 'sha256', $state ) ) ) {
			return new WP_Error( 'mad4b_google_drive_oauth_state_invalid', 'Google OAuth state is missing, expired, or invalid.' );
		}
		$current_site_uuid = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::site_uuid() : '';
		if ( empty( $stored['site_uuid'] ) || '' === $current_site_uuid || ! hash_equals( (string) $stored['site_uuid'], $current_site_uuid ) ) return new WP_Error( 'mad4b_google_drive_oauth_site_binding_changed', 'Site Profile binding changed during Google OAuth. Start the connection again.' );
		if ( empty( $stored['auth_mode'] ) || ! hash_equals( (string) $stored['auth_mode'], self::auth_mode() ) ) return new WP_Error( 'mad4b_google_drive_oauth_mode_binding_changed', 'Google OAuth authentication mode changed during connection. Start again.' );
		if ( empty( $stored['redirect_uri'] ) || ! hash_equals( (string) $stored['redirect_uri'], self::redirect_uri_for_mode( self::auth_mode() ) ) ) return new WP_Error( 'mad4b_google_drive_oauth_redirect_binding_changed', 'OAuth redirect binding changed during Google connection. Start the connection again.' );
		// Consent started before the administrator changed per-app grants must
		// not authorize a stale scope selection at callback time.
		$current_grants = self::workspace_grants_status();
		if ( empty( $stored['workspace_grant_sha256'] )
			|| ! hash_equals( (string) $stored['workspace_grant_sha256'], (string) ( $current_grants['grant_sha256'] ?? '' ) ) ) {
			return new WP_Error( 'mad4b_google_workspace_grants_changed_during_oauth', 'Google Workspace app permissions changed during authorization. Start Google connection again using the current selections.' );
		}
		$pkce_verifier = isset( $stored['pkce_verifier'] ) ? (string) $stored['pkce_verifier'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $pkce_verifier ) ) return new WP_Error( 'mad4b_google_drive_oauth_pkce_invalid', 'Google OAuth PKCE verifier is missing, expired, or invalid.' );
		$code = trim( (string) $code );
		if ( '' === $code || strlen( $code ) > 4096 ) return new WP_Error( 'mad4b_google_drive_oauth_code_invalid', 'Google OAuth authorization code is missing or invalid.' );
		$credentials = self::credentials();
		if ( is_wp_error( $credentials ) ) return $credentials;
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => 20,
				'redirection' => 0,
				'body' => array(
					'client_id' => $credentials['client_id'],
					'client_secret' => $credentials['client_secret'],
					'code' => $code,
					'grant_type' => 'authorization_code',
					'redirect_uri' => self::redirect_uri_for_mode( self::auth_mode() ),
					'code_verifier' => $pkce_verifier,
				),
			)
		);
		$tokens = self::decode_json_response( $response, 'mad4b_google_drive_oauth_exchange_failed' );
		if ( is_wp_error( $tokens ) ) return $tokens;
		if ( empty( $tokens['access_token'] ) ) return new WP_Error( 'mad4b_google_drive_access_token_missing', 'Google did not return an access token.' );
		$existing = self::token_record();
		$requested_mode = isset( $stored['access_mode'] ) ? sanitize_key( (string) $stored['access_mode'] ) : 'read_only';
		$new_refresh = isset( $tokens['refresh_token'] ) ? trim( (string) $tokens['refresh_token'] ) : '';
		if ( '' === $new_refresh && 'read_only' === $requested_mode && is_array( $existing ) && self::scope_allows_write( isset( $existing['scope'] ) ? $existing['scope'] : '' ) ) {
			return new WP_Error( 'mad4b_google_drive_readonly_downgrade_requires_revoke', 'Cannot prove a least-privilege downgrade while the previous read+write refresh grant remains. Disconnect and revoke Google access, then connect Read-only.' );
		}
		$refresh = '' !== $new_refresh ? $new_refresh : ( is_array( $existing ) && isset( $existing['refresh_token'] ) ? (string) $existing['refresh_token'] : '' );
		if ( '' === $refresh ) return new WP_Error( 'mad4b_google_drive_refresh_token_missing', 'Google did not return a refresh token. Reconnect and grant offline access.' );
		$granted_scope = isset( $tokens['scope'] ) ? trim( (string) $tokens['scope'] ) : '';
		if ( '' === $granted_scope ) return new WP_Error( 'mad4b_google_drive_granted_scope_missing', 'Google OAuth token exchange did not return an explicit granted scope set; connection remains fail-closed.' );
		$record = self::persist_tokens(
			(string) $tokens['access_token'],
			$refresh,
			isset( $tokens['expires_in'] ) ? absint( $tokens['expires_in'] ) : 3600,
			$granted_scope,
			array(),
			$requested_mode,
			self::auth_mode(),
			isset( $stored['requested_scope'] ) ? (string) $stored['requested_scope'] : '',
			array(), get_current_user_id()
		);
		if ( is_wp_error( $record ) ) {
			self::record_scope_rejection( $record );
			return $record;
		}
		$about = self::about();
		if ( ! is_wp_error( $about ) && isset( $about['user'] ) && is_array( $about['user'] ) ) {
			$record = self::token_record();
			$record['account_email'] = isset( $about['user']['emailAddress'] ) ? sanitize_email( (string) $about['user']['emailAddress'] ) : '';
			$record['account_name'] = isset( $about['user']['displayName'] ) ? sanitize_text_field( (string) $about['user']['displayName'] ) : '';
			$record['permission_id'] = isset( $about['user']['permissionId'] ) ? sanitize_text_field( (string) $about['user']['permissionId'] ) : '';
			$record['last_verified_at'] = gmdate( 'c' );
			self::write_option( self::TOKEN_OPTION, self::seal_token_record( $record ) );
		}
		return self::connection_status();
	}


	public static function managed_authorization_url( $access_mode = 'read_only' ) {
		if ( self::AUTH_MODE_MANAGED !== self::auth_mode() ) return new WP_Error( 'mad4b_google_drive_managed_oauth_mode_inactive', 'Managed Google Sign-In is not the active authentication mode.' );
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_google_drive_admin_required', 'Administrator capability is required to connect Google Drive.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() || '' === MAD4B_SCP_Site_Profile::site_uuid() ) return new WP_Error( 'mad4b_google_drive_site_profile_required', 'Enroll this Site Profile before connecting Google Drive.' );
		$broker = self::managed_broker_base_url();
		if ( is_wp_error( $broker ) ) return $broker;
		$stored_token = get_option( self::TOKEN_OPTION, array() );
		$stored_token_present = is_array( $stored_token ) && self::CONTRACT === ( isset( $stored_token['contract'] ) ? (string) $stored_token['contract'] : '' );
		$current_token = self::token_record();
		if ( $stored_token_present && ( ! is_array( $current_token ) || empty( $current_token['refresh_token'] ) ) ) return new WP_Error( 'mad4b_google_drive_token_unreadable_manual_revoke_required', 'Stored Google token is unreadable. Clear the local token and revoke MAD4B access in the Google account before reconnecting.' );
		if ( is_array( $current_token ) && ! empty( $current_token['revocation_pending'] ) ) return new WP_Error( 'mad4b_google_drive_revocation_pending', 'Google Drive revocation is still pending. Retry revoke before starting a new OAuth connection.' );
		$access_mode = sanitize_key( (string) $access_mode );
		if ( ! in_array( $access_mode, array( 'read_only', 'read_write' ), true ) ) return new WP_Error( 'mad4b_google_drive_access_mode_invalid', 'Google Drive access mode must be read_only or read_write.' );
		$requested_scope = self::requested_scope_for_access_mode( $access_mode );
		if ( is_wp_error( $requested_scope ) ) return $requested_scope;
		$scope_profile = self::MANAGED_SCOPE_PROFILE_SELECTED;
		$selected_scope_items = self::scope_items( $requested_scope );
		$selected_grant_sha256 = (string) ( self::workspace_grants_status()['grant_sha256'] ?? '' );
		try {
			$verifier = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
		} catch ( Exception $e ) {
			return new WP_Error( 'mad4b_google_managed_verifier_generation_failed', 'Unable to generate the Managed Google Sign-In verifier.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) ) return new WP_Error( 'mad4b_google_managed_verifier_generation_failed', 'Generated Managed Google Sign-In verifier is invalid.' );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		$state = wp_generate_password( 64, false, false );
		if ( '' === $state ) return new WP_Error( 'mad4b_google_drive_state_generation_failed', 'Unable to generate OAuth state.' );
		$site_uuid = MAD4B_SCP_Site_Profile::site_uuid();
		$origin = self::canonical_origin();
		$callback = self::managed_redirect_uri();
		$request = array(
			'contract' => self::MANAGED_SESSION_CONTRACT,
			'site_uuid' => $site_uuid,
			'origin' => $origin,
			'callback_uri' => $callback,
			'access_mode' => $access_mode,
			'requested_scope' => $requested_scope,
			'requested_scopes' => $selected_scope_items,
			'workspace_grant_sha256' => $selected_grant_sha256,
			'scope_profile' => $scope_profile,
			'state' => $state,
			'verifier_challenge' => $challenge,
			'verifier_method' => 'S256',
		);
		$response = self::managed_broker_post( 'session', $request, 'mad4b_google_managed_session_failed' );
		if ( is_wp_error( $response ) ) return $response;
		if ( self::MANAGED_SESSION_CONTRACT !== ( isset( $response['contract'] ) ? (string) $response['contract'] : '' ) ) return new WP_Error( 'mad4b_google_managed_session_contract_invalid', 'Managed Google Sign-In broker returned an unexpected session contract.' );
		$authorization_url = isset( $response['authorization_url'] ) ? self::validated_https_url( $response['authorization_url'] ) : '';
		$session_id = isset( $response['session_id'] ) ? trim( sanitize_text_field( (string) $response['session_id'] ) ) : '';
		$response_profile = isset( $response['scope_profile'] ) ? sanitize_key( (string) $response['scope_profile'] ) : '';
		$broker_requested_scopes = isset( $response['requested_scopes'] ) && is_array( $response['requested_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $response['requested_scopes'] ) ) )
			: array();
		if ( '' === $authorization_url || '' === $session_id || strlen( $session_id ) > 255 ) return new WP_Error( 'mad4b_google_managed_session_response_invalid', 'Managed Google Sign-In broker returned an invalid authorization session.' );
		if ( '' === $response_profile || ! hash_equals( $scope_profile, $response_profile ) ) return new WP_Error( 'mad4b_google_managed_scope_profile_mismatch', 'Managed Google Sign-In broker returned an unexpected scope profile.' );
		// Reject any broker expansion before presenting the Google consent URL.
		// Identity/OIDC scopes are not Workspace capabilities.
		if ( empty( $broker_requested_scopes )
			|| ! self::scope_sets_equal( implode( ' ', self::capability_scope_items( $broker_requested_scopes ) ), $requested_scope ) ) {
			return new WP_Error( 'mad4b_google_managed_scope_projection_not_exact', 'Managed Google Sign-In does not support the exact saved selection. Keep disabled apps off; use Dedicated OAuth or an exact-scope Managed broker.' );
		}
		set_transient(
			self::managed_state_key( get_current_user_id() ),
			array(
				'state' => hash( 'sha256', $state ),
				'site_uuid' => $site_uuid,
				'origin' => $origin,
				'callback_uri' => $callback,
				'access_mode' => $access_mode,
				'requested_scope' => $requested_scope,
				'scope_profile' => $scope_profile,
				'broker_requested_scopes' => $broker_requested_scopes,
				'workspace_grant_sha256' => $selected_grant_sha256,
				'verifier' => $verifier,
				'session_id' => $session_id,
				'broker_base_url' => (string) $broker,
				'auth_mode' => self::auth_mode(),
				'created_at' => time(),
			),
			self::MANAGED_AUTHORIZATION_TTL_SECONDS
		);
		return $authorization_url;
	}

	public static function complete_managed_oauth( $handoff_code, $state ) {
		if ( self::AUTH_MODE_MANAGED !== self::auth_mode() ) return new WP_Error( 'mad4b_google_drive_managed_oauth_mode_inactive', 'Managed Google Sign-In is not the active authentication mode.' );
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_google_drive_admin_required', 'Administrator capability is required to complete Google Drive connection.' );
		$stored = get_transient( self::managed_state_key( get_current_user_id() ) );
		delete_transient( self::managed_state_key( get_current_user_id() ) );
		$state = trim( (string) $state );
		if ( ! is_array( $stored ) || empty( $stored['state'] ) || '' === $state || ! hash_equals( (string) $stored['state'], hash( 'sha256', $state ) ) ) return new WP_Error( 'mad4b_google_managed_oauth_state_invalid', 'Managed Google Sign-In state is missing, expired, or invalid.' );
		$current_grants = self::workspace_grants_status();
		if ( empty( $stored['workspace_grant_sha256'] )
			|| ! hash_equals( (string) $stored['workspace_grant_sha256'], (string) ( $current_grants['grant_sha256'] ?? '' ) ) )
			return new WP_Error( 'mad4b_google_managed_grants_changed_during_oauth', 'Google app choices changed during Managed authorization. Restart with the saved selection.' );
		$current_site_uuid = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::site_uuid() : '';
		$current_origin = self::canonical_origin();
		if ( empty( $stored['site_uuid'] ) || '' === $current_site_uuid || ! hash_equals( (string) $stored['site_uuid'], $current_site_uuid ) ) return new WP_Error( 'mad4b_google_managed_site_binding_changed', 'Site Profile binding changed during Managed Google Sign-In.' );
		if ( empty( $stored['origin'] ) || '' === $current_origin || ! hash_equals( (string) $stored['origin'], $current_origin ) ) return new WP_Error( 'mad4b_google_managed_origin_binding_changed', 'Canonical origin changed during Managed Google Sign-In.' );
		if ( empty( $stored['auth_mode'] ) || ! hash_equals( (string) $stored['auth_mode'], self::auth_mode() ) ) return new WP_Error( 'mad4b_google_managed_auth_mode_binding_changed', 'Google broker authentication mode changed during sign-in.' );
		if ( empty( $stored['callback_uri'] ) || ! hash_equals( (string) $stored['callback_uri'], self::managed_redirect_uri() ) ) return new WP_Error( 'mad4b_google_managed_callback_binding_changed', 'Managed Google Sign-In callback binding changed.' );
		$broker = self::managed_broker_base_url();
		if ( is_wp_error( $broker ) ) return $broker;
		if ( empty( $stored['broker_base_url'] ) || ! hash_equals( (string) $stored['broker_base_url'], (string) $broker ) ) return new WP_Error( 'mad4b_google_managed_broker_binding_changed', 'Managed Google Sign-In broker binding changed.' );
		$verifier = isset( $stored['verifier'] ) ? (string) $stored['verifier'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) ) return new WP_Error( 'mad4b_google_managed_verifier_invalid', 'Managed Google Sign-In verifier is missing, expired, or invalid.' );
		$handoff_code = trim( (string) $handoff_code );
		if ( '' === $handoff_code || strlen( $handoff_code ) > 4096 ) return new WP_Error( 'mad4b_google_managed_handoff_code_invalid', 'Managed Google Sign-In handoff code is missing or invalid.' );
		$request = array(
			'contract' => 'mad4b.google-managed-oauth-redeem-request.v1',
			'handoff_code' => $handoff_code,
			'session_id' => isset( $stored['session_id'] ) ? (string) $stored['session_id'] : '',
			'verifier' => $verifier,
			'site_uuid' => $current_site_uuid,
			'origin' => $current_origin,
			'callback_uri' => self::managed_redirect_uri(),
		);
		$tokens = self::managed_broker_post( 'redeem', $request, 'mad4b_google_managed_redeem_failed' );
		if ( is_wp_error( $tokens ) ) return $tokens;
		if ( self::MANAGED_REDEEM_CONTRACT !== ( isset( $tokens['contract'] ) ? (string) $tokens['contract'] : '' ) ) return new WP_Error( 'mad4b_google_managed_redeem_contract_invalid', 'Managed Google Sign-In broker returned an unexpected redemption contract.' );
		if ( empty( $tokens['access_token'] ) || empty( $tokens['refresh_token'] ) ) return new WP_Error( 'mad4b_google_managed_token_missing', 'Managed Google Sign-In redemption did not return the required token envelope.' );
		$granted_scope = isset( $tokens['scope'] ) ? trim( (string) $tokens['scope'] ) : '';
		if ( '' === $granted_scope ) return new WP_Error( 'mad4b_google_drive_granted_scope_missing', 'Managed Google Sign-In did not return an explicit granted scope set.' );
		$requested_mode = isset( $stored['access_mode'] ) ? sanitize_key( (string) $stored['access_mode'] ) : 'read_only';
		$stored_profile = isset( $stored['scope_profile'] ) ? sanitize_key( (string) $stored['scope_profile'] ) : 'legacy';
		$token_profile = isset( $tokens['scope_profile'] ) ? sanitize_key( (string) $tokens['scope_profile'] ) : '';
		if ( '' === $token_profile || ! hash_equals( $stored_profile, $token_profile ) ) return new WP_Error( 'mad4b_google_managed_scope_profile_mismatch', 'Managed Google token redemption did not preserve the authorized scope profile.' );
		$broker_requested_scopes = isset( $tokens['requested_scopes'] ) && is_array( $tokens['requested_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $tokens['requested_scopes'] ) ) )
			: ( isset( $stored['broker_requested_scopes'] ) && is_array( $stored['broker_requested_scopes'] ) ? $stored['broker_requested_scopes'] : array() );
		if ( ! self::scope_sets_equal( implode( ' ', self::capability_scope_items( $broker_requested_scopes ) ), (string) ( $stored['requested_scope'] ?? '' ) ) )
			return new WP_Error( 'mad4b_google_managed_redeemed_scope_not_exact', 'Google Managed token redemption did not preserve the selected scopes.' );
		$broker_previous_scopes = isset( $tokens['previously_granted_scopes'] ) && is_array( $tokens['previously_granted_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $tokens['previously_granted_scopes'] ) ) )
			: array();
		$record = self::persist_tokens(
			(string) $tokens['access_token'],
			(string) $tokens['refresh_token'],
			isset( $tokens['expires_in'] ) ? absint( $tokens['expires_in'] ) : 3600,
			$granted_scope,
			array(),
			$requested_mode,
			self::auth_mode(),
			isset( $stored['requested_scope'] ) ? (string) $stored['requested_scope'] : '',
			array(
				'scope_profile' => $stored_profile,
				'requested_scopes' => $broker_requested_scopes,
				'previously_granted_scopes' => $broker_previous_scopes,
			), get_current_user_id()
		);
		if ( is_wp_error( $record ) ) {
			self::record_scope_rejection( $record );
			return $record;
		}
		self::refresh_account_identity();
		return self::connection_status();
	}


	/**
	 * Bounded Google revoke attempt. Only explicit Google HTTP 200 confirms
	 * remote revocation. HTTP 400, network errors and timeouts are NOT proof
	 * of termination, so callers preserve disabled/pending retry state.
	 * Never return or log bearer tokens or provider response bodies.
	 */
	private static function safe_revocation_attempts( $attempts ) {
		$safe = array();
		if ( ! is_array( $attempts ) ) return $safe;
		foreach ( array_slice( $attempts, 0, 2 ) as $attempt ) {
			if ( ! is_array( $attempt ) || ! in_array( $attempt['credential_type'] ?? '', array( 'refresh', 'access' ), true ) ) continue;
			$provider = $attempt['provider_error'] ?? '';
			$safe[] = array(
				'credential_type' => $attempt['credential_type'],
				'http_status' => max( 0, min( 599, (int) ( $attempt['http_status'] ?? 0 ) ) ),
				'provider_error' => in_array( $provider, array( 'invalid_token', 'invalid_request', 'invalid_client', 'unsupported_token_type', 'invalid_grant', 'temporarily_unavailable', 'server_error' ), true ) ? $provider : '',
			);
		}
		return $safe;
	}

	private static function revoke_google_token_attempt( $token ) {
		if ( '' === (string) $token ) return array( 'confirmed' => false, 'error' => 'google_revocation_token_missing' );
		try {
			$response = wp_remote_post( self::REVOKE_ENDPOINT, array(
				'timeout' => 20,
				'redirection' => 0,
				'limit_response_size' => 4096,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body' => array( 'token' => (string) $token ),
			) );
		} catch ( Throwable $error ) {
			return array( 'confirmed' => false, 'error' => 'google_revocation_transport_exception' );
		}
		if ( is_wp_error( $response ) ) {
			return array( 'confirmed' => false, 'error' => 'google_revocation_transport_' . sanitize_key( $response->get_error_code() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		// Decode only a bounded OAuth error enum; never retain descriptions,
		// response bodies, URLs or tokens in status or audit evidence.
		$body = wp_remote_retrieve_body( $response );
		$data = is_string( $body ) && strlen( $body ) <= 4096 ? json_decode( $body, true ) : null;
		$provider = is_array( $data ) ? ( $data['error'] ?? '' ) : '';
		$safe = self::safe_revocation_attempts( array( array( 'credential_type' => 'refresh', 'http_status' => $code, 'provider_error' => $provider ) ) );
		return array(
			'confirmed' => 200 === $code,
			'error' => 200 === $code ? '' : 'google_revocation_http_' . $code,
			'http_status' => $code,
			'provider_error' => $safe[0]['provider_error'],
		);
	}

    /**
     * Manual Google Account recovery is NEVER Google API revocation proof.
     * It is an explicit, audited operator attestation after removing access
     * from Google Account > Third-party connections. No automatic HTTP 400
     * success inference, no token exposure and no Production token deletion.
     */
    public static function manual_revocation_admission( $connection, $expected_attempted_at ) {
        if ( ! is_array( $connection ) || empty( $connection['connected'] )
            || empty( $connection['revocation_pending'] )
            || ! empty( $connection['read_available'] ) || ! empty( $connection['write_available'] ) )
            return new WP_Error( 'mad4b_google_manual_revoke_not_pending',
                'Only an already disabled pending Google grant can enter manual recovery.' );
        $observed = (string) ( $connection['revocation_attempted_at'] ?? '' );
        if ( '' === $observed || '' === (string) $expected_attempted_at
            || ! hash_equals( $observed, (string) $expected_attempted_at ) )
            return new WP_Error( 'mad4b_google_manual_revoke_snapshot_changed',
                'Google revocation state changed; refresh and review the latest attempts.' );
        $attempts = self::safe_revocation_attempts( $connection['revocation_attempts'] ?? array() );
        if ( 2 !== count( $attempts )
            || 'refresh' !== ( $attempts[0]['credential_type'] ?? '' )
            || 'access' !== ( $attempts[1]['credential_type'] ?? '' ) )
            return new WP_Error( 'mad4b_google_manual_revoke_attempts_insufficient',
                'Both refresh and access token revoke attempts must be accounted for.' );
        foreach ( $attempts as $item ) {
            if ( 400 !== (int) ( $item['http_status'] ?? 0 )
                || 'invalid_token' !== (string) ( $item['provider_error'] ?? '' ) )
                return new WP_Error( 'mad4b_google_manual_revoke_provider_outcome_ineligible',
                    'Manual cleanup requires two explicit invalid_token responses and separate Google Account verification.' );
        }
        return true;
    }

    public static function complete_manual_revocation_attestation( $expected_attempted_at, $confirmation ) {
        if ( 'I VERIFIED GOOGLE ACCOUNT REMOVAL' !== (string) $confirmation )
            return new WP_Error( 'mad4b_google_manual_revoke_explicit_attestation_required',
                'Independent Google Account removal must be explicitly attested before local cleanup.' );
        if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' )
            || ! class_exists( 'MAD4B_SCP_Site_Profile' ) )
            return new WP_Error( 'mad4b_google_manual_revoke_admin_required', 'Staging administrator required.' );
        $site = MAD4B_SCP_Site_Profile::status();
        if ( ! is_array( $site ) || 'staging' !== (string) ( $site['environment'] ?? '' )
            || empty( $site['origin_match'] ) || empty( $site['environment_match'] )
            || empty( $site['authority_ready'] ) )
            return new WP_Error( 'mad4b_google_manual_revoke_staging_required', 'Exact enrolled Staging site required.' );
        $connection = self::connection_status();
        $admission = self::manual_revocation_admission( $connection, $expected_attempted_at );
        if ( is_wp_error( $admission ) ) return $admission;
        $record = self::token_record();
        if ( ! is_array( $record ) || empty( $record['revocation_pending'] )
            || ! hash_equals( (string) ( $record['revocation_attempted_at'] ?? '' ),
                (string) $expected_attempted_at ) )
            return new WP_Error( 'mad4b_google_manual_revoke_record_drift',
                'Encrypted Google grant changed before local cleanup.' );
        $audit = array(
            'contract' => 'mad4b.google-manual-revocation-attestation.v1',
            'site_uuid' => (string) ( $site['site_uuid'] ?? '' ),
            'revocation_attempted_at' => (string) $expected_attempted_at,
            'attested_at' => gmdate( 'c' ),
            'operator_user_id' => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
            'google_account_removal_attested' => true,
            'provider_api_revocation_confirmed' => false,
            'recovery_method' => 'explicit_external_google_account_removal',
            'revocation_attempts' => self::safe_revocation_attempts( $connection['revocation_attempts'] ?? array() ),
        );
        // Site-keyed integrity seal; never record plaintext tokens or their
        // encrypted envelopes inside the durable operator attestation.
        $audit['seal'] = hash_hmac( 'sha256', wp_json_encode( $audit ), wp_salt( 'auth' ) );
        if ( ! self::write_option( self::MANUAL_REVOCATION_AUDIT_OPTION, $audit ) )
            return new WP_Error( 'mad4b_google_manual_revoke_audit_write_failed',
                'No local token was deleted because manual attestation evidence could not be stored.' );
        // Fail closed if the token option changed after the original admission.
        $fresh = self::token_record();
        if ( ! is_array( $fresh ) || empty( $fresh['revocation_pending'] )
            || ! hash_equals( (string) ( $fresh['revocation_attempted_at'] ?? '' ),
                (string) $expected_attempted_at ) )
            return new WP_Error( 'mad4b_google_manual_revoke_record_drift',
                'Pending grant changed during manual cleanup. Retry from current state.' );
        if ( ! self::delete_option_verified( self::TOKEN_OPTION ) )
            return new WP_Error( 'mad4b_google_manual_revoke_local_delete_failed',
                'Manual attestation stored, but the old local token was not confirmed deleted.' );
        $result = self::connection_status();
        if ( ! empty( $result['connected'] ) || ! empty( $result['revocation_pending'] ) )
            return new WP_Error( 'mad4b_google_manual_revoke_readback_mismatch',
                'Local credential readback still reports the pending grant; reconnect remains blocked.' );
        $result['manual_google_account_removal_attested'] = true;
        $result['remote_revocation_confirmed'] = false;
        return $result;
    }

	public static function disconnect() {
		$stored = get_option( self::TOKEN_OPTION, array() );
		$stored_present = is_array( $stored ) && self::CONTRACT === ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' );
		$record = self::token_record();
		if ( $stored_present && ( ! is_array( $record ) || empty( $record['refresh_token'] ) ) ) {
			self::delete_option_verified( self::TOKEN_OPTION );
			return new WP_Error(
				'mad4b_google_drive_token_unreadable_manual_revoke_required',
				'Stored Google token cannot be decrypted, so remote revocation cannot be proven. Local credentials were discarded; revoke MAD4B access manually in the Google account before reconnecting.'
			);
		}
		$token = is_array( $record ) && ! empty( $record['refresh_token'] ) ? (string) $record['refresh_token'] : ( is_array( $record ) && ! empty( $record['access_token'] ) ? (string) $record['access_token'] : '' );
		if ( '' === $token ) {
			self::delete_option_verified( self::TOKEN_OPTION );
			$status = self::connection_status();
			$status['remote_revocation_attempted'] = false;
			$status['remote_revocation_confirmed'] = false;
			$status['remote_revocation_error'] = '';
			return $status;
		}

		$attempt = self::revoke_google_token_attempt( $token );
		$attempts = array( array_merge( $attempt, array( 'credential_type' => ! empty( $record['refresh_token'] ) ? 'refresh' : 'access' ) ) );
		$confirmed = ! empty( $attempt['confirmed'] );
		$revocation_error = (string) $attempt['error'];
		$used_access_fallback = false;
		// Google may reject a previously rotated or revoked REFRESH token
		// with HTTP 400 while the separately issued access token can still
		// revoke the same grant. Make one bounded second attempt only when
		// its credential differs. Never interpret HTTP 400 as success.
		$access_token = is_array( $record ) ? (string) ( $record['access_token'] ?? '' ) : '';
		if ( ! $confirmed && 'google_revocation_http_400' === $revocation_error && '' !== $access_token && ! hash_equals( $token, $access_token ) ) {
			$used_access_fallback = true;
			$fallback = self::revoke_google_token_attempt( $access_token );
			$attempts[] = array_merge( $fallback, array( 'credential_type' => 'access' ) );
			$confirmed = ! empty( $fallback['confirmed'] );
			if ( $confirmed ) $revocation_error = '';
			else $revocation_error = (string) $fallback['error'];
		}

		if ( $confirmed ) {
			if ( ! self::delete_option_verified( self::TOKEN_OPTION ) ) return new WP_Error( 'mad4b_google_drive_local_token_delete_failed', 'Google access was revoked remotely, but the local encrypted token could not be removed.' );
			$status = self::connection_status();
			$status['remote_revocation_attempted'] = true;
			$status['remote_revocation_confirmed'] = true;
			$status['remote_revocation_error'] = '';
			$status['revocation_attempts'] = self::safe_revocation_attempts( $attempts );
			return $status;
		}

		$record['revocation_pending'] = true;
		$record['revocation_error'] = $revocation_error ? $revocation_error : 'google_revocation_unconfirmed';
		$record['revocation_attempted_at'] = gmdate( 'c' );
		$record['revocation_attempts'] = self::safe_revocation_attempts( $attempts );
		$sealed = self::seal_token_record( $record );
		if ( is_wp_error( $sealed ) ) {
			self::delete_option_verified( self::TOKEN_OPTION );
			return new WP_Error( 'mad4b_google_drive_revocation_state_persist_failed', 'Google revocation was not confirmed and the disabled retry state could not be sealed. Local credentials were discarded; revoke Google access manually before reconnecting.' );
		}
		if ( ! self::write_option( self::TOKEN_OPTION, $sealed ) ) {
			self::delete_option_verified( self::TOKEN_OPTION );
			return new WP_Error( 'mad4b_google_drive_revocation_state_persist_failed', 'Google revocation was not confirmed and the disabled retry state could not be persisted. Local credentials were discarded; revoke Google access manually before reconnecting.' );
		}
		return new WP_Error(
			'mad4b_google_drive_remote_revocation_unconfirmed',
			'Google access could not be confirmed revoked. The connection is disabled locally and retained only to retry revocation.',
			array(
				'revocation_pending' => true,
				'revocation_error' => (string) $record['revocation_error'],
				'revocation_attempted_at' => (string) $record['revocation_attempted_at'],
				'revocation_attempts' => $record['revocation_attempts'],
			)
		);
	}

	public static function about() {
		return self::api_get( self::DRIVE_API . '/about?fields=user(displayName,emailAddress,permissionId)' );
	}

	public static function normalization_capabilities() {
		$zip = class_exists( 'ZipArchive' );
		return array(
			array( 'type' => 'Google Docs', 'mime' => 'application/vnd.google-apps.document', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Exported as bounded plain text.' ),
			array( 'type' => 'Google Sheets', 'mime' => 'application/vnd.google-apps.spreadsheet', 'mode' => 'structured_text', 'status' => $zip ? 'ready' : 'runtime_dependency', 'note' => $zip ? 'Exported as XLSX and normalized across worksheets.' : 'ZipArchive is required for full workbook normalization.' ),
			array( 'type' => 'Google Slides', 'mime' => 'application/vnd.google-apps.presentation', 'mode' => 'structured_text', 'status' => $zip ? 'ready' : 'runtime_dependency', 'note' => $zip ? 'Exported as PPTX and normalized across slides and notes.' : 'ZipArchive is required for presentation normalization.' ),
			array( 'type' => 'Google Drawings', 'mime' => 'application/vnd.google-apps.drawing', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Exported as SVG and normalized from visible text.' ),
			array( 'type' => 'Google Apps Script', 'mime' => 'application/vnd.google-apps.script', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Exported as bounded JSON.' ),
			array( 'type' => 'Google Forms', 'mime' => 'application/vnd.google-apps.form', 'mode' => 'structured_text', 'status' => $zip ? 'ready' : 'runtime_dependency', 'note' => 'Downloaded read-only as ZIP and normalized from textual entries.' ),
			array( 'type' => 'Google Sites', 'mime' => 'application/vnd.google-apps.site', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Downloaded read-only as raw text.' ),
			array( 'type' => 'Jamboard', 'mime' => 'application/vnd.google-apps.jam', 'mode' => 'text_or_ocr', 'status' => 'ready_with_ocr_fallback', 'note' => 'Downloaded read-only as PDF, then normalized through the PDF path.' ),
			array( 'type' => 'Google Vids', 'mime' => 'application/vnd.google-apps.vid', 'mode' => 'transcription', 'status' => self::external_extractor_configured() ? 'ready' : 'extractor_required', 'note' => 'Downloaded via Drive files.download and passed to the governed media extractor.' ),
			array( 'type' => 'Other Google-native content', 'mime' => 'application/vnd.google-apps.* / application/vnd.google-gemini.*', 'mode' => 'auto_detect', 'status' => self::external_extractor_configured() ? 'ready' : 'local_or_extractor', 'note' => 'Future/legacy Google-native types use read-only files.download, content sniffing, then governed extraction when needed. Folders and third-party shortcuts remain metadata-only by definition.' ),
			array( 'type' => 'Text / Markdown / CSV / JSON / XML / HTML / SVG', 'mime' => 'text/*', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Downloaded and normalized as bounded text.' ),
			array( 'type' => 'DOCX / XLSX / PPTX / ODT / ODS / ODP / EPUB', 'mime' => 'application/*+zip', 'mode' => 'structured_text', 'status' => $zip ? 'ready' : 'runtime_dependency', 'note' => $zip ? 'Normalized locally from the archive without mutating Drive.' : 'ZipArchive is required for archive document normalization.' ),
			array( 'type' => 'RTF', 'mime' => 'application/rtf', 'mode' => 'full_text', 'status' => 'ready', 'note' => 'Normalized locally with bounded RTF decoding.' ),
			array( 'type' => 'PDF', 'mime' => 'application/pdf', 'mode' => 'text_or_ocr', 'status' => 'ready_with_ocr_fallback', 'note' => 'Text PDFs are normalized locally; image-only/scanned PDFs route to the governed media extractor when configured.' ),
			array( 'type' => 'Raster images', 'mime' => 'image/*', 'mode' => 'ocr', 'status' => self::external_extractor_configured() ? 'ready' : 'extractor_required', 'note' => 'SVG is local; raster OCR uses the governed external media extractor.' ),
			array( 'type' => 'Audio / Video / Google Vids', 'mime' => 'audio/*,video/*', 'mode' => 'transcription', 'status' => self::external_extractor_configured() ? 'ready' : 'extractor_required', 'note' => 'Transcription uses the governed external media extractor; Drive OAuth scope is not widened.' ),
		);
	}

	public static function admin_folder_preview( $folder_id ) {
		$folder_id = self::bounded_drive_id( $folder_id );
		if ( '' === $folder_id ) return new WP_Error( 'mad4b_google_drive_folder_id_invalid', 'Google Drive folder ID is invalid.' );
		if ( 'root' === strtolower( $folder_id ) ) return array( 'id' => 'root', 'name' => 'My Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => array() );

		$url = self::DRIVE_API . '/files/' . rawurlencode( $folder_id ) . '?' . http_build_query(
			array(
				'fields' => 'id,name,mimeType,parents,driveId,webViewLink,capabilities(canAddChildren)',
				'supportsAllDrives' => 'true',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$file = self::passive_admin_api_get( $url );
		if ( is_wp_error( $file ) ) return $file;
		if ( 'application/vnd.google-apps.folder' !== ( isset( $file['mimeType'] ) ? (string) $file['mimeType'] : '' ) ) return new WP_Error( 'mad4b_google_drive_not_folder', 'Selected Google Drive item is not a folder.' );
		return $file;
	}

	public static function admin_list_folders_preview( $parent_id = 'root' ) {
		$parent_id = self::bounded_drive_id( $parent_id );
		if ( '' === $parent_id ) return new WP_Error( 'mad4b_google_drive_parent_id_invalid', 'Google Drive parent folder ID is invalid.' );
		$q = "'" . str_replace( "'", "\\'", $parent_id ) . "' in parents and trashed = false and mimeType = 'application/vnd.google-apps.folder'";
		$url = self::DRIVE_API . '/files?' . http_build_query(
			array(
				'q' => $q,
				'pageSize' => 100,
				'fields' => 'files(id,name,mimeType,parents,driveId,webViewLink)',
				'spaces' => 'drive',
				'supportsAllDrives' => 'true',
				'includeItemsFromAllDrives' => 'true',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$data = self::passive_admin_api_get( $url );
		if ( is_wp_error( $data ) ) return $data;
		$items = isset( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : array();
		usort( $items, static function ( $a, $b ) { return strcasecmp( isset( $a['name'] ) ? $a['name'] : '', isset( $b['name'] ) ? $b['name'] : '' ); } );
		return $items;
	}

	private static function passive_admin_api_get( $url ) {
		$record = self::token_record();
		if ( ! is_array( $record ) || empty( $record['refresh_token'] ) ) return new WP_Error( 'mad4b_google_drive_not_connected', 'Google Drive is not connected.' );
		if ( ! empty( $record['revocation_pending'] ) ) return new WP_Error( 'mad4b_google_drive_revocation_pending', 'Google Drive access is disabled while remote revocation is pending.' );
		$expires_at = isset( $record['expires_at'] ) ? (int) $record['expires_at'] : 0;
		if ( empty( $record['access_token'] ) || $expires_at <= time() + 30 ) {
			return new WP_Error(
				'mad4b_google_drive_admin_preview_refresh_required',
				'Google Drive access token refresh is required. Passive folder browsing never refreshes or persists OAuth tokens during page rendering.',
				array( 'network_request_suppressed' => true, 'token_refresh_suppressed' => true )
			);
		}
		$timeout = self::provider_timeout( 3 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_get(
			esc_url_raw( $url ),
			array(
				'timeout' => min( 3.0, (float) $timeout ),
				'redirection' => 0,
				'headers' => array(
					'Authorization' => 'Bearer ' . (string) $record['access_token'],
					'Accept' => 'application/json',
				),
			)
		);
		return self::decode_json_response( $response, 'mad4b_google_drive_admin_preview_failed' );
	}

	public static function get_folder( $folder_id ) {
		$folder_id = self::bounded_drive_id( $folder_id );
		if ( '' === $folder_id ) return new WP_Error( 'mad4b_google_drive_folder_id_invalid', 'Google Drive folder ID is invalid.' );
		if ( 'root' === $folder_id ) return array( 'id' => 'root', 'name' => 'My Drive', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => array() );
		$url = self::DRIVE_API . '/files/' . rawurlencode( $folder_id ) . '?' . http_build_query(
			array(
				'fields' => 'id,name,mimeType,parents,driveId,webViewLink,capabilities(canAddChildren)',
				'supportsAllDrives' => 'true',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$file = self::api_get( $url );
		if ( is_wp_error( $file ) ) return $file;
		if ( 'application/vnd.google-apps.folder' !== ( isset( $file['mimeType'] ) ? (string) $file['mimeType'] : '' ) ) return new WP_Error( 'mad4b_google_drive_not_folder', 'Selected Google Drive item is not a folder.' );
		return $file;
	}

	public static function list_folders( $parent_id = 'root' ) {
		$items = self::list_children( $parent_id, true );
		if ( is_wp_error( $items ) ) return $items;
		usort( $items, static function ( $a, $b ) { return strcasecmp( isset( $a['name'] ) ? $a['name'] : '', isset( $b['name'] ) ? $b['name'] : '' ); } );
		return $items;
	}

	/**
	 * Transport timeout is not an OAuth failure and must never produce an
	 * apparently complete Drive inventory. Treat it as a partial scan only.
	 */
	public static function is_scan_budget_exhaustion( $result ) {
		return is_wp_error( $result ) && 'mad4b_google_drive_scan_time_budget_exhausted' === (string) $result->get_error_code();
	}

	/**
	 * Classify one bounded change page from the original provider.
	 * A change is Drive-wide evidence, not proof that a selected folder changed.
	 * No cursor or changed file identity leaves this internal verifier.
	 */
	/** Read-only relevance hints from the change page and historical folder chain. */
	private static function change_parent_observation(array $change,array $inventory): string {
		$unknown='parent_membership_unresolved_count';
		$file=$change['file']??null;$root=$inventory['root']['id']??null;
		if(($change['removed']??false)!==false||!is_array($file)
		||!is_string($root)||$root===''||$root==='root'
		||($file['id']??null)!==($change['fileId']??null)
		||!is_string($file['mimeType']??null)||$file['mimeType']===''
		||$file['mimeType']==='application/vnd.google-apps.shortcut'
		||($file['trashed']??false)!==false
		||!is_array($file['parents']??null)||count($file['parents'])!==1)return $unknown;
		$parent=reset($file['parents']);
		if(!is_string($parent)||!preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$parent))return $unknown;
		if($parent===$root)return 'direct_parent_match_count';
		if(($inventory['recursive']??null)!==true)return $unknown;
		$folders=$inventory['folder_parents']??[];
		if(!is_array($folders))return $unknown;
		$visited=[];
		for($depth=0;$depth<8;$depth++){
			if(isset($visited[$parent])||!is_string($folders[$parent]??null))return $unknown;
			$visited[$parent]=true;$parent=$folders[$parent];
			if($parent===$root)return 'historical_parent_chain_match_count';
		}
		return $unknown;
	}
	/** Advisory scope of review, not a content-change proof or execution plan. */
	private static function scan_change_impact(array $change,array $inventory,array $files): string {
		$id=$change['fileId'];
		if($id===($inventory['root']['id']??null))return 'source_root_review';
		$folders=is_array($inventory['folder_parents']??null)?$inventory['folder_parents']:[];
		if(isset($folders[$id]))return 'subtree_inventory_review';
		$known=$files[$id]??null;
		if(($change['removed']??null)===true)
			return $known?'removed_member_review':'membership_review';
		$file=$change['file']??null;
		if(self::change_parent_observation($change,$inventory)==='parent_membership_unresolved_count')
			return 'membership_review';
		if($known){
			$parent=reset($file['parents']);
			if(($known['parent_folder_id']??null)!==$parent||($known['mimeType']??null)!==$file['mimeType'])
				return 'membership_review';
		}
		if($file['mimeType']==='application/vnd.google-apps.folder')return 'subtree_inventory_review';
		return 'file_content_review';
	}
	private static function classify_scan_change_response($result, array $inventory=[]) {
		if(is_wp_error($result))return $result;
		$invalid=static function(){return new WP_Error('mad4b_scan_change_response_invalid','Drive change observation has an invalid envelope.');};
		if(!is_array($result)||($result['kind']??null)!=='drive#changeList')return $invalid();
		foreach(['nextPageToken','newStartPageToken'] as $field)
			if(array_key_exists($field,$result)&&!is_string($result[$field]))return $invalid();
		$next=$result['nextPageToken']??'';$terminal=$result['newStartPageToken']??'';
		if($next!==''&&$terminal!=='')return $invalid();
		if(array_key_exists('changes',$result)&&!is_array($result['changes']))return $invalid();
		$changes=$result['changes']??[];
		foreach($changes as $change){
			if(!is_array($change)||!is_string($change['fileId']??null)||$change['fileId']===''
				|| (array_key_exists('removed',$change)&&!is_bool($change['removed'])))return $invalid();
		}
		if($changes){
			// Use only the already observed identities in the internal inventory.
			// A missing ID can be a new file, a move, or an unenumerated child.
			$root=$inventory['root']['id']??null;
			$seen=is_array($inventory['seen']??null)?$inventory['seen']:[];
			$evidence=['observed_root_count'=>0,'observed_member_count'=>0,'unresolved_membership_count'=>0,
				'removed_count'=>0,'observed_change_count'=>count($changes),
				'change_feed_terminal'=>$next===''&&$terminal!=='',
				'outside_source_proven'=>false,'inventory_freshness_verified'=>false,
				'selective_rescan_authorized'=>false,
				'direct_parent_match_count'=>0,'historical_parent_chain_match_count'=>0,
				'parent_membership_unresolved_count'=>0,
				'impact_review_counts'=>['source_root_review'=>0,'subtree_inventory_review'=>0,
				 'file_content_review'=>0,'removed_member_review'=>0,'membership_review'=>0],
				'impact_scope_advisory_only'=>true];
			$files=[];
			foreach((array)($inventory['assets']??[]) as $asset)
				if(is_array($asset)&&is_string($asset['file_id']??null))$files[$asset['file_id']]=$asset;
			foreach($changes as $change){
				$id=$change['fileId'];
				if($id===$root)++$evidence['observed_root_count'];
				elseif(($seen[$id]??null)===true)++$evidence['observed_member_count'];
				else {
					++$evidence['unresolved_membership_count'];
					++$evidence[self::change_parent_observation($change,$inventory)];
				}
				if(($change['removed']??null)===true)++$evidence['removed_count'];
				++$evidence['impact_review_counts'][self::scan_change_impact($change,$inventory,$files)];
			}
			return new WP_Error('mad4b_scan_provider_changed','Drive reported a change; source relevance requires independent review.',$evidence);
		}
		if($next!==''||$terminal==='')return new WP_Error('mad4b_scan_change_observation_incomplete','Drive change observation is not terminal.');
		return true;
	}

	/**
	 * Read a bounded sequence through the existing provider and original token.
	 * Partial or malformed feeds never prove freshness. Tokens stay internal.
	 */
	private static function observe_scan_change_pages(string $token,array $inventory,callable $fetch,int $max_pages=8,bool $continuable=false) {
		$contract='mad4b.drive-change-observation-continuation.v1';
		$invalid=static function(){return new WP_Error('mad4b_scan_change_response_invalid','Drive change pagination is invalid.');};
		$origin=hash('sha256',$token);$seen=[];$summary=[];$pages=0;$resumed=false;
		if($continuable&&isset($inventory['change_observation'])){
			$prior=$inventory['change_observation'];
			if(!is_array($prior)||($prior['contract']??null)!==$contract||($prior['origin_sha256']??null)!==$origin
			 ||!is_string($prior['next_token']??null)||!is_array($prior['seen_token_hashes']??null)
			 ||!is_array($prior['summary']??null)||!is_int($prior['observed_page_count']??null)
			 ||$prior['observed_page_count']!==count($prior['seen_token_hashes']))return $invalid();
			$token=$prior['next_token'];$seen=$prior['seen_token_hashes'];$summary=$prior['summary'];$pages=$prior['observed_page_count'];$resumed=true;
		}
		$max_pages=max(1,min(8,$max_pages));
		for($page=1;$page<=$max_pages;$page++){
			$token_hash=hash('sha256',$token);
			if($token===''||strlen($token)>2048||isset($seen[$token_hash]))return $invalid();
			$result=$fetch($token);
			if(is_wp_error($result))return $result;
			$classified=self::classify_scan_change_response($result,$inventory);
			if(is_wp_error($classified)&&!in_array($classified->get_error_code(),
				['mad4b_scan_provider_changed','mad4b_scan_change_observation_incomplete'],true))return $classified;
			if(count($result['changes']??[])>25)return $invalid();
			$seen[$token_hash]=true;++$pages;
			if(is_wp_error($classified)&&$classified->get_error_code()==='mad4b_scan_provider_changed'){
				$data=$classified->get_error_data();
				if(!$summary)$summary=$data;
				else{
					foreach($data as $key=>$value)if(is_int($value))$summary[$key]=($summary[$key]??0)+$value;
					foreach($data['impact_review_counts'] as $key=>$value)$summary['impact_review_counts'][$key]+=$value;
				}
			}
			$next=$result['nextPageToken']??'';
			if($next===''){
				if(($result['newStartPageToken']??'')==='')return new WP_Error('mad4b_scan_change_observation_incomplete','Drive change observation is not terminal.');
				if($summary){
					$summary['change_feed_terminal']=true;$summary['observed_page_count']=$pages;
					return new WP_Error('mad4b_scan_provider_changed','Drive reported a change; source relevance requires independent review.',$summary);
				}
				// A resumed observation does not replace the original fresh final verifier.
				return $resumed?new WP_Error('mad4b_scan_change_observation_incomplete','Historical change observation ended; fresh final verification is required.'):true;
			}
			if(isset($seen[hash('sha256',$next)])||strlen($next)>2048)return $invalid();
			$token=$next;
		}
		if(!$continuable)return new WP_Error('mad4b_scan_change_observation_incomplete','Bounded change observation requires additional pages.');
		if($summary)$summary['change_feed_terminal']=false;
		return ['contract'=>$contract,'origin_sha256'=>$origin,'next_token'=>$token,
		 'seen_token_hashes'=>$seen,'summary'=>$summary,'observed_page_count'=>$pages];
	}

	/** One bounded page under the existing source/brand/OAuth identity. */
	public static function scan_source_page( array $source, array $input ) {
		if ( ! class_exists( 'MAD4B_SCP_Drive_Scan_Continuation' ) ) require_once __DIR__ . '/class-mad4b-scp-drive-scan-continuation.php';
		if ( ! class_exists( 'MAD4B_SCP_Distributed_Lock' ) ) require_once __DIR__ . '/class-mad4b-scp-distributed-lock.php';
		$checkpoint = MAD4B_SCP_Operational_Integrity::capture();
		if ( is_wp_error( $checkpoint ) ) return $checkpoint;
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile', false ) || empty( MAD4B_SCP_Site_Profile::status()['authority_ready'] ) || !hash_equals( (string) MAD4B_SCP_Site_Profile::site_uuid(), (string) ( $checkpoint['scope']['site_uuid'] ?? '' ) ) ) return new WP_Error( 'mad4b_scan_site_scope_unready', 'Resumable inventory requires the enrolled, integrity-bound company site.' );
		$grant = self::encrypted_grant_identity_sha256(); if ( is_wp_error( $grant ) ) return $grant;
		$connection = self::connection_status();
		if ( empty( $connection['token_healthy'] ) ) return new WP_Error( 'mad4b_scan_fresh_connection_required', 'Verify the governed Google connection refresh before starting or resuming an inventory.' );
		$source_digest = hash( 'sha256', wp_json_encode( $source ) );
		$registered = MAD4B_SCP_Context_Authority::source( $source['source_id'] ?? '' );
		if ( empty($registered) || !hash_equals($source_digest,hash('sha256',wp_json_encode($registered))) ) return new WP_Error('mad4b_scan_source_scope_mismatch','Only the exact currently registered source may be scanned.');
		$actor = class_exists( 'MAD4B_SCP_Identity_Context' ) ? MAD4B_SCP_Identity_Context::current() : array();
		$actor_digest = hash( 'sha256', wp_json_encode( array_intersect_key( is_array($actor)?$actor:array(), array_flip(array('auth_method','wp_user_id','subject_fingerprint','client_fingerprint')) ) ) );
		$scope = array( 'checkpoint_owner'=>array($checkpoint['scope']['site_uuid'],$checkpoint['scope']['brand_ref'],$checkpoint['actor_user_id'],$actor_digest,$source['source_id']),
			'integrity'=>$checkpoint['fingerprint'], 'actor'=>$actor_digest, 'source'=>$source_digest,
			'grant'=>$grant, 'registry_revision'=>MAD4B_SCP_Context_Authority::registry_revision() );
		$previous = self::$scan_deadline; self::$scan_deadline = microtime( true ) + self::MAX_SCAN_WALL_SECONDS;
		try {
			$root = self::get_folder( $source['external_root_id'] ?? '' ); if ( is_wp_error( $root ) ) return $root;
			$drive_id = (string) ( $root['driveId'] ?? '' );
			$scope['drive_id']=$drive_id; $scope['root_id']=$root['id'];
			$provider = static function ( $action, $data ) use ( $checkpoint, $grant, $source, $source_digest, $scope, $drive_id ) {
				if ( 'revalidate' === $action ) {
					$valid = MAD4B_SCP_Operational_Integrity::assert_unchanged( $checkpoint, false );
					if ( is_wp_error( $valid ) ) return $valid;
					$current_grant = self::encrypted_grant_identity_sha256();
					$current_source = MAD4B_SCP_Context_Authority::source( $source['source_id'] );
					return ! is_wp_error( $current_grant ) && hash_equals( $grant, $current_grant )
						&& hash_equals( $source_digest, hash( 'sha256', wp_json_encode( $current_source ) ) )
						&& $scope['registry_revision'] === MAD4B_SCP_Context_Authority::registry_revision();
				}
				if ( 'begin' === $action || 'verify' === $action ) {
					$params = array( 'supportsAllDrives'=>'true' ); if ( '' !== $drive_id ) $params['driveId']=$drive_id;
					if ( 'begin' === $action ) {
						$params['fields']='startPageToken';
						$result=self::api_get(self::DRIVE_API.'/changes/startPageToken?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
						return is_wp_error($result)?$result:($result['startPageToken']??'');
					}
					$params+=array('pageSize'=>25,'includeItemsFromAllDrives'=>'true',
						'fields'=>'kind,nextPageToken,newStartPageToken,changes(fileId,removed,file(id,parents,mimeType,trashed))');
					return self::observe_scan_change_pages($data['change_token'],$data,static function($token)use($params){
						$params['pageToken']=$token;
						return self::api_get(self::DRIVE_API.'/changes?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
					},8,($data['complete']??null)===false);
				}
				if ( 'list' === $action ) {
					$id=self::bounded_drive_id($data['id']);
					$params=array('q'=>"'".$id."' in parents and trashed = false",'pageSize'=>25,
						'fields'=>'kind,nextPageToken,incompleteSearch,files(id,name,mimeType,modifiedTime,size,md5Checksum,parents,driveId,webViewLink,appProperties)',
						'supportsAllDrives'=>'true','includeItemsFromAllDrives'=>'true');
					if ( ''!==$data['token'] ) $params['pageToken']=$data['token'];
					$result=self::api_get(self::DRIVE_API.'/files?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
					if (is_wp_error($result)) return $result;
					if (!is_array($result) || 'drive#fileList'!==($result['kind']??'')) return new WP_Error('mad4b_scan_provider_page_invalid','Drive listing envelope is unverified.');
					if (!array_key_exists('files',$result)) $result['files']=array();
					return $result;
				}
				$record=self::fetch_text_content_record($data); if (is_wp_error($record))return $record;
				$text=(string)($record['content']??'');
				return array('file_id'=>$data['id'],'title'=>$data['name']??'','path'=>$data['path'],
					'parent_folder_id'=>$data['parents'][0]??'','mimeType'=>$data['mimeType']??'',
					'modifiedTime'=>$data['modifiedTime']??'','size'=>$data['size']??'',
					'webViewLink'=>$data['webViewLink']??'','appProperties'=>$data['appProperties']??array(),
					'normalized_text'=>$text,'content_complete'=>true===($record['complete']??false),
					'content_bytes'=>strlen($text),'content_hash'=>hash('sha256',$text),
					'normalization_status'=>$record['normalization_status']??'unknown',
					'normalization_reason'=>$record['normalization_reason']??'');
			};
			return MAD4B_SCP_Drive_Scan_Continuation::run($scope,$root,!empty($source['recursive']),
				$input['scan_cursor']??'', !empty($input['final_only']),$provider, true === ($input['restart_scan']??false));
		} finally { self::$scan_deadline = $previous; }
	}

	public static function scan_folder( $folder_id, $recursive = true ) {
		$scan_clock_started = microtime( true );
		$deadline = $scan_clock_started + self::MAX_SCAN_WALL_SECONDS;
		$previous_scan_deadline = self::$scan_deadline;
		self::$scan_deadline = $deadline;
		$folder = self::get_folder( $folder_id );
		if ( is_wp_error( $folder ) ) {
			self::$scan_deadline = $previous_scan_deadline;
			return $folder;
		}
		$started_at = gmdate( 'c' );
		$scan_generation = hash( 'sha256', (string) $folder['id'] . '|' . $started_at . '|' . ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'mad4b-', true ) ) );
		$queue = array( array( 'id' => (string) $folder['id'], 'path' => (string) $folder['name'], 'depth' => 0 ) );
		$assets = array();
		$visited = array();
		$complete = true;
		$truncation_reasons = array();
		$reused_asset_count = 0;
		$fetched_asset_count = 0;

		while ( $queue ) {
			if ( microtime( true ) >= $deadline ) {
				$complete = false;
				$truncation_reasons[] = 'scan_time_budget';
				break;
			}
			if ( count( $assets ) >= self::MAX_SCAN_FILES ) {
				$complete = false;
				$truncation_reasons[] = 'scan_file_limit';
				break;
			}
			if ( count( $visited ) >= self::MAX_SCAN_FOLDERS ) {
				$complete = false;
				$truncation_reasons[] = 'scan_folder_limit';
				break;
			}

			$current = array_shift( $queue );
			$id = (string) $current['id'];
			if ( isset( $visited[ $id ] ) ) continue;
			$visited[ $id ] = true;

			$children_result = self::list_children( $id, false, true );
			if ( is_wp_error( $children_result ) ) {
				if ( self::is_scan_budget_exhaustion( $children_result ) ) {
					// Retain only observed records. An unlisted folder is NOT a missing set.
					$complete = false;
					$truncation_reasons[] = 'scan_time_budget';
					break;
				}
				self::$scan_deadline = $previous_scan_deadline;
				return $children_result;
			}
			if ( empty( $children_result['complete'] ) ) {
				$complete = false;
				foreach ( isset( $children_result['truncation_reasons'] ) && is_array( $children_result['truncation_reasons'] ) ? $children_result['truncation_reasons'] : array( 'child_listing_incomplete' ) as $reason ) {
					$truncation_reasons[] = (string) $reason;
				}
			}

			foreach ( isset( $children_result['items'] ) && is_array( $children_result['items'] ) ? $children_result['items'] : array() as $child ) {
				$mime = isset( $child['mimeType'] ) ? (string) $child['mimeType'] : '';
				$name = isset( $child['name'] ) ? (string) $child['name'] : 'Untitled';
				$path = rtrim( (string) $current['path'], '/' ) . '/' . $name;

				if ( 'application/vnd.google-apps.folder' === $mime ) {
					if ( ! $recursive ) continue;
					if ( (int) $current['depth'] >= 8 ) {
						$complete = false;
						$truncation_reasons[] = 'scan_depth_limit';
						continue;
					}
					if ( count( $visited ) + count( $queue ) >= self::MAX_SCAN_FOLDERS ) {
						$complete = false;
						$truncation_reasons[] = 'scan_folder_limit';
						continue;
					}
					$queue[] = array( 'id' => (string) $child['id'], 'path' => $path, 'depth' => (int) $current['depth'] + 1 );
					continue;
				}

				if ( count( $assets ) >= self::MAX_SCAN_FILES ) {
					$complete = false;
					$truncation_reasons[] = 'scan_file_limit';
					break;
				}

				if ( microtime( true ) >= $deadline ) {
					$complete = false;
					$truncation_reasons[] = 'scan_time_budget';
					break;
				}

				// The folder-only legacy scanner has no exact source-bound prior
				// identity. A timestamp alone cannot certify content reuse.
				$reuse_existing = false;
				$content_record = self::fetch_text_content_record( $child );
				++$fetched_asset_count;
				if ( self::is_scan_budget_exhaustion( $content_record ) ) {
					$complete = false;
					$truncation_reasons[] = 'scan_time_budget';
					break;
				}
				if ( is_wp_error( $content_record ) ) {
					$content_record = array(
						'content'=>'','complete'=>false,'bytes'=>0,'normalization_status'=>'error',
						'normalization_reason'=>$content_record->get_error_code(),
					);
				}
				$content_complete = ! empty( $content_record['complete'] );
				if ( ! $content_complete ) {
					// A fully listed folder with an unreadable document is not a
					// complete, reviewable source inventory or absence proof.
					$complete = false;
					$truncation_reasons[] = 'content_normalization_incomplete';
				}
				$text = $content_complete && isset( $content_record['content'] ) ? (string) $content_record['content'] : '';
				$basis = '' !== $text
					? $text
					: ( isset( $child['md5Checksum'] ) && $child['md5Checksum'] ? (string) $child['md5Checksum'] : (string) $child['id'] . '|' . ( isset( $child['modifiedTime'] ) ? $child['modifiedTime'] : '' ) );
				$content_hash = isset( $content_record['content_hash'] ) && preg_match( '/^[a-f0-9]{64}$/', (string) $content_record['content_hash'] )
					? strtolower( (string) $content_record['content_hash'] )
					: hash( 'sha256', $basis );

				$assets[] = array(
					'file_id' => isset( $child['id'] ) ? (string) $child['id'] : '',
					'parent_folder_id' => ! empty( $child['parents'] ) && is_array( $child['parents'] ) ? (string) reset( $child['parents'] ) : '',
					'title' => $name,
					'path' => $path,
					'mimeType' => $mime,
					'modifiedTime' => isset( $child['modifiedTime'] ) ? (string) $child['modifiedTime'] : '',
					'size' => isset( $child['size'] ) ? (string) $child['size'] : '',
					'webViewLink' => isset( $child['webViewLink'] ) ? esc_url_raw( (string) $child['webViewLink'] ) : '',
					'appProperties' => isset( $child['appProperties'] ) && is_array( $child['appProperties'] ) ? $child['appProperties'] : array(),
					'normalized_text' => $text,
					'content_complete' => $content_complete,
					'content_bytes' => isset( $content_record['bytes'] ) ? (int) $content_record['bytes'] : strlen( $text ),
					'normalization_status' => isset( $content_record['normalization_status'] ) ? sanitize_key( (string) $content_record['normalization_status'] ) : ( $content_complete ? 'ready' : 'incomplete' ),
					'normalization_reason' => isset( $content_record['normalization_reason'] ) ? sanitize_key( (string) $content_record['normalization_reason'] ) : '',
					'content_hash' => $content_hash,
					'reuse_existing' => $reuse_existing,
				);
			}
		}

		if ( ! empty( $queue ) ) {
			$complete = false;
			$truncation_reasons[] = 'scan_queue_incomplete';
		}
		$truncation_reasons = array_values( array_unique( array_filter( array_map( 'sanitize_key', $truncation_reasons ) ) ) );
		$result = array(
			'contract' => 'mad4b.google-drive-folder-scan.v2',
			'scan_generation' => $scan_generation,
			'started_at' => $started_at,
			'completed_at' => gmdate( 'c' ),
			'folder' => $folder,
			'recursive' => (bool) $recursive,
			'asset_count' => count( $assets ),
			'folder_count' => count( $visited ),
			'reused_asset_count' => $reused_asset_count,
			'fetched_asset_count' => $fetched_asset_count,
			'elapsed_ms' => (int) round( ( microtime( true ) - $scan_clock_started ) * 1000 ),
			'time_budget_seconds' => self::MAX_SCAN_WALL_SECONDS,
			'complete' => (bool) $complete,
			'truncated' => ! $complete,
			'truncation_reasons' => $truncation_reasons,
			// This is diagnostic evidence only: a partial inventory must never
			// authorize Source Scan Apply, absence or deleted-asset conclusions.
			'partial_scan_requires_complete_rescan' => ! $complete,
			'assets' => $assets,
		);
		self::$scan_deadline = $previous_scan_deadline;
		return $result;
	}

	private static function brand_materialization_properties( array $identity ) {
		$properties = array(
			'mad4b_kind' => 'brand_context',
			'mad4b_artifact' => isset( $identity['artifact_id'] ) ? strtolower( trim( (string) $identity['artifact_id'] ) ) : '',
			'mad4b_source' => isset( $identity['source_id'] ) ? strtolower( trim( (string) $identity['source_id'] ) ) : '',
			'mad4b_idempotency' => isset( $identity['idempotency_key'] ) ? strtolower( trim( (string) $identity['idempotency_key'] ) ) : '',
			'mad4b_request' => isset( $identity['request_sha256'] ) ? strtolower( trim( (string) $identity['request_sha256'] ) ) : '',
		);
		if ( ! preg_match( '/^[a-f0-9-]{36}$/', $properties['mad4b_artifact'] ) ) return new WP_Error( 'mad4b_brand_provider_artifact_identity_invalid', 'Brand materialization requires the exact Artifact UUID.' );
		foreach ( array( 'mad4b_source', 'mad4b_idempotency', 'mad4b_request' ) as $key ) {
			if ( ! preg_match( '/^[a-f0-9]{64}$/', $properties[ $key ] ) ) return new WP_Error( 'mad4b_brand_provider_identity_invalid', 'Brand materialization provider identity is incomplete.', array( 'field' => $key ) );
		}
		return $properties;
	}

	public static function create_brand_asset( $source_id, $name, $content, $format, array $identity ) {
		$source = self::write_source( $source_id, 'create' );
		if ( is_wp_error( $source ) ) return $source;
		$properties = self::brand_materialization_properties( $identity );
		if ( is_wp_error( $properties ) ) return $properties;
		if ( ! hash_equals( (string) $source['source_id'], (string) $properties['mad4b_source'] ) ) return new WP_Error( 'mad4b_brand_provider_source_identity_mismatch', 'Brand materialization provider identity is not bound to the selected source.' );
		$name = trim( sanitize_text_field( (string) $name ) );
		$content = (string) $content;
		$format = sanitize_key( (string) $format );
		if ( '' === $name || strlen( $name ) > 180 ) return new WP_Error( 'mad4b_google_drive_asset_name_invalid', 'Drive asset name is required and must be 180 characters or fewer.' );
		$content_guard = self::validate_write_content( $content );
		if ( is_wp_error( $content_guard ) ) return $content_guard;
		$target_folder_id = self::bounded_drive_id( isset( $source['external_root_id'] ) ? $source['external_root_id'] : '' );
		if ( '' === $target_folder_id || 'root' === $target_folder_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'A specific selected Drive folder is required for creates.' );
		$target_folder = self::get_folder( $target_folder_id );
		if ( is_wp_error( $target_folder ) ) return $target_folder;
		$folder_capabilities = isset( $target_folder['capabilities'] ) && is_array( $target_folder['capabilities'] ) ? $target_folder['capabilities'] : array();
		if ( ! array_key_exists( 'canAddChildren', $folder_capabilities ) ) {
			return new WP_Error(
				'mad4b_google_drive_folder_create_capability_unavailable',
				'Google Drive did not return a create-capability decision for the governed Brand Core folder; creation remains fail-closed.',
				array( 'target_folder_id' => $target_folder_id, 'provider_effect_state' => 'not_started' )
			);
		}
		if ( empty( $folder_capabilities['canAddChildren'] ) ) {
			return new WP_Error(
				'mad4b_google_drive_folder_create_forbidden',
				'The connected Google identity can read the governed Brand Core folder but cannot add files to it.',
				array( 'target_folder_id' => $target_folder_id, 'provider_effect_state' => 'not_started' )
			);
		}
		$file = self::create_provider_file( $target_folder_id, $name, $content, $format, $properties );
		if ( is_wp_error( $file ) ) return $file;
		$observed_properties = isset( $file['appProperties'] ) && is_array( $file['appProperties'] ) ? $file['appProperties'] : array();
		foreach ( $properties as $key => $value ) {
			if ( ! isset( $observed_properties[ $key ] ) || ! hash_equals( (string) $value, (string) $observed_properties[ $key ] ) ) {
				return self::compensate_created_file_failure(
					new WP_Error( 'mad4b_brand_provider_identity_readback_mismatch', 'Created Brand Context file did not read back with its exact provider identity.', array( 'field' => $key ) ),
					$file,
					$source,
					'create'
				);
			}
		}
		$parent_verified = self::verify_created_file_parent( $file, $target_folder_id );
		if ( is_wp_error( $parent_verified ) ) return self::compensate_created_file_failure( $parent_verified, $file, $source, 'create' );
		$observed = self::provider_observed_text( $file, $content );
		if ( is_wp_error( $observed ) ) return self::compensate_created_file_failure( $observed, $file, $source, 'create' );
		$asset = self::provider_asset_payload( $source, $file, $observed );
		$registered = MAD4B_SCP_Context_Authority::upsert_asset_from_provider( (string) $source['source_id'], $asset );
		if ( is_wp_error( $registered ) ) return self::compensate_created_file_failure( $registered, $file, $source, 'create' );
		if ( class_exists( 'MAD4B_SCP_Audit' ) ) {
			MAD4B_SCP_Audit::record(
				'context/materialize-brand-draft',
				array(
					'source_id' => (string) $source['source_id'],
					'asset_id' => (string) $registered['asset_id'],
					'file_id' => (string) $registered['file_id'],
					'target_folder_id' => $target_folder_id,
					'content_sha256' => (string) $registered['content_hash'],
					'artifact_id' => (string) $properties['mad4b_artifact'],
					'idempotency_key' => (string) $properties['mad4b_idempotency'],
					'request_sha256' => (string) $properties['mad4b_request'],
				),
				'ok'
			);
		}
		return array(
			'contract' => 'mad4b.google-drive-brand-context-materialization.v1',
			'operation' => 'brand_context_create',
			'source_id' => (string) $source['source_id'],
			'asset_id' => (string) $registered['asset_id'],
			'file_id' => (string) $registered['file_id'],
			'target_folder_id' => $target_folder_id,
			'content_sha256' => (string) $registered['content_hash'],
			'mime_type' => (string) $registered['mime_type'],
			'app_properties' => $properties,
			'status' => 'created',
		);
	}

	private static function drive_query_literal( $value ) {
		$value = (string) $value;
		return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $value );
	}

	public static function find_brand_materialization_candidates( $source_id, array $identity ) {
		if ( ! class_exists( 'MAD4B_SCP_Context_Authority' ) ) return new WP_Error( 'mad4b_context_authority_unavailable', 'Context Authority is unavailable.' );
		$source = MAD4B_SCP_Context_Authority::source( $source_id );
		if ( empty( $source ) || 'google_drive' !== ( isset( $source['provider'] ) ? (string) $source['provider'] : '' ) ) return new WP_Error( 'mad4b_google_drive_source_not_found', 'Selected Context source is not a Google Drive source.' );
		$properties = self::brand_materialization_properties( $identity );
		if ( is_wp_error( $properties ) ) return $properties;
		$root_id = self::bounded_drive_id( isset( $source['external_root_id'] ) ? $source['external_root_id'] : '' );
		if ( '' === $root_id || 'root' === $root_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'Brand materialization reconciliation requires a specific governed source folder.' );
		$folder = self::get_folder( $root_id );
		if ( is_wp_error( $folder ) ) return $folder;

		$q = "'" . self::drive_query_literal( $root_id ) . "' in parents and trashed = false";
		foreach ( $properties as $key => $value ) {
			$q .= " and appProperties has { key='" . self::drive_query_literal( $key ) . "' and value='" . self::drive_query_literal( $value ) . "' }";
		}
		$params = array(
			'q' => $q,
			'pageSize' => 10,
			'fields' => 'nextPageToken,files(id,name,mimeType,modifiedTime,size,md5Checksum,parents,driveId,webViewLink,appProperties,capabilities(canDownload))',
			'spaces' => 'drive',
			'supportsAllDrives' => 'true',
			'includeItemsFromAllDrives' => 'true',
		);
		$url = self::DRIVE_API . '/files?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		$data = self::api_get( $url );
		if ( is_wp_error( $data ) ) return $data;
		$next = isset( $data['nextPageToken'] ) ? sanitize_text_field( (string) $data['nextPageToken'] ) : '';
		$assets = array();
		foreach ( isset( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : array() as $child ) {
			if ( ! is_array( $child ) ) continue;
			$observed_properties = isset( $child['appProperties'] ) && is_array( $child['appProperties'] ) ? $child['appProperties'] : array();
			$identity_match = true;
			foreach ( $properties as $key => $value ) {
				if ( ! isset( $observed_properties[ $key ] ) || ! hash_equals( (string) $value, (string) $observed_properties[ $key ] ) ) { $identity_match = false; break; }
			}
			if ( ! $identity_match ) continue;
			$content_record = self::fetch_text_content_record( $child );
			if ( is_wp_error( $content_record ) ) {
				$content_record = array(
					'content' => '',
					'complete' => false,
					'bytes' => 0,
					'normalization_status' => 'error',
					'normalization_reason' => $content_record->get_error_code(),
				);
			}
			$content_complete = ! empty( $content_record['complete'] );
			$text = $content_complete && isset( $content_record['content'] ) ? (string) $content_record['content'] : '';
			$basis = '' !== $text
				? $text
				: ( isset( $child['md5Checksum'] ) && $child['md5Checksum'] ? (string) $child['md5Checksum'] : (string) ( isset( $child['id'] ) ? $child['id'] : '' ) . '|' . ( isset( $child['modifiedTime'] ) ? $child['modifiedTime'] : '' ) );
			$assets[] = array(
				'file_id' => isset( $child['id'] ) ? (string) $child['id'] : '',
				'parent_folder_id' => ! empty( $child['parents'] ) && is_array( $child['parents'] ) ? (string) reset( $child['parents'] ) : '',
				'title' => isset( $child['name'] ) ? (string) $child['name'] : 'Untitled',
				'path' => isset( $child['name'] ) ? (string) $child['name'] : '',
				'mimeType' => isset( $child['mimeType'] ) ? (string) $child['mimeType'] : '',
				'modifiedTime' => isset( $child['modifiedTime'] ) ? (string) $child['modifiedTime'] : '',
				'size' => isset( $child['size'] ) ? (string) $child['size'] : '',
				'webViewLink' => isset( $child['webViewLink'] ) ? esc_url_raw( (string) $child['webViewLink'] ) : '',
				'appProperties' => $observed_properties,
				'normalized_text' => $text,
				'content_complete' => $content_complete,
				'content_bytes' => isset( $content_record['bytes'] ) ? (int) $content_record['bytes'] : strlen( $text ),
				'normalization_status' => isset( $content_record['normalization_status'] ) ? sanitize_key( (string) $content_record['normalization_status'] ) : ( $content_complete ? 'ready' : 'incomplete' ),
				'normalization_reason' => isset( $content_record['normalization_reason'] ) ? sanitize_key( (string) $content_record['normalization_reason'] ) : '',
				'content_hash' => hash( 'sha256', $basis ),
			);
		}
		$observed_at = gmdate( 'c' );
		$scan_generation = hash(
			'sha256',
			(string) $source['source_id'] . '|' . (string) $properties['mad4b_idempotency'] . '|' . (string) $properties['mad4b_request'] . '|' . $observed_at . '|' . ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'mad4b-', true ) )
		);
		return array(
			'contract' => 'mad4b.google-drive-brand-materialization-lookup.v1',
			'scan_generation' => $scan_generation,
			'started_at' => $observed_at,
			'completed_at' => gmdate( 'c' ),
			'folder' => $folder,
			'recursive' => false,
			'asset_count' => count( $assets ),
			'folder_count' => 1,
			'complete' => '' === $next,
			'truncated' => '' !== $next,
			'truncation_reasons' => '' === $next ? array() : array( 'identity_lookup_continuation' ),
			'assets' => $assets,
			'provider_identity' => $properties,
		);
	}

	public static function create_asset( $source_id, $name, $content, $format = 'markdown' ) {
		$source = self::write_source( $source_id, 'create' );
		if ( is_wp_error( $source ) ) return $source;
		$name = trim( sanitize_text_field( (string) $name ) );
		$content = (string) $content;
		$format = sanitize_key( (string) $format );
		if ( '' === $name || strlen( $name ) > 180 ) return new WP_Error( 'mad4b_google_drive_asset_name_invalid', 'Drive asset name is required and must be 180 characters or fewer.' );
		$content_guard = self::validate_write_content( $content );
		if ( is_wp_error( $content_guard ) ) return $content_guard;
		$target_folder_id = self::bounded_drive_id( isset( $source['external_root_id'] ) ? $source['external_root_id'] : '' );
		if ( '' === $target_folder_id || 'root' === $target_folder_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'A specific selected Drive folder is required for creates.' );
		$file = self::create_provider_file( $target_folder_id, $name, $content, $format );
		if ( is_wp_error( $file ) ) return $file;
		$parent_verified = self::verify_created_file_parent( $file, $target_folder_id );
		if ( is_wp_error( $parent_verified ) ) return self::compensate_created_file_failure( $parent_verified, $file, $source, 'create' );
		$observed = self::provider_observed_text( $file, $content );
		if ( is_wp_error( $observed ) ) return self::compensate_created_file_failure( $observed, $file, $source, 'create' );
		$asset = self::provider_asset_payload( $source, $file, $observed );
		$registered = MAD4B_SCP_Context_Authority::upsert_asset_from_provider( (string) $source['source_id'], $asset );
		if ( is_wp_error( $registered ) ) return self::compensate_created_file_failure( $registered, $file, $source, 'create' );
		if ( class_exists( 'MAD4B_SCP_Audit' ) ) {
			MAD4B_SCP_Audit::record(
				'context/create-drive-asset',
				array(
					'source_id' => (string) $source['source_id'],
					'asset_id' => (string) $registered['asset_id'],
					'file_id' => (string) $registered['file_id'],
					'target_folder_id' => $target_folder_id,
					'content_sha256' => (string) $registered['content_hash'],
				),
				'ok'
			);
		}
		return array(
			'contract' => 'mad4b.google-drive-asset-mutation.v1',
			'operation' => 'create',
			'source_id' => (string) $source['source_id'],
			'asset_id' => (string) $registered['asset_id'],
			'file_id' => (string) $registered['file_id'],
			'target_folder_id' => $target_folder_id,
			'content_sha256' => (string) $registered['content_hash'],
			'mime_type' => (string) $registered['mime_type'],
			'status' => 'created',
		);
	}

	public static function update_asset( $asset_id, $expected_content_hash, $content ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_context_asset_not_found', 'Context asset was not found.' );
		$source = self::write_source( isset( $asset['source_id'] ) ? $asset['source_id'] : '', 'update' );
		if ( is_wp_error( $source ) ) return $source;
		$expected_content_hash = strtolower( trim( (string) $expected_content_hash ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected_content_hash ) ) return new WP_Error( 'mad4b_google_drive_expected_hash_invalid', 'Expected content hash must be SHA-256.' );
		if ( empty( $asset['content_hash'] ) || ! hash_equals( (string) $asset['content_hash'], $expected_content_hash ) ) return new WP_Error( 'mad4b_google_drive_asset_registry_stale', 'Context asset registry changed since the mutation was planned.', array( 'current_content_hash' => isset( $asset['content_hash'] ) ? (string) $asset['content_hash'] : '' ) );
		$content = (string) $content;
		$content_guard = self::validate_write_content( $content );
		if ( is_wp_error( $content_guard ) ) return $content_guard;
		if ( strlen( $content ) > self::MAX_REVERSIBLE_TEXT_BYTES ) return new WP_Error( 'mad4b_google_drive_reversible_write_too_large', 'Governed Drive update exceeds the reversible snapshot limit.', array( 'max_bytes' => self::MAX_REVERSIBLE_TEXT_BYTES ) );
		$file_id = isset( $asset['file_id'] ) ? (string) $asset['file_id'] : '';
		$membership = self::assert_file_within_source( $file_id, $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( $file_id );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$current_text = self::fetch_text_content( $metadata );
		if ( is_wp_error( $current_text ) ) return $current_text;
		$current_hash = hash( 'sha256', (string) $current_text );
		if ( ! hash_equals( $expected_content_hash, $current_hash ) ) return new WP_Error( 'mad4b_google_drive_asset_remote_stale', 'Google Drive content changed since the Context asset was read.', array( 'current_content_hash' => $current_hash ) );
		$updated = self::replace_provider_file_content( $metadata, $content );
		if ( is_wp_error( $updated ) ) return $updated;
		$observed = self::provider_observed_text( $updated, $content );
		if ( is_wp_error( $observed ) ) return $observed;
		$payload = self::provider_asset_payload( $source, $updated, $observed, $asset );
		$registered = MAD4B_SCP_Context_Authority::upsert_asset_from_provider( (string) $source['source_id'], $payload, $asset );
		if ( is_wp_error( $registered ) ) return $registered;
		return array(
			'contract' => 'mad4b.google-drive-asset-mutation.v1',
			'operation' => 'update',
			'source_id' => (string) $source['source_id'],
			'asset_id' => (string) $registered['asset_id'],
			'file_id' => (string) $registered['file_id'],
			'before_sha256' => $expected_content_hash,
			'after_sha256' => (string) $registered['content_hash'],
			'status' => 'updated',
		);
	}

	public static function recreate_asset( $asset_id, $content, $format = 'google_doc' ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_context_asset_not_found', 'Context asset was not found.' );
		if ( 'unavailable' !== ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) ) return new WP_Error( 'mad4b_google_drive_recreate_requires_unavailable_asset', 'Recreate is only allowed for a Context asset confirmed unavailable by the latest source scan.' );
		$source = self::write_source( isset( $asset['source_id'] ) ? $asset['source_id'] : '', 'recreate' );
		if ( is_wp_error( $source ) ) return $source;
		$absence = self::assert_original_file_absent( isset( $asset['file_id'] ) ? $asset['file_id'] : '', $asset, $source );
		if ( is_wp_error( $absence ) ) return $absence;
		$target_folder_id = self::resolve_recreate_target_folder( $asset, $source );
		if ( is_wp_error( $target_folder_id ) ) return $target_folder_id;
		$content = (string) $content;
		$content_guard = self::validate_write_content( $content );
		if ( is_wp_error( $content_guard ) ) return $content_guard;
		if ( strlen( $content ) > self::MAX_REVERSIBLE_TEXT_BYTES ) return new WP_Error( 'mad4b_google_drive_reversible_write_too_large', 'Governed Drive recreation exceeds the reversible snapshot limit.', array( 'max_bytes' => self::MAX_REVERSIBLE_TEXT_BYTES ) );
		$title = isset( $asset['title'] ) ? (string) $asset['title'] : 'Recreated Context Asset';
		$title = preg_replace( '/\s+\(recreated[^)]*\)$/i', '', $title );
		$file = self::create_provider_file( $target_folder_id, $title, $content, $format );
		if ( is_wp_error( $file ) ) return $file;
		$parent_verified = self::verify_created_file_parent( $file, $target_folder_id );
		if ( is_wp_error( $parent_verified ) ) return self::compensate_created_file_failure( $parent_verified, $file, $source, 'recreate' );
		$observed = self::provider_observed_text( $file, $content );
		if ( is_wp_error( $observed ) ) return self::compensate_created_file_failure( $observed, $file, $source, 'recreate' );
		$payload = self::provider_asset_payload( $source, $file, $observed, $asset );
		$transition = MAD4B_SCP_Context_Authority::register_recreated_asset( (string) $asset_id, (string) $source['source_id'], $payload, $asset );
		if ( is_wp_error( $transition ) ) return self::compensate_created_file_failure( $transition, $file, $source, 'recreate' );
		$registered = isset( $transition['replacement'] ) && is_array( $transition['replacement'] ) ? $transition['replacement'] : array();
		if ( empty( $registered['asset_id'] ) || empty( $registered['file_id'] ) ) {
			return self::compensate_created_file_failure(
				new WP_Error( 'mad4b_context_recreate_registry_transition_invalid', 'Context recreation registry transition returned an invalid replacement binding.' ),
				$file,
				$source,
				'recreate'
			);
		}
		return array(
			'contract' => 'mad4b.google-drive-asset-mutation.v1',
			'operation' => 'recreate',
			'source_id' => (string) $source['source_id'],
			'previous_asset_id' => (string) $asset_id,
			'asset_id' => (string) $registered['asset_id'],
			'file_id' => (string) $registered['file_id'],
			'content_sha256' => (string) $registered['content_hash'],
			'status' => 'recreated',
		);
	}

	public static function reversible_update_state( $asset_id, $expected_content_hash = '' ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_context_asset_not_found', 'Context asset was not found.' );
		if ( 'ready' !== ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) ) return new WP_Error( 'mad4b_google_drive_update_asset_not_ready', 'Only a ready Context asset can be updated.' );
		$source = self::write_source( isset( $asset['source_id'] ) ? $asset['source_id'] : '', 'update' );
		if ( is_wp_error( $source ) ) return $source;
		$file_id = isset( $asset['file_id'] ) ? (string) $asset['file_id'] : '';
		$membership = self::assert_file_within_source( $file_id, $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( $file_id );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$mime = isset( $metadata['mimeType'] ) ? strtolower( (string) $metadata['mimeType'] ) : '';
		if ( 'application/vnd.google-apps.document' === $mime ) return new WP_Error( 'mad4b_google_docs_rich_rollback_not_certified', 'In-place Google Docs text replacement is not mounted until rich document structure has an exact rollback contract. Recreate remains available for assets confirmed unavailable.' );
		if ( 0 !== strpos( $mime, 'text/' ) && ! in_array( $mime, array( 'application/json', 'application/xml', 'application/csv' ), true ) ) return new WP_Error( 'mad4b_google_drive_reversible_update_type_unsupported', 'This Drive file type is not certified for reversible in-place text update.', array( 'mime_type' => $mime ) );
		$content = self::fetch_text_content( $metadata );
		if ( is_wp_error( $content ) ) return $content;
		if ( strlen( $content ) > self::MAX_REVERSIBLE_TEXT_BYTES ) return new WP_Error( 'mad4b_google_drive_reversible_snapshot_too_large', 'Current Drive asset exceeds the reversible snapshot limit.', array( 'max_bytes' => self::MAX_REVERSIBLE_TEXT_BYTES ) );
		$hash = hash( 'sha256', (string) $content );
		$expected_content_hash = strtolower( trim( (string) $expected_content_hash ) );
		if ( '' !== $expected_content_hash && ( ! preg_match( '/^[a-f0-9]{64}$/', $expected_content_hash ) || ! hash_equals( $expected_content_hash, $hash ) ) ) return new WP_Error( 'mad4b_google_drive_reversible_snapshot_stale', 'Drive asset changed before reversible mutation capture.', array( 'current_content_hash' => $hash ) );
		return array(
			'asset_id' => (string) $asset['asset_id'],
			'source_id' => (string) $asset['source_id'],
			'file_id' => $file_id,
			'mime_type' => isset( $metadata['mimeType'] ) ? (string) $metadata['mimeType'] : '',
			'status' => (string) $asset['status'],
			'content' => (string) $content,
			'content_sha256' => $hash,
		);
	}

	public static function reversible_recreate_state( $asset_id ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_context_asset_not_found', 'Context asset was not found.' );
		$source = self::write_source( isset( $asset['source_id'] ) ? $asset['source_id'] : '', 'recreate' );
		if ( is_wp_error( $source ) ) return $source;
		$status = isset( $asset['status'] ) ? (string) $asset['status'] : '';
		$replacement_asset_id = isset( $asset['replacement_asset_id'] ) ? (string) $asset['replacement_asset_id'] : '';

		if ( 'unavailable' === $status && '' === $replacement_asset_id ) {
			$absence = self::assert_original_file_absent( isset( $asset['file_id'] ) ? $asset['file_id'] : '', $asset, $source );
			if ( is_wp_error( $absence ) ) return $absence;
		}
		if ( 'rollback_pending' === $status && '' !== $replacement_asset_id ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_recovery_required',
				'Recreate rollback is already pending. Complete registry/provider recovery before another mutation is attempted.',
				array(
					'asset_id' => (string) $asset['asset_id'],
					'replacement_asset_id' => $replacement_asset_id,
					'rollback_started_at' => isset( $asset['rollback_started_at'] ) ? (string) $asset['rollback_started_at'] : '',
				)
			);
		}

		$state = array(
			'asset_id' => (string) $asset['asset_id'],
			'source_id' => (string) $asset['source_id'],
			'original_file_id' => isset( $asset['file_id'] ) ? (string) $asset['file_id'] : '',
			'parent_folder_id' => isset( $asset['parent_folder_id'] ) ? (string) $asset['parent_folder_id'] : '',
			'status' => $status,
			'availability_reason' => isset( $asset['availability_reason'] ) ? (string) $asset['availability_reason'] : '',
			'absence_scan_generation' => isset( $asset['absence_scan_generation'] ) ? (string) $asset['absence_scan_generation'] : '',
			'replacement_asset_id' => $replacement_asset_id,
			'replacement_file_id' => '',
			'replacement_content_sha256' => '',
		);
		if ( 'unavailable' === $status && '' === $replacement_asset_id ) return $state;
		if ( 'recreated' !== $status || '' === $replacement_asset_id ) return new WP_Error( 'mad4b_google_drive_recreate_state_invalid', 'Context asset is neither an unavailable original nor a verified recreated asset.' );

		$replacement = MAD4B_SCP_Context_Authority::asset( $replacement_asset_id );
		if ( empty( $replacement ) || empty( $replacement['file_id'] ) || ! hash_equals( (string) $asset['source_id'], (string) $replacement['source_id'] ) ) return new WP_Error( 'mad4b_google_drive_replacement_registry_invalid', 'Recreated Context asset replacement binding is missing or invalid.' );
		$membership = self::assert_file_within_source( (string) $replacement['file_id'], $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( (string) $replacement['file_id'] );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$content = self::fetch_text_content( $metadata );
		if ( is_wp_error( $content ) ) return $content;
		if ( strlen( $content ) > self::MAX_REVERSIBLE_TEXT_BYTES ) return new WP_Error( 'mad4b_google_drive_reversible_snapshot_too_large', 'Recreated Drive asset exceeds the reversible snapshot limit.', array( 'max_bytes' => self::MAX_REVERSIBLE_TEXT_BYTES ) );
		$state['replacement_file_id'] = (string) $replacement['file_id'];
		$state['replacement_content_sha256'] = hash( 'sha256', (string) $content );
		return $state;
	}

	public static function rollback_created_brand_asset( array $receipt, $allow_unmarked = false ) {
		foreach ( array( 'artifact_id', 'source_id', 'asset_id', 'file_id', 'target_folder_id', 'after_sha256', 'mime_type', 'receipt_sha256', 'provider_identity' ) as $field ) {
			if ( empty( $receipt[ $field ] ) ) return new WP_Error( 'mad4b_brand_create_rollback_receipt_incomplete', 'Brand Context create rollback receipt is incomplete.', array( 'field' => $field ) );
		}
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( (string) $receipt['asset_id'] ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_brand_create_rollback_asset_missing', 'Generated Brand Context asset is missing.' );
		if ( ! $allow_unmarked && ( empty( $asset['generated_artifact_id'] ) || ! hash_equals( strtolower( (string) $asset['generated_artifact_id'] ), strtolower( (string) $receipt['artifact_id'] ) ) ) ) return new WP_Error( 'mad4b_brand_create_rollback_artifact_mismatch', 'Only the exact Brand Context Artifact created by this materialization may be rolled back.' );
		if ( ! $allow_unmarked && ( empty( $asset['materialization_receipt_sha256'] ) || ! hash_equals( strtolower( (string) $asset['materialization_receipt_sha256'] ), strtolower( (string) $receipt['receipt_sha256'] ) ) ) ) return new WP_Error( 'mad4b_brand_create_rollback_receipt_mismatch', 'Brand Context materialization receipt binding changed; rollback denied.' );
		foreach ( array( 'source_id', 'file_id' ) as $field ) {
			if ( empty( $asset[ $field ] ) || ! hash_equals( (string) $asset[ $field ], (string) $receipt[ $field ] ) ) return new WP_Error( 'mad4b_brand_create_rollback_binding_drift', 'Generated Brand Context binding changed after creation.', array( 'field' => $field ) );
		}
		$source = self::write_source( (string) $receipt['source_id'], 'create' );
		if ( is_wp_error( $source ) ) return $source;
		$membership = self::assert_file_within_source( (string) $receipt['file_id'], $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( (string) $receipt['file_id'] );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$expected_properties = is_array( $receipt['provider_identity'] ) ? $receipt['provider_identity'] : array();
		$observed_properties = isset( $metadata['appProperties'] ) && is_array( $metadata['appProperties'] ) ? $metadata['appProperties'] : array();
		foreach ( array( 'mad4b_kind', 'mad4b_artifact', 'mad4b_source', 'mad4b_idempotency', 'mad4b_request' ) as $key ) {
			if ( empty( $expected_properties[ $key ] ) || empty( $observed_properties[ $key ] ) || ! hash_equals( (string) $expected_properties[ $key ], (string) $observed_properties[ $key ] ) ) {
				return new WP_Error( 'mad4b_brand_create_rollback_provider_identity_drift', 'Generated Brand Context provider identity changed; rollback denied.', array( 'field' => $key ) );
			}
		}
		$parents = isset( $metadata['parents'] ) && is_array( $metadata['parents'] ) ? array_values( array_filter( array_map( 'strval', $metadata['parents'] ) ) ) : array();
		if ( 1 !== count( $parents ) || ! hash_equals( (string) $receipt['target_folder_id'], (string) reset( $parents ) ) ) return new WP_Error( 'mad4b_brand_create_rollback_parent_drift', 'Generated Brand Context parent folder changed; rollback denied.' );
		$mime = isset( $metadata['mimeType'] ) ? (string) $metadata['mimeType'] : '';
		if ( ! hash_equals( (string) $receipt['mime_type'], $mime ) ) return new WP_Error( 'mad4b_brand_create_rollback_mime_drift', 'Generated Brand Context MIME type changed; rollback denied.' );
		$content = self::fetch_text_content( $metadata );
		if ( is_wp_error( $content ) ) return $content;
		$current_sha = hash( 'sha256', (string) $content );
		if ( ! hash_equals( strtolower( (string) $receipt['after_sha256'] ), strtolower( $current_sha ) ) ) return new WP_Error( 'mad4b_brand_create_rollback_content_drift', 'Generated Brand Context file changed after creation; rollback denied.', array( 'current_sha256' => $current_sha ) );
		$deleted = self::delete_provider_file_for_rollback( (string) $receipt['file_id'], $source );
		if ( is_wp_error( $deleted ) ) return $deleted;
		return array( 'contract' => 'mad4b.rollback.google-drive-brand-context-create.v1', 'provider_deleted' => true, 'file_id' => (string) $receipt['file_id'], 'content_sha256' => $current_sha );
	}

	public static function restore_update_state( array $target, array $before_state ) {
		$asset_id = isset( $target['asset_id'] ) ? (string) $target['asset_id'] : '';
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) || ! array_key_exists( 'content', $before_state ) ) return new WP_Error( 'mad4b_google_drive_update_restore_state_invalid', 'Drive update rollback state is incomplete.' );
		foreach ( array( 'source_id', 'file_id' ) as $field ) {
			if ( empty( $target[ $field ] ) || empty( $before_state[ $field ] ) || ! hash_equals( (string) $target[ $field ], (string) $before_state[ $field ] ) ) return new WP_Error( 'mad4b_google_drive_update_restore_target_mismatch', 'Drive update rollback target no longer matches the captured asset identity.' );
		}
		if ( ! hash_equals( (string) $asset['source_id'], (string) $target['source_id'] ) || ! hash_equals( (string) $asset['file_id'], (string) $target['file_id'] ) ) return new WP_Error( 'mad4b_google_drive_update_restore_registry_drift', 'Context asset identity changed after the recorded Drive update.' );
		$source = self::write_source( (string) $asset['source_id'], 'update' );
		if ( is_wp_error( $source ) ) return $source;
		$membership = self::assert_file_within_source( (string) $asset['file_id'], $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( (string) $asset['file_id'] );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$restored = self::replace_provider_file_content( $metadata, (string) $before_state['content'] );
		if ( is_wp_error( $restored ) ) return $restored;
		$observed = self::provider_observed_text( $restored, (string) $before_state['content'] );
		if ( is_wp_error( $observed ) ) return $observed;
		$payload = self::provider_asset_payload( $source, $restored, $observed, $asset );
		$registered = MAD4B_SCP_Context_Authority::upsert_asset_from_provider( (string) $source['source_id'], $payload, $asset );
		return is_wp_error( $registered ) ? $registered : true;
	}

	public static function restore_recreate_state( array $target, array $before_state ) {
		$asset_id = isset( $target['asset_id'] ) ? (string) $target['asset_id'] : '';
		$current = self::reversible_recreate_state( $asset_id );
		if ( is_wp_error( $current ) ) return $current;
		if ( 'recreated' !== ( isset( $current['status'] ) ? (string) $current['status'] : '' ) || empty( $current['replacement_asset_id'] ) || empty( $current['replacement_file_id'] ) ) return new WP_Error( 'mad4b_google_drive_recreate_restore_state_invalid', 'Recreated Drive asset has no exact replacement to undo.' );
		if ( empty( $before_state['asset_id'] ) || ! hash_equals( (string) $before_state['asset_id'], $asset_id ) || 'unavailable' !== ( isset( $before_state['status'] ) ? (string) $before_state['status'] : '' ) ) return new WP_Error( 'mad4b_google_drive_recreate_restore_before_invalid', 'Recreate rollback does not contain the unavailable original state.' );
		$source = self::write_source( (string) $current['source_id'], 'recreate' );
		if ( is_wp_error( $source ) ) return $source;
		$audit = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array();
		if ( ! is_array( $audit ) || empty( $audit['ready'] ) ) return new WP_Error( 'mad4b_google_drive_recreate_undo_audit_not_ready', 'Append-only audit storage must be ready before deleting a replacement during canonical undo.' );

		$intent = MAD4B_SCP_Context_Authority::begin_recreated_asset_rollback( $asset_id, (string) $current['replacement_asset_id'] );
		if ( is_wp_error( $intent ) ) return $intent;

		$deleted = self::delete_provider_file_for_rollback( (string) $current['replacement_file_id'], $source );
		if ( is_wp_error( $deleted ) ) {
			$cancel = MAD4B_SCP_Context_Authority::cancel_recreated_asset_rollback( $asset_id, (string) $current['replacement_asset_id'], $deleted->get_error_code() );
			if ( is_wp_error( $cancel ) ) {
				return new WP_Error(
					'mad4b_google_drive_recreate_rollback_recovery_required',
					'Provider deletion failed and rollback intent could not be cancelled cleanly. Manual governed recovery is required.',
					array(
						'provider_error_code' => $deleted->get_error_code(),
						'registry_error_code' => $cancel->get_error_code(),
						'asset_id' => $asset_id,
						'replacement_asset_id' => (string) $current['replacement_asset_id'],
						'replacement_file_id' => (string) $current['replacement_file_id'],
						'provider_deleted' => false,
					)
				);
			}
			return $deleted;
		}

		$finalized = MAD4B_SCP_Context_Authority::rollback_recreated_asset( $asset_id, (string) $current['replacement_asset_id'], $before_state );
		if ( is_wp_error( $finalized ) ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_rollback_recovery_required',
				'The exact replacement file was deleted, but the Context registry could not finalize rollback. The persisted rollback intent prevents further mutation until recovery completes.',
				array(
					'registry_error_code' => $finalized->get_error_code(),
					'asset_id' => $asset_id,
					'replacement_asset_id' => (string) $current['replacement_asset_id'],
					'replacement_file_id' => (string) $current['replacement_file_id'],
					'provider_deleted' => true,
					'rollback_intent_contract' => isset( $intent['contract'] ) ? (string) $intent['contract'] : '',
				)
			);
		}
		return $finalized;
	}

	private static function verify_created_file_parent( array $file, $expected_folder_id ) {
		$expected_folder_id = self::bounded_drive_id( $expected_folder_id );
		$file_id = self::bounded_drive_id( isset( $file['id'] ) ? $file['id'] : '' );
		if ( '' === $expected_folder_id || 'root' === $expected_folder_id || '' === $file_id ) return new WP_Error( 'mad4b_google_drive_created_parent_verification_invalid', 'Created Drive file cannot be bound to an invalid target folder or provider identity.' );
		$parents = isset( $file['parents'] ) && is_array( $file['parents'] ) ? array_values( array_filter( array_map( 'strval', $file['parents'] ) ) ) : array();
		if ( empty( $parents ) ) {
			$metadata = self::get_file_metadata( $file_id );
			if ( is_wp_error( $metadata ) ) return $metadata;
			$parents = isset( $metadata['parents'] ) && is_array( $metadata['parents'] ) ? array_values( array_filter( array_map( 'strval', $metadata['parents'] ) ) ) : array();
		}
		if ( 1 !== count( $parents ) || ! hash_equals( $expected_folder_id, (string) reset( $parents ) ) ) {
			return new WP_Error(
				'mad4b_google_drive_created_parent_mismatch',
				'Google Drive created the asset outside the exact selected target folder; the write will be compensated.',
				array( 'file_id' => $file_id, 'expected_folder_id' => $expected_folder_id, 'observed_parent_count' => count( $parents ) )
			);
		}
		return true;
	}

	private static function provider_observed_text( array $file, $fallback ) {
		$observed = self::fetch_text_content( $file );
		if ( is_wp_error( $observed ) ) return $observed;
		if ( '' === (string) $observed && '' !== (string) $fallback ) return new WP_Error( 'mad4b_google_drive_write_readback_empty', 'Google Drive write completed but provider readback was unexpectedly empty.' );
		return (string) $observed;
	}

	private static function compensate_created_file_failure( $provider_error, array $file, array $source, $operation ) {
		$provider_error = is_wp_error( $provider_error ) ? $provider_error : new WP_Error( 'mad4b_google_drive_post_create_verification_failed', 'Google Drive file creation could not be verified.' );
		$file_id = self::bounded_drive_id( isset( $file['id'] ) ? $file['id'] : '' );
		$operation = sanitize_key( (string) $operation );
		if ( '' === $file_id ) return $provider_error;

		$cleanup = self::delete_provider_file_for_rollback( $file_id, $source, false );
		$cleanup_ok = true === $cleanup;
		if ( class_exists( 'MAD4B_SCP_Audit' ) ) {
			MAD4B_SCP_Audit::record(
				'mad4b/context-drive-post-create-compensation',
				array(
					'operation' => $operation,
					'source_id' => isset( $source['source_id'] ) ? (string) $source['source_id'] : '',
					'file_id' => $file_id,
					'provider_error_code' => $provider_error->get_error_code(),
					'cleanup_ok' => $cleanup_ok,
					'cleanup_error_code' => is_wp_error( $cleanup ) ? $cleanup->get_error_code() : '',
				),
				$cleanup_ok ? 'ok' : 'failure'
			);
		}
		if ( $cleanup_ok ) return $provider_error;
		return new WP_Error(
			'mad4b_google_drive_post_create_compensation_failed',
			'Google Drive creation failed verification and the exact newly-created file could not be removed automatically.',
			array(
				'operation' => $operation,
				'source_id' => isset( $source['source_id'] ) ? (string) $source['source_id'] : '',
				'file_id' => $file_id,
				'provider_error_code' => $provider_error->get_error_code(),
				'cleanup_error_code' => is_wp_error( $cleanup ) ? $cleanup->get_error_code() : 'unknown',
			)
		);
	}

	private static function delete_provider_file_for_rollback( $file_id, array $source, $require_source_membership = true ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive replacement file ID is invalid.' );
		if ( $require_source_membership ) {
			$membership = self::assert_file_within_source( $file_id, $source );
			if ( is_wp_error( $membership ) ) return $membership;
		}
		$token = self::access_token();
		if ( is_wp_error( $token ) ) return $token;
		$url = self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '?supportsAllDrives=true';
		$response = wp_remote_request(
			esc_url_raw( $url ),
			array(
				'method' => 'DELETE',
				'timeout' => 25,
				'redirection' => 0,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) ) return $response;
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status && 204 !== $status ) return new WP_Error( 'mad4b_google_drive_rollback_delete_failed', 'Canonical Drive rollback could not remove the exact replacement file.', array( 'status' => $status ) );
		return true;
	}

	public static function read_context_asset( $asset_id ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return new WP_Error( 'mad4b_context_asset_not_found', 'Context asset was not found.' );
		if ( 'ready' !== ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) ) return new WP_Error( 'mad4b_context_asset_not_ready', 'Context asset is not ready for runtime loading.' );
		if ( array_key_exists( 'content_complete', $asset ) && empty( $asset['content_complete'] ) ) return new WP_Error( 'mad4b_context_asset_content_incomplete', 'Context asset normalization is incomplete and cannot be used as governed runtime context.' );
		$source = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::source( isset( $asset['source_id'] ) ? $asset['source_id'] : '' ) : array();
		if ( empty( $source ) || 'google_drive' !== ( isset( $source['provider'] ) ? (string) $source['provider'] : '' ) ) return new WP_Error( 'mad4b_context_asset_source_invalid', 'Context asset is not bound to the governed Google Drive source provider.' );
		$file_id = isset( $asset['file_id'] ) ? (string) $asset['file_id'] : '';
		$membership = self::assert_file_within_source( $file_id, $source );
		if ( is_wp_error( $membership ) ) return $membership;
		$metadata = self::get_file_metadata( $file_id );
		if ( is_wp_error( $metadata ) ) return $metadata;
		$content_record = self::fetch_text_content_record( $metadata );
		if ( is_wp_error( $content_record ) ) return $content_record;
		if ( empty( $content_record['complete'] ) ) return new WP_Error( 'mad4b_context_asset_content_incomplete', 'Context asset provider readback is incomplete; refresh and normalize the source before using it.' );
		$content = isset( $content_record['content'] ) ? (string) $content_record['content'] : '';
		if ( '' === $content ) return new WP_Error( 'mad4b_context_asset_text_unavailable', 'Context asset does not expose normalized text through the certified read provider.' );
		$observed_hash = hash( 'sha256', $content );
		$registered_hash = isset( $asset['content_hash'] ) ? strtolower( trim( (string) $asset['content_hash'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $registered_hash ) || ! hash_equals( $registered_hash, $observed_hash ) ) {
			return new WP_Error(
				'mad4b_context_asset_remote_drift',
				'Context asset changed in Google Drive after the last governed scan; refresh and review the asset before using it as runtime context.',
				array(
					'asset_id' => isset( $asset['asset_id'] ) ? (string) $asset['asset_id'] : '',
					'registered_content_hash' => $registered_hash,
					'observed_content_hash' => $observed_hash,
				)
			);
		}
		return array(
			'contract' => 'mad4b.context-asset-read.v2',
			'asset_id' => isset( $asset['asset_id'] ) ? (string) $asset['asset_id'] : '',
			'source_id' => isset( $asset['source_id'] ) ? (string) $asset['source_id'] : '',
			'file_id' => $file_id,
			'content' => $content,
			'bytes' => strlen( $content ),
			'content_complete' => true,
			'content_sha256' => $observed_hash,
			'mime_type' => isset( $metadata['mimeType'] ) ? (string) $metadata['mimeType'] : '',
			'observed_at' => gmdate( 'c' ),
		);
	}

	public static function asset_write_capabilities( $asset_id ) {
		$asset = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::asset( $asset_id ) : array();
		if ( empty( $asset ) ) return array( 'update' => false, 'recreate' => false, 'blockers' => array( 'context_asset_not_found' ) );
		$source = MAD4B_SCP_Context_Authority::source( isset( $asset['source_id'] ) ? $asset['source_id'] : '' );
		$status = self::connection_status();
		$blockers = array();
		if ( empty( $status['write_available'] ) ) $blockers[] = 'google_drive_write_scope_not_granted';
		if ( empty( $source ) ) $blockers[] = 'context_source_not_found';
		if ( ! empty( $source ) && 'task_attachment' === ( isset( $source['mode'] ) ? (string) $source['mode'] : '' ) ) $blockers[] = 'task_source_write_forbidden';
		$mime = isset( $asset['mime_type'] ) ? strtolower( (string) $asset['mime_type'] ) : '';
		$text_update_type = 0 === strpos( $mime, 'text/' ) || in_array( $mime, array( 'application/json', 'application/xml', 'application/csv' ), true );
		$update = ! empty( $status['write_available'] )
			&& 'ready' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' )
			&& $text_update_type
			&& ! empty( $source )
			&& MAD4B_SCP_Context_Authority::source_allows_write( (string) $source['source_id'], 'update' );
		$recreate = ! empty( $status['write_available'] )
			&& 'unavailable' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' )
			&& ! empty( $source )
			&& MAD4B_SCP_Context_Authority::source_allows_write( (string) $source['source_id'], 'recreate' );
		if ( 'ready' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) && 'application/vnd.google-apps.document' === $mime ) $blockers[] = 'google_docs_rich_rollback_not_certified';
		elseif ( 'ready' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) && ! $text_update_type ) $blockers[] = 'asset_type_not_certified_for_reversible_update';
		if ( 'ready' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) && ! empty( $source ) && ! MAD4B_SCP_Context_Authority::source_allows_write( (string) $source['source_id'], 'update' ) ) $blockers[] = 'source_policy_blocks_update';
		if ( 'unavailable' === ( isset( $asset['status'] ) ? (string) $asset['status'] : '' ) && ! empty( $source ) && ! MAD4B_SCP_Context_Authority::source_allows_write( (string) $source['source_id'], 'recreate' ) ) $blockers[] = 'source_policy_blocks_recreate';
		return array(
			'contract' => 'mad4b.context-asset-write-capabilities.v1',
			'asset_id' => isset( $asset['asset_id'] ) ? (string) $asset['asset_id'] : '',
			'source_id' => isset( $asset['source_id'] ) ? (string) $asset['source_id'] : '',
			'write_available' => ! empty( $status['write_available'] ),
			'update' => (bool) $update,
			'recreate' => (bool) $recreate,
			'update_reversible' => (bool) $update,
			'recreate_reversible' => (bool) $recreate,
			'blockers' => array_values( array_unique( $blockers ) ),
		);
	}

	private static function write_source( $source_id, $operation ) {
		$status = self::connection_status();
		if ( empty( $status['write_available'] ) ) return new WP_Error( 'mad4b_google_drive_write_scope_required', 'Google Drive is connected without governed read+write scope. Upgrade the connection before attempting a Drive mutation.' );
		if ( ! class_exists( 'MAD4B_SCP_Context_Authority' ) ) return new WP_Error( 'mad4b_context_authority_unavailable', 'Context Authority is unavailable.' );
		$source = MAD4B_SCP_Context_Authority::source( $source_id );
		if ( empty( $source ) || 'google_drive' !== ( isset( $source['provider'] ) ? (string) $source['provider'] : '' ) ) return new WP_Error( 'mad4b_google_drive_source_not_found', 'Selected Context source is not a Google Drive source.' );
		if ( 'root' === (string) $source['external_root_id'] ) return new WP_Error( 'mad4b_google_drive_root_write_forbidden', 'Drive write operations require a specific selected source folder; My Drive root is intentionally read-only.' );
		$operation = sanitize_key( (string) $operation );
		if ( ! MAD4B_SCP_Context_Authority::source_allows_write( (string) $source['source_id'], $operation ) ) {
			return new WP_Error(
				'mad4b_google_drive_source_write_policy_denied',
				'The selected Context source policy does not allow this Drive mutation.',
				array(
					'source_id' => (string) $source['source_id'],
					'operation' => $operation,
					'write_policy' => isset( $source['write_policy'] ) ? (string) $source['write_policy'] : 'read_only',
				)
			);
		}
		return $source;
	}

	private static function validate_write_content( $content ) {
		$bytes = strlen( (string) $content );
		if ( $bytes < 1 ) return new WP_Error( 'mad4b_google_drive_empty_write_denied', 'Drive asset content cannot be empty.' );
		if ( $bytes > self::MAX_WRITE_BYTES ) return new WP_Error( 'mad4b_google_drive_write_too_large', 'Drive asset content exceeds the governed write size limit.', array( 'max_bytes' => self::MAX_WRITE_BYTES ) );
		if ( '' === wp_check_invalid_utf8( (string) $content ) ) return new WP_Error( 'mad4b_google_drive_write_utf8_required', 'Drive asset content must be valid UTF-8 text.' );
		return true;
	}

	private static function recreate_parent_candidate( array $asset, array $source ) {
		$root_id = self::bounded_drive_id( isset( $source['external_root_id'] ) ? $source['external_root_id'] : '' );
		if ( '' === $root_id || 'root' === $root_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'A specific selected Drive source folder is required for recreation.' );
		$parent_folder_id = self::bounded_drive_id( isset( $asset['parent_folder_id'] ) ? $asset['parent_folder_id'] : '' );
		if ( '' === $parent_folder_id ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_parent_unavailable',
				'Original asset has no exact parent-folder lineage. Rescan the governed source before attempting recreation.'
			);
		}
		$is_source_root = hash_equals( $root_id, $parent_folder_id );
		if ( ! $is_source_root && empty( $source['recursive'] ) ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_parent_outside_source',
				'Non-recursive Context sources may recreate assets only in the selected source folder itself.',
				array(
					'parent_folder_id' => $parent_folder_id,
					'root_id' => $root_id,
					'reason' => 'non_recursive_source_boundary',
				)
			);
		}
		return array(
			'root_id' => $root_id,
			'parent_folder_id' => $parent_folder_id,
			'is_source_root' => $is_source_root,
		);
	}

	private static function resolve_recreate_target_folder( array $asset, array $source ) {
		$candidate = self::recreate_parent_candidate( $asset, $source );
		if ( is_wp_error( $candidate ) ) return $candidate;
		$parent_folder_id = (string) $candidate['parent_folder_id'];
		if ( ! empty( $candidate['is_source_root'] ) ) return $parent_folder_id;

		$metadata = self::get_file_metadata( $parent_folder_id );
		if ( is_wp_error( $metadata ) ) {
			$data = $metadata->get_error_data();
			return new WP_Error(
				'mad4b_google_drive_recreate_parent_unavailable',
				'Original parent folder is not currently readable. Recreation will not fall back to the source root.',
				array(
					'parent_folder_id' => $parent_folder_id,
					'provider_error_code' => $metadata->get_error_code(),
					'http_status' => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0,
				)
			);
		}
		if ( 'application/vnd.google-apps.folder' !== ( isset( $metadata['mimeType'] ) ? (string) $metadata['mimeType'] : '' ) ) {
			return new WP_Error( 'mad4b_google_drive_recreate_parent_not_folder', 'Stored parent lineage no longer points to a Google Drive folder.' );
		}
		$membership = self::assert_file_within_source( $parent_folder_id, $source );
		if ( is_wp_error( $membership ) ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_parent_outside_source',
				'Original parent folder is no longer inside the selected governed source.',
				array( 'parent_folder_id' => $parent_folder_id, 'membership_error' => $membership->get_error_code() )
			);
		}
		return $parent_folder_id;
	}

	private static function create_provider_file( $folder_id, $name, $content, $format, array $app_properties = array() ) {
		$folder_id = self::bounded_drive_id( $folder_id );
		if ( '' === $folder_id || 'root' === $folder_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'A specific selected Drive folder is required for writes.' );
		$format = sanitize_key( (string) $format );
		$target_mime = '';
		$media_mime = 'text/plain; charset=UTF-8';
		if ( 'google_doc' === $format ) $target_mime = 'application/vnd.google-apps.document';
		elseif ( 'markdown' === $format ) { $target_mime = 'text/markdown'; $media_mime = 'text/markdown; charset=UTF-8'; if ( ! preg_match( '/\.md$/i', $name ) ) $name .= '.md'; }
		elseif ( 'text' === $format ) { $target_mime = 'text/plain'; if ( ! preg_match( '/\.txt$/i', $name ) ) $name .= '.txt'; }
		else return new WP_Error( 'mad4b_google_drive_write_format_invalid', 'Drive write format must be google_doc, markdown, or text.' );
		$metadata = array( 'name' => $name, 'parents' => array( $folder_id ), 'mimeType' => $target_mime );
		if ( ! empty( $app_properties ) ) {
			$bounded = array();
			foreach ( $app_properties as $key => $value ) {
				$key = (string) $key;
				$value = (string) $value;
				if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $key ) || '' === $value || strlen( $value ) > 124 ) return new WP_Error( 'mad4b_google_drive_app_property_invalid', 'Drive appProperties must use bounded MAD4B keys and values.' );
				$bounded[ $key ] = $value;
			}
			$metadata['appProperties'] = $bounded;
		}
		$boundary = 'mad4b_' . wp_generate_password( 24, false, false );
		$body = '--' . $boundary . "\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n" . wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			. "\r\n--" . $boundary . "\r\nContent-Type: " . $media_mime . "\r\n\r\n" . (string) $content . "\r\n--" . $boundary . "--";
		$url = self::DRIVE_UPLOAD_API . '/files?uploadType=multipart&supportsAllDrives=true&fields=' . rawurlencode( 'id,name,mimeType,parents,modifiedTime,webViewLink,appProperties' );
		return self::authorized_json_request( 'POST', $url, $body, 'multipart/related; boundary=' . $boundary, 'mad4b_google_drive_create_failed' );
	}

	private static function replace_provider_file_content( array $metadata, $content ) {
		$file_id = self::bounded_drive_id( isset( $metadata['id'] ) ? $metadata['id'] : '' );
		$mime = isset( $metadata['mimeType'] ) ? strtolower( (string) $metadata['mimeType'] ) : '';
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		if ( 'application/vnd.google-apps.document' === $mime ) return self::replace_google_doc_body( $file_id, $content );
		if ( 0 !== strpos( $mime, 'text/' ) && ! in_array( $mime, array( 'application/json', 'application/xml', 'application/csv' ), true ) ) {
			return new WP_Error( 'mad4b_google_drive_asset_update_unsupported', 'This Drive file type cannot be safely updated as governed text. Use recreate instead.', array( 'mime_type' => $mime ) );
		}
		$url = self::DRIVE_UPLOAD_API . '/files/' . rawurlencode( $file_id ) . '?uploadType=media&supportsAllDrives=true&fields=' . rawurlencode( 'id,name,mimeType,parents,modifiedTime,webViewLink,appProperties' );
		return self::authorized_json_request( 'PATCH', $url, (string) $content, ( $mime ? $mime : 'text/plain' ) . '; charset=UTF-8', 'mad4b_google_drive_update_failed' );
	}

	private static function replace_google_doc_body( $file_id, $content ) {
		$url = self::DOCS_API . '/documents/' . rawurlencode( $file_id );
		$document = self::authorized_json_request( 'GET', $url, null, '', 'mad4b_google_docs_read_failed' );
		if ( is_wp_error( $document ) ) return $document;
		$end_index = 1;
		foreach ( isset( $document['body']['content'] ) && is_array( $document['body']['content'] ) ? $document['body']['content'] : array() as $node ) {
			if ( isset( $node['endIndex'] ) ) $end_index = max( $end_index, absint( $node['endIndex'] ) );
		}
		$requests = array();
		if ( $end_index > 2 ) $requests[] = array( 'deleteContentRange' => array( 'range' => array( 'startIndex' => 1, 'endIndex' => $end_index - 1 ) ) );
		$requests[] = array( 'insertText' => array( 'location' => array( 'index' => 1 ), 'text' => (string) $content ) );
		$updated = self::authorized_json_request( 'POST', $url . ':batchUpdate', wp_json_encode( array( 'requests' => $requests ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'application/json; charset=UTF-8', 'mad4b_google_docs_update_failed' );
		if ( is_wp_error( $updated ) ) return $updated;
		return self::get_file_metadata( $file_id );
	}

	private static function provider_absence_from_metadata_result( $result ) {
		if ( ! is_wp_error( $result ) ) {
			return new WP_Error(
				'mad4b_google_drive_recreate_original_restored',
				'Original Google Drive asset exists again. Rescan Context before attempting recreation.'
			);
		}
		$data = $result->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( 404 === $status ) return true;
		return new WP_Error(
			'mad4b_google_drive_recreate_absence_unverified',
			'Google Drive did not prove the original asset is absent; recreation remains fail-closed.',
			array(
				'provider_error_code' => $result->get_error_code(),
				'http_status' => $status,
			)
		);
	}

	private static function assert_original_file_absent( $file_id, array $asset = array(), array $source = array() ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Original Google Drive file ID is invalid.' );
		if ( empty( $source ) || empty( $source['external_root_id'] ) ) return new WP_Error( 'mad4b_google_drive_recreate_absence_source_invalid', 'Recreation requires the exact governed source binding used by the last complete scan.' );
		if ( empty( $source['last_scan_complete'] ) || empty( $source['last_complete_scan_generation'] ) ) return new WP_Error( 'mad4b_google_drive_recreate_complete_scan_required', 'Recreation requires a complete governed source scan proving the original asset was not observed.' );
		if ( empty( $asset['absence_scan_generation'] ) || ! hash_equals( (string) $source['last_complete_scan_generation'], (string) $asset['absence_scan_generation'] ) ) {
			return new WP_Error( 'mad4b_google_drive_recreate_absence_generation_stale', 'Unavailable-asset evidence is not bound to the latest complete source scan.' );
		}

		$root = self::get_folder( (string) $source['external_root_id'] );
		if ( is_wp_error( $root ) ) return new WP_Error( 'mad4b_google_drive_recreate_source_unreadable', 'The governed source root is not currently readable; absence cannot be proven.', array( 'provider_error_code' => $root->get_error_code() ) );

		$parent_id = self::bounded_drive_id( isset( $asset['parent_folder_id'] ) ? $asset['parent_folder_id'] : '' );
		if ( '' === $parent_id ) return new WP_Error( 'mad4b_google_drive_recreate_parent_unavailable', 'Original parent lineage is required before absence can be proven.' );
		$parent = self::get_file_metadata( $parent_id );
		if ( is_wp_error( $parent ) ) return new WP_Error( 'mad4b_google_drive_recreate_parent_unreadable', 'Original parent folder is not currently readable; absence cannot be proven.', array( 'provider_error_code' => $parent->get_error_code() ) );
		if ( 'application/vnd.google-apps.folder' !== ( isset( $parent['mimeType'] ) ? (string) $parent['mimeType'] : '' ) ) return new WP_Error( 'mad4b_google_drive_recreate_parent_not_folder', 'Stored parent lineage no longer resolves to a folder.' );
		if ( ! hash_equals( (string) $source['external_root_id'], $parent_id ) ) {
			$membership = self::assert_file_within_source( $parent_id, $source );
			if ( is_wp_error( $membership ) ) return new WP_Error( 'mad4b_google_drive_recreate_parent_outside_source', 'Original parent folder is no longer inside the governed source.', array( 'membership_error' => $membership->get_error_code() ) );
		}

		$absence = self::provider_absence_from_metadata_result( self::get_file_metadata( $file_id ) );
		if ( is_wp_error( $absence ) ) return $absence;

		$siblings = self::list_children( $parent_id, false, true );
		if ( is_wp_error( $siblings ) ) return $siblings;
		if ( empty( $siblings['complete'] ) ) return new WP_Error( 'mad4b_google_drive_recreate_parent_listing_incomplete', 'Parent-folder listing is incomplete; duplicate-safe recreation remains fail-closed.' );
		$title = isset( $asset['title'] ) ? trim( (string) $asset['title'] ) : '';
		foreach ( isset( $siblings['items'] ) && is_array( $siblings['items'] ) ? $siblings['items'] : array() as $sibling ) {
			$sibling_id = isset( $sibling['id'] ) ? (string) $sibling['id'] : '';
			$sibling_name = isset( $sibling['name'] ) ? trim( (string) $sibling['name'] ) : '';
			if ( '' !== $sibling_id && hash_equals( $file_id, $sibling_id ) ) return new WP_Error( 'mad4b_google_drive_recreate_original_restored', 'Original Google Drive asset exists again. Rescan Context before attempting recreation.' );
			if ( '' !== $title && '' !== $sibling_name && 0 === strcasecmp( $title, $sibling_name ) ) return new WP_Error( 'mad4b_google_drive_recreate_duplicate_title_detected', 'A file with the original asset title already exists in the exact parent folder; recreation requires operator review.' );
		}
		return true;
	}

    /** Exact read-only evidence from an enrolled governed Drive asset. */
    public static function exact_review_text_evidence(array $asset, array $source) {
        if(!class_exists('MAD4B_SCP_Context_Authority',false)
          ||!class_exists('MAD4B_SCP_Site_Profile',false))
            return new WP_Error('mad4b_drive_review_registry_unavailable','Original governed authority is unavailable.');
        $id=(string)($asset['asset_id']??'');
        $source_id=(string)($source['source_id']??'');
        $file_id=(string)($asset['file_id']??'');
        $hash=(string)($asset['content_hash']??'');
        $site=MAD4B_SCP_Site_Profile::status();
        $site_uuid=is_array($site)&&($site['authority_ready']??null)===true&&($site['origin_match']??null)===true&&is_string($site['site_uuid']??null)?$site['site_uuid']:'';
        $registered=MAD4B_SCP_Context_Authority::asset($id);
        $enrolled=MAD4B_SCP_Context_Authority::source($source_id);
        if(!preg_match('/^[a-f0-9]{64}$/D',$id)
            ||!preg_match('/^[a-f0-9]{64}$/D',$source_id)
            ||!preg_match('/^[a-f0-9]{64}$/D',$hash)
            ||!is_array($registered) ||!$registered
            ||!is_array($enrolled) ||!$enrolled
            ||$asset!==$registered||$source!==$enrolled
            ||$file_id===''||$site_uuid===''||$site_uuid!==(string)($registered['site_uuid']??'')
            ||$site_uuid!==(string)($enrolled['site_uuid']??'')
            ||(string)($asset['source_id']??'')!==$source_id
            ||(string)($registered['source_id']??'')!==$source_id
            ||(string)($registered['file_id']??'')!==$file_id
            ||!hash_equals((string)($registered['content_hash']??''),$hash)
            ||(string)($registered['brand_id']??'')!==(string)($enrolled['brand_id']??'')
            ||(string)($source['external_root_id']??'')!==(string)($enrolled['external_root_id']??'')
            ||(string)($enrolled['provider']??'')!=='google_drive'
            ||(string)($enrolled['mode']??'')!=='governed'
            ||(string)($registered['source_mode']??'')!=='governed'
            ||empty($registered['content_complete'])
            ||!in_array((string)($registered['normalization_status']??''),['ready','reused'],true))
            return new WP_Error('mad4b_drive_review_original_binding_invalid',
                'Exact site, source, brand, file and indexed content hash are required.');
        $connection=self::connection_status();
        if(empty($connection['connected'])||empty($connection['read_available'])
            ||!empty($connection['revocation_pending'])||!empty($connection['reconnect_required']))
            return new WP_Error('mad4b_drive_review_read_grant_unavailable',
                'An active, non-revoked read grant is required for current evidence.');
        // Re-use the original ancestry guard; a file moved outside its
        // selected governed source cannot be approved from a stale index.
        $inside=self::assert_file_within_source($file_id,$enrolled);
        if(is_wp_error($inside))return $inside;
        $metadata=self::get_file_metadata($file_id);
        if(is_wp_error($metadata))return $metadata;
        if((string)($metadata['id']??'')!==$file_id
            ||(string)($metadata['name']??'')!==(string)($registered['title']??'')
            ||(string)($metadata['mimeType']??'')==='application/vnd.google-apps.shortcut')
            return new WP_Error('mad4b_drive_review_remote_metadata_changed',
                'Original file identity or name changed; rescan before review.');
        $normal=self::fetch_text_content_record($metadata);
        if(is_wp_error($normal))return $normal;
        $content=(string)($normal['content']??'');
        if(empty($normal['complete'])
            ||!in_array((string)($normal['status']??'ready'),['ready','reused'],true)
            ||trim($content)===''||strlen($content)>262144)
            return new WP_Error('mad4b_drive_review_normalization_incomplete',
                'Only bounded, fully normalized text can be reviewed.');
        if(!hash_equals($hash,hash('sha256',$content)))
            return new WP_Error('mad4b_drive_review_source_hash_drift',
                'Remote source text differs from the indexed SHA-256. Rescan before review.');
        $current=MAD4B_SCP_Context_Authority::asset($id);
        $current_source=MAD4B_SCP_Context_Authority::source($source_id);
        if(!is_array($current)||!is_array($current_source)
            ||$current!==$registered||$current_source!==$enrolled
            ||!hash_equals($hash,(string)($current['content_hash']??''))
            ||(string)($current_source['last_scan_generation']??'')!==(string)($enrolled['last_scan_generation']??''))
            return new WP_Error('mad4b_drive_review_registry_changed',
                'Registry or source generation changed during remote read.');
        return ['contract'=>'mad4b.google-drive-exact-review-evidence.v1',
            'asset_id'=>$id,'source_id'=>$source_id,'mime_type'=>(string)$metadata['mimeType'],
            'normalized_text'=>$content,'content_hash'=>$hash,
            'source_generation'=>(string)($enrolled['last_scan_generation']??''),
            'read_only'=>true,'mutation_performed'=>false,'publication_authorized'=>false];
    }

	private static function get_file_metadata( $file_id ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		$url = self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '?' . http_build_query(
			array( 'fields' => 'id,name,mimeType,parents,modifiedTime,size,md5Checksum,driveId,webViewLink,appProperties,shortcutDetails(targetId,targetMimeType),capabilities(canDownload)', 'supportsAllDrives' => 'true' ),
			'', '&', PHP_QUERY_RFC3986
		);
		return self::api_get( $url );
	}

	private static function assert_file_within_source( $file_id, array $source ) {
		$root_id = isset( $source['external_root_id'] ) ? (string) $source['external_root_id'] : '';
		if ( '' === $root_id || 'root' === $root_id ) return new WP_Error( 'mad4b_google_drive_write_folder_invalid', 'A specific selected Drive folder is required for writes.' );
		$current = self::get_file_metadata( $file_id );
		if ( is_wp_error( $current ) ) return $current;
		$visited = array();
		for ( $depth = 0; $depth < self::MAX_PARENT_DEPTH; $depth++ ) {
			$parents = isset( $current['parents'] ) && is_array( $current['parents'] ) ? $current['parents'] : array();
			foreach ( $parents as $parent_id ) if ( hash_equals( $root_id, (string) $parent_id ) ) return true;
			if ( empty( $parents ) ) break;
			if ( 0 === $depth && empty( $source['recursive'] ) ) {
				return new WP_Error(
					'mad4b_google_drive_asset_outside_selected_source',
					'Drive asset is not an immediate child of this non-recursive Context source.',
					array( 'reason' => 'non_recursive_source_boundary', 'root_id' => $root_id )
				);
			}
			$parent_id = (string) reset( $parents );
			if ( isset( $visited[ $parent_id ] ) ) break;
			$visited[ $parent_id ] = true;
			$current = self::get_file_metadata( $parent_id );
			if ( is_wp_error( $current ) ) return $current;
		}
		return new WP_Error( 'mad4b_google_drive_asset_outside_selected_source', 'Drive asset is outside the selected Context source folder.' );
	}

	private static function provider_asset_payload( array $source, array $file, $content, array $preserve = array() ) {
		$name = isset( $file['name'] ) ? (string) $file['name'] : 'Untitled';
		$parents = isset( $file['parents'] ) && is_array( $file['parents'] ) ? $file['parents'] : array();
		$parent_folder_id = $parents ? self::bounded_drive_id( (string) reset( $parents ) ) : '';
		$path = ( isset( $source['label'] ) ? (string) $source['label'] : 'Drive' ) . '/' . $name;
		$preserved_parent = isset( $preserve['parent_folder_id'] ) ? self::bounded_drive_id( (string) $preserve['parent_folder_id'] ) : '';
		if ( '' !== $parent_folder_id && '' !== $preserved_parent && hash_equals( $parent_folder_id, $preserved_parent ) && ! empty( $preserve['path'] ) ) $path = (string) $preserve['path'];
		return array(
			'file_id' => isset( $file['id'] ) ? (string) $file['id'] : '',
			'parent_folder_id' => $parent_folder_id,
			'title' => $name,
			'path' => $path,
			'mimeType' => isset( $file['mimeType'] ) ? (string) $file['mimeType'] : 'text/plain',
			'modifiedTime' => isset( $file['modifiedTime'] ) ? (string) $file['modifiedTime'] : gmdate( 'c' ),
			'webViewLink' => isset( $file['webViewLink'] ) ? esc_url_raw( (string) $file['webViewLink'] ) : '',
			'normalized_text' => (string) $content,
			'content_complete' => true,
			'content_bytes' => strlen( (string) $content ),
			'normalization_status' => 'ready',
			'normalization_reason' => '',
			'content_hash' => hash( 'sha256', (string) $content ),
		);
	}

	private static function authorized_json_request( $method, $url, $body, $content_type, $error_code ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) return $token;
		$timeout = self::provider_timeout( 25 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$args = array(
			'method' => strtoupper( (string) $method ),
			'timeout' => $timeout,
			'redirection' => 0,
			'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
		);
		if ( '' !== (string) $content_type ) $args['headers']['Content-Type'] = (string) $content_type;
		if ( null !== $body ) $args['body'] = $body;
		$response = wp_remote_request( esc_url_raw( $url ), $args );
		return self::decode_json_response( $response, $error_code );
	}

	private static function list_children( $parent_id, $folders_only, $detailed = false ) {
		$parent_id = self::bounded_drive_id( $parent_id );
		if ( '' === $parent_id ) return new WP_Error( 'mad4b_google_drive_parent_id_invalid', 'Google Drive parent folder ID is invalid.' );
		$q = "'" . str_replace( "'", "\\'", $parent_id ) . "' in parents and trashed = false";
		if ( $folders_only ) $q .= " and mimeType = 'application/vnd.google-apps.folder'";
		$items = array();
		$page_token = '';
		$pages = 0;
		$limit_hit = false;
		$reasons = array();

		do {
			$params = array(
				'q' => $q,
				'pageSize' => 100,
				'fields' => 'nextPageToken,files(id,name,mimeType,modifiedTime,size,md5Checksum,parents,driveId,webViewLink,description,appProperties,shortcutDetails(targetId,targetMimeType),capabilities(canDownload))',
				'spaces' => 'drive',
				'supportsAllDrives' => 'true',
				'includeItemsFromAllDrives' => 'true',
			);
			if ( '' !== $page_token ) $params['pageToken'] = $page_token;
			$url = self::DRIVE_API . '/files?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
			$data = self::api_get( $url );
			if ( is_wp_error( $data ) ) return $data;

			$next_page_token = isset( $data['nextPageToken'] ) ? sanitize_text_field( (string) $data['nextPageToken'] ) : '';
			foreach ( isset( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : array() as $file ) {
				if ( is_array( $file ) ) $items[] = $file;
				if ( count( $items ) >= self::MAX_SCAN_FILES ) {
					$limit_hit = true;
					$reasons[] = 'child_item_limit';
					break;
				}
			}
			++$pages;
			$page_token = $next_page_token;
			if ( $limit_hit ) break;
		} while ( '' !== $page_token && $pages < 10 );

		if ( '' !== $page_token ) $reasons[] = $pages >= 10 ? 'child_page_limit' : 'child_listing_continuation';
		$complete = ! $limit_hit && '' === $page_token;
		$result = array(
			'items' => $items,
			'complete' => $complete,
			'next_page_token' => $page_token,
			'page_count' => $pages,
			'truncation_reasons' => array_values( array_unique( $reasons ) ),
		);
		return $detailed ? $result : $items;
	}

	private static function normalization_record( $content, $complete = true, $status = 'ready', $reason = '', $bytes = null ) {
		$content = wp_check_invalid_utf8( (string) $content, true );
		$observed = null === $bytes ? strlen( $content ) : (int) $bytes;
		if ( strlen( $content ) > self::MAX_TEXT_BYTES ) {
			return array(
				'content' => substr( $content, 0, self::MAX_TEXT_BYTES ),
				'complete' => false,
				'bytes' => $observed,
				'normalization_status' => 'incomplete',
				'normalization_reason' => 'max_text_bytes_exceeded',
			);
		}
		return array(
			'content' => $content,
			'complete' => (bool) $complete,
			'bytes' => $observed,
			'normalization_status' => sanitize_key( (string) $status ),
			'normalization_reason' => sanitize_key( (string) $reason ),
		);
	}

	private static function fetch_bounded_bytes( $url, $max_bytes, $error_code ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) return $token;
		$timeout = self::provider_timeout( 30 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => $timeout,
				'redirection' => 2,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				'limit_response_size' => (int) $max_bytes + 1,
			)
		);
		if ( is_wp_error( $response ) ) return $response;
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) return new WP_Error( $error_code, 'Google Drive content download returned a non-success status.', array( 'status' => $status ) );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > (int) $max_bytes ) return new WP_Error( 'mad4b_google_drive_binary_too_large', 'Drive binary exceeds the certified normalization limit.', array( 'max_bytes' => (int) $max_bytes, 'bytes_observed' => strlen( $body ) ) );
		return $body;
	}

	private static function download_blob_bytes( $file_id ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		return self::fetch_bounded_bytes( self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '?alt=media&supportsAllDrives=true', self::MAX_BINARY_BYTES, 'mad4b_google_drive_binary_fetch_failed' );
	}

	private static function export_workspace_bytes( $file_id, $mime_type ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		$url = self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '/export?mimeType=' . rawurlencode( (string) $mime_type );
		return self::fetch_bounded_bytes( $url, self::MAX_BINARY_BYTES, 'mad4b_google_drive_export_failed' );
	}

	private static function download_workspace_lro_bytes( $file_id, $mime_type = '' ) {
		$file_id = self::bounded_drive_id( $file_id );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		$token = self::access_token();
		if ( is_wp_error( $token ) ) return $token;
		$timeout = self::provider_timeout( 20 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$url = self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '/download';
		if ( '' !== (string) $mime_type ) $url .= '?mimeType=' . rawurlencode( (string) $mime_type );
		$response = wp_remote_request(
			$url,
			array(
				'method' => 'POST',
				'timeout' => $timeout,
				'redirection' => 0,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json', 'Content-Length' => '0' ),
				'body' => '',
			)
		);
		if ( is_wp_error( $response ) ) return $response;
		$status = (int) wp_remote_retrieve_response_code( $response );
		$operation = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $operation ) ) return new WP_Error( 'mad4b_google_drive_download_lro_failed', 'Drive long-running download could not be started.', array( 'status' => $status ) );
		for ( $attempt = 0; $attempt < 4 && empty( $operation['done'] ); ++$attempt ) {
			$name = isset( $operation['name'] ) ? trim( (string) $operation['name'] ) : '';
			if ( '' === $name || strlen( $name ) > 512 || ! preg_match( '/^[A-Za-z0-9_\.\-\/]+$/', $name ) ) break;
			$poll_timeout = self::provider_timeout( 15 );
			if ( is_wp_error( $poll_timeout ) ) return $poll_timeout;
			if ( function_exists( 'usleep' ) ) usleep( 200000 * ( $attempt + 1 ) );
			$poll_timeout = self::provider_timeout( $poll_timeout );
			if ( is_wp_error( $poll_timeout ) ) return $poll_timeout;
			$poll = wp_remote_get(
				'https://www.googleapis.com/drive/v3/operations/' . implode( '/', array_map( 'rawurlencode', explode( '/', $name ) ) ),
				array( 'timeout' => $poll_timeout, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ) )
			);
			if ( is_wp_error( $poll ) ) return $poll;
			$poll_status = (int) wp_remote_retrieve_response_code( $poll );
			$operation = json_decode( (string) wp_remote_retrieve_body( $poll ), true );
			if ( $poll_status < 200 || $poll_status >= 300 || ! is_array( $operation ) ) return new WP_Error( 'mad4b_google_drive_download_lro_poll_failed', 'Drive long-running download polling failed.', array( 'status' => $poll_status ) );
		}
		if ( empty( $operation['done'] ) ) return new WP_Error( 'mad4b_google_drive_download_lro_pending', 'Drive long-running download is still processing; retry the source scan after the operation is ready.' );
		if ( ! empty( $operation['error'] ) ) return new WP_Error( 'mad4b_google_drive_download_lro_provider_error', 'Drive long-running download completed with a provider error.' );
		$download_uri = isset( $operation['response']['downloadUri'] ) ? esc_url_raw( (string) $operation['response']['downloadUri'] ) : '';
		if ( '' === $download_uri || 0 !== strpos( $download_uri, 'https://' ) ) return new WP_Error( 'mad4b_google_drive_download_uri_missing', 'Drive long-running download did not return a valid HTTPS download URI.' );
		return self::fetch_bounded_bytes( $download_uri, self::MAX_BINARY_BYTES, 'mad4b_google_drive_download_uri_fetch_failed' );
	}

	private static function zip_entries( $binary ) {
		if ( ! class_exists( 'ZipArchive' ) ) return new WP_Error( 'mad4b_context_ziparchive_unavailable', 'ZipArchive is required to normalize this document type.' );
		$tmp = tempnam( sys_get_temp_dir(), 'mad4b-context-' );
		if ( false === $tmp ) return new WP_Error( 'mad4b_context_tempfile_unavailable', 'Unable to allocate a bounded normalization tempfile.' );
		$written = @file_put_contents( $tmp, (string) $binary );
		if ( false === $written || $written !== strlen( (string) $binary ) ) { @unlink( $tmp ); return new WP_Error( 'mad4b_context_tempfile_write_failed', 'Unable to write document normalization tempfile.' ); }
		$zip = new ZipArchive();
		$opened = $zip->open( $tmp );
		if ( true !== $opened ) { @unlink( $tmp ); return new WP_Error( 'mad4b_context_archive_invalid', 'Document archive could not be opened.' ); }
		$entries = array();
		$total = 0;
		for ( $i = 0; $i < $zip->numFiles; ++$i ) {
			$stat = $zip->statIndex( $i );
			if ( ! is_array( $stat ) || empty( $stat['name'] ) ) continue;
			$name = (string) $stat['name'];
			if ( substr( $name, -1 ) === '/' ) continue;
			$size = isset( $stat['size'] ) ? (int) $stat['size'] : 0;
			$total += max( 0, $size );
			if ( $total > self::MAX_BINARY_BYTES * 4 ) { $zip->close(); @unlink( $tmp ); return new WP_Error( 'mad4b_context_archive_expanded_too_large', 'Expanded document archive exceeds the certified normalization limit.' ); }
			$data = $zip->getFromIndex( $i );
			if ( false !== $data ) $entries[ $name ] = (string) $data;
		}
		$zip->close();
		@unlink( $tmp );
		return $entries;
	}

	private static function xml_visible_text( $xml ) {
		$xml = (string) $xml;
		$xml = preg_replace( '/<\/(?:[A-Za-z0-9_\-]+:)?(?:p|row|tr|text:p|text:h)>/i', "\n", $xml );
		$xml = preg_replace( '/<(?:[A-Za-z0-9_\-]+:)?(?:br|tab)[^>]*\/?\s*>/i', "\t", $xml );
		$text = html_entity_decode( strip_tags( $xml ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		$text = preg_replace( "/\r\n?|\n{3,}/u", "\n", $text );
		return trim( (string) $text );
	}

	private static function html_visible_text( $html ) {
		$html = preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#</(?:p|div|li|tr|h[1-6]|section|article)>#i', "\n", $html );
		$html = preg_replace( '#<(?:br|hr)[^>]*>#i', "\n", $html );
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		$text = preg_replace( "/\r\n?|\n{3,}/u", "\n", $text );
		return trim( (string) $text );
	}

	private static function normalize_docx( $binary ) {
		$entries = self::zip_entries( $binary );
		if ( is_wp_error( $entries ) ) return $entries;
		$parts = array();
		foreach ( $entries as $name => $xml ) {
			if ( preg_match( '#^word/(document|header[0-9]*|footer[0-9]*|footnotes|endnotes|comments)\.xml$#i', $name ) ) {
				$text = self::xml_visible_text( $xml );
				if ( '' !== $text ) $parts[] = $text;
			}
		}
		return self::normalization_record( implode( "\n\n", $parts ), true, 'ready', 'docx_local' );
	}

    /** Read-only workbook analysis. Coordinates, sheet titles and cached formula values remain visible. */
    private static function workbook_xml( $xml ) {
        if ( ! is_string( $xml ) || false !== stripos( $xml, '<!DOCTYPE' ) || ! class_exists( 'DOMDocument' ) )
            return new WP_Error( 'mad4b_context_spreadsheet_xml_invalid', 'Spreadsheet XML is invalid or unsupported.' );
        $dom = new DOMDocument();
        if ( ! @$dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) )
            return new WP_Error( 'mad4b_context_spreadsheet_xml_invalid', 'Spreadsheet XML could not be parsed.' );
        return $dom;
    }
    private static function normalize_xlsx( $binary ) {
        $entries = self::zip_entries( $binary );
        if ( is_wp_error( $entries ) ) return $entries;
        if ( empty( $entries['xl/workbook.xml'] ) || empty( $entries['xl/_rels/workbook.xml.rels'] ) )
            return new WP_Error( 'mad4b_context_spreadsheet_structure_missing', 'Excel workbook and relationships are required.' );
        $workbook = self::workbook_xml( $entries['xl/workbook.xml'] );
        $rels = self::workbook_xml( $entries['xl/_rels/workbook.xml.rels'] );
        if ( is_wp_error( $workbook ) ) return $workbook;
        if ( is_wp_error( $rels ) ) return $rels;
        $rx = new DOMXPath( $rels );
        $targets = array();
        foreach ( $rx->query( '//*[local-name()="Relationship"]' ) as $rel ) {
            $id = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            if ( '' === $id || '' === $target || false !== strpos( $target, '..' ) ) continue;
            $target = ltrim( $target, '/' );
            $targets[ $id ] = 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
        }
        $shared = array();
        if ( isset( $entries['xl/sharedStrings.xml'] ) ) {
            $strings = self::workbook_xml( $entries['xl/sharedStrings.xml'] );
            if ( is_wp_error( $strings ) ) return $strings;
            $sx = new DOMXPath( $strings );
            foreach ( $sx->query( '//*[local-name()="si"]' ) as $si ) {
                $text = '';
                foreach ( $sx->query( './/*[local-name()="t"]', $si ) as $node ) $text .= $node->textContent;
                $shared[] = $text;
                if ( count( $shared ) > 20000 )
                    return new WP_Error( 'mad4b_context_spreadsheet_capacity', 'Excel shared strings exceed the inventory limit.' );
            }
        }
        $wx = new DOMXPath( $workbook );
        $out = array();
        $sheet_count = 0;
        $cell_count = 0;
        foreach ( $wx->query( '//*[local-name()="sheets"]/*[local-name()="sheet"]' ) as $sheet ) {
            ++$sheet_count;
            if ( $sheet_count > 24 )
                return new WP_Error( 'mad4b_context_spreadsheet_capacity', 'Excel workbook exceeds 24 sheets.' );
            $name = $sheet->getAttribute( 'name' );
            $rel_id = $sheet->getAttributeNS( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id' );
            $path = $targets[ $rel_id ] ?? '';
            if ( ! preg_match( '#^xl/worksheets/[a-zA-Z0-9_-]+\.xml$#', $path ) || ! isset( $entries[ $path ] ) )
                return new WP_Error( 'mad4b_context_spreadsheet_sheet_missing', 'Excel worksheet relationship is missing.' );
            $dom = self::workbook_xml( $entries[ $path ] );
            if ( is_wp_error( $dom ) ) return $dom;
            $xp = new DOMXPath( $dom );
            $lines = array();
            $last_row = 0;
            foreach ( $xp->query( '//*[local-name()="sheetData"]/*[local-name()="row"]' ) as $row ) {
                $row_number = (int) $row->getAttribute( 'r' );
                if ( $row_number < 1 || $row_number > 2000 || $row_number <= $last_row )
                    return new WP_Error( 'mad4b_context_spreadsheet_row_invalid', 'Spreadsheet row number is missing, duplicated or over the limit.' );
                $last_row = $row_number;
                $values = array();
                foreach ( $xp->query( './*[local-name()="c"]', $row ) as $cell ) {
                    ++$cell_count;
                    if ( $cell_count > 20000 )
                        return new WP_Error( 'mad4b_context_spreadsheet_capacity', 'Excel workbook exceeds 20,000 cells.' );
                    $coord = strtoupper( $cell->getAttribute( 'r' ) );
                    if ( ! preg_match( '/^([A-Z]{1,3})([0-9]{1,7})$/', $coord, $parts ) || (int)$parts[2] !== $row_number )
                        return new WP_Error( 'mad4b_context_spreadsheet_cell_invalid', 'Spreadsheet cell reference is invalid.' );
                    $column = 0;
                    foreach ( str_split( $parts[1] ) as $letter ) $column = $column * 26 + ord( $letter ) - 64;
                    if ( $column < 1 || $column > 64 )
                        return new WP_Error( 'mad4b_context_spreadsheet_capacity', 'Excel workbook exceeds 64 columns.' );
                    $type = $cell->getAttribute( 't' );
                    $val_node = $xp->query( './*[local-name()="v"]', $cell )->item(0);
                    $formula = $xp->query( './*[local-name()="f"]', $cell )->item(0);
                    if ( $formula && ! $val_node )
                        return new WP_Error( 'mad4b_context_spreadsheet_formula_uncached', 'Formula has no cached value; no formula execution is permitted.' );
                    if ( 'e' === $type )
                        return new WP_Error( 'mad4b_context_spreadsheet_formula_error', 'Excel cached formula contains an error.' );
                    if ( 'inlineStr' === $type ) {
                        $value = '';
                        foreach ( $xp->query( './*[local-name()="is"]//*[local-name()="t"]', $cell ) as $node ) $value .= $node->textContent;
                    } else {
                        $value = $val_node ? $val_node->textContent : '';
                        if ( 's' === $type ) {
                            if ( ! ctype_digit( (string) $value ) || ! array_key_exists( (int)$value, $shared ) )
                                return new WP_Error( 'mad4b_context_spreadsheet_shared_string_invalid', 'Excel shared string index is invalid.' );
                            $value = $shared[ (int)$value ];
                        } elseif ( 'b' === $type ) $value = '1' === $value ? 'TRUE' : 'FALSE';
                    }
                    $value = trim( preg_replace( '/[\r\n\t]+/u', ' ', (string) $value ) );
                    $values[ $column ] = $value;
                }
                if ( $values ) {
                    $maxcol = max( array_keys($values) );
                    $ordered = array();
                    for ( $c=1; $c<=$maxcol; ++$c ) $ordered[] = $values[$c] ?? '';
                    $lines[] = $row_number . "\t" . implode( "\t", $ordered );
                }
            }
            $out[] = '[Sheet: ' . str_replace( array("\r", "\n", "\t"), ' ', $name ) . '; rows=' . count($lines) . ']' . "\n"
                . 'Row' . "\t" . 'A..' . "\n" . implode("\n", $lines);
        }
        if ( ! $sheet_count || ! $cell_count )
            return new WP_Error( 'mad4b_context_spreadsheet_empty', 'Excel workbook has no readable cell data.' );
        return self::normalization_record( implode( "\n\n", $out ), true, 'ready', 'xlsx_structured_local' );
    }
    /** Local workbook parser shared with Media; no remote provider request or macro execution. */
    public static function normalize_local_spreadsheet_bytes( $mime, $binary ) {
        if ( ! in_array( (string)$mime, array(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel.sheet.macroEnabled.12'
        ), true ) ) return new WP_Error( 'mad4b_context_spreadsheet_mime_invalid', 'Only OOXML Excel workbooks are supported.' );
        if ( ! is_string($binary) || strlen($binary) > 10485760 )
            return new WP_Error( 'mad4b_context_spreadsheet_size_invalid', 'Excel workbook exceeds 10 MiB.' );
        return self::normalize_xlsx( $binary );
    }

	private static function normalize_pptx( $binary ) {
		$entries = self::zip_entries( $binary );
		if ( is_wp_error( $entries ) ) return $entries;
		$slides = array();
		$notes = array();
		foreach ( $entries as $name => $xml ) {
			if ( preg_match( '#^ppt/slides/slide([0-9]+)\.xml$#i', $name, $m ) ) $slides[ (int) $m[1] ] = self::xml_visible_text( $xml );
			elseif ( preg_match( '#^ppt/notesSlides/notesSlide([0-9]+)\.xml$#i', $name, $m ) ) $notes[ (int) $m[1] ] = self::xml_visible_text( $xml );
		}
		ksort( $slides, SORT_NUMERIC );
		$out = array();
		foreach ( $slides as $number => $text ) {
			$chunk = '[Slide ' . $number . "]\n" . $text;
			if ( isset( $notes[ $number ] ) && '' !== $notes[ $number ] ) $chunk .= "\n[Notes]\n" . $notes[ $number ];
			$out[] = $chunk;
		}
		return self::normalization_record( implode( "\n\n", $out ), true, 'ready', 'pptx_local' );
	}

	private static function normalize_odf( $binary, $kind ) {
		$entries = self::zip_entries( $binary );
		if ( is_wp_error( $entries ) ) return $entries;
		if ( empty( $entries['content.xml'] ) ) return new WP_Error( 'mad4b_context_odf_content_missing', 'OpenDocument archive has no content.xml.' );
		return self::normalization_record( self::xml_visible_text( $entries['content.xml'] ), true, 'ready', sanitize_key( (string) $kind ) . '_local' );
	}

	private static function normalize_epub( $binary ) {
		$entries = self::zip_entries( $binary );
		if ( is_wp_error( $entries ) ) return $entries;
		ksort( $entries, SORT_STRING );
		$parts = array();
		foreach ( $entries as $name => $content ) if ( preg_match( '/\.(xhtml|html|htm)$/i', $name ) ) {
			$text = self::html_visible_text( $content );
			if ( '' !== $text ) $parts[] = $text;
		}
		return self::normalization_record( implode( "\n\n", $parts ), true, 'ready', 'epub_local' );
	}

	private static function normalize_generic_archive( $binary, $reason = 'archive_local' ) {
		$entries = self::zip_entries( $binary );
		if ( is_wp_error( $entries ) ) return $entries;
		ksort( $entries, SORT_STRING );
		$parts = array();
		foreach ( $entries as $name => $content ) {
			if ( ! preg_match( '/\.(txt|md|markdown|csv|tsv|json|xml|xhtml|html|htm|yaml|yml|rtf)$/i', $name ) ) continue;
			if ( preg_match( '/\.(xhtml|html|htm)$/i', $name ) ) $text = self::html_visible_text( $content );
			elseif ( preg_match( '/\.rtf$/i', $name ) ) {
				$record = self::normalize_rtf( $content );
				$text = is_wp_error( $record ) ? '' : ( isset( $record['content'] ) ? (string) $record['content'] : '' );
			} else $text = self::xml_visible_text( $content );
			if ( '' !== trim( $text ) ) $parts[] = '[' . $name . "]\n" . trim( $text );
		}
		if ( empty( $parts ) ) return self::normalization_record( '', false, 'extractor_required', 'archive_no_text_entries', strlen( (string) $binary ) );
		return self::normalization_record( implode( "\n\n", $parts ), true, 'ready', $reason );
	}

	private static function normalize_rtf( $rtf ) {
		$text = (string) $rtf;
		$text = preg_replace_callback( "/\\\\'([0-9a-fA-F]{2})/", static function ( $m ) { return chr( hexdec( $m[1] ) ); }, $text );
		$text = preg_replace_callback( '/\\\\u(-?[0-9]+)\??/', static function ( $m ) {
			$n = (int) $m[1]; if ( $n < 0 ) $n += 65536;
			if ( function_exists( 'mb_convert_encoding' ) ) return mb_convert_encoding( '&#' . $n . ';', 'UTF-8', 'HTML-ENTITIES' );
			return $n < 128 ? chr( $n ) : ' ';
		}, $text );
		$text = preg_replace( '/\\\\(par|line|tab)\b ?/i', "\n", $text );
		$text = preg_replace( '/\\\\[a-zA-Z]+-?[0-9]* ?/', '', $text );
		$text = str_replace( array( '\\{', '\\}', '\\\\' ), array( '{', '}', '\\' ), $text );
		$text = str_replace( array( '{', '}' ), '', $text );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		$text = preg_replace( "/\n{3,}/u", "\n\n", $text );
		return self::normalization_record( trim( $text ), true, 'ready', 'rtf_local' );
	}

	private static function pdf_decode_literal( $value ) {
		$value = preg_replace_callback( '/\\\\([0-7]{1,3})/', static function ( $m ) { return chr( octdec( $m[1] ) ); }, (string) $value );
		return strtr( $value, array( '\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\b' => "\b", '\\f' => "\f", '\\(' => '(', '\\)' => ')', '\\\\' => '\\' ) );
	}

	private static function pdf_stream_text( $stream ) {
		$out = array();
		if ( preg_match_all( '/BT(.*?)ET/s', (string) $stream, $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				if ( preg_match_all( '/\((?:\\\\.|[^\\)])*\)/s', $block, $strings ) ) {
					foreach ( $strings[0] as $literal ) {
						$value = self::pdf_decode_literal( substr( $literal, 1, -1 ) );
						if ( '' !== trim( $value ) ) $out[] = $value;
					}
				}
				if ( preg_match_all( '/<([0-9A-Fa-f]{4,})>\s*(?:Tj|TJ|\'|\")/', $block, $hexes ) ) {
					foreach ( $hexes[1] as $hex ) {
						if ( strlen( $hex ) % 2 ) $hex .= '0';
						$bytes = @hex2bin( $hex );
						if ( false === $bytes ) continue;
						if ( 0 === strncmp( $bytes, "\xFE\xFF", 2 ) && function_exists( 'mb_convert_encoding' ) ) $bytes = mb_convert_encoding( substr( $bytes, 2 ), 'UTF-8', 'UTF-16BE' );
						if ( '' !== trim( $bytes ) ) $out[] = $bytes;
					}
				}
			}
		}
		return trim( implode( ' ', $out ) );
	}

	/** Pure local PDF normalization facade shared with WordPress Media; no Google API calls. */
	public static function normalize_local_pdf_bytes( $binary ) {
		if ( ! is_string( $binary ) || strlen( $binary ) > 10485760 )
			return new WP_Error( 'mad4b_context_local_pdf_limit', 'Local PDF exceeds the certified 10 MiB limit.' );
		return self::normalize_pdf( $binary );
	}

	private static function normalize_pdf( $binary ) {
		$binary = (string) $binary;
		if ( 0 !== strpos( $binary, '%PDF-' ) ) return new WP_Error( 'mad4b_context_pdf_invalid', 'PDF signature is invalid.' );
		$texts = array();
		$unsupported_filter = false;
		if ( preg_match_all( '/stream\r?\n(.*?)\r?\nendstream/s', $binary, $streams, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $streams[1] as $capture ) {
				$data = (string) $capture[0];
				$offset = (int) $capture[1];
				$prefix = substr( $binary, max( 0, $offset - 512 ), min( 512, $offset ) );
				if ( preg_match( '#/(DCTDecode|JPXDecode|LZWDecode|ASCII85Decode|CCITTFaxDecode)#', $prefix ) ) $unsupported_filter = true;
				if ( false !== strpos( $prefix, '/FlateDecode' ) ) {
					$decoded = @gzuncompress( $data );
					if ( false === $decoded ) $decoded = @gzinflate( $data );
					if ( false === $decoded ) { $unsupported_filter = true; continue; }
					$data = $decoded;
				}
				$text = self::pdf_stream_text( $data );
				if ( '' !== $text ) $texts[] = $text;
			}
		}
		$text = trim( implode( "\n", $texts ) );
		if ( '' === $text ) return self::normalization_record( '', false, 'extractor_required', 'pdf_ocr_required', strlen( $binary ) );
		return self::normalization_record( $text, ! $unsupported_filter, $unsupported_filter ? 'incomplete' : 'ready', $unsupported_filter ? 'pdf_mixed_filters_not_fully_decoded' : 'pdf_local_text', strlen( $binary ) );
	}

	private static function gemini_extractor_key() {
		if ( class_exists( 'MAD4B_SCP_AI_Model_Router' ) )
			return MAD4B_SCP_AI_Model_Router::gemini_api_key();
		return defined( 'MAD4B_CONTEXT_GEMINI_API_KEY' )
			? trim( (string) constant( 'MAD4B_CONTEXT_GEMINI_API_KEY' ) ) : '';
	}

	private static function gemini_extractor_enabled() {
		if ( class_exists( 'MAD4B_SCP_AI_Model_Router' ) )
			return MAD4B_SCP_AI_Model_Router::gemini_extraction_enabled();
		$router_cfg = function_exists( 'get_option' ) ? get_option( 'mad4b_scp_ai_model_router_v1', array() ) : array();
		if ( is_array( $router_cfg ) && ( ! empty( $router_cfg['enabled'] ) || ! empty( $router_cfg['gemini_enabled'] ) ) ) {
			return true;
		}
		return defined( 'MAD4B_CONTEXT_GEMINI_ENABLED' )
			&& true === (bool) constant( 'MAD4B_CONTEXT_GEMINI_ENABLED' );
	}

	private static function gemini_extractor_configured() {
		return self::gemini_extractor_enabled() && '' !== self::gemini_extractor_key();
	}

	private static function gemini_model() {
		$model = defined( 'MAD4B_CONTEXT_GEMINI_MODEL' ) ? trim( (string) constant( 'MAD4B_CONTEXT_GEMINI_MODEL' ) ) : '';
		if ( '' === $model && class_exists( 'MAD4B_SCP_AI_Model_Router' ) ) {
			$cfg = MAD4B_SCP_AI_Model_Router::settings();
			if ( ( $cfg['mode'] ?? '' ) === 'google_dedicated' )
				$model = trim( (string) ( $cfg['model'] ?? '' ) );
		}
		return preg_match( '/^[A-Za-z0-9._\-]+$/D', $model ) && '' !== $model
			? $model : 'gemini-2.5-flash';
	}

	private static function generic_extractor_configured() {
		return defined( 'MAD4B_CONTEXT_EXTRACTOR_URL' ) && defined( 'MAD4B_CONTEXT_EXTRACTOR_TOKEN' )
			&& '' !== trim( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_URL' ) )
			&& '' !== trim( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_TOKEN' ) );
	}

	private static function external_extractor_configured() {
		return self::gemini_extractor_configured() || self::generic_extractor_configured();
	}

	private static function normalize_binary_content( $mime, $binary, $name = '' ) {
		$mime = strtolower( trim( (string) $mime ) );
		if ( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' === $mime ) return self::normalize_docx( $binary );
		if ( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' === $mime ) return self::normalize_xlsx( $binary );
		if ( 'application/vnd.openxmlformats-officedocument.presentationml.presentation' === $mime ) return self::normalize_pptx( $binary );
		if ( 'application/vnd.oasis.opendocument.text' === $mime ) return self::normalize_odf( $binary, 'odt' );
		if ( 'application/vnd.oasis.opendocument.spreadsheet' === $mime ) return self::normalize_odf( $binary, 'ods' );
		if ( 'application/vnd.oasis.opendocument.presentation' === $mime ) return self::normalize_odf( $binary, 'odp' );
		if ( 'application/epub+zip' === $mime ) return self::normalize_epub( $binary );
		if ( in_array( $mime, array( 'application/zip', 'application/x-zip-compressed' ), true ) ) return self::normalize_generic_archive( $binary );
		if ( in_array( $mime, array( 'application/rtf', 'text/rtf' ), true ) ) return self::normalize_rtf( $binary );
		if ( 'application/pdf' === $mime ) return self::normalize_pdf( $binary );
		if ( 'image/svg+xml' === $mime ) return self::normalization_record( '', false, 'extractor_required', 'visual_media_extraction_required', strlen( (string) $binary ) );
		if ( 'text/html' === $mime || 'application/xhtml+xml' === $mime ) return self::normalization_record( self::html_visible_text( $binary ), true, 'ready', 'markup_local' );
		return self::normalization_record( '', false, 'extractor_required', 'external_extractor_required', strlen( (string) $binary ) );
	}

	private static function normalize_native_download_bytes( $binary ) {
		$binary = (string) $binary;
		if ( 0 === strpos( $binary, '%PDF-' ) ) return self::normalize_pdf( $binary );
		if ( 0 === strpos( $binary, "PK\x03\x04" ) ) return self::normalize_generic_archive( $binary, 'google_native_archive_download' );
		$sample = substr( $binary, 0, min( strlen( $binary ), 65536 ) );
		$has_nul = false !== strpos( $sample, "\x00" );
		$utf8 = wp_check_invalid_utf8( $sample, true );
		if ( ! $has_nul && '' !== trim( (string) $utf8 ) ) {
			$trimmed = ltrim( $binary );
			if ( preg_match( '/^\s*(?:<\?xml\b[^>]*>\s*)?<svg(?:\s|>)/i', $trimmed ) )
				return self::normalization_record( '', false, 'extractor_required', 'visual_media_extraction_required', strlen( $binary ) );
			if ( 0 === strpos( $trimmed, '<' ) ) return self::normalization_record( self::html_visible_text( $binary ), true, 'ready', 'google_native_markup_download' );
			return self::normalization_record( $binary, true, 'ready', 'google_native_text_download' );
		}
		return self::normalization_record( '', false, 'extractor_required', 'google_native_binary_extractor_required', strlen( $binary ) );
	}

	private static function native_extractor_mime( $mime ) {
		$mime = strtolower( trim( (string) $mime ) );
		$map = array(
			'application/vnd.google-apps.audio' => 'audio/mpeg',
			'application/vnd.google-apps.video' => 'video/mp4',
			'application/vnd.google-apps.photo' => 'image/jpeg',
			'application/vnd.google-apps.pic' => 'image/jpeg',
		);
		return isset( $map[ $mime ] ) ? $map[ $mime ] : $mime;
	}


	private static function fetch_text_content_record( array $file, $shortcut_depth = 0 ) {
		$file_id = self::bounded_drive_id( isset( $file['id'] ) ? $file['id'] : '' );
		if ( '' === $file_id ) return new WP_Error( 'mad4b_google_drive_file_id_invalid', 'Google Drive file ID is invalid.' );
		$mime = isset( $file['mimeType'] ) ? strtolower( (string) $file['mimeType'] ) : '';
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';

        // A missing extractor does not justify a binary download or a complete record.
        $multimodal = 0 === strpos( $mime, 'image/' ) || 0 === strpos( $mime, 'audio/' )
            || 0 === strpos( $mime, 'video/' )
            || in_array( $mime, array( 'application/vnd.google-apps.drawing',
                'application/vnd.google-apps.vid', 'application/vnd.google-apps.photo',
                'application/vnd.google-apps.pic', 'application/vnd.google-apps.audio',
                'application/vnd.google-apps.video' ), true );
        if ( $multimodal && ! self::external_extractor_configured() ) {
            $declared = isset( $file['size'] ) && ( is_string( $file['size'] ) || is_int( $file['size'] ) )
                && preg_match( '/^[0-9]+$/D', (string) $file['size'] ) ? (int) $file['size'] : 0;
            return self::normalization_record( '', false, 'extractor_required',
                'visual_media_extraction_required', $declared );
        }

		if ( 'application/vnd.google-apps.shortcut' === $mime ) {
			if ( $shortcut_depth >= 4 ) return new WP_Error( 'mad4b_google_drive_shortcut_depth_exceeded', 'Drive shortcut chain exceeds the certified normalization depth.' );
			$target_id = isset( $file['shortcutDetails']['targetId'] ) ? self::bounded_drive_id( $file['shortcutDetails']['targetId'] ) : '';
			if ( '' === $target_id ) return self::normalization_record( '', false, 'incomplete', 'shortcut_target_missing' );
			$target = self::get_file_metadata( $target_id );
			if ( is_wp_error( $target ) ) return $target;
			return self::fetch_text_content_record( $target, $shortcut_depth + 1 );
		}

		if ( 'application/vnd.google-apps.document' === $mime ) {
			$bytes = self::export_workspace_bytes( $file_id, 'text/plain' );
			return is_wp_error( $bytes ) ? $bytes : self::normalization_record( $bytes, true, 'ready', 'google_doc_export' );
		}
		if ( 'application/vnd.google-apps.spreadsheet' === $mime ) {
			$bytes = self::export_workspace_bytes( $file_id, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			return is_wp_error( $bytes ) ? $bytes : self::normalize_xlsx( $bytes );
		}
		if ( 'application/vnd.google-apps.presentation' === $mime ) {
			$bytes = self::export_workspace_bytes( $file_id, 'application/vnd.openxmlformats-officedocument.presentationml.presentation' );
			return is_wp_error( $bytes ) ? $bytes : self::normalize_pptx( $bytes );
		}
		if ( 'application/vnd.google-apps.drawing' === $mime ) {
			$bytes = self::export_workspace_bytes( $file_id, 'image/svg+xml' );
			if ( is_wp_error( $bytes ) ) return $bytes;
			$fallback = self::normalization_record( '', false, 'extractor_required', 'visual_media_extraction_required', strlen( (string) $bytes ) );
			return self::external_extractor_record( array_merge( $file, array( 'mimeType' => 'image/svg+xml' ) ), $bytes, $fallback );
		}
		if ( 'application/vnd.google-apps.script' === $mime ) {
			$bytes = self::export_workspace_bytes( $file_id, 'application/vnd.google-apps.script+json' );
			return is_wp_error( $bytes ) ? $bytes : self::normalization_record( $bytes, true, 'ready', 'google_apps_script_export' );
		}

		if ( 'application/vnd.google-apps.form' === $mime ) {
			$bytes = self::download_workspace_lro_bytes( $file_id, 'application/zip' );
			return is_wp_error( $bytes ) ? $bytes : self::normalize_generic_archive( $bytes, 'google_form_download' );
		}
		if ( 'application/vnd.google-apps.site' === $mime ) {
			$bytes = self::download_workspace_lro_bytes( $file_id, 'text/raw' );
			return is_wp_error( $bytes ) ? $bytes : self::normalization_record( $bytes, true, 'ready', 'google_site_download' );
		}
		if ( in_array( $mime, array( 'application/vnd.google-apps.jam', 'application/vnd.google-apps.jamboard' ), true ) ) {
			$bytes = self::download_workspace_lro_bytes( $file_id, 'application/pdf' );
			if ( is_wp_error( $bytes ) ) return $bytes;
			$local = self::normalize_pdf( $bytes );
			if ( ! is_wp_error( $local ) && ! empty( $local['complete'] ) ) return $local;
			$fallback = is_wp_error( $local ) ? self::normalization_record( '', false, 'extractor_required', 'jamboard_pdf_extractor_required', strlen( $bytes ) ) : $local;
			return self::external_extractor_record( array_merge( $file, array( 'mimeType' => 'application/pdf' ) ), $bytes, $fallback );
		}
		if ( 'application/vnd.google-apps.vid' === $mime ) {
			$bytes = self::download_workspace_lro_bytes( $file_id, 'video/mp4' );
			if ( is_wp_error( $bytes ) ) return $bytes;
			return self::external_extractor_record( array_merge( $file, array( 'mimeType' => 'video/mp4' ) ), $bytes, self::normalization_record( '', false, 'extractor_required', 'video_transcription_required', strlen( $bytes ) ) );
		}

		if ( in_array( $mime, array( 'application/vnd.google-apps.folder', 'application/vnd.google-apps.drive-sdk' ), true ) ) {
			return self::normalization_record( '', false, 'metadata_only', 'google_drive_metadata_only_type' );
		}

		$is_google_native = 0 === strpos( $mime, 'application/vnd.google-apps.' ) || 0 === strpos( $mime, 'application/vnd.google-gemini.' );
		if ( $is_google_native ) {
			$bytes = self::download_workspace_lro_bytes( $file_id );
			if ( is_wp_error( $bytes ) ) return $bytes;
			$local = self::normalize_native_download_bytes( $bytes );
			if ( is_wp_error( $local ) ) return $local;
			if ( ! empty( $local['complete'] ) ) return $local;
			$extractor_file = array_merge( $file, array( 'mimeType' => self::native_extractor_mime( $mime ) ) );
			return self::external_extractor_record( $extractor_file, $bytes, $local );
		}

		if ( 0 === strpos( $mime, 'text/' ) || in_array( $mime, array( 'application/json', 'application/xml', 'application/csv', 'application/javascript', 'application/x-javascript' ), true ) ) {
			$url = self::DRIVE_API . '/files/' . rawurlencode( $file_id ) . '?alt=media&supportsAllDrives=true';
			$bytes = self::fetch_bounded_bytes( $url, self::MAX_TEXT_BYTES, 'mad4b_google_drive_content_fetch_failed' );
			if ( is_wp_error( $bytes ) ) return $bytes;
			if ( 'text/html' === $mime ) return self::normalization_record( self::html_visible_text( $bytes ), true, 'ready', 'markup_local' );
			return self::normalization_record( $bytes, true, 'ready', 'text_blob' );
		}

		$binary = self::download_blob_bytes( $file_id );
		if ( is_wp_error( $binary ) ) return $binary;
		$local = self::normalize_binary_content( $mime, $binary, $name );
		if ( is_wp_error( $local ) ) return $local;
		if ( ! empty( $local['complete'] ) ) return $local;
		$normalization_status = isset( $local['normalization_status'] ) ? (string) $local['normalization_status'] : '';
		$multimodal = 'application/pdf' === $mime
			|| 0 === strpos( $mime, 'image/' )
			|| 0 === strpos( $mime, 'audio/' )
			|| 0 === strpos( $mime, 'video/' );
		if ( $multimodal || 'extractor_required' === $normalization_status ) return self::external_extractor_record( $file, $binary, $local );
		return $local;
	}

	private static function fetch_text_content( array $file ) {
		$record = self::fetch_text_content_record( $file );
		if ( is_wp_error( $record ) ) return $record;
		if ( empty( $record['complete'] ) ) {
			if ( 'unsupported' === ( isset( $record['normalization_status'] ) ? (string) $record['normalization_status'] : '' ) ) return '';
			return new WP_Error(
				'mad4b_context_asset_content_incomplete',
				'Google Drive text normalization exceeded the certified bounded read limit; incomplete content cannot become governed runtime context.',
				array(
					'bytes_observed' => isset( $record['bytes'] ) ? (int) $record['bytes'] : 0,
					'max_bytes' => self::MAX_TEXT_BYTES,
					'reason' => isset( $record['normalization_reason'] ) ? (string) $record['normalization_reason'] : 'incomplete',
				)
			);
		}
		return isset( $record['content'] ) ? (string) $record['content'] : '';
	}

	private static function gemini_extractor_record( array $file, $binary, array $fallback ) {
		if ( ! self::gemini_extractor_configured() ) return $fallback;
		$mime = isset( $file['mimeType'] ) ? strtolower( (string) $file['mimeType'] ) : 'application/octet-stream';
		$prompt = 'Extract complete usable context for a governed brand knowledge system. ';
		if ( 'application/pdf' === $mime ) $prompt .= 'OCR all readable pages when needed and preserve page order, headings, tables, labels, and meaningful visual text. ';
		elseif ( 0 === strpos( $mime, 'image/' ) ) $prompt .= 'OCR all visible text and describe meaningful charts, diagrams, logos, labels, and layout relationships factually. ';
		elseif ( 0 === strpos( $mime, 'audio/' ) ) $prompt .= 'Transcribe all speech, speaker changes, and timestamps when available, including meaningful non-speech cues. ';
		elseif ( 0 === strpos( $mime, 'video/' ) ) $prompt .= 'Transcribe speech with timestamps and extract visible text plus concise factual descriptions of meaningful visual events. ';
		else $prompt .= 'Extract all readable text and structured factual information without summarizing away source details. ';
		$prompt .= 'Return only canonical extracted text. Do not invent facts or add recommendations.';
		$body = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => $prompt ),
						array( 'inline_data' => array( 'mime_type' => $mime, 'data' => base64_encode( (string) $binary ) ) ),
					),
				),
			),
			'generationConfig' => array( 'temperature' => 0, 'maxOutputTokens' => 16384 ),
		);
		$timeout = self::provider_timeout( 90 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_post(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( self::gemini_model() ) . ':generateContent',
			array(
				'timeout' => $timeout,
				'redirection' => 0,
				'headers' => array(
					'x-goog-api-key' => self::gemini_extractor_key(),
					'Content-Type' => 'application/json',
					'Accept' => 'application/json',
				),
				'body' => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) return self::normalization_record( '', false, 'error', 'gemini_extractor_transport_failed', strlen( (string) $binary ) );
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $data ) ) return self::normalization_record( '', false, 'error', 'gemini_extractor_response_invalid', strlen( (string) $binary ) );
		$parts = isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] ) ? $data['candidates'][0]['content']['parts'] : array();
		$texts = array();
		foreach ( $parts as $part ) if ( is_array( $part ) && isset( $part['text'] ) && '' !== trim( (string) $part['text'] ) ) $texts[] = (string) $part['text'];
		$text = trim( implode( "\n", $texts ) );
		$finish = isset( $data['candidates'][0]['finishReason'] ) ? sanitize_key( (string) $data['candidates'][0]['finishReason'] ) : '';
		$complete = '' === $finish || 'stop' === $finish;
		if ( '' === $text ) return self::normalization_record( '', false, 'incomplete', 'gemini_extractor_empty', strlen( (string) $binary ) );
		return self::normalization_record( $text, $complete, $complete ? 'ready' : 'incomplete', $complete ? 'gemini_multimodal' : 'gemini_output_incomplete', strlen( (string) $binary ) );
	}


	private static function external_extractor_record( array $file, $binary, array $fallback ) {
		if ( self::gemini_extractor_configured() ) return self::gemini_extractor_record( $file, $binary, $fallback );
		if ( ! self::generic_extractor_configured() ) return $fallback;
		$url = esc_url_raw( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_URL' ) );
		$token = trim( (string) constant( 'MAD4B_CONTEXT_EXTRACTOR_TOKEN' ) );
		if ( '' === $url || '' === $token || 0 !== strpos( $url, 'https://' ) ) return self::normalization_record( '', false, 'error', 'external_extractor_configuration_invalid', strlen( (string) $binary ) );
		$mime = isset( $file['mimeType'] ) ? strtolower( (string) $file['mimeType'] ) : 'application/octet-stream';
		$payload = array(
			'contract' => 'mad4b.context-extraction-request.v1',
			'file_id_sha256' => hash( 'sha256', isset( $file['id'] ) ? (string) $file['id'] : '' ),
			'name' => isset( $file['name'] ) ? sanitize_text_field( (string) $file['name'] ) : '',
			'mime_type' => $mime,
			'content_sha256' => hash( 'sha256', (string) $binary ),
			'content_base64' => base64_encode( (string) $binary ),
			'max_text_bytes' => self::MAX_TEXT_BYTES,
		);
		$timeout = self::provider_timeout( 60 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'redirection' => 0,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type' => 'application/json',
					'Accept' => 'application/json',
				),
				'body' => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) return self::normalization_record( '', false, 'error', 'external_extractor_transport_failed', strlen( (string) $binary ) );
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $data ) || 'mad4b.context-extraction-result.v1' !== ( isset( $data['contract'] ) ? (string) $data['contract'] : '' ) ) return self::normalization_record( '', false, 'error', 'external_extractor_response_invalid', strlen( (string) $binary ) );
		$text = isset( $data['text'] ) ? (string) $data['text'] : '';
		$complete = ! empty( $data['complete'] );
		if ( '' === trim( $text ) ) return self::normalization_record( '', false, 'incomplete', 'external_extractor_empty', strlen( (string) $binary ) );
		return self::normalization_record( $text, $complete, $complete ? 'ready' : 'incomplete', isset( $data['reason'] ) ? sanitize_key( (string) $data['reason'] ) : 'external_extractor', strlen( (string) $binary ) );
	}


    /** Read-only Google Calendar adapter reusing this provider's existing encrypted OAuth grant. */
    public static function calendar_read_request( $resource, $args = array() ) {
        if ( ! in_array( $resource, array( 'calendar_list', 'events' ), true ) )
            return new WP_Error( 'mad4b_calendar_resource_invalid', 'Unsupported Calendar operation.' );
        $status = self::connection_status();
        if ( empty( $status['connected'] ) || ! empty( $status['token_unreadable'] ) || ! empty( $status['revocation_pending'] ) )
            return new WP_Error( 'mad4b_calendar_google_connection_unavailable', 'Reconnect the existing Google authorization in MAD4B Brand Context.' );
        $scopes = self::scope_items( (string) ( $status['scope'] ?? '' ) );
        if ( self::uncovered_scopes( array( self::CALENDAR_READ_SCOPE ), $scopes ) )
            return new WP_Error( 'mad4b_calendar_scope_missing', 'Google Calendar read permission must be authorized for this connection.' );
        if ( 'calendar_list' === $resource ) {
            $url = 'https://www.googleapis.com/calendar/v3/users/me/calendarList?maxResults=250&fields=items(id,summary,accessRole),nextPageToken';
        } else {
            $id = (string) ( $args['calendar_id'] ?? '' );
            if ( '' === $id || strlen( $id ) > 256 || ! preg_match( '/^[a-zA-Z0-9._@#-]+$/D', $id ) )
                return new WP_Error( 'mad4b_calendar_id_invalid', 'Invalid Google Calendar ID.' );
            $min = (string) ( $args['time_min'] ?? '' );$max = (string) ( $args['time_max'] ?? '' );
            if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T/', $min ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T/', $max ) || ! strtotime( $min ) || ! strtotime( $max ) || strtotime( $max ) <= strtotime( $min ) || strtotime( $max ) - strtotime( $min ) > 370 * DAY_IN_SECONDS )
                return new WP_Error( 'mad4b_calendar_window_invalid', 'Calendar window must be date-bounded to 370 days.' );
            $url = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode( $id ) . '/events?' . http_build_query( array(
                'singleEvents' => 'true', 'showDeleted' => 'false', 'maxResults' => 250, 'timeMin' => $min,
                'timeMax' => $max, 'fields' => 'items(id,summary,status,description,start,end,recurringEventId,originalStartTime),nextPageToken',
            ), '', '&', PHP_QUERY_RFC3986 );
        }
        $all = array();$page_url = $url;
        for ( $page = 0; $page < 5; $page++ ) {
            $response = self::api_get( $page_url );
            if ( is_wp_error( $response ) ) return $response;
            if ( ! is_array( $response ) || ! is_array( $response['items'] ?? null ) )
                return new WP_Error( 'mad4b_calendar_response_invalid', 'Invalid Calendar API event/calendar list.' );
            $all = array_merge( $all, array_slice( $response['items'], 0, 250 ) );
            $token = (string)( $response['nextPageToken'] ?? '' );
            if ( '' === $token ) return array( 'items' => $all, 'complete' => true, 'pages' => $page+1 );
            if ( strlen( $token ) > 2048 ) return new WP_Error( 'mad4b_calendar_page_token_invalid', 'Invalid Calendar page token.' );
            $page_url = add_query_arg( 'pageToken', $token, $url );
        }
        return new WP_Error( 'mad4b_calendar_pagination_limit', 'More than five Calendar API pages; bounded fetch aborted without partial import.' );
    }

    /** Read-only Google Sheets metadata helper reusing this provider's existing OAuth grant. */
    public static function sheets_list_tabs( $spreadsheet_id ) {
        $id = trim( (string) $spreadsheet_id );
        if ( '' === $id || ! preg_match( '/^[a-zA-Z0-9_-]{10,128}$/D', $id ) )
            return new WP_Error( 'mad4b_sheets_id_invalid', 'Invalid Google Spreadsheet ID.' );
        $gate = self::verify_sheets_read_connection();
        if ( is_wp_error( $gate ) ) return $gate;
        $url = self::SHEETS_API . '/spreadsheets/' . rawurlencode( $id ) . '?fields=properties.title,sheets(properties(sheetId,title,gridProperties(rowCount,columnCount)))';
        $res = self::api_get( $url );
        if ( is_wp_error( $res ) ) return $res;
        $tabs = array();
        foreach ( (array) ( $res['sheets'] ?? array() ) as $s ) {
            $pr = is_array( $s['properties'] ?? null ) ? $s['properties'] : array();
            if ( '' === (string) ( $pr['title'] ?? '' ) ) continue;
            $gp = is_array( $pr['gridProperties'] ?? null ) ? $pr['gridProperties'] : array();
            $tabs[] = array( 'sheet_id' => (int) ( $pr['sheetId'] ?? 0 ), 'title' => (string) $pr['title'], 'row_count' => (int) ( $gp['rowCount'] ?? 0 ), 'column_count' => (int) ( $gp['columnCount'] ?? 0 ) );
        }
        return array( 'spreadsheet_id' => $id, 'title' => (string) ( $res['properties']['title'] ?? '' ), 'tabs' => $tabs );
    }

    /** Read-only Google Sheets v4 values adapter reusing this provider's existing OAuth grant. */
    public static function sheets_read_values( $spreadsheet_id, $range, array $options = array() ) {
        $id = trim( (string) $spreadsheet_id );
        $range = trim( (string) $range );
        if ( '' === $id || ! preg_match( '/^[a-zA-Z0-9_-]{10,128}$/D', $id ) )
            return new WP_Error( 'mad4b_sheets_id_invalid', 'Invalid Google Spreadsheet ID.' );
        if ( '' === $range || strlen( $range ) > 256 )
            return new WP_Error( 'mad4b_sheets_range_invalid', 'Invalid Google Sheets A1 range.' );
        $gate = self::verify_sheets_read_connection();
        if ( is_wp_error( $gate ) ) return $gate;
        $render = (string) ( $options['value_render_option'] ?? 'UNFORMATTED_VALUE' );
        if ( ! in_array( $render, array( 'FORMATTED_VALUE', 'UNFORMATTED_VALUE', 'FORMULA' ), true ) ) $render = 'UNFORMATTED_VALUE';
        $url = self::SHEETS_API . '/spreadsheets/' . rawurlencode( $id ) . '/values/' . rawurlencode( $range ) . '?' . http_build_query( array( 'valueRenderOption' => $render, 'majorDimension' => 'ROWS' ), '', '&', PHP_QUERY_RFC3986 );
        $res = self::api_get( $url );
        if ( is_wp_error( $res ) ) return $res;
        $vals = isset( $res['values'] ) && is_array( $res['values'] ) ? array_values( $res['values'] ) : array();
        return array( 'spreadsheet_id' => $id, 'range' => (string) ( $res['range'] ?? $range ), 'values' => $vals, 'row_count' => count( $vals ), 'sha256' => hash( 'sha256', wp_json_encode( $vals ) ) );
    }

    private static function verify_sheets_read_connection() {
        $status = self::connection_status();
        if ( empty( $status['connected'] ) || ! empty( $status['token_unreadable'] ) || ! empty( $status['revocation_pending'] ) )
            return new WP_Error( 'mad4b_sheets_google_connection_unavailable', 'Reconnect the existing Google authorization in the Control Plane.' );
        $scopes = self::scope_items( (string) ( $status['scope'] ?? '' ) );
        if ( self::uncovered_scopes( array( self::SHEETS_READ_SCOPE ), $scopes ) && self::uncovered_scopes( array( self::SHEETS_WRITE_SCOPE ), $scopes ) )
            return new WP_Error( 'mad4b_sheets_scope_missing', 'Google Sheets read permission must be authorized for this connection.' );
        return true;
    }

    /** Create a Google Spreadsheet with explicit worksheet tabs using this provider's existing OAuth grant. */
    public static function sheets_create_spreadsheet( $title, array $tab_names = array() ) {
        $title = trim( (string) $title );
        if ( '' === $title || strlen( $title ) > 200 ) {
            return new WP_Error( 'mad4b_sheets_title_invalid', 'Invalid Google Spreadsheet title.' );
        }
        $gate = self::verify_sheets_write_connection();
        if ( is_wp_error( $gate ) ) return $gate;
        $sheets = array();
        $seen = array();
        foreach ( $tab_names as $name ) {
            $name = trim( (string) $name );
            if ( '' === $name || isset( $seen[ $name ] ) ) continue;
            $seen[ $name ] = true;
            $sheets[] = array( 'properties' => array( 'title' => $name ) );
        }
        $body = array( 'properties' => array( 'title' => $title ) );
        if ( ! empty( $sheets ) ) {
            $body['sheets'] = $sheets;
        }
        $res = self::api_post_json( self::SHEETS_API . '/spreadsheets', $body );
        if ( is_wp_error( $res ) ) return $res;
        $tabs = array();
        foreach ( (array) ( $res['sheets'] ?? array() ) as $s ) {
            $pr = is_array( $s['properties'] ?? null ) ? $s['properties'] : array();
            if ( '' === (string) ( $pr['title'] ?? '' ) ) continue;
            $tabs[] = array( 'sheet_id' => (int) ( $pr['sheetId'] ?? 0 ), 'title' => (string) $pr['title'] );
        }
        return array(
            'spreadsheet_id' => (string) ( $res['spreadsheetId'] ?? '' ),
            'spreadsheet_url' => (string) ( $res['spreadsheetUrl'] ?? '' ),
            'title' => (string) ( $res['properties']['title'] ?? $title ),
            'tabs' => $tabs,
        );
    }

    /** Batch-write values into a Google Spreadsheet using this provider's existing OAuth grant. */
    public static function sheets_batch_update_values( $spreadsheet_id, array $data, $value_input_option = 'RAW' ) {
        $id = trim( (string) $spreadsheet_id );
        if ( '' === $id || ! preg_match( '/^[a-zA-Z0-9_-]{10,128}$/D', $id ) ) {
            return new WP_Error( 'mad4b_sheets_id_invalid', 'Invalid Google Spreadsheet ID.' );
        }
        if ( empty( $data ) ) {
            return new WP_Error( 'mad4b_sheets_values_empty', 'No Google Sheets value ranges supplied.' );
        }
        $gate = self::verify_sheets_write_connection();
        if ( is_wp_error( $gate ) ) return $gate;
        $mode = in_array( $value_input_option, array( 'RAW', 'USER_ENTERED' ), true ) ? $value_input_option : 'RAW';
        $payload = array();
        foreach ( $data as $entry ) {
            if ( ! is_array( $entry ) || empty( $entry['range'] ) || ! isset( $entry['values'] ) || ! is_array( $entry['values'] ) ) continue;
            $payload[] = array(
                'range' => trim( (string) $entry['range'] ),
                'majorDimension' => 'ROWS',
                'values' => array_values( $entry['values'] ),
            );
        }
        if ( empty( $payload ) ) {
            return new WP_Error( 'mad4b_sheets_values_invalid', 'Invalid Google Sheets batch update payload.' );
        }
        $url = self::SHEETS_API . '/spreadsheets/' . rawurlencode( $id ) . '/values:batchUpdate';
        $res = self::api_post_json( $url, array( 'valueInputOption' => $mode, 'data' => $payload ) );
        if ( is_wp_error( $res ) ) return $res;
        return array(
            'spreadsheet_id' => $id,
            'total_updated_cells' => (int) ( $res['totalUpdatedCells'] ?? 0 ),
            'total_updated_rows' => (int) ( $res['totalUpdatedRows'] ?? 0 ),
            'total_updated_sheets' => (int) ( $res['totalUpdatedSheets'] ?? 0 ),
        );
    }

    /** Return Sheets write readiness including refresh-failure and optional live token probe. */
    public static function sheets_write_status( $live_probe = false ) {
        $status = self::connection_status();
        $scopes = self::scope_items( (string) ( $status['scope'] ?? '' ) );
        $write_scope_granted = empty( self::uncovered_scopes( array( self::SHEETS_WRITE_SCOPE ), $scopes ) );
        $reconnect_required = ! empty( $status['reconnect_required'] );
        $refresh_failure_code = (string) ( $status['refresh_failure_code'] ?? '' );
        $refresh_failure_provider_code = (string) ( $status['refresh_failure_provider_code'] ?? '' );
        $refresh_failure_at = (string) ( $status['refresh_failure_at'] ?? '' );
        $live_error_code = '';
        $live_error_message = '';
        $connected = ! empty( $status['connected'] ) && empty( $status['token_unreadable'] ) && empty( $status['revocation_pending'] );
        $ready = $connected && $write_scope_granted && ! $reconnect_required && '' === $refresh_failure_code;

        if ( $live_probe && $connected && $write_scope_granted ) {
            $tok = self::access_token();
            if ( is_wp_error( $tok ) ) {
                $ready = false;
                $live_error_code = (string) $tok->get_error_code();
                $live_error_message = (string) $tok->get_error_message();
                if ( 'mad4b_google_drive_reconnect_required' === $live_error_code ) {
                    $reconnect_required = true;
                }
            }
        }

        return array(
            'connected' => $connected,
            'write_scope_granted' => $write_scope_granted,
            'reconnect_required' => $reconnect_required,
            'refresh_failure_code' => $refresh_failure_code,
            'refresh_failure_provider_code' => $refresh_failure_provider_code,
            'refresh_failure_at' => $refresh_failure_at,
            'live_probe' => (bool) $live_probe,
            'live_error_code' => $live_error_code,
            'live_error_message' => $live_error_message,
            'ready_to_write' => $ready,
        );
    }

    private static function verify_sheets_write_connection() {
        $status = self::connection_status();
        if ( empty( $status['connected'] ) || ! empty( $status['token_unreadable'] ) || ! empty( $status['revocation_pending'] ) ) {
            return new WP_Error( 'mad4b_sheets_google_connection_unavailable', 'Reconnect the existing Google authorization in the Control Plane.' );
        }
        if ( ! empty( $status['reconnect_required'] ) ) {
            return new WP_Error(
                'mad4b_google_drive_reconnect_required',
                'Google authorization is no longer refreshable. Reconnect Google before another provider request is attempted.',
                array(
                    'refresh_failure_code' => (string) ( $status['refresh_failure_code'] ?? '' ),
                    'refresh_failure_provider_code' => (string) ( $status['refresh_failure_provider_code'] ?? '' ),
                    'refresh_failure_at' => (string) ( $status['refresh_failure_at'] ?? '' ),
                )
            );
        }
        if ( ! empty( $status['refresh_failure_code'] ) ) {
            return new WP_Error(
                'mad4b_google_drive_token_refresh_failed',
                'Google token refresh previously failed. Inspect refresh status before retrying.',
                array(
                    'refresh_failure_code' => (string) $status['refresh_failure_code'],
                    'refresh_failure_provider_code' => (string) ( $status['refresh_failure_provider_code'] ?? '' ),
                    'refresh_failure_at' => (string) ( $status['refresh_failure_at'] ?? '' ),
                )
            );
        }
        $scopes = self::scope_items( (string) ( $status['scope'] ?? '' ) );
        if ( self::uncovered_scopes( array( self::SHEETS_WRITE_SCOPE ), $scopes ) ) {
            return new WP_Error( 'mad4b_sheets_write_scope_missing', 'Google Sheets write permission must be authorized for this connection.' );
        }
        return true;
    }

    private static function api_post_json( $url, array $payload ) {
        $token = self::access_token();
        if ( is_wp_error( $token ) ) return $token;
        $timeout = self::provider_timeout( 30 );
        if ( is_wp_error( $timeout ) ) return $timeout;
        $response = wp_remote_post(
            esc_url_raw( $url ),
            array(
                'timeout' => $timeout,
                'redirection' => 2,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json; charset=utf-8',
                ),
                'body' => wp_json_encode( $payload ),
            )
        );
        if ( is_wp_error( $response ) ) return $response;
        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
            $msg = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : 'Google Sheets write request failed.';
            return new WP_Error( 'mad4b_sheets_api_error', $msg, array( 'status' => $code ) );
        }
        return $body;
    }

	private static function api_get( $url ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) return $token;
		$timeout = self::provider_timeout( 20 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_get(
			esc_url_raw( $url ),
			array(
				'timeout' => $timeout,
				'redirection' => 2,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept' => 'application/json',
				),
			)
		);
		return self::decode_json_response( $response, 'mad4b_google_drive_api_failed' );
	}

	/**
	 * Refresh an EXISTING stored Google OAuth access token only. This never
	 * starts consent, widens scopes, exposes tokens or revokes a grant.
	 * Admitted solely by an authenticated native POST or the separately
	 * owner-approved governed provider-connection remote ability.
	 */
	public static function refresh_existing_connection( $expected_grant_sha256 ) {
		if ( ! is_string( $expected_grant_sha256 ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected_grant_sha256 ) )
			return new WP_Error( 'mad4b_google_refresh_expected_identity_required', 'Exact encrypted grant identity required.' );
		$before = self::connection_status();
		if ( empty( $before['connected'] ) || ! empty( $before['revocation_pending'] ) || ! empty( $before['token_unreadable'] ) )
			return new WP_Error( 'mad4b_google_refresh_not_allowed', 'No usable existing Google grant may be refreshed.' );
		if ( ! empty( $before['reconnect_required'] ) )
			return new WP_Error( 'mad4b_google_refresh_reauthorization_required', 'Google requires a new owner OAuth authorization, not a token refresh.' );
		$actual = self::encrypted_grant_identity_sha256();
		if ( is_wp_error( $actual ) || ! hash_equals( $actual, $expected_grant_sha256 ) )
			return new WP_Error( 'mad4b_google_refresh_grant_changed', 'Google grant changed since the action was planned. Reload.' );
		if ( empty( $before['refresh_required'] ) ) return array(
			'contract' => 'mad4b.google-connection-refresh.v1', 'state' => 'already_fresh',
			'credential_fresh' => ! empty( $before['credential_fresh'] ),
			'provider_request_performed' => false, 'no_scope_widening' => true,
		);
		// Existing retry backoff and invalid_grant detection apply unchanged.
		$access = self::access_token();
		if ( is_wp_error( $access ) ) return $access;
		// Never expose the access token in this return value or in audit records.
		unset( $access );
		$after = self::connection_status();
		if ( empty( $after['credential_fresh'] ) || ! empty( $after['revocation_pending'] )
			|| empty( $after['connected'] ) )
			return new WP_Error( 'mad4b_google_refresh_readback_failed', 'Google refresh did not produce a fresh persisted connection.' );
		return array( 'contract' => 'mad4b.google-connection-refresh.v1',
			'state' => 'refreshed', 'credential_fresh' => true,
			'provider_request_performed' => true, 'no_scope_widening' => true,
			'new_request_readback_required' => true );
	}

	/** Hash encrypted-at-rest identity without leaking the saved credentials. */
	public static function encrypted_grant_identity_sha256() {
		$stored = get_option( self::TOKEN_OPTION, null );
		if ( ! is_array( $stored ) || ! $stored )
			return new WP_Error( 'mad4b_google_grant_identity_missing', 'No encrypted Google grant is stored.' );
		$encoded = wp_json_encode( $stored, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) )
			return new WP_Error( 'mad4b_google_grant_identity_invalid', 'Encrypted Google grant identity cannot be verified.' );
		return hash( 'sha256', $encoded );
	}

	private static function access_token() {
		$record = self::token_record();
		if ( ! is_array( $record ) || empty( $record['refresh_token'] ) ) return new WP_Error( 'mad4b_google_drive_not_connected', 'Google Drive is not connected.' );
		if ( ! empty( $record['revocation_pending'] ) ) return new WP_Error( 'mad4b_google_drive_revocation_pending', 'Google Drive access is disabled while remote revocation is pending.' );
		if ( ! empty( $record['access_token'] ) && ! empty( $record['expires_at'] ) && (int) $record['expires_at'] > time() + 90 ) return (string) $record['access_token'];
		$retry_blocker = self::refresh_retry_blocker( $record );
		if ( is_wp_error( $retry_blocker ) ) return $retry_blocker;
		$record_mode = isset( $record['auth_mode'] ) ? sanitize_key( (string) $record['auth_mode'] ) : self::AUTH_MODE_CUSTOM;
		if ( self::AUTH_MODE_MANAGED === $record_mode ) {
			$managed = self::refresh_managed_access_token( $record );
			if ( is_wp_error( $managed ) ) self::record_refresh_failure( $record, $managed );
			return $managed;
		}
		$credentials = self::credentials( $record_mode );
		if ( is_wp_error( $credentials ) ) {
			self::record_refresh_failure( $record, $credentials );
			return $credentials;
		}
		$timeout = self::provider_timeout( 20 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => $timeout,
				'redirection' => 0,
				'body' => array(
					'client_id' => $credentials['client_id'],
					'client_secret' => $credentials['client_secret'],
					'refresh_token' => (string) $record['refresh_token'],
					'grant_type' => 'refresh_token',
				),
			)
		);
		$tokens = self::decode_json_response( $response, 'mad4b_google_drive_token_refresh_failed' );
		if ( is_wp_error( $tokens ) ) {
			self::record_refresh_failure( $record, $tokens );
			return $tokens;
		}
		if ( empty( $tokens['access_token'] ) ) {
			$error = new WP_Error( 'mad4b_google_drive_refreshed_token_missing', 'Google token refresh did not return an access token.' );
			self::record_refresh_failure( $record, $error );
			return $error;
		}
		$persisted = self::persist_tokens(
			(string) $tokens['access_token'],
			(string) $record['refresh_token'],
			isset( $tokens['expires_in'] ) ? absint( $tokens['expires_in'] ) : 3600,
			isset( $tokens['scope'] ) ? (string) $tokens['scope'] : ( isset( $record['scope'] ) ? (string) $record['scope'] : self::READ_SCOPE ),
			$record,
			isset( $record['access_mode'] ) ? (string) $record['access_mode'] : ( self::scope_allows_write( isset( $record['scope'] ) ? $record['scope'] : '' ) ? 'read_write' : 'read_only' ),
			$record_mode,
			isset( $record['scope'] ) ? (string) $record['scope'] : ''
		);
		if ( is_wp_error( $persisted ) ) return $persisted;
		return (string) $persisted['access_token'];
	}

	private static function persist_tokens( $access_token, $refresh_token, $expires_in, $scope, $existing = array(), $requested_mode = 'read_only', $auth_mode = '', $expected_scope = '', $broker_scope_context = array(), $consent_actor_id = 0 ) {
		$scope = trim( (string) $scope );
		$expected_scope = trim( (string) $expected_scope );
		$auth_mode = sanitize_key( (string) $auth_mode );

		$requested_items = self::scope_items( $expected_scope );
		$granted_items = self::scope_items( $scope );
		$broker_profile = is_array( $broker_scope_context ) && isset( $broker_scope_context['scope_profile'] ) ? sanitize_key( (string) $broker_scope_context['scope_profile'] ) : '';
		$broker_requested = is_array( $broker_scope_context ) && isset( $broker_scope_context['requested_scopes'] ) && is_array( $broker_scope_context['requested_scopes'] ) ? self::scope_items( implode( ' ', array_map( 'strval', $broker_scope_context['requested_scopes'] ) ) ) : array();
		$broker_previous = is_array( $broker_scope_context ) && isset( $broker_scope_context['previously_granted_scopes'] ) && is_array( $broker_scope_context['previously_granted_scopes'] ) ? self::scope_items( implode( ' ', array_map( 'strval', $broker_scope_context['previously_granted_scopes'] ) ) ) : array();
		$broker_allowed = array_values( array_unique( array_merge( $broker_requested, $broker_previous ) ) );
		if ( '' !== $expected_scope ) {
			// Google returns standard OIDC identity scopes alongside Workspace grants.
			// The saved grant may include those scopes on the next refresh.  Treat
			// only the exact known provider identity supplements as non-capability
			// scopes; arbitrary/unknown Workspace scopes remain denied.
			$reviewed_requested_scopes = array_values( array_unique( array_merge(
				self::allowed_scope_items(), self::provider_identity_scope_items()
			) ) );
			foreach ( $requested_items as $requested_item ) {
				if ( ! in_array( $requested_item, $reviewed_requested_scopes, true ) ) return new WP_Error( 'mad4b_google_workspace_requested_scope_not_allowed', 'Requested Google scope is outside the governed Workspace grant catalog.' );
			}
			if ( self::AUTH_MODE_MANAGED === $auth_mode && ! empty( $broker_allowed ) ) {
				if ( ! empty( self::uncovered_scopes( $requested_items, $broker_requested ) ) ) return new WP_Error( 'mad4b_google_managed_scope_projection_invalid', 'Managed Google broker scope projection no longer covers the locally reviewed scope baseline.' );
				foreach ( $granted_items as $granted_item ) {
					if ( ! in_array( $granted_item, $broker_allowed, true ) && ! in_array( $granted_item, self::provider_identity_scope_items(), true ) ) return new WP_Error( 'mad4b_google_managed_granted_scope_unproven', 'Google returned a capability scope that is not proven by the Managed broker scope projection.' );
				}
			} elseif ( ! self::workspace_scope_is_allowed( $scope ) ) {
				return self::scope_rejection_error( 'mad4b_google_workspace_scope_not_allowed', 'Google granted a scope outside the governed Workspace grant catalog. Review the Google app access and reconnect with the saved Workspace grants.', $requested_items, $granted_items, self::allowed_scope_items(), $auth_mode );
			}
		} elseif ( ! self::scope_is_allowed( $scope ) ) {
			return new WP_Error( 'mad4b_google_drive_scope_not_allowed', 'Google granted a scope set outside the governed Drive read/read-write contracts.' );
		}

		// Every auth mode rejects unselected Google capabilities, including
		// Gmail and scopes retained by a previously broader Google consent.
		if ( '' !== $expected_scope ) {
			$unselected = self::unselected_workspace_scopes( $requested_items, $granted_items );
			if ( ! empty( $unselected ) ) {
				return self::scope_rejection_error(
					'mad4b_google_workspace_unselected_scope_returned',
					'Google returned permissions not selected for this site. Reconnect with the saved grants; revoke previous Google app consent if excess permissions persist.',
					$requested_items, $granted_items, $requested_items, $auth_mode
				);
			}
		}
		$requested_mode = sanitize_key( (string) $requested_mode );
		if ( ! self::scope_matches_requested_mode( $scope, $requested_mode ) ) {
			if ( 'read_only' === $requested_mode && self::scope_allows_write( $scope ) ) return new WP_Error( 'mad4b_google_drive_readonly_scope_escalated', 'Google returned Drive write authority for a read-only connection. Revoke Google access and reconnect with Read-only to restore least privilege.' );
			if ( 'read_write' === $requested_mode && ! self::scope_allows_write( $scope ) ) return new WP_Error( 'mad4b_google_drive_write_scope_missing', 'Google did not grant the required Drive read+write scope.' );
			if ( 'read_only' === $requested_mode && ! self::scope_allows_read( $scope ) ) return new WP_Error( 'mad4b_google_drive_read_scope_missing', 'Google did not grant a Drive read scope.' );
			return new WP_Error( 'mad4b_google_drive_scope_set_not_exact', 'Google returned a Drive scope set that does not exactly match the requested governed access mode.' );
		}
		$record = is_array( $existing ) ? $existing : array();
		$record['contract'] = self::CONTRACT;
		$record['consent_wp_user_id'] = (int)$consent_actor_id > 0 ? (int)$consent_actor_id : (int)($record['consent_wp_user_id'] ?? 0);
		$record['access_token'] = trim( (string) $access_token );
		$record['refresh_token'] = trim( (string) $refresh_token );
		$record['expires_at'] = time() + max( 60, absint( $expires_in ) );
		$record['scope'] = implode( ' ', $granted_items );
		$record['requested_scope'] = '' !== $expected_scope ? implode( ' ', $requested_items ) : $record['scope'];
		$record['missing_requested_scopes'] = '' !== $expected_scope ? self::uncovered_scopes( $requested_items, $granted_items ) : array();
		$record['supplemental_identity_scopes'] = self::provider_identity_scopes_from( $granted_items );
		$record['previously_granted_scopes'] = '' !== $expected_scope ? array_values( array_diff( self::capability_scope_items( $granted_items ), $requested_items ) ) : array();
		$record['complete_scope_grant'] = empty( $record['missing_requested_scopes'] );
		if ( self::AUTH_MODE_MANAGED === $auth_mode && ! empty( $broker_allowed ) ) {
			$record['broker_scope_profile'] = $broker_profile;
			$record['broker_requested_scopes'] = $broker_requested;
			$record['broker_previously_granted_scopes'] = $broker_previous;
			$record['broker_missing_scopes'] = self::uncovered_scopes( $broker_requested, $granted_items );
			$record['broker_complete_scope_grant'] = empty( $record['broker_missing_scopes'] );
		}
		$record['access_mode'] = self::scope_allows_write( $scope ) ? 'read_write' : 'read_only';
		if ( '' === $auth_mode ) $auth_mode = isset( $record['auth_mode'] ) ? sanitize_key( (string) $record['auth_mode'] ) : self::auth_mode();
		if ( ! in_array( $auth_mode, array( self::AUTH_MODE_CUSTOM, self::AUTH_MODE_MANAGED, self::AUTH_MODE_DEDICATED ), true ) ) return new WP_Error( 'mad4b_google_drive_auth_mode_invalid', 'Google Drive token authentication mode is invalid.' );
		$record['auth_mode'] = $auth_mode;
		$grant_status = self::workspace_grants_status();
		$record['workspace_grant_sha256'] = isset( $grant_status['grant_sha256'] ) ? (string) $grant_status['grant_sha256'] : '';
		unset( $record['refresh_failure_code'], $record['refresh_failure_provider_code'], $record['refresh_failure_http_status'], $record['refresh_failure_at'] );
		$record['updated_at'] = gmdate( 'c' );
		$sealed = self::seal_token_record( $record );
		if ( is_wp_error( $sealed ) ) return $sealed;
		if ( ! self::write_option( self::TOKEN_OPTION, $sealed ) ) return new WP_Error( 'mad4b_google_drive_token_persist_failed', 'Google OAuth token could not be persisted securely.' );
		self::delete_option_verified( self::SCOPE_DIAGNOSTIC_OPTION );
		return $record;
	}

	/** Scope names are public API identifiers; arbitrary provider strings are hashed. */
	private static function scope_diagnostic_labels( array $scopes ) {
		$labels = array();
		foreach ( array_slice( $scopes, 0, 16 ) as $scope ) {
			$scope = (string) $scope;
			$known_google_scope = preg_match( '#^https://www\.googleapis\.com/auth/[a-zA-Z0-9_.-]+$#D', $scope ) || self::GMAIL_FULL_SCOPE === $scope;
			$known_identity_scope = in_array( $scope, self::provider_identity_scope_items(), true );
			$labels[] = strlen( $scope ) <= 180 && ( $known_google_scope || $known_identity_scope ) ? $scope : 'unknown_scope_sha256:' . hash( 'sha256', $scope );
		}
		return $labels;
	}

	private static function scope_rejection_error( $code, $message, array $requested, array $granted, array $allowed, $auth_mode ) {
		$identity = self::provider_identity_scopes_from( $granted );
		$unexpected = array_values( array_diff( $granted, array_values( array_unique( array_merge( $allowed, self::provider_identity_scope_items() ) ) ) ) );
		return new WP_Error( $code, $message, array(
			'contract' => self::SCOPE_DIAGNOSTIC_CONTRACT,
			'operation_state' => 'EXTERNAL_ACTION_REQUIRED',
			'next_action' => 'review_google_app_access_then_reconnect',
			'auth_mode' => $auth_mode,
			'requested_scope_count' => count( $requested ),
			'granted_scope_count' => count( $granted ),
			'unsupported_scope_count' => count( $unexpected ),
			'supplemental_identity_scope_count' => count( $identity ),
			'supplemental_identity_scopes' => self::scope_diagnostic_labels( $identity ),
			'requested_scopes' => self::scope_diagnostic_labels( $requested ),
			'unsupported_scopes' => self::scope_diagnostic_labels( $unexpected ),
			'labels_truncated' => count( $requested ) > 16 || count( $unexpected ) > 16,
			'tokens_persisted' => false,
			'authorizing' => false,
		) );
	}

	/** Called only after the site/user/state/PKCE-bound OAuth exchange was validated. */
	private static function record_scope_rejection( $error ) {
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || self::SCOPE_DIAGNOSTIC_CONTRACT !== ( $data['contract'] ?? '' ) || ! class_exists( 'MAD4B_SCP_Site_Profile' ) ) return;
		$grants = self::workspace_grants_status();
		$data['site_uuid'] = MAD4B_SCP_Site_Profile::site_uuid();
		$data['grant_sha256'] = $grants['grant_sha256'];
		$data['observed_at'] = time();
		$data['expires_at'] = time() + 86400;
		$data['error_code'] = sanitize_key( $error->get_error_code() );
		$data['rule_revision'] = self::SCOPE_DIAGNOSTIC_RULE_REVISION;
		$data['seal'] = hash_hmac( 'sha256', wp_json_encode( $data ), wp_salt( 'auth' ) );
		self::write_option( self::SCOPE_DIAGNOSTIC_OPTION, $data );
	}

	/** Read-only evidence, scoped to the active site, method and saved grant selection. */
	public static function scope_diagnostic_status() {
		$data = get_option( self::SCOPE_DIAGNOSTIC_OPTION, array() );
		if ( ! is_array( $data ) || self::SCOPE_DIAGNOSTIC_CONTRACT !== ( $data['contract'] ?? '' ) || ! is_string( $data['seal'] ?? null ) || ! class_exists( 'MAD4B_SCP_Site_Profile' ) ) return array();
		$seal = $data['seal']; unset( $data['seal'] );
		$grants = self::workspace_grants_status();
		if ( ! isset( $data['rule_revision'] ) || self::SCOPE_DIAGNOSTIC_RULE_REVISION !== (int) $data['rule_revision']
			|| ! hash_equals( hash_hmac( 'sha256', wp_json_encode( $data ), wp_salt( 'auth' ) ), $seal )
			|| ( $data['site_uuid'] ?? '' ) !== MAD4B_SCP_Site_Profile::site_uuid()
			|| ( $data['auth_mode'] ?? '' ) !== self::auth_mode()
			|| ( $data['grant_sha256'] ?? '' ) !== $grants['grant_sha256']
			|| ! is_int( $data['expires_at'] ?? null ) || $data['expires_at'] <= time() ) return array();
		unset( $data['site_uuid'], $data['grant_sha256'] );
		return $data;
	}

	private static function token_record() {
		$stored = get_option( self::TOKEN_OPTION, array() );
		if ( ! is_array( $stored ) || self::CONTRACT !== ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' ) ) return array();
		$record = $stored;
		foreach ( array( 'access_token', 'refresh_token' ) as $field ) {
			$envelope = isset( $stored[ $field ] ) ? (string) $stored[ $field ] : '';
			$plain = '' === $envelope ? '' : self::decrypt_secret( $envelope );
			if ( is_wp_error( $plain ) ) return array();
			$record[ $field ] = $plain;
		}
		return $record;
	}

	private static function seal_token_record( array $record ) {
		foreach ( array( 'access_token', 'refresh_token' ) as $field ) {
			$value = isset( $record[ $field ] ) ? (string) $record[ $field ] : '';
			$record[ $field ] = '' === $value ? '' : self::encrypt_secret( $value );
			if ( is_wp_error( $record[ $field ] ) ) return $record[ $field ];
		}
		return $record;
	}

	/** Capabilities returned by Google but not selected on this site. */
	private static function unselected_workspace_scopes( array $requested, array $granted ) {
		return self::uncovered_scopes( self::capability_scope_items( $granted ), $requested );
	}

	private static function scope_items( $scope ) {
		$items = preg_split( '/\s+/', trim( (string) $scope ) );
		return array_values( array_unique( array_filter( is_array( $items ) ? $items : array() ) ) );
	}

	private static function scopes_for_workspace_grants( array $selection ) {
		$catalog = self::workspace_grant_catalog();
		$scopes = array();
		foreach ( $catalog as $app => $definition ) {
			$mode = isset( $selection[ $app ] ) ? sanitize_key( (string) $selection[ $app ] ) : ( isset( $definition['default'] ) ? (string) $definition['default'] : 'off' );
			if ( ! isset( $definition['modes'][ $mode ]['scopes'] ) || ! is_array( $definition['modes'][ $mode ]['scopes'] ) ) continue;
			foreach ( $definition['modes'][ $mode ]['scopes'] as $scope ) if ( is_string( $scope ) && '' !== trim( $scope ) ) $scopes[] = trim( $scope );
		}
		return array_values( array_unique( $scopes ) );
	}

	private static function requested_scope_for_access_mode( $access_mode ) {
		$access_mode = sanitize_key( (string) $access_mode );
		$status = self::workspace_grants_status();
		$selection = isset( $status['selection'] ) && is_array( $status['selection'] ) ? $status['selection'] : array( 'drive' => 'read' );
		$drive_mode = isset( $selection['drive'] ) ? sanitize_key( (string) $selection['drive'] ) : 'read';
		$expected_mode = 'full' === $drive_mode ? 'read_write' : 'read_only';
		if ( ! empty( $status['configured'] ) && ! hash_equals( $expected_mode, $access_mode ) ) return new WP_Error( 'mad4b_google_workspace_drive_access_mode_mismatch', 'The Connect action must match the saved Google Drive grant mode.' );
		if ( empty( $status['configured'] ) ) {
			$selection['drive'] = 'read_write' === $access_mode ? 'full' : 'read';
			$scopes = self::scopes_for_workspace_grants( $selection );
		} else {
			$scopes = isset( $status['scopes'] ) && is_array( $status['scopes'] ) ? $status['scopes'] : array();
		}
		if ( empty( $scopes ) ) return new WP_Error( 'mad4b_google_workspace_scope_set_empty', 'At least one Google Workspace OAuth scope is required.' );
		return implode( ' ', $scopes );
	}

	private static function allowed_scope_items() {
		$catalog = self::workspace_grant_catalog();
		$allowed = array();
		foreach ( $catalog as $definition ) {
			if ( empty( $definition['modes'] ) || ! is_array( $definition['modes'] ) ) continue;
			foreach ( $definition['modes'] as $mode ) {
				if ( empty( $mode['scopes'] ) || ! is_array( $mode['scopes'] ) ) continue;
				foreach ( $mode['scopes'] as $scope ) if ( is_string( $scope ) && '' !== trim( $scope ) ) $allowed[] = trim( $scope );
			}
		}
		return array_values( array_unique( $allowed ) );
	}

	private static function provider_identity_scope_items() {
		return array(
			self::IDENTITY_OPENID_SCOPE,
			self::IDENTITY_EMAIL_SCOPE,
			self::IDENTITY_PROFILE_SCOPE,
			'email',
			'profile',
		);
	}

	private static function provider_identity_scopes_from( array $items ) {
		return array_values( array_unique( array_intersect( $items, self::provider_identity_scope_items() ) ) );
	}

	private static function capability_scope_items( array $items ) {
		return array_values( array_unique( array_diff( $items, self::provider_identity_scope_items() ) ) );
	}

	private static function workspace_scope_is_allowed( $scope ) {
		$items = self::scope_items( $scope );
		if ( empty( $items ) ) return false;
		$allowed = array_values( array_unique( array_merge( self::allowed_scope_items(), self::provider_identity_scope_items() ) ) );
		foreach ( $items as $item ) if ( ! in_array( (string) $item, $allowed, true ) ) return false;
		return true;
	}

	private static function scope_is_allowed( $scope ) {
		$items = self::scope_items( $scope );
		if ( empty( $items ) ) return false;

		// This guard is intentionally Drive-only. Workspace-wide OAuth grants
		// are validated separately against the exact reviewed scope set before
		// token persistence, and must not broaden the Drive repair contract.
		$allowed = array( self::READ_SCOPE, self::WRITE_SCOPE );
		foreach ( $items as $item ) if ( ! in_array( (string) $item, $allowed, true ) ) return false;
		return true;
	}

	private static function scope_sets_equal( $actual, $expected ) {
		$a = self::scope_items( $actual );
		$b = self::scope_items( $expected );
		sort( $a, SORT_STRING );
		sort( $b, SORT_STRING );
		return $a === $b;
	}
	private static function scope_covers( $holder_scope, $required_scope ) {
		$holder_scope = trim( (string) $holder_scope );
		$required_scope = trim( (string) $required_scope );
		if ( '' === $holder_scope || '' === $required_scope ) return false;
		if ( hash_equals( $holder_scope, $required_scope ) ) return true;
		$implications = array(
			self::WRITE_SCOPE => array( self::READ_SCOPE ),
			self::DOCS_WRITE_SCOPE => array( self::DOCS_READ_SCOPE ),
			self::SHEETS_WRITE_SCOPE => array( self::SHEETS_READ_SCOPE ),
			self::CALENDAR_FULL_SCOPE => array( self::CALENDAR_READ_SCOPE ),
			self::GMAIL_FULL_SCOPE => array( self::GMAIL_READ_SCOPE ),
			self::SCRIPT_DEPLOYMENTS_WRITE_SCOPE => array( self::SCRIPT_DEPLOYMENTS_READ_SCOPE ),
			self::SCRIPT_PROJECTS_WRITE_SCOPE => array( self::SCRIPT_PROJECTS_READ_SCOPE ),
		);
		return isset( $implications[ $holder_scope ] ) && in_array( $required_scope, $implications[ $holder_scope ], true );
	}

	private static function uncovered_scopes( array $required_scopes, array $holder_scopes ) {
		$uncovered = array();
		foreach ( array_values( array_unique( $required_scopes ) ) as $required_scope ) {
			$covered = false;
			foreach ( array_values( array_unique( $holder_scopes ) ) as $holder_scope ) {
				if ( self::scope_covers( $holder_scope, $required_scope ) ) {
					$covered = true;
					break;
				}
			}
			if ( ! $covered ) $uncovered[] = (string) $required_scope;
		}
		return array_values( array_unique( $uncovered ) );
	}


	private static function scope_allows_read( $scope ) {
		$items = self::scope_items( $scope );
		return in_array( self::READ_SCOPE, $items, true ) || in_array( self::WRITE_SCOPE, $items, true );
	}

	private static function scope_allows_write( $scope ) {
		return in_array( self::WRITE_SCOPE, self::scope_items( $scope ), true );
	}

	private static function scope_matches_requested_mode( $scope, $requested_mode ) {
		$items = self::scope_items( $scope );
		$requested_mode = sanitize_key( (string) $requested_mode );
		if ( 'read_only' === $requested_mode ) return in_array( self::READ_SCOPE, $items, true ) && ! in_array( self::WRITE_SCOPE, $items, true );
		if ( 'read_write' === $requested_mode ) return in_array( self::WRITE_SCOPE, $items, true );
		return false;
	}

	/**
	 * Separate Google OAuth permissions from the independent Source, rollback,
	 * certification and MAD4B approval authorities. A grant may be healthy
	 * while zero provider writes are eligible. This method is pure/read-only
	 * and does not perform or persist OAuth refresh.
	 */
	public static function grant_operational_lifecycle( array $connection, array $counts ) {
		$granted = ! empty( $connection['connected'] ) && ! empty( $connection['write_available'] );
		$source_selected = (int) ( $counts['selected'] ?? 0 ) > 0;
		$update_source = (int) ( $counts['update'] ?? 0 ) > 0;
		$recreate_source = (int) ( $counts['recreate'] ?? 0 ) > 0;
		return array(
			'contract' => 'mad4b.google-grant-operational-lifecycle.v1',
			'oauth' => array(
				'state' => ! $granted ? 'grant_unavailable'
					: ( ! empty( $connection['refresh_required'] ) ? 'refresh_on_next_provider_request' : 'healthy' ),
				'write_grant_present' => $granted,
				'reconnect_required' => ! empty( $connection['reconnect_required'] ),
				'refresh_failed' => ! empty( $connection['refresh_failed'] ),
			),
			'context_source' => array(
				'state' => ! $source_selected ? 'source_not_selected' : 'selected_policy_evaluation_required',
				'selected_count' => (int) ( $counts['selected'] ?? 0 ),
			),
			'operations' => array(
				'update' => array( 'source_policy_eligible' => $granted && $update_source,
					'provider_certification_still_required' => true, 'one_time_approval_still_required' => true ),
				'recreate' => array( 'source_policy_eligible' => $granted && $recreate_source,
					'provider_certification_still_required' => true, 'rollback_receipt_still_required' => true ),
				'create' => array( 'source_policy_eligible' => false,
					'blocked_code' => 'mad4b_google_drive_create_rollback_not_certified',
					'rollback_contract_certification_required' => true ),
			),
			'execution_authorized' => false,
			'authority_widening' => false,
		);
	}

	public static function write_capability_status() {
		$status = self::connection_status();
		$counts = class_exists( 'MAD4B_SCP_Context_Authority' ) ? array(
			'selected' => count( MAD4B_SCP_Context_Authority::sources() ),
			'create' => MAD4B_SCP_Context_Authority::writable_source_count( 'create' ),
			'update' => MAD4B_SCP_Context_Authority::writable_source_count( 'update' ),
			'recreate' => MAD4B_SCP_Context_Authority::writable_source_count( 'recreate' ),
		) : array( 'selected' => 0, 'create' => 0, 'update' => 0, 'recreate' => 0 );
		return array(
			'contract' => 'mad4b.google-drive-write-capability.v1',
			'connected' => ! empty( $status['connected'] ),
			'read_available' => ! empty( $status['read_available'] ),
			'write_available' => ! empty( $status['write_available'] ),
			'access_mode' => isset( $status['access_mode'] ) ? (string) $status['access_mode'] : 'read_only',
			'selected_source_count' => $counts['selected'],
			'create_source_count' => $counts['create'],
			'update_source_count' => $counts['update'],
			'recreate_source_count' => $counts['recreate'],
			'allowed_operations' => array( 'update', 'recreate' ),
			'blocked_operations' => array( 'create' => 'mad4b_google_drive_create_rollback_not_certified' ),
			'delete_supported' => false,
			'trash_supported' => false,
			'grant_operational_lifecycle' => self::grant_operational_lifecycle( $status, $counts ),
			'blockers' => ! empty( $status['write_available'] ) ? array()
				: ( isset( $status['write_blockers'] ) && is_array( $status['write_blockers'] )
					? array_values( $status['write_blockers'] ) : array( 'google_drive_write_unavailable' ) ),
		);
	}


	private static function refresh_managed_access_token( array $record ) {
		$refresh_access_mode = isset( $record['access_mode'] ) ? sanitize_key( (string) $record['access_mode'] ) : 'read_only';
		$refresh_scope_profile = isset( $record['broker_scope_profile'] ) && '' !== sanitize_key( (string) $record['broker_scope_profile'] )
			? sanitize_key( (string) $record['broker_scope_profile'] )
			: ( 'read_write' === $refresh_access_mode ? self::MANAGED_SCOPE_PROFILE_FULL_OWNER : 'legacy' );
		$refresh_requested_scope = isset( $record['requested_scope'] ) && '' !== trim( (string) $record['requested_scope'] )
			? (string) $record['requested_scope']
			: ( isset( $record['scope'] ) ? (string) $record['scope'] : '' );
		$current_grants = self::workspace_grants_status();
		if ( ! self::scope_sets_equal( $refresh_requested_scope, implode( ' ', $current_grants['scopes'] ?? array() ) ) )
			return new WP_Error( 'mad4b_google_managed_refresh_grants_changed', 'Cannot refresh a broader Google grant after disabling an app. Reconnect with the saved selection.' );
		$request = array(
			'contract' => 'mad4b.google-managed-oauth-refresh-request.v1',
			'site_uuid' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::site_uuid() : '',
			'origin' => self::canonical_origin(),
			'refresh_token' => isset( $record['refresh_token'] ) ? (string) $record['refresh_token'] : '',
			'current_granted_scope' => isset( $record['scope'] ) ? (string) $record['scope'] : '',
			'requested_scope' => $refresh_requested_scope,
			'access_mode' => $refresh_access_mode,
			'scope_profile' => $refresh_scope_profile,
		);
		$record_mode = isset( $record['auth_mode'] ) ? sanitize_key( (string) $record['auth_mode'] ) : self::AUTH_MODE_MANAGED;
		$tokens = self::managed_broker_post( 'refresh', $request, 'mad4b_google_managed_refresh_failed' );
		if ( is_wp_error( $tokens ) ) return $tokens;
		if ( self::MANAGED_REFRESH_CONTRACT !== ( isset( $tokens['contract'] ) ? (string) $tokens['contract'] : '' ) ) return new WP_Error( 'mad4b_google_managed_refresh_contract_invalid', 'Managed Google Sign-In broker returned an unexpected refresh contract.' );
		if ( empty( $tokens['access_token'] ) ) return new WP_Error( 'mad4b_google_drive_refreshed_token_missing', 'Managed Google Sign-In refresh did not return an access token.' );
		$returned_profile = isset( $tokens['scope_profile'] ) ? sanitize_key( (string) $tokens['scope_profile'] ) : '';
		if ( '' === $returned_profile || ! hash_equals( $refresh_scope_profile, $returned_profile ) ) return new WP_Error( 'mad4b_google_managed_scope_profile_mismatch', 'Managed Google refresh did not preserve the governed scope profile.' );
		$scope = isset( $tokens['scope'] ) && '' !== trim( (string) $tokens['scope'] ) ? (string) $tokens['scope'] : ( isset( $record['scope'] ) ? (string) $record['scope'] : '' );
		$refreshed_requested_scopes = isset( $tokens['requested_scopes'] ) && is_array( $tokens['requested_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $tokens['requested_scopes'] ) ) )
			: ( isset( $record['broker_requested_scopes'] ) && is_array( $record['broker_requested_scopes'] ) ? $record['broker_requested_scopes'] : self::scope_items( $refresh_requested_scope ) );
		$refreshed_previous_scopes = isset( $tokens['previously_granted_scopes'] ) && is_array( $tokens['previously_granted_scopes'] )
			? self::scope_items( implode( ' ', array_map( 'strval', $tokens['previously_granted_scopes'] ) ) )
			: ( isset( $record['broker_previously_granted_scopes'] ) && is_array( $record['broker_previously_granted_scopes'] ) ? $record['broker_previously_granted_scopes'] : array() );
		$persisted = self::persist_tokens(
			(string) $tokens['access_token'],
			(string) $record['refresh_token'],
			isset( $tokens['expires_in'] ) ? absint( $tokens['expires_in'] ) : 3600,
			$scope,
			$record,
			isset( $record['access_mode'] ) ? (string) $record['access_mode'] : 'read_only',
			$record_mode,
			$refresh_requested_scope,
			array(
				'scope_profile' => $returned_profile,
				'requested_scopes' => $refreshed_requested_scopes,
				'previously_granted_scopes' => $refreshed_previous_scopes,
			)
		);
		if ( is_wp_error( $persisted ) ) return $persisted;
		return (string) $persisted['access_token'];
	}

	private static function refresh_account_identity() {
		$about = self::about();
		if ( is_wp_error( $about ) || ! isset( $about['user'] ) || ! is_array( $about['user'] ) ) return $about;
		$record = self::token_record();
		if ( ! is_array( $record ) || empty( $record['refresh_token'] ) ) return new WP_Error( 'mad4b_google_drive_not_connected', 'Google Drive token record is unavailable after OAuth completion.' );
		$record['account_email'] = isset( $about['user']['emailAddress'] ) ? sanitize_email( (string) $about['user']['emailAddress'] ) : '';
		$record['account_name'] = isset( $about['user']['displayName'] ) ? sanitize_text_field( (string) $about['user']['displayName'] ) : '';
		$record['permission_id'] = isset( $about['user']['permissionId'] ) ? sanitize_text_field( (string) $about['user']['permissionId'] ) : '';
		$record['last_verified_at'] = gmdate( 'c' );
		$sealed = self::seal_token_record( $record );
		if ( is_wp_error( $sealed ) ) return $sealed;
		if ( ! self::write_option( self::TOKEN_OPTION, $sealed ) ) return new WP_Error( 'mad4b_google_drive_identity_persist_failed', 'Google account identity could not be persisted after connection.' );
		return $record;
	}

	private static function managed_broker_base_url() {
		$raw = '';
		if ( defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' ) ) {
			$raw = (string) constant( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' );
		} elseif ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' ) ) {
			$raw = (string) getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_BROKER_URL' );
		} else {
			$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'production' );
			$raw = in_array( $environment, array( 'local', 'development', 'staging' ), true )
				? 'https://dev.mad4b.com'
				: 'https://auth.mad4b.com';
		}

		$url = self::validated_https_url( $raw );
		if ( '' === $url ) return new WP_Error( 'mad4b_google_managed_broker_invalid', 'Managed Google Sign-In broker URL must be a valid HTTPS URL.' );
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		$path = is_array( $parts ) && isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
		if ( ! is_array( $parts ) || '' !== $path || ! empty( $parts['query'] ) || ! empty( $parts['fragment'] ) || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return new WP_Error( 'mad4b_google_managed_broker_invalid', 'Managed Google Sign-In broker URL must be an HTTPS origin with no path, query, fragment, or user-info components.' );
		}
		return rtrim( $url, '/' );
	}

	private static function managed_broker_endpoint( $operation ) {
		$base = self::managed_broker_base_url();
		if ( is_wp_error( $base ) ) return '';
		$operation = sanitize_key( (string) $operation );
		if ( ! in_array( $operation, array( 'session', 'redeem', 'refresh' ), true ) ) return '';
		return rtrim( (string) $base, '/' ) . '/v1/google/oauth/' . $operation;
	}

	private static function managed_broker_post( $operation, array $payload, $error_code ) {
		$endpoint = self::managed_broker_endpoint( $operation );
		if ( '' === $endpoint ) return new WP_Error( 'mad4b_google_managed_broker_not_configured', 'Managed Google Sign-In broker is unavailable.' );
		$body = self::managed_canonical_json( $payload );
		if ( is_wp_error( $body ) ) return $body;
		$auth_headers = self::managed_site_request_headers( $operation, $payload );
		if ( is_wp_error( $auth_headers ) ) return $auth_headers;
		$timeout = self::provider_timeout( 20 );
		if ( is_wp_error( $timeout ) ) return $timeout;
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => $timeout,
				'redirection' => 0,
				'headers' => array_merge( array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ), $auth_headers ),
				'body' => $body,
			)
		);
		if ( is_wp_error( $response ) ) return $response;
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 ) {
			$provider_code = '';
			if ( is_array( $data ) && isset( $data['error'] ) ) {
				if ( is_array( $data['error'] ) ) {
					if ( isset( $data['error']['details']['provider_code'] ) ) $provider_code = sanitize_key( (string) $data['error']['details']['provider_code'] );
					elseif ( isset( $data['error']['code'] ) ) $provider_code = sanitize_key( (string) $data['error']['code'] );
				} elseif ( is_string( $data['error'] ) ) {
					$provider_code = sanitize_key( $data['error'] );
				}
			}
			return new WP_Error( $error_code, 'Managed Google Sign-In broker returned a non-success status.', array( 'status' => $status, 'provider_code' => $provider_code ) );
		}
		if ( ! is_array( $data ) ) return new WP_Error( $error_code, 'Managed Google Sign-In broker returned invalid JSON.', array( 'status' => $status ) );
		return $data;
	}

	private static function managed_site_auth_credentials() {
		$key_id = defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' )
			? trim( (string) constant( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' ) )
			: trim( (string) ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' ) ? getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' ) : '' ) );
		$secret = defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' )
			? (string) constant( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' )
			: (string) ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' ) ? getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' ) : '' );

		return array(
			'key_id' => $key_id,
			'secret' => $secret,
			'key_source' => defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' )
				? 'constant'
				: ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_KEY_ID' ) ? 'environment' : 'missing' ),
			'secret_source' => defined( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' )
				? 'constant'
				: ( false !== getenv( 'MAD4B_GOOGLE_MANAGED_OAUTH_SITE_SECRET' ) ? 'environment' : 'missing' ),
		);
	}

	private static function managed_site_auth_status() {
		$credentials = self::managed_site_auth_credentials();
		$key_id = isset( $credentials['key_id'] ) ? (string) $credentials['key_id'] : '';
		$secret = isset( $credentials['secret'] ) ? (string) $credentials['secret'] : '';
		$key_valid = (bool) preg_match( '/^[A-Za-z0-9._:-]{3,64}$/', $key_id );
		$secret_valid = strlen( $secret ) >= 32;
		return array(
			'contract' => self::MANAGED_SITE_AUTH_CONTRACT,
			'configured' => $key_valid && $secret_valid,
			'key_id' => $key_valid ? $key_id : '',
			'key_source' => isset( $credentials['key_source'] ) ? (string) $credentials['key_source'] : 'missing',
			'secret_source' => isset( $credentials['secret_source'] ) ? (string) $credentials['secret_source'] : 'missing',
			'secret_present' => '' !== $secret,
			'secret_length_ok' => $secret_valid,
			'signature_algorithm' => 'HMAC-SHA256',
			'nonce_replay_protection_required' => true,
			'max_clock_skew_seconds' => 300,
			'secret_exposed' => false,
		);
	}

	private static function managed_site_request_headers( $operation, array $payload ) {
		$status = self::managed_site_auth_status();
		if ( empty( $status['configured'] ) ) return new WP_Error( 'mad4b_google_managed_site_auth_not_configured', 'Managed Google Sign-In site request signing is not configured.' );
		$operation = sanitize_key( (string) $operation );
		if ( ! in_array( $operation, array( 'session', 'redeem', 'refresh' ), true ) ) return new WP_Error( 'mad4b_google_managed_site_auth_path_invalid', 'Managed Google Sign-In request-signing operation is invalid.' );
		try {
			$nonce = rtrim( strtr( base64_encode( random_bytes( 24 ) ), '+/', '-_' ), '=' );
		} catch ( Exception $e ) {
			return new WP_Error( 'mad4b_google_managed_site_auth_nonce_failed', 'Unable to generate Managed Google Sign-In request nonce.' );
		}
		$timestamp = (string) time();
		$canonical = self::managed_canonical_json( $payload );
		if ( is_wp_error( $canonical ) ) return $canonical;
		$path = '/v1/google/oauth/' . $operation;
		$signing_payload = implode( "\n", array(
			self::MANAGED_SITE_AUTH_SCHEME,
			'POST',
			$path,
			$timestamp,
			$nonce,
			hash( 'sha256', $canonical ),
		) );
		$credentials = self::managed_site_auth_credentials();
		$site_secret = isset( $credentials['secret'] ) ? (string) $credentials['secret'] : '';
		if ( strlen( $site_secret ) < 32 ) return new WP_Error( 'mad4b_google_managed_site_auth_not_configured', 'Managed Google Sign-In site request signing is not configured.' );
		$signature = hash_hmac( 'sha256', $signing_payload, $site_secret );
		return array(
			'X-MAD4B-Site-Key-ID' => (string) $status['key_id'],
			'X-MAD4B-Site-Timestamp' => $timestamp,
			'X-MAD4B-Site-Nonce' => $nonce,
			'X-MAD4B-Site-Signature' => $signature,
		);
	}

	private static function managed_canonical_json( $value ) {
		$normalized = self::managed_canonical_value( $value );
		$json = wp_json_encode( $normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json || null === $json ) return new WP_Error( 'mad4b_google_managed_site_auth_json_failed', 'Managed Google Sign-In request payload could not be canonicalized.' );
		return (string) $json;
	}

	private static function managed_canonical_value( $value ) {
		if ( is_object( $value ) ) $value = get_object_vars( $value );
		if ( ! is_array( $value ) ) return $value;
		$is_list = empty( $value ) || array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( $is_list ) {
			$out = array();
			foreach ( $value as $item ) $out[] = self::managed_canonical_value( $item );
			return $out;
		}
		ksort( $value, SORT_STRING );
		$out = array();
		foreach ( $value as $key => $item ) $out[ (string) $key ] = self::managed_canonical_value( $item );
		return $out;
	}

	private static function validated_https_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || strlen( $value ) > 2048 ) return '';
		$url = esc_url_raw( $value );
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || 'https' !== strtolower( (string) $parts['scheme'] ) || empty( $parts['host'] ) ) return '';
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) return '';
		return $url;
	}

	private static function canonical_origin() {
		if ( class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled() ) {
			$origin = (string) MAD4B_SCP_Site_Profile::site_origin();
			if ( '' !== $origin ) return rtrim( $origin, '/' );
		}
		return rtrim( (string) home_url( '/' ), '/' );
	}

	private static function redirect_uri_for_mode( $mode ) {
		$mode = sanitize_key( (string) $mode );
		if ( self::AUTH_MODE_DEDICATED === $mode ) return self::dedicated_redirect_uri();
		if ( self::AUTH_MODE_MANAGED === $mode ) return self::managed_redirect_uri();
		return self::redirect_uri();
	}

	private static function credentials( $mode = '' ) {
		$mode = sanitize_key( (string) $mode );
		if ( '' === $mode ) $mode = self::auth_mode();
		if ( self::AUTH_MODE_DEDICATED === $mode ) {
			$constant_id = defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' );
			$constant_secret = defined( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' );
			if ( $constant_id xor $constant_secret ) return new WP_Error( 'mad4b_google_dedicated_constants_incomplete', 'Define both dedicated Google OAuth constants or neither of them.' );
			if ( $constant_id && $constant_secret ) {
				$id = trim( (string) constant( 'MAD4B_GOOGLE_DEDICATED_CLIENT_ID' ) );
				$secret = trim( (string) constant( 'MAD4B_GOOGLE_DEDICATED_CLIENT_SECRET' ) );
				if ( '' !== $id && '' !== $secret ) return array( 'client_id' => $id, 'client_secret' => $secret );
			}
			$record = get_option( self::DEDICATED_CONFIG_OPTION, array() );
			if ( ! is_array( $record ) || self::CONTRACT !== ( isset( $record['contract'] ) ? (string) $record['contract'] : '' ) || empty( $record['client_id'] ) || empty( $record['client_secret'] ) ) return new WP_Error( 'mad4b_google_dedicated_credentials_missing', 'Dedicated Google OAuth client credentials are not configured.' );
			$secret = self::decrypt_secret( (string) $record['client_secret'] );
			if ( is_wp_error( $secret ) ) return $secret;
			return array( 'client_id' => (string) $record['client_id'], 'client_secret' => $secret );
		}
		$constant_id = defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' );
		$constant_secret = defined( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' );
		if ( $constant_id xor $constant_secret ) return new WP_Error( 'mad4b_google_drive_constants_incomplete', 'Define both Google Drive OAuth constants or neither of them.' );
		if ( $constant_id && $constant_secret ) {
			$id = trim( (string) constant( 'MAD4B_GOOGLE_DRIVE_CLIENT_ID' ) );
			$secret = trim( (string) constant( 'MAD4B_GOOGLE_DRIVE_CLIENT_SECRET' ) );
			if ( '' !== $id && '' !== $secret ) return array( 'client_id' => $id, 'client_secret' => $secret );
		}
		$record = get_option( self::CONFIG_OPTION, array() );
		if ( ! is_array( $record ) || self::CONTRACT !== ( isset( $record['contract'] ) ? (string) $record['contract'] : '' ) || empty( $record['client_id'] ) || empty( $record['client_secret'] ) ) {
			return new WP_Error( 'mad4b_google_drive_credentials_missing', 'Google OAuth client credentials are not configured.' );
		}
		$secret = self::decrypt_secret( (string) $record['client_secret'] );
		if ( is_wp_error( $secret ) ) return $secret;
		return array( 'client_id' => (string) $record['client_id'], 'client_secret' => $secret );
	}

	private static function encrypt_secret( $plain ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) return new WP_Error( 'mad4b_google_drive_crypto_unavailable', 'OpenSSL is required to protect Google OAuth secrets.' );
		$plain = (string) $plain;
		$key = self::crypto_key();
		try {
			$iv = random_bytes( 12 );
		} catch ( Exception $e ) {
			return new WP_Error( 'mad4b_google_drive_random_unavailable', 'Secure random bytes are unavailable.' );
		}
		$tag = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'mad4b-google-drive-v1' );
		if ( false === $cipher ) return new WP_Error( 'mad4b_google_drive_encrypt_failed', 'Unable to encrypt Google OAuth secret.' );
		return base64_encode( wp_json_encode( array( 'v' => 1, 'iv' => base64_encode( $iv ), 'tag' => base64_encode( $tag ), 'ct' => base64_encode( $cipher ) ) ) );
	}

	private static function decrypt_secret( $envelope ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) return new WP_Error( 'mad4b_google_drive_crypto_unavailable', 'OpenSSL is required to read Google OAuth secrets.' );
		$json = base64_decode( (string) $envelope, true );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || 1 !== ( isset( $data['v'] ) ? (int) $data['v'] : 0 ) ) return new WP_Error( 'mad4b_google_drive_secret_envelope_invalid', 'Stored Google OAuth secret envelope is invalid.' );
		$iv = isset( $data['iv'] ) ? base64_decode( (string) $data['iv'], true ) : false;
		$tag = isset( $data['tag'] ) ? base64_decode( (string) $data['tag'], true ) : false;
		$cipher = isset( $data['ct'] ) ? base64_decode( (string) $data['ct'], true ) : false;
		if ( false === $iv || false === $tag || false === $cipher ) return new WP_Error( 'mad4b_google_drive_secret_envelope_invalid', 'Stored Google OAuth secret envelope is malformed.' );
		$plain = openssl_decrypt( $cipher, 'aes-256-gcm', self::crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'mad4b-google-drive-v1' );
		if ( false === $plain ) return new WP_Error( 'mad4b_google_drive_secret_decrypt_failed', 'Stored Google OAuth secret cannot be decrypted on this site.' );
		return $plain;
	}

	private static function crypto_key() {
		$material = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : 'mad4b-context-fallback' );
		$material .= '|' . ( function_exists( 'home_url' ) ? home_url( '/' ) : 'unknown' ) . '|mad4b-google-drive-v1';
		return hash( 'sha256', $material, true );
	}

	private static function decode_json_response( $response, $error_code ) {
		if ( is_wp_error( $response ) ) return $response;
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( $status < 200 || $status >= 300 ) {
			$provider_code = '';
			if ( is_array( $data ) && isset( $data['error'] ) ) {
				if ( is_string( $data['error'] ) ) $provider_code = sanitize_key( $data['error'] );
				elseif ( is_array( $data['error'] ) && isset( $data['error']['status'] ) ) $provider_code = sanitize_key( (string) $data['error']['status'] );
			}
			return new WP_Error( $error_code, 'Google API returned a non-success status.', array( 'status' => $status, 'provider_code' => $provider_code ) );
		}
		if ( ! is_array( $data ) ) return new WP_Error( $error_code, 'Google API returned an invalid JSON response.', array( 'status' => $status ) );
		return $data;
	}

	private static function connection_blockers( array $credentials, $token ) {
		$blockers = array();
		if ( empty( $credentials['configured'] ) ) $blockers[] = self::AUTH_MODE_MANAGED === self::auth_mode() ? 'managed_google_oauth_broker_not_configured' : ( self::AUTH_MODE_DEDICATED === self::auth_mode() ? 'dedicated_google_oauth_credentials_missing' : 'google_oauth_credentials_missing' );
		$stored = get_option( self::TOKEN_OPTION, array() );
		$stored_present = is_array( $stored ) && self::CONTRACT === ( isset( $stored['contract'] ) ? (string) $stored['contract'] : '' );
		if ( $stored_present && ( ! is_array( $token ) || empty( $token['refresh_token'] ) ) ) $blockers[] = 'google_drive_token_unreadable';
		elseif ( ! is_array( $token ) || empty( $token['refresh_token'] ) ) $blockers[] = 'google_drive_not_connected';
		elseif ( ! empty( $token['revocation_pending'] ) ) $blockers[] = 'google_drive_revocation_pending';
		elseif ( ! empty( $token['refresh_failure_code'] ) ) $blockers[] = 'google_drive_token_refresh_failed';
		return $blockers;
	}

	private static function refresh_retry_blocker( array $record ) {
		$failure_code = isset( $record['refresh_failure_code'] ) ? sanitize_key( (string) $record['refresh_failure_code'] ) : '';
		if ( '' === $failure_code ) return true;
		$provider_code = isset( $record['refresh_failure_provider_code'] ) ? sanitize_key( (string) $record['refresh_failure_provider_code'] ) : '';
		$failure_at = isset( $record['refresh_failure_at'] ) ? strtotime( (string) $record['refresh_failure_at'] ) : false;
		if ( in_array( $provider_code, array( 'invalid_grant', 'invalid_client', 'unauthorized_client' ), true ) ) {
			return new WP_Error(
				'mad4b_google_drive_reconnect_required',
				'Google authorization is no longer refreshable. Reconnect Google before another provider request is attempted.',
				array(
					'provider_code' => $provider_code,
					'refresh_failure_code' => $failure_code,
					'refresh_failure_at' => isset( $record['refresh_failure_at'] ) ? (string) $record['refresh_failure_at'] : '',
					'network_retry_suppressed' => true,
				)
			);
		}
		if ( false !== $failure_at ) {
			$age = max( 0, time() - (int) $failure_at );
			if ( $age < self::REFRESH_FAILURE_COOLDOWN_SECONDS ) {
				return new WP_Error(
					'mad4b_google_drive_refresh_cooldown_active',
					'Google token refresh is temporarily cooling down after a failed provider request.',
					array(
						'provider_code' => $provider_code,
						'retry_after_seconds' => max( 1, self::REFRESH_FAILURE_COOLDOWN_SECONDS - $age ),
						'network_retry_suppressed' => true,
					)
				);
			}
		}
		return true;
	}

	private static function record_refresh_failure( array $record, $error ) {
		if ( ! is_wp_error( $error ) ) return false;
		// A local scan deadline is a scheduling/budget condition, not provider
		// authentication evidence. Persisting it would create a false OAuth
		// refresh cooldown on the next request even though credentials are valid.
		if ( 'mad4b_google_drive_scan_time_budget_exhausted' === (string) $error->get_error_code() ) return false;
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();
		$record['refresh_failure_code'] = sanitize_key( (string) $error->get_error_code() );
		$record['refresh_failure_provider_code'] = isset( $data['provider_code'] ) ? sanitize_key( (string) $data['provider_code'] ) : '';
		$record['refresh_failure_http_status'] = isset( $data['status'] ) ? absint( $data['status'] ) : 0;
		$record['refresh_failure_at'] = gmdate( 'c' );
		$sealed = self::seal_token_record( $record );
		if ( is_wp_error( $sealed ) ) return false;
		return self::write_option( self::TOKEN_OPTION, $sealed );
	}

	private static function bounded_drive_id( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( 'root' === $value ) return 'root';
		if ( '' === $value || strlen( $value ) > 255 || ! preg_match( '/^[A-Za-z0-9_\-\.]+$/', $value ) ) return '';
		return $value;
	}

	private static function state_key( $user_id ) {
		return 'mad4b_scp_gdrive_oauth_' . absint( $user_id );
	}

	private static function managed_state_key( $user_id ) {
		return 'mad4b_scp_gdrive_managed_oauth_' . absint( $user_id );
	}

	private static function suffix( $value ) {
		$value = (string) $value;
		return strlen( $value ) <= 8 ? $value : '…' . substr( $value, -8 );
	}

	private static function option_values_equal( $left, $right ) {
		return serialize( $left ) === serialize( $right );
	}

	private static function clear_option_read_cache( $name, $aggressive = false ) {
		if ( ! function_exists( 'wp_cache_delete' ) ) return;
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		// Some persistent-cache drop-ins can retain a stale negative index even
		// after point deletion. Repair only the Options cache group and never
		// flush unrelated application caches.
		if ( $aggressive && function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'options' ); // mad4b-ci-allow: scoped_group_flush
		}
	}

	private static function write_option( $name, $value ) {
		// Fast path: invalidate only the affected option/notoptions/alloptions keys.
		// Avoid flushing the entire persistent Options cache group on every normal
		// OAuth/context write; that cache-wide flush can amplify the following
		// wp-admin request into a large DB read burst.
		self::clear_option_read_cache( $name );
		$current = get_option( $name, false );
		if ( false !== $current && self::option_values_equal( $current, $value ) ) return true;

		false === $current
			? add_option( $name, $value, '', 'no' )
			: update_option( $name, $value );

		self::clear_option_read_cache( $name );
		$readback = get_option( $name, false );
		if ( self::option_values_equal( $readback, $value ) ) return true;

		// Recovery path only: some persistent-cache drop-ins can retain a stale
		// negative/options index despite point deletion. Escalate to a group flush
		// only after exact readback proves targeted invalidation was insufficient.
		self::clear_option_read_cache( $name, true );
		$current = get_option( $name, false );
		if ( false === $current ) add_option( $name, $value, '', 'no' );
		else update_option( $name, $value );

		self::clear_option_read_cache( $name );
		return self::option_values_equal( get_option( $name, false ), $value );
	}

	private static function delete_option_verified( $name ) {
		if ( false === get_option( $name, false ) ) return true;
		if ( delete_option( $name ) ) return true;
		return false === get_option( $name, false );
	}
    /**
     * Narrow, server-internal Google Docs transport for governed Business
     * Activity profile fields. Reuses the existing encrypted Google OAuth
     * lifecycle rather than creating another credential store or exposing
     * bearer tokens through abilities or chat.
     */
    public static function activity_docs_request( $method, array $source, array $binding, $payload = null ) {
        if ( ! current_user_can( 'manage_options' ) ||
            ! class_exists( 'MAD4B_SCP_Site_Profile' ) ||
            ! MAD4B_SCP_Site_Profile::configured() ||
            ! MAD4B_SCP_Site_Profile::origin_enrolled() ||
            ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment() ||
            ! isset( $binding['site_uuid'] ) ||
            (string) $binding['site_uuid'] !== (string) MAD4B_SCP_Site_Profile::site_uuid() )
            return new WP_Error( 'mad4b_activity_docs_site_authority_denied', 'Governed enrolled site administrator required.' );
        if ( ! isset( $binding['profile']['activity_contract']['sync_targets'] ) ||
            ! is_array( $binding['profile']['activity_contract']['sync_targets'] ) ||
            ! isset( $source['source_ref'], $source['provider'], $source['purpose'], $source['resource_kind'] ) ||
            'google_drive' !== $source['provider'] || 'record_data' !== $source['purpose'] ||
            'drive_document' !== $source['resource_kind'] ||
            ! is_string( $source['source_ref'] ) ||
            ! preg_match( '/^[A-Za-z0-9_-]{8,180}$/D', $source['source_ref'] ) )
            return new WP_Error( 'mad4b_activity_docs_source_invalid', 'Only exact configured record-data Google Docs sources can use this transport.' );
        $allowed = false;
        foreach ( $binding['profile']['activity_contract']['sync_targets'] as $target ) {
            if ( ! is_array( $target ) || 'google_drive' !== ( $target['provider'] ?? '' ) ||
                'record_data' !== ( $target['purpose'] ?? '' ) ||
                'drive_document' !== ( $target['resource_kind'] ?? '' ) ) continue;
            if ( 'entity_post_meta' === ( $target['resource_binding_mode'] ?? 'static' ) ) {
                $meta_key = isset( $target['resource_binding_meta_key'] ) ? (string) $target['resource_binding_meta_key'] : '';
                $entity = isset( $binding['entity_id'] ) ? (string) $binding['entity_id'] : '';
                if ( ctype_digit( $entity ) && (int) $entity > 0 &&
                    in_array( $meta_key, (array) $binding['profile']['meta_keys'], true ) &&
                    current_user_can( 'edit_post', (int) $entity ) &&
                    (string) get_post_meta( (int) $entity, $meta_key, true ) === $source['source_ref'] )
                    $allowed = true;
            } elseif ( isset( $target['source_ref'] ) && (string) $target['source_ref'] === $source['source_ref'] ) {
                $allowed = true;
            }
        }
        if ( ! $allowed )
            return new WP_Error( 'mad4b_activity_docs_binding_mismatch', 'Google document ID is not bound to the current Activity profile.' );
        $connection = self::connection_status();
        if ( empty( $connection['read_available'] ) )
            return new WP_Error( 'mad4b_activity_docs_read_scope_missing', 'Managed Google Drive read connection is unavailable.' );
        $method = strtoupper( (string) $method );
        if ( ! in_array( $method, array( 'GET', 'POST' ), true ) )
            return new WP_Error( 'mad4b_activity_docs_method_denied', 'Only Google Docs GET or revision-bound batchUpdate is permitted.' );
        if ( 'POST' === $method ) {
            if ( empty( $connection['write_available'] ) )
                return new WP_Error( 'mad4b_activity_docs_write_scope_missing', 'Managed Google Drive write scope is not granted.' );
            if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), array( 'requests', 'writeControl' ) ) ||
                ! isset( $payload['writeControl']['requiredRevisionId'], $payload['requests'] ) ||
                ! is_string( $payload['writeControl']['requiredRevisionId'] ) ||
                ! preg_match( '/^[A-Za-z0-9._:-]{1,160}$/D', $payload['writeControl']['requiredRevisionId'] ) ||
                ! is_array( $payload['requests'] ) || count( $payload['requests'] ) > 2 ||
                count( $payload['requests'] ) < 1 )
                return new WP_Error( 'mad4b_activity_docs_cas_required', 'Exact Docs requiredRevisionId and bounded paragraph updates are mandatory.' );
            foreach ( $payload['requests'] as $request ) {
                if ( ! is_array( $request ) || count( $request ) !== 1 )
                    return new WP_Error( 'mad4b_activity_docs_request_invalid', 'Unapproved Google Docs operation.' );
                $kind = (string) array_key_first( $request );
                if ( ! in_array( $kind, array( 'insertText', 'deleteContentRange' ), true ) )
                    return new WP_Error( 'mad4b_activity_docs_request_kind_denied', 'Only bounded named-field text edits are permitted.' );
                if ( 'insertText' === $kind ) {
                    $v = $request['insertText'];
                    if ( ! is_array( $v ) || ! isset( $v['text'], $v['location']['index'] ) ||
                        ! is_string( $v['text'] ) || strlen( $v['text'] ) > 4000 ||
                        false !== strpos( $v['text'], "\n" ) ||
                        ! is_int( $v['location']['index'] ) || $v['location']['index'] < 1 )
                        return new WP_Error( 'mad4b_activity_docs_insert_invalid', 'Google Docs text insertion exceeds exact field bounds.' );
                } else {
                    $v = $request['deleteContentRange'];
                    if ( ! is_array( $v ) || ! isset( $v['range']['startIndex'], $v['range']['endIndex'] ) ||
                        ! is_int( $v['range']['startIndex'] ) || ! is_int( $v['range']['endIndex'] ) ||
                        $v['range']['startIndex'] < 1 ||
                        $v['range']['endIndex'] <= $v['range']['startIndex'] ||
                        $v['range']['endIndex'] - $v['range']['startIndex'] > 4000 )
                        return new WP_Error( 'mad4b_activity_docs_delete_invalid', 'Google Docs text removal exceeds exact field bounds.' );
                }
            }
        }
        $url = self::DOCS_API . '/documents/' . rawurlencode( $source['source_ref'] ) .
            ( 'POST' === $method ? ':batchUpdate' : '' );
        $body = 'POST' === $method ? wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : null;
        if ( 'POST' === $method && ! is_string( $body ) )
            return new WP_Error( 'mad4b_activity_docs_body_invalid', 'Bounded Docs patch could not be encoded.' );
        return self::authorized_json_request( $method, $url, $body,
            'POST' === $method ? 'application/json' : '', 'mad4b_activity_docs_provider_failed' );
    }

}

// Register governed REST, WP-CLI, and WP Abilities surfaces for Google Sheets write and live status.
if ( ! class_exists( 'MAD4B_SCP_Google_Sheets_Remote' ) && is_file( __DIR__ . '/class-mad4b-scp-google-sheets-remote.php' ) ) {
    require_once __DIR__ . '/class-mad4b-scp-google-sheets-remote.php';
}
