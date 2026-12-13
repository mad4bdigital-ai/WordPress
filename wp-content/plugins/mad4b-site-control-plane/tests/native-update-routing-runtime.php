<?php
/** Pure route guidance; does not call WordPress, approvals or the installer. */
define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-self-update.php';
function route_check( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
$ready = array( 'staging_exact' => true, 'write_authority_ready' => true,
    'write_dispatch_mounted' => true, 'native_admin_mounted' => true,
    'native_direct_mounted' => false, 'bootstrap_direct_mounted' => true,
    'candidate_drift_eligible' => true );
$guide = static function ( $signals ) { return MAD4B_SCP_Self_Update::native_execution_guidance_from_signals( $signals ); };
$normal = $guide( $ready );
route_check( 'mad4b/control-plane-native-apply' === $normal['apply_ability']
    && 'mad4b/write-execute' === $normal['dispatch_tool']
    && $normal['bootstrap_must_not_replace_normal_apply'], 'effective Write chose Bootstrap or required an absent direct tool' );
route_check( ! $normal['host_tool_visibility_verified'] && ! $normal['route_is_authority']
    && ! $normal['automatic_execution_allowed'] && $normal['original_approval_required']
    && ! $normal['included_in_plan_sha256'], 'guidance claimed execution authority or poisoned the package plan hash' );
$identity_block = $guide( array_replace( $ready, array( 'oauth_planner_observation' => array(
    'state' => 'blocked', 'blocker' => 'mad4b_planner_delegated_agent_mismatch', 'authorizing' => false, 'mutation_performed' => false ) ) ) );
route_check( 'oauth_planner_identity_blocked' === $identity_block['state']
    && $identity_block['normal_write_authority_ready'] && '' === $identity_block['apply_ability']
    && '' === $identity_block['dispatch_tool'] && $identity_block['original_approval_required']
    && ! $identity_block['authorizing'] && ! $identity_block['automatic_execution_allowed'],
    'stored authority concealed the current OAuth planner denial or suggested another route' );
route_check( 'not_observed' === $normal['oauth_planner_observation']['state'],
    'absent initiator evidence was treated as verified' );
$identity_pass = $guide( array_replace( $ready, array( 'oauth_planner_observation' => array( 'state' => 'predicate_passed', 'authorizing' => false ) ) ) );
route_check( 'normal_governed_dispatch_preparation_required' === $identity_pass['state']
    && $identity_pass['original_approval_required'] && ! $identity_pass['authorizing'], 'predicate pass became approval' );
$missing = $guide( array_replace( $ready, array( 'write_dispatch_mounted' => false ) ) );
route_check( '' === $missing['dispatch_tool'] && 'normal_apply_transport_unavailable' === $missing['state']
    && 'mad4b-runtime-components' === $missing['local_admin_handoff']['page']
    && $missing['local_admin_handoff']['requires_fresh_plan_and_nonce'], 'missing normal transport fell back to Bootstrap' );
$direct = $guide( array_replace( $ready, array( 'write_dispatch_mounted' => false, 'native_direct_mounted' => true ) ) );
route_check( 'mad4b/control-plane-native-apply' === $direct['dispatch_tool']
    && ! $direct['host_tool_visibility_verified'], 'server projection was treated as proof of host visibility' );
$drift = $guide( array_replace( $ready, array( 'write_authority_ready' => false ) ) );
route_check( MAD4B_SCP_Self_Update::BOOTSTRAP_APPLY_ABILITY === $drift['apply_ability'], 'reviewed candidate drift lost its separate route' );
$unclean = $guide( array_replace( $ready, array( 'write_authority_ready' => false, 'candidate_drift_eligible' => false ) ) );
route_check( '' === $unclean['apply_ability'], 'unclean authority gained a bootstrap suggestion' );
$unknown = $guide( array_replace( $ready, array( 'write_authority_ready' => null ) ) );
route_check( '' === $unknown['apply_ability'], 'unknown authority was treated as a bootstrap candidate' );
$foreign = $guide( array_replace( $ready, array( 'staging_exact' => false ) ) );
route_check( '' === $foreign['apply_ability'] && 'environment_or_origin_not_exact' === $foreign['state'], 'foreign origin or Production selected a Staging route' );

route_check( 'authority_not_observed' === $unknown['state']
    && '' === $unknown['dispatch_tool'] && ! $unknown['authorizing'], 'unknown authority falsely claimed reconciliation or execution' );
$observe = static function ( $source, $relation, $maintenance, $continuation, $guidance, $blockers = array() ) {
    return MAD4B_SCP_Self_Update::package_lifecycle_preflight_from_signals( $source, $relation, $maintenance, $continuation, $guidance, $blockers );
};
$source = array( 'preflight_ready' => true, 'blockers' => array() );
$available = array( 'safe_to_acquire' => true, 'classification' => 'available' );
$blocked = $observe( $source, 'target_ahead', $available,
    array( 'blocked' => true, 'blocker' => 'prior_authority_drift', 'current_authority_ready' => false,
        'current_authority_blockers' => array( 'exact_write_grants_missing' ) ), $unclean );
route_check( 'source_preflight_passed' === $blocked['package_source']['state']
    && 'blocked' === $blocked['continuation']['state']
    && 'prior_authority_drift' === $blocked['continuation']['blocker']
    && array( 'exact_write_grants_missing' ) === $blocked['continuation']['authority_blockers']
    && ! $blocked['execution']['authorization_verified'], 'source readiness concealed authority drift or granted authorization' );
$unobserved = $observe( $source, 'target_ahead', array(),
    array( 'blocked' => false, 'required' => true, 'current_authority_ready' => null ), $unknown );
route_check( 'not_observed' === $unobserved['continuation']['state']
    && 'not_observed' === $unobserved['maintenance']['state'], 'missing evidence became a readiness claim' );
$no_continuation = $observe( $source, 'same', $available, array( 'blocked' => false, 'required' => false ), $unknown );
route_check( 'not_required' === $no_continuation['continuation']['state']
    && $no_continuation['package_source']['installed_readback_recommended']
    && ! $no_continuation['package_source']['archive_verification_performed']
    && ! $no_continuation['included_in_plan_sha256'], 'same source triggered reinstall or claimed archive verification' );
$bad = $observe( array( 'preflight_ready' => false, 'blockers' => array( 'official_release_source_required' ) ),
    'unknown', array( 'safe_to_acquire' => false, 'classification' => 'fence_conflict' ),
    array(), $missing, array( 'official_release_source_required' ) );
route_check( 'blocked' === $bad['package_source']['state'] && 'blocked' === $bad['maintenance']['state']
    && array( 'official_release_source_required' ) === $bad['execution']['plan_blockers']
    && ! $bad['maintenance']['lease_acquired'] && ! $bad['authorizing']
    && ! $bad['execution']['automatic_execution_allowed'] && ! $bad['mutation_performed']
    && 'not_observed' === $bad['runtime_acceptance']['state'], 'diagnostic masked a source or fence blocker' );
// Synthetic current-request observations; no WordPress database or ticket mutation.
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function user_can( $user, $cap ) { return $cap === 'manage_options' && $user->admin; }
class MAD4B_SCP_Identity_Context {
    public static $principal;
    public static function current() { return self::$principal; }
}
class MAD4B_SCP_Delegation_Mode {
    public static $user;
    public static function authenticated_user( $principal ) { return self::$user; }
}
class MAD4B_SCP_Agent_Registry {
    public static $agent;
    public static $grant;
    public static function resolve_agent( $principal ) { return self::$agent; }
    public static function exact_grant( $id, $server, $ability, $provider ) {
        route_check( 2 === $id && 'mad4b-write' === $server && 'mad4b/approval-plan' === $ability && 'core' === $provider, 'grant lookup drift' );
        return self::$grant;
    }
}
function absint( $v ) { return abs( (int) $v ); }
class MAD4B_SCP_Environment {
    public static $environment = 'staging';
    public static function effective() { return self::$environment; }
}
class MAD4B_SCP_Policy {
    public static $connect = true;
    public static function can_connect_user( $id ) { return self::$connect; }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-staging-write-authority.php';
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-staging-write-planning-guard.php';
$check = static function ( $state, $blocker ) {
    $result = MAD4B_SCP_Staging_Write_Planning_Guard::oauth_initiator_observation();
    route_check( $state === $result['state'] && $blocker === $result['blocker']
        && MAD4B_SCP_Environment::$environment === $result['environment']
        && ! $result['authorizing'] && ! $result['mutation_performed'], 'OAuth observation mismatch: ' . $blocker );
};
$check( 'not_observed', '' );
MAD4B_SCP_Identity_Context::$principal = array( 'subject_type' => 'oauth', 'auth_method' => 'oauth2_bearer' );
MAD4B_SCP_Delegation_Mode::$user = (object) array( 'ID' => 1, 'admin' => true );
MAD4B_SCP_Agent_Registry::$agent = array( 'id' => '2', 'slug' => 'chatgpt-governed-write', 'wp_user_id' => 1, 'status' => 'enabled', 'environment' => 'staging' );
MAD4B_SCP_Agent_Registry::$grant = array( 'effect' => 'allow' );
$check( 'blocked', 'mad4b_planner_delegated_agent_mismatch' );
MAD4B_SCP_Agent_Registry::$agent['slug'] = 'mad4b-delegated-user-1';
$check( 'predicate_passed', '' );
MAD4B_SCP_Agent_Registry::$agent['wp_user_id'] = 9;
$check( 'blocked', 'mad4b_planner_delegated_agent_mismatch' );
MAD4B_SCP_Agent_Registry::$agent['wp_user_id'] = 1;
MAD4B_SCP_Agent_Registry::$agent['status'] = 'disabled';
$check( 'blocked', 'mad4b_planner_delegated_agent_mismatch' );
MAD4B_SCP_Agent_Registry::$agent['status'] = 'enabled';
MAD4B_SCP_Agent_Registry::$grant = new WP_Error( 'mad4b_nhi_grant_denied' );
$check( 'blocked', 'mad4b_nhi_grant_denied' );
MAD4B_SCP_Agent_Registry::$grant = array( 'effect' => 'allow' );
MAD4B_SCP_Delegation_Mode::$user->admin = false;
$check( 'blocked', 'mad4b_planner_initiator_not_admin' );
MAD4B_SCP_Delegation_Mode::$user->admin = true;
MAD4B_SCP_Identity_Context::$principal['auth_method'] = 'unverified';
$check( 'blocked', 'mad4b_planner_initiator_unverified' );
// Exercise the real exact delegated-agent predicate in every standard WordPress
// environment. Matching environment is necessary, never sufficient for approval.
MAD4B_SCP_Identity_Context::$principal['auth_method'] = 'oauth2_bearer';
foreach ( array( 'local', 'development', 'staging', 'production' ) as $environment ) {
    MAD4B_SCP_Environment::$environment = $environment;
    MAD4B_SCP_Agent_Registry::$agent['environment'] = $environment;
    MAD4B_SCP_Agent_Registry::$grant = array( 'effect' => 'allow' );
    $check( 'predicate_passed', '' );
    $scope = MAD4B_SCP_Staging_Write_Planning_Guard::status();
    route_check( $environment === $scope['environment']
        && 'effective_site_environment' === $scope['normal_write_environment_policy']
        && $scope['normal_write_requires_current_environment_authority']
        && 'staging' === $scope['developer_target_environment']
        && ! $scope['auto_approves'], 'environment scope overclaimed authority' );
    MAD4B_SCP_Agent_Registry::$agent['environment'] = 'production' === $environment ? 'staging' : 'production';
    $check( 'blocked', 'mad4b_planner_delegated_agent_mismatch' );
    MAD4B_SCP_Agent_Registry::$agent['environment'] = $environment;
    MAD4B_SCP_Agent_Registry::$grant = new WP_Error( 'mad4b_nhi_grant_denied' );
    $check( 'blocked', 'mad4b_nhi_grant_denied' );
    MAD4B_SCP_Agent_Registry::$grant = array( 'effect' => 'allow' );
    MAD4B_SCP_Policy::$connect = false;
    $check( 'blocked', 'mad4b_planner_delegated_agent_mismatch' );
    MAD4B_SCP_Policy::$connect = true;
}
echo "OAUTH_PLANNER_ENVIRONMENT_PARITY_PASS 4 environments; matching identity, cross-environment denial, grant denial, policy denial\n";
echo "NATIVE_UPDATE_ROUTING_PASS\n";
