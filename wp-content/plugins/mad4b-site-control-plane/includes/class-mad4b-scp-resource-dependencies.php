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
	private static function widgets( array &$edges, $from, array $nodes, array $widget_contracts, array &$signals, $path = 'elements' ) {
		foreach ( $nodes as $i => $n ) {
			if ( ! is_array( $n ) ) continue;
			$p = $path . '.' . $i;
			$s = $n['settings'] ?? array();
			if ( 'jet-listing-grid' === ( $n['widgetType'] ?? '' ) && is_array( $s ) ) {
				if ( empty( $s['__dynamic__']['lisitng_id'] ) ) self::edge( $edges, $from, 'listing', 'id', $s['lisitng_id'] ?? '', $p . '.lisitng_id', 'listing_grid_native_control' );
				if ( filter_var( $s['custom_query'] ?? false, FILTER_VALIDATE_BOOLEAN ) && empty( $s['__dynamic__']['custom_query_id'] ) ) self::edge( $edges, $from, 'query', 'id', $s['custom_query_id'] ?? '', $p . '.custom_query_id', 'listing_grid_enabled_query' );
			}
			if ( is_array( $s ) ) {
				$type = $n['widgetType'] ?? '';
				if ( isset( $widget_contracts[$type]['filter_id'] ) && empty( $s['__dynamic__']['filter_id'] ) ) foreach ( (array) ( $s['filter_id'] ?? array() ) as $i=>$id ) self::edge( $edges, $from, 'smart_filter', 'id', $id, $p . '.filter_id.' . $i, 'registered_widget_filter_control' );
				if ( isset( $widget_contracts[$type]['content_provider'] ) && ! empty( $s['content_provider'] ) && is_string( $s['content_provider'] ) ) {
					$key = $s['content_provider']; $signals['provider_references'][$key] = ( $signals['provider_references'][$key] ?? 0 ) + 1;
				}
				$signals['dynamic_bindings'] += is_array( $s['__dynamic__'] ?? null ) ? count( $s['__dynamic__'] ) : 0;
			}
			if ( is_array( $n['elements'] ?? null ) ) self::widgets( $edges, $from, $n['elements'], $widget_contracts, $signals, $p . '.elements' );
		}
	}
	/** Dependency-first ordering of observed local edges only. Residual includes cycles and their consumers. */
	public static function order( array $nodes, array $edges ) {
		$requires = array_fill_keys( $nodes, array() ); $dependents = $requires;
		foreach ( $edges as $e ) {
			$a = $e['from'] ?? null; $b = $e['to'] ?? null;
			if ( null === $a || null === $b || ! isset( $requires[$a], $requires[$b] ) ) continue;
			$requires[$a][$b] = true; $dependents[$b][$a] = true;
		}
		$ready = array(); $layers = array(); $done = array();
		foreach ( $requires as $n=>$deps ) if ( ! $deps ) $ready[] = $n;
		while ( $ready ) {
			sort( $ready, SORT_STRING ); $layers[] = $ready; $next = array();
			foreach ( $ready as $n ) {
				$done[$n] = true;
				foreach ( $dependents[$n] as $consumer=>$_ ) {
					unset( $requires[$consumer][$n] );
					if ( ! $requires[$consumer] ) $next[$consumer] = true;
				}
			}
			$ready = array_keys( $next );
		}
		$residual = array_diff_key( $requires, $done );
		// Tarjan on the residual distinguishes real cycles from blocked downstream consumers.
		$idx = array(); $low = array(); $stack = array(); $on = array(); $cycles = array(); $serial = 0;
		$visit = static function($n) use (&$visit,&$idx,&$low,&$stack,&$on,&$cycles,&$serial,$residual) {
			$idx[$n] = $low[$n] = $serial++; $stack[] = $n; $on[$n] = true;
			foreach ( $residual[$n] as $b=>$_ ) {
				if ( ! isset( $idx[$b] ) ) { $visit($b); $low[$n] = min($low[$n],$low[$b]); }
				elseif ( isset($on[$b]) ) $low[$n] = min($low[$n],$idx[$b]);
			}
			if ( $low[$n] === $idx[$n] ) {
				$group = array(); do { $b = array_pop($stack); unset($on[$b]); $group[] = $b; } while ( $b !== $n );
				if ( count($group)>1 || isset($residual[$n][$n]) ) { sort($group,SORT_STRING); $cycles[]=$group; }
			}
		};
		foreach ( array_keys($residual) as $n ) if (!isset($idx[$n])) $visit($n);
		$cycle_nodes = array(); foreach ($cycles as $group) foreach($group as $n) $cycle_nodes[$n]=true;
		$blocked = array_keys(array_diff_key($residual,$cycle_nodes)); sort($blocked,SORT_STRING);
		usort($cycles,static fn($a,$b)=>strcmp($a[0],$b[0]));
		return array('layers'=>$layers,'ordered_count'=>count($done),'cycles'=>$cycles,'cycle_node_count'=>count($cycle_nodes),'blocked_by_cycle'=>$blocked,'execution_ready'=>false);
	}

	public static function inspect( array $input = array() ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'dependency_access_denied', 'Administrator required.' );
		$registry = MAD4B_SCP_Resource_Registry::discover(); if ( is_wp_error( $registry ) ) return $registry;
		$nodes = array(); $slugs = array(); $edges = array(); $coverage = array(); $snapshots = array();
		$signals = array( 'provider_references'=>array(), 'dynamic_bindings'=>0 );
		$widget_contracts = array();
		if ( function_exists('jet_smart_filters') && class_exists('\\Elementor\\Plugin',false) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name=>$w ) {
				if ( ! is_a( $w, 'Elementor\\Jet_Smart_Filters_Base_Widget' ) ) continue;
				$c = $w->get_controls();
				if ( ( $c['filter_id']['query']['post_type'] ?? null ) === jet_smart_filters()->post_type->slug() ) $widget_contracts[$name]['filter_id'] = true;
				if ( isset( $c['content_provider'] ) ) $widget_contracts[$name]['content_provider'] = true;
			}
		}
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
		foreach ( array( 'content_type'=>'Jet_Engine\\Modules\\Custom_Content_Types\\Module', 'data_store'=>'Jet_Engine\\Modules\\Data_Stores\\Module' ) as $family=>$class ) {
			if ( ! isset( $coverage[$family] ) || ! class_exists( $class, false ) ) continue;
			$m = $class::instance(); $d = 'content_type' === $family ? ( $m->manager->data ?? null ) : ( $m->data ?? null );
			if ( ! $d ) continue;
			foreach ( $d->get_raw() as $r ) {
				$key = $family . ':' . $r['id']; if ( ! isset( $nodes[$key] ) ) continue;
				if ( $nodes[$key]['definition_sha256'] !== hash( 'sha256', serialize( $r ) ) ) return new WP_Error( 'dependency_snapshot_changed', 'Module resource changed during observation.' );
				$a = self::decoded( $r['args'] ?? array() );
				if ( 'content_type' === $family ) {
					$f = self::decoded( $r['meta_fields'] ?? array() );
					if ( is_array( $f ) ) self::fields( $edges, $key, $f );
				} elseif ( is_array( $a ) ) {
					if ( filter_var( $a['is_cct'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) self::edge( $edges, $key, 'content_type', 'slug', $a['related_cct'] ?? '', 'related_cct', 'store_cct_binding' );
					if ( filter_var( $a['store_on_view'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) self::edge( $edges, $key, 'post_type', 'slug', $a['on_post_type'] ?? '', 'on_post_type', 'store_on_view_binding' );
				}
				self::edge( $edges, $key, 'jetengine_module', 'id', 'content_type' === $family ? 'custom-content-types' : 'data-stores', 'runtime_module', 'native_module_owner' );
			}
			$coverage[$family] = 'selected_native_definition_references';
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
						if ( in_array( $source, array('custom_content_type','custom_content_type_repeater'), true ) ) self::edge( $edges, $key, 'content_type', 'slug', $page['cct_type'] ?? $page['listing_post_type'] ?? '', 'cct_type', 'listing_cct_source' );
					}
				}
				$tree = json_decode( (string) ( $meta['_elementor_data'][0] ?? '' ), true );
				if ( is_array( $tree ) ) self::widgets( $edges, $key, $tree, $widget_contracts, $signals );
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
		$graph = array( 'signals' => $signals, 'widget_contracts' => $widget_contracts, 'nodes' => $nodes, 'edges' => $edges, 'coverage' => $coverage, 'family_snapshots' => $snapshots );
		$sha = hash( 'sha256', serialize( $graph ) );
		if ( isset( $input['snapshot_sha256'] ) && $input['snapshot_sha256'] !== $sha ) return new WP_Error( 'dependency_snapshot_stale', 'Refresh graph observation.' );
		$root = $input['root'] ?? null;
		if ( null !== $root && ( ! is_string( $root ) || ! isset( $nodes[$root] ) ) ) return new WP_Error( 'dependency_root_missing', 'Exact local resource required.' );
		$result = array( 'contract'=>'mad4b.resource-dependencies.v1', 'snapshot_sha256'=>$sha, 'node_count'=>count($nodes), 'edge_count'=>count($edges), 'coverage'=>$coverage, 'complete_graph'=>false, 'cross_site_identity_verified'=>false, 'authorizing'=>false );
		$order = self::order(array_keys($nodes),$edges);
		$result['order_summary'] = array('layers'=>count($order['layers']),'ordered_count'=>$order['ordered_count'],'cycle_groups'=>count($order['cycles']),'cycle_nodes'=>$order['cycle_node_count'],'blocked_by_cycle'=>count($order['blocked_by_cycle']),'execution_ready'=>false);
		$result['states'] = array_count_values( array_column( $edges, 'state' ) );
		$result['edge_families'] = array();
		$result['widget_contract_count'] = count($widget_contracts);
		if ( true === ( $input['include_diagnostics'] ?? false ) ) {
			$result['cycle_groups'] = $order['cycles'];
			$result['layer_sizes'] = array_map('count',$order['layers']);
			$result['unresolved_references'] = array_values(array_filter($edges,static fn($e)=>in_array($e['state'],array('outside_inventory_or_missing','ambiguous'),true)));
		}
		$result['dynamic_binding_observations'] = $signals['dynamic_bindings'];
		$result['provider_reference_counts'] = $signals['provider_references'];
		$result['unresolved_by_family'] = array();
		foreach ( $edges as $e ) if ( 'outside_inventory_or_missing' === $e['state'] || 'ambiguous' === $e['state'] ) {
			$k = $nodes[$e['from']]['family'] . '->' . $e['target_family'];
			$result['unresolved_by_family'][$k] = ($result['unresolved_by_family'][$k] ?? 0) + 1;
		}
		foreach ( $edges as $e ) { $k = $nodes[$e['from']]['family'] . '->' . $e['target_family']; $result['edge_families'][$k] = ( $result['edge_families'][$k] ?? 0 ) + 1; }
		if ( null !== $root ) {
			$seen = array( $root=>true ); $queue = array( $root ); $reverse = array();
			foreach ( $edges as $e ) if ( null !== $e['to'] ) $reverse[$e['to']][] = $e['from'];
			for ( $i=0; $i<count($queue); ++$i ) foreach ( $reverse[$queue[$i]] ?? array() as $n ) if ( ! isset($seen[$n]) ) { $seen[$n]=true; $queue[]=$n; }
			$forward = array(); foreach($edges as $e) if(null!==$e['to']) $forward[$e['from']][]=$e['to'];
			$requirements=array($root=>true);$pending=array($root);
			for($i=0;$i<count($pending);++$i) foreach($forward[$pending[$i]]??array() as $n) if(!isset($requirements[$n])){$requirements[$n]=true;$pending[]=$n;}
			$result['required_nodes']=array_slice($pending,1);
			$result['observed_requirement_order']=self::order(array_keys($requirements),$edges);
			$result['root'] = $root; $result['dependent_nodes'] = array_slice($queue,1);
			$result['direct_references'] = array_values(array_filter($edges,static fn($e)=>$e['from']===$root||$e['to']===$root));
		}
		return $result;
	}
}
