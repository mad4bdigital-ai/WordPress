<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Native registry discovery, bounded inventory and independent readback. */
trait MAD4B_SCP_Resource_Registry_Inventory_Trait {
	private static function observe() {
		$families = array(); $conflicts = array(); $invalid = 0;
		foreach ( (array) self::declarations() as $d ) {
			if ( ! is_array( $d ) || ! is_string( $d['family'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $d['family'] ) || ! is_string( $d['provider'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $d['provider'] ) || ! is_string( $d['storage'] ?? null ) || ! is_callable( $d['reader'] ?? null ) ) { ++$invalid; continue; }
			$id = $d['family'];
			if ( isset( $families[$id] ) || isset( $conflicts[$id] ) ) { unset( $families[$id] ); $conflicts[$id] = true; continue; }
			$families[$id] = $d;
		}
		ksort( $families, SORT_STRING );
		return array( 'families' => $families, 'conflicts' => array_keys( $conflicts ), 'invalid' => $invalid );
	}
	public static function discover() {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'resource_access_denied', 'Administrator permission required.' );
		$o = self::observe(); $items = array(); $physical_memo = array();
		foreach ( $o['families'] as $id => $d ) {
			$mutation = self::mutation_observation( $d );
			$physical = self::physical_storage_observation( $d, $physical_memo );
			$actions = isset( $d['native_action_store_entries'] ) ? self::action_store_observation( $d ) : null;
			$d = array_intersect_key( $d, array_flip( array( 'family', 'provider', 'storage', 'registered_types', 'registered_providers', 'coverage' ) ) );
			$d['mutation_discovery'] = $mutation;
			$d['physical_storage_observation'] = $physical;
			if ( $actions !== null ) $d['action_store_observation'] = $actions;
			$d['write_qualified'] = false;
			$items[] = $d;
		}
		return array( 'contract' => 'mad4b.resource-registry.v1', 'families' => $items, 'conflicts' => $o['conflicts'], 'invalid_declarations' => $o['invalid'], 'registry_sha256' => self::digest( $items ), 'authorizing' => false );
	}
	public static function inventory( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'resource_access_denied', 'Administrator permission required.' );
		$offset = $input['offset'] ?? 0; $limit = $input['limit'] ?? 50;
		if ( ! is_int( $offset ) || $offset < 0 || ! is_int( $limit ) || $limit < 1 || $limit > 200 ) return new WP_Error( 'resource_page_invalid', 'Invalid inventory page.' );
		// Reject impossible continuation requests before invoking native providers.
		if ( $offset > 0 && ( ! is_string( $input['snapshot_sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $input['snapshot_sha256'] ) ) ) return new WP_Error( 'resource_snapshot_stale', 'Refresh inventory after a resource changed.' );
		$full = self::inventory_observation( $input['family'] ?? '' );
		if ( is_wp_error( $full ) ) return $full;
		$sha = $full['snapshot_sha256']; $rows = $full['items'];
		if ( $offset > 0 && ! hash_equals( $sha, $input['snapshot_sha256'] ) ) return new WP_Error( 'resource_snapshot_stale', 'Refresh inventory after a resource changed.' );
		$page = array_slice( $rows, $offset, $limit );
		return array( 'family' => $full['family'], 'total' => count( $rows ), 'items' => $page, 'snapshot_sha256' => $sha, 'next_offset' => $offset + count( $page ) < count( $rows ) ? $offset + count( $page ) : null, 'write_qualified' => false );
	}
	/** Internal read projection for consumers that already need every row.
	 * No persistent memoization or new registered ability. Large inventories
	 * retain an independent fresh observation before returning the census.
	 */
	public static function inventory_complete( $id ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'resource_access_denied', 'Administrator permission required.' );
		$full = self::inventory_observation( $id );
		if ( is_wp_error( $full ) || $full['total'] <= 200 ) return $full;
		$confirm = self::inventory_observation( $id );
		if ( is_wp_error( $confirm ) ) return $confirm;
		if ( ! hash_equals( $full['snapshot_sha256'], $confirm['snapshot_sha256'] ) ) return new WP_Error( 'resource_snapshot_stale', 'Refresh inventory after a resource changed.' );
		return $confirm;
	}
	/** Compare current provider declarations and post-backed family inventories.
	 * Read-only, request-local; no callback or cached rows supplied by callers. */
	public static function confirm_graph_inventory(array $families,array $snapshots) {
		if(!current_user_can('manage_options'))return new WP_Error('resource_access_denied','Administrator permission required.');
		try{$o=self::observe();}catch(Throwable $e){return new WP_Error('dependency_snapshot_changed','Native registry observation unavailable.');}
		$fields=array_flip(array('family','provider','storage','registered_types','registered_providers','coverage'));
		$expected=[];$actual=[];
		foreach($families as $family)$expected[$family['family']]=array_intersect_key($family,$fields);
		foreach($o['families'] as $id=>$d)$actual[$id]=array_intersect_key($d,$fields);
		if($expected!==$actual)return new WP_Error('dependency_snapshot_changed','Native resource declarations changed during observation.');
		foreach($actual as $id=>$d){
			if($d['storage']!=='wordpress_post_and_meta')continue;
			$observed=self::inventory_observation($id,$o);
			if(is_wp_error($observed))return $observed;
			if(!isset($snapshots[$id])||!hash_equals($snapshots[$id],$observed['snapshot_sha256']))
				return new WP_Error('dependency_snapshot_changed','Post-backed resource membership or definition changed during observation.');
		}
		return true;
	}
	private static function inventory_observation( $id, ?array $observation=null ) {
		$o = $observation??self::observe();
		if ( ! is_string( $id ) || ! isset( $o['families'][$id] ) ) return new WP_Error( 'resource_family_unavailable', 'Native resource family unavailable or ambiguous.' );
		try {
			$d = $o['families'][$id];
			if ( isset( $d['native_action_store_entries'] ) ) {
				$obs = self::action_store_observation( $d );
				if ( $obs['truncated'] || $obs['errors'] ) return new WP_Error( 'resource_registration_inventory_incomplete', 'Registration observation is incomplete.' );
				$rows = array_map( static fn( $r ) => array( 'id'=>$r['id'], 'slug'=>$r['id'], 'name'=>$r['id'], 'subtype'=>$r['class'], 'definition_sha256'=>$r['source_sha256'] ), $obs['entries'] );
			} else $rows = call_user_func( $d['reader'] );
		}
		catch ( Throwable $e ) { return new WP_Error( 'resource_reader_failed', 'Native resource inventory failed.' ); }
		if ( ! is_array( $rows ) ) return new WP_Error( 'resource_inventory_invalid', 'Provider did not return an inventory.' );
		$unique = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) || ! is_string( $r['id'] ?? null ) || $r['id'] === '' || isset( $unique[$r['id']] ) ) return new WP_Error( 'resource_identity_conflict', 'Missing or duplicate native resource identity.' );
			// Only the public inventory contract may leave the reader.
			$unique[$r['id']] = array_intersect_key( $r, array_flip( array( 'id', 'slug', 'name', 'subtype', 'status', 'definition_sha256' ) ) );
		}
		ksort( $unique, SORT_STRING ); $rows = array_values( $unique );
		return array( 'family' => $id, 'total' => count( $rows ), 'items' => $rows, 'snapshot_sha256' => self::digest( $rows ), 'write_qualified' => false );
	}
}
