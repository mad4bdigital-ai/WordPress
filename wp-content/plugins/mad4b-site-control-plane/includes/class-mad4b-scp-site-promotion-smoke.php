<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Pure evaluator for post-promotion smoke, parity, and leak verification. */
final class MAD4B_SCP_Site_Promotion_Smoke {
	const CONTRACT = 'mad4b.site-promotion-smoke.v1';
	public static function evaluate( array $obs ) {
		$b = array();
		$http   = (int) ( $obs['http_status'] ?? 0 );
		$title  = ( true === ( $obs['title_present'] ?? false ) );
		$fatals = (int) ( $obs['fatal_error_count'] ?? 0 );
		$leaks  = (int) ( $obs['staging_url_leaks'] ?? 0 );
		$wpml   = ( true === ( $obs['wpml_ok'] ?? true ) );
		$op     = ( true === ( $obs['opcache_reloaded'] ?? true ) );
		if ( 200 !== $http ) { $b[] = array( 'code' => 'http_status_not_200', 'value' => $http ); }
		if ( ! $title ) { $b[] = array( 'code' => 'missing_html_title' ); }
		if ( $fatals > 0 ) { $b[] = array( 'code' => 'php_fatal_errors_detected', 'value' => $fatals ); }
		if ( $leaks > 0 ) { $b[] = array( 'code' => 'staging_url_leaks_detected', 'value' => $leaks ); }
		if ( ! $wpml ) { $b[] = array( 'code' => 'wpml_routing_check_failed' ); }
		if ( ! $op ) { $b[] = array( 'code' => 'opcache_reload_pending' ); }
		$res = array(
			'contract' => self::CONTRACT, 'passed' => empty( $b ), 'blockers' => $b,
			'checks' => array( 'http_status' => $http, 'title_present' => $title, 'fatal_error_count' => $fatals, 'staging_url_leaks' => $leaks, 'wpml_ok' => $wpml, 'opcache_reloaded' => $op ),
		);
		$res['smoke_digest'] = hash( 'sha256', json_encode( $res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		return $res;
	}
}
