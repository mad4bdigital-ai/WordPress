<?php
/**
 * MAD4B native Elementor route navigator widget.
 * Keeps JetAccordion, JetTabs, JetEngine listings as the authoritative view.
 */
defined('ABSPATH') || exit;
if (!class_exists('\Elementor\Widget_Base') || class_exists('MAD4B_Elementor_Itinerary_Route_Widget_V1', false)) return;

final class MAD4B_Elementor_Itinerary_Route_Widget_V1 extends \Elementor\Widget_Base {
    public function get_name(): string { return 'mad4b-itinerary-route'; }
    public function get_title(): string { return esc_html__('MAD4B Itinerary Route', 'mad4b'); }
    public function get_icon(): string { return 'eicon-navigation-horizontal'; }
    public function get_categories(): array { return ['general']; }
    public function get_keywords(): array { return ['itinerary','route','timeline','program','jetengine','accordion','cruise']; }
    public function get_style_depends(): array { return ['mad4b-itinerary-route']; }
    public function get_script_depends(): array { return ['mad4b-itinerary-route']; }

    protected function register_controls(): void {
        $C='\Elementor\Controls_Manager';
        $this->start_controls_section('route_content', [
            'label'=>esc_html__('Route content', 'mad4b'),
            'tab'=>\Elementor\Controls_Manager::TAB_CONTENT
        ]);
        $this->add_control('route_context', [
            'label'=>esc_html__('Source context', 'mad4b'),
            'type'=>$C::SELECT,
            'default'=>'tour',
            'options'=>[
                'tour'=>esc_html__('Tour itinerary / stages', 'mad4b'),
                'program'=>esc_html__('Cruise Program taxonomy', 'mad4b')
            ],
            'description'=>esc_html__('Uses the original JetAccordion or JetEngine cards from this Elementor template. No manual day list.', 'mad4b')
        ]);
        foreach([
            'heading_text'=>[esc_html__('Heading','mad4b'),''],
            'hint_text'=>[esc_html__('Helper text','mad4b'),''],
            'day_text'=>[esc_html__('Day label','mad4b'),''],
            'stage_text'=>[esc_html__('Stage label','mad4b'),''],
        ] as $key=>$params) {
            $this->add_control($key, [
                'label'=>$params[0],
                'type'=>$C::TEXT,
                'default'=>$params[1],
                'dynamic'=>['active'=>true],
                'label_block'=>true,
                'description'=>$key==='heading_text'?esc_html__('Leave blank to use the current WPML language.', 'mad4b'):''
            ]);
        }
        $this->end_controls_section();

        $this->start_controls_section('route_style', [
            'label'=>esc_html__('Route appearance','mad4b'),
            'tab'=>\Elementor\Controls_Manager::TAB_STYLE
        ]);
        $this->add_control('ink_color', [
            'label'=>esc_html__('Text color','mad4b'),
            'type'=>$C::COLOR,
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'--route-ink:{{VALUE}}']
        ]);
        $this->add_control('gold_color', [
            'label'=>esc_html__('Accent color','mad4b'),
            'type'=>$C::COLOR,
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'--route-gold:{{VALUE}}']
        ]);
        $this->add_control('border_color', [
            'label'=>esc_html__('Border color','mad4b'),
            'type'=>$C::COLOR,
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'--route-border:{{VALUE}}']
        ]);
        $this->add_control('surface_color', [
            'label'=>esc_html__('Background','mad4b'),
            'type'=>$C::COLOR,
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'background-color:{{VALUE}}']
        ]);
        $this->add_responsive_control('route_padding', [
            'label'=>esc_html__('Padding','mad4b'),
            'type'=>$C::DIMENSIONS,
            'size_units'=>['px','em','rem'],
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}']
        ]);
        $this->add_responsive_control('route_radius', [
            'label'=>esc_html__('Border radius','mad4b'),
            'type'=>$C::DIMENSIONS,
            'size_units'=>['px','em','rem'],
            'selectors'=>['{{WRAPPER}} .mad4b-itinerary-route'=>'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}']
        ]);
        $this->add_group_control(\Elementor\Group_Control_Typography::get_type(), [
            'name'=>'route_label_font',
            'label'=>esc_html__('Route labels','mad4b'),
            'selector'=>'{{WRAPPER}} .mad4b-itinerary-route__name'
        ]);
        $this->end_controls_section();
    }

    protected function render(): void {
        $settings=$this->get_settings_for_display();
        echo MAD4B_Itinerary_Route_Navigator_V1::render([
            'context'=>sanitize_key((string)($settings['route_context']??'tour')),
            'heading_text'=>sanitize_text_field((string)($settings['heading_text']??'')),
            'hint_text'=>sanitize_text_field((string)($settings['hint_text']??'')),
            'day_text'=>sanitize_text_field((string)($settings['day_text']??'')),
            'stage_text'=>sanitize_text_field((string)($settings['stage_text']??'')),
        ]);
    }
}
