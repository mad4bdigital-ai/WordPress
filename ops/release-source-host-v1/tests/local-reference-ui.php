<?php
define('ABSPATH',__DIR__);function add_action(...$a){} function get_option($k,$d=[]){return $GLOBALS['fixture']??$d;}
class WP_Error {public function __construct(public $code,...$a){}} function is_wp_error($x){return $x instanceof WP_Error;}
class MAD4B_SCP_Site_Profile {static function origin_enrolled(){return true;}static function site_urls_match_enrollment(){return true;}static function site_uuid(){return 'fixture';}static function profile_digest(){return 'fixture-profile';}}
require dirname(__DIR__,3).'/wp-content/mu-plugins/532-mad4b-release-source-admission.php';
function ck($b,$label){if(!$b)throw new RuntimeException($label);echo "PASS $label\n";}
$c=MAD4B_Release_Source_Admission::class;$sha=str_repeat('a',40);$ref='fix/fixture@'.$sha;
ck($c::validate_selection('local_integration',$ref)===['type'=>'local_integration','reference'=>$ref],'local historical reference normalized');
ck(!is_wp_error($c::validate_selection('local_integration','fix/fixture')),'original branch accepted');
foreach(['fix/fixture@HEAD','fix/fixture@abc','../bad@'.$sha,'fix/fixture@'.$sha.'@'.$sha] as $bad)ck(is_wp_error($c::validate_selection('local_integration',$bad)),'unsafe historical reference denied');
ck(is_wp_error($c::validate_selection('github_candidate',$ref)),'legacy GitHub branch semantics preserved');
$GLOBALS['fixture']=['contract'=>'mad4b.release-source-request.v1','type'=>'local_integration','reference'=>$ref,'site_uuid'=>'fixture','profile_digest'=>'fixture-profile'];
$r=$c::check($sha);ck(!$r['preflight_ready']&&!$r['authorizing']&&$r['blockers']===['historical_source_comparison_only'],'historical reference never passes signed preflight');
ck(!$r['signed_source_binding_verified']&&!$r['target_inventory_verified'],'historical source has neither verified binding nor inventory');
$catalog=['contract'=>'mad4b.local-source-branch-catalog.v1','observation_only'=>true,'authorizing'=>false,'observed_at'=>time(),'branches'=>[['reference'=>$ref,'head'=>$sha]]];ck($c::validate_branch_catalog($catalog,time())['branches']===[],'branch catalog cannot contain historical selectors');

function wp_json_encode($v,$f=0){return json_encode($v,$f);}
$req=$GLOBALS['fixture'];ksort($req,SORT_STRING);$plan=str_repeat('b',64);$now=time();
$row=['contract'=>'mad4b.source-component-review.v1','observation_only'=>true,'authorizing'=>false,'commit'=>$sha,'request_sha'=>hash('sha256',wp_json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n"),'observed_at'=>$now,'components'=>['mu'=>3],'total'=>3,'reconciliation_plan_sha256'=>$plan,'progress'=>['unchanged'=>1,'changed'=>1,'new'=>1,'no_longer_different'=>1,'previous_total'=>3,'previous_plan_sha256'=>$plan,'review_only'=>true,'authorizing'=>false]];
$view=$c::validate_component_observation($row,'reconciliation',$req,$sha,$now,3,$plan);ck(isset($view['progress'])&&$view['progress']['unchanged']===1,'exact progress projection accepted');
$row['progress']['unchanged']=2;$view=$c::validate_component_observation($row,'reconciliation',$req,$sha,$now,3,$plan);ck(!isset($view['progress'])&&$view['total']===3,'inconsistent progress omitted without hiding conflicts');
$row['progress']['unchanged']=1;$row['progress']['authorizing']=true;$view=$c::validate_component_observation($row,'reconciliation',$req,$sha,$now,3,$plan);ck(!isset($view['progress'])&&$view['total']===3,'authorizing progress omitted');

// A nonauthorizing selection is idempotent; explicit refresh remains available.
$selection=['type'=>'local_integration','reference'=>'fix/fixture','site_uuid'=>'fixture','profile_digest'=>'fixture-profile','requested_by'=>1,'requested_at'=>100,'contract'=>'mad4b.release-source-request.v1','authorizing'=>false];
$next=$selection;$next['requested_at']=200;
ck($c::selection_request($selection,$next)===$selection,'same selection preserves exact request and timestamp');
ck($c::selection_request($selection,$next,true)===$next,'explicit refresh creates new request');
foreach(['reference'=>'fix/other','profile_digest'=>'changed','site_uuid'=>'other','requested_by'=>2,'type'=>'github_candidate'] as $key=>$value){
 $changed=$next;$changed[$key]=$value;ck($c::selection_request($selection,$changed)===$changed,'changed '.$key.' requires new request');
}
$bad=$selection;$bad['authorizing']=true;ck($c::selection_request($bad,$next)===$next,'invalid request not reused');
$bad=$selection;$bad['requested_at']=300;ck($c::selection_request($bad,$next)===$next,'future request not reused');

class WP_CLI {static $lines=[];static function error($s){throw new RuntimeException($s);}static function line($s){self::$lines[]=$s;}}
function current_user_can($cap){return $GLOBALS['source_read_allowed']??false;}
function wp_has_ability($name){return $GLOBALS['source_ability_available']??false;}
function wp_get_ability($name){return new class {function execute($args){return ['authorizing'=>false,'fixture_status'=>true];}};}
$GLOBALS['source_read_allowed']=false;
try{$c::cli_status([],[]);throw new Exception('anonymous read unexpectedly accepted');}catch(RuntimeException $e){ck($e->getMessage()==='Admin permission required.','CLI preserves original read permission');}
$GLOBALS['source_read_allowed']=true;$GLOBALS['source_ability_available']=true;
$c::cli_status([],[]);ck(json_decode(WP_CLI::$lines[0],true)===['authorizing'=>false,'fixture_status'=>true],'CLI dispatches original registered Ability');
try{$c::cli_status(['other'],[]);throw new Exception('scope argument accepted');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'No source'),'CLI refuses caller-selected scope');}
$GLOBALS['source_ability_available']=false;
try{$c::cli_status([],[]);throw new Exception('missing ability accepted');}catch(RuntimeException $e){ck(str_contains($e->getMessage(),'unavailable'),'missing original Ability refused');}

ck($c::selection_from_form('local_integration','fix/fixture','pinned',$sha)['reference']===$ref,'separate pinned inputs normalize exact reference');
ck($c::selection_from_form('local_integration','fix/fixture','latest',$sha)['reference']==='fix/fixture','latest mode ignores inactive commit');
ck(is_wp_error($c::selection_from_form('local_integration','fix/fixture','pinned','HEAD')),'pin rejects symbolic revision');
ck(is_wp_error($c::selection_from_form('local_integration',$ref,'latest')),'mode cannot ambiguously combine reference');
ck($c::selection_from_form('local_integration',$ref)['reference']===$ref,'legacy exact reference preserved');
ck($c::selection_from_form('github_candidate','fix/fixture','pinned',$sha)['reference']==='fix/fixture','nonlocal semantics unchanged');

$rv=['contract'=>'mad4b.release-version-observation.v1','source_commit'=>$sha,
 'request_sha'=>hash('sha256',wp_json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n"),
 'observed_at'=>$now,'observation_only'=>true,'authorizing'=>false,
 'source_versions'=>['control_plane'=>'0.4.130','company_manager'=>'0.4.5'],
 'candidate'=>['state'=>'VERIFIED_UNSIGNED_BUILD','source_commit'=>$sha,'version'=>'0.4.130','archive_sha256'=>str_repeat('d',64)]];
$v=$c::validate_release_versions($rv,$req,$sha,$now);
ck($v['source_versions']['company_manager']==='0.4.5'&&$v['candidate']['state']==='VERIFIED_UNSIGNED_BUILD','exact source and unsigned build separate');
$identity=['contract'=>'mad4b.local-package-identity-observation.v1','source_commit_sha'=>$sha,
 'version'=>'0.4.130','archive_sha256'=>str_repeat('d',64),'size_bytes'=>100,'source_blob_matches'=>2,
 'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('e',64),
 'observation_only'=>true,'authorizing'=>false,'release_certified'=>false];
$rv['candidate']['package_identity']=$identity;
$v=$c::validate_release_versions($rv,$req,$sha,$now);
ck($v['candidate']['package_identity']===$identity,'exact package identity readback');
foreach(['source_commit_sha'=>str_repeat('c',40),'archive_sha256'=>str_repeat('c',64),
 'version'=>'0.4.131','size_bytes'=>0,'source_blob_matches'=>0,'authorizing'=>true,'release_certified'=>true] as $key=>$value){
 $bad=$rv;$bad['candidate']['package_identity'][$key]=$value;
 $v=$c::validate_release_versions($bad,$req,$sha,$now);
 ck(!isset($v['candidate']['package_identity']),'invalid package identity omitted: '.$key);
}
$v=$c::validate_release_versions($rv,$req,str_repeat('c',40),$now);
ck(!$v['source_versions']&&$v['candidate']['state']==='NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT','different head never inherits versions');
$bad=$rv;$bad['candidate']['source_commit']=str_repeat('e',40);
$v=$c::validate_release_versions($bad,$req,$sha,$now);
ck($v['source_versions']['control_plane']==='0.4.130'&&$v['candidate']['state']==='NO_VERIFIED_BUILD_FOR_SELECTED_COMMIT','old build cannot hide current source version');
ck(!$c::validate_release_versions($rv,$req,$sha,$now+661)['source_versions'],'expired version evidence denied');
$bad=$rv;$bad['authorizing']=true;ck(!$c::validate_release_versions($bad,$req,$sha,$now)['source_versions'],'authorizing observation denied');

$obs=['state'=>'CURRENT_SOURCE_REPORT','current_head'=>$sha,'authorizing'=>false];
$prepare=$c::local_update_request($selection,$next,$obs);
ck($prepare['purpose']==='local_technical_review'&&$prepare['target_commit']===$sha&&!$prepare['authorizing'],'exact nonauthorizing local update intent');
ck($c::local_update_request($prepare,$next,$obs)===$prepare,'duplicate update intent is idempotent');
ck(is_wp_error($c::local_update_request($selection,$next,['state'=>'AWAITING_CURRENT_SOURCE_OBSERVATION'])),'missing live observation cannot create update intent');
ck(is_wp_error($c::local_update_request($selection,array_replace($next,['reference'=>'fix/other']),$obs)),'different branch requires separate selection');
ck($c::local_update_status($prepare,'',[])['state']==='AWAITING_CURRENT_SOURCE_OBSERVATION','unavailable current head never inherits report');
ck($c::local_update_status($prepare,str_repeat('c',40),[])['state']==='SOURCE_CHANGED_NEW_REQUEST_REQUIRED','changed head never rebinds update intent');
$u=$c::local_update_status($prepare,$sha,[]);
ck($u['state']==='AWAITING_EXACT_BUILD'&&!$u['execution_dispatched']&&!$u['release_certified'],'local intent awaits exact build without dispatch');
$u=$c::local_update_status($prepare,$sha,['state'=>'VERIFIED_UNSIGNED_BUILD','source_commit'=>$sha]);
ck($u['state']==='AWAITING_TECHNICAL_QUALIFICATION'&&!$u['authorizing'],'unsigned build not qualified');
$refreshed=$c::selection_request($prepare,array_replace($next,['requested_at'=>300]),true);
ck($refreshed['target_commit']===$sha&&$refreshed['purpose']==='local_technical_review'&&$refreshed['requested_at']===300,'refresh preserves exact requested update target');
$other=$c::selection_request($prepare,array_replace($next,['reference'=>'fix/other']),true);
ck(!isset($other['target_commit']),'changed selection does not transfer update intent');

// Exercise only the private inventory observation in a disposable fixture.
// No signature or authorization is created, and no installer is invoked.
$base=sys_get_temp_dir().'/mad4b-inventory-phase-'.bin2hex(random_bytes(8));
define('WP_CONTENT_DIR',$base);
$plugin=$base.'/plugins/mad4b-site-control-plane';
mkdir($plugin,0700,true);
file_put_contents($plugin.'/main.php','fixture-v1');
try {
    $inventory=$c::current_site_inventory();
    ck(!is_wp_error($inventory),'disposable target inventory readable');
    $phase=new ReflectionMethod($c,'check_target_inventory');
    $phase->setAccessible(true);
    $out=['signed_source_binding_verified'=>true,'target_inventory_verified'=>false,
        'preflight_ready'=>false,'authorizing'=>false,'blockers'=>[]];
    $e=['target_inventory_sha256'=>$inventory['sha256'],'expires_at'=>time()+60];
    $valid=$phase->invoke(null,$out,$e,str_repeat('e',64));
    ck($valid['target_inventory_verified']&&!$valid['authorizing'],'exact target inventory observation remains nonauthorizing');
    $expired=$phase->invoke(null,$out,array_replace($e,['expires_at'=>time()-1]),str_repeat('e',64));
    ck($expired['target_inventory_verified']&&!$expired['preflight_ready']
       &&$expired['blockers']===['source_preflight_expired_during_inventory'],'expired source proof cannot become target admission');
    $source=new ReflectionMethod($c,'verify_source_binding');
    ck($source->isPrivate(),'source evidence verifier is not a caller admission surface');
    file_put_contents($plugin.'/main.php','fixture-v2');
    $drift=$phase->invoke(null,$out,$e,str_repeat('e',64));
    ck($drift['signed_source_binding_verified']&&!$drift['target_inventory_verified']&&!$drift['preflight_ready']
       && $drift['blockers']===['target_inventory_changed_after_preflight'],'target drift distinguished from source binding');
    $GLOBALS['fixture']=['contract'=>'mad4b.release-source-request.v1','type'=>'local_integration',
        'reference'=>'fix/fixture','site_uuid'=>'fixture','profile_digest'=>'fixture-profile'];
    $missing=$c::check($sha);
    ck(!$missing['preflight_ready']&&!$missing['signed_source_binding_verified']
       && !$missing['target_inventory_verified']&&$missing['blockers']===['signed_host_preflight_missing'],
       'missing source proof never becomes target admission');
} finally {
    unlink($plugin.'/main.php');rmdir($plugin);rmdir(dirname($plugin));rmdir($base);
}
