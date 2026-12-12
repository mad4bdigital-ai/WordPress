<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * One assisted, explicitly confirmed path through the existing MAD4B Agent Registry,
 * OAuth identity and WordPress Application Passwords. No client secrets in HTML.
 * Neither a saved receipt nor an application password grants MAD4B execution rights.
 */
final class MAD4B_SCP_Unified_Agent_Connection {
    const CONTRACT = 'mad4b.unified-agent-connection.v1';
    const RECEIPTS = 'mad4b_unified_agent_connections_v1';
    const SLUG = 'chatgpt-governed-write';
    const PAGE = 'mad4b-control-plane-chatgpt';

    public static function boot() {
        add_action( 'admin_post_mad4b_unified_agent_activate', array( __CLASS__, 'activate' ) );
        add_action( 'admin_post_mad4b_unified_agent_revoke', array( __CLASS__, 'revoke_credential' ) );
        add_action( 'admin_post_mad4b_unified_agent_review_policy', array( __CLASS__, 'save_review_policy' ) );
    }

    private static function allowed() {
        return current_user_can( 'manage_options' )
            && class_exists( 'MAD4B_SCP_Policy', false )
            && MAD4B_SCP_Policy::can_connect_user( get_current_user_id() );
    }

    private static function environment() {
        if ( class_exists( 'MAD4B_SCP_Environment', false ) ) return sanitize_key( (string) MAD4B_SCP_Environment::effective() );
        if ( class_exists( 'MAD4B_SCP_Site_Profile', false ) ) return sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() );
        return function_exists( 'wp_get_environment_type' ) ? sanitize_key( wp_get_environment_type() ) : 'unknown';
    }

    private static function site_id() {
        return class_exists( 'MAD4B_SCP_Site_Profile', false ) ? (string) MAD4B_SCP_Site_Profile::site_uuid() : '';
    }

    public static function site_ready() {
        return class_exists( 'MAD4B_SCP_Site_Profile', false )
            && MAD4B_SCP_Site_Profile::configured()
            && MAD4B_SCP_Site_Profile::origin_enrolled()
            && MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
            && '' !== self::site_id()
            && ! in_array( self::environment(), array( '', 'unknown' ), true );
    }

    /** This path is independent of OAuth and needs explicit operator provision. */
    public static function vault_path( $user_id = 0 ) {
        if ( ! defined( 'MAD4B_AGENT_CONNECTION_VAULT_DIR' ) ) return '';
        $dir = constant( 'MAD4B_AGENT_CONNECTION_VAULT_DIR' );
        if ( ! is_string( $dir ) || '' === $dir || '/' !== substr( $dir, 0, 1 ) ) return '';
        $root = realpath( $dir );
        $webroot = realpath( ABSPATH );
        $content = defined( 'WP_CONTENT_DIR' ) ? realpath( WP_CONTENT_DIR ) : false;
        if ( ! $root || ! is_dir( $root ) || is_link( $dir ) || ! is_writable( $root )
            || ! $webroot || '/' === $root || ( fileperms( $root ) & 0077 ) !== 0
            || $root === $webroot || 0 === strpos( $root . '/', $webroot . '/' )
            || ( $content && ( $root === $content || 0 === strpos( $root . '/', $content . '/' ) ) ) ) return '';
        $site = self::site_id();
        if ( ! preg_match( '/^[a-f0-9-]{36}$/iD', $site ) ) return '';
        return $root . '/mad4b-agent-' . strtolower( $site ) . '-u' . absint( $user_id ?: get_current_user_id() ) . '.json';
    }

    private static function credential_record() {
        $file = self::vault_path();
        if ( ! $file || is_link( $file ) || ! is_file( $file )
            || ( fileperms( $file ) & 0077 ) !== 0 || filesize( $file ) > 8192 ) return null;
        $record = json_decode( (string) file_get_contents( $file ), true );
        if ( ! is_array( $record ) || (int) ( $record['user_id'] ?? 0 ) !== get_current_user_id()
            || ! hash_equals( self::site_id(), (string) ( $record['site'] ?? '' ) )
            || ! is_string( $record['uuid'] ?? null ) ) return null;
        return $record;
    }

    public static function credential_available() {
        if ( ! self::site_ready() || ! self::vault_path() || ! is_ssl() ) return false;
        $user = wp_get_current_user();
        return class_exists( 'WP_Application_Passwords' )
            && function_exists( 'wp_is_application_passwords_available_for_user' )
            && $user && $user->ID === get_current_user_id()
            && wp_is_application_passwords_available_for_user( $user );
    }

    private static function redirect( $status ) {
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&connection_setup=' . rawurlencode( $status ) ) );
        exit;
    }

    private static function fail( $message, $code = 403 ) {
        wp_die( esc_html( $message ), esc_html__( 'MAD4B connection setup', 'mad4b-site-control-plane' ), array( 'response' => $code ) );
    }

    /** Only the already signed-in account can provision its own credential. */
    private static function issue_credential( $agent ) {
        if ( ! self::credential_available() ) return new WP_Error( 'mad4b_connection_vault_unavailable', 'Secure HTTPS Application Password vault is unavailable.' );
        $file = self::vault_path();
        if ( file_exists( $file ) || is_link( $file ) ) return new WP_Error( 'mad4b_connection_credential_exists', 'Existing credential must be revoked separately.' );
        $user = wp_get_current_user();
        $result = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'MAD4B Agent Connection — ' . self::site_id() ) );
        if ( is_wp_error( $result ) ) return $result;
        $uuid = isset( $result[1]['uuid'] ) ? (string) $result[1]['uuid'] : '';
        if ( ! preg_match( '/^[a-f0-9-]{36}$/iD', $uuid ) ) {
            if ( '' !== $uuid ) WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
            return new WP_Error( 'mad4b_connection_credential_invalid', 'Credential metadata unavailable; review WordPress Application Passwords.' );
        }
        $record = wp_json_encode( array(
            'site' => self::site_id(), 'user_id' => (int) $user->ID,
            'agent_public_id' => (string) $agent['public_id'], 'uuid' => $uuid,
            'login' => (string) $user->user_login, 'password' => (string) $result[0],
            'created' => time(),
        ) );
        $old_mask = umask( 0077 );
        $handle = @fopen( $file, 'x' );
        umask( $old_mask );
        $ok = $handle && is_string( $record ) && strlen( $record ) === fwrite( $handle, $record ) && fflush( $handle );
        if ( $handle ) fclose( $handle );
        if ( ! $ok ) {
            if ( $handle && is_file( $file ) ) @unlink( $file );
            WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
            return new WP_Error( 'mad4b_connection_vault_write', 'Vault write failed; issued password revoked.' );
        }
        @chmod( $file, 0600 );
        return $uuid;
    }

    /** Revoke only the exact credential minted during this activation attempt. */
    private static function rollback_issued_credential( $uuid ) {
        $record = self::credential_record();
        $file = self::vault_path();
        if ( ! $file || ! is_array( $record ) || ! is_string( $uuid )
            || ! hash_equals( (string) ( $record['uuid'] ?? '' ), $uuid ) ) {
            return new WP_Error( 'mad4b_connection_rollback_mismatch', 'Issued credential record does not match; manual reconciliation required.' );
        }
        $revoked = WP_Application_Passwords::delete_application_password( get_current_user_id(), $uuid );
        if ( is_wp_error( $revoked ) || true !== $revoked ) {
            return new WP_Error( 'mad4b_connection_rollback_revoke_failed', 'Issued credential revocation failed.' );
        }
        if ( ! @unlink( $file ) ) {
            return new WP_Error( 'mad4b_connection_rollback_unlink_failed', 'Issued credential was revoked; private Vault cleanup requires attention.' );
        }
        return true;
    }

    /** Read-only snapshot of a user-visible receipt; never read credentials for display. */
    private static function receipt_key() {
        return hash( 'sha256', self::site_id() . '|' . get_current_user_id() );
    }

    private static function receipt() {
        $records = get_option( self::RECEIPTS, array() );
        return is_array( $records ) && isset( $records[ self::receipt_key() ] ) && is_array( $records[ self::receipt_key() ] )
            ? $records[ self::receipt_key() ] : array();
    }

    private static function save_receipt( array $row ) {
        $records = get_option( self::RECEIPTS, array() );
        if ( ! is_array( $records ) ) $records = array();
        $records[ self::receipt_key() ] = $row;
        update_option( self::RECEIPTS, array_slice( $records, -30, null, true ), false );
    }

    private static function delegated_connection_mode() {
        return class_exists( 'MAD4B_SCP_Delegation_Mode' )
            && MAD4B_SCP_Delegation_Mode::DELEGATED === MAD4B_SCP_Delegation_Mode::selected_mode();
    }

    /** One selection predicate for both the UI and POST readback. */
    public static function connection_agent_selectable( $agent, $user_id, $environment, $delegated ) {
        if ( ! is_array( $agent ) || (int) $user_id < 1 ) return false;
        $bound = (int) ( $agent['wp_user_id'] ?? 0 );
        if ( true === $delegated )
            return $bound === (int) $user_id && $environment === (string) ( $agent['environment'] ?? '' );
        return in_array( $bound, array( 0, (int) $user_id ), true );
    }

    public static function available_agents() {
        if ( ! self::allowed() || ! class_exists( 'MAD4B_SCP_Schema', false ) || ! MAD4B_SCP_Schema::is_ready() ) return array();
        global $wpdb;
        $tables = MAD4B_SCP_Schema::tables();
        $canonical = class_exists( 'MAD4B_SCP_Site_Profile', false ) && method_exists( 'MAD4B_SCP_Site_Profile', 'agent_slug' )
            ? sanitize_title( (string) MAD4B_SCP_Site_Profile::agent_slug() ) : '';
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT public_id, slug, label, status, environment, wp_user_id FROM {$tables['agents']}
             WHERE wp_user_id = %d OR ((wp_user_id IS NULL OR wp_user_id = 0) AND slug = %s)
             ORDER BY id DESC LIMIT 30",
            get_current_user_id(), $canonical
        ), ARRAY_A );
        if ( ! is_array( $rows ) ) return array();
        $delegated = self::delegated_connection_mode();
        $user_id = get_current_user_id();
        $environment = self::environment();
        $rows = array_values( array_filter( $rows, static function ( $agent ) use ( $user_id, $environment, $delegated ) {
            return self::connection_agent_selectable( $agent, $user_id, $environment, $delegated );
        } ) );
        usort( $rows, static function ( $left, $right ) use ( $canonical ) {
            return ( (string) ( $right['slug'] ?? '' ) === $canonical ? 1 : 0 )
                - ( (string) ( $left['slug'] ?? '' ) === $canonical ? 1 : 0 );
        } );
        return $rows;
    }

    /** A delegated connection wizard must not claim the shared canonical Agent.
     * Its receipt is user-local and the wizard grants read abilities only.
     */
    public static function new_connection_slug( $user_id, $environment, $delegated, $canonical ) {
        $user_id = absint( $user_id );
        if ( $user_id < 1 ) return '';
        if ( true === $delegated ) {
            if ( ! in_array( $environment, array( 'local', 'development', 'staging', 'production' ), true ) ) return '';
            return 'mad4b-connection-user-' . $user_id . '-' . $environment;
        }
        return '' !== $canonical ? $canonical : self::SLUG . '-u' . $user_id;
    }

    public static function activate() {
        if ( ! self::allowed() ) self::fail( 'Administrator connection permission required.' );
        check_admin_referer( 'mad4b_unified_agent_activate' );
        if ( ! self::site_ready() ) self::fail( 'Enroll this site identity and origin before connecting.', 409 );
        if ( ! class_exists( 'MAD4B_SCP_Schema', false ) || ! MAD4B_SCP_Schema::is_ready() ) self::fail( 'Agent Registry schema is not ready.', 409 );
        if ( empty( $_POST['approve_connection'] ) ) self::fail( 'Explicit connection approval is required.' );
        $method = isset( $_POST['auth_method'] ) ? sanitize_key( wp_unslash( $_POST['auth_method'] ) ) : '';
        if ( ! in_array( $method, array( 'oauth', 'application_password', 'both' ), true ) ) self::fail( 'Unsupported authentication method.' );
        $use_password = in_array( $method, array( 'application_password', 'both' ), true );
        if ( $use_password && ( empty( $_POST['approve_password'] ) || ! self::credential_available() ) )
            self::fail( 'Explicit Application Password approval and secure external Vault are required.', 409 );
        if ( in_array( $method, array( 'oauth', 'both' ), true ) ) {
            $oauth = MAD4B_SCP_ChatGPT_Connection_Admin_UI::status();
            if ( empty( $oauth['ready_for_chatgpt_draft'] ) ) self::fail( 'OAuth runtime is not ready. Review the connection diagnostics.', 409 );
        }
        $delegated = self::delegated_connection_mode();
        $selected = isset( $_POST['agent'] ) ? sanitize_text_field( wp_unslash( $_POST['agent'] ) ) : '';
        $allowed = array();
        foreach ( self::available_agents() as $row ) $allowed[ (string) $row['public_id'] ] = $row;
        if ( 'new' === $selected ) {
            $canonical = class_exists( 'MAD4B_SCP_Site_Profile', false ) && method_exists( 'MAD4B_SCP_Site_Profile', 'agent_slug' )
                ? sanitize_title( (string) MAD4B_SCP_Site_Profile::agent_slug() ) : '';
            $slug = self::new_connection_slug( get_current_user_id(), self::environment(), $delegated, $canonical );
            if ( '' === $slug ) self::fail( 'Verified user and environment required for connection.', 409 );
            $existing = MAD4B_SCP_Agent_Registry::get_agent_by_slug( $slug );
            if ( $delegated && $existing && ( (int) ( $existing['wp_user_id'] ?? 0 ) !== get_current_user_id()
                || self::environment() !== (string) ( $existing['environment'] ?? '' ) ) )
                self::fail( 'Existing user connection identity does not match.', 409 );
            if ( $existing && ! in_array( (int) ( $existing['wp_user_id'] ?? 0 ), array( 0, get_current_user_id() ), true ) )
                self::fail( 'An agent with this name belongs to another user.', 409 );
            $agent = $existing ?: MAD4B_SCP_Agent_Registry::create_agent( array(
                'slug' => $slug, 'label' => 'ChatGPT Governed Agent', 'wp_user_id' => get_current_user_id(),
                'environment' => $delegated ? self::environment() : 'all', 'status' => 'disabled',
            ) );
        } elseif ( isset( $allowed[ $selected ] ) ) {
            $agent = MAD4B_SCP_Agent_Registry::get_agent_by_public_id( $selected );
        } else self::fail( 'Select an existing agent or choose Create new.', 400 );
        if ( is_wp_error( $agent ) ) self::fail( $agent->get_error_message(), 409 );
        if ( ! self::connection_agent_selectable( $agent, get_current_user_id(), self::environment(), $delegated ) )
            self::fail( 'Agent does not match the selected user and connection environment.', 403 );
        if ( $use_password ) {
            $issued = self::issue_credential( $agent );
            if ( is_wp_error( $issued ) ) self::fail( $issued->get_error_message(), 409 );
        }
        if ( 'enabled' !== (string) $agent['status'] ) {
            $agent = MAD4B_SCP_Agent_Registry::update_agent( $agent['public_id'], array( 'status' => 'enabled' ), $agent['revision'] );
            if ( is_wp_error( $agent ) || ! is_array( $agent ) ) {
                $failure = is_wp_error( $agent ) ? $agent->get_error_message() : 'Agent activation returned an invalid record.';
                if ( $use_password && isset( $issued ) && is_string( $issued ) ) {
                    $rollback = self::rollback_issued_credential( $issued );
                    if ( is_wp_error( $rollback ) ) self::fail( 'Agent activation failed; credential rollback requires administrator attention.', 500 );
                }
                self::fail( $failure, 409 );
            }
        }
        // Only a discoverable, explicitly mounted read ability is eligible.
        // No wildcard, write, Developer, Production or Breakglass grant is minted here.
        $read_grants = 0;
        foreach ( array( 'mad4b/site-info', 'mad4b/site-profile-status' ) as $ability ) {
            if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $ability )
                || ! class_exists( 'MAD4B_SCP_Servers', false ) ) continue;
            $provider = MAD4B_SCP_Servers::provider_for_ability( 'mad4b-chatgpt', $ability );
            if ( ! is_string( $provider ) || '' === $provider ) continue;
            $prior = MAD4B_SCP_Agent_Registry::exact_grant( $agent['id'], 'mad4b-chatgpt', $ability, $provider );
            if ( ! is_wp_error( $prior ) ) continue;
            if ( 'mad4b_nhi_grant_missing' !== $prior->get_error_code() ) continue;
            $granted = MAD4B_SCP_Agent_Registry::grant_ability( $agent['public_id'], 'mad4b-chatgpt', $ability,
                $provider, array(), 'allow', self::environment() );
            if ( true === $granted ) ++$read_grants;
        }
        self::save_receipt( array(
            'contract' => self::CONTRACT, 'agent_public_id' => (string) $agent['public_id'],
            'agent_label' => (string) $agent['label'], 'environment' => self::environment(),
            'site_fingerprint' => hash( 'sha256', self::site_id() . '|' . home_url( '/' ) ),
            'wp_user_id' => get_current_user_id(), 'authentication' => $method,
            'oauth_status' => in_array( $method, array( 'oauth', 'both' ), true ) ? 'ready_for_external_consent' : 'not_selected',
            'application_password' => $use_password ? 'vault_provisioned_not_verified' : 'not_selected',
            'read_grants_added' => $read_grants, 'write_grants_added' => 0,
            'external_session_verified' => false, 'at' => time(),
        ) );
        self::redirect( 'ready' );
    }

    public static function revoke_credential() {
        if ( ! self::allowed() ) self::fail( 'Administrator connection permission required.' );
        check_admin_referer( 'mad4b_unified_agent_revoke' );
        if ( ! self::site_ready() ) self::fail( 'Site identity mismatch.', 409 );
        $record = self::credential_record();
        $file = self::vault_path();
        if ( ! $record || ! $file || ! class_exists( 'WP_Application_Passwords' ) ) self::fail( 'No verified external credential record.', 409 );
        $result = WP_Application_Passwords::delete_application_password( get_current_user_id(), $record['uuid'] );
        if ( is_wp_error( $result ) || true !== $result ) self::fail( 'WordPress password revocation failed; Vault retained.', 500 );
        if ( ! @unlink( $file ) ) self::fail( 'Password revoked; Vault cleanup requires operator attention.', 500 );
        $receipt = self::receipt();
        if ( $receipt ) {
            $receipt['application_password'] = 'revoked';
            $receipt['external_session_verified'] = false;
            $receipt['at'] = time();
            self::save_receipt( $receipt );
        }
        self::redirect( 'revoked' );
    }

    /** Independent request-local observations; no grants or live handshake claims. */
    public static function health() {
        $oauth = MAD4B_SCP_ChatGPT_Connection_Admin_UI::status();
        $receipt = self::receipt();
        $fingerprint = hash( 'sha256', self::site_id() . '|' . home_url( '/' ) );
        $environment = self::environment();
        $matches = self::site_ready() && is_array( $receipt )
            && is_string( $receipt['site_fingerprint'] ?? null )
            && hash_equals( $fingerprint, $receipt['site_fingerprint'] )
            && (int) ( $receipt['wp_user_id'] ?? 0 ) === get_current_user_id()
            && hash_equals( $environment, (string) ( $receipt['environment'] ?? '' ) );
        return array(
            'Identity' => self::site_ready() ? 'Enrolled site ready' : 'Enroll Site Profile first',
            'Authentication (local)' => ! empty( $oauth['ready_for_chatgpt_draft'] )
                ? 'OAuth configuration ready; consent is independent' : 'OAuth needs setup',
            'ChatGPT OAuth client' => ! empty( $oauth['dynamic_chatgpt_oauth_client_bound'] )
                ? 'Client identity observed; not proof of MCP tools/list' : 'No bound client observed',
            'MCP gateway' => ! empty( $oauth['gateway_registration_identity_ready'] )
                ? 'Gateway registered locally; remote tools verified separately' : 'Gateway not ready',
            'Agent wizard (optional)' => $matches
                ? 'Matching setup receipt found; not an execution grant'
                : 'No matching wizard receipt; OAuth and native host authority are independent',
            'External MCP handshake' => ! empty( $oauth['external_connection_previously_verified'] )
                ? 'Previously verified external session; live recheck required'
                : ( ! empty( $oauth['external_connection_evidence_present'] )
                    ? 'Persisted evidence unverified; live remote session not certified here'
                    : 'No certified initialize + tools/list evidence recorded' ),
            'Governed write' => 'production' === $environment
                ? ( ! empty( $oauth['production_write_authority_effective'] )
                    ? 'Runtime gate ready; operation-specific authority evaluated separately'
                    : 'Runtime write authority blocked; separate from OAuth and MCP reads' )
                : 'Write authority evaluated separately for each operation',
            'Credential Vault (optional)' => self::credential_record() ? 'Stored on server'
                : ( self::credential_available() ? 'Available on explicit approval' : 'Not configured or unavailable' ),
        );
    }

    /**
     * Review delegation is independent of Agent provisioning and authentication.
     * It never provisions AI review write grants or changes any Context asset.
     */
    public static function configure_review_policy( $mode, $confirmed ) {
        if ( ! self::allowed() || ! self::site_ready() )
            return new WP_Error( 'mad4b_unified_review_connection_denied', 'Enrolled administrator connection is required.' );
        if ( ! class_exists( 'MAD4B_SCP_Context_Authority', false )
            || ! class_exists( 'MAD4B_SCP_Agent_Registry', false )
            || ! class_exists( 'MAD4B_SCP_Site_Profile', false ) )
            return new WP_Error( 'mad4b_unified_review_authority_unavailable', 'Context Review authority is not loaded.' );

        $mode = sanitize_key( (string) $mode );
        if ( ! in_array( $mode, array( 'human_only', 'human_and_ai', 'ai_only' ), true ) )
            return new WP_Error( 'mad4b_unified_review_mode_invalid', 'Unsupported Context Review mode.' );
        if ( 'human_only' === $mode )
            return MAD4B_SCP_Context_Authority::set_review_policy( 'human_only', '', true );
        if ( ! $confirmed )
            return new WP_Error( 'mad4b_unified_review_consent_required', 'Confirm AI Review delegation explicitly.' );
        if ( 'staging' !== self::environment() || 'staging' !== MAD4B_SCP_Site_Profile::current_environment() )
            return new WP_Error( 'mad4b_unified_review_staging_only', 'Delegated AI Review is Staging-only.' );

        // Never silently delegate to a newly created, arbitrary or foreign Agent.
        $slug = sanitize_title( (string) MAD4B_SCP_Site_Profile::agent_slug() );
        $agent = '' !== $slug ? MAD4B_SCP_Agent_Registry::get_agent_by_slug( $slug ) : null;
        if ( ! is_array( $agent ) || 'enabled' !== (string) ( $agent['status'] ?? '' )
            || ! in_array( (string) ( $agent['environment'] ?? '' ), array( 'all', 'staging' ), true )
            || '' === (string) ( $agent['public_id'] ?? '' ) )
            return new WP_Error( 'mad4b_unified_review_canonical_agent_missing', 'Enable the canonical Site Profile governed-write Agent first.' );

        // The existing authority enforces owner-confirmation, exact canonical Agent,
        // durable policy audit and site binding. Runtime OAuth bearer, exact Staging
        // write grant, source SHA/revision and classification checks remain mandatory.
        return MAD4B_SCP_Context_Authority::set_review_policy(
            $mode, (string) $agent['public_id'], true
        );
    }

    public static function save_review_policy() {
        if ( ! self::allowed() ) self::fail( 'Administrator connection permission required.' );
        check_admin_referer( 'mad4b_unified_agent_review_policy' );
        $mode = isset( $_POST['review_mode'] ) ? sanitize_key( wp_unslash( $_POST['review_mode'] ) ) : '';
        $confirmed = ! empty( $_POST['confirm_review_delegation'] );
        $result = self::configure_review_policy( $mode, $confirmed );
        if ( is_wp_error( $result ) ) self::fail( $result->get_error_message(), 409 );
        $status = MAD4B_SCP_Context_Authority::ai_review_policy_status();
        self::redirect( ! empty( $status['ready'] ) || 'human_only' === $mode
            ? 'review_saved' : 'review_saved_pending_grant' );
    }

    private static function render_review_policy() {
        if ( ! class_exists( 'MAD4B_SCP_Context_Authority', false ) ) return;
        $policy = MAD4B_SCP_Context_Authority::review_policy();
        $status = MAD4B_SCP_Context_Authority::ai_review_policy_status();
        $current = (string) ( $policy['mode'] ?? 'human_only' );
        echo '<h3>5. Brand Context Review</h3><p>Choose how Brand Context documents are reviewed. This is separate from OAuth, Application Passwords, publishing and Agent creation.</p>';
        echo '<p><strong>Current policy:</strong> ' . esc_html( $current )
            . ' · <strong>Delegated review:</strong> ' . esc_html( ! empty( $status['ready'] ) ? 'Ready' : 'Not ready' ) . '</p>';
        if ( ! empty( $status['blockers'] ) && 'human_only' !== $current ) {
            echo '<p><strong>Next requirements:</strong> '
                . esc_html( implode( ' · ', array_map( 'sanitize_key', $status['blockers'] ) ) ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'mad4b_unified_agent_review_policy' );
        echo '<input type="hidden" name="action" value="mad4b_unified_agent_review_policy">';
        echo '<label for="mad4b-review-choice">Review policy</label> <select id="mad4b-review-choice" name="review_mode">';
        foreach ( array(
            'human_only' => 'Human review',
            'human_and_ai' => 'Human + AI review',
            'ai_only' => 'AI-only review — final Agent decisions with evidence',
        ) as $mode => $label ) {
            echo '<option value="' . esc_attr( $mode ) . '"' . selected( $current, $mode, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select><p><label><input type="checkbox" name="confirm_review_delegation" value="1"> I explicitly approve delegated AI review for the canonical Staging Site Profile Agent.</label></p>';
        echo '<p><small>Approval requires authenticated OAuth Bearer, exact Staging review grant, current source hash and revision, complete content and classification evidence. AI-only can approve, request changes or reject; it never silently changes classification or publishes.</small></p>';
        submit_button( 'Save Review Policy', 'secondary', 'submit', false );
        echo '</form>';
    }

    public static function render() {
        if ( ! self::allowed() ) return;
        $agents = self::available_agents();
        $receipt = self::receipt();
        $record = self::credential_record();
        $env = self::environment();
        $ready = self::site_ready();
        $app = self::credential_available();
        $oauth = MAD4B_SCP_ChatGPT_Connection_Admin_UI::status();
        // Restore the saved UI choices only for this exact site, user and environment.
        $receipt_current = ! empty( $receipt['site_fingerprint'] )
            && is_string( $receipt['site_fingerprint'] )
            && hash_equals( hash( 'sha256', self::site_id() . '|' . home_url( '/' ) ), $receipt['site_fingerprint'] )
            && get_current_user_id() === (int) ( $receipt['wp_user_id'] ?? 0 )
            && $env === (string) ( $receipt['environment'] ?? '' );
        $saved_agent = $receipt_current ? (string) ( $receipt['agent_public_id'] ?? '' ) : '';
        $saved_method = $receipt_current && in_array( (string) ( $receipt['authentication'] ?? '' ),
            array( 'oauth', 'application_password', 'both' ), true ) ? (string) $receipt['authentication'] : 'oauth';
        echo '<section class="card" style="max-width:1080px;padding:18px 22px;margin:18px 0 24px">';
        echo '<h2>Connect AI Agent <small style="font-weight:400">— MAD4B Unified Connection Setup</small></h2>';
        echo '<p>Pick an existing Agent or create one when you confirm. Authentication and site policies are evaluated for this runtime; no UUID or OAuth keys to enter.</p>';
        if ( $receipt ) {
            echo '<div class="notice notice-info inline"><p><strong>Connection setup saved:</strong> '
                . esc_html( $receipt['agent_label'] ?? '' ) . ' · ' . esc_html( $receipt['authentication'] ?? '' )
                . ' · ' . esc_html( $receipt['environment'] ?? '' )
                . '. OAuth is only ready for external consent until ChatGPT completes authorization. No live remote session is certified by this receipt.</p></div>';
        }
        echo '<h3>Connection health</h3><ol>';
        foreach ( self::health() as $stage => $message ) {
            echo '<li><strong>' . esc_html( $stage ) . ':</strong> ' . esc_html( $message ) . '</li>';
        }
        echo '</ol>';
        echo '<p><strong>Detected environment:</strong> ' . esc_html( $env )
            . ' · <strong>Site identity:</strong> ' . ( $ready ? 'enrolled' : 'needs enrollment' )
            . ' · <strong>OAuth:</strong> ' . ( ! empty( $oauth['ready_for_chatgpt_draft'] ) ? 'ready for consent' : 'needs setup' )
            . ' · <strong>Application Password:</strong> ' . ( $record ? 'stored outside web root' : ( $app ? 'available on confirmation' : 'external Vault not ready' ) ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'mad4b_unified_agent_activate' );
        echo '<input type="hidden" name="action" value="mad4b_unified_agent_activate">';
        echo '<p><label for="mad4b-agent-choice"><strong>1. Agent identity</strong></label><br>';
        echo '<select id="mad4b-agent-choice" name="agent" style="min-width:300px">';
        foreach ( $agents as $agent ) {
            echo '<option value="' . esc_attr( $agent['public_id'] ) . '"'
                . selected( $saved_agent, (string) $agent['public_id'], false )
                . '>' . esc_html( $agent['label'] ) . ' (' . esc_html( $agent['status'] ) . ')</option>';
        }
        echo '<option value="new"' . selected( empty( $agents ), true, false ) . '>Create ChatGPT Governed Agent</option></select></p>';
        echo '<p><label for="mad4b-agent-method"><strong>2. Authentication</strong></label><br>';
        echo '<select name="auth_method" id="mad4b-agent-method">';
        echo '<option value="oauth"' . selected( $saved_method, 'oauth', false ) . '>OAuth 2.0 — recommended</option>';
        echo '<option value="application_password"' . selected( $saved_method, 'application_password', false ) . disabled( ! $app || (bool) $record, true, false ) . '>Application Password — trusted integration (secure Vault)</option>';
        echo '<option value="both"' . selected( $saved_method, 'both', false ) . disabled( ! $app || (bool) $record, true, false ) . '>Both — independent credentials</option></select></p>';
        echo '<p><strong>3. Runtime permissions</strong> — automatically detect read abilities; never grant write, production or breakglass permissions in this wizard. Existing execution policies remain authoritative.</p>';
        echo '<p><label><input type="checkbox" name="approve_connection" value="1" required> I approve connecting this Agent on the detected site and environment.</label></p>';
        echo '<p><label><input type="checkbox" name="approve_password" value="1"> I explicitly approve creating my own WordPress Application Password in the configured external Vault (only if selected above).</label></p>';
        echo '<p><small>Agent and authentication fields display the previously saved selections. Consent checkboxes intentionally reset after submission; selecting or saving these fields does not grant Write authority.</small></p>';
        submit_button( 'Connect & Activate', 'primary', 'submit', false, $ready ? array() : array( 'disabled' => 'disabled' ) );
        echo '</form>';
        if ( $record ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px">';
            wp_nonce_field( 'mad4b_unified_agent_revoke' );
            echo '<input type="hidden" name="action" value="mad4b_unified_agent_revoke">';
            submit_button( 'Revoke stored Application Password', 'secondary', 'submit', false );
            echo '</form>';
        }
        echo '<p><small>4. Functional test: verify WordPress site identity and OAuth readiness above, then complete external ChatGPT OAuth consent. A connection receipt is not a live handshake result. Credential rotation = revoke and explicitly issue again.</small></p>';
        self::render_review_policy();
        echo '</section>';
    }
}
