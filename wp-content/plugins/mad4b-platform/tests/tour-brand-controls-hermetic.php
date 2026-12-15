<?php
namespace Elementor {
 class Controls_Manager {const SELECT2='select2';const TAB_STYLE='style';const COLOR='color';}
 class Widget_Base {
  public array $controls=[];
  public function __construct(public string $name){}
  public function get_name(){return $this->name;}
  public function start_controls_section($id,$args){}
  public function end_controls_section(){foreach($GLOBALS['hooks']['elementor/element/after_section_end']??[] as $fn)$fn($this);}
  public function add_control($id,$args){if(isset($this->controls[$id]))throw new \RuntimeException('duplicate control');$this->controls[$id]=$args;}
 }
}
namespace {
 define('ABSPATH','/fixture/');
 $GLOBALS['hooks']=[];
 function add_action($name,$fn,$priority=10){$GLOBALS['hooks'][$name][]=$fn;}
 function add_filter($name,$fn,$priority=10){$GLOBALS['hooks'][$name][]=$fn;}
 function __($text,$domain){return $text;}
 function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
 require dirname(__DIR__).'/modules/presentation/tour-brand-controls.php';
 $hook=$GLOBALS['hooks']['elementor/element/after_section_end'][0];
 $menu=new \Elementor\Widget_Base('mega-menu');$hook($menu);$hook($menu);
 check(count($menu->controls)===9,'mega_menu_controls_once');
 check($menu->controls['mad4b_tour_tabs']['multiple']===true,'multi_tab_selection');
 check($menu->controls['mad4b_tour_tabs']['default']===[],'default_all_tabs');
 check(count($menu->controls['mad4b_tour_tabs']['options'])===6,'all_six_facets');
 foreach(['mad4b-extra-all','jet-smart-filters-date-range','tour-rate-select-actions','jet-ajax-search','jet-listing-grid','shortcode','fluent-form-widget','fluentform'] as $name){
  $w=new \Elementor\Widget_Base($name);$hook($w);
  check(count($w->controls)===6&&isset($w->controls['mad4b_tour_active'])&&!isset($w->controls['mad4b_tour_panel']),'brand_'.$name);
 }
 $w=new \Elementor\Widget_Base('heading');$hook($w);
 check($w->controls===[],'unrelated_widget_unchanged');
 $css=file_get_contents(dirname(__DIR__).'/modules/presentation/assets/tour-brand.css');
 check(str_contains($css,'--e-global-color-primary')&&str_contains($css,'--e-global-color-accent'),'local_kit_inheritance');
 check(str_contains($css,'--m4-tour-active')&&str_contains($css,':focus-visible'),'selected_and_focus_states');
}
