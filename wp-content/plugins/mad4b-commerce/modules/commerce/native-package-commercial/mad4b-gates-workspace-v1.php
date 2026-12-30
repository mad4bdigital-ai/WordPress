<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class MAD4B_Gates_Workspace_V1 {
    const MATRIX_OPTION = 'mad4b_gates_dimension_matrix_v1';
    const MENU_SLUG     = 'mad4b-gates-workspace';
    const PARENT_SLUG   = 'mad4b-pricing-workspace';
    const NONCE_ACTION  = 'mad4b_gates_workspace_save';
    const REST_NS       = 'mad4b-pricing/v1';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
        add_action( 'admin_init', array( __CLASS__, 'handle_post_actions' ) );
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'admin_init', array( __CLASS__, 'register_taxonomy_hooks' ), 20 );
        add_action( 'add_meta_boxes', array( __CLASS__, 'register_cpt_metaboxes' ), 25 );
    }
    public static function default_matrix() {
        return array(
            'cpts' => array(
                'tours-and-activities' => array( 'enabled' => true, 'enforce_on_publish' => true, 'show_metabox' => true ),
                'properties'           => array( 'enabled' => true, 'enforce_on_publish' => true, 'show_metabox' => true ),
                'units'                => array( 'enabled' => true, 'enforce_on_publish' => false, 'show_metabox' => true ),
                'tour-rates'           => array( 'enabled' => true, 'enforce_on_publish' => true, 'show_metabox' => true ),
                'property-rates'       => array( 'enabled' => true, 'enforce_on_publish' => false, 'show_metabox' => true ),
            ),
            'taxonomies' => array(
                'destinations'   => array( 'enabled' => true, 'show_term_gate' => true ),
                'tour-types'     => array( 'enabled' => true, 'show_term_gate' => true ),
                'package_levels' => array( 'enabled' => true, 'show_term_gate' => true ),
                'stars'          => array( 'enabled' => true, 'show_term_gate' => true ),
                'property-types' => array( 'enabled' => true, 'show_term_gate' => true ),
                'programs'       => array( 'enabled' => true, 'show_term_gate' => true ),
            ),
        );
    }
    public static function get_matrix() {
        $s = get_option( self::MATRIX_OPTION );
        $d = self::default_matrix();
        if ( ! is_array( $s ) ) { return $d; }
        return array(
            'cpts'       => is_array( $s['cpts'] ?? null ) ? array_merge( $d['cpts'], $s['cpts'] ) : $d['cpts'],
            'taxonomies' => is_array( $s['taxonomies'] ?? null ) ? array_merge( $d['taxonomies'], $s['taxonomies'] ) : $d['taxonomies'],
        );
    }
    public static function register_menu() {
        add_submenu_page( self::PARENT_SLUG, 'Gates & Dimensions Workspace', 'Gates Workspace', 'manage_options', self::MENU_SLUG, array( __CLASS__, 'render_page' ) );
    }
    public static function register_routes() {
        register_rest_route( self::REST_NS, '/ops/gates-dimension-matrix', array(
            array( 'methods' => 'GET', 'permission_callback' => function () { return current_user_can( 'manage_options' ); }, 'callback' => function () { return rest_ensure_response( self::get_matrix() ); } ),
            array( 'methods' => 'POST', 'permission_callback' => function () { return current_user_can( 'manage_options' ); }, 'callback' => function ( $req ) {
                $b = $req->get_json_params();
                if ( ! is_array( $b ) ) { return new WP_Error( 'invalid_matrix', 'JSON object required', array( 'status' => 400 ) ); }
                $cur = self::get_matrix();
                if ( isset( $b['cpts'] ) && is_array( $b['cpts'] ) ) { $cur['cpts'] = $b['cpts']; }
                if ( isset( $b['taxonomies'] ) && is_array( $b['taxonomies'] ) ) { $cur['taxonomies'] = $b['taxonomies']; }
                update_option( self::MATRIX_OPTION, $cur, false );
                return rest_ensure_response( array( 'saved' => true, 'matrix' => $cur ) );
            } ),
        ) );
    }
    public static function register_taxonomy_hooks() {
        foreach ( (array) self::get_matrix()['taxonomies'] as $tax => $cfg ) {
            if ( ! empty( $cfg['enabled'] ) && ! empty( $cfg['show_term_gate'] ) ) {
                add_action( "{$tax}_edit_form_fields", array( __CLASS__, 'render_term_gate_row' ), 20, 2 );
            }
        }
    }
    public static function render_term_gate_row( $term, $tax ) {
        $ws = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=matrix' );
        $rl = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=completeness' );
        echo '<tr class="form-field"><th>MAD4B Gate</th><td><code>' . esc_html( $tax ) . '</code> #' . esc_html( (string) $term->term_id ) . ' (' . esc_html( $term->name ) . ') — <strong>Enabled</strong>. <a href="' . esc_url( $ws ) . '">Matrix</a> | <a href="' . esc_url( $rl ) . '">Rules</a></td></tr>';
    }
    public static function register_cpt_metaboxes() {
        foreach ( (array) self::get_matrix()['cpts'] as $cpt => $cfg ) {
            if ( ! empty( $cfg['enabled'] ) && ! empty( $cfg['show_metabox'] ) && $cpt !== 'tours-and-activities' && post_type_exists( $cpt ) ) {
                add_meta_box( 'mad4b_unified_gate_panel', 'MAD4B Unified Gate Status', array( __CLASS__, 'render_cpt_box' ), $cpt, 'side', 'default' );
            }
        }
    }
    public static function render_cpt_box( $post ) {
        $rules = class_exists( 'MAD4B_Completeness_Gates_V1' ) ? (array) get_option( MAD4B_Completeness_Gates_V1::RULES_OPTION, array() ) : array();
        $m = array_filter( $rules, function ( $r ) use ( $post ) { return ( $r['post_type'] ?? '' ) === $post->post_type && ! empty( $r['enabled'] ); } );
        echo '<p><strong>CPT:</strong> <code>' . esc_html( $post->post_type ) . '</code> | <strong>Active Rules:</strong> ' . esc_html( (string) count( $m ) ) . '</p>';
        echo '<p><a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=completeness' ) ) . '">Manage Gates &amp; Rules</a></p>';
    }
    private static function csv( $s ) { return array_values( array_filter( array_map( 'trim', explode( ',', (string) $s ) ), function ( $v ) { return $v !== ''; } ) ); }
    private static function list_cpts() {
        $skip = array( 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'elementor_library', 'jet-engine', 'jet-smart-filters', 'jet-form-builder' );
        $out = array_filter( get_post_types( array( 'show_ui' => true ), 'objects' ), function ( $o, $s ) use ( $skip ) { return ! in_array( $s, $skip, true ); }, ARRAY_FILTER_USE_BOTH );
        ksort( $out ); return $out;
    }
    private static function list_taxs() {
        $skip = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'elementor_library_type' );
        $out = array_filter( get_taxonomies( array( 'show_ui' => true ), 'objects' ), function ( $o, $s ) use ( $skip ) { return ! in_array( $s, $skip, true ); }, ARRAY_FILTER_USE_BOTH );
        ksort( $out ); return $out;
    }
    public static function handle_post_actions() {
        if ( ! is_admin() || ! isset( $_POST['mad4b_gw_action'] ) || ! current_user_can( 'manage_options' ) ) { return; }
        check_admin_referer( self::NONCE_ACTION );
        $act = sanitize_key( wp_unslash( $_POST['mad4b_gw_action'] ) );
        $tab = 'matrix';
        if ( $act === 'save_matrix' ) {
            $ic = is_array( $_POST['cpts'] ?? null ) ? $_POST['cpts'] : array();
            $it = is_array( $_POST['taxonomies'] ?? null ) ? $_POST['taxonomies'] : array();
            $n = array( 'cpts' => array(), 'taxonomies' => array() );
            foreach ( self::list_cpts() as $s => $o ) { $r = $ic[ $s ] ?? array(); $n['cpts'][ $s ] = array( 'enabled' => ! empty( $r['enabled'] ), 'enforce_on_publish' => ! empty( $r['enforce_on_publish'] ), 'show_metabox' => ! empty( $r['show_metabox'] ) ); }
            foreach ( self::list_taxs() as $s => $o ) { $r = $it[ $s ] ?? array(); $n['taxonomies'][ $s ] = array( 'enabled' => ! empty( $r['enabled'] ), 'show_term_gate' => ! empty( $r['show_term_gate'] ) ); }
            update_option( self::MATRIX_OPTION, $n, false );
        } elseif ( $act === 'save_arch_profile' && class_exists( 'Mad4b_Tour_Architecture_Policy_V1' ) ) {
            $tab = 'arch_policy'; $k = sanitize_key( wp_unslash( $_POST['profile_key'] ?? '' ) );
            if ( $k !== '' ) {
                $pol = Mad4b_Tour_Architecture_Policy_V1::get_policy();
                $p = array( 'label' => sanitize_text_field( wp_unslash( $_POST['label'] ?? $k ) ), 'architecture_pattern' => sanitize_key( wp_unslash( $_POST['architecture_pattern'] ?? 'layered_rate_stages' ) ), 'monotonicity_family' => sanitize_key( wp_unslash( $_POST['monotonicity_family'] ?? 'room_occupancy' ) ), 'tour_modes' => self::csv( wp_unslash( $_POST['tour_modes'] ?? '' ) ), 'tour_type_slugs' => self::csv( wp_unslash( $_POST['tour_type_slugs'] ?? '' ) ), 'required_rate_meta' => self::csv( wp_unslash( $_POST['required_rate_meta'] ?? '' ) ), 'forbidden_rate_meta' => self::csv( wp_unslash( $_POST['forbidden_rate_meta'] ?? '' ) ), 'requires_tour_rates' => ! empty( $_POST['requires_tour_rates'] ) );
                $ext = sanitize_key( wp_unslash( $_POST['extends'] ?? '' ) ); if ( $ext !== '' ) { $p['extends'] = $ext; }
                $mc = (int) ( $_POST['min_distinct_countries'] ?? 0 ); if ( $mc > 0 ) { $p['min_distinct_countries'] = $mc; $p['require_country_property_coverage'] = ! empty( $_POST['require_country_property_coverage'] ); }
                $pol['profiles'][ $k ] = $p; update_option( Mad4b_Tour_Architecture_Policy_V1::OPTION_KEY, $pol, false );
            }
        } elseif ( $act === 'delete_arch_profile' && class_exists( 'Mad4b_Tour_Architecture_Policy_V1' ) ) {
            $tab = 'arch_policy'; $k = sanitize_key( wp_unslash( $_POST['profile_key'] ?? '' ) );
            $pol = get_option( Mad4b_Tour_Architecture_Policy_V1::OPTION_KEY );
            if ( is_array( $pol ) && isset( $pol['profiles'][ $k ] ) ) { unset( $pol['profiles'][ $k ] ); update_option( Mad4b_Tour_Architecture_Policy_V1::OPTION_KEY, $pol, false ); }
        } elseif ( $act === 'save_completeness_rule' && class_exists( 'MAD4B_Completeness_Gates_V1' ) ) {
            $tab = 'completeness'; $rid = sanitize_key( wp_unslash( $_POST['rule_id'] ?? '' ) );
            $cond = json_decode( (string) wp_unslash( $_POST['condition_json'] ?? '{}' ), true );
            $req  = json_decode( (string) wp_unslash( $_POST['required_json'] ?? '[]' ), true );
            if ( $rid !== '' && is_array( $cond ) && is_array( $req ) ) {
                $rules = get_option( MAD4B_Completeness_Gates_V1::RULES_OPTION ); if ( ! is_array( $rules ) ) { $rules = MAD4B_Completeness_Gates_V1::default_rules(); }
                $nr = array( 'id' => $rid, 'label' => sanitize_text_field( wp_unslash( $_POST['label'] ?? $rid ) ), 'post_type' => sanitize_key( wp_unslash( $_POST['post_type'] ?? 'tours-and-activities' ) ), 'severity' => sanitize_text_field( wp_unslash( $_POST['severity'] ?? 'P1' ) ), 'enabled' => ! empty( $_POST['enabled'] ), 'condition' => $cond, 'required' => $req );
                $found = false; foreach ( $rules as $i => $r ) { if ( ( $r['id'] ?? '' ) === $rid ) { $rules[ $i ] = $nr; $found = true; break; } }
                if ( ! $found ) { $rules[] = $nr; }
                update_option( MAD4B_Completeness_Gates_V1::RULES_OPTION, array_values( $rules ), false );
            }
        } elseif ( $act === 'delete_completeness_rule' && class_exists( 'MAD4B_Completeness_Gates_V1' ) ) {
            $tab = 'completeness'; $rid = sanitize_key( wp_unslash( $_POST['rule_id'] ?? '' ) );
            $rules = get_option( MAD4B_Completeness_Gates_V1::RULES_OPTION );
            if ( is_array( $rules ) ) { update_option( MAD4B_Completeness_Gates_V1::RULES_OPTION, array_values( array_filter( $rules, function ( $r ) use ( $rid ) { return ( $r['id'] ?? '' ) !== $rid; } ) ), false ); }
        }
        wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'tab' => $tab, 'saved' => '1' ), admin_url( 'admin.php' ) ) ); exit;
    }
    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Forbidden' ); }
        $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'matrix' ) );
        $tabs = array( 'matrix' => 'CPT & Taxonomy Matrix', 'arch_policy' => 'Architecture Policy CRUD', 'completeness' => 'Completeness Gate Rules CRUD', 'audit' => 'Live Audit' );
        echo '<div class="wrap"><h1>MAD4B Unified Gates &amp; Dimensions Workspace</h1>';
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=mad4b-pricing-workspace' ) ) . '">Pricing Workspace</a> &nbsp;|&nbsp; <a href="' . esc_url( admin_url( 'options-general.php?page=mad4b-completeness-gates' ) ) . '">Completeness Audit</a></p>';
        if ( ! empty( $_GET['saved'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>'; }
        echo '<h2 class="nav-tab-wrapper">';
        foreach ( $tabs as $tk => $tl ) { echo '<a class="nav-tab' . ( $tab === $tk ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $tk ) ) . '">' . esc_html( $tl ) . '</a>'; }
        echo '</h2>';
        if ( $tab === 'matrix' ) { self::tab_matrix(); }
        elseif ( $tab === 'arch_policy' ) { self::tab_arch(); }
        elseif ( $tab === 'completeness' ) { self::tab_rules(); }
        else { self::tab_audit(); }
        echo '</div>';
    }
    private static function tab_matrix() {
        $m = self::get_matrix();
        echo '<form method="post">'; wp_nonce_field( self::NONCE_ACTION );
        echo '<input type="hidden" name="mad4b_gw_action" value="save_matrix">';
        echo '<h3>1. Post Types (CPTs) Matrix</h3><table class="widefat striped"><thead><tr><th>CPT</th><th>Slug</th><th>Enabled</th><th>Enforce on Publish</th><th>Show Metabox</th></tr></thead><tbody>';
        foreach ( self::list_cpts() as $s => $o ) { $c = $m['cpts'][ $s ] ?? array(); echo '<tr><td>' . esc_html( $o->labels->name ?? $s ) . '</td><td><code>' . esc_html( $s ) . '</code></td><td><input type="checkbox" name="cpts[' . esc_attr( $s ) . '][enabled]" value="1" ' . checked( ! empty( $c['enabled'] ), true, false ) . '></td><td><input type="checkbox" name="cpts[' . esc_attr( $s ) . '][enforce_on_publish]" value="1" ' . checked( ! empty( $c['enforce_on_publish'] ), true, false ) . '></td><td><input type="checkbox" name="cpts[' . esc_attr( $s ) . '][show_metabox]" value="1" ' . checked( ! empty( $c['show_metabox'] ), true, false ) . '></td></tr>'; }
        echo '</tbody></table><h3 style="margin-top:20px;">2. Taxonomies Matrix</h3><table class="widefat striped"><thead><tr><th>Taxonomy</th><th>Slug</th><th>Enabled</th><th>Show Term Gate Panel</th></tr></thead><tbody>';
        foreach ( self::list_taxs() as $s => $o ) { $c = $m['taxonomies'][ $s ] ?? array(); echo '<tr><td>' . esc_html( $o->labels->name ?? $s ) . '</td><td><code>' . esc_html( $s ) . '</code></td><td><input type="checkbox" name="taxonomies[' . esc_attr( $s ) . '][enabled]" value="1" ' . checked( ! empty( $c['enabled'] ), true, false ) . '></td><td><input type="checkbox" name="taxonomies[' . esc_attr( $s ) . '][show_term_gate]" value="1" ' . checked( ! empty( $c['show_term_gate'] ), true, false ) . '></td></tr>'; }
        echo '</tbody></table>'; submit_button( 'Save Dimensions Matrix' ); echo '</form>';
    }
    private static function tab_arch() {
        $pol = class_exists( 'Mad4b_Tour_Architecture_Policy_V1' ) ? Mad4b_Tour_Architecture_Policy_V1::get_policy() : array( 'profiles' => array() );
        echo '<h3>Architecture Profiles (<code>mad4b_tour_architecture_policy_v1</code>)</h3>';
        foreach ( (array) ( $pol['profiles'] ?? array() ) as $k => $p ) {
            echo '<details style="background:#fff;border:1px solid #c3c4c7;padding:10px 14px;margin-bottom:8px;"><summary><strong>' . esc_html( $k ) . '</strong> — ' . esc_html( $p['label'] ?? '' ) . '</summary>';
            echo '<form method="post" style="margin-top:8px;">'; wp_nonce_field( self::NONCE_ACTION );
            echo '<input type="hidden" name="mad4b_gw_action" value="save_arch_profile"><input type="hidden" name="profile_key" value="' . esc_attr( $k ) . '">';
            echo '<p>Label: <input class="regular-text" name="label" value="' . esc_attr( $p['label'] ?? '' ) . '"> Extends: <input name="extends" value="' . esc_attr( $p['extends'] ?? '' ) . '"></p>';
            echo '<p>Pattern: <input name="architecture_pattern" value="' . esc_attr( $p['architecture_pattern'] ?? '' ) . '"> Family: <input name="monotonicity_family" value="' . esc_attr( $p['monotonicity_family'] ?? '' ) . '"></p>';
            echo '<p>tour_modes: <input class="large-text" name="tour_modes" value="' . esc_attr( implode( ', ', (array) ( $p['tour_modes'] ?? array() ) ) ) . '"></p>';
            echo '<p>tour_type_slugs: <input class="large-text" name="tour_type_slugs" value="' . esc_attr( implode( ', ', (array) ( $p['tour_type_slugs'] ?? array() ) ) ) . '"></p>';
            echo '<p>required_rate_meta: <input class="large-text" name="required_rate_meta" value="' . esc_attr( implode( ', ', (array) ( $p['required_rate_meta'] ?? array() ) ) ) . '"></p>';
            echo '<p>forbidden_rate_meta: <input class="large-text" name="forbidden_rate_meta" value="' . esc_attr( implode( ', ', (array) ( $p['forbidden_rate_meta'] ?? array() ) ) ) . '"></p>';
            echo '<p><label><input type="checkbox" name="requires_tour_rates" value="1" ' . checked( ! empty( $p['requires_tour_rates'] ), true, false ) . '> requires_tour_rates</label> | Min countries: <input type="number" name="min_distinct_countries" style="width:65px;" value="' . esc_attr( (string) ( $p['min_distinct_countries'] ?? 0 ) ) . '"> | <label><input type="checkbox" name="require_country_property_coverage" value="1" ' . checked( ! empty( $p['require_country_property_coverage'] ), true, false ) . '> require_country_property_coverage</label></p>';
            submit_button( 'Save Profile', 'primary', 'submit', false ); echo '</form>';
            echo '<form method="post" style="margin-top:6px;">'; wp_nonce_field( self::NONCE_ACTION ); echo '<input type="hidden" name="mad4b_gw_action" value="delete_arch_profile"><input type="hidden" name="profile_key" value="' . esc_attr( $k ) . '"><button class="button-link-delete" type="submit">Delete Custom Override</button></form></details>';
        }
        echo '<h3>Add Profile</h3><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:10px;">'; wp_nonce_field( self::NONCE_ACTION );
        echo '<input type="hidden" name="mad4b_gw_action" value="save_arch_profile"><p><input name="profile_key" placeholder="profile_key" required> <input name="label" placeholder="Label" required> <input name="extends" placeholder="extends"> <input name="tour_modes" placeholder="tour_modes CSV"></p>';
        submit_button( 'Add Profile' ); echo '</form>';
    }
    private static function tab_rules() {
        $rules = class_exists( 'MAD4B_Completeness_Gates_V1' ) ? (array) get_option( MAD4B_Completeness_Gates_V1::RULES_OPTION, MAD4B_Completeness_Gates_V1::default_rules() ) : array();
        echo '<h3>Completeness Rules (<code>mad4b_completeness_gate_rules_v1</code>)</h3>';
        foreach ( $rules as $r ) {
            $rid = (string) ( $r['id'] ?? '' );
            echo '<details style="background:#fff;border:1px solid #c3c4c7;padding:10px 14px;margin-bottom:8px;"><summary><strong>' . esc_html( $rid ) . '</strong> — ' . esc_html( $r['label'] ?? '' ) . ' (<code>' . esc_html( $r['post_type'] ?? '' ) . '</code>)</summary>';
            echo '<form method="post" style="margin-top:8px;">'; wp_nonce_field( self::NONCE_ACTION );
            echo '<input type="hidden" name="mad4b_gw_action" value="save_completeness_rule"><input type="hidden" name="rule_id" value="' . esc_attr( $rid ) . '">';
            echo '<p>Label: <input class="regular-text" name="label" value="' . esc_attr( $r['label'] ?? '' ) . '"> CPT: <input name="post_type" value="' . esc_attr( $r['post_type'] ?? '' ) . '"> Severity: <input name="severity" style="width:60px;" value="' . esc_attr( $r['severity'] ?? 'P1' ) . '"> <label><input type="checkbox" name="enabled" value="1" ' . checked( ! empty( $r['enabled'] ), true, false ) . '> Enabled</label></p>';
            echo '<p>Condition JSON:<br><textarea class="large-text code" rows="3" name="condition_json">' . esc_textarea( wp_json_encode( $r['condition'] ?? new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</textarea></p>';
            echo '<p>Required JSON:<br><textarea class="large-text code" rows="3" name="required_json">' . esc_textarea( wp_json_encode( $r['required'] ?? array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</textarea></p>';
            submit_button( 'Save Rule', 'primary', 'submit', false ); echo '</form>';
            echo '<form method="post" style="margin-top:6px;">'; wp_nonce_field( self::NONCE_ACTION ); echo '<input type="hidden" name="mad4b_gw_action" value="delete_completeness_rule"><input type="hidden" name="rule_id" value="' . esc_attr( $rid ) . '"><button class="button-link-delete" type="submit">Delete Rule</button></form></details>';
        }
        echo '<h3>Add Rule</h3><form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:10px;">'; wp_nonce_field( self::NONCE_ACTION );
        echo '<input type="hidden" name="mad4b_gw_action" value="save_completeness_rule"><p><input name="rule_id" placeholder="rule_id" required> <input name="label" placeholder="Label" required> <input name="post_type" value="tours-and-activities"> <input name="severity" value="P1" style="width:55px;"> <label><input type="checkbox" name="enabled" value="1" checked> Enabled</label></p>';
        echo '<p><textarea class="large-text code" rows="2" name="condition_json">{"type":"taxonomy_any","taxonomy":"tour-types","slugs":["packages"]}</textarea></p>';
        echo '<p><textarea class="large-text code" rows="2" name="required_json">[{"type":"taxonomy","key":"destinations","label":"Destinations","min_count":1}]</textarea></p>';
        submit_button( 'Add Rule' ); echo '</form>';
    }
    private static function tab_audit() {
        $snap = class_exists( 'MAD4B_Completeness_Gates_V1' ) ? get_option( MAD4B_Completeness_Gates_V1::SNAPSHOT_OPTION ) : null;
        echo '<h3>Live Audit</h3><p><a class="button button-primary" href="' . esc_url( admin_url( 'options-general.php?page=mad4b-completeness-gates&refresh=1' ) ) . '">Refresh Full Audit</a></p>';
        echo is_array( $snap ) ? '<pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;max-height:360px;overflow:auto;">' . esc_html( wp_json_encode( $snap['summary'] ?? $snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre>' : '<p>No snapshot yet.</p>';
    }
}
MAD4B_Gates_Workspace_V1::boot();
