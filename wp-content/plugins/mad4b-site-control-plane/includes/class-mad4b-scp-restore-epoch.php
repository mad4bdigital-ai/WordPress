<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! class_exists( 'MAD4B_SCP_Entropy' ) ) require_once __DIR__ . '/class-mad4b-scp-entropy.php';
if ( ! class_exists( 'MAD4B_SCP_Time_Policy' ) ) require_once __DIR__ . '/class-mad4b-scp-time-policy.php';

/**
 * External monotonic restore/authority epoch.
 *
 * The external record lives outside WordPress and the HTTP document root. It
 * advances before provider entry, then binds the database to the new epoch.
 * Restoring an older database snapshot therefore leaves the DB binding behind
 * the external record and governed mutation fails closed.
 */
final class MAD4B_SCP_Restore_Epoch {
	const CONTRACT = 'mad4b.restore-authority-epoch.v1';
	const BINDING_CONTRACT = 'mad4b.restore-authority-epoch-binding.v1';
	const OPTION = 'mad4b_scp_restore_authority_epoch_binding_v1';
	private static $cache = null;

	public static function reset_request_cache() { self::$cache = null; return true; }

	public static function status( $initialize_if_empty = false, $refresh = false ) {
		if ( ! $refresh && is_array( self::$cache ) ) return self::$cache;
		$path = self::path();
		if ( is_wp_error( $path ) ) return self::blocked( array( $path->get_error_code() ), '', array(), array() );
		$external = self::read_external( $path );
		$binding = self::read_binding();
		if ( empty( $external ) && empty( $binding ) && $initialize_if_empty ) {
			$initialized = self::initialize( $path );
			if ( is_wp_error( $initialized ) ) return self::blocked( array( $initialized->get_error_code() ), $path, array(), array() );
			$external = self::read_external( $path );
			$binding = self::read_binding();
		}
		$blockers = array();
		$current_site_uuid = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( trim( (string) MAD4B_SCP_Site_Profile::site_uuid() ) ) : '';
		$current_origin_enrolled = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled();
		// Storage continuity and governed site enrollment are separate facts.
		// Diagnose a stale database even if the current profile is unavailable.
		// Neither fact alone authorizes recovery or mutation.
		$storage_blockers = array();
		$site_blockers = array();
		if ( empty( $external ) ) $storage_blockers[] = 'restore_epoch_external_missing';
		elseif ( ! self::record_valid( $external ) ) $storage_blockers[] = 'restore_epoch_external_invalid';
		if ( empty( $binding ) ) $storage_blockers[] = 'restore_epoch_database_binding_missing';
		elseif ( ! self::binding_valid( $binding ) ) $storage_blockers[] = 'restore_epoch_database_binding_invalid';
		if ( empty( $storage_blockers ) ) {
			foreach ( array( 'site_uuid', 'epoch', 'nonce_sha256', 'external_record_sha256' ) as $field ) {
				if ( ! hash_equals( (string) $external[$field], (string) $binding[$field] ) ) {
					$storage_blockers[] = 'restore_epoch_database_snapshot_detected';
					break;
				}
			}
		}
		if ( ! empty( $binding ) && preg_match( '/^[a-f0-9-]{36}$/', $current_site_uuid ) && ! hash_equals( $current_site_uuid, strtolower( (string) ( $binding['site_uuid'] ?? '' ) ) ) ) $site_blockers[] = 'restore_epoch_binding_site_identity_mismatch';
		if ( ! empty( $external ) && preg_match( '/^[a-f0-9-]{36}$/', $current_site_uuid ) && ! hash_equals( $current_site_uuid, strtolower( (string) ( $external['site_uuid'] ?? '' ) ) ) ) $site_blockers[] = 'restore_epoch_site_identity_mismatch';
		if ( ! empty( $external ) && ! $current_origin_enrolled ) $site_blockers[] = 'restore_epoch_site_not_enrolled';
		$blockers = array_merge( $storage_blockers, $site_blockers );
		// Distinguish recoverable evidence loss from confirmed identity conflicts.
		// Classification is diagnostic only and never authorizes mutation.
		$hard_conflicts = array( 'restore_epoch_database_snapshot_detected', 'restore_epoch_site_identity_mismatch', 'restore_epoch_binding_site_identity_mismatch', 'restore_epoch_external_invalid', 'restore_epoch_database_binding_invalid' );
		$recoverable_evidence = array( 'restore_epoch_external_missing', 'restore_epoch_database_binding_missing' );
		$has_conflict = (bool) array_intersect( $blockers, $hard_conflicts );
		$recoverable_only = ! empty( $blockers ) && ! array_diff( $blockers, $recoverable_evidence );
		$classification = empty( $blockers ) ? 'READY' : ( $recoverable_only ? 'DEGRADED_RECOVERABLE' : 'QUARANTINED' );
		$status = array(
			'contract' => self::CONTRACT,
			'path_configured' => '' !== $path,
			'path_sha256' => '' !== $path ? hash( 'sha256', $path ) : '',
			'outside_wordpress_root' => '' !== $path && ! self::path_within( $path, ABSPATH ),
			'external_record_present' => ! empty( $external ),
			'database_binding_present' => ! empty( $binding ),
			'site_uuid' => ! empty( $external['site_uuid'] ) ? (string) $external['site_uuid'] : '',
			'epoch' => ! empty( $external['epoch'] ) ? (int) $external['epoch'] : 0,
			'external_record_sha256' => ! empty( $external['external_record_sha256'] ) ? (string) $external['external_record_sha256'] : '',
			'blockers' => array_values( array_unique( $blockers ) ),
			'classification' => $classification,
			'storage_continuity_observed' => empty( $storage_blockers ),
			'storage_continuity_blockers' => $storage_blockers,
			'governed_site_identity_verified' => $current_origin_enrolled
				&& 1 === preg_match( '/^[a-f0-9-]{36}$/', $current_site_uuid ) && empty( $site_blockers ),
			'governed_site_identity_blockers' => $site_blockers,
			'storage_observation_authorizes_execution' => false,
			'mutation_blocked' => ! empty( $blockers ),
			'recovery_action' => $recoverable_only ? 'verify_independent_evidence_and_reconcile' : ( $has_conflict ? 'investigate_identity_conflict' : ( empty( $blockers ) ? 'none' : 'diagnose_enrollment_or_storage' ) ),
			'ready' => empty( $blockers ),
			'quarantined' => ! empty( $blockers ),
			'recovery_requires_write_disabled' => true,
			'authorizing' => false,
			'mutation_performed' => false,
		);
		self::$cache = $status;
		return $status;
	}

	public static function ensure_bound() {
		$status = self::status( true, true );
		if ( ! is_array( $status ) || empty( $status['ready'] ) ) {
			return new WP_Error(
				'mad4b_restore_epoch_not_ready',
				'Restore/authority epoch is not ready; governed mutation is quarantined.',
				array(
					'blockers' => is_array( $status ) && isset( $status['blockers'] ) ? $status['blockers'] : array( 'restore_epoch_unavailable' ),
					'reenrollment_required' => true,
					'blind_retry_allowed' => false,
					'authorizing' => false,
				)
			);
		}
		return $status;
	}

	/** Read-only physical corroboration of an existing epoch. Never
	 * initializes an epoch or changes the original authority contract. */
	public static function observe_existing_material():?array {
		global $wpdb;
		if(!current_user_can('manage_options')||!class_exists('MAD4B_SCP_Database_Topology')||
			!class_exists('MAD4B_SCP_Database_Transaction_Guard')||
			MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return null;
		$topology=MAD4B_SCP_Database_Topology::assert_write_ready(true);
		if(is_wp_error($topology)||$wpdb->options!==$wpdb->prefix.'options'||!preg_match('/^[A-Za-z0-9_]+$/D',$wpdb->options))return null;
		$path=self::path();if(is_wp_error($path))return null;
		$sample=static function()use($wpdb,$path){
			$external=self::read_external($path);
			$rows=$wpdb->get_results($wpdb->prepare("SELECT option_name,CASE WHEN OCTET_LENGTH(option_value)<=16384 THEN option_value ELSE NULL END AS option_value FROM {$wpdb->options} WHERE option_name=%s LIMIT 2",self::OPTION),ARRAY_A);
			if($wpdb->last_error||!is_array($rows)||count($rows)!==1||$rows[0]['option_name']!==self::OPTION||!is_string($raw=$rows[0]['option_value']))return null;
			$binding=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>16]);
			if(!self::record_valid($external)||!self::binding_valid($binding)||serialize($binding)!==$raw)return null;
			foreach(['site_uuid','epoch','nonce_sha256','external_record_sha256'] as $field)
				if((string)$external[$field] !== (string)$binding[$field])return null;
			return ['contract'=>self::CONTRACT,'site_uuid'=>$external['site_uuid'],'epoch'=>(int)$external['epoch'],'external_record_sha256'=>$external['external_record_sha256']];
		};
		$first=$sample();$status=self::status(false,true);
		if($first===null||empty($status['ready'])||$first['site_uuid']!==$status['site_uuid']||$first['epoch']!==$status['epoch']||
			$first['external_record_sha256']!==$status['external_record_sha256']||$first!==$sample()||
			is_wp_error(MAD4B_SCP_Database_Topology::assert_same_writer($topology))||
			MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return null;
		return $first;
	}

	public static function material() {
		$status = self::ensure_bound();
		if ( is_wp_error( $status ) ) return $status;
		return array(
			'contract' => self::CONTRACT,
			'site_uuid' => (string) $status['site_uuid'],
			'epoch' => (int) $status['epoch'],
			'external_record_sha256' => (string) $status['external_record_sha256'],
		);
	}

	public static function advance( $reason = 'governed_execution' ) {
		$current = self::ensure_bound();
		if ( is_wp_error( $current ) ) return $current;
		$path = self::path();
		if ( is_wp_error( $path ) ) return $path;
		$external = self::read_external( $path );
		if ( ! self::record_valid( $external ) ) return new WP_Error( 'mad4b_restore_epoch_external_invalid', 'Restore epoch external record is invalid.' );
		$next = self::make_record(
			(string) $external['site_uuid'],
			(int) $external['epoch'] + 1,
			(string) $external['external_record_sha256'],
			sanitize_key( (string) $reason )
		);
		if ( is_wp_error( $next ) ) return $next;
		$write = self::write_external( $path, $next );
		if ( is_wp_error( $write ) ) return $write;
		$bound = self::write_binding( $next );
		self::$cache = null;
		if ( is_wp_error( $bound ) ) {
			return new WP_Error(
				'mad4b_restore_epoch_database_binding_failed',
				'External restore epoch advanced but the database binding did not; governed mutation remains quarantined.',
				array( 'reconciliation_required' => true, 'blind_retry_allowed' => false, 'authorizing' => false )
			);
		}
		return self::material();
	}

	public static function acknowledge_restore_after_quarantine( $expected_external_record_sha256 ) {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'mad4b_restore_epoch_admin_required', 'Administrator capability is required to acknowledge a database restore.' );
		}
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() ) {
			return new WP_Error( 'mad4b_restore_epoch_reenrollment_required', 'Exact Site Profile enrollment is required before restore acknowledgement.' );
		}
		if ( MAD4B_SCP_Site_Profile::write_enabled() ) {
			return new WP_Error( 'mad4b_restore_epoch_write_must_be_disabled', 'Disable governed write authority before acknowledging a restored database.' );
		}
		$path = self::path();
		if ( is_wp_error( $path ) ) return $path;
		$external = self::read_external( $path );
		if ( ! self::record_valid( $external ) ) return new WP_Error( 'mad4b_restore_epoch_external_invalid', 'Restore epoch external record is invalid.' );
		$expected = strtolower( trim( (string) $expected_external_record_sha256 ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $expected, (string) $external['external_record_sha256'] ) ) {
			return new WP_Error( 'mad4b_restore_epoch_acknowledgement_stale', 'Restore acknowledgement does not match the current external epoch.' );
		}
		$reconciled = self::reconcile_restored_security_state( $external );
		if ( is_wp_error( $reconciled ) ) return $reconciled;
		$bound = self::write_binding( $external );
		self::$cache = null;
		if ( is_wp_error( $bound ) ) return $bound;
		return self::status( false, true );
	}

	/** Preview recovery from a DB binding; never asserts original-record continuity. */
	public static function database_binding_recovery_plan() {
		$status = self::status( false, true );
		$binding = self::read_binding();
		if ( ! empty( $status['external_record_present'] ) ) return new WP_Error( 'mad4b_restore_recovery_external_exists', 'Existing external evidence must be investigated, not overwritten.' );
		if ( ! self::binding_valid( $binding ) ) return new WP_Error( 'mad4b_restore_recovery_binding_invalid', 'Valid database binding required.' );
		if ( ! empty( array_diff( (array) $status['blockers'], array( 'restore_epoch_external_missing' ) ) ) ) return new WP_Error( 'mad4b_restore_recovery_conflicting_blockers', 'Unrelated blockers prohibit database-derived recovery.' );
		$site = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( (string) MAD4B_SCP_Site_Profile::site_uuid() ) : '';
		if ( ! hash_equals( $site, (string) $binding['site_uuid'] ) ) return new WP_Error( 'mad4b_restore_recovery_identity_mismatch', 'Database binding belongs to a different site.' );
		return array(
			'contract' => 'mad4b.restore-binding-recovery-plan.v1',
			'classification' => 'DEGRADED_RECOVERABLE',
			'method' => 'derive_new_epoch_from_database_binding',
			'previous_epoch' => (int) $binding['epoch'],
			'proposed_epoch' => (int) $binding['epoch'] + 1,
			'previous_record_sha256' => (string) $binding['external_record_sha256'],
			'original_continuity_proven' => false,
			'fresh_authorization_required' => true,
			'reconcile_outstanding_operations_first' => true,
			'write_authority_must_be_disabled' => true,
			'publication_authorized' => false,
			'mutation_performed' => false,
		);
	}

	/** Environment-neutral recovery policy; checks current security state and never grants writes. */
	public static function self_heal_plan() {
		$status = self::status( false, true );
		$binding = self::read_binding();
		$site = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( (string) MAD4B_SCP_Site_Profile::site_uuid() ) : '';
		$valid = self::binding_valid( $binding );
		$missing = empty( $status['external_record_present'] );
		$identity_changed = $valid && ! hash_equals( $site, strtolower( (string) $binding['site_uuid'] ) );
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$eligible = $missing && $valid && preg_match( '/^[a-f0-9-]{36}$/', $site );
		return array(
			'contract' => 'mad4b.restore-self-heal-plan.v1',
			'environment' => $environment,
			'method' => $eligible ? 'new_epoch_with_previous_database_fingerprint' : 'investigate_evidence',
			'candidate' => (bool) $eligible,
			'identity_changed' => $identity_changed,
			'previous_record_sha256' => $valid ? (string) $binding['external_record_sha256'] : '',
			'proposed_epoch' => $valid ? (int) $binding['epoch'] + 1 : null,
			'original_continuity_proven' => false,
			'needs_pending_operation_quarantine' => true,
			'requires_separate_write_authority' => true,
			'automatic_write_permitted' => false,
			'current_status' => $status['classification'] ?? 'QUARANTINED',
			'mutation_performed' => false,
		);
	}

	/** Explicit recovery entrypoint: fenced, environment-neutral, never an implicit write grant. */
	public static function recover_from_database_binding( $expected_previous_sha256, $accept_site_rebinding = false ) {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_restore_recovery_admin_required', 'Administrator authorization required.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || MAD4B_SCP_Site_Profile::write_enabled() ) return new WP_Error( 'mad4b_restore_recovery_write_must_be_disabled', 'Disable governed writing before recovery.' );
		if ( ! MAD4B_SCP_Site_Profile::origin_enrolled() ) return new WP_Error( 'mad4b_restore_recovery_enrollment_required', 'Exact enrolled site origin required.' );
		$status = self::status( false, true );
		$binding = self::read_binding();
		if ( ! empty( $status['external_record_present'] ) || ! self::binding_valid( $binding ) ) return new WP_Error( 'mad4b_restore_recovery_evidence_conflict', 'Missing external record and valid binding required.' );
		$expected = strtolower( trim( (string) $expected_previous_sha256 ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) || ! hash_equals( $expected, (string) $binding['external_record_sha256'] ) ) return new WP_Error( 'mad4b_restore_recovery_stale', 'Expected previous binding digest differs.' );
		$site = strtolower( (string) MAD4B_SCP_Site_Profile::site_uuid() );
		if ( ! preg_match( '/^[a-f0-9-]{36}$/D', $site ) ) return new WP_Error( 'mad4b_restore_recovery_site_invalid', 'Site identity unavailable.' );
		$changed = ! hash_equals( $site, strtolower( (string) $binding['site_uuid'] ) );
		if ( $changed && true !== $accept_site_rebinding ) return new WP_Error( 'mad4b_restore_recovery_site_rebinding_required', 'Site rebinding requires explicit acknowledgment.' );
		$allowed = array( 'restore_epoch_external_missing', 'restore_epoch_binding_site_identity_mismatch' );
		if ( array_diff( (array) $status['blockers'], $allowed ) ) return new WP_Error( 'mad4b_restore_recovery_unrelated_blockers', 'Other blockers require investigation.' );
		$path = self::path();
		if ( is_wp_error( $path ) ) return $path;
		if ( file_exists( $path ) ) return new WP_Error( 'mad4b_restore_recovery_external_race', 'External record appeared; will not overwrite.' );
		$next = self::make_record( $site, (int) $binding['epoch'] + 1, $expected, 'database_binding_recovery' );
		if ( is_wp_error( $next ) ) return $next;
		// Reconcile durable in-flight state before restoring any ability to write.
		$reconciled = self::reconcile_restored_security_state( $next );
		if ( is_wp_error( $reconciled ) ) return $reconciled;
		if ( file_exists( $path ) ) return new WP_Error( 'mad4b_restore_recovery_external_race', 'External record appeared after reconciliation.' );
		$write = self::write_external( $path, $next );
		if ( is_wp_error( $write ) ) return $write;
		$bound = self::write_binding( $next );
		self::$cache = null;
		if ( is_wp_error( $bound ) ) return new WP_Error( 'mad4b_restore_recovery_binding_uncertain', 'External record was written but binding confirmation failed; do not retry blindly.' );
		$verified = self::status( false, true );
		if ( empty( $verified['ready'] ) ) return new WP_Error( 'mad4b_restore_recovery_readback_failed', 'Readback did not prove epoch ready; reconciliation required.' );
		return array( 'contract' => 'mad4b.restore-recovery-receipt.v1', 'ready' => true, 'previous_sha256' => $expected, 'new_epoch' => (int) $next['epoch'], 'reconciliation' => $reconciled, 'write_granted' => false, 'publication_authorized' => false );
	}

	public static function external_path_for_test() { return self::path(); }

	private static function reconcile_restored_security_state( array $external ) {
		global $wpdb;
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) || ! method_exists( 'MAD4B_SCP_Schema', 'tables' ) ) {
			return new WP_Error( 'mad4b_restore_reconciliation_schema_unavailable', 'Restore reconciliation requires governance schema access.' );
		}
		if ( ! class_exists( 'MAD4B_SCP_Database_Transaction_Guard' ) ) {
			return new WP_Error( 'mad4b_restore_reconciliation_transaction_guard_unavailable', 'Restore reconciliation requires the database transaction guard.' );
		}
		$t = MAD4B_SCP_Schema::tables();
		$required = array( 'approvals', 'idempotency', 'work_leases' );
		$transaction = MAD4B_SCP_Database_Transaction_Guard::begin( 'restore_epoch_reconciliation', $required, true );
		if ( is_wp_error( $transaction ) ) return $transaction;
		$now_epoch = self::now_epoch();
		$now = gmdate( 'Y-m-d H:i:s', $now_epoch );
		$expired = gmdate( 'Y-m-d H:i:s', $now_epoch - 5 );
		$ref = 'restore_epoch:' . substr( (string) $external['external_record_sha256'], 0, 64 );
		try {
			$wpdb->last_error = '';
			$approval_update = $wpdb->query( "UPDATE {$t['approvals']} SET status='revoked' WHERE status IN ('pending','approved','executing')" );
			if ( false === $approval_update || '' !== trim( (string) $wpdb->last_error ) ) throw new RuntimeException( 'restore_approval_quarantine_failed:' . (string) $wpdb->last_error );

			$wpdb->last_error = '';
			$idempotency_update = $wpdb->query( $wpdb->prepare(
				"UPDATE {$t['idempotency']} SET status='pending',expires_at=%s,reconciliation_ref=%s,updated_at=%s WHERE status IN ('pending','completed','released_verified_no_effect')",
				$expired, $ref, $now
			) );
			if ( false === $idempotency_update || '' !== trim( (string) $wpdb->last_error ) ) throw new RuntimeException( 'restore_idempotency_quarantine_failed:' . (string) $wpdb->last_error );

			$wpdb->last_error = '';
			$lease_update = $wpdb->query( $wpdb->prepare(
				"UPDATE {$t['work_leases']} SET status='failed',reconciliation_ref=%s,updated_at=%s WHERE status='active'",
				$ref, $now
			) );
			if ( false === $lease_update || '' !== trim( (string) $wpdb->last_error ) ) throw new RuntimeException( 'restore_lease_quarantine_failed:' . (string) $wpdb->last_error );

			$committed = MAD4B_SCP_Database_Transaction_Guard::commit( $transaction );
			if ( is_wp_error( $committed ) ) return $committed;
		} catch ( Throwable $error ) {
			$rolled_back = MAD4B_SCP_Database_Transaction_Guard::rollback( $transaction );
			return new WP_Error(
				'mad4b_restore_reconciliation_failed',
				'Restored security state could not be quarantined durably.',
				array(
					'reason' => substr( $error->getMessage(), 0, 191 ),
					'rollback_verified' => true === $rolled_back,
					'reconciliation_required' => true,
					'blind_retry_allowed' => false,
				)
			);
		}

		if ( class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' ) ) {
			if ( function_exists( 'delete_option' ) ) delete_option( MAD4B_SCP_ChatGPT_Tool_Projection::OPTION );
			if ( function_exists( 'get_option' ) && false !== get_option( MAD4B_SCP_ChatGPT_Tool_Projection::OPTION, false ) ) {
				return new WP_Error( 'mad4b_restore_projection_quarantine_failed', 'Restored dynamic projection state could not be cleared; restore quarantine remains active.' );
			}
		}
		return array(
			'contract' => 'mad4b.restore-security-reconciliation.v1',
			'approval_rows_quarantined' => max( 0, (int) $approval_update ),
			'idempotency_rows_quarantined' => max( 0, (int) $idempotency_update ),
			'lease_rows_quarantined' => max( 0, (int) $lease_update ),
			'projection_cleared' => true,
			'write_remains_disabled' => true,
			'authorizing' => false,
		);
	}

	private static function initialize( $path ) {
		$site_uuid = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( trim( (string) MAD4B_SCP_Site_Profile::site_uuid() ) ) : '';
		if ( ! preg_match( '/^[a-f0-9-]{36}$/', $site_uuid ) ) return new WP_Error( 'mad4b_restore_epoch_site_identity_unavailable', 'Exact enrolled Site UUID is required to initialize restore epoch.' );
		if ( class_exists( 'MAD4B_SCP_Site_Profile' ) && ! MAD4B_SCP_Site_Profile::origin_enrolled() ) return new WP_Error( 'mad4b_restore_epoch_site_not_enrolled', 'Exact enrolled origin is required to initialize restore epoch.' );
		$record = self::make_record( $site_uuid, 1, '', 'initialize' );
		if ( is_wp_error( $record ) ) return $record;
		$write = self::write_external( $path, $record );
		if ( is_wp_error( $write ) ) return $write;
		return self::write_binding( $record );
	}

	private static function make_record( $site_uuid, $epoch, $previous_sha, $reason ) {
		$nonce = MAD4B_SCP_Entropy::hex( 'restore_epoch_nonce', 32 );
		if ( is_wp_error( $nonce ) ) return new WP_Error( 'mad4b_restore_epoch_nonce_unavailable', 'Restore epoch nonce could not be generated.' );
		$record = array(
			'contract' => self::CONTRACT,
			'site_uuid' => strtolower( (string) $site_uuid ),
			'epoch' => max( 1, (int) $epoch ),
			'nonce_sha256' => hash( 'sha256', $nonce ),
			'previous_external_record_sha256' => preg_match( '/^[a-f0-9]{64}$/', (string) $previous_sha ) ? strtolower( (string) $previous_sha ) : '',
			'reason' => sanitize_key( (string) $reason ),
			'updated_at' => gmdate( 'c', self::now_epoch() ),
		);
		$record['external_record_sha256'] = self::record_digest( $record );
		return $record;
	}

	private static function record_digest( array $record ) {
		$copy = $record;
		unset( $copy['external_record_sha256'] );
		ksort( $copy, SORT_STRING );
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $copy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $copy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? hash( 'sha256', $json ) : '';
	}

	private static function record_valid( $record ) {
		return is_array( $record )
			&& self::CONTRACT === ( isset( $record['contract'] ) ? (string) $record['contract'] : '' )
			&& preg_match( '/^[a-f0-9-]{36}$/', isset( $record['site_uuid'] ) ? (string) $record['site_uuid'] : '' )
			&& ! empty( $record['epoch'] )
			&& preg_match( '/^[a-f0-9]{64}$/', isset( $record['nonce_sha256'] ) ? (string) $record['nonce_sha256'] : '' )
			&& preg_match( '/^[a-f0-9]{64}$/', isset( $record['external_record_sha256'] ) ? (string) $record['external_record_sha256'] : '' )
			&& hash_equals( (string) $record['external_record_sha256'], self::record_digest( $record ) );
	}

	private static function binding_valid( $binding ) {
		return is_array( $binding )
			&& self::BINDING_CONTRACT === ( isset( $binding['contract'] ) ? (string) $binding['contract'] : '' )
			&& preg_match( '/^[a-f0-9-]{36}$/', isset( $binding['site_uuid'] ) ? (string) $binding['site_uuid'] : '' )
			&& ! empty( $binding['epoch'] )
			&& preg_match( '/^[a-f0-9]{64}$/', isset( $binding['nonce_sha256'] ) ? (string) $binding['nonce_sha256'] : '' )
			&& preg_match( '/^[a-f0-9]{64}$/', isset( $binding['external_record_sha256'] ) ? (string) $binding['external_record_sha256'] : '' );
	}

	private static function read_binding() {
		$value = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return is_array( $value ) ? $value : array();
	}

	private static function write_binding( array $record ) {
		$binding = array(
			'contract' => self::BINDING_CONTRACT,
			'site_uuid' => (string) $record['site_uuid'],
			'epoch' => (int) $record['epoch'],
			'nonce_sha256' => (string) $record['nonce_sha256'],
			'external_record_sha256' => (string) $record['external_record_sha256'],
			'bound_at' => gmdate( 'c', self::now_epoch() ),
		);
		$ok = function_exists( 'update_option' ) ? update_option( self::OPTION, $binding, false ) : false;
		$readback = self::read_binding();
		if ( false === $ok && empty( $readback ) ) return new WP_Error( 'mad4b_restore_epoch_database_binding_failed', 'Restore epoch database binding could not be persisted.' );
		foreach ( array( 'site_uuid', 'epoch', 'nonce_sha256', 'external_record_sha256' ) as $field ) {
			if ( (string) $binding[ $field ] !== (string) ( isset( $readback[ $field ] ) ? $readback[ $field ] : '' ) ) {
				return new WP_Error( 'mad4b_restore_epoch_database_binding_readback_failed', 'Restore epoch database binding readback mismatch.' );
			}
		}
		return true;
	}

	private static function read_external( $path ) {
		if ( '' === (string) $path || ! is_file( $path ) || ! is_readable( $path ) ) return array();
		$raw = file_get_contents( $path );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function write_external( $path, array $record ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0700, true ) && ! is_dir( $dir ) ) return new WP_Error( 'mad4b_restore_epoch_directory_unavailable', 'Restore epoch directory could not be created.' );
		@chmod( $dir, 0700 );
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) return new WP_Error( 'mad4b_restore_epoch_encode_failed', 'Restore epoch record could not be encoded.' );
		$tmp = $path . '.tmp.' . ( function_exists( 'getmypid' ) ? (int) getmypid() : 0 );
		if ( false === @file_put_contents( $tmp, $json . "\n", LOCK_EX ) ) return new WP_Error( 'mad4b_restore_epoch_write_failed', 'Restore epoch external record could not be written.' );
		@chmod( $tmp, 0600 );
		if ( ! @rename( $tmp, $path ) ) { @unlink( $tmp ); return new WP_Error( 'mad4b_restore_epoch_rename_failed', 'Restore epoch external record could not be atomically installed.' ); }
		@chmod( $path, 0600 );
		$readback = self::read_external( $path );
		if ( ! self::record_valid( $readback ) || ! hash_equals( (string) $record['external_record_sha256'], (string) $readback['external_record_sha256'] ) ) {
			return new WP_Error( 'mad4b_restore_epoch_external_readback_failed', 'Restore epoch external readback mismatch.' );
		}
		return true;
	}

	private static function path() {
		if ( defined( 'MAD4B_SCP_RESTORE_EPOCH_PATH' ) ) {
			$path = trim( (string) constant( 'MAD4B_SCP_RESTORE_EPOCH_PATH' ) );
		} else {
			if ( ! class_exists( 'MAD4B_SCP_Local_OAuth_Key_Path_Policy' ) ) return new WP_Error( 'mad4b_restore_epoch_path_policy_unavailable', 'Safe external path policy is unavailable.' );
			$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? trim( (string) $_SERVER['DOCUMENT_ROOT'] ) : '';
			$key_path = MAD4B_SCP_Local_OAuth_Key_Path_Policy::safe_default_path_for_roots( ABSPATH, $document_root );
			if ( is_wp_error( $key_path ) ) return new WP_Error( 'mad4b_restore_epoch_path_unavailable', 'Safe restore epoch path could not be derived.' );
			$path = dirname( $key_path ) . '/restore-authority-epoch.json';
		}
		if ( ! self::absolute_path( $path ) ) return new WP_Error( 'mad4b_restore_epoch_path_invalid', 'Restore epoch path must be absolute.' );
		if ( self::path_within( $path, ABSPATH ) ) return new WP_Error( 'mad4b_restore_epoch_path_inside_wordpress', 'Restore epoch must live outside the WordPress root.' );
		$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? trim( (string) $_SERVER['DOCUMENT_ROOT'] ) : '';
		if ( '' !== $document_root && self::path_within( $path, $document_root ) ) return new WP_Error( 'mad4b_restore_epoch_path_inside_document_root', 'Restore epoch must live outside the HTTP document root.' );
		return $path;
	}

	private static function blocked( array $blockers, $path, array $external, array $binding ) {
		return array(
			'contract' => self::CONTRACT,
			'path_configured' => '' !== (string) $path,
			'external_record_present' => ! empty( $external ),
			'database_binding_present' => ! empty( $binding ),
			'blockers' => array_values( array_unique( $blockers ) ),
			'ready' => false,
			'quarantined' => true,
			'authorizing' => false,
			'mutation_performed' => false,
		);
	}

	private static function now_epoch() { return (int) MAD4B_SCP_Time_Policy::now_epoch(); }
	private static function absolute_path( $path ) { return 1 === preg_match( '#^(?:[A-Za-z]:[\\\\/]|/)#', (string) $path ); }
	private static function path_within( $path, $root ) {
		$path = str_replace( '\\', '/', (string) $path );
		$root = rtrim( str_replace( '\\', '/', (string) $root ), '/' ) . '/';
		if ( preg_match( '#^[A-Za-z]:/#', $path ) ) { $path = strtolower( $path ); $root = strtolower( $root ); }
		return 0 === strpos( $path, $root );
	}
}
