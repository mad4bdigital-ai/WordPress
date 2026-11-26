<?php
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/class-mad4b-scp-resource-registry.php';

/** Local definition references; not a cross-site identity or execution contract. */
final class MAD4B_SCP_Resource_Dependencies {
	private static function decoded( $v ) {
		return is_string( $v ) && is_serialized( $v ) ? unserialize( $v, array( 'allowed_classes' => false ) ) : $v;
	}
	private static function edge( array &$edges, $from, $family, $selector, $value, $path, $evidence ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) return;
		$value = (string) $value;
		if ( '' === $value || '0' === $value || ! preg_match( '/^[A-Za-z0-9_-]{1,191}$/D', $value ) ) return;
		$edges[] = array( 'from' => $from, 'target_family' => $family, 'selector' => $selector, 'reference' => $value, 'path' => $path, 'evidence' => $evidence );
	}
	private static function fields( array &$edges, $from, array $fields, $path = 'fields' ) {
		foreach ( $fields as $i => $field ) {
			if ( ! is_array( $field ) ) continue;
			$p = $path . '.' . $i;
			$source = $field['options_source'] ?? '';
			if ( 'glossary' === $source || ! empty( $field['options_from_glossary'] ) ) self::edge( $edges, $from, 'glossary', 'id', $field['glossary_id'] ?? '', $p . '.glossary_id', 'field_option_source' );
			if ( 'query' === $source ) self::edge( $edges, $from, 'query', 'id', $field['query_id'] ?? '', $p . '.query_id', 'field_option_source' );
			if ( 'taxonomy' === $source || 'taxonomy' === ( $field['type'] ?? '' ) ) self::edge( $edges, $from, 'taxonomy', 'slug', $field['taxonomy'] ?? '', $p . '.taxonomy', 'field_taxonomy_binding' );
			if ( is_array( $field['repeater-fields'] ?? null ) ) self::fields( $edges, $from, $field['repeater-fields'], $p . '.repeater-fields' );
		}
	}
	private static function widgets( array &$edges, $from, array $nodes, $path = 'elements' ) {
		foreach ( $nodes as $i => $n ) {
			if ( ! is_array( $n ) ) continue;
			$p = $path . '.' . $i;
			$s = $n['settings'] ?? array();
			if ( 'jet-listing-grid' === ( $n['widgetType'] ?? '' ) && is_array( $s ) ) {
				if ( empty( $s['__dynamic__']['lisitng_id'] ) ) self::edge( $edges, $from, 'listing', 'id', $s['lisitng_id'] ?? '', $p . '.lisitng_id', 'listing_grid_native_control' );
				if ( filter_var( $s['custom_query'] ?? false, FILTER_VALIDATE_BOOLEAN ) && empty( $s['__dynamic__']['custom_query_id'] ) ) self::edge( $edges, $from, 'query', 'id', $s['custom_query_id'] ?? '', $p . '.custom_query_id', 'listing_grid_enabled_query' );
			}
			if ( is_array( $n['elements'] ?? null ) ) self::widgets( $edges, $from, $n['elements'], $p . '.elements' );
		}
	}
	public static function inspect( array $input = array() ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'dependency_access_denied', 'Administrator required.' );
		$registry = MAD4B_SCP_Resource_Registry::discover(); if ( is_wp_error( $registry ) ) return $registry;
		$nodes = array(); $slugs = array(); $edges = array(); $coverage = array(); $snapshots = array();
		foreach ( $registry['families'] as $f ) {
			$family = $f['family']; $offset = 0; $sha = null;
			do {
				$page = MAD4B_SCP_Resource_Registry::inventory( array( 'family' => $family, 'offset' => $offset, 'limit' => 200, 'snapshot_sha256' => $sha ) );
				if ( is_wp_error( $page ) ) return $page;
				$sha = $page['snapshot_sha256'];
				foreach ( $page['items'] as $row ) {
					$key = $family . ':' . $row['id']; $nodes[$key] = $row + array( 'family' => $family );
					if ( ! empty( $row['slug'] ) ) $slugs[$family][$row['slug']][] = $key;
				}
				$offset = $page['next_offset'];
			} while ( null !== $offset );
			$snapshots[$family] = $sha; $coverage[$family] = 'inventory_only';
		}
		if ( function_exists( 'jet_engine' ) ) {
			$j = jet_engine();
			foreach ( array( 'post_type'=>'cpt', 'taxonomy'=>'taxonomies', 'meta_box'=>'meta_boxes', 'options_page'=>'options_pages', 'relation'=>'relations' ) as $family=>$prop ) {
				$d = $j->$prop->data ?? null; if ( ! $d || ! isset( $coverage[$family] ) ) continue;
				foreach ( $d->get_raw() as $r ) {
					$key = $family . ':' . $r['id']; if ( ! isset( $nodes[$key] ) ) continue;
					if ( $nodes[$key]['definition_sha256'] !== hash( 'sha256', serialize( $r ) ) ) return new WP_Error( 'dependency_snapshot_changed', 'Definition changed during observation.' );
					$fields = self::decoded( $r['meta_fields'] ?? array() );
					if ( is_array( $fields ) ) self::fields( $edges, $key, $fields );
					$args = self::decoded( $r['args'] ?? array() );
					if ( 'relation' === $family && is_array( $args ) ) foreach ( array( 'parent_object', 'child_object' ) as $control ) {
						$parts = explode( '::', (string) ( $args[$control] ?? '' ) );
						$kind = array( 'posts'=>'post_type', 'terms'=>'taxonomy', 'cct'=>'content_type' )[$parts[0]] ?? '';
						if ( count( $parts ) === 2 && $kind ) self::edge( $edges, $key, $kind, 'slug', $parts[1], $control, 'relation_object_binding' );
					}
				}
				$coverage[$family] = 'selected_native_definition_references';
			}
		}
		if ( isset( $coverage['query'] ) && class_exists( '\\Jet_Engine\\Query_Builder\\Manager', false ) ) {
			$q = \Jet_Engine\Query_Builder\Manager::instance();
			foreach ( $q->data->get_raw() as $r ) {
				$key = 'query:' . $r['id']; if ( ! isset( $nodes[$key] ) ) continue;
				if ( $nodes[$key]['definition_sha256'] !== hash( 'sha256', serialize( $r ) ) ) return new WP_Error( 'dependency_snapshot_changed', 'Query changed during observation.' );
				$a = self::decoded( $r['args'] ); $type = $a['query_type'] ?? '';
				$b = $a[$type] ?? array(); $dynamic = $a['__dynamic_' . $type] ?? array();
				if ( ! is_array( $b ) ) continue;
				if ( 'posts' === $type && empty( $dynamic['post_type'] ) ) foreach ( (array) ( $b['post_type'] ?? array() ) as $i=>$v ) self::edge( $edges, $key, 'post_type', 'slug', $v, 'posts.post_type.' . $i, 'query_post_type_control' );
				if ( 'terms' === $type && empty( $dynamic['taxonomy'] ) ) foreach ( (array) ( $b['taxonomy'] ?? array() ) as $i=>$v ) self::edge( $edges, $key, 'taxonomy', 'slug', $v, 'terms.taxonomy.' . $i, 'query_taxonomy_control' );
				if ( 'posts' === $type && empty( $dynamic['tax_query'] ) ) foreach ( (array) ( $b['tax_query'] ?? array() ) as $i=>$v ) if ( is_array( $v ) ) self::edge( $edges, $key, 'taxonomy', 'slug', $v['taxonomy'] ?? '', 'posts.tax_query.' . $i . '.taxonomy', 'query_tax_clause_control' );
				if ( 'merged-query' === $type && empty( $dynamic['queries'] ) ) foreach ( (array) ( $b['queries'] ?? array() ) as $i=>$v ) if ( is_array( $v ) ) self::edge( $edges, $key, 'query', 'id', $v['query_id'] ?? '', 'merged-query.queries.' . $i . '.query_id', 'merged_query_member' );
			}
			$coverage['query'] = 'selected_native_definition_references';
		}
		foreach ( $nodes as $key=>$row ) {
			$family = $row['family']; if ( ! in_array( $family, array( 'listing', 'component', 'smart_filter' ), true ) ) continue;
			$id = (int) $row['id']; $meta = get_post_meta( $id ); $post = get_post( $id );
			unset( $meta['_edit_lock'], $meta['_edit_last'] ); ksort( $meta, SORT_STRING );
			if ( ! $post || $row['definition_sha256'] !== hash( 'sha256', serialize( array( $post->post_title, $post->post_name, $post->post_status, $post->post_content, $meta ) ) ) ) return new WP_Error( 'dependency_snapshot_changed', 'Post changed during observation.' );
			if ( 'smart_filter' === $family ) {
				$source = $meta['_data_source'][0] ?? '';
				$mapping = array( 'query_builder'=>array('query','id','_query_builder_query'), 'glossary'=>array('glossary','id','_glossary_id'), 'taxonomies'=>array('taxonomy','slug','_source_taxonomy'), 'posts'=>array('post_type','slug','_source_post_type') );
				if ( isset( $mapping[$source] ) ) {
					[$kind,$selector,$control] = $mapping[$source];
					if ( count( $meta[$control] ?? array() ) === 1 ) self::edge( $edges, $key, $kind, $selector, $meta[$control][0], $control, 'filter_selected_data_source' );
				}
			} else {
				$page = self::decoded( $meta['_elementor_page_settings'][0] ?? array() );
				$data = self::decoded( $meta['_listing_data'][0] ?? array() );
				if ( is_array( $page ) && is_array( $data ) ) {
					$source = $page['listing_source'] ?? $data['source'] ?? '';
					if ( ! isset( $page['listing_source'], $data['source'] ) || $page['listing_source'] === $data['source'] ) {
						if ( 'query' === $source && count( $meta['_query_id'] ?? array() ) === 1 ) self::edge( $edges, $key, 'query', 'id', $meta['_query_id'][0], '_query_id', 'listing_selected_source' );
						if ( 'posts' === $source ) self::edge( $edges, $key, 'post_type', 'slug', $page['listing_post_type'] ?? '', 'listing_post_type', 'listing_selected_source' );
						if ( 'terms' === $source ) self::edge( $edges, $key, 'taxonomy', 'slug', $page['listing_tax'] ?? '', 'listing_tax', 'listing_selected_source' );
					}
				}
				$tree = json_decode( (string) ( $meta['_elementor_data'][0] ?? '' ), true );
				if ( is_array( $tree ) ) self::widgets( $edges, $key, $tree );
			}
			$coverage[$family] = 'selected_native_definition_references';
		}
		foreach ( $edges as &$e ) {
			$target = $e['target_family'] . ':' . $e['reference'];
			$matches = 'id' === $e['selector'] ? ( isset( $nodes[$target] ) ? array( $target ) : array() ) : ( $slugs[$e['target_family']][$e['reference']] ?? array() );
			$e['state'] = count( $matches ) === 1 ? 'local_identity_resolved' : ( $matches ? 'ambiguous' : 'outside_inventory_or_missing' );
			$e['to'] = count( $matches ) === 1 ? $matches[0] : null;
			if ( ! $matches && 'slug' === $e['selector'] && ( ( 'post_type' === $e['target_family'] && post_type_exists( $e['reference'] ) ) || ( 'taxonomy' === $e['target_family'] && taxonomy_exists( $e['reference'] ) ) ) ) $e['state'] = 'registered_wordpress_object_outside_inventory';
		} unset( $e );
		usort( $edges, static fn($a,$b) => strcmp( serialize($a), serialize($b) ) );
		$graph = array( 'nodes' => $nodes, 'edges' => $edges, 'coverage' => $coverage, 'family_snapshots' => $snapshots );
		$sha = hash( 'sha256', serialize( $graph ) );
		if ( isset( $input['snapshot_sha256'] ) && $input['snapshot_sha256'] !== $sha ) return new WP_Error( 'dependency_snapshot_stale', 'Refresh graph observation.' );
		$root = $input['root'] ?? null;
		if ( null !== $root && ( ! is_string( $root ) || ! isset( $nodes[$root] ) ) ) return new WP_Error( 'dependency_root_missing', 'Exact local resource required.' );
		$result = array( 'contract'=>'mad4b.resource-dependencies.v1', 'snapshot_sha256'=>$sha, 'node_count'=>count($nodes), 'edge_count'=>count($edges), 'coverage'=>$coverage, 'complete_graph'=>false, 'cross_site_identity_verified'=>false, 'authorizing'=>false );
		$result['states'] = array_count_values( array_column( $edges, 'state' ) );
		$result['edge_families'] = array();
		foreach ( $edges as $e ) { $k = $nodes[$e['from']]['family'] . '->' . $e['target_family']; $result['edge_families'][$k] = ( $result['edge_families'][$k] ?? 0 ) + 1; }
		if ( null !== $root ) {
			$seen = array( $root=>true ); $queue = array( $root ); $reverse = array();
			foreach ( $edges as $e ) if ( null !== $e['to'] ) $reverse[$e['to']][] = $e['from'];
			for ( $i=0; $i<count($queue); ++$i ) foreach ( $reverse[$queue[$i]] ?? array() as $n ) if ( ! isset($seen[$n]) ) { $seen[$n]=true; $queue[]=$n; }
			$result['root'] = $root; $result['dependent_nodes'] = array_slice($queue,1);
			$result['direct_references'] = array_values(array_filter($edges,static fn($e)=>$e['from']===$root||$e['to']===$root));
		}
		return $result;
	}
}
