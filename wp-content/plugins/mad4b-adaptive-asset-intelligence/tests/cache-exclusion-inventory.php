<?php
define('ABSPATH','/mock/');
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-asset-intelligence.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
class DBFixture {
 public $posts='posts';public $postmeta='postmeta';public $last_error='';
 public $ids=[1,2];public $failure=false;
 public function prepare($q,...$args){return $q;}
 public function get_col($q){if($this->failure){$this->last_error='fixture';return [];}return $this->ids;}
}
$wpdb=new DBFixture();
$GLOBALS['flags']=[1=>['litespeed_no_cache'=>['1','1']],2=>['litespeed_no_vpi'=>['1'],'litespeed_no_image_lazy'=>['0']]];
function get_post($id){return (object)['post_status'=>'publish','post_type'=>$id===1?'page':'new_public_type'];}
function get_post_meta($id,$key,$single){return $GLOBALS['flags'][$id][$key]??[];}
$c='MAD4B_SCP_Adaptive_Presentation_Discovery';
$r=$c::cache_exclusion_inventory();
if($r['documents']!==2||$r['duplicate_metadata_rows']!==1||$r['counts']!==['litespeed_no_cache'=>1,'litespeed_no_image_lazy'=>0,'litespeed_no_vpi'=>1]||$r['automatic_removal'])throw new RuntimeException(json_encode($r));
if($r!==$c::cache_exclusion_inventory())throw new RuntimeException('unstable inventory');
$GLOBALS['flags'][1]['litespeed_no_cache']=[];
if($r['digest']===$c::cache_exclusion_inventory()['digest'])throw new RuntimeException('removal not observed');
$wpdb->failure=true;
if($c::cache_exclusion_inventory()['state']!=='read_failed')throw new RuntimeException('false empty inventory');
echo "PASS exclusion counts, dynamic post types, duplicates, revision, read failure, no removal\n";
