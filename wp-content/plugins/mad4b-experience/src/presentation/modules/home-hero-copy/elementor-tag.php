<?php
/** Elementor loads this only after dynamic tags are initialized. */
defined('ABSPATH') || exit;
class MAD4B_Experience_Home_Hero_Tag extends \Elementor\Core\DynamicTags\Tag {
    public function get_name() { return 'mad4b-home-hero-copy'; }
    public function get_title() { return 'MAD4B Home Hero · Look & Feel'; }
    public function get_group() { return 'site'; }
    public function get_categories() { return ['text']; }
    protected function register_controls() {
        $this->add_control('field', [
            'label' => 'Home Page field',
            'type' => \Elementor\Controls_Manager::SELECT,
            'options' => [
                'headline' => 'Home Page · Hero Headline',
                'subtitle' => 'Home Page · Hero Subtitle',
            ],
            'default' => 'headline',
        ]);
    }
    public function render() {
        echo esc_html(MAD4B_Experience_Home_Hero_V1::copy((string)$this->get_settings('field')));
    }
}
