<?php
namespace Elementor\Core\DynamicTags {
    class Tag {
        public $settings=['field'=>'headline'];
        public function get_settings($key) {return $this->settings[$key]??'';}
    }
}
namespace {
    define('ABSPATH',__DIR__);
    $mode=$argv[1]??'normal';
    if ($mode==='legacy') {class MAD4B_Home_First_Screen {}}
    if ($mode!=='monolingual') define('ICL_SITEPRESS_VERSION','fixture');
    class MAD4B_Presentation_Experience {static function enabled($key){return $key==='home-hero-copy' && ($GLOBALS['mode']??'')!=='disabled';}}
    class MAD4B_Page_Dependency_Cache {
        static function depend($key){$GLOBALS['deps'][]=$key;}
        static function invalidate($keys,$reason){$GLOBALS['events'][]=['invalidate',$keys,$reason];return ['status'=>'ok'];}
    }
    class Manager {public $tags=[];public $calls=0;function register($tag){$this->calls++;$this->tags[$tag->get_name()]=$tag;}}
    $GLOBALS['opts']=['mad4b_hero_headline'=>'<b>Bonjour & welcome</b>','mad4b_hero_subtitle'=>'Local subtitle'];
    $GLOBALS['default']=$mode==='monolingual'?null:'fr';$GLOBALS['lang']=$GLOBALS['default'];$GLOBALS['translation']='';$GLOBALS['deps']=[];$GLOBALS['events']=[];$GLOBALS['hooks']=[];
    function add_action(...$a){$GLOBALS['hooks'][]=$a;}
    function get_option($k,$d=[]){return $GLOBALS['opts'];}
    function wp_strip_all_tags($v){return strip_tags($v);}
    function apply_filters($k,$v,...$args){
        if($k==='wpml_default_language')return $GLOBALS['default'];
        if($k==='wpml_current_language')return $GLOBALS['lang'];
        if($k==='wpml_translate_single_string'){
            if($args!==['mad4b-home-first-screen','mad4b_hero_headline','ar'])throw new \RuntimeException('translation identity');
            return $GLOBALS['translation']?:$v;
        }return $v;
    }
    function do_action(...$a){$GLOBALS['events'][]=$a;}
    function shortcode_atts($defaults,$atts,$tag){return array_merge($defaults,array_intersect_key($atts,$defaults));}
    function esc_html($v){return htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
    function check($b,$m){if(!$b)throw new \RuntimeException($m);}
    require __DIR__.'/../src/presentation/modules/home-hero-copy.php';
    if(in_array($mode,['legacy','disabled'],true)){
        check(!class_exists('MAD4B_Experience_Home_Hero_V1',false),'duplicate or disabled owner');check(!$GLOBALS['hooks'],'unexpected hooks');echo "PASS $mode\n";exit;
    }
    if($mode==='monolingual'){
        check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='Bonjour & welcome','monolingual source');echo "PASS monolingual\n";exit;
    }
    check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='Bonjour & welcome','non-English source');
    $GLOBALS['lang']='ar';check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='','unreviewed fallback');
    $GLOBALS['translation']='<b>Translated fixture</b>';check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='Translated fixture','translation');
    $GLOBALS['lang']='all';check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='','all languages');
    check(MAD4B_Experience_Home_Hero_V1::copy('unknown')==='','unsupported field');
    check(!class_exists('MAD4B_Home_First_Screen',false),'partial owner impersonation');
    check($GLOBALS['deps']===array_fill(0,4,'home_hero:headline'),'scope registration');
    $GLOBALS['lang']='fr';
    $m=new Manager();MAD4B_Experience_Home_Hero_V1::register_tag($m);MAD4B_Experience_Home_Hero_V1::register_tag($m);
    check($m->calls===1 && isset($m->tags['mad4b-home-hero-copy']),'registration identity');
    $m2=new Manager();MAD4B_Experience_Home_Hero_V1::register_tag($m2);check($m2->calls===1,'independent manager');
    ob_start();$m->tags['mad4b-home-hero-copy']->render();check(ob_get_clean()==='Bonjour &amp; welcome','escaping');
    check(MAD4B_Experience_Home_Hero_V1::shortcode(['field'=>'subtitle'])==='Local subtitle','shortcode');
    MAD4B_Experience_Home_Hero_V1::invalidate(['mad4b_hero_headline'=>'A'],['mad4b_hero_headline'=>'A']);check(!$GLOBALS['events'],'unchanged');
    MAD4B_Experience_Home_Hero_V1::invalidate(['mad4b_hero_headline'=>'A'],['mad4b_hero_headline'=>'B']);
    check($GLOBALS['events'][0]===['invalidate',['home_hero:headline'],'home_hero_copy_changed'],'scope');
    check($GLOBALS['events'][1][1]['full_elementor_closure_verified']===false,'false closure');
    $GLOBALS['events']=[];MAD4B_Experience_Home_Hero_V1::register_strings();check(count($GLOBALS['events'])===2 && $GLOBALS['events'][0][1]==='mad4b-home-first-screen','translation domain');
    $GLOBALS['default']=null;check(MAD4B_Experience_Home_Hero_V1::copy('headline')==='','unknown WPML authority');
    echo "PASS normal\n";
}
