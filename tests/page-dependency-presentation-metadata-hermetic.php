<?php
define('ABSPATH',__DIR__.'/');
function add_action(...$args){$GLOBALS['hooks'][$args[0]][]=$args[1];}
function add_filter(...$args){}
function absint($v){return abs((int)$v);}
function wp_is_post_revision($id){return $id===44;}
function get_post_status($id){return $id===45?'draft':'publish';}
function get_post_type($id){return [10=>'page',20=>'jet-engine',30=>'elementor_library',40=>'private_type'][$id]??'page';}
function get_post_type_object($type){return (object)['public'=>$type==='page'];}
function do_action(...$args){$GLOBALS['receipts'][]=$args;}
final class MAD4B_Page_Dependency_Cache {
 public static function ready(){return $GLOBALS['ready']??true;}
 public static function invalidate($deps,$cause){$GLOBALS['invalidations'][]=[$deps,$cause];return ['status'=>'fixture'];}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
$c='MAD4B_Cache_Lifecycle_V1';
foreach([10,20,30,40,44,45] as $id)$c::observe_presentation_document_change($id,'_elementor_data');
$c::observe_presentation_document_change(10,'_elementor_page_settings');
$c::observe_presentation_document_change(99,'_elementor_css');
$c::observe_presentation_document_change(11,'litespeed_no_cache');
$c::observe_presentation_document_change(11,'litespeed_no_vpi');
$c::observe_presentation_document_change(12,'litespeed_vpi_list_mobile');
$c::flush_presentation_documents();
$expected=['post:10','template:20','listing:20','template:30','listing:30','post:11'];
if(($GLOBALS['invalidations']??[])!==[[$expected,'presentation_document_change']])throw new RuntimeException('typed, deduplicated dependencies');
$c::flush_presentation_documents();
if(count($GLOBALS['invalidations'])!==1)throw new RuntimeException('duplicate flush');
for($id=100;$id<350;$id++)$c::observe_presentation_document_change($id,'_elementor_data');
$c::flush_presentation_documents();
if(count($GLOBALS['invalidations'])!==2||count($GLOBALS['invalidations'][1][0])!==250)throw new RuntimeException('one deduplicated graph batch for all documents');
$GLOBALS['ready']=false;
$c::observe_presentation_document_change(10,'_elementor_conditions');
$c::flush_presentation_documents();
$last=end($GLOBALS['receipts']);
if(($last[1]['state']??null)!=='graph_unavailable'||$last[1]['coverage_complete']!==false)throw new RuntimeException('false completion');
if(count($GLOBALS['hooks']['mad4b/reconciliation/presentation_changed']??[])!==1)throw new RuntimeException('reconciliation hook');
// Registered option writes use the same existing CSS queue owner even when
// the positive graph has no coverage. Unrelated options remain untouched.
final class MAD4B_SCP_Adaptive_Asset_Intelligence {
 public static bool $fail=false;
 public static function mark_dirty($reason,$path,$home){$GLOBALS['css_changes'][]=[$reason,$path,$home];if(self::$fail)throw new RuntimeException('fixture');return ['queued'=>true,'revision'=>20];}
}
function jet_engine(){return (object)['options_pages'=>(object)['registered_pages'=>['alpha'=>(object)['storage_type'=>'default'],'beta'=>new class {public $storage_type='separate';public $page=['fields'=>[['name'=>'caption'],['name'=>'image']]];public function get_separate_option_name($name){return 'beta_'.$name;}}]]];}
$c::observe_presentation_option_change('unregistered');$c::flush_presentation_dependencies();if(!empty($GLOBALS['css_changes']))throw new RuntimeException('unrelated option');
$GLOBALS['ready']=true;foreach(['alpha','beta_caption','beta_image','alpha'] as $option)$c::observe_presentation_option_change($option);
$c::flush_presentation_dependencies();$last=end($GLOBALS['invalidations']);if($last!==[['option_page:alpha','option_page:beta'],'presentation_option_change']||count($GLOBALS['css_changes'])!==1)throw new RuntimeException('deduplicated option scope');
$c::flush_presentation_dependencies();if(count($GLOBALS['css_changes'])!==1)throw new RuntimeException('duplicate option flush');
$GLOBALS['ready']=false;$c::observe_presentation_option_change('alpha');$c::flush_presentation_dependencies();$last=end($GLOBALS['receipts']);if($last[1]['state']!=='graph_unavailable'||!$last[1]['css_revision_receipt']['queued']||count($GLOBALS['css_changes'])!==2)throw new RuntimeException('global CSS fallback on unavailable graph');
$GLOBALS['ready']=true;MAD4B_SCP_Adaptive_Asset_Intelligence::$fail=true;$c::observe_presentation_option_change('alpha');$c::flush_presentation_dependencies();$last=end($GLOBALS['receipts']);if($last[1]['css_revision_receipt']['state']!=='owner_failed'||$last[1]['state']!=='graph_invalidation_requested')throw new RuntimeException('CSS owner failure cannot suppress graph invalidation');
echo "PASS typed metadata, option scope, CSS queue fallback and reconciliation hook\n";
