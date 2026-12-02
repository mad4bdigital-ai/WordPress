<?php
/** Pure read-only comparison of declared and registered adapter ability metadata. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class MAD4B_SCP_Adapter_Ability_Contract_Check {
	public static function compare( array $adapters, array $abilities ) {
		$adapter_ability_contract_drift = array();
		$seen = array();
		$owned_categories = array();
		foreach ( $adapters as $adapter ) {
			$owned_categories[ 'mad4b-' . $adapter->id() ] = $adapter->id();
			$declared = $adapter->ability_names();
			$contracts = $adapter->reversible_contracts();
			foreach ( (array) $contracts as $contract_name => $contract ) {
				$all_names = array();
				foreach ( (array) $declared as $declared_names ) $all_names = array_merge( $all_names, (array) $declared_names );
				if ( ! in_array( $contract_name, $all_names, true ) ) $adapter_ability_contract_drift[] = array( 'adapter' => $adapter->id(), 'ability' => $contract_name, 'reason' => 'orphan_rollback_contract' );
			}
			foreach ( $declared as $surface => $names ) {
				foreach ( (array) $names as $name ) {
					if ( isset( $seen[ $name ] ) ) $adapter_ability_contract_drift[] = array( 'adapter' => $adapter->id(), 'ability' => $name, 'reason' => 'duplicate_inventory_name' );
					$seen[ $name ] = true;
					if ( ! isset( $abilities[ $name ] ) || ! is_object( $abilities[ $name ] ) ) {
						$adapter_ability_contract_drift[] = array( 'adapter' => $adapter->id(), 'ability' => $name, 'reason' => 'missing_registration' );
						continue;
					}
					$ability = $abilities[ $name ];
					$meta = method_exists( $ability, 'get_meta' ) ? $ability->get_meta() : array();
					$meta = is_array( $meta ) ? $meta : array();
					$actual_surface = isset( $meta['mcp']['surface'] ) ? (string) $meta['mcp']['surface'] : '';
					// A native provider may expose a bounded read-only WordPress Ability
					// without MAD4B-specific MCP metadata. Accept its declared read
					// projection only when the provider owns the Ability and both
					// immutable WordPress annotations prove the read-only boundary.
					$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
					$category = method_exists( $ability, 'get_category' ) ? $ability->get_category() : null;
					$native_read_projection = 'read' === (string) $surface
						&& '' === $actual_surface
						&& is_string( $category ) && '' !== $category
						&& 'mad4b-' . $adapter->id() !== $category
						&& true === ( $annotations['readonly'] ?? null )
						&& false === ( $annotations['destructive'] ?? null );
					if ( $actual_surface !== (string) $surface && ! $native_read_projection ) $adapter_ability_contract_drift[] = array( 'adapter' => $adapter->id(), 'ability' => $name, 'reason' => 'surface_mismatch', 'declared' => $surface, 'registered' => $actual_surface );
					$expected_rollback = isset( $contracts[ $name ] ) ? (string) $contracts[ $name ] : '';
					$actual_rollback = isset( $meta['mcp']['mad4b_reversible_contract'] ) ? (string) $meta['mcp']['mad4b_reversible_contract'] : '';
					if ( $expected_rollback !== $actual_rollback ) $adapter_ability_contract_drift[] = array( 'adapter' => $adapter->id(), 'ability' => $name, 'reason' => 'rollback_metadata_mismatch', 'declared' => $expected_rollback, 'registered' => $actual_rollback );
				}
			}
		}
		// Reverse check: only abilities explicitly categorized as belonging to one
		// of these adapters. Never classify unrelated WordPress/provider abilities.
		foreach ( $abilities as $name => $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_category' ) ) continue;
			$category = $ability->get_category();
			if ( ! is_string( $category ) || ! isset( $owned_categories[ $category ] ) ) continue;
			if ( ! isset( $seen[ $name ] ) ) $adapter_ability_contract_drift[] = array( 'adapter' => $owned_categories[ $category ], 'ability' => $name, 'reason' => 'unlisted_registered_ability' );
		}
		return $adapter_ability_contract_drift;
	}

}
