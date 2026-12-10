<?php
namespace Elementor { class Plugin {public static $instance;} }
namespace UltimateElementor { class UAEL_Core_Plugin {public int $calls=0;public function register_widget_scripts(){++$this->calls;$GLOBALS['registered']=true;}} }
namespace {
define('ABSPATH',__DIR__); $GLOBALS['registered']=false;$GLOBALS['scripts']=[];$GLOBALS['styles']=[];$GLOBALS['singular']=true;$GLOBALS['admin']=false;
function is_admin(){return $GLOBALS['admin'];}function wp_doing_ajax(){return false;}function is_singular($type){return $GLOBALS['singular'];}
function wp_script_is($name,$status){return $GLOBALS['registered'];}function wp_enqueue_script($name,...$args){$GLOBALS['scripts'][]=$name;}function wp_add_inline_style($name,$css){$GLOBALS['styles'][]=$css;}function plugins_url($asset,$file){return $asset;}
function check($value,$message){if(!$value)throw new \RuntimeException($message);}
require dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/tour-gallery/class-mad4b-nested-uael-gallery.php';
$widget=new class{function get_script_depends(){return ['uael-slick'];}};
$manager=new class{public $widget;function get_widget_types($name){return $this->widget;}};
\Elementor\Plugin::$instance=(object)['widgets_manager'=>$manager];
$provider=new \UltimateElementor\UAEL_Core_Plugin();$GLOBALS['wp_filter']=['elementor/frontend/after_register_scripts'=>(object)['callbacks'=>[[['function'=>[$provider,'register_widget_scripts']]]]]];
MAD4B_Nested_UAEL_Gallery_V1::enqueue();check(!$GLOBALS['scripts'],'absent widget');
$manager->widget=$widget;$GLOBALS['admin']=true;MAD4B_Nested_UAEL_Gallery_V1::enqueue();check(!$GLOBALS['scripts'],'admin excluded');
$GLOBALS['admin']=false;$GLOBALS['singular']=false;MAD4B_Nested_UAEL_Gallery_V1::enqueue();check(!$GLOBALS['scripts'],'non-tour excluded');
$GLOBALS['singular']=true;MAD4B_Nested_UAEL_Gallery_V1::enqueue();check($provider->calls===1,'native registration fallback');check($GLOBALS['scripts']===['uael-slick','mad4b-nested-uael-carousel'],'native dependencies and fallback');check(str_contains($GLOBALS['styles'][0],'mad4b-tour-content-sorted')&&!str_contains($GLOBALS['styles'][0],'elementor-element-'),'semantic layout');
MAD4B_Nested_UAEL_Gallery_V1::enqueue();check($provider->calls===1,'do not replay registered provider');echo "PASS absent widget, non-tour, admin, registration fallback, semantic CSS, native registration continuity\n";
}
