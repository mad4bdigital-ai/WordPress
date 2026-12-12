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
echo "PASS typed metadata dependencies, deduplication, derived CSS exclusion, missing graph receipt and reconciliation hook\n";
