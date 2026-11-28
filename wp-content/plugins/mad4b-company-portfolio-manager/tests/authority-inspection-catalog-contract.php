<?php
define('ABSPATH',__DIR__.'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label
";}
class WP_Error {public function __construct(public $code,public $message,public $data){}}
class MAD4B_Company_Portfolio_Manager_V1 {public static $central=true;public static function staging(){return self::$central;}}
class MAD4B_Company_Environment_Registry_V2 {
 public static function target($c,$e){return $c==='fixture-company'&&$e==='production'?['company_id'=>$c,'environment'=>$e,'site_uuid'=>'11111111-2222-3333-4444-555555555555','canonical_origin'=>'https://example.test','write_authorized'=>false]:[];}
}
class MAD4B_SCP_Policy {public static $allowed=false;public static function can_read(){return self::$allowed;}public static function can_admin(){return self::$allowed;}}
function current_user_can($cap){return true;}
function is_user_logged_in(){return true;}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=(object)$d;}
function wp_is_uuid($v){return preg_match('/^[a-f0-9-]{36}$/D',$v)===1;}
function untrailingslashit($v){return rtrim($v,'/');}
function wp_parse_url($v,$component){return parse_url($v,$component);}
function get_option($key,$default=[]){return $GLOBALS['store']??$default;}
class MAD4B_SCP_Admin_Remote_Parity {const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry {public static function binding($n,$c){return ['ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false];}}
require dirname(__DIR__).'/includes/class-mad4b-company-site-operations.php';
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-server-core-catalog.php';
class FixtureCatalog {use MAD4B_SCP_Server_Core_Catalog;public static function names($id){return self::declared_core_tools($id);}private static function write_tools(){return [];}}
$c=MAD4B_Company_Site_Operations_V1::class;$n=$c::ABILITY;$id='company_site_authority_inspection';
ck($c::project_authority_operation([])===[],'no source registration no catalog row');
$GLOBALS['abilities'][$n]=(object)[];
$c::abilities();
ck(!$c::registration_matches()&&$c::project_authority_operation([])===[],'foreign registration rejected');
unset($GLOBALS['abilities'][$n]);$c::abilities();
ck($c::registration_matches(),'exact registered ability owned by Addon');
ck(in_array($n,FixtureCatalog::names('mad4b-read'),true),'optional native read mount');
ck(!in_array($n,FixtureCatalog::names('mad4b-write'),true)&&!in_array($n,FixtureCatalog::names('mad4b-chatgpt'),true),'no write or direct ChatGPT mount');
$rows=$c::project_authority_operation(['other'=>['keep'=>true]]);
ck($rows['other']===['keep'=>true]&&$rows[$id]['trust_class']==='informational'&&$rows[$id]['remote_ability']===$n,'catalog discovery preserves original rows and does not confer execution');
ck($c::project_authority_operation([$id=>['foreign'=>true]])===[$id=>['foreign'=>true]],'collision preserved');
$input=['company'=>'fixture-company','environment'=>'production'];
ck($c::authority_inspection($input) instanceof WP_Error,'original admin permission required');
MAD4B_SCP_Policy::$allowed=true;
$r=$c::authority_inspection($input);
ck($r['latest_state']==='NOT_CHECKED'&&$r['summary']===null&&$r['authorization_conferred']===false,'no invented evidence');
$plan=$r['plan'];
$summary=['agent'=>true,'grant'=>true,'gates'=>true,'approval'=>true,'remote_write'=>false,'native_count'=>null];
$row=['operation'=>'site.authority.inspect','company_code'=>'fixture-company','environment'=>'production','site_uuid'=>$plan['site_uuid'],'canonical_origin'=>$plan['canonical_origin'],'plan_sha256'=>$plan['plan_sha256'],'state'=>'COMPLETED','requested_epoch'=>time()-10,'finished_at'=>gmdate('c'),'result_contract'=>'mad4b.company-site.authority-readback.v1','evidence_sha256'=>str_repeat('a',64),'request_id'=>'fixture','diagnostic'=>['route'=>'local_wpcli','finding'=>'AUTHORITY_INSPECTED','site_binding_verified'=>null,'presentation_fresh'=>null,'policy_blockers_count'=>0,'authority_summary'=>$summary]];
$GLOBALS['store']=[$row];
$r=$c::authority_inspection($input);
ck($r['summary']===$summary&&$r['summary_fresh']&&!$r['execution_ready'],'exact source diagnostic is advisory');
$GLOBALS['store']=[array_replace($row,['site_uuid'=>'foreign'])];
ck($c::authority_inspection($input)['summary']===null,'foreign identity ignored');
$GLOBALS['store']=[array_replace($row,['finished_at'=>gmdate('c',time()-8000)])];
ck(!$c::authority_inspection($input)['summary_fresh'],'stale diagnostic not fresh');
$GLOBALS['store']=[$row,array_replace($row,['requested_epoch'=>time(),'state'=>'QUEUED','expires_epoch'=>time()+100])];
ck($c::authority_inspection($input)['summary']===null,'pending request does not masquerade as completed');
ck($c::authority_inspection($input+['callback'=>'grant_ability']) instanceof WP_Error,'arbitrary operation parameters rejected');
$extended=$row;$extended['diagnostic']['authority_summary']['registry_counts']=['enabled_agents'=>2,'enabled_subjects'=>3,'grants'=>20,'wildcard_grants'=>0];
$GLOBALS['store']=[$extended];
ck($c::authority_inspection($input)['summary']['registry_counts']['grants']===20,'original counts preserved');
$extended['diagnostic']['authority_summary']['registry_counts']['wildcard_grants']=21;
$GLOBALS['store']=[$extended];
ck($c::authority_inspection($input)['summary']===null,'invalid counts rejected');
$scoped=$row;$scoped['diagnostic']['authority_summary']['native_count']=5;
$scoped['diagnostic']['authority_summary']['native_scope']=['central'=>[10,0],'site'=>[5,5],'unknown'=>[0,0],'featured_drift'=>true];
$GLOBALS['store']=[$scoped];
ck($c::authority_inspection($input)['summary']['native_scope']['site']===[5,5],'native scope retained');
$scoped['diagnostic']['authority_summary']['native_scope']['site']=[5,4];$GLOBALS['store']=[$scoped];
ck($c::authority_inspection($input)['summary']===null,'contradictory scope rejected');
$catalogName=$c::CATALOG_ABILITY;
ck(in_array($catalogName,FixtureCatalog::names('mad4b-read'),true)&&!in_array($catalogName,FixtureCatalog::names('mad4b-write'),true),'remote catalog private read mount');
ck($c::project_remote_catalog([])['company_remote_catalog']['trust_class']==='informational','catalog metadata does not grant dispatch');
$cp=$c::plan('fixture-company','production','site.catalog.inspect');
$cs=['families'=>['mad4b-read'=>['mad4b/new-reader'=>true],'vendor'=>['vendor/new-write'=>false]],
 'candidates'=>['mad4b/new-reader','vendor/unregistered'],'operations'=>['new_op'=>['vendor/new-write','vendor',true,false]],
 'alerts'=>['content'=>5,'configuration'=>2,'css'=>null,'readiness_event_held'=>null]];
$cr=array_replace($row,['operation'=>'site.catalog.inspect','plan_sha256'=>$cp['plan_sha256'],'result_contract'=>'mad4b.company-site.catalog-readback.v1',
 'diagnostic'=>['route'=>'local_wpcli','finding'=>'CATALOG_INSPECTED','site_binding_verified'=>null,'presentation_fresh'=>null,'policy_blockers_count'=>0,'catalog_snapshot'=>$cs]]);
$GLOBALS['store']=[$cr];
$r=$c::catalog_inspection($input+['limit'=>1]);
ck($r['registered_count']===2&&$r['candidate_count']===2&&$r['operation_count']===1&&$r['total_matches']===3&&$r['next_offset']===1,'all native inventories joined without conflation');
ck($r['alerts']['css']===null&&!$r['coverage_complete']&&!$r['authorization_conferred'],'unknown coverage not zero or execution');
ck($c::catalog_inspection($input+['offset'=>1]) instanceof WP_Error,'pagination requires exact receipt');
ck($c::catalog_inspection($input+['offset'=>1,'expected_evidence_sha256'=>str_repeat('b',64)]) instanceof WP_Error,'stale receipt cursor rejected');
$r=$c::catalog_inspection($input+['view'=>'operations','query'=>'new_op']);
ck($r['rows'][0]['provider']==='vendor'&&!$r['rows'][0]['central_execution_authorized'],'operation projection preserves provider without granting execution');
$r=$c::catalog_inspection($input+['query'=>'unregistered']);
ck($r['rows'][0]['registered']===false,'unregistered candidate not silently omitted');
$GLOBALS['store']=[array_replace($cr,['canonical_origin'=>'https://foreign.test'])];
ck($c::catalog_inspection($input)['registered_count']===null,'foreign catalog identity ignored');
$GLOBALS['store']=[$cr];$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['operations']['new_op'][2]=false;$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['operations']['new_op'][3]=true;
ck($c::catalog_inspection($input)['registered_count']===null,'contradictory original operation observation rejected');
$cr['diagnostic']['catalog_snapshot']['alert_sources']=['content'=>['provider-a'=>3,'provider-b'=>2],'configuration'=>['probe'=>2]];
$GLOBALS['store']=[$cr];
ck($c::catalog_inspection($input)['alert_sources']['content']['provider-a']===3,'original source breakdown preserved');
$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['alert_sources']['content']['provider-a']=4;
ck($c::catalog_inspection($input)['registered_count']===null,'inconsistent original counts rejected');
require dirname(__DIR__).'/includes/class-mad4b-company-reconcile-work-plan.php';
$GLOBALS['store']=[$cr];
$target=['site_uuid'=>$cp['site_uuid'],'canonical_origin'=>$cp['canonical_origin']];
$work=MAD4B_Company_Reconcile_Work_Plan_V1::federated_catalog_observation('fixture-company','production',$target);
ck($work['state']==='OBSERVED'&&$work['alerts']['content']===5&&!$work['reconciliation_verified']&&!$work['alert_closure_verified'],'original reconciliation consumes exact source observation');
$target['site_uuid']='foreign';
ck(MAD4B_Company_Reconcile_Work_Plan_V1::federated_catalog_observation('fixture-company','production',$target)['state']==='NOT_OBSERVED','reconciliation rejects foreign target');
$cr['diagnostic']['catalog_snapshot']['configuration_routing']=['groups'=>['future_family'=>['future_next_action'=>2]],'unclassified'=>0];
$GLOBALS['store']=[$cr];
ck($c::catalog_inspection($input)['configuration_routing']['groups']['future_family']['future_next_action']===2,'native future classification preserved');
$target=['site_uuid'=>$cp['site_uuid'],'canonical_origin'=>$cp['canonical_origin']];
$work=MAD4B_Company_Reconcile_Work_Plan_V1::federated_catalog_observation('fixture-company','production',$target);
ck($work['configuration_routing']['groups']['future_family']['future_next_action']===2&&!$work['authorizing'],'reconciliation consumes native routing without grant');
$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['configuration_routing']['unclassified']=1;
ck($c::catalog_inspection($input)['registered_count']===null,'contradictory classification totals rejected');
$cr['diagnostic']['catalog_snapshot']['configuration_routing']=['groups'=>['configuration'=>['configuration_job_manual_promotion'=>1],'investigation'=>['investigate_root_cause'=>1]],'unclassified'=>0];
$cr['diagnostic']['catalog_snapshot']['families']['mad4b-read']['mad4b/root-cause-remediation-plan']=true;
$cr['diagnostic']['catalog_snapshot']['families']['vendor']['mad4b/configuration-job-promote']=false;
$cr['diagnostic']['catalog_snapshot']['provider_observations']=['adapter_states'=>['SITE_DISABLED'=>1],'css_probe'=>['fresh'=>false,'complete'=>true,'observed_issues'=>7],'event_checks'=>['activation_ready'=>false]];
$GLOBALS['store']=[$cr];
$r=$c::catalog_inspection($input);
ck($r['alert_routes'][0]['effect']==='job_creation_only'&&$r['alert_routes'][0]['state']==='ORIGINAL_PROVIDER_REVIEW_ENTRYPOINT'&&!$r['alert_routes'][0]['execution_authorized'],'configuration promotion is not a repair');
ck($r['alert_routes'][1]['effect']==='read_plan'&&$r['alert_routes'][1]['state']==='ORIGINAL_PROVIDER_REVIEW_ENTRYPOINT','investigation uses original planner');
ck($r['provider_observations']['css_probe']['observed_issues']===7&&$r['alerts']['css']===null,'stale css evidence not current alert count');
ck(count($r['alert_routes'])===6&&!$r['alert_routes'][5]['execution_authorized'],'all families represented without grant');
$GLOBALS['store'][0]['finished_at']=gmdate('c',time()-8000);
ck($c::catalog_inspection($input)['alert_routes'][0]['state']==='STALE_CATALOG','stale route not current');
$GLOBALS['store']=[$cr];$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['families']['vendor']['mad4b/configuration-job-promote']=true;
ck($c::catalog_inspection($input)['alert_routes'][0]['state']==='EFFECT_UNVERIFIED','effect mismatch rejected');
$GLOBALS['store']=[$cr];$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['provider_observations']['css_probe']['fresh']=true;
ck($c::catalog_inspection($input)['registered_count']===null,'contradictory css observation rejected');
$cr['diagnostic']['catalog_snapshot']['native_observations']=['adapter_registry'=>['vendor-a','vendor-b'],'css_runtime'=>['manifest_present'=>false,'release'=>'none','epoch_match'=>null,'route_sample_count'=>0,'sample_states'=>[]],'event_provider_loaded'=>false];
$GLOBALS['store']=[$cr];$r=$c::catalog_inspection($input);
ck(count($r['native_observations']['adapter_registry'])===2&&$r['alerts']['css']===null&&!$r['native_observations']['event_provider_loaded'],'original runtime inventory not provider health');
$target=['site_uuid'=>$cp['site_uuid'],'canonical_origin'=>$cp['canonical_origin']];
$work=MAD4B_Company_Reconcile_Work_Plan_V1::federated_catalog_observation('fixture-company','production',$target);
ck($work['native_observations']===$r['native_observations']&&!$work['authorizing'],'original reconciliation receives fallback observations');
$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['native_observations']['adapter_registry']=['vendor-a','vendor-a'];
ck($c::catalog_inspection($input)['registered_count']===null,'duplicate adapter identity rejected');
$GLOBALS['store']=[$cr];$GLOBALS['store'][0]['diagnostic']['catalog_snapshot']['native_observations']['css_runtime']['route_sample_count']=1;
ck($c::catalog_inspection($input)['registered_count']===null,'contradictory css sample rejected');
$cr['diagnostic']['catalog_snapshot']['families']['mad4b-read']['mad4b/readiness-event-observation']=true;
$GLOBALS['store']=[$cr];
$r=$c::catalog_inspection($input);
$event=array_values(array_filter($r['alert_routes'],static fn($v)=>$v['family']==='readiness_event'))[0];
ck($event['ability']==='mad4b/readiness-event-observation'&&$event['state']==='ORIGINAL_PROVIDER_REVIEW_ENTRYPOINT'&&!$event['execution_authorized'],'new native event observation discovered');
$rn=$c::RECONCILE_ABILITY;
ck(!in_array($rn,$c::registered_read_abilities(),true),'no reconciliation ability without original readiness provider');
if(true){
 class MAD4B_Company_Reconcile_Operation_Readiness_V1{
  static function inspect($company,$env,$uuid){return ['company_code'=>$company,'environment'=>$env,'site_uuid'=>$uuid,'execution_authorized_by_this_report'=>false];}
 }
}
$GLOBALS['abilities'][$rn]=(object)[];
$c::abilities();
ck(!in_array($rn,$c::registered_read_abilities(),true),'foreign reconciliation registration rejected');
unset($GLOBALS['abilities'][$rn]);$c::abilities();
ck(in_array($rn,FixtureCatalog::names('mad4b-read'),true)&&!in_array($rn,FixtureCatalog::names('mad4b-write'),true),'original reconciliation read surface only');
$projection=$c::project_remote_catalog([]);
ck($projection['company_release_reconciliation']['trust_class']==='informational','reconciliation dynamically projected');
ck($c::project_remote_catalog(['company_release_reconciliation'=>['foreign'=>true]])['company_release_reconciliation']===['foreign'=>true],'existing catalog entry preserved');
$ri=$input+['expected_site_uuid'=>$cp['site_uuid']];
MAD4B_SCP_Policy::$allowed=false;
ck($c::release_reconciliation_inspection($ri) instanceof WP_Error,'reconciliation requires original read permission');
MAD4B_SCP_Policy::$allowed=true;
ck($c::release_reconciliation_inspection($input) instanceof WP_Error,'exact site UUID required');
ck($c::release_reconciliation_inspection($ri+['grant'=>true]) instanceof WP_Error,'reject caller-supplied grant');
ck($c::release_reconciliation_inspection($ri)===['company_code'=>'fixture-company','environment'=>'production','site_uuid'=>$cp['site_uuid'],'execution_authorized_by_this_report'=>false],'reuse exact original readiness callback');
MAD4B_Company_Portfolio_Manager_V1::$central=false;
ck(!$c::registration_matches()&&$c::project_authority_operation([])===[],'central scope retained');
