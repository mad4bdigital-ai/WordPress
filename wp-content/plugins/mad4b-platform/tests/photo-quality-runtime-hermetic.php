<?php
define('ABSPATH', __DIR__);
$GLOBALS['hooks']=[];$GLOBALS['schedule']=false;$GLOBALS['optin']=null;$GLOBALS['ensures']=0;$GLOBALS['events']=[];
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function apply_filters($h,$v,...$args){return $h==='mad4b/tour_photo_quality/scheduling_enabled'?($GLOBALS['optin']??$v):$v;}
function wp_get_schedule($h){return $GLOBALS['schedule'];}
function wp_next_scheduled($h,$args=[]){return in_array([$h,$args],$GLOBALS['events'],true);}
function wp_schedule_single_event($t,$h,$args=[]){$GLOBALS['events'][]=[$h,$args];}
function get_post_type($id){return 'tours-and-activities';}
class MAD4B_Tour_Photo_Quality_V1 {
 public static function ensure_scan_schedule(){++$GLOBALS['ensures'];}
 public static function issues(){}
 public static function scheduled(){}
 public static function scheduled_one($id){}
}
function ck($v,$msg){if(!$v)throw new RuntimeException($msg);echo "PASS $msg\n";}
require dirname(__DIR__).'/modules/presentation/tour-sections/photo-quality-runtime.php';
foreach(['mad4b_tour_photo_quality_scan','mad4b_tour_photo_quality_scan_one','cron_schedules','mad4b/content_readiness/external_issues','admin_init','transition_post_status','added_post_meta','updated_post_meta','deleted_post_meta'] as $h)
 ck(count($GLOBALS['hooks'][$h]??[])===1,'one_owner_'.$h);
$admin=$GLOBALS['hooks']['admin_init'][0];$meta=$GLOBALS['hooks']['updated_post_meta'][0];
$admin();$meta(1,12,'gallery',[]);
ck($GLOBALS['ensures']===0&&!$GLOBALS['events'],'no_unrequested_schedule');
$GLOBALS['schedule']='mad4b_photo_quality_hourly';$admin();$meta(1,12,'gallery',[]);$meta(1,12,'gallery',[]);
ck($GLOBALS['ensures']===1&&count($GLOBALS['events'])===1,'inherit_schedule_and_deduplicate_single_event');
$GLOBALS['schedule']=false;$GLOBALS['optin']=true;$admin();
ck($GLOBALS['ensures']===2,'explicit_site_optin');
$GLOBALS['optin']=false;$GLOBALS['schedule']='mad4b_photo_quality_hourly';$admin();$meta(1,13,'gallery',[]);
ck($GLOBALS['ensures']===2&&count($GLOBALS['events'])===1,'explicit_optout_no_new_events');
