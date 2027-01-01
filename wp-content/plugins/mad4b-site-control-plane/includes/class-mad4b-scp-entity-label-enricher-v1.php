<?php
/**
 * MAD4B SCP Entity Label Enricher v1
 *
 * Additive, read-only, bounded enrichment layer that attaches human-readable
 * titles/names alongside numeric WordPress Post IDs and Term IDs across
 * MAD4B REST/MCP/Control Plane responses without removing or altering any
 * existing keys.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'MAD4B_SCP_Entity_Label_Enricher_V1', false ) ) {
    final class MAD4B_SCP_Entity_Label_Enricher_V1 {
        const VERSION = '1.0.0';
        const MAX_DEPTH = 7;
        const MAX_LOOKUPS = 80;

        /** @var array<int,string> */
        private static array $post_cache = [];

        /** @var array<int,string> */
        private static array $term_cache = [];

        private static array $post_key_map = [
            'post_id'             => 'post_title',
            'wp_post_id'          => 'post_title',
            'tour_id'             => 'tour_title',
            'related_tour_id'     => 'related_tour_title',
            'property_id'         => 'property_title',
            'related_property_id' => 'related_property_title',
            'parent_property_id'  => 'parent_property_title',
            'unit_id'             => 'unit_title',
            'transport_id'        => 'transport_title',
            'rate_id'             => 'rate_title',
        ];

        private static array $term_key_map = [
            'term_id'                 => 'term_name',
            'package_term_id'         => 'package_term_name',
            'related_package_term_id' => 'related_package_term_name',
            'program_term_id'         => 'program_term_name',
            'related_program_term_id' => 'related_program_term_name',
            'destination_term_id'     => 'destination_term_name',
            'season_term_id'          => 'season_term_name',
        ];

        public static function boot(): void {
            if ( function_exists( 'add_filter' ) ) {
                add_filter( 'rest_post_dispatch', [ __CLASS__, 'filter_rest_response' ], 50, 3 );
            }
        }

        public static function should_enrich_route( string $route ): bool {
            if ( $route === '' ) {
                return false;
            }
            foreach ( [ '/mad4b-', '/wp-abilities/', '/mcp/' ] as $prefix ) {
                if ( strpos( $route, $prefix ) === 0 || strpos( $route, $prefix ) !== false ) {
                    return true;
                }
            }
            return false;
        }

        public static function filter_rest_response( $result, $server, $request ) {
            if ( ! ( $result instanceof WP_REST_Response ) || ! ( $request instanceof WP_REST_Request ) ) {
                return $result;
            }
            if ( $result->is_error() ) {
                return $result;
            }
            $route = (string) $request->get_route();
            if ( ! self::should_enrich_route( $route ) ) {
                return $result;
            }
            $data = $result->get_data();
            if ( is_array( $data ) ) {
                $enriched = self::enrich( $data );
                $result->set_data( $enriched );
            }
            return $result;
        }

        public static function enrich( $data, array $opts = [] ) {
            $max_depth   = isset( $opts['max_depth'] ) ? (int) $opts['max_depth'] : self::MAX_DEPTH;
            $max_lookups = isset( $opts['max_lookups'] ) ? (int) $opts['max_lookups'] : self::MAX_LOOKUPS;
            $lookups     = 0;
            return self::walk( $data, 0, $max_depth, $lookups, $max_lookups );
        }

        private static function resolve_post_title( int $id, int &$lookups, int $max_lookups ): string {
            if ( $id <= 0 ) {
                return '';
            }
            if ( array_key_exists( $id, self::$post_cache ) ) {
                return self::$post_cache[ $id ];
            }
            if ( $lookups >= $max_lookups ) {
                return '';
            }
            $lookups++;
            $title = '';
            $raw = get_the_title( $id );
            if ( is_string( $raw ) && trim( $raw ) !== '' ) {
                $title = trim( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) );
            }
            self::$post_cache[ $id ] = $title;
            return $title;
        }

        private static function resolve_term_name( int $id, int &$lookups, int $max_lookups ): string {
            if ( $id <= 0 ) {
                return '';
            }
            if ( array_key_exists( $id, self::$term_cache ) ) {
                return self::$term_cache[ $id ];
            }
            if ( $lookups >= $max_lookups ) {
                return '';
            }
            $lookups++;
            $name = '';
            $term = get_term( $id );
            if ( $term && ! is_wp_error( $term ) && isset( $term->name ) ) {
                $name = trim( html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' ) );
            }
            self::$term_cache[ $id ] = $name;
            return $name;
        }

        private static function is_assoc( array $arr ): bool {
            if ( empty( $arr ) ) {
                return false;
            }
            return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
        }

        private static function walk( $node, int $depth, int $max_depth, int &$lookups, int $max_lookups ) {
            if ( ! is_array( $node ) || $depth >= $max_depth ) {
                return $node;
            }
            $out = [];
            $is_assoc = self::is_assoc( $node );
            foreach ( $node as $k => $v ) {
                $out[ $k ] = is_array( $v )
                    ? self::walk( $v, $depth + 1, $max_depth, $lookups, $max_lookups )
                    : $v;

                if ( ! $is_assoc || ! is_string( $k ) ) {
                    continue;
                }
                if ( isset( self::$post_key_map[ $k ] ) && is_numeric( $v ) && (int) $v > 0 ) {
                    $label_key = self::$post_key_map[ $k ];
                    if ( ! array_key_exists( $label_key, $node ) && ! array_key_exists( $label_key, $out ) ) {
                        $t = self::resolve_post_title( (int) $v, $lookups, $max_lookups );
                        if ( $t !== '' ) {
                            $out[ $label_key ] = $t;
                        }
                    }
                } elseif ( isset( self::$term_key_map[ $k ] ) && is_numeric( $v ) && (int) $v > 0 ) {
                    $label_key = self::$term_key_map[ $k ];
                    if ( ! array_key_exists( $label_key, $node ) && ! array_key_exists( $label_key, $out ) ) {
                        $n = self::resolve_term_name( (int) $v, $lookups, $max_lookups );
                        if ( $n !== '' ) {
                            $out[ $label_key ] = $n;
                        }
                    }
                }
            }
            return $out;
        }
    }
    MAD4B_SCP_Entity_Label_Enricher_V1::boot();
}
