<?php
/**
 * Read-only ownership registry for legacy mu-plugins belonging to MAD4B Company Management.
 * Mirrors ops/mu-plugins-reclassification-v1/manifest.json without mutating runtime hooks
 * or bypassing existing site-profile, capability, or release gates.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Company_MU_Ownership_Registry')) {
    final class MAD4B_Company_MU_Ownership_Registry {
        public const CONTRACT = 'mad4b.company-mu-ownership-registry.v1';
        public const PACKAGE = 'mad4b-company-portfolio-manager';

        public const OWNED_MU_FILES = [
            '020-mad4b-company-country-operating-scope-v1.php' => 'central_operating_scope',
            '321-mad4b-central-preferred-route.php' => 'company_transport_planning',
            '431-mad4b-remote-operations-admin.php' => 'central_owner_operations_ui',
            '501-mad4b-company-role-reduction-guard.php' => 'central_capability_guard',
            '532-mad4b-release-source-admission.php' => 'central_release_admission',
            'mad4b-company-exact-resource-evidence-v1.php' => 'central_resource_evidence',
            'mad4b-company-executor-time-cas-v1.php' => 'central_executor_cas',
            'mad4b-company-policy-broker-bridge.php' => 'central_policy_distribution',
            'mad4b-company-policy-registry-v2.php' => 'central_policy_registry',
            'mad4b-company-policy-rest-v2.php' => 'central_policy_rest',
            'mad4b-z-company-media-mcp.php' => 'central_media_mcp',
        ];

        public static function is_owned(string $filename): bool {
            return isset(self::OWNED_MU_FILES[basename($filename)]);
        }

        public static function domain(string $filename): ?string {
            return self::OWNED_MU_FILES[basename($filename)] ?? null;
        }

        public static function manifest(): array {
            return [
                'contract' => self::CONTRACT,
                'package' => self::PACKAGE,
                'owned_count' => count(self::OWNED_MU_FILES),
                'files' => self::OWNED_MU_FILES,
            ];
        }
    }
}
