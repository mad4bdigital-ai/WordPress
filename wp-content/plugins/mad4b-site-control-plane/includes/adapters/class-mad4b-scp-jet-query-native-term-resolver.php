<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Read-only native term identity lookup using real WordPress + WPML tables.
 * Never derives a local term ID from a source numeric ID or WPML trid.
 * Each invocation verifies registered taxonomy and unique (tax, slug, lang).
 * Returns null unless both exact and semantic lookups agree.
 * This file is an isolated candidate, not registered as a live WP ability.
 */
final class MAD4B_SCP_Jet_Query_Native_Term_Resolver {
    public static function find( $taxonomy, $slug, $language ) {
        global $wpdb;
        if ( ! is_string( $taxonomy ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,90}$/D', $taxonomy ) ||
            ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]*$/D', $slug ) ||
            ! is_string( $language ) || ! preg_match( '/^[a-z]{2,3}$/D', $language ) ||
            ! function_exists( 'taxonomy_exists' ) || ! taxonomy_exists( $taxonomy ) ||
            ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) )
            return null;
        $terms = $wpdb->terms ?? null;
        $tax_table = $wpdb->term_taxonomy ?? null;
        $trans = (string) ( $wpdb->prefix ?? '' ) . 'icl_translations';
        foreach ( array( $terms, $tax_table, $trans ) as $table ) {
            if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) ) return null;
        }
        $sql = $wpdb->prepare(
            "SELECT t.term_id,tt.term_taxonomy_id FROM `{$terms}` t " .
            "JOIN `{$tax_table}` tt ON tt.term_id=t.term_id " .
            "JOIN `{$trans}` tr ON tr.element_id=tt.term_taxonomy_id AND tr.element_type=%s " .
            "WHERE BINARY tt.taxonomy=BINARY %s AND BINARY t.slug=BINARY %s " .
            "AND BINARY tr.language_code=BINARY %s LIMIT 2",
            'tax_' . $taxonomy, $taxonomy, $slug, $language
        );
        if ( ! is_string( $sql ) ) return null;
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        if ( ! is_array( $rows ) || count( $rows ) !== 1 ||
            ! isset( $rows[0]['term_id'] ) || ! ctype_digit( (string) $rows[0]['term_id'] ) ||
            (int) $rows[0]['term_id'] < 1 ) return null;
        $result = self::resolve( (int) $rows[0]['term_id'], $taxonomy );
        return is_array( $result ) && $result['slug'] === $slug &&
            $result['language_code'] === $language ? $result : null;
    }
    public static function resolve( $term_id, $taxonomy ) {
        global $wpdb;
        if ( ! is_int( $term_id ) || $term_id < 1 ||
            ! is_string( $taxonomy ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,90}$/D', $taxonomy ) ||
            ! function_exists( 'taxonomy_exists' ) || ! taxonomy_exists( $taxonomy ) ||
            ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) )
            return null;
        $terms = $wpdb->terms ?? null;
        $tax_table = $wpdb->term_taxonomy ?? null;
        $trans = (string) ( $wpdb->prefix ?? '' ) . 'icl_translations';
        foreach ( array( $terms, $tax_table, $trans ) as $table ) {
            if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) )
                return null;
        }
        $type = 'tax_' . $taxonomy;
        $base = " FROM `{$terms}` t JOIN `{$tax_table}` tt ON tt.term_id=t.term_id "
            . "JOIN `{$trans}` tr ON tr.element_id=tt.term_taxonomy_id "
            . "AND tr.element_type=%s ";
        $fields = 'SELECT t.term_id,t.slug,tt.taxonomy,tt.term_taxonomy_id,tr.language_code';
        $sql = $wpdb->prepare( $fields . $base .
            'WHERE t.term_id=%d AND BINARY tt.taxonomy=BINARY %s LIMIT 2',
            $type, $term_id, $taxonomy );
        if ( ! is_string( $sql ) ) return null;
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        if ( ! is_array( $rows ) || count( $rows ) !== 1 ) return null;
        $row = $rows[0];
        $slug = $row['slug'] ?? null;
        $language = $row['language_code'] ?? null;
        if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]*$/D', $slug ) ||
            ! is_string( $language ) || ! preg_match( '/^[a-z]{2,3}$/D', $language ) ||
            (string) ( $row['term_id'] ?? '' ) !== (string) $term_id ||
            ( $row['taxonomy'] ?? null ) !== $taxonomy ) return null;
        // An ID may be unique while a semantic slug/language is ambiguous due
        // to a duplicate WPML translation or corrupt native taxonomy rows.
        $again = $wpdb->prepare( $fields . $base .
            'WHERE BINARY tt.taxonomy=BINARY %s AND BINARY t.slug=BINARY %s '
            . 'AND BINARY tr.language_code=BINARY %s LIMIT 2',
            $type, $taxonomy, $slug, $language );
        if ( ! is_string( $again ) ) return null;
        $semantic = $wpdb->get_results( $again, ARRAY_A );
        if ( ! is_array( $semantic ) || count( $semantic ) !== 1 ||
            (string) ( $semantic[0]['term_id'] ?? '' ) !== (string) $term_id ||
            (string) ( $semantic[0]['term_taxonomy_id'] ?? '' ) !== (string) ( $row['term_taxonomy_id'] ?? '' ) )
            return null;
        return array( 'id' => $term_id, 'taxonomy' => $taxonomy, 'slug' => $slug, 'language_code' => $language );
    }
}
