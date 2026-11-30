<?php
/**
 * Read-only Company Code Release discovery and admission gaps.
 *
 * No target filesystem access, broker calls, signatures, grants, or mutation.
 * Presence of the source code or this ability is NOT permission to deploy.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Company_Code_Release_Readiness {
    const CONTRACT = 'mad4b.company-code-release.readiness.v1';
    const ABILITY  = 'mad4b/company-code-release-readiness';
    const DISPATCH = 'mad4b/company-code-release-dispatch';

    const LIVE_SOURCE_ORIGIN = 'https://tours.dev.mad4b.com';
    const LIVE_SOURCE_POLICY = 'mad4b.company-live-source-remote-release-preflight.v2';

    /**
     * Host capability selection; never use wp db export or an interactive
     * operating-system child process as a prerequisite for a code-only
     * Control Plane file snapshot. This is a LOCAL PHP runtime observation,
     * not a remote target check or an authorization receipt.
     *
     * Injectable signals permit isolated, deterministic contract tests.
     */
    public static function backup_compatibility($signals = null): array {
        $signals = is_array($signals) ? $signals : array(
            'proc_open' => function_exists('proc_open'),
            'proc_close' => function_exists('proc_close'),
            'gzopen' => function_exists('gzopen'),
            'wp_file_api' => defined('ABSPATH') &&
                is_readable(ABSPATH . 'wp-admin/includes/file.php'),
        );
        $spawn = ($signals['proc_open'] ?? false) === true &&
            ($signals['proc_close'] ?? false) === true;
        $files = ($signals['wp_file_api'] ?? false) === true;
        $compress = ($signals['gzopen'] ?? false) === true;
        return array(
            'contract' => 'mad4b.company-code-release.backup-compatibility.v1',
            'observed_runtime' => 'local_wordpress_only',
            'process_spawn_available' => $spawn,
            'proc_open_required_for_native_plugin_backup' => false,
            'preferred_plugin_file_backup' => 'wordpress_filesystem_copy_dir',
            'native_wp_file_api_present' => $files,
            'php_native_options_snapshot_capability' => $compress,
            'wp_db_export_allowed_as_required_step' => false,
            'plugin_files_backup_completed' => false,
            'options_snapshot_completed' => false,
            'restore_readback_completed' => false,
            'can_continue_code_release' => false,
            'reason' => $files
                ? 'BACKUP_AND_SIGNED_RESTORE_READBACK_NOT_YET_PROVEN'
                : 'WORDPRESS_NATIVE_FILESYSTEM_NOT_AVAILABLE',
            'next_action' => $compress
                ? 'USE_ORIGINAL_NATIVE_PLUGIN_COPY_AND_VERIFIABLE_PHP_OPTIONS_SNAPSHOT_IF_NEEDED'
                : 'HOLD_UNTIL_ORIGINAL_NATIVE_PLUGIN_BACKUP_AND_DB_ROLLBACK_ARE_PROVEN',
        );
    }

    /** Stable failure taxonomy. No policy block may be auto-retried. */
    public static function recovery_for_failure($error_code): array {
        $known = array(
            'REMOTE_EXECUTION_TOOL_POLICY_BLOCKED' => array(
                'classification' => 'external_tool_policy',
                'resolution' => 'REQUIRE_APPROVED_ORIGINAL_STRUCTURED_BROKER_RELEASE',
            ),
            'WORDPRESS_PHP_PROCESS_FUNCTIONS_DISABLED' => array(
                'classification' => 'hosting_runtime_compatibility',
                'resolution' => 'USE_ORIGINAL_NATIVE_WORDPRESS_FILE_BACKUP_NO_PROC_OPEN',
            ),
            'RELEASE_NATIVE_BACKUP_NOT_VERIFIED' => array(
                'classification' => 'rollback_precondition',
                'resolution' => 'HOLD_UNTIL_NATIVE_BACKUP_AND_RESTORE_READBACK',
            ),
            'ORIGINAL_SIGNED_COMPANY_GRANT_MISSING' => array(
                'classification' => 'authorization',
                'resolution' => 'HOLD_UNTIL_FIRSTPARTY_EXACT_SIGNED_BROKER_GRANT',
            ),
            'LIVE_TOURSDEV_SOURCE_DIGEST_CHANGED' => array(
                'classification' => 'source_integrity',
                'resolution' => 'REPLAN_FROM_CURRENT_TOURSDEV_LIVE_SOURCE',
            ),
        );
        $code = is_string($error_code) ? $error_code : '';
        $row = isset($known[$code]) ? $known[$code] : array(
            'classification' => 'unclassified',
            'resolution' => 'HOLD_FOR_OPERATOR_DIAGNOSIS',
        );
        return array(
            'contract' => 'mad4b.company-code-release.failure-recovery.v1',
            'error_code' => $code,
            'classification' => $row['classification'],
            'resolution' => $row['resolution'],
            'same_payload_auto_retry_allowed' => false,
            'unbounded_remote_command_allowed' => false,
            'ssh_host_key_substitutes_for_owner_signature' => false,
            'write_authorized_by_this_report' => false,
            'action_performed' => false,
        );
    }

    public static function boot(): void {
        add_action('wp_abilities_api_init', array(__CLASS__, 'register_ability'), 34);
    }

    public static function register_ability(): void {
        if (!function_exists('wp_register_ability') ||
            (function_exists('wp_has_ability') && wp_has_ability(self::ABILITY))) return;

        wp_register_ability(self::ABILITY, array(
            'label' => 'Company Code Release Readiness',
            'description' => 'Read-only lifecycle admission guidance for a Git-pinned company release. Does not perform or authorize code deployment.',
            'category' => 'mad4b-read',
            'execute_callback' => array(__CLASS__, 'status'),
            'permission_callback' => array('MAD4B_SCP_Policy', 'can_read'),
            'input_schema' => array(
                'type' => 'object',
                'properties' => array(),
                'additionalProperties' => false,
            ),
            'output_schema' => array('type' => 'object', 'additionalProperties' => true),
            'meta' => array(
                'public' => false, 'show_in_rest' => false,
                'mcp' => array('public' => false, 'type' => 'tool', 'surface' => 'read'),
                'annotations' => array('readonly' => true, 'destructive' => false, 'idempotent' => true),
            ),
        ));
    }

    public static function status($input = array()): array {
        $invalid = !is_array($input) || count($input) !== 0;
        $registered = function_exists('wp_has_ability') &&
            wp_has_ability(self::DISPATCH);

        // Local WP metadata cannot independently verify original host authority,
        // source git SHA, target file digests, broker signatures or 313 receipts.
        // The external native operator must establish these with exact binding.
        return array(
            'contract' => self::CONTRACT,
            'operation_id' => 'company_code_release',
            'source_of_truth' => 'git_full_commit_sha',
            // The existing signed Git release and live-source reconciliation
            // are distinct evidence lanes. This projection admits neither.
            'company_live_source_reconciliation' => array(
                'source_of_truth' => 'tours_dev_live_installed_control_plane',
                'source_policy_contract' => self::LIVE_SOURCE_POLICY,
                'source_canonical_origin' => self::LIVE_SOURCE_ORIGIN,
                'source_git_release_used_for_company_reconciliation' => false,
                'live_source_remote_signed_proof_verified' => false,
                'legacy_git_release_must_not_admit_this_source' => true,
                'remote_target_runtime_compatibility_verified' => false,
                'company_specific_config_and_identity_must_be_preserved' => true,
                'host_preflight_ready' => false,
                'read_only' => true,
                'authorizing' => false,
            ),
            'local_php_backup_compatibility' => self::backup_compatibility(),
            'recovery_examples' => array(
                self::recovery_for_failure('REMOTE_EXECUTION_TOOL_POLICY_BLOCKED'),
                self::recovery_for_failure('WORDPRESS_PHP_PROCESS_FUNCTIONS_DISABLED'),
            ),
            'dispatch_ability' => self::DISPATCH,
            'dispatch_ability_registered' => (bool) $registered,
            'host_exact_target_verified' => false,
            'broker_grant_verified' => false,
            'production_release_admitted' => false,
            'original_313_receipt_verified' => false,
            'end_to_end_complete' => false,
            'input_valid' => ! $invalid,
            'read_only' => true,
            'mutation_performed' => false,
            'authority_created' => false,
            'next_actions' => $invalid ? array('provide_empty_input_object') : array(
                $registered ? 'verify_native_host_release_binding' :
                    'register_original_broker_dispatch_ability',
                'verify_exact_git_plan_and_target_preimage',
                'obtain_independently_signed_exact_scope_broker_grant',
                'execute_native_rollback_capable_release',
                'verify_original_broker_313_receipt',
            ),
        );
    }
}

MAD4B_SCP_Company_Code_Release_Readiness::boot();
