<?php
/**
 * Plugin Name: MAD4B Legacy Attachment Lookup Memo
 * Description: Per-request memoization of legacy-host attachment URL lookups without changing their resolved IDs or data.
 * Version: 1.0.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// The source import left legacy gallery URLs in tour metadata. Memoize exact
// WordPress results until media reconciliation corrects the source records.
// No persistent negative caching: newly imported media is found by the next request.
(function () {
    $memo = array();
    $max_entries = 1024;
    $legacy_prefix = (string)get_option('mad4b_legacy_uploads_prefix',''); if ($legacy_prefix==='') { return $url; }
    $key_for = static function ( $url ) {
        $language = (string) apply_filters( 'wpml_current_language', null );
        return $language . '|' . $url;
    };
    add_filter( 'pre_attachment_url_to_postid', static function ( $existing, $url ) use ( &$memo, $legacy_prefix, $key_for ) {
        if ( null !== $existing || ! is_string( $url ) || ! str_starts_with( $url, $legacy_prefix ) ) {
            return $existing;
        }
        $key = $key_for( $url );
        return array_key_exists( $key, $memo ) ? (int) $memo[ $key ] : null;
    }, PHP_INT_MAX, 2 );
    add_filter( 'attachment_url_to_postid', static function ( $id, $url ) use ( &$memo, $max_entries, $legacy_prefix, $key_for ) {
        if ( is_string( $url ) && str_starts_with( $url, $legacy_prefix ) && count( $memo ) < $max_entries ) {
            $memo[ $key_for( $url ) ] = (int) $id;
        }
        return $id;
    }, PHP_INT_MAX, 2 );
})();
