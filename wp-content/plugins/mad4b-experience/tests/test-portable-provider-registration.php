<?php
namespace Elementor\Core\DynamicTags {
    class Tag {
        public $settings=[];
        public function get_settings($key){return $this->settings[$key]??'';}
        protected function add_control($name,$args){}
    }
    class Data_Tag extends Tag {}
}
namespace Elementor\Modules\DynamicTags {class Module {const IMAGE_CATEGORY='image';}}
namespace Elementor {class Controls_Manager {const SELECT='select';}}
namespace {
define('ABSPATH',__DIR__);
class MAD4B_Presentation_Experience {static function enabled($key){return true;}}
class Manager {
 public $tags=[]; public $calls=0;public $groups=[];
 function register_group($id,$v){$this->groups[$id]=$v;}
 function register($tag){$this->calls++;$this->tags[$tag->get_name()]=$tag;}
 function get_tags(){throw new \RuntimeException('recursive registry access');}
}
function add_action(...$a){}
function add_filter(...$a){}
function add_shortcode(...$a){}
function get_option($key,$default=[]){return [];}
function is_404(){return true;}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function check($v,$why){if(!$v)throw new \RuntimeException($why);}
require __DIR__.'/../src/presentation/modules/brand-pattern-library.php';
require __DIR__.'/../src/presentation/modules/native-page-context.php';
$m=new Manager();
MAD4B_Brand_Pattern_Library::register_elementor($m);
MAD4B_Experience_Page_Context_V1::register_tag($m);
MAD4B_Brand_Pattern_Library::register_elementor($m);
MAD4B_Experience_Page_Context_V1::register_tag($m);
check($m->calls===2,'duplicate or missing registration');
check(array_keys($m->tags)===['mad4b-brand-pattern-image','mad4b-page-context'],'tag identity');
check($m->tags['mad4b-brand-pattern-image']->get_value()===[],'missing local asset');
$m->tags['mad4b-page-context']->settings=['field'=>'heading'];
ob_start();$m->tags['mad4b-page-context']->render();check(ob_get_clean()==='','404 rendering');
$m2=new Manager();
MAD4B_Brand_Pattern_Library::register_elementor($m2);
MAD4B_Experience_Page_Context_V1::register_tag($m2);
check($m2->calls===2,'new manager registration');
check(!class_exists('MAD4B_Native_Page_Modes',false),'partial owner impersonation');
echo "PASS portable provider registration\n";
}
