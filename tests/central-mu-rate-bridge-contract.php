<?php
/** Hermetic event and authority contract for the two rate-policy MU bridges. */
define('ABSPATH', __DIR__.'/');
define('WP_CONTENT_DIR',sys_get_temp_dir());
$GLOBALS['hooks']=[];$GLOBALS['options']=[];$GLOBALS['scheduled']=0;
function add_action($name,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$name][]=[$cb,$priority,$args];}
function get_option($name,$default=''){return $GLOBALS['options'][$name]??$default;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));}
function mad4b_rate_authoring_enabled(){return $GLOBALS['authoring']??false;}
class MAD4B_Rate_Planner{static function schedule(){$GLOBALS['scheduled']++;}}
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$root=getenv('MAD4B_MU_ROOT');check(is_dir($root),'MU root missing');
require $root.'/147-mad4b-tour-rate-cache-lifecycle.php';
require $root.'/mad4b-rate-plan-company-policy-recheck-v1.php';
check(count($GLOBALS['hooks']['updated_option']??[])===2,'updated hooks');
check(count($GLOBALS['hooks']['added_option']??[])===2,'added hooks');
check(count($GLOBALS['hooks']['deleted_option']??[])===1,'deleted hooks');
check(count($GLOBALS['hooks']['updated_post_meta']??[])===1,'meta hooks');
$GLOBALS['options']['home']='https://tours.dev.mad4b.com';
check(!MAD4B_Tour_Rate_Cache_Lifecycle_V1::signal('test'),'non-wayfa must not write signal');
$GLOBALS['authoring']=false;
check(!MAD4B_Rate_Plan_Company_Policy_Recheck_V1::queue('mad4b_company_policy_registry_v2'),'disabled planner');
check($GLOBALS['scheduled']===0,'no schedule while disabled');
$GLOBALS['authoring']=true;
check(!MAD4B_Rate_Plan_Company_Policy_Recheck_V1::queue('unrelated_option'),'irrelevant option');
MAD4B_Rate_Plan_Company_Policy_Recheck_V1::updated('mad4b_company_policy_registry_v2','same','same');
check($GLOBALS['scheduled']===0,'unchanged policy must not schedule');
MAD4B_Rate_Plan_Company_Policy_Recheck_V1::updated('mad4b_company_policy_registry_v2','old','new');
check($GLOBALS['scheduled']===1,'changed policy schedules once');
MAD4B_Rate_Plan_Company_Policy_Recheck_V1::added('mad4b_guide_daily_base_cost_v1','x');
check($GLOBALS['scheduled']===2,'added approved basis schedules');
MAD4B_Rate_Plan_Company_Policy_Recheck_V1::deleted('mad4b_guide_daily_base_cost_v1');
check($GLOBALS['scheduled']===3,'deleted approved basis schedules');
echo "CENTRAL_MU_RATE_BRIDGE_CONTRACT: PASS\n";
