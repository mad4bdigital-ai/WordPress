<?php
/**
 * Scoped compatibility for previously discovered ChatGPT OAuth root endpoints.
 * The canonical MAD4B authority stays /oauth/mcp; independent OAuth providers
 * at /oauth/authorize remain untouched for other clients.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'parse_request', static function () {
    $request_path = wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
    if ( ! is_string( $request_path ) || '/oauth/authorize' !== rtrim( $request_path, '/' ) ) return;
    if ( 'GET' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) return;
    $params = wp_unslash( $_GET );
    if ( ! is_array( $params ) ) return;
    foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method' ) as $required ) {
        if ( ! isset( $params[$required] ) || ! is_string( $params[$required] ) ) return;
    }
    $client = trim( $params['client_id'] );
    $prefix = 'https://chatgpt.com/oauth/';
    $legacy = 'https://chatgpt.com/oauth/client.json';
    $is_scoped = 1 === preg_match( '#^https://chatgpt\\.com/oauth/([A-Za-z0-9_-]{8,96})/client\\.json$#D', $client, $matches );
    if ( ! hash_equals( $legacy, $client ) && ! $is_scoped ) return;
    $redirect = $is_scoped ? 'https://chatgpt.com/connector/oauth/' . $matches[1] : 'https://chatgpt.com/connector_platform_oauth_redirect';
    if ( ! hash_equals( $redirect, $params['redirect_uri'] ) ) return;
    if ( 'code' !== $params['response_type'] || 'S256' !== $params['code_challenge_method'] ) return;
    if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{43,128}$/D', $params['code_challenge'] ) ) return;
    if ( ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) || ! MAD4B_SCP_Local_OAuth_Server::runtime_identity_status()['effective'] ) return;

    $expected_resource = untrailingslashit( rest_url( 'mcp/mad4b-chatgpt' ) );
    $resource = isset( $params['resource'] ) && is_string( $params['resource'] ) ? untrailingslashit( trim( $params['resource'] ) ) : '';
    if ( '' !== $resource && ! hash_equals( $expected_resource, $resource ) ) return;
    $scope = isset( $params['scope'] ) && is_string( $params['scope'] ) ? trim( $params['scope'] ) : '';
    // Old root OAuth advertises 'mcp'. Its compatibility scope here is read ONLY.
    if ( '' === $scope || 'mcp' === $scope ) $scope = 'mad4b:read';
    if ( ! in_array( $scope, array( 'mad4b:read', 'mad4b:read offline_access' ), true ) ) return;
    $params['scope'] = $scope;
    $params['resource'] = $expected_resource;
    // Redirect to the canonical authorization endpoint; do not mint authority,
    // do not weaken PKCE or metadata checks, do not modify Rank Math routes.
    $allowed_keys = array( 'response_type', 'client_id', 'redirect_uri', 'scope', 'resource', 'code_challenge', 'code_challenge_method', 'state' );
    $forward = array_intersect_key( $params, array_fill_keys( $allowed_keys, true ) );
    foreach ( $forward as $value ) if ( ! is_string( $value ) || strlen( $value ) > 2048 ) return;
    $destination = add_query_arg( $forward, MAD4B_SCP_Local_OAuth_Server::authorize_url() );
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    wp_safe_redirect( $destination, 302, 'MAD4B ChatGPT OAuth Legacy Route Compatibility' );
    exit;
}, -100 );
