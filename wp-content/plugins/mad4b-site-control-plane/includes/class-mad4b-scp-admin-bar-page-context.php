<?php
/**
 * MAD4B Site Control Plane — Admin Bar Page Context v2.0.0
 *
 * Includes:
 *   1. Forward + Reverse Links (Tour <-> Tour Rates <-> Properties <-> Units)
 *   2. Staff Notes Index with Fluent Boards task / assignee status
 *   3. Per-page warning badge in Admin Bar (orphan_unit, bad_media_cover, missing_tour_rates, entity_title)
 *
 * REST (read-only, manage_options / edit_others_posts):
 *   GET /wp-json/mad4b-scp/v1/page-context?post_id=<ID>
 *   GET /wp-json/mad4b-scp/v1/staff-notes-index
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'MAD4B_SCP_Admin_Bar_Page_Context', false ) ) {
	final class MAD4B_SCP_Admin_Bar_Page_Context {
		public static function register(): void {
			add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_nodes' ), 95 );
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		}

		public static function can_view(): bool {
			return is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' ) );
		}

		public static function register_routes(): void {
			$perm = static function () {
				return self::can_view();
			};
			register_rest_route( 'mad4b-scp/v1', '/page-context', array(
				'methods'             => 'GET',
				'permission_callback' => $perm,
				'callback'            => static function ( \WP_REST_Request $req ) {
					return rest_ensure_response( self::build_context( absint( $req->get_param( 'post_id' ) ) ) );
				},
			) );
			register_rest_route( 'mad4b-scp/v1', '/staff-notes-index', array(
				'methods'             => 'GET',
				'permission_callback' => $perm,
				'callback'            => static function () {
					return rest_ensure_response( self::get_staff_notes_index() );
				},
			) );
		}

		public static function get_staff_notes_index(): array {
			$opt = get_option( 'mad4b_scp_staff_notes_v1', array( 'notes' => array() ) );
			$notes = ( is_array( $opt ) && isset( $opt['notes'] ) && is_array( $opt['notes'] ) ) ? $opt['notes'] : array();
			$by_post = array();
			$global_open = 0;
			$total_assigned = 0;
			$total_unassigned = 0;
			foreach ( $notes as $n ) {
				if ( ! is_array( $n ) || ( $n['status'] ?? 'open' ) !== 'open' ) continue;
				$pid = (int) ( $n['post_id'] ?? 0 );
				$task_id = (int) ( $n['fluent_task_id'] ?? 0 );
				$assignee_id = (int) ( $n['assignee_id'] ?? 0 );
				$assignee_name = '';
				if ( $assignee_id > 0 ) {
					$u = get_userdata( $assignee_id );
					$assignee_name = $u ? (string) $u->display_name : '';
				}
				if ( $task_id > 0 ) $total_assigned++;
				else $total_unassigned++;

				if ( $pid <= 0 ) {
					$global_open++;
					continue;
				}
				if ( ! isset( $by_post[ $pid ] ) ) {
					$by_post[ $pid ] = array(
						'post_id'          => $pid,
						'post_title'       => wp_strip_all_tags( get_the_title( $pid ) ),
						'post_type'        => (string) get_post_type( $pid ),
						'permalink'        => (string) get_permalink( $pid ),
						'edit_url'         => (string) get_edit_post_link( $pid, 'raw' ),
						'open_count'       => 0,
						'assigned_count'   => 0,
						'unassigned_count' => 0,
						'slots'            => array(),
						'tasks'            => array(),
					);
				}
				$by_post[ $pid ]['open_count']++;
				if ( $task_id > 0 ) $by_post[ $pid ]['assigned_count']++;
				else $by_post[ $pid ]['unassigned_count']++;
				$slot = (string) ( $n['slot'] ?? '' );
				if ( $slot !== '' && ! in_array( $slot, $by_post[ $pid ]['slots'], true ) ) {
					$by_post[ $pid ]['slots'][] = $slot;
				}
				$by_post[ $pid ]['tasks'][] = array(
					'note_id'        => (string) ( $n['note_id'] ?? '' ),
					'title'          => (string) ( $n['title'] ?? '' ),
					'fluent_task_id' => $task_id,
					'assignee_id'    => $assignee_id,
					'assignee_name'  => $assignee_name,
				);
			}
			return array(
				'version'           => '2.0.0',
				'checked_at'        => gmdate( 'c' ),
				'global_open_notes' => $global_open,
				'total_assigned'    => $total_assigned,
				'total_unassigned'  => $total_unassigned,
				'pages_with_notes'  => array_values( $by_post ),
			);
		}

		private static function find_reverse_links( int $target_id ): array {
			global $wpdb;
			$rate_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
					 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					 WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
					   AND pm.meta_value REGEXP %s
					 LIMIT 25",
					'(^|[^0-9])' . $target_id . '([^0-9]|$)'
				)
			);
			$rev_rates = array();
			$tour_ids = array();
			foreach ( $rate_ids as $rid ) {
				$rid = (int) $rid;
				$rev_rates[] = array(
					'id'       => $rid,
					'title'    => wp_strip_all_tags( get_the_title( $rid ) ),
					'edit_url' => (string) get_edit_post_link( $rid, 'raw' ),
				);
				$tid = (int) get_post_meta( $rid, 'related_tour_id', true );
				if ( $tid > 0 ) $tour_ids[ $tid ] = true;
			}
			$rev_tours = array();
			foreach ( array_keys( $tour_ids ) as $tid ) {
				$rev_tours[] = array(
					'id'        => (int) $tid,
					'title'     => wp_strip_all_tags( get_the_title( $tid ) ),
					'permalink' => (string) get_permalink( $tid ),
					'edit_url'  => (string) get_edit_post_link( $tid, 'raw' ),
				);
			}
			return array( 'rates' => $rev_rates, 'tours' => $rev_tours );
		}

		private static function detect_page_warnings( \WP_Post $post, array $ctx ): array {
			$warnings = array();
			$pid = (int) $post->ID;
			$pt = (string) $post->post_type;

			if ( $pt === 'units' && (int) $post->post_parent === 0 ) {
				$warnings[] = 'Orphan unit (no parent property)';
			}
			if ( $pt === 'tours-and-activities' && empty( $ctx['tour_rates'] ) ) {
				$warnings[] = 'No published tour-rates linked';
			}
			if ( preg_match( '/(&#8211;|&#8212;|&#8216;|&#8217;|&#038;|&amp;|&nbsp;)/i', (string) $post->post_title ) ) {
				$warnings[] = 'Raw HTML entity in title';
			}
			if ( in_array( $pt, array( 'properties', 'units', 'tours-and-activities' ), true ) ) {
				$thumb_id = (int) get_post_thumbnail_id( $pid );
				if ( $thumb_id > 0 && class_exists( 'MAD4B_SCP_Unit_Media_Parity_Audit', false ) ) {
					$bad = MAD4B_SCP_Unit_Media_Parity_Audit::is_bad_attachment( $thumb_id );
					if ( $bad ) {
						$warnings[] = sprintf( 'Low-res/icon cover (#%d %s, %dpx)', $thumb_id, $bad['file'], $bad['width'] );
					}
				}
			}
			return $warnings;
		}

		public static function build_context( int $post_id ): array {
			if ( $post_id <= 0 ) {
				return array( 'post_id' => 0, 'error' => 'missing_post_id' );
			}
			$post = get_post( $post_id );
			if ( ! $post ) {
				return array( 'post_id' => $post_id, 'error' => 'not_found' );
			}
			$pt = (string) $post->post_type;
			$notes_idx = self::get_staff_notes_index();
			$open_notes = 0;
			$unassigned_here = 0;
			foreach ( $notes_idx['pages_with_notes'] as $row ) {
				if ( (int) $row['post_id'] === $post_id ) {
					$open_notes = (int) $row['open_count'];
					$unassigned_here = (int) $row['unassigned_count'];
					break;
				}
			}

			$tour_rates = array();
			if ( $pt === 'tours-and-activities' ) {
				$rates = get_posts( array(
					'post_type'   => 'tour-rates',
					'post_status' => 'publish',
					'meta_key'    => 'related_tour_id',
					'meta_value'  => (string) $post_id,
					'numberposts' => 20,
				) );
				foreach ( $rates as $r ) {
					$tour_rates[] = array(
						'id'       => (int) $r->ID,
						'title'    => wp_strip_all_tags( (string) $r->post_title ),
						'edit_url' => (string) get_edit_post_link( $r->ID, 'raw' ),
					);
				}
			}

			$parent_id = (int) $post->post_parent;
			$children_units = array();
			if ( $pt === 'properties' ) {
				$kids = get_posts( array(
					'post_type'   => 'units',
					'post_status' => 'publish',
					'post_parent' => $post_id,
					'numberposts' => 25,
				) );
				foreach ( $kids as $k ) {
					$children_units[] = array(
						'id'       => (int) $k->ID,
						'title'    => wp_strip_all_tags( (string) $k->post_title ),
						'edit_url' => (string) get_edit_post_link( $k->ID, 'raw' ),
					);
				}
			}

			$reverse = array( 'rates' => array(), 'tours' => array() );
			if ( in_array( $pt, array( 'properties', 'units' ), true ) ) {
				$reverse = self::find_reverse_links( $post_id );
			}

			$related_tour_id = $pt === 'tour-rates' ? (int) get_post_meta( $post_id, 'related_tour_id', true ) : 0;

			$ctx = array(
				'version'            => '2.0.0',
				'post_id'            => $post_id,
				'post_type'          => $pt,
				'post_title'         => wp_strip_all_tags( (string) $post->post_title ),
				'open_staff_notes'   => $open_notes,
				'unassigned_notes'   => $unassigned_here,
				'tour_rates'         => $tour_rates,
				'parent_property'    => $parent_id > 0 ? array( 'id' => $parent_id, 'title' => wp_strip_all_tags( get_the_title( $parent_id ) ), 'edit_url' => (string) get_edit_post_link( $parent_id, 'raw' ) ) : null,
				'related_tour'       => $related_tour_id > 0 ? array( 'id' => $related_tour_id, 'title' => wp_strip_all_tags( get_the_title( $related_tour_id ) ), 'edit_url' => (string) get_edit_post_link( $related_tour_id, 'raw' ) ) : null,
				'units'              => $children_units,
				'reverse_rates'      => $reverse['rates'],
				'reverse_tours'      => $reverse['tours'],
				'global_note_pages'  => count( $notes_idx['pages_with_notes'] ),
			);
			$ctx['page_warnings'] = self::detect_page_warnings( $post, $ctx );
			return $ctx;
		}

		public static function add_admin_bar_nodes( \WP_Admin_Bar $wp_admin_bar ): void {
			if ( ! self::can_view() ) return;

			$post_id = 0;
			if ( is_singular( array( 'tours-and-activities', 'properties', 'units', 'tour-rates' ) ) ) {
				$post_id = (int) get_queried_object_id();
			} elseif ( is_admin() && isset( $_GET['post'] ) ) {
				$cand = absint( $_GET['post'] );
				if ( $cand > 0 && in_array( get_post_type( $cand ), array( 'tours-and-activities', 'properties', 'units', 'tour-rates' ), true ) ) {
					$post_id = $cand;
				}
			}

			$idx = self::get_staff_notes_index();
			$ctx = $post_id > 0 ? self::build_context( $post_id ) : null;
			$notes_here = $ctx ? (int) ( $ctx['open_staff_notes'] ?? 0 ) : 0;
			$warnings = $ctx ? (array) ( $ctx['page_warnings'] ?? array() ) : array();
			$links_count = 0;
			if ( $ctx ) {
				$links_count += count( $ctx['tour_rates'] ?? array() );
				$links_count += count( $ctx['units'] ?? array() );
				$links_count += count( $ctx['reverse_tours'] ?? array() );
				if ( ! empty( $ctx['parent_property'] ) ) $links_count++;
				if ( ! empty( $ctx['related_tour'] ) ) $links_count++;
			}

			$prefix = ! empty( $warnings ) ? '⚠ ' : '';
			$label = $post_id > 0
				? sprintf( '%sPage Links: %d%s', $prefix, $links_count, $notes_here > 0 ? ' · Notes: ' . $notes_here : '' )
				: sprintf( 'Staff Notes Pages: %d', count( $idx['pages_with_notes'] ) );

			$wp_admin_bar->add_node( array(
				'id'    => 'mad4b-page-context',
				'title' => esc_html( $label ),
				'href'  => rest_url( 'mad4b-scp/v1/staff-notes-index' ),
				'meta'  => array(
					'title' => 'MAD4B Page Context, Reverse Links & Staff Notes',
					'html'  => ! empty( $warnings ) ? '<style>#wp-admin-bar-mad4b-page-context>.ab-item{background:#b45309!important;color:#fff!important}</style>' : '',
				),
			) );

			if ( ! empty( $warnings ) ) {
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-warns',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( sprintf( 'Page Warnings (%d)', count( $warnings ) ) ),
					'href'   => rest_url( 'mad4b-scp/v1/page-context?post_id=' . $post_id ),
				) );
				foreach ( $warnings as $i => $w ) {
					$wp_admin_bar->add_node( array(
						'id'     => 'mad4b-page-ctx-warn-' . $i,
						'parent' => 'mad4b-page-ctx-warns',
						'title'  => esc_html( $w ),
						'href'   => '#',
					) );
				}
			}

			if ( $ctx && $notes_here > 0 ) {
				$unass = (int) ( $ctx['unassigned_notes'] ?? 0 );
				$ntitle = $unass > 0
					? sprintf( 'Open Staff Notes (%d · %d unassigned)', $notes_here, $unass )
					: sprintf( 'Open Staff Notes on this page (%d)', $notes_here );
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-notes',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( $ntitle ),
					'href'   => '#mad4b-sn-dock',
					'meta'   => array(
						'onclick' => 'var d=document.querySelector(".mad4b-sn-dock");if(d){d.open=true;d.scrollIntoView({behavior:"smooth",block:"center"});return false;}',
					),
				) );
			}

			if ( $ctx && ! empty( $ctx['tour_rates'] ) ) {
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-rates',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( sprintf( 'Linked Tour Rates (%d)', count( $ctx['tour_rates'] ) ) ),
					'href'   => admin_url( 'edit.php?post_type=tour-rates' ),
				) );
				foreach ( array_slice( $ctx['tour_rates'], 0, 8 ) as $r ) {
					$short = mb_strlen( $r['title'] ) > 42 ? mb_substr( $r['title'], 0, 42 ) . '…' : $r['title'];
					$wp_admin_bar->add_node( array(
						'id'     => 'mad4b-page-ctx-rate-' . $r['id'],
						'parent' => 'mad4b-page-ctx-rates',
						'title'  => esc_html( '#' . $r['id'] . ' ' . $short ),
						'href'   => $r['edit_url'] ?: '#',
					) );
				}
			}

			if ( $ctx && ! empty( $ctx['reverse_tours'] ) ) {
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-revtours',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( sprintf( 'Used in Tours (%d)', count( $ctx['reverse_tours'] ) ) ),
					'href'   => rest_url( 'mad4b-scp/v1/page-context?post_id=' . $post_id ),
				) );
				foreach ( array_slice( $ctx['reverse_tours'], 0, 8 ) as $rt ) {
					$short = mb_strlen( $rt['title'] ) > 42 ? mb_substr( $rt['title'], 0, 42 ) . '…' : $rt['title'];
					$wp_admin_bar->add_node( array(
						'id'     => 'mad4b-page-ctx-revt-' . $rt['id'],
						'parent' => 'mad4b-page-ctx-revtours',
						'title'  => esc_html( '#' . $rt['id'] . ' ' . $short ),
						'href'   => $rt['permalink'] ?: '#',
					) );
				}
			}

			if ( $ctx && ! empty( $ctx['parent_property'] ) ) {
				$pp = $ctx['parent_property'];
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-parent',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( 'Parent Property: #' . $pp['id'] . ' ' . $pp['title'] ),
					'href'   => $pp['edit_url'] ?: '#',
				) );
			}

			if ( $ctx && ! empty( $ctx['related_tour'] ) ) {
				$rt = $ctx['related_tour'];
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-rtour',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( 'Related Tour: #' . $rt['id'] . ' ' . $rt['title'] ),
					'href'   => $rt['edit_url'] ?: '#',
				) );
			}

			if ( ! empty( $idx['pages_with_notes'] ) ) {
				$wp_admin_bar->add_node( array(
					'id'     => 'mad4b-page-ctx-all-notes',
					'parent' => 'mad4b-page-context',
					'title'  => esc_html( sprintf( 'All Pages w/ Staff Notes (%d)', count( $idx['pages_with_notes'] ) ) ),
					'href'   => rest_url( 'mad4b-scp/v1/staff-notes-index' ),
				) );
				foreach ( array_slice( $idx['pages_with_notes'], 0, 10 ) as $row ) {
					$short = mb_strlen( $row['post_title'] ) > 38 ? mb_substr( $row['post_title'], 0, 38 ) . '…' : $row['post_title'];
					$wp_admin_bar->add_node( array(
						'id'     => 'mad4b-page-ctx-sn-' . $row['post_id'],
						'parent' => 'mad4b-page-ctx-all-notes',
						'title'  => esc_html( sprintf( '#%d %s (%d)', $row['post_id'], $short, $row['open_count'] ) ),
						'href'   => $row['permalink'] ?: '#',
					) );
				}
			}

			$wp_admin_bar->add_node( array(
				'id'     => 'mad4b-page-ctx-audit',
				'parent' => 'mad4b-page-context',
				'title'  => 'Control Plane Parity Audit (JSON)',
				'href'   => rest_url( 'mad4b-scp/v1/unit-media-parity-audit' ),
			) );
		}
	}
}
