<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Query Monitor-backed Live Acceptance warning evidence.
 *
 * Query Monitor already owns the doing_it_wrong/deprecation hooks and preserves
 * the original filtered call stack. MAD4B must not register duplicate listeners
 * on those hooks because its observer frame can contaminate attribution and it
 * appears as a concerned-hook owner in Query Monitor itself. This bridge removes
 * those duplicate listeners and imports Query Monitor's current-request evidence
 * just before the HTML dispatcher processes/output its collectors.
 */
final class MAD4B_SCP_Query_Monitor_Evidence_Bridge {
	const CONTRACT = 'mad4b.query-monitor-collector-bridge.v1';
	const ATTRIBUTION_CONTRACT = 'mad4b.query-monitor-db-attribution.v1';
	const ATTRIBUTION_OPTION = 'mad4b_scp_qm_db_attribution_v1';
	const ATTRIBUTION_LOADER_MARKER = 'MAD4B bounded Query Monitor db.php loader v1';
	const COLLECTOR_ID = 'doing_it_wrong';

	private static $booted = false;
	private static $captured = false;
	private static $request_sample_id = '';
	private static $last_capture_telemetry = null;
	private static $last_capture_build = '';
	private static $last_capture_class = '';
	private static $request_build_fingerprint = '';
	private static $request_package_identity_token = '';
	private static $native_probe_query_rows = array();
	private static $native_probe_query_capture = false;

	public static function boot_early() {
		if ( self::$booted ) return;
		self::$booted = true;
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) ) return;

		// Build/provenance identity is intentionally lazy. Foreign wp-admin pages
		// (WPML, Elementor, JetEngine, WooCommerce, etc.) must not pay any MAD4B
		// filesystem/provenance cost merely because this bridge is loaded.
		// Query Monitor already owns these concern hooks. Keeping MAD4B listeners on
		// them makes MAD4B show up in "Hooks in Use" and makes a self-frame available
		// to the legacy classifier. Remove only our exact callbacks/priorities.
		foreach ( self::legacy_observer_hooks() as $hook => $callback ) {
			remove_action( $hook, array( 'MAD4B_SCP_Live_Acceptance_Observer', $callback ), PHP_INT_MAX );
		}

		// The legacy observer dirties request-local telemetry during bootstrap. The
		// bridge owns persistence now so that collector-derived evidence cannot be
		// overwritten later by the legacy shutdown flush.
		remove_action( 'shutdown', array( 'MAD4B_SCP_Live_Acceptance_Observer', 'flush_observation' ), PHP_INT_MAX );
		add_action( 'shutdown', array( __CLASS__, 'capture_and_flush' ), 8 );
		// Query Monitor's HTML dispatcher processes all collectors on shutdown priority 9
		// before applying qm/outputter/html. Complete only the HTTP profile there so
		// MAD4B never forces QM_Collectors::process() or changes Query Monitor lifecycle.
		add_filter( 'qm/outputter/html', array( __CLASS__, 'capture_processed_http_profile' ), PHP_INT_MAX, 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_enable_db_attribution' ), 1 );
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_capture_native_wpdb_queries' ), 0 );
	}


    /**
     * Native WordPress DB attribution on an *existing, exact, signed* Staging
     * frontend browser probe only. Ordinary public views pay no option read,
     * no SAVEQUERIES overhead and no query hook. The original wpdb object is
     * reused; no DB drop-in, database schema, cache policy or SQL mutation.
     */
    public static function maybe_capture_native_wpdb_queries() {
        global $wpdb;
        // This first check must be cheap: it runs on every plugin request.
        if ( empty( $_GET['mad4b_frontend_probe'] )
            || ! is_string( $_GET['mad4b_frontend_probe'] )
            || ! preg_match( '/^[a-f0-9-]{36}$/D', strtolower( trim( $_GET['mad4b_frontend_probe'] ) ) )
            || ( function_exists( 'is_admin' ) && is_admin() )
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( defined( 'DOING_CRON' ) && DOING_CRON )
            || ! class_exists( 'MAD4B_SCP_Site_Profile', false )
            || 'staging' !== MAD4B_SCP_Site_Profile::current_environment()
            || ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false )
            || ! MAD4B_SCP_Live_Acceptance_Observer::staging_capture_allowed()
            || '' === self::request_frontend_probe_hash()
            || ! is_object( $wpdb ) ) return false;
        // WordPress uses SAVEQUERIES on supported builds. QM_DB can discard its
        // raw rows after qm/cease; observe native log_query_custom_data before
        // that happens, without re-enabling QM, its output or its collectors.
        if ( defined( 'SAVEQUERIES' ) && SAVEQUERIES ) {
            self::$native_probe_query_capture = true;
            add_filter( 'log_query_custom_data', array( __CLASS__, 'capture_native_probe_query' ), PHP_INT_MAX, 4 );
            return true;
        }
        if ( ! property_exists( $wpdb, 'save_queries' ) ) return false;
        if ( ! empty( $wpdb->save_queries ) ) return true;
        $wpdb->save_queries = true;
        // Compatibility with providers exposing a mutable save_queries flag.
        // Bounded sample: stop collecting after at most 400 DB requests to
        // avoid turning a slow page into an unbounded memory diagnostic.
        add_filter( 'query', array( __CLASS__, 'limit_native_wpdb_query_capture' ), PHP_INT_MAX, 1 );
        return true;
    }

    /** Retain only a fingerprint, elapsed time and sanitized caller in memory. */
    public static function capture_native_probe_query( $data, $sql, $elapsed, $callstack ) {
        if ( ! self::$native_probe_query_capture ) return $data;
        if ( is_string( $sql ) && is_numeric( $elapsed ) && is_string( $callstack ) ) {
            $parts = array_values( array_filter( array_map( 'trim', explode( ',', $callstack ) ) ) );
            $caller = $parts ? self::safe_identifier( self::strip_call_syntax( (string) end( $parts ) ) ) : '';
            self::$native_probe_query_rows[] = array(
                'query_fingerprint' => hash( 'sha256', trim( $sql ) ),
                'elapsed' => max( 0.0, (float) $elapsed ),
                'debug' => $caller,
            );
        }
        if ( count( self::$native_probe_query_rows ) >= 400 ) {
            self::$native_probe_query_capture = false;
            remove_filter( 'log_query_custom_data', array( __CLASS__, __FUNCTION__ ), PHP_INT_MAX );
        }
        return $data;
    }

    public static function limit_native_wpdb_query_capture( $sql ) {
        global $wpdb;
        if ( is_object( $wpdb ) && property_exists( $wpdb, 'save_queries' )
            && isset( $wpdb->queries ) && is_array( $wpdb->queries )
            && count( $wpdb->queries ) >= 400 ) {
            $wpdb->save_queries = false;
            remove_filter( 'query', array( __CLASS__, __FUNCTION__ ), PHP_INT_MAX );
        }
        return $sql;
    }

	public static function db_attribution_status() {
		$dropin = defined( 'WP_CONTENT_DIR' ) ? trailingslashit( WP_CONTENT_DIR ) . 'db.php' : '';
		$source = defined( 'WP_PLUGIN_DIR' ) ? trailingslashit( WP_PLUGIN_DIR ) . 'query-monitor/wp-content/db.php' : '';
		$dropin_exists = '' !== $dropin && ( file_exists( $dropin ) || is_link( $dropin ) );
		$source_exists = '' !== $source && is_readable( $source );
		$ownership = 'none';
		$owned = false;
		if ( $dropin_exists && $source_exists ) {
			$dropin_real = realpath( $dropin );
			$source_real = realpath( $source );
			if ( false !== $dropin_real && false !== $source_real && hash_equals( wp_normalize_path( $source_real ), wp_normalize_path( $dropin_real ) ) ) {
				$owned = true;
				$ownership = 'query_monitor_symlink';
			}
		}
		if ( $dropin_exists && ! $owned && is_readable( $dropin ) ) {
			$contents = file_get_contents( $dropin );
			$loader = self::bounded_loader_contents();
			if ( is_string( $contents ) && hash_equals( hash( 'sha256', $loader ), hash( 'sha256', $contents ) ) ) {
				$owned = true;
				$ownership = 'mad4b_bounded_loader';
			} elseif ( $source_exists && is_string( $contents ) ) {
				$source_hash = hash_file( 'sha256', $source );
				$dropin_hash = hash_file( 'sha256', $dropin );
				if ( is_string( $source_hash ) && is_string( $dropin_hash ) && hash_equals( $source_hash, $dropin_hash ) ) {
					$owned = true;
					$ownership = 'query_monitor_exact_copy';
				}
			}
		}
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( class_exists( 'MAD4B_SCP_Site_Profile' ) ? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() ) : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' ) );
		$file_mods_allowed = ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$symlink_available = function_exists( 'symlink' ) && ( ! function_exists( 'apply_filters' ) || (bool) apply_filters( 'mad4b_qm_symlink_available', true ) );
		$loader_available = function_exists( 'fopen' ) && function_exists( 'fwrite' ) && ( ! function_exists( 'apply_filters' ) || (bool) apply_filters( 'mad4b_qm_bounded_loader_available', true ) );
		$writable = defined( 'WP_CONTENT_DIR' ) && is_dir( WP_CONTENT_DIR ) && is_writable( WP_CONTENT_DIR );
		$ready = class_exists( 'QM_DB', false );
		$bootstrap_available = $symlink_available || $loader_available;
		$state = $ready ? 'ready'
			: ( $dropin_exists && ! $owned ? 'conflicting_db_dropin'
			: ( $dropin_exists && $owned ? 'query_monitor_dropin_reload_required'
			: ( ! defined( 'QM_VERSION' ) ? 'query_monitor_inactive'
			: ( ! $source_exists ? 'query_monitor_dropin_source_missing'
			: ( ! $file_mods_allowed ? 'file_modifications_disabled'
			: ( ! $bootstrap_available ? 'attribution_bootstrap_unavailable'
			: ( ! $writable ? 'wp_content_not_writable' : 'enablement_available' ) ) ) ) ) ) );
		return array(
			'contract' => self::ATTRIBUTION_CONTRACT,
			'read_only' => true,
			'mutation_performed' => false,
			'environment' => $environment,
			'query_monitor_active' => defined( 'QM_VERSION' ),
			'qm_db_active' => $ready,
			'dropin_exists' => $dropin_exists,
			'dropin_owned_by_query_monitor' => $owned,
			'dropin_ownership' => $ownership,
			'dropin_conflict' => $dropin_exists && ! $owned,
			'dropin_source_exists' => $source_exists,
			'file_modifications_allowed' => $file_mods_allowed,
			'symlink_available' => $symlink_available,
			'bounded_loader_available' => $loader_available,
			'bootstrap_available' => $bootstrap_available,
			'wp_content_writable' => $writable,
			'safe_to_enable' => 'staging' === $environment && defined( 'QM_VERSION' ) && $source_exists && ! $dropin_exists && $file_mods_allowed && $bootstrap_available && $writable,
			'ready' => $ready,
			'state' => $state,
			'caller_component_trace_expected' => $ready,
			'production_changed' => false,
		);
	}

	public static function maybe_enable_db_attribution() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) return array( 'state' => 'deferred_non_admin', 'mutation_performed' => false );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		// Guard before touching db.php, Query Monitor source paths or filesystem
		// ownership evidence. Foreign wp-admin pages are never instrumentation jobs.
		if ( 0 !== strpos( $page, 'mad4b-control-plane' ) ) return array( 'state' => 'deferred_foreign_admin_surface', 'mutation_performed' => false );
		// Passive Control Plane GET/HEAD pages are request-serving views, not
		// instrumentation bootstrap jobs. Do not inspect/create db.php, read Query
		// Monitor loader files or persist attribution bootstrap state before render.
		$passive_admin = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath();
		if ( ! $passive_admin ) {
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( trim( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
			$passive_admin = in_array( $method, array( 'GET', 'HEAD' ), true )
				&& ( 'mad4b-control-plane' === $page
					|| 0 === strpos( $page, 'mad4b-control-plane-' )
					|| in_array( $page, array( 'mad4b-adapter-coverage', 'mad4b-runtime-components', 'mad4b-approval-decisions' ), true ) );
		}
		if ( $passive_admin ) {
			return array( 'state' => 'deferred_passive_mad4b_admin', 'mutation_performed' => false );
		}
		return self::enable_db_attribution_explicit();
	}

	/**
	 * Explicit governed Staging bootstrap used by both MAD4B wp-admin and the
	 * semantic remote maintenance surface. Ordinary frontend, REST, MCP and
	 * foreign wp-admin requests never call this method implicitly.
	 */
	public static function enable_db_attribution_explicit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'mad4b_qm_db_attribution_admin_required', 'Administrator capability is required to bootstrap Query Monitor DB attribution.' );
		}

		$status = self::db_attribution_status();
		if ( 'staging' !== (string) $status['environment'] ) return $status;
		if ( ! empty( $status['ready'] ) || empty( $status['safe_to_enable'] ) ) return $status;
		if ( ! defined( 'WP_CONTENT_DIR' ) || ! defined( 'WP_PLUGIN_DIR' ) ) return $status;

		$dropin = trailingslashit( WP_CONTENT_DIR ) . 'db.php';
		$source = trailingslashit( WP_PLUGIN_DIR ) . 'query-monitor/wp-content/db.php';
		if ( file_exists( $dropin ) || is_link( $dropin ) || ! is_readable( $source ) ) return self::db_attribution_status();

		$created = false;
		$method = '';
		$error = '';
		if ( ! empty( $status['symlink_available'] ) ) {
			$created = @symlink( $source, $dropin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bounded best-effort Staging bootstrap.
			if ( $created ) $method = 'symlink';
		}
		if ( ! $created && ! empty( $status['bounded_loader_available'] ) && ! file_exists( $dropin ) && ! is_link( $dropin ) ) {
			$loader = self::bounded_loader_contents();
			$handle = @fopen( $dropin, 'x' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- exclusive create guarantees no existing db.php is replaced.
			if ( false !== $handle ) {
				$bytes = @fwrite( $handle, $loader ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bounded loader content only.
				@fclose( $handle );
				$created = is_int( $bytes ) && strlen( $loader ) === $bytes;
				$method = $created ? 'bounded_loader' : '';
				if ( ! $created && file_exists( $dropin ) ) @unlink( $dropin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- remove only the incomplete file created by this call.
			} else {
				$error = 'exclusive_loader_create_failed';
			}
		}

		clearstatcache( true, $dropin );
		$record = array(
			'contract' => 'mad4b.query-monitor-db-attribution-bootstrap.v3',
			'environment' => 'staging',
			'created' => (bool) $created,
			'method' => $method,
			'error' => $error,
			'created_at' => gmdate( 'c' ),
			'reload_required' => (bool) $created,
			'foreign_dropin_replaced' => false,
			'production_changed' => false,
		);
		update_option( self::ATTRIBUTION_OPTION, $record, false );
		$status = self::db_attribution_status();
		$status['bootstrap'] = $record;
		$status['mutation_performed'] = (bool) $created;
		return $status;
	}


	private static function bounded_loader_contents() {
		return "<?php\n/* " . self::ATTRIBUTION_LOADER_MARKER . " */\n"
			. "\$mad4b_qm_dropin = __DIR__ . '/plugins/query-monitor/wp-content/db.php';\n"
			. "if ( is_readable( \$mad4b_qm_dropin ) ) { require \$mad4b_qm_dropin; }\n";
	}

	/** @internal Pure wiring map used by regression tests. */
	public static function legacy_observer_hooks() {
		return array(
			'doing_it_wrong_run' => 'observe_doing_it_wrong',
			'deprecated_function_run' => 'observe_deprecated_function',
			'deprecated_argument_run' => 'observe_deprecated_argument',
			'deprecated_hook_run' => 'observe_deprecated_hook',
			'deprecated_class_run' => 'observe_deprecated_class',
		);
	}

	private static function record_frontend_probe_evidence( array $performance, array $sample ) {
		$hash = isset( $sample['frontend_probe_hash'] ) ? strtolower( trim( (string) $sample['frontend_probe_hash'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $hash ) ) return $performance;
		if ( ! isset( $performance['frontend_probe_evidence'] ) || ! is_array( $performance['frontend_probe_evidence'] ) ) $performance['frontend_probe_evidence'] = array();
		$row = isset( $performance['frontend_probe_evidence'][ $hash ] ) && is_array( $performance['frontend_probe_evidence'][ $hash ] )
			? $performance['frontend_probe_evidence'][ $hash ]
			: array( 'count' => 0, 'first_observed_at' => '', 'last_observed_at' => '', 'observations' => array() );
		$observed_at = isset( $sample['observed_at'] ) ? (string) $sample['observed_at'] : gmdate( 'Y-m-d H:i:s' );
		$row['count'] = max( 0, (int) ( isset( $row['count'] ) ? $row['count'] : 0 ) ) + 1;
		if ( empty( $row['first_observed_at'] ) ) $row['first_observed_at'] = $observed_at;
		$row['last_observed_at'] = $observed_at;
		if ( ! isset( $row['observations'] ) || ! is_array( $row['observations'] ) ) $row['observations'] = array();
		$row['observations'][] = array(
			'sample_id' => isset( $sample['sample_id'] ) ? (string) $sample['sample_id'] : '',
			'observed_at' => $observed_at,
		);
		$row['observations'] = array_slice( $row['observations'], -8 );
		$performance['frontend_probe_evidence'][ $hash ] = $row;
		uasort( $performance['frontend_probe_evidence'], static function ( $a, $b ) {
			return strcmp(
				isset( $a['last_observed_at'] ) ? (string) $a['last_observed_at'] : '',
				isset( $b['last_observed_at'] ) ? (string) $b['last_observed_at'] : ''
			);
		} );
		if ( count( $performance['frontend_probe_evidence'] ) > 16 ) {
			$performance['frontend_probe_evidence'] = array_slice( $performance['frontend_probe_evidence'], -16, null, true );
		}
		return $performance;
	}

	public static function capture_and_flush() {
		if ( self::$captured ) return;
		self::$captured = true;

		// Connection and ChatGPT passive admin pages are latency-sensitive status
		// surfaces. Do not scan Query Monitor collectors, read provenance or persist
		// acceptance telemetry during their shutdown path. Deep evidence remains
		// available from explicit acceptance/diagnostic surfaces.
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath() ) return;

		$class = self::request_class();
		$acceptance_canary = self::request_acceptance_canary_kind();
        // Ordinary Staging frontend traffic must not write an ever-growing
        // telemetry option on every uncached page. Keep one in eight bounded,
        // deterministic request-local samples. Every exact signed acceptance
        // probe is captured regardless of sampling.
        if ( 'frontend' === $class && '' === self::request_frontend_probe_hash()
            && ! self::passive_frontend_should_sample( self::request_sample_id() ) ) return;


		// Ordinary Site Health, provider REST, third-party admin/AJAX and generic
		// WP-Cron stay zero-touch. Only an exact signed acceptance probe may opt
		// one request into bounded Query Monitor evidence capture.
		if ( class_exists( 'MAD4B_SCP_Provider_Diagnostic_Policy', false )
			&& MAD4B_SCP_Provider_Diagnostic_Policy::current_request_is_zero_touch_surface()
			&& '' === $acceptance_canary ) return;

		// Third-party wp-admin pages are never profiled unless this exact request
		// carries the signed acceptance probe and matches a known canary surface.
		if ( 'wp_admin' === $class && ! self::current_request_is_mad4b_admin_surface() && '' === $acceptance_canary ) return;
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) || ! MAD4B_SCP_Live_Acceptance_Observer::staging_capture_allowed() ) return;

		$build = self::request_build_fingerprint();
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $build ) ) return;

		$package_identity_token = self::request_package_identity_token();
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $package_identity_token ) ) return;
		$telemetry = self::load_telemetry( $build, $package_identity_token );

		// MCP/OAuth protocol requests must never pay Query Monitor collection,
		// duplicate-query analysis or per-request telemetry persistence costs.
		// Persist one lightweight coverage marker per exact build, then stay silent.
		$protocol_hotpath = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath();
		if ( $protocol_hotpath ) {
			if ( isset( $telemetry['request_coverage']['mcp'] ) && (int) $telemetry['request_coverage']['mcp'] > 0 ) return;
			$telemetry['observed_request_count'] = isset( $telemetry['observed_request_count'] ) ? (int) $telemetry['observed_request_count'] + 1 : 1;
			if ( ! isset( $telemetry['request_coverage']['mcp'] ) ) $telemetry['request_coverage']['mcp'] = 0;
			$telemetry['request_coverage']['mcp']++;
			$telemetry['last_observed_at'] = gmdate( 'Y-m-d H:i:s' );
			update_option( MAD4B_SCP_Live_Acceptance_Observer::TELEMETRY_OPTION, $telemetry, false );
			self::$last_capture_telemetry = $telemetry;
			self::$last_capture_build = $build;
			self::$last_capture_class = 'mcp';
			return;
		}

		$telemetry['observed_request_count'] = isset( $telemetry['observed_request_count'] ) ? (int) $telemetry['observed_request_count'] + 1 : 1;
		if ( ! isset( $telemetry['request_coverage'][ $class ] ) ) $telemetry['request_coverage'][ $class ] = 0;
		$telemetry['request_coverage'][ $class ]++;
		if ( '' !== $acceptance_canary ) {
			if ( ! isset( $telemetry['canary_coverage'] ) || ! is_array( $telemetry['canary_coverage'] ) ) $telemetry['canary_coverage'] = array();
			if ( ! isset( $telemetry['canary_coverage'][ $acceptance_canary ] ) ) $telemetry['canary_coverage'][ $acceptance_canary ] = 0;
			$telemetry['canary_coverage'][ $acceptance_canary ]++;
		}
		$telemetry['last_observed_at'] = gmdate( 'Y-m-d H:i:s' );
		$sample = self::performance_sample( $class );
		if ( ! isset( $telemetry['performance'] ) || ! is_array( $telemetry['performance'] ) ) $telemetry['performance'] = self::empty_performance();
		if ( ! isset( $telemetry['performance']['samples'] ) || ! is_array( $telemetry['performance']['samples'] ) ) $telemetry['performance']['samples'] = array();
		$telemetry['performance']['samples'][] = $sample;
		$telemetry['performance']['samples'] = array_slice( $telemetry['performance']['samples'], -32 );
		if ( 'frontend' === $class ) $telemetry['performance'] = self::record_frontend_probe_evidence( $telemetry['performance'], $sample );
		$telemetry['performance']['last_by_class'][ $class ] = $sample;
		if ( 'frontend' === $class ) $telemetry['performance']['frontend_observed'] = true;
		if ( 'rest' === $class ) $telemetry['performance']['rest_observed'] = true;

		foreach ( self::query_monitor_events() as $entry ) {
			$event_type = isset( $entry['type'] ) ? sanitize_key( (string) $entry['type'] ) : '';
			$message = isset( $entry['message'] ) ? (string) $entry['message'] : '';
			$function_name = isset( $entry['subject'] ) ? (string) $entry['subject'] : '';
			$trace = isset( $entry['trace'] ) && is_array( $entry['trace'] ) ? $entry['trace'] : array();
			if ( '' === $event_type ) continue;

			$classification = MAD4B_SCP_Live_Acceptance_Observer::classify_warning_for_test( $event_type, $function_name, $message, $trace );
			if ( self::message_indicates_pre_init( $message ) ) $classification['pre_init_abilities_violation'] = true;
			$bucket = isset( $classification['bucket'] ) ? sanitize_key( (string) $classification['bucket'] ) : 'unknown';
			if ( ! isset( $telemetry['counters'][ $bucket ] ) || ! is_array( $telemetry['counters'][ $bucket ] ) ) $telemetry['counters'][ $bucket ] = array();
			if ( ! isset( $telemetry['counters'][ $bucket ][ $event_type ] ) ) $telemetry['counters'][ $bucket ][ $event_type ] = 0;
			$telemetry['counters'][ $bucket ][ $event_type ]++;
			if ( ! empty( $classification['ability_not_found'] ) ) self::increment_counter( $telemetry, 'mad4b', 'ability_not_found' );
			if ( ! empty( $classification['wp_get_ability_missing'] ) ) self::increment_counter( $telemetry, 'mad4b', 'wp_get_ability_missing' );
			if ( ! empty( $classification['pre_init_abilities_violation'] ) ) self::increment_counter( $telemetry, 'mad4b', 'pre_init_abilities_violation' );
			if ( ! empty( $classification['fluentform_action_scheduler'] ) ) self::increment_counter( $telemetry, 'third_party', 'fluentform_action_scheduler' );

			$event_record = array(
				'type' => $event_type,
				'classification' => $bucket,
				'severity' => isset( $classification['severity'] ) ? sanitize_key( (string) $classification['severity'] ) : 'observed',
				'function' => self::safe_identifier( $function_name ),
				'message' => MAD4B_SCP_Live_Acceptance_Observer::sanitize_warning_message( $message ),
				'component' => isset( $classification['component'] ) ? self::safe_identifier( $classification['component'] ) : '',
				'plugin_slug' => isset( $classification['plugin_slug'] ) ? self::safe_identifier( $classification['plugin_slug'] ) : '',
				'lifecycle_phase' => self::message_indicates_pre_init( $message ) ? 'pre_init' : 'post_init',
				'request_class' => $class,
				'observed_at' => gmdate( 'Y-m-d H:i:s' ),
				'build_fingerprint' => $build,
				'callers' => isset( $classification['callers'] ) && is_array( $classification['callers'] ) ? array_slice( $classification['callers'], 0, 6 ) : array(),
				'evidence_source' => self::CONTRACT,
			);
			$telemetry['events'][] = $event_record;
			if ( ! isset( $telemetry['events_by_bucket'] ) || ! is_array( $telemetry['events_by_bucket'] ) ) $telemetry['events_by_bucket'] = array();
			if ( ! isset( $telemetry['events_by_bucket'][ $bucket ] ) || ! is_array( $telemetry['events_by_bucket'][ $bucket ] ) ) $telemetry['events_by_bucket'][ $bucket ] = array();
			$telemetry['events_by_bucket'][ $bucket ][] = $event_record;
			$telemetry['events_by_bucket'][ $bucket ] = array_slice( $telemetry['events_by_bucket'][ $bucket ], -1 * MAD4B_SCP_Live_Acceptance_Observer::MAX_EVENTS );
		}

		$telemetry['events'] = array_slice( isset( $telemetry['events'] ) && is_array( $telemetry['events'] ) ? $telemetry['events'] : array(), -1 * MAD4B_SCP_Live_Acceptance_Observer::MAX_EVENTS );
		self::$last_capture_telemetry = $telemetry;
		self::$last_capture_build = $build;
		self::$last_capture_class = $class;
		update_option( MAD4B_SCP_Live_Acceptance_Observer::TELEMETRY_OPTION, $telemetry, false );
	}



	/** @internal Pure seam for runtime regressions. */
	public static function normalize_qm_event_for_test( $wrong ) {
		return self::normalize_qm_event( $wrong );
	}

	private static function query_monitor_events() {
		if ( ! defined( 'QM_VERSION' ) || ! class_exists( 'QM_Collectors' ) || ! method_exists( 'QM_Collectors', 'get' ) ) return array();
		$collector = QM_Collectors::get( self::COLLECTOR_ID );
		if ( ! is_object( $collector ) || ! method_exists( $collector, 'get_data' ) ) return array();
		$data = $collector->get_data();
		$actions = is_object( $data ) && isset( $data->actions ) && is_array( $data->actions ) ? $data->actions : array();
		$events = array();
		foreach ( $actions as $wrong ) {
			$event = self::normalize_qm_event( $wrong );
			if ( is_array( $event ) ) $events[] = $event;
		}
		return $events;
	}

	private static function normalize_qm_event( $wrong ) {
		if ( ! is_object( $wrong ) || ! method_exists( $wrong, 'get_message' ) || ! method_exists( $wrong, 'get_trace' ) ) return null;
		$type = self::event_type_for_class( get_class( $wrong ) );
		if ( '' === $type ) return null;
		$message = (string) $wrong->get_message();
		$trace_object = $wrong->get_trace();
		$trace = self::trace_to_array( $trace_object );
		$subject = self::subject_from_message( $type, $message );
		if ( '' === $subject && is_object( $trace_object ) && method_exists( $trace_object, 'get_caller' ) ) {
			$caller = $trace_object->get_caller();
			if ( is_object( $caller ) && isset( $caller->id ) ) $subject = self::safe_identifier( self::strip_call_syntax( (string) $caller->id ) );
		}
		return array( 'type' => $type, 'subject' => $subject, 'message' => $message, 'trace' => $trace );
	}

	private static function event_type_for_class( $class ) {
		$map = array(
			'QM_Doing_It_Wrong_Run' => 'doing_it_wrong',
			'QM_Deprecated_Function_Run' => 'deprecated_function',
			'QM_Deprecated_Argument_Run' => 'deprecated_argument',
			'QM_Deprecated_Hook_Run' => 'deprecated_hook',
			'QM_Deprecated_Class_Run' => 'deprecated_class',
		);
		return isset( $map[ $class ] ) ? $map[ $class ] : '';
	}

	private static function subject_from_message( $type, $message ) {
		$patterns = array(
			'doing_it_wrong' => '/^Function\\s+([^\\s]+)\\s+was called incorrectly\\./i',
			'deprecated_function' => '/^Function\\s+([^\\s]+)\\s+is deprecated/i',
			'deprecated_argument' => '/^Function\\s+([^\\s]+)\\s+was called with an argument/i',
			'deprecated_hook' => '/^Hook\\s+([^\\s]+)\\s+is deprecated/i',
			'deprecated_class' => '/^Class\\s+([^\\s]+)\\s+is deprecated/i',
		);
		if ( ! isset( $patterns[ $type ] ) || ! preg_match( $patterns[ $type ], (string) $message, $matches ) ) return '';
		return self::safe_identifier( self::strip_call_syntax( $matches[1] ) );
	}

	private static function trace_to_array( $trace_object ) {
		if ( ! is_object( $trace_object ) || ! method_exists( $trace_object, 'get_filtered_trace' ) ) return array();
		$frames = $trace_object->get_filtered_trace();
		if ( ! is_array( $frames ) ) return array();
		$out = array();
		foreach ( array_slice( $frames, 0, 12 ) as $frame ) {
			if ( ! is_object( $frame ) ) continue;
			$id = isset( $frame->id ) ? self::strip_call_syntax( (string) $frame->id ) : '';
			$class = '';
			$function = $id;
			if ( false !== strpos( $id, '::' ) ) list( $class, $function ) = explode( '::', $id, 2 );
			elseif ( false !== strpos( $id, '->' ) ) list( $class, $function ) = explode( '->', $id, 2 );
			$out[] = array(
				'file' => isset( $frame->file ) ? (string) $frame->file : '',
				'class' => self::safe_identifier( $class ),
				'function' => self::safe_identifier( $function ),
			);
		}
		return $out;
	}

	private static function pin_request_identity() {
		if (
			preg_match( '/^[a-f0-9]{64}$/', self::$request_build_fingerprint )
			&& preg_match( '/^[a-f0-9]{64}$/', self::$request_package_identity_token )
		) {
			return array(
				'build_fingerprint' => self::$request_build_fingerprint,
				'package_identity_token' => self::$request_package_identity_token,
			);
		}

		// Pin build + exact package identity from one provenance snapshot. Never
		// combine a request-start build hash with a later package identity.
		$identity = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status();
		$build = isset( $identity['build_fingerprint'] ) ? strtolower( trim( (string) $identity['build_fingerprint'] ) ) : '';
		if ( empty( $identity['identity_ready'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $build ) ) return array();

		$parts = array();
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) {
			if ( empty( $identity[ $key ] ) ) return array();
			$parts[] = (string) $identity[ $key ];
		}
		self::$request_build_fingerprint = $build;
		self::$request_package_identity_token = hash( 'sha256', implode( "\n", $parts ) );
		return array(
			'build_fingerprint' => self::$request_build_fingerprint,
			'package_identity_token' => self::$request_package_identity_token,
		);
	}

	private static function pin_request_build_fingerprint() {
		$identity = self::pin_request_identity();
		return isset( $identity['build_fingerprint'] ) ? (string) $identity['build_fingerprint'] : '';
	}

	private static function request_build_fingerprint() {
		$build = self::pin_request_build_fingerprint();
		return preg_match( '/^[a-f0-9]{64}$/', $build ) ? $build : '';
	}

	private static function request_package_identity_token() {
		$identity = self::pin_request_identity();
		$token = isset( $identity['package_identity_token'] ) ? (string) $identity['package_identity_token'] : '';
		return preg_match( '/^[a-f0-9]{64}$/', $token ) ? $token : '';
	}

	/** @internal Pure seam for runtime regressions. */
	public static function request_build_fingerprint_for_test() {
		return self::request_build_fingerprint();
	}

	private static function load_telemetry( $build, $package_identity_token ) {
		$stored = get_option( MAD4B_SCP_Live_Acceptance_Observer::TELEMETRY_OPTION, array() );
		$valid = is_array( $stored )
			&& isset( $stored['build_fingerprint'], $stored['package_identity_token'], $stored['capture_started_at'] )
			&& hash_equals( (string) $stored['build_fingerprint'], (string) $build )
			&& hash_equals( (string) $stored['package_identity_token'], (string) $package_identity_token );
		$started = $valid ? strtotime( (string) $stored['capture_started_at'] . ' UTC' ) : false;
		if ( ! $valid || false === $started || ( time() - $started ) > MAD4B_SCP_Live_Acceptance_Observer::TELEMETRY_TTL ) {
			return self::empty_telemetry( $build, $package_identity_token );
		}
		return $stored;
	}

	private static function empty_telemetry( $build, $package_identity_token ) {
		return array(
			'contract' => MAD4B_SCP_Live_Acceptance_Observer::QUERY_MONITOR_CONTRACT,
			'control_plane_version' => defined( 'MAD4B_SCP_VERSION' ) ? MAD4B_SCP_VERSION : '',
			'build_fingerprint' => (string) $build,
			'package_identity_token' => (string) $package_identity_token,
			'capture_started_at' => gmdate( 'Y-m-d H:i:s' ),
			'last_observed_at' => '',
			'observed_request_count' => 0,
			'request_coverage' => array( 'mcp' => 0, 'rest' => 0, 'wp_admin' => 0, 'frontend' => 0, 'cron' => 0 ),
			'canary_coverage' => array( 'wpml_admin' => 0, 'site_health_rest' => 0, 'wpml_external_rest' => 0, 'generic_cron' => 0 ),
			'counters' => array(
				'mad4b' => array( 'doing_it_wrong' => 0, 'deprecated_function' => 0, 'deprecated_argument' => 0, 'deprecated_hook' => 0, 'deprecated_class' => 0, 'ability_not_found' => 0, 'wp_get_ability_missing' => 0, 'pre_init_abilities_violation' => 0 ),
				'third_party' => array( 'doing_it_wrong' => 0, 'deprecated_function' => 0, 'deprecated_argument' => 0, 'deprecated_hook' => 0, 'deprecated_class' => 0, 'fluentform_action_scheduler' => 0 ),
				'wordpress_core' => array(),
				'unknown' => array(),
			),
			'events' => array(),
			'events_by_bucket' => array( 'mad4b' => array(), 'third_party' => array(), 'wordpress_core' => array(), 'unknown' => array() ),
			'performance' => self::empty_performance(),
		);
	}

	private static function empty_performance() {
		return array(
			'contract' => 'mad4b.frontend-performance-evidence.v1',
			'frontend_observed' => false,
			'rest_observed' => false,
			'samples' => array(),
			'last_by_class' => array(),
			'frontend_probe_evidence' => array(),
		);
	}

	private static function request_frontend_probe_hash() {
		$raw = isset( $_GET['mad4b_frontend_probe'] ) ? strtolower( trim( (string) $_GET['mad4b_frontend_probe'] ) ) : '';
		if ( '' === $raw || 1 !== preg_match( '/^[a-f0-9-]{36}$/', $raw ) ) return '';
		if ( ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity' ) ) return '';
		$request = get_option( MAD4B_SCP_Remote_Operation_Parity::BROWSER_REQUEST_OPTION, array() );
		if ( ! is_array( $request ) || empty( $request['request_id'] ) || empty( $request['probe_hash'] ) ) return '';
		if ( isset( $request['expires_at_epoch'] ) && time() > (int) $request['expires_at_epoch'] ) return '';
		if ( ! in_array( (string) ( isset( $request['status'] ) ? $request['status'] : '' ), array( 'pending_external_executor', 'observed' ), true ) ) return '';
		if ( ! hash_equals( strtolower( (string) $request['request_id'] ), $raw ) ) return '';
		$hash = hash( 'sha256', $raw );
		$expected = strtolower( trim( (string) $request['probe_hash'] ) );
		return 1 === preg_match( '/^[a-f0-9]{64}$/', $expected ) && hash_equals( $expected, $hash ) ? $hash : '';
	}

	private static function performance_sample( $class ) {
		$started = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) && is_numeric( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0.0;
		$elapsed = $started > 0 ? max( 0.0, ( microtime( true ) - $started ) * 1000.0 ) : 0.0;
		$queries = function_exists( 'get_num_queries' ) ? max( 0, (int) get_num_queries() ) : 0;
		$peak = function_exists( 'memory_get_peak_usage' ) ? max( 0, (int) memory_get_peak_usage( true ) ) : 0;
		$current_memory = function_exists( 'memory_get_usage' ) ? max( 0, (int) memory_get_usage( true ) ) : 0;
		return array(
			'request_class' => (string) $class,
			'server_elapsed_ms' => round( $elapsed, 3 ),
			'db_queries' => $queries,
			'peak_memory_bytes' => $peak,
			'sample_id' => self::request_sample_id(),
			'frontend_probe_hash' => 'frontend' === (string) $class ? self::request_frontend_probe_hash() : '',
			'current_memory_bytes' => $current_memory,
			'db_profile' => self::query_performance_profile(),
			'http_api_profile' => self::empty_http_api_profile(),
			'observed_at' => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	private static function query_performance_profile() {
		global $wpdb;
		$rows = is_object( $wpdb ) && isset( $wpdb->queries ) && is_array( $wpdb->queries ) ? $wpdb->queries : array();
		if ( count( self::$native_probe_query_rows ) > count( $rows ) ) {
			$profile = self::query_performance_profile_from_rows( self::$native_probe_query_rows );
			$profile['collection_coverage']['scope'] = 'bounded_native_signed_probe_rows';
			$profile['collection_coverage']['state'] = 'partial_request_observation';
			$profile['collection_coverage']['source_row_count'] = null;
			$profile['collection_coverage']['unprocessed_row_count'] = null;
			return $profile;
		}
		return self::query_performance_profile_from_rows( $rows );
	}

	private static function processed_query_performance_profile() {
		$profile = self::empty_query_performance_profile();
		if ( ! defined( 'QM_VERSION' ) || ! class_exists( 'QM_Collectors' ) || ! method_exists( 'QM_Collectors', 'get' ) ) return $profile;
		$collector = QM_Collectors::get( 'db_queries' );
		if ( ! is_object( $collector ) || ! method_exists( $collector, 'get_data' ) ) return $profile;
		$data = $collector->get_data();
		$rows = is_object( $data ) && isset( $data->rows ) && is_array( $data->rows ) ? $data->rows : array();
		if ( empty( $rows ) ) return $profile;
		return self::query_performance_profile_from_rows( $rows );
	}

	/** @internal Pure runtime seam for post-Query-Monitor DB attribution tests. */
	public static function processed_query_performance_profile_for_test() {
		return self::processed_query_performance_profile();
	}

	private static function empty_query_performance_profile() {
		return array(
			'contract' => 'mad4b.query-performance-profile.v1',
			'available' => false,
			'query_rows_observed' => 0,
            'collection_coverage'=>array('scope'=>'request_collector_rows','state'=>'unavailable','source_row_count'=>null,'processed_row_count'=>0,'unprocessed_row_count'=>null,'request_effect_absence_proven'=>false),
			'total_db_time_ms' => 0.0,
			'slow_query_threshold_ms' => 50.0,
			'slow_query_count' => 0,
			'duplicate_query_count' => 0,
			'duplicate_group_count' => 0,
			'extended_trace_count' => 0,
			'top_callers' => array(),
			'top_components' => array(),
			'slow_queries' => array(),
			'duplicate_groups' => array(),
			'raw_sql_returned' => false,
		);
	}

	private static function query_performance_profile_from_rows( array $queries ) {
		$profile = self::empty_query_performance_profile();
		if ( empty( $queries ) ) return $profile;

		$callers = array();
		$components = array();
		$fingerprints = array();
		$slow = array();
		$total_time = 0.0;
		$observed = 0;
		$extended = 0;

		foreach ( $queries as $query ) {
			$sql = '';
			$prehashed = '';
			$seconds = 0.0;
			$stack = '';
			$trace = null;
			if ( is_array( $query ) && isset( $query['query_fingerprint'], $query['elapsed'], $query['debug'] )
                && is_string( $query['query_fingerprint'] ) && preg_match( '/^[a-f0-9]{64}$/D', $query['query_fingerprint'] ) ) {
                $prehashed = $query['query_fingerprint'];
                $seconds = max( 0.0, (float) $query['elapsed'] );
                $stack = (string) $query['debug'];
            } elseif ( is_array( $query ) && isset( $query[0], $query[1], $query[2] ) ) {
				$sql = (string) $query[0];
				$seconds = is_numeric( $query[1] ) ? max( 0.0, (float) $query[1] ) : 0.0;
				$stack = (string) $query[2];
				if ( isset( $query['trace'] ) && is_object( $query['trace'] ) ) $trace = $query['trace'];
			} elseif ( is_array( $query ) && isset( $query['query'], $query['elapsed'] ) ) {
				$sql = (string) $query['query'];
				$seconds = is_numeric( $query['elapsed'] ) ? max( 0.0, (float) $query['elapsed'] ) : 0.0;
				$stack = isset( $query['debug'] ) ? (string) $query['debug'] : '';
			} elseif ( is_array( $query ) && isset( $query['sql'], $query['ltime'] ) ) {
				// Processed Query Monitor 4.x db_queries collector row.
				$sql = (string) $query['sql'];
				$seconds = is_numeric( $query['ltime'] ) ? max( 0.0, (float) $query['ltime'] ) : 0.0;
				if ( isset( $query['trace'] ) && is_object( $query['trace'] ) ) $trace = $query['trace'];
				if ( isset( $query['stack'] ) && is_array( $query['stack'] ) ) $stack = implode( ', ', array_map( 'strval', $query['stack'] ) );
				elseif ( isset( $query['stack'] ) && is_string( $query['stack'] ) ) $stack = $query['stack'];
			} else {
				continue;
			}
			++$observed;
			$total_time += $seconds;
			$fingerprint = '' !== $prehashed ? $prehashed : hash( 'sha256', trim( $sql ) );
			if ( ! isset( $fingerprints[ $fingerprint ] ) ) $fingerprints[ $fingerprint ] = array( 'count' => 0, 'time_ms' => 0.0 );
			$fingerprints[ $fingerprint ]['count']++;
			$fingerprints[ $fingerprint ]['time_ms'] += $seconds * 1000.0;

			$caller = '';
			$component = '';
			if ( is_object( $trace ) ) {
				++$extended;
				if ( method_exists( $trace, 'get_caller' ) ) {
					$caller_frame = $trace->get_caller();
					if ( is_object( $caller_frame ) && isset( $caller_frame->id ) ) $caller = self::safe_identifier( self::strip_call_syntax( (string) $caller_frame->id ) );
				}
				if ( method_exists( $trace, 'get_component' ) ) {
					try {
						$component_object = $trace->get_component();
						if ( is_object( $component_object ) ) {
							$type = isset( $component_object->type ) ? sanitize_key( (string) $component_object->type ) : '';
							$name = method_exists( $component_object, 'get_name' ) ? sanitize_text_field( (string) $component_object->get_name() ) : '';
							$component = trim( $type . ( '' !== $name ? ':' . $name : '' ), ':' );
						}
					} catch ( Throwable $e ) {
						$component = '';
					}
				}
			}
			if ( '' === $caller && '' !== $stack ) {
				$parts = array_values( array_filter( array_map( 'trim', explode( ',', $stack ) ) ) );
				if ( ! empty( $parts ) ) $caller = self::safe_identifier( self::strip_call_syntax( (string) end( $parts ) ) );
			}
			if ( '' === $caller ) $caller = 'unknown';
			if ( '' === $component ) $component = 'unknown';

			if ( ! isset( $callers[ $caller ] ) ) $callers[ $caller ] = array( 'caller' => $caller, 'count' => 0, 'time_ms' => 0.0 );
			$callers[ $caller ]['count']++;
			$callers[ $caller ]['time_ms'] += $seconds * 1000.0;
			if ( ! isset( $components[ $component ] ) ) $components[ $component ] = array( 'component' => $component, 'count' => 0, 'time_ms' => 0.0 );
			$components[ $component ]['count']++;
			$components[ $component ]['time_ms'] += $seconds * 1000.0;

			if ( $seconds >= 0.05 ) {
				$slow[] = array(
					'query_fingerprint' => $fingerprint,
					'elapsed_ms' => round( $seconds * 1000.0, 3 ),
					'caller' => $caller,
					'component' => $component,
				);
			}
		}

		$duplicates = array();
		$duplicate_count = 0;
		foreach ( $fingerprints as $fingerprint => $entry ) {
			if ( $entry['count'] <= 1 ) continue;
			$duplicate_count += (int) $entry['count'] - 1;
			$duplicates[] = array(
				'query_fingerprint' => $fingerprint,
				'count' => (int) $entry['count'],
				'total_time_ms' => round( (float) $entry['time_ms'], 3 ),
			);
		}
		usort( $duplicates, static function ( $a, $b ) {
			if ( $a['count'] === $b['count'] ) return $b['total_time_ms'] <=> $a['total_time_ms'];
			return $b['count'] <=> $a['count'];
		} );
		usort( $slow, static function ( $a, $b ) { return $b['elapsed_ms'] <=> $a['elapsed_ms']; } );
		$sort_rank = static function ( $a, $b ) {
			if ( $a['count'] === $b['count'] ) return $b['time_ms'] <=> $a['time_ms'];
			return $b['count'] <=> $a['count'];
		};
		$callers = array_values( $callers );
		$components = array_values( $components );
		usort( $callers, $sort_rank );
		usort( $components, $sort_rank );
		foreach ( $callers as &$entry ) $entry['time_ms'] = round( (float) $entry['time_ms'], 3 );
		unset( $entry );
		foreach ( $components as &$entry ) $entry['time_ms'] = round( (float) $entry['time_ms'], 3 );
		unset( $entry );

		$profile['available'] = $observed > 0;
		$profile['query_rows_observed'] = $observed;
        $profile['collection_coverage']=array('scope'=>'request_collector_rows','state'=>$observed===count($queries)?'all_supplied_rows_processed':'partial_supplied_rows','source_row_count'=>count($queries),'processed_row_count'=>$observed,'unprocessed_row_count'=>count($queries)-$observed,'request_effect_absence_proven'=>false);
		$profile['total_db_time_ms'] = round( $total_time * 1000.0, 3 );
		$profile['slow_query_count'] = count( $slow );
		$profile['duplicate_query_count'] = $duplicate_count;
		$profile['duplicate_group_count'] = count( $duplicates );
		$profile['extended_trace_count'] = $extended;
		$profile['top_callers'] = array_slice( $callers, 0, 8 );
		$profile['top_components'] = array_slice( $components, 0, 8 );
		$profile['slow_queries'] = array_slice( $slow, 0, 12 );
		$profile['duplicate_groups'] = array_slice( $duplicates, 0, 12 );
		return $profile;
	}

    /** @internal Pure sampling gate; no storage, user identity or extra SQL. */
    public static function passive_frontend_should_sample( $sample_id ) {
        return is_string( $sample_id ) && preg_match( '/^[a-f0-9]{64}$/D', $sample_id )
            && ( hexdec( substr( $sample_id, 0, 2 ) ) % 8 === 0 );
    }

	private static function request_sample_id() {
		if ( '' !== self::$request_sample_id ) return self::$request_sample_id;
		$started = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) && is_numeric( $_SERVER['REQUEST_TIME_FLOAT'] ) ? sprintf( '%.6F', (float) $_SERVER['REQUEST_TIME_FLOAT'] ) : '0';
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		$pid = function_exists( 'getmypid' ) ? (string) getmypid() : '0';
		self::$request_sample_id = hash( 'sha256', $started . "\0" . $pid . "\0" . $uri );
		return self::$request_sample_id;
	}

	private static function empty_http_api_profile() {
		return array(
			'contract' => 'mad4b.http-api-performance-profile.v1',
			'available' => false,
			'state' => 'awaiting_query_monitor_collector_processing',
			'request_count' => 0,
            'collection_coverage'=>array('scope'=>'request_collector_rows','state'=>'unavailable','source_row_count'=>null,'processed_row_count'=>0,'unprocessed_row_count'=>null,'request_effect_absence_proven'=>false),
			'total_time_ms' => 0.0,
			'error_count' => 0,
			'local_count' => 0,
			'remote_count' => 0,
			'top_hosts' => array(),
			'top_callers' => array(),
			'top_components' => array(),
			'slowest_calls' => array(),
			'raw_urls_returned' => false,
			'request_headers_returned' => false,
			'request_bodies_returned' => false,
			'response_headers_returned' => false,
			'response_bodies_returned' => false,
		);
	}

	public static function capture_processed_http_profile( $outputters, $collectors = null ) {
		unset( $collectors );
		if ( ! is_array( self::$last_capture_telemetry ) || '' === self::$last_capture_build || '' === self::$last_capture_class ) return $outputters;
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) || ! MAD4B_SCP_Live_Acceptance_Observer::staging_capture_allowed() ) return $outputters;
		$http_profile = self::http_api_profile();
		$db_profile = self::processed_query_performance_profile();
		$http_available = ! empty( $http_profile['available'] );
		$db_available = ! empty( $db_profile['available'] );
		if ( ! $http_available && ! $db_available ) return $outputters;

		$telemetry = self::$last_capture_telemetry;
		$sample_id = self::request_sample_id();
		$updated = false;
		if ( isset( $telemetry['performance']['samples'] ) && is_array( $telemetry['performance']['samples'] ) ) {
			for ( $i = count( $telemetry['performance']['samples'] ) - 1; $i >= 0; --$i ) {
				$sample = $telemetry['performance']['samples'][ $i ];
				if ( ! is_array( $sample ) || ! isset( $sample['sample_id'] ) || ! hash_equals( $sample_id, (string) $sample['sample_id'] ) ) continue;
				if ( $http_available ) $telemetry['performance']['samples'][ $i ]['http_api_profile'] = $http_profile;
				if ( $db_available ) $telemetry['performance']['samples'][ $i ]['db_profile'] = $db_profile;
				$updated = true;
				break;
			}
		}
		$class = self::$last_capture_class;
		if ( isset( $telemetry['performance']['last_by_class'][ $class ] )
			&& is_array( $telemetry['performance']['last_by_class'][ $class ] )
			&& isset( $telemetry['performance']['last_by_class'][ $class ]['sample_id'] )
			&& hash_equals( $sample_id, (string) $telemetry['performance']['last_by_class'][ $class ]['sample_id'] ) ) {
			if ( $http_available ) $telemetry['performance']['last_by_class'][ $class ]['http_api_profile'] = $http_profile;
			if ( $db_available ) $telemetry['performance']['last_by_class'][ $class ]['db_profile'] = $db_profile;
			$updated = true;
		}
		if ( $updated ) {
			if ( $http_available ) {
				$telemetry['performance']['last_http_api_profile'] = $http_profile;
				$telemetry['performance']['last_http_api_profile_sample_id'] = $sample_id;
				$telemetry['performance']['last_http_api_profile_observed_at'] = gmdate( 'Y-m-d H:i:s' );
			}
			if ( $db_available ) {
				$telemetry['performance']['last_db_query_profile'] = $db_profile;
				$telemetry['performance']['last_db_query_profile_sample_id'] = $sample_id;
				$telemetry['performance']['last_db_query_profile_observed_at'] = gmdate( 'Y-m-d H:i:s' );
			}
			update_option( MAD4B_SCP_Live_Acceptance_Observer::TELEMETRY_OPTION, $telemetry, false );
			self::$last_capture_telemetry = $telemetry;
		}
		return $outputters;
	}

	/** @internal Pure runtime seam for bounded HTTP API profile tests. */
	public static function http_api_profile_for_test() {
		return self::http_api_profile();
	}

	private static function http_api_profile() {
		$profile = self::empty_http_api_profile();
		$profile['state'] = 'query_monitor_http_collector_unavailable';
		if ( ! defined( 'QM_VERSION' ) || ! class_exists( 'QM_Collectors' ) || ! method_exists( 'QM_Collectors', 'get' ) ) return $profile;
		$collector = QM_Collectors::get( 'http' );
		if ( ! is_object( $collector ) || ! method_exists( $collector, 'get_data' ) ) return $profile;
		$data = $collector->get_data();
		$requests = is_object( $data ) && isset( $data->http ) && is_array( $data->http ) ? $data->http : array();
		if ( empty( $requests ) ) return $profile;

		$hosts = array();
		$callers = array();
		$components = array();
		$calls = array();
		$total_ms = 0.0;
		$error_count = 0;
		$local_count = 0;
		$remote_count = 0;

		foreach ( array_slice( $requests, 0, 256 ) as $request ) {
			if ( ! is_object( $request ) ) continue;
			$host = isset( $request->host ) ? strtolower( sanitize_text_field( (string) $request->host ) ) : '';
			$host = preg_replace( '/[^a-z0-9\.\-:\[\]]/i', '', $host );
			if ( '' === $host ) $host = 'unknown';
			$method = isset( $request->args ) && is_array( $request->args ) && isset( $request->args['method'] )
				? strtoupper( sanitize_key( (string) $request->args['method'] ) )
				: 'UNKNOWN';
			$elapsed_ms = isset( $request->ltime ) && is_numeric( $request->ltime ) ? max( 0.0, (float) $request->ltime * 1000.0 ) : 0.0;
			$total_ms += $elapsed_ms;
			$local = ! empty( $request->local );
			if ( $local ) ++$local_count; else ++$remote_count;

			$status = '';
			$is_error = false;
			if ( isset( $request->result ) && is_wp_error( $request->result ) ) {
				$status = 'error:' . sanitize_key( (string) $request->result->get_error_code() );
				$is_error = true;
			} elseif ( isset( $request->result ) && is_object( $request->result ) && isset( $request->result->code ) ) {
				$status = 'http:' . max( 0, (int) $request->result->code );
				$is_error = (int) $request->result->code >= 400;
			} elseif ( isset( $request->type ) ) {
				$status = strtolower( sanitize_text_field( (string) $request->type ) );
				$is_error = false !== strpos( $status, 'error' );
			}
			if ( $is_error ) ++$error_count;

			$caller = 'unknown';
			$component = 'unknown';
			$trace = isset( $request->trace ) && is_object( $request->trace ) ? $request->trace : null;
			if ( $trace ) {
				if ( method_exists( $trace, 'get_caller' ) ) {
					try {
						$frame = $trace->get_caller();
						if ( is_object( $frame ) && isset( $frame->id ) ) {
							$value = self::safe_identifier( self::strip_call_syntax( (string) $frame->id ) );
							if ( '' !== $value ) $caller = $value;
						}
					} catch ( Throwable $ignored ) {}
				}
				if ( method_exists( $trace, 'get_component' ) ) {
					try {
						$obj = $trace->get_component();
						if ( is_object( $obj ) ) {
							$type = isset( $obj->type ) ? sanitize_key( (string) $obj->type ) : '';
							$name = method_exists( $obj, 'get_name' ) ? sanitize_text_field( (string) $obj->get_name() ) : '';
							$value = trim( $type . ( '' !== $name ? ':' . $name : '' ), ':' );
							if ( '' !== $value ) $component = strlen( $value ) > 120 ? substr( $value, 0, 120 ) : $value;
						}
					} catch ( Throwable $ignored ) {}
				}
			}

			if ( ! isset( $hosts[ $host ] ) ) $hosts[ $host ] = array( 'host' => $host, 'count' => 0, 'time_ms' => 0.0 );
			$hosts[ $host ]['count']++;
			$hosts[ $host ]['time_ms'] += $elapsed_ms;
			if ( ! isset( $callers[ $caller ] ) ) $callers[ $caller ] = array( 'caller' => $caller, 'count' => 0, 'time_ms' => 0.0 );
			$callers[ $caller ]['count']++;
			$callers[ $caller ]['time_ms'] += $elapsed_ms;
			if ( ! isset( $components[ $component ] ) ) $components[ $component ] = array( 'component' => $component, 'count' => 0, 'time_ms' => 0.0 );
			$components[ $component ]['count']++;
			$components[ $component ]['time_ms'] += $elapsed_ms;

			$calls[] = array(
				'host' => $host,
				'method' => $method,
				'status' => $status,
				'elapsed_ms' => round( $elapsed_ms, 3 ),
				'local' => $local,
				'caller' => $caller,
				'component' => $component,
				'call_fingerprint' => hash( 'sha256', implode( "\0", array( $host, $method, $status, $caller, $component ) ) ),
			);
		}

		$rank = static function ( $a, $b ) {
			if ( $a['count'] === $b['count'] ) return $b['time_ms'] <=> $a['time_ms'];
			return $b['count'] <=> $a['count'];
		};
		$hosts = array_values( $hosts );
		$callers = array_values( $callers );
		$components = array_values( $components );
		usort( $hosts, $rank );
		usort( $callers, $rank );
		usort( $components, $rank );
		usort( $calls, static function ( $a, $b ) { return $b['elapsed_ms'] <=> $a['elapsed_ms']; } );
		foreach ( array( &$hosts, &$callers, &$components ) as &$bucket ) {
			foreach ( $bucket as &$entry ) $entry['time_ms'] = round( (float) $entry['time_ms'], 3 );
			unset( $entry );
		}
		unset( $bucket );

		$profile['available'] = true;
		$profile['state'] = 'ready';
		$profile['request_count'] = count( $calls );
        $profile['collection_coverage']=array('scope'=>'request_collector_rows','state'=>count($calls)===count($requests)?'all_supplied_rows_processed':'partial_supplied_rows','source_row_count'=>count($requests),'processed_row_count'=>count($calls),'unprocessed_row_count'=>count($requests)-count($calls),'request_effect_absence_proven'=>false);
		$profile['total_time_ms'] = round( $total_ms, 3 );
		$profile['error_count'] = $error_count;
		$profile['local_count'] = $local_count;
		$profile['remote_count'] = $remote_count;
		$profile['top_hosts'] = array_slice( $hosts, 0, 12 );
		$profile['top_callers'] = array_slice( $callers, 0, 12 );
		$profile['top_components'] = array_slice( $components, 0, 12 );
		$profile['slowest_calls'] = array_slice( $calls, 0, 16 );
		return $profile;
	}

	private static function increment_counter( array &$telemetry, $bucket, $key ) {
		if ( ! isset( $telemetry['counters'][ $bucket ] ) || ! is_array( $telemetry['counters'][ $bucket ] ) ) $telemetry['counters'][ $bucket ] = array();
		if ( ! isset( $telemetry['counters'][ $bucket ][ $key ] ) ) $telemetry['counters'][ $bucket ][ $key ] = 0;
		$telemetry['counters'][ $bucket ][ $key ]++;
	}

	private static function message_indicates_pre_init( $message ) {
		$message = strtolower( (string) $message );
		foreach ( array( 'before init', 'before the init action', 'before `init`', 'before abilities init', 'before the abilities api' ) as $needle ) {
			if ( false !== strpos( $message, $needle ) ) return true;
		}
		return false;
	}

	private static function request_class() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( false !== strpos( $uri, '/mcp/' ) || false !== strpos( $uri, '/wp-json/mcp/' ) ) return 'mcp';
		if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) return 'cron';
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) return 'rest';
		if ( function_exists( 'is_admin' ) && is_admin() ) return 'wp_admin';
		return 'frontend';
	}

	private static function request_acceptance_canary_kind() {
		// The existing browser-acceptance request is a short-lived, build-bound,
		// server-issued UUID/hash pair. Reuse that authority instead of trusting a
		// caller-supplied surface name.
		if ( '' === self::request_frontend_probe_hash() ) return '';

		if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) return 'generic_cron';

		$route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing observation only.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- routing observation only.
		if ( '' === $route && '' !== $uri ) {
			$path = wp_parse_url( $uri, PHP_URL_PATH );
			if ( is_string( $path ) ) {
				$path = '/' . ltrim( rawurldecode( $path ), '/' );
				$prefix = function_exists( 'rest_get_url_prefix' ) ? trim( (string) rest_get_url_prefix(), '/' ) : 'wp-json';
				$needle = '/' . $prefix . '/';
				$offset = strpos( $path, $needle );
				$route = false !== $offset ? '/' . ltrim( substr( $path, $offset + strlen( $needle ) ), '/' ) : '';
			}
		}
		$route = '/' . ltrim( rtrim( (string) $route, '/' ), '/' );
		if ( '/wpml/v1/rest/status' === $route ) return 'wpml_external_rest';
		if ( 0 === strpos( $route, '/wp-site-health/v1/' ) ) return 'site_health_rest';

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			$page = isset( $_GET['page'] ) ? strtolower( trim( str_replace( '\\', '/', (string) wp_unslash( $_GET['page'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing observation only.
			if ( in_array( $page, array( 'sitepress-multilingual-cms/menu/support.php', 'wpml-support' ), true ) ) return 'wpml_admin';
		}
		return '';
	}

	/** @internal Pure request classifier seam for regression tests. */
	public static function request_acceptance_canary_kind_for_test() {
		return self::request_acceptance_canary_kind();
	}

	private static function current_request_is_mad4b_admin_surface() {
		if ( ! is_admin() ) return false;
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		// Passive MAD4B admin GET/HEAD views must not pay shutdown Query Monitor
		// collection even when Request_Scope is unavailable in an isolated runtime.
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath() ) return false;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( trim( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( in_array( $method, array( 'GET', 'HEAD' ), true )
			&& ( 'mad4b-control-plane' === $page
				|| 0 === strpos( $page, 'mad4b-control-plane-' )
				|| in_array( $page, array( 'mad4b-adapter-coverage', 'mad4b-runtime-components', 'mad4b-approval-decisions' ), true ) ) ) return false;
		return 0 === strpos( $page, 'mad4b-control-plane' );
	}


	private static function strip_call_syntax( $value ) {
		return preg_replace( '/\\(.*$/', '', trim( (string) $value ) );
	}

	private static function safe_identifier( $value ) {
		$value = preg_replace( '/[^A-Za-z0-9_\\\\:\-\.]/', '', (string) $value );
		return strlen( $value ) > 120 ? substr( $value, 0, 120 ) : $value;
	}
}
