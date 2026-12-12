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
echo "NATIVE_UPDATE_ROUTING_PASS\n";
