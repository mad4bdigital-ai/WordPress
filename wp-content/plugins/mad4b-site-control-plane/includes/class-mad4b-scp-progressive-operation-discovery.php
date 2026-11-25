<?php
/**
 * Discover dynamic registered operations, planner variables and dependencies.
 * Never guesses an executor, invokes a mutation, adopts a plugin callback or
 * authorizes a future step. Pure matching is independently testable.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Progressive_Operation_Discovery {
	const CONTRACT = 'mad4b.progressive-operation-discovery.v1';
	const MAX_PAGE_SIZE = 100;
	const MAX_VARIABLES = 80;

	private static function normalize( $value ) {
		$value = is_string( $value ) ? trim( str_replace( '/', '.', $value ) ) : '';
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
		$safe = preg_replace( '/[^\\p{L}\\p{N}_.-]+/u', ' ', $value );
		return is_string( $safe ) ? substr( $safe, 0, 160 ) : '';
	}

	public static function facet_fields() {
		return array('family','semantic_family','provider','namespace','adapter','capability','function','category','source','provider_basis','classification_basis');
	}
	private static function provider_index() {
		$index=array();
		if (!class_exists('MAD4B_SCP_Provider_Compatibility_Certification',false)) return $index;
		try {
			$graph=MAD4B_SCP_Provider_Compatibility_Certification::runtime_candidate_graph();
			if (($graph['contract']??'')!=='mad4b.provider-runtime-candidate-graph.v1' || ($graph['authorizing']??null)!==false) return $index;
			foreach ($graph['candidates']??array() as $candidate) {
				$name=$candidate['ability']??null;
				if (!is_string($name)||($candidate['authorizing']??null)!==false) continue;
				foreach (array('provider_key'=>'providers','adapter_id'=>'adapters') as $from=>$to) {
					$v=$candidate[$from]??'';
					if (is_string($v)&&preg_match('/^[a-z0-9_-]{1,160}$/D',$v)) $index[$name][$to][$v]=$v;
				}
				if (($candidate['policy_state']??'')==='REVIEWED_POLICY_OVERLAY') foreach ($candidate['policy_matches']??array() as $match) {
					$v=$match['capability_id']??'';
					if (is_string($v)&&preg_match('/^[a-z0-9_.-]{1,160}$/D',$v)) $index[$name]['capabilities'][$v]=$v;
				}
			}
		} catch (Throwable $e) { return array(); }
		foreach ($index as &$row) foreach ($row as &$values) { $values=array_values($values);sort($values,SORT_STRING); }
		unset($row,$values);
		return $index;
	}
	private static function single_tag(array $values,$fallback='unclassified') {
		return count($values)===1?$values[0]:($values?'multiple':$fallback);
	}

	// Classification is descriptive, never a provider admission or authority decision.
	private static function tags( array $row ) {
		$name = (string) ( $row['target_ability_name'] ?? $row['id'] ?? '' );
		$parts = explode( '/', $name, 2 );
		$namespace = count( $parts ) === 2 ? $parts[0] : '';
		// Canonical operations have a separate executor identity. An exact
		// declared ability namespace is descriptive even if not yet registered.
		$executor=(string)($row['executor']??'');
		if($namespace===''&&preg_match('#^([a-z][a-z0-9._-]*)/[a-z][a-z0-9._-]+$#D',$executor,$m)) $namespace=$m[1];

		$tokens = preg_split( '/[._-]+/', end( $parts ), -1, PREG_SPLIT_NO_EMPTY );
		$evidence=$row['provider_declarations']??array();
		$providers=$evidence['providers']??array();$adapters=$evidence['adapters']??array();$caps=$evidence['capabilities']??array();
		$semantic=array_values(array_unique(array_map(static function($cap){return explode('.',$cap,2)[0];},$caps)));
		$kind=$row['kind']??'';
		$canonical=($row['capability_family']??'')==='canonical_operation_registry' && $kind!=='';
		return array(
			'family' => $tokens[0] ?? 'unclassified',
			'semantic_family' => self::single_tag($semantic,$canonical?$kind:($tokens[0]??'unclassified')),
			'namespace' => $namespace!==''?$namespace:'unclassified',
			'adapter' => self::single_tag($adapters),
			'capability' => self::single_tag($caps),
			'provider' => self::single_tag($providers,$namespace!==''?$namespace:'unclassified'),
			'function' => $tokens ? end( $tokens ) : 'unclassified',
			'category' => (string) ( $row['registered_category'] ?? $row['kind'] ?? 'unclassified' ),
			'source' => (string) ( $row['capability_family'] ?? 'unclassified' ),
			'provider_basis' => $providers?'runtime_adapter_declaration':($namespace!==''?'ability_namespace_not_verified_provider':'unclassified'),
			'classification_basis' => $caps?'reviewed_capability_policy_overlay':($canonical?'canonical_target_kind':'runtime_identity_and_category'),
		);
	}

	// Preserve every declared membership instead of hiding ambiguous providers
	// in a single "multiple" bucket when a client drills down.
	private static function matches_facet(array $row,array $tags,$field,$value) {
		if (($tags[$field]??null)===$value) return true;
		$map=array('provider'=>'providers','adapter'=>'adapters','capability'=>'capabilities');
		if(isset($map[$field])) return in_array($value,$row['provider_declarations'][$map[$field]]??array(),true);
		if($field==='semantic_family') foreach($row['provider_declarations']['capabilities']??array() as $cap)
			if(explode('.',$cap,2)[0]===$value) return true;
		return false;
	}

	/** The catalog is the authority; no caller-controlled definitions allowed. */
	public static function catalog( $internal = array() ) {
		if ( ! class_exists( 'MAD4B_SCP_Operation_Registry', false ) )
			return new WP_Error( 'mad4b_progressive_operation_registry_unavailable',
				'Canonical operation registry is not enrolled.' );
		$registry = MAD4B_SCP_Operation_Registry::status();
		if ( ! is_array( $registry ) || ! isset( $registry['operations'] ) ||
			! is_array( $registry['operations'] ) )
			return new WP_Error( 'mad4b_progressive_operation_registry_invalid',
				'Registry metadata unavailable or incomplete.' );
		$items = array();
		$provider_index=self::provider_index();
		foreach ( $registry['operations'] as $item ) {
			if ( ! is_array( $item ) ) continue;
			$id = (string) ( $item['id'] ?? '' );
			if ( ! preg_match( '/^[a-z][a-z0-9._-]{1,119}$/D', $id ) )
				continue;
			$planner = (string) ( $item['planner'] ?? '' );
			$executor = (string) ( $item['executor'] ?? '' );
			$ready = ! empty( $item['descriptor_binding_ready'] )
				&& true === ( $item['planner_registered'] ?? false )
				&& true === ( $item['executor_registered'] ?? false );
			$items[] = array(
				'id' => $id,
				'selector' => 'registry.operation',
				'target_operation_id' => $id,
				'planner' => $planner,
				'executor' => $executor,
				'provider_declarations' => $provider_index[$executor]??array(),
				'kind' => (string) ( $item['target_kind'] ?? '' ),
				'available' => $ready,
				'capability_verified' => $ready,
				'capability_family' => 'canonical_operation_registry',
				'supports' => array_values( array_slice(
					is_array( $item['supports'] ?? null ) ? $item['supports'] : array(), 0, 20 ) ),
			);
		}
		// WordPress Abilities API is a second dynamic discovery surface.
		// Registered does NOT mean independently certified for mutation.
		if ( function_exists( 'wp_get_abilities' ) ) {
			$abilities = wp_get_abilities();
			if ( is_array( $abilities ) ) foreach ( $abilities as $key => $ability ) {
				if ( ! is_object( $ability ) ) continue;
				$name = method_exists( $ability, 'get_name' )
					? (string) $ability->get_name() : ( is_string( $key ) ? $key : '' );
				if ( ! preg_match( '#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D', $name ) )
					continue;
				if ( 0 === strpos( $name, 'mad4b/progressive-requirements-' ) ) continue;
				$meta = method_exists( $ability, 'get_meta' ) ? $ability->get_meta() : array();
				$annotations = is_array( $meta ) &&
					is_array( $meta['annotations'] ?? null ) ? $meta['annotations'] : array();
				$items[] = array(
					'id' => 'ability.' . str_replace( '/', '.', $name ),
					'selector' => 'registry.ability',
					'target_operation_id' => '',
					'target_ability_name' => $name,
					'planner' => $name,
					'executor' => $name,
					'provider_declarations' => $provider_index[$name]??array(),
					'kind' => 'runtime_registered_ability',
					'available' => method_exists( $ability, 'get_input_schema' ),
					'capability_verified' => false,
					'capability_family' => 'wordpress_abilities_runtime',
					'registered_category' => method_exists( $ability, 'get_category' ) ? (string) $ability->get_category() : 'unclassified',
				'declared_readonly' => true === ( $annotations['readonly'] ?? false ),
					'native_execution_policy_required' => true,
					'supports' => array(),
				);
			}
		}
		foreach ( $internal as $id => $callback ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9._-]{1,79}$/D', $id ) )
				continue;
			$items[] = array(
				'id' => $id,
				'selector' => $id,
				'target_operation_id' => '',
				'planner' => '',
				'executor' => '',
				'kind' => 'source_registered_observer',
				'available' => is_callable( $callback ),
				'capability_verified' => is_callable( $callback ),
				'capability_family' => 'trusted_builtin_provider',
				'supports' => array(),
			);
		}
		usort( $items, static function ( $a, $b ) {
			return strcmp( $a['id'], $b['id'] );
		} );
		return array(
			'contract' => self::CONTRACT,
			'catalog_sha256' => (string) ( $registry['catalog_sha256'] ?? '' ),
			'operations' => $items,
			'count' => count( $items ),
			'provider_metadata_only' => true,
			'read_only' => true,
			'autorizing' => false,
			'mutation_performed' => false,
		);
	}

	/** Deterministic matching. An ambiguous match is never silently chosen. */
	public static function select( array $catalog, $query, $limit = null, $offset = 0, array $filters = array(), $group_by = '', array $hierarchy = array(), array $primary_filters = array() ) {
		$q = self::normalize( str_replace( '/', '.', (string) $query ) );
		$terms = preg_split( '/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY );
		$offset = max( 0, (int) $offset );
		$explicit = null !== $limit;
		// Explicit page size remains a ceiling, not an inventory budget.
		$limit = $explicit ? max( 1, min( self::MAX_PAGE_SIZE, (int) $limit ) ) : self::MAX_PAGE_SIZE;
		$page = array(); $groups = array(); $paths = array(); $match_count = 0; $first_match = null;
		foreach ( $catalog['operations'] ?? array() as $row ) {
			if ( ! is_array( $row ) ) continue;
			$tags = self::tags( $row );
			foreach($primary_filters as $field=>$value) if(($tags[$field]??null)!==$value) continue 2;
			foreach ( $filters as $field => $value ) {
				if ( !self::matches_facet($row,$tags,$field,$value) ) continue 2;
			}
			$fields = array( $row['id'] ?? '', $row['planner'] ?? '', $row['executor'] ?? '', $row['kind'] ?? '' );
			$fields = array_merge( $fields, array_values( $tags ), $row['provider_declarations']['providers']??array(), $row['provider_declarations']['adapters']??array(), $row['provider_declarations']['capabilities']??array(), is_array( $row['supports'] ?? null ) ? $row['supports'] : array() );
			$haystack = implode( ' ', array_map( array( __CLASS__, 'normalize' ), $fields ) );
			foreach ( $terms as $term ) if ( strpos( $haystack, $term ) === false ) continue 2;
			$row['classification'] = $tags;
			if ( 0 === $match_count ) $first_match = $row;
			if ( $hierarchy ) {
				$path=array();foreach($hierarchy as $field)$path[$field]=$tags[$field]??'unclassified';
				$key=json_encode($path,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
				if(!is_string($key)) $key='{}';
				$paths[$key]=$path;$groups[$key]=($groups[$key]??0)+1;
			} elseif ( '' !== $group_by ) {
				$key = $tags[$group_by] ?? 'unclassified';
				$groups[$key] = ( $groups[$key] ?? 0 ) + 1;
			} elseif ( $match_count >= $offset && count( $page ) < $limit ) $page[] = $row;
			++$match_count;
		}
		$total = $match_count;
		if ( '' !== $group_by || $hierarchy ) {
			ksort( $groups, SORT_STRING ); $total = count( $groups );
			foreach ( array_slice( $groups, $offset, $limit, true ) as $key => $count )
				$page[] = $hierarchy ? array('path'=>$paths[$key],'operation_count'=>$count,'drilldown_filters'=>$filters,'drilldown_primary_filters'=>array_merge($primary_filters,$paths[$key])) : array( 'group' => (string) $key, 'operation_count' => $count );
		}
		// Adapt to search breadth. A broad browse returns a compact page; a
		// focused search can return more. The remaining matches stay discoverable.
		if ( ! $explicit ) {
			$limit = min( $limit, $total <= 20 ? max( 1, $total ) : ( $total <= 100 ? 40 : 25 ) );
			$page = array_slice( $page, 0, $limit );
		}
		return array(
			'contract' => self::CONTRACT,
			'query' => $q, 'filters' => $filters, 'group_by' => $group_by, 'hierarchy'=>$hierarchy,'primary_filters'=>$primary_filters,
			'match_count' => $match_count, 'group_count' => ('' !== $group_by || $hierarchy) ? $total : null,
			'count' => count( $page ), 'page_size' => $limit, 'adaptive_page_size' => ! $explicit,
			'results' => $page,
			'next_offset' => $offset < $total && $total - $offset > count( $page ) ? $offset + count( $page ) : null,
			'unambiguous' => '' === $group_by && !$hierarchy && 1 === $match_count,
			'auto_selection' => '' === $group_by && !$hierarchy && 1 === $match_count ? $first_match : null,
			'ambiguous_selection_rejected' => $match_count > 1,
			'executor_invoked' => false, 'read_only' => true, 'mutation_performed' => false,
		);
	}

	/** Read declared planner inputs, but never interpret or execute any values. */
	public static function planner_variables( $planner ) {
		$empty = array( 'schema_available' => false, 'variables' => array(),
			'exact_planner_input_required' => true, 'values_exposed' => false );
		if ( ! is_string( $planner ) ||
			! preg_match( '#^[a-z][a-z0-9._-]*/[a-z][a-z0-9._-]+$#D', $planner ) ||
			! function_exists( 'wp_get_ability' ) ) return $empty;
		$ability = wp_get_ability( $planner );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_input_schema' ) )
			return $empty;
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || ! is_array( $schema['properties'] ?? null ) ||
			count( $schema['properties'] ) > self::MAX_VARIABLES )
			return $empty;
		$required = is_array( $schema['required'] ?? null ) ? $schema['required'] : array();
		$variables = array();
		foreach ( $schema['properties'] as $name => $property ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_-]{0,79}$/D', $name ) )
				continue;
			$variables[] = array(
				'name' => $name,
				'type' => is_array( $property ) && is_string( $property['type'] ?? null )
					? (string) $property['type'] : 'unknown',
				'required' => in_array( $name, $required, true ),
				'input_schema_source' => 'registered_planner',
				'value' => null,
			);
		}
		return array( 'schema_available' => true, 'variables' => $variables,
			'exact_planner_input_required' => true, 'values_exposed' => false );
	}
}
