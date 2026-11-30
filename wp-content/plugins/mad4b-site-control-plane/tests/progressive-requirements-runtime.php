<?php
/** Generic adaptive condition engine: isolated synthetic runtime, zero real side effects. */
define('ABSPATH', '/');
// This hermetic fixture does not load WordPress compat.php on PHP 7.4.
if (!function_exists('array_is_list')) {
    function array_is_list(array $values): bool {
        $index = 0;
        foreach ($values as $key => $value) if ($key !== $index++) return false;
        return true;
    }
}
class WP_Error {
	private $code;
	public function __construct($code,$message=''){$this->code=$code;}
	public function get_error_code(){return $this->code;}
}
function is_wp_error($x){return $x instanceof WP_Error;}
function add_action($name,$callback,$priority=10){}
function wp_has_ability($x){return false;}
function wp_register_ability($name,$def){$GLOBALS['abilities'][$name]=$def;}
function add_option($name,$value,$unused='',$autoload=false){
	if(isset($GLOBALS['options'][$name]))return false;
	$GLOBALS['options'][$name]=$value;return true;
}
function get_option($name,$default=array()){return $GLOBALS['options'][$name]??$default;}
function delete_option($name){unset($GLOBALS['options'][$name]);return true;}
class MAD4B_SCP_Test_Ability {
	public function get_name(){return 'vendor/create-cruise';}
	public function get_input_schema(){return array('type'=>'object',
		'properties'=>array(
			'itinerary'=>array('type'=>'string'),
			'post_status'=>array('type'=>'string')),
		'required'=>array('itinerary'));}
	public function get_meta(){return array('show_in_rest'=>!empty($GLOBALS['fixture_rest_exposed']),'annotations'=>array('readonly'=>false));}
}
function wp_get_abilities(){return array('vendor/create-cruise'=>new MAD4B_SCP_Test_Ability());}
function wp_get_ability($name){return $name==='vendor/create-cruise'
	?new MAD4B_SCP_Test_Ability():null;}
class MAD4B_SCP_Policy {
	public static function can_admin(){return true;}
	public static function can_mutate(){return true;}
	public static function can_read(){return true;}
}
class MAD4B_SCP_Authorization {
	public static function authorize_mutation($ability,$lane,$provider,$input){return true;}
}
class MAD4B_SCP_Audit {
	public static function storage_status(){return array('ready'=>true);}
	public static function record($ability,$payload=array(),$status='ok'){
		$GLOBALS['audit'][]=$ability;return empty($GLOBALS['audit_fail']);
	}
}
class MAD4B_SCP_Site_Profile {
	public static function status() {
		return array('configured'=>true,'origin_match'=>true,'environment_match'=>true,
			'environment'=>($GLOBALS['site_environment']??'staging'),'site_uuid'=>'11111111-2222-4333-8444-555555555555',
			'profile_digest'=>str_repeat('3',64));
	}
}
class MAD4B_SCP_Selected_Head_Update {
	const APPLY_ABILITY='mad4b/control-plane-selected-head-apply';
	public static function plan($input){
		$ready=!empty($GLOBALS['ready']);
		$sha=$input['candidate_source']['reference'];
		return array(
			'source'=>array('resolved_sha'=>$sha),
			'plan_sha256'=>hash('sha256',$sha.'|'.($ready?'ready':'blocked')),
			'eligible'=>$ready,
			'blockers'=>$ready?array():array('selected_head_opt_in_disabled',
				'exact_staging_binding_required',
				'mad4b_selected_head_certified_artifact_unavailable'),
			'package_identity'=>$ready?array('build_fingerprint'=>str_repeat('a',64),
				'package_manifest_digest'=>str_repeat('b',64)):array());
	}
}
class MAD4B_SCP_Live_Acceptance_Observer {
	public static function build_provenance_status() {
		$installed=!empty($GLOBALS['already_installed']);
		return array(
			'manifest_valid'=>true,
			'runtime_manifest_match'=>$installed,
			'stale'=>!$installed,
			'source_commit_sha'=>$GLOBALS['target_sha'],
			'build_fingerprint'=>str_repeat('a',64),
			'package_manifest_digest'=>str_repeat('b',64),
			'artifact_identity'=>'mad4b-site-control-plane-test-fixture',
		);
	}
}
class MAD4B_SCP_External_Handshake_Evidence {
	public static function status(){
		return array('verified'=>!empty($GLOBALS['already_installed']),
			'package_identity_match'=>!empty($GLOBALS['already_installed']),
			'build_fingerprint_match'=>!empty($GLOBALS['already_installed']),
			'source_commit_sha'=>$GLOBALS['target_sha'],
			'package_build_fingerprint'=>str_repeat('a',64),
			'package_manifest_digest'=>str_repeat('b',64));
	}
}
class MAD4B_SCP_Operation_Pipeline {
	public static function compile($input){
		return array('operation_id'=>$input['operation'],
			'pipeline_sha256'=>str_repeat('e',64),
			'registry_catalog_sha256'=>str_repeat('d',64),
			'stages'=>array(
				array('id'=>'discover','type'=>'read','required'=>true,
					'enabled'=>true,'ability_registered'=>true),
				array('id'=>'verify','type'=>'readback','required'=>true,
					'enabled'=>true,'ability_registered'=>true)));
	}
}
class MAD4B_SCP_Operation_Registry {
	public static function status() {
		$a=array('id'=>'content.create_draft',
			'planner'=>'mad4b/content-orchestration-plan',
			'executor'=>'mad4b/content-apply-bundle',
			'planner_registered'=>true,'executor_registered'=>true,
			'descriptor_binding_ready'=>true,'supports'=>array('content','draft'));
		$operations=array($a);
		if(!empty($GLOBALS['extra_operation']))
			$operations[]=array_merge($a,array('id'=>'content.update_draft'));
		for($i=0;$i<($GLOBALS['extra_catalog_count']??0);$i++) $operations[]=array_merge($a,array('id'=>sprintf('fixture.operation-%04d',$i)));
		return array('operations'=>$operations,'catalog_sha256'=>str_repeat('d',64));
	}
	public static function operation($id) {
		if (!in_array($id,array('content.create_draft','content.update_draft'),true))
			return new WP_Error('mad4b_operation_not_registered');
		return array('id'=>$id,'planner'=>'mad4b/content-orchestration-plan',
			'executor'=>'mad4b/content-apply-bundle',
			'descriptor_binding_ready'=>true,
			'capability_descriptor_bindings'=>array('canonical'=>str_repeat('c',64)));
	}
}
class MAD4B_SCP_Context_Authority {
	public static function status(){return array(
		'quarantined_source_record_count'=>!empty($GLOBALS['brand_quarantine'])?1:0);
	}
	public static function brand_core_coverage(){
		$ready=!empty($GLOBALS['brand_ready']);
		return array('ready'=>$ready,'authority_manifest_fingerprint'=>str_repeat('b',64),
			'context_fingerprint'=>str_repeat('c',64),
			'coverage'=>array_fill_keys(array('brand_strategy','tone_of_voice','editorial_guidelines'),
				array('ready'=>$ready,'conflict'=>false)));
	}
}
function check($truth,$label){
	if(!$truth){fwrite(STDERR,'FAIL: '.$label.PHP_EOL);exit(1);}
}
function sanitize_text_field($s){return trim((string)$s);}
function apply_filters($tag,$value){return $tag==='mad4b_scp_dynamic_provider_manifests'?($GLOBALS['provider_manifest_fixture']??$value):$value;}
require dirname(__DIR__).'/includes/class-mad4b-scp-dynamic-provider-contract.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-progressive-requirements.php';
MAD4B_SCP_Progressive_Requirements::boot();
MAD4B_SCP_Progressive_Requirements::register_abilities();
check(isset($GLOBALS['abilities'][MAD4B_SCP_Progressive_Requirements::PLAN_ABILITY]) &&
	isset($GLOBALS['abilities'][MAD4B_SCP_Progressive_Requirements::LINK_ABILITY]),
	'read and governed link abilities must both register');
$third_party=MAD4B_SCP_Progressive_Requirements::discover(array(
	'intent'=>'ability.vendor.create-cruise'));
check(!is_wp_error($third_party) && 1===$third_party['match_count'] &&
	$third_party['auto_selection']['target_ability_name']==='vendor/create-cruise' &&
	!$third_party['auto_selection']['capability_verified'],
	'Uncertified third-party Ability was not dynamically inventoried or was considered approved');
check($third_party['results'][0]['planner_inputs']['schema_available'] &&
	$third_party['results'][0]['planner_inputs']['variables'][0]['name']==='itinerary',
	'Registered provider input schema failed to materialize variable names safely');
$third_plan=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'auto','mode'=>'detached','intent'=>'ability.vendor.create-cruise'));
check(!is_wp_error($third_plan) &&
	$third_plan['resolved_provider']==='registry.ability' &&
	$third_plan['resolved_target_ability_name']==='vendor/create-cruise' &&
	!$third_plan['authorization_granted'] &&
	count($third_plan['remaining_hard_requirements'])===3,
	'Third-party Ability auto-plan bypassed original permission or exact approval');
$inventory=MAD4B_SCP_Progressive_Requirements::discover(array('intent'=>'content.create_draft'));
check(!is_wp_error($inventory) && 1===$inventory['match_count'] &&
	'content.create_draft'===$inventory['auto_selection']['id'],
	'Canonical registry discovery failed');
$auto=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'auto','mode'=>'detached','intent'=>'content.create_draft'));
check(!is_wp_error($auto) && 'registry.operation'===$auto['resolved_provider'] &&
	'content.create_draft'===$auto['resolved_target_operation_id'],
	'Automatic operation selection did not bind exact registered target');
$GLOBALS['extra_operation']=true;
$ambiguous=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'auto','mode'=>'linked','intent'=>'content.'));
check(is_wp_error($ambiguous) &&
	'mad4b_progressive_auto_ambiguous'===$ambiguous->get_error_code(),
	'Multiple registered operations were selected without disambiguation');
$GLOBALS['extra_operation']=false;
$sha=$GLOBALS['target_sha']=str_repeat('f',40);
$input=array('operation_id'=>'wordpress.selected_head','mode'=>'detached','attempt'=>1,
	'candidate_source'=>array('repository'=>'mad4bdigital-ai/WordPress',
		'type'=>'commit','reference'=>$sha),'reason'=>'Test retry planning');
$first=MAD4B_SCP_Progressive_Requirements::plan($input);
check(!is_wp_error($first) && 'REMEDIATION_REQUIRED'===$first['state'] &&
	count($first['remaining_hard_requirements'])>=3,'first attempt omitted mandatory trust gates');
check(empty($first['effect_connected']) && empty($first['mutation_performed']) &&
	empty($first['skip_duplicate_install']), 'detached planning created an effect or claimed installed HEAD');
check(!$first['policy_downgrade_permitted'] && !$first['install_per_retry'] &&
	!$first['package_recreation_per_retry'],'repeat request must not weaken trust or reinstall');
$input['attempt']=2;
$second=MAD4B_SCP_Progressive_Requirements::plan($input);
check(!is_wp_error($second) && count($first['remaining_hard_requirements'])===
	count($second['remaining_hard_requirements']),
	'retry number alone cannot clear original trust gates');
$linked=$input;$linked['mode']='linked';$linked['attempt']=1;
$lp=MAD4B_SCP_Progressive_Requirements::plan($linked);
check($lp['effect_connected'] && !$lp['authorization_granted'] &&
	!$lp['external_effect_performed'] && $lp['linked_handoff_may_be_queued'],
	'linked planning must show a real handoff without executing target');
$bad=$linked;$bad['expected_plan_sha256']=str_repeat('0',64);
$bad['confirmation']='QUEUE EXACT GOVERNED WORK HANDOFF';
check(is_wp_error(MAD4B_SCP_Progressive_Requirements::link($bad)),
	'stale linked plan was accepted');
$apply=$linked;$apply['expected_plan_sha256']=$lp['plan_sha256'];
$apply['confirmation']='QUEUE EXACT GOVERNED WORK HANDOFF';
$r=MAD4B_SCP_Progressive_Requirements::link($apply);
check(is_array($r)&&!empty($r['pending_handoff_recorded']) &&
	!empty($r['mutation_performed']) && !$r['effect_executed'] &&
	$r['state']==='pending_separate_effect_approval',
	'approved linked work handoff not persisted separately from execution');
$dupe=MAD4B_SCP_Progressive_Requirements::link($apply);
check(is_array($dupe)&&'already_queued'===$dupe['state'] &&
	!$dupe['mutation_performed'],'repeat attempt created another side effect');
$GLOBALS['ready']=true;
$GLOBALS['already_installed']=false;
$changed=MAD4B_SCP_Progressive_Requirements::plan($linked);
$change_approval=$linked;
$change_approval['expected_plan_sha256']=$changed['plan_sha256'];
$change_approval['confirmation']='QUEUE EXACT GOVERNED WORK HANDOFF';
$changed_result=MAD4B_SCP_Progressive_Requirements::link($change_approval);
check(is_array($changed_result) &&
	'queued_plan_stale_reconciliation_required'===$changed_result['state'],
	'Changing the retry observations must not create another linked action');
$GLOBALS['already_installed']=true;
$installed=MAD4B_SCP_Progressive_Requirements::plan($linked);
check(!is_wp_error($installed) && $installed['skip_duplicate_install'] &&
	$installed['already_installed_exact_head_verified'] &&
	!$installed['install_per_retry'],'exact verified installed build must skip repeat installation');
$newapply=$linked;$newapply['expected_plan_sha256']=$installed['plan_sha256'];
$newapply['confirmation']='QUEUE EXACT GOVERNED WORK HANDOFF';
$installed_effect=MAD4B_SCP_Progressive_Requirements::link($newapply);
check(is_wp_error($installed_effect),'Exact installed build must never queue another installation');
$GLOBALS['already_installed']=false;
$needs=MAD4B_SCP_Progressive_Requirements::plan($linked);
check(!$needs['skip_duplicate_install'],'caller-supplied/replayed old installation proof bypassed new readback');
$GLOBALS['brand_quarantine']=true;
$brand=MAD4B_SCP_Progressive_Requirements::plan(array('operation_id'=>'context.brand_core','mode'=>'detached'));
check(!is_wp_error($brand)&&count($brand['remaining_hard_requirements'])===4,
	'quarantined Brand context was treated as clear');
$GLOBALS['brand_quarantine']=false;$GLOBALS['brand_ready']=true;
$brand=MAD4B_SCP_Progressive_Requirements::plan(array('operation_id'=>'context.brand_core','mode'=>'detached'));
check($brand['conditions_satisfied'] && empty($brand['remaining_hard_requirements']),
	'fresh trusted context evidence failed to converge');
$registry=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'registry.operation','mode'=>'linked',
	'target_operation_id'=>'content.create_draft'));
check(!is_wp_error($registry)&&$registry['effect_connected']&&
	$registry['effect_ability']==='mad4b/content-orchestration-plan' &&
	$registry['state']==='REMEDIATION_REQUIRED' &&
	count($registry['remaining_hard_requirements'])===3 &&
	!$registry['conditions_satisfied'],
	'Any registered operation should discover planner but never auto-grant execution');
$nonregistered=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'registry.operation','mode'=>'detached',
	'target_operation_id'=>'arbitrary.system_exec'));
check(is_wp_error($nonregistered),
	'External operation or arbitrary callback cannot be admitted as a generic effect');
$GLOBALS['site_environment']='production';
$portable=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'registry.ability','mode'=>'detached',
	'target_ability_name'=>'vendor/create-cruise'));
check(!is_wp_error($portable) && !$portable['production_mutation_authorized'],
	'Read-only dynamic discovery should work on verified Production without authorizing writes');
$production_link=MAD4B_SCP_Progressive_Requirements::plan(array(
	'operation_id'=>'registry.ability','mode'=>'linked',
	'target_ability_name'=>'vendor/create-cruise'));
check(is_wp_error($production_link) &&
	'mad4b_progressive_link_staging_only'===$production_link->get_error_code(),
	'Linked effect cannot be scheduled on Production without a separate policy');
$GLOBALS['site_environment']='staging';
$unknown=MAD4B_SCP_Progressive_Requirements::plan(array('operation_id'=>'untrusted.php_callback','mode'=>'linked'));
check(is_wp_error($unknown),'arbitrary callback must not enter operation registry');
$pure=MAD4B_SCP_Progressive_Requirements::decide(
	array('operation_identity'=>$sha,'canonical_observation_digest'=>str_repeat('a',64),
		'canonical_ready'=>false,'effect_ability'=>'mad4b/executor',
		'conditions'=>array(array('id'=>'external_rights','ready'=>false,'policy'=>'hard',
			'phase'=>'before_effect'),
			array('id'=>'cache_refresh','ready'=>false,'policy'=>'advisory','phase'=>'before_effect'))),
	'linked',7,'exact-staging','any.adapter');
check($pure['remaining_hard_requirements']===array('external_rights') &&
	!$pure['conditions_satisfied'] && !$pure['policy_downgrade_permitted'],
	'soft optional work improperly relaxed mandatory external rights');
$GLOBALS['extra_catalog_count']=4096;
$large=MAD4B_SCP_Progressive_Operation_Discovery::catalog();
check(!is_wp_error($large)&&$large['count']>4096,'Real registry expansion must not hit a fixed ceiling');
$tail=MAD4B_SCP_Progressive_Operation_Discovery::select($large,'fixture.operation',50,4050);
check($tail['count']===46 && $tail['next_offset']===null && $tail['match_count']===4096,'Expanded registry tail missing');
check(!$tail['executor_invoked'] && !$tail['mutation_performed'],'Discovery must never execute');
unset($GLOBALS['extra_catalog_count']);
// Pagination must cover the whole admitted catalog, not rewind at offset 1000.
$full = array('operations'=>array());
for($i=0;$i<4096;$i++){
    $full['operations'][]=array('id'=>sprintf('fixture.%04d',$i));
}
$seen=array();$cursor=0;
do {
    $page=MAD4B_SCP_Progressive_Operation_Discovery::select($full,'',50,$cursor);
    foreach($page['results'] as $row){
        check(!isset($seen[$row['id']]),'Repeated catalog row beyond legacy offset');
        $seen[$row['id']]=true;
    }
    $next=$page['next_offset'];
    check($next===null||$next>$cursor,'Cursor must advance');
    $cursor=$next;
} while($cursor!==null);
check(count($seen)===count($full['operations']),'Catalog tail omitted');
$past=MAD4B_SCP_Progressive_Operation_Discovery::select($full,'',50,count($seen)+1);
check($past['count']===0&&$past['next_offset']===null,'Past end must not rewind');
$grouped=MAD4B_SCP_Progressive_Operation_Discovery::select($full,'',null,0,array(),'family');
check($grouped['group_count']===1 && $grouped['results'][0]['operation_count']===4096 && !$grouped['unambiguous'],'Grouped counts are descriptive');
$filtered=MAD4B_SCP_Progressive_Requirements::discover(array('filters'=>array('provider'=>'vendor'),'group_by'=>'function'));
check(!is_wp_error($filtered)&&$filtered['match_count']===1&&$filtered['results'][0]['group']==='cruise'&&!isset($filtered['results'][0]['planner_inputs']),'Dynamic namespace/function filter');
check(is_wp_error(MAD4B_SCP_Progressive_Requirements::discover(array('group_by'=>'execute'))),'Reject unsupported grouping');
$adaptive=MAD4B_SCP_Progressive_Operation_Discovery::select($full,'',null,0);
check($adaptive['adaptive_page_size']&&$adaptive['count']===25&&$adaptive['next_offset']===25,'Adaptive broad browse');
$focused=MAD4B_SCP_Progressive_Operation_Discovery::select($full,'fixture.000',null,0);
check($focused['match_count']===10&&$focused['count']===10&&$focused['next_offset']===null,'Adaptive focused browse');
if (true) { class MAD4B_SCP_Provider_Compatibility_Certification {
 public static function capability_certification($ref){
  $GLOBALS['fixture_cert_calls']=($GLOBALS['fixture_cert_calls']??0)+1;
  return ['contract'=>'mad4b.provider-capability-certification-result.v1','provider_id'=>$ref['provider_id'],'authorizing'=>!empty($GLOBALS['fixture_cert_authorizing']),'read_only'=>true,'artifact'=>['runtime_artifact_fingerprint'=>str_repeat('a',64),'private_fixture'=>'must not project'],'capabilities'=>['travel.create'=>['capability_id'=>'travel.create','abilities'=>[empty($GLOBALS['fixture_cert_mismatch'])?'vendor/create-cruise':'vendor/other'],'certification_level'=>'READ_COMPATIBLE','activation_stage'=>'shadow','structural_compatible'=>true,'write_eligible'=>false,'behavioral_evidence'=>['behavioral_verified'=>false,'rollback_verified'=>false],'capability_contract_digest'=>str_repeat('b',64)]]];
 }
 public static function runtime_candidate_graph() {
  return array('contract'=>'mad4b.provider-runtime-candidate-graph.v1','authorizing'=>false,'candidates'=>array(
   array('ability'=>'vendor/create-cruise','provider_key'=>'actual_vendor','adapter_id'=>'cruise_adapter','authorizing'=>false,'policy_state'=>'REVIEWED_POLICY_OVERLAY','policy_matches'=>array(array('provider_id'=>'actual_vendor','capability_id'=>'travel.create'))),
   array('ability'=>'vendor/create-cruise','provider_key'=>'untrusted','adapter_id'=>'untrusted','authorizing'=>true)
  ));
 }
}
}
$provider_catalog=MAD4B_SCP_Progressive_Operation_Discovery::catalog();
$provider_match=MAD4B_SCP_Progressive_Operation_Discovery::select($provider_catalog,'',null,0,array('provider'=>'actual_vendor','semantic_family'=>'travel'));
check($provider_match['match_count']===1,'Runtime provider and reviewed semantic family must match');
$tag=$provider_match['results'][0]['classification'];
check($tag['namespace']==='vendor'&&$tag['capability']==='travel.create'&&$tag['adapter']==='cruise_adapter'&&$tag['provider_basis']==='runtime_adapter_declaration','Provider provenance lost');
check(!$provider_match['results'][0]['capability_verified'],'Metadata must not certify execution');
$h=MAD4B_SCP_Progressive_Requirements::discover(array('hierarchy'=>array('semantic_family','provider','function'),'filters'=>array('provider'=>'actual_vendor')));
check(!is_wp_error($h)&&$h['match_count']===1&&$h['group_count']===1&&!$h['unambiguous'],'Hierarchical discovery must not select an executor');
check($h['results'][0]['path']===array('semantic_family'=>'travel','provider'=>'actual_vendor','function'=>'cruise'),'Hierarchy path is derived from actual data');
check($h['results'][0]['drilldown_filters']['provider']==='actual_vendor','Missing drilldown filter');
check($h['results'][0]['drilldown_primary_filters']['semantic_family']==='travel','Missing exact path constraint');
check(is_wp_error(MAD4B_SCP_Progressive_Requirements::discover(array('hierarchy'=>array('provider','provider')))),'Duplicate dimensions rejected');
$multi=array('operations'=>array(array('id'=>'ability.vendor.create-cruise','target_ability_name'=>'vendor/create-cruise','provider_declarations'=>array('providers'=>array('a','b'),'capabilities'=>array('travel.create','booking.create')))));
$m=MAD4B_SCP_Progressive_Operation_Discovery::select($multi,'',null,0,array('provider'=>'b','semantic_family'=>'booking'));
check($m['match_count']===1&&$m['results'][0]['classification']['provider']==='multiple','Multi-provider membership must be discoverable');
$multi['operations'][]=array('id'=>'ability.vendor.single','target_ability_name'=>'vendor/single','provider_declarations'=>array('providers'=>array('b')));
$g=MAD4B_SCP_Progressive_Operation_Discovery::select($multi,'',100,0,array('provider'=>'b'),'',array('provider'));
foreach($g['results'] as $group){
 $d=MAD4B_SCP_Progressive_Operation_Discovery::select($multi,'',100,0,$group['drilldown_filters'],'',array(),$group['drilldown_primary_filters']);
 check($d['match_count']===$group['operation_count'],'Drilldown must reproduce exclusive group count');
}

// Single-level and hierarchical facets use identical exact primary
// classification semantics, even when a provider has multiple memberships.
$single=MAD4B_SCP_Progressive_Operation_Discovery::select($multi,'',100,0,array('provider'=>'b'),'provider');
check(count($single['results'])===2,'Single-level provider groups distinct');
foreach($single['results'] as $group){
 $d=MAD4B_SCP_Progressive_Operation_Discovery::select($multi,'',100,0,$group['drilldown_filters'],'',array(),$group['drilldown_primary_filters'],$group['drilldown_identity']);
 check($d['match_count']===$group['operation_count'],'Single-level drilldown preserves exclusive group count');
}
foreach(array(
 array('intent'=>array('bad')),array('operation_id'=>42),array('intent'=>str_repeat('x',161)),
 array('intent'=>"\xFF"),array('include_routing'=>'true'),array('include_descriptor'=>1),
 array('federated'=>null),array('offset'=>-1),array('offset'=>'1'),array('limit'=>0),
 array('limit'=>101),array('limit'=>1.5)
) as $invalid) check(is_wp_error(MAD4B_SCP_Progressive_Requirements::discover($invalid)),'Direct caller malformed discovery input denied');
$far=MAD4B_SCP_Progressive_Requirements::discover(array('offset'=>PHP_INT_MAX,'limit'=>1));
check(!is_wp_error($far)&&$far['count']===0&&$far['next_offset']===null,'Huge offset remains a valid empty page without rewind');
$canonical=MAD4B_SCP_Progressive_Operation_Discovery::select(array('operations'=>array(array('id'=>'x.y','executor'=>'vendor/execute','capability_family'=>'canonical_operation_registry'))),'',null,0);
check($canonical['results'][0]['classification']['namespace']==='vendor'&&$canonical['results'][0]['classification']['provider_basis']==='ability_namespace_not_verified_provider','Canonical namespace must not imply provider verification');
if(true){
class MAD4B_SCP_Skill_Registry { public static function list_skills(){return array(array('logical_id'=>'adapter:fixture:demo','level'=>'adapter','target'=>'fixture','name'=>'demo','enabled'=>true),array('logical_id'=>'adapter:fixture:demo'));}}
class MAD4B_SCP_Remote_Operation_Parity { public static function status(){return array('operations'=>array(array('operation_id'=>'demo_remote','provider'=>'fixture','feature_id'=>'demo','remote_ability'=>'vendor/create-cruise','remote_parity_ready'=>true,'capability_tags'=>array('demo'))),'rejected_registration_count'=>1);}}
}
$base=MAD4B_SCP_Progressive_Operation_Discovery::catalog();
$GLOBALS['provider_manifest_fixture']=[['provider_id'=>'fixture-provider','existing_registry_identity'=>'fixture','implementation_version'=>'2.0','supports'=>['fixture_read','fixture_write']]];
$manifest_view=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($base);
$manifest_rows=array_values(array_filter($manifest_view['operations'],static function($r){return ($r['capability_family']??'')==='dynamic_provider_manifests';}));
if(count($manifest_rows)!==2||$manifest_view['source_coverage']['dynamic_provider_manifests']['capability_count']!==2)throw new RuntimeException('manifest coverage incomplete');
foreach($manifest_rows as $row)if(!$row['discovery_only']||$row['available']||$row['authorizing']||$row['capability_verified']||$row['executor']!=='')throw new RuntimeException('manifest unexpectedly executable');
$manifest_page=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'filters'=>['source'=>'dynamic_provider_manifests','provider'=>'fixture-provider'],'limit'=>1]);
if(($manifest_page['match_count']??null)!==2)throw new RuntimeException('manifest filter/paging not complete: '.json_encode(array_keys($manifest_page)));
unset($GLOBALS['provider_manifest_fixture']);
$fed=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($base);
check($fed['count']===$base['count']+3+$fed['source_coverage']['native_host_registry']['count'],'Federation must preserve source records without duplicates');
check($fed['source_coverage']['managed_skills']['invalid_count']===1&&$fed['source_coverage']['remote_operation_parity']['state']==='PARTIAL_OR_REJECTED','Source gaps hidden');
$one=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'managed_skills')));
check($one['match_count']===1&&!$one['unambiguous']&&$one['auto_selection']===null&&$one['results'][0]['skill_enabled']&&!$one['results'][0]['available'],'Skill must remain non-executable metadata');
$one=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'remote_operation_parity')));
check($one['match_count']===1&&!$one['results'][0]['capability_verified']&&$one['results'][0]['remote_parity_reported']&&$one['auto_selection']===null,'Remote record cannot confer execution');
if(true){
class WP_REST_Abilities_V1_Run_Controller {
 public function execute_ability(){throw new RuntimeException('not invoked');}
 public function check_ability_permissions(){throw new RuntimeException('not invoked');}
}
function rest_get_server(){return new class {
 public function get_routes(){
 if(!empty($GLOBALS['fixture_rest_exposed'])){
  $c=new WP_REST_Abilities_V1_Run_Controller();
  return array('/wp-abilities/v1/abilities/(?P<name>[a-z0-9/-]+)/run'=>array(array('show_in_index'=>true,'methods'=>array('POST'=>true),'callback'=>array($c,'execute_ability'),'permission_callback'=>array($c,'check_ability_permissions'))));
 }
 return array('/fixture/v1/x'=>array(array('show_in_index'=>true,'methods'=>array('GET'=>true,'POST'=>true),'callback'=>function(){throw new RuntimeException('must not execute');}),array('show_in_index'=>false,'methods'=>array('DELETE'=>true))),'/fixture/v1/hidden'=>array(array('show_in_index'=>false,'methods'=>array('GET'=>true))));}
};}
class MAD4B_Company_Environment_Registry_V2 {
 public static function admin(){return !empty($GLOBALS['company_fixture_admin']);}
 public static function discover(){return array('fixture'=>array('company_id'=>'fixture','environments'=>array('staging'=>array('company_id'=>'fixture','environment'=>'staging','capabilities'=>array('content.read'=>array('candidate_available'=>true,'execute_authorized'=>true)),'authorized_connections'=>array('native_mcp'=>array('state'=>'external_session_only','credential'=>'not-projected'),'wpcli_ssh'=>array('state'=>'diagnostic_only','central_write_authorized'=>true))))));}
}
}
$fed=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($base);
check($fed['source_coverage']['company_environments']['state']==='SOURCE_PERMISSION_REQUIRED','Company source permission cannot be bypassed');
check($fed['source_coverage']['rest_routes']['count']===1&&$fed['source_coverage']['rest_routes']['method_count']===2,'Only indexed route methods included');
$rest=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'rest_routes','rest_method'=>'POST')));
check($rest['match_count']===1&&!$rest['results'][0]['permission_evaluated']&&!$rest['results'][0]['available']&&$rest['auto_selection']===null,'REST metadata not invocation');
$GLOBALS['company_fixture_admin']=true;
$c=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('company'=>'fixture','environment'=>'staging')));
check($c['match_count']===1&&$c['results'][0]['candidate_reported']&&!$c['results'][0]['capability_verified']&&!isset($c['results'][0]['execute_authorized']),'Company declaration cannot convey grants');
unset($GLOBALS['company_fixture_admin']);
$fed=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($base);
check($fed['source_coverage']['runtime_adapter_declarations']['count']===1&&$fed['source_coverage']['runtime_adapter_declarations']['invalid_count']===1,'Adapter census must exclude authorizing rows');
$a=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'runtime_adapter_declarations')));
check($a['match_count']===1&&$a['auto_selection']===null&&!$a['results'][0]['available'],'Adapter declaration cannot execute');
check($a['results'][0]['identity_edges'][0]['target_id']==='ability.vendor.create-cruise'&&$a['results'][0]['identity_edges'][0]['authorizing']===false,'Exact adapter identity edge missing');
$r=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'remote_operation_parity')));
check($r['results'][0]['identity_edges'][0]['target_id']==='ability.vendor.create-cruise','Exact remote identity edge missing');
check(!$r['identity_graph']['equivalence_inferred']&&!$r['identity_graph']['authorizing'],'Identity relation must not infer equivalence or authority');
check($r['source_coverage']['host_authorized_external_federation']['state']==='EXTERNAL_ATTESTATION_REQUIRED','External federation cannot be inferred locally');
$diagnostic=$base;
$diagnostic['operations'][]=array('id'=>'fixture.optional','capability_family'=>'canonical_operation_registry','executor'=>'vendor/missing-optional','required_runtime'=>false);
$diagnostic['operations'][]=array('id'=>'fixture.required','capability_family'=>'canonical_operation_registry','executor'=>'vendor/missing-required','required_runtime'=>true);
$g=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($diagnostic);
check($g['identity_graph']['unresolved_by_requirement']['optional']===1,'Optional registration gap classification');
check($g['identity_graph']['unresolved_by_requirement']['required']===1,'Required registration gap classification');
check(array_sum($g['identity_graph']['unresolved_by_requirement'])===$g['identity_graph']['unresolved_edge_count'],'Gap counts must reconcile');
$reverse=array_column($fed['operations'],null,'id');
$incoming=$reverse['ability.vendor.create-cruise']['incoming_identity_edges']??array();
check(in_array('remote:demo_remote',array_column($incoming,'source_id'),true),'Reverse remote reference missing');
foreach($incoming as $edge) check($edge['authorizing']===false,'Reverse edge must be non-authorizing');
check($fed['identity_graph']['reverse_indexed_identity_count']>0,'Reverse index count missing');
$exact=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruise'));
check($exact['match_count']>=3&&!$exact['unambiguous']&&$exact['auto_selection']===null,'Exact identity returns descriptive linked representations');
$reverse=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'remote:demo_remote','filters'=>array('source'=>'wordpress_abilities_runtime')));
check($reverse['match_count']===1&&$reverse['results'][0]['target_ability_name']==='vendor/create-cruise'&&$reverse['auto_selection']===null,'Reverse lookup is exact and non-selecting');
$none=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruis'));
check($none['match_count']===0,'Partial identity must not match');
check(is_wp_error(MAD4B_SCP_Progressive_Requirements::discover(array('identity'=>'vendor/create-cruise'))),'Identity traversal requires explicit federation');
$native=array('contract'=>'mad4b.native-host-catalog-observation.v1','state'=>'OBSERVED_FIRST_PARTY_REGISTRY','observed_at'=>time(),'count'=>1,'authorizing'=>false,'execution_performed'=>false,'operations'=>array(array('operation_id'=>'fixture.native.operation','provider'=>'fixture-provider','version'=>2)));
$host=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($native);
check(count($host['rows'])===1&&$host['rows'][0]['discovery_only']&&!$host['rows'][0]['available'],'Host observation must be descriptive');
$typed=$native;
$typed['operations'][0]['manifest_metadata']=array('resource_kind'=>'database_backup','target_scope'=>'database',
 'source_family'=>'mad4b.native-database-operations.v1','plan_contract'=>'mad4b.database.transactional-backup-plan.v1',
 'command_format'=>'database.plan.ref.v1','execution_enabled'=>false,'manifest_sha256'=>str_repeat('a',64));
$host=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($typed);
check(count($host['rows'])===1&&$host['rows'][0]['manifest_metadata']['target_scope']==='database'&&
 $host['rows'][0]['manifest_metadata']['execution_enabled']===false&&!$host['rows'][0]['available']&&$host['rows'][0]['discovery_only'],'Typed host metadata remains descriptive');
$nativeSelection=MAD4B_SCP_Progressive_Operation_Discovery::select(['operations'=>$host['rows']],'',null,0,['target_scope'=>'database']);
check($nativeSelection['match_count']===1&&$nativeSelection['auto_selection']===null
 &&$nativeSelection['results'][0]['classification']['manifest_execution_state']==='declared_disabled','Native database discovery preserves disabled state without dispatch');
$nativeGroups=MAD4B_SCP_Progressive_Operation_Discovery::select(['operations'=>$host['rows']],'',null,0,[],'source_family');
check($nativeGroups['group_count']===1&&$nativeGroups['results'][0]['group']==='mad4b.native-database-operations.v1','Native family grouping derives from observed manifest');
$candidate=$typed;
$candidate['resource_candidates']=[['operation_id'=>'database.backup.capture','resource_kind'=>'database_backup',
 'target_scope'=>'database','plan_contract'=>'mad4b.database.transactional-backup-plan.v1','candidate_sha256'=>str_repeat('b',64),
 'qualification_state'=>'TYPED_DESCRIPTOR_VALID_SOURCE_AND_EXECUTOR_REVIEW_REQUIRED','registration_state'=>'DISCOVERED',
 'execution_enabled'=>false,'certified'=>false,'execution_ready'=>false,'authorizing'=>false]];
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($candidate);
check($cv['candidate_state']==='OBSERVED'&&$cv['registered_count']===1&&$cv['candidate_count']===1,'candidate and enrolled inventory kept separate');
$cq=MAD4B_SCP_Progressive_Operation_Discovery::select(['operations'=>$cv['rows']],'',null,0,['registration_state'=>'DISCOVERED','target_scope'=>'database']);
check($cq['match_count']===1&&$cq['auto_selection']===null&&!$cq['results'][0]['available'],'candidate discovered but never auto selected');
$badCandidate=$candidate;$badCandidate['resource_candidates'][0]['certified']=true;
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($badCandidate);
check($cv['candidate_state']==='INVALID_CANDIDATES'&&$cv['candidate_count']===0&&count($cv['rows'])===1,'invalid candidate cannot hide enrolled registry');
$badCandidate=$candidate;$badCandidate['resource_candidates'][0]['operation_id']=$typed['operations'][0]['operation_id'];
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($badCandidate);
check($cv['candidate_state']==='INVALID_CANDIDATES'&&count($cv['rows'])===1,'candidate cannot replace enrolled operation');
$sourceState=$candidate;$sourceState['candidate_source_state']='INVALID_OR_CHANGED';
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($sourceState);
check($cv['candidate_source_state']==='INVALID_OR_CHANGED'&&$cv['candidate_count']===0&&$cv['registered_count']===1,'invalid source cannot publish candidate rows');
unset($sourceState['resource_candidates']);$sourceState['candidate_source_state']='UNAVAILABLE';
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($sourceState);
check($cv['candidate_source_state']==='UNAVAILABLE'&&$cv['candidate_count']===0&&$cv['registered_count']===1,'unavailable source is not empty verified inventory');
$sourceState=$candidate;$sourceState['candidate_source_state']='OBSERVED';
$cv=MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($sourceState);
check($cv['candidate_source_state']==='OBSERVED'&&$cv['candidate_count']===1,'observed source state propagated');



$bad=$typed;$bad['operations'][0]['manifest_metadata']['execution_enabled']='true';
check(MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Typed metadata invalid boolean rejected');
$bad=$typed;$bad['operations'][0]['manifest_metadata']['manifest_sha256']='unknown';
check(MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Typed metadata invalid digest rejected');
$typed['operations'][0]['manifest_metadata']['execution_enabled']=null;
check(MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($typed)['rows'][0]['manifest_metadata']['execution_enabled']===null,'Unknown execution state preserved');
// The original facet engine must consume typed native metadata without
// treating a manifest declaration as admission or a selectable executor.
$disc=MAD4B_SCP_Progressive_Operation_Discovery::class;
$typed['operations'][0]['manifest_metadata']['execution_enabled']=false;
$typed['operations'][]=array('operation_id'=>'fixture.other.operation','provider'=>'fixture-provider','version'=>1);
$typed['operations'][]=array('operation_id'=>'fixture.future.operation','provider'=>'fixture-provider','version'=>3,
 'manifest_metadata'=>array_replace($typed['operations'][0]['manifest_metadata'],array('execution_enabled'=>true,'target_scope'=>'future_scope')));
$typed['count']=3;
$fixture_catalog=array('operations'=>$disc::native_host_rows($typed)['rows']);
$selected=$disc::select($fixture_catalog,'',null,0,array('target_scope'=>'database','manifest_execution_state'=>'declared_disabled'));
check($selected['match_count']===1&&$selected['auto_selection']===null&&!$selected['executor_invoked'],'Typed scope/state facet is descriptive');
$selected=$disc::select($fixture_catalog,'database.plan.ref.v1');
check($selected['match_count']===2&&$selected['auto_selection']===null,'Typed command format searchable');
$grouped=$disc::select($fixture_catalog,'',null,0,array(),'manifest_execution_state');
check($grouped['group_count']===3&&array_sum(array_column($grouped['results'],'operation_count'))===3,'Manifest state groups reconcile');
foreach($grouped['results'] as $g){
 $drill=$disc::select($fixture_catalog,'',null,0,$g['drilldown_filters'],'',array(),$g['drilldown_primary_filters']);
 check($drill['match_count']===$g['operation_count']&&$drill['auto_selection']===null,'Manifest facet exact drilldown');
}
$hier=$disc::select($fixture_catalog,'',null,0,array(),'',array('target_scope','resource_kind','manifest_execution_state'));
check($hier['group_count']===3&&array_sum(array_column($hier['results'],'operation_count'))===3,'Typed hierarchy preserves unknown and future scope');
$future=$disc::select($fixture_catalog,'',null,0,array('target_scope'=>'future_scope','manifest_execution_state'=>'declared_enabled'));
check($future['match_count']===1&&!$future['results'][0]['available']&&$future['auto_selection']===null,'New declared scope discovered without admission');
$unknown=$disc::select($fixture_catalog,'',null,0,array('manifest_execution_state'=>'unknown'));
check($unknown['match_count']===1&&$unknown['results'][0]['classification']['target_scope']==='unknown','Legacy state remains unknown');
$typed['operations'][0]['worker_index_observation']=array('contract'=>'mad4b.native-worker-index-observation.v1',
 'manifest_sha256'=>str_repeat('a',64),'indexed_command_count'=>2,'authorizing'=>false);
$typed['operations'][2]['worker_index_observation']=array_replace($typed['operations'][0]['worker_index_observation'],array('indexed_command_count'=>0));
$worker_catalog=array('operations'=>$disc::native_host_rows($typed)['rows']);
$w=$disc::select($worker_catalog,'',null,0,array('worker_index_state'=>'indexed_commands_observed'));
check($w['match_count']===1&&$w['auto_selection']===null&&!$w['results'][0]['available']&&
 $w['results'][0]['worker_index_observation']['indexed_command_count']===2,'Observed worker index never grants selection');
$w=$disc::select($worker_catalog,'',null,0,array(),'worker_index_state');
check($w['group_count']===3&&array_sum(array_column($w['results'],'operation_count'))===3,'Unknown worker coverage differs from observed zero');
$bad=$typed;$bad['operations'][0]['worker_index_observation']['manifest_sha256']=str_repeat('b',64);
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Worker index must bind manifest');
$bad=$typed;$bad['operations'][0]['worker_index_observation']['authorizing']=true;
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Worker observation cannot authorize');
$typed['operations'][0]['central305_observation']=array('contract'=>'mad4b.native-central305-observation.v1',
 'manifest_sha256'=>str_repeat('a',64),'state'=>'provider_readback_not_admitted','authorizing'=>false);
$typed['operations'][2]['central305_observation']=array_replace($typed['operations'][0]['central305_observation'],array('state'=>'provider_readback_admitted'));
$central_catalog=array('operations'=>$disc::native_host_rows($typed)['rows']);
$c=$disc::select($central_catalog,'',null,0,array('central305_state'=>'provider_readback_admitted'));
check($c['match_count']===1&&!$c['results'][0]['available']&&$c['auto_selection']===null,'Central readback cannot authorize');
$c=$disc::select($central_catalog,'',null,0,array(),'central305_state');
check($c['group_count']===3&&array_sum(array_column($c['results'],'operation_count'))===3,'Central state groups preserve unknown');
$bad=$typed;$bad['operations'][0]['central305_observation']['manifest_sha256']=str_repeat('b',64);
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Central observation bound to manifest');
$bad=$typed;$bad['operations'][0]['central305_observation']['state']='ready';
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Central observation unknown state rejected');
$typed['public_trust_pin_observation']=array('host_source_312'=>'public_pin_present','host_anchor_312'=>'public_pin_present',
 'database_312'=>'unknown','independent_313'=>'public_pin_present');
$typed['operations'][0]['wpcli313_observation']=array('contract'=>'mad4b.native-wpcli313-observation.v1',
 'manifest_sha256'=>str_repeat('a',64),'state'=>'not_observed','authorizing'=>false);
$typed['operations'][2]['manifest_metadata']['command_format']='wpcli.argv.json.v1';
$typed['operations'][2]['wpcli313_observation']=array_replace($typed['operations'][0]['wpcli313_observation'],array('state'=>'setup_ready'));
$host=$disc::native_host_rows($typed);
check($host['public_trust_pin_observation']['database_312']==='unknown','Unknown database pin preserved');
$f=$disc::select(array('operations'=>$host['rows']),'',null,0,array('wpcli313_state'=>'setup_ready'));
check($f['match_count']===1&&!$f['results'][0]['available']&&$f['auto_selection']===null,'Finalizer setup is not authorization');
$bad=$typed;$bad['operations'][0]['wpcli313_observation']['state']='setup_ready';
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','WPCLI setup cannot transfer to typed database');
$bad=$typed;$bad['public_trust_pin_observation']['database_312']='ready';
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Pin observation rejects readiness claim');
$recovery=$typed;
$recovery['operations'][0]['operation_id']='company.code.release.receipt.reconcile';
$recovery['operations'][0]['manifest_metadata']['command_format']='wpcli.argv.json.v1';
$recovery['operations'][0]['manifest_metadata']['execution_enabled']=null;
$recovery['operations'][0]['wpcli313_observation']['state']='not_enrolled_in_wpcli_finalizer';
$recovery['operations'][0]['receipt_recovery313_observation']=array(
 'contract'=>'mad4b.native-receipt-recovery313-observation.v1','manifest_sha256'=>str_repeat('a',64),
 'state'=>'status_api_unavailable','authorizing'=>false);
$host=$disc::native_host_rows($recovery);
$review=$host['rows'][0]['provider_setup_review'];
check($review['observed_lane']==='receipt_only_313'&&$review['observed_blockers']===array('status_api_unavailable'),'Receipt-only lane is independent');
$recovery['operations'][0]['receipt_recovery313_observation']['state']='setup_ready';
$host=$disc::native_host_rows($recovery);
$review=$host['rows'][0]['provider_setup_review'];
check($review['state']==='observed_setup_positive'&&!$review['complete_execution_readiness_verified']&&
 !$review['authorizing']&&$review['exact_job_authority_required'],'Positive setup does not authorize');
$bad=$recovery;$bad['operations'][0]['operation_id']='fixture.other.recovery';
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Receipt-only status cannot transfer');
$bad=$recovery;$bad['operations'][0]['receipt_recovery313_observation']['manifest_sha256']=str_repeat('b',64);
check($disc::native_host_rows($bad)['state']==='INVALID_OBSERVATION','Receipt-only observation bound to manifest');
$bad=$recovery;$bad['operations'][0]['manifest_metadata']['execution_enabled']=false;
$review=$disc::native_host_rows($bad)['rows'][0]['provider_setup_review'];
check($review['state']==='observed_setup_blocker'&&in_array('manifest_declared_disabled',$review['observed_blockers'],true),'Explicit disable survives positive setup');
$f=$disc::select(array('operations'=>$host['rows']),'',null,0,array('provider_setup_state'=>'observed_setup_positive'));
check($f['match_count']>=1&&$f['auto_selection']===null,'Setup filter cannot select executor');
$native['observed_at']=time()-1201;
check(MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($native)['state']==='STALE_OBSERVATION','Stale host snapshot must not appear fresh');
$native['observed_at']=time();$native['authorizing']=true;
check(MAD4B_SCP_Progressive_Operation_Discovery::native_host_rows($native)['state']==='INVALID_OBSERVATION','Host observation must not authorize');
$GLOBALS['fixture_rest_exposed']=true;
$restgraph=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruise','filters'=>array('source'=>'rest_routes')));
check($restgraph['match_count']===1&&$restgraph['results'][0]['identity_edges'][0]['relation']==='declared_rest_ability','Exact REST identity link missing');
check($restgraph['results'][0]['identity_edges'][0]['authorizing']===false&&!$restgraph['results'][0]['permission_evaluated'],'REST binding remains descriptive');
unset($GLOBALS['fixture_rest_exposed']);
$restgraph=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruise','filters'=>array('source'=>'rest_routes')));
check($restgraph['match_count']===0,'Hidden REST ability must not be linked');
if(true){
class MAD4B_SCP_Capability_Descriptor_Registry {
 public static function describe($name){return array('ability_name'=>$name,'authority_snapshot_is_grant'=>false,'execution_lane'=>'read','readonly'=>true,'input_schema_sha256'=>str_repeat('a',64),'classification_sha256'=>'invalid');}
}
class MAD4B_SCP_Unified_Capability_Gateway {
 public static function describe_execution($d){return array('state'=>'governed_dispatch','dispatch_tool'=>'mad4b/read-execute');}
}
class MAD4B_SCP_Capability_Transport_Routing {
 public static function current_request(){return array('http_mcp_authenticated_current_request'=>false);}
 public static function choose($effect,$state){if($effect!=='read'||$state['http_read_authenticated'])throw new RuntimeException('unexpected proof');return array('status'=>'HOLD_NO_VERIFIED_TRANSPORT','selected_transport'=>null);}
}
}
$preview=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruise','include_routing'=>true));
foreach($preview['results'] as $row){
 $r=$row['routing_preview'];
 check($r['authorizing']===false&&!$r['execution_performed']&&$r['selected_transport']===null,'Routing preview cannot authorize');
 check($r['state']===(!empty($row['discovery_only'])?'DISCOVERY_ONLY':'HOLD_NO_VERIFIED_TRANSPORT'),'Routing evidence classification');
}
check(is_wp_error(MAD4B_SCP_Progressive_Requirements::discover(array('include_routing'=>true))),'Routing preview requires exact identity');
$GLOBALS['company_fixture_admin']=true;
$scoped=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company:fixture:staging:content.read','include_routing'=>true));
check($scoped['match_count']===1,'Scoped capability identity missing');
$v=$scoped['results'][0]['routing_preview'];
check($v['state']==='COMPANY_SCOPE_REQUIRES_EXACT_OPERATION_PROOF'&&$v['candidate_reported']&&$v['selected_transport']===null,'Company candidate cannot select a transport');
check($v['scope']===array('company'=>'fixture','environment'=>'staging','capability'=>'content.read'),'Scope must remain exact');
check($v['channel_observations']['native_mcp']===array('state'=>'external_session_only','execution_proof_observed'=>false),'Only descriptive channel state may be projected');
check(!$v['channel_observations']['wpcli_ssh']['execution_proof_observed']&&!$v['authorizing'],'Registry channel flags must not grant authority');
unset($GLOBALS['company_fixture_admin']);
$denied=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company:fixture:staging:content.read','include_routing'=>true));
check($denied['match_count']===0&&$denied['source_coverage']['company_environments']['state']==='SOURCE_PERMISSION_REQUIRED','Source permission preserved');
$context=MAD4B_SCP_Progressive_Requirements::discover(array('limit'=>1));
check($context['catalog_observation']['scope']==='current_runtime_request'&&!$context['catalog_observation']['cross_context_completeness_proven'],'Request catalog must not assert cross-context completeness');
if(true){
class MAD4B_Company_Central_Preferred_Router_V1 {
 const ALLOWED_OPERATIONS=array('site.identity.read'=>'read','content.read'=>'read');
 public static function permitted(){return !empty($GLOBALS['company_fixture_admin']);}
 public static function plan_for($company,$env,$operation){
  $GLOBALS['fixture_router_calls']=($GLOBALS['fixture_router_calls']??0)+1;
  if(!empty($GLOBALS['fixture_router_error']))return new WP_Error($GLOBALS['fixture_router_error']);
  return array('contract'=>'mad4b.company-central-preferred-router.v1.plan','company_id'=>$company,'environment'=>$env,'operation'=>$operation,'operation_class'=>'read','state'=>'ROUTE_READY_REQUIRES_ORIGINAL_READ_ADMISSION','selected_transport'=>'fixture_lane','write_execution_authorized'=>false,'original_operation_executed'=>false,'original_313_receipt_issued'=>false);
 }
}
}
$GLOBALS['company_fixture_admin']=true;
$scoped=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company:fixture:staging:content.read','include_routing'=>true));
$v=$scoped['results'][0]['routing_preview'];
check($v['original_route_plan']['transport_candidate']==='fixture_lane'&&$v['selected_transport']===null,'Original planning candidate must not become an execution selection');
check($v['original_route_plan']['requires_original_admission']&&!$v['original_route_plan']['authorizing'],'Original admission must remain required');
unset($GLOBALS['company_fixture_admin']);
$snapshot=array('contract'=>'mad4b.catalog-context-observation.v1','context'=>'wp_cli','state'=>'OBSERVED','observed_at'=>time(),'authorizing'=>false,'identities'=>array('wordpress_abilities_runtime'=>array(hash('sha256','a'),hash('sha256','b')),'rest_routes'=>array()));
$cmp=MAD4B_SCP_Progressive_Requirements::compare_context_observation(array(array('id'=>'b','capability_family'=>'wordpress_abilities_runtime'),array('id'=>'c','capability_family'=>'wordpress_abilities_runtime')),$snapshot);
check($cmp['sources']['wordpress_abilities_runtime']===array('wp_cli_count'=>2,'current_count'=>2,'shared_count'=>1,'wp_cli_only_count'=>1,'current_only_count'=>1,'union_count'=>3),'Cross-context exact counts');
check(!$cmp['authorizing']&&!$cmp['cross_context_completeness_proven']&&!isset($cmp['identities']),'Comparison must not disclose isolated identities or authorize');
$snapshot['observed_at']=time()-1201;
check(MAD4B_SCP_Progressive_Requirements::compare_context_observation(array(),$snapshot)['state']==='STALE_OBSERVATION','Stale context evidence must fail closed');
$GLOBALS['company_fixture_admin']=true;
$ops=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_router_operations')));
check($ops['match_count']===2&&$ops['auto_selection']===null,'All original router declarations must be visible without auto selection');
$op=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company-operation:fixture:staging:site.identity.read','include_routing'=>true));
check($op['match_count']===1&&!$op['results'][0]['available']&&$op['results'][0]['routing_preview']['original_route_plan']['operation']==='site.identity.read','Exact scoped router operation');
check($op['results'][0]['routing_preview']['selected_transport']===null,'Planning does not select execution');
unset($GLOBALS['company_fixture_admin']);
$ops=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_router_operations')));
check($ops['match_count']===0&&$ops['source_coverage']['company_router_operations']['state']==='SOURCE_PERMISSION_REQUIRED','Router scope census permission');
$GLOBALS['company_fixture_admin']=true;
$matrix=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_router_operations'),'include_routing'=>true));
check($matrix['routing_matrix']['evaluated_count']===2&&$matrix['routing_matrix']['complete_for_query'],'All matched scoped operations planned');
check($matrix['routing_matrix']['state_counts']['ROUTE_READY_REQUIRES_ORIGINAL_READ_ADMISSION']===2,'Matrix derives original route states');
check(!$matrix['routing_matrix']['authorizing']&&!$matrix['routing_matrix']['execution_performed']&&$matrix['auto_selection']===null,'Matrix not execution admission');
$matrix=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_router_operations'),'limit'=>1,'include_routing'=>true));
check($matrix['routing_matrix']['evaluated_count']===1&&!$matrix['routing_matrix']['complete_for_query'],'Page coverage must be explicit');
unset($GLOBALS['company_fixture_admin']);
$matrix=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_router_operations'),'include_routing'=>true));
check($matrix['routing_matrix']['evaluated_count']===0&&$matrix['source_coverage']['company_router_operations']['state']==='SOURCE_PERMISSION_REQUIRED','Matrix preserves scope permission');
if(true){
class MAD4B_Company_Site_Operations_V1 {
 const OPERATIONS=array('content.read'=>'Fixture read','site.presentation.inspect'=>'Fixture presentation');
 public static function owner(){return !empty($GLOBALS['company_fixture_admin']);}
 public static function plan($c,$e,$op){$GLOBALS['fixture_site_calls']=($GLOBALS['fixture_site_calls']??0)+1;return array('contract'=>'mad4b.company.site-operations.v1.plan','company_code'=>$c,'environment'=>$e,'operation'=>$op,'operation_registered'=>true,'central_execution_authorized'=>false,'effect_executed'=>false,'credentials_returned'=>false,'state'=>'ENROLLED_TARGET_REQUIRES_INDEPENDENT_HOST_LOCAL_READBACK','requires_independent_host_local_wpcli_identity'=>true,'requires_original_site_policy'=>true,'host_local_operation_eligible_for_preflight'=>true);}
}
}
$GLOBALS['company_fixture_admin']=true;
$q=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_site_operations')));
check($q['match_count']===2&&$q['auto_selection']===null,'Independent site provider census');
$edge=$q['results'][0]['identity_edges'][0]??array();
check(($edge['relation']??'')==='declared_planning_interface'&&($edge['ability_name']??'')==='mad4b/company-site-operation-plan'&&($edge['state']??'')==='UNRESOLVED'&&$edge['authorizing']===false,'Explicit site planner reference remains unresolved when not registered');
$fixture_base=MAD4B_SCP_Progressive_Operation_Discovery::catalog();
$fixture_base['operations'][]=['id'=>'ability.mad4b.company-site-operation-plan','target_ability_name'=>'mad4b/company-site-operation-plan','capability_family'=>'wordpress_abilities_runtime','available'=>true];
$fixture_graph=MAD4B_SCP_Progressive_Operation_Discovery::federated_catalog($fixture_base);
$fixture_link=MAD4B_SCP_Progressive_Operation_Discovery::select($fixture_graph,'',null,0,['source'=>'company_site_operations'],'',[],[],'mad4b/company-site-operation-plan');
check($fixture_link['match_count']===2&&$fixture_link['auto_selection']===null,'Registered planning interface reverse links to scoped declarations');
foreach($fixture_link['results'] as $v)check($v['identity_edges'][0]['state']==='EXACT_LOCAL_REGISTRATION'&&!$v['identity_edges'][0]['authorizing']&&!$v['available'],'Planner edge does not authorize scoped operation');

$q=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company-operation:fixture:staging:content.read','include_routing'=>true));
$v=$q['results'][0]['routing_preview']['site_operation_provider_plan'];
check($v['host_local_preflight_candidate']&&!$v['authorizing']&&!$v['execution_performed'],'Alternate provider plan not authority');
$q=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'company-site-operation:fixture:staging:site.presentation.inspect','include_routing'=>true));
check($q['match_count']===1&&$q['results'][0]['routing_preview']['site_operation_provider_plan']['requires_original_site_policy'],'Additional provider-only operation discoverable');
$GLOBALS['fixture_router_calls']=0;$GLOBALS['fixture_site_calls']=0;
$exact_scope=['federated'=>true,'identity'=>'fixture:staging:content.read','include_routing'=>true];
$q=MAD4B_SCP_Progressive_Requirements::discover($exact_scope);
check($q['match_count']===3&&$q['auto_selection']===null,'Three original scope representations preserved');
check($GLOBALS['fixture_router_calls']===1&&$GLOBALS['fixture_site_calls']===1,'Each original planner invoked once per exact scope per request');
check($q['scope_preflight_observation']['representation_count']===3&&$q['scope_preflight_observation']['unique_scope_operation_count']===1&&$q['scope_preflight_observation']['reused_preview_count']===2&&!$q['scope_preflight_observation']['authorizing'],'Scope preview reuse explicitly measured');
$previews=array_column($q['results'],'routing_preview');
check($previews[0]['original_route_plan']===$previews[1]['original_route_plan']&&$previews[1]['original_route_plan']===$previews[2]['original_route_plan'],'Shared original plan identical across representations');
check(count(array_filter(array_column($previews,'candidate_reported')))===1,'Individual registry candidate evidence preserved');
foreach($previews as $v)check($v['selected_transport']===null&&!$v['authorizing']&&!$v['execution_performed'],'No execution selected by shared preview');
$q=MAD4B_SCP_Progressive_Requirements::discover($exact_scope);
check($GLOBALS['fixture_router_calls']===2&&$GLOBALS['fixture_site_calls']===2,'New request rechecks both original planners');
$q=MAD4B_SCP_Progressive_Requirements::discover($exact_scope+['limit'=>1]);
check($q['match_count']===3&&$q['scope_preflight_observation']['representation_count']===1&&$q['scope_preflight_observation']['reused_preview_count']===0,'Page only evaluation remains explicit');

unset($GLOBALS['company_fixture_admin']);
$q=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'filters'=>array('source'=>'company_site_operations')));
check($q['match_count']===0&&$q['source_coverage']['company_site_operations']['state']==='SOURCE_PERMISSION_REQUIRED','Provider permission preserved');
$history=array('contract'=>'mad4b.site-operation-receipt-observation.v1','state'=>'OBSERVED_HISTORICAL_RECEIPTS','observed_at'=>time(),'authorizing'=>false,'current_execution_proven'=>false,'scopes'=>array('fixture:staging:content.read:11111111-2222-4333-8444-555555555555'=>array('counts'=>array('MATCHED_HISTORICAL_RECEIPT'=>1,'CENTRAL_HOST_RECEIPT_MISMATCH'=>1),'matched_states'=>array('COMPLETED'=>1))));
$h=MAD4B_SCP_Progressive_Requirements::site_receipt_summary(array('company'=>'fixture','environment'=>'staging','capability'=>'content.read','site_uuid'=>'11111111-2222-4333-8444-555555555555'),$history);
check($h['matched_states']['COMPLETED']===1&&!$h['current_execution_proven']&&!$h['authorizing'],'Historical receipt not current admission');
$history['observed_at']=time()-1201;
check(MAD4B_SCP_Progressive_Requirements::site_receipt_summary(array('company'=>'fixture','environment'=>'staging','capability'=>'content.read','site_uuid'=>'11111111-2222-4333-8444-555555555555'),$history)===null,'Stale receipt observation rejected');
$alternate=array('provider'=>'company_site_operations','state'=>'ENROLLED_TARGET_REQUIRES_INDEPENDENT_HOST_LOCAL_READBACK','authorizing'=>false,'execution_performed'=>false,'host_local_preflight_candidate'=>true,'requires_independent_host_local_wpcli_identity'=>true,'requires_original_site_policy'=>true,'historical_receipts'=>array('state'=>'HISTORICAL_RECEIPT_OBSERVATION','authorizing'=>false,'current_execution_proven'=>false,'observed_at'=>time(),'matched_states'=>array('COMPLETED'=>1)));
$blocked=array('state'=>'WAITING_ORIGINAL_HOST_TARGET','authorizing'=>false,'execution_performed'=>false,'transport_candidate'=>null);
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($blocked,$alternate);
check($q['state']==='SITE_PROVIDER_WITH_MATCHED_HISTORY'&&$q['preferred_preflight_provider']==='company_site_operations'&&!$q['authorizing']&&$q['fresh_operation_admission_required'],'Exact alternate evidence ranks preflight only');
$ready=array('state'=>'ROUTE_READY_REQUIRES_ORIGINAL_READ_ADMISSION','authorizing'=>false,'execution_performed'=>false,'transport_candidate'=>'fixture_lane');
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($ready,$alternate);
check($q['state']==='ORIGINAL_ROUTE_PREFLIGHT_CANDIDATE'&&count($q['candidates'])===2,'Existing original route priority preserved');
check($q['provider_observations']['original_company_router']['qualification_state']==='PREFLIGHT_CANDIDATE'&&$q['provider_observations']['company_site_operations']['qualification_state']==='PREFLIGHT_CANDIDATE','Both provider observations visible');
$expired=$ready+['projection_expires_epoch'=>time()-1];
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($expired,null);
check($q['state']==='NO_PROVIDER_CANDIDATE'&&$q['provider_observations']['original_company_router']['qualification_state']==='EXPIRED_OR_INVALID_ROUTE_PROJECTION','Expired route cannot be preferred');
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($ready+['projection_expires_epoch'=>'invalid'],null);
check($q['preferred_preflight_provider']===null,'Malformed expiration cannot qualify');
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($ready+['projection_expires_epoch'=>time()+300],null);
check($q['preferred_preflight_provider']==='original_company_router'&&$q['provider_observations']['company_site_operations']['qualification_state']==='PROVIDER_PLAN_NOT_OBSERVED','Fresh route retained and missing alternate explained');
$incomplete=$alternate;$incomplete['requires_original_site_policy']=false;
$q=MAD4B_SCP_Progressive_Requirements::company_qualification_order($blocked,$incomplete);
check(!$q['candidates']&&$q['provider_observations']['company_site_operations']['qualification_state']==='SITE_PREFLIGHT_REQUIREMENTS_INCOMPLETE','Missing independent site policy diagnosed');
$GLOBALS['company_fixture_admin']=true;$GLOBALS['fixture_router_error']='mad4b_company_preferred_router_expired_or_invalid_host_projection';
$q=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'identity'=>'company-operation:fixture:staging:content.read','include_routing'=>true]);
$v=$q['results'][0]['routing_preview'];
check($v['original_route_plan']['original_error_code']===$GLOBALS['fixture_router_error']&&$v['qualification_order']['provider_observations']['original_company_router']['original_error_code']===$GLOBALS['fixture_router_error']&&!$v['authorizing']&&$v['selected_transport']===null,'Original structured error retained without execution');
unset($GLOBALS['company_fixture_admin'],$GLOBALS['fixture_router_error']);

$alternate['historical_receipts']['observed_at']=time()-1201;
check(MAD4B_SCP_Progressive_Requirements::company_qualification_order($blocked,$alternate)['state']==='SITE_PROVIDER_PREFLIGHT_REQUIRED','Stale history not preferred evidence');
$alternate['authorizing']=true;
check(MAD4B_SCP_Progressive_Requirements::company_qualification_order($blocked,$alternate)['state']==='NO_PROVIDER_CANDIDATE','Authorizing projection rejected');
// Current registration evidence is attached only to explicit federated descriptor requests.
require_once dirname(__DIR__).'/includes/class-mad4b-scp-server-registration-evidence.php';
if(true){class MAD4B_SCP_Servers {public static function registration_status(){return array('mad4b-read'=>array('registered'=>false,'capability_descriptor_evidence'=>array('blockers'=>array('vendor/create-cruise:descriptor_binding_unverified'))));}}}
$ad=MAD4B_SCP_Progressive_Requirements::discover(array('federated'=>true,'identity'=>'vendor/create-cruise','include_descriptor'=>true,'filters'=>array('source'=>'wordpress_abilities_runtime')));
check($ad['results'][0]['catalog_admission_evidence']['servers']['mad4b-read']['state']==='DESCRIPTOR_QUARANTINED','Discovery exposes exact original catalog admission blocker');
$v=$ad['results'][0];
check($v['catalog_admission_reference']===['ability_name'=>'vendor/create-cruise','relation'=>'target_ability','operation_admission_proven'=>false,'authorizing'=>false],'Admission evidence tied to exact target reference');
check($v['descriptor_evidence']['input_schema_sha256']===str_repeat('a',64)&&$v['descriptor_evidence']['classification_sha256']===null,'Only valid original schema/classification digests projected');
check(!$v['descriptor_evidence']['functional_equivalence_proven']&&!$v['descriptor_evidence']['operation_admission_proven'],'Structural evidence never certifies equivalence or execution');
$ad=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'identity'=>'remote:demo_remote','include_descriptor'=>true,'filters'=>['source'=>'remote_operation_parity']]);
check($ad['results'][0]['catalog_admission_reference']['relation']==='related_ability'&&!$ad['results'][0]['catalog_admission_reference']['operation_admission_proven'],'Remote relation is not operation admission');
$GLOBALS['company_fixture_admin']=true;
$ad=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'identity'=>'company-site-operation:fixture:staging:content.read','include_descriptor'=>true]);
$v=$ad['results'][0];
check($v['catalog_admission_reference']['relation']==='planning_interface'&&$v['catalog_admission_reference']['ability_name']==='mad4b/company-site-operation-plan'&&!$v['catalog_admission_reference']['operation_admission_proven']&&!$v['available'],'Planner evidence cannot certify scoped execution');
unset($GLOBALS['company_fixture_admin']);

$ad=MAD4B_SCP_Progressive_Requirements::discover(array('intent'=>'vendor.create-cruise'));
check(!isset($ad['results'][0]['catalog_admission_evidence']),'Ordinary discovery remains unchanged');
check(!isset($ad['provider_qualification_matrix']),'Ordinary discovery has no extra qualification matrix');
$matrix_query=['federated'=>true,'identity'=>'vendor/create-cruise','include_descriptor'=>true,'include_routing'=>true];
$q=MAD4B_SCP_Progressive_Requirements::discover($matrix_query);
$m=$q['provider_qualification_matrix'];
check($m['evaluated_count']===$q['count']&&$m['complete_for_query'],'Qualification matrix reconciles to returned rows');
foreach(['source_counts','descriptor_state_counts','routing_state_counts','admission_reference_counts'] as $field)
 check(array_sum($m[$field])===$m['evaluated_count'],'Qualification axis counts reconcile '.$field);
check($m['admission_server_state_counts_by_reference']['target_ability']['mad4b-read']['DESCRIPTOR_QUARANTINED']===1,'Target quarantine visible');
check($m['admission_server_state_counts_by_reference']['related_ability']['mad4b-read']['DESCRIPTOR_QUARANTINED']>=1,'Related reference separately counted');
check($m['routing_state_counts']['HOLD_NO_VERIFIED_TRANSPORT']===1&&$m['descriptor_state_counts']['STRUCTURAL_DESCRIPTOR_OBSERVED']===1,'Structural evidence and transport hold are independent');
check(!$m['authorizing']&&!$m['operation_admission_proven']&&!$m['functional_equivalence_proven']&&!$m['execution_performed']&&$q['auto_selection']===null,'No selection or execution proof from matrix');
$q=MAD4B_SCP_Progressive_Requirements::discover($matrix_query+['limit'=>1]);
check($q['provider_qualification_matrix']['evaluated_count']===1&&!$q['provider_qualification_matrix']['complete_for_query'],'Partial matrix does not claim query completeness');
$q=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'identity'=>'fixture/nonexistent','include_descriptor'=>true]);
check($q['provider_qualification_matrix']['evaluated_count']===0&&$q['provider_qualification_matrix']['complete_for_query'],'Empty page explicitly represented');
$GLOBALS['company_fixture_admin']=true;
$q=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'identity'=>'fixture:staging:content.read','include_routing'=>true]);
$m=$q['provider_qualification_matrix'];
check($m['company_preflight_state_counts']['ORIGINAL_ROUTE_PREFLIGHT_CANDIDATE']===3&&$q['scope_preflight_observation']['unique_scope_operation_count']===1,'Representation counts are distinct from unique scope count');
check($m['admission_reference_counts']['planning_interface']===1&&!$m['operation_admission_proven'],'Planner observation distinct from operation proof');
unset($GLOBALS['company_fixture_admin']);
$q=MAD4B_SCP_Progressive_Requirements::discover(['federated'=>true,'include_descriptor'=>true,'group_by'=>'source']);
check(!isset($q['provider_qualification_matrix']),'Grouping does not pretend to inspect operation rows');

$query=['federated'=>true,'identity'=>'vendor/create-cruise','filters'=>['source'=>'runtime_adapter_declarations'],'include_descriptor'=>true];
$GLOBALS['fixture_cert_calls']=0;
$q=MAD4B_SCP_Progressive_Requirements::discover($query);$v=$q['results'][0];$e=$v['provider_certification_evidence'];$c=$e['capabilities'][0];
check($GLOBALS['fixture_cert_calls']===1&&$c['provider_id']==='actual_vendor'&&$c['capability_id']==='travel.create'&&$c['ability']==='vendor/create-cruise','Exact provider capability ability selector');
check($c['state']==='ORIGINAL_CERTIFICATION_OBSERVED'&&$c['certification_level']==='READ_COMPATIBLE'&&$c['behavioral_verified']===false&&$c['runtime_artifact_fingerprint']===str_repeat('a',64),'Original certification evidence projected');
check(!$e['authorizing']&&!$e['functional_equivalence_proven']&&!$e['operation_admission_proven']&&!$v['available']&&!isset($c['private_fixture']),'No authority or arbitrary artifact data projected');
$GLOBALS['fixture_cert_authorizing']=true;$q=MAD4B_SCP_Progressive_Requirements::discover($query);
check($q['results'][0]['provider_certification_evidence']['capabilities'][0]['state']==='ORIGINAL_CERTIFICATION_UNAVAILABLE','Authorizing response rejected');unset($GLOBALS['fixture_cert_authorizing']);
$GLOBALS['fixture_cert_mismatch']=true;$q=MAD4B_SCP_Progressive_Requirements::discover($query);
check($q['results'][0]['provider_certification_evidence']['capabilities'][0]['state']==='ORIGINAL_CERTIFICATION_UNAVAILABLE','Wrong ability not accepted');unset($GLOBALS['fixture_cert_mismatch']);
$q=MAD4B_SCP_Progressive_Requirements::discover(array_diff_key($query,['include_descriptor'=>true]));
check(!isset($q['results'][0]['provider_certification_evidence'])&&$GLOBALS['fixture_cert_calls']===3,'Ordinary discovery does not assess providers');
$q=MAD4B_SCP_Progressive_Requirements::discover($query);
$m=$q['provider_qualification_matrix']['provider_certification_summary'];
check($m['reviewed_row_count']===1&&$m['reference_count']===1&&$m['unique_reference_count']===1,'Exact reference matrix coverage');
check($m['certification_level_counts']===['READ_COMPATIBLE'=>1]&&$m['activation_stage_counts']===['shadow'=>1],'Original level and stage independently counted');
check($m['capability_label_groups'][0]['provider_ids']===['actual_vendor']&&!$m['functional_equivalence_proven']&&!$m['authorizing'],'Capability label is not equivalence');
$GLOBALS['fixture_cert_mismatch']=true;$q=MAD4B_SCP_Progressive_Requirements::discover($query);
$m=$q['provider_qualification_matrix']['provider_certification_summary'];
check($m['state_counts']===['ORIGINAL_CERTIFICATION_UNAVAILABLE'=>1]&&$m['certification_level_counts']===['UNOBSERVED'=>1]&&$m['capability_label_groups'][0]['observed_count']===0,'Missing evidence remains unknown');unset($GLOBALS['fixture_cert_mismatch']);
// Exercise aggregation alone using the same evidence projection contract, no provider calls.
$fn=new ReflectionMethod(MAD4B_SCP_Progressive_Requirements::class,'provider_qualification_matrix');
if(PHP_VERSION_ID<80100)$fn->setAccessible(true);
$other=$c;$other['provider_id']='another_vendor';$other['capability_contract_digest']=str_repeat('c',64);
$rows=[$v,$v,['provider_certification_evidence'=>['capabilities'=>[$other]]]];
$m=$fn->invoke(null,$rows,4)['provider_certification_summary'];
check($m['reference_count']===3&&$m['unique_reference_count']===2&&$m['certification_level_counts']===['READ_COMPATIBLE'=>2],'Duplicate references counted once');
$group=$m['capability_label_groups'][0];
check($group['provider_ids']===['actual_vendor','another_vendor']&&$group['distinct_observed_contract_digest_count']===2&&!$group['functional_equivalence_proven'],'Different contracts visible under same capability label');

// Original public receipt semantics: verified for a capability, not a specific effect or cross-provider parity.
$receipt_fn=new ReflectionMethod(MAD4B_SCP_Progressive_Requirements::class,'behavioral_receipt_observation');
if(PHP_VERSION_ID<80100)$receipt_fn->setAccessible(true);
$receipt=['contract'=>'mad4b.provider-behavioral-evidence.v1','provider_id'=>'actual_vendor','capability_id'=>'travel.create',
 'artifact_fingerprint'=>str_repeat('a',64),'capability_contract_digest'=>str_repeat('b',64),
 'state'=>'verified','behavioral_verified'=>true,'rollback_verified'=>true,'authorizing'=>false,'activation_granted'=>false,'mutation_granted'=>false,
 'accepted_receipt'=>['behavioral_verified'=>true,'rollback_verified'=>true,'evidence_digest'=>str_repeat('d',64),'issued_at'=>time()-100,'expires_at'=>time()+100,'signature'=>'not projected']];
$o=$receipt_fn->invoke(null,$c,$receipt);
check($o['state']==='ORIGINAL_CAPABILITY_RECEIPT_OBSERVED'&&$o['scope']==='provider_capability_artifact_contract'&&$o['rollback_verified']===true&&!isset($o['signature']),'Exact original receipt projection');
check(!$o['exact_ability_effect_proven']&&!$o['cross_provider_parity_proven']&&!$o['authorizing'],'Capability receipt not parity');
foreach(['provider_id','capability_id','artifact_fingerprint','capability_contract_digest'] as $field){
 $wrong=$receipt;$wrong[$field]='wrong';check($receipt_fn->invoke(null,$c,$wrong)['state']==='EVIDENCE_SCOPE_MISMATCH','Reject wrong receipt '.$field);
}
$wrong=$receipt;$wrong['accepted_receipt']['expires_at']=time()-1;
check($receipt_fn->invoke(null,$c,$wrong)['state']==='EXPIRED','Expired receipt not observed as current');
$wrong=$receipt;$wrong['mutation_granted']=true;
check($receipt_fn->invoke(null,$c,$wrong)['state']==='EVIDENCE_SCOPE_MISMATCH','Authorizing receipt rejected');
$wrong=$receipt;$wrong['accepted_receipt']['rollback_verified']=false;
check($receipt_fn->invoke(null,$c,$wrong)['state']==='EVIDENCE_SCOPE_MISMATCH','Rollback contradiction rejected');
$wrong=$receipt;$wrong['state']='not_applicable';unset($wrong['accepted_receipt']);
check($receipt_fn->invoke(null,$c,$wrong)['state']==='NOT_APPLICABLE','Not applicable distinct from missing');
$c['behavioral_receipt_observation']=$o;
$m=$fn->invoke(null,[['provider_certification_evidence'=>['capabilities'=>[$c,$c]]]],1)['provider_certification_summary'];
check($m['behavioral_receipt_state_counts']===['ORIGINAL_CAPABILITY_RECEIPT_OBSERVED'=>1],'Receipt state counted per unique reference');
echo "PASS progressive requirements, no repeated install, detached/linked, stale identity and quarantined Brand\n";
