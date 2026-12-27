<?php
namespace Elementor {
    class Controls_Manager { const SWITCHER='switcher'; const SELECT='select'; const TAB_ADVANCED='advanced'; }
    class Widget_Base {
        public array $controls=[], $attributes=[], $settings=[], $sections=[], $raw_settings=[];
        public string $name='other';
        public function get_name(){return $this->name;}
        public function start_controls_section($id,$args){if(isset($this->sections[$id]))throw new \RuntimeException('duplicate section');$this->sections[$id]=$args;}
        public function end_controls_section(){foreach($GLOBALS['hooks']['elementor/element/after_section_end']??[] as $fn)$fn($this);}
        public function add_control($id,$args){if(isset($this->controls[$id]))throw new \RuntimeException('duplicate control');$this->controls[$id]=$args;}
        public function get_controls(){return $this->controls;}
        public function get_settings($key){return $this->settings[$key]??null;}
        public function get_data(){return ['settings'=>$this->raw_settings];}
        public function get_settings_for_display($key=null){return $key===null?$this->settings:($this->settings[$key]??null);}
        public function add_render_attribute($scope,$key,$value){$this->attributes[$scope][$key]=$value;}
        public function fixture_controls(){$this->register_controls();}
        public function fixture_render(){ob_start();$this->render();return ob_get_clean();}
    }
}
namespace {
    define('ABSPATH','/fixture/');
    define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
    $GLOBALS['hooks']=[];
    function add_action($hook,$callback,$priority=10,$accepted_args=1){$GLOBALS['hooks'][$hook][]=$callback;}
    function add_filter($hook,$callback,$priority=10,$accepted_args=1){return add_action($hook,$callback,$priority,$accepted_args);}
    function __($value,$domain){return $value;}
    function is_admin(){return $GLOBALS['fixture_admin']??false;}
    function wp_doing_ajax(){return $GLOBALS['fixture_ajax']??false;}
    function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
    require dirname(__DIR__).'/modules/presentation/tour-widget-controls.php';
    require dirname(__DIR__,4).'/wp-content/plugins/mad4b-platform/modules/infra/481-mad4b-travel-date-presentation.php';
    $manager=new class {public array $widgets=[];public function register($w){$this->widgets[$w->get_name()]=$w;}};
    foreach($GLOBALS['hooks']['elementor/widgets/register'] as $fn)$fn($manager);
    check(array_keys($manager->widgets)===['mad4b-extra-all'],'native_registration');
    $w=$manager->widgets['mad4b-extra-all'];
    check($w->is_dynamic_content()===true,'dynamic_content');
    $w->fixture_controls();
    check($w->controls['hide_count']['selectors_dictionary']===['yes'=>'none'],'hide_count_control');
    check($w->fixture_render()==='','missing_provider_safe');
    class_alias(FixtureForm6::class,'MAD4B_Extra_Form6_Preferences_V1');
    check($w->fixture_render()==='fixture-selection','native_provider_delegation');
    $date=new \Elementor\Widget_Base();$date->name='jet-smart-filters-date-range';
    $other=new \Elementor\Widget_Base();
    $hook=$GLOBALS['hooks']['elementor/element/after_section_end'][0];
    $hook($date);$hook($date);$hook($other);
    check(array_keys($date->controls)===['mad4b_date_role','mad4b_rate_slot_role'],'date_control_once');
    check($date->controls['mad4b_date_role']['default']==='auto','date_default_auto');
    check(array_keys($date->controls['mad4b_date_role']['options'])===['auto','rates','native'],'date_roles');
    check($other->controls===[],'unrelated_widget_untouched');
    $render=$GLOBALS['hooks']['elementor/frontend/widget/before_render'][0];
    foreach(['auto','rates','native','invalid'] as $role){
        $date->attributes=[];$date->settings=['mad4b_date_role'=>$role];$render($date);
        check(($date->attributes['_wrapper']['data-mad4b-date-role']??null)===(in_array($role,['rates','native'],true)?$role:null),'render_'.$role);
    }
    $other->settings=['mad4b_date_role'=>'rates'];$render($other);
    check($other->attributes===[],'unrelated_render_untouched');
    // Verify the native search control and rendered semantic marker, not merely source strings.
    $search=new \Elementor\Widget_Base();$search->name='jet-ajax-search';
    $register=$GLOBALS['hooks']['elementor/element/jet-ajax-search/section_search_form_settings/before_section_end']??[];
    check(count($register)===2,'commerce_and_mu_travel_date_callbacks_loaded');
    foreach($register as $fn){$fn($search);$fn($search);}
    check(array_keys($search->controls)===['mad4b_travel_date_enabled'],'travel_date_control_once');
    check($search->controls['mad4b_travel_date_enabled']['default']==='' &&
        $search->controls['mad4b_travel_date_enabled']['return_value']==='yes','travel_date_disabled_default');
    $reverseSearch=new \Elementor\Widget_Base();$reverseSearch->name='jet-ajax-search';
    foreach(array_reverse($register) as $fn)$fn($reverseSearch);
    check(array_keys($reverseSearch->controls)===['mad4b_travel_date_enabled'],'travel_date_control_once_when_callback_order_reverses');
    $renders=$GLOBALS['hooks']['elementor/frontend/widget/before_render']??[];
    foreach(['yes','no','',null] as $enabled){
        $search->settings=$enabled===null?[]:['mad4b_travel_date_enabled'=>$enabled];
        $search->attributes=[];
        foreach($renders as $fn)$fn($search);
        check(($search->attributes['_wrapper']['data-mad4b-travel-date-search']??null)===($enabled==='yes'?'1':null),
            'travel_date_marker_'.($enabled===null?'absent':($enabled===''?'empty':$enabled)));
    }
    $other->attributes=[];$other->settings=['mad4b_travel_date_enabled'=>'yes'];
    foreach($renders as $fn)$fn($other);
    check($other->attributes===[],'travel_date_unrelated_widget_untouched');
    // Exercise the new generic rate role with actual registration hooks and explicit raw settings.
    $rate=new \Elementor\Widget_Base();
    foreach($GLOBALS['hooks']['elementor/element/after_section_end'] as $fn){$fn($rate);$fn($rate);}
    check(array_keys($rate->controls)===['mad4b_rate_slot_role'],'rate_control_once');
    check($rate->sections['mad4b_rate_display_section']['tab']===\Elementor\Controls_Manager::TAB_ADVANCED,'rate_control_advanced_tab');
    check($rate->controls['mad4b_rate_slot_role']['default']==='' &&
        array_keys($rate->controls['mad4b_rate_slot_role']['options'])===['','rate_listing','price_row','period_row'],'rate_role_options');
    $rateRenders=$GLOBALS['hooks']['elementor/frontend/before_render']??[];
    check(count($rateRenders)===1,'rate_render_owner');
    foreach(['rate_listing','price_row','period_row','','invalid'] as $role){
        $rate->raw_settings=['mad4b_rate_slot_role'=>$role];
        $rate->settings=$rate->raw_settings;$rate->attributes=[];
        foreach($rateRenders as $fn)$fn($rate);
        check(($rate->attributes['_wrapper']['data-mad4b-rate-role']??null)===(in_array($role,['rate_listing','price_row','period_row'],true)?$role:null),'rate_marker_'.($role===''?'empty':$role));
    }
    $rate->raw_settings=[];$rate->settings=['mad4b_rate_slot_role'=>'price_row'];$rate->attributes=[];
    foreach($rateRenders as $fn)$fn($rate);
    check($rate->attributes===[],'rate_marker_requires_explicit_raw_setting');
    $head=$GLOBALS['hooks']['wp_head']??[];
    check(count($head)===1,'rate_style_owner');
    foreach([['admin'=>false,'ajax'=>false],['admin'=>true,'ajax'=>false],['admin'=>false,'ajax'=>true]] as $context){
        $GLOBALS['fixture_admin']=$context['admin'];$GLOBALS['fixture_ajax']=$context['ajax'];
        ob_start();foreach($head as $fn)$fn();$css=ob_get_clean();
        if($context['admin']||$context['ajax']){
            check($css==='','rate_style_skips_'.($context['admin']?'admin':'ajax'));
        }else{
            check(str_contains($css,'[data-mad4b-rate-role="rate_listing"]') &&
                str_contains($css,'[data-mad4b-rate-role="period_row"]') &&
                str_contains($css,'[data-mad4b-rate-role="price_row"]:not(:has(.tour-native-price-amount))'),'rate_style_semantic_roles');
        }
    }
    class FixtureForm6 {public static function bulk_shortcode(){return 'fixture-selection';}}
}
