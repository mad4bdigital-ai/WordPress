<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Cross-version runtime maintenance lease.
 *
 * One atomic option owns the current maintenance lane while the two legacy
 * options remain mirrored as compatibility fences for older loaded runtimes.
 * The short lease is renewable; the hard deadline prevents an immediately
 * expired lease from being stolen while a slow dbDelta/filesystem phase is
 * still completing. Token readback acts as a fencing check before a worker may
 * publish readiness.
 */
final class MAD4B_SCP_Runtime_Maintenance_Lease {
	const CONTRACT = 'mad4b.runtime-maintenance-lease.v1';
	const OPTION = 'mad4b_scp_runtime_maintenance_lock_v1';
	const LEASE_TTL = 300;
	const HARD_TTL = 1200;
	const LEGACY_EXPIRY_GRACE = 300;

	public static function legacy_options() {
		return array(
			'mad4b_scp_runtime_convergence_lock_v1',
			'mad4b_scp_schema_lifecycle_lock_v1',
		);
	}

	private static function read_option_strong( $option ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return get_option( $option, array() );
	}

	private static function compare_and_swap_option( $option, array $expected, $replacement = null ) {
		self::read_option_strong( $option );
		// MySQL and WordPress both report an unchanged write as "0/false". A
		// same-second lease refresh can therefore be a verified no-op rather than
		// lost ownership. Only admit that case when expected and replacement are
		// byte-identical, then let the caller's strong readback fence any race.
		if ( null !== $replacement && serialize( $expected ) === serialize( $replacement ) ) {
			$current = self::read_option_strong( $option );
			return serialize( $current ) === serialize( $expected );
		}
		global $wpdb;
		$database_cas = is_object( $wpdb )
			&& isset( $wpdb->options )
			&& method_exists( $wpdb, 'prepare' )
			&& method_exists( $wpdb, 'query' )
			&& function_exists( 'maybe_serialize' );
		if ( $database_cas ) {
			if ( null === $replacement ) {
				$sql = $wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = BINARY %s",
					$option,
					maybe_serialize( $expected )
				);
			} else {
				$sql = $wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
					maybe_serialize( $replacement ),
					$option,
					maybe_serialize( $expected )
				);
			}
			$changed = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
			if ( 1 !== (int) $changed ) return false;
		} else {
			$current = self::read_option_strong( $option );
			if ( serialize( $current ) !== serialize( $expected ) ) return false;
			if ( null === $replacement ) {
				if ( false === delete_option( $option ) ) return false;
			} elseif ( false === update_option( $option, $replacement, false ) ) return false;
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$readback = get_option( $option, null );
		return null === $replacement
			? null === $readback
			: serialize( $readback ) === serialize( $replacement );
	}

    private static function valid_deadlines( $record ) {
        return is_array( $record )
            && is_int( $record['expires_at'] ?? null ) && $record['expires_at'] > 0
            && ( ! array_key_exists( 'hard_expires_at', $record )
                || ( is_int( $record['hard_expires_at'] ) && $record['hard_expires_at'] >= $record['expires_at'] ) );
    }

    private static function valid_fence( $record ) {
        return self::valid_deadlines( $record )
            && is_string( $record['token'] ?? null ) && '' !== $record['token']
            && is_string( $record['owner'] ?? null ) && '' !== $record['owner'];
    }

    private static function hard_deadline( array $record ) {
        return $record['hard_expires_at'] ?? ( $record['expires_at'] + self::LEGACY_EXPIRY_GRACE );
    }

	public static function acquire( $owner ) {
		$owner = sanitize_key( (string) $owner );
		if ( '' === $owner ) return new WP_Error( 'mad4b_runtime_maintenance_owner_invalid', 'Runtime maintenance owner is required.' );
		$now = time();
        // Validate the entire lane before changing any expired record.
        foreach ( array_merge( array( self::OPTION ), self::legacy_options() ) as $option ) {
            $record = self::read_option_strong( $option );
            if ( array() === $record ) continue;
            // Retain compatibility with historical tokenless residue; all other
            // malformed records lack trustworthy expiry or ownership evidence.
            if ( is_array( $record ) && ! array_key_exists( 'token', $record ) && self::valid_deadlines( $record ) ) continue;
            if ( ! self::valid_fence( $record ) ) return new WP_Error(
                'mad4b_runtime_maintenance_record_invalid', 'Maintenance fence requires review; no cleanup attempted.' );
        }
		foreach ( array_merge( array( self::OPTION ), self::legacy_options() ) as $option ) {
			$current = self::read_option_strong( $option );
            if ( array() === $current ) continue;
            if ( is_array( $current ) && ! array_key_exists( 'token', $current ) && self::valid_deadlines( $current ) ) {
                if ( ! self::compare_and_swap_option( $option, $current, null ) ) return new WP_Error( 'mad4b_runtime_maintenance_lock_raced', 'Historical tokenless residue changed during cleanup.' );
                continue;
            }
            if ( ! self::valid_fence( $current ) ) return new WP_Error( 'mad4b_runtime_maintenance_record_invalid', 'Maintenance fence changed or is malformed.' );
			$soft = absint( isset( $current['expires_at'] ) ? $current['expires_at'] : 0 );
			$hard = isset( $current['hard_expires_at'] )
				? absint( $current['hard_expires_at'] )
				: ( $soft > 0 ? $soft + self::LEGACY_EXPIRY_GRACE : 0 );
			if ( $hard > $now ) {
				return new WP_Error( 'mad4b_runtime_maintenance_busy', 'Runtime maintenance already has an active fenced lease.', array(
					'owner' => isset( $current['owner'] ) ? sanitize_key( (string) $current['owner'] ) : '',
					'expires_at' => $soft,
					'hard_expires_at' => $hard,
					'legacy_expiry_grace_applied' => ! isset( $current['hard_expires_at'] ),
				) );
			}
			if ( ! self::compare_and_swap_option( $option, $current, null ) ) return new WP_Error( 'mad4b_runtime_maintenance_lock_raced', 'Expired maintenance fence changed before it could be reclaimed.' );
		}

		$token = function_exists( 'wp_generate_uuid4' )
			? strtolower( wp_generate_uuid4() )
			: hash( 'sha256', $owner . "\0" . microtime( true ) . "\0" . wp_rand() );
		$record = array(
			'contract' => self::CONTRACT,
			'token' => $token,
			'fence_token' => $token,
			'owner' => $owner,
			'acquired_at' => gmdate( 'c' ),
			'expires_at' => $now + self::LEASE_TTL,
			'hard_expires_at' => $now + self::HARD_TTL,
		);
		if ( ! add_option( self::OPTION, $record, '', false ) ) return new WP_Error( 'mad4b_runtime_maintenance_lock_failed', 'Unable to acquire the shared runtime maintenance lease.' );
		foreach ( self::legacy_options() as $option ) {
			if ( add_option( $option, $record, '', false ) ) continue;
			self::release( $token, $owner );
			return new WP_Error( 'mad4b_runtime_maintenance_lock_failed', 'Unable to establish the cross-version runtime maintenance fence.' );
		}
        if ( ! self::owned( $token, $owner ) ) {
            self::release( $token, $owner );
            return new WP_Error( 'mad4b_runtime_maintenance_fence_lost', 'Shared and mirrored lease readback did not agree.' );
        }
		return $token;
	}

	public static function refresh( $token, $owner ) {
		$token = (string) $token;
		$owner = sanitize_key( (string) $owner );
		$current = self::read_option_strong( self::OPTION );
		if ( ! self::record_owned_by( $current, $token, $owner ) ) return new WP_Error( 'mad4b_runtime_maintenance_lease_lost', 'Runtime maintenance lease ownership was lost.' );
		$now = time();
		$hard = isset( $current['hard_expires_at'] ) ? absint( $current['hard_expires_at'] ) : 0;
		if ( $hard <= $now ) return new WP_Error( 'mad4b_runtime_maintenance_lease_hard_expired', 'Runtime maintenance lease reached its hard deadline.' );
		$replacement = $current;
		$replacement['expires_at'] = min( $hard, $now + self::LEASE_TTL );
		$replacement['refreshed_at'] = gmdate( 'c' );
		if ( ! self::compare_and_swap_option( self::OPTION, $current, $replacement ) ) return new WP_Error( 'mad4b_runtime_maintenance_lease_lost', 'Runtime maintenance lease changed before refresh could commit.' );
		foreach ( self::legacy_options() as $option ) {
			$legacy = self::read_option_strong( $option );
			if ( ! self::record_owned_by( $legacy, $token, $owner ) ) return new WP_Error( 'mad4b_runtime_maintenance_fence_lost', 'Cross-version runtime maintenance fence ownership was lost.', array( 'option' => $option ) );
			$legacy_replacement = $legacy;
			$legacy_replacement['expires_at'] = $replacement['expires_at'];
			$legacy_replacement['hard_expires_at'] = $hard;
			$legacy_replacement['refreshed_at'] = $replacement['refreshed_at'];
			if ( ! self::compare_and_swap_option( $option, $legacy, $legacy_replacement ) ) return new WP_Error( 'mad4b_runtime_maintenance_fence_lost', 'Cross-version runtime maintenance fence changed before refresh could commit.', array( 'option' => $option ) );
		}
		$readback = self::read_option_strong( self::OPTION );
		return self::owned( $token, $owner ) && self::valid_fence( $readback ) && $readback['expires_at'] > $now
			? true
			: new WP_Error( 'mad4b_runtime_maintenance_refresh_readback_failed', 'Runtime maintenance lease refresh could not be verified.' );
	}

	public static function owned( $token, $owner ) {
        $now = time();
        $shared = self::read_option_strong( self::OPTION );
        if ( ! self::record_owned_by( $shared, $token, $owner ) || self::hard_deadline( $shared ) <= $now ) return false;
        foreach ( self::legacy_options() as $option ) {
            $mirror = self::read_option_strong( $option );
            if ( ! self::record_owned_by( $mirror, $token, $owner )
                || self::hard_deadline( $mirror ) !== self::hard_deadline( $shared ) ) return false;
        }
        return self::read_option_strong( self::OPTION ) === $shared;
	}

	/** Release only the supplied generation. A lease receipt is not proof
	 * that the underlying worker terminated or that its effects settled. */
	public static function release( $token, $owner = '' ) {
		$token = (string) $token;
		$owner = sanitize_key( (string) $owner );
		$out = array(
			'contract' => 'mad4b.runtime-maintenance-release.v1',
			'state' => 'LEASE_RELEASE_UNVERIFIED',
			'sources' => array(),
			'worker_termination_verified' => false,
			'operation_effect_verified' => false,
			'authorizing' => false,
			'automatic_retry_allowed' => false,
		);
		if ( '' === $token ) return $out;
		foreach ( array_merge( array( self::OPTION ), self::legacy_options() ) as $option ) {
			$current = self::read_option_strong( $option );
			if ( array() === $current ) {
				$out['sources'][$option] = 'NO_RECORD_OBSERVED';
				continue;
			}
			if ( ! self::valid_fence( $current ) ) {
				$out['sources'][$option] = 'UNQUALIFIED_RECORD';
				continue;
			}
			if ( ! hash_equals( (string) $current['token'], $token )
				|| ( '' !== $owner && ! hash_equals( sanitize_key( (string) $current['owner'] ), $owner ) ) ) {
				$out['sources'][$option] = 'FOREIGN_GENERATION_PRESERVED';
				continue;
			}
			$out['sources'][$option] = self::compare_and_swap_option( $option, $current, null )
				? 'CAS_DELETE_READBACK_MATCHED' : 'CAS_DELETE_UNCONFIRMED';
		}
		$states = array_values( $out['sources'] );
		if ( ! array_diff( $states, array( 'CAS_DELETE_READBACK_MATCHED' ) ) ) {
			$out['state'] = 'LEASE_RELEASE_REPORTED';
		} elseif ( ! array_diff( $states, array( 'NO_RECORD_OBSERVED' ) ) ) {
			$out['state'] = 'NO_LEASE_RECORD_OBSERVED';
		} elseif ( ! array_diff( $states, array( 'FOREIGN_GENERATION_PRESERVED', 'NO_RECORD_OBSERVED' ) ) ) {
			$out['state'] = 'FOREIGN_GENERATION_PRESERVED';
		}
		return $out;
	}

	public static function status() {
		$now = time();
		$active_fences = array();
		$shared_active = false;
        $invalid_fence_count = 0;

		foreach ( array_merge( array( self::OPTION ), self::legacy_options() ) as $option ) {
			$current = self::read_option_strong( $option );
            if ( array() === $current ) continue;
            if ( ! self::valid_fence( $current ) ) {
                if ( ! ( is_array( $current ) && ! array_key_exists( 'token', $current ) && self::valid_deadlines( $current ) ) ) ++$invalid_fence_count;
                continue;
            }

			$soft = absint( isset( $current['expires_at'] ) ? $current['expires_at'] : 0 );
			$legacy_grace = ! isset( $current['hard_expires_at'] ) && $soft > 0;
			$hard = isset( $current['hard_expires_at'] )
				? absint( $current['hard_expires_at'] )
				: ( $legacy_grace ? $soft + self::LEGACY_EXPIRY_GRACE : 0 );
			if ( $hard <= $now ) continue;

			if ( self::OPTION === $option ) $shared_active = true;
			$active_fences[] = array(
				'option' => $option,
				'token' => (string) $current['token'],
				'owner' => isset( $current['owner'] ) ? sanitize_key( (string) $current['owner'] ) : '',
				'expires_at' => $soft,
				'hard_expires_at' => $hard,
				'legacy_expiry_grace_applied' => $legacy_grace,
			);
		}

		$active = ! empty( $active_fences );
		$primary = array(
			'option' => '',
			'token' => '',
			'owner' => '',
			'expires_at' => 0,
			'hard_expires_at' => 0,
			'legacy_expiry_grace_applied' => false,
		);
		if ( $active ) {
			usort( $active_fences, static function ( $left, $right ) {
				$left_shared = self::OPTION === ( isset( $left['option'] ) ? (string) $left['option'] : '' );
				$right_shared = self::OPTION === ( isset( $right['option'] ) ? (string) $right['option'] : '' );
				if ( $left_shared !== $right_shared ) return $left_shared ? -1 : 1;
				return (int) $right['hard_expires_at'] <=> (int) $left['hard_expires_at'];
			} );
			$primary = $active_fences[0];
		}

		$tokens = array();
		foreach ( $active_fences as $fence ) $tokens[] = isset( $fence['token'] ) ? (string) $fence['token'] : '';
		$tokens = array_values( array_unique( array_filter( $tokens, 'strlen' ) ) );
		$soft = isset( $primary['expires_at'] ) ? absint( $primary['expires_at'] ) : 0;
		$hard = isset( $primary['hard_expires_at'] ) ? absint( $primary['hard_expires_at'] ) : 0;

		return array(
			'contract' => self::CONTRACT,
			'active' => $active || $invalid_fence_count > 0,
            'fence_integrity_valid' => 0 === $invalid_fence_count,
            'invalid_fence_count' => $invalid_fence_count,
			'owner' => isset( $primary['owner'] ) ? sanitize_key( (string) $primary['owner'] ) : '',
			'expires_at' => $soft,
			'hard_expires_at' => $hard,
			'soft_lease_expired' => $active && $soft <= $now,
			'retry_after_seconds' => $active ? max( 1, min( 30, ( $soft > $now ? $soft : $hard ) - $now ) ) : 0,
			'fence_source' => isset( $primary['option'] ) ? (string) $primary['option'] : '',
			'active_fence_count' => count( $active_fences ),
			'legacy_only_fence' => $active && ! $shared_active,
			'legacy_expiry_grace_applied' => $active && ! empty( $primary['legacy_expiry_grace_applied'] ),
			'fence_token_conflict' => count( $tokens ) > 1,
			'read_only' => true,
		);
	}

	/**
	 * Read-only update admission projection for the shared maintenance fence.
	 *
	 * No token values are exposed. Active hard fences are never reclaimed here;
	 * acquire() remains the only mutation path and may clean only records whose
	 * bounded hard deadline has already elapsed.
	 */
	public static function preflight( $requester = '' ) {
		$requester = sanitize_key( (string) $requester );
		$status = self::status();
		$now = time();
		$stale_sources = array();
		$malformed_sources = array();

		foreach ( array_merge( array( self::OPTION ), self::legacy_options() ) as $option ) {
			$current = self::read_option_strong( $option );
            if ( array() === $current ) continue;
            if ( is_array( $current ) && ! array_key_exists( 'token', $current ) && self::valid_deadlines( $current ) ) {
                $stale_sources[] = (string) $option; continue;
            }
            if ( ! self::valid_fence( $current ) ) { $malformed_sources[] = (string) $option; continue; }
			$token_present = ! empty( $current['token'] );
			$owner_present = ! empty( $current['owner'] );
			$soft = absint( isset( $current['expires_at'] ) ? $current['expires_at'] : 0 );
			$hard = isset( $current['hard_expires_at'] )
				? absint( $current['hard_expires_at'] )
				: ( $soft > 0 ? $soft + self::LEGACY_EXPIRY_GRACE : 0 );
			if ( ! $token_present || $hard < 1 || $hard <= $now ) {
				$stale_sources[] = (string) $option;
				continue;
			}
			if ( ! $owner_present ) {
				$malformed_sources[] = (string) $option;
				continue;
			}
		}

		$classification = 'CLEAR';
		$safe_to_acquire = true;
		$retryable = false;
		$operator_action_required = false;

		if ( ! empty( $malformed_sources ) ) {
			$classification = 'STALE_REPAIR_REQUIRED';
			$safe_to_acquire = false;
			$operator_action_required = true;
		} elseif ( ! empty( $status['active'] ) ) {
			$safe_to_acquire = false;
			if ( ! empty( $status['fence_token_conflict'] ) ) {
				$classification = 'FENCE_CONFLICT';
				$operator_action_required = true;
			} elseif ( ! empty( $status['legacy_only_fence'] ) && ! empty( $status['legacy_expiry_grace_applied'] ) ) {
				$classification = 'LEGACY_GRACE';
				$retryable = true;
			} else {
				$classification = 'ACTIVE_RETRYABLE';
				$retryable = true;
			}
		} elseif ( ! empty( $stale_sources ) ) {
			$classification = 'STALE_RECLAIMABLE';
			$safe_to_acquire = true;
		}

		return array(
			'contract' => 'mad4b.runtime-maintenance-preflight.v1',
			'classification' => $classification,
			'requester' => $requester,
			'safe_to_acquire' => $safe_to_acquire,
			'retryable' => $retryable,
			'automatic_mutation_retry_allowed' => false,
			'preflight_recheck_allowed' => true,
			'operator_action_required' => $operator_action_required,
			'active' => ! empty( $status['active'] ),
			'owner' => isset( $status['owner'] ) ? sanitize_key( (string) $status['owner'] ) : '',
			'expires_at' => isset( $status['expires_at'] ) ? absint( $status['expires_at'] ) : 0,
			'hard_expires_at' => isset( $status['hard_expires_at'] ) ? absint( $status['hard_expires_at'] ) : 0,
			'soft_lease_expired' => ! empty( $status['soft_lease_expired'] ),
			'retry_after_seconds' => $retryable && isset( $status['retry_after_seconds'] ) ? absint( $status['retry_after_seconds'] ) : 0,
			'fence_source' => isset( $status['fence_source'] ) ? (string) $status['fence_source'] : '',
			'active_fence_count' => isset( $status['active_fence_count'] ) ? absint( $status['active_fence_count'] ) : 0,
			'legacy_only_fence' => ! empty( $status['legacy_only_fence'] ),
			'legacy_expiry_grace_applied' => ! empty( $status['legacy_expiry_grace_applied'] ),
			'fence_token_conflict' => ! empty( $status['fence_token_conflict'] ),
			'stale_source_count' => count( $stale_sources ),
			'malformed_source_count' => count( $malformed_sources ),
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	private static function record_owned_by( $record, $token, $owner ) {
		if ( ! self::valid_fence( $record ) || ! is_string( $token ) || '' === $token ) return false;
		return hash_equals( (string) $record['token'], (string) $token )
			&& hash_equals( sanitize_key( (string) $record['owner'] ), sanitize_key( (string) $owner ) );
	}
}
