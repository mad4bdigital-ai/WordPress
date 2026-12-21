<?php
namespace MAD4B\TourControls;
defined('ABSPATH') || exit;

add_action('elementor/widgets/register',static function($manager){
    $manager->register(new class extends \Elementor\Widget_Base {
        public function get_name(){return 'mad4b-extra-all';}
        public function get_title(){return __('Select all tour activities','mad4b-commerce');}
        public function get_icon(){return 'eicon-check-box';}
        public function get_categories(){return ['general'];}
        public function is_dynamic_content(): bool {return true;}
        protected function register_controls(){
            $this->start_controls_section('activities',['label'=>__('Activities','mad4b-commerce')]);
            $this->add_control('hide_count',['label'=>__('Hide selection count','mad4b-commerce'),
                'type'=>\Elementor\Controls_Manager::SWITCHER,'default'=>'','return_value'=>'yes',
                'selectors_dictionary'=>['yes'=>'none'],
                'selectors'=>['{{WRAPPER}} .mad4b-extra-select-all-status'=>'display:{{VALUE}};']]);
            $this->end_controls_section();
        }
        protected function render(){
            if (is_callable(['MAD4B_Extra_Form6_Preferences_V1','bulk_shortcode'])) {
                echo \MAD4B_Extra_Form6_Preferences_V1::bulk_shortcode();
            }
        }
    });
});

add_action('elementor/element/after_section_end',static function($widget){
    static $seen;
    if (!($widget instanceof \Elementor\Widget_Base) || $widget->get_name()!=='jet-smart-filters-date-range') return;
    $seen ??= new \WeakMap();
    if (isset($seen[$widget])) return;
    $seen[$widget]=true;
    $widget->start_controls_section('mad4b_date_binding',['label'=>__('Tour date binding','mad4b-commerce')]);
    $widget->add_control('mad4b_date_role',[
        'type'=>\Elementor\Controls_Manager::SELECT,'default'=>'auto',
        'label'=>__('Date field role','mad4b-commerce'),
        'options'=>['auto'=>__('Detect by query','mad4b-commerce'),'rates'=>__('Tour rate period','mad4b-commerce'),'native'=>__('Standard JetSmartFilters','mad4b-commerce')],
    ]);
    $widget->end_controls_section();
},21);
add_action('elementor/frontend/widget/before_render',static function($widget){
    if($widget->get_name()!=='jet-smart-filters-date-range')return;
    $role=$widget->get_settings_for_display('mad4b_date_role');
    if(in_array($role,['native','rates'],true))$widget->add_render_attribute('_wrapper','data-mad4b-date-role',$role);
});

add_action('elementor/element/jet-ajax-search/section_search_form_settings/before_section_end',static function($element){
    if(!class_exists('Elementor\\Controls_Manager'))return;
    if(method_exists($element,'get_controls') && array_key_exists('mad4b_travel_date_enabled',(array)$element->get_controls()))return;
    $element->add_control('mad4b_travel_date_enabled',[
        'label'=>__('Enable travel date','mad4b-commerce'),
        'type'=>\Elementor\Controls_Manager::SWITCHER,'label_on'=>'Yes','label_off'=>'No',
        'return_value'=>'yes','default'=>'',
        'description'=>__('Share the selected travel date with Tour Search, Archive Filters and booking enquiry.','mad4b-commerce'),
    ]);
},40);
add_action('elementor/frontend/widget/before_render',static function($element){
    if(!is_object($element)||$element->get_name()!=='jet-ajax-search')return;
    $settings=$element->get_settings_for_display();
    if(($settings['mad4b_travel_date_enabled']??'')==='yes'){
        $element->add_render_attribute('_wrapper','data-mad4b-travel-date-search','1');
    }
},15);
