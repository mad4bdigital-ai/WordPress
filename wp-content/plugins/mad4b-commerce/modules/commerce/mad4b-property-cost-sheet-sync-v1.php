<?php
/**
 * Pull & Central-Push Google Sheets cost sync for CPT `properties` (`Property Cost` tab).
 *
 * Site-neutral: reads spreadsheet ID, gid, tab name, and 1-based start row from
 * each property's own meta (or accepts Central push-apply payloads) and delegates
 * OAuth/API reads to MAD4B_SCP_Google_Drive_Context when available.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Property_Cost_Sheet_Sync_V1', false ) ) {
    final class MAD4B_Property_Cost_Sheet_Sync_V1 {
        const POST_TYPE                  = 'properties';
        const META_SHEET_ID              = 'property_cost_source_sheet_id';
        const META_GID                   = 'property_cost_source_gid';
        const META_TAB_NAME              = 'property_cost_source_tab_name';
        const META_ROW_START             = 'property_cost_source_row_start';
        const META_ROW_HASH              = 'property_cost_source_row_hash';
        const META_LAST_SYNCED_AT        = 'property_cost_last_synced_at';
        const META_SYNC_STATUS           = 'property_cost_sync_status';
        const META_APPROVAL_STATUS       = 'property_cost_approval_status';
        const META_CENTRAL_PROPERTY_ID   = 'central_property_id';
        const META_START_COST            = 'property_start_cost';
        const META_CURRENCY              = 'property_cost_currency';
        const META_BASIS                 = 'property_cost_basis';
        const META_SINGLE_COST           = 'property_single_cost';
        const META_DOUBLE_COST           = 'property_double_cost';
        const META_TRIPLE_COST           = 'property_triple_cost';
        const META_SEASONAL_COSTS        = 'property_seasonal_costs';
        const META_MANDATORY_SUPPLEMENTS = 'property_cost_mandatory_supplements';
        const META_DATE_OVERRIDES        = 'property_cost_date_overrides';
        const CRON_HOOK                  = 'mad4b_property_cost_sheet_sync_cron';
        const CRON_ENABLED_OPTION        = 'mad4b_property_cost_sheet_sync_cron_enabled';
        const CRON_INTERVAL_OPTION       = 'mad4b_property_cost_sheet_sync_cron_interval';
        const WEBHOOK_ENABLED_OPTION     = 'mad4b_property_cost_sheet_sync_webhook_enabled';
        const WEBHOOK_TOKEN_OPTION       = 'mad4b_property_cost_sheet_sync_webhook_token';
        const LOCK_KEY                   = 'mad4b_property_cost_sync_lock_v1';
        const AUTO_NONCE_ACTION          = 'mad4b_property_cost_sync_automation';
        const REPORT_OPTION              = 'mad4b_property_cost_sync_last_report_v1';
        const DEFAULT_CURRENCY           = 'USD';
        const DEFAULT_BASIS              = 'per_person';
        const NONCE_ACTION               = 'mad4b_property_cost_sync_now';

        const SEASON_COLUMNS = array(
            'summer'       => array( 'room' => 1, 'price' => 2, 'board' => 3, 'notes' => 4 ),
            'winter_26_27' => array( 'room' => 6, 'price' => 7, 'board' => 8, 'notes' => 9 ),
            'peak'         => array( 'room' => 11, 'price' => 12, 'board' => 13, 'notes' => 14 ),
        );

        public static function boot() {
            add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
            add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
            add_action( 'admin_post_mad4b_property_cost_sync_now', array( __CLASS__, 'handle_admin_sync' ) );
            add_action( 'admin_post_mad4b_property_cost_sync_automation', array( __CLASS__, 'handle_admin_automation' ) );
            add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_sync' ) );
            add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
            add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 48 );
            if ( defined( 'WP_CLI' ) && WP_CLI ) {
                WP_CLI::add_command( 'mad4b-property-cost', array( __CLASS__, 'wp_cli_command' ) );
                WP_CLI::add_command( 'mad4b-commerce audit-policy', static function () {
                    WP_CLI::line( wp_json_encode( self::audit_profit_policy_interaction() ) );
                } );
            }
        }
        public static function manageable() {
            return current_user_can( 'manage_options' ) && current_user_can( 'commerce_manage_pricing' );
        }
        public static function register_rest_routes() {
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync/status', array(
                'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() {
                    $next = wp_next_scheduled( self::CRON_HOOK );
                    return array( 'provider_available' => self::provider_available(), 'cron_enabled' => (bool) get_option( self::CRON_ENABLED_OPTION, false ), 'cron_interval' => self::get_cron_interval(), 'cron_next_run_utc' => $next ? gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' : null, 'webhook_enabled' => (bool) get_option( self::WEBHOOK_ENABLED_OPTION, false ), 'webhook_url' => rest_url( 'mad4b-pricing/v1/property-cost-sync/webhook' ), 'policy_audit' => self::audit_profit_policy_interaction() );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync/webhook', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, 'handle_webhook' ) ) );
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync/policy-audit', array(
                'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() { return self::audit_profit_policy_interaction(); },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync', array(
                'methods' => 'POST', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $post_id = (int) $req->get_param( 'post_id' );
                    $force   = (bool) $req->get_param( 'force' );
                    return $post_id > 0 ? self::sync_property( $post_id, $force ) : self::sync_all_configured( $force );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/property-cost-sync/apply', array(
                'methods' => 'POST', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $items = $req->get_param( 'items' );
                    $force = (bool) $req->get_param( 'force' );
                    return self::apply_cost_items( is_array( $items ) ? $items : array(), $force );
                },
            ) );
        }
        public static function register_abilities() {
            if ( ! function_exists( 'wp_register_ability' ) ) return;
            if ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/property-cost-sheet-sync' ) ) return;
            wp_register_ability( 'mad4b/property-cost-sheet-sync', array(
                'label' => 'Sync Property Cost Sheet',
                'description' => 'Sync property costs from Google Sheets, apply Central payloads, or audit profit policy interaction.',
                'category' => 'mad4b-pricing',
                'input_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'permission_callback' => array( __CLASS__, 'manageable' ),
                'execute_callback' => function( $in = array() ) {
                    $in = is_array( $in ) ? $in : array();
                    if ( ! empty( $in['audit_policy'] ) ) return self::audit_profit_policy_interaction();
                    if ( isset( $in['items'] ) && is_array( $in['items'] ) ) return self::apply_cost_items( $in['items'], ! empty( $in['force'] ) );
                    $post_id = (int) ( $in['post_id'] ?? 0 );
                    $force   = ! empty( $in['force'] );
                    return $post_id > 0 ? self::sync_property( $post_id, $force ) : self::sync_all_configured( $force );
                },
                'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => false ) ),
            ) );
        }

        public static function normalize_board_type( $raw ) {
            $n = trim( (string) preg_replace( '/[.\\s&\\/_-]+/', ' ', strtolower( trim( (string) $raw ) ) ) );
            if ( '' === $n || '-' === $n ) return '';
            if ( in_array( $n, array( 'ro', 'room only' ), true ) ) return 'room-only';
            if ( in_array( $n, array( 'bb', 'b b', 'bed breakfast', 'bed and breakfast' ), true ) ) return 'bed-breakfast';
            if ( in_array( $n, array( 'hb', 'h b', 'half board' ), true ) ) return 'half-board';
            if ( in_array( $n, array( 'fb', 'f b', 'full board' ), true ) ) return 'full-board';
            if ( in_array( $n, array( 'ai', 'a i', 'all inclusive', 'soft ai', 'soft all inclusive', 'inclusive basis', 'uai', 'ultra all inclusive' ), true ) ) return 'all-inclusive';
            return '';
        }
        public static function normalize_currency( $raw ) {
            $c = strtoupper( trim( (string) $raw ) );
            return in_array( $c, array( 'USD', 'EUR', 'EGP', 'GBP' ), true ) ? $c : '';
        }
        public static function detect_currency( $raw ) {
            if ( is_int( $raw ) || is_float( $raw ) ) return '';
            $s = strtoupper( trim( (string) $raw ) );
            if ( '' === $s || '-' === $s || '—' === $s ) return '';
            if ( false !== strpos( $s, 'EUR' ) || false !== strpos( $s, '€' ) || preg_match( '/\d\s*E$/', $s ) ) return 'EUR';
            if ( false !== strpos( $s, 'EGP' ) || false !== strpos( $s, 'LE' ) ) return 'EGP';
            if ( false !== strpos( $s, 'GBP' ) || false !== strpos( $s, '£' ) ) return 'GBP';
            if ( false !== strpos( $s, 'USD' ) || false !== strpos( $s, '$' ) ) return 'USD';
            return '';
        }
        public static function parse_price( $raw ) {
            if ( is_int( $raw ) || is_float( $raw ) ) return $raw > 0 ? round( (float) $raw, 2 ) : null;
            $c = trim( (string) $raw );
            if ( '' === $c || '-' === $c || '—' === $c ) return null;
            $c = preg_replace( '/\s*E$/', '', strtoupper( $c ) );
            $c = str_replace( array( '$', '€', '£', ',', 'USD', 'EUR', 'EGP', 'GBP', ' ' ), '', (string) $c );
            return ( is_numeric( $c ) && (float) $c > 0 ) ? round( (float) $c, 2 ) : null;
        }
        public static function normalize_approval_status( $raw ) {
            $s = strtolower( trim( (string) $raw ) );
            if ( in_array( $s, array( 'approved', 'active', 'ready' ), true ) ) return 'approved';
            if ( in_array( $s, array( 'skip', 'skipped', 'disabled', 'ignore' ), true ) ) return 'skip';
            return 'review';
        }
        public static function parse_structured_notes( $raw_notes, $season_key = '' ) {
            $mandatory = array(); $overrides = array();
            $lines = preg_split( '/\r\n|\r|\n/', (string) $raw_notes );
            if ( ! is_array( $lines ) ) return array( 'mandatory_supplements' => array(), 'date_overrides' => array() );
            foreach ( $lines as $line ) {
                $t = trim( (string) preg_replace( '/^[•\-\*\s]+/u', '', (string) $line ) );
                if ( '' === $t || 'per person' === strtolower( $t ) ) continue;
                $is_m = (bool) preg_match( '/\b(obligatory|compulsory|mandatory|gala\s+dinner|aqua\s+park\s+entrance)\b/i', $t );
                $amt = null; $cur = '';
                if ( preg_match( '/(?:USD\$?|US\$|\$|EUR|€)\s*([0-9]+(?:\.[0-9]+)?)|([0-9]+(?:\.[0-9]+)?)\s*(?:USD|US\$|\$|EUR|€)/i', $t, $m ) ) {
                    $num = '' !== ( $m[1] ?? '' ) ? $m[1] : ( $m[2] ?? '' );
                    if ( is_numeric( $num ) ) $amt = round( (float) $num, 2 );
                    $cur = ( false !== stripos( $m[0], 'EUR' ) || false !== strpos( $m[0], '€' ) ) ? 'EUR' : 'USD';
                }
                if ( $is_m ) {
                    $mandatory[] = array( 'season' => $season_key, 'amount' => $amt, 'currency' => '' !== $cur ? $cur : self::DEFAULT_CURRENCY, 'text' => $t );
                } elseif ( preg_match( '/(\d{1,2}[.\/-]\d{1,2}(?:[.\/-]\d{2,4})?|\b(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b)/i', $t ) ) {
                    $overrides[] = array( 'season' => $season_key, 'amount' => $amt, 'currency' => $cur, 'text' => $t );
                }
            }
            return array( 'mandatory_supplements' => $mandatory, 'date_overrides' => $overrides );
        }

        public static function parse_property_block( array $rows, $offset_index = 0, array $options = array() ) {
            $o = max( 0, (int) $offset_index );
            $block = array(
                'single' => is_array( $rows[ $o ] ?? null ) ? $rows[ $o ] : array(),
                'double' => is_array( $rows[ $o + 1 ] ?? null ) ? $rows[ $o + 1 ] : array(),
                'triple' => is_array( $rows[ $o + 2 ] ?? null ) ? $rows[ $o + 2 ] : array(),
            );
            $name = trim( (string) ( $block['single'][0] ?? '' ) );
            $seasonal = array(); $has_any = false; $currencies = array(); $all_m = array(); $all_o = array(); $fb_board = '';
            foreach ( self::SEASON_COLUMNS as $skey => $cols ) {
                $pr = array(); $bt = array(); $nt = array(); $scur = '';
                foreach ( array( 'single', 'double', 'triple' ) as $occ ) {
                    $r = $block[ $occ ];
                    $raw_p = $r[ $cols['price'] ] ?? null;
                    $pr[ $occ ] = self::parse_price( $raw_p );
                    if ( null !== $pr[ $occ ] ) {
                        $has_any = true;
                        $dc = self::detect_currency( $raw_p );
                        if ( '' !== $dc ) { $scur = $dc; $currencies[] = $dc; }
                    }
                    $b = self::normalize_board_type( $r[ $cols['board'] ] ?? '' );
                    if ( '' !== $b ) { $bt[] = $b; if ( '' === $fb_board ) $fb_board = $b; }
                    $n = trim( (string) ( $r[ $cols['notes'] ] ?? '' ) );
                    if ( '' !== $n ) $nt[] = $n;
                }
                $nj = implode( "\n", array_values( array_unique( $nt ) ) );
                $st = self::parse_structured_notes( $nj, $skey );
                foreach ( $st['mandatory_supplements'] as $ms ) $all_m[] = $ms;
                foreach ( $st['date_overrides'] as $ov ) $all_o[] = $ov;
                $seasonal[] = array(
                    'season_key' => $skey, 'board_type' => $bt[0] ?? $fb_board,
                    'currency' => '' !== $scur ? $scur : self::DEFAULT_CURRENCY,
                    'single_cost' => null !== $pr['single'] ? (string) $pr['single'] : '',
                    'double_cost' => null !== $pr['double'] ? (string) $pr['double'] : '',
                    'triple_cost' => null !== $pr['triple'] ? (string) $pr['triple'] : '',
                    'notes' => $nj, 'mandatory_supplements' => $st['mandatory_supplements'], 'date_overrides' => $st['date_overrides'],
                );
            }
            $bcur = ! empty( $currencies ) ? $currencies[0] : self::DEFAULT_CURRENCY;
            $active = (string) ( $options['active_season'] ?? apply_filters( 'mad4b_property_cost_active_season', 'summer' ) );
            $arow = $seasonal[0];
            foreach ( $seasonal as $sr ) { if ( $sr['season_key'] === $active ) { $arow = $sr; break; } }
            $ap = array_filter( array( self::parse_price( $arow['single_cost'] ), self::parse_price( $arow['double_cost'] ), self::parse_price( $arow['triple_cost'] ) ), static fn( $v ) => null !== $v && $v > 0 );
            if ( empty( $ap ) ) {
                foreach ( $seasonal as $sr ) foreach ( array( 'single_cost', 'double_cost', 'triple_cost' ) as $k ) {
                    $p = self::parse_price( $sr[ $k ] ); if ( null !== $p && $p > 0 ) $ap[] = $p;
                }
            }
            return array(
                'property_name' => $name, 'seasonal' => $seasonal, 'active_season' => $arow['season_key'], 'currency' => $bcur,
                'single_cost' => '' !== $arow['single_cost'] ? (float) $arow['single_cost'] : null,
                'double_cost' => '' !== $arow['double_cost'] ? (float) $arow['double_cost'] : null,
                'triple_cost' => '' !== $arow['triple_cost'] ? (float) $arow['triple_cost'] : null,
                'start_cost' => ! empty( $ap ) ? min( $ap ) : null, 'has_any_price' => $has_any,
                'mandatory_supplements' => $all_m, 'date_overrides' => $all_o,
                'row_hash' => hash( 'sha256', wp_json_encode( array( 'property_name' => $name, 'currency' => $bcur, 'seasonal' => $seasonal ) ) ),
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
        public static function find_wpml_sibling_ids( $post_id ) {
            $post_id = (int) $post_id;
            $trid = apply_filters( 'wpml_element_trid', null, $post_id, 'post_' . self::POST_TYPE );
            if ( empty( $trid ) ) { return array(); }
            $translations = apply_filters( 'wpml_get_element_translations', null, $trid, 'post_' . self::POST_TYPE );
            if ( ! is_array( $translations ) ) { return array(); }
            $siblings = array();
            foreach ( $translations as $tr ) {
                $eid = is_object( $tr ) ? (int) ( $tr->element_id ?? 0 ) : ( is_array( $tr ) ? (int) ( $tr['element_id'] ?? 0 ) : 0 );
                if ( $eid > 0 && $eid !== $post_id && get_post_type( $eid ) === self::POST_TYPE ) {
                    $siblings[] = $eid;
                }
            }
            sort( $siblings );
            return array_values( array_unique( $siblings ) );
        }
        private static function persist_cost_payload( $post_id, array $payload, $is_primary = true ) {
            $now = function_exists( 'gmdate' ) ? gmdate( 'c' ) : date( 'c' );
            update_post_meta( $post_id, self::META_CURRENCY, $payload['currency'] );
            update_post_meta( $post_id, self::META_BASIS, $payload['basis'] );
            if ( null !== $payload['start_cost'] )  { update_post_meta( $post_id, self::META_START_COST, $payload['start_cost'] ); }
            if ( null !== $payload['single_cost'] ) { update_post_meta( $post_id, self::META_SINGLE_COST, $payload['single_cost'] ); }
            if ( null !== $payload['double_cost'] ) { update_post_meta( $post_id, self::META_DOUBLE_COST, $payload['double_cost'] ); }
            if ( null !== $payload['triple_cost'] ) { update_post_meta( $post_id, self::META_TRIPLE_COST, $payload['triple_cost'] ); }
            update_post_meta( $post_id, self::META_SEASONAL_COSTS, $payload['seasonal'] );
            update_post_meta( $post_id, self::META_MANDATORY_SUPPLEMENTS, $payload['mandatory_supplements'] );
            update_post_meta( $post_id, self::META_DATE_OVERRIDES, $payload['date_overrides'] );
            update_post_meta( $post_id, self::META_ROW_HASH, $payload['row_hash'] );
            update_post_meta( $post_id, self::META_LAST_SYNCED_AT, $now );
            update_post_meta( $post_id, self::META_SYNC_STATUS, 'synced' );
            if ( $is_primary ) {
                update_post_meta( $post_id, self::META_APPROVAL_STATUS, $payload['approval_status'] );
                if ( ! empty( $payload['central_property_id'] ) ) {
                    update_post_meta( $post_id, self::META_CENTRAL_PROPERTY_ID, (int) $payload['central_property_id'] );
                }
                if ( '' !== $payload['sheet_id'] )  { update_post_meta( $post_id, self::META_SHEET_ID, $payload['sheet_id'] ); }
                if ( '' !== $payload['gid'] )       { update_post_meta( $post_id, self::META_GID, $payload['gid'] ); }
                if ( '' !== $payload['tab_name'] )  { update_post_meta( $post_id, self::META_TAB_NAME, $payload['tab_name'] ); }
                if ( $payload['row_start'] > 0 )    { update_post_meta( $post_id, self::META_ROW_START, (int) $payload['row_start'] ); }
            }
            do_action( 'mad4b/property_pricing/updated', $post_id, $payload );
            do_action( 'mad4b_property_cost_updated', $post_id, $payload );
        }
        public static function apply_cost_items( array $items, $force = false ) {
            $results = array(); $counts = array( 'synced' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0 );
            foreach ( $items as $item ) {
                if ( ! is_array( $item ) ) { $counts['errors']++; $results[] = array( 'status' => 'error', 'reason' => 'invalid_item' ); continue; }
                $post_id = (int) ( $item['post_id'] ?? 0 );
                if ( $post_id <= 0 || get_post_type( $post_id ) !== self::POST_TYPE ) {
                    $counts['errors']++; $results[] = array( 'post_id' => $post_id, 'status' => 'error', 'reason' => 'property_not_found' ); continue;
                }
                $approval = strtolower( trim( (string) ( $item['approval_status'] ?? 'approved' ) ) );
                if ( '' === $approval ) { $approval = 'approved'; }
                if ( 'skip' === $approval || 'rejected' === $approval ) {
                    update_post_meta( $post_id, self::META_APPROVAL_STATUS, $approval );
                    $counts['skipped']++; $results[] = array( 'post_id' => $post_id, 'status' => 'skipped_by_approval', 'approval_status' => $approval ); continue;
                }
                if ( 'approved' !== $approval && ! $force ) {
                    update_post_meta( $post_id, self::META_APPROVAL_STATUS, $approval );
                    $counts['skipped']++; $results[] = array( 'post_id' => $post_id, 'status' => 'pending_review', 'approval_status' => $approval ); continue;
                }
                $single = isset( $item['single_cost'] ) && '' !== (string) $item['single_cost'] ? (float) $item['single_cost'] : null;
                $double = isset( $item['double_cost'] ) && '' !== (string) $item['double_cost'] ? (float) $item['double_cost'] : null;
                $triple = isset( $item['triple_cost'] ) && '' !== (string) $item['triple_cost'] ? (float) $item['triple_cost'] : null;
                $seasonal = is_array( $item['seasonal'] ?? null ) ? $item['seasonal'] : array();
                $start = isset( $item['start_cost'] ) && '' !== (string) $item['start_cost'] ? (float) $item['start_cost'] : null;
                if ( null === $start ) {
                    $cand = array_filter( array( $single, $double, $triple ), static fn( $v ) => null !== $v && $v > 0 );
                    if ( empty( $cand ) ) {
                        foreach ( $seasonal as $sr ) foreach ( array( 'single_cost', 'double_cost', 'triple_cost' ) as $k ) {
                            $p = self::parse_price( $sr[ $k ] ?? null ); if ( null !== $p && $p > 0 ) $cand[] = $p;
                        }
                    }
                    $start = ! empty( $cand ) ? min( $cand ) : null;
                }
                $currency = strtoupper( trim( (string) ( $item['currency'] ?? self::DEFAULT_CURRENCY ) ) );
                if ( '' === $currency ) { $currency = self::DEFAULT_CURRENCY; }
                $row_hash = trim( (string) ( $item['row_hash'] ?? '' ) );
                if ( '' === $row_hash ) {
                    $row_hash = hash( 'sha256', wp_json_encode( array( 'currency' => $currency, 'start' => $start, 'single' => $single, 'double' => $double, 'triple' => $triple, 'seasonal' => $seasonal ) ) );
                }
                if ( ! $force && get_post_meta( $post_id, self::META_ROW_HASH, true ) === $row_hash ) {
                    $counts['unchanged']++; $results[] = array( 'post_id' => $post_id, 'status' => 'unchanged', 'row_hash' => $row_hash ); continue;
                }
                $payload = array(
                    'currency' => $currency, 'basis' => trim( (string) ( $item['basis'] ?? self::DEFAULT_BASIS ) ) ?: self::DEFAULT_BASIS,
                    'start_cost' => $start, 'single_cost' => $single, 'double_cost' => $double, 'triple_cost' => $triple,
                    'seasonal' => $seasonal,
                    'mandatory_supplements' => is_array( $item['mandatory_supplements'] ?? null ) ? $item['mandatory_supplements'] : array(),
                    'date_overrides' => is_array( $item['date_overrides'] ?? null ) ? $item['date_overrides'] : array(),
                    'row_hash' => $row_hash, 'approval_status' => $approval,
                    'central_property_id' => (int) ( $item['central_property_id'] ?? 0 ),
                    'sheet_id' => trim( (string) ( $item['sheet_id'] ?? '' ) ),
                    'gid' => trim( (string) ( $item['gid'] ?? '' ) ),
                    'tab_name' => trim( (string) ( $item['tab_name'] ?? '' ) ),
                    'row_start' => (int) ( $item['row_start'] ?? 0 ),
                );
                self::persist_cost_payload( $post_id, $payload, true );
                $siblings = self::find_wpml_sibling_ids( $post_id );
                foreach ( $siblings as $sid ) { self::persist_cost_payload( $sid, $payload, false ); }
                $counts['synced']++;
                $results[] = array( 'post_id' => $post_id, 'status' => 'synced', 'currency' => $currency, 'start_cost' => $start, 'row_hash' => $row_hash, 'propagated_translations' => $siblings );
            }
            return array( 'status' => 'completed', 'counts' => $counts, 'results' => $results );
        }
        public static function sync_property( $post_id, $force = false ) {
            $post_id = (int) $post_id;
            if ( $post_id <= 0 || get_post_type( $post_id ) !== self::POST_TYPE ) {
                return new WP_Error( 'mad4b_property_cost_invalid_post', 'Target post is not a property.' );
            }
            if ( ! self::provider_available() ) {
                return new WP_Error( 'mad4b_property_cost_provider_unavailable', 'Google Sheets provider is unavailable on this site.' );
            }
            $sheet_id  = trim( (string) get_post_meta( $post_id, self::META_SHEET_ID, true ) );
            $gid       = trim( (string) get_post_meta( $post_id, self::META_GID, true ) );
            $tab_name  = trim( (string) get_post_meta( $post_id, self::META_TAB_NAME, true ) );
            $row_start = (int) get_post_meta( $post_id, self::META_ROW_START, true );
            if ( '' === $sheet_id || $row_start <= 0 ) {
                return array( 'post_id' => $post_id, 'status' => 'unconfigured' );
            }
            $resolved_tab = self::resolve_tab_name( $sheet_id, $gid, $tab_name );
            if ( is_wp_error( $resolved_tab ) ) { return $resolved_tab; }
            $range = self::escape_tab_for_a1( $resolved_tab ) . '!A' . $row_start . ':O' . ( $row_start + 2 );
            $vals  = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, $range );
            if ( is_wp_error( $vals ) ) { return $vals; }
            $rows = isset( $vals['values'] ) && is_array( $vals['values'] ) ? $vals['values'] : ( is_array( $vals ) ? $vals : array() );
            $parsed = self::parse_property_block( $rows, 0 );
            if ( empty( $parsed['has_any_price'] ) ) {
                update_post_meta( $post_id, self::META_SYNC_STATUS, 'empty_prices' );
                return array( 'post_id' => $post_id, 'status' => 'empty_prices' );
            }
            $approval = strtolower( trim( (string) get_post_meta( $post_id, self::META_APPROVAL_STATUS, true ) ) ) ?: 'approved';
            $item = array_merge( $parsed, array(
                'post_id' => $post_id, 'sheet_id' => $sheet_id, 'gid' => $gid, 'tab_name' => $resolved_tab,
                'row_start' => $row_start, 'approval_status' => $approval,
                'central_property_id' => (int) get_post_meta( $post_id, self::META_CENTRAL_PROPERTY_ID, true ) ?: $post_id,
            ) );
            $applied = self::apply_cost_items( array( $item ), $force );
            return $applied['results'][0] ?? $applied;
        }
        public static function sync_all_configured( $force = false ) {
            if ( ! function_exists( 'get_posts' ) ) { return array( 'status' => 'completed', 'results' => array() ); }
            $ids = get_posts( array(
                'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids',
                'meta_query' => array( array( 'key' => self::META_SHEET_ID, 'compare' => 'EXISTS' ), array( 'key' => self::META_ROW_START, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ),
            ) );
            $results = array();
            foreach ( (array) $ids as $pid ) { $results[] = self::sync_property( (int) $pid, $force ); }
            return array( 'status' => 'completed', 'count' => count( $results ), 'results' => $results );
        }
        public static function export_site_payload( array $post_ids = array() ) {
            if ( empty( $post_ids ) && function_exists( 'get_posts' ) ) {
                $post_ids = get_posts( array(
                    'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids',
                    'meta_query' => array( array( 'key' => self::META_ROW_HASH, 'compare' => 'EXISTS' ) ),
                ) );
            }
            $items = array();
            foreach ( (array) $post_ids as $pid ) {
                $pid = (int) $pid;
                if ( $pid <= 0 || get_post_type( $pid ) !== self::POST_TYPE ) { continue; }
                $items[] = array(
                    'post_id' => $pid,
                    'central_property_id' => (int) get_post_meta( $pid, self::META_CENTRAL_PROPERTY_ID, true ) ?: $pid,
                    'approval_status' => (string) ( get_post_meta( $pid, self::META_APPROVAL_STATUS, true ) ?: 'approved' ),
                    'currency' => (string) ( get_post_meta( $pid, self::META_CURRENCY, true ) ?: self::DEFAULT_CURRENCY ),
                    'basis' => (string) ( get_post_meta( $pid, self::META_BASIS, true ) ?: self::DEFAULT_BASIS ),
                    'start_cost' => get_post_meta( $pid, self::META_START_COST, true ),
                    'single_cost' => get_post_meta( $pid, self::META_SINGLE_COST, true ),
                    'double_cost' => get_post_meta( $pid, self::META_DOUBLE_COST, true ),
                    'triple_cost' => get_post_meta( $pid, self::META_TRIPLE_COST, true ),
                    'seasonal' => get_post_meta( $pid, self::META_SEASONAL_COSTS, true ) ?: array(),
                    'mandatory_supplements' => get_post_meta( $pid, self::META_MANDATORY_SUPPLEMENTS, true ) ?: array(),
                    'date_overrides' => get_post_meta( $pid, self::META_DATE_OVERRIDES, true ) ?: array(),
                    'row_hash' => (string) get_post_meta( $pid, self::META_ROW_HASH, true ),
                );
            }
            return array( 'schema' => 'mad4b.property-cost-payload.v1', 'count' => count( $items ), 'items' => $items );
        }
        public static function audit_profit_policy_interaction() {
            $reg = get_option( 'mad4b_company_policy_registry_v2', array() );
            $dyn = get_option( 'mad4b_dynamic_dimension_markup_v1', null );
            $stay = get_option( 'mad4b_accommodation_stay_margin_global_v1', null );
            $company_rule = null;
            if ( is_array( $reg ) && isset( $reg['rules'] ) && is_array( $reg['rules'] ) ) {
                foreach ( $reg['rules'] as $rid => $rule ) {
                    if ( is_array( $rule ) && ( $rule['state'] ?? '' ) === 'active' && ( strpos( (string) $rid, 'profit' ) !== false || isset( $rule['values']['percent'] ) ) ) {
                        $company_rule = array( 'rule_id' => $rid, 'method' => $rule['values']['method'] ?? '', 'percent' => $rule['values']['percent'] ?? null );
                        break;
                    }
                }
            }
            $dyn_commercial = is_array( $dyn ) && ! empty( $dyn['enabled'] ) && ! empty( $dyn['commercial_active'] ) && empty( $dyn['preview_only'] );
            $stay_override  = is_array( $stay ) && ! empty( $stay['enabled'] );
            $warnings = array();
            $company_pct = ( is_array( $company_rule ) && isset( $company_rule['percent'] ) && is_numeric( $company_rule['percent'] ) ) ? (float) $company_rule['percent'] : 0.0;
            if ( $company_rule && $company_pct > 0 && $dyn_commercial ) { $warnings[] = 'double_margin_risk: dynamic_dimension_markup_v1 is commercially active alongside company_policy_registry_v2'; }
            if ( $company_rule && $company_pct > 0 && $stay_override )  { $warnings[] = 'stacking_review: accommodation_stay_margin_global_v1 is enabled alongside company_policy_registry_v2'; }
            return array(
                'single_margin_owner_safe' => ! ( $dyn_commercial && $company_pct > 0 ),
                'company_profit_policy' => $company_rule,
                'dynamic_dimension_markup' => is_array( $dyn ) ? array( 'enabled' => ! empty( $dyn['enabled'] ), 'preview_only' => ! empty( $dyn['preview_only'] ), 'commercial_active' => ! empty( $dyn['commercial_active'] ) ) : null,
                'accommodation_stay_margin_enabled' => $stay_override,
                'warnings' => $warnings,
            );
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
                elseif ( $post_id > 0 ) {
                    $single = self::sync_property( $post_id, $force );
                    $out = is_wp_error( $single )
                        ? array( 'status' => 'error', 'count' => 1, 'results' => array( array( 'post_id' => $post_id, 'status' => 'error', 'message' => $single->get_error_message() ) ) )
                        : array( 'status' => (string) ( $single['status'] ?? 'completed' ), 'count' => 1, 'results' => array( $single ) );
                } else { $out = self::sync_all_configured( $force ); }
                self::record_last_report( 'auto_webhook', $out, 'sheet-webhook' );
                return $out;
            } finally { self::release_lock(); }
        }
        public static function handle_admin_automation() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            check_admin_referer( self::AUTO_NONCE_ACTION );
            self::sync_cron_schedule( ! empty( $_POST['cron_enabled'] ), sanitize_text_field( wp_unslash( $_POST['cron_interval'] ?? 'hourly' ) ) );
            update_option( self::WEBHOOK_ENABLED_OPTION, ! empty( $_POST['webhook_enabled'] ) ? 1 : 0, false );
            $regen = ! empty( $_POST['regenerate_token'] );
            self::get_webhook_token( $regen );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-property-cost-sync', 'auto_saved' => $regen ? 'token' : '1' ), admin_url( 'edit.php' ) ) ); exit;
        }
        private static function render_automation_panel() {
            $cron_on = (bool) get_option( self::CRON_ENABLED_OPTION, false );
            $interval = self::get_cron_interval();
            $next = wp_next_scheduled( self::CRON_HOOK );
            $wh_on = (bool) get_option( self::WEBHOOK_ENABLED_OPTION, false );
            $wh_token = self::get_webhook_token( false );
            $wh_url = rest_url( 'mad4b-pricing/v1/property-cost-sync/webhook' );
            $gas = "function onPropertySheetEdit(e) {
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
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_property_cost_sync_automation" />';
            wp_nonce_field( self::AUTO_NONCE_ACTION );
            echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">Scheduled Auto-Sync (Timer)</th><td><label><input type="checkbox" name="cron_enabled" value="1" ' . checked( $cron_on, true, false ) . ' /> Enable scheduled WP-Cron sync</label> &nbsp; <select name="cron_interval">';
            foreach ( self::get_cron_intervals() as $k => $label ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $interval, $k, false ) . '>' . esc_html( $label ) . '</option>'; }
            echo '</select><p class="description">Next run: <strong>' . ( $next ? esc_html( gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' ) : 'Not scheduled' ) . '</strong></p></td></tr>';
            echo '<tr><th scope="row">Sheet Change Listener (Webhook)</th><td><label><input type="checkbox" name="webhook_enabled" value="1" ' . checked( $wh_on, true, false ) . ' /> Enable real-time webhook listener</label><p style="margin-top:8px;"><strong>Endpoint:</strong> <code>' . esc_html( $wh_url ) . '</code></p><p><strong>Header <code>X-Mad4b-Webhook-Token</code>:</strong> <code>' . esc_html( $wh_token ) . '</code> &nbsp; <button type="submit" name="regenerate_token" value="1" class="button button-secondary">Regenerate Token</button></p><details style="margin-top:8px;"><summary style="cursor:pointer;">Show ready-to-copy Google Apps Script snippet</summary><textarea readonly rows="10" style="width:100%;max-width:760px;font-family:monospace;margin-top:6px;">' . esc_textarea( $gas ) . '</textarea></details></td></tr></tbody></table>';
            submit_button( 'Save Automation Settings', 'primary', 'submit', false );
            echo '</form></div>';
        }
        public static function register_admin_menu() {
            if ( function_exists( 'add_submenu_page' ) ) {
                add_submenu_page( 'edit.php?post_type=' . self::POST_TYPE, 'Property Cost Sync', 'Property Cost Sync', 'manage_options', 'mad4b-property-cost-sync', array( __CLASS__, 'render_admin_page' ) );
            }
        }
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
                $rows[] = array(
                    'post_id' => $pid,
                    'title'   => $pid > 0 ? (string) get_the_title( $pid ) : '',
                    'status'  => $st,
                    'detail'  => $detail,
                );
            }
            $user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
            $actor = '' !== $actor_override ? $actor_override : ( ( $user && ! empty( $user->user_login ) ) ? $user->user_login : ( defined( 'WP_CLI' ) && WP_CLI ? 'wp-cli' : 'system' ) );
            update_option( 'mad4b_property_cost_sync_last_report_v1', array(
                'at'     => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
                'actor'  => $actor,
                'mode'   => (string) $mode,
                'counts' => $counts,
                'status' => (string) ( $out['status'] ?? 'completed' ),
                'rows'   => $rows,
            ), false );
        }
        public static function render_admin_page() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            $audit = self::audit_profit_policy_interaction();
            $report = get_option( 'mad4b_property_cost_sync_last_report_v1', array() );
            global $wpdb;
            $p_sheets = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS val, COUNT(*) AS c FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>'' GROUP BY pm.meta_value ORDER BY c DESC LIMIT 5", self::POST_TYPE, self::META_SHEET_ID ), ARRAY_A );
            $p_tabs   = $wpdb->get_results( $wpdb->prepare( "SELECT t.meta_value AS tab, g.meta_value AS gid, COUNT(*) AS c FROM {$wpdb->postmeta} t JOIN {$wpdb->posts} p ON p.ID=t.post_id LEFT JOIN {$wpdb->postmeta} g ON g.post_id=t.post_id AND g.meta_key=%s WHERE p.post_type=%s AND p.post_status='publish' AND t.meta_key=%s AND t.meta_value<>'' GROUP BY t.meta_value, g.meta_value ORDER BY c DESC LIMIT 10", self::META_GID, self::POST_TYPE, self::META_TAB_NAME ), ARRAY_A );
            echo '<div class="wrap"><h1>Property Cost Sheet Sync</h1>';
            echo '<p>Provider available: <strong>' . ( self::provider_available() ? 'Yes' : 'No (use Central push-apply)' ) . '</strong> &nbsp;|&nbsp; Single-margin-owner policy safe: <strong>' . ( ! empty( $audit['single_margin_owner_safe'] ) ? 'YES' : 'WARNING' ) . '</strong> &nbsp;|&nbsp; <a href="' . esc_url( admin_url( 'edit.php?post_type=tours-and-activities&page=mad4b-pricing-control' ) ) . '">Back to Pricing Control</a></p>';
            if ( isset( $_GET['synced'] ) ) {
                $err_n = (int) ( $report['counts']['error'] ?? 0 );
                echo '<div class="notice ' . esc_attr( $err_n > 0 ? 'notice-warning' : 'notice-success' ) . '"><p>Property sync completed (' . (int) $_GET['synced'] . ' properties processed' . ( $err_n > 0 ? ', ' . $err_n . ' errors' : '' ) . ').</p></div>';
            }
            echo '<h2 class="nav-tab-wrapper" style="margin:14px 0 18px;"><a href="#sec-bindings" class="nav-tab nav-tab-active">1. Sheet Bindings</a><a href="#sec-manual" class="nav-tab">2. Manual Sync</a><a href="#sec-auto" class="nav-tab">3. Automation</a><a href="#sec-report" class="nav-tab">4. Last Sync Report</a></h2>';
            echo '<div id="sec-bindings" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>1. Active Sheet ID, Tabs / GID &amp; Field Mapping</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Sheet ID</th><th>Tabs / GID (Rows)</th><th>Season Block → WP Fields</th></tr></thead><tbody><tr><td>';
            if ( ! empty( $p_sheets ) ) { foreach ( $p_sheets as $s ) { $sid = (string) $s['val']; echo '<a href="' . esc_url( 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sid ) . '/edit' ) . '" target="_blank" rel="noopener"><code>' . esc_html( $sid ) . '</code></a> (' . (int) $s['c'] . ')<br>'; } } else { echo '<em>None configured</em>'; }
            echo '</td><td>';
            if ( ! empty( $p_tabs ) ) { foreach ( $p_tabs as $tb ) { echo esc_html( (string) $tb['tab'] ) . ' <small>(gid ' . esc_html( (string) ( $tb['gid'] ?? '—' ) ) . ' · ' . (int) $tb['c'] . ')</small><br>'; } } else { echo '<em>—</em>'; }
            echo '</td><td><code>property_start_cost</code>, <code>property_single/double/triple_cost</code>, <code>property_seasonal_costs</code></td></tr></tbody></table></div>';
            echo '<div id="sec-manual" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;"><h2>2. Manual Sync</h2>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_property_cost_sync_now" />';
            wp_nonce_field( self::NONCE_ACTION );
            echo '<p><label><input type="checkbox" name="force" value="1" /> Force update (even if unchanged)</label></p>';
            submit_button( 'Sync Configured Properties Now', 'primary', 'submit', false ); echo '</form></div>';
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
                echo '<p>No configured property rows returned in the last run (status: ' . esc_html( (string) ( $report['status'] ?? 'unknown' ) ) . ').</p></div></div>';
                return;
            }
            echo '<table class="widefat striped" style="margin-top:12px;"><thead><tr><th>Post ID</th><th>Property</th><th>Status</th><th>Details / Reason</th></tr></thead><tbody>';
            foreach ( $rows as $r ) {
                $pid = (int) ( $r['post_id'] ?? 0 );
                $title = (string) ( $r['title'] ?? '' );
                $link = $pid > 0 ? '<a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html( $title ?: '#' . $pid ) . '</a>' : esc_html( $title );
                echo '<tr><td>' . ( $pid > 0 ? $pid : '-' ) . '</td><td>' . $link . '</td><td><code>' . esc_html( (string) ( $r['status'] ?? '' ) ) . '</code></td><td>' . esc_html( (string) ( $r['detail'] ?? '' ) ) . '</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }
        public static function handle_admin_sync() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            check_admin_referer( self::NONCE_ACTION );
            $force = ! empty( $_POST['force'] );
            $out = self::sync_all_configured( $force );
            self::record_last_report( $force ? 'admin_sync_force' : 'admin_sync', $out );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-property-cost-sync', 'synced' => (int) ( $out['count'] ?? count( $out['results'] ?? array() ) ) ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function wp_cli_command( $args, $assoc_args ) {
            $sub = $args[0] ?? 'status'; $force = isset( $assoc_args['force'] );
            if ( 'audit-policy' === $sub ) { WP_CLI::line( wp_json_encode( self::audit_profit_policy_interaction() ) ); return; }
            if ( 'export-site-payload' === $sub ) { WP_CLI::line( wp_json_encode( self::export_site_payload() ) ); return; }
            if ( 'apply' === $sub ) {
                $file = $assoc_args['file'] ?? '';
                $raw  = '' !== $file ? file_get_contents( $file ) : stream_get_contents( STDIN );
                $data = json_decode( (string) $raw, true );
                $items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : ( is_array( $data ) ? $data : array() );
                WP_CLI::line( wp_json_encode( self::apply_cost_items( $items, $force ) ) ); return;
            }
            if ( 'sync' === $sub ) {
                $pid = (int) ( $assoc_args['post-id'] ?? 0 );
                WP_CLI::line( wp_json_encode( $pid > 0 ? self::sync_property( $pid, $force ) : self::sync_all_configured( $force ) ) ); return;
            }
            WP_CLI::line( wp_json_encode( array( 'provider_available' => self::provider_available(), 'cron_enabled' => (bool) get_option( self::CRON_ENABLED_OPTION, false ), 'policy_audit' => self::audit_profit_policy_interaction() ) ) );
        }
    }
    MAD4B_Property_Cost_Sheet_Sync_V1::boot();
}
