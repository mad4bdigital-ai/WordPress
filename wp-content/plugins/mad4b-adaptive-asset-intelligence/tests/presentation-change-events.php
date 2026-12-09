<?php
define('ABSPATH','/mock/');
define('WP_CONTENT_DIR',__DIR__.'/fixture');
class WP_Post { public $ID; public $post_type; function __construct($id,$type){$this->ID=$id;$this->post_type=$type;} }
function wp_get_environment_type(){return 'staging';}
function home_url($p='/'){return 'https://fixture.invalid/';}
function site_url($p='/'){return home_url($p);}
function wp_parse_url($u,$k=null){return parse_url($u,$k);}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$a=null){$GLOBALS['opts'][$k]=$v;return true;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function sanitize_text_field($s){return strip_tags($s);}
function do_action(...$args){}
$GLOBALS['scheduled']=[];
function wp_next_scheduled($hook){return in_array($hook,$GLOBALS['scheduled'],true)?time()+90:false;}
function wp_schedule_single_event($at,$hook){$GLOBALS['scheduled'][]=$hook;return true;}

function wp_is_post_revision($id){return $id===99;}
function wp_is_post_autosave($id){return false;}
function get_post_status($id){return $id===5?'draft':'publish';}
function get_post_type($id){return [1=>'jet-engine',2=>'elementor_library',3=>'custom_public',4=>'private',5=>'page',99=>'page'][$id]??'page';}
function get_post_type_object($t){return (object)['public'=>$t==='custom_public'||$t==='page'];}
$GLOBALS['opts']=['mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>'e5e64bca-ed62-48d2-b2b3-dff693cd702a','brand_id'=>'4f422f41f1564dc2a687326ac7c21634']];
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-asset-intelligence.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
$c='MAD4B_SCP_Adaptive_Asset_Intelligence';
foreach([[1,'_listing_data'],[1,'_elementor_data'],[2,'_elementor_conditions'],[3,'_elementor_page_settings'],[4,'_elementor_data'],[5,'_elementor_data'],[99,'_elementor_data'],[6,'_elementor_css'],[9,'litespeed_no_cache'],[9,'litespeed_no_image_lazy'],[9,'litespeed_no_vpi'],[11,'litespeed_vpi_list_mobile']] as [$id,$k])$c::presentation_meta_changed(0,$id,$k);
$c::presentation_status_changed('draft','publish',new WP_Post(7,'jet-smart-filters'));
$c::presentation_status_changed('draft','draft',new WP_Post(8,'elementor_library'));
$r=$c::flush_presentation_changes();sort($r['documents']);
if($r['documents']!==[1,2,3,7,9]||empty($r['queued'])||count($c::queue())!==1)throw new RuntimeException(json_encode($r));
if($c::flush_presentation_changes()['documents']!==[])throw new RuntimeException('duplicate flush');
$dirty=(int)get_option(MAD4B_SCP_Adaptive_Presentation_Discovery::DIRTY,0);
if($dirty<=0||$GLOBALS['scheduled']!==['mad4b_adaptive_presentation_scan'])throw new RuntimeException('presentation retirement did not schedule discovery');
$c::presentation_status_changed('publish','trash',new WP_Post(7,'jet-smart-filters'));
$restored=$c::flush_presentation_changes();
if($restored['documents']!==[7]||!$restored['queued']||(int)get_option(MAD4B_SCP_Adaptive_Presentation_Discovery::DIRTY,0)<=$dirty)throw new RuntimeException('status restoration lost discovery refresh');
if($GLOBALS['scheduled']!==['mad4b_adaptive_presentation_scan'])throw new RuntimeException('duplicate scan scheduled');

if($c::authored_presentation_key('_elementor_css'))throw new RuntimeException('derived CSS loop');
echo "PASS authored metadata, shared listing, publish transition, dynamic CPT, deduplication and derived CSS exclusion\n";
