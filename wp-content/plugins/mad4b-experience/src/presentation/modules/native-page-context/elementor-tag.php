<?php
defined('ABSPATH') || exit;
class MAD4B_Experience_Page_Context_Dynamic_Tag extends \Elementor\Core\DynamicTags\Tag {
    public function get_name(){return 'mad4b-page-context';}
    public function get_title(){return 'MAD4B Page Context · Native Heading/Intro';}
    public function get_group(){return 'site';}
    public function get_categories(){return ['text'];}
    protected function register_controls(){
        $this->add_control('field',[
            'label'=>'Display field',
            'type'=>\Elementor\Controls_Manager::SELECT,
            'options'=>['heading'=>'Presentation H1','intro'=>'Presentation Introduction'],
            'default'=>'heading'
        ]);
    }
    public function render(){
        echo esc_html(MAD4B_Experience_Page_Context_V1::text_field((string)$this->get_settings('field')));
    }
}
