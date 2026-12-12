<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Post-update grant recovery coordinator. It does not mint an OAuth identity,
 * auto-enroll a new agent, bypass step-up, or accept client-supplied plans.
 * Reconciliation's existing audited rollback transaction remains the only
 * mutation path. Cron without live verified authority is explicitly DEFERRED.
 */
final class MAD4B_SCP_Post_Update_Approved_Grant_Recovery {
    const CONTRACT = 'mad4b.post-update-approved-grant-recovery.v1';
    /** Read-only verification of an already healthy binding and both grant inventories. */
    private static function verified_existing_authority( array $plan ) {
        if ( true !== ( $plan['eligible'] ?? null ) || array() !== ( $plan['blockers'] ?? null )
            || 'staging' !== ( $plan['environment'] ?? null )
            || true !== ( $plan['candidate_binding_match'] ?? null )
            || false !== ( $plan['breakglass_included'] ?? null )
            || false !== ( $plan['production_mutation'] ?? null )
            || array() !== ( $plan['expected_missing_abilities'] ?? null )
            || array() !== ( $plan['expected_missing_transport_abilities'] ?? null )
            || array() !== ( $plan['expected_stale_grant_ids'] ?? null )
            || ! class_exists( 'MAD4B_SCP_Staging_Write_Authority' )
            || ! method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'current_execution_readiness' ) ) return false;
        $live = MAD4B_SCP_Staging_Write_Authority::current_execution_readiness();
        return is_array( $live ) && true === ( $live['ready'] ?? null )
            && true === ( $live['candidate_binding_match'] ?? null )
            && true === ( $live['current_grant_snapshot_ready'] ?? null )
            && array() === ( $live['blockers'] ?? null );
    }

    /** Bounded diagnostic projection only; never carries an apply binding. */
    private static function continuity_summary( array $plan ) {
        $review = $plan['continuity_review'] ?? null;
        if ( ! is_array( $review )
            || 'mad4b.write-authority-continuity-review.v1' !== ( $review['contract'] ?? null )
            || true !== ( $review['read_only'] ?? null )
            || false !== ( $review['authorizing'] ?? null )
            || false !== ( $review['mutation_performed'] ?? null )
            || false !== ( $review['partial_apply_authorized'] ?? null )
            || ! is_bool( $review['candidate_binding_match'] ?? null ) ) return null;
        $fields = array(
            'reviewed_missing_count' => 'reviewed_missing_pairs',
            'unreviewed_missing_count' => 'unreviewed_missing_pairs',
            'provider_conflict_count' => 'provider_conflicts',
            'retirement_review_count' => 'reviewed_retirement_candidates',
            'other_blocker_count' => 'other_blockers',
        );
        $summary = array( 'contract' => 'mad4b.post-update-continuity-summary.v1',
            'read_only' => true, 'authorizing' => false,
            'mutation_performed' => false, 'partial_apply_authorized' => false,
            'candidate_binding_match' => $review['candidate_binding_match'] );
        foreach ( $fields as $field => $source ) {
            if ( ! is_array( $review[$source] ?? null ) ) return null;
            $summary[$field] = count( $review[$source] );
        }
        $summary['next_action'] = $summary['other_blocker_count'] || $summary['provider_conflict_count']
            ? 'resolve_existing_policy_blockers'
            : ( $summary['unreviewed_missing_count'] ? 'review_unapproved_capabilities_separately'
                : 'obtain_fresh_exact_owner_review' );
        return $summary;
    }

    /** Preserve the authenticated read worklist even when repair is deferred. */
    private static function observe_continuity( array $response ) {
        if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan' )
            || ! method_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan', 'can_plan' )
            || true !== MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::can_plan() ) return $response;
        $plan = MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::plan();
        if ( ! is_array( $plan ) || 'staging' !== ( $plan['environment'] ?? null ) ) return $response;
        $summary = self::continuity_summary( $plan );
        if ( null !== $summary ) $response['continuity_summary'] = $summary;
        return $response;
    }

    public static function attempt() {
        $response = array(
            'contract' => self::CONTRACT,
            'state' => 'DEFER',
            'reason' => 'not_checked',
            'mutation_performed' => false,
            'production_allowed' => false,
        );
        if ( ! class_exists( 'MAD4B_SCP_Environment_Convergence_Policy' ) )
            require_once __DIR__ . '/class-mad4b-scp-environment-convergence-policy.php';
        $policy = MAD4B_SCP_Environment_Convergence_Policy::current();
        if ( empty( $policy['auto_convergence_eligible'] ) || 'staging' !== ( $policy['environment'] ?? '' ) ) {
            $response['state'] = 'BLOCKED';
            $response['reason'] = 'trusted_staging_profile_required';
            return $response;
        }
        if ( ! class_exists( 'MAD4B_SCP_Post_Update_Continuation' )
            || ! method_exists( 'MAD4B_SCP_Post_Update_Continuation', 'approved_grant_baseline' )
            || empty( MAD4B_SCP_Post_Update_Continuation::approved_grant_baseline() ) ) {
            // A historical recovery permit is necessary for a repair, not for
            // reporting an independently verified healthy current authority.
            // Use the exact read planner's own admission, never the write path.
            if ( class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan' )
                && method_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan', 'can_plan' )
                && true === MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::can_plan() ) {
                $observation = MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::plan();
                if ( is_array( $observation ) && self::verified_existing_authority( $observation ) ) {
                    $response['state'] = 'NO_OP';
                    $response['reason'] = 'existing_authority_verified_without_reconciliation';
                    $response['result'] = array( 'candidate_rebound' => false );
                    return $response;
                }
                if ( is_array( $observation ) && 'staging' === ( $observation['environment'] ?? null ) ) {
                    $summary = self::continuity_summary( $observation );
                    if ( null !== $summary ) $response['continuity_summary'] = $summary;
                }
            }
            $response['reason'] = 'sealed_previous_baseline_or_permit_required';
            return $response;
        }
        if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
            || ! class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan' ) ) {
            $response['reason'] = 'grant_reconciliation_unavailable';
            return $response;
        }
        // A scheduled Cron never borrows the owner OAuth authority from an
        // earlier HTTP request. Defer and let a verified request resume.
        $access = MAD4B_SCP_Staging_Write_Grant_Reconciliation::can_execute();
        if ( is_wp_error( $access ) || ! $access ) {
            $response['reason'] = 'verified_oauth_step_up_required';
            return self::observe_continuity( $response );
        }
        $plan = MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::plan();
        if ( is_wp_error( $plan ) || ! is_array( $plan ) || empty( $plan['eligible'] ) || ! empty( $plan['blockers'] )
            || empty( $plan['write_binding'] ) || ! is_array( $plan['write_binding'] ) ) {
            $response['state'] = 'BLOCKED';
            $response['reason'] = 'exact_plan_not_eligible';
            if ( is_array( $plan ) ) {
                $summary = self::continuity_summary( $plan );
                if ( null !== $summary ) $response['continuity_summary'] = $summary;
            }
            return $response;
        }
        $input = $plan['write_binding'];
        if ( ! empty( $input['expected_stale_grant_ids'] ) ) {
            $response['state'] = 'BLOCKED';
            $response['reason'] = 'stale_grants_require_review';
            $summary = self::continuity_summary( $plan );
            if ( null !== $summary ) $response['continuity_summary'] = $summary;
            return $response;
        }
        if ( self::verified_existing_authority( $plan ) ) {
            $response['state'] = 'NO_OP';
            $response['reason'] = 'existing_authority_verified_without_reconciliation';
            $response['result'] = array( 'candidate_rebound' => false );
            return $response;
        }
        unset( $input['confirmation'] );
        $input['nonproduction_approved_auto'] = true;
        $result = MAD4B_SCP_Staging_Write_Grant_Reconciliation::reconcile( $input );
        if ( is_wp_error( $result ) ) {
            $response['state'] = 'BLOCKED';
            $response['reason'] = sanitize_key( (string) $result->get_error_code() );
            return $response;
        }
        // A successful transport return alone is not a committed recovery.
        // Do not advertise completion on a partial or malformed readback.
        if ( ! is_array( $result )
            || ! in_array( $result['state'] ?? '', array( 'candidate_rebound', 'reconciled', 'already_bound' ), true )
            || true !== ( $result['runtime_reconciled'] ?? null )
            || true !== ( $result['authority_ready'] ?? null )
            || true !== ( $result['effective'] ?? null )
            || true !== ( $result['candidate_binding_match'] ?? null )
            || true !== ( $result['transport_grant_ready'] ?? null )
            || true !== ( $result['candidate_binding_audit_recorded'] ?? null )
            || ( 'already_bound' !== ( $result['state'] ?? '' ) ) !== ( $result['mutation_performed'] ?? null )
            || false !== ( $result['production_mutation'] ?? null )
            || false !== ( $result['breakglass_included'] ?? null ) ) {
            $response['state'] = 'BLOCKED';
            $response['reason'] = 'reconciliation_result_not_verified';
            $response['mutation_performed'] = null; // uncertain outcome; inspect, never blindly replay.
            return $response;
        }
        $response['state'] = 'already_bound' === $result['state'] ? 'NO_OP' : 'COMPLETED';
        $response['reason'] = 'NO_OP' === $response['state'] ? 'existing_authority_verified' : 'verified_audited_reconciliation';
        $response['mutation_performed'] = $result['mutation_performed'];
        $response['result'] = array( 'candidate_rebound' => ! empty( $result['candidate_rebound_without_grant_changes'] ) );
        return $response;
    }
}
