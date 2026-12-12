<?php
// Native owner regression: in-memory WordPress and database contracts.
define('ABSPATH',__DIR__.'/fixture/');
$GLOBALS['opts']=['home'=>'https://fixture.invalid'];
$GLOBALS['meta']=[];$GLOBALS['links']=0;
function add_action(...$args){}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['opts'][$key]=$value;return true;}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
function update_post_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=[$value];return true;}
function get_post_meta($id,$key='',$single=false){$m=$GLOBALS['meta'][$id]??[];return $key===''?$m:($single?($m[$key][0]??''):($m[$key]??[]));}
function get_post_status($id){return 'publish';}
class MAD4B_SCP_Adaptive_Asset_Intelligence {
 public static function identity():array{return ['uuid'=>'12345678-1234-4321-8123-123456789abc','host'=>'fixture.invalid','environment'=>'staging'];}
}
class FixtureDB {
 public $prefix='wp_';public $options='wp_options';public $locked=false;public $deny=false;public $invalidated=false;
 public function prepare($sql,...$args){return $sql;}
 public function get_var($sql){
  if(str_contains($sql,'GET_LOCK')){if($this->deny)return 0;$this->locked=true;return 1;}
  if(str_contains($sql,'RELEASE_LOCK')){$this->locked=false;return 1;}
  return $GLOBALS['links'];
 }
 public function query($sql){$this->invalidated=str_contains($sql,'mad4b_ccss_global_generation_v1');return 1;}
}
$GLOBALS['wpdb']=new FixtureDB();
$root=dirname(__DIR__).'/modules/critical-css/';
require $root.'421-mad4b-public-critical-css-coverage.php';
require $root.'422-mad4b-public-critical-css-v2-consumer.php';
function verify($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label."\n";}
$mark=new ReflectionMethod(MAD4B_Public_Critical_CSS_Coverage_V1::class,'mark');
$test=new ReflectionMethod(MAD4B_Public_Critical_CSS_Consumer_V2::class,'unrelated_property_events');
$mark->invoke(null,'post:properties',42);
$mark->invoke(null,'post:properties',42);
$mark->invoke(null,'post:properties',42);
$journal=get_option('mad4b_ccss_public_event_journal_v1');
verify(array_column($journal['events'],'generation')===[1,2,3],'repeated_property_events_preserve_order');
verify(get_option('mad4b_ccss_listing_generation_v1')===3&&get_post_meta(42,'_mad4b_ccss_route_generation_v1',true)===3,'listing_and_object_generations');
verify(!$GLOBALS['wpdb']->locked,'lock_released');
$GLOBALS['meta'][17]=['tour_mode'=>['tour']];
$ctx=['type'=>'tours-and-activities','object_id'=>17];
verify($test->invoke(null,$ctx,1,3,'<html>independent tour</html>'),'ordered_unrelated_property_history');
verify(!$test->invoke(null,$ctx,1,3,'<html>property 42</html>'),'rendered_dependency_rejected');
$GLOBALS['links']=1;verify(!$test->invoke(null,$ctx,1,3,'<html>independent tour</html>'),'related_property_rejected');
$GLOBALS['links']=null;verify(!$test->invoke(null,$ctx,1,3,'<html>independent tour</html>'),'unknown_relation_rejected');$GLOBALS['links']=0;
$GLOBALS['meta'][17]['hotel_ref']=['42'];verify(!$test->invoke(null,$ctx,1,3,'<html>independent tour</html>'),'meta_dependency_rejected');unset($GLOBALS['meta'][17]['hotel_ref']);
$GLOBALS['opts']['mad4b_ccss_public_event_journal_v1']['events']=[ $journal['events'][0],$journal['events'][2] ];
verify(!$test->invoke(null,$ctx,1,3,'<html>independent tour</html>'),'missing_event_rejected');
$mark->invoke(null,'navigation',0,true);
verify(get_option('mad4b_ccss_global_generation_v1')===4&&get_option('mad4b_critical_css_home_dirty_v1')===1,'global_invalidation');
$GLOBALS['wpdb']->deny=true;$mark->invoke(null,'post:properties',42);
verify($GLOBALS['wpdb']->invalidated,'busy_lock_invokes_global_invalidation');
echo "PASS native Critical CSS event fixture\n";
