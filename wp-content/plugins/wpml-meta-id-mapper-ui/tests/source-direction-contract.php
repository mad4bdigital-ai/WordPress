<?php
// Isolated contract for the actual mapper and source recovery.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) { exit; }
define('ABSPATH', __DIR__);
define('ICL_SITEPRESS_VERSION', 'test');
class WP_Post {
    public $post_type;
    public function __construct($type) { $this->post_type = $type; }
}
class WP_Error {
    public $code;
    public function __construct($code) { $this->code = $code; }
}
function add_action(...$args) {}
function add_filter($hook,$cb,...$args) { $GLOBALS['test_filters'][$hook] = $cb; }
function get_post($id) {
    return in_array((int)$id,[1,2],true) ? new WP_Post('tour') :
        (in_array((int)$id,[10,20],true) ? new WP_Post('destination') : null);
}
function get_post_type($id) { $p=get_post($id); return $p ? $p->post_type : false; }
function get_option($key,$default=false) {
    return $key==='wpml_meta_id_mapper_rules' ? [[
        'post_type'=>'tour','meta_key'=>'linked_destination','type'=>'post',
        'object_type'=>'destination','storage_mode'=>'id'
    ]] : $default;
}
function sanitize_key($v) { return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$v)); }
function sanitize_text_field($v) { return (string)$v; }
function absint($v) { return abs((int)$v); }
function maybe_unserialize($v) { return $v; }
function get_post_meta($id,$key,$single=true) {
    return (int)$id===1 && $key==='linked_destination' ? '10' : '';
}
function home_url($path='') { return 'https://test.invalid'.$path; }
function apply_filters($hook,$value,...$args) {
    $lang = static function($id) { return in_array((int)$id,[1,10],true) ? 'en' : 'fr'; };
    if ($hook==='wpml_default_language') return 'en';
    if ($hook==='wpml_post_language_details') {
        $l=$lang($args[0]);
        return ['language_code'=>$l,'source_language_code'=>$l==='en'?null:'en'];
    }
    if ($hook==='wpml_element_language_details') return (object)['language_code'=>$lang($args[0]['element_id'])];
    if ($hook==='wpml_object_id') {
        if ($args[0]!=='destination') return null;
        if (!empty($GLOBALS['missing_reference'])) return null;
        return $args[2]==='fr'?20:10;
    }
    if ($hook==='wpml_element_trid') return $args[1]==='post_destination'?200:100;
    if ($hook==='wpml_get_element_translations') {
        $ids=$args[0]===200?[10,20]:[1,2];
        return [
            (object)['element_id'=>$ids[0],'language_code'=>'en','source_language_code'=>null],
            (object)['element_id'=>$ids[1],'language_code'=>'fr','source_language_code'=>'en']
        ];
    }
    if ($hook==='wpml_meta_id_mapper_repeater_identity_key') return $GLOBALS['stable_key']??'';
    if (isset($GLOBALS['test_filters'][$hook])) return ($GLOBALS['test_filters'][$hook])($value,...$args);
    return $value;
}
require dirname(__DIR__).'/wpml-meta-id-mapper-ui.php';
new WPML_Meta_ID_Mapper_UI();
$mapped=apply_filters('wpml_sync_custom_field_copied_value','10',1,2,'linked_destination',[]);
if ($mapped!=='20') { fwrite(STDERR,"Native filter direction mismatch\n"); exit(1); }
echo "PASS native source -> translated target reference\n";
$plan=WPML_Meta_ID_Mapper_Source_Recovery::assess(2,'linked_destination');
if (!is_array($plan) || $plan['mapped_id']!==20 || $plan['source_id']!==1 || $plan['target_language']!=='fr') {
    fwrite(STDERR,"Source recovery direction mismatch\n"); exit(1);
}
echo "PASS existing source recovery uses native filter argument order\n";


$mapper=new WPML_Meta_ID_Mapper_UI();
$method=new ReflectionMethod($mapper,'project_repeater_references');
$method->setAccessible(true);
$fields=[['meta_key'=>'itinerary_destination','type'=>'post','object_type'=>'destination']];
$source=['item-0'=>['title'=>'English title','destination'=>'10','description'=>'English description']];
$target=['item-0'=>['title'=>'Titre français','destination'=>'10','description'=>'Texte français']];
$expected=$target;
$expected['item-0']['destination']='20';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==$expected) {
    fwrite(STDERR,"Repeater local content preservation failed\n"); exit(1);
}
echo "PASS configured repeater reference projection preserves translated text\n";
if ($method->invoke($mapper,$source,[],'itinerary',$fields,'fr','en')!==null ||
    $method->invoke($mapper,$source,['item-1'=>$target['item-0']],'itinerary',$fields,'fr','en')!==null) {
    fwrite(STDERR,"Repeater structural mismatch was not held\n"); exit(1);
}
echo "PASS missing or mismatched repeater rows require review\n";
$source['item-0']['itinerary_destination']='10';
$target['item-0']['itinerary_destination']='10';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) {
    fwrite(STDERR,"Ambiguous repeater field aliases were accepted\n"); exit(1);
}
echo "PASS ambiguous repeater field aliases require review\n";

$reference=new ReflectionMethod($mapper,'project_reference_value');
$reference->setAccessible(true);
$got=$reference->invoke($mapper,['10','10|10','10,10'],'post','destination','fr');
if ($got!==['ok'=>true,'value'=>['20','20|20','20,20']]) exit(1);
echo "PASS exact typed array and delimited references\n";
$GLOBALS['missing_reference']=true;
if ($reference->invoke($mapper,'10','post','destination','fr')['ok']) exit(1);
echo "PASS missing translated reference is held\n";
$GLOBALS['missing_reference']=false;
$source=['item-0'=>['uid'=>'a','destination'=>'10','title'=>'EN A'],'item-1'=>['uid'=>'b','destination'=>'10','title'=>'EN B']];
$target=['item-0'=>['uid'=>'a','destination'=>'10','title'=>'FR A'],'item-1'=>['uid'=>'b','destination'=>'10','title'=>'FR B']];
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) exit(1);
echo "PASS positional multi-row identity is insufficient\n";
$GLOBALS['stable_key']='uid';
$expected=$target;
$expected['item-0']['destination']='20';
$expected['item-1']['destination']='20';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==$expected) exit(1);
$target['item-0']['uid']='b';
$target['item-1']['uid']='a';
if ($method->invoke($mapper,$source,$target,'itinerary',$fields,'fr','en')!==null) exit(1);
echo "PASS provider stable row keys required and reordered rows held\n";
