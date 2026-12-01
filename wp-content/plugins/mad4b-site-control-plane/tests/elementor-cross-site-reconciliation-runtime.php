<?php
// Hermetic integration of the public adapter snapshot and planning methods.
namespace Elementor { class Plugin { public static $instance; } }
namespace {
define('ABSPATH',__DIR__);
define('ELEMENTOR_VERSION','fixture');
class MAD4B_SCP_Adapter_Base {}
class WP_Error { private $code; function __construct($code,$message=''){$this->code=$code;} function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function untrailingslashit($v){return rtrim($v,'/');}
function current_user_can($cap,...$args){return !empty($GLOBALS['allowed']);}
function get_option($key,$default=null){return $GLOBALS['options'][$key]??$default;}
function has_filter($name){return $name==='wpml_default_language';}
function apply_filters($name,$value,...$args){
    if($name==='wpml_default_language')return $GLOBALS['default_language'];
    if($name==='wpml_post_language_details')return ['language_code'=>$GLOBALS['document_language']];
    return $value;
}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_post($id){return $id===7?(object)['ID'=>7]:null;}
function get_post_meta($id,$key,$single){
    if($key==='_elementor_data'){
        if(!empty($GLOBALS['drift'])&&++$GLOBALS['reads']>1)return json_encode([]);
        return json_encode($GLOBALS['tree']);
    }
    return '';
}
class FixtureWidget {
    function get_controls($key=null){$controls=[
        'title'=>['type'=>'text','mad4b_reconciliation_policy'=>'translatable_content'],
        'margin'=>['type'=>'dimensions','mad4b_reconciliation_policy'=>'shared_presentation'],
        'query'=>['type'=>'text','mad4b_reconciliation_policy'=>'dynamic_resource_reference'],
        'unknown'=>['type'=>'text'],
    ];return $key===null?$controls:($controls[$key]??null);}
}
class FixtureManager {
    function get_widget_types($type){return new FixtureWidget();}
    function get_element_types($type){return new FixtureWidget();}
    function get_tags(){return [];}
}
\Elementor\Plugin::$instance=(object)['widgets_manager'=>new FixtureManager(),'elements_manager'=>new FixtureManager(),'dynamic_tags'=>new FixtureManager()];
require __DIR__.'/../includes/adapters/class-mad4b-scp-elementor-adapter.php';
function check($label,$condition){if(!$condition)throw new \RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function widget($id,$settings,$type='heading',$children=[]){return ['id'=>$id,'elType'=>'widget','widgetType'=>$type,'settings'=>$settings,'elements'=>$children];}
function site($origin,$lang,$tree){
    $GLOBALS['allowed']=true;$GLOBALS['options']=['home'=>$origin,'WPLANG'=>'en_US'];
    $GLOBALS['default_language']='es';$GLOBALS['document_language']=$lang;
    $GLOBALS['tree']=$tree;$GLOBALS['drift']=false;$GLOBALS['reads']=0;
}
function seal($s){
    unset($s['snapshot_sha256']);
    $method=new \ReflectionMethod(MAD4B_SCP_Elementor_Adapter::class,'reconciliation_digest');
    $s['snapshot_sha256']=$method->invoke(null,$s);return $s;
}
function items_by_key($plan){return array_column(array_filter($plan['items'],static fn($x)=>isset($x['setting'])),null,'setting');}
$a=new MAD4B_SCP_Elementor_Adapter();
site('https://source.example','es',[widget('src',['title'=>'Hola','margin'=>['top'=>10],'query'=>'%query_results|16|ids%','unknown'=>'A','__globals__'=>['color'=>'a']])]);
$source=$a->reconciliation_snapshot(['post_id'=>7]);
check('source native snapshot',!is_wp_error($source)&&$source['document_language']['is_default_language']===true&&$source['inventory_error']==='dependency_identity_unavailable');
check('native source control policy',$source['control_policies']['src']['margin']['recommended_action']==='compare_presentation');
site('https://target.example','fr',[widget('dst',['title'=>'Bonjour','margin'=>['top'=>20],'query'=>'%query_results|83|ids%','unknown'=>'B','__globals__'=>['color'=>'b']])]);
$plan=$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>json_decode(json_encode($source),true)]);
check('registered path compares independent sites',!is_wp_error($plan)&&$plan['matched_structure_candidates']===1&&$plan['source_language_authority']['language']==='es');
$rows=items_by_key($plan);
check('translated content preserved',$rows['title']['action']==='preserve');
check('brand binding preserved',$rows['__globals__']['action']==='preserve');
check('shared presentation candidate across different IDs',$rows['margin']['action']==='update_candidate'&&$rows['margin']['source_element_id']==='src'&&$rows['margin']['target_element_id']==='dst');
check('unknown controls review',$rows['unknown']['action']==='review');
check('no mutation authority',$plan['authorizing']===false&&$plan['write_qualified']===false&&$plan['complete_coverage']===false);
check('existing native bounded preview invoked',$plan['native_execution_performed']===false&&count($plan['native_previews'])===1&&$plan['native_previews'][0]['state']==='review'&&$plan['native_previews'][0]['native_plan']['bounded_policy_allows']===false);
check('deterministic plan',$plan===$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$source]));
$tampered=$source;$tampered['elements'][0]['settings']['title']='tampered';
check('tampered snapshot rejected',is_wp_error($a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$tampered])));
$GLOBALS['allowed']=false;
check('permission check',is_wp_error($a->reconciliation_snapshot(['post_id'=>7])));
$GLOBALS['allowed']=true;
$target=$a->reconciliation_snapshot(['post_id'=>7]);
$resource=static fn($id)=>['family'=>'query','local_id'=>$id,'candidate_key'=>'semantic','state'=>'unique_dependency_candidate','dependency_review_required'=>false,'opaque_dynamic_configuration'=>false];
$reg=['macros'=>['query_results'],'macro_args'=>['query_results'=>['query_id']]];
$source['registry']=$reg;$target['registry']=$reg;
$source['resources']=['query:16'=>$resource('16')];$target['resources']=['query:83'=>$resource('83')];
unset($source['control_policies']['src']['query']['reference_observation'],$target['control_policies']['dst']['query']['reference_observation']);
$source=seal($source);$target=seal($target);
$r=items_by_key(MAD4B_SCP_Elementor_Adapter::plan_snapshot_pair($source,$target))['query'];
check('independent semantic ID evidence',$r['comparison']['reference_correlation']['items'][0]['state']==='semantic_candidate_aligned'&&$r['action']==='review');
$target['registry']=[];$target=seal($target);
$r=items_by_key(MAD4B_SCP_Elementor_Adapter::plan_snapshot_pair($source,$target))['query'];
check('registry independent',$r['comparison']['reference_correlation']['items'][0]['state']==='target_reference_missing');
$target['elements'][]=widget('dst2',['title'=>'Second']);$target=seal($target);
$p=MAD4B_SCP_Elementor_Adapter::plan_snapshot_pair($source,$target);
check('ambiguous structural identity remains review',$p['matched_structure_candidates']===0&&$p['items'][0]['reason']==='ambiguous_structure');
$GLOBALS['drift']=true;$GLOBALS['reads']=0;
check('document change during capture rejected',is_wp_error($a->reconciliation_snapshot(['post_id'=>7])));
}
