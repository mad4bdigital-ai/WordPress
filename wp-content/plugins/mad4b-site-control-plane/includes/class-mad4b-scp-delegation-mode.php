<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Selects the MCP principal model without elevating WordPress or agent rights.
 *
 * Default: verified WordPress user delegation. The independent NHI path stays
 * available for autonomous agents, Developer tools and explicit site selection.
 * This class is a restrictive authorization layer, not an approval/grant issuer.
 */
final class MAD4B_SCP_Delegation_Mode {
    const CONTRACT = 'mad4b.mcp-principal-mode.v1';
    const OPTION = 'mad4b_mcp_principal_mode';
    const PAGE_SLUG = 'mad4b-mcp-principal-mode';
    const DELEGATED = 'delegated_user';
    const INDEPENDENT = 'independent_nhi';

    public static function boot() {
        if ( ! function_exists( 'add_action' ) ) return;
        // Queue through the native parent-order and permission registry.
        if ( class_exists( 'MAD4B_SCP_Admin_Route_Registry' ) ) {
            MAD4B_SCP_Admin_Route_Registry::register( self::PAGE_SLUG, 'manage_options' );
            MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'menu' ) );
        }
        add_action( 'admin_post_mad4b_mcp_principal_mode_save', array( __CLASS__, 'save' ) );
    }

    public static function selected_mode() {
        $value = function_exists( 'get_option' ) ? get_option( self::OPTION, self::DELEGATED ) : self::DELEGATED;
        // Never treat corrupt or unknown configuration as a delegation grant.
        return in_array( $value, array( self::DELEGATED, self::INDEPENDENT ), true )
            ? $value : self::INDEPENDENT;
    }

    public static function mode_for_identity( $identity ) {
        if ( self::INDEPENDENT === self::selected_mode() || ! is_array( $identity ) ) return self::INDEPENDENT;
        // Autonomous agents and Developer identities retain independent NHI.
        if ( in_array( $identity['subject_type'] ?? '', array( 'oauth', 'wp_app_password' ), true ) )
            return self::DELEGATED;
        // Classify an authenticated local WP session independently of site
        // enrollment. A missing profile must not reclassify that user as an
        // independent NHI or skip delegated capability checks.
        // Actual execution still uses verified_wordpress_user().
        return self::observe_wordpress_user( $identity ) ? self::DELEGATED : self::INDEPENDENT;
    }

    /**
     * Accept ONLY an already verified OAuth-to-user mapping or a WordPress
     * authenticated application-password event. Never infer authority from a
     * user ID, OAuth JWT text, CLI identity, arbitrary REST headers or a role.
     */
    public static function authenticated_user( $identity ) {
        if ( self::DELEGATED !== self::mode_for_identity( $identity )
            || ( $identity['authenticated'] ?? null ) !== true ) return null;
        if ( ! is_string( $identity['subject_fingerprint'] ?? null )
            || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $identity['subject_fingerprint'] ) ) return null;
        $id = isset( $identity['wp_user_id'] ) ? absint( $identity['wp_user_id'] ) : 0;
        if ( $id < 1 || $id !== get_current_user_id()
            || ! class_exists( 'MAD4B_SCP_Policy' )
            || true !== MAD4B_SCP_Policy::can_connect_user( $id ) ) return null;

        $is_oauth = 'oauth' === ( $identity['subject_type'] ?? '' )
            && 'oauth2_bearer' === ( $identity['auth_method'] ?? '' )
            && 'mcp' === ( $identity['origin'] ?? '' );
        if ( $is_oauth ) {
            if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' )
                || true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
                || true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'mad4b:read' )
                || ! class_exists( 'MAD4B_SCP_OAuth_Subject_User_Bridge' ) ) return null;
            $mapped = MAD4B_SCP_OAuth_Subject_User_Bridge::mapped_context();
            if ( ! is_array( $mapped )
                || ( $mapped['authenticated'] ?? null ) !== true
                || $id !== (int) ( $mapped['wp_user_id'] ?? 0 )
                || ! is_string( $mapped['subject_fingerprint'] ?? null )
                || ! hash_equals( $mapped['subject_fingerprint'],
                    (string) ( $identity['subject_fingerprint'] ?? '' ) ) ) return null;
            if ( ! is_array( $identity['token_scopes'] ?? null )
                || ! in_array( 'mad4b:read', $identity['token_scopes'], true ) ) return null;
        } elseif ( 'wp_app_password' === ( $identity['subject_type'] ?? '' )
            && 'wp_application_password' === ( $identity['auth_method'] ?? '' )
            && 'wordpress_application_password' === ( $identity['origin'] ?? '' ) ) {
            if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST
                || ( ! is_ssl() && ( ! function_exists( 'wp_get_environment_type' )
                    || 'local' !== wp_get_environment_type() ) )
                || ! class_exists( 'MAD4B_SCP_Application_Password_Agent_Bridge' )
                || ! method_exists( 'MAD4B_SCP_Application_Password_Agent_Bridge', 'verified_context' ) ) return null;
            $verified = MAD4B_SCP_Application_Password_Agent_Bridge::verified_context();
            if ( ! is_array( $verified )
                || $id !== (int) ( $verified['wp_user_id'] ?? 0 )
                || ! is_string( $verified['subject_fingerprint'] ?? null )
                || ! hash_equals( $verified['subject_fingerprint'],
                    (string) ( $identity['subject_fingerprint'] ?? '' ) ) ) return null;
        } else {
            return null;
        }
        return get_userdata( $id ) ?: null;
    }

    /**
     * Resolve the verified WordPress actor without an Agent Registry enrollment.
     *
     * Trust only:
     *  - a core-validated WordPress login cookie (and REST nonce when relevant),
     *  - an explicit WP-CLI --user on the authorized server,
     *  - the existing verified OAuth/App Password -> WP user mapping.
     *
     * A user ID set in PHP alone, a REST request without nonce, and an
     * unauthenticated/independent MCP subject never prove a WP principal.
     */
    public static function verified_wordpress_user( $identity = null ) {
        if ( self::INDEPENDENT === self::selected_mode() ) return null;
        if ( ! class_exists( 'MAD4B_SCP_Site_Profile' )
            || true !== MAD4B_SCP_Site_Profile::origin_enrolled() ) return null;
        return self::observe_wordpress_user( $identity );
    }

    /** Authentication observation only. Not a delegated principal grant.
     * All existing execution callers must continue using verified_wordpress_user().
     */
    private static function observe_wordpress_user( $identity = null ) {
        if ( null === $identity && class_exists( 'MAD4B_SCP_Identity_Context' ) )
            $identity = MAD4B_SCP_Identity_Context::current();
        if ( ! is_array( $identity ) ) return null;
        $id = get_current_user_id();
        if ( $id < 1 ) return null;
        $user = get_userdata( $id );
        if ( ! $user || ! user_can( $user, 'read' ) ) return null;

        $type = (string) ( $identity['subject_type'] ?? '' );
        if ( in_array( $type, array( 'oauth', 'wp_app_password' ), true ) )
            return self::authenticated_user( $identity );
        // Never reinterpret an authenticated independent Agent or a forged
        // subject field as a native WP session.
        if ( ! empty( $identity['authenticated'] ) || '' !== $type ) return null;

        if ( defined( 'WP_CLI' ) && true === WP_CLI
            && class_exists( 'WP_CLI' )
            && ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) ) {
            $selected = (string) WP_CLI::get_config( 'user' );
            if ( '' === $selected ) return null;
            if ( ctype_digit( $selected ) && (int) $selected === (int) $id ) return $user;
            $by_login = get_user_by( 'login', $selected );
            return $by_login && (int) $by_login->ID === (int) $id ? $user : null;
        }

        // WordPress itself validates the signed auth cookie and session.
        // Setting wp_set_current_user() is not authentication.
        // A WP_Error or numeric string from a cookie verifier is not a
        // WordPress authenticated principal. Core returns an integer ID.
        $cookie_user = function_exists( 'wp_validate_auth_cookie' )
            ? wp_validate_auth_cookie( '', 'logged_in' ) : false;
        if ( ! is_int( $cookie_user ) || $cookie_user !== $id ) return null;
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            $nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) && is_string( $_SERVER['HTTP_X_WP_NONCE'] )
                ? $_SERVER['HTTP_X_WP_NONCE'] : '';
            $verified_nonce = function_exists( 'wp_verify_nonce' )
                ? wp_verify_nonce( $nonce, 'wp_rest' ) : false;
            if ( ! in_array( $verified_nonce, array( 1, 2 ), true ) ) return null;
        }
        return $user;
    }

    /**
     * First-party WordPress abilities that already enforce their own native
     * capability, schema, target, and provider constraints. This whitelist
     * excludes raw SQL, host commands, filesystem editing, secrets, release
     * control and breakglass operations.
     */
    /**
     * One reviewed authority declaration, with independent execution lanes.
     * Membership is structural, never an authorization result. Provider
     * registration alone cannot expand the native principal execution set.
     */
    public static function native_principal_contracts() {
        $contracts = array();
        foreach ( array(
            'mad4b/content-job-create',
            'mad4b/content-job-transition',
            'mad4b/content-job-cancel',
            'mad4b/control-research-to-hub',
            'mad4b/control-workflow-resume',
            'mad4b/control-workflow-baseline',
            'mad4b/hub-canonical-release',
            'mad4b/hub-executor-configure',
            'mad4b/hub-executor-select',
            'mad4b/hub-executor-dispatch',
            'mad4b/hub-executor-submit-keywords',
            'mad4b/hub-jetengine-consumer-configure',
            'mad4b/hub-jetengine-consumer-activate',
        ) as $name ) $contracts[$name] = array( 'execution_boundary' => true, 'reversible_journal' => false );
        foreach ( array(
            'mad4b/content-create-post',
            'mad4b/taxonomy-create-term',
            'mad4b/taxonomy-set-object-terms',
            'jetengine/update-existing-query',
        ) as $name ) $contracts[$name] = array( 'execution_boundary' => false, 'reversible_journal' => true );
        foreach ( array(
            'seo/update-meta',
            'media/update-metadata',
            'media/set-featured',
        ) as $name ) $contracts[$name] = array( 'execution_boundary' => true, 'reversible_journal' => true );
        return $contracts;
    }

    public static function native_write_abilities() {
        return self::native_principal_abilities_for_lane( 'execution_boundary' );
    }

    public static function native_principal_abilities_for_lane( $lane ) {
        if ( ! in_array( $lane, array( 'execution_boundary', 'reversible_journal' ), true ) ) return array();
        $names = array();
        foreach ( self::native_principal_contracts() as $name => $contract ) {
            if ( true === ( $contract[$lane] ?? null ) ) $names[] = $name;
        }
        return $names;
    }

    /**
     * An NHI agent referenced by the same OAuth subject must not silently act
     * on behalf of a DIFFERENT WordPress user in default delegation mode.
     * Unbound/foreign agents can still use the explicit independent NHI mode.
     */
    public static function agent_matches_user( $identity, $agent ) {
        if ( self::INDEPENDENT === self::mode_for_identity( $identity ) ) return true;
        $user = self::verified_wordpress_user( $identity );
        return $user && is_array( $agent )
            && (int) ( $agent['wp_user_id'] ?? 0 ) === (int) $user->ID;
    }


    /**
     * A verified user's governed execution principal.
     *
     * This is NOT an autonomous NHI authorization mode: the actor is owned by
     * the exact enrolled WP user; its grants are restricted to draft-content
     * creation / wrapper dispatch and remain subordinate to WordPress caps,
     * transport scope, exact tickets, rights, context and budget checks.
     *
     * Provision only on a verified authenticated *write attempt*, never on
     * status/read/CLI/anonymous requests. Never re-enable a revoked agent or
     * subject, or rebind a subject owned by another agent.
     */
    public static function content_actor_provisioning_allowed( $environment, $gate ) {
        if ( ! in_array( $environment, array( 'local', 'development', 'staging', 'production' ), true )
            || ! is_array( $gate ) || true !== ( $gate['effective'] ?? null )
            || $environment !== ( $gate['environment'] ?? null )
            || true !== ( $gate['site_profile_configured'] ?? null )
            || true !== ( $gate['site_profile_governed_write_ready'] ?? null )
            || false !== ( $gate['explicit_kill_switch'] ?? null ) ) return false;
        // The existing explicit Production automatic policy is the opt-in.
        // Manual or disabled Production must never provision new principals.
        if ( 'production' === $environment )
            return true === ( $gate['production_mutation_enabled'] ?? null )
                && true === ( $gate['production_auto_enable'] ?? null );
        return true;
    }

    public static function ensure_content_actor( $identity, $validated_prepared_dispatch = false ) {
        if ( self::DELEGATED !== self::mode_for_identity( $identity ) )
            return new WP_Error( 'mad4b_delegation_mode_invalid', 'Delegation actor only applies to verified user mode.' );
        $user = self::authenticated_user( $identity );
        if ( ! $user || ! user_can( $user, 'edit_posts' ) )
            return new WP_Error( 'mad4b_delegation_content_cap_denied', 'Delegating user cannot create content.' );
        if ( ! class_exists( 'MAD4B_SCP_Agent_Registry' )
            || ! class_exists( 'MAD4B_SCP_Schema' )
            || true !== MAD4B_SCP_Schema::is_ready() )
            return new WP_Error( 'mad4b_delegation_registry_unavailable', 'Delegation registry is unavailable.' );
        $gate = class_exists( 'MAD4B_SCP_Policy' )
            ? MAD4B_SCP_Policy::mutation_gate_status() : array();
        if ( ! is_array( $gate ) || ( $gate['effective'] ?? null ) !== true )
            return new WP_Error( 'mad4b_delegation_site_write_disabled', 'Site governance has not enabled write authority.' );

        $type = (string) ( $identity['subject_type'] ?? '' );
        $fingerprint = (string) ( $identity['subject_fingerprint'] ?? '' );
        if ( ! in_array( $type, array( 'oauth', 'wp_app_password' ), true )
            || ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) )
            return new WP_Error( 'mad4b_delegation_subject_invalid', 'Verified subject fingerprint is required.' );

        // Explicit bearer write authorization; read-only OAuth sessions must
        // never be promoted into managed principals simply by calling a tool.
        if ( 'oauth' === $type && true !== $validated_prepared_dispatch ) {
            if ( true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'mad4b:write' )
                && true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'server:mad4b-write' )
                && true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'ability:mad4b/content-apply-bundle' ) )
                return new WP_Error( 'mad4b_delegation_write_scope_required', 'Direct delegation requires an explicitly verified write scope.' );
        }
        // ChatGPT's existing mad4b:read bearer can access ONLY the
        // independently verified prepared-write dispatcher. The dispatcher
        // must validate the signed preparation, exact schema, requested
        // draft target and one-time approval ticket before setting this flag.
        // Its target is still governed by the existing scope and approval
        // checks in central authorization; this flag grants no write itself.
        if ( true === $validated_prepared_dispatch && 'oauth' === $type
            && true !== MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( 'mad4b:read' ) )
            return new WP_Error( 'mad4b_delegation_dispatch_scope_denied', 'Signed prepared dispatch requires an authenticated read-scoped bearer.' );

        $existing_subject = MAD4B_SCP_Agent_Registry::subject_binding( $type, $fingerprint );
        if ( is_wp_error( $existing_subject ) ) return $existing_subject;
        // The original Agent Registry reports null for an unbound subject.
        // An unexpected result (false, scalar, object) is not evidence that
        // a previously revoked or foreign subject may be re-enrolled.
        if ( null !== $existing_subject && ! is_array( $existing_subject ) )
            return new WP_Error( 'mad4b_delegation_subject_binding_unverified',
                'Original subject binding readback is unavailable; no automatic Agent enrollment.' );
        if ( is_array( $existing_subject ) ) {
            if ( 'enabled' !== (string) ( $existing_subject['status'] ?? '' ) )
                return new WP_Error( 'mad4b_delegation_subject_revoked', 'A revoked subject cannot be automatically re-enabled.' );
            $prior = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
            if ( is_wp_error( $prior ) ) return $prior;
            if ( ! self::agent_matches_user( $identity, $prior ) )
                return new WP_Error( 'mad4b_delegation_subject_owner_mismatch', 'An existing subject belongs to a different WordPress principal.' );
            return $prior;
        }

        $environment = class_exists( 'MAD4B_SCP_Environment' )
            ? sanitize_key( (string) MAD4B_SCP_Environment::effective() )
            : ( function_exists( 'wp_get_environment_type' )
                ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
        // Use the effective site policy rather than a Staging-only route.
        // Identity, subject revocation, exact grants and write scope remain
        // independently enforced by the surrounding execution path.
        if ( ! self::content_actor_provisioning_allowed( $environment, $gate ) )
            return new WP_Error( 'mad4b_delegation_provision_environment_denied', 'Effective site policy does not permit automatic delegated content enrollment.' );

        // Resolve every required mount before creating or modifying a principal.
        // A missing second mount must not leave a disabled orphan or partial grants.
        $needed = array( 'mad4b-content', 'mad4b-write' );
        foreach ( $needed as $server ) {
            if ( ! class_exists( 'MAD4B_SCP_Servers' )
                || 'core' !== MAD4B_SCP_Servers::provider_for_ability( $server, 'mad4b/content-apply-bundle' ) )
                return new WP_Error( 'mad4b_delegation_mount_unavailable', 'Delegated content ability is not mounted on the requested server.' );
        }

        $slug = 'mad4b-delegated-user-' . (int) $user->ID;
        $actor = MAD4B_SCP_Agent_Registry::get_agent_by_slug( $slug );
        $new_actor = false;
        if ( ! $actor ) {
            $actor = MAD4B_SCP_Agent_Registry::create_agent( array(
                'slug' => $slug, 'label' => 'Verified delegated WordPress content principal',
                'status' => 'disabled', 'environment' => $environment, 'wp_user_id' => (int) $user->ID,
            ) );
            if ( is_wp_error( $actor ) ) return $actor;
            $new_actor = true;
        }
        if ( ! is_array( $actor ) || (int) ( $actor['wp_user_id'] ?? 0 ) !== (int) $user->ID
            || (string) ( $actor['environment'] ?? '' ) !== $environment )
            return new WP_Error( 'mad4b_delegation_actor_owner_mismatch', 'Managed delegated principal belongs to another user or environment.' );
        if ( ! $new_actor && 'enabled' !== (string) ( $actor['status'] ?? '' ) )
            return new WP_Error( 'mad4b_delegation_actor_revoked', 'Disabled delegated principal requires explicit operator reactivation.' );

        // Only a reviewed, site-mounted exact content ability. Do not grant
        // arbitrary admin, filesystem, plugin, Developer or publication tools.
        foreach ( $needed as $server ) {
            // Recheck immediately before grant mutation in case the mount changed.
            if ( 'core' !== MAD4B_SCP_Servers::provider_for_ability( $server, 'mad4b/content-apply-bundle' ) )
                return new WP_Error( 'mad4b_delegation_mount_unavailable', 'Delegated content ability is not mounted on the requested server.' );
            $present = MAD4B_SCP_Agent_Registry::grants_for_agent( $actor['id'], $server );
            $found = false;
            foreach ( $present as $g ) {
                if ( 'mad4b/content-apply-bundle' === (string) $g['ability_name']
                    && 'core' === (string) $g['provider']
                    && in_array( (string) $g['environment'], array( $environment, 'all' ), true ) ) {
                    if ( 'deny' === (string) $g['effect'] )
                        return new WP_Error( 'mad4b_delegation_explicit_deny', 'An explicit policy deny prevents delegated content operation.' );
                    $found = true;
                }
            }
            if ( ! $found && ! $new_actor )
                return new WP_Error( 'mad4b_delegation_grant_revoked', 'An existing principal requires explicit operator re-grant; automatic repair is denied.' );
            if ( ! $found ) {
                $grant = MAD4B_SCP_Agent_Registry::grant_ability(
                    (string) $actor['public_id'], $server, 'mad4b/content-apply-bundle',
                    'core', array(), 'allow', $environment );
                if ( is_wp_error( $grant ) ) return $grant;
            }
        }

        if ( $new_actor ) {
            $activated = MAD4B_SCP_Agent_Registry::update_agent(
                (string) $actor['public_id'], array( 'status' => 'enabled' ), (int) $actor['revision'] );
            if ( is_wp_error( $activated ) ) return $activated;
            $actor = $activated;
        }
        $bound = MAD4B_SCP_Agent_Registry::bind_subject(
            (string) $actor['public_id'], $type, $fingerprint, 'verified delegated WP user' );
        if ( is_wp_error( $bound ) ) return $bound;
        $resolved = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
        if ( is_wp_error( $resolved ) ) return $resolved;
        return self::agent_matches_user( $identity, $resolved )
            ? $resolved : new WP_Error( 'mad4b_delegation_final_identity_mismatch', 'Delegated user binding did not converge.' );
    }

    /** Mandatory *upper bound* for delegated work, even when NHI grants exist. */
    public static function principal_allowed( $identity ) {
        if ( self::INDEPENDENT === self::mode_for_identity( $identity ) ) return true;
        $user = self::authenticated_user( $identity );
        return $user && ( user_can( $user, 'edit_posts' )
            || user_can( $user, 'manage_options' ) || user_can( $user, 'upload_files' ) );
    }

    /**
     * Enforce the user's live WP capabilities in addition to all existing
     * exact agent grants, OAuth scopes, ticket, tenant, budget and write gates.
     * Missing/unsupported content input does not turn into broad administrator
     * authority. WordPress post meta capabilities remain authoritative.
     */
    public static function authorize_ability( $identity, $ability_name, $input ) {
        if ( self::INDEPENDENT === self::mode_for_identity( $identity ) ) return true;
        return self::authorize_delegated_ability( $identity, $ability_name, $input );
    }

    /**
     * A caller that selected the WordPress principal must reverify that
     * principal, not silently switch to the independent lane. This checks
     * capabilities only; the original mutation/provider guards still apply.
     */
    public static function authorize_delegated_ability( $identity, $ability_name, $input ) {
        $user = self::verified_wordpress_user( $identity );
        if ( ! $user ) return new WP_Error( 'mad4b_delegation_identity_unverified',
            'An authenticated, enrolled WordPress user must be verified for the delegated MCP request.' );
        $ability_name = (string) $ability_name;
        $input = is_array( $input ) ? $input : array();

        if ( in_array( $ability_name,
            array( 'mad4b/content-create-post', 'mad4b/taxonomy-create-term',
                'mad4b/taxonomy-set-object-terms' ), true ) ) {
            if ( ! user_can( $user, 'manage_options' ) )
                return new WP_Error( 'mad4b_adapter_wp_admin_denied', 'WordPress administrator permission required.' );
            if ( 'mad4b/content-create-post' === $ability_name ) {
                $type = sanitize_key( (string) ( $input['post_type'] ?? '' ) );
                $post_type = $type ? get_post_type_object( $type ) : null;
                $status = sanitize_key( (string) ( $input['post_status'] ?? 'draft' ) );
                if ( ! $post_type || ! in_array( $status, array( 'draft', 'pending' ), true )
                    || ! user_can( $user, $post_type->cap->create_posts ?? $post_type->cap->edit_posts )
                    || ( isset( $input['post_author'] ) && (int) $input['post_author'] !== (int) $user->ID ) )
                    return new WP_Error( 'mad4b_adapter_native_draft_denied', 'Only authorized WordPress draft creation is supported.' );
            } elseif ( 'mad4b/taxonomy-create-term' === $ability_name ) {
                $tax = get_taxonomy( sanitize_key( (string) ( $input['taxonomy'] ?? '' ) ) );
                if ( ! $tax || ! user_can( $user, $tax->cap->manage_terms ) )
                    return new WP_Error( 'mad4b_adapter_native_tax_denied', 'WordPress taxonomy management denied.' );
            } else {
                $id = absint( $input['object_id'] ?? 0 );
                $tax = get_taxonomy( sanitize_key( (string) ( $input['taxonomy'] ?? '' ) ) );
                if ( ! $id || ! $tax || ! user_can( $user, 'edit_post', $id )
                    || ! user_can( $user, $tax->cap->assign_terms ) )
                    return new WP_Error( 'mad4b_adapter_native_assign_denied', 'WordPress taxonomy assignment denied.' );
            }
            return true;
        }

        // Query Builder already requires manage_options. Journal ownership
        // inherits that same administrator capability, not new role grants.
        if ( 'jetengine/update-existing-query' === $ability_name )
            return user_can( $user, 'manage_options' ) ? true :
                new WP_Error( 'query_update_admin_required', 'WordPress administrator permission required.' );

        // Exact native SEO/media adapter scope: real enrolled WP administrator
        // + WordPress object's own edit capability + native reversible journal.
        // Does not grant arbitrary provider/ContentJob mutation authority.
        if ( in_array( $ability_name, array( 'seo/update-meta', 'media/update-metadata' ), true ) ) {
            if ( ! user_can( $user, 'manage_options' ) )
                return new WP_Error( 'mad4b_native_seo_media_admin_denied', 'WordPress administrator permission required.' );
            if ( 'seo/update-meta' === $ability_name ) {
                $id = absint( $input['post_id'] ?? 0 );
                $post = $id ? get_post( $id ) : null;
                if ( ! $post || in_array( $post->post_type, array( 'attachment', 'revision' ), true )
                    || ! user_can( $user, 'edit_post', $id ) )
                    return new WP_Error( 'mad4b_native_seo_post_denied', 'SEO metadata target requires exact post edit permission.' );
                if ( ! is_array( $input['fields'] ?? null ) || ! count( $input['fields'] ) )
                    return new WP_Error( 'mad4b_native_seo_fields_required', 'An explicit SEO field patch is required.' );
            } else {
                $id = absint( $input['attachment_id'] ?? 0 );
                if ( ! $id || 'attachment' !== get_post_type( $id )
                    || ! user_can( $user, 'edit_post', $id ) )
                    return new WP_Error( 'mad4b_native_media_attachment_denied', 'Media metadata target requires exact attachment edit permission.' );
                $fields = array_intersect( array_keys( $input ), array( 'title', 'caption', 'description', 'alt' ) );
                if ( ! $fields ) return new WP_Error( 'mad4b_native_media_fields_required', 'Explicit media metadata fields required.' );
                if ( in_array( 'alt', $fields, true ) && ! wp_attachment_is_image( $id ) )
                    return new WP_Error( 'mad4b_native_media_alt_image_only', 'ALT metadata requires an image attachment.' );
            }
            return true;
        }

        // First-party reversible featured-image write. The existing
        // authenticated, site-enrolled WordPress principal is permitted to
        // update ONLY an exactly specified non-media post, an accessible
        // image attachment, and the observed current thumbnail CAS value.
        // The native mutation journal and original Ability remain mandatory;
        // this does not create an NHI identity or expand REST/MCP scopes.
        if ( 'media/set-featured' === $ability_name ) {
            $postId = absint( $input['post_id'] ?? 0 );
            $attachmentId = absint( $input['attachment_id'] ?? 0 );
            $post = $postId ? get_post($postId) : null;
            if ( ! user_can($user,'manage_options') ||
                ! $post || in_array($post->post_type,
                    array('attachment','revision','nav_menu_item'),true) ||
                ! user_can($user,'edit_post',$postId) ||
                ! $attachmentId || get_post_type($attachmentId)!=='attachment' ||
                ! wp_attachment_is_image($attachmentId) ||
                ! user_can($user,'read_post',$attachmentId) )
                return new WP_Error('mad4b_native_featured_media_permission_denied',
                    'Featured media requires exact WordPress post and image permissions.');
            if ( ! array_key_exists('expected_thumbnail_id',$input) ||
                (int)$input['expected_thumbnail_id']!==(int)get_post_thumbnail_id($postId) )
                return new WP_Error('mad4b_native_featured_media_cas_denied',
                    'Featured image changed since the native WordPress readback.');
            return true;
        }

        // ContentJob is a site/brand-scoped WordPress aggregate: its writer,
        // immutable event log, CAS transition and audit remain authoritative.
        // A real WP administrator with edit_posts needs no NHI alias.
        if ( in_array( $ability_name, array(
            'mad4b/content-job-create',
            'mad4b/content-job-transition',
            'mad4b/content-job-cancel',
        ), true ) ) {
            return user_can( $user, 'edit_posts' ) && user_can( $user, 'manage_options' )
                ? true : new WP_Error( 'mad4b_delegation_content_job_cap_denied',
                    'The authenticated WordPress user lacks ContentJob capability.' );
        }

        if ( in_array( $ability_name, array( 'mad4b/control-research-to-hub', 'mad4b/control-workflow-resume', 'mad4b/control-workflow-baseline', 'mad4b/hub-canonical-release', 'mad4b/hub-executor-configure', 'mad4b/hub-executor-select', 'mad4b/hub-executor-dispatch', 'mad4b/hub-executor-submit-keywords' ), true ) ) {
            return user_can( $user, 'manage_options' ) && user_can( $user, 'edit_posts' )
                && class_exists( 'MAD4B_Content_Hub' ) && MAD4B_Content_Hub::permission()
                ? true : new WP_Error( 'mad4b_control_hub_wordpress_cap_denied',
                    'Only a verified central WordPress administrator may launch Hub ingestion.' );
        }

        if ( in_array( $ability_name, array(
            'mad4b/hub-jetengine-consumer-configure',
            'mad4b/hub-jetengine-consumer-activate',
        ), true ) ) {
            return user_can( $user, 'manage_options' )
                && class_exists( 'MAD4B_Hub_JetEngine_Consumer_Runtime' )
                && MAD4B_Hub_JetEngine_Consumer_Runtime::operator()
                ? true : new WP_Error( 'mad4b_hub_jetengine_wordpress_cap_denied',
                    'Only the verified central WordPress administrator can manage JetEngine Consumers.' );
        }

        if ( 'mad4b/content-apply-bundle' === $ability_name ) {
            $type = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : '';
            $post_type = $type ? get_post_type_object( $type ) : null;
            $post = isset( $input['post'] ) && is_array( $input['post'] )
                ? $input['post'] : array();
            $status = sanitize_key( (string) ( $post['post_status'] ?? 'draft' ) );
            if ( ! $post_type || ! in_array( $status, array( 'draft', 'pending', 'auto-draft' ), true ) )
                return new WP_Error( 'mad4b_delegation_draft_only',
                    'Delegated content bundles are draft/pending-only and require an exact registered post type.' );
            $mode = sanitize_key( (string) ( $input['mode'] ?? 'create' ) );
            if ( 'create' === $mode ) {
                $cap = $post_type->cap->create_posts ?? $post_type->cap->edit_posts;
                if ( ! user_can( $user, $cap ) || ! empty( $input['post_id'] ) )
                    return new WP_Error( 'mad4b_delegation_draft_create_denied',
                        'Delegating user cannot create a draft for this post type.' );
            } elseif ( 'update' === $mode ) {
                $id = absint( $input['post_id'] ?? 0 );
                $target = $id ? get_post( $id ) : null;
                if ( ! $target || $target->post_type !== $type
                    || in_array( $target->post_status, array( 'publish', 'private' ), true )
                    || ! user_can( $user, 'edit_post', $id ) )
                    return new WP_Error( 'mad4b_delegation_draft_edit_denied',
                        'Delegating user cannot update the exact draft target.' );
            } else {
                return new WP_Error( 'mad4b_delegation_mode_denied', 'Unsupported draft operation.' );
            }
            if ( ! empty( $post['post_author'] ) && (int) $post['post_author'] !== (int) $user->ID
                && ! user_can( $user, $post_type->cap->edit_others_posts ) )
                return new WP_Error( 'mad4b_delegation_author_denied', 'Delegating user cannot assign another author.' );
            return true;
        }

        if ( 'mad4b/content-update-post' === $ability_name ) {
            $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
            if ( $id < 1 || ! get_post( $id ) || ! user_can( $user, 'edit_post', $id ) )
                return new WP_Error( 'mad4b_delegation_post_edit_denied', 'Delegating user cannot edit the exact post.' );
            if ( isset( $input['post_status'] ) && 'publish' === $input['post_status'] ) {
                $post = get_post( $id );
                $type = get_post_type_object( $post->post_type );
                if ( ! $type || ! user_can( $user, $type->cap->publish_posts ) )
                    return new WP_Error( 'mad4b_delegation_publish_denied', 'Delegating user cannot publish this post type.' );
            }
            return true;
        }

        if ( 'mad4b/content-create-post' === $ability_name ) {
            $type = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'post';
            $post_type = get_post_type_object( $type );
            if ( ! $post_type || ! user_can( $user, $post_type->cap->edit_posts ) )
                return new WP_Error( 'mad4b_delegation_create_denied', 'Delegating user cannot create the requested post type.' );
            if ( 'publish' === ( $input['post_status'] ?? '' ) && ! user_can( $user, $post_type->cap->publish_posts ) )
                return new WP_Error( 'mad4b_delegation_publish_denied', 'Delegating user cannot publish this post type.' );
            return true;
        }

        if ( 'mad4b/write-execute' === $ability_name || 'mad4b/approval-plan' === $ability_name ) {
            if ( empty( $input['ability'] ) || ! is_string( $input['ability'] )
                || ! isset( $input['input'] ) || ! is_array( $input['input'] )
                || in_array( $input['ability'], array( 'mad4b/write-execute', 'mad4b/approval-plan' ), true ) )
                return new WP_Error( 'mad4b_delegation_nested_target_invalid',
                    'A bounded, non-recursive target is required for delegated write planning.' );
            return self::authorize_delegated_ability( $identity, $input['ability'], $input['input'] );
        }

        if ( in_array( $ability_name, array( 'mad4b/plugin-activate', 'mad4b/plugin-deactivate' ), true ) ) {
            $cap = 'activate_plugins';
        } elseif ( false !== strpos( $ability_name, 'media-upload' ) ) {
            $cap = 'upload_files';
        } else {
            // Default WordPress-user inheritance applies to every REGISTERED
            // MAD4B Ability, including host, SQL, developer and deployments.
            // The original Ability, environment gates and provider runtime
            // retain their own execution checks; this is principal selection,
            // not a grant to execute arbitrary system commands.
            if ( 0 !== strpos( $ability_name, 'mad4b/' )
                || ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( $ability_name ) )
                return new WP_Error( 'mad4b_delegation_ability_unregistered',
                    'WordPress principal inheritance requires a registered MAD4B Ability.' );
            $cap = 'manage_options';
            if ( false !== strpos( $ability_name, 'breakglass-shell' )
                || false !== strpos( $ability_name, 'developer-breakglass-' ) )
                if ( ! MAD4B_SCP_Policy::can_developer_breakglass() )
                    return new WP_Error( 'mad4b_delegation_developer_gate_denied',
                        'Developer breakglass runtime is not enabled for this WordPress site.' );
            if ( false !== strpos( $ability_name, 'sql-breakglass' )
                || false !== strpos( $ability_name, 'raw-sql' ) )
                if ( ! MAD4B_SCP_Policy::can_breakglass() )
                    return new WP_Error( 'mad4b_delegation_sql_gate_denied',
                        'Raw SQL runtime gate is not enabled for this WordPress site.' );
        }
        return user_can( $user, $cap ) ? true
            : new WP_Error( 'mad4b_delegation_capability_denied', 'Delegating user lacks the necessary WordPress capability.' );
    }

    /** Read-only local administrator projection; no actor enrollment or write grant. */
    public static function diagnostic_status() {
        if ( ! current_user_can( 'manage_options' ) )
            return new WP_Error( 'mad4b_delegation_diagnostic_denied', 'Administrator permission required.' );
        $bound = class_exists( 'MAD4B_SCP_Site_Profile', false )
            && method_exists( 'MAD4B_SCP_Site_Profile', 'origin_enrolled' )
            && true === MAD4B_SCP_Site_Profile::origin_enrolled();
        $observed = null;
        if ( class_exists( 'MAD4B_SCP_Identity_Context', false ) ) {
            $identity = MAD4B_SCP_Identity_Context::current();
            // A local WordPress session is a fact independent of the selected
            // MCP principal model. Observe only a core cookie / explicit CLI;
            // never promote this diagnostic into delegated execution authority.
            if ( is_array( $identity ) && empty( $identity['authenticated'] )
                && '' === (string) ( $identity['subject_type'] ?? '' ) )
                $observed = self::observe_wordpress_user( $identity );
        }
        return array( 'mode' => self::selected_mode(),
            'local_session_observed' => (bool) $observed,
            'site_origin_bound' => $bound,
            'delegated_execution_evaluated' => false,
            'execution_authorized' => false, 'mutation_performed' => false );
    }

    public static function menu() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        add_submenu_page( MAD4B_SCP_Admin_Navigation_Manifest::PARENT,
            'MCP Principal Mode', 'MCP Principal Mode',
            'manage_options', self::PAGE_SLUG, array( __CLASS__, 'page' ) );
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not authorized.' );
        $current = self::selected_mode();
        echo '<div class="wrap"><h1>MCP Principal Mode</h1>';
        if ( class_exists( 'MAD4B_SCP_Admin_Experience' ) ) { MAD4B_SCP_Admin_Experience::render_infra_nav( self::PAGE_SLUG ); }
        echo '<p>Default: verified WordPress-user delegation. Independent NHI remains available for autonomous agents. Both modes preserve the existing exact-grant, approval, scope, tenant and write policy gates.</p>';
        $diagnostic = self::diagnostic_status();
        if ( is_array( $diagnostic ) ) {
            echo '<p>Local WordPress session: ' . esc_html( $diagnostic['local_session_observed'] ? 'verified' : 'not observed' )
                . ' | Site origin binding: ' . esc_html( $diagnostic['site_origin_bound'] ? 'verified' : 'unavailable' )
                . ' | Diagnostic only; no execution authorization.</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'mad4b_mcp_principal_mode_save' );
        echo '<input type="hidden" name="action" value="mad4b_mcp_principal_mode_save"/>';
        foreach ( array( self::DELEGATED => 'Delegated WordPress User (default)',
            self::INDEPENDENT => 'Independent NHI (legacy)' ) as $value => $label ) {
            echo '<p><label><input type="radio" name="principal_mode" value="' . esc_attr( $value ) . '" '
                . checked( $current, $value, false ) . '/> ' . esc_html( $label ) . '</label></p>';
        }
        submit_button( 'Save Principal Mode' );
        echo '</form></div>';
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not authorized.' );
        check_admin_referer( 'mad4b_mcp_principal_mode_save' );
        $value = isset( $_POST['principal_mode'] ) && is_string( $_POST['principal_mode'] )
            ? sanitize_key( wp_unslash( $_POST['principal_mode'] ) ) : '';
        if ( ! in_array( $value, array( self::DELEGATED, self::INDEPENDENT ), true ) )
            wp_die( 'Unsupported principal mode.' );
        update_option( self::OPTION, $value, false );
        wp_safe_redirect( admin_url( 'admin.php?page=mad4b-mcp-principal-mode&updated=1' ) );
        exit;
    }
}
MAD4B_SCP_Delegation_Mode::boot();
