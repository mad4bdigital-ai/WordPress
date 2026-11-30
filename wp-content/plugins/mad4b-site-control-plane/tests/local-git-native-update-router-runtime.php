<?php
/** The original native-plan/update WordPress Ability must not fetch GitHub on Staging. */
define('ABSPATH', __DIR__);
function wp_json_encode($v){return json_encode($v);}
function sanitize_text_field($v){return (string)$v;}
function wp_get_environment_type(){return ($GLOBALS['profile_override']??false)?'production':'staging';}
class MAD4B_SCP_Site_Profile {
 static function environment_resolution(){return ['effective_environment'=>'staging','profile_environment_authoritative'=>true,'wordpress_profile_mismatch'=>false];}
}
function wp_safe_remote_get(){throw new Exception('NETWORK_REQUEST_TO_GITHUB_DENIED');}
class WP_Error {private $code;function __construct($c,$m){$this->code=$c;}function get_error_code(){return $this->code;}}
function check($v,$why){if(!$v){fwrite(STDERR,$why."\n");exit(1);}}
require dirname(__DIR__).'/includes/class-mad4b-scp-self-update.php';
$plan=MAD4B_SCP_Self_Update::native_plan(array('reason'=>'Use pinned local source'));
check('host_pinned_local_git'===$plan['channel'],'native plan still points to GitHub');
check('control_plane_host_local_git'===$plan['route'],'native plan not routed to Host');
check(!$plan['eligible']&&!$plan['production_allowed']&&!$plan['authorizing'],'plan grants unwanted authority');
check(!$plan['github_fallback_automatic']&&!$plan['remote_git_required'],'unexpected GitHub fallback');
check(''===$plan['fixed_manifest_url']&&''===$plan['fixed_pointer_url'],'legacy release pointer retained');
check(in_array('independent_original313_release_certificate_required',$plan['blockers'],true),'Host signature requirement missing');
$deny=MAD4B_SCP_Self_Update::native_apply(array('expected_plan_sha256'=>$plan['plan_sha256']));
check($deny instanceof WP_Error && $deny->get_error_code()==='mad4b_self_update_original_host_release_required','native apply did not deny direct installation');
check(MAD4B_SCP_Self_Update::can_native_apply() instanceof WP_Error,'permission preflight not blocked');
check(MAD4B_SCP_Self_Update::can_bootstrap_native_apply() instanceof WP_Error,'bootstrap permission preflight not blocked');
check($plan['host_operation_id']==='host.source.release' && $plan['host_route_is_external'],'external host identity missing');
check(!in_array('owner_original305_device_intent_required',$plan['blockers'],true),'retired device-specific prerequisite restored');
$GLOBALS['profile_override']=true;
check(MAD4B_SCP_Self_Update::native_plan([])['channel']==='host_pinned_local_git','exact profile override did not route locally');
echo "PASS: Staging native update is routed to pinned local Host Git; legacy GitHub pull denied, independent Host signer required\n";
