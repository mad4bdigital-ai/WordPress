<?php
namespace Elementor {
    class Element_Base {
        public int $calls=0;
        public bool $throw=false;
        public function get_children(){
            ++$this->calls;
            if(isset($GLOBALS['filters'][10]['__return_false']) ||
               isset($GLOBALS['filters'][100]['__return_false']))
                throw new \RuntimeException('visibility leaked into CSS');
            if(!isset($GLOBALS['filters'][10]['native_global_widget']))
                throw new \RuntimeException('unrelated filter removed');
            if($this->throw)throw new \RuntimeException('native exception');
            return [];
        }
    }
}
namespace Elementor\Core\Files\CSS {
    class Post { public function get_name(){return 'post';} }
    class Dynamic extends Post {public function get_name(){return 'dynamic';}}
}
namespace {
    define('ABSPATH',__DIR__);
    $GLOBALS['filters']=[];
    function add_action(...$args){}
    function absint($v){return abs((int)$v);}
    function get_option($key,$default=[]){return $GLOBALS['options'][$key]??$default;}
    function update_option($key,$value,$autoload=false){$GLOBALS['options'][$key]=$value;return true;}
    function apply_filters($hook,$value){return $value;}
    function get_post_type($id){return $id%2?'jet-engine':'elementor_library';}
    function get_post_meta($id,$key,$single){return json_encode([['id'=>'root','elType'=>'container','settings'=>[],'elements'=>[['id'=>'child','elType'=>'container','settings'=>['container_type'=>'grid'],'elements'=>[]]]]]);}
    function delete_transient($key){}
    class FixtureDB {
        public $posts='posts';
        public $postmeta='postmeta';
        public function prepare($sql,...$args){if(stripos($sql,'LIMIT')!==false)throw new RuntimeException('discovery cap');return $sql;}
        public function get_col($sql){return range(1,120);}
    }

    function add_filter($hook,$fn,$priority=10,$args=1){$GLOBALS['filters'][$priority][$fn]=$args;return true;}
    function remove_filter($hook,$fn,$priority=10){
        if(!isset($GLOBALS['filters'][$priority][$fn]))return false;
        unset($GLOBALS['filters'][$priority][$fn]);return true;
    }
    function check($condition,$message){
        if(!$condition)throw new RuntimeException($message);
        echo "PASS $message\n";
    }
    require $argv[1]??__DIR__.'/../wp-content/mu-plugins/mad4b-elementor-widget-css-integrity-v1.php';
    $class=MAD4B_Elementor_Widget_CSS_Integrity_V1::class;
    $css=new \Elementor\Core\Files\CSS\Post();
    $el=new \Elementor\Element_Base();
    $h='elementor/element/get_child_type';
    add_filter($h,'native_global_widget',10,2);
    $class::prepare_native_css_children($css,$el);
    check($el->calls===0,'no extra traversal without visibility pruning');
    add_filter($h,'__return_false',10);
    add_filter($h,'__return_false',100);
    $class::prepare_native_css_children($css,$el);
    check($el->calls===1,'native child traversal restored');
    check(isset($GLOBALS['filters'][10]['__return_false'],$GLOBALS['filters'][100]['__return_false']),'both visibility callbacks restored');
    check($GLOBALS['filters'][10]['native_global_widget']===2,'native global widget callback preserved');
    $class::prepare_native_css_children(new \Elementor\Core\Files\CSS\Dynamic(),$el);
    check($el->calls===1,'context-dependent dynamic CSS unchanged');
    $el->throw=true;
    try{$class::prepare_native_css_children($css,$el);throw new RuntimeException('expected exception missing');}
    catch(RuntimeException $e){check($e->getMessage()==='native exception','native exception preserved');}
    check(isset($GLOBALS['filters'][10]['__return_false'],$GLOBALS['filters'][100]['__return_false']),'visibility restored after exception');
    remove_filter($h,'__return_false',10);
    $el->throw=false;
    $class::prepare_native_css_children($css,$el);
    check(!isset($GLOBALS['filters'][10]['__return_false'])&&isset($GLOBALS['filters'][100]['__return_false']),'only originally present callback restored');
    $GLOBALS['options']['mad4b_native_elementor_css_templates_v1']=range(1,48);
    $GLOBALS['wpdb']=new FixtureDB();
    $preview=$class::reconcile_route_templates(false);
    check($preview['candidate_count']===120,'discover every template beyond previous 64 cap');
    check($preview['catalog_size']===120 && count($preview['would_add'])===72,'nested authored layouts enrolled beyond previous 48 cap');
    check(count($class::template_ids())===48,'preview does not persist catalog');
    $applied=$class::reconcile_route_templates(true);
    check($applied['state']==='written_verified' && count($class::template_ids())===120,'uncapped catalog roundtrip');

}
