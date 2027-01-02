<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Proactive Control Plane Loop v2 (Generalized & Dynamic):
 * 1. Declarative Check Registry (apply_filters('mad4b_scp_proactive_checks', ...)).
 * 2. Deep Fleet Health Digest (GET /mad4b-scp/v1/health-digest) + Hostinger HTTPS probes.
 * 3. Synthetic Funnel invariants across all dynamic tour_mode values.
 * 4. Plugin Version Manifest drift detection (baseline SHA-256).
 * 5. Severity-based outbound routing + maintenance window suppression.
 * 6. Governed Repair Ladder (tier 0_dry_run / 1_safe_self_heal / 2_cas_approval) + SLA.
 * 7. Meta-observability (Dead-Man's Switch + dynamic Coverage Score & Matrix).
 */
final class MAD4B_SCP_Proactive_Ops_Loop {
	public const VERSION             = '3.0.0';
	public const CRON_HOOK           = 'mad4b_scp_proactive_ops_hourly_v1';
	public const REST_NS             = 'mad4b-scp/v1';
	public const SOURCE_KEY          = 'proactive-ops-loop-v1';
	public const OPT_STATUS          = 'mad4b_scp_proactive_ops_status_v1';
	public const OPT_QUEUE           = 'mad4b_scp_dry_run_repair_queue_v1';
	public const OPT_CHANNEL         = 'mad4b_scp_proactive_alert_channel_v1';
	public const OPT_SHELL_HEALTH    = 'mad4b_scp_shell_mcp_health_snapshot_v1';
	public const OPT_HOSTINGER_FLEET = 'mad4b_scp_hostinger_fleet_targets_v1';
	public const OPT_MANIFEST_BASE   = 'mad4b_scp_plugin_manifest_baseline_v1';
	public const OPT_TIER1_OPT_IN    = 'mad4b_scp_tier1_opt_in_v1';
	public const OPT_DIGEST          = 'mad4b_scp_routed_alerts_digest_v1';
	public const MAX_QUEUE           = 100;

	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'schedule_if_missing' ), 55 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'mad4b proactive-ops', static function (): void {
				\WP_CLI::line( (string) wp_json_encode( self::run(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			} );
		}
	}

	public static function schedule_if_missing(): void {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	public static function can_ingest_shell_health(): bool {
        return current_user_can( 'manage_options' );
    }

    public static function register_rest_routes(): void {
		$auth = static fn(): bool => current_user_can( 'manage_options' );
		register_rest_route( self::REST_NS, '/proactive-ops-status', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => static fn(): array => self::get_status() ) );
		register_rest_route( self::REST_NS, '/proactive-ops-run', array( 'methods' => 'POST', 'permission_callback' => $auth, 'callback' => static fn(): array => self::run() ) );
		register_rest_route( self::REST_NS, '/health-digest', array( 'methods' => 'GET', 'permission_callback' => $auth, 'callback' => static fn(): array => self::health_digest() ) );
		register_rest_route( self::REST_NS, '/shell-mcp-health', array( 'methods' => 'POST', 'permission_callback' => array( __CLASS__, 'can_ingest_shell_health' ), 'callback' => array( __CLASS__, 'rest_ingest_shell_health' ) ) );
	}

	public static function rest_ingest_shell_health( WP_REST_Request $req ): array {
		$p = $req->get_json_params();
		if ( ! is_array( $p ) ) return array( 'ok' => false, 'error' => 'invalid_payload' );
		$snap = array(
			'received_at' => gmdate( 'c' ),
			'pending_reservation_count' => (int) ( $p['pending_reservation_count'] ?? 0 ),
			'reserved_bytes' => (int) ( $p['reserved_bytes'] ?? 0 ),
			'capacity_available' => (bool) ( $p['capacity_available'] ?? true ),
			'host_load_1m' => (float) ( $p['host_load_1m'] ?? 0.0 ),
			'historical_quarantine' => is_array( $p['historical_quarantine'] ?? null ) ? $p['historical_quarantine'] : array(),
		);
		update_option( self::OPT_SHELL_HEALTH, $snap, false );
		return array( 'ok' => true, 'snapshot' => $snap );
	}

	public static function get_check_registry(): array {
		$defaults = array(
			array( 'id' => 'agentic_discovery', 'scope' => 'site', 'tier' => '1_safe_self_heal', 'covers' => array( 'mad4b-site-control-plane', 'agentic' ), 'callback' => array( __CLASS__, 'check_agentic_discovery' ) ),
			array( 'id' => 'presentation_invariants', 'scope' => 'site', 'tier' => '2_cas_approval', 'covers' => array( 'mad4b-site-control-plane', 'mad4b-platform', 'presentation' ), 'callback' => array( __CLASS__, 'check_presentation_invariants' ) ),
			array( 'id' => 'extras_policy', 'scope' => 'commerce', 'tier' => '2_cas_approval', 'covers' => array( 'mad4b-commerce', 'tour', 'cruise_tour', 'activity', 'extra_trip' ), 'callback' => array( __CLASS__, 'check_extras_policy' ) ),
			array( 'id' => 'ui_redirect_hygiene', 'scope' => 'site', 'tier' => '2_cas_approval', 'covers' => array( 'mad4b-platform', 'redirects' ), 'callback' => array( __CLASS__, 'check_ui_and_redirect_hygiene' ) ),
			array( 'id' => 'wp_cron_staleness', 'scope' => 'runtime', 'tier' => '1_safe_self_heal', 'covers' => array( 'mad4b-site-control-plane', 'wp_cron' ), 'callback' => array( __CLASS__, 'check_wp_cron_staleness' ) ),
			array( 'id' => 'shell_mcp_health', 'scope' => 'infra', 'tier' => '0_dry_run', 'covers' => array( 'shell-mcp', 'mad4b-site-control-plane' ), 'callback' => array( __CLASS__, 'check_shell_mcp_health' ) ),
			array( 'id' => 'hostinger_fleet', 'scope' => 'fleet', 'tier' => '0_dry_run', 'covers' => array( 'hostinger-fleet' ), 'callback' => array( __CLASS__, 'check_hostinger_fleet_probes' ) ),
			array( 'id' => 'synthetic_funnel', 'scope' => 'commerce', 'tier' => '2_cas_approval', 'covers' => array( 'mad4b-commerce', 'tour', 'cruise_tour', 'funnel' ), 'callback' => array( __CLASS__, 'check_synthetic_funnel' ) ),
			array( 'id' => 'plugin_manifest_drift', 'scope' => 'fleet', 'tier' => '0_dry_run', 'covers' => array( 'mad4b-site-control-plane', 'manifest-drift' ), 'callback' => array( __CLASS__, 'check_plugin_manifest_drift' ) ),
			array( 'id' => 'backup_clutter', 'scope' => 'hygiene', 'tier' => '0_dry_run', 'covers' => array( 'backup-clutter' ), 'callback' => array( __CLASS__, 'check_backup_clutter' ) ),
			array( 'id' => 'fx_rates_freshness', 'scope' => 'data', 'tier' => '1_safe_self_heal', 'covers' => array( 'currency-data' ), 'callback' => array( __CLASS__, 'check_fx_rates_freshness' ) ),
			array( 'id' => 'redis_flush_telemetry', 'scope' => 'infra', 'tier' => '0_dry_run', 'covers' => array( 'redis-telemetry' ), 'callback' => array( __CLASS__, 'check_redis_flush_telemetry' ) ),
			array( 'id' => 'mu_guards_integrity', 'scope' => 'hygiene', 'tier' => '0_dry_run', 'covers' => array( 'mu-plugins', 'form6-css' ), 'callback' => array( __CLASS__, 'check_mu_guards_integrity' ) ),
			array( 'id' => 'central_psi_reachability', 'scope' => 'performance', 'tier' => '0_dry_run', 'covers' => array( 'mad4b-cache-lifecycle', 'psi-reachability' ), 'callback' => array( __CLASS__, 'check_central_psi_reachability' ) ),
		);
		$filtered = apply_filters( 'mad4b_scp_proactive_checks', $defaults );
		return is_array( $filtered ) ? array_values( array_filter( $filtered, static fn( $c ): bool => is_array( $c ) && ! empty( $c['id'] ) && is_callable( $c['callback'] ?? null ) ) ) : $defaults;
	}

	public static function get_status(): array {
		$status = get_option( self::OPT_STATUS, array() );
		$queue  = get_option( self::OPT_QUEUE, array() );
		return array(
			'version' => self::VERSION,
			'ok' => empty( $status['alerts'] ?? array() ),
			'last_run' => is_array( $status ) ? $status : array(),
			'dry_run_queue' => is_array( $queue ) ? array_values( $queue ) : array(),
			'queue_count' => is_array( $queue ) ? count( $queue ) : 0,
			'cron_next_run' => function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( self::CRON_HOOK ) : false,
			'channel_config' => self::get_channel_config(),
		);
	}

	public static function health_digest(): array {
		$s = get_option( self::OPT_STATUS, array() );
		$checks_ok = array();
		foreach ( (array) ( $s['checks'] ?? array() ) as $k => $v ) $checks_ok[ $k ] = (bool) ( $v['ok'] ?? false );
		return array(
			'contract' => 'mad4b.scp.health-digest.v1',
			'version' => self::VERSION,
			'site' => $s['site'] ?? '',
			'domain' => $s['domain'] ?? '',
			'checked_at' => $s['checked_at'] ?? null,
			'ok' => (bool) ( $s['ok'] ?? false ),
			'alert_count' => (int) ( $s['alert_count'] ?? 0 ),
			'checks_ok' => $checks_ok,
			'coverage_score_pct' => $s['coverage']['score_pct'] ?? 0,
			'manifest_sha256' => $s['checks']['plugin_manifest_drift']['manifest_sha256'] ?? null,
			'cron_overdue_count' => (int) ( $s['checks']['wp_cron_staleness']['overdue_count'] ?? 0 ),
		);
	}

	public static function get_channel_config(): array {
		$cfg = get_option( self::OPT_CHANNEL, array() );
		return array_merge( array(
			'enabled' => false, 'mode' => 'control_plane_digest', 'digest_enabled' => true, 'email' => '', 'webhook_url' => '',
			'maintenance_until' => 0, 'last_sent' => array(),
			'routing' => array( 'critical' => 0, 'high' => 3600, 'medium' => 86400, 'low' => 86400, 'info' => 86400 ),
		), is_array( $cfg ) ? $cfg : array() );
	}

	public static function run(): array {
		$site     = sanitize_key( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$domain   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$now_ts   = time();
		$now      = gmdate( 'c', $now_ts );
		$prev     = get_option( self::OPT_STATUS, array() );
		$prev_ts  = ! empty( $prev['checked_at'] ) ? strtotime( (string) $prev['checked_at'] ) : 0;
		$elapsed  = $prev_ts > 0 ? max( 0, $now_ts - $prev_ts ) : 0;
		$registry = self::get_check_registry();
		$checks   = array();
		$alerts   = array();

		foreach ( $registry as $entry ) {
			$id   = sanitize_key( (string) $entry['id'] );
			$tier = (string) ( $entry['tier'] ?? '0_dry_run' );
			$before = count( $alerts );
			try {
				$checks[ $id ] = call_user_func_array( $entry['callback'], array( $site, $domain, &$alerts ) );
			} catch ( \Throwable $e ) {
				$checks[ $id ] = array( 'ok' => false, 'error' => $e->getMessage() );
				$alerts[] = self::make_alert( $site, $domain, 'check_exception_' . $id, 'high', 'Proactive check exception: ' . $id, array( $e->getMessage() ), 'Inspect check callback exception and retry.', $tier );
			}
			for ( $i = $before; $i < count( $alerts ); $i++ ) {
				if ( empty( $alerts[ $i ]['remediation_tier'] ) ) $alerts[ $i ]['remediation_tier'] = $tier;
			}
		}

		$coverage = self::compute_coverage_matrix( $registry, $checks );
		$dms_ok   = ( $prev_ts === 0 || $elapsed <= 7200 );
		if ( ! $dms_ok ) {
			$alerts[] = self::make_alert( $site, $domain, 'proactive_loop_dead_man_switch', 'high', 'Proactive ops loop skipped >2h (' . $elapsed . 's)', array( 'elapsed_seconds=' . $elapsed ), 'Verify WP-Cron runner for mad4b_scp_proactive_ops_hourly_v1.', '1_safe_self_heal' );
		}

		$ingest_result = class_exists( 'MAD4B_CP_Notifications' )
			? MAD4B_CP_Notifications::ingest_batch( array( 'source' => self::SOURCE_KEY, 'sites_evaluated' => array( $site ), 'notifications' => $alerts ) )
			: null;
		$queue_count = self::update_dry_run_queue( $alerts, $now );
		$tier1_exec  = self::run_tier1_safe_self_heals( $alerts, $now );
		$outbound    = self::maybe_dispatch_outbound( $alerts, $now_ts );

		$report = array(
			'version' => self::VERSION,
			'ok' => empty( $alerts ),
			'checked_at' => $now,
			'site' => $site,
			'domain' => $domain,
			'dead_man_switch' => array( 'ok' => $dms_ok, 'elapsed_seconds' => $elapsed, 'max_gap_seconds' => 7200 ),
			'registered_checks_count' => count( $registry ),
			'coverage' => $coverage,
			'alert_count' => count( $alerts ),
			'alerts' => $alerts,
			'checks' => $checks,
			'ingest_result' => is_array( $ingest_result ) ? array_intersect_key( $ingest_result, array_flip( array( 'discovered', 'reopened', 'updated', 'resolved' ) ) ) : null,
			'queue_count' => $queue_count,
			'tier1_actions' => $tier1_exec,
			'outbound' => $outbound,
		);
		update_option( self::OPT_STATUS, $report, false );
		return $report;
	}

	private static function make_alert( string $site, string $domain, string $code, string $severity, string $title, array $samples, string $proposed_action, string $tier = '0_dry_run' ): array {
		$code_k = sanitize_key( $code );
		return array(
			'site' => $site, 'domain' => $domain, 'source' => self::SOURCE_KEY,
			'code' => $code_k, 'severity' => $severity, 'title' => $title,
			'count' => max( 1, count( $samples ) ),
			'fingerprint' => substr( hash( 'sha256', $site . '|' . self::SOURCE_KEY . '|' . $code_k ), 0, 32 ),
			'samples' => array_slice( array_values( $samples ), 0, 10 ),
			'proposed_action' => $proposed_action,
			'remediation_tier' => $tier,
		);
	}

	private static function compute_coverage_matrix( array $registry, array $checks ): array {
		$covered_tags = array();
		$ext_count = 0;
		foreach ( $registry as $entry ) {
			if ( ( $entry['provider_type'] ?? '' ) === 'external' ) $ext_count++;
			foreach ( (array) ( $entry['covers'] ?? array() ) as $tag ) $covered_tags[ (string) $tag ] = true;
		}
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$mad4b_slugs = array();
		foreach ( $active_plugins as $pf ) {
			if ( strpos( (string) $pf, 'mad4b-' ) === 0 ) {
				$mad4b_slugs[] = explode( '/', (string) $pf )[0];
			}
		}
		sort( $mad4b_slugs );
		$p_cov = array(); $p_unc = array();
		foreach ( $mad4b_slugs as $slug ) {
			if ( isset( $covered_tags[ $slug ] ) ) $p_cov[] = $slug;
			else $p_unc[] = $slug;
		}
		$expected = array_values( array_unique( array_merge(
			$mad4b_slugs,
			array( 'shell-mcp', 'hostinger-fleet', 'backup-clutter', 'currency-data', 'redis-telemetry', 'mu-plugins' ),
			array_map( 'strval', (array) ( $checks['extras_policy']['modes_seen'] ?? array() ) )
		) ) );
		$covered = array(); $uncovered = array();
		foreach ( $expected as $item ) {
			if ( isset( $covered_tags[ $item ] ) ) $covered[] = $item;
			else $uncovered[] = $item;
		}
		$total = count( $expected );
		$ptot = count( $mad4b_slugs );
		return array(
			'score_pct' => $total > 0 ? (int) round( ( count( $covered ) / $total ) * 100 ) : 0,
			'covered_count' => count( $covered ),
			'total_tracked' => $total,
			'active_plugins_total' => $ptot,
			'active_plugins_covered_count' => count( $p_cov ),
			'active_plugins_coverage_pct' => $ptot > 0 ? round( ( count( $p_cov ) / $ptot ) * 100, 1 ) : 0.0,
			'active_plugins_covered' => $p_cov,
			'active_plugins_uncovered' => $p_unc,
			'external_providers_count' => $ext_count,
			'covered' => $covered,
			'uncovered' => $uncovered,
		);
	}

	private static function check_agentic_discovery( string $site, string $domain, array &$alerts ): array {
		if ( ! class_exists( 'MAD4B_SCP_Agentic_Discovery_Alerts' ) ) return array( 'ok' => true, 'state' => 'class_absent' );
		$ag = MAD4B_SCP_Agentic_Discovery_Alerts::evaluate();
		foreach ( (array) ( $ag['alerts'] ?? array() ) as $code ) {
			$alerts[] = self::make_alert( $site, $domain, 'agentic_' . $code, 'high', 'Agentic discovery alert: ' . $code, array( (string) $code ), 'Review GET /wp-json/mad4b/v1/agentic-discovery and regenerate manifest.', '1_safe_self_heal' );
		}
		return array( 'ok' => (bool) ( $ag['ok'] ?? false ), 'alerts' => $ag['alerts'] ?? array() );
	}

	private static function check_presentation_invariants( string $site, string $domain, array &$alerts ): array {
		$pi = get_option( 'mad4b_scp_presentation_invariants_v1', null );
		if ( ! is_array( $pi ) ) return array( 'ok' => false, 'reason' => 'no_snapshot_yet' );
		$pi_ok = (bool) ( $pi['ok'] ?? true );
		if ( ! $pi_ok ) $alerts[] = self::make_alert( $site, $domain, 'presentation_invariants_failed', 'high', 'Presentation invariants guard reported failure', (array) ( $pi['failures'] ?? array() ), 'Inspect mad4b_scp_presentation_invariants_v1 failures.', '2_cas_approval' );
		return array( 'ok' => $pi_ok, 'checked_at' => $pi['checked_at'] ?? null );
	}

	private static function check_extras_policy( string $site, string $domain, array &$alerts ): array {
		if ( ! class_exists( 'MAD4B_Extras_Policy_Profiles_V1' ) ) {
			$alerts[] = self::make_alert( $site, $domain, 'extras_policy_class_missing', 'critical', 'MAD4B_Extras_Policy_Profiles_V1 class not loaded', array(), 'Verify require_once in mad4b-reactive-rate-cascade-v1.php.', '2_cas_approval' );
			return array( 'ok' => false, 'reason' => 'class_missing' );
		}
		global $wpdb;
		$modes = array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'tour_mode' AND p.post_status = 'publish' AND pm.meta_value <> ''" ) ) ) );
		$unmatched = array(); $sampled = 0;
		foreach ( $modes as $mode ) {
			if ( in_array( $mode, array( 'extra_trip', 'activity' ), true ) ) continue;
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_status = 'publish' AND pm.meta_key = 'tour_mode' AND pm.meta_value = %s ORDER BY p.ID DESC LIMIT 10", $mode ) ) as $tid ) {
				$tid = (int) $tid; $sampled++;
				$ev = MAD4B_Extras_Policy_Profiles_V1::evaluate_tour( $tid );
				if ( empty( $ev['matched_profiles'] ) ) $unmatched[] = $tid . ' (' . get_the_title( $tid ) . ', mode=' . $mode . ')';
			}
		}
		$has_slug = (bool) preg_match( '/destination_slugs|hardcoded_slugs/', (string) wp_json_encode( get_option( 'mad4b_extras_policy_profiles_v1', array() ) ) );
		if ( ! empty( $unmatched ) ) $alerts[] = self::make_alert( $site, $domain, 'extras_policy_unmatched_tours', 'high', 'Published tours without matched Extras Policy Profile', $unmatched, 'Add missing tour_mode or tour_type_id to mad4b_extras_policy_profiles_v1.', '2_cas_approval' );
		if ( $has_slug ) $alerts[] = self::make_alert( $site, $domain, 'extras_policy_hardcoded_slugs', 'medium', 'Hardcoded destination slugs detected in Extras Policy Profiles', array( 'mad4b_extras_policy_profiles_v1' ), 'Replace slug rules with dynamic term IDs.', '2_cas_approval' );
		return array( 'ok' => empty( $unmatched ) && ! $has_slug, 'modes_seen' => $modes, 'sampled' => $sampled, 'unmatched_count' => count( $unmatched ), 'unmatched' => array_slice( $unmatched, 0, 10 ) );
	}

	private static function check_ui_and_redirect_hygiene( string $site, string $domain, array &$alerts ): array {
		$css_path = WP_PLUGIN_DIR . '/mad4b-platform/assets/bundled-mu/mad4b-extra-cards-carousel/style.css';
		$css_ok   = is_file( $css_path ) && strpos( (string) file_get_contents( $css_path ), 'single-city' ) !== false;
		$red_path = WPMU_PLUGIN_DIR . '/009-mad4b-continent-slug-redirects.php';
		$red_ok   = is_file( $red_path );
		if ( ! $css_ok ) $alerts[] = self::make_alert( $site, $domain, 'extra_carousel_single_city_css_missing', 'high', 'single-city visibility CSS missing in extra-cards-carousel/style.css', array( $css_path ), 'Restore single-city visibility rule.', '2_cas_approval' );
		if ( ! $red_ok ) $alerts[] = self::make_alert( $site, $domain, 'continent_redirect_guard_missing', 'medium', '009-mad4b-continent-slug-redirects.php MU plugin missing', array( $red_path ), 'Restore continent slug redirect MU plugin.', '2_cas_approval' );
		return array( 'ok' => $css_ok && $red_ok, 'single_city_css_ok' => $css_ok, 'continent_redirect_ok' => $red_ok );
	}

	private static function check_wp_cron_staleness( string $site, string $domain, array &$alerts ): array {
		if ( ! function_exists( '_get_cron_array' ) ) return array( 'ok' => true, 'overdue_count' => 0 );
		$crons = _get_cron_array(); $now = time(); $overdue = array();
		if ( is_array( $crons ) ) {
			foreach ( $crons as $ts => $hooks ) {
				if ( ! is_array( $hooks ) || ( $now - (int) $ts ) <= 3600 ) continue;
				foreach ( array_keys( $hooks ) as $hook ) {
					if ( stripos( (string) $hook, 'mad4b' ) !== false ) $overdue[] = $hook . ' (overdue ' . ( $now - (int) $ts ) . 's)';
				}
			}
		}
		if ( ! empty( $overdue ) ) $alerts[] = self::make_alert( $site, $domain, 'wp_cron_mad4b_overdue', 'medium', 'Overdue mad4b WP-Cron events detected (>1h)', $overdue, 'Inspect overdue WP-Cron hooks and queue latency.', '1_safe_self_heal' );
		return array( 'ok' => empty( $overdue ), 'overdue_count' => count( $overdue ), 'samples' => array_slice( $overdue, 0, 10 ) );
	}

	private static function check_shell_mcp_health( string $site, string $domain, array &$alerts ): array {
		$snap = get_option( self::OPT_SHELL_HEALTH, null );
		if ( ! is_array( $snap ) ) return array( 'ok' => true, 'state' => 'awaiting_snapshot' );
		$cap_ok = (bool) ( $snap['capacity_available'] ?? true );
		if ( ! $cap_ok ) $alerts[] = self::make_alert( $site, $domain, 'shell_mcp_capacity_unavailable', 'critical', 'shell-mcp reported capacity_available=false', array( 'pending=' . (int) ( $snap['pending_reservation_count'] ?? 0 ) ), 'Inspect get_bulk_resource_capacity and historical_quarantine.', '0_dry_run' );
		return array( 'ok' => $cap_ok, 'received_at' => $snap['received_at'] ?? null, 'pending' => (int) ( $snap['pending_reservation_count'] ?? 0 ), 'host_load_1m' => (float) ( $snap['host_load_1m'] ?? 0.0 ), 'historical_quarantine' => $snap['historical_quarantine'] ?? array() );
	}

	private static function check_hostinger_fleet_probes( string $site, string $domain, array &$alerts ): array {
		$targets = get_option( self::OPT_HOSTINGER_FLEET, array() );
		if ( ! is_array( $targets ) || empty( $targets ) ) return array( 'ok' => true, 'state' => 'no_targets_configured', 'results' => array() );
		$results = array(); $all_ok = true;
		foreach ( $targets as $t ) {
			$host = trim( (string) ( $t['host'] ?? '' ) );
			$id   = sanitize_key( (string) ( $t['id'] ?? $host ) );
			if ( $host === '' ) continue;
			$t0 = microtime( true );
			$res = wp_remote_get( 'https://' . $host . '/', array( 'timeout' => 6, 'redirection' => 3, 'sslverify' => true, 'user-agent' => 'MAD4B-SCP-Fleet-Probe/2.0' ) );
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			$ok = ( $code >= 200 && $code < 400 );
			$llms_res = $ok ? wp_remote_head( 'https://' . $host . '/llms.txt', array( 'timeout' => 4, 'redirection' => 2, 'sslverify' => true ) ) : null;
			$llms_code = ( $llms_res && ! is_wp_error( $llms_res ) ) ? (int) wp_remote_retrieve_response_code( $llms_res ) : 0;
			$results[] = array( 'id' => $id, 'host' => $host, 'http_code' => $code, 'latency_ms' => $ms, 'llms_txt_code' => $llms_code, 'ok' => $ok, 'error' => is_wp_error( $res ) ? $res->get_error_message() : null );
			if ( ! $ok ) {
				$all_ok = false;
				$alerts[] = self::make_alert( $id, $host, 'hostinger_site_unreachable', 'critical', 'Hostinger site unreachable: ' . $host . ' (HTTP ' . $code . ')', array( $host . ' HTTP ' . $code . ' (' . $ms . 'ms)' ), 'Verify Hostinger origin, TLS, and LiteSpeed/CDN status.', '0_dry_run' );
			} elseif ( $ms > 4000 ) {
				$alerts[] = self::make_alert( $id, $host, 'hostinger_site_slow', 'medium', 'Hostinger site slow response: ' . $host . ' (' . $ms . 'ms)', array( $host . ' ' . $ms . 'ms' ), 'Inspect Hostinger caching and origin load.', '0_dry_run' );
			}
		}
		return array( 'ok' => $all_ok, 'checked_count' => count( $results ), 'results' => $results );
	}

	private static function check_synthetic_funnel( string $site, string $domain, array &$alerts ): array {
		global $wpdb;
		$modes = array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'tour_mode' AND p.post_status = 'publish' AND pm.meta_value <> ''" ) ) ) );
		$issues = array(); $sampled = 0;
		foreach ( $modes as $mode ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_status = 'publish' AND pm.meta_key = 'tour_mode' AND pm.meta_value = %s ORDER BY p.ID DESC LIMIT 5", $mode ) ) as $tid ) {
				$tid = (int) $tid; $sampled++;
				$title = trim( (string) get_the_title( $tid ) );
				$url   = (string) get_permalink( $tid );
				if ( $title === '' || $url === '' ) $issues[] = $tid . ' (' . ( $title ?: 'untitled' ) . ', mode=' . $mode . ', missing_title_or_url)';
			}
		}
		if ( ! empty( $issues ) ) $alerts[] = self::make_alert( $site, $domain, 'synthetic_funnel_integrity_failed', 'high', 'Synthetic funnel check found incomplete published tours', $issues, 'Repair missing title/permalink on sampled tours.', '2_cas_approval' );
		return array( 'ok' => empty( $issues ), 'modes_seen' => $modes, 'sampled' => $sampled, 'issues_count' => count( $issues ), 'issues' => array_slice( $issues, 0, 10 ) );
	}

	private static function check_plugin_manifest_drift( string $site, string $domain, array &$alerts ): array {
		if ( ! function_exists( 'get_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		$manifest = array();
		foreach ( $active as $file ) {
			if ( stripos( (string) $file, 'mad4b-' ) === false ) continue;
			$manifest[ (string) $file ] = (string) ( $all[ $file ]['Version'] ?? '0.0.0' );
		}
		ksort( $manifest );
		$sha = hash( 'sha256', (string) wp_json_encode( $manifest ) );
		$baseline = get_option( self::OPT_MANIFEST_BASE, null );
		if ( ! is_array( $baseline ) || empty( $baseline['manifest_sha256'] ) ) {
			$baseline = array( 'manifest_sha256' => $sha, 'plugin_count' => count( $manifest ), 'recorded_at' => gmdate( 'c' ) );
			update_option( self::OPT_MANIFEST_BASE, $baseline, false );
			return array( 'ok' => true, 'state' => 'baseline_initialized', 'manifest_sha256' => $sha, 'plugin_count' => count( $manifest ) );
		}
		$drifted = ( $baseline['manifest_sha256'] !== $sha );
		if ( $drifted ) $alerts[] = self::make_alert( $site, $domain, 'plugin_manifest_drift', 'medium', 'Active mad4b plugin manifest drifted from baseline', array( 'baseline=' . substr( (string) $baseline['manifest_sha256'], 0, 12 ), 'live=' . substr( $sha, 0, 12 ) ), 'Compare live plugin versions against Git baseline and refresh baseline after approved deploy.', '0_dry_run' );
		return array( 'ok' => ! $drifted, 'manifest_sha256' => $sha, 'baseline_sha256' => $baseline['manifest_sha256'], 'plugin_count' => count( $manifest ) );
	}

	private static function check_backup_clutter( string $site, string $domain, array &$alerts ): array {
		$found = array();
		$roots = array_merge( array( WPMU_PLUGIN_DIR ), (array) glob( WP_PLUGIN_DIR . '/mad4b-*', GLOB_ONLYDIR ) );
		foreach ( $roots as $root ) {
			if ( ! is_dir( $root ) ) continue;
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
			$it->setMaxDepth( 3 );
			foreach ( $it as $fi ) {
				if ( $fi->isFile() && strpos( $fi->getFilename(), '.bak' ) !== false ) {
					$found[] = str_replace( WP_CONTENT_DIR . '/', '', $fi->getPathname() );
				}
			}
		}
		if ( ! empty( $found ) ) {
			$alerts[] = self::make_alert( $site, $domain, 'backup_clutter_detected', 'low', count( $found ) . ' .bak* clutter files in mu-plugins/plugins', array_slice( $found, 0, 10 ), 'Archive or remove stale .bak* copies after Git verification.', '0_dry_run' );
		}
		return array( 'ok' => empty( $found ), 'count' => count( $found ), 'samples' => array_slice( $found, 0, 10 ) );
	}

	private static function check_fx_rates_freshness( string $site, string $domain, array &$alerts ): array {
		$path = WPMU_PLUGIN_DIR . '/currency-data/public-rates.json';
		if ( ! is_file( $path ) ) {
			$alerts[] = self::make_alert( $site, $domain, 'fx_rates_missing', 'high', 'currency-data/public-rates.json missing', array( $path ), 'Regenerate FX snapshot.', '1_safe_self_heal' );
			return array( 'ok' => false, 'reason' => 'missing' );
		}
		$age_h = round( ( time() - (int) filemtime( $path ) ) / 3600, 1 );
		$json = json_decode( (string) file_get_contents( $path ), true );
		$valid = is_array( $json ) && ! empty( $json['base'] ) && ! empty( $json['dates'] );
		$stale = ( $age_h > 48.0 );
		if ( ! $valid || $stale ) {
			$alerts[] = self::make_alert( $site, $domain, 'fx_rates_stale', 'medium', 'FX public-rates.json invalid or stale (' . $age_h . 'h)', array( 'age_hours=' . $age_h, 'valid=' . ( $valid ? '1' : '0' ) ), 'Refresh currency-data/public-rates.json.', '1_safe_self_heal' );
		}
		return array( 'ok' => $valid && ! $stale, 'age_hours' => $age_h, 'base' => $json['base'] ?? null, 'currency_count' => is_array( $json['dates'] ?? null ) ? count( $json['dates'] ) : 0 );
	}

	private static function check_redis_flush_telemetry( string $site, string $domain, array &$alerts ): array {
		$cands = array( WPMU_PLUGIN_DIR . '/.mad4b-host-telemetry/redis-flush-status-v2.json', WP_CONTENT_DIR . '/.mad4b-host-telemetry/redis-flush-status-v2.json' );
		$path = '';
		foreach ( $cands as $c ) { if ( is_file( $c ) ) { $path = $c; break; } }
		if ( $path === '' ) return array( 'ok' => true, 'state' => 'telemetry_file_absent' );
		$j = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $j ) ) return array( 'ok' => false, 'reason' => 'invalid_json' );
		$status = strtoupper( (string) ( $j['status'] ?? 'OK' ) );
		$is_alert = ( $status !== 'OK' );
		if ( $is_alert ) {
			$alerts[] = self::make_alert( $site, $domain, 'redis_flush_provenance_drift_alert', 'high', 'Redis telemetry ' . $status . ': ' . ( $j['classification'] ?? 'unknown' ) . ' (flushdb=' . (int) ( $j['flushdb_calls'] ?? 0 ) . ')', array( 'observed=' . ( $j['observed_utc'] ?? '' ), 'caller=' . ( $j['last_caller'] ?? 'unknown' ) ), 'Trace caller issuing flushdb_calls and clear drift status.', '0_dry_run' );
		}
		return array( 'ok' => ! $is_alert, 'status' => $status, 'classification' => $j['classification'] ?? null, 'flushdb_calls' => (int) ( $j['flushdb_calls'] ?? 0 ), 'observed_utc' => $j['observed_utc'] ?? null );
	}

	private static function check_mu_guards_integrity( string $site, string $domain, array &$alerts ): array {
		$req = array( '000-mad4b-frontend-admin-plugin-defer.php', '001-mad4b-adaptive-perf-tuner.php', '002-mad4b-context-hydration.php', '003-mad4b-origin-url-sanitizer.php', '004-mad4b-css-layout-perf.php', '005-mad4b-a11y-guard.php', '006-mad4b-media-payload-guard.php', '007-mad4b-psi-hygiene-guard.php', '008-mad4b-adaptive-js-dom-guard.php', '009-mad4b-continent-slug-redirects.php', 'mad4b-single-tour-government-order.php', '431-mad4b-remote-operations-admin.php', 'mad4b-extra-form6/style.css' );
		$missing = array();
		foreach ( $req as $rf ) {
			$ap = WPMU_PLUGIN_DIR . '/' . $rf;
			if ( ! is_file( $ap ) || filesize( $ap ) === 0 ) $missing[] = $rf;
		}
		$probe = wp_remote_head( home_url( '/destinations/africa/' ), array( 'timeout' => 4, 'redirection' => 0, 'sslverify' => false ) );
		$http = is_wp_error( $probe ) ? 0 : (int) wp_remote_retrieve_response_code( $probe );
		$red_ok = ( $http === 0 || $http < 500 );
		if ( ! empty( $missing ) ) $alerts[] = self::make_alert( $site, $domain, 'mu_guards_missing', 'high', 'Required MU-plugin guard files missing/empty', $missing, 'Restore missing MU-plugin files from Git baseline.', '2_cas_approval' );
		if ( ! $red_ok ) $alerts[] = self::make_alert( $site, $domain, 'continent_redirect_http_error', 'high', 'Continent redirect probe returned HTTP ' . $http, array( '/destinations/africa/ -> ' . $http ), 'Inspect 009-mad4b-continent-slug-redirects.php.', '0_dry_run' );
		return array( 'ok' => empty( $missing ) && $red_ok, 'checked' => count( $req ), 'missing' => $missing, 'redirect_probe_http' => $http );
	}

	private static function check_central_psi_reachability( string $site, string $domain, array &$alerts ): array {
		$url = home_url( '/' );
		$t0  = microtime( true );
		$res = wp_remote_get( $url, array(
			'timeout' => 10, 'redirection' => 0, 'sslverify' => false,
			'user-agent' => 'Mozilla/5.0 Chrome/119.0.0.0 Chrome-Lighthouse',
		) );
		$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$cc   = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'cache-control' );
		$gen  = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_header( $res, 'x-mad4b-gen-ms' );
		$loc  = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'location' );
		$priv = ( stripos( $cc, 'no-store' ) !== false || stripos( $cc, 'private' ) !== false );
		$ok   = ( $code === 200 && ! $priv && $ms <= 3000 );
		if ( $code === 0 || $code >= 400 || $ms > 8000 ) {
			$alerts[] = self::make_alert( $site, $domain, 'central_psi_unreachable_or_timeout', 'critical', 'Frontpage unreachable or slow for PSI/Lighthouse (HTTP ' . $code . ', ' . $ms . 'ms)', array( 'url=' . $url, 'gen_ms=' . $gen, 'cc=' . $cc ), 'Restore public HTML caching on / and reduce cold SSR latency below 3s.', '0_dry_run' );
		} elseif ( $code >= 300 && $code < 400 ) {
			$alerts[] = self::make_alert( $site, $domain, 'central_psi_unexpected_redirect', 'high', 'Frontpage redirected Lighthouse UA (HTTP ' . $code . ' -> ' . $loc . ')', array( 'location=' . $loc, 'ms=' . $ms ), 'Exclude PSI/Lighthouse UAs in MAD4B_SCP_Market_Preferences::initial_locale_redirect.', '0_dry_run' );
		} elseif ( $priv || $ms > 3000 ) {
			$alerts[] = self::make_alert( $site, $domain, 'central_psi_cache_or_ttfb_regression', 'high', 'Frontpage cache/TTFB regression (' . $ms . 'ms, gen=' . $gen . 'ms, cc=' . $cc . ')', array( 'cache_control=' . $cc, 'x_mad4b_gen_ms=' . $gen ), 'Fix private-context/no-store eligibility so public / caches like /de/.', '0_dry_run' );
		}
		return array( 'ok' => $ok, 'http_code' => $code, 'latency_ms' => $ms, 'gen_ms' => $gen, 'cache_control' => $cc, 'location' => $loc, 'private_no_store' => $priv );
	}

	private static function run_tier1_safe_self_heals( array $alerts, string $now ): array {
		$actions = array();
		$opt_in = (array) get_option( self::OPT_TIER1_OPT_IN, array() );
		foreach ( $alerts as $a ) {
			$code = (string) ( $a['code'] ?? '' );
			if ( ( $a['remediation_tier'] ?? '' ) !== '1_safe_self_heal' ) continue;
			if ( empty( $opt_in[ $code ] ) ) continue;
			if ( $code === 'proactive_loop_dead_man_switch' ) {
				self::schedule_if_missing();
				$actions[] = array( 'code' => $code, 'action' => 'rescheduled_hourly_cron', 'at' => $now );
			}
		}
		return $actions;
	}

	private static function update_dry_run_queue( array $alerts, string $now ): int {
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) $queue = array();
		$opt_in = (array) get_option( self::OPT_TIER1_OPT_IN, array() );
		$sla = array( 'critical' => 1, 'high' => 4, 'medium' => 24, 'low' => 72, 'info' => 72 );
		foreach ( $alerts as $a ) {
			$fp   = (string) ( $a['fingerprint'] ?? '' );
			$code = (string) ( $a['code'] ?? '' );
			$sev  = (string) ( $a['severity'] ?? 'medium' );
			$tier = (string) ( $a['remediation_tier'] ?? '0_dry_run' );
			$prev = is_array( $queue[ $fp ] ?? null ) ? $queue[ $fp ] : null;
			$queue[ $fp ] = array(
				'fingerprint' => $fp, 'code' => $code, 'severity' => $sev,
				'title' => $a['title'] ?? '', 'entity_refs' => $a['samples'] ?? array(),
				'proposed_action' => $a['proposed_action'] ?? '',
				'remediation_tier' => $tier,
				'auto_apply_allowed' => ( $tier === '1_safe_self_heal' && ! empty( $opt_in[ $code ] ) ),
				'sla_hours' => $sla[ $sev ] ?? 24,
				'status' => $prev['status'] ?? 'pending_review',
				'first_seen_at' => $prev['first_seen_at'] ?? $now, 'last_seen_at' => $now,
				'occurrences' => (int) ( $prev['occurrences'] ?? 0 ) + 1,
			);
		}
		if ( count( $queue ) > self::MAX_QUEUE ) $queue = array_slice( $queue, -self::MAX_QUEUE, null, true );
		update_option( self::OPT_QUEUE, $queue, false );
		return count( $queue );
	}

	private static function maybe_dispatch_outbound( array $alerts, int $now ): array {
		$cfg = self::get_channel_config();
		if ( empty( $cfg['enabled'] ) || empty( $alerts ) ) return array( 'sent' => 0, 'reason' => empty( $cfg['enabled'] ) ? 'channel_disabled' : 'no_alerts' );
		$maint = is_numeric( $cfg['maintenance_until'] ?? 0 ) ? (int) $cfg['maintenance_until'] : (int) strtotime( (string) ( $cfg['maintenance_until'] ?? '' ) );
		if ( $maint > $now ) return array( 'sent' => 0, 'reason' => 'maintenance_window_active', 'maintenance_until' => gmdate( 'c', $maint ) );
		$sent = 0; $last = is_array( $cfg['last_sent'] ?? null ) ? $cfg['last_sent'] : array();
		$routing = is_array( $cfg['routing'] ?? null ) ? $cfg['routing'] : array();
		foreach ( $alerts as $a ) {
			$fp  = (string) ( $a['fingerprint'] ?? '' );
			$sev = (string) ( $a['severity'] ?? 'medium' );
			$win = isset( $routing[ $sev ] ) ? (int) $routing[ $sev ] : 3600;
			if ( isset( $last[ $fp ] ) && ( $now - (int) $last[ $fp ] ) < $win ) continue;
			if ( ! empty( $cfg['email'] ) && function_exists( 'wp_mail' ) ) wp_mail( (string) $cfg['email'], '[MAD4B SCP][' . strtoupper( $sev ) . '] ' . (string) $a['title'], (string) wp_json_encode( $a, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( ! empty( $cfg['webhook_url'] ) && function_exists( 'wp_remote_post' ) ) wp_remote_post( (string) $cfg['webhook_url'], array( 'timeout' => 5, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => (string) wp_json_encode( $a ) ) );
			if ( ! empty( $cfg['digest_enabled'] ) ) {
				$dg = get_option( self::OPT_DIGEST, array() );
				if ( ! is_array( $dg ) ) $dg = array();
				$dg[ $fp ] = array( 'routed_at' => gmdate( 'c', $now ), 'severity' => $sev, 'code' => $a['code'] ?? '', 'title' => $a['title'] ?? '', 'site' => $a['site'] ?? '' );
				if ( count( $dg ) > self::MAX_QUEUE ) $dg = array_slice( $dg, -self::MAX_QUEUE, null, true );
				update_option( self::OPT_DIGEST, $dg, false );
			}
			$last[ $fp ] = $now; $sent++;
		}
		$cfg['last_sent'] = $last;
		update_option( self::OPT_CHANNEL, $cfg, false );
		return array( 'sent' => $sent );
	}
}
