<?php
/**
 * Alert bucketing, filtering, environment gate, diff, remediation, and CLI
 * helpers for MAD4B_SCP_Activation_Policy_Audit.
 *
 * Split out to satisfy architecture-maintainability-policy.json domain
 * service line budgets without changing the public class API.
 */

if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI ) {
	exit;
}

trait MAD4B_SCP_Activation_Policy_Audit_Operations {

	/**
	 * Dynamic alert classification buckets by severity, surface, and category for scalable UI/automation.
	 *
	 * @param array<int,array<string,mixed>> $alerts
	 * @return array<string,array<string,int>>
	 */
	public static function bucket_alerts( $alerts ) {
		$by_sev = array();
		$by_cat = array();
		$by_sur = array();
		foreach ( $alerts as $a ) {
			$sev = isset( $a['severity'] ) ? (string) $a['severity'] : 'info';
			$cat = isset( $a['category'] ) ? (string) $a['category'] : 'general';
			$by_sev[ $sev ] = ( $by_sev[ $sev ] ?? 0 ) + 1;
			$by_cat[ $cat ] = ( $by_cat[ $cat ] ?? 0 ) + 1;
			foreach ( (array) ( $a['surfaces'] ?? array() ) as $s ) {
				$sk = (string) $s;
				$by_sur[ $sk ] = ( $by_sur[ $sk ] ?? 0 ) + 1;
			}
		}
		ksort( $by_sev );
		ksort( $by_cat );
		ksort( $by_sur );
		return array( 'by_severity' => $by_sev, 'by_category' => $by_cat, 'by_surface' => $by_sur );
	}

	/**
	 * Filter an audit snapshot dynamically by severity, surface, category, section, or search term.
	 *
	 * @param array<string,mixed> $snapshot
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function filter_snapshot( $snapshot, $args ) {
		$severity = isset( $args['severity'] ) ? strtolower( trim( (string) $args['severity'] ) ) : '';
		$surface  = isset( $args['surface'] ) ? strtolower( trim( (string) $args['surface'] ) ) : '';
		$category = isset( $args['category'] ) ? strtolower( trim( (string) $args['category'] ) ) : '';
		$section  = isset( $args['section'] ) ? trim( (string) $args['section'] ) : '';
		$search   = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';

		if ( isset( $snapshot['alerts'] ) && is_array( $snapshot['alerts'] ) && ( $severity || $surface || $category || $search ) ) {
			$filtered = array();
			foreach ( $snapshot['alerts'] as $a ) {
				if ( $severity && strtolower( (string) ( $a['severity'] ?? '' ) ) !== $severity ) { continue; }
				if ( $category && strtolower( (string) ( $a['category'] ?? '' ) ) !== $category ) { continue; }
				if ( $surface ) {
					$surfaces = array_map( 'strtolower', array_map( 'strval', (array) ( $a['surfaces'] ?? array() ) ) );
					if ( ! in_array( $surface, $surfaces, true ) ) { continue; }
				}
				if ( $search ) {
					$hay = strtolower( (string) ( $a['id'] ?? '' ) . ' ' . (string) ( $a['message'] ?? '' ) );
					if ( strpos( $hay, $search ) === false ) { continue; }
				}
				$filtered[] = $a;
			}
			$snapshot['alerts']                 = $filtered;
			$snapshot['alert_summary']          = self::summarize_alerts( $filtered );
			$snapshot['alert_taxonomy_buckets'] = self::bucket_alerts( $filtered );
		}

		if ( $section && isset( $snapshot[ $section ] ) ) {
			return array(
				'contract' => $snapshot['contract'],
				'section'  => $section,
				'data'     => $snapshot[ $section ],
			);
		}
		return $snapshot;
	}

	/**
	 * Resolve optional toggles (read-only defaults; production write is hard-locked false).
	 *
	 * @return array<string,bool>
	 */
	public static function get_toggles() {
		$stored = function_exists( 'get_option' ) ? get_option( self::TOGGLES_OPTION, array() ) : array();
		$merged = self::DEFAULT_TOGGLES;
		if ( is_array( $stored ) ) {
			foreach ( self::DEFAULT_TOGGLES as $k => $default ) {
				if ( array_key_exists( $k, $stored ) ) {
					$merged[ $k ] = (bool) $stored[ $k ];
				}
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'mad4b/activation_policy/toggles', $merged );
			if ( is_array( $filtered ) ) {
				foreach ( self::DEFAULT_TOGGLES as $k => $default ) {
					if ( array_key_exists( $k, $filtered ) ) {
						$merged[ $k ] = (bool) $filtered[ $k ];
					}
				}
			}
		}
		// Hard-locked non-overridable guardrails.
		$merged['allow_production_write'] = false;
		return $merged;
	}

	public static function detect_environment() {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$env = strtolower( trim( (string) wp_get_environment_type() ) );
			if ( $env !== '' ) {
				return $env;
			}
		}
		return 'production';
	}

	public static function is_production_environment() {
		$env = self::detect_environment();
		return ! in_array( $env, array( 'staging', 'development', 'local' ), true );
	}

	/**
	 * Generalized, fail-closed remediation gate usable across ANY environment.
	 * Production ALWAYS requires explicit owner attestation matching plan_sha256.
	 *
	 * @param string               $plan_sha256
	 * @param array<string,mixed>  $args
	 * @return array<string,mixed>
	 */
	public static function evaluate_execution_gate( $plan_sha256 = '', $args = array() ) {
		$env      = isset( $args['environment'] ) && is_string( $args['environment'] ) && $args['environment'] !== ''
			? strtolower( trim( $args['environment'] ) )
			: self::detect_environment();
		$is_prod  = ! in_array( $env, array( 'staging', 'development', 'local' ), true );
		$toggles  = self::get_toggles();
		$toggle_ok = $is_prod
			? ( ! empty( $toggles['enable_production_remediation'] ) || ! empty( $toggles['enable_remediation_any_env'] ) )
			: ( ! empty( $toggles['enable_staging_remediation'] ) || ! empty( $toggles['enable_remediation_any_env'] ) );

		$attest_required = $is_prod;
		$attest_given    = isset( $args['owner_attestation_sha256'] ) ? strtolower( trim( (string) $args['owner_attestation_sha256'] ) ) : '';
		$attest_ok       = ! $attest_required || ( $plan_sha256 !== '' && hash_equals( strtolower( (string) $plan_sha256 ), $attest_given ) );

		$allowed = $toggle_ok && $attest_ok;
		$reason  = '';
		if ( ! $toggle_ok ) {
			$reason = $is_prod ? 'production_remediation_toggle_disabled' : 'remediation_toggle_disabled';
		} elseif ( ! $attest_ok ) {
			$reason = 'production_denied_owner_attestation_required';
		}

		return array(
			'environment'                => $env,
			'is_production'              => $is_prod,
			'production_policy'          => 'deny',
			'owner_attestation_required' => $attest_required,
			'owner_attestation_verified' => $attest_required ? $attest_ok : null,
			'apply_allowed'              => $allowed,
			'blocked_reason'             => $reason,
			'plan_sha256'                => (string) $plan_sha256,
		);
	}

	public static function staging_remediation_allowed() {
		$gate = self::evaluate_execution_gate( '', array( 'environment' => self::detect_environment() ) );
		return ! $gate['is_production'] && ! empty( $gate['apply_allowed'] );
	}

	/**
	 * Compare a current snapshot against a baseline snapshot.
	 *
	 * @param array<string,mixed> $current
	 * @param array<string,mixed> $baseline
	 * @return array<string,mixed>
	 */
	public static function diff_snapshots( $current, $baseline ) {
		$opt_drift = array();
		$cur_opts  = isset( $current['options'] ) && is_array( $current['options'] ) ? $current['options'] : array();
		$base_opts = isset( $baseline['options'] ) && is_array( $baseline['options'] ) ? $baseline['options'] : array();
		$keys      = array_unique( array_merge( array_keys( $cur_opts ), array_keys( $base_opts ) ) );
		sort( $keys );
		foreach ( $keys as $k ) {
			$c_sha = (string) ( $cur_opts[ $k ]['sha256'] ?? '' );
			$b_sha = (string) ( $base_opts[ $k ]['sha256'] ?? '' );
			if ( $c_sha !== $b_sha ) {
				$opt_drift[] = array(
					'key'             => $k,
					'status'          => ! isset( $cur_opts[ $k ]['present'] ) || ! $cur_opts[ $k ]['present'] ? 'missing' : 'changed',
					'expected_sha256' => $c_sha,
					'target_sha256'   => $b_sha,
				);
			}
		}

		$cur_svc  = array_map( 'strval', (array) ( $current['disabled_services'] ?? array() ) );
		$base_svc = array_map( 'strval', (array) ( $baseline['disabled_services'] ?? array() ) );
		$cur_dst  = array_map( 'strval', (array) ( $current['disabled_destinations'] ?? array() ) );
		$base_dst = array_map( 'strval', (array) ( $baseline['disabled_destinations'] ?? array() ) );

		$regressed = array();
		$cur_g     = (array) ( $current['render_guards'] ?? array() );
		$base_g    = (array) ( $baseline['render_guards'] ?? array() );
		foreach ( $base_g as $gk => $gv ) {
			if ( $gv && empty( $cur_g[ $gk ] ) ) {
				$regressed[] = (string) $gk;
			}
		}

		$svc_added   = array_values( array_diff( $cur_svc, $base_svc ) );
		$svc_removed = array_values( array_diff( $base_svc, $cur_svc ) );
		$dst_added   = array_values( array_diff( $cur_dst, $base_dst ) );
		$dst_removed = array_values( array_diff( $base_dst, $cur_dst ) );
		$drift_count = count( $opt_drift ) + count( $svc_added ) + count( $svc_removed ) + count( $dst_added ) + count( $dst_removed ) + count( $regressed );

		return array(
			'has_drift'             => $drift_count > 0,
			'drift_count'           => $drift_count,
			'option_drift'          => $opt_drift,
			'disabled_services'     => array( 'added' => $svc_added, 'removed' => $svc_removed ),
			'disabled_destinations' => array( 'added' => $dst_added, 'removed' => $dst_removed ),
			'regressed_guards'      => $regressed,
		);
	}

	/**
	 * Build a fail-closed, Staging-only CAS dry-run remediation plan.
	 *
	 * @param array<string,mixed> $diff
	 * @return array<string,mixed>
	 */
	public static function build_remediation_plan( $diff, $args = array() ) {
		$actions = array();
		foreach ( (array) ( $diff['option_drift'] ?? array() ) as $item ) {
			$actions[] = array(
				'action'          => 'cas_sync_option',
				'key'             => (string) ( $item['key'] ?? '' ),
				'expected_sha256' => (string) ( $item['expected_sha256'] ?? '' ),
				'target_sha256'   => (string) ( $item['target_sha256'] ?? '' ),
				'requires_cas'    => true,
			);
		}
		foreach ( (array) ( $diff['disabled_services']['added'] ?? array() ) as $svc ) {
			$actions[] = array( 'action' => 'review_service_flag', 'key' => (string) $svc, 'change' => 'added', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_services']['removed'] ?? array() ) as $svc ) {
			$actions[] = array( 'action' => 'review_service_flag', 'key' => (string) $svc, 'change' => 'removed', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_destinations']['added'] ?? array() ) as $dst ) {
			$actions[] = array( 'action' => 'review_destination_flag', 'key' => (string) $dst, 'change' => 'added', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['disabled_destinations']['removed'] ?? array() ) as $dst ) {
			$actions[] = array( 'action' => 'review_destination_flag', 'key' => (string) $dst, 'change' => 'removed', 'requires_cas' => true );
		}
		foreach ( (array) ( $diff['regressed_guards'] ?? array() ) as $guard ) {
			$actions[] = array( 'action' => 'verify_render_guard', 'key' => (string) $guard, 'requires_cas' => false );
		}

		$plan_sha256 = hash( 'sha256', (string) json_encode( $actions ) );
		$gate        = self::evaluate_execution_gate( $plan_sha256, is_array( $args ) ? $args : array() );

		return array(
			'mode'                       => 'dry_run',
			'production_policy'          => $gate['production_policy'],
			'owner_attestation_required' => true,
			'owner_attestation_verified' => $gate['owner_attestation_verified'],
			'environment'                => $gate['environment'],
			'is_production'              => $gate['is_production'],
			'plan_sha256'                => $plan_sha256,
			'apply_allowed'              => $gate['apply_allowed'],
			'blocked_reason'             => $gate['blocked_reason'],
			'actions_count'              => count( $actions ),
			'actions'                    => $actions,
		);
	}

	public static function rest_diff( $request = null ) {
		$baseline = array();
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) && isset( $json['baseline'] ) && is_array( $json['baseline'] ) ) {
				$baseline = $json['baseline'];
			} elseif ( is_array( $json ) ) {
				$baseline = $json;
			}
		}
		$current = self::build_snapshot();
		$diff    = self::diff_snapshots( $current, $baseline );
		$payload = array(
			'contract' => 'mad4b.activation-policy-diff.v1',
			'diff'     => $diff,
			'plan'     => self::build_remediation_plan( $diff ),
		);
		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * WP-CLI: wp mad4b activation-policy audit [--severity=...] [--surface=...]
	 */
	public function audit( $args = array(), $assoc_args = array() ) {
		$snap = self::build_snapshot( is_array( $assoc_args ) ? $assoc_args : array() );
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::line( function_exists( 'wp_json_encode' ) ? wp_json_encode( $snap ) : json_encode( $snap ) );
		}
	}

	/**
	 * WP-CLI: wp mad4b activation-policy diff <baseline.json>
	 */
	public function diff( $args = array() ) {
		$file = isset( $args[0] ) ? (string) $args[0] : '';
		if ( $file === '' || ! is_readable( $file ) ) {
			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::error( 'Missing or unreadable baseline JSON file.' );
			}
			return;
		}
		$baseline = json_decode( (string) file_get_contents( $file ), true );
		if ( ! is_array( $baseline ) ) {
			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::error( 'Invalid baseline JSON.' );
			}
			return;
		}
		$diff    = self::diff_snapshots( self::build_snapshot(), $baseline );
		$payload = array(
			'contract' => 'mad4b.activation-policy-diff.v1',
			'diff'     => $diff,
			'plan'     => self::build_remediation_plan( $diff ),
		);
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::line( function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload ) );
		}
	}
}
