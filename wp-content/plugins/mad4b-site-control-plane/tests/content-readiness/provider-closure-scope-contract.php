<?php
// No WordPress database or live mutation.
define('ABSPATH','/isolated/');
// Standalone fixture: mirror the WordPress compatibility function on PHP 7.4.
if (!function_exists('str_starts_with')) {function str_starts_with($haystack,$needle){return $needle==='' || strpos($haystack,$needle)===0;}}
require dirname(__DIR__,2).'/includes/class-mad4b-scp-content-readiness-alerts.php';
$m=new ReflectionMethod('MAD4B_SCP_Content_Readiness_Alerts','rule_enabled_for');
if (PHP_VERSION_ID < 80100) $m->setAccessible(true);
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
foreach([[],['complete'=>true],['coverage_complete'=>true]] as $scope){
    ck($m->invoke(null,['source'=>'mad4b-dynamic-cost-readiness'],$scope)===false,'generic scan cannot close dynamic cost issue');
}
$issue=['source'=>'mad4b-destination-term-integrity','code'=>'origin_missing','post_type'=>'tours-and-activities'];
$cfg=['post_types'=>['tours-and-activities'],'origin_fields'=>['tours-and-activities'=>'origin']];
ck($m->invoke(null,$issue,$cfg)===false,'unavailable term owner cannot close issue');
if(true){class MAD4B_Destination_Term_Alerts_V1 {public static $verdict=false;public static function can_resolve($issue){return self::$verdict;}}}
ck($m->invoke(null,$issue,$cfg)===false,'negative owner proof denied');
MAD4B_Destination_Term_Alerts_V1::$verdict='yes';
ck($m->invoke(null,$issue,$cfg)===false,'nonboolean owner proof denied');
MAD4B_Destination_Term_Alerts_V1::$verdict=true;
ck($m->invoke(null,$issue,$cfg)===true,'exact owner proof accepted');
ck($m->invoke(null,['source'=>'native','post_type'=>'tours-and-activities','code'=>'origin_missing'],$cfg)===true,'native origin rule retained');
ck($m->invoke(null,['source'=>'mad4b-rate-planner'],[])===false,'planner ownership retained');
