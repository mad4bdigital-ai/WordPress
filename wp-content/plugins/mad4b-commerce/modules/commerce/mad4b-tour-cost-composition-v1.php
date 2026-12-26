<?php
/**
 * Multi-layer Tour Cost Composition Engine (Global -> Dimensions -> Policy -> Post Override).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Tour_Cost_Composition_V1', false ) ) {
    final class MAD4B_Tour_Cost_Composition_V1 {
        const POST_TYPE          = 'tours-and-activities';
        const OPTION_KEY         = 'mad4b_tour_cost_composition_v1';
        const META_MODE          = 'tour_cost_composition_mode';
        const META_INCLUDED      = 'tour_cost_included_components';
        const META_BASELINE_TERM = 'tour_cost_baseline_vehicle_term_id';
        const META_BASELINE_COST = 'tour_cost_baseline_transport_cost';
        const META_NOTE          = 'tour_cost_composition_note';
        const META_SOURCE_OVR    = 'tour_price_source_override';
        const META_CHARM_OVR     = 'tour_charm_pricing_override';
        const NONCE_SAVE         = 'mad4b_tour_cost_composition_save';
        const NONCE_REFRESH      = 'mad4b_tour_cost_registry_refresh';
        const NONCE_METABOX      = 'mad4b_tour_cost_composition_metabox';

        public static function modes(): array {
            return array(
                'bundled_inclusive'           => 'Bundled Inclusive (base includes default components; block duplicates)',
                'base_plus_components'        => 'Base + Components (add non-included component costs)',
                'base_plus_optional_upgrades' => 'Base + Optional Upgrades (add upgrade delta above baseline)',
                'components_only'             => 'Components Only (ignore tour_start_cost; defer to component/rate authority)',
            );
        }
        public static function component_catalog(): array {
            return array( 'transfer' => 'Transport / Transfers', 'tickets' => 'Entrance Tickets', 'guide' => 'Tour Guide', 'meals' => 'Meals / Lunch', 'hotel' => 'Accommodation / Hotel' );
        }
        public static function defaults(): array {
            return array(
                'schema'                      => 'mad4b.tour-cost-composition.v1',
                'default_mode'                => 'bundled_inclusive',
                'default_included_components' => array( 'transfer', 'tickets', 'guide' ),
                'double_count_guard'          => 'strict_block',
                'transport_upgrade_policy'    => 'delta_above_baseline',
                'single_margin_owner'         => true,
                'fallback_policy'             => 'next_valid_chain',
                'tour_rates_visibility_link'  => 'sync_disable_when_hidden',
                'cost_based_mode_enabled'     => true,
                'start_price_fallback_enabled'=> true,
                'allow_per_tour_source_override' => true,
                'dynamic_cost_weight'         => 80,
                'tour_rates_weight_override'  => '',
                'cost_vs_rate_tie_break'      => 'tour_rates',
                'rate_vs_cost_guard'          => 'smart_tiered_guard',
                'min_floor_margin_percent'    => 12,
                'sale_respect_min_floor'      => true,
                'floor_recovery_target'       => 'min_floor_price',
                'charm_pricing_enabled'       => false,
                'charm_pricing_mode'          => 'tier_aware',
                'charm_respect_min_floor'     => true,
                'charm_egp_step'              => 50,
                'charm_custom_rules'          => array(),
                'charm_preview_samples'       => '40,70,80,100,113,250,500,1000,2386',
                'dimension_rules'             => array(
                    'tour_mode:activity'       => array( 'mode' => 'base_plus_optional_upgrades', 'included_components' => array( 'transfer', 'tickets', 'guide' ) ),
                    'tour_mode:package'        => array( 'mode' => 'base_plus_components', 'included_components' => array() ),
                    'tour_mode:combined'       => array( 'mode' => 'base_plus_components', 'included_components' => array() ),
                    'tour_type:day-tours'      => array( 'mode' => 'base_plus_optional_upgrades', 'included_components' => array( 'transfer', 'tickets', 'guide' ) ),
                    'tour_type:half-day'       => array( 'mode' => 'bundled_inclusive', 'included_components' => array( 'transfer', 'tickets', 'guide' ) ),
                    'tour_type:packages'       => array( 'mode' => 'base_plus_components', 'included_components' => array() ),
                    'tour_type:combined-tours' => array( 'mode' => 'base_plus_components', 'included_components' => array() ),
                ),
            );
        }
        public static function boot() {
            add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
            add_action( 'admin_notices', array( __CLASS__, 'render_mode_admin_notices' ) );
            add_action( 'admin_footer', array( __CLASS__, 'render_post_edit_field_governance' ) );
            add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
            add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta_box' ) );
            add_action( 'admin_post_mad4b_tour_cost_composition_save', array( __CLASS__, 'handle_admin_save' ) );
            add_action( 'admin_post_mad4b_tour_cost_registry_refresh', array( __CLASS__, 'handle_registry_refresh' ) );
            add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
            if ( defined( 'WP_CLI' ) && WP_CLI ) { WP_CLI::add_command( 'mad4b-tour-composition', array( __CLASS__, 'wp_cli_command' ) ); }
        }
        public static function manageable(): bool { return current_user_can( 'manage_options' ); }
        public static function get_settings(): array {
            $saved = get_option( self::OPTION_KEY, array() );
            $def   = self::defaults();
            if ( ! is_array( $saved ) || empty( $saved ) ) { return $def; }
            $out = array_merge( $def, $saved );
            if ( ! isset( $out['dimension_rules'] ) || ! is_array( $out['dimension_rules'] ) ) { $out['dimension_rules'] = $def['dimension_rules']; }
            return $out;
        }
        public static function sanitize_components( $raw ): array {
            $allowed = array_keys( self::component_catalog() );
            $out = array();
            foreach ( (array) $raw as $c ) { $c = sanitize_key( (string) $c ); if ( in_array( $c, $allowed, true ) ) { $out[] = $c; } }
            return array_values( array_unique( $out ) );
        }
        public static function resolve_effective_config( int $tour_id ): array {
            $cfg = self::get_settings(); $modes = self::modes();
            $mode = isset( $modes[ $cfg['default_mode'] ?? '' ] ) ? (string) $cfg['default_mode'] : 'bundled_inclusive';
            $included = self::sanitize_components( $cfg['default_included_components'] ?? array() );
            $layer = 'global'; $matched = 'global_default';
            $dim_rules = is_array( $cfg['dimension_rules'] ?? null ) ? $cfg['dimension_rules'] : array();
            $tour_mode = strtolower( trim( (string) get_post_meta( $tour_id, 'tour_mode', true ) ) );
            if ( '' !== $tour_mode && isset( $dim_rules[ 'tour_mode:' . $tour_mode ] ) && is_array( $dim_rules[ 'tour_mode:' . $tour_mode ] ) ) {
                $r = $dim_rules[ 'tour_mode:' . $tour_mode ];
                if ( ! empty( $r['mode'] ) && isset( $modes[ $r['mode'] ] ) ) {
                    $mode = (string) $r['mode']; $included = self::sanitize_components( $r['included_components'] ?? $included );
                    $layer = 'dimension:tour_mode'; $matched = 'tour_mode:' . $tour_mode;
                }
            }
            $terms = wp_get_object_terms( $tour_id, 'tour-types', array( 'fields' => 'slugs' ) );
            if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
                foreach ( $terms as $slug ) {
                    $k = 'tour_type:' . sanitize_title( (string) $slug );
                    if ( isset( $dim_rules[ $k ] ) && is_array( $dim_rules[ $k ] ) && ! empty( $dim_rules[ $k ]['mode'] ) && isset( $modes[ $dim_rules[ $k ]['mode'] ] ) ) {
                        $mode = (string) $dim_rules[ $k ]['mode']; $included = self::sanitize_components( $dim_rules[ $k ]['included_components'] ?? $included );
                        $layer = 'dimension:tour_type'; $matched = $k; break;
                    }
                }
            }
            $post_mode = trim( (string) get_post_meta( $tour_id, self::META_MODE, true ) );
            if ( '' !== $post_mode && 'inherit' !== $post_mode && isset( $modes[ $post_mode ] ) ) {
                $mode = $post_mode; $layer = 'post_override'; $matched = 'post:' . $tour_id;
            }
            $post_inc = get_post_meta( $tour_id, self::META_INCLUDED, true );
            if ( is_array( $post_inc ) ) { $included = self::sanitize_components( $post_inc ); }
            $baseline_term_id = (int) get_post_meta( $tour_id, self::META_BASELINE_TERM, true );
            $raw_base_cost = get_post_meta( $tour_id, self::META_BASELINE_COST, true );
            $baseline_cost = ( is_numeric( $raw_base_cost ) && (float) $raw_base_cost >= 0 ) ? round( (float) $raw_base_cost, 2 ) : null;
            if ( null === $baseline_cost && $baseline_term_id > 0 ) {
                $egp = get_term_meta( $baseline_term_id, 'mad4b_vehicle_cost_base_egp', true );
                if ( is_numeric( $egp ) && (float) $egp > 0 && function_exists( 'pricing_currency_convert' ) ) {
                    $conv = pricing_currency_convert( (float) $egp, 'EGP', 'USD' );
                    if ( null !== $conv ) { $baseline_cost = round( (float) $conv, 2 ); }
                }
            }
            $has_linked_transport = (
                '1' === (string) get_post_meta( $tour_id, 'tour_vehicles_transport_status', true ) ||
                '1' === (string) get_post_meta( $tour_id, 'tour_train_transport_status', true ) ||
                '1' === (string) get_post_meta( $tour_id, 'tour_air_transport_status', true )
            );
            return array(
                'mode' => $mode, 'source_layer' => $layer, 'matched_rule' => $matched, 'included_components' => $included,
                'double_count_guard' => (string) ( $cfg['double_count_guard'] ?? 'strict_block' ),
                'transport_upgrade_policy' => (string) ( $cfg['transport_upgrade_policy'] ?? 'delta_above_baseline' ),
                'single_margin_owner' => ! empty( $cfg['single_margin_owner'] ),
                'baseline_vehicle_term_id' => $baseline_term_id, 'baseline_transport_cost' => $baseline_cost,
                'has_linked_transport' => $has_linked_transport,
            );
        }
        public static function compose_cost( int $tour_id, float $base_cost, string $currency = 'USD', array $selected_components = array() ): array {
            $eff = self::resolve_effective_config( $tour_id );
            $mode = $eff['mode']; $included = $eff['included_components']; $guard = $eff['double_count_guard'];
            $warnings = array(); $delta = 0.0; $applied = array(); $blocked = array();
            if ( 'components_only' === $mode ) {
                return array( 'delegate_to_components' => true, 'mode' => $mode, 'source_layer' => $eff['source_layer'], 'matched_rule' => $eff['matched_rule'], 'base_cost' => round( $base_cost, 2 ), 'components_delta' => 0.0, 'final_cost' => null, 'currency' => $currency, 'included_components' => $included, 'applied_components' => array(), 'blocked_components' => array(), 'warnings' => array( 'mode_components_only' ) );
            }
            if ( 'bundled_inclusive' === $mode ) {
                if ( $eff['has_linked_transport'] && in_array( 'transfer', $included, true ) ) { $warnings[] = 'double_count_guarded:linked_transport'; }
                foreach ( $selected_components as $k => $v ) {
                    $k = sanitize_key( (string) $k ); $amt = is_numeric( $v ) ? round( (float) $v, 2 ) : 0.0;
                    if ( $amt <= 0 ) { continue; }
                    if ( 'strict_block' === $guard ) { $blocked[ $k ] = $amt; $warnings[] = 'blocked_under_bundled:' . $k; }
                    else { $delta += $amt; $applied[ $k ] = $amt; $warnings[] = 'warn_bundled_plus:' . $k; }
                }
            } elseif ( 'base_plus_components' === $mode ) {
                foreach ( $selected_components as $k => $v ) {
                    $k = sanitize_key( (string) $k ); $amt = is_numeric( $v ) ? round( (float) $v, 2 ) : 0.0;
                    if ( $amt <= 0 ) { continue; }
                    if ( in_array( $k, $included, true ) && 'strict_block' === $guard ) { $blocked[ $k ] = $amt; $warnings[] = 'double_count_blocked:' . $k; continue; }
                    $delta += $amt; $applied[ $k ] = $amt;
                }
            } elseif ( 'base_plus_optional_upgrades' === $mode ) {
                $baseline = null !== $eff['baseline_transport_cost'] ? (float) $eff['baseline_transport_cost'] : 0.0;
                foreach ( $selected_components as $k => $v ) {
                    $k = sanitize_key( (string) $k ); $amt = is_numeric( $v ) ? round( (float) $v, 2 ) : 0.0;
                    if ( $amt <= 0 ) { continue; }
                    if ( 'transfer' === $k && in_array( 'transfer', $included, true ) ) {
                        if ( 'delta_above_baseline' === $eff['transport_upgrade_policy'] ) {
                            $upg = max( 0.0, round( $amt - $baseline, 2 ) );
                            if ( null === $eff['baseline_transport_cost'] ) { $warnings[] = 'baseline_transport_cost_unset'; }
                            if ( $upg > 0 ) { $delta += $upg; $applied['transfer_upgrade_delta'] = $upg; }
                        } else { $delta += $amt; $applied['transfer_selected'] = $amt; }
                    } elseif ( in_array( $k, $included, true ) && 'strict_block' === $guard ) { $blocked[ $k ] = $amt; $warnings[] = 'double_count_blocked:' . $k; }
                    else { $delta += $amt; $applied[ $k ] = $amt; }
                }
            }
            return array(
                'delegate_to_components' => false, 'mode' => $mode, 'source_layer' => $eff['source_layer'], 'matched_rule' => $eff['matched_rule'],
                'base_cost' => round( $base_cost, 2 ), 'components_delta' => round( $delta, 2 ), 'final_cost' => round( $base_cost + $delta, 2 ),
                'currency' => $currency, 'included_components' => $included, 'baseline_transport_cost' => $eff['baseline_transport_cost'],
                'applied_components' => $applied, 'blocked_components' => $blocked, 'single_margin_owner' => $eff['single_margin_owner'], 'warnings' => $warnings,
            );
        }
        public static function is_tour_rates_section_visible(): bool {
            $raw = get_option( 'display_tours_pricing_section', null );
            if ( null === $raw || '' === $raw ) { return true; }
            if ( is_bool( $raw ) ) { return $raw; }
            $norm = strtolower( trim( (string) $raw ) );
            if ( in_array( $norm, array( '0', 'false', 'off', 'no' ), true ) ) { return false; }
            return true;
        }
        public static function resolve_mode_governance( int $tour_id = 0 ): array {
            $cfg = self::get_settings();
            $sec_visible = self::is_tour_rates_section_visible();
            $allowed_links = array( 'sync_disable_when_hidden', 'independent', 'force_disabled' );
            $link = in_array( $cfg['tour_rates_visibility_link'] ?? '', $allowed_links, true )
                ? (string) $cfg['tour_rates_visibility_link'] : 'sync_disable_when_hidden';
            $cost_enabled = ! isset( $cfg['cost_based_mode_enabled'] ) || ! empty( $cfg['cost_based_mode_enabled'] );
            $fb_policy_allows = ( (string) ( $cfg['fallback_policy'] ?? 'next_valid_chain' ) ) !== 'strict_no_simple_fallback';
            $start_enabled = ( ! isset( $cfg['start_price_fallback_enabled'] ) || ! empty( $cfg['start_price_fallback_enabled'] ) ) && $fb_policy_allows;
            $override_allowed = ! isset( $cfg['allow_per_tour_source_override'] ) || ! empty( $cfg['allow_per_tour_source_override'] );

            $reasons = array();
            if ( 'force_disabled' === $link ) {
                $tour_rates_enabled = false;
                $reasons[] = 'tour_rates_forced_disabled_by_company_policy';
            } elseif ( 'sync_disable_when_hidden' === $link && ! $sec_visible ) {
                $tour_rates_enabled = false;
                $reasons[] = 'tour_rates_disabled_by_hidden_section_toggle';
            } else {
                $tour_rates_enabled = true;
                $reasons[] = $sec_visible ? 'tour_rates_enabled_section_visible' : 'tour_rates_enabled_independent_of_visibility';
            }
            if ( ! $cost_enabled ) { $reasons[] = 'cost_based_disabled_by_company_policy'; }
            if ( ! $start_enabled ) {
                $reasons[] = ! $fb_policy_allows ? 'start_price_disabled_by_strict_fallback_policy' : 'start_price_disabled_by_company_policy';
            }

            $post_ovr = $tour_id > 0 ? trim( (string) get_post_meta( $tour_id, self::META_SOURCE_OVR, true ) ) : '';
            if ( '' === $post_ovr ) { $post_ovr = 'inherit'; }
            if ( 'inherit' !== $post_ovr ) {
                if ( ! $override_allowed ) {
                    $reasons[] = 'per_tour_override_blocked_by_company_policy';
                } elseif ( 'force_tour_rates_on' === $post_ovr ) {
                    $tour_rates_enabled = true;
                    $reasons[] = 'tour_rates_enabled_by_governed_tour_override';
                } elseif ( 'force_tour_rates_off' === $post_ovr ) {
                    $tour_rates_enabled = false;
                    $reasons[] = 'tour_rates_disabled_by_governed_tour_override';
                }
            }

            $chain = array();
            if ( $tour_rates_enabled ) { $chain[] = 'tour_rates'; }
            if ( $cost_enabled ) { $chain[] = 'cost_based'; }
            if ( $start_enabled ) { $chain[] = 'start_price'; }

            return array(
                'tour_rates_section_visible'   => $sec_visible,
                'tour_rates_visibility_link'   => $link,
                'tour_rates_enabled'           => $tour_rates_enabled,
                'cost_based_enabled'           => $cost_enabled,
                'start_price_fallback_enabled' => $start_enabled,
                'override_allowed'             => $override_allowed,
                'tour_override'                => $post_ovr,
                'effective_chain'              => $chain,
                'reasons'                      => $reasons,
            );
        }
        public static function render_governance_banner( int $tour_id = 0, bool $compact = false ): void {
            $g = self::resolve_mode_governance( $tour_id );
            $pill = static function( bool $on, string $on_lbl = 'ON', string $off_lbl = 'OFF' ): string {
                return $on
                    ? '<span style="padding:1px 7px;border-radius:10px;background:#d1fae5;color:#065f46;font-weight:600;font-size:11px;">' . esc_html( $on_lbl ) . '</span>'
                    : '<span style="padding:1px 7px;border-radius:10px;background:#fee2e2;color:#991b1b;font-weight:600;font-size:11px;">' . esc_html( $off_lbl ) . '</span>';
            };
            $chain = ! empty( $g['effective_chain'] ) ? implode( ' &rarr; ', $g['effective_chain'] ) : 'none (unavailable)';
            $comp_url = admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=mad4b-tour-cost-composition' );
            $jet_url  = admin_url( 'admin.php?page=calculate-booking-price' );
            $style = $compact
                ? 'background:#f6f7f7;border:1px solid #dcdcde;border-left:3px solid #2271b1;padding:8px 10px;margin:8px 0 10px;font-size:12px;line-height:1.6;'
                : 'background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:10px 14px;margin:10px 0 14px;font-size:12.5px;line-height:1.6;';
            echo '<div style="' . $style . '">';
            echo '<strong>Pricing Mode Governance</strong> &nbsp;|&nbsp; JetEngine <code>display_tours_pricing_section</code>: ' . $pill( (bool) $g['tour_rates_section_visible'], 'VISIBLE', 'HIDDEN' );
            echo ' &nbsp;|&nbsp; Tour Rates: ' . $pill( (bool) $g['tour_rates_enabled'] );
            echo ' &nbsp;|&nbsp; Cost-Based: ' . $pill( (bool) $g['cost_based_enabled'] );
            echo ' &nbsp;|&nbsp; Start Price Fallback: ' . $pill( (bool) $g['start_price_fallback_enabled'] );
            echo ' &nbsp;|&nbsp; Per-Tour Override: ' . $pill( (bool) $g['override_allowed'], 'ALLOWED', 'LOCKED' );
            echo '<br/>Link Policy: <code>' . esc_html( (string) $g['tour_rates_visibility_link'] ) . '</code> &nbsp;|&nbsp; Effective Chain: <code>' . esc_html( $chain ) . '</code>';
            if ( $tour_id > 0 && 'inherit' !== $g['tour_override'] ) {
                echo ' &nbsp;|&nbsp; Tour Override: <code>' . esc_html( (string) $g['tour_override'] ) . '</code>';
            }
            if ( ! $compact ) {
                echo ' &nbsp;|&nbsp; <a href="' . esc_url( $comp_url ) . '">Edit Governance</a> &middot; <a href="' . esc_url( $jet_url ) . '">JetEngine Toggle</a>';
            }
            echo '</div>';
        }
        public static function mode_field_groups(): array {
            return array(
                'tour_rates' => array(
                    'label'  => 'Tour Rates',
                    'fields' => array( 'tour_rates_status', 'tour_rates_display_style', 'tour_queried_rates', 'tour_related_rate_plans' ),
                ),
                'cost_based' => array(
                    'label'  => 'Cost-Based',
                    'fields' => array( 'tour_start_cost', 'tour_cost_currency', 'tour_cost_basis', 'tour_cost_source_sheet_id', 'tour_cost_source_gid', 'tour_cost_source_tab_name', 'tour_cost_source_row_start', 'tour_cost_source_price_col', 'tour_cost_source_currency_col', 'tour_cost_source_basis_col', 'tour_cost_source_row_hash', 'tour_cost_last_synced_at', 'tour_cost_sync_status', 'tour_cost_composition_mode', 'tour_cost_included_components', 'tour_cost_baseline_vehicle_term_id', 'tour_cost_baseline_transport_cost' ),
                ),
                'start_price' => array(
                    'label'  => 'Start Price Fallback',
                    'fields' => array( 'start_price', 'egyptians_start_price', 'tour_price_unit', 'tour_base_currency' ),
                ),
            );
        }
        public static function render_mode_admin_notices(): void {
            if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) { return; }
            $screen = get_current_screen();
            if ( ! $screen ) { return; }
            $is_tr = ( 'tour-rates' === ( $screen->post_type ?? '' ) ) || ( 'tour-rates_page_mad4b-rate-generation' === ( $screen->id ?? '' ) );
            if ( ! $is_tr ) { return; }
            $gov = self::resolve_mode_governance( 0 );
            if ( ! empty( $gov['tour_rates_enabled'] ) ) { return; }
            $why = ! empty( $gov['reasons'] ) ? implode( ', ', $gov['reasons'] ) : 'disabled_by_policy';
            $comp_url = admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=mad4b-tour-cost-composition' );
            $jet_url  = admin_url( 'admin.php?page=calculate-booking-price' );
            $chain    = ! empty( $gov['effective_chain'] ) ? implode( ' &rarr; ', $gov['effective_chain'] ) : 'none (unavailable)';
            echo '<div class="notice notice-warning"><p><strong>MAD4B Pricing Governance:</strong> <code>Tour Rates</code> pricing mode is currently <strong>OFF</strong> globally (<code>' . esc_html( $why ) . '</code>). Active fallback chain: <code>' . esc_html( $chain ) . '</code>. Records remain preserved for reactivation. <a href="' . esc_url( $comp_url ) . '">Edit Governance</a> &middot; <a href="' . esc_url( $jet_url ) . '">JetEngine Toggle</a></p></div>';
        }
        public static function render_post_edit_field_governance(): void {
            if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) { return; }
            $screen = get_current_screen();
            if ( ! $screen || self::POST_TYPE !== ( $screen->post_type ?? '' ) || 'post' !== ( $screen->base ?? '' ) ) { return; }
            global $post;
            $tid = ( $post && isset( $post->ID ) ) ? (int) $post->ID : 0;
            $gov = self::resolve_mode_governance( $tid );
            $payload = wp_json_encode( array(
                'groups' => self::mode_field_groups(),
                'state'  => array(
                    'tour_rates'  => (bool) $gov['tour_rates_enabled'],
                    'cost_based'  => (bool) $gov['cost_based_enabled'],
                    'start_price' => (bool) $gov['start_price_fallback_enabled'],
                ),
                'base_tour_rates'  => ( 'force_disabled' === $gov['tour_rates_visibility_link'] ) ? false : ( ( 'sync_disable_when_hidden' === $gov['tour_rates_visibility_link'] ) ? (bool) $gov['tour_rates_section_visible'] : true ),
                'override_allowed' => (bool) $gov['override_allowed'],
            ) );
            echo '<script>(function(){var cfg=' . $payload . ';if(!cfg||!cfg.groups)return;function findWrap(el){return el.closest(".cx-control,.cx-ui-kit__control,.acf-field,tr")||el.parentElement;}function applyState(state){Object.keys(cfg.groups).forEach(function(mode){var active=!!state[mode];var g=cfg.groups[mode];(g.fields||[]).forEach(function(fn){var els=document.querySelectorAll("[name=""+fn+""],[name=""+fn+"[]"],[data-field-name=""+fn+""]");var seen=[];els.forEach(function(el){var w=findWrap(el);if(!w||seen.indexOf(w)!==-1)return;seen.push(w);w.setAttribute("data-mad4b-mode",mode);w.setAttribute("data-mad4b-mode-state",active?"active":"inactive");w.style.opacity=active?"":"0.55";w.style.transition="opacity .15s ease";var lbl=w.querySelector(".cx-control__name,th label,th,label")||w;var old=lbl.querySelector(".mad4b-mode-pill");if(old)old.remove();var sp=document.createElement("span");sp.className="mad4b-mode-pill";sp.textContent=active?(g.label+" ON"):(g.label+" OFF");sp.style.cssText="display:inline-block;margin-left:6px;padding:1px 6px;border-radius:9px;font-size:10px;font-weight:600;vertical-align:middle;"+(active?"background:#d1fae5;color:#065f46;":"background:#fee2e2;color:#991b1b;");lbl.appendChild(sp);});});});}function run(){applyState(cfg.state);var sel=document.querySelector("select[name="tour_price_source_override"]");if(sel&&cfg.override_allowed&&!sel.dataset.mad4bBound){sel.dataset.mad4bBound="1";sel.addEventListener("change",function(){var v=sel.value;var next={tour_rates:cfg.base_tour_rates,cost_based:cfg.state.cost_based,start_price:cfg.state.start_price};if(v==="force_tour_rates_on")next.tour_rates=true;if(v==="force_tour_rates_off")next.tour_rates=false;applyState(next);});}}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",function(){setTimeout(run,250);});}else{setTimeout(run,250);}})();</script>';
        }
        public static function resolve_source_weights( int $tour_id ): array {
            $cfg = self::get_settings();
            $mode = (string) get_post_meta( $tour_id, 'tour_mode', true );
            $base_rate_w = 100; $base_direct_w = 50;
            if ( function_exists( 'shared_product_price_source_policy' ) ) {
                $sp = shared_product_price_source_policy( $mode );
                if ( ! is_wp_error( $sp ) && is_array( $sp ) ) {
                    $base_rate_w   = (int) ( $sp['rate_weight'] ?? 100 );
                    $base_direct_w = (int) ( $sp['direct_weight'] ?? 50 );
                }
            }
            $raw_ro = $cfg['tour_rates_weight_override'] ?? '';
            $rate_w = ( '' !== (string) $raw_ro && is_numeric( $raw_ro ) ) ? max( 0, min( 100, (int) $raw_ro ) ) : $base_rate_w;
            $cost_w = max( 0, min( 100, (int) ( $cfg['dynamic_cost_weight'] ?? 80 ) ) );
            $tie    = in_array( $cfg['cost_vs_rate_tie_break'] ?? '', array( 'tour_rates', 'dynamic_cost', 'higher_price' ), true ) ? (string) $cfg['cost_vs_rate_tie_break'] : 'tour_rates';
            $guard  = in_array( $cfg['rate_vs_cost_guard'] ?? '', array( 'smart_tiered_guard', 'allow_rate_with_warning', 'enforce_cost_floor', 'prefer_dynamic_cost' ), true ) ? (string) $cfg['rate_vs_cost_guard'] : 'smart_tiered_guard';
            $allow_ovr = ! isset( $cfg['allow_per_tour_source_override'] ) || ! empty( $cfg['allow_per_tour_source_override'] );
            $post_ovr = trim( (string) get_post_meta( $tour_id, self::META_SOURCE_OVR, true ) );
            if ( $allow_ovr && in_array( $post_ovr, array( 'prefer_tour_rates', 'prefer_dynamic_cost', 'enforce_cost_floor' ), true ) ) {
                $guard = $post_ovr;
            }
            return array(
                'tour_rates_weight'   => $rate_w,
                'dynamic_cost_weight' => $cost_w,
                'simple_direct_weight'=> $base_direct_w,
                'tie_break'           => $tie,
                'guard'               => $guard,
                'min_floor_margin'    => max( 0, min( 60, (int) ( $cfg['min_floor_margin_percent'] ?? 12 ) ) ),
                'sale_respect_floor'  => ! empty( $cfg['sale_respect_min_floor'] ),
                'recovery_target'     => in_array( $cfg['floor_recovery_target'] ?? '', array( 'min_floor_price', 'target_margin_price' ), true ) ? (string) $cfg['floor_recovery_target'] : 'min_floor_price',
                'post_override'       => $post_ovr ?: 'inherit',
            );
        }
        public static function resolve_source_priority( int $tour_id, ?array $rate_res, ?array $dyn_res ): ?array {
            $has_rate = is_array( $rate_res ) && ( $rate_res['status'] ?? '' ) === 'available';
            $has_dyn  = is_array( $dyn_res ) && ( $dyn_res['status'] ?? '' ) === 'available';
            if ( ! $has_rate && ! $has_dyn ) { return null; }
            if ( $has_rate && ! $has_dyn ) { return $rate_res; }
            if ( ! $has_rate && $has_dyn ) { return $dyn_res; }
            $w = self::resolve_source_weights( $tour_id );
            $rate_amt = (float) ( $rate_res['best']['final'] ?? 0 );
            $dyn_amt  = (float) ( $dyn_res['best']['final'] ?? 0 );
            $diff     = round( $rate_amt - $dyn_amt, 2 );
            $winner   = 'tour_rates';
            $reason   = 'weight';
            if ( 'prefer_dynamic_cost' === $w['guard'] ) {
                $winner = 'dynamic_cost'; $reason = 'guard_prefer_dynamic_cost';
            } elseif ( 'prefer_tour_rates' === $w['guard'] ) {
                $winner = 'tour_rates'; $reason = 'post_override_prefer_tour_rates';
            } elseif ( $w['dynamic_cost_weight'] > $w['tour_rates_weight'] ) {
                $winner = 'dynamic_cost'; $reason = 'dynamic_cost_weight_higher';
            } elseif ( $w['dynamic_cost_weight'] === $w['tour_rates_weight'] ) {
                if ( 'dynamic_cost' === $w['tie_break'] ) { $winner = 'dynamic_cost'; $reason = 'tie_break_dynamic_cost'; }
                elseif ( 'higher_price' === $w['tie_break'] && $dyn_amt > $rate_amt ) { $winner = 'dynamic_cost'; $reason = 'tie_break_higher_price'; }
                else { $winner = 'tour_rates'; $reason = 'tie_break_tour_rates'; }
            }
            $raw_cost_val   = (float) ( $dyn_res['best']['cost'] ?? 0 );
            $cost_currency  = strtoupper( (string) ( $dyn_res['best']['cost_currency'] ?? ( $dyn_res['best']['source_currency'] ?? '' ) ) );
            $target_cur     = strtoupper( (string) ( $dyn_res['currency'] ?? ( $rate_res['currency'] ?? '' ) ) );
            $base_cost_val  = 0.0;
            if ( $raw_cost_val > 0 ) {
                if ( '' !== $cost_currency && '' !== $target_cur && $cost_currency !== $target_cur ) {
                    if ( function_exists( 'pricing_currency_convert' ) ) {
                        $conv_cost = pricing_currency_convert( $raw_cost_val, $cost_currency, $target_cur );
                        $base_cost_val = ( null !== $conv_cost ) ? (float) $conv_cost : 0.0;
                    }
                } else {
                    $base_cost_val = $raw_cost_val;
                }
            }
            $implied_margin = ( $rate_amt > 0 && $base_cost_val > 0 ) ? round( ( ( $rate_amt - $base_cost_val ) / $rate_amt ) * 100, 2 ) : null;
            $target_margin  = (float) ( $dyn_res['best']['profit_policy']['percent'] ?? 20 );
            $min_floor_pct  = (float) $w['min_floor_margin'];
            $rate_id        = (int) ( $rate_res['best']['rate_id'] ?? 0 );
            $is_on_sale     = $rate_id > 0 && '1' === (string) get_post_meta( $rate_id, 'is_on_sale', true );
            $min_floor_price = ( $base_cost_val > 0 && $min_floor_pct < 99 ) ? (float) round( $base_cost_val / ( 1 - $min_floor_pct / 100 ), 0 ) : $dyn_amt;

            $zone = 'healthy';
            if ( null !== $implied_margin ) {
                if ( $implied_margin < $min_floor_pct ) { $zone = 'hard_breach'; }
                elseif ( $implied_margin < $target_margin ) { $zone = 'soft_tolerance'; }
            } elseif ( $rate_amt < $dyn_amt ) {
                $zone = 'soft_tolerance';
            }

            $margin_warning = ( 'tour_rates' === $winner && 'healthy' !== $zone );
            $recovery_price = null;
            if ( 'tour_rates' === $winner && 'enforce_cost_floor' === $w['guard'] && $rate_amt < $dyn_amt ) {
                $winner = 'dynamic_cost'; $reason = 'margin_floor_enforced'; $margin_warning = false;
            } elseif ( 'tour_rates' === $winner && 'smart_tiered_guard' === $w['guard'] && 'hard_breach' === $zone ) {
                if ( $is_on_sale && $w['sale_respect_floor'] && $implied_margin >= 0 ) {
                    $reason = 'sale_allowed_above_cost'; $margin_warning = true;
                } else {
                    $winner = 'dynamic_cost';
                    $margin_warning = false;
                    if ( 'min_floor_price' === $w['recovery_target'] && $min_floor_price > 0 && $min_floor_price < $dyn_amt ) {
                        $recovery_price = $min_floor_price;
                        $reason = 'smart_guard_min_floor_recovery';
                    } else {
                        $reason = 'smart_guard_target_margin_recovery';
                    }
                }
            }
            $chosen = ( 'dynamic_cost' === $winner ) ? $dyn_res : $rate_res;
            if ( null !== $recovery_price && 'dynamic_cost' === $winner ) {
                $chosen['best']['regular'] = $recovery_price;
                $chosen['best']['final']   = $recovery_price;
            }
            $alt = ( 'dynamic_cost' === $winner ) ? $rate_res : $dyn_res;
            $chosen['priority_resolution'] = array(
                'winner'           => $winner,
                'reason'           => $reason,
                'zone'             => $zone,
                'implied_margin'   => $implied_margin,
                'target_margin'    => $target_margin,
                'min_floor_margin' => $min_floor_pct,
                'min_floor_price'  => $min_floor_price,
                'is_on_sale'       => $is_on_sale,
                'weights'          => $w,
                'rate_final'       => $rate_amt,
                'dynamic_final'    => $dyn_amt,
                'rate_minus_dyn'   => $diff,
                'margin_warning'   => $margin_warning,
                'alt_source'       => (string) ( $alt['source'] ?? '' ),
            );
            return $chosen;
        }
        public static function sanitize_custom_charm_rules( $raw ): array {
            if ( ! is_array( $raw ) ) { return array(); }
            $out = array(); $res = array( 'nearest_int', 'charm_9', 'charm_7', 'tier_aware', 'prestige_round', 'inherit', 'off' );
            foreach ( $raw as $row ) {
                if ( ! is_array( $row ) ) { continue; }
                $slug = sanitize_key( (string) ( $row['slug'] ?? '' ) );
                if ( '' === $slug || in_array( $slug, $res, true ) ) { continue; }
                $label = sanitize_text_field( (string) ( $row['label'] ?? $slug ) );
                $step = max( 5, min( 10000, (int) ( $row['step'] ?? 10 ) ) );
                $end = max( 0, min( $step - 1, (int) ( $row['ending'] ?? 0 ) ) );
                $mt = in_array( $row['mode_type'] ?? 'ending', array( 'ending', 'multiple' ), true ) ? (string) $row['mode_type'] : 'ending';
                $cur = strtoupper( preg_replace( '/[^A-Z]/', '', (string) ( $row['currency'] ?? 'ALL' ) ) );
                if ( '' === $cur ) { $cur = 'ALL'; }
                $out[ $slug ] = array( 'slug' => $slug, 'label' => '' !== $label ? $label : $slug, 'mode_type' => $mt, 'step' => $step, 'ending' => $end, 'currency' => $cur, 'min_amount' => max( 0, (float) ( $row['min_amount'] ?? 0 ) ), 'max_amount' => max( 0, (float) ( $row['max_amount'] ?? 0 ) ), 'enabled' => ! isset( $row['enabled'] ) || ! empty( $row['enabled'] ) );
            }
            return $out;
        }
        public static function charm_modes(): array {
            $modes = array(
                'nearest_int'    => 'Nearest Integer (OFF rounding, e.g. 80 / 100 / 2,235)',
                'charm_9'        => 'Charm 9 (e.g. 79 / 99 / 109 / 2,239)',
                'charm_7'        => 'Charm 7 (e.g. 77 / 97 / 117 / 2,237)',
                'tier_aware'     => 'Tier-Aware Smart (9 for USD/EUR/GBP; step-10 for EGP)',
                'prestige_round' => 'Prestige Round (5 / 10 / EGP step for luxury)',
            );
            $cfg = self::get_settings();
            foreach ( self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() ) as $slug => $r ) {
                if ( empty( $r['enabled'] ) ) { continue; }
                $d = ( 'multiple' === $r['mode_type'] ) ? 'x' . $r['step'] : 'end ' . $r['ending'] . '/' . $r['step'];
                $modes[ $slug ] = $r['label'] . ' [Custom: ' . $d . ', ' . $r['currency'] . ']';
            }
            if ( function_exists( 'apply_filters' ) ) {
                $f = apply_filters( 'mad4b_charm_pricing_modes', $modes );
                if ( is_array( $f ) && ! empty( $f ) ) { $modes = $f; }
            }
            return $modes;
        }
        public static function effective_charm_mode( int $tour_id = 0 ): string {
            $modes = self::charm_modes();
            if ( $tour_id > 0 ) {
                $ovr = sanitize_key( (string) get_post_meta( $tour_id, self::META_CHARM_OVR, true ) );
                if ( 'off' === $ovr ) { return 'nearest_int'; }
                if ( '' !== $ovr && 'inherit' !== $ovr && isset( $modes[ $ovr ] ) ) { return $ovr; }
            }
            $cfg = self::get_settings();
            if ( empty( $cfg['charm_pricing_enabled'] ) ) { return 'nearest_int'; }
            $gm = sanitize_key( (string) ( $cfg['charm_pricing_mode'] ?? 'tier_aware' ) );
            return isset( $modes[ $gm ] ) ? $gm : 'nearest_int';
        }
        public static function apply_charm_pricing( float $amount, string $currency = 'USD', float $min_floor = 0.0, int $tour_id = 0, ?string $force_mode = null ): array {
            $cur = strtoupper( trim( $currency ) ); $modes = self::charm_modes();
            $mode = ( null !== $force_mode && '' !== $force_mode && isset( $modes[ $force_mode ] ) ) ? $force_mode : self::effective_charm_mode( $tour_id );
            $cfg = self::get_settings(); $rf = ! empty( $cfg['charm_respect_min_floor'] ); $egp_step = max( 10, (int) ( $cfg['charm_egp_step'] ?? 50 ) ); $bumped = false;
            if ( $amount <= 0 || 'nearest_int' === $mode ) {
                return array( 'amount' => (float) round( $amount, 0 ), 'raw' => $amount, 'mode' => $mode, 'bumped_for_floor' => false, 'min_floor' => $min_floor, 'currency' => $cur );
            }
            $is_egp = ( 'EGP' === $cur ); $cand = (float) round( $amount, 0 );
            if ( 'charm_9' === $mode || 'charm_7' === $mode ) {
                $digit = ( 'charm_7' === $mode ) ? 7 : 9; $high = floor( $amount / 10 ) * 10 + $digit;
                if ( $high < $amount - 5 ) { $high += 10; }
                $low = $high - 10; $cand = ( $low > 0 && abs( $amount - $low ) <= abs( $high - $amount ) ) ? $low : $high;
                if ( $rf && $min_floor > 0 && $cand < $min_floor ) { while ( $cand < $min_floor ) { $cand += 10; } $bumped = true; }
            } elseif ( 'tier_aware' === $mode ) {
                $step = $is_egp ? $egp_step : 10; $end = $is_egp ? ( $step - 10 ) : 9;
                $high = floor( $amount / $step ) * $step + $end; $low = $high - $step;
                $cand = ( $low > 0 && abs( $amount - $low ) <= abs( $high - $amount ) ) ? $low : $high;
                if ( $rf && $min_floor > 0 && $cand < $min_floor ) { while ( $cand < $min_floor ) { $cand += $step; } $bumped = true; }
            } elseif ( 'prestige_round' === $mode ) {
                $step = $is_egp ? $egp_step : ( $amount < 500 ? 5 : 10 );
                $cand = max( (float) $step, (float) ( round( $amount / $step ) * $step ) );
                if ( $rf && $min_floor > 0 && $cand < $min_floor ) { $cand = (float) ( ceil( $min_floor / $step ) * $step ); $bumped = true; }
            } else {
                $custom = self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() ); $done = false;
                if ( isset( $custom[ $mode ] ) && ! empty( $custom[ $mode ]['enabled'] ) ) {
                    $r = $custom[ $mode ];
                    if ( ( 'ALL' === $r['currency'] || $r['currency'] === $cur ) && ( $r['min_amount'] <= 0 || $amount >= $r['min_amount'] ) && ( $r['max_amount'] <= 0 || $amount <= $r['max_amount'] ) ) {
                        $step = max( 5, (int) $r['step'] );
                        if ( 'multiple' === $r['mode_type'] ) {
                            $cand = max( (float) $step, (float) ( round( $amount / $step ) * $step ) );
                            if ( $rf && $min_floor > 0 && $cand < $min_floor ) { $cand = (float) ( ceil( $min_floor / $step ) * $step ); $bumped = true; }
                        } else {
                            $end = max( 0, min( $step - 1, (int) $r['ending'] ) ); $high = floor( $amount / $step ) * $step + $end;
                            if ( $high < $amount - ( $step / 2 ) ) { $high += $step; }
                            $low = $high - $step; $cand = ( $low > 0 && abs( $amount - $low ) <= abs( $high - $amount ) ) ? $low : $high;
                            if ( $rf && $min_floor > 0 && $cand < $min_floor ) { while ( $cand < $min_floor ) { $cand += $step; } $bumped = true; }
                        }
                        $done = true;
                    }
                }
                if ( ! $done && function_exists( 'apply_filters' ) ) {
                    $ext = apply_filters( 'mad4b_charm_pricing_apply_custom', null, $amount, $mode, array( 'currency' => $cur, 'min_floor' => $min_floor, 'respect_floor' => $rf, 'tour_id' => $tour_id, 'egp_step' => $egp_step ) );
                    if ( is_numeric( $ext ) && (float) $ext > 0 ) {
                        $cand = (float) round( (float) $ext, 0 );
                        if ( $rf && $min_floor > 0 && $cand < $min_floor ) { $cand = (float) ceil( $min_floor ); $bumped = true; }
                    }
                }
            }
            return array( 'amount' => (float) round( $cand, 0 ), 'raw' => $amount, 'mode' => $mode, 'bumped_for_floor' => $bumped, 'min_floor' => $min_floor, 'currency' => $cur );
        }
        public static function apply_charm_pricing_to_result( int $tour_id, ?array $res ): ?array {
            if ( ! is_array( $res ) || ( $res['status'] ?? '' ) !== 'available' || ! isset( $res['best']['final'] ) ) {
                return $res;
            }
            $mode = self::effective_charm_mode( $tour_id );
            if ( 'nearest_int' === $mode ) {
                return $res;
            }
            $cur       = strtoupper( (string) ( $res['currency'] ?? ( $res['best']['currency'] ?? 'USD' ) ) );
            $final_raw = (float) $res['best']['final'];
            $reg_raw   = isset( $res['best']['regular'] ) ? (float) $res['best']['regular'] : $final_raw;
            $min_floor = 0.0;
            if ( isset( $res['priority_resolution']['min_floor_price'] ) && (float) $res['priority_resolution']['min_floor_price'] > 0 ) {
                $min_floor = (float) $res['priority_resolution']['min_floor_price'];
            } elseif ( isset( $res['best']['cost'] ) && (float) $res['best']['cost'] > 0 ) {
                $cfg       = self::get_settings();
                $floor_pct = (float) ( $cfg['min_floor_margin_percent'] ?? 12 );
                $cost_raw  = (float) $res['best']['cost'];
                $cost_cur  = strtoupper( (string) ( $res['best']['cost_currency'] ?? ( $res['best']['source_currency'] ?? $cur ) ) );
                $cost_in_cur = $cost_raw;
                if ( '' !== $cost_cur && $cost_cur !== $cur && function_exists( 'pricing_currency_convert' ) ) {
                    $cv = pricing_currency_convert( $cost_raw, $cost_cur, $cur );
                    $cost_in_cur = ( null !== $cv ) ? (float) $cv : 0.0;
                }
                if ( $cost_in_cur > 0 && $floor_pct < 99 ) {
                    $min_floor = (float) round( $cost_in_cur / ( 1 - $floor_pct / 100 ), 0 );
                }
            }
            $charm = self::apply_charm_pricing( $final_raw, $cur, $min_floor, $tour_id );
            $res['best']['final'] = $charm['amount'];
            if ( abs( $reg_raw - $final_raw ) < 0.01 || $reg_raw < $charm['amount'] ) {
                $res['best']['regular'] = $charm['amount'];
            }
            $res['best']['charm_pricing'] = $charm;
            return $res;
        }
        public static function audit_cost_source_registry(): array {
            $raw = get_option( 'mad4b_cost_source_registry_v1', array() );
            $stale = array(); $valid = array(); $errors = array();
            if ( ! is_array( $raw ) || ! class_exists( 'MAD4B_Cost_Source_Registry_V1', false ) ) {
                return array( 'valid_count' => 0, 'stale_count' => 0, 'error_count' => 0, 'stale' => array(), 'errors' => array() );
            }
            foreach ( $raw as $k => $entry ) {
                if ( ! is_array( $entry ) ) { continue; }
                $v = MAD4B_Cost_Source_Registry_V1::validate( $entry );
                if ( is_wp_error( $v ) ) {
                    $code = $v->get_error_code();
                    $item = array( 'key' => (string) $k, 'slug' => (string) ( $entry['slug'] ?? '' ), 'field' => (string) ( $entry['amount_field'] ?? '' ), 'code' => $code );
                    if ( 'cost_schema_changed_refresh_mapping' === $code ) { $stale[] = $item; } else { $errors[] = $item; }
                } else { $valid[] = (string) $k; }
            }
            return array( 'valid_count' => count( $valid ), 'stale_count' => count( $stale ), 'error_count' => count( $errors ), 'stale' => $stale, 'errors' => $errors );
        }
        public static function refresh_stale_cost_mappings(): array {
            $raw = get_option( 'mad4b_cost_source_registry_v1', array() );
            if ( ! is_array( $raw ) || ! class_exists( 'MAD4B_Cost_Source_Registry_V1', false ) ) { return array( 'refreshed' => 0, 'failed' => 0, 'details' => array() ); }
            $refreshed = 0; $failed = 0; $details = array(); $changed = false;
            foreach ( $raw as $k => $entry ) {
                if ( ! is_array( $entry ) ) { continue; }
                $v = MAD4B_Cost_Source_Registry_V1::validate( $entry );
                if ( ! is_wp_error( $v ) || 'cost_schema_changed_refresh_mapping' !== $v->get_error_code() ) { continue; }
                $schema = MAD4B_Cost_Source_Registry_V1::schema( (string) ( $entry['kind'] ?? '' ), (string) ( $entry['slug'] ?? '' ) );
                if ( is_wp_error( $schema ) || empty( $schema['schema_fingerprint'] ) ) { $failed++; $details[] = array( 'key' => $k, 'status' => 'schema_error' ); continue; }
                $candidate = $entry;
                $candidate['schema_fingerprint'] = (string) $schema['schema_fingerprint'];
                $recheck = MAD4B_Cost_Source_Registry_V1::validate( $candidate );
                if ( is_wp_error( $recheck ) ) { $failed++; $details[] = array( 'key' => $k, 'status' => 'recheck_failed', 'code' => $recheck->get_error_code() ); continue; }
                $raw[ $k ] = $candidate; $changed = true; $refreshed++;
                $details[] = array( 'key' => $k, 'status' => 'refreshed', 'new_fingerprint' => $candidate['schema_fingerprint'] );
            }
            if ( $changed ) { update_option( 'mad4b_cost_source_registry_v1', $raw, false ); }
            return array( 'refreshed' => $refreshed, 'failed' => $failed, 'details' => $details );
        }
        public static function charm_status_payload(): array {
            $cfg = self::get_settings();
            $modes = self::charm_modes();
            $cps = (string) ( $cfg['charm_preview_samples'] ?? '40,70,80,100,113,250,500,1000,2386' );
            $sv = array_values( array_filter( array_map( 'floatval', preg_split( '/[\s,;]+/', $cps ) ), function( $v ) { return $v > 0; } ) );
            if ( empty( $sv ) ) { $sv = array( 40, 70, 80, 100, 113, 250, 500, 1000, 2386 ); }
            $matrix = array();
            $rows = array(); foreach ( $sv as $v ) { $rows[] = array( $v, 'USD' ); } $rows[] = array( 4970.0, 'EGP' );
            foreach ( $rows as $mr ) {
                $r = array( 'raw' => $mr[0], 'currency' => $mr[1], 'values' => array() );
                foreach ( $modes as $mk => $ml ) { $r['values'][ $mk ] = self::apply_charm_pricing( $mr[0], $mr[1], 0.0, 0, $mk )['amount']; }
                $matrix[] = $r;
            }
            return array(
                'enabled'           => ! empty( $cfg['charm_pricing_enabled'] ),
                'mode'              => (string) ( $cfg['charm_pricing_mode'] ?? 'tier_aware' ),
                'egp_step'          => (int) ( $cfg['charm_egp_step'] ?? 50 ),
                'respect_min_floor' => ! empty( $cfg['charm_respect_min_floor'] ),
                'preview_samples'   => $cps,
                'custom_rules'      => self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() ),
                'modes'             => $modes,
                'matrix'            => $matrix,
            );
        }
        public static function apply_charm_settings_patch( array $params, bool $dry_run = false ): array {
            $before = self::get_settings();
            $after  = $before;
            if ( array_key_exists( 'enabled', $params ) ) { $after['charm_pricing_enabled'] = (bool) $params['enabled']; }
            if ( array_key_exists( 'respect_min_floor', $params ) ) { $after['charm_respect_min_floor'] = (bool) $params['respect_min_floor']; }
            if ( array_key_exists( 'egp_step', $params ) && is_numeric( $params['egp_step'] ) ) { $after['charm_egp_step'] = max( 10, min( 500, (int) $params['egp_step'] ) ); }
            if ( array_key_exists( 'preview_samples', $params ) ) {
                $rs = sanitize_text_field( (string) $params['preview_samples'] );
                if ( '' !== trim( $rs ) ) { $after['charm_preview_samples'] = $rs; }
            }
            if ( array_key_exists( 'custom_rules', $params ) && is_array( $params['custom_rules'] ) ) {
                $after['charm_custom_rules'] = self::sanitize_custom_charm_rules( $params['custom_rules'] );
            }
            if ( array_key_exists( 'mode', $params ) ) {
                $cm = sanitize_key( (string) $params['mode'] );
                $allowed = array_merge( array( 'nearest_int' => '', 'charm_9' => '', 'charm_7' => '', 'tier_aware' => '', 'prestige_round' => '' ), self::sanitize_custom_charm_rules( $after['charm_custom_rules'] ?? array() ) );
                if ( ! isset( $allowed[ $cm ] ) ) {
                    return array( 'ok' => false, 'error' => 'Invalid charm mode: ' . $cm, 'allowed_modes' => array_keys( $allowed ) );
                }
                $after['charm_pricing_mode'] = $cm;
            }
            if ( ! $dry_run ) {
                update_option( self::OPTION_KEY, $after, false );
                if ( function_exists( 'do_action' ) ) { do_action( 'mad4b_pricing_settings_updated', 'charm', $after, $before ); }
            }
            return array(
                'ok'      => true,
                'dry_run' => $dry_run,
                'before'  => array( 'enabled' => ! empty( $before['charm_pricing_enabled'] ), 'mode' => (string) ( $before['charm_pricing_mode'] ?? 'tier_aware' ), 'egp_step' => (int) ( $before['charm_egp_step'] ?? 50 ), 'respect_min_floor' => ! empty( $before['charm_respect_min_floor'] ) ),
                'after'   => array( 'enabled' => ! empty( $after['charm_pricing_enabled'] ), 'mode' => (string) ( $after['charm_pricing_mode'] ?? 'tier_aware' ), 'egp_step' => (int) ( $after['charm_egp_step'] ?? 50 ), 'respect_min_floor' => ! empty( $after['charm_respect_min_floor'] ) ),
                'custom_rules_count' => count( self::sanitize_custom_charm_rules( $after['charm_custom_rules'] ?? array() ) ),
            );
        }
        public static function register_rest_routes() {
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-composition/audit', array(
                'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() { return array( 'settings' => self::get_settings(), 'registry' => self::audit_cost_source_registry() ); },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-composition/resolve', array(
                'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function( $req ) {
                    $pid = (int) $req->get_param( 'post_id' );
                    if ( $pid <= 0 || self::POST_TYPE !== get_post_type( $pid ) ) { return new WP_Error( 'invalid_tour', 'Invalid tour post_id.', array( 'status' => 400 ) ); }
                    $sel = array(); $tc = $req->get_param( 'transport_cost' );
                    if ( is_numeric( $tc ) && (float) $tc > 0 ) { $sel['transfer'] = (float) $tc; }
                    $mapped = function_exists( 'mad4b_tour_cost_mapped_selling_price_v1' ) ? mad4b_tour_cost_mapped_selling_price_v1( $pid, null, $sel ) : null;
                    return array( 'post_id' => $pid, 'title' => get_the_title( $pid ), 'legacy_start' => get_post_meta( $pid, 'start_price', true ), 'tour_start_cost' => get_post_meta( $pid, 'tour_start_cost', true ), 'effective_config' => self::resolve_effective_config( $pid ), 'mapped_selling' => $mapped );
                },
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-composition/charm', array(
                array(
                    'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'manageable' ),
                    'callback' => function() { return self::charm_status_payload(); },
                ),
                array(
                    'methods' => array( 'POST', 'PATCH' ), 'permission_callback' => array( __CLASS__, 'manageable' ),
                    'callback' => function( $req ) {
                        $body = $req->get_json_params(); if ( ! is_array( $body ) ) { $body = $req->get_params(); }
                        $res = self::apply_charm_settings_patch( $body, ! empty( $body['dry_run'] ) );
                        if ( empty( $res['ok'] ) ) { return new WP_Error( 'invalid_charm_patch', (string) ( $res['error'] ?? 'Invalid input' ), array( 'status' => 400, 'details' => $res ) ); }
                        return $res;
                    },
                ),
            ) );
            register_rest_route( 'mad4b-pricing/v1', '/tour-cost-composition/refresh-mappings', array(
                'methods' => 'POST', 'permission_callback' => array( __CLASS__, 'manageable' ),
                'callback' => function() { return self::refresh_stale_cost_mappings(); },
            ) );
        }
        public static function register_meta_box() {
            add_meta_box( 'mad4b-tour-cost-composition', 'MAD4B · Cost Composition & Components Override', array( __CLASS__, 'render_meta_box' ), self::POST_TYPE, 'normal', 'default' );
        }
        public static function render_meta_box( $post ) {
            wp_nonce_field( self::NONCE_METABOX, '_mad4b_cost_comp_nonce' );
            $eff = self::resolve_effective_config( (int) $post->ID );
            $pmode = (string) get_post_meta( $post->ID, self::META_MODE, true );
            $pinc = get_post_meta( $post->ID, self::META_INCLUDED, true );
            $bterm = (int) get_post_meta( $post->ID, self::META_BASELINE_TERM, true );
            $bcost = (string) get_post_meta( $post->ID, self::META_BASELINE_COST, true );
            $note = (string) get_post_meta( $post->ID, self::META_NOTE, true );
            $vehicles = get_terms( array( 'taxonomy' => 'transport-vehicle-types', 'hide_empty' => false ) );
            $has_c_ovr = ( '' !== $pmode && 'inherit' !== $pmode ) || ( '' !== (string) get_post_meta( $post->ID, self::META_SOURCE_OVR, true ) && 'inherit' !== (string) get_post_meta( $post->ID, self::META_SOURCE_OVR, true ) ) || ( '' !== (string) get_post_meta( $post->ID, self::META_CHARM_OVR, true ) && 'inherit' !== (string) get_post_meta( $post->ID, self::META_CHARM_OVR, true ) ) || '' !== $bcost;
            $c_badge = $has_c_ovr ? '<span style="padding:2px 8px;border-radius:10px;background:#fef3c7;color:#92400e;font-weight:600;">Custom Override</span>' : '<span style="padding:2px 8px;border-radius:10px;background:#dbeafe;color:#1e3a8a;font-weight:600;">Inheriting Global / Dimension</span>';
            echo '<p><strong>Effective mode:</strong> <code>' . esc_html( $eff['mode'] ) . '</code> (layer: <code>' . esc_html( $eff['source_layer'] ) . '</code>) &nbsp;|&nbsp; ' . $c_badge . ' &nbsp;|&nbsp; <a href="' . esc_url( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=mad4b-tour-cost-composition' ) ) . '">Global Composition Rules</a></p>';
            self::render_governance_banner( (int) $post->ID, true );
            echo '<table class="form-table"><tbody>';
            echo '<tr><th>Composition Mode</th><td><select name="' . self::META_MODE . '"><option value="inherit"' . selected( '' === $pmode || 'inherit' === $pmode, true, false ) . '>Inherit (Dimensions / Global)</option>';
            foreach ( self::modes() as $k => $lbl ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $pmode, $k, false ) . '>' . esc_html( $lbl ) . '</option>'; }
            echo '</select></td></tr><tr><th>Included in Base Cost</th><td><input type="hidden" name="' . self::META_INCLUDED . '_present" value="1" />';
            $cur_inc = is_array( $pinc ) ? $pinc : $eff['included_components'];
            foreach ( self::component_catalog() as $ck => $clbl ) { echo '<label style="margin-right:14px;"><input type="checkbox" name="' . self::META_INCLUDED . '[]" value="' . esc_attr( $ck ) . '" ' . checked( in_array( $ck, $cur_inc, true ), true, false ) . ' /> ' . esc_html( $clbl ) . '</label>'; }
            echo '</td></tr><tr><th>Baseline Vehicle / Cost</th><td><select name="' . self::META_BASELINE_TERM . '"><option value="0">-- None --</option>';
            if ( ! is_wp_error( $vehicles ) ) { foreach ( $vehicles as $vt ) { echo '<option value="' . (int) $vt->term_id . '" ' . selected( $bterm, (int) $vt->term_id, false ) . '>' . esc_html( $vt->name ) . '</option>'; } }
            echo '</select> &nbsp; Explicit Baseline Cost (USD): <input type="number" step="0.01" min="0" class="small-text" name="' . self::META_BASELINE_COST . '" value="' . esc_attr( $bcost ) . '" /></td></tr>';
            $sovr = (string) get_post_meta( $post->ID, self::META_SOURCE_OVR, true );
            $gov_post = self::resolve_mode_governance( (int) $post->ID );
            $ovr_disabled = empty( $gov_post['override_allowed'] ) ? ' disabled="disabled"' : '';
            $ovr_note = empty( $gov_post['override_allowed'] ) ? ' <span style="color:#991b1b;font-weight:600;">Locked by company policy (Per-Tour Override OFF).</span>' : '';
            echo '<tr><th>Tour Rates vs Dynamic Cost</th><td><select name="' . self::META_SOURCE_OVR . '"' . $ovr_disabled . '><option value="inherit"' . selected( '' === $sovr || 'inherit' === $sovr, true, false ) . '>Inherit Global Weights &amp; Guard</option><option value="prefer_tour_rates"' . selected( $sovr, 'prefer_tour_rates', false ) . '>Prefer Active Tour Rates</option><option value="prefer_dynamic_cost"' . selected( $sovr, 'prefer_dynamic_cost', false ) . '>Prefer Dynamic Cost (tour_start_cost)</option><option value="enforce_cost_floor"' . selected( $sovr, 'enforce_cost_floor', false ) . '>Enforce Cost Margin Floor</option><option value="force_tour_rates_on"' . selected( $sovr, 'force_tour_rates_on', false ) . '>Override ON — Force Tour Rates Enabled</option><option value="force_tour_rates_off"' . selected( $sovr, 'force_tour_rates_off', false ) . '>Override OFF — Disable Tour Rates (Use Cost/Start)</option></select>' . $ovr_note . '</td></tr>';
            $covr = (string) get_post_meta( $post->ID, self::META_CHARM_OVR, true );
            $ceff = self::effective_charm_mode( (int) $post->ID );
            echo '<tr><th>Marketing Charm Rounding</th><td><select name="' . self::META_CHARM_OVR . '"><option value="inherit"' . selected( '' === $covr || 'inherit' === $covr, true, false ) . '>Inherit Global (ON/OFF &amp; Strategy)</option><option value="off"' . selected( $covr, 'off', false ) . '>OFF — Disable Charm Rounding</option>';
            foreach ( self::charm_modes() as $cmk => $cmlbl ) { if ( 'nearest_int' === $cmk ) { continue; } echo '<option value="' . esc_attr( $cmk ) . '" ' . selected( $covr, $cmk, false ) . '>ON — ' . esc_html( $cmlbl ) . '</option>'; }
            echo '</select> <span class="description">Effective: <code>' . esc_html( 'nearest_int' === $ceff ? 'OFF' : $ceff ) . '</code></span></td></tr>';
            echo '<tr><th>Audit Note</th><td><input type="text" class="regular-text" name="' . self::META_NOTE . '" value="' . esc_attr( $note ) . '" /></td></tr></tbody></table><p class="description">&#9432; Any field set to <em>Inherit</em> pulls automatically from Dimensions or Global Composition Rules. Choose an explicit value to override only this tour, then click Update/Save.</p>';
        }
        public static function save_meta_box( $post_id ) {
            if ( ! isset( $_POST['_mad4b_cost_comp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mad4b_cost_comp_nonce'] ) ), self::NONCE_METABOX ) ) { return; }
            if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
            if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
            if ( isset( $_POST[ self::META_MODE ] ) ) {
                $m = sanitize_key( wp_unslash( $_POST[ self::META_MODE ] ) );
                if ( 'inherit' === $m || ! isset( self::modes()[ $m ] ) ) { delete_post_meta( $post_id, self::META_MODE ); } else { update_post_meta( $post_id, self::META_MODE, $m ); }
            }
            if ( ! empty( $_POST[ self::META_INCLUDED . '_present' ] ) ) { update_post_meta( $post_id, self::META_INCLUDED, self::sanitize_components( wp_unslash( $_POST[ self::META_INCLUDED ] ?? array() ) ) ); }
            if ( isset( $_POST[ self::META_BASELINE_TERM ] ) ) { $bt = (int) $_POST[ self::META_BASELINE_TERM ]; if ( $bt > 0 ) { update_post_meta( $post_id, self::META_BASELINE_TERM, $bt ); } else { delete_post_meta( $post_id, self::META_BASELINE_TERM ); } }
            if ( isset( $_POST[ self::META_BASELINE_COST ] ) ) { $raw = trim( (string) wp_unslash( $_POST[ self::META_BASELINE_COST ] ) ); if ( '' !== $raw && is_numeric( $raw ) && (float) $raw >= 0 ) { update_post_meta( $post_id, self::META_BASELINE_COST, round( (float) $raw, 2 ) ); } else { delete_post_meta( $post_id, self::META_BASELINE_COST ); } }
            if ( isset( $_POST[ self::META_SOURCE_OVR ] ) ) { $so = sanitize_key( wp_unslash( $_POST[ self::META_SOURCE_OVR ] ) ); if ( in_array( $so, array( 'prefer_tour_rates', 'prefer_dynamic_cost', 'enforce_cost_floor', 'force_tour_rates_on', 'force_tour_rates_off' ), true ) ) { update_post_meta( $post_id, self::META_SOURCE_OVR, $so ); } else { delete_post_meta( $post_id, self::META_SOURCE_OVR ); } }
            if ( isset( $_POST[ self::META_CHARM_OVR ] ) ) { $co = sanitize_key( wp_unslash( $_POST[ self::META_CHARM_OVR ] ) ); if ( 'off' === $co || ( 'inherit' !== $co && isset( self::charm_modes()[ $co ] ) ) ) { update_post_meta( $post_id, self::META_CHARM_OVR, $co ); } else { delete_post_meta( $post_id, self::META_CHARM_OVR ); } }
            if ( isset( $_POST[ self::META_NOTE ] ) ) { update_post_meta( $post_id, self::META_NOTE, sanitize_text_field( wp_unslash( $_POST[ self::META_NOTE ] ) ) ); }
        }
        public static function register_admin_menu() {
            add_submenu_page( 'edit.php?post_type=' . self::POST_TYPE, 'Cost Composition', 'Cost Composition', 'manage_options', 'mad4b-tour-cost-composition', array( __CLASS__, 'render_admin_page' ) );
        }
        public static function handle_registry_refresh() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            check_admin_referer( self::NONCE_REFRESH );
            $res = self::refresh_stale_cost_mappings();
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-tour-cost-composition', 'refreshed' => (int) $res['refreshed'] ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function handle_admin_save() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            check_admin_referer( self::NONCE_SAVE );
            $modes = self::modes(); $cfg = self::get_settings();
            $sec = sanitize_key( wp_unslash( $_POST['save_section'] ?? 'all' ) );
            if ( ! in_array( $sec, array( 'all', 'global', 'dimensions', 'charm_rules' ), true ) ) { $sec = 'all'; }
            if ( 'all' === $sec || 'global' === $sec ) {
            $dm = sanitize_key( wp_unslash( $_POST['default_mode'] ?? 'bundled_inclusive' ) );
            $cfg['default_mode'] = isset( $modes[ $dm ] ) ? $dm : 'bundled_inclusive';
            $cfg['default_included_components'] = self::sanitize_components( wp_unslash( $_POST['default_included_components'] ?? array() ) );
            $cfg['double_count_guard'] = in_array( $_POST['double_count_guard'] ?? '', array( 'strict_block', 'warn_only' ), true ) ? (string) $_POST['double_count_guard'] : 'strict_block';
            $cfg['transport_upgrade_policy'] = in_array( $_POST['transport_upgrade_policy'] ?? '', array( 'delta_above_baseline', 'full_selected_cost' ), true ) ? (string) $_POST['transport_upgrade_policy'] : 'delta_above_baseline';
            $cfg['single_margin_owner'] = ! empty( $_POST['single_margin_owner'] );
            $cfg['fallback_policy'] = in_array( $_POST['fallback_policy'] ?? '', array( 'next_valid_chain', 'strict_no_simple_fallback' ), true ) ? (string) $_POST['fallback_policy'] : 'next_valid_chain';
            $cfg['tour_rates_visibility_link'] = in_array( $_POST['tour_rates_visibility_link'] ?? '', array( 'sync_disable_when_hidden', 'independent', 'force_disabled' ), true ) ? (string) $_POST['tour_rates_visibility_link'] : 'sync_disable_when_hidden';
            $cfg['cost_based_mode_enabled'] = ! empty( $_POST['cost_based_mode_enabled'] );
            $cfg['start_price_fallback_enabled'] = ! empty( $_POST['start_price_fallback_enabled'] );
            $cfg['allow_per_tour_source_override'] = ! empty( $_POST['allow_per_tour_source_override'] );
            $cfg['dynamic_cost_weight'] = max( 0, min( 100, (int) ( $_POST['dynamic_cost_weight'] ?? 80 ) ) );
            $raw_rwo = trim( (string) wp_unslash( $_POST['tour_rates_weight_override'] ?? '' ) );
            $cfg['tour_rates_weight_override'] = ( '' !== $raw_rwo && is_numeric( $raw_rwo ) ) ? max( 0, min( 100, (int) $raw_rwo ) ) : '';
            $cfg['cost_vs_rate_tie_break'] = in_array( $_POST['cost_vs_rate_tie_break'] ?? '', array( 'tour_rates', 'dynamic_cost', 'higher_price' ), true ) ? (string) $_POST['cost_vs_rate_tie_break'] : 'tour_rates';
            $cfg['rate_vs_cost_guard'] = in_array( $_POST['rate_vs_cost_guard'] ?? '', array( 'smart_tiered_guard', 'allow_rate_with_warning', 'enforce_cost_floor', 'prefer_dynamic_cost' ), true ) ? (string) $_POST['rate_vs_cost_guard'] : 'smart_tiered_guard';
            $cfg['min_floor_margin_percent'] = max( 0, min( 60, (int) ( $_POST['min_floor_margin_percent'] ?? 12 ) ) );
            $cfg['sale_respect_min_floor'] = ! empty( $_POST['sale_respect_min_floor'] );
            $cfg['floor_recovery_target'] = in_array( $_POST['floor_recovery_target'] ?? '', array( 'min_floor_price', 'target_margin_price' ), true ) ? (string) $_POST['floor_recovery_target'] : 'min_floor_price';
            $cfg['charm_pricing_enabled'] = ! empty( $_POST['charm_pricing_enabled'] );
            $cfg['charm_respect_min_floor'] = ! empty( $_POST['charm_respect_min_floor'] );
            $cfg['charm_egp_step'] = max( 10, min( 500, (int) ( $_POST['charm_egp_step'] ?? 50 ) ) );
            $rs = sanitize_text_field( wp_unslash( $_POST['charm_preview_samples'] ?? '40,70,80,100,113,250,500,1000,2386' ) );
            $cfg['charm_preview_samples'] = '' !== trim( $rs ) ? $rs : '40,70,80,100,113,250,500,1000,2386';
            $cm = sanitize_key( wp_unslash( $_POST['charm_pricing_mode'] ?? 'tier_aware' ) );
            $am = array_merge( array( 'nearest_int' => '', 'charm_9' => '', 'charm_7' => '', 'tier_aware' => '', 'prestige_round' => '' ), self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() ) );
            $cfg['charm_pricing_mode'] = isset( $am[ $cm ] ) ? $cm : 'tier_aware';
            }
            if ( 'all' === $sec || 'charm_rules' === $sec ) {
            $rc = isset( $_POST['charm_custom_rules'] ) && is_array( $_POST['charm_custom_rules'] ) ? wp_unslash( $_POST['charm_custom_rules'] ) : array();
            $cfg['charm_custom_rules'] = self::sanitize_custom_charm_rules( $rc );
            $am_check = array_merge( array( 'nearest_int' => '', 'charm_9' => '', 'charm_7' => '', 'tier_aware' => '', 'prestige_round' => '' ), $cfg['charm_custom_rules'] );
            if ( ! isset( $am_check[ $cfg['charm_pricing_mode'] ?? 'tier_aware' ] ) ) { $cfg['charm_pricing_mode'] = 'tier_aware'; }
            }
            if ( 'all' === $sec || 'dimensions' === $sec ) {
            $new_dims = array();
            $raw_dims = isset( $_POST['dim_mode'] ) && is_array( $_POST['dim_mode'] ) ? wp_unslash( $_POST['dim_mode'] ) : array();
            $raw_inc = isset( $_POST['dim_inc'] ) && is_array( $_POST['dim_inc'] ) ? wp_unslash( $_POST['dim_inc'] ) : array();
            foreach ( $raw_dims as $dk => $dv ) {
                $dk = preg_replace( '/[^a-z0-9:_-]/', '', strtolower( (string) $dk ) );
                $dv = sanitize_key( (string) $dv );
                if ( '' === $dk || ! isset( $modes[ $dv ] ) ) { continue; }
                $new_dims[ $dk ] = array( 'mode' => $dv, 'included_components' => self::sanitize_components( $raw_inc[ $dk ] ?? array() ) );
            }
            $cfg['dimension_rules'] = $new_dims;
            }
            update_option( self::OPTION_KEY, $cfg, false );
            wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'page' => 'mad4b-tour-cost-composition', 'saved' => $sec ), admin_url( 'edit.php' ) ) ); exit;
        }
        public static function render_admin_page() {
            if ( ! self::manageable() ) { wp_die( 'Forbidden' ); }
            $cfg = self::get_settings(); $audit = self::audit_cost_source_registry(); $modes = self::modes(); $cats = self::component_catalog();
            echo '<div class="wrap"><h1>Tour Cost Composition &amp; Component Rules</h1>';
            if ( isset( $_GET['saved'] ) ) { $sl = array( 'global' => 'Global Defaults & Policy Guards', 'dimensions' => 'Dimension Rules', 'charm_rules' => 'Custom Charm Strategies', 'all' => 'Cost Composition Settings' ); $sk = sanitize_key( wp_unslash( $_GET['saved'] ) ); echo '<div class="notice notice-success"><p>Saved: <strong>' . esc_html( $sl[ $sk ] ?? 'Settings' ) . '</strong>.</p></div>'; }
            if ( isset( $_GET['refreshed'] ) ) { echo '<div class="notice notice-success"><p>Refreshed ' . (int) $_GET['refreshed'] . ' stale cost source mapping(s).</p></div>'; }
            echo '<div class="notice ' . ( ( $audit['stale_count'] > 0 || $audit['error_count'] > 0 ) ? 'notice-warning' : 'notice-info' ) . '"><p><strong>Cost Source Registry Health:</strong> Valid: ' . (int) $audit['valid_count'] . ' | Stale schema fingerprint: <strong>' . (int) $audit['stale_count'] . '</strong> | Errors: ' . (int) $audit['error_count'] . '</p>';
            if ( $audit['stale_count'] > 0 ) {
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:8px;"><input type="hidden" name="action" value="mad4b_tour_cost_registry_refresh" />';
                wp_nonce_field( self::NONCE_REFRESH ); submit_button( 'Refresh Stale Schema Fingerprints Now', 'primary', 'submit', false ); echo '</form>';
            }
            echo '</div>';
            echo '<h2 class="nav-tab-wrapper" style="margin:14px 0 18px;"><a href="#sec-global" class="nav-tab nav-tab-active">1. Global Defaults</a><a href="#sec-dimensions" class="nav-tab">2. Dimension Rules</a><a href="#sec-matrix" class="nav-tab">3. Charm Preview</a><a href="#sec-charm-rules" class="nav-tab">4. Custom Charm Rules</a></h2>';
            echo '<div id="sec-global" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;">';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_tour_cost_composition_save" /><input type="hidden" name="save_section" value="global" />';
            wp_nonce_field( self::NONCE_SAVE );
            echo '<h2>1. Global Defaults &amp; Policy Guards</h2><table class="form-table"><tbody><tr><th>Default Composition Mode</th><td><select name="default_mode">';
            foreach ( $modes as $k => $lbl ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $cfg['default_mode'], $k, false ) . '>' . esc_html( $lbl ) . '</option>'; }
            echo '</select><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;"><strong>Bundled Inclusive:</strong> Base cost already covers default components and blocks adding duplicates. <strong>Base + Components:</strong> Base cost is bare; selected components are added on top. <strong>Base + Optional Upgrades:</strong> Keeps included components inside base and only prices optional upgrades.<br><em>Example:</em> Tour base = $100 (transfer + tickets + guide included). Under Bundled Inclusive, adding a $25 guide item is blocked so total stays $100, not $125.</div></details></td></tr><tr><th>Default Included Components</th><td>';
            foreach ( $cats as $ck => $clbl ) { echo '<label style="margin-right:14px;"><input type="checkbox" name="default_included_components[]" value="' . esc_attr( $ck ) . '" ' . checked( in_array( $ck, $cfg['default_included_components'], true ), true, false ) . ' /> ' . esc_html( $clbl ) . '</label>'; }
            echo '<details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;">Marks which items are already baked into <code>tour_start_cost</code> from Google Sheets or Tour Rates.<br><em>Example:</em> If <strong>Transport</strong> and <strong>Tickets</strong> are checked, the engine knows the $100 base already covers them and avoids charging them a second time.</div></details></td></tr><tr><th>Double-Count Guard</th><td><select name="double_count_guard"><option value="strict_block"' . selected( $cfg['double_count_guard'], 'strict_block', false ) . '>Strict Block</option><option value="warn_only"' . selected( $cfg['double_count_guard'], 'warn_only', false ) . '>Warn Only</option></select><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;"><strong>Strict Block:</strong> Rejects/ignores an extra component if it is already included in the base cost. <strong>Warn Only:</strong> Logs a warning but still allows the extra cost to pass through.<br><em>Example:</em> If Tickets ($15) are included and a rule adds Tickets again, Strict Block keeps cost at $100; Warn Only totals $115 with a warning.</div></details></td></tr>';
            echo '<tr><th>Transport Upgrade Policy</th><td><select name="transport_upgrade_policy"><option value="delta_above_baseline"' . selected( $cfg['transport_upgrade_policy'], 'delta_above_baseline', false ) . '>Delta above baseline only</option><option value="full_selected_cost"' . selected( $cfg['transport_upgrade_policy'], 'full_selected_cost', false ) . '>Add full selected transport cost</option></select><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;"><strong>Delta above baseline only:</strong> Charges only the difference between the upgraded vehicle and the standard vehicle included in the base. <strong>Full selected cost:</strong> Adds the entire selected vehicle cost on top.<br><em>Example:</em> Base sedan = $20, VIP van = $50. Delta adds <strong>+$30</strong>; Full adds <strong>+$50</strong>.</div></details></td></tr>';
            echo '<tr><th>Single Margin Owner</th><td><label><input type="checkbox" name="single_margin_owner" value="1" ' . checked( ! empty( $cfg['single_margin_owner'] ), true, false ) . ' /> Apply company/tour profit policy once on composed final cost</label><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;">Ensures your profit margin is applied <strong>once</strong> at the end instead of multiplying margin on each component separately.<br><em>Example:</em> Cost $100 + Upgrade $30 = $130. With 20% target margin: <code>$130 / 0.80 = $162.50</code> (never margined twice).</div></details></td></tr>';
            $fb_pol = (string) ( $cfg['fallback_policy'] ?? 'next_valid_chain' );
            echo '<tr><th>Missing-Cost Fallback Policy</th><td><select name="fallback_policy"><option value="next_valid_chain"' . selected( $fb_pol, 'next_valid_chain', false ) . '>Next Valid Chain (Tour Rates -&gt; Dynamic Cost -&gt; Simple start_price)</option><option value="strict_no_simple_fallback"' . selected( $fb_pol, 'strict_no_simple_fallback', false ) . '>Strict (Disable simple start_price fallback; show Price on request if cost missing)</option></select><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;"><strong>Next Valid Chain:</strong> Uses Tour Rates &rarr; then Dynamic Cost &rarr; then legacy <code>start_price</code> if the earlier source is empty. <strong>Strict:</strong> Never falls back to legacy <code>start_price</code>; shows <em>Price on request</em> if real cost is missing.<br><em>Example:</em> If a tour has no cost row in Sheets but old <code>start_price = $90</code>, Next Valid Chain shows $90; Strict hides the price.</div></details></td></tr>';
            $gov_now = self::resolve_mode_governance( 0 );
            $sec_bdg = $gov_now['tour_rates_section_visible']
                ? '<span style="padding:2px 8px;border-radius:10px;background:#d1fae5;color:#065f46;font-weight:600;margin-left:6px;">VISIBLE</span>'
                : '<span style="padding:2px 8px;border-radius:10px;background:#fee2e2;color:#991b1b;font-weight:600;margin-left:6px;">HIDDEN</span>';
            $tr_link = (string) $gov_now['tour_rates_visibility_link'];
            echo '<tr><th>Pricing Mode Governance &amp; JetEngine Link</th><td>';
            echo '<p style="margin:0 0 8px;">JetEngine <code>display_tours_pricing_section</code> live state: ' . $sec_bdg . ' &nbsp;|&nbsp; Effective chain: <code>' . esc_html( $gov_now['effective_chain'] ? implode( ' &rarr; ', $gov_now['effective_chain'] ) : 'none (unavailable)' ) . '</code></p>';
            echo 'Tour Rates Link Policy: <select name="tour_rates_visibility_link"><option value="sync_disable_when_hidden"' . selected( $tr_link, 'sync_disable_when_hidden', false ) . '>Sync: disable tour_rate pricing when Tour Rates section is hidden</option><option value="independent"' . selected( $tr_link, 'independent', false ) . '>Independent: keep tour_rate pricing active even when hidden</option><option value="force_disabled"' . selected( $tr_link, 'force_disabled', false ) . '>Force Disabled: always turn off tour_rate pricing globally</option></select>';
            echo '<p style="margin-top:8px;"><label style="margin-right:16px;"><input type="checkbox" name="cost_based_mode_enabled" value="1" ' . checked( ! empty( $cfg['cost_based_mode_enabled'] ), true, false ) . ' /> Enable <strong>Cost-Based</strong> pricing mode</label>';
            echo '<label style="margin-right:16px;"><input type="checkbox" name="start_price_fallback_enabled" value="1" ' . checked( ! empty( $cfg['start_price_fallback_enabled'] ), true, false ) . ' /> Enable <strong>Start Price</strong> fallback mode</label>';
            echo '<label><input type="checkbox" name="allow_per_tour_source_override" value="1" ' . checked( ! empty( $cfg['allow_per_tour_source_override'] ), true, false ) . ' /> Allow governed per-tour override</label></p></td></tr>';
            $dcw = (int) ( $cfg['dynamic_cost_weight'] ?? 80 ); $rwo = (string) ( $cfg['tour_rates_weight_override'] ?? '' );
            $tb  = (string) ( $cfg['cost_vs_rate_tie_break'] ?? 'tour_rates' ); $rg = (string) ( $cfg['rate_vs_cost_guard'] ?? 'allow_rate_with_warning' );
            echo '<tr><th>3-Source Priority Weights (0–100)</th><td>Dynamic Cost Weight: <input type="number" min="0" max="100" class="small-text" name="dynamic_cost_weight" value="' . $dcw . '" /> &nbsp; Tour Rates Weight Override (blank = inherit policy 100): <input type="number" min="0" max="100" class="small-text" name="tour_rates_weight_override" value="' . esc_attr( $rwo ) . '" /> &nbsp; Tie-break: <select name="cost_vs_rate_tie_break"><option value="tour_rates"' . selected( $tb, 'tour_rates', false ) . '>Tour Rates</option><option value="dynamic_cost"' . selected( $tb, 'dynamic_cost', false ) . '>Dynamic Cost</option><option value="higher_price"' . selected( $tb, 'higher_price', false ) . '>Higher Price (Protect Margin)</option></select><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;">When both <strong>Tour Rates</strong> (weight default 100) and <strong>Dynamic Cost</strong> (weight 80) exist, the higher weight wins. If weights are equal, <strong>Tie-break</strong> picks the winner.<br><em>Example:</em> Dynamic Cost = 80, Tour Rates blank (= 100) &rarr; Tour Rates wins. Set Tour Rates Override = 80 &amp; Tie-break = Higher Price &rarr; protects whichever price is higher.</div></details></td></tr>';
            $mfm = (int) ( $cfg['min_floor_margin_percent'] ?? 12 );
            $frt = (string) ( $cfg['floor_recovery_target'] ?? 'min_floor_price' );
            echo '<tr><th>Tour Rates vs Cost Margin Guard</th><td><select name="rate_vs_cost_guard"><option value="smart_tiered_guard"' . selected( $rg, 'smart_tiered_guard', false ) . '>Smart 3-Zone Margin Guard (Healthy / Soft Tolerance / Hard Breach)</option><option value="allow_rate_with_warning"' . selected( $rg, 'allow_rate_with_warning', false ) . '>Allow Tour Rates (flag margin erosion warning)</option><option value="enforce_cost_floor"' . selected( $rg, 'enforce_cost_floor', false ) . '>Enforce Target Margin Floor (strict)</option><option value="prefer_dynamic_cost"' . selected( $rg, 'prefer_dynamic_cost', false ) . '>Always Prefer Dynamic Cost when tour_start_cost exists</option></select>';
            echo '<p style="margin-top:8px;">Hard Floor Margin %: <input type="number" min="0" max="60" class="small-text" name="min_floor_margin_percent" value="' . $mfm . '" />% &nbsp; Recovery Target: <select name="floor_recovery_target"><option value="min_floor_price"' . selected( $frt, 'min_floor_price', false ) . '>Soft Recovery (Min Floor Price)</option><option value="target_margin_price"' . selected( $frt, 'target_margin_price', false ) . '>Full Target Margin Price</option></select> &nbsp; <label><input type="checkbox" name="sale_respect_min_floor" value="1" ' . checked( ! empty( $cfg['sale_respect_min_floor'] ), true, false ) . ' /> Allow active sale rates above cost</label></p><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;">Protects against selling below cost or below your minimum acceptable margin when a manual Tour Rate is too low.<br><em>Example:</em> Cost = $100, Target Margin = 20% ($125), Hard Floor = 12% (<code>$100 / 0.88 = $113.64</code>). A manual rate of $120 stays allowed (soft zone); $105 triggers recovery to <strong>$113.64</strong> (Soft Recovery) or <strong>$125</strong> (Full Target).</div></details></td></tr>';
            $cpe = ! empty( $cfg['charm_pricing_enabled'] );
            $cpm = (string) ( $cfg['charm_pricing_mode'] ?? 'tier_aware' ); $ces = (int) ( $cfg['charm_egp_step'] ?? 50 );
            $cps = (string) ( $cfg['charm_preview_samples'] ?? '40,70,80,100,113,250,500,1000,2386' );
            $bdg = $cpe ? '<span style="padding:2px 8px;border-radius:10px;background:#d1fae5;color:#065f46;font-weight:600;margin-left:6px;">ON</span>' : '<span style="padding:2px 8px;border-radius:10px;background:#fee2e2;color:#991b1b;font-weight:600;margin-left:6px;">OFF</span>';
            echo '<tr><th>Marketing Charm Rounding</th><td><label style="font-weight:600;"><input type="checkbox" name="charm_pricing_enabled" value="1" ' . checked( $cpe, true, false ) . ' /> Enable Marketing Charm Pricing (ON / OFF)</label>' . $bdg;
            echo '<p style="margin-top:8px;">Strategy: <select name="charm_pricing_mode">';
            foreach ( self::charm_modes() as $cmk => $cmlbl ) { echo '<option value="' . esc_attr( $cmk ) . '" ' . selected( $cpm, $cmk, false ) . '>' . esc_html( $cmlbl ) . '</option>'; }
            echo '</select> &nbsp; EGP Step: <input type="number" min="10" max="500" step="10" class="small-text" name="charm_egp_step" value="' . $ces . '" /> &nbsp; <label><input type="checkbox" name="charm_respect_min_floor" value="1" ' . checked( ! empty( $cfg['charm_respect_min_floor'] ), true, false ) . ' /> Never drop below min floor margin</label></p>';
            echo '<p style="margin-top:6px;">Preview Samples: <input type="text" class="regular-text" name="charm_preview_samples" value="' . esc_attr( $cps ) . '" /> <span class="description">Save to update conversion grid.</span></p><details style="margin-top:6px;max-width:740px;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">&#9432; Explain with example</summary><div style="background:#f6f7f7;border-left:3px solid #2271b1;padding:6px 10px;margin-top:4px;font-size:12px;line-height:1.5;color:#1d2327;">Rounds final customer-facing prices to clean marketing endings while optionally protecting the minimum floor margin.<br><em>Example:</em> <strong>Tier-Aware (USD):</strong> $113 &rarr; <strong>$119</strong> &nbsp;|&nbsp; <strong>EGP (step 50):</strong> 4,970 &rarr; <strong>4,950 EGP</strong> (or kept above floor if enabled). Compare all strategies live in <strong>Section 3 (Charm Preview)</strong>.</div></details></td></tr></tbody></table>';
            submit_button( 'Save Global Defaults', 'primary', 'submit', false );
            echo '</form></div>';
            echo '<div id="sec-dimensions" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;">';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_tour_cost_composition_save" /><input type="hidden" name="save_section" value="dimensions" />';
            wp_nonce_field( self::NONCE_SAVE );
            echo '<h2>2. Dimension Rules (Tour Mode &amp; Tour Types)</h2><p class="description">Leave a row on <em>Inherit Global</em> to disable its override, or click <strong>Reset</strong>.</p><table class="widefat striped" style="margin-bottom:12px;"><thead><tr><th>Dimension</th><th>Composition Mode</th><th>Included in Base Cost</th><th>Action</th></tr></thead><tbody>';
            $dim_keys = array( 'tour_mode:activity' => 'Tour Mode: Activity', 'tour_mode:package' => 'Tour Mode: Package', 'tour_mode:combined' => 'Tour Mode: Combined' );
            $terms = get_terms( array( 'taxonomy' => 'tour-types', 'hide_empty' => false ) );
            if ( ! is_wp_error( $terms ) ) { foreach ( $terms as $t ) { $dim_keys[ 'tour_type:' . $t->slug ] = 'Tour Type: ' . $t->name; } }
            foreach ( $dim_keys as $dk => $dlabel ) {
                $cur = $cfg['dimension_rules'][ $dk ] ?? array( 'mode' => '', 'included_components' => array() );
                echo '<tr><td><strong>' . esc_html( $dlabel ) . '</strong><br/><code>' . esc_html( $dk ) . '</code></td><td><select name="dim_mode[' . esc_attr( $dk ) . ']"><option value="">-- Inherit Global --</option>';
                foreach ( $modes as $mk => $mlbl ) { echo '<option value="' . esc_attr( $mk ) . '" ' . selected( $cur['mode'] ?? '', $mk, false ) . '>' . esc_html( $mk ) . '</option>'; }
                echo '</select></td><td>';
                foreach ( $cats as $ck => $clbl ) { echo '<label style="margin-right:10px;"><input type="checkbox" name="dim_inc[' . esc_attr( $dk ) . '][]" value="' . esc_attr( $ck ) . '" ' . checked( in_array( $ck, (array) ( $cur['included_components'] ?? array() ), true ), true, false ) . ' /> ' . esc_html( $ck ) . '</label>'; }
                echo '</td><td><button type="button" class="button button-small" onclick="var tr=this.closest(\'tr\');tr.querySelector(\'select\').value=\'\';tr.querySelectorAll(\'input[type=checkbox]\').forEach(function(c){c.checked=false;});">Reset</button></td></tr>';
            }
            echo '</tbody></table>';
            submit_button( 'Save Dimension Rules', 'primary', 'submit', false );
            echo '</form></div>';
            echo '<div id="sec-matrix" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;">';
            $am = self::charm_modes();
            $sv = array_values( array_filter( array_map( 'floatval', preg_split( '/[\s,;]+/', $cps ) ), function( $v ) { return $v > 0; } ) );
            if ( empty( $sv ) ) { $sv = array( 40, 70, 80, 100, 113, 250, 500, 1000, 2386 ); }
            echo '<h2 style="margin-top:24px;">3. Charm Pricing Value Conversion Matrix (Live Preview)</h2>';
            echo '<p class="description">Status: <strong>' . ( $cpe ? 'ON (' . esc_html( $cpm ) . ')' : 'OFF (raw nearest_int)' ) . '</strong>. Highlighted column = active strategy. Includes <code>4970 EGP</code> row.</p>';
            echo '<div style="overflow-x:auto;"><table class="widefat striped"><thead><tr><th>Raw</th><th>Cur</th>';
            foreach ( $am as $mk => $ml ) {
                $act = ( $cpe && $mk === $cpm ) || ( ! $cpe && 'nearest_int' === $mk );
                echo '<th' . ( $act ? ' style="background:#dbeafe;color:#1e3a8a;font-weight:700;"' : '' ) . '>' . esc_html( $mk ) . ( $act ? ' ★' : '' ) . '</th>';
            }
            echo '</tr></thead><tbody>';
            $mrows = array(); foreach ( $sv as $v ) { $mrows[] = array( $v, 'USD' ); } $mrows[] = array( 4970.0, 'EGP' );
            foreach ( $mrows as $mr ) {
                echo '<tr><td><strong>' . esc_html( number_format( $mr[0], 0 ) ) . '</strong></td><td><code>' . esc_html( $mr[1] ) . '</code></td>';
                foreach ( $am as $mk => $ml ) {
                    $sim = self::apply_charm_pricing( $mr[0], $mr[1], 0.0, 0, $mk );
                    $d = (int) round( $sim['amount'] - $mr[0] ); $ds = 0 === $d ? '0' : ( $d > 0 ? '+' . $d : (string) $d );
                    $act = ( $cpe && $mk === $cpm ) || ( ! $cpe && 'nearest_int' === $mk );
                    echo '<td' . ( $act ? ' style="background:#eff6ff;font-weight:600;"' : '' ) . '>' . esc_html( number_format( $sim['amount'], 0 ) ) . ' <span style="color:#6b7280;font-size:11px;">(' . esc_html( $ds ) . ')</span></td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
            $crules = array_values( self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() ) );
            $crules[] = array( 'slug' => '', 'label' => '', 'mode_type' => 'ending', 'step' => 10, 'ending' => 9, 'currency' => 'ALL', 'min_amount' => 0, 'max_amount' => 0, 'enabled' => true );
            echo '</div>';
            echo '<div id="sec-charm-rules" style="background:#fff;border:1px solid #c3c4c7;padding:12px 18px;margin-bottom:20px;">';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mad4b_tour_cost_composition_save" /><input type="hidden" name="save_section" value="charm_rules" />';
            wp_nonce_field( self::NONCE_SAVE );
            echo '<h2>4. Dynamic Custom Charm Strategies (Growth Registry)</h2>';
            echo '<p class="description">Add custom rules without code changes (they auto-register in global dropdown, tour metabox &amp; matrix). Developers can also hook <code>mad4b_charm_pricing_modes</code> &amp; <code>mad4b_charm_pricing_apply_custom</code>.</p>';
            echo '<table id="mad4b-charm-rules-tbl" class="widefat striped" style="margin-bottom:12px;"><thead><tr><th>On</th><th>Slug</th><th>Label</th><th>Type</th><th>Step</th><th>Ending</th><th>Cur</th><th>Min</th><th>Max</th><th>Action</th></tr></thead><tbody>';
            foreach ( $crules as $i => $cr ) {
                echo '<tr><td><input type="checkbox" name="charm_custom_rules[' . $i . '][enabled]" value="1" ' . checked( ! empty( $cr['enabled'] ), true, false ) . ' /></td>';
                echo '<td><input type="text" style="width:110px;" name="charm_custom_rules[' . $i . '][slug]" value="' . esc_attr( $cr['slug'] ) . '" placeholder="luxury_95" /></td>';
                echo '<td><input type="text" style="width:130px;" name="charm_custom_rules[' . $i . '][label]" value="' . esc_attr( $cr['label'] ) . '" placeholder="Luxury 95" /></td>';
                echo '<td><select name="charm_custom_rules[' . $i . '][mode_type]"><option value="ending"' . selected( $cr['mode_type'], 'ending', false ) . '>Ending</option><option value="multiple"' . selected( $cr['mode_type'], 'multiple', false ) . '>Multiple</option></select></td>';
                echo '<td><input type="number" min="5" max="10000" class="small-text" name="charm_custom_rules[' . $i . '][step]" value="' . (int) $cr['step'] . '" /></td>';
                echo '<td><input type="number" min="0" max="9999" class="small-text" name="charm_custom_rules[' . $i . '][ending]" value="' . (int) $cr['ending'] . '" /></td>';
                echo '<td><input type="text" style="width:55px;" name="charm_custom_rules[' . $i . '][currency]" value="' . esc_attr( $cr['currency'] ) . '" /></td>';
                echo '<td><input type="number" min="0" class="small-text" name="charm_custom_rules[' . $i . '][min_amount]" value="' . esc_attr( (string) $cr['min_amount'] ) . '" /></td>';
                echo '<td><input type="number" min="0" class="small-text" name="charm_custom_rules[' . $i . '][max_amount]" value="' . esc_attr( (string) $cr['max_amount'] ) . '" /></td>';
                echo '<td><button type="button" class="button link-delete" onclick="this.closest(\'tr\').remove();">Remove</button></td></tr>';
            }
            echo '</tbody></table>';
            echo '<p style="margin:8px 0 12px;"><button type="button" class="button" id="mad4b-add-charm-rule">+ Add New Charm Rule</button> <span class="description">Click <strong>Save Custom Charm Rules</strong> after adding, editing, or removing rows.</span></p>';
            submit_button( 'Save Custom Charm Rules', 'primary', 'submit', false );
            echo '</form></div>';
            echo '<script>(function(){var btn=document.getElementById("mad4b-add-charm-rule"),tbl=document.getElementById("mad4b-charm-rules-tbl");if(!btn||!tbl)return;btn.addEventListener("click",function(){var tb=tbl.tBodies[0],rows=tb.rows,idx=rows.length,tr=rows[rows.length-1].cloneNode(true);tr.querySelectorAll("input,select").forEach(function(el){if(el.name){el.name=el.name.replace(/charm_custom_rules\[\d+\]/,"charm_custom_rules["+idx+"]");}if(el.type==="checkbox"){el.checked=true;}else if(el.tagName==="SELECT"){el.selectedIndex=0;}else if(el.type==="text"){el.value=el.name.indexOf("[currency]")!==-1?"ALL":"";}});tb.appendChild(tr);});})();</script>';
            echo '</div>';
        }
        public static function wp_cli_command( $args, $assoc_args ) {
            $sub = (string) ( $args[0] ?? 'audit' );
            if ( 'audit' === $sub ) { WP_CLI::line( wp_json_encode( array( 'settings' => self::get_settings(), 'registry' => self::audit_cost_source_registry() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return; }
            if ( 'refresh-mappings' === $sub ) { WP_CLI::line( wp_json_encode( self::refresh_stale_cost_mappings(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return; }
            if ( 'resolve' === $sub ) {
                $pid = (int) ( $assoc_args['post-id'] ?? 0 );
                if ( $pid <= 0 ) { WP_CLI::error( 'Provide --post-id=<id>' ); }
                $sel = array();
                if ( isset( $assoc_args['transport-cost'] ) && is_numeric( $assoc_args['transport-cost'] ) ) { $sel['transfer'] = (float) $assoc_args['transport-cost']; }
                $mapped = function_exists( 'mad4b_tour_cost_mapped_selling_price_v1' ) ? mad4b_tour_cost_mapped_selling_price_v1( $pid, null, $sel ) : null;
                WP_CLI::line( wp_json_encode( array( 'post_id' => $pid, 'legacy_start' => get_post_meta( $pid, 'start_price', true ), 'tour_start_cost' => get_post_meta( $pid, 'tour_start_cost', true ), 'effective_config' => self::resolve_effective_config( $pid ), 'mapped_selling' => $mapped ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            if ( 'charm-status' === $sub ) { WP_CLI::line( wp_json_encode( self::charm_status_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return; }
            if ( 'charm-set' === $sub ) {
                $p = array();
                if ( isset( $assoc_args['enabled'] ) ) { $p['enabled'] = ! in_array( strtolower( (string) $assoc_args['enabled'] ), array( '0', 'false', 'off', 'no' ), true ); }
                if ( isset( $assoc_args['mode'] ) ) { $p['mode'] = (string) $assoc_args['mode']; }
                if ( isset( $assoc_args['egp-step'] ) ) { $p['egp_step'] = (int) $assoc_args['egp-step']; }
                if ( isset( $assoc_args['respect-floor'] ) ) { $p['respect_min_floor'] = ! in_array( strtolower( (string) $assoc_args['respect-floor'] ), array( '0', 'false', 'off', 'no' ), true ); }
                if ( isset( $assoc_args['samples'] ) ) { $p['preview_samples'] = (string) $assoc_args['samples']; }
                $res = self::apply_charm_settings_patch( $p, isset( $assoc_args['dry-run'] ) );
                if ( empty( $res['ok'] ) ) { WP_CLI::error( (string) ( $res['error'] ?? 'Invalid charm settings' ) ); }
                WP_CLI::line( wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            if ( 'charm-rule-upsert' === $sub ) {
                $slug = sanitize_key( (string) ( $assoc_args['slug'] ?? '' ) );
                if ( '' === $slug ) { WP_CLI::error( 'Provide --slug=<slug>' ); }
                $cfg = self::get_settings();
                $rules = self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() );
                $rules[ $slug ] = array( 'slug' => $slug, 'label' => (string) ( $assoc_args['label'] ?? $slug ), 'mode_type' => (string) ( $assoc_args['type'] ?? 'ending' ), 'step' => (int) ( $assoc_args['step'] ?? 10 ), 'ending' => (int) ( $assoc_args['ending'] ?? 9 ), 'currency' => (string) ( $assoc_args['currency'] ?? 'ALL' ), 'min_amount' => (float) ( $assoc_args['min'] ?? 0 ), 'max_amount' => (float) ( $assoc_args['max'] ?? 0 ), 'enabled' => ! isset( $assoc_args['enabled'] ) || ! in_array( strtolower( (string) $assoc_args['enabled'] ), array( '0', 'false', 'off', 'no' ), true ) );
                WP_CLI::line( wp_json_encode( self::apply_charm_settings_patch( array( 'custom_rules' => $rules ), isset( $assoc_args['dry-run'] ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            if ( 'charm-rule-delete' === $sub ) {
                $slug = sanitize_key( (string) ( $assoc_args['slug'] ?? '' ) );
                if ( '' === $slug ) { WP_CLI::error( 'Provide --slug=<slug>' ); }
                $cfg = self::get_settings();
                $rules = self::sanitize_custom_charm_rules( $cfg['charm_custom_rules'] ?? array() );
                unset( $rules[ $slug ] );
                WP_CLI::line( wp_json_encode( self::apply_charm_settings_patch( array( 'custom_rules' => $rules ), isset( $assoc_args['dry-run'] ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            if ( 'source-governance' === $sub ) {
                $tid = (int) ( $assoc_args['tour-id'] ?? 0 );
                WP_CLI::line( wp_json_encode( self::resolve_mode_governance( $tid ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            if ( 'source-governance-set' === $sub ) {
                $cfg = self::get_settings();
                $before = self::resolve_mode_governance( 0 );
                if ( isset( $assoc_args['link'] ) ) {
                    $lk = sanitize_key( (string) $assoc_args['link'] );
                    if ( ! in_array( $lk, array( 'sync_disable_when_hidden', 'independent', 'force_disabled' ), true ) ) { WP_CLI::error( 'Invalid --link (sync_disable_when_hidden|independent|force_disabled)' ); }
                    $cfg['tour_rates_visibility_link'] = $lk;
                }
                if ( isset( $assoc_args['cost-based'] ) ) { $cfg['cost_based_mode_enabled'] = ! in_array( strtolower( (string) $assoc_args['cost-based'] ), array( '0', 'false', 'off', 'no' ), true ); }
                if ( isset( $assoc_args['start-price'] ) ) { $cfg['start_price_fallback_enabled'] = ! in_array( strtolower( (string) $assoc_args['start-price'] ), array( '0', 'false', 'off', 'no' ), true ); }
                if ( isset( $assoc_args['allow-override'] ) ) { $cfg['allow_per_tour_source_override'] = ! in_array( strtolower( (string) $assoc_args['allow-override'] ), array( '0', 'false', 'off', 'no' ), true ); }
                update_option( self::OPTION_KEY, $cfg, false );
                WP_CLI::line( wp_json_encode( array( 'ok' => true, 'before' => $before, 'after' => self::resolve_mode_governance( 0 ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); return;
            }
            WP_CLI::error( 'Usage: wp mad4b-tour-composition <audit|refresh-mappings|resolve|source-governance|source-governance-set|charm-status|charm-set|charm-rule-upsert|charm-rule-delete>' );
        }
    }
    MAD4B_Tour_Cost_Composition_V1::boot();
}
