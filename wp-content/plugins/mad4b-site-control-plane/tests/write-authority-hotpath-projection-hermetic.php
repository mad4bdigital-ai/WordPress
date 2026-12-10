<?php
define('ABSPATH', __DIR__);
function get_option($key, $default = false) { return $GLOBALS['stored'] ?? $default; }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string)$value)); }
function wp_get_environment_type() { return $GLOBALS['environment']; }
class MAD4B_SCP_Context_Authority {
    const AI_REVIEW_ABILITY = 'fixture/ai';
    const AI_REVIEW_CONTRACT = 'fixture.ai-review.v1';
    public static $calls = 0;
    public static function ai_review_catalog_eligible() { ++self::$calls; return false; }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$c = MAD4B_SCP_Staging_Write_Authority::class;
$prop = new ReflectionProperty($c,'candidate_identity');
if(PHP_VERSION_ID < 80100)$prop->setAccessible(true);
$sha=str_repeat('a',40);
$exact=['source_commit_sha'=>$sha,'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('c',64),'artifact_identity'=>'mad4b-site-control-plane-fixture-'.$sha];
foreach(['production','staging','development','local'] as $environment) {
 $GLOBALS['environment']=$environment;
 foreach(['match','changed','missing','partial','not_ready','legacy'] as $case){
  $stored=['contract'=>$c::CONTRACT,'ready'=>$case!=='not_ready']+$exact;
  $current=['available'=>true]+$exact;
  if($case==='changed')$current['build_fingerprint']=str_repeat('d',64);
  if($case==='missing')$current=['available'=>false];
  if($case==='partial')unset($stored['package_manifest_digest']);
  if($case==='legacy'){$stored=['contract'=>$c::CONTRACT,'ready'=>true];$current=['available'=>false];}
  $GLOBALS['stored']=$stored;
  $prop->setValue(null,$current);
  $before=MAD4B_SCP_Context_Authority::$calls;
  check($c::effective()===in_array($case,['match','legacy'],true),'Readiness semantics '.$environment.'/'.$case);
  check(MAD4B_SCP_Context_Authority::$calls===$before,'Readiness must not evaluate optional AI catalog');
  $projection=$c::status();
  check(isset($projection['approval_policy_contract']) && MAD4B_SCP_Context_Authority::$calls===$before+1,'Explicit status retains approval projection');
 }
}
echo "Write authority hotpath projection isolation: PASS (24 cases)\n";
