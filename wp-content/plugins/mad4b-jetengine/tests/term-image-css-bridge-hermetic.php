<?php
namespace Elementor {
    class Plugin {
        public static $fixture;
        public static function instance() {return self::$fixture;}
    }
}
namespace {
    define('ABSPATH', __DIR__);
    class WP_Term { public $term_id=12; public $taxonomy='destinations'; }
    class FixtureTagManager {
        public $config=['taxonomy'=>'destinations','meta_field'=>'featured_image'];
        public $url='https://fixture.invalid/image.jpg';
        public function tag_text_to_tag_data($tag) {return ['name'=>'jet-term-image','settings'=>$this->config,'id'=>'fixture'];}
        public function get_tag_data_content($id,$name,$config) {return ['url'=>$this->url];}
    }
    class FixtureElement {
        public $settings=['__dynamic__'=>['background_image'=>'[elementor-tag name="jet-term-image"]']];
        public $attributes=[];
        public function get_data($key) {return $this->settings;}
        public function add_render_attribute(...$args) {$this->attributes[]=$args;}
    }
    $GLOBALS['hooks']=[];
    $GLOBALS['term']=new WP_Term;
    $GLOBALS['media']=42;
    $GLOBALS['post_type']='jet-engine';
    function add_action(...$args) {$GLOBALS['hooks'][]=$args;}
    function jet_engine(){return (object)['listings'=>(object)['data'=>new class {
        public function get_current_object(){return $GLOBALS['term'];}
    }]];}
    function get_post_type($id){return $GLOBALS['post_type'];}
    function get_term_meta($id,$key,$single){return $GLOBALS['media'];}
    function esc_url_raw($url,$protocols){return $url;}
    function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
    function ck($ok,$message){if(!$ok)throw new \RuntimeException($message);echo "PASS ".$message.PHP_EOL;}
    $manager=new FixtureTagManager;
    $editor=new class {public $edit=false;public function is_edit_mode(){return $this->edit;}};
    \Elementor\Plugin::$fixture=(object)['editor'=>$editor,'documents'=>new class {
        public function get_current(){return new class {public function get_main_id(){return 9;}};}
    },'dynamic_tags'=>$manager];
    $module=require dirname(__DIR__).'/modules/term-image-css-bridge/module.php';
    ck($module['id']==='term-image-css-bridge','module identity');
    ($module['boot'])();($module['boot'])();
    ck(count($GLOBALS['hooks'])===1,'single native hook');
    $render=$GLOBALS['hooks'][0][1];
    $e=new FixtureElement;$render($e);
    ck($e->attributes===[['_wrapper','style','background-image:url("https://fixture.invalid/image.jpg");']],'native term background');
    $editor->edit=true;$e=new FixtureElement;$render($e);ck(!$e->attributes,'editor excluded');$editor->edit=false;
    $GLOBALS['post_type']='page';$e=new FixtureElement;$render($e);ck(!$e->attributes,'non-listing document excluded');$GLOBALS['post_type']='jet-engine';
    $GLOBALS['term']=(object)['term_id'=>12];$e=new FixtureElement;$render($e);ck(!$e->attributes,'non-term excluded');$GLOBALS['term']=new WP_Term;
    $manager->config['taxonomy']='category';$e=new FixtureElement;$render($e);ck(!$e->attributes,'different taxonomy excluded');$manager->config['taxonomy']='destinations';
    $GLOBALS['media']=0;$e=new FixtureElement;$render($e);ck(!$e->attributes,'native fallback preserved');$GLOBALS['media']=42;
    $e=new FixtureElement;$e->settings=[];$render($e);ck(!$e->attributes,'unconfigured element excluded');
    $manager->url='ftp://fixture.invalid/image.jpg';$e=new FixtureElement;$render($e);ck(!$e->attributes,'unsupported scheme excluded');
    $manager->url='https://fixture.invalid/bad"image.jpg';$e=new FixtureElement;$render($e);ck(!$e->attributes,'malformed URL excluded');
}
