<?php
// Isolated source-level fixture, no live database or cache changes.
define('ABSPATH','/mock/');
define('ARRAY_A','ARRAY_A');
final class MAD4B_SCP_Adaptive_Asset_Intelligence {
 public static function identity(){return ['uuid'=>'fixture','host'=>'fixture.invalid','environment'=>'local'];}
 public static function cache_exclusion_keys(){return ['litespeed_no_cache','litespeed_no_image_lazy','litespeed_no_vpi'];}
}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,$autoload=null){$GLOBALS['options'][$k]=$v;return true;}
function wp_using_ext_object_cache(){return false;}
function absint($v){return abs((int)$v);}
function wp_cache_delete(...$args){}
function do_action(...$args){$GLOBALS['events'][]=$args;}
function wp_next_scheduled($hook){return false;}
function wp_schedule_single_event($at,$hook){$GLOBALS['scheduled'][]=$hook;}
class ScanFixtureDB {
 public $posts='posts';public $postmeta='postmeta';public $options='options';public $last_error='';
 public $fail_exclusions=false;public $race=false;public $scan_error=false;public $duplicate=false;public $out_of_order=false;
 public function prepare($q,...$args){return [$q,$args];}
 public function get_results($q,$mode){
  if($this->scan_error){$this->last_error='fixture scan';return [];}
  $this->last_error='';
  if(strpos($q[0],'GROUP BY p.ID, p.post_type, p.post_status')===false)throw new RuntimeException('document pagination not grouped');
  return [
   ['meta_rows'=>$this->duplicate?2:1,'ID'=>1,'post_type'=>'page','post_status'=>'publish','meta_value'=>'[{"widgetType":"template","settings":{"template_id":"2"}}]'],
   ['meta_rows'=>1,'ID'=>$this->out_of_order?1:2,'post_type'=>'elementor_library','post_status'=>'publish','meta_value'=>'[{"widgetType":"jet-listing-grid","settings":{"lisitng_id":"3"}}]'],
   ['meta_rows'=>1,'ID'=>3,'post_type'=>'jet-engine','post_status'=>'publish','meta_value'=>'[]'],
   ['meta_rows'=>1,'ID'=>4,'post_type'=>'page','post_status'=>'draft','meta_value'=>'[]'],
  ];
 }
 public function get_col($q){if($this->fail_exclusions){$this->last_error='fixture';return [];}return [];}
 public function query($q){
  if($this->race){$GLOBALS['options']['mad4b_adaptive_presentation_scan_needed_v1']=12;return 0;}
  $GLOBALS['options']['mad4b_adaptive_presentation_scan_needed_v1']=0;return 1;
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
$c='MAD4B_SCP_Adaptive_Presentation_Discovery';
$wpdb=new ScanFixtureDB();
$GLOBALS['options']=[$c::DIRTY=>11];$GLOBALS['events']=[];$GLOBALS['scheduled']=[];
$r=$c::scan();
if($r['state']!=='observed'||$r['published_digest_documents']!==3||$r['counts']['documents']!==4||$r['authored_cache_exclusions']['state']!=='observed'||$r['transitive_asset_dependencies']['documents'][1]['document_ids']!==['1','2','3']||$r['transitive_asset_dependencies']['automatic_asset_removal']||get_option($c::DIRTY)!==0)throw new RuntimeException('normal scan');
$GLOBALS['options'][$c::DIRTY]=11;$wpdb->race=true;
$r=$c::scan();
if($r['state']!=='refresh_queued'||get_option($c::DIRTY)!==12||$GLOBALS['scheduled']!==['mad4b_adaptive_presentation_scan'])throw new RuntimeException('concurrent dirty revision');
$saved=get_option($c::OPTION);$wpdb->fail_exclusions=true;
$r=$c::scan();
if($r['state']!=='cache_exclusion_read_failed'||get_option($c::OPTION)!==$saved||get_option($c::DIRTY)!==12)throw new RuntimeException('read failure overwrote evidence');
echo "PASS complete scan, typed closure, dirty CAS race, retry scheduling, failed exclusion read preserves prior evidence\n";
$wpdb->fail_exclusions=false;$wpdb->race=false;$wpdb->duplicate=true;
$r=$c::scan();
if($r['state']!=='ambiguous_document_metadata'||$r['document_id']!==1||get_option($c::OPTION)!==$saved||get_option($c::DIRTY)!==12)throw new RuntimeException('duplicate document metadata acknowledged');
$wpdb->duplicate=false;$wpdb->out_of_order=true;
$r=$c::scan();
if($r['state']!=='ambiguous_document_metadata'||get_option($c::OPTION)!==$saved||get_option($c::DIRTY)!==12)throw new RuntimeException('non-monotonic document page acknowledged');
$wpdb->out_of_order=false;$wpdb->scan_error=true;
$r=$c::scan();
if($r['state']!=='database_read_failed'||get_option($c::OPTION)!==$saved||get_option($c::DIRTY)!==12)throw new RuntimeException('document read failure acknowledged');
echo "PASS document identity pagination and incomplete read preserve prior evidence\n";
