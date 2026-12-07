<?php
define('ABSPATH',__DIR__);
class MAD4B_Presentation_Experience {
 const OPTION='fixture';
 static function asset_path($name){return dirname(__DIR__).'/src/presentation/assets/'.$name;}
 static function asset_url($name){return 'https://fixture.invalid/'.$name;}
}
function add_action($hook,$cb,$priority){$GLOBALS['cb']=$cb;}
function get_option($key,$default){return $GLOBALS['flags']??$default;}
function is_admin(){return $GLOBALS['admin']??false;}
function wp_register_style(...$args){$GLOBALS['styles'][]=$args;}
function wp_enqueue_style($handle){$GLOBALS['enqueued'][]=$handle;}
function wp_add_inline_style($handle,$css){$GLOBALS['inline'][$handle]=$css;}
function wp_json_encode($value){return json_encode($value);}
function ck($v,$label){if(!$v)throw new RuntimeException($label);if(!in_array('--emit-css',$_SERVER['argv']??[],true))echo "PASS $label\n";}
class PopupElementor {public static $instance;}
class PopupPoint {
 function __construct(private int $value,private string $direction='max'){}
 function get_value(){return $this->value;}
 function get_direction(){return $this->direction;}
}
class PopupBreakpoints {
 function __construct(private array $points){}
 function get_active_breakpoints(){return $this->points;}
}
function set_points(array $points){PopupElementor::$instance=(object)['breakpoints'=>new PopupBreakpoints($points)];}
function reset_styles(){$GLOBALS['styles']=[];$GLOBALS['inline']=[];$GLOBALS['enqueued']=[];}

require dirname(__DIR__).'/src/presentation/modules/native-search-popup-responsive.php';
$GLOBALS['styles']=[];
($GLOBALS['cb'])();
ck(!$GLOBALS['styles'],'no Elementor means no asset');
class_alias('PopupElementor','Elementor\Plugin');
($GLOBALS['cb'])();ck(!$GLOBALS['styles'],'no responsive owner means native layout remains');
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-browser-context-coverage.php';
set_points(['mobile'=>new PopupPoint(680),'mobile_extra'=>new PopupPoint(810),'tablet'=>new PopupPoint(1100),'tablet_extra'=>new PopupPoint(1260),'widescreen'=>new PopupPoint(1700,'min')]);
($GLOBALS['cb'])();
$handle='mad4b-native-search-popup-responsive';$css=$GLOBALS['inline'][$handle]??'';
ck(count($GLOBALS['styles'])===1&&$GLOBALS['enqueued']===[$handle],'native frontend style available without site identity');
ck(str_contains($css,'@media (max-width:810px)')&&str_contains($css,'@media (max-width:1260px)'),'actual native mobile and tablet media queries');
ck(!str_contains($css,'max-width:767px')&&!str_contains($css,'max-width:1024px'),'no static breakpoint in rendered CSS');
ck($GLOBALS['styles'][0][3]===substr(hash('sha256',$css),0,12),'exact rendered content revision');
$revision=$GLOBALS['styles'][0][3];reset_styles();
set_points(['mobile'=>new PopupPoint(680),'tablet'=>new PopupPoint(1100)]);
($GLOBALS['cb'])();
ck(str_contains($GLOBALS['inline'][$handle],'@media (max-width:680px)')&&$GLOBALS['styles'][0][3]!==$revision,'disabled extra breakpoint changes stylesheet and revision');
reset_styles();set_points(['mobile'=>new PopupPoint(900),'tablet'=>new PopupPoint(800)]);
($GLOBALS['cb'])();ck(!$GLOBALS['styles'],'invalid native geometry preserves layout');
set_points(['mobile'=>new PopupPoint(810),'tablet'=>new PopupPoint(1260)]);
if(in_array('--emit-css',$_SERVER['argv']??[],true)){echo $css;exit;}

$GLOBALS['styles']=[];$GLOBALS['flags']=['native-search-popup-responsive'=>false];
($GLOBALS['cb'])();ck(!$GLOBALS['styles'],'site-owned explicit disable preserved');
$GLOBALS['flags']=[];$GLOBALS['admin']=true;
($GLOBALS['cb'])();ck(!$GLOBALS['styles'],'admin not affected');
