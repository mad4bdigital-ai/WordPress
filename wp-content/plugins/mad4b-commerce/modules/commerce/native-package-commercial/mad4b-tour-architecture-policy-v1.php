<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Tour_Architecture_Policy_V1' ) ) :
class MAD4B_Tour_Architecture_Policy_V1 {
    const OPTION_KEY = 'mad4b_tour_architecture_policy_v1';
    const AUDIT_META = '_mad4b_architecture_gate_audit_v1';
    const REST_NS    = 'mad4b-pricing/v1';
    private static $busy = false;

    public static function boot() {
        add_action( 'save_post_tours-and-activities', array( __CLASS__, 'on_save_post' ), 25, 2 );
        add_action( 'save_post_tour-rates', array( __CLASS__, 'on_save_post' ), 25, 2 );
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'add_metaboxes' ) );
    }

    public static function defaults() {
        return array(
            'version'  => '2026-12-30.1',
            'profiles' => array(
                'cruise_tour' => array(
                    'label'                        => 'Cruise Tour (Layered Rate Stages)',
                    'architecture_pattern'         => 'layered_rate_stages',
                    'monotonicity_family'          => 'room_occupancy',
                    'tour_modes'                   => array( 'cruise_tour' ),
                    'tour_type_slugs'              => array( 'nile-cruises', 'luxury-nile-cruises', 'dahabiya-nile-cruise', 'deluxe-nile-cruises', 'felucca-nile-cruise', 'lake-nasser-cruises', 'standard-nile-cruises', 'ultra-deluxe-nile-cruises', 'ultra-luxury-nile-cruises' ),
                    'required_rate_meta'           => array( 'related_properties_id', '_mad4b_cruise_stage_property_ids_v1' ),
                    'forbidden_rate_meta'          => array(),
                    'discouraged_legacy_tour_meta' => array( 'related_properties', 'train_transport_services' ),
                    'requires_tour_rates'          => true,
                ),
                'combined_tour' => array(
                    'extends'                           => 'package_tour',
                    'label'                             => 'Combined Tour (Multi-Country Package)',
                    'tour_modes'                        => array(),
                    'tour_type_slugs'                   => array( 'combined-tours' ),
                    'min_distinct_countries'            => 2,
                    'require_country_property_coverage' => true,
                    'intl_transfer_meta_key'            => '_mad4b_intl_transfer_status_v1',
                    'entry_checklist_meta_key'          => '_mad4b_entry_requirements_checklist_v1',
                ),
                'package_tour' => array(
                    'label'                        => 'Package Tour (Layered Rate Stages)',
                    'architecture_pattern'         => 'layered_rate_stages',
                    'monotonicity_family'          => 'room_occupancy',
                    'tour_modes'                   => array( 'tour' ),
                    'tour_type_slugs'              => array( 'packages' ),
                    'required_rate_meta'           => array( 'related_properties_id' ),
                    'forbidden_rate_meta'          => array(),
                    'discouraged_legacy_tour_meta' => array( 'related_properties', 'train_transport_services' ),
                    'requires_tour_rates'          => true,
                ),
                'activity_day_tour' => array(
                    'label'                        => 'Activity / Day Tour (Flat Pax)',
                    'architecture_pattern'         => 'flat_pax_activity',
                    'monotonicity_family'          => 'pax_tier',
                    'tour_modes'                   => array( 'activity' ),
                    'tour_type_slugs'              => array( 'day-tours', 'half-day' ),
                    'required_rate_meta'           => array(),
                    'forbidden_rate_meta'          => array( 'related_properties_id', '_mad4b_cruise_stage_property_ids_v1' ),
                    'discouraged_legacy_tour_meta' => array( 'related_properties', 'train_transport_services' ),
                    'requires_tour_rates'          => false,
                ),
                'extra_trip' => array(
                    'label'                        => 'Extra Trip (Flat Pax)',
                    'architecture_pattern'         => 'flat_pax_activity',
                    'monotonicity_family'          => 'pax_tier',
                    'tour_modes'                   => array( 'extra_trip' ),
                    'tour_type_slugs'              => array(),
                    'required_rate_meta'           => array(),
                    'forbidden_rate_meta'          => array( 'related_properties_id', '_mad4b_cruise_stage_property_ids_v1' ),
                    'discouraged_legacy_tour_meta' => array( 'related_properties', 'train_transport_services' ),
                    'requires_tour_rates'          => false,
                ),
            ),
        );
    }

    public static function get_policy() {
        $saved = get_option( self::OPTION_KEY );
        $def   = self::defaults();
        $merged = $def;
        if ( is_array( $saved ) && ! empty( $saved['profiles'] ) && is_array( $saved['profiles'] ) ) {
            if ( ! empty( $saved['version'] ) ) { $merged['version'] = (string) $saved['version']; }
            foreach ( $saved['profiles'] as $k => $v ) {
                if ( isset( $merged['profiles'][ $k ] ) && is_array( $v ) ) {
                    $merged['profiles'][ $k ] = array_merge( $merged['profiles'][ $k ], $v );
                }
            }
        }
        foreach ( $merged['profiles'] as $k => $prof ) {
            if ( ! empty( $prof['extends'] ) && isset( $merged['profiles'][ $prof['extends'] ] ) ) {
                $parent = $merged['profiles'][ $prof['extends'] ];
                unset( $parent['extends'] );
                $merged['profiles'][ $k ] = array_merge( $parent, $prof );
            }
        }
        return $merged;
    }

    private static function meta_has_value( $post_id, $key ) {
        $val = get_post_meta( $post_id, $key, true );
        if ( is_array( $val ) ) {
            foreach ( $val as $item ) {
                if ( $item !== '' && $item !== null && $item !== '0' && $item !== 0 ) { return true; }
            }
            return false;
        }
        return ( $val !== '' && $val !== null && $val !== false && $val !== '0' && $val !== 0 );
    }

    public static function resolve_parent_tour_id( $post_id ) {
        $pt = get_post_type( $post_id );
        if ( $pt === 'tours-and-activities' ) { return (int) $post_id; }
        if ( $pt !== 'tour-rates' ) { return 0; }
        foreach ( array( 'related_tour_id', 'tour_id', 'parent_tour_id' ) as $k ) {
            $v = get_post_meta( $post_id, $k, true );
            if ( is_array( $v ) ) { $v = reset( $v ); }
            if ( is_numeric( $v ) && (int) $v > 0 ) { return (int) $v; }
        }
        return 0;
    }

    public static function resolve_profile( $tour_id ) {
        $policy = self::get_policy();
        $mode   = trim( (string) get_post_meta( $tour_id, 'tour_mode', true ) );
        $terms  = wp_get_post_terms( $tour_id, 'tour-types', array( 'fields' => 'slugs' ) );
        $slugs  = is_array( $terms ) ? array_map( 'strval', $terms ) : array();
        $order  = array( 'cruise_tour', 'combined_tour', 'package_tour', 'extra_trip', 'activity_day_tour' );
        // Specialized tour_types override generic tour_mode=tour when a profile declares extends.
        foreach ( $order as $key ) {
            $p = isset( $policy['profiles'][ $key ] ) ? $policy['profiles'][ $key ] : null;
            if ( $p && ! empty( $p['extends'] ) && ! empty( $slugs ) && ! empty( $p['tour_type_slugs'] ) && count( array_intersect( $slugs, (array) $p['tour_type_slugs'] ) ) > 0 ) {
                return array( 'key' => $key, 'profile' => $p, 'tour_mode' => $mode, 'tour_types' => $slugs, 'matched_by' => 'tour_types_override' );
            }
        }
        foreach ( $order as $key ) {
            $p = isset( $policy['profiles'][ $key ] ) ? $policy['profiles'][ $key ] : null;
            if ( $p && $mode !== '' && ! empty( $p['tour_modes'] ) && in_array( $mode, (array) $p['tour_modes'], true ) ) {
                return array( 'key' => $key, 'profile' => $p, 'tour_mode' => $mode, 'tour_types' => $slugs, 'matched_by' => 'tour_mode' );
            }
        }
        foreach ( $order as $key ) {
            $p = isset( $policy['profiles'][ $key ] ) ? $policy['profiles'][ $key ] : null;
            if ( $p && ! empty( $slugs ) && ! empty( $p['tour_type_slugs'] ) && count( array_intersect( $slugs, (array) $p['tour_type_slugs'] ) ) > 0 ) {
                return array( 'key' => $key, 'profile' => $p, 'tour_mode' => $mode, 'tour_types' => $slugs, 'matched_by' => 'tour_types' );
            }
        }
        return array( 'key' => 'activity_day_tour', 'profile' => $policy['profiles']['activity_day_tour'], 'tour_mode' => $mode, 'tour_types' => $slugs, 'matched_by' => 'default_fallback' );
    }

    public static function find_child_rates( $tour_id ) {
        $q = new WP_Query( array(
            'post_type'      => 'tour-rates',
            'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
            'posts_per_page' => 50,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => array(
                'relation' => 'OR',
                array( 'key' => 'related_tour_id', 'value' => (string) $tour_id, 'compare' => '=' ),
                array( 'key' => 'tour_id', 'value' => (string) $tour_id, 'compare' => '=' ),
            ),
        ) );
        return is_array( $q->posts ) ? array_map( 'intval', $q->posts ) : array();
    }

    private static function extract_country_terms( $post_id ) {
        $countries = array();
        if ( ! taxonomy_exists( 'destinations' ) ) { return $countries; }
        $terms = wp_get_post_terms( $post_id, 'destinations', array( 'fields' => 'all' ) );
        if ( ! is_array( $terms ) ) { return $countries; }
        foreach ( $terms as $dt ) {
            if ( ! ( $dt instanceof WP_Term ) || $dt->parent <= 0 ) { continue; }
            $curr = $dt;
            $guard = 0;
            while ( $curr && $curr->parent > 0 && $guard < 6 ) {
                $parent = get_term( $curr->parent, 'destinations' );
                if ( ! ( $parent instanceof WP_Term ) || is_wp_error( $parent ) ) { break; }
                if ( $parent->parent === 0 ) {
                    $countries[ (int) $curr->term_id ] = $curr->name;
                    break;
                }
                $curr = $parent;
                $guard++;
            }
        }
        return $countries;
    }

    public static function normalize_id_list( $raw ) {
        $ids = array();
        if ( is_array( $raw ) ) {
            foreach ( $raw as $item ) {
                if ( is_numeric( $item ) && (int) $item > 0 ) { $ids[ (int) $item ] = (int) $item; }
            }
        } elseif ( is_numeric( $raw ) && (int) $raw > 0 ) {
            $ids[ (int) $raw ] = (int) $raw;
        }
        return array_values( $ids );
    }

    public static function evaluate_post( $post_id ) {
        $post_id = (int) $post_id;
        $pt      = get_post_type( $post_id );
        $tour_id = self::resolve_parent_tour_id( $post_id );
        if ( ! $tour_id || get_post_type( $tour_id ) !== 'tours-and-activities' ) {
            return array( 'ok' => true, 'skipped' => true, 'reason' => 'no_parent_tour', 'post_id' => $post_id, 'post_type' => $pt );
        }
        $res     = self::resolve_profile( $tour_id );
        $p       = $res['profile'];
        $issues  = array();
        $warns   = array();
        $rates   = ( $pt === 'tour-rates' ) ? array( $post_id ) : self::find_child_rates( $tour_id );

        foreach ( (array) $p['discouraged_legacy_tour_meta'] as $mk ) {
            if ( self::meta_has_value( $tour_id, $mk ) ) {
                $warns[] = array( 'code' => 'legacy_direct_tour_meta_present', 'meta_key' => $mk, 'post_id' => $tour_id, 'message' => "Legacy single-level field '{$mk}' is populated on tour #{$tour_id}; prefer layered rate-stage fields." );
            }
        }
        $countries = array();
        $combined_ops = null;
        if ( ! empty( $p['min_distinct_countries'] ) && taxonomy_exists( 'destinations' ) ) {
            $countries = self::extract_country_terms( $tour_id );
            if ( count( $countries ) < (int) $p['min_distinct_countries'] ) {
                $warns[] = array(
                    'code'     => 'combined_tour_insufficient_countries',
                    'post_id'  => $tour_id,
                    'found'    => array_values( $countries ),
                    'required' => (int) $p['min_distinct_countries'],
                    'message'  => "Combined tour #{$tour_id} links " . count( $countries ) . " country term(s); expected at least " . (int) $p['min_distinct_countries'] . ".",
                );
            }
            $covered_countries = array();
            $missing_countries = array();
            if ( ! empty( $p['require_country_property_coverage'] ) && ! empty( $rates ) && ! empty( $countries ) ) {
                foreach ( $rates as $rid ) {
                    $prop_ids = self::normalize_id_list( get_post_meta( $rid, 'related_properties_id', true ) );
                    foreach ( $prop_ids as $pid ) {
                        foreach ( self::extract_country_terms( $pid ) as $cid => $cname ) {
                            $covered_countries[ $cid ] = $cname;
                        }
                    }
                }
                foreach ( $countries as $cid => $cname ) {
                    if ( ! isset( $covered_countries[ $cid ] ) ) {
                        $missing_countries[ $cid ] = $cname;
                    }
                }
                if ( ! empty( $missing_countries ) ) {
                    $warns[] = array(
                        'code'              => 'combined_tour_country_missing_property',
                        'post_id'           => $tour_id,
                        'covered_countries' => array_values( $covered_countries ),
                        'missing_countries' => array_values( $missing_countries ),
                        'message'           => "Missing linked property coverage for: " . implode( ', ', $missing_countries ) . ".",
                    );
                }
            }
            $intl_key = ! empty( $p['intl_transfer_meta_key'] ) ? (string) $p['intl_transfer_meta_key'] : '';
            $intl_val = $intl_key !== '' ? trim( (string) get_post_meta( $tour_id, $intl_key, true ) ) : '';
            $allowed_intl = array( 'included', 'excluded', 'optional', 'tbd' );
            if ( $intl_key !== '' && ! in_array( $intl_val, $allowed_intl, true ) ) {
                $warns[] = array(
                    'code'     => 'combined_tour_intl_transfer_unspecified',
                    'meta_key' => $intl_key,
                    'post_id'  => $tour_id,
                    'message'  => 'International transfer/flight status between countries is not specified.',
                );
            }
            $entry_key = ! empty( $p['entry_checklist_meta_key'] ) ? (string) $p['entry_checklist_meta_key'] : '';
            $entry_val = $entry_key !== '' ? get_post_meta( $tour_id, $entry_key, true ) : '';
            $has_entry = is_array( $entry_val ) ? ! empty( array_filter( $entry_val ) ) : ( trim( (string) $entry_val ) !== '' );
            if ( $entry_key !== '' && ! $has_entry ) {
                $warns[] = array(
                    'code'     => 'combined_tour_entry_checklist_missing',
                    'meta_key' => $entry_key,
                    'post_id'  => $tour_id,
                    'message'  => 'Visa / entry requirements checklist is empty for this multi-country tour.',
                );
            }
            $combined_ops = array(
                'countries'            => array_values( $countries ),
                'covered_countries'    => array_values( $covered_countries ),
                'missing_countries'    => array_values( $missing_countries ),
                'intl_transfer_status' => $intl_val !== '' ? $intl_val : null,
                'has_entry_checklist'  => $has_entry,
            );
        }
        if ( ! empty( $p['requires_tour_rates'] ) && empty( $rates ) ) {
            $issues[] = array( 'code' => 'missing_tour_rates', 'severity' => 'P1', 'post_id' => $tour_id, 'message' => "Profile '{$res['key']}' requires at least one tour-rates post." );
        }
        $rate_results = array();
        foreach ( $rates as $rid ) {
            $r_issues = array();
            foreach ( (array) $p['required_rate_meta'] as $rk ) {
                if ( ! self::meta_has_value( $rid, $rk ) ) {
                    $r_issues[] = array( 'code' => 'missing_required_rate_meta', 'severity' => 'P1', 'meta_key' => $rk, 'rate_id' => $rid, 'message' => "Rate #{$rid} is missing required stage field '{$rk}'." );
                }
            }
            foreach ( (array) $p['forbidden_rate_meta'] as $fk ) {
                if ( self::meta_has_value( $rid, $fk ) ) {
                    $r_issues[] = array( 'code' => 'forbidden_rate_meta_present', 'severity' => 'P1', 'meta_key' => $fk, 'rate_id' => $rid, 'message' => "Rate #{$rid} uses layered stage field '{$fk}' which is disallowed for '{$res['key']}'." );
                }
            }
            $mono = null;
            if ( class_exists( 'MAD4B_Completeness_Gates_V1' ) && method_exists( 'MAD4B_Completeness_Gates_V1', 'check_occupancy_monotonicity' ) ) {
                $mono = MAD4B_Completeness_Gates_V1::check_occupancy_monotonicity( $rid, $p['monotonicity_family'] );
                if ( is_array( $mono ) && isset( $mono['ok'] ) && ! $mono['ok'] ) {
                    $r_issues[] = array( 'code' => 'monotonicity_violation', 'severity' => 'P0', 'rate_id' => $rid, 'family' => $p['monotonicity_family'], 'message' => "Rate #{$rid} failed {$p['monotonicity_family']} monotonicity." );
                }
            }
            foreach ( $r_issues as $ri ) { $issues[] = $ri; }
            $rate_results[] = array( 'rate_id' => $rid, 'title' => get_the_title( $rid ), 'ok' => empty( $r_issues ), 'issues' => $r_issues, 'monotonicity' => $mono );
        }
        return array(
            'ok'                   => empty( $issues ),
            'post_id'              => $post_id,
            'post_type'            => $pt,
            'tour_id'              => $tour_id,
            'tour_title'           => get_the_title( $tour_id ),
            'profile_key'          => $res['key'],
            'profile_label'        => $p['label'],
            'architecture_pattern' => $p['architecture_pattern'],
            'monotonicity_family'  => $p['monotonicity_family'],
            'tour_mode'            => $res['tour_mode'],
            'tour_types'           => $res['tour_types'],
            'matched_by'           => $res['matched_by'],
            'rates_checked'        => count( $rates ),
            'issues'               => $issues,
            'warnings'             => $warns,
            'combined_tour_ops'    => $combined_ops,
            'rate_results'         => $rate_results,
            'evaluated_at'         => gmdate( 'c' ),
        );
    }

    public static function on_save_post( $post_id, $post ) {
        if ( self::$busy || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) { return; }
        if ( ! $post || ! in_array( $post->post_type, array( 'tours-and-activities', 'tour-rates' ), true ) ) { return; }
        if (
            $post->post_type === 'tours-and-activities'
            && isset( $_POST['mad4b_combined_ops_nonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mad4b_combined_ops_nonce'] ) ), 'mad4b_save_combined_ops_' . $post_id )
            && current_user_can( 'edit_post', $post_id )
        ) {
            $allowed_intl = array( '', 'included', 'excluded', 'optional', 'tbd' );
            $intl = isset( $_POST['mad4b_intl_transfer_status'] ) ? sanitize_key( wp_unslash( $_POST['mad4b_intl_transfer_status'] ) ) : '';
            if ( in_array( $intl, $allowed_intl, true ) ) {
                if ( $intl === '' ) { delete_post_meta( $post_id, '_mad4b_intl_transfer_status_v1' ); }
                else { update_post_meta( $post_id, '_mad4b_intl_transfer_status_v1', $intl ); }
            }
            if ( isset( $_POST['mad4b_entry_requirements_checklist'] ) ) {
                $chk = sanitize_textarea_field( wp_unslash( $_POST['mad4b_entry_requirements_checklist'] ) );
                if ( trim( $chk ) === '' ) { delete_post_meta( $post_id, '_mad4b_entry_requirements_checklist_v1' ); }
                else { update_post_meta( $post_id, '_mad4b_entry_requirements_checklist_v1', $chk ); }
            }
        }
        self::$busy = true;
        try {
            $report = self::evaluate_post( $post_id );
            update_post_meta( $post_id, self::AUDIT_META, $report );
            do_action( 'mad4b/tour-architecture-gate/evaluated', $post_id, $report );
        } finally {
            self::$busy = false;
        }
    }

    public static function register_routes() {
        $perm = function() { return current_user_can( 'manage_options' ); };
        register_rest_route( self::REST_NS, '/ops/tour-architecture-policy', array(
            array( 'methods' => 'GET',  'permission_callback' => $perm, 'callback' => function() { return rest_ensure_response( self::get_policy() ); } ),
            array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => function( $req ) {
                $body = $req->get_json_params();
                if ( ! is_array( $body ) || empty( $body['profiles'] ) ) { return new WP_Error( 'invalid_policy', 'profiles array required', array( 'status' => 400 ) ); }
                update_option( self::OPTION_KEY, $body, false );
                return rest_ensure_response( array( 'saved' => true, 'policy' => self::get_policy() ) );
            } ),
        ) );
        register_rest_route( self::REST_NS, '/ops/tour-architecture-policy/evaluate/(?P<id>\d+)', array(
            'methods' => 'GET', 'permission_callback' => $perm,
            'callback' => function( $req ) { return rest_ensure_response( self::evaluate_post( (int) $req['id'] ) ); },
        ) );
        register_rest_route( self::REST_NS, '/ops/tour-architecture-policy/audit', array(
            'methods' => 'GET', 'permission_callback' => $perm,
            'callback' => function( $req ) {
                $limit = max( 1, min( 50, (int) $req->get_param( 'limit' ) ?: 20 ) );
                $ids   = get_posts( array( 'post_type' => 'tours-and-activities', 'post_status' => 'publish', 'posts_per_page' => $limit, 'fields' => 'ids', 'no_found_rows' => true ) );
                $rows  = array();
                foreach ( $ids as $id ) {
                    $ev = self::evaluate_post( $id );
                    $rows[] = array( 'tour_id' => $id, 'title' => $ev['tour_title'], 'profile' => $ev['profile_key'], 'pattern' => $ev['architecture_pattern'], 'ok' => $ev['ok'], 'issues' => count( $ev['issues'] ), 'warnings' => count( $ev['warnings'] ) );
                }
                return rest_ensure_response( array( 'count' => count( $rows ), 'items' => $rows ) );
            },
        ) );
    }

    public static function add_metaboxes() {
        foreach ( array( 'tours-and-activities', 'tour-rates' ) as $screen ) {
            add_meta_box( 'mad4b_arch_policy_gate', 'Architecture Mode & Integrity Gate', array( __CLASS__, 'render_metabox' ), $screen, 'side', 'high' );
        }
    }

    public static function render_metabox( $post ) {
        $ev = self::evaluate_post( $post->ID );
        if ( ! empty( $ev['skipped'] ) ) { echo '<p>No linked parent tour found.</p>'; return; }
        $color = ! empty( $ev['ok'] ) ? '#1e7e34' : '#c0392b';
        echo '<p><strong>Profile:</strong> ' . esc_html( $ev['profile_key'] ) . '</p>';
        echo '<p><strong>Pattern:</strong> <code>' . esc_html( $ev['architecture_pattern'] ) . '</code></p>';
        echo '<p><strong>Monotonicity:</strong> <code>' . esc_html( $ev['monotonicity_family'] ) . '</code></p>';
        echo '<p style="color:' . esc_attr( $color ) . ';font-weight:600;">Status: ' . ( $ev['ok'] ? 'PASS' : 'FAIL (' . count( $ev['issues'] ) . ' issue(s))' ) . '</p>';
        if ( ! empty( $ev['warnings'] ) ) {
            echo '<p style="color:#b7791f;font-weight:600;margin-bottom:4px;">Warnings: ' . count( $ev['warnings'] ) . '</p><ul style="margin:0 0 8px 16px;list-style:disc;color:#b7791f;font-size:12px;">';
            foreach ( $ev['warnings'] as $w ) {
                echo '<li>' . esc_html( $w['message'] ?? $w['code'] ) . '</li>';
            }
            echo '</ul>';
        }
        if ( $post->post_type === 'tours-and-activities' && $ev['profile_key'] === 'combined_tour' ) {
            $intl = (string) get_post_meta( $post->ID, '_mad4b_intl_transfer_status_v1', true );
            $chk  = get_post_meta( $post->ID, '_mad4b_entry_requirements_checklist_v1', true );
            $chk_txt = is_array( $chk ) ? implode( "
", $chk ) : (string) $chk;
            wp_nonce_field( 'mad4b_save_combined_ops_' . $post->ID, 'mad4b_combined_ops_nonce' );
            echo '<div style="border-top:1px solid #dcdcde;padding-top:8px;margin-top:8px;">';
            echo '<p style="margin:0 0 4px;"><strong>International Transfer:</strong></p>';
            echo '<select name="mad4b_intl_transfer_status" style="width:100%;margin-bottom:8px;">';
            foreach ( array( '' => 'Unspecified', 'included' => 'Included in price', 'excluded' => 'Excluded (client arranges)', 'optional' => 'Optional add-on', 'tbd' => 'TBD / quote basis' ) as $k => $lbl ) {
                echo '<option value="' . esc_attr( $k ) . '"' . selected( $intl, $k, false ) . '>' . esc_html( $lbl ) . '</option>';
            }
            echo '</select>';
            echo '<p style="margin:0 0 4px;"><strong>Visa / Entry Checklist:</strong></p>';
            echo '<textarea name="mad4b_entry_requirements_checklist" rows="3" style="width:100%;" placeholder="e.g. Egypt: e-Visa / on arrival&#10;Jordan: Jordan Pass or visa">' . esc_textarea( $chk_txt ) . '</textarea>';
            echo '</div>';
        }
    }
}
MAD4B_Tour_Architecture_Policy_V1::boot();
endif;
