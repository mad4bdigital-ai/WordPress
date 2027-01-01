<?php
if (!defined('ABSPATH') || !class_exists('\\Elementor\\Core\\DynamicTags\\Tag')) exit;
class MAD4B_Tag_Discovery_Tour_ID extends \Elementor\Core\DynamicTags\Tag {
    public function get_name() { return 'mad4b_discovery_tour_id'; }
    public function get_title() { return 'MAD4B Discovery Tour ID'; }
    public function get_group() { return 'mad4b-email-crm'; }
    public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }
    public function render() { echo (int) \MAD4B_Email_Destination_Discovery_V1::resolve_tour_id(); }
}
class MAD4B_Tag_Discovery_Destination_Name extends \Elementor\Core\DynamicTags\Tag {
    public function get_name() { return 'mad4b_discovery_destination_name'; }
    public function get_title() { return 'MAD4B Discovery Destination Name'; }
    public function get_group() { return 'mad4b-email-crm'; }
    public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }
    public function render() {
        $tid = \MAD4B_Email_Destination_Discovery_V1::resolve_tour_id();
        $did = \MAD4B_Email_Destination_Discovery_V1::resolve_destination_id($tid);
        $term = $did ? get_term($did, 'destinations') : null;
        echo ($term instanceof \WP_Term) ? esc_html($term->name) : '';
    }
}
class MAD4B_Tag_Discovery_Email_Block extends \Elementor\Core\DynamicTags\Tag {
    public function get_name() { return 'mad4b_discovery_email_block'; }
    public function get_title() { return 'MAD4B Discovery Email HTML Block'; }
    public function get_group() { return 'mad4b-email-crm'; }
    public function get_categories() { return [\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY]; }
    public function render() { echo \MAD4B_Email_Destination_Discovery_V1::render_block(['render_mode' => 'email_table']); }
}
