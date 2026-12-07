<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Managed_Skills_Lease {
	private static function compare_and_swap_option( $name, $expected, $replacement = null ) {
		global $wpdb;
		if ( ! isset( $wpdb->options ) ) return false;
		$where = array( 'option_name' => (string) $name, 'option_value' => maybe_serialize( $expected ) );
		if ( null === $replacement ) {
			$changed = $wpdb->delete( $wpdb->options, $where, array( '%s', '%s' ) );
		} else {
			$changed = $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $replacement ) ), $where, array( '%s' ), array( '%s', '%s' ) );
		}
		if ( 1 === (int) $changed ) { wp_cache_delete( (string) $name, 'options' ); return true; }
		return false;
	}
    /**
     * One narrowly named compensation helper for optional advisory preferences.
     * The global CAS primitive remains PRIVATE and may not be used as a generic
     * publicly callable WordPress Options mutation API.
     */
    public static function compensate_optional_governance_option( $owner, $expected, $replacement = null ) {
        if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) return false;
        $lock = get_option( 'mad4b_scp_optional_governance_settings_lock_v1', array() );
        if ( ! is_array( $lock ) || ! isset( $lock['owner'], $lock['expires_at_epoch'] )
            || ! is_string( $owner ) || '' === $owner
            || ! hash_equals( (string) $lock['owner'], $owner )
            || time() > (int) $lock['expires_at_epoch'] ) return false;
        return self::compare_and_swap_option(
            'mad4b_scp_optional_governance_options_v1', $expected, $replacement );
    }
    private static function valid_record( $record ) {
        return is_array( $record ) && is_string( $record['owner'] ?? null )
            && '' !== $record['owner'] && is_int( $record['expires_at_epoch'] ?? null )
            && $record['expires_at_epoch'] > 0;
    }
    /** Metadata-only status; never expose the lock owner or change the lease. */
    public static function status( $option_name, $include_timestamps = false ) {
        $record = get_option( $option_name, false );
        if ( false === $record ) return array( 'state' => 'IDLE', 'active' => false, 'read_only' => true );
        if ( ! self::valid_record( $record ) ) return array(
            'state' => 'INVALID_LEASE_REVIEW_REQUIRED', 'active' => null, 'read_only' => true );
        $active = time() <= $record['expires_at_epoch'];
        $status = array( 'state' => $active ? 'ACTIVE' : 'EXPIRED', 'active' => $active,
            'expires_at_epoch' => $record['expires_at_epoch'], 'read_only' => true );
        // Optional diagnostics must come from the same observed record as the expiry.
        if ( $include_timestamps ) {
            $status['acquired_at'] = is_string( $record['acquired_at'] ?? null ) ? $record['acquired_at'] : '';
            $status['heartbeat_at'] = is_string( $record['heartbeat_at'] ?? null ) ? $record['heartbeat_at'] : '';
        }
        return $status;
    }
	public static function refresh( $option_name, $ttl, $owner ) {
		$current = get_option( $option_name, array() );
		if ( ! self::valid_record( $current ) || ! hash_equals( (string) $current['owner'], (string) $owner ) ) return new WP_Error( 'mad4b_remote_skill_lock_fenced', 'Managed Skill reconciliation lost its durable lock ownership.' );
		$now = time();
		if ( $now > (int) ( isset( $current['expires_at_epoch'] ) ? $current['expires_at_epoch'] : 0 ) ) return new WP_Error( 'mad4b_remote_skill_lock_expired', 'Managed Skill reconciliation lock expired before heartbeat.' );
		$next = $current; $next['expires_at_epoch'] = $now + (int) $ttl; $next['heartbeat_at'] = gmdate( 'c', $now );
		$current_serialized = maybe_serialize( $current ); $next_serialized = maybe_serialize( $next );
		if ( is_string( $current_serialized ) && is_string( $next_serialized ) && hash_equals( hash( 'sha256', $current_serialized ), hash( 'sha256', $next_serialized ) ) ) return true;
		if ( ! self::compare_and_swap_option( $option_name, $current, $next ) ) return new WP_Error( 'mad4b_remote_skill_lock_heartbeat_raced', 'Managed Skill reconciliation lock changed during heartbeat.' );
		return true;
	}
	public static function acquire( $option_name, $ttl ) {
		$owner = strtolower( wp_generate_uuid4() );
		$record = array( 'owner' => $owner, 'expires_at_epoch' => time() + (int) $ttl, 'acquired_at' => gmdate( 'c' ) );
		if ( add_option( $option_name, $record, '', false ) ) return $owner;
		$current = get_option( $option_name, array() );
		if ( self::valid_record( $current ) && time() > $current['expires_at_epoch'] ) {
			if ( ! self::compare_and_swap_option( $option_name, $current, null ) ) return new WP_Error( 'mad4b_remote_skill_lock_reclaim_raced', 'Managed Skill reconciliation lock changed while reclaiming an expired lease.' );
			if ( add_option( $option_name, $record, '', false ) ) return $owner;
		}
		return new WP_Error( 'mad4b_remote_skill_reconciliation_busy', 'Managed Skill reconciliation already has an active durable lease.' );
	}
	/** Attach bounded release evidence without changing the primary outcome. */
	public static function attach_release_evidence( $result, array $release ) {
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$data = $result->get_error_data( $code );
			if ( ! is_array( $data ) ) $data = null === $data ? array() : array( 'original_error_data' => $data );
			$data['lease_release'] = $release;
			$result->add_data( $data, $code );
		} elseif ( is_array( $result ) ) {
			$result['lease_release'] = $release;
		}
		return $result;
	}

	/** Report the exact lease CAS result, never worker termination or effect settlement. */
	public static function release( $option_name, $owner ) {
		$out = array(
			'contract' => 'mad4b.managed-skills-lease-release.v1',
			'state' => 'LEASE_RELEASE_UNVERIFIED',
			'cas_delete_reported' => false,
			'option_absence_observed' => false,
			'worker_termination_verified' => false,
			'operation_effect_verified' => false,
			'authorizing' => false,
			'automatic_retry_allowed' => false,
		);
		if ( ! is_string( $owner ) || '' === $owner ) return $out;
		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$current = get_option( $option_name, null );
		if ( null === $current ) {
			$out['state'] = 'NO_LEASE_RECORD_OBSERVED';
			$out['option_absence_observed'] = true;
			return $out;
		}
		if ( ! self::valid_record( $current ) ) {
			$out['state'] = 'UNQUALIFIED_RECORD';
			return $out;
		}
		if ( ! hash_equals( $current['owner'], $owner ) ) {
			$out['state'] = 'FOREIGN_GENERATION_PRESERVED';
			return $out;
		}
		if ( ! self::compare_and_swap_option( $option_name, $current, null ) ) return $out;
		$out['cas_delete_reported'] = true;
		wp_cache_delete( 'notoptions', 'options' );
		$readback = get_option( $option_name, null );
		if ( null === $readback ) {
			$out['state'] = 'LEASE_RELEASE_REPORTED';
			$out['option_absence_observed'] = true;
		}
		return $out;
	}
}
