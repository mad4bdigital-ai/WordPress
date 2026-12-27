<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Validated Staging <-> Production site promotion pairs registry (no credentials). */
final class MAD4B_SCP_Site_Promotion_Registry {
	const CONTRACT = 'mad4b.site-promotion-registry.v1';
	const OPTION   = 'mad4b_scp_site_promotion_pairs_v1';
	public static function boot() { add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ), 10 ); }
	public static function register_rest_routes() {
		if ( ! function_exists( 'register_rest_route' ) ) { return; }
		register_rest_route( 'mad4b/v1', '/site-promotion/pairs', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_list' ), 'permission_callback' => array( 'MAD4B_SCP_Site_Promotion_Controller', 'can_plan' ) ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_upsert' ), 'permission_callback' => array( 'MAD4B_SCP_Site_Promotion_Controller', 'can_plan' ) ),
		) );
	}
	public static function validate_pair( array $raw ) {
		$blockers = array();
		$pair_id  = strtolower( trim( (string) ( $raw['pair_id'] ?? '' ) ) );
		$hosting  = strtolower( trim( (string) ( $raw['hosting_type'] ?? 'hostinger' ) ) );
		$src_url  = rtrim( trim( (string) ( $raw['source_url'] ?? '' ) ), '/' );
		$tgt_url  = rtrim( trim( (string) ( $raw['target_url'] ?? '' ) ), '/' );
		$src_path = rtrim( trim( (string) ( $raw['source_path'] ?? '' ) ), '/' );
		$tgt_path = rtrim( trim( (string) ( $raw['target_path'] ?? '' ) ), '/' );
		$cfg_pol  = strtolower( trim( (string) ( $raw['wp_config_policy'] ?? 'exclude' ) ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{1,63}$/', $pair_id ) ) { $blockers[] = array( 'code' => 'invalid_pair_id' ); }
		if ( ! in_array( $hosting, array( 'hostinger', 'vps' ), true ) ) { $blockers[] = array( 'code' => 'invalid_hosting_type' ); }
		if ( '' === $src_url || '' === $tgt_url || $src_url === $tgt_url ) { $blockers[] = array( 'code' => 'invalid_url_pair' ); }
		if ( '' === $src_path || '' === $tgt_path || $src_path === $tgt_path ) { $blockers[] = array( 'code' => 'invalid_path_pair' ); }
		if ( 'exclude' !== $cfg_pol ) { $blockers[] = array( 'code' => 'wp_config_must_be_excluded' ); }
		$label = trim( strip_tags( (string) ( $raw['label'] ?? $pair_id ) ) );
		return array(
			'contract' => self::CONTRACT, 'ok' => empty( $blockers ), 'blockers' => $blockers,
			'pair' => array(
				'pair_id' => $pair_id, 'label' => $label, 'hosting_type' => $hosting,
				'source_scope' => trim( (string) ( $raw['source_scope'] ?? '' ) ),
				'target_scope' => trim( (string) ( $raw['target_scope'] ?? '' ) ),
				'source_url' => $src_url, 'target_url' => $tgt_url,
				'source_path' => $src_path, 'target_path' => $tgt_path,
				'wp_config_policy' => 'exclude', 'enabled' => false,
			),
		);
	}
	public static function list_pairs() {
		$s = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return is_array( $s ) ? $s : array();
	}
	public static function rest_list() { $p = self::list_pairs(); return array( 'contract' => self::CONTRACT, 'count' => count( $p ), 'pairs' => array_values( $p ) ); }
	public static function rest_upsert( $req ) {
		$raw = is_object( $req ) && method_exists( $req, 'get_json_params' ) ? (array) $req->get_json_params() : array();
		$res = self::validate_pair( $raw );
		if ( ! $res['ok'] ) { return $res; }
		$pairs = self::list_pairs(); $pairs[ $res['pair']['pair_id'] ] = $res['pair'];
		if ( function_exists( 'update_option' ) ) { update_option( self::OPTION, $pairs, false ); }
		$res['saved'] = true; return $res;
	}
}
