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

add_action('elementor/element/after_section_end', static function ($element) {
    static $seen_rate;
    if (!is_object($element) || !method_exists($element, 'start_controls_section')) return;
    $seen_rate ??= new \WeakMap();
    if (isset($seen_rate[$element])) return;
    if (method_exists($element, 'get_controls') && array_key_exists('mad4b_rate_slot_role', (array) $element->get_controls())) return;
    $seen_rate[$element] = true;
    $element->start_controls_section('mad4b_rate_display_section', [
        'label' => __('Tour rate display role', 'mad4b-commerce'),
        'tab' => \Elementor\Controls_Manager::TAB_ADVANCED,
    ]);
    $element->add_control('mad4b_rate_slot_role', [
        'label' => __('Rate semantic role', 'mad4b-commerce'),
        'type' => \Elementor\Controls_Manager::SELECT,
        'default' => '',
        'options' => [
            '' => __('None', 'mad4b-commerce'),
            'rate_listing' => __('Tour rate listing root', 'mad4b-commerce'),
            'price_row' => __('Price row (hide when empty)', 'mad4b-commerce'),
            'period_row' => __('Rate period row', 'mad4b-commerce'),
        ],
        'description' => __('Bind tour rate presentation styles semantically without relying on template or element IDs.', 'mad4b-commerce'),
    ]);
    $element->end_controls_section();
}, 26);

add_action('elementor/frontend/before_render', static function ($element) {
    if (!method_exists($element, 'get_settings') || !method_exists($element, 'add_render_attribute')) return;
    if (method_exists($element, 'get_data')) {
        $raw = $element->get_data();
        if (is_array($raw) && isset($raw['settings']) && is_array($raw['settings'])
            && !array_key_exists('mad4b_rate_slot_role', $raw['settings'])) return;
    }
    $role = (string) $element->get_settings('mad4b_rate_slot_role');
    if (in_array($role, ['rate_listing', 'price_row', 'period_row'], true)) {
        $element->add_render_attribute('_wrapper', 'data-mad4b-rate-role', $role);
    }
}, 110);

add_action('wp_head', static function () {
    if (is_admin() || wp_doing_ajax()) return;
    echo '<style id="mad4b-rate-semantic-display">'
        . '[data-mad4b-rate-role="rate_listing"] .tour-native-price .elementor-heading-title{font-size:clamp(13px,1vw,15px);line-height:1.35;overflow-wrap:anywhere}'
        . '[data-mad4b-rate-role="rate_listing"] .tour-native-price--previous .elementor-heading-title{text-decoration:line-through;font-weight:400}'
        . '[data-mad4b-rate-role="period_row"]{display:flex;flex-flow:row wrap;align-items:center;column-gap:10px;row-gap:3px}'
        . '[data-mad4b-rate-role="price_row"]:not(:has(.tour-native-price-amount)){display:none!important}'
        . '</style>' . "\n";
}, 95);
