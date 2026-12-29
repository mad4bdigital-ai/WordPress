<?php
/**
 * MAD4B Stage Timeline V5 — Legacy Elementor Widget & Dynamic Tag Compatibility Shell
 * Shared engine moved to mad4b-composite-product-configurator-engine-v1.php.
 */
if (!defined("ABSPATH")) {
    exit;
}

if (!class_exists('MAD4B_Composite_Product_Configurator_Engine_V1', false)) {
    require_once __DIR__ . '/mad4b-composite-product-configurator-engine-v1.php';
}

if (!class_exists('MAD4B_Stage_Timeline_Addon_V1', false)) {
    class MAD4B_Stage_Timeline_Addon_V1 extends MAD4B_Composite_Product_Configurator_Engine_V1 {}
}

function mad4b_define_stage_timeline_widget_v1() {
    if (!class_exists("\\Elementor\\Widget_Base") || class_exists("MAD4B_Stage_Timeline_Widget_V1", false)) { return; }
    class MAD4B_Stage_Timeline_Widget_V1 extends \Elementor\Widget_Base {
        public function get_name() { return "mad4b_stage_timeline"; }
        public function get_title() { return "MAD4B Stage Timeline"; }
        public function get_icon() { return "eicon-time-line"; }
        public function get_categories() { return ["mad4b-elements", "general"]; }
        public function get_keywords() { return ["timeline", "stage", "slider", "dropdown", "accordion", "jetengine", "listing", "mad4b"]; }

        protected function register_controls() {
            $this->start_controls_section("section_content", ["label" => "Timeline Source & Mode"]);
            $this->add_control("tour_id", [
                "label" => "Tour ID (optional, auto-detects listing post)",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "",
                "dynamic" => ["active" => true],
            ]);
            $this->add_control("rate_id", [
                "label" => "Rate ID (optional)",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "",
                "dynamic" => ["active" => true],
            ]);
            $this->add_control("layout_mode", [
                "label" => "Options Layout Mode",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "slider",
                "options" => [
                    "slider" => "Horizontal Slider Mode",
                    "grid" => "Vertical / Grid Mode",
                    "dropdown" => "Compact Dropdown Mode (Select)",
                ],
            ]);
            $this->add_control("card_mode", [
                "label" => "Option Card Renderer",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "builtin",
                "options" => [
                    "builtin" => "Built-in Layered Card (Parity)",
                    "jet_listing" => "JetEngine Listing Template",
                ],
            ]);
            $this->add_control("jet_listing_id", [
                "label" => "JetEngine Listing (Optional)",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "",
                "options" => MAD4B_Stage_Timeline_Addon_V1::get_jetengine_listing_options(),
                "condition" => ["card_mode" => "jet_listing"],
            ]);
            $this->add_control("inject_road_transfers", [
                "label" => "Inject Road Transfers (Additive)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("inject_services", [
                "label" => "Inject Included & Optional Services (Additive)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("enable_radio_select", [
                "label" => "Enable Option Selection Radio",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("show_live_price_delta", [
                "label" => "Show Live Price Delta Bar",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("enable_card_accordion", [
                "label" => "Enable Inner Card Accordion",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("accordion_default_state", [
                "label" => "Accordion Fallback Default",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_hotel", [
                "label" => "Accordion State: Hotel",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_cruise", [
                "label" => "Accordion State: Nile Cruise",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "open",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_state_transport", [
                "label" => "Accordion State: Transport",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "closed",
                "options" => ["closed" => "Collapsed", "open" => "Expanded"],
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_mobile_collapse", [
                "label" => "Auto-Collapse Accordions on Mobile (<=768px)",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("accordion_label", [
                "label" => "Accordion Heading Label",
                "type" => \Elementor\Controls_Manager::TEXT,
                "default" => "Details, Specs & Schedule",
                "condition" => ["enable_card_accordion" => "yes"],
            ]);
            $this->add_control("sync_fluent_form", [
                "label" => "Sync Selections to Fluent Form #6",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->add_control("dispatch_custom_events", [
                "label" => "Dispatch Selection JS Events",
                "type" => \Elementor\Controls_Manager::SWITCHER,
                "default" => "yes",
            ]);
            $this->end_controls_section();

            $this->start_controls_section("section_style", [
                "label" => "Timeline Layer & Style",
                "tab" => \Elementor\Controls_Manager::TAB_STYLE,
            ]);
            $this->add_control("accent_color", [
                "label" => "Accent / Node Color",
                "type" => \Elementor\Controls_Manager::COLOR,
                "default" => "#0f2e4a",
            ]);
            $this->add_control("rail_color", [
                "label" => "Timeline Rail Color",
                "type" => \Elementor\Controls_Manager::COLOR,
                "default" => "#cbd5e1",
            ]);
            $this->end_controls_section();
        }

        protected function render() {
            $s = $this->get_settings_for_display();
            $raw_tour_id = !empty($s["tour_id"]) ? (int)$s["tour_id"] : (int)get_the_ID();
            $raw_rate_id = !empty($s["rate_id"]) ? (int)$s["rate_id"] : 0;
            [$tour_id, $rate_id] = MAD4B_Stage_Timeline_Addon_V1::resolve_context_ids($raw_tour_id, $raw_rate_id);

            static $assets_printed = false;
            if (!$assets_printed) {
                $assets_printed = true;
                echo MAD4B_Stage_Timeline_Addon_V1::get_inline_assets();
            }

            echo MAD4B_Stage_Timeline_Addon_V1::render_interactive_html($tour_id, $rate_id, [
                "layout_mode" => $s["layout_mode"] ?? "slider",
                "card_mode" => $s["card_mode"] ?? "builtin",
                "jet_listing_id" => $s["jet_listing_id"] ?? 0,
                "inject_road_transfers" => $s["inject_road_transfers"] ?? "yes",
                "inject_services" => $s["inject_services"] ?? "yes",
                "enable_radio_select" => $s["enable_radio_select"] ?? "yes",
                "show_live_price_delta" => $s["show_live_price_delta"] ?? "yes",
                "enable_card_accordion" => $s["enable_card_accordion"] ?? "yes",
                "accordion_default_state" => $s["accordion_default_state"] ?? "closed",
                "accordion_state_hotel" => $s["accordion_state_hotel"] ?? "closed",
                "accordion_state_cruise" => $s["accordion_state_cruise"] ?? "open",
                "accordion_state_transport" => $s["accordion_state_transport"] ?? "closed",
                "accordion_mobile_collapse" => $s["accordion_mobile_collapse"] ?? "yes",
                "accordion_label" => $s["accordion_label"] ?? "Details, Specs & Schedule",
                "sync_fluent_form" => $s["sync_fluent_form"] ?? "yes",
                "dispatch_custom_events" => $s["dispatch_custom_events"] ?? "yes",
                "accent_color" => !empty($s["accent_color"]) ? $s["accent_color"] : "#0f2e4a",
                "rail_color" => !empty($s["rail_color"]) ? $s["rail_color"] : "#cbd5e1",
            ]);
        }
    }
}

function mad4b_define_stage_timeline_dynamic_tag_v1() {
    if (!class_exists("\\Elementor\\Core\\DynamicTags\\Tag") || class_exists("MAD4B_Stage_Timeline_Dynamic_Tag_V1", false)) { return; }
    class MAD4B_Stage_Timeline_Dynamic_Tag_V1 extends \Elementor\Core\DynamicTags\Tag {
        public function get_name() { return "mad4b-stage-timeline-tag"; }
        public function get_title() { return "MAD4B Stage Timeline Data"; }
        public function get_group() { return "mad4b-elements"; }
        public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }

        protected function register_controls() {
            $this->add_control("field", [
                "label" => "Output Field",
                "type" => \Elementor\Controls_Manager::SELECT,
                "default" => "count",
                "options" => [
                    "count" => "Stage Count",
                    "options_count" => "Total Options Count",
                    "summary" => "Sequential Summary",
                ],
            ]);
        }

        public function render() {
            $field = $this->get_settings("field") ?: "count";
            [$dt_tour_id, $dt_rate_id] = MAD4B_Stage_Timeline_Addon_V1::resolve_context_ids((int)get_the_ID(), 0);
            $stages = MAD4B_Stage_Timeline_Addon_V1::build_timeline_stages($dt_tour_id, $dt_rate_id);
            if ($field === "count") {
                echo count($stages);
                return;
            }
            if ($field === "options_count") {
                $total = 0;
                foreach ($stages as $st) $total += count($st["options"]);
                echo $total;
                return;
            }
            $parts = array_map(function($st) {
                return $st["order"] . ". " . $st["destination"] . " (" . $st["type_label"] . ")";
            }, $stages);
            echo esc_html(implode(" → ", $parts));
        }
    }
}

// Engine booted via MAD4B_Composite_Product_Configurator_Engine_V1::boot();

// Native Property Extras Mode Control (defaults to optional; prevents auto-locking extra meals as included/mandatory)
add_action('add_meta_boxes_properties', static function (): void {
    add_meta_box(
        'mad4b_property_extras_mode_box',
        'Extras — Extra Meals & Supplements Mode',
        static function ($post): void {
            wp_nonce_field('mad4b_prop_extras_mode_save', 'mad4b_prop_extras_mode_nonce');
            $mode = (string) get_post_meta($post->ID, 'mad4b_extra_meal_mode', true);
            if (!in_array($mode, ['optional', 'mandatory', 'included'], true)) $mode = 'optional';
            echo '<p style="margin:0 0 8px;">Controls how Extra Meals &amp; Supplements appear inside Stage Timeline &amp; Composite Product Configurator and sync with Fluent Form #6:</p>';
            echo '<select name="mad4b_extra_meal_mode" style="min-width:260px;">';
            echo '<option value="optional"' . selected($mode, 'optional', false) . '>Optional Add-on (Default — customer chooses)</option>';
            echo '<option value="mandatory"' . selected($mode, 'mandatory', false) . '>Mandatory (Checked &amp; Locked)</option>';
            echo '<option value="included"' . selected($mode, 'included', false) . '>Included (Explicitly included in rate)</option>';
            echo '</select>';
        },
        'properties',
        'normal',
        'default'
    );
});
add_action('save_post_properties', static function ($post_id): void {
    if (!isset($_POST['mad4b_prop_extras_mode_nonce']) || !wp_verify_nonce((string)$_POST['mad4b_prop_extras_mode_nonce'], 'mad4b_prop_extras_mode_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    $mode = isset($_POST['mad4b_extra_meal_mode']) ? sanitize_key((string)$_POST['mad4b_extra_meal_mode']) : 'optional';
    if (!in_array($mode, ['optional', 'mandatory', 'included'], true)) $mode = 'optional';
    update_post_meta($post_id, 'mad4b_extra_meal_mode', $mode);
});


// Native Transportation Vehicle Capacity & Luggage Overflow Mode Control
add_action('add_meta_boxes_transportations', static function (): void {
    add_meta_box(
        'mad4b_transport_capacity_box',
        'MAD4B Vehicle Capacity & Luggage Overflow',
        static function ($post): void {
            wp_nonce_field('mad4b_tr_cap_save', 'mad4b_tr_cap_nonce');
            $sc = (string) get_post_meta($post->ID, 'mad4b_seat_capacity', true);
            $bc = (string) get_post_meta($post->ID, 'mad4b_luggage_capacity', true);
            $om = (string) get_post_meta($post->ID, 'mad4b_overflow_mode', true);
            if (!in_array($om, ['separate_vehicle', 'seat_swap'], true)) $om = 'separate_vehicle';
            $bps = max(1, (int) get_post_meta($post->ID, 'mad4b_bags_per_seat', true));
            echo '<p style="margin:0 0 8px;">Controls exact vehicle count calculation on Stage Timeline &amp; Fluent Form #6:</p>';
            echo '<table class="form-table" style="margin:0;"><tr><th>Seat Capacity</th><td><input type="number" min="1" name="mad4b_seat_capacity" value="' . esc_attr($sc) . '" placeholder="e.g. 3 for Sedan" /></td></tr>';
            echo '<tr><th>Trunk Luggage Capacity</th><td><input type="number" min="0" name="mad4b_luggage_capacity" value="' . esc_attr($bc) . '" placeholder="e.g. 3 bags" /></td></tr>';
            echo '<tr><th>Luggage Overflow Mode</th><td><select name="mad4b_overflow_mode">';
            echo '<option value="separate_vehicle"' . selected($om, 'separate_vehicle', false) . '>Separate Vehicle (Strict: max(ceil(pax/seats), ceil(bags/trunk)))</option>';
            echo '<option value="seat_swap"' . selected($om, 'seat_swap', false) . '>Flexible Seat-to-Luggage Swap (Extra bags use free passenger seats)</option>';
            echo '</select></td></tr>';
            echo '<tr><th>Extra Bags per Free Seat</th><td><input type="number" min="1" max="5" name="mad4b_bags_per_seat" value="' . esc_attr((string)$bps) . '" /></td></tr></table>';
        },
        'transportations',
        'normal',
        'default'
    );
});
add_action('save_post_transportations', static function ($post_id): void {
    if (!isset($_POST['mad4b_tr_cap_nonce']) || !wp_verify_nonce((string)$_POST['mad4b_tr_cap_nonce'], 'mad4b_tr_cap_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['mad4b_seat_capacity']) && $_POST['mad4b_seat_capacity'] !== '') {
        update_post_meta($post_id, 'mad4b_seat_capacity', (string) max(1, (int)$_POST['mad4b_seat_capacity']));
    }
    if (isset($_POST['mad4b_luggage_capacity']) && $_POST['mad4b_luggage_capacity'] !== '') {
        update_post_meta($post_id, 'mad4b_luggage_capacity', (string) max(0, (int)$_POST['mad4b_luggage_capacity']));
    }
    $om = isset($_POST['mad4b_overflow_mode']) ? sanitize_key((string)$_POST['mad4b_overflow_mode']) : 'separate_vehicle';
    if (!in_array($om, ['separate_vehicle', 'seat_swap'], true)) $om = 'separate_vehicle';
    update_post_meta($post_id, 'mad4b_overflow_mode', $om);
    update_post_meta($post_id, 'mad4b_bags_per_seat', (string) max(1, min(5, (int)($_POST['mad4b_bags_per_seat'] ?? 1))));
});
