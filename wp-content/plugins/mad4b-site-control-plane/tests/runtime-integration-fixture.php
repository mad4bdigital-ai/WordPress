<?php
/** Shared fixture admission for the original runtime integration test suite.
 * No provisioning, permissions changes or production authority.
 */
function mad4b_runtime_integration_fixture_error(array $fixture): string {
    if (!in_array($fixture['phase'] ?? null, ['baseline', 'reversible'], true)) return 'unknown_test_phase';
    if (($fixture['marker'] ?? null) !== 'mad4b-ci-disposable-v1') return 'explicit_disposable_fixture_required';
    if (($fixture['wp_cli'] ?? null) !== true || ($fixture['environment'] ?? null) !== 'staging') return 'isolated_staging_cli_required';
    if (($fixture['home'] ?? null) !== 'http://mad4b-runtime.test' || ($fixture['siteurl'] ?? null) !== 'http://mad4b-runtime.test') return 'fixture_origin_mismatch';
    if (($fixture['db_name'] ?? null) !== 'wordpress' || ($fixture['multisite'] ?? null) !== false) return 'fixture_database_identity_mismatch';
    if (($fixture['username'] ?? null) !== 'mad4b-ci-admin' || ($fixture['admin'] ?? null) !== true) return 'fixture_user_mismatch';
    if (($fixture['profile_configured'] ?? null) !== false) return 'existing_site_profile_not_disposable';
    if (($fixture['installed_test_tree_match'] ?? null) !== true) return 'installed_test_source_mismatch';
    return '';
}
