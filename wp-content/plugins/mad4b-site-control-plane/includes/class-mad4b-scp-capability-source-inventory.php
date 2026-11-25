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
            'remote_operation_parity', 'runtime_adapter_declarations', 'host_authorized_external_federation' );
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

    /** Registry observations are tri-state; unknown is never proof of absence. */
    private static function registration_state( $name ) {
        try {
            if ( ! function_exists( 'wp_has_ability' ) ) return null;
            $value = wp_has_ability( $name );
            return is_bool( $value ) ? $value : null;
        } catch ( Throwable $error ) { return null; }
    }
}
