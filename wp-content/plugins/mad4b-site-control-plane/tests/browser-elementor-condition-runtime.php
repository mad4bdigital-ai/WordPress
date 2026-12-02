<?php
namespace ElementorPro\Modules\ThemeBuilder {
    class Module {
        public static function instance(){return new self;}
        public function get_document($id){return new Document($id);}
        public function get_conditions_manager(){return new Manager;}
    }
    class Document {
        public int $id;
        public function __construct(int $id){$this->id=$id;}
        public function get_location(){return 'header';}
    }
    class Manager {
        public function get_document_conditions($document){
            $raw=\get_post_meta($document->id,'_elementor_conditions',true);
            return array_map(static function($rule){
                return array_combine(['type','name','sub_name','sub_id'],array_pad(explode('/',$rule),4,''));
            },$raw);
        }
        public function get_condition($name){return in_array($name,['general','singular','custom_condition'],true)?new \stdClass:false;}
    }
}
namespace {
    define('ABSPATH',__DIR__);
    function get_post($id){return $GLOBALS['posts'][$id]??null;}
    function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
    function has_filter($hook){return ($GLOBALS['wpml_active']??true)?10:false;}
    function apply_filters($hook,$value,...$args){
        if($hook==='wpml_active_languages')return array_fill_keys(array_keys($GLOBALS['translations']),[]);
        if($hook==='wpml_element_language_details')return $GLOBALS['details'][$args[0]['element_id']]??null;
        if($hook==='wpml_object_id')return $GLOBALS['translations'][$args[2]]??null;
        return $value;
    }
    require __DIR__.'/../includes/class-mad4b-scp-content-readiness-alerts.php';
    $GLOBALS['posts']=[10=>(object)['post_type'=>'elementor_library','post_status'=>'publish'],20=>(object)['post_type'=>'elementor_library','post_status'=>'publish']];
    $GLOBALS['meta']=[10=>['_elementor_conditions'=>['include/general','exclude/singular/custom_condition/9']],20=>['_elementor_conditions'=>['include/singular/custom_condition/42']]];
    $GLOBALS['translations']=['es'=>20,'en'=>10];
    $languages=['en'=>[],'es'=>[]];
    $class='MAD4B_SCP_Content_Readiness_Alerts';
    $r=$class::browser_elementor_condition_inventory(10,$languages);
    if($r['blockers']||count($r['documents'])!==2||$r['documents'][0]['conditions'][1]['type']!=='exclude'||$r['documents'][1]['conditions'][0]['sub_id']!=='42')throw new \RuntimeException('native translated rules');
    $GLOBALS['meta'][20]['_elementor_conditions']=['include/singular/not_registered/42'];
    $r=$class::browser_elementor_condition_inventory(10,$languages);
    if(!in_array('elementor_condition_unregistered_or_invalid:20',$r['blockers'],true))throw new \RuntimeException('unknown native rule');
    $GLOBALS['meta'][20]['_elementor_conditions']='bad';
    if(!in_array('elementor_conditions_malformed:20',$class::browser_elementor_condition_inventory(10,$languages)['blockers'],true))throw new \RuntimeException('malformed metadata');
    unset($GLOBALS['posts'][20]);
    if(!in_array('elementor_translation_document_unavailable:20',$class::browser_elementor_condition_inventory(10,$languages)['blockers'],true))throw new \RuntimeException('missing translation');
    echo "browser-elementor-condition-runtime: PASS\n";
    $GLOBALS['posts']=[];$GLOBALS['meta']=[];$GLOBALS['details']=[];$GLOBALS['translations']=[];
    foreach([10=>'en',20=>'es',30=>'fr',40=>'de',50=>'ar',60=>'it',70=>'pt',80=>'nl'] as $id=>$lang){
        $GLOBALS['posts'][$id]=(object)['post_type'=>'elementor_library','post_status'=>'publish','post_password'=>''];
        $GLOBALS['meta'][$id]['_elementor_template_type']='header';
        $GLOBALS['details'][$id]=(object)['language_code'=>$lang,'trid'=>100];
        $GLOBALS['translations'][$lang]=$id;
    }
    $GLOBALS['posts'][30]->post_status='draft';
    $GLOBALS['posts'][40]->post_password='protected';
    $GLOBALS['posts'][50]->post_type='page';
    $GLOBALS['meta'][60]['_elementor_template_type']='footer';
    $GLOBALS['details'][70]->trid=200;
    $GLOBALS['details'][80]->language_code='sv';
    $check=static function($want,$ids,$label)use($class){
        if($class::browser_priority_template_variants($ids)!==$want)throw new \RuntimeException($label);
    };
    $check([10,20],[10],'eligible translations only');
    $check([10,20],[20],'reverse translation mapping');
    $check([10,20],[10,20,10],'deduplicated variants');
    $check([],[30,40,50,0,'10'],'strict typed public roots');
    $GLOBALS['translations']['es']='020';
    $check([10],[10],'canonical integer mapping');
    $GLOBALS['translations']['es']=20;$GLOBALS['details'][20]->trid=999;
    $check([10],[10],'translation group identity');
    $GLOBALS['details'][20]->trid=100;$GLOBALS['wpml_active']=false;
    $check([10],[10],'no WPML preserves original');
    echo "browser-translated-template-priority: PASS (7 cases)\n";

}
