<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Bounded, idempotent schema reconciliation across same-version package replacements. */
final class MAD4B_SCP_Schema_Lifecycle {
	const CONTRACT = 'mad4b.schema-lifecycle.v1';
	const STATE_OPTION = 'mad4b_scp_schema_lifecycle_v1';
	const CRON_HOOK = 'mad4b_scp_schema_lifecycle_reconcile';
	const LOCK_OPTION = 'mad4b_scp_runtime_maintenance_lock_v1';
	private static $package_identity = '';
	private static $active_lock_token = '';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ), 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_reconcile_admin_lifecycle' ), 2 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'reconcile_scheduled' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 20, 2 );
	}

	public static function package_identity() {
		if ( '' !== self::$package_identity ) return self::$package_identity;
		// Schema convergence follows the migration contract, not the plugin release.
		// A code-only upgrade never invalidates an applied schema marker.
		// Existing release-keyed markers reconcile once; physical readiness and
		// the persisted migration receipt remain independently mandatory.
		self::$package_identity = hash( 'sha256', implode( "\0", array(
			self::CONTRACT,
			(string) MAD4B_SCP_Schema::VERSION,
			(string) MAD4B_SCP_Schema::MIGRATION_ID,
			method_exists( 'MAD4B_SCP_Schema', 'migration_contract_sha256' ) ? (string) MAD4B_SCP_Schema::migration_contract_sha256() : '',
		) ) );
		return self::$package_identity;
	}

	public static function mark_current_package_applied( $source = 'lifecycle' ) {
		return true === self::complete_after_schema( $source );
	}

	/** Finalize an already installed schema; activation preserves its original
	 * fresh storage checks even if a previous completion marker exists. */
	public static function complete_after_schema( $source = 'lifecycle' ) {
		if ( ! MAD4B_SCP_Schema::is_ready() || ! MAD4B_SCP_Schema::critical_ready() )
			return new WP_Error( 'mad4b_schema_lifecycle_physical_readback_failed', 'Schema lifecycle requires a ready physical schema.' );
		return self::complete_installed_schema( $source, 'activation' === sanitize_key( (string) $source ) );
	}

	private static function attempt_state( $source ) {
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) ) $state = array();
		$state['contract'] = self::CONTRACT;
		$state['schema_version'] = MAD4B_SCP_Schema::VERSION;
		$state['package_identity'] = self::package_identity();
		$state['source'] = sanitize_key( (string) $source );
		$state['attempted_at'] = gmdate( 'c' );
		return $state;
	}

	private static function complete_installed_schema( $source, $recheck_storage ) {
		if ( ! MAD4B_SCP_Schema::is_ready() || ! MAD4B_SCP_Schema::critical_ready() )
			return self::record_failure( self::attempt_state( $source ), 'blocked',
				new WP_Error( 'mad4b_schema_lifecycle_physical_readback_failed', 'Schema lifecycle requires a ready physical schema.' ) );
		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) ) $state = array();
		// An unchanged, already finalized package does not need a new
		// completion timestamp or another option write on every convergence.
		$already_complete = self::completion_matches( $state );
		if ( $already_complete && ! $recheck_storage ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return true;
		}
		$state = self::attempt_state( $source );
		// A physical schema alone is not a completed lifecycle. Reuse the
		// original audit/keyring preparation before publishing a fresh marker.
		$prepared = self::prepare_lifecycle_storage( $state );
		if ( true !== $prepared ) return $prepared;
		if ( $already_complete ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return true;
		}
		$state = self::completed_state( $state );
		if ( ! self::persist_completion( $state ) )
			return new WP_Error( 'mad4b_schema_lifecycle_completion_readback_failed', 'Schema lifecycle completion could not be verified in persistent storage.' );
		return true;
	}

	/** Package/schema metadata only; never changes execution authority. */
	private static function completion_matches( array $state ) {
		return self::CONTRACT === ( $state['contract'] ?? null )
			&& 'ready' === ( $state['state'] ?? null )
			&& '' === ( $state['error_code'] ?? null )
			&& 0 === ( $state['attempts'] ?? null )
			&& 0 === ( $state['next_attempt_at'] ?? null )
			&& MAD4B_SCP_Schema::VERSION === ( $state['schema_version'] ?? null )
			&& self::package_identity() === ( $state['package_identity'] ?? null )
			&& self::package_identity() === ( $state['applied_package_identity'] ?? null );
	}

	private static function persist_completion( array $state ) {
		update_option( self::STATE_OPTION, $state, false );
		$stored = get_option( self::STATE_OPTION, null );
		if ( ! is_array( $stored ) || $stored !== $state || ! self::completion_matches( $stored ) ) return false;
		wp_clear_scheduled_hook( self::CRON_HOOK );
		return true;
	}

	public static function needs_reconciliation() {
		$state = get_option( self::STATE_OPTION, array() );
		$applied = is_array( $state ) && isset( $state['applied_package_identity'] ) ? strtolower( (string) $state['applied_package_identity'] ) : '';
		// Legacy completion markers remain readable; an explicitly failed
		// lifecycle state must not be hidden by its previous applied identity.
		$phase = is_array( $state ) ? ( $state['state'] ?? '' ) : '';
		return ! MAD4B_SCP_Schema::is_ready() || ! hash_equals( self::package_identity(), $applied )
			|| ( '' !== $phase && 'ready' !== $phase );
	}

	private static function restart_grace() {
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Convergence' ) || ! method_exists( 'MAD4B_SCP_Runtime_Convergence', 'restart_grace_status' ) ) {
			return array( 'active' => false, 'retry_after_seconds' => 0, 'resume_not_before' => 0 );
		}
		$status = MAD4B_SCP_Runtime_Convergence::restart_grace_status();
		return is_array( $status ) ? $status : array( 'active' => false, 'retry_after_seconds' => 0, 'resume_not_before' => 0 );
	}

	public static function maybe_schedule() {
		// Isolated VPS local-site frontend GET/HEAD traffic is presentation,
		// not an implicit schema-migration worker. This optimization is only
		// active for an explicitly bound Local Client identity. WP-CLI,
		// scheduled tasks, AJAX, REST, admin and explicit reconciler calls
		// retain their previous governed scheduling and write boundaries.
		if ( function_exists( 'wp_get_environment_type' )
			&& 'local' === wp_get_environment_type()
			&& class_exists( 'MAD4B_SCP_Local_Client', false )
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! ( defined( 'DOING_CRON' ) && DOING_CRON )
			&& ! ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& function_exists( 'is_admin' ) && ! is_admin()
			&& in_array( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true )
			&& MAD4B_SCP_Local_Client::bound() ) return;
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false ) && MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath() ) return;
		// A self-update that requires manual operator resumption must not
		// repeatedly construct the full Runtime readiness graph on normal
		// frontend init merely to discover the already-persisted STOP state.
		// Keep the checkpoint, kill switch, explicit reconciler and other
		// authority gates intact. Only defer automatic schema scheduling.
		if ( class_exists( 'MAD4B_SCP_Runtime_Convergence', false ) ) {
			$checkpoint = get_option( MAD4B_SCP_Runtime_Convergence::CHECKPOINT_OPTION, array() );
			if ( is_array( $checkpoint )
				&& 'self_update' === ( $checkpoint['source'] ?? '' )
				&& 'pending_manual_resume' === ( $checkpoint['state'] ?? '' )
				&& ! empty( $checkpoint['resume_blocker'] ) ) return;
		}
		$grace = self::restart_grace();
		if ( ! empty( $grace['active'] ) ) return;
		if ( ! self::needs_reconciliation() || ! self::retry_due() ) return;
		if ( false !== wp_next_scheduled( self::CRON_HOOK ) ) return;
		wp_schedule_single_event( time() + 5, self::CRON_HOOK );
	}

	public static function reconcile_scheduled() {
		// An already-applied schema has no work to defer or reschedule.
		// Pending schema work still passes the original restart grace and lease.
		if ( ! self::needs_reconciliation() ) return;
		$grace = self::restart_grace();
		if ( ! empty( $grace['active'] ) ) {
			$not_before = isset( $grace['resume_not_before'] ) ? absint( $grace['resume_not_before'] ) : 0;
			if ( $not_before > time() && false === wp_next_scheduled( self::CRON_HOOK ) ) wp_schedule_single_event( $not_before, self::CRON_HOOK );
			return;
		}
		if ( ! self::needs_reconciliation() || ! self::retry_due() ) return;
		self::reconcile( 'scheduled' );
	}

	public static function maybe_reconcile_admin_lifecycle() {
        // Native wp-admin GET/HEAD is presentation, never a database migration
        // worker. Reconciliation remains available through scheduled lifecycle,
        // explicit mutation and CLI, with the existing maintenance lease.
        $method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] )
            ? strtoupper( trim( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
        if ( in_array( $method, array( 'GET', 'HEAD' ), true ) ) return;
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) return;
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) return;
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) return;
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) return;
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false ) && MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath() ) return;
		$grace = self::restart_grace();
		if ( ! empty( $grace['active'] ) ) return;
		if ( ! self::needs_reconciliation() || ! self::retry_due() ) return;
		self::reconcile( 'admin_package_lifecycle' );
	}

	private static function retry_due() {
		$state = get_option( self::STATE_OPTION, array() );
		$next = is_array( $state ) && isset( $state['next_attempt_at'] ) ? absint( $state['next_attempt_at'] ) : 0;
		return 0 === $next || time() >= $next;
	}

	private static function acquire_lock() {
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) return '';
		$lease = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'schema_lifecycle' );
		if ( is_wp_error( $lease ) ) return '';
		self::$active_lock_token = (string) $lease;
		return self::$active_lock_token;
	}

	private static function refresh_lock( $token ) {
		return class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' )
			? MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $token, 'schema_lifecycle' )
			: new WP_Error( 'mad4b_schema_lifecycle_lock_failed', 'Runtime maintenance lease coordinator is unavailable.' );
	}

	private static function release_lock( $token ) {
		if ( class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) MAD4B_SCP_Runtime_Maintenance_Lease::release( $token, 'schema_lifecycle' );
		if ( hash_equals( (string) self::$active_lock_token, (string) $token ) ) self::$active_lock_token = '';
	}

	public static function after_upgrade( $upgrader, $hook_extra ) {
		// Governed self-update owns post-install convergence. Scheduling another
		// schema job from Plugin_Upgrader here creates a worker/DB race exactly at
		// the reconnect boundary, so defer that path to Runtime Convergence.
		if ( class_exists( 'MAD4B_SCP_Self_Update' )
			&& method_exists( 'MAD4B_SCP_Self_Update', 'managed_apply_in_progress' )
			&& MAD4B_SCP_Self_Update::managed_apply_in_progress() ) return;
		if ( ! is_array( $hook_extra ) || 'plugin' !== ( isset( $hook_extra['type'] ) ? (string) $hook_extra['type'] : '' ) ) return;
		$current = defined( 'MAD4B_SCP_FILE' ) && function_exists( 'plugin_basename' ) ? plugin_basename( MAD4B_SCP_FILE ) : '';
		$targets = array();
		if ( isset( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) $targets[] = (string) $hook_extra['plugin'];
		if ( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) $targets = array_merge( $targets, array_map( 'strval', $hook_extra['plugins'] ) );
		if ( '' === $current || ! in_array( $current, array_values( array_unique( $targets ) ), true ) ) return;
		self::$package_identity = '';
		if ( false === wp_next_scheduled( self::CRON_HOOK ) ) wp_schedule_single_event( time() + 1, self::CRON_HOOK );
	}

	public static function reconcile( $source = 'scheduled' ) {
		$owned_here = false;
		if ( '' === self::$active_lock_token ) {
			$lock = self::acquire_lock();
			if ( '' === $lock ) return new WP_Error( 'mad4b_schema_lifecycle_busy', 'Schema reconciliation is waiting for the shared runtime maintenance lease.' );
			$owned_here = true;
		}
		try {
			return self::reconcile_locked( $source );
		} finally {
			if ( $owned_here && '' !== self::$active_lock_token ) self::release_lock( self::$active_lock_token );
		}
	}

	/** One failure transition for schema, audit and receipt-crypto preparation. */
	private static function record_failure( array $state, $phase, $error ) {
		$state['state'] = $phase;
		$state['error_code'] = sanitize_key( (string) $error->get_error_code() );
		$state['attempts'] = min( 10, 1 + absint( $state['attempts'] ?? 0 ) );
		$delay = 'crypto_blocked' === $phase ? MINUTE_IN_SECONDS
			: min( HOUR_IN_SECONDS, max( MINUTE_IN_SECONDS, MINUTE_IN_SECONDS * ( 1 << min( 5, $state['attempts'] - 1 ) ) ) );
		$state['next_attempt_at'] = time() + $delay;
		update_option( self::STATE_OPTION, $state, false );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( $state['next_attempt_at'], self::CRON_HOOK );
		return $error;
	}

	/** Shared preparation and completion for existing lifecycle callers. */
	private static function prepare_lifecycle_storage( array $state ) {
		$audit = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::ensure_head_initialized() : true;
		if ( is_wp_error( $audit ) ) return self::record_failure( $state, 'audit_blocked', $audit );
		if ( class_exists( 'MAD4B_SCP_Crypto_Profile' ) ) {
			$profile_id = MAD4B_SCP_Crypto_Profile::default_profile( 'execution_receipt' );
			$crypto = is_wp_error( $profile_id ) ? $profile_id : MAD4B_SCP_Crypto_Profile::provision_for_lifecycle( $profile_id );
			if ( is_wp_error( $crypto ) ) return self::record_failure( $state, 'crypto_blocked', $crypto );
		}
		return true;
	}

	private static function completed_state( array $state ) {
		$state['state'] = 'ready';
		$state['error_code'] = '';
		$state['attempts'] = 0;
		$state['next_attempt_at'] = 0;
		$state['applied_package_identity'] = self::package_identity();
		$state['completed_at'] = gmdate( 'c' );
		return $state;
	}

	private static function reconcile_locked( $source = 'scheduled' ) {
		$source = sanitize_key( (string) $source );
		if ( 'scheduled' === $source && ! self::retry_due() ) {
			$state = get_option( self::STATE_OPTION, array() );
			$next = is_array( $state ) && isset( $state['next_attempt_at'] ) ? absint( $state['next_attempt_at'] ) : 0;
			if ( $next > time() && false === wp_next_scheduled( self::CRON_HOOK ) ) wp_schedule_single_event( $next, self::CRON_HOOK );
			return false;
		}
		if ( '' !== self::$active_lock_token ) {
			$lease_refresh = self::refresh_lock( self::$active_lock_token );
			if ( is_wp_error( $lease_refresh ) ) return $lease_refresh;
		}
		$result = MAD4B_SCP_Schema::install_or_upgrade();
		if ( is_wp_error( $result ) ) return self::record_failure( self::attempt_state( $source ), 'blocked', $result );
		if ( '' !== self::$active_lock_token ) {
			$lease_refresh = self::refresh_lock( self::$active_lock_token );
			if ( is_wp_error( $lease_refresh ) ) return $lease_refresh;
		}
		$completion = self::complete_installed_schema( $source, true );
		if ( true !== $completion ) return $completion;
		if ( class_exists( 'MAD4B_SCP_Runtime_Convergence' ) && method_exists( 'MAD4B_SCP_Runtime_Convergence', 'mark_activation_pending' ) ) MAD4B_SCP_Runtime_Convergence::mark_activation_pending();
		return true;
	}
}
