<?php
namespace Elementor {
 class Plugin {public static $instance;}
}
namespace {
 define('ABSPATH',__DIR__);
 function add_action(...$args){}
 function wp_json_encode($value){return json_encode($value);}
 function get_option($key,$default=[]){return $GLOBALS['options'][$key]??$default;}
 class MAD4B_Presentation_Experience {static function enabled($m){return true;}static function site_uuid(){return 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';}}
 function is_admin(){return false;} function is_customize_preview(){return false;} function is_front_page(){return false;}
 function get_queried_object_id(){return 42;} function get_post_type($id){return 'tours-and-activities';}
 function apply_filters($hook,$value,...$args){return $value;} function wp_parse_url($url,$part){return parse_url($url,$part);}
 function wp_is_uuid($value){return $value===MAD4B_Presentation_Experience::site_uuid();} function esc_url($url){return $url;}
 function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
 require dirname(__DIR__).'/src/presentation/modules/performance/307-mad4b-uael-critical-css-policy.php';
 $m=new ReflectionMethod('MAD4B_UAEL_Critical_CSS_Policy_V1','mobile_breakpoint');
 $key='mad4b_uael_css_eligibility_v1';
 ck($m->invoke(null)===0,'missing resolver retains native CSS');
 require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-browser-context-coverage.php';
 class Point {
  function __construct(private int $value,private string $direction='max'){}
  function get_value(){return $this->value;}
  function get_direction(){return $this->direction;}
 }
 function points(array $p){\Elementor\Plugin::$instance=(object)['breakpoints'=>new class($p){
  function __construct(private array $p){}
  function get_active_breakpoints(){return $this->p;}
 }];}
 points(['mobile'=>new Point(680),'mobile_extra'=>new Point(810),'tablet'=>new Point(1100)]);
 ck($m->invoke(null)===680,'native mobile boundary not expanded by extra device');
 $GLOBALS['options'][$key]=['mobile_breakpoint_px'=>599];
 ck($m->invoke(null)===599,'existing narrower cap retained');
 $GLOBALS['options'][$key]=['mobile_breakpoint_px'=>810];
 ck($m->invoke(null)===0,'wider configured cap rejected');
 unset($GLOBALS['options'][$key]);
 points(['mobile'=>new Point(750),'tablet'=>new Point(1100)]);
 ck($m->invoke(null)===750,'native breakpoint change observed');
 points(['mobile_extra'=>new Point(810),'tablet'=>new Point(1100)]);
 ck($m->invoke(null)===0,'inactive mobile breakpoint not guessed');
 points(['mobile'=>new Point(700,'min'),'tablet'=>new Point(1100)]);
 ck($m->invoke(null)===0,'incorrect direction rejected');
 points(['mobile'=>new Point(2200),'tablet'=>new Point(2500)]);
 ck($m->invoke(null)===0,'unsupported optimization width rejected');
 points(['mobile'=>new Point(680),'tablet'=>new Point(1100)]);
 $GLOBALS['options']['home']='https://fixture.invalid';
 $GLOBALS['options'][$key]=['mode'=>'nonblocking_home_only','enabled'=>true,'origin'=>'https://fixture.invalid','site_uuid'=>MAD4B_Presentation_Experience::site_uuid(),'mobile_tuned_post_id'=>42,'mobile_breakpoint_px'=>599];
 $href='https://fixture.invalid/uael.css';$html='<link rel="stylesheet" href="'.$href.'" media="all" />';
 $out=MAD4B_UAEL_Critical_CSS_Policy_V1::stylesheet($html,'uael-frontend',$href,'all');
 ck(str_contains($out,'media="not all and (max-width:599px)"'),'mobile-tuned UAEL complementary media');
 ck(str_contains($out,'<noscript>')&&str_contains($out,'media="all"'),'native fallback retained');
 ck(MAD4B_UAEL_Critical_CSS_Policy_V1::stylesheet($html,'other',$href,'all')===$html,'unrelated stylesheet unchanged');
 $GLOBALS['options'][$key]['mobile_breakpoint_px']=900;
 ck(MAD4B_UAEL_Critical_CSS_Policy_V1::stylesheet($html,'uael-frontend',$href,'all')===$html,'unqualified cap keeps original UAEL CSS');

}
