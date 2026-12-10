<?php
define('ABSPATH',__DIR__.'/');
function add_action(...$args){}
function get_role($role){return isset($GLOBALS['fixture_roles'][$role])?(object)array('capabilities'=>$GLOBALS['fixture_roles'][$role]):null;}
function current_user_can($cap){return in_array($cap,$GLOBALS['fixture_caps'],true);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
class WP_Error {private $code;function __construct($c,$m='',$d=null){$this->code=$c;}function get_error_code(){return $this->code;}}
require dirname(__DIR__).'/includes/class-mad4b-scp-company-master-admin.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-skill-runtime-certification.php';
function check($ok,$why){if(!$ok){fwrite(STDERR,"FAIL: ".$why.PHP_EOL);exit(1);}}
$c=MAD4B_SCP_Company_Master_Admin::class;
$GLOBALS['fixture_roles']=array('author'=>array('read'=>true,'edit_posts'=>true),'editor'=>array('read'=>true,'publish_posts'=>true),'operator'=>array('read'=>true),'company_translation_manager'=>array('read'=>true,'create_users'=>true));
$GLOBALS['fixture_caps']=array($c::CAP,'read','edit_posts','create_users');
check($c::roleWithinCaller('author'),'contained staff role');
check(!$c::roleWithinCaller('editor'),'unheld capability rejected');
check(!$c::roleWithinCaller('operator'),'legacy operator not delegated');
check(!$c::roleWithinCaller('administrator'),'administrator not delegated');
check(!$c::roleWithinCaller('company_translation_manager'),'forbidden capability even if caller holds it');
$r=$c::createStaff(array('role'=>'operator'));
check($r instanceof WP_Error&&$r->get_error_code()==='mad4b_staff_role_denied','deny before account creation');
$GLOBALS['fixture_caps']=array();
$r=$c::createStaff(array('role'=>'author'));
check($r instanceof WP_Error&&$r->get_error_code()==='mad4b_company_access_denied','unauthorized caller denied');
$s=MAD4B_SCP_Skill_Runtime_Certification::class;
$keys=array('site_profile_enrolled','skills_feature_enabled','storage_initialized','storage_writable','seed_pack_ready','provider_reconciliation_ready','provider_mutation_absent','provider_skill_delete_absent','base_skills_enabled','read_abilities_registered','skill_write_abilities_absent','snapshot_has_enabled_skills','snapshot_identity_ready','snapshot_identity_skill_count_matches','build_provenance_identity_ready');
$checks=array_fill_keys($keys,true);
$q=$s::capability_readiness($checks);
check($q['catalog_read_ready']&&$q['local_operations_ready']&&!$q['external_app_projection_ready']&&!$q['authoring_ready']&&!$q['execution_authority_granted']&&!$q['mutation_performed'],'local catalog independent of external app');
$checks['profile_app_mapping_bound']=true;
$q=$s::capability_readiness($checks);
check($q['external_app_projection_ready']&&!$q['authoring_ready'],'editor remains policy disabled');
$checks['editor_enabled']=true;$checks['scripts_disabled']=true;
$q=$s::capability_readiness($checks);
check($q['authoring_ready']&&!$q['execution_authority_granted'],'readiness never authorizes');
foreach($keys as $key){$bad=$checks;$bad[$key]=false;$q=$s::capability_readiness($bad);
 if($key==='build_provenance_identity_ready'){
  check($q['catalog_read_ready']&&$q['local_operations_ready']&&!$q['authoring_ready']&&!$q['external_app_projection_ready']&&!$q['execution_authority_granted']&&in_array('build_provenance_identity_unavailable',$q['external_app_blockers'],true),'build provenance only gates external projection');
 }else{
  check(!$q['catalog_read_ready']&&!$q['local_operations_ready']&&!$q['authoring_ready']&&in_array($key,$q['catalog_blockers'],true),'missing '.$key.' blocks catalog');
 }
}
foreach([false,null,'true',1] as $value){
 $bad=$checks;$bad['build_provenance_identity_ready']=$value;$q=$s::capability_readiness($bad);
 check($q['catalog_read_ready']&&!$q['external_app_projection_ready']&&!$q['authoring_ready']&&!$q['execution_authority_granted'],'nonverified build cannot qualify external projection');
 $bad=$checks;$bad['seed_pack_ready']=$value;$q=$s::capability_readiness($bad);
 check(!$q['catalog_read_ready']&&!$q['local_operations_ready'],'nonverified local evidence cannot qualify catalog');
}
echo "Local catalog and external build separation: PASS (8 cases)".PHP_EOL;
echo "PASS: staff authority containment and skill capability readiness (25 cases)".PHP_EOL;
$live=['ready'=>false,'persistence'=>'read_only_live_inspection','checks'=>['seed_pack_ready'=>true,'provider_reconciliation_ready'=>true,'build_provenance_identity_ready'=>false],'blockers'=>['build_provenance_identity_unavailable']];
foreach(['healthy_files','seed_drift','provider_drift','historical','untyped','inconsistent','missing_blocker','ready_current','ready_stale'] as $case){
 $l=$live;$p=['build_identity_current'=>true];
 if($case==='seed_drift'){$l['checks']['seed_pack_ready']=false;$l['blockers']=['seed_pack_not_ready'];}
 if($case==='provider_drift'){$l['checks']['provider_reconciliation_ready']=false;$l['blockers']=['provider_reconciliation_not_ready'];}
 if($case==='historical'){$l['persistence']='persisted_certificate';$l['checks']['seed_pack_ready']=false;$l['blockers']=['seed_pack_not_ready'];}
 if($case==='untyped'){$l['checks']['seed_pack_ready']='false';$l['blockers']=['seed_pack_not_ready'];}
 if($case==='inconsistent')$l['blockers']=['seed_pack_not_ready'];
 if($case==='missing_blocker')$l['checks']['seed_pack_ready']=false;
 if(in_array($case,['ready_current','ready_stale'],true)){$l['ready']=true;$l['checks']['build_provenance_identity_ready']=true;$l['blockers']=[];$p['build_identity_current']=$case==='ready_current';}
 $g=$s::repair_guidance($l,$p);
 $expected=in_array($case,['seed_drift','provider_drift'],true)?true:(in_array($case,['healthy_files','ready_current','ready_stale'],true)?false:null);
 check($g['skills_reconcile_required']===$expected,'typed live repair guidance '.$case);
 check(!$g['execution_allowed_by_guidance']&&!$g['mutation_performed']&&!$g['historical_certificate_proves_current_runtime_failure'],'repair guidance cannot authorize '.$case);
 if($case==='ready_current')check($g['next_action']==='none','current certificate is no-op');
 if($case==='ready_stale')check($g['next_action']==='record_current_build_certification','stale certificate needs evidence not file repair');
}
echo "PASS: 9 typed live repair guidance cases".PHP_EOL;
