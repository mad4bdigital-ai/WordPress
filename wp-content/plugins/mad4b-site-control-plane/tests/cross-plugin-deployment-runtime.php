<?php
if (!defined('ABSPATH')) define('ABSPATH','/tmp/mad4b-test/');
class WP_Error {
    private $code;
    public function __construct($code,$message='') { $this->code=$code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error($x) { return $x instanceof WP_Error; }
$GLOBALS['environment']='staging';
$GLOBALS['wp_environment']='staging';
function wp_get_environment_type() { return $GLOBALS['wp_environment']; }
$GLOBALS['remote_calls']=0;
$GLOBALS['remote_result']=array('sha'=>str_repeat('a',40));
class MAD4B_SCP_Site_Profile {
    public static function origin_enrolled() { return true; }
    public static function current_environment() { return $GLOBALS['environment']; }
}
function get_plugins() { return array(); }
function wp_safe_remote_get($url,$opts) {
    ++$GLOBALS['remote_calls'];
    $GLOBALS['remote_url']=$url;
    if (0!==strpos($url,'https://api.github.com/repos/mad4bdigital-ai/WordPress/'))
        return new WP_Error('github_origin_unexpected');
    if (($opts['redirection']??-1)!==0 || ($opts['limit_response_size']??0)>65536)
        return new WP_Error('unsafe_http_options');
    // Model GitHub's large commit details response and WordPress's byte cap.
    $result=$GLOBALS['remote_result'];
    if (strpos($url,'/WordPress/commits/')!==false)
        $result['files']=array(array('patch'=>str_repeat('x',744828)));
    $body=json_encode($result);
    return array('code'=>200,'body'=>substr($body,0,$opts['limit_response_size']));
}
function wp_remote_retrieve_response_code($x) { return $x['code']; }
function wp_remote_retrieve_body($x) { return $x['body']; }
require_once dirname(__DIR__).'/includes/class-mad4b-scp-cross-plugin-deployment.php';
function check($yes,$reason) {
    if (!$yes) { fwrite(STDERR,"CROSS_PLUGIN_FAIL: ".$reason."\n"); exit(1); }
}
$cls='MAD4B_SCP_Cross_Plugin_Deployment';
$catalog=$cls::discover();
$registered=array();
foreach ($catalog['items'] as $record) {
    check(!isset($registered[$record['source_id']]),'duplicate source ID in discovery');
    $registered[$record['source_id']]=$record;
}
check($catalog['count']>=2 && $catalog['count']===count($registered)
    && !$catalog['mutation_performed'],'source registry inventory');
check($GLOBALS['remote_calls']===0,'passive discover triggers no GitHub request');
check($registered['etg-dynamic-filter-seo-bridge']['replacement_source_id']==='dynamic-filter-seo-bridge','legacy discovery retains canonical replacement identity');
check(isset($registered['etg-dynamic-filter-seo-bridge'])
    && isset($registered['dynamic-filter-seo-bridge']),'both legacy and neutral source visible');
foreach (array('etg-dynamic-filter-seo-bridge','dynamic-filter-seo-bridge') as $sourceId) {
    check($registered[$sourceId]['repository']==='mad4bdigital-ai/WordPress',
        'registered same-repository source missing: '.$sourceId);
    check($registered[$sourceId]['package_certification']==='pending'
        && $registered[$sourceId]['review_state']===($sourceId==='etg-dynamic-filter-seo-bridge'?'legacy_retirement_pending':'source_reviewed_artifact_pending'),
        'candidate must not promote package certification: '.$sourceId);
    check($registered[$sourceId]['installed']===false,'not-installed source detected: '.$sourceId);
}
check($registered['etg-dynamic-filter-seo-bridge']['plugin_file']
    !==$registered['dynamic-filter-seo-bridge']['plugin_file'],
    'legacy and neutral plugin files must remain distinct');
$sha=str_repeat('a',40);
foreach (array('mad4b-platform','mad4b-commerce','mad4b-age-occupancy-registry') as $native_id) {
    check(isset($registered[$native_id]),'native source missing: '.$native_id);
    check($registered[$native_id]['package_certification']==='pending' && $registered[$native_id]['review_state']==='source_reviewed_artifact_pending','native candidate promoted unexpectedly');
    foreach (array('staging','production') as $env) {
        $GLOBALS['environment']=$env; $GLOBALS['wp_environment']=$env;
        $p=$cls::plan(array('source_id'=>$native_id,'ref_type'=>'commit','reference'=>$sha));
        check(is_array($p) && !$p['eligible'] && empty($p['native_executor']) && !$p['mutation_performed'],'native candidate escaped review boundary: '.$env);
        check(in_array('exact_zip_artifact_not_certified',$p['blockers'],true) && in_array('exact_source_commit_not_certified',$p['blockers'],true),'native candidate lacks certificate gates');
        check(in_array('archive_not_exact_reviewed_candidate',$p['blockers'],true),'direct planner binds original candidate digest');
    }
}
$GLOBALS['environment']='staging'; $GLOBALS['wp_environment']='staging';

$input=array('source_id'=>'etg-dynamic-filter-seo-bridge','ref_type'=>'commit','reference'=>$sha);
check(is_wp_error($cls::selection(array('source_id'=>'unknown','ref_type'=>'commit','reference'=>$sha))),'unknown repository admitted');
check(is_wp_error($cls::selection(array_merge($input,array('reference'=>'HEAD')))),'mutable non-sha commit admitted');
check(is_wp_error($cls::selection(array_merge($input,array('ref_type'=>'branch','reference'=>'../escape')))),'branch traversal admitted');
check(is_wp_error($cls::selection(array_merge($input,array('ref_type'=>'branch','reference'=>'a//b')))),'double slash branch admitted');
$plan=$cls::plan($input);
check(is_array($plan) && $plan['operation']==='install' && $plan['resolved_sha']===$sha,
    'new plugin install planning missing');
check(!$plan['eligible'] && empty($plan['native_executor'])
    && in_array('exact_zip_artifact_not_certified',$plan['blockers'],true)
    && in_array('source_review_promotion_required',$plan['blockers'],true),
    'uncertified or unreviewed source offered as executable package');
check(in_array('native_package_planner_unavailable', $plan['blockers'], true),
    'Missing native Staging package planner must be a hard blocker' );
check(!$plan['mutation_performed'] && !$plan['wpcron_auto_execute'],
    'read-only planning claimed execution');
$neutral=array('source_id'=>'dynamic-filter-seo-bridge',
    'ref_type'=>'commit','reference'=>$sha);
$neutral_plan=$cls::plan($neutral);
check(is_array($neutral_plan) && $neutral_plan['operation']==='install'
    && $neutral_plan['plugin_file']==='dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php',
    'neutral source should be independently selectable');
check(!$neutral_plan['eligible'] && empty($neutral_plan['native_executor'])
    && in_array('source_review_promotion_required',$neutral_plan['blockers'],true)
    && in_array('exact_source_commit_not_certified',$neutral_plan['blockers'],true)
    && in_array('exact_zip_artifact_not_certified',$neutral_plan['blockers'],true),
    'neutral source bypassed exact artifact/reviewer gate');
check(!$neutral_plan['mutation_performed'] && !$neutral_plan['wpcron_auto_execute'],
    'neutral plan requested automatic mutation');
// The narrow Git object endpoint must avoid the full diff response while retaining the exact SHA fence.
check($GLOBALS['remote_url']==='https://api.github.com/repos/mad4bdigital-ai/WordPress/git/commits/'.$sha,
    'exact commit resolution requested the large commit details endpoint');
check($cls::resolve_sha($neutral)===$sha,'exact SHA did not survive bounded upstream response');
$GLOBALS['remote_result']=array('sha'=>str_repeat('b',40));
$mismatch=$cls::resolve_sha($neutral);
check(is_wp_error($mismatch) && $mismatch->get_error_code()==='cross_plugin_source_sha_unverified',
    'compact Git object lookup admitted a mismatched SHA');
$GLOBALS['remote_result']=array('sha'=>$sha,'message'=>str_repeat('x',70000));
$truncated=$cls::resolve_sha($neutral);
check(is_wp_error($truncated) && $truncated->get_error_code()==='cross_plugin_github_invalid_json',
    'truncated upstream JSON must remain fail-closed');
$GLOBALS['remote_result']=array('sha'=>$sha);

$GLOBALS['wp_environment']='production';
$env_mismatch=$cls::plan($input);
check(!$env_mismatch['eligible'] && empty($env_mismatch['native_executor'])
    && in_array('environment_not_registered_for_source',$env_mismatch['blockers'],true),
    'MCP planning trusted a Staging profile while WordPress reported Production');
$GLOBALS['environment']='production';
$prod=$cls::plan($input);
check(!$prod['eligible'] && in_array('production_package_executor_not_yet_certified',$prod['blockers'],true)
    && in_array('independent_production_promotion_attestation_required',$prod['blockers'],true),
    'Production applied Staging permissions');
$GLOBALS['environment']='staging';
$GLOBALS['wp_environment']='staging';
$pair=$cls::selection(array('source_id'=>'etg-dynamic-filter-seo-bridge',
    'ref_type'=>'branch_commit','reference'=>'feature/release@'.$sha));
check(is_array($pair),'valid branch+commit rejected');
$reply=array('status'=>'diverged','base_commit'=>array('sha'=>$sha),
    'merge_base_commit'=>array('sha'=>$sha),'head_commit'=>array('sha'=>str_repeat('b',40)));
check(is_wp_error($cls::verified_sha_from_response($pair,$reply)),'diverged commit accepted');
$reply['status']='ahead';
check($cls::verified_sha_from_response($pair,$reply)===$sha,'true ancestor was denied');
$reply['merge_base_commit']['sha']=str_repeat('b',40);
check(is_wp_error($cls::verified_sha_from_response($pair,$reply)),'wrong merge-base accepted');
check(is_wp_error($cls::selection(array('source_id'=>'etg-dynamic-filter-seo-bridge','ref_type'=>'pull_request','reference'=>'0'))),'invalid PR');
$request=$cls::onboarding_plan(array(
    'source_id'=>'external-demo', 'repository'=>'external-owner/another-plugin',
    'plugin_subdirectory'=>'plugin-directory', 'plugin_file'=>'plugin-directory/plugin.php',
    'provider_id'=>'external-demo'
));
check(is_array($request) && $request['state']==='NEEDS_SOURCE_REVIEW'
    && !$request['installation_authorized'] && !$request['production_authorized'],
    'unreviewed external plugin should be proposed, never installed');
check(is_wp_error($cls::onboarding_plan(array(
    'source_id'=>'bad', 'repository'=>'https://evil.example/file.zip',
    'plugin_subdirectory'=>'plugin-directory',
    'plugin_file'=>'plugin-directory/plugin.php'))), 'arbitrary package URL accepted');
check(is_wp_error($cls::onboarding_plan(array(
    'source_id'=>'bad', 'repository'=>'external-owner/good',
    'plugin_subdirectory'=>'../plugins',
    'plugin_file'=>'plugins/main.php'))), 'plugin traversal candidate accepted');
check(is_wp_error($cls::onboarding_plan(array(
    'source_id'=>'etg-dynamic-filter-seo-bridge',
    'repository'=>'external-owner/good',
    'plugin_subdirectory'=>'plugin-directory',
    'plugin_file'=>'plugin-directory/plugin.php'))), 'existing source overwritten by intake');
// Exercise the actual bundled package catalog, after the legacy no-provider
// fixtures above. Only the native planner is stubbed; no install is executed.
define('MAD4B_SCP_DIR',dirname(__DIR__).'/');
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-provider-contracts.php';
if (!class_exists('MAD4B_SCP_Plugin_Package',false)) {
    class MAD4B_SCP_Plugin_Package {
        public static $calls=0;
        public static $eligible=true;
        public static $drift=false;
        public static function plan($input) {
            self::$calls++;
            $row=MAD4B_SCP_Provider_Contracts::package_contract($input['provider_id']);
            return array('eligible'=>self::$eligible,'blockers'=>array('native_permission_denied'),
                'plugin_file'=>$row['plugin_file'],'target_version'=>$row['version'],
                'certified_archive_sha256'=>self::$drift?str_repeat('0',64):$row['archive_sha256'],
                'plan_sha256'=>str_repeat('e',64));
        }
    }
}
$cfg=json_decode(file_get_contents(MAD4B_SCP_DIR.'config/certified-providers.json'),true);
$all=$cls::sources(); $lifecycle='MAD4B_SCP_Cross_Plugin_Lifecycle';
$discovered=array_column($cls::discover()['items'],null,'source_id');
foreach($cfg['package_only_providers'] as $id=>$contract){
    $row=$all[$id]; $pin=$row['candidate_source_commit_sha'];
    check($discovered[$id]['package_certification']==='certified_package_only' && $discovered[$id]['source_registry_package_certification']==='pending','discovery distinguishes package-only evidence');
    $GLOBALS['environment']='staging'; $GLOBALS['wp_environment']='staging';
    $GLOBALS['remote_result']=array('sha'=>$pin);
    $bound=$lifecycle::package_only_binding($row);
    check($bound['artifact_sha256']===$contract['archive_sha256'] && $bound['authorizing']===false,'exact catalog binding');
    check($row['package_certification']==='pending' && $row['artifact_sha256']==='','historical record modified');
    $cert=$lifecycle::certification_plan(array('source_id'=>$id));
    check($cert['candidate_is_certified'] && $cert['certified_archive_sha256']===$contract['archive_sha256'] && !$cert['authorizing'],'catalog-backed certification projection');
    $staging=$lifecycle::staging_apply_plan(array('source_id'=>$id));
    if (!$staging["eligible_for_separate_owner_authorization"]) fwrite(STDERR,json_encode($staging).PHP_EOL);
    check($staging['eligible_for_separate_owner_authorization'] && !$staging['authorizing'] && $staging['owner_review_and_oauth_step_up_required'] && $staging['native_executor']==='mad4b/plugin-package-apply','catalog-backed staging planning');
    $req=array('source_id'=>$id,'ref_type'=>'commit','reference'=>$pin);
    $plan=$cls::plan($req);
    check($plan['eligible'] && $plan['artifact_sha256']===$contract['archive_sha256'] && !$plan['mutation_performed'],'direct planner exact binding');
    $before=MAD4B_SCP_Plugin_Package::$calls;
    $GLOBALS['remote_result']=array('sha'=>str_repeat('b',40));
    $wrong=$cls::plan(array_replace($req,array('reference'=>str_repeat('b',40))));
    check(!$wrong['eligible'] && MAD4B_SCP_Plugin_Package::$calls===$before,'wrong source reached native planner');
    $GLOBALS['remote_result']=array('sha'=>$pin);
    foreach(array('candidate_source_commit_sha'=>str_repeat('0',40),'candidate_archive_sha256'=>str_repeat('0',64),'candidate_artifact_version'=>'99.0.0','provider_id'=>'other','review_state'=>'unreviewed','artifact_sha256'=>str_repeat('0',64),'environments'=>array('production')) as $key=>$value)
        check(!$lifecycle::package_only_binding(array_replace($row,array($key=>$value))),'invalid source binding '.$key);
    MAD4B_SCP_Plugin_Package::$drift=true;
    check(!$cls::plan($req)['eligible'],'native digest drift ignored');
    MAD4B_SCP_Plugin_Package::$drift=false; MAD4B_SCP_Plugin_Package::$eligible=false;
    check(!$lifecycle::staging_apply_plan(array('source_id'=>$id))['eligible_for_separate_owner_authorization'],'native permission ignored');
    MAD4B_SCP_Plugin_Package::$eligible=true;
    $GLOBALS['environment']='production'; $GLOBALS['wp_environment']='production';
    $prod=$lifecycle::production_promotion_plan(array('source_id'=>$id));
    check(!$prod['eligible'] && !$prod['inherited_staging_authority'] && !$cls::plan($req)['eligible'],'production authority widened');
}
$GLOBALS['environment']='staging'; $GLOBALS['wp_environment']='staging';
echo "CROSS_PLUGIN_DEPLOYMENT: PASS\n";
