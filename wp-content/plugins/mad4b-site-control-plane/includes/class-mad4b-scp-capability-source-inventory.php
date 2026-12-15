<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only coverage census for the already-installed capability registries.
 * This DOES NOT merge provider metadata into an executable registry or assert
 * coverage of external ChatGPT connections (which WordPress cannot enumerate).
 */
final class MAD4B_SCP_Capability_Source_Inventory {
    const CONTRACT = 'mad4b.capability-source-inventory.v1';

    private static function source( $id, $state, $count, $detail ) {
        return array(
            'source_id' => $id, 'coverage_state' => $state,
            'observed_count' => $count, 'detail' => $detail,
            'source_is_execution_authority' => false,
        );
    }

    public static function inspect( array $input = array() ) {
        $permission = class_exists( 'MAD4B_SCP_Policy' ) ? MAD4B_SCP_Policy::can_read() : false;
        if ( is_wp_error( $permission ) || true !== $permission )
            return new WP_Error( 'mad4b_capability_inventory_read_denied', 'Governed read authority is required.' );
        // Summary never traverses expensive provider registries. Detail is
        // explicit and limited to one trusted source per call.
        $known = array( 'wordpress_abilities', 'operation_registry', 'managed_skills',
            'remote_operation_parity', 'runtime_adapter_declarations', 'host_authorized_external_federation',
            'plugin_runtime_ownership', 'dynamic_provider_manifests' );
        $selected = isset( $input['source_id'] ) ? $input['source_id'] : '';
        if ( ! is_string( $selected ) || ( '' !== $selected && ! in_array( $selected, $known, true ) ) )
            return new WP_Error( 'mad4b_capability_inventory_source_invalid', 'Unknown capability source.' );
        $sources = array();
        foreach ( $known as $source_id ) {
            if ( '' !== $selected && $selected !== $source_id ) continue;
            $sources[] = self::source( $source_id,
                'host_authorized_external_federation' === $source_id
                    ? 'EXTERNAL_ATTESTATION_REQUIRED' : 'NOT_INSPECTED',
                null, 'Select a trusted source_id to inspect its current coverage without scanning other registries.' );
        }
        if ( '' === $selected || 'host_authorized_external_federation' === $selected ) {
            $uncertain = array_map( static function ( $item ) { return $item['source_id']; }, $sources );
            return array(
                'contract' => self::CONTRACT, 'source_count' => count( $sources ),
                'registered_source_count' => count( $known ),
                'mode' => '' === $selected ? 'summary' : 'detail',
                'sources' => $sources, 'uncertain_sources' => $uncertain,
                'complete_federation_proven' => false,
                'current_runtime_execution_authority_evaluated' => false,
                'no_implicit_external_connector_access' => true,
                'read_only' => true, 'mutation_performed' => false, 'authority_effect' => 'none',
            );
        }
        // Optional, bounded structural reinspection using the canonical descriptor
        // registry. No execution callbacks, write grants, or certification are created.
        if ( 'runtime_adapter_declarations' === $selected && isset( $input['ability_names'] ) ) {
            $requested = $input['ability_names'];
            if ( ! is_array( $requested ) || ! $requested || count( $requested ) > 16 )
                return new WP_Error( 'mad4b_capability_reinspection_scope_invalid', 'Select a bounded set of exact ability names.' );
            if ( ! class_exists( 'MAD4B_SCP_Canonicalization' ) ) require_once __DIR__ . '/class-mad4b-scp-canonicalization.php';
            foreach ( $requested as $name ) {
                if ( ! is_string( $name ) || strlen( $name ) > 180 || MAD4B_SCP_Canonicalization::ability_name( $name ) !== $name )
                    return new WP_Error( 'mad4b_capability_reinspection_name_invalid', 'Exact ability identity is required.' );
            }
            $requested = array_values( array_unique( $requested ) );
            sort( $requested, SORT_STRING );
            $rows = array(); $ready = 0;
            foreach ( $requested as $name ) {
                $row = array( 'ability_name' => $name, 'state' => 'DESCRIPTOR_UNAVAILABLE', 'execution_authorized' => false );
                try {
                    $registration = self::registration_state( $name );
                    if ( null === $registration ) {
                        $row['state'] = 'REGISTRY_UNAVAILABLE';
                    } elseif ( false === $registration ) {
                        $row['state'] = 'REGISTRATION_MISSING';
                    } elseif ( class_exists( 'MAD4B_SCP_Capability_Descriptor_Registry' ) ) {
                        $binding = MAD4B_SCP_Capability_Descriptor_Registry::binding( $name, 'capability_coverage_reinspection' );
                        if ( is_wp_error( $binding ) ) {
                            $row['reason'] = $binding->get_error_code();
                        } elseif ( is_array( $binding ) && ( $binding['ability_name'] ?? '' ) === $name
                            && ( $binding['authorizing'] ?? null ) === false
                            && ( $binding['authority_snapshot_is_grant'] ?? null ) === false
                            && ( $binding['authority_revalidation_required'] ?? null ) === true
                            && preg_match( '/^[a-f0-9]{64}$/D', (string) ( $binding['descriptor_sha256'] ?? '' ) )
                            && preg_match( '/^[a-f0-9]{64}$/D', (string) ( $binding['input_schema_sha256'] ?? '' ) )
                            && preg_match( '/^[a-f0-9]{64}$/D', (string) ( $binding['classification_sha256'] ?? '' ) ) ) {
                            $row['state'] = 'STRUCTURAL_BINDING_OBSERVED';
                            $row['binding'] = $binding;
                            ++$ready;
                        }
                    }
                } catch ( Throwable $error ) { $row['state'] = 'DESCRIPTOR_UNAVAILABLE'; }
                $rows[] = $row;
            }
            $sources[0] = self::source( 'runtime_adapter_declarations',
                $ready === count( $requested ) ? 'INVENTORIED_NOT_CERTIFIED' : 'PARTIAL_OR_UNCLASSIFIED',
                count( $requested ), 'Selected capability structural reinspection, not complete provider coverage.' );
            $sources[0]['reinspection_scope'] = 'selected_abilities_only';
            $sources[0]['structural_binding_count'] = $ready;
            $sources[0]['capabilities'] = $rows;
            return array(
                'contract' => self::CONTRACT, 'source_count' => 1, 'registered_source_count' => count( $known ),
                'mode' => 'selected_reinspection', 'sources' => $sources,
                'uncertain_sources' => $ready === count( $requested ) ? array() : array( $selected ),
                'complete_federation_proven' => false, 'current_runtime_execution_authority_evaluated' => false,
                'read_only' => true, 'mutation_performed' => false, 'authority_effect' => 'none',
            );
        }
        if ( 'plugin_runtime_ownership' === $selected || 'dynamic_provider_manifests' === $selected ) {
            $sources[0] = 'plugin_runtime_ownership' === $selected
                ? self::plugin_ownership() : self::dynamic_provider_inventory();
        }

        $ability_names = null;
        if ( 'wordpress_abilities' === $selected ) {
            try {
                if ( class_exists( 'MAD4B_SCP_ChatGPT_Tool_Projection' ) )
                    $ability_names = MAD4B_SCP_ChatGPT_Tool_Projection::all_site_ability_names();
            } catch ( Throwable $error ) { $ability_names = null; }
        }
        if ( 'wordpress_abilities' === $selected ) $sources[0] = self::source( 'wordpress_abilities',
            is_array( $ability_names ) ? 'REGISTERED_NOT_AUTHORIZED' : 'UNAVAILABLE',
            is_array( $ability_names ) ? count( $ability_names ) : null,
            'Use indexed search to obtain verified metadata coverage; registration alone is not execution permission.' );

        $operations = null;
        if ( 'operation_registry' === $selected ) {
            try {
                if ( class_exists( 'MAD4B_SCP_Operation_Registry' ) )
                    $operations = MAD4B_SCP_Operation_Registry::status();
            } catch ( Throwable $error ) { $operations = null; }
        }
        $operations_ready = is_array( $operations ) && ! empty( $operations['ready'] );
        if ( 'operation_registry' === $selected ) $sources[0] = self::source( 'operation_registry',
            $operations_ready ? 'REGISTERED_NOT_AUTHORIZED' : 'PARTIAL_OR_UNAVAILABLE',
            is_array( $operations ) && isset( $operations['count'] ) ? (int) $operations['count'] : null,
            is_array( $operations ) ? (string) ( $operations['state'] ?? 'unknown' ) : 'unavailable' );

        // Observe the existing runtime candidate graph, not a second list of providers.
        // Candidates are metadata only and never become registered or executable here.
        if ( 'runtime_adapter_declarations' === $selected ) {
            $graph = null;
            try {
                if ( class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' )
                    && function_exists( 'wp_has_ability' ) )
                    $graph = MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
            } catch ( Throwable $error ) { $graph = null; }
            $valid = is_array( $graph ) && is_array( $graph['candidates'] ?? null )
                && (int) ( $graph['candidate_count'] ?? -1 ) === count( $graph['candidates'] );
            $missing = array(); $names = array(); $unclassified = array(); $unknown = array();
            if ( $valid ) foreach ( $graph['candidates'] as $candidate ) {
                if ( ! is_array( $candidate ) || ! is_string( $candidate['ability'] ?? null )
                    || '' === $candidate['ability'] ) { $valid = false; break; }
                $name = $candidate['ability'];
                $names[$name] = true;
                $registration = self::registration_state( $name );
                if ( null === $registration ) $unknown[$name] = true;
                elseif ( false === $registration ) $missing[$name] = true;
                if ( 'REVIEWED_POLICY_OVERLAY' !== ( $candidate['policy_state'] ?? '' ) )
                    $unclassified[$name] = true;
            }
            $sources[0] = self::source( 'runtime_adapter_declarations',
                ! $valid ? 'UNAVAILABLE' : ( $missing || $unclassified || $unknown ? 'PARTIAL_OR_UNCLASSIFIED' : 'INVENTORIED_NOT_CERTIFIED' ),
                $valid ? count( $names ) : null,
                'Adapter declarations only; missing registration and policy classification are not execution grants.' );
            if ( $valid ) {
                $sources[0]['unregistered_abilities'] = array_keys( $missing );
                $sources[0]['unclassified_abilities'] = array_keys( $unclassified );
                sort( $sources[0]['unregistered_abilities'], SORT_STRING );
                sort( $sources[0]['unclassified_abilities'], SORT_STRING );
                $sources[0]['unregistered_count'] = count( $missing );
                $sources[0]['unclassified_count'] = count( $unclassified );
                $sources[0]['registration_unknown_abilities'] = array_keys( $unknown );
                sort( $sources[0]['registration_unknown_abilities'], SORT_STRING );
                $sources[0]['registration_unknown_count'] = count( $unknown );
            }
        }
        if ( 'operation_registry' === $selected && is_array( $operations ) ) {
            foreach ( array( 'missing_registered_abilities', 'projection_missing_registered_abilities',
                'capability_descriptor_blockers', 'optional_unavailable_operations' ) as $key ) {
                $sources[0][$key] = array_values( array_unique( array_filter( (array) ( $operations[$key] ?? array() ), 'is_string' ) ) );
                sort( $sources[0][$key], SORT_STRING );
            }
        }

        $skills = null;
        if ( 'managed_skills' === $selected ) {
            try {
                if ( class_exists( 'MAD4B_SCP_Skill_Registry' ) )
                    $skills = MAD4B_SCP_Skill_Registry::status();
            } catch ( Throwable $error ) { $skills = null; }
        }
        $skills_count = is_array( $skills ) && isset( $skills['skill_count'] ) ? (int) $skills['skill_count'] : null;
        // Managed Skills now scan the whole registry; no fixed count ceiling.
        // Readiness/certification remains an independent lifecycle assertion.
        if ( 'managed_skills' === $selected ) $sources[0] = self::source( 'managed_skills',
            null === $skills_count ? 'UNAVAILABLE' : 'INVENTORIED_NOT_CERTIFIED',
            $skills_count, 'Full inventory count only; enabled state and lifecycle certification require separate verification.' );

        $remote = null;
        if ( 'remote_operation_parity' === $selected ) {
            try {
                if ( class_exists( 'MAD4B_SCP_Remote_Operation_Parity' ) )
                    $remote = MAD4B_SCP_Remote_Operation_Parity::status();
            } catch ( Throwable $error ) { $remote = null; }
        }
        $rejected = is_array( $remote ) ? (int) ( $remote['rejected_registration_count'] ?? 0 ) : 0;
        if ( 'remote_operation_parity' === $selected ) $sources[0] = self::source( 'remote_operation_parity',
            ! is_array( $remote ) ? 'UNAVAILABLE' :
                ( $rejected || empty( $remote['ready'] ) ? 'PARTIAL_OR_REJECTED' : 'BOUNDED_CATALOG_COMPLETENESS_UNVERIFIED' ),
            is_array( $remote ) && isset( $remote['operation_count'] ) ? (int) $remote['operation_count'] : null,
            is_array( $remote ) ? 'Rejected registrations: ' . $rejected . '; hard catalog ceilings require separate completeness proof.' : 'unavailable' );

        $uncertain = array_values( array_map( static function ( $item ) {
            return $item['source_id'];
        }, array_filter( $sources, static function ( $item ) {
            return ! in_array( $item['coverage_state'], array( 'REGISTERED_NOT_AUTHORIZED', 'INVENTORIED_NOT_CERTIFIED' ), true );
        } ) ) );

        return array(
            'contract' => self::CONTRACT, 'source_count' => count( $sources ),
            'registered_source_count' => count( $known ), 'mode' => 'detail',
            'sources' => $sources, 'uncertain_sources' => $uncertain,
            'complete_federation_proven' => false, 'current_runtime_execution_authority_evaluated' => false,
            'no_implicit_external_connector_access' => true, 'read_only' => true,
            'mutation_performed' => false, 'authority_effect' => 'none',
        );
    }

    /** Project existing plugin inventories; do not activate or certify any component. */
    private static function plugin_ownership() {
        $plugins = array(); $modules = array(); $declarations = array(); $unknown = array();
        $observed = array( 'plugin' => false, 'mu_plugin' => false );
        $loaded = array_fill_keys( get_included_files(), true );
        try {
            if ( ! function_exists( 'get_plugins' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) )
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            foreach ( array( 'plugin' => 'get_plugins', 'mu_plugin' => 'get_mu_plugins' ) as $kind => $reader ) {
                if ( ! function_exists( $reader ) ) { $unknown[] = $kind; continue; }
                try {
                    $items = $reader();
                    if ( ! is_array( $items ) ) { $unknown[] = $kind; continue; }
                    $observed[$kind] = true;
                    foreach ( $items as $file => $header ) {
                        if ( ! is_string( $file ) || ! is_array( $header ) ||
                            ! preg_match( '#^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*\.php$#D', $file ) ||
                            in_array( '..', explode( '/', $file ), true ) ) {
                            $unknown[] = $kind . '_invalid_identity'; $observed[$kind] = false; continue;
                        }
                        $active = null;
                        if ( 'plugin' === $kind && function_exists( 'is_plugin_active' ) )
                            $active = (bool) is_plugin_active( $file );
                        $dir = 'plugin' === $kind ? 'WP_PLUGIN_DIR' : 'WPMU_PLUGIN_DIR';
                        $actual = defined( $dir ) ? realpath( rtrim( constant( $dir ), '/\\' ) . '/' . $file ) : false;
                        $runtime_loaded = false !== $actual ? isset( $loaded[$actual] ) : null;
                        $requires = array();
                        if ( is_string( $header['RequiresPlugins'] ?? null ) )
                            foreach ( explode( ',', $header['RequiresPlugins'] ) as $required ) {
                                $required = trim( $required );
                                if ( preg_match( '/^[a-z0-9][a-z0-9_-]*$/D', $required ) ) $requires[] = $required;
                            }
                        $requires = array_values( array_unique( $requires ) ); sort( $requires, SORT_STRING );
                        $plugins[$kind . ':' . $file] = array(
                            'plugin_file' => $file, 'kind' => $kind,
                            'version' => is_string( $header['Version'] ?? null ) ? $header['Version'] : null,
                            'active' => $active, 'runtime_loaded' => $runtime_loaded,
                            'requires_plugins' => $requires,
                            'requires_wordpress' => is_string( $header['RequiresWP'] ?? null ) ? $header['RequiresWP'] : null,
                            'requires_php' => is_string( $header['RequiresPHP'] ?? null ) ? $header['RequiresPHP'] : null,
                            'source_ids' => array(), 'authorizing' => false,
                        );
                    }
                } catch ( Throwable $error ) { $unknown[] = $kind; $observed[$kind] = false; }
            }
        } catch ( Throwable $error ) { $unknown[] = 'wordpress_plugin_inventory'; }
        try {
            if ( ! is_callable( array( 'MAD4B_SCP_Cross_Plugin_Deployment', 'sources' ) ) )
                $unknown[] = 'cross_plugin_sources';
            else {
                $rows = MAD4B_SCP_Cross_Plugin_Deployment::sources();
                if ( ! is_array( $rows ) || ! $rows ) $unknown[] = 'cross_plugin_sources';
                else foreach ( $rows as $id => $row ) {
                    if ( ! is_string( $id ) || ! is_array( $row ) || ! is_string( $row['plugin_file'] ?? null ) ) {
                        $unknown[] = 'invalid_source_declaration'; continue;
                    }
                    $key = 'plugin:' . $row['plugin_file'];
                    $declarations[$id] = array(
                        'source_id' => $id, 'plugin_file' => $row['plugin_file'],
                        'provider_id' => $row['provider_id'] ?? null,
                        'repository' => $row['repository'] ?? null,
                        'candidate_version' => $row['candidate_artifact_version'] ?? null,
                        'candidate_commit' => $row['candidate_source_commit_sha'] ?? null,
                        'certified_version' => $row['artifact_version'] ?? null,
                        'certified_commit' => $row['source_commit_sha'] ?? null,
                        'package_certification' => $row['package_certification'] ?? null,
                        'installed_observed' => isset( $plugins[$key] ) ? true : ( $observed['plugin'] ? false : null ),
                        'installed_version' => $plugins[$key]['version'] ?? null,
                        'authorizing' => false,
                    );
                    if ( isset( $plugins[$key] ) ) $plugins[$key]['source_ids'][] = $id;
                }
            }
        } catch ( Throwable $error ) { $unknown[] = 'cross_plugin_sources'; }
        try {
            if ( ! is_callable( array( 'MAD4B_Module_Registry_Admin_V1', 'rows' ) ) )
                $unknown[] = 'platform_module_registry';
            else {
                $rows = MAD4B_Module_Registry_Admin_V1::rows();
                if ( ! is_array( $rows ) || ! $rows ) $unknown[] = 'platform_module_registry';
                else foreach ( $rows as $row ) {
                    if ( ! is_array( $row ) || ! is_string( $row['family'] ?? null ) ||
                        ! is_string( $row['name'] ?? null ) || ! is_bool( $row['loaded'] ?? null ) ) {
                        $unknown[] = 'invalid_module_observation'; continue;
                    }
                    $modules[] = array(
                        'family' => $row['family'], 'name' => $row['name'],
                        'group' => $row['group'] ?? null, 'phase' => $row['phase'] ?? null,
                        'loaded' => $row['loaded'], 'file_present' => $row['file_present'] ?? null,
                        'feature_enabled' => $row['feature_enabled'] ?? null,
                        'authorizing' => false,
                    );
                }
            }
        } catch ( Throwable $error ) { $unknown[] = 'platform_module_registry'; }
        ksort( $plugins, SORT_STRING ); ksort( $declarations, SORT_STRING );
        foreach ( $plugins as &$plugin ) sort( $plugin['source_ids'], SORT_STRING );
        unset( $plugin );
        usort( $modules, static function ( $a, $b ) { return strcmp( $a['family'] . ':' . $a['name'], $b['family'] . ':' . $b['name'] ); } );
        $unknown = array_values( array_unique( $unknown ) ); sort( $unknown, SORT_STRING );
        $result = self::source( 'plugin_runtime_ownership', $unknown ? 'PARTIAL_OR_UNAVAILABLE' : 'INVENTORIED_NOT_CERTIFIED',
            count( $plugins ), 'Installed plugin headers, reviewed source declarations and existing module observations are distinct evidence; no execution or retirement grant.' );
        $result['plugins'] = array_values( $plugins );
        $result['source_declarations'] = array_values( $declarations );
        $result['modules'] = $modules;
        $result['unavailable_observations'] = $unknown;
        $result['module_count'] = count( $modules );
        $result['plugin_census_observed'] = $observed;
        $result['runtime_loaded_scope'] = 'current_request_entrypoint_only';
        $result['source_catalog_completeness_proven'] = false;
        $result['complete_runtime_ownership_proven'] = false;
        $result['retirement_authorized'] = false;
        return $result;
    }

    /** Reuse the canonical provider contract, including its conflict quarantine. */
    private static function dynamic_provider_inventory() {
        $graph = null;
        try {
            if ( is_callable( array( 'MAD4B_SCP_Dynamic_Provider_Contract', 'observe' ) ) )
                $graph = MAD4B_SCP_Dynamic_Provider_Contract::observe();
        } catch ( Throwable $error ) { $graph = null; }
        $valid = is_array( $graph ) && is_array( $graph['manifests'] ?? null ) &&
            in_array( $graph['state'] ?? '', array( 'OBSERVED_DECLARATIONS', 'PARTIAL_OR_CONFLICTED' ), true ) &&
            false === ( $graph['authorizing'] ?? null );
        $result = self::source( 'dynamic_provider_manifests',
            ! $valid ? 'UNAVAILABLE' : ( 'OBSERVED_DECLARATIONS' === $graph['state']
                ? 'INVENTORIED_NOT_CERTIFIED' : 'PARTIAL_OR_UNCLASSIFIED' ),
            $valid ? count( $graph['manifests'] ) : null,
            'Canonical provider declarations and conflict evidence, not live compatibility or execution authority.' );
        if ( $valid ) {
            $result['providers'] = $graph['manifests'];
            foreach ( array( 'raw_count', 'invalid_count', 'duplicate_count', 'conflicting_provider_ids' ) as $field )
                $result[$field] = $graph[$field] ?? null;
        }
        $result['complete_provider_coverage_proven'] = false;
        return $result;
    }

    /** Registry observations are tri-state; unknown is never proof of absence. */
    private static function registration_state( $name ) {
        try {
            if ( ! function_exists( 'wp_has_ability' ) ) return null;
            $value = wp_has_ability( $name );
            return is_bool( $value ) ? $value : null;
        } catch ( Throwable $error ) { return null; }
    }
}
