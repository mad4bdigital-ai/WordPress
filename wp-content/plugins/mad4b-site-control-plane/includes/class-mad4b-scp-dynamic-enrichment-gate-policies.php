<?php
/**
 * Per-Post-Type Gate Policies & Extraction Profiles for Dynamic Enrichment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-mad4b-scp-dynamic-enrichment-gate-policies-admin.php';

class MAD4B_SCP_Dynamic_Enrichment_Gate_Policies {

	use MAD4B_SCP_Dynamic_Enrichment_Gate_Policies_Admin_Trait;

	const OPTION_KEY   = 'mad4b_scp_enrichment_gate_policies_v1';
	const TRACKS_OPTION_KEY  = 'mad4b_scp_enrichment_quality_tracks_v1';
	const ALIASES_OPTION_KEY = 'mad4b_scp_enrichment_field_aliases_v1';
	const NONCE_ACTION = 'mad4b_scp_gate_policy_action';
	const DEFAULT_BLOCKED = array( 'supplier_cost', 'property_rate', 'property-rates', 'markup', 'fx_rate', 'auto_assign_package_levels' );
	const DEFAULT_SEO_FIELDS = array( 'rank_math_focus_keyword', 'rank_math_title', 'rank_math_description', 'rank_math_seo_score' );
	const DEFAULT_MEDIA_FIELDS = array( 'featured_image', 'featured_image_alt' );
	const DEFAULT_WPML_LANGS   = array( 'en', 'ar', 'es', 'it', 'de', 'fr' );

	public static function register() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_action( 'admin_post_mad4b_scp_gate_policy_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mad4b_scp_gate_policy_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_mad4b_scp_gate_policy_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_post_mad4b_scp_quality_track_save', array( __CLASS__, 'handle_track_save' ) );
		add_action( 'admin_post_mad4b_scp_quality_track_delete', array( __CLASS__, 'handle_track_delete' ) );
		add_action( 'admin_post_mad4b_scp_field_alias_save', array( __CLASS__, 'handle_alias_save' ) );
		add_action( 'admin_post_mad4b_scp_field_alias_delete', array( __CLASS__, 'handle_alias_delete' ) );
	}

	public static function default_policies() {
		return array(
			'properties' => array(
				'post_type'            => 'properties',
				'label'                => 'Properties (Nile Cruises, Hotels, Dahabiyas)',
				'required_fields'      => array( 'vessel_name', 'vessel_subtype', 'reported_stars', 'cabins_count', 'amenities', 'board_type', 'destinations', 'evidence_source' ),
				'recommended_fields'   => array( 'cabin_size_sqm', 'cabin_breakdown', 'balcony_type', 'decks', 'elevator', 'sail_schedule', 'renovation_reported', 'operator', 'review_scores', 'accessibility', 'good_for', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'tours-and-activities' => array(
				'post_type'            => 'tours-and-activities',
				'label'                => 'Tours & Activities',
				'required_fields'      => array( 'tour_title', 'tour_type', 'destinations', 'duration', 'inclusions', 'exclusions', 'itinerary_highlights', 'evidence_source' ),
				'recommended_fields'   => array( 'guide_languages', 'pickup_policy', 'accessibility', 'good_for', 'best_season', 'review_scores', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'transportations' => array(
				'post_type'            => 'transportations',
				'label'                => 'Transportations',
				'required_fields'      => array( 'service_name', 'vehicle_type', 'capacity_passengers', 'route_destinations', 'amenities', 'evidence_source' ),
				'recommended_fields'   => array( 'luggage_capacity', 'vehicle_class', 'schedule_days', 'accessibility', 'operator', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'units' => array(
				'post_type'            => 'units',
				'label'                => 'Units (Cabins / Rooms / Suites)',
				'required_fields'      => array( 'unit_name', 'unit_type', 'max_occupancy', 'bed_config', 'size_sqm', 'amenities', 'evidence_source' ),
				'recommended_fields'   => array( 'balcony_type', 'view_type', 'board_type', 'bathroom_features', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'stations' => array(
				'post_type'            => 'stations',
				'label'                => 'Stations (Rail, Bus, Airport, Port)',
				'required_fields'      => array( 'station_name', 'station_type', 'city_or_governorate', 'coordinates_or_location', 'evidence_source' ),
				'recommended_fields'   => array( 'operator', 'served_lines', 'amenities', 'accessibility', 'opening_hours', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'train_line' => array(
				'post_type'            => 'train_line',
				'label'                => 'Train Lines',
				'required_fields'      => array( 'line_name', 'operator', 'origin_station', 'destination_station', 'stops_list', 'evidence_source' ),
				'recommended_fields'   => array( 'train_classes', 'typical_duration', 'frequency_or_schedule', 'amenities', 'accessibility', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'shared-vehicle-lines' => array(
				'post_type'            => 'shared-vehicle-lines',
				'label'                => 'Shared Vehicle Lines',
				'required_fields'      => array( 'line_name', 'vehicle_type', 'origin', 'destination', 'stops_list', 'evidence_source' ),
				'recommended_fields'   => array( 'operator', 'schedule_days', 'typical_duration', 'amenities', 'capacity_passengers', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'help-center' => array(
				'post_type'            => 'help-center',
				'label'                => 'Help Center Articles',
				'required_fields'      => array( 'article_title', 'topic_category', 'answer_summary', 'last_verified_date', 'evidence_source' ),
				'recommended_fields'   => array( 'related_post_types', 'faq_items', 'official_authority', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'tour-rates' => array(
				'post_type'            => 'tour-rates',
				'label'                => 'Tour Rates (Structure & Linkage Only — No Prices)',
				'required_fields'      => array( 'rate_label', 'linked_tour_or_property', 'rate_scope_type', 'evidence_source' ),
				'recommended_fields'   => array( 'season_notes', 'occupancy_basis', 'board_type', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => true,
			),
			'default' => array(
				'post_type'            => 'default',
				'label'                => 'Default Fallback (All Other Post Types)',
				'required_fields'      => array( 'entity_name', 'category_or_type', 'summary_facts', 'evidence_source' ),
				'recommended_fields'   => array( 'destinations', 'secondary_source', 'review_scores' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 60,
				'strict_mode'          => false,
			),
		);
	}

	public static function get_policies() {
		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			$defaults = self::default_policies();
			update_option( self::OPTION_KEY, $defaults, false );
			return $defaults;
		}
		return $stored;
	}

	public static function get_policy_for_post_type( $post_type ) {
		$pt       = sanitize_key( (string) $post_type );
		$policies = self::get_policies();
		if ( $pt !== '' && isset( $policies[ $pt ] ) && is_array( $policies[ $pt ] ) ) {
			return $policies[ $pt ];
		}
		return isset( $policies['default'] ) ? $policies['default'] : self::default_policies()['default'];
	}

	public static function parse_field_list( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/[\r\n,;]+/', (string) $raw );
		}
		$out = array();
		foreach ( (array) $parts as $p ) {
			$k = strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( (string) $p ) ) );
			if ( $k !== '' && ! in_array( $k, $out, true ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	public static function upsert_policy( array $input ) {
		$pt = sanitize_key( (string) ( $input['post_type'] ?? '' ) );
		if ( $pt === '' ) {
			return new WP_Error( 'invalid_post_type', 'Post type key is required.' );
		}
		$req = self::parse_field_list( $input['required_fields'] ?? array() );
		if ( empty( $req ) ) {
			return new WP_Error( 'empty_required_fields', 'At least one required field is needed.' );
		}
		$rec = self::parse_field_list( $input['recommended_fields'] ?? array() );
		$blk = self::parse_field_list( $input['blocked_fields'] ?? array() );
		foreach ( self::DEFAULT_BLOCKED as $guard ) {
			if ( ! in_array( $guard, $blk, true ) ) {
				$blk[] = $guard;
			}
		}
		$policy = array(
			'post_type'            => $pt,
			'label'                => sanitize_text_field( (string) ( $input['label'] ?? $pt ) ),
			'required_fields'      => $req,
			'recommended_fields'   => $rec,
			'blocked_fields'       => $blk,
			'min_sources'          => max( 1, min( 5, (int) ( $input['min_sources'] ?? 1 ) ) ),
			'min_completeness_pct' => max( 0, min( 100, (int) ( $input['min_completeness_pct'] ?? 70 ) ) ),
			'strict_mode'          => ! empty( $input['strict_mode'] ),
		);
		$policies = self::get_policies();
		$prev     = isset( $policies[ $pt ] ) && is_array( $policies[ $pt ] ) ? $policies[ $pt ] : array();
		$override_keys = array();
		foreach ( self::get_quality_tracks() as $tr ) {
			if ( ! empty( $tr['policy_fields_key'] ) ) { $override_keys[] = sanitize_key( (string) $tr['policy_fields_key'] ); }
			if ( ! empty( $tr['policy_min_score_key'] ) ) { $override_keys[] = sanitize_key( (string) $tr['policy_min_score_key'] ); }
		}
		foreach ( array_unique( $override_keys ) as $ok ) {
			if ( array_key_exists( $ok, $input ) ) {
				$policy[ $ok ] = $input[ $ok ];
			} elseif ( array_key_exists( $ok, $prev ) ) {
				$policy[ $ok ] = $prev[ $ok ];
			}
		}
		$policies[ $pt ] = $policy;
		update_option( self::OPTION_KEY, $policies, false );
		return $policy;
	}

	public static function delete_policy( $post_type ) {
		$pt = sanitize_key( (string) $post_type );
		if ( $pt === '' || $pt === 'default' ) {
			return new WP_Error( 'cannot_delete_default', 'The default fallback policy cannot be deleted.' );
		}
		$policies = self::get_policies();
		if ( isset( $policies[ $pt ] ) ) {
			unset( $policies[ $pt ] );
			update_option( self::OPTION_KEY, $policies, false );
		}
		return true;
	}

	public static function seed_default_quality_tracks() {
		return array(
			'seo' => array(
				'id'                  => 'seo',
				'label'               => 'Rank Math SEO',
				'mode'                => 'fields',
				'enabled'             => true,
				'fields'              => self::DEFAULT_SEO_FIELDS,
				'aliases'             => array(),
				'score_field'          => 'rank_math_seo_score',
				'min_score'            => 70,
				'policy_fields_key'    => 'seo_fields',
				'policy_min_score_key' => 'min_seo_score',
				'excluded_post_types'  => array( 'tour-rates' ),
			),
			'media' => array(
				'id'                  => 'media',
				'label'               => 'Media & Alt Text',
				'mode'                => 'fields',
				'enabled'             => true,
				'fields'              => self::DEFAULT_MEDIA_FIELDS,
				'aliases'             => array(
					'featured_image'     => array( '_thumbnail_id', 'gallery' ),
					'featured_image_alt' => array( 'image_alt', 'alt_text' ),
				),
				'score_field'         => '',
				'min_score'           => 0,
				'excluded_post_types' => array(),
			),
			'wpml' => array(
				'id'                  => 'wpml',
				'label'               => 'WPML Translation Parity',
				'mode'                => 'languages',
				'enabled'             => true,
				'fields'               => self::DEFAULT_WPML_LANGS,
				'aliases'              => array(),
				'score_field'          => '',
				'min_score'            => 0,
				'policy_fields_key'    => 'expected_languages',
				'policy_min_score_key' => '',
				'language_sources'     => array(
					array( 'key' => 'wpml_languages', 'type' => 'values' ),
					array( 'key' => 'translations', 'type' => 'keys' ),
				),
				'excluded_post_types'  => array( 'tour-rates' ),
			),
		);
	}

	public static function get_quality_tracks() {
		$stored = get_option( self::TRACKS_OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			$seed = self::seed_default_quality_tracks();
			update_option( self::TRACKS_OPTION_KEY, $seed, false );
			return $seed;
		}
		return $stored;
	}

	public static function upsert_quality_track( array $input ) {
		$id = sanitize_key( (string) ( $input['id'] ?? '' ) );
		if ( $id === '' ) {
			return new WP_Error( 'invalid_track_id', 'Track id is required.' );
		}
		$mode = in_array( (string) ( $input['mode'] ?? 'fields' ), array( 'fields', 'languages' ), true ) ? (string) $input['mode'] : 'fields';
		$track = array(
			'id'                  => $id,
			'label'               => sanitize_text_field( (string) ( $input['label'] ?? $id ) ),
			'mode'                => $mode,
			'enabled'             => ! isset( $input['enabled'] ) || ! empty( $input['enabled'] ),
			'fields'              => self::parse_field_list( $input['fields'] ?? array() ),
			'aliases'             => isset( $input['aliases'] ) && is_array( $input['aliases'] ) ? $input['aliases'] : array(),
			'score_field'         => sanitize_key( (string) ( $input['score_field'] ?? '' ) ),
			'min_score'            => max( 0, min( 100, (int) ( $input['min_score'] ?? 0 ) ) ),
			'policy_fields_key'    => sanitize_key( (string) ( $input['policy_fields_key'] ?? '' ) ),
			'policy_min_score_key' => sanitize_key( (string) ( $input['policy_min_score_key'] ?? '' ) ),
			'language_sources'     => isset( $input['language_sources'] ) && is_array( $input['language_sources'] ) ? array_values( $input['language_sources'] ) : array(),
			'excluded_post_types'  => self::parse_field_list( $input['excluded_post_types'] ?? array() ),
		);
		$tracks        = self::get_quality_tracks();
		$tracks[ $id ] = $track;
		update_option( self::TRACKS_OPTION_KEY, $tracks, false );
		return $track;
	}

	public static function delete_quality_track( $track_id ) {
		$id = sanitize_key( (string) $track_id );
		if ( $id === '' ) {
			return new WP_Error( 'invalid_track_id', 'Track id is required.' );
		}
		$tracks = self::get_quality_tracks();
		if ( isset( $tracks[ $id ] ) ) {
			unset( $tracks[ $id ] );
			update_option( self::TRACKS_OPTION_KEY, $tracks, false );
		}
		return true;
	}

	private static function evaluate_quality_tracks( $post_type, array $policy, array $data ) {
		$pt     = sanitize_key( (string) $post_type );
		$tracks = self::get_quality_tracks();
		$out    = array();
		foreach ( $tracks as $tid => $tr ) {
			if ( empty( $tr['enabled'] ) ) { continue; }
			$excluded = array_map( 'sanitize_key', (array) ( $tr['excluded_post_types'] ?? array() ) );
			if ( in_array( $pt, $excluded, true ) ) {
				$out[ $tid ] = array( 'status' => 'NOT_APPLICABLE', 'met' => 0, 'total' => 0, 'missing' => array(), 'score' => null, 'min_score' => 0 );
				continue;
			}
			$items = (array) ( $tr['fields'] ?? array() );
			$mode  = (string) ( $tr['mode'] ?? 'fields' );
			$min_s       = (int) ( $tr['min_score'] ?? 0 );
			$p_score_key = sanitize_key( (string) ( $tr['policy_min_score_key'] ?? '' ) );
			if ( $p_score_key !== '' && isset( $policy[ $p_score_key ] ) ) {
				$min_s = (int) $policy[ $p_score_key ];
			}
			$p_fields_key = sanitize_key( (string) ( $tr['policy_fields_key'] ?? '' ) );
			if ( $p_fields_key !== '' && isset( $policy[ $p_fields_key ] ) && is_array( $policy[ $p_fields_key ] ) ) {
				$items = $policy[ $p_fields_key ];
			}
			if ( empty( $items ) ) {
				$out[ $tid ] = array( 'status' => 'NOT_APPLICABLE', 'met' => 0, 'total' => 0, 'missing' => array(), 'score' => null, 'min_score' => 0 );
				continue;
			}
			if ( $mode === 'languages' ) {
				$present_l   = array();
				$lang_srcs   = isset( $tr['language_sources'] ) && is_array( $tr['language_sources'] ) ? $tr['language_sources'] : array();
				foreach ( $lang_srcs as $ls ) {
					$lkey  = is_array( $ls ) ? (string) ( $ls['key'] ?? '' ) : (string) $ls;
					$ltype = is_array( $ls ) ? (string) ( $ls['type'] ?? 'values' ) : 'values';
					if ( $lkey !== '' && isset( $data[ $lkey ] ) && is_array( $data[ $lkey ] ) ) {
						$vals      = ( $ltype === 'keys' ) ? array_keys( $data[ $lkey ] ) : $data[ $lkey ];
						$present_l = array_values( array_unique( array_map( 'strtolower', array_map( 'strval', $vals ) ) ) );
						break;
					}
				}
				$miss = array();
				foreach ( $items as $lg ) {
					if ( ! in_array( strtolower( (string) $lg ), $present_l, true ) ) { $miss[] = strtolower( (string) $lg ); }
				}
				$st = empty( $present_l ) ? 'NOT_EVALUATED' : ( empty( $miss ) ? 'PASS' : 'PARTIAL' );
				$out[ $tid ] = array( 'status' => $st, 'met' => count( $items ) - count( $miss ), 'total' => count( $items ), 'present' => $present_l, 'expected' => $items, 'missing' => $miss, 'score' => null, 'min_score' => 0 );
				continue;
			}
			$aliases = isset( $tr['aliases'] ) && is_array( $tr['aliases'] ) ? $tr['aliases'] : array();
			$met = 0; $miss = array();
			foreach ( $items as $f ) {
				$ok = self::field_is_present( $data, $f );
				if ( ! $ok && ! empty( $aliases[ $f ] ) && is_array( $aliases[ $f ] ) ) {
					foreach ( $aliases[ $f ] as $ak ) {
						if ( self::field_is_present( $data, $ak ) ) { $ok = true; break; }
					}
				}
				if ( $ok ) { $met++; } else { $miss[] = $f; }
			}
			$sf    = (string) ( $tr['score_field'] ?? '' );
			$score = ( $sf !== '' && isset( $data[ $sf ] ) && is_numeric( $data[ $sf ] ) ) ? (int) $data[ $sf ] : null;
			$st    = ( $met === count( $items ) && ( $min_s <= 0 || ( $score !== null && $score >= $min_s ) ) ) ? 'PASS' : ( $met === 0 ? 'NOT_EVALUATED' : 'PARTIAL' );
			$out[ $tid ] = array( 'status' => $st, 'met' => $met, 'total' => count( $items ), 'missing' => $miss, 'score' => $score, 'min_score' => $min_s );
		}
		return $out;
	}

	public static function reset_policies() {
		$defaults = self::default_policies();
		update_option( self::OPTION_KEY, $defaults, false );
		return $defaults;
	}

	public static function default_field_aliases() {
		return array(
			'reported_stars' => array(
				'reported_stars_eta',
				'agency_reported_stars',
				'reported_stars_agency',
				'official_site_stars',
				'official_eha_grade_reported',
			),
		);
	}

	public static function get_field_aliases() {
		$raw = get_option( self::ALIASES_OPTION_KEY, null );
		if ( ! is_array( $raw ) ) {
			$raw = self::default_field_aliases();
			update_option( self::ALIASES_OPTION_KEY, $raw, false );
		}
		$out = array();
		foreach ( $raw as $field => $aliases ) {
			$k = sanitize_key( (string) $field );
			if ( $k === '' || ! is_array( $aliases ) ) {
				continue;
			}
			$clean = array();
			foreach ( $aliases as $a ) {
				$ak = sanitize_key( (string) $a );
				if ( $ak !== '' && $ak !== $k && ! in_array( $ak, $clean, true ) ) {
					$clean[] = $ak;
				}
			}
			$out[ $k ] = $clean;
		}
		return $out;
	}

	public static function upsert_field_alias( $field, array $aliases ) {
		$k = sanitize_key( (string) $field );
		if ( $k === '' ) {
			return new WP_Error( 'invalid_field', 'Field key is required.' );
		}
		$all = self::get_field_aliases();
		$clean = array();
		foreach ( $aliases as $a ) {
			$ak = sanitize_key( (string) $a );
			if ( $ak !== '' && $ak !== $k && ! in_array( $ak, $clean, true ) ) {
				$clean[] = $ak;
			}
		}
		$all[ $k ] = $clean;
		update_option( self::ALIASES_OPTION_KEY, $all, false );
		return $all;
	}

	public static function delete_field_alias( $field ) {
		$k   = sanitize_key( (string) $field );
		$all = self::get_field_aliases();
		unset( $all[ $k ] );
		update_option( self::ALIASES_OPTION_KEY, $all, false );
		return $all;
	}

	private static function field_is_present( array $data, $field ) {
		$key        = (string) $field;
		$candidates = array( $key );
		$alias_map  = self::get_field_aliases();
		if ( isset( $alias_map[ $key ] ) && is_array( $alias_map[ $key ] ) ) {
			foreach ( $alias_map[ $key ] as $alias ) {
				if ( ! in_array( $alias, $candidates, true ) ) {
					$candidates[] = $alias;
				}
			}
		}
		foreach ( $candidates as $k ) {
			if ( array_key_exists( $k, $data ) ) {
				$v = $data[ $k ];
				if ( is_bool( $v ) || is_numeric( $v ) ) return true;
				if ( is_array( $v ) && ! empty( $v ) ) return true;
				if ( is_string( $v ) && trim( $v ) !== '' ) return true;
			}
		}
		return false;
	}

	public static function evaluate_evidence( $post_type, array $data, $source_url = '' ) {
		$policy = self::get_policy_for_post_type( $post_type );
		$req    = (array) ( $policy['required_fields'] ?? array() );
		$rec    = (array) ( $policy['recommended_fields'] ?? array() );
		$blk    = array_map( 'strtolower', (array) ( $policy['blocked_fields'] ?? self::DEFAULT_BLOCKED ) );

		$blocked_hits = array();
		foreach ( array_keys( $data ) as $k ) {
			if ( in_array( strtolower( (string) $k ), $blk, true ) ) $blocked_hits[] = (string) $k;
		}
		$missing_req = array(); $present_req = 0;
		foreach ( $req as $f ) {
			if ( self::field_is_present( $data, $f ) ) $present_req++; else $missing_req[] = $f;
		}
		$missing_rec = array(); $present_rec = 0;
		foreach ( $rec as $f ) {
			if ( self::field_is_present( $data, $f ) ) $present_rec++; else $missing_rec[] = $f;
		}
		$total = count( $req ) + count( $rec );
		$pct   = $total > 0 ? (int) round( ( ( $present_req + $present_rec ) / $total ) * 100 ) : 100;
		$srcs  = wp_http_validate_url( (string) $source_url ) ? 1 : 0;
		if ( ! empty( $data['secondary_source'] ) && wp_http_validate_url( (string) $data['secondary_source'] ) ) $srcs++;
		$min_s = max( 1, (int) ( $policy['min_sources'] ?? 1 ) );
		$min_p = (int) ( $policy['min_completeness_pct'] ?? 70 );

		$status = ! empty( $blocked_hits ) ? 'BLOCKED' : ( ( empty( $missing_req ) && $srcs >= $min_s && $pct >= $min_p ) ? 'PASS' : 'PARTIAL' );

		// DB-driven independent quality tracks (non-blocking for spec completeness).
		$qt = self::evaluate_quality_tracks( $policy['post_type'], $policy, $data );
		$seo_t   = $qt['seo']   ?? array( 'status' => 'NOT_APPLICABLE', 'met' => 0, 'total' => 0, 'missing' => array(), 'score' => null, 'min_score' => 0 );
		$media_t = $qt['media'] ?? array( 'status' => 'NOT_APPLICABLE', 'met' => 0, 'total' => 0, 'missing' => array() );
		$wpml_t  = $qt['wpml']  ?? array( 'status' => 'NOT_APPLICABLE', 'present' => array(), 'expected' => array(), 'missing' => array() );

		$seo_status     = $seo_t['status'];
		$seo_met        = $seo_t['met'];
		$seo_fields_tot = $seo_t['total'];
		$seo_miss       = $seo_t['missing'];
		$min_seo        = $seo_t['min_score'];
		$rm_score       = $seo_t['score'];

		$media_status     = $media_t['status'];
		$media_met        = $media_t['met'];
		$media_fields_tot = $media_t['total'];
		$media_miss       = $media_t['missing'];

		$wpml_status    = $wpml_t['status'];
		$present_langs  = $wpml_t['present'] ?? array();
		$expected_langs = $wpml_t['expected'] ?? array();
		$wpml_miss      = $wpml_t['missing'];

		return array(
			'policy_post_type'     => $policy['post_type'],
			'gate_status'          => $status,
			'completeness_pct'     => $pct,
			'required_met'         => $present_req,
			'required_total'       => count( $req ),
			'recommended_met'      => $present_rec,
			'recommended_total'    => count( $rec ),
			'source_count'         => $srcs,
			'min_sources'          => $min_s,
			'min_completeness_pct' => $min_p,
			'strict_mode'          => ! empty( $policy['strict_mode'] ),
			'blocked_hits'         => $blocked_hits,
			'missing_required'     => $missing_req,
			'missing_recommended'  => $missing_rec,
			'seo_status'           => $seo_status,
			'seo_fields_met'       => $seo_met,
			'seo_fields_total'     => $seo_fields_tot,
			'seo_missing_fields'   => $seo_miss,
			'min_seo_score'        => $min_seo,
			'reported_seo_score'   => $rm_score,
			'media_status'         => $media_status,
			'media_fields_met'     => $media_met,
			'media_fields_total'   => $media_fields_tot,
			'media_missing_fields' => $media_miss,
			'wpml_status'          => $wpml_status,
			'wpml_langs_present'   => $present_langs,
			'wpml_langs_expected'  => $expected_langs,
			'wpml_missing_langs'   => $wpml_miss,
			'quality_tracks'       => $qt,
		);
	}

	public static function audit_existing_records( $rule_id = 'nile-cruise-missing-package', $limit = 100 ) {
		global $wpdb;
		$g = $wpdb->prefix . 'mad4b_research_groups';
		$r = $wpdb->prefix . 'mad4b_research_records';
		$like = 'dyn_enrich:' . sanitize_title( (string) $rule_id ) . ':%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT g.id AS group_id, g.task_key, rec.id AS record_id, rec.source_url, rec.data_json FROM {$g} g INNER JOIN {$r} rec ON rec.group_id = g.id WHERE g.task_key LIKE %s AND rec.provider_id <> 'native_wp_source' ORDER BY g.id ASC LIMIT %d", $like, max( 1, min( 500, (int) $limit ) ) ), ARRAY_A );
		$counts = array( 'PASS' => 0, 'PARTIAL' => 0, 'BLOCKED' => 0 ); $pct_sum = 0; $mf = array(); $items = array();
		foreach ( (array) $rows as $row ) {
			$parts = explode( ':', (string) $row['task_key'] );
			$pid   = isset( $parts[2] ) ? (int) $parts[2] : 0;
			$pt    = $pid > 0 ? (string) get_post_type( $pid ) : 'default';
			$data  = json_decode( (string) $row['data_json'], true );
			$ev    = self::evaluate_evidence( $pt, is_array( $data ) ? $data : array(), (string) $row['source_url'] );
			$counts[ $ev['gate_status'] ]++;
			$pct_sum += $ev['completeness_pct'];
			foreach ( $ev['missing_required'] as $m ) $mf[ $m ] = ( $mf[ $m ] ?? 0 ) + 1;
			$items[] = array( 'group_id' => (int) $row['group_id'], 'record_id' => (int) $row['record_id'], 'post_id' => $pid, 'gate_status' => $ev['gate_status'], 'completeness_pct' => $ev['completeness_pct'], 'missing_required' => $ev['missing_required'] );
		}
		arsort( $mf );
		return array( 'total_audited' => count( $items ), 'counts' => $counts, 'avg_completeness_pct' => count( $items ) ? round( $pct_sum / count( $items ), 1 ) : 0, 'top_missing_required' => $mf, 'items' => $items );
	}

	private static function verify_admin_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'mad4b-scp' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	private static function redirect_with_notice( $code, $msg = '', $tab = 'gate-policies' ) {
		$menu_slug = class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Rules' ) ? MAD4B_SCP_Dynamic_Enrichment_Rules::MENU_SLUG : 'mad4b-scp-dynamic-enrichment';
		$url = add_query_arg(
			array(
				'page'   => $menu_slug,
				'tab'    => sanitize_key( $tab ),
				'notice' => sanitize_key( $code ),
				'detail' => rawurlencode( substr( (string) $msg, 0, 180 ) ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public static function handle_save() {
		self::verify_admin_request();
		$custom_pt = isset( $_POST['custom_post_type'] ) ? trim( (string) wp_unslash( $_POST['custom_post_type'] ) ) : '';
		$pt        = $custom_pt !== '' ? $custom_pt : ( isset( $_POST['post_type'] ) ? wp_unslash( $_POST['post_type'] ) : '' );
		$res = self::upsert_policy(
			array(
				'post_type'            => $pt,
				'label'                => isset( $_POST['label'] ) ? wp_unslash( $_POST['label'] ) : '',
				'required_fields'      => isset( $_POST['required_fields'] ) ? wp_unslash( $_POST['required_fields'] ) : '',
				'recommended_fields'   => isset( $_POST['recommended_fields'] ) ? wp_unslash( $_POST['recommended_fields'] ) : '',
				'blocked_fields'       => isset( $_POST['blocked_fields'] ) ? wp_unslash( $_POST['blocked_fields'] ) : '',
				'min_sources'          => isset( $_POST['min_sources'] ) ? (int) $_POST['min_sources'] : 1,
				'min_completeness_pct' => isset( $_POST['min_completeness_pct'] ) ? (int) $_POST['min_completeness_pct'] : 70,
				'strict_mode'          => ! empty( $_POST['strict_mode'] ),
			)
		);
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'policy_saved', $res['post_type'] );
	}

	public static function handle_delete() {
		self::verify_admin_request();
		$pt  = isset( $_POST['post_type'] ) ? wp_unslash( $_POST['post_type'] ) : '';
		$res = self::delete_policy( $pt );
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'policy_deleted', $pt );
	}

	public static function handle_reset() {
		self::verify_admin_request();
		self::reset_policies();
		self::redirect_with_notice( 'policies_reset', 'default_policies_restored' );
	}

	public static function handle_track_save() {
		self::verify_admin_request();
		$aliases_raw = isset( $_POST['track_aliases_json'] ) ? trim( (string) wp_unslash( $_POST['track_aliases_json'] ) ) : '';
		$aliases     = $aliases_raw !== '' ? json_decode( $aliases_raw, true ) : array();
		$ls_raw      = isset( $_POST['track_language_sources_json'] ) ? trim( (string) wp_unslash( $_POST['track_language_sources_json'] ) ) : '';
		$ls          = $ls_raw !== '' ? json_decode( $ls_raw, true ) : array();
		$res         = self::upsert_quality_track( array(
			'id'                   => isset( $_POST['track_id'] ) ? wp_unslash( $_POST['track_id'] ) : '',
			'label'                => isset( $_POST['track_label'] ) ? wp_unslash( $_POST['track_label'] ) : '',
			'mode'                 => isset( $_POST['track_mode'] ) ? wp_unslash( $_POST['track_mode'] ) : 'fields',
			'enabled'              => ! empty( $_POST['track_enabled'] ),
			'fields'               => isset( $_POST['track_fields'] ) ? wp_unslash( $_POST['track_fields'] ) : '',
			'aliases'              => is_array( $aliases ) ? $aliases : array(),
			'score_field'          => isset( $_POST['track_score_field'] ) ? wp_unslash( $_POST['track_score_field'] ) : '',
			'min_score'            => isset( $_POST['track_min_score'] ) ? (int) $_POST['track_min_score'] : 0,
			'policy_fields_key'    => isset( $_POST['track_policy_fields_key'] ) ? wp_unslash( $_POST['track_policy_fields_key'] ) : '',
			'policy_min_score_key' => isset( $_POST['track_policy_min_score_key'] ) ? wp_unslash( $_POST['track_policy_min_score_key'] ) : '',
			'language_sources'     => is_array( $ls ) ? $ls : array(),
			'excluded_post_types'  => isset( $_POST['track_excluded_post_types'] ) ? wp_unslash( $_POST['track_excluded_post_types'] ) : '',
		) );
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'track_saved', $res['id'], 'quality-tracks' );
	}

	public static function handle_track_delete() {
		self::verify_admin_request();
		$id  = isset( $_POST['track_id'] ) ? sanitize_key( wp_unslash( $_POST['track_id'] ) ) : '';
		$res = self::delete_quality_track( $id );
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'track_deleted', $id, 'quality-tracks' );
	}

	public static function handle_alias_save() {
		self::verify_admin_request();
		$field   = isset( $_POST['canonical_field'] ) ? wp_unslash( $_POST['canonical_field'] ) : '';
		$aliases = self::parse_field_list( isset( $_POST['field_aliases'] ) ? wp_unslash( $_POST['field_aliases'] ) : '' );
		$res     = self::upsert_field_alias( $field, $aliases );
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'alias_saved', sanitize_key( (string) $field ), 'field-aliases' );
	}

	public static function handle_alias_delete() {
		self::verify_admin_request();
		$field = isset( $_POST['canonical_field'] ) ? sanitize_key( wp_unslash( $_POST['canonical_field'] ) ) : '';
		self::delete_field_alias( $field );
		self::redirect_with_notice( 'alias_deleted', $field, 'field-aliases' );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		$can = function () { return current_user_can( 'manage_options' ); };
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/enrichment-gate-policy-get' ) ) ) {
			wp_register_ability( 'mad4b/enrichment-gate-policy-get', array(
				'label' => 'Get Enrichment Gate Policy for Post Type', 'description' => 'Returns required/recommended extraction fields and thresholds for a post type before MCP research.', 'category' => 'mad4b-read', 'permission_callback' => $can,
				'execute_callback' => function ( $input = array() ) { return self::get_policy_for_post_type( is_array( $input ) ? ( $input['post_type'] ?? 'properties' ) : 'properties' ); },
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_type' => array( 'type' => 'string' ) ) ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/enrichment-gate-audit-existing' ) ) ) {
			wp_register_ability( 'mad4b/enrichment-gate-audit-existing', array(
				'label' => 'Audit Research Records Against Gate Policies', 'description' => 'Audits existing external evidence records against per-post-type Gate Policies.', 'category' => 'mad4b-read', 'permission_callback' => $can,
				'execute_callback' => function ( $input = array() ) { return self::audit_existing_records( is_array( $input ) ? ( $input['rule_id'] ?? 'nile-cruise-missing-package' ) : 'nile-cruise-missing-package', is_array( $input ) ? (int) ( $input['limit'] ?? 100 ) : 100 ); },
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'rule_id' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ) ) ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}
	}
}
