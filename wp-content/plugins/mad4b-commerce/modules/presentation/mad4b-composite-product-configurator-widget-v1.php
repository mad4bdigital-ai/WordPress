<?php
/**
 * MAD4B Composite Product Configurator Widget V1
 * Dedicated commerce/composite-product Elementor widget assembling all 7 native
 * JetEngine Listing templates and 6 localized JetEngine Query Builder queries.
 * Leaves the original MAD4B Stage Timeline widget untouched.
 */
defined('ABSPATH') || exit;

final class MAD4B_Composite_Product_Configurator_Loader_V1 {
    public static function boot(): void {
        if (!class_exists('MAD4B_Composite_Product_Configurator_Engine_V1', false)) {
            require_once __DIR__ . '/mad4b-composite-product-configurator-engine-v1.php';
        }
        if (class_exists('MAD4B_Composite_Product_Configurator_Engine_V1', false)) {
            static $engine_booted = false;
            if (!$engine_booted) {
                $engine_booted = true;
                MAD4B_Composite_Product_Configurator_Engine_V1::boot();
            }
        }
        add_action('elementor/widgets/register', [__CLASS__, 'register_widget'], 20);
        add_action('init', [__CLASS__, 'register_shortcode']);
    }

    public static function listing_option_map(): array {
        return [
            'listing_stage_acc_id'  => 'mad4b_tl_stage_acc_listing_id',
            'listing_property_id'   => 'mad4b_tl_property_card_listing_id',
            'listing_unit_id'       => 'mad4b_tl_unit_card_listing_id',
            'listing_transfer_id'   => 'mad4b_tl_transfer_card_listing_id',
            'listing_addon_id'      => 'mad4b_tl_addon_listing_id',
            'listing_extra_meal_id' => 'mad4b_tl_extra_meal_listing_id',
            'listing_delta_bar_id'  => 'mad4b_tl_delta_bar_listing_id',
        ];
    }

    public static function query_key_map(): array {
        return [
            'query_tour_rates'      => 'tour_rates',
            'query_properties'      => 'tour_rate_properties',
            'query_units'           => 'property_units',
            'query_transportations' => 'tour_transportations',
            'query_extras'          => 'tour_extras',
            'query_extra_meals'     => 'property_extra_meals',
        ];
    }

    public static function listing_options_select(): array {
        $opts = ['0' => '— Auto (WP Option Default) —'];
        $posts = get_posts([
            'post_type'      => 'jet-engine',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]);
        foreach ($posts as $p) {
            $opts[(string)$p->ID] = '#' . $p->ID . ' — ' . $p->post_title;
        }
        return $opts;
    }

    public static function query_options_select(): array {
        global $wpdb;
        $opts = ['0' => '— Auto (Query Registry Default) —'];
        $tbl = $wpdb->prefix . 'jet_post_types';
        $rows = $wpdb->get_results("SELECT id, labels FROM `{$tbl}` WHERE status='query' ORDER BY id ASC", ARRAY_A);
        foreach ((array)$rows as $r) {
            $lbl = @unserialize($r['labels']);
            $name = is_array($lbl) ? (string)($lbl['name'] ?? '') : '';
            $opts[(string)$r['id']] = 'Q#' . $r['id'] . ($name !== '' ? ' — ' . $name : '');
        }
        return $opts;
    }

    public static function render_configured(array $settings, int $fallback_tour = 0, int $fallback_rate = 0): string {
        if (!class_exists('MAD4B_Composite_Product_Configurator_Engine_V1')) return '';
        $tour_id = absint($settings['tour_id'] ?? 0);
        $rate_id = absint($settings['rate_id'] ?? 0);
        if ($rate_id <= 0 && $fallback_rate > 0) $rate_id = $fallback_rate;
        if ($tour_id <= 0) {
            $ctx_id = $fallback_tour > 0 ? $fallback_tour : absint(get_the_ID());
            if ($ctx_id > 0 && get_post_type($ctx_id) === 'tour-rates') {
                if ($rate_id <= 0) $rate_id = $ctx_id;
                $parent = absint(get_post_meta($ctx_id, 'related_tour_id', true));
                if ($parent <= 0 && function_exists('get_queried_object_id')) {
                    $qoid = absint(get_queried_object_id());
                    if ($qoid > 0 && get_post_type($qoid) !== 'tour-rates') $parent = $qoid;
                }
                $tour_id = $parent;
            } else {
                $tour_id = $ctx_id;
            }
        } elseif (get_post_type($tour_id) === 'tour-rates') {
            if ($rate_id <= 0) $rate_id = $tour_id;
            $tour_id = absint(get_post_meta($rate_id, 'related_tour_id', true));
        }

        $added_filters = [];
        foreach (self::listing_option_map() as $ctrl => $opt_key) {
            $val = absint($settings[$ctrl] ?? 0);
            if ($val > 0) {
                $cb = static function ($pre) use ($val) { return $val; };
                add_filter('pre_option_' . $opt_key, $cb, 50);
                $added_filters[] = ['pre_option_' . $opt_key, $cb];
            }
        }
        $q_overrides = [];
        foreach (self::query_key_map() as $ctrl => $q_key) {
            $val = absint($settings[$ctrl] ?? 0);
            if ($val > 0) $q_overrides[$q_key] = $val;
        }
        $q_cb = null;
        if ($q_overrides) {
            $q_cb = static function () use ($q_overrides) {
                static $guard = false;
                if ($guard) return false;
                $guard = true;
                $base = get_option('mad4b_tl_query_registry_v1', []);
                $guard = false;
                return array_merge(is_array($base) ? $base : [], $q_overrides);
            };
            add_filter('pre_option_mad4b_tl_query_registry_v1', $q_cb, 50);
        }

        $show_delta = ($settings['show_delta_bar'] ?? 'yes') === 'yes' ? 'yes' : 'no';
        $sync_ff    = ($settings['sync_fluent_forms'] ?? 'yes') === 'yes' ? 'yes' : 'no';
        $fire_ev    = ($settings['fire_events'] ?? 'yes') === 'yes' ? 'yes' : 'no';

        $render_opts = [
            'layout_mode'               => in_array($settings['layout_mode'] ?? 'slider', ['slider', 'grid', 'dropdown'], true) ? $settings['layout_mode'] : 'slider',
            'adults'                    => max(1, (int)($settings['adults'] ?? 2)),
            'currency'                  => strtoupper(trim((string)($settings['currency'] ?? 'USD'))) ?: 'USD',
            'enable_radio_select'       => ($settings['enable_radio_select'] ?? 'yes') === 'yes' ? 'yes' : 'no',
            'inject_road_transfers'     => ($settings['inject_road_transfers'] ?? 'yes') === 'yes' ? 'yes' : 'no',
            'inject_services'           => ($settings['inject_services'] ?? 'yes') === 'yes' ? 'yes' : 'no',
            'enable_card_accordion'     => ($settings['enable_card_accordion'] ?? 'yes') === 'yes' ? 'yes' : 'no',
            'accordion_default_state'   => in_array($settings['accordion_default_state'] ?? 'closed', ['open', 'closed'], true) ? ($settings['accordion_default_state'] ?? 'closed') : 'closed',
            'accordion_state_hotel'     => in_array($settings['accordion_state_hotel'] ?? 'closed', ['open', 'closed'], true) ? ($settings['accordion_state_hotel'] ?? 'closed') : 'closed',
            'accordion_state_cruise'    => in_array($settings['accordion_state_cruise'] ?? 'open', ['open', 'closed'], true) ? ($settings['accordion_state_cruise'] ?? 'open') : 'open',
            'accordion_state_transport' => in_array($settings['accordion_state_transport'] ?? 'closed', ['open', 'closed'], true) ? ($settings['accordion_state_transport'] ?? 'closed') : 'closed',
            'accordion_mobile_collapse' => ($settings['accordion_mobile_collapse'] ?? 'yes') === 'yes' ? 'yes' : 'no',
            'accordion_label'           => sanitize_text_field((string)($settings['accordion_label'] ?? 'Details, Specs & Schedule')) ?: 'Details, Specs & Schedule',
            'accent_color'              => !empty($settings['accent_color']) ? (string)$settings['accent_color'] : '#0f2e4a',
            'rail_color'                => !empty($settings['rail_color']) ? (string)$settings['rail_color'] : '#cbd5e1',
            // Canonical render_interactive_html keys + backward-compatible aliases
            'show_live_price_delta'     => $show_delta,
            'show_delta_bar'            => $show_delta,
            'sync_fluent_form'          => $sync_ff,
            'sync_fluent_forms'         => $sync_ff,
            'dispatch_custom_events'    => $fire_ev,
            'fire_events'               => $fire_ev,
        ];

        $assets = self::get_assets_once();

        try {
            $inner = MAD4B_Composite_Product_Configurator_Engine_V1::render_interactive_html($tour_id, $rate_id, $render_opts);
        } finally {
            foreach ($added_filters as [$hook, $cb]) {
                remove_filter($hook, $cb, 50);
            }
            if ($q_cb !== null) {
                remove_filter('pre_option_mad4b_tl_query_registry_v1', $q_cb, 50);
            }
        }

        return $assets
            . '<div class="mad4b-composite-configurator-wrap" data-widget="mad4b_composite_product_configurator" data-tour-id="' . esc_attr((string)$tour_id) . '" data-rate-id="' . esc_attr((string)$rate_id) . '">'
            . $inner
            . '</div>';
    }

    /**
     * Print configurator CSS + interactive JS once per PHP request,
     * with a client-side guard so AJAX lazy-loaded accordions remain safe and idempotent.
     */
    public static function get_assets_once(): string {
        static $printed = false;
        if ($printed) {
            return '';
        }
        $printed = true;
        if (!class_exists('MAD4B_Composite_Product_Configurator_Engine_V1') || !method_exists('MAD4B_Composite_Product_Configurator_Engine_V1', 'get_inline_assets')) {
            return '';
        }
        $raw = (string)MAD4B_Composite_Product_Configurator_Engine_V1::get_inline_assets();
        // Wrap inline JS listener registration with a window guard so AJAX re-renders never double-bind.
        $raw = str_replace(
            '<script id="mad4b-tl-v5-js">',
            '<script id="mad4b-tl-v5-js">if(!window.__mad4bTlV5Bound){window.__mad4bTlV5Bound=true;',
            $raw
        );
        $raw = str_replace('</script>', '}</script>', $raw);
        return $raw;
    }

    public static function register_shortcode(): void {
        add_shortcode('mad4b_composite_configurator', static function ($atts): string {
            $a = shortcode_atts([
                'tour_id'     => 0,
                'rate_id'     => 0,
                'layout_mode' => 'slider',
                'adults'      => 2,
                'currency'    => 'USD',
            ], (array)$atts, 'mad4b_composite_configurator');
            return self::render_configured($a, absint($a['tour_id']), absint($a['rate_id']));
        });
    }

    public static function register_widget($widgets_manager): void {
        if (!class_exists('\Elementor\Widget_Base')) return;
        self::define_widget_class();
        if (class_exists('MAD4B_Composite_Product_Configurator_Widget_V1')) {
            $widgets_manager->register(new MAD4B_Composite_Product_Configurator_Widget_V1());
        }
    }

    private static function define_widget_class(): void {
        if (class_exists('MAD4B_Composite_Product_Configurator_Widget_V1')) return;
        eval('class MAD4B_Composite_Product_Configurator_Widget_V1 extends \Elementor\Widget_Base {
            public function get_name(): string { return "mad4b_composite_product_configurator"; }
            public function get_title(): string { return "MAD4B Composite Product Configurator"; }
            public function get_icon(): string { return "eicon-product-meta"; }
            public function get_categories(): array { return ["mad4b-elements"]; }
            public function get_keywords(): array { return ["mad4b", "composite", "configurator", "commerce", "product", "stages", "rates"]; }
            protected function register_controls(): void {
                $this->start_controls_section("sec_context", ["label" => "Commerce Product Context"]);
                $this->add_control("tour_id", ["label" => "Product / Tour ID (0 = Auto)", "type" => \Elementor\Controls_Manager::NUMBER, "default" => 0]);
                $this->add_control("rate_id", ["label" => "Rate ID (0 = Auto)", "type" => \Elementor\Controls_Manager::NUMBER, "default" => 0]);
                $this->add_control("layout_mode", ["label" => "Stage Layout", "type" => \Elementor\Controls_Manager::SELECT, "default" => "slider", "options" => ["slider" => "Slider", "grid" => "Grid", "dropdown" => "Dropdown"]]);
                $this->add_control("adults", ["label" => "Default Adults", "type" => \Elementor\Controls_Manager::NUMBER, "default" => 2]);
                $this->add_control("currency", ["label" => "Default Currency", "type" => \Elementor\Controls_Manager::SELECT, "default" => "USD", "options" => ["USD" => "USD", "EUR" => "EUR", "EGP" => "EGP", "GBP" => "GBP"]]);
                $this->add_control("enable_radio_select", ["label" => "Enable Selection Radios", "type" => \Elementor\Controls_Manager::SWITCHER, "default" => "yes"]);
                $this->add_control("show_delta_bar", ["label" => "Show Live Price Delta Bar", "type" => \Elementor\Controls_Manager::SWITCHER, "default" => "yes"]);
                $this->add_control("sync_fluent_forms", ["label" => "Sync to Fluent Forms", "type" => \Elementor\Controls_Manager::SWITCHER, "default" => "yes"]);
                $this->add_control("fire_events", ["label" => "Emit JS Selection Events", "type" => \Elementor\Controls_Manager::SWITCHER, "default" => "yes"]);
                $this->end_controls_section();

                $lc = MAD4B_Composite_Product_Configurator_Loader_V1::listing_options_select();
                $this->start_controls_section("sec_je_listings", ["label" => "JetEngine Listing Templates (7)"]);
                $ll = [
                    "listing_stage_acc_id"  => "Stage Accordion Shell",
                    "listing_property_id"   => "Property / Hotel / Cruise Card",
                    "listing_unit_id"       => "Room / Unit Child Card",
                    "listing_transfer_id"   => "Included Transfer Card",
                    "listing_addon_id"      => "Optional Add-on Card",
                    "listing_extra_meal_id" => "Extra Meal & Supplement Card",
                    "listing_delta_bar_id"  => "Live Price Delta Bar",
                ];
                foreach (MAD4B_Composite_Product_Configurator_Loader_V1::listing_option_map() as $c => $ok) {
                    $d = (string)absint(get_option($ok, 0));
                    $this->add_control($c, ["label" => $ll[$c] ?? $c, "type" => \Elementor\Controls_Manager::SELECT, "default" => isset($lc[$d]) ? $d : "0", "options" => $lc]);
                }
                $this->end_controls_section();

                $qc = MAD4B_Composite_Product_Configurator_Loader_V1::query_options_select();
                $reg = get_option("mad4b_tl_query_registry_v1", []);
                $this->start_controls_section("sec_je_queries", ["label" => "JetEngine Query Builder Registry (6)"]);
                $ql = [
                    "query_tour_rates"      => "Tour Rates Query",
                    "query_properties"      => "Properties / Hotels Query",
                    "query_units"           => "Units / Rooms Query",
                    "query_transportations" => "Transportations Query",
                    "query_extras"          => "Tour Extras Query",
                    "query_extra_meals"     => "Extra Meals & Supplements Query",
                ];
                foreach (MAD4B_Composite_Product_Configurator_Loader_V1::query_key_map() as $c => $qk) {
                    $d = (string)absint($reg[$qk] ?? 0);
                    $this->add_control($c, ["label" => $ql[$c] ?? $c, "type" => \Elementor\Controls_Manager::SELECT, "default" => isset($qc[$d]) ? $d : "0", "options" => $qc]);
                }
                $this->end_controls_section();
            }
            protected function render(): void {
                echo MAD4B_Composite_Product_Configurator_Loader_V1::render_configured($this->get_settings_for_display());
            }
        }');
    }
}

MAD4B_Composite_Product_Configurator_Loader_V1::boot();
