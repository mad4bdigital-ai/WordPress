<?php
// Hermetic integration of the public adapter snapshot and planning methods.
namespace Elementor { class Plugin { public static $instance; } }
namespace Jet_Engine\Query_Builder {
    class Manager { public static $fixture; static function instance(){return self::$fixture;} }
}

namespace Elementor\Core\Files\CSS {
    class Post {
        private $id;
        function __construct($id){$this->id=$id;}
        static function create($id){return new self($id);}
        function get_path(){return $GLOBALS['css_dir'].'/post-'.$this->id.'.css';}
        function delete(){
            $GLOBALS['css_calls'][]=$this->id;
            if(!empty($GLOBALS['css_failure']))return false;
            if(is_file($this->get_path()))unlink($this->get_path());
            unset($GLOBALS['css_meta'][$this->id]);
            return true;
        }
    }
}

namespace {
define('ABSPATH',__DIR__);
define('ELEMENTOR_VERSION','fixture');
class MAD4B_SCP_Adapter_Base {}
class MAD4B_SCP_Provider_Contracts {
    static function mutation_guard($provider,$available){return !empty($GLOBALS['certified'])&&$available;}
}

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
    if($key==='_elementor_css')return $GLOBALS['css_meta'][$id]??'';
    return '';
}
function wp_slash($value){return $value;}
function update_post_meta($id,$key,$value,$previous=''){
    $GLOBALS['writes'][]=[$id,$key,$previous];
    if(!empty($GLOBALS['concurrent_change'])||$previous!==json_encode($GLOBALS['tree']))return false;
    $GLOBALS['tree']=json_decode($value,true);return true;
}
class FixtureWidget {
    function get_stack(){return ['style_controls'=>['align'=>['type'=>'choose','is_responsive'=>true,'mad4b_reconciliation_policy'=>'shared_presentation']]];}
    function get_controls($key=null){$controls=[
        'title'=>['type'=>'text','mad4b_reconciliation_policy'=>'translatable_content'],
        'margin'=>['type'=>'dimensions','mad4b_reconciliation_policy'=>'shared_presentation'],
        'query'=>['type'=>'text','mad4b_reconciliation_policy'=>'dynamic_resource_reference'],
        'unknown'=>['type'=>'text'],
        'custom_post_types'=>['type'=>'select','mad4b_reconciliation_policy'=>'shared_presentation'],
    ];return $key===null?$controls:($controls[$key]??null);}
}
class FixtureManager {
    function get_widget_types($type){return new FixtureWidget();}
    function get_element_types($type){return new FixtureWidget();}
    function get_tags(){return [];}
}
\Elementor\Plugin::$instance=(object)['widgets_manager'=>new FixtureManager(),'elements_manager'=>new FixtureManager(),'dynamic_tags'=>new FixtureManager(),'breakpoints'=>new class{function get_active_devices_list(){return ['mobile','tablet','desktop'];}}];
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
check('unverified inventory blocks native handoff',$plan['execution_handoff']['state']==='inventory_unverified'&&$plan['execution_handoff']['next']===null);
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
if(true){
    function jet_engine(){return $GLOBALS['jet_fixture'];}
}
class FixtureResourceProvider {
    function get_raw(){
        if(!empty($GLOBALS['inventory_drift'])&&++$GLOBALS['inventory_reads']>4)return false;
        return [];
    }
}
$provider=new FixtureResourceProvider();
\Jet_Engine\Query_Builder\Manager::$fixture=(object)['data'=>$provider];
$GLOBALS['jet_fixture']=(object)['glossaries'=>(object)['data'=>$provider],'relations'=>(object)['data'=>$provider],'meta_boxes'=>(object)['data'=>$provider]];
$GLOBALS['certified']=true;
site('https://source.example','es',[widget('src',['custom_post_types'=>'tours'],'jet-listing-grid')]);
$source=$a->reconciliation_snapshot(['post_id'=>7]);
check('native inventory readback verified',$source['inventory_readback_verified']===true);
site('https://target.example','fr',[widget('dst',['custom_post_types'=>'activities'],'jet-listing-grid')]);
$plan=$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$source]);
$handoff=$plan['execution_handoff'];
check('exact original ability handoff',$handoff['state']==='candidate_requires_original_execution_authority'&&$handoff['next']['ability_name']==='elementor/update-widget-settings'
    &&$handoff['next']['input']['widget_id']==='dst'&&$handoff['next']['input']['settings']===['custom_post_types'=>'tours']
    &&$handoff['next']['input']['expected_sha256']===$plan['target_document_sha256']);
check('handoff never issues mutation authority',$handoff['authorizing']===false&&$handoff['mutation_performed']===false&&$handoff['next']['write_qualified']===false);
$GLOBALS['certified']=false;
$blocked=$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$source]);
check('uncertified native writer not handed off',$blocked['execution_handoff']['next']===null);
$GLOBALS['certified']=true;
// Simulate a completed original write through a fresh fixture observation.
site('https://target.example','fr',[widget('dst',['custom_post_types'=>'tours'],'jet-listing-grid')]);
$afterPlan=$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$source]);
check('fresh checkpoint does not repeat matched control',$afterPlan['native_previews']===[]&&$afterPlan['execution_handoff']['next']===null);
$GLOBALS['inventory_drift']=true;$GLOBALS['inventory_reads']=0;
check('resource inventory change during capture rejected',is_wp_error($a->reconciliation_snapshot(['post_id'=>7])));
$GLOBALS['inventory_drift']=false;
site('https://target.example','fr',[widget('dst',['margin'=>10])]);
$GLOBALS['writes']=[];$GLOBALS['css_calls']=[];$GLOBALS['css_failure']=false;$GLOBALS['concurrent_change']=false;
$GLOBALS['css_dir']=sys_get_temp_dir().'/mad4b-native-css-'.bin2hex(random_bytes(8));
mkdir($GLOBALS['css_dir'],0700);
try{
    foreach([7,8] as $id)file_put_contents($GLOBALS['css_dir'].'/post-'.$id.'.css','fixture');
    $GLOBALS['css_meta']=[7=>['status'=>'file'],8=>['status'=>'file']];
    $persist=new \ReflectionMethod(MAD4B_SCP_Elementor_Adapter::class,'persist_elements');
    $sha=hash('sha256',json_encode($GLOBALS['tree']));
    $same=$persist->invoke($a,7,$GLOBALS['tree'],$sha);
    check('no-op persistence avoids write and cache invalidation',!is_wp_error($same)&&$same['cache_invalidation']['state']==='not_needed'&&!$GLOBALS['writes']&&!$GLOBALS['css_calls']);
    $next=[widget('dst',['margin'=>20])];
    $GLOBALS['concurrent_change']=true;
    check('metadata compare-and-set detects concurrent update',is_wp_error($persist->invoke($a,7,$next,$sha))&&!$GLOBALS['css_calls']);
    $GLOBALS['concurrent_change']=false;
    $changed=$persist->invoke($a,7,$next,$sha);
    check('native document CSS invalidated and regeneration pending',!is_wp_error($changed)&&$changed['cache_invalidation']['state']==='invalidated_pending_regeneration'&&!$changed['cache_invalidation']['regeneration_verified']);
    check('unrelated CSS and metadata preserved',$GLOBALS['css_calls']===[7]&&is_file($GLOBALS['css_dir'].'/post-8.css')&&isset($GLOBALS['css_meta'][8]));
    $GLOBALS['css_failure']=true;
    $changed=$persist->invoke($a,7,[widget('dst',['margin'=>30])],$changed['sha256']);
    check('native cache failure remains explicit',!is_wp_error($changed)&&$changed['cache_invalidation']['state']==='invalidation_failed');
}finally{
    foreach(glob($GLOBALS['css_dir'].'/*') as $file)unlink($file);
    rmdir($GLOBALS['css_dir']);
}

site('https://source.example','es',[widget('src',['align_mobile'=>'start','align_unknown'=>'end'])]);
$source=$a->reconciliation_snapshot(['post_id'=>7]);
check('modern responsive alias gets native shared presentation evidence',$source['control_policies']['src']['align_mobile']['classification']==='shared_presentation');
check('unknown breakpoint remains review',$source['control_policies']['src']['align_unknown']['classification']==='unknown_control');
site('https://target.example','fr',[widget('dst',['align_mobile'=>'end','align_unknown'=>'start'])]);
$plan=$a->plan_cross_site_reconciliation(['post_id'=>7,'source_snapshot'=>$source]);
check('responsive storage comparison does not admit unregistered write',!is_wp_error($plan)&&$plan['write_qualified']===false&&$plan['execution_handoff']['next']===null);

}
