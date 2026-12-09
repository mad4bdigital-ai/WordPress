<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$a=false){$GLOBALS['options'][$k]=$v;return true;}
function do_action(...$args){}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v));}
class MAD4B_SCP_Site_Profile {
 static function current_environment(){return $GLOBALS['env'];}
 static function site_uuid(){return 'site-one';}
}
class MAD4B_SCP_Post_Update_Continuation {
 static $reads=0;
 static function approved_grant_baseline(){++self::$reads;return [];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-authority-reviews-bridge.php';
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$c=MAD4B_SCP_Authority_Reviews_Bridge::class;
$GLOBALS['env']='staging';$GLOBALS['options']=[];
$p=['contract'=>'mad4b.authority-auto-reconciliation.v1','site_uuid'=>'site-one','plan_sha256'=>str_repeat('a',64),'source_commit_sha'=>str_repeat('b',40),'agent_public_id'=>'agent','missing_exact_grants'=>[],'needs_review'=>[],'subject_conflicts'=>[],'candidate_binding_match'=>true];
$c::capture($p);
check(MAD4B_SCP_Post_Update_Continuation::$reads===0,'No missing grants: no baseline scan');
for($i=0;$i<300;$i++)$p['missing_exact_grants'][]=['ability'=>'fixture/write-'.$i,'provider'=>'core','reason'=>'missing_exact_grant'];
$c::capture($p);
check($c::status()['unresolved']===300&&$c::status()['total']===300,'Never truncate unresolved worklist');
check(MAD4B_SCP_Post_Update_Continuation::$reads===1,'One baseline scan for entire missing worklist');
foreach($c::status()['entries'] as $r)check($r['authorization_granted']===false&&$r['automatic_grant_issued']===false,'No authority created');
$p['missing_exact_grants']=array_slice($p['missing_exact_grants'],0,20);
$c::capture($p);
check($c::status()['unresolved']===20&&$c::status()['total']===250,'Prune only resolved history');
$stored=$GLOBALS['options'][$c::OPTION];
$stored['foreign']=['site_uuid'=>'site-two','resolved'=>false,'last_seen'=>1,'state'=>'REVIEW_REQUIRED'];
$stored['oldest']=['site_uuid'=>'site-one','resolved'=>true,'last_seen'=>1,'state'=>'RESOLVED_BY_CURRENT_READBACK'];
$GLOBALS['options'][$c::OPTION]=$stored;
$c::capture($p);
$stored=$GLOBALS['options'][$c::OPTION];
check(isset($stored['foreign'])&&$stored['foreign']['resolved']===false,'Never resolve another company from current readback');
check(!isset($stored['oldest']),'Oldest closed row pruned first');
$p['missing_exact_grants']=[];
$c::capture($p);
check(MAD4B_SCP_Post_Update_Continuation::$reads===3,'No baseline scan after missing grants resolved');
check($c::status()['unresolved']===1,'Only foreign unresolved row retained');
$before=$GLOBALS['options'][$c::OPTION];
$GLOBALS['env']='production';$c::capture($p);
check($GLOBALS['options'][$c::OPTION]===$before,'No environment scope expansion');
echo "Authority review retention and baseline scan isolation: PASS (9 cases)\n";
