<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Agent_Registry {
	private static $agent_by_public_id = array();

	public static function reset_request_cache() {
		self::invalidate_agent_cache();
		return true;
	}

	private static function now() { return current_time( 'mysql', true ); }

	private static function invalidate_agent_cache( $public_id = '' ) {
		$public_id = trim( (string) $public_id );
		if ( '' === $public_id ) { self::$agent_by_public_id = array(); return; }
		unset( self::$agent_by_public_id[ $public_id ] );
	}

	public static function create_agent( array $args ) {
		global $wpdb;
		if ( ! MAD4B_SCP_Schema::is_ready() ) return new WP_Error( 'mad4b_governance_schema_unavailable', 'Governance schema is unavailable.' );
		$slug = isset( $args['slug'] ) ? sanitize_title( $args['slug'] ) : '';
		$label = isset( $args['label'] ) ? sanitize_text_field( $args['label'] ) : '';
		$status = isset( $args['status'] ) ? (string) $args['status'] : 'disabled';
		$environment = isset( $args['environment'] ) ? sanitize_key( $args['environment'] ) : 'unknown';
		if ( '' === $slug || '' === $label ) return new WP_Error( 'mad4b_agent_invalid', 'Agent slug and label are required.' );
		if ( ! in_array( $status, array( 'disabled', 'enabled' ), true ) ) return new WP_Error( 'mad4b_agent_status_invalid', 'Unknown agent status.' );
		if ( ! in_array( $environment, array( 'production', 'staging', 'development', 'local', 'unknown', 'all' ), true ) ) return new WP_Error( 'mad4b_agent_environment_invalid', 'Unknown agent environment.' );
		$t = MAD4B_SCP_Schema::tables();
		$now = self::now();
		$ok = $wpdb->insert( $t['agents'], array(
			'public_id' => wp_generate_uuid4(), 'slug' => $slug, 'label' => $label, 'status' => $status,
			'wp_user_id' => isset( $args['wp_user_id'] ) ? absint( $args['wp_user_id'] ) : null,
			'environment' => $environment, 'revision' => 1, 'created_by' => get_current_user_id(),
			'created_at' => $now, 'updated_at' => $now,
		), array( '%s','%s','%s','%s','%d','%s','%d','%d','%s','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $ok ) return new WP_Error( 'mad4b_agent_create_failed', 'Unable to create agent.', array( 'db_error' => $wpdb->last_error ) );
		return self::get_agent_by_id( (int) $wpdb->insert_id );
	}

	public static function get_agent_by_id( $id ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['agents']} WHERE id = %d LIMIT 1", absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $row ? $row : null;
	}

	public static function get_agent_by_slug( $slug ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) return null;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['agents']} WHERE slug = %s LIMIT 1", $slug ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $row ? $row : null;
	}

	public static function get_agent_by_public_id( $public_id ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$public_id = trim( (string) $public_id );
		if ( '' === $public_id ) return null;
		if ( array_key_exists( $public_id, self::$agent_by_public_id ) ) return self::$agent_by_public_id[ $public_id ];
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['agents']} WHERE public_id = %s LIMIT 1", $public_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		self::$agent_by_public_id[ $public_id ] = $row ? $row : null;
		return self::$agent_by_public_id[ $public_id ];
	}

	public static function update_agent( $public_id, array $changes, $expected_revision ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$agent = self::get_agent_by_public_id( $public_id );
		if ( ! $agent ) return new WP_Error( 'mad4b_agent_missing', 'Agent not found.' );
		if ( (int) $agent['revision'] !== absint( $expected_revision ) ) return new WP_Error( 'mad4b_agent_stale', 'Agent configuration changed since it was read.' );
		$data = array( 'revision' => (int) $agent['revision'] + 1, 'updated_at' => self::now() );
		$formats = array( '%d', '%s' );
		if ( isset( $changes['label'] ) ) { $data['label'] = sanitize_text_field( $changes['label'] ); $formats[] = '%s'; }
		if ( isset( $changes['status'] ) ) {
			if ( ! in_array( $changes['status'], array( 'disabled', 'enabled' ), true ) ) return new WP_Error( 'mad4b_agent_status_invalid', 'Unknown agent status.' );
			$data['status'] = $changes['status']; $formats[] = '%s';
		}
		if ( isset( $changes['environment'] ) ) {
			$env = sanitize_key( $changes['environment'] );
			if ( ! in_array( $env, array( 'production', 'staging', 'development', 'local', 'unknown', 'all' ), true ) ) return new WP_Error( 'mad4b_agent_environment_invalid', 'Unknown agent environment.' );
			$data['environment'] = $env; $formats[] = '%s';
		}
		if ( array_key_exists( 'wp_user_id', $changes ) ) { $data['wp_user_id'] = absint( $changes['wp_user_id'] ); $formats[] = '%d'; }
		$updated = $wpdb->update( $t['agents'], $data, array( 'id' => (int) $agent['id'], 'revision' => (int) $agent['revision'] ), $formats, array( '%d','%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $updated || 0 === $updated ) return new WP_Error( 'mad4b_agent_update_failed', 'Agent update failed or became stale.' );
		self::invalidate_agent_cache( $public_id );
		return self::get_agent_by_id( $agent['id'] );
	}

	public static function disable_agent( $public_id, $expected_revision ) { return self::update_agent( $public_id, array( 'status' => 'disabled' ), $expected_revision ); }

	public static function bind_subject( $agent_public_id, $subject_type, $subject_fingerprint, $label = '' ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$agent = self::get_agent_by_public_id( $agent_public_id );
		if ( ! $agent ) return new WP_Error( 'mad4b_agent_missing', 'Agent not found.' );
		$type = sanitize_key( (string) $subject_type );
		$fingerprint = strtolower( trim( (string) $subject_fingerprint ) );
		if ( '' === $type || ! preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) ) return new WP_Error( 'mad4b_subject_invalid', 'Subject type and SHA-256 fingerprint are required.' );
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['subjects']} WHERE subject_type=%s AND subject_fingerprint=%s LIMIT 1", $type, $fingerprint ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$now = self::now();
		if ( $existing ) {
			if ( (int) $existing['agent_id'] !== (int) $agent['id'] ) return new WP_Error( 'mad4b_subject_bound_elsewhere', 'Authenticated subject is already bound to another MAD4B agent.' );
			if ( 'enabled' === (string) $existing['status'] && sanitize_text_field( $label ) === (string) $existing['label'] ) return true;
			$updated = $wpdb->update( $t['subjects'], array( 'status' => 'enabled', 'label' => sanitize_text_field( $label ), 'updated_at' => $now ), array( 'id' => (int) $existing['id'] ), array( '%s','%s','%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			return false === $updated ? new WP_Error( 'mad4b_subject_bind_failed', 'Existing subject binding could not be re-enabled.', array( 'db_error' => $wpdb->last_error ) ) : true;
		}
		$ok = $wpdb->insert( $t['subjects'], array( 'agent_id' => (int) $agent['id'], 'subject_type' => $type, 'subject_fingerprint' => $fingerprint, 'label' => sanitize_text_field( $label ), 'status' => 'enabled', 'created_at' => $now, 'updated_at' => $now ), array( '%d','%s','%s','%s','%s','%s','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return false === $ok ? new WP_Error( 'mad4b_subject_bind_failed', 'Subject binding failed.', array( 'db_error' => $wpdb->last_error ) ) : true;
	}

	public static function subjects_for_agent( $agent_id, $subject_type = '' ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables(); $agent_id = absint( $agent_id ); $type = sanitize_key( (string) $subject_type );
		if ( $agent_id < 1 ) return array();
		if ( '' !== $type ) $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['subjects']} WHERE agent_id=%d AND subject_type=%s ORDER BY id ASC", $agent_id, $type ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		else $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['subjects']} WHERE agent_id=%d ORDER BY id ASC", $agent_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Return the exact persisted subject binding regardless of enabled/disabled
	 * state. Preflight callers need the same uniqueness truth used by bind_subject()
	 * so a disabled binding owned by another agent cannot be mistaken for unbound.
	 */
	public static function subject_binding( $subject_type, $subject_fingerprint ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$type = sanitize_key( (string) $subject_type );
		$fingerprint = strtolower( trim( (string) $subject_fingerprint ) );
		if ( '' === $type || ! preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) ) {
			return new WP_Error( 'mad4b_subject_invalid', 'Subject type and SHA-256 fingerprint are required.' );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['subjects']} WHERE subject_type=%s AND subject_fingerprint=%s LIMIT 1", $type, $fingerprint ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $row ? $row : null;
	}

	public static function set_subject_status( $agent_public_id, $subject_type, $subject_fingerprint, $status ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$agent = self::get_agent_by_public_id( $agent_public_id );
		if ( ! $agent ) return new WP_Error( 'mad4b_agent_missing', 'Agent not found.' );
		$status = sanitize_key( (string) $status );
		if ( ! in_array( $status, array( 'enabled', 'disabled' ), true ) ) return new WP_Error( 'mad4b_subject_status_invalid', 'Subject status must be enabled or disabled.' );
		$type = sanitize_key( (string) $subject_type ); $fingerprint = strtolower( trim( (string) $subject_fingerprint ) );
		if ( '' === $type || ! preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) ) return new WP_Error( 'mad4b_subject_invalid', 'Subject type and SHA-256 fingerprint are required.' );
		$updated = $wpdb->update( $t['subjects'], array( 'status' => $status, 'updated_at' => self::now() ), array( 'agent_id' => (int) $agent['id'], 'subject_type' => $type, 'subject_fingerprint' => $fingerprint ), array( '%s','%s' ), array( '%d','%s','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return false === $updated ? new WP_Error( 'mad4b_subject_status_update_failed', 'Subject status could not be updated.', array( 'db_error' => $wpdb->last_error ) ) : true;
	}

	public static function grant_ability( $agent_public_id, $server_id, $ability_name, $provider = 'core', array $constraints = array(), $effect = 'allow', $environment = 'all' ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$agent = self::get_agent_by_public_id( $agent_public_id );
		if ( ! $agent ) return new WP_Error( 'mad4b_agent_missing', 'Agent not found.' );
		$server_id = sanitize_key( $server_id ); $ability_name = trim( (string) $ability_name ); $provider = sanitize_key( $provider ); if ( '' === $provider ) $provider = 'core'; $environment = sanitize_key( $environment );
		if ( '' === $server_id || '' === $ability_name || strlen( $ability_name ) > 191 ) return new WP_Error( 'mad4b_grant_invalid', 'Exact server and ability are required.' );
		if ( preg_match( '/[*?\[\]]/', $ability_name ) ) return new WP_Error( 'mad4b_wildcard_grant_denied', 'Wildcard ability grants are forbidden.' );
		if ( ! in_array( $effect, array( 'allow', 'deny' ), true ) ) return new WP_Error( 'mad4b_grant_effect_invalid', 'Grant effect must be allow or deny.' );
		if ( ! in_array( $environment, array( 'all', 'production', 'staging', 'development', 'local', 'unknown' ), true ) ) return new WP_Error( 'mad4b_grant_environment_invalid', 'Unknown grant environment.' );
		if ( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $ability_name ) ) return new WP_Error( 'mad4b_grant_ability_unknown', 'Cannot grant an unknown WordPress Ability.' );
		if ( class_exists( 'MAD4B_SCP_Servers' ) ) {
			if ( ! in_array( $server_id, MAD4B_SCP_Servers::expected_server_ids(), true ) ) return new WP_Error( 'mad4b_grant_server_unknown', 'Cannot grant an unknown MAD4B MCP server.' );
			$expected_provider = MAD4B_SCP_Servers::provider_for_ability( $server_id, $ability_name );
			// Provision the declared core AI review permission before its runtime policy
            // enables the write mount. This does NOT mount or execute the ability;
            // the runtime still enforces exact identity, environment and policy.
            if ( null === $expected_provider && 'mad4b-write' === $server_id
                && 'mad4b/context-ai-review' === $ability_name
                && class_exists( 'MAD4B_SCP_Context_Authority' )
                && function_exists( 'wp_has_ability' ) && wp_has_ability( $ability_name ) ) {
                $expected_provider = 'core';
            }
            // These five QA-only entitlements are not MCP-mounted. They
            // authorize ONLY the existing authenticated Local Agent review
            // route, never direct privileged WordPress Ability execution.
            if ( null === $expected_provider && 'mad4b-write' === $server_id
                && class_exists('MAD4B_SCP_AI_Native_Owner_Review')
                && MAD4B_SCP_AI_Native_Owner_Review::local_ability_allowed($ability_name)
                && $environment === 'local'
                && function_exists('wp_has_ability') && wp_has_ability($ability_name) )
                $expected_provider='core';
            if ( null === $expected_provider ) return new WP_Error( 'mad4b_grant_server_ability_mismatch', 'Cannot grant an ability on a server that does not mount it.' );
			if ( $provider !== $expected_provider ) return new WP_Error( 'mad4b_grant_provider_mismatch', 'Grant provider does not match the certified provider.', array( 'expected_provider' => $expected_provider ) );
		}
		if ( 'mad4b-breakglass' === $server_id && ! apply_filters( 'mad4b_scp_allow_breakglass_grant_creation', false, $agent, $ability_name, $provider, $environment ) ) return new WP_Error( 'mad4b_breakglass_grant_creation_denied', 'Breakglass grants require an explicit exceptional administration path.' );
		if ( 'mad4b-developer-breakglass' === $server_id && ! apply_filters( 'mad4b_scp_allow_developer_breakglass_grant_creation', false, $agent, $ability_name, $provider, $environment ) ) return new WP_Error( 'mad4b_developer_breakglass_grant_creation_denied', 'Developer Breakglass grants require an explicit exceptional Developer authority path.' );
		$encoded = wp_json_encode( $constraints ); if ( false === $encoded || strlen( $encoded ) > 16384 ) return new WP_Error( 'mad4b_grant_constraints_invalid', 'Resource constraints are invalid or too large.' );
		$now = self::now();
		$ok = $wpdb->insert( $t['grants'], array( 'agent_id' => (int) $agent['id'], 'effect' => $effect, 'server_id' => $server_id, 'ability_name' => $ability_name, 'provider' => $provider, 'resource_schema_version' => 'v1', 'resource_constraints' => $encoded, 'environment' => $environment, 'created_by' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now ), array( '%d','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $ok ) return new WP_Error( 'mad4b_grant_create_failed', 'Exact grant could not be created.', array( 'db_error' => $wpdb->last_error ) );
        // Broadcast only after a durable original grant insert. This event is
        // diagnostic; no event listener may manufacture a principal or approve.
        do_action( 'mad4b_provider_authority_changed', array(
            'action' => 'exact_grant_created', 'agent_id' => (int) $agent['id'],
            'server_id' => $server_id, 'ability_name' => $ability_name,
            'provider' => $provider, 'environment' => $environment
        ) );
        return true;
	}

	public static function grants_for_agent( $agent_id, $server_id = '' ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables(); $agent_id = absint( $agent_id ); $server_id = sanitize_key( (string) $server_id );
		if ( $agent_id < 1 ) return array();
		if ( '' !== $server_id ) $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['grants']} WHERE agent_id=%d AND server_id=%s ORDER BY id ASC", $agent_id, $server_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		else $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['grants']} WHERE agent_id=%d ORDER BY id ASC", $agent_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Narrow an exact allow grant. Existing three-argument call sites retain
	 * their original behavior; reconciliation can additionally pin the source
	 * ability/provider/environment so a changed row is never deleted by ID
	 * alone. The conditional DELETE is the final optimistic concurrency check.
	 */
	public static function revoke_allow_grant_by_id( $agent_public_id, $grant_id, $server_id = '', array $expected = array() ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		$agent = self::get_agent_by_public_id( $agent_public_id ); if ( ! $agent ) return new WP_Error( 'mad4b_agent_missing', 'Agent not found.' );
		$grant_id = absint( $grant_id ); $server_id = sanitize_key( (string) $server_id ); if ( $grant_id < 1 ) return new WP_Error( 'mad4b_grant_invalid', 'Exact grant id is required.' );
		$where = array( 'id' => $grant_id, 'agent_id' => (int) $agent['id'], 'effect' => 'allow' ); $formats = array( '%d','%d','%s' );
		if ( '' !== $server_id ) { $where['server_id'] = $server_id; $formats[] = '%s'; }
		if ( $expected ) {
			$keys = array( 'ability_name', 'provider', 'environment' );
			if ( '' === $server_id || count( $expected ) !== count( $keys )
				|| array_diff( array_keys( $expected ), $keys )
				|| array_diff( $keys, array_keys( $expected ) ) ) {
				return new WP_Error( 'mad4b_grant_compare_invalid', 'Exact grant comparison fields and server are required.' );
			}
			foreach ( $keys as $key ) {
				if ( ! is_string( $expected[ $key ] ) || '' === $expected[ $key ] ) {
					return new WP_Error( 'mad4b_grant_compare_invalid', 'Invalid exact grant comparison field.' );
				}
				$where[ $key ] = $expected[ $key ];
				$formats[] = '%s';
			}
		}
		$deleted = $wpdb->delete( $t['grants'], $where, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $deleted ) return new WP_Error( 'mad4b_grant_revoke_failed', 'Managed allow grant could not be revoked.', array( 'db_error' => $wpdb->last_error ) );
		if ( $expected && 0 === (int) $deleted ) {
			return new WP_Error( 'mad4b_grant_changed_before_revoke', 'Exact allow grant changed before conditional deletion.' );
		}
		if ( $deleted > 0 ) do_action( 'mad4b_provider_authority_changed', array( 'action' => 'grant_revoked', 'agent_id' => (int) $agent['id'], 'grant_id' => $grant_id ) );
		return true;
	}

	public static function resolve_agent( array $identity ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		if ( empty( $identity['authenticated'] ) || empty( $identity['subject_type'] ) || empty( $identity['subject_fingerprint'] ) ) return new WP_Error( 'mad4b_nhi_identity_required', 'An authenticated MAD4B agent identity is required for mutation.' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT a.* FROM {$t['subjects']} s INNER JOIN {$t['agents']} a ON a.id=s.agent_id WHERE s.subject_type=%s AND s.subject_fingerprint=%s AND s.status='enabled' LIMIT 1", $identity['subject_type'], $identity['subject_fingerprint'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $row ) return new WP_Error( 'mad4b_nhi_subject_unbound', 'Authenticated subject is not bound to an enabled MAD4B agent.' );
		if ( 'enabled' !== $row['status'] ) return new WP_Error( 'mad4b_nhi_agent_disabled', 'MAD4B agent is disabled.' );
		$current = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'unknown' );
		// Agent identity is environment-independent; exact per-ability grants
		// remain environment-scoped and deny-first in exact_grant().
		return $row;
	}

	public static function exact_grant( $agent_id, $server_id, $ability_name, $provider = 'core' ) {
		global $wpdb; $t = MAD4B_SCP_Schema::tables(); $current = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'unknown' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['grants']} WHERE agent_id=%d AND server_id=%s AND ability_name=%s AND provider=%s AND environment IN ('all',%s) ORDER BY CASE effect WHEN 'deny' THEN 0 ELSE 1 END,id ASC", absint( $agent_id ), (string) $server_id, (string) $ability_name, (string) $provider, $current ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		foreach ( $rows as $row ) if ( 'deny' === $row['effect'] ) return new WP_Error( 'mad4b_nhi_grant_denied', 'Agent grant explicitly denies this ability.' );
		foreach ( $rows as $row ) if ( 'allow' === $row['effect'] ) return $row;
		return new WP_Error( 'mad4b_nhi_grant_missing', 'Agent does not have an exact grant for this ability.' );
	}

	public static function counts() {
		global $wpdb; $t = MAD4B_SCP_Schema::tables();
		// One fresh read statement for the health counters. The grants aggregate
		// counts all rows and wildcard rows together; no per-request cache.
		$row = $wpdb->get_row( "SELECT (SELECT COUNT(*) FROM {$t['agents']} WHERE status='enabled') AS enabled_agents, (SELECT COUNT(*) FROM {$t['subjects']} WHERE status='enabled') AS enabled_subjects, g.grants, g.wildcard_grants FROM (SELECT COUNT(*) AS grants, COUNT(CASE WHEN ability_name LIKE '%*%' OR ability_name LIKE '%?%' THEN 1 END) AS wildcard_grants FROM {$t['grants']}) g", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$keys = array( 'enabled_agents', 'enabled_subjects', 'grants', 'wildcard_grants' );
		if ( is_array( $row ) ) {
			$counts = array();
			foreach ( $keys as $key ) {
				if ( ! isset( $row[ $key ] ) || ! is_numeric( $row[ $key ] ) || (int) $row[ $key ] < 0 ) break;
				$counts[ $key ] = (int) $row[ $key ];
			}
			if ( count( $keys ) === count( $counts ) ) return $counts;
		}
		// Preserve legacy per-table diagnostics if the combined query fails.
		// In particular, a missing subjects table cannot hide wildcard grants.
		return array(
			'enabled_agents' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['agents']} WHERE status='enabled'" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			'enabled_subjects' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['subjects']} WHERE status='enabled'" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			'grants' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['grants']}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			'wildcard_grants' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['grants']} WHERE ability_name LIKE '%*%' OR ability_name LIKE '%?%'" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		);
	}
}

// Assistant bootstrap now lives explicitly in the main plugin entrypoint.
// Agent Registry must never implicitly register operational abilities.
