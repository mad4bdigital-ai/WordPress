<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class MAD4B_Gates_Intelligence_V1 {
    const HISTORY_OPTION = 'mad4b_gates_change_history_v1';
    const MAX_HISTORY    = 10;
    const REST_NS        = 'mad4b-pricing/v1';

    public static function boot() {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'transition_post_status', array( __CLASS__, 'on_transition_status' ), 20, 3 );
        add_action( 'admin_notices', array( __CLASS__, 'render_workspace_health_bar' ) );
        foreach ( array( 'mad4b_gates_dimension_matrix_v1', 'mad4b_tour_architecture_policy_v1', 'mad4b_completeness_gate_rules_v1' ) as $opt ) {
            add_action( "update_option_{$opt}", function ( $old_val, $new_val ) use ( $opt ) {
                self::record_snapshot( $opt, $old_val, $new_val );
            }, 10, 2 );
        }
    }
    public static function record_snapshot( $option_key, $old_val, $new_val ) {
        if ( $old_val === $new_val ) { return; }
        $hist = get_option( self::HISTORY_OPTION, array() );
        if ( ! is_array( $hist ) ) { $hist = array(); }
        array_unshift( $hist, array(
            'option'    => $option_key,
            'timestamp' => gmdate( 'c' ),
            'user_id'   => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
            'prev_hash' => hash( 'sha256', wp_json_encode( $old_val ) ),
            'new_hash'  => hash( 'sha256', wp_json_encode( $new_val ) ),
            'previous'  => $old_val,
        ) );
        update_option( self::HISTORY_OPTION, array_slice( $hist, 0, self::MAX_HISTORY ), false );
    }
    public static function get_health() {
        $m = class_exists( 'MAD4B_Gates_Workspace_V1' ) ? MAD4B_Gates_Workspace_V1::get_matrix() : array( 'cpts' => array(), 'taxonomies' => array() );
        $pol = class_exists( 'Mad4b_Tour_Architecture_Policy_V1' ) ? Mad4b_Tour_Architecture_Policy_V1::get_policy() : array( 'profiles' => array() );
        $rules = class_exists( 'MAD4B_Completeness_Gates_V1' ) ? (array) get_option( MAD4B_Completeness_Gates_V1::RULES_OPTION, MAD4B_Completeness_Gates_V1::default_rules() ) : array();
        $hist = get_option( self::HISTORY_OPTION, array() );
        $snap = class_exists( 'MAD4B_Completeness_Gates_V1' ) ? get_option( MAD4B_Completeness_Gates_V1::SNAPSHOT_OPTION ) : null;
        return array(
            'matrix_cpts_enabled'       => count( array_filter( (array) ( $m['cpts'] ?? array() ), function ( $r ) { return ! empty( $r['enabled'] ); } ) ),
            'matrix_taxonomies_enabled' => count( array_filter( (array) ( $m['taxonomies'] ?? array() ), function ( $r ) { return ! empty( $r['enabled'] ); } ) ),
            'arch_policy_version'       => (string) ( $pol['version'] ?? '' ),
            'arch_policy_profiles'      => count( (array) ( $pol['profiles'] ?? array() ) ),
            'arch_policy_customized'    => is_array( get_option( 'mad4b_tour_architecture_policy_v1' ) ),
            'completeness_rules_total'  => count( $rules ),
            'completeness_rules_active' => count( array_filter( $rules, function ( $r ) { return ! empty( $r['enabled'] ); } ) ),
            'completeness_customized'   => is_array( get_option( 'mad4b_completeness_gate_rules_v1' ) ),
            'history_snapshots'         => is_array( $hist ) ? count( $hist ) : 0,
            'last_audit_at'             => is_array( $snap ) ? ( $snap['generated_at'] ?? null ) : null,
        );
    }
    public static function register_routes() {
        register_rest_route( self::REST_NS, '/ops/gates-health', array( 'methods' => 'GET', 'permission_callback' => function () { return current_user_can( 'manage_options' ); }, 'callback' => function () { return rest_ensure_response( self::get_health() ); } ) );
        register_rest_route( self::REST_NS, '/ops/gates-history', array( 'methods' => 'GET', 'permission_callback' => function () { return current_user_can( 'manage_options' ); }, 'callback' => function () {
            $meta = array();
            foreach ( (array) get_option( self::HISTORY_OPTION, array() ) as $i => $h ) {
                $meta[] = array( 'index' => $i, 'option' => $h['option'] ?? '', 'timestamp' => $h['timestamp'] ?? '', 'user_id' => $h['user_id'] ?? 0, 'prev_hash' => $h['prev_hash'] ?? '', 'new_hash' => $h['new_hash'] ?? '' );
            }
            return rest_ensure_response( array( 'count' => count( $meta ), 'entries' => $meta ) );
        } ) );
    }
    public static function on_transition_status( $new_status, $old_status, $post ) {
        if ( ! is_object( $post ) || $new_status !== 'publish' || $old_status === 'publish' || ! class_exists( 'MAD4B_Gates_Workspace_V1' ) ) { return; }
        $cfg = MAD4B_Gates_Workspace_V1::get_matrix()['cpts'][ $post->post_type ] ?? array();
        if ( empty( $cfg['enabled'] ) || empty( $cfg['enforce_on_publish'] ) ) { return; }
        if ( $post->post_type === 'tours-and-activities' && class_exists( 'Mad4b_Tour_Architecture_Policy_V1' ) ) {
            $ev = Mad4b_Tour_Architecture_Policy_V1::evaluate_post( (int) $post->ID );
            update_post_meta( (int) $post->ID, '_mad4b_last_publish_gate_check_v1', array( 'checked_at' => gmdate( 'c' ), 'profile' => $ev['profile_key'] ?? '', 'ok' => ! empty( $ev['ok'] ), 'issues' => $ev['issues'] ?? array(), 'warnings' => $ev['warnings'] ?? array() ) );
        }
    }
    public static function render_workspace_health_bar() {
        if ( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) !== 'mad4b-gates-workspace' || ! current_user_can( 'manage_options' ) ) { return; }
        $h = self::get_health();
        echo '<div class="notice notice-info" style="padding:8px 12px;"><strong>Gates Health:</strong> ' . esc_html( sprintf( 'CPTs: %d enabled | Taxonomies: %d enabled | Profiles: %d (%s) | Rules: %d/%d active | History: %d snapshots', $h['matrix_cpts_enabled'], $h['matrix_taxonomies_enabled'], $h['arch_policy_profiles'], $h['arch_policy_customized'] ? 'customized' : 'defaults', $h['completeness_rules_active'], $h['completeness_rules_total'], $h['history_snapshots'] ) ) . '</div>';
    }
}
MAD4B_Gates_Intelligence_V1::boot();
