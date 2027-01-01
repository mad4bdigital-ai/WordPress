<?php
/**
 * Pull-based Google Sheets cost sync for CPT `tours-and-activities` (`Cost` tab).
 *
 * Site-neutral: reads spreadsheet ID, gid, tab name, row number, and optional
 * column letters from each tour's own meta and delegates OAuth/API reads to
 * MAD4B_SCP_Google_Drive_Context when available.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Tour_Cost_Sheet_Sync_V1', false ) ) {
    final class MAD4B_Tour_Cost_Sheet_Sync_V1 {
        const POST_TYPE           = 'tours-and-activities';
        const META_SHEET_ID       = 'tour_cost_source_sheet_id';
        const META_GID            = 'tour_cost_source_gid';
        const META_TAB_NAME       = 'tour_cost_source_tab_name';
        const META_ROW_START      = 'tour_cost_source_row_start';
        const META_PRICE_COL      = 'tour_cost_source_price_col';
        const META_CURRENCY_COL   = 'tour_cost_source_currency_col';
        const META_BASIS_COL      = 'tour_cost_source_basis_col';
        const META_ROW_HASH       = 'tour_cost_source_row_hash';
        const META_LAST_SYNCED_AT = 'tour_cost_last_synced_at';
        const META_SYNC_STATUS    = 'tour_cost_sync_status';
        const META_START_COST     = 'tour_start_cost';
        const META_CURRENCY       = 'tour_cost_currency';
        const META_BASIS          = 'tour_cost_basis';
        const CRON_HOOK           = 'mad4b_tour_cost_sheet_sync_cron';
        const CRON_ENABLED_OPTION    = 'mad4b_tour_cost_sheet_sync_cron_enabled';
        const CRON_INTERVAL_OPTION   = 'mad4b_tour_cost_sheet_sync_cron_interval';
        const WEBHOOK_ENABLED_OPTION = 'mad4b_tour_cost_sheet_sync_webhook_enabled';
        const WEBHOOK_TOKEN_OPTION   = 'mad4b_tour_cost_sheet_sync_webhook_token';
        const LOCK_KEY               = 'mad4b_tour_cost_sync_lock_v1';
        const AUTO_NONCE_ACTION      = 'mad4b_tour_cost_sync_automation';
        const REPORT_OPTION          = 'mad4b_tour_cost_sync_last_report_v1';
        const DEFAULT_PRICE_COL   = 'B';
        const DEFAULT_CURRENCY    = 'USD';
        const DEFAULT_BASIS       = 'per_person';
        const NONCE_ACTION        = 'mad4b_tour_cost_sync_now';
        const METABOX_NONCE       = 'mad4b_tour_cost_source_meta_save';

        public static function boot() {
            add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
            add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
            add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta_box' ) );
            add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
            add_action( 'admin_post_mad4b_tour_cost_sync_now', array( __CLASS__, 'handle_admin_sync' ) );
            add_action( 'admin_post_mad4b_tour_cost_sync_automation', array( __CLASS__, 'handle_admin_automation' ) );
            add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_sync' ) );
            add_action( 'admin_bar_menu', array( __CLASS__, 'register_admin_bar_node' ), 105 );
            add_action( 'admin_head', array( __CLASS__, 'render_admin_bar_styles' ) );
            add_action( 'wp_head', array( __CLASS__, 'render_admin_bar_styles' ) );
            add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
            add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 49 );
            if ( defined( 'WP_CLI' ) && WP_CLI ) {
                WP_CLI::add_command( 'mad4b-tour-cost', array( __CLASS__, 'wp_cli_command' ) );
            }
        }
        public static function manageable() {
            return current_user_can( 'manage_options' ) && current_user_can( 'commerce_manage_pricing' );
        }
        public static function register_rest_routes() {
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-sync/status', array(
                'methods' => 'GET',
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() {
                    $next = wp_next_scheduled( self::CRON_HOOK );
                    return array( 'provider_available' => self::provider_available(), 'cron_enabled' => (bool) get_option( self::CRON_ENABLED_OPTION, false ), 'cron_interval' => self::get_cron_interval(), 'cron_next_run_utc' => $next ? gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' : null, 'webhook_enabled' => (bool) get_option( self::WEBHOOK_ENABLED_OPTION, false ), 'webhook_url' => rest_url( 'mad4b-pricing/v1/tour-cost-sync/webhook' ) );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-sync/webhook', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, 'handle_webhook' ) ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-sync', array(
                'methods' => 'POST',
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $post_id = (int) $req->get_param( 'post_id' );
                    $force   = (bool) $req->get_param( 'force' );
                    return $post_id > 0 ? self::sync_tour( $post_id, $force ) : self::sync_all_configured( $force );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-sync/apply', array(
                'methods' => 'POST',
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $items = $req->get_param( 'items' );
                    $force = (bool) $req->get_param( 'force' );
                    return self::apply_cost_items( is_array( $items ) ? $items : array(), $force );
                },
            ) );
        }
        public static function register_abilities() {
            if ( ! function_exists( 'wp_register_ability' ) ) return;
            if ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/tour-cost-sheet-sync' ) ) return;
            wp_register_ability( 'mad4b/tour-cost-sheet-sync', array(
                'label' => 'Sync Tour Cost Sheet',
                'description' => 'Trigger Google Sheets cost sync for one tour or all configured tours.',
                'category' => 'mad4b-pricing',
                'input_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'execute_callback' => function( $in = array() ) {
                    $post_id = (int) ( is_array( $in ) ? ( $in['post_id'] ?? 0 ) : 0 );
                    $force   = ! empty( is_array( $in ) ? ( $in['force'] ?? false ) : false );
                    return $post_id > 0 ? self::sync_tour( $post_id, $force ) : self::sync_all_configured( $force );
                },
                'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => false ) ),
            ) );
        }

        public static function col_to_index( $col ) {
            $col = preg_replace( '/[^A-Z]/', '', strtoupper( (string) $col ) );
            if ( '' === $col ) return null;
            $idx = 0; $len = strlen( $col );
            for ( $i = 0; $i < $len; $i++ ) {
                $idx = $idx * 26 + ( ord( $col[ $i ] ) - 64 );
            }
            return $idx - 1;
        }

        public static function parse_price( $raw ) {
            if ( is_int( $raw ) || is_float( $raw ) ) return $raw > 0 ? round( (float) $raw, 2 ) : null;
            $c = trim( (string) $raw );
            if ( '' === $c || '-' === $c || '—' === $c ) return null;
            $c = str_replace( array( '$', '€', '£', ',', 'USD', 'EUR', 'EGP', 'GBP', ' ' ), '', strtoupper( $c ) );
            return ( is_numeric( $c ) && (float) $c > 0 ) ? round( (float) $c, 2 ) : null;
        }

        public static function normalize_currency( $raw ) {
            $c = strtoupper( trim( (string) $raw ) );
            return preg_match( '/^[A-Z]{3}$/', $c ) ? $c : '';
        }

        public static function normalize_basis( $raw ) {
            $n = trim( (string) preg_replace( '/[.\s&\/_-]+/', ' ', strtolower( trim( (string) $raw ) ) ) );
            if ( '' === $n || '-' === $n ) return '';
            if ( in_array( $n, array( 'per person', 'pp', 'person', 'per pax', 'pax', 'adult' ), true ) ) return 'per_person';
            if ( in_array( $n, array( 'per group', 'group', 'private group' ), true ) ) return 'per_group';
            if ( in_array( $n, array( 'per booking', 'booking', 'flat', 'total' ), true ) ) return 'per_booking';
            if ( in_array( $n, array( 'per vehicle', 'vehicle', 'per car', 'car' ), true ) ) return 'per_vehicle';
            if ( in_array( $n, array( 'per room', 'room' ), true ) ) return 'per_room';
            if ( in_array( $n, array( 'per night', 'night' ), true ) ) return 'per_night';
            return '';
        }

        public static function parse_tour_row( array $row, array $cols = array() ) {
            $pidx = self::col_to_index( $cols['price_col'] ?? self::DEFAULT_PRICE_COL );
            $cidx = self::col_to_index( $cols['currency_col'] ?? '' );
            $bidx = self::col_to_index( $cols['basis_col'] ?? '' );
            $price = null !== $pidx ? self::parse_price( $row[ $pidx ] ?? null ) : null;
            $currency = null !== $cidx ? self::normalize_currency( $row[ $cidx ] ?? '' ) : '';
            $basis = null !== $bidx ? self::normalize_basis( $row[ $bidx ] ?? '' ) : '';
            $payload = array(
                'start_cost' => null !== $price ? (string) $price : '',
                'currency'   => $currency,
                'basis'      => $basis,
            );
            $encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload );
            return array(
                'start_cost' => $price,
                'currency'   => $currency,
                'basis'      => $basis,
                'has_price'  => null !== $price && $price > 0,
                'row_hash'   => hash( 'sha256', (string) $encoded ),
            );
        }

        public static function provider_available() {
            return class_exists( 'MAD4B_SCP_Google_Drive_Context', false ) && method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_read_values' );
        }

        private static function resolve_tab_name( $sheet_id, $gid, $tab_name ) {
            $tab_name = trim( (string) $tab_name );
            if ( '' !== $tab_name ) return $tab_name;
            if ( '' === trim( (string) $gid ) || ! method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_list_tabs' ) )
                return new WP_Error( 'mad4b_tour_cost_tab_missing', 'Tour is missing source tab name and gid could not be resolved.' );
            $meta = MAD4B_SCP_Google_Drive_Context::sheets_list_tabs( $sheet_id );
            if ( is_wp_error( $meta ) ) return $meta;
            foreach ( $meta['tabs'] as $t ) { if ( (int) $t['sheet_id'] === (int) $gid ) return (string) $t['title']; }
            return new WP_Error( 'mad4b_tour_cost_gid_not_found', 'No worksheet tab matched source gid ' . (int) $gid . '.' );
        }

        private static function escape_tab_for_a1( $tab ) { return "'" . str_replace( "'", "''", (string) $tab ) . "'"; }

        public static function sync_tour( $post_id, $force = false, $prefetched_rows = null ) {
            $post_id = (int) $post_id;
            if ( $post_id <= 0 || self::POST_TYPE !== get_post_type( $post_id ) ) return array( 'post_id' => $post_id, 'status' => 'invalid_post' );
            if ( class_exists( 'MAD4B_Pricing_Source_Mode_V1' ) && MAD4B_Pricing_Source_Mode_V1::is_internal( $post_id, 'tours-and-activities' ) ) return array( 'post_id' => $post_id, 'status' => 'skipped_internal_source' );
            if ( 'disabled' === (string) get_post_meta( $post_id, self::META_SYNC_STATUS, true ) ) return array( 'post_id' => $post_id, 'status' => 'skipped_disabled' );
            $sheet_id  = trim( (string) get_post_meta( $post_id, self::META_SHEET_ID, true ) );
            $gid       = trim( (string) get_post_meta( $post_id, self::META_GID, true ) );
            $tab_name  = trim( (string) get_post_meta( $post_id, self::META_TAB_NAME, true ) );
            $row_start = (int) get_post_meta( $post_id, self::META_ROW_START, true );
            $pcol      = trim( (string) get_post_meta( $post_id, self::META_PRICE_COL, true ) );
            $cols      = array(
                'price_col'    => '' !== $pcol ? strtoupper( $pcol ) : self::DEFAULT_PRICE_COL,
                'currency_col' => strtoupper( trim( (string) get_post_meta( $post_id, self::META_CURRENCY_COL, true ) ) ),
                'basis_col'    => strtoupper( trim( (string) get_post_meta( $post_id, self::META_BASIS_COL, true ) ) ),
            );
            if ( '' === $sheet_id || $row_start < 1 ) return array( 'post_id' => $post_id, 'status' => 'unconfigured' );
            if ( is_array( $prefetched_rows ) ) {
                $row = is_array( $prefetched_rows[ $row_start - 1 ] ?? null ) ? $prefetched_rows[ $row_start - 1 ] : array();
            } else {
                if ( ! self::provider_available() ) return array( 'post_id' => $post_id, 'status' => 'provider_unavailable' );
                $rt = self::resolve_tab_name( $sheet_id, $gid, $tab_name );
                if ( is_wp_error( $rt ) ) {
                    update_post_meta( $post_id, self::META_SYNC_STATUS, 'error' );
                    return array( 'post_id' => $post_id, 'status' => 'error', 'code' => $rt->get_error_code(), 'message' => $rt->get_error_message() );
                }
                $res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, self::escape_tab_for_a1( $rt ) . '!A' . $row_start . ':Z' . $row_start );
                if ( is_wp_error( $res ) ) {
                    update_post_meta( $post_id, self::META_SYNC_STATUS, 'error' );
                    return array( 'post_id' => $post_id, 'status' => 'error', 'code' => $res->get_error_code(), 'message' => $res->get_error_message() );
                }
                $row = is_array( $res['values'][0] ?? null ) ? $res['values'][0] : array();
            }
            $parsed = self::parse_tour_row( $row, $cols );
            $prev_hash = (string) get_post_meta( $post_id, self::META_ROW_HASH, true );
            if ( ! $force && '' !== $prev_hash && hash_equals( $prev_hash, $parsed['row_hash'] ) ) {
                update_post_meta( $post_id, self::META_SYNC_STATUS, 'unchanged' );
                return array( 'post_id' => $post_id, 'status' => 'unchanged', 'row_hash' => $parsed['row_hash'] );
            }
            if ( null !== $parsed['start_cost'] ) update_post_meta( $post_id, self::META_START_COST, $parsed['start_cost'] );
            $cur = '' !== $parsed['currency'] ? $parsed['currency'] : ( '' !== (string) get_post_meta( $post_id, self::META_CURRENCY, true ) ? get_post_meta( $post_id, self::META_CURRENCY, true ) : self::DEFAULT_CURRENCY );
            $bas = '' !== $parsed['basis'] ? $parsed['basis'] : ( '' !== (string) get_post_meta( $post_id, self::META_BASIS, true ) ? get_post_meta( $post_id, self::META_BASIS, true ) : self::DEFAULT_BASIS );
            update_post_meta( $post_id, self::META_CURRENCY, $cur );
            update_post_meta( $post_id, self::META_BASIS, $bas );
            $status = $parsed['has_price'] ? 'synced' : 'needs_review';
            $synced_at = gmdate( 'c' );
            update_post_meta( $post_id, self::META_ROW_HASH, $parsed['row_hash'] );
            update_post_meta( $post_id, self::META_LAST_SYNCED_AT, $synced_at );
            update_post_meta( $post_id, self::META_SYNC_STATUS, $status );
            do_action( 'mad4b/tour_pricing/updated', $post_id );
            $propagated = self::propagate_cost_to_translations( $post_id, $parsed['start_cost'], $cur, $bas, $parsed['row_hash'], $status, $synced_at );
            return array( 'post_id' => $post_id, 'status' => $status, 'start_cost' => $parsed['start_cost'], 'currency' => $cur, 'basis' => $bas, 'row_hash' => $parsed['row_hash'], 'propagated_translations' => $propagated );
        }

        public static function propagate_cost_to_translations( $source_post_id, $start_cost, $currency, $basis, $row_hash = '', $status = 'synced', $synced_at = '' ) {
            $source_post_id = (int) $source_post_id;
            if ( $source_post_id <= 0 ) return array();
            $element_type = 'post_' . self::POST_TYPE;
            $sibling_ids  = array();
            $trid         = apply_filters( 'wpml_element_trid', null, $source_post_id, $element_type );
            if ( $trid ) {
                $translations = apply_filters( 'wpml_get_element_translations', null, $trid, $element_type );
                if ( is_array( $translations ) ) {
                    foreach ( $translations as $t ) {
                        $tid = is_object( $t ) && isset( $t->element_id ) ? (int) $t->element_id : ( is_array( $t ) && isset( $t['element_id'] ) ? (int) $t['element_id'] : 0 );
                        if ( $tid > 0 && $tid !== $source_post_id && self::POST_TYPE === get_post_type( $tid ) ) {
                            $sibling_ids[] = $tid;
                        }
                    }
                }
            }
            if ( empty( $sibling_ids ) ) {
                global $wpdb;
                $icl_table = $wpdb->prefix . 'icl_translations';
                if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $icl_table ) ) === $icl_table ) {
                    $db_trid = $wpdb->get_var( $wpdb->prepare( "SELECT trid FROM {$icl_table} WHERE element_id = %d AND element_type = %s LIMIT 1", $source_post_id, $element_type ) );
                    if ( $db_trid ) {
                        $db_ids = $wpdb->get_col( $wpdb->prepare( "SELECT element_id FROM {$icl_table} WHERE trid = %d AND element_type = %s AND element_id != %d", (int) $db_trid, $element_type, $source_post_id ) );
                        foreach ( (array) $db_ids as $tid ) {
                            $tid = (int) $tid;
                            if ( $tid > 0 && self::POST_TYPE === get_post_type( $tid ) ) {
                                $sibling_ids[] = $tid;
                            }
                        }
                    }
                }
            }
            $sibling_ids = array_values( array_unique( $sibling_ids ) );
            $synced_at   = '' !== $synced_at ? $synced_at : gmdate( 'c' );
            $updated     = array();
            foreach ( $sibling_ids as $tid ) {
                if ( null !== $start_cost ) update_post_meta( $tid, self::META_START_COST, $start_cost );
                if ( '' !== $currency ) update_post_meta( $tid, self::META_CURRENCY, $currency );
                if ( '' !== $basis ) update_post_meta( $tid, self::META_BASIS, $basis );
                if ( '' !== $row_hash ) update_post_meta( $tid, self::META_ROW_HASH, $row_hash );
                update_post_meta( $tid, self::META_LAST_SYNCED_AT, $synced_at );
                update_post_meta( $tid, self::META_SYNC_STATUS, $status );
                do_action( 'mad4b/tour_pricing/updated', $tid );
                $updated[] = $tid;
            }
            return $updated;
        }

        public static function sync_all_configured( $force = false ) {
            if ( ! self::provider_available() ) return array( 'status' => 'provider_unavailable', 'results' => array() );
            $ids = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => self::META_SHEET_ID, 'value' => '', 'compare' => '!=' ), array( 'key' => self::META_ROW_START, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ) ) );
            $cache = array(); $results = array();
            foreach ( $ids as $pid ) {
                $sid = trim( (string) get_post_meta( $pid, self::META_SHEET_ID, true ) );
                $rt  = self::resolve_tab_name( $sid, get_post_meta( $pid, self::META_GID, true ), get_post_meta( $pid, self::META_TAB_NAME, true ) );
                if ( is_wp_error( $rt ) ) { update_post_meta( $pid, self::META_SYNC_STATUS, 'error' ); $results[] = array( 'post_id' => $pid, 'status' => 'error', 'code' => $rt->get_error_code(), 'message' => $rt->get_error_message() ); continue; }
                $ck = $sid . '|' . $rt;
                if ( ! array_key_exists( $ck, $cache ) ) {
                    $res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sid, self::escape_tab_for_a1( $rt ) . '!A1:Z500' );
                    $cache[ $ck ] = is_wp_error( $res ) ? $res : $res['values'];
                }
                if ( is_wp_error( $cache[ $ck ] ) ) { $e = $cache[ $ck ]; update_post_meta( $pid, self::META_SYNC_STATUS, 'error' ); $results[] = array( 'post_id' => $pid, 'status' => 'error', 'code' => $e->get_error_code(), 'message' => $e->get_error_message() ); continue; }
                $results[] = self::sync_tour( $pid, $force, $cache[ $ck ] );
            }
            return array( 'status' => 'completed', 'count' => count( $results ), 'results' => $results );
        }

        public static function apply_cost_items( array $items, $force = false ) {
            $results = array();
            foreach ( $items as $item ) {
                if ( ! is_array( $item ) ) {
                    $results[] = array( 'post_id' => 0, 'status' => 'invalid_item' );
                    continue;
                }
                $post_id = (int) ( $item['post_id'] ?? 0 );
                if ( $post_id <= 0 || self::POST_TYPE !== get_post_type( $post_id ) ) {
                    $results[] = array( 'post_id' => $post_id, 'status' => 'invalid_post' );
                    continue;
                }
                if ( 'disabled' === (string) get_post_meta( $post_id, self::META_SYNC_STATUS, true ) ) {
                    $results[] = array( 'post_id' => $post_id, 'status' => 'skipped_disabled' );
                    continue;
                }
                $price    = self::parse_price( $item['start_cost'] ?? null );
                $currency = self::normalize_currency( $item['currency'] ?? '' );
                $basis    = self::normalize_basis( $item['basis'] ?? '' );
                $payload  = array(
                    'start_cost' => null !== $price ? (string) $price : '',
                    'currency'   => $currency,
                    'basis'      => $basis,
                );
                $encoded  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload );
                $row_hash = trim( (string) ( $item['row_hash'] ?? '' ) );
                if ( '' === $row_hash || ! preg_match( '/^[a-f0-9]{64}$/i', $row_hash ) ) {
                    $row_hash = hash( 'sha256', (string) $encoded );
                }
                $prev_hash = (string) get_post_meta( $post_id, self::META_ROW_HASH, true );
                if ( ! $force && '' !== $prev_hash && hash_equals( $prev_hash, $row_hash ) ) {
                    update_post_meta( $post_id, self::META_SYNC_STATUS, 'unchanged' );
                    $results[] = array( 'post_id' => $post_id, 'status' => 'unchanged', 'row_hash' => $row_hash );
                    continue;
                }
                if ( null !== $price ) {
                    update_post_meta( $post_id, self::META_START_COST, $price );
                }
                $existing_cur = (string) get_post_meta( $post_id, self::META_CURRENCY, true );
                $existing_bas = (string) get_post_meta( $post_id, self::META_BASIS, true );
                $cur = '' !== $currency ? $currency : ( '' !== $existing_cur ? $existing_cur : self::DEFAULT_CURRENCY );
                $bas = '' !== $basis ? $basis : ( '' !== $existing_bas ? $existing_bas : self::DEFAULT_BASIS );
                update_post_meta( $post_id, self::META_CURRENCY, $cur );
                update_post_meta( $post_id, self::META_BASIS, $bas );
                if ( isset( $item['sheet_id'] ) && '' !== trim( (string) $item['sheet_id'] ) ) {
                    update_post_meta( $post_id, self::META_SHEET_ID, trim( (string) $item['sheet_id'] ) );
                }
                if ( isset( $item['tab_name'] ) && '' !== trim( (string) $item['tab_name'] ) ) {
                    update_post_meta( $post_id, self::META_TAB_NAME, trim( (string) $item['tab_name'] ) );
                }
                if ( isset( $item['row_start'] ) && (int) $item['row_start'] > 0 ) {
                    update_post_meta( $post_id, self::META_ROW_START, (int) $item['row_start'] );
                }
                $has_price = null !== $price && $price > 0;
                $status    = $has_price ? 'synced' : 'needs_review';
                $synced_at = gmdate( 'c' );
                update_post_meta( $post_id, self::META_ROW_HASH, $row_hash );
                update_post_meta( $post_id, self::META_LAST_SYNCED_AT, $synced_at );
                update_post_meta( $post_id, self::META_SYNC_STATUS, $status );
                do_action( 'mad4b/tour_pricing/updated', $post_id );
                $propagated = self::propagate_cost_to_translations( $post_id, $price, $cur, $bas, $row_hash, $status, $synced_at );
                $results[] = array(
                    'post_id'                 => $post_id,
                    'status'                  => $status,
                    'start_cost'              => $price,
                    'currency'                => $cur,
                    'basis'                   => $bas,
                    'row_hash'                => $row_hash,
                    'mode'                    => 'central_push_apply',
                    'propagated_translations' => $propagated,
                );
            }
            return array( 'status' => 'completed', 'mode' => 'central_push_apply', 'count' => count( $results ), 'results' => $results );
        }

        public static function export_site_payload( $sheet_id, $site_key, array $opts = array() ) {
            if ( ! self::provider_available() ) {
                return array( 'status' => 'provider_unavailable', 'items' => array() );
            }
            $sheet_id = trim( (string) $sheet_id );
            $site_key = strtolower( trim( (string) $site_key ) );
            if ( '' === $sheet_id || '' === $site_key ) {
                return array( 'status' => 'invalid_args', 'items' => array() );
            }
            $tab      = trim( (string) ( $opts['tab'] ?? 'Tours_Master_Costs' ) );
            $map_tab  = trim( (string) ( $opts['map_tab'] ?? 'Site_ID_Map' ) );
            $cols     = array(
                'price_col'    => strtoupper( trim( (string) ( $opts['price_col'] ?? self::DEFAULT_PRICE_COL ) ) ),
                'currency_col' => strtoupper( trim( (string) ( $opts['currency_col'] ?? '' ) ) ),
                'basis_col'    => strtoupper( trim( (string) ( $opts['basis_col'] ?? '' ) ) ),
            );
            $cost_res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, self::escape_tab_for_a1( $tab ) . '!A1:Z500' );
            if ( is_wp_error( $cost_res ) ) {
                return array( 'status' => 'error', 'code' => $cost_res->get_error_code(), 'message' => $cost_res->get_error_message(), 'items' => array() );
            }
            $map_res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, self::escape_tab_for_a1( $map_tab ) . '!A1:I500' );
            if ( is_wp_error( $map_res ) ) {
                return array( 'status' => 'error', 'code' => $map_res->get_error_code(), 'message' => $map_res->get_error_message(), 'items' => array() );
            }
            $cost_rows = is_array( $cost_res['values'] ?? null ) ? $cost_res['values'] : array();
            $map_rows  = is_array( $map_res['values'] ?? null ) ? $map_res['values'] : array();
            $items     = array();
            for ( $i = 1; $i < count( $map_rows ); $i++ ) {
                $mr      = $map_rows[ $i ];
                $row_sk  = strtolower( trim( (string) ( $mr[1] ?? '' ) ) );
                $post_id = (int) ( $mr[2] ?? 0 );
                $row_num = (int) ( $mr[7] ?? 0 );
                $active  = strtoupper( trim( (string) ( $mr[8] ?? 'YES' ) ) );
                if ( $row_sk !== $site_key || 'YES' !== $active || $post_id <= 0 || $row_num < 2 ) {
                    continue;
                }
                $crow   = is_array( $cost_rows[ $row_num - 1 ] ?? null ) ? $cost_rows[ $row_num - 1 ] : array();
                $parsed = self::parse_tour_row( $crow, $cols );
                $items[] = array(
                    'post_id'    => $post_id,
                    'start_cost' => $parsed['start_cost'],
                    'currency'   => $parsed['currency'],
                    'basis'      => $parsed['basis'],
                    'row_hash'   => $parsed['row_hash'],
                    'sheet_id'   => $sheet_id,
                    'tab_name'   => $tab,
                    'row_start'  => $row_num,
                );
            }
            return array( 'status' => 'ok', 'site_key' => $site_key, 'count' => count( $items ), 'items' => $items );
        }

        public static function register_cron_schedules( $schedules ) {
            if ( ! is_array( $schedules ) ) { $schedules = array(); }
            if ( ! isset( $schedules['mad4b_15m'] ) ) { $schedules['mad4b_15m'] = array( 'interval' => 900, 'display' => 'Every 15 Minutes (MAD4B)' ); }
            if ( ! isset( $schedules['mad4b_30m'] ) ) { $schedules['mad4b_30m'] = array( 'interval' => 1800, 'display' => 'Every 30 Minutes (MAD4B)' ); }
            return $schedules;
        }
        public static function get_cron_intervals() {
            return array( 'mad4b_15m' => 'Every 15 minutes', 'mad4b_30m' => 'Every 30 minutes', 'hourly' => 'Hourly', 'twicedaily' => 'Twice daily', 'daily' => 'Daily' );
        }
        public static function get_cron_interval() {
            $val = (string) get_option( self::CRON_INTERVAL_OPTION, 'hourly' );
            $allowed = self::get_cron_intervals();
            return isset( $allowed[ $val ] ) ? $val : 'hourly';
        }
        public static function sync_cron_schedule( $enabled, $interval = '' ) {
            $enabled = (bool) $enabled;
            $allowed = self::get_cron_intervals();
            $interval = ( '' !== $interval && isset( $allowed[ $interval ] ) ) ? $interval : self::get_cron_interval();
            update_option( self::CRON_ENABLED_OPTION, $enabled ? 1 : 0, false );
            update_option( self::CRON_INTERVAL_OPTION, $interval, false );
            $existing = wp_next_scheduled( self::CRON_HOOK );
            while ( $existing ) { wp_unschedule_event( $existing, self::CRON_HOOK ); $existing = wp_next_scheduled( self::CRON_HOOK ); }
            if ( $enabled ) { wp_schedule_event( time() + 60, $interval, self::CRON_HOOK ); }
        }
        public static function get_webhook_token( $regenerate = false ) {
            $tok = (string) get_option( self::WEBHOOK_TOKEN_OPTION, '' );
            if ( $regenerate || ! preg_match( '/^[a-f0-9]{32,64}$/', $tok ) ) {
                $tok = bin2hex( random_bytes( 20 ) );
                update_option( self::WEBHOOK_TOKEN_OPTION, $tok, false );
            }
            return $tok;
        }
        private static function acquire_lock() {
            if ( get_transient( self::LOCK_KEY ) ) { return false; }
            set_transient( self::LOCK_KEY, gmdate( 'c' ), 120 );
            return true;
        }
        private static function release_lock() { delete_transient( self::LOCK_KEY ); }
        public static function run_scheduled_sync() {
            if ( ! get_option( self::CRON_ENABLED_OPTION, false ) || ! self::acquire_lock() ) { return; }
            try { self::record_last_report( 'auto_cron', self::sync_all_configured( false ), 'wp-cron' ); }
            finally { self::release_lock(); }
        }
        public static function handle_webhook( $req ) {
            if ( ! get_option( self::WEBHOOK_ENABLED_OPTION, false ) ) { return new WP_Error( 'mad4b_webhook_disabled', 'Sheet change webhook listener is disabled.', array( 'status' => 403 ) ); }
            $expected = (string) get_option( self::WEBHOOK_TOKEN_OPTION, '' );
            $provided = (string) $req->get_header( 'x-mad4b-webhook-token' );
            if ( '' === $provided ) { $provided = (string) $req->get_param( 'token' ); }
            if ( '' === $expected || '' === $provided || ! hash_equals( $expected, $provided ) ) { return new WP_Error( 'mad4b_webhook_unauthorized', 'Invalid webhook token.', array( 'status' => 403 ) ); }
            if ( ! self::acquire_lock() ) { return array( 'status' => 'locked', 'message' => 'Another sync run is currently in progress.' ); }
            try {
                $items = $req->get_param( 'items' ); $post_id = (int) $req->get_param( 'post_id' ); $force = (bool) $req->get_param( 'force' );
                if ( is_array( $items ) && ! empty( $items ) ) { $out = self::apply_cost_items( $items, $force ); }
                elseif ( $post_id > 0 ) { $single = self::sync_tour( $post_id, $force ); $out = array( 'status' => (string) ( $single['status'] ?? 'completed' ), 'count' => 1, 'results' => array( $single ) ); }
                else { $out = self::sync_all_configured( $force ); }
                self::record_last_report( 'auto_webhook', $out, 'sheet-webhook' );
                return $out;
            } finally { self::release_lock(); }
        }
        public static function handle_admin_automation() {
            if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Insufficient permissions.' ); }
            check_admin_referer( self::AUTO_NONCE_ACTION );
            self::sync_cron_schedule( ! empty( $_POST['cron_enabled'] ), sanitize_text_field( wp_unslash( $_POST['cron_interval'] ?? 'hourly' ) ) );
            update_option( self::WEBHOOK_ENABLED_OPTION, ! empty( $_POST['webhook_enabled'] ) ? 1 : 0, false );
            $regen = ! empty( $_POST['regenerate_token'] );
            self::get_webhook_token( $regen );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-tour-cost-sync', 'auto_saved' => $regen ? 'token' : '1' ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function render_admin_bar_styles() {
            if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) { return; }
            echo '<style>#wp-admin-bar-mad4b-pricing-ops>.ab-item .mad4b-po-badge{display:inline-block;margin-left:6px;padding:0 6px;border-radius:10px;font-size:11px;line-height:18px;font-weight:600;color:#fff;background:#d63638;}#wp-admin-bar-mad4b-pricing-ops>.ab-item .mad4b-po-badge.ok{background:#00a32a;}</style>';
        }
        public static function register_admin_bar_node( $bar ) {
            if ( ! is_object( $bar ) || ! current_user_can( 'manage_options' ) ) { return; }
            $t_rep = get_option( self::REPORT_OPTION, array() );
            $p_rep = get_option( 'mad4b_property_cost_sync_last_report_v1', array() );
            $t_err = (int) ( $t_rep['counts']['error'] ?? 0 ); $p_err = (int) ( $p_rep['counts']['error'] ?? 0 );
            $t_upd = (int) ( $t_rep['counts']['updated'] ?? 0 ); $p_upd = (int) ( $p_rep['counts']['updated'] ?? 0 );
            $t_rev = 0; $p_rev = 0;
            foreach ( (array) ( $t_rep['rows'] ?? array() ) as $r ) { if ( in_array( (string) ( $r['status'] ?? '' ), array( 'needs_review', 'empty_prices' ), true ) ) { $t_rev++; } }
            foreach ( (array) ( $p_rep['rows'] ?? array() ) as $r ) { if ( in_array( (string) ( $r['status'] ?? '' ), array( 'needs_review', 'empty_prices' ), true ) ) { $p_rev++; } }
            $policy_warn = 0;
            if ( class_exists( 'MAD4B_Property_Cost_Sheet_Sync_V1', false ) && method_exists( 'MAD4B_Property_Cost_Sheet_Sync_V1', 'audit_profit_policy_interaction' ) ) {
                $audit = MAD4B_Property_Cost_Sheet_Sync_V1::audit_profit_policy_interaction();
                if ( empty( $audit['single_margin_owner_safe'] ) ) { $policy_warn = 1; }
            }
            $reg_stale = 0;
            if ( class_exists( 'MAD4B_Tour_Cost_Composition_V1', false ) ) {
                $ra = MAD4B_Tour_Cost_Composition_V1::audit_cost_source_registry();
                $reg_stale = (int) ( $ra['stale_count'] ?? 0 ) + (int) ( $ra['error_count'] ?? 0 );
            }
            $wpml_gap = 0;
            if ( class_exists( 'MAD4B_Dynamic_Dimensions_V1', false ) && method_exists( 'MAD4B_Dynamic_Dimensions_V1', 'audit_wpml_dimension_parity' ) ) {
                $wpml_audit = MAD4B_Dynamic_Dimensions_V1::audit_wpml_dimension_parity();
                $wpml_gap = (int) ( $wpml_audit['issue_count'] ?? 0 );
            }
            $total = $t_err + $p_err + $t_rev + $p_rev + $policy_warn + $reg_stale + $wpml_gap;
            $tour_url = admin_url( 'edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-sync' );
            $prop_url = admin_url( 'edit.php?post_type=properties&page=mad4b-property-cost-sync' );
            $comp_url = admin_url( 'edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-composition' );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops', 'title' => 'Pricing Ops <span class="' . ( $total > 0 ? 'mad4b-po-badge' : 'mad4b-po-badge ok' ) . '">' . esc_html( $total > 0 ? (string) $total : 'OK' ) . '</span>', 'href' => $tour_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-tours', 'parent' => 'mad4b-pricing-ops', 'title' => 'Tour Cost Sync · ' . ( ! empty( $t_rep['at'] ) ? ( $t_upd . ' upd / ' . ( $t_err + $t_rev ) . ' alert' ) : 'not run' ), 'href' => $tour_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-properties', 'parent' => 'mad4b-pricing-ops', 'title' => 'Property Cost Sync · ' . ( ! empty( $p_rep['at'] ) ? ( $p_upd . ' upd / ' . ( $p_err + $p_rev ) . ' alert' ) : 'not run' ), 'href' => $prop_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-composition', 'parent' => 'mad4b-pricing-ops', 'title' => 'Cost Composition & Registry · ' . ( $reg_stale > 0 ? $reg_stale . ' stale' : 'OK' ), 'href' => $comp_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-policy', 'parent' => 'mad4b-pricing-ops', 'title' => 'Policy Guard: ' . ( $policy_warn ? 'WARNING' : 'SAFE' ), 'href' => $prop_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-wpml-parity', 'parent' => 'mad4b-pricing-ops', 'title' => 'WPML Pricing Parity: ' . ( $wpml_gap > 0 ? $wpml_gap . ' gap(s)' : 'OK' ), 'href' => admin_url( 'admin.php?page=mad4b-dynamic-dimensions' ) ) );
            if ( class_exists( 'MAD4B_Tour_Cost_Composition_V1', false ) ) {
                $gov_bar = MAD4B_Tour_Cost_Composition_V1::resolve_mode_governance( 0 );
                $chain_lbl = ! empty( $gov_bar['effective_chain'] ) ? implode( ' → ', $gov_bar['effective_chain'] ) : 'none';
                $bar->add_node( array( 'id' => 'mad4b-pricing-ops-source-gov', 'parent' => 'mad4b-pricing-ops', 'title' => 'Sources: ' . $chain_lbl, 'href' => $comp_url ) );
            }
            $ps_snap = get_option( 'mad4b_pricing_source_audit_snapshot_v1', array() );
            $ps_m = is_array( $ps_snap ) && ! empty( $ps_snap['matrix'] ) ? $ps_snap['matrix'] : array();
            $pm = isset( $ps_m['properties'] ) && is_array( $ps_m['properties'] ) ? $ps_m['properties'] : array();
            $tm = isset( $ps_m['transportations'] ) && is_array( $ps_m['transportations'] ) ? $ps_m['transportations'] : array();
            $prop_lbl = ! empty( $pm )
                ? sprintf(
                    'Property Sources: property-rates → cost+markup → direct (%d/%d/%d · %d miss · %d rev)',
                    (int) ( $pm['approved_selling_rate'] ?? 0 ),
                    (int) ( $pm['cost_plus_markup'] ?? 0 ),
                    (int) ( $pm['direct_selling_price'] ?? 0 ),
                    (int) ( $pm['missing_price_on_request'] ?? 0 ),
                    (int) ( $pm['with_review_only_cost_rates'] ?? 0 )
                )
                : 'Property Sources: property-rates → cost+markup → direct (not audited)';
            $trans_lbl = ! empty( $tm )
                ? sprintf(
                    'Transport Sources: transport-rates → cost+markup → direct (%d/%d/%d · %d miss)',
                    (int) ( $tm['approved_selling_rate'] ?? 0 ),
                    (int) ( $tm['cost_plus_markup'] ?? 0 ),
                    (int) ( $tm['direct_selling_price'] ?? 0 ),
                    (int) ( $tm['missing_price_on_request'] ?? 0 )
                )
                : 'Transport Sources: transport-rates → cost+markup → direct (not audited)';
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-prop-sources', 'parent' => 'mad4b-pricing-ops', 'title' => esc_html( $prop_lbl ), 'href' => $prop_url ) );
            $bar->add_node( array( 'id' => 'mad4b-pricing-ops-trans-sources', 'parent' => 'mad4b-pricing-ops', 'title' => esc_html( $trans_lbl ), 'href' => admin_url( 'edit.php?post_type=transportations' ) ) );
        }
        private static function render_automation_panel() {
            $cron_on = (bool) get_option( self::CRON_ENABLED_OPTION, false );
            $interval = self::get_cron_interval();
            $next = wp_next_scheduled( self::CRON_HOOK );
            $wh_on = (bool) get_option( self::WEBHOOK_ENABLED_OPTION, false );
            $wh_token = self::get_webhook_token( false );
            $wh_url = rest_url( 'mad4b-pricing/v1/tour-cost-sync/webhook' );
            $gas = "function onSheetCostEdit(e) {
  var url = " . wp_json_encode( $wh_url ) . ";
  var token = " . wp_json_encode( $wh_token ) . ";
  UrlFetchApp.fetch(url, {
    method: 'post',
    contentType: 'application/json',
    headers: { 'X-Mad4b-Webhook-Token': token },
    payload: JSON.stringify({ source: 'google_sheets', sheet: e && e.range ? e.range.getSheet().getName() : '' }),
    muteHttpExceptions: true
  });
}";
            echo '<div id="sec-auto" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>3. Automation Modes (Timer &amp; Sheet Change Listener)</h2>';
            if ( isset( $_GET['auto_saved'] ) ) { echo '<div class="notice notice-success"><p>' . ( 'token' === $_GET['auto_saved'] ? 'Automation settings saved and webhook token regenerated.' : 'Automation settings saved.' ) . '</p></div>'; }
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_tour_cost_sync_automation" />';
            wp_nonce_field( self::AUTO_NONCE_ACTION );
            echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">Scheduled Auto-Sync (Timer)</th><td><label><input type="checkbox" name="cron_enabled" value="1" ' . checked( $cron_on, true, false ) . ' /> Enable scheduled WP-Cron sync</label> &nbsp; <select name="cron_interval">';
            foreach ( self::get_cron_intervals() as $k => $label ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $interval, $k, false ) . '>' . esc_html( $label ) . '</option>'; }
            echo '</select><p class="description">Next run: <strong>' . ( $next ? esc_html( gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' ) : 'Not scheduled' ) . '</strong></p></td></tr>';
            echo '<tr><th scope="row">Sheet Change Listener (Webhook)</th><td><label><input type="checkbox" name="webhook_enabled" value="1" ' . checked( $wh_on, true, false ) . ' /> Enable real-time webhook listener</label><p style="margin-top:8px;"><strong>Endpoint:</strong> <code>' . esc_html( $wh_url ) . '</code></p><p><strong>Header <code>X-Mad4b-Webhook-Token</code>:</strong> <code>' . esc_html( $wh_token ) . '</code> &nbsp; <button type="submit" name="regenerate_token" value="1" class="button button-secondary">Regenerate Token</button></p><details style="margin-top:8px;"><summary style="cursor:pointer;">Show ready-to-copy Google Apps Script snippet</summary><textarea readonly rows="10" style="width:100%;max-width:760px;font-family:monospace;margin-top:6px;">' . esc_textarea( $gas ) . '</textarea></details></td></tr></tbody></table>';
            submit_button( 'Save Automation Settings', 'primary', 'submit', false );
            echo '</form></div>';
        }
        public static function register_meta_box() { add_meta_box( 'mad4b-tour-cost-sheet-sync', 'MAD4B · Tour Cost Sheet Sync', array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'normal', 'default' ); }
        public static function render_meta_box( $post ) {
            wp_nonce_field( self::METABOX_NONCE, '_mad4b_tour_cost_nonce' );
            $sid = (string) get_post_meta( $post->ID, self::META_SHEET_ID, true );
            $gid = (string) get_post_meta( $post->ID, self::META_GID, true );
            $tab = (string) get_post_meta( $post->ID, self::META_TAB_NAME, true );
            $row = (string) get_post_meta( $post->ID, self::META_ROW_START, true );
            $pcol = (string) get_post_meta( $post->ID, self::META_PRICE_COL, true );
            $ccol = (string) get_post_meta( $post->ID, self::META_CURRENCY_COL, true );
            $bcol = (string) get_post_meta( $post->ID, self::META_BASIS_COL, true );
            $st  = (string) get_post_meta( $post->ID, self::META_SYNC_STATUS, true );
            $ts  = (string) get_post_meta( $post->ID, self::META_LAST_SYNCED_AT, true );
            $g_all = get_option( 'mad4b_sheet_sync_config_v1', array() );
            $gc = ( is_array( $g_all ) && isset( $g_all[ self::POST_TYPE ] ) && is_array( $g_all[ self::POST_TYPE ] ) ) ? $g_all[ self::POST_TYPE ] : array();
            $g_sid = (string) ( $gc['sheet_id'] ?? '' );
            $g_gid = (string) ( $gc['gid'] ?? '' );
            $g_tab = (string) ( $gc['tab_name'] ?? '' );
            $g_pc  = (string) ( $gc['price_col'] ?? self::DEFAULT_PRICE_COL );
            $g_cc  = (string) ( $gc['currency_col'] ?? '' );
            $g_bc  = (string) ( $gc['basis_col'] ?? '' );
            $is_ovr = ( '' !== $g_sid && '' !== $sid && $sid !== $g_sid ) || ( '' !== $g_tab && '' !== $tab && $tab !== $g_tab ) || ( '' !== $g_gid && '' !== $gid && $gid !== $g_gid );
            $badge = $is_ovr ? '<span style="padding:2px 8px;border-radius:10px;background:#fef3c7;color:#92400e;font-weight:600;">Custom Override</span>' : '<span style="padding:2px 8px;border-radius:10px;background:#dbeafe;color:#1e3a8a;font-weight:600;">Matches Global Default</span>';
            echo '<p style="margin:0 0 8px;">Binding Layer: ' . $badge;
            if ( '' !== $sid ) { echo ' &nbsp;|&nbsp; <a href="' . esc_url( 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sid ) . '/edit' . ( '' !== $gid ? '#gid=' . rawurlencode( $gid ) : '' ) ) . '" target="_blank" rel="noopener">Open Linked Sheet</a>'; }
            echo ' &nbsp;|&nbsp; <a href="' . esc_url( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=mad4b-pricing-control' ) ) . '">Global Sheet Config</a></p>';
            echo '<table class="form-table"><tbody>';
            echo '<tr><th><label for="tour_cost_source_sheet_id">Sheet ID</label></th><td><input type="text" class="regular-text" id="tour_cost_source_sheet_id" name="' . self::META_SHEET_ID . '" value="' . esc_attr( $sid ) . '" placeholder="' . esc_attr( $g_sid ) . '" /></td></tr>';
            echo '<tr><th><label for="tour_cost_source_gid">Grid ID (gid)</label></th><td><input type="text" class="small-text" id="tour_cost_source_gid" name="' . self::META_GID . '" value="' . esc_attr( $gid ) . '" placeholder="' . esc_attr( $g_gid ) . '" /> Tab: <input type="text" class="regular-text" id="tour_cost_source_tab_name" name="' . self::META_TAB_NAME . '" value="' . esc_attr( $tab ) . '" placeholder="' . esc_attr( '' !== $g_tab ? $g_tab : 'Optional tab title' ) . '" /></td></tr>';
            echo '<tr><th><label for="tour_cost_source_row_start">Row Number</label></th><td><input type="number" min="1" class="small-text" id="tour_cost_source_row_start" name="' . self::META_ROW_START . '" value="' . esc_attr( $row ) . '" /> Price Col: <input type="text" maxlength="3" class="small-text" id="tour_cost_source_price_col" name="' . self::META_PRICE_COL . '" value="' . esc_attr( '' !== $pcol ? $pcol : $g_pc ) . '" /> Currency Col: <input type="text" maxlength="3" class="small-text" id="tour_cost_source_currency_col" name="' . self::META_CURRENCY_COL . '" value="' . esc_attr( $ccol ) . '" placeholder="' . esc_attr( $g_cc ) . '" /> Basis Col: <input type="text" maxlength="3" class="small-text" id="tour_cost_source_basis_col" name="' . self::META_BASIS_COL . '" value="' . esc_attr( $bcol ) . '" placeholder="' . esc_attr( $g_bc ) . '" /></td></tr>';
            echo '<tr><th>Sync Status</th><td><strong>' . esc_html( '' !== $st ? $st : 'unconfigured' ) . '</strong>' . ( '' !== $ts ? ' — Last synced: ' . esc_html( $ts ) : '' ) . ' &nbsp;<label><input type="checkbox" name="' . self::META_SYNC_STATUS . '_disabled" value="1" ' . checked( $st, 'disabled', false ) . ' /> Disable sync</label>';
            if ( '' !== $g_sid ) {
                echo ' &nbsp; <button type="button" class="button button-small" onclick="document.getElementById(\'tour_cost_source_sheet_id\').value=' . esc_js( wp_json_encode( $g_sid ) ) . ';document.getElementById(\'tour_cost_source_gid\').value=' . esc_js( wp_json_encode( $g_gid ) ) . ';document.getElementById(\'tour_cost_source_tab_name\').value=' . esc_js( wp_json_encode( $g_tab ) ) . ';document.getElementById(\'tour_cost_source_price_col\').value=' . esc_js( wp_json_encode( $g_pc ) ) . ';document.getElementById(\'tour_cost_source_currency_col\').value=' . esc_js( wp_json_encode( $g_cc ) ) . ';document.getElementById(\'tour_cost_source_basis_col\').value=' . esc_js( wp_json_encode( $g_bc ) ) . ';">Apply Global Defaults</button>';
            }
            echo '</td></tr>';
            echo '</tbody></table>';
            echo '<p class="description">&#9432; Leave Row Number set to this tour&rsquo;s exact row in the sheet. Saving the tour applies any per-tour override; click <strong>Apply Global Defaults</strong> above to revert Sheet ID, Tab, GID, and columns to the global config.</p>';
        }
        public static function save_meta_box( $post_id ) {
            if ( ! isset( $_POST['_mad4b_tour_cost_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mad4b_tour_cost_nonce'] ) ), self::METABOX_NONCE ) ) return;
            if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
            if ( ! current_user_can( 'edit_post', $post_id ) ) return;
            foreach ( array( self::META_SHEET_ID, self::META_GID, self::META_TAB_NAME ) as $k ) {
                if ( isset( $_POST[ $k ] ) ) update_post_meta( $post_id, $k, sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) );
            }
            if ( isset( $_POST[ self::META_ROW_START ] ) ) {
                $r = (int) $_POST[ self::META_ROW_START ];
                update_post_meta( $post_id, self::META_ROW_START, $r > 0 ? $r : '' );
            }
            foreach ( array( self::META_PRICE_COL, self::META_CURRENCY_COL, self::META_BASIS_COL ) as $ck ) {
                if ( isset( $_POST[ $ck ] ) ) update_post_meta( $post_id, $ck, strtoupper( preg_replace( '/[^A-Za-z]/', '', sanitize_text_field( wp_unslash( $_POST[ $ck ] ) ) ) ) );
            }
            $cur_st = (string) get_post_meta( $post_id, self::META_SYNC_STATUS, true );
            if ( ! empty( $_POST[ self::META_SYNC_STATUS . '_disabled' ] ) ) update_post_meta( $post_id, self::META_SYNC_STATUS, 'disabled' );
            elseif ( 'disabled' === $cur_st ) update_post_meta( $post_id, self::META_SYNC_STATUS, '' );
        }
        public static function register_admin_menu() { add_submenu_page( 'edit.php?post_type=' . self::POST_TYPE, 'Tour Cost Sheet Sync', 'Cost Sheet Sync', 'manage_options', 'mad4b-tour-cost-sync', array( __CLASS__, 'render_admin_page' ) ); }
        private static function record_last_report( $mode, $out, $actor_override = '' ) {
            $results = isset( $out['results'] ) && is_array( $out['results'] ) ? $out['results'] : array();
            $rows = array();
            $counts = array( 'total' => count( $results ), 'updated' => 0, 'skipped' => 0, 'error' => 0 );
            foreach ( array_slice( $results, 0, 200 ) as $r ) {
                if ( ! is_array( $r ) ) { continue; }
                $pid = (int) ( $r['post_id'] ?? 0 );
                $st  = (string) ( $r['status'] ?? 'unknown' );
                if ( in_array( $st, array( 'updated', 'synced', 'ok', 'applied' ), true ) ) { $counts['updated']++; }
                elseif ( in_array( $st, array( 'error', 'failed' ), true ) ) { $counts['error']++; }
                else { $counts['skipped']++; }
                $detail = (string) ( $r['message'] ?? $r['reason'] ?? $r['code'] ?? '' );
                if ( isset( $r['price'] ) || isset( $r['old_price'] ) ) {
                    $detail = trim( ( isset( $r['old_price'] ) ? (string) $r['old_price'] . ' -> ' : '' ) . (string) ( $r['price'] ?? '' ) . ( '' !== $detail ? ' | ' . $detail : '' ) );
                }
                $rows[] = array(
                    'post_id' => $pid,
                    'title'   => $pid > 0 ? (string) get_the_title( $pid ) : '',
                    'status'  => $st,
                    'detail'  => $detail,
                );
            }
            $user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
            $actor = '' !== $actor_override ? $actor_override : ( ( $user && ! empty( $user->user_login ) ) ? $user->user_login : ( defined( 'WP_CLI' ) && WP_CLI ? 'wp-cli' : 'system' ) );
            update_option( 'mad4b_tour_cost_sync_last_report_v1', array(
                'at'     => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
                'actor'  => $actor,
                'mode'   => (string) $mode,
                'counts' => $counts,
                'status' => (string) ( $out['status'] ?? 'completed' ),
                'rows'   => $rows,
            ), false );
        }
        public static function render_admin_page() {
            if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions.' );
            $report = get_option( 'mad4b_tour_cost_sync_last_report_v1', array() );
            global $wpdb;
            $t_sheets = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS val, COUNT(*) AS c FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>'' GROUP BY pm.meta_value ORDER BY c DESC LIMIT 5", self::POST_TYPE, self::META_SHEET_ID ), ARRAY_A );
            $t_tabs   = $wpdb->get_results( $wpdb->prepare( "SELECT t.meta_value AS tab, g.meta_value AS gid, COUNT(*) AS c FROM {$wpdb->postmeta} t JOIN {$wpdb->posts} p ON p.ID=t.post_id LEFT JOIN {$wpdb->postmeta} g ON g.post_id=t.post_id AND g.meta_key=%s WHERE p.post_type=%s AND p.post_status='publish' AND t.meta_key=%s AND t.meta_value<>'' GROUP BY t.meta_value, g.meta_value ORDER BY c DESC LIMIT 10", self::META_GID, self::POST_TYPE, self::META_TAB_NAME ), ARRAY_A );
            echo '<div class="wrap"><h1>Tour Cost Sheet Sync</h1><p>Provider status: <strong>' . ( self::provider_available() ? 'Available' : 'Unavailable' ) . '</strong> &nbsp;|&nbsp; <a href="' . esc_url( admin_url( 'edit.php?post_type=tours-and-activities&page=mad4b-pricing-control' ) ) . '">Back to Pricing Control</a></p>';
            if ( isset( $_GET['synced'] ) ) {
                $err_n = (int) ( $report['counts']['error'] ?? 0 );
                $cls = $err_n > 0 ? 'notice-warning' : 'notice-success';
                echo '<div class="notice ' . esc_attr( $cls ) . '"><p>Sync completed (' . (int) $_GET['synced'] . ' tours processed' . ( $err_n > 0 ? ', ' . $err_n . ' errors' : '' ) . ').</p></div>';
            }
            echo '<h2 class="nav-tab-wrapper" style="margin:14px 0 18px;"><a href="#sec-bindings" class="nav-tab nav-tab-active">1. Sheet Bindings</a><a href="#sec-manual" class="nav-tab">2. Manual Sync</a><a href="#sec-auto" class="nav-tab">3. Automation</a><a href="#sec-report" class="nav-tab">4. Last Sync Report</a></h2>';
            echo '<div id="sec-bindings" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>1. Active Sheet ID, Tab / GID &amp; Column Mapping</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Sheet ID</th><th>Tab / GID (Rows)</th><th>Column → WP Field</th></tr></thead><tbody><tr><td>';
            if ( ! empty( $t_sheets ) ) { foreach ( $t_sheets as $s ) { $sid = (string) $s['val']; echo '<a href="' . esc_url( 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sid ) . '/edit' ) . '" target="_blank" rel="noopener"><code>' . esc_html( $sid ) . '</code></a> (' . (int) $s['c'] . ')<br>'; } } else { echo '<em>None configured</em>'; }
            echo '</td><td>';
            if ( ! empty( $t_tabs ) ) { foreach ( $t_tabs as $tb ) { echo esc_html( (string) $tb['tab'] ) . ' <small>(gid ' . esc_html( (string) ( $tb['gid'] ?? '—' ) ) . ' · ' . (int) $tb['c'] . ')</small><br>'; } } else { echo '<em>—</em>'; }
            echo '</td><td><code>Col C → tour_start_cost</code> · <code>Col D → tour_cost_currency</code> · <code>Col E → tour_cost_basis</code></td></tr></tbody></table></div>';
            echo '<div id="sec-manual" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>2. Manual Sync</h2>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_tour_cost_sync_now" />';
            wp_nonce_field( self::NONCE_ACTION );
            echo '<p><label><input type="checkbox" name="force" value="1" /> Force update (even if unchanged)</label></p>';
            submit_button( 'Sync Configured Tours Now', 'primary', 'submit', false ); echo '</form></div>';
            self::render_automation_panel();
            echo '<div id="sec-report" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>4. Last Sync Confirmation Report</h2>';
            if ( empty( $report ) || ! is_array( $report ) ) {
                echo '<p>No sync run recorded yet.</p></div></div>';
                return;
            }
            $c = isset( $report['counts'] ) && is_array( $report['counts'] ) ? $report['counts'] : array();
            echo '<p><strong>Last run:</strong> ' . esc_html( (string) ( $report['at'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>By:</strong> ' . esc_html( (string) ( $report['actor'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>Mode:</strong> ' . esc_html( (string) ( $report['mode'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>Updated:</strong> ' . (int) ( $c['updated'] ?? 0 ) . ' &nbsp;|&nbsp; <strong>Skipped:</strong> ' . (int) ( $c['skipped'] ?? 0 ) . ' &nbsp;|&nbsp; <strong>Errors:</strong> ' . (int) ( $c['error'] ?? 0 ) . '</p>';
            $rows = isset( $report['rows'] ) && is_array( $report['rows'] ) ? $report['rows'] : array();
            if ( empty( $rows ) ) {
                echo '<p>No configured tour rows returned in the last run (status: ' . esc_html( (string) ( $report['status'] ?? 'unknown' ) ) . ').</p></div></div>';
                return;
            }
            echo '<table class="widefat striped" style="margin-top:12px;"><thead><tr><th>Post ID</th><th>Tour</th><th>Status</th><th>Details / Price / Reason</th></tr></thead><tbody>';
            foreach ( $rows as $r ) {
                $pid = (int) ( $r['post_id'] ?? 0 );
                $title = (string) ( $r['title'] ?? '' );
                $link = $pid > 0 ? '<a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html( $title ?: '#' . $pid ) . '</a>' : esc_html( $title );
                echo '<tr><td>' . ( $pid > 0 ? $pid : '-' ) . '</td><td>' . $link . '</td><td><code>' . esc_html( (string) ( $r['status'] ?? '' ) ) . '</code></td><td>' . esc_html( (string) ( $r['detail'] ?? '' ) ) . '</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }
        public static function handle_admin_sync() {
            if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions.' );
            check_admin_referer( self::NONCE_ACTION );
            $force = ! empty( $_POST['force'] );
            $out = self::sync_all_configured( $force );
            self::record_last_report( $force ? 'admin_sync_force' : 'admin_sync', $out );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-tour-cost-sync', 'synced' => (int) ( $out['count'] ?? count( $out['results'] ?? array() ) ) ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function wp_cli_command( $args, $assoc_args ) {
            $sub = (string) ( $args[0] ?? 'sync' );
            if ( 'sync' === $sub ) {
                $force = isset( $assoc_args['force'] );
                $out = isset( $assoc_args['post-id'] ) ? self::sync_tour( (int) $assoc_args['post-id'], $force ) : self::sync_all_configured( $force );
                WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
                return;
            }
            if ( 'apply' === $sub ) {
                $force = isset( $assoc_args['force'] );
                $raw = '';
                if ( isset( $assoc_args['file'] ) && is_readable( (string) $assoc_args['file'] ) ) {
                    $raw = (string) file_get_contents( (string) $assoc_args['file'] );
                } elseif ( isset( $assoc_args['json'] ) ) {
                    $raw = (string) $assoc_args['json'];
                } else {
                    WP_CLI::error( 'Usage: wp mad4b-tour-cost apply (--file=<path> | --json=<json>) [--force]' );
                }
                $decoded = json_decode( $raw, true );
                $items = isset( $decoded['items'] ) && is_array( $decoded['items'] ) ? $decoded['items'] : ( is_array( $decoded ) ? $decoded : null );
                if ( ! is_array( $items ) ) {
                    WP_CLI::error( 'Invalid JSON payload for apply.' );
                }
                $out = self::apply_cost_items( $items, $force );
                WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
                return;
            }
            if ( 'export-site-payload' === $sub ) {
                $sheet_id = (string) ( $assoc_args['sheet-id'] ?? '' );
                $site_key = (string) ( $assoc_args['site-key'] ?? '' );
                if ( '' === $sheet_id || '' === $site_key ) {
                    WP_CLI::error( 'Usage: wp mad4b-tour-cost export-site-payload --sheet-id=<id> --site-key=<key> [--tab=<name>] [--map-tab=<name>] [--price-col=<col>] [--currency-col=<col>] [--basis-col=<col>]' );
                }
                $out = self::export_site_payload( $sheet_id, $site_key, array(
                    'tab'          => (string) ( $assoc_args['tab'] ?? 'Tours_Master_Costs' ),
                    'map_tab'      => (string) ( $assoc_args['map-tab'] ?? 'Site_ID_Map' ),
                    'price_col'    => (string) ( $assoc_args['price-col'] ?? self::DEFAULT_PRICE_COL ),
                    'currency_col' => (string) ( $assoc_args['currency-col'] ?? '' ),
                    'basis_col'    => (string) ( $assoc_args['basis-col'] ?? '' ),
                ) );
                WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
                return;
            }
            WP_CLI::error( 'Usage: wp mad4b-tour-cost <sync|apply|export-site-payload> [...]' );
        }
    }
    MAD4B_Tour_Cost_Sheet_Sync_V1::boot();
}
