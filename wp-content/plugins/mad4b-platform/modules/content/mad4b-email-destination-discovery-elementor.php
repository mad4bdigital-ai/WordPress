<?php
if (!defined('ABSPATH') || !class_exists('\\Elementor\\Widget_Base')) exit;
class MAD4B_Email_Destination_Discovery_Widget extends \Elementor\Widget_Base {
    public function get_name() { return 'mad4b_email_destination_discovery'; }
    public function get_title() { return 'MAD4B · Destination Discovery (Email & CRM)'; }
    public function get_icon() { return 'eicon-mail'; }
    public function get_categories() { return ['general']; }
    protected function register_controls() {
        $this->start_controls_section('content_section', ['label' => 'Content & Source']);
        $this->add_control('heading', ['label'=>'Heading','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'Explore the destination after your tour','dynamic'=>['active'=>true]]);
        $this->add_control('subtext', ['label'=>'Subtext','type'=>\Elementor\Controls_Manager::TEXTAREA,'default'=>'Suggestions are based on your destination. Dates, prices and availability require confirmation.','dynamic'=>['active'=>true]]);
        $this->add_control('tour_id', ['label'=>'Tour ID (0 = Auto / Dynamic Tag)','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'0','dynamic'=>['active'=>true]]);
        $this->add_control('destination_id', ['label'=>'Destination Term ID (0 = Auto)','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'0','dynamic'=>['active'=>true]]);
        $this->add_control('max_items', ['label'=>'Max items per group','type'=>\Elementor\Controls_Manager::NUMBER,'min'=>1,'max'=>10,'default'=>4]);
        $this->add_control('render_mode', ['label'=>'Render Mode','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'email_table','options'=>['email_table'=>'Email-Safe Table (WooCommerce / FluentCRM)','web_card'=>'Web Card (Preview / Page)']]);
        $this->add_control('cta_label', ['label'=>'CTA Label','type'=>\Elementor\Controls_Manager::TEXT,'default'=>'View details']);
        $this->add_control('accent_color', ['label'=>'Accent Color','type'=>\Elementor\Controls_Manager::COLOR,'default'=>'#164a53']);
        $this->add_control('bg_color', ['label'=>'Background Color','type'=>\Elementor\Controls_Manager::COLOR,'default'=>'#f8fafc']);
        $this->end_controls_section();
    }
    protected function render() {
        $st = $this->get_settings_for_display();
        echo \MAD4B_Email_Destination_Discovery_V1::render_block([
            'heading'=>(string)($st['heading']??''),'subtext'=>(string)($st['subtext']??''),
            'tour_id'=>absint($st['tour_id']??0),'destination_id'=>absint($st['destination_id']??0),
            'max_items'=>absint($st['max_items']??4),'render_mode'=>(string)($st['render_mode']??'email_table'),
            'cta_label'=>(string)($st['cta_label']??'View details'),'accent_color'=>(string)($st['accent_color']??'#164a53'),
            'bg_color'=>(string)($st['bg_color']??'#f8fafc'),
        ]);
    }
}
