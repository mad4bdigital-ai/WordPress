<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Typed actors for reversible adapter operations: no synthetic Agent records. */
final class MAD4B_SCP_Mutation_Principal {
    const WP_USER = 'wordpress_user';
    const NHI = 'independent_nhi';

    /** A WP_Error / nonboolean / exception is not mutation permission. */
    private static function mutation_policy_verified() {
        if (!class_exists('MAD4B_SCP_Policy',false)) return false;
        try {
            return true === MAD4B_SCP_Policy::can_mutate();
        } catch (Throwable $error) {
            return false;
        }
    }

    /** Keep NHI identity independent of any WordPress user. */
    private static function registered_nhi( $identity ) {
        if (!is_array($identity) || ($identity['authenticated']??null)!==true
            || !is_string($identity['subject_type'] ?? null)
            || '' === $identity['subject_type']
            || !is_string($identity['subject_fingerprint'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D',$identity['subject_fingerprint'])
            || !class_exists('MAD4B_SCP_Agent_Registry',false))
            return new WP_Error('mad4b_principal_nhi_unverified',
                'Original registered non-human identity proof is required.');
        // A failed delegated-user check is not an independent principal.
        // This applies equally to mutation creation and NHI-owned undo.
        if ( in_array( $identity['subject_type'], array( 'oauth', 'wp_app_password' ), true ) ) {
            if ( ! class_exists( 'MAD4B_SCP_Delegation_Mode' )
                || ! method_exists( 'MAD4B_SCP_Delegation_Mode', 'mode_for_identity' )
                || MAD4B_SCP_Delegation_Mode::INDEPENDENT !== MAD4B_SCP_Delegation_Mode::mode_for_identity( $identity ) )
                return new WP_Error( 'mad4b_principal_delegated_identity_required',
                    'Delegated WordPress credentials cannot fall back to independent Agent authority.' );
        }
        try {
            $agent = MAD4B_SCP_Agent_Registry::resolve_agent($identity);
        } catch (Throwable $error) {
            return new WP_Error('mad4b_principal_registry_unavailable',
                'Original Agent Registry failed during identity readback.');
        }
        if (is_wp_error($agent)) return $agent;
        if (!is_array($agent) || (int)($agent['id'] ?? 0) < 1
            || 'enabled' !== ($agent['status'] ?? null))
            return new WP_Error('mad4b_principal_registry_binding_invalid',
                'An enabled existing original NHI Agent is required.');
        return $agent;
    }

    public static function allowed_native_abilities() {
        if ( ! class_exists( 'MAD4B_SCP_Delegation_Mode' )
            || ! method_exists( 'MAD4B_SCP_Delegation_Mode', 'native_principal_abilities_for_lane' ) ) return array();
        return MAD4B_SCP_Delegation_Mode::native_principal_abilities_for_lane( 'reversible_journal' );
    }

    public static function fingerprint( $site_uuid, $user_id ) {
        return hash( 'sha256', 'mad4b:wp-user:v1|' . (string) $site_uuid . '|' . (int) $user_id );
    }

    /**
     * Compare the historical native owner fingerprint without deriving a grant.
     * A matching storage record is not proof of current site enrollment, actor
     * permission, or permission to undo. No fingerprint migration is needed.
     */
    private static function owner_fingerprint_matches( array $record, $site_uuid, $user_id ) {
        return is_string( $site_uuid ) && '' !== $site_uuid && (int) $user_id > 0
            && (int) ( $record['wp_user_id'] ?? 0 ) === (int) $user_id
            && is_string( $record['subject_fingerprint'] ?? null )
            && hash_equals( self::fingerprint( $site_uuid, $user_id ), $record['subject_fingerprint'] );
    }

    public static function observe_journal_owner_continuity( array $record ) {
        $result = array(
            'contract' => 'mad4b.native-journal-owner-observation.v1',
            'state' => 'not_observed',
            'storage_owner_fingerprint_matches' => null,
            'governed_site_identity_verified' => false,
            'authorizing' => false,
            'undo_authorized' => false,
            'mutation_performed' => false,
        );
        if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' )
            || self::WP_USER !== ( $record['principal_type'] ?? null )
            || self::WP_USER !== ( $record['subject_type'] ?? null )
            || (int) ( $record['wp_user_id'] ?? 0 ) < 1
            || ! is_string( $record['subject_fingerprint'] ?? null )
            || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $record['subject_fingerprint'] )
            || ! class_exists( 'MAD4B_SCP_Restore_Epoch' ) ) return $result;
        try {
            // Read-only, fresh observation: never initialize, recover or bind.
            $epoch = MAD4B_SCP_Restore_Epoch::status( false, true );
            if ( ! is_array( $epoch ) || true !== ( $epoch['storage_continuity_observed'] ?? null )
                || ! is_string( $epoch['site_uuid'] ?? null )
                || 1 !== preg_match( '/^[a-f0-9-]{36}$/D', $epoch['site_uuid'] ) ) return $result;
            $result['storage_owner_fingerprint_matches'] = self::owner_fingerprint_matches(
                $record, $epoch['site_uuid'], (int) $record['wp_user_id'] );
            $result['governed_site_identity_verified'] = true === ( $epoch['governed_site_identity_verified'] ?? null );
            $result['state'] = $result['storage_owner_fingerprint_matches'] ? 'owner_fingerprint_matches_storage' : 'owner_fingerprint_mismatch';
            return $result;
        } catch ( Throwable $error ) { return $result; }
    }

    public static function schema_ready() {
        global $wpdb;
        if ( ! class_exists( 'MAD4B_SCP_Schema' ) ) return false;
        $tables = MAD4B_SCP_Schema::tables();
        $table = $tables['mutations'] ?? null;
        if ( ! is_string( $table ) || '' === $table ) return false;
        $rows = $wpdb->get_results( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '`', ARRAY_A );
        if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) return false;
        $fields = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! is_string( $row['Field'] ?? null )
                || '' === $row['Field'] || isset( $fields[ $row['Field'] ] ) ) return false;
            $fields[ $row['Field'] ] = $row;
        }
        return isset( $fields['principal_type'], $fields['agent_id'], $fields['wp_user_id'] )
            && 'YES' === ( $fields['agent_id']['Null'] ?? null );
    }

    public static function resolve( $identity, $ability, $input = array() ) {
        if ( ! is_array( $identity ) ) return new WP_Error( 'mad4b_principal_identity_invalid', 'Verified mutation identity is required.' );
        $user = class_exists( 'MAD4B_SCP_Delegation_Mode' )
            ? MAD4B_SCP_Delegation_Mode::verified_wordpress_user( $identity ) : null;
        if ( $user ) {
            if ( ! in_array( $ability, self::allowed_native_abilities(), true ) )
                return new WP_Error( 'mad4b_principal_native_ability_unmapped', 'This adapter has no native WordPress principal mapping.' );
            if ( ! self::mutation_policy_verified() )
                return new WP_Error( 'mad4b_principal_write_denied', 'Site mutation policy denied the WordPress actor.' );
            $cap = MAD4B_SCP_Delegation_Mode::authorize_delegated_ability( $identity, $ability, $input );
            if ( is_wp_error( $cap ) || true !== $cap )
                return is_wp_error( $cap ) ? $cap : new WP_Error( 'mad4b_principal_cap_denied', 'WordPress permission denied.' );
            if ( ! self::schema_ready() )
                return new WP_Error( 'mad4b_principal_journal_schema_unready', 'Typed mutation journal migration has not been verified.' );
            $site_uuid = MAD4B_SCP_Site_Profile::site_uuid();
            if ( '' === (string) $site_uuid )
                return new WP_Error( 'mad4b_principal_site_unbound', 'WordPress site identity is unavailable.' );
            return array(
                'principal_type' => self::WP_USER,
                'agent_id' => null,
                'wp_user_id' => (int) $user->ID,
                'subject_type' => self::WP_USER,
                'subject_fingerprint' => self::fingerprint( $site_uuid, $user->ID ),
                'actor' => array( 'principal_type' => self::WP_USER, 'wp_user_id' => (int) $user->ID ),
            );
        }
        $agent = self::registered_nhi( $identity );
        if ( is_wp_error( $agent ) ) return $agent;
        return array(
            'principal_type' => self::NHI,
            'agent_id' => (int) $agent['id'],
            'wp_user_id' => get_current_user_id(),
            'subject_type' => (string) ( $identity['subject_type'] ?? '' ),
            'subject_fingerprint' => (string) ( $identity['subject_fingerprint'] ?? '' ),
            'actor' => $agent,
        );
    }

    public static function owner_for_undo( $identity, array $record, $adapter, array $target ) {
        $type = (string) ( $record['principal_type'] ?? self::NHI );
        if ( '' === $type ) $type = self::NHI; // pre-migration rows
        if ( self::NHI === $type ) {
            $agent = self::registered_nhi( $identity );
            if ( is_wp_error( $agent ) ) return $agent;
            if ( (int) $agent['id'] !== (int) $record['agent_id']
                && ! apply_filters( 'mad4b_scp_allow_cross_agent_undo', false, $record, $agent ) )
                return new WP_Error( 'mad4b_undo_agent_denied', 'Different NHI agent cannot undo this mutation.' );
            return array(
                'principal_type' => self::NHI, 'agent_id' => (int) $agent['id'],
                'wp_user_id' => get_current_user_id(),
                'subject_type' => (string) ( $identity['subject_type'] ?? '' ),
                'subject_fingerprint' => (string) ( $identity['subject_fingerprint'] ?? '' ),
                'actor' => $agent,
            );
        }
        if ( self::WP_USER !== $type ) return new WP_Error( 'mad4b_undo_principal_unknown', 'Unknown recorded principal.' );
        $ability = (string) ( $record['ability_name'] ?? '' );
        if ( ! in_array( $ability, self::allowed_native_abilities(), true ) )
            return new WP_Error( 'mad4b_undo_native_ability_unmapped', 'Native undo is not enabled for this adapter.' );
        $user = MAD4B_SCP_Delegation_Mode::verified_wordpress_user( $identity );
        if ( ! $user || (int) $record['wp_user_id'] !== (int) $user->ID )
            return new WP_Error( 'mad4b_undo_wordpress_owner_denied', 'Only the authenticated original WordPress user may undo this write.' );
        $site_uuid = MAD4B_SCP_Site_Profile::site_uuid();
        $expected = self::fingerprint( $site_uuid, $user->ID );
        if ( ! self::owner_fingerprint_matches( $record, $site_uuid, $user->ID ) )
            return new WP_Error( 'mad4b_undo_wordpress_site_denied', 'WordPress actor is bound to a different site identity.' );
        if ( ! self::mutation_policy_verified() )
            return new WP_Error( 'mad4b_undo_wordpress_write_denied', 'Site mutation gate denied undo.' );
        if ( 'mad4b/content-create-post' === $ability ) {
            $state = $adapter->read_reversible_state( $ability, $target );
            if ( is_wp_error( $state ) ) return $state;
            $id = absint( $state['post_id'] ?? 0 );
            if ( ! $id || ! user_can( $user, 'delete_post', $id ) )
                return new WP_Error( 'mad4b_undo_wordpress_post_denied', 'User cannot delete the created post.' );
        } elseif ( 'mad4b/taxonomy-create-term' === $ability ) {
            $taxonomy = sanitize_key( (string) ( $target['taxonomy'] ?? '' ) );
            $object = $taxonomy ? get_taxonomy( $taxonomy ) : null;
            if ( ! $object || ! user_can( $user, $object->cap->manage_terms ) )
                return new WP_Error( 'mad4b_undo_wordpress_taxonomy_denied', 'User cannot manage this taxonomy.' );
        } elseif ( 'jetengine/update-existing-query' === $ability ) {
            if ( ! user_can( $user, 'manage_options' ) )
                return new WP_Error( 'query_journal_admin_required', 'WordPress administrator permission required.' );
        } elseif ( 'seo/update-meta' === $ability ) {
            $id = absint( $target['post_id'] ?? 0 );
            if ( ! $id || ! get_post( $id ) || ! user_can( $user, 'edit_post', $id ) )
                return new WP_Error( 'mad4b_undo_seo_post_cap_denied', 'Original user cannot restore Rank Math fields on this post.' );
        } elseif ( 'media/set-featured' === $ability ) {
            $id = absint( $target['post_id'] ?? 0 );
            if ( ! $id || ! get_post( $id ) ||
                in_array( get_post_type($id), array('attachment','revision','nav_menu_item'), true ) ||
                ! user_can( $user, 'edit_post', $id ) )
                return new WP_Error('mad4b_undo_featured_post_denied',
                    'Original WordPress principal cannot restore this exact featured image.');
        } elseif ( 'media/update-metadata' === $ability ) {
            $id = absint( $target['attachment_id'] ?? 0 );
            if ( ! $id || 'attachment' !== get_post_type( $id )
                || ! user_can( $user, 'edit_post', $id ) )
                return new WP_Error( 'mad4b_undo_media_cap_denied', 'Original user cannot restore shared attachment metadata.' );
        } elseif ( 'mad4b/taxonomy-set-object-terms' === $ability ) {
            $taxonomy = sanitize_key( (string) ( $target['taxonomy'] ?? '' ) );
            $object = $taxonomy ? get_taxonomy( $taxonomy ) : null;
            $id = absint( $target['object_id'] ?? 0 );
            if ( ! $id || ! $object || ! user_can( $user, 'edit_post', $id )
                || ! user_can( $user, $object->cap->assign_terms ) )
                return new WP_Error( 'mad4b_undo_wordpress_object_denied', 'WordPress user cannot change these object terms.' );
        }
        return array(
            'principal_type' => self::WP_USER, 'agent_id' => null,
            'wp_user_id' => (int) $user->ID, 'subject_type' => self::WP_USER,
            'subject_fingerprint' => $expected,
            'actor' => array( 'principal_type' => self::WP_USER, 'wp_user_id' => (int) $user->ID ),
        );
    }
}
