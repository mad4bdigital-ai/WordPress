<?php
/**
 * Plugin Name: MAD4B Single Tour Government Itinerary Ordering
 * Description: Orders JetEngine Query 182 (single_tour_government) terms chronologically by tour itinerary using native WP_Term_Query orderby=include.
 * Version: 1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mad4b_resolve_governorate_term_id' ) ) {
	/**
	 * Resolve a destination term ID or slug/key to an assigned state_governorate term ID.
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
	 * Compute chronological state_governorate term IDs for a tour post.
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
			$dtype = get_term_meta( $term->term_id, 'destination_type', true );
			if ( 'state_governorate' === $dtype ) {
				$gov_map[ (int) $term->term_id ] = $term;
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

		// 3. Preserve any remaining assigned state_governorate terms so none are ever dropped.
		foreach ( array_keys( $gov_map ) as $tid ) {
			$push( $tid );
		}

		return $ordered;
	}
}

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
		if ( empty( $query->final_query['object_ids'] ) ) {
			return;
		}
		$obj_ids = $query->final_query['object_ids'];
		$tour_id = is_array( $obj_ids ) ? ( count( $obj_ids ) === 1 ? (int) reset( $obj_ids ) : 0 ) : (int) $obj_ids;
		if ( $tour_id <= 0 ) {
			return;
		}
		$ordered = mad4b_get_tour_governorate_itinerary_order( $tour_id );
		if ( count( $ordered ) >= 2 ) {
			$query->final_query['include'] = $ordered;
			$query->final_query['orderby'] = 'include';
			$query->final_query['order']   = 'ASC';
		}
	},
	20,
	1
);

add_action(
	'wp_head',
	static function () {
		echo '<style id="mad4b-dest-flex-css">'
			. '.jet-listing-grid__items.jet-listing-grid--48562,'
			. '.jet-listing-grid__items.jet-listing-grid--48648,'
			. '.jet-listing-grid__items.jet-listing-grid--56174,'
			. '.jet-listing-grid__items.jet-listing-grid--56177{'
			. 'display:flex!important;flex-wrap:wrap!important;align-items:center!important;gap:3px!important;margin:0!important;padding:0!important}'
			. '.jet-listing-grid__items.jet-listing-grid--48562>.jet-listing-grid__item,'
			. '.jet-listing-grid__items.jet-listing-grid--48648>.jet-listing-grid__item,'
			. '.jet-listing-grid__items.jet-listing-grid--56174>.jet-listing-grid__item,'
			. '.jet-listing-grid__items.jet-listing-grid--56177>.jet-listing-grid__item{'
			. 'flex:0 0 auto!important;width:auto!important;max-width:none!important;margin:0!important;padding:0!important}'
			. '</style>' . "\n";
	},
	99
);
