<?php
/**
 * Pull-based Google Sheets cost sync for CPT `properties` (`Property Cost` tab).
 *
 * Site-neutral: reads spreadsheet ID, gid, tab name, and 1-based start row from
 * each property's own meta and delegates OAuth/API reads to
 * MAD4B_SCP_Google_Drive_Context when available.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Property_Cost_Sheet_Sync_V1', false ) ) {
    final class MAD4B_Property_Cost_Sheet_Sync_V1 {
        const POST_TYPE           = 'properties';
        const META_SHEET_ID       = 'property_cost_source_sheet_id';
        const META_GID            = 'property_cost_source_gid';
        const META_TAB_NAME       = 'property_cost_source_tab_name';
        const META_ROW_START      = 'property_cost_source_row_start';
        const META_ROW_HASH       = 'property_cost_source_row_hash';
        const META_LAST_SYNCED_AT = 'property_cost_last_synced_at';
        const META_SYNC_STATUS    = 'property_cost_sync_status';
        const META_START_COST     = 'property_start_cost';
        const META_CURRENCY       = 'property_cost_currency';
        const META_BASIS          = 'property_cost_basis';
        const META_SINGLE_COST    = 'property_single_cost';
        const META_DOUBLE_COST    = 'property_double_cost';
        const META_TRIPLE_COST    = 'property_triple_cost';
        const META_SEASONAL_COSTS = 'property_seasonal_costs';
        const CRON_HOOK           = 'mad4b_property_cost_sheet_sync_cron';
        const CRON_ENABLED_OPTION = 'mad4b_property_cost_sheet_sync_cron_enabled';
        const DEFAULT_CURRENCY    = 'USD';
        const DEFAULT_BASIS       = 'per_person';
        const NONCE_ACTION        = 'mad4b_property_cost_sync_now';

        const SEASON_COLUMNS = array(
            'summer'       => array( 'room' => 1, 'price' => 2, 'board' => 3, 'notes' => 4 ),
            'winter_26_27' => array( 'room' => 6, 'price' => 7, 'board' => 8, 'notes' => 9 ),
            'peak'         => array( 'room' => 11, 'price' => 12, 'board' => 13, 'notes' => 14 ),
        );

        public static function boot() {
            add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
            add_action( 'admin_post_mad4b_property_cost_sync_now', array( __CLASS__, 'handle_admin_sync' ) );
            add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_sync' ) );
            add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
            add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 48 );
            if ( defined( 'WP_CLI' ) && WP_CLI ) {
                WP_CLI::add_command( 'mad4b-property-cost', array( __CLASS__, 'wp_cli_command' ) );
            }
        }
        public static function manageable() {
            return current_user_can( 'manage_options' ) && current_user_can( 'commerce_manage_pricing' );
        }
        public static function register_rest_routes() {
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync/status', array(
                'methods' => 'GET',
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() {
                    return array( 'provider_available' => self::provider_available(), 'cron_enabled' => (bool) get_option( self::CRON_ENABLED_OPTION, false ) );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync', array(
                'methods' => 'POST',
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $post_id = (int) $req->get_param( 'post_id' );
                    $force   = (bool) $req->get_param( 'force' );
                    return $post_id > 0 ? self::sync_property( $post_id, $force ) : self::sync_all_configured( $force );
                },
            ) );
        }
        public static function register_abilities() {
            if ( ! function_exists( 'wp_register_ability' ) ) return;
            if ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/property-cost-sheet-sync' ) ) return;
            wp_register_ability( 'mad4b/property-cost-sheet-sync', array(
                'label' => 'Sync Property Cost Sheet',
                'description' => 'Trigger Google Sheets cost sync for one property or all configured properties.',
                'category' => 'mad4b-pricing',
                'input_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'execute_callback' => function( $in = array() ) {
                    $post_id = (int) ( is_array( $in ) ? ( $in['post_id'] ?? 0 ) : 0 );
                    $force   = ! empty( is_array( $in ) ? ( $in['force'] ?? false ) : false );
                    return $post_id > 0 ? self::sync_property( $post_id, $force ) : self::sync_all_configured( $force );
                },
                'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => false ) ),
            ) );
        }

        public static function normalize_board_type( $raw ) {
            $n = trim( (string) preg_replace( '/[.\s&\/_-]+/', ' ', strtolower( trim( (string) $raw ) ) ) );
            if ( '' === $n || '-' === $n ) return '';
            if ( in_array( $n, array( 'ro', 'room only' ), true ) ) return 'room-only';
            if ( in_array( $n, array( 'bb', 'b b', 'bed breakfast', 'bed and breakfast' ), true ) ) return 'bed-breakfast';
            if ( in_array( $n, array( 'hb', 'h b', 'half board' ), true ) ) return 'half-board';
            if ( in_array( $n, array( 'fb', 'f b', 'full board' ), true ) ) return 'full-board';
            if ( in_array( $n, array( 'ai', 'a i', 'all inclusive', 'soft ai', 'soft all inclusive', 'uai', 'ultra all inclusive' ), true ) ) return 'all-inclusive';
            return '';
        }

        public static function parse_price( $raw ) {
            if ( is_int( $raw ) || is_float( $raw ) ) return $raw > 0 ? round( (float) $raw, 2 ) : null;
            $c = trim( (string) $raw );
            if ( '' === $c || '-' === $c || '—' === $c ) return null;
            $c = str_replace( array( '$', '€', ',', 'USD', 'EUR', 'EGP', ' ' ), '', strtoupper( $c ) );
            return ( is_numeric( $c ) && (float) $c > 0 ) ? round( (float) $c, 2 ) : null;
        }

        public static function parse_property_block( array $rows, $offset_index = 0, array $options = array() ) {
            $o = max( 0, (int) $offset_index );
            $block = array(
                'single' => is_array( $rows[ $o ] ?? null ) ? $rows[ $o ] : array(),
                'double' => is_array( $rows[ $o + 1 ] ?? null ) ? $rows[ $o + 1 ] : array(),
                'triple' => is_array( $rows[ $o + 2 ] ?? null ) ? $rows[ $o + 2 ] : array(),
            );
            $name = trim( (string) ( $block['single'][0] ?? '' ) );
            $seasonal = array();
            $has_any = false;
            foreach ( self::SEASON_COLUMNS as $skey => $cols ) {
                $pr = array(); $bt = array(); $nt = array();
                foreach ( array( 'single', 'double', 'triple' ) as $occ ) {
                    $r = $block[ $occ ];
                    $pr[ $occ ] = self::parse_price( $r[ $cols['price'] ] ?? null );
                    if ( null !== $pr[ $occ ] ) $has_any = true;
                    $b = self::normalize_board_type( $r[ $cols['board'] ] ?? '' );
                    if ( '' !== $b ) $bt[] = $b;
                    $n = trim( (string) ( $r[ $cols['notes'] ] ?? '' ) );
                    if ( '' !== $n ) $nt[] = $n;
                }
                $seasonal[] = array(
                    'season_key'  => $skey,
                    'board_type'  => $bt[0] ?? '',
                    'single_cost' => null !== $pr['single'] ? (string) $pr['single'] : '',
                    'double_cost' => null !== $pr['double'] ? (string) $pr['double'] : '',
                    'triple_cost' => null !== $pr['triple'] ? (string) $pr['triple'] : '',
                    'notes'       => implode( "\n", array_values( array_unique( $nt ) ) ),
                );
            }
            $active = (string) ( $options['active_season'] ?? apply_filters( 'mad4b_property_cost_active_season', 'summer' ) );
            $arow = $seasonal[0];
            foreach ( $seasonal as $sr ) { if ( $sr['season_key'] === $active ) { $arow = $sr; break; } }
            $ap = array_filter( array( self::parse_price( $arow['single_cost'] ), self::parse_price( $arow['double_cost'] ), self::parse_price( $arow['triple_cost'] ) ), static fn( $v ) => null !== $v && $v > 0 );
            if ( empty( $ap ) ) {
                foreach ( $seasonal as $sr ) {
                    foreach ( array( 'single_cost', 'double_cost', 'triple_cost' ) as $k ) {
                        $p = self::parse_price( $sr[ $k ] );
                        if ( null !== $p && $p > 0 ) $ap[] = $p;
                    }
                }
            }
            return array(
                'property_name' => $name,
                'seasonal'      => $seasonal,
                'active_season' => $arow['season_key'],
                'single_cost'   => '' !== $arow['single_cost'] ? (float) $arow['single_cost'] : null,
                'double_cost'   => '' !== $arow['double_cost'] ? (float) $arow['double_cost'] : null,
                'triple_cost'   => '' !== $arow['triple_cost'] ? (float) $arow['triple_cost'] : null,
                'start_cost'    => ! empty( $ap ) ? min( $ap ) : null,
                'has_any_price' => $has_any,
                'row_hash'      => hash( 'sha256', wp_json_encode( array( 'property_name' => $name, 'seasonal' => $seasonal ) ) ),
            );
        }

        public static function provider_available() {
            return class_exists( 'MAD4B_SCP_Google_Drive_Context', false ) && method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_read_values' );
        }

        private static function resolve_tab_name( $sheet_id, $gid, $tab_name ) {
            $tab_name = trim( (string) $tab_name );
            if ( '' !== $tab_name ) return $tab_name;
            if ( '' === trim( (string) $gid ) || ! method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_list_tabs' ) )
                return new WP_Error( 'mad4b_property_cost_tab_missing', 'Property is missing source tab name and gid could not be resolved.' );
            $meta = MAD4B_SCP_Google_Drive_Context::sheets_list_tabs( $sheet_id );
            if ( is_wp_error( $meta ) ) return $meta;
            foreach ( $meta['tabs'] as $t ) { if ( (int) $t['sheet_id'] === (int) $gid ) return (string) $t['title']; }
            return new WP_Error( 'mad4b_property_cost_gid_not_found', 'No worksheet tab matched source gid ' . (int) $gid . '.' );
        }

        private static function escape_tab_for_a1( $tab ) { return "'" . str_replace( "'", "''", (string) $tab ) . "'"; }

        public static function sync_property( $post_id, $force = false, $prefetched_rows = null ) {
            $post_id = (int) $post_id;
            if ( $post_id <= 0 || self::POST_TYPE !== get_post_type( $post_id ) ) return array( 'post_id' => $post_id, 'status' => 'invalid_post' );
            if ( 'disabled' === (string) get_post_meta( $post_id, self::META_SYNC_STATUS, true ) ) return array( 'post_id' => $post_id, 'status' => 'skipped_disabled' );
            $sheet_id  = trim( (string) get_post_meta( $post_id, self::META_SHEET_ID, true ) );
            $gid       = trim( (string) get_post_meta( $post_id, self::META_GID, true ) );
            $tab_name  = trim( (string) get_post_meta( $post_id, self::META_TAB_NAME, true ) );
            $row_start = (int) get_post_meta( $post_id, self::META_ROW_START, true );
            if ( '' === $sheet_id || $row_start < 1 ) return array( 'post_id' => $post_id, 'status' => 'unconfigured' );
            if ( is_array( $prefetched_rows ) ) {
                $parsed = self::parse_property_block( $prefetched_rows, $row_start - 1 );
            } else {
                if ( ! self::provider_available() ) return array( 'post_id' => $post_id, 'status' => 'provider_unavailable' );
                $rt = self::resolve_tab_name( $sheet_id, $gid, $tab_name );
                if ( is_wp_error( $rt ) ) return array( 'post_id' => $post_id, 'status' => 'error', 'code' => $rt->get_error_code(), 'message' => $rt->get_error_message() );
                $res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, self::escape_tab_for_a1( $rt ) . '!A' . $row_start . ':O' . ( $row_start + 2 ) );
                if ( is_wp_error( $res ) ) return array( 'post_id' => $post_id, 'status' => 'error', 'code' => $res->get_error_code(), 'message' => $res->get_error_message() );
                $parsed = self::parse_property_block( $res['values'], 0 );
            }
            $prev_hash = (string) get_post_meta( $post_id, self::META_ROW_HASH, true );
            if ( ! $force && '' !== $prev_hash && hash_equals( $prev_hash, $parsed['row_hash'] ) ) return array( 'post_id' => $post_id, 'status' => 'unchanged', 'row_hash' => $parsed['row_hash'] );
            update_post_meta( $post_id, self::META_SEASONAL_COSTS, $parsed['seasonal'] );
            update_post_meta( $post_id, self::META_CURRENCY, '' !== (string) get_post_meta( $post_id, self::META_CURRENCY, true ) ? get_post_meta( $post_id, self::META_CURRENCY, true ) : self::DEFAULT_CURRENCY );
            update_post_meta( $post_id, self::META_BASIS, '' !== (string) get_post_meta( $post_id, self::META_BASIS, true ) ? get_post_meta( $post_id, self::META_BASIS, true ) : self::DEFAULT_BASIS );
            foreach ( array( 'single_cost' => self::META_SINGLE_COST, 'double_cost' => self::META_DOUBLE_COST, 'triple_cost' => self::META_TRIPLE_COST, 'start_cost' => self::META_START_COST ) as $k => $mk ) {
                if ( null !== $parsed[ $k ] ) update_post_meta( $post_id, $mk, $parsed[ $k ] );
            }
            $status = $parsed['has_any_price'] ? 'synced' : 'needs_review';
            update_post_meta( $post_id, self::META_ROW_HASH, $parsed['row_hash'] );
            update_post_meta( $post_id, self::META_LAST_SYNCED_AT, gmdate( 'c' ) );
            update_post_meta( $post_id, self::META_SYNC_STATUS, $status );
            return array( 'post_id' => $post_id, 'status' => $status, 'start_cost' => $parsed['start_cost'], 'row_hash' => $parsed['row_hash'], 'active' => $parsed['active_season'] );
        }

        public static function sync_all_configured( $force = false ) {
            if ( ! self::provider_available() ) return array( 'status' => 'provider_unavailable', 'results' => array() );
            $ids = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => self::META_SHEET_ID, 'value' => '', 'compare' => '!=' ), array( 'key' => self::META_ROW_START, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ) ) );
            $cache = array(); $results = array();
            foreach ( $ids as $pid ) {
                $sid = trim( (string) get_post_meta( $pid, self::META_SHEET_ID, true ) );
                $rt  = self::resolve_tab_name( $sid, get_post_meta( $pid, self::META_GID, true ), get_post_meta( $pid, self::META_TAB_NAME, true ) );
                if ( is_wp_error( $rt ) ) { $results[] = array( 'post_id' => $pid, 'status' => 'error', 'code' => $rt->get_error_code(), 'message' => $rt->get_error_message() ); continue; }
                $ck = $sid . '|' . $rt;
                if ( ! array_key_exists( $ck, $cache ) ) {
                    $res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sid, self::escape_tab_for_a1( $rt ) . '!A1:O500' );
                    $cache[ $ck ] = is_wp_error( $res ) ? $res : $res['values'];
                }
                if ( is_wp_error( $cache[ $ck ] ) ) { $e = $cache[ $ck ]; $results[] = array( 'post_id' => $pid, 'status' => 'error', 'code' => $e->get_error_code(), 'message' => $e->get_error_message() ); continue; }
                $results[] = self::sync_property( $pid, $force, $cache[ $ck ] );
            }
            return array( 'status' => 'completed', 'count' => count( $results ), 'results' => $results );
        }

        public static function run_scheduled_sync() { if ( get_option( self::CRON_ENABLED_OPTION, false ) ) self::sync_all_configured( false ); }
        public static function register_admin_menu() { add_submenu_page( 'edit.php?post_type=' . self::POST_TYPE, 'Property Cost Sheet Sync', 'Cost Sheet Sync', 'manage_options', 'mad4b-property-cost-sync', array( __CLASS__, 'render_admin_page' ) ); }
        public static function render_admin_page() {
            if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions.' );
            echo '<div class="wrap"><h1>Property Cost Sheet Sync</h1><p>Provider status: <strong>' . ( self::provider_available() ? 'Available' : 'Unavailable' ) . '</strong></p>';
            if ( isset( $_GET['synced'] ) ) echo '<div class="notice notice-success"><p>Sync completed (' . (int) $_GET['synced'] . ' properties processed).</p></div>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_property_cost_sync_now" />';
            wp_nonce_field( self::NONCE_ACTION ); submit_button( 'Sync Configured Properties Now' ); echo '</form></div>';
        }
        public static function handle_admin_sync() {
            if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions.' );
            check_admin_referer( self::NONCE_ACTION );
            $out = self::sync_all_configured( false );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-property-cost-sync', 'synced' => (int) ( $out['count'] ?? 0 ) ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function wp_cli_command( $args, $assoc_args ) {
            if ( ( $args[0] ?? 'sync' ) !== 'sync' ) WP_CLI::error( 'Usage: wp mad4b-property-cost sync [--post-id=<id>] [--force]' );
            $force = isset( $assoc_args['force'] );
            $out = isset( $assoc_args['post-id'] ) ? self::sync_property( (int) $assoc_args['post-id'], $force ) : self::sync_all_configured( $force );
            WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
        }
    }
    MAD4B_Property_Cost_Sheet_Sync_V1::boot();
}
