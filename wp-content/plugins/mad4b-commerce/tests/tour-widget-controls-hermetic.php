<?php
namespace Elementor {
    class Controls_Manager { const SWITCHER='switcher'; const SELECT='select'; }
    class Widget_Base {
        public array $controls=[], $attributes=[], $settings=[];
        public string $name='other';
        public function get_name(){return $this->name;}
        public function start_controls_section($id,$args){}
        public function end_controls_section(){foreach($GLOBALS['hooks']['elementor/element/after_section_end']??[] as $fn)$fn($this);}
        public function add_control($id,$args){if(isset($this->controls[$id]))throw new \RuntimeException('duplicate control');$this->controls[$id]=$args;}
        public function get_controls(){return $this->controls;}
        public function get_settings_for_display($key=null){return $key===null?$this->settings:($this->settings[$key]??null);}
        public function add_render_attribute($scope,$key,$value){$this->attributes[$scope][$key]=$value;}
        public function fixture_controls(){$this->register_controls();}
        public function fixture_render(){ob_start();$this->render();return ob_get_clean();}
    }
}
namespace {
    define('ABSPATH','/fixture/');
    $GLOBALS['hooks']=[];
    function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][$hook][]=$callback;}
    function __($value,$domain){return $value;}
    function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
    require dirname(__DIR__).'/modules/presentation/tour-widget-controls.php';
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
    check(array_keys($date->controls)===['mad4b_date_role'],'date_control_once');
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
    check(count($register)===1,'travel_date_control_owner');
    foreach($register as $fn){$fn($search);$fn($search);}
    check(array_keys($search->controls)===['mad4b_travel_date_enabled'],'travel_date_control_once');
    check($search->controls['mad4b_travel_date_enabled']['default']==='' &&
        $search->controls['mad4b_travel_date_enabled']['return_value']==='yes','travel_date_disabled_default');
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
    class FixtureForm6 {public static function bulk_shortcode(){return 'fixture-selection';}}
}
