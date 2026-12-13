<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'MAD4B_SCP_DIR', dirname( __DIR__ ) . '/' );
$GLOBALS['mad4b_bitflows_canary_opt_in'] = true;
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { return true; }
function wp_register_ability( $name, $args ) { return true; }
function wp_has_ability( $name ) { return false; }
function jet_engine() { return true; }
class Jet_Engine {}
require_once __DIR__ . '/fixtures/provider-compatibility-symbols.php';
class WP_Error { public $code; public $message; public $data; public function __construct( $code, $message, $data = array() ) { $this->code=$code; $this->message=$message; $this->data=$data; } }
function is_wp_error( $value ) { return $value instanceof WP_Error; }

final class MAD4B_SCP_Provider_Contracts {
    public static $exact = false;
    public static $runtime_override = null;
    public static function get( $provider ) {
        if ( 'rank_math' === $provider ) return array();
        $file = 'bit_pi' === $provider ? 'bit-pi/bit-pi.php' : 'jet-engine/jet-engine.php';
        return array( 'plugin_file'=>$file, 'archive_sha256'=>str_repeat('a',64) );
    }
    public static function runtime_status( $provider, $available = null ) {
        if ( null !== self::$runtime_override ) return self::$runtime_override;
        if ( 'rank_math' === $provider ) return array(
            'provider'=>'rank_math',
            'status'=>'uncertified_provider',
            'runtime_contract_ok'=>false,
        );
        return array(
            'provider'=>$provider,
            'status'=>self::$exact?'certified':'version_drift',
            'runtime_contract_ok'=>self::$exact,
            'installed_version'=> 'bit_pi' === $provider ? '1.9.0' : '3.8.15',
            'certified_versions'=>array( 'bit_pi' === $provider ? '1.9.0' : '3.8.11.2' ),
            'certification_authority'=>'test-fixture',
            'runtime_integrity'=>array('required'=>true,'manifest_present'=>true,'verified'=>array('plugin.php'),'missing'=>array(),'mismatched'=>self::$exact?array():array('plugin.php'=>array('reason'=>'hash_mismatch'))),
        );
    }
}

final class FakeJetEngineAdapter {
    public static $available = true;
    public function id(){ return 'jetengine'; }
    public function provider_key(){ return 'jetengine'; }
    public function is_available(){ return self::$available; }
    public function ability_names(){ return array('read'=>array('jetengine/get-post-meta','jetengine/list-post-meta','jetengine/get-cpt-definition','jetengine/runtime-new-capability'),'content'=>array('jetengine/update-post-meta'),'admin'=>array()); }
    public function reversible_contracts(){ return array('jetengine/update-post-meta'=>'mad4b.rollback.jetengine-post-meta.v1'); }
}
final class FakeBitFlowsAdapter {
    public function id(){ return 'bitflows'; }
    public function provider_key(){ return 'bit_pi'; }
    public function is_available(){ return true; }
    public function ability_names(){ return array('read'=>array('bitflows/list-flows','bitflows/get-flow','bitflows/get-executions'),'content'=>array(),'admin'=>array('bitflows/run-flow')); }
    public function supports_canary_execution($ability){ return !empty($GLOBALS['mad4b_bitflows_canary_opt_in']) && 'bitflows/run-flow'===(string)$ability; }
    public function reversible_contracts(){ return array(); }
}
final class FakeSeoAdapter {
    public function id(){ return 'seo'; }
    public function provider_key(){ return 'rank_math'; }
    public function is_available(){ return true; }
    public function runtime_version(){ return '1.0-test'; }
    public function ability_names(){ return array('read'=>array('seo/status','seo/get-meta','seo/validate'),'content'=>array('seo/update-meta'),'admin'=>array()); }
    public function reversible_contracts(){ return array('seo/update-meta'=>'mad4b.rollback.rank-math-meta.v1'); }
}
final class FakeNativeBridgeAdapter {
    public function id(){ return 'native-provider-bridge'; }
    public function provider_key(){ return 'jetengine'; }
    public function is_available(){ return true; }
    public function ability_names(){ return array('read'=>array(),'content'=>array(),'admin'=>array('jetengine/create-query')); }
}
final class MAD4B_SCP_Adapter_Registry {
    private static $instance;
    private $jetengine;
    private $bitflows;
    private $seo;
    private $native_bridge;
    public static function instance(){ if(!self::$instance) self::$instance=new self(); return self::$instance; }
    public function __construct(){ $this->jetengine=new FakeJetEngineAdapter(); $this->bitflows=new FakeBitFlowsAdapter(); $this->seo=new FakeSeoAdapter(); $this->native_bridge=new FakeNativeBridgeAdapter(); }
    public function register_defaults(){}
    public function get($id){ if('jetengine'===$id) return $this->jetengine; if('bitflows'===$id) return $this->bitflows; if('seo'===$id) return $this->seo; return null; }
    public function all(){ return array('bitflows'=>$this->bitflows,'jetengine'=>$this->jetengine,'native-provider-bridge'=>$this->native_bridge,'seo'=>$this->seo); }
    public function register($adapter){ return true; }
}

require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-provider-compatibility-certification.php';

function expect_true($condition,$message){ if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
function expect_same($expected,$actual,$message){ if($expected!==$actual){fwrite(STDERR,"FAIL: $message expected=".var_export($expected,true)." actual=".var_export($actual,true)."\n");exit(1);} }

// All four environment labels use the same evidence correlation contract.
// The observation never creates a central identity proof or write authority.
foreach (array('local','development','staging','production') as $env) {
    $resolution=array('effective_environment'=>$env,'profile_environment_authoritative'=>true);
    $profile=array('configured_environment'=>$env,'origin_match'=>true,'environment_match'=>true,
        'site_uuid'=>'12345678-1234-1234-1234-123456789abc','profile_digest'=>str_repeat('a',64),
        'canonical_origin'=>'https://'.$env.'.example.org');
    $scope=MAD4B_SCP_Provider_Compatibility_Certification::observation_scope($resolution,$profile);
    expect_same('EXACT_PROFILE_OBSERVED',$scope['state'],'provider evidence binds exact environment');
    expect_same($env,$scope['environment'],'environment not rewritten');
    expect_same(false,$scope['authorizing'],'provider observation never authorizes');
    expect_same(false,$scope['central_identity_verified'],'local observation is not central identity proof');
    $profile['environment_match']=false;
    $invalid=MAD4B_SCP_Provider_Compatibility_Certification::observation_scope($resolution,$profile);
    expect_same('IDENTITY_UNRESOLVED',$invalid['state'],'mismatch must defer correlation');
    expect_same(null,$invalid['site_uuid'],'unbound UUID must not be projected');
}
$unknown=MAD4B_SCP_Provider_Compatibility_Certification::observation_scope(array(),array());
expect_same('IDENTITY_UNRESOLVED',$unknown['state'],'no default environment');
expect_same($unknown,MAD4B_SCP_Provider_Compatibility_Certification::inventory()['observation_scope'],'inventory projects scope without inventing identity');
$candidate_graph=MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
expect_same('mad4b.provider-runtime-candidate-graph.v1',$candidate_graph['contract'],'runtime candidate graph contract drifted');
expect_same('registered_runtime_adapter_ability_maps',$candidate_graph['discovery_source'],'candidate discovery must come from live adapter maps');
$unknown_candidates=array_values(array_filter($candidate_graph['candidates'],static function($row){return 'jetengine/runtime-new-capability'===$row['ability'];}));
expect_same(1,count($unknown_candidates),'runtime candidate graph must discover uncataloged adapter abilities');
expect_same('UNCLASSIFIED_FAIL_CLOSED',$unknown_candidates[0]['policy_state'],'unknown runtime candidate must fail closed pending reviewed policy overlay');
expect_same(false,$unknown_candidates[0]['auto_activation_allowed'],'runtime discovery must never auto-activate an unreviewed candidate');
$known_candidates=array_values(array_filter($candidate_graph['candidates'],static function($row){return 'jetengine/get-post-meta'===$row['ability'];}));
expect_same(1,count($known_candidates),'known runtime ability missing from candidate graph');
expect_same('REVIEWED_POLICY_OVERLAY',$known_candidates[0]['policy_state'],'known runtime ability lost reviewed policy overlay');
expect_same(false,$candidate_graph['policy_overlay_creates_authority'],'policy overlay must remain non-authorizing');
$bridge_candidates=array_values(array_filter($candidate_graph['candidates'],static function($row){return 'native-provider-bridge'===$row['adapter_id'] && 'jetengine/create-query'===$row['ability'];}));
expect_same(1,count($bridge_candidates),'native provider bridge candidate missing');
expect_same('jetengine',$bridge_candidates[0]['provider_key'],'bridge candidate must expose canonical provider identity');
expect_same('REVIEWED_POLICY_OVERLAY',$bridge_candidates[0]['policy_state'],'bridge candidate must match provider policy identity rather than adapter id only');

// Independent reference using the original per-ability lookup and exact output schema.
function expect_projection_parity($provider,$adapter) {
    $projection=MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection($provider,$adapter);
    $names=array();
    $map=$adapter->ability_names();
    foreach(array('content','admin','write') as $surface) foreach((array)($map[$surface]??array()) as $name) if(''!==(string)$name) $names[]=(string)$name;
    $names=array_values(array_unique($names));
    $eligible=array();$blocked=array();
    foreach($names as $name) {
        $status=MAD4B_SCP_Provider_Compatibility_Certification::ability_status($provider,$name,$adapter);
        $entry=array('ability'=>$name,'capability_id'=>(string)($status['capability_id']??''),'certification_level'=>(string)($status['certification_level']??'UNKNOWN'),'certification_source'=>(string)($status['certification_source']??'unknown'),'risk'=>(string)($status['risk']??'unknown'),'activation_stage'=>(string)($status['activation_stage']??'shadow'),'canary_eligible'=>!empty($status['canary_eligible']),'behavioral_evidence_state'=>(string)($status['behavioral_evidence']['state']??'not_applicable'));
        if(!empty($status['write_eligible'])) $eligible[]=$entry;
        else {
            $entry['reason']=empty($status)?'ability_capability_not_cataloged':(!empty($status['artifact_authority_required'])?'artifact_authority_required':('high_risk_write'===$entry['risk']?'high_risk_activation_required':'capability_write_certification_required'));
            $blocked[]=$entry;
        }
    }
    expect_same(array('provider_id'=>$provider,'cataloged'=>true,'write_abilities'=>$names,'eligible'=>$eligible,'blocked'=>$blocked,'all_write_abilities_eligible'=>!empty($names)&&empty($blocked),'authorizing'=>false),$projection,'indexed projection must equal original per-ability projection');
}
final class FakeProjectionAdapter {
    public function is_available(){return true;}
    public function ability_names(){return array('read'=>array(),'content'=>array('jetengine/update-post-meta','jetengine/unknown-write'),'admin'=>array('jetengine/create-query','jetengine/update-post-meta'),'write'=>array('jetengine/unknown-write','jetengine/create-query'));}
    public function reversible_contracts(){return array('jetengine/update-post-meta'=>'mad4b.rollback.jetengine-post-meta.v1');}
}

$adapter=new FakeJetEngineAdapter();
MAD4B_SCP_Provider_Contracts::$exact=false;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$drift=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('jetengine',$adapter);
expect_same('compatible_unattested',$drift['compatibility_state'],'version drift with intact structure becomes compatible_unattested');
expect_same('READ_COMPATIBLE',$drift['capabilities']['post_meta.read']['certification_level'],'read capability survives benign version drift');
expect_same(false,$drift['capabilities']['query_builder.read']['surface_exposed'],'catalog-only query-builder capability remains latent when no adapter ability is mounted');
expect_same('QUARANTINED',$drift['capabilities']['query_builder.read']['certification_level'],'latent structural drift remains visible as capability evidence');
expect_true(in_array('query_builder.read',$drift['structural_scope']['latent_incompatibilities'],true),'latent structural drift is reported separately');
expect_same(0,$drift['structural_scope']['exposed_incompatibility_count'],'latent drift must not poison exposed provider compatibility');
expect_same('DISCOVERED',$drift['capabilities']['post_meta.bounded-write']['certification_level'],'write capability does not self-certify from structure');
expect_true(false===$drift['capabilities']['post_meta.bounded-write']['write_eligible'],'version drift cannot open write');
$drift_projection=MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection('jetengine',$adapter);
expect_projection_parity('jetengine',$adapter);
expect_same(false,$drift_projection['all_write_abilities_eligible'],'MCP compatibility bridge remains fail closed while a write capability is unattested');
expect_true(in_array('jetengine/update-post-meta',array_column($drift_projection['blocked'],'ability'),true),'drifted write appears in capability-blocked mount evidence');
$guard=MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard('jetengine','jetengine/update-post-meta',true,$adapter);
expect_true(is_wp_error($guard),'drifted write remains fail closed');
$plan=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine'));
expect_same('OWNER_REVIEW_REQUIRED',$plan['classification'],'write-path drift requires governed behavioral/rollback review');
expect_same('mad4b.provider-recertification-orchestration.v1',$plan['orchestration']['contract'],'provider recertification orchestration contract drifted');
expect_same(false,$plan['orchestration']['version_drift_is_incompatibility'],'version drift alone must not become incompatibility');
expect_same(true,$plan['orchestration']['automatic_observation'],'provider drift observation must be automatic and non-authorizing');
expect_same(true,$plan['orchestration']['automatic_structural_assessment'],'structural reassessment must be automatic');
expect_same(false,$plan['orchestration']['automatic_mutation_probe'],'behavioral mutation probes must remain explicit governed actions');
expect_same(false,$plan['orchestration']['automatic_mount_or_grant'],'recertification planning must never auto-mount or mint grants');
expect_same('mad4b/provider-behavioral-recertify',$plan['orchestration']['behavioral_probe_ability'],'behavioral probe routing drifted');
expect_same('mad4b/provider-mcp-mount-plan',$plan['orchestration']['mount_plan_ability'],'mount-plan routing drifted');
expect_same(true,$plan['orchestration']['reassess_after_receipt'],'accepted behavioral receipts must trigger reassessment semantics');
expect_same(false,$plan['orchestration']['authorizing'],'recertification orchestration must remain non-authorizing');

$candidate=$plan['technical_review_candidates']['post_meta.bounded-write'];
expect_true((bool)preg_match('/^[a-f0-9]{64}$/D',$candidate['review_key']),'pending technical review has a stable grouping identity');
expect_same(false,$candidate['certification_reuse_authorized'],'grouping cannot transfer certification');
expect_same(true,$candidate['site_verification_required'],'grouping preserves local verification');
expect_same(false,$candidate['authorizing'],'grouping cannot grant authority');
$again=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine'));
expect_same($candidate,$again['technical_review_candidates']['post_meta.bounded-write'],'equivalent technical review is deterministic');
$single=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/update-post-meta'));
expect_true($candidate['review_key']!==$single['technical_review_candidates']['post_meta.bounded-write']['review_key'],'different review scope is not merged');

$scoped=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/get-post-meta'));
expect_same(array('post_meta.read'),$scoped['selected_capability_ids'],'exact read selector excludes unrelated write recertification');
expect_same('AUTO_CERTIFIABLE_READ_COMPATIBILITY',$scoped['classification'],'read scope keeps compatible classification despite write drift');
expect_same(false,$scoped['owner_review_required'],'unrelated writes do not schedule owner review for read');
expect_same(array('post_meta.read'),array_column($scoped['steps'],'capability_id'),'only selected capability may produce steps');
$bad=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/runtime-new-capability'));
expect_same('blocked',$bad['state'],'uncatalogued runtime candidate cannot qualify');
$bad=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/get-post-meta','capability_id'=>'post_meta.bounded-write'));
expect_same('blocked',$bad['state'],'conflicting selectors fail closed');
$bad=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','capability_id'=>'post_meta_read'));
expect_same('blocked',$bad['state'],'no lossy alias may select another contract');
$latent=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/create-query'));
expect_same('EXACT_CAPABILITY_UNMOUNTED',$latent['classification'],'selected latent ability remains unmounted');
expect_same(0,$latent['reused_count'],'latent ability cannot reuse eligible evidence');
MAD4B_SCP_Provider_Contracts::$exact=true;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$exact=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('jetengine',$adapter);
expect_same('certified',$exact['compatibility_state'],'exact certified artifact remains certified');
expect_same('FULLY_CERTIFIED',$exact['capabilities']['post_meta.read']['certification_level'],'exact read capability is fully certified');
expect_same('REVERSIBLE_WRITE_CERTIFIED',$exact['capabilities']['post_meta.bounded-write']['certification_level'],'exact reversible write receives reversible certification');
expect_same('active',$exact['capabilities']['post_meta.bounded-write']['activation_stage'],'exact bounded reversible write can be active');
expect_true(true===$exact['capabilities']['post_meta.bounded-write']['write_eligible'],'exact reversible write is eligible for mount compilation');
$exact_projection=MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection('jetengine',$adapter);
expect_projection_parity('jetengine',$adapter);
$multi=new FakeProjectionAdapter();
expect_projection_parity('jetengine',$multi);
expect_same('ability_capability_not_cataloged',array_values(array_filter(MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection('jetengine',$multi)['blocked'],static function($entry){return 'jetengine/unknown-write'===$entry['ability'];}))[0]['reason'],'unknown writes must remain fail closed');
expect_same(true,$exact_projection['all_write_abilities_eligible'],'exact reversible write compiles into the MCP provider gate');
expect_true(in_array('jetengine/update-post-meta',array_column($exact_projection['eligible'],'ability'),true),'exact certified write appears in MCP mount evidence');
expect_same(true,MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard('jetengine','jetengine/update-post-meta',true,$adapter),'exact bounded capability guard passes');

$reuse=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/update-post-meta'));
expect_same(1,$reuse['reused_count'],'exact current write certification is reused');
expect_same(false,$reuse['reused_current_certification']['post_meta.bounded-write']['repeat_probe_required'],'no redundant behavioral probe for valid exact baseline');
expect_same(array(),$reuse['steps'],'no unrelated capability work on eligible target');
expect_same(array(),$reuse['technical_review_candidates'],'already eligible target does not create new review work');
expect_same(false,$reuse['authorizing'],'reuse never grants execution');
MAD4B_SCP_Provider_Contracts::$exact=false;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$stale=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'jetengine','ability'=>'jetengine/update-post-meta'));
expect_same(0,$stale['reused_count'],'drift invalidates exact baseline reuse');
expect_same(true,$stale['owner_review_required'],'drift still needs original review');
MAD4B_SCP_Provider_Contracts::$exact=true;
$seo=new FakeSeoAdapter();
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$rank=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('rank_math',$seo);
expect_projection_parity('rank_math',$seo);
expect_same('compatible_unattested',$rank['compatibility_state'],'Rank Math structural reads may be compatible without artifact certification');
expect_same(false,$rank['artifact']['artifact_authority_bound'],'Rank Math repository evidence is not a certified provider artifact authority');
expect_same('READ_COMPATIBLE',$rank['capabilities']['seo_meta.read']['certification_level'],'Rank Math read surface is structurally classifiable');
expect_same(true,$rank['capabilities']['seo_meta.read']['read_eligible'],'Rank Math governed reads remain eligible when structurally compatible');
expect_same('DISCOVERED',$rank['capabilities']['seo_meta.bounded-write']['certification_level'],'Rank Math write cannot progress without artifact authority');
expect_same('artifact_authority_missing',$rank['capabilities']['seo_meta.bounded-write']['certification_source'],'Rank Math write blocker identifies missing artifact authority');
expect_same(true,$rank['capabilities']['seo_meta.bounded-write']['artifact_authority_required'],'Rank Math write explicitly requires artifact authority');
expect_same(false,$rank['capabilities']['seo_meta.bounded-write']['behavioral_probe_required'],'Behavioral recertification cannot start before artifact authority exists');
expect_same(false,$rank['capabilities']['seo_meta.bounded-write']['write_eligible'],'Rank Math write remains fail closed');
$rank_plan=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'rank_math'));
expect_true(in_array('establish_artifact_authority_before_behavioral_recertification',array_column($rank_plan['steps'],'action'),true),'Rank Math recertification plan must establish artifact authority first');
$rank_guard=MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard('rank_math','seo/update-meta',true,$seo);
expect_true(is_wp_error($rank_guard),'Rank Math mutation remains blocked without artifact authority');
expect_true(in_array('artifact_authority_required',$rank_guard->data['violations'],true),'Rank Math mutation guard exposes artifact-authority blocker');

$bitflows=new FakeBitFlowsAdapter();
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$high=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('bit_pi',$bitflows);
expect_same('certified',$high['compatibility_state'],'exact Bit Flows artifact may be artifact-certified');
expect_same('FULLY_CERTIFIED',$high['capabilities']['flows.read']['certification_level'],'Bit Flows reads may use exact certification');
expect_same('DISCOVERED',$high['capabilities']['flow.execute']['certification_level'],'high-risk execution cannot inherit full certification from package identity');
expect_same('canary',$high['capabilities']['flow.execute']['activation_stage'],'exact artifact plus structural compatibility and adapter opt-in may enter isolated canary');
expect_same(true,$high['capabilities']['flow.execute']['canary_bootstrap_eligible'],'exact high-risk provider exposes a bounded first-canary bootstrap candidate');
expect_true(1===preg_match('/^[a-f0-9]{64}$/',$high['capabilities']['flow.execute']['canary_basis_digest']),'canary bootstrap is bound to deterministic exact evidence');
expect_same(array('bitflows/run-flow'),$high['capabilities']['flow.execute']['canary_supported_abilities'],'only adapter-opted high-risk ability enters canary bootstrap');
expect_same(true,$high['capabilities']['flow.execute']['activation_required'],'high-risk execution still requires a separate activation decision');
expect_same(true,$high['capabilities']['flow.execute']['behavioral_probe_required'],'first canary is still the behavioral evidence-producing step');
expect_same(false,$high['capabilities']['flow.execute']['write_eligible'],'canary bootstrap never auto-mounts normal write authority');
$high_projection=MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection('bit_pi',$bitflows);
expect_projection_parity('bit_pi',$bitflows);
expect_same(false,$high_projection['all_write_abilities_eligible'],'high-risk adapter remains write-blocked before governed activation');
expect_true(in_array('bitflows/run-flow',array_column($high_projection['blocked'],'ability'),true),'high-risk mutation appears in blocked mount evidence');
$blocked_high=$high_projection['blocked'][0];
expect_same('high_risk_activation_required',$blocked_high['reason'],'high-risk block reason is explicit');
expect_same('canary',$blocked_high['activation_stage'],'blocked normal mount evidence preserves isolated canary stage');
$high_guard=MAD4B_SCP_Provider_Compatibility_Certification::mutation_guard('bit_pi','bitflows/run-flow',true,$bitflows);
expect_true(is_wp_error($high_guard),'high-risk execution guard remains fail closed');
expect_true(in_array('high_risk_activation_required',$high_guard->data['violations'],true),'high-risk execution guard explains activation blocker');
$high_plan=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan(array('provider_id'=>'bit_pi'));
expect_same('OWNER_REVIEW_REQUIRED',$high_plan['classification'],'high-risk canary execution requires owner review');
expect_true(in_array('owner_governed_canary_execution_required',array_column($high_plan['steps'],'action'),true),'exact high-risk candidate advances to governed canary instead of deadlocking on a pre-canary receipt');

$GLOBALS['mad4b_bitflows_canary_opt_in']=false;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$no_opt_in=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('bit_pi',$bitflows);
expect_same('shadow',$no_opt_in['capabilities']['flow.execute']['activation_stage'],'exact package without explicit adapter canary opt-in remains shadow');
expect_same(false,$no_opt_in['capabilities']['flow.execute']['canary_bootstrap_eligible'],'adapter opt-in is mandatory for canary bootstrap');
expect_same('',$no_opt_in['capabilities']['flow.execute']['canary_basis_digest'],'no canary basis exists without explicit adapter opt-in');
expect_same(false,$no_opt_in['capabilities']['flow.execute']['write_eligible'],'absence of canary opt-in cannot open normal write authority');
$GLOBALS['mad4b_bitflows_canary_opt_in']=true;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();

$mount=MAD4B_SCP_Provider_Compatibility_Certification::mcp_mount_plan();
$eligible=array_column($mount['eligible'],'ability');
$blocked=array_column($mount['blocked'],'ability');
expect_true(in_array('jetengine/update-post-meta',$eligible,true),'MCP mount plan includes exact certified reversible write');
expect_true(in_array('jetengine/get-post-meta',$eligible,true),'MCP mount plan includes compatible read ability');
expect_true(!in_array('bitflows/run-flow',$eligible,true),'MCP mount plan never exposes canary high-risk execution on the normal write surface');
expect_true(in_array('bitflows/run-flow',$blocked,true),'MCP mount plan reports canary high-risk execution as blocked from normal write');
expect_same(false,$mount['authorizing'],'mount plan is evidence, not authority');
expect_true(isset($mount['latent']) && is_array($mount['latent']),'mount plan must separate latent catalog abilities from mounted eligibility');

$registry_source=file_get_contents(dirname(__DIR__).'/includes/class-mad4b-scp-adapter-registry.php');
foreach(array(
    'provider_contract_advisories',
    'provider_capability_health',
    'provider_not_active_in_current_runtime',
    'active_provider_drift_read_compatible_writes_fail_closed',
    'provider_inactive_drift_is_blocking',
    'provider_active_drift_is_blocking_when_reads_compatible_and_writes_fail_closed',
    'exposed_read_blockers',
    'eligible_writes_under_drift'
) as $marker){
    expect_true(false!==strpos($registry_source,$marker),'runtime self-test must classify provider drift by active capability impact: '.$marker);
}
$compat_source=file_get_contents(dirname(__DIR__).'/includes/class-mad4b-scp-provider-compatibility-certification.php');
foreach(array(
    'public static function runtime_candidate_graph( $registry = null, $catalog = null )',
    "'policy_overlay_role' => 'reviewed_semantic_risk_reversibility_and_certification_policy'",
    "'unclassified_runtime_candidate_count'",
    "'unknown_candidates_fail_closed' => true",
    "'policy_overlay_creates_authority' => false",
    "'runtime_adapter_discovery_to_reviewed_policy_overlay_to_trusted_behavioral_evidence_to_governed_mount'"
) as $marker){
    expect_true(false!==strpos($compat_source,$marker),'dynamic candidate/policy overlay invariant missing: '.$marker);
}
$state_anchor=strpos($compat_source,'$installed_artifact_present =');
$state_end=false!==$state_anchor?strpos($compat_source,'$structural_fingerprint =',$state_anchor):false;
expect_true(false!==$state_anchor && false!==$state_end && $state_end>$state_anchor,'provider compatibility state block is missing');
$state_block=substr($compat_source,$state_anchor,$state_end-$state_anchor);
$structural_pos=strpos($state_block,'elseif ( ! empty( $exposed_incompatibilities ) )');
$exact_pos=strpos($state_block,'elseif ( $exact_certified )');
expect_true(false!==$structural_pos && false!==$exact_pos && $structural_pos<$exact_pos,'exposed structural incompatibility must outrank exact artifact identity in provider health classification');
$bitflows_source=file_get_contents(dirname(__DIR__).'/includes/adapters/class-mad4b-scp-bitflows-adapter.php');
foreach(array('mad4b.bitflows-runtime-contract-diagnostic.v1','declared_class_suffix_candidates','autoload_or_bootstrap_mutation_attempted','filesystem_scan_performed') as $marker){
    expect_true(false!==strpos($bitflows_source,$marker),'Bit Flows must expose bounded non-mutating runtime contract diagnostics: '.$marker);
}

$adapter_base_source=file_get_contents(dirname(__DIR__).'/includes/adapters/class-mad4b-scp-adapter-base.php');
expect_true(false!==strpos($adapter_base_source,"capability_mount_projection"),'Adapter Base must expose capability mount projection to MCP compiler');
expect_true(false!==strpos($adapter_base_source,"per_ability_separate_from_artifact_truth"),'Adapter Base must declare capability truth separate from artifact truth');
expect_true(false===strpos($adapter_base_source,"legacy_runtime_contract_ok"),'Adapter Base must not rewrite artifact certification through a legacy capability bridge');
expect_true(false===strpos($adapter_base_source,"capability_compiled_fail_closed"),'obsolete provider-wide capability bridge must be removed');

// Source-backed regression: a false-positive Adapter or Runtime status
// must not activate the normal governed write mount or a new NHI grant.
MAD4B_SCP_Provider_Contracts::$exact=true;
foreach(array(new WP_Error('available_unknown','unverified'),1,'true',null) as $unknown){
    FakeJetEngineAdapter::$available=$unknown;
    MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
    $bad=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('jetengine',$adapter);
    expect_same(false,$bad['available'],'unknown original adapter health must be unavailable');
    expect_same(false,$bad['capabilities']['post_meta.bounded-write']['write_eligible'],
        'unverified original Adapter health never mounts a write');
}
FakeJetEngineAdapter::$available=true;
$baseline_runtime=MAD4B_SCP_Provider_Contracts::runtime_status('jetengine');
foreach(array(new WP_Error('runtime_unknown','missing receipt'),1,'true',null) as $unknown){
    MAD4B_SCP_Provider_Contracts::$runtime_override=array_replace($baseline_runtime,array('runtime_contract_ok'=>$unknown));
    MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
    $bad=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('jetengine',$adapter);
    expect_same(false,$bad['exact_runtime_certified'],'unverified original runtime certificate never means certified');
    expect_same(false,$bad['capabilities']['post_meta.bounded-write']['write_eligible'],
        'unverified original runtime certificate never authorizes normal provider write');
}
MAD4B_SCP_Provider_Contracts::$runtime_override=null;
MAD4B_SCP_Provider_Compatibility_Certification::clear_request_cache();
$restored=MAD4B_SCP_Provider_Compatibility_Certification::assess_provider('jetengine',$adapter);
expect_same(true,$restored['capabilities']['post_meta.bounded-write']['write_eligible'],
 'verified original exact runtime should retain existing bounded write compatibility');
class MAD4B_SCP_Capability_Descriptor_Registry {
    public static $calls=0;public static $drift=false;
    public static function describe($name){++self::$calls;return ['ability_name'=>$name,'execution_provider'=>'jetengine','descriptor_sha256'=>str_repeat(self::$drift&&self::$calls>1?'b':'a',64)];}
}
$review=['provider_id'=>'jetengine','ability'=>'jetengine/get-post-meta','expected_descriptor_sha256'=>str_repeat('a',64)];
$bound=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($review);
expect_same(true,$bound['review_descriptor_binding_verified'],'graph review binds to current descriptor');
expect_same(false,$bound['authorizing'],'bound plan is not authority');
$bad=$review;$bad['expected_descriptor_sha256']=str_repeat('b',64);
expect_same('blocked',MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($bad)['state'],'stale review rejected');
$bad=$review;unset($bad['ability']);expect_same('blocked',MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($bad)['state'],'review cannot select whole provider');
$bad=$review;$bad['provider_id']='rank_math';expect_same('blocked',MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($bad)['state'],'review provider mismatch rejected');
MAD4B_SCP_Capability_Descriptor_Registry::$calls=0;MAD4B_SCP_Capability_Descriptor_Registry::$drift=true;
expect_same('blocked',MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($review)['state'],'descriptor drift during assessment rejected');
echo "PASS: MAD4B provider compatibility engine original assertions\n";

$semantic_hint=array('provider_id'=>'jetengine','baseline_archive_sha256'=>str_repeat('a',64),
    'candidate_archive_sha256'=>str_repeat('b',64),'candidate_main_sha256'=>str_repeat('c',64),
    'candidate_version'=>'3.8.15','capability_catalog_sha256'=>hash_file('sha256',MAD4B_SCP_DIR.'config/provider-capability-contracts.json'),
    'capabilities'=>array(array('capability_id'=>'post_meta.bounded-write','state'=>'direct_probe_candidates_unchanged')));
$artifact_fixture=array('baseline_package_sha256'=>str_repeat('a',64),'installed_artifact_observation'=>array(
    'bound'=>true,'main_file_sha256'=>str_repeat('c',64),'installed_version'=>'3.8.15'));
$selected_fixture=array('post_meta.bounded-write'=>array(),'cpt.read'=>array());
$semantic=MAD4B_SCP_Provider_Compatibility_Certification::semantic_review_projection($semantic_hint,'jetengine',$artifact_fixture,$selected_fixture);
expect_same('main_file_matched_advisory_only',$semantic['state'],'semantic identity binding');
expect_same('verify_remaining_dependencies',$semantic['priorities']['post_meta.bounded-write']['review_focus'],'unchanged direct candidates require dependency verification');
expect_same('original_review',$semantic['priorities']['cpt.read']['review_focus'],'missing hints preserve original review');
expect_same(false,$semantic['certification_reuse_authorized'],'advisory never transfers certification');
expect_same(false,$semantic['full_package_identity_verified'],'main file identity is not entire package');
$bad_hint=$semantic_hint;$bad_hint['candidate_main_sha256']=str_repeat('d',64);
expect_same('unbound_or_invalid',MAD4B_SCP_Provider_Compatibility_Certification::semantic_review_projection($bad_hint,'jetengine',$artifact_fixture,$selected_fixture)['state'],'mismatched installed identity');
$input=array('provider_id'=>'jetengine','capability_id'=>'post_meta.bounded-write');
$before=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($input);
$after=MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan($input+array('semantic_review_hint'=>$semantic_hint));
expect_same($before['steps'],$after['steps'],'semantic hints never remove or change original plan steps');
echo "SEMANTIC_REVIEW_PROJECTION: 7/7 PASS\n";

$fixture_root=sys_get_temp_dir().'/mad4b-provider-content-'.bin2hex(random_bytes(8));
mkdir($fixture_root);mkdir($fixture_root.'/jet-engine');
define('WP_PLUGIN_DIR',$fixture_root);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-provider-installed-artifact.php';
$main="<?php\n/*\nVersion: 1\n*/";
file_put_contents($fixture_root.'/jet-engine/jet-engine.php',$main);
file_put_contents($fixture_root.'/jet-engine/a.txt','abc');
$obs=['bound'=>true,'plugin_file'=>'jet-engine/jet-engine.php','main_file_sha256'=>hash('sha256',$main)];
$expected=hash('sha256',"a.txt\t".hash('sha256','abc')."\t3\njet-engine.php\t".hash('sha256',$main)."\t".strlen($main)."\n");
try{
    $content=MAD4B_SCP_Provider_Installed_Artifact::content_identity($obs);
    expect_same('regular_file_contents_observed',$content['state'],'installed regular content');
    expect_same($expected,$content['content_sha256'],'cross language digest format');
    expect_same(2,$content['file_count'],'exact file count');
    $artifact_fixture['installed_artifact_observation']=array_merge($obs,['installed_version'=>'3.8.15']);
    $semantic_hint['candidate_main_sha256']=$obs['main_file_sha256'];
    $semantic_hint['candidate_content_sha256']=$expected;
    $semantic_hint['candidate_file_count']=2;
    $p=MAD4B_SCP_Provider_Compatibility_Certification::semantic_review_projection($semantic_hint,'jetengine',$artifact_fixture,$selected_fixture);
    expect_same('installed_file_contents_match_advisory_only',$p['state'],'matching content remains advisory');
    expect_same(false,$p['certification_reuse_authorized'],'no transfer of certification');
    file_put_contents($fixture_root.'/jet-engine/a.txt','abd');
    $p=MAD4B_SCP_Provider_Compatibility_Certification::semantic_review_projection($semantic_hint,'jetengine',$artifact_fixture,$selected_fixture);
    expect_same(false,$p['installed_content_comparison']['matches_supplied_content_digest'],'changed nested file rejected');
    symlink($fixture_root.'/jet-engine/a.txt',$fixture_root.'/jet-engine/link.txt');
    expect_same('unresolved',MAD4B_SCP_Provider_Installed_Artifact::content_identity($obs)['state'],'symlink rejected');
}finally{
    foreach(['link.txt','a.txt','jet-engine.php'] as $name)if(file_exists($fixture_root.'/jet-engine/'.$name)||is_link($fixture_root.'/jet-engine/'.$name))unlink($fixture_root.'/jet-engine/'.$name);
    rmdir($fixture_root.'/jet-engine');rmdir($fixture_root);
}
echo "INSTALLED_CONTENT_IDENTITY: 7/7 PASS\n";
