<?php
/** Hermetic, source-only tests. No database, network, or authority registration. */
define('ABSPATH', '/test/');
$GLOBALS['actions'] = array();
$GLOBALS['abilities'] = array();
function add_action($tag,$callback,$priority) {
    $GLOBALS['actions'][$tag][] = compact('callback','priority');
}
function wp_has_ability($name) {
    return isset($GLOBALS['abilities'][$name]);
}
function wp_register_ability($name,$args) {
    $GLOBALS['abilities'][$name] = $args;
}
function check($cond,$msg) {
    if(!$cond) {fwrite(STDERR, "FAIL {$msg}\n"); exit(1);}
    echo "PASS {$msg}\n";
}
require dirname(__DIR__, 3).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-company-code-release-readiness.php';
$class='MAD4B_SCP_Company_Code_Release_Readiness';
check(count($GLOBALS['actions']['wp_abilities_api_init'])===1,'registered read lifecycle boot hook');
$class::register_ability();
$row=$GLOBALS['abilities'][$class::ABILITY]??null;
check(is_array($row),'registered dedicated read ability');
check(($row['category']??'')==='mad4b-read','ability has read surface only');
check(($row['meta']['annotations']['readonly']??null)===true,'readonly metadata enforced');
check(($row['meta']['show_in_rest']??null)===false,'not public in REST');
check(($row['permission_callback']??null)===array('MAD4B_SCP_Policy','can_read'),'read permission is governed');
$input=$class::status(array());
check(($input['dispatch_ability_registered']??true)===false,'no unregistered dispatch claim');
check(($input['production_release_admitted']??true)===false &&
      ($input['broker_grant_verified']??true)===false &&
      ($input['end_to_end_complete']??true)===false,
      'no production or broker grant inferred');
check(($input['mutation_performed']??true)===false &&
      ($input['authority_created']??true)===false,'no mutation or authority');
$invalid=$class::status(array('authorize'=>true));
check(($invalid['input_valid']??true)===false &&
      ($invalid['production_release_admitted']??true)===false,
      'unexpected input cannot create authorization');
$GLOBALS['abilities'][$class::DISPATCH]=array();
$exists=$class::status(array());
check(($exists['dispatch_ability_registered']??false)===true &&
      ($exists['production_release_admitted']??true)===false &&
      ($exists['original_313_receipt_verified']??true)===false,
      'dispatch existence alone cannot claim live release authority');
check(count($GLOBALS['abilities'])===2,'readability test did not create dispatch');
$live=$exists['company_live_source_reconciliation']??array();
check($exists['source_of_truth']==='git_full_commit_sha','existing signed Git release contract unchanged');
check(($live['source_of_truth']??'')==='tours_dev_live_installed_control_plane' && ($live['source_canonical_origin']??'')==='https://tours.dev.mad4b.com','live source reconciliation described independently');
check($live['legacy_git_release_must_not_admit_this_source']===true && $live['source_git_release_used_for_company_reconciliation']===false,'Git evidence cannot admit live source');
check($live['authorizing']===false && $live['host_preflight_ready']===false && $live['live_source_remote_signed_proof_verified']===false,'no inferred live authority');
check($live['remote_target_runtime_compatibility_verified']===false,'no remote capability inferred');
check($live['company_specific_config_and_identity_must_be_preserved']===true,'company identity preserved');
$backup=$class::backup_compatibility(array('proc_open'=>false,'proc_close'=>false,'gzopen'=>true,'wp_file_api'=>true));
check($backup['process_spawn_available']===false && $backup['proc_open_required_for_native_plugin_backup']===false,'native backup does not require process spawn');
check($backup['wp_db_export_allowed_as_required_step']===false && $backup['can_continue_code_release']===false,'no invented backup or release readiness');
check($backup['plugin_files_backup_completed']===false && $backup['restore_readback_completed']===false,'rollback evidence remains unverified');
$missing=$class::backup_compatibility(array());
check($missing['reason']==='WORDPRESS_NATIVE_FILESYSTEM_NOT_AVAILABLE','missing local file API explicit');
foreach(array('REMOTE_EXECUTION_TOOL_POLICY_BLOCKED','WORDPRESS_PHP_PROCESS_FUNCTIONS_DISABLED','RELEASE_NATIVE_BACKUP_NOT_VERIFIED','ORIGINAL_SIGNED_COMPANY_GRANT_MISSING','LIVE_TOURSDEV_SOURCE_DIGEST_CHANGED','UNKNOWN') as $code){
 $r=$class::recovery_for_failure($code);
 check($r['same_payload_auto_retry_allowed']===false && $r['write_authorized_by_this_report']===false && $r['action_performed']===false && $r['unbounded_remote_command_allowed']===false,'non-authorizing recovery '.$code);
}
check($class::recovery_for_failure('UNKNOWN')['resolution']==='HOLD_FOR_OPERATOR_DIAGNOSIS','unknown failure holds');
echo "ALL_COMPANY_RELEASE_READINESS_TESTS_PASS\n";
