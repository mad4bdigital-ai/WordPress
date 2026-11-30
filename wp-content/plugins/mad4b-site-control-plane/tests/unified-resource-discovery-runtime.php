<?php
/** Isolated source declaration discovery; no callbacks executed or WP state changed. */
define('ABSPATH',__DIR__.'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
class MAD4B_SCP_Policy {
    public static bool $allowed=false;
    public static function can_admin(){return self::$allowed;}
    public static function can_read(){return self::$allowed;}
}
function current_user_can($cap){return $cap==='manage_options'&&MAD4B_SCP_Policy::$allowed;}
$GLOBALS['families']=[];
function apply_filters($name,$value){if($name==='mad4b_scp_resource_evidence_observations')return $GLOBALS['evidence_providers']??$value;return $name==='mad4b_scp_resource_family_declarations'?$GLOBALS['families']:$value;}
require dirname(__DIR__).'/includes/class-mad4b-scp-progressive-operation-discovery.php';
$c=MAD4B_SCP_Progressive_Operation_Discovery::class;
ck($c::resource_operation_catalog()['state']==='SOURCE_PERMISSION_REQUIRED','original admin and read required');
MAD4B_SCP_Policy::$allowed=true;
ck($c::resource_operation_catalog()['state']==='RESOURCE_REGISTRY_UNAVAILABLE','missing original provider stays unavailable');
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-registry.php';
$one=['family'=>'fixture_query','provider'=>'fixture','storage'=>'native_definition_table','reader'=>static function(){throw new RuntimeException('reader must not run');},'coverage'=>'definition_digest'];
$GLOBALS['families']=[$one];
$r=$c::resource_operation_catalog();
ck($r['state']==='RESOURCE_FAMILIES_OBSERVED'&&count($r['operations'])===1,'actual registry declaration discovered');
ck($r['unified_host_review_observed']===false&&!$r['resource_discovery_complete'],'host review not inferred');
$selected=$c::select($r,'',null,0,['resource_kind'=>'fixture_query']);
ck($selected['match_count']===1&&$selected['auto_selection']===null,'original filtering without dispatch');
ck(!$selected['results'][0]['available']&&!$selected['results'][0]['authorizing'],'no execution claim');
$GLOBALS['families'][]=array_replace($one,['family'=>'future_family','storage'=>'shared_option']);
$r=$c::resource_operation_catalog();
ck(count($r['operations'])===2,'future provider family dynamically discovered');
ck($c::select($r,'',null,0,[],'source_family')['group_count']===2,'storage grouping uses existing facets');
$GLOBALS['families'][]=$one;
$r=$c::resource_operation_catalog();
ck(count($r['operations'])===1&&$r['resource_source_coverage']['conflict_count']===1,'original registry conflict preserved');

// Only real registered descriptors with explicit scope metadata are linked.
class ResourceBindingFixture {
    private string $name; private array $meta; private array $schema; function __construct(string $name,array $meta,array $schema){$this->name=$name;$this->meta=$meta;$this->schema=$schema;}
    function get_name(){return $this->name;}
    function get_meta(){return $this->meta;}
    function get_input_schema(){return $this->schema;}
}
$GLOBALS['resource_abilities']=[];
function wp_get_abilities(){return $GLOBALS["resource_abilities"]??[];}
function fixture_binding($name,$scope,$schema,$readonly=true,$surface='read'){
    return new ResourceBindingFixture($name,['annotations'=>['readonly'=>$readonly],
        'mcp'=>['surface'=>$surface],'resource_catalog_binding'=>['contract'=>'mad4b.resource-ability-binding.v1',
        'role'=>'fixture_read','family_scope'=>$scope,'family_parameter'=>'family']],$schema);
}
$any=['type'=>'object','properties'=>['family'=>['type'=>'string']],'required'=>['family']];
$enum=$any;$enum['properties']['family']['enum']=['fixture_query'];
$GLOBALS['families']=[$one,array_replace($one,['family'=>'future_family'])];
$GLOBALS['resource_abilities']=[
    fixture_binding('fixture/inventory','registry',$any),
    fixture_binding('fixture/semantic','schema_enum',$enum),
    fixture_binding('fixture/mutate','registry',$any,false),
    fixture_binding('fixture/admin','registry',$any,true,'admin'),
    fixture_binding('fixture/unbounded-enum','schema_enum',$any),
    fixture_binding('fixture/contradiction','registry',$enum),
    fixture_binding('fixture/duplicate','registry',$any),
    fixture_binding('fixture/duplicate','registry',$any),
];
$r=$c::resource_operation_catalog();$rows=array_column($r['operations'],null,'source_identity');
ck($rows['fixture_query']['supports']===['fixture/inventory','fixture/semantic'],'registry and exact enum linked, unsafe or ambiguous descriptors excluded');
ck($rows['future_family']['supports']===['fixture/inventory'],'new family discovered without enum expansion');
ck($r['resource_source_coverage']['families_with_registered_bindings']===2,'linked family count');
ck($c::select($r,'fixture.semantic')['match_count']===1,'registered references are searchable');
ck($c::select($r,'fixture.semantic')['auto_selection']===null,'linked read metadata cannot dispatch');
$fed=$c::federated_catalog(['operations'=>[]]);
$familyRows=array_values(array_filter($fed['operations'],static fn($row)=>($row['capability_family']??null)==='native_resource_registry'));
ck(count($familyRows)===2&&$fed['source_coverage']['native_resource_registry']['families_with_registered_bindings']===2,'existing federated catalog admits discovered resource families and references');
$page=$c::select($fed,'',null,0,['source'=>'native_resource_registry','resource_kind'=>'fixture_query']);
ck($page['match_count']===1&&$page['auto_selection']===null&&!$page['results'][0]['available']&&!$page['results'][0]['authorizing'],'federated native resource lookup stays discovery-only');
MAD4B_SCP_Policy::$allowed=false;
$denied=$c::federated_catalog(['operations'=>[]]);
ck($denied['source_coverage']['native_resource_registry']['state']==='SOURCE_PERMISSION_REQUIRED'&&$denied['source_coverage']['native_resource_registry']['count']===0,'federated resource admission preserves source permission');
MAD4B_SCP_Policy::$allowed=true;

$GLOBALS['resource_abilities']=[];
$r=$c::resource_operation_catalog();
ck($r['resource_source_coverage']['families_with_registered_bindings']===0,'removed registration no longer linked');

// Exercise actual JetEngine source registration against the isolated registry.
// No registered handler or permission callback is executed by this fixture.
class MAD4B_SCP_Provider_Compatibility_Certification {}
function add_action($hook,$callback=null,$priority=10,$args=1){return true;}
function add_filter($hook,$callback=null,$priority=10,$args=1){return true;}
function do_action($hook,$value=null){}
function wp_register_ability($name,$definition){
    $GLOBALS['resource_abilities'][$name]=new ResourceBindingFixture($name,$definition['meta'],$definition['input_schema']??[]);
    $GLOBALS['source_definitions'][$name]=$definition;
}
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-adapter-base.php';
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
$adapter=new MAD4B_SCP_JetEngine_Adapter();
$adapter->register_abilities();
$registered=$GLOBALS['source_definitions'];
$bound=array_filter($registered,static fn($d)=>isset($d['meta']['resource_catalog_binding']));
ck(count($bound)===6,'six bindings emitted by actual adapter registration');
ck(!isset($registered['jetengine/update-post-meta']['meta']['resource_catalog_binding']),'write ability not linked');
ck($registered['jetengine/resource-inventory']['execute_callback']===[$adapter,'resource_inventory']
    &&$registered['jetengine/resource-inventory']['permission_callback']===[$adapter,'can_read_taxonomy_definition'],'original handler and permission unchanged');
$GLOBALS['families']=[];
foreach(['query','relation','glossary','meta_box','data_store','content_type','fixture_extension'] as $id)
    $GLOBALS['families'][]=array_replace($one,['family'=>$id,'provider'=>'jetengine']);
$r=$c::resource_operation_catalog();$rows=array_column($r['operations'],null,'source_identity');
ck(count($rows['query']['supports'])===4&&count($rows['relation']['supports'])===4&&count($rows['meta_box']['supports'])===4,'native semantic and dependency enum coverage');
ck(count($rows['glossary']['supports'])===6&&count($rows['data_store']['supports'])===4,'glossary and store source definitions linked');
ck(count($rows['content_type']['supports'])===2&&count($rows['fixture_extension']['supports'])===2,'registry scope follows discovered families, semantic enum unchanged');
ck($r['resource_source_coverage']['families_with_registered_bindings']===7,'all fixture registry families linked');

// Future provider owner is observed from actual loaded symbols, never invoked.
class FixtureMutationOwner {
 public function update_row($id,$value){throw new RuntimeException('must not invoke writer');}
 public function delete_row($id){throw new RuntimeException('must not invoke writer');}
 public function get_raw(){throw new RuntimeException('must not invoke reader');}
 private function save_secret(){throw new RuntimeException('must not expose private method');}
}
$GLOBALS['families']=[array_replace($one,['family'=>'future_writer','native_mutation_owner'=>new FixtureMutationOwner()])];
$r=$c::resource_operation_catalog();
$m=$r['operations'][0]['mutation_discovery'];
ck($m['state']==='LOADED_CANDIDATE_SYMBOLS_OBSERVED'&&$m['symbol_count']===2,'loaded future provider mutation candidates observed without invocation');
ck(array_column($m['symbols'],'symbol')===['FixtureMutationOwner::delete_row','FixtureMutationOwner::update_row'],'only public candidate symbols projected');
ck(strlen($m['symbols'][0]['source_sha256'])===64&&!isset($m['symbols'][0]['file']),'source fingerprint without path');
ck(!$m['transactional_writer_qualified']&&!$m['generation_binding_qualified']&&!$m['physical_storage_verified']&&!$m['authorizing'],'candidate observation cannot qualify writer');
ck($r['resource_source_coverage']['families_with_mutation_symbols']===1&&!$r['resource_source_coverage']['mutation_qualification_complete'],'catalog aggregates candidate coverage separately');
ck(MAD4B_SCP_Resource_Registry::discover()['families'][0]['mutation_discovery']['observation_sha256']===$m['observation_sha256'],'repeat observation stable');
$GLOBALS['families']=[array_replace($one,['family'=>'future_writer'])];
$r=$c::resource_operation_catalog();
ck($r['operations'][0]['mutation_discovery']['state']==='NO_MUTATION_SYMBOL_OBSERVED','removed owner never inferred');

ck($r['operations'][0]['physical_storage_observation']['state']==='NO_STORAGE_TARGET_OBSERVED','unknown owner does not invent physical table');
ck($r['resource_source_coverage']['families_with_physical_targets']===0,'no inferred physical target count');

class FixtureActionStore {
 public function do_action(){throw new RuntimeException('must not run action');}
 public function create(){throw new RuntimeException('must not create');}
 public function update(){throw new RuntimeException('must not update');}
}
$GLOBALS['families']=[array_replace($one,['family'=>'form_action','native_action_store_entries'=>['send_email'=>new FixtureActionStore(),'insert_post'=>new FixtureActionStore()],'native_action_store_basis'=>'fixture_registered'])];
$r=$c::resource_operation_catalog();$m=$r['operations'][0]['action_store_observation'];
ck($m['count']===2&&$m['entries'][0]['entrypoints']===['FixtureActionStore::do_action'],'registered action handler signatures observed without invocation');
ck(in_array('possible_resource_mutation',$m['entries'][0]['effect_hints'])&&in_array('possible_external_delivery',$m['entries'][1]['effect_hints']),'external delivery and mutation hints separated');
ck(!$m['mutation_effects_verified']&&!$m['authorizing']&&!$r['operations'][0]['available'],'effect hints never qualify execution');
$GLOBALS['families']=[array_replace($one,['family'=>'commerce_data_store','native_action_store_entries'=>['order'=>FixtureActionStore::class,'future-store'=>'Unloaded_Fixture_Store'],'native_action_store_basis'=>'fixture_declarations'])];
$r=$c::resource_operation_catalog();$m=$r['operations'][0]['action_store_observation'];
ck($m['count']===2&&!$m['entries'][0]['loaded']&&$m['entries'][0]['source_sha256']===null,'unloaded future store not autoloaded');
ck(in_array('possible_commercial_effect',$m['entries'][1]['effect_hints'])&&!$m['selected_runtime_store_verified'],'commerce declaration is not resolved store proof');

$e=MAD4B_SCP_Resource_Registry::summarize_effect_observation([
 ['kind'=>'table','name'=>'postmeta'],['kind'=>'table','name'=>'postmeta'],
 ['kind'=>'hook','name'=>'woocommerce_after_order_object_save'],['kind'=>'external','name'=>'mail_attempt'],
 ['kind'=>'table','name'=>'bad sql value'],['kind'=>'external','name'=>'https://fixture.invalid/private']]);
ck($e['tables']===['postmeta'=>2]&&$e['external_attempts']===['mail_attempt'=>1]&&$e['invalid_events']===2,'bounded effect observation aggregates identifiers only');
ck(!$e['authorizing']&&!$e['committed_effects_verified']&&!$e['effect_closure_verified'],'attempts never certify effect closure');
ck(MAD4B_SCP_Resource_Registry::summarize_effect_observation(array_fill(0,4097,['kind'=>'table','name'=>'posts']))['truncated'],'effect observation truncation explicit');

$e=MAD4B_SCP_Resource_Registry::summarize_effect_observation([
 ['kind'=>'deferred','name'=>'as_stored'],['kind'=>'deferred','name'=>'as_failed_execution'],
 ['kind'=>'deferred','name'=>'cron_schedule_filter'],['kind'=>'deferred','name'=>'unknown_payload']]);
ck($e['deferred_signals']===['as_failed_execution'=>1,'as_stored'=>1,'cron_schedule_filter'=>1]&&$e['invalid_events']===1,'deferred lifecycle signals normalized without payloads');
ck(!$e['deferred_completion_verified']&&!$e['committed_effects_verified']&&!$e['authorizing'],'scheduler signal does not certify completion');

// Exact storage declarations originate in the real adapter registrations, not names or table hints.
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-seo-adapter.php';
require_once dirname(__DIR__).'/includes/adapters/class-mad4b-scp-jetsmartfilters-adapter.php';
define('RANK_MATH_VERSION','fixture');
(new MAD4B_SCP_SEO_Adapter())->register_abilities();
(new MAD4B_SCP_JetSmartFilters_Adapter())->register_abilities();
(new MAD4B_SCP_Full_Content_Operations_Adapter())->register_abilities();
class MAD4B_SCP_Operation_Registry {public static function status(){return ['operations'=>[]];}}
$catalog=$c::catalog();$items=array_column($catalog['operations'],null,'target_ability_name');
foreach(['jetengine/update-post-meta'=>'single_key','seo/update-meta'=>'fixed_key_group','jetsmartfilters/update-filter-meta'=>'single_key','mad4b/content-set-meta'=>'single_key','mad4b/content-delete-meta'=>'single_key'] as $name=>$scope){
 $d=$GLOBALS['source_definitions'][$name]['meta'];$v=$items[$name]['metadata_storage_observation'];
 ck($v['scope']===$scope&&$v['rollback_contract']===$d['mcp']['mad4b_reversible_contract']&&$v['cardinality_requirement']==='zero_or_one_row_per_key','Exact registered storage declaration '.$name);
 ck(!$v['authorizing']&&!$v['physical_storage_verified']&&!$v['target_cardinality_verified']&&!$v['mutation_qualified']&&!$items[$name]['capability_verified'],'No target qualification from declaration '.$name);
}
ck($items['seo/get-meta']['metadata_storage_observation']===null&&$items['mad4b/content-trash-post']['metadata_storage_observation']===null,'No declaration inferred from read or unrelated rollback');
$meta=$GLOBALS['source_definitions']['jetengine/update-post-meta']['meta'];$schema=$GLOBALS['source_definitions']['jetengine/update-post-meta']['input_schema'];
$GLOBALS['resource_abilities']['fixture/future-storage']=new ResourceBindingFixture('fixture/future-storage',$meta,$schema);
$bad=$meta;$bad['metadata_storage_contract']['rollback_contract']='mad4b.rollback.other.v1';
$GLOBALS['resource_abilities']['fixture/mismatch-storage']=new ResourceBindingFixture('fixture/mismatch-storage',$bad,$schema);
$bad=$meta;$bad['annotations']['readonly']=true;
$GLOBALS['resource_abilities']['fixture/read-storage']=new ResourceBindingFixture('fixture/read-storage',$bad,$schema);
$bad=$meta;$bad['metadata_storage_contract']['cardinality']='unbounded';
$GLOBALS['resource_abilities']['fixture/unknown-storage']=new ResourceBindingFixture('fixture/unknown-storage',$bad,$schema);
$items=array_column($c::catalog()['operations'],null,'target_ability_name');
ck($items['fixture/future-storage']['metadata_storage_observation']['scope']==='single_key','Future exact declaration discovered without provider-name mapping');
foreach(['fixture/mismatch-storage','fixture/read-storage','fixture/unknown-storage'] as $name)ck($items[$name]['metadata_storage_observation']===null,'Contradictory or unsupported declaration rejected '.$name);


 // Generic provider ownership: Core must not import the Company Add-on or
 // turn historical evidence into an executable operation.
 $GLOBALS['families']=[$one];
 $evidence=['id'=>'fixture-evidence:site','source_identity'=>'site','kind'=>'historical_environment_evidence',
     'selector'=>'','planner'=>'','executor'=>'','capability_family'=>'host_resource_evidence',
     'available'=>false,'capability_verified'=>false,'discovery_only'=>true,'authorizing'=>false,
     'classification_overrides'=>['family'=>'environment_evidence','company'=>'fixture-target','environment'=>'staging']];
 $provider=['state'=>'HISTORICAL_REVIEW_OBSERVED','rows'=>[$evidence],'authorizing'=>false,
     'fresh_live_observation'=>false,'evidence_source_commit'=>str_repeat('a',40)];
 $GLOBALS['evidence_providers']=[$provider];
 $r=$c::resource_operation_catalog();
 ck(count($r['operations'])===2&&$r['unified_host_review_observed'],'registered evidence provider discovered through generic hook');
 ck($c::select($r,'',null,0,['company'=>'fixture-target'])['auto_selection']===null,'registered evidence cannot auto-dispatch');
 $GLOBALS['evidence_providers']=[$provider,$provider];
 ck(count($c::resource_operation_catalog()['operations'])===1,'duplicate evidence rejected without losing native declarations');
 foreach(['available','authorizing','capability_verified','executor'] as $field){
     $bad=$provider;$bad['rows'][0][$field]=$field==='executor'?'fixture_execute':true;
     $GLOBALS['evidence_providers']=[$bad];
     ck(count($c::resource_operation_catalog()['operations'])===1,'executable evidence rejected '.$field);
 }
 $GLOBALS['evidence_providers']=[];
 ck(!$c::resource_operation_catalog()['unified_host_review_observed'],'absent addon remains unobserved');
