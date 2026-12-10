<?php
// Exercise source-restored local view with no live WordPress effects.
define('ABSPATH',__DIR__);define('MAD4B_SCP_DIR',dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/');
class WP_Error{public function __construct(public $code,public $message='',public $data=[]){}}
function is_wp_error($x){return $x instanceof WP_Error;}
function current_user_can($cap){return $GLOBALS['caps'][$cap]??false;}
function get_role($name){return (object)['capabilities'=>['mad4b_manage_company_operations'=>true]];}
function home_url($path){return 'https://fixture.invalid'.$path;}
function post_type_exists($name){return false;}
function __($s,$domain=''){return $s;}
function add_menu_page(...$args){$GLOBALS['menus'][]=$args;}
function add_submenu_page(...$args){$GLOBALS['menus'][]=$args;}
class MAD4B_SCP_Admin_UI{const PAGE_SLUG='mad4b-control-plane';}
class MAD4B_SCP_Admin_Route_Registry{public static function register(...$args){$GLOBALS['routes'][$args[0]]=$args[1];}}
class MAD4B_SCP_Skill_Registry{public static $enrolled=true;public static $reads=0;public static function catalog_enabled(){return self::$enrolled;}public static function levels(){return ['site','connection','provider','adapter','workflow'];}public static function list_skills(){self::$reads++;return $GLOBALS['skills'];}public static function status(){return ['catalog_enabled'=>true];}}
class MAD4B_SCP_Skill_Seeder{const SEED_VERSION=30;}
class MAD4B_SCP_Skill_Runtime_Certification{
 public static $live=['persistence'=>'read_only_live_inspection','checks'=>['catalog_fixture'=>true],'blockers'=>['profile_app_mapping_mismatch']];
 public static $last_checks=null;
 public static function current_status(){return self::$live;}
 public static function persisted_status(){return ['ready'=>true,'build_identity_current'=>false];}
 public static function capability_readiness($c){self::$last_checks=$c;return ['local_operations_ready'=>($c['catalog_fixture']??null)===true,'external_app_projection_ready'=>false];}
}
class MAD4B_SCP_Site_Profile{public static function status(){return ['skills_enabled'=>true];}}
function ck($ok,$why){if(!$ok)throw new RuntimeException($why);echo 'PASS '.$why."\n";}
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-skills-admin-ui.php';
$c='MAD4B_SCP_Skills_Admin_UI';$GLOBALS['caps']=[];$GLOBALS['skills']=[];
ck(is_wp_error($c::operations_snapshot())&&MAD4B_SCP_Skill_Registry::$reads===0,'denied before registry read');
$GLOBALS['caps']['mad4b_manage_company_operations']=true;MAD4B_SCP_Skill_Registry::$enrolled=false;
ck(is_wp_error($c::operations_snapshot())&&MAD4B_SCP_Skill_Registry::$reads===0,'unenrolled site denied before catalog read');
MAD4B_SCP_Skill_Registry::$enrolled=true;
for($i=0;$i<231;$i++)$GLOBALS['skills'][]=['level'=>'site','target'=>'_site','name'=>'fixture-'.$i,'enabled'=>true];
$seen=[];$offset=0;do{$v=$c::operations_snapshot($offset);foreach($v['skills'] as $s){if(isset($seen[$s['name']]))throw new RuntimeException('duplicate');$seen[$s['name']]=true;}$offset=$v['next_offset'];}while($offset!==null);
ck(count($seen)===231&&$v['catalog_count']===231,'complete pagination past legacy 120');
ck($v['local_operations_ready']&&$v['app_binding_optional_for_local_operations']&&!$v['capability_readiness']['external_app_projection_ready'],'local catalog independent of optional app');
ck($v['read_only']&&$v['authority_effect']==='none'&&!$v['historical_certificate_build_current'],'historic evidence distinguished from current');
$manifest=$GLOBALS['skills'];$manifest[]=['level'=>'site','target'=>'_site','name'=>'missing-required','enabled'=>true];$manifest[]=['level'=>'site','target'=>'_site','name'=>'nile-optional','enabled'=>true];
$coverage=$c::coverage_plan($GLOBALS['skills'],$manifest,false);
ck($coverage['manifest_rows']===233&&$coverage['available_rows']===231&&$coverage['missing_required']===['site:_site:missing-required']&&$coverage['missing_optional']===['site:_site:nile-optional'],'coverage evaluates full manifest past legacy 150');
ck(!$coverage['execution_allowed']&&$coverage['read_only'],'advisory coverage cannot execute');
$c::register_menu();ck($GLOBALS['menus'][0][2]==='mad4b_manage_company_operations'&&$GLOBALS['menus'][1][3]==='manage_options','separate menu permissions preserved');
ck($GLOBALS['routes'][$c::OPERATIONS_PAGE_SLUG]==='mad4b_manage_company_operations'&&$GLOBALS['routes'][$c::PAGE_SLUG]==='manage_options','exact admin route policy preserved');

ck($coverage['coverage_observation_complete']&&!$coverage['content_digest_parity_verified'],'logical coverage never proves package bytes');
$missing=$c::coverage_plan($GLOBALS['skills'],[],false);
ck(!$missing['coverage_observation_complete']&&$missing['next_action']==='inspect_original_manifest_and_catalog','empty manifest cannot indicate clean coverage');
$default=$c::coverage_plan([], [['level'=>'site','target'=>'_site','name'=>'default-enabled']],false);
ck($default['missing_required']===['site:_site:default-enabled'],'omitted enabled follows native seed default');
$one=['level'=>'site','target'=>'_site','name'=>'duplicate','enabled'=>true];
$dupe=$c::coverage_plan([$one,$one],[$one,$one],false);
ck(!$dupe['coverage_observation_complete']&&$dupe['available_rows']===0&&count($dupe['duplicate_manifest_ids'])===1&&count($dupe['duplicate_catalog_ids'])===1,'ambiguous identities do not count as available');
$invalid=$c::coverage_plan([array_replace($one,['enabled'=>'false'])],[array_replace($one,['name'=>[]])],false);
ck(!$invalid['coverage_observation_complete']&&$invalid['invalid_catalog_rows']===1&&$invalid['invalid_manifest_rows']===1,'malformed rows do not fabricate readiness');
foreach(['fresh','historical','unknown','malformed'] as $case){
 MAD4B_SCP_Skill_Runtime_Certification::$live=['persistence'=>$case==='fresh'||$case==='malformed'?'read_only_live_inspection':($case==='historical'?'persisted_certificate':null),'checks'=>$case==='malformed'?'invalid':['catalog_fixture'=>true]];
 $v=$c::operations_snapshot();
 ck(MAD4B_SCP_Skill_Runtime_Certification::$last_checks===($case==='fresh'?['catalog_fixture'=>true]:[]),'only fresh array checks enter readiness '.$case);
 ck($v['local_operations_ready']===($case==='fresh')&&$v['historical_certificate_ready']&&!$v['historical_certificate_build_current'],'historical certificate never substitutes for current readiness '.$case);
 ck($v['read_only']&&$v['authority_effect']==='none','diagnostic remains nonauthorizing '.$case);
}
