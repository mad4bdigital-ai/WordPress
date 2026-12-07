<?php
namespace Elementor {
    class Jet_Smart_Filters_Base_Widget {
        public function get_controls(){return ['filter_id'=>['query'=>['post_type'=>'jet-smart-filters']],'content_provider'=>[]];}
    }
    class Plugin { public static $instance; }
}
namespace {
define('ABSPATH',__DIR__);
define('ARRAY_A','ARRAY_A');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-resource-dependencies.php';
function expect($v,$m){if(!$v)throw new RuntimeException($m);}
function current_user_can($cap){return $GLOBALS['allowed']??true;}
function is_post_type_viewable($t){return $t==='page';}
function jet_smart_filters(){return (object)['post_type'=>new class {public function slug(){return 'jet-smart-filters';}}];}
function jet_engine(){return (object)['listings'=>(object)['post_type'=>new class {public function slug(){return 'jet-engine';}}]];}
function get_post_meta($id,$key,$single){return $GLOBALS['trees'][$id]??null;}
\Elementor\Plugin::$instance=(object)['widgets_manager'=>new class {
    public function get_widget_types(){return ['native-filter'=>new \Elementor\Jet_Smart_Filters_Base_Widget,'fake-filter'=>new \stdClass];}
}];
$filter=static fn($id,$type='native-filter')=>['widgetType'=>$type,'settings'=>['filter_id'=>[(string)$id]]];
$template=static fn($id)=>['widgetType'=>'template','settings'=>['template_id'=>(string)$id]];
$listing=static fn($id)=>['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>(string)$id]];
$dynamic=$filter(42);$dynamic['settings']['__dynamic__']['filter_id']='native-tag';
$trees=[
 10=>json_encode([$filter(42),$template(20)]),
 20=>json_encode([$template(10)]),
 30=>json_encode([$listing(40),$template(20)]),
 40=>json_encode([$filter(42)]),
 50=>json_encode([$filter(42,'fake-filter'),$dynamic]),
 60=>json_encode([$filter(999)]),
 70=>json_encode([$template(30)]), // wrong typed reference to page
 80=>json_encode([$filter(42)]), // zero-result page: authored control only
];
class FixtureDB {
 public $posts='wp_posts',$postmeta='wp_postmeta',$last_error='',$reads=0;
 public $rows=[['ID'=>10,'post_type'=>'elementor_library'],['ID'=>20,'post_type'=>'elementor_library'],
 ['ID'=>30,'post_type'=>'page'],['ID'=>40,'post_type'=>'jet-engine'],['ID'=>50,'post_type'=>'page'],
 ['ID'=>60,'post_type'=>'page'],['ID'=>70,'post_type'=>'page'],['ID'=>80,'post_type'=>'page']];
 public function prepare($q,...$args){return $q;}
 public function get_col($q){$this->reads++;return ['42'];}
 public function get_results($q,$f){$this->reads++;return $this->rows;}
}
$wpdb=new FixtureDB;
$c=MAD4B_SCP_Resource_Dependencies::class;
$budget=['documents'=>20,'filters'=>10,'bytes'=>10000,'nodes'=>100];
$r=$c::discover_index_filter_consumers($budget);
expect($r['state']==='CONSUMER_CANDIDATES_DISCOVERED'&&$r['direct_consumers']===3&&$r['transitive_consumers']===2,'direct and transitive authored references');
expect($r['dependencies']===['listing:40','post:30','post:80','template:10','template:20'],'typed dependencies, cycle safe, zero result candidate');
expect(!$r['coverage_complete']&&!$r['runtime_effect_verified']&&$r['unresolved_references']===2&&$r['dynamic_binding_observations']===1,'dynamic and unknown references not certified');
$r=$c::discover_index_filter_consumers(array_replace($budget,['documents'=>2]));
expect($r['inventory_truncated']&&!$r['coverage_complete']&&$r['documents_scanned']===2,'document budget explicit partial');
$r=$c::discover_index_filter_consumers(array_replace($budget,['nodes'=>1]));
expect($r['inventory_truncated']&&!$r['coverage_complete'],'node budget');

$manager=\Elementor\Plugin::$instance->widgets_manager;
\Elementor\Plugin::$instance->widgets_manager=new class {
 public function get_widget_types(){return [
  'split-filter'=>new class extends \Elementor\Jet_Smart_Filters_Base_Widget {
   public function get_controls(){return [];}
   public function get_stack(){return ['controls'=>['filter_id'=>['query'=>['post_type'=>'jet-smart-filters']],'content_provider'=>[]]];}
  },
  'other-type'=>new class extends \Elementor\Jet_Smart_Filters_Base_Widget {
   public function get_controls(){return ['filter_id'=>['query'=>['post_type'=>'unrelated']]];}
  },
 ];}
};
$split=$c::authored_filter_consumer_references([$filter(42,'split-filter'),$filter(77,'other-type')]);
expect($split['filter_ids']===[42]&&$split['native_contracts_available'],'shared native control discovery preserves split controls and exact filter type');
\Elementor\Plugin::$instance->widgets_manager=$manager;
$GLOBALS['allowed']=false;$before=$wpdb->reads;
expect($c::discover_index_filter_consumers($budget)['state']==='UNRESOLVED'&&$wpdb->reads===$before,'administrative discovery only');
echo "PRESENTATION_NATIVE_INDEX_FILTER_CONSUMERS: PASS native controls, zero result, transitive typed cycle, dynamic, unresolved and budgets\n";
}
