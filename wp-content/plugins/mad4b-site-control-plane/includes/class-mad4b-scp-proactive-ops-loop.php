<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Proactive Control Plane Loop:
 * 1. Alert bridge -> MAD4B_CP_Notifications (hourly WP-Cron + optional webhook/email).
 * 2. Dynamic Extras Policy Profiles & tour_mode guard.
 * 3. Presentation CSS (single-city / extra-cards-carousel) & redirect hygiene guard.
 * 4. WP-Cron staleness sensor & shell-mcp health snapshot receiver.
 * 5. Dry-run remediation ticket queue (auto_apply_allowed: false).
 */
final class MAD4B_SCP_Proactive_Ops_Loop {
	public const CRON_HOOK        = 'mad4b_scp_proactive_ops_hourly_v1';
	public const REST_NS          = 'mad4b-scp/v1';
	public const SOURCE_KEY       = 'proactive-ops-loop-v1';
	public const OPT_STATUS       = 'mad4b_scp_proactive_ops_status_v1';
	public const OPT_QUEUE        = 'mad4b_scp_dry_run_repair_queue_v1';
	public const OPT_CHANNEL      = 'mad4b_scp_proactive_alert_channel_v1';
	public const OPT_SHELL_HEALTH    = 'mad4b_scp_shell_mcp_health_snapshot_v1';
	public const OPT_HOSTINGER_FLEET = 'mad4b_scp_hostinger_fleet_targets_v1';
	public const MAX_QUEUE        = 100;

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

	public static function register_rest_routes(): void {
		register_rest_route( self::REST_NS, '/proactive-ops-status', array(
			'methods' => 'GET',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => static fn(): array => self::get_status(),
		) );
		register_rest_route( self::REST_NS, '/proactive-ops-run', array(
			'methods' => 'POST',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => static fn(): array => self::run(),
		) );
		register_rest_route( self::REST_NS, '/shell-mcp-health', array(
			'methods' => 'POST',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => array( __CLASS__, 'rest_ingest_shell_health' ),
		) );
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

	public static function get_status(): array {
		$status = get_option( self::OPT_STATUS, array() );
		$queue  = get_option( self::OPT_QUEUE, array() );
		return array(
			'ok' => empty( $status['alerts'] ?? array() ),
			'last_run' => is_array( $status ) ? $status : array(),
			'dry_run_queue' => is_array( $queue ) ? array_values( $queue ) : array(),
			'queue_count' => is_array( $queue ) ? count( $queue ) : 0,
			'cron_next_run' => function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( self::CRON_HOOK ) : false,
			'channel_config' => self::get_channel_config(),
		);
	}

	public static function get_channel_config(): array {
		$cfg = get_option( self::OPT_CHANNEL, array() );
		return array_merge( array( 'enabled' => false, 'email' => '', 'webhook_url' => '', 'throttle_seconds' => 21600, 'last_sent' => array() ), is_array( $cfg ) ? $cfg : array() );
	}

	public static function run(): array {
		$site   = sanitize_key( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$now    = gmdate( 'c' );
		$checks = array();
		$alerts = array();

		if ( class_exists( 'MAD4B_SCP_Agentic_Discovery_Alerts' ) ) {
			$ag = MAD4B_SCP_Agentic_Discovery_Alerts::evaluate();
			$checks['agentic_discovery'] = array( 'ok' => (bool) ( $ag['ok'] ?? false ), 'alerts' => $ag['alerts'] ?? array() );
			foreach ( (array) ( $ag['alerts'] ?? array() ) as $code ) {
				$alerts[] = self::make_alert( $site, $domain, 'agentic_' . $code, 'high', 'Agentic discovery alert: ' . $code, array( (string) $code ), 'Review GET /wp-json/mad4b/v1/agentic-discovery and reconcile policy/manifest.' );
			}
		}

		$pi = get_option( 'mad4b_scp_presentation_invariants_v1', null );
		if ( is_array( $pi ) ) {
			$pi_ok = (bool) ( $pi['ok'] ?? true );
			$checks['presentation_invariants'] = array( 'ok' => $pi_ok, 'checked_at' => $pi['checked_at'] ?? null );
			if ( ! $pi_ok ) {
				$alerts[] = self::make_alert( $site, $domain, 'presentation_invariants_failed', 'high', 'Presentation invariants guard reported failure', (array) ( $pi['failures'] ?? array() ), 'Inspect mad4b_scp_presentation_invariants_v1 failures and run dry-run CSS/query audit.' );
			}
		} else {
			$checks['presentation_invariants'] = array( 'ok' => false, 'reason' => 'no_snapshot_yet' );
		}

		$checks['extras_policy']       = self::check_extras_policy( $site, $domain, $alerts );
		$checks['ui_redirect_hygiene'] = self::check_ui_and_redirect_hygiene( $site, $domain, $alerts );
		$checks['wp_cron_staleness']   = self::check_wp_cron_staleness( $site, $domain, $alerts );
		$checks['shell_mcp_health']    = self::check_shell_mcp_health( $site, $domain, $alerts );
		$checks['hostinger_fleet']     = self::check_hostinger_fleet_probes( $alerts );

		$ingest_result = null;
		if ( class_exists( 'MAD4B_CP_Notifications' ) ) {
			$ingest_result = MAD4B_CP_Notifications::ingest_batch( array(
				'source' => self::SOURCE_KEY,
				'sites_evaluated' => array( $site ),
				'notifications' => $alerts,
			) );
		}
		$queue_count = self::update_dry_run_queue( $alerts, $now );
		$outbound    = self::maybe_dispatch_outbound( $alerts );
		$report = array(
			'ok' => empty( $alerts ),
			'checked_at' => $now,
			'site' => $site,
			'domain' => $domain,
			'alert_count' => count( $alerts ),
			'alerts' => $alerts,
			'checks' => $checks,
			'ingest_result' => is_array( $ingest_result ) ? array_intersect_key( $ingest_result, array_flip( array( 'discovered', 'reopened', 'updated', 'resolved' ) ) ) : null,
			'queue_count' => $queue_count,
			'outbound' => $outbound,
		);
		update_option( self::OPT_STATUS, $report, false );
		return $report;
	}

	private static function make_alert( string $site, string $domain, string $code, string $severity, string $title, array $samples, string $proposed_action ): array {
		$code_k = sanitize_key( $code );
		return array(
			'site' => $site, 'domain' => $domain, 'source' => self::SOURCE_KEY,
			'code' => $code_k, 'severity' => $severity, 'title' => $title,
			'count' => max( 1, count( $samples ) ),
			'fingerprint' => substr( hash( 'sha256', $site . '|' . self::SOURCE_KEY . '|' . $code_k ), 0, 32 ),
			'samples' => array_slice( array_values( $samples ), 0, 10 ),
			'proposed_action' => $proposed_action,
		);
	}

	private static function check_extras_policy( string $site, string $domain, array &$alerts ): array {
		if ( ! class_exists( 'MAD4B_Extras_Policy_Profiles_V1' ) ) {
			$alerts[] = self::make_alert( $site, $domain, 'extras_policy_class_missing', 'critical', 'MAD4B_Extras_Policy_Profiles_V1 class not loaded', array(), 'Verify require_once in mad4b-reactive-rate-cascade-v1.php.' );
			return array( 'ok' => false, 'reason' => 'class_missing' );
		}
		global $wpdb;
		$modes = $wpdb->get_col( "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'tour_mode' AND p.post_status = 'publish' AND pm.meta_value <> ''" );
		$modes = is_array( $modes ) ? array_values( array_filter( array_map( 'strval', $modes ) ) ) : array();
		$unmatched = array();
		$sampled   = 0;
		foreach ( $modes as $mode ) {
			if ( in_array( $mode, array( 'extra_trip', 'activity' ), true ) ) continue;
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_status = 'publish' AND pm.meta_key = 'tour_mode' AND pm.meta_value = %s ORDER BY p.ID DESC LIMIT 10", $mode ) );
			foreach ( (array) $ids as $tid ) {
				$tid = (int) $tid;
				$sampled++;
				$ev = MAD4B_Extras_Policy_Profiles_V1::evaluate_tour( $tid );
				if ( empty( $ev['matched_profiles'] ) ) {
					$unmatched[] = $tid . ' (' . get_the_title( $tid ) . ', mode=' . $mode . ')';
				}
			}
		}
		$opts = get_option( 'mad4b_extras_policy_profiles_v1', array() );
		$has_slug_rule = (bool) preg_match( '/destination_slugs|hardcoded_slugs/', (string) wp_json_encode( $opts ) );
		if ( ! empty( $unmatched ) ) {
			$alerts[] = self::make_alert( $site, $domain, 'extras_policy_unmatched_tours', 'high', 'Published tours without matched Extras Policy Profile', $unmatched, 'Add missing tour_mode or tour_type_id to mad4b_extras_policy_profiles_v1 and re-run dry-run evaluator.' );
		}
		if ( $has_slug_rule ) {
			$alerts[] = self::make_alert( $site, $domain, 'extras_policy_hardcoded_slugs', 'medium', 'Hardcoded destination slugs detected in Extras Policy Profiles', array( 'mad4b_extras_policy_profiles_v1' ), 'Replace slug rules with dynamic term IDs or profile criteria.' );
		}
		return array( 'ok' => empty( $unmatched ) && ! $has_slug_rule, 'modes_seen' => $modes, 'sampled' => $sampled, 'unmatched_count' => count( $unmatched ), 'unmatched' => array_slice( $unmatched, 0, 10 ) );
	}

	private static function check_ui_and_redirect_hygiene( string $site, string $domain, array &$alerts ): array {
		$css_path = WP_PLUGIN_DIR . '/mad4b-platform/assets/bundled-mu/mad4b-extra-cards-carousel/style.css';
		$css_ok   = is_file( $css_path ) && strpos( (string) file_get_contents( $css_path ), 'single-city' ) !== false;
		$red_path = WPMU_PLUGIN_DIR . '/009-mad4b-continent-slug-redirects.php';
		$red_ok   = is_file( $red_path );
		if ( ! $css_ok ) $alerts[] = self::make_alert( $site, $domain, 'extra_carousel_single_city_css_missing', 'high', 'single-city visibility CSS missing in extra-cards-carousel/style.css', array( $css_path ), 'Restore single-city visibility rule in bundled extra-cards-carousel style.css.' );
		if ( ! $red_ok ) $alerts[] = self::make_alert( $site, $domain, 'continent_redirect_guard_missing', 'medium', '009-mad4b-continent-slug-redirects.php MU plugin missing', array( $red_path ), 'Restore continent slug redirect MU plugin.' );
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
		if ( ! empty( $overdue ) ) $alerts[] = self::make_alert( $site, $domain, 'wp_cron_mad4b_overdue', 'medium', 'Overdue mad4b WP-Cron events detected (>1h)', $overdue, 'Inspect overdue WP-Cron hooks and verify runner/queue latency.' );
		return array( 'ok' => empty( $overdue ), 'overdue_count' => count( $overdue ), 'samples' => array_slice( $overdue, 0, 10 ) );
	}

	private static function check_shell_mcp_health( string $site, string $domain, array &$alerts ): array {
		$snap = get_option( self::OPT_SHELL_HEALTH, null );
		if ( ! is_array( $snap ) ) return array( 'ok' => true, 'state' => 'awaiting_snapshot' );
		$cap_ok = (bool) ( $snap['capacity_available'] ?? true );
		if ( ! $cap_ok ) $alerts[] = self::make_alert( $site, $domain, 'shell_mcp_capacity_unavailable', 'critical', 'shell-mcp reported capacity_available=false', array( 'pending=' . (int) ( $snap['pending_reservation_count'] ?? 0 ) ), 'Inspect get_bulk_resource_capacity and historical_quarantine metrics.' );
		return array( 'ok' => $cap_ok, 'received_at' => $snap['received_at'] ?? null, 'pending' => (int) ( $snap['pending_reservation_count'] ?? 0 ), 'host_load_1m' => (float) ( $snap['host_load_1m'] ?? 0.0 ), 'historical_quarantine' => $snap['historical_quarantine'] ?? array() );
	}

	private static function update_dry_run_queue( array $alerts, string $now ): int {
		$queue = get_option( self::OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) $queue = array();
		foreach ( $alerts as $a ) {
			$fp = (string) ( $a['fingerprint'] ?? '' );
			$prev = is_array( $queue[ $fp ] ?? null ) ? $queue[ $fp ] : null;
			$queue[ $fp ] = array(
				'fingerprint' => $fp, 'code' => $a['code'] ?? '', 'severity' => $a['severity'] ?? 'medium',
				'title' => $a['title'] ?? '', 'entity_refs' => $a['samples'] ?? array(),
				'proposed_action' => $a['proposed_action'] ?? '', 'auto_apply_allowed' => false,
				'status' => $prev['status'] ?? 'pending_review',
				'first_seen_at' => $prev['first_seen_at'] ?? $now, 'last_seen_at' => $now,
				'occurrences' => (int) ( $prev['occurrences'] ?? 0 ) + 1,
			);
		}
		if ( count( $queue ) > self::MAX_QUEUE ) $queue = array_slice( $queue, -self::MAX_QUEUE, null, true );
		update_option( self::OPT_QUEUE, $queue, false );
		return count( $queue );
	}

	private static function maybe_dispatch_outbound( array $alerts ): array {
		$cfg = self::get_channel_config();
		if ( empty( $cfg['enabled'] ) || empty( $alerts ) ) return array( 'sent' => 0, 'reason' => empty( $cfg['enabled'] ) ? 'channel_disabled' : 'no_alerts' );
		$now = time(); $sent = 0; $last = is_array( $cfg['last_sent'] ?? null ) ? $cfg['last_sent'] : array();
		foreach ( $alerts as $a ) {
			$fp = (string) ( $a['fingerprint'] ?? '' );
			if ( isset( $last[ $fp ] ) && ( $now - (int) $last[ $fp ] ) < (int) $cfg['throttle_seconds'] ) continue;
			if ( ! empty( $cfg['email'] ) && function_exists( 'wp_mail' ) ) wp_mail( (string) $cfg['email'], '[MAD4B SCP] ' . (string) $a['title'], (string) wp_json_encode( $a, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( ! empty( $cfg['webhook_url'] ) && function_exists( 'wp_remote_post' ) ) wp_remote_post( (string) $cfg['webhook_url'], array( 'timeout' => 5, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => (string) wp_json_encode( $a ) ) );
			$last[ $fp ] = $now; $sent++;
		}
		$cfg['last_sent'] = $last;
		update_option( self::OPT_CHANNEL, $cfg, false );
		return array( 'sent' => $sent );
	}

	private static function check_hostinger_fleet_probes( array &$alerts ): array {
		$targets = get_option( self::OPT_HOSTINGER_FLEET, array() );
		if ( ! is_array( $targets ) || empty( $targets ) ) return array( 'ok' => true, 'state' => 'no_targets_configured', 'results' => array() );
		$results = array(); $all_ok = true;
		foreach ( $targets as $t ) {
			$host = trim( (string) ( $t['host'] ?? '' ) );
			$id   = sanitize_key( (string) ( $t['id'] ?? $host ) );
			if ( $host === '' ) continue;
			$t0 = microtime( true );
			$res = wp_remote_get( 'https://' . $host . '/', array( 'timeout' => 6, 'redirection' => 3, 'sslverify' => true, 'user-agent' => 'MAD4B-SCP-Fleet-Probe/1.0' ) );
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			$ok = ( $code >= 200 && $code < 400 );
			$llms_res = $ok ? wp_remote_head( 'https://' . $host . '/llms.txt', array( 'timeout' => 4, 'redirection' => 2, 'sslverify' => true ) ) : null;
			$llms_code = ( $llms_res && ! is_wp_error( $llms_res ) ) ? (int) wp_remote_retrieve_response_code( $llms_res ) : 0;
			$results[] = array( 'id' => $id, 'host' => $host, 'http_code' => $code, 'latency_ms' => $ms, 'llms_txt_code' => $llms_code, 'ok' => $ok, 'error' => is_wp_error( $res ) ? $res->get_error_message() : null );
			if ( ! $ok ) {
				$all_ok = false;
				$alerts[] = self::make_alert( $id, $host, 'hostinger_site_unreachable', 'critical', 'Hostinger site unreachable: ' . $host . ' (HTTP ' . $code . ')', array( $host . ' HTTP ' . $code . ' (' . $ms . 'ms)' ), 'Verify Hostinger origin availability, TLS certificate, and LiteSpeed/CDN status.' );
			} elseif ( $ms > 4000 ) {
				$alerts[] = self::make_alert( $id, $host, 'hostinger_site_slow', 'medium', 'Hostinger site slow response: ' . $host . ' (' . $ms . 'ms)', array( $host . ' ' . $ms . 'ms' ), 'Inspect Hostinger caching/LiteSpeed hit ratio and origin load.' );
			}
		}
		return array( 'ok' => $all_ok, 'checked_count' => count( $results ), 'results' => $results );
	}
}
