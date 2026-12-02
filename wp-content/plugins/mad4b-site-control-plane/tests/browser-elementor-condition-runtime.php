<?php
namespace ElementorPro\Modules\ThemeBuilder {
    class Module {
        public static function instance(){return new self;}
        public function get_document($id){return new Document($id);}
        public function get_conditions_manager(){return new Manager;}
    }
    class Document {
        public function __construct(public int $id){}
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
    function apply_filters($hook,$id,$type,$fallback,$language){return $GLOBALS['translations'][$language]??null;}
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
}
