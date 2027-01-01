<?php
/**
 * Plugin Name: MAD4B Single Tour Government Itinerary Ordering
 * Description: Orders JetEngine Query 182 (single_tour_government) terms chronologically by tour itinerary in both WP_Term_Query and post-item filters while preserving direct country-child cities.
 * Version: 1.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mad4b_resolve_governorate_term_id' ) ) {
	/**
	 * Resolve a destination term ID or slug/key to an assigned destination term ID.
	 */
	function mad4b_resolve_governorate_term_id( $value, array $gov_map, array $gov_by_slug ) {
		if ( is_numeric( $value ) ) {
			$tid = (int) $value;
			if ( isset( $gov_map[ $tid ] ) ) {
				return $tid;
			}
			$t = get_term( $tid, 'destinations' );
			if ( $t && ! is_wp_error( $t ) ) {
				$parent = (int) $t->parent;
				while ( $parent > 0 ) {
					if ( isset( $gov_map[ $parent ] ) ) {
						return $parent;
					}
					$pt     = get_term( $parent, 'destinations' );
					$parent = ( $pt && ! is_wp_error( $pt ) ) ? (int) $pt->parent : 0;
				}
			}
			return 0;
		}
		$key = strtolower( trim( (string) $value ) );
		if ( '' === $key || 'none' === $key || 'train' === $key || 'nile_cruise' === $key ) {
			return 0;
		}
		$norm = sanitize_title( $key );
		if ( isset( $gov_by_slug[ $norm ] ) ) {
			return $gov_by_slug[ $norm ];
		}
		foreach ( $gov_by_slug as $slug => $tid ) {
			if ( false !== strpos( $slug, $norm ) || false !== strpos( $norm, $slug ) ) {
				return $tid;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'mad4b_get_tour_governorate_itinerary_order' ) ) {
	/**
	 * Compute chronological destination term IDs (state_governorate + direct country-child cities) for a tour post.
	 */
	function mad4b_get_tour_governorate_itinerary_order( $tour_id ) {
		$tour_id = (int) $tour_id;
		if ( $tour_id <= 0 ) {
			return array();
		}
		$terms = wp_get_post_terms( $tour_id, 'destinations', array( 'fields' => 'all' ) );
		if ( is_wp_error( $terms ) || count( $terms ) < 2 ) {
			return array();
		}
		$gov_map     = array();
		$gov_by_slug = array();
		foreach ( $terms as $term ) {
			$dtype = (string) get_term_meta( $term->term_id, 'destination_type', true );
			$is_ok = ( 'state_governorate' === $dtype );
			if ( ! $is_ok && 'city' === $dtype && (int) $term->parent > 0 ) {
				$is_ok = ( 'country' === (string) get_term_meta( (int) $term->parent, 'destination_type', true ) );
			}
			if ( $is_ok ) {
				$gov_map[ (int) $term->term_id ]            = $term;
				$gov_by_slug[ sanitize_title( $term->slug ) ] = (int) $term->term_id;
				$gov_by_slug[ sanitize_title( $term->name ) ] = (int) $term->term_id;
			}
		}
		if ( count( $gov_map ) < 2 ) {
			return array();
		}

		$ordered = array();
		$push    = static function ( $tid ) use ( &$ordered, $gov_map ) {
			$tid = (int) $tid;
			if ( $tid > 0 && isset( $gov_map[ $tid ] ) && ! in_array( $tid, $ordered, true ) ) {
				$ordered[] = $tid;
			}
		};

		// 1. Primary source: _mad4b_itinerary_overnight_projection_v1['days']
		$proj = get_post_meta( $tour_id, '_mad4b_itinerary_overnight_projection_v1', true );
		if ( is_array( $proj ) && ! empty( $proj['days'] ) && is_array( $proj['days'] ) ) {
			$days = $proj['days'];
			usort(
				$days,
				static function ( $a, $b ) {
					return ( (int) ( $a['day'] ?? 0 ) ) <=> ( (int) ( $b['day'] ?? 0 ) );
				}
			);
			foreach ( $days as $d ) {
				if ( ! empty( $d['destination'] ) ) {
					$push( mad4b_resolve_governorate_term_id( $d['destination'], $gov_map, $gov_by_slug ) );
				}
			}
		}

		// 2. Secondary source: itinerary_item repeater (transport from/to & overnight destination)
		$items = get_post_meta( $tour_id, 'itinerary_item', true );
		if ( is_array( $items ) && ! empty( $items ) ) {
			usort(
				$items,
				static function ( $a, $b ) {
					return ( (int) ( $a['itinerary_item_number'] ?? 0 ) ) <=> ( (int) ( $b['itinerary_item_number'] ?? 0 ) );
				}
			);
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) {
					continue;
				}
				foreach ( array( 'itinerary_item_mad4b_transport_from_term_v1', 'itinerary_item_mad4b_overnight_destination', 'itinerary_item_mad4b_transport_to_term_v1' ) as $key ) {
					if ( ! empty( $it[ $key ] ) ) {
						$push( mad4b_resolve_governorate_term_id( $it[ $key ], $gov_map, $gov_by_slug ) );
					}
				}
			}
		}

		// 3. Preserve any remaining assigned terms so none are ever dropped.
		foreach ( array_keys( $gov_map ) as $tid ) {
			$push( $tid );
		}

		return $ordered;
	}
}

add_filter(
	'mad4b/destination_demand_rank/enable',
	static function ( $enabled, $query_id, $context ) {
		if ( 182 === (int) $query_id && 'jet-query-builder' === (string) $context ) {
			return false;
		}
		return $enabled;
	},
	10,
	3
);

add_action(
	'jet-engine/query-builder/query/after-query-setup',
	static function ( $query ) {
		if ( ! is_object( $query ) || empty( $query->query_type ) || 'terms' !== $query->query_type ) {
			return;
		}
		$qid  = isset( $query->query_id ) ? (string) $query->query_id : '';
		$dbid = isset( $query->id ) ? (int) $query->id : 0;
		if ( 'single_tour_government' !== $qid && 182 !== $dbid ) {
			return;
		}
		$tour_id = 0;
		if ( ! empty( $query->final_query['queried_object_id'] ) ) {
			$tour_id = (int) $query->final_query['queried_object_id'];
		} elseif ( ! empty( $query->final_query['object_ids'] ) ) {
			$obj_ids = $query->final_query['object_ids'];
			$tour_id = is_array( $obj_ids ) ? ( count( $obj_ids ) === 1 ? (int) reset( $obj_ids ) : 0 ) : (int) $obj_ids;
		}
		if ( $tour_id <= 0 ) {
			return;
		}
		$ordered = mad4b_get_tour_governorate_itinerary_order( $tour_id );
		if ( count( $ordered ) >= 2 ) {
			$query->final_query['include'] = $ordered;
			$query->final_query['orderby'] = 'include';
			$query->final_query['order']   = 'ASC';
			unset( $query->final_query['object_ids'] );
		}
	},
	PHP_INT_MAX - 1,
	1
);

// Re-apply chronological itinerary order AFTER MAD4B_QUERY182_DIRECT_CITY_V1 (@20)
// and any other query/items filters so country-child cities are preserved AND ordered.
add_filter(
	'jet-engine/query-builder/query/items',
	static function ( $items, $query ) {
		if ( ! is_array( $items ) || count( $items ) < 2 || ! is_object( $query ) ) {
			return $items;
		}
		$qtype = method_exists( $query, 'get_query_type' ) ? (string) $query->get_query_type() : (string) ( $query->query_type ?? '' );
		if ( 'terms' !== $qtype ) {
			return $items;
		}
		$qid  = isset( $query->query_id ) ? (string) $query->query_id : '';
		$dbid = isset( $query->id ) ? (int) $query->id : 0;
		if ( 'single_tour_government' !== $qid && 182 !== $dbid ) {
			return $items;
		}
		$tour_id = 0;
		if ( ! empty( $query->final_query['queried_object_id'] ) ) {
			$tour_id = (int) $query->final_query['queried_object_id'];
		} elseif ( ! empty( $query->final_query['object_ids'] ) ) {
			$obj_ids = $query->final_query['object_ids'];
			$tour_id = is_array( $obj_ids ) ? ( count( $obj_ids ) === 1 ? (int) reset( $obj_ids ) : 0 ) : (int) $obj_ids;
		}
		if ( $tour_id <= 0 ) {
			$tour_id = (int) get_the_ID();
		}
		if ( $tour_id <= 0 ) {
			return $items;
		}
		$ordered = mad4b_get_tour_governorate_itinerary_order( $tour_id );
		if ( count( $ordered ) < 2 ) {
			return $items;
		}
		$rank = array_flip( $ordered );
		$orig = array();
		foreach ( $items as $idx => $it ) {
			$orig[ $idx ] = $it;
		}
		$keys = array_keys( $orig );
		usort(
			$keys,
			static function ( $ka, $kb ) use ( $orig, $rank ) {
				$ta = ( $orig[ $ka ] instanceof WP_Term ) ? (int) $orig[ $ka ]->term_id : 0;
				$tb = ( $orig[ $kb ] instanceof WP_Term ) ? (int) $orig[ $kb ]->term_id : 0;
				$ra = $rank[ $ta ] ?? PHP_INT_MAX;
				$rb = $rank[ $tb ] ?? PHP_INT_MAX;
				if ( $ra !== $rb ) {
					return $ra <=> $rb;
				}
				return $ka <=> $kb;
			}
		);
		$sorted = array();
		foreach ( $keys as $k ) {
			$sorted[] = $orig[ $k ];
		}
		return $sorted;
	},
	PHP_INT_MAX - 1,
	2
);
